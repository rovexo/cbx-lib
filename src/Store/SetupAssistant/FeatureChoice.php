<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KenedoSystemException;
use KenedoValidationException;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;

/**
 * The owner says what the store will use.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\FeatureChoice`.
 */
class FeatureChoice
{
    public function __construct(
        protected SetupFeatures $features,
        protected SetupMemory $memory,
        protected CommerceMode $commerceMode,
        protected ChatAssistantSettings $chatAssistant,
        protected StepFieldStore $fieldStore
    ) {
    }

    /**
     * Stores what the owner chose and switches on what those features need: Commerce in evaluation mode for quotes,
     * company and partner accounts; the partner program; company accounts; the agents; the chat. Nothing is ever
     * switched off here - leaving a feature out only leaves its steps out.
     *
     * @param array<array-key, mixed> $features
     * @return list<string> The features taken
     * @throws KenedoValidationException|KenedoSystemException
     */
    #[LegacyName('ConfigboxSetupAssistant::chooseFeatures')]
    public function choose(array $features): array
    {
        $features = \array_values(\array_intersect(\array_keys($this->features->getAll()), StepValues::texts($features)));

        if (\array_intersect($features, SetupFeatures::COMMERCE_FEATURES) && !$this->commerceMode->isEnabled()) {
            $this->commerceMode->set('eval');
            KLog::log('Setup assistant: Commerce switched to evaluation for the features chosen.', 'debug');
        }

        $switches = [];

        if (\in_array(SetupFeatures::PARTNERS, $features, true)) {
            $switches['partners_enabled'] = '1';
        }
        if (\in_array(SetupFeatures::COMPANIES, $features, true)) {
            $switches['customers_enabled'] = '1';
        }
        if (\in_array(SetupFeatures::AGENTS, $features, true)) {
            $switches['agent_enabled'] = '1';
        }
        if (\in_array(SetupFeatures::ASSISTANT, $features, true) && !$this->chatAssistant->isOnAnywhere()) {
            $switches['ai_advisor_enabled'] = '1';
        }

        if ($switches) {
            foreach ($switches as $key => $value) {
                $this->fieldStore->setPosted($key, $value);
            }
            $this->fieldStore->store('ConfigboxModelConfig', 1, \array_keys($switches));
        }

        $state = $this->memory->get();
        $state['features'] = $features;
        $state['chosenAt'] = $this->now();
        $this->memory->set($state);

        return $features;
    }

    /**
     * @return int The time, as a unix timestamp
     */
    protected function now(): int
    {
        return \time();
    }
}
