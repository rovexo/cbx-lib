<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use KLog;
use KText;
use Throwable;

/**
 * Works through the queue with the AI model of the store, one portion per call: the screen calls it again and again
 * while it is open, the scheduled job until its time is up. For plans an agent works on it does nothing.
 */
class TranslationRunner
{
    /** One portion is one request to the model, so that a screen sees progress */
    protected const CHARACTERS = 4000;
    protected const TEXTS = 40;

    public function __construct(
        protected TranslationQueue $queue,
        protected TranslationPlans $plans,
        protected TranslationRecords $records,
        protected FixedWords $words,
        protected TextTranslator $translator,
        protected TranslationModel $model,
        protected StoreContext $context,
        protected ProviderFailure $failure
    ) {
    }

    /**
     * Starts a translation, or lets it go on. With nothing left for CBX it is ready at once: the last texts may
     * have come in during a pause. An own agent's stays open for whatever comes later.
     */
    public function start(TranslationPlan $plan): void
    {
        $isDone = $plan->translator === TranslationPlan::BY_CBX && $this->isFinished($plan, false);
        $this->plans->setStatus($plan->to, $isDone ? TranslationPlan::READY : TranslationPlan::RUNNING);
    }

    /**
     * @return array{taken: int, stored: int, failed: int, waits: bool} taken is 0 when nothing is left, or the provider
     *         refused: the plan is paused then, or waits for a provider that does not answer at the moment. Its message says why
     */
    public function step(TranslationPlan $plan): array
    {
        $result = ['taken' => 0, 'stored' => 0, 'failed' => 0, 'waits' => false];

        if ($plan->translator !== TranslationPlan::BY_CBX || $plan->status !== TranslationPlan::RUNNING) {
            return $result;
        }

        $texts = $this->queue->take($plan, 'cbx', static::CHARACTERS, static::TEXTS);
        $byLanguage = [];
        $model = $this->model->getChoice();
        $context = ($texts === []) ? [] : $this->context->getLines($plan);

        foreach ($texts as $text) {
            $byLanguage[$text->from][$text->getId()] = $text;
        }

        foreach ($byLanguage as $from => $group) {
            try {
                $brief = $plan->getBrief($model, $context, $this->words->getFor($plan->to))->withSource((string) $from);
                $translated = $this->translator->translate(\array_values(\array_map(static fn (QueuedText $text): SourceText => $text->toSourceText(), $group)), $brief);
            } catch (Throwable $e) {
                $this->release($plan, $texts);

                return ['taken' => 0, 'waits' => $this->stop($plan, $e)] + $result;
            }

            foreach ($group as $id => $text) {
                $answer = $translated[$id];
                $outcome = $this->queue->hand($plan, $text->field, $text->key, $text->from, $answer->text, $answer->note, $answer->problem, $model);
                $result['stored'] += ($outcome === TranslationQueue::STORED) ? 1 : 0;
                $result['failed'] += ($outcome === TranslationQueue::FAILED) ? 1 : 0;

                if ($outcome === TranslationQueue::REFUSED) {
                    $this->records->release($plan->to, $text->field->type, [$text->key]);
                }
            }

            $result['taken'] += \count($group);
        }

        $this->queue->finish($plan);

        if ($plan->message !== '' && $result['taken'] > 0 && $this->isStillRunning($plan)) {
            $this->plans->setStatus($plan->to, TranslationPlan::RUNNING);
        }

        // At once, not with the next step: a text changed later must wait for somebody who asks
        if ($this->isStillRunning($plan) && $this->isFinished($plan, $texts === [])) {
            $this->plans->setStatus($plan->to, TranslationPlan::READY);
        }

        return $result;
    }

    /**
     * @return bool Whether it goes on by itself: the plan keeps running, and the next step tries again
     */
    protected function stop(TranslationPlan $plan, Throwable $e): bool
    {
        KLog::log('Translation into ' . $plan->to . ' stopped: ' . $e->getMessage(), 'error');

        // Somebody paused it while the provider was asked
        if (!$this->isStillRunning($plan)) {
            return false;
        }

        $waits = $this->failure->isTemporary($e);
        $message = $this->failure->getText($e, KText::_('CBX_TRANSLATE_STOPPED', 'The translation stopped because of an error. The error log says more.'), true);
        $this->plans->setStatus($plan->to, $waits ? TranslationPlan::RUNNING : TranslationPlan::PAUSED, $message);

        return $waits;
    }

    protected function isFinished(TranslationPlan $plan, bool $foundNothing): bool
    {
        // What another worker has at the moment counts as open too
        return \array_sum(\array_column($this->queue->count($plan), 'open')) === 0
            || ($foundNothing && $this->records->countClaimed($plan->to) === 0);
    }

    protected function isStillRunning(TranslationPlan $plan): bool
    {
        return $this->plans->get($plan->to)?->status === TranslationPlan::RUNNING;
    }

    /**
     * Only what this step has: another worker may be busy with other texts of the language.
     *
     * @param list<QueuedText> $texts
     */
    protected function release(TranslationPlan $plan, array $texts): void
    {
        $byType = [];

        foreach ($texts as $text) {
            $byType[$text->field->type][] = $text->key;
        }

        foreach ($byType as $type => $keys) {
            $this->records->release($plan->to, $type, $keys);
        }
    }
}
