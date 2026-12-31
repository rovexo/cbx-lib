<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Assignments;

use ConfigboxBuilderWorkingCopy;
use ConfigboxDraftVisibility;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Which products a product list shows, and which lists a product is in.
 *
 * Both count only what the request sees (ConfigboxDraftVisibility): a product it sees in a list it sees, in the
 * list's own order. A plain read of the table between them would name hidden products too.
 *
 * The two differ in one thing, and that is from before this class: the products of a list leave out a product
 * that the builder replaced by a working copy (ConfigboxBuilderWorkingCopy: the copy stands in for it there),
 * while the lists of a product name them for such a product as well.
 *
 * What was read is kept for the request; AssignmentMemory::forget() drops it.
 */
class ProductListAssignments
{
    /** @var array<int, array<int, int>> List id => its products, id => id, in the list's order */
    protected array $productIdsByList = [];

    /** @var array<int, array<int, int>> Product id => the lists it is in, id => id */
    protected array $listIdsByProduct = [];

    public function __construct(protected Database $database)
    {
    }

    /**
     * @return array<int, int> The products of a product list, id => id, in the list's order; empty for a list
     *                         that is not there or not seen
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getListProductIds')]
    public function getProductIds(int $listId): array
    {
        return $this->productIdsByList[$listId] ?? ($this->productIdsByList[$listId] = $this->toIds($this->database->getColumn(
            'SELECT x.`product_id`'
            . ' FROM `#__cbx_xref_list_product` AS x'
            . ' INNER JOIN `#__cbx_lists` AS l ON l.`id` = x.`list_id`'
            . ' INNER JOIN `#__cbx_products` AS p ON p.`id` = x.`product_id`'
            . ' WHERE x.`list_id` = :listId'
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('product', 'p')
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('product-list', 'l')
            . ConfigboxBuilderWorkingCopy::sqlNotReplaced('p')
            . ' ORDER BY x.`ordering` ASC',
            ['listId' => $listId]
        )));
    }

    /**
     * @return array<int, int> The product lists a product is in, id => id; empty for a product that is not there
     *                         or not seen
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getProductListIds')]
    public function getListIds(int $productId): array
    {
        return $this->listIdsByProduct[$productId] ?? ($this->listIdsByProduct[$productId] = $this->toIds($this->database->getColumn(
            'SELECT x.`list_id`'
            . ' FROM `#__cbx_xref_list_product` AS x'
            . ' INNER JOIN `#__cbx_lists` AS l ON l.`id` = x.`list_id`'
            . ' INNER JOIN `#__cbx_products` AS p ON p.`id` = x.`product_id`'
            . ' WHERE x.`product_id` = :productId'
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('product', 'p')
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('product-list', 'l')
            . ' ORDER BY x.`ordering` ASC',
            ['productId' => $productId]
        )));
    }

    /**
     * Reads the lists of several products with one statement, so that getListIds() asks nothing for any of them. For a page that goes on to
     * ask for each product of a long list.
     *
     * @param array<array-key, int> $productIds
     */
    public function loadListIds(array $productIds): void
    {
        $missing = \array_values(\array_diff($productIds, \array_keys($this->listIdsByProduct)));

        if (!$missing) {
            return;
        }

        $rows = $this->database->getRows(
            'SELECT x.`product_id`, x.`list_id`'
            . ' FROM `#__cbx_xref_list_product` AS x'
            . ' INNER JOIN `#__cbx_lists` AS l ON l.`id` = x.`list_id`'
            . ' INNER JOIN `#__cbx_products` AS p ON p.`id` = x.`product_id`'
            . ' WHERE x.`product_id` IN (:productIds)'
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('product', 'p')
            . ' AND ' . ConfigboxDraftVisibility::sqlVisible('product-list', 'l')
            . ' ORDER BY x.`ordering` ASC',
            ['productIds' => $missing]
        );

        // A product in no list is remembered as such
        $this->listIdsByProduct += \array_fill_keys($missing, []);

        foreach ($rows as $row) {
            $this->listIdsByProduct[(int) $row['product_id']][(int) $row['list_id']] = (int) $row['list_id'];
        }
    }

    /**
     * Drops what was read. AssignmentMemory::forget() calls this together with the other assignment services.
     */
    public function forget(): void
    {
        $this->productIdsByList = [];
        $this->listIdsByProduct = [];
    }

    /**
     * @return list<string> The tables these answers are read from. A change of one of them makes
     *                      AssignmentMemory::forgetForTable() drop what all assignment services remember
     */
    public function getSourceTables(): array
    {
        return ['#__cbx_lists', '#__cbx_xref_list_product', '#__cbx_products'];
    }

    /**
     * @param list<string|null> $column Ids as the database gives them
     * @return array<int, int> id => id, in the column's order
     */
    protected function toIds(array $column): array
    {
        $ids = [];

        foreach ($column as $id) {
            $ids[(int) $id] = (int) $id;
        }

        return $ids;
    }
}
