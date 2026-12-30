<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Parcels;

/**
 * What one choice does to the size of a piece: an answer's own numbers, or what the calculations of an answer or of a
 * question without answers came to. A side of 0 leaves that side alone.
 */
class SizeChange
{
    /** The piece grows by it: a drawer unit below the desk */
    public const ADDS = 'adds';

    /** The piece is at least that large: a lamp 180 cm high beside a desk 75 cm high makes the piece 180, not 255 */
    public const AT_LEAST = 'at_least';

    public function __construct(public readonly Size $size, public readonly string $mode = self::ADDS)
    {
    }
}
