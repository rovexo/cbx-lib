<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Standalone;

use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;

/**
 * The back office of a host nobody works in: every question about a person is answered with no.
 *
 * To begin with on a new host: extend it, write one method after another, and take the `extends` away when the last one
 * is written.
 */
class NoBackOfficeUsers implements BackOfficeUsers
{
    public function getBackOfficeUserId(): int
    {
        return 0;
    }

    public function getBackOfficeUsers(): array
    {
        return [];
    }

    public function getBackOfficeUserContact(int $backOfficeUserId): ?array
    {
        return null;
    }

    public function backOfficeUsersAreStorefrontAccounts(): bool
    {
        return true;
    }

    public function getBackOfficeAccessLevel(int $backOfficeUserId): string
    {
        return 'standard';
    }

    public function isAuthorized(string $task, ?int $userId = null, ?int $minGroupId = null): bool
    {
        return false;
    }

    public function canBackOfficeUser(string $capability, ?int $backOfficeUserId = null): bool
    {
        return false;
    }

    public function canPlatformUser(string $capability, ?int $platformUserId = null): bool
    {
        return $this->canBackOfficeUser($capability, $platformUserId);
    }

    public function getPlatformUsersWithCapability(string $capability): array
    {
        return [];
    }

    public function isCapabilityGrantedToAnyGroup(string $capability): ?bool
    {
        return null;
    }

    public function grantBackOfficeCapabilityToManagers(string $capability): array
    {
        return [];
    }

    public function seedCapability(string $capability, array $groupIds = []): array
    {
        return [];
    }

    public function platformUserIsSuperUser(int $platformUserId): bool
    {
        return false;
    }

    public function isPlatformBackOfficeUser(int $platformUserId): ?bool
    {
        return false;
    }

    public function userCanEditPlatformUsers(): bool
    {
        return false;
    }

    public function platformUserEditFormIsReachable(): bool
    {
        return false;
    }
}
