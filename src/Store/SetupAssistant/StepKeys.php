<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The keys of the steps, and the keys steps had before: links, MCP calls (cbx_change_setup_step) and stored states
 * that still name an old step land on the step that asks it now.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\StepKeys` (getAliases()).
 */
class StepKeys
{
    /** The steps' old keys => the step that asks it now */
    public const ALIASES = [
        'notifications'   => 'business',
        'groups'          => 'accounts',
        'companies'       => 'accounts',
        'approvals'       => 'roles',
        'recommendations' => 'roles',
        'accessibility'   => 'legal',
    ];

    /**
     * @return string The key a step has now, for one it had before; any other key as it is
     */
    #[LegacyName('ConfigboxSetupAssistant::resolveKey')]
    public function resolve(string $key): string
    {
        return $this->getAliases()[$key] ?? $key;
    }

    /**
     * @return array<string, string> Old key => the step that asks it now
     */
    protected function getAliases(): array
    {
        return self::ALIASES;
    }
}
