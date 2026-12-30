<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The EU's VAT rules for goods, for a seller in an EU member state - which is what a configurator sells.
 *
 *   domestic         The goods are delivered in the seller's own country: VAT, VAT ID or not.
 *   intra_eu_exempt  Delivered to ANOTHER member state, to a buyer with a VAT ID of a member state other
 *                    than the seller's, matching the buyer's country (Greece: EL; Northern Ireland: XI).
 *                    VAT-free intra-Community supply, Article 138 Directive 2006/112/EC.
 *   export_exempt    Delivered outside the EU (Switzerland, Norway, Great Britain ...): VAT-free export,
 *                    Article 146 Directive 2006/112/EC, VAT ID or not.
 *   standard         Delivered to another member state without a usable VAT ID (a consumer, or an ID
 *                    whose prefix does not match the buyer's country): VAT.
 *
 * The DELIVERY country decides. EU membership comes from the ISO codes below, not from the countries'
 * "In EU VAT area" / "VAT free" flags - the shipped country list has those wrong for several countries
 * (Germany outside, Switzerland inside ...).
 *
 * Nothing is looked up here: no store, no country list, no VIES. TaxTreatments asks with what it read.
 *
 * @see docs/technical/com_configbox_tax_treatment.md
 */
class TaxTreatmentRules
{
    /** The EU member states (ISO 3166 alpha-2), plus XI - Northern Ireland, inside the EU's VAT rules for goods. */
    public const EU_COUNTRIES = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT',
        'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'XI',
    ];

    public function __construct(protected VatIdFormat $vatIdFormat)
    {
    }

    /**
     * @param string $countryCode ISO alpha-2 (XI for Northern Ireland)
     */
    #[LegacyName('ConfigboxTaxTreatment::isEuCountry')]
    public function isEuCountry(string $countryCode): bool
    {
        return $countryCode !== '' && in_array($countryCode, self::EU_COUNTRIES, true);
    }

    /**
     * The kind of a sale under the EU rules.
     *
     * @param string $storeCode The seller's country, a member state (ISO alpha-2, XI for Northern Ireland)
     * @param string $deliveryCode Where the goods go, '' when not known
     * @param string $billingCode The buyer's country, '' for the delivery country
     * @param string $vatId The buyer's VAT ID as typed, '' for none
     * @param bool $vatIdAccepted Whether the VAT ID's check allows an intra-Community exemption (valid, or not
     *                            verified under the policy "accept and flag") - the caller asks, this stays pure
     * @return string TaxTreatment::DOMESTIC, INTRA_EU_EXEMPT, EXPORT_EXEMPT or STANDARD
     */
    public function decide(string $storeCode, string $deliveryCode, string $billingCode, string $vatId, bool $vatIdAccepted): string
    {
        if ($deliveryCode === '') {
            return TaxTreatment::STANDARD;
        }

        if ($deliveryCode === $storeCode) {
            return TaxTreatment::DOMESTIC;
        }

        if (!$this->isEuCountry($deliveryCode)) {
            return TaxTreatment::EXPORT_EXEMPT;
        }

        $vatId = $this->vatIdFormat->normalize($vatId);

        if ($vatId === '' || !$this->vatIdFormat->isWellFormed($vatId)) {
            return TaxTreatment::STANDARD;
        }

        $prefix = substr($vatId, 0, 2);
        // The buyer's VAT ID must be of the buyer's country - and that must not be the seller's.
        $buyerCode = ($billingCode !== '') ? $billingCode : $deliveryCode;

        if (
            $prefix !== $this->vatIdFormat->prefixForCountry($buyerCode)
            || $prefix === $this->vatIdFormat->prefixForCountry($storeCode)
            || !$this->isEuCountry($buyerCode)
        ) {
            return TaxTreatment::STANDARD;
        }

        // Not confirmed by VIES: VAT is charged
        if (!$vatIdAccepted) {
            return TaxTreatment::STANDARD;
        }

        return TaxTreatment::INTRA_EU_EXEMPT;
    }
}
