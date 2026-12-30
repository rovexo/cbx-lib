<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

use KLog;
use KText;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Framework\Events\Observers;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;

/**
 * The roles CBX offers ready-made, and the host's roles that were made from them.
 *
 * A ready-made role is a starting point. Once it is made it is a role of the host like any other: the store changes
 * its rights, renames it or deletes it, and an update never sets it back. CBX remembers which role of the host was
 * made from which (system variable), so that the Permissions screen can offer to make one again that was deleted.
 *
 * None of them includes Connections, System or PHP code.
 *
 * A STORE CHANGES THE LIST with the event `onCbxReadyRoles(array &$roles)`: key => ReadyRole.
 */
class ReadyRoles
{
    public const EVENT = 'onCbxReadyRoles';

    public const WEBSITE_APPROVER = 'website_approver';

    public const REGIONAL_MANAGER = 'regional_manager';

    protected const VARIABLE_PREFIX = 'ready_role_';

    /** The two the store's setup makes (ConfigboxSetupGroups): its variables are read for them */
    protected const SETUP_VARIABLES = [
        self::WEBSITE_APPROVER => 'setup_platform_group_store_approvers',
        self::REGIONAL_MANAGER => 'setup_platform_group_managers',
    ];

    public function __construct(
        protected StaffRights $staffRights,
        protected SystemVariables $variables,
        protected AccessCheck $access,
    ) {
    }

    /**
     * @return array<string, ReadyRole> key => role, in the order they are shown in
     */
    public function getAll(): array
    {
        $roles = [];

        foreach ($this->getCoreRoles() as $role) {
            $roles[$role->key] = $role;
        }

        $changed = $roles;
        Observers::triggerEvent(self::EVENT, [&$changed]);

        $read = [];

        foreach ($changed as $role) {
            if ($role instanceof ReadyRole) {
                $read[$role->key] = $role;
            } else {
                KLog::log('Permissions: a ready-made role from ' . self::EVENT . ' was left out. It has to be a ' . ReadyRole::class . '.', 'warning');
            }
        }

        return $read;
    }

    /**
     * The host's role that was made from a ready-made one.
     *
     * @return int|string 0 when it was not made or is not there any more
     */
    public function getRoleId(string $key): int|string
    {
        $stored = $this->variables->get($this->getVariable($key)) ?? '';

        if ($stored === '') {
            return 0;
        }

        foreach ($this->staffRights->listRoles() as $role) {
            if ((string) $role->id === $stored) {
                return $role->id;
            }
        }

        return 0;
    }

    /**
     * @return array<string, ReadyRole> Those the host has no role for (any more)
     */
    public function getMissing(): array
    {
        if (!$this->staffRights->hasRoles()) {
            return [];
        }

        return \array_filter($this->getAll(), fn (ReadyRole $role): bool => $this->getRoleId($role->key) === 0);
    }

    /**
     * Makes the host's role for a ready-made one, unless it is there.
     *
     * @return int|string The role; 0 when the host refused
     */
    public function make(string $key): int|string
    {
        $role = $this->getAll()[$key] ?? null;

        if ($role === null || !$this->staffRights->hasRoles()) {
            return 0;
        }

        $roleId = $this->getRoleId($key);

        if ($roleId !== 0) {
            return $roleId;
        }

        $roleId = $this->staffRights->createRole($role->title, $role->place, $role->onlyOwnPartners);

        if ($roleId === 0) {
            return 0;
        }

        $this->variables->set($this->getVariable($key), (string) $roleId);
        $this->giveRights($key, $roleId);

        return $roleId;
    }

    /**
     * Gives a role that was just made the rights of a ready-made one.
     */
    public function giveRights(string $key, int|string $roleId): void
    {
        $role = $this->getAll()[$key] ?? null;

        if ($role === null) {
            return;
        }

        if (!$this->staffRights->saveRole($roleId, $role->permissions)) {
            KLog::log('Permissions: the rights of the role "' . $role->title . '" could not be saved in the host.', 'error');
        }

        $this->access->forget();
    }

    /**
     * Makes every ready-made role that is missing: a new installation.
     *
     * @return list<string> The titles of the roles made now
     */
    public function makeMissing(): array
    {
        $made = [];

        foreach ($this->getMissing() as $key => $role) {
            if ($this->make($key) !== 0) {
                $made[] = $role->title;
            }
        }

        return $made;
    }

    protected function getVariable(string $key): string
    {
        return static::SETUP_VARIABLES[$key] ?? self::VARIABLE_PREFIX . $key;
    }

    /**
     * @return list<ReadyRole>
     */
    protected function getCoreRoles(): array
    {
        return [
            new ReadyRole(
                'catalogue_editor',
                KText::_('ROLE_CATALOGUE_EDITOR', 'Catalogue editor'),
                KText::_('ROLE_CATALOGUE_EDITOR_PURPOSE', 'Looks after products, their questions and answers, and the materials.'),
                ['catalog:manage', 'materials:manage']
            ),
            new ReadyRole(
                'quote_desk',
                KText::_('ROLE_QUOTE_DESK', 'Quote desk'),
                KText::_('ROLE_QUOTE_DESK_PURPOSE', 'Works on quotes and sets their prices.'),
                ['quotes:manage', 'catalog:view', 'customers:view', Permissions::QUOTES_PRICE]
            ),
            new ReadyRole(
                'order_desk',
                KText::_('ROLE_ORDER_DESK', 'Order desk'),
                KText::_('ROLE_ORDER_DESK_PURPOSE', 'Works on orders and sends them out.'),
                ['orders:manage', 'quotes:view', 'customers:view']
            ),
            new ReadyRole(
                'finance',
                KText::_('ROLE_FINANCE', 'Finance'),
                KText::_('ROLE_FINANCE_PURPOSE', 'Looks after payments, invoices, refunds and VAT.'),
                ['payments:manage', 'orders:view', 'quotes:view', 'customers:view']
            ),
            new ReadyRole(
                'customer_service',
                KText::_('ROLE_CUSTOMER_SERVICE', 'Customer service'),
                KText::_('ROLE_CUSTOMER_SERVICE_PURPOSE', 'Looks after customers and sales partners and approves their accounts.'),
                ['customers:manage', 'quotes:view', 'orders:view', Permissions::CUSTOMERS_APPROVE]
            ),
            new ReadyRole(
                'store_manager',
                KText::_('ROLE_STORE_MANAGER', 'Store manager'),
                KText::_('ROLE_STORE_MANAGER_PURPOSE', 'Runs the store: everything except connections to other systems, the system itself and PHP code.'),
                [
                    'catalog:manage', 'materials:manage', 'quotes:manage', 'orders:manage', 'payments:manage',
                    'customers:manage', 'conversations:manage', 'settings:manage',
                    Permissions::CUSTOMERS_APPROVE, Permissions::ORDERS_APPROVE, Permissions::QUOTES_PRICE, Permissions::CUSTOMERS_PRIVACY,
                ]
            ),
            new ReadyRole(
                self::REGIONAL_MANAGER,
                KText::_('SETUP_GROUP_MANAGERS', 'Regional sales managers'),
                KText::_('ROLE_REGIONAL_MANAGER_PURPOSE', 'Looks after their own sales partners and sees nothing of the others.'),
                ['customers:manage', 'quotes:manage', 'orders:manage', Permissions::CUSTOMERS_APPROVE, Permissions::QUOTES_PRICE],
                StaffRole::BACK_OFFICE,
                true
            ),
            new ReadyRole(
                self::WEBSITE_APPROVER,
                KText::_('SETUP_GROUP_STORE_APPROVERS', 'Store approvers'),
                KText::_('ROLE_WEBSITE_APPROVER_PURPOSE', 'Decides on requests on the website, without access to the back office.'),
                [Permissions::CUSTOMERS_APPROVE, Permissions::ORDERS_APPROVE, Permissions::QUOTES_PRICE],
                StaffRole::WEBSITE
            ),
        ];
    }
}
