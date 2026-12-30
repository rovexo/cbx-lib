<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use ConfigboxStorefrontMcpHelper;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * What the store has set for customers' AI agents: the switch, the mode per kind of account, and who decides
 * a request.
 */
class StoreAgentSettings
{
    public const APPROVER_STAFF = 'staff';

    /** The regional sales manager of the account's company; without one, the staff */
    public const APPROVER_MANAGER = 'manager';

    public function __construct(protected CommerceSettings $settings, protected AccessModes $modes, protected CustomerKinds $kinds)
    {
    }

    /**
     * The store's switch (Settings, Customers' AI Assistants) with the licence: off closes the door for
     * everybody, whatever the cascade says.
     */
    #[LegacyName('ConfigboxAgentAccess::isSwitchedOn')]
    public function isSwitchedOn(): bool
    {
        return (bool) ConfigboxStorefrontMcpHelper::isEnabled();
    }

    /**
     * The store's mode for a kind of account. A store that never saved the setting of the kind has what its
     * earlier settings said: `agent_access_direct` for personal and company accounts, and before that the one
     * `agent_access_mode` for everybody (everyone or on request).
     *
     * @param string $kind A kind of CustomerKinds; anything else is read as a personal account
     * @return string A mode of AccessModes
     */
    #[LegacyName('ConfigboxAgentAccess::getModeFor')]
    public function getModeFor(string $kind): string
    {
        $former = ($this->settings->get('agent_access_mode', AccessModes::EVERYONE) === AccessModes::ON_REQUEST) ? AccessModes::ON_REQUEST : AccessModes::EVERYONE;

        if ($kind !== CustomerKinds::PARTNER) {
            $direct = (string) $this->settings->get('agent_access_direct', '');
            $former = $this->modes->has($direct) ? $direct : $former;
        }

        $mode = (string) $this->settings->get($this->kinds->getSettingKey($kind), $former);

        return $this->modes->has($mode) ? $mode : $former;
    }

    /**
     * @return string The store's mode for personal accounts
     */
    #[LegacyName('ConfigboxAgentAccess::getMode')]
    public function getMode(): string
    {
        return $this->getModeFor(CustomerKinds::PERSONAL);
    }

    /**
     * @return array<string, string> Who can decide a request => label
     */
    #[LegacyName('ConfigboxAgentAccess::getApprovers')]
    public function getApprovers(): array
    {
        return [
            self::APPROVER_STAFF => KText::_('AGENT_APPROVER_STAFF', 'Store staff'),
            self::APPROVER_MANAGER => KText::_('AGENT_APPROVER_MANAGER', 'The customer\'s regional sales manager'),
        ];
    }

    /**
     * @return string Who decides requests: APPROVER_STAFF unless the store chose the managers
     */
    #[LegacyName('ConfigboxAgentAccess::getApprover')]
    public function getApprover(): string
    {
        return ($this->settings->get('agent_request_approver', self::APPROVER_STAFF) === self::APPROVER_MANAGER) ? self::APPROVER_MANAGER : self::APPROVER_STAFF;
    }

    #[LegacyName('ConfigboxAgentAccess::managersDecide')]
    public function managersDecide(): bool
    {
        return $this->getApprover() === self::APPROVER_MANAGER;
    }
}
