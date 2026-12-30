<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Which products a changed record belongs to, for keeping a search's index current.
 */
class AffectedProducts
{
    /** @var array<string, string> Model name => the statement for the products of its records. The products themselves need none */
    protected const STATEMENTS = [
        'products' => '',
        'lists' => 'SELECT DISTINCT `product_id` FROM `#__cbx_xref_list_product` WHERE `list_id` IN (:ids)',
        // A product that joins or leaves a list through the API's product-list assignments and not through its own form
        'productlistassignments' => 'SELECT DISTINCT `product_id` FROM `#__cbx_xref_list_product` WHERE `id` IN (:ids)',
        'pages' => 'SELECT DISTINCT `product_id` FROM `#__cbx_pages` WHERE `id` IN (:ids)',
        'questions' => '
            SELECT DISTINCT p.`product_id`
            FROM `#__cbx_questions` AS q
            INNER JOIN `#__cbx_pages` AS p ON p.`id` = q.`page_id`
            WHERE q.`id` IN (:ids)',
        'answers' => '
            SELECT DISTINCT p.`product_id`
            FROM `#__cbx_answers` AS a
            INNER JOIN `#__cbx_questions` AS q ON q.`id` = a.`question_id`
            INNER JOIN `#__cbx_pages` AS p ON p.`id` = q.`page_id`
            WHERE a.`id` IN (:ids)',
    ];

    public function __construct(protected Database $database)
    {
    }

    /**
     * @return list<string> The models whose records a search document is made from
     */
    #[LegacyName('ConfigboxSearchIndexHelper::getIndexedModelNames')]
    public function getModelNames(): array
    {
        return \array_keys(static::STATEMENTS);
    }

    /**
     * @param string $modelName As KenedoModel::getModelName() has it: products, lists ...
     * @param array<int> $ids The records' ids
     * @return list<int> The products' ids
     */
    #[LegacyName('ConfigboxSearchIndexHelper::getAffectedProductIds')]
    public function getIds(string $modelName, array $ids): array
    {
        $ids = \array_values(\array_filter($ids));
        $statement = static::STATEMENTS[$modelName] ?? null;

        if ($ids === [] || $statement === null) {
            return [];
        }

        return ($statement === '') ? $ids : \array_map('intval', $this->database->getColumn($statement, ['ids' => $ids]));
    }
}
