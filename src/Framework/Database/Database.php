<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database;

use Closure;

/**
 * The component's tables: reading rows and changing them.
 *
 * A statement goes in with its values in one call, and what it found comes back from that call.
 * There is no "current query" that another statement could replace in between.
 *
 *     $name = $database->getValue('SELECT `country_name` FROM `#__cbx_countries` WHERE `id` = :id', ['id' => 81]);
 *
 * The statement:
 * - `#__` stands for the installation's table prefix.
 * - A value has a placeholder, never a place in the text: `:name` with the values by name, or `?`
 *   with the values as a list. Not both in one statement. Every placeholder needs its value and
 *   every named value its placeholder.
 * - A list as a value becomes one placeholder per entry: `WHERE id IN (:ids)`. An empty list is
 *   refused (`IN ()` is no SQL): look before you ask.
 * - What looks like a placeholder inside a quoted text, a quoted name or a comment is left alone.
 * - A value is a text, a whole number, a number with decimals, true or false (stored as 1 or 0)
 *   or null.
 *
 * What comes back:
 * - Every value of a row is a text, or null where the column holds NULL - on every host, whatever
 *   the column's type. A whole number comes as its digits, a DECIMAL and a date as the database
 *   prints them. A FLOAT or DOUBLE comes in a notation that reads back as the same number (`0.1`,
 *   and `1.0E+25` for the very large and the very small). Read numbers with `(int)`, `(float)` or
 *   through `Framework\Data\Row`.
 *
 * A statement that fails throws a DatabaseException: it carries the statement as it was written,
 * with its placeholders and without the values.
 *
 * The component's own implementation (`Legacy\LegacyDatabase`) asks the database class from before
 * the interfaces. A host that has a connection of its own binds its own class; see
 * `docs/customization/com_configbox_database_interface.md` for what such a class has to do.
 */
interface Database
{
    /**
     * The first row a statement finds.
     *
     * @param array<array-key, bool|float|int|string|array<array-key, bool|float|int|string|null>|null> $values
     * @return array<string, string|null>|null Column => value; null when it finds no row
     * @throws DatabaseException
     */
    public function getRow(string $sql, array $values = []): ?array;

    /**
     * Every row a statement finds, in the statement's order.
     *
     * @param array<array-key, bool|float|int|string|array<array-key, bool|float|int|string|null>|null> $values
     * @return list<array<string, string|null>> Column => value per row; an empty list when it finds none
     * @throws DatabaseException
     */
    public function getRows(string $sql, array $values = []): array;

    /**
     * The first column of every row a statement finds.
     *
     * @param array<array-key, bool|float|int|string|array<array-key, bool|float|int|string|null>|null> $values
     * @return list<string|null>
     * @throws DatabaseException
     */
    public function getColumn(string $sql, array $values = []): array;

    /**
     * The first column of the first row a statement finds.
     *
     * @param array<array-key, bool|float|int|string|array<array-key, bool|float|int|string|null>|null> $values
     * @return string|null Null when it finds no row, and when the value is NULL
     * @throws DatabaseException
     */
    public function getValue(string $sql, array $values = []): ?string;

    /**
     * Runs a statement that changes something (UPDATE, DELETE, REPLACE, an INSERT whose id does not
     * matter, a change of a table).
     *
     * @param array<array-key, bool|float|int|string|array<array-key, bool|float|int|string|null>|null> $values
     * @return int How many rows it changed, as the database counts them (an UPDATE that leaves a row
     *             as it was does not count it)
     * @throws DatabaseException
     */
    public function run(string $sql, array $values = []): int;

    /**
     * Runs an INSERT and says which id the new row got.
     *
     * @param array<array-key, bool|float|int|string|array<array-key, bool|float|int|string|null>|null> $values
     * @return int The id the database gave the row; for several rows the first one's; 0 when the
     *             table gives no ids
     * @throws DatabaseException
     */
    public function insert(string $sql, array $values = []): int;

    /**
     * Runs a piece of work so that all of its changes are kept or none: when the work throws,
     * everything it changed is taken back and what it threw is thrown on.
     *
     * Inside another transaction - one of this method, of the database class from before the
     * interfaces, or of the host where it shares its connection - the work is a part of that one:
     * a failure takes back the part only, and nothing is final before the outermost one ends.
     *
     * @template T
     * @param Closure(): T $work
     * @return T What the work returned
     * @throws DatabaseException When the transaction itself cannot be started or ended
     */
    public function transaction(Closure $work): mixed;

    /**
     * A table's or a column's name made safe for a statement, for the rare one whose names are not
     * known when it is written (a store's own column, a table from a list). Values never go this
     * way: they have placeholders.
     *
     * @param string $name One name, without a table in front of it
     */
    public function quoteName(string $name): string;

    /**
     * @return string The installation's table prefix, which `#__` in a statement stands for
     */
    public function getPrefix(): string;
}
