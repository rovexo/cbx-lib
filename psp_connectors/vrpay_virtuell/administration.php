<?php
function vrpay_virtuell_get_setting_keys() {
	return array('partner_id','password','brand');
}

function vrpay_virtuell_get_title() {
	return 'VR pay virtuell';
}

function vrpay_virtuell_get_product_url() {
	return 'http://www.vr-pay.de/index.php/ecommerce/vr-pay-virtuell';
}

function vrpay_virtuell_has_instant_payment_notification() {
	return true;
}

/**
 * The settings that are credentials: stored encrypted on the payment method, never copied onto an
 * order, never printed into the admin page, read at payment time through ConfigboxPaymentSecrets.
 *
 * @return string[]
 */
function vrpay_virtuell_get_secret_setting_keys() {
	return array(
		'password',
	);
}
