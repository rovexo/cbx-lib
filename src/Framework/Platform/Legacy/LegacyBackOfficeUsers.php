<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * The back office's users as the platform object from before the interfaces gives them.
 */
class LegacyBackOfficeUsers implements BackOfficeUsers
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public function getBackOfficeUserId(): int
    {
        return $this->platform->int('getBackOfficeUserId');
    }

    public function getBackOfficeUsers(): array
    {
        return LegacyPlatform::toObjects($this->platform->array('getBackOfficeUsers'));
    }

    public function getBackOfficeUserContact(int $backOfficeUserId): ?array
    {
        $contact = $this->platform->arrayOrNull('getBackOfficeUserContact', $backOfficeUserId);

        return ($contact !== null) ? LegacyPlatform::toRecord($contact) : null;
    }

    public function backOfficeUsersAreStorefrontAccounts(): bool
    {
        // Only a host that has the question and says no keeps two lists. A host that has it and answers nothing says
        // no, as the code from before the interfaces took it
        return !$this->platform->has('backOfficeUsersAreStorefrontAccounts') || $this->platform->bool('backOfficeUsersAreStorefrontAccounts');
    }

    public function getBackOfficeAccessLevel(int $backOfficeUserId): string
    {
        $level = $this->platform->string('getBackOfficeAccessLevel', $backOfficeUserId);

        // A platform that has not made the three levels answers nothing: what the host's permissions give then,
        // never the highest level
        return ($level !== '') ? $level : 'standard';
    }

    public function isAuthorized(string $task, ?int $userId = null, ?int $minGroupId = null): bool
    {
        return $this->platform->bool('isAuthorized', $task, $userId, $minGroupId);
    }

    public function canBackOfficeUser(string $capability, ?int $backOfficeUserId = null): bool
    {
        return $this->platform->bool('canBackOfficeUser', $capability, $backOfficeUserId);
    }

    public function canPlatformUser(string $capability, ?int $platformUserId = null): bool
    {
        if (!$this->platform->has('canPlatformUser')) {
            return $this->canBackOfficeUser($capability, $platformUserId);
        }

        return $this->platform->bool('canPlatformUser', $capability, $platformUserId);
    }

    public function getPlatformUsersWithCapability(string $capability): array
    {
        return LegacyPlatform::toObjects($this->platform->array('getPlatformUsersWithCapability', $capability));
    }

    public function isCapabilityGrantedToAnyGroup(string $capability): ?bool
    {
        return $this->platform->boolOrNull('isCapabilityGrantedToAnyGroup', $capability);
    }

    public function grantBackOfficeCapabilityToManagers(string $capability): array
    {
        return LegacyPlatform::toStrings($this->platform->array('grantBackOfficeCapabilityToManagers', $capability));
    }

    public function seedCapability(string $capability, array $groupIds = []): array
    {
        return LegacyPlatform::toStrings($this->platform->array('seedCapability', $capability, $groupIds));
    }

    public function platformUserIsSuperUser(int $platformUserId): bool
    {
        return $this->platform->bool('platformUserIsSuperUser', $platformUserId);
    }

    public function isPlatformBackOfficeUser(int $platformUserId): ?bool
    {
        // "Cannot say" (null) is a host without the question, nothing else. A host that has it and answers nothing says
        // no: read as "cannot say", it would let an account into the back office that the old code kept out.
        // WordPress answers 0 for the account 0
        return $this->platform->has('isPlatformBackOfficeUser') ? $this->platform->bool('isPlatformBackOfficeUser', $platformUserId) : null;
    }

    public function userCanEditPlatformUsers(): bool
    {
        return $this->platform->bool('userCanEditPlatformUsers');
    }

    public function platformUserEditFormIsReachable(): bool
    {
        return $this->platform->bool('platformUserEditFormIsReachable');
    }
}
