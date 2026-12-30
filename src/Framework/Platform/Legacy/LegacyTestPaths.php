<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use Rovexo\CbxCore\Framework\Platform\TestPaths;

/**
 * Where a test system's stand-ins answer, as the platform object from before the interfaces names it (Magento).
 */
class LegacyTestPaths implements TestPaths, OptionalCapability
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public static function isSupportedBy(LegacyPlatform $platform): bool
    {
        return $platform->has('getTestReceiverPath');
    }

    public function getAiMockPath(): string
    {
        return $this->platform->string('getAiMockPath');
    }

    public function getLicenceMockPath(): string
    {
        return $this->platform->string('getLicenceMockPath');
    }

    public function getViesMockPath(): string
    {
        return $this->platform->string('getViesMockPath');
    }

    public function getTestReceiverPath(): string
    {
        return $this->platform->string('getTestReceiverPath');
    }
}
