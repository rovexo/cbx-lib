<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Cache\Store;

use Rovexo\CbxCore\Framework\Cache\CacheStore;

/**
 * Keeps entries for this process only: for tests, and for a console run that should leave no trace.
 */
class MemoryStore implements CacheStore
{
    /** @var array<string, string> */
    protected array $entries = [];

    /** @var array<string, int> When each lock runs out */
    protected array $locks = [];

    public function read(string $key): ?string
    {
        return $this->entries[$key] ?? null;
    }

    public function write(string $key, string $data): bool
    {
        $this->entries[$key] = $data;

        return true;
    }

    public function has(string $key): bool
    {
        return isset($this->entries[$key]);
    }

    public function delete(string $key): void
    {
        unset($this->entries[$key]);
    }

    public function deleteAllBut(string $parent, string $keep): void
    {
        $under = ($parent === '') ? '' : $parent . '.';

        foreach (array_keys($this->entries) as $key) {
            if (strncmp($key, $under, strlen($under)) === 0 && strncmp($key, $under . $keep . '.', strlen($under) + strlen($keep) + 1) !== 0) {
                unset($this->entries[$key]);
            }
        }
    }

    public function lock(string $key, int $seconds): bool
    {
        if (($this->locks[$key] ?? 0) > time()) {
            return false;
        }

        $this->locks[$key] = time() + $seconds;

        return true;
    }

    public function unlock(string $key): void
    {
        unset($this->locks[$key]);
    }

    /**
     * @return list<string>
     */
    public function getKeys(): array
    {
        return array_keys($this->entries);
    }
}
