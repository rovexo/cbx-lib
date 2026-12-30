<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\HostGroups;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * The host's groups as the platform object from before the interfaces gives them.
 */
class LegacyHostGroups implements HostGroups, OptionalCapability
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    /**
     * Whether a platform has groups ConfigBox can set up: what decides if the container has HostGroups.
     */
    public static function isSupportedBy(LegacyPlatform $platform): bool
    {
        return $platform->bool('supportsPlatformGroupSetup');
    }

    public function listPlatformGroups(): array
    {
        return LegacyPlatform::toObjects($this->platform->array('listPlatformGroups'));
    }

    public function getPlatformGroupTitle(int|string $groupId): string
    {
        return $this->platform->string('getPlatformGroupTitle', $groupId);
    }

    public function findPlatformGroupForRole(string $role, array $titles): int|string
    {
        // Joomla: the id or 0; WordPress: the role's name or ''
        return LegacyPlatform::toGroupId($this->platform->call('findPlatformGroupForRole', $role, $titles));
    }

    public function createPlatformGroupForRole(string $role, string $title): int|string
    {
        return LegacyPlatform::toGroupId($this->platform->call('createPlatformGroupForRole', $role, $title));
    }

    public function hasSetupGroupParents(): bool
    {
        return $this->platform->has('findSetupGroupParent');
    }

    public function findSetupGroupParent(string $role): ?array
    {
        $parent = $this->platform->arrayOrNull('findSetupGroupParent', $role);

        if ($parent === null) {
            return null;
        }

        $row = new Row($parent);

        return ['id' => LegacyPlatform::toGroupId($row->raw('id')), 'title' => $row->string('title')];
    }

    public function getGroupIdForNewAccounts(): int|string
    {
        return LegacyPlatform::toGroupId($this->platform->call('getGroupIdForNewAccounts'));
    }

    public function getPlatformGroupIdsOfUser(int $platformUserId): array
    {
        $ids = [];

        foreach ($this->platform->array('getPlatformGroupIdsOfUser', $platformUserId) as $id) {
            $id = LegacyPlatform::toGroupId($id);

            if ($id !== 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public function getPlatformGroupMemberIds(int|string $groupId): ?array
    {
        $ids = $this->platform->arrayOrNull('getPlatformGroupMemberIds', $groupId);

        return ($ids !== null) ? LegacyPlatform::toInts($ids) : null;
    }

    public function isUserInPlatformGroup(int $platformUserId, int|string $groupId): bool
    {
        return $this->platform->bool('isUserInPlatformGroup', $platformUserId, $groupId);
    }

    public function addUserToPlatformGroup(int $platformUserId, int|string $groupId): bool
    {
        return $this->platform->bool('addUserToPlatformGroup', $platformUserId, $groupId);
    }

    public function removeUserFromPlatformGroup(int $platformUserId, int|string $groupId): bool
    {
        return $this->platform->bool('removeUserFromPlatformGroup', $platformUserId, $groupId);
    }

    public function grantSiteLogin(array $groupIds): array
    {
        return LegacyPlatform::toStrings($this->platform->array('grantSiteLogin', $groupIds));
    }

    public function hasAccessLevels(): bool
    {
        return $this->platform->has('ensurePlatformAccessLevel');
    }

    public function ensurePlatformAccessLevel(string $title, array $groupIds, int $knownLevelId = 0): ?int
    {
        if (!$this->platform->has('ensurePlatformAccessLevel')) {
            return null;
        }

        return $this->platform->int('ensurePlatformAccessLevel', $title, $groupIds, $knownLevelId);
    }

    public function getPlatformAccessLevelTitle(int $levelId): string
    {
        return $this->platform->string('getPlatformAccessLevelTitle', $levelId);
    }
}
