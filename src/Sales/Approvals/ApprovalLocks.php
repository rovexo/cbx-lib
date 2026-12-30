<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use Rovexo\CbxCore\Framework\Database\Database;
use Throwable;

/**
 * The database lock a decision is made under, one per approval: of two people clicking at once the second
 * waits (ten seconds at most) and then reads what the first decided.
 */
class ApprovalLocks
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @return bool Whether the lock is held (a database without named locks decides without one)
     */
    public function take(string $name): bool
    {
        try {
            return (int) $this->database->getValue('SELECT GET_LOCK(?, 10)', [\substr($name, 0, 64)]) === 1;
        } catch (Throwable) {
            return false;
        }
    }

    public function release(string $name): void
    {
        try {
            $this->database->getValue('SELECT RELEASE_LOCK(?)', [\substr($name, 0, 64)]);
        } catch (Throwable) {
            // Released with the connection anyway
        }
    }
}
