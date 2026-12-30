<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Questions;

use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The ids of all questions of a product, published or not: what the readers of whole products name in their filters.
 *
 * WHY THE READERS NAME IDS. "All answers of product 7" joins four tables, and the database chooses where to begin by its
 * statistics. After an import or many copies these are out of date for a while, and it began with every answer of the
 * shop, for each product anew: the first product list after that took minutes with 1,000 products. With the questions
 * named, it reads by their ids whatever the statistics say. Here the order of the tables is fixed for the same reason.
 */
class ProductQuestionIds
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @return list<int> Empty for a product without questions
     */
    public function getOfProduct(int $productId): array
    {
        return \array_map(\intval(...), $this->database->getColumn(
            'SELECT q.`id` FROM `#__cbx_pages` AS p STRAIGHT_JOIN `#__cbx_questions` AS q ON q.`page_id` = p.`id`'
            . ' WHERE p.`product_id` = :productId',
            ['productId' => $productId]
        ));
    }
}
