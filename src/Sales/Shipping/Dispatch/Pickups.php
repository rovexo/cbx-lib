<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierProblem;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierRunner;
use Rovexo\CbxCore\Sales\Shipping\Carriers\ShipFrom;

/**
 * Books carriers to fetch packed parcels (table cbx_carrier_pickups).
 *
 * Event: `onCbxPickupBooked` (int $pickupId, PickupRequest $request, list<Package> $packages).
 */
class Pickups
{
    public function __construct(
        protected Database $database,
        protected DispatchFeatures $features,
        protected Packages $packages,
        protected CarrierRunner $runner,
        protected ShipFrom $shipFrom
    ) {
    }

    /**
     * @param list<Package> $packages Of one carrier, with labels of one account
     * @throws CarrierProblem
     */
    public function offer(array $packages, string $day, string $from, string $until): PickupOffer
    {
        [$module, $account, $request] = $this->prepare($packages, $day, $from, $until);
        $answer = $this->runner->run([$module->offerPickup($request, $account)])[0];

        return ($answer instanceof CarrierProblem) ? throw $answer : $answer;
    }

    /**
     * @param list<Package> $packages
     * @throws CarrierProblem
     */
    public function book(PickupOffer $offer, array $packages, string $day, string $from, string $until): void
    {
        [$module, $account, $request] = $this->prepare($packages, $day, $from, $until);
        $confirmation = $this->runner->run([$module->bookPickup($offer, $request, $account)])[0];
        if ($confirmation instanceof CarrierProblem) {
            throw $confirmation;
        }
        $id = $this->database->insert(
            'INSERT INTO `#__cbx_carrier_pickups` (`account_id`, `reference`, `day`, `from_time`, `until_time`, `parcels`, `price`, `currency`, `created_at`)
            VALUES (:account, :reference, :day, :from, :until, :parcels, :price, :currency, :now)',
            [
                'account' => $account->id, 'reference' => \mb_substr($confirmation, 0, 191), 'day' => $day, 'from' => $from, 'until' => $until,
                'parcels' => \count($packages), 'price' => $offer->price, 'currency' => $offer->currency, 'now' => \gmdate('Y-m-d H:i:s'),
            ]
        );
        $this->packages->setPickup(\array_map(static fn (Package $package): int => $package->id, $packages), $id);
        KenedoObserver::triggerEvent('onCbxPickupBooked', [$id, $request, $packages]);
    }

    /**
     * @param list<int> $ids
     * @return array<int, array{day: string, from: string, until: string, reference: string}>
     */
    public function getByIds(array $ids): array
    {
        $pickups = [];
        foreach (($ids !== []) ? $this->database->getRows('SELECT * FROM `#__cbx_carrier_pickups` WHERE `id` IN (:ids)', ['ids' => $ids]) : [] as $values) {
            $row = new Row($values);
            $pickups[$row->int('id')] = ['day' => $row->string('day'), 'from' => $row->string('from_time'), 'until' => $row->string('until_time'), 'reference' => $row->string('reference')];
        }

        return $pickups;
    }

    /**
     * @param list<Package> $packages
     * @return array{BooksPickups, \Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccount, PickupRequest}
     * @throws CarrierProblem
     */
    protected function prepare(array $packages, string $day, string $from, string $until): array
    {
        $first = $packages[0] ?? null;
        $account = ($first !== null) ? ($this->features->getPickupAccounts()[$first->accountId] ?? null) : null;
        $module = ($account !== null) ? $this->features->getModule($account->id) : null;
        $address = $this->shipFrom->getAddress();
        if ($first === null || $account === null || $address === null || !$module instanceof BooksPickups) {
            throw new CarrierProblem(CarrierProblem::SETTINGS, KText::_('CBX_PICKUP_NOT_POSSIBLE', 'No pick-up can be booked for these parcels.'));
        }
        if (\preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1 || \preg_match('/^\d{2}:\d{2}$/', $from) !== 1 || \preg_match('/^\d{2}:\d{2}$/', $until) !== 1 || $until <= $from) {
            throw new CarrierProblem(CarrierProblem::SETTINGS, KText::_('CBX_PICKUP_TIME', 'Enter the day and from when until when the parcels can be fetched.'));
        }

        return [$module, $account, new PickupRequest(
            $address,
            \array_map(static fn (Package $package): string => $package->labelReference, $packages),
            $first->service,
            (float) \array_sum(\array_map(static fn (Package $package): float => $package->weight, $packages)),
            $day,
            $from,
            $until
        )];
    }
}
