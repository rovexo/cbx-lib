<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Translates ConfigBox calculations between storage and a form a program can author - the
 * CALCULATION AUTHORING VOCABULARY, shared by every surface that writes a calculation body.
 *
 * A calculation is a named, product-scoped number the engine can evaluate — the price of a question,
 * a weight, a bound on an input, a term inside a rule. There are THREE kinds and they share almost
 * nothing but the parent row:
 *
 *   formula  a sequence of terms, evaluated as an expression      #__configbox_calculation_formulas
 *   matrix   a lookup table with a row and a column parameter     #__configbox_calculation_matrices (+_data)
 *   code     PHP, eval'd                                          #__configbox_calculation_codes
 *
 * The parent (`#__configbox_calculations`: name, product_id, type) has ordinary property
 * definitions. The three bodies do not: their models are bespoke, the formula one has no property
 * metadata at all, and the stored formula is a token stream with positional traps. So a body is
 * written in this vocabulary and translated here, once:
 *
 *   | Surface                  | How it reaches this class                                       |
 *   |--------------------------|-----------------------------------------------------------------|
 *   | REST /cbx-api/v1/calculation | the `body` field (KenedoPropertyCalculationbody), on POST and PATCH, read on GET |
 *   | MCP                      | cbx_get_calculation / cbx_set_calculation (read() / write())    |
 *   | in-process / sample data | write() directly                                                |
 *
 * Until 3.8.160 this was ConfigboxMcpCalculationsHelper; that name remains as a deprecated subclass.
 *
 * VALIDATION IS THE ADMIN'S. A matrix row is checked by ConfigboxModelCalcMatrices::validateData()
 * (which axis questions may carry an axis, from stored data) and its cells are stored by the same
 * model method the admin form uses (storeCells()); a code body is parsed the way the engine will
 * wrap it. validateBody() runs every check without writing, so a create can refuse before anything
 * exists.
 *
 * @see ConfigboxRuleAuthoringHelper  the same shape of problem, for rules
 * @see ConfigboxCalculation          the engine that evaluates all three
 * @see KenedoPropertyCalculationbody the `body` field of the calculation entity
 */
class ConfigboxCalculationAuthoringHelper {

	/**
	 * Whether the current caller may write CODE bodies through the calculation entity's `body` field.
	 *
	 * FAIL CLOSED. A code body is PHP the engine evaluates; writing one needs `code:write` on top of
	 * `catalog:write` (rule 4 of the scope vocabulary). The entity pipeline cannot see the caller's
	 * token, so the transport says so: the REST controller switches this on for a token that carries
	 * code:write. Every other way into the entity pipeline (the MCP generic entity tools, an admin
	 * form) leaves it off, and a code body sent there is refused - cbx_set_calculation has its own
	 * code:write check.
	 *
	 * @var bool
	 */
	protected static $codeBodiesAllowed = false;

	/**
	 * @param bool $allowed
	 */
	public static function allowCodeBodies($allowed) {
		self::$codeBodiesAllowed = (bool) $allowed;
	}

	/** @return bool */
	public static function codeBodiesAllowed() {
		return self::$codeBodiesAllowed;
	}

	/**
	 * Why the engine could not evaluate this code, or '' when it can. For the code calculation model's
	 * own validateData(), so a code row stored through the entity API is parsed like a body.
	 *
	 * @param string $rawCode
	 * @return string
	 */
	public static function getCodeProblem($rawCode) {
		try {
			self::assertCodeIsAnExpression((string) $rawCode);
		}
		catch (Exception $e) {
			return $e->getMessage();
		}
		return '';
	}

	/** Arithmetic the formula evaluator accepts as an `operator` term. */
	public static function getOperators() {
		return array('+', '-', '*', '/');
	}

	/** Lookup modes of a matrix, by their stored `lookup_value`. */
	public static function getLookupModes() {
		return array(
			0 => 'exact',
			1 => 'nextHigher',
			2 => 'nextLower',
		);
	}

	/**
	 * The fields a `question` term can read on a question, as the question's type declares them for
	 * formulas: the entry of a question without answers, its price, weight and custom fields, the
	 * chosen answer's base price and weight, and a composite type's members (a dimensions question's
	 * area, a quantities question's price total).
	 *
	 * Empty when the question cannot be loaded from the runtime cache.
	 *
	 * @param int $questionId
	 * @return ConfigboxQuestionField[]
	 * @see ConfigboxQuestion::getCalcFields()
	 */
	public static function getQuestionFields($questionId) {

		try {
			return ConfigboxQuestion::getQuestion((int) $questionId)->getCalcFields();
		}
		catch (Exception $e) {
			return array();
		}

	}

	/**
	 * Every calculation term type this install has — built-in and custom.
	 *
	 * Custom terms are discovered at runtime from the customization folder, exactly like custom rule
	 * conditions. `operator` and `number` are structural and expressed by their own vocabulary forms.
	 *
	 * @return string[]
	 */
	public static function getTermTypeNames() {

		$names = ConfigboxCalcTerm::getTermTypeNames();

		return array_values(array_filter($names, function($name) {
			return !in_array(strtolower($name), array('operator', 'number'), true);
		}));

	}

	// ---------------------------------------------------------------------------------------------
	// Formula: authoring form <-> stored terms
	// ---------------------------------------------------------------------------------------------

	/**
	 * Turns the authoring form into the JSON a formula stores.
	 *
	 * THE STORED SHAPE IS FLAT, and that is not a style choice. A term is `{"type":…, …fields}`. There
	 * is also a LEGACY shape that nests the fields under `data`, and the evaluator still accepts it —
	 * `ConfigboxCalculation::getTermsCode()` flattens `data` into the top level before dispatching.
	 * But the REFERENCE SCANNERS do not: `scanTermsForQuestion()` hands the raw term to
	 * `containsQuestionId()`, which reads `$termData['questionId']` directly. So a formula stored in
	 * the legacy shape evaluates correctly and is invisible to "is this question still in use?" —
	 * meaning the question it depends on can be deleted out from under it.
	 *
	 * Emitting flat is therefore the only shape that is right for both.
	 *
	 * @param mixed    $vocabulary  {terms:[…]} or {raw:"…"} or null
	 * @param int|null $productId   for validating referenced questions
	 * @return array{json:string, errors:string[]}
	 */
	public static function encodeFormula($vocabulary, $productId = null) {

		$errors = array();

		if ($vocabulary === null || $vocabulary === '' || $vocabulary === array()) {
			return array('json' => '', 'errors' => $errors);
		}

		if (is_array($vocabulary) && isset($vocabulary['raw'])) {
			// The stored form handed through - what decodeFormula() returns for a formula this
			// vocabulary cannot express. It still has to BE a term list: anything else is stored,
			// evaluates to nothing and is invisible to the reference scanners.
			$decoded = json_decode((string) $vocabulary['raw'], true);
			if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded) || ($decoded && array_keys($decoded) !== range(0, count($decoded) - 1))) {
				return array('json' => '', 'errors' => array('"raw" must be the stored formula: a JSON array of terms, as a string.'));
			}
			return array('json' => (string) $vocabulary['raw'], 'errors' => $errors);
		}

		if (!is_array($vocabulary) || !isset($vocabulary['terms'])) {
			return array('json' => '', 'errors' => array('A formula must be {"terms": [ … ]}.'));
		}

		$terms = self::encodeTerms($vocabulary['terms'], $productId, $errors);

		if (count($errors)) {
			return array('json' => '', 'errors' => $errors);
		}

		return array('json' => json_encode($terms, JSON_UNESCAPED_SLASHES), 'errors' => $errors);

	}

	/**
	 * @param array    $terms
	 * @param int|null $productId
	 * @param string[] $errors  by reference
	 * @return array[]
	 */
	protected static function encodeTerms($terms, $productId, &$errors) {

		if (!is_array($terms) || !count($terms)) {
			$errors[] = 'A formula needs at least one term.';
			return array();
		}

		$out = array();

		foreach ($terms as $term) {

			if (!is_array($term)) {
				$errors[] = 'Every term must be an object.';
				continue;
			}

			// A group becomes a bracket: a bare nested array, which is how the evaluator recurses.
			if (array_key_exists('group', $term)) {
				$out[] = self::encodeTerms($term['group'], $productId, $errors);
				continue;
			}

			$encoded = self::encodeTerm($term, $productId, $errors);

			if ($encoded !== null) {
				$out[] = $encoded;
			}

		}

		return $out;

	}

	/**
	 * @param array    $term
	 * @param int|null $productId
	 * @param string[] $errors  by reference
	 * @return array|null
	 */
	protected static function encodeTerm($term, $productId, &$errors) {

		if (array_key_exists('operator', $term)) {

			$operator = (string) $term['operator'];

			if (!in_array($operator, self::getOperators(), true)) {
				$errors[] = 'Unknown operator "' . $operator . '". Use one of: ' . implode(', ', self::getOperators()) . '.';
				return null;
			}

			return array('type' => 'operator', 'value' => $operator);

		}

		if (array_key_exists('number', $term)) {
			return array('type' => 'number', 'value' => (string) $term['number']);
		}

		if (array_key_exists('question', $term)) {

			$questionId = (int) $term['question'];

			if ($productId !== null && ConfigboxMcpRulesHelper::getProductOfQuestion($questionId) !== (int) $productId) {
				$errors[] = 'Question ' . $questionId . ' belongs to a different product. A calculation can only '
					. 'reference questions of its own product.';
				return null;
			}

			$field = isset($term['field']) ? (string) $term['field'] : 'selected';
			$answerId = (isset($term['answerId']) && $term['answerId'] !== '' && $term['answerId'] !== null) ? (int) $term['answerId'] : null;

			// The question's type says which fields a formula can read; when the question can be
			// loaded, an unknown field is refused here rather than stored and evaluated as 0.
			$fields = self::getQuestionFields($questionId);

			if (count($fields)) {

				$declared = false;
				$known = array();

				foreach ($fields as $candidate) {
					$known[] = $candidate->key . (($candidate->answerId !== null) ? ' (answerId ' . $candidate->answerId . ')' : '');
					if ($candidate->key === $field && ($answerId === null || (int) $candidate->answerId === $answerId)) {
						$declared = true;
					}
				}

				if (!$declared) {
					$errors[] = 'Question ' . $questionId . ' has no formula field "' . $field . '"' . (($answerId !== null) ? ' for answer ' . $answerId : '') . '. Its fields: ' . implode(', ', array_unique($known)) . '.';
					return null;
				}

			}

			$out = array(
				'type'          => 'QuestionProperty',
				'questionId'    => (int) $questionId,
				'field'         => $field,
				// The engine substitutes this when the question has no usable value; without it an
				// unanswered question makes the whole expression non-numeric.
				'fallbackValue' => isset($term['fallback']) ? (string) $term['fallback'] : '0',
			);

			if ($answerId !== null) {
				$out['answerId'] = $answerId;
			}

			return $out;

		}

		if (array_key_exists('calculation', $term)) {

			$referenced = (int) $term['calculation'];

			// A missing or foreign calculation evaluates to 0 without a word - refuse it here, where
			// the author can still see which term it was.
			if ($productId !== null) {
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("SELECT `product_id` FROM `#__configbox_calculations` WHERE `id` = :id", array('id' => $referenced));
				$owner = $db->loadResult();
				if ($owner === null || $owner === false) {
					$errors[] = 'Calculation ' . $referenced . ' does not exist.';
					return null;
				}
				if ((int) $owner !== (int) $productId) {
					$errors[] = 'Calculation ' . $referenced . ' belongs to a different product. A formula can only use calculations of its own product.';
					return null;
				}
			}

			return array('type' => 'Calculation', 'value' => (string) $referenced);
		}

		if (array_key_exists('customerGroup', $term)) {
			return array(
				'type'      => 'CustomerGroup',
				'fieldName' => (string) $term['customerGroup'],
				'value'     => isset($term['value']) ? (string) $term['value'] : '',
			);
		}

		if (array_key_exists('function', $term)) {

			$name = (string) $term['function'];
			$functions = self::getFunctionNames();

			if (!in_array($name, $functions, true)) {
				$errors[] = 'Unknown function "' . $name . '". Available: ' . implode(', ', $functions) . '.';
				return null;
			}

			// Each parameter is itself a term list, so a function argument can be any expression.
			$parameters = array();

			if (!empty($term['parameters']) && is_array($term['parameters'])) {
				foreach ($term['parameters'] as $parameter) {
					$parameters[] = self::encodeTerms($parameter, $productId, $errors);
				}
			}

			return array('type' => 'Function', 'name' => $name, 'parameters' => $parameters);

		}

		// The escape hatch, same as rules': any term type by name, its fields passed verbatim. Custom
		// terms live in the customization folder and declare their own fields, which this server can
		// name but not describe.
		if (array_key_exists('term', $term)) {

			$type = (string) $term['term'];

			if (!in_array($type, ConfigboxCalcTerm::getTermTypeNames(), true)) {
				$errors[] = 'Unknown term type "' . $type . '". Available: ' . implode(', ', ConfigboxCalcTerm::getTermTypeNames()) . '.';
				return null;
			}

			$out = array('type' => $type);

			foreach ($term as $key => $value) {
				if ($key !== 'term') {
					$out[$key] = is_array($value) ? $value : (string) $value;
				}
			}

			return $out;

		}

		$errors[] = 'A term needs one of "number", "operator", "question", "calculation", "customerGroup", '
			. '"function", "group", or "term" (the generic form). Got: ' . implode(', ', array_keys($term)) . '.';

		return null;

	}

	/**
	 * Reads a stored formula back into the authoring form, when that is provably lossless.
	 *
	 * Same invariant as rules: decode, re-encode, compare MEANING. A formula this vocabulary cannot
	 * express comes back as `{raw, reason}` and round-trips untouched.
	 *
	 * The comparison has to normalise the legacy `data` nesting, or every formula written by the
	 * admin editor — which still emits it — would come back raw.
	 *
	 * @param string $storedJson
	 * @return array|null
	 */
	public static function decodeFormula($storedJson) {

		$storedJson = (string) $storedJson;

		if ($storedJson === '' || $storedJson === '[]') {
			return null;
		}

		$terms = json_decode($storedJson, true);

		if (!is_array($terms) || !count($terms)) {
			return array('raw' => $storedJson, 'reason' => 'This formula is not readable JSON.');
		}

		$decoded = self::decodeTerms($terms);

		if ($decoded === null) {
			return array(
				'raw'    => $storedJson,
				'reason' => 'This formula uses a structure the authoring vocabulary cannot express. '
					. 'Send it back unchanged to keep it.',
			);
		}

		$vocabulary = array('terms' => $decoded);

		$reencoded = self::encodeFormula($vocabulary, null);

		if (count($reencoded['errors']) || !self::formulasAreEquivalent($reencoded['json'], $storedJson)) {
			return array(
				'raw'    => $storedJson,
				'reason' => 'Re-encoding this formula would change its meaning, so it is returned as stored. '
					. 'Send it back unchanged to keep it.',
			);
		}

		return $vocabulary;

	}

	/**
	 * @param array[] $terms
	 * @return array[]|null
	 */
	protected static function decodeTerms($terms) {

		$out = array();

		foreach ($terms as $term) {

			if (!is_array($term)) {
				return null;
			}

			// A bracket.
			if (!isset($term['type'])) {

				$nested = self::decodeTerms($term);

				if ($nested === null) {
					return null;
				}

				$out[] = array('group' => $nested);
				continue;

			}

			// Legacy shape: fields nested under `data`. Flatten before reading, the way the evaluator
			// does, so an editor-written formula decodes like any other.
			if (!empty($term['data']) && is_array($term['data'])) {
				foreach ($term['data'] as $key => $value) {
					$term[$key] = $value;
				}
				unset($term['data']);
			}

			$decoded = self::decodeTerm($term);

			if ($decoded === null) {
				return null;
			}

			$out[] = $decoded;

		}

		return count($out) ? $out : null;

	}

	/**
	 * @param array $term
	 * @return array|null
	 */
	protected static function decodeTerm($term) {

		$type = strtolower((string) $term['type']);

		if ($type === 'operator') {
			return array('operator' => (string) $term['value']);
		}

		if ($type === 'number') {
			return array('number' => self::numberOrString($term['value']));
		}

		if ($type === 'questionproperty') {

			$expected = array('type', 'questionId', 'field', 'answerId', 'fallbackValue');

			if (count(array_diff(array_keys($term), $expected))) {
				return self::decodeGenericTerm($term);
			}

			$out = array('question' => (int) $term['questionId']);

			$field = isset($term['field']) ? (string) $term['field'] : 'selected';

			if ($field !== 'selected') {
				$out['field'] = $field;
			}

			if (isset($term['answerId']) && $term['answerId'] !== '') {
				$out['answerId'] = (int) $term['answerId'];
			}

			$fallback = isset($term['fallbackValue']) ? $term['fallbackValue'] : '0';

			if ((string) $fallback !== '0') {
				$out['fallback'] = self::numberOrString($fallback);
			}

			return $out;

		}

		if ($type === 'calculation') {
			return array('calculation' => (int) $term['value']);
		}

		if ($type === 'customergroup') {

			$expected = array('type', 'fieldName', 'value');

			if (count(array_diff(array_keys($term), $expected))) {
				return self::decodeGenericTerm($term);
			}

			return array(
				'customerGroup' => (string) $term['fieldName'],
				'value'         => isset($term['value']) ? self::numberOrString($term['value']) : '',
			);

		}

		if ($type === 'function') {

			$parameters = array();

			if (!empty($term['parameters']) && is_array($term['parameters'])) {
				foreach ($term['parameters'] as $parameter) {

					$decoded = self::decodeTerms($parameter);

					if ($decoded === null) {
						return null;
					}

					$parameters[] = $decoded;

				}
			}

			return array('function' => (string) $term['name'], 'parameters' => $parameters);

		}

		return self::decodeGenericTerm($term);

	}

	/**
	 * @param array $term
	 * @return array
	 */
	protected static function decodeGenericTerm($term) {

		$out = array('term' => (string) $term['type']);

		foreach ($term as $key => $value) {
			if ($key !== 'type') {
				$out[$key] = is_array($value) ? $value : self::numberOrString($value);
			}
		}

		return $out;

	}

	/**
	 * Whether two stored formulas mean the same thing.
	 *
	 * Normalises what the engine does not distinguish: the legacy `data` nesting, key order, scalar
	 * type, and the case of `type`. Without the `data` flattening every editor-written formula would
	 * read as different from its own re-encoding.
	 *
	 * @param string $a
	 * @param string $b
	 * @return bool
	 */
	public static function formulasAreEquivalent($a, $b) {

		$decodedA = json_decode((string) $a, true);
		$decodedB = json_decode((string) $b, true);

		if (!is_array($decodedA) || !is_array($decodedB)) {
			return false;
		}

		return self::normaliseTerms($decodedA) === self::normaliseTerms($decodedB);

	}

	/**
	 * @param mixed $node
	 * @return mixed
	 */
	protected static function normaliseTerms($node) {

		if (!is_array($node)) {

			if (is_int($node) || is_float($node)) {
				return (string) $node;
			}

			return ($node === null) ? '' : $node;

		}

		// Flatten the legacy `data` nesting so the two shapes compare equal.
		if (isset($node['type']) && !empty($node['data']) && is_array($node['data'])) {
			foreach ($node['data'] as $key => $value) {
				$node[$key] = $value;
			}
			unset($node['data']);
		}

		$out = array();

		foreach ($node as $key => $value) {
			$out[$key] = ($key === 'type' && is_string($value)) ? strtolower($value) : self::normaliseTerms($value);
		}

		$isList = ($node === array()) || (array_keys($node) === range(0, count($node) - 1));

		if (!$isList) {
			ksort($out);
		}

		return $out;

	}

	/**
	 * @return string[]
	 */
	public static function getFunctionNames() {
		return array_keys(self::getFunctions());
	}

	/**
	 * The functions a formula may call, with how many parameters each takes.
	 *
	 * Read from the term class' own registry rather than hardcoded, so a store that extends it is
	 * described correctly. `getAllowedFunctions()` is public — checked, because method_exists()
	 * ignores visibility and calling a protected method through it is a fatal, which this codebase
	 * has already caught me with once.
	 *
	 * @return array<string, array{title:string, parametersRequired:int, parametersOptional:int, parameterNames:string[]}>
	 */
	public static function getFunctions() {

		$term = ConfigboxCalcTerm::getTerm('Function');

		$functions = $term->getAllowedFunctions();

		$out = array();

		foreach ($functions as $name => $definition) {
			$out[$name] = array(
				'title'              => isset($definition['title']) ? (string) $definition['title'] : $name,
				'parametersRequired' => isset($definition['parametersRequired']) ? (int) $definition['parametersRequired'] : 0,
				'parametersOptional' => isset($definition['parametersOptional']) ? (int) $definition['parametersOptional'] : 0,
				'parameterNames'     => isset($definition['parameterNames']) ? array_values((array) $definition['parameterNames']) : array(),
			);
		}

		return $out;

	}

	// ---------------------------------------------------------------------------------------------
	// Reading and writing a whole calculation
	// ---------------------------------------------------------------------------------------------

	/**
	 * A calculation, parent and body, in the authoring form.
	 *
	 * @param int $calculationId
	 * @return array
	 * @throws Exception if there is no such calculation
	 */
	public static function read($calculationId) {

		$calculationId = (int) $calculationId;

		$calculation = KenedoModel::getModel('ConfigboxModelCalculations')->getRecord($calculationId);

		if (!$calculation) {
			throw new Exception('Calculation ' . $calculationId . ' does not exist.', 404);
		}

		$out = array(
			'calculationId' => $calculationId,
			'name'          => (string) $calculation->name,
			'productId'     => (int) $calculation->product_id,
			'type'          => (string) $calculation->type,
		);

		$body = self::readBody($calculationId, (string) $calculation->type);

		if ($body !== null) {
			$out = array_merge($out, $body);
		}
		else {
			// No body stored yet: the key is still there, so a reader can tell "empty" from "unknown".
			$out[(string) $calculation->type] = null;
		}

		return $out;

	}

	/**
	 * Just the body, keyed by the calculation's type: {"formula": …}, {"matrix": …} or {"code": …}.
	 * NULL when the calculation has no body yet. This is what the calculation entity's `body` field
	 * holds on a read.
	 *
	 * @param int    $calculationId
	 * @param string $type formula, matrix or code
	 * @return array|null
	 */
	public static function readBody($calculationId, $type) {

		$calculationId = (int) $calculationId;
		$db = KenedoPlatform::getDb();

		if ($type === 'formula') {

			$db->setQuery("SELECT `calc` FROM `#__configbox_calculation_formulas` WHERE `id` = " . $calculationId);
			$stored = $db->loadResult();

			if ($stored === null || $stored === false) {
				return null;
			}

			return array('formula' => self::decodeFormula($stored));

		}

		if ($type === 'code') {

			$db->setQuery("SELECT * FROM `#__configbox_calculation_codes` WHERE `id` = " . $calculationId);
			$row = $db->loadObject();

			if (!$row) {
				return null;
			}

			return array('code' => array(
				'code'      => (string) $row->code,
				// The A-D placeholders: the code refers to them, these say which question each is.
				'questions' => array(
					'a' => (int) $row->question_id_a,
					'b' => (int) $row->question_id_b,
					'c' => (int) $row->question_id_c,
					'd' => (int) $row->question_id_d,
				),
			));

		}

		if ($type === 'matrix') {

			$db->setQuery("SELECT * FROM `#__configbox_calculation_matrices` WHERE `id` = " . $calculationId);
			$row = $db->loadObject();

			if (!$row) {
				return null;
			}

			$db->setQuery("SELECT `x`, `y`, `value` FROM `#__configbox_calculation_matrices_data` WHERE `id` = " . $calculationId . " ORDER BY `y`, `x`");
			$cells = $db->loadObjectList();

			return array('matrix' => self::projectMatrix($row, $cells));

		}

		return null;

	}

	/**
	 * A matrix in the authoring form. Every key is present on a read - a value that is not set is
	 * null - so a client can send back what it read and change nothing.
	 *
	 * @param object   $row
	 * @param object[] $cells
	 * @return array
	 */
	protected static function projectMatrix($row, $cells) {

		$modes = self::getLookupModes();

		$out = array(
			'rows'    => self::projectMatrixAxis($row->row_type, $row->row_question_id, $row->row_calc_id),
			'columns' => self::projectMatrixAxis($row->column_type, $row->column_question_id, $row->column_calc_id),
			'lookup'  => isset($modes[(int) $row->lookup_value]) ? $modes[(int) $row->lookup_value] : 'nextHigher',
			'round'   => ($row->round === null || $row->round === '') ? null : (int) $row->round,
			// 0 is how an unset multiplier is stored; the engine reads 0 as 1.
			'multiplicator' => (isset($row->multiplicator) && (float) $row->multiplicator != 0.0) ? (float) $row->multiplicator : 1.0,
			'quantityQuestion'      => !empty($row->multiquestionid) ? (int) $row->multiquestionid : null,
			'multiplierCalculation' => !empty($row->calcmodel_id_multi) ? (int) $row->calcmodel_id_multi : null,
		);

		$out['cells'] = array();

		foreach ((array) $cells as $cell) {
			$out['cells'][] = array(
				'row'    => (int) $cell->y,
				'column' => (int) $cell->x,
				'value'  => (string) $cell->value,
			);
		}

		return $out;

	}

	/**
	 * One axis of a matrix: what the engine compares the cell coordinates against.
	 *
	 * @param string $type
	 * @param int    $questionId
	 * @param int    $calcId
	 * @return array|null
	 */
	protected static function projectMatrixAxis($type, $questionId, $calcId) {

		if ($type === 'question') {
			return array('question' => (int) $questionId);
		}

		if ($type === 'calculation') {
			return array('calculation' => (int) $calcId);
		}

		return null;

	}

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	protected static function numberOrString($value) {

		if (is_string($value) && $value !== '' && preg_match('/^-?\d+$/', $value)) {
			return (int) $value;
		}

		return $value;

	}

	// ---------------------------------------------------------------------------------------------
	// Writing a body
	// ---------------------------------------------------------------------------------------------

	/**
	 * Replaces a calculation's body. Which key is expected depends on the parent's `type`.
	 *
	 * Each body table is keyed by the calculation id, so a write is delete-then-insert rather than an
	 * update — that is what the admin models do too, and it keeps a partial write from leaving half
	 * the old body behind.
	 *
	 * @param int   $calculationId
	 * @param array $body  {formula:…} | {code:…} | {matrix:…}
	 * @return array  what was written, read back
	 * @throws Exception on an unknown calculation, a type mismatch, or an unusable body
	 */
	public static function write($calculationId, array $body) {

		$calculationId = (int) $calculationId;

		$calculation = KenedoModel::getModel('ConfigboxModelCalculations')->getRecord($calculationId);

		if (!$calculation) {
			throw new Exception('Calculation ' . $calculationId . ' does not exist.', 404);
		}

		self::writeBody($calculationId, (string) $calculation->type, (int) $calculation->product_id, $body);

		// A calculation is read through the cache at runtime, and nothing below purges it.
		ConfigboxCacheHelper::purgeCache();

		return self::read($calculationId);

	}

	/**
	 * Writes a body for a calculation whose type and product the caller already knows - the entity
	 * pipeline's case, where the parent row is being stored in the same transaction.
	 *
	 * @param int    $calculationId
	 * @param string $type
	 * @param int    $productId
	 * @param array  $body {formula:…} | {code:…} | {matrix:…}
	 * @throws KenedoValidationException when the body is not acceptable (nothing is written then)
	 */
	public static function writeBody($calculationId, $type, $productId, array $body) {

		$issues = self::validateBody($type, $body, $productId, $calculationId);

		if ($issues) {
			throw self::validationException($issues);
		}

		if ($type === 'formula') {
			self::writeFormula($calculationId, $body['formula'], $productId);
		}
		elseif ($type === 'code') {
			self::writeCode($calculationId, $body['code'], $productId);
		}
		elseif ($type === 'matrix') {
			self::writeMatrix($calculationId, $body['matrix'], $productId);
		}

	}

	/**
	 * Every check a body write makes, WITHOUT writing anything. A create calls it before the
	 * calculation exists ($calculationId 0), so a refused body never leaves a half-made calculation.
	 *
	 * @param string $type          The calculation's type: formula, matrix or code
	 * @param mixed  $body          {formula:…} | {code:…} | {matrix:…}
	 * @param int    $productId
	 * @param int    $calculationId 0 on a create
	 * @return string[] Field path => message; empty when the body is fine. Paths read like
	 *                  `body.matrix.cells[3].row`, so a client can point at the place.
	 */
	public static function validateBody($type, $body, $productId, $calculationId = 0) {

		$issues = array();

		if (!in_array($type, array('formula', 'matrix', 'code'), true)) {
			$issues['type'] = 'Unknown calculation type "' . $type . '". Use formula, matrix or code.';
			return $issues;
		}

		if (!is_array($body) || !array_key_exists($type, $body)) {
			$got = is_array($body) ? implode(', ', array_keys($body)) : gettype($body);
			$issues['body'] = 'This calculation is of type "' . $type . '", so the body must be given under "' . $type . '": {"' . $type . '": { … }}. Got: ' . ($got === '' ? 'nothing' : $got) . '.';
			return $issues;
		}

		if (count($body) > 1) {
			$issues['body'] = 'A body carries exactly one key, the calculation\'s type ("' . $type . '"). Got: ' . implode(', ', array_keys($body)) . '.';
			return $issues;
		}

		if ($type === 'formula') {

			$encoded = self::encodeFormula($body['formula'], $productId);

			foreach ($encoded['errors'] as $i => $error) {
				$issues['body.formula' . ($i ? '#' . $i : '')] = $error;
			}

			if (!$encoded['errors'] && $encoded['json'] === '') {
				$issues['body.formula'] = 'A formula needs at least one term: {"terms": [ … ]}.';
			}

			return $issues;

		}

		if ($type === 'code') {

			$code = $body['code'];

			if (!is_array($code) || !array_key_exists('code', $code)) {
				$issues['body.code'] = 'A code calculation body must be {"code": "…", "questions": {"a": <id>, …}}.';
				return $issues;
			}

			try {
				self::assertCodeIsAnExpression((string) $code['code']);
			}
			catch (Exception $e) {
				$issues['body.code.code'] = $e->getMessage();
			}

			$questions = (isset($code['questions']) && is_array($code['questions'])) ? $code['questions'] : array();

			foreach (array('a', 'b', 'c', 'd') as $slot) {
				$questionId = isset($questions[$slot]) ? (int) $questions[$slot] : 0;
				if ($questionId && ConfigboxRuleAuthoringHelper::getProductOfQuestion($questionId) !== (int) $productId) {
					$issues['body.code.questions.' . $slot] = 'Question ' . $questionId . ' (placeholder ' . strtoupper($slot) . ') does not exist or belongs to a different product.';
				}
			}

			return $issues;

		}

		// matrix
		$prepared = self::prepareMatrix($calculationId, $body['matrix'], $productId, $issues);

		if ($prepared === null || $issues) {
			return $issues;
		}

		// The admin's own check of the row: which questions may carry an axis, derived from stored data.
		try {
			KenedoModel::getModel('ConfigboxModelCalcMatrices')->validateData($prepared['row']);
		}
		catch (KenedoValidationException $e) {
			foreach ($e->getIssues() as $issue) {
				$field = !empty($issue['field']) ? (string) $issue['field'] : '';
				$path = ($field === 'row_question_id') ? 'body.matrix.rows' : (($field === 'column_question_id') ? 'body.matrix.columns' : 'body.matrix' . ($field !== '' ? '.' . $field : ''));
				$issues[$path] = (string) $issue['message'];
			}
			if (!$e->getIssues()) {
				$issues['body.matrix'] = $e->getMessage();
			}
		}

		return $issues;

	}

	/**
	 * Turns validateBody()'s issues into the typed exception the entity pipeline and REST read.
	 *
	 * @param string[] $issues
	 * @return KenedoValidationException
	 */
	public static function validationException(array $issues) {

		$list = array();

		foreach ($issues as $field => $message) {
			$list[] = array('field' => preg_replace('/#\d+$/', '', (string) $field), 'label' => 'Body', 'message' => (string) $message);
		}

		return new KenedoValidationException('The calculation body could not be used: ' . implode(' ', array_values($issues)), $list);

	}

	/**
	 * @param int   $calculationId
	 * @param mixed $formula
	 * @param int   $productId
	 * @throws Exception
	 */
	protected static function writeFormula($calculationId, $formula, $productId) {

		$encoded = self::encodeFormula($formula, $productId);

		if (count($encoded['errors'])) {
			throw new Exception('The formula could not be used: ' . implode(' ', $encoded['errors']));
		}

		$db = KenedoPlatform::getDb();

		$db->setQuery("DELETE FROM `#__configbox_calculation_formulas` WHERE `id` = " . $calculationId);
		$db->query();

		$row = new stdClass();
		$row->id = $calculationId;
		$row->calc = $encoded['json'];

		KenedoModel::getModel('ConfigboxModelCalcFormulas')->store($row);

	}

	/**
	 * @param int   $calculationId
	 * @param mixed $code
	 * @param int   $productId
	 * @throws Exception
	 */
	protected static function writeCode($calculationId, $code, $productId) {

		if (!is_array($code) || !array_key_exists('code', $code)) {
			throw new Exception('A code calculation body must be {"code": "…", "questions": {"a": <id>, …}}.');
		}

		self::assertCodeIsAnExpression((string) $code['code']);

		$questions = isset($code['questions']) && is_array($code['questions']) ? $code['questions'] : array();

		$ids = array();

		foreach (array('a', 'b', 'c', 'd') as $slot) {

			$questionId = isset($questions[$slot]) ? (int) $questions[$slot] : 0;

			// A placeholder pointing at another product's question silently evaluates to nothing.
			if ($questionId && ConfigboxRuleAuthoringHelper::getProductOfQuestion($questionId) !== $productId) {
				throw new Exception('Question ' . $questionId . ' (placeholder ' . strtoupper($slot) . ') belongs to a '
					. 'different product.');
			}

			$ids[$slot] = $questionId;

		}

		$db = KenedoPlatform::getDb();

		$db->setQuery("DELETE FROM `#__configbox_calculation_codes` WHERE `id` = " . $calculationId);
		$db->query();

		$row = new stdClass();
		$row->id = $calculationId;
		$row->code = (string) $code['code'];
		$row->question_id_a = $ids['a'];
		$row->question_id_b = $ids['b'];
		$row->question_id_c = $ids['c'];
		$row->question_id_d = $ids['d'];

		// An unused placeholder is NULL, never 0 — see nullifyEmptyForeignKeys().
		self::nullifyEmptyForeignKeys('#__configbox_calculation_codes', $row);

		$db->insertObject('#__configbox_calculation_codes', $row);

	}

	/**
	 * Refuses code that is not a usable expression, before it can be stored.
	 *
	 * A code calculation is NOT a function body. The engine wraps it —
	 * `$code = 'return ('.$rawCode.');'` — so what is stored has to be a single expression:
	 * `A * 2`, not `return A * 2;`.
	 *
	 * Getting that wrong is not a quiet failure. `ConfigboxCalculation::calculateByCode()` guards its
	 * eval with `catch (Exception $e)`, and a syntax error in PHP 7+ is a **ParseError**, which is an
	 * Error and not an Exception — so it sails past that catch and takes down whatever request asked
	 * for the price. A malformed calculation authored here would break the storefront, not just
	 * itself.
	 *
	 * The check parses the same wrapper the engine builds, with the A-D placeholders substituted by 0
	 * exactly as the engine substitutes them for an unanswered question. It is a parse, not a run: the
	 * code goes inside a closure that is defined and never called.
	 *
	 * @param string $rawCode
	 * @throws Exception when the code cannot parse
	 */
	protected static function assertCodeIsAnExpression($rawCode) {

		$probe = str_ireplace("\n", ' ', $rawCode);
		$probe = ' ' . $probe . ' ';

		// The placeholders are bare tokens until the engine replaces them; stand them in with 0 so the
		// parse sees the same shape the engine will build.
		foreach (array('A', 'B', 'C', 'D') as $letter) {
			$probe = str_replace(' ' . $letter . ' ', ' 0 ', $probe);
		}

		// The helper functions the engine substitutes before evaluating - they are not PHP functions,
		// so they are stood in with 0 too rather than parsed as calls to something that does not exist.
		$probe = preg_replace('/(QuestionSelection|QuestionPriceRecurring|QuestionPrice|QuestionProperty|Calculation)\s*\([^)]*\)/i', '0', $probe);
		$probe = preg_replace('/\bTotalRecurring\b|\bTotal\b/i', '0', $probe);

		// A PLACEHOLDER THAT IS NOT SPACE-DELIMITED NEVER GETS SUBSTITUTED. The engine replaces
		// ' A ' - with the spaces - so '(A - 300)' keeps a bare A, which PHP then evaluates as an
		// undefined constant and the visitor gets a 500 page instead of a price. The parse below
		// would happily accept it (a constant is valid syntax), so it has to be caught here.
		// Refusing at authoring time is the only place this can be caught cheaply.
		if (preg_match('/(?<![A-Za-z0-9_$\'"])([A-D])(?![A-Za-z0-9_])/', $probe, $stray)) {
			throw new Exception('The placeholder "'.$stray[1].'" is not surrounded by spaces, so the engine '
				.'will not replace it and the calculation will fail at runtime with an undefined-constant '
				.'error. Write " '.$stray[1].' " with a space on each side - e.g. "( '.$stray[1].' - 300 ) * 2", '
				.'not "('.$stray[1].'-300)*2".');
		}

		if (trim($probe) === '') {
			return;
		}

		try {
			// Defined, never called: this parses the body without running it.
			@eval('$cbxCodeProbe = function() { return (' . $probe . '); };');
		}
		catch (ParseError $e) {
			throw new Exception('This code is not a valid expression: ' . $e->getMessage() . '. A code calculation '
				. 'is wrapped as "return ( … );" by the engine, so write an expression like "A * 2" — not a '
				. 'statement like "return A * 2;".');
		}

	}


	/**
	 * Turns 0 into NULL on any column of $tableName that is a nullable FOREIGN KEY.
	 *
	 * 0 is not a row in any referenced table, so writing it into an optional reference is rejected
	 * outright — "Cannot add or update a child row". Optional means NULL here, and the schema already
	 * says so: every one of these columns is `int unsigned DEFAULT NULL` with a real constraint. The
	 * mistake is entirely on the writing side, which is why this guards the write path rather than
	 * proposing a migration.
	 *
	 * Done by asking the schema which columns actually are nullable FKs, rather than by naming them:
	 * a hand-maintained list of "the optional id fields" is exactly the thing that goes stale when a
	 * column is added, and the failure mode is a rejected insert that reads like a code bug.
	 *
	 * @param string $tableName
	 * @param object $row  modified in place
	 */
	protected static function nullifyEmptyForeignKeys($tableName, $row) {

		foreach (self::getNullableForeignKeyColumns($tableName) as $column) {

			if (!property_exists($row, $column)) {
				continue;
			}

			$value = $row->{$column};

			if ($value === 0 || $value === '0' || $value === '') {
				$row->{$column} = null;
			}

		}

	}

	/**
	 * The columns of a table that are both nullable and a foreign key, read from information_schema.
	 *
	 * @param string $tableName
	 * @return string[]
	 */
	protected static function getNullableForeignKeyColumns($tableName) {

		static $memo = array();

		if (isset($memo[$tableName])) {
			return $memo[$tableName];
		}

		$db = KenedoPlatform::getDb();

		// information_schema needs the REAL table name, so resolve the models' '#__' prefix.
		$real = str_replace('#__', $db->getPrefix(), $tableName);

		$query = "
		SELECT c.COLUMN_NAME
		FROM information_schema.COLUMNS c
		JOIN information_schema.KEY_COLUMN_USAGE k
		  ON k.TABLE_SCHEMA = c.TABLE_SCHEMA
		 AND k.TABLE_NAME   = c.TABLE_NAME
		 AND k.COLUMN_NAME  = c.COLUMN_NAME
		 AND k.REFERENCED_TABLE_NAME IS NOT NULL
		WHERE c.TABLE_SCHEMA = DATABASE()
		  AND c.TABLE_NAME = '" . $db->getEscaped($real) . "'
		  AND c.IS_NULLABLE = 'YES'";

		$db->setQuery($query);

		$memo[$tableName] = array_values((array) $db->loadResultList());

		return $memo[$tableName];

	}

	/**
	 * Writes a matrix: the row through a plain insert (it is keyed by the calculation id, which the
	 * Kenedo store would treat as an update of a row that does not exist), the cells through the
	 * admin model's own storeCells().
	 *
	 * @param int   $calculationId
	 * @param mixed $matrix
	 * @param int   $productId
	 * @throws Exception|KenedoValidationException
	 */
	protected static function writeMatrix($calculationId, $matrix, $productId) {

		$issues = array();
		$prepared = self::prepareMatrix($calculationId, $matrix, $productId, $issues);

		if ($prepared === null || $issues) {
			throw self::validationException($issues ? $issues : array('body.matrix' => 'A matrix body must be an object.'));
		}

		$row = $prepared['row'];
		$model = KenedoModel::getModel('ConfigboxModelCalcMatrices');

		$model->validateData($row);

		$db = KenedoPlatform::getDb();

		$db->setQuery("DELETE FROM `#__configbox_calculation_matrices` WHERE `id` = " . (int) $calculationId);
		$db->query();

		// An unused axis is NULL, never 0 — see nullifyEmptyForeignKeys().
		self::nullifyEmptyForeignKeys('#__configbox_calculation_matrices', $row);

		$db->insertObject('#__configbox_calculation_matrices', $row);

		// NULL: the caller left `cells` out - the cells stay as they are.
		if ($prepared['cells'] !== null) {
			$model->storeCells((int) $calculationId, $prepared['cells']);
		}

	}

	/**
	 * The matrix from the authoring form, checked, as the row and the cells it stores - or NULL
	 * with the reasons in $issues.
	 *
	 * WHAT IS LEFT OUT STAYS. A key the caller omits keeps what is stored (or the admin form's
	 * default for a new matrix): the multiplier question and calculation, the rounding step and the
	 * cells survive a write that only changes the lookup mode. `null` clears a reference; `[]`
	 * clears the cells. (Until 3.8.160 the MCP writer cleared the multipliers and the rounding on
	 * every write - the multiplier question of a matrix edited by an assistant silently vanished.)
	 *
	 * Cell coordinates are whole numbers - the columns are BIGINT - and are checked against the axis:
	 * on an axis of a question with answers a coordinate is one of that question's answer ids; on a
	 * value axis (a question the customer types a number into, a calculation) it is a threshold; on
	 * a missing axis it is 0.
	 *
	 * @param int      $calculationId 0 on a create
	 * @param mixed    $matrix
	 * @param int      $productId
	 * @param string[] $issues by reference, path => message
	 * @return array|null {row: object, cells: array[]|null}
	 */
	protected static function prepareMatrix($calculationId, $matrix, $productId, array &$issues) {

		if (!is_array($matrix)) {
			$issues['body.matrix'] = 'A matrix body must be an object: {"rows": …, "columns": …, "lookup": …, "cells": [ … ]}.';
			return null;
		}

		$known = array('rows', 'columns', 'lookup', 'round', 'multiplicator', 'quantityQuestion', 'multiplierCalculation', 'cells');
		$unknown = array_diff(array_keys($matrix), $known);

		if ($unknown) {
			$issues['body.matrix'] = 'Unknown key(s) in the matrix: ' . implode(', ', $unknown) . '. Known: ' . implode(', ', $known) . '.';
			return null;
		}

		$stored = null;

		if ($calculationId) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT * FROM `#__configbox_calculation_matrices` WHERE `id` = " . (int) $calculationId);
			$stored = $db->loadObject();
		}

		$modes = array_flip(self::getLookupModes());

		$lookup = isset($matrix['lookup']) ? (string) $matrix['lookup'] : (($stored && isset(self::getLookupModes()[(int) $stored->lookup_value])) ? self::getLookupModes()[(int) $stored->lookup_value] : 'nextHigher');

		if (!isset($modes[$lookup])) {
			$issues['body.matrix.lookup'] = 'Unknown lookup mode "' . $lookup . '". Use one of: ' . implode(', ', self::getLookupModes()) . '.';
		}

		// An axis left out keeps the stored one (as every other key does) - so `{"cells": […]}` replaces
		// the table of an existing matrix without restating its axes. `null` removes the axis.
		$rows = array_key_exists('rows', $matrix)
			? self::encodeMatrixAxis($matrix['rows'], $productId, $calculationId, 'rows', $issues)
			: self::storedMatrixAxis($stored, 'row');
		$columns = array_key_exists('columns', $matrix)
			? self::encodeMatrixAxis($matrix['columns'], $productId, $calculationId, 'columns', $issues)
			: self::storedMatrixAxis($stored, 'column');

		if ($issues) {
			return null;
		}

		// 'Next higher' and friends pick a coordinate when the customer's value falls between two of them.
		// That needs an axis whose coordinates are a value on a scale; on an axis made of answer ids there
		// is nothing in between. Only complain when the caller asked for it - the default is not their doing.
		if (isset($matrix['lookup']) && $lookup !== 'exact' && !self::matrixUsesValueAxis($rows, $columns)) {
			$issues['body.matrix.lookup'] = 'The lookup mode "' . $lookup . '" needs an axis whose coordinates are a value on a scale (a question the customer types a number into, or a calculation). This matrix has none, so only "exact" applies.';
		}

		// The rounding step: a whole number, 1 by default as in the admin form. The engine applies it
		// only with the exact lookup.
		$round = ($stored && $stored->round !== null) ? (int) $stored->round : 1;
		if (array_key_exists('round', $matrix)) {
			if ($matrix['round'] === null) {
				$round = null;
			}
			elseif (!is_numeric($matrix['round']) || (float) $matrix['round'] < 0 || (float) $matrix['round'] != floor((float) $matrix['round'])) {
				$issues['body.matrix.round'] = '"round" is the step the customer\'s value is rounded to before an exact lookup: a whole number of 0 or more (1 rounds to whole units, 10 to tens).';
			}
			else {
				$round = (int) $matrix['round'];
			}
		}

		$multiplicator = ($stored && (float) $stored->multiplicator != 0.0) ? (float) $stored->multiplicator : 1.0;
		if (array_key_exists('multiplicator', $matrix)) {
			if (!is_numeric($matrix['multiplicator'])) {
				$issues['body.matrix.multiplicator'] = '"multiplicator" must be a number - the factor the looked-up value is multiplied by (1 leaves it as it is).';
			}
			else {
				$multiplicator = (float) $matrix['multiplicator'];
			}
		}

		$quantityQuestion = ($stored && !empty($stored->multiquestionid)) ? (int) $stored->multiquestionid : 0;
		if (array_key_exists('quantityQuestion', $matrix)) {
			$quantityQuestion = (int) $matrix['quantityQuestion'];
			if ($quantityQuestion) {
				if (ConfigboxRuleAuthoringHelper::getProductOfQuestion($quantityQuestion) !== (int) $productId) {
					$issues['body.matrix.quantityQuestion'] = 'Question ' . $quantityQuestion . ' does not exist or belongs to a different product.';
				}
				else {
					$reason = KenedoModel::getModel('ConfigboxModelCalcMatrices')->getMultiplierUnsuitabilityReason($quantityQuestion);
					if ($reason !== '') {
						$issues['body.matrix.quantityQuestion'] = 'Question ' . $quantityQuestion . ' cannot multiply the result. ' . $reason;
					}
				}
			}
		}

		$multiplierCalculation = ($stored && !empty($stored->calcmodel_id_multi)) ? (int) $stored->calcmodel_id_multi : 0;
		if (array_key_exists('multiplierCalculation', $matrix)) {
			$multiplierCalculation = (int) $matrix['multiplierCalculation'];
			if ($multiplierCalculation) {
				$issue = self::checkCalculationReference($multiplierCalculation, $productId, $calculationId);
				if ($issue !== '') {
					$issues['body.matrix.multiplierCalculation'] = $issue;
				}
			}
		}

		$cells = null;

		if (array_key_exists('cells', $matrix)) {
			$cells = self::prepareCells($matrix['cells'], $rows, $columns, $issues);
		}

		if ($issues) {
			return null;
		}

		$row = new stdClass();
		$row->id = (int) $calculationId;
		$row->row_type = $rows['type'];
		$row->row_question_id = $rows['questionId'];
		$row->row_calc_id = $rows['calcId'];
		$row->column_type = $columns['type'];
		$row->column_question_id = $columns['questionId'];
		$row->column_calc_id = $columns['calcId'];
		$row->lookup_value = (int) $modes[$lookup];
		$row->round = $round;
		$row->multiplicator = $multiplicator;
		$row->multiquestionid = $quantityQuestion;
		$row->calcmodel_id_multi = $multiplierCalculation;

		return array('row' => $row, 'cells' => $cells);

	}

	/**
	 * The cells, checked against the axes, in the shape storeCells() takes.
	 *
	 * @param mixed    $cells
	 * @param array    $rows    as returned by encodeMatrixAxis
	 * @param array    $columns as returned by encodeMatrixAxis
	 * @param string[] $issues  by reference
	 * @return array[] {x, y, value, ordering}
	 */
	protected static function prepareCells($cells, array $rows, array $columns, array &$issues) {

		if (!is_array($cells) || ($cells && array_keys($cells) !== range(0, count($cells) - 1))) {
			$issues['body.matrix.cells'] = '"cells" must be an array of {"row": <number>, "column": <number>, "value": <number>}.';
			return array();
		}

		$answerIds = array(
			'rows'    => self::getAxisAnswerIds($rows),
			'columns' => self::getAxisAnswerIds($columns),
		);

		$out = array();
		$seen = array();

		foreach ($cells as $index => $cell) {

			$path = 'body.matrix.cells[' . $index . ']';

			if (!is_array($cell) || !array_key_exists('value', $cell)) {
				$issues[$path] = 'Every cell must be {"row": <number>, "column": <number>, "value": <number>}.';
				continue;
			}

			if (!is_numeric($cell['value'])) {
				$issues[$path . '.value'] = 'The value must be a number (a decimal point, no thousands separator).';
			}

			$coordinates = array();

			foreach (array('rows' => 'row', 'columns' => 'column') as $axisKey => $key) {

				$axis = ($axisKey === 'rows') ? $rows : $columns;
				$given = array_key_exists($key, $cell) ? $cell[$key] : null;

				if ($axis['type'] === 'none') {
					if ($given !== null && (string) $given !== '0') {
						$issues[$path . '.' . $key] = 'This matrix has no ' . $axisKey . ' axis, so "' . $key . '" must be 0 or left out.';
					}
					$coordinates[$key] = 0;
					continue;
				}

				if ($given === null || !is_numeric($given) || (float) $given != floor((float) $given)) {
					$issues[$path . '.' . $key] = '"' . $key . '" must be a whole number'
						. ($answerIds[$axisKey] !== null ? ': one of the answer ids of question ' . $axis['questionId'] . ' (' . implode(', ', $answerIds[$axisKey]) . ').' : ' - the threshold on the ' . $axisKey . ' axis.');
					continue;
				}

				if ($answerIds[$axisKey] !== null && !in_array((int) $given, $answerIds[$axisKey], true)) {
					$issues[$path . '.' . $key] = (int) $given . ' is not an answer of question ' . $axis['questionId'] . '. On this axis "' . $key . '" is one of its answer ids: ' . implode(', ', $answerIds[$axisKey]) . '.';
					continue;
				}

				$coordinates[$key] = (int) $given;

			}

			if (!isset($coordinates['row'], $coordinates['column'])) {
				continue;
			}

			$pair = $coordinates['row'] . '|' . $coordinates['column'];

			if (isset($seen[$pair])) {
				$issues[$path] = 'A second cell for row ' . $coordinates['row'] . ', column ' . $coordinates['column'] . ' (the first is cells[' . $seen[$pair] . ']).';
				continue;
			}

			$seen[$pair] = $index;

			$out[] = array(
				// x is the COLUMN coordinate and y the ROW one — the engine indexes $matrixValues[y][x].
				'x'        => $coordinates['column'],
				'y'        => $coordinates['row'],
				'value'    => (float) $cell['value'],
				'ordering' => count($out),
			);

		}

		return $out;

	}

	/**
	 * The answer ids an axis's coordinates must be drawn from - NULL for a value axis or no axis.
	 *
	 * @param array $axis as returned by encodeMatrixAxis
	 * @return int[]|null
	 */
	protected static function getAxisAnswerIds(array $axis) {

		if ($axis['type'] !== 'question') {
			return null;
		}

		if (KenedoModel::getModel('ConfigboxModelCalcMatrices')->getAxisKindOfQuestion($axis['questionId']) !== 'answers') {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_answers` WHERE `question_id` = :questionId ORDER BY `ordering`, `id`", array('questionId' => (int) $axis['questionId']));

		return array_map('intval', (array) $db->loadResultList());

	}

	/**
	 * Why a calculation cannot be referenced from this one, or ''.
	 *
	 * @param int $referenced
	 * @param int $productId
	 * @param int $calculationId
	 * @return string
	 */
	protected static function checkCalculationReference($referenced, $productId, $calculationId) {

		if ($calculationId && (int) $referenced === (int) $calculationId) {
			return 'A matrix cannot use itself.';
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `product_id` FROM `#__configbox_calculations` WHERE `id` = :id", array('id' => (int) $referenced));
		$owner = $db->loadResult();

		if ($owner === null || $owner === false) {
			return 'Calculation ' . (int) $referenced . ' does not exist.';
		}

		if ((int) $owner !== (int) $productId) {
			return 'Calculation ' . (int) $referenced . ' belongs to a different product.';
		}

		return '';

	}

	/**
	 * Tells if either axis carries coordinates that are a value on a scale rather than answer ids, which is
	 * what makes the lookup mode and rounding mean anything.
	 *
	 * @param array $rows    as returned by encodeMatrixAxis
	 * @param array $columns as returned by encodeMatrixAxis
	 * @return bool
	 */
	protected static function matrixUsesValueAxis($rows, $columns) {

		$model = KenedoModel::getModel('ConfigboxModelCalcMatrices');

		foreach (array($rows, $columns) as $axis) {

			if ($axis['type'] === 'calculation') {
				return true;
			}

			if ($axis['type'] === 'question' && $model->getAxisKindOfQuestion($axis['questionId']) === 'value') {
				return true;
			}

		}

		return false;

	}

	/**
	 * One axis of a matrix, from the authoring form.
	 *
	 * An axis is a question, a calculation, or nothing. The cell coordinates on that axis are then
	 * compared against whatever it evaluates to as a NUMBER — the customer's selection (an answer id
	 * for an answer-taking question, the typed number otherwise) or the calculation's result. That is
	 * why the coordinates are numeric thresholds rather than labels, and why `lookup` decides whether
	 * a value between two coordinates takes the next higher or lower one.
	 *
	 * @param mixed    $axis
	 * @param int      $productId
	 * @param int      $calculationId
	 * @param string   $label
	 * @param string[] $issues by reference
	 * @return array{type:string, questionId:int, calcId:int}
	 */
	/**
	 * A stored axis in the shape encodeMatrixAxis() returns ('none' without a stored matrix).
	 *
	 * @param object|null $stored The #__configbox_calculation_matrices row
	 * @param string $prefix 'row' or 'column'
	 * @return array {type, questionId, calcId}
	 */
	protected static function storedMatrixAxis($stored, $prefix) {

		if (!$stored || empty($stored->{$prefix.'_type'}) || $stored->{$prefix.'_type'} === 'none') {
			return array('type' => 'none', 'questionId' => 0, 'calcId' => 0);
		}

		return array(
			'type' => (string) $stored->{$prefix.'_type'},
			'questionId' => (int) $stored->{$prefix.'_question_id'},
			'calcId' => (int) $stored->{$prefix.'_calc_id'},
		);
	}

	protected static function encodeMatrixAxis($axis, $productId, $calculationId, $label, array &$issues = array()) {

		$none = array('type' => 'none', 'questionId' => 0, 'calcId' => 0);

		if ($axis === null || $axis === array()) {
			return $none;
		}

		if (!is_array($axis)) {
			$issues['body.matrix.' . $label] = 'The "' . $label . '" axis must be {"question": <id>}, {"calculation": <id>} or null.';
			return $none;
		}

		if (array_key_exists('question', $axis)) {

			$questionId = (int) $axis['question'];

			if (ConfigboxRuleAuthoringHelper::getProductOfQuestion($questionId) !== (int) $productId) {
				$issues['body.matrix.' . $label] = 'Question ' . $questionId . ' (the "' . $label . '" axis) does not exist or belongs to a different product.';
				return $none;
			}

			// Not every question can carry an axis - see ConfigboxModelCalcMatrices. The admin form greys
			// the unsuitable ones out; this path never sees that form, so it has to ask the same question.
			$reason = KenedoModel::getModel('ConfigboxModelCalcMatrices')->getAxisUnsuitabilityReason($questionId);

			if ($reason !== '') {
				$issues['body.matrix.' . $label] = 'Question ' . $questionId . ' cannot be the "' . $label . '" axis. ' . $reason;
				return $none;
			}

			return array('type' => 'question', 'questionId' => $questionId, 'calcId' => 0);

		}

		if (array_key_exists('calculation', $axis)) {

			$calcId = (int) $axis['calculation'];

			// The engine throws at evaluation time on self-reference; refusing it here is friendlier.
			$issue = self::checkCalculationReference($calcId, $productId, $calculationId);

			if ($issue !== '') {
				$issues['body.matrix.' . $label] = 'The "' . $label . '" axis: ' . $issue;
				return $none;
			}

			return array('type' => 'calculation', 'questionId' => 0, 'calcId' => $calcId);

		}

		$issues['body.matrix.' . $label] = 'The "' . $label . '" axis must be {"question": <id>}, {"calculation": <id>} or null.';

		return $none;

	}
	// ---------------------------------------------------------------------------------------------
	// Discovery
	// ---------------------------------------------------------------------------------------------

	/**
	 * Everything needed to author a calculation for one product.
	 *
	 * @param int $productId
	 * @return array
	 */
	public static function describe($productId) {

		$productId = (int) $productId;

		$questions = array();

		$pageModel = KenedoModel::getModel('ConfigboxModelPages');
		$questionModel = KenedoModel::getModel('ConfigboxModelQuestions');

		$pages = $pageModel->getRecords(array('pages.product_id' => $productId));

		foreach ((array) $pages as $page) {

			$pageQuestions = $questionModel->getRecords(array('questions.page_id' => (int) $page->id));

			foreach ((array) $pageQuestions as $question) {

				$entry = array(
					'questionId' => (int) $question->id,
					'title'      => (string) $question->title,
					'type'       => (string) $question->question_type,
				);

				// What a term on this question can read - declared by the question's type, so a
				// custom type's members (an area, a price total) appear like the stock fields.
				$entry['fields'] = array();
				foreach (self::getQuestionFields($question->id) as $field) {
					$entry['fields'][] = $field->describe((string) $question->title);
				}

				$questions[] = $entry;

			}

		}

		$calculations = array();

		$calcs = KenedoModel::getModel('ConfigboxModelCalculations')->getRecords(array('calculations.product_id' => $productId));

		foreach ((array) $calcs as $calc) {
			$calculations[] = array(
				'calculationId' => (int) $calc->id,
				'name'          => (string) $calc->name,
				'type'          => (string) $calc->type,
			);
		}

		$builtInTerms = array('QuestionProperty', 'Calculation', 'CustomerGroup', 'Function');
		$availableTerms = self::getTermTypeNames();

		return array(
			'productId'    => $productId,
			'types'        => array(
				'formula' => 'A sequence of terms evaluated as an expression.',
				'matrix'  => 'A lookup table with a row and a column parameter.',
				'code'    => 'PHP, evaluated. See the warning on cbx_set_calculation.',
			),
			'operators'    => self::getOperators(),
			'functions'    => self::getFunctions(),
			'questionFields' => 'Each question lists what a term can read under "fields": the key to send as '
				. '"field" and what it means. "selected" (the entry) is the default; a question with answers '
				. 'has no "selected" - an answer id is not a number.',
			'termTypes'    => array(
				'available' => $availableTerms,
				'custom'    => array_values(array_diff($availableTerms, $builtInTerms)),
				'note'      => 'The friendly forms ("number", "operator", "question", "calculation", '
					. '"customerGroup", "function", "group") cover the built-in terms, and "question" covers '
					. 'every field a question type declares - stock or custom. A term type that is not about '
					. 'a question (listed under custom) is written as {"term": "<Type>", …}, whose remaining '
					. 'keys are passed to that term verbatim.',
			),
			'lookupModes'  => array_values(self::getLookupModes()),
			'questions'    => $questions,
			'calculations' => $calculations,
			'examples'     => array(
				array(
					'meaning' => 'Formula: the value of question 413, times 3.',
					'type'    => 'formula',
					'body'    => array('terms' => array(
						array('question' => 413),
						array('operator' => '*'),
						array('number' => 3),
					)),
				),
				array(
					'meaning' => 'Formula: round(question 413 * 1.5) — a function whose parameter is itself an expression.',
					'type'    => 'formula',
					'body'    => array('terms' => array(
						array('function' => 'round', 'parameters' => array(
							array(array('question' => 413), array('operator' => '*'), array('number' => '1.5')),
						)),
					)),
				),
				array(
					'meaning' => 'Formula: the days from the date in question 15 to the date in question 16. Dates are Unix timestamps in a formula: count with these functions, never with + and - (those work in seconds).',
					'type'    => 'formula',
					'body'    => array('terms' => array(
						array('function' => 'ConfigboxDatesHelper::daysBetween', 'parameters' => array(
							array(array('question' => 15)),
							array(array('question' => 16)),
						)),
					)),
				),
				array(
					'meaning' => 'Formula: a date - the date in question 15 plus the number of days in question 17. For a calendar question\'s earliest or latest date (calendar_calc_min, calendar_calc_max). For "days from today" use {"function": "ConfigboxDatesHelper::today", "parameters": []} as the first parameter. No date (0) while question 15 is not answered.',
					'type'    => 'formula',
					'body'    => array('terms' => array(
						array('function' => 'ConfigboxDatesHelper::plusDays', 'parameters' => array(
							array(array('question' => 15)),
							array(array('question' => 17)),
						)),
					)),
				),
				array(
					'meaning' => 'Matrix: rows from question 11 (a number the customer types), columns from question 12 (answers - so a column is an answer id), next-higher lookup. Optional: round (whole-number step, exact lookup only), multiplicator, quantityQuestion, multiplierCalculation. A key left out keeps what is stored; "cells": [] clears the cells.',
					'type'    => 'matrix',
					'body'    => array(
						'rows'    => array('question' => 11),
						'columns' => array('question' => 12),
						'lookup'  => 'nextHigher',
						'multiplicator' => 1,
						'cells'   => array(
							array('row' => 100, 'column' => 200, 'value' => '12.50'),
							array('row' => 200, 'column' => 200, 'value' => '19.00'),
						),
					),
				),
				array(
					'meaning' => 'Code: an EXPRESSION (not a statement) where the A placeholder is question 11.',
					'type'    => 'code',
					'body'    => array(
						'code'      => 'A * 2',
						'questions' => array('a' => 11, 'b' => 0, 'c' => 0, 'd' => 0),
					),
				),
			),
		);

	}

}
