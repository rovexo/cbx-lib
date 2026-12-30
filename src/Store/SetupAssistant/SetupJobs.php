<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Console\CommandLine;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxCore\Store\ScheduledJobs\JobNeeds;
use Rovexo\CbxCore\Store\ScheduledJobs\JobStatus;
use Rovexo\CbxCore\Store\ScheduledJobs\JobTexts;
use Rovexo\CbxCore\Store\ScheduledJobs\ScheduledJobs;

/**
 * The jobs step: the jobs this store needs, and for each the line to put into the server's scheduler.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\SetupJobs` (getMinutes(), getCommandLine()).
 */
class SetupJobs
{
    public function __construct(
        protected ScheduledJobs $scheduledJobs,
        protected JobNeeds $jobNeeds,
        protected JobStatus $jobStatus,
        protected JobTexts $jobTexts,
        protected Paths $paths,
        protected CommandLine $commandLine
    ) {
    }

    /**
     * @return list<array{key: string, name: string, state: string, warning: bool, text: string, line: string}> line
     *         is '' where the platform's own scheduler runs the job
     */
    #[LegacyName('ConfigboxSetupAssistant::getJobs')]
    public function getAll(): array
    {
        $out = [];

        foreach (\array_keys($this->scheduledJobs->getAll()) as $jobKey) {
            if (!$this->jobNeeds->isNeeded($jobKey)) {
                continue;
            }

            $job = $this->scheduledJobs->get($jobKey);

            // Covered by another job's run (the vendor relay runs at the end of the review): no line of its own.
            if (!empty($job['coveredBy'])) {
                continue;
            }

            $status = $this->jobStatus->getOf($jobKey);
            $texts = $this->jobTexts->getOf($jobKey);

            $out[] = [
                'key' => $jobKey,
                'name' => $texts['name'],
                'state' => $status['state'],
                'warning' => $status['warning'],
                'text' => $status['text'],
                'line' => $this->getCronLine($jobKey),
            ];
        }

        return $out;
    }

    /**
     * The line for the server's scheduler (cron) that runs a job on THIS site, in the form the guide gives
     * (docs/admin-guide/getting-started/schedule-the-recurring-scripts.md).
     *
     * @return string '' for a key that is no job
     */
    #[LegacyName('ConfigboxSetupAssistant::getCronLine')]
    public function getCronLine(string $jobKey): string
    {
        $job = $this->scheduledJobs->get($jobKey);

        if ($job === null) {
            return '';
        }

        $interval = StepValues::number($job['interval'] ?? 0);

        // The guide's schedules: a minute past the hour that is not the hour itself, for the hourly jobs.
        if ($interval <= 60) {
            $schedule = '* * * * *';
        } elseif ($interval < 3600) {
            $schedule = '*/' . \max(1, (int) \round($interval / 60)) . ' * * * *';
        } else {
            $schedule = ($this->getMinutes()[$jobKey] ?? 5) . ' * * * *';
        }

        return \str_pad($schedule, 13) . $this->getCommandLine(StepValues::text($job['command'] ?? '')) . ' >/dev/null 2>&1';
    }

    /**
     * A scheduler line as people read it (the jobs step): when it runs, in words, and the command with the site's
     * folder shortened to "…". The line to copy stays getCronLine()'s, whole.
     *
     * @return array{when: string, command: string} Both '' for an unknown job
     */
    #[LegacyName('ConfigboxSetupAssistant::getCronLineForReading')]
    public function getCronLineForReading(string $jobKey): array
    {
        $job = $this->scheduledJobs->get($jobKey);
        $line = $this->getCronLine($jobKey);

        if ($job === null || $line === '') {
            return ['when' => '', 'command' => ''];
        }

        $interval = StepValues::number($job['interval'] ?? 0);

        if ($interval <= 60) {
            $when = StepValues::text(KText::_('SETUP_JOBS_EVERY_MINUTE', 'every minute'));
        } elseif ($interval < 3600) {
            $when = \sprintf(StepValues::text(KText::_('SETUP_JOBS_EVERY_MINUTES', 'every %d minutes')), \max(1, (int) \round($interval / 60)));
        } else {
            $minute = (int) \strtok($line, ' ');
            $when = \sprintf(StepValues::text(KText::_('SETUP_JOBS_EVERY_HOUR_AT', 'every hour, %d minutes past')), $minute);
        }

        // The command alone: no schedule in front, no output redirect behind, the site's folder as "…"
        $command = \trim(\substr($line, 13));
        $command = (string) \preg_replace('/\s*>\/dev\/null 2>&1$/', '', $command);

        $root = $this->getRoot();
        if ($root !== '') {
            $command = \str_replace($root, '…', $command);
        }

        return ['when' => $when, 'command' => $command];
    }

    /**
     * @return array<string, int> job key => the minute past the hour an hourly job runs at; 5 for any other
     */
    protected function getMinutes(): array
    {
        return [ScheduledJobs::CHAT_ANALYSIS => 7, ScheduledJobs::MATERIALS_SYNC => 23, ScheduledJobs::CONFIGURATION_LINKS_PRUNE => 53, ScheduledJobs::SHIPMENTS_UPDATE => 37];
    }

    /**
     * @param string $command The job's console command, without `configbox:`
     * @return string How this platform's console runs it on this site
     */
    protected function getCommandLine(string $command): string
    {
        return $this->commandLine->writeForScheduler('configbox:' . $command, $this->getRoot());
    }

    /**
     * @return string The site's folder, without a slash at the end
     */
    protected function getRoot(): string
    {
        return \rtrim($this->paths->getRootDirectory(), '/');
    }
}
