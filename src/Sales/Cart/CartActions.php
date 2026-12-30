<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Cart;

use ConfigboxBuyingOptions;
use ConfigboxConfiguratorApiHelper;
use ConfigboxSavedCarts;
use KenedoObserver;
use Rovexo\CbxCore\Customer\Parties\RequestParty;
use Rovexo\CbxCore\Customer\Partners\PartnerOrderRights;
use Rovexo\CbxCore\Customer\Permissions\CustomerGroupPermissions;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;

/**
 * Whether something may be done with a cart or with a classic order record right now: edit it, add to it, save
 * it, check it out, ask for a quotation, go back to the cart, place the order, remove it.
 *
 * The cart's buttons ask, and every task behind a button asks again: a button that is not shown must not work for
 * somebody who knows its address.
 *
 * The answer is "yes" unless one of these says no, in this order:
 *
 *  1. the kept copy of a saved cart is opened, never worked in;
 *  2. a customer whose prices come with a quote does not check out and gets no classic quotation;
 *  3. a cart whose price nobody was shown is not checked out;
 *  4. once Commerce is live its checkout takes the place of the classic one, and a sales partner that may not
 *     place orders raises quotes only;
 *  5. the classic quotation goes with its button;
 *  6. the customer group's switches (CustomerGroupPermissions);
 *  7. an observer of `onConfigBoxGetActionPermission` (the order's status, a store's own rule): any of them
 *     answering FALSE refuses. The event gets the action and the record, both by reference.
 */
class CartActions
{
    /** The actions that change a cart: not for the kept copy of a saved cart */
    protected const CHANGES_THE_CART = ['editOrder', 'addToOrder', 'checkoutOrder', 'requestQuote', 'saveOrder', 'removeCart'];

    public function __construct(
        protected CustomerGroupPermissions $groupPermissions,
        protected CommerceMode $commerceMode,
        protected RequestParty $requestParty,
        protected PartnerOrderRights $orderRights
    ) {
    }

    /**
     * @param string $action editOrder | addToOrder | saveOrder | checkoutOrder | requestQuote | removeCart |
     *                       goBackToCart | placeOrder | removeOrderRecord, or what an observer knows
     * @param mixed $cart The cart's details (ConfigboxModelCart::getCartDetails()) or an order record: the record
     *                    the action is about. Anything else is passed to the observers as it is.
     */
    #[LegacyName('ConfigboxPermissionHelper::isPermittedAction')]
    public function isPermitted(string $action, mixed $cart): bool
    {
        // The kept copy of a saved cart is opened (ConfigboxSavedCarts::open()), never worked in. An order record
        // names its cart in cart_id, a cart does not.
        if (\in_array($action, self::CHANGES_THE_CART, true) && $this->isKeptCopy($cart)) {
            return false;
        }

        // A customer whose prices come with a quote neither checks out (there is no price to order at yet) nor gets
        // the classic quotation, which prints the calculated prices. They request a Commerce quote instead - see
        // ConfigboxConfiguratorApiHelper::mayOrderWithoutQuote().
        if (($action === 'checkoutOrder' || $action === 'requestQuote') && !ConfigboxConfiguratorApiHelper::mayOrderWithoutQuote()) {
            return false;
        }

        // A cart whose price nobody was shown is not checked out; with Commerce on its quote is the Commerce one,
        // with Commerce off the classic quotation waits for the store (controllers rfq and quotation).
        if (
            ($action === 'checkoutOrder' || ($action === 'requestQuote' && $this->commerceMode->isEnabled()))
            && $this->needsStorePrice($cart)
        ) {
            return false;
        }

        // Once Commerce is live its checkout takes the place of the classic one, and a sales partner whose company
        // may not place orders (its "May place orders") raises quotes only.
        if (
            $action === 'checkoutOrder' && $this->commerceMode->isEnabled()
            && ($this->commerceMode->isLive() || !$this->orderRights->mayPlaceOrders((int) $this->requestParty->getId()))
        ) {
            return false;
        }

        // The classic quotation goes with its button: where the cart asks for a Commerce quote instead (Commerce
        // live, or on trial without the classic buttons), its address does not answer either.
        if ($action === 'requestQuote' && !$this->commerceMode->showsClassicCartButtons()) {
            return false;
        }

        if ($action === 'checkoutOrder' && !$this->groupPermissions->mayCheckOut()) {
            return false;
        }

        if ($action === 'requestQuote' && !$this->groupPermissions->mayRequestQuotations()) {
            return false;
        }

        if ($action === 'saveOrder' && !$this->groupPermissions->maySaveCarts()) {
            return false;
        }

        $answers = KenedoObserver::triggerEvent('onConfigBoxGetActionPermission', [&$action, &$cart]);

        foreach (\is_array($answers) ? $answers : [] as $answer) {
            if ($answer === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether nobody was shown the price of the cart or order record, so that the store has to name one first.
     *
     * What came is handed on as it came: the cart of an id that is not there comes as NULL, and the observers of
     * onConfigBoxCartNeedsStorePrice have always been handed that. The rule itself reads it as a record without
     * anything in it.
     */
    protected function needsStorePrice(mixed $cart): bool
    {
        /** @var object $cart Says the rule's description; callers also pass NULL */
        return (bool) ConfigboxBuyingOptions::needsStorePrice($cart);
    }

    /**
     * Whether the record is a cart (not an order record) that is the kept copy of a saved cart.
     */
    protected function isKeptCopy(mixed $cart): bool
    {
        if (!\is_object($cart) || isset($cart->cart_id) || empty($cart->id)) {
            return false;
        }

        // What is no plain value counted as cart 1 before (PHP's cast of a list)
        return (bool) ConfigboxSavedCarts::isKeptCopy(\is_scalar($cart->id) ? (int) $cart->id : 1);
    }
}
