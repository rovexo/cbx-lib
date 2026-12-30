<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use KenedoTimeHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * "Protect your account": whether a customer who just signed in is asked to set up a second step, and their
 * "Not now".
 *
 * Nobody is asked who has a second factor already, who has no website account, or where the host has no
 * second step. Otherwise the store's policy for the kind of account decides: required (no way around it),
 * recommended (with "Not now"), optional (not asked). After staff removed somebody's factors they are asked
 * again whatever the policy, also when they said "Not now" before that.
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\SecurityPrompt`.
 */
class SecurityPrompt
{
    public function __construct(
        protected SecuritySupport $support,
        protected CustomerHostAccounts $accounts,
        protected SignInFactors $factors,
        protected SignInPolicies $policies,
        protected SecurityStates $states
    ) {
    }

    /**
     * @return string '' (not asked), SignInPolicies::RECOMMENDED (with "Not now") or SignInPolicies::REQUIRED
     */
    #[LegacyName('ConfigboxAccountSecurity::getPromptMode')]
    public function getMode(int $customerId): string
    {
        if ($customerId === 0 || !$this->support->isAvailable() || empty($this->accounts->getIdOf($customerId)) || $this->factors->isProtected($customerId)) {
            return '';
        }

        $policy = $this->policies->getFor($customerId);

        if ($policy === SignInPolicies::REQUIRED) {
            return SignInPolicies::REQUIRED;
        }

        $state = Row::of($this->states->get($customerId));
        $requested = ($state !== null && !empty($state->raw('setup_requested_at')));

        if ($policy === SignInPolicies::RECOMMENDED || $requested) {
            $dismissed = ($state !== null && !empty($state->raw('prompt_dismissed_at')));

            // Asked again after a reset, even when "Not now" was said before it
            if ($state !== null && $dismissed && (!$requested || \strcmp($state->string('prompt_dismissed_at'), $state->string('setup_requested_at')) >= 0)) {
                return '';
            }

            return SignInPolicies::RECOMMENDED;
        }

        return '';
    }

    /**
     * @return bool Whether the customer must set up a second step before they may use their account
     */
    #[LegacyName('ConfigboxAccountSecurity::isSetupRequired')]
    public function isSetupRequired(int $customerId): bool
    {
        return $this->getMode($customerId) === SignInPolicies::REQUIRED;
    }

    /**
     * "Not now". Refused while the store requires a second step.
     */
    #[LegacyName('ConfigboxAccountSecurity::dismissPrompt')]
    public function dismiss(int $customerId): bool
    {
        if ($this->isSetupRequired($customerId)) {
            return false;
        }

        $this->states->noteDismissed($customerId, (string) KenedoTimeHelper::getFormattedOnly('now', 'Y-m-d H:i:s'));

        return true;
    }
}
