<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * Addresses as the platform object from before the interfaces gives them.
 */
class LegacyUrls implements Urls
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public function getUrlBase(): string
    {
        return $this->platform->string('getUrlBase');
    }

    public function getInstallationUrl(): string
    {
        $url = $this->platform->string('getInstallationUrl');

        return ($url !== '') ? $url : $this->getUrlBase();
    }

    public function getRoute(string $url, bool $encode = true, ?int $secure = null): string
    {
        return $this->platform->string('getRoute', $url, $encode, $secure);
    }

    public function getStorefrontRoute(string $link, string $languageTag = ''): string
    {
        return $this->platform->string('getStorefrontRoute', $link, $languageTag);
    }

    public function getShareableRoute(string $url): string
    {
        return $this->platform->string('getShareableRoute', $url);
    }

    public function getBackOfficeUrl(string $link): string
    {
        return $this->platform->string('getBackOfficeUrl', $link);
    }

    public function getEndpointUrl(string $controllerName, string $taskName, bool $encode = false): string
    {
        return $this->platform->string('getEndpointUrl', $controllerName, $taskName, $encode);
    }

    public function getConfiguratorPageUrl(int $productId, int $pageId = 0, bool $encode = false): string
    {
        return $this->platform->string('getConfiguratorPageUrl', $productId, $pageId, $encode);
    }

    public function getConfigurationShortLinkUrl(string $code): string
    {
        return $this->platform->string('getConfigurationShortLinkUrl', $code);
    }

    public function requestUsesHttps(): bool
    {
        return $this->platform->bool('requestUsesHttps');
    }

    public function isAdminArea(): bool
    {
        return $this->platform->bool('isAdminArea');
    }

    public function isSiteArea(): bool
    {
        return $this->platform->bool('isSiteArea');
    }

    public function isUrlRewritingOn(): ?bool
    {
        return $this->platform->boolOrNull('isUrlRewritingOn');
    }

    public function isPageSharedByCache(): bool
    {
        return $this->platform->bool('isPageSharedByCache');
    }

    public function getActiveMenuItemId(): ?int
    {
        // Joomla: the id (a number, as text from some menus) or NULL; the other hosts: 0
        $id = $this->platform->int('getActiveMenuItemId');

        return ($id !== 0) ? $id : null;
    }

    public function hasProductListPage(int $listId): bool
    {
        // WordPress answers with the post's id or 0 where the list has no post
        return $this->platform->bool('hasProductListPage', $listId);
    }

    public function isAddressWordTaken(string $word, string $languageTag, string $recordType, int $recordId): bool
    {
        return $this->platform->bool('isAddressWordTaken', $word, $languageTag, $recordType, $recordId);
    }

    public function getPlatformLoginLink(): string
    {
        return $this->platform->string('getPlatformLoginLink');
    }

    public function getPlatformLoginLinkTo(string $returnUrl): string
    {
        return $this->platform->string('getPlatformLoginLinkTo', $returnUrl);
    }

    public function getPlatformRegisterLink(): string
    {
        return $this->platform->string('getPlatformRegisterLink');
    }

    public function getPasswordResetLink(): string
    {
        return $this->platform->string('getPasswordResetLink');
    }

    public function getPlatformUserEditUrl(int $platformUserId): string
    {
        return $this->platform->string('getPlatformUserEditUrl', $platformUserId);
    }

    public function getUserListUrl(): string
    {
        return $this->platform->string('getUserListUrl');
    }

    public function getPermissionsUrl(): string
    {
        return $this->platform->string('getPermissionsUrl');
    }

    public function getPrivacyPolicyUrl(): string
    {
        return $this->platform->string('getPrivacyPolicyUrl');
    }

    public function getStorefrontHomeUrl(): string
    {
        return $this->platform->string('getStorefrontHomeUrl');
    }

    public function getUrlAdminGuide(): string
    {
        return $this->platform->string('getUrlAdminGuide');
    }

    public function getWordsOfPageAddresses(): array
    {
        return LegacyPlatform::toStrings($this->platform->array('getWordsOfPageAddresses'));
    }

    public function routesEndpointAddresses(): bool
    {
        if ($this->platform->has('routesEndpointAddresses')) {
            return $this->platform->bool('routesEndpointAddresses');
        }

        // A platform that does not say it shows it: it makes such addresses only where they are routed
        return \str_contains($this->getEndpointUrl('system', 'display'), '/cbx-api/');
    }
}
