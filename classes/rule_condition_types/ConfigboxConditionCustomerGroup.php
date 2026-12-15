<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The condition about the CUSTOMER rather than about a selection: it compares something of the
 * customer group the current customer is in (ConfigboxUserHelper::getGroupId - the company's group
 * for somebody who belongs to one, the store's default group for a visitor without an account).
 *
 * Stored shape:
 *
 *   {"type":"CustomerGroup","fieldName":"id","operator":"==","value":3}
 *   {"type":"CustomerGroup","fieldName":"custom_1","operator":">=","value":"10"}
 *
 * `fieldName` "id" asks which group it is: `value` is a customer group id, picked from a dropdown
 * in the editor and shown by the group's title, and only "is" / "is not" make sense. Any other
 * `fieldName` is a column of the group record (the editor offers custom_1 to custom_4), compared
 * with a free value by any of the six operators.
 */
class ConfigboxConditionCustomerGroup extends ConfigboxCondition {

	/**
	 * The field name of the condition that asks which group the customer is in
	 */
	const FIELD_GROUP_ID = 'id';

	/**
	 * @var string[]|null Titles of the store's customer groups by group id, loaded once per request
	 * @see ConfigboxConditionCustomerGroup::getGroupTitles()
	 */
	protected $groupTitles = null;

	function containsQuestionId($conditionData, $questionId) {
		return false;
	}

	function containsAnswerId($conditionData, $answerId) {
		return false;
	}

	/**
	 * @inheritDoc
	 */
	function getValidationErrors($conditionData) {

		$errors = parent::getValidationErrors($conditionData);

		$fieldName = (isset($conditionData['fieldName'])) ? $conditionData['fieldName'] : '';

		// Deliberately not checked against the four fields the editor panel offers: getEvaluationResult
		// reads any property of the group record, so a hand-written condition on another group column
		// works and must keep working.
		if (!is_string($fieldName) || trim($fieldName) === '') {
			$errors[] = KText::_('The condition has no customer group field set.');
			return $errors;
		}

		if ($fieldName === self::FIELD_GROUP_ID) {

			$operator = (isset($conditionData['operator'])) ? $conditionData['operator'] : '';
			$value = (isset($conditionData['value'])) ? $conditionData['value'] : '';

			// A group is the one or it is not - there is no "below" a group
			if (is_string($operator) && array_key_exists($operator, $this->getOperators()) && !array_key_exists($operator, $this->getGroupOperators())) {
				$errors[] = KText::sprintf('The comparison "%s" cannot be used with "%s".', $operator, KText::_('Customer group'));
			}

			// Only the missing choice is refused. A group that was deleted since still stores: the
			// condition is pointless then, not broken, and must not block edits to the record it is on.
			if (!is_numeric($value) || intval($value) <= 0) {
				$errors[] = KText::_('The condition has no customer group chosen.');
			}

		}

		return $errors;

	}

	/**
	 * Called by ConfigboxRulesHelper::getConditionCode to compare condition with provided selections
	 *
	 * @param string[] $conditionData
	 * @param string[] $selections
	 * @return bool true if selections meet the condition
	 *
	 * @see ConfigboxRulesHelper::getConditionsCode, ConfigboxRulesHelper::getConditions, ConfigboxRulesHelper::getSelections
	 */
	function getEvaluationResult($conditionData, $selections) {
		
		$fieldName = $conditionData['fieldName'];
		$operator = $conditionData['operator'];
		$shouldValue = $conditionData['value'];

		$groupId = ConfigboxUserHelper::getGroupId();

		// Which group it is: asked of the customer's group id itself, so the answer does not depend
		// on the group record being loadable. Anything but "is not" reads as "is".
		if ($fieldName === self::FIELD_GROUP_ID) {
			$isInGroup = ((int) $groupId === (int) $shouldValue);
			return ($operator == '!=') ? !$isInGroup : $isInGroup;
		}

		$groupData = ConfigboxUserHelper::getGroupData($groupId);
		
		$isValue = (isset($groupData->$fieldName)) ? $groupData->$fieldName : NULL;
		
		if (is_numeric($isValue)) {
			$return = version_compare( (float)$isValue,$shouldValue,$operator);
			
			return $return;
		}
		else {
			if ($operator == "==") {
				$return = (strcmp($isValue,$shouldValue) == 0);
				
				return $return;
			}
			if ($operator == "!=") {
				$return = (strcmp($isValue,$shouldValue) != 0);
				
				return $return;
			}
			else {
				$isValue = floatval($isValue);
				$return = version_compare( $isValue,$shouldValue,$operator);
				return $return;
			}
		}
		
	}

	/**
	 * Called by ConfigboxRulesHelper::getConditionHtml to display the condition (either for editing or display)
	 *
	 * @param string[] $conditionData
	 * @param bool $forEditing If edit controls or plain display should come out
	 * @return string HTML for that condition
	 * @see ConfigboxRulesHelper::getConditionsHtml
	 */
	function getConditionHtml($conditionData, $forEditing = true) {

		if (isset($conditionData['fieldName']) && $conditionData['fieldName'] === self::FIELD_GROUP_ID) {
			return $this->getGroupConditionHtml($conditionData, $forEditing);
		}

		$conditionName = KText::sprintf('Customer Group Field %s', str_replace('custom_','', $conditionData['fieldName']));

		$operatorHtml = $this->getOperatorText($conditionData['operator']);

		$conditionValue = $conditionData['value'];
		if (is_numeric($conditionValue)) {
			$conditionValue = str_replace('.', KText::_('DECIMAL_MARK','.'), $conditionValue);
		}

		ob_start();

		?>
		<span
			class="item condition customer-group"
			data-type="<?php echo $conditionData['type'];?>"
			data-field-name="<?php echo $conditionData['fieldName'];?>"
			data-operator="<?php echo $conditionData['operator'];?>"
			>

			<span class="cb-rule-condition-name"><?php echo $conditionName;?></span>

			<span class="cb-rule-condition-operator"><?php echo $operatorHtml;?></span>

			<?php if ($forEditing) { ?>
				<input class="input" data-data-key="value" type="text" value="<?php echo hsc($conditionValue);?>" />
			<?php } else { ?>
				<span class="cb-rule-condition-value"><?php echo hsc($conditionValue);?></span>
			<?php } ?>

		</span>
		<?php

		return ob_get_clean();

	}

	/**
	 * The chip "Customer group is <group>": the group is picked from a dropdown while editing and
	 * shown by its title otherwise. The chip carries cb-rule-condition--short-operators, which is
	 * what makes the editor offer "is" / "is not" only (rule-editor.js).
	 *
	 * The dropdown's value travels like every other entered value - by its data-data-key - so the
	 * chip must not carry a data-value of its own while editing.
	 *
	 * @param string[] $conditionData
	 * @param bool $forEditing
	 * @return string
	 * @see ConfigboxConditionQuestionProperty::getConditionHtml() the same dropdown pattern
	 */
	protected function getGroupConditionHtml($conditionData, $forEditing = true) {

		$operator = isset($conditionData['operator']) ? (string) $conditionData['operator'] : '==';
		$value = isset($conditionData['value']) ? $conditionData['value'] : '';

		$operators = $this->getGroupOperators();
		// A hand-written rule may hold another comparison; it reads as it evaluates, never throws
		$operatorText = isset($operators[$operator]) ? $operators[$operator] : $this->getOperatorText($operator);

		$groupTitles = $this->getGroupTitles();

		ob_start();

		?>
		<span
			class="item condition customer-group cb-rule-condition--short-operators"
			data-type="CustomerGroup"
			data-field-name="<?php echo self::FIELD_GROUP_ID;?>"
			data-operator="<?php echo hsc($operator);?>"
			<?php if (!$forEditing) { ?>data-value="<?php echo hsc($value);?>"<?php } ?>
			>

			<span class="cb-rule-condition-name"><?php echo hsc(KText::_('Customer group'));?></span>

			<span class="cb-rule-condition-operator"><?php echo hsc($operatorText);?></span>

			<?php if (!$forEditing) { ?>
				<span class="cb-rule-condition-value"><?php echo hsc($this->getGroupLabel($value));?></span>
			<?php } else { ?>
				<select class="input" data-data-key="value">
					<option value=""<?php echo ((string) $value === '') ? ' selected' : '';?>><?php echo hsc($this->getGroupLabel(''));?></option>
					<?php foreach ($groupTitles as $groupId => $groupTitle) { ?>
						<option value="<?php echo intval($groupId);?>"<?php echo ((string) $value === (string) $groupId) ? ' selected' : '';?>><?php echo hsc($groupTitle);?></option>
					<?php } ?>
					<?php // A group deleted since: its stored id stays selectable, so reopening and saving the rule changes nothing ?>
					<?php if ((string) $value !== '' && !(is_numeric($value) && isset($groupTitles[(int) $value]))) { ?>
						<option value="<?php echo hsc($value);?>" selected><?php echo hsc($this->getGroupLabel($value));?></option>
					<?php } ?>
				</select>
			<?php } ?>

		</span>
		<?php

		return ob_get_clean();

	}

	/**
	 * @return string[] The two comparisons that make sense for "which group": is, is not
	 */
	protected function getGroupOperators() {
		$operators = $this->getOperators();
		return array(
			'==' => $operators['=='],
			'!=' => $operators['!='],
		);
	}

	/**
	 * @return string[] Titles of the store's customer groups by group id, ordered by title
	 */
	protected function getGroupTitles() {

		if ($this->groupTitles === null) {

			$this->groupTitles = array();

			$groups = KenedoModel::getModel('ConfigboxModelCustomerGroups')->getRecords(array(), array(), array('propertyName'=>'title', 'direction'=>'ASC'));

			foreach ($groups as $group) {
				$this->groupTitles[(int) $group->id] = (string) $group->title;
			}

		}

		return $this->groupTitles;

	}

	/**
	 * What to show for a stored group id: the group's title, a prompt while none is chosen, and a
	 * marker naming the id for a group that is gone - so the admin can find and fix the condition.
	 *
	 * @param string|int $groupId
	 * @return string
	 */
	public function getGroupLabel($groupId) {

		if ((string) $groupId === '') {
			return KText::_('Choose a customer group');
		}

		$groupTitles = $this->getGroupTitles();

		if (is_numeric($groupId) && isset($groupTitles[(int) $groupId])) {
			return $groupTitles[(int) $groupId];
		}

		return KText::sprintf('[deleted customer group #%s]', $groupId);

	}

	function getTypeTitle() {
		return KText::_('Customer');
	}

	function getConditionsPanelHtml($ruleEditorView) {
		$view = KenedoView::getView('ConfigboxViewAdminruleeditor_customergroup');
		$view->ruleEditorView = $ruleEditorView;
		return $view->getHtml();
	}
}