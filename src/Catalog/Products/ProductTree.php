<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Products;

use KLink;
use KText;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The catalog as a tree: products with their pages, questions and answers, for the back office. Each has its title, the
 * columns of its table that the tree shows, and the address that deletes it.
 */
class ProductTree
{
    protected const TEXTS_OF_PRODUCTS = 1;
    protected const TEXTS_OF_PAGES = 3;
    protected const TEXTS_OF_QUESTIONS = 4;
    protected const TEXTS_OF_ANSWERS = 5;

    public function __construct(protected Database $database)
    {
    }

    /**
     * @param int $productId Only this product's branch; 0 for all
     * @param int $listId Only the products of this list; 0 for all
     * @return list<array<string, mixed>>
     */
    public function get(bool $withAnswers = true, int $productId = 0, int $listId = 0): array
    {
        $products = $this->getProducts($productId, $listId);
        $pages = $this->getPages($productId);
        $questions = $this->getQuestions($productId, \array_keys($pages));

        if ($withAnswers) {
            $questions = $this->hang($this->getAnswers($productId, \array_keys($questions)), $questions, 'question_id', 'answers');
        }

        $pages = $this->hang($questions, $pages, 'page_id', 'questions');

        return \array_values($this->hang($pages, $products, 'product_id', 'pages'));
    }

    /**
     * @return array<array-key, array<string, mixed>>
     */
    protected function getProducts(int $productId, int $listId): array
    {
        $sql = 'SELECT p.`id`, p.`published` FROM `#__cbx_products` AS p WHERE 1 = 1';
        $values = [];

        if ($productId) {
            $sql .= ' AND p.`id` = :product';
            $values['product'] = $productId;
        }

        if ($listId) {
            $sql .= ' AND EXISTS (SELECT 1 FROM `#__cbx_xref_list_product` AS x WHERE x.`product_id` = p.`id` AND x.`list_id` = :list)';
            $values['list'] = $listId;
        }

        return $this->read($sql . ' ORDER BY p.`id`', $values, self::TEXTS_OF_PRODUCTS, 'pages', 'adminproducts');
    }

    /**
     * @return array<array-key, array<string, mixed>>
     */
    protected function getPages(int $productId): array
    {
        $sql = 'SELECT `id`, `product_id`, `published` FROM `#__cbx_pages`' . ($productId ? ' WHERE `product_id` = :product' : '') . ' ORDER BY `ordering`';

        return $this->read($sql, $productId ? ['product' => $productId] : [], self::TEXTS_OF_PAGES, 'questions', 'adminpages');
    }

    /**
     * @param list<array-key> $pageIds
     * @return array<array-key, array<string, mixed>>
     */
    protected function getQuestions(int $productId, array $pageIds): array
    {
        $sql = 'SELECT `id`, `page_id`, `internal_name`, `published` FROM `#__cbx_questions`' . ($productId ? ' WHERE `page_id` IN (:pages)' : '') . ' ORDER BY `ordering`';

        return $this->read($sql, $productId ? ['pages' => $pageIds ?: [0]] : [], self::TEXTS_OF_QUESTIONS, 'answers', 'adminquestions');
    }

    /**
     * @param list<array-key> $questionIds
     * @return array<array-key, array<string, mixed>>
     */
    protected function getAnswers(int $productId, array $questionIds): array
    {
        $sql = 'SELECT `id`, `question_id`, `published` FROM `#__cbx_answers`' . ($productId ? ' WHERE `question_id` IN (:questions)' : '') . ' ORDER BY `ordering`';

        return $this->read($sql, $productId ? ['questions' => $questionIds ?: [0]] : [], self::TEXTS_OF_ANSWERS);
    }

    /**
     * @param array<string, int|list<array-key>> $values
     * @param string $branch Where what belongs to such a record goes; '' for nothing
     * @param string $controller Deletes such a record
     * @return array<array-key, array<string, mixed>> By id
     */
    protected function read(string $sql, array $values, int $textsOf, string $branch = '', string $controller = ''): array
    {
        $rows = [];

        foreach ($this->database->getRows($sql, $values) as $row) {
            $id = (int) $row['id'];
            $row['title'] = $this->getTitle($textsOf, $id);

            if ($branch !== '') {
                $row[$branch] = [];
                $row['url_delete'] = KLink::getRoute('index.php?option=com_configbox&controller=' . $controller . '&task=delete&id=' . $id . '&output_mode=view_only&lang=' . KText::getLanguageCode());
            }

            $rows[$id] = $row;
        }

        return $rows;
    }

    /**
     * @param array<array-key, array<string, mixed>> $rows
     * @param array<array-key, array<string, mixed>> $parents
     * @param string $key The rows' column with the parent's id
     * @return array<array-key, array<string, mixed>> The parents with their rows; a row without a parent is left out
     */
    protected function hang(array $rows, array $parents, string $key, string $branch): array
    {
        $byParent = [];

        foreach ($rows as $id => $row) {
            $byParent[(int) (\is_numeric($row[$key]) ? $row[$key] : 0)][$id] = $row;
        }

        foreach ($parents as $id => $parent) {
            $parents[$id][$branch] = $byParent[$id] ?? [];
        }

        return $parents;
    }

    protected function getTitle(int $textsOf, int $id): string
    {
        return (string) \ConfigboxCacheHelper::getTranslation('#__cbx_strings', $textsOf, $id);
    }
}
