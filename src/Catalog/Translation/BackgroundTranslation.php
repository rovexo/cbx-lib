<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use Rovexo\CbxCore\Store\Licence\Addons;
use Rovexo\CbxCore\Store\ScheduledJobs\JobRuns;
use Rovexo\CbxCore\Store\ScheduledJobs\ScheduledJobs;

/**
 * The scheduled job "translation": goes on with what an administrator started, while their page is closed. It starts
 * nothing by itself. Only what CBX translates: nothing here can start an agent.
 */
class BackgroundTranslation
{
    /** The job comes every five minutes: it ends before the next one */
    protected const SECONDS = 240;

    public function __construct(
        protected TranslationPlans $plans,
        protected TranslationRunner $runner,
        protected JobRuns $runs,
        protected Addons $addons
    ) {
    }

    /**
     * @return array{stored: int, failed: int, languages: list<string>, messages: array<string, string>} messages: tag => why it did not go on
     */
    public function run(?string $trigger = null, int $seconds = self::SECONDS): array
    {
        $startedAt = $this->runs->recordStart(ScheduledJobs::TRANSLATION, $trigger);
        $end = $this->now() + $seconds;
        $result = ['stored' => 0, 'failed' => 0, 'languages' => [], 'messages' => []];

        foreach ($this->addons->has(Addons::AI) ? $this->plans->getAll() : [] as $plan) {
            if ($plan->translator !== TranslationPlan::BY_CBX || $plan->status !== TranslationPlan::RUNNING) {
                continue;
            }

            $result['languages'][] = $plan->to;

            // Asked again each time: an administrator may have paused it meanwhile
            while ($this->now() < $end && ($current = $this->plans->get($plan->to)) !== null) {
                $step = $this->runner->step($current);
                $result['stored'] += $step['stored'];
                $result['failed'] += $step['failed'];

                if ($step['taken'] === 0) {
                    break;
                }
            }

            $message = $this->plans->get($plan->to)->message ?? '';

            if ($message !== '') {
                $result['messages'][$plan->to] = $message;
            }
        }

        $this->runs->recordFinish(ScheduledJobs::TRANSLATION, $trigger, $startedAt, 'done', ['stored' => $result['stored'], 'failed' => $result['failed']]);

        return $result;
    }

    protected function now(): int
    {
        return \time();
    }
}
