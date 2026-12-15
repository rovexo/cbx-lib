<?php
function banktransfer_get_title() {
	return 'Offline bank transaction';
}

function banktransfer_has_instant_payment_notification() {
	return false;
}

/**
 * The settings that are credentials - none: this connector stores no key or password.
 *
 * @return string[]
 */
function banktransfer_get_secret_setting_keys() {
	return array();
}
