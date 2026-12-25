<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Translates ConfigBox rules between the engine's storage format and a form an AI can author.
 *
 * WHY A TRANSLATION AND NOT THE RAW FORMAT
 * ----------------------------------------
 * A stored rule is an INFIX TOKEN STREAM: a flat JSON array in which conditions and `combinator`
 * items alternate, brackets are bare nested arrays with no marker, and negation is a sentinel item
 * that is only meaningful in first position.
 *
 *   [ {condition}, {"type":"combinator","kind":"and"}, [ {condition}, {"or"}, {condition} ] ]
 *
 * That is a fine thing for a rule editor that builds it left to right, and a bad thing to ask a
 * language model to emit: every combinator is positional, a missing one silently changes meaning,
 * and nothing about the shape tells you it is wrong. Rules are also invisible — a malformed one does
 * not throw, it evaluates to false, which HIDES the question it governs. A rule authored wrongly
 * looks exactly like a rule authored correctly until someone notices a missing option in the
 * storefront.
 *
 * So every authoring surface speaks a nested form instead, where the structure carries the meaning:
 *
 *   {"all": [ {"question": 11, "operator": "==", "value": 22},
 *             {"any": [ {...}, {...} ]} ]}
 *
 * NOT AN MCP FEATURE, THOUGH IT WAS WRITTEN FOR ONE FIRST. Nothing here knows about tools, JSON-RPC
 * or assistants: it is the vocabulary in which a rule can be written down safely, and every surface
 * that lets something author a rule needs exactly it - the MCP tools, the REST API, the CLI, and in
 * time the rule editor itself. It was called ConfigboxMcpRulesHelper for as long as MCP was the only
 * caller; that name is kept as a deprecated alias (helpers/mcprules.php) so existing callers and
 * customizations keep resolving.
 *
 * @see ConfigboxRulesHelper::getConditionsCode()  the consumer of the stored format
 * @see ConfigboxEntityApiHelper                   the shared CRUD pipeline that calls this
 * @see ConfigboxMcpRulesHelper                    the deprecated old name
 */
class ConfigboxRuleAuthoringHelper {

	/** The comparison operators the engine understands. @see ConfigboxCondition::getOperators() */
	public static function getOperators() {
		return array('==', '!=', '<', '<=', '>', '>=');
	}

	/**
	 * The fields a condition may compare on a question, as the question's type declares them.
	 *
	 * `selected` - which answer is chosen, or what was entered - is the default, because it is what
	 * nearly every rule in a real store asks. A composite type (dimensions, quantities) declares its
	 * members here too, so an assistant writes "width of question 42" without knowing the type.
	 *
	 * Empty when the question cannot be loaded from the runtime cache (a CLI process reading a
	 * catalog the web process just wrote): the caller then skips the field checks rather than
	 * refusing a valid rule.
	 *
	 * @param int $questionId
	 * @return ConfigboxQuestionField[]
	 * @see ConfigboxQuestion::getRuleFields()
	 */
	public static function getQuestionFields($questionId) {

		try {
			return ConfigboxQuestion::getQuestion((int) $questionId)->getRuleFields();
		}
		catch (Exception $e) {
			return array();
		}

	}

	// ---------------------------------------------------------------------------------------------
	// Schema
	// ---------------------------------------------------------------------------------------------

	/**
	 * The JSON Schema for the authoring form, recursive through `$defs`.
	 *
	 * Handed to the model as the `rules` field's schema, so an assistant sees the shape rather than
	 * being told "string" and left to guess.
	 *
	 * @return array
	 */
	public static function getVocabularySchema() {

		$operators = self::getOperators();

		return array(
			'description' => 'A conditional rule. Omit or send null for "always applies". '
				. 'Groups nest: {"all":[…]} is AND, {"any":[…]} is OR. {"not":…} may only be used at the '
				. 'TOP level - the engine can only negate a whole rule, not a part of one. '
				. 'Call cbx_describe_rules for the questions and answers you may reference.',
			'oneOf' => array(
				array('type' => 'null'),
				array('$ref' => '#/$defs/rule'),
			),
			'$defs' => array(

				'rule' => array(
					'oneOf' => array(
						array('$ref' => '#/$defs/all'),
						array('$ref' => '#/$defs/any'),
						array('$ref' => '#/$defs/not'),
						array('$ref' => '#/$defs/condition'),
					),
				),

				'all' => array(
					'type'                 => 'object',
					'description'          => 'Every member must hold.',
					'required'             => array('all'),
					'properties'           => array('all' => array('type' => 'array', 'minItems' => 1, 'items' => array('$ref' => '#/$defs/rule'))),
					'additionalProperties' => false,
				),

				'any' => array(
					'type'                 => 'object',
					'description'          => 'At least one member must hold.',
					'required'             => array('any'),
					'properties'           => array('any' => array('type' => 'array', 'minItems' => 1, 'items' => array('$ref' => '#/$defs/rule'))),
					'additionalProperties' => false,
				),

				'not' => array(
					'type'                 => 'object',
					'description'          => 'Inverts the whole rule. TOP LEVEL ONLY.',
					'required'             => array('not'),
					'properties'           => array('not' => array('$ref' => '#/$defs/rule')),
					'additionalProperties' => false,
				),

				'condition' => array(
					'oneOf' => array(
						array(
							'type'        => 'object',
							'description' => 'ANY condition type by name, including custom ones this store added. '
								. 'The remaining keys are passed to that condition verbatim. Use this when the '
								. 'friendly forms below do not cover what you need; cbx_describe_rules lists the '
								. 'available type names.',
							'required'    => array('condition'),
							'properties'  => array(
								'condition' => array('type' => 'string', 'description' => 'Condition type name.'),
							),
						),
						array(
							'type'                 => 'object',
							'description'          => 'Compares a field of a question. The usual leaf: "question 11 has answer 22 selected". Each question lists its fields in cbx_describe_rules: `selected` (its answer or entry) plus its price, weight, custom fields and - for a composite type - its own members.',
							'required'             => array('question', 'operator', 'value'),
							'properties'           => array(
								'question' => array('type' => 'integer', 'description' => 'Question id. Must belong to the same product.'),
								'field'    => array('type' => 'string', 'default' => 'selected', 'description' => 'A field the question declares (see cbx_describe_rules). Default: selected.'),
								'answerId' => array('type' => 'integer', 'description' => 'Only for a field declared per answer (a quantity of one answer): the answer the field is about.'),
								'operator' => array('type' => 'string', 'enum' => $operators),
								'value'    => array('description' => 'For `selected` on a question with answers, an ANSWER id of that question; for a choice field one of its choices; otherwise the number, date or text to compare with. Use null/"" for "not answered".'),
							),
							'additionalProperties' => false,
						),
						array(
							'type'                 => 'object',
							'description'          => 'Compares a calculation\'s result.',
							'required'             => array('calculation', 'operator', 'value'),
							'properties'           => array(
								'calculation' => array('type' => 'integer', 'description' => 'Calculation id.'),
								'operator'    => array('type' => 'string', 'enum' => $operators),
								'value'       => array('type' => 'number'),
							),
							'additionalProperties' => false,
						),
						array(
							'type'                 => 'object',
							'description'          => 'Compares the number of days from one date question to another: "at least 14 days from question 11 to question 12". Negative when the second date is earlier; not met while one of the dates is not picked.',
							'required'             => array('daysFrom', 'daysTo', 'operator', 'value'),
							'properties'           => array(
								'daysFrom' => array('type' => array('integer', 'string'), 'description' => 'Id of a date question of the same product, or "today".'),
								'daysTo'   => array('type' => array('integer', 'string'), 'description' => 'Id of a date question of the same product, or "today".'),
								'operator' => array('type' => 'string', 'enum' => $operators),
								'value'    => array('type' => 'number', 'description' => 'The number of days to compare with.'),
							),
							'additionalProperties' => false,
						),
						array(
							'type'                 => 'object',
							'description'          => 'Compares the customer\'s group: which group it is ("id"), or a field of the group record.',
							'required'             => array('customerGroup', 'operator', 'value'),
							'properties'           => array(
								'customerGroup' => array('type' => 'string', 'description' => '"id" to ask which customer group the customer is in, or a group field name (custom_1 to custom_4).'),
								'operator'      => array('type' => 'string', 'enum' => $operators),
								'value'         => array('description' => 'For "id" a customer group id, with == (is in the group) or != (is not) only; otherwise the number or text to compare the field with.'),
							),
							'additionalProperties' => false,
						),
					),
				),

			),
		);

	}

	/**
	 * The authoring form as a READ describes it: what decode() hands back, as named definitions for
	 * a document's `$defs` - the generated read and list-row schemas carry them, the OpenAPI document
	 * lifts them into its components.
	 *
	 * The same vocabulary as getVocabularySchema(), renamed (`RuleAuthoring…`, so the names cannot
	 * collide with anything else in an OpenAPI document) and with two additions that only reading
	 * needs:
	 *
	 * - `RuleAuthoringRaw` - a stored rule the vocabulary cannot express comes back as
	 *   `{"raw": "<stored>", "reason": "…"}`; send it back unchanged to keep the rule.
	 * - every `value` gets the types it can arrive in. The input schema leaves it open on purpose;
	 *   a description of an answer has to state a shape.
	 *
	 * A field that holds a rule is then `anyOf: [null, RuleAuthoring, RuleAuthoringRaw]`.
	 *
	 * @return array<string, array> definition name => schema
	 */
	public static function getReadSchemaDefinitions() {

		$vocabulary = self::getVocabularySchema();
		$names = array('rule' => 'RuleAuthoring', 'all' => 'RuleAuthoringAll', 'any' => 'RuleAuthoringAny', 'not' => 'RuleAuthoringNot', 'condition' => 'RuleAuthoringCondition');

		$json = json_encode($vocabulary['$defs'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		foreach ($names as $from => $to) {
			$json = str_replace('"#/$defs/'.$from.'"', '"#/$defs/'.$to.'"', $json);
		}
		$defs = json_decode($json, true);

		$valueTypes = array('string', 'number', 'boolean', 'null');

		foreach ($defs['condition']['oneOf'] as $i => $alternative) {
			if (isset($alternative['properties']['value']) && !isset($alternative['properties']['value']['type'])) {
				$defs['condition']['oneOf'][$i]['properties']['value']['type'] = $valueTypes;
			}
			// The open form (any condition type by name) passes its other keys on verbatim: say so,
			// rather than leave the object's remaining shape unstated.
			if (isset($alternative['required']) && $alternative['required'] === array('condition')) {
				$defs['condition']['oneOf'][$i]['additionalProperties'] = true;
			}
		}

		$out = array();
		foreach ($names as $from => $to) {
			$out[$to] = $defs[$from];
		}

		$out['RuleAuthoring']['description'] = 'A rule in the authoring form: {"all": […]} (AND), {"any": […]} (OR), '
			.'{"not": …} (top level only) or a single condition.';

		$out['RuleAuthoringRaw'] = array(
			'type'                 => 'object',
			'description'          => 'A stored rule the authoring form cannot express (a custom condition, AND and OR mixed on one '
				.'level), returned as stored. Send it back unchanged to keep it.',
			'required'             => array('raw'),
			'properties'           => array(
				'raw'    => array('type' => 'string', 'description' => 'The rule as the engine stores it.'),
				'reason' => array('type' => 'string', 'description' => 'Why it could not be put in the authoring form.'),
			),
			'additionalProperties' => false,
		);

		ksort($out);

		return $out;
	}

	// ---------------------------------------------------------------------------------------------
	// Authoring form -> stored format
	// ---------------------------------------------------------------------------------------------

	/**
	 * Turns the authoring form into the string the engine stores, refusing anything it cannot mean.
	 *
	 * Validation is not politeness here. A rule that references a question of a DIFFERENT product can
	 * never be satisfied, so the thing it governs disappears forever, silently — the same class of
	 * bug as the cross-product selection hole, and much harder to notice because nobody gets an error.
	 *
	 * @param mixed    $vocabulary  the caller's rule, or null/'' for "no rule"
	 * @param int|null $productId   the product the record belongs to, for reference checking
	 * @param bool     $validateReferences  whether to check that referenced questions and answers
	 *                 exist. TRUE on the write path, where a bad reference must be refused. FALSE when
	 *                 re-encoding for decode()'s round-trip check: that only asks "does this structure
	 *                 survive", and looking records up there would make a READ depend on cache state —
	 *                 a stale cache turned a perfectly good rule into `raw` until this was split out.
	 * @return array{json:string, errors:string[]}
	 */
	public static function encode($vocabulary, $productId = null, $validateReferences = true) {

		$errors = array();

		if ($vocabulary === null || $vocabulary === '' || $vocabulary === array()) {
			return array('json' => '', 'errors' => $errors);
		}

		// A caller that already has the stored format (round-tripping a rule this helper could not
		// express) may hand it straight back.
		if (is_array($vocabulary) && isset($vocabulary['raw'])) {
			return array('json' => (string) $vocabulary['raw'], 'errors' => $errors);
		}

		if (!is_array($vocabulary)) {
			return array('json' => '', 'errors' => array('A rule must be an object, got ' . gettype($vocabulary) . '.'));
		}

		$negated = false;

		if (array_key_exists('not', $vocabulary)) {

			if (count($vocabulary) !== 1) {
				$errors[] = '"not" cannot be combined with other keys.';
			}

			$negated = true;
			$vocabulary = $vocabulary['not'];

			if (!is_array($vocabulary)) {
				return array('json' => '', 'errors' => array('"not" must contain a rule.'));
			}

		}

		$items = self::encodeNode($vocabulary, $productId, $errors, true, $validateReferences);

		if (count($errors)) {
			return array('json' => '', 'errors' => $errors);
		}

		if ($negated) {
			array_unshift($items, array('type' => 'negation'));
		}

		// JSON_UNESCAPED_SLASHES keeps the stored text readable and, more to the point, keeps it
		// identical to what the rule editor writes, so a rule authored here and one authored in the
		// admin are byte-comparable.
		return array('json' => json_encode($items, JSON_UNESCAPED_SLASHES), 'errors' => $errors);

	}

	/**
	 * Encodes one node into a flat list of stored items.
	 *
	 * @param array    $node
	 * @param int|null $productId
	 * @param string[] $errors     by reference
	 * @param bool     $isTopLevel brackets are omitted at the top level, where the rule IS the list
	 * @param bool     $validateReferences
	 * @return array[]
	 */
	protected static function encodeNode($node, $productId, &$errors, $isTopLevel = false, $validateReferences = true) {

		if (array_key_exists('not', $node)) {
			// The engine checks for negation only at $conditions[0] and wraps the WHOLE list in !( … ).
			// A nested "not" would silently negate more than the caller meant, so refuse it.
			$errors[] = '"not" is only supported at the top level of a rule.';
			return array();
		}

		$combinator = null;

		if (array_key_exists('all', $node)) {
			$combinator = 'and';
			$members = $node['all'];
		}
		elseif (array_key_exists('any', $node)) {
			$combinator = 'or';
			$members = $node['any'];
		}

		if ($combinator !== null) {

			if (!is_array($members) || !count($members)) {
				$errors[] = '"' . ($combinator === 'and' ? 'all' : 'any') . '" must hold at least one rule.';
				return array();
			}

			$items = array();

			foreach ($members as $index => $member) {

				if (!is_array($member)) {
					$errors[] = 'Rule members must be objects.';
					continue;
				}

				if ($index > 0) {
					$items[] = array('type' => 'combinator', 'kind' => $combinator);
				}

				$encoded = self::encodeNode($member, $productId, $errors, false, $validateReferences);

				// A nested group becomes a bracket, so its combinator cannot bleed into this level.
				// A single condition needs no bracket.
				if (count($encoded) === 1) {
					$items[] = $encoded[0];
				}
				else {
					$items[] = $encoded;
				}

			}

			return $items;

		}

		$condition = self::encodeCondition($node, $productId, $errors, $validateReferences);

		return ($condition === null) ? array() : array($condition);

	}

	/**
	 * One leaf condition.
	 *
	 * @param array    $node
	 * @param int|null $productId
	 * @param string[] $errors  by reference
	 * @param bool     $validateReferences
	 * @return array|null
	 */
	protected static function encodeCondition($node, $productId, &$errors, $validateReferences = true) {

		$operators = self::getOperators();

		// The generic form is handled FIRST, before the operator is judged: a custom condition type
		// need not use the built-in comparison operators at all, and rejecting it on that basis would
		// make the escape hatch useless for exactly the types it exists to carry.
		if (array_key_exists('condition', $node)) {
			return self::encodeGenericCondition($node, $errors, $validateReferences);
		}

		$operator = isset($node['operator']) ? (string) $node['operator'] : '';

		if (!in_array($operator, $operators, true)) {
			$errors[] = 'Unknown operator "' . $operator . '". Use one of: ' . implode(', ', $operators) . '.';
			return null;
		}

		$value = array_key_exists('value', $node) ? $node['value'] : null;

		if (array_key_exists('question', $node)) {

			$questionId = (int) $node['question'];

			$answerIds = $validateReferences ? self::getAnswerIdsOfQuestion($questionId) : array();

			if ($validateReferences && $answerIds === null) {
				$errors[] = 'Question ' . $questionId . ' does not exist.';
				return null;
			}

			if ($validateReferences && $productId !== null && self::getProductOfQuestion($questionId) !== (int) $productId) {
				$errors[] = 'Question ' . $questionId . ' belongs to a different product. A rule can only '
					. 'reference questions of its own product — one that does not can never be satisfied.';
				return null;
			}

			$field = isset($node['field']) ? (string) $node['field'] : 'selected';
			$answerId = (isset($node['answerId']) && $node['answerId'] !== '' && $node['answerId'] !== null) ? (int) $node['answerId'] : null;

			// The older spellings of "the selection" are still understood on the way in
			if (in_array($field, array('selectedAnswer.id', 'selection'), true)) {
				$field = 'selected';
			}

			// The question's type says which fields exist; when the question can be loaded, an unknown
			// field is refused here rather than stored and never satisfied.
			if ($validateReferences) {

				$fields = self::getQuestionFields($questionId);

				if (count($fields)) {

					$declared = null;
					foreach ($fields as $candidate) {
						if ($candidate->key === $field && ($answerId === null || (int) $candidate->answerId === $answerId)) {
							$declared = $candidate;
							break;
						}
					}

					if ($declared === null) {
						$known = array();
						foreach ($fields as $candidate) {
							$known[] = $candidate->key . (($candidate->answerId !== null) ? ' (answerId ' . $candidate->answerId . ')' : '');
						}
						$errors[] = 'Question ' . $questionId . ' has no field "' . $field . '"' . (($answerId !== null) ? ' for answer ' . $answerId : '') . '. Its fields: ' . implode(', ', array_unique($known)) . '.';
						return null;
					}

					if (!$declared->hasOperator($operator)) {
						$errors[] = 'The operator "' . $operator . '" cannot be used with field "' . $field . '" of question ' . $questionId . '. Use one of: ' . implode(', ', array_keys($declared->getOperators())) . '.';
						return null;
					}

					$valueError = $declared->getValueError($value);

					if ($valueError !== null) {
						$errors[] = 'Field "' . $field . '" of question ' . $questionId . ': ' . $valueError;
						return null;
					}

				}

			}

			// Comparing the selected answer means the value IS an answer id, so it can be checked.
			if ($validateReferences && $field === 'selected' && $value !== null && $value !== '') {

				if (count($answerIds) && !in_array((int) $value, $answerIds, true)) {
					$errors[] = 'Answer ' . $value . ' does not belong to question ' . $questionId . '.';
					return null;
				}

			}

			$condition = array(
				'type'       => 'QuestionProperty',
				'questionId' => (int) $questionId,
				'field'      => $field,
				'operator'   => $operator,
				'value'      => ($value === null) ? '' : (string) $value,
			);

			if ($answerId !== null) {
				$condition['answerId'] = $answerId;
			}

			return $condition;

		}

		if (array_key_exists('calculation', $node)) {

			return array(
				'type'     => 'Calculation',
				'calcId'   => (string) (int) $node['calculation'],
				'operator' => $operator,
				'value'    => (string) $value,
			);

		}

		if (array_key_exists('daysFrom', $node) || array_key_exists('daysTo', $node)) {
			return self::encodeDateDifference($node, $operator, $value, $productId, $errors, $validateReferences);
		}

		if (array_key_exists('customerGroup', $node)) {

			return array(
				'type'      => 'CustomerGroup',
				'fieldName' => (string) $node['customerGroup'],
				'operator'  => $operator,
				'value'     => (string) $value,
			);

		}

		$errors[] = 'A condition needs one of "question", "calculation", "daysFrom" and "daysTo", "customerGroup", or "condition" '
			. '(the generic form, for custom condition types). Got: ' . implode(', ', array_keys($node)) . '.';

		return null;

	}

	/**
	 * {"daysFrom": 11, "daysTo": 12, "operator": ">=", "value": 14}
	 *
	 * @param array    $node
	 * @param string   $operator
	 * @param mixed    $value
	 * @param int|null $productId
	 * @param string[] $errors  by reference
	 * @param bool     $validateReferences
	 * @return array|null
	 * @see ConfigboxConditionDateDifference
	 */
	protected static function encodeDateDifference($node, $operator, $value, $productId, &$errors, $validateReferences) {

		$sides = array();

		foreach (array('daysFrom', 'daysTo') as $key) {

			$subject = isset($node[$key]) ? $node[$key] : '';

			if (is_string($subject) && strtolower(trim($subject)) === 'today') {
				$sides[$key] = 'today';
				continue;
			}

			$questionId = is_numeric($subject) ? (int) $subject : 0;

			if ($questionId <= 0) {
				$errors[] = '"' . $key . '" needs the id of a date question, or "today".';
				return null;
			}

			if ($validateReferences) {

				if (self::getAnswerIdsOfQuestion($questionId) === null) {
					$errors[] = 'Question ' . $questionId . ' does not exist.';
					return null;
				}

				if ($productId !== null && self::getProductOfQuestion($questionId) !== (int) $productId) {
					$errors[] = 'Question ' . $questionId . ' belongs to a different product. A rule can only '
						. 'reference questions of its own product — one that does not can never be satisfied.';
					return null;
				}

				// No fields: the runtime cache does not know the question yet, so the check is skipped
				foreach (self::getQuestionFields($questionId) as $field) {
					if ($field->key === 'selected' && $field->kind !== ConfigboxQuestionField::KIND_DATE) {
						$errors[] = 'Question ' . $questionId . ' does not ask for a date.';
						return null;
					}
				}

			}

			$sides[$key] = $questionId;

		}

		if ($sides['daysFrom'] === $sides['daysTo']) {
			$errors[] = '"daysFrom" and "daysTo" must be two different dates.';
			return null;
		}

		if (!is_numeric($value)) {
			$errors[] = 'A difference in days is compared with a number.';
			return null;
		}

		return array(
			'type'           => 'DateDifference',
			'fromQuestionId' => $sides['daysFrom'],
			'toQuestionId'   => $sides['daysTo'],
			'operator'       => $operator,
			'value'          => (string) $value,
		);

	}

	/**
	 * The escape hatch: any condition type, built-in or custom, addressed by name with its own fields
	 * passed through untouched.
	 *
	 * A store adds condition types by dropping a CustomCondition<Name> class into its customization
	 * folder — ConfigboxCondition::getConditionTypeNames() discovers them at runtime — and those carry
	 * whatever fields their author chose (efka's Dimensions condition adds a `subValue`). Refusing
	 * them would make this vocabulary unusable on any install that has one, and inventing a schema for
	 * them would be guessing: the discovery seam reports type NAMES, not their fields.
	 *
	 * So the fields are the caller's business and travel verbatim. What IS checked is that the type
	 * exists, because a typo'd type name throws inside the engine at evaluation time rather than here.
	 *
	 * @param array    $node
	 * @param string[] $errors  by reference
	 * @param bool     $validateReferences
	 * @return array|null
	 */
	protected static function encodeGenericCondition($node, &$errors, $validateReferences = true) {

		$type = (string) $node['condition'];

		if ($type === '') {
			$errors[] = '"condition" needs the name of a condition type.';
			return null;
		}

		if ($validateReferences && !in_array($type, self::getConditionTypeNames(), true)) {
			$errors[] = 'Unknown condition type "' . $type . '". Available: ' . implode(', ', self::getConditionTypeNames()) . '.';
			return null;
		}

		$condition = array('type' => $type);

		foreach ($node as $key => $value) {
			if ($key !== 'condition') {
				$condition[$key] = is_array($value) ? $value : (string) $value;
			}
		}

		return $condition;

	}

	/**
	 * Every rule condition type this install has — built-in and custom.
	 *
	 * @return string[]
	 */
	public static function getConditionTypeNames() {

		$names = ConfigboxCondition::getConditionTypeNames();

		// 'Negation' is structural, not a condition a caller writes; `not` expresses it.
		return array_values(array_filter($names, function($name) {
			return strtolower($name) !== 'negation';
		}));

	}

	// ---------------------------------------------------------------------------------------------
	// Stored format -> authoring form
	// ---------------------------------------------------------------------------------------------

	/**
	 * Reads a stored rule back into the authoring form — but only when that is provably lossless.
	 *
	 * THE ROUND-TRIP INVARIANT. A caller reads a rule, edits one value, and sends it back; if the
	 * decoding lost something, the rule silently changes meaning. So this decodes, RE-ENCODES its own
	 * output, and hands back the authoring form only when the re-encoding MEANS THE SAME THING as
	 * what was stored. Anything else — a custom condition type, a nesting this vocabulary cannot
	 * express — comes back as `{"raw": "…"}`, which `encode()` accepts unchanged. That way "you got
	 * the vocabulary" is a guarantee rather than a hope, and a rule this helper does not understand
	 * still round-trips untouched.
	 *
	 * The comparison is SEMANTIC, not byte-for-byte, and that is not a weakening — it is the only
	 * workable form. Rules in a real store were written by several generations of editor and vary in
	 * key order, in whether ids are JSON numbers or strings, and in whether a combinator says "or" or
	 * "OR". None of that changes what a rule means (the engine stringly-compares and lowercases), but
	 * all of it defeats a byte comparison, which would have sent essentially every existing rule back
	 * as raw and made this useless.
	 *
	 * What is therefore NOT promised: re-storing a rule you read may normalise its key order and
	 * scalar types. What IS promised: it will evaluate identically.
	 *
	 * @param string $storedJson
	 * @return array|null
	 */
	public static function decode($storedJson) {

		$storedJson = (string) $storedJson;

		if ($storedJson === '' || $storedJson === '[]') {
			return null;
		}

		$items = json_decode($storedJson, true);

		if (!is_array($items) || !count($items)) {
			return array('raw' => $storedJson);
		}

		$negated = false;

		if (isset($items[0]['type']) && strtolower($items[0]['type']) === 'negation') {
			$negated = true;
			$items = array_slice($items, 1);
		}

		$decoded = self::decodeItems($items);

		if ($decoded === null) {
			return array(
				'raw'    => $storedJson,
				'reason' => 'This rule uses a structure or condition type the authoring vocabulary cannot express '
					. '(a custom condition, or and/or mixed on one level). Send it back unchanged to keep it.',
			);
		}

		$vocabulary = $negated ? array('not' => $decoded) : $decoded;

		// Prove it before promising it.
		$reencoded = self::encode($vocabulary, null, false);

		if (count($reencoded['errors'])) {
			return array(
				'raw'    => $storedJson,
				'reason' => 'This rule does not survive a round trip: ' . implode(' ', $reencoded['errors'])
					. ' Send it back unchanged to keep it.',
			);
		}

		if (!self::rulesAreEquivalent($reencoded['json'], $storedJson)) {
			return array(
				'raw'    => $storedJson,
				'reason' => 'Re-encoding this rule would change its meaning, so it is returned as stored. '
					. 'Send it back unchanged to keep it.',
			);
		}

		return $vocabulary;

	}

	/**
	 * Whether two stored rules mean the same thing.
	 *
	 * Compares the parsed structures after normalising the things the engine does not distinguish:
	 * key order, scalar type (it compares values as strings), and the case of `type` and `kind`
	 * (`getConditionsCode()` lowercases both before matching). Anything that survives that
	 * normalisation IS a difference in meaning.
	 *
	 * @param string $a
	 * @param string $b
	 * @return bool
	 */
	public static function rulesAreEquivalent($a, $b) {

		$decodedA = json_decode((string) $a, true);
		$decodedB = json_decode((string) $b, true);

		if (!is_array($decodedA) || !is_array($decodedB)) {
			return false;
		}

		return self::normaliseForComparison($decodedA) === self::normaliseForComparison($decodedB);

	}

	/**
	 * @param mixed $node
	 * @return mixed
	 */
	protected static function normaliseForComparison($node) {

		if (is_array($node)) {

			$out = array();

			foreach ($node as $key => $value) {
				// `type` and `kind` are matched case-insensitively by the engine, so "OR" and "or" are
				// the same combinator and must not read as a difference.
				if (($key === 'type' || $key === 'kind') && is_string($value)) {
					$out[$key] = strtolower($value);
				}
				else {
					$out[$key] = self::normaliseForComparison($value);
				}
			}

			// A list keeps its order (it is an infix stream); a condition object does not.
			if (!self::isList($node)) {
				ksort($out);
			}

			return $out;

		}

		// Ids and values are compared as strings by the engine, so 22 and "22" are one value.
		if (is_int($node) || is_float($node)) {
			return (string) $node;
		}

		if ($node === null) {
			return '';
		}

		return $node;

	}

	/**
	 * @param array $array
	 * @return bool
	 */
	protected static function isList(array $array) {
		return ($array === array()) || (array_keys($array) === range(0, count($array) - 1));
	}

	/**
	 * Turns one level of the token stream into a node, or null when it cannot be expressed.
	 *
	 * Mixed `and`/`or` on one level is left to the round-trip check rather than guessed at: the engine
	 * evaluates the level as PHP, where `&&` binds tighter than `||`, and reproducing that by
	 * inserting brackets would change the stored bytes. Such a rule comes back as raw.
	 *
	 * @param array[] $items
	 * @return array|null
	 */
	protected static function decodeItems($items) {

		$operands = array();
		$combinators = array();

		foreach ($items as $item) {

			if (is_array($item) && !isset($item['type'])) {

				// A bracket: recurse.
				$nested = self::decodeItems($item);

				if ($nested === null) {
					return null;
				}

				$operands[] = $nested;
				continue;

			}

			if (!is_array($item) || !isset($item['type'])) {
				return null;
			}

			if ($item['type'] === 'combinator') {
				$kind = isset($item['kind']) ? strtolower((string) $item['kind']) : '';
				if ($kind !== 'and' && $kind !== 'or') {
					return null;
				}
				$combinators[] = $kind;
				continue;
			}

			$condition = self::decodeCondition($item);

			if ($condition === null) {
				return null;
			}

			$operands[] = $condition;

		}

		if (!count($operands)) {
			return null;
		}

		if (count($operands) === 1) {
			return $operands[0];
		}

		$kinds = array_unique($combinators);

		if (count($kinds) !== 1) {
			// Mixed or missing combinators — not expressible without changing the bytes.
			return null;
		}

		return (reset($kinds) === 'and') ? array('all' => $operands) : array('any' => $operands);

	}

	/**
	 * @param array $item
	 * @return array|null
	 */
	protected static function decodeCondition($item) {

		$type = strtolower((string) $item['type']);

		$operator = isset($item['operator']) ? (string) $item['operator'] : '';
		$value = isset($item['value']) ? $item['value'] : '';

		// The friendly forms are only offered when the condition is EXACTLY what they describe: a
		// known type, a known operator, and no keys beyond the ones they model. Anything carrying
		// more falls through to the generic form, which promises nothing about keys and therefore
		// cannot lose them.
		$expectedKeys = array(
			'questionproperty' => array('type', 'questionId', 'field', 'answerId', 'operator', 'value'),
			'calculation'      => array('type', 'calcId', 'operator', 'value'),
			'customergroup'    => array('type', 'fieldName', 'operator', 'value'),
			'datedifference'   => array('type', 'fromQuestionId', 'toQuestionId', 'operator', 'value'),
		);

		if (isset($expectedKeys[$type])) {

			$extra = array_diff(array_keys($item), $expectedKeys[$type]);

			if (count($extra) || !in_array($operator, self::getOperators(), true)) {
				$type = '';
			}

		}

		if ($type === 'questionproperty') {

			$out = array('question' => (int) $item['questionId']);

			$field = isset($item['field']) ? (string) $item['field'] : 'selected';

			// Only carried when it is not the default, so the common rule reads cleanly.
			if ($field !== 'selected') {
				$out['field'] = $field;
			}

			if (isset($item['answerId']) && $item['answerId'] !== '') {
				$out['answerId'] = (int) $item['answerId'];
			}

			$out['operator'] = $operator;
			$out['value'] = self::normaliseValue($value);

			return $out;

		}

		if ($type === 'calculation') {
			return array(
				'calculation' => (int) $item['calcId'],
				'operator'    => $operator,
				'value'       => self::normaliseValue($value),
			);
		}

		if ($type === 'datedifference' && isset($item['fromQuestionId'], $item['toQuestionId'])) {
			return array(
				'daysFrom' => self::normaliseValue($item['fromQuestionId']),
				'daysTo'   => self::normaliseValue($item['toQuestionId']),
				'operator' => $operator,
				'value'    => self::normaliseValue($value),
			);
		}

		if ($type === 'customergroup') {
			return array(
				'customerGroup' => (string) $item['fieldName'],
				'operator'      => $operator,
				'value'         => self::normaliseValue($value),
			);
		}

		// A custom condition type the store added. Not ours to reinterpret — but it round-trips
		// through the generic form, so a rule using one can still be read, edited and sent back.
		$out = array('condition' => (string) $item['type']);

		foreach ($item as $key => $value) {
			if ($key !== 'type') {
				$out[$key] = self::normaliseValue($value);
			}
		}

		return $out;

	}

	/**
	 * Numeric strings come back as numbers so a caller can compare them without knowing the storage
	 * quirk. The round-trip check is what makes this safe: if turning `"22"` into `22` and back does
	 * not reproduce the stored bytes, the rule is returned raw instead.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	protected static function normaliseValue($value) {

		if (is_string($value) && $value !== '' && ctype_digit($value)) {
			return (int) $value;
		}

		return $value;

	}

	// ---------------------------------------------------------------------------------------------
	// Discovery
	// ---------------------------------------------------------------------------------------------

	/**
	 * Everything needed to write a rule for one product: the vocabulary, the operators, and the
	 * questions and answers that may be referenced, with their titles.
	 *
	 * The referenceable list is the point. Without it an assistant has to guess ids, and a wrong one
	 * produces a rule that is never satisfied and silently hides whatever it governs.
	 *
	 * @param int $productId
	 * @return array
	 */
	public static function describe($productId) {

		$productId = (int) $productId;

		$questions = array();

		foreach (self::getQuestionsOfProduct($productId) as $question) {

			$entry = array(
				'questionId' => (int) $question->id,
				'title'      => (string) $question->title,
				'type'       => (string) $question->question_type,
			);

			$answers = array();

			foreach (self::getAnswersOfQuestion($question->id) as $answer) {
				$answers[] = array('id' => (int) $answer->id, 'title' => (string) $answer->title);
			}

			if (count($answers)) {
				$entry['answers'] = $answers;
			}

			// What a condition on this question can compare - declared by the question's type, so a
			// custom type's members appear here exactly like the stock fields.
			$entry['fields'] = array();
			foreach (self::getQuestionFields($question->id) as $field) {
				$entry['fields'][] = $field->describe((string) $question->title);
			}

			$questions[] = $entry;

		}

		// Which condition types this install actually has. Custom ones are the reason the generic
		// `{"condition": …}` form exists, and an assistant cannot use one it does not know about.
		$available = self::getConditionTypeNames();
		$custom = array_values(array_diff($available, array('QuestionProperty', 'Calculation', 'DateDifference', 'CustomerGroup')));

		return array(
			'productId'      => $productId,
			'operators'      => self::getOperators(),
			'questionFields' => 'Each question lists what a condition can compare under "fields": the key to '
				. 'send as "field", its kind (choice, number, date, text), the operators it takes and, for a '
				. 'choice, the values it can hold. "selected" is the default field.',
			'conditionTypes' => array(
				'available' => $available,
				'custom'    => $custom,
				'note'      => 'The friendly forms ("question", "calculation", "daysFrom"/"daysTo", "customerGroup") cover the built-in '
					. 'types, and "question" covers every field a question type declares - stock or custom. A '
					. 'condition type that is not about a question (listed under custom) is written as '
					. '{"condition": "<Type>", …}, whose remaining keys are passed to that condition verbatim.',
			),
			'questions'      => $questions,
			'schema'         => self::getVocabularySchema(),
			'examples'       => array(
				array(
					'meaning' => 'Only when question 11 has answer 22 selected.',
					'rule'    => array('question' => 11, 'operator' => '==', 'value' => 22),
				),
				array(
					'meaning' => 'When question 11 is answer 22 AND question 13 is answer 30.',
					'rule'    => array('all' => array(
						array('question' => 11, 'operator' => '==', 'value' => 22),
						array('question' => 13, 'operator' => '==', 'value' => 30),
					)),
				),
				array(
					'meaning' => 'When question 11 is 22, and either 13 is 30 or 14 is 40.',
					'rule'    => array('all' => array(
						array('question' => 11, 'operator' => '==', 'value' => 22),
						array('any' => array(
							array('question' => 13, 'operator' => '==', 'value' => 30),
							array('question' => 14, 'operator' => '==', 'value' => 40),
						)),
					)),
				),
				array(
					'meaning' => 'When question 11 has nothing selected.',
					'rule'    => array('question' => 11, 'operator' => '==', 'value' => null),
				),
				array(
					'meaning' => 'When the date in question 16 is at least 14 days after the date in question 15.',
					'rule'    => array('daysFrom' => 15, 'daysTo' => 16, 'operator' => '>=', 'value' => 14),
				),
				array(
					'meaning' => 'When the date in question 15 is less than 5 days from today.',
					'rule'    => array('daysFrom' => 'today', 'daysTo' => 15, 'operator' => '<', 'value' => 5),
				),
			),
		);

	}

	/**
	 * The questions of a product, read through the ADMIN MODELS rather than the runtime cache.
	 *
	 * This matters more than it looks. ConfigboxCacheHelper's assignment map is the natural way to
	 * ask "which questions does this product have", and it is the WRONG one here: without APCu the
	 * cache is file-backed, and a CLI process (which is what the MCP server is) sees a different,
	 * staler copy than the web process that wrote it. Measured on a freshly seeded product: the web
	 * request saw 12 questions and the CLI saw NONE, repeatably.
	 *
	 * An authoring tool must therefore read what is actually stored. Every other MCP tool already
	 * does, by going through the models — this is the one place that had reached for the cache.
	 *
	 * @param int $productId
	 * @return ConfigboxRecordQuestion[]
	 */
	protected static function getQuestionsOfProduct($productId) {

		$pageModel = KenedoModel::getModel('ConfigboxModelPages');
		$pages = $pageModel->getRecords(array('pages.product_id' => (int) $productId));

		if (!$pages) {
			return array();
		}

		$questionModel = KenedoModel::getModel('ConfigboxModelQuestions');

		$questions = array();

		foreach ($pages as $page) {

			$pageQuestions = $questionModel->getRecords(array('questions.page_id' => (int) $page->id));

			if ($pageQuestions) {
				foreach ($pageQuestions as $question) {
					$questions[] = $question;
				}
			}

		}

		return $questions;

	}

	/**
	 * @param int $questionId
	 * @return ConfigboxRecordAnswer[]
	 */
	protected static function getAnswersOfQuestion($questionId) {

		$answerModel = KenedoModel::getModel('ConfigboxModelAnswers');
		$answers = $answerModel->getRecords(array('answers.question_id' => (int) $questionId));

		return $answers ? $answers : array();

	}

	/**
	 * @param int $questionId
	 * @return int
	 */
	public static function getProductOfQuestion($questionId) {

		// Through the models, NOT ConfigboxCacheHelper's assignment map — see getQuestionsOfProduct()
		// for why. Using the cache here would make the cross-product check reject a perfectly valid
		// rule on any question the cache has not caught up with, which on a fresh catalog is all of
		// them.
		$question = KenedoModel::getModel('ConfigboxModelQuestions')->getRecord((int) $questionId);

		if (!$question || empty($question->page_id)) {
			return 0;
		}

		$page = KenedoModel::getModel('ConfigboxModelPages')->getRecord((int) $question->page_id);

		return $page ? (int) $page->product_id : 0;

	}

	/**
	 * Whether a question exists, and its answer ids — read through the models for the same reason.
	 *
	 * @param int $questionId
	 * @return int[]|null  the answer ids, or null when the question does not exist
	 */
	public static function getAnswerIdsOfQuestion($questionId) {

		$question = KenedoModel::getModel('ConfigboxModelQuestions')->getRecord((int) $questionId);

		if (!$question) {
			return null;
		}

		$ids = array();

		foreach (self::getAnswersOfQuestion($questionId) as $answer) {
			$ids[] = (int) $answer->id;
		}

		return $ids;

	}

	/**
	 * The product a record belongs to, for reference checking.
	 *
	 * Not symmetric across entities: a question maps to its product directly, while an ANSWER has to
	 * be resolved through its question first.
	 *
	 * @param string $entity  'question' or 'answer'
	 * @param ConfigboxRecordQuestion|ConfigboxRecordAnswer|null $record
	 * @return int  0 when it cannot be determined
	 */
	public static function getProductOfRecord($entity, $record) {

		if (!$record) {
			return 0;
		}

		if ($entity === 'question') {
			return self::getProductOfQuestion($record->id);
		}

		if ($entity === 'answer') {
			return isset($record->question_id) ? self::getProductOfQuestion($record->question_id) : 0;
		}

		return 0;

	}

}
