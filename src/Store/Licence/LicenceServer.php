<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Which licence server this installation checks with, and whether licensing applies at all.
 *
 * Every installation checks with the production server (DEFAULT_URL). A site that names another in the system
 * variable `licence_server_url` uses that one; `self` is the development mock of this very site
 * (`configbox:licence:dev-install`, development hosts only).
 */
class LicenceServer
{
    /**
     * The production licence server (v5 - CBX 4's signed entitlements; the request goes to
     * <this>/v1/entitlement).
     */
    public const DEFAULT_URL = 'https://licenses.cbx-configurator.com/v5';

    /** The value of `licence_server_url` that means "the development mock of this very site" */
    public const SELF = 'self';

    /** Where the development mock answers, below the component's URL (build/ never ships) */
    public const MOCK_PATH = '/build/licence-mock/server.php?p=';

    public function __construct(
        protected LicenceVariables $variables,
        protected InstallationAddress $address,
        protected DevelopmentHosts $developmentHosts,
        protected LicenceHost $host
    ) {
    }

    /**
     * @return string The licence server's base URL, or '' (`self` on a host that is not a development host)
     */
    #[LegacyName('ConfigboxLicense::getServerUrl')]
    public function getUrl(): string
    {
        $url = \trim((string) $this->variables->get(LicenceVariables::SERVER_URL));

        if ($url === '') {
            $url = static::DEFAULT_URL;
        }

        if ($url === static::SELF) {
            if (!$this->developmentHosts->isDevelopmentHost($this->address->getSiteHost())) {
                return '';
            }

            // A host that does not serve the component's directory says where its mock answers (Magento)
            $mockPath = $this->host->getMockPath();

            if ($mockPath !== null) {
                return $this->address->getSiteUrl() . $mockPath;
            }

            return $this->address->getSiteUrl() . $this->address->getComponentUrlPath() . static::MOCK_PATH;
        }

        return \rtrim($url, '/');
    }

    /**
     * @return bool Whether the site names its own development mock as the server (whatever the host is)
     */
    public function isOwnMock(): bool
    {
        return \trim((string) $this->variables->get(LicenceVariables::SERVER_URL)) === static::SELF;
    }

    /**
     * The development mode: a development host on which `configbox:licence:dev-install` ran. Only then is the
     * mock's test key accepted.
     */
    #[LegacyName('ConfigboxLicense::isDevModeOn')]
    public function isDevModeOn(): bool
    {
        return (string) $this->variables->get(LicenceVariables::DEV_MODE) === '1'
            && $this->developmentHosts->isDevelopmentHost($this->address->getSiteHost());
    }

    /**
     * Licensing applies once a licence server is configured or an entitlement was ever stored. Before that
     * ("ship dark": `self` on a host that is no development host, nothing ever stored) every add-on is available.
     */
    #[LegacyName('ConfigboxLicense::isEnforced')]
    public function isEnforced(): bool
    {
        return $this->getUrl() !== '' || (string) $this->variables->get(LicenceVariables::ENTITLEMENT) !== '';
    }
}
