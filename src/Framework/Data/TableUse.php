<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Data;

/**
 * Which tables the statements of this request read and wrote.
 *
 * KenedoDatabase tells it every statement it runs. Two things come of that:
 * - what a save changed, so that the cache drops the entries that were made from those tables and
 *   keeps the rest (Cache::invalidateChanges())
 * - what a piece of work read, between record() and stop(): the cache notes it with the entry that
 *   was built in that time (Cache::remember())
 *
 * Tables are named without the installation's prefix: 'configbox_products'.
 *
 * It reads the table names out of the statement's text, generously: every name with the prefix in a
 * statement counts, also the tables a write only reads from. Too many tables cost a little cache;
 * one too few would leave an entry out of date.
 */
class TableUse
{
    /** Statements that neither read nor change data: transactions, session settings, locks */
    protected const NEITHER = ['SET', 'START', 'BEGIN', 'COMMIT', 'ROLLBACK', 'SAVEPOINT', 'RELEASE', 'USE', 'LOCK', 'UNLOCK'];

    /** Statements that only read */
    protected const READS = ['SELECT', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN'];

    /** Statements that change the tables themselves */
    protected const SCHEMA = ['CREATE', 'ALTER', 'DROP', 'RENAME'];

    /** @var array<string, true> */
    protected array $written = [];

    /** How many statements may have changed a table itself (CREATE, ALTER, DROP, RENAME) */
    protected int $schemaChanges = 0;

    protected bool $unknownWrites = false;

    /** Whether a transaction is open: its changes are not final, and other requests do not see them yet */
    protected bool $inTransaction = false;

    /** @var array<string, true> Changes the cache was told of while their transaction was open */
    protected array $toldInTransaction = [];

    protected bool $toldUnknownInTransaction = false;

    protected bool $toTellAgain = false;

    /** @var list<array<string, true>> What each open recording has read, the innermost last */
    protected array $recordings = [];

    /**
     * @param string $sql The statement, with '#__' or the prefix itself before table names
     * @param string $prefix The installation's table prefix
     */
    public function observe(string $sql, string $prefix = ''): void
    {
        $start = strspn($sql, " \t\r\n(");
        $word = strtoupper(substr($sql, $start, strcspn($sql, " \t\r\n(;`", $start)));

        if (in_array($word, self::READS, true)) {
            if ($this->recordings !== []) {
                $last = count($this->recordings) - 1;
                foreach ($this->getTables($sql, $prefix) as $table) {
                    $this->recordings[$last][$table] = true;
                }
            }
            return;
        }

        if (in_array($word, self::NEITHER, true)) {
            $this->followTransaction($word, $sql);
            return;
        }

        // One that begins with a comment may be anything
        if (in_array($word, self::SCHEMA, true) || !ctype_alpha($word)) {
            $this->schemaChanges++;
        }

        $tables = $this->getTables($sql, $prefix);

        // A statement that changes something, of which no table can be told: anything may have changed
        if ($tables === []) {
            $this->unknownWrites = true;
        }

        foreach ($tables as $table) {
            $this->written[$table] = true;
        }
    }

    /**
     * @return int A number that grows with every statement that may have changed a table itself: who keeps what it
     *             knows of the schema compares it (Framework\Database\Schema\SchemaReader)
     */
    public function countSchemaChanges(): int
    {
        return $this->schemaChanges;
    }

    /**
     * Starts noting the tables that are read from now on. Recordings nest: what an inner one reads,
     * the outer ones have read too.
     */
    public function record(): void
    {
        $this->recordings[] = [];
    }

    /**
     * Ends the recording that record() started last.
     *
     * @return list<string> The tables read since
     */
    public function stop(): array
    {
        $read = array_pop($this->recordings) ?? [];

        if ($this->recordings !== []) {
            $this->recordings[count($this->recordings) - 1] += $read;
        }

        return array_keys($read);
    }

    public function isRecording(): bool
    {
        return $this->recordings !== [];
    }

    /**
     * For code that changes the component's tables without its database class - a host application's
     * own models, a queue job, an import by another program: says which tables it changed, so that the
     * cache leaves behind what was made from them (ConfigboxCacheHelper::purgeCacheAfterChanges()).
     *
     * @param list<string> $tables Table names without the installation's prefix ('configbox_products')
     */
    public function noteChangedElsewhere(array $tables): void
    {
        foreach ($tables as $table) {
            $this->written[$table] = true;
        }
    }

    /**
     * @return list<string> The tables this request has changed so far
     */
    public function getWritten(): array
    {
        return array_keys($this->written);
    }

    /**
     * @return bool Whether a statement changed something of which no table could be told
     */
    public function hasUnknownWrites(): bool
    {
        return $this->unknownWrites;
    }

    /**
     * Starts over with the changes: the cache has dealt with the ones so far.
     *
     * Inside a transaction that is not the end of it: until the commit another request reads the tables
     * as they were, and an entry it builds meanwhile would pass for current. So the changes are kept
     * and count again when the transaction ends (mustBeToldAgain()).
     */
    public function forgetWrites(): void
    {
        if ($this->inTransaction) {
            $this->toldInTransaction += $this->written;
            $this->toldUnknownInTransaction = $this->toldUnknownInTransaction || $this->unknownWrites;
        }

        $this->written = [];
        $this->unknownWrites = false;
        $this->toTellAgain = false;
    }

    /**
     * @return bool Whether this request has a transaction open: it reads the tables as they were when the
     *              transaction first read, with its own changes that may yet be taken back
     */
    public function isInTransaction(): bool
    {
        return $this->inTransaction;
    }

    /**
     * @return bool Whether a transaction has ended whose changes the cache was told of while it was open:
     *              the cache has to be told again now (ConfigboxCacheHelper::purgeCacheAfterChanges())
     */
    public function mustBeToldAgain(): bool
    {
        return $this->toTellAgain;
    }

    /**
     * A transaction begins or ends. At its end, committed or rolled back, the changes the cache was told
     * of meanwhile are changes again: committed, other requests see them only now; rolled back, entries
     * this request built meanwhile hold what is gone.
     */
    protected function followTransaction(string $word, string $sql): void
    {
        if ($word === 'START' || $word === 'BEGIN') {
            $this->transactionBegan();
            return;
        }

        // Not: back to a savepoint, which leaves the transaction open
        $ends = $word === 'COMMIT' || ($word === 'ROLLBACK' && preg_match('/^\W*ROLLBACK\s+TO\b/i', $sql) !== 1);

        if ($ends) {
            $this->transactionEnded();
        }
    }

    /**
     * For a transaction whose statements do not come by here, because the host sends them.
     */
    public function transactionBegan(): void
    {
        $this->inTransaction = true;
    }

    /**
     * @see transactionBegan()
     */
    public function transactionEnded(): void
    {
        $this->inTransaction = false;

        if ($this->toldInTransaction !== [] || $this->toldUnknownInTransaction) {
            $this->written += $this->toldInTransaction;
            $this->unknownWrites = $this->unknownWrites || $this->toldUnknownInTransaction;
            $this->toTellAgain = true;
        }

        $this->toldInTransaction = [];
        $this->toldUnknownInTransaction = false;
    }

    /**
     * @return list<string> Every table the statement names, without the prefix
     */
    protected function getTables(string $sql, string $prefix): array
    {
        $pattern = ($prefix !== '')
            ? '/(?:#__|(?<![A-Za-z0-9_])' . preg_quote($prefix, '/') . ')([A-Za-z0-9_]+)/'
            : '/#__([A-Za-z0-9_]+)/';

        if (preg_match_all($pattern, $sql, $matches) < 1) {
            return [];
        }

        return array_values(array_unique(array_map('strtolower', $matches[1])));
    }
}
