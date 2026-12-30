<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The host's own site search, as far as ConfigBox's products are part of it.
 *
 * Only on a host with a site search ConfigBox can feed: ask the container whether it has this interface.
 */
interface SearchIndex
{
    /**
     * Hands products to the host's site search, so that it reads them again, or drops one that is no
     * longer to be found. The host only puts them where its search finds them; what a product's
     * entry says is ConfigBox's.
     *
     * @param list<int> $productIds ConfigBox product ids
     * @return bool true when handed over; false where the search's adapter is not there or switched off
     */
    #[PlatformMethod('updateSearchIndex')]
    public function updateSearchIndex(array $productIds): bool;
}
