<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Discovery;

use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * Where a program finds this store's interface for customers' assistants, and what it is called there.
 *
 * The addresses keep the folder of an installation that is not at the root of its domain (https://example.com/shop).
 * A program that knows only the domain does not look there: such a store is found through the link in its pages
 * (CatalogLink).
 *
 * A store replaces this class with `CbxCustom\Agents\Discovery\DiscoveryAddresses` in
 * `<customization>/src/Agents/Discovery/`.
 */
class DiscoveryAddresses
{
    /** What the storefront's MCP server is called behind the name of the domain. */
    protected const SERVER = 'storefront';

    public function __construct(protected Urls $urls)
    {
    }

    /**
     * @return string The website's address with its folder, without a slash at its end
     */
    public function getBase(): string
    {
        return \rtrim($this->urls->getUrlBase(), '/');
    }

    public function getCatalogUrl(): string
    {
        return $this->getBase() . '/.well-known/ai-catalog.json';
    }

    public function getCardUrl(): string
    {
        return $this->getMcpUrl() . '/server-card';
    }

    public function getMcpUrl(): string
    {
        return $this->getBase() . '/cbx-api/mcp';
    }

    /**
     * @return string The domain, in small letters: shop.example.com
     */
    public function getDomain(): string
    {
        return \strtolower((string) \parse_url($this->getBase(), PHP_URL_HOST));
    }

    /**
     * @return string The identifier in the catalogue: urn:air:shop.example.com:storefront. Two stores in two folders
     *                of one domain have two (urn:air:example.com:shop/storefront)
     */
    public function getIdentifier(): string
    {
        return 'urn:air:' . $this->getDomain() . ':' . \implode('/', [...$this->getFolders(), static::SERVER]);
    }

    /**
     * @return string The name on the server card, the domain backwards: com.example.shop/storefront
     */
    public function getServerName(): string
    {
        $domain = \implode('.', \array_reverse(\explode('.', $this->getDomain())));

        return $domain . '/' . \implode('-', [...$this->getFolders(), static::SERVER]);
    }

    /**
     * @return list<string> The folders of the installation, with the letters both names allow
     */
    protected function getFolders(): array
    {
        $words = \explode('/', (string) \parse_url($this->getBase(), PHP_URL_PATH));
        $words = \array_map(static fn (string $word): string => (string) \preg_replace('/[^a-zA-Z0-9._-]+/', '-', $word), $words);

        return \array_values(\array_filter($words, static fn (string $word): bool => $word !== ''));
    }
}
