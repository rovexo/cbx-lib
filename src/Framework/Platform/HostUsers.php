<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The host's accounts: who is signed in, signing in and out, names, new accounts and passwords.
 *
 * An account is known by the host's own id, a whole number; 0 means nobody. These are the accounts
 * of the storefront. Where the host keeps the people of its back office apart (Magento), they are
 * asked for through BackOfficeUsers.
 */
interface HostUsers
{
    #[PlatformMethod('isLoggedIn')]
    public function isLoggedIn(): bool;

    /**
     * @return int The id of the account that is signed in; 0 for nobody
     */
    #[PlatformMethod('getUserId')]
    public function getUserId(): int;

    /**
     * @param int|null $userId null for the account that is signed in
     * @return string The name the account signs in with; '' for nobody or an unknown account
     */
    #[PlatformMethod('getUserName')]
    public function getUserName(?int $userId = null): string;

    /**
     * @param int|null $userId null for the account that is signed in
     * @return string The person's name as the host shows it; '' for nobody or an unknown account
     */
    #[PlatformMethod('getUserFullName')]
    public function getUserFullName(?int $userId = null): string;

    /**
     * First and last name as the host keeps them, where it keeps them apart.
     *
     * @param int|null $userId null for the account that is signed in
     * @return array{first_name: string, last_name: string, email: string}|null null where the host keeps one
     *         name only (ask getUserFullName() then)
     */
    #[PlatformMethod('getUserProfile')]
    public function getUserProfile(?int $userId = null): ?array;

    /**
     * @param int|null $userId null for the account that is signed in
     * @return string The password as the host stores it (hashed); '' for nobody or an unknown account
     */
    #[PlatformMethod('getUserPasswordEncoded')]
    public function getUserPasswordEncoded(?int $userId = null): string;

    /**
     * @return int 0 when no account signs in with that name
     */
    #[PlatformMethod('getUserIdByUsername')]
    public function getUserIdByUsername(string $username): int;

    /**
     * @return int 0 when no account has that address, or the host cannot look accounts up by address
     */
    #[PlatformMethod('getPlatformUserIdByEmail')]
    public function getPlatformUserIdByEmail(string $email): int;

    /**
     * @return array<string, mixed>|null id, name, email, username, language ('' for the site's), blocked;
     *         null for an unknown account or a host that gives no contact
     */
    #[PlatformMethod('getPlatformUserContact')]
    public function getPlatformUserContact(int $platformUserId): ?array;

    /**
     * When an account was made and when it last signed in.
     *
     * @return array{registered: string, lastVisit: string, lastVisitKnown: bool}|null UTC 'Y-m-d H:i:s', ''
     *         where the host does not know; lastVisitKnown true: an empty lastVisit means never. null for
     *         an unknown account or a host that keeps no dates.
     */
    #[PlatformMethod('getPlatformUserDates')]
    public function getPlatformUserDates(int $platformUserId): ?array;

    /**
     * @return string UTC 'Y-m-d H:i:s'; '' when the account never signed in or the host does not keep it
     */
    #[PlatformMethod('getUserLastSignIn')]
    public function getUserLastSignIn(int $userId): string;

    /**
     * The accounts that are not blocked and whose name, sign-in name or address contains a term.
     *
     * @param string $term '' for the first ones by name
     * @return list<object> Each with id, name, email - by name. Empty where the host cannot search.
     */
    #[PlatformMethod('searchPlatformUsers')]
    public function searchPlatformUsers(string $term, int $limit = 30): array;

    /**
     * @return list<int>|null The ids of all accounts; null where the host cannot list them
     */
    #[PlatformMethod('listPlatformUserIds')]
    public function listPlatformUserIds(): ?array;

    /**
     * The zone to show an account times in: its own, else the site's.
     *
     * @param int|null $userId null for the account that is signed in
     * @return string An IANA zone name (Europe/Vienna)
     */
    #[PlatformMethod('getUserTimezoneName')]
    public function getUserTimezoneName(?int $userId = null): string;

    /**
     * The zone the person chose in the host's own account settings, and only that.
     *
     * @param int|null $userId null for the account that is signed in
     * @return string An IANA zone name; '' when they chose none
     */
    #[PlatformMethod('getUserOwnTimezoneName')]
    public function getUserOwnTimezoneName(?int $userId = null): string;

    /**
     * Sets the language an account sees the site in, where the host keeps one per account.
     *
     * @param string $languageTag de-DE
     * @return bool|null true: changed; false: it was that one already; null: the host keeps no language
     *         per account, or none for that language
     */
    #[PlatformMethod('setUserLanguage')]
    public function setUserLanguage(int $userId, string $languageTag): ?bool;

    /**
     * Checks a sign-in name (or an e-mail address) and a password. Signs nobody in.
     *
     * @param string $secretKey A code of the second sign-in step, where the host checks it along
     */
    #[PlatformMethod('authenticate')]
    public function authenticate(string $username, string $passwordClear, string $secretKey = ''): bool;

    /**
     * Checks the password of one account, known by its id.
     *
     * @return bool|null null where the host checks by sign-in name only (ask authenticate() then)
     */
    #[PlatformMethod('authenticateAccount')]
    public function authenticateAccount(int $platformUserId, string $passwordClear, string $secretKey = ''): ?bool;

    /**
     * Signs an account in, without asking for its password.
     *
     * @param bool $remember Keep the person signed in on this device, where the host can (supportsRememberedLogin())
     * @return bool Whether the account is signed in now. A host that answers nothing has not signed it in
     */
    #[PlatformMethod('login')]
    public function login(string $username, bool $remember = false): bool;

    /**
     * Whether login() can keep somebody signed in on their device.
     */
    #[PlatformMethod('supportsRememberedLogin')]
    public function supportsRememberedLogin(): bool;

    /**
     * Signs the visitor out.
     *
     * @return bool False only when the host says it failed
     */
    #[PlatformMethod('logout')]
    public function logout(): bool;

    /**
     * Whether the rest of a request can work as an account that is not signed in (actAsUser()).
     */
    #[PlatformMethod('actAsUser')]
    public function canActAsUser(): bool;

    /**
     * Lets the rest of this request work as an account that is not signed in here. Nothing reaches the
     * session. The caller has checked that the request may do it. Does nothing where canActAsUser() is false.
     *
     * @param int $userId 0 for whoever is signed in
     */
    #[PlatformMethod('actAsUser')]
    public function actAsUser(int $userId): void;

    /**
     * Makes an account with a password the caller chose (ConfigBox's own registration).
     *
     * @param object $data email, name, username, password, password2
     * @param list<int|string> $groupIds The host's groups to put it in; empty for the host's default
     * @return object|null The host's user (id, name, username ...); null when the host refused
     */
    #[PlatformMethod('registerUser')]
    public function registerUser(object $data, array $groupIds = []): ?object;

    /**
     * Makes an account for a person ConfigBox is about to know, without a password: the host or the
     * caller sends the way in. Never attaches to an existing account, signs nobody in, never throws.
     *
     * @param array<string, mixed> $data email (required), firstname, lastname, locale, groupIds, storeId,
     *                                   sendHostMail (false asks the host to send no mail of its own)
     * @param string $context partner_request | company_request | agent_access_request | partner_customer | invitation
     * @return array{ok: bool, platformUserId: int, username: string, passwordSetByHost: bool, code: ?string, message: string}
     *         code on refusal: email_taken (platformUserId is that account) | email_invalid | refused_by_host | not_supported
     */
    #[PlatformMethod('createPlatformUser')]
    public function createPlatformUser(array $data, string $context): array;

    /**
     * Whether the host sends its own "choose your password" mail for an account made for somebody else.
     */
    #[PlatformMethod('hostSetsPasswords')]
    public function hostSetsPasswords(): bool;

    /**
     * Whether an account made on the way to a quote request or an order is signed in right away.
     */
    #[PlatformMethod('signsInSilentAccounts')]
    public function signsInSilentAccounts(): bool;

    /**
     * Whether accounts are opened on the host's own form and not on ConfigBox's registration page.
     */
    #[PlatformMethod('ownsCustomerRegistration')]
    public function ownsCustomerRegistration(): bool;

    #[PlatformMethod('changeUserPassword')]
    public function changeUserPassword(int $userId, string $passwordClear): bool;

    /**
     * @param string $passwordEncrypted As getUserPasswordEncoded() gives it
     */
    #[PlatformMethod('passwordsMatch')]
    public function passwordsMatch(string $passwordClear, string $passwordEncrypted): bool;

    /**
     * Whether a password is good enough for the host.
     */
    #[PlatformMethod('passwordMeetsStandards')]
    public function passwordMeetsStandards(string $password): bool;

    /**
     * @return string What the host asks of a password, as a sentence for the person
     */
    #[PlatformMethod('getPasswordStandardsText')]
    public function getPasswordStandardsText(): string;

    /**
     * What the host itself asks of a password, in numbers.
     *
     * @return array<string, int>|null minLength, minDigits, minSymbols, minUppercase, minLowercase; null
     *         where the host has no rules of its own
     */
    #[PlatformMethod('getHostPasswordRules')]
    public function getHostPasswordRules(): ?array;

    /**
     * Lifts the lock the host put on an account after wrong passwords, where it has one.
     */
    #[PlatformMethod('clearPlatformSignInLock')]
    public function clearPlatformSignInLock(int $platformUserId): void;

    /**
     * Takes away every other way into an account than its password, where the host has such
     * (WordPress: application passwords).
     */
    #[PlatformMethod('removeOtherAccess')]
    public function removeOtherAccess(int $platformUserId): void;

    /**
     * @return string What the host said about the last thing it refused (a registration); '' for nothing
     */
    #[PlatformMethod('getError')]
    public function getError(): string;
}
