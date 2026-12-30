<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The taxes of a host that sells the products itself and works out their tax (Magento). Only such a host has it:
 * `Cbx::container()->has(HostTaxes::class)`.
 *
 * CBX asks for every price it works out. The answers come from what the host has stored, without anything that asks CBX
 * back on the way: where loading a product of the host's fires events, and a listener asks CBX for the product, the
 * question would come round again.
 */
interface HostTaxes
{
    /**
     * @return bool Whether the host sells this ConfigBox product as this product of its own
     */
    #[PlatformMethod('isHostProductOf')]
    public function isSoldAs(int $cbProductId, int $hostProductId): bool;

    /**
     * @return float|null What the host charges the customer of this request on its product, percent; null for a product
     *                    it does not have
     */
    #[PlatformMethod('getHostProductTaxRate')]
    public function getTaxRateOf(int $hostProductId): ?float;
}
