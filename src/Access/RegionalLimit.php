<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerIdentity;

/**
 * What a regional sales manager can be allowed at most, whatever other roles they have: they work for their own
 * sales partners. Which records are theirs is decided by the regional scope (ManagerScope\TaskGate); this is
 * about the kinds of things. On a host with roles their role says which of these they have; elsewhere the store's two
 * settings do (DECISION_SETTINGS).
 */
class RegionalLimit
{
    public const PERMISSIONS = [
        'customers:manage', 'quotes:manage', 'orders:manage',
        Permissions::CUSTOMERS_APPROVE, Permissions::ORDERS_APPROVE, Permissions::QUOTES_PRICE,
    ];

    /** Decisions that are theirs unless the store said no, on a host without roles */
    public const DECISION_SETTINGS = [
        Permissions::CUSTOMERS_APPROVE => 'manager_may_requests',
        Permissions::ORDERS_APPROVE => 'manager_may_requests',
        Permissions::QUOTES_PRICE => 'manager_may_release_prices',
    ];

    /** @var array<int, bool> */
    protected array $regional = [];

    public function __construct(
        protected BackOfficeUsers $backOfficeUsers,
        protected ManagerIdentity $managerIdentity,
        protected StaffRights $staffRights,
        protected CommerceSettings $settings,
    ) {
    }

    /**
     * Whether an account only works for sales partners of its own: its role says so, or it is linked to a regional
     * sales manager. Never a full administrator.
     */
    public function appliesTo(int $accountId): bool
    {
        if ($accountId === 0) {
            return false;
        }

        return $this->regional[$accountId] ??= $this->findOut($accountId);
    }

    public function allows(string $permission): bool
    {
        if (!(new PermissionSet(static::PERMISSIONS))->covers($permission)) {
            return false;
        }

        $setting = static::DECISION_SETTINGS[$permission] ?? '';

        return $setting === '' || $this->staffRights->hasRoles() || $this->settings->get($setting, '1') !== '0';
    }

    public function forget(): void
    {
        $this->regional = [];
    }

    protected function findOut(int $accountId): bool
    {
        $level = $this->backOfficeUsers->getBackOfficeAccessLevel($accountId);

        if ($level === 'full') {
            return false;
        }

        // Where the back office has users of its own, a storefront account of that number is somebody else - and a
        // manager's record is linked to a user of the back office either way
        return $level === 'regional_manager' || $this->managerIdentity->getManagerIdOfUser($accountId) !== 0;
    }
}
