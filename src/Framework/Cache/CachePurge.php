<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Cache;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Leaves every cache entry behind.
 *
 * For code that changed data in a way the cache cannot see: a file, another process, the host's own tables, a
 * setting that decides what an entry holds. After a save by statements of this request,
 * Catalog\Cache\CacheAfterChanges::purge() does with less: it keeps the entries made from other tables.
 */
class CachePurge
{
    public function __construct(protected Cache $cache, protected ProcessMemory $memory)
    {
    }

    /**
     * Leaves every entry behind, for every process of the installation (the web server's shared memory
     * included, which a console run cannot reach), and drops what this process holds: whoever just emptied the
     * cache must not carry on reading its own copies.
     *
     * @return bool False when the new generation could not be written (logged as an error): other processes
     *              then keep their entries
     */
    #[LegacyName('ConfigboxCacheHelper::purgeCache')]
    public function purge(): bool
    {
        $purged = $this->cache->purge();

        $this->memory->forget();

        return $purged;
    }
}
