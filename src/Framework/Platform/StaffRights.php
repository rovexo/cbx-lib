<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * What the host's own roles let its accounts do in CBX, and those roles themselves. A role is a user group on
 * Joomla, a role on WordPress, an admin role on Magento. CBX keeps no second copy: it writes the rights into the
 * host's own storage and asks the host for them.
 *
 * A permission is a name of Rovexo\CbxCore\Access\Permissions (`quotes:view`). A role is known by the host's id.
 *
 * @phpstan-type RoleRight array{state: string, from: string}
 */
interface StaffRights
{
    /** A right the role was given itself */
    public const GIVEN = 'given';

    /** A right that comes from the role above it (`from` names it) */
    public const INHERITED = 'inherited';

    /** A right the host closes for the role, whatever another role gives (`from` names where) */
    public const DENIED = 'denied';

    /**
     * Whether an account has a permission through its roles. `manage` counts for `view`.
     */
    #[PlatformMethod('staffHoldsPermission')]
    public function holds(string $permission, int $accountId): bool;

    /**
     * Whether an account may do everything in the host.
     */
    #[PlatformMethod('getBackOfficeAccessLevel')]
    public function isFullAdministrator(int $accountId): bool;

    /**
     * Whether an account may open CBX in the back office.
     */
    #[PlatformMethod('isAuthorized')]
    public function mayOpenCbx(int $accountId): bool;

    /**
     * Whether the host keeps the rights of roles, so that listRoles() and saveRole() work.
     */
    #[PlatformMethod('listStaffRoles')]
    public function hasRoles(): bool;

    /**
     * Every role of the host.
     *
     * @return list<StaffRole>
     */
    #[PlatformMethod('listStaffRoles')]
    public function listRoles(): array;

    /**
     * Gives a role exactly these permissions. What it inherits and what the host denies stays.
     *
     * @param list<string> $permissions
     * @param string $fingerprint StaffRole::$fingerprint of the role as it was shown. When the role was changed in
     *                            the host since, nothing is saved
     * @return bool False when the role was changed in the meantime
     */
    #[PlatformMethod('saveStaffRole')]
    public function saveRole(int|string $roleId, array $permissions, string $fingerprint = ''): bool;

    /**
     * Makes a role that can sign in where it has to: to the back office and CBX, or to the website.
     *
     * @param string $place StaffRole::BACK_OFFICE or StaffRole::WEBSITE
     * @param bool $onlyOwnPartners Whether it is for regional sales managers
     * @return int|string The new role; 0 when the host refused
     */
    #[PlatformMethod('createStaffRole')]
    public function createRole(string $title, string $place, bool $onlyOwnPartners = false): int|string;

    /**
     * Whether the person of the request may change the rights of roles in the host.
     */
    #[PlatformMethod('mayEditStaffRoles')]
    public function mayEditRoles(): bool;

    /**
     * @return list<int> The accounts that are not blocked and have the permission, full administrators included
     */
    #[PlatformMethod('getAccountIdsWithPermission')]
    public function getAccountIdsWith(string $permission): array;

    /**
     * Gives a role another name in the host.
     *
     * @return bool False when the host did not take it
     */
    #[PlatformMethod('renameStaffRole')]
    public function renameRole(int|string $roleId, string $title): bool;

    /**
     * Everybody with a role that concerns CBX (StaffRole::concernsCbx()), full administrators and blocked accounts included.
     *
     * @return list<StaffPerson>
     */
    #[PlatformMethod('listStaffPeople')]
    public function listPeople(): array;

    /**
     * Any account of the host as a person of the staff, also one without a role yet.
     */
    #[PlatformMethod('getStaffPerson')]
    public function getPerson(int $accountId): ?StaffPerson;

    /**
     * Whether the person of the request may give other people roles in the host.
     */
    #[PlatformMethod('mayEditStaffPeople')]
    public function mayEditPeople(): bool;

    /**
     * Gives a person exactly these of the roles that concern CBX. Their other roles in the host stay, and so does
     * being a full administrator, which is neither given nor taken here.
     *
     * @param list<int|string> $roleIds
     * @param string $fingerprint StaffPerson::$fingerprint of the person as shown
     * @return bool False when the person's roles were changed in the host since; nothing is saved then
     * @throws \Rovexo\CbxCore\Framework\Errors\ValidationException With a text for the person at the screen, when the
     *         host cannot do it (a host with one role per person was given none or several)
     */
    #[PlatformMethod('setStaffRoles')]
    public function setRoles(int $accountId, array $roleIds, string $fingerprint = ''): bool;

    /**
     * Whether a person can have only one role in the host.
     */
    #[PlatformMethod('staffHaveOneRole')]
    public function hasOneRolePerPerson(): bool;

    /**
     * Makes one role with everything several have, the host's own rights included, for a host with one role per person.
     *
     * @param list<int|string> $roleIds
     * @return int|string The new role; 0 where people can have several
     */
    #[PlatformMethod('combineStaffRoles')]
    public function combineRoles(array $roleIds, string $title): int|string;

    /**
     * Whether the host wants the password of whoever changes roles or people.
     */
    #[PlatformMethod('staffRolesAskForPassword')]
    public function asksForPassword(): bool;

    /**
     * Whether it is the password of the person of the request.
     */
    #[PlatformMethod('confirmStaffPassword')]
    public function confirmPassword(string $password): bool;

    /**
     * Where the host's own screen changes a role; '' when the person of the request may not open it. For links on a
     * screen only: the address can be good for the session alone.
     */
    #[PlatformMethod('getStaffRoleUrl')]
    public function getRoleUrl(int|string $roleId): string;

    /**
     * Where the host's own screen changes an account; '' when the person of the request may not open it.
     */
    #[PlatformMethod('getStaffPersonUrl')]
    public function getPersonUrl(int $accountId): string;

    /**
     * Whether an account may add people to the host and give them roles. Asked for the person of the request, and later
     * for whoever sent an invitation.
     */
    #[PlatformMethod('mayAddStaffPeople')]
    public function mayAddPeople(int $accountId): bool;

    /**
     * @param bool $forBackOffice Where the host keeps the people of its back office apart: whether to look there
     * @return int The account with an e-mail address; 0 for none
     */
    #[PlatformMethod('findStaffAccount')]
    public function findAccount(string $email, bool $forBackOffice): int;

    /**
     * Makes an account that signs in with its address and the password given. It gets no role here, and the host sends
     * no e-mail.
     *
     * @param bool $forBackOffice As for findAccount()
     * @param int $knownId An account an earlier try made for the same person: it only gets the password then. 0 for none
     * @return int The account
     * @throws \Rovexo\CbxCore\Framework\Errors\ValidationException With what the host does not like, on the field
     *         `password` where it is about that
     */
    #[PlatformMethod('makeStaffAccount')]
    public function makeAccount(string $email, string $firstName, string $lastName, string $languageTag, string $password, bool $forBackOffice, int $knownId = 0): int;

    /**
     * Whether the account signs in to the website too, and not only to a back office of its own.
     */
    #[PlatformMethod('staffSignInToWebsite')]
    public function signsInToWebsite(int $accountId): bool;

    /**
     * The address of the back office, where people sign in to CBX.
     *
     * @param string $page A page of CBX in it, as the end of its address: "&controller=adminpermissions"; '' for its first page
     */
    #[PlatformMethod('getStaffBackOfficeUrl')]
    public function getBackOfficeUrl(string $page = ''): string;

    /**
     * Whether an account may change another one in the host: its password, whether it is blocked. No for a full
     * administrator's account, except for another full administrator.
     */
    #[PlatformMethod('mayChangeStaffAccount')]
    public function mayChangeAccount(int $accountId, int $otherAccountId): bool;

    /**
     * Gives the host's roles the rights that say what their people could do before there were single rights. Runs once,
     * at the update that brought them. A host that began with single rights has nothing to do.
     *
     * @param bool $managersDecideRequests Whether the store let its managers decide requests
     * @param bool $managersReleasePrices Whether the store let its managers release prices
     * @param bool $sellsWithCommerce Whether the store sells through Commerce
     * @return array<string, list<string>> A role's title => the rights it was given
     */
    #[PlatformMethod('convertStaffRights')]
    public function convertFromBefore(bool $managersDecideRequests, bool $managersReleasePrices, bool $sellsWithCommerce): array;
}
