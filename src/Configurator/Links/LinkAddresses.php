<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Links;

use KenedoModel;
use KenedoObserver;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * The addresses of links to a configuration: the configurator page with a code after the #, and a short link's own
 * address.
 *
 * Why the fragment (#): it holds what the customer typed. The browser never sends it, so it is in no server log and
 * no referrer, and a page cache sees one address per product.
 *
 * Event: onConfigboxGetConfigurationShortLinkUrl (&$url, $code) - a store's own address for a short link.
 */
class LinkAddresses
{
    public function __construct(protected Urls $urls)
    {
    }

    /**
     * @param string $code A full or short code, with its format character
     * @return string The configurator page's complete address with the code
     */
    #[LegacyName('ConfigboxConfigurationLinks::getPageUrl')]
    public function getPageUrl(int $productId, string $code): string
    {
        $url = $this->toAbsolute($this->urls->getConfiguratorPageUrl($productId, $this->getFirstPageId($productId)));

        // A host's own page fragment (Magento's #page-2) stays in front
        return $url . (\str_contains($url, '#') ? '--' : '#') . LinkCodec::FRAGMENT_PREFIX . $code;
    }

    /**
     * A short link's address: the host's own where it has one (Magento: with the store view's language in it),
     * otherwise the endpoint /cbx-api/c/<code>. Whatever answers at the address has to do what ConfigboxControllerC
     * does.
     *
     * @param string $code The short link's code, without the format character
     */
    #[LegacyName('ConfigboxConfigurationLinks::getShortUrl')]
    public function getShortUrl(string $code): string
    {
        $url = $this->urls->getConfigurationShortLinkUrl($code);

        if ($url === '') {
            $url = $this->getFallbackShortUrl($code);
        }

        $url = $this->askObservers($this->toAbsolute($url), $code);

        // An observer may leave anything there
        return \is_scalar($url) ? (string) $url : '';
    }

    /**
     * Lets a store name an address of its own for a short link (https://go.example.com/<code>); that address has
     * to lead to the one it was given.
     *
     * @param mixed $url The address so far; a text when it comes in
     * @return mixed What the observers left
     */
    protected function askObservers(mixed $url, string $code): mixed
    {
        KenedoObserver::triggerEvent('onConfigboxGetConfigurationShortLinkUrl', [&$url, $code]);

        return $url;
    }

    /**
     * The address of the endpoint that opens a short link, for a host without a place of its own for short links.
     *
     * A host whose endpoint addresses do not fit a link to share gives its own (Magento does: its endpoint
     * addresses carry the visitor's form key). Every other host takes the endpoint's address.
     */
    protected function getFallbackShortUrl(string $code): string
    {
        // Joomla adds its .html suffix to every address; the route reads it with and without
        return (string) \preg_replace('/\.html$/', '', $this->urls->getEndpointUrl('c', $code));
    }

    /**
     * @return string The address with the site in front, where the host gave a path only
     */
    protected function toAbsolute(string $url): string
    {
        if (\preg_match('#^https?://#i', $url) === 1) {
            return $url;
        }

        $base = $this->urls->getUrlBase();

        // A path from the site's root: the base address may itself have a path (a site in a folder)
        if (\str_starts_with($url, '/') && \preg_match('#^(https?://[^/]+)#i', $base, $matches) === 1) {
            return $matches[1] . $url;
        }

        return \rtrim($base, '/') . '/' . $url;
    }

    /**
     * @return int The product's first configurator page; 0 for a product without one (the host then names the
     *             product's own address)
     */
    protected function getFirstPageId(int $productId): int
    {
        $products = KenedoModel::getModel('ConfigboxModelProduct');
        $product = \method_exists($products, 'getProduct') ? $products->getProduct($productId) : null;
        $pageId = \is_object($product) ? ($product->firstPageId ?? null) : null;

        return \is_scalar($pageId) ? (int) $pageId : 0;
    }
}
