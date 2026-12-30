<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Parcels;

/**
 * Length, width and height, all in one unit (whoever holds it says which). A side of 0 is not known.
 */
class Size
{
    public function __construct(
        public readonly float $length = 0.0,
        public readonly float $width = 0.0,
        public readonly float $height = 0.0
    ) {
    }

    /** @return bool Whether all three sides are known: carriers price nothing with fewer */
    public function isComplete(): bool
    {
        return $this->length > 0 && $this->width > 0 && $this->height > 0;
    }

    /** @return array{0: float, 1: float, 2: float} The sides, longest first */
    public function sorted(): array
    {
        $sides = [$this->length, $this->width, $this->height];
        \rsort($sides);
        [$longest, $middle, $shortest] = $sides;

        return [$longest, $middle, $shortest];
    }

    /** @return float The longest side plus twice the other two: what carriers limit as "length plus girth" */
    public function lengthPlusGirth(): float
    {
        [$longest, $middle, $shortest] = $this->sorted();

        return $longest + 2 * ($middle + $shortest);
    }

    public function volume(): float
    {
        return $this->length * $this->width * $this->height;
    }

    public function map(callable $convert): self
    {
        return new self((float) $convert($this->length), (float) $convert($this->width), (float) $convert($this->height));
    }
}
