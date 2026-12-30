<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The host's groups of accounts (Joomla's user groups, WordPress's roles), which ConfigBox sets up for
 * the store's kinds of account and puts accounts into.
 *
 * Only on a host that has such groups: ask the container whether it has this interface.
 *
 * A group is known by the host's own id: a number on Joomla, a role's name on WordPress. 0 means no group.
 */
interface HostGroups
{
    /**
     * Every group, for a choice in the back office.
     *
     * @return list<object> In the host's order; each: id, title, depth (0 = top level), backOffice (whether
     *         its members may administer the site or sign in to its back office)
     */
    #[PlatformMethod('listPlatformGroups')]
    public function listPlatformGroups(): array;

    /**
     * @return string '' when the group is not there (any more)
     */
    #[PlatformMethod('getPlatformGroupTitle')]
    public function getPlatformGroupTitle(int|string $groupId): string;

    /**
     * The group for one kind of account, found by what it does or by one of its titles.
     *
     * @param string $role customers | partners | managers | staff ...
     * @param list<string> $titles Titles a group for the role may carry
     * @return int|string 0 when there is none
     */
    #[PlatformMethod('findPlatformGroupForRole')]
    public function findPlatformGroupForRole(string $role, array $titles): int|string;

    /**
     * Makes the group for one kind of account, with what that kind needs.
     *
     * @return int|string The new group; 0 when the host refused
     */
    #[PlatformMethod('createPlatformGroupForRole')]
    public function createPlatformGroupForRole(string $role, string $title): int|string;

    /**
     * Whether the groups of the setup belong under a group of the host's (Joomla's tree of groups).
     */
    #[PlatformMethod('findSetupGroupParent')]
    public function hasSetupGroupParents(): bool;

    /**
     * The group a group of the setup belongs under.
     *
     * @return array{id: int|string, title: string}|null null when there is no such group, or the host's
     *         groups have no parents (hasSetupGroupParents())
     */
    #[PlatformMethod('findSetupGroupParent')]
    public function findSetupGroupParent(string $role): ?array;

    /**
     * @return int|string The group a new account gets from the host; 0 where the host names none
     */
    #[PlatformMethod('getGroupIdForNewAccounts')]
    public function getGroupIdForNewAccounts(): int|string;

    /**
     * @return list<int|string> The groups an account is in; empty for an unknown account
     */
    #[PlatformMethod('getPlatformGroupIdsOfUser')]
    public function getPlatformGroupIdsOfUser(int $platformUserId): array;

    /**
     * @return list<int>|null The accounts in a group; null where the host cannot list them
     */
    #[PlatformMethod('getPlatformGroupMemberIds')]
    public function getPlatformGroupMemberIds(int|string $groupId): ?array;

    #[PlatformMethod('isUserInPlatformGroup')]
    public function isUserInPlatformGroup(int $platformUserId, int|string $groupId): bool;

    /**
     * Adds an account to a group; its other groups stay.
     *
     * @return bool Whether the account is in the group now
     */
    #[PlatformMethod('addUserToPlatformGroup')]
    public function addUserToPlatformGroup(int $platformUserId, int|string $groupId): bool;

    /**
     * Takes an account out of a group; its other groups stay. The caller makes sure it is not the
     * account's last group.
     *
     * @return bool Whether the account is out of the group now
     */
    #[PlatformMethod('removeUserFromPlatformGroup')]
    public function removeUserFromPlatformGroup(int $platformUserId, int|string $groupId): bool;

    /**
     * Lets groups sign in on the website, where back-office groups may not by themselves.
     *
     * @param list<int|string> $groupIds
     * @return list<string> Titles of the groups that got it; empty where the host has no such step
     */
    #[PlatformMethod('grantSiteLogin')]
    public function grantSiteLogin(array $groupIds): array;

    /**
     * Whether the host has access levels, which say who sees a menu item (Joomla).
     */
    #[PlatformMethod('ensurePlatformAccessLevel')]
    public function hasAccessLevels(): bool;

    /**
     * Makes sure an access level of that title exists and holds these groups (Joomla's viewing levels).
     *
     * @param list<int|string> $groupIds
     * @param int $knownLevelId The level the setup made before, 0 for none
     * @return int|null The level's id, 0 when it could not be made; null where the host has no access levels
     */
    #[PlatformMethod('ensurePlatformAccessLevel')]
    public function ensurePlatformAccessLevel(string $title, array $groupIds, int $knownLevelId = 0): ?int;

    /**
     * @return string '' when the level is not there, or the host has no access levels
     */
    #[PlatformMethod('getPlatformAccessLevelTitle')]
    public function getPlatformAccessLevelTitle(int $levelId): string;
}
