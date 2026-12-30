<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use ConfigboxSetupStep;
use ConfigboxSetupStepRegistry;

/**
 * The steps that are classes of their own: the shipped ones in `classes/setup_steps/<key>.php`
 * (ConfigboxSetupStep<Key>) and a store's in `<customization>/setup_steps/<key>.php` (CustomSetupStep<Key>), which
 * replace a shipped step of the same key. Finding them stays with ConfigboxSetupStepRegistry and their base class
 * with ConfigboxSetupStep: both are what a store's step files are written against.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\StepClasses`.
 */
class StepClasses
{
    /**
     * @return array<string, ConfigboxSetupStep> key => the step
     */
    public function getAll(): array
    {
        $out = [];

        foreach (ConfigboxSetupStepRegistry::getSteps() as $key => $step) {
            $out[(string) $key] = $step;
        }

        return $out;
    }

    public function get(string $key): ?ConfigboxSetupStep
    {
        return ConfigboxSetupStepRegistry::getStep($key);
    }

    /**
     * Forgets what was found (a test that adds a customization file while the request runs).
     */
    public function forget(): void
    {
        ConfigboxSetupStepRegistry::forget();
    }
}
