<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * The column "Delivery" of the back office's orders list (Commerce, Orders) and its filter: how each order goes to
 * its customer, by the order's own note of it (`delivery_key` and `delivery_title` on the order's row, written by
 * DeliveryLines with the delivery line).
 *
 * The column and the filter are there while the store offers delivery methods in the checkout (DeliverySettings).
 */
class OrderDeliveryList
{
    /** The string type of a shipping method's title */
    protected const TEXT_METHOD_TITLE = 45;

    /** @var array<string, string>|null What getChoices() found */
    protected ?array $choices = null;

    public function __construct(
        protected Database $database,
        protected SchemaReader $schema,
        protected RecordTexts $texts
    ) {
    }

    /**
     * What an order's `delivery_key` can be, with the words for it: the store's shipping methods ("method-<id>" -
     * with the zone's name where two methods have the same title),
     * what orders carry beyond them (a method that is gone, an option of a store's own source, "custom" for a
     * delivery staff wrote in their own words - by the title the order kept), and DeliveryLines::COST_TOLD_LATER.
     *
     * @return array<string, string> Key => title, the methods in the store's order
     */
    public function getChoices(): array
    {
        if ($this->choices !== null) {
            return $this->choices;
        }

        $choices = [];
        $zones = [];
        $methods = $this->database->getRows(
            'SELECT m.`id`, z.`label` AS `zone` FROM `#__cbx_shipping_methods` AS m'
            . ' LEFT JOIN `#__cbx_zones` AS z ON z.`id` = m.`zone_id` ORDER BY m.`ordering`, m.`id`'
        );

        foreach ($methods as $method) {
            $methodId = (int) $method['id'];
            $title = $this->texts->get(self::TEXT_METHOD_TITLE, $methodId);
            $key = DeliveryOption::KIND_METHOD . '-' . $methodId;
            $choices[$key] = ($title !== '') ? $title : '#' . $methodId;
            $zones[$key] = (string) $method['zone'];
        }

        // Two methods of one name (a pallet for each zone) are told apart by their zone
        $timesUsed = \array_count_values($choices);
        foreach ($choices as $key => $title) {
            if ($timesUsed[$title] > 1 && $zones[$key] !== '') {
                $choices[$key] = $title . ' (' . $zones[$key] . ')';
            }
        }

        if ($this->schema->hasColumn('#__cbx_order', 'delivery_key')) {
            $onOrders = $this->database->getRows(
                'SELECT `delivery_key`, MAX(`delivery_title`) AS `delivery_title` FROM `#__cbx_order`'
                . ' WHERE `delivery_key` IS NOT NULL GROUP BY `delivery_key` ORDER BY `delivery_key`'
            );
            foreach ($onOrders as $found) {
                $key = (string) $found['delivery_key'];
                if ($key !== '' && !isset($choices[$key]) && $key !== DeliveryLines::COST_TOLD_LATER) {
                    $title = (string) $found['delivery_title'];
                    $choices[$key] = ($key === DeliveryOption::KIND_CUSTOM || $title === '')
                        ? KText::_('CBX_DELIVERY_LIST_CUSTOM', 'Another delivery')
                        : $title;
                }
            }
        }

        $choices[DeliveryLines::COST_TOLD_LATER] = KText::_('CBX_DELIVERY_LIST_LATER', 'Cost told later');

        return $this->choices = $choices;
    }

    /**
     * What the column says for an order: the title of the method as the order kept it, "Cost told later" for an
     * order taken without a method, nothing for an order without a delivery.
     *
     * @param object|array<array-key, mixed>|null $order A row of the orders
     */
    public function getCellText(object|array|null $order): string
    {
        $row = Row::of($order);
        $key = ($row !== null) ? $row->string('delivery_key') : '';

        if ($row === null || $key === '') {
            return '';
        }

        if ($key === DeliveryLines::COST_TOLD_LATER) {
            return KText::_('CBX_DELIVERY_LIST_LATER', 'Cost told later');
        }

        $title = $row->string('delivery_title');

        return ($title !== '') ? $title : ($this->getChoices()[$key] ?? '');
    }
}
