<?php

namespace Rovexo\CbxCore\Api\Controllers;

use ConfigboxCheckoutIssues;
use ConfigboxLicense;
use ConfigboxOauthHelper;
use ConfigboxPrices;
use ConfigboxPunchoutHelper;
use ConfigboxPunchoutOrderHelper;
use ConfigboxRateLimitHelper;
use ConfigboxSystemVars;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Api\Controllers\PunchOutController as ConfigboxControllerPunchout;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_change_key_case;
use function base64_decode;
use function count;
use function explode;
use function file_get_contents;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function ltrim;
use function method_exists;
use function number_format;
use function parse_str;
use function preg_match;
use function rtrim;
use function stripos;
use function strpos;
use function strtolower;
use function strtoupper;
use function substr;
use function trim;

/**
 * The PunchOut endpoints: a purchasing system sends its user into the shop and takes the cart back,
 * and later sends the purchase order for it.
 *
 *   /cbx-api/punchout/oci        OCI entry: the browser arrives with USERNAME, PASSWORD and HOOK_URL
 *                                (FUNCTION=DETAIL / DETAILADD with PRODUCTID reopen a line), or with
 *                                the SessionId of a secure OCI handshake
 *   /cbx-api/punchout/secureOci  secure OCI, server to server: FUNCTION=INITIALIZE opens a session and
 *                                answers SessionId and SessionTransmissionId; FUNCTION=RETRIEVEOCI
 *                                hands the transferred cart over once
 *   /cbx-api/punchout/cxml       cXML, server to server: PunchOutSetupRequest (create, edit, inspect)
 *                                is answered with the start page; OrderRequest becomes an order
 *                                (ConfigboxPunchoutOrderHelper); ProfileRequest says what is supported
 *   /cbx-api/punchout/order      the same cXML entry, under the name buyer systems give the order URL
 *   /cbx-api/punchout/start      where a start page leads: starts the session in the browser
 *   /cbx-api/punchout/returnCart sends the cart back (the cart page's button leads here)
 *
 * The entries authenticate themselves with the account's credentials (or the store's supplier
 * network), so the controller is open like the OAuth one.
 *
 * @see ConfigboxPunchoutHelper
 * @see ConfigboxPunchoutOrderHelper
 */
#[LegacyName('ConfigboxControllerPunchout')]
class PunchOutController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'punchout';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * PunchOut is entered by the buyer's procurement system with its shared secret or signed cXML;
	 * nothing here runs on the session of a signed-in visitor. Not guarded here.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'start' => KenedoController::GUARD_NONE,
		);
	}

	protected function getDefaultModel() { return null; }
	protected function getDefaultView() { return null; }
	protected function getDefaultViewList() { return null; }
	protected function getDefaultViewForm() { return null; }

	/**
	 * @param string $task
	 * @return bool
	 */
	public function isAuthorized($task = '') {
		return true;
	}

	/**
	 * One request field by any of its spellings. OCI names are upper case by convention, but systems
	 * differ, and `~TARGET` reaches PHP with its tilde.
	 *
	 * @param string[] $names
	 * @return string
	 */
	protected function field(array $names) {

		$request = array_change_key_case(KRequest::getAll('POST') + KRequest::getAll('GET'), CASE_LOWER);

		foreach ($names as $name) {
			$key = strtolower($name);
			if (isset($request[$key]) && is_string($request[$key]) && $request[$key] !== '') {
				return $request[$key];
			}
		}

		return '';
	}

	/**
	 * @return bool Whether the setup may go on. Sends the refusal itself.
	 */
	protected function withinLimit() {

		$limit = ConfigboxRateLimitHelper::hit('punchout_setup');

		if ($limit['allowed']) {
			return true;
		}

		KenedoPlatform::p()->setResponseHeader('Retry-After', (string) $limit['retryAfter']);

		return false;
	}

	/**
	 * OCI entry (browser). Plain OCI brings the credentials; a secure OCI launch brings only the
	 * SessionId its handshake answered. FUNCTION=DETAIL shows a line the buyer's system holds
	 * (inspect), DETAILADD lets the visitor change it and send it back (edit).
	 */
	public function oci() {

		// Purchasing systems are the `ai` add-on (spec §6.2): without it the protocol's "not available".
		if (!ConfigboxLicense::has(ConfigboxLicense::ADDON_AI)) {
			$this->renderMessage(403, KText::_('PUNCHOUT_NOT_AVAILABLE', 'PunchOut is not available at this shop at the moment.'));
			return;
		}

		if (!$this->withinLimit()) {
			$this->renderMessage(429, KText::_('PUNCHOUT_TOO_MANY', 'Too many attempts. Please try again in a minute.'));
			return;
		}

		$sessionId = $this->field(array('SessionId', 'SESSIONID'));

		if ($sessionId !== '') {
			$this->startAndLand($sessionId);
			return;
		}

		$account = ConfigboxPunchoutHelper::authenticate(ConfigboxPunchoutHelper::PROTOCOL_OCI, $this->field(array('USERNAME', 'username')), $this->field(array('PASSWORD', 'password')));

		if (!$account) {
			$this->renderMessage(401, KText::_('PUNCHOUT_LOGIN_FAILED', 'The purchasing system\'s access details were not accepted. Please contact the store.'));
			return;
		}

		$options = $this->ociOptions();

		try {
			$token = ConfigboxPunchoutHelper::openSession($account, $this->field(array('HOOK_URL')), $this->field(array('~TARGET', 'TARGET')), '', $options);
			ConfigboxPunchoutHelper::startSession($token);
		}
		catch (Exception $e) {
			$this->renderMessage(400, $e->getMessage());
			return;
		}

		KenedoPlatform::p()->redirect($this->getLandingUrl(), 303);
	}

	/**
	 * What an OCI call asks beyond the credentials: the function (a plain search, or reopening a line
	 * by its PRODUCTID), the character set the cart is to come back in, the OCI version.
	 *
	 * @return array openSession() options
	 */
	protected function ociOptions() {

		$function = strtoupper($this->field(array('FUNCTION')));
		$productId = $this->field(array('PRODUCTID', 'PRODUCT_ID'));

		$options = array(
			'operation'  => 'create',
			'ociCharset' => $this->field(array('http_content_charset', 'HTTP_CONTENT_CHARSET')),
			'ociVersion' => $this->field(array('OCI_VERSION')),
		);

		if ($productId !== '' && ($function === 'DETAIL' || $function === 'DETAILADD')) {
			$options['operation'] = ($function === 'DETAIL') ? 'inspect' : 'edit';
			$options['auxIds'] = array($productId);
		}

		return $options;
	}

	/**
	 * Secure OCI (server to server, POST). FUNCTION=INITIALIZE: the credentials and HOOK_URL travel in
	 * this back-end call only; the answer names the SessionId the browser is launched with and the
	 * SessionTransmissionId the cart is fetched with. FUNCTION=RETRIEVEOCI: the cart, once, as
	 * OCIField / OCIValue pairs.
	 */
	public function secureOci() {

		KenedoPlatform::p()->setDocumentMimeType('text/xml');
		KenedoPlatform::p()->setResponseHeader('Cache-Control', 'no-store');

		if (!$this->withinLimit()) {
			KenedoPlatform::p()->setResponseStatus(429);
			echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<ocisecurity><Error>Too many requests.</Error></ocisecurity>';
			return;
		}

		if (strtoupper((string) (isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '')) !== 'POST') {
			KenedoPlatform::p()->setResponseStatus(405);
			echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<ocisecurity><Error>Secure OCI is a POST from the buyer\'s server.</Error></ocisecurity>';
			return;
		}

		$account = ConfigboxPunchoutHelper::authenticate(ConfigboxPunchoutHelper::PROTOCOL_OCI, $this->field(array('USERNAME', 'username')), $this->field(array('PASSWORD', 'password')));

		if (!$account) {
			KenedoPlatform::p()->setResponseStatus(401);
			echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<ocisecurity><Error>The access details were not accepted.</Error></ocisecurity>';
			return;
		}

		$function = strtoupper($this->field(array('FUNCTION')));

		if ($function === 'RETRIEVEOCI') {

			$session = ConfigboxPunchoutHelper::takeSecureCart($account, $this->field(array('SessionTransmissionId', 'SESSIONTRANSMISSIONID')));

			if (!$session) {
				KenedoPlatform::p()->setResponseStatus(404);
				echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<ocisecurity><Error>There is no transferred cart for this transmission id, or it was fetched already.</Error></ocisecurity>';
				return;
			}

			$fields = json_decode((string) $session->cart_payload, true);
			echo ConfigboxPunchoutHelper::toSecureOciCart(is_array($fields) ? $fields : array());
			return;
		}

		if ($function !== 'INITIALIZE') {
			KenedoPlatform::p()->setResponseStatus(400);
			echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<ocisecurity><Error>FUNCTION is INITIALIZE or RETRIEVEOCI.</Error></ocisecurity>';
			return;
		}

		$options = $this->ociOptions();
		$options['secure'] = true;

		try {
			$token = ConfigboxPunchoutHelper::openSession($account, $this->field(array('HOOK_URL')), $this->field(array('~TARGET', 'TARGET')), '', $options);
		}
		catch (Exception $e) {
			KenedoPlatform::p()->setResponseStatus(400);
			echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<ocisecurity><Error>'.ConfigboxPunchoutHelper::x($e->getMessage()).'</Error></ocisecurity>';
			return;
		}

		$startUrl = rtrim(ConfigboxOauthHelper::getIssuer(), '/').'/cbx-api/punchout/oci?SessionId='.$token;

		echo ConfigboxPunchoutHelper::toSecureOciInitialize($token, $options['transmissionId'], $startUrl);
	}

	/** cXML (server to server): PunchOutSetupRequest, OrderRequest and ProfileRequest. */
	public function cxml() {

		KenedoPlatform::p()->setDocumentMimeType('text/xml');

		// Purchasing systems are the `ai` add-on (spec §6.2): setup requests and purchase orders are
		// answered with cXML status 403 - a buyer's system retries and alerts its own side - and the
		// store hears of a refused purchase order by e-mail (once a day at most).
		if (!ConfigboxLicense::has(ConfigboxLicense::ADDON_AI)) {
			$body = (string) file_get_contents('php://input');
			if (stripos($body, 'OrderRequest') !== false) {
				ConfigboxPunchoutHelper::notifyStoreOfRefusedOrder();
			}
			KenedoPlatform::p()->setResponseStatus(403);
			echo ConfigboxPunchoutHelper::cxmlResponse(403, 'Forbidden', 'PunchOut and purchase orders are not available at this shop at the moment.');
			return;
		}

		if (!$this->withinLimit()) {
			KenedoPlatform::p()->setResponseStatus(429);
			echo ConfigboxPunchoutHelper::cxmlResponse(429, 'Too Many Requests', 'Too many requests. Try again later.');
			return;
		}

		$raw = (string) file_get_contents('php://input');

		// A buyer's system may post the document form-encoded (cxml-urlencoded), as some do.
		if (trim($raw) !== '' && stripos(ltrim($raw), '<') !== 0) {
			$form = array();
			parse_str($raw, $form);
			foreach (array('cxml-urlencoded', 'cXML-urlencoded', 'cxml-base64') as $key) {
				if (!empty($form[$key]) && is_string($form[$key])) {
					$raw = ($key === 'cxml-base64') ? (string) base64_decode($form[$key]) : $form[$key];
					break;
				}
			}
		}

		try {
			$doc = ConfigboxPunchoutHelper::loadCxml($raw);
		}
		catch (Exception $e) {
			KenedoPlatform::p()->setResponseStatus(400);
			echo ConfigboxPunchoutHelper::cxmlResponse(400, 'Bad Request', $e->getMessage());
			return;
		}

		// cXML reports what happened in the document; the HTTP exchange itself worked.
		KenedoPlatform::p()->setResponseStatus(200);

		$type = ConfigboxPunchoutHelper::getCxmlRequestType($doc);
		$header = ConfigboxPunchoutHelper::parseCxmlHeader($doc);
		$account = ConfigboxPunchoutHelper::authenticateCxml($header);

		if (!$account) {
			echo ConfigboxPunchoutHelper::cxmlResponse(401, 'Unauthorized', 'The sender\'s identity or shared secret was not accepted.');
			return;
		}

		if ($type === 'ProfileRequest') {
			echo ConfigboxPunchoutOrderHelper::profileResponse();
			return;
		}

		if ($type === 'OrderRequest') {
			echo ConfigboxPunchoutOrderHelper::receive($account, $doc, $raw);
			return;
		}

		if ($type !== 'PunchOutSetupRequest') {
			echo ConfigboxPunchoutHelper::cxmlResponse(450, 'Not Implemented', 'This shop answers PunchOutSetupRequest, OrderRequest and ProfileRequest.');
			return;
		}

		try {
			$setup = ConfigboxPunchoutHelper::parseCxmlSetup($doc);
			$options = array('operation' => $setup['operation'], 'auxIds' => $setup['auxIds']);
			$token = ConfigboxPunchoutHelper::openSession($account, $setup['returnUrl'], '', $setup['buyerCookie'], $options);
		}
		catch (Exception $e) {
			echo ConfigboxPunchoutHelper::cxmlResponse(400, 'Bad Request', $e->getMessage());
			return;
		}

		$startUrl = rtrim(ConfigboxOauthHelper::getIssuer(), '/').'/cbx-api/punchout/start?token='.$token;

		echo ConfigboxPunchoutHelper::cxmlResponse(200, 'OK', '', $startUrl);
	}

	/** The cXML entry under the name a buyer's system gives the order address. */
	public function order() {
		$this->cxml();
	}

	/** Where a cXML StartPage URL leads (browser). */
	public function start() {
		$this->startAndLand(KRequest::getString('token', ''));
	}

	/**
	 * @param string $token
	 * @return void
	 */
	protected function startAndLand($token) {

		try {
			$session = ConfigboxPunchoutHelper::startSession($token);
		}
		catch (Exception $e) {
			$this->renderMessage(400, $e->getMessage());
			return;
		}

		// An edit or inspect opens on the cart with the reopened lines.
		$landing = $this->getLandingUrl();

		if (isset($session->operation) && $session->operation !== 'create') {
			$landing = $this->getCartUrl();
		}

		KenedoPlatform::p()->redirect($landing, 303);
	}

	/** Sends the cart back to the purchasing system: a form that posts itself (browser). */
	public function returnCart() {

		$session = ConfigboxPunchoutHelper::getActiveSession();

		if (!$session) {
			$this->renderMessage(400, KText::_('PUNCHOUT_NO_SESSION', 'This browser is not connected to a purchasing system any more. Please start again from there.'));
			return;
		}

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$hostCart = ConfigboxPunchoutHelper::getHostCart();
		$cartId = null;

		if ($hostCart) {
			// The buyer filled the host's cart: what it holds, at what the host charges for it.
			try {
				$fromHost = $hostCart->toConfigboxCart();
			}
			catch (Exception $e) {
				$this->renderMessage(400, $e->getMessage());
				return;
			}
			$cartId = (int) $fromHost['cartId'];
			ConfigboxPrices::setHostLines($fromHost['lines']);
		}

		$cartDetails = ($cartId === 0) ? null : $cartModel->getCartDetails($cartId);

		if (!$cartDetails || empty($cartDetails->positions)) {
			$this->renderMessage(400, KText::_('PUNCHOUT_EMPTY_CART', 'Your cart is empty, so there is nothing to transfer yet.'));
			return;
		}

		foreach ($cartDetails->positions as $position) {
			if (isset($position->isConfigurable, $position->finished) && $position->isConfigurable && !$position->finished) {
				$this->renderMessage(400, KText::_('PUNCHOUT_UNFINISHED', 'A product in your cart is not configured completely yet. Please finish it before you transfer the cart.'));
				return;
			}
		}

		$inspect = (isset($session->operation) && $session->operation === 'inspect');
		$operationAllowed = 'create';

		// The buyer orders in their own system, so this is the checkout: a date outside its limits by now is changed first
		$issues = $inspect ? array() : ConfigboxCheckoutIssues::getForCart((int) $cartDetails->id);

		if (count($issues) !== 0) {
			// Back to the cart, which names the product and leads to the question - as the checkout does
			KenedoPlatform::p()->sendSystemMessage(ConfigboxCheckoutIssues::getSentence($issues), 'error');
			KenedoPlatform::p()->redirect($this->getCartUrl(), 303);
			return;
		}

		try {

			$items = ConfigboxPunchoutHelper::buildItems($cartDetails);

			if ($inspect) {
				// Nothing changes on an inspection: the lines go back exactly as the buyer's system has them.
				$items = $this->asSent($session, $items);
				$operationAllowed = 'inspect';
			}
			elseif (ConfigboxPunchoutHelper::freezesRequisitions()) {
				ConfigboxPunchoutHelper::freezeRequisition($session, $cartDetails, $items);
				$operationAllowed = 'edit';
			}

		}
		catch (Exception $e) {
			$this->renderMessage(400, $e->getMessage());
			return;
		}

		$account = $this->getAccount((int) $session->account_id);

		if ($session->protocol === ConfigboxPunchoutHelper::PROTOCOL_CXML) {
			$fields = array('cxml-urlencoded' => ConfigboxPunchoutHelper::toCxmlOrderMessage($session, $items, $operationAllowed));
		}
		else {
			$fields = ConfigboxPunchoutHelper::toOciFields($items, $account ? (string) $account->oci_vendor_id : '');
		}

		// SECURE OCI: the cart does not travel through the browser. It is kept for the buyer's server,
		// which fetches it with the transmission id (FUNCTION=RETRIEVEOCI); the browser only tells the
		// buyer's system that the cart is ready.
		if (!empty($session->transmission_id_hash)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__cbx_punchout_session` SET `cart_payload` = ? WHERE `id` = ?", array(json_encode($fields), (int) $session->id));
			$db->query();
			$fields = array('~OkCode' => 'ADDI');
		}

		ConfigboxPunchoutHelper::closeSession($session);

		if ($hostCart) {
			$hostCart->close();
		}

		// The account is shared by everybody at the buying organisation; the next person on this
		// browser must not find the last one's session.
		KenedoPlatform::p()->logout();

		// OCI 5.0's http_content_charset: the browser encodes the posted fields in the set the buyer's
		// system asked for (accept-charset); the page itself stays UTF-8.
		$charset = ($session->protocol !== ConfigboxPunchoutHelper::PROTOCOL_CXML && preg_match('/^(iso-8859-1|iso-8859-15|windows-1252|utf-8)$/i', (string) $session->oci_charset)) ? strtoupper((string) $session->oci_charset) : 'UTF-8';

		$inputs = '';
		foreach ($fields as $name => $value) {
			$inputs .= '<input type="hidden" name="'.hsc($name).'" value="'.hsc($value).'">'."\n";
		}

		$this->renderPage(
			'<form id="punchout-return" class="punchout-return-form" method="post" action="'.hsc($session->return_url).'"'
			.($session->return_target !== '' ? ' target="'.hsc($session->return_target).'"' : '').' accept-charset="'.hsc($charset).'">'."\n"
			.$inputs
			.'<p>'.hsc(KText::_('PUNCHOUT_TRANSFERRING', 'Your cart is being transferred to your purchasing system ...')).'</p>'
			.'<noscript><button type="submit">'.hsc(KText::_('PUNCHOUT_TRANSFER_NOW', 'Transfer the cart')).'</button></noscript>'
			.'</form>'
			.'<script>document.getElementById("punchout-return").submit();</script>'
		);
	}

	/**
	 * An inspection's lines as the buyer's system holds them: their auxiliary ids, prices and
	 * quantities as sent, in the order they were named.
	 *
	 * @param object  $session
	 * @param array[] $items
	 * @return array[]
	 */
	protected function asSent($session, array $items) {

		$auxIds = explode(',', (string) $session->reopen_aux_ids);
		$lines = ConfigboxPunchoutHelper::getLinesByAuxId((int) $session->account_id, $auxIds);

		foreach ($items as $index => $item) {
			if (isset($auxIds[$index], $lines[$auxIds[$index]])) {
				$line = $lines[$auxIds[$index]];
				$items[$index]['auxId'] = (string) $line->aux_id;
				$items[$index]['unitPriceNet'] = number_format((float) $line->unit_price_net, 2, '.', '');
				$items[$index]['quantity'] = (int) $line->quantity;
				$items[$index]['partId'] = (string) $line->part_id;
			}
		}

		return $items;
	}

	/**
	 * @param int $accountId
	 * @return object|null
	 */
	protected function getAccount($accountId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_punchout_account` WHERE `id` = ".(int) $accountId);
		$account = $db->loadObject();
		return $account ? $account : null;
	}

	/**
	 * @return string The address of the cart the buyer fills: the host's where it keeps the cart, else ConfigBox's.
	 */
	protected function getCartUrl() {
		$hostCartUrl = (ConfigboxPunchoutHelper::getHostCart() && method_exists(KenedoPlatform::p(), 'getHostCartUrl')) ? (string) KenedoPlatform::p()->getHostCartUrl() : '';
		$route = ($hostCartUrl !== '') ? $hostCartUrl : KLink::getShareableRoute('index.php?option=com_configbox&view=cart');
		return preg_match('#^https?://#i', $route) ? $route : rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/'.ltrim($route, '/');
	}

	/**
	 * @return string Where a visitor lands after arriving: the store's own choice, else its front page.
	 */
	protected function getLandingUrl() {

		$configured = trim((string) ConfigboxSystemVars::getVar('punchout_landing_url'));

		if ($configured !== '' && (strpos($configured, '/') === 0 || preg_match('#^https?://#i', $configured))) {
			return $configured;
		}

		return KenedoPlatform::p()->getUrlBase();
	}

	/**
	 * @param int    $status
	 * @param string $message
	 * @return void
	 */
	protected function renderMessage($status, $message) {
		KenedoPlatform::p()->setResponseStatus((int) $status);
		$this->renderPage('<p class="punchout-message">'.hsc($message).'</p>');
	}

	/**
	 * A bare page: these screens are seen for a moment inside a purchasing system's frame.
	 *
	 * @param string $body
	 * @return void
	 */
	protected function renderPage($body) {

		KenedoPlatform::p()->setDocumentMimeType('text/html');
		KenedoPlatform::p()->setResponseHeader('Cache-Control', 'no-store');

		echo '<!DOCTYPE html><html lang="'.hsc(substr((string) KText::getLanguageTag(), 0, 2)).'"><head><meta charset="utf-8">'
			.'<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
			.'<title>'.hsc(KText::_('PUNCHOUT_TITLE', 'Purchasing system connection')).'</title>'
			.'<style>body{font:16px/1.5 system-ui,sans-serif;color:#1c2430;background:#f4f5f4;margin:0;padding:3rem 1.5rem;text-align:center}p{max-width:34rem;margin:0 auto 1rem}button{font:inherit;padding:.6rem 1.2rem}</style>'
			.'</head><body>'.$body.'</body></html>';
	}

}
