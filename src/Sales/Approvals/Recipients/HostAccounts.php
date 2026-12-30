<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use KenedoPlatform;

/**
 * What the approvals ask the host about its accounts and its groups.
 *
 * The host answers through optional methods of its platform class: getPlatformUserContact(),
 * getPlatformUserIdByEmail(), getPlatformGroupMemberIds(), getPlatformUsersWithCapability(),
 * searchPlatformUsers(), getPlatformGroupIdsOfUser(), listPlatformGroups(). A host without one of them
 * simply offers nothing there: the question answers null (or 0) and the caller goes on without.
 *
 * An account id goes to the host as it came (a number, or a text where a list holds one). What the host
 * throws is thrown on: each caller decides what a failure means for it.
 *
 * It asks the platform class from before the interfaces, which has every one of these methods on the hosts
 * that have them. A store replaces this class with `CbxCustom\Sales\Approvals\Recipients\HostAccounts`.
 */
class HostAccounts
{
    /**
     * @return array<array-key, mixed>|null id, name, email, username, language, blocked; null for an unknown
     *                                      account and where the host cannot say
     */
    public function getContact(int|string $accountId): ?array
    {
        $platform = KenedoPlatform::p();

        if (!\method_exists($platform, 'getPlatformUserContact')) {
            return null;
        }

        $contact = $platform->getPlatformUserContact($accountId);

        return \is_array($contact) ? $contact : null;
    }

    /**
     * @return int|string The account with that address; 0 for none and where the host cannot look one up
     */
    public function findIdByEmail(string $email): int|string
    {
        $platform = KenedoPlatform::p();

        if (!\method_exists($platform, 'getPlatformUserIdByEmail')) {
            return 0;
        }

        $accountId = $platform->getPlatformUserIdByEmail($email);

        return (\is_int($accountId) || \is_string($accountId)) ? $accountId : 0;
    }

    /**
     * @return array<array-key, mixed>|null The group's members (ids); null where the host cannot say
     */
    public function getGroupMemberIds(int|string $groupId): ?array
    {
        $platform = KenedoPlatform::p();

        if (!\method_exists($platform, 'getPlatformGroupMemberIds')) {
            return null;
        }

        $ids = $platform->getPlatformGroupMemberIds($groupId);

        return ($ids === null) ? null : (array) $ids;
    }

    /**
     * @return array<array-key, mixed>|null The accounts that hold a capability (each with id, name, email);
     *                                      null where the host cannot list them
     */
    public function getWithCapability(string $capability): ?array
    {
        $platform = KenedoPlatform::p();

        if (!\method_exists($platform, 'getPlatformUsersWithCapability')) {
            return null;
        }

        return (array) $platform->getPlatformUsersWithCapability($capability);
    }

    /**
     * @param int|null $limit How many at most; null and 0 go to the host as they are (no limit of the caller's)
     * @return array<array-key, mixed>|null The accounts matching a term (each with id, name, email); null
     *                                      where the host cannot search its accounts
     */
    public function search(string $term, ?int $limit): ?array
    {
        $platform = KenedoPlatform::p();

        if (!\method_exists($platform, 'searchPlatformUsers')) {
            return null;
        }

        return (array) $platform->searchPlatformUsers($term, $limit);
    }

    /**
     * @return array<array-key, mixed>|null The ids of the groups an account is in; null where the host cannot
     *                                      say
     */
    public function getGroupIdsOf(int|string $accountId): ?array
    {
        $platform = KenedoPlatform::p();

        if (!\method_exists($platform, 'getPlatformGroupIdsOfUser')) {
            return null;
        }

        return (array) $platform->getPlatformGroupIdsOfUser($accountId);
    }

    /**
     * @return array<array-key, mixed>|null Every group of the site (each with id, title, depth); null where
     *                                      the host lists none
     */
    public function listGroups(): ?array
    {
        $platform = KenedoPlatform::p();

        if (!\method_exists($platform, 'listPlatformGroups')) {
            return null;
        }

        return (array) $platform->listPlatformGroups();
    }

    /**
     * @return string A group's title, '' for a group that is not there
     */
    public function getGroupTitle(int|string $groupId): string
    {
        $title = KenedoPlatform::p()->getPlatformGroupTitle($groupId);

        return \is_scalar($title) ? (string) $title : '';
    }

    /**
     * @return bool Whether the account holds every permission of the host. Every host reads the id as a whole
     *              number here, so a text that is none asks about account 0: nobody
     */
    public function isSuperUser(int|string $accountId): bool
    {
        return (bool) KenedoPlatform::p()->platformUserIsSuperUser((int) $accountId);
    }

    /**
     * @return int|string The account signed in to this request; 0 for nobody
     */
    public function getSignedInId(): int|string
    {
        $accountId = KenedoPlatform::p()->getUserId();

        return (\is_int($accountId) || \is_string($accountId)) ? $accountId : 0;
    }

    /**
     * @return bool Whether the account was taken out of the group
     */
    public function removeFromGroup(int|string $accountId, int|string $groupId): bool
    {
        return (bool) KenedoPlatform::p()->removeUserFromPlatformGroup($accountId, $groupId);
    }

    /**
     * @return string The time zone the account chose for itself, '' for none - and for an id that is no number:
     *                the hosts take a whole number here, and the id is the one the host itself gave its account
     */
    public function getOwnTimeZone(int|string $accountId): string
    {
        if (!\is_numeric($accountId)) {
            return '';
        }

        $zone = KenedoPlatform::p()->getUserOwnTimezoneName((int) $accountId);

        return \is_scalar($zone) ? (string) $zone : '';
    }
}
