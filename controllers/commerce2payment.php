<?php
defined('CB_VALID_ENTRY') or die();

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
class ConfigboxControllerCommerce2Payment extends KenedoController {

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
		if ($this->guardBuyer() === false) { return; }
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
		$order = $orderModel->getOrderForParty($orderId, $partyId);
		if (!$order) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_ORDER_NOT_YOURS'));
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=commerce2quotes', false));
			$this->redirect();
			return;
		}

		$provider = Commerce2PaymentProviderRegistry::getProvider($order->payment_provider_key);
		if ($provider) {
			$providerRow = $this->providerRowFor($order->payment_provider_key);
			$callback = $this->buildCallback(Commerce2PaymentCallback::SOURCE_RETURN, $providerRow, $orderId);
			try {
				$outcome = $provider->handleCallback($callback);
				Commerce2PaymentService::applyOutcome($orderId, $outcome, $order->payment_provider_key);
			}
			catch (Exception $e) {
				KLog::log('Commerce 2 payment return handling failed for order '.$orderId.': '.$e->getMessage(), 'error');
			}
		}

		$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $orderId, '', array('placed' => 1)), false));
		$this->redirect();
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

		$this->sendAck($outcome && $outcome->ackBody !== null ? $outcome->ackBody : 'OK', 200);
	}

	/**
	 * ON-PAGE confirm (AJAX). The bridge's client handler posts an opaque credential (a Stripe PaymentIntent
	 * id, a token nonce, …) after the buyer finished the on-page fields + any 3DS. Session-gated + ownership-
	 * scoped. The provider finalizes server-side (it NEVER trusts the client's "success" — it re-checks with the
	 * processor) and we settle through applyOutcome. Returns JSON {status: paid|pending|failed, redirect}.
	 */
	function confirm() {

		$partyId = $this->guardBuyer();
		if ($partyId === false) { return; }

		$order = $this->ownedOrder($partyId);
		if (!$order) {
			$this->sendJson(array('status' => 'failed', 'error' => 'order_not_found'));
			return;
		}

		$provider = Commerce2PaymentProviderRegistry::getProvider($order->payment_provider_key);
		$ctx = Commerce2PaymentService::contextForOrder($order);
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
		);

		try {
			$outcome = $provider->confirmPayment($ctx, $client);
		}
		catch (Exception $e) {
			KLog::log('Commerce 2 payment confirm threw for order '.$order->id.': '.$e->getMessage(), 'error');
			$this->sendJson(array('status' => 'failed', 'error' => 'confirm_failed'));
			return;
		}

		if ($outcome && $outcome->status) {
			Commerce2PaymentService::applyOutcome((int) $order->id, $outcome, $order->payment_provider_key, $ctx->paymentId);
		}

		$this->sendJson(array(
			'status'   => $outcome ? $outcome->status : 'pending',
			'redirect' => KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $order->id, '', array('placed' => 1)), false),
		));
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

		$this->sendJson(array('status' => $status, 'redirect' => $this->confirmationUrl($order->id)));
	}

	// ================================================================================================
	// Helpers
	// ================================================================================================

	/** The current buyer's order (ownership-scoped), or null. */
	protected function ownedOrder($partyId) {
		$orderId = KRequest::getInt('order_id');
		$orderModel = KenedoModel::getModel('ConfigboxModelSalesOrder');
		return $orderModel->getOrderForParty($orderId, $partyId);
	}

	protected function confirmationUrl($orderId) {
		return KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $orderId, '', array('placed' => 1)), false);
	}

	/** Emit a JSON body (for the AJAX confirm/status endpoints), then stop. */
	protected function sendJson($data, $status = 200) {
		if (!headers_sent()) {
			http_response_code($status);
			header('Content-Type: application/json; charset=utf-8');
		}
		echo json_encode($data);
	}

	/** Shared buyer gate: mode on + logged in. Returns the current party id, or false after redirecting. */
	protected function guardBuyer() {
		// Off, signed out, or where the host runs checkout (Magento: an accepted quote goes into Magento's cart), there is no ConfigBox checkout - so no ConfigBox payment either.
		if (ConfigboxCommerce2Settings::isEnabled() == false || ConfigboxCommerce2Settings::hostOwnsCheckout() || KenedoPlatform::p()->isLoggedIn() == false) {
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}
		return (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty();
	}

	/** The enabled provider row for a key (so the callback carries the provider's settings). Null if none. */
	protected function providerRowFor($providerKey) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_payment_provider` WHERE `provider_key` = '".$db->getEscaped($providerKey)."' AND `published` = 1 ORDER BY `id` LIMIT 1");
		return $db->loadObject();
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
	protected function sendAck($body, $status = 200) {
		// END the request, hard — the same fix the new paymentgateway ack carries: returning hands
		// the buffered output to the host's document pipeline, which stamps ITS OWN 200 over
		// whatever status was set here. Latent for years because these IPNs never used status
		// codes; fixed alongside the payments rework so a future 4xx actually leaves the building.
		while (ob_get_level() > 0) {
			ob_end_clean();
		}
		http_response_code($status);
		header('Content-Type: text/plain; charset=utf-8');
		echo (string) $body;
		die;
	}

	function getUrlSegments(&$queryParameters) {
		return array();
	}

}
