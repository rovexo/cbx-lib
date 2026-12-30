<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

use CbSettings;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;

/**
 * What the store set for delivery methods in the Commerce checkout (Settings, Shipping).
 */
class DeliverySettings
{
    public const RULE_CHEAPEST = 'cheapest';
    public const RULE_FIRST = 'first';
    public const RULE_NONE = 'none';

    /** No method fits the address: the order cannot be placed, a quote request and the contact link are offered */
    public const NO_METHOD_QUOTE = 'quote';

    /** No method fits the address: the order is taken without a delivery line and the buyer is told the cost later */
    public const NO_METHOD_LATER = 'later';

    public function __construct(protected HostCommerce $commerce)
    {
    }

    /**
     * @return bool Whether the checkout offers delivery methods. Off by default; where the host has the checkout, its
     *              shipping is the host's too
     */
    public function isEnabled(): bool
    {
        return $this->read('checkout_delivery_methods') === '1' && !$this->commerce->hostOwnsCheckout();
    }

    /**
     * @return string cheapest | first | none: which method is chosen at first. A pick-up never is
     */
    public function getPreselectRule(): string
    {
        $rule = $this->read('checkout_delivery_preselect');

        return \in_array($rule, [self::RULE_CHEAPEST, self::RULE_FIRST, self::RULE_NONE], true) ? $rule : self::RULE_CHEAPEST;
    }

    /**
     * @return string quote | later: what the checkout does when no method fits the delivery address. `quote` (the
     *                default): no order online, a quote request and the contact link; `later`: the order is taken
     *                and the buyer is told the delivery cost later
     */
    public function getNoMethodRule(): string
    {
        return ($this->read('checkout_delivery_none') === self::NO_METHOD_LATER) ? self::NO_METHOD_LATER : self::NO_METHOD_QUOTE;
    }

    /**
     * @return string The store's weight unit ("kg")
     */
    public function getWeightUnit(): string
    {
        return $this->read('weightunits');
    }

    /**
     * @return string A setting as text, '' for one that is not there (a database from before the update)
     */
    protected function read(string $name): string
    {
        $value = CbSettings::getInstance()->get($name);

        return \is_scalar($value) ? (string) $value : '';
    }
}
