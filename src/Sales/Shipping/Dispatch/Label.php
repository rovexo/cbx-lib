<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

/**
 * A label a carrier made.
 */
class Label
{
    /**
     * @param string     $reference What the carrier wants to hear when the label is cancelled
     * @param string     $carrier   Who carries it ("DHL"), not the service that sold the label
     * @param float|null $price     What the carrier charges, null where it does not say
     * @param string     $image     The label as a PNG
     * @param string     $customsPdf The customs papers, '' for none
     */
    public function __construct(
        public readonly string $reference,
        public readonly string $trackingNumber,
        public readonly string $carrier,
        public readonly ?float $price,
        public readonly string $currency,
        public readonly string $image,
        public readonly string $customsPdf = ''
    ) {
    }
}
