<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use ConfigboxCommerce2OrderMail;
use KenedoObserver;
use Rovexo\CbxCore\Sales\Shipping\Shipments\Shipment;
use Rovexo\CbxCore\Sales\Shipping\Shipments\Shipments;

/**
 * The moment parcels leave: they become the order's shipments where they have a tracking number, the order becomes
 * shipped or partly shipped, and each customer gets one e-mail about all of it.
 *
 * Events: `onCbxPackagesBeforeHandedOver` (list<Package> &$packages, DispatchOrder $order);
 * `onCbxPackagesHandedOver` (list<Package> $packages, DispatchOrder $order, string $status).
 */
class HandOver
{
    public function __construct(
        protected Packages $packages,
        protected DispatchOrders $orders,
        protected Shipments $shipments,
        protected OrderProgress $progress
    ) {
    }

    /**
     * @param list<int> $packageIds Those that are not packed are left out
     * @param bool      $notify     Whether the customers get the e-mail "Your order is on its way"
     * @return array{packages: int, orders: list<int>, mailProblems: list<string>} mailProblems: numbers of orders whose e-mail was not sent
     */
    public function run(array $packageIds, bool $notify): array
    {
        $byOrder = [];
        foreach ($this->packages->getByIds($packageIds) as $package) {
            if ($package->state === Package::PACKED) {
                $byOrder[$package->orderId][] = $package;
            }
        }

        $report = ['packages' => 0, 'orders' => [], 'mailProblems' => []];
        foreach ($this->orders->getByIds(\array_keys($byOrder)) as $order) {
            $going = $byOrder[$order->getId()];
            // A store that lets nothing go empties the list: then nothing happened
            KenedoObserver::triggerEvent('onCbxPackagesBeforeHandedOver', [&$going, $order]);
            if (\count($going) === 0) {
                continue;
            }
            foreach ($going as $package) {
                $this->packages->handOver($package->id, $package->carrier, $package->trackingNumber, $this->addShipment($package));
            }
            $order = $order->withPackages($this->packages->getOfOrder($order->getId()));
            $status = $this->progress->follow($order);
            KenedoObserver::triggerEvent('onCbxPackagesHandedOver', [$going, $order, $status]);

            $report['packages'] += \count($going);
            $report['orders'][] = $order->getId();
            // Who fetches the order is standing there
            if ($notify && !$order->isPickup() && !$this->mail($order->getId())) {
                $report['mailProblems'][] = $order->getNumber();
            }
        }

        return $report;
    }

    /**
     * Pressed too early: the parcels wait for the carrier again and the order's status follows. The e-mail is out.
     */
    public function takeBack(Package $package): void
    {
        if ($package->state !== Package::HANDED_OVER) {
            return;
        }
        if ($package->shipmentId > 0) {
            $this->shipments->remove($package->orderId, $package->shipmentId);
        }
        $this->packages->takeBack($package->id);
        $order = $this->orders->find($package->orderId);
        if ($order !== null) {
            $this->progress->follow($order);
        }
    }

    /** @return int The shipment's id, 0 for a parcel without a number: nobody can follow it */
    protected function addShipment(Package $package): int
    {
        if ($package->trackingNumber === '') {
            return 0;
        }
        $this->shipments->addToOrder($package->orderId, $package->carrier, $package->trackingNumber, $package->accountId);
        $found = \array_values(\array_filter(
            $this->shipments->getOfOrder($package->orderId),
            static fn (Shipment $shipment): bool => $shipment->trackingNumber === $package->trackingNumber
        ));

        return $found[0]->id ?? 0;
    }

    protected function mail(int $orderId): bool
    {
        $result = ConfigboxCommerce2OrderMail::resend($orderId, ConfigboxCommerce2OrderMail::CUSTOMER_SHIPPED);

        return !empty($result['ok']);
    }
}
