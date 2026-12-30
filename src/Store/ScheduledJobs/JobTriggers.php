<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\ScheduledJobs;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Runtime;

/**
 * What started a run of a scheduled job, and whether that counts as the schedule.
 *
 * SCHEDULED is any trigger except `manual` (a button in the back office, an agent's call) and `maintenance` (the
 * in-request cleanup - it runs some of the same work every few hours, but only while people visit the site, which
 * is the fallback and not the schedule). `console` is a platform's command, `wp-cron` and `magento-cron` are the
 * hosts' own schedulers; a platform may pass any other name and it counts as scheduled.
 */
class JobTriggers
{
    /** A platform's console command - what a crontab line runs. */
    public const CONSOLE = 'console';

    /** WordPress's own scheduler. */
    public const WP_CRON = 'wp-cron';

    /** Magento's own scheduler (the module's every-minute cron job). */
    public const MAGENTO_CRON = 'magento-cron';

    /** The in-request cleanup. Not a schedule: it only runs while people visit the site. */
    public const MAINTENANCE = 'maintenance';

    /** Somebody asked for the run: a button in the back office, an agent over the API. */
    public const MANUAL = 'manual';

    public function __construct(protected Runtime $runtime)
    {
    }

    /**
     * @return string What kind of run this process makes when the caller does not say: console on the command
     *                line, manual otherwise
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::getDefaultTrigger')]
    public function getDefault(): string
    {
        return $this->runtime->isConsole() ? self::CONSOLE : self::MANUAL;
    }

    #[LegacyName('ConfigboxScheduledJobsHelper::isScheduledTrigger')]
    public function isScheduled(string $trigger): bool
    {
        return $trigger !== self::MANUAL && $trigger !== self::MAINTENANCE;
    }
}
