<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

use KLog;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Throwable;

/**
 * Removes the files earlier versions left behind in the component's folder.
 *
 * An update copies the new files and deletes none, so every file of the old version that the new one does not
 * overwrite stays: dead weight mostly, but the component finds some of its parts by reading folders (rule
 * condition types, calculation term types, payment providers), and an old class file declares a class under a name
 * that is an alias of a moved class now. `helpers/retired_files.txt` names what a version no longer ships; this
 * removes it.
 *
 * It runs with the update check of every request (Updates::apply()), on every platform and however the new files
 * got there (a package, a module update, a copy by hand), ONCE per state of the list: the list's size and time are
 * kept in the cache folder, and a request that finds them unchanged reads two small files and does nothing else.
 * An emptied cache folder makes it look again, which finds nothing. Where the cache folder cannot be written the
 * state is kept as a system variable instead: such a shop pays one small query per request, not a look at every
 * listed path (some 770 of them, 2.6 ms measured).
 *
 * What it never touches, whatever the list says:
 *   - anything outside the component's folder (an entry with `..`, an absolute path, a drive letter);
 *   - `data/` - the store's files and, where it is in there, its customization folder;
 *   - the customization folder, wherever the platform keeps it, and a folder it is in;
 *   - a file the list does not name. A store's own file beside a removed one stays, and so does its folder.
 *
 * A listed FOLDER (trailing slash) goes whole, with what a store put into it: these are folders of features that
 * are gone. Best effort: what cannot be removed is left, and no request fails for it.
 *
 * It asks before it removes: KLog notes a failed unlink() or rmdir() even behind an `@`, so trying each folder
 * after each file filled the log with hundreds of "Directory not empty".
 *
 * On Joomla the package's installer script does the same right after copying (it cannot rely on the component
 * running at that moment); this then finds nothing.
 */
class RetiredFiles
{
    /** The list, relative to the component's folder */
    public const LIST_FILE = 'helpers/retired_files.txt';

    /** The file in the cache folder that says which state of the list was dealt with */
    public const MARKER_FILE = 'cbx-retired-files.txt';

    /** The system variable that says it where the cache folder cannot be written */
    public const STATE_VARIABLE = 'retired_files_state';

    public function __construct(protected Paths $paths, protected SystemVariables $variables)
    {
    }

    /**
     * Removes what the list names, unless this state of the list was dealt with before.
     *
     * @return int The files removed
     */
    public function removeOnce(): int
    {
        try {
            $state = $this->getListState();

            if ($state === null || $state === $this->getStateDealtWith()) {
                return 0;
            }

            $removed = $this->remove();
            $this->keepStateDealtWith($state);

            return $removed;
        } catch (Throwable $failure) {
            // Tidying up is never worth a failed request
            KLog::log('Removing the files of earlier versions failed: ' . $failure->getMessage(), 'warning');

            return 0;
        }
    }

    /**
     * Removes what the list names, now.
     *
     * @return int The files removed
     */
    public function remove(): int
    {
        $base = $this->getComponentDir();
        $removed = 0;
        $touchedFolders = [];

        foreach ($this->getEntries() as $entry) {
            if ($this->isSpared($entry)) {
                continue;
            }

            $path = $base . '/' . \rtrim($entry, '/');

            if (\substr($entry, -1) === '/' || (\is_dir($path) && !\is_link($path))) {
                if (\is_dir($path) && !\is_link($path)) {
                    $removed += $this->removeFolder($path);
                }

                continue;
            }

            if ((\is_file($path) || \is_link($path)) && $this->removeFile($path)) {
                $removed++;
                $touchedFolders[\dirname($path)] = true;
            }
        }

        // Only now, once per folder: while its files are being removed it is not empty yet
        foreach (\array_keys($touchedFolders) as $folder) {
            $this->removeEmptyFolders($folder, $base);
        }

        if ($removed > 0) {
            KLog::log('Removed ' . $removed . ' file' . ($removed === 1 ? '' : 's') . ' that an earlier version of the component left behind (' . static::LIST_FILE . ').', 'info');
        }

        return $removed;
    }

    /**
     * @return list<string> The list's entries: paths relative to the component's folder, a folder with a trailing
     *                      slash. Comments, empty lines and anything that could leave the folder are not in it.
     */
    public function getEntries(): array
    {
        $listFile = $this->getComponentDir() . '/' . static::LIST_FILE;
        $lines = \is_file($listFile) ? @\file($listFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : false;
        $entries = [];

        foreach ($lines ?: [] as $line) {
            $entry = \str_replace('\\', '/', \trim($line));

            if ($entry === '' || $entry[0] === '#' || $entry[0] === '/' || \str_contains($entry, '..') || \str_contains($entry, ':')) {
                continue;
            }

            $entries[] = $entry;
        }

        return $entries;
    }

    /**
     * Whether an entry is left alone whatever the list says: the store's data, its customization folder, and a
     * folder the customization folder is in.
     */
    protected function isSpared(string $entry): bool
    {
        $entry = \rtrim($entry, '/');

        if ($entry === '' || $entry === 'data' || \str_starts_with($entry, 'data/')) {
            return true;
        }

        $path = $this->getComponentDir() . '/' . $entry;
        $customization = \rtrim(\str_replace('\\', '/', $this->paths->getDirCustomization()), '/');

        if ($customization === '') {
            return false;
        }

        return $path === $customization || \str_starts_with($path . '/', $customization . '/') || \str_starts_with($customization . '/', $path . '/');
    }

    /**
     * @param string $folder Full path, inside the component's folder and not spared
     * @return int The files removed
     */
    protected function removeFolder(string $folder): int
    {
        $removed = 0;

        foreach (@\scandir($folder) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $path = $folder . '/' . $name;

            if (\is_dir($path) && !\is_link($path)) {
                $removed += $this->removeFolder($path);
            } elseif ($this->removeFile($path)) {
                $removed++;
            }
        }

        $this->removeFolderIfEmpty($folder);

        return $removed;
    }

    /** @return bool Whether the file is gone; false where the web server's user may not remove it */
    protected function removeFile(string $path): bool
    {
        return \is_writable(\dirname($path)) && @\unlink($path);
    }

    /** @return bool Whether the folder is gone; false when something is left in it, or it may not be removed */
    protected function removeFolderIfEmpty(string $folder): bool
    {
        if (!\is_dir($folder) || !\is_writable(\dirname($folder)) || \count(@\scandir($folder) ?: ['unreadable', '.', '..']) > 2) {
            return false;
        }

        return @\rmdir($folder);
    }

    /**
     * Removes a folder that a removed file left empty, and the folders above it that are empty then - never the
     * component's folder itself. A folder that still holds something (a store's own file, say) stays.
     */
    protected function removeEmptyFolders(string $folder, string $base): void
    {
        while ($folder !== $base && \str_starts_with($folder, $base . '/') && $this->removeFolderIfEmpty($folder)) {
            $folder = \dirname($folder);
        }
    }

    /**
     * @return string|null The list's size and time; null when there is no list
     */
    protected function getListState(): ?string
    {
        $listFile = $this->getComponentDir() . '/' . static::LIST_FILE;

        if (!\is_file($listFile)) {
            return null;
        }

        return \filesize($listFile) . '-' . \filemtime($listFile);
    }

    protected function getStateDealtWith(): ?string
    {
        $marker = $this->getMarkerFile();
        $state = \is_file($marker) ? @\file_get_contents($marker) : false;

        // No file: a cache folder that was emptied (the variable is not set then), or one that cannot be written
        return ($state === false) ? $this->variables->get(static::STATE_VARIABLE) : \trim($state);
    }

    protected function keepStateDealtWith(string $state): void
    {
        $marker = $this->getMarkerFile();

        if (!\is_dir(\dirname($marker))) {
            @\mkdir(\dirname($marker), 0777, true);
        }

        if (@\file_put_contents($marker, $state) === false) {
            $this->variables->set(static::STATE_VARIABLE, $state);
        }
    }

    protected function getMarkerFile(): string
    {
        return \rtrim(\str_replace('\\', '/', $this->paths->getDirCache()), '/') . '/' . static::MARKER_FILE;
    }

    protected function getComponentDir(): string
    {
        return \rtrim(\str_replace('\\', '/', $this->paths->getComponentDir('com_configbox')), '/');
    }
}
