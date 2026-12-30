<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\SystemVariables;

/**
 * How far an update run has come: which script is running right now, and the version a series has reached.
 *
 * The script in progress is kept from the moment before it starts until it is through. It stays when the script
 * throws, so that the failure can name it - and it is the only trace of a failure nobody can catch: the process
 * killed in the middle of a script (out of memory, the time limit, a crash in an extension). The line logged
 * before the script is then the last record of what was running.
 *
 * Kept for the process, as the old class kept it: the settings ask during a script whether one is running, to
 * leave a table or a column alone that a later script will make (Store\Settings\SettingsInSideTables).
 */
class UpdateProgress
{
    /** The script that is running, or the one that threw; null between scripts and outside a run */
    protected ?string $script = null;

    /** Whether this process has applied what was pending, or found that nothing is */
    protected bool $upToDate = false;

    public function __construct(protected SystemVariables $variables)
    {
    }

    /**
     * @return string|null The version of the update script that is running or that threw (for a fresh install the
     *                     step, 'fresh-install 3.6.3_dml.php'); null when none is
     */
    #[LegacyName('ConfigboxUpdateHelper::getScriptInProgress')]
    public function getScript(): ?string
    {
        return $this->script;
    }

    /**
     * Names what runs from now on, for work that is not a script of a series (the steps of a fresh install).
     */
    public function setScript(?string $script): void
    {
        $this->script = $script;
    }

    /**
     * Whether the database is known to be at the version of the files. False also means: nobody has looked yet.
     */
    public function isUpToDate(): bool
    {
        return $this->upToDate;
    }

    /**
     * For Updates::apply(), which knows.
     */
    public function setUpToDate(bool $upToDate): void
    {
        $this->upToDate = $upToDate;
    }

    /**
     * A script of a series is about to run.
     */
    public function scriptStarts(string $version, string $file, string $versionKey): void
    {
        $this->script = $version;

        // Logged BEFORE the run, on purpose: when the script kills the process there is no after
        KLog::log('Running update script "' . $version . '" (' . $versionKey . ') from ' . $file, 'upgrade_errors');
    }

    /**
     * A script of a series ran through: the series is at its version now.
     *
     * Both values come back from the script's own scope, where a script can have changed them (2.4.0 uses a
     * variable `$version` of its own). What they are then is what is kept, as it always was - the next script
     * that runs through puts the right version there again.
     */
    public function scriptEnded(mixed $version, mixed $versionKey): void
    {
        $version = self::toText($version);
        $versionKey = self::toText($versionKey);

        $this->moveTo($versionKey, $version);
        KLog::log('Update script "' . $version . '" completed, ' . $versionKey . ' set to "' . $version . '".', 'upgrade_errors');

        $this->script = null;
    }

    /**
     * Says that a series is at a version: scripts up to it count as applied and never run.
     */
    public function moveTo(string $versionKey, string $version): void
    {
        $this->variables->set($versionKey, $version);
    }

    protected static function toText(mixed $value): string
    {
        return (\is_scalar($value) || $value instanceof \Stringable) ? (string) $value : '';
    }
}
