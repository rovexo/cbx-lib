<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * Who owns the shop, as the platform object from before the interfaces says.
 */
class LegacyHostCommerce implements HostCommerce
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public function hostOwnsCart(): bool
    {
        return $this->platform->bool('hostOwnsCart');
    }

    public function hostOwnsCheckout(): bool
    {
        return $this->platform->bool('hostOwnsCheckout');
    }

    public function hostOwnsProductPages(): bool
    {
        return $this->platform->bool('hostOwnsProductPages');
    }

    public function getHostCartSubmitFields(): array
    {
        return LegacyPlatform::toStringMap($this->platform->array('getHostCartSubmitFields'));
    }

    public function getHostShopUrl(): string
    {
        return $this->platform->string('getHostShopUrl');
    }

    public function getHostProductUrl(int $cbProductId): string
    {
        return $this->platform->string('getHostProductUrl', $cbProductId);
    }

    public function getStorefrontProductUrls(int $productId): ?array
    {
        $pages = $this->platform->arrayOrNull('getStorefrontProductUrls', $productId);

        if ($pages === null) {
            return null;
        }

        $typed = [];

        foreach ($pages as $page) {
            if (\is_array($page)) {
                $row = new Row($page);
                $typed[] = [
                    'label' => $row->string('label'),
                    'url' => $row->string('url'),
                    'language' => $row->string('language'),
                    'default' => $row->bool('default'),
                ];
            }
        }

        return $typed;
    }

    public function getHostProductPriceNet(int $cbProductId, int $quantity = 1): ?float
    {
        if (!$this->platform->has('getHostProductPriceNet')) {
            return null;
        }

        return $this->platform->floatOrNull('getHostProductPriceNet', $cbProductId, $quantity) ?? 0.0;
    }
}
