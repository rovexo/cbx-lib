<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Exception;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * The VAT ID check of Commerce addresses: an address keeps the answer for its VAT ID (#__cbx_address
 * tax_id_validation_status, tax_id_validated_at, tax_id_validation_ref, tax_id_validation_check_id,
 * tax_id_validation_name), written whenever the address is stored and before a document is frozen from it.
 *
 * Only for a store under the EU rules (TaxTreatments::storeAppliesEuRules()).
 */
class AddressVatIdChecks
{
    public function __construct(
        protected VatIdChecks $checks,
        protected TaxTreatments $treatments,
        protected DocumentTaxTreatments $documentTreatments,
        protected SchemaReader $schema,
        protected Database $database,
    ) {
    }

    /**
     * Checks a Commerce address's VAT ID and writes the answer onto it (tax_id_validation_*). An address without a VAT
     * ID has its columns cleared. Only for a store under the EU rules.
     *
     * @param int $addressId #__cbx_address id
     * @param bool $force Ask again even when a young enough answer is there
     * @return VatIdCheckResult|null The answer, null when there was nothing to check
     */
    #[LegacyName('ConfigboxVatIdValidation::refreshAddress')]
    public function refresh(int $addressId, bool $force = false): ?VatIdCheckResult
    {
        $address = Row::of($this->database->getRow('SELECT `id`, `tax_id`, `country_code` FROM `#__cbx_address` WHERE `id` = :id', ['id' => $addressId]));

        if ($address === null) {
            return null;
        }

        $vatId = trim($address->string('tax_id'));
        $result = ($vatId !== '' && $this->treatments->storeAppliesEuRules()) ? $this->checks->check($vatId, 'address', $force) : null;
        $stored = ($result !== null && $result->id !== 0);

        $columns = [
            'tax_id_validation_status' => $result?->status,
            'tax_id_validated_at' => ($result !== null && $stored) ? $result->checkedAt : null,
            'tax_id_validation_ref' => ($result !== null && $result->requestIdentifier !== '') ? $result->requestIdentifier : null,
            'tax_id_validation_check_id' => ($result !== null && $stored) ? $result->id : null,
            'tax_id_validation_name' => ($result !== null && $result->traderName !== '') ? $result->traderName : null,
        ];

        if (!$this->schema->hasColumn('#__cbx_address', 'tax_id_validation_check_id')) {
            unset($columns['tax_id_validation_check_id'], $columns['tax_id_validation_name']);
        }

        $sets = [];

        foreach (array_keys($columns) as $column) {
            $sets[] = '`' . $column . '` = :' . $column;
        }

        $this->database->run('UPDATE `#__cbx_address` SET ' . implode(', ', $sets) . ' WHERE `id` = :id', $columns + ['id' => $addressId]);

        return $result;
    }

    /**
     * Before a Commerce document is frozen: the VAT ID it will be taxed with is checked now when its answer is older
     * than the window, and the addresses get the answer - so the snapshot and the decision carry it. Outside the
     * document's transaction, so a slow service holds no locks.
     *
     * @param object $spec Commerce2FreezeService::freeze()'s spec (billingAddressId, shippingAddressId,
     *                     customerPartyId)
     */
    #[LegacyName('ConfigboxVatIdValidation::prepareForDocument')]
    public function prepareForDocument(object $spec): void
    {
        if (!$this->treatments->storeAppliesEuRules()) {
            return;
        }

        $document = new Row(get_object_vars($spec));

        try {
            $addressIds = array_filter([$document->int('billingAddressId'), $document->int('shippingAddressId')]);
            $hasAddressVatId = false;

            foreach (array_unique($addressIds) as $addressId) {
                if ($this->refresh($addressId) !== null) {
                    $hasAddressVatId = true;
                }
            }

            if (!$hasAddressVatId && !empty($document->raw('customerPartyId'))) {
                $vatId = $this->documentTreatments->getCustomerVatId($document->int('customerPartyId'));

                if ($vatId !== '') {
                    $this->checks->check($vatId, 'document');
                }
            }
        } catch (Exception $e) {
            // The decision checks again itself; this is only the early, lock-free attempt
            KLog::log('VAT ID check before freezing a document failed: ' . $e->getMessage(), 'error');
        }
    }
}
