<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * A search of the website that answers for the catalog in the place of CBX's own (Joomla's Smart Search).
 */
interface SearchProviders
{
    /**
     * Lets the website's search name itself to Catalog\Search\SearchProviders::add(). Called once per request,
     * before the first search.
     */
    public function announce(): void;
}
