<?php

namespace Rovexo\CbxCore\Payment\Controllers;

use Commerce2PaymentCallback;
use Commerce2PaymentProviderRegistry;
use Commerce2PaymentService;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Provisional;
use ConfigboxCommerce2Settings;
use ConfigboxStepAddresses;
use ConfigboxStorefrontCommerceHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Storage as KStorage;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Payment\Controllers\Commerce2PaymentController as ConfigboxControllerCommerce2Payment;

use function array_merge;
use function base64_decode;
use function file_get_contents;
use function function_exists;
use function header;
use function headers_sent;
use function http_build_query;
use function http_response_code;
use function in_array;
use function is_array;
use function json_encode;
use function method_exists;
use function ob_end_clean;
use function ob_get_level;
use function parse_str;
use function preg_match;
use function str_replace;
use function strpos;
use function strtolower;
use function strtr;
use function substr;
use function ucwords;

/**
 * ConfigboxControllerCommerce2Payment — the payment return / webhook / bridge endpoints.
 *
 * Three tasks, each with the RIGHT trust model:
 *   - bridge()  : renders the on-page / redirect / 3DS flow for the current buyer (session-gated).
 *   - return()  : the buyer's SYNCHRONOUS browser return from a hosted page (session-gated, ownership-scoped).
 *                 Applies the outcome, but the webhook is authoritative when the provider has one.
 *   - webhook() : the provider's ASYNCHRONOUS server-to-server notification. NO session — the provider is not
 *                 a logged-in user; authenticity is proven by handleCallback() (signature/secret), never by a
 *                 cookie. This is the source of truth for "paid".
 *
 * Every state change funnels through Commerce2PaymentService::applyOutcome (idempotent + amount-checked), so
 * the return and webhook paths cannot diverge.
 *
 * @see Commerce2PaymentService
 * @see docs/cb4-specs/com_configbox_commerce2_payment_plan.md §4
 */
#[LegacyName('ConfigboxControllerCommerce2Payment')]
class Commerce2PaymentController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2payment';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * The provider's return, webhook and bridge prove themselves (signature, the provider re-checked
	 * server-side) and are not guarded. The on-page confirm is posted by the payment page's script
	 * with an opaque provider credential the server re-checks with the processor: GUARD_API.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'confirm' => KenedoController::GUARD_API,
			// The provider sends the customer's browser here; the order's nonce in the link proves it
			'cancel'  => KenedoController::GUARD_NONE,
		);
	}

	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalesOrder');
	}

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCommerce2Payment');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {
		$this->bridge();
	}

	/**
	 * Render the payment bridge — the on-page card fields / 3DS / redirect handoff for the current buyer's
	 * order. Session-gated + ownership-scoped (a buyer can only pay for their own order).
	 */
	function bridge() {
		$partyId = $this->guardBuyer();
		if ($partyId === false) { return; }

		// Back on this page after paying (the browser's back button, an old tab): never a second charge
		$order = $this->ownedOrder($partyId);
		if ($order && (int) $order->paid === 1) {
			$this->setRedirect($this->confirmationUrl($order->id));
			$this->redirect();
			return;
		}

		// Ordered in another window meanwhile: that order, not a second payment. Unless this window's payment is under
		// way (back from the provider, waiting=1): then the page waits for it (Commerce2PaymentService::mayLeaveForReplacement())
		$waits = $order && KRequest::getInt('waiting') === 1 && Commerce2PaymentService::mayLeaveForReplacement($order) === false;
		$replacement = ($order && !$waits && ConfigboxCommerce2Provisional::isProvisional($order)) ? ConfigboxCommerce2Provisional::getReplacement($order) : null;
		// Its own payment may have brought money without word from the provider (the customer left the waiting page,
		// no webhook): ask once before leading to the other order, so this money gets its order and not the other one
		if ($replacement && Commerce2PaymentService::hasOpenAttempt($order) && !Commerce2PaymentService::isWithdrawn($order)
			&& ConfigboxCommerce2Provisional::reconcile($order) === 'paid') {
			$this->setRedirect($this->confirmationUrl($order->id));
			$this->redirect();
			return;
		}
		if ($replacement) {
			$this->setRedirect(KLink::getRoute($replacement->getDocumentLink(), false));
			$this->redirect();
			return;
		}

		$this->getDefaultView()->display();
	}

	/**
	 * The buyer's synchronous browser return. Ownership-scoped. Applies whatever the provider reports on the
	 * return, then sends the buyer to the confirmation page. Not the sole source of truth — the buyer can close
	 * the tab; the webhook is authoritative when present.
	 *
	 * (Named handleReturn, not `return` — the latter is a reserved word; while PHP's context-sensitive lexer
	 * tolerates it as a method name, it trips tooling and reads confusingly. The task URL uses handleReturn.)
	 */
	function handleReturn() {

		$partyId = $this->guardBuyer();
		if ($partyId === false) { return; }

		$orderId = KRequest::getInt('order_id');
		$orderModel = KenedoModel::getModel('ConfigboxModelSalesOrder');
		$order = $orderModel->getPayableOrderForParty($orderId, $partyId);
		if (!$order) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_ORDER_NOT_YOURS'), 'error');
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=commerce2quotes', false));
			$this->redirect();
			return;
		}

		$provider = Commerce2PaymentProviderRegistry::getProvider($order->payment_provider_key);
		if ($provider) {
			$providerRow = Commerce2PaymentService::providerRowForOrder($order);
			$callback = $this->buildCallback(Commerce2PaymentCallback::SOURCE_RETURN, $providerRow, $orderId);
			try {
				$outcome = $provider->handleCallback($callback);
				Commerce2PaymentService::applyOutcome($orderId, $outcome, $order->payment_provider_key);
			}
			catch (Exception $e) {
				KLog::log('Commerce 2 payment return handling failed for order '.$orderId.': '.$e->getMessage(), 'error');
			}
		}

		// An order that waited for its payment and is not paid yet: no order page for it. Still open: the payment
		// page waits for the provider. Failed or cancelled: back to the checkout, nothing was taken.
		$order = $orderModel->getPayableOrderForParty($orderId, $partyId);
		if (ConfigboxCommerce2Provisional::isProvisional($order)) {
			// The checkout's notice says which: "The payment failed" or "You cancelled the payment"
			$latest = $this->latestLedgerStatus($orderId);
			$back = ConfigboxCommerce2Provisional::checkoutLink($order, ($latest === 'cancelled') ? 'cancelled' : 'failed');
			if (in_array($latest, array('failed', 'cancelled'), true) && $back !== '') {
				$this->setRedirect(KLink::getRoute($back, false));
			}
			else {
				// Under way: the payment page waits for the provider's word (waiting=1) and offers no second payment
				$this->setRedirect(KLink::getRoute(ConfigboxStepAddresses::getPaymentLink($orderId).'&waiting=1', false));
			}
			$this->redirect();
			return;
		}

		$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $orderId, '', array('placed' => 1)), false));
		$this->redirect();
	}

	/**
	 * The customer cancelled at the provider: its cancel link (ConfigboxCommerce2Provisional::cancelLink()). With
	 * the order's nonce the open attempt is cancelled, at the provider too (Commerce2PaymentService::cancelForCustomer()),
	 * and onConfigboxCommercePaymentCancelled fires. An order that waited for this payment never was one: the
	 * customer is back in the checkout, the cart and the addresses as they were, with "You cancelled the payment.
	 * No money was taken." An order that exists (an assistant's, Pay now) shows itself with the same words. A
	 * later Pay starts a new payment. A cancel never undoes money: a paid order goes to its page.
	 */
	function cancel() {

		$partyId = $this->guardBuyer();
		if ($partyId === false) { return; }

		$orderId = KRequest::getInt('order_id');
		$order = KenedoModel::getModel('ConfigboxModelSalesOrder')->getPayableOrderForParty($orderId, $partyId);

		if (!$order) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_ORDER_NOT_YOURS'), 'error');
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return;
		}

		if ((int) $order->paid === 1) {
			$this->setRedirect($this->confirmationUrl($order->id));
			$this->redirect();
			return;
		}

		$provisional = ConfigboxCommerce2Provisional::isProvisional($order);

		$confirmed = ConfigboxCommerce2Provisional::nonceMatches($order, KRequest::getString('nonce', ''));
		if ($confirmed) {
			$paymentId = Commerce2PaymentService::cancelForCustomer($order);
			// Paid in the moment of the cancel: the order's page
			if ($paymentId === null) {
				$this->setRedirect($this->confirmationUrl($order->id));
				$this->redirect();
				return;
			}
			if ($paymentId) {
				KenedoObserver::triggerEvent('onConfigboxCommercePaymentCancelled', array((int) $order->id, $paymentId, $provisional));
			}
		}
		else {
			KLog::log('Commerce payment cancel for order '.(int) $order->id.' refused: nonce mismatch.', 'payment');
		}

		// Back to the checkout it came from - the cart's or the quote's. A link without the right nonce cancels
		// nothing, so it says nothing either
		$back = $provisional ? ConfigboxCommerce2Provisional::checkoutLink($order, $confirmed ? 'cancelled' : '') : '';
		if ($back !== '') {
			$this->setRedirect(KLink::getRoute($back, false));
			$this->redirect();
			return;
		}

		if ($confirmed) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_PAYMENT_CANCELLED_TITLE', 'You cancelled the payment.').' '.KText::_('PAYMENTS_RESULT_NO_MONEY', 'No money was taken.'), 'notice');
		}
		$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', (int) $order->id), false));
		$this->redirect();
	}

	/**
	 * The way back for a provider that keeps only one query parameter of an address: Authorize.net cuts its return and
	 * cancel addresses at the first "&". `to` is the query of this controller's handleReturn or cancel address,
	 * base64url-encoded (Commerce2ProviderAuthorizenet::relayUrl()); the customer is sent on to it. Those two tasks
	 * only - they check the order and its nonce themselves; anything else goes to the cart.
	 */
	function relay() {
		$query = base64_decode(strtr(KRequest::getString('to', ''), '-_', '+/'), true);
		$params = array();
		parse_str((string) $query, $params);
		$allowed = isset($params['option'], $params['controller'], $params['task'])
			&& $params['option'] === 'com_configbox' && $params['controller'] === 'commerce2payment'
			&& in_array($params['task'], array('handleReturn', 'cancel'), true);
		if (!$allowed) {
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return;
		}
		$this->setRedirect(ConfigboxStorefrontCommerceHelper::absoluteUrl('index.php?'.http_build_query($params)));
		$this->redirect();
	}

	/**
	 * @param int $orderId
	 * @return string The status of the order's latest payment attempt, '' for none
	 */
	protected function latestLedgerStatus($orderId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `status` FROM `#__cbx_payment` WHERE `order_id` = :order ORDER BY `id` DESC LIMIT 1", array('order' => (int) $orderId));
		return (string) $db->loadResult();
	}

	/**
	 * The provider's asynchronous webhook. NO session (a provider is not a logged-in user). The provider is
	 * resolved from the request and MUST authenticate the payload itself (signature/secret) in handleCallback
	 * before applyOutcome trusts it. Responds with the provider's expected ack so it stops retrying.
	 */
	function webhook() {

		// Mode gate only — never a session/ownership check here. No ConfigBox payments where the host runs checkout.
		if (ConfigboxCommerce2Settings::isEnabled() == false || ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			$this->sendAck('', 404);
			return;
		}

		$providerKey = Commerce2PaymentProviderRegistry::sanitizeKey(KRequest::getString('provider_key', ''));
		// An address without provider_key (Authorize.net takes none with a query string): the provider that knows the message
		if ($providerKey === '') {
			$providerKey = $this->recognizeWebhookProvider();
		}
		$provider = Commerce2PaymentProviderRegistry::getProvider($providerKey);
		if (!$provider) {
			KLog::log('Commerce 2 webhook for unknown provider "'.$providerKey.'".', 'error');
			$this->sendAck('', 404);
			return;
		}

		$providerRow = $this->providerRowFor($providerKey);
		$callback = $this->buildCallback(Commerce2PaymentCallback::SOURCE_WEBHOOK, $providerRow, 0);

		try {
			$outcome = $provider->handleCallback($callback);
		}
		catch (Exception $e) {
			KLog::log('Commerce 2 webhook handling threw for provider "'.$providerKey.'": '.$e->getMessage(), 'error');
			$this->sendAck('', 400);
			return;
		}

		// The provider must tell us which order the callback is for (via the callback's resolved order id).
		$orderId = (int) $callback->orderId;
		if ($orderId && $outcome && $outcome->status) {
			Commerce2PaymentService::applyOutcome($orderId, $outcome, $providerKey, $callback->paymentId ? (int) $callback->paymentId : null);
		}

		$this->sendAck($outcome && $outcome->ackBody !== null ? $outcome->ackBody : 'OK', $outcome ? (int) $outcome->ackStatus : 200, $outcome ? (string) $outcome->ackContentType : '');
	}

	/**
	 * ON-PAGE confirm (AJAX). The bridge's client handler posts an opaque credential (a Stripe PaymentIntent
	 * id, a token nonce, …) after the buyer finished the on-page fields + any 3DS. Session-gated + ownership-
	 * scoped. The provider finalizes server-side (it NEVER trusts the client's "success" — it re-checks with the
	 * processor) and we settle through applyOutcome. Returns JSON {status: paid|pending|failed|requires_action, redirect, code}; requires_action: the browser goes to redirect (the bank).
	 */
	function confirm() {

		$partyId = $this->guardBuyer();
		if ($partyId === false) { return; }

		$order = $this->ownedOrder($partyId);
		if (!$order) {
			$this->sendJson(array('status' => 'failed', 'error' => 'order_not_found'));
			return;
		}

		// Paid in the meantime (another tab, the webhook): never a second charge
		if ((int) $order->paid === 1) {
			$this->sendJson(array('status' => 'paid', 'redirect' => $this->confirmationUrl($order->id)));
			return;
		}

		$provider = Commerce2PaymentProviderRegistry::getProvider($order->payment_provider_key);
		// With the addresses: a provider that creates its payment only now hands them over now
		$ctx = Commerce2PaymentService::contextForOrder($order, array(
			'returnUrl'  => ConfigboxStorefrontCommerceHelper::paymentReturnUrl((int) $order->id),
			'webhookUrl' => ConfigboxStorefrontCommerceHelper::paymentWebhookUrl(),
			'cancelUrl'  => ConfigboxStorefrontCommerceHelper::absoluteUrl(ConfigboxCommerce2Provisional::cancelLink($order)),
		));
		if (!$provider || !$ctx) {
			$this->sendJson(array('status' => 'failed', 'error' => 'provider_unavailable'));
			return;
		}

		// The client-posted fields (token / intent id / …). Only the raw request scalars — the provider picks
		// what it needs and re-verifies with the processor.
		$client = array(
			'intent_id' => KRequest::getString('intent_id', ''),
			'token'     => KRequest::getString('token', ''),
			'nonce'     => KRequest::getString('nonce', ''),
			// The method chosen on the page, where the provider offers several
			'method'    => KRequest::getString('method', ''),
			// A provider's own fields of a step, as JSON (Redsys: the step of 3-D Secure, the browser's data)
			'data'      => KRequest::getString('data', ''),
		);

		// One payment at a time for a cart or a quote. Ordered in another window meanwhile: that order, and no charge.
		// An intent_id may be paid in the browser already - that money gets its order (and the store a notice), unless
		// the provider took the payment back: then none can have come in.
		$provisional = ConfigboxCommerce2Provisional::isProvisional($order);
		if ($provisional) {
			ConfigboxCommerce2Provisional::lock($order);
			$replacement = ($client['intent_id'] === '' || Commerce2PaymentService::isWithdrawn($order)) ? ConfigboxCommerce2Provisional::getReplacement($order) : null;
			if ($replacement) {
				ConfigboxCommerce2Provisional::unlock($order);
				$this->sendJson(array('status' => 'paid', 'redirect' => KLink::getRoute($replacement->getDocumentLink(), false)));
				return;
			}
		}

		try {
			$outcome = $provider->confirmPayment($ctx, $client);
		}
		catch (Exception $e) {
			if ($provisional) { ConfigboxCommerce2Provisional::unlock($order); }
			KLog::log('Commerce 2 payment confirm threw for order '.$order->id.': '.$e->getMessage(), 'error');
			$this->sendJson(array('status' => 'failed', 'error' => 'confirm_failed'));
			return;
		}

		// The customer goes on at the bank (3-D Secure, EPS, iDEAL): the attempt waits, the browser is sent there
		$nextActionUrl = ($outcome && $outcome->status === 'requires_action') ? (string) $outcome->nextActionUrl : '';
		if ($nextActionUrl !== '') {
			$outcome->status = 'pending';
		}

		if ($outcome && $outcome->status) {
			Commerce2PaymentService::applyOutcome((int) $order->id, $outcome, $order->payment_provider_key, $ctx->paymentId);
		}

		if ($provisional) {
			ConfigboxCommerce2Provisional::unlock($order);
		}

		// The provider's message marked it paid while this request asked: never "declined" for a paid order
		if ((!$outcome || $outcome->status !== 'paid') && Commerce2PaymentService::isPaidNow((int) $order->id)) {
			$this->sendJson(array('status' => 'paid', 'redirect' => $this->confirmationUrl($order->id)));
			return;
		}

		if ($nextActionUrl !== '') {
			$this->sendJson(array('status' => 'requires_action', 'redirect' => $nextActionUrl));
			return;
		}

		$this->sendJson(array(
			'status'   => $outcome ? $outcome->status : 'pending',
			// Why not, where the provider says: card_declined, processing_error (the payment could not be started) ...
			'code'     => $outcome ? (string) $outcome->declineCode : '',
			'redirect' => KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $order->id, '', array('placed' => 1)), false),
		) + (!empty($outcome->clientPayload) ? array('payload' => $outcome->clientPayload) : array()));
	}

	/**
	 * ASYNC poll status (AJAX). The on-page "processing…" handler polls this until the order is settled (a
	 * webhook has arrived) or fails. Session-gated + ownership-scoped. Returns JSON {status, redirect}.
	 */
	function status() {

		$partyId = $this->guardBuyer();
		if ($partyId === false) { return; }

		$order = $this->ownedOrder($partyId);
		if (!$order) {
			$this->sendJson(array('status' => 'failed', 'error' => 'order_not_found'));
			return;
		}

		// Already paid? Short-circuit.
		if ((int) $order->paid === 1) {
			$this->sendJson(array('status' => 'paid', 'redirect' => $this->confirmationUrl($order->id)));
			return;
		}

		$provider = Commerce2PaymentProviderRegistry::getProvider($order->payment_provider_key);
		$ctx = Commerce2PaymentService::contextForOrder($order);
		$status = 'pending';
		if ($provider && $ctx) {
			try {
				$outcome = $provider->getPaymentStatus($ctx);
				if ($outcome && $outcome->status) {
					// A provider that can confirm out-of-band settles here too (idempotent).
					if ($outcome->status === 'paid') {
						Commerce2PaymentService::applyOutcome((int) $order->id, $outcome, $order->payment_provider_key, $ctx->paymentId);
					}
					$status = $outcome->status;
				}
			}
			catch (Exception $e) {
				KLog::log('Commerce 2 payment status threw for order '.$order->id.': '.$e->getMessage(), 'error');
			}
		}

		// Ordered in another window meanwhile: the waiting page leaves for that order - once its own payment cannot
		// bring money any more. While the provider says pending it keeps asking: that money gets an order of its own.
		$leaves = $status !== 'paid' && ConfigboxCommerce2Provisional::isProvisional($order) && Commerce2PaymentService::mayLeaveForReplacement($order, $status);
		$replacement = $leaves ? ConfigboxCommerce2Provisional::getReplacement($order) : null;
		if ($replacement) {
			$this->sendJson(array('status' => 'paid', 'redirect' => KLink::getRoute($replacement->getDocumentLink(), false)));
			return;
		}

		$this->sendJson(array('status' => $status, 'redirect' => $this->confirmationUrl($order->id)));
	}

	// ================================================================================================
	// Helpers
	// ================================================================================================

	/** The current buyer's order (ownership-scoped; one that waits for its online payment included), or null. */
	protected function ownedOrder($partyId) {
		$orderId = KRequest::getInt('order_id');
		$orderModel = KenedoModel::getModel('ConfigboxModelSalesOrder');
		return $orderModel->getPayableOrderForParty($orderId, $partyId);
	}

	protected function confirmationUrl($orderId) {
		return KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $orderId, '', array('placed' => 1)), false);
	}

	/** Emit a JSON body (for the AJAX confirm/status endpoints), then stop. */
	protected function sendJson($data, $status = 200) {
		if (!headers_sent()) {
			KenedoPlatform::p()->setResponseStatus($status);
			header('Content-Type: application/json; charset=utf-8');
		}
		echo json_encode($data);
	}

	/** Shared buyer gate: mode on + logged in. Returns the current party id, or false after redirecting. */
	protected function guardBuyer() {
		// The session ended while the person was at the payment provider: the sign-in, and the order after it. Nobody is signed in by an address.
		if (ConfigboxCommerce2Settings::isEnabled() && ConfigboxCommerce2Settings::hostOwnsCheckout() == false && KenedoPlatform::p()->isLoggedIn() == false && KRequest::getInt('order_id')) {
			$this->setRedirect(ConfigboxCommerce2Partner::getLoginUrl(ConfigboxStepAddresses::getPaymentLink(KRequest::getInt('order_id'))));
			$this->redirect();
			return false;
		}
		// Off, signed out, or where the host runs checkout (Magento: an accepted quote goes into Magento's cart), there is no ConfigBox checkout - so no ConfigBox payment either.
		if (ConfigboxCommerce2Settings::isEnabled() == false || ConfigboxCommerce2Settings::hostOwnsCheckout() || KenedoPlatform::p()->isLoggedIn() == false) {
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}
		return (int) ConfigboxCommerce2Party::getCurrentPartyId();
	}

	/** The enabled provider row for a key (so the callback carries the provider's settings). Null if none. */
	protected function providerRowFor($providerKey) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_payment_provider` WHERE `provider_key` = '".$db->getEscaped($providerKey)."' AND `published` = 1 ORDER BY `id` LIMIT 1");
		return $db->loadObject();
	}

	/**
	 * The published provider whose recognizesWebhook() claims the message, for a webhook address without provider_key.
	 *
	 * @return string Its key, '' for none
	 */
	protected function recognizeWebhookProvider() {
		$probe = $this->buildCallback(Commerce2PaymentCallback::SOURCE_WEBHOOK, null, 0);
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT DISTINCT `provider_key` FROM `#__cbx_payment_provider` WHERE `published` = 1 ORDER BY `provider_key`");
		foreach ((array) $db->loadResultList() as $key) {
			$provider = Commerce2PaymentProviderRegistry::getProvider((string) $key);
			if ($provider && method_exists($provider, 'recognizesWebhook') && $provider->recognizesWebhook($probe)) {
				return (string) $key;
			}
		}
		return '';
	}

	/** Build a normalized callback object from the current request. */
	protected function buildCallback($source, $providerRow, $orderId) {
		$callback = new Commerce2PaymentCallback();
		$callback->source = $source;
		$callback->orderId = (int) ($orderId ? $orderId : KRequest::getInt('order_id'));
		$callback->paymentId = KRequest::getInt('payment_id');
		$callback->settings = $providerRow ? Commerce2PaymentService::settingsOf($providerRow) : new KStorage(array());
		$callback->testMode = $providerRow ? (bool) $providerRow->test_mode : true;
		// Raw request params (GET + POST) for simple providers; a provider that needs to verify a signature
		// uses rawBody + headers instead. GET overrides POST is fine — providers read specific keys.
		$callback->params = array_merge(KRequest::getAll('POST'), KRequest::getAll('GET'));
		$callback->headers = $this->requestHeaders();
		$callback->rawBody = file_get_contents('php://input');
		return $callback;
	}

	/** Best-effort request headers (for signature verification). */
	protected function requestHeaders() {
		if (function_exists('getallheaders')) {
			$h = getallheaders();
			if (is_array($h)) { return $h; }
		}
		$headers = array();
		foreach ($_SERVER as $k => $v) {
			if (strpos($k, 'HTTP_') === 0) {
				$name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($k, 5)))));
				$headers[$name] = KRequest::getServer($k);
			}
		}
		return $headers;
	}

	/** Echo a raw ack body + status back to the provider (webhook), then stop. */
	protected function sendAck($body, $status = 200, $contentType = '') {
		// END the request, hard — the same fix the new paymentgateway ack carries: returning hands
		// the buffered output to the host's document pipeline, which stamps ITS OWN 200 over
		// whatever status was set here. Latent for years because these IPNs never used status
		// codes; fixed alongside the payments rework so a future 4xx actually leaves the building.
		while (ob_get_level() > 0) {
			ob_end_clean();
		}
		http_response_code($status);
		header('Content-Type: '.(preg_match('#^text/(plain|html)(; charset=utf-8)?$#', $contentType) ? $contentType : 'text/plain; charset=utf-8'));
		echo (string) $body;
		// Through the platform, so that a kernel can catch the end; on Joomla, WordPress and Magento it ends the process here
		$this->finishResponse();
	}

	/**
	 * The payment page's address (ConfigboxStepAddresses): .../checkout/payment/12. Every task keeps its plain
	 * address - the provider's return, cancel and webhook addresses above all, which are handed to the provider.
	 *
	 * @param string[] $queryParameters
	 * @return string[]
	 */
	function getUrlSegments(&$queryParameters) {
		return ConfigboxStepAddresses::getUrlSegments($queryParameters);
	}

}
