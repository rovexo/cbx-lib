<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

use KenedoObserver;
use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\SearchProviders as HostSearch;
use Throwable;

/**
 * One way in to "search the catalog", whatever engine answers.
 *
 * The assistant that advises visitors, the store's tools for AI agents and the hosts' search pages ask search() and
 * get ranked product ids. The engines, in the order they are asked:
 *
 * - the host's search, when its integration registers one (Joomla: Smart Search);
 * - a store's own, returned from the event onConfigboxGetCatalogSearchProviders;
 * - CBX's own (BuiltInSearch), always last.
 *
 * The first engine with hits answers. One that cannot search or finds nothing hands over to the next, so CBX's own
 * catches what an index of whole words misses ("bench" in "workbench").
 *
 * NO CHECK OF WHO MAY SEE WHAT. Hits come from an index made for everybody: every caller keeps the ids of its own
 * visible products only and applies its own rules about prices.
 */
class CatalogSearch
{
    public const EVENT = 'onConfigboxGetCatalogSearchProviders';

    /** Whether the host was asked for its search in this request */
    protected bool $isHostAsked = false;

    /**
     * @param HostSearch|null $host Null on a host without a search of its own that answers here
     */
    public function __construct(protected SearchProviders $providers, protected BuiltInSearch $builtIn, protected ?HostSearch $host = null)
    {
    }

    /**
     * @param string $languageTag Empty for the current language
     * @param int $limit At most this many hits. Ask for more when you filter them afterwards.
     * @return array{searchedBy: string, hits: list<array{productId: int, score: float}>} searchedBy is the engine's name
     */
    #[LegacyName('ConfigboxCatalogSearchHelper::search')]
    public function search(string $query, string $languageTag = '', int $limit = 50): array
    {
        $query = \trim($query);
        $languageTag = $languageTag ?: (string) KText::getLanguageTag();
        $limit = \max(1, $limit);
        $searchedBy = '';

        foreach ($this->getProviders() as $provider) {
            try {
                if (!$provider->isAvailable()) {
                    continue;
                }

                $hits = $provider->search($query, $languageTag, $limit);
            } catch (Throwable $e) {
                KLog::log('Catalog search: provider "' . $provider->getName() . '" failed, the next one answers: ' . $e->getMessage(), 'error');
                continue;
            }

            if ($hits === null) {
                continue;
            }

            $searchedBy = $provider->getName();
            $hits = $this->toHits($hits, $limit);

            if ($hits !== []) {
                return ['searchedBy' => $searchedBy, 'hits' => $hits];
            }
        }

        return ['searchedBy' => $searchedBy, 'hits' => []];
    }

    /**
     * @return list<SearchProvider> In the order they are asked
     */
    #[LegacyName('ConfigboxCatalogSearchHelper::getProviders')]
    public function getProviders(): array
    {
        $this->askHost();

        $providers = \array_replace($this->providers->getAll(), $this->askObservers());

        // CBX's own always is there and always comes last: another engine that takes its name does not move it
        unset($providers[BuiltInSearch::NAME]);
        $providers[BuiltInSearch::NAME] = $this->builtIn;

        return \array_values($providers);
    }

    /**
     * Lets the host register its search, once a request.
     */
    protected function askHost(): void
    {
        if ($this->isHostAsked) {
            return;
        }

        $this->isHostAsked = true;

        try {
            $this->host?->announce();
        } catch (Throwable $e) {
            KLog::log('Catalog search: asking the host for its search failed, the built-in search answers: ' . $e->getMessage(), 'error');
        }
    }

    /**
     * @return array<string, SearchProvider>
     */
    protected function askObservers(): array
    {
        try {
            $answers = KenedoObserver::triggerEvent(static::EVENT, []);
        } catch (Throwable $e) {
            KLog::log('Catalog search: an observer threw in ' . static::EVENT . ': ' . $e->getMessage(), 'error');

            return [];
        }

        $providers = [];

        foreach (\is_array($answers) ? $answers : [] as $observer => $answer) {
            foreach (\is_array($answer) ? $answer : [$answer] as $provider) {
                if ($provider instanceof SearchProvider) {
                    $providers[$provider->getName()] = $provider;
                } elseif ($provider !== null) {
                    KLog::log('Catalog search: ' . $observer . ' returned something that is not a ' . SearchProvider::class . ' from ' . static::EVENT . '; ignored.', 'warning');
                }
            }
        }

        return $providers;
    }

    /**
     * @param mixed $answer What an engine answered
     * @return list<array{productId: int, score: float}> Each product once
     */
    protected function toHits(mixed $answer, int $limit): array
    {
        $hits = [];

        foreach (\is_array($answer) ? $answer : [] as $hit) {
            $productId = \is_array($hit) ? $this->toNumber($hit['productId'] ?? 0) : 0;

            if (!\is_array($hit) || $productId < 1 || isset($hits[(int) $productId])) {
                continue;
            }

            $hits[(int) $productId] = ['productId' => (int) $productId, 'score' => $this->toNumber($hit['score'] ?? 0)];
        }

        return \array_slice(\array_values($hits), 0, $limit);
    }

    protected function toNumber(mixed $value): float
    {
        return \is_scalar($value) ? (float) $value : 0.0;
    }
}
