<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Legacy;

use Closure;
use KenedoDatabase;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\DatabaseException;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use Throwable;

/**
 * The database as the class from before the interfaces gives it (`KenedoPlatform::getDb()`): ConfigBox's own
 * connection, the one all code that is not moved yet works on.
 *
 * Every statement runs as a prepared statement of the old class (`setPreparedQuery()`), so the values never
 * become part of the statement's text. The old class tells the cache which tables a statement touched, logs a
 * failure with the code that caused it and counts the nesting of transactions, as for its own callers: a
 * transaction started here and one started there are parts of each other.
 *
 * The old class remembers one query at a time. What it remembered is put back after each statement here
 * (LegacyQueryState), so code that set a query the old way and loads it later is not disturbed by a service
 * that reads in between.
 *
 * The database is asked for when a statement comes, not when this class is made: nothing connects before.
 */
class LegacyDatabase implements Database
{
    public function __construct(protected LegacyPlatform $platform, protected LegacyQueryState $queryState)
    {
    }

    public function getRow(string $sql, array $values = []): ?array
    {
        $row = $this->ask($sql, $values, 'loadAssoc');

        return \is_array($row) ? $this->toTextRow($row) : null;
    }

    public function getRows(string $sql, array $values = []): array
    {
        $rows = [];
        $found = $this->ask($sql, $values, 'loadAssocList');

        foreach (\is_array($found) ? $found : [] as $row) {
            if (\is_array($row)) {
                $rows[] = $this->toTextRow($row);
            }
        }

        return $rows;
    }

    public function getColumn(string $sql, array $values = []): array
    {
        $column = [];
        $found = $this->ask($sql, $values, 'loadResultList');

        foreach (\is_array($found) ? $found : [] as $value) {
            $column[] = $this->toText($value);
        }

        return $column;
    }

    public function getValue(string $sql, array $values = []): ?string
    {
        return $this->toText($this->ask($sql, $values, 'loadResult'));
    }

    public function run(string $sql, array $values = []): int
    {
        $affected = $this->ask($sql, $values, 'query', 'getAffectedRows');

        return \is_int($affected) ? \max($affected, 0) : 0;
    }

    public function insert(string $sql, array $values = []): int
    {
        $id = $this->ask($sql, $values, 'query', 'insertid');

        return (\is_int($id) || \is_string($id)) ? (int) $id : 0;
    }

    public function transaction(Closure $work): mixed
    {
        $this->transact('startTransaction', 'START TRANSACTION');

        try {
            $result = $work();
            $this->transact('commitTransaction', 'COMMIT');

            return $result;
        } catch (Throwable $failure) {
            try {
                $this->transact('rollbackTransaction', 'ROLLBACK');
            } catch (DatabaseException) {
                // The reason the work failed is the one to tell. A rollback fails when the connection is gone, and
                // then the database has taken the changes back itself
            }

            throw $failure;
        }
    }

    public function quoteName(string $name): string
    {
        return '`' . \str_replace('`', '``', $name) . '`';
    }

    public function getPrefix(): string
    {
        $prefix = $this->getLegacyDatabase()->getPrefix();

        return \is_string($prefix) ? $prefix : '';
    }

    /**
     * Runs a statement through the old class and gives what one of its methods makes of it.
     *
     * @param array<array-key, mixed> $values
     * @param string $load The old class's method that runs the query: loadAssoc, loadAssocList, loadResult,
     *                     loadResultList or query
     * @param string|null $then A method to ask afterwards in the place of $load's answer: getAffectedRows, insertid
     * @throws DatabaseException
     */
    protected function ask(string $sql, array $values, string $load, ?string $then = null): mixed
    {
        $database = $this->getLegacyDatabase();
        $state = $this->keepQueryState($database, $sql);
        $failures = $database->getFailedQueryCount();

        try {
            $database->setPreparedQuery($sql, $values);
            $answer = $database->{$load}();

            return ($then === null) ? $answer : $database->{$then}();
        } catch (Throwable $failure) {
            throw $this->toException($database, $sql, $failure, $failures !== $database->getFailedQueryCount());
        } finally {
            $this->queryState->restore($database, $state);
        }
    }

    /**
     * Starts or ends a transaction through the old class, which counts the levels (the outermost is the
     * transaction, the ones inside are savepoints) and runs what waits for the commit.
     *
     * @param string $method startTransaction, commitTransaction or rollbackTransaction
     * @param string $sql What to name as the statement when it fails
     * @throws DatabaseException
     */
    protected function transact(string $method, string $sql): void
    {
        $database = $this->getLegacyDatabase();
        $state = $this->keepQueryState($database, $sql);
        $failures = $database->getFailedQueryCount();

        try {
            $database->{$method}();
        } catch (Throwable $failure) {
            throw $this->toException($database, $sql, $failure, $failures !== $database->getFailedQueryCount());
        } finally {
            $this->queryState->restore($database, $state);
        }
    }

    /**
     * @return array{mixed, array<array-key, mixed>|null, mixed, int|null, int|null} What the old class remembers now,
     *         to put back after the statement
     * @throws DatabaseException When the old class has no connection to ask
     */
    protected function keepQueryState(KenedoDatabase $database, string $sql): array
    {
        try {
            return $this->queryState->keep($database);
        } catch (Throwable $failure) {
            throw new DatabaseException('The database connection cannot be used: ' . $failure->getMessage(), $sql);
        }
    }

    /**
     * @throws DatabaseException When the platform's database is not the class from before the interfaces
     */
    protected function getLegacyDatabase(): KenedoDatabase
    {
        $database = $this->platform->objectOrNull('getDb');

        if (!$database instanceof KenedoDatabase) {
            throw new DatabaseException(
                'The platform has no KenedoDatabase to ask. A host with a database class of its own binds an implementation of '
                . Database::class . '.'
            );
        }

        return $database;
    }

    /**
     * @param bool $refused Whether the database refused the statement: the old class has logged it with its
     *                      number and what the database said. Otherwise the statement never got there (a
     *                      placeholder without a value, an empty list), and the old class's message says why
     */
    protected function toException(KenedoDatabase $database, string $sql, Throwable $failure, bool $refused): DatabaseException
    {
        if (!$refused) {
            // These messages name placeholders and types, never a value
            return new DatabaseException($failure->getMessage(), $sql);
        }

        $log = $database->getFailedQueryLog();
        $entry = \is_array($log) ? \end($log) : null;
        $said = (\is_array($entry) && \is_string($entry['error_msg'] ?? null)) ? $entry['error_msg'] : '';
        $number = (\is_array($entry) && \is_numeric($entry['error_num'] ?? null)) ? (int) $entry['error_num'] : (int) $failure->getCode();

        // Not $failure's own message: it holds the statement with its values
        return new DatabaseException('The database refused the statement: ' . $said . ' (error ' . $number . ')', $sql, $number);
    }

    /**
     * @param array<array-key, mixed> $row
     * @return array<string, string|null>
     */
    protected function toTextRow(array $row): array
    {
        $texts = [];

        foreach ($row as $column => $value) {
            $texts[(string) $column] = \is_string($value) ? $value : $this->toText($value);
        }

        return $texts;
    }

    /**
     * A value as a text. A prepared statement gives whole numbers and FLOAT or DOUBLE as numbers, everything else
     * as text already.
     */
    protected function toText(mixed $value): ?string
    {
        if (\is_string($value) || $value === null) {
            return $value;
        }

        if (\is_int($value)) {
            return (string) $value;
        }

        if (\is_float($value)) {
            return $this->floatToText($value);
        }

        return \is_bool($value) ? (string) (int) $value : null;
    }

    /**
     * @return string A notation that reads back as the same number, whatever the host's `precision` is: the short
     *                one PHP prints where that is exact (`0.1`), otherwise the one it exports
     */
    protected function floatToText(float $value): string
    {
        $text = (string) $value;

        if ((float) $text === $value) {
            return $text;
        }

        // More digits than `precision` prints: the notation PHP exports a number in, which reads back exactly
        $text = \var_export($value, true);

        return \str_ends_with($text, '.0') ? \substr($text, 0, -2) : $text;
    }
}
