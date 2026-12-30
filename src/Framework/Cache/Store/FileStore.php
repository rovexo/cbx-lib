<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Cache\Store;

use Rovexo\CbxCore\Framework\Cache\CacheStore;

/**
 * Keeps entries as files in a folder: the store where there is no shared memory, and the one for
 * entries that have to survive shared memory running full.
 *
 * A file is the entry behind one line of PHP that stops the interpreter. A cache folder is often
 * inside the web root: asked for by a browser, the file answers with nothing instead of the data.
 * It is read as a file, not included, so nothing depends on the opcode cache noticing a change.
 */
class FileStore implements CacheStore
{
    protected const HEADER = '<?php __halt_compiler();';

    public function __construct(protected string $dir)
    {
        $this->dir = rtrim($dir, '/');
    }

    public function read(string $key): ?string
    {
        $file = $this->getFile($key);

        // Asked first: the component's error handler logs a warning even when it is suppressed, and a
        // miss is the ordinary case after a purge
        if (!is_file($file)) {
            return null;
        }

        $data = @file_get_contents($file);

        if ($data === false || strncmp($data, self::HEADER, strlen(self::HEADER)) !== 0) {
            return null;
        }

        return substr($data, strlen(self::HEADER));
    }

    public function write(string $key, string $data): bool
    {
        $file = $this->getFile($key);
        $dir = dirname($file);

        // A purge takes whole folders away while processes that saw them live on: ask again, and
        // take "somebody else made it meanwhile" for the success it is
        if (!is_dir($dir) && !@mkdir($dir, 0777, true)) {
            clearstatcache(true, $dir);
            if (!is_dir($dir)) {
                return false;
            }
        }

        // Written beside and renamed: a reader sees the whole old entry or the whole new one
        $temp = $file . '.' . getmypid() . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (@file_put_contents($temp, self::HEADER . $data) === false) {
            return false;
        }

        if (!@rename($temp, $file)) {
            @unlink($temp);
            return false;
        }

        return true;
    }

    public function has(string $key): bool
    {
        $file = $this->getFile($key);
        clearstatcache(true, $file);

        return is_file($file);
    }

    public function delete(string $key): void
    {
        $file = $this->getFile($key);

        if (is_file($file)) {
            @unlink($file);
        }
    }

    public function deleteAllBut(string $parent, string $keep): void
    {
        $dir = rtrim($this->dir . '/' . $this->getPath($parent), '/');
        $entries = is_dir($dir) ? scandir($dir) : false;

        foreach (($entries !== false) ? $entries : [] as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === $this->getPath($keep) || strncmp($entry, 'trash_', 6) === 0) {
                continue;
            }

            // Out of the way first, so that nobody reads half a folder, then deleted
            $path = $dir . '/' . $entry;
            $trash = $this->dir . '/trash_' . bin2hex(random_bytes(6));

            if (@rename($path, $trash)) {
                $this->remove($trash);
            } else {
                $this->remove($path);
            }
        }
    }

    public function lock(string $key, int $seconds): bool
    {
        $file = $this->getFile($key) . '.lock';
        $dir = dirname($file);

        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            return false;
        }

        clearstatcache(true, $file);
        $handle = is_file($file) ? false : @fopen($file, 'x');

        if ($handle === false) {
            clearstatcache(true, $file);
            $made = is_file($file) ? @filemtime($file) : false;

            // Left behind by a process that died: free again after its time
            if ($made === false || $made > time() - $seconds) {
                return false;
            }

            @unlink($file);
            $handle = @fopen($file, 'x');

            if ($handle === false) {
                return false;
            }
        }

        fclose($handle);

        return true;
    }

    public function unlock(string $key): void
    {
        $file = $this->getFile($key) . '.lock';

        if (is_file($file)) {
            @unlink($file);
        }
    }

    public function getDir(): string
    {
        return $this->dir;
    }

    protected function getFile(string $key): string
    {
        return $this->dir . '/' . $this->getPath($key) . '.php';
    }

    /**
     * A key as a path under the store's folder: a dot is a level, and whatever a file name should not
     * have is replaced (with a short hash of the key, so that two keys never share a file).
     */
    protected function getPath(string $key): string
    {
        $path = strtr($key, '.', '/');

        if (preg_match('/[^A-Za-z0-9_\/@-]/', $path) === 1 || strpos($path, '//') !== false) {
            $path = preg_replace('/[^A-Za-z0-9_\/@-]/', '_', str_replace('//', '/_/', $path)) . '-' . substr(md5($key), 0, 8);
        }

        return trim($path, '/');
    }

    protected function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }

        $entries = is_dir($path) ? scandir($path) : false;

        foreach (($entries !== false) ? $entries : [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $this->remove($path . '/' . $entry);
            }
        }

        @rmdir($path);
    }
}
