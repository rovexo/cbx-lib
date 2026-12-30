<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Calculations;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Which calculations belong to a product, and which product a calculation belongs to.
 *
 * A calculation need not have a product: the column may be empty, and such a calculation is one every product may
 * use. "No product" is therefore a normal answer here, not a sign of a missing record. Calculations have no
 * published switch, so what the request sees plays no part.
 *
 * What was read is kept for the request; a product's calculations make each one's product known.
 * AssignmentMemory::forget() drops it.
 */
class CalculationAssignments
{
    /** @var array<int, int|null> Calculation id => its product; null for one without a product or that is not there */
    protected array $productIds = [];

    /** @var array<int, array<int, int>> Product id => its calculations, id => id */
    protected array $idsByProduct = [];

    public function __construct(protected Database $database)
    {
    }

    /**
     * @return array<int, int> Every calculation of a product, id => id; empty for a product without any
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getProductCalculationIds')]
    public function getIdsOfProduct(int $productId): array
    {
        return $this->idsByProduct[$productId] ?? $this->loadIdsOfProduct($productId);
    }

    /**
     * @return int|null The product a calculation belongs to; null when it has none and when it is not there
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getProductIdForCalculation')]
    public function getProductId(int $calculationId): ?int
    {
        return $this->productIds[$calculationId] ?? $this->findProductId($calculationId);
    }

    /**
     * Drops what was read. AssignmentMemory::forget() calls this together with the other assignment services.
     */
    public function forget(): void
    {
        $this->productIds = [];
        $this->idsByProduct = [];
    }

    /**
     * @return list<string> The tables these answers are read from. A change of one of them makes
     *                      AssignmentMemory::forgetForTable() drop what all assignment services remember
     */
    public function getSourceTables(): array
    {
        return ['#__cbx_calculations'];
    }

    /**
     * @return array<int, int>
     */
    protected function loadIdsOfProduct(int $productId): array
    {
        $ids = [];

        foreach ($this->database->getColumn('SELECT `id` FROM `#__cbx_calculations` WHERE `product_id` = :productId', ['productId' => $productId]) as $id) {
            $ids[(int) $id] = (int) $id;
            $this->productIds[(int) $id] = $productId;
        }

        return $this->idsByProduct[$productId] = $ids;
    }

    protected function findProductId(int $calculationId): ?int
    {
        // Asked before and the answer was "none"
        if (\array_key_exists($calculationId, $this->productIds)) {
            return null;
        }

        $productId = $this->database->getValue('SELECT `product_id` FROM `#__cbx_calculations` WHERE `id` = :calculationId', ['calculationId' => $calculationId]);

        return $this->productIds[$calculationId] = ($productId === null || $productId === '') ? null : (int) $productId;
    }
}
