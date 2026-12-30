<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance\AgentGate;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\Compliance\CountryRules;

/**
 * The legal and tax switches as an AI sees them, so that an assistant knows before it asks which ones it may
 * offer to turn off.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\AgentGate\AgentSwitchList`.
 */
class AgentSwitchList
{
    public function __construct(
        protected AgentSwitchSettings $settings,
        protected AgentSwitchState $state,
        protected CountryRules $rules
    ) {
    }

    /**
     * For each feature its label, the setting that switches it, whether it is on, whether the country rules mark
     * it required by law for this store, and the feature it needs.
     *
     * @return array{country: string, rulesLastChecked: string, features: list<array{feature: string, label: string, setting: string, on: bool, requiredByLaw: bool, needs: string}>}
     */
    #[LegacyName('ConfigboxComplianceGate::getSwitchesForAgent')]
    public function getForAgent(): array
    {
        $country = $this->state->getStoreCountry();
        $settings = [];

        foreach ($this->settings->getAll() as $setting => $switch) {
            // The switch column first, the older mode column only where there is no switch column
            if (!isset($settings[$switch['feature']]) || \substr($setting, -8) === '_enabled' || $setting === 'eu_b2b_exemption') {
                $settings[$switch['feature']] = $setting;
            }
        }

        $dependents = $this->settings->getDependents();
        $features = [];

        foreach ($this->settings->getFeatureLabels() as $feature => $label) {
            $features[] = [
                'feature' => $feature,
                'label' => $label,
                'setting' => $settings[$feature] ?? '',
                'on' => $this->state->isFeatureOn($feature),
                'requiredByLaw' => $this->state->isRequired($feature, $country),
                'needs' => $dependents[$feature] ?? '',
            ];
        }

        return [
            'country' => $country,
            'rulesLastChecked' => $this->rules->getLastChecked(),
            'features' => $features,
        ];
    }
}
