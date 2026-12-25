<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordCalculation|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordCalculation[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 */
class ConfigboxModelCalculations extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'calculation';
	}

	function getTableName() {
		return '#__configbox_calculations';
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
			'positionForm'=>100,
		);

		$propDefs['name'] = array(
			'name'=>'name',
			'label'=>KText::_('Name'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>10,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'admincalculations',
			'addSearchBox'=>true,
			'addDropdownFilter'=>true,
			'canSortBy'=>true,
			'positionForm'=>200,
			'apiTitle'=>'Name',
			'apiDescription'=>'Identifies the calculation in the admin and in the pickers on questions and answers. Not shown to customers.',
		);

		$propDefs['product_id'] = array(
			'name'=>'product_id', 'nullable' => true,
			'label'=>KText::_('Product'),
			'type'=>'join',

			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'defaultlabel'=>KText::_('Select Product'),
			'tooltip'=>KText::_('PROP_TOOLTIP_CALCULATION_PRODUCT_ID'),

			'modelClass'=>'ConfigboxModelProducts',
			'modelMethod'=>'getFilterSelectData',

			'lockedAfterStore'=>true,
			'parent'=>1,
			'required'=>1,
			'positionList'=>20,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'listCellWidth'=>'200px',
			'positionForm'=>300,
			'apiTitle'=>'Product',
			'apiDescription'=>'The product this calculation belongs to. A calculation can only be referenced by questions and answers of the same product.',
		);

		$propDefs['type'] = array(
			'name'=>'type',
			'label'=>KText::_('Type'),
			'type'=>'radio',
			// A new calculation starts as a formula - the plain case. It used to start as a matrix and
			// put an empty grid in front of everyone who only wanted "width times 2".
			'default'=>'formula',
			'choices'=>array('matrix'=>KText::_('Matrix'), 'formula'=>KText::_('Formula'), 'code'=>KText::_('Code')),
			'required'=>1,
			'positionList'=>30,
			'canSortBy'=>true,
			'positionForm'=>400,
			'apiTitle'=>'Calculation type',
			'apiDescription'=>'Which body the calculation carries: `formula`, `matrix` or `code` - and so which key `body` takes. Changing the type discards the previous body.',
		);

		// The body - formula, matrix with its cells, or code - in the calculation authoring vocabulary.
		// For the API: the calculation form edits the body with its own editors, so it is not shown.
		$propDefs['body'] = array(
			'name'=>'body',
			'label'=>KText::_('Body'),
			'type'=>'calculationbody',
			'invisible'=>true,
			'required'=>0,
			'positionForm'=>500,
			'apiTitle'=>'Calculation body',
			'apiDescription'=>'What the calculation computes, keyed by `type`: `{"formula": {"terms": [...]}}`, `{"matrix": {"rows": ..., "columns": ..., "lookup": ..., "cells": [...]}}` or `{"code": {"code": "A * 2", "questions": {"a": 11}}}`. NULL while there is none. Send it on a create to make the calculation complete in one request, or on an update to replace the body; leave it out to keep the body as it is. A refused body (a question of another product, a cell coordinate that is not an answer of the axis question, a code expression that does not parse) refuses the whole request with 422. Writing a `code` body needs the `code:write` scope as well.',
		);

		return $propDefs;

	}

	function getDetailsTasks() {

		$tasks = array(
			array('title'=>KText::_('Save and close'), 'task'=>'store', 'primary' => true),
			array('title'=>KText::_('Save'), 			'task'=>'apply'),
			array('title'=>KText::_('Cancel'), 		'task'=>'cancel'),
		);

		return $tasks;

	}


	/**
	 * Stores the data of the selected calculation type.
	 *
	 * A calculation record carries a `type`, and the actual content of that type lives in its own
	 * model (matrix / formula / code). This hook reads that content off the request and stores it.
	 *
	 * THE REQUEST MAY NOT CARRY IT AT ALL, and that is a legitimate case rather than a failure: the
	 * MCP tools and the CLI create a calculation by setting the calculation record only. Reading a
	 * request that holds none of the type's fields yields NULLs for NOT NULL columns, so this used
	 * to fail - and because KenedoModel::store() ignores what afterStore() returns, it failed
	 * SILENTLY. The calculation was saved, its content was not, and nobody was told.
	 *
	 * So the two cases are now told apart:
	 *   - the request carries no field of this type -> there is nothing to store; leave the existing
	 *     content alone (this is a partial update, not a wipe) and say so in the log.
	 *   - the request carries the type's fields -> store them, and let a refusal THROW. It runs
	 *     inside store()'s transaction, so the calculation record rolls back with its content and
	 *     the operator is told which field was wrong instead of getting a saved-but-empty matrix.
	 *
	 * @param int $id id of the record
	 * @param bool $wasInsert if it was inserted or updated
	 * @return bool
	 * @throws KenedoValidationException if the type's own data was supplied and is not acceptable
	 */
	function afterStore($id, $wasInsert) {

		$query = "SELECT `type` FROM `#__configbox_calculations` WHERE `id` = ".intval($id);
		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$type = $db->loadResult();

		// CAREFUL: This is the calculation type's model, not this model
		$model = $this->getModelForCalcType($type);

		if ($this->requestCarriesCalcTypeData($model)) {

			// Get the request data for the type (matrix rows, formula text, code body)
			$data = $model->getDataFromRequest();

			// Set the ID to be the one from the the calculation record
			$data->id = $id;

			$model->prepareForStorage($data);
			$model->validateData($data);
			$model->store($data);

		}
		else {
			KLog::log('Calculation ID '.$id.' was saved without any "'.$type.'" data in the request, so its own content was left as it is - that is how the MCP and CLI write paths create a calculation, where a form post always carries the fields. The OTHER types are still cleared below.', 'debug');
		}

		// Wipe the data of every type this calculation is not, ALWAYS - whether or not the request
		// carried anything for the type it now is.
		//
		// The calculation record's `type` is the single fact that says which table its content lives
		// in. A row left behind in another type's table is content that nothing reads and nothing
		// shows, and that comes back the moment someone switches the type back: they get the OLD
		// matrix they thought they had replaced with a formula, silently and possibly priced.
		//
		// So this is deliberately outside the branch above. Gating it on "did the request carry the
		// new type's fields?" was wrong: switching a calculation's type is exactly the case where the
		// old type's data must go, and the caller that changes `type` without sending the new
		// content - the MCP and CLI write paths - is the caller most likely to leave the stale row.
		foreach ($this->getPossibleTypes() as $possibleType) {
			if ($type != $possibleType) {
				$otherModel = $this->getModelForCalcType($possibleType);
				$otherModel->delete($id);
			}
		}

		return true;
	}

	/**
	 * Tells whether the request holds any of a calculation-type model's own fields.
	 *
	 * Kenedo has no "was this field submitted?" seam - every property reads itself and falls back to
	 * its default - so the only way to distinguish "sent empty" from "not sent at all" is to look in
	 * the request before the properties do.
	 *
	 * @param KenedoModel $model The calculation type's model
	 * @return bool
	 */
	protected function requestCarriesCalcTypeData($model) {

		// A calculation type may read the request by hand rather than through properties - the formula
		// model does, with one key of its own and no property definitions at all - and for those the
		// scan below would look at nothing and answer "no data", silently dropping the very thing the
		// operator submitted. A model that reads its own request says so itself.
		if (method_exists($model, 'requestCarriesData')) {
			return (bool) $model->requestCarriesData();
		}

		foreach ($model->getProperties() as $property) {

			// The primary key is set from the calculation record, not by the caller, so its presence
			// says nothing about whether the type's content was submitted.
			if ($property->propertyName === $model->getTableKey()) {
				continue;
			}

			if (KRequest::getVar($property->propertyName, null) !== null) {
				return true;
			}

		}

		return false;

	}

	/**
	 * @return string[] The calculation types we have got
	 */
	protected function getPossibleTypes() {
		return array('matrix', 'formula', 'code');
	}

	/**
	 * The model classes holding the type-specific half of a calculation, one per type.
	 *
	 * A calculation is one record split across two tables, and the second one carries the
	 * calculation's OWN id as its primary key. Anything that has to reason about a calculation's
	 * whole identity - a cascading delete deciding whether a matrix row belongs to a calculation it
	 * is removing - needs these class names, and this model is where they are already known.
	 *
	 * @return string[] Model class names, keyed by calculation type
	 * @see getModelForCalcType
	 * @see ConfigboxProductDeleteHelper::getScope
	 */
	public function getTypeModelClasses() {

		$classes = array();

		foreach ($this->getPossibleTypes() as $type) {
			$classes[$type] = get_class($this->getModelForCalcType($type));
		}

		return $classes;

	}

	/**
	 * @param string $type (matrix, formula, code)
	 * @return ConfigboxModelCalcCodes|ConfigboxModelCalcFormulas|ConfigboxModelCalcMatrices
	 * @throws Exception if type does not exist
	 */
	protected function getModelForCalcType($type) {

		switch ($type) {

			case 'matrix':
				$model = KenedoModel::getModel('ConfigboxModelCalcMatrices');
				break;

			case 'formula':
				$model = KenedoModel::getModel('ConfigboxModelCalcFormulas');
				break;

			case 'code':
				$model = KenedoModel::getModel('ConfigboxModelCalcCodes');
				break;

			default:
				throw new Exception('Model for calculation type "'.$type.'" requested, but does not exist');
				break;

		}

		return $model;

	}

	/**
	 * @var int[] Holds IDs of already copied calculations (key is old id, value is new id)
	 */
	static $alreadyCopiedCalculations = array();

	/**
	 * @param int $id Calculation ID
	 * @param array $copyIds Infos about old and new IDs
	 * @return int ID of copied calculation
	 */
	function copyAcrossProducts($id, $copyIds) {

		if (isset(self::$alreadyCopiedCalculations[$id])) {
			return self::$alreadyCopiedCalculations[$id];
		}

		$calculation = $this->getRecord($id);

		if (!$calculation) {
			KLog::log('Requested a calculation copy of ID '.$id.', but calculation does not exist', 'error');
			throw new Exception('Requested a calculation copy of ID '.$id.', but calculation does not exist');
		}

		$db = KenedoPlatform::getDb();

		$data = new stdClass();
		$data->id = NULL;
		$data->name = $calculation->name;
		$data->type = $calculation->type;
		// The copy belongs to the copied product. Indexing $copyIds directly under 'adminproducts'
		// stopped resolving when the admin prefix was dropped from the model class names, so this
		// evaluated to NULL and every copied calculation was stored with no product at all - the
		// column is nullable, so nothing complained. @see KenedoModel::getCopiedId
		$data->product_id = KenedoModel::getCopiedId($copyIds, 'products', $calculation->product_id);

		$db->insertObject($this->getTableName(), $data, $this->getTableKey());
		$calculationCopyId = $data->id;
		self::$alreadyCopiedCalculations[$id] = $calculationCopyId;


		$model = $this->getModelForCalcType($calculation->type);
		$model->copyAcrossProducts($id, $calculationCopyId, $copyIds);

		return $calculationCopyId;
	}

	/**
	 * Additionally to the regular check this one looks for calculation overrides.
	 * @param int $id
	 * @return bool
	 */
	function canDelete($id) {

		$db = KenedoPlatform::getDb();
		$query = "
		SELECT * FROM `#__configbox_answers`
		WHERE `price_calculation_overrides` != '[]' OR `price_recurring_calculation_overrides` != '[]'
		";
		$db->setQuery($query);
		$items = $db->loadObjectList();

		$problemItems = array();

		// json_decode returns NULL for an empty column and for anything unparseable, and both occur:
		// the override columns are meant to hold '[]' when unset, but rows predating that convention
		// carry '' or NULL. Iterating the result straight away raised two warnings per row - forty in
		// one test run - while quietly skipping the row's overrides either way.
		foreach ($items as $item) {

			// An answer a cascading delete is removing takes its overrides with it, so it cannot
			// stand in the way of the calculation going too. An answer OUTSIDE the operation still
			// does - that is what stops a product's delete from taking down a calculation another
			// product's answer overrides. @see KenedoModel::isBeingDeleted
			if (KenedoModel::isBeingDeleted('answers', $item->id)) {
				continue;
			}

			$overrides = json_decode($item->price_calculation_overrides, true);
			foreach (is_array($overrides) ? $overrides : array() as $override) {
				if ($override['calculation_id'] == $id) {
					$problemItems[] = $item;
				}
			}

			$overrides = json_decode($item->price_recurring_calculation_overrides, true);
			foreach (is_array($overrides) ? $overrides : array() as $override) {
				if ($override['calculation_id'] == $id) {
					$problemItems[] = $item;
				}
			}

		}

		if (count($problemItems)) {

			// Every override standing in the way, not just the first: the operator has to go and
			// change all of them before the delete can succeed.
			$failure = null;

			foreach ($problemItems as $problemItem) {
				$productId = ConfigboxAssignmentsHelper::getProductIdForAnswer($problemItem->id);
				$productTitle = ConfigboxCacheHelper::getTranslation('#__configbox_strings', 1, $productId);
				$questionTitle = ConfigboxCacheHelper::getTranslation('#__configbox_strings', 4, $problemItem->question_id);
				$answerTitle = ConfigboxCacheHelper::getTranslation('#__configbox_strings', 5, $problemItem->id);

				$issue = new KenedoValidationException(KText::sprintf('Cannot delete calculation %s because it is used in a calculation override in product %s, question %s, answer %s', $id, $productTitle, $questionTitle, $answerTitle));

				if ($failure === null) {
					$failure = $issue;
				}
				else {
					$failure->absorb($issue);
				}
			}

			// Let the parent class have its say too, so its reasons are in the same answer.
			try {
				parent::canDelete($id);
			}
			catch (KenedoValidationException $e) {
				$failure->absorb($e);
			}

			throw $failure;

		}
		else {
			return parent::canDelete($id);
		}

	}

	/**
	 * By now the foreign key constraints (they use CASCADE) will do that for us, but anyways.
	 * @param int $id
	 * @return bool
	 */
	function afterDelete($id) {

		$this->deleteTypeRows(array($id));

		return true;

	}

	/**
	 * Removes the type-specific half of the given calculations - the matrix, formula or code row and
	 * a matrix's values - leaving the `#__configbox_calculations` rows themselves alone.
	 *
	 * A calculation is ONE record split across two tables, and this deletes the second half. Normally
	 * nobody has to ask for that: the subtables carry the calculation's own id as primary key with an
	 * ON DELETE CASCADE onto it, so deleting the calculation row takes them along, and afterDelete()
	 * repeating the work by hand is the belt to that braces.
	 *
	 * IT IS SEPARATELY CALLABLE because of the one case where the order matters. The subtables are
	 * where a calculation's OUTBOUND references live - `calculation_matrices` names two other
	 * calculations and three questions, `calculation_codes` four more questions - and every one of
	 * those keys is NO ACTION. So when a whole set of calculations is being deleted together and one
	 * of them reads another, the CASCADE is too late: InnoDB checks per row, and whichever row goes
	 * first is still named by the other's matrix. Emptying the subtables for the entire set FIRST
	 * dissolves those references before any calculation row is touched, and then the rows may go in
	 * any order at all - including when two of them read each other.
	 *
	 * Only ever call it for calculations that are about to be deleted. On a calculation that stays,
	 * this silently turns it into a typed row with nothing in it.
	 *
	 * @param int[] $calculationIds
	 * @return void
	 * @see ConfigboxProductDeleteHelper::deleteProducts which calls it for a whole product's worth
	 */
	public function deleteTypeRows(array $calculationIds) {

		if (!$calculationIds) {
			return;
		}

		$db = KenedoPlatform::getDb();

		// `matrices_data` is named explicitly rather than left to ConfigboxModelCalcMatrices::afterDelete().
		// That hook only runs when something deletes through the MATRICES model, which in this component
		// means afterStore() wiping the types a calculation no longer is - never this path, where the
		// calculation record itself is going. Its own key onto `calculations.id` does cascade, so this
		// line is the same belt-and-braces as the rest of the list.
		$tables = array(
			'#__configbox_calculation_matrices',
			'#__configbox_calculation_matrices_data',
			'#__configbox_calculation_formulas',
			'#__configbox_calculation_codes',
		);

		foreach ($tables as $table) {
			$db->setPreparedQuery('DELETE FROM `'.$table.'` WHERE `id` IN (:ids)', array('ids' => array_map('intval', $calculationIds)));
			$db->query();
		}

	}

	function getRecordUsageInfo() {

		// Answers and calculation matrices have no title column of their own: an answer reads
		// "Question: Answer" in the editor's language, a matrix by its calculation's name.
		$db = KenedoPlatform::getDb();
		$tag = $db->getEscaped(KText::getLanguageTag());
		$answerTitle = array(
			'titleSelect'=>"CONCAT_WS(': ', NULLIF(str_q.text, ''), NULLIF(str_a.text, ''))",
			'titleJoin'=>"LEFT JOIN `#__configbox_strings` AS str_a ON str_a.key = a.id AND str_a.type = 5 AND str_a.language_tag = '".$tag."'
				LEFT JOIN `#__configbox_strings` AS str_q ON str_q.key = a.question_id AND str_q.type = 4 AND str_q.language_tag = '".$tag."'",
		);
		$matrixTitle = array(
			'titleSelect'=>'calc.name',
			'titleJoin'=>'LEFT JOIN `#__configbox_calculations` AS calc ON calc.id = a.id',
		);

		$usage = array(

			'com_configbox'=> array(

				'ConfigboxModelQuestions'=> array(
					array(
						'titleField'=>'title',
						'fkField'=>'calcmodel_id_min_val',
						'controller'=>'adminquestions',
						'name'=>KText::_('Question validation minimum value'),
					),
					array(
						'titleField'=>'title',
						'fkField'=>'calcmodel_id_max_val',
						'controller'=>'adminquestions',
						'name'=>KText::_('Question validation maximum value'),
					),
					array(
						'titleField'=>'title',
						'fkField'=>'calendar_calc_min',
						'controller'=>'adminquestions',
						'name'=>KText::_('Calendar question, earliest date'),
					),
					array(
						'titleField'=>'title',
						'fkField'=>'calendar_calc_max',
						'controller'=>'adminquestions',
						'name'=>KText::_('Calendar question, latest date'),
					),
					array(
						'titleField'=>'title',
						'fkField'=>'calcmodel_weight',
						'controller'=>'adminquestions',
						'name'=>KText::_('Question weight calculation'),
					),
					array(
						'titleField'=>'title',
						'fkField'=>'calcmodel',
						'controller'=>'adminquestions',
						'name'=>KText::_('Question price calculation'),
					),
					array(
						'titleField'=>'title',
						'fkField'=>'calcmodel_recurring',
						'controller'=>'adminquestions',
						'name'=>KText::_('Question Recurring price calculation'),
					),

				),

				'ConfigboxModelAnswers'=> array(
					$answerTitle + array(
						'titleField'=>'id',
						'fkField'=>'calcmodel',
						'controller'=>'adminanswers',
						'name'=>KText::_('Answer price calculation'),
					),
					$answerTitle + array(
						'titleField'=>'id',
						'fkField'=>'calcmodel_recurring',
						'controller'=>'adminanswers',
						'name'=>KText::_('Answer recurring price calculations'),
					),
					$answerTitle + array(
						'titleField'=>'id',
						'fkField'=>'calcmodel_weight',
						'controller'=>'adminanswers',
						'name'=>KText::_('Answer weight calculation'),
					),

				),

				// The materials list reads calculations for a row's quantity and for the dimensions
				// of a cut piece. A calculation those point at may not go.
				'ConfigboxModelBomItems'=> array(
					array(
						'titleField'=>'id',
						'fkField'=>'quantity_calculation_id',
						'controller'=>'adminbomitems',
						'name'=>KText::_('Materials row, quantity calculation'),
					),
					array(
						'titleField'=>'id',
						'fkField'=>'cut_pieces_calculation_id',
						'controller'=>'adminbomitems',
						'name'=>KText::_('Materials row, number of pieces'),
					),
					array(
						'titleField'=>'id',
						'fkField'=>'cut_length_calculation_id',
						'controller'=>'adminbomitems',
						'name'=>KText::_('Materials row, cut length'),
					),
					array(
						'titleField'=>'id',
						'fkField'=>'cut_width_calculation_id',
						'controller'=>'adminbomitems',
						'name'=>KText::_('Materials row, cut width'),
					),
				),

				'ConfigboxModelBomItemAttributes'=> array(
					array(
						'titleField'=>'id',
						'fkField'=>'calculation_id',
						'controller'=>'adminbomitems',
						'name'=>KText::_('Materials row, attribute value'),
					),
				),

				'ConfigboxModelCalcMatrices'=> array(
					$matrixTitle + array(
						'titleField'=>'id',
						'fkField'=>'column_calc_id',
						'controller'=>'admincalculations',
						'name'=>KText::_('Calculation matrix, Column parameter'),
					),
					$matrixTitle + array(
						'titleField'=>'id',
						'fkField'=>'row_calc_id',
						'controller'=>'admincalculations',
						'name'=>KText::_('Calculation matrix, Row parameter'),
					),
					$matrixTitle + array(
						'titleField'=>'id',
						'fkField'=>'calcmodel_id_multi',
						'controller'=>'admincalculations',
						'name'=>KText::_('Calculation matrix, Calculated Multiplier'),
					),
				),

			),

		);

		foreach (ConfigboxQuestionCalculatedinfo::getCalculationProperties(true) as $column) {
			$usage['com_configbox']['ConfigboxModelQuestions'][] = array(
				'titleField'=>'title',
				'fkField'=>$column,
				'controller'=>'adminquestions',
				'name'=>KText::_('CALCULATEDINFO_GROUP', 'Text with calculated values'),
			);
		}

		return $usage;

	}

}