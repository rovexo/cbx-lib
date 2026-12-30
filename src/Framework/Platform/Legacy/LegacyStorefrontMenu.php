<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use Rovexo\CbxCore\Framework\Platform\StorefrontMenu;

/**
 * The storefront's menus as the platform object from before the interfaces gives them.
 */
class LegacyStorefrontMenu implements StorefrontMenu, OptionalCapability
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    /**
     * Whether a platform has a storefront menu ConfigBox can add to: what decides if the container has
     * StorefrontMenu. The same question as the setup assistant's (ConfigboxSetupMenu::isAvailable()).
     */
    public static function isSupportedBy(LegacyPlatform $platform): bool
    {
        return $platform->array('getStorefrontMenuLanguages') !== [];
    }

    public function getStorefrontMenuLanguages(): array
    {
        return LegacyPlatform::toStrings($this->platform->array('getStorefrontMenuLanguages'));
    }

    public function storefrontMenuItemExists(array $page, string $languageTag): bool
    {
        return $this->platform->bool('storefrontMenuItemExists', $page, $languageTag);
    }

    public function createStorefrontMenuItem(array $page, string $languageTag, string $title): array
    {
        $answer = new Row($this->platform->array('createStorefrontMenuItem', $page, $languageTag, $title));

        return ['ok' => $answer->bool('ok'), 'message' => $answer->string('message')];
    }

    public function setStorefrontMenuItemsVisible(array $page, bool $visible): int
    {
        return $this->platform->int('setStorefrontMenuItemsVisible', $page, $visible);
    }
}
