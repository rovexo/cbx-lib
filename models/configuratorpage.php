<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxModelConfiguratorPage extends KenedoModel {

	protected $memoPages = array();
	protected $memoProductPages = array();

	/** Forgets the pages read so far - for a request that changes them, or what it may see of them. */
	public function forgetMemoizedData() {
		$this->memoPages = array();
		$this->memoProductPages = array();
	}

	/**
	 * @param int $pageId
	 * @return ConfigboxPageData
	 * @throws Exception
	 */
	function getPage($pageId) {

		if ($pageId == 0 || intval($pageId) != $pageId) {
			$msgPublic = 'Called getPage without a valid page id. Supplied $pageId was '.var_export($pageId, true).'.';
			KLog::log($msgPublic.' Backtrace:'."\n".var_export(debug_backtrace(false), true), 'error');
			throw new Exception($msgPublic, 500);
		}

		if (empty($this->memoPages[$pageId])) {

			$model = KenedoModel::getModel('ConfigboxModelPages');
			$page = ConfigboxDraftVisibility::present('page', $model->getRecord($pageId));

			$this->augmentPage($page);

			$this->memoPages[$pageId] = $page;
			
		}
		
		return $this->memoPages[$pageId];
	}

	/**
	 * Returns an array or pages (same structure as getPage)
	 * @param int $productId
	 *
	 * @return ConfigboxPageData[]
	 * @throws Exception if $productId is zeroish or otherwise invalid
	 */
	function getPages($productId) {

		if ($productId == 0 || intval($productId) != $productId) {
			$msgPublic = 'Called getPages without a valid product id. Supplied $productId was '.var_export($productId, true).'.';
			KLog::log($msgPublic.' Backtrace:'."\n".var_export(debug_backtrace(false), true), 'error');
			throw new Exception($msgPublic, 500);
		}

		if (empty($this->memoProductPages[$productId])) {

			$model = KenedoModel::getModel('ConfigboxModelPages');
			$filters = array(
				'pages.product_id' => $productId,
				'pages.published'  => 1,
			);

			// The builder's drafts are not published: read all, keep what it sees
			if (ConfigboxDraftVisibility::isOn()) {
				unset($filters['pages.published']);
			}

			$ordering = array('propertyName'=>'ordering', 'direction'=>'ASC');
			$pages = array_values(ConfigboxDraftVisibility::filterVisible('page', $model->getRecords($filters, array(), $ordering)));

			foreach($pages as $page) {
				$this->augmentPage($page);
			}

			$this->memoProductPages[$productId] = $pages;

		}

		return $this->memoProductPages[$productId];

	}

	/**
	 * @param ConfigboxRecordPage|ConfigboxPageData $page In: as hydrated by ConfigboxModelPages::getRecord().
	 *                                                    Out: augmented to the ConfigboxPageData shape.
	 */
	protected function augmentPage(&$page) {

		if ($page) {

			if (KenedoPlatform::getName() == 'magento2') {
                $page->url = '#page-'.$page->id;
            } else {
				$page->url = KLink::getRoute('index.php?option=com_configbox&view=configuratorpage&prod_id='.intval($page->product_id).'&page_id='.intval($page->id));
			}

		}

	}

	/**
	 * @param int $pageId
	 * @return ConfigboxQuestion[] $questions Array of ConfigboxQuestion objects (be aware -> may be sub classes)
	 * @deprecated Dropped in CB 4.0
	 */
	function getQuestions($pageId) {
		
		$questionIds = ConfigboxAssignmentsHelper::getPageQuestionIds($pageId);

		if (!$questionIds) {
			$questionIds = array();
		}

		$questions = array();
		foreach ($questionIds as $questionId) {
			$questions[$questionId] = ConfigboxQuestion::getQuestion($questionId);
		}
		return $questions;

	}

	/**
	 * @param int $productId
	 * @param int $pageId
	 * @return null|StdClass
	 * @deprecated Dropped in CB 4.0
	 */
	function getNextAndPrevPageId($productId, $pageId) {
		
		$pages = ConfigboxAssignmentsHelper::getProductPageIds($productId);
		
		if (!count($pages)) {
			return NULL;
		}
		
		$sortedPages = array();
		foreach ($pages as $page) {
			$sortedPages[] = $page;
		}
		
		$i = 0;
		$current = 0;
		foreach ($sortedPages as $sortedPageId) {
			if ($sortedPageId == $pageId) {
				$current = $i;
				break;
			}
			$i++;
		}
		
		$return = new stdClass();
		$return->prevPageId = ( isset($sortedPages[$current-1]) ) ? $sortedPages[$current-1] : NULL;
		$return->nextPageId = ( isset($sortedPages[$current+1]) ) ? $sortedPages[$current+1] : NULL;
		
		return $return;
	
	}

	/**
	 * Checks if there is a temporary user, an unordered cart and a matching and unfinished position for the given product.
	 * Creates any of those if necessary.
	 * @param int $productId
	 * @return int $positionId
	 */
	function ensureProperCartEnvironment($productId) {

		if (empty($productId) || !is_numeric($productId)) {
			KLog::log('Invalid product ID as parameter. Var content was '.var_export($productId, true), 'error');
			throw new Exception('Trying to ensure proper cart environment with an invalid product ID', 500);
		}

		// Make sure we got a user
		$userId = ConfigboxUserHelper::getUserId();
		if ($userId == 0 || $userId === NULL) {
			$userId = ConfigboxUserHelper::createNewUser();
			ConfigboxUserHelper::setUserId($userId);
		}

		// Make sure we have a cart id
		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		if (!$cartModel->getSessionCartId()) {
			$cartId = $cartModel->createCart();
			$cartModel->setSessionCartId($cartId);
		}

		$cartId = $cartModel->getSessionCartId();

		// In case the session cart doesn't exist anymore
		if ($cartModel->cartExists($cartId) == false) {
			$cartId = $cartModel->createCart();
			$cartModel->setSessionCartId($cartId);
		}

		// In case the cart doesn't belong to the current user
		if ($cartModel->cartBelongsToUser($cartId, $userId) == false) {
			$cartId = $cartModel->createCart();
			$cartModel->setSessionCartId($cartId);
		}

		// A cart that became a quote or an order is closed (Commerce2FreezeService, cbx_closed_at): its lines
		// are that document's and nothing is added to it. The session may still point at it - an AI agent's
		// connection does after its first quote - so a new configuration starts a new cart. It used to land
		// in the closed one, where every tool then refused to change it.
		if ($this->cartIsClosed($cartId)) {
			KLog::log('Cart '.$cartId.' is closed (it became a document), creating new one.');
			$cartId = $cartModel->createCart();
			$cartModel->setSessionCartId($cartId);
		}

		$cart = $cartModel->getCartData($cartId);

		// Create a new cart in case the current cart cannot be added to anymore (when cart is checked out or similar)
		if (ConfigboxPermissionHelper::isPermittedAction('addToOrder', $cart) == false) {
			KLog::log('Adding to this cart not allowed, creating new one.');
			$cartId = $cartModel->createCart();
			$cartModel->setSessionCartId($cartId);
		}

		// Create a new position in case there is none yet or the current position is finished or isn't for the product
		// we deal with now.
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$positionId = $positionModel->getId();
		// If there is no position id, create a new position
		if (!$positionId) {
			KLog::log('No position is set, creating new one.');
			$positionId = $positionModel->createPosition($cartId, $productId);
		}

		$position = $positionModel->getPosition($positionId);

		if (!$position) {
			KLog::log('Position is ID is there, but position may have been auto-cleaned. Creating new one.');
			$positionId = $positionModel->createPosition($cartId, $productId);
			$position = $positionModel->getPosition($positionId);
		}

		// Check if the position we have belongs to the cart we have
		if ($position->cart_id != $cartId) {
			$positionId = $positionModel->createPosition($cartId, $productId);
		}

		// If the position is for a different product, create a new position
		if ($position->prod_id != $productId or $position->finished) {
			if ($position->finished) {
				KLog::log('Currently active position is finished, creating new one.');
			}
			else {
				KLog::log('Currently active position has a product diffent from the requested product. Creating new position.');
			}
			$positionId = $positionModel->createPosition($cartId, $productId);
		}

		return $positionId;

	}

	/**
	 * Whether a cart became a quote or an order (cbx_closed_at, migration 3.8.63). False where the column
	 * is not there yet.
	 *
	 * @param int $cartId
	 * @return bool
	 */
	protected function cartIsClosed($cartId) {

		if (ConfigboxModelCart::hasClosedAtColumn() == false) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `cbx_closed_at` FROM `#__configbox_carts` WHERE `id` = ".(int) $cartId);

		return (string) $db->loadResult() !== '';
	}

	/**
	 * Evaluates a ConfigBox calculation against a cart position's current configuration and
	 * returns the numeric result.
	 *
	 * General-purpose companion to ConfigboxQuestion::getMaximumValue()'s calc path: it lets any
	 * client (a custom question widget, a visualization, a price preview) ask the server for the
	 * live value of a named calculation without having to store a selection or reload the page.
	 * The stabilizer recommendation is one intended consumer, but nothing here is stabilizer
	 * specific.
	 *
	 * The configuration is read from the given cart position (ConfigboxConfiguration loads its
	 * selections from the position's session data, i.e. the customer's in-progress config), and
	 * any $simSelections passed in are layered on top as simulated selections. That overlay is
	 * what makes an in-progress, not-yet-stored value (e.g. a size the customer just typed but has
	 * not committed) reachable by the calculation — the caller sends its live per-question values
	 * and they win over whatever is in the session.
	 *
	 * OWNERSHIP AND BELONGING ARE THE CALLER'S JOB. This is a plain model method; it does not read
	 * the request or check the session user. The controller task (getCalculationResult) validates
	 * that the current user owns $positionId and that $calculationId belongs to that position's
	 * product before calling this. Callers reaching it by another path must do the same.
	 *
	 * @param int        $calculationId  the #__configbox_calculations id to evaluate
	 * @param int        $positionId     the cart position whose configuration to evaluate against
	 * @param array      $simSelections  optional {questionId => selectionString} overlaid as
	 *                                   simulated selections (client's live, maybe-unstored values)
	 * @param int|null   $regardingQuestionId  passed through to the calculation as the "regarding"
	 *                                   question (some calc terms are relative to a question); NULL
	 *                                   when the calculation is standalone
	 * @return float  the calculation result as a float (0.0 when the calculation yields nothing)
	 * @throws Exception if the calculation does not exist or does not belong to the position's product
	 */
	function getCalculationResult($calculationId, $positionId, $simSelections = array(), $regardingQuestionId = null) {

		$calculationId = (int)$calculationId;
		$positionId = (int)$positionId;

		if (!$calculationId) {
			throw new Exception('Called getCalculationResult without a valid calculation id.', 500);
		}
		if (!$positionId) {
			throw new Exception('Called getCalculationResult without a valid cart position id.', 500);
		}

		// Load the calculation record and the position so we can prove the calculation belongs to
		// the product being configured (a calculation is scoped to one product via product_id).
		$calcModel = KenedoModel::getModel('ConfigboxModelCalculations');
		$calculation = $calcModel->getRecord($calculationId);

		if (!$calculation) {
			throw new Exception('Calculation '.$calculationId.' does not exist.', 404);
		}

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$position = $positionModel->getPosition($positionId);

		if (!$position) {
			throw new Exception('Cart position '.$positionId.' does not exist.', 404);
		}

		if (intval($calculation->product_id) !== intval($position->prod_id)) {
			throw new Exception('Calculation '.$calculationId.' does not belong to the product of cart position '.$positionId.'.', 403);
		}

		// Bind the configuration to THIS position (its session selections = the live config) and
		// overlay the caller's simulated selections so in-progress, unstored values are honoured.
		$configuration = ConfigboxConfiguration::getInstance($positionId);

		if (!empty($simSelections) && is_array($simSelections)) {
			foreach ($simSelections as $questionId => $selection) {
				$questionId = (int)$questionId;
				if ($questionId > 0) {
					$configuration->setSimSelection($questionId, $selection);
				}
			}
		}

		$selections = $configuration->getSelections();

		// Same entry point the core uses for a question's calculated min/max value. A NULL/'' result
		// (empty calculation) becomes 0.0 so the caller always gets a number.
		$regardingQuestionId = ($regardingQuestionId === null) ? null : (int)$regardingQuestionId;
		$result = ConfigboxCalculation::calculate($calculationId, $regardingQuestionId, null, $selections);

		return ($result === null || $result === '') ? 0.0 : floatval($result);

	}
}