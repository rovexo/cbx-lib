<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Store\TimeZones\BrowserZone;
use Rovexo\CbxCore\Store\TimeZones\BuiltInStateZones;
use Rovexo\CbxCore\Store\TimeZones\CustomerZones;
use Rovexo\CbxCore\Store\TimeZones\PlaceZones;
use Rovexo\CbxCore\Store\TimeZones\PostedZone;
use Rovexo\CbxCore\Store\TimeZones\ReaderZone;
use Rovexo\CbxCore\Store\TimeZones\StoreZone;
use Rovexo\CbxCore\Store\TimeZones\ZoneNames;
use Rovexo\CbxCore\Store\TimeZones\ZoneOptions;
use Rovexo\CbxCore\Store\TimeZones\ZoneSelects;

/**
 * Class ConfigboxTimeZoneHelper
 *
 * Which time zone a person sees times in. Everything ConfigBox stores is UTC (PHP writes through
 * KenedoTimeHelper::nowUtc() / getFormattedOnly(), MySQL's session runs at +00:00 - see
 * KenedoDatabase::createDatabaseLink()); a zone only decides how a stored time is SHOWN.
 *
 * The name from before the namespaces: every method forwards to a service in Rovexo\CbxCore\Store\TimeZones,
 * which is where the rules are and what a store replaces (src/Store/TimeZones in the customization folder):
 *
 *   ReaderZone        who reads the request: staff, a customer, a visitor
 *   CustomerZones     a customer's zone: own choice, where they are, the browser, the store
 *   PlaceZones        the zone of a country and state; BuiltInStateZones for countries with several zones
 *   BrowserZone       the browser's zone (the `cbx_tz` cookie, set by configbox/timezone.js, kept in the session)
 *   StoreZone         the store's default zone (Settings, Time zones; empty = the website's zone)
 *   ZoneNames         what a zone name is
 *   ZoneOptions, ZoneSelects, PostedZone   the zones a form offers, its select and what it posted
 *
 * Registered with KenedoTimeHelper as the resolver of the request's output zone (helpers/init.php), so every
 * KenedoTimeHelper::getFormatted() shows the reader's zone without each caller asking.
 *
 * Ids and texts are taken as callers always passed them: a number as text is its number, NULL is nobody. A
 * list or an object where an id or a text belongs is refused (TypeError).
 *
 * Technical doc: docs/technical/com_configbox_time_zones.md
 */
class ConfigboxTimeZoneHelper {

	/** Says that this class only forwards: a copy of it in a store's system_overrides is a customization */
	const CBX_FACADE = true;

	/** The cookie configbox/timezone.js writes the browser's zone into. */
	const COOKIE_NAME = 'cbx_tz';

	/** Where the browser's zone is remembered, so a request without the cookie still knows it. */
	const SESSION_KEY = 'browser_timezone';

	/**
	 * The resolver KenedoTimeHelper asks for the zone of the request's reader.
	 * @return string
	 * @see ReaderZone::getName()
	 */
	public static function getReaderZoneName() {
		return Cbx::get(ReaderZone::class)->getName();
	}

	/**
	 * Back-office staff: the zone in their platform account, else the browser's, else the store's.
	 * @param int|null $platformUserId NULL for the current user
	 * @return string
	 * @see ReaderZone::getStaffZoneName()
	 */
	public static function getStaffZoneName($platformUserId = null) {
		return Cbx::get(ReaderZone::class)->getStaffZoneName(($platformUserId === null || is_array($platformUserId) || is_object($platformUserId)) ? $platformUserId : (int) $platformUserId);
	}

	/**
	 * A customer's zone: their own choice, else where they are (billing state/country), else - only when
	 * they are the one making the request - the browser's, else the store's.
	 *
	 * @param int $cbUserId ConfigBox user id
	 * @param bool $withBrowser TRUE only for the reader of the request (an e-mail's recipient is not)
	 * @return string
	 * @see CustomerZones::getName()
	 */
	public static function getCustomerZoneName($cbUserId, $withBrowser = false) {
		return Cbx::get(CustomerZones::class)->getName((is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId, (bool) $withBrowser);
	}

	/**
	 * The zone of an e-mail's recipient: the customer with that address, else the store's (a shop manager's
	 * address, an invitee without an account yet).
	 * @param string $email
	 * @return string
	 * @see CustomerZones::getNameForEmail()
	 */
	public static function getZoneForEmail($email) {
		return Cbx::get(CustomerZones::class)->getNameForEmail(is_scalar($email) ? (string) $email : '');
	}

	/**
	 * Forget what was resolved in this request - after the customer changed their zone or address.
	 * @see CustomerZones::forget()
	 */
	public static function resetCache() {
		Cbx::get(CustomerZones::class)->forget();
	}

	/**
	 * The store's default zone: Settings, Time zones - or, when that is empty, the website's zone.
	 * @return string
	 * @see StoreZone::getName()
	 */
	public static function getStoreZoneName() {
		return Cbx::get(StoreZone::class)->getName();
	}

	/**
	 * The zone of a place: the state's own zone, else the built-in one for the state, else the country's own
	 * zone, else the country's only zone. '' when nothing decides it.
	 *
	 * @param int $countryId
	 * @param int $stateId
	 * @return string
	 * @see PlaceZones::getZone()
	 */
	public static function getZoneForPlace($countryId, $stateId = 0) {
		return Cbx::get(PlaceZones::class)->getZone(
			(is_array($countryId) || is_object($countryId)) ? $countryId : (int) $countryId,
			(is_array($stateId) || is_object($stateId)) ? $stateId : (int) $stateId
		);
	}

	/**
	 * @param string $countryCode ISO 3166-1 alpha-2
	 * @return string The country's zone if it has exactly one, else ''
	 * @see PlaceZones::getSingleZoneOfCountry()
	 */
	public static function getSingleZoneOfCountry($countryCode) {
		return Cbx::get(PlaceZones::class)->getSingleZoneOfCountry((is_array($countryCode) || is_object($countryCode)) ? $countryCode : (string) $countryCode);
	}

	/**
	 * The browser's zone - from the cookie configbox/timezone.js sets, remembered in the session.
	 * @return string '' when the browser has not told us yet
	 * @see BrowserZone::getName()
	 */
	public static function getBrowserZoneName() {
		return Cbx::get(BrowserZone::class)->getName();
	}

	/**
	 * The zone a form preselects for the current visitor: what the resolution says for them.
	 * @param string $current The value the record already has
	 * @return string
	 * @see ReaderZone::getPreselected()
	 */
	public static function getPreselectedZoneName($current = '') {
		return Cbx::get(ReaderZone::class)->getPreselected(is_string($current) ? $current : '');
	}

	/**
	 * The "Time zone" select for editing an account that exists - in the back office, or the customer's own
	 * profile. An account without a zone of its own keeps "Automatic" until somebody picks one.
	 *
	 * @param string $current The record's own zone ('' or NULL: automatic)
	 * @param string $name
	 * @param string $id
	 * @param string $cssClasses
	 * @param string[] $attributes More HTML attributes of the select (aria-*)
	 * @return string HTML
	 * @see ZoneSelects::getRecordHtml()
	 */
	public static function getRecordSelectHtml($current, $name = 'timezone', $id = 'timezone', $cssClasses = 'form-select', $attributes = array()) {
		return Cbx::get(ZoneSelects::class)->getRecordHtml(
			is_string($current) ? $current : '',
			(string) $name,
			(string) $id,
			(string) $cssClasses,
			(is_array($attributes) || is_object($attributes)) ? $attributes : array()
		);
	}

	/**
	 * The "Time zone" select of an account form (registration, application, invitation, profile), preselected
	 * with what the resolution says for the current visitor - so nobody has to touch it.
	 *
	 * @param string $current The zone the record has already ('' for a new account)
	 * @param string $name
	 * @param string $id
	 * @param string $cssClasses
	 * @param string[] $attributes More HTML attributes of the select (aria-*)
	 * @return string HTML
	 * @see ZoneSelects::getAccountHtml()
	 */
	public static function getAccountSelectHtml($current, $name = 'timezone', $id = 'timezone', $cssClasses = 'form-select', $attributes = array()) {
		return Cbx::get(ZoneSelects::class)->getAccountHtml(
			is_string($current) ? $current : '',
			(string) $name,
			(string) $id,
			(string) $cssClasses,
			(is_array($attributes) || is_object($attributes)) ? $attributes : array()
		);
	}

	/**
	 * @param string $name
	 * @return bool A zone name PHP knows - an IANA name or UTC. Offsets ("+02:00") are refused: they have
	 *              no summer time, so a stored offset would be wrong half of the year.
	 * @see ZoneNames::isValid()
	 */
	public static function isValid($name) {
		return is_string($name) && Cbx::get(ZoneNames::class)->isValid($name);
	}

	/**
	 * The posted zone of a form field, '' when missing or not a zone.
	 * @param string $fieldName
	 * @return string
	 * @see PostedZone::get()
	 */
	public static function getZoneFromRequest($fieldName = 'timezone') {
		return Cbx::get(PostedZone::class)->get((is_array($fieldName) || is_object($fieldName)) ? $fieldName : (string) $fieldName);
	}

	/**
	 * Stores a customer's own zone. '' clears it (back to "decided by where you are").
	 * @param int $cbUserId
	 * @param string $zone
	 * @see CustomerZones::set()
	 */
	public static function setCustomerZone($cbUserId, $zone) {
		Cbx::get(CustomerZones::class)->set((is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId, is_string($zone) ? $zone : '');
	}

	/**
	 * The zone posted with an account form ("timezone"), stored on the customer's record - for the forms that
	 * do not go through the customer model (partner application, company account request, invitation,
	 * registration). Does nothing when the form had no valid zone.
	 * @param int $cbUserId
	 * @param string $fieldName
	 * @see PostedZone::store()
	 */
	public static function storeFromRequest($cbUserId, $fieldName = 'timezone') {
		Cbx::get(PostedZone::class)->store(
			(is_array($cbUserId) || is_object($cbUserId)) ? $cbUserId : (int) $cbUserId,
			(is_array($fieldName) || is_object($fieldName)) ? $fieldName : (string) $fieldName
		);
	}

	/**
	 * Every zone, grouped by region, for a select: region label => [zone name => "City (UTC+01:00)"].
	 * @return array[]
	 * @see ZoneOptions::getGrouped()
	 */
	public static function getZoneOptions() {
		return Cbx::get(ZoneOptions::class)->getGrouped();
	}

	/**
	 * Zone choices as a flat list (zone name => "Europe / Vienna (UTC+01:00)") - for KenedoProperty dropdowns,
	 * which take no option groups.
	 * @return string[]
	 * @see ZoneOptions::getChoices()
	 */
	public static function getZoneChoices() {
		return Cbx::get(ZoneOptions::class)->getChoices();
	}

	/**
	 * The property definition of a "time zone" field of an admin form (store default, country, state,
	 * customer): a searchable dropdown of every zone, empty allowed.
	 *
	 * @param string $name Column
	 * @param string $label
	 * @param string $tooltip
	 * @param string $emptyLabel What the empty choice means on this form
	 * @param int $positionForm
	 * @param string $apiTitle
	 * @param string $apiDescription
	 * @return array
	 * @see ZoneOptions::getPropertyDefinition()
	 */
	public static function getPropertyDefinition($name, $label, $tooltip, $emptyLabel, $positionForm, $apiTitle, $apiDescription) {
		return Cbx::get(ZoneOptions::class)->getPropertyDefinition($name, $label, $tooltip, $emptyLabel, $positionForm, $apiTitle, $apiDescription);
	}

	/**
	 * A searchable "Time zone" select (configbox/timezone.js turns it into a Tom Select), grouped by region.
	 *
	 * @param string $name Field name
	 * @param string $id Element id
	 * @param string $selected Zone to preselect
	 * @param string $cssClasses
	 * @param bool $allowEmpty Offer "decided by where you are" as an empty first option
	 * @param bool $isGuess The preselection is only the store's default: configbox/timezone.js puts the browser's zone in
	 * @param string|null $emptyLabel Text of the empty option (default: "Decided by my address")
	 * @param string[] $attributes More HTML attributes of the select (aria-*)
	 * @return string HTML
	 * @see ZoneSelects::getHtml()
	 */
	public static function getSelectHtml($name, $id, $selected, $cssClasses = 'form-select', $allowEmpty = false, $isGuess = false, $emptyLabel = null, $attributes = array()) {
		return Cbx::get(ZoneSelects::class)->getHtml(
			(string) $name,
			(string) $id,
			is_string($selected) ? $selected : '',
			(string) $cssClasses,
			(bool) $allowEmpty,
			(bool) $isGuess,
			($emptyLabel === null) ? null : (string) $emptyLabel,
			(is_array($attributes) || is_object($attributes)) ? $attributes : array()
		);
	}

	/**
	 * The built-in zone of a state of a country that spans several zones. Matched by ISO 3166-2 code where
	 * the store's state list has one, else by name. '' when the table does not know the state.
	 *
	 * @param string $countryCode ISO 3166-1 alpha-2
	 * @param string $isoCode The state's ISO 3166-2 code (US-NY), may be empty
	 * @param string $name The state's name
	 * @return string
	 * @see BuiltInStateZones::getZone()
	 */
	public static function getBuiltInZoneForState($countryCode, $isoCode, $name) {
		return Cbx::get(BuiltInStateZones::class)->getZone(
			(is_array($countryCode) || is_object($countryCode)) ? $countryCode : (string) $countryCode,
			(is_array($isoCode) || is_object($isoCode)) ? $isoCode : (string) $isoCode,
			(is_array($name) || is_object($name)) ? $name : (string) $name
		);
	}

	/**
	 * @param string $name
	 * @return string Lower case, ASCII letters only - "Moscow City" and "moscow-city" match
	 * @see BuiltInStateZones::normaliseName()
	 */
	public static function normaliseStateName($name) {
		return Cbx::get(BuiltInStateZones::class)->normaliseName((is_array($name) || is_object($name)) ? $name : (string) $name);
	}

	/**
	 * Zones of the states of countries with several zones. Keys: ISO 3166-2 codes (as the US and Canadian
	 * state lists carry them) and normalised names (the other lists have no codes). '*' is the zone for a
	 * state the table does not name - only where most of the country shares one zone.
	 *
	 * @return array[] country code => [state key => zone]
	 * @see BuiltInStateZones::getTable()
	 */
	public static function getBuiltInStateZones() {
		return Cbx::get(BuiltInStateZones::class)->getTable();
	}

}
