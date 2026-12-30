<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Logging;

use Rovexo\CbxCore\Framework\Platform\HostLog;
use Throwable;

/**
 * Hands a line of the log to the host. The log is written in the oddest moments, in error handlers too: whatever goes
 * wrong here, the line is in the file then.
 */
class LogHandover
{
    protected bool $busy = false;

    public function __construct(protected ?HostLog $host = null)
    {
    }

    /**
     * @return bool Whether the host has kept the line, and the file can go without it
     */
    public function handOver(LogLine $line): bool
    {
        if ($this->host === null || $this->busy) {
            return false;
        }

        $this->busy = true;

        try {
            return $this->host->keepLine($line);
        } catch (Throwable) {
            return false;
        } finally {
            $this->busy = false;
        }
    }
}
