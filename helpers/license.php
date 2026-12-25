<?php
defined('CB_VALID_ENTRY') or die();

/**
 * THE LICENCE: which product add-ons this store may use, and everything around it - the stored
 * entitlement, the daily check, Check now, the website's nudge, notices, links.
 *
 * Spec: docs/internal/specs/com_configbox_licensing_addons_spec.md (decided 2026-12-14). In short:
 *
 *  - Base is everything that is not an add-on. Add-ons: `portal` (Sales partner portal), `ai` (AI
 *    agents, procurement and API), `bom` (Bill of materials). has() answers "licensed now".
 *  - The licence server answers a POST with an Ed25519-signed entitlement (JWS). Only signed tokens
 *    change state (ConfigboxLicenseVerifier). The token is stored verbatim in a system var.
 *  - ONE CHECK PER UTC DAY, AFTER THE RESPONSE of the first request of the day (any request where
 *    PHP-FPM can finish the response first, else back office only), or from cron
 *    (`configbox:licence:refresh`, scheduled job `licence_refresh`), whichever comes first. A failed
 *    check keeps the stored entitlement and is retried an hour later at the earliest. No visitor ever
 *    waits for a check; licensing never locks the storefront.
 *  - The token is valid until its `exp` (3 days after issue): from the second day without a
 *    successful check the back office shows "could not check", a day past `exp` the add-ons pause.
 *  - THE GRACE (getGraceEnd()): a stored token that cannot be used right now - past its `exp`, or
 *    written for another address of this store while the check that replaces it runs - never switches
 *    the add-ons off at once. What this installation verifiably had stays on for a day; a token that
 *    verifies and is current always decides alone.
 *  - Data is never deleted when an add-on ends; its screens, routes, tools, jobs and events go.
 *
 * ENFORCED: every installation checks with the production licence server (DEFAULT_SERVER_URL,
 * https://licenses.cbx-configurator.com/v5; tokens signed with the keys in ConfigboxLicenceKeys::KEYS
 * and the engine's ENTITLEMENT_KEYS). What that means per case - no key, a development host, an
 * unknown key, a CBX 2/3 key, an unreachable server - is in docs/technical/com_configbox_licensing.md
 * §2. Licensing never touches the storefront or the engine's rules and calculations: enforcement
 * gates only the three add-ons and, for an expired or suspended licence, catalog changes (D6).
 *
 * A site that names another server in the system var `licence_server_url` uses that one; `self` is
 * the development mock (`configbox:licence:dev-install`, development hosts only). The "ship dark"
 * mode of the spec's §11 (no server, every add-on available) is left only where `self` is set on a
 * host that is not a development host and no entitlement was ever stored.
 *
 * Gate at the existing choke points with has(); never sprinkle it over templates.
 */
class ConfigboxLicense {

	const ADDON_PORTAL = 'portal';
	const ADDON_AI = 'ai';
	const ADDON_BOM = 'bom';

	const ADDONS = array(self::ADDON_PORTAL, self::ADDON_AI, self::ADDON_BOM);

	/**
	 * The production licence server (v5 - CBX 4's signed entitlements; the request goes to
	 * <this>/v1/entitlement). A site can name another in the system var `licence_server_url` (`self` =
	 * this site's development mock).
	 */
	const DEFAULT_SERVER_URL = 'https://licenses.cbx-configurator.com/v5';

	/** Where a CBX 4 licence is to be had, when the token names no client-portal link. */
	const WEBSITE_URL = 'https://www.cbx-configurator.com';

	/** The value of `licence_server_url` that means "the development mock of this very site". */
	const SERVER_SELF = 'self';

	/** Where the development mock answers, below the component's URL (build/ never ships). */
	const MOCK_PATH = '/build/licence-mock/server.php?p=';

	const VAR_ENTITLEMENT = 'licence_entitlement';
	const VAR_ENTITLEMENT_IAT = 'licence_entitlement_iat';
	const VAR_CHECKED_ON = 'licence_checked_on';
	const VAR_LAST_ATTEMPT = 'licence_last_attempt';
	const VAR_LAST_SUCCESS = 'licence_last_success';
	const VAR_LAST_ERROR = 'licence_last_error';
	const VAR_REFRESH_HINT = 'licence_refresh_hint';
	const VAR_LOCK = 'licence_refresh_lock';
	const VAR_SERVER_URL = 'licence_server_url';
	const VAR_DEV_MODE = 'licence_dev_mode';
	const VAR_SITE_URL = 'licence_site_url';
	const VAR_ENDED = 'licence_addons_ended';
	const VAR_FIRST_FAILURE = 'licence_first_failure';
	const VAR_BOM_BACKFILL = 'licence_bom_backfill';
	const VAR_DISMISSED = 'licence_notices_dismissed';
	/** What each identity of this installation had by its last strictly verified token (the grace) */
	const VAR_VERIFIED = 'licence_addons_verified';

	/** How long the add-ons of an unusable stored token stay on, past its `exp` (getGraceEnd()). */
	const GRACE_SECONDS = 86400;

	/** A recorded token counts for at most this long after it was issued (the production `exp`). */
	const VERIFIED_MAX_SECONDS = 259200;

	/** How many identities' records are kept. */
	const VERIFIED_MAX_RECORDS = 4;

	/**
	 * Why a stored token may be refused without that saying anything about the licence: it belongs to
	 * another address or key of this store (a request under another host name, a key just entered),
	 * or the clocks disagree. A broken signature, an unknown key or a malformed token get no grace.
	 */
	const GRACE_ERRORS = array('BAD_AUD', 'BAD_HOST', 'NOT_YET_VALID');

	/** Seconds between attempts after a failure (spec §7.5: at least an hour later). */
	const RETRY_AFTER_FAILURE = 3600;

	/** Check now and the nudge: one call a minute at most. */
	const RATE_LIMIT_SECONDS = 60;

	/** The lease of the lock that keeps parallel requests from all calling. */
	const LOCK_LEASE = 60;

	/** How long a preview runs, in days. */
	const PREVIEW_DAYS = 28;

	/** How long after an add-on ended its data can be downloaded, in days (D5). */
	const EXPORT_DAYS = 90;

	/** From how many days before an end the ending notices show. */
	const ENDING_NOTICE_DAYS = 30;

	/** Development hosts: allowed for every key without being listed (decision D10). */
	const DEVELOPMENT_HOSTS = array('localhost', '127.0.0.1', '[::1]', '::1');
	const DEVELOPMENT_SUFFIXES = array('.localhost', '.local', '.test', '.example', '.invalid', '.ddev.site', '.lndo.site');

	/**
	 * Back-office screens of an add-on (spec §5, back-office controllers): checked in
	 * KenedoController::execute() next to the permission refusal. An unlicensed screen renders the
	 * "not in your licence" card (display) or answers 403 ADDON_REQUIRED (any other task).
	 *
	 * Not in here, deliberately: the store's approval queue for agent orders (salesorders - orders
	 * already waiting must stay decidable, §6.2) and the deal stages (base, B5).
	 */
	const CONTROLLERS = array(
		// Bill of materials
		'adminparts'              => self::ADDON_BOM,
		'adminpartsources'        => self::ADDON_BOM,
		'adminpartsyncruns'       => self::ADDON_BOM,
		'adminbomchanges'         => self::ADDON_BOM,
		'adminbomcheck'           => self::ADDON_BOM,
		'adminbomgroups'          => self::ADDON_BOM,
		'adminbomitemattributes'  => self::ADDON_BOM,
		'adminbomitems'           => self::ADDON_BOM,
		'adminbomkititems'        => self::ADDON_BOM,
		'adminbomkits'            => self::ADDON_BOM,
		'adminbompreview'         => self::ADDON_BOM,
		'adminbomreferences'      => self::ADDON_BOM,
		// Sales partner portal
		'salespartnermap'         => self::ADDON_PORTAL,
		'salespartnerterritories' => self::ADDON_PORTAL,
		'regionalsalesmanagers'   => self::ADDON_PORTAL,
		'salespartnerproducts'    => self::ADDON_PORTAL,
		'productgrouprates'       => self::ADDON_PORTAL,
		// AI agents, procurement and API
		'adminapitokens'          => self::ADDON_AI,
		'adminwebhooks'           => self::ADDON_AI,
		'adminwebhookdeliveries'  => self::ADDON_AI,
		'admincustomerwebhooks'   => self::ADDON_AI,
		'agentactivity'           => self::ADDON_AI,
		'adminassistant'          => self::ADDON_AI,
		'adminassistantapp'       => self::ADDON_AI,
		'adminchatconversations'  => self::ADDON_AI,
		'adminchatinsights'       => self::ADDON_AI,
		'adminchatrecommendations' => self::ADDON_AI,
		'machineaccesses'         => self::ADDON_AI,
		'punchoutadmin'           => self::ADDON_AI,
	);

	/**
	 * Single tasks of a base screen that belong to an add-on: the materials of an order.
	 */
	const CONTROLLER_TASKS = array(
		'adminorders' => array(
			'materialsCsv'         => self::ADDON_BOM,
			'materialsPdf'         => self::ADDON_BOM,
			'correctMaterialsLine' => self::ADDON_BOM,
			'pushMaterials'        => self::ADDON_BOM,
			'addMaterialsLine'     => self::ADDON_BOM,
		),
	);

	/** The catalog's screens, locked for changes after an expired licence's grace (decision D6). */
	const CATALOG_CONTROLLERS = array(
		'adminproducts', 'adminpages', 'adminquestions', 'adminanswers', 'admincalculations', 'admincalcformulas',
		'admincalcmatrices', 'admincalccodes', 'adminexamples', 'adminlists', 'adminproductdetailpanes',
		'adminproductmedia', 'adminruleeditor', 'adminproducttree',
	);

	/** The tasks that change a record (KenedoController::GENERIC_RECORD_TASKS that write). */
	const CATALOG_WRITE_TASKS = array(
		'store', 'apply', 'storeAndNew', 'save', 'delete', 'ajaxDelete', 'remove', 'ajaxRemove', 'copy',
		'publish', 'unpublish', 'ajaxPublish', 'ajaxUnpublish', 'storeOrdering',
	);

	/**
	 * Tasks of a mapped screen that stay open without the add-on: the 90-day data download.
	 */
	const EXEMPT_TASKS = array('exportAddonData');

	/** @var array|null The licence_* system vars, read once per request */
	protected static $vars = null;

	/** @var array|null|false The verified stored entitlement; false = not read yet */
	protected static $entitlement = false;

	/** @var string Why the stored entitlement was refused, '' when it was not */
	protected static $storedError = '';

	/** @var bool The stored entitlement belongs to another address or key of this store */
	protected static $identityChanged = false;

	/** @var bool A synchronous identity refresh was already tried this request */
	protected static $identityRefreshTried = false;

	/** @var bool[] has() per add-on */
	protected static $memoHas = array();

	/** @var bool[] hasStrictly() per add-on */
	protected static $memoStrict = array();

	/** @var bool The verified token's add-ons were recorded (or found recorded) this request */
	protected static $verifiedNoted = false;

	/** @var array|null The installation's identity, per request */
	protected static $identity = null;

	/** @var bool|null Override for tests in one process */
	protected static $scheduled = false;

	// ---------------------------------------------------------------------------------------------
	// The answer
	// ---------------------------------------------------------------------------------------------

	/**
	 * Whether an add-on is licensed now: ordered, previewed or complimentary, within its dates, the
	 * licence active or within its grace, the token not past its `exp`. While licensing is not
	 * enforced (no server yet), every add-on is.
	 *
	 * @param string $addon portal | ai | bom
	 * @return bool
	 */
	public static function has($addon) {

		$addon = (string) $addon;

		if (isset(self::$memoHas[$addon])) {
			return self::$memoHas[$addon];
		}

		if (!in_array($addon, self::ADDONS, true)) {
			return self::$memoHas[$addon] = false;
		}

		if (!self::isEnforced()) {
			return self::$memoHas[$addon] = true;
		}

		if (self::hasStrictly($addon)) {
			self::noteVerifiedAddons();
			return self::$memoHas[$addon] = true;
		}

		self::noteVerifiedAddons();

		// The stored token cannot be used right now (past its `exp`, or written for another address
		// of this store while the check that replaces it runs): what this installation verifiably
		// had stays on for a short while, so partner pages and API keys do not flicker off.
		return self::$memoHas[$addon] = self::hasInGrace($addon);
	}

	/**
	 * has() without the grace: what the stored token says, read strictly.
	 *
	 * @param string $addon
	 * @return bool
	 */
	protected static function hasStrictly($addon) {

		if (isset(self::$memoStrict[$addon])) {
			return self::$memoStrict[$addon];
		}

		// The trusted answer is the encoded engine's (decision D1) where it has one; reading the
		// entitlement here first is what refreshes a copied site's token (getEntitlement()).
		if (self::getEntitlement() !== null && class_exists('ConfigboxAddonHelper') && method_exists('ConfigboxAddonHelper', 'hasProductAddon')) {
			return self::$memoStrict[$addon] = (bool) ConfigboxAddonHelper::hasProductAddon($addon);
		}

		return self::$memoStrict[$addon] = (self::getAddon($addon) !== null && self::addonsAreOn());
	}

	// ---------------------------------------------------------------------------------------------
	// The grace for a token that cannot be used right now
	// ---------------------------------------------------------------------------------------------

	/**
	 * Until when the add-ons of an unusable stored token stay on (0: no grace applies now).
	 *
	 * Two cases, nothing else:
	 *
	 *  - The stored token verifies (it is this installation's) but is past its `exp`: what it grants
	 *    stays on until `exp` + GRACE_SECONDS. A denial, a suspended or ended licence, an add-on that
	 *    ended - all of it still applies; only the `exp` is stretched.
	 *  - The stored token was refused for a reason that says nothing about the licence (GRACE_ERRORS:
	 *    written for another address or key of this store, or not valid yet): the add-ons THIS
	 *    installation (its identity: key and address) had by its last strictly verified token stay on,
	 *    until that token's `exp` (at most VERIFIED_MAX_SECONDS after it was issued) + GRACE_SECONDS.
	 *    A copied database on a new address has no record of its own and gets nothing; a token of the
	 *    test key counts only while the development mode is on.
	 *
	 * A token that verifies and is not expired always decides alone: the grace never overrules it.
	 *
	 * @return int Unix time, 0 when no grace applies now
	 */
	public static function getGraceEnd() {

		if (!self::isEnforced()) {
			return 0;
		}

		$entitlement = self::getEntitlement();

		if ($entitlement !== null) {
			$exp = isset($entitlement['exp']) ? (int) $entitlement['exp'] : 0;
			if ($exp <= 0 || $exp >= time() || !empty($entitlement['denial'])) {
				return 0;
			}
			$end = $exp + self::GRACE_SECONDS;
			return ($end > time()) ? $end : 0;
		}

		$record = self::getVerifiedRecord();

		if ($record === null) {
			return 0;
		}

		$end = min((int) $record['exp'], (int) $record['iat'] + self::VERIFIED_MAX_SECONDS) + self::GRACE_SECONDS;

		return ($end > time()) ? $end : 0;
	}

	/**
	 * @param string $addon
	 * @return bool Whether the add-on is on by the grace (see getGraceEnd())
	 */
	protected static function hasInGrace($addon) {

		if (self::getGraceEnd() === 0) {
			return false;
		}

		if (self::getEntitlement() !== null) {
			return (self::getAddon($addon) !== null && self::addonsAreOn(true));
		}

		$record = self::getVerifiedRecord();

		return ($record !== null && in_array($addon, $record['addons'], true));
	}

	/**
	 * This installation's record of its last strictly verified token - only while the stored token is
	 * refused for one of GRACE_ERRORS.
	 *
	 * @return array|null {iat, exp, test, addons}
	 */
	protected static function getVerifiedRecord() {

		if (self::getEntitlement() !== null) {
			return null;
		}

		$code = (string) strtok(self::$storedError, ':');

		if (!in_array($code, self::GRACE_ERRORS, true)) {
			return null;
		}

		$records = self::getVerifiedRecords();
		$identity = self::getIdentity();

		if (!isset($records[$identity['identity']])) {
			return null;
		}

		$record = $records[$identity['identity']];

		if (!empty($record['test']) && !self::isDevModeOn()) {
			return null;
		}

		return $record;
	}

	/**
	 * @return array[] identity => {iat, exp, test, addons}
	 */
	protected static function getVerifiedRecords() {

		$records = json_decode((string) self::getVar(self::VAR_VERIFIED), true);

		if (!is_array($records)) {
			return array();
		}

		$clean = array();

		foreach ($records as $identity => $record) {
			if (is_array($record) && isset($record['iat'], $record['exp']) && isset($record['addons']) && is_array($record['addons'])) {
				$clean[(string) $identity] = array(
					'iat' => (int) $record['iat'],
					'exp' => (int) $record['exp'],
					'test' => !empty($record['test']),
					'addons' => array_values(array_intersect(self::ADDONS, $record['addons'])),
				);
			}
		}

		return $clean;
	}

	/**
	 * Records what the stored token grants THIS installation, read strictly (never by the grace, so
	 * the grace cannot renew itself) - once per token: only when the token verifies, is not past its
	 * `exp`, and was not recorded yet. Keeps the records of a few identities (a store reached under
	 * more than one address), dropping those whose grace is over.
	 *
	 * @return void
	 */
	protected static function noteVerifiedAddons() {

		if (self::$verifiedNoted) {
			return;
		}

		self::$verifiedNoted = true;

		$entitlement = self::getEntitlement();

		if ($entitlement === null || !isset($entitlement['iat'], $entitlement['exp']) || (int) $entitlement['exp'] < time()) {
			return;
		}

		$identity = self::getIdentity();
		$records = self::getVerifiedRecords();
		$iat = (int) $entitlement['iat'];

		if (isset($records[$identity['identity']]) && $records[$identity['identity']]['iat'] === $iat) {
			return;
		}

		$addons = array();
		foreach (self::ADDONS as $addon) {
			if (self::hasStrictly($addon)) {
				$addons[] = $addon;
			}
		}

		unset($records[$identity['identity']]);

		$now = time();
		foreach ($records as $id => $record) {
			if (min($record['exp'], $record['iat'] + self::VERIFIED_MAX_SECONDS) + self::GRACE_SECONDS < $now) {
				unset($records[$id]);
			}
		}

		$records[$identity['identity']] = array(
			'iat' => $iat,
			'exp' => (int) $entitlement['exp'],
			'test' => (isset($entitlement['env']) && $entitlement['env'] === 'test'),
			'addons' => $addons,
		);

		// The newest few.
		uasort($records, function ($a, $b) {
			return $b['iat'] - $a['iat'];
		});
		$records = array_slice($records, 0, self::VERIFIED_MAX_RECORDS, true);

		self::setVar(self::VAR_VERIFIED, json_encode($records));
	}

	/**
	 * Whether ALL of the add-ons are licensed - for the surfaces that need two (the materials API: ai
	 * and bom).
	 *
	 * @param string[] $addons
	 * @return bool
	 */
	public static function hasAll(array $addons) {
		foreach ($addons as $addon) {
			if (!self::has($addon)) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether the licence as a whole lets add-ons run: a verified token, not past `exp`, no denial,
	 * the licence active or expired within its grace.
	 *
	 * @param bool $ignoreExp For the grace of a token past its `exp` (getGraceEnd())
	 * @return bool
	 */
	protected static function addonsAreOn($ignoreExp = false) {

		$entitlement = self::getEntitlement();

		if ($entitlement === null) {
			return false;
		}

		if (!$ignoreExp && isset($entitlement['exp']) && (int) $entitlement['exp'] < time()) {
			return false;
		}

		if (!empty($entitlement['denial'])) {
			return false;
		}

		$status = isset($entitlement['licence']['status']) ? (string) $entitlement['licence']['status'] : '';

		if ($status === 'active') {
			return true;
		}

		if ($status === 'expired') {
			$graceEnd = isset($entitlement['licence']['graceEnd']) ? (string) $entitlement['licence']['graceEnd'] : '';
			return ($graceEnd !== '' && self::today() <= $graceEnd);
		}

		return false;
	}

	/**
	 * One add-on as the entitlement lists it - only while it runs (start reached, end not passed).
	 *
	 * @param string $addon
	 * @return array|null {id, source, startsAt, endsAt, endsAtTermEnd, daysLeft}
	 */
	public static function getAddon($addon) {

		$listed = self::getListedAddon($addon);

		if ($listed === null) {
			return null;
		}

		$today = self::today();

		if ($listed['startsAt'] !== '' && $today < $listed['startsAt']) {
			return null;
		}

		if ($listed['endsAt'] !== '' && $today > $listed['endsAt']) {
			return null;
		}

		return $listed;
	}

	/**
	 * One add-on as the entitlement lists it, whatever its dates.
	 *
	 * @param string $addon
	 * @return array|null
	 */
	public static function getListedAddon($addon) {

		$entitlement = self::getEntitlement();

		if ($entitlement === null || empty($entitlement['addons']) || !is_array($entitlement['addons'])) {
			return null;
		}

		foreach ($entitlement['addons'] as $item) {

			if (!is_array($item) || !isset($item['id']) || $item['id'] !== $addon) {
				continue;
			}

			$end = isset($item['end']) ? (string) $item['end'] : '';

			return array(
				'id' => (string) $addon,
				'source' => isset($item['source']) ? (string) $item['source'] : 'ordered',
				'startsAt' => isset($item['start']) ? (string) $item['start'] : '',
				'endsAt' => $end,
				'endsAtTermEnd' => !empty($item['endsAtTermEnd']),
				'daysLeft' => ($end !== '') ? self::daysUntil($end) : null,
			);
		}

		return null;
	}

	/**
	 * Where the licence stands, for the screens and the notices.
	 *
	 * @return string not_live | unchecked | active | expiring | expired_grace | expired | suspended
	 *                | check_failing | domain_not_licensed | key_unknown | key_not_for_cb4 | denied
	 */
	public static function getState() {

		if (!self::isEnforced()) {
			return 'not_live';
		}

		$entitlement = self::getEntitlement();

		if ($entitlement === null) {
			$error = (string) self::getVar(self::VAR_LAST_ERROR);
			if (strpos($error, 'KEY_UNKNOWN') === 0) {
				return 'key_unknown';
			}
			return 'unchecked';
		}

		$denial = isset($entitlement['denial']) ? (string) $entitlement['denial'] : '';

		if ($denial === 'DOMAIN_NOT_LICENSED') {
			return 'domain_not_licensed';
		}

		if ($denial === 'KEY_SUSPENDED') {
			return 'suspended';
		}

		if ($denial === 'KEY_CANCELLED') {
			return 'expired';
		}

		// A CBX 2/3 key (the server's generation gate): no CBX 4 licence - add-ons off, nothing locked.
		if ($denial === 'KEY_NOT_FOR_CB4') {
			return 'key_not_for_cb4';
		}

		// A denial this version does not know yet (a newer server): refused all the same, and never
		// shown as "Active".
		if ($denial !== '') {
			return 'denied';
		}

		if ((isset($entitlement['exp']) && (int) $entitlement['exp'] < time()) || self::isCheckFailing()) {
			return 'check_failing';
		}

		$status = isset($entitlement['licence']['status']) ? (string) $entitlement['licence']['status'] : '';

		if ($status === 'suspended') {
			return 'suspended';
		}

		if ($status === 'expired' || $status === 'cancelled') {
			return self::addonsAreOn() ? 'expired_grace' : 'expired';
		}

		$termEnd = isset($entitlement['licence']['termEnd']) ? (string) $entitlement['licence']['termEnd'] : '';
		$renews = !isset($entitlement['licence']['renews']) || !empty($entitlement['licence']['renews']);

		if ($termEnd !== '' && !$renews && self::daysUntil($termEnd) <= self::ENDING_NOTICE_DAYS) {
			return 'expiring';
		}

		return 'active';
	}

	/**
	 * Whether no key has been checked yet: none entered, or entered and never answered by the licence server. An add-on
	 * then "needs a licence" - "Not in your licence" is only for a checked key without it (getAddonMissingNote()).
	 *
	 * @return bool
	 */
	public static function isUnchecked() {
		return self::getLicenseKey() === '' || self::getState() === 'unchecked';
	}

	/**
	 * The short note beside an add-on the store cannot use: "Needs a licence" while no key is checked (isUnchecked()),
	 * "Not in your licence" for a checked key without it.
	 *
	 * @return string
	 */
	public static function getAddonMissingNote() {
		return self::isUnchecked()
			? KText::_('LICENCE_NEEDS_LICENCE_SHORT', 'Needs a licence')
			: KText::_('LICENCE_NOT_IN_LICENCE_SHORT', 'Not in your licence');
	}

	/**
	 * Whether the licence could not be checked for more than a day (the notice of spec §10.5 shows).
	 *
	 * @return bool
	 */
	public static function isCheckFailing() {

		$lastSuccess = (int) self::getVar(self::VAR_LAST_SUCCESS);

		if ($lastSuccess <= 0 || (string) self::getVar(self::VAR_LAST_ERROR) === '') {
			return false;
		}

		return (time() - $lastSuccess) > 86400;
	}

	/**
	 * @return string primary | test | internal | development | unknown
	 */
	public static function getDomainRole() {

		$entitlement = self::getEntitlement();

		if ($entitlement !== null && !empty($entitlement['domain']['role'])) {
			return (string) $entitlement['domain']['role'];
		}

		return self::isDevelopmentHost(self::getSiteHost()) ? 'development' : 'unknown';
	}

	/**
	 * The verified stored entitlement's payload, or null.
	 *
	 * @return array|null
	 */
	public static function getEntitlement() {

		if (self::$entitlement !== false) {
			return self::$entitlement;
		}

		self::$entitlement = null;
		self::$storedError = '';
		self::$identityChanged = false;

		$jws = (string) self::getVar(self::VAR_ENTITLEMENT);

		if ($jws === '') {
			return null;
		}

		$identity = self::getIdentity();

		$payload = ConfigboxLicenseVerifier::verify($jws, array(
			'aud' => $identity['identity'],
			'host' => self::getSiteHost(),
		));

		if ($payload === null) {

			self::$storedError = (string) ConfigboxLicenseVerifier::getLastError();

			// Another address or key of this store (a copied database, a new key): the token is
			// somebody else's. Pull a new one - at once on a development site, whose test entitlement
			// a copied slot must not lose for a whole request; elsewhere after the response.
			if (strpos(self::$storedError, 'BAD_AUD') === 0 || strpos(self::$storedError, 'BAD_HOST') === 0) {

				self::$identityChanged = true;

				// Never from the console: a command is no evidence of where the installation lives, and
				// a refresh there must not rebind the token (`configbox:licence:refresh` checks
				// explicitly, for the recorded address).
				if (php_sapi_name() !== 'cli' && self::isDevModeOn() && !self::$identityRefreshTried && self::getServerUrl() !== '') {
					self::$identityRefreshTried = true;
					$result = self::refresh('key_changed');
					if ($result['ok']) {
						return self::$entitlement = self::getEntitlement();
					}
				}
			}

			return null;
		}

		return self::$entitlement = $payload;
	}

	/**
	 * @return string Why the stored entitlement was refused ('' when it was not)
	 */
	public static function getStoredError() {
		self::getEntitlement();
		return self::$storedError;
	}

	/**
	 * Licensing applies once a licence server is configured or an entitlement was ever stored. Before
	 * that (no production server yet) every add-on is available - see the class comment.
	 *
	 * @return bool
	 */
	public static function isEnforced() {
		return (self::getServerUrl() !== '' || (string) self::getVar(self::VAR_ENTITLEMENT) !== '');
	}

	// ---------------------------------------------------------------------------------------------
	// Back-office screens and the menu
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param string $controllerName
	 * @return string The add-on a back-office screen belongs to, or '' (base)
	 */
	public static function getControllerAddon($controllerName) {
		$controllerName = strtolower((string) $controllerName);
		return isset(self::CONTROLLERS[$controllerName]) ? self::CONTROLLERS[$controllerName] : '';
	}

	/**
	 * Decision D6: an expired licence past its grace, or a suspended one, locks catalog editing. A key
	 * of another generation (key_not_for_cb4) or an unknown denial does NOT: the store had no CBX 4
	 * licence to lose, and its catalog stays editable while it gets one.
	 *
	 * @return bool
	 */
	public static function isCatalogLocked() {
		return in_array(self::getState(), array('expired', 'suspended'), true);
	}

	/**
	 * @param string $controllerName
	 * @return bool Whether the back-office screen may open under this licence
	 */
	public static function mayOpenController($controllerName) {
		$addon = self::getControllerAddon($controllerName);
		return ($addon === '' || self::has($addon));
	}

	/**
	 * The licence gate of KenedoController::execute(): for a screen of an unlicensed add-on, answers
	 * in place of the task - the "not in your licence" card for the screen itself, 403 ADDON_REQUIRED
	 * for anything else (a store, a delete, an AJAX call).
	 *
	 * @param string $controllerName
	 * @param string $task
	 * @return bool true when it answered (the task must not run)
	 */
	public static function answerUnlicensedController($controllerName, $task) {

		// Decision D6: after the grace of an expired licence (or while it is suspended) the catalog can
		// no longer be changed - the storefront keeps selling and orders can still be processed.
		if (self::isCatalogLocked() && in_array(strtolower((string) $controllerName), self::CATALOG_CONTROLLERS, true)
			&& in_array((string) $task, self::CATALOG_WRITE_TASKS, true)) {
			ConfigboxApiResponse::problem(403, 'LICENCE_EXPIRED', KText::_('LICENCE_CATALOG_LOCKED', 'Your CBX licence has expired, so products can no longer be changed. Renew it to continue.'))->send();
			return true;
		}

		$addon = self::getControllerAddon($controllerName);

		$controllerKey = strtolower((string) $controllerName);
		if ($addon === '' && isset(self::CONTROLLER_TASKS[$controllerKey][(string) $task])) {
			$addon = self::CONTROLLER_TASKS[$controllerKey][(string) $task];
		}

		if ($addon === '' || self::has($addon) || in_array((string) $task, self::EXEMPT_TASKS, true)) {
			return false;
		}

		$wantsJson = (KRequest::getKeyword('format', '') === 'json')
			|| (isset($_SERVER['HTTP_ACCEPT']) && strpos((string) $_SERVER['HTTP_ACCEPT'], 'application/json') !== false && $task !== 'display');

		if ($task === 'display' && !$wantsJson) {
			$view = KenedoView::getView('ConfigboxViewAdminlicense');
			$view->cardAddon = $addon;

			// In the back office's frame (the CBX menu column) like any screen - see
			// KenedoController::wrapViewAndDisplay(); an AJAX load gets the card alone.
			$outputMode = KenedoPlatform::p()->getOutputMode();
			if ($outputMode !== 'view_only' && $outputMode !== 'in_html_doc') {
				$wrapper = KenedoView::getView('ConfigboxViewAdmin');
				$wrapper->contentHtml = $view->getViewOutput('card');
				$wrapper->display();
			}
			else {
				$view->renderView('card');
			}
			return true;
		}

		ConfigboxApiResponse::addonRequired($addon)->send();
		return true;
	}

	/**
	 * The back-office menu under this licence (decision D4): entries of unlicensed add-ons go, and
	 * ONE muted entry per unlicensed add-on stays, leading to the licence screen - the pattern of the
	 * "Sales partners · off" entry.
	 *
	 * @param array[] $sections As ConfigboxAdminMenuHelper builds them; changed in place
	 * @return void
	 */
	public static function filterMenuDefinition(&$sections) {

		foreach ($sections as $sectionId => $section) {
			if (is_array($section) && isset($section['items']) && is_array($section['items'])) {
				$sections[$sectionId]['items'] = self::filterMenuItems($section['items']);
			}
		}

		if (!self::isEnforced() || ConfigboxBackOfficePermissions::can(ConfigboxBackOfficePermissions::SETTINGS) == false) {
			return;
		}

		// Where each add-on's muted entry goes: where its screens would be.
		$places = array(
			self::ADDON_BOM => 'catalog',
			self::ADDON_PORTAL => 'commerce2',
			self::ADDON_AI => 'automation',
		);

		$unchecked = self::isUnchecked();

		foreach ($places as $addon => $sectionId) {

			if (self::has($addon)) {
				continue;
			}

			$entry = array(
				'title'      => self::getAddonName($addon),
				'url'        => self::getLicenceScreenLink(),
				'ajax'       => true,
				'hint'       => $unchecked
					? str_replace('{addon}', self::getAddonName($addon), KText::_('LICENCE_NEEDS_LICENCE_HINT', '{addon} comes with a CBX licence that includes it. Enter your licence key to use it.'))
					: str_replace('{addon}', self::getAddonName($addon), KText::_('LICENCE_NOTICE_NOT_LICENSED_TITLE', '{addon} is not part of your CBX licence')),
				'note'       => $unchecked ? array('LICENCE_NEEDS_LICENCE_SHORT', 'Needs a licence') : array('LICENCE_NOT_IN_LICENCE_SHORT', 'Not in your licence'),
				'muted'      => true,
				'cssClasses' => 'cb-menu-item-off cb-menu-item-unlicensed cb-menu-item-unlicensed-'.$addon,
			);

			if ($sectionId === 'commerce2' && isset($sections['commerce2']['items']['commerce2']['children'])) {
				$sections['commerce2']['items']['commerce2']['children']['licence_'.$addon] = $entry;
				continue;
			}

			if (!isset($sections[$sectionId]) || !is_array($sections[$sectionId])) {
				$sections[$sectionId] = array('items' => array());
			}

			$sections[$sectionId]['items']['licence_'.$addon] = $entry;
		}
	}

	/**
	 * @param array[] $items
	 * @return array[]
	 */
	protected static function filterMenuItems($items) {

		$kept = array();

		foreach ($items as $id => $item) {

			if (is_array($item) && !empty($item['controller']) && !self::mayOpenController($item['controller'])) {
				continue;
			}

			if (is_array($item) && !empty($item['children']) && is_array($item['children'])) {
				$item['children'] = self::filterMenuItems($item['children']);
				// A group left empty by the licence goes too (Materials, AI Assistant, Automation).
				if (count($item['children']) === 0 && empty($item['controller']) && empty($item['url'])) {
					continue;
				}
			}

			$kept[$id] = $item;
		}

		return $kept;
	}

	// ---------------------------------------------------------------------------------------------
	// Notices (spec §10) - back office only, never on the storefront
	// ---------------------------------------------------------------------------------------------

	/**
	 * The licence notices for a place in the back office.
	 *
	 * @param string $context dashboard | licence | addon (the screens of one add-on, $addon set)
	 * @param string $addon For context addon
	 * @return array[] {key, level (info|warning|danger), title, text, buttons: [{label, url, class}]}
	 */
	public static function getNotices($context = 'dashboard', $addon = '') {

		$notices = array();

		if (!self::isEnforced()) {
			return $notices;
		}

		$state = self::getState();
		$entitlement = self::getEntitlement();
		$licence = ($entitlement !== null && isset($entitlement['licence'])) ? $entitlement['licence'] : array();
		$checkNow = array('label' => KText::_('LICENCE_BUTTON_CHECK_NOW', 'Check now'), 'url' => '', 'class' => 'trigger-licence-check-now');
		$renew = array('label' => KText::_('LICENCE_BUTTON_RENEW', 'Renew licence'), 'url' => self::getOrderUrl('', 'portal'), 'class' => '');

		// The licence as a whole - everywhere, since it concerns every add-on.
		switch ($state) {

			case 'check_failing':
				$since = self::formatTimestamp((int) self::getVar(self::VAR_LAST_SUCCESS));
				// Within the grace of an expired token the add-ons still run (getGraceEnd()).
				$paused = ($entitlement === null || (isset($entitlement['exp']) && (int) $entitlement['exp'] < time())) && self::getGraceEnd() === 0;
				$notices[] = self::notice('check_failing', $paused ? 'danger' : 'warning',
					$paused
						? str_replace('{date}', $since, KText::_('LICENCE_NOTICE_CHECK_PAUSED_TITLE', 'Your add-ons are paused because CBX could not check your licence since {date}.'))
						: str_replace('{date}', $since, KText::_('LICENCE_NOTICE_CHECK_FAILING_TITLE', 'CBX could not check your licence since {date}.')),
					$paused
						? KText::_('LICENCE_NOTICE_CHECK_PAUSED_TEXT', 'Your shop stays online. They are back with the next successful check.')
						: KText::_('LICENCE_NOTICE_CHECK_FAILING_TEXT', 'Everything keeps working. CBX tries again by itself; if this message stays, click Check now or contact us.'),
					array($checkNow));
				break;

			case 'expiring':
				$notices[] = self::notice('licence_ending', 'warning',
					str_replace('{date}', self::formatDate($licence['termEnd'] ?? ''), KText::_('LICENCE_NOTICE_LICENCE_ENDING_TITLE', 'Your CBX licence ends on {date}.')),
					KText::_('LICENCE_NOTICE_LICENCE_ENDING_TEXT', 'Renew it to keep updates, support and your add-ons.'),
					array($renew));
				break;

			case 'expired_grace':
				$notices[] = self::notice('licence_expired_grace', 'warning',
					str_replace('{date}', self::formatDate($licence['termEnd'] ?? ''), KText::_('LICENCE_NOTICE_EXPIRED_TITLE', 'Your CBX licence expired on {date}.')),
					str_replace('{graceDate}', self::formatDate($licence['graceEnd'] ?? ''), KText::_('LICENCE_NOTICE_EXPIRED_GRACE_TEXT', 'Your shop stays online. Renew by {graceDate} to keep your add-ons.')),
					array($renew));
				break;

			case 'expired':
				$notices[] = self::notice('licence_expired', 'danger',
					str_replace('{date}', self::formatDate($licence['termEnd'] ?? ''), KText::_('LICENCE_NOTICE_EXPIRED_TITLE', 'Your CBX licence expired on {date}.')),
					KText::_('LICENCE_NOTICE_EXPIRED_TEXT', 'Your shop stays online, but add-ons are off and products can no longer be changed. Renew to continue.'),
					array($renew));
				break;

			case 'suspended':
				$notices[] = self::notice('licence_suspended', 'danger',
					KText::_('LICENCE_NOTICE_SUSPENDED_TITLE', 'Your CBX licence is suspended.'),
					KText::_('LICENCE_NOTICE_SUSPENDED_TEXT', 'Your shop stays online, but add-ons are off. Please contact us.'),
					array());
				break;

			case 'domain_not_licensed':
				$primary = (string) ($entitlement['domains']['primary'] ?? '');
				$notices[] = self::notice('domain_not_licensed', 'danger',
					str_replace('{host}', self::getSiteHost(), KText::_('LICENCE_NOTICE_DOMAIN_TITLE', 'This address ({host}) is not in your CBX licence.')),
					str_replace('{primary}', $primary, KText::_('LICENCE_NOTICE_DOMAIN_TEXT', 'Your licence is for {primary}. Add this address as a test domain in the client portal, or contact us.')),
					array(array('label' => KText::_('LICENCE_BUTTON_MANAGE_DOMAINS', 'Manage domains'), 'url' => self::getOrderUrl('', 'portal'), 'class' => '')));
				break;

			case 'key_not_for_cb4':
				$getOne = self::getOrderUrl('', 'portal');
				$getOne = ($getOne !== '') ? $getOne : self::WEBSITE_URL;
				$notices[] = self::notice('key_not_for_cb4', 'danger',
					KText::_('LICENCE_NOTICE_KEY_NOT_FOR_CB4_TITLE', 'This licence key is for CBX 2/3. CBX 4 needs a CBX 4 licence.'),
					str_replace('{url}', preg_replace('#^https?://#i', '', self::WEBSITE_URL), KText::_('LICENCE_NOTICE_KEY_NOT_FOR_CB4_TEXT', 'You get one at {url}. Enter its key under Settings › Licence key. Until then your shop stays online and products can be changed, but the add-ons are off.')),
					array(array('label' => KText::_('LICENCE_BUTTON_GET_CB4_LICENCE', 'Get a CBX 4 licence'), 'url' => $getOne, 'class' => 'cb-licence-get-cb4')));
				break;

			case 'denied':
				$notices[] = self::notice('denied', 'danger',
					str_replace('{code}', (string) ($entitlement['denial'] ?? ''), KText::_('LICENCE_NOTICE_DENIED_TITLE', 'The licence server refused this licence ({code}).')),
					KText::_('LICENCE_NOTICE_SUSPENDED_TEXT', 'Your shop stays online, but add-ons are off. Please contact us.'),
					array($checkNow));
				break;

			case 'key_unknown':
				$notices[] = self::notice('key_unknown', 'danger',
					KText::_('LICENCE_NOTICE_KEY_UNKNOWN_TITLE', 'Your licence key was not recognised.'),
					KText::_('LICENCE_NOTICE_KEY_UNKNOWN_TEXT', 'Check the key under Settings › Licence key, or find it in the client portal.'),
					array($checkNow));
				break;

			case 'unchecked':
				// No key at all: the health check says so ("No licence key is entered yet"), there is nothing to check
				if (self::getLicenseKey() === '') {
					break;
				}
				$notices[] = self::notice('unchecked', 'info',
					KText::_('LICENCE_NOTICE_UNCHECKED_TITLE', 'Your licence has not been checked yet.'),
					KText::_('LICENCE_NOTICE_UNCHECKED_TEXT', 'Add-ons switch on after the first check.'),
					array($checkNow));
				break;
		}

		// The bill of materials is back: offer once to add the materials of the orders placed meanwhile (D7).
		$backfillSince = (int) self::getVar(self::VAR_BOM_BACKFILL);
		if ($backfillSince > 0 && $context !== 'addon' && self::has(self::ADDON_BOM)) {
			$missing = count(ConfigboxBomHelper::getOrdersMissingMaterials($backfillSince));
			if ($missing > 0) {
				$notices[] = self::notice('bom_backfill', 'info',
					str_replace('{count}', (string) $missing, KText::_('LICENCE_NOTICE_BOM_BACKFILL_TITLE', '{count} orders were placed while the bill of materials was off.')),
					KText::_('LICENCE_NOTICE_BOM_BACKFILL_TEXT', 'Add their materials now? They are worked out from each order’s configuration with today’s materials lists and marked as added later.'),
					array(
						array('label' => KText::_('LICENCE_BUTTON_BOM_BACKFILL', 'Add their materials'), 'url' => '', 'class' => 'trigger-licence-bom-backfill'),
						array('label' => KText::_('LICENCE_BUTTON_BOM_BACKFILL_NO', 'No, thanks'), 'url' => '', 'class' => 'trigger-licence-bom-dismiss'),
					),
					self::ADDON_BOM);
			}
		}

		$addons = ($context === 'addon') ? array($addon) : self::ADDONS;

		foreach ($addons as $id) {
			foreach (self::getAddonNotices($id) as $notice) {
				$notices[] = $notice;
			}
		}

		return $notices;
	}

	/**
	 * Preview running, add-on ending at term end, preview ended (spec §10.2-10.4).
	 *
	 * @param string $addon
	 * @return array[]
	 */
	protected static function getAddonNotices($addon) {

		$notices = array();
		$name = self::getAddonName($addon);
		$item = self::getAddon($addon);

		if ($item !== null && self::addonsAreOn()) {

			if ($item['source'] === 'preview' && $item['daysLeft'] !== null) {

				$days = (int) $item['daysLeft'];
				if ($days <= 0) {
					$title = KText::_('LICENCE_NOTICE_PREVIEW_LAST_DAY', 'You are trying {addon} – last day today.');
				}
				elseif ($days === 1) {
					$title = KText::_('LICENCE_NOTICE_PREVIEW_ONE_DAY', 'You are trying {addon} – 1 day left.');
				}
				else {
					$title = KText::_('LICENCE_NOTICE_PREVIEW_DAYS', 'You are trying {addon} – {days} days left.');
				}

				$notices[] = self::notice('preview_running_'.$addon, 'info',
					str_replace(array('{addon}', '{days}'), array($name, (string) $days), $title),
					str_replace('{date}', self::formatDate($item['endsAt']), KText::_('LICENCE_NOTICE_PREVIEW_TEXT', 'The preview ends on {date}. Keep it to go on without interruption.')),
					array(array('label' => KText::_('LICENCE_BUTTON_KEEP_IT', 'Keep it'), 'url' => self::getOrderUrl($addon, 'order'), 'class' => 'cb-licence-keep-it')),
					$addon);
			}
			elseif ($item['endsAtTermEnd'] && $item['daysLeft'] !== null && $item['daysLeft'] <= self::ENDING_NOTICE_DAYS) {

				$text = KText::_('LICENCE_NOTICE_ADDON_ENDING_TEXT', 'It works as usual until then. Afterwards its screens are hidden and your data is kept.');

				if ($addon === self::ADDON_AI) {
					if (self::customersUseAi()) {
						$text .= ' '.KText::_('LICENCE_NOTICE_ADDON_ENDING_CUSTOMERS', 'Your customers’ purchasing systems and API keys stop working with it – tell them in time.');
					}
					if (self::storeUsesApi()) {
						$text .= ' '.KText::_('LICENCE_NOTICE_ADDON_ENDING_CONNECTIONS', 'Your own connections to other systems (API keys and webhooks, for example an ERP sync) stop working with it.');
					}
				}

				$notices[] = self::notice('addon_ending_'.$addon, 'warning',
					str_replace(array('{addon}', '{date}'), array($name, self::formatDate($item['endsAt'])), KText::_('LICENCE_NOTICE_ADDON_ENDING_TITLE', '{addon} ends with your licence term on {date}.')),
					$text,
					array(array('label' => str_replace('{addon}', $name, KText::_('LICENCE_BUTTON_KEEP_ADDON', 'Keep {addon}')), 'url' => self::getOrderUrl($addon, 'order'), 'class' => '')),
					$addon);
			}

			return $notices;
		}

		$ended = self::getEndedAddons();

		if (isset($ended[$addon]) && $ended[$addon]['source'] === 'preview' && (time() - (int) $ended[$addon]['at']) <= self::ENDING_NOTICE_DAYS * 86400) {
			$notices[] = self::notice('preview_ended_'.$addon, 'info',
				str_replace('{addon}', $name, KText::_('LICENCE_NOTICE_PREVIEW_ENDED_TITLE', 'Your preview of {addon} has ended.')),
				KText::_('LICENCE_NOTICE_PREVIEW_ENDED_TEXT', 'Its screens are hidden again. Everything you set up is kept and is back as soon as you order it.'),
				array(array('label' => str_replace('{addon}', $name, KText::_('LICENCE_BUTTON_ORDER', 'Order {addon}')), 'url' => self::getOrderUrl($addon, 'order'), 'class' => '')),
				$addon);
		}

		return $notices;
	}

	/**
	 * The "not part of your licence" card of an add-on (spec §10.1) - in place of its screens, its
	 * settings groups and in the setup assistant.
	 *
	 * @param string $addon
	 * @return array {key, level, title, text, buttons}
	 */
	public static function getNotLicensedNotice($addon) {

		$name = self::getAddonName($addon);
		$buttons = array();

		$orderUrl = self::getOrderUrl($addon, 'order');
		$buttons[] = array('label' => str_replace('{addon}', $name, KText::_('LICENCE_BUTTON_ORDER', 'Order {addon}')), 'url' => $orderUrl, 'class' => 'cb-licence-order');

		$canPreview = self::canPreview($addon);
		if ($canPreview) {
			$buttons[] = array('label' => KText::_('LICENCE_BUTTON_TRY_FREE', 'Try free for 4 weeks'), 'url' => self::getOrderUrl($addon, 'preview'), 'class' => 'cb-licence-try-free');
		}

		return self::notice('not_licensed_'.$addon, 'info',
			str_replace('{addon}', $name, KText::_('LICENCE_NOTICE_NOT_LICENSED_TITLE', '{addon} is not part of your CBX licence')),
			$canPreview
				? KText::_('LICENCE_NOTICE_NOT_LICENSED_TEXT_PREVIEW', 'Add it to your licence to use it here. You can also try it free for 4 weeks.')
				: KText::_('LICENCE_NOTICE_NOT_LICENSED_TEXT', 'Add it to your licence to use it here.'),
			$buttons,
			$addon);
	}

	/**
	 * @param array[] $notices As getNotices() answers
	 * @param bool $asCard
	 * @return string HTML ('' without notices)
	 */
	public static function renderNotices(array $notices, $asCard = false) {

		if (count($notices) === 0) {
			return '';
		}

		ob_start();
		// A store's override of the part is looked at first; the part reads $notices and $asCard
		include KenedoView::findPartPath('com_configbox', 'adminlicense', 'notices');
		return (string) ob_get_clean();
	}

	/**
	 * The card a screen of an unlicensed add-on shows instead of itself (spec §5, back-office
	 * controllers): "{addon} is not part of your CBX licence" with Order / Try free.
	 *
	 * @param string $addon
	 * @return string HTML
	 */
	public static function renderNotLicensedCard($addon) {
		return '<div class="cb-licence-not-licensed" data-addon="'.hsc($addon).'">'.self::renderNotices(array(self::getNotLicensedNotice($addon)), true).'</div>';
	}

	/**
	 * @param string $key
	 * @param string $level
	 * @param string $title
	 * @param string $text
	 * @param array[] $buttons
	 * @param string $addon
	 * @return array
	 */
	protected static function notice($key, $level, $title, $text, array $buttons, $addon = '') {
		// A button without a link (no entitlement yet) is left out - unless it acts in the page.
		$buttons = array_values(array_filter($buttons, function ($button) {
			return $button['url'] !== '' || strpos($button['class'], 'trigger-') === 0;
		}));
		return array('key' => $key, 'level' => $level, 'title' => $title, 'text' => $text, 'buttons' => $buttons, 'addon' => $addon);
	}

	/**
	 * Whether customers use what `ai` gives them: PunchOut accounts or customer API keys.
	 *
	 * @return bool
	 */
	protected static function customersUseAi() {
		$db = KenedoPlatform::getDb();
		try {
			$db->setQuery("SELECT COUNT(*) FROM `#__configbox_api_tokens` WHERE `revoked_at` IS NULL AND `cb_user_id` > 0");
			return (int) $db->loadResult() > 0;
		}
		catch (Throwable $e) {
			return false;
		}
	}

	/**
	 * Whether the store itself uses the API or webhooks.
	 *
	 * @return bool
	 */
	protected static function storeUsesApi() {
		$db = KenedoPlatform::getDb();
		try {
			$db->setQuery("SELECT COUNT(*) FROM `#__configbox_api_tokens` WHERE `revoked_at` IS NULL AND (`cb_user_id` IS NULL OR `cb_user_id` = 0)");
			return (int) $db->loadResult() > 0;
		}
		catch (Throwable $e) {
			return false;
		}
	}

	/**
	 * @param string $date Y-m-d
	 * @return string In the reader's date format
	 */
	public static function formatDate($date) {
		return ($date === '' || $date === null) ? '' : KenedoTimeHelper::getFormattedOnly($date, 'date');
	}

	/**
	 * @param int $timestamp
	 * @return string In the reader's zone and date format
	 */
	public static function formatTimestamp($timestamp) {
		return ($timestamp > 0) ? KenedoTimeHelper::getFormatted($timestamp, 'date') : '-';
	}

	// ---------------------------------------------------------------------------------------------
	// Names and links
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param string $addon
	 * @return string The add-on's name in the reader's language
	 */
	public static function getAddonName($addon) {
		switch ($addon) {
			case self::ADDON_PORTAL:
				return KText::_('LICENCE_ADDON_PORTAL', 'Sales partner portal');
			case self::ADDON_AI:
				return KText::_('LICENCE_ADDON_AI', 'AI agents, procurement and API');
			case self::ADDON_BOM:
				return KText::_('LICENCE_ADDON_BOM', 'Bill of materials');
		}
		return (string) $addon;
	}

	/**
	 * A link of the client portal, as the entitlement names it. The install never builds website
	 * URLs itself (spec §7.3).
	 *
	 * @param string $addon '' for the licence overview
	 * @param string $kind portal | order | preview
	 * @return string '' when the entitlement has none
	 */
	public static function getOrderUrl($addon, $kind = 'order') {

		$entitlement = self::getEntitlement();

		if ($entitlement === null) {
			// A paused or refused token still carries the links the customer needs to fix it.
			$peek = ConfigboxLicenseVerifier::peek((string) self::getVar(self::VAR_ENTITLEMENT));
			$links = (is_array($peek) && isset($peek['links']) && is_array($peek['links'])) ? $peek['links'] : array();
		}
		else {
			$links = (isset($entitlement['links']) && is_array($entitlement['links'])) ? $entitlement['links'] : array();
		}

		if (empty($links[$kind])) {
			return '';
		}

		$url = str_replace('{addon}', rawurlencode((string) $addon), (string) $links[$kind]);

		return (preg_match('#^https?://#i', $url) === 1) ? $url : '';
	}

	/**
	 * Whether a preview of the add-on can still be started (once per add-on per licence).
	 *
	 * @param string $addon
	 * @return bool
	 */
	public static function canPreview($addon) {
		$entitlement = self::getEntitlement();
		if ($entitlement === null || empty($entitlement['previews']['available']) || !is_array($entitlement['previews']['available'])) {
			return false;
		}
		return in_array($addon, $entitlement['previews']['available'], true);
	}

	/**
	 * The link to the licence screen of the back office.
	 *
	 * @return string
	 */
	public static function getLicenceScreenLink() {
		return KLink::getRoute('index.php?option=com_configbox&controller=adminlicense', false);
	}

	// ---------------------------------------------------------------------------------------------
	// The installation
	// ---------------------------------------------------------------------------------------------

	/**
	 * This installation as the licence server knows it: a proof of the key (never the key), an
	 * identity bound to the address, the versions.
	 *
	 * The same construction as the vendor relay's install identity
	 * (ConfigboxChatVendorRelayHelper::getInstallIdentity()) with its own prefix, so a hub record can
	 * never be replayed at the licence server.
	 *
	 * @return array{identity: string, proof: string, siteUrl: string}
	 */
	public static function getIdentity() {

		if (self::$identity !== null) {
			return self::$identity;
		}

		$key = self::getLicenseKey();
		$siteUrl = self::getSiteUrl();

		$proof = ($key !== '') ? hash('sha256', 'cbx-licence-proof|v1|'.$key) : '';
		$identity = ($proof !== '')
			? 'cbx-'.substr(hash('sha256', $proof.'|'.$siteUrl), 0, 40)
			: 'site-'.substr(hash('sha256', $siteUrl), 0, 40);

		return self::$identity = array(
			'identity' => $identity,
			'proof' => $proof,
			'siteUrl' => $siteUrl,
		);
	}

	/**
	 * @return string The stored licence key, upper-case, or ''
	 */
	protected static function getLicenseKey() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `product_key` FROM `#__configbox_config` LIMIT 1");
		return strtoupper(trim((string) $db->loadResult()));
	}

	/**
	 * @return string The key's last four characters, for the licence screen
	 */
	public static function getKeyEnding() {
		$key = self::getLicenseKey();
		return ($key !== '') ? substr($key, -4) : '';
	}

	/**
	 * The INSTALLATION's base URL - what the licence identifies (getIdentity(), the entitlement's `aud`
	 * and `host`). The same in a web request, a console command and a scheduled run: a different URL
	 * would be a different identity, and the entitlement would not be this site's.
	 *
	 * A web request uses the address it was made to (the platform's own, see getClaimedSiteUrl()) and
	 * records it in the system var licence_site_url - so a copied database on another web host still
	 * needs an entitlement of its own.
	 *
	 * The console uses that recorded address and nothing it is told on the command line: Joomla's
	 * --live-site (or WP-CLI's --url) says which URLs a command should PRINT - an export for the live
	 * store run on staging - not which installation runs it, and cron has no host at all. Before any
	 * web request recorded one, the console falls back to getClaimedSiteUrl(). The one command that
	 * may bind the licence to a host from the console is `configbox:licence:dev-install`
	 * (installDevEntitlement(), which records the host it is given).
	 *
	 * @return string https://host[/path], lowercased, no trailing slash
	 */
	public static function getSiteUrl() {

		if (php_sapi_name() === 'cli') {
			$recorded = (string) self::getVar(self::VAR_SITE_URL);
			if ($recorded !== '') {
				return $recorded;
			}
		}

		return self::getClaimedSiteUrl();
	}

	/**
	 * The address this call claims for itself: the platform's own (WordPress and Magento know it on the
	 * console too; Joomla's console takes it from --live-site or live_site). Where it is missing or a
	 * placeholder (Joomla's console without either) the fallbacks are HTTP_HOST, the recorded address
	 * (system var licence_site_url), then the store website. A platform whose base URL follows the
	 * request - Magento with a domain per store view - names the one address of the installation in
	 * getInstallationUrl(). A web request records what it finds; the console never does.
	 *
	 * @return string https://host[/path], lowercased, no trailing slash
	 */
	protected static function getClaimedSiteUrl() {

		$platform = KenedoPlatform::p();
		$siteUrl = (string) (method_exists($platform, 'getInstallationUrl') ? $platform->getInstallationUrl() : $platform->getUrlBase());
		$isConsole = (php_sapi_name() === 'cli');

		if ($siteUrl === '' || strpos($siteUrl, 'joomla.invalid') !== false) {

			$isConsole = true;

			// The placeholder is no address: without a fallback the site has none (getNotReady()).
			$siteUrl = '';

			$envHost = (string) getenv('HTTP_HOST');

			if ($envHost !== '') {
				$siteUrl = 'https://'.$envHost;
			}
			elseif ((string) self::getVar(self::VAR_SITE_URL) !== '') {
				$siteUrl = (string) self::getVar(self::VAR_SITE_URL);
			}
			else {
				$db = KenedoPlatform::getDb();
				$db->setQuery("SELECT `shopwebsite` FROM `#__configbox_shopdata` LIMIT 1");
				$website = trim((string) $db->loadResult());
				if ($website !== '') {
					$siteUrl = (preg_match('#^https?://#i', $website) === 1) ? $website : 'https://'.$website;
				}
			}
		}

		$siteUrl = 'https://'.rtrim(strtolower((string) preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', $siteUrl)), '/');

		if (!$isConsole && $siteUrl !== 'https://' && (string) self::getVar(self::VAR_SITE_URL) !== $siteUrl) {
			self::setVar(self::VAR_SITE_URL, $siteUrl);
		}

		return $siteUrl;
	}

	/**
	 * @return string The host of getSiteUrl()
	 */
	public static function getSiteHost() {
		return strtolower((string) parse_url(self::getSiteUrl(), PHP_URL_HOST));
	}

	/**
	 * @param string $host
	 * @return bool Whether the host is a development host (spec §7.8, decision D10)
	 */
	public static function isDevelopmentHost($host) {

		$host = strtolower(trim((string) $host));

		if ($host === '') {
			return false;
		}

		if (in_array($host, self::DEVELOPMENT_HOSTS, true)) {
			return true;
		}

		foreach (self::DEVELOPMENT_SUFFIXES as $suffix) {
			if (substr($host, -strlen($suffix)) === $suffix && strlen($host) > strlen($suffix)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The development mode: a development host on which `configbox:licence:dev-install` ran. Only
	 * then is the mock's test key accepted (ConfigboxLicenseVerifier::getTestKey()).
	 *
	 * @return bool
	 */
	public static function isDevModeOn() {
		return ((string) self::getVar(self::VAR_DEV_MODE) === '1' && self::isDevelopmentHost(self::getSiteHost()));
	}

	/**
	 * @return string The licence server's base URL, or '' (`self` on a host that is not a development host)
	 */
	public static function getServerUrl() {

		$url = trim((string) self::getVar(self::VAR_SERVER_URL));

		if ($url === '') {
			$url = self::DEFAULT_SERVER_URL;
		}

		if ($url === self::SERVER_SELF) {
			if (!self::isDevelopmentHost(self::getSiteHost())) {
				return '';
			}
			// A host that does not serve the component's directory says where its mock answers (Magento).
			if (method_exists(KenedoPlatform::p(), 'getLicenceMockPath')) {
				return self::getSiteUrl().KenedoPlatform::p()->getLicenceMockPath();
			}
			return self::getSiteUrl().self::getComponentUrlPath().self::MOCK_PATH;
		}

		return rtrim($url, '/');
	}

	/**
	 * The component's URL path below the site (for the development mock), the same in a web request
	 * and on the console - whose URLs are placeholders, so it is read off the file system.
	 *
	 * @return string e.g. /components/com_configbox
	 */
	public static function getComponentUrlPath() {

		$componentDir = rtrim(str_replace('\\', '/', (string) KenedoPlatform::p()->getComponentDir('com_configbox')), '/');

		foreach (array('JPATH_ROOT', 'ABSPATH', 'BP') as $constant) {
			if (defined($constant)) {
				$root = rtrim(str_replace('\\', '/', (string) constant($constant)), '/');
				if ($root !== '' && strpos($componentDir, $root.'/') === 0) {
					return substr($componentDir, strlen($root));
				}
			}
		}

		return rtrim(dirname((string) parse_url((string) KenedoPlatform::p()->getUrlAssets(), PHP_URL_PATH)), '/');
	}

	// ---------------------------------------------------------------------------------------------
	// The check
	// ---------------------------------------------------------------------------------------------

	/**
	 * Whether a request may check now: a server is configured, the installation has what a check sends
	 * (getNotReady()), and the day's check is due (another UTC
	 * day than the last success, a nudge's hint or another identity), and the last attempt is long
	 * enough ago (an hour after a failure, a minute after a hint).
	 *
	 * @return bool
	 */
	public static function isDue() {

		if (self::getServerUrl() === '' || self::getNotReady() !== null) {
			return false;
		}

		$sinceAttempt = time() - (int) self::getVar(self::VAR_LAST_ATTEMPT);
		$hint = (int) self::getVar(self::VAR_REFRESH_HINT) > 0;

		if ($hint || self::$identityChanged) {
			return $sinceAttempt >= self::RATE_LIMIT_SECONDS;
		}

		if ((string) self::getVar(self::VAR_CHECKED_ON) === self::today()) {
			return false;
		}

		// A failed attempt today: an hour later at the earliest. No backoff ladder.
		return $sinceAttempt >= self::RETRY_AFTER_FAILURE || (string) self::getVar(self::VAR_LAST_ERROR) === '';
	}

	/**
	 * Called once per web request (observers/System.php): when the day's check is due, run it after
	 * the response is sent. Where PHP-FPM cannot finish the response first, only in the back office.
	 *
	 * @return void
	 */
	public static function scheduleDailyCheck() {

		if (self::$scheduled || php_sapi_name() === 'cli') {
			return;
		}

		try {
			// Reading the entitlement notices a changed identity (copied database, new address).
			self::getEntitlement();

			if (!self::isDue()) {
				return;
			}

			if (!function_exists('fastcgi_finish_request') && !KenedoPlatform::p()->isAdminArea()) {
				return;
			}
		}
		catch (Throwable $e) {
			return;
		}

		self::$scheduled = true;

		// Registered from inside a shutdown function, so it runs after every other one - the host's
		// session and the search index flush have done their work before the response is closed.
		register_shutdown_function(function () {
			register_shutdown_function(array('ConfigboxLicense', 'runAfterResponse'), 'daily');
		});
	}

	/**
	 * Closes the response (PHP-FPM), then checks. Never throws, never prints.
	 *
	 * @param string $trigger
	 * @return void
	 */
	public static function runAfterResponse($trigger = 'daily') {

		if (function_exists('fastcgi_finish_request')) {
			@fastcgi_finish_request();
		}

		ignore_user_abort(true);

		try {
			self::refresh($trigger);
		}
		catch (Throwable $e) {
			KLog::log('Licence: the check after the response failed. '.$e->getMessage(), 'warning');
		}
	}

	/**
	 * Pulls the entitlement from the licence server. Never call this before a visitor's response has
	 * been sent (runAfterResponse(), the console, Check now in the back office).
	 *
	 * @param string $trigger daily | manual | nudge | key_changed | install
	 * @return array{ok: bool, code: string, message: string}
	 */
	public static function refresh($trigger = 'daily') {

		$url = self::getServerUrl();

		if ($url === '') {
			return self::result(false, 'NO_SERVER', 'No licence server is configured.');
		}

		// Nothing the server could answer - no request, no failure recorded, the schedule unchanged.
		$notReady = self::getNotReady();
		if ($notReady !== null) {
			return $notReady;
		}

		if (!self::acquireLock()) {
			return self::result(false, 'BUSY', 'Another request is checking the licence right now.');
		}

		try {
			$result = self::doRefresh($url, $trigger);
		}
		catch (Throwable $e) {
			$result = self::recordFailure('EXCEPTION', $e->getMessage());
		}

		self::setVar(self::VAR_LOCK, '0');
		self::flushCache();

		if ($result['ok']) {
			self::noteAddonChanges();
		}

		return $result;
	}

	/**
	 * Whether this installation has what a check sends: a site address with a host, and (for any
	 * server but the development mock, which needs no key) the proof of a licence key. A fresh
	 * install set up from the console has neither until a web request recorded its address and a key
	 * was entered; a check then would only earn the server's BAD_REQUEST and log it as a failure.
	 *
	 * Not ready is not a failure: refresh() returns this result without a request, and nothing of
	 * the stored licence or the daily schedule changes.
	 *
	 * @return array{ok: bool, code: string, message: string}|null NOT_READY, or null when a check can run
	 */
	public static function getNotReady() {

		$identity = self::getIdentity();
		$reasons = array();

		if ((string) parse_url($identity['siteUrl'], PHP_URL_HOST) === '') {
			$reasons[] = KText::_('LICENCE_NOT_READY_NO_SITE_URL', 'No site address recorded yet: open the site once in a browser, or run the command with --live-site (WP-CLI: --url).');
		}

		if ($identity['proof'] === '' && trim((string) self::getVar(self::VAR_SERVER_URL)) !== self::SERVER_SELF) {
			$reasons[] = KText::_('LICENCE_NOT_READY_NO_KEY', 'No licence key entered: enter it on the Licence screen in the back office.');
		}

		return $reasons ? self::result(false, 'NOT_READY', implode(' ', $reasons)) : null;
	}

	/**
	 * @param string $url
	 * @param string $trigger
	 * @return array{ok: bool, code: string, message: string}
	 */
	protected static function doRefresh($url, $trigger) {

		self::setVar(self::VAR_LAST_ATTEMPT, (string) time());

		$identity = self::getIdentity();
		$nonce = ConfigboxLicenseVerifier::base64UrlEncode(random_bytes(16));

		$body = array(
			'schema' => 1,
			'install' => array(
				'proof' => $identity['proof'],
				'identity' => $identity['identity'],
				'siteUrl' => $identity['siteUrl'],
				'platform' => (string) KenedoPlatform::getName(),
				'platformVersion' => (string) self::safe(function () { return KenedoPlatform::p()->getVersionShort(); }),
				'cbxVersion' => (string) self::safe(function () { return KenedoPlatform::p()->getApplicationVersion(); }),
				'engineVersion' => (string) self::safe(function () { return cbGetEngineVersionForLicence(); }),
				'phpVersion' => PHP_VERSION,
				'ioncubeLoader' => function_exists('ioncube_loader_version') ? (string) ioncube_loader_version() : '',
			),
			'trigger' => (string) $trigger,
			'lastIat' => (int) self::getVar(self::VAR_ENTITLEMENT_IAT),
			'nonce' => $nonce,
		);

		$response = self::post($url.'/v1/entitlement', json_encode($body), 'application/json');

		if ($response['status'] === 0) {
			return self::recordFailure('UNREACHABLE', $response['error']);
		}

		$decoded = json_decode($response['body'], true);

		if ($response['status'] !== 200) {
			$code = (is_array($decoded) && !empty($decoded['code'])) ? (string) $decoded['code'] : 'HTTP_'.$response['status'];
			$detail = (is_array($decoded) && !empty($decoded['detail'])) ? (string) $decoded['detail'] : 'The licence server answered '.$response['status'].'.';
			return self::recordFailure($code, $detail);
		}

		if (!is_array($decoded) || empty($decoded['entitlement']) || !is_string($decoded['entitlement'])) {
			return self::recordFailure('BAD_RESPONSE', 'The licence server sent no entitlement.');
		}

		$payload = ConfigboxLicenseVerifier::verify($decoded['entitlement'], array(
			'aud' => $identity['identity'],
			'host' => strtolower((string) parse_url($identity['siteUrl'], PHP_URL_HOST)),
			'nonce' => $nonce,
		));

		if ($payload === null) {
			$error = (string) ConfigboxLicenseVerifier::getLastError();
			KLog::log('Licence: the licence server sent an entitlement that does not verify - discarded, the stored one stays. '.$error, 'warning');
			return self::recordFailure('BAD_TOKEN', $error);
		}

		self::store($decoded['entitlement'], $payload);

		return self::result(true, 'OK', KText::_('LICENCE_CHECK_OK', 'Licence checked just now.'));
	}

	/**
	 * Stores a verified entitlement and marks the day as checked.
	 *
	 * @param string $jws
	 * @param array $payload
	 * @return void
	 */
	protected static function store($jws, array $payload) {
		self::setVar(self::VAR_ENTITLEMENT, $jws);
		self::setVar(self::VAR_ENTITLEMENT_IAT, (string) (isset($payload['iat']) ? (int) $payload['iat'] : time()));
		self::setVar(self::VAR_CHECKED_ON, self::today());
		self::setVar(self::VAR_LAST_SUCCESS, (string) time());
		self::setVar(self::VAR_LAST_ERROR, '');
		self::setVar(self::VAR_FIRST_FAILURE, '0');
		self::setVar(self::VAR_REFRESH_HINT, '0');
	}

	/**
	 * A failed check changes nothing but the record: the stored entitlement keeps applying.
	 *
	 * @param string $code
	 * @param string $message
	 * @return array
	 */
	protected static function recordFailure($code, $message) {

		self::setVar(self::VAR_LAST_ERROR, $code.': '.$message);

		if ((int) self::getVar(self::VAR_FIRST_FAILURE) <= 0) {
			self::setVar(self::VAR_FIRST_FAILURE, (string) time());
		}

		KLog::log('Licence: the check failed ('.$code.'). '.$message.' The stored entitlement keeps applying; the next attempt is an hour later at the earliest.', 'warning');

		$text = ($code === 'KEY_UNKNOWN')
			? KText::_('LICENCE_NOTICE_KEY_UNKNOWN_TITLE', 'Your licence key was not recognised.')
			: KText::_('LICENCE_CHECK_FAILED', 'The licence server could not be reached. Try again later.');

		return self::result(false, $code, $text);
	}

	/**
	 * Check now: the licence screen's button, the "could not check" notice, a saved key. One a
	 * minute.
	 *
	 * @param string $trigger manual | key_changed
	 * @return array{ok: bool, code: string, message: string}
	 */
	public static function checkNow($trigger = 'manual') {

		// Not ready changes nothing - not even the lock (refresh() answers the same).
		if (self::getServerUrl() !== '') {
			$notReady = self::getNotReady();
			if ($notReady !== null) {
				return $notReady;
			}
		}

		$since = time() - (int) self::getVar(self::VAR_LAST_ATTEMPT);

		if ($trigger === 'manual' && $since < self::RATE_LIMIT_SECONDS) {
			return self::result(false, 'RATE_LIMITED', str_replace('{seconds}', (string) (self::RATE_LIMIT_SECONDS - $since), KText::_('LICENCE_CHECK_RATE_LIMITED', 'The licence was checked a moment ago. Try again in {seconds} seconds.')));
		}

		self::setVar(self::VAR_LOCK, '0');

		return self::refresh($trigger);
	}

	// ---------------------------------------------------------------------------------------------
	// The nudge (spec §7.6)
	// ---------------------------------------------------------------------------------------------

	/**
	 * Checks a nudge from the website: a signed JWS for this installation, recent. It carries no
	 * entitlement - only a reason to pull - so a forged or replayed one can at most cause one extra
	 * call (rate-limited).
	 *
	 * @param string $jws
	 * @return array{ok: bool, code: string, message: string}
	 */
	public static function acceptNudge($jws) {

		$identity = self::getIdentity();

		$payload = ConfigboxLicenseVerifier::verify($jws, array(
			'typ' => ConfigboxLicenseVerifier::TYP_NUDGE,
			'aud' => $identity['identity'],
		));

		if ($payload === null) {
			return self::result(false, 'INVALID_NUDGE', (string) ConfigboxLicenseVerifier::getLastError());
		}

		if (!isset($payload['iat']) || abs(time() - (int) $payload['iat']) > 600) {
			return self::result(false, 'STALE_NUDGE', 'The nudge is older than ten minutes.');
		}

		self::setVar(self::VAR_REFRESH_HINT, (string) time());
		self::flushCache();

		return self::result(true, 'ACCEPTED', 'The licence is checked right after this answer.');
	}

	// ---------------------------------------------------------------------------------------------
	// Development
	// ---------------------------------------------------------------------------------------------

	/**
	 * Installs a full development entitlement from the local mock (build/licence-mock): all three
	 * add-ons, complimentary. Development hosts only. Switches enforcement on for this site, so its
	 * gates behave as in production.
	 *
	 * @param array $mockState Optional state for the mock (see build/licence-mock/server.php)
	 * @return array{ok: bool, code: string, message: string}
	 */
	public static function installDevEntitlement(array $mockState = array()) {

		// The one console command that binds the licence to the host it is given (HTTP_HOST or
		// --live-site): a slot copied from another site starts out with that site's recorded address.
		$siteUrl = self::getClaimedSiteUrl();
		$host = strtolower((string) parse_url($siteUrl, PHP_URL_HOST));

		if (!self::isDevelopmentHost($host)) {
			return self::result(false, 'NOT_A_DEVELOPMENT_HOST', 'The development entitlement installs on development hosts only ('.$host.' is not one).');
		}

		self::setVar(self::VAR_SITE_URL, $siteUrl);

		$file = KenedoPlatform::p()->getComponentDir('com_configbox').'/build/licence-mock/server.php';

		if (!is_file($file)) {
			return self::result(false, 'NO_MOCK', 'The development licence mock is not part of this installation (build/licence-mock/).');
		}

		self::setVar(self::VAR_SERVER_URL, self::SERVER_SELF);
		self::setVar(self::VAR_DEV_MODE, '1');
		self::flushCache();

		self::writeMockState($mockState ?: self::getDefaultMockState());

		return self::checkNow('install');
	}

	/**
	 * Switches the development entitlement off again: the mock, the development mode and the token go.
	 * The site then checks with the production server (DEFAULT_SERVER_URL) like any other.
	 *
	 * @return void
	 */
	public static function removeDevEntitlement() {
		foreach (array(self::VAR_SERVER_URL, self::VAR_DEV_MODE, self::VAR_ENTITLEMENT, self::VAR_ENTITLEMENT_IAT, self::VAR_CHECKED_ON,
			self::VAR_LAST_ERROR, self::VAR_LAST_SUCCESS, self::VAR_LAST_ATTEMPT, self::VAR_FIRST_FAILURE, self::VAR_REFRESH_HINT) as $var) {
			self::setVar($var, '');
		}
		self::flushCache();
	}

	/**
	 * What the mock answers by default: every add-on, complimentary, for a year; a long `exp` so an
	 * idle development site does not pause its add-ons.
	 *
	 * @return array
	 */
	public static function getDefaultMockState() {
		return array(
			'addons' => array(
				array('id' => 'portal', 'source' => 'complimentary'),
				array('id' => 'ai', 'source' => 'complimentary'),
				array('id' => 'bom', 'source' => 'complimentary'),
			),
			'previews' => array('available' => array(), 'used' => array()),
			'licence' => array('status' => 'active', 'renews' => true),
			'expSeconds' => 365 * 86400,
		);
	}

	/**
	 * @return string The mock's state file (component data dir, per site)
	 */
	public static function getMockStateFile() {
		return KenedoPlatform::p()->getComponentDir('com_configbox').'/data/licence-mock/state.json';
	}

	/**
	 * @param array $state
	 * @return void
	 */
	public static function writeMockState(array $state) {
		$file = self::getMockStateFile();
		if (!is_dir(dirname($file))) {
			mkdir(dirname($file), 0775, true);
		}
		file_put_contents($file, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
	}

	/**
	 * @return array
	 */
	public static function readMockState() {
		$file = self::getMockStateFile();
		$state = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
		return is_array($state) ? $state : array();
	}

	// ---------------------------------------------------------------------------------------------
	// Add-ons that end and come back (spec §6)
	// ---------------------------------------------------------------------------------------------

	/**
	 * After a successful check: remembers when each add-on stopped being licensed (for the 90-day
	 * export and the "preview ended" notice) and offers the BOM backfill once when the bill of
	 * materials comes back (decision D7).
	 *
	 * @return void
	 */
	protected static function noteAddonChanges() {

		$ended = json_decode((string) self::getVar(self::VAR_ENDED), true);
		$ended = is_array($ended) ? $ended : array();
		$changed = false;

		foreach (self::ADDONS as $addon) {

			$licensed = self::has($addon);

			if ($licensed && isset($ended[$addon])) {
				// Back. The bill of materials offers to fill in what orders missed meanwhile.
				if ($addon === self::ADDON_BOM && !empty($ended[$addon]['at'])) {
					self::setVar(self::VAR_BOM_BACKFILL, (string) (int) $ended[$addon]['at']);
				}
				unset($ended[$addon]);
				$changed = true;
			}
			elseif (!$licensed && !isset($ended[$addon]) && self::wasEverLicensed($addon)) {
				$listed = self::getListedAddon($addon);
				$ended[$addon] = array(
					'at' => time(),
					'source' => ($listed !== null) ? $listed['source'] : (isset($ended[$addon]['source']) ? $ended[$addon]['source'] : ''),
				);
				$changed = true;
			}
		}

		// Remembered as licensed, so an add-on that never was does not "end".
		$seen = json_decode((string) self::getVar('licence_addons_seen'), true);
		$seen = is_array($seen) ? $seen : array();
		foreach (self::ADDONS as $addon) {
			if (self::has($addon) && empty($seen[$addon])) {
				$listed = self::getListedAddon($addon);
				$seen[$addon] = ($listed !== null) ? $listed['source'] : 'ordered';
				self::setVar('licence_addons_seen', json_encode($seen));
			}
		}

		if ($changed) {
			self::setVar(self::VAR_ENDED, json_encode($ended));
		}
	}

	/**
	 * @param string $addon
	 * @return bool
	 */
	protected static function wasEverLicensed($addon) {
		$seen = json_decode((string) self::getVar('licence_addons_seen'), true);
		return is_array($seen) && !empty($seen[$addon]);
	}

	/**
	 * Whether this store has the add-on in its licence history and it did not end: it was licensed at
	 * a successful check, and no later successful check found it gone. For visitor pages that must
	 * tell "this store does not offer it" from "not available right now" (has() is false either way).
	 *
	 * @param string $addon
	 * @return bool
	 */
	public static function hadAddon($addon) {
		$ended = self::getEndedAddons();
		return self::wasEverLicensed($addon) && !isset($ended[$addon]);
	}

	/**
	 * Add-ons that ended, with when.
	 *
	 * @return array addon => {at: int, source: string}
	 */
	public static function getEndedAddons() {
		$ended = json_decode((string) self::getVar(self::VAR_ENDED), true);
		return is_array($ended) ? $ended : array();
	}

	/**
	 * Whether the data of an ended add-on may still be downloaded (90 days, D5).
	 *
	 * @param string $addon
	 * @return bool
	 */
	public static function mayExport($addon) {
		if (self::has($addon)) {
			return true;
		}
		$ended = self::getEndedAddons();
		return isset($ended[$addon]) && (time() - (int) $ended[$addon]['at']) <= self::EXPORT_DAYS * 86400;
	}

	// ---------------------------------------------------------------------------------------------
	// Storage
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param string $key
	 * @return string|null
	 */
	public static function getVar($key) {

		if (self::$vars === null) {
			self::$vars = array();
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `key`, `value` FROM `#__configbox_system_vars` WHERE `key` LIKE 'licence\\_%'");
			foreach ((array) $db->loadAssocList() as $row) {
				self::$vars[$row['key']] = $row['value'];
			}
		}

		return isset(self::$vars[$key]) ? self::$vars[$key] : null;
	}

	/**
	 * @param string $key
	 * @param string $value
	 * @return void
	 */
	public static function setVar($key, $value) {
		ConfigboxSystemVars::setVar($key, (string) $value);
		if (self::$vars !== null) {
			self::$vars[$key] = (string) $value;
		}
	}

	/**
	 * Forget what this request read (after a refresh, and for tests).
	 *
	 * @return void
	 */
	public static function flushCache() {
		self::$vars = null;
		self::$entitlement = false;
		self::$storedError = '';
		self::$memoHas = array();
		self::$memoStrict = array();
		self::$verifiedNoted = false;
		self::$identity = null;
		if (class_exists('ConfigboxAddonHelper', false) && method_exists('ConfigboxAddonHelper', 'flushEntitlement')) {
			ConfigboxAddonHelper::flushEntitlement();
		}
	}

	/**
	 * Takes the lease. Not atomic, and need not be: two requests that both call cost one extra call.
	 *
	 * @return bool
	 */
	protected static function acquireLock() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `value` FROM `#__configbox_system_vars` WHERE `key` = '".self::VAR_LOCK."'");
		$held = (int) $db->loadResult();
		if ($held > 0 && (time() - $held) < self::LOCK_LEASE) {
			return false;
		}
		self::setVar(self::VAR_LOCK, (string) time());
		return true;
	}

	// ---------------------------------------------------------------------------------------------
	// Plumbing
	// ---------------------------------------------------------------------------------------------

	/**
	 * One POST with verified TLS. Redirects are not followed.
	 *
	 * @param string $url
	 * @param string $body
	 * @param string $contentType
	 * @return array{status: int, body: string, error: string}
	 */
	public static function post($url, $body, $contentType) {

		if (stripos($url, 'https://') !== 0) {
			return array('status' => 0, 'body' => '', 'error' => 'The licence server must be addressed over HTTPS.');
		}

		$handle = curl_init($url);

		curl_setopt_array($handle, array(
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => $body,
			CURLOPT_HTTPHEADER => array('Content-Type: '.$contentType, 'Accept: application/json'),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT => 10,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
		));

		$raw = curl_exec($handle);

		// The development mock is this site itself. In a container the site's name can lead to a proxy that
		// is not there, while the container's own web server has the site: try that one, TLS verified as ever.
		if ($raw === false && curl_errno($handle) === CURLE_COULDNT_CONNECT && self::getServerUrl() !== '' && strpos($url, self::getServerUrl()) === 0
			&& trim((string) self::getVar(self::VAR_SERVER_URL)) === self::SERVER_SELF) {
			curl_setopt($handle, CURLOPT_CONNECT_TO, array(parse_url($url, PHP_URL_HOST).':'.(parse_url($url, PHP_URL_PORT) ?: 443).':127.0.0.1:443'));
			$raw = curl_exec($handle);
		}

		$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		$error = curl_error($handle);


		return array(
			'status' => ($raw === false) ? 0 : $status,
			'body' => is_string($raw) ? $raw : '',
			'error' => ($raw === false) ? $error : '',
		);
	}

	/**
	 * @param bool $ok
	 * @param string $code
	 * @param string $message
	 * @return array{ok: bool, code: string, message: string}
	 */
	protected static function result($ok, $code, $message) {
		return array('ok' => (bool) $ok, 'code' => (string) $code, 'message' => (string) $message);
	}

	/**
	 * @return string Today in UTC, Y-m-d
	 */
	public static function today() {
		return gmdate('Y-m-d');
	}

	/**
	 * Days from today (UTC) to a date, the date itself counting: ending today = 0.
	 *
	 * @param string $date Y-m-d
	 * @return int
	 */
	public static function daysUntil($date) {
		$end = strtotime($date.' 00:00:00 UTC');
		$today = strtotime(self::today().' 00:00:00 UTC');
		return ($end === false) ? 0 : (int) round(($end - $today) / 86400);
	}

	/**
	 * @param callable $callable
	 * @return mixed '' when it throws
	 */
	protected static function safe($callable) {
		try {
			return $callable();
		}
		catch (Throwable $e) {
			return '';
		}
	}

}

/**
 * The engine version this component runs (helpers/ENGINE_VERSION), for the licence request.
 *
 * @return string
 */
function cbGetEngineVersionForLicence() {
	$file = KenedoPlatform::p()->getComponentDir('com_configbox').'/helpers/ENGINE_VERSION';
	if (!is_file($file)) {
		return '';
	}
	$lines = file($file, FILE_IGNORE_NEW_LINES);
	return trim((string) (isset($lines[0]) ? $lines[0] : ''));
}
