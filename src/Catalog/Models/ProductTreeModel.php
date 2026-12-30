<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use Rovexo\CbxCore\Catalog\Products\ProductTree;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;

#[LegacyName('ConfigboxModelProductTree')]
class ProductTreeModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'producttree';

    /**
     * @param bool $inclAnswers Whether the answers are in the tree too
     * @param int|null $productId Only this product's branch
     * @param int|null $listId Only the products of this list
     * @return list<array<string, mixed>> Products with their pages, questions and answers
     */
    public function getTree($inclAnswers = true, $productId = null, $listId = null)
    {
        $products = Cbx::get(ProductTree::class)->get((bool) $inclAnswers, (int) $productId, (int) $listId);
        \usort($products, fn (array $a, array $b): int => $this->sortByTitle($a, $b));

        return $products;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     * @return int
     */
    public function sortByTitle($a, $b)
    {
        return \strcmp(\is_scalar($a['title']) ? (string) $a['title'] : '', \is_scalar($b['title']) ? (string) $b['title'] : '');
    }
}
