<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KenedoModel;
use KenedoObserver;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Framework\Session\Session;

/**
 * How the tax of a classic order's positions is rounded.
 *
 * THE RULE: the tax is calculated on a position's whole quantity and rounded once, as the cart and the
 * Commerce documents do (ConfigboxDiscountSplit::lineTax()). 10 x 49.90 at 19 % is 94.81, not ten times 9.48.
 *
 * A classic order stores net prices only; its tax is worked out each time it is loaded
 * (ConfigboxModelOrderrecord::getOrderRecord()). Orders made before 3.8.358 rounded the tax of one piece - of
 * each selection of it - and multiplied. They must keep the amounts they were placed and paid with, so each
 * order says which rule it follows (#__cbx_classic_order_records.tax_rounding):
 *
 *   'line'   the rule above. Every order record made from 3.8.358 on.
 *   NULL     made before 3.8.358: the old rule. Nothing changes such a record, except that a checkout still open
 *            at the update takes the new rule as the customer goes on (adoptForOpenCheckout()).
 *   'piece'  the checkout of a quotation sent before 3.8.358: the old rule, so the customer pays what the
 *            quotation says.
 */
class OrderTaxRounding
{
    public const PER_LINE = 'line';
    public const PER_PIECE = 'piece';

    /** Session: the carts whose sent quotation keeps the old rule, cart id => signature of its positions */
    public const SESSION_KEY = 'order_tax_rounding_quotations';

    public function __construct(protected Session $session, protected SchemaReader $schema, protected Database $database)
    {
    }

    /**
     * @param object $record An order record row (tax_rounding; missing while the migration has not run)
     */
    #[LegacyName('ConfigboxOrderTaxRounding::isPerLine')]
    public function isPerLine(object $record): bool
    {
        return (($record->tax_rounding ?? null) === self::PER_LINE);
    }

    /**
     * The rule for an order record about to be made from a cart: the new one - unless the cart's classic quotation
     * was sent under the old rule and the cart still holds what was quoted. Opening the checkout replaces the
     * quotation's record by the checkout's, so the session remembers it for a second try.
     *
     * @param object $cart The cart with its positions (ConfigboxCartData)
     * @param int $status The status the record is made with
     * @return string PER_LINE or PER_PIECE
     */
    #[LegacyName('ConfigboxOrderTaxRounding::forNewRecord')]
    public function forNewRecord(object $cart, int $status): string
    {
        $checkedOutStatus = $this->getCheckedOutStatus();

        // A saved cart or a quotation asked for anew is made today
        if ($checkedOutStatus === null || $status !== $checkedOutStatus) {
            return self::PER_LINE;
        }

        $cartId = (new Row(get_object_vars($cart)))->int('id');
        $signature = $this->getCartSignature($cart);
        $remembered = (array) $this->session->get(self::SESSION_KEY, []);

        if (isset($remembered[$cartId]) && $remembered[$cartId] === $signature) {
            return self::PER_PIECE;
        }

        $quotationOrderId = (int) $this->database->getValue(
            'SELECT o.`id` FROM `#__cbx_classic_order_records` AS o
            INNER JOIN `#__cbx_classic_order_quotations` AS q ON q.`order_id` = o.`id`
            WHERE o.`cart_id` = :cartId AND (o.`tax_rounding` IS NULL OR o.`tax_rounding` = :piece) AND o.`status` != :checkedOut
            ORDER BY o.`id` DESC LIMIT 1',
            ['cartId' => $cartId, 'piece' => self::PER_PIECE, 'checkedOut' => $checkedOutStatus]
        );

        if ($quotationOrderId === 0 || $this->getOrderSignature($quotationOrderId) !== $signature) {
            return self::PER_LINE;
        }

        $remembered[$cartId] = $signature;
        $this->session->set(self::SESSION_KEY, $remembered);

        return self::PER_PIECE;
    }

    /**
     * A checkout that was open when the store was updated: its record takes the new rule when the customer goes on
     * (opens it again, stores the address, delivery or payment) - before the amounts are shown again. Only a record
     * in checkout; one that is ordered, saved or quoted keeps its rule.
     */
    #[LegacyName('ConfigboxOrderTaxRounding::adoptForOpenCheckout')]
    public function adoptForOpenCheckout(int $orderId): void
    {
        $checkedOutStatus = $this->getCheckedOutStatus();

        if ($orderId === 0 || $checkedOutStatus === null || !$this->schema->hasColumn('#__cbx_classic_order_records', 'tax_rounding')) {
            return;
        }

        $this->database->run(
            'UPDATE `#__cbx_classic_order_records` SET `tax_rounding` = :line WHERE `id` = :id AND `status` = :status AND `tax_rounding` IS NULL',
            ['line' => self::PER_LINE, 'id' => $orderId, 'status' => $checkedOutStatus]
        );

        // The record the request has loaded already is of before the change
        $orders = KenedoModel::getModel('ConfigboxModelOrderrecord');

        if (method_exists($orders, 'unsetOrderRecord')) {
            $orders->unsetOrderRecord($orderId);
        }
    }

    /**
     * @return int|null The status of an order record in checkout, as the store's observers name it; null when none does
     */
    protected function getCheckedOutStatus(): ?int
    {
        $status = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', ['checked out'], true);

        return is_scalar($status) ? (int) $status : null;
    }

    /**
     * @param object $cart The cart with its positions (ConfigboxCartData)
     * @return string What the cart's positions are: product, quantity and net of each
     */
    protected function getCartSignature(object $cart): string
    {
        $positions = (new Row(get_object_vars($cart)))->raw('positions');
        $parts = [];

        foreach (is_iterable($positions) ? $positions : [] as $position) {
            $position = is_object($position) ? new Row(get_object_vars($position)) : new Row([]);
            $product = $position->raw('productData');
            $parts[] = $this->signaturePart(
                is_object($product) ? (new Row(get_object_vars($product)))->int('id') : 0,
                $position->int('quantity'),
                $position->float('baseTotalUnreducedNet'),
                $position->float('baseTotalUnreducedRecurringNet')
            );
        }

        sort($parts);

        return implode('|', $parts);
    }

    /**
     * @return string The same for an order record's positions
     */
    protected function getOrderSignature(int $orderId): string
    {
        $positions = $this->database->getRows(
            'SELECT `product_id`, `quantity`, `price_net`, `price_recurring_net` FROM `#__cbx_classic_order_positions` WHERE `order_id` = :id',
            ['id' => $orderId]
        );
        $parts = [];

        foreach (Row::listOf($positions) as $position) {
            $parts[] = $this->signaturePart(
                $position->int('product_id'),
                $position->int('quantity'),
                $position->float('price_net'),
                $position->float('price_recurring_net')
            );
        }

        sort($parts);

        return implode('|', $parts);
    }

    protected function signaturePart(int $productId, int $quantity, float $net, float $recurringNet): string
    {
        return $productId . ':' . $quantity . ':' . number_format($net, 4, '.', '') . ':' . number_format($recurringNet, 4, '.', '');
    }
}
