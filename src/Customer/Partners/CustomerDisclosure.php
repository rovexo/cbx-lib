<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use ConfigboxCommerceEnums;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * Whether a sales partner's documents must name the customer they are for.
 *
 * A sales partner sells on: what it quotes and orders is for a customer of its own. The store decides whether
 * it wants to know who - per partner, with a store-wide default:
 *   required  every document of the partner names one of the customers it keeps here
 *   optional  the partner may leave the customer out; the document then says so
 */
class CustomerDisclosure
{
    public const REQUIRED = 'required';
    public const OPTIONAL = 'optional';

    /** The Commerce setting with the store's default */
    public const SETTING = 'partner_customer_disclosure';

    public function __construct(protected CommerceSettings $settings, protected Partners $partners)
    {
    }

    /**
     * @return string required | optional - the store's default
     */
    #[LegacyName('ConfigboxCommerce2Partner::getStoreCustomerDisclosure')]
    public function getOfStore(): string
    {
        $mode = $this->settings->get(self::SETTING, self::REQUIRED);

        return ($mode !== null && $this->isMode($mode)) ? $mode : self::REQUIRED;
    }

    /**
     * @param object|null $partner A row of #__cbx_company
     * @return string required | optional - the partner's own setting, else the store's
     */
    #[LegacyName('ConfigboxCommerce2Partner::getCustomerDisclosure')]
    public function getOf(?object $partner): string
    {
        $mode = ($partner !== null) ? ($partner->customer_disclosure ?? null) : null;

        if ($mode !== null && $this->isMode($mode)) {
            return \is_scalar($mode) ? (string) $mode : '';
        }

        return $this->getOfStore();
    }

    /**
     * Whether a document this person raises WITHOUT naming a customer is one "for an undisclosed customer" -
     * and whether that is allowed at all. Somebody who is not an approved partner's buys for themselves, and
     * nothing is undisclosed.
     *
     * @return bool true when the document is for a customer the partner does not disclose
     * @throws KenedoValidationException When the partner has to name the customer and did not
     */
    #[LegacyName('ConfigboxCommerce2Partner::resolveUndisclosedCustomer')]
    public function resolveUndisclosed(int $authorPartyId, int $customerPartyId): bool
    {
        if ($authorPartyId !== $customerPartyId) {
            return false;
        }

        $partner = $this->partners->getApprovedOfParty($authorPartyId);

        if ($partner === null) {
            return false;
        }

        if ($this->getOf($partner) === self::OPTIONAL) {
            return true;
        }

        throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_CUSTOMER_REQUIRED', 'Quotes and orders of a sales partner name the customer they are for. Please choose one of your customers, or add the customer first.'));
    }

    /**
     * Whether a value is one of the two modes (inherit, on a partner, is none: the store's default counts).
     */
    protected function isMode(mixed $mode): bool
    {
        return (bool) ConfigboxCommerceEnums::isValid('customerDisclosure', $mode);
    }
}
