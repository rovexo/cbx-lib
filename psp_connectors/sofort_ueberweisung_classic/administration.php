<?php
function sofort_ueberweisung_classic_get_setting_keys() {
	return array('sofortueberweisung_user_id', 'sofortueberweisung_project_id', 'sofortueberweisung_notification_password', 'sofortueberweisung_project_password');
}

function sofort_ueberweisung_classic_get_title() {
	return 'SOFORT Überweisung Classic';
}

function sofort_ueberweisung_classic_get_product_url() {
	return 'https://www.sofort.com/eng-DE/merchant/products/sofort-ueberweisung/';
}

function sofort_ueberweisung_has_instant_payment_notification() {
	return true;
}

/**
 * The settings that are credentials: stored encrypted on the payment method, never copied onto an
 * order, never printed into the admin page, read at payment time through ConfigboxPaymentSecrets.
 *
 * @return string[]
 */
function sofort_ueberweisung_classic_get_secret_setting_keys() {
	return array(
		'sofortueberweisung_notification_password',
		'sofortueberweisung_project_password',
	);
}
