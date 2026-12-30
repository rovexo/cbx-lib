<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Cache;

use ConfigboxQuestion;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use WeakMap;

/**
 * What this process holds of the cache's data, and the one way to drop all of it.
 *
 * The catalogue's services (product, question and answer records, prices, texts ...) read a cache entry once
 * and keep it in a property: a configurator page asks for the same text thousands of times. That is right for
 * a request and wrong for a process that lives longer, and wrong after a purge. Each such service adds itself
 * here when it is made (add()); forget() then reaches all of them without knowing their names, and without any
 * of them having to know the others.
 *
 * forget() is a local act: what other processes see stays as it is. Leaving the entries behind for everybody
 * is CachePurge::purge().
 *
 * Why this matters (measured, not hypothetical): the MCP server's in-process dispatcher read a calculation's
 * body that the back office had just written in another process and got the old one - the same read in a
 * fresh process was right.
 */
class ProcessMemory
{
    /** @var WeakMap<Forgettable, true> The services that keep data; weak, so that a service made for one use can go */
    protected WeakMap $holders;

    public function __construct(protected Cache $cache)
    {
        $this->holders = new WeakMap();
    }

    /**
     * A service that keeps data for the request says so, once, in its constructor.
     */
    public function add(Forgettable $holder): void
    {
        $this->holders[$holder] = true;
    }

    /**
     * Drops everything this process holds: what the services kept, what the cache service remembers of the
     * entries it read (and of the shared generation), and what a class from before the namespaces built
     * from it.
     */
    #[LegacyName('ConfigboxCacheHelper::forgetProcessCache')]
    public function forget(): void
    {
        foreach ($this->holders as $holder => $held) {
            $holder->forget();
        }

        $this->cache->forget();

        // The question instances are built FROM the question records and outlive them. Forgetting the source
        // and keeping what was built from it is how a process ends up serving a rule it has just overwritten.
        // Not autoloaded: a class this process never loaded holds nothing.
        if (\class_exists('ConfigboxQuestion', false)) {
            ConfigboxQuestion::forget();
        }
    }
}
