<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Cache;

use ConfigboxDraftVisibility;
use KenedoPlatform;
use KLog;
use Rovexo\CbxCore\Catalog\Answers\AnswerRecords;
use Rovexo\CbxCore\Catalog\AssignmentMap;
use Rovexo\CbxCore\Catalog\Products\ProductRecords;
use Rovexo\CbxCore\Catalog\Questions\QuestionRecords;
use Rovexo\CbxCore\Configurator\Calculations\CalculationMatrices;
use Rovexo\CbxCore\Configurator\Calculations\CalculationRecords;
use Rovexo\CbxCore\Customer\CustomerGroupRecords;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\CachePurge;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;
use Rovexo\CbxCore\Payment\PaymentMethodCountries;
use Rovexo\CbxCore\Pricing\ProductPricing;
use Rovexo\CbxCore\Pricing\Tax\TaxRateTable;
use Throwable;

/**
 * The proof that a save left no cache entry out of date. For test and development sites: the system variable
 * `cache_check` switches it on ('1'), and then every save builds the whole catalogue's cache anew - far too
 * costly for a store.
 *
 * With the check on:
 *  - warm() reads the catalogue's entries before a back office request runs its task, so that there are
 *    entries to compare after the save;
 *  - after the save (CacheAfterChanges::purge()) check() builds every entry the save kept anew and compares.
 *    An entry that differs was made from something the save changed without the cache knowing - a table read
 *    before the entry's build began and held in a variable, say. The whole cache is then purged;
 *  - what was seen is in two system variables: `cache_check_log` (the newest 400 saves: the tables changed,
 *    how many entries were kept) and `cache_check_findings` (the newest 100 findings). A test run reads the
 *    findings at its end.
 *
 * The catalogue's entries are those of getBuilders(). An entry a store's own code keeps is not checked.
 */
class CatalogEntryCheck
{
    public function __construct(
        protected Cache $cache,
        protected CacheEntries $entries,
        protected CachePurge $cachePurge,
        protected ProcessMemory $memory,
        protected SystemVariables $systemVariables,
        protected CurrentRequest $currentRequest,
        protected ProductRecords $products,
        protected QuestionRecords $questions,
        protected AnswerRecords $answers,
        protected ProductPricing $pricing,
        protected CalculationRecords $calculations,
        protected CalculationMatrices $matrices,
        protected AssignmentMap $assignmentMap,
        protected PaymentMethodCountries $paymentMethodCountries,
        protected CustomerGroupRecords $groups,
        protected TaxRateTable $taxRates,
        protected RecordTexts $texts
    ) {
    }

    /**
     * @return bool Whether saves are followed by the check (system variable `cache_check` is '1')
     */
    public function isOn(): bool
    {
        return $this->systemVariables->get('cache_check') === '1';
    }

    /**
     * With the check on, and nothing without it: reads the catalogue's entries the way the storefront does,
     * before a request of the back office that may change data runs its task. An entry that is missing is built
     * from the data as it is before the change - in a test run, saves mostly follow a purge by the fixtures,
     * and there would be nothing to compare.
     *
     * The request itself then starts as it would without the check: what was read is dropped from the
     * process's memory.
     */
    #[LegacyName('ConfigboxCacheHelper::warmEntriesBeforeChanges')]
    public function warm(): void
    {
        if (!$this->isOn()) {
            return;
        }

        try {
            ConfigboxDraftVisibility::runWith(false, function (): void {
                $productIds = $this->getProductIds();
                $languageTags = $this->getLanguageTags();

                $this->products->getAll();
                $this->assignmentMap->get();
                $this->paymentMethodCountries->getMap();
                $this->taxRates->get();
                $this->groups->get(1);

                foreach ($languageTags as $languageTag) {
                    $this->texts->get(1, 1, $languageTag);
                }

                foreach ($productIds as $productId) {
                    $this->questions->getOfProduct($productId);
                    $this->answers->getOfProduct($productId);
                    $this->pricing->getOfProduct($productId);
                    $this->calculations->getOfProduct($productId);
                    $this->matrices->getOfProduct($productId);
                }
            });
        } catch (Throwable $e) {
            // Data a test left half-made: the check then has fewer entries, the request runs as it would
            KLog::log('Cache check: the entries could not all be read before the request. ' . $e->getMessage(), 'warning');
        }

        $this->memory->forget();
    }

    /**
     * Builds every entry of the catalogue that the cache holds anew and compares. When one differs: logs an
     * error, purges the whole cache and adds a line to the system variable `cache_check_findings`.
     *
     * Runs whether the check is switched on or not: the switch is CacheAfterChanges' to ask.
     *
     * @param array<array-key, mixed> $tables The tables the request changed, without the prefix - for the message
     * @return list<string> The keys of the entries that were out of date
     */
    #[LegacyName('ConfigboxCacheHelper::checkEntriesAfterChanges')]
    public function check(array $tables = []): array
    {
        $tables = \array_map(static fn (mixed $table): string => \is_scalar($table) ? (string) $table : '', $tables);

        // As visitors read them: not what a session of the builder sees of records nobody released
        $stale = ConfigboxDraftVisibility::runWith(false, function (): array {
            $stale = [];

            foreach ($this->getBuilders() as $key => $build) {
                $visibleKey = $this->entries->getVisibleKey($key);
                $kept = $this->cache->get($visibleKey);

                if ($kept === null) {
                    continue;
                }

                // Built in a build of its own: what the loader writes on the way replaces the entry
                $scratchKey = 'cachecheck.' . \md5($key);
                $fresh = $this->cache->remember($scratchKey, $build);
                $this->cache->delete($scratchKey);

                if (\serialize($kept) === \serialize($fresh)) {
                    continue;
                }

                // A save of another request in between is no finding: its own invalidation leaves the entry
                // behind. So the entry must still be there unchanged, and differ from a second build too
                $keptNow = $this->cache->get($visibleKey);

                if ($keptNow === null || \serialize($keptNow) !== \serialize($kept)) {
                    continue;
                }

                $fresh = $this->cache->remember($scratchKey, $build);
                $this->cache->delete($scratchKey);

                if (\serialize($kept) !== \serialize($fresh)) {
                    $stale[] = $key;
                }
            }

            return $stale;
        });

        $stale = \is_array($stale) ? \array_values(\array_filter($stale, '\is_string')) : [];

        $this->memory->forget();

        if ($stale !== []) {
            KLog::log('Cache check: after a save that changed the tables [' . \implode(', ', $tables) . '] these entries were kept and are out of date: ' . \implode(', ', $stale) . '. The whole cache was purged.', 'error');
            $this->cachePurge->purge();

            $this->addLine('cache_check_findings', '[' . \implode(', ', $tables) . '] => ' . \implode(', ', $stale) . ' (' . $this->getWhere() . ')', 100);
        }

        return $stale;
    }

    /**
     * @return int How many of the catalogue's entries the cache holds and takes for current
     */
    public function countKept(): int
    {
        $count = ConfigboxDraftVisibility::runWith(false, function (): int {
            $count = 0;

            foreach (\array_keys($this->getBuilders()) as $key) {
                $count += ($this->cache->getTags($this->entries->getVisibleKey($key)) !== null) ? 1 : 0;
            }

            return $count;
        });

        return \is_int($count) ? $count : 0;
    }

    /**
     * Adds a line to what the checks have seen (system variable `cache_check_log`, the newest 400 lines), with
     * the controller and task of the request in front.
     */
    public function note(string $line): void
    {
        $this->addLine('cache_check_log', $this->getWhere() . ' ' . $line, 400);
    }

    /**
     * The catalogue's entries and what builds each.
     *
     * @return array<string, callable(): mixed> Key => what gives the value as the cache keeps it
     */
    public function getBuilders(): array
    {
        $productIds = $this->getProductIds();
        $languageTags = $this->getLanguageTags();

        $builders = [
            'products' => fn (): array => $this->products->buildAll(),
            'assignments' => fn (): ?array => $this->assignmentMap->build(),
            'paymentMethodAssignments' => fn (): ?array => $this->paymentMethodCountries->build(),
            'groups' => fn (): array => $this->groups->build(),
            'taxrates' => fn (): array => $this->taxRates->build(),
        ];

        foreach ($languageTags as $languageTag) {
            $builders['translations.' . $languageTag] = fn (): array => $this->texts->build($languageTag);
        }

        foreach ($productIds as $productId) {
            $builders['products.' . $productId] = fn (): ?object => $this->products->build($productId);
            $builders['elements.product_' . $productId] = fn (): array => $this->questions->build($productId);
            $builders['answers.product_' . $productId] = fn (): array => $this->answers->build($productId);
            $builders['pricing.product_' . $productId] = fn (): array => $this->pricing->build($productId);
            $builders['calculations.product_' . $productId] = fn (): array => $this->calculations->build($productId);
            $builders['calcMatrices.product_' . $productId] = fn (): array => $this->matrices->build($productId);
        }

        return $builders;
    }

    /**
     * @return list<int> The ids of all products, released or not
     */
    protected function getProductIds(): array
    {
        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT `id` FROM `#__cbx_products`');

        return \array_values(\array_map('\intval', $db->loadResultList()));
    }

    /**
     * @return list<string> The tags of the store's active languages
     */
    protected function getLanguageTags(): array
    {
        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT `tag` FROM `#__cbx_active_languages`');

        return \array_values(\array_map('\strval', $db->loadResultList()));
    }

    /**
     * @return string The request's controller and task: "adminproducts.store"
     */
    protected function getWhere(): string
    {
        $request = $this->currentRequest->get();

        return $request->getKeyword('controller', '') . '.' . $request->getKeyword('task', '');
    }

    /**
     * Adds a line to a system variable that holds lines, and keeps the newest $keep of them.
     */
    protected function addLine(string $variable, string $line, int $keep): void
    {
        $lines = \array_filter(\explode("\n", (string) $this->systemVariables->get($variable)), static fn (string $kept): bool => $kept !== '');
        $lines[] = $line;

        $this->systemVariables->set($variable, \implode("\n", \array_slice($lines, -$keep)));
    }
}
