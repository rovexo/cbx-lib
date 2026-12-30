<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use Rovexo\CbxCore\Sales\Shipping\Carriers\Address;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Parcel;

/**
 * One parcel a label is wanted for.
 */
class LabelRequest
{
    /**
     * @param string                  $service     The carrier's code of the service, as its rates have it
     * @param float                   $price       The most the label may cost, in $currency: what the staff agreed to for
     *                                             the order's parcels together. The module refuses a dearer one
     * @param string                  $orderNumber For the label
     * @param string                  $reference   Unique for this parcel of this store and equal when it is tried again
     * @param CustomsDeclaration|null $customs     Null within a customs area
     */
    public function __construct(
        public readonly Address $from,
        public readonly Address $to,
        public readonly Parcel $parcel,
        public readonly string $service,
        public readonly float $price,
        public readonly string $currency,
        public readonly string $orderNumber,
        public readonly string $reference,
        public readonly ?CustomsDeclaration $customs = null
    ) {
    }
}
