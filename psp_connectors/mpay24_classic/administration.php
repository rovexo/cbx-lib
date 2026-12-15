<?php
function mpay24_classic_get_setting_keys() {
	return array('merchant_id_test','merchant_id_production','password_test', 'password_production', 'testmode');
}

function mpay24_classic_get_title() {
	return 'mPAY24 Classic';
}

function mpay24_classic_get_product_url() {
	return 'https://www.mpay24.com/web/de/produkte/mpay24-classic.html';
}

function mpay24_classic_has_instant_payment_notification() {
	return true;
}

/**
 * The settings that are credentials: stored encrypted on the payment method, never copied onto an
 * order, never printed into the admin page, read at payment time through ConfigboxPaymentSecrets.
 *
 * @return string[]
 */
function mpay24_classic_get_secret_setting_keys() {
	return array(
		'password_test',
		'password_production',
	);
}
