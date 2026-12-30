<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Standalone;

use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Platform\Languages;

/**
 * The languages of the settings; the request names one with `lang`, as a tag (de-DE) or as its first part (de).
 */
class StandaloneLanguages implements Languages
{
    public function __construct(protected StandaloneSettings $settings, protected Request $request)
    {
    }

    public function getLanguageTag(): string
    {
        $asked = \strtolower((string) $this->request->getString('lang', ''));
        $tags = \array_keys($this->settings->languages);

        foreach ($tags as $tag) {
            if ($asked !== '' && ($asked === \strtolower($tag) || $asked === \strtolower($this->getLanguageUrlCode($tag)))) {
                return $tag;
            }
        }

        return $tags[0] ?? 'en-GB';
    }

    public function getBackOfficeLanguageTag(): string
    {
        return '';
    }

    public function getLanguageUrlCode(?string $languageTag = null): string
    {
        return \explode('-', $languageTag ?? $this->getLanguageTag())[0];
    }

    public function getLanguages(): array
    {
        $languages = [];

        foreach ($this->settings->languages as $tag => $label) {
            $languages[$tag] = (object) ['tag' => $tag, 'label' => $label, 'urlCode' => $this->getLanguageUrlCode($tag)];
        }

        return $languages;
    }
}
