<?php
/**
 * A question record, plus the behaviour that belongs to one.
 *
 * It EXTENDS the generated record stub, and that is the whole trick. ConfigboxRecordQuestion is
 * `extends stdClass {}` with an `@property` line per column, so inheriting from it buys three
 * things at once:
 *
 *  - Dynamic properties stay legal. A question record carries far more than its columns: one key
 *    per active language for every translatable (title_en_GB, title_de_DE, …), the joined columns,
 *    the derived display values. PHP 8.2 deprecates creating an undeclared property and PHP 9
 *    makes it an Error, which would turn every translatable question into a fatal — stdClass is
 *    exempt, so no `#[AllowDynamicProperties]` and no error-suppressed assignment is needed.
 *  - Code completion and type checking, from the stub's `@property` annotations, which are
 *    regenerated from ConfigboxModelQuestions::getPropertyDefinitions() and therefore cannot drift
 *    from the schema the way ~70 hand-maintained `public $foo;` lines silently had.
 *  - One statement of the shape instead of two. The columns used to be declared here AND
 *    annotated there, so a new column meant editing both, and forgetting one was invisible.
 *
 * What stays declared below is only what the RECORD DOES NOT CARRY: the loaded answers, and five
 * dead legacy names. The presentation state the configurator used to write onto a question — its
 * css classes, the applies flag, and the minval/maxval/description columns it overwrote in place —
 * now lives on ConfigboxViewQuestion itself (and, per answer, on ConfigboxAnswerPresentation), so a
 * question read after a render still holds its own columns rather than someone's display strings.
 *
 * Mind that json_encode() emits declared-but-null properties and omits never-set dynamic ones, so
 * un-declaring a property changes ConfigboxViewConfiguratorpage's `configurator-data` payload —
 * which the storefront JS reads and no API contract test covers. Every property removed from this
 * list was verified to arrive from the record instead; tools/capture-configurator-data.sh diffs
 * the payload's shape to prove it.
 *
 * EVERY QUESTION TYPE IS A SUBCLASS OF THIS, the stock ones in classes/question_types/ and a site's
 * own in <customization>/question_types/. getQuestion() picks the class from the record's
 * question_type, so behaviour that differs by type lives in the type's class - never in a switch
 * here. This base class holds what is the same for every type: loading, prices, the min/max
 * validation, the selection contract (getStorableValue, getComparableValue, getOutputValue, …)
 * and the FIELD DECLARATION.
 *
 * The fields are what rules and formulas can read off a question - its answer, its entry, its
 * price, a custom field, or a part of a composite selection. getRuleFields() declares what a rule
 * condition can COMPARE (any kind: an answer among choices, a number, a text, a date),
 * getCalcFields() what a formula term can use AS A NUMBER, and getFieldValue() reads either. The
 * two lists overlap (a price is both) and differ where it matters (an answer is not a number, a
 * price total is not something to compare). They are the one place that vocabulary is declared:
 * the rule and formula editors list them, the generic question condition and calc term evaluate
 * against them, copy and transfer learn from them which values are ids, and the authoring API
 * describes them to an assistant. A type with anything a rule or a price could depend on declares
 * it there and reads it in getFieldValue().
 *
 * @see ConfigboxQuestionField          one declared field
 * @see getRuleFields()                  the rule declaration
 * @see getCalcFields()                  the formula declaration
 * @see ConfigboxViewQuestion        what the configurator computes for a question, and why it is there
 * @see ConfigboxRecordQuestion        generated/records/read/question.php — the column list
 */
class ConfigboxQuestion extends ConfigboxRecordQuestion {

	/**
	 * @var ConfigboxAnswer[] The question's answers, keyed by answer id
	 */
	public $answers = array();

	/**
	 * @var ConfigboxQuestion[] Holds the instances for getQuestion
	 * @see getQuestion
	 */
	static $questions;

	/**
	 * @var ConfigboxQuestionField[][] getRuleFields() and getCalcFields(), each built once per instance
	 *      for findRuleField() / findCalcField(). A declaration translates every label and builds an
	 *      object per field, and the rule engine looks a field up for every condition it evaluates -
	 *      357 lookups on a 50-question configurator page, each of which rebuilt the whole list (a
	 *      tenth of the page's render time, and most of a makeSelection's rule pass). A question's
	 *      fields cannot change within a request: they follow its type, its answers and the labels in
	 *      the settings. Protected, so json_encode() of a question (the configurator-data payload)
	 *      does not see it.
	 * @see findRuleField()
	 */
	protected $fieldsMemo = array();

	// LEGACY, and dead: nothing in the component reads or writes these five. `answer_cols_*` never
	// had a column; `element_custom_translatable_*` were renamed to `question_custom_translatable_*`
	// by the CB4 migration (3.5.2) and only the old names were left behind here. They are kept
	// declared ONLY so the configurator-data payload keeps emitting them as null for any
	// customization that reads them — removing them is a separate, deliberate break.
	public $answer_cols_desktop;
	public $answer_cols_mobile;
	public $answer_cols_tablet;
	public $element_custom_translatable_1;
	public $element_custom_translatable_2;

	/**
	 * Factory pattern method to get the right question object
	 *
	 * @param int $questionId Question id
	 * @return ConfigboxQuestion (actually sub type of it)
	 * @throws Exception if question can't be found
	 */
	static function getQuestion($questionId) {

		if (!isset(self::$questions[$questionId])) {

			$questionData = ConfigboxCacheHelper::getQuestionData($questionId);

			if (!$questionData) {
				KLog::log('ConfigboxQuestion::getQuestion called with ID '. $questionId.', question does not exist. May have been deleted', 'error');
				throw new Exception('Question with ID "' . $questionId . '" requested, but this question does not exist.');
			}

			$className = self::getTypeClassName($questionData->question_type);

			if ($className !== null) {
				self::$questions[$questionId] = new $className($questionId);
			}
			else {
				self::$questions[$questionId] = new ConfigboxQuestion($questionId);
			}

		}

		return clone self::$questions[$questionId];

	}

	/**
	 * Drops the question instances this process is holding.
	 *
	 * WHY A LONG-LIVED PROCESS NEEDS THIS. getQuestion() builds an instance once and clones it for
	 * every caller after, and that instance carries the question's RULES, its validation, its
	 * calculation model and its answers - everything a write can change. purgeCache() does not reach
	 * it: it clears the runtime cache the instance was BUILT from, not the instance. So a process
	 * that reads a question, writes it and reads it again is served the pre-write object.
	 *
	 * That is not hypothetical either. It is precisely what an authoring assistant does - write a
	 * rule, then verify the product - and a rule written that way appeared to have no effect at all,
	 * through four rounds of the assistant re-reading it, finding it correct, clearing the cache and
	 * getting the same wrong answer. Same rule, same product, from a fresh process: correct.
	 *
	 * @return void
	 */
	public static function forget() {
		self::$questions = NULL;
	}

	/**
	 * The class of a question type, loaded: the stock ones from classes/question_types/, a site's own
	 * from <customization>/question_types/. NULL for a type without a class (the record then runs on
	 * this base class - see getQuestion()).
	 *
	 * Static so the type can be asked about before any question of it exists: the question form and
	 * the model ask what a saved question may still be changed to (getCompatibleTypes()) by type NAME.
	 *
	 * @param string $type A question_type value
	 * @return string|null
	 */
	public static function getTypeClassName($type) {

		$type = (string) $type;

		if ($type === '' || preg_match('/^[a-z0-9_]+$/i', $type) !== 1) {
			return null;
		}

		$className = 'ConfigboxQuestion'.ucfirst($type);

		if (class_exists($className) == false) {
			$filename = KenedoPlatform::p()->getComponentDir('com_configbox').'/classes/question_types/'.$className.'.php';
			if (is_file($filename)) {
				require_once($filename);
			}
		}

		if (class_exists($className) == false) {
			$filename = KenedoPlatform::p()->getDirCustomization().'/question_types/'.$className.'.php';
			if (is_file($filename)) {
				require_once($filename);
			}
		}

		return class_exists($className) ? $className : null;

	}

	/**
	 * Whether the answers price a question of this type: its selection is one of the question's answers
	 * (an answer id), and the chosen answer's price, recurring price and weight are what the configuration
	 * costs and weighs - as for the stock radio buttons, dropdown, images and check box.
	 *
	 * The question form asks it for a store's own type: a type priced by its answers gets no Calculations
	 * section (price, recurring price and weight calculation), because a calculation on the question would
	 * price over its answers. A type whose value the customer enters - a number, a text, a composite, also
	 * one that refers to answers, such as a quantity per answer - is priced through those calculations
	 * (docs/customization/com_configbox_custom_question_types.md, §2.6) and keeps the base answer, false.
	 *
	 * Static so the form can ask by type NAME, before any question of the type exists; a type's class
	 * overrides it. A type without a class counts as one without answers.
	 *
	 * @return bool
	 * @see typeIsPricedByAnswers()
	 */
	public static function isPricedByAnswers() {
		return false;
	}

	/**
	 * What the class of a question type answers to isPricedByAnswers(); false for a type without a class.
	 *
	 * @param string $type A question_type value
	 * @return bool
	 */
	public static function typeIsPricedByAnswers($type) {
		$className = self::getTypeClassName($type);
		return ($className !== null) && (bool) $className::isPricedByAnswers();
	}

	/**
	 * The types a SAVED question of this type may still be changed to.
	 *
	 * A question's type decides what its selection is (an answer id, a text, a number, a date, a
	 * file) and therefore what every rule, formula, calculation override and per-type setting on it
	 * means. Changing the type after the fact leaves all of that pointing at a kind of value the new
	 * type never produces - a rule on "the chosen answer" against a text box, a slider's steps on a
	 * date. So the form and the model refuse a change to any type but the ones listed here, and the
	 * base declares NONE: a type is only compatible with the types that read the same kind of
	 * selection and declare the same fields, and that is for each type to say. The stock answer-taking
	 * types (radio buttons, dropdown, images, checkbox) name each other, and so do the text ones (text
	 * box, multi-line text box, choices plus text).
	 *
	 * A custom type joins a group by listing its members; the other members do not have to know it
	 * (typeChangeAllowed() asks the type being LEFT, so a custom type can always be changed to what it
	 * names, and a stock type never to a custom one it has not heard of - which is the safe direction).
	 *
	 * @return string[] Type names (question_type values); may include this type, that is ignored
	 * @see typeChangeAllowed()
	 */
	public static function getCompatibleTypes() {
		return array();
	}

	/**
	 * Whether a saved question of type $from may become type $to. Always true for no change and for a
	 * type without a class (nothing declared, nothing to protect - the record keeps working on the
	 * base class either way); otherwise what the type being left declares.
	 *
	 * @param string $from The stored type
	 * @param string $to The requested type
	 * @return bool
	 */
	public static function typeChangeAllowed($from, $to) {

		$from = (string) $from;
		$to = (string) $to;

		if ($from === $to || $from === '') {
			return true;
		}

		$className = self::getTypeClassName($from);

		if ($className === null) {
			return true;
		}

		return in_array($to, $className::getCompatibleTypes(), true);

	}

	/**
	 * @param int $questionId
	 * @return bool
	 */
	static function questionExists($questionId) {
		return (ConfigboxAssignmentsHelper::getProductIdForQuestion($questionId) !== null);
	}

	function __construct($id) {
		$this->id = $id;
		$this->loadData();
		$this->loadAnswers();
	}

	/**
	 * Runs before ConfigboxConfiguration makes a selection (not when doing sim selections, mind you)
	 * Mind you can alter the $selection here. ConfigboxConfiguration will use whatever you change it to
	 *
	 * @param string $selection
	 * @param string|null $prevSelection
	 * @param int $cartPositionId
	 *
	 * @see ConfigboxConfiguration::setSelection()
	 */
	function onBeforeSetSelection(&$selection, $prevSelection, $cartPositionId) {
		// The base types store what was sent. A type that has to do work on a store (the upload type
		// lands the file and rewrites the selection to its path) overrides this.
	}

	/**
	 * Runs after ConfigboxConfiguration makes a selection (not when doing sim selections, mind you)
	 * @param string $selection
	 * @param string|null $prevSelection
	 * @param int $cartPositionId
	 *
	 * @see ConfigboxConfiguration::setSelection()
	 */
	function onAfterSetSelection($selection, $prevSelection, $cartPositionId) {

	}

	/**
	 * Runs when a position's selection for this question is copied onto another position - the
	 * customer copies a cart line, or orders one again. Returns the selection the copy stores.
	 *
	 * The base types return the value as it is: an answer id or an entry means the same thing on
	 * every position. A type whose selection names something the position OWNS overrides this - the
	 * upload type copies the file and returns a record pointing at the copy, so two lines never share
	 * one file that clearing either would delete.
	 *
	 * @param string $selection The source position's stored selection
	 * @param int $sourcePositionId
	 * @param int $targetPositionId The new position; its row exists, its selections are being written
	 * @return string|null The selection to store on the copy, null to store nothing
	 * @see ConfigboxModelCartposition::copyPosition()
	 */
	function onSelectionCopied($selection, $sourcePositionId, $targetPositionId) {
		return $selection;
	}

	/**
	 * What a link to the configuration carries for this question (ConfigboxConfigurationLinks). The link can be passed
	 * on to anybody.
	 *
	 * The base types return the selection as it is. A type whose selection means nothing outside its position returns a
	 * reference that getSelectionFromLink() understands; one whose value must not travel returns null.
	 *
	 * @param string $selection A stored selection
	 * @return string|null null to leave the question out of links
	 */
	public function getLinkSelection($selection) {
		return $selection;
	}

	/**
	 * The other way round: the selection for a new position, from what a link carries. Anybody can write a link, so trust
	 * nothing in it. Whether the question takes the selection now is checked afterwards.
	 *
	 * @param string $linkSelection What getLinkSelection() returned once
	 * @param int $targetPositionId The new position
	 * @return string|null null when nothing can be made of it any more
	 */
	public function getSelectionFromLink($linkSelection, $targetPositionId) {
		return $linkSelection;
	}

	/**
	 * Runs when a position's selection for this question is discarded for good - the position is
	 * removed from the cart, or deleted by the cleanup. NOT when the selection changes or is cleared
	 * while the position lives: that is onBeforeSetSelection, with the previous value.
	 *
	 * The base types have nothing to release. A type whose selection names something the position
	 * owns releases it here - the upload type deletes the stored file, unless another position or a
	 * frozen order still points at it.
	 *
	 * @param string $selection The stored selection being discarded
	 * @param int $cartPositionId
	 * @see ConfigboxConfiguration::discardSelections()
	 */
	function onSelectionDiscarded($selection, $cartPositionId) {

	}

	/**
	 * Gets you the price of the question as float - in the live configuration, or in the selections given.
	 *
	 * These accessors are the convenience for templates and views: ConfigboxPrices itself takes the set
	 * as a required argument, and this is where the live configuration's set is supplied by default.
	 *
	 * @param bool $getNet
	 * @param bool $inBaseCurrency
	 * @param string[]|null $selections Selections to price, keyed by question id; NULL for the live configuration
	 *
	 * @return float
	 */
	function getPrice($getNet = NULL, $inBaseCurrency = false, $selections = NULL) {
		return ConfigboxPrices::getQuestionPrice($this->id, self::selectionsOrLive($selections), $getNet, $inBaseCurrency);
	}

	/**
	 * Gets you the recurring price of the question as float - in the live configuration, or in the selections given
	 *
	 * @param bool $getNet
	 * @param bool $inBaseCurrency
	 * @param string[]|null $selections Selections to price, keyed by question id; NULL for the live configuration
	 *
	 * @return float
	 */
	function getPriceRecurring($getNet = NULL, $inBaseCurrency = false, $selections = NULL) {
		return ConfigboxPrices::getQuestionPriceRecurring($this->id, self::selectionsOrLive($selections), $getNet, $inBaseCurrency);
	}

	/**
	 * Gets you the weight of the question as float - in the live configuration, or in the selections given
	 *
	 * @param string[]|null $selections Selections to weigh, keyed by question id; NULL for the live configuration
	 *
	 * @return float
	 */
	function getWeight($selections = NULL) {
		return ConfigboxPrices::getQuestionWeight($this->id, self::selectionsOrLive($selections));
	}

	/**
	 * The given selection set, or the live configuration's when none is given. The one place a
	 * question falls back to the session: ConfigboxPrices and the engine want the set said out loud.
	 *
	 * @param string[]|null $selections
	 * @return string[] Selections keyed by question id
	 */
	public static function selectionsOrLive($selections) {
		return ($selections !== NULL) ? $selections : ConfigboxConfiguration::getInstance()->getSelections();
	}

	/**
	 * The canonical storage form of a selection. ConfigboxConfiguration::setSelection()
	 * passes every non-null selection through here (after onBeforeSetSelection), so what
	 * this returns IS what the store holds, what rules and calc terms read, and what the
	 * runtime API sends back out.
	 *
	 * Base implementation: passthrough — the built-in types' selections are already
	 * canonical (an answer id, the literal value; the upload type builds its storable
	 * JSON in onBeforeSetSelection). A custom type with a structured selection overrides
	 * this to ONE canonical serialization: known keys only, fixed key order, trimmed
	 * values, all-empty → ''. The implementation MUST be idempotent
	 * (getStorableValue(getStorableValue($x)) === getStorableValue($x)) — consumers
	 * normalize already-stored values through it when comparing (see isSameSelection()).
	 *
	 * (The former 'upload' branch json_encode'd here — it was never called and would
	 * have double-encoded the JSON string onBeforeSetSelection produces.)
	 *
	 * @param mixed $selection The selection as sent
	 * @return string What the store should hold
	 */
	function getStorableValue($selection) {
		return $selection;
	}

	/**
	 * The selection as it may leave the server - in a runtime API answer, the configurator's own
	 * makeSelection answer, an MCP tool result. Every place that hands a stored selection to a client
	 * goes through here (or through getPublicSelectionOf() when it only has the question id).
	 *
	 * Base implementation: passthrough - an answer id or a literal value is the customer's own input.
	 * A type whose stored record carries server-side detail overrides it: the upload type returns the
	 * file's name, stored name, size and type, never where the file lives on the server.
	 *
	 * @param string|null $selection A stored selection
	 * @return string|null
	 * @see ConfigboxQuestionUpload::toPublicSelection()
	 */
	function getPublicSelection($selection) {
		return $selection;
	}

	/**
	 * getPublicSelection() for a caller that holds only the question id. An id that names no
	 * question passes the selection through: there is no type to ask.
	 *
	 * @param int $questionId
	 * @param string|null $selection
	 * @return string|null
	 */
	public static function getPublicSelectionOf($questionId, $selection) {

		if ($selection === null || $selection === '' || !is_string($selection) || !$questionId || self::questionExists($questionId) == false) {
			return $selection;
		}

		return self::getQuestion($questionId)->getPublicSelection($selection);

	}

	/**
	 * The selection as something that can be compared with another selection or with a bound: a
	 * number for a numeric entry, the string otherwise. Min/max validation compares through this,
	 * and it is what the `selected` field reads (see getFieldValue). A type whose selection is not a
	 * plain scalar overrides it - the calendar type answers a timestamp, the upload type 1 or 0.
	 *
	 * @param string|null $selection A stored selection
	 * @return float|string|int|null null when there is no selection
	 */
	function getComparableValue($selection) {

		if ($selection === null) {
			return null;
		}

		if (in_array($this->input_restriction, array('integer', 'decimal'))) {
			return floatval($selection);
		}

		return strval($selection);

	}

	/**
	 * Whether getOutputValue() of this type returns HTML. FALSE (the default): it returns plain text,
	 * and every page, mail and PDF escapes it before printing it.
	 *
	 * A type that really returns markup overrides this with TRUE - and from then on is responsible for
	 * escaping whatever part of that markup came from the customer, because it is printed as it is.
	 * No stock type does.
	 *
	 * Static, because an order line knows only the type NAME of the question it froze (the question
	 * itself may be gone since): see getOutputValueHtml().
	 *
	 * @return bool
	 */
	public static function outputIsHtml() {
		return false;
	}

	/**
	 * An output value ready to print into HTML (a page, a mail, a PDF): escaped, unless the question
	 * type declares that its output is HTML (outputIsHtml()).
	 *
	 * Takes the type name and the value rather than a question, so it works for a frozen order line
	 * as well as for a live configuration.
	 *
	 * @param string $questionType A question_type value
	 * @param string|null $outputValue What getOutputValue() returned (or an order line froze)
	 * @return string
	 */
	public static function getOutputValueHtml($questionType, $outputValue) {

		$className = self::getTypeClassName($questionType);

		if ($className !== null && $className::outputIsHtml() === true) {
			return (string) $outputValue;
		}

		return hsc((string) $outputValue);

	}

	/**
	 * The address of a file that belongs to a selection, for the link on the store's own pages (quotes and
	 * orders, customer and back office). NULL: there is none. The upload type answers its stored file; a
	 * type of your own overrides this to offer what its customers hand over.
	 *
	 * Static and fed with the stored value, so it works for a frozen quote or order line whose question is
	 * gone. Build the address yourself - never take it from the value, which a client may have sent.
	 *
	 * @param string|null $value The stored (or frozen) selection
	 * @return string|null
	 */
	public static function getDownloadUrl($value) {
		return null;
	}

	/**
	 * getDownloadUrl() for a caller that holds only the type name.
	 *
	 * @param string $questionType A question_type value
	 * @param string|null $value
	 * @return string|null
	 */
	public static function getDownloadUrlOf($questionType, $value) {
		if ($value === null || $value === '') {
			return null;
		}
		$className = self::getTypeClassName($questionType);
		return ($className !== null) ? $className::getDownloadUrl($value) : null;
	}

	/**
	 * The selection as a person reads it in overviews: the picked answer's title, a localized and
	 * formatted date, the name of an uploaded file, the text entered.
	 *
	 * PLAIN TEXT, not HTML: pages, mails and PDFs escape it (see getOutputValueHtml()), and the APIs and
	 * the assistants pass it on as it is. A type that has to return markup declares it with
	 * outputIsHtml().
	 *
	 * @param string $selection
	 * @return string Output value of the question's current selection
	 */
	function getOutputValue($selection = null) {

		if ($selection === null) {
			$selection = ConfigboxConfiguration::getInstance()->getSelection($this->id);
		}

		if ($selection === null) {
			return '';
		}

		if (count($this->answers) && !empty($this->answers[$selection])) {
			return $this->answers[$selection]->title;
		}

		if (in_array($this->input_restriction, array('integer', 'decimal'))) {
			$selection = str_replace('.', KText::_('DECIMAL_MARK','.'), $selection);
			if ($this->unit) {
				$selection .= $this->unit;
			}
		}

		return $selection;

	}

	/**
	 * The SKU a selection stands for — what an ERP or fulfilment integration matches the line on.
	 *
	 * The base implementation knows exactly one source: the `sku` column of the ANSWER that was
	 * picked. So a question that takes answers yields the picked answer's SKU, and one that takes a
	 * free value (a text box, a number, a date) yields NULL, because there is no answer record to
	 * read a SKU off.
	 *
	 * NULL is the honest answer to "there is no SKU here", and it comes back for all three ways of
	 * getting there: nothing selected, a selection matching no answer of this question, and an
	 * answer whose SKU field was left empty. Mind that a caller writing to a NOT NULL column casts
	 * — `(string) $question->getSku($selection)` — rather than branching on it.
	 *
	 * A custom type whose selection encodes something a SKU can be *derived* from — a dimension
	 * triple that maps onto a part number, a configured assembly — overrides this and builds its
	 * own. That is the reason the method exists at all instead of the order record reading
	 * `$answer->sku` for itself: with the lookup behind a method, a sub-class can answer for a
	 * question that has no answers.
	 *
	 * @param string|null $selection A stored selection, exactly as ConfigboxConfiguration::getSelection() hands it out
	 * @return string|null The SKU, or NULL if the selection stands for none
	 * @see ConfigboxConfiguration::getSelection()
	 */
	public function getSku($selection) {

		// '' is not "no answer picked" everywhere in this codebase, it is also the lingering value a
		// de-selected checkbox leaves behind. Either way there is nothing to look up.
		if ($selection === null || $selection === '') {
			return null;
		}

		if (!isset($this->answers[$selection])) {
			return null;
		}

		$sku = (string) $this->answers[$selection]->sku;

		return ($sku !== '') ? $sku : null;

	}

	/**
	 * @return string
	 */
	function getInitialValue() {

		if (count($this->answers)) {
			foreach ($this->answers as $answer) {
				if ($answer->default == 1 && $answer->published == 1) {
					return $answer->id;
				}
			}
		}

		if ($this->prefill_on_init == 1) {
			if ($this->default_value) {
				return $this->default_value;
			}
		}

		return null;

	}

	/**
	 * Returns if the provided value can be set for the question. The base check is the min/max
	 * bound; a type with its own rules (an upload's extension and size, a composite's members)
	 * overrides this and decides for itself.
	 *
	 * @param mixed $value Raw value as sent via XHR
	 * @return boolean|string true or a localized user message containing the reason.
	 */
	function isValidValue($value) {

		if ($this->isValueTooLow($value)) {
			return $this->getValidationMessage($this->getMinimumValue(), false);
		}

		if ($this->isValueTooHigh($value)) {
			return $this->getValidationMessage($this->getMaximumValue(), true);
		}

		return true;

	}

	/**
	 * Why a selection made earlier cannot be ordered any more - asked right before an order is made of a cart
	 * (ConfigboxCheckoutIssues), and by the cart page. '' = it can. Here: the store switched the chosen answer off,
	 * or a rule added since excludes it. The calendar type adds a date that is too early by now; a type of your own
	 * overrides this.
	 *
	 * @param mixed $selection The stored selection, never an empty one
	 * @return string A sentence for the customer
	 */
	function getCheckoutIssue($selection) {

		// Only where the selection is one of the question's answers (published ones are loaded)
		if ($this->selectionIsAnswerId() == false) {
			return '';
		}

		if (!isset($this->answers[$selection])) {
			return KText::_('CHECKOUT_ISSUE_ANSWER_GONE', 'This answer is no longer offered.');
		}

		if ($this->answers[$selection]->applies() == false) {
			return KText::_('CHECKOUT_ISSUE_ANSWER_EXCLUDED', 'This answer can no longer be chosen with the rest of this configuration.');
		}

		return '';
	}

	/**
	 * Whether the minimum or maximum comes from a calculation, so that it can change with any selection.
	 * The configurator then gets both anew with every answer (validationValues).
	 *
	 * @return bool
	 * @see ConfigboxModelCartposition::getDynamicValidationValues()
	 */
	function hasCalculatedLimits() {
		return (!empty($this->calcmodel_id_min_val) || !empty($this->calcmodel_id_max_val));
	}

	/**
	 * @return float|null A number with the minimum or NULL if there is no minimum
	 */
	function getMinimumValue($selections = NULL) {

		$minVal = null;

		switch ($this->set_min_value) {
			case 'none':
				break;
			case 'static':
				if ($this->minval !== '') {
					$minVal = $this->minval;
				}
				break;
			case 'calculated':
				if ($this->calcmodel_id_min_val) {
					if ($selections === NULL) {
						$selections = ConfigboxConfiguration::getInstance()->getSelections();
					}
					$minVal = ConfigboxCalculation::calculate($this->calcmodel_id_min_val, $this->id, NULL, $selections);

					if ($minVal === NULL or $minVal === '') {
						$minVal = NULL;
					}
				}
				break;
		}

		return $minVal;

	}

	/**
	 * @return float|null A number with the maximum or NULL if there is no maximum
	 */
	function getMaximumValue($selections = NULL) {

		$maxVal = null;

		switch ($this->set_max_value) {
			case 'none':
				break;
			case 'static':
				if ($this->maxval !== '') {
					$maxVal = $this->maxval;
				}
				break;
			case 'calculated':
				if ($this->calcmodel_id_max_val) {
					if ($selections === NULL) {
						$selections = ConfigboxConfiguration::getInstance()->getSelections();
					}
					$maxVal = ConfigboxCalculation::calculate($this->calcmodel_id_max_val, $this->id, NULL, $selections);

					if ($maxVal === NULL or $maxVal === '') {
						$maxVal = NULL;
					}
				}
				break;
		}

		return $maxVal;

	}

	function isValueTooLow($value) {

		if ($this->validate == false) {
			return false;
		}

		$minimumValue = $this->getMinimumValue();

		if ($minimumValue === NULL) {
			return false;
		}

		$value = $this->getComparableValue($value);
		$minimumValue = $this->getComparableValue($minimumValue);

		if ($value < $minimumValue) {
			return true;
		}
		else {
			return false;
		}

	}

	function isValueTooHigh($value) {

		if ($this->validate == false) {
			return false;
		}

		$maximumValue = $this->getMaximumValue();

		if ($maximumValue === NULL) {
			return false;
		}

		$value = $this->getComparableValue($value);
		$maximumValue = $this->getComparableValue($maximumValue);

		if ($value > $maximumValue) {
			return true;
		}
		else {
			return false;
		}
	}

	function getValidationMessage($limitValue, $tooHigh = true) {

		if ($tooHigh) {
			return KText::sprintf('Value must be %s or less.', $this->getOutputValue($limitValue));
		}
		else {
			return KText::sprintf('Value must be %s or more.', $this->getOutputValue($limitValue));
		}

	}

	function loadData() {

		$data = ConfigboxCacheHelper::getQuestionData($this->id);

		if (!$data) {
			KLog::log('Question with ID "'.$this->id.'" (Type of ID: '.var_export($this->id, true).') not found. Backtrace: '.var_export(debug_backtrace(false), true), 'error');
			return false;
		}

		// No `@` on the assignment: the class extends the record stub (and so, stdClass), which is
		// exempt from the dynamic-property deprecation the suppression existed to hide. Dropping it
		// is a correctness change, not a speed one — it was measured and the difference is inside
		// the run-to-run noise. What it buys is that a genuine warning here is no longer swallowed
		// along with the expected one.
		foreach ($data as $key => $value) {
			$this->$key = $value;
		}

		return true;

	}

	function loadAnswers() {

		$this->answers = array();

		$productId = ConfigboxAssignmentsHelper::getProductIdForQuestion($this->id);
		$answerIds = ConfigboxAssignmentsHelper::getQuestionAnswerIds($this->id);

		// Straight to the cache helper, which already memoizes per product in its own $cache. This
		// used to keep a third copy in a function-static, on top of that memo and on top of
		// self::$questions - three layers memoizing one thing, and the function-static was the one
		// nothing could invalidate: not purgeCache(), not forgetProcessCache(), which made a
		// long-lived process keep serving answers it read at boot.
		$productAnswers = ConfigboxCacheHelper::getAnswersForProduct($productId);

		foreach ($answerIds as $answerId) {
			$this->answers[$answerId] = new ConfigboxAnswer($productAnswers[$answerId]);
		}

	}

	function getType() {
		return $this->question_type;
	}

	/**
	 * Whether the customer answers this question at all. A type that only shows something (the stock
	 * `calculatedinfo`) returns false: the runtime API says so (`takesSelection`), and the lists of what
	 * can still be answered leave the question out.
	 *
	 * @return bool
	 */
	public function takesSelection() {
		return true;
	}

	/**
	 * Values the question shows that depend on the configuration, by a key of the type's choosing.
	 *
	 * The answer to every selection carries them for the questions of the current page
	 * (`displayValues`), and the configurator page writes each into the question's elements with
	 * `data-display-value="<key>"`, then fires `cbDisplayValuesChange` on the question. So a custom type
	 * gets a live figure by returning it here and rendering such an element.
	 *
	 * @param string[]|null $selections Selections keyed by question id; NULL for the live configuration
	 * @return string[] key => plain text as the customer reads it
	 */
	public function getDisplayValues($selections = NULL) {
		return array();
	}

	/**
	 * The units of the display values that have one, by the same keys. They do not depend on the
	 * configuration, so the page prints them once beside the value.
	 *
	 * @return string[] key => unit in the customer's language
	 */
	public function getDisplayUnits() {
		return array();
	}

	/**
	 * What the question tells the customer, as plain text with the current values in it. Only for a
	 * type that shows something of its own.
	 *
	 * @param string[]|null $selections
	 * @return string
	 */
	public function getDisplayText($selections = NULL) {
		return '';
	}

	/**
	 * getDisplayValues() of every question of a page that has some, in the live configuration.
	 *
	 * @param int $pageId
	 * @return array[] question id => values
	 */
	public static function getPageDisplayValues($pageId) {

		$out = array();

		foreach ((ConfigboxAssignmentsHelper::getPageQuestionIds((int) $pageId) ?: array()) as $questionId) {
			$values = self::getQuestion($questionId)->getDisplayValues();
			if (count($values)) {
				$out[$questionId] = $values;
			}
		}

		return $out;

	}

	/**
	 * A short, model-readable hint describing the EXACT format a stored selection must have.
	 *
	 * AI surfaces (the chat advisor's catalog digest, headless API clients) can read a
	 * question's answers, but a CUSTOM question type whose selection is structured (e.g. a
	 * JSON object) is a black box to them — the type name alone says nothing about the value
	 * shape, and a model that has to guess will guess wrong ("2000x1000", {"width": ...}).
	 * Custom type classes override this to state the format, ideally with concrete bounds
	 * and one example. Base implementation: no hint — the built-in types are covered by the
	 * generic guidance (answer id for choice questions, the value itself for text/number).
	 *
	 * @return string|null One or two sentences, e.g. 'JSON object {"w":"<mm>","h":"<mm>","q":"<count>"}, example {"w":"2000","h":"1000","q":"1"}'
	 */
	public function getSelectionFormatHint() {
		return null;
	}

	/**
	 * A JSON Schema describing the STORED selection value, with a description on every
	 * property — the machine-readable companion of getSelectionFormatHint().
	 *
	 * For structured selections (JSON multi-value types) the schema describes the object
	 * that the selection string contains when json_decode'd; for scalar selections it
	 * describes the string itself. AI surfaces (the chat advisor's catalog digest,
	 * headless clients) use it to construct valid selections instead of guessing, and
	 * tooling can validate against it. Base implementation: no schema — the built-in
	 * types' selections are covered by the generic guidance (answer id for choice
	 * questions, the value itself for text/number).
	 *
	 * @return array|null JSON Schema as an associative array (JSON-serializable), or null
	 */
	public function getSelectionSchema() {
		return null;
	}

	/**
	 * Whether a CANDIDATE selection (a value as a client sent it) and a STORED selection
	 * denote the same value for this question type.
	 *
	 * Callers that write a selection and read it back must never compare the two raw
	 * strings: getStorableValue() may normalize (re-order JSON keys, trim, drop empty
	 * members), so byte equality breaks exactly for the types that normalize — and every
	 * consumer that then concludes "the change did not stick" turns a SUCCESSFUL change
	 * into a reported failure. The chat advisor's write-then-read-back verification, its
	 * two-turn confirmation matching and its "matches the preset default" marker all
	 * compare through this method for that reason.
	 *
	 * Base implementation: normalize the candidate the same way storing would, then
	 * compare as strings — which for the built-in scalar types is plain equality, i.e.
	 * exactly the old behaviour. A custom type with a richer notion of equality (e.g.
	 * numerically equal but differently formatted members) can override.
	 *
	 * @param string|null $candidate The selection as sent (pre-storage form)
	 * @param string|null $stored The selection as stored
	 * @return bool
	 */
	public function isSameSelection($candidate, $stored) {

		if ($candidate === null || $stored === null) {
			return ($candidate === null && $stored === null);
		}

		return (string) $this->getStorableValue($candidate) === (string) $stored;

	}

	/**
	 * Whether a stored selection means "not answered" for this question type.
	 *
	 * '' and null are empty for every built-in type (a checkbox stores '' when unchecked).
	 * A custom type whose empty state has a different representation (an empty JSON
	 * object, a sentinel) overrides this so every consumer — projections, summaries,
	 * completeness displays — agrees on what "answered" means without per-type branches.
	 *
	 * @param string|null $selection The stored selection
	 * @return bool
	 */
	public function isEmptySelection($selection) {
		return ($selection === null || (string) $selection === '');
	}

	/**
	 * Whether this question's selection is a BARE ANSWER ID of its answer rows — the stock
	 * semantics of every answer-taking built-in type (radiobuttons, dropdown, images,
	 * checkbox), and what the API's answer-membership guards assume: setSelection refuses a
	 * selection that is not one of the question's published answer ids (UNKNOWN_ANSWER) and
	 * checks the picked answer's applies/availability state, but ONLY for questions where
	 * this returns true.
	 *
	 * A custom type whose selection is a COMPOSITE that references answers — a quantity map,
	 * a multi-pick JSON — overrides this to false, and with it takes over answer-membership
	 * validation in its own isValidValue() (the guards cannot parse a shape they do not
	 * know). Without the override, the API path rejects every one of the type's selections
	 * as UNKNOWN_ANSWER — the storefront works and the AI advisor cannot write, the most
	 * confusing split there is.
	 *
	 * @return bool
	 */
	public function selectionIsAnswerId() {
		return (bool) count($this->answers);
	}

	/**
	 * The selectable values of a question whose options are NOT answer records, as a plain
	 * list of strings — the generalization of the built-in `choices` type (which keeps its
	 * options as newline-separated text on the question record).
	 *
	 * AI surfaces and headless clients read a question's answers[] to learn what can be
	 * chosen; a type without answer rows is a black box unless it either states its format
	 * (getSelectionFormatHint/getSelectionSchema, for free-form values) or lists its
	 * choices here (for enumerable ones). Return null when the type has answer rows or a
	 * free-form value.
	 *
	 * @return string[]|null The selectable values, or null when not an enumerable-value type
	 */
	public function getChoiceList() {
		return null;
	}

	/**
	 * Machine-readable constraints of this question's value beyond min/max — the
	 * generalization of the per-type constraint keys the runtime API projects (the slider's
	 * `steps`, the upload's `extensions`/`maxSizeMb`). Keys land in the projected question's
	 * `constraints` object as-is, so clients and AI surfaces can validate before writing.
	 *
	 * Base implementation: none. Custom types with structured bounds should prefer putting
	 * them in getSelectionSchema() property descriptions (which travel with the format);
	 * this hook is for scalar constraints that belong next to the core min/max.
	 *
	 * @return array|null Constraint keys to merge into the projection, or null
	 */
	public function getConstraintHints() {
		return null;
	}

	/**
	 * Whether this question's selection DRIVES the cart line's quantity.
	 *
	 * A type that returns true declares that the quantity a customer orders lives INSIDE this
	 * question's selection (the dimensions type's piece count, say) rather than in the cart's own
	 * quantity control. The base system then keeps the two in step:
	 *
	 *   - ConfigboxConfiguration::setSelection() copies getCartQuantity() of the stored selection
	 *     onto the cart position after every store, so the line's quantity is always the
	 *     question's.
	 *   - The cart's quantity edit routes through applyCartQuantity() + the regular selection
	 *     path (validation, rules, recalculation) instead of writing the position row directly —
	 *     a quantity that feeds a price formula MUST go through the engine, or the line shows a
	 *     quantity its price never saw.
	 *
	 * MODEL YOUR PRICES PER PIECE when you turn this on: the cart multiplies the position price
	 * by the line quantity (ConfigboxModelCartposition), so a formula that ALSO multiplies by
	 * the question's own quantity counts it twice.
	 *
	 * Base implementation: false — the built-in types leave the cart quantity alone. A type may
	 * decide per question (an admin switch on the question record) rather than per type.
	 *
	 * @return bool
	 */
	public function providesCartQuantity() {
		return false;
	}

	/**
	 * The line-item quantity carried in the given selection, for a type that
	 * providesCartQuantity().
	 *
	 * Null means "no statement" (empty selection, or the member is absent) — the base system
	 * then leaves the position's quantity untouched. Never return 0: a cart line of quantity
	 * zero is a removal, and removals are the cart's own decision.
	 *
	 * @param string|null $selection The STORED (canonical) selection
	 * @return int|null The quantity (>= 1), or null for no statement
	 */
	public function getCartQuantity($selection) {
		return null;
	}

	/**
	 * The given selection with its quantity replaced — the write half of getCartQuantity().
	 *
	 * The cart's quantity edit calls this to turn "set this line to 3" into a full selection it
	 * can push through the regular selection path. Return the selection UNCHANGED when the type
	 * cannot apply a quantity to it (base behaviour); the caller treats a selection that comes
	 * back without the requested quantity as "cannot do that here".
	 *
	 * @param string|null $selection The current STORED selection ('' or null when unanswered)
	 * @param int $quantity The requested line quantity (>= 1)
	 * @return string|null The selection to store
	 */
	public function applyCartQuantity($selection, $quantity) {
		return $selection;
	}

	/**
	 * Whether the cart may offer its quantity control for a line whose quantity this question
	 * drives. Only consulted when providesCartQuantity() is true: a type may want the quantity
	 * changed exclusively in the configurator (return false — the cart hides the edit control),
	 * or allow cart edits that route through the selection (default).
	 *
	 * @return bool
	 */
	public function allowsCartQuantityEdit() {
		return true;
	}

	/**
	 * The question that drives the cart quantity for this product, or null when its lines use
	 * the cart's own quantity control (every stock catalog).
	 *
	 * First match wins deliberately: two quantity-driving questions on one product cannot both
	 * own the line's quantity, and the stable resolution (page/question ordering, via the
	 * assignments cache) means the admin can predict which one it is. A question a rule
	 * currently hides does not apply() and is skipped — a hidden quantity must not keep steering
	 * the cart.
	 *
	 * @param int $productId
	 * @return ConfigboxQuestion|null
	 */
	public static function getCartQuantityQuestion($productId) {

		if (empty($productId)) {
			return null;
		}

		$questionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($productId);

		foreach ($questionIds as $questionId) {

			if (self::questionExists($questionId) == false) {
				continue;
			}

			$question = self::getQuestion($questionId);

			if ($question->providesCartQuantity() && $question->applies()) {
				return $question;
			}

		}

		return null;

	}

	/**
	 * Whether a question of this product can be the quantity ordered, shown right now or not - for a host
	 * that has a quantity field of its own next to the configurator (Magento's product page).
	 *
	 * @param int $productId
	 * @return bool
	 */
	public static function hasCartQuantityQuestion($productId) {

		foreach (ConfigboxAssignmentsHelper::getProductQuestionIds($productId) as $questionId) {
			if (self::questionExists($questionId) && self::getQuestion($questionId)->providesCartQuantity()) {
				return true;
			}
		}

		return false;
	}

	function applies() {
		return ConfigboxRulesHelper::ruleIsFollowed($this->rules,' question', $this->id);
	}

	/**
	 * The fields a rule condition can compare: the selection (`selected` - the answer for a question
	 * with answers, the entry otherwise), the question's price, recurring price and weight, and the
	 * custom fields of the question and of the chosen answer.
	 *
	 * A type adds its own on top - a composite type its members (`w`, `h`, `area`), a per-answer
	 * type one field per answer with `answerId` set - and drops what does not apply to it
	 * (withoutField). Every added key needs a case in getFieldValue(). Called with a loaded
	 * question, so the declaration may depend on the record (the answers, the input restriction, a
	 * type's own columns).
	 *
	 * @return ConfigboxQuestionField[] In display order
	 * @see getCalcFields()
	 * @see getFieldValue()
	 */
	public function getRuleFields() {

		return array_merge(
			array($this->getSelectedField()),
			$this->getPriceFields(),
			$this->getCustomFields()
		);

	}

	/**
	 * The fields a formula term can use as a number: the entry of a question without answers, the
	 * question's price, recurring price and weight, the chosen answer's base price and weight, and
	 * the custom fields of the question and of the chosen answer.
	 *
	 * A question WITH answers has no `selected` here - an answer id is not a number. Everything
	 * said for getRuleFields() about adding a type's own fields applies.
	 *
	 * @return ConfigboxQuestionField[] In display order
	 * @see getRuleFields()
	 * @see getFieldValue()
	 */
	public function getCalcFields() {

		$fields = array();

		if (count($this->answers) == 0) {
			$fields[] = $this->getSelectedField();
		}

		$fields = array_merge($fields, $this->getPriceFields());

		if (count($this->answers)) {

			$pricing = KText::_('Related to pricing');

			$fields[] = new ConfigboxQuestionField('selectedAnswer.price', KText::_('Base price of answer in %s'), ConfigboxQuestionField::KIND_NUMBER, array(
				'group'       => $pricing,
				'description' => 'The price column of the selected answer, before any calculation.',
			));
			$fields[] = new ConfigboxQuestionField('selectedAnswer.weight', KText::_('Weight of answer in %s'), ConfigboxQuestionField::KIND_NUMBER, array(
				'group'       => $pricing,
				'description' => 'The weight column of the selected answer.',
			));

			// The chosen answer AS A NUMBER: "3 shelf levels", "1300 mm wide" are answers whose SKU
			// is the figure, and a materials quantity ("two beams per level") or a dimension
			// calculation counts with it. Anything not numeric evaluates to nothing.
			$fields[] = new ConfigboxQuestionField('selectedAnswer.sku', KText::_('SKU of answer in %s, as a number'), ConfigboxQuestionField::KIND_NUMBER, array(
				'group'       => KText::_('Related to answers'),
				'description' => 'The SKU of the selected answer read as a number - give the answers numeric SKUs (3, 4, 1300) to count with them. Empty when the SKU is not a number.',
			));

		}

		return array_merge($fields, $this->getCustomFields());

	}

	/**
	 * The `selected` field: what the customer chose or entered. A choice among the answers for a
	 * question with answers, a number or a text otherwise (by the input restriction). A type whose
	 * selection is something else (a date, a file, a value from a fixed list) overrides this.
	 *
	 * @return ConfigboxQuestionField
	 */
	protected function getSelectedField() {

		$group = KText::_('Related to answers');

		if (count($this->answers)) {

			$choices = array();
			foreach ($this->answers as $answerId => $answer) {
				$choices[$answerId] = $answer->title;
			}

			return new ConfigboxQuestionField('selected', KText::_('Answer in %s'), ConfigboxQuestionField::KIND_CHOICE, array(
				'choices'           => $choices,
				'choicesAreAnswers' => true,
				'group'             => $group,
				'description'       => 'The id of the answer currently selected, "" when none is.',
			));

		}

		$kind = (in_array($this->input_restriction, array('integer', 'decimal'))) ? ConfigboxQuestionField::KIND_NUMBER : ConfigboxQuestionField::KIND_TEXT;

		return new ConfigboxQuestionField('selected', KText::_('Entry in %s'), $kind, array(
			'group'       => $group,
			'description' => ($kind === ConfigboxQuestionField::KIND_NUMBER) ? 'The number entered, "" when nothing is.' : 'The text entered, "" when nothing is.',
		));

	}

	/**
	 * The question's price, recurring price and weight - in rules and formulas alike.
	 *
	 * @return ConfigboxQuestionField[]
	 */
	protected function getPriceFields() {

		$pricing = KText::_('Related to pricing');

		return array(
			new ConfigboxQuestionField('price', KText::_('Price of %s'), ConfigboxQuestionField::KIND_NUMBER, array(
				'group'       => $pricing,
				'description' => 'The question\'s current price contribution (net or gross as the store shows prices).',
			)),
			new ConfigboxQuestionField('priceRecurring', KText::_('Recurring Price of %s'), ConfigboxQuestionField::KIND_NUMBER, array(
				'group'       => $pricing,
				'description' => 'The question\'s current recurring price contribution.',
			)),
			new ConfigboxQuestionField('weight', KText::_('Weight of %s'), ConfigboxQuestionField::KIND_NUMBER, array(
				'group'       => $pricing,
				'description' => 'The question\'s current weight contribution.',
			)),
		);

	}

	/**
	 * The four custom fields of the question and, for a question with answers, the four custom and
	 * four global custom fields of the chosen answer - labelled as the store labels them.
	 *
	 * @return ConfigboxQuestionField[]
	 */
	protected function getCustomFields() {

		$fields = array();
		$settings = CbSettings::getInstance();
		$custom = KText::_('Related to custom fields');

		for ($i = 1; $i <= 4; $i++) {
			$label = trim((string) $settings->get('label_question_custom_'.$i, ''));
			$label = ($label !== '') ? $label : KText::sprintf('Question custom %s', $i);
			$fields[] = new ConfigboxQuestionField('question_custom_'.$i, ConfigboxQuestionField::compose(KText::_('%s of %s'), $label), ConfigboxQuestionField::KIND_TEXT, array(
				'group'       => $custom,
				'description' => 'The question\'s custom field '.$i.' ("'.$label.'").',
			));
		}

		if (count($this->answers) == 0) {
			return $fields;
		}

		for ($i = 1; $i <= 4; $i++) {
			$label = trim((string) $settings->get('label_assignment_custom_'.$i, ''));
			$label = ($label !== '') ? $label : KText::sprintf('Answer custom %s', $i);
			$fields[] = new ConfigboxQuestionField('selectedAnswer.assignment_custom_'.$i, ConfigboxQuestionField::compose(KText::_('%s in answer for %s'), $label), ConfigboxQuestionField::KIND_TEXT, array(
				'group'       => $custom,
				'description' => 'Custom field '.$i.' ("'.$label.'") of the answer selected in this question.',
			));
		}

		for ($i = 1; $i <= 4; $i++) {
			$label = trim((string) $settings->get('label_option_custom_'.$i, ''));
			$label = ($label !== '') ? $label : KText::sprintf('Global answer custom %s', $i);
			$fields[] = new ConfigboxQuestionField('selectedAnswer.option_custom_'.$i, ConfigboxQuestionField::compose(KText::_('%s in global answer for %s'), $label), ConfigboxQuestionField::KIND_TEXT, array(
				'group'       => $custom,
				'description' => 'Global custom field '.$i.' ("'.$label.'") of the answer selected in this question.',
			));
		}

		return $fields;

	}

	/**
	 * The given fields without the one named - for a type that replaces a base field with its own
	 * (a composite type has no single "entry", so it drops `selected` and declares its members).
	 *
	 * @param ConfigboxQuestionField[] $fields
	 * @param string $key
	 * @return ConfigboxQuestionField[]
	 */
	protected function withoutField(array $fields, $key) {

		$kept = array();

		foreach ($fields as $field) {
			if ($field->key !== $key) {
				$kept[] = $field;
			}
		}

		return $kept;

	}

	/**
	 * One rule field by key - and by answer, for a field declared once per answer.
	 *
	 * @param string $key
	 * @param int|null $answerId
	 * @return ConfigboxQuestionField|null null when the type does not declare it for rules
	 */
	public function findRuleField($key, $answerId = null) {
		if (!isset($this->fieldsMemo['rule'])) {
			$this->fieldsMemo['rule'] = $this->getRuleFields();
		}
		return self::findFieldIn($this->fieldsMemo['rule'], $key, $answerId);
	}

	/**
	 * One calc field by key - and by answer, for a field declared once per answer.
	 *
	 * @param string $key
	 * @param int|null $answerId
	 * @return ConfigboxQuestionField|null null when the type does not declare it for formulas
	 */
	public function findCalcField($key, $answerId = null) {
		if (!isset($this->fieldsMemo['calc'])) {
			$this->fieldsMemo['calc'] = $this->getCalcFields();
		}
		return self::findFieldIn($this->fieldsMemo['calc'], $key, $answerId);
	}

	/**
	 * @param ConfigboxQuestionField[] $fields
	 * @param string $key
	 * @param int|null $answerId
	 * @return ConfigboxQuestionField|null
	 */
	protected static function findFieldIn(array $fields, $key, $answerId) {

		foreach ($fields as $field) {
			if ($field->key === (string) $key && ($answerId === null || (int) $field->answerId === (int) $answerId)) {
				return $field;
			}
		}

		return null;

	}

	/**
	 * The current value of a declared field, read from the GIVEN selection - not from the live
	 * configuration, so the rules engine can evaluate simulated selections (previewSelection asks
	 * "what would happen").
	 *
	 * The base implementation reads the base fields: `selected` through getComparableValue(),
	 * the prices and the weight through ConfigboxPrices, `selectedAnswer.<column>` off the answer
	 * the selection names (or off $answerId when the caller names one - a formula's "regarding
	 * answer", or a per-answer field), any other key off the question record. A type with its own
	 * fields overrides this for its keys and hands the rest to parent.
	 *
	 * NULL MEANS "NOTHING THERE": an unanswered question, an answer without that column, a member
	 * missing from a composite. A condition reads null as "not answered", a term as "use the
	 * fallback". Never turn it into 0 here - a quantity of zero and no quantity are different
	 * things to a rule.
	 *
	 * @param string $key A field key from getRuleFields() or getCalcFields()
	 * @param string|null $selection The stored selection to read (null = unanswered)
	 * @param int|null $answerId The answer the field is about, for `selectedAnswer.*` and per-answer fields
	 * @param string[]|null $selections Every selection of the configuration being evaluated, keyed by
	 *                                  question id - for a field whose value depends on OTHER
	 *                                  questions: the prices and the weight (a calculation reads the
	 *                                  whole set), a recommendation from a calculation. Null means
	 *                                  the live configuration. Hand it down to whatever you call.
	 * @return mixed The value, or null
	 * @see getRuleFields()
	 * @see getCalcFields()
	 */
	public function getFieldValue($key, $selection, $answerId = null, $selections = null) {

		if ($selection === '') {
			$selection = null;
		}

		switch ($key) {

			case 'selected':
				return ($selection === null) ? null : $this->getComparableValue($selection);

			case 'price':
				return ConfigboxPrices::getQuestionPrice($this->id, self::selectionsOrLive($selections), NULL, true);

			case 'priceRecurring':
				return ConfigboxPrices::getQuestionPriceRecurring($this->id, self::selectionsOrLive($selections), NULL, true);

			case 'weight':
				return ConfigboxPrices::getQuestionWeight($this->id, self::selectionsOrLive($selections));

		}

		if (strpos($key, 'selectedAnswer.') === 0) {

			$column = substr($key, strlen('selectedAnswer.'));
			$answerId = ($answerId !== null) ? $answerId : $selection;

			if ($answerId === null || !isset($this->answers[$answerId]) || !isset($this->answers[$answerId]->$column)) {
				return null;
			}

			// The SKU as a number, or nothing: a formula must not see "ST" as 0.
			if ($column === 'sku') {
				$sku = str_replace(',', '.', trim((string) $this->answers[$answerId]->sku));
				return is_numeric($sku) ? $sku : null;
			}

			return $this->answers[$answerId]->$column;

		}

		return (isset($this->$key)) ? $this->$key : null;

	}

	/**
	 * The path reader of the calculation CODE syntax - `QuestionProperty(413.selectedAnswer.price)`
	 * and friends - kept exactly as the encoded calculation helper calls it. It reads the LIVE
	 * configuration's selection. Rules and formula terms do not come through here any more; they
	 * read declared fields via getFieldValue().
	 *
	 * @param string $path Attribute path, dotted for the selected/regarding answer
	 * @param int|null $regardingAnswerId
	 * @param mixed $default Returned for a missing or empty attribute
	 * @return mixed
	 * @see ConfigboxCalculation (encoded)
	 */
	function getField($path, $regardingAnswerId = NULL, $default = NULL) {

		KLog::log('Getting field for question "'.$this->id.'". Path is "'.$path.'"');

		if ($default === NULL) {
			$default = 0;
		}

		if (strstr($path,'.')) {
			$attributePath = explode('.',$path);
			$obj = $this;

			foreach ($attributePath as $attributeCrumb) {

				if (strtolower($attributeCrumb) == 'regardinganswer' && $regardingAnswerId) {
					unset($obj); // Unset to avoid overwriting question or answer data
					$obj = $this->answers[$regardingAnswerId];
					continue;
				}

				if (strtolower($attributeCrumb) == 'selectedanswer') {

					$selection = ConfigboxConfiguration::getInstance()->getSelection($this->id);

					if ($selection && isset($this->answers[$selection])) {
						unset($obj); // Unset to avoid overwriting question or answer data
						$obj = $this->answers[$selection];
						continue;
					}

				}

				if (!empty($obj->$attributeCrumb) && (is_string($obj->$attributeCrumb) || $obj->$attributeCrumb != 0)) {
					// Replace the object (if the looping is ongoing, this will be replaced again until we reached the last one).
					$newObj = $obj->$attributeCrumb;
					unset($obj); // Unset to avoid overwriting question or answer data
					$obj = $newObj;
				}
				else {
					KLog::log('Attribute "'.$attributeCrumb.'" not found in question with ID "'.$this->id.'" or the attribute has no value. Attribute path was "'.$path.'". Using "'.$default.'" as fallback value.', 'debug');
					unset($obj); // Unset to avoid overwriting question or answer data
					$obj = $default;
					break;
				}
			}
			return $obj;
		}
		else {

			if (strtolower($path) == 'entry') {
				$entry = ConfigboxConfiguration::getInstance()->getSelection($this->id);
				return $entry;
			}

			if (isset($this->$path)) $value = $this->$path;
			else $value = $default;

			return $value;
		}

	}

	/**
	 * @deprecated Use ConfigboxConfiguration::getSelection($questionId) instead
	 * @return int|null|string
	 */
	function getRawValue() {
		$configuration = ConfigboxConfiguration::getInstance();
		$rawValue = $configuration->getSelection($this->id);
		return $rawValue;
	}

}