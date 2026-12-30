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
 * The cells of calculation matrices (#__cbx_calculation_matrices_data: x, y and the value).
 *
 * The cells of all of a product's matrices are one cache entry (`calcMatrices.product_<id>`); a matrix
 * without a product is among "the matrices of product 0". The encoded engine asks getCells() for every matrix
 * it looks a value up in.
 */
class CalculationMatrices implements Forgettable
{
    /** @var array<int, array<int|string, list<object>>> Product id => calculation id => its cells */
    protected array $cells = [];

    /** @var array<string, array<string, string|null>>|null What getAll() gave; null as long as it found nothing */
    protected ?array $all = null;

    public function __construct(protected CacheEntries $entries, protected CalculationAssignments $assignments, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * @return list<object> A matrix's cells, in no stated order; empty for a calculation that has none
     */
    #[LegacyName('ConfigboxCacheHelper::getCalcMatrixData')]
    public function getCells(int $calculationId): array
    {
        $matrices = $this->getOfProduct($this->assignments->getProductId($calculationId) ?: 0);

        return $matrices[$calculationId] ?? [];
    }

    /**
     * The cells of all matrices of a product, by calculation id. By reference, as before: a caller that binds
     * the list by reference and changes it changes what later callers get.
     *
     * @return array<int|string, list<object>>
     */
    #[LegacyName('ConfigboxCacheHelper::getCalcMatricesForProduct')]
    public function &getOfProduct(int $productId): array
    {
        if (!isset($this->cells[$productId])) {
            $this->cells[$productId] = $this->entries->remember('calcMatrices.product_' . $productId, fn (): array => $this->build($productId));
        }

        if (Cache::$building !== 0) {
            $this->entries->touch('calcMatrices.product_' . $productId);
        }

        return $this->cells[$productId];
    }

    /**
     * The cells of a product's matrices as the cache keeps them. Reads the table; getOfProduct() is the way
     * to the cells. Also what the cache's check mode builds to compare an entry with.
     *
     * @return array<int|string, list<object>>
     */
    public function build(int $productId): array
    {
        $calculationIds = $this->assignments->getIdsOfProduct($productId);

        if ($calculationIds === []) {
            return [];
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT * FROM `#__cbx_calculation_matrices_data` WHERE `id` IN (' . \implode(',', $calculationIds) . ')');

        $cells = [];

        foreach ($db->loadObjectList() as $cell) {
            $id = $cell->id ?? null;

            if (\is_int($id) || \is_string($id)) {
                $cells[$id][] = $cell;
            }
        }

        // Written here as well, as the loader always did (see Framework\Texts\RecordTexts::build())
        $this->entries->set('calcMatrices.product_' . $productId, $cells);

        return $cells;
    }

    /**
     * Not what its name says, and kept that way: it gives the LAST cell of the whole table (ordered by
     * ordering, y, x) under the key '', or null when the table is empty - which is all the method from before
     * the namespaces ever gave, because it read each row as an object and got an array. Nothing in the
     * component, the engine or a known store calls it. Use getOfProduct().
     *
     * By reference, as before. An empty table is read again by every call.
     *
     * @return array<string, array<string, string|null>>|null
     * @deprecated Gives one cell; see above
     */
    #[LegacyName('ConfigboxCacheHelper::getAllCalcMatrices')]
    public function &getAll(): ?array
    {
        if (empty($this->all)) {
            $this->entries->readNotingTables('calcMatrixData', function (): void {
                $db = KenedoPlatform::getDb();
                $db->setQuery('SELECT * FROM `#__cbx_calculation_matrices_data` ORDER BY `ordering`, `y`, `x`');

                foreach ($db->loadAssocList() as $row) {
                    $this->all[''] = $row;
                }
            });
        }

        if (Cache::$building !== 0) {
            $this->entries->touchTablesOf('calcMatrixData');
        }

        return $this->all;
    }

    /**
     * Drops the cells read so far. ProcessMemory::forget() calls it.
     */
    public function forget(): void
    {
        $this->cells = [];
        $this->all = null;
    }
}
