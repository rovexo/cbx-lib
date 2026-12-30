<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * What the store lets its regional sales managers do for their own sales partners (Settings > Sales partners >
 * "Regional sales managers may"), and where each switch bites: a task (TASK_SWITCHES), a field of a record
 * (FIELD_SWITCHES), adding and deleting rows (TABLE_SWITCHES). Switched off, the manager still SEES the thing.
 *
 * Each switch is a Commerce setting `manager_may_<name>`, '1' unless the store switched it off - so a store that
 * never opened the settings group allows all of them, which is what managers could do before the switches
 * existed. A switch added later can start off instead (SWITCH_DEFAULTS).
 *
 * The switches are about managers: may() is always true for a user who is not restricted. isSwitchedOn() is
 * what the store's setting says, whoever asks.
 *
 * Deciding account requests and pricing quotes are no switches: they are permissions of the manager's role
 * (`customers:approve`, `quotes:price`), as for everybody else.
 */
class ManagerSwitches
{
    public const SWITCHES = ['commission', 'overage', 'conditions', 'status', 'territories', 'invite', 'security_reset'];

    /**
     * The switches that are off until the store switches them on. `security_reset`: resetting the second
     * sign-in step of a partner's people takes away a protection, so it is the administration's unless the
     * store hands it over (ConfigboxAccountSecurity::resetFactors()).
     */
    public const SWITCH_DEFAULTS = ['security_reset' => '0'];

    /**
     * The tasks a switch closes: controller => task => switch. A task that is not here follows ScopeScreens
     * alone.
     */
    public const TASK_SWITCHES = [
        'companies' => ['addTerritory' => 'territories', 'resetPersonSignIn' => 'security_reset', 'bulkSetCustomerGroup' => 'conditions'],
        'parties' => ['bulkSetCustomerGroup' => 'conditions'],
        'invitations' => ['form' => 'invite', 'invite' => 'invite', 'resend' => 'invite', 'withdraw' => 'invite'],
        'salespartnerterritories' => [
            'store' => 'territories', 'apply' => 'territories', 'save' => 'territories',
            'delete' => 'territories', 'remove' => 'territories', 'ajaxDelete' => 'territories', 'ajaxRemove' => 'territories',
        ],
    ];

    /**
     * The fields of a record a switch closes: table => field => switch. With the switch off the form shows the
     * field's value instead of an input (KenedoProperty definition `readOnly`), a request that changes it
     * anyway is refused (FieldLocks::assertMayChange()), and a store keeps the stored value. `territories` is
     * no column: the company's territories as the form holds them.
     */
    public const FIELD_SWITCHES = [
        '#__cbx_company' => [
            'override_commission' => 'commission', 'commission_percent' => 'commission',
            'override_overage' => 'overage', 'overage_percent' => 'overage',
            'customer_group_id' => 'conditions', 'pricing_mode' => 'conditions', 'may_place_orders' => 'conditions', 'customer_disclosure' => 'conditions', 'employee_visibility' => 'conditions', 'partner_line_prices' => 'conditions', 'agent_access' => 'conditions',
            'preferred_currency_id' => 'conditions',
            'status' => 'status', 'decision_note' => 'status',
            'territories' => 'territories',
        ],
        '#__cbx_sales_partner_product' => [
            'commission_percent' => 'commission', 'overage_percent' => 'overage',
        ],
    ];

    /** The fields of FIELD_SWITCHES that are no column of their table. */
    public const DERIVED_FIELDS = ['territories'];

    /**
     * The tables whose rows a manager adds and deletes only with every one of these switches on (changing a
     * row they may see follows FIELD_SWITCHES). A row of per-product rates carries the commission and the
     * share of the overage, so adding or removing one takes both.
     */
    public const TABLE_SWITCHES = [
        '#__cbx_sales_partner_territory' => ['territories'],
        '#__cbx_sales_partner_product'   => ['commission', 'overage'],
        '#__cbx_invitation'              => ['invite'],
    ];

    public function __construct(protected ManagerIdentity $identity, protected CommerceSettings $settings)
    {
    }

    /**
     * Whether the current user may do one of the things the store can forbid its regional sales managers.
     * Always true for a user who is not restricted - the switches are about managers.
     *
     * @param string $what One of SWITCHES
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::may')]
    public function may(string $what): bool
    {
        if (!$this->identity->isRestricted()) {
            return true;
        }

        return $this->isSwitchedOn($what);
    }

    /**
     * @param string $what One of SWITCHES
     * @return bool What the store's setting says, whoever asks. False for what is no switch
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::isSwitchedOn')]
    public function isSwitchedOn(string $what): bool
    {
        if (!\in_array($what, self::SWITCHES, true)) {
            return false;
        }

        return $this->settings->get($this->getSettingKey($what), self::SWITCH_DEFAULTS[$what] ?? '1') !== '0';
    }

    /**
     * @param string $what One of SWITCHES
     * @return string The key of the switch in the Commerce settings (and the name of its field on the Settings screen)
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getSwitchSettingKey')]
    public function getSettingKey(string $what): string
    {
        return 'manager_may_' . $what;
    }

    /**
     * @param string $controllerName As in the address, in small letters
     * @return string|null The switch that closes a task; null for a task no switch closes
     */
    public function getTaskSwitch(string $controllerName, string $task): ?string
    {
        return $this->getTaskSwitches($controllerName)[$task] ?? null;
    }

    /**
     * @param string $controllerName As in the address, in small letters
     * @return array<string, string> task => the switch that closes it: the tasks of a screen that follow a switch
     */
    public function getTaskSwitches(string $controllerName): array
    {
        return self::TASK_SWITCHES[$controllerName] ?? [];
    }

    /**
     * @param string $tableName With `#__` for the prefix
     * @return array<string, string> field => switch: the fields of that table the current user may not change
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getLockedFields')]
    public function getLockedFields(string $tableName): array
    {
        if (!isset(self::FIELD_SWITCHES[$tableName]) || !$this->identity->isRestricted()) {
            return [];
        }

        $locked = [];

        foreach (self::FIELD_SWITCHES[$tableName] as $field => $switch) {
            if (!$this->isSwitchedOn($switch)) {
                $locked[$field] = $switch;
            }
        }

        return $locked;
    }

    /**
     * @param string $tableName With `#__` for the prefix
     * @return bool Whether a table's fields follow switches of their own (FIELD_SWITCHES)
     */
    public function hasFieldSwitches(string $tableName): bool
    {
        return isset(self::FIELD_SWITCHES[$tableName]);
    }

    /**
     * @return bool Whether a field of FIELD_SWITCHES is no column of its table
     */
    public function isDerivedField(string $field): bool
    {
        return \in_array($field, self::DERIVED_FIELDS, true);
    }

    /**
     * @param string $tableName With `#__` for the prefix
     * @return bool Whether the current user may add and delete rows of that table, as far as the switches go
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::mayAddAndDeleteRows')]
    public function mayAddAndDeleteRows(string $tableName): bool
    {
        foreach (self::TABLE_SWITCHES[$tableName] ?? [] as $switch) {
            if (!$this->may($switch)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param string $tableName One of TABLE_SWITCHES
     * @return string The first of the table's switches that is off, '' when all are on
     */
    public function getClosedTableSwitch(string $tableName): string
    {
        foreach (self::TABLE_SWITCHES[$tableName] ?? [] as $switch) {
            if (!$this->isSwitchedOn($switch)) {
                return $switch;
            }
        }

        return '';
    }
}
