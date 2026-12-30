<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Models;

use CbSettings;
use ConfigboxModelCalcMatrices;
use ConfigboxModelCalculations;
use ConfigboxModelPages;
use ConfigboxModelQuestions;
use ConfigboxRecordCalculationMatrix;
use ConfigboxRulesHelper;
use ConfigboxWriteCalculationMatrix;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Configurator\Views\Admin\CalcMatrixView as ConfigboxViewAdmincalcmatrix;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Types\JoinProperty as KenedoPropertyJoin;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function count;
use function floatval;
use function gettype;
use function implode;
use function in_array;
use function intval;
use function is_array;
use function is_float;
use function is_int;
use function is_numeric;
use function is_readable;
use function is_scalar;
use function is_string;
use function json_decode;
use function simplexml_load_file;
use function sprintf;
use function trim;

/**
 * @method ConfigboxRecordCalculationMatrix|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordCalculationMatrix[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteCalculationMatrix getDataFromRequest()
 */
#[LegacyName('ConfigboxModelCalcMatrices')]
class CalcMatricesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'calcmatrices';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'calculation-matrix';
    }

    /**
     * Read only, over the API - as over MCP. The row is keyed by its calculation's id, which a create
     * cannot take, and a row-level write can validate the row but not the matrix as a whole (axes
     * against cells). The whole matrix - axes, settings and cells - is written with the calculation's
     * `body` field (ConfigboxCalculationAuthoringHelper). Until 3.8.160 create and update were
     * offered and both answered 500.
     *
     * @return string[]
     */
    public function getApiOperations()
    {
        return ['list', 'read'];
    }

    public function getTableName()
    {
        return '#__cbx_calculation_matrices';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'type' => 'id',
            'default' => 0,
            'label' => KText::_('ID'),
            'canSortBy' => true,
            'positionList' => 1,
            'positionForm' => 10,
        ];

        $propDefs['column_question_id'] = [
            'name' => 'column_question_id', 'nullable' => true,
            'label' => KText::_('Question for columns'),
            'type' => 'join',

            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Select Question'),
            'modelClass' => 'ConfigboxModelQuestions',
            'modelMethod' => 'getRecords',

            'required' => 0,

            'positionForm' => 20,
            'apiTitle' => 'Column question',
            'apiDescription' => 'Question supplying the column key, on a two-dimensional matrix. Leave empty for a one-dimensional lookup.',
        ];

        $propDefs['row_question_id'] = [
            'name' => 'row_question_id', 'nullable' => true,
            'label' => KText::_('Question for rows'),
            'type' => 'join',

            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Select Question'),
            'modelClass' => 'ConfigboxModelQuestions',
            'modelMethod' => 'getRecords',

            'required' => 0,

            'positionForm' => 30,
            'apiTitle' => 'Row question',
            'apiDescription' => 'Question supplying the row key. With answers, the row matches an answer id; without, the row is an interval matched against the customer\'s input.',
        ];

        // The three question dropdowns list this product's questions only, by page and in the product's
        // own order, with the ones that cannot do the job shown but unpickable.
        $propDefs['column_question_id']['formChoices'] = ['ConfigboxModelCalcMatrices', 'getQuestionFormChoices'];
        $propDefs['row_question_id']['formChoices'] = ['ConfigboxModelCalcMatrices', 'getQuestionFormChoices'];

        $goInternal = CbSettings::getInstance()->get('use_internal_question_names');
        if ($goInternal) {
            $propDefs['column_question_id']['propNameDisplay'] = 'internal_name';
            $propDefs['row_question_id']['propNameDisplay'] = 'internal_name';
        }

        $propDefs['column_calc_id'] = [
            'name' => 'column_calc_id', 'nullable' => true,
            'label' => KText::_('Calculation for columns'),
            'type' => 'join',

            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('No Calculation'),

            'modelClass' => 'ConfigboxModelCalculations',
            'modelMethod' => 'getRecords',
            'positionForm' => 40,

            'apiTitle' => 'Column calculation',
            'apiDescription' => 'Calculation supplying the column key instead of a question.',
        ];

        $propDefs['row_calc_id'] = [
            'name' => 'row_calc_id', 'nullable' => true,
            'label' => KText::_('Calculation for rows'),
            'type' => 'join',

            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('No Calculation'),

            'modelClass' => 'ConfigboxModelCalculations',
            'modelMethod' => 'getRecords',
            'positionForm' => 50,

            'apiTitle' => 'Row calculation',
            'apiDescription' => 'Calculation supplying the row key instead of a question, when the axis is derived rather than chosen.',
        ];

        $propDefs['row_type'] = [
            'name' => 'row_type',
            'label' => 'Row parameter type',
            'type' => 'string',
            'default' => 'none',
            'positionForm' => 60,
            'apiTitle' => 'Row axis type',
            'apiDescription' => 'What the rows are keyed by: the answers of a question, or a numeric interval read from one.',
        ];

        $propDefs['column_type'] = [
            'name' => 'column_type',
            'label' => 'Column parameter type',
            'type' => 'string',
            'default' => 'none',
            'positionForm' => 70,
            'apiTitle' => 'Column axis type',
            'apiDescription' => 'What the columns are keyed by: the answers of a question, or a numeric interval read from one.',
        ];

        $propDefs['advanced_start'] = [
            'name' => 'advanced_start',
            'type' => 'groupstart',
            'toggle' => true,
            'defaultState' => 'closed',
            'title' => KText::_('Advanced Settings'),
            'positionForm' => 80,
        ];

        $propDefs['lookup_value'] = [
            'name' => 'lookup_value', 'nullable' => true,
            'label' => KText::_('Lookup Value'),
            'type' => 'dropdown',
            'choices' => [0 => KText::_('Exact Value'),1 => KText::_('Next higher value'), 2 => KText::_('Next lower value')],
            'default' => 1,
            'tooltip' => KText::_('This setting is used when a value lies between two rows or columns. With Next higher value, an customer entry of 20 will make the table look for the exact value in a column or row, if not found it looks up the next higher value - e.g. 30. The setting Round Values is ignored unless you use exact value.'),
            'positionForm' => 90,
            'apiTitle' => 'Interval matching',
            'apiDescription' => 'How a value falling between two rows is resolved - to the row above or below. Only applies to interval axes.',
        ];

        $propDefs['round'] = [
            'name' => 'round', 'nullable' => true, 'dataType' => 'int unsigned', 'signed' => false, 'numberType' => 'integer',
            'label' => KText::_('Round Values to'),
            'type' => 'number',
            'default' => 1,
            'required' => 0,
            'tooltip' => KText::_('This setting rounds the customer values up. Use 1 for rounding to integers, 10 for rounding to full tens and so forth.'),
            'positionForm' => 100,
            'apiTitle' => 'Rounding step',
            'apiDescription' => 'Rounds the customer\'s input up to the nearest step before the lookup. 1 rounds to whole units.',
        ];

        $propDefs['multiplicator'] = [
            'name' => 'multiplicator', 'dataType' => 'decimal(20,5)',
            'label' => KText::_('Multiplicator'),
            'type' => 'number',
            'default' => 1,
            'tooltip' => KText::_('The output of the calculation model will be multiplied by this value. With this feature you can enter your supplier prices and automaticly add your margin. Please use no separator for thousands.'),
            'positionForm' => 110,
            'apiTitle' => 'Multiplier',
            'apiDescription' => 'Fixed factor applied to the value looked up in the matrix.',
        ];

        $propDefs['multiquestionid'] = [
            'name' => 'multiquestionid', 'nullable' => true,
            'label' => KText::_('Question Selection Multiplier'),
            'tooltip' => KText::_('TOOLTIP_QUESTION_SELECTION_MULTIPLIER'),
            'type' => 'join',

            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('No multiplier'),
            'groupby' => 'joinedby_page_id_to_pages_product_id_display_value',
            'formChoices' => ['ConfigboxModelCalcMatrices', 'getQuestionFormChoices'],

            'modelClass' => 'ConfigboxModelQuestions',
            'modelMethod' => 'getRecords',

            'required' => 0,

            'positionForm' => 120,
            'apiTitle' => 'Quantity question',
            'apiDescription' => 'Question whose value multiplies the looked-up result, for matrices priced per unit.',
        ];

        $propDefs['calcmodel_id_multi'] = [
            'name' => 'calcmodel_id_multi', 'nullable' => true,
            'label' => KText::_('Calculated multiplier'),
            'type' => 'join',
            'tooltip' => KText::_('When you set a calculation here, the calculated value will be used as multiplicator.'),

            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('No Calculation'),

            'modelClass' => 'ConfigboxModelCalculations',
            'modelMethod' => 'getRecords',

            'positionForm' => 130,

            'apiTitle' => 'Calculated multiplier',
            'apiDescription' => 'Calculation producing the multiplier, used instead of the fixed `multiplicator` when set.',
        ];

        $propDefs['advanced_end'] = [
            'name' => 'advanced_end',
            'type' => 'groupend',
            'positionForm' => 140,
        ];

        return $propDefs;

    }

    /**
     * Stores the cells the admin form posts as `matrix` (a JSON list of {x, y, value, ordering}).
     *
     * NOT SENT MEANS LEAVE THEM. Every caller that stores the matrix ROW without the grid - the
     * entity API's PATCH of `calculation-matrix`, a script - used to reach storeMatrixValues() with
     * an empty string: the cells were deleted and then `count(json_decode(''))` threw a TypeError on
     * PHP 8, which the transaction turned into a 500 for every such write. The form always posts the
     * field (an empty grid is `[]`), so "absent" is never a choice somebody made.
     *
     * @param int $id
     * @param bool $wasInsert
     * @return bool
     */
    public function afterStore($id, $wasInsert)
    {

        $posted = KRequest::getVar('matrix', null);

        if ($posted === null || (is_string($posted) && trim($posted) === '')) {
            return true;
        }

        if (is_array($posted)) {
            $cells = $posted;
        } else {
            $cells = json_decode((string) KRequest::getString('matrix'), true);
            if (!is_array($cells)) {
                throw new KenedoValidationException(KText::_('The matrix values could not be read. Please reload the page and try again.'));
            }
        }

        return $this->storeCells($id, $cells);
    }

    public function afterDelete($id)
    {
        $db = KenedoPlatform::getDb();
        $query = 'DELETE FROM `#__cbx_calculation_matrices_data` WHERE `id` = '.intval($id);
        $db->setQuery($query);
        $db->query();
        return true;
    }

    /**
     * Replaces a matrix's cells. The one place cells are written - the admin form (afterStore()) and
     * the calculation authoring vocabulary (ConfigboxCalculationAuthoringHelper, the REST `body` and
     * cbx_set_calculation) both come here.
     *
     * @param int $id The calculation id
     * @param array<array-key, mixed> $cells Each {x, y, value, ordering} as array or object; x is the COLUMN coordinate,
     *   y the ROW one. An empty list clears the grid.
     * @return bool
     * @throws KenedoSystemException
     */
    public function storeCells($id, array $cells)
    {

        // Coordinates and values arrive normalized (a decimal point, no thousands separator) - the grid
        // shows numbers in the admin's notation but converts them before it posts. Anything else is
        // refused rather than cut short: floatval('12,5') would quietly store 12.
        foreach ($cells as $row) {
            $row = (object) $row;
            foreach (['x', 'y', 'value'] as $field) {
                $value = isset($row->$field) ? $row->$field : 0;
                if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric(trim($value)))) {
                    throw new KenedoValidationException(sprintf(KText::_('CALCMATRIX_NOT_NORMALIZED', 'The matrix holds a value that is not a plain number: %s'), is_scalar($value) ? (string) $value : gettype($value)));
                }
            }
        }

        $db = KenedoPlatform::getDb();
        $query = 'DELETE FROM `#__cbx_calculation_matrices_data` WHERE `id` = '.intval($id);
        $db->setQuery($query);
        $db->query();

        if (count($cells) == 0) {
            return true;
        }

        $values = [];

        foreach ($cells as $index => $row) {
            $row = (object) $row;
            $ordering = isset($row->ordering) ? $row->ordering : $index;
            $values[] = '('.intval($id) .', '. floatval($row->x).', '.floatval($row->y).', '.floatval($row->value).', '.intval($ordering).')';
        }

        $query = 'INSERT INTO `#__cbx_calculation_matrices_data` (`id`,`x`,`y`,`value`,`ordering`) VALUES '.implode(', ', $values);
        $db->setQuery($query);
        $success = $db->query();

        if (!$success) {
            throw KenedoSystemException::logged('Could not store calculation matrix data. Database error was: '.$db->getErrorMsg());
        } else {
            return true;
        }

    }

    /**
     * Gets you answer data for a question (array, key as answer id, value title)
     *
     * @param int $id Question ID
     * @param string $languageTag optional, falls back to current user language
     * @return array<int|string, int|float|string|null>
     */
    public function getAnswerDropdownData($id, $languageTag = null)
    {

        if ($languageTag == null) {
            $languageTag = KText::getLanguageTag();
        }

        $db = KenedoPlatform::getDb();

        if (CbSettings::getInstance()->get('use_internal_answer_names')) {
            $query = '
			SELECT `id`, `internal_name` AS title
			FROM `#__cbx_answers`
			WHERE `question_id` = '.intval($id).'
			ORDER BY `ordering`';
            $db->setQuery($query);
            $options = $db->loadResultList('id', 'title');
        } else {
            $query = "
			SELECT answer.id, s.text AS title
			FROM `#__cbx_answers` AS answer
			LEFT JOIN `#__cbx_strings` AS s ON s.key = answer.id AND s.type = 5 AND s.language_tag = '".$db->getEscaped($languageTag)."'
			WHERE answer.question_id = ".intval($id).'
			ORDER BY answer.ordering';
            $db->setQuery($query);
            $options = $db->loadResultList('id', 'title');
        }

        // Put a null option as first in the array
        $dropdownItems = [];
        $dropdownItems['0'] = KText::_('No selection');

        foreach ($options as $key => $value) {
            $dropdownItems[$key] = $value;
        }

        return $dropdownItems;

    }

    /**
     * Copies the matrix of a calculation to the copy of it: its settings, and its cells with the answers of the copied
     * questions on the axes.
     *
     * @param int $sourceCalcId
     * @param int $copyCalcId
     * @param array<array-key, mixed> $copyIds As produced by KenedoModel::recordCopyId
     * @return void
     */
    public function copyAcrossProducts($sourceCalcId, $copyCalcId, $copyIds)
    {
        $db = KenedoPlatform::getDb();
        $query = 'SELECT * FROM #__cbx_calculation_matrices WHERE `id` = '.$sourceCalcId;
        $db->setQuery($query);
        $matrixData = $db->loadObject();

        if ($matrixData === null) {
            return;
        }

        $matrixData->id = $copyCalcId;

        $calcModel = KenedoModel::getModel(ConfigboxModelCalculations::class);

        // An axis question outside the copy resolves to itself rather than to NULL - these are foreign
        // keys into #__cbx_questions, and NULL here silently unhooks the matrix from its axis.
        // @see KenedoModel::getCopiedId
        foreach (['column_question_id', 'row_question_id', 'multiquestionid'] as $questionKey) {
            if ($matrixData->{$questionKey} != null) {
                $matrixData->{$questionKey} = KenedoModel::getCopiedId($copyIds, 'questions', $matrixData->{$questionKey});
            }
        }

        if ($matrixData->column_calc_id != null) {
            $matrixData->column_calc_id = $calcModel->copyAcrossProducts((int) $matrixData->column_calc_id, $copyIds);
        }

        if ($matrixData->row_calc_id != null) {
            $matrixData->row_calc_id = $calcModel->copyAcrossProducts((int) $matrixData->row_calc_id, $copyIds);
        }

        if ($matrixData->calcmodel_id_multi != null) {
            $matrixData->calcmodel_id_multi = $calcModel->copyAcrossProducts((int) $matrixData->calcmodel_id_multi, $copyIds);
        }

        $db->insertObject($this->getTableName(), $matrixData, $this->getTableKey());

        $query = 'SELECT * FROM `#__cbx_calculation_matrices_data` WHERE `id` = '.$sourceCalcId;
        $db->setQuery($query);
        $matrixValueRows = $db->loadAssocList();

        foreach ($matrixValueRows as &$matrixValueRow) {

            $matrixValueRow['id'] = $copyCalcId;

            // The axis coordinates are answer IDs when the axis is an answer-bearing question, and plain
            // values otherwise. Only the former get remapped, and an answer outside the copy keeps its
            // own ID rather than becoming NULL. @see KenedoModel::getCopiedId
            if ($matrixValueRow['y'] != 0 && $matrixData->row_type == 'question' && $this->questionHasAnswers($matrixData->row_question_id)) {
                $matrixValueRow['y'] = KenedoModel::getCopiedId($copyIds, 'answers', $matrixValueRow['y']);
            }

            if ($matrixValueRow['x'] != 0 && $matrixData->column_type == 'question' && $this->questionHasAnswers($matrixData->column_question_id)) {
                $matrixValueRow['x'] = KenedoModel::getCopiedId($copyIds, 'answers', $matrixValueRow['x']);
            }

        }

        foreach ($matrixValueRows as $row) {
            $object = (object)$row;
            $db->insertObject('#__cbx_calculation_matrices_data', $object, 'id');
        }

    }

    /**
     * Question types whose customer selection IS an answer id, so an axis built on them has answer ids as
     * its coordinates. This is the same set that gets the 'Predefined Answers' group in the question form
     * (see ConfigboxModelQuestions::getPropertyDefinitions), because "takes predefined answers" and
     * "the selection is an answer id" are the same statement.
     *
     * @return string[]
     */
    public function getAnswerAxisQuestionTypes()
    {
        return ['checkbox', 'radiobuttons', 'dropdown', 'images'];
    }

    /**
     * Question types whose customer entry is a NUMBER, so an axis built on them has that number as its
     * coordinates and the interval settings (lookup value, rounding) are meaningful.
     *
     * Deliberately short. A type only belongs here if what the customer enters is a quantity the engine can
     * compare numerically - a date or a wall of text is not one, no matter that it is 'an entry'.
     *
     * 'ralcolorpicker' qualifies because a RAL code IS a number (1000 … 9023) and the selection stores
     * exactly that number, so an axis of RAL codes looks up like any other numeric axis. That only became
     * true with update script 3.6.4 - before it the selection was the string "RAL 1000", which the engine
     * read as 0.
     *
     * @return string[]
     */
    public function getValueAxisQuestionTypes()
    {
        return ['textbox', 'slider', 'ralcolorpicker'];
    }

    /**
     * How an axis built on this question type behaves, or '' when the type cannot carry an axis at all.
     *
     * Custom question types take predefined answers (that is how ConfigboxModelQuestions treats them),
     * so they default to 'answers'. A custom type that is unsuitable - or that takes a number rather than an
     * answer - says so in its view's metadata.xml:
     *
     *   <metadata><view hidden="true" calc-matrix-axis="none" /></metadata>
     *
     * with 'none', 'answers' or 'value'. Absent attribute means 'answers'.
     *
     * @param string $questionType
     * @return string 'answers', 'value' or '' when unsuitable
     */
    public function getAxisKindOfQuestionType($questionType)
    {

        if (in_array($questionType, $this->getAnswerAxisQuestionTypes())) {
            return 'answers';
        }

        if (in_array($questionType, $this->getValueAxisQuestionTypes())) {
            return 'value';
        }

        $questionModel = KenedoModel::getModel(ConfigboxModelQuestions::class);
        $customTypes = $questionModel->getCustomQuestionTypes();

        if (isset($customTypes[$questionType])) {
            $declared = $this->getDeclaredAxisKindOfCustomType($questionType);
            return ($declared === 'none') ? '' : $declared;
        }

        return '';

    }

    /**
     * By question type
     *
     * @var array<string, string>
     */
    protected static $memoDeclaredAxisKind = [];

    /**
     * Reads the calc-matrix-axis attribute out of a custom question type's view metadata. Defaults to
     * 'answers' when there is no metadata file or no attribute, so a custom type keeps working as before.
     *
     * @param string $questionType
     * @return string 'none', 'answers' or 'value'
     */
    protected function getDeclaredAxisKindOfCustomType($questionType)
    {

        if (isset(self::$memoDeclaredAxisKind[$questionType])) {
            return self::$memoDeclaredAxisKind[$questionType];
        }

        $kind = 'answers';

        $path = KenedoPlatform::p()->getDirCustomization().'/views/question_'.$questionType.'/metadata.xml';

        if (is_readable($path)) {

            $xml = @simplexml_load_file($path);

            if ($xml !== false && isset($xml->view)) {
                $declared = (string)$xml->view['calc-matrix-axis'];
                if (in_array($declared, ['none', 'answers', 'value'])) {
                    $kind = $declared;
                }
            }

        }

        self::$memoDeclaredAxisKind[$questionType] = $kind;

        return $kind;

    }

    /**
     * How an axis built on this question actually behaves right now, or '' when the question cannot carry
     * an axis. Unlike getAxisKindOfQuestionType this looks at the stored answers as well, because an
     * answer-taking question with no answers yet has nothing to put on the axis.
     *
     * @param int $questionId
     * @return string 'answers', 'value' or '' when unsuitable
     */
    public function getAxisKindOfQuestion($questionId)
    {

        $questionType = $this->getQuestionType($questionId);

        if ($questionType === '') {
            return '';
        }

        $kind = $this->getAxisKindOfQuestionType($questionType);

        if ($kind === 'answers' && $this->questionHasAnswers($questionId) == false) {
            return '';
        }

        return $kind;

    }

    /**
     * A short, localized reason why the question cannot carry an axis, for the picker's tooltip and for
     * validation messages. Empty string when the question is fine.
     *
     * @param int $questionId
     * @return string
     */
    public function getAxisUnsuitabilityReason($questionId)
    {

        $questionType = $this->getQuestionType($questionId);

        if ($questionType === '') {
            return KText::_('CALCMATRIX_AXIS_UNSUITABLE_UNKNOWN_QUESTION');
        }

        if ($this->getAxisKindOfQuestionType($questionType) === '') {
            return KText::_('CALCMATRIX_AXIS_UNSUITABLE_TYPE');
        }

        if ($this->getAxisKindOfQuestionType($questionType) === 'answers' && $this->questionHasAnswers($questionId) == false) {
            return KText::_('CALCMATRIX_AXIS_UNSUITABLE_NO_ANSWERS');
        }

        return '';

    }

    /**
     * A short, localized reason why the question cannot be the 'Question Selection Multiplier', empty
     * string when it can.
     *
     * The engine multiplies the matrix result by the question's SELECTION as it is stored
     * (ConfigboxCalculation, `$selections[$calculation->multiquestionid]`). For a question that takes
     * predefined answers that is an answer id, for an upload a file name - only a question the customer
     * enters a number into gives a factor. That is the 'value' axis kind, so the multiplier asks the
     * same helper the axes do rather than keeping a list of its own.
     *
     * Shown in the form only - validateData() does not refuse a multiplier, so a matrix stored with an
     * unsuitable one keeps storing.
     *
     * @param int $questionId
     * @return string
     */
    public function getMultiplierUnsuitabilityReason($questionId)
    {

        if ($this->getAxisKindOfQuestion($questionId) === 'value') {
            return '';
        }

        return KText::_('Only a question the customer enters a number into can be a multiplier');

    }

    /**
     * @var int Product whose questions the question dropdowns offer. The matrix record does not carry a
     * product (the calculation does, and a new matrix has no calculation yet), so the view says it.
     * @see ConfigboxViewAdmincalcmatrix::prepareTemplateVars
     */
    protected static $questionChoicesProductId = 0;

    /**
     * @param int $productId
     * @return void
     */
    public function setQuestionChoicesProductId($productId)
    {
        self::$questionChoicesProductId = intval($productId);
    }

    /**
     * `formChoices` of the three question dropdowns (question for columns, question for rows, question
     * selection multiplier). @see KenedoPropertyJoin::getFormChoices
     *
     * @param stdClass $record the matrix being edited
     * @param string $propertyName
     * @return stdClass[]
     */
    public static function getQuestionFormChoices($record, $propertyName)
    {

        $model = KenedoModel::getModel(ConfigboxModelCalcMatrices::class);

        $productId = self::$questionChoicesProductId;

        // Rendered without the matrix view having said the product: the calculation of that id knows it
        if (!$productId && !empty($record->id)) {
            $db = KenedoPlatform::getDb();
            $query = 'SELECT `product_id` FROM `#__cbx_calculations` WHERE `id` = '.intval($record->id);
            $db->setQuery($query);
            $productId = intval($db->loadResult());
        }

        $purpose = ($propertyName === 'multiquestionid') ? 'multiplier' : 'axis';

        return $model->getQuestionChoicesByPage($productId, $purpose);

    }

    /**
     * The product's questions as dropdown choices: one group per configurator page in page order, the
     * questions in their order on the page - the product's structure as the product tree and the rule
     * and formula editors show it. A question that cannot do the job is listed but unpickable and says
     * why, so that it is clear it was not forgotten.
     *
     * @param int $productId
     * @param string $purpose 'axis' for a row or column question, 'multiplier' for the question
     *                        selection multiplier
     * @return stdClass[] groups (label, options) as KenedoHtml::getSelectOptionTags() takes them. The
     *                  options are keyed by question id and carry title, disabled and hint.
     */
    public function getQuestionChoicesByPage($productId, $purpose = 'axis')
    {

        $productId = intval($productId);

        if (!$productId) {
            return [];
        }

        $pagesModel = KenedoModel::getModel(ConfigboxModelPages::class);
        $pages = $pagesModel->getRecords(['pages.product_id' => $productId], [], ['propertyName' => 'ordering', 'direction' => 'ASC']);

        $groups = [];
        foreach ($pages as $page) {
            $group = new stdClass();
            $group->label = $page->title;
            $group->options = [];
            $groups[intval($page->id)] = $group;
        }

        // In page, then question order, titled the way the editors title them (internal names if set so)
        foreach (ConfigboxRulesHelper::getQuestions($productId) as $question) {

            if (!isset($groups[intval($question->page_id)])) {
                continue;
            }

            $reason = ($purpose === 'multiplier')
                ? $this->getMultiplierUnsuitabilityReason($question->id)
                : $this->getAxisUnsuitabilityReason($question->id);

            $option = new stdClass();
            $option->title = (string) $question->title;
            $option->disabled = ($reason !== '');
            $option->hint = $reason;

            $groups[intval($question->page_id)]->options[intval($question->id)] = $option;

        }

        // A page without questions is no group
        $choices = [];
        foreach ($groups as $group) {
            if (count($group->options)) {
                $choices[] = $group;
            }
        }

        return $choices;

    }

    /**
     * By question id
     *
     * @var array<int, string>
     */
    protected static $memoQuestionType = [];

    /**
     * @param int $questionId
     * @return string the question's type, '' when there is no such question
     */
    public function getQuestionType($questionId)
    {

        $questionId = intval($questionId);

        if (!isset(self::$memoQuestionType[$questionId])) {

            $db = KenedoPlatform::getDb();
            $query = 'SELECT `question_type` FROM `#__cbx_questions` WHERE `id` = '.$questionId;
            $db->setQuery($query);
            $type = $db->loadResult();

            self::$memoQuestionType[$questionId] = ($type === null) ? '' : $type;

        }

        return self::$memoQuestionType[$questionId];

    }

    /**
     * Tells if a matrix has at least one axis whose coordinates are a value on a scale (a question the
     * customer types a number into, or a calculation's result). Only then do the interval settings - lookup
     * value and rounding - mean anything: on an axis made of answer ids there is no 'next higher' id.
     *
     * @param stdClass $data matrix record data
     * @return bool
     */
    public function usesValueAxis($data)
    {

        foreach (['row', 'column'] as $axis) {

            $type = !empty($data->{$axis.'_type'}) ? $data->{$axis.'_type'} : 'none';

            if ($type === 'calculation') {
                return true;
            }

            if ($type === 'question' && $this->getAxisKindOfQuestion($data->{$axis.'_question_id'}) === 'value') {
                return true;
            }

        }

        return false;

    }

    /**
     * Rejects axis questions that cannot carry an axis. The form hides them, but the form is not the only
     * way in (the MCP tools write matrices too, and a question's type or answers can change after the
     * matrix was built), so the check has to live here as well and derive everything from stored data
     * rather than from anything the request carried.
     *
     * THROWS on refusal, never returns false (exceptions conversion). Callers catch
     * KenedoValidationException; comparing the return value against false is dead code.
     *
     * @param stdClass $data
     * @param string $context
     * @return true
     * @throws KenedoValidationException carrying one issue per refused field
     */
    public function validateData($data, $context = '')
    {

        $failure = null;

        try {
            parent::validateData($data, $context);
        } catch (KenedoValidationException $e) {
            // Held rather than rethrown, so the axis checks below are still run and the operator sees
            // the property-level and the axis-level problems in one answer.
            $failure = $e;
        }

        $labels = ['row' => KText::_('Question for rows'), 'column' => KText::_('Question for columns')];

        foreach ($labels as $axis => $label) {

            $type = !empty($data->{$axis.'_type'}) ? $data->{$axis.'_type'} : 'none';

            if ($type !== 'question') {
                continue;
            }

            $refuse = function ($message) use (&$failure, $axis) {
                $issue = $this->refuse($axis.'_question_id', $message);
                if ($failure === null) {
                    $failure = $issue;
                } else {
                    $failure->absorb($issue);
                }
            };

            $questionId = intval($data->{$axis.'_question_id'});

            if (!$questionId) {
                $refuse(KText::sprintf('CALCMATRIX_AXIS_NEEDS_QUESTION', $label));
                continue;
            }

            $reason = $this->getAxisUnsuitabilityReason($questionId);

            if ($reason !== '') {
                $refuse($label.': '.$reason);
            }

        }

        if ($failure !== null) {
            throw $failure;
        }

        return true;

    }

    /**
     * By question id
     *
     * @var array<int, bool>
     */
    protected static $memoHasAnswers = [];

    /**
     * @param int $questionId
     * @return bool
     */
    protected function questionHasAnswers($questionId)
    {
        if (!isset(self::$memoHasAnswers[$questionId])) {

            $db = KenedoPlatform::getDb();
            $query = 'SELECT COUNT(*) FROM `#__cbx_answers` WHERE `question_id` = '.intval($questionId);
            $db->setQuery($query);
            self::$memoHasAnswers[$questionId] = $db->loadResult() != 0;
        }

        return self::$memoHasAnswers[$questionId];
    }
}
