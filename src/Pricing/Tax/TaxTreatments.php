<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KenedoObserver;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Store\Compliance\FeatureSwitches;
use Rovexo\CbxCore\Store\Places\Countries;
use Rovexo\CbxCore\Store\Places\CountryVatMarks;
use Rovexo\CbxCore\Store\Places\OrderPlaces;
use Rovexo\CbxCore\Store\StoreRecords;

/**
 * The ONE place that decides whether a customer pays VAT, and why - as things are now.
 *
 * Every channel asks it: the product and cart prices (ConfigboxPrices::getTaxRateForPlace()), the classic order
 * (ConfigboxUserHelper::isVatFree()), delivery and payment fees (ConfigboxUserHelper::getTaxRate()) and Commerce 2
 * quotes and orders when they are frozen (Commerce2FreezeService). How a document WAS taxed is read back by
 * DocumentTaxTreatments.
 *
 * A store whose company country (Store Information) is an EU member state is decided by the EU rules
 * (TaxTreatmentRules): domestic, intra_eu_exempt, export_exempt or standard. The DELIVERY country decides (billing
 * country when there is no delivery address).
 *
 * A store outside the EU, or one without a company country, keeps the rules it had before 3.8.180, which read the
 * countries' "In EU VAT area" / "VAT free" flags (kind 'exempt' or 'standard') - but a VAT ID never exempts a
 * delivery in the store's own country (isVatFreeByFlags()).
 *
 * The VAT ID is checked for its country prefix and its shape by the rules. An intra-Community exemption needs more:
 * a VIES answer that the ID is valid (VatIdChecks::forExemption() - a stored answer while it is young
 * enough, else a check now). The rules are told whether the answer allows the exemption and stay free of lookups;
 * the answer goes with the treatment as vatIdCheck. Only a delivery that would be VAT-free with a valid ID is
 * checked.
 *
 * A customer with a tax exemption for all taxes (TaxExemptions) pays none: kind customer_exempt.
 *
 * Event (a store steps in): onConfigboxDecideTaxTreatment(&$result, $userRecord, $store) - $result is the plain
 * record of a TaxTreatment, fired by forCustomer().
 *
 * @see docs/technical/com_configbox_tax_treatment.md
 */
class TaxTreatments
{
    public function __construct(
        protected TaxTreatmentRules $rules,
        protected VatIdFormat $vatIdFormat,
        protected TaxExemptions $exemptions,
        protected OneStopShop $oneStopShop,
        protected VatIdChecks $vatIdChecks,
        protected StoreRecords $storeRecords,
        protected Countries $countries,
        protected OrderPlaces $orderPlaces,
        protected CountryVatMarks $vatMarks,
        protected FeatureSwitches $featureSwitches
    ) {
    }

    /**
     * A customer or order address record as it is now.
     *
     * @param object|null $userRecord shipping_country_id, billing_country_id, vat_number, shipping_postal_code,
     *                                billing_postal_code, shipping_state_id, billing_state_id, id, group_id - null
     *                                for nobody
     * @param int|null $storeId The store whose company country is the seller's (the current one if null)
     * @param int|null $orderId Read the order's frozen copies of the countries (classic orders)
     */
    #[LegacyName('ConfigboxTaxTreatment::forCustomer')]
    public function forCustomer(?object $userRecord, ?int $storeId = null, ?int $orderId = null): TaxTreatment
    {
        $user = $this->row($userRecord) ?? new Row([]);
        $vatId = $user->string('vat_number');
        $deliveryCountryId = $user->int('shipping_country_id');
        $billingCountryId = $user->int('billing_country_id');

        $deliveryCode = $this->countryCode($deliveryCountryId ?: $billingCountryId, $user->string('shipping_postal_code'), $orderId);
        $billingCode = $this->countryCode($billingCountryId ?: $deliveryCountryId, $user->string('billing_postal_code'), $orderId);

        $store = $this->store($storeId);
        $storeCode = $this->storeCountryCode($store);

        $vatIdCheck = null;
        if (!$this->rules->isEuCountry($storeCode)) {
            $kind = $this->isVatFreeByFlags($userRecord, $store, $orderId) ? TaxTreatment::EXEMPT : TaxTreatment::STANDARD;
        } else {
            [$kind, $vatIdCheck] = $this->decideWithVatIdCheck($storeCode, $deliveryCode, $billingCode, $vatId);
        }

        // A customer with a tax exemption (resale certificate ...) for this place - their own, else their group's
        $exemption = null;
        if (!in_array($kind, [TaxTreatment::INTRA_EU_EXEMPT, TaxTreatment::EXPORT_EXEMPT, TaxTreatment::EXEMPT], true)) {
            $deliveryStateId = $this->filled($user, 'shipping_country_id') ? $user->int('shipping_state_id') : $user->int('billing_state_id');
            $exemption = $this->exemptions->find($user->int('id'), $user->int('group_id'), $deliveryCode, $deliveryStateId);

            if ($exemption !== null && $exemption->scopeTaxes === TaxExemptions::SCOPE_ALL) {
                $kind = TaxTreatment::CUSTOMER_EXEMPT;
            }
        }

        $result = $this->record($kind, $vatId, $store, $deliveryCode, $storeCode, $exemption);
        $result->vatIdCheck = $vatIdCheck;

        KenedoObserver::triggerEvent('onConfigboxDecideTaxTreatment', [&$result, $userRecord, $store]);

        return TaxTreatment::fromRecord($result);
    }

    /**
     * The price path's question: the delivery country and the VAT ID, nothing else known. The buyer is taken to be
     * established in the delivery country.
     */
    #[LegacyName('ConfigboxTaxTreatment::forPlace')]
    public function forPlace(int $countryId, string $vatId): TaxTreatment
    {
        $store = $this->store(null);
        $storeCode = $this->storeCountryCode($store);
        $countryCode = $this->countryCode($countryId, '');

        if (!$this->rules->isEuCountry($storeCode)) {
            $kind = $this->isVatFreeByOldPriceRule($countryId, $vatId, $store) ? TaxTreatment::EXEMPT : TaxTreatment::STANDARD;

            return $this->ofKind($kind, $vatId, $store, $countryCode, $storeCode);
        }

        [$kind, $vatIdCheck] = $this->decideWithVatIdCheck($storeCode, $countryCode, $countryCode, $vatId);
        $result = $this->record($kind, $vatId, $store, $countryCode, $storeCode);
        $result->vatIdCheck = $vatIdCheck;

        return TaxTreatment::fromRecord($result);
    }

    /**
     * @param int|null $storeId The current store if null
     * @return bool Whether the store's company country is an EU member state - the EU rules apply only then
     */
    #[LegacyName('ConfigboxTaxTreatment::storeAppliesEuRules')]
    public function storeAppliesEuRules(?int $storeId = null): bool
    {
        $store = $this->store($storeId);

        return ($store !== null) ? $this->rules->isEuCountry($this->storeCountryCode($store)) : false;
    }

    /**
     * @return array<string, string> The kinds with their admin labels
     */
    #[LegacyName('ConfigboxTaxTreatment::kindLabels')]
    public function kindLabels(): array
    {
        return [
            TaxTreatment::DOMESTIC => KText::_('TAX_TREATMENT_DOMESTIC', 'Domestic sale - VAT charged'),
            TaxTreatment::INTRA_EU_EXEMPT => KText::_('TAX_TREATMENT_INTRA_EU_EXEMPT', 'Intra-Community supply - VAT-free'),
            TaxTreatment::EXPORT_EXEMPT => KText::_('TAX_TREATMENT_EXPORT_EXEMPT', 'Export outside the EU - VAT-free'),
            TaxTreatment::STANDARD => KText::_('TAX_TREATMENT_STANDARD', 'VAT charged'),
            TaxTreatment::EXEMPT => KText::_('TAX_TREATMENT_EXEMPT', 'VAT-free by the country settings'),
            TaxTreatment::CUSTOMER_EXEMPT => KText::_('TAX_TREATMENT_CUSTOMER_EXEMPT', 'Tax-exempt customer - no tax'),
        ];
    }

    /**
     * The treatment of a kind that is known already - one a document recorded, or one the rules gave: its label, its
     * note, whose rate it pays.
     *
     * @param string $kind One of TaxTreatment's kinds, '' for nothing recorded; any other counts as standard
     * @param string $vatId The customer's VAT ID as typed
     * @param object|null $store The store's record (store())
     * @param string $deliveryCode ISO alpha-2 as the rules read it (countryCode())
     * @param string $storeCode The same of the store (storeCountryCode())
     * @param TaxExemption|null $exemption The customer's tax exemption, where one applies
     */
    public function ofKind(string $kind, string $vatId, ?object $store, string $deliveryCode, string $storeCode, ?TaxExemption $exemption = null): TaxTreatment
    {
        return TaxTreatment::fromRecord($this->record($kind, $vatId, $store, $deliveryCode, $storeCode, $exemption));
    }

    /**
     * The order rule before 3.8.180, verbatim - for older classic orders, and what isVatFreeByFlags() asks for a
     * store outside the EU. It exempts any customer with a VAT ID in the countries flagged as EU VAT area, the
     * store's own country included; isVatFreeByFlags() excepts that country before it asks.
     *
     * @param object|null $userRecord shipping_country_id, billing_country_id, vat_number
     * @param int|null $orderId Read the order's frozen copies of the countries (classic orders)
     */
    #[LegacyName('ConfigboxTaxTreatment::legacyIsVatFree')]
    public function isVatFreeByOldOrderRule(?object $userRecord, ?int $orderId = null): bool
    {
        $user = $this->row($userRecord) ?? new Row([]);

        if ($orderId) {
            $deliveryCountry = $this->row($this->orderPlaces->getCountry($user->int('shipping_country_id'), $orderId));
            $billingCountry = $this->row($this->orderPlaces->getCountry($user->int('billing_country_id'), $orderId));
        } else {
            $deliveryCountry = $this->row($this->countries->get($user->int('shipping_country_id')));
            $billingCountry = $this->row($this->countries->get($user->int('billing_country_id')));
        }

        $hasVatId = $user->bool('vat_number');
        $isVatFree = false;

        if ($billingCountry !== null && $deliveryCountry !== null) {
            if ($billingCountry->bool('vat_free') && $deliveryCountry->bool('vat_free')) {
                $isVatFree = true;
            }
            if ($billingCountry->bool('in_eu_vat_area') && $deliveryCountry->bool('in_eu_vat_area') && $hasVatId) {
                $isVatFree = true;
            }
            if ($billingCountry->bool('in_eu_vat_area') && $deliveryCountry->bool('vat_free') && $hasVatId) {
                $isVatFree = true;
            }
        } elseif ($billingCountry !== null) {
            if ($billingCountry->bool('vat_free')) {
                $isVatFree = true;
            }
            if ($billingCountry->bool('in_eu_vat_area') && $hasVatId) {
                $isVatFree = true;
            }
        }

        return $isVatFree;
    }

    /**
     * @param int|null $storeId The current store if null
     * @return object|null The store's record (Store Information), null when there is none
     */
    public function store(?int $storeId): ?object
    {
        return $this->storeRecords->get($storeId ?: null);
    }

    /**
     * @param object|null $store store()
     * @return string The store's company country as the rules read it, '' when it has none
     */
    public function storeCountryCode(?object $store): string
    {
        $row = $this->row($store);

        return ($row !== null) ? $this->countryCode($row->int('country_id'), $row->string('shopzipcode')) : '';
    }

    /**
     * A country's ISO code for these rules: Great Britain with a BT postcode is Northern Ireland (XI).
     *
     * @param int $countryId #__cbx_countries id, 0 for none
     * @param string $postalCode Of the address in that country
     * @param int|null $orderId Read the order's frozen copy of the country, where it has one (classic orders)
     * @return string '' for no country, or one without a code
     */
    public function countryCode(int $countryId, string $postalCode, ?int $orderId = null): string
    {
        $country = $this->country($countryId, $orderId);

        if ($country === null || !$this->filled($country, 'country_2_code')) {
            return '';
        }

        $code = strtoupper(trim($country->string('country_2_code')));

        return ($code === 'GB' && $this->isNorthernIrishPostalCode($postalCode)) ? 'XI' : $code;
    }

    /**
     * @return bool Whether a British postal code is one of Northern Ireland (BT...)
     */
    public function isNorthernIrishPostalCode(string $postalCode): bool
    {
        return (bool) preg_match('/^\s*BT\d/i', $postalCode);
    }

    /**
     * The rules, and for a delivery that would be an intra-Community supply the VIES answer for the VAT ID - checked
     * now when there is no young enough one (VatIdChecks::forExemption()).
     *
     * @return array{0: string, 1: object|null} The kind, and the check (the record of a VatIdCheck) - null when none
     *                                          was needed
     */
    protected function decideWithVatIdCheck(string $storeCode, string $deliveryCode, string $billingCode, string $vatId): array
    {
        $kind = $this->rules->decide($storeCode, $deliveryCode, $billingCode, $vatId, true);

        if ($kind !== TaxTreatment::INTRA_EU_EXEMPT) {
            return [$kind, null];
        }

        // Switched off (Settings, Legal and tax: "VAT-free sales to businesses in other EU countries"): every EU
        // business pays VAT like a consumer, and no VIES check is made
        if (!$this->featureSwitches->isFeatureOn('eu_b2b_exemption')) {
            return [TaxTreatment::STANDARD, null];
        }

        $vatIdCheck = $this->vatIdChecks->forExemption($vatId);

        return [$this->rules->decide($storeCode, $deliveryCode, $billingCode, $vatId, $vatIdCheck->accepted), $vatIdCheck->record];
    }

    /**
     * The record every answer is made from and keeps.
     *
     * kind          domestic | intra_eu_exempt | export_exempt | standard | exempt | customer_exempt
     * exempt        true for the VAT-free kinds
     * label         the kind in words, for the back office
     * noteKey/note  the exemption note documents print ('' where none is due)
     * buyerVatId    the customer's VAT ID, normalized ('' if none)
     * sellerVatId   the store's VAT ID (Store Information)
     * deliveryCountryCode, storeCountryCode  ISO alpha-2 (XI for Northern Ireland), '' if unknown
     * euRules       whether the EU rules applied (false: store outside the EU, or an older order)
     * vatIdCheck    the VIES check of the VAT ID (the record of a VatIdCheck) where the decision needed
     *               one, or the one a document was made with; null otherwise
     * exemption     the customer's tax exemption (the record of a TaxExemption), null for none
     * exemptTaxes   the taxes it spares them when not all
     * taxationCountryCode  whose rate it pays (ConfigboxOss): the seller's country, the delivery country - '' where
     *                      no tax is due
     * oss           taxed at another member state's rate under the One-Stop Shop (declared in the OSS return)
     */
    protected function record(string $kind, string $vatId, ?object $store, string $deliveryCode, string $storeCode, ?TaxExemption $exemption = null): \stdClass
    {
        $labels = $this->kindLabels();
        $labels[''] = '';

        if (!isset($labels[$kind])) {
            $kind = TaxTreatment::STANDARD;
        }

        $noteKey = '';
        $note = '';

        if ($kind === TaxTreatment::INTRA_EU_EXEMPT) {
            $noteKey = 'TAX_TREATMENT_NOTE_INTRA_EU';
            $note = KText::_($noteKey, 'VAT-free intra-Community supply of goods according to Article 138 of Directive 2006/112/EC. The customer accounts for the VAT on the acquisition.');
        } elseif ($kind === TaxTreatment::EXPORT_EXEMPT) {
            $noteKey = 'TAX_TREATMENT_NOTE_EXPORT';
            $note = KText::_($noteKey, 'VAT-free export delivery according to Article 146 of Directive 2006/112/EC.');
        } elseif ($exemption !== null) {
            $noteKey = ($exemption->scopeTaxes === TaxExemptions::SCOPE_SECONDARY) ? 'TAX_EXEMPTION_NOTE_SECONDARY' : 'TAX_EXEMPTION_NOTE_ALL';
            $note = $exemption->note;
        }

        $exempt = in_array($kind, [TaxTreatment::INTRA_EU_EXEMPT, TaxTreatment::EXPORT_EXEMPT, TaxTreatment::EXEMPT, TaxTreatment::CUSTOMER_EXEMPT], true);
        $euRules = in_array($kind, [TaxTreatment::DOMESTIC, TaxTreatment::INTRA_EU_EXEMPT, TaxTreatment::EXPORT_EXEMPT], true)
            || (in_array($kind, [TaxTreatment::STANDARD, TaxTreatment::CUSTOMER_EXEMPT], true) && $this->rules->isEuCountry($storeCode));
        $storeRow = $this->row($store);
        // Whose rate it pays: the seller's country, the delivery country - '' where no tax is due
        $taxationCountryCode = $this->oneStopShop->getTaxationCountry($kind, $storeCode, $deliveryCode, $euRules);

        $result = new \stdClass();
        $result->kind = $kind;
        $result->exempt = $exempt;
        $result->label = $labels[$kind];
        $result->noteKey = $noteKey;
        $result->note = $note;
        $result->buyerVatId = $this->vatIdFormat->normalize($vatId);
        $result->sellerVatId = ($storeRow !== null) ? trim($storeRow->string('shopuid')) : '';
        $result->deliveryCountryCode = $deliveryCode;
        $result->storeCountryCode = $storeCode;
        $result->euRules = $euRules;
        $result->vatIdCheck = null;
        // The customer's tax exemption, and the taxes it spares them when not all
        $result->exemption = $exemption?->record;
        $result->exemptTaxes = ($exemption !== null && $exemption->scopeTaxes === TaxExemptions::SCOPE_SECONDARY && !$exempt) ? [TaxComponents::SECONDARY] : [];
        $result->taxationCountryCode = $taxationCountryCode;
        // Taxed at another member state's rate under the One-Stop Shop (declared in the OSS return)
        $result->oss = ($kind === TaxTreatment::STANDARD && $euRules && $taxationCountryCode !== ''
            && $taxationCountryCode !== $storeCode && $this->oneStopShop->isDistanceSale($storeCode, $deliveryCode)
            && $this->oneStopShop->getMode() !== OneStopShop::MODE_OFF);

        return $result;
    }

    /**
     * The rule for a store outside the EU: the countries' flags, as before 3.8.180 - except that a VAT ID exempts
     * nobody whose goods are delivered in the store's own country. The price rule (isVatFreeByOldPriceRule()) says
     * the same, so the price shown and the order agree. A store country flagged "VAT free" itself stays VAT-free.
     *
     * @param object|null $userRecord As forCustomer()
     */
    protected function isVatFreeByFlags(?object $userRecord, ?object $store, ?int $orderId = null): bool
    {
        $user = $this->row($userRecord) ?? new Row([]);
        $deliveryCountryId = $this->filled($user, 'shipping_country_id') ? $user->int('shipping_country_id') : $user->int('billing_country_id');
        $storeCountryId = $this->row($store)?->int('country_id') ?? 0;

        if ($storeCountryId !== 0 && $deliveryCountryId === $storeCountryId) {
            $country = $this->country($deliveryCountryId, $orderId);

            if ($country !== null && !$country->bool('vat_free')) {
                return false;
            }
        }

        return $this->isVatFreeByOldOrderRule($userRecord, $orderId);
    }

    /**
     * The price rule before 3.8.180 - for stores outside the EU. Its store-country exclusion also holds for a store
     * country that comes first in the list (array_search() returning 0).
     */
    protected function isVatFreeByOldPriceRule(int $countryId, string $vatId, ?object $store): bool
    {
        if (in_array($countryId, $this->ids($this->vatMarks->getIdsVatFree()), true)) {
            return true;
        }

        // '0' was never a VAT ID to this rule
        if ($vatId === '' || $vatId === '0') {
            return false;
        }

        $ids = $this->ids($this->vatMarks->getIdsInEuVatArea());
        $storeCountryId = $this->row($store)?->int('country_id') ?? 0;

        if ($storeCountryId !== 0) {
            $ids = array_diff($ids, [$storeCountryId]);
        }

        return in_array($countryId, $ids, true);
    }

    /**
     * @param int|null $orderId The order's frozen copy of the country comes first, where it has one
     */
    protected function country(int $countryId, ?int $orderId): ?Row
    {
        if ($countryId === 0) {
            return null;
        }

        if ($orderId) {
            $country = $this->row($this->orderPlaces->getCountry($countryId, $orderId));

            if ($country !== null) {
                return $country;
            }
        }

        return $this->row($this->countries->get($countryId));
    }

    /**
     * @param mixed $record What a class from before the namespaces gave: a record, or nothing in one of its ways
     */
    protected function row(mixed $record): ?Row
    {
        return is_object($record) ? Row::of($record) : null;
    }

    /**
     * @return bool Whether a field has a value that counts: not missing, not empty, not 0 (also as text)
     */
    protected function filled(Row $row, string $name): bool
    {
        return !empty($row->raw($name));
    }

    /**
     * @param mixed $ids Ids as the cache gives them: numbers as text
     * @return list<int>
     */
    protected function ids(mixed $ids): array
    {
        $numbers = [];

        foreach (is_array($ids) ? $ids : [] as $id) {
            if (is_scalar($id)) {
                $numbers[] = (int) $id;
            }
        }

        return $numbers;
    }
}
