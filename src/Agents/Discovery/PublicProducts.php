<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Discovery;

use ConfigboxCacheHelper;
use ConfigboxStorefrontCatalogHelper;
use Rovexo\CbxCore\Api\Tokens\StorefrontPublicCustomer;
use Rovexo\CbxCore\Assistant\Advisor\Finder\CatalogIndex;
use Rovexo\CbxCore\Catalog\Search\IndexableProducts;
use Rovexo\CbxCore\Customer\RequestCustomer;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The first products of the shop as somebody sees them who has not signed in, whoever asks.
 *
 * Published ones only, and of those only what the store shows to everybody: the event
 * `onConfigboxFilterCatalogIndexProductIds` is asked for the public customer.
 *
 * A store replaces this class with `CbxCustom\Agents\Discovery\PublicProducts` in
 * `<customization>/src/Agents/Discovery/`.
 */
class PublicProducts
{
    public function __construct(
        protected IndexableProducts $products,
        protected CatalogIndex $visibility,
        protected StorefrontPublicCustomer $publicCustomer,
        protected RequestCustomer $customer,
    ) {
    }

    /**
     * @return list<array{title: string, showsPrice: bool}> In the order of the storefront
     */
    public function getFirst(int $count): array
    {
        $snapshot = $this->customer->getIdSnapshot();
        $found = [];

        try {
            $this->customer->setId($this->publicCustomer->getId());

            foreach ($this->visibility->filterProductIds($this->products->getIds()) as $productId) {
                if (\count($found) >= $count) {
                    break;
                }

                $product = $this->describe($productId);

                if ($product !== null) {
                    $found[] = $product;
                }
            }
        } finally {
            $this->customer->restoreIdSnapshot($snapshot);
        }

        return $found;
    }

    /**
     * @return array{title: string, showsPrice: bool}|null null for a product without a title
     */
    protected function describe(int $productId): ?array
    {
        $product = ConfigboxCacheHelper::getProduct($productId);

        if (!\is_object($product)) {
            return null;
        }

        $facts = new Row(ConfigboxStorefrontCatalogHelper::projectProduct($product));
        $title = \trim(\html_entity_decode(\strip_tags($facts->string('title')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($title === '') {
            return null;
        }

        return ['title' => $title, 'showsPrice' => $facts->string('priceStatus') === ConfigboxStorefrontCatalogHelper::PRICE_SHOWN];
    }
}
