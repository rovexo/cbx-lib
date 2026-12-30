<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Texts;

use KenedoLanguageHelper;
use KenedoPlatform;
use KText;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The translatable texts of records (#__cbx_strings): a product's title, a question's description, a
 * country's name - one text per kind of text (the type, a property's langType), record (the key) and language.
 *
 * A language's texts are one cache entry (`translations.<tag>`), read once and kept for the request: a
 * configurator page asks for texts thousands of times, and the common case here is two lookups in a list.
 *
 * A text of '0' counts as no text, as it always did: the entry is built with empty().
 */
class RecordTexts implements Forgettable
{
    /** @var array<string, array<int|string, array<int|string, string>>> Language tag => type => key => text */
    protected array $texts = [];

    public function __construct(protected CacheEntries $entries, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * A record's text.
     *
     * Without $languageTag it is a text to be SHOWN: in the current language, and where it has no translation,
     * in the store's main language (not for URL segments, KenedoLanguageHelper::TYPES_WITHOUT_FALLBACK). With
     * $languageTag it is that language's text or '' - what forms, copies, exports and orders need, where a
     * fallback would be stored as a translation.
     *
     * @param int $type The kind of text: a property's langType (1 a product's title, 4 a question's ...)
     * @param int $key The record's id
     * @param string|null $languageTag Null for the current language, with the fallback
     */
    #[LegacyName('ConfigboxCacheHelper::getTranslation')]
    public function get(int $type, int $key, ?string $languageTag = null): string
    {
        $isForDisplay = ($languageTag === null);

        if ($languageTag === null) {
            // Asked here and not in a method of its own: this runs thousands of times on a page
            $languageTag = KText::getLanguageTag();
            $languageTag = \is_string($languageTag) ? $languageTag : '';
        }

        $texts = $this->texts[$languageTag] ?? $this->load($languageTag);

        // An entry that is being built right now was made from these texts
        if (Cache::$building !== 0) {
            $this->entries->touch('translations.' . $languageTag);
        }

        if (isset($texts[$type][$key])) {
            return $texts[$type][$key];
        }

        if ($isForDisplay && ($fallbackTag = KenedoLanguageHelper::getFallbackLanguageTag($type, $languageTag)) !== null) {
            return $this->get($type, $key, $fallbackTag);
        }

        return '';
    }

    /**
     * Every text of a language as the cache keeps it. Reads the table: get() is the way to a text.
     *
     * Also what the cache's check mode (Catalog\Cache\CatalogEntryCheck) builds to compare an entry with.
     *
     * @return array<int|string, array<int|string, string>> Type => key => text; texts that are empty are left out
     */
    public function build(string $languageTag): array
    {
        $db = KenedoPlatform::getDb();

        $texts = [];

        $db->setQuery("SELECT * FROM `#__cbx_strings` WHERE `language_tag` = '" . $db->getEscaped($languageTag) . "'");

        foreach ($db->loadAssocList() as $row) {
            if (!empty($row['text'])) {
                $texts[$row['type']][$row['key']] = $row['text'];
            }
        }

        // Written here as well, as the loader always did: a call from outside a build keeps the entry, and the
        // check mode's fresh build replaces the entry it compares with
        $this->entries->set('translations.' . $languageTag, $texts);

        return $texts;
    }

    /**
     * Drops the texts read so far. ProcessMemory::forget() calls it.
     */
    public function forget(): void
    {
        $this->texts = [];
    }

    /**
     * @return array<int|string, array<int|string, string>>
     */
    protected function load(string $languageTag): array
    {
        return $this->texts[$languageTag] = $this->entries->remember(
            'translations.' . $languageTag,
            fn (): array => $this->build($languageTag)
        );
    }
}
