<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use Rovexo\CbxCore\Sales\Shipping\Parcels\Parcel;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Size;

/**
 * A parcel of an order: what is in it, how large and heavy it is, and how it travels.
 */
class Package
{
    /** Being packed: what somebody has put together so far */
    public const DRAFT = 'draft';

    /** Packed and waiting for the carrier */
    public const PACKED = 'packed';

    /** Gone: the carrier or the customer has it */
    public const HANDED_OVER = 'handed_over';

    /** The label is being bought right now, or a try ended without an answer */
    public const LABEL_BUYING = 'buying';
    public const LABEL_READY = 'ready';

    /**
     * @param int             $id    0 for one that is not kept yet
     * @param array<int, int> $items Order line id => pieces
     * @param Size            $size  Centimetres
     * @param float           $weight Kilograms
     * @param int             $accountId The carrier account the label comes from, 0 for none
     * @param string          $labelReference The carrier's own name for the label
     */
    public function __construct(
        public readonly int $id,
        public readonly int $orderId,
        public readonly array $items,
        public readonly string $state = self::DRAFT,
        public readonly Size $size = new Size(),
        public readonly float $weight = 0.0,
        public readonly string $carrier = '',
        public readonly string $trackingNumber = '',
        public readonly int $accountId = 0,
        public readonly string $service = '',
        public readonly string $serviceTitle = '',
        public readonly string $labelState = '',
        public readonly string $labelReference = '',
        public readonly ?float $labelPrice = null,
        public readonly string $labelCurrency = '',
        public readonly string $labelFile = '',
        public readonly string $customsFile = '',
        public readonly int $pickupId = 0,
        public readonly int $shipmentId = 0,
        public readonly string $packedAt = '',
        public readonly string $handedOverAt = ''
    ) {
    }

    public function hasLabel(): bool
    {
        return $this->labelState === self::LABEL_READY;
    }

    public function countPieces(): int
    {
        return (int) \array_sum($this->items);
    }

    /**
     * @param float $value What the contents are worth
     */
    public function toParcel(float $value = 0.0): Parcel
    {
        return new Parcel($this->weight, $this->size, \max(1, $this->countPieces()), $value);
    }

    /**
     * @param array<int, int> $items
     */
    public function withItems(array $items): self
    {
        return $this->with(['items' => \array_filter($items, static fn (int $pieces): bool => $pieces > 0)]);
    }

    /**
     * @param array<string, mixed> $changes By the names of the constructor's parameters
     */
    public function with(array $changes): self
    {
        return new self(...\array_merge(\get_object_vars($this), $changes)); // @phpstan-ignore argument.type
    }
}
