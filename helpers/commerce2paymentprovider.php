<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2PaymentProvider — the contract every pluggable payment provider implements.
 * =====================================================================================
 *
 * A provider lives in `payment_providers/<key>/provider.php` and its class implements this interface. The
 * Commerce2PaymentProviderRegistry discovers the folder, sanitizes the key against path traversal, requires
 * the file, and asserts the class is an instanceof this interface (so the contract is enforced, not implied
 * by naming convention the way the legacy PSP connectors were).
 *
 * ONE interface unifies the two legacy paths (the async Ipn<Name> object AND the hard-coded sync-capture
 * switch in controllers/payments.php): startPayment() begins a charge and returns a result telling the
 * checkout HOW to proceed; handleCallback() normalizes any return/webhook into an outcome.
 *
 * The result model is deliberately rich so it covers every common flow without a provider-specific branch in
 * the checkout (see Commerce2PaymentResult::ACTION_*):
 *   - complete        : settled inline (offline "pay on invoice") — no user step.
 *   - display         : offline instructions to show on the confirmation page (bank transfer).
 *   - redirect        : send the browser to a provider-hosted page (Stripe Checkout, PayPal).
 *   - embedded        : render provider JS on our page (Stripe Payment Element / on-page card fields).
 *   - action_required : the provider needs a further client step — a 3DS / challenge window, a wallet sheet,
 *                       a poll — described by a next-action payload the client-side handler performs.
 *
 * @see docs/cb4-specs/com_configbox_commerce2_payment_plan.md
 * @see Commerce2PaymentProviderRegistry
 * @see Commerce2PaymentService
 */
interface Commerce2PaymentProvider {

	/** @return string machine key; MUST equal the provider folder name. */
	public function getKey();

	/** @return string localized display title for the storefront + admin. */
	public function getTitle();

	/**
	 * The config keys this provider persists from its admin settings form into cbx_payment_provider.settings.
	 * @return string[]
	 */
	public function getSettingKeys();

	/**
	 * Whether the required settings are present for the active (test/live) mode, so the admin/storefront can
	 * hide a half-configured provider.
	 * @param object $settings a settings accessor (get($key)) over the provider's stored config
	 * @return bool
	 */
	public function isConfigured($settings);

	/** @return bool true for offline methods (invoice / bank transfer) that never redirect or take card data. */
	public function isOffline();

	/**
	 * How the provider's card input is presented, so the checkout renders the right shell:
	 *   'none'     — offline, no card entry (invoice / bank transfer)
	 *   'redirect' — no on-page entry; the buyer enters details on the provider's hosted page
	 *   'embedded' — the provider mounts its own fields on our page (Stripe Payment Element, Hosted Fields)
	 * @return string
	 */
	public function getInputMode();

	/**
	 * Whether this provider confirms payment asynchronously via a webhook (the authoritative signal). A
	 * provider may ALSO settle on the synchronous return, but the webhook is the source of truth when present.
	 * @return bool
	 */
	public function supportsWebhook();

	/**
	 * Client-side assets to load when this provider is the chosen one on the checkout (e.g. Stripe.js). The
	 * checkout injects these only for the selected provider. Return absolute URLs (external allowed — this is
	 * server-rendered storefront, not a CSP-locked artifact).
	 * @param object $settings
	 * @return array{scripts?: string[], config?: array, opensWindow?: bool} `config` is JSON-safe data handed to the client
	 *         init; `opensWindow`: the provider works in a popup that answers the payment page
	 */
	public function getClientAssets($settings);

	/**
	 * Begin a payment for a frozen order. Never trusts the client for amount/currency — those come from the
	 * frozen order on the context. Returns a Commerce2PaymentResult describing the next step.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @return Commerce2PaymentResult
	 */
	public function startPayment(Commerce2PaymentContext $ctx);

	/**
	 * Normalize a provider return/webhook (or a synchronous embedded confirmation) into an outcome. MUST
	 * verify authenticity (signature / shared secret) before trusting anything. Called for BOTH the
	 * synchronous browser return and the asynchronous webhook — the source (return|webhook) is on the callback.
	 *
	 * @param Commerce2PaymentCallback $req
	 * @return Commerce2PaymentOutcome
	 */
	public function handleCallback(Commerce2PaymentCallback $req);

	/**
	 * ON-PAGE confirm: the client posted an opaque credential — a Stripe PaymentIntent id, a Braintree/token
	 * nonce, an Adyen session result — to the server `confirm` endpoint. The provider finalizes the charge
	 * (client-confirm providers just verify the intent; tokenize→charge providers charge the token via API) and
	 * returns a normalized outcome. Not used by redirect / offline providers.
	 *
	 * @param Commerce2PaymentContext $ctx    rebuilt for the order (frozen amount/currency, settings)
	 * @param array                   $client the client-posted fields (token / intent id / …)
	 * @return Commerce2PaymentOutcome
	 */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client);

	/**
	 * ASYNC poll: the on-page "processing…" client polls the server `status` endpoint; the provider reports the
	 * current state (paid|pending|failed) for the order's latest attempt. For methods that settle out-of-band
	 * (bank redirect / voucher) whose webhook is the real signal — this just reads the ledger by default.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @return Commerce2PaymentOutcome
	 */
	public function getPaymentStatus(Commerce2PaymentContext $ctx);

}

/**
 * Commerce2PaymentProviderBase — an abstract base with sensible no-op defaults so a provider only implements
 * the methods its flow actually uses (an offline provider needs no confirm/status; a redirect provider needs
 * no on-page assets). Providers MAY implement the interface directly, but extending this keeps them small.
 */
abstract class Commerce2PaymentProviderBase implements Commerce2PaymentProvider {

	public function getSettingKeys() { return array(); }
	/** @return string[] The setting keys that are secrets: stored encrypted, never shown again (Commerce2ProviderSecrets) */
	public function getSecretSettingKeys() { return array(); }
	public function isConfigured($settings) { return true; }
	public function isOffline() { return false; }
	public function getInputMode() { return 'none'; }
	public function supportsWebhook() { return false; }
	public function getClientAssets($settings) { return array(); }

	/**
	 * Whether payments are only simulated with these settings. The payment page then tells the test card numbers.
	 * @param object $settings
	 * @return bool
	 */
	public function isTestMode($settings) { return false; }

	/**
	 * What the customer reads on the order's page while it is unpaid and the method showed no payment details of its
	 * own (a bank transfer shows its account): how the money is asked for, in one sentence. '' says nothing. Asked
	 * for with method_exists(), so a store's provider without the base class needs none.
	 *
	 * @param object $settings
	 * @return string
	 */
	public function getPaymentNote($settings) { return ''; }

	/**
	 * Takes back a payment that was started and not paid, because the customer cancelled it or ordered the same cart in
	 * another window: the provider must not take money for it any more. Asked for with method_exists(), so a store's provider
	 * without the base class needs none.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @return bool true only when no money can come in for it any more
	 */
	public function withdrawPayment(Commerce2PaymentContext $ctx) { return false; }

	/**
	 * Whether the store's server has to run the job "Check on open payments" (ConfigboxScheduledJobsHelper::JOB_PAYMENTS_POLL)
	 * for payments with these settings: a payment can be complete for the customer while nothing tells the store - no
	 * webhook, no customer coming back. The job then counts as needed: the setup assistant lists it and the dashboard warns
	 * while it does not run. Asked for with method_exists(), so a store's provider without the base class needs none.
	 *
	 * @param object $settings
	 * @return bool
	 */
	public function needsScheduledCheck($settings) { return false; }

	/**
	 * The job "Check on open payments" asks about an open payment that has not changed for a while
	 * (ConfigboxCommerce2Provisional::settleOpen()). Says how it stands, as getPaymentStatus() does. A provider whose money
	 * only moves when the store takes it may take it here, for a payment the customer completed and the store never heard
	 * of - with the same checks as on the payment page. Never called from a customer's request. Asked for with
	 * method_exists(), so a store's provider without the base class needs none.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @return Commerce2PaymentOutcome|null
	 */
	public function settleOpenPayment(Commerce2PaymentContext $ctx) { return $this->getPaymentStatus($ctx); }

	/**
	 * The payment methods of the provider that a store can leave out in the settings ("Offer these payment methods").
	 * Names are the provider's ids. A method that is not in the list is offered as the provider offers it.
	 *
	 * @return array[] id => {title: string, default?: bool (true), help?: string}
	 */
	public function getMethodChoices() { return array(); }

	/** @return string[] The setting keys of getMethodChoices(), for getSettingKeys() */
	protected function getMethodSettingKeys() {
		return array_map(function($id) { return 'method_'.$id; }, array_keys($this->getMethodChoices()));
	}

	/**
	 * @param string $id
	 * @param object $settings
	 * @return bool Whether the store offers the method. Never chosen: its default, so that a store from before the setting keeps what it has
	 */
	public function isMethodOffered($id, $settings) {
		$choices = $this->getMethodChoices();
		$chosen = (string) $settings->get('method_'.$id, '');
		if ($chosen === '' || !isset($choices[$id])) {
			return !isset($choices[$id]) || !isset($choices[$id]['default']) || (bool) $choices[$id]['default'];
		}
		return $chosen === '1';
	}

	/**
	 * The tick list for the settings form. The hidden input before each box says "not offered" when the box is empty.
	 *
	 * @param object $settings
	 * @return string
	 */
	public function renderMethodChoices($settings) {

		$choices = $this->getMethodChoices();
		if (!$choices) {
			return '';
		}

		$html = '<div class="cb-field property-type-string property-name-methods">';
		$html .= '<div class="property-label" id="ps_'.hsc($this->getKey()).'_methods">'.hsc(KText::_('COMMERCE2_PAYMENT_METHODS_OFFERED', 'Offer these payment methods')).'</div>';
		$html .= '<div class="property-body"><div class="cb-provider-methods" role="group" aria-labelledby="ps_'.hsc($this->getKey()).'_methods">';
		foreach ($choices as $id => $choice) {
			$name = 'method_'.$id;
			$inputId = 'ps_'.$this->getKey().'_'.$name;
			$html .= '<div class="form-check"><input type="hidden" name="'.hsc($name).'" value="0" />';
			$html .= '<input class="form-check-input" type="checkbox" id="'.hsc($inputId).'" name="'.hsc($name).'" value="1"'.($this->isMethodOffered($id, $settings) ? ' checked' : '').' />';
			$html .= '<label class="form-check-label" for="'.hsc($inputId).'">'.hsc($choice['title']).'</label>';
			$html .= (!empty($choice['help']) ? '<div class="form-text">'.hsc($choice['help']).'</div>' : '').'</div>';
		}
		$html .= '</div><div class="form-text">'.hsc(KText::sprintf('COMMERCE2_PAYMENT_METHODS_OFFERED_HELP', $this->getTitle())).'</div></div></div>';

		return $html;
	}

	/**
	 * Whether a message to the shared webhook address WITHOUT provider_key is this provider's - for a provider whose dashboard
	 * takes no address with a query string (Authorize.net). Only a hint for the dispatch: handleCallback() still verifies the
	 * message. Asked for with method_exists() over the published providers, so a store's provider without the base class needs none.
	 *
	 * @param Commerce2PaymentCallback $req headers and rawBody filled, no settings yet
	 * @return bool
	 */
	public function recognizesWebhook(Commerce2PaymentCallback $req) { return false; }

	/** Default: no async webhook / sync return to normalize. Override for redirect / webhook providers. */
	public function handleCallback(Commerce2PaymentCallback $req) {
		return Commerce2PaymentOutcome::pending(null, 'no callback for this provider');
	}

	/** Default: on-page confirm is unsupported. Override for embedded / tokenize→charge providers. */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {
		return Commerce2PaymentOutcome::failed('confirm not supported by this provider');
	}

	/** Default: report the current ledger status for the order (good enough for webhook-settled methods). */
	public function getPaymentStatus(Commerce2PaymentContext $ctx) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `status`, `transaction_id` FROM `#__cbx_payment`
			WHERE `order_id` = ".(int) $ctx->orderId." ORDER BY `id` DESC LIMIT 1");
		$row = $db->loadObject();
		$status = $row ? $row->status : 'pending';
		if ($status === 'paid') {
			return Commerce2PaymentOutcome::paid($row->transaction_id, $ctx->amount, $ctx->currency);
		}
		if ($status === 'failed') {
			return Commerce2PaymentOutcome::failed('payment failed');
		}
		return Commerce2PaymentOutcome::pending($row ? $row->transaction_id : null, 'pending');
	}

}

/**
 * Commerce2PaymentContext — everything a provider needs to start a payment, with NO request/DB coupling.
 * The amount/currency are the FROZEN order's, never the client's.
 */
class Commerce2PaymentContext {

	/** @var int */
	public $orderId;
	/** @var string human order number */
	public $orderNumber;
	/** @var float frozen gross total (the amount to charge) */
	public $amount;
	/** @var string ISO currency code */
	public $currency;
	/** @var int the payment ledger row id (cbx_payment.id) created for this attempt */
	public $paymentId;
	/** @var object settings accessor (get($key)) over the provider's stored config */
	public $settings;
	/** @var bool test mode */
	public $testMode;
	/** @var string absolute URL the provider returns the browser to (sync return) */
	public $returnUrl;
	/** @var string absolute URL for the provider's server-to-server webhook */
	public $webhookUrl;
	/** @var string absolute URL to send the browser to on cancel/back */
	public $cancelUrl;
	/** @var array|null decoded billing address snapshot (recipient, line1, city, country_code, email, …) */
	public $billing;
	/** @var array|null decoded shipping address snapshot */
	public $shipping;
	/** @var string the e-mail address of the person who pays, '' when unknown - for a provider's page that asks for one */
	public $payerEmail = '';

}

/**
 * Commerce2PaymentResult — what the checkout should do next after startPayment(). Build via the static
 * factories so an action always carries the fields it needs.
 */
class Commerce2PaymentResult {

	const ACTION_COMPLETE        = 'complete';         // settled now (offline invoice) — go to confirmation
	const ACTION_DISPLAY         = 'display';          // offline instructions on the confirmation page
	const ACTION_REDIRECT        = 'redirect';         // full-page redirect to a provider-hosted page
	const ACTION_EMBEDDED        = 'embedded';         // render provider JS on our page (card fields)
	const ACTION_ACTION_REQUIRED = 'action_required';  // a further client step (3DS / challenge / poll)
	const ACTION_FAILED          = 'failed';           // could not start (misconfig / provider error)

	/** @var string one of the ACTION_* constants */
	public $action;
	/** @var string|null for ACTION_REDIRECT — where to send the browser */
	public $redirectUrl;
	/** @var string|null for ACTION_DISPLAY — provider instructions HTML (already-escaped/safe) */
	public $instructionsHtml;
	/** @var array|null for ACTION_EMBEDDED / ACTION_ACTION_REQUIRED — a JSON-safe payload the client handler
	 *  uses to mount fields / perform the next action (e.g. a client_secret, a 3DS redirect, a poll url). */
	public $clientPayload;
	/** @var string|null the resulting payment status to record now (initiated|pending|paid) */
	public $status;
	/** @var string|null a message for the buyer (failure reason / instructions summary) */
	public $message;

	public static function complete($status = 'pending', $message = null) {
		$r = new self(); $r->action = self::ACTION_COMPLETE; $r->status = $status; $r->message = $message; return $r;
	}
	public static function display($instructionsHtml, $status = 'pending') {
		$r = new self(); $r->action = self::ACTION_DISPLAY; $r->instructionsHtml = $instructionsHtml; $r->status = $status; return $r;
	}
	public static function redirect($url, $status = 'pending') {
		$r = new self(); $r->action = self::ACTION_REDIRECT; $r->redirectUrl = $url; $r->status = $status; return $r;
	}
	public static function embedded(array $clientPayload, $status = 'initiated') {
		$r = new self(); $r->action = self::ACTION_EMBEDDED; $r->clientPayload = $clientPayload; $r->status = $status; return $r;
	}
	public static function actionRequired(array $clientPayload, $status = 'pending') {
		$r = new self(); $r->action = self::ACTION_ACTION_REQUIRED; $r->clientPayload = $clientPayload; $r->status = $status; return $r;
	}
	public static function failed($message) {
		$r = new self(); $r->action = self::ACTION_FAILED; $r->status = 'failed'; $r->message = $message; return $r;
	}

}

/**
 * Commerce2PaymentCallback — a normalized view of a provider return/webhook request, so a provider's
 * handleCallback() reads from this instead of poking $_REQUEST directly (testable + platform-neutral).
 */
class Commerce2PaymentCallback {

	const SOURCE_RETURN  = 'return';    // the buyer's synchronous browser return
	const SOURCE_WEBHOOK = 'webhook';   // the provider's async server-to-server notification

	/** @var string one of the SOURCE_* constants */
	public $source;
	/** @var int|null the order id resolved from the request/ledger (may also be read from getRawBody) */
	public $orderId;
	/** @var int|null the cbx_payment ledger row id, when the URL carried it */
	public $paymentId;
	/** @var object settings accessor over the provider's stored config */
	public $settings;
	/** @var bool test mode */
	public $testMode;
	/** @var array the request params (query + post), for simple providers */
	public $params = array();
	/** @var array the request headers (for signature verification, e.g. Stripe-Signature) */
	public $headers = array();
	/** @var string the raw request body (for signature verification — must be the exact bytes) */
	public $rawBody = '';

	public function param($key, $default = null) {
		return array_key_exists($key, $this->params) ? $this->params[$key] : $default;
	}
	public function header($key, $default = null) {
		// Case-insensitive header lookup.
		foreach ($this->headers as $k => $v) {
			if (strcasecmp($k, $key) === 0) { return $v; }
		}
		return $default;
	}

}

/**
 * Commerce2PaymentOutcome — the normalized result of a return/webhook. Commerce2PaymentService::applyOutcome
 * checks the amount/currency against the frozen order before honouring `paid`, then transitions the order.
 */
class Commerce2PaymentOutcome {

	/** @var string paid|pending|failed|cancelled - and for delegated charges requires_action|refunded */
	public $status;
	/** @var string|null provider transaction reference */
	public $transactionId;
	/** @var float|null amount the provider reports paid */
	public $amount;
	/** @var string|null currency the provider reports */
	public $currency;
	/** @var string|null message for logging / display */
	public $message;
	/** @var string|null body to echo back to the provider so it stops retrying (the legacy getResponseString) */
	public $ackBody;
	/** @var int HTTP status of the webhook's answer. 4xx for a message that could not be verified: the provider then shows the delivery as failed and sends it again */
	public $ackStatus = 200;
	/** @var string Content type of the webhook's answer: a page for a frame of 3-D Secure that posts to the webhook (Redsys) */
	public $ackContentType = 'text/plain; charset=utf-8';
	/** @var array|null the raw provider payload, frozen onto the ledger for audit/dispute defence */
	public $raw;
	/** @var string|null requires_action: where the buyer confirms the payment (3-D Secure, a wallet step) */
	public $nextActionUrl;
	/** @var string|null failed: the PSP's decline code (card_declined, insufficient_funds, expired_card ...) */
	public $declineCode;
	/** @var array|null confirmPayment(), failed: what the payment page needs for another try (a new order at the provider), in place of the attempt's clientPayload */
	public $clientPayload;

	/** A delegated charge needs the buyer once more (3-D Secure): the ledger stays pending. */
	public static function requiresAction($transactionId, $nextActionUrl, $raw = null) {
		$o = new self(); $o->status = 'requires_action'; $o->transactionId = $transactionId; $o->nextActionUrl = $nextActionUrl; $o->raw = $raw; return $o;
	}
	public static function declined($message, $declineCode, $transactionId = null, $raw = null) {
		$o = self::failed($message, $raw); $o->declineCode = $declineCode; $o->transactionId = $transactionId; return $o;
	}
	public static function refunded($transactionId, $raw = null) {
		$o = new self(); $o->status = 'refunded'; $o->transactionId = $transactionId; $o->raw = $raw; return $o;
	}

	public static function paid($transactionId, $amount, $currency, $raw = null) {
		$o = new self(); $o->status = 'paid'; $o->transactionId = $transactionId; $o->amount = $amount; $o->currency = $currency; $o->raw = $raw; return $o;
	}
	public static function pending($transactionId = null, $message = null, $raw = null) {
		$o = new self(); $o->status = 'pending'; $o->transactionId = $transactionId; $o->message = $message; $o->raw = $raw; return $o;
	}
	public static function failed($message, $raw = null) {
		$o = new self(); $o->status = 'failed'; $o->message = $message; $o->raw = $raw; return $o;
	}
	public static function cancelled($message = null) {
		$o = new self(); $o->status = 'cancelled'; $o->message = $message; return $o;
	}

}
