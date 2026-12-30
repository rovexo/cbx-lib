<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * Whether a party's company may place binding orders - and why not.
 *
 * A party that is no partner's is not restricted by this at all: the question only exists for sales partners.
 * Two things can stand in the way, in this order: the store did not allow the company to order at all (or it
 * is not active), or its quotes are priced on request - then nothing in its cart has a price the store
 * released, so it orders by accepting a quote once the store released its prices, never from the cart.
 */
class PartnerOrderRights
{
    public function __construct(protected Partners $partners, protected PartnerPricingModes $pricingModes)
    {
    }

    /**
     * Whether a party's company may place binding orders at all - accept a quote, or order (as opposed to
     * quotes only). Whether it may order straight from the cart is mayOrderDirectly().
     */
    #[LegacyName('ConfigboxCommerce2Partner::mayPlaceOrders')]
    public function mayPlaceOrders(int $partyId): bool
    {
        return $this->getPermissionBlocker($partyId) === '';
    }

    /**
     * Whether a party's company may order straight from the cart (add to cart, checkout, place_order): it may
     * place orders and its prices are not on request.
     */
    #[LegacyName('ConfigboxCommerce2Partner::mayOrderDirectly')]
    public function mayOrderDirectly(int $partyId): bool
    {
        return $this->getBlocker($partyId) === '';
    }

    /**
     * Why a party's company may not place an order at all (also not by accepting a quote): the store did not
     * allow it to order, or it is not active.
     *
     * @return string '' when it may, else the sentence to show
     */
    #[LegacyName('ConfigboxCommerce2Partner::getPermissionOrderBlocker')]
    public function getPermissionBlocker(int $partyId): string
    {
        $partner = Row::of($this->partners->getOfParty($partyId));

        if ($partner === null) {
            return '';
        }

        if ($partner->raw('status') !== Partners::STATUS_APPROVED || $partner->int('may_place_orders') !== 1) {
            return KText::_('COMMERCE2_PARTNER_MAY_NOT_ORDER', 'Your company can raise quotes, but the store has not enabled it to place orders. Ask the store to turn the quote into an order.');
        }

        return '';
    }

    /**
     * Why a party's company may not order straight from the cart - the one answer the storefront, the checkout
     * and the assistants' place_order give.
     *
     * @return string '' when it may order from the cart, else the sentence to show
     */
    #[LegacyName('ConfigboxCommerce2Partner::getOrderBlocker')]
    public function getBlocker(int $partyId): string
    {
        $blocker = $this->getPermissionBlocker($partyId);

        return ($blocker !== '') ? $blocker : $this->getPricingBlocker($partyId);
    }

    /**
     * The second reason of getBlocker() alone: the company's quotes are priced on request. Holds for every
     * order straight from the cart, also one the company places for itself.
     *
     * @return string '' or the sentence to show
     */
    #[LegacyName('ConfigboxCommerce2Partner::getPricingOrderBlocker')]
    public function getPricingBlocker(int $partyId): string
    {
        $partner = $this->partners->getOfParty($partyId);

        if ($partner === null || $this->pricingModes->getEffective($partner) !== PartnerPricingModes::ON_REQUEST) {
            return '';
        }

        return KText::_('COMMERCE2_PARTNER_PRICES_ON_REQUEST_NO_ORDER', 'Your company gets its prices from the store on request, so it cannot order straight from the cart. Request a quote - once the store has released its prices, you can accept it as your order.');
    }
}
