<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * What the host knows about itself and about the installation: versions, debug mode, the site's
 * time zone and name, its secret.
 */
interface HostSettings
{
    /**
     * @return string The version of ConfigBox that is installed (3.8.42)
     */
    #[PlatformMethod('getApplicationVersion')]
    public function getApplicationVersion(): string;

    /**
     * @return string The host's own version, as far as it matters (Joomla: 5.4; WordPress, Magento: the full one)
     */
    #[PlatformMethod('getVersionShort')]
    public function getVersionShort(): string;

    /**
     * Whether the host runs in its debug mode.
     */
    #[PlatformMethod('getDebug')]
    public function isDebugOn(): bool;

    /**
     * The website's own time zone, as the host's settings name it.
     *
     * @return string An IANA zone name (Europe/Vienna); UTC when the host names none or an invalid one
     */
    #[PlatformMethod('getSiteTimezoneName')]
    public function getSiteTimezoneName(): string;

    /**
     * @return string The name the host knows the shop by; '' when it has none
     */
    #[PlatformMethod('getSiteName')]
    public function getSiteName(): string;

    /**
     * @return string A secret of the installation that never changes and never leaves the server, for
     *                signing; '' where the host has none
     */
    #[PlatformMethod('getSecret')]
    public function getSecret(): string;

    /**
     * The settings the host keeps for the page of this request (Joomla: the menu item's parameters).
     *
     * @return object A KStorage: get($name, $default); empty where the host has no such settings
     */
    #[PlatformMethod('getAppParameters')]
    public function getAppParameters(): object;
}
