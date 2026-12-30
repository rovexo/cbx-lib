<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Shipments;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingEvent;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingResult;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingStatus;

/**
 * The orders' shipments (table cbx_shipments).
 */
class Shipments
{
    public function __construct(protected Database $database, protected ShipmentAccounts $accounts)
    {
    }

    /**
     * @return list<Shipment> The oldest first
     */
    public function getOfOrder(int $orderId): array
    {
        return $this->getOfOrders([$orderId])[$orderId] ?? [];
    }

    /**
     * For a list of orders: one query for all of them.
     *
     * @param list<int> $orderIds
     * @return array<int, list<Shipment>> By order id; an order without shipments is left out
     */
    public function getOfOrders(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $shipments = [];
        foreach ($this->database->getRows('SELECT * FROM `#__cbx_shipments` WHERE `order_id` IN (:orders) ORDER BY `id`', ['orders' => $orderIds]) as $row) {
            $shipment = $this->toShipment(new Row($row));
            $shipments[$shipment->orderId][] = $shipment;
        }

        return $shipments;
    }

    /**
     * @return list<Shipment> Those a carrier is to be asked about now, the longest waiting first
     */
    public function getDue(int $limit): array
    {
        $rows = $this->database->getRows(
            'SELECT * FROM `#__cbx_shipments` WHERE `next_check` <= :now AND `account_id` IS NOT NULL ORDER BY `next_check`, `id` LIMIT ' . \max(1, $limit),
            ['now' => \time()]
        );

        return \array_map(fn (array $row): Shipment => $this->toShipment(new Row($row)), \array_values($rows));
    }

    /**
     * Shipments a carrier can be asked about, for the dispatch: the recent ones, because an old parcel nobody heard of
     * again is not on its way any more.
     *
     * @param list<TrackingStatus> $statuses
     * @return list<Shipment> The oldest first
     */
    public function getByStatus(array $statuses, int $days = 60, int $limit = 200): array
    {
        $rows = $this->database->getRows(
            'SELECT * FROM `#__cbx_shipments` WHERE `status` IN (:statuses) AND `account_id` IS NOT NULL AND `created_at` >= :since ORDER BY `created_at`, `id` LIMIT ' . \max(1, $limit),
            ['statuses' => \array_map(static fn (TrackingStatus $status): string => $status->value, $statuses), 'since' => \gmdate('Y-m-d H:i:s', \time() - $days * 86400)]
        );

        return \array_map(fn (array $row): Shipment => $this->toShipment(new Row($row)), $rows);
    }

    /**
     * @return array<string, int> TrackingStatus value => how many of those getByStatus() knows
     */
    public function countByStatus(int $days = 60): array
    {
        $counts = [];
        $rows = $this->database->getRows(
            'SELECT `status`, COUNT(*) AS `number` FROM `#__cbx_shipments` WHERE `account_id` IS NOT NULL AND `created_at` >= :since GROUP BY `status`',
            ['since' => \gmdate('Y-m-d H:i:s', \time() - $days * 86400)]
        );
        foreach ($rows as $row) {
            $counts[(string) $row['status']] = (int) $row['number'];
        }

        return $counts;
    }

    /**
     * Adds a shipment. A number the order already has is not added again.
     *
     * @param int $accountId The carrier account to ask, 0 to find the fitting one
     */
    public function add(int $orderId, string $carrier, string $trackingNumber, int $accountId = 0): void
    {
        $this->insert($orderId, $carrier, $trackingNumber, $accountId, false);
    }

    /**
     * As add(), for the staff: the first number of an order becomes its own, so that everything that reads the
     * order's carrier and tracking number (the shop's order, purchasing systems, webhooks) has it too.
     *
     * @param int $accountId The carrier account to ask, 0 to find the fitting one
     */
    public function addToOrder(int $orderId, string $carrier, string $trackingNumber, int $accountId = 0): void
    {
        $order = Row::of($this->database->getRow('SELECT `tracking_number` FROM `#__cbx_order` WHERE `id` = :id', ['id' => $orderId]));
        if ($order === null || \trim($trackingNumber) === '') {
            return;
        }
        if (\trim($order->string('tracking_number')) !== '') {
            $this->add($orderId, $carrier, $trackingNumber, $accountId);

            return;
        }
        $this->database->run(
            'UPDATE `#__cbx_order` SET `carrier` = :carrier, `tracking_number` = :number WHERE `id` = :id',
            ['carrier' => \mb_substr(\trim($carrier), 0, 64), 'number' => \mb_substr(\trim($trackingNumber), 0, 128), 'id' => $orderId]
        );
        $this->followOrder($orderId, $accountId);
    }

    /**
     * Removes a shipment; the one of the order's own fields takes them with it, else it would come back.
     */
    public function remove(int $orderId, int $shipmentId): void
    {
        foreach ($this->getOfOrder($orderId) as $shipment) {
            if ($shipment->id === $shipmentId && $shipment->fromOrder) {
                $this->database->run('UPDATE `#__cbx_order` SET `carrier` = NULL, `tracking_number` = NULL WHERE `id` = :id', ['id' => $orderId]);
            }
        }
        $this->delete($orderId, $shipmentId);
    }

    protected function delete(int $orderId, int $shipmentId): void
    {
        $this->database->run('DELETE FROM `#__cbx_shipments` WHERE `id` = :id AND `order_id` = :order', ['id' => $shipmentId, 'order' => $orderId]);
    }

    /**
     * Lets the shipment that stands for the order's own carrier and tracking number fields follow them: added,
     * changed or, with the number taken out, removed.
     *
     * @param int $accountId The carrier account to ask about a new number, 0 to find the fitting one
     */
    public function followOrder(int $orderId, int $accountId = 0): void
    {
        $order = Row::of($this->database->getRow('SELECT `carrier`, `tracking_number` FROM `#__cbx_order` WHERE `id` = :id', ['id' => $orderId]));
        if ($order === null) {
            return;
        }

        $number = \trim($order->string('tracking_number'));
        $carrier = \trim($order->string('carrier'));
        $own = Row::of($this->database->getRow('SELECT * FROM `#__cbx_shipments` WHERE `order_id` = :id AND `is_from_order` = 1', ['id' => $orderId]));

        if ($own !== null) {
            if ($own->string('tracking_number') === $number && $own->string('carrier') === $carrier) {
                return;
            }
            $this->delete($orderId, $own->int('id'));
        }

        if ($number !== '') {
            $this->insert($orderId, $carrier, $number, $accountId, true);
        }
    }

    /**
     * Orders whose tracking number has no shipment yet: shipped before there were shipments, or written past the
     * order's model (by a host's order, by a store's own code).
     *
     * @return int How many were added
     */
    public function followRecentOrders(int $days = 60, int $limit = 200): int
    {
        $ids = $this->database->getColumn(
            "SELECT `o`.`id` FROM `#__cbx_order` AS `o`
            LEFT JOIN `#__cbx_shipments` AS `s` ON `s`.`order_id` = `o`.`id` AND `s`.`tracking_number` = TRIM(`o`.`tracking_number`)
            WHERE TRIM(COALESCE(`o`.`tracking_number`, '')) <> '' AND `s`.`id` IS NULL AND COALESCE(`o`.`shipped_at`, `o`.`updated_at`) >= :since
            ORDER BY `o`.`id` LIMIT " . \max(1, $limit),
            ['since' => \gmdate('Y-m-d H:i:s', \time() - $days * 86400)]
        );
        foreach ($ids as $id) {
            $this->followOrder((int) $id);
        }

        return \count($ids);
    }

    /**
     * @param TrackingResult|null $result    What the carrier said; null when it gave no answer or does not know the number
     * @param int|null            $nextCheck When to ask again, null for never
     */
    public function keepAnswer(Shipment $shipment, ?TrackingResult $result, ?int $nextCheck): void
    {
        if ($result === null) {
            $this->database->run('UPDATE `#__cbx_shipments` SET `next_check` = :next WHERE `id` = :id', ['next' => $nextCheck, 'id' => $shipment->id]);

            return;
        }

        $this->database->run(
            'UPDATE `#__cbx_shipments` SET `status` = :status, `expected_on` = :expected, `events` = :events, `checked_at` = :checked, `next_check` = :next WHERE `id` = :id',
            [
                'status' => $result->status->value,
                'expected' => ($result->expectedOn !== '') ? $result->expectedOn : null,
                'events' => \json_encode($result->events, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_UNESCAPED_UNICODE),
                'checked' => \gmdate('Y-m-d H:i:s'),
                'next' => $nextCheck,
                'id' => $shipment->id,
            ]
        );
    }

    protected function insert(int $orderId, string $carrier, string $trackingNumber, int $accountId, bool $fromOrder): void
    {
        $trackingNumber = \trim($trackingNumber);
        if ($trackingNumber === '') {
            return;
        }

        $accountId = ($accountId > 0) ? $accountId : $this->accounts->findFor($orderId, $carrier);
        $this->database->run(
            'INSERT INTO `#__cbx_shipments` (`order_id`, `account_id`, `carrier`, `tracking_number`, `is_from_order`, `created_at`, `next_check`)
            VALUES (:order, :account, :carrier, :number, :own, :now, :next) ON DUPLICATE KEY UPDATE `is_from_order` = GREATEST(`is_from_order`, :own2)',
            [
                'order' => $orderId,
                'account' => ($accountId > 0) ? $accountId : null,
                'carrier' => \mb_substr(\trim($carrier), 0, 64),
                'number' => \mb_substr($trackingNumber, 0, 128),
                'own' => $fromOrder ? 1 : 0,
                'now' => \gmdate('Y-m-d H:i:s'),
                'next' => ($accountId > 0) ? \time() : null,
                'own2' => $fromOrder ? 1 : 0,
            ]
        );
    }

    protected function toShipment(Row $row): Shipment
    {
        $events = [];
        $list = \json_decode($row->string('events'), true);
        foreach (\is_array($list) ? $list : [] as $entry) {
            if (\is_array($entry)) {
                $event = new Row($entry);
                $events[] = new TrackingEvent($event->string('at'), $event->string('text'), $event->string('place'), TrackingStatus::tryFrom($event->string('status')) ?? TrackingStatus::Unknown);
            }
        }

        return new Shipment(
            $row->int('id'),
            $row->int('order_id'),
            $row->int('account_id'),
            $row->string('carrier'),
            $row->string('tracking_number'),
            TrackingStatus::tryFrom($row->string('status')) ?? TrackingStatus::Unknown,
            $row->string('expected_on'),
            $events,
            $row->string('created_at'),
            $row->string('checked_at'),
            $row->int('is_from_order') === 1
        );
    }
}
