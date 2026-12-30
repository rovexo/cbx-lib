<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

/**
 * What the checkout's Delivery section has to show: the options for the address, the one that is chosen, and
 * why there is nothing to choose where there is not.
 */
class DeliveryOffer
{
    /** The store does not offer delivery methods in the checkout: the checkout is as it was */
    public const STATE_OFF = 'off';

    /** No delivery address yet: a quiet hint, no error */
    public const STATE_NO_ADDRESS = 'no_address';

    /** No method for the address: the order cannot be placed online */
    public const STATE_NONE = 'none';

    /**
     * No method for the address, and the store takes the order all the same (Settings, Shipping: "When no method
     * fits the address" - "Take the order and tell the cost later"): the order gets no delivery line, the section
     * and the summary say that the delivery cost is told later
     */
    public const STATE_LATER = 'later';

    /** One or more options */
    public const STATE_OFFERED = 'offered';

    /** A quote's delivery, fixed */
    public const STATE_QUOTED = 'quoted';

    /** A quote request: nothing is asked or added, the store works the delivery out in the quote */
    public const STATE_ON_REQUEST = 'on_request';

    public string $state = self::STATE_OFF;

    /** @var array<string, DeliveryOption> By key, in the order they are shown */
    public array $options = [];

    /** @var DeliveryOption|null The option that goes onto the order as things stand; null: none chosen (yet) */
    public ?DeliveryOption $chosen = null;

    /** @var string The title of a method the buyer had chosen that is not offered any more, '' for none */
    public string $goneTitle = '';

    /** @var string The key of that method, '' for none: the page sends it again until the buyer has chosen */
    public string $goneKey = '';

    /** @var bool Whether the buyer has to choose before ordering (the store's rule "none", several options, nothing chosen) */
    public bool $choiceMissing = false;

    public DeliveryContext $context;

    public function __construct(?DeliveryContext $context = null)
    {
        $this->context = $context ?? new DeliveryContext();
    }

    public function isOn(): bool
    {
        return $this->state !== self::STATE_OFF;
    }

    /**
     * @return bool Whether an order can be placed as things stand: off, a quote's fixed delivery, a chosen option,
     *              or no method where the store takes the order and tells the cost later
     */
    public function allowsOrder(): bool
    {
        if ($this->state === self::STATE_OFF || $this->state === self::STATE_QUOTED || $this->state === self::STATE_LATER) {
            return true;
        }

        return $this->state === self::STATE_OFFERED && $this->chosen !== null;
    }

    /**
     * @return bool Whether the order is taken without a delivery line and the buyer is told the delivery cost later
     */
    public function isCostToldLater(): bool
    {
        return $this->state === self::STATE_LATER;
    }

    public function hasSingleOption(): bool
    {
        return $this->state === self::STATE_OFFERED && \count($this->options) === 1;
    }
}
