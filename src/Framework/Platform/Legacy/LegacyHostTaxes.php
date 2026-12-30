<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Platform\HostTaxes;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * The host's taxes, as the platform object from before the interfaces says.
 */
class LegacyHostTaxes implements HostTaxes, OptionalCapability
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public static function isSupportedBy(LegacyPlatform $platform): bool
    {
        return $platform->has('getHostProductTaxRate');
    }

    public function isSoldAs(int $cbProductId, int $hostProductId): bool
    {
        return $this->platform->bool('isHostProductOf', $hostProductId, $cbProductId);
    }

    public function getTaxRateOf(int $hostProductId): ?float
    {
        return $this->platform->floatOrNull('getHostProductTaxRate', $hostProductId);
    }
}
