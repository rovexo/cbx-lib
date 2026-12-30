<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commission;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Pricing\Currency\BaseCurrencyAmounts;

/**
 * The deductions from sales partners' commission after refunds (RefundDeductions books them), for the pages, the API and
 * the partners' totals.
 *
 * A deduction as this class gives it: orderId, orderNumber, date (Y-m-d), commission, overage and total in the order's
 * currency, and that currency.
 *
 * A store replaces this class with `CbxCustom\Sales\Commission\DeductionList`.
 *
 * @phpstan-type Deduction array{orderId: int, orderNumber: string, date: string, commission: float, overage: float, total: float, currency: string}
 */
class DeductionList
{
    public function __construct(protected Database $database, protected SchemaReader $schema, protected BaseCurrencyAmounts $baseAmounts)
    {
    }

    /**
     * @return list<Deduction> Of one order, the oldest first
     */
    public function getOfOrder(int $orderId): array
    {
        return $this->getOfOrders([$orderId])[$orderId] ?? [];
    }

    /**
     * @param list<int> $orderIds
     * @return array<int, list<Deduction>> By order id, the oldest first; an order without any is not in it
     */
    public function getOfOrders(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $byOrder = [];
        foreach ($this->read('`d`.`order_id` IN (:orders)', ['orders' => $orderIds], 'ASC') as $deduction) {
            $byOrder[$deduction['orderId']][] = $deduction;
        }

        return $byOrder;
    }

    /**
     * @return list<Deduction> Of a sales partner, the newest first, without those of cancelled orders
     */
    public function getOfPartner(int $partnerId): array
    {
        return $this->read("`o`.`sales_partner_id` = :partner AND `o`.`status` != 'cancelled'", ['partner' => $partnerId], 'DESC');
    }

    /**
     * What a sales partner's refunds took back altogether, in the store's base currency; cancelled orders count nothing.
     *
     * @param string $ownCondition SQL that narrows the orders (alias `o`), '' for all of the partner's
     */
    public function getTotalOfPartner(int $partnerId, string $ownCondition = ''): float
    {
        if (!$this->schema->hasTable('#__cbx_commission_deduction')) {
            return 0.0;
        }

        return (float) $this->database->getValue(
            'SELECT COALESCE(SUM(' . $this->baseAmounts->sqlFor('(`d`.`commission` + `d`.`overage`)', '`o`.') . '), 0)
            FROM `#__cbx_commission_deduction` AS `d` JOIN `#__cbx_order` AS `o` ON `o`.`id` = `d`.`order_id`
            WHERE `o`.`sales_partner_id` = :partner AND `o`.`status` != \'cancelled\'' . (($ownCondition !== '') ? ' AND ' . $ownCondition : ''),
            ['partner' => $partnerId]
        );
    }

    /**
     * @param array<string, int|list<int>> $values
     * @param 'ASC'|'DESC' $direction By date
     * @return list<Deduction>
     */
    protected function read(string $condition, array $values, string $direction): array
    {
        if (!$this->schema->hasTable('#__cbx_commission_deduction')) {
            return [];
        }

        $rows = $this->database->getRows(
            'SELECT `d`.`order_id`, `d`.`deducted_on`, `d`.`commission`, `d`.`overage`, `o`.`order_number`, `o`.`currency`
            FROM `#__cbx_commission_deduction` AS `d` JOIN `#__cbx_order` AS `o` ON `o`.`id` = `d`.`order_id`
            WHERE ' . $condition . ' ORDER BY `d`.`deducted_on` ' . $direction . ', `d`.`id` ' . $direction,
            $values
        );
        $deductions = [];

        foreach (Row::listOf($rows) as $row) {
            $deductions[] = [
                'orderId' => $row->int('order_id'), 'orderNumber' => $row->string('order_number'), 'date' => $row->string('deducted_on'),
                'commission' => $row->float('commission'), 'overage' => $row->float('overage'),
                'total' => \round($row->float('commission') + $row->float('overage'), 4), 'currency' => $row->string('currency'),
            ];
        }

        return $deductions;
    }
}
