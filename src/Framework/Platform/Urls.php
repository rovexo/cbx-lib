<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The addresses of this host: its base address, the address of a ConfigBox link, the host's own pages
 * (sign-in, register, the user list), and what kind of request this is (HTTPS, back office or storefront).
 *
 * A ConfigBox link is the internal form every host understands:
 * `index.php?option=com_configbox&view=cart`. Addresses are complete URLs unless a method says otherwise.
 * Where a host has no such page, the answer is ''.
 */
interface Urls
{
    /**
     * @return string The site's address without a slash at its end; '' where there is none (a console
     *                command on a site that names no address)
     */
    #[PlatformMethod('getUrlBase')]
    public function getUrlBase(): string;

    /**
     * The one address the installation is known by, also when it serves several (store views, a filter
     * that changes the site's address): what the licence is for. The base address where a host has no other.
     */
    #[PlatformMethod('getInstallationUrl')]
    public function getInstallationUrl(): string;

    /**
     * The address of a ConfigBox link, in the area (back office or storefront) and language of this request.
     *
     * @param bool $encode Whether to write & as &amp; (for HTML)
     * @param int|null $secure null: as this request, 1: HTTPS, 2: HTTP
     */
    #[PlatformMethod('getRoute')]
    public function getRoute(string $url, bool $encode = true, ?int $secure = null): string;

    /**
     * The storefront's address of a ConfigBox link, from wherever it is asked (the back office, the console).
     *
     * @param string $languageTag '' for the request's language
     * @return string '' where the host cannot say (ask getRoute() then)
     */
    #[PlatformMethod('getStorefrontRoute')]
    public function getStorefrontRoute(string $link, string $languageTag = ''): string;

    /**
     * The address of a ConfigBox link that still works when somebody else opens it later (in a mail, a
     * clipboard): without the keys a host puts into its back-office addresses.
     *
     * @return string '' where the host's routes are shareable as they are (ask getRoute() then)
     */
    #[PlatformMethod('getShareableRoute')]
    public function getShareableRoute(string $url): string;

    /**
     * The back office's address of a ConfigBox link, from wherever it is asked (a mail made on the storefront).
     *
     * @return string '' where the host cannot say from outside its back office
     */
    #[PlatformMethod('getBackOfficeUrl')]
    public function getBackOfficeUrl(string $link): string;

    /**
     * The address scripts and other programs call a controller's task at (/cbx-api/cart/checkoutCart where
     * the host has readable addresses, the same with a query string elsewhere).
     */
    #[PlatformMethod('getEndpointUrl')]
    public function getEndpointUrl(string $controllerName, string $taskName, bool $encode = false): string;

    /**
     * Where a visitor configures a product on this host: ConfigBox's configurator page, or the host's own
     * product page where the configurator is part of it (Magento).
     *
     * @param int $pageId 0 for the product's first page
     */
    #[PlatformMethod('getConfiguratorPageUrl')]
    public function getConfiguratorPageUrl(int $productId, int $pageId = 0, bool $encode = false): string;

    /**
     * The short address of a link to a configuration, where the host has a place of its own for it.
     *
     * @return string '' where the host has none (the endpoint address is used then)
     */
    #[PlatformMethod('getConfigurationShortLinkUrl')]
    public function getConfigurationShortLinkUrl(string $code): string;

    /**
     * @return bool False on the console
     */
    #[PlatformMethod('requestUsesHttps')]
    public function requestUsesHttps(): bool;

    #[PlatformMethod('isAdminArea')]
    public function isAdminArea(): bool;

    #[PlatformMethod('isSiteArea')]
    public function isSiteArea(): bool;

    /**
     * Whether the host's setting for readable addresses is on (what /cbx-api/... needs). The setting only:
     * whether the web server rewrites too is another question.
     *
     * @return bool|null null where the host has no such setting (it always routes)
     */
    #[PlatformMethod('isUrlRewritingOn')]
    public function isUrlRewritingOn(): ?bool;

    /**
     * Whether a cache in front of the host may hand this page to other visitors, so that nothing of one
     * visitor may be written into it.
     */
    #[PlatformMethod('isPageSharedByCache')]
    public function isPageSharedByCache(): bool;

    /**
     * @return int|null The menu item this request came in by (Joomla); null where there is none or the
     *                  host has no menu items
     */
    #[PlatformMethod('getActiveMenuItemId')]
    public function getActiveMenuItemId(): ?int;

    /**
     * Whether a product list has a page of its own on the storefront, in the request's language.
     */
    #[PlatformMethod('hasProductListPage')]
    public function hasProductListPage(int $listId): bool;

    /**
     * Whether the website itself uses a word as an address, so that a ConfigBox record with it would
     * not be reached.
     *
     * @param string $recordType 'list' or 'product': what gets the word
     * @param int $recordId 0 for a new one; what this record uses itself does not count
     */
    #[PlatformMethod('isAddressWordTaken')]
    public function isAddressWordTaken(string $word, string $languageTag, string $recordType, int $recordId): bool;

    /**
     * @return string The host's own sign-in page; '' where it has none
     */
    #[PlatformMethod('getPlatformLoginLink')]
    public function getPlatformLoginLink(): string;

    /**
     * @param string $returnUrl Where to go after signing in
     * @return string The host's own sign-in page that leads on to $returnUrl; '' where the host cannot do that
     */
    #[PlatformMethod('getPlatformLoginLinkTo')]
    public function getPlatformLoginLinkTo(string $returnUrl): string;

    /**
     * @return string The host's page for a new account; '' where it has none or registration is off
     */
    #[PlatformMethod('getPlatformRegisterLink')]
    public function getPlatformRegisterLink(): string;

    /**
     * @return string The host's "forgot password" page; '' where it has none
     */
    #[PlatformMethod('getPasswordResetLink')]
    public function getPasswordResetLink(): string;

    /**
     * @return string The back office's page of one of the host's users; '' where it cannot be linked from here
     */
    #[PlatformMethod('getPlatformUserEditUrl')]
    public function getPlatformUserEditUrl(int $platformUserId): string;

    /**
     * @return string The back office's list of the host's users; '' where the host does not say
     */
    #[PlatformMethod('getUserListUrl')]
    public function getUserListUrl(): string;

    /**
     * @return string The back office's page where permissions are given; '' where the host does not say
     */
    #[PlatformMethod('getPermissionsUrl')]
    public function getPermissionsUrl(): string;

    /**
     * @return string The website's own privacy page; '' where the host names none
     */
    #[PlatformMethod('getPrivacyPolicyUrl')]
    public function getPrivacyPolicyUrl(): string;

    /**
     * @return string The storefront's start page; '' where the host does not say (the base address then)
     */
    #[PlatformMethod('getStorefrontHomeUrl')]
    public function getStorefrontHomeUrl(): string;

    /**
     * @return string Where the admin guide's pages are served from; '' where they are next to the assets
     */
    #[PlatformMethod('getUrlAdminGuide')]
    public function getUrlAdminGuide(): string;

    /**
     * The words the host itself gives to pages of CBX as their address (WordPress: approvals, quote-pricing). No record
     * of a store may take one as its own address.
     *
     * @return list<string> Empty where the pages' addresses come from the host's menu, or from CBX alone
     */
    #[PlatformMethod('getWordsOfPageAddresses')]
    public function getWordsOfPageAddresses(): array;

    /**
     * Whether the host passes an address under /cbx-api/ on to CBX. Where it does not, addresses for data are made
     * with a query (index.php?option=com_configbox&controller=...).
     */
    #[PlatformMethod('routesEndpointAddresses')]
    public function routesEndpointAddresses(): bool;
}
