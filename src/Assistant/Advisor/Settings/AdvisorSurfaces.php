<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Settings;

use ConfigboxChatCheckoutHelper;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The surfaces the assistant works on: the configurator, the cart, the product finder on list pages, the checkout
 * and the quote request.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Settings\AdvisorSurfaces`.
 */
class AdvisorSurfaces
{
    /**
     * The canonical name of a surface. Anything unknown becomes 'configurator' - the most restricted surface,
     * whose tools cannot reach the cart and cannot propose products: a typo in a caller must lose capability,
     * never gain it.
     *
     * @return string 'configurator', 'cart', 'productlist', 'checkout' or 'quoterequest'
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::normalizeSurface')]
    public function normalize(string $surface): string
    {
        if ($surface === 'cart' || $surface === 'productlist' || $this->isCheckoutSurface($surface)) {
            return $surface;
        }

        return 'configurator';
    }

    /**
     * Where a turn happened, in words - the stored value is the surface's name.
     *
     * @return string An unknown surface as it was given
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getSurfaceLabel')]
    public function getLabel(string $surface): string
    {
        $labels = [
            'configurator' => KText::_('CHAT_SURFACE_CONFIGURATOR', 'Configurator'),
            'cart' => KText::_('CHAT_SURFACE_CART', 'Cart'),
            'productlist' => KText::_('CHAT_SURFACE_PRODUCTLIST', 'Product finder'),
            'checkout' => KText::_('CHAT_SURFACE_CHECKOUT', 'Checkout'),
            'quoterequest' => KText::_('CHAT_SURFACE_QUOTEREQUEST', 'Quote request'),
        ];

        return $labels[$surface] ?? $surface;
    }

    /**
     * @return bool Whether the surface is one of the checkout assistant's (the checkout, the quote request)
     */
    public function isCheckoutSurface(string $surface): bool
    {
        return (bool) ConfigboxChatCheckoutHelper::isCheckoutSurface($surface);
    }
}
