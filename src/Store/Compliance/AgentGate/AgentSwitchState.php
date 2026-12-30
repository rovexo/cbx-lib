<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance\AgentGate;

use CbSettings;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Store\Compliance\FeatureRecommendations;
use Rovexo\CbxCore\Store\Compliance\FeatureSwitches;

/**
 * How the store stands when an AI asks about a legal or tax switch: its country, what a setting holds, whether a
 * feature is on and whether the country rules call it required by law.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\AgentGate\AgentSwitchState`.
 */
class AgentSwitchState
{
    public function __construct(
        protected Database $database,
        protected FeatureRecommendations $recommendations,
        protected FeatureSwitches $switches,
        protected AgentSwitchSettings $settings
    ) {
    }

    /**
     * The store's country, as Store information has it: of the first store record.
     *
     * @return string ISO 3166-1 alpha-2, '' when not set
     */
    public function getStoreCountry(): string
    {
        return \strtoupper((string) $this->database->getValue('SELECT c.`country_2_code` FROM `#__cbx_shopdata` AS s INNER JOIN `#__cbx_countries` AS c ON c.`id` = s.`country_id` ORDER BY s.`id` LIMIT 1'));
    }

    /**
     * @param string $country ISO 3166-1 alpha-2, '' when the store has none
     * @return bool Whether the country rules mark the feature as required by law for this store
     */
    public function isRequired(string $feature, string $country): bool
    {
        return $this->recommendations->isRequired($feature, $country);
    }

    public function isFeatureOn(string $feature): bool
    {
        return $this->switches->isFeatureOn($feature);
    }

    /**
     * @return mixed What the setting holds; null when the setting does not exist on this install
     */
    public function getCurrentValue(string $setting): mixed
    {
        return CbSettings::getInstance()->get($setting);
    }

    /**
     * A dependent of this feature that is on, is required by law, and would go off with it (e-invoices with
     * invoices).
     *
     * @return string The dependent's feature key, '' when none
     */
    public function getRequiredDependent(string $feature, string $country): string
    {
        foreach ($this->settings->getDependents() as $child => $parent) {
            if ($parent === $feature && $this->isFeatureOn($child) && $this->isRequired($child, $country)) {
                return $child;
            }
        }

        return '';
    }
}
