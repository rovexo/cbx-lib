<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The condition that compares the number of days between two dates: "Days from Delivery to Pick-up is
 * or above 14". Each side is a date question of the product or "today".
 *
 * Stored shape:
 *
 *   {"type":"DateDifference","fromQuestionId":42,"toQuestionId":43,"operator":">=","value":"14"}
 *   {"type":"DateDifference","fromQuestionId":"today","toQuestionId":42,"operator":"<","value":"5"}
 *
 * The number is negative when the second date is earlier. While one of the dates is not picked there is
 * no difference to compare, so the condition does not hold - whatever the operator.
 *
 * A date question is one whose `selected` field is a date (ConfigboxQuestionField::KIND_DATE): the stock
 * calendar, and any custom type that declares it.
 *
 * @see ConfigboxDatesHelper::getDifference()
 */
class ConfigboxConditionDateDifference extends ConfigboxCondition {

	/** Instead of a question id: the current day in the store's time zone */
	const TODAY = 'today';

	function getTypeTitle() {
		return KText::_('Days between two dates');
	}

	/**
	 * The two sides of the condition: stored key => wording in front of the dropdown.
	 *
	 * @return string[]
	 */
	protected function getSides() {
		return array(
			'fromQuestionId' => KText::_('Days from'),
			'toQuestionId'   => KText::_('DATE_DIFFERENCE_TO', 'to'),
		);
	}

	/**
	 * @inheritDoc
	 */
	function getEvaluationResult($conditionData, $selections) {

		$days = $this->getDays($conditionData, $selections);

		if ($days === null || !isset($conditionData['value']) || !is_numeric($conditionData['value'])) {
			return false;
		}

		return ConfigboxQuestionField::compare($days, $conditionData['value'], isset($conditionData['operator']) ? (string) $conditionData['operator'] : '==');

	}

	/**
	 * The current difference in days.
	 *
	 * @param array $conditionData
	 * @param string[] $selections
	 * @return int|null null while one of the dates is not picked
	 */
	protected function getDays($conditionData, $selections) {
		return ConfigboxDatesHelper::getDifference(
			$this->getDate(isset($conditionData['fromQuestionId']) ? $conditionData['fromQuestionId'] : '', $selections),
			$this->getDate(isset($conditionData['toQuestionId']) ? $conditionData['toQuestionId'] : '', $selections)
		);
	}

	/**
	 * @param int|string $subject A question id or TODAY
	 * @param string[] $selections
	 * @return int|string|null What ConfigboxDatesHelper::getDay() takes
	 */
	protected function getDate($subject, $selections) {

		if ($subject === self::TODAY) {
			return ConfigboxDatesHelper::getToday();
		}

		$questionId = (int) $subject;

		if (!$questionId || empty($selections[$questionId]) || ConfigboxQuestion::questionExists($questionId) == false) {
			return null;
		}

		return ConfigboxQuestion::getQuestion($questionId)->getFieldValue('selected', $selections[$questionId], null, $selections);

	}

	/**
	 * Whether the question asks for a date.
	 *
	 * @param ConfigboxQuestion $question
	 * @return bool
	 */
	static function isDateQuestion(ConfigboxQuestion $question) {
		$field = $question->findRuleField('selected');
		return ($field !== null && $field->kind === ConfigboxQuestionField::KIND_DATE);
	}

	/**
	 * What a side can be set to: "today" and the product's date questions.
	 *
	 * @param int $productId
	 * @return string[] question id or TODAY => title
	 */
	function getDateChoices($productId) {

		$choices = array(self::TODAY => KText::_('Today'));

		if (!$productId) {
			return $choices;
		}

		foreach (ConfigboxRulesHelper::getQuestions($productId) as $questionId => $question) {
			if (ConfigboxQuestion::questionExists($questionId) && self::isDateQuestion(ConfigboxQuestion::getQuestion($questionId))) {
				$choices[$questionId] = (string) $question->title;
			}
		}

		return $choices;

	}

	/**
	 * @param array $conditionData
	 * @return int The product of the questions named, 0 when there is none
	 */
	protected function getProductId($conditionData) {

		foreach (array_keys($this->getSides()) as $key) {
			$questionId = isset($conditionData[$key]) ? (int) $conditionData[$key] : 0;
			if ($questionId && ConfigboxQuestion::questionExists($questionId)) {
				return (int) ConfigboxAssignmentsHelper::getProductIdForQuestion($questionId);
			}
		}

		return 0;

	}

	/**
	 * @param int|string $subject A question id or TODAY
	 * @return string
	 */
	protected function getSubjectTitle($subject) {

		if ($subject === self::TODAY) {
			return KText::_('Today');
		}

		$questionId = (int) $subject;

		return ConfigboxQuestion::questionExists($questionId) ? (string) ConfigboxRulesHelper::getQuestionTitle($questionId) : KText::sprintf('[deleted question #%s]', $questionId);

	}

	/**
	 * The chip: "Days from [date] to [date] <operator> [number]". While editing, the dates are dropdowns
	 * and the number an input; rule-editor.js reads all three by their data-data-key.
	 *
	 * @inheritDoc
	 */
	function getConditionHtml($conditionData, $forEditing = true) {

		$operator = isset($conditionData['operator']) ? (string) $conditionData['operator'] : '==';
		$operators = $this->getOperators();
		$value = isset($conditionData['value']) ? (string) $conditionData['value'] : '';
		$choices = $forEditing ? $this->getDateChoices($this->getProductId($conditionData)) : array();

		ob_start();

		?>
		<span
			class="item condition datedifference"
			data-type="DateDifference"
			data-operator="<?php echo hsc($operator);?>"
			<?php if (!$forEditing) { ?>
				data-from-question-id="<?php echo hsc($conditionData['fromQuestionId']);?>"
				data-to-question-id="<?php echo hsc($conditionData['toQuestionId']);?>"
				data-value="<?php echo hsc($value);?>"
			<?php } ?>
			>

			<?php foreach ($this->getSides() as $key => $label) {
				$subject = isset($conditionData[$key]) ? $conditionData[$key] : '';
				?>
				<span class="cb-rule-condition-name"><?php echo hsc($label);?></span>
				<?php if ($forEditing) { ?>
					<select class="input" data-data-key="<?php echo hsc($key);?>" aria-label="<?php echo hsc($label);?>">
						<?php if (!isset($choices[$subject])) { ?>
							<option value="<?php echo hsc($subject);?>" selected><?php echo hsc($this->getSubjectTitle($subject));?></option>
						<?php } ?>
						<?php foreach ($choices as $choice => $title) { ?>
							<option value="<?php echo hsc($choice);?>"<?php echo ((string) $choice === (string) $subject) ? ' selected' : '';?>><?php echo hsc($title);?></option>
						<?php } ?>
					</select>
				<?php } else { ?>
					<span class="cb-rule-condition-value"><?php echo hsc($this->getSubjectTitle($subject));?></span>
				<?php } ?>
			<?php } ?>

			<span class="cb-rule-condition-operator"><?php echo hsc(isset($operators[$operator]) ? $operators[$operator] : $operator);?></span>

			<?php if ($forEditing) { ?>
				<input class="input" data-data-key="value" type="text" inputmode="numeric" aria-label="<?php echo hsc(KText::_('Number of days'));?>" value="<?php echo hsc($value);?>" />
			<?php } else { ?>
				<span class="cb-rule-condition-value"><?php echo hsc($value);?></span>
			<?php } ?>

		</span>
		<?php

		return ob_get_clean();

	}

	/**
	 * Empty for a product without date questions: the editor then does not list the condition.
	 *
	 * @inheritDoc
	 */
	function getConditionsPanelHtml($ruleEditorView) {

		$dateQuestionIds = array_values(array_diff(array_keys($this->getDateChoices($ruleEditorView->productId)), array(self::TODAY)));

		if (count($dateQuestionIds) === 0) {
			return '';
		}

		$view = KenedoView::getView('ConfigboxViewAdminruleeditor_datedifference');
		$view->ruleEditorView = $ruleEditorView;
		$view->dateQuestionIds = $dateQuestionIds;
		return $view->getHtml();

	}

	/**
	 * @inheritDoc
	 */
	function getValidationErrors($conditionData) {

		$errors = parent::getValidationErrors($conditionData);

		$subjects = array();

		foreach (array_keys($this->getSides()) as $key) {

			$subject = isset($conditionData[$key]) ? $conditionData[$key] : '';
			$subjects[] = (string) $subject;

			if ($subject === self::TODAY) {
				continue;
			}

			if (!is_numeric($subject) || intval($subject) <= 0) {
				$errors[] = KText::_('The condition has no question set.');
				continue;
			}

			$type = $this->getStoredQuestionType($subject);

			if ($type === null) {
				$errors[] = KText::sprintf('Question with ID %s does not exist (any more).', intval($subject));
				continue;
			}

			// The field declaration needs the loaded question; the runtime cache may not know a question
			// that was just written - see ConfigboxConditionQuestionProperty::getValidationErrors()
			if ($type !== 'calendar' && ConfigboxQuestion::questionExists($subject) && self::isDateQuestion(ConfigboxQuestion::getQuestion((int) $subject)) == false) {
				$errors[] = KText::sprintf('Question "%s" does not ask for a date.', $this->getSubjectTitle($subject));
			}

		}

		if ($subjects[0] !== '' && $subjects[0] === $subjects[1]) {
			$errors[] = KText::_('Pick two different dates to count the days between.');
		}

		if (!isset($conditionData['value']) || !is_numeric($conditionData['value'])) {
			$errors[] = KText::_('Enter the number of days to compare with.');
		}

		return $errors;

	}

	/**
	 * Read from the database rather than the cache - see ConfigboxConditionQuestionProperty::questionExists.
	 *
	 * @param int $questionId
	 * @return string|null null when there is no such question
	 */
	protected function getStoredQuestionType($questionId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `question_type` FROM `#__configbox_questions` WHERE `id` = :id", array('id' => (int) $questionId));
		$type = $db->loadResult();

		return ($type === null || $type === false) ? null : (string) $type;

	}

	function containsQuestionId($conditionData, $questionId) {

		foreach (array_keys($this->getSides()) as $key) {
			if (isset($conditionData[$key]) && (int) $conditionData[$key] === (int) $questionId) {
				return true;
			}
		}

		return false;

	}

	/**
	 * Used by product copy and by product import.
	 *
	 * @inheritDoc
	 */
	function getCopiedConditionData($conditionData, $copyIds) {

		foreach (array_keys($this->getSides()) as $key) {
			if (!empty($conditionData[$key]) && is_numeric($conditionData[$key])) {
				$conditionData[$key] = KenedoModel::getCopiedId($copyIds, 'questions', (int) $conditionData[$key]);
			}
		}

		return $conditionData;

	}

	/**
	 * Told from the second date: "Pick-up" "is or above" "14 days after Delivery". That is the question a
	 * customer would change; where the second date is today, it is the first one.
	 *
	 * @inheritDoc
	 */
	function getExplanation($conditionData, $selections) {

		$from = isset($conditionData['fromQuestionId']) ? $conditionData['fromQuestionId'] : '';
		$to = isset($conditionData['toQuestionId']) ? $conditionData['toQuestionId'] : '';
		$days = $this->getDays($conditionData, $selections);

		$subject = ($to === self::TODAY) ? $from : $to;
		$other = ($to === self::TODAY) ? $to : $from;
		$otherTitle = ($other === self::TODAY) ? KText::_('DATE_DIFFERENCE_TODAY', 'today') : $this->getSubjectTitle($other);
		$pattern = ($to === self::TODAY) ? KText::_('DATE_DIFFERENCE_DAYS_BEFORE', '%1$s days before %2$s') : KText::_('DATE_DIFFERENCE_DAYS_AFTER', '%1$s days after %2$s');

		return array(
			'field'             => 'dateDifference',
			'question'          => array(
				'id'    => (int) $subject,
				'title' => $this->getSubjectTitle($subject),
			),
			'fromQuestionId'    => ($from === self::TODAY) ? $from : (int) $from,
			'toQuestionId'      => ($to === self::TODAY) ? $to : (int) $to,
			'valueLabel'        => sprintf($pattern, isset($conditionData['value']) ? $conditionData['value'] : '', $otherTitle),
			'currentValue'      => $days,
			'currentValueLabel' => ($days === null) ? '' : sprintf($pattern, $days, $otherTitle),
		);

	}

}
