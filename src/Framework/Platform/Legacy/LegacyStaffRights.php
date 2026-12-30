<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;

/**
 * What the host's roles let its accounts do, as the platform object from before the interfaces says.
 *
 * A PLATFORM WITHOUT THE RIGHTS OF ROLES (it has no staffHoldsPermission() yet) is asked for the permissions it
 * does have: whoever may open CBX has the everyday areas, the settings and the decisions follow the permission of
 * that name, and connections, system, PHP code and personal data are the full administrators'.
 */
class LegacyStaffRights implements StaffRights
{
    /** The permission a host without the rights of roles has for ours */
    protected const HOST_CAPABILITIES = [
        'settings:view' => 'settings',
        'settings:manage' => 'settings',
        'customers:approve' => 'approvals',
        'orders:approve' => 'approvals',
        'quotes:price' => 'price_quotes',
    ];

    /** The areas whoever may open CBX has on such a host */
    protected const EVERYDAY_AREAS = ['catalog', 'materials', 'quotes', 'orders', 'payments', 'customers', 'conversations'];

    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public function holds(string $permission, int $accountId): bool
    {
        if ($this->platform->has('staffHoldsPermission')) {
            return $this->platform->bool('staffHoldsPermission', $permission, $accountId);
        }

        $capability = self::HOST_CAPABILITIES[$permission] ?? '';

        if ($capability !== '') {
            return $this->platform->bool($this->platform->has('canPlatformUser') ? 'canPlatformUser' : 'canBackOfficeUser', $capability, $accountId);
        }

        [$area, $level] = \explode(':', $permission . ':');

        return \in_array($area, self::EVERYDAY_AREAS, true) && \in_array($level, ['view', 'manage'], true) && $this->mayOpenCbx($accountId);
    }

    public function isFullAdministrator(int $accountId): bool
    {
        return $this->platform->string('getBackOfficeAccessLevel', $accountId) === 'full';
    }

    public function mayOpenCbx(int $accountId): bool
    {
        return $this->platform->bool('isAuthorized', 'com_configbox.core.manage', $accountId, 20);
    }

    public function hasRoles(): bool
    {
        return $this->platform->has('listStaffRoles');
    }

    public function listRoles(): array
    {
        $roles = [];

        foreach (LegacyPlatform::toObjects($this->platform->array('listStaffRoles')) as $role) {
            $row = new Row(\get_object_vars($role));
            $rights = [];

            foreach ((array) $row->raw('rights') as $permission => $right) {
                $right = new Row(\is_array($right) ? $right : []);
                $rights[(string) $permission] = ['state' => $right->string('state'), 'from' => $right->string('from')];
            }

            $roles[] = new StaffRole(
                LegacyPlatform::toGroupId($row->raw('id')),
                $row->string('title'),
                $row->int('depth'),
                $rights,
                (bool) $row->raw('isFull'),
                (bool) $row->raw('opensCbx'),
                (bool) $row->raw('signsInOnWebsite'),
                (bool) $row->raw('onlyOwnPartners'),
                $row->int('people'),
                $row->string('fingerprint')
            );
        }

        return $roles;
    }

    public function saveRole(int|string $roleId, array $permissions, string $fingerprint = ''): bool
    {
        return $this->platform->bool('saveStaffRole', $roleId, $permissions, $fingerprint);
    }

    public function createRole(string $title, string $place, bool $onlyOwnPartners = false): int|string
    {
        return LegacyPlatform::toGroupId($this->platform->call('createStaffRole', $title, $place, $onlyOwnPartners));
    }

    public function mayEditRoles(): bool
    {
        return $this->platform->bool('mayEditStaffRoles');
    }

    public function getAccountIdsWith(string $permission): array
    {
        return LegacyPlatform::toInts($this->platform->array('getAccountIdsWithPermission', $permission));
    }

    public function renameRole(int|string $roleId, string $title): bool
    {
        return $this->platform->bool('renameStaffRole', $roleId, $title);
    }

    public function listPeople(): array
    {
        return \array_map($this->toPerson(...), LegacyPlatform::toObjects($this->platform->array('listStaffPeople')));
    }

    public function getPerson(int $accountId): ?StaffPerson
    {
        $person = $this->platform->has('getStaffPerson') ? $this->platform->call('getStaffPerson', $accountId) : null;

        return \is_object($person) ? $this->toPerson($person) : null;
    }

    public function mayEditPeople(): bool
    {
        return $this->platform->bool('mayEditStaffPeople');
    }

    public function setRoles(int $accountId, array $roleIds, string $fingerprint = ''): bool
    {
        return $this->platform->bool('setStaffRoles', $accountId, $roleIds, $fingerprint);
    }

    public function hasOneRolePerPerson(): bool
    {
        return $this->platform->bool('staffHaveOneRole');
    }

    public function combineRoles(array $roleIds, string $title): int|string
    {
        return $this->platform->has('combineStaffRoles') ? LegacyPlatform::toGroupId($this->platform->call('combineStaffRoles', $roleIds, $title)) : 0;
    }

    public function asksForPassword(): bool
    {
        return $this->platform->bool('staffRolesAskForPassword');
    }

    public function confirmPassword(string $password): bool
    {
        return $this->platform->bool('confirmStaffPassword', $password);
    }

    public function getRoleUrl(int|string $roleId): string
    {
        return $this->platform->string('getStaffRoleUrl', $roleId);
    }

    public function getPersonUrl(int $accountId): string
    {
        return $this->platform->string('getStaffPersonUrl', $accountId);
    }

    public function mayAddPeople(int $accountId): bool
    {
        return $this->platform->bool('mayAddStaffPeople', $accountId);
    }

    public function findAccount(string $email, bool $forBackOffice): int
    {
        return $this->platform->int('findStaffAccount', $email, $forBackOffice);
    }

    public function makeAccount(string $email, string $firstName, string $lastName, string $languageTag, string $password, bool $forBackOffice, int $knownId = 0): int
    {
        return $this->platform->int('makeStaffAccount', $email, $firstName, $lastName, $languageTag, $password, $forBackOffice, $knownId);
    }

    public function signsInToWebsite(int $accountId): bool
    {
        return $this->platform->bool('staffSignInToWebsite', $accountId);
    }

    public function getBackOfficeUrl(string $page = ''): string
    {
        return $this->platform->string('getStaffBackOfficeUrl', $page);
    }

    public function mayChangeAccount(int $accountId, int $otherAccountId): bool
    {
        return $this->platform->bool('mayChangeStaffAccount', $accountId, $otherAccountId);
    }

    protected function toPerson(object $person): StaffPerson
    {
        $row = new Row(\get_object_vars($person));

        return new StaffPerson(
            $row->int('id'),
            $row->string('name'),
            $row->string('username'),
            $row->string('email'),
            \array_map(LegacyPlatform::toGroupId(...), \array_values((array) $row->raw('roleIds'))),
            (bool) $row->raw('isBlocked'),
            (bool) $row->raw('isFull'),
            $row->string('lastVisit'),
            $row->string('fingerprint')
        );
    }

    public function convertFromBefore(bool $managersDecideRequests, bool $managersReleasePrices, bool $sellsWithCommerce): array
    {
        $given = [];

        foreach ($this->platform->array('convertStaffRights', $managersDecideRequests, $managersReleasePrices, $sellsWithCommerce) as $title => $permissions) {
            $given[(string) $title] = LegacyPlatform::toStrings((array) $permissions);
        }

        return $given;
    }
}
