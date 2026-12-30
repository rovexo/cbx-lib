<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * A search engine that can answer "which products match these words?": Joomla's Smart Search, CBX's own search
 * (BuiltInSearch), a store's search service. Whoever asks sees product ids and scores only (CatalogSearch), so a new
 * engine is one class and no change to its callers.
 *
 * Ids and scores, never titles, links or prices. What a caller shows of a product, and whether the visitor may see
 * it, is decided by the caller's own rules: an engine's index is made once for everybody and cannot know.
 *
 * Register an instance with SearchProviders::add(), or return it from the event onConfigboxGetCatalogSearchProviders.
 *
 * The methods have no return types because stores implement this interface: a class without them would be an error.
 *
 * @see docs/customization/com_configbox_site_search.md
 */
#[LegacyName('ConfigboxCatalogSearchProvider')]
interface SearchProvider
{
    /**
     * @return string A short, stable name for logs and for the `searchedBy` a caller reports, e.g. joomla-finder
     */
    public function getName();

    /**
     * Whether the engine can answer now: installed, switched on, its index built. Asked before every search; an
     * engine that says no is passed over without a line in the log.
     *
     * @return bool
     */
    public function isAvailable();

    /**
     * Finds products that match the words, best first.
     *
     * Words are alternatives, not all required: a product that matches more of them, or in weightier places, ranks
     * higher, but one that matches a single word belongs in the list. The callers are assistants that turn a
     * visitor's request into a query, and a wrong "nothing matches" makes them say that the store has no such product.
     *
     * @param string $query What the visitor or assistant typed
     * @param string $languageTag e.g. de-DE: search the texts of this language
     * @param int $limit At most this many hits
     * @return list<array{productId: int, score: float}>|null Best first, empty for "searched, no match"; null when
     *                                                        the engine could not search (the next one is asked)
     */
    public function search($query, $languageTag, $limit);
}
