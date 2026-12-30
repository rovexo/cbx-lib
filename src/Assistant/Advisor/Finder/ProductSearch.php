<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Finder;

use Exception;
use KLog;
use KText;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;
use Rovexo\CbxCore\Catalog\Search\CatalogSearch;
use Rovexo\CbxCore\Catalog\Search\SearchWords;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Searches the catalog for the find_products tool, through the store's catalog search (Smart Search on Joomla,
 * an integration's own search, the built-in scorer otherwise), so that the advisor finds what the site search
 * finds.
 *
 * The search's hits are only candidates: it answers from an index built for everybody. A product is returned
 * only if THIS visitor may be offered it (CatalogIndex::getProductIds()), so a product the visitor may not see
 * cannot be found by searching for it - and one past the index's cap still can. Products whose summary line (the
 * store's information sources) holds a query word follow the search's hits.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Finder\ProductSearch` in
 * `<customization>/src/Assistant/Advisor/Finder/`.
 */
class ProductSearch
{
    public function __construct(
        protected CatalogIndex $index,
        protected CatalogEntries $entries,
        protected CatalogSearch $search,
        protected SearchWords $words
    ) {
    }

    /**
     * @param string $query What the model searched for
     * @param int    $limit The most entries to return
     * @return list<array<string, mixed>> The matching index entries, best first
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::findCatalogProducts')]
    public function find(string $query, int $limit): array
    {
        try {
            $visible = $this->index->getProductIds();
        } catch (Exception $e) {
            KLog::log('Chat advisor: find_products could not tell which products this visitor may be offered, so it found nothing: ' . $e->getMessage(), 'error');

            return [];
        }

        if (!\count($visible)) {
            return [];
        }

        $index = $this->index->get();

        // Over-fetches, because candidates dropped here must not shrink the result below the limit
        $matches = [];

        foreach ($this->search($query, \max(100, $limit * 4)) as $hit) {
            $productId = LooseValue::number(LooseValue::items($hit)['productId'] ?? null);

            if (!isset($visible[$productId])) {
                continue;
            }

            // Past the index's cap a product has no entry yet - built here, the same way
            $entry = $index[$productId] ?? $this->entries->build($productId);

            if ($entry !== null) {
                $matches[] = $entry;
            }

            if (\count($matches) >= $limit) {
                break;
            }
        }

        // The summary line is the one thing the brief carries that the search index does not: it comes from the
        // store's information sources, written FOR this choice. So products whose summary holds a query word
        // follow the search's hits, most words first.
        if (\count($matches) < $limit) {
            $words = $this->getWords($query);
            $found = [];

            foreach ($matches as $match) {
                $found[LooseValue::number($match['id'] ?? null)] = true;
            }

            $scored = [];

            foreach ($index as $productId => $entry) {
                if (isset($found[$productId]) || empty($entry['summary'])) {
                    continue;
                }

                $summary = \mb_strtolower(LooseValue::text($entry['summary']), 'UTF-8');
                $score = 0;

                foreach ($words as $word) {
                    if (\mb_strpos($summary, LooseValue::text($word)) !== false) {
                        $score++;
                    }
                }

                if ($score > 0) {
                    $scored[$productId] = $score;
                }
            }

            \arsort($scored);

            foreach (\array_keys($scored) as $productId) {
                if (\count($matches) >= $limit) {
                    break;
                }

                $matches[] = $index[$productId];
            }
        }

        return $matches;
    }

    /**
     * @return array<array-key, mixed> The hits of the store's catalog search in the request's language, each with a productId, best first
     */
    protected function search(string $query, int $limit): array
    {
        return $this->search->search($query, (string) KText::getLanguageTag(), $limit)['hits'];
    }

    /**
     * @return array<array-key, mixed> The words of a query, as the built-in search splits it
     */
    protected function getWords(string $query): array
    {
        return $this->words->getOf($query);
    }
}
