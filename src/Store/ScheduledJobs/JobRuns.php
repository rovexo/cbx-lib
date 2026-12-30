<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\ScheduledJobs;

use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Throwable;

/**
 * The record of the scheduled jobs' runs: every run of a job's work notes its start and its end here, and the
 * screens read the last one.
 *
 * Kept as system variables, two per job, each a small JSON object:
 *
 *   scheduled_job_<key>_scheduled     the last scheduled run
 *   scheduled_job_<key>_unscheduled   the last manual or maintenance run
 *
 *   {"started_at": 1797059354, "finished_at": 1797059391, "status": "done", "trigger": "console",
 *    ... whatever the job reports about its outcome}
 *
 * A job may name two keys of its own (ScheduledJobs, `sysvars`). Times are unix timestamps; status is `running`
 * between start and finish. Read one with `configbox:sysvar:get <key>`.
 *
 * Services whose work is a job (the webhook queue, the VAT ID rechecks, the short links) take this class; it
 * asks none of them.
 */
class JobRuns
{
    public const VARIABLE_PREFIX = 'scheduled_job_';

    public function __construct(
        protected ScheduledJobs $jobs,
        protected JobTriggers $triggers,
        protected SystemVariables $variables
    ) {
    }

    /**
     * @param bool $scheduled The last scheduled run, or the last manual/maintenance one
     * @return string The system variable holding the last run of that kind
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::getSysvarKey')]
    public function getVariableKey(string $jobKey, bool $scheduled = true): string
    {
        $job = $this->jobs->get($jobKey);
        $slot = $scheduled ? 'scheduled' : 'unscheduled';
        $own = \is_array($job['sysvars'] ?? null) ? ($job['sysvars'][$slot] ?? null) : null;

        if (\is_string($own)) {
            return $own;
        }

        return self::VARIABLE_PREFIX . $jobKey . '_' . $slot;
    }

    /**
     * Notes that a run of the job's work began.
     *
     * @param string|null          $trigger null: console on the command line, manual otherwise
     * @param array<string, mixed> $outcome Fields the record starts out with (counts at zero, say)
     * @return int The start time, for recordFinish()
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::recordStart')]
    public function recordStart(string $jobKey, ?string $trigger = null, array $outcome = []): int
    {
        $trigger ??= $this->triggers->getDefault();
        $startedAt = $this->now();

        $this->write($jobKey, $trigger, [
            'started_at'  => $startedAt,
            'finished_at' => null,
            'status'      => 'running',
            'trigger'     => $trigger,
        ] + $outcome);

        return $startedAt;
    }

    /**
     * Notes how a run ended.
     *
     * @param string|null          $trigger   As given to recordStart()
     * @param int                  $startedAt What recordStart() returned
     * @param string               $status    done, failed, or a word of the job's own
     * @param array<string, mixed> $outcome   What the job reports: a few counts
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::recordFinish')]
    public function recordFinish(string $jobKey, ?string $trigger, int $startedAt, string $status = 'done', array $outcome = []): void
    {
        $trigger ??= $this->triggers->getDefault();

        $this->write($jobKey, $trigger, [
            'started_at'  => $startedAt,
            'finished_at' => $this->now(),
            'status'      => $status,
            'trigger'     => $trigger,
        ] + $outcome);
    }

    /**
     * @param bool $scheduled The last scheduled run, or the last manual/maintenance one
     * @return array<string, mixed>|null started_at, finished_at, status, trigger and the job's own fields; null
     *                                   when there was none
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::getLastRun')]
    public function getLast(string $jobKey, bool $scheduled = true): ?array
    {
        try {
            $run = \json_decode((string) $this->variables->get($this->getVariableKey($jobKey, $scheduled)), true);
        } catch (Throwable $e) {
            return null;
        }

        if (!\is_array($run) || empty($run['started_at'])) {
            return null;
        }

        $record = [];

        foreach ($run as $field => $value) {
            $record[(string) $field] = $value;
        }

        return $record + ['finished_at' => null, 'status' => 'done', 'trigger' => $scheduled ? JobTriggers::CONSOLE : JobTriggers::MANUAL];
    }

    /**
     * @param array<string, mixed> $run
     */
    protected function write(string $jobKey, string $trigger, array $run): void
    {
        try {
            $json = \json_encode($run);
            $this->variables->set($this->getVariableKey($jobKey, $this->triggers->isScheduled($trigger)), ($json === false) ? '' : $json);
        } catch (Throwable $e) {
            // The record is for the screens. Not being able to write it must not stop the run.
            KLog::log('Scheduled jobs: the run of "' . $jobKey . '" could not be recorded: ' . $e->getMessage(), 'error');
        }
    }

    /**
     * @return int The time, as a unix timestamp
     */
    protected function now(): int
    {
        return \time();
    }
}
