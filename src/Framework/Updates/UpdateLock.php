<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaConnection;

/**
 * Makes sure that one process at a time applies updates.
 *
 * It is a lock of the database server (GET_LOCK), not a marker file, for three reasons: asking and taking are
 * one step (between is_file() and touch() of a marker several requests could all start, and the one that lost
 * removed the winner's marker in the middle of its run); it is IN the database, the thing that is protected, so
 * it also holds between web servers that each have a tmp folder of their own; and the server lets it go when the
 * connection that holds it ends, so a killed process (out of memory, kill -9) can never block later runs the way
 * a marker left behind did.
 *
 * It belongs to the connection the statements go through - the same one the scripts use.
 */
class UpdateLock
{
    public function __construct(protected SchemaConnection $connection)
    {
    }

    /**
     * @return string The lock's name: a hash, to stay under the server's 64 characters, of the database and the
     *                table prefix - two installations on one server, or in one database under two prefixes, never
     *                block each other
     */
    #[LegacyName('ConfigboxUpdateHelper::getUpdateLockName')]
    public function getName(): string
    {
        return 'cb_updates_' . \md5($this->connection->getSchemaName() . '|' . $this->connection->getPrefix());
    }

    /**
     * Tries to become THE process that applies updates, without waiting: a request must not hang behind a long
     * run, and whoever has the lock is doing the work.
     *
     * @return bool False when another connection holds it
     */
    #[LegacyName('ConfigboxUpdateHelper::acquireUpdateLock')]
    public function acquire(): bool
    {
        return $this->connection->getValue("SELECT GET_LOCK('" . $this->connection->escape($this->getName()) . "', 0)") === '1';
    }

    #[LegacyName('ConfigboxUpdateHelper::releaseUpdateLock')]
    public function release(): void
    {
        $this->connection->getValue("SELECT RELEASE_LOCK('" . $this->connection->escape($this->getName()) . "')");
    }

    /**
     * Whether some connection holds the lock: updates are being applied right now, somewhere. That is no stuck
     * state to clear - the server lets the lock go when that connection ends. Said so that "nothing happens when
     * I run migrate" has a reason to show.
     */
    #[LegacyName('ConfigboxUpdateHelper::isUpdateLockHeld')]
    public function isHeld(): bool
    {
        $holder = $this->connection->getValue("SELECT IS_USED_LOCK('" . $this->connection->escape($this->getName()) . "')");

        return $holder !== null && $holder !== '';
    }
}
