<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\ScheduledJobs;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\Help\HelpLinks;

/**
 * Where each scheduled job stands, and what the back office shows about it: the notice on the screen of the
 * feature a job serves, and the dashboard's list of jobs that matter here and have no recent scheduled run.
 */
class JobStatus
{
    /** A run that started this long ago and never finished was killed, not still running. */
    public const RUNNING_FOR_AT_MOST = 1800;

    public function __construct(
        protected ScheduledJobs $jobs,
        protected JobNeeds $needs,
        protected JobRuns $runs,
        protected JobTexts $texts,
        protected HelpLinks $helpLinks
    ) {
    }

    /**
     * Where a job stands.
     *
     * @return array{state: string, warning: bool, text: string, run: array<string, mixed>|null} state
     *               (not-needed|never|stale|running|ok), warning (never or stale), text (one plain sentence or
     *               two), run (the last scheduled run or null)
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::getStatus')]
    public function getOf(string $jobKey): array
    {
        $job = $this->jobs->get($jobKey);
        $texts = $this->texts->getOf($jobKey);

        if ($job === null || !$this->needs->isNeeded($jobKey)) {
            return [
                'state'   => 'not-needed',
                'warning' => false,
                'text'    => \sprintf(KText::_('SCHEDULED_JOB_STATE_NOT_NEEDED', '%s - not needed on this site.'), $texts['name']),
                'run'     => null,
            ];
        }

        $run = $this->runs->getLast($jobKey, true);
        $startedAt = ($run === null) ? 0 : self::number($run['started_at'] ?? 0);
        $age = ($run === null) ? null : ($this->now() - $startedAt);

        if ($run !== null && ($run['status'] ?? null) === 'running' && $age < self::RUNNING_FOR_AT_MOST) {
            return [
                'state'   => 'running',
                'warning' => false,
                'text'    => \sprintf(KText::_('SCHEDULED_JOB_STATE_RUNNING', '%s - running right now.'), $texts['name']),
                'run'     => $run,
            ];
        }

        if ($run !== null && $age < self::number($job['staleAfter'] ?? 0)) {
            return [
                'state'   => 'ok',
                'warning' => false,
                'text'    => \sprintf(KText::_('SCHEDULED_JOB_STATE_OK', '%s - last ran %s.'), $texts['name'], $this->texts->formatTime($startedAt)),
                'run'     => $run,
            ];
        }

        // A job whose work another job does is fine for as long as that one runs.
        if (!empty($job['coveredBy']) && \is_string($job['coveredBy'])) {
            $covering = $this->getOf($job['coveredBy']);

            if (\in_array($covering['state'], ['ok', 'running'], true)) {
                return ['state' => 'ok', 'warning' => false, 'text' => $covering['text'], 'run' => $covering['run']];
            }
        }

        $state = ($run === null)
            ? KText::_('SCHEDULED_JOB_STATE_NEVER', 'The job for it has never run on this site.')
            : \sprintf(KText::_('SCHEDULED_JOB_STATE_STALE', 'The job for it last ran %s and has not run since.'), $this->texts->formatTime($startedAt));

        return [
            'state'   => ($run === null) ? 'never' : 'stale',
            'warning' => true,
            'text'    => \trim($texts['missing'] . ' ' . $state . ' ' . $texts['without']),
            'run'     => $run,
        ];
    }

    /**
     * The jobs that matter here and have no recent scheduled run - the dashboard's list.
     *
     * @return array<string, array{name: string, state: string, text: string}> keyed by job key
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::getJobsNeedingAttention')]
    public function getJobsNeedingAttention(): array
    {
        $found = [];

        foreach (\array_keys($this->jobs->getAll()) as $jobKey) {
            $jobKey = (string) $jobKey;
            $status = $this->getOf($jobKey);

            if ($status['warning']) {
                $found[$jobKey] = ['name' => $this->texts->getOf($jobKey)['name'], 'state' => $status['state'], 'text' => $status['text']];
            }
        }

        return $found;
    }

    /**
     * The notice for the screen of the feature a job serves: shown when the job matters and has never run or has
     * stopped, with the link that opens the job's instructions in the help drawer. Nothing at all when the job is
     * fine or not needed - the screen stays as it was.
     *
     * Markup of the same family as the journal's .cadv-schedule line; styled in admin.css.
     *
     * @return string HTML, or ''
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::renderNotice')]
    public function renderNotice(string $jobKey): string
    {
        $status = $this->getOf($jobKey);

        if (!$status['warning']) {
            return '';
        }

        return '<div class="cb-job-notice alert alert-warning" role="status" data-scheduled-job="' . \hsc($jobKey) . '" data-state="' . \hsc($status['state']) . '">'
            . '<span class="cb-job-notice-text">' . \hsc($status['text']) . '</span> '
            . '<span class="cb-job-notice-help">' . $this->getHelpLinkHtml($jobKey, KText::_('SCHEDULED_JOB_HELP_LINK_SETUP', 'How to set it up')) . '</span>'
            . '</div>';
    }

    /**
     * @param string $text Link text, plain
     * @return string A link that opens the job's section of the guide article in the help drawer
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::getHelpLinkHtml')]
    public function getHelpLinkHtml(string $jobKey, string $text): string
    {
        $job = $this->jobs->get($jobKey);
        $anchor = ($job !== null && \is_string($job['helpAnchor'] ?? null)) ? $job['helpAnchor'] : '';

        return $this->helpLinks->getArticleLinkHtml(ScheduledJobs::HELP_ARTICLE, $text, $anchor);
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
