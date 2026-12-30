<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commission;

use KenedoObserver;
use KenedoTimeHelper;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * What a refund takes back from a sales partner's commission.
 *
 * Off by default (the setting `partner_refund_deduction`): a partner keeps what it earned on an order that is refunded.
 * On, every refund books a deduction of its own, dated on the day of the refund: the commission and the overage share of
 * what was refunded. The order's own commission stays as it was earned; the deduction lowers what the partner earns from
 * then on.
 *
 * BOOKED ONCE. A deduction is a row of its own (#__cbx_commission_deduction), made when the refund is recorded and never
 * worked out again: refunds from before the setting was switched on take nothing back, and switching it off keeps the
 * deductions there are. Removing a refund removes its deduction.
 *
 * NEVER MORE THAN WAS EARNED. All deductions of an order together are at most the order's commission and overage share.
 * A cancelled order counts neither its commission nor its deductions (DeductionList).
 *
 * Events:
 *   onCbxBeforeCommissionDeducted(&$amounts, $order, $refund)  the amounts about to be booked (commission, overage);
 *                                                              both 0 book nothing
 *   onCbxCommissionDeducted($amounts, $order, $refund)         after it was booked
 *
 * A store replaces this class with `CbxCustom\Sales\Commission\RefundDeductions`.
 */
class RefundDeductions
{
    /** The Commerce setting that switches the deductions on */
    public const SETTING = 'partner_refund_deduction';

    /** A refund recorded in ConfigBox (ConfigboxOrderRefund); the reference is its id */
    public const SOURCE_REFUND = 'refund';

    /** A credit memo of the shop ConfigBox runs in (Magento); the reference is its number */
    public const SOURCE_HOST = 'host';

    /** What is left of an order's commission below this goes with the deduction: remains of rounding */
    protected const ROUNDING = 0.005;

    public function __construct(protected Database $database, protected SchemaReader $schema, protected CommerceSettings $settings)
    {
    }

    /**
     * @return bool Whether refunds take commission back in this store
     */
    public function isOn(): bool
    {
        return $this->settings->get(self::SETTING, '0') === '1';
    }

    /**
     * Books the deduction of a refund recorded in ConfigBox: each refunded line's commission and overage share, for the
     * pieces that were refunded.
     *
     * @param object $refund ConfigboxOrderRefund::get(): id, order_id, refunded_on, lines (line_id, quantity)
     * @return bool Whether something was booked
     */
    public function recordOfRefund(object $refund): bool
    {
        $refund = Row::of($refund) ?? new Row([]);

        if (!$this->isOn()) {
            return false;
        }

        $quantities = [];
        $refunded = $refund->raw('lines');

        foreach (\is_array($refunded) ? $refunded : [] as $line) {
            $line = Row::of((\is_object($line) || \is_array($line)) ? $line : null) ?? new Row([]);
            $quantities[$line->int('line_id')] = ($quantities[$line->int('line_id')] ?? 0) + $line->int('quantity');
        }

        [$commission, $overage] = $this->getEarnedOnLines($refund->int('order_id'), $quantities);

        return $this->book($refund->int('order_id'), self::SOURCE_REFUND, (string) $refund->int('id'), $refund->string('refunded_on'), $commission, $overage);
    }

    /**
     * What the partner earned on some pieces of an order's lines. By line, as the percentages can differ from product to
     * product.
     *
     * @param array<int, int|float> $quantities Order line id => pieces
     * @return array{float, float} The commission and the overage share, in the order's currency
     */
    protected function getEarnedOnLines(int $orderId, array $quantities): array
    {
        $commission = 0.0;
        $overage = 0.0;

        foreach (Row::listOf($this->database->getRows('SELECT `id`, `quantity`, `commission_amount`, `overage_amount` FROM `#__cbx_order_line` WHERE `order_id` = :order', ['order' => $orderId])) as $line) {
            $share = \min(1.0, \max(0.0, ($quantities[$line->int('id')] ?? 0) / \max(1, $line->int('quantity'))));
            $commission += $line->float('commission_amount') * $share;
            $overage += $line->float('overage_amount') * $share;
        }

        return [$commission, $overage];
    }

    /**
     * Books the deduction of a credit memo of the shop ConfigBox runs in, for the order that mirrors the shop's
     * (#__cbx_order.host_order_ref). By the refunded lines where the shop can name them; else the share of the order's
     * commission that was refunded of its net, which is not exact where the lines earn different percentages.
     *
     * @param string $hostOrderRef The shop's order number. An order without a mirror, or whose mirror has no sales
     *                             partner, books nothing
     * @param string $creditMemoRef The credit memo's number: a second call with the same one books nothing
     * @param float $refundedNet Net of the refunded items after discounts, in the base currency, without shipping
     * @param string $refundedOn Y-m-d
     * @param array<int, int|float> $lineQuantities #__cbx_order_line id => refunded pieces; [] where the shop does not know
     * @return bool Whether something was booked
     */
    public function recordOfHostOrder(string $hostOrderRef, string $creditMemoRef, float $refundedNet, string $refundedOn, array $lineQuantities = []): bool
    {
        if (!$this->isOn() || $hostOrderRef === '' || $creditMemoRef === '' || $refundedNet <= 0) {
            return false;
        }

        $order = Row::of($this->database->getRow(
            'SELECT `id`, `commission_total`, `overage_total`, `total_net` / COALESCE(NULLIF(`currency_rate`, 0), 1) AS `net` FROM `#__cbx_order` WHERE `host_order_ref` = :reference',
            ['reference' => $hostOrderRef]
        ));

        if ($order === null || $order->float('net') <= 0) {
            return false;
        }

        $share = \min(1.0, $refundedNet / $order->float('net'));
        [$commission, $overage] = ($lineQuantities !== [])
            ? $this->getEarnedOnLines($order->int('id'), $lineQuantities)
            : [$order->float('commission_total') * $share, $order->float('overage_total') * $share];

        return $this->book($order->int('id'), self::SOURCE_HOST, $creditMemoRef, $refundedOn, $commission, $overage);
    }

    /**
     * Takes a deduction back: its refund was a mistake and is removed.
     */
    public function forget(string $source, string $reference): void
    {
        if ($this->schema->hasTable('#__cbx_commission_deduction')) {
            $this->database->run('DELETE FROM `#__cbx_commission_deduction` WHERE `source` = :source AND `reference` = :reference', ['source' => $source, 'reference' => $reference]);
        }
    }

    /**
     * @param float $commission Of the refunded share, in the order's currency; what is left of the order's at most
     * @param float $overage The same of the overage share
     * @return bool Whether it was booked: not for an order without a sales partner, a refund booked before, or nothing
     */
    protected function book(int $orderId, string $source, string $reference, string $date, float $commission, float $overage): bool
    {
        if (!$this->schema->hasTable('#__cbx_commission_deduction')) {
            return false;
        }

        return $this->database->transaction(function () use ($orderId, $source, $reference, $date, $commission, $overage): bool {
            // The order's row is held, so that two refunds at once cannot take the same rest twice
            $row = $this->database->getRow('SELECT * FROM `#__cbx_order` WHERE `id` = :order FOR UPDATE', ['order' => $orderId]);
            $order = Row::of($row);

            if ($row === null || $order === null || $order->int('sales_partner_id') === 0) {
                return false;
            }

            $booked = Row::listOf($this->database->getRows('SELECT `source`, `reference`, `commission`, `overage` FROM `#__cbx_commission_deduction` WHERE `order_id` = :order', ['order' => $orderId]));
            $left = ['commission' => $order->float('commission_total'), 'overage' => $order->float('overage_total')];

            foreach ($booked as $deduction) {
                if ($deduction->string('source') === $source && $deduction->string('reference') === $reference) {
                    return false;
                }
                $left['commission'] -= $deduction->float('commission');
                $left['overage'] -= $deduction->float('overage');
            }

            $refund = ['source' => $source, 'reference' => $reference, 'date' => $date];
            $amounts = $this->askObservers(['commission' => $commission, 'overage' => $overage], (object) $row, $refund);
            $amounts = ['commission' => $this->limit($amounts['commission'], $left['commission']), 'overage' => $this->limit($amounts['overage'], $left['overage'])];

            if ($amounts['commission'] === 0.0 && $amounts['overage'] === 0.0) {
                return false;
            }

            $this->database->insert(
                'INSERT INTO `#__cbx_commission_deduction` (`order_id`, `source`, `reference`, `deducted_on`, `commission`, `overage`, `created_at`)
                VALUES (:order, :source, :reference, :date, :commission, :overage, :now)',
                ['order' => $orderId, 'now' => $this->getNow()] + $refund + $amounts
            );
            KenedoObserver::triggerEvent('onCbxCommissionDeducted', [$amounts, (object) $row, $refund]);

            return true;
        });
    }

    /**
     * @return float The amount, never below nothing and never above what is left of what was earned
     */
    protected function limit(float $amount, float $left): float
    {
        $left = \max(0.0, $left);

        if ($amount <= 0.0) {
            return 0.0;
        }

        return \round(($left - $amount < self::ROUNDING) ? $left : $amount, 4);
    }

    /**
     * Lets the store's observers of onCbxBeforeCommissionDeducted change the amounts.
     *
     * @param array{commission: float, overage: float} $amounts
     * @param array{source: string, reference: string, date: string} $refund
     * @return array{commission: float, overage: float}
     */
    protected function askObservers(array $amounts, object $order, array $refund): array
    {
        $asked = $amounts;
        KenedoObserver::triggerEvent('onCbxBeforeCommissionDeducted', [&$asked, $order, $refund]);
        $asked = Row::of($asked) ?? new Row([]);

        return ['commission' => $asked->float('commission'), 'overage' => $asked->float('overage')];
    }

    protected function getNow(): string
    {
        return KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');
    }
}
