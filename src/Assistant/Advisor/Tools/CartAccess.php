<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use ConfigboxBuyingOptions;
use Rovexo\CbxCore\Framework\Platform\WholePlatform;

/**
 * Whether the advisor may put a product into the cart for this visitor.
 *
 * ConfigBox's own cart is also the way to a quote, so it is open to everybody. The cart of a host that owns it (Magento)
 * leads to an order only: there the advisor goes by what the product page's own button goes by.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Tools\CartAccess`.
 */
class CartAccess
{
    public function __construct(protected WholePlatform $platform)
    {
    }

    public function isOpen(int $productId): bool
    {
        return !$this->platform->bool('hostOwnsCart') || $this->mayOrder($productId);
    }

    /**
     * @return string What the model is told instead, in its own language (English)
     */
    public function getRefusal(int $productId): string
    {
        return 'Not added - this visitor cannot order this product here. ' . ($this->mayQuote($productId)
            ? 'They can ask for a quote for the configuration: point them to the quote button on this page.'
            : 'Say so plainly, and do not offer the cart again.');
    }

    protected function mayOrder(int $productId): bool
    {
        return !empty($this->getOptions($productId)['mayOrder']);
    }

    protected function mayQuote(int $productId): bool
    {
        return !empty($this->getOptions($productId)['mayQuote']);
    }

    /**
     * @return array<array-key, mixed> What the visitor may do with the product, as the product page's buttons go by it
     */
    protected function getOptions(int $productId): array
    {
        return (array) ConfigboxBuyingOptions::forProduct($productId);
    }
}
