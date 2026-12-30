<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Parcels;

/**
 * The store's weight or length unit is a text no conversion is known for.
 */
class UnknownUnit extends \InvalidArgumentException
{
    public function __construct(public readonly string $unit)
    {
        parent::__construct('Unknown unit "' . $unit . '"');
    }
}
