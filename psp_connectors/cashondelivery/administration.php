<?php
function cashondelivery_get_title() {
	return 'Cash on Delivery';
}

function cashondelivery_has_instant_payment_notification() {
	return true;
}

/**
 * The settings that are credentials - none: this connector stores no key or password.
 *
 * @return string[]
 */
function cashondelivery_get_secret_setting_keys() {
	return array();
}
