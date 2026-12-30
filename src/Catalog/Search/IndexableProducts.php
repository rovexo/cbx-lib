<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

use KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Which products a search of the website may list: every PUBLISHED one, in every language of the store.
 *
 * Product lists do not decide it. A list is one way to a product, the search is another, and a product that is sold by
 * link or through the assistant is in none. A result leads to the configurator or the detail page, which work without
 * a list (ResultLinks).
 *
 * The event onConfigboxFilterCatalogIndexProductIds is not asked on purpose: it answers for the CURRENT visitor, and an
 * index is made once for everybody.
 */
class IndexableProducts implements Forgettable
{
    /** @var array<int, int>|null */
    protected ?array $ids = null;

    public function __construct(protected Database $database, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * @return array<int, int> Id => id, as the storefront orders them: products of a published list by their place in it,
     *                         then those of none
     */
    #[LegacyName('ConfigboxSearchIndexHelper::getIndexableProductIds')]
    public function getIds(): array
    {
        if ($this->ids !== null) {
            return $this->ids;
        }

        $rows = $this->database->getRows("
            SELECT p.`id`, MIN(IF(l.`id` IS NULL, NULL, x.`ordering`)) AS `list_ordering`, (MIN(IF(l.`id` IS NULL, NULL, x.`ordering`)) IS NULL) AS `in_no_list`
            FROM `#__cbx_products` AS p
            LEFT JOIN `#__cbx_xref_list_product` AS x ON x.`product_id` = p.`id`
            LEFT JOIN `#__cbx_lists` AS l ON l.`id` = x.`list_id` AND l.`published` = '1'
            WHERE p.`published` = '1'
            GROUP BY p.`id`
            ORDER BY `in_no_list` ASC, `list_ordering` ASC, p.`id` ASC");

        $ids = [];

        foreach ($rows as $row) {
            $id = (new Row($row))->int('id');
            $ids[$id] = $id;
        }

        return $this->ids = $ids;
    }

    #[LegacyName('ConfigboxSearchIndexHelper::isIndexable')]
    public function has(int $productId): bool
    {
        return isset($this->getIds()[$productId]);
    }

    /**
     * @return list<string> The languages (en-GB) an index has one document per product for
     */
    #[LegacyName('ConfigboxSearchIndexHelper::getLanguageTags')]
    public function getLanguageTags(): array
    {
        return \array_values(\array_filter(KenedoLanguageHelper::getActiveLanguageTags(), 'is_string'));
    }

    public function forget(): void
    {
        $this->ids = null;
    }
}
