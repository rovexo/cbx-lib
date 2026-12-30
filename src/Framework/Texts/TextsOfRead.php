<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Texts;

use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The texts, in every active language, of the records a model is just reading: one statement for all of them.
 *
 * A record carries each of its translatable texts in each language. One join per text and language would reach MySQL's
 * limit of 61 tables, and one lookup per text, language and record is 4,800 lookups for a list of 200 products. This
 * reads what one read of a model needs, by the table's own index (type, key, language).
 *
 * What was read stays until a record is written; reading the same record twice asks nothing the second time.
 */
class TextsOfRead implements Forgettable
{
    /**
     * A text that is there was asked for, also when it is '': else a field without a translation would be read again
     * and again.
     *
     * @var array<int, array<int, array<string, string>>> Type => record ID => language tag => text
     */
    protected array $texts = [];

    public function __construct(protected Database $database, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * @param list<int>    $types The kinds of text: the properties' langTypes
     * @param list<int>    $ids   The records
     * @param list<string> $tags  The languages
     */
    public function load(array $types, array $ids, array $tags): void
    {
        $wanted = [];

        foreach ($ids as $id) {
            foreach ($types as $type) {
                foreach ($tags as $tag) {
                    if (!isset($this->texts[$type][$id][$tag])) {
                        $this->texts[$type][$id][$tag] = '';
                        $wanted[$id] = $id;
                    }
                }
            }
        }

        if ($wanted === []) {
            return;
        }

        $rows = $this->database->getRows(
            'SELECT `type`, `key`, `language_tag`, `text` FROM `#__cbx_strings` WHERE `language_tag` IN (:tags) AND `type` IN (:types) AND `key` IN (:ids)',
            ['tags' => $tags, 'types' => $types, 'ids' => \array_values($wanted)]
        );

        foreach ($rows as $row) {
            $this->texts[(int) $row['type']][(int) $row['key']][(string) $row['language_tag']] = (string) $row['text'];
        }
    }

    /**
     * @return string|null '' where the record has no such text; null where nobody loaded it
     */
    public function find(int $type, int $id, string $languageTag): ?string
    {
        return $this->texts[$type][$id][$languageTag] ?? null;
    }

    /**
     * Whoever writes a text and reads the record again must see what was written.
     */
    public function forget(): void
    {
        $this->texts = [];
    }
}
