<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use ConfigboxSelectionList;
use KenedoObserver;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Delivery\DeliveryLines;
use Rovexo\CbxCore\Sales\Delivery\DeliveryOption;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Address;
use Rovexo\CbxCore\Sales\Shipping\Carriers\StateCodes;
use Rovexo\CbxCore\Store\Places\Countries;

/**
 * The orders that have something to send.
 *
 * An order waits when it is paid, or was bought to be paid after delivery (on account, by invoice), and has pieces that
 * are in no packed parcel. Everything else - a bank transfer that has not arrived, a cancelled order - does not show;
 * the staff can still pack such an order from its own page.
 *
 * Event: `onCbxDispatchOrders` (list<int> &$orderIds) - the ids of the waiting orders, oldest first, before they are
 * counted and shown: leave orders out that another system sends.
 */
class DispatchOrders
{
    /** Orders placed longer ago are shown only on request: a store's old orders were often never marked as shipped */
    public const RECENT_DAYS = 90;

    protected const PER_PAGE = 50;

    public const STATUSES = ['pending', 'confirmed', 'partly_shipped'];

    /** Payment methods the customer pays with after the delivery */
    public const PAID_LATER = ['invoice'];

    public function __construct(
        protected Database $database,
        protected Packages $packages,
        protected DeliveryLines $deliveryLines,
        protected Countries $countries,
        protected StateCodes $stateCodes
    ) {
    }

    public function getWaiting(DispatchCriteria $criteria): DispatchPage
    {
        $rows = $this->getWaitingRows($criteria->old, '');
        $wanted = ($criteria->search !== '') ? \array_flip($this->getIds($this->getWaitingRows($criteria->old, $criteria->search))) : null;

        $ids = [];
        $carriers = [];
        $countries = [];
        foreach ($rows as $row) {
            $carrier = $this->readDelivery($row)->carrier ?? '';
            $country = $this->readAddress($row)->countryCode;
            $carriers[$carrier] = $carrier;
            $countries[$country] ??= $this->getCountryName($country);
            if (($criteria->carrier === '' || $criteria->carrier === $carrier) && ($criteria->country === '' || $criteria->country === $country) && ($wanted === null || isset($wanted[$row->int('id')]))) {
                $ids[] = $row->int('id');
            }
        }
        unset($carriers[''], $countries['']);
        \sort($carriers, \SORT_NATURAL | \SORT_FLAG_CASE);
        \asort($countries, \SORT_NATURAL | \SORT_FLAG_CASE);

        $pages = \max(1, (int) \ceil(\count($ids) / self::PER_PAGE));
        $page = \max(1, \min($criteria->page, $pages));

        return new DispatchPage(
            $this->getByIds(\array_slice($ids, ($page - 1) * self::PER_PAGE, self::PER_PAGE)),
            \count($ids),
            $criteria->old ? 0 : $this->countOlder(),
            $carriers,
            $countries,
            $pages
        );
    }

    /** @return int Recent orders with something to pack */
    public function countWaiting(): int
    {
        return \count($this->getWaitingRows(false, ''));
    }

    /**
     * @return int The order that waits longest besides this one, 0 for none
     */
    public function getNextAfter(int $orderId): int
    {
        $ids = $this->getIds($this->getWaitingRows(false, ''));
        $at = \array_search($orderId, $ids, true);
        $others = \array_values(\array_diff($ids, [$orderId]));

        return ($at !== false && isset($ids[$at + 1])) ? $ids[$at + 1] : ($others[0] ?? 0);
    }

    public function find(int $orderId): ?DispatchOrder
    {
        return $this->getByIds([$orderId])[0] ?? null;
    }

    /**
     * @param list<int> $ids
     * @return list<DispatchOrder> In the order of the ids, whatever state they are in; none that still waits for its online payment
     */
    public function getByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = [];
        foreach ($this->database->getRows('SELECT * FROM `#__cbx_order` WHERE `id` IN (:ids) AND `awaiting_payment` = 0', ['ids' => $ids]) as $values) {
            $rows[(int) $values['id']] = new Row($values);
        }
        $lines = [];
        $delivery = [];
        $refunded = $this->getRefunded($ids);
        $lineRows = $this->database->getRows('SELECT * FROM `#__cbx_order_line` WHERE `order_id` IN (:ids) ORDER BY `ordering`, `id`', ['ids' => $ids]);
        $selections = $this->getSelections(\array_map(static fn (array $values): int => (int) $values['id'], $lineRows));
        foreach ($lineRows as $values) {
            $row = new Row($values);
            if ($this->deliveryLines->isDeliveryLine($values)) {
                $delivery[$row->int('order_id')] = $this->deliveryLines->fromLine($row);
                continue;
            }
            $lines[$row->int('order_id')][$row->int('id')] = $this->toLine($row, $refunded[$row->int('id')] ?? 0, $selections[$row->int('id')] ?? []);
        }
        $packages = $this->packages->getOfOrders($ids);

        $orders = [];
        foreach ($ids as $id) {
            if (isset($rows[$id])) {
                $address = $this->readAddress($rows[$id]);
                $orders[] = new DispatchOrder($rows[$id], $lines[$id] ?? [], $packages[$id] ?? [], $address, $this->getCountryName($address->countryCode), $delivery[$id] ?? null);
            }
        }

        return $orders;
    }

    /**
     * @param list<int> $orderIds
     */
    public function notePickList(array $orderIds): void
    {
        if ($orderIds !== []) {
            $this->database->run('UPDATE `#__cbx_order` SET `pick_list_at` = :now WHERE `id` IN (:ids)', ['now' => \gmdate('Y-m-d H:i:s'), 'ids' => $orderIds]);
        }
    }

    /**
     * Puts the delivery address of an order right. The country stays: the tax was worked out with it.
     *
     * @param array<string, string> $changes recipient_name, organization, phone, email, line1, line2, city, postal_code
     */
    public function correctAddress(int $orderId, array $changes): void
    {
        $json = $this->database->getValue('SELECT `shipping_address_snapshot` FROM `#__cbx_order` WHERE `id` = :id', ['id' => $orderId]);
        $snapshot = \json_decode((string) $json, true);
        $allowed = \array_flip(['recipient_name', 'organization', 'phone', 'email', 'line1', 'line2', 'city', 'postal_code']);
        $snapshot = \array_intersect_key(\array_map('\trim', $changes), $allowed) + (\is_array($snapshot) ? $snapshot : []);
        $this->database->run(
            'UPDATE `#__cbx_order` SET `shipping_address_snapshot` = :address WHERE `id` = :id',
            ['address' => \json_encode($snapshot, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), 'id' => $orderId]
        );
    }

    /**
     * @return list<Row> Oldest first: id, shipping_address_snapshot and the delivery line's product_snapshot
     */
    protected function getWaitingRows(bool $old, string $search): array
    {
        $values = ['statuses' => self::STATUSES, 'later' => self::PAID_LATER, 'packed' => [Package::PACKED, Package::HANDED_OVER], 'delivery' => DeliveryOption::LINE_KIND, 'delivery2' => DeliveryOption::LINE_KIND];
        $where = '';
        if (!$old) {
            $where .= ' AND `o`.`created_at` >= :since';
            $values['since'] = $this->getRecentSince();
        }
        if ($search !== '') {
            $like = '%' . \addcslashes($search, '%_\\') . '%';
            $where .= ' AND (`o`.`order_number` LIKE :s1 OR `o`.`shipping_address_snapshot` LIKE :s2 OR EXISTS (
                SELECT 1 FROM `#__cbx_order_line` AS `f` WHERE `f`.`order_id` = `o`.`id` AND (`f`.`product_snapshot` LIKE :s3 OR `f`.`configuration_code` LIKE :s4)))';
            $values += ['s1' => $like, 's2' => $like, 's3' => $like, 's4' => $like];
        }

        $rows = $this->database->getRows(
            "SELECT `o`.`id`, `o`.`shipping_address_snapshot`, `d`.`product_snapshot`, `d`.`line_kind`
            FROM `#__cbx_order` AS `o`
            LEFT JOIN `#__cbx_order_line` AS `d` ON `d`.`order_id` = `o`.`id` AND `d`.`line_kind` = :delivery
            WHERE `o`.`status` IN (:statuses) AND `o`.`awaiting_payment` = 0 AND (`o`.`paid` = '1' OR `o`.`ordered_on_account` = 1 OR `o`.`payment_provider_key` IN (:later))" . $where . "
            AND EXISTS (
                SELECT 1 FROM `#__cbx_order_line` AS `l`
                WHERE `l`.`order_id` = `o`.`id` AND COALESCE(`l`.`line_kind`, '') <> :delivery2 AND `l`.`quantity` >
                    COALESCE((SELECT SUM(`i`.`quantity`) FROM `#__cbx_package_items` AS `i` INNER JOIN `#__cbx_packages` AS `p` ON `p`.`id` = `i`.`package_id`
                        WHERE `i`.`order_line_id` = `l`.`id` AND `p`.`state` IN (:packed)), 0)
                    + COALESCE((SELECT SUM(`r`.`quantity`) FROM `#__cbx_order_refund_line` AS `r` INNER JOIN `#__cbx_order_refund` AS `b` ON `b`.`id` = `r`.`refund_id`
                        WHERE `r`.`line_id` = `l`.`id` AND `b`.`order_type` = 'order'), 0)
            )
            ORDER BY `o`.`created_at`, `o`.`id`",
            $values
        );
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['id']] = new Row($row);
        }

        $ids = \array_keys($byId);
        KenedoObserver::triggerEvent('onCbxDispatchOrders', [&$ids]);

        $kept = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $kept[] = $byId[$id];
            }
        }

        return $kept;
    }

    protected function countOlder(): int
    {
        return \count($this->getWaitingRows(true, '')) - $this->countWaiting();
    }

    protected function getRecentSince(): string
    {
        return \gmdate('Y-m-d H:i:s', \time() - self::RECENT_DAYS * 86400);
    }

    /**
     * @param list<Row> $rows
     * @return list<int>
     */
    protected function getIds(array $rows): array
    {
        return \array_map(static fn (Row $row): int => $row->int('id'), $rows);
    }

    /**
     * @param list<int> $orderIds
     * @return array<int, int> Line id => pieces given back
     */
    protected function getRefunded(array $orderIds): array
    {
        $refunded = [];
        $rows = $this->database->getRows(
            "SELECT `rl`.`line_id`, SUM(`rl`.`quantity`) AS `pieces` FROM `#__cbx_order_refund_line` AS `rl`
            INNER JOIN `#__cbx_order_refund` AS `r` ON `r`.`id` = `rl`.`refund_id`
            WHERE `r`.`order_type` = 'order' AND `r`.`order_id` IN (:ids) GROUP BY `rl`.`line_id`",
            ['ids' => $orderIds]
        );
        foreach ($rows as $row) {
            $refunded[(int) $row['line_id']] = (int) $row['pieces'];
        }

        return $refunded;
    }

    /**
     * @param list<int> $lineIds
     * @return array<int, list<string>> Line id => "Question: answer"
     */
    protected function getSelections(array $lineIds): array
    {
        if ($lineIds === []) {
            return [];
        }
        $configs = [];
        foreach ($this->database->getRows('SELECT * FROM `#__cbx_order_line_config` WHERE `line_id` IN (:ids) ORDER BY `ordering`, `id`', ['ids' => $lineIds]) as $row) {
            $configs[(int) $row['line_id']][] = (object) $row;
        }
        $selections = [];
        foreach (ConfigboxSelectionList::resolveLineConfigs($configs) as $lineId => $items) {
            foreach (\is_array($items) ? $items : [] as $item) {
                $item = new Row(\is_array($item) ? $item : []);
                if (\trim($item->string('answer')) !== '') {
                    $selections[(int) $lineId][] = \trim(\strip_tags($item->string('question'))) . ': ' . \trim(\strip_tags($item->string('answer')));
                }
            }
        }

        return $selections;
    }

    /**
     * @param list<string> $selections
     */
    protected function toLine(Row $row, int $refunded, array $selections): DispatchLine
    {
        $data = \json_decode($row->string('product_snapshot'), true);
        $snapshot = new Row(\is_array($data) ? $data : []);
        $quantity = \max(1, $row->int('quantity', 1));

        return new DispatchLine(
            $row->int('id'),
            $row->int('product_id'),
            $snapshot->string('title'),
            $snapshot->string('sku'),
            $row->string('configuration_code'),
            \max(0, $quantity - $refunded),
            \round($row->float('line_total_net') / $quantity, 2),
            $snapshot->float('weight'),
            $selections,
            $row->all()
        );
    }

    protected function readDelivery(Row $row): ?DeliveryOption
    {
        return ($row->string('line_kind') === DeliveryOption::LINE_KIND) ? $this->deliveryLines->fromLine($row) : null;
    }

    protected function readAddress(Row $row): Address
    {
        $data = \json_decode($row->string('shipping_address_snapshot'), true);
        $address = new Row(\is_array($data) ? $data : []);

        return new Address(
            \strtoupper($address->string('country_code')),
            $address->string('postal_code'),
            $address->string('city'),
            $this->stateCodes->shorten($address->string('subdivision_code')),
            $address->string('line1'),
            $address->string('organization') === '',
            $address->string('recipient_name'),
            $address->string('organization'),
            $address->string('line2'),
            $address->string('phone'),
            $address->string('email')
        );
    }

    protected function getCountryName(string $code): string
    {
        $id = ($code !== '') ? $this->countries->getIdByCode($code) : null;

        return ($id !== null) ? $this->countries->getName($id) : $code;
    }
}
