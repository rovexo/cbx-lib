<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

/**
 * The labels an order's open parcels could get.
 */
class LabelPlan
{
    /** Why no label can be bought */
    public const NO_SIZE = 'no_size';
    public const NO_CUSTOMS = 'no_customs';
    public const NO_PRICE = 'no_price';
    public const NO_ADDRESS = 'no_address';
    public const PICKUP = 'pickup';
    public const NOTHING = 'nothing';

    /**
     * @param list<Package>    $packages The parcels without a label
     * @param list<LabelOffer> $offers   The cheapest first
     * @param LabelOffer|null  $chosen   What the buyer chose where it is still offered, else the cheapest
     * @param bool             $isBuyersChoice
     * @param string           $problem  '' where labels can be bought, else one of the constants
     * @param string           $detail   The carrier's own words
     */
    public function __construct(
        public readonly DispatchOrder $order,
        public readonly array $packages,
        public readonly array $offers = [],
        public readonly ?LabelOffer $chosen = null,
        public readonly bool $isBuyersChoice = false,
        public readonly string $problem = '',
        public readonly string $detail = ''
    ) {
    }

    public function find(string $key): ?LabelOffer
    {
        foreach ($this->offers as $offer) {
            if ($offer->getKey() === $key) {
                return $offer;
            }
        }

        return null;
    }
}
