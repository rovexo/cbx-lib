<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * Hears each statement CBX has sent to the database, for a host that shows or measures them: a query log, a profiler.
 * On CBX's own connection as on the host's.
 *
 * Only where the host brings a class: there is no default. It costs a call per statement, so bring it only while
 * somebody looks.
 */
interface HostQueries
{
    /**
     * A statement that ran, or that the database refused (SentQuery::hasFailed()). A refused one is in CBX's log of
     * database errors as well.
     *
     * Keep the report and write it later: a statement sent from here over the same connection would change what CBX
     * reads next (the new record's id, the number of rows). What this throws is ignored.
     */
    public function querySent(SentQuery $query): void;
}
