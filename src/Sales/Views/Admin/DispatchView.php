<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Views\Admin;

use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingStatus;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchCriteria;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchOrder;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchOrders;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchPage;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Package;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Packages;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\PackingSuggestion;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Pickups;
use Rovexo\CbxCore\Sales\Shipping\Shipments\Shipment;
use Rovexo\CbxCore\Sales\Shipping\Shipments\Shipments;
use Rovexo\CbxCore\Sales\Shipping\Shipments\ShipmentTexts;

/**
 * Dispatch: what has to go out, what is packed, what is on its way. Parts to override alone: `tabs`, `toship` with
 * `filters`, `selection` and `order` (a row), `packed` with `group` and `pickup`, `moving`.
 */
#[LegacyName('ConfigboxViewAdmindispatch')]
class DispatchView extends DispatchScreen
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'admindispatch';

    public const TO_SHIP = 'toship';
    public const PACKED = 'packed';
    public const MOVING = 'moving';
    public const ATTENTION = 'attention';

    public string $tab = self::TO_SHIP;

    /** @var array<string, array{title: string, count: int}> The tabs this store has */
    public array $tabs = [];

    public DispatchCriteria $criteria;

    public ?DispatchPage $page = null;

    /** For the part `order`: the order of the row */
    public ?DispatchOrder $order = null;

    /** @var bool Whether any order on the page says how it is delivered */
    public bool $showDelivery = false;

    /** @var array<string, list<array{order: DispatchOrder, package: Package, position: int, of: int}>> Tab "Packed": by who takes them */
    public array $groups = [];

    /** For the part `group`: its key in $groups */
    public string $group = '';

    /** @var bool For the part `group`: whether a carrier can be booked to fetch its parcels */
    public bool $canBookPickup = false;

    /** @var array<int, array{day: string, from: string, until: string, reference: string}> Booked pick-ups by id */
    public array $pickups = [];

    /** @var list<array{shipment: Shipment, order: DispatchOrder}> Tabs "On the way" and "Needs attention" */
    public array $shipments = [];

    public ShipmentTexts $shipmentTexts;

    /** @return string */
    public function getPageTitle()
    {
        return KText::_('CBX_DISPATCH', 'Dispatch');
    }

    public function prepareTemplateVars(): void
    {
        parent::prepareTemplateVars();
        $this->shipmentTexts = Cbx::get(ShipmentTexts::class);
        $orders = Cbx::get(DispatchOrders::class);

        $this->tabs[self::TO_SHIP] = ['title' => KText::_('CBX_DISPATCH_TAB_TO_SHIP', 'To ship'), 'count' => $orders->countWaiting()];
        $this->tabs[self::PACKED] = ['title' => KText::_('CBX_DISPATCH_TAB_PACKED', 'Packed'), 'count' => Cbx::get(Packages::class)->countPacked()];
        if ($this->features->hasTracking()) {
            $counts = Cbx::get(Shipments::class)->countByStatus();
            $sum = static fn (array $statuses): int => (int) \array_sum(\array_map(static fn (TrackingStatus $status): int => $counts[$status->value] ?? 0, $statuses));
            $this->tabs[self::MOVING] = ['title' => KText::_('CBX_DISPATCH_TAB_MOVING', 'On the way'), 'count' => $sum(self::getStatuses(self::MOVING))];
            $this->tabs[self::ATTENTION] = ['title' => KText::_('CBX_DISPATCH_TAB_ATTENTION', 'Needs attention'), 'count' => $sum(self::getStatuses(self::ATTENTION))];
        }
        $tab = KRequest::getKeyword('tab', self::TO_SHIP);
        $this->tab = isset($this->tabs[$tab]) ? $tab : self::TO_SHIP;

        match ($this->tab) {
            self::PACKED => $this->preparePacked($orders),
            self::MOVING, self::ATTENTION => $this->prepareShipments($orders),
            default => $this->prepareToShip($orders),
        };
    }

    /**
     * @return list<TrackingStatus>
     */
    public static function getStatuses(string $tab): array
    {
        return ($tab === self::ATTENTION)
            ? [TrackingStatus::Problem, TrackingStatus::Returned]
            : [TrackingStatus::Unknown, TrackingStatus::Announced, TrackingStatus::InTransit, TrackingStatus::OutForDelivery, TrackingStatus::ReadyForPickup];
    }

    /**
     * @return array{int, float} How many parcels an order's open pieces make, and what they weigh
     */
    public function getParcels(DispatchOrder $order): array
    {
        $packages = Cbx::get(PackingSuggestion::class)->getOpenPackages($order);

        return [\count($packages), (float) \array_sum(\array_map(static fn (Package $package): float => $package->weight, $packages))];
    }

    public function isPickupGroup(string $group): bool
    {
        return $group === 'pickup';
    }

    protected function prepareToShip(DispatchOrders $orders): void
    {
        $this->criteria = new DispatchCriteria(
            \trim((string) KRequest::getString('search', '')),
            (string) KRequest::getString('carrier', ''),
            (string) KRequest::getString('country', ''),
            KRequest::getInt('older', 0) === 1,
            (int) KRequest::getInt('page', 1)
        );
        $this->page = $orders->getWaiting($this->criteria);
        $this->showDelivery = \array_filter($this->page->orders, static fn (DispatchOrder $order): bool => $order->delivery !== null) !== [];
    }

    protected function preparePacked(DispatchOrders $orders): void
    {
        $packages = Cbx::get(Packages::class)->getPacked();
        $byId = [];
        foreach ($orders->getByIds(\array_values(\array_unique(\array_map(static fn (Package $package): int => $package->orderId, $packages)))) as $order) {
            $byId[$order->getId()] = $order;
        }
        foreach ($packages as $package) {
            $order = $byId[$package->orderId] ?? null;
            if ($order === null) {
                continue;
            }
            $all = $order->getPackages(Package::PACKED, Package::HANDED_OVER);
            $position = (int) \array_search($package->id, \array_map(static fn (Package $other): int => $other->id, $all), true) + 1;
            // Pick-ups are booked with an account; the driver of one carrier takes no other's parcels
            $group = $order->isPickup() ? 'pickup' : $package->accountId . '|' . (($package->carrier !== '') ? $package->carrier : ($order->delivery->carrier ?? ''));
            $this->groups[$group][] = ['order' => $order, 'package' => $package, 'position' => $position, 'of' => \count($all)];
        }
        \ksort($this->groups);
        $this->pickups = Cbx::get(Pickups::class)->getByIds(\array_values(\array_unique(\array_filter(\array_map(static fn (Package $package): int => $package->pickupId, $packages)))));
    }

    protected function prepareShipments(DispatchOrders $orders): void
    {
        $shipments = Cbx::get(Shipments::class)->getByStatus(self::getStatuses($this->tab));
        $byId = [];
        foreach ($orders->getByIds(\array_values(\array_unique(\array_map(static fn (Shipment $shipment): int => $shipment->orderId, $shipments)))) as $order) {
            $byId[$order->getId()] = $order;
        }
        foreach ($shipments as $shipment) {
            if (isset($byId[$shipment->orderId])) {
                $this->shipments[] = ['shipment' => $shipment, 'order' => $byId[$shipment->orderId]];
            }
        }
    }
}
