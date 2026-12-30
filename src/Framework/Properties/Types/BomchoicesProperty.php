<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxProductTransferHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Materials\MaterialGrid;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_filter;
use function array_map;
use function array_values;
use function defined;
use function in_array;
use function is_array;
use function is_scalar;

defined('CB_VALID_ENTRY') or die();

/**
 * The grid of a "chosen by answer" materials row: which part each answer - or each pair of answers
 * of two questions - means.
 *
 * Lives in #__cbx_bom_item_choices, one cell per (row answer, column answer), keyed by ANSWER
 * IDS like the calculation matrices' data. A cell whose part is NULL says "this combination needs no
 * part" - on purpose, and different from a missing cell, which says "nobody decided yet": the
 * resolver reports the second as a problem and the materials check lists it as a gap.
 *
 * The value travels as a list of cells everywhere - on the record, over the API, in a transfer
 * package - as {row_answer_id, column_answer_id, part_id}; the admin form posts it as
 * choices[<row answer id>][<column answer id>]. Absent from a request means "no instruction" and
 * leaves the stored cells alone, like a multiselect; a submitted-but-empty grid clears them.
 *
 * The answers point INTO a product package and the parts OUT of it, so a transfer re-aims the two
 * halves at different times: the parts at pass one, from what validation resolved by part number
 * (@see applyResolvedTransferReferences), the answers at pass two, once the imported answers have
 * ids (@see remapTransferReferences). A product copy re-aims the answers in
 * ConfigboxModelBomItems::copyRulesAndCalculations(), where the copy's id map is complete.
 *
 * Property definition keys: none beyond the usual - the table and the axis property names are fixed.
 */
#[LegacyName('KenedoPropertyBomchoices')]
class BomchoicesProperty extends KenedoProperty
{
    /**
     * @deprecated The table is MaterialGrid's own business
     */
    public const TABLE = '#__cbx_bom_item_choices';

    /**
     * The value in a form select that means "this combination needs no part".
     */
    public const NO_PART = MaterialGrid::NO_PART;

    /**
     * @param string $selectAliasPrefix
     * @param string $selectAliasOverride
     * @return string[]
     */
    public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '')
    {
        return [];
    }

    /**
     * @param object $data
     * @return string[]
     */
    public function getDataKeysForBaseTable($data)
    {
        return [];
    }

    /**
     * Appears on records but is not a column of the model's own table.
     *
     * @return string
     */
    public function getStorageKind()
    {
        return 'derived';
    }

    /**
     * One cell per answer, or per pair of answers: what the record carries, what a write replaces.
     * @return array<string, mixed>
     */
    public function getApiValueSchema()
    {
        return [
            'type' => 'array',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'row_answer_id' => ['type' => 'integer', 'description' => 'An answer of the row question (`row_question_id`).'],
                    'column_answer_id' => ['type' => 'integer', 'description' => 'An answer of the column question (`column_question_id`), or 0 when the row has none.'],
                    'part_id' => ['type' => ['integer', 'null'], 'description' => 'The part this combination needs, or null for "no part needed". A combination with no cell at all is undecided.'],
                ],
                'required' => ['row_answer_id', 'column_answer_id', 'part_id'],
                'additionalProperties' => false,
            ],
        ];
    }

    /**
     * @return string[]
     */
    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets() . '/css/bom.css'];
    }

    /**
     * @param object $data
     * @return void
     */
    public function appendDataForGetRecord(&$data)
    {
        $data->{$this->propertyName} ??= static::getCells($this->readRowId($data));

        parent::appendDataForGetRecord($data);
    }

    /**
     * @param object $record
     * @return array<array-key, mixed> The cells: the value is no text
     */
    public function getOutputValueFromRecordData($record) // @phpstan-ignore method.childReturnType
    {
        return $this->readCells($record) ?? [];
    }

    /**
     * From the admin form: choices[<row answer id>][<column answer id>] = '' | 'none' | <part id>.
     * From the API: a list of {row_answer_id, column_answer_id, part_id}. Absent: no instruction.
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $sent = KRequest::getVar($this->propertyName, null, 'METHOD', 'raw');

        if ($sent !== null) {
            $data->{$this->propertyName} = is_array($sent) ? $this->getGrid()->read($sent) : [];
        }
    }

    /**
     * Every cell names an answer of the row's axis question(s) and a part the catalogue has.
     *
     * @param object $data
     * @return bool
     * @throws KenedoValidationException
     */
    public function check($data)
    {
        $cells = $this->readCells($data) ?? [];

        if ($cells === []) {
            return true;
        }

        $cells = array_map(fn (mixed $cell): array => $this->getGrid()->toCell((array) $cell), $cells);
        $columnQuestionId = $this->readId($data, 'column_question_id');

        $rowAnswers = static::getAnswerIdsOfQuestion($this->readId($data, 'row_question_id'));
        $columnAnswers = ($columnQuestionId === 0) ? [0] : static::getAnswerIdsOfQuestion($columnQuestionId);

        foreach ($cells as $cell) {
            if (!in_array($cell['row_answer_id'], $rowAnswers, true)) {
                throw KenedoValidationException::forProperty($this, KText::sprintf('The grid names answer %s, which is not an answer of the row question.', $cell['row_answer_id']));
            }

            if (!in_array($cell['column_answer_id'], $columnAnswers, true)) {
                throw KenedoValidationException::forProperty($this, ($columnQuestionId === 0)
                    ? KText::_('The grid has column cells, but the row has no column question.')
                    : KText::sprintf('The grid names answer %s, which is not an answer of the column question.', $cell['column_answer_id']));
            }
        }

        $unknownPart = $this->getGrid()->findUnknownPart($cells);

        if ($unknownPart !== null) {
            throw KenedoValidationException::forProperty($this, KText::sprintf('The grid names part ID %s, which the catalogue does not have.', $unknownPart));
        }

        return true;
    }

    /**
     * Replaces the stored cells with the submitted ones. Runs inside the model's transaction, after
     * the base row exists.
     *
     * @param object $data
     * @return bool
     */
    public function store(&$data)
    {
        $cells = $this->readCells($data);

        if ($cells !== null) {
            static::writeCells($this->readRowId($data), $cells);
            unset($data->{$this->propertyName});
        }

        return true;
    }

    /**
     * A product copy: the cells travel verbatim; the answers they name are re-aimed by the row
     * model once the copy's id map is complete.
     *
     * @param object $data
     * @param int $newId
     * @param int $oldId
     * @return bool
     */
    public function copy($data, $newId, $oldId)
    {
        static::writeCells($newId, static::getCells($oldId));

        return true;
    }

    /**
     * @param int $id
     * @param string $tableName
     * @return bool
     */
    public function delete($id, $tableName)
    {
        $this->getGrid()->delete((int) $id);

        return true;
    }

    /**
     * For a product transfer: the parts the cells name are references OUT of the package, matched
     * on the target by part number. The answers point INTO it and are not references here - the
     * package owns them, and pass two re-aims them.
     *
     * @param object $record
     * @return array<string, mixed>|null
     */
    public function getExportReference($record)
    {
        $cells = array_map(fn (mixed $cell): array => $this->getGrid()->toCell((array) $cell), $this->readCells($record) ?? []);
        $partIds = array_values(array_filter($this->getGrid()->getPartIds($cells)));

        if ($partIds === []) {
            return null;
        }

        return [
            'model' => 'ConfigboxModelParts',
            'modelMethod' => 'getRecords',
            'isMulti' => true,
            'ownsValue' => true,
            'ids' => $partIds,
            'id' => null,
            'keyField' => 'id',
            'displayKey' => 'part_number',
            'displayValue' => null,
            'isPseudo' => false,
            'required' => false,
        ];
    }

    /**
     * Pass one of an import: the parts, from what validation resolved by part number. A part the
     * target does not have takes its cell out - an undecided cell is reported by the check, a wrong
     * part would not be.
     *
     * @param object $data
     * @param array<string, mixed> $reference
     * @param array<int|string, mixed> $resolvedById
     * @return void
     */
    public function applyResolvedTransferReferences($data, array $reference, array $resolvedById)
    {
        $cells = $this->readCells($data);

        if ($cells === null) {
            return;
        }

        $kept = [];

        foreach ($cells as $cell) {
            $cell = $this->getGrid()->toCell((array) $cell);
            $partId = $cell['part_id'] ?? 0;

            if ($partId !== 0) {
                if (!is_scalar($resolvedById[$partId] ?? null)) {
                    ConfigboxProductTransferHelper::logProblem('Product import: a grid cell of a materials row names part #' . $partId . ', which this install does not have. The cell is left undecided.');
                    continue;
                }

                $cell['part_id'] = (int) $resolvedById[$partId];
            }

            $kept[] = $cell;
        }

        $data->{$this->propertyName} = $kept;
    }

    /**
     * Pass two of an import: the answers, now that the imported ones have ids.
     *
     * @param int $newId
     * @param mixed $value
     * @param array<string, array<int, int>> $copyIds
     * @param array<array-key, mixed> $resolvedReferences
     * @return void
     */
    public function remapTransferReferences($newId, $value, array $copyIds, array $resolvedReferences)
    {
        $cells = static::getCells($newId);

        if ($cells === []) {
            return;
        }

        foreach ($cells as &$cell) {
            $cell['row_answer_id'] = (int) KenedoModel::getCopiedId($copyIds, 'answers', $cell['row_answer_id']);
            if ($cell['column_answer_id'] !== 0) {
                $cell['column_answer_id'] = (int) KenedoModel::getCopiedId($copyIds, 'answers', $cell['column_answer_id']);
            }
        }
        unset($cell);

        static::writeCells($newId, $cells);
    }

    /**
     * The stored cells of a row.
     *
     * @param int $rowId
     * @return list<array{row_answer_id: int, column_answer_id: int, part_id: int|null}> In row-answer, column-answer order
     */
    public static function getCells($rowId)
    {
        return ((int) $rowId === 0) ? [] : Cbx::get(MaterialGrid::class)->getCells((int) $rowId);
    }

    /**
     * @param int $rowId
     * @param array<array-key, mixed> $cells
     * @return void
     */
    public static function writeCells($rowId, array $cells)
    {
        Cbx::get(MaterialGrid::class)->replace((int) $rowId, $cells);
    }

    /**
     * @param int $questionId
     * @return int[]
     */
    public static function getAnswerIdsOfQuestion($questionId)
    {
        return Cbx::get(MaterialGrid::class)->getAnswerIds((int) $questionId);
    }

    /**
     * The answers of a question as id => name, in ordering - for the grid's axes.
     *
     * @param int $questionId
     * @return string[]
     */
    public static function getAnswerNamesOfQuestion($questionId)
    {
        return Cbx::get(MaterialGrid::class)->getAnswerNames((int) $questionId);
    }

    protected function getGrid(): MaterialGrid
    {
        return Cbx::get(MaterialGrid::class);
    }

    /**
     * @return array<array-key, mixed>|null null where the record says nothing about its cells
     */
    protected function readCells(object $data): ?array
    {
        $cells = $data->{$this->propertyName} ?? null;

        return is_array($cells) ? $cells : null;
    }

    protected function readRowId(object $data): int
    {
        return $this->readId($data, (string) $this->model->getTableKey());
    }

    protected function readId(object $data, string $name): int
    {
        $id = $data->$name ?? 0;

        return is_scalar($id) ? (int) $id : 0;
    }
}
