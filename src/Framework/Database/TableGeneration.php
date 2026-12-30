<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database;

use KenedoDatabase;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * Looks into the database for a table under exactly the name it is asked with - the one question TableNames
 * has to ask before it can translate anything: which of the two generations of names does the database have.
 *
 * It asks the connection of the database class from before the interfaces directly
 * (`KenedoDatabase::hasTableAsWritten()`), past everything a statement normally goes through: the name is not
 * translated, the statement is not counted, and a query that old code has set and not yet loaded stays as it is.
 * TableNames asks in the middle of another statement being sent.
 *
 * A host whose database is not the old class answers false: the tables have the names they were made with.
 * Such a host binds a class of its own that knows better.
 */
class TableGeneration
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    /**
     * @param string $tableName With `#__` for the installation's prefix
     */
    public function hasTable(string $tableName): bool
    {
        return $this->getPresent([$tableName]) !== [];
    }

    /**
     * Whether a table can be read under exactly this name: the quick question for a table that is nearly always
     * there. False says no more than that; getPresent() knows then.
     *
     * @param string $tableName With `#__` for the installation's prefix
     */
    public function canRead(string $tableName): bool
    {
        $database = $this->platform->objectOrNull('getDb');

        return $database instanceof KenedoDatabase && $database->canReadTableAsWritten($tableName);
    }

    /**
     * Which of some tables are there, in one look. TableNames asks for the table of the system variables under
     * both of its names: the new name says which generation the database has, either says that the table need
     * not be made.
     *
     * @param list<string> $tableNames With `#__` for the installation's prefix
     * @return list<string> Those that are there, as they were given
     */
    public function getPresent(array $tableNames): array
    {
        $database = $this->platform->objectOrNull('getDb');

        if (!$database instanceof KenedoDatabase) {
            return [];
        }

        $present = [];

        foreach ((array) $database->getTablesAsWritten($tableNames) as $tableName) {
            if (\is_string($tableName)) {
                $present[] = $tableName;
            }
        }

        return $present;
    }
}
