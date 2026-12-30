<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use KenedoObserver;
use KLog;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccount;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierProblem;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierRates;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierRunner;
use Rovexo\CbxCore\Sales\Shipping\Carriers\RateRequest;
use Rovexo\CbxCore\Sales\Shipping\Carriers\ShipFrom;

/**
 * Buys and cancels the labels of parcels.
 *
 * A label costs the store money, so: the price is asked again right before buying, and where it is higher than what the
 * staff saw, nothing is bought; a parcel is claimed first, so that two clicks buy one label.
 *
 * Events: `onCbxLabelsPlanned` (list<LabelOffer> &$offers, DispatchOrder $order, list<Package> $packages);
 * `onCbxLabelBought` (Package $package, Label $label, DispatchOrder $order); `onCbxLabelCancelled` (Package $package).
 */
class Labels
{
    /** Parcels at a time: carriers turn away stores that ask for many at once */
    protected const AT_ONCE = 3;

    public function __construct(
        protected DispatchFeatures $features,
        protected Packages $packages,
        protected LabelFiles $files,
        protected CarrierRates $rates,
        protected CarrierRunner $runner,
        protected ShipFrom $shipFrom,
        protected Customs $customs
    ) {
    }

    /**
     * The services and prices for orders' open parcels. Orders whose buyers chose a carrier's service ask that carrier
     * only, unless $everything is wanted.
     *
     * @param list<DispatchOrder>       $orders
     * @param array<int, list<Package>> $packages By order id: the parcels to price
     * @return array<int, LabelPlan> By order id
     */
    public function plan(array $orders, array $packages, bool $everything = false): array
    {
        $from = $this->shipFrom->getAddress();
        $accounts = $this->features->getLabelAccounts();
        $plans = [];
        $questions = [];

        foreach ($orders as $order) {
            $id = $order->getId();
            $open = \array_values(\array_filter($packages[$id] ?? [], static fn (Package $package): bool => !$package->hasLabel() && $package->items !== []));
            $problem = $this->getProblem($order, $open, $from !== null);
            if ($problem !== '' || $from === null) {
                $plans[$id] = new LabelPlan($order, $open, problem: $problem);
                continue;
            }
            $chosen = $this->getChosen($order)->int('carrierAccountId');
            $asked = (!$everything && isset($accounts[$chosen])) ? [$accounts[$chosen]] : \array_values($accounts);
            $parcels = \array_map(static fn (Package $package) => $package->toParcel($order->getValueOf($package)), $open);
            $questions[$id] = ['request' => new RateRequest($from, $order->shipTo, $parcels, \date('Y-m-d')), 'accounts' => $asked];
            $plans[$id] = new LabelPlan($order, $open);
        }

        foreach (\array_chunk($questions, self::AT_ONCE, true) as $some) {
            foreach ($this->rates->askAll($some) as $id => $quotes) {
                $offers = [];
                $detail = '';
                foreach ($quotes as $quote) {
                    $detail = ($quote->problem !== null && $detail === '') ? $quote->problem->getMessage() : $detail;
                    foreach ($quote->rates as $rate) {
                        $offers[] = new LabelOffer($quote->account->id, $quote->account->title, $rate, $quote->account->test);
                    }
                }
                $plans[$id] = $this->choose($plans[$id], $offers, $detail);
            }
        }

        return $plans;
    }

    /**
     * Buys a label for each parcel of a plan.
     *
     * @param string $key   LabelOffer::getKey() of what the staff chose
     * @param float  $price What they saw for all of the plan's parcels
     */
    public function buy(LabelPlan $plan, string $key, float $price): LabelOutcome
    {
        $offer = $plan->find($key);
        $from = $this->shipFrom->getAddress();
        $account = ($offer !== null) ? ($this->features->getLabelAccounts()[$offer->accountId] ?? null) : null;
        $module = ($account !== null) ? $this->features->getModule($account->id) : null;
        if ($offer === null || $from === null || $account === null || !$module instanceof MakesLabels) {
            return new LabelOutcome($plan->order, [], ($plan->detail !== '') ? $plan->detail : KText::_('CBX_LABEL_NOT_OFFERED', 'The carrier does not offer this service for the parcels.'));
        }
        if ($offer->rate->net > $price + 0.005) {
            return new LabelOutcome($plan->order, [], KText::_('CBX_LABEL_PRICE_CHANGED', 'The price of the carrier has changed. Look at the new price and buy again.'));
        }

        $jobs = [];
        $claimed = [];
        foreach ($plan->packages as $package) {
            if ($package->id === 0 || !$this->packages->claimLabel($package->id)) {
                continue;
            }
            $claimed[$package->id] = $package;
            $jobs[$package->id] = $module->buyLabel(new LabelRequest(
                $from,
                $plan->order->shipTo,
                $package->toParcel($plan->order->getValueOf($package)),
                $offer->rate->service,
                $offer->rate->net,
                $offer->rate->currency,
                $plan->order->getNumber(),
                'cbx-' . \substr(\hash('sha256', \implode('|', [$from->company, $from->postalCode, $plan->order->getNumber(), $package->id])), 0, 24),
                $this->customs->getDeclaration($plan->order, $package)
            ), $account);
        }

        $bought = [];
        $problem = ($claimed === []) ? KText::_('CBX_LABEL_BEING_BOUGHT', 'A label for this parcel is being bought already.') : '';
        foreach (\array_chunk($jobs, self::AT_ONCE, true) as $some) {
            // After a refusal nothing more is bought for the order: its parcels travel together
            if ($problem !== '') {
                \array_map(fn (int $id) => $this->packages->releaseLabel($id), \array_keys($some));
                continue;
            }
            foreach ($this->runner->run($some) as $id => $label) {
                if ($label instanceof CarrierProblem) {
                    $this->packages->releaseLabel($id);
                    $problem = $label->getMessage();
                    KLog::log('No label for order ' . $plan->order->getNumber() . ' from carrier account ' . $account->id . ': ' . $problem, 'warning');
                    continue;
                }
                $this->keep($plan->order, $claimed[$id], $label, $offer, $account, \count($claimed));
                $bought[] = $id;
            }
        }

        return new LabelOutcome($plan->order, $bought, $problem);
    }

    /**
     * @throws CarrierProblem Where the carrier does not take the label back
     */
    public function cancel(Package $package): void
    {
        $account = $this->features->getLabelAccounts()[$package->accountId] ?? null;
        $module = $this->features->getModule($package->accountId);
        if ($account === null || !$module instanceof MakesLabels || !$package->hasLabel() || $package->state === Package::HANDED_OVER) {
            throw new CarrierProblem(CarrierProblem::SETTINGS, KText::_('CBX_LABEL_CANCEL_NOT_POSSIBLE', 'This label cannot be cancelled here. Cancel it in your account with the carrier.'));
        }
        $answer = $this->runner->run([$module->cancelLabel($package->labelReference, $account)])[0];
        if ($answer instanceof CarrierProblem) {
            throw $answer;
        }
        if ($answer !== true) {
            throw new CarrierProblem(CarrierProblem::ANSWER, KText::_('CBX_LABEL_CANCEL_REFUSED', 'The carrier does not take this label back.'));
        }
        $this->packages->dropLabel($package->id);
        $this->files->delete($package);
        KenedoObserver::triggerEvent('onCbxLabelCancelled', [$package]);
    }

    /**
     * What the buyer chose and paid for: carrierAccountId, carrierService, carrierPrice, carrierCurrency.
     */
    public function getChosen(DispatchOrder $order): Row
    {
        return new Row($order->delivery->extra ?? []);
    }

    /**
     * The label is paid: whatever fails from here on must not make it look as if there were none.
     */
    protected function keep(DispatchOrder $order, Package $package, Label $label, LabelOffer $offer, CarrierAccount $account, int $parcels): void
    {
        $file = '';
        $customs = '';
        try {
            $file = ($label->image !== '') ? $this->files->keepLabel($package->id, $label->image) : '';
            $customs = $this->files->keepCustoms($package->id, $label->customsPdf);
        } catch (\Throwable $error) {
            KLog::log('The label ' . $label->reference . ' of order ' . $order->getNumber() . ' was bought and could not be kept: ' . $error->getMessage(), 'error');
        }
        // A carrier that names no price took what it had offered; it was for all parcels
        if ($label->price === null) {
            $label = new Label($label->reference, $label->trackingNumber, $label->carrier, \round($offer->rate->net / \max(1, $parcels), 2), $offer->rate->currency, '');
        }
        $this->packages->save($package->with(['accountId' => $account->id, 'service' => $offer->rate->service, 'serviceTitle' => $offer->rate->title]));
        $this->packages->keepLabel($package->id, $label, $file, $customs);
        KenedoObserver::triggerEvent('onCbxLabelBought', [$this->packages->getByIds([$package->id])[0] ?? $package, $label, $order]);
    }

    /**
     * @param list<Package> $packages
     */
    protected function getProblem(DispatchOrder $order, array $packages, bool $hasFrom): string
    {
        if ($packages === []) {
            return LabelPlan::NOTHING;
        }
        if ($order->isPickup()) {
            return LabelPlan::PICKUP;
        }
        if (!$hasFrom) {
            return LabelPlan::NO_ADDRESS;
        }
        foreach ($packages as $package) {
            if ($package->weight <= 0 || !$package->size->isComplete()) {
                return LabelPlan::NO_SIZE;
            }
        }

        return $this->customs->isMissing($order) ? LabelPlan::NO_CUSTOMS : '';
    }

    /**
     * @param list<LabelOffer> $offers
     */
    protected function choose(LabelPlan $plan, array $offers, string $detail): LabelPlan
    {
        \usort($offers, static fn (LabelOffer $a, LabelOffer $b): int => $a->rate->net <=> $b->rate->net);
        $packages = $plan->packages;
        KenedoObserver::triggerEvent('onCbxLabelsPlanned', [&$offers, $plan->order, $packages]);
        $wanted = $this->getChosen($plan->order);
        $buyers = null;
        foreach ($offers as $offer) {
            if ($offer->accountId === $wanted->int('carrierAccountId') && $offer->rate->service === $wanted->string('carrierService')) {
                $buyers = $offer;
            }
        }

        return new LabelPlan($plan->order, $packages, $offers, $buyers ?? $offers[0] ?? null, $buyers !== null, ($offers === []) ? LabelPlan::NO_PRICE : '', $detail);
    }
}
