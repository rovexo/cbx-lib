<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Runtime;
use Throwable;

/**
 * ONE CHECK PER UTC DAY, AFTER THE RESPONSE of the first request of the day (any request where the process can
 * send the response off first, else back office only), or from cron (`configbox:licence:refresh`, scheduled job
 * `licence_refresh`), whichever comes first. A failed check is retried an hour later at the earliest. No
 * visitor ever waits for a check; licensing never locks the storefront.
 */
class DailyCheck
{
    /** Seconds between attempts after a failure (spec §7.5: at least an hour later) */
    public const RETRY_AFTER_FAILURE = 3600;

    /** A check waits to run at the end of this request */
    protected bool $scheduled = false;

    public function __construct(
        protected Runtime $runtime,
        protected StoredEntitlement $stored,
        protected LicenceServer $server,
        protected CheckReadiness $readiness,
        protected LicenceVariables $variables,
        protected LicenceClock $clock,
        protected LicenceHost $host,
        protected Kernel $kernel,
        protected LicenceCheck $check
    ) {
    }

    /**
     * Whether a request may check now: a server is configured, the installation has what a check sends
     * (CheckReadiness), the day's check is due (another UTC day than the last success, a nudge's hint or another
     * identity), and the last attempt is long enough ago (an hour after a failure, a minute after a hint).
     */
    #[LegacyName('ConfigboxLicense::isDue')]
    public function isDue(): bool
    {
        if ($this->server->getUrl() === '' || $this->readiness->get() !== null) {
            return false;
        }

        $sinceAttempt = $this->clock->now() - (int) $this->variables->get(LicenceVariables::LAST_ATTEMPT);
        $hint = (int) $this->variables->get(LicenceVariables::REFRESH_HINT) > 0;

        if ($hint || $this->stored->hasChangedIdentity()) {
            return $sinceAttempt >= LicenceCheck::RATE_LIMIT_SECONDS;
        }

        if ((string) $this->variables->get(LicenceVariables::CHECKED_ON) === $this->clock->today()) {
            return false;
        }

        // A failed attempt today: an hour later at the earliest. No backoff ladder
        return $sinceAttempt >= self::RETRY_AFTER_FAILURE || (string) $this->variables->get(LicenceVariables::LAST_ERROR) === '';
    }

    /**
     * Called once per web request: when the day's check is due, run it after the response is sent. Where the
     * process cannot send the response off first, only in the back office.
     */
    #[LegacyName('ConfigboxLicense::scheduleDailyCheck')]
    public function schedule(): void
    {
        if ($this->scheduled || $this->runtime->isConsole()) {
            return;
        }

        try {
            // Reading the entitlement notices a changed identity (copied database, new address)
            $this->stored->get();

            if (!$this->isDue()) {
                return;
            }

            if (!$this->host->canFinishResponse() && !$this->host->isBackOffice()) {
                return;
            }
        } catch (Throwable) {
            return;
        }

        $this->scheduled = true;

        // Queued as last, so it runs after every other piece - the session and the search index flush have done
        // their work before the response is closed
        $this->kernel->atEndOfRequest(function (): void {
            // The next request of a process that lives on is asked again
            $this->scheduled = false;
            $this->runAfterResponse('daily');
        }, 'licence check', true);
    }

    /**
     * Sends the response off (where the process can), then checks. Never throws, never prints.
     */
    #[LegacyName('ConfigboxLicense::runAfterResponse')]
    public function runAfterResponse(string $trigger = 'daily'): void
    {
        $this->host->finishResponse();

        try {
            $this->check->refresh($trigger);
        } catch (Throwable $e) {
            KLog::log('Licence: the check after the response failed. ' . $e->getMessage(), 'warning');
        }
    }
}
