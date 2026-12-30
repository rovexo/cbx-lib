<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The sentences that say why an account may or may not use AI agents: for the person, for the store's staff
 * and for the administrator of a company.
 */
class AccessExplanations
{
    public function __construct(protected StoreAgentSettings $settings, protected AccessCascade $cascade, protected AgentGate $gate)
    {
    }

    /**
     * For the person, on their AI agents page: which level decided, in the store's voice.
     *
     * @return string '' while the store has the switch off (the page says that itself)
     */
    #[LegacyName('ConfigboxAgentAccess::getReason')]
    public function getReason(int $customerId): string
    {
        $resolved = $this->cascade->resolve($customerId);

        if (!$this->settings->isSwitchedOn()) {
            return '';
        }

        if ($resolved['memberDenied']) {
            return KText::_('AGENT_WHY_MEMBER', 'Your company does not let you set up AI agents. Your company\'s administrator can change that.');
        }

        $sentences = [
            AccessModes::EVERYONE => [
                AccessCascade::LEVEL_STORE => KText::_('AGENT_WHY_ALLOWED_STORE', 'We allow AI agents for accounts like yours.'),
                AccessCascade::LEVEL_GROUP => KText::_('AGENT_WHY_ALLOWED_GROUP', 'We allow AI agents for the customers of your group.'),
                AccessCascade::LEVEL_COMPANY => KText::_('AGENT_WHY_ALLOWED_COMPANY', 'We allow AI agents for your company.'),
                AccessCascade::LEVEL_PARTNER => KText::_('AGENT_WHY_ALLOWED_PARTNER', 'We allow AI agents for your sales partner company.'),
                AccessCascade::LEVEL_PERSON => KText::_('AGENT_WHY_ALLOWED_PERSON', 'We have enabled AI agents for your account.'),
            ],
            AccessModes::ON_REQUEST => [
                AccessCascade::LEVEL_STORE => KText::_('AGENT_WHY_REQUEST_STORE', 'We enable AI agents for accounts like yours on request.'),
                AccessCascade::LEVEL_GROUP => KText::_('AGENT_WHY_REQUEST_GROUP', 'We enable AI agents for the customers of your group on request.'),
                AccessCascade::LEVEL_COMPANY => KText::_('AGENT_WHY_REQUEST_COMPANY', 'We enable AI agents for your company on request.'),
                AccessCascade::LEVEL_PARTNER => KText::_('AGENT_WHY_REQUEST_PARTNER', 'We enable AI agents for your sales partner company on request.'),
                AccessCascade::LEVEL_PERSON => KText::_('AGENT_WHY_REQUEST_PERSON', 'We enable AI agents for your account on request.'),
            ],
            AccessModes::NONE => [
                AccessCascade::LEVEL_STORE => KText::_('AGENT_WHY_NONE_STORE', 'We do not let AI agents work for accounts like yours at the moment.'),
                AccessCascade::LEVEL_GROUP => KText::_('AGENT_WHY_NONE_GROUP', 'We do not let AI agents work for the customers of your group at the moment.'),
                AccessCascade::LEVEL_COMPANY => KText::_('AGENT_WHY_NONE_COMPANY', 'We do not let AI agents work for your company at the moment.'),
                AccessCascade::LEVEL_PARTNER => KText::_('AGENT_WHY_NONE_PARTNER', 'We do not let AI agents work for your sales partner company at the moment.'),
                AccessCascade::LEVEL_PERSON => KText::_('AGENT_WHY_NONE_PERSON', 'We have switched off AI agents for your account.'),
            ],
        ];

        return $sentences[$resolved['mode']][$resolved['level']] ?? '';
    }

    /**
     * For the staff, under a cascade (AccessCascade::resolve() and the like): what it comes to.
     *
     * @param array<array-key, mixed> $resolved A cascade's answer: its `mode` and `memberDenied` are read
     */
    #[LegacyName('ConfigboxAgentAccess::getOutcomeText')]
    public function getOutcomeText(array $resolved): string
    {
        if (!$this->settings->isSwitchedOn()) {
            return KText::_('AGENT_OUTCOME_OFF', 'not allowed - the store has customers\' AI agents switched off');
        }

        if (!empty($resolved['memberDenied'])) {
            return KText::_('AGENT_OUTCOME_MEMBER', 'not allowed - their company does not let this member set up AI agents');
        }

        return match ($resolved['mode'] ?? null) {
            AccessModes::EVERYONE => KText::_('AGENT_OUTCOME_ALLOWED', 'allowed'),
            AccessModes::ON_REQUEST => KText::_('AGENT_OUTCOME_REQUEST', 'not allowed until approved - a request can be sent'),
            default => KText::_('AGENT_OUTCOME_NONE', 'not allowed'),
        };
    }

    /**
     * For a company's administrator, under the switch that lets a member set up AI agents: what the switch
     * comes to for that member, given what the store says.
     *
     * @param int $customerId The member; 0 for somebody who has no account yet (an invitation)
     */
    #[LegacyName('ConfigboxAgentAccess::getMemberSettingHint')]
    public function getMemberSettingHint(int $customerId): string
    {
        if (!$this->settings->isSwitchedOn()) {
            return KText::_('COMMERCE2_COMPANY_AGENTS_HINT_OFF', 'The shop does not take AI agents at the moment, whatever is chosen here.');
        }

        if ($customerId === 0) {
            return ($this->settings->getModeFor(CustomerKinds::COMPANY) === AccessModes::EVERYONE)
                ? KText::_('COMMERCE2_COMPANY_AGENTS_HINT_EVERYONE', 'The shop allows AI agents for everybody; this setting decides for the person.')
                : KText::_('COMMERCE2_COMPANY_AGENTS_HINT_ON_REQUEST', 'The shop enables AI agents per person on request; this setting applies once the person is enabled.');
        }

        switch ($this->gate->getState($customerId)) {
            case 'enabled':
                return KText::_('COMMERCE2_COMPANY_AGENTS_HINT_APPLIES_YES', 'Applies now: this person may set up AI agents.');
            case 'company_denied':
                return KText::_('COMMERCE2_COMPANY_AGENTS_HINT_APPLIES_NO', 'Applies now: this person may not set up AI agents. Agents they connected earlier are turned away until it is allowed again.');
            case 'not_allowed':
                // A level above the person says no: the sentence the person reads says which one
                return $this->getReason($customerId);
            case 'blocked':
                return KText::_('COMMERCE2_COMPANY_AGENTS_HINT_BLOCKED', 'The shop has switched AI agents off for this person - that comes first, whatever is chosen here.');
        }

        return KText::_('COMMERCE2_COMPANY_AGENTS_HINT_NOT_ENABLED', 'The shop enables AI agents per person on request, and this person is not enabled yet. This setting applies once they are.');
    }
}
