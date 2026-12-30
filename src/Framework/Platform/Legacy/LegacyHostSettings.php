<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use KStorage;
use Rovexo\CbxCore\Framework\Platform\HostSettings;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * The host's settings as the platform object from before the interfaces gives them.
 */
class LegacyHostSettings implements HostSettings
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public function getApplicationVersion(): string
    {
        return $this->platform->string('getApplicationVersion');
    }

    public function getVersionShort(): string
    {
        // Standalone answers with the number 1.0
        return $this->platform->string('getVersionShort');
    }

    public function isDebugOn(): bool
    {
        // Joomla: its setting (0 or 1, as a number or as text); WordPress: WP_DEBUG; standalone: 0
        return $this->platform->bool('getDebug');
    }

    public function getSiteTimezoneName(): string
    {
        $name = $this->platform->string('getSiteTimezoneName');

        return ($name !== '') ? $name : 'UTC';
    }

    public function getSiteName(): string
    {
        return $this->platform->string('getSiteName');
    }

    public function getSecret(): string
    {
        return $this->platform->string('getSecret');
    }

    public function getAppParameters(): object
    {
        return $this->platform->objectOrNull('getAppParameters') ?? new KStorage();
    }
}
