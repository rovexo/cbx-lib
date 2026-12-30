<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Legacy;

use Closure;
use KenedoDatabase;

/**
 * Keeps what the database class from before the interfaces remembers between two of its calls, so
 * that a statement LegacyDatabase runs through it in between does not show to code that uses the
 * old calls:
 *
 *     $db->setQuery('SELECT ...');          // old code sets its query
 *     $rates = $taxes->getRates();          // ... calls a service, which reads through the interface ...
 *     $db->loadResult();                    // ... and still gets the answer to ITS query
 *
 * What is kept: the query that was set and its values, the result of the last query that was run
 * (`getReturnedRows()` reads it), and what `insertid()` and `getAffectedRows()` say.
 *
 * The old class has no way to ask for the first three: they are protected fields. They are read and
 * written here from inside its scope, which is the one place in `src/` that knows them. Should the
 * old class rename one, `LegacyDatabaseTest` fails.
 */
class LegacyQueryState
{
    /** @var (Closure(KenedoDatabase): array{mixed, array<array-key, mixed>|null, mixed})|null */
    protected ?Closure $reader = null;

    /** @var (Closure(KenedoDatabase, mixed, array<array-key, mixed>|null, mixed, int|null, int|null): void)|null */
    protected ?Closure $writer = null;

    /**
     * @return array{mixed, array<array-key, mixed>|null, mixed, int|null, int|null} What restore() takes: the query,
     *         its values, the last result, the last new id, the last count of changed rows
     */
    public function keep(KenedoDatabase $database): array
    {
        $this->reader ??= Closure::bind(
            static fn (KenedoDatabase $database): array => [$database->query, $database->queryParams, $database->result],
            null,
            KenedoDatabase::class
        );

        [$query, $values, $result] = ($this->reader)($database);

        // The two counts are asked, not read: after a query without values the old class asks the connection for
        // them, and the connection forgets them with the next statement
        return [$query, $values, $result, self::toCount($database->insertid()), self::toCount($database->getAffectedRows())];
    }

    /**
     * @param array{mixed, array<array-key, mixed>|null, mixed, int|null, int|null} $state What keep() gave
     */
    public function restore(KenedoDatabase $database, array $state): void
    {
        $this->writer ??= Closure::bind(
            static function (KenedoDatabase $database, mixed $query, ?array $values, mixed $result, ?int $insertId, ?int $affectedRows): void {
                $database->query = $query;
                $database->queryParams = $values;
                $database->result = $result;
                // Where the old class looks first for the two counts. Its next query sets them anew
                $database->lastStmtInsertId = $insertId;
                $database->lastStmtAffectedRows = $affectedRows;
            },
            null,
            KenedoDatabase::class
        );

        ($this->writer)($database, ...$state);
    }

    /**
     * @return int|null A count as the old class keeps it; null (ask the connection) for what is none
     */
    protected static function toCount(mixed $count): ?int
    {
        if (\is_int($count)) {
            return $count;
        }

        // The connection gives a count beyond the largest whole number as text
        return (\is_string($count) && \is_numeric($count)) ? (int) $count : null;
    }
}
