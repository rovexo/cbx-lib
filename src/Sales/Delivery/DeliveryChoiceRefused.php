<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

use RuntimeException;

/**
 * An order cannot be placed with the delivery choice it came with. The checkout says why at the Delivery section.
 */
class DeliveryChoiceRefused extends RuntimeException
{
    /** No delivery address the methods could be found for */
    public const NO_ADDRESS = 'no_address';

    /** The store has no method for the address */
    public const NO_METHOD = 'no_method';

    /** The chosen method is not offered for the address or the cart (any more) */
    public const GONE = 'gone';

    /** The buyer has to choose and did not */
    public const NOT_CHOSEN = 'not_chosen';

    public function __construct(public string $reason, public DeliveryOffer $offer)
    {
        parent::__construct('The delivery choice cannot be used: ' . $reason);
    }
}
