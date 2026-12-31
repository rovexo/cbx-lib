<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

use Closure;
use ConfigboxUpdateHelper;
use KLog;
use LogicException;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaConnection;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Throwable;

/**
 * Brings the database to the version of the code: a fresh install where there is nothing, then every update
 * script that has not run, the component's first and the store's after them.
 *
 * `apply()` is the one call. The component makes it at the start of every request and console command (the
 * observer of `onConfigboxInitialized`; on Magento the module's setup makes it instead), and a host that wants to
 * choose the moment itself makes the same call. It guards itself:
 *
 * - nothing pending - the case of nearly every request - costs a few reads and no lock;
 * - one process applies, the others go on without waiting (UpdateLock);
 * - a script that fails stops all updates until a person clears the stop (UpdateFreeze), and the failure is
 *   thrown on to whoever called.
 *
 * Scripts have no transaction: each must be safe to run again after it broke off half way.
 */
class Updates
{
    /** Update work was applied */
    public const DONE = 'done';

    /** The installation is up to date */
    public const NOTHING_PENDING = 'nothing_pending';

    /** Another process holds the lock and is applying the updates right now */
    public const BUSY = 'busy';

    /** A script failed earlier; nothing runs until the stop is cleared */
    public const FROZEN = 'frozen';

    public function __construct(
        protected SystemVariablesTable $table,
        protected DataFolderAccessRules $accessRules,
        protected UpdateFreeze $freeze,
        protected UpdateTracks $tracks,
        protected UpdateScripts $scripts,
        protected UpdateLock $lock,
        protected FreshInstall $freshInstall,
        protected UpdateProgress $progress,
        protected SchemaConnection $connection,
        protected RetiredFiles $retiredFiles,
        protected SchemaReader $schema,
        protected SystemVariables $variables,
        protected TableRename $tableRename,
    ) {
    }

    /**
     * Whether the database may be in between two versions right now: scripts have not run yet - another process may be
     * at them -, or one failed earlier. The same on every host, whoever applies the updates there.
     */
    public function isUnfinished(): bool
    {
        return $this->freeze->isFrozen() || $this->arePending();
    }

    /**
     * Whether nothing is left to do, seen with one statement: no update has failed, and every series is at its newest
     * script. The rest of the request knows it then (UpdateProgress::isUpToDate()), and what needs a finished database
     * can rely on it: that a table is there is kept in the cache only then.
     *
     * apply() asks this first. A host that applies the updates in a step of its own (Runtime::applyUpdatesAtBoot(false))
     * calls it once at the start of a request.
     *
     * @return bool False: something is pending or stopped - or it takes more than one look; isUnfinished() knows
     */
    public function confirmUpToDate(): bool
    {
        $tracks = $this->tracks->getAll();
        $keys = [UpdateFreeze::VARIABLE];

        foreach ($tracks as $track) {
            $keys[] = $track->versionKey;
        }

        $kept = $this->variables->getMany($keys);

        if (($kept[UpdateFreeze::VARIABLE] ?? '') === '1' || \in_array($kept[$this->tracks->getCore()->versionKey] ?? '', ['', '0'], true)) {
            return false;
        }

        foreach ($tracks as $track) {
            $newest = $this->scripts->getNewestVersion($track->directory);

            if ($newest !== null && \version_compare($newest, $kept[$track->versionKey] ?? '0.0.0', 'gt')) {
                return false;
            }
        }

        $this->progress->setUpToDate(true);

        return true;
    }

    /**
     * Applies what is pending, now.
     *
     * @return string What happened: DONE, NOTHING_PENDING, BUSY or FROZEN. The request's own call does not look at
     *                it; the console command tells the operator.
     * @throws Throwable What a script threw, after the stop was set and the failure logged
     */
    #[LegacyName('ConfigboxUpdateHelper::applyUpdates')]
    public function apply(): string
    {
        $this->progress->setUpToDate(false);
        $this->table->ensure();

        // A few file checks. Before the question whether anything is pending, on purpose: the rules protect data/
        // whatever the state of the updates is.
        $this->accessRules->ensure();

        // ..and the files an earlier version left behind go, once per state of the list of them
        $this->retiredFiles->removeOnce();

        if ($this->confirmUpToDate()) {
            return self::NOTHING_PENDING;
        }

        if ($this->freeze->isFrozen()) {
            return self::FROZEN;
        }

        if (!$this->arePending()) {
            $this->progress->setUpToDate(true);

            return self::NOTHING_PENDING;
        }

        if ($this->connection->isInHostTransaction()) {
            throw new LogicException('The updates of CBX change tables, which ends a transaction. The application has one open on this connection, so they do not start.');
        }

        // There is work, and one process may do it. The others say so in the log: a silent skip here has cost real
        // time to find.
        if (!$this->lock->acquire()) {
            KLog::log('Update work is pending, but another process holds the update lock and is applying it. Skipping - this run will find nothing pending once the other process is done.', 'upgrade');

            return self::BUSY;
        }

        // Whoever does the work - the installer, the page after an upload, a visitor - must not be stopped half
        // way through a script: not by the host's time limit (a store coming from 3.4 runs some 250 scripts) and
        // not by the browser going away. A host may have switched either function off.
        if (\function_exists('set_time_limit')) {
            @\set_time_limit(0);
        }
        if (\function_exists('ignore_user_abort')) {
            @\ignore_user_abort(true);
        }

        try {
            // Asked again now that the lock is ours: the process we ran against may just have finished the work
            if (!$this->arePending()) {
                $this->progress->setUpToDate(true);

                return self::NOTHING_PENDING;
            }

            if ($this->freshInstall->isPossible()) {
                $this->freshInstall->install();
            }

            // Every series is listed before the first script runs
            $pending = [];
            $count = 0;

            foreach ($this->tracks->getAll() as $track) {
                $files = $this->scripts->getPending($track->directory, $track->versionKey);
                $pending[] = [$files, $track->versionKey];
                $count += \count($files);
            }

            if ($count > 0) {
                foreach ($pending as [$files, $versionKey]) {
                    $this->runScripts($files, $versionKey);
                }
            }

            $this->progress->setUpToDate(true);

            return self::DONE;
        } catch (Throwable $failure) {
            $this->freeze->freeze($this->progress->getScript(), $failure);

            throw $failure;
        } finally {
            $this->tableRename->finish();
            $this->schema->forget();
            $this->lock->release();
        }
    }

    /**
     * Whether there is update work: a database without the component, or scripts of a series that have not run.
     * Cheap - a few system variables and the remembered lists of scripts, no lock.
     *
     * Asked anew each time: another process may have applied the work since the last answer.
     *
     * @phpstan-impure
     */
    #[LegacyName('ConfigboxUpdateHelper::updatesArePending')]
    public function arePending(): bool
    {
        if ($this->freshInstall->isPossible()) {
            return true;
        }

        foreach ($this->tracks->getAll() as $track) {
            if ($this->scripts->getPending($track->directory, $track->versionKey) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Runs scripts one after the other and says after each that its series has reached its version.
     *
     * Not for a caller to use by itself: apply() holds the lock around it and handles a failure. It is public
     * because the old class's method of this job forwards here.
     *
     * @param list<string> $files Full paths, in the order to run them
     * @param string $versionKey The system variable of the series
     */
    #[LegacyName('ConfigboxUpdateHelper::runUpdateScripts')]
    public function runScripts(array $files, string $versionKey): void
    {
        // Scripts get the setting they were written in. Every script was written and shipped while the connection
        // ran with an empty SQL mode, and several rely on it (GROUP BY as before 5.7, dates of zeros); a fresh
        // install runs ALL of them. The connection is strict by now, so the lax mode is put back for the scripts
        // and the strict one after them: the one the connection set for its server (on MariaDB it is without
        // ONLY_FULL_GROUP_BY, see KenedoDatabase::getSqlModeFor()).
        $strictMode = $this->connection->getSessionSqlMode();

        $this->connection->run("SET SESSION sql_mode = ''");

        ($this->getScriptScope())($files, $versionKey, $this->progress);

        // Back to the strict mode for whatever comes after the updates in this request
        $this->connection->run("SET SESSION sql_mode = '" . $strictMode . "'");
    }

    /**
     * The loop over the scripts, as the scope a script runs in.
     *
     * A script is a plain file that is included, and several hundred shipped ones rely on where: on the variables
     * of the loop (`$db` most of all, which older scripts use without making it) and on variables an earlier script
     * of the same run left behind. So the loop keeps the variable names it had as a method of the old class, the
     * old class is what `self` means in a script, and there is no `$this`. The one variable that is new carries a
     * name no script uses.
     *
     * @return Closure(list<string>, string, UpdateProgress): void
     */
    protected function getScriptScope(): Closure
    {
        return Closure::bind(
            static function (array $filesToProcess, string $keyLatestInstalledVersion, UpdateProgress $cbxUpdateProgress): void {
                $db = \KenedoPlatform::getDb();

                foreach ($filesToProcess as $fileToProcess) {
                    $version = \basename($fileToProcess, '.php');
                    $cbxUpdateProgress->scriptStarts($version, $fileToProcess, $keyLatestInstalledVersion);

                    require $fileToProcess;

                    // Both as the script left them
                    $cbxUpdateProgress->scriptEnded($version, $keyLatestInstalledVersion);
                }
            },
            null,
            ConfigboxUpdateHelper::class
        );
    }
}
