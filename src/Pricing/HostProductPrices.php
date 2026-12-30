<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The price of the product itself where the HOST shop keeps it (Magento: the catalog price of the product the
 * ConfigBox product is sold as, for the current customer). ProductPrices::getPrice() leaves it out there, because the
 * host adds it on its own pages. Every figure ConfigBox states without the host - a quote or order line, what an
 * agent or an API client is told - has to include it.
 *
 * Optional platform method getHostProductPriceNet(); without one the product price is ConfigBox's own and there is
 * nothing to add.
 */
class HostProductPrices
{
    /** @var array<array-key, mixed> Cart position id => {net, discount}: setLines() */
    protected array $lines = [];

    public function __construct(protected ProductPrices $products)
    {
    }

    /**
     * @param int $quantity The host may have quantity prices
     * @return array{net: float, gross: float} One piece in base currency; both 0.0 when the host has no price of
     *         its own
     */
    #[LegacyName('ConfigboxPrices::getHostProductPrice')]
    public function getPrice(int $productId, int $quantity = 1): array
    {
        $platform = KenedoPlatform::p();

        if (!$productId || !\method_exists($platform, 'getHostProductPriceNet')) {
            return ['net' => 0.0, 'gross' => 0.0];
        }

        $hostNet = $platform->getHostProductPriceNet($productId, \max(1, $quantity));
        $net = \round(\is_scalar($hostNet) ? (float) $hostNet : 0.0, 4);

        return ['net' => $net, 'gross' => ($net != 0.0) ? $this->products->getPositionGross($net, $productId) : 0.0];
    }

    /**
     * What the host shop charges for the positions made from its own cart. addTo() then uses these instead of adding
     * the product price to ConfigBox's figure - cart rules and the like are only in the host's cart - and the cart
     * takes each position's share of the customer group's discount from here instead of working it out again. For
     * this request.
     *
     * @param array<array-key, mixed> $lines Cart position id => net (for the position's quantity, in base currency,
     *                                       the host's own discounts taken off) and discount (the customer group's,
     *                                       net, positive)
     */
    #[LegacyName('ConfigboxPrices::setHostLines')]
    public function setLines(array $lines): void
    {
        $this->lines = $lines + $this->lines;
    }

    /**
     * A cart position with the host's product price in its totals (getPrice()). A copy: the position itself is what
     * the host's cart is priced from. Where the host keeps no product price, and for a copy that has it already, the
     * same object comes back.
     *
     * The positions of ConfigboxModelCart::getCartDetails() have been through here, before the customer group's
     * discount was worked out. Only for a position from anywhere else is there something to do.
     *
     * @param object $position From ConfigboxModelCart::getCartDetails()
     */
    #[LegacyName('ConfigboxPrices::withHostProductPrice')]
    public function addTo(object $position): object
    {
        $values = \get_object_vars($position);

        if (!empty($values['hasHostProductPrice']) || !isset($values['baseTotalUnreducedNet'])) {
            return $position;
        }

        $productId = \is_scalar($values['prod_id'] ?? null) ? (int) $values['prod_id'] : 0;
        $positionId = \is_scalar($values['id'] ?? null) ? (int) $values['id'] : null;
        $line = ($positionId !== null) ? ($this->lines[$positionId] ?? null) : null;

        if (\is_array($line)) {
            $net = \round(\is_scalar($line['net'] ?? null) ? (float) $line['net'] : 0.0, 4);
            $gross = $this->products->getPositionGross($net, $productId);

            $copy = clone $position;
            $this->put($copy, 'hasHostProductPrice', true);
            $this->put($copy, 'hostDiscountNet', -(\is_scalar($line['discount'] ?? null) ? (float) $line['discount'] : 0.0));
            $this->put($copy, 'baseTotalUnreducedNet', $net);
            $this->put($copy, 'baseTotalUnreducedTax', $gross - $net);
            $this->put($copy, 'baseTotalUnreducedGross', $gross);

            return $copy;
        }

        $quantity = \max(1, \is_scalar($values['quantity'] ?? null) ? (int) $values['quantity'] : 0);
        $price = $this->getPrice($productId, $quantity);

        if ($price['net'] == 0.0) {
            return $position;
        }

        $hostNet = \round($price['net'] * $quantity, 4);

        $copy = clone $position;
        $this->put($copy, 'hasHostProductPrice', true);

        foreach (['baseTotalUnreduced', 'baseTotalReduced'] as $total) {
            if (!isset($values[$total . 'Net'])) {
                continue;
            }

            // The tax of the whole line, rounded once: not of one piece times the quantity, nor of the host's price and
            // ConfigBox's each on its own
            $net = KeptNumber::of($values[$total . 'Net']) + $hostNet;
            $gross = $this->products->getPositionGross($net, $productId);

            foreach (['Net' => $net, 'Tax' => \round($gross - $net, 4), 'Gross' => $gross] as $part => $amount) {
                if (isset($values[$total . $part])) {
                    $this->put($copy, $total . $part, $amount);
                }
            }
        }

        return $copy;
    }

    /**
     * Sets a field of a cart position. Such a record is a plain object without declared fields.
     */
    protected function put(object $record, string $field, mixed $value): void
    {
        $record->{$field} = $value;
    }
}
