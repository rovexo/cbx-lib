<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

/**
 * The Commerce tables and how a row of each belongs to a sales partner. A table that is not here is not
 * narrowed for a regional sales manager, and none of its rows is "theirs" (RecordVisibility says no).
 *
 *   by       partner  the column holds a company id that must be one of the manager's partners
 *            party    the column holds a party id that must be one of the visible parties
 *            parties  each of the columns holds a visible party id
 *            request  an employee row: of one of the partners, or a request in their territories
 *            manager  the manager's own record
 *            via      the column leads to a row of `table`, which decides
 *            none     store-wide data: read by everybody, never written by a restricted user
 *   write    whether a restricted user may store / delete rows (of their own partners)
 *   insert   whether they may add rows
 *   delete   whether they may delete rows
 *
 * A store that keeps a table of its own per sales partner replaces this class
 * (`CbxCustom\Store\BackOffice\ManagerScope\ScopeTables`) and adds the table in getAll(): the table is narrowed
 * in a model's own lists and forms (KenedoModel asks ScopeConditions for every read), in a task's record ids, in
 * a write and in a hand-written query that asks for the condition.
 *
 * @phpstan-type TableRule array{by: string, column?: string, columns?: list<string>, table?: string, write: bool, insert?: bool, delete?: bool}
 */
class ScopeTables
{
    public const TABLES = [
        '#__cbx_company'                 => ['by' => 'partner', 'column' => 'id', 'write' => true, 'insert' => false, 'delete' => false],
        '#__cbx_company_user'            => ['by' => 'request', 'write' => true, 'insert' => false, 'delete' => true],
        '#__cbx_quote'                   => ['by' => 'partner', 'column' => 'sales_partner_id', 'write' => true, 'insert' => false, 'delete' => false],
        '#__cbx_quote_line'              => ['by' => 'via', 'column' => 'quote_id', 'table' => '#__cbx_quote', 'write' => false],
        '#__cbx_quote_tax_rate'          => ['by' => 'via', 'column' => 'quote_id', 'table' => '#__cbx_quote', 'write' => false],
        '#__cbx_quote_line_config'       => ['by' => 'via', 'column' => 'line_id', 'table' => '#__cbx_quote_line', 'write' => false],
        '#__cbx_order'                   => ['by' => 'partner', 'column' => 'sales_partner_id', 'write' => true, 'insert' => false, 'delete' => false],
        '#__cbx_order_line'              => ['by' => 'via', 'column' => 'order_id', 'table' => '#__cbx_order', 'write' => false],
        '#__cbx_order_tax_rate'          => ['by' => 'via', 'column' => 'order_id', 'table' => '#__cbx_order', 'write' => false],
        '#__cbx_order_line_config'       => ['by' => 'via', 'column' => 'line_id', 'table' => '#__cbx_order_line', 'write' => false],
        '#__cbx_payment'                 => ['by' => 'via', 'column' => 'order_id', 'table' => '#__cbx_order', 'write' => false],
        '#__cbx_party'                   => ['by' => 'party', 'column' => 'id', 'write' => true, 'insert' => false, 'delete' => false],
        '#__cbx_address'                 => ['by' => 'party', 'column' => 'party_id', 'write' => true, 'insert' => true, 'delete' => true],
        '#__cbx_party_relationship'      => ['by' => 'parties', 'columns' => ['from_party_id', 'to_party_id'], 'write' => false],
        '#__cbx_sales_partner_territory' => ['by' => 'partner', 'column' => 'sales_partner_id', 'write' => true, 'insert' => true, 'delete' => true],
        '#__cbx_sales_partner_product'   => ['by' => 'partner', 'column' => 'sales_partner_id', 'write' => true, 'insert' => true, 'delete' => true],
        '#__cbx_regional_sales_manager'  => ['by' => 'manager', 'write' => false],
        // An invitation into one of their partners' companies. Written by ConfigboxInvitationHelper, which
        // refuses a restricted user any other company (and an invitation without one).
        '#__cbx_invitation'              => ['by' => 'partner', 'column' => 'company_id', 'write' => true, 'insert' => true, 'delete' => false],
        '#__cbx_product_group_rate'      => ['by' => 'none', 'write' => false],
        '#__cbx_payment_provider'        => ['by' => 'none', 'write' => false],
    ];

    /**
     * @return array<string, TableRule> Table (with `#__` for the prefix) => how its rows belong to a sales partner
     */
    public function getAll(): array
    {
        return self::TABLES;
    }

    /**
     * @param string $tableName With `#__` for the prefix
     */
    public function has(string $tableName): bool
    {
        return isset($this->getAll()[$tableName]);
    }

    /**
     * @param string $tableName With `#__` for the prefix
     * @return TableRule|null Null for a table that is not a Commerce table
     */
    public function getRule(string $tableName): ?array
    {
        return $this->getAll()[$tableName] ?? null;
    }

    /**
     * @return bool Whether a restricted user may store rows of the table at all (of their own partners)
     */
    public function isWritable(string $tableName): bool
    {
        return !empty($this->getAll()[$tableName]['write']);
    }

    /**
     * @return bool Whether a restricted user may add rows to the table
     */
    public function takesNewRows(string $tableName): bool
    {
        return !empty($this->getAll()[$tableName]['insert']);
    }

    /**
     * @return bool Whether a restricted user may delete rows of the table
     */
    public function givesUpRows(string $tableName): bool
    {
        return !empty($this->getAll()[$tableName]['delete']);
    }
}
