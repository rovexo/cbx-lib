<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use KLog;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricerSettings;
use Rovexo\CbxCore\Sales\Approvals\ApprovalHost;
use Rovexo\CbxCore\Sales\Approvals\StoreDeciders;
use Throwable;

/**
 * The website group that goes with a list of accounts: the approvers' (role store_approvers) and the quote
 * pricers' (role pricers).
 *
 * An account added to a list is put into the group chosen for it in the settings, for the menu item only: being
 * named gives what the list is for and nothing else. A group with permissions of its own would give more, so the
 * account joins the group "Approvers" then, which has none (getKindForNamed()). An account taken off every list leaves that group again, when the store had put it
 * there itself and it is not still named by the other list whose group is the same one. A Super User is put
 * into a group only by a Super User (the rule of the bulk tool: they hold every permission anyway, only the
 * group's menu item is not theirs).
 *
 * Nothing here throws: what fails is logged, and the account is reported as not placed or not released.
 */
class ListWebsiteGroups
{
    /** The website group listed approvers are put into (a role of the store's setup) */
    public const APPROVERS_ROLE = 'store_approvers';

    /** The website group the people who price quotes are put into */
    public const PRICERS_ROLE = 'pricers';

    /** The website group that shows the Approvals menu item and gives nothing */
    public const MENU_ROLE = 'approvers';

    public function __construct(
        protected RecipientLists $lists,
        protected QuotePricerSettings $pricerSettings,
        protected SystemVariables $variables,
        protected WebsiteGroupSetup $groupSetup,
        protected HostAccounts $host,
        protected StoreDeciders $deciders,
        protected ApprovalHost $approvalHost
    ) {
    }

    /**
     * The website group a list puts its accounts into: the one chosen in the settings, else the one the
     * store's setup made - none when the settings chose "None".
     *
     * @param string $role store_approvers or pricers
     * @return int|string 0 for none
     */
    #[LegacyName('ConfigboxApprovalRecipients::getListGroupId')]
    public function getGroupId(string $role): int|string
    {
        if ($this->variables->get($this->groupSetup->getVariableName($role)) === '') {
            return 0;
        }

        $groupId = $this->groupSetup->getGroupId($role);

        // Without a group of their own the people who price quotes join the approvers
        return (!$groupId && $role === self::PRICERS_ROLE) ? $this->getGroupId(self::APPROVERS_ROLE) : $groupId;
    }

    /**
     * The kind of website group that takes the accounts a list names: the list's own, unless that group gives more
     * than being named does.
     *
     * @param string $role store_approvers or pricers
     */
    public function getKindForNamed(string $role): string
    {
        if (!\in_array($role, [self::APPROVERS_ROLE, self::PRICERS_ROLE], true)) {
            return $role;
        }

        $groupId = $this->getGroupId($role);
        $own = ($role === self::PRICERS_ROLE) ? [Permissions::QUOTES_PRICE] : [];

        return ($groupId && \array_diff($this->groupSetup->getPermissions($groupId), $own) !== []) ? self::MENU_ROLE : $role;
    }

    /**
     * @param string $role store_approvers or pricers
     * @return int|string 0 for none, and where the lists name users of the back office's own: they are in no website group
     */
    public function getGroupIdForNamed(string $role): int|string
    {
        if ($this->approvalHost->hasOwnBackOfficeUsers()) {
            return 0;
        }

        $kind = $this->getKindForNamed($role);
        $groupId = $this->getGroupId($kind);

        return ($kind !== $role && $groupId && $this->groupSetup->getPermissions($groupId) !== []) ? 0 : $groupId;
    }

    /**
     * Puts an account into the website group of a role, noting it as the store's doing. A Super User only
     * when a Super User does it.
     *
     * @return bool Whether it is in the group now
     */
    #[LegacyName('ConfigboxApprovalRecipients::placeInGroup')]
    public function place(int|string $accountId, string $role): bool
    {
        try {
            if (!$accountId || !$this->groupSetup->isAvailable()) {
                return false;
            }

            $groupId = $this->getGroupIdForNamed($role);

            if (!$groupId) {
                return false;
            }

            if ($this->host->isSuperUser($accountId)) {
                $actorId = $this->host->getSignedInId();

                if (!$actorId || !$this->host->isSuperUser($actorId)) {
                    return false;
                }
            }

            $placed = $this->groupSetup->addAutomatically($accountId, $groupId, $role);
            $this->deciders->forget();

            return $placed;
        } catch (Throwable $e) {
            KLog::log('Putting account ' . $accountId . ' into the website group of "' . $role . '" failed: ' . $e->getMessage(), 'error');

            return false;
        }
    }

    /**
     * Takes an account out of the website group of a role - only when the store had put it there, and it is
     * not still named for the other role whose group is the same one.
     *
     * @return bool Whether it was taken out
     */
    #[LegacyName('ConfigboxApprovalRecipients::releaseFromGroup')]
    public function release(int|string $accountId, string $role): bool
    {
        return !$this->approvalHost->hasOwnBackOfficeUsers() && $this->takeOut($accountId, $role);
    }

    /**
     * release() for an account of the website, on every host.
     */
    public function takeOut(int|string $accountId, string $role): bool
    {
        try {
            if (!$accountId || !$this->groupSetup->isAvailable()) {
                return false;
            }

            $released = false;

            // The group it would join today, and the list's own, which it may have joined before that had permissions
            foreach (\array_unique([$this->getGroupIdForNamed($role), $this->getGroupId($role)]) as $groupId) {
                if (!$groupId || !$this->groupSetup->isAutomatic($accountId, $groupId) || $this->isStillNeeded($accountId, (string) $groupId)) {
                    continue;
                }

                if (!$this->host->removeFromGroup($accountId, $groupId)) {
                    continue;
                }

                $this->groupSetup->forgetAutomatic($accountId, $groupId);
                $this->deciders->forget();
                KLog::log('Account ' . $accountId . ' left the website group of "' . $role . '": no list names it any more.', 'debug');
                $released = true;
            }

            return $released;
        } catch (Throwable $e) {
            KLog::log('Taking account ' . $accountId . ' out of the website group of "' . $role . '" failed: ' . $e->getMessage(), 'error');

            return false;
        }
    }

    /**
     * Whether an account belongs in a group for another reason: a list that uses it still names the account, or it
     * decides for a customer's company.
     */
    protected function isStillNeeded(int|string $accountId, string $groupId): bool
    {
        $namesWebsiteAccounts = !$this->approvalHost->hasOwnBackOfficeUsers();

        if ($namesWebsiteAccounts && $this->usesGroup(self::APPROVERS_ROLE, $groupId) && $this->lists->isListed($accountId)) {
            return true;
        }

        if ($namesWebsiteAccounts && $this->usesGroup(self::PRICERS_ROLE, $groupId) && \in_array((int) $accountId, $this->pricerSettings->getAccountIds(), true)) {
            return true;
        }

        return (string) $this->getGroupId(self::MENU_ROLE) === $groupId && $this->groupSetup->isCompanyApprover($accountId);
    }

    protected function usesGroup(string $role, string $groupId): bool
    {
        return \in_array($groupId, [(string) $this->getGroupId($role), (string) $this->getGroupIdForNamed($role)], true);
    }

    /**
     * After the website group was changed in the settings: everybody listed goes into the new one (the old
     * group keeps its members - the store does not know what else it is used for).
     *
     * @param string $role store_approvers or pricers
     */
    #[LegacyName('ConfigboxApprovalRecipients::placeAllInGroup')]
    public function placeAll(string $role): void
    {
        $accountIds = ($role === self::PRICERS_ROLE) ? $this->pricerSettings->getAccountIds() : $this->lists->getListedAccountIds();

        foreach ($accountIds as $accountId) {
            $this->place($accountId, $role);
        }
    }

    /**
     * Puts the accounts added to the approvers' lists into their website group and takes the ones no list
     * names any more out of it.
     *
     * @param list<string> $before RecipientLists::getListedAccountIds() before the change
     * @param list<string> $after The same after it
     */
    public function follow(array $before, array $after): void
    {
        foreach (\array_diff($after, $before) as $accountId) {
            $this->place($accountId, self::APPROVERS_ROLE);
        }

        foreach (\array_diff($before, $after) as $accountId) {
            $this->release($accountId, self::APPROVERS_ROLE);
        }
    }
}
