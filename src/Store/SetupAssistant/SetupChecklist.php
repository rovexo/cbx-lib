<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use ConfigboxSetupChecks;

/**
 * The setup checklist as the setup assistant reads it: which checks a step sets up, and what each says now. It
 * asks the class from before the namespaces (ConfigboxSetupChecks); when that class has moved, this one asks its
 * service.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\SetupChecklist`.
 */
class SetupChecklist
{
    /** The level of what a store cannot do without (ConfigboxSetupChecks::LEVEL_IMPORTANT) */
    public const LEVEL_IMPORTANT = 'important';

    /**
     * @return list<string> The keys of the checks that step sets up
     */
    public function getKeysOfStep(string $stepKey): array
    {
        return StepValues::texts(ConfigboxSetupChecks::getKeysOfStep($stepKey));
    }

    /**
     * @return object|null The item (key, level, title, problem, problemItems, fixLink, fixLabel, fixTask and
     *                     sometimes legalText); null when all is well or the check does not apply here
     */
    public function run(string $checkKey): ?object
    {
        $item = ConfigboxSetupChecks::runCheck($checkKey);

        return \is_object($item) ? $item : null;
    }

    /**
     * @return string The form field that fixes what the check names, '' for none
     */
    public function getFieldOf(string $checkKey): string
    {
        return StepValues::text(ConfigboxSetupChecks::CHECKS[$checkKey]['field'] ?? '');
    }

    /**
     * @return bool Whether passing the check makes its step done. A check that only warns about the host says no
     */
    public function decidesStep(string $checkKey): bool
    {
        return (ConfigboxSetupChecks::CHECKS[$checkKey]['decidesStep'] ?? true) !== false;
    }
}
