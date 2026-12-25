<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The BODY of a calculation - its formula, its matrix (axes, settings and cells) or its code - as
 * one field of the calculation record, in the calculation authoring vocabulary.
 *
 * WHY A FIELD AND NOT A SECOND ENDPOINT. A calculation without its body prices nothing, and a client
 * creating a matrix wants to send the table WITH it - one request, one transaction: a refused cell
 * leaves no half-made calculation behind. Declared as a property, the shape reaches the read and
 * write JSON schemas, the TypeScript types, the PHP stubs, the OpenAPI document, the API reference
 * and the Postman collection through the type generator like every other field.
 *
 * No column. The value lives in the type's own tables (#__configbox_calculation_formulas, _matrices
 * and _matrices_data, _codes), read and written by ConfigboxCalculationAuthoringHelper:
 *
 *   read   {"formula": {"terms": [ … ]}}  |  {"matrix": {rows, columns, lookup, …, cells}}  |
 *          {"code": {"code": "A * 2", "questions": {"a": 11, …}}}   - NULL while there is no body
 *   write  the same shape, keyed by the calculation's type. Not sent: the body stays as it is.
 *
 * Not on the admin form - the calculation form edits the body with its own editors (the matrix grid,
 * the formula editor, the code field), which post under their own names. This field is for the API.
 *
 * A CODE body is PHP the engine evaluates and needs code:write; the entity pipeline cannot see a
 * token, so it is refused unless the transport has said the caller may (see
 * ConfigboxCalculationAuthoringHelper::allowCodeBodies()).
 *
 * @see ConfigboxCalculationAuthoringHelper
 * @see docs/technical/com_configbox_entity_api.md (Calculation bodies)
 */
class KenedoPropertyCalculationbody extends KenedoProperty {

	/**
	 * @return array
	 */
	public function getApiValueSchema() {

		$terms = array(
			'type' => 'array',
			'description' => 'The terms, in order. Each is one of {"number": "1.5"}, {"operator": "+"|"-"|"*"|"/"}, '
				.'{"question": <id>, "field": "selected", "answerId": <id>, "fallback": "0"}, {"calculation": <id>}, '
				.'{"customerGroup": "<field>"}, {"function": "round", "parameters": [[<terms>], …]}, {"group": [<terms>]} '
				.'(brackets) or {"term": "<TermType>", …} for a custom term type.',
			'items' => array('type' => 'object', 'additionalProperties' => true, 'description' => 'One term - its keys depend on its kind (see the list above).'),
		);

		$axis = array(
			'type' => array('object', 'null'),
			'description' => 'What the coordinates on this axis are compared with: {"question": <id>} (the customer\'s answer id, '
				.'or the number typed into a question without answers), {"calculation": <id>} (its result), or null for no axis.',
			'properties' => array(
				'question' => array('type' => 'integer', 'description' => 'A question of the same product that can carry an axis.'),
				'calculation' => array('type' => 'integer', 'description' => 'Another calculation of the same product.'),
			),
		);

		return array(
			'type' => array('object', 'null'),
			'description' => 'The calculation\'s body, keyed by its `type`: {"formula": …}, {"matrix": …} or {"code": …}. '
				.'NULL while it has none. Sent on a create or an update, it replaces the body in the same transaction '
				.'as the record (a refused body stores nothing); left out, the body stays as it is.',
			'examples' => array(
				array('matrix' => array(
					'rows' => array('question' => 11), 'columns' => array('question' => 12), 'lookup' => 'nextHigher',
					'cells' => array(
						array('row' => 501, 'column' => 100, 'value' => 10), array('row' => 501, 'column' => 200, 'value' => 20),
						array('row' => 502, 'column' => 100, 'value' => 30), array('row' => 502, 'column' => 200, 'value' => 60),
					),
				)),
				array('formula' => array('terms' => array(
					array('question' => 12), array('operator' => '*'), array('number' => '0.5'), array('operator' => '+'), array('calculation' => 88),
				))),
				array('code' => array('code' => ' A * 2 ', 'questions' => array('a' => 12))),
			),
			'properties' => array(
				'formula' => array(
					'type' => 'object',
					'description' => 'A formula in the authoring vocabulary. A stored formula the vocabulary cannot express '
						.'reads as {"raw": "<stored JSON>", "reason": "…"} and may be sent back that way.',
					'properties' => array(
						'terms' => $terms,
						'raw' => array('type' => 'string', 'description' => 'The stored term list as a JSON string - what a read returns when the friendly form would lose something.'),
						'reason' => array('type' => 'string', 'description' => 'Why a read returned `raw`.'),
					),
				),
				'matrix' => array(
					'type' => 'object',
					'description' => 'A lookup table. A key left out keeps what is stored (or the default on a new matrix); '
						.'`cells: []` clears the table.',
					'properties' => array(
						'rows' => $axis,
						'columns' => $axis,
						'lookup' => array('type' => 'string', 'enum' => array('exact', 'nextHigher', 'nextLower'), 'default' => 'nextHigher',
							'description' => 'How a value between two coordinates is resolved. `nextHigher`/`nextLower` need a value axis '
								.'(a question the customer types a number into, or a calculation); an answer axis takes `exact`.'),
						'round' => array('type' => array('integer', 'null'), 'minimum' => 0, 'default' => 1,
							'description' => 'With `exact`: the customer\'s value is rounded to this step first (1 = whole units, 10 = tens).'),
						'multiplicator' => array('type' => 'number', 'default' => 1, 'description' => 'Fixed factor applied to the looked-up value.'),
						'quantityQuestion' => array('type' => array('integer', 'null'), 'description' => 'A question the customer types a number into; its value multiplies the result. null clears it.'),
						'multiplierCalculation' => array('type' => array('integer', 'null'), 'description' => 'A calculation whose result multiplies the result. null clears it.'),
						'cells' => array(
							'type' => 'array',
							'description' => 'The table. On an answer axis a coordinate is one of the question\'s answer ids; on a value axis a '
								.'whole-number threshold; with no axis 0 (or left out). One cell per coordinate pair. A matched cell of 0 counts '
								.'as "no price" and the lookup moves on.',
							'items' => array(
								'type' => 'object',
								'required' => array('value'),
								'properties' => array(
									'row' => array('type' => 'integer', 'description' => 'Coordinate on the rows axis.'),
									'column' => array('type' => 'integer', 'description' => 'Coordinate on the columns axis.'),
									'value' => array('type' => array('number', 'string'), 'description' => 'The value of the cell. Read back as a decimal string.'),
								),
							),
						),
					),
				),
				'code' => array(
					'type' => 'object',
					'description' => 'PHP the engine evaluates as ONE expression (it wraps it in `return ( … );`). Writing it needs the '
						.'`code:write` scope on top of `catalog:write`.',
					'required' => array('code'),
					'properties' => array(
						'code' => array('type' => 'string', 'description' => 'An expression, e.g. "A * 2" - the placeholders A-D need a space on each side.'),
						'questions' => array(
							'type' => 'object',
							'description' => 'Which question each placeholder stands for: {"a": <id>, "b": <id>, "c": <id>, "d": <id>}; 0 for unused.',
							'properties' => array(
								'a' => array('type' => 'integer', 'description' => 'Question id for the placeholder A.'),
								'b' => array('type' => 'integer', 'description' => 'Question id for the placeholder B.'),
								'c' => array('type' => 'integer', 'description' => 'Question id for the placeholder C.'),
								'd' => array('type' => 'integer', 'description' => 'Question id for the placeholder D.'),
							),
						),
					),
				),
			),
		);

	}

	/**
	 * On records, not a column of the model's table.
	 * @return string
	 */
	public function getStorageKind() {
		return 'derived';
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	public function getWheres($filters) {
		return array();
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	/**
	 * The body, read from its type's tables. Only on a record read - the engine reads calculations
	 * through the runtime cache, never through this model.
	 *
	 * @param object $data
	 */
	public function appendDataForGetRecord(&$data) {

		if (empty($data->id) || empty($data->type)) {
			$data->{$this->propertyName} = null;
			return;
		}

		$data->{$this->propertyName} = ConfigboxCalculationAuthoringHelper::readBody((int) $data->id, (string) $data->type);

	}

	public function appendDataForPostCaching(&$data) {
	}

	/**
	 * The entity API seeds the request with the decoded JSON body, so the value arrives as an array.
	 * Nothing sent (or an empty string, which an HTML form would post) means "leave the body alone".
	 *
	 * @param object $data
	 */
	function getDataFromRequest(&$data) {

		$value = KRequest::getVar($this->propertyName, NULL, 'METHOD');

		if ($value === NULL || (is_string($value) && trim($value) === '')) {
			$data->{$this->propertyName} = NULL;
			return;
		}

		if (is_string($value)) {
			$decoded = json_decode($value, true);
			$value = (json_last_error() === JSON_ERROR_NONE) ? $decoded : $value;
		}

		$data->{$this->propertyName} = $value;

	}

	/**
	 * The body this save is to write, or NULL for "leave it as it is".
	 *
	 * `{"formula": null}` is what appendDataForGetRecord() reads for an empty stored formula - one saved from
	 * the editor with nothing on its canvas. An update seeds the request with the stored record's fields that
	 * were not sent (KenedoController::seedRequestFromExistingRecord()), and the admin form never posts
	 * `body` - so without this, the next save from the formula editor sent that empty body back and was
	 * refused with "A formula needs at least one term", and the terms on the canvas were lost.
	 *
	 * @param object $data
	 * @return array|string|null
	 */
	protected function getBodyToWrite($data) {

		$body = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : NULL;

		if (is_array($body) && count($body) === 1 && isset($data->type) && array_key_exists((string) $data->type, $body) && $body[(string) $data->type] === NULL) {
			return NULL;
		}

		return $body;

	}

	/**
	 * Every check of the body, before anything is stored - so a create with a bad body never makes
	 * the calculation.
	 *
	 * @param object $data
	 * @return bool
	 * @throws KenedoValidationException
	 */
	function check($data) {

		$body = $this->getBodyToWrite($data);

		if ($body === NULL) {
			return true;
		}

		if (!is_array($body)) {
			throw KenedoValidationException::forProperty($this, 'The body must be an object keyed by the calculation\'s type: {"formula": …}, {"matrix": …} or {"code": …}.');
		}

		$type = isset($data->type) ? (string) $data->type : '';

		if ($type === 'code' && !ConfigboxCalculationAuthoringHelper::codeBodiesAllowed()) {
			throw KenedoValidationException::forProperty($this, 'Writing a code calculation is running PHP on this server, and needs the "code:write" scope on top of catalog:write. Over MCP, use cbx_set_calculation.');
		}

		$issues = ConfigboxCalculationAuthoringHelper::validateBody($type, $body, isset($data->product_id) ? (int) $data->product_id : 0, isset($data->id) ? (int) $data->id : 0);

		if ($issues) {
			throw ConfigboxCalculationAuthoringHelper::validationException($issues);
		}

		return true;

	}

	/**
	 * Writes the body for the record just stored (its id is set by now, also on an insert).
	 *
	 * @param object $data
	 * @return bool
	 */
	function store(&$data) {

		$body = $this->getBodyToWrite($data);
		unset($data->{$this->propertyName});

		if ($body === NULL) {
			return true;
		}

		ConfigboxCalculationAuthoringHelper::writeBody((int) $data->id, (string) $data->type, (int) $data->product_id, $body);
		ConfigboxCacheHelper::purgeCache();

		return true;

	}

	/** Not on the admin form: the calculation form has its own body editors. */
	function getBodyAdmin() {
		return '';
	}

	function usesWrapper() {
		return false;
	}

	function getCellContentInListingTable($record) {
		return '';
	}

	function getOutputValueFromRecordData($record) {
		return '';
	}

}
