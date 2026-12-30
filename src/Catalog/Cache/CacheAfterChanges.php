<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Cache;

use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\TableUse;

/**
 * What a save does to the cache: it leaves behind the entries that were made from a table the request has
 * changed, and keeps the rest - an order that is saved does not empty the catalogue's cache.
 *
 * The controllers call purge() after storing, deleting, copying and ordering records (KenedoController), the
 * request pipeline once more at the end. Code that changes data in another way than with statements of this
 * request - a file, another process, the host's own tables - calls Framework\Cache\CachePurge::purge().
 *
 * On a test or development site that has the check switched on (CatalogEntryCheck), every save is followed by
 * the proof that it left nothing out of date.
 */
class CacheAfterChanges
{
    public function __construct(
        protected Cache $cache,
        protected TableUse $tableUse,
        protected ProcessMemory $memory,
        protected CatalogEntryCheck $check
    ) {
    }

    /**
     * Leaves behind the entries made from a table this request has changed, and those of which the tables are
     * not known, for every process. Drops what this process holds.
     *
     * Event: onConfigboxCacheChanges($tables, &$purgeAll), fired by Cache::invalidateChanges() - an observer
     * may set $purgeAll to have every entry left behind.
     *
     * @return bool False when the change could not be written for the other processes (logged as an error)
     */
    #[LegacyName('ConfigboxCacheHelper::purgeCacheAfterChanges')]
    public function purge(): bool
    {
        $checks = $this->check->isOn();
        $tables = $checks ? $this->tableUse->getWritten() : [];
        $before = $checks ? $this->check->countKept() : 0;

        $done = $this->cache->invalidateChanges();

        // As with a purge: what this process holds may be out of date now
        $this->memory->forget();

        // A second call in one request (the controller, then the pipeline) has nothing new to check
        if ($checks && $tables !== []) {
            $kept = $this->check->countKept();
            $stale = $this->check->check($tables);
            $this->check->note('[' . \implode(', ', $tables) . '] kept ' . $kept . ' of ' . $before . ($stale !== [] ? ', OUT OF DATE: ' . \implode(', ', $stale) : ''));
        }

        return $done;
    }
}
