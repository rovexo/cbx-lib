<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

/**
 * Why a carrier gave no answer. The message is for the store's staff, never for buyers.
 */
class CarrierProblem extends \RuntimeException
{
    /** The account's settings are missing or refused */
    public const SETTINGS = 'settings';

    /** The carrier does not take this shipment (country, weight, size) */
    public const NOT_SERVED = 'not_served';

    /** No answer, or none in time */
    public const UNREACHABLE = 'unreachable';

    /** An answer the module does not understand, or the carrier's own error */
    public const ANSWER = 'answer';

    public function __construct(public readonly string $kind, string $message)
    {
        parent::__construct($message);
    }
}
