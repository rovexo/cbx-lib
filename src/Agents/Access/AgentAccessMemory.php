<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Lets go of what was read about accounts and their AI agents in this request: after something stored a level
 * of the cascade by other means (a form, an import, a test), the next question reads the tables again.
 *
 * The connections' names (Connections\AgentConnections) and the agent of the request
 * (Connections\ActingAgent) are not part of it, as before.
 */
class AgentAccessMemory
{
    public function __construct(
        protected AccountUses $uses,
        protected AccountContexts $contexts,
        protected AccessCascade $cascade,
        protected GroupOverrides $groups,
        protected CompanyDenials $denials
    ) {
    }

    #[LegacyName('ConfigboxAgentAccess::flushCache')]
    public function forget(): void
    {
        $this->uses->forget();
        $this->contexts->forget();
        $this->cascade->forget();
        $this->groups->forget();
        $this->denials->forget();
    }
}
