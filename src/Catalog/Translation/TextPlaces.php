<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Says of a text where it stands, for the translator: "Top" of a workbench is not the top of a list. What texts of
 * one place have in common is one sentence, so that it is sent once for all of them.
 */
class TextPlaces
{
    /** Model => what its record belongs to: the column with the parent's id, and the parent's model */
    protected const PARENTS = [
        'answers' => ['question_id', 'questions'],
        'questions' => ['page_id', 'pages'],
        'pages' => ['product_id', 'products'],
        'productdetailpanes' => ['product_id', 'products'],
        'productmedia' => ['product_id', 'products'],
        'examples' => ['product_id', 'products'],
    ];

    /** Model => the type of its titles, its table, and what it is called */
    protected const TITLES = [
        'products' => [1, '#__cbx_products', 'product'],
        'pages' => [3, '#__cbx_pages', 'page'],
        'questions' => [4, '#__cbx_questions', 'question'],
        'answers' => [5, '#__cbx_answers', 'answer'],
        'lists' => [20, '#__cbx_lists', 'list'],
    ];

    public function __construct(protected Database $database)
    {
    }

    /**
     * @param list<int>                                                                          $keys
     * @param array<int, list<array{model: string, id: int, title: string, translated: string}>> $chains getChains()
     * @return array<int, string> Record id => `Answers, Description of "Oak" - question "Top", product "Workbench"`
     */
    public function describe(TranslatableField $field, array $keys, array $chains): array
    {
        $what = \ucfirst($field->model) . ', ' . $field->label;
        $hint = ($field->hint === '') ? '' : ' (' . $field->hint . ')';
        $places = [];

        foreach ($keys as $key) {
            $own = '';
            $above = [];

            foreach ($chains[$key] ?? [] as $place) {
                if ($place['title'] === '') {
                    continue;
                }

                if ($place['model'] === $field->model) {
                    $own = ($field->type === static::TITLES[$place['model']][0]) ? '' : ' of "' . $place['title'] . '"';
                } elseif ($place['model'] !== 'pages' || $field->model === 'questions') {
                    // An answer's page says nothing its question does not
                    $above[] = static::TITLES[$place['model']][2] . ' "' . $place['title'] . '"' . (($place['translated'] === '') ? '' : ' (translated as "' . $place['translated'] . '")');
                }
            }

            $places[$key] = $what . $own . $hint . (($above === []) ? '' : ' - ' . \implode(', ', $above));
        }

        return $places;
    }

    /**
     * What a record is and belongs to, from the record itself up to its product.
     *
     * @param list<int> $keys
     * @return array<int, list<array{model: string, id: int, title: string, translated: string}>> By record id
     */
    public function getChains(TranslatableField $field, array $keys, string $from, string $to): array
    {
        /** @var array<int, list<array{model: string, id: int, title: string, translated: string}>> $chains */
        $chains = \array_fill_keys($keys, []);
        /** @var array<int, int> $current Record id => id of the ancestor the loop is at */
        $current = \array_combine($keys, $keys);
        $model = $field->model;
        $table = $field->table;

        while ($current !== []) {
            if (isset(static::TITLES[$model])) {
                $titles = $this->getTitles(static::TITLES[$model][0], \array_values(\array_unique($current)), $from, $to);

                foreach ($current as $key => $id) {
                    $chains[$key][] = ['model' => $model, 'id' => $id, 'title' => $titles[$id][0] ?? '', 'translated' => $titles[$id][1] ?? ''];
                }
            }

            if (!isset(static::PARENTS[$model])) {
                break;
            }

            [$column, $parent] = static::PARENTS[$model];
            $parents = $this->getParents($table, $column, \array_values(\array_unique($current)));
            $current = \array_filter(\array_map(static fn (int $id): int => $parents[$id] ?? 0, $current));
            $model = $parent;
            $table = static::TITLES[$parent][1];
        }

        return $chains;
    }

    /**
     * The records of a field that belong to a product, or to one page of it.
     *
     * @param int $pageId 0 for the whole product. With a page, what belongs to the product itself is there too
     * @return list<int>|null Null for a field whose records belong to no product
     */
    public function getKeysOfProduct(TranslatableField $field, int $productId, int $pageId = 0): ?array
    {
        $path = [];

        for ($model = $field->model; isset(static::PARENTS[$model]); $model = static::PARENTS[$model][1]) {
            $path[] = $model;
        }

        if ($model !== 'products') {
            return null;
        }

        $ids = [$productId];

        foreach (\array_reverse($path) as $model) {
            $table = ($model === $field->model) ? $field->table : static::TITLES[$model][1];
            $ids = \array_map('intval', $this->database->getColumn(
                'SELECT `id` FROM `' . \str_replace('`', '', $table) . '` WHERE ' . $this->database->quoteName(static::PARENTS[$model][0]) . ' IN (:ids) ORDER BY `id`',
                ['ids' => $ids]
            ));

            if ($model === 'pages' && $pageId !== 0) {
                $ids = \array_values(\array_intersect($ids, [$pageId]));
            }

            if ($ids === []) {
                return [];
            }
        }

        return $ids;
    }

    /**
     * The same for a record in a form: its title is what the form says, and one that is not saved yet stands where its
     * parent stands.
     *
     * @param int                $key     0 for a record that is not saved yet
     * @param string             $title   Its title in the form
     * @param array<string, int> $parents Column => id, for a record that is not saved yet
     * @return list<array{model: string, id: int, title: string, translated: string}>
     */
    public function getChainOnForm(TranslatableField $field, int $key, string $title, array $parents, string $from, string $to): array
    {
        $chain = ($key > 0) ? ($this->getChains($field, [$key], $from, $to)[$key] ?? []) : [];

        if ($key <= 0 && isset(static::PARENTS[$field->model])) {
            [$column, $parent] = static::PARENTS[$field->model];
            $parentId = $parents[$column] ?? 0;
            [$type, $table] = static::TITLES[$parent];
            $asField = new TranslatableField($type, $parent, $table, 'id', 'title', '', '', '');
            $chain = ($parentId > 0) ? ($this->getChains($asField, [$parentId], $from, $to)[$parentId] ?? []) : [];
        }

        if ($title === '' || !isset(static::TITLES[$field->model])) {
            return $chain;
        }

        $chain = \array_values(\array_filter($chain, static fn (array $place): bool => $place['model'] !== $field->model));

        return [['model' => $field->model, 'id' => $key, 'title' => $title, 'translated' => ''], ...$chain];
    }

    /**
     * @param list<int> $ids
     * @return array<int, array{0: string, 1: string}> Id => the title and its translation, '' for none
     */
    protected function getTitles(int $type, array $ids, string $from, string $to): array
    {
        $titles = [];

        foreach ($this->database->getRows('SELECT `key`, `language_tag`, `text` FROM `#__cbx_strings` WHERE `type` = :type AND `key` IN (:ids) AND `language_tag` IN (:tags)', ['type' => $type, 'ids' => $ids, 'tags' => [$from, $to]]) as $row) {
            $titles[(int) $row['key']] ??= ['', ''];
            $titles[(int) $row['key']][($row['language_tag'] === $from) ? 0 : 1] = (string) $row['text'];
        }

        return $titles;
    }

    /**
     * @param list<int> $ids
     * @return array<int, int> Id => the parent's id
     */
    protected function getParents(string $table, string $column, array $ids): array
    {
        $parents = [];

        foreach ($this->database->getRows('SELECT `id`, ' . $this->database->quoteName($column) . ' AS parent FROM `' . \str_replace('`', '', $table) . '` WHERE `id` IN (:ids)', ['ids' => $ids]) as $row) {
            $parents[(int) $row['id']] = (int) $row['parent'];
        }

        return $parents;
    }
}
