<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The steps this store goes through: the ones for the features chosen (only the phase "Your store" and the end
 * while nothing is chosen), and only what the platform can do.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\StoreSteps`.
 */
class StoreSteps
{
    public function __construct(
        protected StepList $stepList,
        protected SetupMemory $memory,
        protected SetupFeatures $features,
        protected SetupCompliance $compliance,
        protected StepKeys $stepKeys
    ) {
    }

    /**
     * Each step's `required` is resolved to a bool here (a feature key counts while that feature is chosen), and
     * fields and roles meant for a feature that is not chosen are left out (fieldsFor, rolesFor).
     *
     * @return array<string, array<string, mixed>> step key => definition
     */
    #[LegacyName('ConfigboxSetupAssistant::getStepsForStore')]
    public function getAll(): array
    {
        $chosen = [];
        foreach ($this->memory->getChosenFeatures() as $feature) {
            if ($this->features->getUnlicensedAddon($feature) === '') {
                $chosen[] = $feature;
            }
        }

        $hasChosen = $this->memory->hasChosen();
        $out = [];

        foreach ($this->stepList->getAll() as $key => $step) {
            if (!$step['available']) {
                continue;
            }

            if (!$hasChosen && $step['phase'] !== 'store' && $step['type'] !== 'summary') {
                continue;
            }

            if (!$this->wants($step['features'], $chosen)) {
                continue;
            }

            if ($step['compliance'] && !$this->isComplianceStepWanted((string) $key, $step)) {
                continue;
            }

            foreach (StepValues::map($step['fieldsFor']) as $field => $features) {
                if (!$this->wants($features, $chosen)) {
                    $step['fields'] = \array_values(\array_diff(StepValues::texts($step['fields']), [$field]));
                }
            }

            foreach (StepValues::map($step['rolesFor']) as $role => $features) {
                if (!$this->wants($features, $chosen)) {
                    $step['roles'] = \array_values(\array_diff(StepValues::texts($step['roles']), [$role]));
                }
            }

            // A step whose fields and roles all went is not asked (the accounts step keeps its groups part).
            if ($step['type'] === 'fields' && !$step['fields'] && !$step['roles'] && !$step['part'] && !$step['partsEnd']) {
                continue;
            }

            if (\is_string($step['required'])) {
                $step['required'] = \in_array($step['required'], $chosen, true);
            }
            $step['required'] = (bool) $step['required'];

            $out[$key] = $step;
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null The step as this store goes through it, or its plain definition; null for
     *                                   a step there is none of
     */
    #[LegacyName('ConfigboxSetupAssistant::getStoreStep')]
    public function get(string $key): ?array
    {
        return $this->getAll()[$this->stepKeys->resolve($key)] ?? $this->stepList->get($key);
    }

    /**
     * @param list<string> $chosen The features chosen that the licence covers
     * @return bool Whether something meant for these features is meant for this store
     */
    protected function wants(mixed $features, array $chosen): bool
    {
        $features = StepValues::map($features);

        return \in_array(SetupFeatures::EVERY_STORE, $features, true) || (bool) \array_intersect(StepValues::texts($features), $chosen);
    }

    /**
     * A step of a group of legal and tax features shows while one of them is on (the country step decides that);
     * the EU tax step only for a store in the EU. Built-in features (no switch) are always on.
     *
     * @param array<string, mixed> $step
     */
    protected function isComplianceStepWanted(string $key, array $step): bool
    {
        if ($key === 'eutax' && !$this->compliance->isStoreInEu()) {
            return false;
        }

        foreach (StepValues::texts($step['compliance']) as $feature) {
            $definition = $this->compliance->getFeature($feature);
            if ($definition === null) {
                continue;
            }
            if (($definition['setting'] ?? '') !== '' && !$this->compliance->isSwitchable($feature)) {
                continue;
            }
            if ($this->compliance->isFeatureOn($feature)) {
                return true;
            }
        }

        return false;
    }
}
