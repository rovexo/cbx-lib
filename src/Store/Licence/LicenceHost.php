<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use KenedoPlatform;

/**
 * What the licence asks the host and the process it runs in: the installation's address, where the component
 * lies, the versions a check reports, and whether the response can be sent off before a check runs.
 *
 * The host answers through its platform class; getInstallationUrl() and getLicenceMockPath() are optional there.
 * What the host throws is thrown on. It asks the platform class from before the interfaces. A host with another
 * notion of these, or a store, replaces this class with `CbxCustom\Store\Licence\LicenceHost`.
 */
class LicenceHost
{
    /**
     * The address the host claims for the installation: its one address where the host names it
     * (getInstallationUrl(): WordPress, Magento with a domain per store view), else the base URL of the request.
     * A host that has the method and answers nothing has no address.
     */
    public function getClaimedBaseUrl(): string
    {
        $platform = KenedoPlatform::p();
        $url = \method_exists($platform, 'getInstallationUrl') ? $platform->getInstallationUrl() : $platform->getUrlBase();

        return Claims::text($url);
    }

    /**
     * @return string The host name the process was started with (HTTP_HOST of the environment), '' without one
     */
    public function getEnvironmentHost(): string
    {
        return (string) \getenv('HTTP_HOST');
    }

    /**
     * @return string The component's folder
     */
    public function getComponentDir(): string
    {
        return Claims::text(KenedoPlatform::p()->getComponentDir('com_configbox'));
    }

    /**
     * @return list<string> The folders a host calls its root, the ones it defines (Joomla, WordPress, Magento)
     */
    public function getRootDirectories(): array
    {
        $roots = [];

        foreach (['JPATH_ROOT', 'ABSPATH', 'BP'] as $constant) {
            if (\defined($constant)) {
                $roots[] = Claims::text(\constant($constant));
            }
        }

        return $roots;
    }

    /**
     * @return string The URL of the component's assets folder
     */
    public function getAssetsUrl(): string
    {
        return Claims::text(KenedoPlatform::p()->getUrlAssets());
    }

    /**
     * @return string|null Where the development mock answers below the site's URL, on a host that does not serve
     *                     the component's folder (Magento); null on a host that does
     */
    public function getMockPath(): ?string
    {
        $platform = KenedoPlatform::p();

        $path = \method_exists($platform, 'getLicenceMockPath') ? Claims::text($platform->getLicenceMockPath()) : '';

        return ($path !== '') ? $path : null;
    }

    public function getPlatformName(): string
    {
        // The licence says which hosts it is for
        return Claims::text(KenedoPlatform::getName());
    }

    public function getPlatformVersion(): string
    {
        return Claims::text(KenedoPlatform::p()->getVersionShort());
    }

    public function getComponentVersion(): string
    {
        return Claims::text(KenedoPlatform::p()->getApplicationVersion());
    }

    public function getPhpVersion(): string
    {
        return PHP_VERSION;
    }

    /**
     * @return string The version of the ionCube loader, '' without one
     */
    public function getIonCubeVersion(): string
    {
        return \function_exists('ioncube_loader_version') ? (string) \ioncube_loader_version() : '';
    }

    /**
     * @return bool Whether this request is one of the back office
     */
    public function isBackOffice(): bool
    {
        return (bool) KenedoPlatform::p()->isAdminArea();
    }

    /**
     * @return bool Whether the process can send the response off and go on working (PHP-FPM)
     */
    public function canFinishResponse(): bool
    {
        return \function_exists('fastcgi_finish_request');
    }

    /**
     * Sends the response off where the process can (PHP-FPM), and lets the work after it go on when the visitor
     * has left. A host that sends the response itself before it ends the request replaces this.
     */
    public function finishResponse(): void
    {
        if (\function_exists('fastcgi_finish_request')) {
            @\fastcgi_finish_request();
        }

        \ignore_user_abort(true);
    }
}
