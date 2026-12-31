<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Storefront;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;

/**
 * The products a program is told about - in /llms.txt, by the product tool of the storefront's MCP server and in the product feed: the
 * published ones that are in a published product list, as a visitor finds them. A product in no list is reachable by its address only.
 * A store without a published list, and one whose products the host's own shop shows, names every published product.
 */
class NamedProducts
{
    public function __construct(protected Database $database, protected HostCommerce $commerce)
    {
    }

    /**
     * Event: onCbxStorefrontProducts(&$productIds) - an observer takes products out, adds some or sorts them.
     *
     * @return list<int>
     */
    public function getIds(): array
    {
        $productIds = \array_map('intval', $this->database->getColumn($this->getStatement()));

        KenedoObserver::triggerEvent('onCbxStorefrontProducts', [&$productIds]);

        return \array_values(\array_map('intval', $productIds));
    }

    protected function getStatement(): string
    {
        $inAList = 'EXISTS (SELECT 1 FROM `#__cbx_xref_list_product` AS x INNER JOIN `#__cbx_lists` AS l ON l.`id` = x.`list_id`'
            . " WHERE x.`product_id` = p.`id` AND l.`published` = '1')";
        $noLists = "NOT EXISTS (SELECT 1 FROM `#__cbx_lists` WHERE `published` = '1')";

        return 'SELECT p.`id` FROM `#__cbx_products` AS p WHERE p.`published` = 1'
            . ($this->commerce->hostOwnsCart() ? '' : " AND ($inAList OR $noLists)")
            . ' ORDER BY p.`id`';
    }
}
