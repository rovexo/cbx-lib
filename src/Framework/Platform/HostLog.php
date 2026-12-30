<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use Rovexo\CbxCore\Framework\Logging\LogLine;

/**
 * Gets each line CBX logs, for a host that keeps its logs somewhere of its own: a log service, the output of a
 * container.
 *
 * Only where the host brings a class: there is no default, and CBX writes its files.
 */
interface HostLog
{
    /**
     * A line logged while this works goes to the file only, and so does a line for which it throws.
     *
     * @return bool true: the host has kept the line, and CBX does not write it to its file. false: it is written there
     *              as well
     */
    public function keepLine(LogLine $line): bool;
}
