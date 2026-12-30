<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Standalone;

use Rovexo\CbxCore\Framework\Http\EndpointAddresses;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Platform\LastingEndpoints;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * One file answers every request, and what is asked of it is in the query.
 */
class StandaloneUrls implements Urls, LastingEndpoints
{
    public function __construct(protected StandaloneSettings $settings, protected Request $request)
    {
    }

    public function getUrlBase(): string
    {
        if ($this->settings->baseUrl !== '') {
            return $this->settings->baseUrl;
        }

        $host = $this->request->getServer('HTTP_HOST');

        if ($host === '') {
            return '';
        }

        // What is in front of the entry file, when the site is in a folder of the web server's
        $script = $this->request->getServer('SCRIPT_NAME');
        $folder = \str_ends_with($script, $this->settings->entryPath) ? \substr($script, 0, -\strlen($this->settings->entryPath)) : '';

        return ($this->requestUsesHttps() ? 'https' : 'http') . '://' . $host . $folder;
    }

    public function getInstallationUrl(): string
    {
        return $this->getUrlBase();
    }

    public function getRoute(string $url, bool $encode = true, ?int $secure = null): string
    {
        if (\preg_match('#^/?index\.php(\?.*)?$#s', $url, $parts) === 1) {
            $url = $this->getUrlBase() . $this->settings->entryPath . ($parts[1] ?? '');
        }

        if ($secure === 1 || $secure === 2) {
            $url = \preg_replace('#^https?://#', ($secure === 1) ? 'https://' : 'http://', $url) ?? $url;
        }

        return $encode ? \htmlspecialchars($url, ENT_QUOTES, 'UTF-8', false) : $url;
    }

    public function getStorefrontRoute(string $link, string $languageTag = ''): string
    {
        return $this->getRoute($link . (($languageTag !== '') ? (\str_contains($link, '?') ? '&' : '?') . 'lang=' . \rawurlencode($languageTag) : ''), false);
    }

    public function getShareableRoute(string $url): string
    {
        return '';
    }

    public function getBackOfficeUrl(string $link): string
    {
        return '';
    }

    public function getEndpointUrl(string $controllerName, string $taskName, bool $encode = false): string
    {
        return $this->getRoute('index.php?option=com_configbox&controller=' . \rawurlencode($controllerName) . '&task=' . \rawurlencode($taskName) . '&output_mode=view_only', $encode);
    }

    public function getConfiguratorPageUrl(int $productId, int $pageId = 0, bool $encode = false): string
    {
        return $this->getRoute('index.php?option=com_configbox&view=configuratorpage&prod_id=' . $productId . '&page_id=' . $pageId, $encode);
    }

    public function getConfigurationShortLinkUrl(string $code): string
    {
        return '';
    }

    public function requestUsesHttps(): bool
    {
        // A proxy in front says how the visitor came
        $forwarded = \strtolower($this->request->getServer('HTTP_X_FORWARDED_PROTO'));

        if ($forwarded !== '') {
            return $forwarded === 'https';
        }

        return !\in_array(\strtolower($this->request->getServer('HTTPS')), ['', 'off'], true) || $this->request->getServer('SERVER_PORT') === '443';
    }

    public function isAdminArea(): bool
    {
        return false;
    }

    public function isSiteArea(): bool
    {
        return true;
    }

    public function isUrlRewritingOn(): ?bool
    {
        return null;
    }

    public function isPageSharedByCache(): bool
    {
        return false;
    }

    public function getActiveMenuItemId(): ?int
    {
        return null;
    }

    public function hasProductListPage(int $listId): bool
    {
        return true;
    }

    public function isAddressWordTaken(string $word, string $languageTag, string $recordType, int $recordId): bool
    {
        return false;
    }

    public function getPlatformLoginLink(): string
    {
        return '';
    }

    public function getPlatformLoginLinkTo(string $returnUrl): string
    {
        return '';
    }

    public function getPlatformRegisterLink(): string
    {
        return '';
    }

    public function getPasswordResetLink(): string
    {
        return '';
    }

    public function getPlatformUserEditUrl(int $platformUserId): string
    {
        return '';
    }

    public function getUserListUrl(): string
    {
        return '';
    }

    public function getPermissionsUrl(): string
    {
        return '';
    }

    public function getPrivacyPolicyUrl(): string
    {
        return '';
    }

    public function getStorefrontHomeUrl(): string
    {
        return '';
    }

    public function getUrlAdminGuide(): string
    {
        return '';
    }

    public function getWordsOfPageAddresses(): array
    {
        return [];
    }

    public function routesEndpointAddresses(): bool
    {
        return false;
    }

    public function getLastingEndpointPath(string $controllerName, string $taskName): string
    {
        return $this->routesEndpointAddresses()
            ? '/' . EndpointAddresses::FIRST_WORD . '/' . \rawurlencode($controllerName) . '/' . \rawurlencode($taskName)
            : '';
    }
}
