<?php

namespace Rovexo\CbxCore\Payment\Controllers;

use ConfigboxJsonResponse;
use ConfigboxPaymentContext;
use ConfigboxPaymentEvents;
use ConfigboxPaymentProviderDemopay;
use ConfigboxPaymentRegistry;
use ConfigboxPaymentService;
use ConfigboxPaymentState;
use ConfigboxPaymentUrls;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Payment\Controllers\PaymentGatewayController as ConfigboxControllerPaymentgateway;

use function array_change_key_case;
use function file_get_contents;
use function function_exists;
use function header;
use function http_response_code;
use function is_array;
use function json_decode;
use function number_format;
use function ob_end_clean;
use function ob_get_level;

/**
 * The payments subsystem's HTTP surface: where browsers come back and where PSPs call in.
 *
 * A NEW controller on purpose — controllers/payments.php is the LEGACY connector capture path and
 * old bridges keep posting there; the two must not share a task namespace. Nothing here decides
 * money state: returns are verified with the provider, webhooks by signature, and both funnel
 * through ConfigboxPaymentService::applyOutcome(), the one choke point.
 *
 * @see docs/technical/com_configbox_payments.md §5
 */
#[LegacyName('ConfigboxControllerPaymentgateway')]
class PaymentGatewayController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'paymentgateway';

	protected function getDefaultModel() { return NULL; }
	protected function getDefaultView() { return NULL; }
	protected function getDefaultViewList() { return NULL; }
	protected function getDefaultViewForm() { return NULL; }

	/**
	 * The browser lands here after a redirect/onsite flow. Gate: the nonce minted at payment
	 * creation. Then the PROVIDER is asked what actually happened — the query string is data
	 * about which payment to check, never evidence of its outcome.
	 */
	function handleReturn() {

		$paymentId = KRequest::getInt('payment_id', 0);
		$nonce = KRequest::getString('nonce', '');

		try {
			$payment = ConfigboxPaymentService::getPayment($paymentId);

			if (ConfigboxPaymentService::returnNonceMatches($payment, $nonce) == false) {
				ConfigboxPaymentEvents::append($payment->id, $payment->order_id, 'return', 'error', '', '',
					'Return refused: nonce mismatch');
				$this->redirectToResult($payment->order_id);
				return;
			}

			$provider = ConfigboxPaymentRegistry::getProvider($payment->provider);
			$settings = ConfigboxPaymentRegistry::getSettingsForProvider($payment->provider);
			$ctx = ConfigboxPaymentContext::forOrder($payment->order_id, $settings);
			$ctx->paymentId = (int) $payment->id;

			$outcome = $provider->verifyReturn($ctx, KRequest::getAll('REQUEST'));
			ConfigboxPaymentService::applyOutcome($payment->id, $outcome, 'return');

			$this->redirectToResult($payment->order_id);
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->redirectToResult(0);
		}

	}

	/** The customer bailed at the PSP. The payment cancels; the order stays awaiting payment. */
	function handleCancel() {

		$paymentId = KRequest::getInt('payment_id', 0);
		$nonce = KRequest::getString('nonce', '');

		try {
			$payment = ConfigboxPaymentService::getPayment($paymentId);
			if (ConfigboxPaymentService::returnNonceMatches($payment, $nonce)) {
				ConfigboxPaymentService::transition($payment->id, ConfigboxPaymentState::CANCELED, 'return',
					'Customer canceled at the provider');
			}
			$this->redirectToResult($payment->order_id);
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->redirectToResult(0);
		}

	}

	/**
	 * The shared webhook endpoint. Unauthenticated route by design — authenticity is the PROVIDER'S
	 * signature verification. A refusal answers 400 (a real PSP retries; a prober learns nothing);
	 * a verified event about a payment we do not hold answers 200, because 4xx would put the PSP
	 * into permanent redelivery over something that is not its mistake.
	 */
	function webhook() {

		$providerKey = KRequest::getString('provider_key', '');
		$rawBody = file_get_contents('php://input');
		$headers = array_change_key_case(function_exists('getallheaders') ? (array) getallheaders() : array(), CASE_LOWER);

		try {
			$provider = ConfigboxPaymentRegistry::getProvider($providerKey);
			$settings = ConfigboxPaymentRegistry::getSettingsForProvider($providerKey);
			$result = $provider->handleWebhook($rawBody, $headers, $settings);
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->ack('', 500);
			return;
		}

		if ($result->status === 'refused') {
			ConfigboxPaymentEvents::append(null, null, 'webhook', 'error', '', '',
				'Webhook REFUSED for provider "'.$providerKey.'": '.$result->message, $result->logPayload);
			$this->ack('', 400);
			return;
		}

		if ($result->status === 'ignored') {
			$this->ack($result->ackBody, 200);
			return;
		}

		// Either reference resolves: interactive payments carry the PSP's object id in provider_ref,
		// voucher/transfer payments (F5/F6) may only ever be known by their transfer_reference —
		// a webhook or statement import names whichever it has. A provider that resolved the
		// payment itself (an invoice-keyed PSP whose events never carry the reference we stored -
		// Authorize.net mints its transaction id only when the customer pays) sets paymentId
		// directly; the provider check below keeps a mis-resolved id from crossing providers.
		$db = KenedoPlatform::getDb();
		if ((int) $result->paymentId > 0) {
			$db->setPreparedQuery(
				"SELECT `id` FROM `#__cbx_classic_payments` WHERE `id` = :id AND `provider` = :prov",
				array('id' => (int) $result->paymentId, 'prov' => $providerKey));
		}
		else {
			$db->setPreparedQuery(
				"SELECT `id` FROM `#__cbx_classic_payments`
				 WHERE `provider` = :prov AND (`provider_ref` = :ref OR (`transfer_reference` <> '' AND `transfer_reference` = :ref2))
				 ORDER BY `id` DESC LIMIT 1",
				array('prov' => $providerKey, 'ref' => $result->providerRef, 'ref2' => $result->providerRef));
		}
		$paymentId = (int) $db->loadResult();

		if ($paymentId == 0) {
			ConfigboxPaymentEvents::append(null, null, 'webhook', 'error', '', '',
				'Verified webhook for "'.$providerKey.'" names unknown reference "'.$result->providerRef.'"', $result->logPayload);
			$this->ack($result->ackBody, 200);
			return;
		}

		ConfigboxPaymentService::applyOutcome($paymentId, $result->outcome, 'webhook', $result->dedupKey);
		$this->ack($result->ackBody, 200);

	}

	/**
	 * DemoPay's "hosted page" — the fake PSP's own site, served locally. Deliberately session-free
	 * and nonce-free, like a real PSP page: the trust boundary is the RETURN, not this page.
	 */
	function demopayHostedPage() {

		$paymentId = KRequest::getInt('payment_id', 0);

		try {
			$payment = ConfigboxPaymentService::getPayment($paymentId);
			if ($payment->provider !== 'demopay' || $payment->state !== ConfigboxPaymentState::PENDING) {
				throw new Exception('DemoPay hosted page: payment not payable.');
			}
		}
		catch (Exception $e) {
			KLog::logException($e);
			KenedoPlatform::p()->setResponseStatus(404);
			echo 'Unknown payment.';
			return;
		}

		$submitUrl = ConfigboxPaymentUrls::absolute(
			'index.php?option=com_configbox&controller=paymentgateway&task=demopaySubmitCard');
		$amount = number_format(ConfigboxPaymentUrls::toMajor($payment->amount_minor, $payment->currency), 2);

		// A standalone page on purpose — no Joomla template, like leaving the shop for the PSP.
		http_response_code(200);
		header('Content-Type: text/html; charset=utf-8');
		echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>DemoPay</title>'
			.'<meta name="robots" content="noindex"><style>body{font-family:system-ui;background:#f4f6f8;display:flex;justify-content:center;padding-top:8vh}'
			.'.demopay-card{background:#fff;border-radius:10px;box-shadow:0 2px 14px rgba(0,0,0,.08);padding:32px;width:360px}'
			.'input,button{width:100%;padding:10px;margin-top:8px;box-sizing:border-box}</style></head><body>'
			.'<form class="demopay-card" method="post" action="'.hsc($submitUrl).'">'
			.'<h1>DemoPay</h1><p class="demopay-amount">'.hsc($payment->currency.' '.$amount).'</p>'
			.'<input type="hidden" name="payment_id" value="'.(int) $payment->id.'">'
			.'<input name="card_number" placeholder="Card number" autocomplete="off" required>'
			.'<input name="card_expiry" placeholder="MM / YY" autocomplete="off">'
			.'<input name="card_cvc" placeholder="CVC" autocomplete="off">'
			.'<button type="submit" class="demopay-pay">Pay now</button>'
			.'<a class="demopay-cancel" href="'.hsc(ConfigboxPaymentService::returnUrlFor($payment, true)).'">Cancel</a>'
			.'</form></body></html>';
		$this->finishResponse();

	}

	/** The fake PSP's charge endpoint: record the decision server-side, bounce back to the shop. */
	function demopaySubmitCard() {

		$paymentId = KRequest::getInt('payment_id', 0);
		$card = KRequest::getString('card_number', '');

		try {
			$payment = ConfigboxPaymentService::getPayment($paymentId);
			ConfigboxPaymentProviderDemopay::decide($paymentId, $card);
			$this->setRedirect(ConfigboxPaymentService::returnUrlFor($payment));
			$this->redirect();
		}
		catch (Exception $e) {
			KLog::logException($e);
			KenedoPlatform::p()->setResponseStatus(404);
			echo 'Unknown payment.';
		}

	}

	/**
	 * The POST bridge (docs §10): a PSP whose hosted page takes its one-time token by form POST
	 * (Accept Hosted and friends) gets the customer here first — a minimal page whose only content
	 * is a self-submitting form aimed at the PSP. Session-gated exactly like status(): only the
	 * session that owns the order may render its bridge, so a guessed payment id gets nothing.
	 */
	function bridge() {

		$orderId = KRequest::getInt('order_id', 0);
		$sessionOrderId = (int) KenedoModel::getModel('ConfigboxModelOrderrecord')->getId();
		if ($orderId === 0 || $orderId !== $sessionOrderId) {
			KenedoPlatform::p()->redirect(ConfigboxPaymentUrls::absolute('index.php?option=com_configbox&view=cart'));
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery(
			"SELECT `meta` FROM `#__cbx_classic_payments` WHERE `order_id` = :id ORDER BY `id` DESC LIMIT 1",
			array('id' => $orderId));
		$meta = json_decode((string) $db->loadResult(), true);

		if (empty($meta['bridge']['action']) || !is_array($meta['bridge']['fields'])) {
			// No bridge on the latest payment (stale link, or the payment moved on) - the result
			// page knows the real state and says so.
			KenedoPlatform::p()->redirect(ConfigboxPaymentUrls::resultUrl($orderId));
			return;
		}

		$fieldsHtml = '';
		foreach ($meta['bridge']['fields'] as $name => $value) {
			$fieldsHtml .= '<input type="hidden" name="'.hsc($name).'" value="'.hsc($value).'">'."\n";
		}

		// A bare page on purpose: its lifetime is one JS tick (noscript gets a button). No site
		// chrome, nothing to interact with - visually it is part of the hand-off to the PSP.
		header('Content-Type: text/html; charset=utf-8');
		echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>'.hsc(KText::_('PAYMENTS_BRIDGE_TITLE')).'</title></head><body>'
			.'<p style="font-family:sans-serif">'.hsc(KText::_('PAYMENTS_BRIDGE_TITLE')).'</p>'
			.'<form id="cbx-psp-bridge" method="post" action="'.hsc($meta['bridge']['action']).'">'."\n"
			.$fieldsHtml
			.'<noscript><button type="submit">'.hsc(KText::_('PAYMENTS_BRIDGE_CONTINUE')).'</button></noscript>'
			.'</form>'
			.'<script>document.getElementById("cbx-psp-bridge").submit();</script>'
			.'</body></html>';
		$this->finishResponse();

	}

	/**
	 * The pending page's polling endpoint (docs §15): what state is the order's latest payment in,
	 * and where does that outcome live? Session-gated like the result page; answers plain JSON.
	 */
	function status() {

		$orderId = KRequest::getInt('order_id', 0);

		try {
			// Session ownership, not the placeOrder permission: that vocabulary predates the
			// payments-era statuses (15/9 are not in its allow list), and a read-only poll about
			// the session's OWN order needs no write permission anyway.
			$sessionOrderId = (int) KenedoModel::getModel('ConfigboxModelOrderrecord')->getId();
			if ($orderId === 0 || $orderId !== $sessionOrderId) {
				$this->sendJsonResponse(ConfigboxJsonResponse::makeOne()->setSuccess(false));
				return;
			}

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery(
				"SELECT `state` FROM `#__cbx_classic_payments` WHERE `order_id` = :id ORDER BY `id` DESC LIMIT 1",
				array('id' => $orderId));
			$state = (string) $db->loadResult();
			$outcome = ConfigboxPaymentUrls::outcomeForState($state);

			$this->sendJsonResponse(ConfigboxJsonResponse::makeOne()->setSuccess(true)
				->setCustomData('state', $state)
				->setCustomData('outcome', $outcome)
				->setCustomData('url', ConfigboxPaymentUrls::resultUrl($orderId, $outcome)));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->sendJsonResponse(ConfigboxJsonResponse::makeOne()->setSuccess(false));
		}

	}

	/**
	 * Result rendering belongs to the paymentresult view; browsers get redirected to it — onto the
	 * outcome URL the payment's REAL state dictates, so the analytics funnel reads true (docs §15).
	 */
	protected function redirectToResult($orderId) {

		$outcome = '';
		if ($orderId) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery(
				"SELECT `state` FROM `#__cbx_classic_payments` WHERE `order_id` = :id ORDER BY `id` DESC LIMIT 1",
				array('id' => (int) $orderId));
			$state = (string) $db->loadResult();
			if ($state !== '') {
				$outcome = ConfigboxPaymentUrls::outcomeForState($state);
			}
		}

		$this->setRedirect(ConfigboxPaymentUrls::resultUrl($orderId, $outcome));
		$this->redirect();
	}

	/**
	 * Answer a machine (a PSP's webhook delivery) and END the request.
	 *
	 * The hard stop is the point: returning hands the buffered output to the host platform's
	 * document pipeline, which renders a page and stamps ITS OWN 200 over whatever status was set —
	 * measured on both the index.php and /cbx-api routes. A webhook's status code is contract
	 * (400 = signature refused, retry; 200 = delivered, stop), so the pipeline must never run.
	 * The legacy IPN endpoints never noticed because they never used status codes at all.
	 */
	protected function ack($body, $httpCode) {
		while (ob_get_level() > 0) {
			ob_end_clean();
		}
		http_response_code($httpCode);
		header('Content-Type: text/plain; charset=utf-8');
		echo $body;
		// Through the platform, so that a kernel can catch the end; on Joomla, WordPress and Magento it ends the process here
		$this->finishResponse();
	}

}
