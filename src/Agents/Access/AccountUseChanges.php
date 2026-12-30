<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Changing what a person's own account says about AI agents, and noting it in the agent activity when the
 * change opens or closes the gate.
 */
class AccountUseChanges
{
    public function __construct(
        protected AccessModes $modes,
        protected AccountUses $uses,
        protected AccessCascade $cascade,
        protected AgentGate $gate,
        protected AgentActivity $activity
    ) {
    }

    /**
     * Sets the person's own level.
     *
     * @param string $use INHERIT or a mode; anything else is stored as INHERIT - never as a permission
     */
    #[LegacyName('ConfigboxAgentAccess::setAccountUse')]
    public function set(int $customerId, string $use): void
    {
        $use = $this->modes->normalise($use);
        $before = $this->gate->mayUseAgents($customerId);

        $this->uses->store($customerId, $use);
        $this->cascade->forgetOf($customerId);

        $this->noteChange($customerId, $before);
    }

    /**
     * Notes in the agent activity that the gate opened or closed for an account, after something that can
     * change it was stored (the account's own level, by this class or by the customer's form).
     *
     * The account's level is read again. The cascade's answer of the request is NOT run again here: a caller
     * that stored the level itself asks AgentAccessMemory::forget() first, as before.
     *
     * @param bool $before Whether the gate was open before the change
     */
    #[LegacyName('ConfigboxAgentAccess::noteUseChange')]
    public function noteChange(int $customerId, bool $before): void
    {
        $this->uses->forgetOf($customerId);
        $after = $this->gate->mayUseAgents($customerId);

        if ($before !== $after) {
            $this->activity->logEvent($after ? 'agent_use_approved' : 'agent_use_withdrawn', 0, $customerId);
        }
    }
}
