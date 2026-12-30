<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Standalone;

use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;

/**
 * The roles of a host that has none: nobody holds a permission.
 *
 * To begin with on a new host: extend it, write one method after another, and take the `extends` away when the last one
 * is written.
 */
class NoStaffRights implements StaffRights
{
    public function holds(string $permission, int $accountId): bool
    {
        return false;
    }

    public function isFullAdministrator(int $accountId): bool
    {
        return false;
    }

    public function mayOpenCbx(int $accountId): bool
    {
        return false;
    }

    public function hasRoles(): bool
    {
        return false;
    }

    public function listRoles(): array
    {
        return [];
    }

    public function saveRole(int|string $roleId, array $permissions, string $fingerprint = ''): bool
    {
        return false;
    }

    public function createRole(string $title, string $place, bool $onlyOwnPartners = false): int|string
    {
        return 0;
    }

    public function mayEditRoles(): bool
    {
        return false;
    }

    public function getAccountIdsWith(string $permission): array
    {
        return [];
    }

    public function renameRole(int|string $roleId, string $title): bool
    {
        return false;
    }

    public function listPeople(): array
    {
        return [];
    }

    public function getPerson(int $accountId): ?StaffPerson
    {
        return null;
    }

    public function mayEditPeople(): bool
    {
        return false;
    }

    public function setRoles(int $accountId, array $roleIds, string $fingerprint = ''): bool
    {
        return false;
    }

    public function hasOneRolePerPerson(): bool
    {
        return false;
    }

    public function combineRoles(array $roleIds, string $title): int|string
    {
        return 0;
    }

    public function asksForPassword(): bool
    {
        return false;
    }

    public function confirmPassword(string $password): bool
    {
        return false;
    }

    public function getRoleUrl(int|string $roleId): string
    {
        return '';
    }

    public function getPersonUrl(int $accountId): string
    {
        return '';
    }

    public function mayAddPeople(int $accountId): bool
    {
        return false;
    }

    public function findAccount(string $email, bool $forBackOffice): int
    {
        return 0;
    }

    public function makeAccount(string $email, string $firstName, string $lastName, string $languageTag, string $password, bool $forBackOffice, int $knownId = 0): int
    {
        return 0;
    }

    public function signsInToWebsite(int $accountId): bool
    {
        return false;
    }

    public function getBackOfficeUrl(string $page = ''): string
    {
        return '';
    }

    public function mayChangeAccount(int $accountId, int $otherAccountId): bool
    {
        return false;
    }

    public function convertFromBefore(bool $managersDecideRequests, bool $managersReleasePrices, bool $sellsWithCommerce): array
    {
        return [];
    }
}
