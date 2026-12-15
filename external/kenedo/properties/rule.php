<?php 
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyRule extends KenedoProperty {

	protected $textWhenNoRule;

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/rule.css');
	}

	function getJsInitCallsOnce() {
		return array('configbox/properties/rule::initOnce');
	}

	function getJsInitCallsEach() {
		return array('configbox/properties/rule::initEach');
	}

	function getCellContentInListingTable($record) {
		// No rule means an empty cell. 'textWhenNoRule' ("Always visible" …) still labels the form
		// field, but in a list it repeated on almost every row and took the column's width for nothing.
		if (!$record->{$this->propertyName}) {
			return '';
		}

		// A rule shows as a small icon with the rule as its tooltip; the toggle in the column header
		// (getHeaderCellContentInListingTable) swaps the icons for the full rule text. Both are in the
		// markup, so the toggle is pure CSS - see .cb-list--rules-shown in admin.css.
		$ruleHtml = ConfigboxRulesJsonHelper::getRuleHtml($record->{$this->propertyName}, false);
		$ruleText = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($ruleHtml), ENT_QUOTES, 'UTF-8')));

		// The cell's eye is the heading's eye for one row: it shows (and hides) this row's rule text.
		$showTitle = KText::_('LIST_RULE_SHOW');
		return '<span class="cb-list-rule">'
			.'<button type="button" class="cb-list-rule-toggle trigger-toggle-list-rule"'
			.' title="'.hsc($ruleText).'" aria-label="'.hsc($showTitle).'" aria-expanded="false">'
			.'<span class="fa fa-eye" aria-hidden="true"></span>'
			.'</button>'
			.'<span class="cb-list-rule-text">'.$ruleHtml.'</span>'
			.'</span>';
	}

	function getHeaderCellContentInListingTable($orderingInstructions) {
		$showTitle = KText::_('LIST_RULES_SHOW_ALL');
		$hideTitle = KText::_('LIST_RULES_SHOW_AS_ICONS');
		return '<span class="cb-list-rules-header">'
			.parent::getHeaderCellContentInListingTable($orderingInstructions)
			.'<button type="button" class="cb-list-rules-toggle trigger-toggle-list-rules"'
			.' title="'.hsc($showTitle).'" aria-label="'.hsc($showTitle).'"'
			.' data-title-show="'.hsc($showTitle).'" data-title-hide="'.hsc($hideTitle).'">'
			.'<span class="fa fa-eye" aria-hidden="true"></span>'
			.'</button>'
			.'</span>';

	}

	/**
	 * Validates the rule before it gets stored.
	 *
	 * The rule editor is a drag and drop surface with no validation of its own, and the JSON it writes
	 * is stored verbatim - there is no server-side parsing on the way in. What comes out of that is a
	 * boolean PHP expression that gets eval'ed (ConfigboxRulesHelper::getConditionsCode), so a rule
	 * that does not alternate conditions with AND/OR is a ParseError at runtime, an unknown condition
	 * type is an exception in every list that renders the rule, and a reference to a deleted
	 * question, answer or calculation is a rule that quietly hides whatever it governs.
	 *
	 * @inheritDoc
	 */
	function check( $data ) {

		if (parent::check($data) === false) {
			return false;
		}

		$rule = (isset($data->{$this->propertyName})) ? $data->{$this->propertyName} : NULL;

		// Only a rule that this save actually changes gets judged. KenedoController::store() and the
		// MCP write path both seed the request from the existing record, so an untouched rule is
		// posted back verbatim on every partial update - and a rule written by an older editor (or by
		// an earlier vocabulary) would then block edits to fields that have nothing to do with it.
		if ($this->ruleIsUnchanged($data, $rule)) {
			return true;
		}

		$errors = self::getRuleErrors($rule);

		if (count($errors)) {

			// A rule that does not make sense is the author's to fix - a condition pointing at an
			// answer that no longer exists, say - so every complaint travels as one refusal against
			// this field rather than the first one alone.
			$failure = KenedoValidationException::forProperty($this, array_shift($errors));

			foreach ($errors as $error) {
				$failure->absorb(KenedoValidationException::forProperty($this, $error));
			}

			throw $failure;

		}

		return true;

	}

	/**
	 * Tells if the given rule is the one already stored for that record, so an untouched rule can be
	 * left alone. Reads the column directly - the model's getRecord() is memoized and cached, and the
	 * cache differs between the web process and CLI.
	 *
	 * @param object $data
	 * @param mixed $rule
	 * @return bool false on inserts and whenever the stored value cannot be read
	 */
	protected function ruleIsUnchanged($data, $rule) {

		if (!is_string($rule) && $rule !== NULL) {
			return false;
		}

		$tableKey = $this->model->getTableKey();
		$recordId = (isset($data->{$tableKey})) ? intval($data->{$tableKey}) : 0;

		if ($recordId === 0) {
			return false;
		}

		if ($this->getPropertyDefinition('storeExternally')) {
			$tableName = $this->getPropertyDefinition('foreignTableName');
			$tableKeyCol = $this->getPropertyDefinition('foreignTableKey');
		}
		else {
			$tableName = $this->model->getTableName();
			$tableKeyCol = $this->model->getTableKey();
		}

		$db = KenedoPlatform::getDb();

		$query = "
		SELECT `".$this->getTableColumnName()."`
		FROM `".$tableName."`
		WHERE `".$tableKeyCol."` = ".$recordId;
		$db->setQuery($query);
		$stored = $db->loadResult();

		if ($stored === NULL) {
			return false;
		}

		return (strval($stored) === strval($rule));

	}

	/**
	 * Tells what is wrong with a rule, in the form it is stored in.
	 *
	 * Static so anything that writes a rule without going through a form can ask (the MCP authoring
	 * helper validates its own nested authoring form, which is a different shape).
	 *
	 * Never throws. It reaches into condition classes, including third-party ones, and a fatal error
	 * during validation would be worse than the broken rule it is meant to catch.
	 *
	 * @param string|null $rule The rule as stored - a JSON list of items
	 * @return string[] Localized error messages, empty when the rule is fine
	 * @see ConfigboxRulesHelper::getConditionsCode, ConfigboxCondition::getValidationErrors
	 */
	public static function getRuleErrors($rule) {

		// An empty rule means "applies in any case" and the engine returns true on it without looking.
		if ($rule === NULL || $rule === array()) {
			return array();
		}

		if (!is_string($rule)) {
			return array(KText::sprintf('A rule is stored as a JSON string, but this one is of type "%s".', gettype($rule)));
		}

		if (trim($rule) === '' || trim($rule) === '[]') {
			return array();
		}

		$items = json_decode($rule, true);

		if (!is_array($items)) {
			return array(KText::sprintf('The rule is not valid JSON (%s), so it cannot be evaluated at all.', json_last_error_msg()));
		}

		$errors = array();
		self::collectRuleErrors($items, $errors, true, '');

		return $errors;

	}

	/**
	 * Walks one level of a rule - the rule itself, or the contents of a group - and collects what is
	 * wrong with it. Recurses into groups.
	 *
	 * @param array $items
	 * @param string[] $errors by reference
	 * @param bool $isTopLevel
	 * @param string $groupLabel Localized description of the group this level is, '' for the rule itself
	 */
	protected static function collectRuleErrors($items, &$errors, $isTopLevel, $groupLabel) {

		$position = 0;
		$lastKind = '';
		$lastWhere = '';

		foreach ($items as $index => $item) {

			// The negation marker is structure, not a condition. getConditionsCode() only looks at
			// position 0 of the whole rule and wraps everything in "!( ... )". Anywhere else it
			// contributes nothing, which means something other than what was authored - silently.
			if (self::itemIsNegation($item)) {

				if ($isTopLevel === false || $index !== 0) {
					$errors[] = KText::_('The rule has a "not" marker somewhere other than at its very start, where it does nothing.');
				}

				continue;
			}

			$position++;
			$where = self::describePosition($position, $groupLabel);

			$kind = self::getItemKind($item);

			if ($kind === 'group') {

				if (count($item) === 0) {
					// An empty group becomes "()" in the evaluated code, which does not parse.
					$errors[] = KText::sprintf('The group at %s is empty.', $where);
				}
				else {
					self::collectRuleErrors($item, $errors, false, $where);
				}

				$kind = 'operand';

			}
			elseif ($kind === 'condition') {
				self::collectConditionErrors($item, $errors, $where);
				$kind = 'operand';
			}
			elseif ($kind === 'combinator') {
				self::collectCombinatorErrors($item, $errors, $where);
			}
			else {
				$errors[] = KText::sprintf('The item at %s is neither a condition, a group nor an AND/OR.', $where);
				// It still stands where a condition would, so the alternation below treats it as one
				// instead of blaming the items around it as well.
				$kind = 'operand';
			}

			// Conditions and groups have to alternate with AND/OR. Two of either in a row produces
			// PHP that does not parse ("true true", "true AND OR false").
			if ($kind === 'combinator') {

				if ($lastKind === '') {
					$errors[] = KText::sprintf('%s starts with the AND/OR at %s.', self::describeSubject($isTopLevel), $where);
				}
				elseif ($lastKind === 'combinator') {
					$errors[] = KText::sprintf('There are two AND/OR in a row, at %s and %s.', $lastWhere, $where);
				}

			}
			elseif ($lastKind === 'operand') {
				$errors[] = KText::sprintf('There is no AND or OR between the conditions at %s and %s.', $lastWhere, $where);
			}

			$lastKind = $kind;
			$lastWhere = $where;

		}

		if ($lastKind === 'combinator') {
			$errors[] = KText::sprintf('%s ends with the AND/OR at %s.', self::describeSubject($isTopLevel), $lastWhere);
		}

		if ($lastKind === '') {
			// Reachable with a rule that holds nothing but a negation marker, which evaluates "!( )".
			$errors[] = KText::sprintf('%s has no conditions.', self::describeSubject($isTopLevel));
		}

	}

	/**
	 * @param array $item
	 * @param string[] $errors by reference
	 * @param string $where
	 */
	protected static function collectConditionErrors($item, &$errors, $where) {

		$type = trim($item['type']);

		// getCondition() throws when it knows no class for the type - which is the case to report, not
		// to escape: ConfigboxRulesHelper::getRuleHtml runs into the same call whenever a list shows
		// the rule, so storing one of these breaks the questions list rather than just the rule.
		try {
			$condition = ConfigboxCondition::getCondition($type);
		}
		catch (Throwable $e) {
			$errors[] = KText::sprintf('There is no condition type called "%s" (at %s).', $type, $where);
			return;
		}

		$name = $type;

		try {
			$name = $condition->getTypeTitle();
			$conditionErrors = $condition->getValidationErrors($item);
		}
		catch (Throwable $e) {
			$errors[] = KText::sprintf('The condition "%s" at %s could not be checked (%s).', $name, $where, $e->getMessage());
			return;
		}

		if (is_array($conditionErrors)) {
			foreach ($conditionErrors as $conditionError) {
				$errors[] = KText::sprintf('%s at %s: %s', $name, $where, $conditionError);
			}
		}

	}

	/**
	 * @param array $item
	 * @param string[] $errors by reference
	 * @param string $where
	 */
	protected static function collectCombinatorErrors($item, &$errors, $where) {

		$kind = (isset($item['kind'])) ? $item['kind'] : '';

		// getConditionsCode() puts this into the string it evaluates as it is, so it is whitelisted
		// rather than escaped. PHP takes AND and OR in any case, nothing else is a combinator.
		if (!is_string($kind) || !in_array(strtolower(trim($kind)), array('and', 'or'), true)) {
			$errors[] = KText::sprintf('The AND/OR at %s says "%s", which is neither.', $where, (is_scalar($kind)) ? $kind : gettype($kind));
		}

	}

	/**
	 * Classifies one item of a rule the way ConfigboxRulesHelper::getConditionsCode does.
	 *
	 * @param mixed $item
	 * @return string 'group', 'combinator', 'condition' or 'malformed'
	 */
	protected static function getItemKind($item) {

		// A group is stored as a nested list of items, and that is also how the engine recognizes one:
		// anything without a 'type' key gets recursed into.
		if (self::isList($item)) {
			return 'group';
		}

		if (!is_array($item) || !isset($item['type']) || !is_string($item['type']) || trim($item['type']) === '') {
			return 'malformed';
		}

		$type = strtolower(trim($item['type']));

		if ($type === 'combinator') {
			return 'combinator';
		}

		// The engine accepts type 'bracket' as a group, but both the editor and the MCP encoder write
		// groups as nested lists. An object saying 'bracket' has no items to recurse into, so what the
		// engine would make of it is "()".
		if ($type === 'bracket') {
			return 'malformed';
		}

		return 'condition';

	}

	/**
	 * @param mixed $item
	 * @return bool
	 */
	protected static function itemIsNegation($item) {
		return (is_array($item) && isset($item['type']) && is_string($item['type']) && strtolower(trim($item['type'])) === 'negation');
	}

	/**
	 * @param bool $isTopLevel
	 * @return string
	 */
	protected static function describeSubject($isTopLevel) {
		return ($isTopLevel) ? KText::_('The rule') : KText::_('A group in the rule');
	}

	/**
	 * @param int $position 1-based, counted within its own level
	 * @param string $groupLabel Description of the level, '' for the rule itself
	 * @return string
	 */
	protected static function describePosition($position, $groupLabel) {

		if ($groupLabel === '') {
			return KText::sprintf('position %s', $position);
		}

		return KText::sprintf('position %s of the group at %s', $position, $groupLabel);

	}

	/**
	 * Not array_is_list() - that needs PHP 8.1 and this product runs on older versions too.
	 *
	 * @param mixed $array
	 * @return bool
	 */
	protected static function isList($array) {

		if (!is_array($array)) {
			return false;
		}

		$expected = 0;

		foreach ($array as $key => $value) {
			if ($key !== $expected) {
				return false;
			}
			$expected++;
		}

		return true;

	}

	function copyRule($record, $copyIds) {

		$rule = $record->{$this->propertyName};

		if ($rule == '' || $rule == []) {
			return;
		}

		$ruleCopy = ConfigboxRulesHelper::getRuleCopy($rule, $copyIds);

		if ($rule == $ruleCopy) {
			return;
		}

		$db = KenedoPlatform::getDb();

		if ($this->getPropertyDefinition('storeExternally')) {
			$tableName = $this->getPropertyDefinition('foreignTableName');
			$tableKeyCol = $this->getPropertyDefinition('foreignTableKey');
		}
		else {
			$tableName = $this->model->getTableName();
			$tableKeyCol = $this->model->getTableKey();
		}

		$columnName = $this->getTableColumnName();

		$query = "
		UPDATE `".$tableName."`
		SET `".$columnName."` = '".$db->getEscaped($ruleCopy)."' 
		WHERE `".$tableKeyCol."` = ".intval($record->{$this->model->getTableKey()})."
		";
		$db->setQuery($query);
		$db->query();

	}
	

	/**
	 * @return string
	 */
	public function getDefaultDataType() {
		return 'text';
	}

}
