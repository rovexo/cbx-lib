<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Makes the legal and tax classes forget what the request read: the feature list, the country rules and which
 * settings this platform has. For a test, or a customization that changed while the request runs - the next
 * question reads the files and asks the observers again.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\ComplianceMemory`.
 */
class ComplianceMemory
{
    public function __construct(
        protected ComplianceFeatures $features,
        protected CountryRules $rules,
        protected SettingsFields $settingsFields
    ) {
    }

    #[LegacyName('ConfigboxComplianceRules::forget')]
    public function forget(): void
    {
        $this->rules->forget();
        $this->features->forget();
        $this->settingsFields->forget();
    }
}
