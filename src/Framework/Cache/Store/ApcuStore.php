<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Cache\Store;

use Rovexo\CbxCore\Framework\Cache\CacheStore;

/**
 * Keeps entries in APCu: memory that the web server's processes share. The quickest store, and the
 * one a console run cannot reach - which is why the generation lives in a file (CacheVersions).
 */
class ApcuStore implements CacheStore
{
    /**
     * Whether APCu is there and switched on for this kind of process.
     */
    public static function isUsable(): bool
    {
        if (!extension_loaded('apcu') || !filter_var(ini_get('apc.enabled'), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        if (in_array(PHP_SAPI, ['cli', 'cli-server', 'phpdbg'], true)) {
            return filter_var(ini_get('apc.enable_cli'), FILTER_VALIDATE_BOOLEAN);
        }

        return true;
    }

    public function read(string $key): ?string
    {
        $data = apcu_fetch($key, $found);

        return ($found && is_string($data)) ? $data : null;
    }

    public function write(string $key, string $data): bool
    {
        // With apc.slam_defense on, a store right after another one for the key is dropped: delete first
        apcu_delete($key);

        return apcu_store($key, $data) === true;
    }

    public function has(string $key): bool
    {
        return apcu_exists($key) === true;
    }

    public function delete(string $key): void
    {
        apcu_delete($key);
    }

    public function deleteAllBut(string $parent, string $keep): void
    {
        // Shared memory is shared with other installations: never the whole of it
        if ($parent === '') {
            return;
        }

        $pattern = '/^' . preg_quote($parent . '.', '/') . '(?!' . preg_quote($keep . '.', '/') . ')/';

        apcu_delete(new \APCUIterator($pattern, APC_ITER_KEY));
    }

    public function lock(string $key, int $seconds): bool
    {
        return apcu_add('lock.' . $key, 1, $seconds) === true;
    }

    public function unlock(string $key): void
    {
        apcu_delete('lock.' . $key);
    }
}
