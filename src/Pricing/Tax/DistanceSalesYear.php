<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

/**
 * A calendar year's cross-border sales to consumers in other member states, as DistanceSalesThreshold counted them.
 */
class DistanceSalesYear
{
    /**
     * @param float $total EUR, net
     * @param string $passedOn Y-m-d of the sale that took the running total past the threshold, '' when the year did
     *                         not pass it
     */
    public function __construct(public readonly float $total, public readonly string $passedOn)
    {
    }

    /**
     * @return object {total, passedOn}: what the code from before the namespaces works with
     */
    public function toRecord(): object
    {
        return (object) ['total' => $this->total, 'passedOn' => $this->passedOn];
    }
}
