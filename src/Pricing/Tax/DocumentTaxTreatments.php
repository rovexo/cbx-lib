<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KenedoObserver;
use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Customer\OrderAddresses;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * How a document WAS taxed: the treatment a classic order, a Commerce 2 quote or a Commerce 2 order recorded when it
 * was placed or frozen - and the recording itself.
 *
 * A document keeps its kind (tax_treatment), where it is taxed (taxation_country, delivery_country, oss_scheme -
 * 3.8.406), the customer's tax exemption (tax_exemption_id, tax_exemption_ref - 3.8.407) and the VAT ID check it was
 * decided with (DocumentVatIdChecks). What it recorded counts, whatever would be decided today (TaxTreatments).
 *
 * Classic orders placed before 3.8.180 have no kind recorded (cbx_classic_order_records.tax_treatment is NULL) and
 * keep the rule they were placed with, so their totals never change. Commerce 2 documents frozen before 3.8.180 have
 * kind '' and an empty label - never a guess.
 *
 * @see docs/technical/com_configbox_tax_treatment.md
 */
class DocumentTaxTreatments
{
    public function __construct(
        protected TaxTreatments $treatments,
        protected TaxExemptions $exemptions,
        protected DocumentVatIdChecks $vatIdChecks,
        protected OrderAddresses $orderAddresses,
        protected SchemaReader $schema,
        protected Memberships $memberships,
        protected Database $database,
    ) {
    }

    /**
     * A classic order as it was placed: the treatment recorded with its address. Orders from before 3.8.180 have
     * none recorded and keep the old rule, so their totals never change.
     *
     * @param int $orderId #__cbx_classic_order_records id
     */
    #[LegacyName('ConfigboxTaxTreatment::forOrder')]
    public function forClassicOrder(int $orderId): TaxTreatment
    {
        $addressRecord = $this->orderAddresses->get($orderId, false, false);
        $address = Row::of($addressRecord);

        $row = Row::of($this->database->getRow('SELECT `store_id`, `tax_treatment` FROM `#__cbx_classic_order_records` WHERE `id` = :id', ['id' => $orderId]));

        $store = $this->treatments->store(($row !== null) ? $row->int('store_id') : null);
        $storeCode = $this->treatments->storeCountryCode($store);
        $vatId = ($address !== null) ? $address->string('vat_number') : '';
        $deliveryCode = '';

        if ($address !== null) {
            $deliveryCountryId = !empty($address->raw('shipping_country_id')) ? $address->int('shipping_country_id') : $address->int('billing_country_id');
            $deliveryCode = $this->treatments->countryCode($deliveryCountryId, $address->string('shipping_postal_code'), $orderId);
        }

        $kind = ($row !== null) ? $row->stringOrNull('tax_treatment') : null;

        if ($kind !== null && $kind !== '') {
            $treatment = $this->treatments->ofKind($kind, $vatId, $store, $deliveryCode, $storeCode)
                ->with(['vatIdCheck' => $this->vatIdChecks->get('classic', $orderId)?->record]);

            return $this->asRecorded($treatment, '#__cbx_classic_order_records', $orderId);
        }

        if ($address === null) {
            return $this->treatments->ofKind(TaxTreatment::STANDARD, '', $store, '', $storeCode);
        }

        $kind = $this->treatments->isVatFreeByOldOrderRule($addressRecord, $orderId) ? TaxTreatment::EXEMPT : TaxTreatment::STANDARD;

        return $this->treatments->ofKind($kind, $vatId, $store, $deliveryCode, $storeCode);
    }

    /**
     * Decides a classic order's treatment from its address and records it (called whenever the order's address is
     * stored - at checkout, and when a customer signs in with an order in the session).
     *
     * An order that has left the checkout as 'exempt' keeps the rule it was placed with, so storing its address
     * again does not change its total.
     *
     * @param int $orderId #__cbx_classic_order_records id
     * @param object|null $orderAddress As TaxTreatments::forCustomer()
     */
    #[LegacyName('ConfigboxTaxTreatment::recordForOrder')]
    public function recordForClassicOrder(int $orderId, ?object $orderAddress): TaxTreatment
    {
        $row = Row::of($this->database->getRow(
            'SELECT `store_id`, `status`, `tax_treatment` FROM `#__cbx_classic_order_records` WHERE `id` = :id',
            ['id' => $orderId]
        ));

        $storeId = ($row !== null) ? $row->int('store_id') : 0;
        $treatment = $this->treatments->forCustomer($orderAddress, $storeId ?: null, $orderId);

        // 'exempt' is only ever recorded for a store outside the EU
        if (
            $row !== null && $row->raw('tax_treatment') === TaxTreatment::EXEMPT && !$treatment->euRules && !$treatment->exempt
            && !$this->isOpenCheckout($row->int('status')) && $this->treatments->isVatFreeByOldOrderRule($orderAddress, $orderId)
        ) {
            return $this->forClassicOrder($orderId);
        }

        $this->database->run(
            'UPDATE `#__cbx_classic_order_records` SET `tax_treatment` = :kind WHERE `id` = :id',
            ['kind' => $treatment->kind, 'id' => $orderId]
        );
        // Where it is taxed, the One-Stop Shop, the exemption (3.8.406 / 3.8.407)
        $this->writeDocumentColumns($treatment, '#__cbx_classic_order_records', $orderId);
        // The VAT ID check the treatment was decided with, kept with the order
        $this->vatIdChecks->record('classic', $orderId, $treatment);

        return $treatment;
    }

    /**
     * A Commerce 2 quote as it was frozen.
     *
     * @param int $quoteId #__cbx_quote id
     */
    #[LegacyName('ConfigboxTaxTreatment::forQuote')]
    public function forQuote(int $quoteId): TaxTreatment
    {
        return $this->forDocument('#__cbx_quote', $quoteId);
    }

    /**
     * A Commerce 2 order as it was frozen.
     *
     * @param int $orderId #__cbx_order id
     */
    #[LegacyName('ConfigboxTaxTreatment::forSalesOrder')]
    public function forSalesOrder(int $orderId): TaxTreatment
    {
        return $this->forDocument('#__cbx_order', $orderId);
    }

    /**
     * The columns a document records the treatment's place of taxation and exemption in (3.8.406 / 3.8.407):
     * taxation_country, delivery_country, oss_scheme, tax_exemption_id, tax_exemption_ref. Only the ones the table
     * has.
     *
     * @param string $table #__cbx_quote, #__cbx_order or #__cbx_classic_order_records
     * @return array<string, int|string|null> column => value
     */
    #[LegacyName('ConfigboxTaxTreatment::getDocumentColumns')]
    public function getDocumentColumns(TaxTreatment $treatment, string $table): array
    {
        $columns = [];

        if ($this->schema->hasColumn($table, 'taxation_country')) {
            $columns['taxation_country'] = $this->textOrNull($treatment->taxationCountryCode);
            $columns['delivery_country'] = $this->textOrNull($treatment->deliveryCountryCode);
            $columns['oss_scheme'] = $treatment->oss ? 1 : 0;
        }

        if ($this->schema->hasColumn($table, 'tax_exemption_id')) {
            $exemption = $treatment->exemption;
            $columns['tax_exemption_id'] = ($exemption !== null) ? $exemption->id : null;
            $columns['tax_exemption_ref'] = ($exemption !== null) ? mb_substr($exemption->certificateNumber, 0, 255) : null;
        }

        return $columns;
    }

    /**
     * Writes getDocumentColumns() to a document - NULLs included (an exemption that no longer applies is cleared).
     *
     * @param string $table #__cbx_quote, #__cbx_order or #__cbx_classic_order_records
     */
    #[LegacyName('ConfigboxTaxTreatment::writeDocumentColumns')]
    public function writeDocumentColumns(TaxTreatment $treatment, string $table, int $docId): void
    {
        $columns = $this->getDocumentColumns($treatment, $table);

        if (!$columns) {
            return;
        }

        $sets = [];
        $params = ['docId' => $docId];

        foreach ($columns as $column => $value) {
            $sets[] = '`' . $column . '` = :' . $column;
            $params[$column] = $value;
        }

        $this->database->run('UPDATE `' . $table . '` SET ' . implode(', ', $sets) . ' WHERE `id` = :docId', $params);
    }

    /**
     * The VAT ID a customer buys with, for a document whose addresses name none: their own, else the one of the
     * company account they belong to. A company's order is placed by a person, and the VAT ID is kept on the
     * company's record.
     *
     * @param int $partyId #__cbx_party id of the document's customer
     * @return string '' when there is none
     */
    #[LegacyName('ConfigboxTaxTreatment::getCustomerVatId')]
    public function getCustomerVatId(int $partyId): string
    {
        $membership = Row::of($this->memberships->getOf($partyId));

        foreach (array_filter([$partyId, ($membership !== null) ? $membership->int('to_party_id') : 0]) as $id) {
            $vatId = trim($this->database->getValue('SELECT `tax_id` FROM `#__cbx_party` WHERE `id` = :id', ['id' => $id]) ?? '');

            if ($vatId !== '') {
                return $vatId;
            }
        }

        return '';
    }

    /**
     * @param string $table #__cbx_quote or #__cbx_order
     */
    protected function forDocument(string $table, int $docId): TaxTreatment
    {
        $row = Row::of($this->database->getRow(
            'SELECT `tax_treatment`, `shipping_address_snapshot`, `billing_address_snapshot`, `customer_party_id` FROM `' . $table . '` WHERE `id` = :id',
            ['id' => $docId]
        )) ?? new Row([]);

        $store = $this->treatments->store(null);
        $storeCode = $this->treatments->storeCountryCode($store);
        // Documents frozen before 3.8.180 have nothing recorded: kind '' (label empty), never a guess
        $kind = $row->bool('tax_treatment') ? $row->string('tax_treatment') : '';

        $vatId = '';
        $deliveryCode = '';

        foreach (['shipping_address_snapshot', 'billing_address_snapshot'] as $column) {
            $snapshot = $row->bool($column) ? json_decode($row->string($column), true) : null;

            if (!is_array($snapshot)) {
                continue;
            }

            $address = new Row($snapshot);

            if ($vatId === '' && $address->bool('tax_id')) {
                $vatId = $address->string('tax_id');
            }

            if ($deliveryCode === '' && $address->bool('country_code')) {
                $deliveryCode = strtoupper($address->string('country_code'));

                if ($deliveryCode === 'GB' && $this->treatments->isNorthernIrishPostalCode($address->string('postal_code'))) {
                    $deliveryCode = 'XI';
                }
            }
        }

        // No VAT ID on the addresses: the customer's own, else that of the company they buy for
        if ($vatId === '' && $row->bool('customer_party_id')) {
            $vatId = $this->getCustomerVatId($row->int('customer_party_id'));
        }

        $treatment = $this->treatments->ofKind($kind, $vatId, $store, $deliveryCode, $storeCode)
            ->with(['vatIdCheck' => $this->vatIdChecks->get(($table === '#__cbx_quote') ? 'quote' : 'order', $docId)?->record]);

        return $this->asRecorded($treatment, $table, $docId);
    }

    /**
     * A treatment read back from a document: the place of taxation and the exemption as they were recorded.
     *
     * @param TaxTreatment $treatment The document's kind, described as of today
     * @param string $table #__cbx_quote, #__cbx_order or #__cbx_classic_order_records
     */
    protected function asRecorded(TaxTreatment $treatment, string $table, int $docId): TaxTreatment
    {
        if (!$this->schema->hasColumn($table, 'taxation_country')) {
            return $treatment;
        }

        $withExemption = $this->schema->hasColumn($table, 'tax_exemption_id');
        $row = Row::of($this->database->getRow(
            'SELECT `taxation_country`, `oss_scheme`' . ($withExemption ? ', `tax_exemption_id`, `tax_exemption_ref`' : '') . ' FROM `' . $table . '` WHERE `id` = :id',
            ['id' => $docId]
        ));

        if ($row === null) {
            return $treatment;
        }

        $changes = [];

        if ($row->raw('taxation_country') !== null) {
            $changes['taxationCountryCode'] = $row->string('taxation_country');
            $changes['oss'] = $row->bool('oss_scheme');
        } elseif (!$treatment->exempt) {
            // A document from before 3.8.406 was taxed at its delivery country's rate, whatever the One-Stop Shop
            // setting is today
            $changes['taxationCountryCode'] = $treatment->deliveryCountryCode;
            $changes['oss'] = false;
        }

        if ($withExemption && !empty($row->raw('tax_exemption_ref'))) {
            $certificateNumber = $row->string('tax_exemption_ref');
            $known = $this->exemptions->get($row->int('tax_exemption_id'));
            // An exemption that is gone meanwhile: what the document says of it
            $scope = ($treatment->kind === TaxTreatment::CUSTOMER_EXEMPT) ? TaxExemptions::SCOPE_ALL : TaxExemptions::SCOPE_SECONDARY;
            $exemption = [
                'id' => $row->int('tax_exemption_id'), 'certificateNumber' => $certificateNumber, 'type' => '', 'typeLabel' => '',
                'reason' => '', 'region' => '', 'validFrom' => null, 'expiresOn' => null, 'scopeTaxes' => $scope,
            ];
            $typeLabel = '';
            $region = '';

            if ($known !== null) {
                $exemption = get_object_vars($known->record);
                $scope = $known->scopeTaxes;
                $typeLabel = $known->typeLabel;
                $region = $known->region;
            }

            // The certificate number as it was when the document was made
            $exemption['certificateNumber'] = $certificateNumber;
            $exemption['note'] = $this->exemptions->noteFor($certificateNumber, $typeLabel, $region, $scope);

            $changes['exemption'] = (object) $exemption;
            $changes['exemptTaxes'] = ($scope === TaxExemptions::SCOPE_SECONDARY && !$treatment->exempt) ? [TaxComponents::SECONDARY] : [];

            if ($treatment->note === '') {
                $changes['noteKey'] = ($scope === TaxExemptions::SCOPE_SECONDARY) ? 'TAX_EXEMPTION_NOTE_SECONDARY' : 'TAX_EXEMPTION_NOTE_ALL';
                $changes['note'] = $exemption['note'];
            }
        }

        return $changes ? $treatment->with($changes) : $treatment;
    }

    /**
     * @return bool Whether an order record of this status is still in the classic checkout, not placed yet
     */
    protected function isOpenCheckout(int $status): bool
    {
        $openStatus = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', ['checked out'], true);

        return is_scalar($openStatus) && $status === (int) $openStatus;
    }

    /**
     * @return string|null Null for what a document's column keeps as nothing: no text, and 0 as text
     */
    protected function textOrNull(string $text): ?string
    {
        return ($text === '' || $text === '0') ? null : $text;
    }
}
