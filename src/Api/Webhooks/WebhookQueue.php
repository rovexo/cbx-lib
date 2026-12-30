<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use ConfigboxCustomerWebhooks;
use ConfigboxPunchoutDocuments;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\ScheduledJobs\JobLock;
use Rovexo\CbxCore\Store\ScheduledJobs\JobRuns;
use Rovexo\CbxCore\Store\ScheduledJobs\JobTriggers;
use Rovexo\CbxCore\Store\ScheduledJobs\ScheduledJobs;
use Throwable;

/**
 * Sends what is due: pending deliveries of queued subscriptions, and failed ones whose next attempt is now. The
 * maintenance job's and the command line's call.
 *
 * Every pass leaves a run record (JobRuns), which is how the back office tells whether
 * deliveries are on a schedule: the console command and a platform's own scheduler count, the maintenance job and
 * a click do not.
 *
 * One pass at a time (JobLock): two would send the same delivery twice.
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookQueue`.
 */
class WebhookQueue
{
    public function __construct(protected WebhookDeliveries $deliveries, protected WebhookAttempts $attempts, protected JobRuns $jobRuns, protected JobLock $lock)
    {
    }

    /**
     * @param int         $limit   At most this many attempts in one pass; at least one
     * @param bool        $force   Every pending or failed delivery, due or not (the command line's --now)
     * @param string|null $trigger A trigger of the scheduled jobs; default: console on the command line, manual otherwise
     * @return array<string, mixed> attempted, delivered, failed, dead (counts) and punchoutDocuments (what the
     *                              documents back to purchasing systems report); isBusy when another pass
     *                              is at work: nothing was done then, and no run is recorded
     */
    #[LegacyName('ConfigboxWebhookHelper::deliverDue')]
    public function deliverDue(int $limit = 100, bool $force = false, ?string $trigger = null): array
    {
        // Everything at once is what somebody asks for, also on the command line: that waits its turn
        if (!$this->lock->take(ScheduledJobs::WEBHOOKS_DELIVER, $force ? JobTriggers::MANUAL : $trigger)) {
            return ['attempted' => 0, 'delivered' => 0, 'failed' => 0, 'dead' => 0, 'isBusy' => true];
        }

        try {
            return $this->deliver($limit, $force, $trigger);
        } finally {
            $this->lock->release(ScheduledJobs::WEBHOOKS_DELIVER);
        }
    }

    /**
     * The pass itself, as deliverDue().
     *
     * @return array<string, mixed>
     */
    protected function deliver(int $limit, bool $force, ?string $trigger): array
    {
        $startedAt = $this->recordStart($trigger);

        // Customer webhooks' deliveries held too long are dropped first, so a webhook switched on again never
        // sends them
        $this->expireHeld();

        $report = ['attempted' => 0, 'delivered' => 0, 'failed' => 0, 'dead' => 0];

        foreach ($this->deliveries->getDueIds($limit, $force) as $deliveryId) {
            try {
                $delivery = $this->attempts->attempt($deliveryId);
            } catch (Throwable $e) {
                KLog::log('Webhooks: attempting delivery ' . $deliveryId . ' threw: ' . $e->getMessage(), WebhookEvents::LOG_CHANNEL);
                continue;
            }

            $report['attempted']++;
            $status = $delivery['status'] ?? null;

            if ($status === WebhookDeliveries::STATUS_OK) {
                $report['delivered']++;
            } elseif ($status === WebhookDeliveries::STATUS_DEAD) {
                $report['dead']++;
            } else {
                $report['failed']++;
            }
        }

        // The documents back to purchasing systems ride on the same schedule
        try {
            $report['punchoutDocuments'] = $this->deliverPunchoutDocuments($limit);
        } catch (Throwable $e) {
            KLog::log('PunchOut documents: the scheduled delivery failed: ' . $e->getMessage(), WebhookEvents::LOG_CHANNEL);
        }

        $this->recordFinish($trigger, $startedAt, $report);

        return $report;
    }

    /**
     * @return int The start time, for recordFinish()
     */
    protected function recordStart(?string $trigger): int
    {
        return $this->jobRuns->recordStart(ScheduledJobs::WEBHOOKS_DELIVER, $trigger);
    }

    /**
     * @param array<string, mixed> $report
     */
    protected function recordFinish(?string $trigger, int $startedAt, array $report): void
    {
        $this->jobRuns->recordFinish(ScheduledJobs::WEBHOOKS_DELIVER, $trigger, $startedAt, 'done', $report);
    }

    /**
     * Drops the deliveries customer webhooks held too long.
     */
    protected function expireHeld(): void
    {
        ConfigboxCustomerWebhooks::expireHeld();
    }

    /**
     * @return array<array-key, mixed> attempted, sent, retrying, failed
     */
    protected function deliverPunchoutDocuments(int $limit): array
    {
        return ConfigboxPunchoutDocuments::deliverDue($limit);
    }
}
