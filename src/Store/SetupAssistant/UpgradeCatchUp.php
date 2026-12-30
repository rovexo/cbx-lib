<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\SystemVariables;

/**
 * What the assistant opens with: the welcome of a new store, the catch-up of a store that upgraded (the steps that
 * came since it last went through), or the overview.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\UpgradeCatchUp`.
 */
class UpgradeCatchUp
{
    public function __construct(
        protected SetupMemory $memory,
        protected StoreSteps $storeSteps,
        protected StepStates $stepStates,
        protected SystemVariables $systemVariables
    ) {
    }

    /**
     * @return string first (nothing was set up yet) | upgrade (the store was set up before, and steps came since or
     *                required ones are open) | overview
     */
    #[LegacyName('ConfigboxSetupAssistant::getWelcomeKind')]
    public function getWelcomeKind(): string
    {
        $state = $this->memory->get();

        if (!$this->memory->hasChosen() && $this->systemVariables->get('post_install_done') != '1' && !$state['done']) {
            return 'first';
        }

        if ($this->isUpgraded($state['seenVersion']) && $this->getNewSteps()) {
            return 'upgrade';
        }

        return 'overview';
    }

    /**
     * @return array{new: list<string>, newOpen: list<string>, newSet: list<string>, waiting: list<string>} The
     *         steps that came since the store last went through (all, the open ones, the ones already answered by
     *         the shop's data) and the older ones still waiting
     */
    #[LegacyName('ConfigboxSetupAssistant::getUpgradeProgress')]
    public function getProgress(): array
    {
        $state = $this->memory->get();
        $out = ['new' => [], 'newOpen' => [], 'newSet' => [], 'waiting' => []];
        $upgraded = $this->isUpgraded($state['seenVersion']);

        foreach ($this->storeSteps->getAll() as $key => $step) {
            if ($step['type'] === 'summary') {
                continue;
            }

            $key = (string) $key;
            $done = ($this->stepStates->getOf($key)['state'] === StepStates::DONE);
            $isNew = $upgraded && $step['since'] !== '' && \version_compare(StepValues::text($step['since']), $state['seenVersion'], '>');

            if ($isNew) {
                $out['new'][] = $key;
                $out[$done ? 'newSet' : 'newOpen'][] = $key;
            } elseif (!$done) {
                $out['waiting'][] = $key;
            }
        }

        return $out;
    }

    /**
     * @return list<string> The steps that are new to the store, and the required ones that are not done
     */
    #[LegacyName('ConfigboxSetupAssistant::getNewSteps')]
    public function getNewSteps(): array
    {
        $keys = [];

        foreach ($this->storeSteps->getAll() as $key => $step) {
            $stepState = $this->stepStates->getOf((string) $key);
            if ($stepState['isNew'] || ($stepState['required'] && $stepState['state'] !== StepStates::DONE && $step['type'] !== 'summary')) {
                $keys[] = (string) $key;
            }
        }

        return $keys;
    }

    /**
     * @return bool Whether the dashboard sends the owner to the assistant's welcome: once, and again after
     *              "Remind me later" ran out
     */
    #[LegacyName('ConfigboxSetupAssistant::wantsWelcome')]
    public function wantsWelcome(): bool
    {
        $state = $this->memory->get();

        if ($state['welcomedAt'] !== 0 && ($state['remindAfter'] === 0 || $state['remindAfter'] > $this->now())) {
            return false;
        }

        return \in_array($this->getWelcomeKind(), ['first', 'upgrade'], true);
    }

    /**
     * @param string $seenVersion The step set the store last went through, '' = never
     * @return bool Whether the shipped step set is newer than that
     */
    protected function isUpgraded(string $seenVersion): bool
    {
        return $seenVersion !== '' && \version_compare(ShippedSteps::VERSION, $seenVersion, '>');
    }

    /**
     * @return int The time, as a unix timestamp
     */
    protected function now(): int
    {
        return \time();
    }
}
