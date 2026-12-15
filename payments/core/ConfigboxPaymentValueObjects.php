<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The small value objects of the payments subsystem, in one file on purpose: they are the words of
 * the contract, and reading them together IS reading the contract.
 *
 * @see ConfigboxPaymentProvider
 * @see docs/technical/com_configbox_payments.md
 */

class ConfigboxPaymentFlow {
	const REDIRECT     = 'redirect';
	const ONSITE       = 'onsite';
	const INSTRUCTIONS = 'instructions';
}

class ConfigboxPaymentState {
	const CREATED  = 'created';
	const PENDING  = 'pending';
	const SETTLED  = 'settled';
	const FAILED   = 'failed';
	const CANCELED = 'canceled';
	const EXPIRED  = 'expired';
	const REFUNDED = 'refunded';

	/** The legal transitions — the service refuses everything else. */
	public static function canGo($from, $to) {
		$legal = array(
			self::CREATED  => array(self::PENDING, self::SETTLED, self::FAILED, self::CANCELED),
			self::PENDING  => array(self::PENDING, self::SETTLED, self::FAILED, self::CANCELED, self::EXPIRED),
			self::SETTLED  => array(self::REFUNDED),
			self::FAILED   => array(),
			self::CANCELED => array(),
			self::EXPIRED  => array(),
			self::REFUNDED => array(),
		);
		return isset($legal[$from]) && in_array($to, $legal[$from], true);
	}
}

/** What begin() answers: exactly one of these shapes. */
class ConfigboxPaymentStep {

	public $kind;          // 'redirect' | 'post' | 'onsite' | 'instructions' | 'fail'
	public $url = '';
	public $fields = array();        // 'post': hidden form fields the bridge submits to $url
	public $clientConfig = array();
	public $instructions = array();  // structured; the paymentresult view renders it
	public $message = '';
	public $providerRef = '';
	public $logPayload = array();

	public static function redirect($url, $providerRef = '', $logPayload = array()) {
		$step = new self(); $step->kind = 'redirect'; $step->url = $url;
		$step->providerRef = $providerRef; $step->logPayload = $logPayload;
		return $step;
	}

	/**
	 * Some hosted pages take a one-time token by form POST, not by URL (Authorize.net's Accept
	 * Hosted is the archetype). The gateway's bridge endpoint renders a self-submitting form with
	 * these fields — the browser still ends up on the PSP's page, it just gets there by POST.
	 */
	public static function post($actionUrl, $fields, $providerRef = '', $logPayload = array()) {
		$step = new self(); $step->kind = 'post'; $step->url = $actionUrl; $step->fields = $fields;
		$step->providerRef = $providerRef; $step->logPayload = $logPayload;
		return $step;
	}

	public static function onsite($clientConfig, $providerRef = '', $logPayload = array()) {
		$step = new self(); $step->kind = 'onsite'; $step->clientConfig = $clientConfig;
		$step->providerRef = $providerRef; $step->logPayload = $logPayload;
		return $step;
	}

	public static function instructions($instructions, $transferReference = '', $logPayload = array()) {
		$step = new self(); $step->kind = 'instructions'; $step->instructions = $instructions;
		$step->providerRef = $transferReference; $step->logPayload = $logPayload;
		return $step;
	}

	public static function fail($message, $logPayload = array()) {
		$step = new self(); $step->kind = 'fail'; $step->message = $message;
		$step->logPayload = $logPayload;
		return $step;
	}
}

/** What a verification (return / webhook resolution / poll) reports about a payment. */
class ConfigboxPaymentOutcome {

	public $state = '';               // '' = nothing learned; else a ConfigboxPaymentState
	public $providerRef = '';
	public $reportedAmountMinor = null; // null = the provider did not report an amount
	public $reportedCurrency = '';
	public $message = '';
	public $logPayload = array();

	public static function none($message = '') {
		$o = new self(); $o->message = $message;
		return $o;
	}

	public static function report($state, $providerRef = '', $reportedAmountMinor = null, $reportedCurrency = '', $message = '', $logPayload = array()) {
		$o = new self();
		$o->state = $state; $o->providerRef = $providerRef;
		$o->reportedAmountMinor = $reportedAmountMinor; $o->reportedCurrency = $reportedCurrency;
		$o->message = $message; $o->logPayload = $logPayload;
		return $o;
	}
}

/** What handleWebhook() answers: verified-and-about-this-payment, refused, or not-for-us. */
class ConfigboxPaymentWebhookResult {

	public $status;            // 'resolved' | 'refused' | 'ignored'
	public $paymentId = 0;     // resolved: which payment (provider resolves via its own reference)
	public $providerRef = '';  // alternative resolution: by provider_ref
	public $dedupKey = '';     // the PSP's event id — replay safety
	public $outcome = null;    // ConfigboxPaymentOutcome
	public $message = '';
	public $ackBody = '';      // what to answer the PSP with (some insist on a body)
	public $logPayload = array();

	public static function resolved($providerRef, $dedupKey, ConfigboxPaymentOutcome $outcome, $ackBody = 'OK', $logPayload = array()) {
		$r = new self(); $r->status = 'resolved';
		$r->providerRef = $providerRef; $r->dedupKey = $dedupKey; $r->outcome = $outcome;
		$r->ackBody = $ackBody; $r->logPayload = $logPayload;
		return $r;
	}

	public static function refused($message, $logPayload = array()) {
		$r = new self(); $r->status = 'refused'; $r->message = $message; $r->logPayload = $logPayload;
		return $r;
	}

	public static function ignored($message = '') {
		$r = new self(); $r->status = 'ignored'; $r->message = $message; $r->ackBody = 'OK';
		return $r;
	}
}
