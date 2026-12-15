<?php
function postfinance_get_setting_keys() {
	return array('psp_id_test','psp_id_production','testmode', 'sha_in_passphrase','sha_out_passphrase');
}

function postfinance_get_title() {
	return 'Postfinance E-Commerce';
}

function postfinance_get_product_url() {
	return 'https://www.postfinance.ch/en/biz/prod/eserv/epay/providing/offer.html';
}

function postfinance_has_instant_payment_notification() {
	return true;
}

/**
 * The settings that are credentials: stored encrypted on the payment method, never copied onto an
 * order, never printed into the admin page, read at payment time through ConfigboxPaymentSecrets.
 *
 * @return string[]
 */
function postfinance_get_secret_setting_keys() {
	return array(
		'sha_in_passphrase',
		'sha_out_passphrase',
	);
}
