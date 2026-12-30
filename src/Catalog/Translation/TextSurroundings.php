<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use Rovexo\CbxCore\Framework\Database\Database;

/**
 * What stands around a text and tells what it means: the other answers of a question ("Oak, Beech" settles what
 * "Ash" is), with their translations as far as there are any, and what the product is.
 */
class TextSurroundings
{
    protected const TITLE_OF_QUESTION = 4;
    protected const TITLE_OF_ANSWER = 5;

    protected const MOST_NEIGHBOURS = 8;
    protected const ABOUT_CHARACTERS = 240;

    /** Fields of a product that say what it is, the best first */
    protected const ABOUT_FIELDS = ['description', 'longdescription'];

    public function __construct(protected Database $database, protected TranslatableFields $fields)
    {
    }

    /**
     * @param list<int>                                                                          $keys
     * @param array<int, list<array{model: string, id: int, title: string, translated: string}>> $chains TextPlaces::getChains()
     * @return array<int, array<string, string>> Record id => title => its translation, '' for none yet. For answers the other
     *                                           answers of the question that are not among $keys, for questions their answers
     */
    public function getNeighbours(TranslatableField $field, array $keys, array $chains, string $from, string $to): array
    {
        if ($field->type !== self::TITLE_OF_QUESTION && $field->type !== self::TITLE_OF_ANSWER) {
            return [];
        }

        $questions = [];

        foreach ($keys as $key) {
            foreach ($chains[$key] ?? [] as $place) {
                if ($place['model'] === 'questions') {
                    $questions[$key] = $place['id'];
                }
            }
        }

        if ($questions === []) {
            return [];
        }

        $rows = $this->database->getRows(
            "SELECT a.`question_id`, s.`text`, COALESCE(t.`text`, '') AS translated FROM `#__cbx_answers` AS a
            INNER JOIN `#__cbx_strings` AS s ON s.`type` = " . self::TITLE_OF_ANSWER . " AND s.`key` = a.`id` AND s.`language_tag` = :from AND s.`text` <> ''
            LEFT JOIN `#__cbx_strings` AS t ON t.`type` = s.`type` AND t.`key` = s.`key` AND t.`language_tag` = :to
            WHERE a.`question_id` IN (:questions) AND a.`id` NOT IN (:keys) ORDER BY a.`id`",
            ['from' => $from, 'to' => $to, 'questions' => \array_values(\array_unique($questions)), 'keys' => ($field->type === self::TITLE_OF_ANSWER) ? $keys : [0]]
        );
        $ofQuestion = [];

        foreach ($rows as $row) {
            if (\count($ofQuestion[(int) $row['question_id']] ?? []) < static::MOST_NEIGHBOURS) {
                $ofQuestion[(int) $row['question_id']][(string) $row['text']] = (string) $row['translated'];
            }
        }

        return \array_filter(\array_map(static fn (int $question): array => $ofQuestion[$question] ?? [], $questions));
    }

    /**
     * @param array<int, list<array{model: string, id: int, title: string, translated: string}>> $chains
     * @return array<int, array{title: string, translated: string, about: string}> Record id => its product
     */
    public function getProducts(TranslatableField $field, array $chains, string $from): array
    {
        $products = [];

        foreach ($chains as $key => $chain) {
            foreach ($chain as $place) {
                if ($place['model'] === 'products' && $place['title'] !== '') {
                    $products[$key] = $place;
                }
            }
        }

        $abouts = ($products === []) ? [] : $this->getAbouts($field, \array_values(\array_unique(\array_column($products, 'id'))), $from);

        return \array_map(static fn (array $product): array => ['title' => $product['title'], 'translated' => $product['translated'], 'about' => $abouts[$product['id']] ?? ''], $products);
    }

    /**
     * @param list<int> $ids
     * @return array<int, string> Product id => the beginning of what is written about it
     */
    protected function getAbouts(TranslatableField $asking, array $ids, string $from): array
    {
        $types = [];

        foreach ($this->fields->getAll() as $field) {
            $rank = \array_search($field->property, static::ABOUT_FIELDS, true);

            // A description does not explain itself
            if ($field->model === 'products' && $rank !== false && $field->type !== $asking->type) {
                $types[$field->type] = $rank;
            }
        }

        \asort($types);
        $texts = [];

        foreach (($types === []) ? [] : $this->database->getRows("SELECT `type`, `key`, `text` FROM `#__cbx_strings` WHERE `type` IN (:types) AND `key` IN (:ids) AND `language_tag` = :from AND `text` <> ''", ['types' => \array_keys($types), 'ids' => $ids, 'from' => $from]) as $row) {
            $texts[(int) $row['key']][(int) $row['type']] = $this->shorten((string) $row['text']);
        }

        $abouts = [];

        foreach ($texts as $id => $ofProduct) {
            foreach (\array_keys($types) as $type) {
                if (($ofProduct[$type] ?? '') !== '') {
                    $abouts[$id] = $ofProduct[$type];
                    break;
                }
            }
        }

        return $abouts;
    }

    protected function shorten(string $html): string
    {
        $words = \trim((string) \preg_replace('/\s+/u', ' ', \html_entity_decode(\strip_tags(\str_replace('<', ' <', $html)), \ENT_QUOTES | \ENT_HTML5, 'UTF-8')));

        return (\mb_strlen($words) <= static::ABOUT_CHARACTERS) ? $words : \mb_substr($words, 0, static::ABOUT_CHARACTERS) . '…';
    }
}
