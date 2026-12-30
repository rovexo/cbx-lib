<?php

namespace Rovexo\CbxCore\Configurator\Views\Admin;

use CbSettings;
use ConfigboxCurrencyHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Configurator\Models\CalcMatricesModel as ConfigboxModelCalcMatrices;
use Rovexo\CbxCore\Configurator\Views\Admin\CalcMatrixView as ConfigboxViewAdmincalcmatrix;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Spreadsheet\SpreadsheetReader;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_merge;
use function count;
use function explode;
use function floatval;
use function implode;
use function intval;
use function ltrim;
use function mb_stripos;
use function number_format;
use function rtrim;
use function sprintf;
use function stripos;
use function substr;
use function trim;

#[LegacyName('ConfigboxViewAdmincalcmatrix')]
class CalcMatrixView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincalcmatrix';

	public $component = 'com_configbox';
	public $controllerName = 'admincalcmatrices';

	/**
	 * @var int
	 */
	public $matrixId;

	/**
	 * @var boolean Tells if the view shows a table from initialized data
	 */
	public $isNew;

	/**
	 * @var string The kinds of file the import reads, for the file picker (".xlsx,.xls,.csv")
	 */
	public $importFileKinds;

	/**
	 * @var int
	 */
	public $productId;

	/**
	 * @var string[] Names of all calculations (IDs as key), suitable for dropdowns
	 */
	public $calculations;

	/**
	 * @var string[] Titles of all questions (IDs as key), suitable for dropdowns
	 */
	public $questionTitles;

	/**
	 * @var array The product's questions for the axis pickers: a 'Select a question' entry, then one group
	 * per configurator page in page order, the questions that cannot carry an axis unpickable and saying
	 * why. Keep questionTitles around too - the axis labels want plain strings.
	 * @see ConfigboxModelCalcMatrices::getQuestionChoicesByPage
	 */
	public $questionOptions;

	/**
	 * @var string[] Axis kind per question id - 'answers', 'value' or '' when the question is unsuitable
	 */
	public $questionAxisKinds;

	/**
	 * @var boolean Whether an axis of this matrix is a value on a scale, which is what makes the interval
	 * settings (lookup value, rounding) meaningful
	 */
	public $usesValueAxis;

	/**
	 * @var boolean Indicates if the rows use questions that have answers
	 */
	public $rowUsesAnswers;

	/**
	 * @var boolean Indicates if the columns use questions that have answers
	 */
	public $columnUsesAnswers;

	/**
	 * @var object[] Answers for the row's question (if row uses question and has answers)
	 */
	public $rowAnswers;

	/**
	 * @var object[] Answers for the column's question (if column uses question and has answers)
	 */
	public $columnAnswers;

	/**
	 * @var string[][] Holds matrix data. First array keys are column value, second are row values
	 */
	public $matrixValues;

	/**
	 * @var string question|calculation
	 */
	public $columnType;

	/**
	 * @var int
	 */
	public $columnQuestionId = -1;

	/**
	 * @var int
	 */
	public $columnCalculationId = -1;

	/**
	 * @var string question|calculation
	 */
	public $rowType;

	/**
	 * @var int
	 */
	public $rowQuestionId = -1;

	/**
	 * @var int
	 */
	public $rowCalculationId = -1;

	/**
	 * @var string[] Unit per question id ('cm', 'kg') for the axis labels - only for questions that show a
	 * unit and whose title does not already name it
	 */
	public $questionUnits = array();

	/**
	 * @var string What the rows are keyed on: 'answers' (answer ids), 'value' (an entry or a calculation's
	 * result, a value on a scale) or 'none' (ignored)
	 */
	public $rowKind;

	/**
	 * @var string Same as rowKind, for the columns
	 */
	public $columnKind;

	/**
	 * @var string Code of the base currency, shown once in the grid's corner - a matrix that gives a price
	 * gives it in the base currency
	 */
	public $currencyCode = '';

	/**
	 * @return ConfigboxModelCalcMatrices
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCalcMatrices');
	}

	function getJsInitCallsOnce() {
		$js = parent::getJsInitCallsOnce();
		$js[] = 'configbox/calcmatrix::initMatrixViewOnce';
		return $js;
	}

	function getJsInitCallsEach() {
		$js = parent::getJsInitCallsEach();
		$js[] = 'configbox/calcmatrix::initMatrixViewEach';
		return $js;
	}

	function getStyleSheetUrls() {
        $urls = parent::getStyleSheetUrls();
        $urls[] = KenedoPlatform::p()->getUrlAssets().'/css/calc-matrix.css';
        return $urls;
    }

    function prepareTemplateVars() {

		$this->importFileKinds = '.'.implode(',.', Cbx::get(SpreadsheetReader::class)->getExtensions());

		// Get and prepare the id
		if (empty($this->matrixId)) {
			$this->matrixId = KRequest::getInt('id',0);
		}

		// Load the matrix values
		$db = KenedoPlatform::getDb();
		$query = "SELECT * FROM `#__cbx_calculation_matrices_data` WHERE `id` = ".intval($this->matrixId)." ORDER BY `ordering`, `y`, `x`";
		$db->setQuery($query);
		$values = $db->loadAssocList();

		// Group them
		$this->matrixValues = array();
		foreach ($values as $value ) {
			$this->matrixValues[$value['y']][$value['x']] = $value['value'];
		}

		// Set init values for matrix values (So that a table with a few empty rows and columns appear
		// Makes it easier to understand the table for a first-time user
		if (count($this->matrixValues) == 0) {
			$this->matrixValues[0] = array('','','','');
			$this->matrixValues[1] = array('','','','');
			$this->matrixValues[2] = array('','','','');
		}

		// Prepare the record data
		$model = $this->getDefaultModel();
		$this->record = $model->getRecord($this->matrixId);
		if (!$this->record) {
			$this->record = $model->initData();
			$this->isNew = true;
		}
		else {
			$this->isNew = false;
		}

		$this->columnType = $this->record->column_type;
		// It should init to 'none', but just in case
		if ($this->columnType == '') {
			$this->columnType = 'none';
		}
		$this->columnQuestionId = $this->record->column_question_id;
		$this->columnCalculationId = $this->record->column_calc_id;

		if ($this->columnQuestionId) {
			$this->columnAnswers = $model->getAnswerDropdownData($this->columnQuestionId);
		}
		else {
			$this->columnAnswers = array();
		}

		$this->rowType = $this->record->row_type;
		// It should init to 'none', but just in case
		if ($this->rowType == '') {
			$this->rowType = 'none';
		}
		$this->rowQuestionId = $this->record->row_question_id;
		$this->rowCalculationId = $this->record->row_calc_id;

		if ($this->rowQuestionId) {
			$this->rowAnswers = $model->getAnswerDropdownData($this->rowQuestionId);
		}
		else {
			$this->rowAnswers = array();
		}

		$this->columnUsesAnswers = ($this->columnType == 'question' && count($this->columnAnswers) > 1);
		$this->rowUsesAnswers = ($this->rowType == 'question' && count($this->rowAnswers) > 1);

		$this->properties = $model->getProperties();

		// Get the calculations for the calculation axis picker
		$calcModel = KenedoModel::getModel('ConfigboxModelCalculations');
		$calculations = $calcModel->getRecords(array('calculations.product_id'=>$this->productId));

		// Prepare the calculations for the axis picker
		$this->calculations = array(KText::_('Select a calculation'));
		foreach ($calculations as $calculation) {

			// Skip the calculation that is the one we load right now
			if ($calculation->id == $this->matrixId) {
				continue;
			}

			$this->calculations[$calculation->id] = $calculation->name;

		}

		// Prepare the questions for the axis picker
		$questionModel = KenedoModel::getModel('ConfigboxModelQuestions');
		$questions = $questionModel->getRecords(array('pages.product_id'=>$this->productId));

		$this->questionTitles = array(KText::_('Select a question'));
		$this->questionAxisKinds = array();

		foreach ($questions as $id => $question) {
			if (CbSettings::getInstance()->get('use_internal_question_names')) {
				$title = (!empty($question->internal_name)) ? $question->internal_name : $question->title;
			}
			else {
				$title = $question->title;
			}

			$this->questionTitles[$question->id] = $title;

			$this->questionAxisKinds[$question->id] = $model->getAxisKindOfQuestion($question->id);

			// The unit goes next to the axis name ('Width (cm)'), unless the title says it already
			$unit = (!empty($question->show_unit) && !empty($question->unit)) ? trim($question->unit) : '';
			if ($unit !== '' && mb_stripos($title, $unit) === false) {
				$this->questionUnits[$question->id] = $unit;
			}

		}
		unset($question);
		unset($questions);

		// The axis pickers and the form's three question dropdowns show the same list: this product's
		// questions by page and in the product's order. Questions that cannot do the job stay in the
		// list but unpickable, so that it is clear the question was not forgotten - it just does not
		// work here; the option's hint says why. The model cannot know the product of a matrix that is
		// not stored yet, so it is told here.
		$model->setQuestionChoicesProductId($this->productId);
		$this->questionOptions = array_merge(array(KText::_('Select a question')), $model->getQuestionChoicesByPage($this->productId, 'axis'));

		// Whether the interval settings (lookup value, rounding) mean anything for this matrix
		$this->usesValueAxis = $model->usesValueAxis($this->record);

		$this->rowKind = $this->getAxisKind($this->rowType, $this->rowUsesAnswers);
		$this->columnKind = $this->getAxisKind($this->columnType, $this->columnUsesAnswers);

		$baseCurrency = ConfigboxCurrencyHelper::getBaseCurrency();
		$this->currencyCode = ($baseCurrency && !empty($baseCurrency->code)) ? $baseCurrency->code : '';

		// Add view CSS classes
		$this->addViewCssClasses();

	}

	/**
	 * @param string $type question|calculation|none
	 * @param bool $usesAnswers
	 * @return string answers|value|none
	 */
	protected function getAxisKind($type, $usesAnswers) {
		if ($type == 'question') {
			return ($usesAnswers) ? 'answers' : 'value';
		}
		if ($type == 'calculation') {
			return 'value';
		}
		return 'none';
	}

	/**
	 * The axis' question title as the edge label shows it - with the unit in brackets when it has one
	 * @param int $questionId
	 * @return string plain text
	 */
	function getQuestionAxisTitle($questionId) {
		if (empty($questionId) || !isset($this->questionTitles[$questionId])) {
			return '';
		}
		$title = $this->questionTitles[$questionId];
		if (isset($this->questionUnits[$questionId])) {
			$title .= ' ('.$this->questionUnits[$questionId].')';
		}
		return $title;
	}

	/**
	 * A stored number as the grid shows it: in the admin's notation - their decimal mark and thousands
	 * separator (de 1.234,5, en 1,234.5) - with the decimals it has, none added. The script writes
	 * numbers the same way (calcmatrix.js formatCellValue()) and converts them back before saving;
	 * stored, they are always plain (1234.5).
	 *
	 * @param float|string $value
	 * @return string
	 */
	function formatMatrixNumber($value) {

		$plain = (string) floatval($value);

		// Very small (or large) numbers come out as 1.0E-7 - written out in digits instead
		if (stripos($plain, 'e') !== false) {
			$plain = rtrim(rtrim(sprintf('%.14F', floatval($value)), '0'), '.');
		}

		$negative = (substr($plain, 0, 1) === '-');
		$parts = explode('.', ltrim($plain, '-'));
		$integer = number_format((float) $parts[0], 0, '', KText::_('DIGIT_GROUPING_SYMBOL', ','));
		$formatted = $integer.(isset($parts[1]) ? KText::_('DECIMAL_MARK', '.').$parts[1] : '');

		return ($negative ? '-' : '').$formatted;
	}

	/**
	 * Texts the import dialog's script needs for its checks and the preview - translated here, since the
	 * translations live server-side. %s placeholders are filled in by the script, in order.
	 * @return string[]
	 */
	function getImportTexts() {
		return array(
			'firstRowValues' => KText::_('CALCMATRIX_IMPORT_FIRST_ROW_VALUES', 'First row: the values of %s, as numbers.'),
			'firstRowAnswers' => KText::_('CALCMATRIX_IMPORT_FIRST_ROW_ANSWERS', 'First row: the answers of %s, by their names.'),
			'noHeaderRow' => KText::_('CALCMATRIX_IMPORT_NO_HEADER_ROW', 'Columns are not used in this table: no header row, and only one column of values.'),
			'firstColumnValues' => KText::_('CALCMATRIX_IMPORT_FIRST_COLUMN_VALUES', 'First column: the values of %s, as numbers.'),
			'firstColumnAnswers' => KText::_('CALCMATRIX_IMPORT_FIRST_COLUMN_ANSWERS', 'First column: the answers of %s, by their names.'),
			'noHeaderColumn' => KText::_('CALCMATRIX_IMPORT_NO_HEADER_COLUMN', 'Rows are not used in this table: no header column, and only one row of values.'),
			'summary' => KText::_('CALCMATRIX_IMPORT_SUMMARY', 'Ready to import %s rows and %s columns. This replaces the whole table.'),
			'errorCount' => KText::_('CALCMATRIX_IMPORT_ERROR_COUNT', 'Things to fix before you can import (%s):'),
			'notNumber' => KText::_('CALCMATRIX_IMPORT_NOT_A_NUMBER', 'Not a number'),
			'notInNotation' => KText::_('CALCMATRIX_IMPORT_NOT_IN_NOTATION', 'Not a number with this decimal mark'),
			'readAs' => KText::_('CALCMATRIX_IMPORT_READ_AS', 'Read as %s - please check'),
			'checkCount' => KText::_('CALCMATRIX_IMPORT_CHECK_COUNT', 'Numbers to check - they could be read another way. Look at them in the preview, or choose the decimal mark above (%s):'),
			'detected' => KText::_('CALCMATRIX_IMPORT_NOTATION_DETECTED', 'Worked out from your numbers'),
			'guessed' => KText::_('CALCMATRIX_IMPORT_NOTATION_GUESSED', 'Your numbers could be read either way - read as usual in your language'),
			'chosen' => KText::_('CALCMATRIX_IMPORT_NOTATION_CHOSEN', 'As you chose'),
			'wholeNumbers' => KText::_('CALCMATRIX_IMPORT_NOTATION_WHOLE_NUMBERS', 'Whole numbers only - they read the same either way'),
			'unknownAnswer' => KText::_('CALCMATRIX_IMPORT_UNKNOWN_ANSWER', 'No answer of this name'),
			'duplicate' => KText::_('CALCMATRIX_IMPORT_DUPLICATE', 'Appears twice'),
			'missingHeader' => KText::_('CALCMATRIX_IMPORT_MISSING_HEADER', 'Empty - every row and column needs its value'),
			'rowLength' => KText::_('CALCMATRIX_IMPORT_ROW_LENGTH', 'Row %s does not have as many cells as the first row.'),
			'oneColumn' => KText::_('CALCMATRIX_IMPORT_ONE_COLUMN', 'Columns are not used in this table, so there can only be one column of values.'),
			'oneRow' => KText::_('CALCMATRIX_IMPORT_ONE_ROW', 'Rows are not used in this table, so there can only be one row of values.'),
			'empty' => KText::_('CALCMATRIX_EMPTY_CELL', 'Empty - saved as 0'),
		);
	}

	/**
	 * Set the matrix ID used in the view (always the same as the parent calculation ID)
	 * @param int $matrixId
	 * @return $this
	 */
	function setMatrixId($matrixId) {
		$this->matrixId = $matrixId;
		return $this;
	}

	/**
	 * Set the product id used for this matrix
	 * @param int $productId
	 * @return $this
	 */
	function setProductId($productId) {
		$this->productId = $productId;
		return $this;
	}

}
