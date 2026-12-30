<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

/**
 * What a carrier wants for a pick-up.
 */
class PickupOffer
{
    /**
     * @param string     $reference What the module needs to book it
     * @param float|null $price     Null where the carrier names none before it comes
     */
    public function __construct(public readonly string $reference, public readonly ?float $price, public readonly string $currency)
    {
    }
}
