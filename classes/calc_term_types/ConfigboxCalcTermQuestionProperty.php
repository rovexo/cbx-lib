<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The formula term that reads a FIELD of a question - its entry, its price, a custom field, or a
 * part of a composite selection - as a number.
 *
 * Like its rule counterpart it knows nothing about question types: the question's class declares
 * the fields (ConfigboxQuestion::getCalcFields) and reads them (getFieldValue);
 * this class wires the declaration to the calculation engine.
 *
 * Stored shape:
 *
 *   {"type":"QuestionProperty","questionId":42,"field":"selected","fallbackValue":"0"}
 *   {"type":"QuestionProperty","questionId":"regarding","field":"selectedAnswer.price","fallbackValue":""}
 *   {"type":"QuestionProperty","questionId":42,"field":"quantity","answerId":57,"fallbackValue":"0"}
 *
 * `questionId` "regarding" means the question (and answer) the calculation is assigned to, so one
 * calculation can serve many answers. `fallbackValue` is used when the field yields nothing.
 *
 * @see ConfigboxQuestion::getCalcFields()
 * @see ConfigboxQuestionField
 */
class ConfigboxCalcTermQuestionProperty extends ConfigboxCalcTerm {

	function getTypeTitle() {
		return KText::_('Questions');
	}

	/**
	 * The question terms have no panel of their own - the formula editor lists them per question,
	 * see getQuestionTermsHtml().
	 */
	function getTermsPanelHtml($calculationId, $productId) {
		return '';
	}

	/**
	 * The stored term in the current vocabulary, whatever vocabulary wrote it (`fieldPath` for `field`,
	 * `selectedAnswer.id` for `selected`, the pre-3.6 `data` wrapper). Migration 3.8.26 rewrote the
	 * formulas; a term can still arrive from a writer that emits the old names, so every method that
	 * reads a term normalizes it first.
	 *
	 * @param array|mixed $termData
	 * @return array|mixed
	 * @see ConfigboxRulesJsonHelper::normalizeItem()
	 */
	protected static function normalized($termData) {
		return is_array($termData) ? ConfigboxRulesJsonHelper::normalizeItem($termData) : $termData;
	}


	/**
	 * @inheritDoc
	 */
	function getTermResult($termData, $selections, $regardingQuestionId = NULL, $regardingAnswerId = NULL, $allowNonNumeric = false) {

		$termData = self::normalized($termData);

		$key = isset($termData['field']) ? (string) $termData['field'] : '';
		$fallback = isset($termData['fallbackValue']) ? $termData['fallbackValue'] : '';
		$answerId = (isset($termData['answerId']) && $termData['answerId'] !== '') ? (int) $termData['answerId'] : null;

		if (isset($termData['questionId']) && strtolower((string) $termData['questionId']) === 'regarding') {
			$questionId = (int) $regardingQuestionId;
			// The chosen answer of the regarding question IS the regarding answer
			if ($answerId === null && $regardingAnswerId) {
				$answerId = (int) $regardingAnswerId;
			}
		}
		else {
			$questionId = isset($termData['questionId']) ? (int) $termData['questionId'] : 0;
		}

		$isValue = null;

		if ($questionId && ConfigboxQuestion::questionExists($questionId)) {
			$question = ConfigboxQuestion::getQuestion($questionId);
			$selection = (isset($selections[$questionId])) ? $selections[$questionId] : null;
			$isValue = $question->getFieldValue($key, $selection, $answerId, $selections);
		}

		// The value, the fallback, or 0
		if ($isValue !== null && $isValue !== '' && $isValue !== false) {
			$result = $isValue;
		}
		elseif ($fallback !== '' && $fallback !== null) {
			$result = $fallback;
		}
		else {
			$result = 0;
		}

		if ($allowNonNumeric == false && is_numeric($result) == false) {
			$result = floatval($result);
		}

		return $result;

	}

	/**
	 * @inheritDoc
	 */
	function returnsDate($termData) {
		$field = $this->getFieldOf($termData);
		return ($field !== null && $field->kind === ConfigboxQuestionField::KIND_DATE);
	}

	/**
	 * @param array $termData
	 * @return ConfigboxQuestionField|null
	 */
	protected function getFieldOf($termData) {

		$termData = self::normalized($termData);

		if (!isset($termData['questionId']) || strtolower((string) $termData['questionId']) === 'regarding') {
			return null;
		}

		$questionId = (int) $termData['questionId'];

		if (!$questionId || ConfigboxQuestion::questionExists($questionId) == false) {
			return null;
		}

		$key = isset($termData['field']) ? (string) $termData['field'] : '';
		$answerId = (isset($termData['answerId']) && $termData['answerId'] !== '') ? (int) $termData['answerId'] : null;

		return ConfigboxQuestion::getQuestion($questionId)->findCalcField($key, $answerId);

	}

	/**
	 * @inheritDoc
	 */
	function getTermHtml($termData, $forEditing = true) {

		$termData = self::normalized($termData);

		$key = isset($termData['field']) ? (string) $termData['field'] : '';
		$fallback = isset($termData['fallbackValue']) ? $termData['fallbackValue'] : '';
		$answerId = (isset($termData['answerId']) && $termData['answerId'] !== '') ? (int) $termData['answerId'] : null;
		$isRegarding = (isset($termData['questionId']) && strtolower((string) $termData['questionId']) === 'regarding');
		$questionId = $isRegarding ? 'regarding' : (isset($termData['questionId']) ? (int) $termData['questionId'] : 0);

		if ($isRegarding) {
			$field = $this->getRegardingField($key);
			$termName = ($field !== null) ? $field->getTitle(KText::_('Regarding Question')) : KText::sprintf('%s of %s', $key, KText::_('Regarding Question'));
		}
		else {

			$field = $this->getFieldOf($termData);

			if ($field !== null) {
				$termName = $field->getTitle(ConfigboxRulesHelper::getQuestionTitle($questionId));
			}
			else {
				// A deleted question, or a field the type stopped declaring: name what is left so the
				// admin can find and remove the term instead of the editor going down.
				$questionTitle = ConfigboxQuestion::questionExists($questionId) ? ConfigboxRulesHelper::getQuestionTitle($questionId) : KText::sprintf('[deleted question #%s]', $questionId);
				$termName = KText::sprintf('%s of %s', $key, $questionTitle);
			}

		}

		ob_start();
		?>
		<span class="item term questionproperty"
			  data-type="QuestionProperty"
			  data-question-id="<?php echo hsc($questionId);?>"
			  data-field="<?php echo hsc($key);?>"
			  <?php if ($answerId !== null) { ?>data-answer-id="<?php echo intval($answerId);?>"<?php } ?>
			  >

			<span class="cb-calc-term-name"><?php echo hsc($termName); ?></span>

			<?php if ($forEditing) { ?>
				<?php echo KText::_('or');?>
				<input type="text" class="input cb-calc-fallback-value" data-data-key="fallbackValue" value="<?php echo hsc($fallback);?>" />
			<?php } else { ?>
				<?php echo ($fallback !== '') ? KText::_('or') : '';?>
				<span class="cb-calc-term-value"><?php echo hsc($fallback);?></span>
			<?php } ?>

		</span>
		<?php
		return ob_get_clean();
	}

	/**
	 * The terms one question offers, as chips grouped under the field groups, for the formula
	 * editor's question list.
	 *
	 * @param ConfigboxQuestion $question
	 * @return string
	 */
	function getQuestionTermsHtml(ConfigboxQuestion $question) {

		$groups = array();

		foreach ($question->getCalcFields() as $field) {

			$groupTitle = ($field->group !== '') ? $field->group : KText::_('Related to answers');

			$blueprint = array(
				'type'          => 'QuestionProperty',
				'questionId'    => $question->id,
				'field'         => $field->key,
				'fallbackValue' => '',
			);

			if ($field->answerId !== null) {
				$blueprint['answerId'] = $field->answerId;
			}

			$groups[$groupTitle][] = $this->getTermHtml($blueprint);

		}

		return $this->renderGroups($groups);

	}

	/**
	 * The terms the "regarding question" offers: the base fields every type has, since which
	 * question that is depends on where the calculation gets assigned.
	 *
	 * @return string
	 */
	function getRegardingTermsHtml() {

		$groups = array();

		foreach ($this->getRegardingFields() as $field) {

			$groupTitle = ($field->group !== '') ? $field->group : KText::_('Related to answers');

			$groups[$groupTitle][] = $this->getTermHtml(array(
				'type'          => 'QuestionProperty',
				'questionId'    => 'regarding',
				'field'         => $field->key,
				'fallbackValue' => '',
			));

		}

		return $this->renderGroups($groups);

	}

	/**
	 * @param array[] $groups group title => chip html list
	 * @return string
	 */
	protected function renderGroups($groups) {

		ob_start();

		foreach ($groups as $groupTitle => $chips) {
			?>
			<h3 class="cb-calc-terms-group-heading"><?php echo hsc($groupTitle);?></h3>
			<ul class="cb-calc-terms-list">
				<?php foreach ($chips as $chip) { ?>
					<li><?php echo $chip;?></li>
				<?php } ?>
			</ul>
			<?php
		}

		return ob_get_clean();

	}

	/**
	 * The fields a "regarding question" term may read. The regarding question is only known when
	 * the calculation runs, so these are the base declaration's calc fields as a question with
	 * answers has them - the fields every type shares.
	 *
	 * @return ConfigboxQuestionField[]
	 */
	protected function getRegardingFields() {

		$settings = CbSettings::getInstance();
		$pricing = KText::_('Related to pricing');
		$custom = KText::_('Related to custom fields');

		$fields = array();

		$fields[] = new ConfigboxQuestionField('selected', KText::_('Entry in %s'), ConfigboxQuestionField::KIND_NUMBER, array('group' => KText::_('Related to answers')));
		$fields[] = new ConfigboxQuestionField('price', KText::_('Price of %s'), ConfigboxQuestionField::KIND_NUMBER, array('group' => $pricing));
		$fields[] = new ConfigboxQuestionField('priceRecurring', KText::_('Recurring Price of %s'), ConfigboxQuestionField::KIND_NUMBER, array('group' => $pricing));
		$fields[] = new ConfigboxQuestionField('weight', KText::_('Weight of %s'), ConfigboxQuestionField::KIND_NUMBER, array('group' => $pricing));
		$fields[] = new ConfigboxQuestionField('selectedAnswer.price', KText::_('Base price of answer in %s'), ConfigboxQuestionField::KIND_NUMBER, array('group' => $pricing));
		$fields[] = new ConfigboxQuestionField('selectedAnswer.weight', KText::_('Weight of answer in %s'), ConfigboxQuestionField::KIND_NUMBER, array('group' => $pricing));

		for ($i = 1; $i <= 4; $i++) {
			$label = trim((string) $settings->get('label_question_custom_'.$i, ''));
			$label = ($label !== '') ? $label : KText::sprintf('Question custom %s', $i);
			$fields[] = new ConfigboxQuestionField('question_custom_'.$i, ConfigboxQuestionField::compose(KText::_('%s of %s'), $label), ConfigboxQuestionField::KIND_TEXT, array('group' => $custom));
		}

		for ($i = 1; $i <= 4; $i++) {
			$label = trim((string) $settings->get('label_assignment_custom_'.$i, ''));
			$label = ($label !== '') ? $label : KText::sprintf('Answer custom %s', $i);
			$fields[] = new ConfigboxQuestionField('selectedAnswer.assignment_custom_'.$i, ConfigboxQuestionField::compose(KText::_('%s in answer for %s'), $label), ConfigboxQuestionField::KIND_TEXT, array('group' => $custom));
		}

		for ($i = 1; $i <= 4; $i++) {
			$label = trim((string) $settings->get('label_option_custom_'.$i, ''));
			$label = ($label !== '') ? $label : KText::sprintf('Global answer custom %s', $i);
			$fields[] = new ConfigboxQuestionField('selectedAnswer.option_custom_'.$i, ConfigboxQuestionField::compose(KText::_('%s in global answer for %s'), $label), ConfigboxQuestionField::KIND_TEXT, array('group' => $custom));
		}

		return $fields;

	}

	/**
	 * @param string $key
	 * @return ConfigboxQuestionField|null
	 */
	protected function getRegardingField($key) {

		foreach ($this->getRegardingFields() as $field) {
			if ($field->key === $key) {
				return $field;
			}
		}

		return null;

	}

	function containsQuestionId($termData, $questionId) {
		$termData = self::normalized($termData);
		return (isset($termData['questionId']) && is_numeric($termData['questionId']) && (int) $termData['questionId'] === (int) $questionId);
	}

	function containsAnswerId($termData, $answerId) {
		$termData = self::normalized($termData);
		return (isset($termData['answerId']) && (int) $termData['answerId'] === (int) $answerId);
	}

	/**
	 * @inheritDoc
	 */
	function getCopiedTermData($termData, $copyIds) {
		return self::remapReferences($termData, $copyIds);
	}

	/**
	 * The stored term with its question and per-answer ids pointed at the copies. Shared by product
	 * copy and product transfer; needs no loaded question. "regarding" is not an id and stays.
	 *
	 * @param array $termData
	 * @param array $copyIds
	 * @return array
	 * @see ConfigboxConditionQuestionProperty::remapReferences()
	 */
	public static function remapReferences($termData, $copyIds) {

		$termData = self::normalized($termData);

		if (!empty($termData['questionId']) && is_numeric($termData['questionId'])) {
			$termData['questionId'] = KenedoModel::getCopiedId($copyIds, 'questions', $termData['questionId']);
		}

		if (!empty($termData['answerId'])) {
			$termData['answerId'] = KenedoModel::getCopiedId($copyIds, 'answers', $termData['answerId']);
		}

		return $termData;

	}

}
