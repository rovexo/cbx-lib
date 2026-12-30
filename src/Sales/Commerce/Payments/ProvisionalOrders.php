<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use ConfigboxCommerce2Provisional;

/**
 * What a payment asks about an order that waits for its online payment (a provisional order: invisible, without
 * its number): whether an order is one, the promotion to the order it becomes, and what follows the promotion.
 *
 * It asks the class from before the namespaces (ConfigboxCommerce2Provisional). A store replaces this class with
 * `CbxCustom\Sales\Commerce\Payments\ProvisionalOrders`.
 */
class ProvisionalOrders
{
    /**
     * @param object $order A row of `#__cbx_order`
     */
    public function isProvisional(object $order): bool
    {
        return (bool) ConfigboxCommerce2Provisional::isProvisional($order);
    }

    /**
     * Claims a provisional order for its promotion, inside the caller's transaction: of several outcomes arriving
     * at once only one wins it. The order gets the store's next number and is placed now.
     *
     * @return bool Whether this call promoted it
     */
    public function claim(int $orderId): bool
    {
        return (bool) ConfigboxCommerce2Provisional::claim($orderId);
    }

    /**
     * After a promotion is committed: the cart closes, the store hears of the order, its mails are noted.
     */
    public function finishPromotion(int $orderId): void
    {
        ConfigboxCommerce2Provisional::finishPromotion($orderId);
    }
}
