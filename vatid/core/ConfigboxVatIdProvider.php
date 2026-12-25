<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A service that confirms VAT IDs - one kind of the VAT ID check (ConfigboxVatIdValidation).
 *
 * The shipped one is the EU's VIES (vatid/providers/vies/provider.php). A store adds another - the UK's HMRC
 * service, the Swiss UID register - as one folder in its customization directory:
 *
 *   <customization>/vat_id_providers/<key>/provider.php   class ConfigboxVatIdProvider<Key> extends ConfigboxVatIdProvider
 *
 * ConfigboxVatIdValidation::getProviders() finds both; the store's come first, so one that claims a prefix VIES
 * also serves (supportsPrefix()) is asked instead. A provider is asked only for an ID whose shape is right for
 * its prefix when the prefix is an EU one (ConfigboxTaxTreatment::isWellFormedVatId()).
 *
 * @see docs/customization/com_configbox_vat_id_check.md
 */
abstract class ConfigboxVatIdProvider {

	/**
	 * @return string The folder name, lower case - stored with every check it makes (#__cbx_vat_id_check.provider)
	 */
	abstract public function getKey();

	/**
	 * @return string What the back office calls the service ("EU VIES")
	 */
	abstract public function getTitle();

	/**
	 * @param string $prefix The ID's two-letter prefix, as normalised: EL for Greece, XI for Northern Ireland
	 * @return bool Whether this provider can check IDs with this prefix
	 */
	abstract public function supportsPrefix($prefix);

	/**
	 * Asks the service about one VAT ID.
	 *
	 * @param string $prefix          The ID's prefix (EL, XI ...)
	 * @param string $number          The ID without its prefix
	 * @param string $requesterPrefix The store's own VAT ID's prefix, '' when the store has none of a supported country
	 * @param string $requesterNumber The store's own VAT ID without its prefix, '' as above
	 * @return object An answer as newAnswer() makes it: status is one of ConfigboxVatIdValidation::STATUS_*
	 *                (valid, invalid, unavailable, bad_input) - never throw for a service that cannot be reached,
	 *                answer 'unavailable' with an errorCode.
	 */
	abstract public function check($prefix, $number, $requesterPrefix, $requesterNumber);

	/**
	 * An empty answer, filled in by check().
	 *
	 * status             valid | invalid | unavailable | bad_input
	 * errorCode          the service's own code for what went wrong ('' when nothing did)
	 * requestIdentifier  the service's reference for this check - VIES's consultation number; '' when it gives none
	 * name, address      what the service has on record for the ID ('' when it discloses nothing)
	 * requesterRejected  true when the service refused the STORE's VAT ID as requester: the caller asks again without
	 *
	 * @param string $status
	 * @return object
	 */
	public function newAnswer($status = ConfigboxVatIdValidation::STATUS_UNAVAILABLE) {
		$answer = new stdClass();
		$answer->status = $status;
		$answer->errorCode = '';
		$answer->requestIdentifier = '';
		$answer->name = '';
		$answer->address = '';
		$answer->requesterRejected = false;
		return $answer;
	}

}
