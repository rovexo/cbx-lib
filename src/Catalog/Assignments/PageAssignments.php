<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Assignments;

use ConfigboxDraftVisibility;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Which configurator pages a product has, and which product a page belongs to.
 *
 * Only pages the request sees count (ConfigboxDraftVisibility: published ones for a visitor, drafts too in the
 * builder). The product's own visibility is NOT asked here: a visible page of a hidden product still names its
 * product. The questions and the answers do ask for the product's (QuestionAssignments, AnswerAssignments); that
 * difference is from before this class and callers rely on it.
 *
 * What was read is kept for the request, "nothing" included: a page that is not there is asked for once. A
 * product's pages make each page's product known, and so does a product's question slice
 * (QuestionAssignments tells this class through noteProduct()). After a change of the catalogue that did not go
 * through a model, call AssignmentMemory::forget().
 */
class PageAssignments
{
    /** @var array<int, int|null> Page id => its product; null for a page that is not there or not seen */
    protected array $productIds = [];

    /** @var array<int, array<int, int>> Product id => its pages, id => id, in the configurator's order */
    protected array $idsByProduct = [];

    public function __construct(protected Database $database)
    {
    }

    /**
     * @return int|null The product a page belongs to; null for a page that is not there or that the request does
     *                  not see
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getProductIdForPage')]
    public function getProductId(int $pageId): ?int
    {
        return $this->productIds[$pageId] ?? $this->findProductId($pageId);
    }

    /**
     * @return array<int, int> Every page of a product the request sees, id => id, in the configurator's order.
     *                         Keyed by id, so that a caller can ask isset($ids[$pageId])
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getProductPageIds')]
    public function getIdsOfProduct(int $productId): array
    {
        return $this->idsByProduct[$productId] ?? $this->loadIdsOfProduct($productId);
    }

    /**
     * Reads the pages of several products with one statement, so that getIdsOfProduct() asks nothing for any of them. For a page that goes
     * on to ask for each product of a long list.
     *
     * @param array<array-key, int> $productIds
     */
    public function loadIdsOfProducts(array $productIds): void
    {
        $missing = \array_values(\array_diff($productIds, \array_keys($this->idsByProduct)));

        if (!$missing) {
            return;
        }

        $rows = $this->database->getRows(
            'SELECT `id`, `product_id` FROM `#__cbx_pages` AS p WHERE p.`product_id` IN (:productIds) AND ' . ConfigboxDraftVisibility::sqlVisible('page', 'p')
            . ' ORDER BY p.`ordering` ASC',
            ['productIds' => $missing]
        );

        // A product without pages is remembered as such
        $this->idsByProduct += \array_fill_keys($missing, []);

        foreach ($rows as $row) {
            $this->idsByProduct[(int) $row['product_id']][(int) $row['id']] = (int) $row['id'];
            $this->productIds[(int) $row['id']] = (int) $row['product_id'];
        }
    }

    /**
     * Takes a page's product from a service that read it on its way (a product's question slice names the page
     * and the product of every question), so that the next getProductId() for that page asks nothing.
     */
    public function noteProduct(int $pageId, int $productId): void
    {
        $this->productIds[$pageId] = $productId;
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
        return ['#__cbx_pages'];
    }

    protected function findProductId(int $pageId): ?int
    {
        // Asked before and the answer was "none": that is kept, so a page that is not there costs one statement
        if (\array_key_exists($pageId, $this->productIds)) {
            return null;
        }

        $productId = $this->database->getValue(
            'SELECT `product_id` FROM `#__cbx_pages` AS p WHERE p.`id` = :pageId AND ' . ConfigboxDraftVisibility::sqlVisible('page', 'p'),
            ['pageId' => $pageId]
        );

        return $this->productIds[$pageId] = ($productId === null || $productId === '') ? null : (int) $productId;
    }

    /**
     * @return array<int, int>
     */
    protected function loadIdsOfProduct(int $productId): array
    {
        $found = $this->database->getColumn(
            'SELECT `id` FROM `#__cbx_pages` AS p WHERE p.`product_id` = :productId AND ' . ConfigboxDraftVisibility::sqlVisible('page', 'p')
            . ' ORDER BY p.`ordering` ASC',
            ['productId' => $productId]
        );

        $ids = [];

        foreach ($found as $id) {
            $ids[(int) $id] = (int) $id;
            // Costs nothing, and the product of one of these pages is the very next thing callers ask
            $this->productIds[(int) $id] = $productId;
        }

        return $this->idsByProduct[$productId] = $ids;
    }
}
