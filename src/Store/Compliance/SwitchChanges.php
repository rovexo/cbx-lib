<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\Compliance\AgentGate\AgentSwitchSettings;

/**
 * What follows a settings save that changed a legal or tax switch: the log's lines, and the store's observers
 * hear of a feature that went off.
 *
 * Event: onConfigboxComplianceFeatureOff ($feature, $countryIso, $required) - a feature was switched off (after
 * the save); $required says whether the country rules call it required by law for the store.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\SwitchChanges`.
 */
class SwitchChanges
{
    public function __construct(
        protected ComplianceFeatures $features,
        protected StoreAnswers $storeAnswers,
        protected FeatureRecommendations $recommendations,
        protected ComplianceLog $log,
        protected AgentSwitchSettings $agentSwitches
    ) {
    }

    /**
     * Records the switches that changed in a settings save, and a required one turned off (with the confirmation
     * the dialog asked for, if any). Called by ConfigboxModelConfig after it stored.
     *
     * @param array<array-key, mixed> $before setting => value before the save
     * @param object $data what was stored
     * @param array<array-key, mixed> $acknowledged features whose "I have checked with my adviser" was ticked in
     *                                              the dialog; what goes off with one of them (the dialog names
     *                                              it) counts as confirmed too
     */
    #[LegacyName('ConfigboxComplianceRules::recordChanges')]
    public function record(array $before, object $data, array $acknowledged = []): void
    {
        $iso = $this->storeAnswers->getCountryCode();

        foreach ($this->agentSwitches->getDependents() as $dependent => $parent) {
            if (\in_array($parent, $acknowledged, true)) {
                $acknowledged[] = $dependent;
            }
        }

        foreach ($this->features->getAll() as $key => $feature) {
            $setting = \is_array($feature) ? LooseValues::text($feature['setting'] ?? null) : '';

            if ($setting === '' || !isset($data->$setting) || !\array_key_exists($setting, $before)) {
                continue;
            }

            $old = (LooseValues::text($before[$setting]) === '1');
            $new = (LooseValues::text($data->$setting) === '1');

            if ($old === $new) {
                continue;
            }

            $key = (string) $key;

            $this->log->log(ComplianceLog::ACTION_SWITCH, $key, $new ? 'on' : 'off');

            if (!$new) {
                $required = $this->recommendations->isRequired($key, $iso);

                if ($required) {
                    $this->log->log(ComplianceLog::ACTION_REQUIRED_OFF, $key, \in_array($key, $acknowledged, true) ? 'adviser-confirmed' : 'not-confirmed');
                }

                KenedoObserver::triggerEvent('onConfigboxComplianceFeatureOff', [$key, $iso, $required]);
            }
        }
    }
}
