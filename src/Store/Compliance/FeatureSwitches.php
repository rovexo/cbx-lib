<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

use CbSettings;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Checkout\HostCheckout;

/**
 * Whether a legal or tax feature is on. Asked on every price and every invoice: the tax treatments, the tax
 * exemptions, the One-Stop Shop and the VAT ID rechecks take this class.
 *
 * On means: offered on this platform, its add-on licensed, its setting one this platform has, and the setting on.
 * Turning a feature off hides its screens and stops what it does; nothing is deleted.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\FeatureSwitches`.
 */
class FeatureSwitches
{
    public function __construct(
        protected ComplianceFeatures $features,
        protected ComplianceLicence $licence,
        protected SettingsFields $settingsFields,
        protected HostCheckout $hostCheckout
    ) {
    }

    /**
     * Whether the feature is on. Not the EU check of SwitchAvailability::isSwitchable(): a store outside the EU
     * keeps the stored answer.
     *
     * @return bool Whether it is switched on now. A built-in row is always on; an unknown key is off.
     */
    #[LegacyName('ConfigboxComplianceRules::isFeatureOn')]
    public function isFeatureOn(string $feature): bool
    {
        $definition = $this->features->get($feature);

        if (!$definition) {
            return false;
        }

        $setting = LooseValues::text($definition['setting'] ?? null);

        if ($setting === '') {
            return true;
        }

        if (!$this->isOffered($feature)) {
            return false;
        }

        // Its add-on is not in the licence: the feature is not there to be on.
        $addon = LooseValues::text($definition['addon'] ?? null);
        if ($addon !== '' && !$this->licence->has($addon)) {
            return false;
        }

        // A setting that does not apply to this platform (invoices and e-invoices on Magento, where the host shop
        // makes them): ConfigBox does none of it here, whatever the column holds - its default 1 included.
        if (\in_array($setting, $this->settingsFields->getNotOnThisPlatform(), true)) {
            return false;
        }

        $default = (string) LooseValues::number($definition['default'] ?? null);

        return LooseValues::text($this->getSetting($setting, $default)) === '1';
    }

    /**
     * @return bool Whether this platform offers the feature at all (its `offered` callable; true without one, and
     *              with one that cannot be called). Not offered: off, no switch, no recommendation - e.g. the
     *              One-Stop Shop where the host shop taxes its own orders. An unknown key is not offered.
     */
    #[LegacyName('ConfigboxComplianceRules::isOffered')]
    public function isOffered(string $feature): bool
    {
        $definition = $this->features->get($feature);

        if (!$definition) {
            return false;
        }

        $offered = $definition['offered'] ?? null;

        if (empty($offered)) {
            return true;
        }

        return \is_callable($offered) ? (bool) $offered() : true;
    }

    /**
     * The `offered` callable of the legal checkout and the withdrawal button: they exist only where ConfigBox runs
     * the checkout. Where the host shop does (Magento), its checkout and its legal texts are the store's business
     * in the host - the features are off there, no switch, and nothing in the setup assistant waits for them.
     */
    #[LegacyName('ConfigboxComplianceRules::isOwnCheckout')]
    public function isOwnCheckout(): bool
    {
        return !$this->hostCheckout->isRunByHost();
    }

    /**
     * @return mixed The stored setting, the default for one the settings do not have
     */
    protected function getSetting(string $name, string $default): mixed
    {
        return CbSettings::getInstance()->get($name, $default);
    }
}
