<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\ProcessScoped;

/**
 * The search engines the host or a store registered. They stay for the next request of the same process: who
 * registers one may do so once, when its code is loaded.
 */
class SearchProviders implements ProcessScoped
{
    /** @var array<string, SearchProvider> */
    protected array $providers = [];

    /**
     * @param SearchProvider $provider Takes the place of one with the same name
     */
    #[LegacyName('ConfigboxCatalogSearchHelper::registerProvider')]
    public function add(SearchProvider $provider): void
    {
        $this->providers[$provider->getName()] = $provider;
    }

    /**
     * @return array<string, SearchProvider> Name => engine
     */
    public function getAll(): array
    {
        return $this->providers;
    }
}
