<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * Who owns the shop on this host: ConfigBox, or the host's own cart, checkout and product pages
 * (Magento). On a host that owns them, what the host's shop says about a ConfigBox product.
 *
 * The host's cart and orders themselves are HostOrders, which only such a host has.
 */
interface HostCommerce
{
    /**
     * Whether the host's cart is the cart: a configuration reaches it through the host's own
     * add-to-cart, and ConfigBox's cart page is not used.
     */
    #[PlatformMethod('hostOwnsCart')]
    public function hostOwnsCart(): bool;

    /**
     * Whether the host runs checkout (payment, order numbers, order mails, invoices), so that
     * ConfigBox's own checkout pages must not be offered.
     */
    #[PlatformMethod('hostOwnsCheckout')]
    public function hostOwnsCheckout(): bool;

    /**
     * Whether the host has the shop's product lists and product pages, so that ConfigBox's own must
     * not show a second set of them.
     */
    #[PlatformMethod('hostOwnsProductPages')]
    public function hostOwnsProductPages(): bool;

    /**
     * Extra fields to post with the host's add-to-cart form, so that the host shows its cart afterwards.
     *
     * @return array<string, string> Name => value; empty where the host owns no cart
     */
    #[PlatformMethod('getHostCartSubmitFields')]
    public function getHostCartSubmitFields(): array;

    /**
     * @return string The shop's start page, where "Continue shopping" leads on a host with its own
     *                product pages; '' where the host does not say
     */
    #[PlatformMethod('getHostShopUrl')]
    public function getHostShopUrl(): string;

    /**
     * @return string The host's page of a ConfigBox product; '' where the host has none for it
     */
    #[PlatformMethod('getHostProductUrl')]
    public function getHostProductUrl(int $cbProductId): string;

    /**
     * The storefront pages of a ConfigBox product, one per storefront (Magento's store views).
     *
     * @return list<array{label: string, url: string, language: string, default: bool}>|null An empty
     *         list: the product has no page in the shop. null: the host has no product pages of its own
     *         (ConfigBox's product page is the page).
     */
    #[PlatformMethod('getStorefrontProductUrls')]
    public function getStorefrontProductUrls(int $productId): ?array;

    /**
     * What the host charges for the product itself, before ConfigBox's configuration is added: net, in
     * the base currency, for the customer of the request.
     *
     * @return float|null 0.0: the host sells no such product. null: the host has no prices of its own.
     */
    #[PlatformMethod('getHostProductPriceNet')]
    public function getHostProductPriceNet(int $cbProductId, int $quantity = 1): ?float;
}
