<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Projections for the runtime (customer-side) API — the configurator and the cart.
 *
 * WHAT THIS IS FOR
 * ----------------
 * A client that is not a browser — an AI assistant, a headless storefront, a mobile app — has to be
 * able to answer four questions without parsing a rendered page:
 *
 *   1. What am I configuring?              getStructure()
 *   2. Where do I stand right now?         getConfiguration()
 *   3. What still needs answering?         getOpenQuestions()
 *   4. What happened when I chose?         projectSelectionResult()
 *
 * ...and then reach the cart and change it. Everything below exists to answer exactly those.
 *
 * WHY A HELPER AND NOT CONTROLLER CODE
 * ------------------------------------
 * Same reason ConfigboxMcpHelper is a helper: the controller tasks are the HTTP face of this, but
 * the MCP server (and the CLI, and any in-process caller) needs the same projections without a
 * request. Nothing here reads KRequest or emits anything — callers pass ids in and get arrays back.
 *
 * SINGLE-LANGUAGE, RESOLVED STRINGS
 * ---------------------------------
 * This is the RUNTIME surface, so every translatable string is already resolved to one language —
 * the request's, via KText. That is deliberately NOT what ConfigboxApiRecord does for the authoring
 * surface, where a record carries every translation nested under its field. A configurator client
 * wants "Colour", not {"en-GB": "Colour", "de-DE": "Farbe"}: it is showing the customer one
 * language, and loading every translation of every answer of every question would cost real
 * queries for data nobody reads. Callers pick the language with the `language` parameter.
 *
 * THE AMBIENT-STATE TRAP
 * ----------------------
 * Rules are evaluated against "the current configuration", and the core reaches for it with
 * ConfigboxConfiguration::getInstance() taking NO argument — which resolves through the cart
 * position model's currently-set id (see ConfigboxQuestion::applies() -> ConfigboxRulesHelper, and
 * ConfigboxQuestion::getField()). So a question's applies() silently answers for whatever position
 * happens to be set, not for the one you passed in. Everything here goes through bindPosition()
 * first, and every public method that takes a $positionId calls it. Do the same in new code.
 *
 * MONEY
 * -----
 * Money is {net, gross, tax, currency, formatted} with the amounts as DECIMAL STRINGS. Strings
 * because a JSON number is a double, and a double cannot hold 0.1 — an assistant that adds up
 * line items in floats produces totals that are a cent off and cannot say why. The `formatted`
 * member is display sugar in the store's locale; never parse it.
 *
 * @see ConfigboxApiResponse   the envelope these projections travel in
 * @see ConfigboxApiRecord     the authoring-side projection, with translations nested
 * @see docs/technical/com_configbox_api_contract.md §7
 */
class ConfigboxConfiguratorApiHelper {

	/**
	 * Applies a caller-supplied language for the rest of the request.
	 *
	 * The runtime surface resolves translations eagerly, so the language has to be decided before
	 * anything is projected. Matches what makeSelection already does with its `languageTag`.
	 *
	 * @param string $languageTag  BCP 47 tag, or '' to leave the platform's language alone
	 * @return bool  false when the tag is not an active language on this store (caller answers 400)
	 */
	public static function applyLanguage($languageTag) {

		if ($languageTag === '' || $languageTag === null) {
			return true;
		}

		if (!in_array($languageTag, KenedoLanguageHelper::getActiveLanguageTags(), true)) {
			return false;
		}

		KText::setLanguage($languageTag);

		return true;

	}

	/**
	 * Points the cart position model — and with it every ambient ConfigboxConfiguration lookup — at
	 * one position, and hands back that position's row.
	 *
	 * ALWAYS call this before reading anything configuration-dependent. See the class comment.
	 *
	 * @param int $positionId
	 * @return object|null  the cart position row, or null if there is no such position
	 */
	public static function bindPosition($positionId) {

		$positionId = (int) $positionId;

		if (!$positionId) {
			return null;
		}

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		// setId() clears the model's memoized position, which is what makes reading a second
		// position in one request safe — getPosition() memoizes on $this->position, not per id.
		// The `false` keeps this out of the session: a read must not move the customer's
		// "position I am working on" pointer.
		$positionModel->setId($positionId, false);

		return $positionModel->getPosition($positionId);

	}

	/**
	 * Whether a selection is one this question can actually hold.
	 *
	 * Only answers the answer-taking question types (radiobuttons, dropdown, images, checkbox): for
	 * those the selection has to BE one of the question's own published answer ids. Free-value types
	 * (textbox, slider, calendar, upload, …) are not judged here — their validation is the engine's
	 * isValidValue(), which knows about min/max, input restrictions and file rules.
	 *
	 * WHY THIS EXISTS. The engine's isValidValue() checks bounds and upload rules but never checks
	 * that a selection is one of the question's answers, so `makeSelection` will happily store the id
	 * of an answer belonging to a DIFFERENT question, or one that does not exist at all — leaving a
	 * cart position holding a selection that renders as the raw number and prices at zero. The
	 * storefront never sends such a value, which is why it has gone unnoticed. Any other client can.
	 *
	 * This guards the API boundary rather than changing isValidValue(), deliberately: the shared
	 * engine path is what the live configurator runs on, and tightening it is a change that deserves
	 * its own pass with the storefront's tests green. Recorded in the contract as a known gap.
	 *
	 * @param ConfigboxQuestion $question
	 * @param string            $selection
	 * @return bool
	 */
	public static function isSelectableValue($question, $selection) {

		// Nothing to check for a question that has no predefined answers — or one whose type
		// declares a composite selection (a quantity map, a multi-pick JSON): its
		// isValidValue() owns answer membership, this guard cannot parse the shape.
		if (!$question->selectionIsAnswerId()) {
			return true;
		}

		// Clearing an answer is always allowed; a checkbox in particular stores '' for "unchecked".
		if ($selection === '' || $selection === null) {
			return true;
		}

		foreach ($question->answers as $answer) {
			if ($answer->published && (string) $answer->id === (string) $selection) {
				return true;
			}
		}

		return false;

	}

	/**
	 * Whether an ANSWER-based selection is currently selectable - the applies/availability axis,
	 * which isSelectableValue() deliberately does not cover.
	 *
	 * The engine does not refuse a non-applying answer: it records the selection and the next rules
	 * pass quietly CLEARS it again (surfacing as autoChanges.cleared). Without this check the
	 * client is told `accepted: true` for a change that evaporated - the same lie
	 * questionBelongsToProduct() exists to prevent, one level further down. Found the hard way: an
	 * AI advisor "selected" a 150 HP answer whose rule needed a different engine type, and reported
	 * success to the customer.
	 *
	 * Free-entry values pass (rules on those are the engine's own refusal territory), clearing
	 * always passes, and an id that matches no answer passes - isSelectableValue() has already
	 * refused those.
	 *
	 * @param ConfigboxQuestion $question
	 * @param string $selection
	 * @return true|array True when selectable now; otherwise ['answerId', 'reason' ('not-applying'|'not-available')]
	 */
	/**
	 * Whether a numeric value is inside the bounds the question currently advertises.
	 *
	 * THE ENGINE DOES NOT CHECK THIS, and the gap is visible from outside: getStructure reports a
	 * question's `constraints.max`, and setSelection then accepted a value above it with
	 * `accepted:true` and stored it. Measured on the cascade fixture - a steel frame puts the
	 * calculated maximum width at 700, and 900 went in and priced. A client told about a bound the
	 * store does not enforce is worse off than one told nothing.
	 *
	 * Only bounds that are IN FORCE count, exactly as projectConstraints() decides: the setting says
	 * whether there is one, and a calculated bound can still come out empty. A non-numeric selection
	 * is left alone - it is the engine's business, and comparing it here would invent a rejection.
	 *
	 * @param ConfigboxQuestion $question
	 * @param string            $selection
	 * @return true|array{bound: string, limit: string} true when acceptable
	 */
	/**
	 * A selection as the API states it: a string, or null when there is none.
	 *
	 * The engine hands these back in whatever type it happens to hold - a selection the CALLER made
	 * comes back as the string it arrived as, while one the ENGINE substituted (a default, a
	 * replace_with_default fallback) comes back as an int. Same field, same endpoint, two types
	 * depending on who last touched it, which a typed client cannot model and a test had to work
	 * around by comparing Number(...) on both sides.
	 *
	 * String wins because that is what the caller sends and what the great majority of responses
	 * already carried; an answer id is an identifier, not arithmetic.
	 *
	 * And it is the PUBLIC form: the question's type decides what of a stored selection a client may
	 * see (ConfigboxQuestion::getPublicSelection) - an upload record goes out without the server path
	 * and the data-folder URL. Every selection an answer carries goes through here with its question.
	 *
	 * @param mixed $selection
	 * @param ConfigboxQuestion|int|null $question The question the selection belongs to (or its id)
	 * @return string|null
	 */
	public static function projectSelection($selection, $question = null) {

		if ($selection === null || $selection === '') {
			return null;
		}

		$selection = (string) $selection;

		if ($question instanceof ConfigboxQuestion) {
			return $question->getPublicSelection($selection);
		}

		if ($question !== null) {
			return ConfigboxQuestion::getPublicSelectionOf((int) $question, $selection);
		}

		return $selection;

	}

	/**
	 * The picture of a configuration, for the runtime API (configuratorpage.getVisualization).
	 *
	 * @param int $positionId
	 * @return array cartPositionId, productId, type, state, imageUrl, modelUrl, productImageUrl, alt
	 */
	public static function getVisualization($positionId) {

		$productId = (int) ConfigboxConfiguration::getInstance((int) $positionId)->getProductId();
		$product = ConfigboxCacheHelper::getProduct($productId);
		$type = !empty($product->visualization_type) ? (string) $product->visualization_type : 'none';

		$picture = array('state' => ConfigboxVisualization::STATE_NONE, 'imageUrl' => '', 'modelUrl' => '');

		if (ConfigboxVisualization::isGenerated($product)) {
			$picture = (array) ConfigboxVisualization::getForPosition($positionId, ConfigboxVisualization::MODE_VISITOR);
		}
		else {
			$merged = ConfigboxStorefrontCatalogHelper::getConfigurationImage($positionId);
			if ($merged) {
				$picture = array('state' => ConfigboxVisualization::STATE_READY, 'imageUrl' => $merged['url'], 'modelUrl' => '');
			}
		}

		$absolute = function($url) { return ((string) $url === '') ? null : ConfigboxStorefrontCatalogHelper::absoluteUrl($url); };

		return array(
			'cartPositionId'  => (int) $positionId,
			'productId'       => $productId,
			'type'            => $type,
			'state'           => $picture['state'],
			'imageUrl'        => $absolute($picture['imageUrl']),
			'modelUrl'        => $absolute($picture['modelUrl']),
			'productImageUrl' => $absolute($product->prod_image_href ?? ''),
			'alt'             => (string) ($product->title ?? ''),
		);
	}

	/**
	 * The legacy makeSelection answer (ConfigboxConfiguratorHelper::getMakeSelectionResponse) with
	 * every selection in it in its public form - see projectSelection(). The configurator's own
	 * makeSelection task and setSelection both read the engine's answer through this.
	 *
	 * The change objects in `configurationChanges` are cloned before their selection is replaced: the
	 * engine may still hold them.
	 *
	 * The `pricing` block (every total, page, question and answer price) leaves only with the prices
	 * this customer may see of the product (pricingForBrowser()): the configurator page hides the
	 * others, and the answer to its own makeSelection call must not carry them either.
	 *
	 * @param array $raw
	 * @return array
	 */
	public static function publicMakeSelectionResponse($raw) {

		if (!is_array($raw)) {
			return $raw;
		}

		if (isset($raw['pricing'])) {

			// The engine prices the session's position
			$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
			$position = $positionModel->getPosition($positionModel->getId());

			$raw['pricing'] = self::pricingForBrowser($raw['pricing'], $position ? $position->prod_id : 0);

			if ($raw['pricing'] === null) {
				unset($raw['pricing']);
			}
		}

		foreach (array('requestedChange', 'originalValue') as $key) {
			if (isset($raw[$key]) && is_array($raw[$key]) && isset($raw[$key]['selection'], $raw[$key]['questionId'])) {
				$raw[$key]['selection'] = ConfigboxQuestion::getPublicSelectionOf((int) $raw[$key]['questionId'], $raw[$key]['selection']);
			}
		}

		foreach (array('add', 'remove') as $kind) {

			if (empty($raw['configurationChanges'][$kind]) || !is_array($raw['configurationChanges'][$kind])) {
				continue;
			}

			foreach ($raw['configurationChanges'][$kind] as $questionId => $change) {
				$raw['configurationChanges'][$kind][$questionId] = self::publicChange($questionId, $change);
			}

		}

		if (!empty($raw['inconsistencies']) && is_array($raw['inconsistencies'])) {
			foreach ($raw['inconsistencies'] as $index => $inconsistency) {
				$questionId = is_object($inconsistency) && isset($inconsistency->questionId) ? $inconsistency->questionId : $index;
				$raw['inconsistencies'][$index] = self::publicChange($questionId, $inconsistency);
			}
		}

		return $raw;

	}

	/**
	 * One engine change object (auto-selection, inconsistency) with its selection - and its
	 * replacement's - in public form, as a copy.
	 *
	 * @param int $questionId
	 * @param mixed $change
	 * @return mixed
	 */
	protected static function publicChange($questionId, $change) {

		if (!is_object($change)) {
			return $change;
		}

		$change = clone $change;

		// `replacedValue` (a ConfigboxSelectionChange) is the selection it replaces
		foreach (array('selection', 'replacedValue') as $property) {
			if (isset($change->$property) && is_string($change->$property)) {
				$change->$property = (string) ConfigboxQuestion::getPublicSelectionOf((int) $questionId, $change->$property);
			}
		}

		if (isset($change->replacement) && is_object($change->replacement)) {
			$change->replacement = self::publicChange($questionId, $change->replacement);
		}

		return $change;

	}

	public static function valueIsWithinBounds($question, $selection) {

		if ($selection === '' || $selection === null || !is_numeric($selection)) {
			return true;
		}

		$value = (float) $selection;

		if ((string) $question->set_min_value !== '') {
			$min = $question->getMinimumValue();

			if ($min !== null && $min !== '' && is_numeric($min) && $value < (float) $min) {
				return array('bound' => 'min', 'limit' => (string) $min);
			}
		}

		if ((string) $question->set_max_value !== '') {
			$max = $question->getMaximumValue();

			if ($max !== null && $max !== '' && is_numeric($max) && $value > (float) $max) {
				return array('bound' => 'max', 'limit' => (string) $max);
			}
		}

		return true;

	}

	/**
	 * Whether a typed value is a number where the question asks for one.
	 *
	 * Only the text types with `input_restriction` integer or decimal are judged; an empty value
	 * (clearing) always passes. A decimal may be written with a point or a comma, as the storefront's
	 * input takes both.
	 *
	 * @param ConfigboxQuestion $question
	 * @param string            $selection
	 * @return bool
	 */
	public static function valueMatchesInputRestriction($question, $selection) {

		if ($selection === '' || $selection === null) {
			return true;
		}

		if (!in_array((string) $question->getType(), array('textbox', 'textarea'), true)) {
			return true;
		}

		$restriction = (string) $question->input_restriction;

		if ($restriction === 'integer') {
			return (bool) preg_match('/^\s*-?\d+\s*$/', (string) $selection);
		}

		if ($restriction === 'decimal') {
			return (bool) preg_match('/^\s*-?\d+([.,]\d+)?\s*$/', (string) $selection);
		}

		return true;

	}

	public static function isCurrentlySelectableAnswer($question, $selection) {

		// Same gate as isSelectableValue(): composite-selection types own their semantics.
		if (!$question->selectionIsAnswerId()) {
			return true;
		}

		if ($selection === '' || $selection === null) {
			return true;
		}

		foreach ($question->answers as $answer) {

			if ((string) $answer->id !== (string) $selection) {
				continue;
			}

			if (!$answer->applies()) {
				return array('answerId' => (int) $answer->id, 'reason' => 'not-applying');
			}

			// Same availability semantics as projectAnswer(): `available == 0` merely annotates
			// unless disable_non_available turns it into a real block.
			if (empty($answer->available) && !empty($answer->disable_non_available)) {
				return array('answerId' => (int) $answer->id, 'reason' => 'not-available');
			}

			return true;

		}

		return true;

	}

	/**
	 * Whether a question is part of a given product's configurator.
	 *
	 * The gate one level above isSelectableValue(): that one checks the selection against the
	 * question, this checks the question against what is actually being configured. Both are needed,
	 * and neither substitutes for the other — pass a question from a DIFFERENT product together with
	 * one of that question's own real answer ids and isSelectableValue() is perfectly happy.
	 *
	 * Without this, setSelection answers 200 `accepted:true` for a change it did not make: the engine
	 * records the selection, but ConfigboxConfiguration filters selections to the product's own
	 * questions when it loads, so the value evaporates. The client is told the configuration changed
	 * and it did not — worse than an error, because nothing looks wrong.
	 *
	 * @param int $questionId
	 * @param int $productId
	 * @return bool
	 */
	public static function questionBelongsToProduct($questionId, $productId) {


		if (ConfigboxAssignmentsHelper::getProductIdForQuestion($questionId) === null) {
			return false;
		}

		return (ConfigboxAssignmentsHelper::getProductIdForQuestion($questionId) === (int) $productId);

	}

	/**
	 * Ownership gate for every runtime task that names a position.
	 *
	 * A cart position is reachable by id alone, so without this any customer could read (or change)
	 * another customer's configuration by guessing a number. Returns the position only when the
	 * session's user owns it.
	 *
	 * @param int $positionId
	 * @return object|null
	 */
	public static function getOwnedPosition($positionId) {

		$positionId = (int) $positionId;

		if (!$positionId) {
			return null;
		}

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		if ($positionModel->userOwnsPosition($positionId) == false) {
			return null;
		}

		return self::bindPosition($positionId);

	}

	// -------------------------------------------------------------------------------------------
	// Money
	// -------------------------------------------------------------------------------------------

	/**
	 * @return array{code:string, symbol:string}
	 */
	public static function getCurrencyInfo() {

		$currency = ConfigboxCurrencyHelper::getCurrency();

		return array(
			'code'   => ($currency && !empty($currency->code)) ? (string) $currency->code : '',
			'symbol' => ($currency && !empty($currency->symbol)) ? (string) $currency->symbol : '',
		);

	}

	/** Per-request memo for productPriceVisibility(), keyed by product id. */
	protected static $productPriceVisibility = array();

	/**
	 * A product's own price switches — the SECOND gate on price data, next to the customer group's
	 * ConfigboxPermissionHelper::canSeePricing().
	 *
	 * The two are orthogonal and both must be satisfied for a price to appear: the group setting says
	 * "this customer never sees prices", the product setting says "this product is not sold at a
	 * price we print". Until now only the group one reached the runtime API — the four
	 * `pm_*_show_prices` / `pm_*_show_questionprices` flags were read exclusively by
	 * views/blockpricing, so a product configured to hide its prices still shipped full `price`
	 * objects to every headless client, to the MCP tools and to the chat advisor. That is the gap
	 * this closes.
	 *
	 * Resolution FAILS CLOSED: an unresolvable product hides prices rather than showing them. A
	 * price shown to someone who should not see it cannot be taken back; a price withheld in error
	 * is a visible, reportable bug.
	 *
	 * Regular vs recurring: the storefront renders them as two separate blocks with their own
	 * switches, and projectPricing() likewise emits `recurring` as its own key, so they are gated
	 * separately here rather than collapsed into one answer.
	 *
	 * "Show Prices" comes before "Show question prices": what an answer adds is a price as well, so a
	 * product that hides its prices hides those too, whatever their own switch says.
	 *
	 * @param int $productId
	 * @return array{prices:bool, questionPrices:bool, recurring:bool, recurringQuestionPrices:bool, usesRecurring:bool}
	 */
	public static function productPriceVisibility($productId) {

		$productId = (int) $productId;

		if (isset(self::$productPriceVisibility[$productId])) {
			return self::$productPriceVisibility[$productId];
		}

		$closed = array('prices' => false, 'questionPrices' => false, 'recurring' => false, 'recurringQuestionPrices' => false, 'usesRecurring' => false);

		if (!$productId) {
			return self::$productPriceVisibility[$productId] = $closed;
		}

		// Deliberately ConfigboxCacheHelper::getProduct() and not a raw record read. These flags are
		// THREE-state in the database - 1 yes, 0 no, 2 "use the default from settings" (and 2 is the
		// default) - and getProduct() runs augmentProduct(), which resolves a 2 to the store-level
		// CONFIGBOX_PM_* constant. So the values read below are already 1 or 0, and a plain truth test
		// is right. Reading the row directly would see the literal 2 and treat "use the default" as
		// "yes", which silently ignores a shop that switched prices off globally.
		$product = ConfigboxCacheHelper::getProduct($productId);

		if (!$product) {
			return self::$productPriceVisibility[$productId] = $closed;
		}

		// The recurring block is only rendered for products that use recurring pricing at all, so a
		// product with the flag on but the feature off must not start emitting a recurring price.
		$usesRecurring = !empty($product->use_recurring_pricing);

		$prices = !empty($product->pm_regular_show_prices);
		$recurring = $usesRecurring && !empty($product->pm_recurring_show_prices);

		return self::$productPriceVisibility[$productId] = array(
			'prices'                  => $prices,
			'questionPrices'          => $prices && !empty($product->pm_regular_show_questionprices),
			'recurring'               => $recurring,
			'recurringQuestionPrices' => $recurring && !empty($product->pm_recurring_show_questionprices),
			'usesRecurring'           => $usesRecurring,
		);

	}

	/**
	 * Both gates at once for a product's own prices (base price, per-item and total). Public: the
	 * storefront's product list and product page print a product's price only when this says so.
	 *
	 * @param int $productId
	 * @return bool
	 */
	public static function mayShowPrices($productId) {
		$visibility = self::productPriceVisibility($productId);
		return self::canSeePricing() && $visibility['prices'];
	}

	/**
	 * Both gates at once for a product's recurring price (false for a product without recurring
	 * pricing).
	 *
	 * @param int $productId
	 * @return bool
	 */
	public static function mayShowRecurringPrices($productId) {
		$visibility = self::productPriceVisibility($productId);
		return self::canSeePricing() && $visibility['recurring'];
	}

	/**
	 * Which of a product's prices THIS customer may see - both gates at once, what the storefront's pages
	 * and the data behind them (withoutHiddenPrices()) go by.
	 *
	 * The recurring prices of a product without recurring pricing follow its regular ones: they are 0 as a
	 * rule, and no switch of their own applies to them.
	 *
	 * @param int $productId
	 * @return array{regular:bool, recurring:bool, questions:bool, questionsRecurring:bool}
	 */
	public static function getShownPrices($productId) {

		$visibility = self::productPriceVisibility($productId);
		$open = self::canSeePricing();

		return array(
			'regular'            => $open && $visibility['prices'],
			'recurring'          => $open && $visibility[$visibility['usesRecurring'] ? 'recurring' : 'prices'],
			'questions'          => $open && $visibility['questionPrices'],
			'questionsRecurring' => $open && $visibility[$visibility['usesRecurring'] ? 'recurringQuestionPrices' : 'questionPrices'],
		);
	}

	/**
	 * Whether a cart may show a total: every line may show its price. A total spans products, so one
	 * line that hides its price hides the total - which would otherwise publish that very price. An
	 * empty cart has nothing to hide.
	 *
	 * @param object $cartDetails ConfigboxModelCart::getCartDetails()
	 * @param string $kind 'regular' or 'recurring'
	 * @return bool
	 */
	public static function mayShowCartTotal($cartDetails, $kind = 'regular') {

		if (self::canSeePricing() == false) {
			return false;
		}

		foreach ((!empty($cartDetails->positions) ? $cartDetails->positions : array()) as $position) {
			if (self::getShownPrices($position->prod_id)[$kind] == false) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether the customer's account shows the prices of one of their order records. A cart that is saved,
	 * in checkout or waiting for its quotation follows the same rule as the cart page: no price the store
	 * hides. From the quotation on the store named the price itself, and an order keeps the price it was
	 * placed at - those show.
	 *
	 * @param object $orderRecord ConfigboxModelOrderrecord::getOrderRecord()
	 * @return bool
	 */
	public static function mayShowRecordPrices($orderRecord) {

		// Not ordered, in checkout, saved, quotation requested (ObserverOrders::onConfigBoxGetStatusCodes())
		if (in_array((int) $orderRecord->status, array(0, 1, 8, 14), true) == false) {
			return true;
		}

		$productIds = array();
		foreach ($orderRecord->positions as $position) {
			$productIds[] = (int) $position->product_id;
		}

		// The owner's customer group counts too: a mail to them is sent on a request of the store's staff as well
		return self::canSeePricing()
			&& (empty($orderRecord->user_id) || ConfigboxPermissionHelper::canSeePricing((int) $orderRecord->user_id))
			&& ConfigboxCommerce2DirectOrder::productsHidePrices($productIds) == false;
	}

	/** @var bool[] Memo of pricesAreOnRequest(), by ConfigBox user id */
	protected static $pricesOnRequest = array();

	/**
	 * Whether THIS customer gets figures at all - THE gate of everything that leaves through an API,
	 * a tool or an assistant's briefing: products, answers, configurations, carts. The storefront's
	 * own pages read it too (product list, product page, configurator, cart, mini cart), so a page
	 * never shows a figure the API would withhold. Where it is closed by pricesAreOnRequest(), those
	 * pages say so (showsPricesOnRequestNote()).
	 *
	 * Two things close it. The customer group may not see prices (enable_see_pricing). Or prices are
	 * given in a quote: the store - or the sales partner the customer works for - prices quotes
	 * with "Manual pricing" (quote pricing mode on_request) rather than "Automatic pricing". Such
	 * a customer is told a figure by a person, in a quote; an assistant or an API client quoting the
	 * calculation's figure before that would say what the store decided not to say yet.
	 *
	 * @return bool
	 */
	public static function canSeePricing() {
		return ConfigboxPermissionHelper::canSeePricing() && !self::pricesAreOnRequest();
	}

	/**
	 * @return bool Whether this customer's prices are given in a quote (quote pricing mode on_request,
	 *              the customer's sales partner's, else their customer group's, else the store's). False where the store takes
	 *              no quotes at all.
	 */
	public static function pricesAreOnRequest() {

		try {

			$cbUserId = (int) ConfigboxUserHelper::getUserId();

			if (isset(self::$pricesOnRequest[$cbUserId])) {
				return self::$pricesOnRequest[$cbUserId];
			}

			if (ConfigboxCommerce2Settings::isEnabled() == false) {
				return self::$pricesOnRequest[$cbUserId] = false;
			}

			$partyId = $cbUserId ? (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId, false) : 0;
			$partner = $partyId ? ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId) : null;

			// The partner's own mode, else the customer group's, else the store's - the rule quotes are raised
			// by. The group's price gate is not part of it here: a group that may not see prices gets no note
			// either.
			$mode = Commerce2QuoteService::pickPricingMode(true, $partner, ConfigboxUserHelper::getGroupData(ConfigboxUserHelper::getGroupId()));

			return self::$pricesOnRequest[$cbUserId] = ($mode === 'on_request');

		}
		catch (Throwable $e) {
			// A store without the quote tables prices nothing on request.
			return false;
		}
	}

	/** Forgets what pricesAreOnRequest() found - after the setting changed within one request. */
	public static function forgetPricingMode() {
		self::$pricesOnRequest = array();
	}

	/**
	 * Whether the storefront writes "Prices on request" where a price would stand. Only for a customer
	 * whose prices come with a quote (pricesAreOnRequest()) and whose customer group may see prices
	 * at all - a group that may not see prices gets nothing in their place, as it always did.
	 *
	 * @return bool
	 */
	public static function showsPricesOnRequestNote() {
		return ConfigboxPermissionHelper::canSeePricing() && self::pricesAreOnRequest();
	}

	/**
	 * Whether THIS customer may turn a cart into an order directly (classic checkout, the Commerce 2
	 * checkout, an order raised for a customer). Not when prices are on request: there is no price to
	 * order at until the store released it in a quote - the customer requests a quote instead, and
	 * accepts it once it has prices. The same rule the storefront tools apply to cbx_shop_place_order.
	 *
	 * @return bool
	 */
	public static function mayOrderWithoutQuote() {
		return self::pricesAreOnRequest() == false;
	}

	/**
	 * A copy of a product's data for the browser without the prices the customer may not see
	 * (getShownPrices()). Hiding the figures in the markup is not enough when the page source or an
	 * answer to the page's script still carries them.
	 *
	 * @param mixed $data      The product's record, or - with $ofQuestions - its questions or answers
	 * @param int   $productId
	 * @param bool  $ofQuestions What the questions and answers add, rather than the product's own prices
	 * @return mixed
	 */
	public static function withoutHiddenPrices($data, $productId, $ofQuestions = false) {

		$shown = self::getShownPrices($productId);
		$regular = $shown[$ofQuestions ? 'questions' : 'regular'];
		$recurring = $shown[$ofQuestions ? 'questionsRecurring' : 'recurring'];

		if ($regular && $recurring) {
			return $data;
		}

		return self::withoutPriceData($data, $regular ? 'recurring' : ($recurring ? 'regular' : 'all'));
	}

	/**
	 * ConfigboxModelCartposition::getPricing() for the browser: without the prices the customer may not
	 * see of the product. The parts stay where the page's script expects them, only the figures go.
	 *
	 * @param array $pricing
	 * @param int   $productId
	 * @return array|null null when the customer sees no total of the product, neither regular nor recurring
	 */
	public static function pricingForBrowser($pricing, $productId) {

		$shown = self::getShownPrices($productId);

		if ($shown['regular'] == false && $shown['recurring'] == false) {
			return null;
		}

		// A page's subtotal is what its questions add - the price itself where only one of them has one
		foreach (array('questions', 'answers', 'pages') as $key) {
			if (isset($pricing[$key])) {
				$pricing[$key] = self::withoutHiddenPrices($pricing[$key], $productId, true);
			}
		}

		if (isset($pricing['tree']['pages'])) {
			$pricing['tree']['pages'] = self::withoutHiddenPrices($pricing['tree']['pages'], $productId, true);
		}

		// The tax amounts are those of the regular prices
		if ($shown['regular'] == false) {
			$pricing['taxes'] = array();
			$pricing['taxesFormatted'] = array();
		}

		return self::withoutHiddenPrices($pricing, $productId);
	}

	/**
	 * A copy of data without a single price in it, or without the regular or the recurring ones.
	 *
	 * Drops every key that names a price (`price`, `priceNet`, `wasPrice`, `basePriceGross`,
	 * `price_overrides`, ...) at any depth. Kept: the `pm_*` display switches and the price labels,
	 * which are no figures. Objects are copied, never changed - the records come from caches.
	 *
	 * @param mixed  $value
	 * @param string $kind 'all', 'regular' or 'recurring'
	 * @return mixed
	 */
	public static function withoutPriceData($value, $kind = 'all') {

		// In the form it would be sent in (ConfigboxAnswerPresentation writes the record's own keys)
		if ($value instanceof JsonSerializable) {
			$value = $value->jsonSerialize();
		}

		if (is_object($value)) {
			$copy = new stdClass();
			foreach (get_object_vars($value) as $key => $child) {
				if (self::namesAPrice($key, $kind) == false) {
					$copy->$key = self::withoutPriceData($child, $kind);
				}
			}
			return $copy;
		}

		if (is_array($value)) {
			$copy = array();
			foreach ($value as $key => $child) {
				if (is_int($key) || self::namesAPrice($key, $kind) == false) {
					$copy[$key] = self::withoutPriceData($child, $kind);
				}
			}
			return $copy;
		}

		return $value;
	}

	/**
	 * @param string $key
	 * @param string $kind 'all', 'regular' or 'recurring'
	 * @return bool Whether a data key carries a price of that kind (see withoutPriceData()).
	 */
	protected static function namesAPrice($key, $kind) {

		$key = (string) $key;

		if (stripos($key, 'price') === false) {
			return false;
		}

		if (strpos($key, 'pm_') === 0 || stripos($key, 'priceLabel') === 0) {
			return false;
		}

		return ($kind === 'all' || ($kind === 'recurring') === (stripos($key, 'recurring') !== false));
	}

	/**
	 * Both gates at once for per-question / per-answer prices, which the product governs with its
	 * own switch. Public (like productPriceVisibility) because the chat advisor's pricing digest
	 * must fail closed on exactly the same two gates as the per-question prices it explains.
	 * own `show_questionprices` switch — a shop can show a total while hiding what each option adds.
	 *
	 * @param int $productId
	 * @return bool
	 */
	public static function mayShowQuestionPrices($productId) {
		$visibility = self::productPriceVisibility($productId);
		return self::canSeePricing() && $visibility['questionPrices'];
	}

	/**
	 * The product id an answer belongs to, via the canonical assignment lookup (answer → question →
	 * product). Both hops are cached, so this stays cheap inside the per-answer projection loop.
	 *
	 * @param object $answer
	 * @return int 0 when it cannot be resolved — callers must treat that as "hide".
	 */
	protected static function productIdForAnswer($answer) {

		$questionId = isset($answer->question_id) ? (int) $answer->question_id : 0;

		if (!$questionId) {
			return 0;
		}

		return (int) ConfigboxAssignmentsHelper::getProductIdForQuestion($questionId);

	}

	/**
	 * The money shape. Amounts are decimal strings — see the class comment on why.
	 *
	 * @param float|null $net
	 * @param float|null $gross
	 * @return array{net:?string, gross:?string, tax:?string, currency:string, formatted:?string}
	 */
	public static function money($net, $gross) {

		$currency = self::getCurrencyInfo();

		$hasNet = ($net !== null && $net !== '');
		$hasGross = ($gross !== null && $gross !== '');

		// `formatted` is the figure the store shows this customer, so a client can echo one string
		// without knowing the mode: net for a customer group in B2B mode, gross for B2C - and gross for
		// B2B too when the store shows gross prices to B2B customers (ConfigboxPrices::showNetPrices(),
		// the same rule the storefront follows). Guests get their default group's mode. When only one
		// of the two amounts exists, that one.
		$preferNet = ConfigboxPrices::showNetPrices();
		if ($preferNet) {
			$display = $hasNet ? $net : ($hasGross ? $gross : null);
		}
		else {
			$display = $hasGross ? $gross : ($hasNet ? $net : null);
		}

		return array(
			'net'       => $hasNet ? self::decimal($net) : null,
			'gross'     => $hasGross ? self::decimal($gross) : null,
			'tax'       => ($hasNet && $hasGross) ? self::decimal($gross - $net) : null,
			'currency'  => $currency['code'],
			'formatted' => ($display === null) ? null : ConfigboxCurrencyHelper::getFormatted($display),
		);

	}

	/**
	 * @param float|int|string $value
	 * @param int $decimals
	 * @return string
	 */
	public static function decimal($value, $decimals = 2) {
		return number_format((float) $value, $decimals, '.', '');
	}

	/**
	 * A tax rate as the API gives it: two decimals, more where the rate has them - "19.00", but Québec's QST "9.975"
	 * and GST + QST "14.975", never a rounded 14.98 (the rate charged has three decimals).
	 *
	 * @param float|string $value percent
	 * @return string
	 */
	public static function rateDecimal($value) {
		$text = number_format(round((float) $value, 4), 4, '.', '');
		return preg_replace('/(\.\d\d\d*?)0+$/', '$1', $text);
	}

	// -------------------------------------------------------------------------------------------
	// Structure — what is there to configure
	// -------------------------------------------------------------------------------------------

	/**
	 * The whole configurable shape of a product: its pages, their questions, their answers.
	 *
	 * Static in the sense that it does not depend on a configuration — no `applies`, no current
	 * selection. That is what makes it cacheable by a client and cheap to fetch once at the start
	 * of a conversation. Pass a $positionId only when you want the same tree with live state
	 * folded in (getConfiguration() is usually the better call for that).
	 *
	 * @param int      $productId
	 * @param int|null $positionId  optional, to include per-question live state
	 * @return array
	 * @throws Exception if the product does not exist
	 */
	public static function getStructure($productId, $positionId = null) {

		$productId = (int) $productId;

		$productModel = KenedoModel::getModel('ConfigboxModelProduct');
		$product = $productModel->getProduct($productId);

		if (!$product) {
			throw new Exception('Product ' . $productId . ' does not exist.', 404);
		}

		$configuration = null;
		if ($positionId) {
			self::bindPosition($positionId);
			$configuration = ConfigboxConfiguration::getInstance((int) $positionId);
		}

		$pageModel = KenedoModel::getModel('ConfigboxModelConfiguratorpage');
		$pages = $pageModel->getPages($productId);


		$pagesOut = array();

		foreach ($pages as $page) {

			$questionIds = ConfigboxAssignmentsHelper::getPageQuestionIds($page->id);

			$questionsOut = array();

			foreach ($questionIds as $questionId) {

				$question = ConfigboxQuestion::getQuestion($questionId);

				if (!$question->published) {
					unset($question);
					continue;
				}

				$questionsOut[] = self::projectQuestion($question, $configuration);

				unset($question);

			}

			$pagesOut[] = array(
				'id'        => (int) $page->id,
				'title'     => (string) $page->title,
				'ordering'  => (int) $page->ordering,
				'questions' => $questionsOut,
			);

		}

		$projected = self::projectProduct($product);

		// An unpublished product is answered, and says so. A draft the builder sees as published is not published.
		$projected['isPublished'] = (!empty($product->published) && !ConfigboxDraftVisibility::isDraft('product', $productId));

		return array(
			'product' => $projected,
			'pages'   => $pagesOut,
		);

	}

	/**
	 * The product as a runtime client reads it.
	 *
	 * PRICES. `basePrice` is the product's own price, before any answer. Many configurable products
	 * have none: every figure comes from the answers and calculations, and the base price is 0. A
	 * client - an AI assistant above all - reads "0.00" as "free", so such a product says what is
	 * true instead: `priceDependsOnConfiguration` true, `basePrice` with no figure (net and gross
	 * null), and `fromPrice`, the price of the configuration a customer starts with (the product's
	 * preset answers, through the engine), when that configuration has a price. All three sit behind
	 * the same gate as `basePrice`, so a customer who may not see prices sees none of them.
	 *
	 * @param object $product  as returned by ConfigboxModelProduct::getProduct()
	 * @return array
	 */
	public static function projectProduct($product) {

		$out = array(
			'id'             => (int) $product->id,
			'title'          => (string) $product->title,
			'sku'            => isset($product->sku) ? (string) $product->sku : '',
			'isConfigurable' => !empty($product->isConfigurable),
			'firstPageId'    => isset($product->firstPageId) ? (int) $product->firstPageId : 0,
		);

		if (self::mayShowPrices(isset($product->id) ? $product->id : 0)) {

			$baseNet = isset($product->basePriceNet) ? $product->basePriceNet : null;
			$baseGross = isset($product->basePriceGross) ? $product->basePriceGross : null;

			if ($baseNet !== null && isset($product->id)) {
				$host = ConfigboxPrices::getHostProductPrice((int) $product->id);
				$baseNet += $host['net'];
				$baseGross += $host['gross'];
			}

			$dependsOnConfiguration = (!empty($product->isConfigurable) && $baseNet !== null && round((float) $baseNet, 4) == 0);

			$out['priceDependsOnConfiguration'] = $dependsOnConfiguration;

			if ($dependsOnConfiguration) {

				$out['basePrice'] = self::money(null, null);

				$from = self::getFromPrice((int) $product->id);

				if ($from !== null) {
					$out['fromPrice'] = self::money($from['net'], $from['gross']);
				}

			}
			else {
				$out['basePrice'] = self::money($baseNet, $baseGross);
			}

		}

		// What the store wants an AI assistant to know about THIS product - the salesperson's knowledge
		// the questions and rules do not carry. Present only when a store actually wrote something, so
		// a client can treat its presence as meaningful rather than parsing an empty string on every
		// product. It is addressed to the machine, never rendered to a customer.
		if (!empty($product->ai_agent_advice)) {
			$out['aiAdvice'] = (string) $product->ai_agent_advice;
		}

		return $out;

	}

	/** @var bool Set while getStartingConfiguration() runs the engine, so nothing it calls can start it again. */
	protected static $computingStartingConfiguration = false;

	/**
	 * What the configuration a customer starts with costs: the product's preset answers and values,
	 * priced by the engine - the "from" price of a product whose base price is 0.
	 *
	 * It is the STARTING configuration, not a search for the cheapest one: rules make that a search
	 * over every combination, which no listing can afford. Where the preset answers are the cheapest
	 * (the sample data's products are built that way), the two are the same.
	 *
	 * @param int $productId
	 * @return array{net: float, gross: float}|null null when the starting configuration costs nothing
	 *                                             or could not be priced
	 * @see getStartingConfiguration()
	 */
	public static function getFromPrice($productId) {

		$start = self::getStartingConfiguration($productId);

		return ($start === null || $start['net'] === null) ? null : array('net' => $start['net'], 'gross' => $start['gross']);

	}

	/**
	 * Whether the configuration a customer starts with can go into the cart as it is: every required
	 * question that applies has a preset answer. The storefront offers "Buy as shown" next to
	 * "Configure" only for such a product - adding one with a question open sends the customer to the
	 * configurator anyway (controller cart, addProductToCart).
	 *
	 * @param int $productId
	 * @return bool false as well when the starting configuration could not be built
	 * @see getStartingConfiguration()
	 */
	public static function isCompleteAsShown($productId) {

		$start = self::getStartingConfiguration($productId);

		return ($start !== null && $start['complete']);

	}

	/**
	 * The configuration a customer starts with, evaluated once: what it costs and whether it is
	 * complete. Running the engine takes a throwaway cart position (ConfigboxProductVerificationHelper),
	 * so the result is cached per product and currency until the next cache clear - which every product
	 * save does. It is computed as a new visitor sees it: the store's default customer group, no
	 * address.
	 *
	 * @param int $productId
	 * @return array{net: ?float, gross: ?float, complete: bool}|null null when it could not be built
	 */
	protected static function getStartingConfiguration($productId) {

		$productId = (int) $productId;

		if (!$productId || self::$computingStartingConfiguration) {
			return null;
		}

		$currency = self::getCurrencyInfo();
		$cacheKey = 'startingconfiguration.product_'.$productId.'_'.preg_replace('/[^a-z0-9]/i', '', (string) $currency['code']);

		// Durable: one small entry per product, which must outlast APCu emptying itself (ConfigboxCacheHelper::writeToCache())
		$cached = ConfigboxCacheHelper::getFromCache($cacheKey, true);

		if (is_array($cached)) {
			return $cached;
		}

		self::$computingStartingConfiguration = true;

		try {
			$state = ConfigboxProductVerificationHelper::getStartingState($productId);
		}
		catch (Throwable $e) {
			// Not cached: the next request tries again.
			KLog::log('The starting configuration of product '.$productId.' could not be evaluated: '.$e->getMessage(), 'warning');
			return null;
		}
		finally {
			self::$computingStartingConfiguration = false;
		}

		$total = $state['pricing'];
		$net = isset($total['priceNet']) ? round((float) $total['priceNet'], 4) : 0.0;

		$result = array(
			'net'      => ($net > 0) ? $net : null,
			'gross'    => ($net > 0) ? round((float) (isset($total['priceGross']) ? $total['priceGross'] : $net), 4) : null,
			'complete' => (bool) $state['complete'],
		);

		ConfigboxCacheHelper::writeToCache($cacheKey, $result, true);

		return $result;

	}

	/**
	 * One question, projected for a runtime client.
	 *
	 * `selection` is the raw stored value and is what you send back to setSelection(); `outputValue`
	 * is the same thing rendered for a human (an answer's title, a formatted date, an uploaded
	 * file's name). Clients should branch on `selection` and display `outputValue`.
	 *
	 * When $configuration is null the live members (`applies`, `answered`, `selection`,
	 * `outputValue`) are omitted rather than guessed — absent means "not asked", not "false".
	 *
	 * @param ConfigboxQuestion           $question
	 * @param ConfigboxConfiguration|null $configuration
	 * @return array
	 */
	public static function projectQuestion($question, $configuration = null) {

		$out = array(
			'id'             => (int) $question->id,
			'type'           => (string) $question->getType(),
			'title'          => (string) $question->title,
			'description'    => (string) $question->description,
			'pageId'         => (int) $question->page_id,
			'ordering'       => (int) $question->ordering,
			'required'       => !empty($question->required),
			'unit'           => (string) $question->unit,
			'showInOverview' => !empty($question->show_in_overview),
		);

		$constraints = self::projectConstraints($question);
		if (count($constraints)) {
			$out['constraints'] = $constraints;
		}

		// Custom question types with a structured selection (JSON etc.) state their exact
		// value format here — without it, a headless client or the chat advisor's model has
		// to guess the shape and guesses wrong. See ConfigboxQuestion::getSelectionFormatHint().
		$formatHint = $question->getSelectionFormatHint();
		if ($formatHint !== null && trim((string) $formatHint) !== '') {
			$out['selectionFormat'] = (string) $formatHint;
		}

		// A question that only shows something. Emitted only when false: every other one takes a selection.
		if ($question->takesSelection() == false) {
			$out['takesSelection'] = false;
		}

		// The machine-readable companion: a JSON Schema of the stored selection value,
		// with per-property descriptions. See ConfigboxQuestion::getSelectionSchema().
		$selectionSchema = $question->getSelectionSchema();
		if (is_array($selectionSchema) && count($selectionSchema)) {
			$out['selectionSchema'] = $selectionSchema;
		}

		// This question's selection drives the cart line's quantity — a client (or the chat
		// advisor) that wants "3 of these" changes THIS question, not the cart line, and the
		// line follows. See ConfigboxQuestion::providesCartQuantity(). Emitted only when true.
		if ($question->providesCartQuantity()) {
			$out['drivesCartQuantity'] = true;
		}

		// A type whose selectable values are enumerable but not answer records (the stock 'choices'
		// type, custom ones) lists them through ConfigboxQuestion::getChoiceList(); a client that
		// only looked at `answers` would otherwise think it had nothing to pick.
		$choiceList = $question->getChoiceList();
		if (is_array($choiceList) && count($choiceList)) {
			$out['choices'] = array_values(array_map('strval', $choiceList));
		}

		$selection = null;

		if ($configuration !== null) {

			$selection = $configuration->getSelection($question->id);

			$out['applies']     = (bool) $question->applies();
			// What "answered" means is the type's call (isEmptySelection): '' and null for every
			// built-in type, but a custom type may have a different empty representation.
			$out['answered']    = !$question->isEmptySelection($selection);
			$out['selection']   = self::projectSelection($selection, $question);
			$out['outputValue'] = ($selection === null) ? '' : (string) $question->getOutputValue($selection);

			$displayValues = $question->getDisplayValues();
			if (count($displayValues)) {
				$out['displayValues'] = $displayValues;
				$displayUnits = array_intersect_key($question->getDisplayUnits(), $displayValues);
				if (count($displayUnits)) {
					$out['displayUnits'] = $displayUnits;
				}
			}

			$displayText = $question->getDisplayText();
			if ($displayText !== '') {
				$out['displayText'] = $displayText;
			}

		}

		if (count($question->answers)) {

			$answers = array();

			foreach ($question->answers as $answer) {

				if (!$answer->published) {
					continue;
				}

				$answers[] = self::projectAnswer($answer, $selection, ($configuration !== null));

			}

			$out['answers'] = $answers;

		}

		return $out;

	}

	/**
	 * Validation bounds, but only the ones that are actually in force.
	 *
	 * A question's min/max can be static, calculated, or absent; `set_min_value`/`set_max_value` say
	 * which. Emitting a bound that is not set would tell a client to reject values the store accepts.
	 *
	 * @param ConfigboxQuestion $question
	 * @return array
	 */
	protected static function projectConstraints($question) {

		$constraints = array();

		if ((string) $question->input_restriction !== '') {
			$constraints['inputRestriction'] = (string) $question->input_restriction;
		}

		// The setting can say "there is a minimum" and the value still come out null (a calculation
		// that yields nothing, a static bound left empty). Emitting `"min": null` would tell a client
		// there is a bound it cannot read; omitting the key says the truth, which is that there is none.
		if ((string) $question->set_min_value !== '') {
			$min = $question->getMinimumValue();
			if ($min !== null && $min !== '') {
				$constraints['min'] = $min;
			}
		}

		if ((string) $question->set_max_value !== '') {
			$max = $question->getMaximumValue();
			if ($max !== null && $max !== '') {
				$constraints['max'] = $max;
			}
		}

		// A type contributes its own constraint keys through ConfigboxQuestion::getConstraintHints()
		// (the slider's `steps`, the upload's `extensions` and `maxSizeMb`, whatever a custom type
		// has). Type-owned keys must not clobber the core ones, so the merge keeps existing keys.
		$hints = $question->getConstraintHints();
		if (is_array($hints) && count($hints)) {
			$constraints = array_merge($hints, $constraints);
		}

		return $constraints;

	}

	/**
	 * One answer. `id` is what you send as the selection for an answer-taking question.
	 *
	 * @param ConfigboxAnswer $answer
	 * @param string|null     $selection          the question's current selection, to mark this one selected
	 * @param bool            $haveConfiguration  whether rule-dependent members can be computed
	 * @return array
	 */
	public static function projectAnswer($answer, $selection = null, $haveConfiguration = false) {

		$out = array(
			'id'        => (int) $answer->id,
			'title'     => (string) $answer->title,
			'sku'       => (string) $answer->sku,
			'ordering'  => (int) $answer->ordering,
			'isDefault' => !empty($answer->default),
		);

		if ((string) $answer->description !== '') {
			$out['description'] = (string) $answer->description;
		}

		// Availability is a SEPARATE axis from rules, and a client that only reads `applies` will
		// happily pick an answer the storefront renders greyed out. `available == 0` flags an answer
		// as not (yet) obtainable; `disable_non_available` decides whether that merely shows a note
		// or actually blocks it. `selectable` is the answer to "can I send this?", which is the only
		// question a client really has.
		$available = !empty($answer->available);
		$blocked = (!$available && !empty($answer->disable_non_available));

		$out['available'] = $available;

		if (!$available && !empty($answer->availibility_date) && $answer->availibility_date !== '0000-00-00') {
			$out['availableFrom'] = (string) $answer->availibility_date;
		}

		if ($haveConfiguration) {
			$applies = (bool) $answer->applies();
			$out['applies']    = $applies;
			$out['isSelected'] = ((string) $selection === (string) $answer->id);
			$out['selectable'] = ($applies && !$blocked);
		}
		else {
			$out['selectable'] = !$blocked;
		}

		// An answer's price is a QUESTION price - what picking this option adds - so it follows the
		// product's show_questionprices switch, not its show_prices one. A shop that prints a total
		// but not the per-option deltas is a normal setup, and this is the projection that has to
		// respect it.
		if (self::mayShowQuestionPrices(self::productIdForAnswer($answer))) {
			$out['price'] = self::money($answer->getPrice(true), $answer->getPrice(false));
		}

		return $out;

	}

	// -------------------------------------------------------------------------------------------
	// State — where the configuration stands
	// -------------------------------------------------------------------------------------------

	/**
	 * Everything a client needs to decide what to do next with one configuration.
	 *
	 * @param int      $positionId
	 * @param int|null $pageId  optional, to scope `openQuestions` to one page
	 * @param bool     $includeAvailability  fold in `availability` — see getAvailability()
	 * @return array
	 * @throws Exception if the position does not exist
	 */
	public static function getConfiguration($positionId, $pageId = null, $includeAvailability = false) {

		$positionId = (int) $positionId;

		$position = self::bindPosition($positionId);

		if (!$position) {
			throw new Exception('Cart position ' . $positionId . ' does not exist.', 404);
		}

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		$open = self::getOpenQuestions($positionId, $pageId);

		$out = array(
			'cartPositionId' => $positionId,
			'productId'      => (int) $position->prod_id,
			'cartId'         => (int) $position->cart_id,
			'quantity'       => (int) ($position->quantity ? $position->quantity : 1),
			'finished'       => !empty($position->finished),
			'selections'     => self::getSelections($positionId),
			'openQuestions'  => $open,
			'complete'       => (count($open) === 0),
		);

		// Opt-in, because most callers of this call are asking "where do I stand", not "what may I do
		// next", and the answer lists are dead weight to them. Off by default keeps the existing
		// response byte-identical for every client written before this key existed.
		if ($includeAvailability) {
			$out['availability'] = self::getAvailability($positionId, $pageId);
		}

		if (self::mayShowPrices($position->prod_id)) {
			self::bindPosition($positionId);
			$out['price'] = self::projectPricing($positionModel->getPricing($positionId), $position->prod_id);
		}

		return $out;

	}

	/**
	 * The answered questions, in page/ordering order, as an ARRAY of objects.
	 *
	 * Not a {questionId: selection} map, deliberately: a JSON object with numeric-string keys has no
	 * expressible JSON Schema beyond "object", so a map cannot be validated or code-generated from.
	 * Maps stay fine as INPUT (getCalculationResult takes one) — they are a bad shape to return.
	 *
	 * @param int $positionId
	 * @return array[]
	 */
	public static function getSelections($positionId) {

		$positionId = (int) $positionId;

		self::bindPosition($positionId);

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$configuration = ConfigboxConfiguration::getInstance($positionId);

		$questionIds = $configuration->getQuestionIdsWithSelection(false);
		$questionIds = $positionModel->getQuestionIdsSorted($questionIds, $configuration->getProductId());

		// Per-question prices, so the product's show_questionprices switch applies. Resolved once
		// from the configuration's product rather than per question - every question in a position
		// belongs to the same product.
		$showQuestionPrices = self::mayShowQuestionPrices($configuration->getProductId());

		$out = array();

		foreach ($questionIds as $questionId) {

			$question = ConfigboxQuestion::getQuestion($questionId);
			$selection = $configuration->getSelection($questionId);

			// An empty selection lingering in the store is not an answer (a deselected checkbox
			// stores ''; custom types may have their own empty form). The TYPE says what empty
			// means — one rule for every type instead of a per-type branch here.
			if ($question->isEmptySelection($selection)) {
				unset($question);
				continue;
			}

			$entry = array(
				'questionId'    => (int) $questionId,
				'questionTitle' => (string) $question->title,
				'type'          => (string) $question->getType(),
				'pageId'        => (int) $question->page_id,
				'selection'     => self::projectSelection($selection, $question),
				'outputValue'   => (string) $question->getOutputValue($selection),
			);

			if ($showQuestionPrices) {
				$entry['price'] = self::money($question->getPrice(true), $question->getPrice(false));
			}

			$out[] = $entry;

			unset($question);

		}

		return $out;

	}

	/**
	 * The questions that still block finishing the configuration: published, required, currently
	 * applying by rule, and unanswered.
	 *
	 * This is the "what do I still have to ask the customer" list, and the same check that gates
	 * add-to-cart — so a client that empties this list knows the configuration will be accepted.
	 * A question that does not apply (a rule hid it) is not open, which is why this cannot be
	 * computed from the structure alone.
	 *
	 * @param int      $positionId
	 * @param int|null $pageId  optional, to scope to one page
	 * @return array[]
	 */
	public static function getOpenQuestions($positionId, $pageId = null) {

		$positionId = (int) $positionId;

		self::bindPosition($positionId);

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		$missing = $positionModel->getMissingSelections($pageId ? (int) $pageId : null, $positionId);

		$out = array();

		foreach ($missing as $entry) {
			$out[] = array(
				'questionId' => (int) $entry['id'],
				'title'      => (string) $entry['title'],
				'pageId'     => (int) $entry['pageId'],
				'productId'  => (int) $entry['productId'],
				'reason'     => 'REQUIRED_UNANSWERED',
				'message'    => (string) $entry['message'],
			);
		}

		return $out;

	}

	/**
	 * What can still be picked, right now — every applying question with its answers split into the
	 * ones this configuration currently allows and the ones it does not. Ids and titles only.
	 *
	 * WHY THIS EXISTS. Availability is not a property of the catalogue, it is a property of the
	 * configuration so far: answering one question makes answers elsewhere impossible. A client that
	 * wants to stay correct therefore has to re-read availability after every selection — and until
	 * this call there were only two ways to do it, both bad. `getConfiguration()` is cheap but
	 * carries no answers at all, so it cannot say what is still possible; the full structure does
	 * carry them, but it is two orders of magnitude larger (measured on a real product: 9.7 kB
	 * against 100.8 kB) because it repeats every description, price and selection schema that has
	 * not changed. Re-pulling that after each of twenty-one questions is not something a client with
	 * a context window can do, so in practice clients skipped the re-read and picked answers that
	 * had already become impossible.
	 *
	 * So this is the third option: the one axis that actually changes, at a size that makes refreshing
	 * after every selection the obvious thing to do. Questions a rule currently hides are omitted
	 * entirely — they are not askable, so they are not the caller's problem. Questions whose values
	 * are not answer records (a length, a free text) appear with neither list; their `selectionFormat`
	 * from the structure call still governs them, and it does not change as the configuration does.
	 *
	 * `selectable` means exactly what it means in projectAnswer() — the rules let it through AND
	 * availability does not block it — so the two calls can never disagree about a given answer.
	 * Both lists are answer id => title maps; a question with neither key has no answer records.
	 *
	 * @param int      $positionId
	 * @param int|null $pageId  optional, to scope to one page
	 * @return array[]
	 * @throws Exception if the position does not exist
	 */
	public static function getAvailability($positionId, $pageId = null) {

		$positionId = (int) $positionId;

		$position = self::bindPosition($positionId);

		if (!$position) {
			throw new Exception('Cart position ' . $positionId . ' does not exist.', 404);
		}

		$configuration = ConfigboxConfiguration::getInstance($positionId);

		if ($pageId) {
			$questionIds = ConfigboxAssignmentsHelper::getPageQuestionIds((int) $pageId);
		}
		else {
			$questionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($position->prod_id);
		}

		$out = array();

		foreach ($questionIds as $questionId) {

			$question = ConfigboxQuestion::getQuestion($questionId);

			// One that takes no selection has nothing to pick
			if (!$question->published || !$question->takesSelection() || !$question->applies()) {
				unset($question);
				continue;
			}

			$selection = $configuration->getSelection($question->id);

			$entry = array(
				'id'       => (int) $question->id,
				'title'    => (string) $question->title,
				'type'     => (string) $question->getType(),
				'required' => !empty($question->required),
				'answered' => !$question->isEmptySelection($selection),
			);

			// Answer id => title, rather than a list of objects. This call is meant to be repeated
			// after every selection, so its size is the feature: the map form carries the same two
			// facts in well under half the bytes once the transport pretty-prints and re-escapes it,
			// and an id-keyed map is the shape a caller wants anyway - it looks answers up by the id
			// it is about to send.
			$selectable = array();
			$unselectable = array();

			foreach ($question->answers as $answer) {

				if (!$answer->published) {
					continue;
				}

				// The same two axes projectAnswer() weighs, in the same order: a rule may exclude the
				// answer, and stock availability may block it (only when the answer is set to block
				// rather than merely to warn).
				$blocked = (empty($answer->available) && !empty($answer->disable_non_available));

				if ($answer->applies() && !$blocked) {
					$selectable[(string) (int) $answer->id] = (string) $answer->title;
				}
				else {
					$unselectable[(string) (int) $answer->id] = (string) $answer->title;
				}

			}

			// Absent rather than empty: a question with no answer records is a typed one, and an empty
			// `selectable` there would read as "nothing can be picked" instead of "this is not that
			// kind of question". json_encode turns an empty PHP array into [] rather than {}, which
			// would contradict the object shape the non-empty case has - another reason to omit.
			if (count($selectable)) {
				$entry['selectable'] = $selectable;
			}

			if (count($unselectable)) {
				$entry['unselectable'] = $unselectable;
			}

			$out[] = $entry;

			unset($question);

		}

		return $out;

	}

	/**
	 * Live questions for a position — the structure with rule state and current selections folded in.
	 *
	 * @param int      $positionId
	 * @param int|null $pageId        optional, to scope to one page
	 * @param bool     $onlyApplying  drop questions a rule currently hides
	 * @return array[]
	 * @throws Exception if the position does not exist
	 */
	public static function getQuestions($positionId, $pageId = null, $onlyApplying = false) {

		$positionId = (int) $positionId;

		$position = self::bindPosition($positionId);

		if (!$position) {
			throw new Exception('Cart position ' . $positionId . ' does not exist.', 404);
		}

		$configuration = ConfigboxConfiguration::getInstance($positionId);


		if ($pageId) {
			$questionIds = ConfigboxAssignmentsHelper::getPageQuestionIds($pageId);
		}
		else {
			$questionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($position->prod_id);
		}

		$out = array();

		foreach ($questionIds as $questionId) {

			$question = ConfigboxQuestion::getQuestion($questionId);

			if (!$question->published) {
				unset($question);
				continue;
			}

			if ($onlyApplying && !$question->applies()) {
				unset($question);
				continue;
			}

			$out[] = self::projectQuestion($question, $configuration);

			unset($question);

		}

		return $out;

	}

	/**
	 * The subset of ConfigboxModelCartposition::getPricing() worth promising to an external client.
	 *
	 * getPricing() returns a wide browser-oriented structure (per-page subtotals, per-answer prices,
	 * formatted twins of every number, delivery and payment blocks). Projecting a narrow slice keeps
	 * the contract small enough to keep — the rest stays reachable through the pricing endpoints.
	 *
	 * @param array $pricing
	 * @return array
	 */
	/**
	 * @param array $pricing
	 * @param int $productId The product this pricing belongs to, so the `recurring` block can follow
	 *                       that product's own pm_recurring_show_prices switch. 0 (the default, for
	 *                       callers with no product in scope) hides recurring — fail closed.
	 */
	public static function projectPricing($pricing, $productId = 0) {

		if (empty($pricing) || empty($pricing['total'])) {
			return array(
				'quantity' => 1,
				'perItem'  => self::money(null, null),
				'total'    => self::money(null, null),
			);
		}

		$total = $pricing['total'];

		// getPricing() is what the host's product page adds to its own price; a client is told the whole.
		$quantity = max(1, isset($pricing['quantity']) ? (int) $pricing['quantity'] : 1);
		$host = ConfigboxPrices::getHostProductPrice((int) $productId, $quantity);

		if ($host['net'] != 0.0) {
			$factor = (float) ConfigboxCurrencyHelper::getCurrency()->multiplicator;
			foreach (array('pricePerItem' => 1, 'price' => $quantity) as $key => $pieces) {
				foreach (array('Net' => $host['net'], 'Gross' => $host['gross']) as $part => $amount) {
					if (isset($total[$key.$part])) {
						$total[$key.$part] += round($amount * $pieces * $factor, 4);
					}
				}
			}
		}

		$out = array(
			'quantity' => isset($pricing['quantity']) ? (int) $pricing['quantity'] : 1,
			'perItem'  => self::money(
				isset($total['pricePerItemNet']) ? $total['pricePerItemNet'] : null,
				isset($total['pricePerItemGross']) ? $total['pricePerItemGross'] : null
			),
			'total'    => self::money(
				isset($total['priceNet']) ? $total['priceNet'] : null,
				isset($total['priceGross']) ? $total['priceGross'] : null
			),
		);

		// Recurring pricing only exists for products that use it; an all-zero recurring block on
		// every response would read as "this costs 0 per month" rather than "there is no per-month".
		$hasRecurring = !empty($total['priceRecurringNet']) || !empty($total['priceRecurringGross']);

		$visibility = self::productPriceVisibility($productId);

		if ($hasRecurring && $visibility['recurring']) {
			$out['recurring'] = self::money(
				isset($total['priceRecurringNet']) ? $total['priceRecurringNet'] : null,
				isset($total['priceRecurringGross']) ? $total['priceRecurringGross'] : null
			);
		}

		return $out;

	}

	// -------------------------------------------------------------------------------------------
	// Rules — why something is or is not available
	// -------------------------------------------------------------------------------------------

	/**
	 * Takes a rule apart into its conditions and says which of them currently hold.
	 *
	 * WHY THIS MATTERS. `applies:false` tells a client it cannot have something; it does not tell it
	 * what to do about that. In a product with real rules that is the difference between an assistant
	 * that can reach a target configuration and one that guesses. This turns "you cannot pick that"
	 * into "select X for question Y first".
	 *
	 * A rule is a JSON array of items: real conditions, `combinator` items (and/or), nested arrays
	 * (brackets), and an optional leading `negation`. See ConfigboxRulesHelper::getConditionsCode(),
	 * which builds evaluable code from exactly this structure.
	 *
	 * The per-condition verdicts come from each condition type's own `getEvaluationResult()`. The
	 * OVERALL verdict deliberately does NOT recompose them — it is taken from the engine, so bracket
	 * and combinator precedence can never drift between this projection and what the store actually
	 * does.
	 *
	 * @param string   $ruleJson    the raw `rules` column of a question or answer
	 * @param string[] $selections  the configuration to judge against
	 * @param bool     $satisfied   the engine's verdict for the whole rule
	 * @return array
	 */
	public static function projectRule($ruleJson, $selections, $satisfied) {

		$ruleJson = (string) $ruleJson;

		if ($ruleJson === '' || $ruleJson === '[]') {
			return array(
				'hasRule'    => false,
				'satisfied'  => true,
				'negated'    => false,
				'conditions' => array(),
				'blockers'   => array(),
			);
		}

		$conditions = json_decode($ruleJson, true);

		if (!is_array($conditions)) {
			// A malformed rule is the store's problem, not the caller's — say so rather than pretending
			// the question is simply unavailable.
			return array(
				'hasRule'    => true,
				'satisfied'  => (bool) $satisfied,
				'negated'    => false,
				'conditions' => array(),
				'blockers'   => array(),
				'malformed'  => true,
			);
		}

		$blockers = array();

		return array(
			'hasRule'    => true,
			'satisfied'  => (bool) $satisfied,
			'negated'    => ConfigboxRulesHelper::isNegatedRule($ruleJson),
			'conditions' => self::projectConditions($conditions, $selections, $blockers),
			// Only actionable when the rule is NOT satisfied — a failing condition inside a satisfied
			// `or` is not something anybody needs to fix.
			'blockers'   => $satisfied ? array() : $blockers,
		);

	}

	/**
	 * Recursive worker for projectRule(). Collects actionable failures into $blockers.
	 *
	 * @param array[]  $conditions
	 * @param string[] $selections
	 * @param array    $blockers    by reference, appended to
	 * @return array[]
	 */
	protected static function projectConditions($conditions, $selections, &$blockers) {

		$out = array();

		foreach ($conditions as $condition) {

			// No type means a bracket, and brackets nest.
			if (!isset($condition['type'])) {
				$out[] = array(
					'kind'       => 'group',
					'conditions' => self::projectConditions($condition, $selections, $blockers),
				);
				continue;
			}

			if ($condition['type'] === 'combinator') {
				$out[] = array(
					'kind'     => 'combinator',
					'operator' => isset($condition['kind']) ? strtolower((string) $condition['kind']) : 'and',
				);
				continue;
			}

			// The leading negation is reported once on the rule, not as an item.
			if (strtolower($condition['type']) === 'negation') {
				continue;
			}

			$projected = self::projectCondition($condition, $selections);

			$out[] = $projected;

			if (!$projected['satisfied'] && !empty($projected['question'])) {
				$blockers[] = array(
					'questionId' => $projected['question']['id'],
					'title'      => $projected['question']['title'],
					'needs'      => array(
						'field'        => $projected['field'],
						'operator'     => $projected['operator'],
						'operatorText' => $projected['operatorText'],
						'value'        => $projected['value'],
						'valueLabel'   => isset($projected['valueLabel']) ? $projected['valueLabel'] : '',
					),
					'currently'  => isset($projected['currentValueLabel']) ? $projected['currentValueLabel'] : '',
				);
			}

		}

		return $out;

	}

	/**
	 * One condition, with its current verdict and enough context to act on.
	 *
	 * `value` is what the rule compares against and `currentValue` is what the configuration holds;
	 * the `*Label` twins are the human-readable forms (an answer's title rather than its id), because
	 * "select 22 for question 11" is not something anybody can act on. For a question condition both
	 * come from the field the question type declares (ConfigboxQuestion::getRuleFields), so a custom
	 * type's fields are explained exactly like the stock ones.
	 *
	 * @param array    $condition
	 * @param string[] $selections
	 * @return array
	 */
	protected static function projectCondition($condition, $selections) {

		$type = (string) $condition['type'];

		$out = array(
			'kind'      => 'condition',
			'type'      => $type,
			'satisfied' => false,
		);

		try {
			$handler = ConfigboxCondition::getCondition($type);
			$out['satisfied'] = (bool) $handler->getEvaluationResult($condition, $selections);
			$operatorText = isset($condition['operator']) ? $handler->getOperatorText($condition['operator']) : '';
		}
		catch (Exception $e) {
			// An unknown condition type is a customization the store added; report it rather than
			// failing the whole explanation.
			$out['unknownType'] = true;
			$operatorText = '';
		}

		$out['operator'] = isset($condition['operator']) ? (string) $condition['operator'] : '';
		$out['operatorText'] = (string) $operatorText;
		$out['value'] = isset($condition['value']) ? $condition['value'] : null;

		if (strtolower($type) === 'questionproperty' && !empty($condition['questionId'])) {

			$questionId = (int) $condition['questionId'];
			$key = isset($condition['field']) ? (string) $condition['field'] : 'selected';
			$answerId = (isset($condition['answerId']) && $condition['answerId'] !== '') ? (int) $condition['answerId'] : null;

			$out['field'] = $key;

			if ($answerId !== null) {
				$out['answerId'] = $answerId;
			}

			$question = ConfigboxQuestion::questionExists($questionId) ? ConfigboxQuestion::getQuestion($questionId) : null;

			$out['question'] = array(
				'id'    => $questionId,
				'title' => ($question !== null) ? (string) $question->title : '',
			);

			$field = ($question !== null) ? $question->findRuleField($key, $answerId) : null;

			if ($field !== null) {

				$out['fieldTitle'] = $field->getTitle((string) $question->title);
				$out['operatorText'] = (string) (($out['operator'] !== '' && $field->hasOperator($out['operator'])) ? $field->getOperators()[$out['operator']] : $out['operatorText']);
				$out['valueLabel'] = $field->getValueLabel($out['value']);

				$current = isset($selections[$questionId]) ? $selections[$questionId] : null;
				$currentValue = $question->getFieldValue($key, $current, $answerId, $selections);

				$out['currentValue'] = $currentValue;
				$out['currentValueLabel'] = ($currentValue === null) ? '' : $field->getValueLabel($currentValue);

			}

		}
		elseif (strtolower($type) === 'calculation') {
			$out['field'] = 'calculation';
			$out['calculationId'] = isset($condition['calcId']) ? (int) $condition['calcId'] : 0;
		}
		elseif (strtolower($type) === 'customergroup') {
			$out['field'] = isset($condition['fieldName']) ? (string) $condition['fieldName'] : '';

			// "Which group": the value is a customer group id, so it gets the group's title beside it
			if ($out['field'] === ConfigboxConditionCustomerGroup::FIELD_GROUP_ID && empty($out['unknownType'])) {
				$out['valueLabel'] = $handler->getGroupLabel($out['value'] === null ? '' : $out['value']);
			}
		}
		else {
			$out['field'] = isset($condition['field']) ? (string) $condition['field'] : '';

			// Every other type explains itself - the stock date difference and a store's own alike
			if (empty($out['unknownType'])) {
				$out = array_merge($out, $handler->getExplanation($condition, $selections));
			}
		}

		return $out;

	}

	/**
	 * Why a question is (not) available, and what would change that.
	 *
	 * Explains the question's own rule and each of its answers' rules, and flattens the failing
	 * conditions into `blockedBy` — the list a client acts on.
	 *
	 * @param int $positionId
	 * @param int $questionId
	 * @return array
	 * @throws Exception if the position or question does not exist
	 */
	public static function explainQuestion($positionId, $questionId) {

		$positionId = (int) $positionId;
		$questionId = (int) $questionId;

		$position = self::bindPosition($positionId);

		if (!$position) {
			throw new Exception('Cart position ' . $positionId . ' does not exist.', 404);
		}

		if (!ConfigboxQuestion::questionExists($questionId)) {
			throw new Exception('Question ' . $questionId . ' does not exist.', 404);
		}

		$configuration = ConfigboxConfiguration::getInstance($positionId);
		$selections = $configuration->getSelections();

		$question = ConfigboxQuestion::getQuestion($questionId);

		$applies = (bool) $question->applies();
		$selection = $configuration->getSelection($questionId);

		$rule = self::projectRule($question->rules, $selections, $applies);

		$out = array(
			'cartPositionId' => $positionId,
			'questionId'     => $questionId,
			'title'          => (string) $question->title,
			'type'           => (string) $question->getType(),
			'pageId'         => (int) $question->page_id,
			'required'       => !empty($question->required),
			'applies'        => $applies,
			'answered'       => ($selection !== null && $selection !== ''),
			'selection'      => self::projectSelection($selection, $question),
			'rule'           => $rule,
		);

		// Every answer gets the same treatment: a question can apply while the answer you want does
		// not, and that is the case a client most often needs explained.
		$answers = array();

		foreach ($question->answers as $answer) {

			if (!$answer->published) {
				continue;
			}

			$answerApplies = (bool) $answer->applies();
			$available = !empty($answer->available);
			$blocked = (!$available && !empty($answer->disable_non_available));

			$answers[] = array(
				'id'         => (int) $answer->id,
				'title'      => (string) $answer->title,
				'applies'    => $answerApplies,
				'available'  => $available,
				'selectable' => ($applies && $answerApplies && !$blocked),
				'isSelected' => ((string) $selection === (string) $answer->id),
				'rule'       => self::projectRule($answer->rules, $selections, $answerApplies),
			);

		}

		if (count($answers)) {
			$out['answers'] = $answers;
		}

		// The actionable summary: what to change, deduplicated across the question's rule and its
		// answers'. A client that reads nothing else can work from this.
		$blockedBy = $rule['blockers'];

		foreach ($answers as $answer) {
			if (!$answer['applies']) {
				foreach ($answer['rule']['blockers'] as $blocker) {
					$blocker['forAnswerId'] = $answer['id'];
					$blockedBy[] = $blocker;
				}
			}
		}

		$out['blockedBy'] = $blockedBy;

		return $out;

	}

	// -------------------------------------------------------------------------------------------
	// Preview — what a choice WOULD do
	// -------------------------------------------------------------------------------------------

	/**
	 * Answers "what would happen if I chose this?" without choosing it.
	 *
	 * THE SEARCH TOOL. Finding a configuration in a rule-heavy product means trying things; doing
	 * that with setSelection means every probe mutates the configuration, and rules make those
	 * changes lossy — a selection cleared by a rule does not come back when you change your mind.
	 * This lets a client explore the space and keep its place.
	 *
	 * Implemented with the engine's own SIMULATED selections, the same mechanism the configurator
	 * uses to decide what a change would break before committing it. Simulated selections live in
	 * memory for the request only — `storeSelectionsInSession()` writes `getSelections(false)`, which
	 * excludes them — so a preview cannot leak into the stored configuration even if it throws.
	 * The overlay is still cleared in a `finally`, because it would otherwise poison every later read
	 * in the SAME request.
	 *
	 * @param int    $positionId
	 * @param int    $questionId
	 * @param string $selection
	 * @return array
	 * @throws Exception if the position or question does not exist
	 */
	public static function previewSelection($positionId, $questionId, $selection) {

		$positionId = (int) $positionId;
		$questionId = (int) $questionId;

		$position = self::bindPosition($positionId);

		if (!$position) {
			throw new Exception('Cart position ' . $positionId . ' does not exist.', 404);
		}

		if (!ConfigboxQuestion::questionExists($questionId)) {
			throw new Exception('Question ' . $questionId . ' does not exist.', 404);
		}

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$configuration = ConfigboxConfiguration::getInstance($positionId);

		$question = ConfigboxQuestion::getQuestion($questionId);

		// Judged against the configuration as it stands, before any overlay.
		$validity = $question->isValidValue($selection);

		$before = self::snapshotState($positionId, $position->prod_id);

		try {

			$configuration->setSimSelection($questionId, ($selection === '') ? null : $selection);

			$after = self::snapshotState($positionId, $position->prod_id);

			// What the rules would drag along. getInconsistencies only ever sets SIMULATED selections
			// — it never writes a real one — so asking it here changes nothing.
			$proposedChanges = array(
				$questionId => array('id' => $questionId, 'selection' => $selection),
			);

			$inconsistencies = ConfigboxRulesHelper::getInconsistencies($positionId, $proposedChanges);

		}
		finally {
			// Always, including on the way out of an exception: anything else leaves the overlay live
			// for the rest of the request.
			$configuration->unsetSimSelections();
		}

		$out = array(
			'cartPositionId' => $positionId,
			'questionId'     => $questionId,
			'selection'      => self::projectSelection($selection, $question),
			'outputValue'    => ($selection === '') ? '' : (string) $question->getOutputValue($selection),
			// Said plainly, because the whole point is that nothing happened.
			'committed'      => false,
			'wouldBeAccepted' => ($validity === true),
		);

		if ($validity !== true) {
			$out['rejection'] = array(
				'code'    => 'SELECTION_REJECTED',
				'message' => (string) $validity,
			);
		}

		$out['effects'] = array(
			'appear'    => self::diffQuestions($before['applying'], $after['applying'], true),
			'disappear' => self::diffQuestions($before['applying'], $after['applying'], false),
			'wouldClear'   => self::projectInconsistencies($inconsistencies, false),
			'wouldReplace' => self::projectInconsistencies($inconsistencies, true),
		);

		$out['openQuestions'] = array(
			'before' => $before['open'],
			'after'  => $after['open'],
		);

		// Guarded on the snapshots' own keys as well as the gate: snapshotState() omits `price` under
		// the same rule, so reading them unconditionally would emit nulls where the contract says the
		// key is simply absent.
		if (self::mayShowPrices($position->prod_id) && isset($before['price'], $after['price'])) {
			$out['price'] = array(
				'before' => $before['price'],
				'after'  => $after['price'],
			);
		}

		return $out;

	}

	/**
	 * "What would it be with THESE changes, together?" - several selections previewed in ONE
	 * simulated overlay, without choosing any of them.
	 *
	 * previewSelection() answers for one question, so a what-if over two ("the motor and 5 m
	 * width") had to be stitched together from two previews by whoever asked - and the chat advisor,
	 * left to add up two deltas, quoted figures the configurator never shows (the motor-only total
	 * as the answer, or the motor's surcharge counted twice). Here every change sits in the overlay
	 * at once, so the rules, the calculations and a price table's rounding see the combination
	 * exactly as they would after the changes were made one by one, and the price comes from the
	 * engine in one piece.
	 *
	 * Same mechanism and the same guarantee as previewSelection(): simulated selections only, cleared
	 * in a `finally`, never stored. Beyond the question-level effects it reports the ANSWER-level
	 * ones, because those are the ones a visitor asks about - "with the motor, can I have the LED
	 * light?" is an answer becoming selectable, not a question appearing - and an answer that becomes
	 * selectable is NOT selected by it: the configurator does not put a default back that a rule
	 * took away.
	 *
	 * The caller validates each change (question of this product, an answer the question has) - as
	 * the previewSelection task does - before calling this.
	 *
	 * @param int $positionId
	 * @param array[] $changes [{questionId, selection}] - '' clears; a question named twice: the last wins
	 * @return array
	 * @throws Exception if the position or a question does not exist
	 */
	public static function previewSelections($positionId, array $changes) {

		$positionId = (int) $positionId;

		$position = self::bindPosition($positionId);

		if (!$position) {
			throw new Exception('Cart position ' . $positionId . ' does not exist.', 404);
		}

		$proposed = array();

		foreach ($changes as $change) {

			$questionId = isset($change['questionId']) ? (int) $change['questionId'] : 0;

			if (!ConfigboxQuestion::questionExists($questionId)) {
				throw new Exception('Question ' . $questionId . ' does not exist.', 404);
			}

			$proposed[$questionId] = array(
				'id'        => $questionId,
				'selection' => isset($change['selection']) ? (string) $change['selection'] : '',
			);

		}

		$configuration = ConfigboxConfiguration::getInstance($positionId);

		$before = self::snapshotState($positionId, $position->prod_id);
		$answersBefore = self::snapshotAnswers($position->prod_id);

		$validity = array();

		try {

			foreach ($proposed as $questionId => $change) {
				$configuration->setSimSelection($questionId, ($change['selection'] === '') ? null : $change['selection']);
			}

			// Judged with the whole combination in place: "3.5 m projection" is only acceptable
			// together with a width that allows it, and that width may be one of the other changes.
			foreach ($proposed as $questionId => $change) {
				$question = ConfigboxQuestion::getQuestion($questionId);
				$validity[$questionId] = ($change['selection'] === '') ? true : $question->isValidValue($change['selection']);
				unset($question);
			}

			$after = self::snapshotState($positionId, $position->prod_id);
			$answersAfter = self::snapshotAnswers($position->prod_id);

			// What the rules would drag along when the changes were made. getInconsistencies only
			// ever sets SIMULATED selections, so asking changes nothing.
			$inconsistencies = ConfigboxRulesHelper::getInconsistencies($positionId, $proposed);

		}
		finally {
			$configuration->unsetSimSelections();
		}

		$changesOut = array();
		$allAccepted = true;

		foreach ($proposed as $questionId => $change) {

			$question = ConfigboxQuestion::getQuestion($questionId);

			$entry = array(
				'questionId'      => $questionId,
				'questionTitle'   => (string) $question->title,
				'selection'       => self::projectSelection($change['selection'], $question),
				'outputValue'     => ($change['selection'] === '') ? '' : (string) $question->getOutputValue($change['selection']),
				'wouldBeAccepted' => ($validity[$questionId] === true),
			);

			if ($validity[$questionId] !== true) {
				$allAccepted = false;
				$entry['wouldBeAccepted'] = false;
				$entry['rejection'] = array(
					'code'    => 'SELECTION_REJECTED',
					'message' => (string) $validity[$questionId],
				);
			}
			// An answer a rule rules out in the combination - 3.5 m projection at 300 cm width. The
			// type's validation does not look at rules, so without this the preview would call it
			// accepted and price a configuration the store would never keep.
			elseif (isset($answersAfter[(int) $change['selection']]) && (int) $answersAfter[(int) $change['selection']]['questionId'] === $questionId
				&& $answersAfter[(int) $change['selection']]['selectable'] === false) {
				$allAccepted = false;
				$entry['wouldBeAccepted'] = false;
				$entry['rejection'] = array(
					'code'    => 'ANSWER_NOT_AVAILABLE',
					'message' => 'A rule rules this answer out in this combination of selections.',
				);
			}

			$changesOut[] = $entry;

			unset($question);

		}

		$becomeSelectable = array();
		$becomeUnavailable = array();

		foreach ($answersAfter as $answerId => $now) {

			$was = isset($answersBefore[$answerId]) ? $answersBefore[$answerId]['selectable'] : false;

			if ($was === $now['selectable']) {
				continue;
			}

			$entry = array(
				'questionId'    => $now['questionId'],
				'questionTitle' => $now['questionTitle'],
				'answerId'      => $answerId,
				'answerTitle'   => $now['answerTitle'],
			);

			if ($now['selectable']) {
				$becomeSelectable[] = $entry;
			}
			else {
				$becomeUnavailable[] = $entry;
			}

		}

		$out = array(
			'cartPositionId'  => $positionId,
			'changes'         => $changesOut,
			// Said plainly, because the whole point is that nothing happened.
			'committed'       => false,
			'wouldBeAccepted' => $allAccepted,
			'effects'         => array(
				'appear'            => self::diffQuestions($before['applying'], $after['applying'], true),
				'disappear'         => self::diffQuestions($before['applying'], $after['applying'], false),
				'wouldClear'        => self::projectInconsistencies($inconsistencies, false),
				'wouldReplace'      => self::projectInconsistencies($inconsistencies, true),
				'answersBecomeSelectable'  => $becomeSelectable,
				'answersBecomeUnavailable' => $becomeUnavailable,
			),
			'openQuestions'   => array(
				'before' => $before['open'],
				'after'  => $after['open'],
			),
		);

		if (self::mayShowPrices($position->prod_id) && isset($before['price'], $after['price'])) {
			$out['price'] = array(
				'before' => $before['price'],
				'after'  => $after['price'],
			);
		}

		return $out;

	}

	/**
	 * Whether each answer of the product can be picked right now (its question applies, its own
	 * rule holds, it is not blocked as unavailable) - the answer-level half of a preview's before
	 * and after. Reads through the configuration as it stands, simulated selections included.
	 *
	 * Call it after snapshotState(), which binds the position the rules resolve through.
	 *
	 * @param int $productId
	 * @return array[] answerId => {questionId, questionTitle, answerTitle, selectable}
	 */
	protected static function snapshotAnswers($productId) {

		$out = array();

		foreach (ConfigboxAssignmentsHelper::getProductQuestionIds($productId) as $questionId) {

			$question = ConfigboxQuestion::getQuestion($questionId);

			if (!$question->published || empty($question->answers)) {
				unset($question);
				continue;
			}

			$applies = (bool) $question->applies();

			foreach ($question->answers as $answer) {

				if (!$answer->published) {
					continue;
				}

				$blocked = (empty($answer->available) && !empty($answer->disable_non_available));

				$out[(int) $answer->id] = array(
					'questionId'    => (int) $questionId,
					'questionTitle' => (string) $question->title,
					'answerTitle'   => (string) $answer->title,
					'selectable'    => ($applies && (bool) $answer->applies() && !$blocked),
				);

			}

			unset($question);

		}

		return $out;

	}

	/**
	 * The state a preview compares: which questions apply, what is open, what it costs.
	 *
	 * @param int $positionId
	 * @param int $productId
	 * @return array
	 */
	protected static function snapshotState($positionId, $productId) {

		// Bind before reading anything rule-dependent: `applies()` resolves the configuration through
		// the position model's CURRENT id, so a snapshot taken without this describes whatever
		// position happened to be set. Safe during a preview — binding clears the model's memoised
		// row, not the ConfigboxConfiguration overlay the simulated selections live on.
		self::bindPosition($positionId);

		$questionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($productId);

		$applying = array();

		foreach ($questionIds as $questionId) {

			$question = ConfigboxQuestion::getQuestion($questionId);

			if ($question->published) {
				$applying[(int) $questionId] = (bool) $question->applies();
			}

			unset($question);

		}

		$state = array(
			'applying' => $applying,
			'open'     => self::getOpenQuestions($positionId),
		);

		if (self::mayShowPrices($productId)) {
			$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
			$state['price'] = self::projectPricing($positionModel->getPricing($positionId), $productId);
		}

		return $state;

	}

	/**
	 * Which questions flipped between two applies-maps.
	 *
	 * @param bool[] $before  questionId => applies
	 * @param bool[] $after
	 * @param bool   $wantAppearing  true for false->true, false for true->false
	 * @return array[]
	 */
	protected static function diffQuestions($before, $after, $wantAppearing) {

		$out = array();

		foreach ($after as $questionId => $applies) {

			$was = isset($before[$questionId]) ? $before[$questionId] : false;

			if ($was === $applies) {
				continue;
			}

			if ($applies !== $wantAppearing) {
				continue;
			}

			$question = ConfigboxQuestion::getQuestion($questionId);

			$out[] = array(
				'questionId' => (int) $questionId,
				'title'      => (string) $question->title,
				'pageId'     => (int) $question->page_id,
				'required'   => !empty($question->required),
			);

			unset($question);

		}

		return $out;

	}

	/**
	 * The engine's inconsistency list, split into "this would be cleared" and "this would be swapped".
	 *
	 * @param ConfigboxInconsistency[] $inconsistencies
	 * @param bool    $wantReplacements
	 * @return array[]
	 */
	protected static function projectInconsistencies($inconsistencies, $wantReplacements) {

		$out = array();

		foreach ((array) $inconsistencies as $inconsistency) {

			if (($inconsistency->replacement !== null) !== $wantReplacements) {
				continue;
			}

			$entry = array(
				'questionId'    => $inconsistency->questionId,
				'questionTitle' => $inconsistency->questionTitle,
				'currentValue'  => $inconsistency->outputValue,
			);

			if ($inconsistency->replacement !== null) {
				$entry['newSelection'] = ConfigboxQuestion::getPublicSelectionOf((int) $inconsistency->questionId, $inconsistency->replacement->selection);
				$entry['newValue'] = $inconsistency->replacement->outputValue;
			}

			$out[] = $entry;

		}

		return $out;

	}

	// -------------------------------------------------------------------------------------------
	// Dependencies — the order to decide things in
	// -------------------------------------------------------------------------------------------

	/**
	 * The influence graph: which questions gate which.
	 *
	 * A client facing a rule-heavy product otherwise has to discover the dependency structure by
	 * trial and error — set something, see what appeared, backtrack. This hands it over directly, so
	 * an assistant can decide the questions that unlock others FIRST instead of thrashing.
	 *
	 * `dependsOn` is what a question's own rule (or its answers' rules) reads; `affects` is the
	 * inverse. `decisionOrder` is a topological ordering of that graph — answer the questions in that
	 * order and you never have to revisit one because something later unlocked it. Cycles (rules that
	 * reference each other) cannot be ordered and are reported rather than silently dropped.
	 *
	 * @param int $productId
	 * @return array
	 */
	public static function getDependencies($productId) {

		$productId = (int) $productId;

		$questionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($productId);

		if (!count($questionIds)) {
			return array('productId' => $productId, 'questions' => array(), 'roots' => array(), 'decisionOrder' => array(), 'cycles' => array());
		}

		$questionIds = array_map('intval', array_values($questionIds));

		$titles = array();
		$rules = array();

		foreach ($questionIds as $questionId) {

			$question = ConfigboxQuestion::getQuestion($questionId);

			$titles[$questionId] = (string) $question->title;

			// A question is gated by its own rule AND by its answers' rules — an answer rule that
			// reads question X makes X a dependency of this question just as much.
			$ruleStrings = array((string) $question->rules);

			foreach ($question->answers as $answer) {
				$ruleStrings[] = (string) $answer->rules;
			}

			$rules[$questionId] = $ruleStrings;

			unset($question);

		}

		$dependsOn = array();

		foreach ($questionIds as $questionId) {

			$dependsOn[$questionId] = array();

			foreach ($rules[$questionId] as $ruleString) {

				if ($ruleString === '' || $ruleString === '[]') {
					continue;
				}

				foreach ($questionIds as $otherId) {

					if ($otherId === $questionId || isset($dependsOn[$questionId][$otherId])) {
						continue;
					}

					if (ConfigboxRulesHelper::ruleContainsQuestion($ruleString, $otherId)) {
						$dependsOn[$questionId][$otherId] = true;
					}

				}

			}

		}

		// Invert once rather than scanning again.
		$affects = array_fill_keys($questionIds, array());

		foreach ($dependsOn as $questionId => $deps) {
			foreach (array_keys($deps) as $otherId) {
				$affects[$otherId][$questionId] = true;
			}
		}

		$questions = array();

		foreach ($questionIds as $questionId) {

			$questions[] = array(
				'questionId' => $questionId,
				'title'      => $titles[$questionId],
				'hasRule'    => ($rules[$questionId][0] !== '' && $rules[$questionId][0] !== '[]'),
				'dependsOn'  => self::namedIds(array_keys($dependsOn[$questionId]), $titles),
				'affects'    => self::namedIds(array_keys($affects[$questionId]), $titles),
			);

		}

		$order = self::topologicalOrder($questionIds, $dependsOn);

		return array(
			'productId'     => $productId,
			'questions'     => $questions,
			'roots'         => self::namedIds(array_values(array_filter($questionIds, function($id) use ($dependsOn) { return count($dependsOn[$id]) === 0; })), $titles),
			'decisionOrder' => self::namedIds($order['ordered'], $titles),
			'cycles'        => self::namedIds($order['unordered'], $titles),
		);

	}

	/**
	 * @param int[]    $ids
	 * @param string[] $titles
	 * @return array[]
	 */
	protected static function namedIds($ids, $titles) {

		$out = array();

		foreach ($ids as $id) {
			$out[] = array(
				'questionId' => (int) $id,
				'title'      => isset($titles[$id]) ? $titles[$id] : '',
			);
		}

		return $out;

	}

	/**
	 * Kahn's algorithm over the dependency graph, preserving the product's own question order among
	 * items that are equally ready — so the suggested order still reads like the configurator.
	 *
	 * Whatever is left when nothing more can be emitted is a cycle, and is returned separately rather
	 * than appended: presenting a cycle as an order would be a lie.
	 *
	 * @param int[]   $questionIds
	 * @param array[] $dependsOn  questionId => [otherId => true]
	 * @return array{ordered:int[], unordered:int[]}
	 */
	protected static function topologicalOrder($questionIds, $dependsOn) {

		$remaining = array_fill_keys($questionIds, true);
		$ordered = array();

		while (count($remaining)) {

			$ready = array();

			foreach ($questionIds as $questionId) {

				if (!isset($remaining[$questionId])) {
					continue;
				}

				$blocked = false;

				foreach (array_keys($dependsOn[$questionId]) as $dependency) {
					if (isset($remaining[$dependency])) {
						$blocked = true;
						break;
					}
				}

				if (!$blocked) {
					$ready[] = $questionId;
				}

			}

			if (!count($ready)) {
				break;
			}

			foreach ($ready as $questionId) {
				$ordered[] = $questionId;
				unset($remaining[$questionId]);
			}

		}

		return array('ordered' => $ordered, 'unordered' => array_keys($remaining));

	}

	// -------------------------------------------------------------------------------------------
	// Selection result
	// -------------------------------------------------------------------------------------------

	/**
	 * Turns the browser payload from ConfigboxConfiguratorHelper::getMakeSelectionResponse() into
	 * the stable projection the contract promises.
	 *
	 * The raw payload is a set of INSTRUCTIONS FOR A DOM — which elements to hide, which validation
	 * attributes to rewrite, per-answer prices to re-render. It is right for the frontend it was
	 * built for and wrong as an API: it is unversioned, it changes whenever the configurator's
	 * markup changes, and it says nothing about what the choice MEANT. This says what happened:
	 * whether the choice was taken, what else the rules moved as a consequence, what it costs now,
	 * and what is still open.
	 *
	 * Choosing can legitimately change OTHER answers — a rule can deselect an option that no longer
	 * fits, or auto-select one that now must apply. `autoChanges` is where a client learns that, and
	 * an assistant that ignores it will report a configuration it does not have.
	 *
	 * @param array $raw         the payload from getMakeSelectionResponse()
	 * @param int   $positionId
	 * @return array
	 */
	public static function projectSelectionResult($raw, $positionId) {

		$raw = self::publicMakeSelectionResponse($raw);

		$positionId = (int) $positionId;

		$applied = array();
		$cleared = array();

		// `add` holds ConfigboxAutoSelect (a question that became available) or
		// ConfigboxSelectionChange (a selection the rules swapped); both carry selection + outputValue.
		if (!empty($raw['configurationChanges']['add'])) {
			foreach ($raw['configurationChanges']['add'] as $questionId => $change) {
				$applied[] = array(
					'questionId'  => (int) $questionId,
					'selection'   => $change->selection,
					'outputValue' => $change->outputValue,
				);
			}
		}

		// `remove` holds the ConfigboxInconsistency itself, whose `selection` is what was lost.
		if (!empty($raw['configurationChanges']['remove'])) {
			foreach ($raw['configurationChanges']['remove'] as $questionId => $inconsistency) {
				$cleared[] = array(
					'questionId'        => (int) $questionId,
					'previousSelection' => $inconsistency->selection,
				);
			}
		}

		$out = array(
			'cartPositionId' => $positionId,
			'accepted'       => true,
			'question'       => array(
				'id'          => isset($raw['requestedChange']['questionId']) ? (int) $raw['requestedChange']['questionId'] : 0,
				'selection'   => isset($raw['requestedChange']['selection']) ? $raw['requestedChange']['selection'] : null,
				'outputValue' => isset($raw['requestedChange']['outputValue']) ? (string) $raw['requestedChange']['outputValue'] : '',
			),
			'previous'       => array(
				'selection'   => isset($raw['originalValue']['selection']) ? $raw['originalValue']['selection'] : null,
				'outputValue' => isset($raw['originalValue']['outputValue']) ? (string) $raw['originalValue']['outputValue'] : '',
			),
			'autoChanges'    => array(
				'applied' => $applied,
				'cleared' => $cleared,
			),
		);

		$open = self::getOpenQuestions($positionId);

		$out['openQuestions'] = $open;
		$out['complete'] = (count($open) === 0);

		// This one had NO price gate at all, which made it a hole in the customer-group gate and not
		// just the product one: `$raw` is the engine's own payload, so it carries pricing regardless
		// of who is asking. setSelection is the API-facing write — the contract's "projection" — and
		// it is the tool the chat advisor calls to make a choice, so a hide-prices visitor was handed
		// a price the moment anything was selected, even though every read they made was clean.
		$position = self::bindPosition($positionId);
		$productId = $position ? $position->prod_id : 0;

		if (!empty($raw['pricing']) && self::mayShowPrices($productId)) {
			$out['price'] = self::projectPricing($raw['pricing'], $productId);
		}

		return $out;

	}

	/**
	 * The "your choice would undo other choices — confirm?" answer.
	 *
	 * The core asks for confirmation before applying a change that clears or replaces selections the
	 * customer already made. A client must be able to see WHAT it is confirming, so the affected
	 * questions travel structured alongside the ready-made prose.
	 *
	 * @param array $raw
	 * @param int   $positionId
	 * @return array
	 */
	public static function projectConfirmationRequest($raw, $positionId) {

		$raw = self::publicMakeSelectionResponse($raw);

		$affected = array();

		// $raw['inconsistencies'] holds ConfigboxInconsistency objects - the engine puts them on the
		// response as they are, and json_encode serializes them at the edge.
		if (!empty($raw['inconsistencies'])) {
			foreach ($raw['inconsistencies'] as $inconsistency) {

				$entry = array(
					'questionId'    => $inconsistency->questionId,
					'questionTitle' => $inconsistency->questionTitle,
					'currentValue'  => $inconsistency->outputValue,
					'action'        => ($inconsistency->replacement === null) ? 'CLEAR' : 'REPLACE',
					'reason'        => $inconsistency->reason->value,
				);

				// Only ConfigboxInconsistencyReason::ValidationFailed carries one, and it is the only
				// customer-showable string in the entry.
				if ($inconsistency->message !== '') {
					$entry['message'] = $inconsistency->message;
				}

				if ($inconsistency->replacement !== null) {
					$entry['replacement'] = array(
						'selection'   => $inconsistency->replacement->selection,
						'outputValue' => $inconsistency->replacement->outputValue,
					);
				}

				$affected[] = $entry;

			}
		}

		return array(
			'cartPositionId'    => (int) $positionId,
			'accepted'          => false,
			'needsConfirmation' => true,
			'confirmationText'  => isset($raw['confirmationText']) ? (string) $raw['confirmationText'] : '',
			'affects'           => $affected,
		);

	}

	// -------------------------------------------------------------------------------------------
	// Cart
	// -------------------------------------------------------------------------------------------

	/**
	 * The cart: its finished positions and what they add up to.
	 *
	 * @param object $cartDetails  from ConfigboxModelCart::getCartDetails()
	 * @return array
	 */
	/**
	 * The absolute, human-facing URL of one cart: `/cart/<id>` where the site has a cart menu item,
	 * the query-string form where it has not (the router falls back on its own).
	 *
	 * Absolute on purpose - this is handed to an AI assistant to give to a customer, who may open it
	 * on another device entirely, so a site-relative path would be useless.
	 *
	 * @param int $cartId
	 * @return string  Empty when there is no cart to link to.
	 */
	public static function getCartUrl($cartId) {

		$cartId = (int) $cartId;

		if (!$cartId) {
			return '';
		}

		$route = KLink::getShareableRoute('index.php?option=com_configbox&view=cart&cart_id='.$cartId);

		// getRoute() answers a site-relative path; make it absolute without doubling the base.
		if (strpos($route, 'http://') === 0 || strpos($route, 'https://') === 0) {
			return $route;
		}

		return rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/'.ltrim($route, '/');
	}

	public static function projectCart($cartDetails, $inBaseCurrency = false) {

		$positions = array();

		if (!empty($cartDetails->positions)) {
			foreach ($cartDetails->positions as $position) {
				$positions[] = self::projectCartPosition($position, $inBaseCurrency);
			}
		}

		$out = array(
			'cartId'    => (int) $cartDetails->id,
			'positions' => $positions,
			'itemCount' => count($positions),
			// The page the CUSTOMER can open to see this cart in the shop. It exists so an assistant
			// working the cart over MCP can hand its person a link ("here's your cart") instead of
			// describing it. The id in the URL grants nothing on its own - the cart view checks
			// ownership and answers "does not exist" to anyone else - so this is safe to show, paste
			// into a chat transcript or keep in a log.
			'url'       => self::getCartUrl($cartDetails->id),
		);

		// One line that hides its price hides the total of the whole cart (mayShowCartTotal())
		if (self::mayShowCartTotal($cartDetails)) {

			// `items` is the sum of the lines after any customer-group discount — what the cart page
			// shows. Deliberately NOT a grand total: delivery and payment are only priced once the
			// customer has picked them in checkout, and a "total" that silently excludes shipping is
			// worse than no total at all. The checkout surface owns that number.
			$out['totals'] = array(
				'items' => self::cartMoney(
					isset($cartDetails->baseTotalNet) ? $cartDetails->baseTotalNet : null,
					isset($cartDetails->baseTotalGross) ? $cartDetails->baseTotalGross : null,
					$inBaseCurrency
				),
				// The tax in `items` per rate - wherever a tax amount is shown, its rate goes with it.
				'taxes' => self::cartTaxesByRate(!empty($cartDetails->positions) ? $cartDetails->positions : array(), $inBaseCurrency),
			);

			// With Commerce on, the cart becomes a quote or an order taxed by ITS address, not by the session
			// that priced the cart: the figures are the ones that document would get, for the address the
			// customer chose - none yet, so their default one - and `taxBasis` says which address that is.
			$cartPositions = !empty($cartDetails->positions) ? array_values($cartDetails->positions) : array();
			$preview = self::commerceCartPreview($cartDetails, $cartPositions);
			$factor = self::cartFactor($inBaseCurrency);

			// Without a document to preview (a guest, Commerce off) the cart's own taxes stand - but in another
			// currency they are worked out from the converted net, as the order will do it (figuresIn()). The
			// euro tax converted and rounded comes out a cent off: 2 x 156.65 is 313.30, 19 % of 1648.98 is 313.31.
			$figures = null;
			if ($preview) {
				$figures = ($factor === 1.0) ? $preview->figures : Commerce2FreezeService::figuresIn($preview->figures, $factor);
			}
			elseif ($factor !== 1.0 && $cartPositions) {
				$figures = Commerce2FreezeService::figuresIn(Commerce2FreezeService::figuresForTreatment($cartPositions, null), $factor);
			}

			if ($figures) {
				// In the customer's currency as the cart page has them: converted line by line, then added up
				$out['totals']['items'] = self::moneyIn($figures->net, $figures->gross, $inBaseCurrency);
				$out['totals']['discount'] = ($figures->discount != 0.0) ? self::moneyIn($figures->discount, $figures->discountGross, $inBaseCurrency) : null;
				$out['totals']['taxes'] = array();
				foreach ($figures->taxesByRate as $row) {
					$out['totals']['taxes'][] = array(
						'rate'      => self::rateDecimal($row['rate']),
						'amount'    => self::decimal($row['amount']),
					) + self::currencyOf($row['amount'], $inBaseCurrency);
				}
				if ($preview) {
					$out['totals']['taxBasis'] = Commerce2FreezeService::previewBasis($preview);
				}

				// Each line at the rate its document line gets (none for a VAT-free export or supply)
				foreach ($figures->lines as $index => $line) {
					if (!isset($out['positions'][$index]['lineTotal']['net'])) {
						continue;
					}
					$rate = ((float) $line->tax != 0.0) ? (float) $line->rate : 0.0;
					$net = (float) $out['positions'][$index]['lineTotal']['net'];
					$tax = ($rate != 0.0) ? ConfigboxTaxRates::taxOn($net, $rate, isset($line->components) ? $line->components : null, 2) : 0.0;
					$out['positions'][$index]['lineTotal'] = self::moneyIn($net, $net + $tax, $inBaseCurrency);
					$out['positions'][$index]['taxRate'] = self::rateDecimal($rate);
				}
			}

		}

		return $out;

	}

	/**
	 * A cart keeps its amounts in the base currency; an answer to a customer is in the currency they chose.
	 *
	 * @param bool $inBaseCurrency The caller wants the base currency (a purchasing system's cart: its order is checked
	 *                             against these prices)
	 * @return float
	 */
	protected static function cartFactor($inBaseCurrency) {
		return $inBaseCurrency ? 1.0 : (float) ConfigboxCurrencyHelper::getCurrency()->multiplicator;
	}

	/**
	 * money() for an amount of the cart, which is in the base currency: converted like the cart page does it
	 * (ConfigboxCurrencyHelper::appendCurrencyPrices()).
	 *
	 * @param float|null $baseNet
	 * @param float|null $baseGross
	 * @param bool       $inBaseCurrency
	 * @return array
	 */
	protected static function cartMoney($baseNet, $baseGross, $inBaseCurrency) {

		$factor = self::cartFactor($inBaseCurrency);
		if ($factor !== 1.0) {
			$baseNet = is_numeric($baseNet) ? round($baseNet * $factor, 2) : $baseNet;
			$baseGross = is_numeric($baseGross) ? round($baseGross * $factor, 2) : $baseGross;
		}
		return self::moneyIn($baseNet, $baseGross, $inBaseCurrency);
	}

	/**
	 * money() that names the base currency where the amounts are in it.
	 */
	protected static function moneyIn($net, $gross, $inBaseCurrency) {

		$money = self::money($net, $gross);
		if ($inBaseCurrency && $money['formatted'] !== null) {
			$shown = (ConfigboxPrices::showNetPrices() && $money['net'] !== null) || $money['gross'] === null ? $net : $gross;
			$money = array_merge($money, self::currencyOf($shown, true));
		}
		return $money;
	}

	/**
	 * @param float $amount
	 * @param bool  $inBaseCurrency
	 * @return string[] currency (its code), formatted
	 */
	protected static function currencyOf($amount, $inBaseCurrency) {

		if ($inBaseCurrency) {
			$code = (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;
			return array('currency' => $code, 'formatted' => ConfigboxCurrencyHelper::getFormattedIn($amount, $code));
		}

		$currency = self::getCurrencyInfo();
		return array('currency' => $currency['code'], 'formatted' => ConfigboxCurrencyHelper::getFormatted($amount));
	}

	/**
	 * The Commerce figures of a cart (Commerce2FreezeService::preview()) - null where Commerce is off, where
	 * the host shop owns the checkout (it taxes its own orders) or where the cart has no customer record
	 * behind it yet (a guest: the session's own pricing stands).
	 *
	 * @param object   $cartDetails
	 * @param object[] $positions the cart's positions, in the order projectCart() lists them
	 * @return object|null
	 */
	public static function commerceCartPreview($cartDetails, array $positions) {

		if (empty($positions) || !ConfigboxCommerce2Settings::isEnabled() || ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			return null;
		}

		// The customer the cart is raised for (a sales partner binds one), else its owner
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `cbx_customer_party_id` FROM `#__configbox_carts` WHERE `id` = :id", array('id' => (int) $cartDetails->id));
		$partyId = (int) $db->loadResult();
		if (!$partyId && !empty($cartDetails->user_id)) {
			$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser((int) $cartDetails->user_id, false);
		}
		if (!$partyId) {
			return null;
		}

		return Commerce2FreezeService::preview($cartDetails, $partyId, 0, 0, $positions);
	}

	/**
	 * One cart line.
	 *
	 * `cartPositionId` is the handle for everything else the client can do here — change the
	 * quantity, reopen it for editing, copy it, remove it.
	 *
	 * @param object $position  from ConfigboxModelCartposition::getPositionDetails()
	 * @return array
	 */
	public static function projectCartPosition($position, $inBaseCurrency = false) {

		$position = ConfigboxPrices::withHostProductPrice($position);

		$selections = array();

		if (!empty($position->selections)) {
			foreach ($position->selections as $selection) {

				if (empty($selection->showInOverviews)) {
					continue;
				}

				$selections[] = array(
					'questionId'    => (int) $selection->questionId,
					'questionTitle' => (string) $selection->questionTitle,
					'selection'     => ConfigboxQuestion::getPublicSelectionOf((int) $selection->questionId, $selection->selection),
					'outputValue'   => (string) $selection->outputValue,
				);

			}
		}

		$out = array(
			'cartPositionId' => (int) $position->id,
			'productId'      => (int) $position->prod_id,
			'title'          => (string) $position->productTitle,
			'quantity'       => (int) $position->quantity,
			'isConfigurable' => !empty($position->isConfigurable),
			'selections'     => $selections,
			// NULL while there is none (the product has no code, or it is made with the quote or order)
			'configurationCode' => !empty($position->configurationCode) ? (string) $position->configurationCode : null,
		);

		if (self::mayShowPrices($position->prod_id)) {

			// "Reduced" is the line total AFTER the customer group's discount — the number on the cart
			// page. The unreduced twin is the list price and would overstate what the customer pays.
			// Both only exist once the position has been through the cart's discount pass, so a
			// position read straight from getPositionDetails() falls back to the unreduced total.
			$net = isset($position->baseTotalReducedNet) ? $position->baseTotalReducedNet
				: (isset($position->baseTotalUnreducedNet) ? $position->baseTotalUnreducedNet : null);

			$gross = isset($position->baseTotalReducedGross) ? $position->baseTotalReducedGross
				: (isset($position->baseTotalUnreducedGross) ? $position->baseTotalUnreducedGross : null);

			// `lineTotal`, not `total`: everywhere else in this API a top-level `total` is a COUNT -
			// the entity API's "matching records before paging", the same key in the shared list
			// envelope openapi.php declares, and `list_products`. This one was money, so the same word
			// meant two things depending on which response you were holding. It is also not `price`:
			// the value is quantity x unit after the customer group's discount, so a reader who saw
			// `{quantity: 3, price: {...}}` would reasonably take it for the unit price. Naming it for
			// what it is settles both.
			$out['lineTotal'] = self::cartMoney($net, $gross, $inBaseCurrency);

			// The rate of the tax in lineTotal.tax, as a percentage decimal string ("19.00"; "14.975" for GST + QST).
			$out['taxRate'] = isset($position->productData->taxRate) ? self::rateDecimal($position->productData->taxRate) : null;

		}

		return $out;

	}

	/**
	 * The tax of the cart's lines per rate: the lines' tax after the customer group's discount (what
	 * `totals.items` holds), grouped by each line's rate. Lines without tax add nothing.
	 *
	 * @param object[] $positions
	 * @return array[] list of {rate: string, amount: string, currency: string, formatted: string}, by rate
	 *                 ascending; rate is a percentage as a decimal string ("19.00")
	 */
	protected static function cartTaxesByRate($positions, $inBaseCurrency = false) {

		$byRate = array();

		foreach ($positions as $position) {

			if (isset($position->baseTotalReducedTax)) {
				$amount = (float) $position->baseTotalReducedTax;
			}
			else {
				$amount = isset($position->baseTotalUnreducedTax) ? (float) $position->baseTotalUnreducedTax : 0.0;
			}

			if ($amount == 0.0) {
				continue;
			}

			$rate = self::rateDecimal(isset($position->productData->taxRate) ? $position->productData->taxRate : 0);

			if (!isset($byRate[$rate])) {
				$byRate[$rate] = 0.0;
			}
			$byRate[$rate] += $amount;
		}

		ksort($byRate, SORT_NUMERIC);

		$factor = self::cartFactor($inBaseCurrency);
		$out = array();

		foreach ($byRate as $rate => $amount) {
			$amount = ($factor === 1.0) ? $amount : round($amount * $factor, 2);
			$out[] = array(
				'rate'      => (string) $rate,
				'amount'    => self::decimal($amount),
			) + self::currencyOf($amount, $inBaseCurrency);
		}

		return $out;

	}

}
