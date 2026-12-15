<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordCalculationCode|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordCalculationCode[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteCalculationCode getDataFromRequest()
 */
class ConfigboxModelCalcCodes extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'calculation-code';
	}

	/**
	 * Read only, over the API - as over MCP. The row is keyed by its calculation's id, which a create
	 * cannot take, and until 3.8.160 a PATCH of it wrote PHP with nothing but catalog:write (rule 4 of
	 * the scope vocabulary says code needs code:write too). A code body is written with the
	 * calculation's `body` field, which the REST controller lets through only with code:write.
	 *
	 * @return string[]
	 */
	function getApiOperations() {
		return array('list', 'read');
	}

	/**
	 * Refuses code the engine cannot evaluate - the same parse ConfigboxCalculationAuthoringHelper
	 * runs for a `body`. A ParseError at runtime is an Error, not an Exception, and takes down the
	 * request that asked for the price; refusing it at storing time is the only cheap place.
	 *
	 * @param object $data
	 * @param string $context
	 * @return true
	 * @throws KenedoValidationException
	 */
	function validateData($data, $context = '') {

		parent::validateData($data, $context);

		if (isset($data->code) && $data->code !== null) {
			$problem = ConfigboxCalculationAuthoringHelper::getCodeProblem((string) $data->code);
			if ($problem !== '') {
				throw $this->refuse('code', $problem);
			}
		}

		return true;
	}

	function getTableName() {
		return '#__configbox_calculation_codes';
	}

	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name'=>'id',
			'type'=>'id',
			'default'=>0,
			'label'=>KText::_('ID'),
			'canSortBy'=>true,
			'positionList'=>1,
			'positionForm'=>10,
		);

		$propDefs['code'] = array(
			'name'=>'code', 'dataType' => 'text',
			'label'=>KText::_('Code'),
			'type'=>'string',
			'options'=>'USE_TEXTAREA ALLOW_HTML ALLOW_RAW',
			'style'=>'width:100%;height:200px;font-family:var(--bs-font-monospace, monospace)',
			'required'=>0,
			'positionForm'=>20,
			'apiTitle'=>'Code',
			'apiDescription'=>'The PHP expression evaluated to produce the result. Runs on the server for every price calculation, so keep it side-effect free.',
		);

		$propDefs['question_id_a'] = array(
			'name'=>'question_id_a', 'nullable' => true,
			'label'=>KText::_('Question for placeholder A'),
			'tooltip'=>KText::_('For convenience you can use the placeholders A-D. They represent the value the customer has entered in this question. Always keep a space before and after the placeholder in your formula.'),
			'type'=>'join',
			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'defaultlabel'=>KText::_('Not used'),
			'groupby'=>'joinedby_page_id_to_pages_product_id_display_value',
			'modelClass'=>'ConfigboxModelQuestions',
			'modelMethod'=>'getRecords',
			'required'=>0,
			'positionForm'=>30,
			'apiTitle'=>'Placeholder A',
			'apiDescription'=>'Question whose value is available in the code as placeholder A.',
		);

		$propDefs['question_id_b'] = array(
			'name'=>'question_id_b', 'nullable' => true,
			'label'=>KText::_('Question for placeholder B'),
			'tooltip'=>KText::_('For convenience you can use the placeholders A-D. They represent the value the customer has entered in this question. Always keep a space before and after the placeholder in your formula.'),
			'type'=>'join',
			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'defaultlabel'=>KText::_('Not used'),
			'groupby'=>'joinedby_page_id_to_pages_product_id_display_value',
			'modelClass'=>'ConfigboxModelQuestions',
			'modelMethod'=>'getRecords',
			'required'=>0,
			'positionForm'=>40,
			'apiTitle'=>'Placeholder B',
			'apiDescription'=>'Question whose value is available in the code as placeholder B.',
		);

		$propDefs['question_id_c'] = array(
			'name'=>'question_id_c', 'nullable' => true,
			'label'=>KText::_('Question for placeholder C'),
			'tooltip'=>KText::_('For convenience you can use the placeholders A-D. They represent the value the customer has entered in this question. Always keep a space before and after the placeholder in your formula.'),
			'type'=>'join',
			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'defaultlabel'=>KText::_('Not used'),
			'groupby'=>'joinedby_page_id_to_pages_product_id_display_value',
			'modelClass'=>'ConfigboxModelQuestions',
			'modelMethod'=>'getRecords',
			'required'=>0,
			'positionForm'=>50,
			'apiTitle'=>'Placeholder C',
			'apiDescription'=>'Question whose value is available in the code as placeholder C.',
		);

		$propDefs['question_id_d'] = array(
			'name'=>'question_id_d', 'nullable' => true,
			'label'=>KText::_('Question for placeholder D'),
			'tooltip'=>KText::_('For convenience you can use the placeholders A-D. They represent the value the customer has entered in this question. Always keep a space before and after the placeholder in your formula.'),
			'type'=>'join',
			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'defaultlabel'=>KText::_('Not used'),
			'groupby'=>'joinedby_page_id_to_pages_product_id_display_value',
			'modelClass'=>'ConfigboxModelQuestions',
			'modelMethod'=>'getRecords',
			'required'=>0,
			'positionForm'=>60,
			'apiTitle'=>'Placeholder D',
			'apiDescription'=>'Question whose value is available in the code as placeholder D.',
		);

		// Overwrite prop defs to get internal question names to show
		$goInternal = CbSettings::getInstance()->get('use_internal_question_names');
		if ($goInternal) {
			$propDefs['question_id_a']['propNameDisplay'] = 'internal_name';
			$propDefs['question_id_b']['propNameDisplay'] = 'internal_name';
			$propDefs['question_id_c']['propNameDisplay'] = 'internal_name';
			$propDefs['question_id_d']['propNameDisplay'] = 'internal_name';
		}

		return $propDefs;

	}

	/**
	 * The code-calculation functions whose FIRST argument is a question ID, longest name first.
	 *
	 * BOTH VOCABULARIES, DELIBERATELY. The engine ships in two variants and the component serves both:
	 * the CB4 set (helpers/encoded, `protected_files_cb4`) evaluates `QuestionSelection`,
	 * `QuestionPrice`, `QuestionPriceRecurring` and `QuestionProperty`, while the pre-CB4 set
	 * (`protected_files`) evaluates `ElementEntry`, `ElementPrice` and `ElementPriceRecurring`. A
	 * remapper that knows only one of them silently leaves the other pointing at the SOURCE product's
	 * questions — which is what happened: this list carried the retired CB3 names only, so every CB4
	 * code calculation written with `QuestionPrice(123)` survived a copy and a transfer still naming
	 * question 123 on the install it came from.
	 *
	 * `RegardingQuestion()` is NOT here and must not be: its argument is a field path, not an ID -
	 * the question it refers to is the one being calculated for. Neither is `Calculation()`, which
	 * names a calculation rather than a question and is re-aimed differently by each caller (the copy
	 * path makes a NEW copy of the referenced calculation; an import points at the one it created).
	 *
	 * @see ConfigboxProductTransferImportHelper::remapCalculationCodeString
	 */
	const QUESTION_ID_FUNCTIONS = array(
		'QuestionPriceRecurring', 'QuestionSelection', 'QuestionPrice',
		'ElementPriceRecurring', 'ElementEntry', 'ElementPrice',
	);

	/**
	 * Re-aims every question ID named inside a code calculation's code string.
	 *
	 * Shared by the copy path and the product-transfer import so the two cannot drift apart on which
	 * function names they know - they already had, which is the reason this is one method.
	 *
	 * @param string $code
	 * @param array  $copyIds  as produced by KenedoModel::recordCopyId
	 * @return string
	 */
	public static function remapQuestionIdsInCode($code, array $copyIds) {

		// `\b` so a longer identifier ending in one of these names is left alone, and `\(` so
		// `QuestionPrice` cannot match the opening of `QuestionPriceRecurring`.
		foreach (self::QUESTION_ID_FUNCTIONS as $functionName) {

			$code = preg_replace_callback('/\b'.$functionName.'\(\s*(\d+)\s*\)/i', function($match) use ($functionName, $copyIds) {
				return $functionName.'('.KenedoModel::getCopiedId($copyIds, 'questions', (int)$match[1]).')';
			}, $code);

		}

		// QuestionProperty is the odd one: its argument is `<questionId>.<fieldPath>`, optionally
		// followed by a default - `QuestionProperty(413.selected, '0')`. Only the leading ID may be
		// rewritten; matching to the first ")" the way the engine's own non-greedy pattern does.
		return preg_replace_callback('/\bQuestionProperty\(\s*(\d+)([^)]*)\)/i', function($match) use ($copyIds) {
			return 'QuestionProperty('.KenedoModel::getCopiedId($copyIds, 'questions', (int)$match[1]).$match[2].')';
		}, $code);

	}

	function copyAcrossProducts($sourceCalcId, $copyCalcId, $copyIds) {

		$db = KenedoPlatform::getDb();
		$query = "SELECT * FROM #__configbox_calculation_codes WHERE `id` = ".$sourceCalcId;
		$db->setQuery($query);
		$codeRow = $db->loadObject();

		$codeRow->id = $copyCalcId;

		$calcModel = KenedoModel::getModel('ConfigboxModelCalculations');

		// A question that was not part of the copy resolves to itself - the code keeps referencing the
		// question it referenced. Indexing $copyIds directly here yielded NULL for those and wrote it
		// into the foreign key column. @see KenedoModel::getCopiedId
		foreach (array('question_id_a', 'question_id_b', 'question_id_c', 'question_id_d') as $questionKey) {
			if ($codeRow->{$questionKey} != null) {
				$codeRow->{$questionKey} = KenedoModel::getCopiedId($copyIds, 'questions', $codeRow->{$questionKey});
			}
		}

		$rawCode = $codeRow->code;

		// Remap the question IDs named inside the code string.
		//
		// EVERY occurrence gets remapped, not just the first. This used to read $matches[1][0] alone,
		// so a code using two questions - `ElementEntry(12) + ElementEntry(15)` - had only the first
		// rewritten and the second left pointing at the source product. The `isset($matches[0])` guard
		// it stood behind never fired either: preg_match_all sets $matches[0] to an empty array when
		// nothing matched, so the guard was always true and a no-match ran on an undefined index.
		$rawCode = self::remapQuestionIdsInCode($rawCode, $copyIds);

		// Calculations are copied rather than looked up - each referenced calculation gets its own copy,
		// and the code points at that.
		$rawCode = preg_replace_callback('/Calculation\(\s*(\d+)\s*\)/i', function($match) use ($calcModel, $copyIds) {
			$newCalcId = $calcModel->copyAcrossProducts($match[1], $copyIds);
			return 'Calculation('.$newCalcId.')';
		}, $rawCode);

		$codeRow->code = $rawCode;

		$db->insertObject('#__configbox_calculation_codes', $codeRow, 'id');


	}

}
