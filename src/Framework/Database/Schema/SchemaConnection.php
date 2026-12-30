<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Schema;

use KenedoDatabase;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\DatabaseException;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * Statements about the schema itself: what `information_schema` knows, SHOW, CREATE and ALTER TABLE, the lock
 * and the SQL mode of an update run. This is the ONE class in `src/` that sends a statement as a finished text
 * through the database class from before the interfaces (`setQuery()`), and not through the `Database` interface
 * with its placeholders. On purpose:
 *
 * - The statement reaches the server word for word as it did when it was a line of `ConfigboxUpdateHelper`.
 *   Several hundred shipped update scripts and stores' own scripts were written against those answers, on
 *   MySQL 5.6 to 8.4 and on MariaDB. `#__` is replaced in the whole text, so a table name handed in as a value
 *   (`tableExists('#__cbx_products')`) gets its prefix; a bound value would not.
 * - The interface keeps a prepared statement per connection. A kept statement that reads `information_schema`
 *   or a table an update script has just altered is one that older servers refuse to run again ("Prepared
 *   statement needs to be re-prepared"). A text statement has no such memory.
 * - The old object's "current query" is replaced by a statement here, as it was replaced before: code that
 *   set a query, asked `tableExists()` and then loaded got the answer to the schema question, and still does.
 *   Nothing in an update script may start to behave differently.
 *
 * So nothing is quoted or bound for the caller: a value goes through escape(), a name through quoteName(), and
 * a caller that puts a name in as it is says so. A failure is thrown as the
 * old class throws it (PHP's `mysqli_sql_exception` where the host switched that on, as Joomla does, an
 * `Exception` with the logged line elsewhere), not as a DatabaseException.
 *
 * A host that binds a `Database` of its own on its own connection replaces this class as well.
 */
class SchemaConnection
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    /**
     * @return string|null The first column of the first row; null when there is no row, and for NULL
     */
    public function getValue(string $sql): ?string
    {
        $database = $this->getDatabase();
        $database->setQuery($sql);

        return self::toText($database->loadResult());
    }

    /**
     * @param string|null $keyColumn The column whose value is the key of each entry; null for a list
     * @return array<array-key, string|null> The first column of every row
     */
    public function getColumn(string $sql, ?string $keyColumn = null): array
    {
        $database = $this->getDatabase();
        $database->setQuery($sql);
        $column = [];

        foreach ((array) $database->loadResultList($keyColumn) as $key => $value) {
            $column[$key] = self::toText($value);
        }

        return $column;
    }

    /**
     * @return array<string, string|null>|null The first row, column => value; null when there is none
     */
    public function getRow(string $sql): ?array
    {
        $database = $this->getDatabase();
        $database->setQuery($sql);
        $row = $database->loadAssoc();

        return \is_array($row) ? self::toTextRow($row) : null;
    }

    /**
     * @return list<array<string, string|null>> Every row, column => value
     */
    public function getRows(string $sql): array
    {
        $database = $this->getDatabase();
        $database->setQuery($sql);
        $rows = [];

        foreach ((array) $database->loadAssocList() as $row) {
            if (\is_array($row)) {
                $rows[] = self::toTextRow($row);
            }
        }

        return $rows;
    }

    /**
     * Every row as the object the old class makes of it (a KenedoObject): what `getTableFields()` always gave
     * out, and what callers read properties of.
     *
     * @return list<object>
     */
    public function getObjects(string $sql): array
    {
        $database = $this->getDatabase();
        $database->setQuery($sql);
        $objects = [];

        foreach ((array) $database->loadObjectList() as $object) {
            if (\is_object($object)) {
                $objects[] = $object;
            }
        }

        return $objects;
    }

    /**
     * Runs a statement that gives nothing back: CREATE and ALTER TABLE, SET SESSION.
     */
    public function run(string $sql): void
    {
        $database = $this->getDatabase();
        $database->setQuery($sql);
        $database->query();
    }

    /**
     * Runs a piece of work whose statements reach the server with the table names they were written with:
     * nothing is translated between `configbox_...` and `cbx_...` meanwhile (`Framework\Database\TableNames`).
     * For a look at what is really there, and for the code that renames the tables.
     *
     * @param callable(): mixed $work
     * @return mixed What the work returned
     */
    public function asWritten(callable $work): mixed
    {
        return $this->getDatabase()->withTableNamesAsWritten($work);
    }

    /**
     * @return bool Whether the host has a transaction open on this connection. A changed table would end it, with
     *              everything written so far kept
     */
    public function isInHostTransaction(): bool
    {
        $database = $this->platform->objectOrNull('getDb');

        return $database instanceof KenedoDatabase && $database->isInHostTransaction() === true;
    }

    /**
     * Closes the prepared statements the connection keeps: after tables were renamed they name tables that are
     * gone.
     */
    public function forgetKeptStatements(): void
    {
        $this->getDatabase()->forgetPreparedStatements();
    }

    /**
     * @return string A value made safe to stand between quotes in a statement
     */
    public function escape(string $text): string
    {
        $escaped = $this->getDatabase()->getEscaped($text);

        return \is_string($escaped) ? $escaped : '';
    }

    /**
     * @return string A name in backticks, as the old class writes it: a backtick inside the name is not doubled,
     *                so only names from the schema itself go here, never what a request sent
     */
    public function quoteName(string $name): string
    {
        $quoted = $this->getDatabase()->getQuoted($name);

        return \is_string($quoted) ? $quoted : '';
    }

    /**
     * @return string The name of the database the connection uses
     */
    public function getSchemaName(): string
    {
        $name = $this->getDatabase()->getSchemaName();

        return \is_string($name) ? $name : '';
    }

    /**
     * @return string The installation's table prefix, which `#__` in a statement stands for
     */
    public function getPrefix(): string
    {
        $prefix = $this->getDatabase()->getPrefix();

        return \is_string($prefix) ? $prefix : '';
    }

    /**
     * The SQL mode the connection runs in outside update scripts: what the connection set for its server when it
     * was made (on MariaDB without ONLY_FULL_GROUP_BY, see KenedoDatabase::getSqlModeFor()).
     *
     * @throws DatabaseException When the platform's database is not the class from before the interfaces
     */
    public function getSessionSqlMode(): string
    {
        $mode = $this->getDatabase()->getSessionSqlMode();

        return \is_string($mode) ? $mode : '';
    }

    /**
     * The database is asked for when a statement comes, not when this class is made: nothing connects before.
     *
     * @throws DatabaseException When the platform's database is not the class from before the interfaces
     */
    protected function getDatabase(): KenedoDatabase
    {
        $database = $this->platform->objectOrNull('getDb');

        if (!$database instanceof KenedoDatabase) {
            throw new DatabaseException(
                'The platform has no KenedoDatabase to ask about the schema. A host with a database class of its own binds its own '
                . self::class . ' beside its ' . Database::class . '.'
            );
        }

        return $database;
    }

    /**
     * @param array<array-key, mixed> $row
     * @return array<string, string|null>
     */
    protected static function toTextRow(array $row): array
    {
        $texts = [];

        foreach ($row as $column => $value) {
            $texts[(string) $column] = self::toText($value);
        }

        return $texts;
    }

    /**
     * A statement sent as text gives every value as a text already; this only tells the analyser so.
     */
    protected static function toText(mixed $value): ?string
    {
        if (\is_string($value) || $value === null) {
            return $value;
        }

        return \is_scalar($value) ? (string) $value : null;
    }
}
