<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use Rovexo\CbxCore\Assistant\Recommendations\RecommendationPeople;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricerSettings;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingPermissions;
use Rovexo\CbxCore\Sales\Approvals\Recipients\AccountPicker;
use Rovexo\CbxCore\Sales\Approvals\Recipients\HostAccounts;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientLists;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * The accounts a role's step offers before anything is typed: the signed-in person (first, marked), those named or
 * holding the role's permission already, and every account of the back office and of the store's own groups.
 * "Somebody else" searches every account of the site on top.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\RoleCandidates`.
 */
class RoleCandidates
{
    public function __construct(
        protected SetupRoles $roles,
        protected RecommendationPeople $recommendationPeople,
        protected QuotePricingPermissions $pricingPermissions,
        protected QuotePricerSettings $pricerSettings,
        protected AccountPicker $accountPicker,
        protected RecipientLists $recipientLists,
        protected BackOfficeAccounts $backOfficeAccounts,
        protected HostAccounts $host,
        protected BackOfficeUsers $backOfficeUsers,
        protected SetupWebsiteGroups $websiteGroups
    ) {
    }

    /**
     * @return array<string, object> id => id, name, email, isYou, holdsRole, noBackOffice
     */
    #[LegacyName('ConfigboxSetupAssistant::getRoleCandidates')]
    public function getOf(string $role): array
    {
        $ids = [];

        if ($role === SetupRoles::ROLE_RECOMMENDATIONS) {
            // Whoever is named for the recommendations already: the supervisor and each group's people.
            if ($this->recommendationPeople->getSupervisorId()) {
                $ids[] = $this->recommendationPeople->getSupervisorId();
            }
            foreach ($this->recommendationPeople->getRecipients() as $entry) {
                $ids = \array_merge($ids, $entry['users']);
            }
        } else {
            // Who holds the right by name: accounts of the website, no users of the back office's own
            $holders = $this->backOfficeAccounts->areSeparate() ? [] : (($role === SetupRoles::ROLE_PRICERS) ? $this->pricingPermissions->getPermittedAccounts() : $this->accountPicker->getDeciderAccounts());
            foreach ($holders as $holder) {
                $ids[] = $holder->id ?? null;
            }
            // Whoever the role's list names already (any account - picked by search before).
            $ids = \array_merge($ids, ($role === SetupRoles::ROLE_PRICERS) ? $this->pricerSettings->getAccountIds() : $this->recipientLists->getListedAccountIds());
        }

        // Where the back office has users of its own (Magento), those are named, for every role.
        $isStaffRole = ($role === SetupRoles::ROLE_RECOMMENDATIONS);
        $ownStaff = $this->backOfficeAccounts->areSeparate();
        $youId = $this->getYouId($role);

        if ($youId) {
            $ids[] = $youId;
        }

        if ($ownStaff) {
            foreach ($this->backOfficeUsers->getBackOfficeUsers() as $user) {
                $ids[] = $user->id ?? null;
            }
        }

        // The back office: its groups' members (Super Users, Administrator, Manager, Store staff ...).
        if (!$ownStaff) {
            foreach ($this->host->listGroups() ?? [] as $group) {
                if (\is_object($group) && !empty($group->backOffice)) {
                    $ids = \array_merge($ids, $this->accountPicker->getGroupMemberIds(StepValues::id($group->id ?? null)));
                }
            }
        }

        // The store's own groups of people who work for it without the back office.
        foreach ($ownStaff ? [] : ['staff', 'managers', 'store_approvers', 'pricers'] as $groupRole) {
            $groupId = $this->websiteGroups->getGroupId($groupRole);
            if ($groupId) {
                $ids = \array_merge($ids, $this->accountPicker->getGroupMemberIds($groupId));
            }
        }

        $out = [];

        foreach ($ids as $id) {
            $key = StepValues::text($id);
            if (isset($out[$key])) {
                continue;
            }

            $account = $this->roles->getAccount($role, StepValues::id($id));
            if (!$account || !empty($account->blocked) || ($account->email ?? null) === '') {
                continue;
            }

            $accountId = StepValues::id($account->id ?? null);

            $out[$key] = (object) [
                'id' => $account->id ?? null,
                'name' => $account->name ?? null,
                'email' => $account->email ?? null,
                'isYou' => ($youId && (string) $youId === $key),
                'holdsRole' => $this->roles->holdsRole($role, $accountId),
                // The recommendations are worked in the back office: said for an account that cannot open it.
                'noBackOffice' => ($isStaffRole && !$this->backOfficeAccounts->canOpenBackOffice($accountId)),
            ];
        }

        \uasort($out, static function (object $a, object $b): int {
            if ($a->isYou != $b->isYou) {
                return $a->isYou ? -1 : 1;
            }

            return \strcasecmp(StepValues::text($a->name), StepValues::text($b->name));
        });

        return $out;
    }

    /**
     * @return int|string The signed-in person: a user of the back office's own where it has such, else an account of the
     *                    website; 0 for nobody
     */
    public function getYouId(string $role): int|string
    {
        return ($role === SetupRoles::ROLE_RECOMMENDATIONS || $this->backOfficeAccounts->areSeparate()) ? $this->backOfficeAccounts->getCurrentUserId() : $this->host->getSignedInId();
    }
}
