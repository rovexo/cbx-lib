<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

use KenedoFileHelper;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Framework\Platform\HostSettings;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxCore\Framework\Runtime;
use Throwable;

/**
 * The update scripts of a folder, and which of them have not run yet.
 *
 * A script is `<version>.php`; the file's name is its version and nothing else says so. A script is pending when
 * its version is GREATER than the version the series has reached. So:
 *
 * - scripts run oldest first, as `version_compare()` orders them ('3.8.9' before '3.8.10');
 * - a script whose version is below or equal to the reached one never runs. One that is added late with a number
 *   lower than a script that has already shipped is skipped on every installation that has run the higher one,
 *   without a word: number a new script above everything that is out.
 *
 * Every request asks for the list (is anything pending?), so the list of a folder is remembered in the cache
 * together with the folder's stamp and read again as soon as that differs. Only the LIST is remembered, never
 * whether something is pending: that is compared with the reached version each time. A cache that is cold, purged
 * or cannot be used costs a scan and nothing else.
 *
 * On the command line the folder is read each time (readsTheFolderEachTime()): whoever runs `configbox:migrate`
 * has usually just put a script there, and on a shared folder of a development setup (a Docker file share) the
 * folder's times and inode can stay as they were when a file arrives, so the stamp would not differ.
 */
class UpdateScripts
{
    public function __construct(
        protected SystemVariables $variables,
        protected HostSettings $host,
        protected Paths $paths,
    ) {
    }

    /**
     * The cache's entries, asked of the container when a list is looked up and not by the constructor: the
     * updates have to run on an installation whose cache cannot be made, and the callers catch what this throws.
     */
    protected function getCacheEntries(): CacheEntries
    {
        return Cbx::get(CacheEntries::class);
    }

    /**
     * The scripts of a folder that have not run, oldest first.
     *
     * @param string $versionKey The system variable with the version the series has reached; a series that never
     *                           ran counts as 0.0.0
     * @return list<string> Full paths
     */
    #[LegacyName('ConfigboxUpdateHelper::getUnprocessedUpdateScripts')]
    public function getPending(string $directory, string $versionKey): array
    {
        $reached = $this->variables->get($versionKey) ?? '0.0.0';
        $pending = [];

        foreach ($this->getVersions($directory) as $version) {
            if (\version_compare($version, $reached, 'gt') === true) {
                $pending[] = $directory . '/' . $version . '.php';
            }
        }

        return $pending;
    }

    /**
     * @return string|null The version of the newest script of a folder; null without a script
     */
    public function getNewestVersion(string $directory): ?string
    {
        $versions = $this->getVersions($directory);

        return ($versions === []) ? null : $versions[\count($versions) - 1];
    }

    /**
     * The versions of the scripts in a folder, oldest first.
     *
     * @return list<string> e.g. ['3.8.1', '3.8.2']; empty when the folder is not there
     */
    #[LegacyName('ConfigboxUpdateHelper::getUpdateScriptVersions')]
    public function getVersions(string $directory): array
    {
        \clearstatcache(true, $directory);

        if (!\is_dir($directory)) {
            return [];
        }

        // Adding, removing or renaming a file changes the folder's times. The change time (ctime) and the inode
        // are in the stamp because an upload may set the modification time back to the archive's and a
        // deployment may swap the whole folder; the host's version, because Windows has neither of the two. Taken
        // before the scan: what arrives meanwhile makes it differ.
        $stat = \stat($directory);
        $modified = (int) ($stat['mtime'] ?? 0);
        $changed = (int) ($stat['ctime'] ?? 0);
        $stamp = $modified . '.' . $changed . '.' . (int) ($stat['ino'] ?? 0) . '.' . $this->host->getApplicationVersion();

        $key = 'updateScripts_' . \md5($directory);

        try {
            $remembered = $this->readsTheFolderEachTime() ? null : $this->getCacheEntries()->get($key);
            if (\is_array($remembered) && isset($remembered['stamp'], $remembered['versions']) && $remembered['stamp'] === $stamp && \is_array($remembered['versions'])) {
                return self::toVersions($remembered['versions']);
            }
        } catch (Throwable) {
            // Unreadable: scan
        }

        $versions = $this->scan($directory);

        // Folder times have whole seconds: a script that arrives in the very second of this scan leaves the stamp as
        // it is. So a folder that has only just changed is not remembered yet (the margin allows for a file server
        // whose clock differs).
        $settled = ($this->now() - \max($modified, $changed)) > 10;
        $cacheDir = $this->paths->getDirCache();

        if ($settled && \is_writable(\is_dir($cacheDir . '/configbox') ? $cacheDir . '/configbox' : $cacheDir)) {
            try {
                $remember = ['stamp' => $stamp, 'versions' => $versions];
                $this->getCacheEntries()->set($key, $remember);
            } catch (Throwable) {
                // The next request scans again; the cache has logged why
            }
        }

        return $versions;
    }

    /**
     * Whether the remembered list is passed by: on the command line, see the class comment.
     */
    protected function readsTheFolderEachTime(): bool
    {
        return Cbx::get(Runtime::class)->isConsole();
    }

    /**
     * Orders two versions, for usort(): '3.8.9' is before '3.8.10'.
     *
     * @return int Below 0, 0 or above 0, as version_compare() says
     */
    #[LegacyName('ConfigboxUpdateHelper::sortFiles')]
    public function compareVersions(string $a, string $b): int
    {
        return \version_compare($a, $b);
    }

    /**
     * @return int The time to judge by whether a folder has settled (a method of its own for the tests' sake)
     */
    protected function now(): int
    {
        return \time();
    }

    /**
     * Reads the folder: every entry whose name ends in `php` after any character is a script, and its name without
     * `.php` is its version. A file that is no version (`notes.php`) is therefore in the list too, where
     * `version_compare()` orders it by its own rules: keep the folder to scripts.
     *
     * @return list<string> Oldest first
     */
    protected function scan(string $directory): array
    {
        $versions = [];

        foreach ((array) KenedoFileHelper::getFiles($directory, '.php$') as $file) {
            if (\is_string($file)) {
                $versions[] = \basename($file, '.php');
            }
        }

        \usort($versions, static fn (string $a, string $b): int => \version_compare($a, $b));

        return $versions;
    }

    /**
     * @param array<array-key, mixed> $versions What the cache gave back
     * @return list<string>
     */
    protected static function toVersions(array $versions): array
    {
        $texts = [];

        foreach ($versions as $version) {
            if (\is_string($version) || \is_int($version) || \is_float($version)) {
                $texts[] = (string) $version;
            }
        }

        return $texts;
    }
}
