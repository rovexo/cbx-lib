<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Customer webhooks: webhooks customers and the people of sales partners set up themselves - in the
 * "AI agents" tab of their area, or over /cbx-api/v1/my/webhooks - so their own software hears about
 * their quotes and orders without asking every few minutes.
 *
 * WHAT ONE IS. A row of #__configbox_webhooks like the store's own (migration 3.8.260), with
 * `owner_cb_user_id` set: the person it belongs to and acts as. It shares everything else with the
 * store's webhooks - the deliveries table, the signature (X-CBX-Signature, HMAC-SHA256), the retry
 * schedule, the delivery pass (ConfigboxWebhookHelper::deliverDue) - so a receiver written for one
 * works for the other. The store's screens and its `webhook` entity never show one
 * (ConfigboxModelWebhooks::getAccessWheres); the back office has its own list (Customer webhooks).
 *
 * WHAT IT HEARS. Only the events of getEvents() - things about the person's own quotes and orders a
 * customer's software acts on - and of those only the ones about a document the person may see:
 *
 *   - the gate is ConfigboxApiMyHelper::mayReadDocument() with the visibility frozen in `with_partner`
 *     (a sales partner person's webhook also sees the partner's customers' documents);
 *   - the payload's `resource` is ConfigboxApiRepresentation::filter() for the person as a party
 *     viewer - exactly what GET /cbx-api/v1/my/quotes/{id} or /my/orders/{id} returns. Never the
 *     store's resource: a partner's end customer never gets the partner's figures, nobody gets the
 *     store's internal note, an unreleased quote carries no prices;
 *   - `changes` keep only fields whose new value is the one in that filtered resource (a figure
 *     that differs is the store's, and is dropped), and `context` only what getContextKeys() allows.
 *
 * Everything is rebuilt per subscription from the resource type and id, so nothing the store's
 * dispatch carries reaches a customer's URL by accident.
 *
 * WHERE IT MAY SEND. https only, to an address on the public internet: checked when it is made and
 * again, pinned (CURLOPT_RESOLVE), on every attempt (ConfigboxWebhookHelper::send) - a customer
 * cannot point the store's server at its own network. Certificates are always verified, no extra
 * headers, no materials, the ConfigBox format.
 *
 * HOW IT IS SENT. Queued: the event only records the delivery, the next delivery pass sends it - a
 * slow receiver of a customer never slows down an order. The test event goes out at once.
 *
 * WHO MAY. The store's switch (setting `customer_webhooks`, on by default) and the same permission
 * API keys follow (ConfigboxCustomerApiKeys::mayUseKeys - the AI agent access of the account). At
 * most getMax() webhooks per person. Ten failed attempts in a row pause it (`paused_by` = auto) and
 * the person gets an e-mail; they switch it back on in the tab. Paused by the store, only the store
 * can switch it on again.
 *
 * @see docs/technical/com_configbox_customer_webhooks.md
 */
class ConfigboxCustomerWebhooks {

	/** Session keys: the webhook just made (its secret shown once), and a refused form. */
	const SESSION_CREATED = 'customer_webhook_created';
	const SESSION_REFUSAL = 'customer_webhook_refusal';
	const SESSION_TEST = 'customer_webhook_test';

	const PAUSED_AUTO = 'auto';
	const PAUSED_OWNER = 'owner';
	const PAUSED_STORE = 'store';

	/** How many webhooks one person may have, unless the store sets another number. */
	const DEFAULT_MAX = 5;

	/** The highest number the store may set. */
	const MAX_MAX = 50;

	/** Failed attempts in a row that pause a customer webhook (the store's own pause after as many). */
	const PAUSE_AFTER_FAILURES = 10;

	/** Lines of the delivery log the tab shows. */
	const LOG_SIZE = 20;

	/**
	 * How many days a delivery of a customer webhook is kept while it cannot go out (the webhook is paused,
	 * or still failing): older ones are dropped, status `expired`. A store sets its own number by defining
	 * the constant CBX_CUSTOMER_WEBHOOK_HOLD_DAYS in a system override (see getHoldDays()).
	 */
	const HOLD_DAYS = 3;

	/** The fewest hold days allowed: the retry schedule of a delivery takes about 1.6 days. */
	const HOLD_DAYS_MIN = 2;

	/** Job F's event (deal stages). Offered to sales partners once the store's event table knows it. */
	const EVENT_DEAL_STAGE_CHANGED = 'quote.deal_stage_changed';

	/** An event this class adds to the store's table: the validity of a quote ran out. */
	const EVENT_QUOTE_EXPIRED = 'quote.expired';

	// ---------------------------------------------------------------------------------------------
	// The events
	// ---------------------------------------------------------------------------------------------

	/**
	 * The events a customer or sales partner webhook may subscribe to, in the order the form shows
	 * them. The keys are the store's own event keys (ConfigboxWebhookEvents) - one event, one key,
	 * whoever listens.
	 *
	 * @param bool $forPartner Whether the person is one of a sales partner's people (gets the
	 *                         partner-only events)
	 * @return array<string, array{group: string, label: string, text: string, partner: bool}>
	 */
	public static function getEvents($forPartner = true) {

		$quotes = KText::_('CWH_GROUP_QUOTES', 'Quotes');
		$approvals = KText::_('CWH_GROUP_APPROVALS', 'Approvals');
		$orders = KText::_('CWH_GROUP_ORDERS', 'Orders');

		$events = array(
			ConfigboxWebhookEvents::QUOTE_REQUESTED => array('group' => $quotes, 'partner' => false,
				'label' => KText::_('CWH_EVT_QUOTE_REQUESTED', 'A quote was created'),
				'text'  => KText::_('CWH_EVT_QUOTE_REQUESTED_TEXT', 'Also when a quote is asked for again after changes.')),
			ConfigboxWebhookEvents::QUOTE_PRICES_RELEASED => array('group' => $quotes, 'partner' => false,
				'label' => KText::_('CWH_EVT_QUOTE_PRICES_RELEASED', 'A quote was sent with its prices'),
				'text'  => KText::_('CWH_EVT_QUOTE_PRICES_RELEASED_TEXT', 'We priced a quote that waited for prices. It can be accepted now.')),
			ConfigboxWebhookEvents::QUOTE_UPDATED => array('group' => $quotes, 'partner' => false,
				'label' => KText::_('CWH_EVT_QUOTE_UPDATED', 'A quote was changed'),
				'text'  => KText::_('CWH_EVT_QUOTE_UPDATED_TEXT', 'Its reference, cost centre, note or prices. What changed is listed with it.')),
			ConfigboxWebhookEvents::QUOTE_ACCEPTED => array('group' => $quotes, 'partner' => false,
				'label' => KText::_('CWH_EVT_QUOTE_ACCEPTED', 'A quote was accepted'),
				'text'  => KText::_('CWH_EVT_QUOTE_ACCEPTED_TEXT', 'It became an order; the order number is with it.')),
			ConfigboxWebhookEvents::QUOTE_DECLINED => array('group' => $quotes, 'partner' => false,
				'label' => KText::_('CWH_EVT_QUOTE_DECLINED', 'We declined a quote request'),
				'text'  => KText::_('CWH_EVT_QUOTE_DECLINED_TEXT', 'With our message to you.')),
			ConfigboxWebhookEvents::QUOTE_RETURNED => array('group' => $quotes, 'partner' => false,
				'label' => KText::_('CWH_EVT_QUOTE_RETURNED', 'We returned a quote request for changes'),
				'text'  => KText::_('CWH_EVT_QUOTE_RETURNED_TEXT', 'With our message to you. It can be changed and asked for again.')),
			self::EVENT_QUOTE_EXPIRED => array('group' => $quotes, 'partner' => false,
				'label' => KText::_('CWH_EVT_QUOTE_EXPIRED', 'A quote expired'),
				'text'  => KText::_('CWH_EVT_QUOTE_EXPIRED_TEXT', 'Its validity ran out before it was accepted.')),
			self::EVENT_DEAL_STAGE_CHANGED => array('group' => $quotes, 'partner' => true,
				'label' => KText::_('CWH_EVT_DEAL_STAGE_CHANGED', 'A deal moved to another stage'),
				'text'  => KText::_('CWH_EVT_DEAL_STAGE_CHANGED_TEXT', 'For sales partners: one of your quotes moved in your deal stages.')),

			ConfigboxWebhookEvents::QUOTE_APPROVAL_REQUESTED => array('group' => $approvals, 'partner' => false,
				'label' => KText::_('CWH_EVT_APPROVAL_REQUESTED', 'An order waits for a colleague\'s approval'),
				'text'  => KText::_('CWH_EVT_APPROVAL_REQUESTED_TEXT', 'Somebody in your company ordered above their limit.')),
			ConfigboxWebhookEvents::QUOTE_APPROVAL_DECIDED => array('group' => $approvals, 'partner' => false,
				'label' => KText::_('CWH_EVT_APPROVAL_DECIDED', 'A colleague approved or declined an order'),
				'text'  => KText::_('CWH_EVT_APPROVAL_DECIDED_TEXT', 'Approved, it becomes an order - or, where you pay first, it waits for you in the checkout.')),
			ConfigboxWebhookEvents::QUOTE_STORE_APPROVAL_REQUESTED => array('group' => $approvals, 'partner' => false,
				'label' => KText::_('CWH_EVT_STORE_APPROVAL_REQUESTED', 'An AI agent\'s order waits for us'),
				'text'  => KText::_('CWH_EVT_STORE_APPROVAL_REQUESTED_TEXT', 'We look at orders from AI agents before we accept them.')),
			ConfigboxWebhookEvents::QUOTE_STORE_APPROVAL_DECIDED => array('group' => $approvals, 'partner' => false,
				'label' => KText::_('CWH_EVT_STORE_APPROVAL_DECIDED', 'We approved or declined an AI agent\'s order'),
				'text'  => KText::_('CWH_EVT_STORE_APPROVAL_DECIDED_TEXT', 'Approved, it becomes an order - or, where you pay first, it waits for you in the checkout.')),

			ConfigboxWebhookEvents::ORDER_CREATED => array('group' => $orders, 'partner' => false,
				'label' => KText::_('CWH_EVT_ORDER_CREATED', 'An order was placed'),
				'text'  => KText::_('CWH_EVT_ORDER_CREATED_TEXT', 'From the checkout, or from an accepted or approved quote.')),
			ConfigboxWebhookEvents::ORDER_STATUS_CHANGED => array('group' => $orders, 'partner' => false,
				'label' => KText::_('CWH_EVT_ORDER_STATUS_CHANGED', 'An order was confirmed, shipped, completed or cancelled'),
				'text'  => KText::_('CWH_EVT_ORDER_STATUS_CHANGED_TEXT', 'The status before and after are with it.')),
			ConfigboxWebhookEvents::ORDER_PAID => array('group' => $orders, 'partner' => false,
				'label' => KText::_('CWH_EVT_ORDER_PAID', 'An order was paid'),
				'text'  => KText::_('CWH_EVT_ORDER_PAID_TEXT', 'The payment arrived, or we marked it paid.')),
		);

		foreach ($events as $key => $event) {
			// Only what the store fires at all: job F's deal stages appear once they are in the store's table.
			if (!ConfigboxWebhookEvents::isKnown($key)) {
				unset($events[$key]);
				continue;
			}
			if ($event['partner'] && !$forPartner) {
				unset($events[$key]);
			}
		}

		return $events;
	}

	/**
	 * @return string[] Every key a customer webhook may hold (partner events included)
	 */
	public static function getKeys() {
		return array_keys(self::getEvents(true));
	}

	/**
	 * What of an event's `context` a customer webhook gets. What is not named here stays with the
	 * store: the reason staff gave for a price release, a payment provider's transaction id, an
	 * approver's limit.
	 *
	 * @param string $event
	 * @return string[]
	 */
	public static function getContextKeys($event) {
		$keys = array(
			ConfigboxWebhookEvents::QUOTE_REQUESTED => array('revision'),
			ConfigboxWebhookEvents::QUOTE_ACCEPTED => array('orderId'),
			ConfigboxWebhookEvents::QUOTE_DECLINED => array('message'),
			ConfigboxWebhookEvents::QUOTE_RETURNED => array('message'),
			ConfigboxWebhookEvents::QUOTE_APPROVAL_REQUESTED => array('reason'),
			ConfigboxWebhookEvents::QUOTE_APPROVAL_DECIDED => array('approved', 'note', 'orderId'),
			ConfigboxWebhookEvents::QUOTE_STORE_APPROVAL_DECIDED => array('approved', 'orderId'),
			ConfigboxWebhookEvents::ORDER_CREATED => array('quoteId'),
		);
		return isset($keys[$event]) ? $keys[$event] : array();
	}

	// ---------------------------------------------------------------------------------------------
	// The store's say
	// ---------------------------------------------------------------------------------------------

	/** @return bool Whether the store lets customers and partners set up webhooks (on by default) */
	public static function isEnabled() {
		// Customer webhooks are the `ai` add-on (B6).
		return ConfigboxLicense::has(ConfigboxLicense::ADDON_AI) && ((string) ConfigboxCommerce2Settings::get('customer_webhooks', '1') !== '0');
	}

	/**
	 * @return int Days a customer webhook's delivery is kept before it is dropped: HOLD_DAYS, or the
	 *             store's CBX_CUSTOMER_WEBHOOK_HOLD_DAYS (at least HOLD_DAYS_MIN)
	 */
	public static function getHoldDays() {
		$days = defined('CBX_CUSTOMER_WEBHOOK_HOLD_DAYS') ? (int) constant('CBX_CUSTOMER_WEBHOOK_HOLD_DAYS') : static::HOLD_DAYS;
		return max(static::HOLD_DAYS_MIN, $days);
	}

	/**
	 * Drops the deliveries of customer webhooks that waited longer than getHoldDays() - held while the
	 * webhook was paused, or retried that long: status `expired`, kept in the log for the owner to see.
	 *
	 * @return int How many were dropped
	 */
	public static function expireHeld() {
		try {
			$db = KenedoPlatform::getDb();
			$limit = KenedoTimeHelper::getNormalizedTime('-'.static::getHoldDays().' days', 'datetime');
			$db->setPreparedQuery(
				"UPDATE `#__configbox_webhook_deliveries` AS `delivery`
				INNER JOIN `#__configbox_webhooks` AS `webhook` ON `webhook`.`id` = `delivery`.`webhook_id`
				SET `delivery`.`status` = :expired, `delivery`.`next_attempt_at` = NULL
				WHERE `webhook`.`owner_cb_user_id` IS NOT NULL AND `delivery`.`status` IN (:pending, :failed) AND `delivery`.`created_at` < :limit",
				array('expired' => ConfigboxWebhookHelper::STATUS_EXPIRED, 'pending' => ConfigboxWebhookHelper::STATUS_PENDING, 'failed' => ConfigboxWebhookHelper::STATUS_FAILED, 'limit' => $limit)
			);
			$db->query();
			return (int) $db->getAffectedRows();
		}
		catch (Throwable $e) {
			KLog::log('Customer webhooks: dropping held deliveries failed: '.$e->getMessage(), ConfigboxWebhookHelper::LOG_CHANNEL);
			return 0;
		}
	}

	/** @return int How many webhooks one person may have */
	public static function getMax() {
		$max = (int) ConfigboxCommerce2Settings::get('customer_webhooks_max', (string) self::DEFAULT_MAX);
		return max(1, min(self::MAX_MAX, $max ?: self::DEFAULT_MAX));
	}

	/**
	 * Whether a person may have webhooks and get deliveries: the store's switch and the permission
	 * their API keys follow.
	 *
	 * @param int $cbUserId
	 * @return bool
	 */
	public static function mayUse($cbUserId) {
		return ((int) $cbUserId > 0 && self::isEnabled() && ConfigboxCustomerApiKeys::mayUseKeys((int) $cbUserId));
	}

	// ---------------------------------------------------------------------------------------------
	// The address
	// ---------------------------------------------------------------------------------------------

	/**
	 * Checks an address a customer gave: https, complete, on the public internet.
	 *
	 * @param string $url
	 * @return array ConfigboxRemoteFileHelper::checkPublicUrl()'s target (url, host, port, ip)
	 * @throws KenedoValidationException naming the field `url`
	 */
	public static function checkUrl($url) {

		$url = trim((string) $url);

		if ($url === '' || !preg_match('#^https://#i', $url)) {
			throw self::refusal('url', KText::_('CWH_URL_HTTPS', 'Please enter a complete address that starts with https://.'));
		}

		try {
			return ConfigboxRemoteFileHelper::checkPublicUrl($url);
		}
		catch (ConfigboxRemoteFileException $e) {
			if ($e->getReason() === ConfigboxRemoteFileException::NOT_ALLOWED) {
				throw self::refusal('url', KText::_('CWH_URL_PRIVATE', 'This address is not on the public internet. We send webhooks only to addresses anybody can reach - not to a local network, this server or a private range.'));
			}
			if ($e->getReason() === ConfigboxRemoteFileException::UNREACHABLE) {
				throw self::refusal('url', KText::_('CWH_URL_UNKNOWN_HOST', 'We cannot find this address. Please check the host name.'));
			}
			throw self::refusal('url', KText::_('CWH_URL_HTTPS', 'Please enter a complete address that starts with https://.'));
		}
	}

	/**
	 * @param string $field
	 * @param string $message
	 * @return KenedoValidationException
	 */
	protected static function refusal($field, $message) {
		return new KenedoValidationException($message, array(array('field' => $field, 'label' => $field, 'message' => $message)));
	}

	// ---------------------------------------------------------------------------------------------
	// Making, listing, changing
	// ---------------------------------------------------------------------------------------------

	/**
	 * Makes a webhook and returns its secret in the clear - the only time it can be shown.
	 *
	 * @param int      $cbUserId    The person it belongs to and acts as
	 * @param string   $url
	 * @param string[] $events      Keys of getEvents()
	 * @param bool     $withPartner Whether it sees what the person sees as a sales partner (their
	 *                              customers' documents) - the page: whether they are one; the API:
	 *                              whether the key has partner:read
	 * @param string   $title       A name; default: the host
	 * @return array{id: int, secret: string}
	 * @throws KenedoValidationException naming the field(s)
	 */
	public static function create($cbUserId, $url, array $events, $withPartner, $title = '') {

		$cbUserId = (int) $cbUserId;

		if (!self::mayUse($cbUserId)) {
			throw new KenedoValidationException(KText::_('CWH_NOT_ALLOWED', 'Webhooks are not available for your account.'));
		}

		if (count(self::getFor($cbUserId)) >= self::getMax()) {
			throw new KenedoValidationException(sprintf(KText::_('CWH_TOO_MANY', 'You have %s webhooks, the most we allow. Delete one you no longer need first.'), self::getMax()));
		}

		$issues = array();
		$target = null;

		try {
			$target = self::checkUrl($url);
		}
		catch (KenedoValidationException $e) {
			$issues = array_merge($issues, $e->getIssues());
		}

		$keys = array();
		try {
			$keys = self::checkEvents($events, ConfigboxCustomerApiKeys::isPartnerPerson($cbUserId));
		}
		catch (KenedoValidationException $e) {
			$issues = array_merge($issues, $e->getIssues());
		}

		$title = trim((string) $title);
		if (mb_strlen($title) > 100) {
			$issues[] = array('field' => 'title', 'label' => 'title', 'message' => KText::_('CWH_TITLE_TOO_LONG', 'Please keep the name to 100 characters.'));
		}

		if ($issues) {
			throw new KenedoValidationException($issues[0]['message'], $issues);
		}

		$secret = ConfigboxWebhookHelper::generateSecret();

		$row = new stdClass();
		$row->title = ($title !== '') ? $title : (string) $target['host'];
		$row->url = (string) $target['url'];
		$row->secret = ConfigboxSecretStore::encrypt($secret);
		$row->events = implode(',', $keys);
		$row->include_materials = 0;
		$row->headers = '';
		$row->delivery_mode = ConfigboxWebhookHelper::MODE_QUEUED;
		$row->verify_ssl = 1;
		$row->is_active = 1;
		$row->note = '';
		$row->consecutive_failures = 0;
		$row->last_delivery_status = '';
		$row->created_at = KenedoTimeHelper::getNormalizedTime('now', 'datetime');
		$row->ordering = 0;
		$row->payload_format = 'cbx';
		$row->owner_cb_user_id = $cbUserId;
		$row->with_partner = $withPartner ? 1 : 0;

		KenedoPlatform::getDb()->insertObject('#__configbox_webhooks', $row, 'id');

		return array('id' => (int) $row->id, 'secret' => $secret);
	}

	/**
	 * @param string[] $events
	 * @param bool     $forPartner
	 * @return string[] The keys, in the catalogue's order
	 * @throws KenedoValidationException
	 */
	public static function checkEvents(array $events, $forPartner) {

		$offered = self::getEvents($forPartner);
		$picked = array();

		foreach ($events as $event) {
			$event = trim((string) $event);
			if ($event === '') {
				continue;
			}
			if (!isset($offered[$event])) {
				throw self::refusal('events', sprintf(KText::_('CWH_EVENT_UNKNOWN', 'There is no event %s for your webhooks.'), $event));
			}
			$picked[$event] = true;
		}

		if (!$picked) {
			throw self::refusal('events', KText::_('CWH_EVENTS_NONE', 'Please choose at least one event.'));
		}

		return array_values(array_intersect(array_keys($offered), array_keys($picked)));
	}

	/**
	 * A person's webhooks, newest first. Never with the secret.
	 *
	 * @param int $cbUserId
	 * @return object[]
	 */
	public static function getFor($cbUserId) {
		return self::load("w.`owner_cb_user_id` = :owner", array('owner' => (int) $cbUserId));
	}

	/**
	 * Every customer webhook, for the back office. Newest first.
	 *
	 * @param int $limit
	 * @return object[] as getFor(), plus the owner's name and e-mail
	 */
	public static function getAll($limit = 500) {
		return self::load("w.`owner_cb_user_id` IS NOT NULL", array(), $limit);
	}

	/**
	 * One of a person's webhooks.
	 *
	 * @param int $id
	 * @param int $cbUserId 0 = whoever's (the back office)
	 * @return object|null
	 */
	public static function getOne($id, $cbUserId = 0) {
		$params = array('id' => (int) $id);
		$where = "w.`id` = :id AND w.`owner_cb_user_id` IS NOT NULL";
		if ((int) $cbUserId > 0) {
			$where .= " AND w.`owner_cb_user_id` = :owner";
			$params['owner'] = (int) $cbUserId;
		}
		$rows = self::load($where, $params, 1);
		return $rows ? $rows[0] : null;
	}

	/**
	 * @param string $where
	 * @param array  $params
	 * @param int    $limit
	 * @return object[]
	 */
	protected static function load($where, array $params, $limit = 500) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT w.`id`, w.`title`, w.`url`, w.`events`, w.`is_active`, w.`paused_at`, w.`paused_by`, w.`consecutive_failures`,
				w.`last_delivery_at`, w.`last_delivery_status`, w.`created_at`, w.`owner_cb_user_id`, w.`with_partner`,
				TRIM(CONCAT(COALESCE(u.`billing_first_name`, ''), ' ', COALESCE(u.`billing_last_name`, ''))) AS `owner_name`,
				u.`billing_email` AS `owner_email`, u.`billing_company_name` AS `owner_company`
			FROM `#__configbox_webhooks` AS w
			LEFT JOIN `#__configbox_users` AS u ON u.`id` = w.`owner_cb_user_id`
			WHERE ".$where."
			ORDER BY w.`id` DESC
			LIMIT ".max(1, (int) $limit),
			$params
		);

		$rows = (array) $db->loadObjectList();

		foreach ($rows as $row) {
			$row->event_keys = array_values(array_filter(explode(',', (string) $row->events)));
			if (trim((string) $row->owner_name) === '') {
				$row->owner_name = (string) $row->owner_email;
			}
		}

		return $rows;
	}

	/**
	 * Changes the events or the name of one of a person's webhooks. The address does not change: a new
	 * address is a new webhook (with a new secret).
	 *
	 * @param int           $id
	 * @param int           $cbUserId
	 * @param string[]|null $events null = unchanged
	 * @param string|null   $title  null = unchanged
	 * @return bool false when it is not theirs
	 * @throws KenedoValidationException
	 */
	public static function updateFor($id, $cbUserId, $events = null, $title = null) {

		$row = self::getOne($id, $cbUserId);

		if (!$row) {
			return false;
		}

		$set = array();
		$params = array('id' => (int) $row->id);

		if ($events !== null) {
			$params['events'] = implode(',', self::checkEvents((array) $events, ConfigboxCustomerApiKeys::isPartnerPerson((int) $cbUserId)));
			$set[] = "`events` = :events";
		}

		if ($title !== null) {
			$title = trim((string) $title);
			if ($title === '' || mb_strlen($title) > 100) {
				throw self::refusal('title', KText::_('CWH_TITLE_TOO_LONG', 'Please keep the name to 100 characters.'));
			}
			$params['title'] = $title;
			$set[] = "`title` = :title";
		}

		if ($set) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__configbox_webhooks` SET ".implode(', ', $set)." WHERE `id` = :id", $params);
			$db->query();
		}

		return true;
	}

	/**
	 * Pauses or resumes one of a person's webhooks. A webhook the store paused stays paused.
	 *
	 * @param int  $id
	 * @param int  $cbUserId
	 * @param bool $active
	 * @return bool false when it is not theirs, or the store paused it
	 */
	public static function setActiveFor($id, $cbUserId, $active) {

		$row = self::getOne($id, $cbUserId);

		if (!$row || ($active && (string) $row->paused_by === self::PAUSED_STORE)) {
			return false;
		}

		self::setActive((int) $row->id, $active, self::PAUSED_OWNER);

		return true;
	}

	/**
	 * Pauses or resumes a customer webhook from the back office.
	 *
	 * @param int  $id
	 * @param bool $active
	 * @return bool false when there is no customer webhook with that id
	 */
	public static function setActiveByStore($id, $active) {

		$row = self::getOne($id);

		if (!$row) {
			return false;
		}

		self::setActive((int) $row->id, $active, self::PAUSED_STORE);

		return true;
	}

	/**
	 * @param int    $id
	 * @param bool   $active
	 * @param string $by
	 */
	protected static function setActive($id, $active, $by) {

		$db = KenedoPlatform::getDb();

		if ($active) {
			// What waited too long is not sent (the next delivery pass would drop it too - this keeps the
			// log right at once).
			self::expireHeld();
			// Back on: the run of failures starts again, and the deliveries that waited go, oldest first.
			$db->setPreparedQuery("UPDATE `#__configbox_webhooks` SET `is_active` = 1, `paused_at` = NULL, `paused_by` = NULL, `consecutive_failures` = 0 WHERE `id` = :id", array('id' => (int) $id));
		}
		else {
			$db->setPreparedQuery("UPDATE `#__configbox_webhooks` SET `is_active` = 0, `paused_at` = :now, `paused_by` = :by WHERE `id` = :id", array('id' => (int) $id, 'by' => (string) $by, 'now' => KenedoTimeHelper::getNormalizedTime('now', 'datetime')));
		}

		$db->query();
	}

	/**
	 * Deletes one of a person's webhooks, with its delivery log.
	 *
	 * @param int $id
	 * @param int $cbUserId 0 = the back office
	 * @return bool false when it is not theirs (or no customer webhook at all)
	 */
	public static function delete($id, $cbUserId = 0) {

		$row = self::getOne($id, $cbUserId);

		if (!$row) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		// The deliveries go with it (FK, on delete cascade).
		$db->setPreparedQuery("DELETE FROM `#__configbox_webhooks` WHERE `id` = :id AND `owner_cb_user_id` IS NOT NULL", array('id' => (int) $row->id));
		$db->query();

		return true;
	}

	/**
	 * Sends the test event to one of a person's webhooks, now.
	 *
	 * @param int $id
	 * @param int $cbUserId
	 * @return array|null The delivery after the attempt; null when it is not theirs
	 */
	public static function sendTest($id, $cbUserId) {

		$row = self::getOne($id, $cbUserId);

		if (!$row) {
			return null;
		}

		return ConfigboxWebhookHelper::sendTest((int) $row->id);
	}

	/**
	 * The delivery log of one webhook: the newest LOG_SIZE deliveries.
	 *
	 * @param int $id
	 * @return object[]
	 */
	public static function getLog($id) {
		return ConfigboxWebhookHelper::getDeliveries((int) $id, self::LOG_SIZE);
	}

	// ---------------------------------------------------------------------------------------------
	// Delivering
	// ---------------------------------------------------------------------------------------------

	/**
	 * Whether a subscription row is a customer's.
	 *
	 * @param object $subscription
	 * @return bool
	 */
	public static function isOwned($subscription) {
		return !empty($subscription->owner_cb_user_id);
	}

	/**
	 * The event data as this subscription's owner may see it, or null when they get nothing of it.
	 * Rebuilt from the resource type and id - the store's data is never passed on.
	 *
	 * @param object $subscription A #__configbox_webhooks row with an owner
	 * @param string $event
	 * @param array  $data         What the store's dispatch carries (resourceType, resourceId, changes, context, occurredAt)
	 * @return array|null
	 */
	public static function scopeData($subscription, $event, array $data) {

		$cbUserId = (int) $subscription->owner_cb_user_id;

		if ($event === ConfigboxWebhookEvents::TEST) {
			return ConfigboxWebhookEvents::testData();
		}

		if (!in_array($event, self::getKeys(), true) || !self::mayUse($cbUserId)) {
			return null;
		}

		$type = isset($data['resourceType']) ? (string) $data['resourceType'] : '';
		$id = isset($data['resourceId']) ? (int) $data['resourceId'] : 0;

		if (($type !== 'quote' && $type !== 'order') || $id <= 0 || $type !== ConfigboxWebhookEvents::getResourceType($event)) {
			return null;
		}

		$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId, false);
		$withPartner = !empty($subscription->with_partner);

		// Partner-only events only for somebody who is (still) one of a sales partner's people.
		$events = self::getEvents(true);
		if (!empty($events[$event]['partner']) && (!$withPartner || !ConfigboxCustomerApiKeys::isPartnerPerson($cbUserId))) {
			return null;
		}

		if ($partyId <= 0 || !ConfigboxApiMyHelper::mayReadDocument($type, $id, $partyId, $withPartner)) {
			return null;
		}

		$resource = ConfigboxApiRepresentation::filter($type, ConfigboxApiRepresentation::get($type, $id), ConfigboxApiViewer::party($partyId));

		if ($resource === null) {
			return null;
		}

		$scoped = array(
			'resourceType' => $type,
			'resourceId'   => $id,
			'resource'     => $resource,
			'occurredAt'   => isset($data['occurredAt']) ? (string) $data['occurredAt'] : gmdate('Y-m-d\TH:i:s\Z'),
		);

		// A change only where its new value is what the person sees now - a figure that differs is
		// the store's (the price to a partner, an unreleased price), and stays with the store. A field
		// below the top (`deal.stageId` of the deal events) is looked up along its path, so it goes only
		// to whom the resource still shows it.
		if (!empty($data['changes']) && is_array($data['changes'])) {
			$changes = array();
			foreach ($data['changes'] as $field => $change) {
				if (!is_array($change) || !array_key_exists('to', $change)) {
					continue;
				}
				$seen = $resource;
				foreach (explode('.', (string) $field) as $step) {
					if (!is_array($seen) || !array_key_exists($step, $seen)) {
						continue 2;
					}
					$seen = $seen[$step];
				}
				if ($change['to'] === $seen) {
					$changes[$field] = $change;
				}
			}
			if ($changes) {
				$scoped['changes'] = $changes;
			}
		}

		if (!empty($data['context']) && is_array($data['context'])) {
			$context = array_intersect_key($data['context'], array_flip(self::getContextKeys($event)));
			// The store's message on a quote a sales partner raised is written to the partner: its
			// customer (who sees the document without the partner's block) does not get it.
			if (!empty($resource['salesPartnerId']) && !isset($resource['partner'])) {
				unset($context['message']);
			}
			if ($context) {
				$scoped['context'] = $context;
			}
		}

		return $scoped;
	}

	/**
	 * Called after an attempt paused a customer's webhook: who paused it, and an e-mail to its owner.
	 * Never throws.
	 *
	 * @param object $subscription
	 */
	public static function onAutoPaused($subscription) {

		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__configbox_webhooks` SET `paused_by` = :by WHERE `id` = :id", array('by' => self::PAUSED_AUTO, 'id' => (int) $subscription->id));
			$db->query();
			ConfigboxCustomerWebhookMail::tellPaused($subscription);
		}
		catch (Throwable $e) {
			KLog::log('Customer webhooks: telling the owner of webhook '.(int) $subscription->id.' about the pause failed: '.$e->getMessage(), ConfigboxWebhookHelper::LOG_CHANNEL);
		}
	}

	// ---------------------------------------------------------------------------------------------
	// The API's shape
	// ---------------------------------------------------------------------------------------------

	/**
	 * A webhook as /cbx-api/v1/my/webhooks returns it. Never the secret.
	 *
	 * @param object $row A row of getFor()
	 * @param bool   $withLog Include the delivery log
	 * @return array
	 */
	public static function represent($row, $withLog = false) {

		$data = array(
			'id'                  => (int) $row->id,
			'name'                => (string) $row->title,
			'url'                 => (string) $row->url,
			'events'              => $row->event_keys,
			'status'              => ((int) $row->is_active === 1) ? 'active' : 'paused',
			'pausedBy'            => ((int) $row->is_active === 1 || (string) $row->paused_by === '') ? null : (string) $row->paused_by,
			'pausedAt'            => ((int) $row->is_active === 1) ? null : ConfigboxApiRepresentation::dateTime($row->paused_at),
			'consecutiveFailures' => (int) $row->consecutive_failures,
			'lastDelivery'        => $row->last_delivery_at ? array('at' => ConfigboxApiRepresentation::dateTime($row->last_delivery_at), 'status' => (string) $row->last_delivery_status) : null,
			'includesPartnerCustomers' => !empty($row->with_partner),
			'createdAt'           => ConfigboxApiRepresentation::dateTime($row->created_at),
		);

		if ($withLog) {
			$data['deliveries'] = array();
			foreach (self::getLog((int) $row->id) as $delivery) {
				$data['deliveries'][] = self::representDelivery($delivery);
			}
		}

		return $data;
	}

	/**
	 * @param object $delivery A row of ConfigboxWebhookHelper::getDeliveries()
	 * @return array
	 */
	public static function representDelivery($delivery) {
		return array(
			'id'             => (int) $delivery->id,
			'event'          => (string) $delivery->event,
			'status'         => (string) $delivery->status,
			'attempts'       => (int) $delivery->attempts,
			'responseStatus' => ($delivery->response_status !== null) ? (int) $delivery->response_status : null,
			'createdAt'      => ConfigboxApiRepresentation::dateTime($delivery->created_at),
			'lastAttemptAt'  => ConfigboxApiRepresentation::dateTime($delivery->last_attempt_at),
			'nextAttemptAt'  => ConfigboxApiRepresentation::dateTime($delivery->next_attempt_at),
		);
	}

}

/**
 * The e-mail a customer gets when one of their webhooks was paused after repeated failures.
 */
class ConfigboxCustomerWebhookMail extends ConfigboxCommerce2PartnerMail {

	/** What onConfigboxCommerceBeforeMail calls these mails ($mail['type']) */
	const MAIL_TYPE = 'customer_webhook';

	/**
	 * @param object $subscription A #__configbox_webhooks row with an owner
	 * @return bool
	 */
	public static function tellPaused($subscription) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `billing_first_name`, `billing_last_name`, `billing_email` FROM `#__configbox_users` WHERE `id` = :id", array('id' => (int) $subscription->owner_cb_user_id));
		$user = $db->loadObject();

		if (!$user || trim((string) $user->billing_email) === '') {
			return false;
		}

		$shopData = ConfigboxStoreHelper::getStoreRecord();

		$values = array(
			'{name}'      => trim($user->billing_first_name.' '.$user->billing_last_name),
			'{url}'       => (string) $subscription->url,
			'{failures}'  => (string) (int) ConfigboxCustomerWebhooks::PAUSE_AFTER_FAILURES,
			'{hold_days}' => (string) ConfigboxCustomerWebhooks::getHoldDays(),
			'{page_url}'  => self::pageUrl(),
			'{shop_name}' => ($shopData && !empty($shopData->shopname)) ? (string) $shopData->shopname : '',
		);

		$subject = KText::_('CWH_MAIL_PAUSED_SUBJECT', 'We paused one of your webhooks');
		$body = KText::_('CWH_MAIL_PAUSED_BODY_HELD', "Hello {name},\n\nyour webhook to {url} did not take {failures} deliveries in a row, so we have paused it. Nothing more is sent to it until you switch it on again.\n\nOnce your receiver works again, switch the webhook on in your account - the deliveries that waited are sent then: {page_url}\n\nEvents are kept for {hold_days} days; older ones are not sent.\n\nBest regards\n{shop_name}");

		return self::send((string) $user->billing_email, strtr($subject, $values), ConfigboxMailHelper::fillPlaceholders($body, $values));
	}

	/**
	 * The AI agents tab's address - or, where none can be built (a console run of the delivery pass
	 * has no site address), the way there in words.
	 *
	 * @return string
	 */
	protected static function pageUrl() {
		$url = (string) self::getStorefrontUrl(ConfigboxAgentAccess::getPageLink());
		if ($url === '' || strpos($url, 'joomla.invalid') !== false || !preg_match('#^https?://#', $url)) {
			return KText::_('CWH_MAIL_PAGE_WORDS', 'the tab AI agents of your account, panel Webhooks');
		}
		return $url.'#agent-access-webhooks';
	}

}
