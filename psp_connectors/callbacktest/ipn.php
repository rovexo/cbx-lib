<?php
defined('CB_VALID_ENTRY') or die();

/**
 * IpnCallbacktest — the classic-checkout half of the callback-test method.
 *
 * ConfigboxControllerIPN drives this in a fixed order, and the order is why the methods look the way
 * they do: getOrderId() is called BEFORE setPaymentOptionSettings(), so it must work from the request
 * alone and cannot consult the shared secret. Everything that needs the secret happens in
 * isValidRequest(), which the controller calls after the settings are in — and which is the gate that
 * decides whether the request touches the order at all.
 *
 * Recognised request fields: `secret`, `order_id`, `status` (paid|failed, default paid), `amount`,
 * `currency_id`, `transaction_id`.
 *
 * NOT FOR PRODUCTION. With no `shared_secret` stored, isValidRequest() refuses everything — an
 * unconfigured method must not be a way to mark orders paid.
 *
 * @see ConfigboxControllerIPN::processTransactionFeedback()
 * @see Commerce2ProviderCallbacktest — the same idea for the Commerce 2 subsystem.
 */
class IpnCallbacktest {

	/**
	 * @var KStorage $settings
	 */
	protected $settings;

	function __construct() {
		KLog::log(__CLASS__ .' gateway selected.', 'payment');
	}

	function setPaymentOptionSettings($settings) {
		$this->settings = $settings;
	}

	function &getPaymentOptionSettings() {
		return $this->settings;
	}

	/**
	 * The gate. Authenticity first and fail closed: an empty stored secret is never satisfiable, so a
	 * method left unconfigured refuses every callback instead of accepting every callback.
	 *
	 * @return bool|string true, or the reason it was refused (the controller logs it)
	 */
	function isValidRequest() {

		$secret = trim((string) $this->settings->get('shared_secret', ''));

		if ($secret === '') {
			return 'no shared secret configured';
		}

		if (hash_equals($secret, (string) KRequest::getString('secret', '')) == false) {
			return 'shared secret mismatch';
		}

		if (!$this->getOrderId()) {
			return 'no order id';
		}

		return true;

	}

	function getOrderId() {
		return KRequest::getInt('order_id', 0);
	}

	function getPaymentSuccess() {
		$status = strtolower(trim((string) KRequest::getString('status', 'paid')));
		return ($status === 'paid');
	}

	function getTransactionId() {
		$transactionId = trim((string) KRequest::getString('transaction_id', ''));
		return ($transactionId !== '') ? $transactionId : 'CBTEST-'.$this->getOrderId();
	}

	function getPaidAmount() {
		return (float) KRequest::getFloat('amount', 0);
	}

	function getCurrencyId() {
		return KRequest::getInt('currency_id', 0);
	}

	/**
	 * DELIBERATELY caller-controlled, and ONLY defensible because this connector is a test rig.
	 *
	 * Every real connector answers this from its own knowledge of the PSP — whether that PSP reports a
	 * trustworthy amount — and the answer is fixed. Here the CALLER decides whether its own amount gets
	 * verified, so that a test can confirm an order without restating its total and can still reach the
	 * controller's mismatch branch on demand (`check_amount=1` plus `amount` and `currency_id`).
	 *
	 * If you are copying this connector as a template: this is the one method not to copy. Return a
	 * constant. A production connector that let the notification decide whether to check the amount
	 * would accept any payment for any sum. Note the Commerce 2 half has no such switch — there,
	 * applyOutcome checks unconditionally.
	 */
	function requiresAmountCheck() {
		return (KRequest::getInt('check_amount', 0) === 1);
	}

	function getErrorMessage() {
		return (string) KRequest::getString('message', 'callback reported a failed payment');
	}

	/** What the caller gets back. A real PSP matches this byte for byte to decide whether to retry. */
	function getResponseString() {
		return 'OK';
	}

}
