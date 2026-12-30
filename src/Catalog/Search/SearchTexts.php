<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

use KLog;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\Paths;

/**
 * What the built-in search reads: every product's fields in lower case with their weight, per language.
 *
 * Making them takes a few queries per product, seconds in a catalog of hundreds, so they are kept in CBX's cache
 * until the catalog changes:
 * - every change the search index hears of (IndexUpdates::request()) calls invalidate(), which writes a new stamp to a
 *   file that every process reads. The stamp is part of the cache's key, so an import on the command line empties the
 *   copy of the web's processes as well, whose memory it cannot reach;
 * - emptying the cache drops them with everything else.
 *
 * A store whose own search fields come from data CBX does not store calls invalidate() after changing that data.
 */
class SearchTexts implements Forgettable
{
    /** @var array<string, array<int, list<array{text: string, weight: float}>>> Language tag => product id => fields, read under $stamp */
    protected array $texts = [];

    protected ?string $stamp = null;

    public function __construct(
        protected IndexableProducts $products,
        protected SearchDocuments $documents,
        protected FieldWeights $weights,
        protected CacheEntries $cache,
        protected Paths $paths,
        ProcessMemory $memory
    ) {
        $memory->add($this);
    }

    /**
     * @return array<int, list<array{text: string, weight: float}>> By product
     */
    public function getOfLanguage(string $languageTag): array
    {
        // Read BEFORE the texts are made: a change that lands meanwhile writes a new stamp, and what was made from the old
        // state is kept under the old one, where nobody looks
        $stamp = $this->readStamp();

        if ($stamp !== $this->stamp) {
            $this->texts = [];
            $this->stamp = $stamp;
        }

        return $this->texts[$languageTag] ??= $this->load($stamp, $languageTag);
    }

    /**
     * The catalog changed: what is kept is out of date, in this process and in every other.
     */
    #[LegacyName('ConfigboxCatalogSearchBuiltinProvider::invalidate')]
    public function invalidate(): void
    {
        $oldStamp = $this->readStamp();

        $this->forget();

        $file = $this->getStampFile();

        if (@\file_put_contents($file, \uniqid('', true)) === false) {
            KLog::log('Catalog search: could not write "' . $file . '". Searches may answer from texts read before the last catalog change until the next cache clear. Make the directory writable for both the web server and CLI users.', 'error');

            return;
        }

        // Nobody asks for the old key again, but a cache of files would keep one copy per change
        foreach ($this->products->getLanguageTags() as $languageTag) {
            $this->cache->delete($this->getCacheKey($oldStamp, $languageTag));
        }
    }

    /**
     * Drops what this process holds. The shared cache stays.
     */
    #[LegacyName('ConfigboxCatalogSearchBuiltinProvider::forget')]
    public function forget(): void
    {
        $this->texts = [];
        $this->stamp = null;
    }

    /**
     * @return array<int, list<array{text: string, weight: float}>>
     */
    protected function load(string $stamp, string $languageTag): array
    {
        // Only the store's languages are kept: the tag comes from a tool's call, and a cache of files makes a path of the key
        if (!\in_array($languageTag, $this->products->getLanguageTags(), true)) {
            return $this->make($languageTag);
        }

        $key = $this->getCacheKey($stamp, $languageTag);
        $texts = $this->cache->get($key);

        if (\is_array($texts)) {
            /** @var array<int, list<array{text: string, weight: float}>> $texts Written below, under a key of its own */
            return $texts;
        }

        $texts = $this->make($languageTag);
        $this->cache->set($key, $texts);

        return $texts;
    }

    /**
     * @return array<int, list<array{text: string, weight: float}>>
     */
    protected function make(string $languageTag): array
    {
        $texts = [];

        foreach ($this->products->getIds() as $productId) {
            foreach ($this->documents->get($productId, $languageTag, false)['fields'] ?? [] as $field) {
                $texts[$productId][] = [
                    'text' => \mb_strtolower(\implode(' ', $field['values']), 'UTF-8'),
                    'weight' => $this->weights->getOf($field['context']) * $field['boost'],
                ];
            }
        }

        return $texts;
    }

    protected function getCacheKey(string $stamp, string $languageTag): string
    {
        return 'catalogsearch.builtin.' . \md5($stamp) . '.' . $languageTag;
    }

    /**
     * @return string '0' until the first change. Read from the file every time: a process that lives long has to see a change of another
     */
    protected function readStamp(): string
    {
        $file = $this->getStampFile();
        \clearstatcache(true, $file);
        $stamp = \is_file($file) ? \trim((string) @\file_get_contents($file)) : '';

        return ($stamp !== '') ? $stamp : '0';
    }

    /**
     * @return string Outside the folder that emptying the cache removes
     */
    protected function getStampFile(): string
    {
        return $this->paths->getDirCache() . '/configbox_catalogsearch_stamp';
    }
}
