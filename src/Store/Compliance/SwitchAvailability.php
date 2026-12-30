<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Whether a legal or tax feature is a switch this store has.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\SwitchAvailability`.
 */
class SwitchAvailability
{
    public function __construct(
        protected ComplianceFeatures $features,
        protected FeatureSwitches $switches,
        protected ComplianceLicence $licence,
        protected SettingsFields $settingsFields,
        protected StoreAnswers $storeAnswers
    ) {
    }

    /**
     * Whether the feature is a switch this store has: its add-on is in the licence, this platform offers it, the
     * store is in the EU for an EU-only one, and its setting is a field of the settings on this platform (the
     * legal checkout and invoices are not on Magento, where the host checks out).
     *
     * @param string|null $countryIso The store's country (null: as in Store information)
     * @param array<array-key, mixed>|null $availableSettings The settings shown on this platform (null: asks the
     *                                     settings model - ConfigboxModelConfig passes its own while it builds
     *                                     its definitions)
     */
    #[LegacyName('ConfigboxComplianceRules::isSwitchable')]
    public function isSwitchable(string $feature, ?string $countryIso = null, ?array $availableSettings = null): bool
    {
        $definition = $this->features->get($feature);
        $setting = $definition ? ($definition['setting'] ?? null) : '';

        if (!$definition || $setting === '') {
            return false;
        }

        $addon = LooseValues::text($definition['addon'] ?? null);
        if ($addon !== '' && !$this->licence->has($addon)) {
            return false;
        }

        if (!$this->switches->isOffered($feature)) {
            return false;
        }

        if (!empty($definition['euOnly']) && !$this->storeAnswers->isEuCountry($countryIso ?? $this->storeAnswers->getCountryCode())) {
            return false;
        }

        if ($availableSettings === null) {
            $availableSettings = $this->settingsFields->getOnThisPlatform();
        }

        return \in_array($setting, $availableSettings, true);
    }
}
