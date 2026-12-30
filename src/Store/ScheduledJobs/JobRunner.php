<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\ScheduledJobs;

use ConfigboxChatAnalysisScheduleHelper;
use ConfigboxChatVendorRelayHelper;
use ConfigboxCliHelper;
use ConfigboxTracking;
use InvalidArgumentException;
use KLog;
use Rovexo\CbxCore\Api\Webhooks\WebhookQueue;
use Rovexo\CbxCore\Assistant\Advisor\Reviews\ReviewSweep;
use Rovexo\CbxCore\Assistant\Recommendations\RecommendationReminders;
use Rovexo\CbxCore\Assistant\Recommendations\VendorReview;
use Rovexo\CbxCore\Catalog\Translation\BackgroundTranslation;
use Rovexo\CbxCore\Configurator\Links\ShortLinks;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Pricing\Tax\VatIdRechecks;
use Rovexo\CbxCore\Sales\Shipping\Shipments\ShipmentUpdates;
use Throwable;

/**
 * Runs the scheduled jobs' work the way their console commands do, recorded under the trigger given.
 *
 * A PLATFORM'S OWN SCHEDULER (WP-Cron, Magento's cron) calls run($jobKey, 'wp-cron') per job, or runDue('wp-cron')
 * on one frequent tick for all of them.
 *
 * The work of the jobs whose classes are from before the namespaces (the conversation review, the part sources,
 * the open payments, the licence check, the vendor relay, the conversion events) is called in small methods of
 * their own, so that a store or a test can stand in for it.
 */
class JobRunner
{
    public function __construct(
        protected ScheduledJobs $jobs,
        protected JobNeeds $needs,
        protected JobRuns $runs,
        protected JobTriggers $triggers,
        protected WebhookQueue $webhookQueue,
        protected VatIdRechecks $vatIdRechecks,
        protected ShortLinks $shortLinks,
        protected VendorReview $vendorReview,
        protected RecommendationReminders $recommendationReminders,
        protected ReviewSweep $reviewSweep,
        protected BackgroundTranslation $translation,
        protected ShipmentUpdates $shipmentUpdates
    ) {
    }

    /**
     * Runs one job's work.
     *
     * @param string|null $trigger null: console on the command line, manual otherwise
     * @return array<array-key, mixed>|null What the job's work returned; null when the job is not needed here
     * @throws InvalidArgumentException For a job that is not in the registry
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::run')]
    public function run(string $jobKey, ?string $trigger = null): ?array
    {
        if ($this->jobs->get($jobKey) === null) {
            throw new InvalidArgumentException('There is no scheduled job "' . $jobKey . '".');
        }

        if (!$this->needs->isNeeded($jobKey)) {
            return null;
        }

        $trigger ??= $this->triggers->getDefault();

        switch ($jobKey) {
            case ScheduledJobs::CHAT_ANALYSIS:
                return $this->reviewConversations($trigger);

            case ScheduledJobs::MATERIALS_SYNC:
                return $this->importPartSources($trigger);

            case ScheduledJobs::WEBHOOKS_DELIVER:
                return $this->webhookQueue->deliverDue(200, false, $trigger);

            case ScheduledJobs::PAYMENTS_POLL:
                return $this->pollPayments($trigger);

            case ScheduledJobs::LICENCE_REFRESH:
                $startedAt = $this->runs->recordStart(ScheduledJobs::LICENCE_REFRESH, $trigger);
                $result = $this->refreshLicence();
                // Not ready (no site address or key yet) is no failed run: nothing was sent.
                $this->runs->recordFinish(ScheduledJobs::LICENCE_REFRESH, $trigger, $startedAt, (!empty($result['ok']) || ($result['code'] ?? null) === 'NOT_READY') ? 'done' : 'failed');

                return $result;

                // The relay keeps no record of its own runs, so the record is written around it here.
            case ScheduledJobs::VENDOR_RELAY:
                return $this->runVendorRelay($trigger);

            case ScheduledJobs::RECOMMENDATION_REMINDERS:
                return $this->runRecommendationReminders($trigger);

            case ScheduledJobs::TRACKING_SEND:
                return $this->sendConversionEvents($trigger);

            case ScheduledJobs::VAT_ID_RECHECK:
                return $this->vatIdRechecks->recheckPending(50, $trigger);

            case ScheduledJobs::CONFIGURATION_LINKS_PRUNE:
                return $this->shortLinks->prune($trigger);

            case ScheduledJobs::TRANSLATION:
                return $this->translation->run($trigger);

            case ScheduledJobs::SHIPMENTS_UPDATE:
                return $this->shipmentUpdates->run($trigger);
        }

        return $this->runOtherJob($jobKey, $trigger);
    }

    /**
     * The work of a job that is none of the component's: nothing. A store's class runs its own jobs here, with
     * JobRuns::recordStart() and recordFinish() around the work.
     *
     * @return array<array-key, mixed>|null
     */
    protected function runOtherJob(string $jobKey, string $trigger): ?array
    {
        return null;
    }

    /**
     * Sends the due vendor recommendations and records the run - the console command's call, on every platform,
     * for a real (not --dry-run) run with the relay switched on.
     *
     * @return array<array-key, mixed> What the relay reports: due, sent, rejected, payload, error, deferredUntil
     * @throws Throwable What the relay threw, after the run is recorded as failed
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::runVendorRelay')]
    public function runVendorRelay(?string $trigger = null): array
    {
        $startedAt = $this->runs->recordStart(ScheduledJobs::VENDOR_RELAY, $trigger);

        try {
            $result = $this->relayToVendor();
        } catch (Throwable $e) {
            $this->runs->recordFinish(ScheduledJobs::VENDOR_RELAY, $trigger, $startedAt, 'failed');

            throw $e;
        }

        $this->runs->recordFinish(ScheduledJobs::VENDOR_RELAY, $trigger, $startedAt, empty($result['error']) ? 'done' : 'failed', [
            'sent' => self::number($result['sent'] ?? 0),
            'due'  => self::number($result['due'] ?? 0),
        ]);

        return $result;
    }

    /**
     * The reminders about recommendations (overdue items to whoever works on them and to the supervisor, the new
     * ones as a daily list), and the vendor items that wait for review while the relay is off - recorded as the
     * job's run. A job of its own since the reminders used to ride only on the review of the assistant
     * conversations, so a store without the assistant switched on sent none. Idempotent: an item is reminded of
     * once a day, the list goes out once a day.
     *
     * @return array{assignees: int, supervisor: int, digest: int}
     * @throws Throwable What sending threw, after the run is recorded as failed
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::runRecommendationReminders')]
    public function runRecommendationReminders(?string $trigger = null): array
    {
        $startedAt = $this->runs->recordStart(ScheduledJobs::RECOMMENDATION_REMINDERS, $trigger);

        try {
            $this->vendorReview->markDue();
            $result = $this->recommendationReminders->send();
        } catch (Throwable $e) {
            $this->runs->recordFinish(ScheduledJobs::RECOMMENDATION_REMINDERS, $trigger, $startedAt, 'failed');

            throw $e;
        }

        $this->runs->recordFinish(ScheduledJobs::RECOMMENDATION_REMINDERS, $trigger, $startedAt, 'done', [
            'assignees'  => $result['assignees'],
            'supervisor' => $result['supervisor'],
            'digest'     => $result['digest'],
        ]);

        return $result;
    }

    /**
     * Runs every job that matters here and whose recommended interval has passed since its last scheduled run -
     * for a scheduler that has one frequent tick instead of a line per job. One job failing is logged and does
     * not stop the others.
     *
     * @return list<string> The keys of the jobs that ran
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::runDue')]
    public function runDue(string $trigger = JobTriggers::WP_CRON): array
    {
        $ran = [];

        foreach ($this->jobs->getAll() as $jobKey => $job) {
            $jobKey = (string) $jobKey;

            // Done by the job that covers it.
            if (!empty($job['coveredBy'])) {
                continue;
            }

            if (!$this->needs->isNeeded($jobKey)) {
                continue;
            }

            $run = $this->runs->getLast($jobKey, true);

            if ($run !== null && ($this->now() - self::number($run['started_at'] ?? 0)) < self::number($job['interval'] ?? 0)) {
                continue;
            }

            try {
                $this->run($jobKey, $trigger);
                $ran[] = $jobKey;
            } catch (Throwable $e) {
                KLog::log('Scheduled jobs: "' . $jobKey . '" failed: ' . $e->getMessage(), 'error');
            }
        }

        return $ran;
    }

    /**
     * @return array<array-key, mixed> analyzed, failed, pruned, skipped
     */
    protected function reviewConversations(string $trigger): array
    {
        return $this->reviewSweep->run(ConfigboxChatAnalysisScheduleHelper::IDLE_MINUTES, 20, $trigger);
    }

    /**
     * @return array<array-key, mixed> Per source: id, title, status, message
     */
    protected function importPartSources(string $trigger): array
    {
        return self::asArray(StoreCall::call(['ConfigboxPartSyncHelper', 'runScheduled'], $trigger));
    }

    /**
     * @return array<array-key, mixed> One row per payment asked about: id, order_id, provider, from, to
     */
    protected function pollPayments(string $trigger): array
    {
        return \class_exists('ConfigboxPaymentService') ? self::asArray(\ConfigboxPaymentService::pollPending(30, 50, $trigger)) : [];
    }

    /**
     * @return array<array-key, mixed> ok, code, message
     */
    protected function refreshLicence(): array
    {
        return self::asArray(ConfigboxCliHelper::refreshLicence(false));
    }

    /**
     * @return array<array-key, mixed> due, sent, rejected, payload, error, deferredUntil
     */
    protected function relayToVendor(): array
    {
        return self::asArray(ConfigboxChatVendorRelayHelper::relayPending());
    }

    /**
     * @return array<array-key, mixed> sent, failed
     */
    protected function sendConversionEvents(string $trigger): array
    {
        return self::asArray(ConfigboxTracking::sendQueued(200, $trigger));
    }

    /**
     * What a class from before the namespaces answered, as the list of values it is
     *
     * @return array<array-key, mixed>
     */
    protected static function asArray(mixed $answer): array
    {
        return \is_array($answer) ? $answer : [];
    }

    /**
     * A whole number out of a record or an entry, as PHP's cast gave it
     */
    protected static function number(mixed $value): int
    {
        return \is_scalar($value) ? (int) $value : 0;
    }

    /**
     * @return int The time, as a unix timestamp
     */
    protected function now(): int
    {
        return \time();
    }
}
