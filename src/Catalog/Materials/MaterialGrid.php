<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Materials;

use CbSettings;
use KText;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Which part a row of the materials list needs, by the answers of one question or of two: the cells of its grid.
 *
 * A cell with a part ID needs that part, one with null needs none, and a pair of answers without a cell is undecided.
 *
 * @phpstan-type Cell array{row_answer_id: int, column_answer_id: int, part_id: int|null}
 */
class MaterialGrid
{
    /** What the form's select says for "this combination needs no part" */
    public const NO_PART = 'none';

    protected const TABLE = '#__cbx_bom_item_choices';

    /** The texts of type 5 are the names of answers */
    protected const ANSWER_NAMES = 5;

    protected const ROWS_PER_INSERT = 500;

    public function __construct(protected Database $database)
    {
    }

    /**
     * @return list<Cell> By row answer, then by column answer
     */
    public function getCells(int $rowId): array
    {
        $rows = $this->database->getRows(
            'SELECT `y` AS `row_answer_id`, `x` AS `column_answer_id`, `part_id` FROM `' . static::TABLE . '` WHERE `bom_item_id` = :row ORDER BY `y`, `x`',
            ['row' => $rowId]
        );

        return \array_values(\array_map($this->toCell(...), $rows));
    }

    /**
     * Puts these cells in place of the stored ones. Of two cells for the same answers the first one counts.
     *
     * @param array<array-key, mixed> $cells
     */
    public function replace(int $rowId, array $cells): void
    {
        $this->delete($rowId);

        $values = [];
        foreach ($cells as $cell) {
            $cell = $this->toCell((array) $cell);
            $values[$cell['row_answer_id'] . '|' . $cell['column_answer_id']] ??= \sprintf('(%d, %d, %d, %s)', $rowId, $cell['row_answer_id'], $cell['column_answer_id'], $cell['part_id'] ?? 'NULL');
        }

        foreach (\array_chunk($values, static::ROWS_PER_INSERT) as $some) {
            $this->database->run('INSERT INTO `' . static::TABLE . '` (`bom_item_id`, `y`, `x`, `part_id`) VALUES ' . \implode(', ', $some));
        }
    }

    public function delete(int $rowId): void
    {
        $this->database->run('DELETE FROM `' . static::TABLE . '` WHERE `bom_item_id` = :row', ['row' => $rowId]);
    }

    /**
     * Reads what a form or a program sends: the form's grid, [row answer][column answer] = '' | 'none' | part ID, or the
     * API's list of cells. An undecided cell of the form is left out.
     *
     * @param array<array-key, mixed> $sent
     *
     * @return list<Cell>
     */
    public function read(array $sent): array
    {
        if ($this->isListOfCells($sent)) {
            return \array_values(\array_map(fn (mixed $cell): array => $this->toCell((array) $cell), $sent));
        }

        $cells = [];
        foreach ($sent as $rowAnswerId => $columns) {
            foreach (\is_array($columns) ? $columns : [] as $columnAnswerId => $value) {
                $value = \is_scalar($value) ? \trim((string) $value) : '';
                if ($value !== '') {
                    $cells[] = [
                        'row_answer_id' => (int) $rowAnswerId,
                        'column_answer_id' => (int) $columnAnswerId,
                        'part_id' => ($value === static::NO_PART) ? null : (int) $value,
                    ];
                }
            }
        }

        return $cells;
    }

    /**
     * @param array<array-key, mixed> $cell
     *
     * @return Cell
     */
    public function toCell(array $cell): array
    {
        $partId = $cell['part_id'] ?? '';

        return [
            'row_answer_id' => $this->toId($cell['row_answer_id'] ?? 0),
            'column_answer_id' => $this->toId($cell['column_answer_id'] ?? 0),
            'part_id' => ($partId === '') ? null : $this->toId($partId),
        ];
    }

    /**
     * The first part in the cells that the catalogue does not have.
     *
     * @param array<array-key, Cell> $cells
     */
    public function findUnknownPart(array $cells): ?int
    {
        $partIds = $this->getPartIds($cells);

        if ($partIds === []) {
            return null;
        }

        $known = \array_map(\intval(...), $this->database->getColumn('SELECT `id` FROM `#__cbx_bom_parts` WHERE `id` IN (:ids)', ['ids' => $partIds]));

        return \array_values(\array_diff($partIds, $known))[0] ?? null;
    }

    /**
     * The parts the cells name, each once.
     *
     * @param array<array-key, Cell> $cells
     *
     * @return list<int>
     */
    public function getPartIds(array $cells): array
    {
        return \array_values(\array_unique(\array_filter(\array_column($cells, 'part_id'), static fn (?int $id): bool => $id !== null)));
    }

    /**
     * @return list<int> In the order of the answers; none for question 0
     */
    public function getAnswerIds(int $questionId): array
    {
        if ($questionId === 0) {
            return [];
        }

        $ids = $this->database->getColumn('SELECT `id` FROM `#__cbx_answers` WHERE `question_id` = :question ORDER BY `ordering`, `id`', ['question' => $questionId]);

        return \array_values(\array_map(\intval(...), $ids));
    }

    /**
     * The answers of a question as the back office names them, for the two sides of the grid.
     *
     * @return array<int, string> Answer ID => name, in the order of the answers; none for question 0
     */
    public function getAnswerNames(int $questionId): array
    {
        if ($questionId === 0) {
            return [];
        }

        $rows = $this->usesInternalNames()
            ? $this->database->getRows('SELECT `id`, `internal_name` AS `title` FROM `#__cbx_answers` WHERE `question_id` = :question ORDER BY `ordering`, `id`', ['question' => $questionId])
            : $this->database->getRows(
                "SELECT `answer`.`id`, COALESCE(NULLIF(`name`.`text`, ''), `answer`.`internal_name`) AS `title`
                FROM `#__cbx_answers` AS `answer`
                LEFT JOIN `#__cbx_strings` AS `name` ON `name`.`key` = `answer`.`id` AND `name`.`type` = :type AND `name`.`language_tag` = :language
                WHERE `answer`.`question_id` = :question
                ORDER BY `answer`.`ordering`, `answer`.`id`",
                ['type' => static::ANSWER_NAMES, 'language' => KText::getLanguageTag(), 'question' => $questionId]
            );

        $names = [];
        foreach ($rows as $row) {
            $names[(int) $row['id']] = (string) $row['title'];
        }

        return $names;
    }

    protected function usesInternalNames(): bool
    {
        return (bool) CbSettings::getInstance()->get('use_internal_answer_names');
    }

    /**
     * An empty list says "no cells", as an empty grid does.
     *
     * @param array<array-key, mixed> $sent
     */
    protected function isListOfCells(array $sent): bool
    {
        return \array_is_list($sent) && ($sent === [] || \array_key_exists('row_answer_id', (array) $sent[0]));
    }

    protected function toId(mixed $value): int
    {
        return \is_scalar($value) ? (int) $value : 0;
    }
}
