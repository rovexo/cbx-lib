<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\ScheduledJobs;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The jobs a store's server is meant to run on a schedule: which there are.
 *
 * Nobody can look into a server's crontab from PHP, so "is the job set up" is answered from the other end: every
 * run of a job's work writes a record (JobRuns), and a job that matters (JobNeeds) but has no recent record of a
 * SCHEDULED run is reported as missing (JobStatus) - on the screen of the feature it serves and in the dashboard's
 * health list.
 *
 * TO ADD A JOB: add its entry to getAll(), call JobRuns::recordStart()/recordFinish() around its work in SHARED
 * code (not in a platform's console wrapper - WordPress and Magento have their own wrappers and would miss it), add
 * its texts (JobTexts), its condition (JobNeeds), a case in JobRunner::run(), and a section with the job's name as
 * the heading in docs/admin-guide/getting-started/schedule-the-recurring-scripts.md.
 *
 * A store adds a job of its own with classes of these names under `CbxCustom\Store\ScheduledJobs\` in its
 * customization folder: ScheduledJobs (the entry), JobNeeds::isOtherJobNeeded(), JobTexts::getTextsOfOtherJob()
 * and JobRunner::runOtherJob().
 */
class ScheduledJobs
{
    public const CHAT_ANALYSIS = 'chat_analysis';
    public const VENDOR_RELAY = 'vendor_relay';
    public const MATERIALS_SYNC = 'materials_sync';
    public const WEBHOOKS_DELIVER = 'webhooks_deliver';
    public const PAYMENTS_POLL = 'payments_poll';
    public const LICENCE_REFRESH = 'licence_refresh';
    public const RECOMMENDATION_REMINDERS = 'recommendation_reminders';
    public const VAT_ID_RECHECK = 'vat_id_recheck';
    public const TRACKING_SEND = 'tracking_send';
    public const CONFIGURATION_LINKS_PRUNE = 'configuration_links_prune';
    public const TRANSLATION = 'translation';
    public const SHIPMENTS_UPDATE = 'shipments_update';

    /** The guide article on scheduling the jobs, relative to docs/admin-guide. */
    public const HELP_ARTICLE = 'getting-started/schedule-the-recurring-scripts.md';

    /**
     * The schedulable jobs. Per job:
     *
     *   command      the console command without the platform's prefix (Joomla and Magento:
     *                configbox:<command>; WordPress: wp configbox <command with dashes>)
     *   interval     seconds between runs the guide recommends
     *   staleAfter   seconds without a scheduled run from which the job counts as stopped
     *   helpAnchor   the heading of the job's section in the guide article
     *   coveredBy    another job whose runs do this job's work too (optional)
     *   fallback     true when the in-request cleanup does the same work, only less often
     *   sysvars      the two record keys, where they differ from the default (optional)
     *
     * @return array<string, array<string, mixed>> keyed by job key
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::getJobs')]
    public function getAll(): array
    {
        return [

            self::CHAT_ANALYSIS => [
                'command'    => 'chatadvisor:analyze',
                'interval'   => 3600,
                'staleAfter' => 86400,
                'helpAnchor' => 'review-of-the-assistant-conversations',
                'fallback'   => false,
                // The two keys the conversation review had before the jobs had records: its history carries over
                'sysvars'    => ['scheduled' => 'chat_analysis_last_run_schedule', 'unscheduled' => 'chat_analysis_last_run_manual'],
            ],

            self::VENDOR_RELAY => [
                'command'    => 'chatadvisor:relay',
                'interval'   => 3600,
                'staleAfter' => 86400,
                'helpAnchor' => 'sending-recommendations-to-the-software-vendor',
                'coveredBy'  => self::CHAT_ANALYSIS,
                'fallback'   => false,
            ],

            self::MATERIALS_SYNC => [
                'command'    => 'materials:sync',
                'interval'   => 3600,
                'staleAfter' => 86400,
                'helpAnchor' => 'import-from-the-part-sources',
                'fallback'   => true,
            ],

            self::WEBHOOKS_DELIVER => [
                'command'    => 'webhooks:deliver',
                'interval'   => 60,
                'staleAfter' => 10800,
                'helpAnchor' => 'webhook-delivery',
                'fallback'   => true,
            ],

            self::PAYMENTS_POLL => [
                'command'    => 'payments:poll',
                'interval'   => 900,
                'staleAfter' => 21600,
                'helpAnchor' => 'check-on-open-payments',
                'fallback'   => false,
            ],

            // The day's licence check. Requests do it after their response where PHP-FPM lets them; this line is
            // what a site without PHP-FPM needs (JobNeeds).
            self::LICENCE_REFRESH => [
                'command'    => 'licence:refresh',
                'interval'   => 3600,
                'staleAfter' => 172800,
                'helpAnchor' => 'licence-check',
                'fallback'   => true,
            ],

            // Checked every hour, sent once a day: the reminders remember the day per item and for the digest, so
            // an hourly run e-mails nobody twice - and the reminders go out early in the day rather than whenever
            // a daily run happens to fall.
            self::RECOMMENDATION_REMINDERS => [
                'command'    => 'recommendations:remind',
                'interval'   => 3600,
                'staleAfter' => 172800,
                'helpAnchor' => 'reminders-about-recommendations',
                'fallback'   => false,
            ],

            // VAT IDs VIES did not answer for when a quote or an order was made
            self::VAT_ID_RECHECK => [
                'command'    => 'vatids:recheck',
                'interval'   => 3600,
                'staleAfter' => 86400,
                'helpAnchor' => 'check-of-vat-ids-again',
                'fallback'   => true,
            ],

            // Events the server reports to Google Analytics; Google takes none older than 72 hours
            self::TRACKING_SEND => [
                'command'    => 'tracking:send',
                'interval'   => 300,
                'staleAfter' => 21600,
                'helpAnchor' => 'conversion-events',
                'fallback'   => true,
            ],

            // Short links to a configuration whose time is up let go of their selections, which frees their files
            // for the upload sweep; a year later their rows go. Base licence.
            self::CONFIGURATION_LINKS_PRUNE => [
                'command'    => 'configurationlinks:prune',
                'interval'   => 3600,
                'staleAfter' => 86400,
                'helpAnchor' => 'expired-short-links',
                'fallback'   => true,
            ],

            // Translating the catalogue with the store's AI: what an administrator started and left. `ai` add-on.
            self::TRANSLATION => [
                'command'    => 'translation:run',
                'interval'   => 300,
                'staleAfter' => 21600,
                'helpAnchor' => 'translation-of-the-catalogue',
                'fallback'   => false,
            ],

            // Where the orders' parcels are, asked of the carriers (Sales\Shipping\Shipments)
            self::SHIPMENTS_UPDATE => [
                'command'    => 'shipments:update',
                'interval'   => 3600,
                'staleAfter' => 86400,
                'helpAnchor' => 'status-of-shipments',
                'fallback'   => true,
            ],

        ];
    }

    /**
     * @return array<string, mixed>|null The job's entry; null for a key that is no job
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::getJob')]
    public function get(string $jobKey): ?array
    {
        return $this->getAll()[$jobKey] ?? null;
    }
}
