<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

/**
 * One way an order can reach the buyer, as the Commerce checkout offers it: a shipping method of the store
 * for the delivery address and the weight of the cart, or what a store's own source added.
 *
 * Amounts are in the store's base currency. A store's observer may change any field before the options are
 * offered (event onCbxDeliveryBeforeOffer); `setPrice()` keeps net, tax and gross in step.
 */
class DeliveryOption
{
    /** The line kind of a delivery on a quote or an order (`line_kind`) */
    public const LINE_KIND = 'delivery';

    /** The kind of an option that is a shipping method of the store */
    public const KIND_METHOD = 'method';

    /** The kind of a delivery typed by the person pricing a quote */
    public const KIND_CUSTOM = 'custom';

    /** @var string What the form posts and the service takes back: unique among the options offered */
    public string $key = '';

    /** @var string method for a shipping method; a store's source names its own */
    public string $kind = self::KIND_METHOD;

    /** @var int The shipping method's id, 0 for an option that is none */
    public int $methodId = 0;

    public string $title = '';

    public string $carrier = '';

    /** @var string The method's note for the buyer, '' for none */
    public string $note = '';

    /** @var int|null Working days after dispatch, null where the method names none */
    public ?int $deliveryDays = null;

    public bool $isPickup = false;

    /** @var string Where a pick-up is collected, in one line */
    public string $pickupAddress = '';

    /** @var string When a pick-up can be collected */
    public string $pickupNote = '';

    public int $taxClassId = 0;

    public float $net = 0.0;

    /** @var float Percent */
    public float $taxRate = 0.0;

    public float $tax = 0.0;

    public float $gross = 0.0;

    /** @var string|null The taxes the rate is made of, encoded as the lines keep them (`tax_components`); null for one tax */
    public ?string $taxComponents = null;

    /** @var string The country the delivery is taxed in (ISO 2), '' where the rate says nothing of it */
    public string $taxationCountry = '';

    /** @var int The store's order of its methods */
    public int $ordering = 0;

    /** @var bool A quote's delivery, fixed: shown in the quote's checkout, not chosen there */
    public bool $asQuoted = false;

    /** @var array<string, mixed> What a store's source or observer wants to keep with the order (goes into the snapshot) */
    public array $extra = [];

    /** @var float What the order weighed when the option was offered, in the store's weight unit; 0 if unknown */
    public float $weight = 0.0;

    /**
     * The price before tax, and the tax on it at a rate: net, rate, tax and gross together.
     */
    public function setPrice(float $net, float $taxRate): void
    {
        $this->net = \round($net, 4);
        $this->taxRate = \round($taxRate, 4);
        $this->tax = \round($this->net / 100 * $this->taxRate, 2);
        $this->gross = \round($this->net + $this->tax, 4);
    }

    public function isFree(): bool
    {
        return \abs($this->gross) < 0.005;
    }

    /**
     * What a quote or an order keeps of the method as it was chosen (the delivery line's `product_snapshot`):
     * later changes to the method in the back office alter no document.
     *
     * @return array<string, mixed>
     */
    public function toSnapshot(): array
    {
        return [
            'kind' => self::LINE_KIND,
            'title' => $this->title,
            'deliveryKind' => $this->kind,
            'deliveryKey' => $this->key,
            'methodId' => $this->methodId,
            'carrier' => $this->carrier,
            'note' => $this->note,
            'deliveryDays' => $this->deliveryDays,
            'isPickup' => $this->isPickup,
            'pickupAddress' => $this->pickupAddress,
            'pickupNote' => $this->pickupNote,
            'taxClassId' => $this->taxClassId,
            'net' => $this->net,
            'taxRate' => $this->taxRate,
            'tax' => $this->tax,
            'gross' => $this->gross,
            'weight' => $this->weight,
            'extra' => $this->extra,
        ];
    }

    /**
     * @param array<array-key, mixed> $snapshot What toSnapshot() gave, as a document kept it
     */
    public static function fromSnapshot(array $snapshot): self
    {
        $option = new self();
        $text = static fn (string $name): string => \is_scalar($snapshot[$name] ?? null) ? (string) $snapshot[$name] : '';
        $number = static fn (string $name): float => \is_numeric($snapshot[$name] ?? null) ? (float) $snapshot[$name] : 0.0;

        // A document's line keeps the method's own title beside the line's ("Delivery: ...")
        $option->title = ($text('methodTitle') !== '') ? $text('methodTitle') : $text('title');
        $option->kind = ($text('deliveryKind') !== '') ? $text('deliveryKind') : self::KIND_METHOD;
        $option->key = $text('deliveryKey');
        $option->methodId = (int) $number('methodId');
        $option->carrier = $text('carrier');
        $option->note = $text('note');
        $option->deliveryDays = \is_numeric($snapshot['deliveryDays'] ?? null) ? (int) $snapshot['deliveryDays'] : null;
        $option->isPickup = !empty($snapshot['isPickup']);
        $option->pickupAddress = $text('pickupAddress');
        $option->pickupNote = $text('pickupNote');
        $option->taxClassId = (int) $number('taxClassId');
        $option->net = $number('net');
        $option->taxRate = $number('taxRate');
        $option->tax = $number('tax');
        $option->gross = $number('gross');
        $option->weight = $number('weight');
        $extra = $snapshot['extra'] ?? [];
        $option->extra = [];
        if (\is_array($extra)) {
            foreach ($extra as $name => $value) {
                $option->extra[(string) $name] = $value;
            }
        }

        return $option;
    }
}
