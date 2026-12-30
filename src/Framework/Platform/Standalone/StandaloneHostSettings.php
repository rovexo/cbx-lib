<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Standalone;

use DateTimeZone;
use KStorage;
use Rovexo\CbxCore\Framework\Platform\HostSettings;

class StandaloneHostSettings implements HostSettings
{
    public function __construct(protected StandaloneSettings $settings)
    {
    }

    public function getApplicationVersion(): string
    {
        return $this->settings->version;
    }

    public function getVersionShort(): string
    {
        return PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
    }

    public function isDebugOn(): bool
    {
        return $this->settings->debug;
    }

    public function getSiteTimezoneName(): string
    {
        $name = \date_default_timezone_get();

        return \in_array($name, DateTimeZone::listIdentifiers(), true) ? $name : 'UTC';
    }

    public function getSiteName(): string
    {
        return $this->settings->siteName;
    }

    public function getSecret(): string
    {
        return $this->settings->secret;
    }

    public function getAppParameters(): object
    {
        return new KStorage();
    }
}
