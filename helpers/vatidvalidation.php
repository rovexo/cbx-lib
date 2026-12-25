<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxVatIdValidation - the ONE VAT ID check of the store: whether a customer's VAT ID is registered for
 * cross-border trade in the EU, asked of the EU's VIES service (vatid/providers/vies), cached, and kept as proof.
 *
 * WHY: a VAT-free intra-Community supply (Article 138 Directive 2006/112/EC) needs a buyer whose VAT ID is valid. A
 * store that cannot show it checked owes the VAT itself. So the exemption is granted only on a VALID answer
 * (ConfigboxTaxTreatment::decide() is told), and the answer - with VIES's consultation number when the check named
 * the store's own VAT ID - is frozen onto every quote and order made with it and printed on its documents.
 *
 * STATUSES (#__cbx_vat_id_check.status, cbx_address.tax_id_validation_status, the documents' vat_id_check_status):
 *   valid        VIES confirmed the ID
 *   invalid      VIES says the ID is not valid (for cross-border trade)
 *   unavailable  no answer: VIES or the member state's service is down or busy (MS_UNAVAILABLE, MS_MAX_CONCURRENT_REQ
 *                ...), or could not be reached. Never "valid": VAT is charged unless the store chose to accept and
 *                flag (setting vat_id_unverified_policy), the document is marked "VAT ID not verified" and the
 *                scheduled job (vatids:recheck) asks again.
 *   bad_input    the ID cannot be right: wrong shape for its country (checked here, no request), or VIES refused it
 *   unsupported  no service checks IDs of this prefix (a Swiss or UK one): nothing to say
 *
 * CACHE: the newest check of an ID is used again while it is young enough - a valid one for `vat_id_check_days`
 * (Settings, default 30), an invalid one for a day, no answer for 15 minutes; older, the ID is asked again. That
 * is also what happens when an order or a quote is placed: a result older than the window is checked again.
 *
 * WHEN IT ASKS: when a customer's VAT ID is stored (classic customer form, Commerce address), when the tax treatment
 * would make a delivery VAT-free and has no young enough result (forExemption()), when a document is frozen
 * (prepareForDocument()), on the admin's "Check the VAT ID again" and in the scheduled job. Only for IDs whose
 * prefix a provider serves and whose shape is right.
 *
 * EXTENDING: providers (getProviders(), ConfigboxVatIdProvider) and two events - see
 * docs/customization/com_configbox_vat_id_check.md:
 *   onConfigboxBeforeVatIdCheck(&$request)  $request: vatId, countryCode, number, requesterVatId, context, force,
 *                                           result (null - set an object as newResult() makes it to answer yourself)
 *   onConfigboxAfterVatIdCheck(&$result)    the result before it is stored and used
 *
 * @see docs/technical/com_configbox_tax_treatment.md
 */
class ConfigboxVatIdValidation {

	const STATUS_VALID       = 'valid';
	const STATUS_INVALID     = 'invalid';
	const STATUS_UNAVAILABLE = 'unavailable';
	const STATUS_BAD_INPUT   = 'bad_input';
	const STATUS_UNSUPPORTED = 'unsupported';
	const STATUS_UNCHECKED   = 'unchecked';

	/** What the store does when a VAT ID cannot be verified (vat_id_unverified_policy). */
	const POLICY_CHARGE = 'charge';
	const POLICY_ACCEPT = 'accept';

	const DEFAULT_DAYS = 30;

	/** How long an answer other than valid is used again, in seconds. */
	const INVALID_KEEP_SECONDS = 86400;
	const UNAVAILABLE_KEEP_SECONDS = 900;

	/** How far back the scheduled job looks for documents whose check found no answer. */
	const RECHECK_DAYS = 60;

	/** The VIES member state prefixes: the EU's, with EL for Greece, and XI for Northern Ireland. */
	const VIES_PREFIXES = array(
		'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'EL', 'HU', 'IE', 'IT', 'LV', 'LT',
		'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'XI',
	);

	/** @var ConfigboxVatIdProvider[]|null */
	protected static $providers = null;

	/** @var object[] The answers this request already has, by normalised ID */
	protected static $memo = array();

	// --- The ID ---------------------------------------------------------------------------------------

	/**
	 * Spaces, dots and dashes out, upper case - the one normaliser, shared with the tax treatment.
	 * @param string $vatId
	 * @return string
	 */
	public static function normalize($vatId) {
		return ConfigboxTaxTreatment::normalizeVatId($vatId);
	}

	/**
	 * @param string $vatId
	 * @return string[] prefix (two letters, '' when the ID starts with none), number (the rest)
	 */
	public static function split($vatId) {
		$vatId = self::normalize($vatId);
		if (preg_match('/^[A-Z]{2}/', $vatId)) {
			return array(substr($vatId, 0, 2), (string) substr($vatId, 2));
		}
		return array('', $vatId);
	}

	/**
	 * @param string $prefix
	 * @return bool Whether VIES checks IDs with this prefix
	 */
	public static function isViesPrefix($prefix) {
		return in_array((string) $prefix, self::VIES_PREFIXES, true);
	}

	/**
	 * An EU VAT ID typed without its country prefix gets the prefix of the customer's country (Greece: EL). An ID
	 * that has a prefix, or a country outside the EU, stays as typed.
	 *
	 * @param string $vatId       As typed
	 * @param string $countryCode ISO alpha-2 of the customer's (billing) country; XI for Northern Ireland
	 * @return string
	 */
	public static function completeWithCountry($vatId, $countryCode) {
		$vatId = trim((string) $vatId);
		$countryCode = strtoupper(trim((string) $countryCode));
		if ($vatId === '' || preg_match('/^[A-Za-z]{2}/', $vatId)) {
			return $vatId;
		}
		$prefix = ConfigboxTaxTreatment::vatPrefixForCountry($countryCode);
		// Austrian IDs begin with U - an ID that starts with a letter other than a prefix is completed too
		return self::isViesPrefix($prefix) ? $prefix.$vatId : $vatId;
	}

	// --- Settings -------------------------------------------------------------------------------------

	/**
	 * @return int How many days a valid answer is used again (Settings: vat_id_check_days)
	 */
	public static function getCacheDays() {
		$days = (int) CbSettings::getInstance()->get('vat_id_check_days');
		return ($days > 0) ? min($days, 365) : self::DEFAULT_DAYS;
	}

	/**
	 * @return string charge | accept - what happens when a VAT ID cannot be verified (Settings: vat_id_unverified_policy)
	 */
	public static function getUnverifiedPolicy() {
		return (CbSettings::getInstance()->get('vat_id_unverified_policy') === self::POLICY_ACCEPT) ? self::POLICY_ACCEPT : self::POLICY_CHARGE;
	}

	/**
	 * @return string[] The policies with their labels, for the setting
	 */
	public static function getPolicyChoices() {
		return array(
			self::POLICY_CHARGE => KText::_('VAT_ID_POLICY_CHARGE', 'Charge VAT and mark the order (recommended)'),
			self::POLICY_ACCEPT => KText::_('VAT_ID_POLICY_ACCEPT', 'Leave VAT out and mark the order'),
		);
	}

	// --- Checking -------------------------------------------------------------------------------------

	/**
	 * The answer for a VAT ID: the newest stored one while it is young enough (see the class comment), else a new
	 * check. The answer is stored either way.
	 *
	 * @param string $vatId
	 * @param string $context What asked (address, customer, order, quote, price, recheck, admin) - stored with it
	 * @param bool   $force   Ask again even when a young enough answer is there
	 * @return object|null see newResult(); null for an empty ID
	 */
	public static function check($vatId, $context = '', $force = false) {

		$vatId = self::normalize($vatId);
		if ($vatId === '') {
			return null;
		}

		if (!$force) {
			if (isset(self::$memo[$vatId])) {
				return self::$memo[$vatId];
			}
			$known = self::getFreshResult($vatId);
			if ($known) {
				return self::$memo[$vatId] = $known;
			}
		}

		list($prefix, $number) = self::split($vatId);

		$result = self::newResult($vatId);
		$result->context = (string) $context;

		$provider = ($prefix !== '') ? self::getProviderFor($prefix) : null;

		if ($provider === null) {
			$result->status = self::STATUS_UNSUPPORTED;
			return self::$memo[$vatId] = $result;
		}

		// An EU ID of the wrong shape is wrong without asking - VIES would answer INVALID_INPUT
		if (self::isViesPrefix($prefix) && !ConfigboxTaxTreatment::isWellFormedVatId($vatId)) {
			$result->status = self::STATUS_BAD_INPUT;
			$result->provider = $provider->getKey();
			return self::$memo[$vatId] = $result;
		}

		$requester = self::getRequesterVatId($provider);

		$request = new stdClass();
		$request->vatId = $vatId;
		$request->countryCode = $prefix;
		$request->number = $number;
		$request->requesterVatId = $requester;
		$request->context = (string) $context;
		$request->force = (bool) $force;
		$request->result = null;
		KenedoObserver::triggerEvent('onConfigboxBeforeVatIdCheck', array(&$request));

		if (is_object($request->result)) {
			$result = $request->result;
		}
		else {
			$result = self::ask($provider, $result, $prefix, $number, (string) $request->requesterVatId);
		}

		KenedoObserver::triggerEvent('onConfigboxAfterVatIdCheck', array(&$result));

		self::store($result);

		return self::$memo[$vatId] = $result;
	}

	/**
	 * One request to the provider - again without the store's VAT ID when the service refused that as requester.
	 *
	 * @param ConfigboxVatIdProvider $provider
	 * @param object $result     newResult(), filled in here
	 * @param string $prefix
	 * @param string $number
	 * @param string $requester  The store's VAT ID, '' for none
	 * @return object
	 */
	protected static function ask($provider, $result, $prefix, $number, $requester) {

		list($requesterPrefix, $requesterNumber) = ($requester !== '') ? self::split($requester) : array('', '');

		try {
			$answer = $provider->check($prefix, $number, $requesterPrefix, $requesterNumber);
			if ($answer->requesterRejected && $requester !== '') {
				KLog::log('VAT ID check: '.$provider->getKey().' refused the store\'s own VAT ID "'.$requester.'" as requester. Asked without it - there is no consultation number. Check the VAT ID in Store Information.', 'warning');
				$requester = '';
				$answer = $provider->check($prefix, $number, '', '');
			}
		}
		catch (Throwable $e) {
			KLog::log('VAT ID check: provider '.$provider->getKey().' failed: '.$e->getMessage(), 'error');
			$answer = $provider->newAnswer(self::STATUS_UNAVAILABLE);
			$answer->errorCode = 'PROVIDER_ERROR';
		}

		$valid = array(self::STATUS_VALID, self::STATUS_INVALID, self::STATUS_UNAVAILABLE, self::STATUS_BAD_INPUT);
		$result->status = in_array($answer->status, $valid, true) ? $answer->status : self::STATUS_UNAVAILABLE;
		$result->provider = $provider->getKey();
		$result->errorCode = (string) $answer->errorCode;
		$result->requestIdentifier = (string) $answer->requestIdentifier;
		$result->requesterVatId = $requester;
		$result->traderName = mb_substr((string) $answer->name, 0, 255);
		$result->traderAddress = (string) $answer->address;

		return $result;
	}

	/**
	 * The newest stored answer for an ID, when it is still young enough to be used again.
	 *
	 * @param string $vatId
	 * @return object|null see newResult()
	 */
	public static function getFreshResult($vatId) {

		$latest = self::getLatestResult($vatId);
		if (!$latest) {
			return null;
		}

		$age = time() - strtotime($latest->checkedAt.' UTC');

		switch ($latest->status) {
			case self::STATUS_VALID:
				$keep = self::getCacheDays() * 86400;
				break;
			case self::STATUS_UNAVAILABLE:
				$keep = self::UNAVAILABLE_KEEP_SECONDS;
				break;
			default:
				$keep = self::INVALID_KEEP_SECONDS;
		}

		if ($age > $keep) {
			return null;
		}

		$latest->fromCache = true;
		return $latest;
	}

	/**
	 * The newest stored answer for an ID, however old.
	 *
	 * @param string $vatId
	 * @return object|null see newResult()
	 */
	public static function getLatestResult($vatId) {

		$vatId = self::normalize($vatId);
		if ($vatId === '') {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_vat_id_check` WHERE `vat_id` = :vatId ORDER BY `checked_at` DESC, `id` DESC LIMIT 1", array('vatId' => $vatId));
		$row = $db->loadObject();

		return $row ? self::resultFromRow($row) : null;
	}

	/**
	 * @param int $checkId #__cbx_vat_id_check id
	 * @return object|null see newResult()
	 */
	public static function getResult($checkId) {
		if (!(int) $checkId) {
			return null;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_vat_id_check` WHERE `id` = :id", array('id' => (int) $checkId));
		$row = $db->loadObject();
		return $row ? self::resultFromRow($row) : null;
	}

	/**
	 * An empty result.
	 *
	 * id                 #__cbx_vat_id_check id, 0 when it was not stored (unsupported, bad shape)
	 * vatId              the ID, normalised; countryCode its prefix (EL, XI ...), number the rest
	 * provider           the provider's key ('' when none checks the prefix)
	 * status             see the class comment
	 * errorCode          the service's code for a failed check
	 * requestIdentifier  VIES's consultation number ('' when the check did not name the store's VAT ID)
	 * requesterVatId     the store's VAT ID the check named
	 * traderName, traderAddress  what VIES has on record ('' when the member state discloses nothing)
	 * checkedAt          UTC, Y-m-d H:i:s
	 * context            what asked
	 * fromCache          true when this is a stored answer used again
	 *
	 * @param string $vatId
	 * @return object
	 */
	public static function newResult($vatId) {
		list($prefix, $number) = self::split($vatId);
		$result = new stdClass();
		$result->id = 0;
		$result->vatId = self::normalize($vatId);
		$result->countryCode = $prefix;
		$result->number = $number;
		$result->provider = '';
		$result->status = self::STATUS_UNCHECKED;
		$result->errorCode = '';
		$result->requestIdentifier = '';
		$result->requesterVatId = '';
		$result->traderName = '';
		$result->traderAddress = '';
		$result->checkedAt = gmdate('Y-m-d H:i:s');
		$result->context = '';
		$result->fromCache = false;
		return $result;
	}

	protected static function resultFromRow($row) {
		$result = self::newResult($row->vat_id);
		$result->id = (int) $row->id;
		$result->countryCode = (string) $row->country_code;
		$result->provider = (string) $row->provider;
		$result->status = (string) $row->status;
		$result->errorCode = (string) $row->error_code;
		$result->requestIdentifier = (string) $row->request_identifier;
		$result->requesterVatId = (string) $row->requester_vat_id;
		$result->traderName = (string) $row->trader_name;
		$result->traderAddress = (string) $row->trader_address;
		$result->checkedAt = (string) $row->checked_at;
		$result->context = (string) $row->context;
		return $result;
	}

	protected static function store($result) {

		$row = new stdClass();
		$row->vat_id = mb_substr($result->vatId, 0, 32);
		$row->country_code = mb_substr($result->countryCode, 0, 2);
		$row->provider = mb_substr($result->provider, 0, 32);
		$row->status = $result->status;
		$row->error_code = ($result->errorCode !== '') ? mb_substr($result->errorCode, 0, 64) : null;
		$row->request_identifier = ($result->requestIdentifier !== '') ? mb_substr($result->requestIdentifier, 0, 64) : null;
		$row->requester_vat_id = ($result->requesterVatId !== '') ? mb_substr($result->requesterVatId, 0, 32) : null;
		$row->trader_name = ($result->traderName !== '') ? $result->traderName : null;
		$row->trader_address = ($result->traderAddress !== '') ? $result->traderAddress : null;
		$row->context = ($result->context !== '') ? mb_substr($result->context, 0, 32) : null;
		$row->checked_at = $result->checkedAt;

		try {
			$db = KenedoPlatform::getDb();
			$db->insertObject('#__cbx_vat_id_check', $row);
			$result->id = (int) $db->insertid();
		}
		catch (Exception $e) {
			// The answer stands for this request; only the proof is missing - say so in the log
			KLog::log('VAT ID check: the result for '.$result->vatId.' could not be stored: '.$e->getMessage(), 'error');
		}

		// A new answer for this ID can change a VAT-free delivery: getTaxRate() asks the treatment again
		ConfigboxPrices::forgetTaxRates();
	}

	/**
	 * The store's own VAT ID (Store Information), for a qualified check: only one the provider serves and of the right
	 * shape. '' for none - the check is made without it, and VIES gives no consultation number.
	 *
	 * @param ConfigboxVatIdProvider $provider
	 * @return string
	 */
	protected static function getRequesterVatId($provider) {
		$store = ConfigboxStoreHelper::getStoreRecord();
		$vatId = $store ? self::normalize((string) $store->shopuid) : '';
		list($prefix) = self::split($vatId);
		if ($prefix === '' || !$provider->supportsPrefix($prefix)) {
			return '';
		}
		if (self::isViesPrefix($prefix) && !ConfigboxTaxTreatment::isWellFormedVatId($vatId)) {
			return '';
		}
		return $vatId;
	}

	// --- Providers ------------------------------------------------------------------------------------

	/**
	 * The store's providers (<customization>/vat_id_providers/<key>/provider.php) first, then the shipped ones
	 * (vatid/providers/<key>/provider.php). Class ConfigboxVatIdProvider<Key>.
	 *
	 * @return ConfigboxVatIdProvider[] keyed by provider key
	 */
	public static function getProviders() {

		if (self::$providers !== null) {
			return self::$providers;
		}

		self::$providers = array();

		$dirs = array(
			KenedoPlatform::p()->getDirCustomization().'/vat_id_providers',
			KenedoPlatform::p()->getComponentDir('com_configbox').'/vatid/providers',
		);

		foreach ($dirs as $base) {

			if (!is_dir($base)) {
				continue;
			}

			foreach (scandir($base) as $key) {

				if ($key[0] === '.' || isset(self::$providers[$key]) || !is_file($base.'/'.$key.'/provider.php')) {
					continue;
				}

				$className = 'ConfigboxVatIdProvider'.ucfirst($key);
				if (!class_exists($className)) {
					require_once($base.'/'.$key.'/provider.php');
				}

				if (class_exists($className) && is_subclass_of($className, 'ConfigboxVatIdProvider')) {
					self::$providers[$key] = new $className();
				}
				else {
					KLog::log('VAT ID check: provider folder "'.$key.'" has no class '.$className.' extending ConfigboxVatIdProvider.', 'error');
				}
			}
		}

		return self::$providers;
	}

	/**
	 * @param string $prefix
	 * @return ConfigboxVatIdProvider|null The first provider that serves the prefix
	 */
	public static function getProviderFor($prefix) {
		foreach (self::getProviders() as $provider) {
			if ($provider->supportsPrefix($prefix)) {
				return $provider;
			}
		}
		return null;
	}

	/**
	 * Forgets the answers of this request and the providers found (tests, the CLI after a change).
	 */
	public static function reset() {
		self::$memo = array();
		self::$providers = null;
		ConfigboxPrices::forgetTaxRates();
	}

	// --- The tax treatment ----------------------------------------------------------------------------

	/**
	 * What the tax treatment needs to grant an intra-Community exemption for this ID: the answer (checked now when
	 * there is no young enough one) and whether the exemption may be granted on it.
	 *
	 * Called by ConfigboxTaxTreatment only when the delivery would be VAT-free with a valid ID - so a domestic
	 * customer's or a consumer's ID is never sent anywhere.
	 *
	 * @param string $vatId
	 * @return object see describe()
	 */
	public static function forExemption($vatId) {
		return self::describe(self::check($vatId, 'tax'));
	}

	/**
	 * A check as the tax treatment and the screens read it.
	 *
	 * status, ref (consultation number), checkedAt (UTC), name, address, checkId, vatId - from the result;
	 * accepted     whether the exemption may be granted: valid, or no answer with the policy "accept and flag"
	 * notVerified  nobody could tell: VIES did not answer (or was not asked). An ID VIES rejects is known to be
	 *              wrong - not "not verified" - and pays VAT without a flag or a re-check
	 *
	 * @param object|null $result see newResult()
	 * @return object
	 */
	public static function describe($result) {

		$status = $result ? (string) $result->status : self::STATUS_UNCHECKED;

		$check = new stdClass();
		$check->vatId = $result ? $result->vatId : '';
		$check->status = $status;
		$check->ref = $result ? (string) $result->requestIdentifier : '';
		$check->checkedAt = ($result && $result->id) ? (string) $result->checkedAt : '';
		$check->name = $result ? (string) $result->traderName : '';
		$check->address = $result ? (string) $result->traderAddress : '';
		$check->checkId = $result ? (int) $result->id : 0;
		$check->provider = $result ? (string) $result->provider : '';
		$check->accepted = ($status === self::STATUS_VALID)
			|| (in_array($status, array(self::STATUS_UNAVAILABLE, self::STATUS_UNCHECKED), true) && self::getUnverifiedPolicy() === self::POLICY_ACCEPT);
		$check->notVerified = in_array($status, array(self::STATUS_UNAVAILABLE, self::STATUS_UNCHECKED), true);

		return $check;
	}

	/**
	 * The check a frozen document was made with, as describe() gives it; null when it has none recorded.
	 *
	 * @param string $docType quote | order (Commerce) | classic (#__cbcheckout_order_records)
	 * @param int    $docId
	 * @return object|null
	 */
	public static function getDocumentCheck($docType, $docId) {

		$table = self::documentTable($docType);
		if ($table === '' || !(int) $docId) {
			return null;
		}

		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `vat_id_check_id`, `vat_id_check_status`, `vat_id_check_ref`, `vat_id_checked_at`, `vat_id_not_verified` FROM `".$table."` WHERE `id` = :id", array('id' => (int) $docId));
			$row = $db->loadObject();
		}
		catch (Exception $e) {
			// Before the update that adds the columns
			return null;
		}

		if (!$row || $row->vat_id_check_status === null) {
			return null;
		}

		$result = (int) $row->vat_id_check_id ? self::getResult((int) $row->vat_id_check_id) : null;

		$check = self::describe($result);
		$check->status = (string) $row->vat_id_check_status;
		$check->ref = (string) $row->vat_id_check_ref;
		$check->checkedAt = (string) $row->vat_id_checked_at;
		$check->notVerified = ((int) $row->vat_id_not_verified === 1);
		$check->accepted = ($check->status === self::STATUS_VALID);
		return $check;
	}

	/**
	 * The columns a document keeps of the check its treatment was decided with (its vatIdCheck) - all NULL / 0 when
	 * the treatment needed none.
	 *
	 * @param object $treatment ConfigboxTaxTreatment's answer
	 * @return array column => value
	 */
	public static function getDocumentColumns($treatment) {
		$check = (isset($treatment->vatIdCheck) && is_object($treatment->vatIdCheck)) ? $treatment->vatIdCheck : null;
		return array(
			'vat_id_check_id'     => ($check && $check->checkId) ? (int) $check->checkId : null,
			'vat_id_check_status' => $check ? (string) $check->status : null,
			'vat_id_check_ref'    => ($check && $check->ref !== '') ? (string) $check->ref : null,
			'vat_id_checked_at'   => ($check && $check->checkedAt !== '') ? (string) $check->checkedAt : null,
			'vat_id_not_verified' => ($check && $check->notVerified) ? 1 : 0,
		);
	}

	/**
	 * Records on a document the check its treatment was decided with.
	 *
	 * @param string $docType quote | order | classic
	 * @param int    $docId
	 * @param object $treatment
	 */
	public static function recordOnDocument($docType, $docId, $treatment) {

		$table = self::documentTable($docType);
		if ($table === '' || !(int) $docId || !ConfigboxUpdateHelper::tableFieldExists($table, 'vat_id_check_status')) {
			return;
		}

		$columns = self::getDocumentColumns($treatment);
		$sets = array();
		foreach (array_keys($columns) as $column) {
			$sets[] = '`'.$column.'` = :'.$column;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `".$table."` SET ".implode(', ', $sets)." WHERE `id` = :id", $columns + array('id' => (int) $docId));
		$db->query();
	}

	/**
	 * The properties of a Commerce quote or order that keep its VAT ID check - invisible, written when the document is
	 * frozen and by a re-check, never by the form. For ConfigboxModelQuote and ConfigboxModelSalesOrder.
	 *
	 * @param string $docWord quote | order - for the API descriptions
	 * @param int    $position The first form position (five are used, one apart)
	 * @return array[] property definitions keyed by name
	 */
	public static function getDocumentPropertyDefinitions($docWord, $position) {

		$statuses = '`valid` (VIES confirmed the VAT ID), `invalid`, `unavailable` (VIES did not answer - VAT charged unless the store accepts and flags; checked again by the scheduled job), `bad_input` (not shaped as a VAT ID of its country), `unsupported` (no service checks IDs of that country), `unchecked`';

		return array(
			'vat_id_check_status' => array(
				'name' => 'vat_id_check_status', 'nullable' => true, 'dataType' => 'varchar(16)',
				'label' => KText::_('VAT_ID_CHECK_LABEL_STATUS', 'VAT ID check'),
				'type' => 'dropdown', 'choices' => self::getStatusLabels(),
				'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => $position,
				'apiTitle' => 'VAT ID check',
				'apiDescription' => 'What the VIES check of the buyer\'s VAT ID said when the '.$docWord.' was taxed: '.$statuses.'. Null when the '.$docWord.' needed no check (no intra-Community exemption was in question).',
			),
			'vat_id_check_ref' => array(
				'name' => 'vat_id_check_ref', 'nullable' => true, 'dataType' => 'varchar(64)',
				'label' => KText::_('VAT_ID_CHECK_LABEL_REF', 'Consultation number'),
				'type' => 'string', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => $position + 1,
				'apiTitle' => 'VIES consultation number',
				'apiDescription' => 'The consultation number (requestIdentifier) VIES gave for the check - the proof that it was made. Only a check that named the store\'s own VAT ID gets one; null otherwise.',
			),
			'vat_id_checked_at' => array(
				'name' => 'vat_id_checked_at', 'nullable' => true, 'dataType' => 'datetime',
				'label' => KText::_('VAT_ID_CHECK_LABEL_DATE', 'Checked on'),
				'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => $position + 2,
				'apiTitle' => 'VAT ID checked at',
				'apiDescription' => 'When the VIES check was made (UTC).',
			),
			'vat_id_not_verified' => array(
				'name' => 'vat_id_not_verified', 'nullable' => false, 'dataType' => 'tinyint unsigned',
				'label' => KText::_('VAT_ID_CHECK_LABEL_NOT_VERIFIED', 'VAT ID not verified'),
				'type' => 'boolean', 'default' => 0, 'required' => 0, 'invisible' => true, 'positionForm' => $position + 3,
				'apiTitle' => 'VAT ID not verified',
				'apiDescription' => 'True when the '.$docWord.' would have been a VAT-free intra-Community supply but VIES did not confirm the VAT ID when it was made. VAT was charged - unless the store\'s policy is to accept and flag. Stays true after a later re-check confirms the ID: the '.$docWord.' was made without the confirmation.',
			),
			'vat_id_check_id' => array(
				'name' => 'vat_id_check_id', 'nullable' => true, 'dataType' => 'int unsigned', 'signed' => false,
				'label' => KText::_('VAT_ID_CHECK_LABEL_ID', 'VAT ID check record'),
				// A number field: the form posts the hidden field empty, which must be stored as NULL - a string
				// field passed '' on and the strict connection refused the order's save.
				'type' => 'number', 'numberType' => 'integer', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => $position + 4,
				'apiTitle' => 'VAT ID check record',
				'apiDescription' => 'The stored check (the name and address VIES has on record are kept there). Engine-owned.',
			),
		);
	}

	protected static function documentTable($docType) {
		switch ((string) $docType) {
			case 'quote':
				return '#__cbx_quote';
			case 'order':
				return '#__cbx_order';
			case 'classic':
				return '#__cbcheckout_order_records';
		}
		return '';
	}

	// --- Addresses and documents ----------------------------------------------------------------------

	/**
	 * Checks a Commerce address's VAT ID and writes the answer onto it (tax_id_validation_*). An address without a VAT
	 * ID has its columns cleared. Only for a store under the EU rules.
	 *
	 * @param int  $addressId
	 * @param bool $force Ask again even when a young enough answer is there
	 * @return object|null The result (see newResult()), null when there was nothing to check
	 */
	public static function refreshAddress($addressId, $force = false) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `tax_id`, `country_code` FROM `#__cbx_address` WHERE `id` = :id", array('id' => (int) $addressId));
		$address = $db->loadObject();

		if (!$address) {
			return null;
		}

		$vatId = trim((string) $address->tax_id);
		$result = ($vatId !== '' && ConfigboxTaxTreatment::storeAppliesEuRules()) ? self::check($vatId, 'address', $force) : null;

		$columns = array(
			'tax_id_validation_status'   => $result ? (string) $result->status : null,
			'tax_id_validated_at'        => ($result && $result->id) ? (string) $result->checkedAt : null,
			'tax_id_validation_ref'      => ($result && $result->requestIdentifier !== '') ? (string) $result->requestIdentifier : null,
			'tax_id_validation_check_id' => ($result && $result->id) ? (int) $result->id : null,
			'tax_id_validation_name'     => ($result && $result->traderName !== '') ? (string) $result->traderName : null,
		);

		if (!ConfigboxUpdateHelper::tableFieldExists('#__cbx_address', 'tax_id_validation_check_id')) {
			unset($columns['tax_id_validation_check_id'], $columns['tax_id_validation_name']);
		}

		$sets = array();
		foreach (array_keys($columns) as $column) {
			$sets[] = '`'.$column.'` = :'.$column;
		}
		$db->setPreparedQuery("UPDATE `#__cbx_address` SET ".implode(', ', $sets)." WHERE `id` = :id", $columns + array('id' => (int) $addressId));
		$db->query();

		return $result;
	}

	/**
	 * Before a Commerce document is frozen: the VAT ID it will be taxed with is checked now when its answer is older
	 * than the window, and the addresses get the answer - so the snapshot and the decision carry it. Outside the
	 * document's transaction, so a slow service holds no locks.
	 *
	 * @param object $spec Commerce2FreezeService::freeze()'s spec (billingAddressId, shippingAddressId, customerPartyId)
	 */
	public static function prepareForDocument($spec) {

		if (!ConfigboxTaxTreatment::storeAppliesEuRules()) {
			return;
		}

		try {
			$addressIds = array_filter(array(
				isset($spec->billingAddressId) ? (int) $spec->billingAddressId : 0,
				isset($spec->shippingAddressId) ? (int) $spec->shippingAddressId : 0,
			));
			$hasAddressVatId = false;
			foreach (array_unique($addressIds) as $addressId) {
				if (self::refreshAddress($addressId)) {
					$hasAddressVatId = true;
				}
			}
			if (!$hasAddressVatId && !empty($spec->customerPartyId)) {
				$vatId = ConfigboxTaxTreatment::getCustomerVatId((int) $spec->customerPartyId);
				if ($vatId !== '') {
					self::check($vatId, 'document');
				}
			}
		}
		catch (Exception $e) {
			// The decision checks again itself; this is only the early, lock-free attempt
			KLog::log('VAT ID check before freezing a document failed: '.$e->getMessage(), 'error');
		}
	}

	/**
	 * Checks the VAT ID of a document again (the admin's button, the scheduled job) and records the answer on it.
	 * The document's tax stays as it was made: a placed order is not taxed again.
	 *
	 * @param string $docType quote | order | classic
	 * @param int    $docId
	 * @param string $context
	 * @return object|null see describe(); null when the document has no VAT ID
	 */
	public static function recheckDocument($docType, $docId, $context = 'admin') {

		$vatId = self::getDocumentVatId($docType, (int) $docId);
		if ($vatId === '') {
			return null;
		}

		$result = self::check($vatId, $context, true);
		$check = self::describe($result);

		$table = self::documentTable($docType);
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `".$table."` SET `vat_id_check_id` = :checkId, `vat_id_check_status` = :status,
				`vat_id_check_ref` = :ref, `vat_id_checked_at` = :checkedAt
			WHERE `id` = :id", array(
				'checkId' => $check->checkId ?: null,
				'status' => $check->status,
				'ref' => ($check->ref !== '') ? $check->ref : null,
				'checkedAt' => ($check->checkedAt !== '') ? $check->checkedAt : null,
				'id' => (int) $docId,
			));
		$db->query();

		KenedoObserver::triggerEvent('onConfigboxVatIdDocumentRechecked', array($docType, (int) $docId, $check));

		return $check;
	}

	/**
	 * The VAT ID a document was taxed with.
	 *
	 * @param string $docType quote | order | classic
	 * @param int    $docId
	 * @return string normalised, '' for none
	 */
	public static function getDocumentVatId($docType, $docId) {

		if ($docType === 'classic') {
			$address = ConfigboxUserHelper::getOrderAddress((int) $docId, false, false);
			return $address ? self::normalize((string) $address->vat_number) : '';
		}

		if ($docType === 'quote') {
			return self::normalize(ConfigboxTaxTreatment::forQuote((int) $docId)->buyerVatId);
		}

		if ($docType === 'order') {
			return self::normalize(ConfigboxTaxTreatment::forSalesOrder((int) $docId)->buyerVatId);
		}

		return '';
	}

	/**
	 * The scheduled job: documents whose check got no answer are asked about again, one request per VAT ID.
	 *
	 * @param int         $limit   At most this many VAT IDs per run
	 * @param string|null $trigger see ConfigboxScheduledJobsHelper
	 * @return array checked (VAT IDs asked), documents (updated), valid, invalid, unavailable
	 */
	public static function recheckPending($limit = 50, $trigger = null) {

		$startedAt = ConfigboxScheduledJobsHelper::recordStart(ConfigboxScheduledJobsHelper::JOB_VAT_ID_RECHECK, $trigger);
		$report = array('checked' => 0, 'documents' => 0, 'valid' => 0, 'invalid' => 0, 'unavailable' => 0);

		// Switched off (Settings, Legal and tax: "VAT-free sales to businesses in other EU countries"): nothing to
		// recheck - no exemption depends on an answer. The stored results stay on their documents.
		if (!ConfigboxComplianceRules::isFeatureOn('eu_b2b_exemption')) {
			ConfigboxScheduledJobsHelper::recordFinish(ConfigboxScheduledJobsHelper::JOB_VAT_ID_RECHECK, $trigger, $startedAt, 'done', $report);
			return $report;
		}

		try {

			$since = gmdate('Y-m-d H:i:s', time() - self::RECHECK_DAYS * 86400);
			$byVatId = array();

			foreach (self::getPendingDocuments($since) as $doc) {
				$vatId = self::getDocumentVatId($doc['type'], $doc['id']);
				if ($vatId !== '') {
					$byVatId[$vatId][] = $doc;
				}
			}

			foreach (array_slice($byVatId, 0, max(1, (int) $limit), true) as $vatId => $docs) {
				$report['checked']++;
				$check = null;
				foreach ($docs as $doc) {
					// One request per ID: the first document asks, the others use its answer
					$check = ($check === null) ? self::recheckDocument($doc['type'], $doc['id'], 'recheck') : self::recordRecheck($doc, $check);
					$report['documents']++;
				}
				if ($check && isset($report[$check->status])) {
					$report[$check->status]++;
				}
			}

		}
		catch (Exception $e) {
			ConfigboxScheduledJobsHelper::recordFinish(ConfigboxScheduledJobsHelper::JOB_VAT_ID_RECHECK, $trigger, $startedAt, 'failed', $report);
			throw $e;
		}

		ConfigboxScheduledJobsHelper::recordFinish(ConfigboxScheduledJobsHelper::JOB_VAT_ID_RECHECK, $trigger, $startedAt, 'done', $report);

		return $report;
	}

	protected static function recordRecheck($doc, $check) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `".self::documentTable($doc['type'])."` SET `vat_id_check_id` = :checkId, `vat_id_check_status` = :status,
				`vat_id_check_ref` = :ref, `vat_id_checked_at` = :checkedAt WHERE `id` = :id", array(
				'checkId' => $check->checkId ?: null, 'status' => $check->status, 'ref' => ($check->ref !== '') ? $check->ref : null,
				'checkedAt' => ($check->checkedAt !== '') ? $check->checkedAt : null, 'id' => (int) $doc['id']));
		$db->query();
		return $check;
	}

	/**
	 * Documents whose VAT ID check got no answer, made since $since.
	 *
	 * @param string $since UTC
	 * @return array[] type, id
	 */
	public static function getPendingDocuments($since) {

		$db = KenedoPlatform::getDb();
		$found = array();

		$sources = array(
			'quote'   => array('#__cbx_quote', 'created_at'),
			'order'   => array('#__cbx_order', 'created_at'),
			'classic' => array('#__cbcheckout_order_records', 'created_on'),
		);

		foreach ($sources as $type => $source) {
			if (!ConfigboxUpdateHelper::tableFieldExists($source[0], 'vat_id_check_status')) {
				continue;
			}
			$db->setPreparedQuery("SELECT `id` FROM `".$source[0]."` WHERE `vat_id_check_status` = :status AND `".$source[1]."` >= :since ORDER BY `id`",
				array('status' => self::STATUS_UNAVAILABLE, 'since' => $since));
			foreach ((array) $db->loadResultList() as $id) {
				$found[] = array('type' => $type, 'id' => (int) $id);
			}
		}

		return $found;
	}

	/**
	 * How many quotes and orders of the last 30 days were made with a VAT ID that could not be verified - the
	 * dashboard's notice.
	 *
	 * @return int[] quote, order, classic
	 */
	public static function countUnverifiedDocuments() {

		$db = KenedoPlatform::getDb();
		$since = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
		$counts = array('quote' => 0, 'order' => 0, 'classic' => 0);

		$sources = array(
			'quote'   => array('#__cbx_quote', 'created_at'),
			'order'   => array('#__cbx_order', 'created_at'),
			'classic' => array('#__cbcheckout_order_records', 'created_on'),
		);

		foreach ($sources as $type => $source) {
			if (!ConfigboxUpdateHelper::tableFieldExists($source[0], 'vat_id_not_verified')) {
				continue;
			}
			$db->setPreparedQuery("SELECT COUNT(*) FROM `".$source[0]."` WHERE `vat_id_not_verified` = 1 AND `vat_id_check_status` <> :valid AND `".$source[1]."` >= :since",
				array('valid' => self::STATUS_VALID, 'since' => $since));
			$counts[$type] = (int) $db->loadResult();
		}

		return $counts;
	}

	/**
	 * Whether the service failed the last checks in a row - the dashboard's warning that it cannot be reached.
	 *
	 * @param int $inARow
	 * @return bool
	 */
	public static function serviceLooksUnreachable($inARow = 3) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `status` FROM `#__cbx_vat_id_check` WHERE `checked_at` >= :since AND `status` IN (:statuses) ORDER BY `checked_at` DESC, `id` DESC LIMIT ".(int) $inARow,
			array('since' => gmdate('Y-m-d H:i:s', time() - 86400), 'statuses' => array(self::STATUS_VALID, self::STATUS_INVALID, self::STATUS_UNAVAILABLE)));
		$statuses = (array) $db->loadResultList();
		return count($statuses) >= $inARow && count(array_unique($statuses)) === 1 && reset($statuses) === self::STATUS_UNAVAILABLE;
	}

	// --- Words ----------------------------------------------------------------------------------------

	/**
	 * Whether the name VIES has for the ID looks like the customer's company name - a hint for the admin only. True
	 * also when VIES discloses no name (Germany never does) or there is no company name to compare.
	 *
	 * @param string $viesName
	 * @param string $companyName
	 * @return bool
	 */
	public static function nameMatches($viesName, $companyName) {

		$simplify = function ($name) {
			$name = mb_strtolower(trim((string) $name));
			$name = preg_replace('/\b(gmbh|ag|kg|ohg|ug|mbh|co|sarl|sas|sa|srl|spa|bv|nv|ltd|limited|plc|oy|ab|as|aps|sp\s*z\s*o\s*o|s\s*r\s*o|kft|d\s*o\s*o|e\s*u)\b/u', ' ', $name);
			return preg_replace('/[^\p{L}\p{N}]+/u', '', $name);
		};

		$vies = $simplify($viesName);
		$company = $simplify($companyName);

		if ($vies === '' || $company === '') {
			return true;
		}

		return (mb_strpos($vies, $company) !== false || mb_strpos($company, $vies) !== false);
	}

	/**
	 * @return string[] status => label in the store owner's words
	 */
	public static function getStatusLabels() {
		return array(
			self::STATUS_VALID       => KText::_('VAT_ID_STATUS_VALID', 'Confirmed by VIES'),
			self::STATUS_INVALID     => KText::_('VAT_ID_STATUS_INVALID', 'Not valid according to VIES'),
			self::STATUS_UNAVAILABLE => KText::_('VAT_ID_STATUS_UNAVAILABLE', 'Not verified – VIES didn\'t answer'),
			self::STATUS_BAD_INPUT   => KText::_('VAT_ID_STATUS_BAD_INPUT', 'Not a VAT ID of that country'),
			self::STATUS_UNSUPPORTED => KText::_('VAT_ID_STATUS_UNSUPPORTED', 'Cannot be checked automatically'),
			self::STATUS_UNCHECKED   => KText::_('VAT_ID_STATUS_UNCHECKED', 'Not checked yet'),
		);
	}

	/**
	 * @param string $status
	 * @return string
	 */
	public static function getStatusLabel($status) {
		$labels = self::getStatusLabels();
		return isset($labels[$status]) ? $labels[$status] : (string) $status;
	}

	/**
	 * What the customer is told about their VAT ID, in plain words - '' when there is nothing to say (confirmed, or
	 * no check was needed).
	 *
	 * @param object|null $check see describe()
	 * @return string
	 */
	public static function getCustomerMessage($check) {

		if (!$check || in_array($check->status, array(self::STATUS_VALID, self::STATUS_UNSUPPORTED), true)) {
			return '';
		}

		switch ($check->status) {
			case self::STATUS_INVALID:
				return sprintf(KText::_('VAT_ID_CUSTOMER_INVALID', 'Your VAT ID %s is not confirmed as valid by the EU\'s VIES service, so VAT is charged. Please check the number, or ask your tax office whether it is registered for trade within the EU.'), $check->vatId);
			case self::STATUS_BAD_INPUT:
				return sprintf(KText::_('VAT_ID_CUSTOMER_BAD_INPUT', 'Your VAT ID %s doesn\'t have the form of a VAT ID of its country, so VAT is charged. Please check it – it begins with the country code, for example DE123456789.'), $check->vatId);
			default:
				return $check->accepted
					? sprintf(KText::_('VAT_ID_CUSTOMER_UNAVAILABLE_ACCEPTED', 'The EU\'s VIES service couldn\'t confirm your VAT ID %s just now. The order is VAT-free on condition that the VAT ID is confirmed; we check it again shortly.'), $check->vatId)
					: sprintf(KText::_('VAT_ID_CUSTOMER_UNAVAILABLE', 'The EU\'s VIES service couldn\'t confirm your VAT ID %s just now, so VAT is charged. We check it again shortly; if it is confirmed, the store can correct the invoice.'), $check->vatId);
		}
	}

}
