<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Store\Places\Countries;

/**
 * The VAT ID a customer types into the address form: whether it may be kept. For the classic customer form and for
 * stores' own code - the check itself is VatIdChecks'.
 */
class CustomerVatIdChecks
{
    public function __construct(
        protected VatIdChecks $checks,
        protected VatIdFormat $format,
        protected Countries $countries
    ) {
    }

    /**
     * Why a customer's VAT ID may not be kept: VIES says it is not valid, or it is an EU ID of the wrong shape.
     * An ID VIES could not answer for may be kept: it is checked again when it matters, and until it is confirmed
     * no VAT exemption rests on it.
     *
     * @param int $billingCountryId Its country code is put in front of an EU ID typed without one; 0 for none
     * @return string|null The reason in the customer's words; null when the ID may be kept
     */
    #[LegacyName('ConfigboxUserHelper::checkVatIn')]
    public function getRefusal(string $vatId, int $billingCountryId): ?string
    {
        $country = ($billingCountryId !== 0) ? Row::of($this->countries->get($billingCountryId)) : null;
        $vatId = $this->format->completeWithCountry($vatId, ($country !== null) ? $country->string('country_2_code') : '');

        $result = $this->checks->check($vatId, 'customer');

        if ($result === null) {
            return null;
        }

        if ($result->status === VatIdCheckResult::INVALID) {
            return KText::_('VAT_ID_FORM_INVALID', 'The EU\'s VIES service does not confirm this VAT ID as valid. Please check it, or leave the field empty.');
        }

        if ($result->status === VatIdCheckResult::BAD_INPUT) {
            return KText::_('VAT_ID_FORM_BAD_INPUT', 'This is not a VAT ID of its country. It begins with the country code, for example DE123456789.');
        }

        return null;
    }

    /**
     * Whether a customer's VAT ID may be kept (getRefusal() says why not).
     */
    public function mayKeep(string $vatId, int $billingCountryId): bool
    {
        return $this->getRefusal($vatId, $billingCountryId) === null;
    }
}
