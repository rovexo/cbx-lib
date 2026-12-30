<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

/**
 * Something that offers delivery options: the store's shipping methods (ShippingMethodOptions), or a store's own
 * kind - a class in `<customization>/src/Sales/Delivery/Sources/` (`CbxCustom\Sales\Delivery\Sources\...`) that
 * implements this, for example to ask a carrier for live prices.
 *
 * An option's `net` is the price before tax and its `taxClassId` the store's tax class: the service taxes it for
 * the delivery country (a pick-up for the store's).
 */
interface DeliveryOptionSource
{
    /**
     * @return list<DeliveryOption> The options for the context's address and weight; none where the source has none
     */
    public function getOptions(DeliveryContext $context): array;
}
