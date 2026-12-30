<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierRate;

/**
 * A service an order's parcels can go with, and what the carrier charges the store for all of them.
 */
class LabelOffer
{
    public function __construct(public readonly int $accountId, public readonly string $accountTitle, public readonly CarrierRate $rate, public readonly bool $test = false)
    {
    }

    /** @return string What a form sends back for it */
    public function getKey(): string
    {
        return $this->accountId . '|' . $this->rate->service;
    }

    /** @return string "USPS, Ground Advantage" */
    public function getTitle(): string
    {
        return ($this->rate->carrier !== '' && !\str_contains(\mb_strtolower($this->rate->title), \mb_strtolower($this->rate->carrier)))
            ? $this->rate->carrier . ', ' . $this->rate->title
            : $this->rate->title;
    }
}
