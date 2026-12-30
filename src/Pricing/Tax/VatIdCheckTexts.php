<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The words of the VAT ID check: what a status is called in the back office, what the customer is told, and the
 * hint whether the name VIES has on record is the customer's company.
 */
class VatIdCheckTexts
{
    /**
     * @return array<string, string> status => label in the store owner's words
     */
    #[LegacyName('ConfigboxVatIdValidation::getStatusLabels')]
    public function getStatusLabels(): array
    {
        return [
            VatIdCheckResult::VALID => KText::_('VAT_ID_STATUS_VALID', 'Confirmed by VIES'),
            VatIdCheckResult::INVALID => KText::_('VAT_ID_STATUS_INVALID', 'Not valid according to VIES'),
            VatIdCheckResult::UNAVAILABLE => KText::_('VAT_ID_STATUS_UNAVAILABLE', 'Not verified – VIES didn\'t answer'),
            VatIdCheckResult::BAD_INPUT => KText::_('VAT_ID_STATUS_BAD_INPUT', 'Not a VAT ID of that country'),
            VatIdCheckResult::UNSUPPORTED => KText::_('VAT_ID_STATUS_UNSUPPORTED', 'Cannot be checked automatically'),
            VatIdCheckResult::UNCHECKED => KText::_('VAT_ID_STATUS_UNCHECKED', 'Not checked yet'),
        ];
    }

    /**
     * @return string The status in the store owner's words; a status that is none of VatIdCheckResult's as it came
     */
    #[LegacyName('ConfigboxVatIdValidation::getStatusLabel')]
    public function getStatusLabel(string $status): string
    {
        return $this->getStatusLabels()[$status] ?? $status;
    }

    /**
     * What the customer is told about their VAT ID, in plain words - '' when there is nothing to say (confirmed, or
     * no check was needed).
     */
    #[LegacyName('ConfigboxVatIdValidation::getCustomerMessage')]
    public function getCustomerMessage(?VatIdCheck $check): string
    {
        if ($check === null || in_array($check->status, [VatIdCheckResult::VALID, VatIdCheckResult::UNSUPPORTED], true)) {
            return '';
        }

        switch ($check->status) {
            case VatIdCheckResult::INVALID:
                return sprintf(KText::_('VAT_ID_CUSTOMER_INVALID', 'Your VAT ID %s is not confirmed as valid by the EU\'s VIES service, so VAT is charged. Please check the number, or ask your tax office whether it is registered for trade within the EU.'), $check->vatId);
            case VatIdCheckResult::BAD_INPUT:
                return sprintf(KText::_('VAT_ID_CUSTOMER_BAD_INPUT', 'Your VAT ID %s doesn\'t have the form of a VAT ID of its country, so VAT is charged. Please check it – it begins with the country code, for example DE123456789.'), $check->vatId);
            default:
                return $check->accepted
                    ? sprintf(KText::_('VAT_ID_CUSTOMER_UNAVAILABLE_ACCEPTED', 'The EU\'s VIES service couldn\'t confirm your VAT ID %s just now. The order is VAT-free on condition that the VAT ID is confirmed; we check it again shortly.'), $check->vatId)
                    : sprintf(KText::_('VAT_ID_CUSTOMER_UNAVAILABLE', 'The EU\'s VIES service couldn\'t confirm your VAT ID %s just now, so VAT is charged. We check it again shortly; if it is confirmed, the store can correct the invoice.'), $check->vatId);
        }
    }

    /**
     * Whether the name VIES has for the ID looks like the customer's company name - a hint for the admin only. True
     * also when VIES discloses no name (Germany never does) or there is no company name to compare.
     */
    #[LegacyName('ConfigboxVatIdValidation::nameMatches')]
    public function nameMatches(string $viesName, string $companyName): bool
    {
        $vies = $this->simplifyName($viesName);
        $company = $this->simplifyName($companyName);

        if ($vies === '' || $company === '') {
            return true;
        }

        return (mb_strpos($vies, $company) !== false || mb_strpos($company, $vies) !== false);
    }

    /**
     * @return string A company name without its legal form, in lower case, letters and digits only
     */
    protected function simplifyName(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = (string) preg_replace('/\b(gmbh|ag|kg|ohg|ug|mbh|co|sarl|sas|sa|srl|spa|bv|nv|ltd|limited|plc|oy|ab|as|aps|sp\s*z\s*o\s*o|s\s*r\s*o|kft|d\s*o\s*o|e\s*u)\b/u', ' ', $name);

        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $name);
    }
}
