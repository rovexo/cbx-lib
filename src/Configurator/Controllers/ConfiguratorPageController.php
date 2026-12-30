<?php

namespace Rovexo\CbxCore\Configurator\Controllers;

use ConfigboxApiResponse;
use ConfigboxBuyingOptions;
use ConfigboxCacheHelper;
use ConfigboxCalculationPrices;
use ConfigboxChatAdvisorHelper;
use ConfigboxConfigurationLinks;
use ConfigboxConfiguratorApiHelper;
use ConfigboxConfiguratorHelper;
use ConfigboxDraftVisibility;
use ConfigboxFormTokenHelper;
use ConfigboxJsonResponse;
use ConfigboxLoginHelper;
use ConfigboxPermissionHelper;
use ConfigboxQuestion;
use ConfigboxRateLimitHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Configurator\Controllers\ConfiguratorPageController as ConfigboxControllerConfiguratorpage;
use Rovexo\CbxCore\Configurator\Models\ConfiguratorPageModel as ConfigboxModelConfiguratorPage;
use Rovexo\CbxCore\Configurator\Views\ConfiguratorPageView as ConfigboxViewConfiguratorpage;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Http\Routes as KenedoRouterHelper;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;

use function count;
use function defined;
use function function_exists;
use function header;
use function intval;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function ob_clean;
use function sprintf;
use function str_replace;

#[LegacyName('ConfigboxControllerConfiguratorpage')]
class ConfiguratorPageController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'configuratorpage';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * The configurator's tasks that change the visitor's own configuration are the runtime API's
	 * (ConfigboxRuntimeApiCatalog): a POST, with the token or not from another site.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'makeSelection'          => KenedoController::GUARD_API,
			'setSelection'           => KenedoController::GUARD_API,
			'startConfiguration'     => KenedoController::GUARD_API,
			'finishConfiguration'    => KenedoController::GUARD_API,
			'addConfigurationToCart' => KenedoController::GUARD_API,
			'createConfigurationLink' => KenedoController::GUARD_API,
			'openConfigurationLink'  => KenedoController::GUARD_API,
			'restoreConfiguration'   => KenedoController::GUARD_API,
		);
	}

	/**
	 * @return ConfigboxModelConfiguratorpage $model
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelConfiguratorpage');
	}

	/**
	 * @return ConfigboxViewConfiguratorpage
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewConfiguratorpage');
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * THE LOGIN GATE, in front of every task of this controller.
	 *
	 * When the store runs the configurator for signed-in customers only (setting
	 * `configurator_requires_login`), a guest must not reach any of it - not the page, not a
	 * selection, not a cart position, not the explain/preview endpoints that read one. One check
	 * here, before the task is even looked up, rather than a line at the top of thirty tasks that
	 * the next task would forget.
	 *
	 * The refusal takes the shape the caller can show: the full-page `display` renders the
	 * login-required view (a note and the platform's sign-in link, where the configurator would
	 * have been); everything else on this controller is an XHR or API task and gets the API
	 * contract's 403, so a client that lost its session mid-configuration sees LOGIN_REQUIRED
	 * rather than a half-rendered page in a JSON slot.
	 *
	 * @param string $task
	 * @see ConfigboxPermissionHelper::canUseConfigurator()
	 */
	public function execute($task) {

		if (ConfigboxPermissionHelper::canUseConfigurator() == false) {

			if ($task == 'display') {
				KenedoView::getView('ConfigboxViewLoginrequired')->display();
			}
			else {
				// The sign-in URL rides along as meta, so a page whose session ended under it (a
				// logout in another tab, an expired session) can take the visitor there instead of
				// showing a refusal it cannot act on - configbox/server follows it.
				ConfigboxLoginHelper::getLoginRequiredResponse(KText::_('Please sign in to use the configurator.'))->send();
			}

			return;
		}

		parent::execute($task);

	}

	/**
	 * Outputs the configurator page view
	 */
	function display() {

		// Fix labels (in case of language change with JoomFish or when labels have changed)
		if ((KRequest::getInt('prod_id', 0) == 0 && !empty($GLOBALS['productLabel'])) || (KRequest::getInt('page_id', 0) == 0 && !empty($GLOBALS['pageLabel']) )) {
			KLog::log('No cat or prod id, but label found. Trying to fix label (prodlabel: "'.$GLOBALS['productLabel'].'", page label: "'.$GLOBALS['pageLabel'].'", prod_id:"'.KRequest::getInt('prod_id',0).'", page_id:"'.KRequest::getInt('page_id',0).'")','debug');
			KenedoModel::getModel('ConfigboxModelProduct')->fixLabels();
		}

		// An address with a product and no page means the product's first one (Urls::getConfiguratorPageUrl())
		$pageId = KRequest::getInt('page_id', 0) ?: (int) KenedoRouterHelper::getFirstPageId(KRequest::getInt('prod_id', 0));

		$this->getDefaultView()->setPageId($pageId)->display();

		// The chat advisor floats above the page, independent of the chosen page template. It
		// renders HERE - the full-page path - and deliberately not in the view's display(), which
		// also produces the fragment getPageHtml/switchPage inject into a page that already has
		// the panel. Only when configured (data/store/private/settings/chatadvisor.json) - see
		// ConfigboxChatAdvisorHelper::getPanelHtml(), which a platform without these controllers calls too.
		echo ConfigboxChatAdvisorHelper::getPanelHtml('configurator');
	}

	function getPageHtml() {
		$pageId = KRequest::getInt('pageId', 0);
		echo $this->getDefaultView()->setPageId($pageId)->getHtml();
	}

	/**
	 * Renders JSON data about with missing selections for the current cart position.
	 *
	 * @throws Exception
	 */
	function getMissingSelectionsProduct() {
		$positionId = KRequest::getInt('cartPositionId', null);
		// A configuration named in the request must be the visitor's; without one, the session's current one
		if ($positionId && !$this->requireOwnedPosition()) {
			return;
		}
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$missingSelections = $positionModel->getMissingSelections(null, $positionId);
		echo json_encode($missingSelections);
	}

	/**
	 * Renders JSON data about with missing selections for the current cart position, but only for the given page.
	 *
	 * @throws Exception
	 */
	function getMissingSelectionsPage() {
		$positionId = KRequest::getInt('cartPositionId', null);
		$pageId = KRequest::getInt('pageId', null);
		// A configuration named in the request must be the visitor's; without one, the session's current one
		if ($positionId && !$this->requireOwnedPosition()) {
			return;
		}
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$missingSelections = $positionModel->getMissingSelections($pageId, $positionId);
		echo json_encode($missingSelections);
	}

	/**
	 * @throws Exception
	 * @depecated Use getMissingSelectionsProduct() instead
	 */
	function getMissingSelections() {
		$this->getMissingSelectionsProduct();
	}

	/**
	 * Requested via XHR by JS: com_configbox.sendSelectionToServer()
	 * It handles a make a change in the configuration, and sends a JSON string with comprehensive info and instructions
	 * back. The data returned is handled in the browser with configbox/configurator.processServerResponse().
	 *
	 * @throws Exception
	 */
	function makeSelection() {

		KLog::start('99 total for ConfigboxControllerConfiguratorpage:makeSelection');

		KLog::start('01 prepare');

		// Set input variables
		$questionId = KRequest::getInt('questionId', false);
		$selection = KRequest::getString('selection', false);
		$pageId = KRequest::getInt('pageId', 0);
		$gotConfirmation = (KRequest::getInt('confirmed', 0) != 0);

		// We do this because the standalone CB does not deal with en-GB, en-US and alike yet
		$languageTag = KRequest::getString('languageTag');
		KText::setLanguage($languageTag);

		// The page names its configuration. One that is not the visitor's is refused, and never replaced by the
		// session's current configuration, which may be another tab's. The page then starts its configuration anew
		// (configbox/configurationsession) and sends the answer again.
		$requestedPositionId = KRequest::getInt('cart_position_id', 0);
		if ($requestedPositionId && KenedoModel::getModel('ConfigboxModelCartposition')->userOwnsPosition($requestedPositionId) == false) {
			ConfigboxApiResponse::notFound('CART_POSITION_NOT_FOUND', KText::_('Cart position does not exist or does not belong to your user account.'))->send();
			return;
		}

		// Process input and prepare the response
		$response = ConfigboxConfiguratorHelper::getMakeSelectionResponse($questionId, $selection, $pageId, $gotConfirmation);

		// Finally send the response
		$this->sendResponse($response);

	}

	/**
	 * Helper method for self::makeSelection to render the JSON data.
	 * @param $response
	 */
	protected function sendResponse($response) {

		// Run postMakeSelection to send more info along
		if (function_exists('postMakeSelection')) {
			postMakeSelection($response);
		}

		// What the page's questions show of the configuration as it stands now (ConfigboxQuestion::getDisplayValues()).
		// Nothing was stored when the engine refused the selection or asks to confirm it.
		if (is_array($response) && empty($response['error']) && empty($response['confirmationText'])) {
			$displayValues = ConfigboxQuestion::getPageDisplayValues(KRequest::getInt('pageId', 0));
			if (count($displayValues)) {
				$response['displayValues'] = $displayValues;
			}
			// For starting the configuration anew when the session lost it (configbox/configurationsession), and
			// for the address bar and the button "Copy link" (configbox/configurationlinks) - the same code
			$positionId = (int) KenedoModel::getModel('ConfigboxModelCartposition')->getId();
			$response['restoreCode'] = ConfigboxConfigurationLinks::getRestoreCode($positionId);
			$response['configurationLinkCode'] = (ConfigboxConfigurationLinks::getCodeForPage($positionId) === '') ? '' : $response['restoreCode'];
		}

		// Selections leave in their public form - an upload record without the server path
		$response = ConfigboxConfiguratorApiHelper::publicMakeSelectionResponse($response);

		if (defined('CONFIGBOX_ENABLE_PERFORMANCE_TRACKING') && CONFIGBOX_ENABLE_PERFORMANCE_TRACKING) {
			KLog::stop('99 total for ConfigboxControllerConfiguratorpage:makeSelection');
			$response['performance']['counts'] = KLog::getCounts();
			$response['performance']['counts']['queries'] = KenedoPlatform::getDb()->getQueryCount();
			$response['performance']['queries'] = KenedoPlatform::getDb()->getQueryList();
			$response['performance']['totalQueryTime'] = KenedoPlatform::getDb()->getTotalQueryTime();
			$response['performance']['timings'] = KLog::getTimings();
		}

		ob_clean();
		header('Cache-Control: no-cache, must-revalidate');

		KenedoPlatform::p()->setDocumentMimeType('application/json');
		echo json_encode($response);

	}

	/**
	 * Which finish buttons apply to the person signed in now - asked by the configurator page after a sign-in
	 * on it (configbox/commerce2quotedialog). Changes nothing; what a button leads to checks again.
	 *
	 * @request int cartPositionId The configuration on the page (its product's price switches count)
	 * @response 200 for the buttons a host draws itself: mayOrder, mayQuote, needsLogin, blockedMessage
	 *               (ConfigboxBuyingOptions::forProduct()); for ConfigBox's own: quote, cart (bool), message (where no quote can be asked for: what they can do instead)
	 */
	function getFinishOptions() {

		$positionId = KRequest::getInt('cartPositionId');
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$position = ($positionId && $positionModel->userOwnsPosition($positionId)) ? $positionModel->getPosition($positionId) : null;
		$productId = $position ? (int) $position->prod_id : 0;

		$options = ConfigboxBuyingOptions::forConfigurator($productId);
		$product = ConfigboxBuyingOptions::forProduct($productId);

		ConfigboxApiResponse::ok(array(
			'quote'   => (bool) $options['quote'],
			'cart'    => (bool) $options['cart'],
			'message' => $options['quote'] ? '' : ConfigboxBuyingOptions::getNoQuoteSentence($productId),
			'mayOrder'       => (bool) $product->mayOrder,
			'mayQuote'       => (bool) $product->mayQuote,
			'needsLogin'     => (bool) $product->needsLogin,
			'blockedMessage' => (string) $product->blockedMessage,
		))->send();
	}

	/**
	 * Takes in cartPositionId from request data and adds product to the cart.
	 * Responds with object in JSON (success: true|false, redirectUrl to cart).
	 * @throws Exception
	 */
	function addConfigurationToCart() {

		try {
			$positionId = KRequest::getInt('cartPositionId');

			if (!$positionId) {
				throw new Exception('No cart position ID provided.');
			}

			$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

			// The page starts its configuration anew on this code (configbox/configurationsession) and asks again
			if ($positionModel->userOwnsPosition($positionId) == false) {
				echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setFeedback(KText::_('FEEDBACK_ADD_TO_CART_FAILED'))->setCustomData('code', 'CART_POSITION_NOT_FOUND')->toJson();
				return;
			}

			$position = $positionModel->getPosition($positionId);
			if (!$position) {
				throw new Exception('Cart position does not exist or does not belong to your user account.');
			}

			// Check for missing elements - of THIS position: the session's current one may be another tab's
			$missingSelections = $positionModel->getMissingSelections(NULL, $positionId);
			if (count($missingSelections) !== 0) {
				throw new Exception('Configuration is missing selections.');
			}

			// Set position's flag to finished
			$positionModel->editPosition($positionId, array('finished'=>1));

			// Fire the 'add to cart' event
			$cartModel = KenedoModel::getModel('ConfigboxModelCart');
			$cartDetails = $cartModel->getCartDetails($position->cart_id);

			KenedoObserver::triggerEvent('onConfigBoxAddToCart', array(&$cartDetails));

			$url = KLink::getRoute($cartDetails->redirectURL, false);

			echo ConfigboxJsonResponse::makeOne()->setSuccess(true)->setCustomData('redirectUrl', $url)->toJson();
		}
		catch (KenedoValidationException $e) {
			// Refused, and the message says why (a product nobody released yet)
			echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setFeedback($e->getMessage())->toJson();
		}
		catch (Exception $e) {
			KLog::logException($e);
			$msg = KText::_('FEEDBACK_ADD_TO_CART_FAILED');
			echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setFeedback($msg)->toJson();
		}

	}

	/**
	 * Evaluates a ConfigBox calculation against a cart position's live configuration and responds
	 * with the calculated number as JSON.
	 *
	 * A general-purpose read endpoint: give it a calculationId and the cartPositionId, and it
	 * returns the value that calculation currently produces for that configuration. Optional
	 * `selections` (a JSON object {questionId: selectionString}) are overlaid as simulated
	 * selections, so a client can ask "what would this calculation be if question X were Y" using
	 * in-progress values it has not stored yet — the case the stabilizer live recommendation needs,
	 * though this endpoint knows nothing about stabilizers.
	 *
	 * Request (POST, format=json):
	 *   controller=configuratorpage&task=getCalculationResult
	 *   calculationId=<int>&cartPositionId=<int>
	 *   [regardingQuestionId=<int>] [selections=<json {qid: selection}>]
	 *
	 * Response: ConfigboxJsonResponse JSON. On success: {success:true, result:<number>, …}. On any
	 * problem (missing/foreign position, calculation not owned by the product, bad input) it
	 * responds success:false with feedback and never throws to the client.
	 *
	 * SECURITY. The task validates that the current user owns cartPositionId, and the model then
	 * validates that the calculation belongs to that position's product — so a customer cannot read
	 * an arbitrary calculation, nor evaluate one against a position that is not theirs. Where the
	 * customer may not see the product's question prices, a calculation that gives one away is
	 * refused with 403 PRICE_HIDDEN (ConfigboxCalculationPrices); all others answer as ever.
	 *
	 * @throws Exception
	 */
	function getCalculationResult() {

		try {

			$calculationId = KRequest::getInt('calculationId', 0);
			$positionId = KRequest::getInt('cartPositionId', 0);
			$regardingQuestionId = KRequest::getInt('regardingQuestionId', 0);
			$regardingQuestionId = ($regardingQuestionId > 0) ? $regardingQuestionId : null;

			if (!$calculationId) {
				ConfigboxApiResponse::badRequest('MISSING_PARAMETER', KText::_('No calculation ID provided.'))->send();
				return;
			}

			if (!$positionId) {
				ConfigboxApiResponse::badRequest('MISSING_PARAMETER', KText::_('No cart position ID provided.'))->send();
				return;
			}

			// Ownership: the position must belong to the current user (same gate as addConfigurationToCart).
			// 404 rather than 403 - see the contract's "a foreign cart position is a 404, not a 403":
			// distinguishing "not yours" from "does not exist" is a way to count the store's carts.
			$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
			if ($positionModel->userOwnsPosition($positionId) == false) {
				ConfigboxApiResponse::notFound('CART_POSITION_NOT_FOUND', KText::_('Cart position does not exist or does not belong to your user account.'))->send();
				return;
			}

			// A price the page hides is not told here either, whichever calculation makes it up. Only for a
			// calculation of this product; the model refuses any other.
			$position = $positionModel->getPosition($positionId);
			if ($position && ConfigboxCalculationPrices::mayShowResult($calculationId, (int) $position->prod_id) == false) {
				ConfigboxApiResponse::forbidden('PRICE_HIDDEN', KText::_('CALCULATION_RESULT_IS_PRICE', 'This calculation is part of a price, and prices are not shown here.'))->send();
				return;
			}

			// Optional in-progress selections to overlay: JSON object {questionId: selectionString}.
			$simSelections = array();
			$selectionsJson = KRequest::getString('selections', '');
			if ($selectionsJson !== '' && $selectionsJson !== null) {
				$decoded = json_decode($selectionsJson, true);
				if (is_array($decoded)) {
					foreach ($decoded as $questionId => $selection) {
						$questionId = (int)$questionId;
						if ($questionId > 0 && is_string($selection)) {
							$simSelections[$questionId] = $selection;
						}
					}
				}
			}

			// The model validates that the calculation belongs to the position's product and does the work.
			$result = $this->getDefaultModel()->getCalculationResult($calculationId, $positionId, $simSelections, $regardingQuestionId);

			// Contract §8.1: the payload lives under `data`, never as a sibling of the outcome, and
			// there is no `success` field - the HTTP status carries that.
			ConfigboxApiResponse::ok(array('result' => $result))->send();

		}
		catch (Exception $e) {
			$identifier = KLog::logException($e);
			ConfigboxApiResponse::serverError('INTERNAL_ERROR',
				KText::_('The calculation could not be evaluated.').($identifier ? ' Log identifier: '.$identifier : ''))->send();
		}

	}

	// ---------------------------------------------------------------------------------------------
	// Runtime API — the headless configurator
	//
	// The tasks below let a client that is not a browser configure a product: find out what there is
	// to answer, answer it, see what that did, and finish. They answer with ConfigboxApiResponse and
	// never redirect — where to go next is the client's decision, not the server's.
	//
	// The browser-facing tasks above (makeSelection, getMissingSelections*, addConfigurationToCart)
	// are untouched: their payloads are instructions for the configurator's DOM and the storefront
	// depends on them exactly as they are.
	//
	// @see ConfigboxConfiguratorApiHelper
	// @see docs/technical/com_configbox_api_contract.md §7
	// ---------------------------------------------------------------------------------------------

	/**
	 * Reads the caller's `languageTag` and applies it, or emits the 400 and returns false.
	 *
	 * THE PARAMETER IS `languageTag`, NOT `language`, and that is not a style choice: on the SITE
	 * application Joomla's language filter consumes a request variable called `language` before the
	 * component ever sees it, so a `language=de-DE` arrives as empty and the caller silently gets the
	 * default language instead of an error. `makeSelection` already used `languageTag` for exactly
	 * this reason. `language` is still read as a fallback for callers that send it — it works on
	 * hosts without the filter — but `languageTag` is the documented name.
	 *
	 * The admin surface (KenedoController::getRecord) keeps `language`: it runs under
	 * /administrator, where the site's language filter is not in play.
	 *
	 * @return bool  false when the caller should stop — the response has already been sent
	 */
	protected function applyRequestedLanguage() {

		$languageTag = KRequest::getString('languageTag', '');

		if ($languageTag === '') {
			$languageTag = KRequest::getString('language', '');
		}

		if (ConfigboxConfiguratorApiHelper::applyLanguage($languageTag) == false) {

			ConfigboxApiResponse::badRequest('UNKNOWN_LANGUAGE', KText::sprintf('Language "%s" is not active on this store.', $languageTag))->send();

			return false;
		}

		return true;

	}

	/**
	 * Resolves `cartPositionId` from the request, checking that the caller owns it.
	 *
	 * Emits the problem response itself and returns null when anything is wrong, so a task reads:
	 * `$position = $this->requireOwnedPosition(); if (!$position) { return; }`
	 *
	 * A position is addressable by a small integer, so the ownership check is the only thing
	 * standing between a customer and somebody else's configuration. 404 rather than 403 for a
	 * foreign position, deliberately: telling a stranger "that one exists but is not yours" hands
	 * them a way to count the store's carts.
	 *
	 * @return object|null
	 */
	protected function requireOwnedPosition() {

		$positionId = KRequest::getInt('cartPositionId', 0);

		if (!$positionId) {
			$positionId = KRequest::getInt('cart_position_id', 0);
		}

		if (!$positionId) {

			ConfigboxApiResponse::badRequest('NO_CART_POSITION', KText::_('No cart position id provided.'))->send();

			return null;
		}

		$position = ConfigboxConfiguratorApiHelper::getOwnedPosition($positionId);

		if (!$position) {

			ConfigboxApiResponse::notFound('CART_POSITION_NOT_FOUND', KText::_('Cart position does not exist or does not belong to your user account.'))->send();

			return null;
		}

		return $position;

	}

	/**
	 * Starts (or resumes) a configuration for a product and hands back its cart position id.
	 *
	 * THE ENTRY POINT for a headless client. Everything else in this surface needs a
	 * cartPositionId, and until now the only way to get one was to load the rendered configurator
	 * page and read it out of the markup.
	 *
	 * Idempotent in the way the browser flow already is: ensureProperCartEnvironment() reuses the
	 * session's current, unfinished position when it is for this product, and creates a fresh one
	 * otherwise. So calling this twice in a row for the same product resumes rather than duplicates
	 * — which is what an assistant that lost its place needs.
	 *
	 * It also creates the temporary ConfigBox user and the cart when the caller has neither, which
	 * is the normal case for a client arriving with an empty cookie jar.
	 *
	 * Request:  POST controller=configuratorpage&task=startConfiguration&prod_id=<int>
	 * Response: 201 {cartPositionId, productId, firstPageId, product, pages[]}
	 *           400 NO_PRODUCT / 404 PRODUCT_NOT_FOUND / 500 START_FAILED
	 */
	function startConfiguration() {

		if (!$this->applyRequestedLanguage()) {
			return;
		}

		$productId = KRequest::getInt('prod_id', 0);

		if (!$productId) {
			$productId = KRequest::getInt('productId', 0);
		}

		if (!$productId) {

			ConfigboxApiResponse::badRequest('NO_PRODUCT', KText::_('No product id provided.'))->send();

			return;
		}

		try {

			$productModel = KenedoModel::getModel('ConfigboxModelProduct');
			$product = $productModel->getProduct($productId);

			if (!$product || ConfigboxDraftVisibility::isHidden('product', $product)) {

				ConfigboxApiResponse::notFound('PRODUCT_NOT_FOUND', KText::sprintf('Product %s does not exist.', $productId))->send();

				return;
			}

			$positionId = $this->getDefaultModel()->ensureProperCartEnvironment($productId);

			$position = ConfigboxConfiguratorApiHelper::bindPosition($positionId);

			$data = ConfigboxConfiguratorApiHelper::getStructure($productId, $positionId);

			$data['cartPositionId'] = (int) $positionId;
			$data['productId'] = (int) $productId;
			$data['cartId'] = $position ? (int) $position->cart_id : 0;
			$data['firstPageId'] = isset($product->firstPageId) ? (int) $product->firstPageId : 0;
			$data['openQuestions'] = ConfigboxConfiguratorApiHelper::getOpenQuestions($positionId);
			$data['complete'] = (count($data['openQuestions']) === 0);

			ConfigboxApiResponse::created($data)->send();

		}
		catch (Exception $e) {

			KLog::logException($e);

			ConfigboxApiResponse::serverError('START_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * The configurable shape of a product — pages, questions, answers — without needing a
	 * configuration.
	 *
	 * This is the read that replaces scraping the rendered page. Cheap enough to call once and keep:
	 * nothing in it depends on what the customer has chosen, so it only changes when the store's
	 * catalog does.
	 *
	 * Pass cartPositionId to get the same tree with live state (`applies`, `selection`) folded in.
	 *
	 * Request:  GET controller=configuratorpage&task=getStructure&prod_id=<int>[&cartPositionId=<int>]
	 * Response: 200 {product, pages[{id, title, questions[{…, answers[]}]}]}
	 */
	function getStructure() {

		if (!$this->applyRequestedLanguage()) {
			return;
		}

		$productId = KRequest::getInt('prod_id', 0);

		if (!$productId) {
			$productId = KRequest::getInt('productId', 0);
		}

		$positionId = KRequest::getInt('cartPositionId', 0);

		// A position is only accepted when the caller owns it — otherwise the live state it would
		// fold in belongs to somebody else.
		if ($positionId) {

			$position = $this->requireOwnedPosition();

			if (!$position) {
				return;
			}

			if (!$productId) {
				$productId = (int) $position->prod_id;
			}

			// Naming both, and disagreeing, would build one product's tree against another's
			// configuration — every `applies` and `selection` in it meaningless.
			if ((int) $productId !== (int) $position->prod_id) {

				ConfigboxApiResponse::badRequest('PRODUCT_POSITION_MISMATCH', KText::sprintf('Cart position %s is not a configuration of product %s.', $position->id, $productId))->send();

				return;
			}

		}

		if (!$productId) {

			ConfigboxApiResponse::badRequest('NO_PRODUCT', KText::_('No product id provided.'))->send();

			return;
		}

		try {

			if (ConfigboxDraftVisibility::isHidden('product', ConfigboxCacheHelper::getProduct($productId))) {
				throw new Exception('Product '.$productId.' does not exist.', 404);
			}

			ConfigboxApiResponse::ok(ConfigboxConfiguratorApiHelper::getStructure($productId, $positionId))->send();

		}
		catch (Exception $e) {

			if ($e->getCode() === 404) {

				ConfigboxApiResponse::notFound('PRODUCT_NOT_FOUND', $e->getMessage())->send();

				return;
			}

			KLog::logException($e);

			ConfigboxApiResponse::serverError('STRUCTURE_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * The questions of a configuration, with what has been answered and what the rules currently
	 * allow.
	 *
	 * Scope it to one page with `pageId`, or ask for `onlyApplying=1` to drop the questions a rule
	 * is currently hiding — which is the honest list of what the customer can actually be asked.
	 *
	 * Request:  GET controller=configuratorpage&task=getQuestions&cartPositionId=<int>
	 *           [&pageId=<int>] [&onlyApplying=1]
	 * Response: 200 {questions[], count}
	 */
	function getQuestions() {

		if (!$this->applyRequestedLanguage()) {
			return;
		}

		$position = $this->requireOwnedPosition();

		if (!$position) {
			return;
		}

		$pageId = KRequest::getInt('pageId', 0);
		$onlyApplying = (KRequest::getInt('onlyApplying', 0) != 0);

		try {

			$questions = ConfigboxConfiguratorApiHelper::getQuestions($position->id, $pageId, $onlyApplying);

			ConfigboxApiResponse::ok(array(
				'cartPositionId' => (int) $position->id,
				'productId'      => (int) $position->prod_id,
				'questions'      => $questions,
				'count'          => count($questions),
			))->send();

		}
		catch (Exception $e) {

			KLog::logException($e);

			ConfigboxApiResponse::serverError('QUESTIONS_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * What still has to be answered before this configuration can go in the cart.
	 *
	 * The list a client works down. It is the same check that gates add-to-cart, so an empty list
	 * means finishConfiguration() will be accepted — and a client never has to guess at required-ness
	 * from the structure, which would be wrong anyway because a rule can make a required question
	 * not apply.
	 *
	 * Request:  GET controller=configuratorpage&task=getOpenQuestions&cartPositionId=<int>[&pageId=<int>]
	 * Response: 200 {openQuestions[{questionId, title, pageId, reason, message}], count, complete}
	 */
	function getOpenQuestions() {

		if (!$this->applyRequestedLanguage()) {
			return;
		}

		$position = $this->requireOwnedPosition();

		if (!$position) {
			return;
		}

		$pageId = KRequest::getInt('pageId', 0);

		try {

			$open = ConfigboxConfiguratorApiHelper::getOpenQuestions($position->id, $pageId);

			ConfigboxApiResponse::ok(array(
				'cartPositionId' => (int) $position->id,
				'openQuestions'  => $open,
				'count'          => count($open),
				'complete'       => (count($open) === 0),
			))->send();

		}
		catch (Exception $e) {

			KLog::logException($e);

			ConfigboxApiResponse::serverError('OPEN_QUESTIONS_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * Where a configuration stands: what is chosen, what it costs, what is still open.
	 *
	 * The orientation call. An assistant resuming a conversation, or one that just wants to state
	 * the situation before acting, needs exactly this and nothing else.
	 *
	 * Request:  GET controller=configuratorpage&task=getConfiguration&cartPositionId=<int>
	 *               [&includeAvailability=1]
	 * Response: 200 {cartPositionId, productId, quantity, finished, selections[], openQuestions[],
	 *                complete, price{}, availability[]?}
	 *
	 * `includeAvailability` folds in the compact "what can still be picked" view — see
	 * ConfigboxConfiguratorApiHelper::getAvailability(). Off by default: it is the answer to a
	 * different question than this call's, and older clients must keep getting what they got.
	 */
	function getConfiguration() {

		if (!$this->applyRequestedLanguage()) {
			return;
		}

		$position = $this->requireOwnedPosition();

		if (!$position) {
			return;
		}

		$includeAvailability = (KRequest::getInt('includeAvailability', 0) === 1);

		try {

			ConfigboxApiResponse::ok(ConfigboxConfiguratorApiHelper::getConfiguration($position->id, null, $includeAvailability))->send();

		}
		catch (Exception $e) {

			KLog::logException($e);

			ConfigboxApiResponse::serverError('CONFIGURATION_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * The picture of the configuration as it is now: the generated image or 3D model, or the merged layers of a composite
	 * image. A generated one that is not there yet is made now, so this can take as long as the program behind it.
	 *
	 * Request:  GET controller=configuratorpage&task=getVisualization&cartPositionId=<int>
	 * Response: 200 {cartPositionId, productId, type, state, imageUrl, modelUrl, productImageUrl, alt}
	 *
	 * No picture is no error: `state` says so, and `productImageUrl` is what the shop shows then.
	 */
	function getVisualization() {

		if (!$this->applyRequestedLanguage()) {
			return;
		}

		$position = $this->requireOwnedPosition();

		if (!$position) {
			return;
		}

		try {
			ConfigboxApiResponse::ok(ConfigboxConfiguratorApiHelper::getVisualization($position->id))->send();
		}
		catch (Exception $e) {

			KLog::logException($e);

			ConfigboxApiResponse::serverError('VISUALIZATION_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * For an <img> in the cart or the checkout: sends the browser on to the picture of getVisualization(), or to the
	 * product image when there is none.
	 *
	 * Request:  GET controller=configuratorpage&task=showVisualization&cartPositionId=<int>
	 * Response: 302
	 */
	function showVisualization() {

		$position = $this->requireOwnedPosition();

		if (!$position) {
			return;
		}

		$picture = ConfigboxConfiguratorApiHelper::getVisualization($position->id);
		$url = $picture['imageUrl'] ?? $picture['productImageUrl'];

		if (!$url) {
			ConfigboxApiResponse::notFound('NO_VISUALIZATION', KText::_('VISUALIZATION_NO_IMAGE', 'There is no image of this configuration.'))->send();
			return;
		}

		KenedoPlatform::p()->redirect($url, 302);
	}

	/**
	 * Answers one question, and says what that did.
	 *
	 * The API-shaped counterpart to makeSelection(). Same engine — the selection is made for real,
	 * rules run, auto-selections and deselections happen — but the answer describes the OUTCOME
	 * instead of carrying DOM instructions: what is now selected, what the rules moved as a
	 * consequence, what it costs, and what is still open.
	 *
	 * `autoChanges` is the part a client must not ignore. Choosing one thing can clear or replace
	 * another; a client that assumes only the question it named changed will report a configuration
	 * the store does not have.
	 *
	 * CONFIRMATION. When the change would undo selections the customer already made, the store asks
	 * first: the response is 200 with `needsConfirmation:true`, `affects[]` and the ready-made
	 * `confirmationText`, and NOTHING HAS BEEN CHANGED. Repeat the call with `confirmed=1` to go
	 * through with it. 200 rather than an error status because the request was fine and the server
	 * did exactly what it should — this is an answer, not a failure.
	 *
	 * Send an empty `selection` to clear an answer.
	 *
	 * Request:  POST controller=configuratorpage&task=setSelection&cartPositionId=<int>
	 *           &questionId=<int>&selection=<string>[&pageId=<int>][&confirmed=1]
	 * Response: 200 {cartPositionId, accepted, question{}, previous{}, autoChanges{}, openQuestions[],
	 *                complete, price{}}
	 *           200 {accepted:false, needsConfirmation:true, confirmationText, affects[]}
	 *           400 NO_QUESTION / 422 SELECTION_REJECTED / 404 CART_POSITION_NOT_FOUND
	 */
	function setSelection() {

		if (!$this->applyRequestedLanguage()) {
			return;
		}

		$position = $this->requireOwnedPosition();

		if (!$position) {
			return;
		}

		$questionId = KRequest::getInt('questionId', 0);

		if (!$questionId) {

			ConfigboxApiResponse::badRequest('NO_QUESTION', KText::_('No question id provided.'))->send();

			return;
		}

		$selection = KRequest::getString('selection', '');
		$pageId = KRequest::getInt('pageId', 0);
		$gotConfirmation = (KRequest::getInt('confirmed', 0) != 0);

		try {

			if (ConfigboxQuestion::questionExists($questionId) == false) {

				ConfigboxApiResponse::notFound('QUESTION_NOT_FOUND', KText::sprintf('Question %s does not exist.', $questionId))->send();

				return;
			}

			// The question has to be part of THIS product. Nothing downstream checks it: the engine
			// records the selection and ConfigboxConfiguration then quietly drops it when it reloads,
			// so without this the answer is 200 `accepted:true` for a change that did not happen.
			if (ConfigboxConfiguratorApiHelper::questionBelongsToProduct($questionId, $position->prod_id) == false) {

				$detail = KText::sprintf('Question %s is not part of the product being configured.', $questionId);

				ConfigboxApiResponse::validationFailed('QUESTION_NOT_IN_PRODUCT', $detail)
					->addIssue('questionId', 'QUESTION_NOT_IN_PRODUCT', $detail)
					->send();

				return;
			}

			$question = ConfigboxQuestion::getQuestion($questionId);

			// The engine will not catch this one — see isSelectableValue() for what it does and does
			// not check. Without it a client can store the id of another question's answer.
			if (ConfigboxConfiguratorApiHelper::isSelectableValue($question, $selection) == false) {

				$detail = KText::sprintf('"%s" is not one of the answers of question %s.', $selection, $questionId);

				ConfigboxApiResponse::validationFailed('UNKNOWN_ANSWER', $detail)
					->addIssue('selection', 'UNKNOWN_ANSWER', $detail)
					->send();

				return;
			}

			// Nor this one: an answer a rule currently disables is recorded and then quietly CLEARED
			// by the next rules pass, so without the refusal the response reads accepted:true for a
			// change that evaporated. @see ConfigboxConfiguratorApiHelper::isCurrentlySelectableAnswer()
			$selectableNow = ConfigboxConfiguratorApiHelper::isCurrentlySelectableAnswer($question, $selection);

			if ($selectableNow !== true) {

				$detail = ($selectableNow['reason'] === 'not-available')
					? KText::sprintf('Answer %s of question %s is currently not available.', $selection, $questionId)
					: KText::sprintf('Answer %s of question %s is currently disabled by a rule. Use explainQuestion to see which selections would unlock it.', $selection, $questionId);

				ConfigboxApiResponse::validationFailed('ANSWER_NOT_SELECTABLE', $detail)
					->addIssue('selection', 'ANSWER_NOT_SELECTABLE', $detail)
					->send();

				return;
			}

			// And not this one either: a value outside the question's OWN advertised bounds is stored
			// and priced. getStructure reports constraints.max, so refusing here is what makes that
			// number mean something. @see ConfigboxConfiguratorApiHelper::valueIsWithinBounds()
			$withinBounds = ConfigboxConfiguratorApiHelper::valueIsWithinBounds($question, $selection);

			if ($withinBounds !== true) {

				$detail = ($withinBounds['bound'] === 'min')
					? KText::sprintf('%s is below the minimum of %s for question %s.', $selection, $withinBounds['limit'], $questionId)
					: KText::sprintf('%s is above the maximum of %s for question %s.', $selection, $withinBounds['limit'], $questionId);

				ConfigboxApiResponse::validationFailed('VALUE_OUT_OF_BOUNDS', $detail)
					->addIssue('selection', 'VALUE_OUT_OF_BOUNDS', $detail)
					->send();

				return;
			}

			// And a word where the question asks for a number: getStructure reports
			// constraints.inputRestriction, the browser's input enforces it, and nothing behind it did -
			// "twelve" was stored on an integer field with accepted:true and priced as nothing.
			// @see ConfigboxConfiguratorApiHelper::valueMatchesInputRestriction()
			if (ConfigboxConfiguratorApiHelper::valueMatchesInputRestriction($question, $selection) == false) {

				$detail = sprintf(KText::_('SELECTION_VALUE_NOT_A_NUMBER', 'The value %s is not a number, and question %s takes one.'), $selection, $questionId);

				ConfigboxApiResponse::validationFailed('VALUE_NOT_A_NUMBER', $detail)
					->addIssue('selection', 'VALUE_NOT_A_NUMBER', $detail)
					->send();

				return;
			}

			// The engine reads the configuration ambiently, through the position model's current id.
			// requireOwnedPosition() has already bound it; this is the line that makes that matter.
			$raw = ConfigboxConfiguratorHelper::getMakeSelectionResponse($questionId, $selection, $pageId, $gotConfirmation);

			if (!empty($raw['error'])) {

				// The engine reports both "you may not" (the question does not apply) and "that value
				// is not acceptable" through the same string. 422 covers both: the request was
				// well-formed, the value in it was not usable.
				ConfigboxApiResponse::validationFailed('SELECTION_REJECTED', (string) $raw['error'])
					->addIssue('selection', 'SELECTION_REJECTED', (string) $raw['error'])
					->send();

				return;
			}

			if (!empty($raw['confirmationText']) || !empty($raw['inconsistencies'])) {

				ConfigboxApiResponse::ok(ConfigboxConfiguratorApiHelper::projectConfirmationRequest($raw, $position->id))->send();

				return;
			}

			ConfigboxApiResponse::ok(ConfigboxConfiguratorApiHelper::projectSelectionResult($raw, $position->id))->send();

		}
		catch (Exception $e) {

			KLog::logException($e);

			ConfigboxApiResponse::serverError('SELECTION_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * Why a question is (not) available, and what would change that.
	 *
	 * THE READ THAT MAKES A RULE-HEAVY PRODUCT NAVIGABLE. Everything else reports state;
	 * `applies:false` says a client cannot have something without saying what to do about it. This
	 * takes the governing rule apart, reports which of its conditions currently hold, and flattens
	 * the failing ones into `blockedBy` — "select Option A for Colour" rather than "unavailable".
	 *
	 * Answers get the same treatment, because a question can apply while the answer you actually want
	 * does not, and that is the case that most often needs explaining.
	 *
	 * The per-condition verdicts come from each condition type; the overall verdict comes from the
	 * engine, so this can never disagree with what the store actually does about bracket and
	 * combinator precedence.
	 *
	 * This exposes the store's rule LOGIC to anyone with a cookie jar. That is deliberate: it is
	 * business configuration, not customer data, and the storefront already reveals all of it by
	 * behaviour — a client can map the same rules by trial and error, just slowly.
	 *
	 * Request:  GET controller=configuratorpage&task=explainQuestion&cartPositionId=<int>&questionId=<int>
	 * Response: 200 {questionId, applies, rule{hasRule, satisfied, negated, conditions[], blockers[]},
	 *                answers[{id, applies, selectable, rule{}}], blockedBy[]}
	 *           404 QUESTION_NOT_FOUND / 422 QUESTION_NOT_IN_PRODUCT
	 */
	function explainQuestion() {

		if (!$this->applyRequestedLanguage()) {
			return;
		}

		$position = $this->requireOwnedPosition();

		if (!$position) {
			return;
		}

		$questionId = KRequest::getInt('questionId', 0);

		if (!$questionId) {

			ConfigboxApiResponse::badRequest('NO_QUESTION', KText::_('No question id provided.'))->send();

			return;
		}

		if (ConfigboxConfiguratorApiHelper::questionBelongsToProduct($questionId, $position->prod_id) == false) {

			// Same refusal as setSelection: explaining another product's question against this
			// configuration would produce confident nonsense.
			$detail = KText::sprintf('Question %s is not part of the product being configured.', $questionId);

			ConfigboxApiResponse::validationFailed('QUESTION_NOT_IN_PRODUCT', $detail)->send();

			return;
		}

		try {

			ConfigboxApiResponse::ok(ConfigboxConfiguratorApiHelper::explainQuestion($position->id, $questionId))->send();

		}
		catch (Exception $e) {

			if ($e->getCode() === 404) {

				ConfigboxApiResponse::notFound('QUESTION_NOT_FOUND', $e->getMessage())->send();

				return;
			}

			KLog::logException($e);

			ConfigboxApiResponse::serverError('EXPLAIN_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * What a choice WOULD do, without doing it.
	 *
	 * THE SEARCH TOOL. Finding the configuration you want in a rule-heavy product means trying
	 * things. Doing that with setSelection makes every probe destructive — rules clear other
	 * selections as a side effect and changing your mind does not bring them back. This reports the
	 * same consequences and changes nothing, so a client can explore and keep its place.
	 *
	 * Reports which questions would appear or disappear, which selections the rules would clear or
	 * swap, what would still be open, and what it would cost — before and after, side by side.
	 *
	 * `committed:false` is in every response because that is the entire contract of this endpoint.
	 *
	 * A value the store would refuse comes back `wouldBeAccepted:false` with the reason, as a **200**:
	 * "that would not be accepted" is the correct answer to "what would happen", not a failure.
	 *
	 * Request:  POST controller=configuratorpage&task=previewSelection&cartPositionId=<int>
	 *           &questionId=<int>&selection=<string>
	 * Response: 200 {committed:false, wouldBeAccepted, rejection?, effects{appear[], disappear[],
	 *                wouldClear[], wouldReplace[]}, openQuestions{before,after}, price{before,after}}
	 */
	function previewSelection() {

		if (!$this->applyRequestedLanguage()) {
			return;
		}

		$position = $this->requireOwnedPosition();

		if (!$position) {
			return;
		}

		$questionId = KRequest::getInt('questionId', 0);

		if (!$questionId) {

			ConfigboxApiResponse::badRequest('NO_QUESTION', KText::_('No question id provided.'))->send();

			return;
		}

		if (ConfigboxConfiguratorApiHelper::questionBelongsToProduct($questionId, $position->prod_id) == false) {

			$detail = KText::sprintf('Question %s is not part of the product being configured.', $questionId);

			ConfigboxApiResponse::validationFailed('QUESTION_NOT_IN_PRODUCT', $detail)->send();

			return;
		}

		$selection = KRequest::getString('selection', '');

		$question = ConfigboxQuestion::getQuestion($questionId);

		// An answer the question does not have is a bad request, not a prediction — there is nothing
		// to simulate. Same refusal setSelection gives, so a client can preview and commit with the
		// same error handling.
		if (ConfigboxConfiguratorApiHelper::isSelectableValue($question, $selection) == false) {

			$detail = KText::sprintf('"%s" is not one of the answers of question %s.', $selection, $questionId);

			ConfigboxApiResponse::validationFailed('UNKNOWN_ANSWER', $detail)
				->addIssue('selection', 'UNKNOWN_ANSWER', $detail)
				->send();

			return;
		}

		try {

			ConfigboxApiResponse::ok(ConfigboxConfiguratorApiHelper::previewSelection($position->id, $questionId, $selection))->send();

		}
		catch (Exception $e) {

			KLog::logException($e);

			ConfigboxApiResponse::serverError('PREVIEW_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * The influence graph: which questions gate which, and a suggested order to decide them in.
	 *
	 * Without this a client discovers the dependency structure by trial and error — set something,
	 * see what appeared, backtrack. `decisionOrder` is a topological sort of the graph: answer the
	 * questions in that order and nothing you decide is invalidated by something you decide later.
	 *
	 * `roots` is where to start (questions no rule gates). `cycles` holds questions whose rules
	 * reference each other and therefore cannot be ordered — reported separately rather than jammed
	 * into the order, because presenting a cycle as a sequence would be a lie.
	 *
	 * Static: it describes the product's rules, not a configuration, so `prod_id` is enough and the
	 * result is cacheable by the client until the catalog changes.
	 *
	 * Request:  GET controller=configuratorpage&task=getDependencies&prod_id=<int>
	 * Response: 200 {productId, questions[{questionId, dependsOn[], affects[], hasRule}], roots[],
	 *                decisionOrder[], cycles[]}
	 */
	function getDependencies() {

		if (!$this->applyRequestedLanguage()) {
			return;
		}

		$productId = KRequest::getInt('prod_id', 0);

		if (!$productId) {
			$productId = KRequest::getInt('productId', 0);
		}

		// A position names its product, so a client mid-configuration does not have to carry both.
		if (!$productId) {

			$positionId = KRequest::getInt('cartPositionId', 0);

			if ($positionId) {

				$position = $this->requireOwnedPosition();

				if (!$position) {
					return;
				}

				$productId = (int) $position->prod_id;

			}

		}

		if (!$productId) {

			ConfigboxApiResponse::badRequest('NO_PRODUCT', KText::_('No product id provided.'))->send();

			return;
		}

		try {

			ConfigboxApiResponse::ok(ConfigboxConfiguratorApiHelper::getDependencies($productId))->send();

		}
		catch (Exception $e) {

			KLog::logException($e);

			ConfigboxApiResponse::serverError('DEPENDENCIES_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * Marks a configuration finished, which is what puts it in the cart.
	 *
	 * The API-shaped counterpart to addConfigurationToCart(). Two differences that matter:
	 *
	 * It refuses with 409 and the open questions when the configuration is incomplete, instead of a
	 * bare "add to cart failed" — so a client learns what to fix from the refusal itself.
	 *
	 * It does not redirect and does not tell the client where to go. `cartUrl` is in the response as
	 * DATA, because the store configures where customers land after add-to-cart and a client cannot
	 * derive that; whether to follow it is the client's call.
	 *
	 * NOT ConfigboxControllerCart::finishConfiguration(), which shares the name and is the browser's
	 * version — it redirects to the cart page and reports missing selections as a system message.
	 * The name is the same because both set the same `finished` flag; the controller says which one
	 * you get. This is the one to call from anything that is not the storefront.
	 *
	 * Request:  POST controller=configuratorpage&task=finishConfiguration&cartPositionId=<int>
	 * Response: 200 {cartPositionId, cartId, finished:true, cart{}, cartUrl}
	 *           409 CONFIGURATION_INCOMPLETE (with data-carrying errors) / 409 ALREADY_FINISHED
	 */
	function finishConfiguration() {

		if (!$this->applyRequestedLanguage()) {
			return;
		}

		$position = $this->requireOwnedPosition();

		if (!$position) {
			return;
		}

		try {

			if (!empty($position->finished)) {

				ConfigboxApiResponse::conflict('ALREADY_FINISHED', KText::_('This configuration is already in the cart.'))->send();

				return;
			}

			$open = ConfigboxConfiguratorApiHelper::getOpenQuestions($position->id);

			if (count($open)) {

				$response = ConfigboxApiResponse::conflict('CONFIGURATION_INCOMPLETE', KText::_('Before finishing the configuration you have to make a choice for these required questions:'));

				// The open questions ride along as error meta rather than as prose, so a client can
				// jump straight to the first one instead of parsing a sentence.
				foreach ($open as $openQuestion) {
					$response->addError('REQUIRED_UNANSWERED', $openQuestion['title'], array(
						'questionId' => $openQuestion['questionId'],
						'pageId'     => $openQuestion['pageId'],
					));
				}

				$response->send();

				return;
			}

			$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
			$positionModel->editPosition($position->id, array('finished' => 1));

			$cartModel = KenedoModel::getModel('ConfigboxModelCart');
			$cartModel->forgetMemoizedData();

			$cartDetails = $cartModel->getCartDetails($position->cart_id);

			KenedoObserver::triggerEvent('onConfigBoxAddToCart', array(&$cartDetails));

			ConfigboxApiResponse::ok(array(
				'cartPositionId' => (int) $position->id,
				'cartId'         => (int) $position->cart_id,
				'finished'       => true,
				'cart'           => ConfigboxConfiguratorApiHelper::projectCart($cartDetails),
				'cartUrl'        => KLink::getRoute($cartDetails->redirectURL, false),
			))->send();

		}
		catch (KenedoValidationException $e) {

			ConfigboxApiResponse::conflict('PRODUCT_NOT_RELEASED', $e->getMessage())->send();

		}
		catch (Exception $e) {

			KLog::logException($e);

			ConfigboxApiResponse::serverError('FINISH_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * A link that opens the configurator with this configuration.
	 *
	 * Request:  POST controller=configuratorpage&task=createConfigurationLink&cartPositionId=<int>
	 * Response: 201 {cartPositionId, url, shortUrl, shortUrlExpiresAt, message}
	 *           404 CART_POSITION_NOT_FOUND / 429 TOO_MANY_LINKS / 500 LINK_FAILED
	 */
	function createConfigurationLink() {

		if (!$this->applyRequestedLanguage()) {
			return;
		}

		$position = $this->requireOwnedPosition();

		if (!$position) {
			return;
		}

		$allowed = ConfigboxRateLimitHelper::hit('configuration_link');

		if (!$allowed['allowed']) {
			ConfigboxApiResponse::problem(429, 'TOO_MANY_LINKS', KText::_('CONFIGURATION_LINK_TOO_MANY', 'Too many links in a short time. Please try again in a few minutes.'))->send();
			return;
		}

		try {

			$payload = ConfigboxConfigurationLinks::getPayload((int) $position->id);
			$short = ConfigboxConfigurationLinks::hasShortLinks() ? ConfigboxConfigurationLinks::createShortLink((int) $position->id) : null;

			ConfigboxApiResponse::created(array(
				'cartPositionId'    => (int) $position->id,
				'url'               => ConfigboxConfigurationLinks::getPageUrl((int) $position->prod_id, ConfigboxConfigurationLinks::encode($payload)),
				'shortUrl'          => $short ? $short['url'] : null,
				'shortUrlExpiresAt' => $short ? str_replace(' ', 'T', $short['expiresAt']).'Z' : null,
				'message'           => $short ? sprintf(KText::_('CONFIGURATION_LINK_WORKS_UNTIL', 'The short link works until %s.'), KenedoTimeHelper::getFormatted($short['expiresAt'], 'date')) : '',
			))->send();

		}
		catch (Exception $e) {
			KLog::logException($e);
			ConfigboxApiResponse::serverError('LINK_FAILED', KText::_('CONFIGURATION_LINK_FAILED', 'The link could not be made. Please try again.'))->send();
		}

	}

	/**
	 * Opens the configuration of a link as a new one. The visitor's current configuration stays as it is.
	 *
	 * Request:  POST controller=configuratorpage&task=openConfigurationLink&prod_id=<int>&code=<what stands after #cfg->
	 * Response: 200 {status: opened|unchanged|expired|invalid, cartPositionId, leftOut[], leftOutCount, leftOutQuestions[],
	 *           message, html, restoreCode, configurationLinkCode} - message and html (the note above the questions) are '' when there is nothing to say
	 *           400 NO_PRODUCT / 404 PRODUCT_NOT_FOUND / 429 TOO_MANY_LINKS / 500 LINK_FAILED
	 */
	function openConfigurationLink() {

		if (!$this->applyRequestedLanguage()) {
			return;
		}

		$productId = KRequest::getInt('prod_id', 0);

		if (!$productId) {
			ConfigboxApiResponse::badRequest('NO_PRODUCT', KText::_('No product id provided.'))->send();
			return;
		}

		$product = KenedoModel::getModel('ConfigboxModelProduct')->getProduct($productId);

		if (!$product || $product->published != '1' || ConfigboxDraftVisibility::isHidden('product', $product)) {
			ConfigboxApiResponse::notFound('PRODUCT_NOT_FOUND', KText::sprintf('Product %s does not exist.', $productId))->send();
			return;
		}

		$allowed = ConfigboxRateLimitHelper::hit('configuration_link_open');

		if (!$allowed['allowed']) {
			ConfigboxApiResponse::problem(429, 'TOO_MANY_LINKS', KText::_('CONFIGURATION_LINK_TOO_MANY', 'Too many links in a short time. Please try again in a few minutes.'))->send();
			return;
		}

		try {
			$result = ConfigboxConfigurationLinks::open($productId, KRequest::getString('code', ''));
			if (!empty($result['cartPositionId'])) {
				// The page goes on with this configuration (configbox/configurationsession usePosition)
				$result['restoreCode'] = ConfigboxConfigurationLinks::getRestoreCode($result['cartPositionId']);
				$result['configurationLinkCode'] = ConfigboxConfigurationLinks::getCodeForPage($result['cartPositionId']);
			}
			/** @var ConfigboxViewConfiguratorpage $view */
			$view = KenedoView::getView('ConfigboxViewConfiguratorpage');
			$result['message'] = $view->getOpenedLinkMessage($result);
			$result['html'] = $view->getOpenedLinkHtml($result);
			ConfigboxApiResponse::ok($result)->send();
		}
		catch (Exception $e) {
			KLog::logException($e);
			ConfigboxApiResponse::serverError('LINK_FAILED', KText::_('CONFIGURATION_LINK_NOT_OPENED', 'The configuration of this link could not be opened. Please try again.'))->send();
		}

	}

	/**
	 * Starts the configurator page's configuration anew under the visitor's session, with the selections the page holds
	 * (ConfigboxConfigurationLinks::restore()). Always a new cart position - see there.
	 *
	 * Called by configbox/configurationsession: on a page drawn before the visitor had a session (configuratorData
	 * sessionPending), and when the session no longer has the page's configuration (CART_POSITION_NOT_FOUND) - a
	 * page opened together with others by a new visitor, or a session that ended.
	 *
	 * Request:  POST controller=configuratorpage&task=restoreConfiguration&prod_id=<int>&code=<configuratorData restoreCode>
	 * Response: 200 {status: opened, cartPositionId, leftOut[], leftOutCount, leftOutQuestions[], restoreCode,
	 *           configurationLinkCode} - leftOut: what is no longer possible (the page is drawn again then)
	 *           400 NO_PRODUCT / 400 INVALID_CODE / 404 PRODUCT_NOT_FOUND / 500 RESTORE_FAILED
	 */
	function restoreConfiguration() {

		if (!$this->applyRequestedLanguage()) {
			return;
		}

		$productId = KRequest::getInt('prod_id', 0);

		if (!$productId) {
			ConfigboxApiResponse::badRequest('NO_PRODUCT', KText::_('No product id provided.'))->send();
			return;
		}

		$product = KenedoModel::getModel('ConfigboxModelProduct')->getProduct($productId);

		if (!$product || $product->published != '1' || ConfigboxDraftVisibility::isHidden('product', $product)) {
			ConfigboxApiResponse::notFound('PRODUCT_NOT_FOUND', KText::sprintf('Product %s does not exist.', $productId))->send();
			return;
		}

		try {
			$result = ConfigboxConfigurationLinks::restore($productId, KRequest::getString('code', ''));

			if ($result['status'] !== ConfigboxConfigurationLinks::STATUS_OPENED) {
				ConfigboxApiResponse::badRequest('INVALID_CODE', KText::_('CONFIGURATION_RESTORE_FAILED', 'Your configuration could not be loaded again. Please reload the page.'))->send();
				return;
			}

			$result['restoreCode'] = ConfigboxConfigurationLinks::getRestoreCode($result['cartPositionId']);
			$result['configurationLinkCode'] = ConfigboxConfigurationLinks::getCodeForPage($result['cartPositionId']);
			// A page drawn before the visitor had a session carries no form token, or one of nobody's session
			ConfigboxApiResponse::ok($result)->addMeta('formToken', ConfigboxFormTokenHelper::getToken())->send();
		}
		catch (Exception $e) {
			KLog::logException($e);
			ConfigboxApiResponse::serverError('RESTORE_FAILED', KText::_('CONFIGURATION_RESTORE_FAILED', 'Your configuration could not be loaded again. Please reload the page.'))->send();
		}

	}

	function getUrlSegments(&$queryParameters) {

		// Get the right language (either from query string or from current platform language)
		$langTag = (!empty($queryParameters['lang'])) ? $queryParameters['lang'] : KenedoPlatform::p()->getLanguageTag();

		// Joomla puts the list of the present menu item into a link without one: no part of this page's address
		// (see the unset() calls)

		// Get prod and page id
		$prodId = (!empty($queryParameters['prod_id'])) ? intval($queryParameters['prod_id']) : 0;
		$pageId = (!empty($queryParameters['page_id'])) ? intval($queryParameters['page_id']) : 0;

		// Case product id and page id is set
		$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=configuratorpage&prod_id='.$prodId.'&page_id='.$pageId, $langTag);
		if ($id) {
			$queryParameters['option'] = 'com_configbox';
			$queryParameters['Itemid'] = $id;
			unset($queryParameters['view'], $queryParameters['page_id'], $queryParameters['prod_id'], $queryParameters['list_id']);
			return array();
		}

		// Case product id is set and page id is not
		// Missing page id is fine, it will be figured out by finding the first page of the product
		if ($pageId == 0) {
			$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=configuratorpage&prod_id='.$prodId.'&page_id=0', $langTag);
			if ($id) {
				$queryParameters['option'] = 'com_configbox';
				$queryParameters['Itemid'] = $id;
				unset($queryParameters['view'], $queryParameters['page_id'], $queryParameters['prod_id'], $queryParameters['list_id']);
				return array();
			}

			// Without a page's label the address would be the product page's: it gets the one of the first page
			$firstPageId = (int) KenedoRouterHelper::getFirstPageId($prodId);
			if ($firstPageId) {
				$queryParameters['page_id'] = $firstPageId;
				return $this->getUrlSegments($queryParameters);
			}
		}

		// Ok, from now on we may need the labels for product and page
		$prodLabel = ConfigboxCacheHelper::getTranslation('#__cbx_strings', 17, $prodId, $langTag);
		$pageLabel = ConfigboxCacheHelper::getTranslation('#__cbx_strings', 18, $pageId, $langTag);

		// A product or a page that is not there: the short address would be another page's (the list's, the product's).
		// Left as it is, the address says that there is nothing
		if ((string) $prodLabel === '' || (string) $pageLabel === '') {
			return array();
		}

		// Find a matching product view menu item that is a parent menu item of the current menu item
		$id = KenedoRouterHelper::getParentProductMenuItemId($prodId, $langTag);
		if ($id) {
			$queryParameters['option'] = 'com_configbox';
			$queryParameters['Itemid'] = $id;
			unset($queryParameters['view'], $queryParameters['page_id'], $queryParameters['prod_id'], $queryParameters['list_id']);
			return array($pageLabel);
		}

		// Find a any matching product menu item
		$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=product&prod_id='.$prodId, $langTag);
		if ($id) {
			$queryParameters['option'] = 'com_configbox';
			$queryParameters['Itemid'] = $id;
			unset($queryParameters['view'], $queryParameters['page_id'], $queryParameters['prod_id'], $queryParameters['list_id']);
			return array($pageLabel);
		}

		// Get product lists the product belongs to
		$listIds = KenedoRouterHelper::getListIds($prodId);

		// Check if there are any parent product list menu items in the current path - and use the item id in case
		if ($listIds) {

			$itemId = KenedoRouterHelper::getParentListMenuItemId($listIds, $langTag);

			if ($itemId) {
				$queryParameters['option'] = 'com_configbox';
				$queryParameters['Itemid'] = $itemId;
				unset($queryParameters['view'], $queryParameters['page_id'], $queryParameters['prod_id'], $queryParameters['list_id']);
				return array($prodLabel,$pageLabel);
			}

		}

		// Check for product list menu items where the product belongs to, no matter if in path or not
		foreach ($listIds as $listId) {
			$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=productlist&list_id='.$listId, $langTag);
			if ($id) {
				$queryParameters['option'] = 'com_configbox';
				$queryParameters['Itemid'] = $id;
				unset($queryParameters['view'], $queryParameters['page_id'], $queryParameters['prod_id'], $queryParameters['list_id']);
				return array($prodLabel, $pageLabel);
			}
		}

		// Find a product list menu item with no specific product list id in path
		$id = KenedoRouterHelper::getParentListMenuItemId(array('0'), $langTag);
		if ($id) {
			$queryParameters['option'] = 'com_configbox';
			$queryParameters['Itemid'] = $id;
			unset($queryParameters['view'], $queryParameters['page_id'], $queryParameters['prod_id'], $queryParameters['list_id']);
			return array($prodLabel, $pageLabel);
		}

		// Try with general product lists no matter if in path or not
		$searchLink = 'index.php?option=com_configbox&view=productlist&list_id=0';

		// Check for a matching menu item
		$id = KenedoRouterHelper::getItemIdByLink($searchLink, $langTag);

		if ($id) {
			$queryParameters['option'] = 'com_configbox';
			$queryParameters['Itemid'] = $id;
			unset($queryParameters['view'], $queryParameters['page_id'], $queryParameters['prod_id'], $queryParameters['list_id']);
			return array($prodLabel, $pageLabel);
		}

		// If no product list link is found, try pages
		$searchLinks = array();
		// Item with both params set
		$searchLinks[1] = 'index.php?option=com_configbox&view=configuratorpage&prod_id='.$prodId.'&page_id='.$pageId;
		// Item with only prod_id param set
		$searchLinks[2] = 'index.php?option=com_configbox&view=configuratorpage&prod_id='.$prodId.'&page_id=0';
		// Item with both params set to zero
		$searchLinks[3] = 'index.php?option=com_configbox&view=configuratorpage&prod_id=0&page_id=0';
		// Item with no params, empty params were not set in earlier Joomla versions
		$searchLinks[4] = 'index.php?option=com_configbox&view=configuratorpage';

		foreach ($searchLinks as $key => $searchLink) {

			$id = KenedoRouterHelper::getItemIdByLink($searchLink, $langTag);

			if ($id) {
				$queryParameters['option'] = 'com_configbox';
				$queryParameters['Itemid'] = $id;
				unset($queryParameters['view'], $queryParameters['page_id'], $queryParameters['prod_id'], $queryParameters['list_id']);

				switch ($key) {

					case 1: return array();
					case 2:
						// Special case: if go for the first page in a prod/nopage menu item, do not add the page label (double content)
						// The missing page label is dealt with in the configurator page view
						if (KenedoRouterHelper::isFirstPage($prodId,$pageId)) {
							return array();
						}
						else {
							return array($pageLabel);
						}
					default: return array($prodLabel,$pageLabel);
				}

			}
		}

		// Last resort: ANY product list page. The rungs above all want a menu item that has something to do
		// with THIS product - its own page, its product view, a list it belongs to - and the two that ask for
		// 'the product list page, whichever list it shows' (list_id=0) cannot match a menu item a store is
		// able to create, because the Product List menu item type requires one specific list. So a store that
		// spreads its products over several lists and points its menu at one of them had every product
		// outside that list land on /component/configbox/<product>/<page>, while the products inside it got
		// the pretty path. The menu item only supplies the path the labels hang off, and the parse side
		// resolves those labels against the whole catalogue with no regard for lists, so any product list
		// page answers for any product - see KenedoRouterHelper::getAnyProductListMenuItemId().
		$id = KenedoRouterHelper::getAnyProductListMenuItemId($langTag);

		if ($id) {
			$queryParameters['option'] = 'com_configbox';
			$queryParameters['Itemid'] = $id;
			unset($queryParameters['view'], $queryParameters['page_id'], $queryParameters['prod_id'], $queryParameters['list_id']);
			return array($prodLabel, $pageLabel);
		}

		// This should only happen, if no matching menu items are found anywhere (a store with no product list
		// menu item at all). Joomla then builds /component/configbox/<product>/<page>, which routes back here
		// through router.php's no-active-menu-item branch.
		$segments = array($prodLabel,$pageLabel);
		unset ($queryParameters['view'],$queryParameters['prod_id'],$queryParameters['page_id'],$queryParameters['Itemid']);
		return $segments;

	}

}