<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The condition that compares a FIELD of a question - its answer, its entry, its price, a custom
 * field, or a part of a composite selection - with a value.
 *
 * It knows nothing about question types. What a question offers, how a value is read and how it
 * compares is declared by the question's class (ConfigboxQuestion::getRuleFields / getFieldValue,
 * ConfigboxQuestionField::matches), and this class only wires that declaration to the rules
 * engine: evaluation, the chip in the editor, save-time validation, the delete guards and the id
 * remapping for copy and transfer. A custom question type therefore never needs a condition class
 * of its own; it declares fields.
 *
 * Stored shape:
 *
 *   {"type":"QuestionProperty","questionId":42,"field":"selected","operator":"==","value":"57"}
 *   {"type":"QuestionProperty","questionId":42,"field":"quantity","answerId":57,"operator":">=","value":"3"}
 *
 * `answerId` is only there for a field declared per answer (ConfigboxQuestionField::$answerId).
 * `value` is an answer id exactly when the field's choices are the question's answers - that is
 * what remapReferences() and the delete guard go by.
 *
 * @see ConfigboxQuestion::getRuleFields()
 * @see ConfigboxQuestionField
 */
class ConfigboxConditionQuestionProperty extends ConfigboxCondition {

	function getTypeTitle() {
		return KText::_('Answers to questions');
	}

	/**
	 * The question conditions have no panel of their own - the rule editor lists them per question,
	 * see getQuestionConditionsHtml().
	 */
	function showPanel() {
		return false;
	}

	function getConditionsPanelHtml($ruleEditorView) {
		return '';
	}

	/**
	 * The stored condition in the current vocabulary, whatever vocabulary wrote it (`selectedAnswer.id`
	 * or `selection` for `selected`, a string questionId, the pre-3.6 `data` wrapper). Migration 3.8.26
	 * rewrote the rules on questions and answers and 3.8.29 every other rule column a model declares,
	 * but a condition can still reach this class from a column neither knows - a customization's own
	 * table - or from a writer that still emits the old names. So every method that reads a condition
	 * normalizes it first; the cost is a handful of isset() calls.
	 *
	 * @param array|mixed $conditionData
	 * @return array|mixed
	 * @see ConfigboxRulesJsonHelper::normalizeItem()
	 */
	protected static function normalized($conditionData) {
		return is_array($conditionData) ? ConfigboxRulesJsonHelper::normalizeItem($conditionData) : $conditionData;
	}


	/**
	 * Whether the selections satisfy the condition.
	 *
	 * A condition on a question that no longer exists, or on a field its type does not declare, is
	 * never satisfied - except "is not answered" style comparisons, which hold for a question that is
	 * not there to be answered. Save-time validation refuses both cases, so this is about rules
	 * written before the question went away.
	 *
	 * @inheritDoc
	 */
	function getEvaluationResult($conditionData, $selections) {

		$conditionData = self::normalized($conditionData);

		$questionId = isset($conditionData['questionId']) ? (int) $conditionData['questionId'] : 0;
		$operator = isset($conditionData['operator']) ? (string) $conditionData['operator'] : '==';
		$shouldValue = isset($conditionData['value']) ? $conditionData['value'] : '';

		$field = $this->getFieldOf($conditionData);

		if ($field === null) {
			$stub = new ConfigboxQuestionField('', '', ConfigboxQuestionField::KIND_TEXT);
			return $stub->matches(null, $operator, $shouldValue);
		}

		$selection = (isset($selections[$questionId])) ? $selections[$questionId] : null;
		$question = ConfigboxQuestion::getQuestion($questionId);

		$isValue = $question->getFieldValue($field->key, $selection, $field->answerId, $selections);

		return $field->matches($isValue, $operator, $shouldValue);

	}

	/**
	 * The declared field a stored condition refers to, or null when the question is gone or its type
	 * does not declare the field (any more).
	 *
	 * @param array $conditionData
	 * @return ConfigboxQuestionField|null
	 */
	protected function getFieldOf($conditionData) {

		$conditionData = self::normalized($conditionData);

		$questionId = isset($conditionData['questionId']) ? (int) $conditionData['questionId'] : 0;

		if (!$questionId || ConfigboxQuestion::questionExists($questionId) == false) {
			return null;
		}

		$key = isset($conditionData['field']) ? (string) $conditionData['field'] : '';
		$answerId = (isset($conditionData['answerId']) && $conditionData['answerId'] !== '') ? (int) $conditionData['answerId'] : null;

		return ConfigboxQuestion::getQuestion($questionId)->findRuleField($key, $answerId);

	}

	/**
	 * The chip: "<field of question> <operator> <value>". For a choice field the value is fixed and
	 * shown by its label; for the other kinds it is an input while editing.
	 *
	 * Every data-* attribute round-trips into the stored condition (rule-editor.js harvests them
	 * wholesale, camel-casing the names), the input by its data-data-key. Nothing else on the chip
	 * may carry a data-* attribute.
	 *
	 * @inheritDoc
	 */
	function getConditionHtml($conditionData, $forEditing = true) {

		$conditionData = self::normalized($conditionData);

		$questionId = isset($conditionData['questionId']) ? (int) $conditionData['questionId'] : 0;
		$key = isset($conditionData['field']) ? (string) $conditionData['field'] : '';
		$answerId = (isset($conditionData['answerId']) && $conditionData['answerId'] !== '') ? (int) $conditionData['answerId'] : null;
		$operator = isset($conditionData['operator']) ? (string) $conditionData['operator'] : '==';
		$value = isset($conditionData['value']) ? $conditionData['value'] : '';

		$field = $this->getFieldOf($conditionData);

		if ($field !== null) {
			$questionTitle = ConfigboxRulesHelper::getQuestionTitle($questionId);
			$conditionName = $field->getTitle($questionTitle);
		}
		else {
			// The question was deleted, or its type stopped declaring the field: name what is left so
			// the admin can find and remove the condition instead of the editor going down.
			$field = new ConfigboxQuestionField($key, $key.' %s', ConfigboxQuestionField::KIND_TEXT);
			$questionTitle = ConfigboxQuestion::questionExists($questionId) ? ConfigboxRulesHelper::getQuestionTitle($questionId) : KText::sprintf('[deleted question #%s]', $questionId);
			$conditionName = KText::sprintf('%s of %s', $key, $questionTitle);
		}

		$operators = $field->getOperators();
		$operatorText = isset($operators[$operator]) ? $operators[$operator] : $operator;
		$shortOperators = (count($operators) === 2);
		$valueIsFixed = ($field->kind === ConfigboxQuestionField::KIND_CHOICE && !$field->selectInput);
		$valueIsPicked = ($field->kind === ConfigboxQuestionField::KIND_CHOICE && $field->selectInput);

		ob_start();

		?>
		<span
			class="item condition questionproperty<?php echo ($shortOperators) ? ' cb-rule-condition--short-operators' : '';?>"
			data-type="QuestionProperty"
			data-question-id="<?php echo intval($questionId);?>"
			data-field="<?php echo hsc($key);?>"
			<?php if ($answerId !== null) { ?>data-answer-id="<?php echo intval($answerId);?>"<?php } ?>
			data-operator="<?php echo hsc($operator);?>"
			<?php if ($valueIsFixed || !$forEditing) { ?>data-value="<?php echo hsc($value);?>"<?php } ?>
			>

			<span class="cb-rule-condition-name"><?php echo hsc($conditionName);?></span>

			<span class="cb-rule-condition-operator"><?php echo hsc($operatorText);?></span>

			<?php if ($valueIsFixed || !$forEditing) { ?>
				<span class="cb-rule-condition-value"><?php echo hsc($field->getValueLabel($value));?></span>
			<?php } elseif ($valueIsPicked) { ?>
				<select class="input" data-data-key="value">
					<option value=""<?php echo ((string) $value === '') ? ' selected' : '';?>><?php echo hsc($field->getValueLabel(''));?></option>
					<?php foreach ((array) $field->choices as $choiceValue => $choiceLabel) { ?>
						<option value="<?php echo hsc($choiceValue);?>"<?php echo ((string) $value === (string) $choiceValue) ? ' selected' : '';?>><?php echo hsc($choiceLabel);?></option>
					<?php } ?>
				</select>
			<?php } else { ?>
				<input class="input" data-data-key="value" type="<?php echo ($field->kind === ConfigboxQuestionField::KIND_DATE) ? 'date' : 'text';?>" value="<?php echo hsc($value);?>" />
			<?php } ?>

		</span>
		<?php

		return ob_get_clean();

	}

	/**
	 * The conditions one question offers, as chips grouped under the field groups, for the rule
	 * editor's question list. A choice field gives one chip per choice plus "not answered" - or, when
	 * it asks for a dropdown (selectInput), one chip with the choices to pick from; the other kinds
	 * one chip with an empty value.
	 *
	 * @param ConfigboxQuestion $question
	 * @return string
	 */
	function getQuestionConditionsHtml(ConfigboxQuestion $question) {

		$groups = array();

		foreach ($question->getRuleFields() as $field) {

			$groupTitle = ($field->group !== '') ? $field->group : KText::_('Related to answers');

			if (!isset($groups[$groupTitle])) {
				$groups[$groupTitle] = array();
			}

			$blueprint = array(
				'type'       => 'QuestionProperty',
				'questionId' => $question->id,
				'field'      => $field->key,
				'operator'   => '==',
				'value'      => '',
			);

			if ($field->answerId !== null) {
				$blueprint['answerId'] = $field->answerId;
			}

			if ($field->kind === ConfigboxQuestionField::KIND_CHOICE && !$field->selectInput) {

				foreach ((array) $field->choices as $value => $label) {
					$blueprint['value'] = (string) $value;
					$groups[$groupTitle][] = $this->getConditionHtml($blueprint);
				}

				$blueprint['value'] = '';
				$groups[$groupTitle][] = $this->getConditionHtml($blueprint);

			}
			else {
				$groups[$groupTitle][] = $this->getConditionHtml($blueprint);
			}

		}

		ob_start();

		foreach ($groups as $groupTitle => $chips) {
			?>
			<h3 class="cb-rule-conditions-group-heading"><?php echo hsc($groupTitle);?></h3>
			<ul class="cb-rule-conditions-list">
				<?php foreach ($chips as $chip) { ?>
					<li><?php echo $chip;?></li>
				<?php } ?>
			</ul>
			<?php
		}

		return ob_get_clean();

	}

	/**
	 * @inheritDoc
	 */
	function getValidationErrors($conditionData) {

		$conditionData = self::normalized($conditionData);

		// The comparison has to be one of the six at all - checked before anything that needs the
		// question, so a rule on a deleted question still names a bad operator
		$errors = parent::getValidationErrors($conditionData);

		$questionId = (isset($conditionData['questionId'])) ? $conditionData['questionId'] : '';
		$key = (isset($conditionData['field'])) ? $conditionData['field'] : '';
		$operator = (isset($conditionData['operator'])) ? $conditionData['operator'] : '';
		$value = (isset($conditionData['value'])) ? $conditionData['value'] : '';
		$answerId = (isset($conditionData['answerId']) && $conditionData['answerId'] !== '') ? $conditionData['answerId'] : null;

		if (!is_numeric($questionId) || intval($questionId) <= 0) {
			$errors[] = KText::_('The condition has no question set.');
			return $errors;
		}

		// Checked against the database rather than the cache on purpose: the cache is APCu-backed
		// for the web process and file-backed on CLI, so an authoring tool would get a stale answer
		// and refuse a rule that is perfectly valid on a freshly seeded catalog.
		if ($this->questionExists($questionId) == false) {
			$errors[] = KText::sprintf('Question with ID %s does not exist (any more).', intval($questionId));
			return $errors;
		}

		if (!is_string($key) || $key === '') {
			$errors[] = KText::_('The condition has no field set.');
			return $errors;
		}

		// The field declaration needs the loaded question. When the runtime cache does not know the
		// question yet (a CLI process reading a catalog the web process just wrote), the checks
		// that need the declaration are skipped rather than failed - the reference checks above
		// already ran, and the rules engine reports an undeclared field as "never satisfied".
		try {
			$question = ConfigboxQuestion::getQuestion((int) $questionId);
		}
		catch (Exception $e) {
			KLog::log('Rule validation could not load question '.$questionId.' to check field "'.$key.'" ('.$e->getMessage().'), skipping the field checks.', 'warning');
			return $errors;
		}

		$field = $question->findRuleField($key, ($answerId !== null) ? (int) $answerId : null);

		if ($field === null) {
			$errors[] = KText::sprintf('Question "%s" has no rule field called "%s".', $question->title, $key.(($answerId !== null) ? ' (answer '.intval($answerId).')' : ''));
			return $errors;
		}

		if (is_string($operator) && array_key_exists($operator, $this->getOperators()) && !$field->hasOperator($operator)) {
			$errors[] = KText::sprintf('The comparison "%s" cannot be used with "%s".', $operator, $field->getTitle($question->title));
		}

		$valueError = $field->getValueError($value);

		if ($valueError !== null) {
			$errors[] = $valueError;
		}
		elseif ($field->choicesAreAnswers && $value !== '' && $value !== null) {

			// An answer of another question can never be selected in this one, which makes the
			// condition unsatisfiable without ever saying so. Database again, not the cache.
			if (!is_numeric($value) || intval($value) <= 0) {
				$errors[] = KText::sprintf('"%s" is not an answer ID.', (is_scalar($value)) ? $value : gettype($value));
			}
			elseif ($this->answerBelongsToQuestion($value, $questionId) == false) {
				$errors[] = KText::sprintf('Answer with ID %s is not an answer of question with ID %s.', intval($value), intval($questionId));
			}

		}

		return $errors;

	}

	/**
	 * @param int $questionId
	 * @return bool
	 */
	protected function questionExists($questionId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_questions` WHERE `id` = :id", array('id' => (int) $questionId));

		return (intval($db->loadResult()) != 0);

	}

	/**
	 * @param int $answerId
	 * @param int $questionId
	 * @return bool
	 */
	protected function answerBelongsToQuestion($answerId, $questionId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_answers` WHERE `id` = :answerId AND `question_id` = :questionId", array('answerId' => (int) $answerId, 'questionId' => (int) $questionId));

		return (intval($db->loadResult()) != 0);

	}

	function containsQuestionId($conditionData, $questionId) {
		$conditionData = self::normalized($conditionData);
		return (isset($conditionData['questionId']) && (int) $conditionData['questionId'] === (int) $questionId);
	}

	function containsAnswerId($conditionData, $answerId) {

		$conditionData = self::normalized($conditionData);

		if (isset($conditionData['answerId']) && (int) $conditionData['answerId'] === (int) $answerId) {
			return true;
		}

		$field = $this->getFieldOf($conditionData);

		if ($field !== null && $field->choicesAreAnswers && isset($conditionData['value']) && $conditionData['value'] !== '') {
			return ((int) $conditionData['value'] === (int) $answerId);
		}

		return false;

	}

	/**
	 * @inheritDoc
	 */
	function getCopiedConditionData($conditionData, $copyIds) {
		return self::remapReferences($conditionData, $copyIds);
	}

	/**
	 * The stored condition with every record id it holds pointed at the copies: the question, the
	 * answer a per-answer field is about, and the value when the field's choices are answers.
	 *
	 * Shared by product copy and product transfer, which is why it works WITHOUT loading the SOURCE
	 * question: at import time the source does not exist in this database. It asks the TARGET
	 * question instead - the one the ids have just been pointed at - which both callers have created
	 * by the time they re-aim references.
	 *
	 * @param array $conditionData
	 * @param array $copyIds As produced by KenedoModel::recordCopyId
	 * @return array
	 * @see KenedoModel::getCopiedId()
	 * @see ConfigboxProductTransferImportHelper
	 */
	public static function remapReferences($conditionData, $copyIds) {

		$conditionData = self::normalized($conditionData);

		if (!empty($conditionData['questionId'])) {
			$conditionData['questionId'] = KenedoModel::getCopiedId($copyIds, 'questions', $conditionData['questionId']);
		}

		if (!empty($conditionData['answerId'])) {
			$conditionData['answerId'] = KenedoModel::getCopiedId($copyIds, 'answers', $conditionData['answerId']);
		}

		if (!empty($conditionData['value']) && is_numeric($conditionData['value']) && !empty($conditionData['questionId'])) {
			if (self::valueIsAnswerId($conditionData, (int) $conditionData['questionId'])) {
				$conditionData['value'] = KenedoModel::getCopiedId($copyIds, 'answers', $conditionData['value']);
			}
		}

		return $conditionData;

	}

	/**
	 * Whether this condition's (or term's) `value` holds an answer id.
	 *
	 * ASKED OF THE FIELD, not of the field's NAME - the same thing save-time validation and the
	 * delete guard ask, and what this class's own contract says the remap goes by: a `value` is an
	 * answer id exactly when the field's choices are the question's answers
	 * (ConfigboxQuestionField::$choicesAreAnswers). `selected` is merely the field the STOCK
	 * declaration marks that way; a question type is free to declare another one, or to drop
	 * `selected` altogether as the quantity type does.
	 *
	 * Going by the name `selected` alone is what let an imported rule keep the SOURCE install's
	 * answer id whenever the condition named such a type-declared field. Nothing reports it: no
	 * query fails, the rule is simply comparing against an id this install does not have, so it
	 * never holds and the question or answer it guards never appears.
	 *
	 * THE QUESTION ASKED IS THE TARGET ONE, already remapped by the caller, and it is loadable at
	 * this point: copy and import both create every record before re-aiming any reference, and the
	 * import's own transaction sees its uncommitted rows on the same connection.
	 *
	 * FALLING BACK when it cannot be loaded at all - a reference pointing outside what was copied,
	 * at a question this install does not have - the stock rule is the best guess left: `selected`
	 * is an answer id when the question has answer rows. Deliberately NOT a fallback for a question
	 * that loads but does not declare the field: that answer is "no", and it is the declaration's
	 * to give.
	 *
	 * @param array $conditionData
	 * @param int   $questionId The question as the caller has just re-aimed it
	 * @return bool
	 * @see ConfigboxConditionQuestionProperty::containsAnswerId() the same question, at delete time
	 */
	protected static function valueIsAnswerId($conditionData, $questionId) {

		$key = isset($conditionData['field']) ? (string) $conditionData['field'] : '';
		$answerId = (isset($conditionData['answerId']) && $conditionData['answerId'] !== '') ? (int) $conditionData['answerId'] : null;

		try {
			$question = ConfigboxQuestion::getQuestion($questionId);
		}
		catch (Throwable $e) {
			// The question is not in this install - fall back on the proxy
			return ($key === 'selected' && self::questionTakesAnswers($questionId));
		}

		// BOTH SETS, because this remap serves rules and formulas alike: a rule condition names a
		// rule field, a formula term a calc field, and a type may declare a field in one set only
		// (the upload type keeps `selected` for rules and drops it for formulas).
		$field = $question->findRuleField($key, $answerId);

		if ($field === null) {
			$field = $question->findCalcField($key, $answerId);
		}

		return ($field !== null && $field->choicesAreAnswers);

	}

	/**
	 * Whether a question's `selected` field holds an answer id - i.e. the question has answer rows.
	 * Database, not cache: the question may have been created moments ago by the copy or import.
	 *
	 * @param int $questionId
	 * @return bool
	 */
	protected static function questionTakesAnswers($questionId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_answers` WHERE `question_id` = :id", array('id' => (int) $questionId));

		return (intval($db->loadResult()) != 0);

	}

}
