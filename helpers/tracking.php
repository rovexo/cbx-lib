<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxTracking - conversion tracking: one event, three readers.
 *
 * An event is a name and parameters in GA4's shape for e-commerce. The storefront's module configbox/tracking pushes it
 * into the page's dataLayer (for Google Tag Manager and whatever hangs on it) and reports it to collect(); events that
 * happen on the server - a payment, a refund, a quote - start with recordServerEvent(). Either way it becomes a row of
 * #__configbox_tracking_events, and is sent to the store's destination when the server is the one to report to GA4.
 *
 * WHO REPORTS TO GA4 is one setting (tracking_ga4_sender): `browser` or `server`, never both, because Google does not
 * promise to merge the two. Every push into the dataLayer names it (ga4_sender), and the GA4 tag fires for `browser`
 * only; the tags of advertising systems need the browser's event either way.
 *
 * CONSENT. Without consent to statistics a row holds no person: no user, no client or session id, no page, no document
 * - and nothing is sent. The browser's own claims are never trusted for who somebody is: user, group and role come from
 * the session.
 *
 * CUSTOMIZATION
 * - onConfigboxTrackingEvent(&$event): change any event before it is recorded, or set it to null to drop it.
 * - onConfigboxTrackingEventNames(&$names): allow a store's own events from the browser.
 * - Destinations: ConfigboxTrackingDestinationRegistry.
 *
 * @see docs/internal/specs/com_configbox_conversion_tracking_spec.md
 */
class ConfigboxTracking {

	const SENDER_BROWSER = 'browser';
	const SENDER_SERVER = 'server';

	const ROLE_GUEST = 'guest';
	const ROLE_DIRECT = 'direct';
	const ROLE_PARTNER = 'sales_partner';

	const SEND_NONE = 'none';
	const SEND_QUEUED = 'queued';
	const SEND_SENT = 'sent';
	const SEND_FAILED = 'failed';
	const SEND_SKIPPED = 'skipped';

	/** Set by configbox/consent for the server to read: "s1m0" */
	const CONSENT_COOKIE = 'cbx_consent';

	/** An event of the browser may not be larger (JSON) */
	const MAX_EVENT_BYTES = 32768;

	/** Google takes events of the last 72 hours; a margin for the clock */
	const MAX_SEND_AGE_HOURS = 71;
	const MAX_SEND_ATTEMPTS = 5;

	/** @return bool */
	public static function isEnabled() {
		return CbSettings::getInstance()->get('tracking_enabled', '0') == '1';
	}

	/** @return string browser | server */
	public static function getGa4Sender() {
		return (CbSettings::getInstance()->get('tracking_ga4_sender', self::SENDER_BROWSER) === self::SENDER_SERVER) ? self::SENDER_SERVER : self::SENDER_BROWSER;
	}

	/**
	 * @return string[] The events the browser may report. What only the server knows - purchase, refund, generate_lead,
	 *                  quote_accepted - is missing on purpose: nobody can make up an order by calling the address.
	 */
	public static function getBrowserEventNames() {
		$names = array(
			'view_item_list', 'select_item', 'view_item',
			'configure_start', 'configure_page', 'configure_complete',
			'add_to_cart', 'remove_from_cart', 'view_cart',
			'begin_checkout', 'add_shipping_info', 'add_payment_info',
			'sign_up', 'login', 'save_cart', 'quote_request_start',
		);
		KenedoObserver::triggerEvent('onConfigboxTrackingEventNames', array(&$names));
		return $names;
	}

	/**
	 * What the visitor agreed to. A store that does not wait for consent counts as agreed.
	 *
	 * @return array{statistics: bool, marketing: bool}
	 */
	public static function getConsent() {
		if (CbSettings::getInstance()->get('consent_required', '0') != '1') {
			return array('statistics' => true, 'marketing' => true);
		}
		$cookie = isset($_COOKIE[self::CONSENT_COOKIE]) ? (string) $_COOKIE[self::CONSENT_COOKIE] : '';
		return array(
			'statistics' => (strpos($cookie, 's1') !== false),
			'marketing'  => (strpos($cookie, 'm1') !== false),
		);
	}

	/**
	 * Google's own ids of this browser, from the cookies its tag wrote. They are never made up: Google asks not to
	 * invent a session id, and an invented client id would count one visitor as two.
	 *
	 * @return array{client_id: string, session_id: string}
	 */
	public static function getGoogleIds() {

		$ids = array('client_id' => '', 'session_id' => '');

		if (isset($_COOKIE['_ga']) && preg_match('/^GA\d+\.\d+\.(\d+\.\d+)$/', (string) $_COOKIE['_ga'], $match)) {
			$ids['client_id'] = $match[1];
		}

		$measurementId = self::getMeasurementId();
		$name = '_ga_'.substr($measurementId, 2);
		// GS1.1.<session>.<count>... and, since 2025, GS2.1.s<session>$o<count>$...
		if ($measurementId !== '' && isset($_COOKIE[$name]) && preg_match('/^GS\d+\.\d+\.s?(\d+)/', (string) $_COOKIE[$name], $match)) {
			$ids['session_id'] = $match[1];
		}

		return $ids;
	}

	/** @return string G-... or '' */
	public static function getMeasurementId() {
		$id = strtoupper(trim((string) CbSettings::getInstance()->get('tracking_measurement_id', '')));
		return preg_match('/^G-[A-Z0-9]+$/', $id) ? $id : '';
	}

	/**
	 * Who is in front of the page. No name, no address, no company - Google forbids it, and it is nobody's business.
	 *
	 * @return array user_id (0 for guests), customer_group_id, customer_group, buyer_role, buyer_type
	 */
	public static function getActor() {

		$loggedIn = KenedoPlatform::p()->isLoggedIn();
		$userId = (int) ConfigboxUserHelper::getUserId();
		$groupId = (int) ConfigboxUserHelper::getGroupId();

		$role = $loggedIn ? self::ROLE_DIRECT : self::ROLE_GUEST;
		if ($loggedIn) {
			$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
			if ($partyId && ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId)) {
				$role = self::ROLE_PARTNER;
			}
		}

		return array(
			'user_id'           => $loggedIn ? $userId : 0,
			'customer_group_id' => $groupId,
			'customer_group'    => ConfigboxTrackingIdentifiers::getGroupName($groupId),
			'buyer_role'        => $role,
			'buyer_type'        => ConfigboxBuyerType::getCurrent(),
		);
	}

	/**
	 * What the storefront's module needs to know about the visitor (configbox/tracking asks for it once per page).
	 *
	 * @return array
	 */
	public static function getBrowserContext() {
		$actor = self::getActor();
		return array(
			'user_id'         => $actor['user_id'] ? (string) $actor['user_id'] : '',
			'user_properties' => array(
				'customer_group' => $actor['customer_group'],
				'buyer_role'     => $actor['buyer_role'],
				'buyer_type'     => $actor['buyer_type'],
			),
			'sales_channel'   => ($actor['buyer_role'] === self::ROLE_PARTNER) ? 'sales_partner' : 'direct',
			'ga4_sender'      => self::getGa4Sender(),
			'check_tag_manager' => self::wantsTagManagerSighting(),
		);
	}

	/**
	 * Takes an event the browser reports.
	 *
	 * @param string $name
	 * @param string $eventId The id the browser gave it - the same one is in the dataLayer
	 * @param array  $params  GA4 event parameters
	 * @param string $pageUrl
	 * @return bool Whether it was taken
	 */
	public static function collect($name, $eventId, array $params, $pageUrl = '') {

		if (!self::isEnabled() || !in_array($name, self::getBrowserEventNames(), true)) {
			return false;
		}
		if (!preg_match('/^[A-Za-z0-9_-]{8,64}$/', (string) $eventId)) {
			return false;
		}
		if (strlen((string) json_encode($params)) > self::MAX_EVENT_BYTES) {
			return false;
		}

		$event = self::newEvent($name, $eventId, 'browser', $params);
		$event['page_url'] = self::cleanUrl($pageUrl);

		foreach (self::getActor() as $key => $value) {
			$event[$key] = $value;
		}
		$event['sales_channel'] = ($event['buyer_role'] === self::ROLE_PARTNER) ? 'sales_partner' : 'direct';

		$consent = self::getConsent();
		$event['consent_statistics'] = $consent['statistics'] ? 1 : 0;
		$event['consent_marketing'] = $consent['marketing'] ? 1 : 0;

		$ids = self::getGoogleIds();
		$event['client_id'] = $ids['client_id'];
		$event['ga_session_id'] = $ids['session_id'];

		return self::record($event);
	}

	/**
	 * Records something that happened on the server, once: the event id is made of the name and the document, so a
	 * payment message that arrives twice is one purchase.
	 *
	 * @param string $name
	 * @param string $documentType order | quote | refund ...
	 * @param int    $documentId
	 * @param array  $params
	 * @param array  $context      What rememberVisitor() kept for the document
	 * @return bool Whether it is new
	 */
	public static function recordServerEvent($name, $documentType, $documentId, array $params, array $context = array()) {

		if (!self::isEnabled()) {
			return false;
		}

		$event = self::newEvent($name, self::getServerEventId($name, $documentType, $documentId), 'server', $params);
		$event['document_type'] = $documentType;
		$event['document_id'] = (int) $documentId;

		foreach ($context as $key => $value) {
			if (array_key_exists($key, $event)) {
				$event[$key] = $value;
			}
		}

		return self::record($event);
	}

	/** @return string The same for the same event, however often it is reported */
	public static function getServerEventId($name, $documentType, $documentId) {
		return $name.'-'.$documentType.'-'.(int) $documentId;
	}

	/**
	 * The visitor as the server events of a document need them later, when a payment provider and not the visitor calls.
	 *
	 * @return array Columns of the event table
	 */
	public static function getVisitorContext() {
		$consent = self::getConsent();
		$ids = self::getGoogleIds();
		return self::getActor() + array(
			'client_id'          => $ids['client_id'],
			'ga_session_id'      => $ids['session_id'],
			'consent_statistics' => $consent['statistics'] ? 1 : 0,
			'consent_marketing'  => $consent['marketing'] ? 1 : 0,
		);
	}

	/**
	 * Keeps who placed an order or asked for a quote, for the events that come when they are gone. Called in the
	 * visitor's own request.
	 *
	 * @param string $documentType order | quote | record (classic checkout)
	 * @param int    $documentId
	 */
	public static function rememberVisitor($documentType, $documentId) {

		if (!self::isEnabled() || !$documentId) {
			return;
		}

		try {
			$context = self::getVisitorContext();
			if (!$context['consent_statistics']) {
				$context['user_id'] = 0;
				$context['client_id'] = $context['ga_session_id'] = '';
			}

			$key = (string) KSession::get('tracking_visitor_key', '', 'com_configbox');
			if ($key === '') {
				$key = bin2hex(random_bytes(24));
				KSession::set('tracking_visitor_key', $key, 'com_configbox');
			}

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("INSERT INTO `#__configbox_tracking_visitors` (`document_type`, `document_id`, `created_at`, `visitor_key`, `context`)
				VALUES (:type, :id, :now, :key, :context) ON DUPLICATE KEY UPDATE `visitor_key` = VALUES(`visitor_key`), `context` = VALUES(`context`)",
				array('type' => (string) $documentType, 'id' => (int) $documentId, 'now' => gmdate('Y-m-d H:i:s'), 'key' => $key, 'context' => json_encode($context)));
			$db->query();
		}
		catch (Throwable $e) {
			KLog::log('The visitor of '.$documentType.' '.(int) $documentId.' could not be kept for tracking: '.$e->getMessage(), 'error');
		}
	}

	/**
	 * @param string $documentType
	 * @param int    $documentId
	 * @return array What rememberVisitor() kept; empty when nobody was there (an order made in the back office)
	 */
	public static function getRememberedVisitor($documentType, $documentId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `context` FROM `#__configbox_tracking_visitors` WHERE `document_type` = :type AND `document_id` = :id", array('type' => (string) $documentType, 'id' => (int) $documentId));
		return (array) json_decode((string) $db->loadResult(), true);
	}

	/**
	 * Lets the visitor's next page push a server event into the dataLayer - the tags of advertising systems live there.
	 *
	 * @param string $documentType
	 * @param int    $documentId
	 * @param string $name
	 * @param string $eventId
	 * @param array  $params
	 */
	public static function queueForBrowser($documentType, $documentId, $name, $eventId, array $params) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `pending_push` FROM `#__configbox_tracking_visitors` WHERE `document_type` = :type AND `document_id` = :id", array('type' => (string) $documentType, 'id' => (int) $documentId));
		$pending = (array) json_decode((string) $db->loadResult(), true);
		$pending[] = array('name' => $name, 'event_id' => $eventId, 'recorded' => true, 'params' => $params);
		$db->setPreparedQuery("UPDATE `#__configbox_tracking_visitors` SET `pending_push` = :pending WHERE `document_type` = :type AND `document_id` = :id",
			array('pending' => json_encode($pending, JSON_UNESCAPED_UNICODE), 'type' => (string) $documentType, 'id' => (int) $documentId));
		$db->query();
	}

	/**
	 * An event the server saw in the visitor's own request (a line went into the cart), for their next page to push and
	 * report. Unlike queueForBrowser() nothing is recorded yet.
	 *
	 * @param string $name
	 * @param array  $params
	 */
	public static function queueForNextPage($name, array $params) {
		if (!self::isEnabled() || PHP_SAPI === 'cli' || KenedoPlatform::p()->isAdminArea()) {
			return;
		}
		$waiting = (array) KSession::get('tracking_waiting', array(), 'com_configbox');
		$waiting[] = array('name' => (string) $name, 'event_id' => bin2hex(random_bytes(16)), 'params' => $params);
		// A page that never confirms them must not fill the session
		KSession::set('tracking_waiting', array_slice($waiting, -20), 'com_configbox');
	}

	/** @var int[] Cart lines of this request that only carry a configuration somewhere else */
	protected static $passingCartLines = array();

	/**
	 * For a configuration that goes straight into a quote: its line is finished and removed on the way there, and the
	 * visitor has put nothing in the cart and taken nothing out. Holds for this request.
	 *
	 * @param int $positionId
	 */
	public static function markPassingCartLine($positionId) {
		self::$passingCartLines[] = (int) $positionId;
	}

	/** @return bool Whether markPassingCartLine() named this line */
	public static function isPassingCartLine($positionId) {
		return in_array((int) $positionId, self::$passingCartLines, true);
	}

	/** @return array|null What configbox/tracking needs to know on every page */
	public static function getScriptConfig() {
		if (!self::isEnabled()) {
			return null;
		}
		$settings = CbSettings::getInstance();
		$containerId = self::getContainerId();
		$loads = ($settings->get('tracking_gtm_load', '0') == '1' && $containerId !== '');
		return array(
			'containerId'    => $containerId,
			// Only then ConfigBox adds Tag Manager's code; otherwise it uses what the website has loaded
			'gtmContainerId' => $loads ? $containerId : '',
			'dataLayer'      => self::getDataLayerName(),
			'ga4Sender'      => self::getGa4Sender(),
			// Too late for a Tag Manager the website loaded before us
			'consentDefault' => ($loads && $settings->get('tracking_consent_default', '0') == '1'),
		);
	}

	/** @return string GTM-... or '' */
	public static function getContainerId() {
		$id = strtoupper(trim((string) CbSettings::getInstance()->get('tracking_gtm_container_id', '')));
		return preg_match('/^GTM-[A-Z0-9]{4,12}$/', $id) ? $id : '';
	}

	/** @return bool Whether a page can have a variable of this name */
	public static function isValidDataLayerName($name) {
		return preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,39}$/', (string) $name) === 1;
	}

	/** @return string The page's variable Tag Manager listens to: dataLayer, unless the website's own code names another */
	public static function getDataLayerName() {
		$name = trim((string) CbSettings::getInstance()->get('tracking_data_layer', 'dataLayer'));
		return self::isValidDataLayerName($name) ? $name : 'dataLayer';
	}

	/**
	 * What a visitor's page said last about Tag Manager, whoever loads it. A page without it (an ad blocker, a cookie
	 * banner nobody has answered) says nothing: that is no proof.
	 *
	 * @return object|null state: here | twice | other (another container only), container: the one seen, at: UTC.
	 *                     Null while nobody has seen it, or another container was in the settings then
	 */
	public static function getTagManagerSighting() {
		$seen = json_decode((string) ConfigboxSystemVars::getVar('tracking_tag_manager_seen'));
		return (is_object($seen) && isset($seen->wanted, $seen->state, $seen->container, $seen->at) && $seen->wanted === self::getContainerId()) ? $seen : null;
	}

	/** @return bool Whether the next page should look: once a day when all is well, else every ten minutes */
	protected static function wantsTagManagerSighting() {
		if (self::getContainerId() === '') {
			return false;
		}
		$seen = self::getTagManagerSighting();
		return (!$seen || strtotime($seen->at.' UTC') < time() - (($seen->state === 'here') ? 86400 : 600));
	}

	/**
	 * Keeps what a page saw. It tells the store about its own website and nothing about the visitor.
	 *
	 * @param string $state     here | twice | other
	 * @param string $container The container seen
	 */
	public static function noteTagManager($state, $container) {
		if (!self::isEnabled() || !self::wantsTagManagerSighting() || !in_array($state, array('here', 'twice', 'other'), true) || !preg_match('/^GTM-[A-Z0-9]{4,12}$/', (string) $container)) {
			return;
		}
		ConfigboxSystemVars::setVar('tracking_tag_manager_seen', json_encode(array('wanted' => self::getContainerId(), 'state' => $state, 'container' => $container, 'at' => gmdate('Y-m-d H:i:s'))));
	}

	/**
	 * @param int $productId
	 * @return float|null Net price of the plain product or the one it starts from, null where the visitor sees none. None for sales partners
	 *                    either: what they pay is nobody's business but theirs and the store's.
	 */
	public static function getShownPrice($productId) {
		$shown = ConfigboxConfiguratorApiHelper::getShownPrices((int) $productId);
		if (!$shown['regular'] || self::isPartner()) {
			return null;
		}
		$price = (float) ConfigboxPrices::getProductPrice((int) $productId, true, false);
		if ($price == 0) {
			// Priced by its choices alone: what the page shows as "from"
			$from = ConfigboxConfiguratorApiHelper::getFromPrice((int) $productId);
			$price = $from ? (float) $from['net'] : 0;
		}
		return ($price > 0) ? $price : null;
	}

	/**
	 * The lines of a classic order record as items.
	 *
	 * @param object $orderRecord
	 * @return array currency, value (where prices may be shown), items
	 */
	public static function getOrderRecordParams($orderRecord) {
		$withPrices = ConfigboxPermissionHelper::canSeePricing() && !self::isPartner();
		$params = array('currency' => strtoupper((string) $orderRecord->currency->code), 'items' => array());
		foreach ((array) $orderRecord->positions as $position) {
			$quantity = max(1, (int) $position->quantity);
			$price = $withPrices ? (float) $position->totalReducedNet / $quantity : null;
			$params['items'][] = ConfigboxTrackingIdentifiers::getItem((int) $position->prod_id, $quantity, $price);
		}
		$params['items'] = array_values(array_filter($params['items']));
		if ($withPrices) {
			$params['value'] = round((float) $orderRecord->totalNet, 2);
		}
		return $params;
	}

	/**
	 * Notices that a guest has signed in since the last page - whichever of the many ways they took, the host's own
	 * included - and queues `login`, or nothing if they have just made their account (`sign_up`).
	 */
	public static function noticeSignIn() {
		$isIn = KenedoPlatform::p()->isLoggedIn() ? 1 : 0;
		$was = KSession::get('tracking_signed_in', null, 'com_configbox');
		if ($was === null || (int) $was !== $isIn) {
			KSession::set('tracking_signed_in', $isIn, 'com_configbox');
		}
		if ($isIn && $was !== null && !(int) $was) {
			$waiting = array_column((array) KSession::get('tracking_waiting', array(), 'com_configbox'), 'name');
			if (!in_array('sign_up', $waiting, true)) {
				self::queueForNextPage('login', array());
			}
		}
	}

	/** Area "tracking" of ConfigboxPrivacy: what the store's own record knows about somebody. */
	public static function collectForPrivacy($subject) {
		if (empty($subject['cbUserIds'])) {
			return array('rows' => array());
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `created_at`, `event_name`, `page_url`, `client_id`, `customer_group`, `buyer_role`, `buyer_type`, `transaction_id`, `value`, `currency`, `event_data`, `send_status`
			FROM `#__configbox_tracking_events` WHERE `user_id` IN (:ids) ORDER BY `id`", array('ids' => array_map('intval', $subject['cbUserIds'])));
		return array('rows' => (array) $db->loadAssocList());
	}

	/** The store's figures stay, the person goes. An event that still waits is not sent any more. */
	public static function anonymiseForPrivacy($subject, $options) {
		if (empty($subject['cbUserIds'])) {
			return array('changed' => 0);
		}
		$ids = array_map('intval', $subject['cbUserIds']);
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("DELETE v FROM `#__configbox_tracking_visitors` AS v INNER JOIN `#__configbox_tracking_events` AS e ON e.`document_type` = v.`document_type` AND e.`document_id` = v.`document_id` WHERE e.`user_id` IN (:ids)", array('ids' => $ids));
		$db->query();
		$db->setPreparedQuery("UPDATE `#__configbox_tracking_events` SET `send_status` = IF(`send_status` = '".self::SEND_QUEUED."', 'none', `send_status`), `user_id` = NULL, `client_id` = NULL, `ga_session_id` = NULL, `page_url` = NULL,
			`document_type` = NULL, `document_id` = NULL, `transaction_id` = NULL, `event_data` = JSON_REMOVE(`event_data`, '$.transaction_id') WHERE `user_id` IN (:ids)", array('ids' => $ids));
		$db->query();
		return array('changed' => (int) $db->getAffectedRows());
	}

	/** @return bool Whether the visitor buys as a sales partner */
	public static function isPartner() {
		$actor = self::getActor();
		return $actor['buyer_role'] === self::ROLE_PARTNER;
	}

	/** @return string ISO code of the currency the visitor sees */
	public static function getCurrencyCode() {
		return strtoupper((string) ConfigboxCurrencyHelper::getCurrency()->code);
	}

	/**
	 * The lines of a cart as items.
	 *
	 * @param object $cart ConfigboxModelCart::getCartDetails()
	 * @return array currency, value (where prices may be shown), items
	 */
	public static function getCartParams($cart) {
		$withPrices = ConfigboxConfiguratorApiHelper::mayShowCartTotal($cart) && !self::isPartner();
		$params = array('currency' => self::getCurrencyCode());
		$value = 0.0;
		$items = array();
		foreach ((array) $cart->positions as $position) {
			$quantity = max(1, (int) $position->quantity);
			$price = null;
			if ($withPrices) {
				$lineNet = (float) ($position->totalReducedNet ?? $position->totalUnreducedNet ?? 0);
				$price = $lineNet / $quantity;
				$value += $lineNet;
			}
			$items[] = ConfigboxTrackingIdentifiers::getItem((int) $position->prod_id, $quantity, $price);
		}
		if ($withPrices) {
			$params['value'] = round($value, 2);
		}
		$params['items'] = array_values(array_filter($items));
		return $params;
	}

	/**
	 * What waits for the visitor's page: events of their documents (queueForBrowser()) and of their last request
	 * (queueForNextPage()). They wait until the page confirms them: an answer may be lost when the visitor moves on.
	 * The page knows by the event_id what it had before.
	 *
	 * @return array[] name, event_id, params and, when the record has it already, recorded
	 */
	public static function getPendingForBrowser() {

		if (!self::isEnabled()) {
			return array();
		}

		$events = (array) KSession::get('tracking_waiting', array(), 'com_configbox');
		foreach (self::getPendingRows() as $row) {
			$events = array_merge($events, (array) json_decode((string) $row->pending_push, true));
		}
		return $events;
	}

	/**
	 * The visitor's page has these events: they wait no longer. Only events of this visitor can be confirmed.
	 *
	 * @param string[] $eventIds
	 */
	public static function confirmForBrowser(array $eventIds) {

		$eventIds = array_filter($eventIds, 'is_string');
		if (!$eventIds || !self::isEnabled()) {
			return;
		}

		$isOpen = function($event) use ($eventIds) {
			return !in_array($event['event_id'] ?? '', $eventIds, true);
		};

		$waiting = (array) KSession::get('tracking_waiting', array(), 'com_configbox');
		$open = array_values(array_filter($waiting, $isOpen));
		if (count($open) < count($waiting)) {
			KSession::set('tracking_waiting', $open, 'com_configbox');
		}

		$db = KenedoPlatform::getDb();
		foreach (self::getPendingRows() as $row) {
			$open = array_values(array_filter((array) json_decode((string) $row->pending_push, true), $isOpen));
			// An event that came in between changes the value: then the next confirmation takes these out
			$db->setPreparedQuery("UPDATE `#__configbox_tracking_visitors` SET `pending_push` = :open WHERE `document_type` = :type AND `document_id` = :id AND `pending_push` = :pending",
				array('open' => $open ? json_encode($open, JSON_UNESCAPED_UNICODE) : null, 'type' => $row->document_type, 'id' => (int) $row->document_id, 'pending' => $row->pending_push));
			$db->query();
		}
	}

	/** @return object[] The visitor's documents with events that wait for their page */
	protected static function getPendingRows() {
		$key = (string) KSession::get('tracking_visitor_key', '', 'com_configbox');
		if ($key === '') {
			return array();
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__configbox_tracking_visitors` WHERE `visitor_key` = :key AND `pending_push` IS NOT NULL", array('key' => $key));
		return (array) $db->loadObjectList();
	}

	protected static function newEvent($name, $eventId, $origin, array $params) {

		$items = (isset($params['items']) && is_array($params['items'])) ? $params['items'] : array();
		$currency = isset($params['currency']) ? strtoupper((string) $params['currency']) : '';

		return array(
			'event_id'           => (string) $eventId,
			'event_name'         => (string) $name,
			'created_at'         => gmdate('Y-m-d H:i:s'),
			'origin'             => $origin,
			'page_url'           => null,
			'consent_statistics' => 0,
			'consent_marketing'  => 0,
			'user_id'            => null,
			'client_id'          => null,
			'ga_session_id'      => null,
			'customer_group_id'  => null,
			'customer_group'     => null,
			'buyer_role'         => null,
			'buyer_type'         => null,
			'sales_channel'      => null,
			'product_id'         => (count($items) === 1) ? self::findId('#__configbox_products', 'tracking_item_id', reset($items), 'item_id') : null,
			'list_id'            => self::findId('#__configbox_lists', 'tracking_list_id', $params, 'item_list_id'),
			'document_type'      => null,
			'document_id'        => null,
			'transaction_id'     => isset($params['transaction_id']) ? mb_substr((string) $params['transaction_id'], 0, 64) : null,
			'value'              => (isset($params['value']) && is_numeric($params['value'])) ? round((float) $params['value'], 4) : null,
			'currency'           => preg_match('/^[A-Z]{3}$/', $currency) ? $currency : null,
			'params'             => $params,
		);
	}

	/** @return int|null The record with this Tracking ID */
	protected static function findId($table, $column, $data, $key) {
		if (!is_array($data) || empty($data[$key]) || !is_scalar($data[$key])) {
			return null;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `".$table."` WHERE `".$column."` = :id LIMIT 1", array('id' => (string) $data[$key]));
		$id = (int) $db->loadResult();
		return $id ?: null;
	}

	/**
	 * Writes the row and decides whether it waits for the sender. Never throws: tracking is no reason for an order to fail.
	 *
	 * @param array $event newEvent()
	 * @return bool Whether a row was written (false for an event that is there already)
	 */
	protected static function record(array $event) {

		try {

			KenedoObserver::triggerEvent('onConfigboxTrackingEvent', array(&$event));
			if (empty($event)) {
				return false;
			}

			// A person appears only with consent to statistics
			if (!$event['consent_statistics']) {
				foreach (array('user_id', 'client_id', 'ga_session_id', 'page_url', 'document_type', 'document_id', 'transaction_id') as $column) {
					$event[$column] = null;
				}
				unset($event['params']['transaction_id']);
				// The id of a server event names its document. It still has to be the same one every time.
				if ($event['origin'] === 'server') {
					$event['event_id'] = 'a-'.substr(hash_hmac('sha256', $event['event_id'], self::getSalt()), 0, 40);
				}
			}

			foreach ($event as $column => $value) {
				if ($value === '' || ($column === 'user_id' && !$value)) {
					$event[$column] = null;
				}
			}

			list($status, $message) = self::getInitialSendStatus($event);

			$logged = (CbSettings::getInstance()->get('tracking_log_enabled', '1') == '1');
			// Switched off, a row is kept only as long as the sender or the once-only rule of a server event needs it
			if (!$logged && $status !== self::SEND_QUEUED && $event['origin'] !== 'server') {
				return true;
			}

			$row = $event;
			unset($row['params']);
			$row['event_data'] = json_encode($event['params'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			$row['send_status'] = $status;
			$row['send_message'] = $message;

			$columns = array_keys($row);
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("INSERT IGNORE INTO `#__configbox_tracking_events` (`".implode('`, `', $columns)."`) VALUES (:".implode(', :', $columns).")", $row);
			$db->query();

			return ($db->getAffectedRows() == 1);
		}
		catch (Throwable $e) {
			KLog::log('A tracking event could not be recorded: '.$e->getMessage(), 'error');
			return false;
		}
	}

	/** @return array{0: string, 1: ?string} */
	protected static function getInitialSendStatus(array $event) {

		if (self::getGa4Sender() !== self::SENDER_SERVER) {
			return array(self::SEND_NONE, null);
		}
		if (!$event['consent_statistics']) {
			return array(self::SEND_SKIPPED, 'no_consent');
		}
		if (!$event['client_id']) {
			return array(self::SEND_SKIPPED, 'no_client_id');
		}
		$destination = ConfigboxTrackingDestinationRegistry::getCurrent();
		if (!$destination || !$destination->isConfigured()) {
			return array(self::SEND_SKIPPED, 'not_configured');
		}
		return array(self::SEND_QUEUED, null);
	}

	/**
	 * Sends what waits, oldest first.
	 *
	 * @param int $limit
	 * @return array{sent: int, failed: int}
	 */
	public static function sendQueued($limit = 50, $trigger = null) {

		$startedAt = ConfigboxScheduledJobsHelper::recordStart(ConfigboxScheduledJobsHelper::JOB_TRACKING_SEND, $trigger);
		$result = self::sendQueuedNow($limit);
		ConfigboxScheduledJobsHelper::recordFinish(ConfigboxScheduledJobsHelper::JOB_TRACKING_SEND, $trigger, $startedAt, 'done', $result);

		return $result;
	}

	protected static function sendQueuedNow($limit) {

		$result = array('sent' => 0, 'failed' => 0);
		$destination = self::isEnabled() ? ConfigboxTrackingDestinationRegistry::getCurrent() : null;
		if (!$destination || !$destination->isConfigured()) {
			return $result;
		}

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("UPDATE `#__configbox_tracking_events` SET `send_status` = :failed, `send_message` = 'too_old'
			WHERE `send_status` = :queued AND `created_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ".self::MAX_SEND_AGE_HOURS." HOUR)", array('failed' => self::SEND_FAILED, 'queued' => self::SEND_QUEUED));
		$db->query();

		$db->setPreparedQuery("SELECT * FROM `#__configbox_tracking_events` WHERE `send_status` = :queued ORDER BY `id`", array('queued' => self::SEND_QUEUED), 0, (int) $limit);

		foreach ((array) $db->loadObjectList() as $row) {

			$ok = self::sendRow($row, $destination);
			if ($ok !== null) {
				$result[$ok ? 'sent' : 'failed']++;
			}
		}

		return $result;
	}

	/**
	 * @param object $row
	 * @param ConfigboxTrackingDestination $destination
	 * @return bool|null Whether it was taken; null when another run has the event
	 */
	protected static function sendRow($row, $destination) {

		$db = KenedoPlatform::getDb();

		// One sender per event and attempt: two runs at the same time must not both report a purchase
		$db->setPreparedQuery("UPDATE `#__configbox_tracking_events` SET `send_status` = 'sending', `send_attempts` = `send_attempts` + 1 WHERE `id` = :id AND `send_status` = :status", array('id' => $row->id, 'status' => $row->send_status));
		$db->query();
		if ($db->getAffectedRows() != 1) {
			return null;
		}

		try {
			$error = $destination->send($row, (array) json_decode((string) $row->event_data, true));
		}
		catch (Throwable $e) {
			$error = $e->getMessage();
		}

		$ok = ($error === '');
		$status = $ok ? self::SEND_SENT : (($row->send_attempts + 1 >= self::MAX_SEND_ATTEMPTS) ? self::SEND_FAILED : self::SEND_QUEUED);
		$db->setPreparedQuery("UPDATE `#__configbox_tracking_events` SET `send_status` = :status, `send_message` = :message, `sent_at` = :sent WHERE `id` = :id",
			array('status' => $status, 'message' => $ok ? null : mb_substr($error, 0, 255), 'sent' => $ok ? gmdate('Y-m-d H:i:s') : null, 'id' => $row->id));
		$db->query();

		return $ok;
	}

	/** @return bool Whether an event that did not get through can still be sent: failed, and not older than Google takes */
	public static function canSendAgain($row) {
		$destination = self::isEnabled() ? ConfigboxTrackingDestinationRegistry::getCurrent() : null;
		return ($row->send_status === self::SEND_FAILED && $row->consent_statistics && (string) $row->client_id !== ''
			&& self::getGa4Sender() === self::SENDER_SERVER && $destination && $destination->isConfigured()
			&& strtotime($row->created_at.' UTC') > time() - self::MAX_SEND_AGE_HOURS * 3600);
	}

	/** @return object[] The events canSendAgain() lets through, oldest first: what the store can still save */
	public static function getSendableFailures() {
		if (self::getGa4Sender() !== self::SENDER_SERVER) {
			return array();
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `created_at`, `send_status`, `consent_statistics`, `client_id` FROM `#__configbox_tracking_events` WHERE `send_status` = :failed AND `created_at` > :oldest ORDER BY `created_at`",
			array('failed' => self::SEND_FAILED, 'oldest' => gmdate('Y-m-d H:i:s', time() - self::MAX_SEND_AGE_HOURS * 3600)));
		return array_values(array_filter((array) $db->loadObjectList(), array('ConfigboxTracking', 'canSendAgain')));
	}

	/** @return string Until when Google takes an event, in the reader's time */
	public static function getSendableUntil($createdAt) {
		return KenedoTimeHelper::getFormatted(gmdate('Y-m-d H:i:s', strtotime($createdAt.' UTC') + self::MAX_SEND_AGE_HOURS * 3600));
	}

	/**
	 * One more attempt at one event, now.
	 *
	 * @param int $id
	 * @return string '' when it was taken, else the reason
	 */
	public static function sendAgain($id) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__configbox_tracking_events` WHERE `id` = :id", array('id' => (int) $id));
		$row = $db->loadObject();
		if (!$row || !self::canSendAgain($row)) {
			return KText::_('TRACKING_CANNOT_SEND_AGAIN', 'This event cannot be sent any more.');
		}
		if (self::sendRow($row, ConfigboxTrackingDestinationRegistry::getCurrent())) {
			return '';
		}
		$db->setPreparedQuery("SELECT `send_message` FROM `#__configbox_tracking_events` WHERE `id` = :id", array('id' => (int) $id));
		return (string) $db->loadResult() ?: KText::_('TRACKING_STATUS_FAILED', 'Failed');
	}

	/**
	 * Removes rows older than the store keeps them. Called by the clean-up; 0 days keeps them for good.
	 *
	 * @return int
	 */
	public static function prune() {
		$days = (int) CbSettings::getInstance()->get('tracking_log_days', 180);
		if ($days <= 0) {
			return 0;
		}
		$db = KenedoPlatform::getDb();
		$db->setQuery("DELETE FROM `#__configbox_tracking_visitors` WHERE `created_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ".$days." DAY)");
		$db->query();
		$db->setQuery("DELETE FROM `#__configbox_tracking_events` WHERE `created_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ".$days." DAY)");
		$db->query();
		return (int) $db->getAffectedRows();
	}

	/** @return string An address without its query (it can carry tokens and e-mail addresses), or '' */
	protected static function cleanUrl($url) {
		$url = (string) preg_replace('/[?#].*$/s', '', trim((string) $url));
		return preg_match('#^https?://#i', $url) ? mb_substr($url, 0, 500) : '';
	}

	/** @return string */
	protected static function getSalt() {
		$salt = (string) ConfigboxSystemVars::getVar('tracking_salt');
		if ($salt === '') {
			$salt = bin2hex(random_bytes(32));
			ConfigboxSystemVars::setVar('tracking_salt', $salt);
		}
		return $salt;
	}

}
