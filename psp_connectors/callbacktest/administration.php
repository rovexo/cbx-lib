<?php
/**
 * Callback-test connector — the classic (pre-Commerce-2) half of the same idea: a PSP that confirms
 * payment with an IPN request and needs no external account. It is the counterpart of the Commerce 2
 * `callbacktest` provider and exists for the same reason — the IPN path is the least covered and least
 * reproducible payment path, and every real IPN connector needs a merchant account to exercise.
 *
 * Mind the two-file contract this participates in: `settings.php` renders the admin fields, and the keys
 * listed below are the ones taken from POST and stored on the payment method (and later handed to the
 * IPN object as `$this->settings`).
 *
 * @see IpnCallbacktest
 * @see ConfigboxControllerIPN::processTransactionFeedback()
 */

function callbacktest_get_setting_keys() {
	return array(
		'shared_secret',
		'testmode',
	);
}

function callbacktest_get_title() {
	return 'Test payment by callback';
}

function callbacktest_has_instant_payment_notification() {
	return true;
}

/**
 * The settings that are credentials: stored encrypted on the payment method, never copied onto an
 * order, never printed into the admin page, read at payment time through ConfigboxPaymentSecrets.
 *
 * @return string[]
 */
function callbacktest_get_secret_setting_keys() {
	return array(
		'shared_secret',
	);
}
