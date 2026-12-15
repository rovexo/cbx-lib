<?php
defined('CB_VALID_ENTRY') or die();

/**
 * DELEGATED PAYMENT - an AI agent pays for the order with a credential the buyer gave its platform.
 * ==================================================================================================
 *
 * Agent commerce protocols hand the store a payment credential instead of a person at a payment page:
 *
 *   shared_payment_token  ACP's delegated payment: the agent platform vaulted the buyer's card with a
 *                         payment service provider and got a token scoped to this store, an amount and
 *                         a time (Stripe: Shared Payment Token, spt_...). Only the PSP that issued it can
 *                         charge it.
 *   google_pay            UCP's Google Pay handler: a Google Pay payment token, tokenized for the store's
 *                         PSP (tokenizationSpecification PAYMENT_GATEWAY with the PSP's gateway id).
 *   network_token         A card network's agentic token (Visa Intelligent Commerce, Mastercard Agent
 *                         Pay): a network token (DPAN) with a one-time cryptogram, issued for this agent
 *                         and purchase. Charged as a network token transaction at a PSP that takes them.
 *
 * An AP2 payment mandate (UCP + AP2) wraps one of these: the store checks it, keeps its hash on the
 * ledger and hands it to the PSP where the PSP takes one.
 *
 * WHO DOES WHAT
 *   - A Commerce 2 payment provider that can charge such credentials implements
 *     Commerce2DelegatedPaymentProvider next to Commerce2PaymentProvider. It says per credential type
 *     whether its settings allow it (getDelegatedCredentialTypes) and what the agent platform needs to
 *     know (getDelegatedHandlerConfig - a Google Pay gateway id), charges (chargeDelegatedCredential),
 *     and refunds and cancels.
 *   - ConfigboxAgentPaymentHandlers derives from the published providers which payment handlers the
 *     store offers per protocol; the discovery documents and the settings page show exactly those.
 *   - Commerce2PaymentService::chargeDelegated() is the one place the charge happens: ledger row, the
 *     provider call, applyOutcome, payment.status_changed.
 *
 * A CREDENTIAL IS NEVER KEPT. Not on the ledger, not in a log, not in the agent activity, not in the
 * idempotency store: Commerce2DelegatedCredential::describe() is what may be written anywhere.
 *
 * @see docs/technical/com_configbox_agent_commerce_protocols.md "Delegated payment"
 */
interface Commerce2DelegatedPaymentProvider {

	/**
	 * @param object $settings The provider row's settings
	 * @return string[] The credential types (Commerce2DelegatedCredential::TYPE_*) this provider can charge
	 *                  with these settings - empty when its settings lack what a type needs.
	 */
	public function getDelegatedCredentialTypes($settings);

	/**
	 * What an agent platform needs to produce a credential of this type for this store (a Google Pay
	 * gateway and merchant id, the PSP's name). Public data only - it is published in discovery.
	 *
	 * @param string $type
	 * @param object $settings
	 * @return array
	 */
	public function getDelegatedHandlerConfig($type, $settings);

	/**
	 * Charges the credential for the frozen order (amount and currency from the context, never from the
	 * agent). Answers paid, failed (with a decline code where the PSP gave one) or requires_action
	 * (3-D Secure: nextActionUrl is where the buyer confirms).
	 *
	 * @param Commerce2PaymentContext       $ctx
	 * @param Commerce2DelegatedCredential $credential
	 * @return Commerce2PaymentOutcome Its raw payload must not contain the credential.
	 */
	public function chargeDelegatedCredential(Commerce2PaymentContext $ctx, Commerce2DelegatedCredential $credential);

	/**
	 * Refunds a settled delegated payment in full.
	 *
	 * @param object $payment  The cbx_payment ledger row
	 * @param object $settings
	 * @return Commerce2PaymentOutcome status refunded | failed
	 */
	public function refundDelegatedPayment($payment, $settings);

	/**
	 * Cancels a delegated payment that is not settled (waiting for 3-D Secure).
	 *
	 * @param object $payment
	 * @param object $settings
	 * @return Commerce2PaymentOutcome status cancelled | failed
	 */
	public function cancelDelegatedPayment($payment, $settings);

}

/**
 * One delegated credential as the protocol delivered it - in memory only.
 */
class Commerce2DelegatedCredential {

	const TYPE_SHARED_PAYMENT_TOKEN = 'shared_payment_token';
	const TYPE_GOOGLE_PAY = 'google_pay';
	const TYPE_NETWORK_TOKEN = 'network_token';

	/** @var string TYPE_* */
	public $type = '';
	/** @var string The payment handler the agent named */
	public $handlerId = '';
	/** @var string acp | ucp */
	public $protocol = '';
	/** @var string The checkout session's public id (some PSPs scope ACP vault tokens to it) */
	public $checkoutId = '';

	/** @var string The token: spt_... / vault token, or the Google Pay token JSON (paymentMethodData.tokenizationData.token) */
	public $token = '';

	/** @var string Network token (DPAN) */
	public $number = '';
	public $expMonth = '';
	public $expYear = '';
	/** @var string One-time cryptogram (TAVV / DSRP / UCAF) */
	public $cryptogram = '';
	public $eci = '';
	/** @var string visa | mastercard | amex | discover ... */
	public $network = '';
	/** @var string Card network's token requestor or agent id where the network names one */
	public $tokenRequestorId = '';

	/** @var string Last four digits and brand for display (from the protocol's display fields, never derived from a token) */
	public $last4 = '';
	public $brand = '';

	/** @var array|null ACP allowance {max_amount, currency, expires_at, checkout_session_id, merchant_id} */
	public $allowance = null;

	/** @var string The AP2 payment mandate (SD-JWT) when one came with the credential */
	public $paymentMandate = '';

	/** @var array|null Billing address the protocol sent with the credential */
	public $billing = null;

	/**
	 * What may be written anywhere: the type, the handler, display digits, the network, a hash of the
	 * mandate - never the token, the number or the cryptogram.
	 *
	 * @return array
	 */
	public function describe() {
		return array_filter(array(
			'type'          => $this->type,
			'handler'       => $this->handlerId,
			'protocol'      => $this->protocol,
			'brand'         => $this->brand ?: $this->network,
			'last4'         => $this->last4 ?: (($this->number !== '') ? substr($this->number, -4) : ''),
			'mandateSha256' => ($this->paymentMandate !== '') ? hash('sha256', $this->paymentMandate) : '',
		), function ($v) { return $v !== ''; });
	}

	/**
	 * Removes every secret of this credential from a value about to be stored (a PSP's answer can echo
	 * what it was sent).
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	public function scrub($value) {

		$secrets = array_filter(array($this->token, $this->number, $this->cryptogram, $this->paymentMandate), function ($v) {
			return is_string($v) && strlen($v) >= 6;
		});

		if (!$secrets) {
			return $value;
		}

		// Some PSPs want the token base64-encoded, and JSON bodies escape slashes: those forms too.
		foreach ($secrets as $secret) {
			$secrets[] = base64_encode($secret);
			$secrets[] = trim(json_encode($secret), '"');
		}

		if (is_array($value)) {
			foreach ($value as $k => $v) {
				$value[$k] = $this->scrub($v);
			}
			return $value;
		}

		if (is_string($value)) {
			foreach ($secrets as $secret) {
				if (strpos($value, $secret) !== false) {
					$value = str_replace($secret, '[redacted]', $value);
				}
			}
		}

		return $value;
	}

	/** @return bool Whether the allowance (ACP) has run out */
	public function isExpired() {
		if (empty($this->allowance['expires_at'])) {
			return false;
		}
		$time = strtotime((string) $this->allowance['expires_at']);
		return ($time !== false && $time < time());
	}

}

/**
 * HTTPS for the delegated charges - and the suite's stand-in for the PSPs.
 *
 * The specs cannot hold accounts at every PSP. When the guarded testautomation seam armed a mock
 * (agentPaymentMock), a request to a host it names is not sent: it is recorded (secrets redacted by
 * the caller's credential) and answered with the canned response the spec queued for its path. An
 * install that never armed it sends every request to the PSP.
 */
class Commerce2DelegatedHttp {

	/** @var Commerce2DelegatedCredential|null What to redact from what the mock records */
	protected static $redact = null;

	public static function setRedaction(?Commerce2DelegatedCredential $credential) {
		self::$redact = $credential;
	}

	/**
	 * @param string $method  GET | POST | DELETE
	 * @param string $url
	 * @param array  $headers 'Name: value' lines
	 * @param string|null $body
	 * @return array {status: int, body: array|null, raw: string, error: string}
	 */
	public static function request($method, $url, array $headers, $body = null) {

		$mock = self::mockAnswer($method, $url, $headers, $body);
		if ($mock !== null) {
			return $mock;
		}

		if (function_exists('curl_init') == false) {
			return array('status' => 0, 'body' => null, 'raw' => '', 'error' => 'curl is not available');
		}

		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_TIMEOUT, 45);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
		curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
		if ($body !== null) {
			curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
		}

		$raw = curl_exec($ch);
		$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$error = curl_error($ch);
		curl_close($ch);

		if ($raw === false) {
			return array('status' => 0, 'body' => null, 'raw' => '', 'error' => $error);
		}

		$decoded = json_decode((string) $raw, true);

		return array('status' => $status, 'body' => is_array($decoded) ? $decoded : null, 'raw' => (string) $raw, 'error' => '');
	}

	/** @return string Where the armed mock lives (the private data store) */
	public static function mockPath() {
		return rtrim(KenedoPlatform::p()->getDirDataStore(), '/').'/imports/agent-payment-mock.json';
	}

	/**
	 * @return array|null The canned answer when the mock is armed for this host, else null.
	 */
	protected static function mockAnswer($method, $url, array $headers, $body) {

		$file = self::mockPath();

		if (!is_file($file)) {
			return null;
		}

		$mock = json_decode((string) file_get_contents($file), true);
		$host = strtolower((string) parse_url($url, PHP_URL_HOST));

		if (!is_array($mock) || empty($mock['hosts']) || !in_array($host, (array) $mock['hosts'], true)) {
			return null;
		}

		$path = (string) parse_url($url, PHP_URL_PATH);

		// The first queued answer whose method and path match (a path given as #regex# matches by pattern).
		$answer = array('status' => 404, 'body' => array('error' => 'no mocked answer for '.$method.' '.$path));
		foreach ((array) ($mock['answers'] ?? array()) as $i => $candidate) {
			$candidatePath = (string) ($candidate['path'] ?? '');
			$pathMatches = ($candidatePath !== '' && $candidatePath[0] === '#') ? (bool) @preg_match($candidatePath, $path) : ($candidatePath === $path);
			if (strtoupper((string) ($candidate['method'] ?? 'POST')) === $method && $pathMatches) {
				$answer = $candidate;
				if (empty($candidate['repeat'])) {
					array_splice($mock['answers'], $i, 1);
				}
				break;
			}
		}

		$cleanHeaders = array();
		foreach ($headers as $line) {
			$name = strtolower(trim((string) strtok($line, ':')));
			$cleanHeaders[] = in_array($name, array('authorization', 'x-api-key', 'x-square-signature'), true) ? $name.': [redacted]' : $line;
		}

		$mock['requests'][] = array(
			'method'  => $method,
			'url'     => $url,
			'headers' => $cleanHeaders,
			'body'    => self::$redact ? self::$redact->scrub((string) $body) : (string) $body,
		);

		file_put_contents($file, json_encode($mock, JSON_UNESCAPED_SLASHES));

		$answerBody = isset($answer['body']) ? $answer['body'] : null;

		return array(
			'status' => (int) ($answer['status'] ?? 200),
			'body'   => is_array($answerBody) ? $answerBody : null,
			'raw'    => is_array($answerBody) ? json_encode($answerBody) : (string) $answerBody,
			'error'  => '',
		);
	}

}
