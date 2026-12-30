<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The records of a product that a visitor can meet: published ones on published pages, in the configurator's order. The
 * words of an answer nobody can pick must not lead to the product.
 */
class VisibleRecords
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @param string $modelName products, pages, questions or answers
     * @return list<int>
     */
    public function getIds(string $modelName, int $productId): array
    {
        return match ($modelName) {
            'products' => [$productId],
            'pages' => $this->getPageIds($productId),
            'questions' => $this->getQuestionIds($productId),
            'answers' => $this->getAnswerIds($productId),
            default => [],
        };
    }

    /**
     * @return list<int>
     */
    public function getPageIds(int $productId): array
    {
        return $this->read("SELECT `id` FROM `#__cbx_pages` WHERE `product_id` = :productId AND `published` = '1' ORDER BY `ordering`", $productId);
    }

    /**
     * @return list<int>
     */
    public function getQuestionIds(int $productId): array
    {
        return $this->read("
            SELECT q.`id`
            FROM `#__cbx_questions` AS q
            INNER JOIN `#__cbx_pages` AS p ON p.`id` = q.`page_id`
            WHERE p.`product_id` = :productId AND p.`published` = '1' AND q.`published` = 1
            ORDER BY p.`ordering`, q.`ordering`", $productId);
    }

    /**
     * @return list<int>
     */
    public function getAnswerIds(int $productId): array
    {
        return $this->read("
            SELECT a.`id`
            FROM `#__cbx_answers` AS a
            INNER JOIN `#__cbx_questions` AS q ON q.`id` = a.`question_id`
            INNER JOIN `#__cbx_pages` AS p ON p.`id` = q.`page_id`
            WHERE p.`product_id` = :productId AND p.`published` = '1' AND q.`published` = 1 AND a.`published` = 1
            ORDER BY p.`ordering`, q.`ordering`, a.`ordering`", $productId);
    }

    /**
     * @return list<int> The published lists the product is in, in their order
     */
    public function getListIds(int $productId): array
    {
        return $this->read("
            SELECT l.`id`
            FROM `#__cbx_xref_list_product` AS x
            INNER JOIN `#__cbx_lists` AS l ON l.`id` = x.`list_id`
            WHERE x.`product_id` = :productId AND l.`published` = '1'
            ORDER BY x.`ordering` ASC, l.`id` ASC", $productId);
    }

    /**
     * @return list<int>
     */
    protected function read(string $sql, int $productId): array
    {
        return \array_map('intval', $this->database->getColumn($sql, ['productId' => $productId]));
    }
}
