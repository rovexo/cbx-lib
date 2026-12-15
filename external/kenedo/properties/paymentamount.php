<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A money amount stored in MINOR units (the payments subsystem's invariant), displayed in majors
 * with its row's currency — "119.00 EUR", not "11900". The column stays a plain integer for
 * storage, API and sorting; only the human-facing cell formats.
 */
class KenedoPropertyPaymentamount extends KenedoPropertyNumber {

	function getCellContentInListingTable($record) {

		$minor = $record->{$this->propertyName};
		if ($minor === null || $minor === '') {
			return '';
		}

		$currency = isset($record->currency) ? (string) $record->currency : '';
		$major = ConfigboxPaymentUrls::toMajorString((int) $minor, $currency);

		return hsc($major.($currency !== '' ? ' '.$currency : ''));

	}

}
