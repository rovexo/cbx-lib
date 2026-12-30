<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Whether a row of a Commerce table is one the current user may see: for the record ids a request names, and
 * for the helpers that are handed an id.
 */
class RecordVisibility
{
    public function __construct(
        protected ManagerIdentity $identity,
        protected ScopeTables $tables,
        protected ScopeConditions $conditions,
        protected Database $database,
    ) {
    }

    /**
     * @param string $tableName One of ScopeTables, with `#__` for the prefix
     * @return bool Whether the current user may see that row. True for everybody who is not restricted. For a
     *              restricted user: false for a row that is not theirs, a row that is not there and a table
     *              that is not one of ScopeTables
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::isVisible')]
    public function isVisible(string $tableName, int $id): bool
    {
        if (!$this->identity->isRestricted()) {
            return true;
        }

        if (!$this->tables->has($tableName)) {
            return false;
        }

        $condition = $this->conditions->getTableCondition($tableName, 'scoped');

        return (int) $this->database->getValue(
            'SELECT COUNT(*) FROM `' . $tableName . '` AS `scoped` WHERE `scoped`.`id` = :id' . (($condition !== '') ? ' AND ' . $condition : ''),
            ['id' => $id]
        ) > 0;
    }
}
