<?php
function wirecard_qpay_get_setting_keys() {
	return array('customer_id_production','secret_production','customer_id_test','secret_test','testmode', 'service_url', 'paymenttype' );
}

function wirecard_qpay_get_title() {
	return 'Wirecard Checkout Page';
}

function wirecard_qpay_get_product_url() {
	return 'https://www.wirecard.at/en/solutions/products/checkout-page/';
}

function wirecard_qpay_has_instant_payment_notification() {
	return true;
}

/**
 * The settings that are credentials: stored encrypted on the payment method, never copied onto an
 * order, never printed into the admin page, read at payment time through ConfigboxPaymentSecrets.
 *
 * @return string[]
 */
function wirecard_qpay_get_secret_setting_keys() {
	return array(
		'secret_test',
		'secret_production',
	);
}
