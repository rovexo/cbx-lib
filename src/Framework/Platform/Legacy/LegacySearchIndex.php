<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use Rovexo\CbxCore\Framework\Platform\SearchIndex;

/**
 * The host's site search as the platform object from before the interfaces feeds it.
 */
class LegacySearchIndex implements SearchIndex, OptionalCapability
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    /**
     * Whether a platform has a site search to feed: what decides if the container has SearchIndex.
     *
     * A platform says so with `supportsSearchIndex()`. None of the four platforms from before the
     * interfaces has that method yet, and there is no other way to ask without handing products over
     * (which writes): a platform that has `updateSearchIndex()` counts as having a search, and
     * updateSearchIndex() answers false where its adapter is not there.
     */
    public static function isSupportedBy(LegacyPlatform $platform): bool
    {
        if ($platform->has('supportsSearchIndex')) {
            return $platform->bool('supportsSearchIndex');
        }

        return $platform->has('updateSearchIndex');
    }

    public function updateSearchIndex(array $productIds): bool
    {
        // NULL where the platform has no adapter, or it is off
        return $this->platform->bool('updateSearchIndex', $productIds);
    }
}
