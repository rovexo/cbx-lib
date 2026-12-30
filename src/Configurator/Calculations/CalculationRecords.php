<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Calculations;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Calculations as the engine reads them: a calculation's name and type with the fields of its kind - a
 * matrix's settings, a code's, a formula's (`calc`).
 *
 * A product's calculations are one cache entry (`calculations.product_<id>`). A calculation without a
 * product (one every product may use) is among "the calculations of product 0".
 *
 * The encoded engine asks get() for every calculation it works out.
 */
class CalculationRecords implements Forgettable
{
    /** @var array<int, array<int|string, object>> Product id => its calculations by id */
    protected array $records = [];

    public function __construct(protected CacheEntries $entries, protected CalculationAssignments $assignments, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * @return object|null The calculation (a ConfigboxCalculationData); null for one that is not there
     */
    #[LegacyName('ConfigboxCacheHelper::getCalculation')]
    public function get(int $calculationId): ?object
    {
        $calculations = $this->getOfProduct($this->assignments->getProductId($calculationId) ?: 0);

        return $calculations[$calculationId] ?? null;
    }

    /**
     * A product's calculations by id. By reference, as before: a caller that binds the list by reference and
     * changes it changes what later callers get.
     *
     * @return array<int|string, object>
     */
    #[LegacyName('ConfigboxCacheHelper::getCalculationsForProduct')]
    public function &getOfProduct(int $productId): array
    {
        if (!isset($this->records[$productId])) {
            $this->records[$productId] = $this->entries->remember('calculations.product_' . $productId, fn (): array => $this->build($productId));
        }

        if (Cache::$building !== 0) {
            $this->entries->touch('calculations.product_' . $productId);
        }

        return $this->records[$productId];
    }

    /**
     * A product's calculations as the cache keeps them, and writes them there: called outside getOfProduct(),
     * it replaces the entry by one that every save leaves behind. Reads the tables; getOfProduct() is the way
     * to the records. Also what the cache's check mode builds to compare an entry with.
     *
     * @return array<int|string, object>
     */
    #[LegacyName('ConfigboxCacheHelper::writeCalculationModelCache')]
    public function build(int $productId): array
    {
        $db = KenedoPlatform::getDb();

        $db->setQuery('
		SELECT m.name, m.type, t.*, f.*, m.id, e.calc, m.product_id
		FROM `#__cbx_calculations` AS m
		LEFT JOIN `#__cbx_calculation_matrices` AS t ON t.id = m.id
		LEFT JOIN `#__cbx_calculation_codes` AS f ON f.id = m.id
		LEFT JOIN `#__cbx_calculation_formulas` AS e ON e.id = m.id
		WHERE m.`product_id` = ' . $productId . '
		');

        $calculations = $db->loadObjectList('id');

        $this->entries->set('calculations.product_' . $productId, $calculations);

        return $calculations;
    }

    /**
     * Drops the records read so far. ProcessMemory::forget() calls it.
     */
    public function forget(): void
    {
        $this->records = [];
    }
}
