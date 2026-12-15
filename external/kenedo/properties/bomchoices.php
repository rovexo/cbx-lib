<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The grid of a "chosen by answer" materials row: which part each answer - or each pair of answers
 * of two questions - means.
 *
 * Lives in #__configbox_bom_item_choices, one cell per (row answer, column answer), keyed by ANSWER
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
class KenedoPropertyBomchoices extends KenedoProperty {

	const TABLE = '#__configbox_bom_item_choices';

	/** The value in a form select that means "this combination needs no part". */
	const NO_PART = 'none';

	public function getStorageKind() {
		return 'derived';
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	/**
	 * One cell per answer, or per pair of answers: what the record carries, what a write replaces.
	 * @inheritDoc
	 */
	public function getApiValueSchema() {
		return array(
			'type' => 'array',
			'items' => array(
				'type' => 'object',
				'properties' => array(
					'row_answer_id'    => array('type' => 'integer', 'description' => 'An answer of the row question (`row_question_id`).'),
					'column_answer_id' => array('type' => 'integer', 'description' => 'An answer of the column question (`column_question_id`), or 0 when the row has none.'),
					'part_id'          => array('type' => array('integer', 'null'), 'description' => 'The part this combination needs, or null for "no part needed". A combination with no cell at all is undecided.'),
				),
				'required' => array('row_answer_id', 'column_answer_id', 'part_id'),
				'additionalProperties' => false,
			),
		);
	}

	public function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/bom.css');
	}

	/**
	 * The stored cells of a row.
	 *
	 * @param int $rowId
	 * @return array[] [{row_answer_id, column_answer_id, part_id}], in row-answer, column-answer order
	 */
	public static function getCells($rowId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `y` AS `row_answer_id`, `x` AS `column_answer_id`, `part_id` FROM `".self::TABLE."` WHERE `bom_item_id` = ".intval($rowId)." ORDER BY `y` ASC, `x` ASC");

		$cells = array();

		foreach ($db->loadAssocList() ?: array() as $cell) {
			$cells[] = array(
				'row_answer_id'    => (int) $cell['row_answer_id'],
				'column_answer_id' => (int) $cell['column_answer_id'],
				'part_id'          => ($cell['part_id'] === null) ? null : (int) $cell['part_id'],
			);
		}

		return $cells;

	}

	public function appendDataForGetRecord(&$data) {

		if (!isset($data->{$this->propertyName})) {
			$key = $this->model->getTableKey();
			$data->{$this->propertyName} = !empty($data->{$key}) ? self::getCells((int) $data->{$key}) : array();
		}

		parent::appendDataForGetRecord($data);

	}

	function getOutputValueFromRecordData($record) {
		return isset($record->{$this->propertyName}) && is_array($record->{$this->propertyName}) ? $record->{$this->propertyName} : array();
	}

	/**
	 * From the admin form: choices[<row answer id>][<column answer id>] = '' | 'none' | <part id>.
	 * From the API: a list of {row_answer_id, column_answer_id, part_id}. Absent: no instruction.
	 */
	function getDataFromRequest(&$data) {

		$raw = KRequest::getVar($this->propertyName, null, 'METHOD', 'raw');

		if ($raw === null) {
			return;
		}

		if (!is_array($raw)) {
			$data->{$this->propertyName} = array();
			return;
		}

		$cells = array();

		// The API's list form: numerically keyed, each entry a cell.
		$isList = (count($raw) === 0) || array_keys($raw) === range(0, count($raw) - 1);

		if ($isList && (count($raw) === 0 || is_array(reset($raw)) && array_key_exists('row_answer_id', (array) reset($raw)))) {

			foreach ($raw as $cell) {
				$cell = (array) $cell;
				$cells[] = array(
					'row_answer_id'    => (int) ($cell['row_answer_id'] ?? 0),
					'column_answer_id' => (int) ($cell['column_answer_id'] ?? 0),
					'part_id'          => (isset($cell['part_id']) && $cell['part_id'] !== null && $cell['part_id'] !== '') ? (int) $cell['part_id'] : null,
				);
			}

		}
		else {

			// The form's grid. '' is an undecided cell and stores nothing.
			foreach ($raw as $rowAnswerId => $columns) {

				if (!is_array($columns)) {
					continue;
				}

				foreach ($columns as $columnAnswerId => $value) {

					$value = trim((string) $value);

					if ($value === '') {
						continue;
					}

					$cells[] = array(
						'row_answer_id'    => (int) $rowAnswerId,
						'column_answer_id' => (int) $columnAnswerId,
						'part_id'          => ($value === self::NO_PART) ? null : (int) $value,
					);

				}

			}

		}

		$data->{$this->propertyName} = $cells;

	}

	/**
	 * Every cell names an answer of the row's axis question(s) and a part the catalogue has.
	 */
	function check($data) {

		if (!isset($data->{$this->propertyName}) || !is_array($data->{$this->propertyName})) {
			return true;
		}

		$cells = $data->{$this->propertyName};

		if (!count($cells)) {
			return true;
		}

		$rowAnswers = self::getAnswerIdsOfQuestion(!empty($data->row_question_id) ? (int) $data->row_question_id : 0);
		$columnAnswers = self::getAnswerIdsOfQuestion(!empty($data->column_question_id) ? (int) $data->column_question_id : 0);

		$partIds = array();

		foreach ($cells as $cell) {

			if (!in_array((int) $cell['row_answer_id'], $rowAnswers, true)) {
				throw KenedoValidationException::forProperty($this, KText::sprintf('The grid names answer %s, which is not an answer of the row question.', $cell['row_answer_id']));
			}

			if (!empty($data->column_question_id)) {
				if (!in_array((int) $cell['column_answer_id'], $columnAnswers, true)) {
					throw KenedoValidationException::forProperty($this, KText::sprintf('The grid names answer %s, which is not an answer of the column question.', $cell['column_answer_id']));
				}
			}
			elseif ((int) $cell['column_answer_id'] !== 0) {
				throw KenedoValidationException::forProperty($this, KText::_('The grid has column cells, but the row has no column question.'));
			}

			if ($cell['part_id'] !== null) {
				$partIds[(int) $cell['part_id']] = true;
			}

		}

		if (count($partIds)) {

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `id` FROM `#__configbox_parts` WHERE `id` IN (:ids)", array('ids' => array_keys($partIds)));
			$known = array_map('intval', $db->loadResultList() ?: array());

			foreach (array_keys($partIds) as $partId) {
				if (!in_array($partId, $known, true)) {
					throw KenedoValidationException::forProperty($this, KText::sprintf('The grid names part ID %s, which the catalogue does not have.', $partId));
				}
			}

		}

		return true;

	}

	/**
	 * Replaces the stored cells with the submitted ones. Runs inside the model's transaction, after
	 * the base row exists.
	 */
	function store(&$data) {

		if (!isset($data->{$this->propertyName}) || !is_array($data->{$this->propertyName})) {
			return true;
		}

		$rowId = (int) $data->{$this->model->getTableKey()};

		self::writeCells($rowId, $data->{$this->propertyName});

		unset($data->{$this->propertyName});

		return true;

	}

	/**
	 * @param int $rowId
	 * @param array[] $cells
	 * @return void
	 */
	public static function writeCells($rowId, array $cells) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("DELETE FROM `".self::TABLE."` WHERE `bom_item_id` = ".intval($rowId));
		$db->query();

		$seen = array();

		foreach ($cells as $cell) {

			$key = (int) $cell['row_answer_id'].'|'.(int) $cell['column_answer_id'];

			if (isset($seen[$key])) {
				continue;
			}

			$seen[$key] = true;

			$row = new stdClass();
			$row->bom_item_id = $rowId;
			$row->y = (int) $cell['row_answer_id'];
			$row->x = (int) $cell['column_answer_id'];
			$row->part_id = ($cell['part_id'] === null) ? NULL : (int) $cell['part_id'];
			$db->insertObject(self::TABLE, $row);

		}

	}

	/**
	 * A product copy: the cells travel verbatim; the answers they name are re-aimed by the row
	 * model once the copy's id map is complete.
	 */
	function copy($data, $newId, $oldId) {
		self::writeCells((int) $newId, self::getCells((int) $oldId));
		return true;
	}

	function delete($id, $tableName) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("DELETE FROM `".self::TABLE."` WHERE `bom_item_id` = ".intval($id));
		$db->query();
		return true;
	}

	/**
	 * For a product transfer: the parts the cells name are references OUT of the package, matched
	 * on the target by part number. The answers point INTO it and are not references here - the
	 * package owns them, and pass two re-aims them.
	 */
	function getExportReference($record) {

		$cells = $record->{$this->propertyName} ?? array();
		$ids = array();

		foreach ((array) $cells as $cell) {
			$cell = (array) $cell;
			if (!empty($cell['part_id'])) {
				$ids[(int) $cell['part_id']] = true;
			}
		}

		if (!count($ids)) {
			return NULL;
		}

		return array(
			'model'        => 'ConfigboxModelParts',
			'modelMethod'  => 'getRecords',
			'isMulti'      => true,
			'ownsValue'    => true,
			'ids'          => array_keys($ids),
			'id'           => NULL,
			'keyField'     => 'id',
			'displayKey'   => 'part_number',
			'displayValue' => NULL,
			'isPseudo'     => false,
			'required'     => false,
		);

	}

	/**
	 * Pass one of an import: the parts, from what validation resolved by part number. A part the
	 * target does not have takes its cell out - an undecided cell is reported by the check, a wrong
	 * part would not be.
	 * @inheritDoc
	 */
	public function applyResolvedTransferReferences($data, array $reference, array $resolvedById) {

		if (!isset($data->{$this->propertyName}) || !is_array($data->{$this->propertyName})) {
			return;
		}

		$kept = array();

		foreach ($data->{$this->propertyName} as $cell) {

			$cell = (array) $cell;

			if (!empty($cell['part_id'])) {

				if (!isset($resolvedById[(int) $cell['part_id']])) {
					ConfigboxProductTransferHelper::logProblem('Product import: a grid cell of a materials row names part #'.(int) $cell['part_id'].', which this install does not have. The cell is left undecided.');
					continue;
				}

				$cell['part_id'] = (int) $resolvedById[(int) $cell['part_id']];

			}

			$kept[] = $cell;

		}

		$data->{$this->propertyName} = $kept;

	}

	/**
	 * Pass two of an import: the answers, now that the imported ones have ids.
	 * @inheritDoc
	 */
	public function remapTransferReferences($newId, $value, array $copyIds, array $resolvedReferences) {

		$cells = self::getCells((int) $newId);

		if (!count($cells)) {
			return;
		}

		foreach ($cells as &$cell) {
			$cell['row_answer_id'] = (int) KenedoModel::getCopiedId($copyIds, 'answers', $cell['row_answer_id']);
			if ($cell['column_answer_id']) {
				$cell['column_answer_id'] = (int) KenedoModel::getCopiedId($copyIds, 'answers', $cell['column_answer_id']);
			}
		}
		unset($cell);

		self::writeCells((int) $newId, $cells);

	}

	/**
	 * @param int $questionId
	 * @return int[]
	 */
	public static function getAnswerIdsOfQuestion($questionId) {

		if (!$questionId) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__configbox_answers` WHERE `question_id` = ".intval($questionId)." ORDER BY `ordering` ASC, `id` ASC");

		return array_map('intval', $db->loadResultList() ?: array());

	}

	/**
	 * The answers of a question as id => name, in ordering - for the grid's axes.
	 *
	 * @param int $questionId
	 * @return string[]
	 */
	public static function getAnswerNamesOfQuestion($questionId) {

		if (!$questionId) {
			return array();
		}

		$db = KenedoPlatform::getDb();

		if (CbSettings::getInstance()->get('use_internal_answer_names')) {
			$db->setQuery("SELECT `id`, `internal_name` AS `title` FROM `#__configbox_answers` WHERE `question_id` = ".intval($questionId)." ORDER BY `ordering` ASC, `id` ASC");
		}
		else {
			$db->setQuery("
				SELECT `answer`.`id`, COALESCE(NULLIF(`s`.`text`, ''), `answer`.`internal_name`) AS `title`
				FROM `#__configbox_answers` AS `answer`
				LEFT JOIN `#__configbox_strings` AS `s` ON `s`.`key` = `answer`.`id` AND `s`.`type` = 5 AND `s`.`language_tag` = '".$db->getEscaped(KText::getLanguageTag())."'
				WHERE `answer`.`question_id` = ".intval($questionId)."
				ORDER BY `answer`.`ordering` ASC, `answer`.`id` ASC
			");
		}

		$names = array();

		foreach ($db->loadAssocList() ?: array() as $answer) {
			$names[(int) $answer['id']] = (string) $answer['title'];
		}

		return $names;

	}

}
