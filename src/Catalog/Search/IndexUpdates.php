<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

use ConfigboxDraftVisibility;
use KenedoObserver;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Platform\SearchIndex;
use Throwable;

/**
 * Has the website's search read changed products again, once, at the end of the request.
 *
 * Later and each product once, because the records of one product come in bursts: a save stores the product and its
 * translations, a copy or an import hundreds of its questions and answers. It is also late enough that what the request
 * wrote is committed, or taken back: reading an unchanged product again does no harm.
 */
class IndexUpdates
{
    /** For a search a store feeds itself: the products' ids. The documents are SearchDocuments' */
    public const EVENT = 'onConfigboxSearchIndexUpdate';

    /** @var array<int, int> The products that wait, id => id */
    protected array $waiting = [];

    protected bool $isQueued = false;

    /**
     * @param SearchIndex|null $hostIndex Null on a host without a search of its own
     */
    public function __construct(protected IndexableProducts $products, protected SearchTexts $texts, protected Kernel $kernel, protected ?SearchIndex $hostIndex = null)
    {
    }

    /**
     * Asks for products to be read again. The host decides for each: put it into its index, or take it out when it may
     * not be listed any more.
     *
     * @param array<int> $productIds
     */
    #[LegacyName('ConfigboxSearchIndexHelper::requestUpdate')]
    public function request(array $productIds): void
    {
        // A search later in this request must not answer from what was read before the change, nor one in another process
        $this->products->forget();
        $this->texts->invalidate();

        foreach (\array_filter($productIds) as $productId) {
            $this->waiting[$productId] = $productId;
        }

        if ($this->waiting !== [] && !$this->isQueued) {
            $this->isQueued = true;
            // Without a name: the queue keeps one piece of work per name, and this one belongs to this object
            $this->kernel->atEndOfRequest(function (): void {
                $this->flush();
            });
        }
    }

    /**
     * Hands over the products that wait. It never throws: at the end of a request that would only turn a saved record
     * into an error page.
     */
    #[LegacyName('ConfigboxSearchIndexHelper::flushPendingUpdates')]
    public function flush(): void
    {
        $productIds = \array_values($this->waiting);
        $this->waiting = [];
        $this->isQueued = false;

        if ($productIds === []) {
            return;
        }

        try {
            // Once more, now that the request's writes are committed: a search of another process between request() and
            // the commit read the old state and may have kept it under the new stamp
            $this->texts->invalidate();

            // The index is the public's, also when the request that changed something sees drafts
            ConfigboxDraftVisibility::runWith(false, function () use ($productIds): void {
                $this->hostIndex?->updateSearchIndex($productIds);
                KenedoObserver::triggerEvent(static::EVENT, [$productIds]);
            });
        } catch (Throwable $e) {
            KLog::log('Site search: updating the index for products ' . \implode(', ', $productIds) . ' failed - they stay as they were until the next full index run: ' . $e->getMessage(), 'error');
        }
    }
}
