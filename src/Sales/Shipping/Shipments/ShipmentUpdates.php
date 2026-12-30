<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Shipments;

use KenedoObserver;
use KLog;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccounts;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierModules;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierProblem;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierRunner;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingResult;
use Rovexo\CbxCore\Sales\Shipping\Carriers\TracksShipments;
use Rovexo\CbxCore\Store\ScheduledJobs\JobRuns;
use Rovexo\CbxCore\Store\ScheduledJobs\ScheduledJobs;

/**
 * Asks the carriers where the shipments are. All carriers are asked at the same time, each for all of its numbers.
 *
 * Events: `onCbxShipmentStatusChanged` (Shipment $before, TrackingResult $result) when a carrier reports another status.
 */
class ShipmentUpdates
{
    /** Seconds until a shipment is asked about again */
    protected const EVERY = 7200;

    /** Seconds until then after no answer, or while the carrier does not know the number */
    protected const EVERY_WITHOUT_ANSWER = 21600;

    /** Days after which a shipment that never arrived is no longer asked about */
    protected const GIVE_UP_AFTER = 60;

    public function __construct(
        protected Shipments $shipments,
        protected CarrierAccounts $accounts,
        protected CarrierModules $modules,
        protected CarrierRunner $runner,
        protected JobRuns $jobRuns
    ) {
    }

    /**
     * The work of the scheduled job `shipments_update` (configbox:shipments:update, WP-Cron) and of the in-request
     * cleanup, recorded as the job's run.
     *
     * @return array{asked: int, changed: int, problems: int}
     */
    public function run(?string $trigger = null, int $limit = 200): array
    {
        $report = ['asked' => 0, 'changed' => 0, 'problems' => 0];
        $startedAt = $this->jobRuns->recordStart(ScheduledJobs::SHIPMENTS_UPDATE, $trigger, $report);
        $status = 'failed';

        try {
            $this->shipments->followRecentOrders();
            $report = $this->refresh($this->shipments->getDue($limit));
            $status = 'done';
        } finally {
            $this->jobRuns->recordFinish(ScheduledJobs::SHIPMENTS_UPDATE, $trigger, $startedAt, $status, $report);
        }

        return $report;
    }

    /**
     * @param list<Shipment> $shipments
     * @return array{asked: int, changed: int, problems: int}
     */
    public function refresh(array $shipments): array
    {
        $byAccount = [];
        foreach ($shipments as $shipment) {
            $byAccount[$shipment->accountId][] = $shipment;
        }

        $report = ['asked' => 0, 'changed' => 0, 'problems' => 0];
        $jobs = [];
        foreach ($byAccount as $accountId => $list) {
            $account = $this->accounts->find($accountId);
            $module = ($account !== null) ? $this->modules->find($account->moduleKey) : null;
            if ($account !== null && $module instanceof TracksShipments) {
                $jobs[$accountId] = $module->track(\array_values(\array_unique(\array_map(static fn (Shipment $shipment): string => $shipment->trackingNumber, $list))), $account);
                continue;
            }
            // The account was deleted or its module cannot track
            foreach ($list as $shipment) {
                $this->shipments->keepAnswer($shipment, null, null);
            }
        }

        foreach ($this->runner->run($jobs) as $accountId => $answer) {
            if ($answer instanceof CarrierProblem) {
                $report['problems']++;
                KLog::log('Shipments of carrier account ' . $accountId . ': ' . $answer->getMessage(), 'warning');
            }
            foreach ($byAccount[$accountId] as $shipment) {
                $report['asked']++;
                $result = ($answer instanceof CarrierProblem) ? null : ($answer[$shipment->trackingNumber] ?? null);
                $this->shipments->keepAnswer($shipment, $result, $this->getNextCheck($shipment, $result));
                if ($result !== null && $result->status !== $shipment->status) {
                    $report['changed']++;
                    KenedoObserver::triggerEvent('onCbxShipmentStatusChanged', [$shipment, $result]);
                }
            }
        }

        return $report;
    }

    protected function getNextCheck(Shipment $shipment, ?TrackingResult $result): ?int
    {
        if ($result !== null && $result->status->isFinal()) {
            return null;
        }

        $created = ($shipment->createdAt !== '') ? \strtotime($shipment->createdAt . ' UTC') : false;
        if ($created !== false && $created < \time() - self::GIVE_UP_AFTER * 86400) {
            return null;
        }

        return \time() + (($result !== null) ? self::EVERY : self::EVERY_WITHOUT_ANSWER);
    }
}
