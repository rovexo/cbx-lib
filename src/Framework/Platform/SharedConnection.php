<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use mysqli;
use PDO;

/**
 * The host's own database connection, for a host on which CBX is to work on it instead of opening one of its own.
 *
 * What the host writes in a transaction CBX sees before the commit, and the other way round; a rollback of the host
 * takes back what CBX wrote. One level of a transaction of CBX is one level of the host's: begin(), commit() and
 * rollBack() are the host's own methods for it, which count the levels and make savepoints of the inner ones.
 *
 * Only where the host brings a class. Without one CBX opens a connection with DatabaseAccess, which is needed here too:
 * it has the prefix of the tables.
 *
 * What the connection has to be like - its character set, its SQL mode - is in
 * Framework\Database\Shared\ConnectionNeeds. CBX does not change it, and says what does not fit.
 *
 * A statement that changes a table (CREATE, ALTER, TRUNCATE) ends a transaction, whoever began it. CBX's updates
 * do not start while one is open.
 */
interface SharedConnection
{
    /**
     * Asked for with every statement, so it is a plain getter. A host that has connected anew gives the new one.
     */
    public function getConnection(): PDO|mysqli;

    /**
     * @return bool Whether a transaction is open, whoever began it. false also after a rollBack() that found the whole
     *              transaction gone: CBX then sends nothing more until its own levels are closed
     */
    public function isInTransaction(): bool;

    /**
     * Begins a transaction, or a level inside the one that is open.
     */
    public function begin(): void;

    /**
     * Keeps the changes of the innermost level. Nothing is final before the outermost one is committed.
     */
    public function commit(): void;

    /**
     * Takes back the changes of the innermost level.
     *
     * After a deadlock the server has rolled back the whole transaction by itself, savepoints included. Then either all
     * levels are counted off or only this one, but it does not fail because the server knows no such savepoint.
     */
    public function rollBack(): void;

    /**
     * Does something once what is written now is final: after the commit of the outermost level, and never when the
     * level that is open now, or one around it, is rolled back. At once when no transaction is open.
     *
     * @param callable(): void $work
     */
    public function afterCommit(callable $work): void;

    /**
     * Does something when the outermost level has ended, one way or the other. Called only while a transaction is open.
     *
     * @param callable(): void $work
     */
    public function afterTransaction(callable $work): void;
}
