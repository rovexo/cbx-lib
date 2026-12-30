<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The storefront's menus, as far as ConfigBox can add items to them: what the setup assistant uses
 * to give ConfigBox's pages a place in the menu.
 *
 * Only on a host with menus ConfigBox can fill: ask the container whether it has this interface.
 *
 * A page is one of the setup's pages: key, link (ConfigBox's own link, '' for a page of the host),
 * hostPage (login | logout | ''), access (all | guests | signed_in), and for a legal text's page
 * menu => legal with menuTitle.
 */
interface StorefrontMenu
{
    /**
     * @return list<string> The languages the storefront has a menu for, one menu each; '*' for a site with
     *         one menu for all languages
     */
    #[PlatformMethod('getStorefrontMenuLanguages')]
    public function getStorefrontMenuLanguages(): array;

    /**
     * Whether the storefront's menus link to a page already.
     *
     * @param array<string, mixed> $page
     * @param string $languageTag A tag of getStorefrontMenuLanguages()
     */
    #[PlatformMethod('storefrontMenuItemExists')]
    public function storefrontMenuItemExists(array $page, string $languageTag): bool;

    /**
     * Adds a menu item for a page to the storefront's main menu of a language; a legal text's page goes
     * into a menu in the footer where the host has one.
     *
     * @param array<string, mixed> $page
     * @param string $title The item's title, in that language
     * @return array{ok: bool, message: string} message says why not
     */
    #[PlatformMethod('createStorefrontMenuItem')]
    public function createStorefrontMenuItem(array $page, string $languageTag, string $title): array;

    /**
     * Hides or shows again the menu items ConfigBox made for a page, so that a feature that is
     * switched off leaves no dead entry in the menu.
     *
     * @param array<string, mixed> $page
     * @return int How many items changed
     */
    #[PlatformMethod('setStorefrontMenuItemsVisible')]
    public function setStorefrontMenuItemsVisible(array $page, bool $visible): int;
}
