<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\Tax\TaxExemptions;

/**
 * ConfigboxTaxExemption - the name from before the namespaces. Every method forwards to the service TaxExemptions
 * (Rovexo\CbxCore\Pricing\Tax); new code asks for that. What callers always passed (numbers as text, NULL) is cast here,
 * and an exemption goes out as the plain record it always was: {id, certificateNumber, type, typeLabel, reason, region,
 * validFrom, expiresOn, scopeTaxes, note} from find(), get() and describe(), the database row with `expired` from
 * getExpiring().
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxTaxExemption {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const SCOPE_ALL = TaxExemptions::SCOPE_ALL;
	const SCOPE_SECONDARY = TaxExemptions::SCOPE_SECONDARY;
	const EXPIRY_WARN_DAYS = TaxExemptions::EXPIRY_WARN_DAYS;

	/** @see TaxExemptions::isEnabled() */
	public static function isEnabled() {
		return Cbx::get(TaxExemptions::class)->isEnabled();
	}

	/** @see TaxExemptions::getTypeChoices() */
	public static function getTypeChoices() {
		return Cbx::get(TaxExemptions::class)->getTypeChoices();
	}

	/** @see TaxExemptions::getScopeChoices() */
	public static function getScopeChoices() {
		return Cbx::get(TaxExemptions::class)->getScopeChoices();
	}

	/**
	 * @see TaxExemptions::find()
	 * @return object|null The record: the same one each time the same is asked in a request
	 */
	public static function find($customerId, $groupId, $countryCode, $stateId = 0, $date = '') {
		// Today is the empty text alone. Anything else was always taken as the day, also what is no text (NULL)
		$date = ($date === '') ? NULL : (string) $date;
		$exemption = Cbx::get(TaxExemptions::class)->find((int) $customerId, (int) $groupId, (string) $countryCode, (int) $stateId, $date);
		return $exemption ? $exemption->record : NULL;
	}

	/** @see TaxExemptions::customerOfParty() */
	public static function customerOfParty($partyId) {
		return Cbx::get(TaxExemptions::class)->customerOfParty((int) $partyId);
	}

	/**
	 * @see TaxExemptions::get()
	 * @return object|null The record
	 */
	public static function get($id) {
		$exemption = Cbx::get(TaxExemptions::class)->get((int) $id);
		return $exemption ? $exemption->record : NULL;
	}

	/**
	 * @see TaxExemptions::describe()
	 * @return object The record
	 */
	public static function describe($row) {
		// What is no object has no fields to read: the record of an empty row, as before
		return Cbx::get(TaxExemptions::class)->describe(is_object($row) ? $row : new stdClass())->record;
	}

	/** @see TaxExemptions::noteFor() */
	public static function noteFor($certificate, $typeLabel, $region, $scope = self::SCOPE_ALL) {
		// "No region" is the empty text alone. NULL always gave the comma without a region ("Resale,") and still does
		$region = ($region !== '' && (string) $region === '') ? ' ' : (string) $region;
		return Cbx::get(TaxExemptions::class)->noteFor((string) $certificate, (string) $typeLabel, $region, (string) $scope);
	}

	/**
	 * @see TaxExemptions::getExpiring()
	 * @return object[] The database rows, each with `expired`
	 */
	public static function getExpiring() {
		$rows = array();
		foreach (Cbx::get(TaxExemptions::class)->getExpiring() as $exemption) {
			$rows[] = $exemption->record;
		}
		return $rows;
	}

	/** @see TaxExemptions::forget() */
	public static function forget() {
		Cbx::get(TaxExemptions::class)->forget();
	}

	/** @see TaxExemptions::codeList() */
	public static function codeList($list) {
		return Cbx::get(TaxExemptions::class)->codeList((string) $list);
	}

}
