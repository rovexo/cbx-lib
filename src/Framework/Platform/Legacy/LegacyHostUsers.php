<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * The host's accounts as the platform object from before the interfaces gives them.
 */
class LegacyHostUsers implements HostUsers
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public function isLoggedIn(): bool
    {
        return $this->platform->bool('isLoggedIn');
    }

    public function getUserId(): int
    {
        // Joomla: NULL for a guest on some paths; standalone: FALSE
        return $this->platform->int('getUserId');
    }

    public function getUserName(?int $userId = null): string
    {
        // WordPress: NULL for an unknown account; standalone: FALSE
        return $this->platform->string('getUserName', $userId);
    }

    public function getUserFullName(?int $userId = null): string
    {
        return $this->platform->string('getUserFullName', $userId);
    }

    public function getUserProfile(?int $userId = null): ?array
    {
        $profile = $this->platform->arrayOrNull('getUserProfile', $userId);

        if ($profile === null) {
            return null;
        }

        $row = new Row($profile);

        return [
            'first_name' => $row->string('first_name'),
            'last_name' => $row->string('last_name'),
            'email' => $row->string('email'),
        ];
    }

    public function getUserPasswordEncoded(?int $userId = null): string
    {
        return $this->platform->string('getUserPasswordEncoded', $userId);
    }

    public function getUserIdByUsername(string $username): int
    {
        // WordPress: FALSE for nobody; Magento: NULL
        return $this->platform->int('getUserIdByUsername', $username);
    }

    public function getPlatformUserIdByEmail(string $email): int
    {
        return $this->platform->int('getPlatformUserIdByEmail', $email);
    }

    /**
     * @return bool Whether the platform class gives contacts at all: null is an unknown account then
     */
    public function givesContacts(): bool
    {
        return $this->platform->has('getPlatformUserContact');
    }

    public function getPlatformUserContact(int $platformUserId): ?array
    {
        $contact = $this->platform->arrayOrNull('getPlatformUserContact', $platformUserId);

        return ($contact !== null) ? LegacyPlatform::toRecord($contact) : null;
    }

    public function getPlatformUserDates(int $platformUserId): ?array
    {
        $dates = $this->platform->arrayOrNull('getPlatformUserDates', $platformUserId);

        if ($dates === null) {
            return null;
        }

        $row = new Row($dates);

        return [
            'registered' => $row->string('registered'),
            'lastVisit' => $row->string('lastVisit'),
            'lastVisitKnown' => $row->bool('lastVisitKnown'),
        ];
    }

    public function getUserLastSignIn(int $userId): string
    {
        return $this->platform->string('getUserLastSignIn', $userId);
    }

    public function searchPlatformUsers(string $term, int $limit = 30): array
    {
        return LegacyPlatform::toObjects($this->platform->array('searchPlatformUsers', $term, $limit));
    }

    public function listPlatformUserIds(): ?array
    {
        $ids = $this->platform->arrayOrNull('listPlatformUserIds');

        return ($ids !== null) ? LegacyPlatform::toInts($ids) : null;
    }

    public function getUserTimezoneName(?int $userId = null): string
    {
        return $this->platform->string('getUserTimezoneName', $userId);
    }

    public function getUserOwnTimezoneName(?int $userId = null): string
    {
        return $this->platform->string('getUserOwnTimezoneName', $userId);
    }

    public function setUserLanguage(int $userId, string $languageTag): ?bool
    {
        return $this->platform->boolOrNull('setUserLanguage', $userId, $languageTag);
    }

    public function authenticate(string $username, string $passwordClear, string $secretKey = ''): bool
    {
        return $this->platform->bool('authenticate', $username, $passwordClear, $secretKey);
    }

    public function authenticateAccount(int $platformUserId, string $passwordClear, string $secretKey = ''): ?bool
    {
        if (!$this->platform->has('authenticateAccount')) {
            return null;
        }

        return $this->platform->bool('authenticateAccount', $platformUserId, $passwordClear, $secretKey);
    }

    public function login(string $username, bool $remember = false): bool
    {
        // A host that answers nothing has not signed the account in: that is how every caller read it before
        // the interface (Joomla, WordPress and Magento answer yes or no, standalone always no)
        return $this->platform->bool('login', $username, $remember);
    }

    public function supportsRememberedLogin(): bool
    {
        return $this->platform->bool('supportsRememberedLogin');
    }

    public function logout(): bool
    {
        // Joomla, WordPress and Magento answer nothing
        return $this->platform->boolOrNull('logout') ?? true;
    }

    public function canActAsUser(): bool
    {
        return $this->platform->has('actAsUser');
    }

    public function actAsUser(int $userId): void
    {
        $this->platform->run('actAsUser', $userId);
    }

    public function registerUser(object $data, array $groupIds = []): ?object
    {
        // FALSE when the host refused
        return $this->platform->objectOrNull('registerUser', $data, $groupIds);
    }

    public function createPlatformUser(array $data, string $context): array
    {
        $answer = $this->platform->array('createPlatformUser', $data, $context);
        $result = new Row($answer);
        $ok = $result->bool('ok');
        $code = $result->string('code');

        if ($code === '' && !$ok) {
            // A refusal names its reason. A platform that answered nothing at all cannot make accounts
            $code = ($answer === []) ? 'not_supported' : 'refused_by_host';
        }

        return [
            'ok' => $ok,
            'platformUserId' => $result->int('platformUserId'),
            'username' => $result->string('username'),
            'passwordSetByHost' => $result->bool('passwordSetByHost'),
            'code' => ($code !== '') ? $code : null,
            'message' => $result->string('message'),
        ];
    }

    public function hostSetsPasswords(): bool
    {
        return $this->platform->bool('hostSetsPasswords');
    }

    public function signsInSilentAccounts(): bool
    {
        // Only a host that says no does not
        return $this->platform->boolOrNull('signsInSilentAccounts') ?? true;
    }

    public function ownsCustomerRegistration(): bool
    {
        return $this->platform->bool('ownsCustomerRegistration');
    }

    public function changeUserPassword(int $userId, string $passwordClear): bool
    {
        return $this->platform->bool('changeUserPassword', $userId, $passwordClear);
    }

    public function passwordsMatch(string $passwordClear, string $passwordEncrypted): bool
    {
        return $this->platform->bool('passwordsMatch', $passwordClear, $passwordEncrypted);
    }

    public function passwordMeetsStandards(string $password): bool
    {
        // A host without rules of its own takes every password
        return $this->platform->boolOrNull('passwordMeetsStandards', $password) ?? true;
    }

    public function getPasswordStandardsText(): string
    {
        return $this->platform->string('getPasswordStandardsText');
    }

    public function getHostPasswordRules(): ?array
    {
        $rules = $this->platform->arrayOrNull('getHostPasswordRules');

        if ($rules === null) {
            return null;
        }

        $typed = [];

        foreach (LegacyPlatform::toRecord($rules) as $name => $value) {
            $typed[$name] = LegacyPlatform::toInt($value);
        }

        return $typed;
    }

    public function clearPlatformSignInLock(int $platformUserId): void
    {
        $this->platform->run('clearPlatformSignInLock', $platformUserId);
    }

    public function removeOtherAccess(int $platformUserId): void
    {
        $this->platform->run('removeOtherAccess', $platformUserId);
    }

    public function getError(): string
    {
        return $this->platform->string('getError');
    }
}
