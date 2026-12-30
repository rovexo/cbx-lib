<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Texts;

/**
 * The names of linked records that a record carries along: a question's `page_id_display_value` (its page's
 * title), an answer's `question_id_display_value`, the product's title further up.
 *
 * A record read from the database has them in the language of that read. A record out of the cache has them in
 * the language of whoever filled the entry - the cache's entries of questions and answers have no language in
 * their key. So after the cache they are set anew, in the reader's language, as the record's own translatable
 * texts are (KenedoPropertyTranslatable::appendDataForPostCaching()).
 *
 * Like every text that is shown, a name without a translation is the store's main language's.
 */
class LinkedRecordTexts
{
    public function __construct(protected RecordTexts $texts)
    {
    }

    /**
     * @param object $record A record out of the cache
     * @param array<array-key, array{alias: string, key: string, langType: int}> $links Per name the record carries:
     *        the field the name is in, the field the linked record's id is in, and the kind of text
     *        (KenedoPropertyJoin::getLinkedTexts())
     */
    public function setInCurrentLanguage(object $record, array $links): void
    {
        foreach ($links as $link) {
            // A record that never had the name (a read without that join) gets none
            if (!\property_exists($record, $link['alias'])) {
                continue;
            }

            $id = $record->{$link['key']} ?? null;
            $id = \is_numeric($id) ? (int) $id : 0;

            // Nothing linked: the read's LEFT JOIN had no name either
            if ($id === 0) {
                continue;
            }

            $text = $this->texts->get($link['langType'], $id);

            $record->{$link['alias']} = ($text === '') ? null : $text;
        }
    }
}
