<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Properties\ListState;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Delivery\DeliverySettings;
use Rovexo\CbxCore\Sales\Delivery\OrderDeliveryList;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingStatus;
use Rovexo\CbxCore\Sales\Shipping\Shipments\Shipment;
use Rovexo\CbxCore\Sales\Shipping\Shipments\Shipments;
use Rovexo\CbxCore\Sales\Shipping\Shipments\ShipmentTexts;

/**
 * The column "Delivery" of the back office's orders list and its filter: what has to be shipped, what is on its way.
 */
class OrderShippingList
{
    public const TO_SHIP = 'to_ship';
    public const MOVING = 'moving';
    public const ATTENTION = 'attention';
    public const DELIVERED = 'delivered';

    /** @var array<int, list<Shipment>> */
    protected array $shipments = [];

    /** @var array<int, array{int, int}> Order id => pieces sent, pieces ordered; for the partly shipped ones */
    protected array $pieces = [];

    public function __construct(
        protected Shipments $all,
        protected ShipmentTexts $texts,
        protected OrderDeliveryList $methods,
        protected DispatchOrders $orders,
        protected DispatchFeatures $features,
        protected DeliverySettings $delivery
    ) {
    }

    /**
     * Reads for all orders of a list at once what getState() needs.
     *
     * @param iterable<object> $records
     */
    public function prepare(iterable $records): void
    {
        $ids = [];
        $partly = [];
        foreach ($records as $record) {
            $row = new Row(\get_object_vars($record));
            $ids[] = $row->int('id');
            if ($row->string('status') === OrderProgress::PARTLY_SHIPPED) {
                $partly[] = $row->int('id');
            }
        }
        $this->shipments = $this->all->getOfOrders($ids) + \array_fill_keys($ids, []);
        foreach ($this->orders->getByIds($partly) as $order) {
            $this->pieces[$order->getId()] = [$order->countSent(), $order->countPieces()];
        }
    }

    public function getState(object $record): ListState
    {
        $row = new Row(\get_object_vars($record));
        $id = $row->int('id');
        if (!isset($this->shipments[$id])) {
            $this->prepare([$record]);
        }
        // The method has a column of its own while the checkout offers methods
        $method = $this->delivery->isEnabled() ? '' : $this->methods->getCellText($record);
        $status = $row->string('status');
        // Only a connected carrier says where a parcel is
        $followed = \array_values(\array_filter($this->shipments[$id], static fn (Shipment $shipment): bool => $shipment->accountId > 0));
        $pieces = isset($this->pieces[$id]) ? \sprintf(KText::_('CBX_DISPATCH_PIECES_SENT', '%1$s of %2$s pieces'), ...$this->pieces[$id]) : '';

        if ($followed !== []) {
            $overall = $this->texts->getOverallStatus($followed);
            $isDone = $overall === TrackingStatus::Delivered && $pieces === '';
            $needsHelp = \in_array($overall, [TrackingStatus::Problem, TrackingStatus::Returned], true);

            return new ListState(
                $needsHelp ? ListState::ATTENTION : ($isDone ? ListState::OK : ListState::NEUTRAL),
                $this->texts->getStatus($overall),
                \implode(' · ', \array_filter([$pieces, $this->texts->getSummary($followed)], static fn (string $part): bool => $part !== ''))
            );
        }
        if ($this->isToShip($row)) {
            return new ListState(ListState::NEUTRAL, KText::_('CBX_DISPATCH_TAB_TO_SHIP', 'To ship'), ($pieces !== '') ? $pieces : $method);
        }

        return ($method !== '' && $status !== 'cancelled') ? new ListState(ListState::NEUTRAL, $method) : new ListState(ListState::NEUTRAL, '');
    }

    /**
     * @return array<string, string> Value => words, those a store can have
     */
    public function getChoices(): array
    {
        $choices = [self::TO_SHIP => KText::_('CBX_DISPATCH_TAB_TO_SHIP', 'To ship')];
        if ($this->features->hasTracking()) {
            $choices += [
                self::MOVING => KText::_('CBX_DISPATCH_TAB_MOVING', 'On the way'),
                self::ATTENTION => KText::_('CBX_DISPATCH_TAB_ATTENTION', 'Needs attention'),
                self::DELIVERED => KText::_('CBX_SHIPMENT_DELIVERED', 'Delivered'),
            ];
        }

        return $choices;
    }

    /**
     * @param string $value One of getChoices()
     * @param string $table Alias of the orders' table
     * @return string|null SQL condition
     */
    public function getWhere(string $value, string $table): ?string
    {
        $table = '`' . \str_replace('`', '', $table) . '`';
        $has = static fn (string $statuses): string => 'EXISTS (SELECT 1 FROM `#__cbx_shipments` AS `cbxs` WHERE `cbxs`.`order_id` = ' . $table . '.`id` AND `cbxs`.`account_id` IS NOT NULL AND `cbxs`.`status` IN (' . $statuses . '))';
        $moving = "'unknown', 'announced', 'in_transit', 'out_for_delivery', 'ready_for_pickup'";
        $trouble = "'problem', 'returned'";

        return match ($value) {
            self::TO_SHIP => '(' . $table . ".`status` IN ('pending', 'confirmed', 'partly_shipped') AND " . $table . '.`awaiting_payment` = 0 AND (' . $table . ".`paid` = '1' OR " . $table . '.`ordered_on_account` = 1 OR ' . $table . ".`payment_provider_key` = 'invoice'))",
            self::MOVING => $has($moving),
            self::ATTENTION => $has($trouble),
            self::DELIVERED => '(' . $has("'delivered'") . ' AND NOT ' . $has($moving . ', ' . $trouble) . ')',
            default => null,
        };
    }

    protected function isToShip(Row $row): bool
    {
        return \in_array($row->string('status'), ['pending', 'confirmed', OrderProgress::PARTLY_SHIPPED], true)
            && ($row->bool('paid') || $row->bool('ordered_on_account') || $row->string('payment_provider_key') === 'invoice');
    }
}
