<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Cache;

use KenedoObserver;
use KenedoPlatform;
use KLog;
use Rovexo\CbxCore\Framework\Cache\Store\ApcuStore;
use Rovexo\CbxCore\Framework\Cache\Store\FileStore;
use Rovexo\CbxCore\Framework\Data\TableUse;

/**
 * The cache for what is dear to compute and the same for every request: the catalogue's data,
 * prices, settings.
 *
 * - `remember()` is the usual way in: it gives the entry, or builds it once and keeps it. While one
 *   process builds, others asking for the same entry wait for it instead of building it too.
 * - Entries live in shared memory (APCu) where there is some, in files otherwise. An entry asked for
 *   as durable is in files either way: shared memory empties itself whole when it runs full.
 * - `purge()` leaves everything behind, for every process of the installation. `invalidate()` does
 *   the same for the entries written with a tag: `product:12`, say.
 * - An entry knows the tables it was built from: remember() notes every table its build reads
 *   (`table:configbox_products`). After a save, `invalidateChanges()` leaves behind the entries made
 *   from the tables the request changed, and keeps the rest: an order that is saved does not empty
 *   the catalogue's cache. What the platform changes in its own tables, the cache does not see:
 *   purge() then.
 * - Data that holds the site's address is kept once per address the site answers on (a domain per
 *   language, www and without): each request reads the addresses of its own host.
 *
 * Null stands for "not there": it cannot be kept as a value.
 *
 * Another store (a cache server, say) is a class the host binds to CacheStore, or
 * `CbxCustom\Framework\Cache\CacheStore` in the customization folder's `src/`: it takes the place of the files, and
 * the versions are kept in it too.
 */
class Cache
{
    /** How long a process may take to build an entry before others stop waiting for it */
    protected const LOCK_SECONDS = 30;

    /** How long another process is waited for, at most, before the entry is built here too */
    protected const WAIT_MILLISECONDS = 2000;

    protected const ENTRY_DATA = 'D';
    protected const ENTRY_VARIES_BY_ORIGIN = 'V';

    /** The tag of an entry of which the tables are not known: out of date after every save */
    public const TAG_UNKNOWN = 'table:*';

    /**
     * How many entries are being built right now, in any cache of this process. For code that keeps
     * what it read from the cache in a variable of its own and has to tell the cache of each use
     * (touch()) while an entry is built: one comparison, where asking the service would cost a call
     * on a path that runs thousands of times a page.
     */
    public static int $building = 0;

    protected ?CacheStore $shared = null;

    protected ?CacheStore $durable = null;

    protected ?CacheVersions $versions = null;

    protected ?string $prefix = null;

    protected ?string $origin = null;

    /** @var array<string, mixed> What remember() gave in this process already, by full key */
    protected array $remembered = [];

    /** @var array<string, list<string>> The tags of the entries this process read or wrote, by full key */
    protected array $tagsOf = [];

    /** How many entries can be awaited at a time (expectWrite()): code that asks and never writes must not pile them up */
    protected const MOST_AWAITED = 40;

    /**
     * The entries being built, the innermost last: the tags each has come to depend on, and what its
     * build wrote on the way. An awaited one is an entry that was asked for and missing, and whose
     * value the asking code is taken to be computing (expectWrite()): its write ends it.
     *
     * @var list<array{key: string, awaited: bool, tags: array<string, true>, written: array<string, array{mixed, list<string>, bool}>}>
     */
    protected array $builds = [];

    /** @var array<string, true> The keys touch() has passed on to the innermost build: a text is asked for thousands of times */
    protected array $touched = [];

    /** @var array{hits: int, misses: int, writes: int, builds: int, waits: int, heldBack: int} */
    protected array $stats = ['hits' => 0, 'misses' => 0, 'writes' => 0, 'builds' => 0, 'waits' => 0, 'heldBack' => 0];

    public function __construct(protected Serializer $serializer, protected TableUse $tableUse, protected ?CacheStore $hostStore = null)
    {
    }

    /**
     * The entry, or what $build gives, kept from then on.
     *
     * Treat what you get as read-only: within a process every caller gets the same value.
     *
     * The entry notes the tables $build reads, and the tags of the entries it reads on the way, and
     * is out of date when one of them changes (invalidateChanges()). What $build reads elsewhere - a
     * file, another service that had the data already - it cannot know: name a tag for it.
     *
     * @template T
     * @param callable(): T $build
     * @param list<string> $tags Names for invalidate() to clear the entry by
     * @param bool $durable In files even where there is shared memory
     * @return T
     */
    public function remember(string $key, callable $build, array $tags = [], bool $durable = false): mixed
    {
        $fullKey = $this->getFullKey($key);

        if (array_key_exists($fullKey, $this->remembered)) {
            $this->dependOn($this->tagsOf[$fullKey] ?? [self::TAG_UNKNOWN]);
            return $this->remembered[$fullKey];
        }

        $value = $this->get($key, $durable);

        if ($value === null) {
            $store = $this->getStore($durable);
            $locked = $store->lock($fullKey, self::LOCK_SECONDS);

            if (!$locked) {
                $value = $this->waitFor($key, $durable);
            }

            if ($value === null) {
                try {
                    $this->stats['builds']++;
                    $value = $this->build($key, $build, $tags, $durable);
                } finally {
                    if ($locked) {
                        $store->unlock($fullKey);
                    }
                }
            } elseif ($locked) {
                $store->unlock($fullKey);
            }
        }

        return $this->remembered[$fullKey] = $value;
    }

    /**
     * The entry, or what $build gives, kept until the next purge - whatever a save changes meanwhile. For what is
     * dear to work out and comes from the code and its files, not from the database: the list of the time zones,
     * that a table is there. remember() would count such an entry as one of unknown tables and drop it
     * with every save, or tie it to tables the work happens to read on its way.
     *
     * @template T
     * @param string $madeFrom What the value was made from, in a few characters (the hour, the times of the files): the
     *                         entry is built again when it says something else
     * @param callable(): T $build
     * @param list<string> $tags Names for invalidate() to clear the entry by. With TAG_UNKNOWN every save clears it, as
     *                           an entry of remember() whose tables are not known
     * @return T
     */
    public function rememberUntilPurge(string $key, string $madeFrom, callable $build, array $tags = []): mixed
    {
        $fullKey = $this->getFullKey($key);
        $kept = $this->remembered[$fullKey] ?? null;

        if ($kept === null) {
            $entry = $this->readEntry($this->getStore(false), $fullKey);
            $kept = ($entry !== null) ? $this->serializer->unserialize($entry, $understood) : null;
        }

        if (!is_array($kept) || !array_key_exists('value', $kept) || ($kept['madeFrom'] ?? null) !== $madeFrom) {
            $value = $build();
            $this->setUntilPurge($key, $madeFrom, $value, $tags);

            return $value;
        }

        $this->remembered[$fullKey] = $kept;

        /** @var T */
        return $kept['value'];
    }

    /**
     * Puts another value in the place of what rememberUntilPurge() gives under the key.
     *
     * @param list<string> $tags As given to rememberUntilPurge()
     */
    public function setUntilPurge(string $key, string $madeFrom, mixed $value, array $tags = []): void
    {
        $kept = ['madeFrom' => $madeFrom, 'value' => $value];
        $this->write($key, $kept, $tags, false);
        $this->remembered[$this->getFullKey($key)] = $kept;
    }

    /**
     * @return mixed Null when there is no entry, or none that is still current
     */
    public function get(string $key, bool $durable = false): mixed
    {
        // What an entry's build wrote on the way is kept back until the build ends: it reads its own
        foreach ($this->builds as $build) {
            if (isset($build['written'][$key])) {
                return $build['written'][$key][0];
            }
        }

        $entry = $this->readEntry($this->getStore($durable), $this->getFullKey($key));

        if ($entry === null) {
            $this->stats['misses']++;
            return null;
        }

        $value = $this->serializer->unserialize($entry, $understood);

        if (!$understood || $value === null) {
            $this->stats['misses']++;
            return null;
        }

        $this->stats['hits']++;
        $this->dependOn($this->tagsOf[$this->getFullKey($key)] ?? [self::TAG_UNKNOWN]);

        return $value;
    }

    /**
     * Says that an entry was used without asking the cache for it again - by code that keeps what it
     * got in a variable of its own. An entry that is being built then depends on it, as if it had
     * read it here.
     */
    public function touch(string $key): void
    {
        if ($this->builds === [] || isset($this->touched[$key])) {
            return;
        }

        $this->touched[$key] = true;
        $this->dependOn($this->tagsOf[$this->getFullKey($key)] ?? [self::TAG_UNKNOWN]);
    }

    /**
     * Says that data of these tables was used - by code that read them itself, before, and keeps what
     * it read in a variable of its own. An entry that is being built then depends on them.
     *
     * @param list<string> $tables Without the prefix; none stands for "not known"
     */
    public function touchTables(array $tables): void
    {
        if ($this->builds === []) {
            return;
        }

        $this->dependOn($tables === [] ? [self::TAG_UNKNOWN] : $this->getTableTags($tables, false));
    }

    /**
     * For code that does by hand what remember() does: it asked for an entry, there was none, and it
     * now computes the value and writes it with set(). Says that the computing starts: the tables read
     * from here to the write are noted with the entry, as remember() notes them. Without it the entry
     * is one of unknown tables, and out of date after every save.
     *
     * Such an entry also counts as made from every entry this process has read so far: remember() is
     * the way to an entry that depends on no more than its build reads.
     *
     * ConfigboxCacheHelper::getFromCache() calls it for every entry it does not find.
     */
    public function expectWrite(string $key): void
    {
        $awaited = 0;

        for ($i = count($this->builds) - 1; $i >= 0 && $this->builds[$i]['awaited']; $i--) {
            if ($this->builds[$i]['key'] === $key) {
                return;
            }
            $awaited++;
        }

        if ($awaited >= self::MOST_AWAITED) {
            return;
        }

        $this->beginBuild($key, true);
    }

    /**
     * What an entry was built from, as the cache knows it: `table:configbox_products` for a table, the
     * tags it was given, `table:*` when its tables are not known.
     *
     * @return list<string>|null Null when there is no entry, or none that is still current
     */
    public function getTags(string $key, bool $durable = false): ?array
    {
        $fullKey = $this->getFullKey($key);

        if ($this->readEntry($this->getStore($durable), $fullKey) === null) {
            return null;
        }

        return $this->tagsOf[$fullKey] ?? [];
    }

    public function has(string $key, bool $durable = false): bool
    {
        return $this->readEntry($this->getStore($durable), $this->getFullKey($key)) !== null;
    }

    /**
     * Keeps a value. The cache does not know what it was made from, so the entry is out of date after
     * every save (invalidateChanges()), as it was when a save emptied the whole cache: use remember()
     * for an entry that stays while its tables are untouched.
     *
     * Called while an entry is being built (by its build), the value is kept back and written when the
     * build ends, with what the build read.
     *
     * @param list<string> $tags Names for invalidate() to clear the entry by
     * @return bool False when the store could not keep it; nothing breaks, it is built again next time
     */
    public function set(string $key, mixed $value, array $tags = [], bool $durable = false): bool
    {
        if ($value === null) {
            // Nothing to keep: the entry that was asked for and missing is not waited for any longer
            for ($i = count($this->builds) - 1; $i >= 0 && $this->builds[$i]['awaited']; $i--) {
                if ($this->builds[$i]['key'] === $key) {
                    $this->endBuilds($i);
                    break;
                }
            }

            $this->delete($key, $durable);
            return true;
        }

        // The write that an entry asked for and missing was waiting for (expectWrite())
        for ($i = count($this->builds) - 1; $i >= 0 && $this->builds[$i]['awaited']; $i--) {
            if ($this->builds[$i]['key'] === $key) {
                $known = $this->endBuilds($i);

                // Code that computes by hand may use what it, or the engine, made of cache entries earlier
                // in the request and kept: the entry counts as made from everything this process has read
                // of the cache so far
                if ($known !== [self::TAG_UNKNOWN]) {
                    $known = array_merge($known, $this->getTagsReadSoFar());
                }

                $tags = array_values(array_unique(array_merge($tags, $known)));
                $written = $this->write($key, $value, $tags, $durable);
                $this->dependOn($tags);

                return $written;
            }
        }

        // Written by the build of another entry on its way: kept back until that build ends
        if ($i >= 0) {
            $this->builds[$i]['written'][$key] = [$value, $tags, $durable];
            return true;
        }

        return $this->write($key, $value, array_values(array_unique(array_merge($tags, [self::TAG_UNKNOWN]))), $durable);
    }

    /**
     * @param list<string> $tags
     */
    protected function write(string $key, mixed $value, array $tags, bool $durable): bool
    {
        $store = $this->getStore($durable);
        $fullKey = $this->getFullKey($key);
        $payload = $this->serializer->serialize($value);
        $versions = ($tags !== []) ? (string) json_encode($this->getVersions()->getTagVersions($tags)) : '';
        $entry = self::ENTRY_DATA . pack('n', strlen($versions)) . $versions . $payload;
        $origin = $this->getOrigin();

        unset($this->remembered[$fullKey]);
        $this->tagsOf[$fullKey] = $tags;

        // Made inside a transaction: from the tables as this request sees them - without what other
        // requests have committed since its first read, with its own changes that may be taken back.
        // Good for this request (remember() keeps it), not for the others: it is not written.
        if ($this->tableUse->isInTransaction()) {
            $this->stats['heldBack']++;
            return true;
        }

        $this->stats['writes']++;

        if ($origin === '' || strpos($payload, $origin) === false) {
            return $store->write($fullKey, $entry);
        }

        // The data holds this request's address: kept once per address. A marker under the key
        // itself says so and names the set of copies that belong together.
        $marker = $store->read($fullKey);
        $set = ($marker !== null && $marker[0] === self::ENTRY_VARIES_BY_ORIGIN) ? substr($marker, 1) : '';

        // No set yet, or this address has a copy in it already: the data changed, so the copies for
        // the other addresses are out of date too - a new set. Else another address built first and
        // this copy joins its set.
        if ($set === '' || $store->has($this->getVariantKey($fullKey, $set, $origin))) {
            $set = bin2hex(random_bytes(4));
            if (!$store->write($fullKey, self::ENTRY_VARIES_BY_ORIGIN . $set)) {
                return false;
            }
        }

        return $store->write($this->getVariantKey($fullKey, $set, $origin), $entry);
    }

    public function delete(string $key, bool $durable = false): void
    {
        foreach (array_keys($this->builds) as $i) {
            unset($this->builds[$i]['written'][$key]);
        }

        $store = $this->getStore($durable);
        $fullKey = $this->getFullKey($key);
        $marker = $store->read($fullKey);

        if ($marker !== null && $marker[0] === self::ENTRY_VARIES_BY_ORIGIN) {
            $store->delete($this->getVariantKey($fullKey, substr($marker, 1), $this->getOrigin()));
        }

        $store->delete($fullKey);
        unset($this->remembered[$fullKey]);
    }

    /**
     * Makes every entry written with one of the tags out of date, for every process.
     *
     * @param list<string> $tags
     */
    public function invalidate(array $tags): bool
    {
        $this->remembered = [];

        return $this->getVersions()->bumpTags($tags);
    }

    /**
     * After a save: leaves behind the entries that were built from a table this request has changed,
     * and the entries of which the tables are not known. The rest stays.
     *
     * Everything is purged instead when the request changed something of which no table could be told,
     * and when an observer of onConfigboxCacheChanges says so.
     *
     * Event: onConfigboxCacheChanges($tables, &$purgeAll) - $tables: the tables changed, without prefix.
     *
     * @return bool False when the change could not be written for the other processes
     */
    public function invalidateChanges(): bool
    {
        $tables = $this->tableUse->getWritten();
        $purgeAll = $this->tableUse->hasUnknownWrites();

        $this->tableUse->forgetWrites();

        KenedoObserver::triggerEvent('onConfigboxCacheChanges', [$tables, &$purgeAll]);

        if ($purgeAll) {
            return $this->purge();
        }

        return $this->invalidate($this->getTableTags($tables, true));
    }

    /**
     * Leaves every entry behind, for every process of the installation, and removes what this
     * process can reach of them.
     *
     * @return bool False when the new generation could not be written: other processes keep theirs
     */
    public function purge(): bool
    {
        $bumped = $this->getVersions()->bumpGeneration();

        $this->remembered = [];
        $this->prefix = null;

        $keep = 'g' . $this->getVersions()->getGeneration();

        foreach ([$this->getStore(false), $this->getStore(true)] as $store) {
            $store->deleteAllBut($this->getInstallationKey(), $keep);

            // Files of the cache from before this one, and of other checkouts that used the folder
            if ($store instanceof FileStore && $store !== $this->hostStore) {
                $store->deleteAllBut('', $this->getInstallationKey());
            }
        }

        if (!$bumped) {
            KLog::log('The cache generation could not be written. Without it, a purge from the console does not reach the web server\'s shared memory. Make the cache folder writable for both.', 'error');
        }

        return $bumped;
    }

    /**
     * Drops what this process holds, without touching what other processes see. For a process that
     * lives longer than a request.
     */
    public function forget(): void
    {
        $this->remembered = [];
        $this->tagsOf = [];
        $this->prefix = null;
        $this->origin = null;
        $this->getVersions()->forget();
    }

    /**
     * @return array{hits: int, misses: int, writes: int, builds: int, waits: int, heldBack: int, store: string, durableStore: string}
     */
    public function getStats(): array
    {
        return $this->stats + ['store' => get_class($this->getStore(false)), 'durableStore' => get_class($this->getStore(true))];
    }

    /**
     * @return string What every key of this installation and generation starts with
     */
    public function getPrefix(): string
    {
        return $this->prefix ?? ($this->prefix = $this->getInstallationKey() . '.g' . $this->getVersions()->getGeneration());
    }

    public function setStores(CacheStore $shared, ?CacheStore $durable = null): void
    {
        $this->shared = $shared;
        $this->durable = $durable ?? $shared;
    }

    public function setVersions(CacheVersions $versions): void
    {
        $this->versions = $versions;
        $this->prefix = null;
    }

    /**
     * @param string|null $origin scheme://host[:port]; null to ask the platform again
     */
    public function setOrigin(?string $origin): void
    {
        $this->origin = $origin;
    }

    /**
     * @return string|null The entry's value as a text; null when there is none or it is out of date
     */
    protected function readEntry(CacheStore $store, string $fullKey): ?string
    {
        $entry = $store->read($fullKey);

        if ($entry !== null && $entry[0] === self::ENTRY_VARIES_BY_ORIGIN) {
            $entry = $store->read($this->getVariantKey($fullKey, substr($entry, 1), $this->getOrigin()));
        }

        if ($entry === null || strlen($entry) < 3 || $entry[0] !== self::ENTRY_DATA) {
            return null;
        }

        $length = (ord($entry[1]) << 8) | ord($entry[2]);

        $tags = [];

        if ($length > 0) {
            $versions = json_decode(substr($entry, 3, $length), true);

            if (!is_array($versions) || !$this->getVersions()->isCurrent($versions)) {
                return null;
            }

            $tags = array_map('strval', array_keys($versions));
        }

        $this->tagsOf[$fullKey] = $tags;

        return substr($entry, 3 + $length);
    }

    /**
     * Builds an entry and keeps it, with the tables its build read and the tags of the entries it
     * used on the way.
     *
     * @param callable(): mixed $build
     * @param list<string> $tags
     */
    protected function build(string $key, callable $build, array $tags, bool $durable): mixed
    {
        $index = count($this->builds);
        $this->beginBuild($key, false);

        try {
            $value = $build();
        } finally {
            $written = $this->builds[$index]['written'];
            $known = $this->endBuilds($index);
        }

        $tags = array_values(array_unique(array_merge($tags, $known)));

        // What the build wrote itself on the way: the loaders from before remember() write their entry
        foreach ($written as $writtenKey => [$writtenValue, $writtenTags, $writtenDurable]) {
            if ($writtenKey !== $key || $value === null) {
                $this->write($writtenKey, $writtenValue, array_values(array_unique(array_merge($writtenTags, $tags))), $writtenDurable);
            }
        }

        if ($value !== null) {
            $this->write($key, $value, $tags, $durable);
        }

        // An entry that is built around this one depends on what this one depends on
        $this->dependOn($tags);

        return $value;
    }

    protected function beginBuild(string $key, bool $awaited): void
    {
        // The versions of the tags as they are before the first table is read: the entry is written
        // with these. Read only at the write, a save by another process in between - after this build
        // read its table - would give the entry the version that stands for the data after the save.
        $this->getVersions()->getTagVersions([]);

        $this->builds[] = ['key' => $key, 'awaited' => $awaited, 'tags' => [], 'written' => []];
        $this->touched = [];
        self::$building++;
        $this->tableUse->record();
    }

    /**
     * Ends the build at $index and every one that was begun after it and not ended (entries that were
     * asked for and never written): what those read and used, this one has read and used too.
     *
     * @return list<string> The tags of what the build read and used
     */
    protected function endBuilds(int $index): array
    {
        $tables = [];
        $used = [];
        $this->touched = [];

        while (count($this->builds) > $index && ($ended = array_pop($this->builds)) !== null) {
            self::$building--;
            $tables = array_merge($tables, $this->tableUse->stop());
            $used += $ended['tags'];
        }

        $read = $this->getTableTags($tables, false);

        // Nothing read and nothing used: it was made from something the cache cannot see
        if ($read === [] && $used === []) {
            return [self::TAG_UNKNOWN];
        }

        return array_values(array_unique(array_merge($read, array_keys($used), $this->getTableTags($this->getTablesAlwaysRead(), false))));
    }

    /**
     * @return list<string> The tags of every entry this process has read or written, without the one
     *                      for unknown tables
     */
    protected function getTagsReadSoFar(): array
    {
        $tags = [];

        foreach ($this->tagsOf as $tagsOfEntry) {
            foreach ($tagsOfEntry as $tag) {
                $tags[$tag] = true;
            }
        }

        unset($tags[self::TAG_UNKNOWN]);

        return array_map('strval', array_keys($tags));
    }

    /**
     * @param list<string> $tags What the entry being built (the innermost) has come to depend on
     */
    protected function dependOn(array $tags): void
    {
        if ($this->builds === []) {
            return;
        }

        $last = count($this->builds) - 1;

        foreach ($tags as $tag) {
            $this->builds[$last]['tags'][$tag] = true;
        }
    }

    /**
     * The tags of tables. The platform's own tables have theirs like any other: a statement of
     * ConfigBox that changes one is seen, what the platform changes itself is not - as no cache of
     * ConfigBox ever saw it.
     *
     * @param list<string> $tables Without the prefix
     * @param bool $changed Whether these are tables that were changed: the tag of the unknown is then
     *                      always among them, and a table of the settings counts for all of them. Else
     *                      they were read, and the tables of visitors do not count.
     * @return list<string>
     */
    protected function getTableTags(array $tables, bool $changed): array
    {
        $tags = $changed ? [self::TAG_UNKNOWN => true] : [];
        $ofVisitors = $changed ? [] : $this->getTablesOfVisitors();

        foreach ($tables as $table) {
            if (in_array($table, $ofVisitors, true)) {
                continue;
            }

            $tags['table:' . $table] = true;

            if ($changed) {
                foreach ($this->getTablesAlwaysRead() as $always) {
                    if (str_starts_with($table, $always . '_')) {
                        $tags['table:' . $always] = true;
                    }
                }
            }
        }

        return array_keys($tags);
    }

    /**
     * Tables that every entry is taken to be built from: the settings, the store's own data, the
     * languages, and what prices and taxes are worked out with for everybody - currencies, countries
     * and their parts, tax classes and rates, customer groups. What they hold is read once in a
     * request, often before a build begins, and kept: the cache would not see it used. They change
     * seldom, and then nearly everything is out of date anyway.
     *
     * A change of a table whose name starts with one of them and an underscore counts for it too
     * (configbox_config_ai for configbox_config).
     *
     * @return list<string> Without the prefix
     */
    protected function getTablesAlwaysRead(): array
    {
        return [
            'configbox_config',
            'configbox_active_languages',
            'configbox_shopdata',
            'configbox_currencies',
            'configbox_countries',
            'configbox_states',
            'configbox_counties',
            'configbox_cities',
            'configbox_zones',
            'configbox_xref_country_zone',
            'configbox_tax_classes',
            'configbox_tax_class_rates',
            'configbox_groups',
        ];
    }

    /**
     * Tables that hold what belongs to one visitor. An entry is for everybody, so a build that reads
     * them - who is asking, to know the customer group - is not made from them: reading them does not
     * count. Without this, the entry that happens to be built first in a request would be out of date
     * with every request that keeps its session.
     *
     * A change of them still moves their tags on: an entry that names one (`table:configbox_users`)
     * is cleared by it.
     *
     * @return list<string> Without the prefix
     */
    protected function getTablesOfVisitors(): array
    {
        return ['configbox_session', 'configbox_users'];
    }

    /**
     * Another process is building the entry: looks for it until it is there or the wait is over.
     */
    protected function waitFor(string $key, bool $durable): mixed
    {
        $this->stats['waits']++;
        $until = hrtime(true) + self::WAIT_MILLISECONDS * 1000000;

        do {
            usleep(15000);
            $entry = $this->readEntry($this->getStore($durable), $this->getFullKey($key));

            if ($entry !== null) {
                $value = $this->serializer->unserialize($entry, $understood);

                if ($understood && $value !== null) {
                    return $value;
                }
            }
        } while (hrtime(true) < $until);

        return null;
    }

    protected function getFullKey(string $key): string
    {
        return $this->getPrefix() . '.' . $key;
    }

    protected function getVariantKey(string $fullKey, string $set, string $origin): string
    {
        return $fullKey . '@' . $set . substr(md5($origin), 0, 12);
    }

    /**
     * @return string Stands for this installation where several share a store (a server's shared memory)
     */
    protected function getInstallationKey(): string
    {
        // The same as the cache from before this one made of its own file's path: its entries are
        // under this key too and go with the first purge
        return md5(dirname(__DIR__, 3) . '/helpers/cache.php');
    }

    protected function getStore(bool $durable): CacheStore
    {
        if ($this->shared === null || $this->durable === null) {
            $this->durable = $this->durable ?? $this->createDurableStore();
            $this->shared = $this->shared ?? $this->createSharedStore($this->durable);
        }

        return $durable ? $this->durable : $this->shared;
    }

    protected function getVersions(): CacheVersions
    {
        return $this->versions ?? ($this->versions = $this->createVersions());
    }

    /**
     * @return string This request's scheme://host[:port]; '' when there is none (a console run)
     */
    protected function getOrigin(): string
    {
        if ($this->origin === null) {
            $base = KenedoPlatform::p()->getUrlBase();
            $parts = parse_url(is_string($base) ? $base : '');
            $this->origin = (is_array($parts) && isset($parts['scheme'], $parts['host']))
                ? $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '')
                : '';
        }

        return $this->origin;
    }

    /**
     * The store for entries in general: shared memory where the server has it, the files otherwise.
     */
    protected function createSharedStore(CacheStore $durable): CacheStore
    {
        return ApcuStore::isUsable() ? new ApcuStore() : $durable;
    }

    /**
     * The store for entries that have to stay when shared memory runs full.
     */
    protected function createDurableStore(): CacheStore
    {
        return $this->hostStore ?? new FileStore($this->getPlatformCacheDir() . '/configbox');
    }

    protected function createVersions(): CacheVersions
    {
        return ($this->hostStore !== null)
            ? new StoredVersions($this->hostStore, $this->getInstallationKey() . '-versions')
            : new CacheVersions($this->getPlatformCacheDir());
    }

    protected function getPlatformCacheDir(): string
    {
        $dir = KenedoPlatform::p()->getDirCache();

        return is_string($dir) ? rtrim($dir, '/') : sys_get_temp_dir();
    }
}
