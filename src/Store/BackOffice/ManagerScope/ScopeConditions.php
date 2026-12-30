<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The regional scope as SQL: the conditions that keep a restricted user to their own sales partners, for the
 * hand-written queries of the helpers and views and for every read of a model on a Commerce table
 * (getWheresForTable(), which KenedoModel adds to getRecord() and getRecords()).
 *
 * A condition is always usable: for a user who is not restricted it is one everything matches (`1 = 1`), for
 * a restricted user without anything to see one nothing matches (`0 = 1`). The ids in it are whole numbers
 * written into the text; a column or an alias comes from the caller's own query, never from a request.
 *
 *     "... WHERE sp.`status` != 'rejected' AND " . $conditions->getPartnerCondition('sp.`id`')
 */
class ScopeConditions
{
    public function __construct(
        protected ManagerIdentity $identity,
        protected VisibleIds $visible,
        protected ScopeTables $tables,
    ) {
    }

    /**
     * For a hand-written query: the condition that keeps a restricted user to their own partners.
     *
     * @param string $columnReference The column holding the company id, quoted as the query needs it
     *                                (sp.`id`, d.`sales_partner_id`)
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getPartnerCondition')]
    public function getPartnerCondition(string $columnReference): string
    {
        return $this->identity->isRestricted() ? $this->in($columnReference, $this->visible->getPartnerIds()) : '1 = 1';
    }

    /**
     * The same for a column holding a party id.
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getPartyCondition')]
    public function getPartyCondition(string $columnReference): string
    {
        return $this->identity->isRestricted() ? $this->in($columnReference, $this->visible->getPartyIds()) : '1 = 1';
    }

    /**
     * The same for the employees and account requests (#__cbx_company_user).
     *
     * @param string $alias The table's alias in the query, '' for none. Only letters, digits and _ of it are used
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getRequestCondition')]
    public function getRequestCondition(string $alias = ''): string
    {
        if (!$this->identity->isRestricted()) {
            return '1 = 1';
        }

        return $this->getRequestConditionFor(($alias !== '') ? '`' . \preg_replace('/[^A-Za-z0-9_]/', '', $alias) . '`.' : '');
    }

    /**
     * The same for the regional sales managers: a restricted user sees their own record.
     *
     * @param string $columnReference The column holding the manager id
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getManagerCondition')]
    public function getManagerCondition(string $columnReference): string
    {
        return $this->identity->isRestricted() ? $this->in($columnReference, \array_filter([$this->identity->getManagerId()])) : '1 = 1';
    }

    /**
     * The conditions KenedoModel adds to every read of a model on $tableName. Empty for a table that is not a
     * Commerce table and for a user who is not restricted.
     *
     * @param string $tableName The model's table, with the #__ prefix placeholder
     * @param string $alias The alias the model's query gives the table. Only letters, digits and _ of it are used
     * @return list<string> SQL conditions, to be ANDed
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getWheresForTable')]
    public function getWheresForTable(string $tableName, string $alias): array
    {
        if (!$this->tables->has($tableName) || !$this->identity->isRestricted()) {
            return [];
        }

        $condition = $this->getTableCondition($tableName, (string) \preg_replace('/[^A-Za-z0-9_]/', '', $alias));

        return ($condition === '') ? [] : [$condition];
    }

    /**
     * The condition that narrows a table to what a restricted user sees - WHOEVER asks: a caller that also
     * serves users who are not restricted asks ManagerIdentity::isRestricted() first, as getWheresForTable()
     * and RecordVisibility do.
     *
     * @param string $tableName One of ScopeTables
     * @param string $alias The table's alias in the query, made of letters, digits and _ only; '' for none
     * @return string '' for a table everybody reads, and for a table that is not one of ScopeTables
     */
    public function getTableCondition(string $tableName, string $alias): string
    {
        $rule = $this->tables->getRule($tableName);

        if ($rule === null) {
            return '';
        }

        $prefix = ($alias !== '') ? '`' . $alias . '`.' : '';

        switch ($rule['by']) {
            case 'partner':
                return $this->in($prefix . '`' . ($rule['column'] ?? '') . '`', $this->visible->getPartnerIds());

            case 'party':
                return $this->in($prefix . '`' . ($rule['column'] ?? '') . '`', $this->visible->getPartyIds());

            case 'parties':
                $conditions = [];

                foreach ($rule['columns'] ?? [] as $column) {
                    $conditions[] = $this->in($prefix . '`' . $column . '`', $this->visible->getPartyIds());
                }

                return '(' . \implode(' AND ', $conditions) . ')';

            case 'request':
                return $this->getRequestConditionFor($prefix);

            case 'manager':
                return $this->in($prefix . '`id`', \array_filter([$this->identity->getManagerId()]));

            case 'via':
                // The parent decides: the same question one table up, as a subquery.
                $parentTable = $rule['table'] ?? '';
                $parentAlias = 'scope_' . \substr(\md5($parentTable), 0, 6);
                $parentCondition = $this->getTableCondition($parentTable, $parentAlias);

                return $prefix . '`' . ($rule['column'] ?? '') . '` IN (SELECT `' . $parentAlias . '`.`id` FROM `' . $parentTable . '` AS `' . $parentAlias . '` WHERE ' . $parentCondition . ')';
        }

        return '';
    }

    /**
     * @param string $prefix What stands before a column of #__cbx_company_user in the query: '' or `alias`.
     * @return string The employees of the visible partners and the visible account requests
     */
    protected function getRequestConditionFor(string $prefix): string
    {
        return '(' . $this->in($prefix . '`company_id`', $this->visible->getPartnerIds()) . ' OR ' . $this->in($prefix . '`id`', $this->visible->getRequestIds()) . ')';
    }

    /**
     * @param string $columnReference A column, quoted as the query needs it (sp.`id`)
     * @param array<array-key, int> $ids Written into the text as whole numbers, whatever a subclass hands in
     * @return string `column IN (ids)`, or a condition nothing matches when there are none
     */
    protected function in(string $columnReference, array $ids): string
    {
        return (\count($ids) > 0) ? $columnReference . ' IN (' . \implode(',', \array_map('\intval', $ids)) . ')' : '0 = 1';
    }
}
