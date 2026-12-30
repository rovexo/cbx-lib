<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * THE GATE: whether an account may use AI agents right now. It is asked on the consent card, when a token is
 * issued or renewed, on every call of a token that is bound to a customer, and when a PunchOut session
 * starts.
 *
 * It closes for nobody (no account), for a store that has the switch off, and for every account whose cascade
 * (AccessCascade) does not end in "always allowed" - or whose own company said no on top.
 *
 * WITHDRAWING THE PERMISSION DOES NOT END A CONNECTION. The tokens stay; each call is refused while the gate
 * says no, and works again the moment it says yes.
 */
class AgentGate
{
    public function __construct(
        protected StoreAgentSettings $settings,
        protected AccessCascade $cascade,
        protected AccessRequestRecords $requests,
        protected AgentPages $pages
    ) {
    }

    /**
     * @return bool Whether an agent may act for the account
     */
    #[LegacyName('ConfigboxAgentAccess::mayUseAgents')]
    public function mayUseAgents(int $customerId): bool
    {
        if ($customerId <= 0 || !$this->settings->isSwitchedOn()) {
            return false;
        }

        return $this->cascade->resolve($customerId)['allowed'];
    }

    /**
     * Where the account stands:
     *   off             the store has the switch off
     *   enabled         agents may act for it
     *   blocked         the person's own level says no
     *   not_allowed     a level above the person says no
     *   company_denied  the cascade says yes, the person's company said no on top
     *   pending         on request, and a request waits for its decision
     *   rejected        on request, and the last request was declined
     *   request         on request, and nothing was asked yet (or the last request was approved and the
     *                   permission taken back since)
     */
    #[LegacyName('ConfigboxAgentAccess::getState')]
    public function getState(int $customerId): string
    {
        if (!$this->settings->isSwitchedOn()) {
            return 'off';
        }

        $resolved = $this->cascade->resolve($customerId);

        if ($resolved['allowed']) {
            return 'enabled';
        }

        if ($resolved['mode'] === AccessModes::NONE) {
            return ($resolved['level'] === AccessCascade::LEVEL_PERSON) ? 'blocked' : 'not_allowed';
        }

        if ($resolved['mode'] === AccessModes::EVERYONE) {
            // The cascade says yes and the answer is no: the person's company
            return 'company_denied';
        }

        $status = Row::of($this->requests->getLatestOf($customerId))?->raw('status');

        if ($status === AccessRequests::PENDING) {
            return 'pending';
        }

        if ($status === AccessRequests::REJECTED) {
            return 'rejected';
        }

        return 'request';
    }

    /**
     * What an agent is told when the gate is closed for its customer: in English, for the agent to pass on.
     *
     * @return string '' when the gate is open
     */
    #[LegacyName('ConfigboxAgentAccess::getRefusal')]
    public function getRefusal(int $customerId): string
    {
        switch ($this->getState($customerId)) {
            case 'enabled':
                return '';

            case 'off':
                return 'This store does not take connections from AI agents at the moment.';

            case 'blocked':
                return 'The store has switched off the use of AI agents for this account. The customer can ask the store about it; they keep shopping in the store themselves as before.';

            case 'company_denied':
                return 'The customer\'s company does not let them use AI agents in this store. Their company\'s administrator can allow it on the Company tab of the customer area; until then every call is turned away, and the connection works again once it is allowed.';

            case 'not_allowed':
                return 'This store does not let AI agents work for this account at the moment. The customer keeps shopping in the store themselves as before.';

            case 'pending':
                return 'This store lets customers use AI agents on request. This customer has asked and the store has not decided yet. Nothing was lost: the connection works again as soon as the store has enabled the account. Status: ' . $this->pages->getUrl();

            case 'rejected':
                return 'This store lets customers use AI agents on request, and it declined this customer\'s request. They can read what the store wrote and ask again here: ' . $this->pages->getUrl();
        }

        return 'This store lets customers use AI agents on request, and this account is not enabled for it. The customer sends the request here: ' . $this->pages->getUrl() . ' - the connection works as soon as the store has enabled the account.';
    }
}
