<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

use ConfigboxStepAddresses;
use KenedoLanguageHelper;
use KenedoObserver;
use KenedoRouterHelper;

/**
 * The page the visitor is on, in the store's other languages: for the host's language switcher and the hreflang links.
 *
 * A language in which the page has no address is left out; the host then goes its own way (Joomla: the menu item's
 * association, or the home page).
 *
 * Event onCbxLanguageLinks(array &$links, string $view): $links is language tag => link before routing, empty for a page
 * core does not know. A store adds the languages of a page of its own there, or takes one out.
 */
class LanguageLinks
{
    public const EVENT = 'onCbxLanguageLinks';

    protected const LINK = 'index.php?option=com_configbox&view=';

    public function __construct(protected Request $request, protected PageAddressRecords $records)
    {
    }

    /**
     * @return array<string, string> Language tag => link before routing
     */
    public function getForPage(): array
    {
        $view = $this->request->getKeyword('view', '');
        $productId = (int) $this->request->getInt('prod_id', 0);

        $links = match ($view) {
            'cart' => $this->getOfCart((int) $this->request->getInt('cart_id', 0)),
            'productlist' => $this->getOfList((int) $this->request->getInt('list_id', 0)),
            'product' => $this->getOfProduct($productId),
            'configuratorpage' => $this->getOfConfiguratorPage($productId, (int) $this->request->getInt('page_id', 0)),
            default => $this->getOfStep(),
        };

        KenedoObserver::triggerEvent(static::EVENT, [&$links, $view]);

        return $links;
    }

    /**
     * @return array<string, string>
     */
    protected function getOfCart(int $cartId): array
    {
        $link = static::LINK . 'cart' . (($cartId > 0) ? '&cart_id=' . $cartId : '');

        return $this->write($link, static fn (string $tag): bool => true);
    }

    /**
     * @return array<string, string>
     */
    protected function getOfList(int $listId): array
    {
        if ($listId <= 0) {
            return [];
        }

        $link = static::LINK . 'productlist&list_id=' . $listId;

        return $this->write($link, fn (string $tag): bool => $this->hasWord(PageAddressRecords::PRODUCT_LIST, $listId, $tag) || $this->hasMenuItem($link, $tag));
    }

    /**
     * @return array<string, string>
     */
    protected function getOfProduct(int $productId): array
    {
        if ($productId <= 0) {
            return [];
        }

        $link = static::LINK . 'product&prod_id=' . $productId;

        return $this->write($link, fn (string $tag): bool => $this->hasWord(PageAddressRecords::PRODUCT, $productId, $tag) || $this->hasMenuItem($link, $tag));
    }

    /**
     * @param int $pageId 0 for the first one, as the page itself takes it
     * @return array<string, string>
     */
    protected function getOfConfiguratorPage(int $productId, int $pageId): array
    {
        $pageId = ($pageId > 0) ? $pageId : $this->records->getFirstPageId($productId);

        if ($productId <= 0 || $pageId <= 0) {
            return [];
        }

        $link = static::LINK . 'configuratorpage&prod_id=' . $productId . '&page_id=' . $pageId;

        return $this->write(
            $link,
            fn (string $tag): bool => $this->hasMenuItem($link, $tag)
                || ($this->hasWord(PageAddressRecords::PRODUCT, $productId, $tag) && $this->hasWord(PageAddressRecords::PAGE, $pageId, $tag))
        );
    }

    /**
     * @return array<string, string> Empty where the page is no step of the checkout
     */
    protected function getOfStep(): array
    {
        return ConfigboxStepAddresses::getLanguageLinks();
    }

    /**
     * @param callable(string): bool $hasAddress Whether the page can be reached in the language
     * @return array<string, string>
     */
    protected function write(string $link, callable $hasAddress): array
    {
        $links = [];

        foreach ($this->getLanguageTags() as $tag) {
            if ($hasAddress($tag)) {
                $links[$tag] = $link . '&lang=' . $tag;
            }
        }

        return $links;
    }

    protected function hasWord(int $kind, int $id, string $languageTag): bool
    {
        return $this->records->getWord($kind, $id, $languageTag) !== '';
    }

    protected function hasMenuItem(string $link, string $languageTag): bool
    {
        return (bool) KenedoRouterHelper::getItemIdByLink($link, $languageTag);
    }

    /**
     * @return list<string> The languages of the store
     */
    protected function getLanguageTags(): array
    {
        return \array_values(\array_filter((array) KenedoLanguageHelper::getActiveLanguageTags(), '\is_string'));
    }
}
