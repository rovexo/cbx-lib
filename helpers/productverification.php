<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Checks whether an authored product actually works — and says what is wrong with it when it does not.
 *
 * WHY THIS EXISTS
 * ---------------
 * Every other authoring surface can write a product. None of them can look at one. That asymmetry
 * is dangerous here in a way it is not elsewhere, and ConfigboxRuleAuthoringHelper's own docstring
 * says why:
 *
 *   "a malformed rule does not throw, it evaluates to false, which HIDES the question it governs.
 *    A rule authored wrongly looks exactly like a rule authored correctly until someone notices a
 *    missing option in the storefront."
 *
 * The same is true of a formula that silently returns 0, of a required question whose only answer
 * is unpublished, and of a rule that points at an answer belonging to another product. All of them
 * store cleanly, none of them throws, and the store sells the wrong thing until a human notices.
 * So: a read-only check, callable by anything that authors — the MCP tools, the REST API, the CLI,
 * and the back-office assistant.
 *
 * WHAT IT IS NOT. It does not prove a product correct. It runs ONE configuration (the defaults, or
 * selections the caller names) and reports what is true of it, plus the structural faults that are
 * true regardless of configuration. A product with twenty interacting rules has more states than
 * this will ever walk. The findings it does report are real; silence is not a guarantee.
 *
 * THE SCRATCH POSITION - the part that is easy to get wrong
 * --------------------------------------------------------
 * Evaluating a configuration needs a cart position, and the obvious way to get one is
 * ConfigboxModelConfiguratorpage::ensureProperCartEnvironment(). That is the WRONG call here: it is
 * session-bound by design (session user, session cart, session position), so an admin who ran this
 * from the back office would find their own storefront cart filling with scratch positions.
 *
 * This builds its own instead - a cart of its own, a position in it - and deletes both afterwards.
 * One subtlety: createPosition() calls setId(), which writes `cart_position_id` into the SESSION.
 * Left alone, the caller's next storefront request would pick up a position that no longer exists.
 * So the session value is saved before and restored after, in a finally block, including when the
 * evaluation throws.
 *
 * @see ConfigboxConfiguratorApiHelper  the runtime projections this reads through
 * @see ConfigboxRuleAuthoringHelper    the round-trip that validates a stored rule's references
 */
class ConfigboxProductVerificationHelper {

	/** Findings that mean the product cannot be bought, or a question can never be seen. */
	const SEVERITY_BLOCKER = 'blocker';

	/** Findings that are probably a mistake but may be deliberate. */
	const SEVERITY_WARNING = 'warning';

	/** Observations worth reporting that are not faults. */
	const SEVERITY_NOTE = 'note';

	/** The code of findings that come from the store's own checks. @see checkStoreRules */
	const CODE_STORE_CHECK = 'store-check';

	/**
	 * Verifies a product and returns what it found.
	 *
	 * @param int   $productId
	 * @param array $selections {questionId => selection} to configure before checking. Empty means
	 *                          the product's own defaults - the state a customer arrives in.
	 * @return array{productId: int, title: string, published: bool, configuration: array,
	 *               pages: array[], questions: array[], calculations: array[], pricing: array|null,
	 *               openQuestions: array[], buyable: bool, findings: array[], summary: array}
	 * @throws Exception if the product does not exist
	 */
	public static function verify($productId, array $selections = array()) {

		$productId = (int) $productId;

		$productModel = KenedoModel::getModel('ConfigboxModelProduct');
		$product = $productModel->getProduct($productId);

		if (!$product) {
			throw new Exception('Product ' . $productId . ' does not exist.', 404);
		}

		$findings = array();

		// The structural checks first: they are true of the product itself, so they still hold if
		// the configuration below cannot be built at all.
		$pages = self::checkPages($productId, $findings);
		self::checkRuleReferences($productId, $findings);
		self::checkStoreRules($productId, $findings);

		$scratch = self::openScratchPosition($productId, $selections);

		try {

			$positionId = $scratch['positionId'];

			$questions = self::checkQuestions($productId, $positionId, $findings);
			$calculations = self::checkCalculations($productId, $positionId, $findings);

			$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

			$pricing = ConfigboxConfiguratorApiHelper::projectPricing($positionModel->getPricing($positionId), $productId);
			$openQuestions = ConfigboxConfiguratorApiHelper::getOpenQuestions($positionId);

			$configuration = array();

			foreach ($questions as $question) {
				if ($question['reachable'] && $question['selection'] !== null && $question['selection'] !== '') {
					$configuration[(string) $question['id']] = $question['selection'];
				}
			}

		}
		finally {
			self::closeScratchPosition($scratch);
		}

		// Buyable means: every question a customer would actually be asked can be answered. An open
		// question is not itself a fault - a fresh configuration is meant to have some - but a
		// REQUIRED one with nothing selectable is a product nobody can order.
		$buyable = true;

		foreach ($findings as $finding) {
			if ($finding['severity'] === self::SEVERITY_BLOCKER) {
				$buyable = false;
				break;
			}
		}

		return array(
			'productId'     => $productId,
			'title'         => (string) $product->title,
			'published'     => !empty($product->published),
			'configuration' => $configuration,
			'pages'         => $pages,
			'questions'     => $questions,
			'calculations'  => $calculations,
			'pricing'       => $pricing,
			'openQuestions' => $openQuestions,
			'buyable'       => $buyable,
			'findings'      => $findings,
			'summary'       => self::summarise($findings),
		);

	}

	/**
	 * The configuration a customer starts with - the product's preset answers - as the engine sees
	 * it, on a throwaway position (see the class comment): its price, and whether it could go into the
	 * cart as it is. What ConfigboxConfiguratorApiHelper::getStartingConfiguration() caches.
	 *
	 * @param int $productId
	 * @return array{pricing: array, complete: bool} pricing: the `total` block of
	 *               ConfigboxModelCartposition::getPricing() (priceNet, priceGross, ... in the current
	 *               currency), empty when there is none; complete: no required question is open
	 * @throws Exception if the throwaway position cannot be made
	 */
	public static function getStartingState($productId) {

		// One transaction: the customer, the cart, the position and their deletion are one wait for the disk, not four.
		// A product list whose cache is empty does this for every product.
		list($pricing, $missing) = Cbx::get(Database::class)->transaction(static function () use ($productId) {

			$scratch = self::openScratchPosition((int) $productId, array());

			try {
				$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
				return array(
					$positionModel->getPricing($scratch['positionId']),
					$positionModel->getMissingSelections(NULL, $scratch['positionId']),
				);
			}
			finally {
				self::closeScratchPosition($scratch);
			}

		});

		return array(
			'pricing'  => (is_array($pricing) && isset($pricing['total']) && is_array($pricing['total'])) ? $pricing['total'] : array(),
			'complete' => empty($missing),
		);

	}

	/**
	 * A product needs somewhere to put its questions, and a page nobody can reach is dead weight.
	 *
	 * @param int     $productId
	 * @param array[] $findings by reference
	 * @return array[]
	 */
	protected static function checkPages($productId, array &$findings) {

		// The admin model rather than ConfigboxModelConfiguratorpage::getPages(), which filters to
		// published pages - and an unpublished page holding the product's questions is exactly the
		// kind of thing this is here to notice. getRecords() resolves the translatable title.
		$model = KenedoModel::getModel('ConfigboxModelPages');
		$ordering = array('propertyName' => 'ordering', 'direction' => 'ASC');
		$rows = $model->getRecords(array('pages.product_id' => (int) $productId), array(), $ordering);

		$pages = array();
		$publishedPages = 0;

		foreach ($rows as $row) {

			// In the storefront builder a draft counts as published: the question is how the product is once released
			ConfigboxDraftVisibility::present('page', $row);

			$questionIds = ConfigboxAssignmentsHelper::getPageQuestionIds((int) $row->id);

			$page = array(
				'id'            => (int) $row->id,
				'title'         => (string) $row->title,
				'published'     => !empty($row->published),
				'questionCount' => count($questionIds),
			);

			if ($page['published']) {

				$publishedPages++;

				if ($page['questionCount'] === 0) {
					$findings[] = self::finding(self::SEVERITY_WARNING, 'PAGE_EMPTY',
						'Page "' . $page['title'] . '" is published but has no questions on it.',
						array('pageId' => $page['id']));
				}

			}

			$pages[] = $page;

		}

		if ($publishedPages === 0) {
			$findings[] = self::finding(self::SEVERITY_BLOCKER, 'NO_PUBLISHED_PAGE',
				'The product has no published configurator page, so it cannot be configured at all.');
		}

		return $pages;

	}

	/**
	 * The store's own conventions: event `onValidateProduct` ($productId). An observer answers with what is not as this
	 * store wants it - sentences, each a string or array('message' => ..., 'severity' => SEVERITY_WARNING or
	 * SEVERITY_NOTE) - or with nothing. They are warnings, never blockers: the administrator may release anyway.
	 *
	 * @param int   $productId
	 * @param array $findings
	 */
	protected static function checkStoreRules($productId, array &$findings) {

		try {
			$answers = KenedoObserver::triggerEvent('onValidateProduct', array($productId));
		}
		catch (Throwable $e) {
			// A broken check of the store must not hide what the others found
			KLog::logException($e);
			$answers = array(array(KText::_('VERIFY_STORE_CHECK_FAILED', 'A check of this store could not be carried out. See the ConfigBox error log.')));
		}

		foreach ($answers as $answer) {
			foreach (is_array($answer) ? (isset($answer['message']) ? array($answer) : $answer) : array($answer) as $item) {

				$message = trim((string) (is_array($item) ? ($item['message'] ?? '') : (is_string($item) ? $item : '')));

				if ($message !== '') {
					$isNote = is_array($item) && ($item['severity'] ?? '') === self::SEVERITY_NOTE;
					$findings[] = self::finding($isNote ? self::SEVERITY_NOTE : self::SEVERITY_WARNING, self::CODE_STORE_CHECK, $message);
				}
			}
		}
	}

	/**
	 * Round-trips every stored rule through the authoring vocabulary to find references that cannot
	 * resolve — the fault that hides a question forever and never announces itself.
	 *
	 * The check IS the round trip: decode() turns the stored token stream into the nested form, and
	 * encode() with reference validation on reports what does not exist or does not belong to this
	 * product. No second implementation of what a valid reference is, so this cannot drift from what
	 * the authoring surfaces accept.
	 *
	 * A rule this helper cannot express round-trips as {"raw": …} and validates trivially; that is
	 * correct rather than a gap, because such a rule was not written through the vocabulary and its
	 * references were never the vocabulary's to check.
	 *
	 * @param int     $productId
	 * @param array[] $findings by reference
	 * @return void
	 */
	protected static function checkRuleReferences($productId, array &$findings) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("
		SELECT q.`id`, q.`rules`, 'question' AS `kind`
		FROM `#__cbx_questions` AS q
		INNER JOIN `#__cbx_pages` AS p ON p.`id` = q.`page_id`
		WHERE p.`product_id` = :productId AND q.`rules` != '' AND q.`rules` IS NOT NULL", array('productId' => (int) $productId));

		$rows = $db->loadObjectList();

		$db->setPreparedQuery("
		SELECT a.`id`, a.`rules`, 'answer' AS `kind`
		FROM `#__cbx_answers` AS a
		INNER JOIN `#__cbx_questions` AS q ON q.`id` = a.`question_id`
		INNER JOIN `#__cbx_pages` AS p ON p.`id` = q.`page_id`
		WHERE p.`product_id` = :productId AND a.`rules` != '' AND a.`rules` IS NOT NULL", array('productId' => (int) $productId));

		$rows = array_merge($rows, $db->loadObjectList());

		foreach ($rows as $row) {

			try {
				$decoded = ConfigboxRuleAuthoringHelper::decode($row->rules);
			}
			catch (Exception $e) {
				$findings[] = self::finding(self::SEVERITY_BLOCKER, 'RULE_UNREADABLE',
					'The rule on ' . $row->kind . ' ' . (int) $row->id . ' cannot be read: ' . $e->getMessage(),
					array($row->kind . 'Id' => (int) $row->id));
				continue;
			}

			$result = ConfigboxRuleAuthoringHelper::encode($decoded, (int) $productId, true);

			foreach ($result['errors'] as $error) {
				$findings[] = self::finding(self::SEVERITY_BLOCKER, 'RULE_BAD_REFERENCE',
					'The rule on ' . $row->kind . ' ' . (int) $row->id . ' cannot hold: ' . $error,
					array($row->kind . 'Id' => (int) $row->id));
			}

		}

	}

	/**
	 * Walks every question of the product against the live configuration.
	 *
	 * Reachability comes from the engine's own applies(), and what can be picked comes from
	 * ConfigboxConfiguratorApiHelper::getAvailability() rather than a second reading of the same
	 * two axes — so this cannot disagree with what the storefront shows.
	 *
	 * @param int     $productId
	 * @param int     $positionId
	 * @param array[] $findings by reference
	 * @return array[]
	 */
	protected static function checkQuestions($productId, $positionId, array &$findings) {

		$availability = array();

		foreach (ConfigboxConfiguratorApiHelper::getAvailability($positionId) as $entry) {
			$availability[(int) $entry['id']] = $entry;
		}

		$configuration = ConfigboxConfiguration::getInstance($positionId);

		$out = array();

		foreach (ConfigboxAssignmentsHelper::getProductQuestionIds($productId) as $questionId) {

			$question = ConfigboxQuestion::getQuestion($questionId);

			if (!$question) {
				continue;
			}

			$reachable = (!empty($question->published) && $question->applies());
			$selection = $configuration->getSelection($question->id);

			$entry = array(
				'id'        => (int) $question->id,
				'title'     => (string) $question->title,
				'type'      => (string) $question->getType(),
				'published' => !empty($question->published),
				'required'  => !empty($question->required),
				'reachable' => $reachable,
				'answered'  => !$question->isEmptySelection($selection),
				'selection' => ($selection === null) ? null : (string) $question->getPublicSelection((string) $selection),
			);

			if (isset($availability[$entry['id']]['selectable'])) {
				$entry['selectableCount'] = count($availability[$entry['id']]['selectable']);
			}

			if (isset($availability[$entry['id']]['unselectable'])) {
				$entry['unselectableCount'] = count($availability[$entry['id']]['unselectable']);
			}

			// A published, answer-based question with no answers at all is always an authoring
			// accident: the question renders with nothing in it. Free-input types legitimately have
			// none, which is why the test is on the answer records rather than on the type.
			$hasAnswerRecords = (count($question->answers) > 0);
			$takesAnswers = self::typeTakesAnswers($question);

			if ($entry['published'] && $takesAnswers && !$hasAnswerRecords) {
				$findings[] = self::finding(
					$entry['required'] ? self::SEVERITY_BLOCKER : self::SEVERITY_WARNING,
					'QUESTION_WITHOUT_ANSWERS',
					'Question "' . $entry['title'] . '" is a ' . $entry['type'] . ' but has no answers, so there is nothing to pick.',
					array('questionId' => $entry['id']));
			}

			// The one that makes a product unsellable: it IS asked, it MUST be answered, and every
			// answer it has is ruled out or unavailable.
			if ($reachable && $entry['required'] && $hasAnswerRecords && empty($entry['selectableCount'])) {
				$findings[] = self::finding(self::SEVERITY_BLOCKER, 'REQUIRED_QUESTION_UNANSWERABLE',
					'Question "' . $entry['title'] . '" is required but none of its ' . count($question->answers)
						. ' answers can be selected in this configuration.',
					array('questionId' => $entry['id']));
			}

			// Hidden-and-required is reported because it is nearly always a rule mistake: a question
			// the customer never sees cannot be answered, and the engine will not ask for it. It is
			// a warning rather than a blocker because a rule that hides a required question in SOME
			// configurations is a legitimate and common pattern.
			if ($entry['published'] && !$reachable && $entry['required']) {
				$findings[] = self::finding(self::SEVERITY_WARNING, 'REQUIRED_QUESTION_HIDDEN',
					'Question "' . $entry['title'] . '" is required but its rule does not hold in this configuration, so it is not asked.',
					array('questionId' => $entry['id']));
			}

			$out[] = $entry;

			unset($question);

		}

		return $out;

	}

	/**
	 * Evaluates every calculation the product owns against the configuration.
	 *
	 * A calculation that returns 0 is the quiet failure worth naming: a formula reading a field that
	 * is empty, a matrix whose axes miss, a term pointing at a question on another product. It is a
	 * warning and not a blocker because zero is a perfectly good price for an included option.
	 *
	 * @param int     $productId
	 * @param int     $positionId
	 * @param array[] $findings by reference
	 * @return array[]
	 */
	protected static function checkCalculations($productId, $positionId, array &$findings) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("
		SELECT `id`, `name`, `type`
		FROM `#__cbx_calculations`
		WHERE `product_id` = :productId
		ORDER BY `id` ASC", array('productId' => (int) $productId));

		$rows = $db->loadObjectList();

		$model = KenedoModel::getModel('ConfigboxModelConfiguratorpage');

		$out = array();

		foreach ($rows as $row) {

			$entry = array(
				'id'    => (int) $row->id,
				'name'  => (string) $row->name,
				'type'  => (string) $row->type,
				'value' => null,
				'error' => null,
			);

			try {
				$entry['value'] = (float) $model->getCalculationResult((int) $row->id, $positionId);
			}
			catch (Exception $e) {
				$entry['error'] = $e->getMessage();
				$findings[] = self::finding(self::SEVERITY_BLOCKER, 'CALCULATION_ERROR',
					'Calculation "' . $entry['name'] . '" failed: ' . $e->getMessage(),
					array('calculationId' => $entry['id']));
			}

			if ($entry['error'] === null && $entry['value'] == 0) {
				$findings[] = self::finding(self::SEVERITY_WARNING, 'CALCULATION_ZERO',
					'Calculation "' . $entry['name'] . '" evaluates to 0 in this configuration. That is correct for an included option, and a silent failure otherwise.',
					array('calculationId' => $entry['id']));
			}

			$out[] = $entry;

		}

		return $out;

	}

	/**
	 * Whether a question of this type is meant to have answer records.
	 *
	 * Asked of the type class rather than of a hardcoded list, so a customization's own question
	 * type answers for itself.
	 *
	 * @param ConfigboxQuestion $question
	 * @return bool
	 */
	protected static function typeTakesAnswers($question) {

		$className = ConfigboxQuestion::getTypeClassName($question->getType());

		if (!$className || !class_exists($className)) {
			// Unknown type: assume it does not, so an unrecognised custom type is never accused of
			// missing answers it was never supposed to have.
			return false;
		}

		return method_exists($className, 'takesAnswers') ? (bool) call_user_func(array($className, 'takesAnswers')) : self::typeTakesAnswersByConvention($question);

	}

	/**
	 * The fallback for a type class that does not declare itself: the stock types that are lists of
	 * answers. Deliberately a short, explicit list — guessing from the rendered markup would be
	 * worse than being wrong about a type nobody uses.
	 *
	 * @param ConfigboxQuestion $question
	 * @return bool
	 */
	protected static function typeTakesAnswersByConvention($question) {

		$answerBased = array('dropdown', 'radiobuttons', 'checkbox', 'images', 'choices', 'cards', 'quantityanswers');

		return in_array($question->getType(), $answerBased, true);

	}

	/**
	 * Creates a throwaway customer, a cart of theirs and a position in it, pre-seeded with the
	 * caller's selections.
	 *
	 * WHY A THROWAWAY CUSTOMER AND NOT THE CALLER. Three reasons, and the first is not negotiable:
	 * `#__cbx_carts.user_id` is a real foreign key to `#__cbx_users`, and the acting
	 * user in an MCP or CLI process is 0 — a cart for user 0 fails the constraint outright. Second,
	 * the caller of this is an ADMIN, and hanging scratch carts off their id makes the admin's own
	 * cart history a debris field. Third, the teardown becomes trivial: the FK cascades, so deleting
	 * the one user row takes the cart and its positions with it.
	 *
	 * The consequence worth knowing when reading the result: a fresh anonymous customer is in the
	 * store's DEFAULT customer group, so the prices and availability reported here are the ones a
	 * new visitor sees. A product priced differently for a trade group verifies against the default.
	 *
	 * @param int   $productId
	 * @param array $selections
	 * @return array{userId: int, cartId: int, positionId: int, userSnapshot: int|null, previousPositionId: int}
	 * @throws Exception if the throwaway customer cannot be created
	 */
	protected static function openScratchPosition($productId, array $selections) {

		// Both saved BEFORE anything is created: createCart() reads the acting user, and
		// createPosition() calls setId(), which writes the position into the session.
		$userSnapshot = ConfigboxUserHelper::getUserIdSnapshot();
		$previousPositionId = (int) KSession::get('cart_position_id', 0, 'com_configbox');

		$userId = ConfigboxUserHelper::createNewUser();

		if (!$userId) {
			throw new Exception('Could not create the throwaway customer the verification configures as.');
		}

		ConfigboxUserHelper::setUserId($userId);

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		$cartId = $cartModel->createCart();

		// The position is created EMPTY and the selections are applied afterwards, through the
		// configurator's own setSelection task. createPosition() takes a selections argument and it
		// looked like the obvious way to seed one, but it writes them straight into the configuration
		// - which skips the normalisation and validation the runtime API applies on the way in. For a
		// simple answer id the two agree; for a COMPOSITE selection (a customization's dimensions,
		// length-of-run, quantity-answers) they do not, and the value lands in a form the rules
		// engine does not read. The symptom is the worst kind: the value stores, reads back
		// correctly, and silently fails to satisfy any rule that tests it - so a verification of a
		// rule on a custom question type reported the rule broken when the rule was fine.
		//
		// Going through the task means this cannot drift from what a real customer's selection does,
		// which is the same reason every other surface in the component goes through it.
		$positionId = $positionModel->createPosition($cartId, (int) $productId);

		foreach ($selections as $questionId => $selection) {

			$response = json_decode(ConfigboxCliHelper::runTask('configuratorpage', 'setSelection', array(
				'cartPositionId' => (int) $positionId,
				'questionId'     => (int) $questionId,
				'selection'      => (string) $selection,
				'confirmed'      => 1,
			)), true);

			// A nested task sets the host response status; left alone, a refused selection would send
			// the caller's own answer out under a 422. The MCP transport reads that as a failed call.
			KenedoPlatform::p()->setResponseStatus(200);

			if (!is_array($response) || empty($response['data'])) {
				KLog::log('Verification could not apply selection '.$questionId.' = '.$selection, 'warning');
			}

		}

		return array(
			'userId'             => (int) $userId,
			'cartId'             => (int) $cartId,
			'positionId'         => (int) $positionId,
			'userSnapshot'       => $userSnapshot,
			'previousPositionId' => $previousPositionId,
		);

	}

	/**
	 * Deletes the throwaway customer — which cascades to the cart and its positions — and gives the
	 * session back the acting user and the position it had.
	 *
	 * The row deletion is fail-soft on purpose: a verification that reported its findings and then
	 * failed to tidy up has still done its job, and throwing here would replace a useful answer with
	 * a cleanup error. The session restore is NOT inside that try, because a session left pointing at
	 * a user or a position that has just been deleted is the one outcome that would damage the caller.
	 *
	 * @param array $scratch as returned by openScratchPosition()
	 * @return void
	 */
	protected static function closeScratchPosition(array $scratch) {

		try {

			$db = KenedoPlatform::getDb();

			$db->setPreparedQuery("DELETE FROM `#__cbx_users` WHERE `id` = :userId",
				array('userId' => (int) $scratch['userId']));
			$db->query();

		}
		catch (Exception $e) {
			KLog::log('Could not remove the verification scratch customer ' . $scratch['userId'] . ': ' . $e->getMessage(), 'warning');
		}

		ConfigboxUserHelper::restoreUserIdSnapshot($scratch['userSnapshot']);
		KSession::set('cart_position_id', (int) $scratch['previousPositionId'], 'com_configbox');

		KenedoModel::getModel('ConfigboxModelCartposition')->forgetMemoizedData();
		KenedoModel::getModel('ConfigboxModelCart')->forgetMemoizedData();

	}

	/**
	 * @param string $severity
	 * @param string $code
	 * @param string $message
	 * @param array  $context
	 * @return array{severity: string, code: string, message: string}
	 */
	protected static function finding($severity, $code, $message, array $context = array()) {

		return array_merge(array(
			'severity' => $severity,
			'code'     => $code,
			'message'  => $message,
		), $context);

	}

	/**
	 * @param array[] $findings
	 * @return array{blockers: int, warnings: int, notes: int}
	 */
	protected static function summarise(array $findings) {

		$summary = array('blockers' => 0, 'warnings' => 0, 'notes' => 0);

		foreach ($findings as $finding) {

			if ($finding['severity'] === self::SEVERITY_BLOCKER) {
				$summary['blockers']++;
			}
			elseif ($finding['severity'] === self::SEVERITY_WARNING) {
				$summary['warnings']++;
			}
			else {
				$summary['notes']++;
			}

		}

		return $summary;

	}

}
