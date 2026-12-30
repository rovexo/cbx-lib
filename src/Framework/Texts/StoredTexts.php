<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Texts;

use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Writes the translatable texts of records (#__cbx_strings). RecordTexts reads them.
 */
class StoredTexts
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @param int    $type The kind of text: a property's langType
     * @param int    $key  The record's id
     * @param string $text '' takes the text away: a language without a translation has no row
     */
    public function write(int $type, int $key, string $languageTag, string $text): void
    {
        $values = ['type' => $type, 'key' => $key, 'language' => $languageTag];

        if ($text === '') {
            $this->database->run('DELETE FROM `#__cbx_strings` WHERE `type` = :type AND `key` = :key AND `language_tag` = :language', $values);
        } else {
            $this->database->run('REPLACE INTO `#__cbx_strings` SET `type` = :type, `key` = :key, `language_tag` = :language, `text` = :text', $values + ['text' => $text]);
        }
    }

    /**
     * Takes a record's text away in every language, also in those that are not active.
     */
    public function delete(int $type, int $key): void
    {
        $this->database->run('DELETE FROM `#__cbx_strings` WHERE `type` = :type AND `key` = :key', ['type' => $type, 'key' => $key]);
    }
}
