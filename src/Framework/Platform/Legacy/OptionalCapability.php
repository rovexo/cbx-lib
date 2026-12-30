<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * A default implementation of something only some hosts have (the host's orders, its groups, a
 * storefront menu, a site search, a second sign-in step). It says whether the platform at hand has it;
 * the container has the interface only then (PlatformDefaults).
 */
interface OptionalCapability
{
    public static function isSupportedBy(LegacyPlatform $platform): bool;
}
