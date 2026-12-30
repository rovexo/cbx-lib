<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Store\Licence\AddonGrace;
use Rovexo\CbxCore\Store\Licence\AddonHistory;
use Rovexo\CbxCore\Store\Licence\AddonNames;
use Rovexo\CbxCore\Store\Licence\AddonNotices;
use Rovexo\CbxCore\Store\Licence\Addons;
use Rovexo\CbxCore\Store\Licence\CheckReadiness;
use Rovexo\CbxCore\Store\Licence\CheckRequest;
use Rovexo\CbxCore\Store\Licence\ControllerGate;
use Rovexo\CbxCore\Store\Licence\DailyCheck;
use Rovexo\CbxCore\Store\Licence\DevelopmentEntitlement;
use Rovexo\CbxCore\Store\Licence\DevelopmentHosts;
use Rovexo\CbxCore\Store\Licence\EntitlementAddons;
use Rovexo\CbxCore\Store\Licence\GateRefusal;
use Rovexo\CbxCore\Store\Licence\InstallationAddress;
use Rovexo\CbxCore\Store\Licence\InstallationIdentity;
use Rovexo\CbxCore\Store\Licence\LicenceCheck;
use Rovexo\CbxCore\Store\Licence\LicenceClock;
use Rovexo\CbxCore\Store\Licence\LicenceLinks;
use Rovexo\CbxCore\Store\Licence\LicenceMemory;
use Rovexo\CbxCore\Store\Licence\LicenceMenu;
use Rovexo\CbxCore\Store\Licence\LicenceNotices;
use Rovexo\CbxCore\Store\Licence\LicenceServer;
use Rovexo\CbxCore\Store\Licence\LicenceState;
use Rovexo\CbxCore\Store\Licence\LicenceTransport;
use Rovexo\CbxCore\Store\Licence\LicenceVariables;
use Rovexo\CbxCore\Store\Licence\NoticeBuilder;
use Rovexo\CbxCore\Store\Licence\NoticeRenderer;
use Rovexo\CbxCore\Store\Licence\Nudges;
use Rovexo\CbxCore\Store\Licence\StoredEntitlement;

/**
 * ConfigboxLicense - the name from before the namespaces: THE LICENCE, which product add-ons this store may
 * use, and everything around it - the stored entitlement, the daily check, Check now, the website's nudge,
 * notices, links. Every method forwards to a service; new code asks for that.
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
 *
 * Rovexo\CbxCore\Store\Licence:
 *   Addons                  THE ANSWER: has(), hasAll()
 *   EntitlementAddons       what the stored token lists, read strictly
 *   AddonGrace              the grace of a token that cannot be used right now
 *   StoredEntitlement       the stored token, checked for this installation
 *   LicenceState            the state as one word, unchecked, check failing, the address's role, catalog locked
 *   ControllerGate          the back-office screens of each add-on and what an unlicensed task gets
 *   LicenceMenu             the back-office menu under this licence
 *   LicenceNotices, AddonNotices, NoticeBuilder, NoticeRenderer   the notices and their HTML
 *   AddonNames, LicenceLinks   names and the client portal's links
 *   InstallationIdentity, InstallationAddress, DevelopmentHosts, LicenceServer   who asks, and whom
 *   DailyCheck, LicenceCheck, CheckReadiness, CheckRequest, LicenceTransport   the check; the transport is the
 *                           one place a request leaves for the licence server
 *   Nudges                  the website's nudge
 *   DevelopmentEntitlement  the development mock's entitlement
 *   AddonHistory            add-ons that ended and came back
 *   LicenceVariables, LicenceMemory, LicenceClock   the licence_* system variables, forgetting, the time
 *
 * What callers always passed (an add-on as any text, NULL, a number as text) is made the type the service
 * takes here. The encoded engine calls getVar(), getIdentity(), getSiteUrl(), getSiteHost() and isEnforced()
 * by this name.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxLicense {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const ADDON_PORTAL = Addons::PORTAL;
	const ADDON_AI = Addons::AI;
	const ADDON_BOM = Addons::BOM;

	const ADDONS = Addons::ALL;

	/**
	 * The production licence server (v5 - CBX 4's signed entitlements; the request goes to
	 * <this>/v1/entitlement). A site can name another in the system var `licence_server_url` (`self` =
	 * this site's development mock).
	 */
	const DEFAULT_SERVER_URL = LicenceServer::DEFAULT_URL;

	/** Where a CBX 4 licence is to be had, when the token names no client-portal link. */
	const WEBSITE_URL = LicenceLinks::WEBSITE_URL;

	/** The value of `licence_server_url` that means "the development mock of this very site". */
	const SERVER_SELF = LicenceServer::SELF;

	/** Where the development mock answers, below the component's URL (build/ never ships). */
	const MOCK_PATH = LicenceServer::MOCK_PATH;

	const VAR_ENTITLEMENT = LicenceVariables::ENTITLEMENT;
	const VAR_ENTITLEMENT_IAT = LicenceVariables::ENTITLEMENT_IAT;
	const VAR_CHECKED_ON = LicenceVariables::CHECKED_ON;
	const VAR_LAST_ATTEMPT = LicenceVariables::LAST_ATTEMPT;
	const VAR_LAST_SUCCESS = LicenceVariables::LAST_SUCCESS;
	const VAR_LAST_ERROR = LicenceVariables::LAST_ERROR;
	const VAR_REFRESH_HINT = LicenceVariables::REFRESH_HINT;
	const VAR_LOCK = LicenceVariables::LOCK;
	const VAR_SERVER_URL = LicenceVariables::SERVER_URL;
	const VAR_DEV_MODE = LicenceVariables::DEV_MODE;
	const VAR_SITE_URL = LicenceVariables::SITE_URL;
	const VAR_ENDED = LicenceVariables::ENDED;
	const VAR_FIRST_FAILURE = LicenceVariables::FIRST_FAILURE;
	const VAR_BOM_BACKFILL = LicenceVariables::BOM_BACKFILL;
	const VAR_DISMISSED = LicenceVariables::DISMISSED;
	/** What each identity of this installation had by its last strictly verified token (the grace) */
	const VAR_VERIFIED = LicenceVariables::VERIFIED;

	/** How long the add-ons of an unusable stored token stay on, past its `exp` (getGraceEnd()). */
	const GRACE_SECONDS = AddonGrace::GRACE_SECONDS;

	/** A recorded token counts for at most this long after it was issued (the production `exp`). */
	const VERIFIED_MAX_SECONDS = AddonGrace::VERIFIED_MAX_SECONDS;

	/** How many identities' records are kept. */
	const VERIFIED_MAX_RECORDS = AddonGrace::VERIFIED_MAX_RECORDS;

	/** Why a stored token may be refused without that saying anything about the licence (AddonGrace). */
	const GRACE_ERRORS = AddonGrace::GRACE_ERRORS;

	/** Seconds between attempts after a failure (spec §7.5: at least an hour later). */
	const RETRY_AFTER_FAILURE = DailyCheck::RETRY_AFTER_FAILURE;

	/** Check now and the nudge: one call a minute at most. */
	const RATE_LIMIT_SECONDS = LicenceCheck::RATE_LIMIT_SECONDS;

	/** The lease of the lock that keeps parallel requests from all calling. */
	const LOCK_LEASE = LicenceCheck::LOCK_LEASE;

	/** How long a preview runs, in days. */
	const PREVIEW_DAYS = LicenceLinks::PREVIEW_DAYS;

	/** How long after an add-on ended its data can be downloaded, in days (D5). */
	const EXPORT_DAYS = AddonHistory::EXPORT_DAYS;

	/** From how many days before an end the ending notices show. */
	const ENDING_NOTICE_DAYS = LicenceState::ENDING_NOTICE_DAYS;

	/** Development hosts: allowed for every key without being listed (decision D10). */
	const DEVELOPMENT_HOSTS = DevelopmentHosts::HOSTS;
	const DEVELOPMENT_SUFFIXES = DevelopmentHosts::SUFFIXES;

	/** Back-office screens of an add-on (spec §5, back-office controllers): ControllerGate. */
	const CONTROLLERS = ControllerGate::CONTROLLERS;

	/** Single tasks of a base screen that belong to an add-on: the materials of an order. */
	const CONTROLLER_TASKS = ControllerGate::CONTROLLER_TASKS;

	/** The catalog's screens, locked for changes after an expired licence's grace (decision D6). */
	const CATALOG_CONTROLLERS = ControllerGate::CATALOG_CONTROLLERS;

	/** The tasks that change a record (KenedoController::GENERIC_RECORD_TASKS that write). */
	const CATALOG_WRITE_TASKS = ControllerGate::CATALOG_WRITE_TASKS;

	/** Tasks of a mapped screen that stay open without the add-on: the 90-day data download. */
	const EXEMPT_TASKS = ControllerGate::EXEMPT_TASKS;

	// ---------------------------------------------------------------------------------------------
	// The answer
	// ---------------------------------------------------------------------------------------------

	/**
	 * Whether an add-on is licensed now.
	 *
	 * @param string $addon portal | ai | bom
	 * @return bool
	 * @see Addons::has()
	 */
	public static function has($addon) {
		return Cbx::get(Addons::class)->has((string) $addon);
	}

	/**
	 * @return int Until when the add-ons of an unusable stored token stay on (Unix time), 0 when no grace applies now
	 * @see AddonGrace::getEnd()
	 */
	public static function getGraceEnd() {
		return Cbx::get(AddonGrace::class)->getEnd();
	}

	/**
	 * Whether ALL of the add-ons are licensed.
	 *
	 * @param string[] $addons
	 * @return bool
	 * @see Addons::hasAll()
	 */
	public static function hasAll(array $addons) {
		return Cbx::get(Addons::class)->hasAll($addons);
	}

	/**
	 * One add-on as the entitlement lists it - only while it runs (start reached, end not passed).
	 *
	 * @param string $addon
	 * @return array|null {id, source, startsAt, endsAt, endsAtTermEnd, daysLeft}
	 * @see EntitlementAddons::get()
	 */
	public static function getAddon($addon) {
		// Only a text names an add-on: the comparison with the listed ids was a strict one
		if (!is_string($addon)) {
			return null;
		}
		return Cbx::get(EntitlementAddons::class)->get((string) $addon);
	}

	/**
	 * One add-on as the entitlement lists it, whatever its dates.
	 *
	 * @param string $addon
	 * @return array|null
	 * @see EntitlementAddons::getListed()
	 */
	public static function getListedAddon($addon) {
		if (!is_string($addon)) {
			return null;
		}
		return Cbx::get(EntitlementAddons::class)->getListed((string) $addon);
	}

	/**
	 * @return string not_live | unchecked | active | expiring | expired_grace | expired | suspended
	 *                | check_failing | domain_not_licensed | key_unknown | key_not_for_cb4 | denied
	 * @see LicenceState::get()
	 */
	public static function getState() {
		return Cbx::get(LicenceState::class)->get();
	}

	/**
	 * @return bool Whether no key has been checked yet
	 * @see LicenceState::isUnchecked()
	 */
	public static function isUnchecked() {
		return Cbx::get(LicenceState::class)->isUnchecked();
	}

	/**
	 * @return string "Needs a licence" while no key is checked, "Not in your licence" for a checked key without it
	 * @see LicenceState::getAddonMissingNote()
	 */
	public static function getAddonMissingNote() {
		return Cbx::get(LicenceState::class)->getAddonMissingNote();
	}

	/**
	 * @return bool Whether the licence could not be checked for more than a day
	 * @see LicenceState::isCheckFailing()
	 */
	public static function isCheckFailing() {
		return Cbx::get(LicenceState::class)->isCheckFailing();
	}

	/**
	 * @return string primary | test | internal | development | unknown
	 * @see LicenceState::getDomainRole()
	 */
	public static function getDomainRole() {
		return Cbx::get(LicenceState::class)->getDomainRole();
	}

	/**
	 * @return array|null The verified stored entitlement's payload, or null
	 * @see StoredEntitlement::get()
	 */
	public static function getEntitlement() {
		return Cbx::get(StoredEntitlement::class)->get();
	}

	/**
	 * @return string Why the stored entitlement was refused ('' when it was not)
	 * @see StoredEntitlement::getError()
	 */
	public static function getStoredError() {
		return Cbx::get(StoredEntitlement::class)->getError();
	}

	/**
	 * @return bool Whether licensing applies (a licence server is configured or an entitlement was ever stored)
	 * @see LicenceServer::isEnforced()
	 */
	public static function isEnforced() {
		return Cbx::get(LicenceServer::class)->isEnforced();
	}

	// ---------------------------------------------------------------------------------------------
	// Back-office screens and the menu
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param string $controllerName
	 * @return string The add-on a back-office screen belongs to, or '' (base)
	 * @see ControllerGate::getAddonOf()
	 */
	public static function getControllerAddon($controllerName) {
		return Cbx::get(ControllerGate::class)->getAddonOf((string) $controllerName);
	}

	/**
	 * @return bool Whether catalog editing is locked (an expired licence past its grace, or a suspended one)
	 * @see LicenceState::isCatalogLocked()
	 */
	public static function isCatalogLocked() {
		return Cbx::get(LicenceState::class)->isCatalogLocked();
	}

	/**
	 * @param string $controllerName
	 * @return bool Whether the back-office screen may open under this licence
	 * @see ControllerGate::mayOpen()
	 */
	public static function mayOpenController($controllerName) {
		return Cbx::get(ControllerGate::class)->mayOpen((string) $controllerName);
	}

	/**
	 * The licence gate of KenedoController::execute(): for a screen of an unlicensed add-on, answers
	 * in place of the task - the "not in your licence" card for the screen itself, 403 ADDON_REQUIRED
	 * for anything else (a store, a delete, an AJAX call); 403 LICENCE_EXPIRED for a change of the catalog
	 * while it is locked. The service decides (ControllerGate::getRefusal()), this method answers.
	 *
	 * @param string $controllerName
	 * @param string $task
	 * @return bool true when it answered (the task must not run)
	 * @see ControllerGate::getRefusal()
	 */
	public static function answerUnlicensedController($controllerName, $task) {

		$refusal = Cbx::get(ControllerGate::class)->getRefusal((string) $controllerName, (string) $task);

		if ($refusal === null) {
			return false;
		}

		if ($refusal->kind === GateRefusal::CATALOG_LOCKED) {
			ConfigboxApiResponse::problem(403, 'LICENCE_EXPIRED', $refusal->message)->send();
			return true;
		}

		if ($refusal->kind === GateRefusal::CARD) {
			$view = KenedoView::getView('ConfigboxViewAdminlicense');
			$view->cardAddon = $refusal->addon;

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

		ConfigboxApiResponse::addonRequired($refusal->addon)->send();
		return true;
	}

	/**
	 * The back-office menu under this licence (decision D4): entries of unlicensed add-ons go, and
	 * ONE muted entry per unlicensed add-on stays, leading to the licence screen.
	 *
	 * @param array[] $sections As ConfigboxAdminMenuHelper builds them; changed in place
	 * @return void
	 * @see LicenceMenu::filter()
	 */
	public static function filterMenuDefinition(&$sections) {

		if (is_array($sections)) {
			$sections = Cbx::get(LicenceMenu::class)->filter($sections);
			return;
		}

		// What is no list had nothing to filter; the muted entries were still added to nothing
		$filtered = Cbx::get(LicenceMenu::class)->filter(array());
		if ($sections === null && count($filtered)) {
			$sections = $filtered;
		}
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
	 * @see LicenceNotices::get()
	 */
	public static function getNotices($context = 'dashboard', $addon = '') {
		return Cbx::get(LicenceNotices::class)->get((string) $context, (string) $addon);
	}

	/**
	 * The "not part of your licence" card of an add-on (spec §10.1).
	 *
	 * @param string $addon
	 * @return array {key, level, title, text, buttons}
	 * @see AddonNotices::getNotLicensed()
	 */
	public static function getNotLicensedNotice($addon) {
		return Cbx::get(AddonNotices::class)->getNotLicensed((string) $addon);
	}

	/**
	 * @param array[] $notices As getNotices() answers
	 * @param bool $asCard
	 * @return string HTML ('' without notices)
	 * @see NoticeRenderer::render()
	 */
	public static function renderNotices(array $notices, $asCard = false) {
		return Cbx::get(NoticeRenderer::class)->render($notices, (bool) $asCard);
	}

	/**
	 * The card a screen of an unlicensed add-on shows instead of itself.
	 *
	 * @param string $addon
	 * @return string HTML
	 * @see NoticeRenderer::renderNotLicensedCard()
	 */
	public static function renderNotLicensedCard($addon) {
		return Cbx::get(NoticeRenderer::class)->renderNotLicensedCard((string) $addon);
	}

	/**
	 * @param string $date Y-m-d
	 * @return string In the reader's date format
	 * @see NoticeBuilder::formatDate()
	 */
	public static function formatDate($date) {
		return ($date === '' || $date === null) ? '' : Cbx::get(NoticeBuilder::class)->formatDate((string) $date);
	}

	/**
	 * @param int $timestamp
	 * @return string In the reader's zone and date format
	 * @see NoticeBuilder::formatTimestamp()
	 */
	public static function formatTimestamp($timestamp) {
		return Cbx::get(NoticeBuilder::class)->formatTimestamp((int) $timestamp);
	}

	// ---------------------------------------------------------------------------------------------
	// Names and links
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param string $addon
	 * @return string The add-on's name in the reader's language
	 * @see AddonNames::getName()
	 */
	public static function getAddonName($addon) {
		// TRUE was the first add-on to the comparison this method made before
		return Cbx::get(AddonNames::class)->getName(($addon === true) ? self::ADDON_PORTAL : (string) $addon);
	}

	/**
	 * A link of the client portal, as the entitlement names it.
	 *
	 * @param string $addon '' for the licence overview
	 * @param string $kind portal | order | preview
	 * @return string '' when the entitlement has none
	 * @see LicenceLinks::getOrderUrl()
	 */
	public static function getOrderUrl($addon, $kind = 'order') {
		return Cbx::get(LicenceLinks::class)->getOrderUrl((string) $addon, (string) $kind);
	}

	/**
	 * Whether a preview of the add-on can still be started (once per add-on per licence).
	 *
	 * @param string $addon
	 * @return bool
	 * @see LicenceLinks::canPreview()
	 */
	public static function canPreview($addon) {
		return Cbx::get(LicenceLinks::class)->canPreview((string) $addon);
	}

	/**
	 * @return string The link to the licence screen of the back office
	 * @see LicenceLinks::getLicenceScreenLink()
	 */
	public static function getLicenceScreenLink() {
		return Cbx::get(LicenceLinks::class)->getLicenceScreenLink();
	}

	// ---------------------------------------------------------------------------------------------
	// The installation
	// ---------------------------------------------------------------------------------------------

	/**
	 * This installation as the licence server knows it: a proof of the key (never the key), an
	 * identity bound to the address.
	 *
	 * @return array{identity: string, proof: string, siteUrl: string}
	 * @see InstallationIdentity::get()
	 */
	public static function getIdentity() {
		return Cbx::get(InstallationIdentity::class)->get();
	}

	/**
	 * @return string The key's last four characters, for the licence screen
	 * @see InstallationIdentity::getKeyEnding()
	 */
	public static function getKeyEnding() {
		return Cbx::get(InstallationIdentity::class)->getKeyEnding();
	}

	/**
	 * @return string The installation's base URL: https://host[/path], lowercased, no trailing slash
	 * @see InstallationAddress::getSiteUrl()
	 */
	public static function getSiteUrl() {
		return Cbx::get(InstallationAddress::class)->getSiteUrl();
	}

	/**
	 * @return string The host of getSiteUrl()
	 * @see InstallationAddress::getSiteHost()
	 */
	public static function getSiteHost() {
		return Cbx::get(InstallationAddress::class)->getSiteHost();
	}

	/**
	 * @param string $host
	 * @return bool Whether the host is a development host (spec §7.8, decision D10)
	 * @see DevelopmentHosts::isDevelopmentHost()
	 */
	public static function isDevelopmentHost($host) {
		return Cbx::get(DevelopmentHosts::class)->isDevelopmentHost((string) $host);
	}

	/**
	 * @return bool Whether the development mode is on (a development host on which `configbox:licence:dev-install` ran)
	 * @see LicenceServer::isDevModeOn()
	 */
	public static function isDevModeOn() {
		return Cbx::get(LicenceServer::class)->isDevModeOn();
	}

	/**
	 * @return string The licence server's base URL, or '' (`self` on a host that is not a development host)
	 * @see LicenceServer::getUrl()
	 */
	public static function getServerUrl() {
		return Cbx::get(LicenceServer::class)->getUrl();
	}

	/**
	 * @return string The component's URL path below the site, e.g. /components/com_configbox
	 * @see InstallationAddress::getComponentUrlPath()
	 */
	public static function getComponentUrlPath() {
		return Cbx::get(InstallationAddress::class)->getComponentUrlPath();
	}

	// ---------------------------------------------------------------------------------------------
	// The check
	// ---------------------------------------------------------------------------------------------

	/**
	 * @return bool Whether a request may check now
	 * @see DailyCheck::isDue()
	 */
	public static function isDue() {
		return Cbx::get(DailyCheck::class)->isDue();
	}

	/**
	 * Called once per web request (observers/System.php): when the day's check is due, run it after
	 * the response is sent.
	 *
	 * @return void
	 * @see DailyCheck::schedule()
	 */
	public static function scheduleDailyCheck() {
		Cbx::get(DailyCheck::class)->schedule();
	}

	/**
	 * Closes the response (PHP-FPM), then checks. Never throws, never prints.
	 *
	 * @param string $trigger
	 * @return void
	 * @see DailyCheck::runAfterResponse()
	 */
	public static function runAfterResponse($trigger = 'daily') {
		Cbx::get(DailyCheck::class)->runAfterResponse((string) $trigger);
	}

	/**
	 * Pulls the entitlement from the licence server. Never call this before a visitor's response has
	 * been sent.
	 *
	 * @param string $trigger daily | manual | nudge | key_changed | install
	 * @return array{ok: bool, code: string, message: string}
	 * @see LicenceCheck::refresh()
	 */
	public static function refresh($trigger = 'daily') {
		return Cbx::get(LicenceCheck::class)->refresh((string) $trigger);
	}

	/**
	 * @return array{ok: bool, code: string, message: string}|null NOT_READY, or null when a check can run
	 * @see CheckReadiness::get()
	 */
	public static function getNotReady() {
		return Cbx::get(CheckReadiness::class)->get();
	}

	/**
	 * Check now: the licence screen's button, the "could not check" notice, a saved key. One a minute.
	 *
	 * @param string $trigger manual | key_changed
	 * @return array{ok: bool, code: string, message: string}
	 * @see LicenceCheck::checkNow()
	 */
	public static function checkNow($trigger = 'manual') {
		return Cbx::get(LicenceCheck::class)->checkNow((string) $trigger);
	}

	/**
	 * Checks a nudge from the website.
	 *
	 * @param string $jws
	 * @return array{ok: bool, code: string, message: string}
	 * @see Nudges::accept()
	 */
	public static function acceptNudge($jws) {
		return Cbx::get(Nudges::class)->accept((string) $jws);
	}

	// ---------------------------------------------------------------------------------------------
	// Development
	// ---------------------------------------------------------------------------------------------

	/**
	 * Installs a full development entitlement from the local mock (build/licence-mock). Development hosts only.
	 *
	 * @param array $mockState Optional state for the mock (see build/licence-mock/server.php)
	 * @return array{ok: bool, code: string, message: string}
	 * @see DevelopmentEntitlement::install()
	 */
	public static function installDevEntitlement(array $mockState = array()) {
		return Cbx::get(DevelopmentEntitlement::class)->install($mockState);
	}

	/**
	 * Switches the development entitlement off again.
	 *
	 * @return void
	 * @see DevelopmentEntitlement::remove()
	 */
	public static function removeDevEntitlement() {
		Cbx::get(DevelopmentEntitlement::class)->remove();
	}

	/**
	 * @return array What the mock answers by default
	 * @see DevelopmentEntitlement::getDefaultMockState()
	 */
	public static function getDefaultMockState() {
		return Cbx::get(DevelopmentEntitlement::class)->getDefaultMockState();
	}

	/**
	 * @return string The mock's state file (component data dir, per site)
	 * @see DevelopmentEntitlement::getMockStateFile()
	 */
	public static function getMockStateFile() {
		return Cbx::get(DevelopmentEntitlement::class)->getMockStateFile();
	}

	/**
	 * @param array $state
	 * @return void
	 * @see DevelopmentEntitlement::writeMockState()
	 */
	public static function writeMockState(array $state) {
		Cbx::get(DevelopmentEntitlement::class)->writeMockState($state);
	}

	/**
	 * @return array
	 * @see DevelopmentEntitlement::readMockState()
	 */
	public static function readMockState() {
		return Cbx::get(DevelopmentEntitlement::class)->readMockState();
	}

	// ---------------------------------------------------------------------------------------------
	// Add-ons that end and come back (spec §6)
	// ---------------------------------------------------------------------------------------------

	/**
	 * Whether this store has the add-on in its licence history and it did not end.
	 *
	 * @param string $addon
	 * @return bool
	 * @see AddonHistory::had()
	 */
	public static function hadAddon($addon) {
		return Cbx::get(AddonHistory::class)->had((string) $addon);
	}

	/**
	 * Add-ons that ended, with when.
	 *
	 * @return array addon => {at: int, source: string}
	 * @see AddonHistory::getEnded()
	 */
	public static function getEndedAddons() {
		return Cbx::get(AddonHistory::class)->getEnded();
	}

	/**
	 * Whether the data of an ended add-on may still be downloaded (90 days, D5).
	 *
	 * @param string $addon
	 * @return bool
	 * @see AddonHistory::mayExport()
	 */
	public static function mayExport($addon) {
		return Cbx::get(AddonHistory::class)->mayExport((string) $addon);
	}

	// ---------------------------------------------------------------------------------------------
	// Storage
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param string $key
	 * @return string|null
	 * @see LicenceVariables::get()
	 */
	public static function getVar($key) {
		return Cbx::get(LicenceVariables::class)->get((string) $key);
	}

	/**
	 * @param string $key
	 * @param string $value
	 * @return void
	 * @see LicenceVariables::set()
	 */
	public static function setVar($key, $value) {
		Cbx::get(LicenceVariables::class)->set((string) $key, (string) $value);
	}

	/**
	 * Forget what this request read (after a refresh, and for tests).
	 *
	 * @return void
	 * @see LicenceMemory::forget()
	 */
	public static function flushCache() {
		Cbx::get(LicenceMemory::class)->forget();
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
	 * @see LicenceTransport::post()
	 */
	public static function post($url, $body, $contentType) {
		return Cbx::get(LicenceTransport::class)->post((string) $url, (string) $body, (string) $contentType);
	}

	/**
	 * @return string Today in UTC, Y-m-d
	 * @see LicenceClock::today()
	 */
	public static function today() {
		return Cbx::get(LicenceClock::class)->today();
	}

	/**
	 * Days from today (UTC) to a date, the date itself counting: ending today = 0.
	 *
	 * @param string $date Y-m-d
	 * @return int
	 * @see LicenceClock::daysUntil()
	 */
	public static function daysUntil($date) {
		return Cbx::get(LicenceClock::class)->daysUntil((string) $date);
	}

}

/**
 * The engine version this component runs (helpers/ENGINE_VERSION), for the licence request.
 *
 * @return string
 * @see CheckRequest::getEngineVersion()
 */
function cbGetEngineVersionForLicence() {
	return Cbx::get(CheckRequest::class)->getEngineVersion();
}
