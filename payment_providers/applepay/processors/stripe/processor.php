<?php
defined('CB_VALID_ENTRY') or die();

// Stripe's class, a store's own version of it included
require_once(Commerce2PaymentProviderRegistry::getProviderFolder('stripe').'/provider.php');

/**
 * Apple Pay charged by Stripe. Stripe also stands in for the store at Apple (merchant validation).
 *
 *   - Apple's button is Stripe's Express Checkout Element with all other wallets off (configbox/payments/applepay).
 *   - The payment is a PaymentIntent for cards only. Confirming, asking for its state, taking it back, the return and the
 *     webhook are the Stripe provider's.
 *   - Apple Pay only shows on domains Stripe knows. The shop registers the domain the customer is on by itself, once per
 *     domain and key (registerDomain()).
 *
 * The intent carries metadata[provider]: with Stripe and Apple Pay on one Stripe account, each webhook address gets the
 * events of both and leaves the other's alone.
 *
 * Event: onCbxApplepayIntentRequest(&$params, $ctx), before the PaymentIntent is created.
 *
 * @see docs.stripe.com/elements/express-checkout-element, docs.stripe.com/payments/payment-methods/pmd-registration
 */
class Commerce2ApplepayProcessorStripe extends Commerce2ProviderStripe {

	/** The one event the store needs: there are no Checkout Sessions here */
	const WEBHOOK_EVENTS = array('payment_intent.succeeded');

	/** System variable: which domains are registered, as hash of key and domain => 1 */
	const DOMAINS_VAR = 'applepay_domains';

	public function getKey() {
		return 'applepay';
	}

	public function getTitle() {
		return 'Stripe';
	}

	public function getSettingKeys() {
		return array('secret_key', 'publishable_key', 'webhook_secret');
	}

	public function getMethodChoices() {
		return array();
	}

	public function isConfigured($settings) {
		return parent::isConfigured($settings) && trim((string) $settings->get('publishable_key', '')) !== '';
	}

	/** @return bool */
	public function ownsWebhook(Commerce2PaymentCallback $req) {
		return (string) $req->header('Stripe-Signature', '') !== '';
	}

	/** @return string The processor's fields in the settings form */
	public function renderSettings($settings) {
		ob_start();
		include(__DIR__.'/settings.php');
		return (string) ob_get_clean();
	}

	public function getClientAssets($settings) {
		return array(
			'scripts' => array('https://js.stripe.com/v3/'),
			'config'  => array(
				'part'           => 'applepay',
				'module'         => 'configbox/payments/applepay',
				'publishableKey' => trim((string) $settings->get('publishable_key', '')),
			),
		);
	}

	/**
	 * A PaymentIntent for the order's frozen amount, for the button on our page.
	 */
	public function startPayment(Commerce2PaymentContext $ctx) {

		$secret = trim((string) $ctx->settings->get('secret_key', ''));
		if ($this->isConfigured($ctx->settings) == false) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
		}

		$this->registerDomain((string) parse_url((string) $ctx->returnUrl, PHP_URL_HOST), $secret);

		$params = array(
			'amount'                 => (string) self::toMinorUnits($ctx->amount, $ctx->currency),
			'currency'               => strtolower($ctx->currency),
			'payment_method_types[]' => 'card',
			'description'            => KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', $ctx->orderNumber),
			'metadata[order_id]'     => (string) $ctx->orderId,
			'metadata[payment_id]'   => (string) $ctx->paymentId,
			'metadata[payment_key]'  => Commerce2PaymentService::getRequestKey($ctx->paymentId),
			'metadata[provider]'     => $this->getKey(),
		);
		if (!empty($ctx->billing['email'])) {
			$params['receipt_email'] = $ctx->billing['email'];
		}

		KenedoObserver::triggerEvent('onCbxApplepayIntentRequest', array(&$params, $ctx));

		$intent = self::apiPost('/payment_intents', $params, $secret);
		if ($intent === false || empty($intent['client_secret']) || empty($intent['id'])) {
			KLog::log('Apple Pay: could not create a PaymentIntent at Stripe for order '.$ctx->orderId.'.', 'error');
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		return Commerce2PaymentResult::embedded(array(
			'clientSecret' => (string) $intent['client_secret'],
			'intentId'     => (string) $intent['id'],
			'testMode'     => empty($intent['livemode']),
		), 'pending');
	}

	/**
	 * Makes the shop's domain known to Stripe, which vouches for it at Apple. Without that Apple's button stays away.
	 * Asked once per domain and key; a repeated registration changes nothing at Stripe. A failure does not stop the
	 * payment page: it says itself that Apple Pay cannot be used, and the log says why.
	 *
	 * @param string $domain
	 * @param string $secret
	 * @return bool Whether Apple Pay is active for the domain
	 */
	protected function registerDomain($domain, $secret) {

		if ($domain === '') {
			return false;
		}

		$mark = substr(hash('sha256', $secret.'|'.strtolower($domain)), 0, 24);
		$known = json_decode((string) ConfigboxSystemVars::getVar(self::DOMAINS_VAR), true);
		$known = is_array($known) ? $known : array();
		if (isset($known[$mark])) {
			return true;
		}

		$answer = self::apiPost('/payment_method_domains', array('domain_name' => $domain), $secret);
		$status = is_array($answer) ? (string) ($answer['apple_pay']['status'] ?? '') : '';

		if ($status !== 'active' || empty($answer['enabled'])) {
			KLog::log('Apple Pay is not active for the domain "'.$domain.'" at Stripe: '.(string) ($answer['apple_pay']['status_details']['error_message'] ?? 'it is switched off or could not be registered').'. Customers do not see the button.', 'error');
			return false;
		}

		$known[$mark] = 1;
		ConfigboxSystemVars::setVar(self::DOMAINS_VAR, json_encode($known));
		return true;
	}

}
