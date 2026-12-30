<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\SystemVariables;

/**
 * The owner saved, confirmed or set aside a step. Saving one also closes the first-run redirect once the store
 * phase is through, and notes the moment the store became ready to sell.
 *
 * Events: onConfigboxSetupStepAfterStore ($key, the step's state), onConfigboxSetupStepSkipped ($key),
 * onConfigboxSetupReadyToSell (the progress) - the last one once per store.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\StepCompletion`.
 */
class StepCompletion
{
    public function __construct(
        protected SetupMemory $memory,
        protected StepKeys $stepKeys,
        protected SetupProgress $progress,
        protected StepStates $stepStates,
        protected StepList $stepList,
        protected SystemVariables $systemVariables
    ) {
    }

    /**
     * The owner saved or confirmed a step.
     */
    #[LegacyName('ConfigboxSetupAssistant::markDone')]
    public function markDone(string $key): void
    {
        $key = $this->stepKeys->resolve($key);
        $state = $this->memory->get();
        $state['done'] = \array_values(\array_unique(\array_merge($state['done'], [$key])));
        $state['skipped'] = \array_values(\array_diff($state['skipped'], [$key]));
        $this->memory->set($state);

        $this->afterChange();

        KenedoObserver::triggerEvent('onConfigboxSetupStepAfterStore', [$key, $this->stepStates->getOf($key)]);
    }

    /**
     * The owner set a step aside ("Set up later").
     */
    #[LegacyName('ConfigboxSetupAssistant::markSkipped')]
    public function markSkipped(string $key): void
    {
        $key = $this->stepKeys->resolve($key);
        $state = $this->memory->get();
        $state['skipped'] = \array_values(\array_unique(\array_merge($state['skipped'], [$key])));
        $state['done'] = \array_values(\array_diff($state['done'], [$key]));
        $this->memory->set($state);

        KenedoObserver::triggerEvent('onConfigboxSetupStepSkipped', [$key]);
    }

    /**
     * After a step was saved: the first-run redirect ends once the required steps of the store phase are done (the
     * old wizard's `post_install_done`, which the dashboard and every platform's first-run check still read), and
     * the store's first "ready to sell" is noted.
     */
    protected function afterChange(): void
    {
        $progress = $this->progress->get();

        if ($this->systemVariables->get('post_install_done') != '1') {
            $storeLeft = \array_filter(StepValues::texts($progress['requiredLeft']), function (string $stepKey): bool {
                $step = $this->stepList->get($stepKey);

                return ($step && $step['phase'] === 'store' && $step['type'] !== 'features');
            });

            if (!$storeLeft) {
                $this->systemVariables->set('post_install_done', '1');
            }
        }

        $state = $this->memory->get();

        if ($progress['readyToSell'] && $state['readyAt'] === 0) {
            $state['readyAt'] = $this->now();
            $this->memory->set($state);
            KenedoObserver::triggerEvent('onConfigboxSetupReadyToSell', [$progress]);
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
