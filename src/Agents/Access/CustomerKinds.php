<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The kinds of account the store decides about AI agents for, each with a setting of its own.
 */
class CustomerKinds
{
    public const PERSONAL = 'personal';

    /** A member of an approved company that buys directly */
    public const COMPANY = 'company';

    /** Somebody of an approved sales partner */
    public const PARTNER = 'partner';

    /**
     * @return array<string, string> Kind => label
     */
    #[LegacyName('ConfigboxAgentAccess::getKinds')]
    public function getLabels(): array
    {
        return [
            self::PERSONAL => KText::_('AGENT_KIND_PERSONAL', 'Personal accounts'),
            self::COMPANY => KText::_('AGENT_KIND_COMPANY', 'Company accounts'),
            self::PARTNER => KText::_('AGENT_KIND_PARTNER', 'Sales partners'),
        ];
    }

    /**
     * @return string The Commerce setting that holds the store's mode for the kind; what is no kind is read
     *                as a personal account
     */
    #[LegacyName('ConfigboxAgentAccess::getModeSettingKey')]
    public function getSettingKey(string $kind): string
    {
        return match ($kind) {
            self::PARTNER => 'agent_access_partners',
            self::COMPANY => 'agent_access_company',
            default => 'agent_access_personal',
        };
    }
}
