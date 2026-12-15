<?php
defined('CB_VALID_ENTRY') or die();

/**
 * EXAMPLE of a custom rule condition type - the kind you write for a condition that is NOT about a
 * question. This one compares the stock level of an article (by SKU) with a number, so a rule can
 * say "show the express-delivery answer only while the stock of ABC-100 is or above 5".
 *
 * WHEN YOU DO NOT NEED THIS FILE
 * ------------------------------
 * A condition ABOUT A QUESTION - its answer, its entry, its price, a part of a composite selection
 * such as the width of a dimensions question - is not a condition type. The question TYPE declares
 * it as a field: ConfigboxQuestion::getRuleFields() lists what a rule can compare, getFieldValue()
 * reads it, and the generic question condition (ConfigboxConditionQuestionProperty) does the rest:
 * the chips in the rule editor, the evaluation, the save-time validation, the delete guards, the id
 * remapping on copy and transfer, and the description the MCP authoring tools hand to an assistant.
 * See docs/customization/com_configbox_custom_question_types.md, "What rules and formulas can read".
 *
 * A condition class is for a source the question types cannot know about: a stock level, the day of
 * the week, a customer attribute the customer-group condition does not cover, external data.
 *
 * HOW IT IS FOUND
 * ---------------
 * Save it as <customization>/rule_condition_types/CustomConditionStockLevel.php. Both names matter:
 * ConfigboxCondition::getConditionClassNames() reads the FILE names of that folder to list the
 * types, and getCondition('StockLevel') instantiates the CLASS ConfigboxConditionStockLevel or,
 * failing that, CustomConditionStockLevel. Keep file and class in step, use the CustomCondition
 * prefix (the Configbox prefix is the core's and wins on a name clash), and mind that the type name
 * 'StockLevel' is what every stored condition carries as "type" - it is data, do not rename it later.
 *
 * Every file in that folder is include_once'd when the first condition is resolved, so one class
 * per file, nothing at top level but the class, and always the CB_VALID_ENTRY guard.
 *
 * WHERE IT SHOWS UP
 * -----------------
 * The rule editor lists the product's QUESTIONS first; the types that are not about a question
 * follow as entries under "Other conditions", titled by getTypeTitle(). Clicking the entry shows
 * this type's panel (getConditionsPanelHtml). There are no tabs any more.
 *
 * The stored condition, as the editor writes it:
 *
 *   {"type":"StockLevel","sku":"ABC-100","operator":">=","value":"5"}
 *
 * Every data-* attribute of the chip becomes a key (data-sku -> sku; a kebab-case name turns into
 * camelCase), and every <input class="input" data-data-key="..."> inside the chip adds its value
 * under that key. The editor JS knows nothing about this type; the markup IS the contract.
 *
 * Modelled on classes/rule_condition_types/ConfigboxConditionCalculation.php (a stock condition
 * that is not about a question) and on the chip markup of ConfigboxConditionQuestionProperty.
 */
class CustomConditionStockLevel extends ConfigboxCondition {

	/**
	 * THE PLACE A REAL INTEGRATION FETCHES FROM. This static array stands in for whatever holds your
	 * stock figures - an ERP call, a table of your own, a cached feed. Whatever you put here, keep
	 * getStock() cheap: conditions are evaluated on every selection change, once per rule that uses
	 * them, inside the configurator's consistency loop. Cache per request at the very least.
	 *
	 * @var array sku => units in stock
	 */
	protected static $stock = array(
		'ABC-100' => 12,
		'ABC-200' => 0,
		'XYZ-1'   => 340,
	);

	/**
	 * @param string $sku
	 * @return float|null Units in stock, or null when the SKU is unknown
	 */
	protected static function getStock($sku) {

		$sku = trim((string) $sku);

		return (array_key_exists($sku, self::$stock)) ? (float) self::$stock[$sku] : null;

	}

	/**
	 * The entry under "Other conditions" in the rule editor.
	 */
	function getTypeTitle() {
		return KText::_('Stock level');
	}

	/**
	 * The panel shown when the entry is clicked: a list of chips the admin drags into the rule, one
	 * per SKU, each a blueprint with an empty value. The <ul> class is what the editor styles.
	 *
	 * @param ConfigboxViewAdminRuleeditor $ruleEditorView The editor view (its productId and pageId
	 *                                                      are there if the panel depends on them)
	 * @return string
	 */
	function getConditionsPanelHtml($ruleEditorView) {

		ob_start();
		?>
		<ul class="cb-rule-conditions-list">
			<?php foreach (array_keys(self::$stock) as $sku) { ?>
				<li><?php echo $this->getConditionHtml(array('type' => 'StockLevel', 'sku' => $sku, 'operator' => '>=', 'value' => ''));?></li>
			<?php } ?>
		</ul>
		<?php
		return ob_get_clean();

	}

	/**
	 * One condition as a chip - in the editor's panel, in the rule being edited, and (with
	 * $forEditing false) read-only wherever the backend shows a rule.
	 *
	 * The three spans are what the editor's CSS and JS look for: cb-rule-condition-name is the
	 * subject, cb-rule-condition-operator is what the operator picker binds to (clicking it opens
	 * the picker and writes the choice back into data-operator), cb-rule-condition-value shows the
	 * value when it is not being edited. While editing, the value is an input with data-data-key.
	 *
	 * Nothing on the chip may carry a data-* attribute that is not meant to be stored.
	 *
	 * @param string[] $conditionData
	 * @param bool $forEditing
	 * @return string
	 */
	function getConditionHtml($conditionData, $forEditing = true) {

		$sku = isset($conditionData['sku']) ? (string) $conditionData['sku'] : '';
		$operator = isset($conditionData['operator']) ? (string) $conditionData['operator'] : '>=';
		$value = isset($conditionData['value']) ? (string) $conditionData['value'] : '';

		$operators = $this->getOperators();
		$operatorText = isset($operators[$operator]) ? $operators[$operator] : $operator;

		// Show the number the way the store writes decimals; the editor normalizes it back on save
		$valueText = (is_numeric($value)) ? str_replace('.', KText::_('DECIMAL_MARK', '.'), $value) : $value;

		ob_start();
		?>
		<span
			class="item condition stocklevel"
			data-type="StockLevel"
			data-sku="<?php echo hsc($sku);?>"
			data-operator="<?php echo hsc($operator);?>"
			>

			<span class="cb-rule-condition-name"><?php echo hsc(KText::sprintf('Stock of %s', $sku));?></span>

			<span class="cb-rule-condition-operator"><?php echo hsc($operatorText);?></span>

			<?php if ($forEditing) { ?>
				<input class="input" data-data-key="value" type="text" value="<?php echo hsc($valueText);?>" />
			<?php } else { ?>
				<span class="cb-rule-condition-value"><?php echo hsc($valueText);?></span>
			<?php } ?>

		</span>
		<?php
		return ob_get_clean();

	}

	/**
	 * Whether the condition holds. $selections (question id => stored selection) is what the
	 * customer has chosen so far - unused here, since stock does not depend on it, but it is what a
	 * condition about the configuration would read (NOT the live configuration: the engine passes
	 * simulated selections when it asks "what would happen if").
	 *
	 * The comparison goes through ConfigboxQuestionField::compare(), the numeric comparison the
	 * question fields use. Do not reach for version_compare(): it reads '2.10' as above '2.5'.
	 *
	 * @param string[] $conditionData
	 * @param string[] $selections
	 * @return bool
	 */
	function getEvaluationResult($conditionData, $selections) {

		$stock = self::getStock(isset($conditionData['sku']) ? $conditionData['sku'] : '');
		$operator = isset($conditionData['operator']) ? (string) $conditionData['operator'] : '>=';
		$shouldValue = isset($conditionData['value']) ? $conditionData['value'] : '';

		// An unknown SKU or an empty value can never be satisfied. Validation refuses both on save,
		// so this only concerns rules written before the SKU went away.
		if ($stock === null || !is_numeric($shouldValue)) {
			return false;
		}

		return ConfigboxQuestionField::compare($stock, (float) $shouldValue, $operator);

	}

	/**
	 * What is wrong with a condition before it gets stored (KenedoPropertyRule::check runs this for
	 * every condition of a rule when the question or answer is saved). Report only what is really
	 * broken - a merely pointless condition has to keep storing, or an old rule blocks edits to the
	 * record it sits on. Database lookups are fine here; this does not run while configuring.
	 *
	 * parent::getValidationErrors() checks that the operator is one of getOperators().
	 *
	 * @param string[] $conditionData
	 * @return string[] Localized messages, empty when the condition is fine
	 */
	function getValidationErrors($conditionData) {

		$errors = parent::getValidationErrors($conditionData);

		$sku = isset($conditionData['sku']) ? trim((string) $conditionData['sku']) : '';

		if ($sku === '') {
			$errors[] = KText::_('The condition has no SKU set.');
		}
		elseif (self::getStock($sku) === null) {
			$errors[] = KText::sprintf('There is no stock figure for SKU "%s".', $sku);
		}

		$value = isset($conditionData['value']) ? $conditionData['value'] : '';

		if (!is_numeric($value)) {
			$errors[] = KText::_('The condition needs a number to compare the stock with.');
		}

		return $errors;

	}

	/*
	 * What is inherited and why it is left alone here:
	 *
	 * - getOperators(): the six comparisons. Override to offer fewer (a choice takes only is / is
	 *   not; give the chip the class cb-rule-condition--short-operators then, so the editor opens
	 *   the two-entry operator picker).
	 * - showPanel(): true. Return false for a type that must not get an entry under "Other
	 *   conditions" (the negation marker does that).
	 * - containsQuestionId() / containsAnswerId() / containsCalculationId(): false. A type whose
	 *   data holds such an id MUST answer these, or the record can be deleted out from under the
	 *   rule. This one holds a SKU, not a record id.
	 * - getCopiedConditionData($conditionData, $copyIds): returns the data unchanged. A type holding
	 *   record ids remaps them here for product copy; the product transfer import remaps the keys
	 *   questionId, answerId and calcId of every type generically (ConfigboxRulesJsonHelper).
	 */

}
