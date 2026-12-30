<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation\Preview;

use ConfigboxBuilderAssistant;
use ConfigboxCacheHelper;
use KenedoPlatform;
use KLink;
use Rovexo\CbxCore\Catalog\Translation\Review\ReviewList;
use Rovexo\CbxCore\Catalog\Translation\Review\ReviewText;
use Rovexo\CbxCore\Catalog\Translation\TranslationPlan;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The shop's pages the preview leads through: every product customers can see, in the order of its titles' records,
 * and within a product its configurator pages.
 */
class PreviewPlaces
{
    public function __construct(protected Database $database, protected ReviewList $list)
    {
    }

    /**
     * @return list<int> The published products
     */
    public function getProductIds(): array
    {
        return \array_map('intval', $this->database->getColumn("SELECT `id` FROM `#__cbx_products` WHERE `published` = '1' ORDER BY `id`"));
    }

    /**
     * @return string Where the product is looked at, '' where it has no page in this shop
     */
    public function getUrl(int $productId, int $pageId = 0): string
    {
        $product = ConfigboxCacheHelper::getProduct($productId);

        if (!\is_object($product)) {
            return '';
        }

        if (!empty($product->isConfigurable)) {
            return (string) KenedoPlatform::p()->getConfiguratorPageUrl($productId, ($pageId === 0) ? (int) $product->firstPageId : $pageId, false);
        }

        return ConfigboxBuilderAssistant::hasNoShopPage($productId) ? '' : (string) KLink::getRoute('index.php?option=com_configbox&view=product&prod_id=' . $productId, false);
    }

    /**
     * Where to go from a product.
     *
     * @return array{number: int, count: int, previous: string, next: string, open: string, openTitle: string, openCount: int}
     *               number is 0 off the products; open is the next product with texts that are not approved
     */
    public function getWay(TranslationPlan $plan, int $productId): array
    {
        $ids = $this->getProductIds();
        $at = \array_search($productId, $ids, true);
        $at = ($at === false) ? -1 : $at;
        $unapproved = \array_intersect_key($this->list->countUnapproved($plan), \array_flip($ids));
        unset($unapproved[$productId]);
        $open = 0;

        // From here on, then from the start
        foreach ([...\array_slice($ids, $at + 1), ...\array_slice($ids, 0, \max(0, $at))] as $id) {
            if (isset($unapproved[$id])) {
                $open = $id;
                break;
            }
        }

        return [
            'number' => $at + 1,
            'count' => \count($ids),
            'previous' => ($at > 0) ? $this->getUrl($ids[$at - 1]) : '',
            'next' => isset($ids[$at + 1]) ? $this->getUrl($ids[$at + 1]) : '',
            'open' => ($open === 0) ? '' : $this->getUrl($open),
            'openTitle' => ($open === 0) ? '' : (string) ConfigboxCacheHelper::getTranslation('', 1, $open, $plan->from),
            'openCount' => \count($unapproved),
        ];
    }

    /**
     * @return array<int, string> Product id => title, in the order of the titles
     */
    public function getTitles(TranslationPlan $plan): array
    {
        $titles = [];

        foreach ($this->getProductIds() as $id) {
            $titles[$id] = (string) ConfigboxCacheHelper::getTranslation('', 1, $id, $plan->from);
        }

        \uasort($titles, 'strnatcasecmp');

        return $titles;
    }

    /**
     * @return list<array{title: string, url: string}> For the choice of a product
     */
    public function getProducts(TranslationPlan $plan): array
    {
        $products = [];

        foreach ($this->getProductIds() as $id) {
            $url = $this->getUrl($id);

            if ($url !== '') {
                $products[] = ['title' => (string) ConfigboxCacheHelper::getTranslation('', 1, $id, $plan->from), 'url' => $url];
            }
        }

        \usort($products, static fn (array $a, array $b): int => \strnatcasecmp($a['title'], $b['title']));

        return $products;
    }

    /**
     * @return string The product's next configurator page with texts that are not approved, '' for none
     */
    public function getOpenPageUrl(TranslationPlan $plan, int $productId, int $pageId): string
    {
        $pages = \array_map('intval', $this->database->getColumn("SELECT `id` FROM `#__cbx_pages` WHERE `product_id` = :id AND `published` = '1' ORDER BY `ordering`, `id`", ['id' => $productId]));

        foreach (\array_diff($pages, [$pageId]) as $id) {
            foreach ($this->list->getOfPage($plan, $productId, $id) as $text) {
                if (!\in_array($text->state, [ReviewText::APPROVED, ReviewText::MISSING], true)) {
                    return $this->getUrl($productId, $id);
                }
            }
        }

        return '';
    }
}
