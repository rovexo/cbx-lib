<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Runtime;

/**
 * The INSTALLATION's base URL - what the licence identifies (InstallationIdentity, the entitlement's `aud` and
 * `host`). The same in a web request, a console command and a scheduled run: a different URL would be a
 * different identity, and the entitlement would not be this site's.
 *
 * A web request uses the address it was made to (the host's own, see getClaimedSiteUrl()) and records it in the
 * system variable licence_site_url - so a copied database on another web host still needs an entitlement of its
 * own.
 *
 * The console uses that recorded address and nothing it is told on the command line: Joomla's --live-site (or
 * WP-CLI's --url) says which URLs a command should PRINT - an export for the live store run on staging - not
 * which installation runs it, and cron has no host at all. Before any web request recorded one, the console
 * falls back to getClaimedSiteUrl(). The one command that may bind the licence to a host from the console is
 * `configbox:licence:dev-install` (DevelopmentEntitlement::install(), which records the host it is given).
 */
class InstallationAddress
{
    public function __construct(
        protected Runtime $runtime,
        protected LicenceVariables $variables,
        protected LicenceHost $host,
        protected Database $database
    ) {
    }

    /**
     * @return string https://host[/path], lowercased, no trailing slash
     */
    #[LegacyName('ConfigboxLicense::getSiteUrl')]
    public function getSiteUrl(): string
    {
        if ($this->runtime->isConsole()) {
            $recorded = (string) $this->variables->get(LicenceVariables::SITE_URL);

            if ($recorded !== '') {
                return $recorded;
            }
        }

        return $this->getClaimedSiteUrl();
    }

    /**
     * The address this call claims for itself: the host's own (WordPress and Magento know it on the console too;
     * Joomla's console takes it from --live-site or live_site). Where it is missing or a placeholder (Joomla's
     * console without either) the fallbacks are HTTP_HOST, the recorded address (system variable
     * licence_site_url), then the store website. A web request records what it finds; the console never does.
     *
     * @return string https://host[/path], lowercased, no trailing slash; `https://` when there is none
     */
    public function getClaimedSiteUrl(): string
    {
        $siteUrl = $this->host->getClaimedBaseUrl();
        $isConsole = $this->runtime->isConsole();

        if ($siteUrl === '' || \strpos($siteUrl, 'joomla.invalid') !== false) {
            $isConsole = true;

            // The placeholder is no address: without a fallback the site has none (CheckReadiness)
            $siteUrl = '';

            $envHost = $this->host->getEnvironmentHost();

            if ($envHost !== '') {
                $siteUrl = 'https://' . $envHost;
            } elseif ((string) $this->variables->get(LicenceVariables::SITE_URL) !== '') {
                $siteUrl = (string) $this->variables->get(LicenceVariables::SITE_URL);
            } else {
                $website = \trim((string) $this->database->getValue('SELECT `shopwebsite` FROM `#__cbx_shopdata` LIMIT 1'));

                if ($website !== '') {
                    $siteUrl = (\preg_match('#^https?://#i', $website) === 1) ? $website : 'https://' . $website;
                }
            }
        }

        $siteUrl = 'https://' . \rtrim(\strtolower((string) \preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', $siteUrl)), '/');

        if (!$isConsole && $siteUrl !== 'https://' && (string) $this->variables->get(LicenceVariables::SITE_URL) !== $siteUrl) {
            $this->variables->set(LicenceVariables::SITE_URL, $siteUrl);
        }

        return $siteUrl;
    }

    /**
     * @return string The host of getSiteUrl()
     */
    #[LegacyName('ConfigboxLicense::getSiteHost')]
    public function getSiteHost(): string
    {
        return $this->getHostOf($this->getSiteUrl());
    }

    /**
     * @return string The host name of an address, lowercased; '' when it has none
     */
    public function getHostOf(string $url): string
    {
        $host = \parse_url($url, PHP_URL_HOST);

        return \is_string($host) ? \strtolower($host) : '';
    }

    /**
     * The component's URL path below the site (for the development mock), the same in a web request and on the
     * console - whose URLs are placeholders, so it is read off the file system.
     *
     * @return string e.g. /components/com_configbox
     */
    #[LegacyName('ConfigboxLicense::getComponentUrlPath')]
    public function getComponentUrlPath(): string
    {
        $componentDir = \rtrim(\str_replace('\\', '/', $this->host->getComponentDir()), '/');

        foreach ($this->host->getRootDirectories() as $root) {
            $root = \rtrim(\str_replace('\\', '/', $root), '/');

            if ($root !== '' && \strpos($componentDir, $root . '/') === 0) {
                return \substr($componentDir, \strlen($root));
            }
        }

        $path = \parse_url($this->host->getAssetsUrl(), PHP_URL_PATH);

        return \rtrim(\dirname(\is_string($path) ? $path : ''), '/');
    }
}
