<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\HostQueries;
use Rovexo\CbxCore\Framework\Platform\SentQuery;
use Throwable;

/**
 * Tells a host that wants to hear of the statements (HostQueries) which ones were sent.
 */
class QueryReports
{
    /** false: the host brings none. null: not looked yet */
    protected HostQueries|false|null $listener = null;

    /** Its own statements, and those sent while it is made, are not told */
    protected bool $isBusy = false;

    public function areWanted(): bool
    {
        if ($this->isBusy) {
            return false;
        }

        return ($this->listener ??= $this->findListener()) !== false;
    }

    public function tell(SentQuery $query): void
    {
        if (!$this->areWanted() || !$this->listener instanceof HostQueries) {
            return;
        }

        $this->isBusy = true;

        try {
            $this->listener->querySent($query);
        } catch (Throwable) {
            // Who watches does not stop the work
        } finally {
            $this->isBusy = false;
        }
    }

    protected function findListener(): HostQueries|false
    {
        $this->isBusy = true;

        try {
            return Cbx::container()->has(HostQueries::class) ? Cbx::get(HostQueries::class) : false;
        } finally {
            $this->isBusy = false;
        }
    }
}
