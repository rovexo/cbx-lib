<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Cache;

use ConfigboxDraftVisibility;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\TableUse;

/**
 * The cache as this request may use it: the same entries as Cache, under keys the request is allowed to see.
 *
 * A request of the storefront builder sees records nobody released yet (ConfigboxDraftVisibility). What it
 * reads and builds is kept apart, under a key with a prefix of its own: a visitor never reads what such a
 * request wrote. Whether a request is one is asked for every key and not remembered, because the answer can
 * change within a request (ConfigboxDraftVisibility::runWith()).
 *
 * Every service that keeps catalogue data in the cache asks this class, never Cache directly: the keys of the
 * entries (`products.12`, `translations.de-DE` ...) are the ones stores' caches hold since before this class.
 *
 * It also notes the tables read for data that is kept for the request only, without a cache entry
 * (readNotingTables()), so that an entry being built can be told it was made from them (touchTablesOf()).
 */
class CacheEntries implements Forgettable
{
    /** @var array<string, list<string>> The tables read for data kept for the request only, by the name given */
    protected array $tablesRead = [];

    public function __construct(protected Cache $cache, protected TableUse $tableUse, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * @return string What every key of this installation's cache starts with, until the next purge
     */
    #[LegacyName('ConfigboxCacheHelper::getKeyPrefix')]
    public function getPrefix(): string
    {
        return $this->cache->getPrefix();
    }

    /**
     * @return string The key as this request may use it: with the builder's prefix in a request that sees drafts
     */
    public function getVisibleKey(string $key): string
    {
        return ConfigboxDraftVisibility::getCacheKeyPrefix() . $key;
    }

    /**
     * The entry, or what $build gives, kept from then on (Cache::remember()): built by one process while
     * others wait for it, and kept with the tables the build reads, so that a save of something else leaves it.
     *
     * @template T
     * @param callable(): T $build Gives the value; null is not kept
     * @param bool $durable In files even where there is shared memory
     * @return T
     */
    public function remember(string $key, callable $build, bool $durable = false): mixed
    {
        return $this->cache->remember($this->getVisibleKey($key), $build, [], $durable);
    }

    /**
     * Keeps a value. Use remember() where you can: an entry written this way is out of date after every save,
     * unless it is written while an entry is being built or after get() found none (the tables read in between
     * are then noted with it).
     *
     * @param mixed $value Only what can be serialized; null removes the entry
     * @param bool $durable In the file cache even where shared memory is on: for small entries that are dear
     *                      to compute and many, one per product. Shared memory empties itself whole when it
     *                      runs full. Read and remove such an entry with $durable too
     */
    #[LegacyName('ConfigboxCacheHelper::writeToCache')]
    public function set(string $key, mixed $value, bool $durable = false): void
    {
        $this->cache->set($this->getVisibleKey($key), $value, [], $durable);
    }

    /**
     * @param bool $durable As given to set()
     */
    #[LegacyName('ConfigboxCacheHelper::isInCache')]
    public function has(string $key, bool $durable = false): bool
    {
        return $this->cache->has($this->getVisibleKey($key), $durable);
    }

    /**
     * Removes one entry.
     *
     * @param bool $durable As given to set()
     */
    #[LegacyName('ConfigboxCacheHelper::deleteFromCache')]
    public function delete(string $key, bool $durable = false): void
    {
        $this->cache->delete($this->getVisibleKey($key), $durable);
    }

    /**
     * An entry's value. When there is none, the caller is taken to compute the value now and to write it with
     * set(): the cache notes the tables that are read until that write, so that the entry stays when a save
     * changes others (Cache::expectWrite()).
     *
     * @param bool $durable As given to set()
     * @return mixed Null when there is no entry
     */
    #[LegacyName('ConfigboxCacheHelper::getFromCache')]
    public function get(string $key, bool $durable = false): mixed
    {
        $visibleKey = $this->getVisibleKey($key);
        $value = $this->cache->get($visibleKey, $durable);

        if ($value === null) {
            $this->cache->expectWrite($visibleKey);
        }

        return $value;
    }

    /**
     * Tells the cache that an entry was used from a service's own property while another entry is built: the
     * one being built was made from it then (Cache::touch()). Services call it only when Cache::$building says
     * that an entry is being built - one comparison on a path that runs thousands of times a page.
     */
    public function touch(string $key): void
    {
        $this->cache->touch($this->getVisibleKey($key));
    }

    /**
     * @return list<string>|null What the entry was built from, as Cache::getTags() gives it; null when there is
     *                           no entry or none that is still current
     */
    public function getTags(string $key, bool $durable = false): ?array
    {
        return $this->cache->getTags($this->getVisibleKey($key), $durable);
    }

    /**
     * Runs $read and notes the tables it reads, under $name. For data that a service keeps for the request
     * only, without a cache entry: touchTablesOf($name) then tells an entry that is being built that it was
     * made from them, without reading again.
     *
     * @template T
     * @param callable(): T $read
     * @return T What $read returns
     */
    public function readNotingTables(string $name, callable $read): mixed
    {
        $this->tableUse->record();

        try {
            return $read();
        } finally {
            $this->tablesRead[$name] = $this->tableUse->stop();
        }
    }

    /**
     * Tells the cache that the data read under $name was used while an entry is built.
     *
     * @param string $name As given to readNotingTables(); a name nothing was read under counts as "tables not
     *                     known"
     */
    public function touchTablesOf(string $name): void
    {
        $this->cache->touchTables($this->tablesRead[$name] ?? []);
    }

    /**
     * Drops the tables noted by readNotingTables(). ProcessMemory::forget() calls it.
     */
    public function forget(): void
    {
        $this->tablesRead = [];
    }
}
