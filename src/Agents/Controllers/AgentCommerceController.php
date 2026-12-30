<?php

namespace Rovexo\CbxCore\Agents\Controllers;

use ConfigboxAgentCommerce;
use ConfigboxAgentCommerceAcp;
use ConfigboxAgentCommerceAp2;
use ConfigboxAgentCommerceError;
use ConfigboxAgentCommerceKeys;
use ConfigboxAgentCommerceUcp;
use ConfigboxAgentLogHelper;
use ConfigboxAgentPaymentHandlers;
use ConfigboxAgentSignature;
use ConfigboxApiResponseSent;
use ConfigboxApiTokenHelper;
use ConfigboxOauthHelper;
use ConfigboxPrices;
use ConfigboxStorefrontCatalogHelper;
use ConfigboxStorefrontMcpHelper;
use ConfigboxStoreHelper;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Agents\Controllers\AgentCommerceController as ConfigboxControllerAgentcommerce;
use Rovexo\CbxCore\Api\Controllers\ApiV1Controller as ConfigboxControllerApiv1;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Throwable;

use function call_user_func;
use function count;
use function gmdate;
use function hash;
use function implode;
use function in_array;
use function is_array;
use function json_decode;
use function json_encode;
use function mb_substr;
use function number_format;
use function preg_match;
use function strlen;
use function strtolower;

/**
 * The agent commerce protocols' HTTP endpoints.
 *
 *   /.well-known/acp.json                   ACP discovery (task acpDiscovery)
 *   /.well-known/ucp                        UCP business profile (task ucpProfile)
 *   /cbx-api/acp/checkout_sessions[...]     ACP checkout (task acp)
 *   /cbx-api/acp/feed.jsonl                 product feed (OpenAI product feed fields; ?format=acp for ACP Feed API products)
 *   /cbx-api/ucp/checkout-sessions[...]     UCP checkout (task ucp)
 *   /cbx-api/ucp/orders/{id}                UCP order
 *
 * Each protocol answers 404 while its switch (Settings > Agent access) is off.
 *
 * THE FRONT DOOR IS MCP's (ConfigboxControllerApiv1::openAgentConnection()): the same bearer token
 * check, audience binding, rate limit, "may this account use an agent", acting agent and order
 * limits. A checkout then runs the storefront tools (ConfigboxAgentCommerce), so nothing here can do
 * what an MCP agent could not.
 */
#[LegacyName('ConfigboxControllerAgentcommerce')]
class AgentCommerceController extends ConfigboxControllerApiv1 {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'agentcommerce';

	/**
	 * Not guarded: agent checkout calls authenticate with the agent's key or signed
	 * request, never with a browser's session.
	 * (KenedoController::getRequestGuard())
	 *
	 * @param string $task
	 * @return string
	 */
	public function getRequestGuard($task) {
		return KenedoController::GUARD_NONE;
	}

	/** @var string acp | ucp */
	protected $protocol = '';

	/** @var array Response headers every answer of this request carries. */
	protected $echoHeaders = array();

	// ---------------------------------------------------------------------------------------------
	// Discovery
	// ---------------------------------------------------------------------------------------------

	public function acpDiscovery() {
		// The same for everybody, and caches may keep it: nobody's session, no cookie. So also below
		KSession::beginForThisRequestOnly();
		try {
			if (!ConfigboxAgentCommerce::isEnabled(ConfigboxAgentCommerce::PROTOCOL_ACP)) {
				$this->respond(404, array('type' => 'invalid_request', 'code' => 'not_found', 'message' => 'This store does not offer the Agentic Commerce Protocol.'));
			}
			KenedoPlatform::p()->setResponseHeader('Cache-Control', 'public, max-age=3600');
			$this->respond(200, ConfigboxAgentCommerceAcp::discovery());
		}
		catch (ConfigboxApiResponseSent $e) {
			return;
		}
	}

	public function ucpProfile() {
		KSession::beginForThisRequestOnly();
		try {
			if (!ConfigboxAgentCommerce::isEnabled(ConfigboxAgentCommerce::PROTOCOL_UCP)) {
				$this->respond(404, array('code' => 'not_found', 'content' => 'This store does not offer the Universal Commerce Protocol.'));
			}
			KenedoPlatform::p()->setResponseHeader('Cache-Control', 'public, max-age=3600');
			$this->respond(200, ConfigboxAgentCommerceUcp::profile());
		}
		catch (ConfigboxApiResponseSent $e) {
			return;
		}
	}

	// ---------------------------------------------------------------------------------------------
	// Checkout
	// ---------------------------------------------------------------------------------------------

	public function acp() {
		$this->run(ConfigboxAgentCommerce::PROTOCOL_ACP);
	}

	public function ucp() {
		$this->run(ConfigboxAgentCommerce::PROTOCOL_UCP);
	}

	protected function run($protocol) {

		$this->protocol = $protocol;
		ConfigboxAgentCommerce::setCurrentProtocol($protocol);

		try {
			try {
				$this->handle();
			}
			catch (ConfigboxAgentCommerceError $e) {
				$this->respondError($e);
			}
			catch (ConfigboxApiResponseSent $e) {
				throw $e;
			}
			catch (Throwable $e) {
				KLog::log('Agent commerce ('.$protocol.'): '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine(), 'error');
				$this->respondError(new ConfigboxAgentCommerceError(500, 'processing_error', 'processing_error', 'The store could not handle this request.'));
			}
		}
		catch (ConfigboxApiResponseSent $e) {
			return;
		}
	}

	protected function handle() {

		$method = $this->getMethod();
		$segments = $this->getPathSegments();

		$requestId = $this->header('Request-Id');
		if ($requestId !== '') {
			$this->echoHeaders['Request-Id'] = mb_substr($requestId, 0, 200);
		}

		if (!ConfigboxAgentCommerce::isEnabled($this->protocol)) {
			throw new ConfigboxAgentCommerceError(404, 'invalid_request', 'not_found', 'This store does not offer this protocol.');
		}

		// What needs no token: the product feed and the invoice handler's description.
		if ($method === 'GET' && $this->answerPublic($segments)) {
			return;
		}

		$this->checkProtocolHeaders();
		$this->checkSignature();
		$this->openConnection();

		if ($this->protocol === ConfigboxAgentCommerce::PROTOCOL_ACP) {
			$this->routeAcp($method, $segments);
		}
		else {
			$this->routeUcp($method, $segments);
		}
	}

	/**
	 * ACP: API-Version. UCP: UCP-Agent.
	 */
	protected function checkProtocolHeaders() {

		if ($this->protocol === ConfigboxAgentCommerce::PROTOCOL_ACP) {

			$version = $this->header('API-Version');

			if ($version === '') {
				$this->respond(400, array('type' => 'invalid_request', 'code' => 'missing_api_version', 'message' => 'Send the API-Version header.', 'supported_versions' => ConfigboxAgentCommerceAcp::SUPPORTED_VERSIONS));
			}

			if (!in_array($version, ConfigboxAgentCommerceAcp::SUPPORTED_VERSIONS, true)) {
				$this->respond(400, array('type' => 'invalid_request', 'code' => 'unsupported_api_version', 'message' => 'API-Version '.$version.' is not supported.', 'supported_versions' => ConfigboxAgentCommerceAcp::SUPPORTED_VERSIONS));
			}

			$this->echoHeaders['API-Version'] = $version;
			return;
		}

		$agent = $this->header('UCP-Agent');

		if ($agent === '' || !preg_match('/profile="?https:\/\//i', $agent)) {
			$this->respond(400, array('code' => 'invalid_profile_url', 'content' => 'Send UCP-Agent: profile="https://…" naming your platform profile.'));
		}
	}

	/**
	 * The store's agent signature mode: a bad signature is always refused; with `require` an unsigned
	 * request is too.
	 */
	protected function checkSignature() {

		$mode = ConfigboxAgentSignature::getMode();

		if ($mode === ConfigboxAgentSignature::MODE_OFF) {
			return;
		}

		$outcome = ConfigboxAgentSignature::check();

		// A signature that fails is refused. One by an agent whose keys the store does not know is not a
		// forgery: it is recorded as a claim and goes on - unless signed agents are required.
		if ($outcome['signed'] && !$outcome['verified'] && (empty($outcome['unknown']) || $mode === ConfigboxAgentSignature::MODE_REQUIRE)) {
			throw new ConfigboxAgentCommerceError(401, 'invalid_request', 'signature_invalid', 'The request signature was not accepted: '.$outcome['error']);
		}

		if (!$outcome['signed'] && $mode === ConfigboxAgentSignature::MODE_REQUIRE) {
			throw new ConfigboxAgentCommerceError(401, 'invalid_request', 'signature_missing', 'This store accepts checkouts only from agents that sign their requests (HTTP Message Signatures, RFC 9421 - Web Bot Auth, Visa Trusted Agent Protocol or Mastercard Agent Pay).');
		}
	}

	/**
	 * Bearer token, then MCP's front door.
	 */
	protected function openConnection() {

		$presented = $this->getBearerToken();

		if ($presented === '') {
			throw new ConfigboxAgentCommerceError(401, 'invalid_request', 'requires_sign_in', 'Send Authorization: Bearer <token> - an access token for the customer account the checkout is for (OAuth: '.ConfigboxOauthHelper::getPrMetadataUrl().').');
		}

		$token = ConfigboxApiTokenHelper::verify($presented);

		if ($token === null) {
			throw new ConfigboxAgentCommerceError(401, 'invalid_request', 'invalid_token', 'That token is not valid - it may have expired or been revoked.');
		}

		ConfigboxApiTokenHelper::touch($token->id);
		$this->token = $token;

		$this->limitMcp('mcp_token', ConfigboxApiTokenHelper::getConnectionKey($token));

		$refusal = $this->openAgentConnection($token);

		if ($refusal !== null) {
			$code = ($refusal[1] === 'AGENT_USE_NOT_ENABLED') ? 'requires_sign_in' : 'invalid_token';
			throw new ConfigboxAgentCommerceError($refusal[0], 'invalid_request', $code, $refusal[2]);
		}
	}

	// ---------------------------------------------------------------------------------------------
	// ACP routes
	// ---------------------------------------------------------------------------------------------

	protected function routeAcp($method, array $segments) {

		if (!isset($segments[0]) || $segments[0] !== 'checkout_sessions' || count($segments) > 3) {
			throw new ConfigboxAgentCommerceError(404, 'invalid_request', 'not_found', 'Unknown ACP endpoint.');
		}

		$id = isset($segments[1]) ? $segments[1] : '';
		$action = isset($segments[2]) ? $segments[2] : '';

		if ($id === '') {
			$this->assertVerb($method, array('POST'));
			$this->idempotent($method, function ($body) {
				$session = ConfigboxAgentCommerce::create(ConfigboxAgentCommerce::PROTOCOL_ACP, ConfigboxAgentCommerceAcp::VERSION, ConfigboxAgentCommerceAcp::readInput($body));
				return array(201, ConfigboxAgentCommerceAcp::session($session));
			});
		}

		if ($action === '') {

			if ($method === 'GET') {
				$session = ConfigboxAgentCommerce::load($id, ConfigboxAgentCommerce::PROTOCOL_ACP);
				$this->respond(200, ConfigboxAgentCommerceAcp::session($session));
			}

			$this->assertVerb($method, array('GET', 'POST'));
			$this->idempotent($method, function ($body) use ($id) {
				$session = ConfigboxAgentCommerce::load($id, ConfigboxAgentCommerce::PROTOCOL_ACP);
				ConfigboxAgentCommerce::update($session, ConfigboxAgentCommerceAcp::readInput($body));
				return array(200, ConfigboxAgentCommerceAcp::session($session));
			});
		}

		$this->assertVerb($method, array('POST'));

		if ($action === 'complete') {
			$this->idempotent($method, function ($body) use ($id) {
				$session = ConfigboxAgentCommerce::load($id, ConfigboxAgentCommerce::PROTOCOL_ACP);
				if (empty($body['payment_data']) || !is_array($body['payment_data'])) {
					throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'missing', 'Completing needs payment_data.', '$.payment_data');
				}
				$input = array();
				if (isset($body['buyer']) && is_array($body['buyer'])) {
					$input = ConfigboxAgentCommerceAcp::readInput(array('buyer' => $body['buyer']));
					ConfigboxAgentCommerce::update($session, $input);
				}
				try {
					ConfigboxAgentCommerce::complete($session, ConfigboxAgentCommerceAcp::readPayment($body), $this->header('Idempotency-Key'));
				}
				catch (ConfigboxAgentCommerceError $e) {
					// A declined card is a business outcome: the session (its order placed, waiting for
					// payment) with a payment_declined message - the agent asks for another card.
					if ($e->code === 'payment_declined' && $e->declineCode !== '') {
						return array(200, ConfigboxAgentCommerceAcp::session($session));
					}
					throw $e;
				}
				return array(200, ConfigboxAgentCommerceAcp::session($session));
			});
		}

		if ($action === 'cancel') {
			$this->idempotent($method, function ($body) use ($id) {
				$session = ConfigboxAgentCommerce::load($id, ConfigboxAgentCommerce::PROTOCOL_ACP);
				if (!empty($body['intent_trace']['reason_code'])) {
					$session->state['cancelReason'] = mb_substr((string) $body['intent_trace']['reason_code'], 0, 40);
				}
				ConfigboxAgentCommerce::cancel($session);
				return array(200, ConfigboxAgentCommerceAcp::session($session));
			});
		}

		throw new ConfigboxAgentCommerceError(404, 'invalid_request', 'not_found', 'Unknown ACP endpoint.');
	}

	// ---------------------------------------------------------------------------------------------
	// UCP routes
	// ---------------------------------------------------------------------------------------------

	protected function routeUcp($method, array $segments) {

		$first = isset($segments[0]) ? $segments[0] : '';

		if ($first === 'orders' && isset($segments[1]) && count($segments) === 2) {
			$this->assertVerb($method, array('GET'));
			$this->respond(200, $this->ucpOrder($segments[1]));
		}

		if ($first !== 'checkout-sessions' || count($segments) > 3) {
			throw new ConfigboxAgentCommerceError(404, 'invalid_request', 'not_found', 'Unknown UCP endpoint.');
		}

		$id = isset($segments[1]) ? $segments[1] : '';
		$action = isset($segments[2]) ? $segments[2] : '';

		if ($id === '') {
			$this->assertVerb($method, array('POST'));
			$this->idempotent($method, function ($body) {
				$session = ConfigboxAgentCommerce::create(ConfigboxAgentCommerce::PROTOCOL_UCP, ConfigboxAgentCommerceUcp::VERSION, ConfigboxAgentCommerceUcp::readInput($body));
				return array(201, ConfigboxAgentCommerceUcp::checkout($session));
			});
		}

		if ($action === '') {

			if ($method === 'GET') {
				$session = ConfigboxAgentCommerce::load($id, ConfigboxAgentCommerce::PROTOCOL_UCP);
				$this->respond(200, ConfigboxAgentCommerceUcp::checkout($session));
			}

			$this->assertVerb($method, array('GET', 'PUT'));
			$this->idempotent($method, function ($body) use ($id) {
				$session = ConfigboxAgentCommerce::load($id, ConfigboxAgentCommerce::PROTOCOL_UCP);
				ConfigboxAgentCommerce::update($session, ConfigboxAgentCommerceUcp::readInput($body));
				return array(200, ConfigboxAgentCommerceUcp::checkout($session));
			});
		}

		$this->assertVerb($method, array('POST'));

		if ($action === 'complete') {
			$this->idempotent($method, function ($body) use ($id) {
				return $this->completeUcp($id, $body);
			});
		}

		if ($action === 'cancel') {
			$this->idempotent($method, function ($body) use ($id) {
				$session = ConfigboxAgentCommerce::load($id, ConfigboxAgentCommerce::PROTOCOL_UCP);
				ConfigboxAgentCommerce::cancel($session);
				return array(200, ConfigboxAgentCommerceUcp::checkout($session));
			});
		}

		throw new ConfigboxAgentCommerceError(404, 'invalid_request', 'not_found', 'Unknown UCP endpoint.');
	}

	/**
	 * UCP: a business outcome is HTTP 200 with the checkout and its messages - a refused completion too.
	 */
	protected function completeUcp($id, array $body) {

		$session = ConfigboxAgentCommerce::load($id, ConfigboxAgentCommerce::PROTOCOL_UCP);
		$payment = ConfigboxAgentCommerceUcp::readPayment($body);

		if ($payment['count'] > 1) {
			return array(200, ConfigboxAgentCommerceUcp::checkout($session, array(ConfigboxAgentCommerce::message('error', 'payment_failed', '$.payment.instruments', 'Send exactly one payment instrument.', 'recoverable'))));
		}

		// AP2: the buyer's agent accepted exactly an offer the store signed.
		if (ConfigboxAgentCommerce::acceptsAp2() && $session->status !== ConfigboxAgentCommerce::STATUS_COMPLETED) {

			$check = ConfigboxAgentCommerceAp2::verifyCheckoutMandate($session, isset($body['ap2']['checkout_mandate']) ? (string) $body['ap2']['checkout_mandate'] : '');

			ConfigboxAgentLogHelper::recordEvent('agent_commerce_mandate', (int) ConfigboxStorefrontMcpHelper::getTokenId(), (int) $session->cb_user_id,
				array('checkout' => $session->public_id), ConfigboxAgentLogHelper::SURFACE_STOREFRONT, array(),
				$check['ok'] ? ConfigboxAgentLogHelper::OUTCOME_OK : ConfigboxAgentLogHelper::OUTCOME_REFUSED, $check['ok'] ? null : $check['message']);

			if (!$check['ok']) {
				return array(200, ConfigboxAgentCommerceUcp::checkout($session, array(ConfigboxAgentCommerce::message('error', $check['code'], '$.ap2.checkout_mandate', $check['message'], 'requires_buyer_review'))));
			}

			$mandates = is_array($session->mandates) ? $session->mandates : array();
			$mandates['checkoutMandate'] = array('receivedAt' => gmdate('Y-m-d\TH:i:s\Z'), 'agentKeyVerified' => $check['agentKeyVerified'], 'claims' => $check['claims'], 'sha256' => hash('sha256', (string) $body['ap2']['checkout_mandate']));
			$session->mandates = $mandates;
			ConfigboxAgentCommerce::store($session);
		}

		try {
			ConfigboxAgentCommerce::complete($session, $payment, $this->header('Idempotency-Key'));
		}
		catch (ConfigboxAgentCommerceError $e) {

			if ($e->status >= 500) {
				throw $e;
			}

			// A declined card: the order is placed and waits for payment - ask for another card
			// (the checkout's own messages say so).
			if ($e->code === 'payment_declined' && $e->declineCode !== '') {
				return array(200, ConfigboxAgentCommerceUcp::checkout($session));
			}

			// Nothing the store can take from an agent: hand the buyer over to the shop.
			$severity = in_array($e->code, array('payment_declined', 'missing'), true) ? 'requires_buyer_input' : 'recoverable';

			return array(200, ConfigboxAgentCommerceUcp::checkout($session, array(ConfigboxAgentCommerce::message('error', ($e->code === 'payment_declined') ? 'payment_failed' : $e->code, $e->param, $e->getMessage(), $severity))));
		}

		return array(200, ConfigboxAgentCommerceUcp::checkout($session));
	}

	protected function ucpOrder($ref) {

		$ctx = ConfigboxAgentCommerce::requireBuyer();

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT s.* FROM `#__cbx_agent_checkout` s JOIN `#__cbx_order` o ON o.`id` = s.`order_id` WHERE (o.`order_number` = ? OR s.`public_id` = ? OR o.`host_order_ref` = ?) AND s.`cb_user_id` = ? AND s.`protocol` = 'ucp' LIMIT 1", array((string) $ref, (string) $ref, (string) $ref, (int) $ctx['cbUserId']));
		$session = $db->loadObject();

		if (!$session) {
			throw new ConfigboxAgentCommerceError(404, 'invalid_request', 'not_found', 'There is no order "'.$ref.'" from a UCP checkout of this customer.');
		}

		return ConfigboxAgentCommerceUcp::order($session, (int) $session->order_id);
	}

	// ---------------------------------------------------------------------------------------------
	// Public documents
	// ---------------------------------------------------------------------------------------------

	protected function answerPublic(array $segments) {

		$path = implode('/', $segments);

		if ($this->protocol === ConfigboxAgentCommerce::PROTOCOL_ACP && in_array($path, array('feed.jsonl', 'feed'), true)) {
			$this->sendFeed(KRequest::getString('format', '') === 'acp');
		}

		if ($this->protocol === ConfigboxAgentCommerce::PROTOCOL_ACP && in_array($path, array('handlers/card', 'handlers/card.json'), true)) {
			$this->respond(200, ConfigboxAgentPaymentHandlers::cardHandlerSpec());
		}

		if ($this->protocol === ConfigboxAgentCommerce::PROTOCOL_UCP && in_array($path, array('handlers/network_token', 'handlers/network_token.json'), true)) {
			$this->respond(200, ConfigboxAgentPaymentHandlers::networkTokenHandlerSpec());
		}

		if ($path === 'handlers/invoice' || $path === 'handlers/invoice.json') {
			$spec = ConfigboxAgentCommerceUcp::invoiceHandlerSpec();
			if ($this->protocol === ConfigboxAgentCommerce::PROTOCOL_ACP) {
				$spec['name'] = ConfigboxAgentCommerceAcp::reverseDomain().'.invoice';
				$spec['description'] = 'The order is placed on the store\'s payment terms ('.ConfigboxAgentCommerce::getPaymentTerms().') and invoiced to the linked customer account. Complete with payment_data {"handler_id": "invoice", "purchase_order_number": "<the buyer\'s PO number>"}.';
				unset($spec['instrument']);
			}
			$this->respond(200, $spec);
		}

		return false;
	}

	/**
	 * The product feed, JSON Lines: OpenAI's product feed fields (a hosted feed URL is one of its
	 * delivery options), or with ?format=acp the ACP Feed API's Product objects. Prices are the ones a
	 * visitor without an account sees, and none where the store shows prices on request.
	 *
	 * @param bool $acpProducts
	 */
	protected function sendFeed($acpProducts) {

		KSession::beginForThisRequestOnly();

		$lines = array();
		$offset = 0;
		$store = ConfigboxStoreHelper::getStoreRecord();
		$seller = !empty($store->shopname) ? (string) $store->shopname : '';
		$country = '';

		if (!empty($store->country_id)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `country_2_code` FROM `#__cbx_countries` WHERE `id` = ?", array((int) $store->country_id));
			$country = (string) $db->loadResult();
		}

		do {
			$page = ConfigboxStorefrontCatalogHelper::search('', ConfigboxStorefrontCatalogHelper::MAX_LIMIT, $offset);

			foreach ($page['products'] as $product) {
				$lines[] = $acpProducts ? $this->acpProduct($product) : $this->feedItem($product, $seller, $country);
			}

			$offset = $page['nextOffset'];
		}
		while ($offset !== null && $offset < 5000);

		KenedoPlatform::p()->setResponseStatus(200);
		KenedoPlatform::p()->setDocumentMimeType('application/jsonl');
		KenedoPlatform::p()->setResponseHeader('Cache-Control', 'public, max-age=900');

		foreach ($lines as $line) {
			echo json_encode($line, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
		}

		throw new ConfigboxApiResponseSent();
	}

	protected function feedItem(array $product, $seller, $country) {

		$item = array(
			'item_id'              => 'product-'.(int) $product['id'],
			'title'                => (string) $product['title'],
			'description'          => isset($product['description']) ? (string) $product['description'] : (string) $product['title'],
			'url'                  => isset($product['url']) ? (string) $product['url'] : '',
			'brand'                => isset($product['identifiers']['brand']) ? (string) $product['identifiers']['brand'] : $seller,
			'seller_name'          => $seller,
			'availability'         => 'in_stock',
			'is_eligible_search'   => true,
			'is_eligible_checkout' => ConfigboxAgentCommerce::isEnabled(ConfigboxAgentCommerce::PROTOCOL_ACP),
		);

		if (isset($product['imageUrl'])) {
			$item['image_url'] = (string) $product['imageUrl'];
		}

		$price = $this->feedPrice($product);
		if ($price !== null) {
			$item['price'] = number_format($price['amount'], 2, '.', '').' '.$price['currency'];
		}

		if ($country !== '') {
			$item['store_country'] = $country;
			$item['target_countries'] = array($country);
		}

		foreach (array('gtin' => 'gtin', 'mpn' => 'mpn') as $from => $to) {
			if (isset($product['identifiers'][$from])) {
				$item[$to] = (string) $product['identifiers'][$from];
			}
		}

		if (!empty($product['isConfigurable'])) {
			$item['product_details'] = 'Made to order and configurable: the price shown is the starting configuration. An agent configures it with the store\'s MCP tools before checkout.';
		}

		return $item;
	}

	protected function acpProduct(array $product) {

		$variant = array('id' => 'product-'.(int) $product['id'], 'title' => (string) $product['title']);

		$price = $this->feedPrice($product);
		if ($price !== null) {
			$variant['price'] = array('amount' => ConfigboxAgentCommerceAcp::minor($price['amount']), 'currency' => strtolower($price['currency']));
		}

		$variant['availability'] = array('available' => true, 'status' => 'in_stock');

		$out = array(
			'id'       => 'product-'.(int) $product['id'],
			'title'    => (string) $product['title'],
			'variants' => array($variant),
		);

		if (!empty($product['description'])) {
			$out['description'] = array('plain' => (string) $product['description']);
		}
		if (!empty($product['url'])) {
			$out['url'] = (string) $product['url'];
		}
		if (!empty($product['imageUrl'])) {
			$out['media'] = array(array('type' => 'image', 'url' => (string) $product['imageUrl']));
		}

		return $out;
	}

	protected function feedPrice(array $product) {

		if (($product['priceStatus'] ?? '') !== ConfigboxStorefrontCatalogHelper::PRICE_SHOWN) {
			return null;
		}

		$money = isset($product['fromPrice']) ? $product['fromPrice'] : (isset($product['basePrice']) ? $product['basePrice'] : null);

		if (!$money) {
			return null;
		}

		$amount = ConfigboxPrices::showNetPrices() ? $money['net'] : $money['gross'];

		return ($amount === null) ? null : array('amount' => (float) $amount, 'currency' => (string) $money['currency']);
	}

	// ---------------------------------------------------------------------------------------------
	// Idempotency (ACP §6; UCP: the same, with 409 on a conflict)
	// ---------------------------------------------------------------------------------------------

	/**
	 * Runs a write once per Idempotency-Key: a repeat with the same body gets the first answer again
	 * (Idempotent-Replayed: true), a repeat with another body is refused. A 5xx is not kept.
	 *
	 * @param string   $method
	 * @param callable $work function(array $body): [status, body]
	 */
	protected function idempotent($method, $work) {

		$raw = $this->getRawBody();
		$body = ($raw === '') ? array() : json_decode($raw, true);

		if (!is_array($body)) {
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'invalid', 'The request body is not a JSON object.');
		}

		$key = $this->header('Idempotency-Key');

		if ($key === '' || strlen($key) > 255) {
			$this->respond(400, $this->errorBody(new ConfigboxAgentCommerceError(400, 'invalid_request', 'idempotency_key_required', 'Send an Idempotency-Key header (1 to 255 characters) with every write.')));
		}

		$this->echoHeaders['Idempotency-Key'] = $key;

		$connection = (string) ConfigboxStorefrontMcpHelper::getConnectionKey();
		$scope = hash('sha256', $this->protocol.'|'.$connection.'|'.(int) ConfigboxStorefrontMcpHelper::getUserId().'|'.$method.'|'.$this->getPath().'|'.$key);
		$fingerprint = hash('sha256', ConfigboxAgentCommerceKeys::canonicalJson($body));

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `result` FROM `#__cbx_idempotency_keys` WHERE `scope_key` = ?", array($scope));
		$stored = $db->loadResult();

		if ($stored) {

			$data = json_decode((string) $stored, true);

			if (!empty($data['inflight'])) {
				KenedoPlatform::p()->setResponseHeader('Retry-After', '2');
				$this->respond(409, $this->errorBody(new ConfigboxAgentCommerceError(409, 'invalid_request', 'idempotency_in_flight', 'A request with this Idempotency-Key is still being processed.')));
			}

			if (!isset($data['fingerprint']) || $data['fingerprint'] !== $fingerprint) {
				$status = ($this->protocol === ConfigboxAgentCommerce::PROTOCOL_ACP) ? 422 : 409;
				$this->respond($status, $this->errorBody(new ConfigboxAgentCommerceError($status, 'invalid_request', 'idempotency_conflict', 'This Idempotency-Key was used with another request body.')));
			}

			$this->echoHeaders['Idempotent-Replayed'] = 'true';
			$this->respond((int) $data['status'], $data['body']);
		}

		$db->setPreparedQuery("INSERT IGNORE INTO `#__cbx_idempotency_keys` (`scope_key`, `operation`, `result`, `created_at`) VALUES (?, ?, ?, ?)",
			array($scope, $this->protocol.':checkout', json_encode(array('inflight' => 1, 'fingerprint' => $fingerprint)), KenedoTimeHelper::getFormattedOnly('now', 'datetime')));
		$db->query();

		if ((int) $db->getAffectedRows() === 0) {
			KenedoPlatform::p()->setResponseHeader('Retry-After', '2');
			$this->respond(409, $this->errorBody(new ConfigboxAgentCommerceError(409, 'invalid_request', 'idempotency_in_flight', 'A request with this Idempotency-Key is still being processed.')));
		}

		try {
			list($status, $answer) = call_user_func($work, $body);
		}
		catch (ConfigboxAgentCommerceError $e) {
			if ($e->status >= 500) {
				$this->forgetKey($scope);
			}
			else {
				$this->keep($scope, $fingerprint, $e->status, $this->errorBody($e));
			}
			throw $e;
		}
		catch (Throwable $e) {
			$this->forgetKey($scope);
			throw $e;
		}

		$this->keep($scope, $fingerprint, $status, $answer);
		$this->respond($status, $answer);
	}

	protected function keep($scope, $fingerprint, $status, $answer) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_idempotency_keys` SET `result` = ? WHERE `scope_key` = ?",
			array(json_encode(array('fingerprint' => $fingerprint, 'status' => (int) $status, 'body' => $answer), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $scope));
		$db->query();
	}

	protected function forgetKey($scope) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("DELETE FROM `#__cbx_idempotency_keys` WHERE `scope_key` = ?", array($scope));
		$db->query();
	}

	// ---------------------------------------------------------------------------------------------
	// Answers
	// ---------------------------------------------------------------------------------------------

	protected function assertVerb($method, array $allowed) {
		if (!in_array($method, $allowed, true)) {
			KenedoPlatform::p()->setResponseHeader('Allow', implode(', ', $allowed));
			throw new ConfigboxAgentCommerceError(405, 'invalid_request', 'method_not_allowed', $method.' is not allowed here.');
		}
	}

	protected function errorBody(ConfigboxAgentCommerceError $e) {

		if ($this->protocol === ConfigboxAgentCommerce::PROTOCOL_UCP) {
			$out = array('code' => $e->code, 'content' => $e->getMessage());
		}
		else {
			$out = array('type' => $e->type, 'code' => $e->code, 'message' => $e->getMessage());
			if ($e->param !== '') {
				$out['param'] = $e->param;
			}
		}

		return $out;
	}

	protected function respondError(ConfigboxAgentCommerceError $e) {
		$this->respond($e->status, $this->errorBody($e));
	}

	/**
	 * Writes the JSON answer and ends the request.
	 *
	 * @param int   $status
	 * @param mixed $body
	 * @throws ConfigboxApiResponseSent
	 */
	protected function respond($status, $body) {

		KenedoPlatform::p()->setResponseStatus((int) $status);
		KenedoPlatform::p()->setDocumentMimeType('application/json');

		foreach ($this->echoHeaders as $name => $value) {
			KenedoPlatform::p()->setResponseHeader($name, $value);
		}

		echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		throw new ConfigboxApiResponseSent();
	}

	protected function header($name) {
		return KRequest::getHeader($name);
	}

}
