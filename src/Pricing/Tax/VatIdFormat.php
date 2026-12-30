<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * How a VAT ID of an EU member state is written: its country prefix and the shape of what follows.
 *
 * Nothing is looked up here. Whether an ID that is shaped right is valid is a question for VIES (VatIdChecks);
 * whether it frees a sale from VAT is decided by TaxTreatmentRules.
 */
class VatIdFormat
{
    /** The shape of a VAT ID after its prefix, per prefix (as published for VIES). */
    public const PATTERNS = [
        'AT' => 'U\d{8}', 'BE' => '[01]\d{9}', 'BG' => '\d{9,10}', 'HR' => '\d{11}', 'CY' => '\d{8}[A-Z]',
        'CZ' => '\d{8,10}', 'DK' => '\d{8}', 'EE' => '\d{9}', 'FI' => '\d{8}', 'FR' => '[0-9A-HJ-NP-Z]{2}\d{9}',
        'DE' => '\d{9}', 'EL' => '\d{9}', 'HU' => '\d{8}', 'IE' => '(\d{7}[A-W][A-IW]?|\d[A-Z+*]\d{5}[A-W])',
        'IT' => '\d{11}', 'LV' => '\d{11}', 'LT' => '(\d{9}|\d{12})', 'LU' => '\d{8}', 'MT' => '\d{8}',
        'NL' => '\d{9}B\d{2}', 'PL' => '\d{10}', 'PT' => '\d{9}', 'RO' => '\d{2,10}', 'SK' => '\d{10}',
        'SI' => '\d{8}', 'ES' => '[0-9A-Z]\d{7}[0-9A-Z]', 'SE' => '\d{12}', 'XI' => '(\d{9}|\d{12}|GD\d{3}|HA\d{3})',
    ];

    /** The prefixes VIES checks: the member states', with EL for Greece, and XI for Northern Ireland. */
    public const VIES_PREFIXES = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'EL', 'HU', 'IE', 'IT', 'LV', 'LT',
        'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'XI',
    ];

    /**
     * Spaces, dots and dashes out, upper case - the one normaliser, for the tax treatment and the VAT ID check.
     */
    #[LegacyName('ConfigboxTaxTreatment::normalizeVatId')]
    #[LegacyName('ConfigboxVatIdValidation::normalize')]
    public function normalize(string $vatId): string
    {
        return strtoupper((string) preg_replace('/[\s.\-]/', '', $vatId));
    }

    /**
     * @return bool Whether a VAT ID is shaped right for its prefix (EL for Greece, XI for Northern Ireland)
     */
    #[LegacyName('ConfigboxTaxTreatment::isWellFormedVatId')]
    public function isWellFormed(string $vatId): bool
    {
        $vatId = $this->normalize($vatId);
        $prefix = substr($vatId, 0, 2);

        if (!isset(self::PATTERNS[$prefix])) {
            return false;
        }

        return (bool) preg_match('/^' . self::PATTERNS[$prefix] . '$/', substr($vatId, 2));
    }

    /**
     * @param string $countryCode ISO alpha-2 (XI for Northern Ireland)
     * @return string The prefix the country's VAT IDs carry: the ISO code, except Greece (EL)
     */
    #[LegacyName('ConfigboxTaxTreatment::vatPrefixForCountry')]
    public function prefixForCountry(string $countryCode): string
    {
        return ($countryCode === 'GR') ? 'EL' : $countryCode;
    }

    /**
     * @return array{0: string, 1: string} The prefix (two letters, '' when the ID starts with none) and the number
     *                                      (the rest), of the normalised ID
     */
    #[LegacyName('ConfigboxVatIdValidation::split')]
    public function split(string $vatId): array
    {
        $vatId = $this->normalize($vatId);

        if (preg_match('/^[A-Z]{2}/', $vatId)) {
            return [substr($vatId, 0, 2), substr($vatId, 2)];
        }

        return ['', $vatId];
    }

    /**
     * @return bool Whether VIES checks IDs with this prefix
     */
    #[LegacyName('ConfigboxVatIdValidation::isViesPrefix')]
    public function isViesPrefix(string $prefix): bool
    {
        return in_array($prefix, self::VIES_PREFIXES, true);
    }

    /**
     * An EU VAT ID typed without its country prefix gets the prefix of the customer's country (Greece: EL). An ID
     * that has a prefix, or a country outside the EU, stays as typed.
     *
     * @param string $vatId As typed
     * @param string $countryCode ISO alpha-2 of the customer's (billing) country; XI for Northern Ireland
     */
    #[LegacyName('ConfigboxVatIdValidation::completeWithCountry')]
    public function completeWithCountry(string $vatId, string $countryCode): string
    {
        $vatId = trim($vatId);
        $countryCode = strtoupper(trim($countryCode));

        if ($vatId === '' || preg_match('/^[A-Za-z]{2}/', $vatId)) {
            return $vatId;
        }

        $prefix = $this->prefixForCountry($countryCode);

        // Austrian IDs begin with U - an ID that starts with a letter other than a prefix is completed too
        return $this->isViesPrefix($prefix) ? $prefix . $vatId : $vatId;
    }
}
