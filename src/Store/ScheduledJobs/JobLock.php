<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\ScheduledJobs;

use Rovexo\CbxCore\Framework\Database\Database;
use Throwable;

/**
 * Lets one run of a scheduled job work at a time. On a slow server a crontab starts the next run while the last one
 * is still at work: the second would do the same work again, and the runs would pile up.
 *
 * It is a lock of the database server, so it holds between several web servers, and it is gone with the connection:
 * a run that was killed blocks nothing.
 */
class JobLock
{
    /** So long somebody who clicked a button waits for the run that is at work, in seconds */
    protected const WAIT = 10;

    public function __construct(protected Database $database, protected JobTriggers $triggers)
    {
    }

    /**
     * A run by the schedule or the cleanup does not wait: the next one comes anyway. One that somebody asked for does.
     *
     * @param string|null $trigger A trigger of the scheduled jobs; null: console on the command line, manual otherwise
     * @return bool False when another run of the job is at work. A database without named locks says true
     */
    public function take(string $jobKey, ?string $trigger = null): bool
    {
        $wait = (($trigger ?? $this->triggers->getDefault()) === JobTriggers::MANUAL) ? static::WAIT : 0;

        try {
            return (string) $this->database->getValue('SELECT GET_LOCK(' . $this->getNameSql() . ', ?)', [$this->database->getPrefix(), $jobKey, $wait]) !== '0';
        } catch (Throwable) {
            return true;
        }
    }

    public function release(string $jobKey): void
    {
        try {
            $this->database->getValue('SELECT RELEASE_LOCK(' . $this->getNameSql() . ')', [$this->database->getPrefix(), $jobKey]);
        } catch (Throwable) {
            // Released with the connection anyway
        }
    }

    /**
     * @return string A hash, to stay under the server's 64 characters: two shops on one server never block each other
     */
    protected function getNameSql(): string
    {
        return "CONCAT('cbx_job_', MD5(CONCAT(DATABASE(), '|', ?, '|', ?)))";
    }
}
