<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Finder;

use Exception;
use KenedoObserver;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;
use Rovexo\CbxCore\Catalog\Search\IndexableProducts;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * THE CATALOG INDEX - the "short set" the product finder is briefed with: one entry per product the visitor may
 * be offered. It rides in every conversation's prefix and is paid for on every turn, so it is lean; the depth is
 * fetched per product once the conversation has narrowed to a shortlist.
 *
 * VISIBILITY IS NOT THIS CLASS'S CALL ALONE. Core knows about publishing and nothing else; a store where products
 * are gated per customer group, country or contract narrows the list with the event
 * `onConfigboxFilterCatalogIndexProductIds($productIds)`: an observer returns the ids to keep, or NULL for no
 * opinion. The answers INTERSECT, and an observer that throws withholds the whole catalog: a mistake there must
 * cost a proposal, never leak one.
 *
 * WHAT IS REMEMBERED: the index and the visitor's product ids, once each, for as long as this object lives (the
 * request). Not per language and not per customer group, although titles, prices and the price status depend on
 * both: a process that changes language or customer in the middle reads the first one's index, as it always did.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Finder\CatalogIndex` in
 * `<customization>/src/Assistant/Advisor/Finder/`.
 */
class CatalogIndex
{
    /** The index holds at most this many products; the rest are reachable through find_products */
    public const MAX_PRODUCTS = 250;

    public const EVENT_FILTER = 'onConfigboxFilterCatalogIndexProductIds';

    /** @var array<int, array<string, mixed>>|null The index, once it was built */
    protected ?array $index = null;

    /** @var array<int, int>|null The products this visitor may be offered, once they were read */
    protected ?array $productIds = null;

    public function __construct(protected CatalogEntries $entries, protected IndexableProducts $products)
    {
    }

    /**
     * @return array<int, array<string, mixed>> The entries by product id, in storefront order; empty when the catalog could not be read (logged)
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getCatalogIndex')]
    public function get(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }

        try {
            $index = $this->build();
        } catch (Exception $e) {
            // An empty index is survivable - the assistant says it cannot see the catalog right now instead of
            // inventing one. A thrown exception here would take the whole conversation
            KLog::log('Chat advisor catalog index could not be built, so the product finder has no catalog this request: ' . $e->getMessage(), 'error');
            $index = [];
        }

        return $this->index = $index;
    }

    /**
     * Builds the index anew, without remembering it.
     *
     * @return array<int, array<string, mixed>> By product id
     * @throws Exception
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::buildCatalogIndex')]
    public function build(): array
    {
        $productIds = $this->getProductIds();

        if (!\count($productIds)) {
            return [];
        }

        $index = [];
        $truncated = 0;

        foreach ($productIds as $productId) {
            if (\count($index) >= static::MAX_PRODUCTS) {
                $truncated++;
                continue;
            }

            $entry = $this->entries->build($productId);

            if ($entry !== null) {
                $index[$productId] = $entry;
            }
        }

        if ($truncated) {
            // Logged rather than silently dropped: a store that outgrows the prefix needs to know that its
            // assistant is only seeing part of the catalog
            KLog::log('Chat advisor catalog index held at ' . static::MAX_PRODUCTS . ' products; '
                . $truncated . ' more exist and are reachable through find_products but are not in the brief.', 'notice');
        }

        return $index;
    }

    /**
     * Every product THIS visitor may be offered, uncapped, in storefront order: every published product (the
     * site search's definition of the catalog), narrowed by the store's observers. find_products searches this,
     * so a product past the index's cap is still found.
     *
     * @return array<int, int> id => id
     * @throws Exception
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getCatalogProductIds')]
    public function getProductIds(): array
    {
        if ($this->productIds !== null) {
            return $this->productIds;
        }

        $productIds = $this->getPublishedProductIds();

        if (\count($productIds)) {
            $productIds = $this->filterProductIds($productIds);
        }

        return $this->productIds = $productIds;
    }

    /**
     * Lets a site narrow the catalog to what THIS visitor may be offered.
     *
     * @param array<int, int> $productIds id => id
     * @return array<int, int> id => id
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::filterCatalogIndexProductIds')]
    public function filterProductIds(array $productIds): array
    {
        try {
            $returns = KenedoObserver::triggerEvent(static::EVENT_FILTER, [$productIds]);
        } catch (Exception $e) {
            // Withhold, do not fall open: an observer that throws while deciding who may see what must not have
            // its answer read as "everything"
            KLog::log('Chat advisor catalog index filter threw, so the catalog is withheld this request: ' . $e->getMessage(), 'error');

            return [];
        }

        foreach (LooseValue::items($returns) as $observerClass => $allowed) {
            if ($allowed === null) {
                continue;
            }

            if (!\is_array($allowed)) {
                KLog::log('Chat advisor catalog index filter from ' . $observerClass . ' was ignored: it must return an array of '
                    . 'product ids or NULL.', 'warning');
                continue;
            }

            $keep = [];

            foreach ($allowed as $productId) {
                $productId = LooseValue::number($productId);

                if (isset($productIds[$productId])) {
                    $keep[$productId] = $productId;
                }
            }

            $productIds = $keep;
        }

        return $productIds;
    }

    /**
     * Forgets the index and the visitor's product ids: the next question builds them again.
     */
    public function forget(): void
    {
        $this->index = null;
        $this->productIds = null;
    }

    /**
     * @return array<int, int> Every published product, id => id, in storefront order
     * @throws Exception
     */
    protected function getPublishedProductIds(): array
    {
        return $this->products->getIds();
    }
}
