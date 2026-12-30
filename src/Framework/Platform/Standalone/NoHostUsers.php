<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Standalone;

use Rovexo\CbxCore\Framework\Platform\HostSettings;
use Rovexo\CbxCore\Framework\Platform\HostUsers;

/**
 * Accounts of a host that has none: nobody is signed in, nobody can sign in, and customers buy as guests.
 *
 * To begin with on a new host: extend it, write one method after another, and take the `extends` away when the last one
 * is written.
 */
class NoHostUsers implements HostUsers
{
    public function __construct(protected HostSettings $settings)
    {
    }

    public function isLoggedIn(): bool
    {
        return false;
    }

    public function getUserId(): int
    {
        return 0;
    }

    public function getUserName(?int $userId = null): string
    {
        return '';
    }

    public function getUserFullName(?int $userId = null): string
    {
        return '';
    }

    public function getUserProfile(?int $userId = null): ?array
    {
        return null;
    }

    public function getUserPasswordEncoded(?int $userId = null): string
    {
        return '';
    }

    public function getUserIdByUsername(string $username): int
    {
        return 0;
    }

    public function getPlatformUserIdByEmail(string $email): int
    {
        return 0;
    }

    public function getPlatformUserContact(int $platformUserId): ?array
    {
        return null;
    }

    public function getPlatformUserDates(int $platformUserId): ?array
    {
        return null;
    }

    public function getUserLastSignIn(int $userId): string
    {
        return '';
    }

    public function searchPlatformUsers(string $term, int $limit = 30): array
    {
        return [];
    }

    public function listPlatformUserIds(): ?array
    {
        return [];
    }

    public function getUserTimezoneName(?int $userId = null): string
    {
        return $this->settings->getSiteTimezoneName();
    }

    public function getUserOwnTimezoneName(?int $userId = null): string
    {
        return '';
    }

    public function setUserLanguage(int $userId, string $languageTag): ?bool
    {
        return null;
    }

    public function authenticate(string $username, string $passwordClear, string $secretKey = ''): bool
    {
        return false;
    }

    public function authenticateAccount(int $platformUserId, string $passwordClear, string $secretKey = ''): ?bool
    {
        return null;
    }

    public function login(string $username, bool $remember = false): bool
    {
        return false;
    }

    public function supportsRememberedLogin(): bool
    {
        return false;
    }

    public function logout(): bool
    {
        return true;
    }

    public function canActAsUser(): bool
    {
        return false;
    }

    public function actAsUser(int $userId): void
    {
    }

    public function registerUser(object $data, array $groupIds = []): ?object
    {
        return null;
    }

    public function createPlatformUser(array $data, string $context): array
    {
        return ['ok' => false, 'platformUserId' => 0, 'username' => '', 'passwordSetByHost' => false, 'code' => 'not_supported', 'message' => ''];
    }

    public function hostSetsPasswords(): bool
    {
        return false;
    }

    public function signsInSilentAccounts(): bool
    {
        return true;
    }

    public function ownsCustomerRegistration(): bool
    {
        return false;
    }

    public function changeUserPassword(int $userId, string $passwordClear): bool
    {
        return false;
    }

    public function passwordsMatch(string $passwordClear, string $passwordEncrypted): bool
    {
        return false;
    }

    public function passwordMeetsStandards(string $password): bool
    {
        return true;
    }

    public function getPasswordStandardsText(): string
    {
        return '';
    }

    public function getHostPasswordRules(): ?array
    {
        return null;
    }

    public function clearPlatformSignInLock(int $platformUserId): void
    {
    }

    public function removeOtherAccess(int $platformUserId): void
    {
    }

    public function getError(): string
    {
        return '';
    }
}
