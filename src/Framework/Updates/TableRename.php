<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

use KLog;
use Rovexo\CbxCore\Framework\Cache\CachePurge;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaConnection;
use Rovexo\CbxCore\Framework\Database\Schema\TableCharsets;
use Rovexo\CbxCore\Framework\Database\Schema\TableNamesCheck;
use Rovexo\CbxCore\Framework\Database\Schema\TableNamesFinding;
use Rovexo\CbxCore\Framework\Database\Schema\ViewsAndTriggersCheck;
use Rovexo\CbxCore\Framework\Database\Schema\ViewsAndTriggersFinding;
use Rovexo\CbxCore\Framework\Database\TableNames;
use Throwable;

/**
 * Gives the component's tables their new names: `configbox_...` and `cbcheckout_...` become `cbx_...`, by the
 * list in `compat/table-names.php` and the store's own pairs (`<customization>/database/table_names.php`).
 *
 * The work of ONE update script, which calls run(). It is safe to run again from any state:
 *
 * - every table has its new name already: nothing is renamed
 * - every table has its old name: the normal case
 * - some old, some new (a rename that broke off, which MySQL 8 does not leave but MySQL 5.7 and MariaDB before
 *   10.6 can): the pairs that are still old are renamed
 * - a pair is there under BOTH names and both hold rows (a backup from before the rename restored on top of a
 *   renamed database, a table of the store's under a new name): it STOPS. Nothing is dropped and nothing is
 *   merged - which of the two holds the store's data is a person's decision
 *
 * All renames are one RENAME TABLE statement: other connections see either all old or all new names, and the
 * server takes all of it back when one rename fails. It moves no rows; it needs the tables for itself for a
 * moment. On a busy store it must not wait long for that - every statement on these tables queues behind the
 * waiting rename - so it waits a few seconds, tries again a few times, and then gives up with nothing renamed.
 *
 * The statements go out with the names as written (`SchemaConnection::asWritten()`): translated,
 * `RENAME TABLE old TO new` would name one table twice.
 *
 * VIEWS of the store that name a renamed table are made again with the new names, after the rename: a view
 * keeps the names it was made with and would fail from the rename on. `CREATE OR REPLACE` with what
 * `SHOW CREATE VIEW` gives, the names changed and nothing else - the algorithm, `SQL SECURITY`, the list of
 * columns and the DEFINER stay. The definer is not replaced by the connection's account: under
 * `SQL SECURITY DEFINER` it decides with whose rights the view reads, and that is not the update's to change.
 * So a view of another account that the connection may not make (error 1227) is not made again. That, like
 * every view the server refuses, does not stop the update: the view is reported with the server's message and
 * the statement to run by hand, in the upgrade log, in `configbox:migrate` and on the dashboard.
 *
 * TRIGGERS are left as they are. A trigger moves with its table; one whose statements name another renamed
 * table by its old name fails when it fires. It is reported the same way and not changed: MySQL cannot replace
 * a trigger in one statement, and a trigger that is dropped and not made again loses what it did without a
 * word, where one that fails says so.
 *
 * AFTER the rename a small table stays under the old name of the system variables. A release from before the
 * rename that is started on this database would otherwise find no version and no tables of its own, and install
 * a new, empty store beside the data. The table tells it: a newer version than yours was here, and updates are
 * stopped. It then fails on the first table it misses, which is the right outcome for code that cannot run here.
 */
class TableRename
{
    /** Seconds one RENAME TABLE waits for the tables before it gives up */
    protected const LOCK_WAIT_SECONDS = 5;

    /** How often the rename is tried when the tables are busy */
    protected const ATTEMPTS = 3;

    /** Seconds between two tries */
    protected const PAUSE_SECONDS = 2;

    /** What an empty table that stood in the way under a new name is called afterwards */
    protected const ASIDE_SUFFIX = '_empty_twin';

    /** @var list<string> Views the server refused right after the rename; finish() tries them again */
    protected array $viewsLeft = [];

    public function __construct(
        protected TableNamesCheck $check,
        protected TableNames $names,
        protected SchemaConnection $connection,
        protected CachePurge $cache,
        protected ViewsAndTriggersCheck $viewsAndTriggers,
        protected UpdateNotes $notes,
    ) {
    }

    /**
     * @param string $version The version of the update script that calls: what the table for old releases says
     *                        the installation is at
     * @throws TableRenameStopped When a person has to look first, or the tables stayed busy. Nothing was renamed
     */
    public function run(string $version): TableRenameResult
    {
        $finding = $this->check->look();

        if ($finding->getGeneration() === TableNamesFinding::NONE) {
            // A database without the component's tables: nothing to rename, and no version to leave for old releases
            return new TableRenameResult([], [], [], false);
        }

        [$renames, $aside, $left] = $this->plan($finding);

        if ($renames !== []) {
            $this->rename($renames);
        }

        // From here the database has the new names: the next statement must ask for the generation again, and a
        // kept prepared statement names a table that is gone. Before anything else is sent.
        $this->names->forget();
        $this->connection->forgetKeptStatements();

        $madeTableForOldReleases = $this->leaveTableForOldReleases($version);

        // The entries were made by statements with the old names of the tables as their keys; those keys stay, but
        // what a process kept about the schema (columns, kept statements of other requests) does not
        $this->cache->purge();

        // What the store has around the tables: its views are made again, its triggers are looked at
        $found = $this->lookAtViewsAndTriggers();
        [$viewsMadeAgain, $viewsNotMadeAgain] = $this->makeViewsAgain($found->views);

        $result = new TableRenameResult($renames, $aside, $left, $madeTableForOldReleases, $viewsMadeAgain, $viewsNotMadeAgain, $found->viewsNotRead, $found->triggers);
        KLog::log($result->toText(\count($finding->new)), 'upgrade');

        if ($viewsMadeAgain !== []) {
            $this->notes->add($result->getViewsMadeAgainText());
        }

        // A later script can bring what a view needs (a column, a table): said by finish(), when all have run
        $this->viewsLeft = \array_keys($viewsNotMadeAgain);
        $this->report((new TableRenameResult([], [], [], false, [], [], $found->viewsNotRead, $found->triggers))->getProblems());

        if ($this->viewsLeft !== []) {
            KLog::log('Table names: not made again yet, tried once more when the updates have run: ' . \implode(', ', $this->viewsLeft) . '.', 'upgrade');
        }

        return $result;
    }

    /**
     * After the last update script (Updates calls it, also when a script failed): tries the views again that were
     * refused right after the rename, and says which ones are left for a person. A view that names no old table any
     * more, because a script of the store made it again, is fine. Never throws: the updates are done by now.
     */
    public function finish(): void
    {
        $left = \array_flip($this->viewsLeft);
        $this->viewsLeft = [];

        if ($left === []) {
            return;
        }

        try {
            [$made, $notMade] = $this->makeViewsAgain(\array_intersect_key($this->lookAtViewsAndTriggers()->views, $left));
        } catch (Throwable $failure) {
            $this->report(['Table names: the views ' . \implode(', ', \array_keys($left)) . ' could not be looked at again (' . $failure->getMessage() . '). The dashboard\'s health check says whether they are fine.']);

            return;
        }

        $result = new TableRenameResult([], [], [], false, $made, $notMade);

        if ($made !== []) {
            KLog::log($result->getViewsMadeAgainText(), 'upgrade');
            $this->notes->add($result->getViewsMadeAgainText());
        }

        $this->report($result->getProblems());
    }

    /**
     * @param list<string> $problems
     */
    protected function report(array $problems): void
    {
        foreach ($problems as $problem) {
            KLog::log($problem, 'upgrade_errors');
            $this->notes->add($problem, UpdateNotes::WARNING);
        }
    }

    /**
     * Gives tables that have a `cbx_` name already the name the list has for them today: for a pair whose new
     * name was changed after databases had been renamed with the earlier one (update script `3.8.830`:
     * `cbx_parts` became `cbx_bom_parts`).
     *
     * A table is renamed when it is there under the earlier name and not under today's. Where both are there
     * nothing is done and the log says so; where the earlier one is not there, there is nothing to do - the
     * case of every database that was renamed with today's list. Waits and tries like the rename itself, and
     * can run again. Foreign keys follow the table.
     *
     * @param array<string, string> $names The earlier name => the name of today, both without the prefix
     * @return array<string, string> The renames that were made: the table as it was => the table as it is now
     * @throws TableRenameStopped When the tables stayed busy, or the server refused. Nothing was renamed
     */
    public function correct(array $names): array
    {
        $prefix = $this->connection->getPrefix();
        $tables = [];

        foreach ($names as $earlier => $today) {
            $tables[] = $prefix . $earlier;
            $tables[] = $prefix . $today;
        }

        $present = $this->connection->asWritten(fn (): array => $this->getPresent($tables));
        $present = \is_array($present) ? $present : [];
        $renames = [];

        foreach ($names as $earlier => $today) {
            if (!isset($present[$prefix . $earlier])) {
                continue;
            }

            if (isset($present[$prefix . $today])) {
                $text = 'Table names: ' . $prefix . $earlier . ' was NOT renamed to ' . $prefix . $today . ': both tables are there. The store works with '
                    . $prefix . $today . '. Decide which of the two holds the data and drop the other.';
                KLog::log($text, 'upgrade_errors');
                $this->notes->add($text, UpdateNotes::WARNING);

                continue;
            }

            $renames[$prefix . $earlier] = $prefix . $today;
        }

        if ($renames === []) {
            return [];
        }

        $this->rename($renames);

        // As after the rename itself: kept statements name a table that is gone, and so may what the cache holds
        $this->names->forget();
        $this->connection->forgetKeptStatements();
        $this->cache->purge();

        $done = [];

        foreach ($renames as $from => $to) {
            $done[] = $from . ' to ' . $to;
        }

        KLog::log('Table names: ' . \implode(', ', $done) . ' renamed (the list has another new name for it than the one this database was renamed with).', 'upgrade');

        return $renames;
    }

    /**
     * The tables have their new names by now: a look at the views and triggers that fails must not make the
     * update fail. It is logged, and the dashboard's health check looks again.
     */
    protected function lookAtViewsAndTriggers(): ViewsAndTriggersFinding
    {
        try {
            return $this->viewsAndTriggers->look();
        } catch (Throwable $failure) {
            $text = 'Table names: the views and triggers of this database could not be looked at (' . $failure->getMessage()
                . '). A view that names a table by its old name fails until it is made again with the cbx_ names.';
            KLog::log($text, 'upgrade_errors');
            $this->notes->add($text, UpdateNotes::WARNING);

            return new ViewsAndTriggersFinding([], [], []);
        }
    }

    /**
     * Makes views again with the new names of the tables they name.
     *
     * A view may read another view that is made again in the same run, and the server refuses a view on a view
     * that does not work yet. So what was refused is tried again as long as a round makes one more view; what is
     * still refused then is reported. A refused `CREATE OR REPLACE VIEW` leaves the view as it was.
     *
     * @param array<string, string> $views View => the statement that makes it again; an empty text where the
     *                                     database gave none
     * @return array{0: list<string>, 1: array<string, array{message: string, statement: string}>} The views
     *         made again, and those that were not, with what the server said and the statement to run by hand
     */
    protected function makeViewsAgain(array $views): array
    {
        $made = [];
        $failures = [];
        $open = [];

        foreach ($views as $view => $statement) {
            if ($statement === '') {
                $failures[$view] = ['message' => 'The database gave no statement for it (SHOW CREATE VIEW).', 'statement' => ''];
            } elseif (\str_contains($statement, '#__')) {
                // The database class would put the prefix in the place of #__, also in a text the view gives out
                $failures[$view] = ['message' => 'Its definition contains the characters #__, which the component cannot send unchanged.', 'statement' => $statement];
            } else {
                $open[$view] = $statement;
            }
        }

        do {
            $madeInThisRound = 0;

            foreach ($open as $view => $statement) {
                try {
                    $this->connection->asWritten(function () use ($statement): void {
                        $this->connection->run($statement);
                    });
                } catch (Throwable $failure) {
                    $failures[$view] = ['message' => \rtrim($failure->getMessage(), '. ') . '.', 'statement' => $statement];

                    continue;
                }

                $made[] = $view;
                $madeInThisRound++;
                unset($open[$view], $failures[$view]);
            }
        } while ($madeInThisRound > 0 && $open !== []);

        \sort($made);
        \ksort($failures);

        return [$made, $failures];
    }

    /**
     * @return array{0: array<string, string>, 1: list<string>, 2: list<string>} The renames to make, in order (the
     *         table as it is => the table as it will be), the empty tables that are moved out of the way among
     *         them (by their new name), and the old tables that are left because their pair has both names
     * @throws TableRenameStopped When a pair has both names and both hold rows
     */
    protected function plan(TableNamesFinding $finding): array
    {
        $pairs = $this->names->getPairs();
        $prefix = $finding->prefix;
        $renames = [];
        $aside = [];
        $left = [];
        $inTheWay = [];

        foreach ($finding->both as $oldName => [$oldTable, $newTable]) {
            if (!$this->check->hasRows($oldTable)) {
                // Nothing in the old one: the pair counts as renamed. The empty table is left for a person to drop
                $left[] = $oldTable;

                continue;
            }

            if ($this->check->hasRows($newTable)) {
                $inTheWay[] = $oldTable . ' / ' . $newTable;

                continue;
            }

            // An empty table under the new name beside the old one with the data: moved aside, not dropped
            $renames[$newTable] = $newTable . self::ASIDE_SUFFIX;
            $renames[$oldTable] = $prefix . $pairs[$oldName];
            $aside[] = $newTable . self::ASIDE_SUFFIX;
        }

        if ($inTheWay !== []) {
            throw new TableRenameStopped(
                'The tables were NOT renamed: ' . \count($inTheWay) . ' of them are in the database twice, under the old and under the new name, '
                . 'and both hold rows (' . self::listed($inTheWay) . '). That is what a backup from before the rename leaves when it is restored '
                . 'on top of the current database. The store works with the cbx_ tables. Decide which of the two sets is the current one and drop '
                . 'the other (or empty the database and restore the backup into it), then run the updates again: configbox:migrate --clear-failed-flag.'
            );
        }

        foreach ($finding->old as $oldName => $oldTable) {
            $renames[$oldTable] = $prefix . $pairs[$oldName];
        }

        return [$renames, $aside, $left];
    }

    /**
     * @param array<string, string> $renames The table as it is => the table as it will be, in order
     * @throws TableRenameStopped When the tables stayed busy, or the server refused the rename
     */
    protected function rename(array $renames): void
    {
        $parts = [];

        foreach ($renames as $from => $to) {
            $parts[] = $this->connection->quoteName($from) . ' TO ' . $this->connection->quoteName($to);
        }

        $statement = 'RENAME TABLE ' . \implode(', ', $parts);

        $this->connection->asWritten(function () use ($statement, $renames): void {
            $before = $this->connection->getValue('SELECT @@SESSION.lock_wait_timeout');
            $this->connection->run('SET SESSION lock_wait_timeout = ' . self::LOCK_WAIT_SECONDS);

            try {
                for ($attempt = 1; ; $attempt++) {
                    try {
                        $this->connection->run($statement);

                        return;
                    } catch (Throwable $failure) {
                        if (!$this->isLockWaitTimeout($failure)) {
                            throw new TableRenameStopped(
                                'The tables were NOT renamed: the database refused to rename ' . \count($renames) . ' tables (' . $failure->getMessage()
                                . '). The server takes back all of a RENAME TABLE that fails, so every table has the name it had.',
                                0,
                                $failure
                            );
                        }

                        if ($attempt >= self::ATTEMPTS) {
                            throw new TableRenameStopped(
                                'The tables were NOT renamed: they were in use, and the rename gave up after ' . self::ATTEMPTS . ' tries of '
                                . self::LOCK_WAIT_SECONDS . ' seconds so that the store is not held up. Nothing was changed. A long report, export or '
                                . 'an open transaction on a ConfigBox table blocks it; run the updates again at a quiet moment: '
                                . 'configbox:migrate --clear-failed-flag.',
                                0,
                                $failure
                            );
                        }

                        $this->pause(self::PAUSE_SECONDS);
                    }
                }
            } finally {
                if ($before !== null && \ctype_digit($before)) {
                    $this->connection->run('SET SESSION lock_wait_timeout = ' . $before);
                }
            }
        });
    }

    /**
     * Leaves the table for releases from before the rename under the old name of the system variables: their
     * version (at least their own, so that none of their scripts is pending) and the stop of all updates with
     * its reason. Made again when somebody dropped it.
     *
     * @return bool Whether the table was made now; false when it was there, and when the database has no renamed
     *              table of the system variables to speak for
     */
    protected function leaveTableForOldReleases(string $version): bool
    {
        [$old, $new] = $this->names->getSystemVariablesNames();

        $made = $this->connection->asWritten(function () use ($old, $new, $version): bool {
            $prefix = $this->connection->getPrefix();
            $present = $this->getPresent([$prefix . $old, $prefix . $new]);

            if (!isset($present[$prefix . $new])) {
                return false;
            }

            $table = $this->connection->quoteName($prefix . $old);
            $isThere = isset($present[$prefix . $old]);

            if ($isThere && $this->connection->getValue('SELECT `value` FROM ' . $table . " WHERE `key` = '" . TableNamesCheck::TABLE_FOR_OLD_RELEASES_KEY . "'") !== null) {
                return false;
            }

            if ($isThere && $this->check->hasRows($prefix . $old)) {
                // A table with rows that is not ours to write into: plan() stops before this can be reached
                return false;
            }

            $this->connection->run('
                CREATE TABLE IF NOT EXISTS ' . $table . ' (
                  `key` varchar(128) NOT NULL,
                  `value` text NOT NULL,
                  PRIMARY KEY (`key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=' . TableCharsets::TARGET_CHARSET . ' COLLATE=' . TableCharsets::TARGET_COLLATION);

            $rows = [
                TableNamesCheck::TABLE_FOR_OLD_RELEASES_KEY => $version,
                'latest_update_version' => $version,
                'failed_update_detected' => '1',
                'failed_update_script' => 'table names',
                'failed_update_error' => 'The tables of this database were renamed from configbox_... and cbcheckout_... to cbx_... by a newer version of ConfigBox ('
                    . $version . '). This version cannot work with them. Install the newer version again, or restore the backup from before the upgrade into an emptied database.',
            ];

            // What the store's own series is at, so that an old release has none of the store's scripts pending either
            $customizationVersion = $this->connection->getValue('SELECT `value` FROM ' . $this->connection->quoteName($prefix . $new) . " WHERE `key` = 'latest_customization_update_version'");

            if ($customizationVersion !== null) {
                $rows['latest_customization_update_version'] = $customizationVersion;
            }

            $values = [];

            foreach ($rows as $key => $value) {
                $values[] = "('" . $this->connection->escape($key) . "', '" . $this->connection->escape($value) . "')";
            }

            $this->connection->run('REPLACE INTO ' . $table . ' (`key`, `value`) VALUES ' . \implode(', ', $values));

            return true;
        });

        return $made === true;
    }

    /**
     * @param list<string> $tables As the database has them
     * @return array<string, true> Those that are there
     */
    protected function getPresent(array $tables): array
    {
        $quoted = [];

        foreach ($tables as $table) {
            $quoted[] = "'" . $this->connection->escape($table) . "'";
        }

        $present = [];

        foreach ($this->connection->getColumn('
            SELECT `TABLE_NAME`
            FROM `information_schema`.`TABLES`
            WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` IN (' . \implode(', ', $quoted) . ')') as $name) {
            foreach ($tables as $table) {
                if (\strcasecmp($table, (string) $name) === 0) {
                    $present[$table] = true;
                }
            }
        }

        return $present;
    }

    protected function isLockWaitTimeout(Throwable $failure): bool
    {
        // 1205: Lock wait timeout exceeded. The old class throws the driver's exception where the host switched
        // that on, and an Exception with the server's message elsewhere
        return $failure->getCode() === 1205 || \str_contains($failure->getMessage(), 'Lock wait timeout');
    }

    protected function pause(int $seconds): void
    {
        \sleep($seconds);
    }

    /**
     * @param list<string> $names
     * @return string The first ten, and how many more there are
     */
    protected static function listed(array $names): string
    {
        $shown = \array_slice($names, 0, 10);
        $more = \count($names) - \count($shown);

        return \implode(', ', $shown) . (($more > 0) ? ' and ' . $more . ' more' : '');
    }
}
