<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

use KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The texts of records in a language that is named, read from where they are stored and not through the models or the
 * records' services: those answer in the request's language, and an index asks for all languages in one request.
 */
class TranslatedTexts
{
    /** The kind of a text (`type` in cbx_strings, the property's langType). A record's id is unique within a kind only */
    public const PRODUCT_TITLE = 1;
    public const PAGE_TITLE = 3;
    public const QUESTION_TITLE = 4;
    public const ANSWER_TITLE = 5;
    public const PRODUCT_DESCRIPTION = 11;
    public const LIST_TITLE = 20;
    public const PRODUCT_LONG_DESCRIPTION = 24;
    public const PRODUCT_DETAILS_URL = 101;

    public function __construct(protected Database $database)
    {
    }

    public function get(int $type, int $recordId, string $languageTag): string
    {
        return $this->getAll($type, [$recordId], $languageTag)[$recordId] ?? '';
    }

    /**
     * A text without a translation is the main language's: that is what the page shows, so that is what has to be found.
     *
     * @param array<int> $recordIds
     * @return array<int, string> Record id => text, in the order of the ids, without the empty ones
     */
    public function getAll(int $type, array $recordIds, string $languageTag): array
    {
        $recordIds = \array_values(\array_filter($recordIds));

        if ($recordIds === []) {
            return [];
        }

        $rows = $this->database->getRows('
            SELECT `key`, `text`
            FROM `#__cbx_strings`
            WHERE `type` = :type AND `language_tag` = :languageTag AND `key` IN (:keys)', ['type' => $type, 'languageTag' => $languageTag, 'keys' => $recordIds]);

        $found = [];

        foreach ($rows as $values) {
            $row = new Row($values);
            $found[$row->int('key')] = $row->string('text');
        }

        $isThere = static fn (int $id): bool => \trim($found[$id] ?? '') !== '';
        $missing = \array_filter($recordIds, static fn (int $id): bool => !$isThere($id));
        $fallbackTag = KenedoLanguageHelper::getFallbackLanguageTag($type, $languageTag);

        if ($fallbackTag !== null && $missing !== []) {
            $found = $this->getAll($type, $missing, (string) $fallbackTag) + $found;
        }

        $texts = [];

        foreach ($recordIds as $id) {
            if (\trim($found[$id] ?? '') !== '') {
                $texts[$id] = $found[$id];
            }
        }

        return $texts;
    }
}
