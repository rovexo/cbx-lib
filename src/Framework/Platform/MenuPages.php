<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The items of the storefront's menu, where they give the pages of CBX their address (Joomla). A host with routes
 * leaves it out: a page's address is made of the words of its record alone then.
 *
 * Not to be mixed up with StorefrontMenu, which adds items to a menu.
 */
interface MenuPages
{
    /**
     * @return list<array{id: int, link: string, language: string}> The published items that lead to a page of an
     *         extension; language is a tag, or `*` for every language
     */
    public function getItems(): array;

    /**
     * @param list<string> $paths The words of the items' addresses from the menu's start: `shop/desks`, `shop`
     * @return list<array{id: int, link: string}> The published items with one of them, the one deepest in the menu first
     */
    public function getItemsAt(array $paths, string $languageTag): array;

    /**
     * @return string|null The item's link: `index.php?option=com_configbox&view=productlist&list_id=3`; null without
     *         such an item
     */
    public function getLinkOf(int $itemId): ?string;

    /**
     * @return int The item nearest to the menu's start that shows a product list, whichever; 0 for none
     */
    public function findListItem(string $languageTag): int;
}
