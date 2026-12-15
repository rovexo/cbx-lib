<?php
function quickpay_get_setting_keys() {
	return array('merchant','md5secret','testmode');
}

function quickpay_get_title() {
	return 'QuickPay';
}

function quickpay_get_product_url() {
	return 'http://quickpay.net';
}

function quickpay_has_instant_payment_notification() {
	return true;
}

/**
 * The settings that are credentials: stored encrypted on the payment method, never copied onto an
 * order, never printed into the admin page, read at payment time through ConfigboxPaymentSecrets.
 *
 * @return string[]
 */
function quickpay_get_secret_setting_keys() {
	return array(
		'md5secret',
	);
}
