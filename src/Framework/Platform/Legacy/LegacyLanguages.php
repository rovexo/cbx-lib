<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * The host's languages as the platform object from before the interfaces gives them.
 */
class LegacyLanguages implements Languages
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public function getLanguageTag(): string
    {
        // Magento: NULL when neither the store view nor the locale resolver names a locale
        return $this->platform->string('getLanguageTag');
    }

    public function getBackOfficeLanguageTag(): string
    {
        return $this->platform->string('getBackOfficeLanguageTag');
    }

    public function getLanguageUrlCode(?string $languageTag = null): ?string
    {
        $code = $this->platform->string('getLanguageUrlCode', $languageTag);

        return ($code !== '') ? $code : null;
    }

    public function getLanguages(): array
    {
        $languages = [];

        foreach ($this->platform->array('getLanguages') as $tag => $language) {
            if (\is_object($language)) {
                $languages[(string) $tag] = $language;
            }
        }

        return $languages;
    }
}
