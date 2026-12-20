<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Outbound webhooks: what happened in the store, POSTed as signed JSON to the URLs that asked for
 * it. One subscription names a URL, a secret and the events it wants; every event that fires
 * becomes one DELIVERY per subscription - the payload frozen, sent at once (or queued), retried
 * on a backoff schedule when the other side does not answer 2xx, recorded either way, and
 * retriable by hand. A subscription that fails ten times in a row is paused until someone looks.
 *
 * The receiver verifies `X-CBX-Signature: t=<unix>,v1=<hex>`: v1 is HMAC-SHA256 with the
 * subscription's secret over "<t>.<raw body>"; a t older than five minutes is a replay. The
 * envelope's `key` is the same for every retry of one event, so a receiver that keys on it never
 * handles an event twice.
 *
 * @see ConfigboxWebhookEvents  the events and their payloads
 * @see ObserverWebhooks        where the store's events become dispatches
 */
class ConfigboxWebhookHelper {

	const LOG_CHANNEL = 'custom_webhooks';

	const STATUS_PENDING = 'pending';
	const STATUS_OK = 'ok';
	const STATUS_FAILED = 'failed';
	const STATUS_DEAD = 'dead';
	/** A customer webhook's delivery held longer than ConfigboxCustomerWebhooks::getHoldDays() - not sent. */
	const STATUS_EXPIRED = 'expired';

	const MODE_IMMEDIATE = 'immediate';
	const MODE_QUEUED = 'queued';

	/** Consecutive failures after which a subscription pauses itself. */
	const PAUSE_AFTER_FAILURES = 10;

	/** Seconds until the next attempt, by the number of attempts made; past the end a delivery is dead. */
	const RETRY_SCHEDULE = array(60, 300, 1800, 7200, 43200, 86400);

	/** Seconds a receiver may take before the delivery counts as failed. Short: a checkout waits for it. */
	const TIMEOUT_SECONDS = 5;

	/** Seconds a signature's timestamp may be off before a receiver should refuse it. */
	const SIGNATURE_TOLERANCE = 300;

	/** @var bool Set while the suite is running, so a dispatch in a test never goes to a real URL by accident - see testautomation */
	public static $deliveryDisabled = false;

	// ---------------------------------------------------------------------------------------------
	// Dispatching
	// ---------------------------------------------------------------------------------------------

	/**
	 * An event happened: one delivery per active subscription that wants it, sent at once for
	 * immediate subscriptions. Never throws - a webhook is never a reason for the store's own work
	 * to fail - and returns the deliveries it made.
	 *
	 * @param string $event An event key from ConfigboxWebhookEvents
	 * @param array $data The event's data, as the events catalogue builds it
	 * @param string $key The idempotency key - the same for every retry, different for a new event
	 * @param int|null $onlyWebhookId Restrict to one subscription (the test event)
	 * @return array[] The delivery rows made
	 */
	public static function dispatch($event, array $data, $key, $onlyWebhookId = null) {

		try {

			// THE LICENCE (spec §5, webhooks): store and customer webhooks are the `ai` add-on, and
			// some events need a second one. Without it the event is not dispatched at all - no
			// delivery row. Subscriptions are kept; deliveries queued earlier still go out.
			if (!self::isEventLicensed($event)) {
				return array();
			}

			$subscriptions = self::getSubscriptionsFor($event, $onlyWebhookId);

			if (!count($subscriptions)) {
				return array();
			}

			$deliveries = array();
			$db = KenedoPlatform::getDb();

			foreach ($subscriptions as $subscription) {

				// A customer's or sales partner's own webhook (ConfigboxCustomerWebhooks): the event as
				// its owner may see it - rebuilt from the resource's type and id, filtered like
				// GET /my/... - or nothing. Never the store's data. Always queued: a customer's slow
				// receiver must not slow down the request that fired the event.
				if (ConfigboxCustomerWebhooks::isOwned($subscription)) {
					// One customer's webhook failing to build must not cost the others (and the store's) theirs.
					try {
						$scoped = ConfigboxCustomerWebhooks::scopeData($subscription, $event, $data);
						if ($scoped !== null) {
							$deliveries[] = self::createDelivery($subscription, $event, $key, self::envelope($event, $scoped, $key, $subscription));
						}
					}
					catch (Throwable $e) {
						KLog::log('Webhooks: building '.$event.' for customer webhook '.(int) $subscription->id.' failed: '.$e->getMessage(), self::LOG_CHANNEL);
					}
					continue;
				}

				$payload = self::envelope($event, $data, $key, $subscription);

				// An agent commerce protocol's own order webhook (ACP, UCP): its envelope, or nothing
				// for an event or an order that is not that protocol's.
				if (isset($subscription->payload_format) && in_array((string) $subscription->payload_format, array('acp', 'ucp'), true)) {
					$payload = ConfigboxAgentCommerceWebhooks::envelope((string) $subscription->payload_format, $event, $data);
					if ($payload === null) {
						continue;
					}
				}

				$delivery = self::createDelivery($subscription, $event, $key, $payload);
				$deliveries[] = $delivery;

				if ((string) $subscription->delivery_mode !== self::MODE_QUEUED) {
					// Inside a transaction the attempt waits for the commit: a receiver must not hear
					// of a change before it is stored (it may GET the resource at once), and must not
					// hear of one that is rolled back - the delivery row goes with the rollback, and
					// so does the queued attempt. Without a transaction it runs right away.
					$deliveryId = (int) $delivery['id'];
					$db->deferUntilCommit(function () use ($deliveryId) {
						ConfigboxWebhookHelper::attempt($deliveryId);
					});
				}

			}

			return $deliveries;

		}
		catch (Throwable $e) {
			KLog::log('Webhooks: dispatching '.$event.' failed: '.$e->getMessage(), self::LOG_CHANNEL);
			return array();
		}

	}

	/**
	 * Whether any active webhook wants the event - so a payload is not even built otherwise.
	 * Memoised per request; the table missing (an install mid-migration) reads as nobody.
	 *
	 * @param string $event
	 * @return bool
	 */
	public static function anyoneListens($event) {

		static $memo = array();

		if (!self::isEventLicensed($event)) {
			return false;
		}

		if (!isset($memo[$event])) {
			try {
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_webhooks` WHERE ".self::listensCondition()." AND FIND_IN_SET(:event, `events`)", array('event' => (string) $event));
				$memo[$event] = ((int) $db->loadResult() > 0);
			}
			catch (Throwable $e) {
				$memo[$event] = false;
			}
		}

		return $memo[$event];

	}

	/**
	 * Events that need a second add-on on top of `ai` (spec §5): territories are the sales partner
	 * portal, materials the bill of materials. `quote.deal_*` needs `ai` only (the pipeline is base).
	 */
	const EVENT_PREFIX_ADDONS = array(
		'territory.' => 'portal',
		'materials.' => 'bom',
	);

	/**
	 * Whether the licence lets the event be sent: `ai`, and the add-on its prefix needs.
	 *
	 * @param string $event
	 * @return bool
	 */
	public static function isEventLicensed($event) {

		if (!ConfigboxLicense::has(ConfigboxLicense::ADDON_AI)) {
			return false;
		}

		$addon = self::getEventAddon($event);

		return ($addon === '' || ConfigboxLicense::has($addon));
	}

	/**
	 * @param string $event
	 * @return string The add-on the event needs besides `ai`, or ''
	 */
	public static function getEventAddon($event) {
		foreach (self::EVENT_PREFIX_ADDONS as $prefix => $addon) {
			if (strpos((string) $event, $prefix) === 0) {
				return $addon;
			}
		}
		return '';
	}

	/**
	 * Deliveries still waiting to go out (pending or failed and retried) - what the delivery pass has
	 * to do after `ai` ended.
	 *
	 * @return int
	 */
	public static function countQueuedDeliveries() {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_webhook_deliveries` WHERE `status` IN (:pending, :failed)", array('pending' => self::STATUS_PENDING, 'failed' => self::STATUS_FAILED));
		return (int) $db->loadResult();
	}

	/**
	 * Which webhooks get a delivery made for an event: the active ones, and every customer webhook - a
	 * paused customer webhook keeps its events (held, not attempted) until it is switched on again or
	 * they are older than ConfigboxCustomerWebhooks::getHoldDays(). A paused store webhook gets nothing.
	 *
	 * @return string SQL condition on #__configbox_webhooks
	 */
	protected static function listensCondition() {
		return "(`is_active` = 1 OR `owner_cb_user_id` IS NOT NULL)";
	}

	/**
	 * The subscriptions wanting an event (see listensCondition()), secrets decrypted.
	 *
	 * @param string $event
	 * @param int|null $onlyWebhookId
	 * @return object[]
	 */
	protected static function getSubscriptionsFor($event, $onlyWebhookId = null) {

		$db = KenedoPlatform::getDb();
		$sql = "SELECT * FROM `#__configbox_webhooks` WHERE ".self::listensCondition()." AND FIND_IN_SET(:event, `events`)";
		$params = array('event' => (string) $event);

		if ($onlyWebhookId) {
			$sql = "SELECT * FROM `#__configbox_webhooks` WHERE `id` = :id";
			$params = array('id' => (int) $onlyWebhookId);
		}

		$db->setPreparedQuery($sql, $params);

		return $db->loadObjectList() ?: array();

	}

	/**
	 * The JSON a receiver gets.
	 *
	 * @param string $event
	 * @param array $data
	 * @param string $key
	 * @param object $subscription
	 * @return array
	 */
	protected static function envelope($event, array $data, $key, $subscription) {

		// {event, id, occurredAt, site, webhook, resourceType, resourceId, resource, changes?, context?}
		// - `resource` is the resource exactly as its REST GET returns it (ConfigboxWebhookEvents::emit()).
		$envelope = array(
			'event'        => (string) $event,
			'id'           => (string) $key,
			'occurredAt'   => isset($data['occurredAt']) ? (string) $data['occurredAt'] : gmdate('Y-m-d\TH:i:s\Z'),
			'site'         => KenedoPlatform::p()->getUrlBase(),
			'webhook'      => (int) $subscription->id,
			'resourceType' => isset($data['resourceType']) ? $data['resourceType'] : null,
			'resourceId'   => isset($data['resourceId']) ? $data['resourceId'] : null,
			'resource'     => isset($data['resource']) ? $data['resource'] : null,
		);

		foreach (array('changes', 'context') as $part) {
			if (!empty($data[$part])) {
				$envelope[$part] = $data[$part];
			}
		}

		// The order's materials ride along when the subscription asks and the order has any - the
		// document the ERP hand-over sends, so an iPaaS gets the same shape a direct push does. The
		// document is the classic checkout's (the orders materials are frozen with).
		if (!empty($subscription->include_materials) && ConfigboxBomHelper::isAvailable() && !ConfigboxCustomerWebhooks::isOwned($subscription) && $envelope['resourceType'] === 'checkout-order' && $envelope['resourceId']) {
			try {
				$envelope['materials'] = ConfigboxBomPushHelper::getOrderMaterialsDocument((int) $envelope['resourceId']);
			}
			catch (Throwable $e) {
				$envelope['materials'] = null;
			}
		}

		return $envelope;

	}

	/**
	 * @param object $subscription
	 * @param string $event
	 * @param string $key
	 * @param array $payload
	 * @return array The row
	 */
	protected static function createDelivery($subscription, $event, $key, array $payload) {

		$row = new stdClass();
		$row->webhook_id = (int) $subscription->id;
		$row->event = (string) $event;
		$row->event_key = mb_substr((string) $key, 0, 190);
		$row->payload = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$row->status = self::STATUS_PENDING;
		$row->attempts = 0;
		$row->next_attempt_at = KenedoTimeHelper::getNormalizedTime('now', 'datetime');
		$row->last_attempt_at = NULL;
		$row->response_status = NULL;
		$row->response_excerpt = '';
		$row->created_at = KenedoTimeHelper::getNormalizedTime('now', 'datetime');
		$row->delivered_at = NULL;

		KenedoPlatform::getDb()->insertObject('#__configbox_webhook_deliveries', $row, 'id');

		return (array) $row;

	}

	// ---------------------------------------------------------------------------------------------
	// Sending
	// ---------------------------------------------------------------------------------------------

	/**
	 * One attempt at one delivery: signs, sends, records the answer, schedules the next attempt or
	 * marks it delivered or dead, and keeps the subscription's failure count.
	 *
	 * @param int $deliveryId
	 * @param bool $byHand A retry someone asked for: counts, but never pauses the subscription
	 * @return array The delivery row after the attempt
	 */
	public static function attempt($deliveryId, $byHand = false) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__configbox_webhook_deliveries` WHERE `id` = ".intval($deliveryId));
		$delivery = $db->loadObject();

		if (!$delivery) {
			throw new KenedoValidationException(KText::sprintf('There is no webhook delivery with ID %s.', intval($deliveryId)));
		}

		$db->setQuery("SELECT * FROM `#__configbox_webhooks` WHERE `id` = ".intval($delivery->webhook_id));
		$subscription = $db->loadObject();

		if (!$subscription) {
			throw new KenedoValidationException(KText::sprintf('The webhook of delivery %s is gone.', intval($deliveryId)));
		}

		$now = KenedoTimeHelper::getNormalizedTime('now', 'datetime');
		$attempts = (int) $delivery->attempts + 1;

		$update = new stdClass();
		$update->id = (int) $delivery->id;
		$update->attempts = $attempts;
		$update->last_attempt_at = $now;

		if (self::$deliveryDisabled) {
			$response = array('status' => 0, 'body' => 'delivery disabled', 'error' => 'delivery disabled');
		}
		else {
			$response = self::send($subscription, $delivery);
		}

		$update->response_status = (int) $response['status'] ?: NULL;
		$update->response_excerpt = mb_substr(trim((string) ($response['error'] !== '' ? $response['error'] : self::excerpt((string) $response['body']))), 0, 500);

		$ok = ((int) $response['status'] >= 200 && (int) $response['status'] < 300);

		if ($ok) {
			$update->status = self::STATUS_OK;
			$update->delivered_at = $now;
			$update->next_attempt_at = NULL;
		}
		elseif ($attempts <= count(self::RETRY_SCHEDULE)) {
			$update->status = self::STATUS_FAILED;
			$update->next_attempt_at = KenedoTimeHelper::getNormalizedTime('+'.self::RETRY_SCHEDULE[$attempts - 1].' seconds', 'datetime');
		}
		else {
			$update->status = self::STATUS_DEAD;
			$update->next_attempt_at = NULL;
		}

		$db->updateObject('#__configbox_webhook_deliveries', $update, 'id');

		// updateObject skips nulls (a null is not a scalar to it), so a cleared next attempt
		// has to be written on its own - a delivered row that still names one reads as due.
		if ($update->next_attempt_at === NULL) {
			$db->setQuery("UPDATE `#__configbox_webhook_deliveries` SET `next_attempt_at` = NULL WHERE `id` = ".intval($delivery->id));
			$db->query();
		}

		self::noteOnSubscription($subscription, $ok, $now, $byHand);

		if (!$ok) {
			KLog::log('Webhooks: delivery '.intval($delivery->id).' of '.$delivery->event.' to webhook '.intval($subscription->id).' failed (attempt '.$attempts.'): '.$update->response_excerpt, self::LOG_CHANNEL);
		}

		$db->setQuery("SELECT * FROM `#__configbox_webhook_deliveries` WHERE `id` = ".intval($deliveryId));

		return (array) $db->loadObject();

	}

	/**
	 * The subscription's own bookkeeping after an attempt: the last result, and the run of
	 * failures that pauses it.
	 *
	 * @param object $subscription
	 * @param bool $ok
	 * @param string $now
	 * @param bool $byHand
	 */
	protected static function noteOnSubscription($subscription, $ok, $now, $byHand) {

		$update = new stdClass();
		$update->id = (int) $subscription->id;
		$update->last_delivery_at = $now;
		$update->last_delivery_status = $ok ? self::STATUS_OK : self::STATUS_FAILED;
		$update->consecutive_failures = $ok ? 0 : (int) $subscription->consecutive_failures + 1;

		if (!$ok && !$byHand && $update->consecutive_failures >= self::PAUSE_AFTER_FAILURES && (int) $subscription->is_active === 1) {
			$update->is_active = 0;
			$update->paused_at = $now;
			KLog::log('Webhooks: webhook '.intval($subscription->id).' paused after '.$update->consecutive_failures.' failures in a row.', self::LOG_CHANNEL);
		}

		KenedoPlatform::getDb()->updateObject('#__configbox_webhooks', $update, 'id');
		KenedoModel::getModel('ConfigboxModelWebhooks')->forgetRecord((int) $subscription->id);

		// A customer's webhook: noted as paused by the system, and its owner gets an e-mail.
		if (isset($update->is_active) && (int) $update->is_active === 0 && ConfigboxCustomerWebhooks::isOwned($subscription)) {
			ConfigboxCustomerWebhooks::onAutoPaused($subscription);
		}

	}

	/**
	 * The HTTP request: the frozen payload, the signature headers, the subscription's own headers.
	 *
	 * @param object $subscription
	 * @param object $delivery
	 * @return array {status: int, body: string, error: string}
	 */
	protected static function send($subscription, $delivery) {

		$body = (string) $delivery->payload;
		$timestamp = time();
		$secret = ConfigboxSecretStore::decrypt((string) $subscription->secret);

		// A customer's own webhook: https to an address on the public internet, checked on every
		// attempt and pinned for the connection (a name that answers differently the second time
		// cannot slip in), the certificate always verified, nothing but the signed body and its headers.
		if (ConfigboxCustomerWebhooks::isOwned($subscription)) {
			try {
				$target = ConfigboxCustomerWebhooks::checkUrl((string) $subscription->url);
			}
			catch (KenedoValidationException $e) {
				return array('status' => 0, 'body' => '', 'error' => $e->getMessage());
			}
			return self::post((string) $subscription->url, $body, array(
				'Content-Type: application/json',
				'Accept: application/json',
				'User-Agent: ConfigBox-Webhooks/1',
				'X-CBX-Event: '.$delivery->event,
				'X-CBX-Delivery: '.(int) $delivery->id,
				'X-CBX-Webhook: '.(int) $subscription->id,
				'X-CBX-Attempt: '.((int) $delivery->attempts + 1),
				'X-CBX-Signature: '.self::signature($secret, $timestamp, $body),
			), true, $target['host'].':'.$target['port'].':'.(strpos($target['ip'], ':') !== false ? '['.$target['ip'].']' : $target['ip']));
		}

		$headers = array(
			'Content-Type: application/json',
			'Accept: application/json',
			'User-Agent: ConfigBox-Webhooks/1',
			'X-CBX-Event: '.$delivery->event,
			'X-CBX-Delivery: '.(int) $delivery->id,
			'X-CBX-Webhook: '.(int) $subscription->id,
			'X-CBX-Attempt: '.((int) $delivery->attempts + 1),
			'X-CBX-Signature: '.self::signature($secret, $timestamp, $body),
		);

		if (isset($subscription->payload_format) && in_array((string) $subscription->payload_format, array('acp', 'ucp'), true)) {
			$headers = ConfigboxAgentCommerceWebhooks::headers((string) $subscription->payload_format, $secret, $timestamp, $body, (string) $subscription->url, (int) $delivery->id);
		}

		foreach (self::parseHeaders((string) ConfigboxSecretStore::decrypt((string) $subscription->headers)) as $name => $value) {
			$headers[] = $name.': '.$value;
		}

		return self::post((string) $subscription->url, $body, $headers, (string) $subscription->verify_ssl !== '0');

	}

	/**
	 * One POST, no redirects followed.
	 *
	 * @param string      $url
	 * @param string      $body
	 * @param string[]    $headers
	 * @param bool        $verifySsl
	 * @param string|null $resolve "host:port:address" to connect to (CURLOPT_RESOLVE), or null
	 * @return array {status: int, body: string, error: string}
	 */
	protected static function post($url, $body, array $headers, $verifySsl, $resolve = null) {

		$handle = curl_init();
		$options = array(
			CURLOPT_URL            => (string) $url,
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => $body,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 3,
			CURLOPT_TIMEOUT        => self::TIMEOUT_SECONDS,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_SSL_VERIFYPEER => (bool) $verifySsl,
			CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
		);

		if ($resolve !== null) {
			$options[CURLOPT_RESOLVE] = array($resolve);
			$options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
		}

		curl_setopt_array($handle, $options);

		$responseBody = curl_exec($handle);
		$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		$error = ($responseBody === false) ? (string) curl_error($handle) : '';

		return array('status' => $status, 'body' => ($responseBody === false) ? '' : (string) $responseBody, 'error' => $error);

	}

	/**
	 * The receiver's answer as words: an HTML error page loses its style and script blocks and its
	 * tags, JSON stays as it is.
	 *
	 * @param string $body
	 * @return string
	 */
	protected static function excerpt($body) {
		$text = preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', ' ', (string) $body);
		return preg_replace('/\s+/', ' ', strip_tags((string) $text));
	}

	/**
	 * The signature header's value: t=<unix>,v1=<hmac-sha256 hex over "<t>.<body>">.
	 *
	 * @param string $secret
	 * @param int $timestamp
	 * @param string $body
	 * @return string
	 */
	public static function signature($secret, $timestamp, $body) {
		return 't='.(int) $timestamp.',v1='.hash_hmac('sha256', (int) $timestamp.'.'.$body, (string) $secret);
	}

	/**
	 * The subscription's extra headers, one `Name: value` per line.
	 *
	 * @param string $text
	 * @return array name => value
	 */
	public static function parseHeaders($text) {

		$headers = array();

		foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
			if (strpos($line, ':') === false) {
				continue;
			}
			list($name, $value) = explode(':', $line, 2);
			$name = trim($name);
			if ($name !== '' && preg_match('/^[A-Za-z0-9\-]+$/', $name)) {
				$headers[$name] = trim($value);
			}
		}

		return $headers;

	}

	/**
	 * A random secret for a new subscription.
	 *
	 * @return string
	 */
	public static function generateSecret() {
		return 'whsec_'.bin2hex(random_bytes(24));
	}

	// ---------------------------------------------------------------------------------------------
	// The queue
	// ---------------------------------------------------------------------------------------------

	/**
	 * Sends what is due: pending deliveries of queued subscriptions, and failed ones whose next
	 * attempt is now. The maintenance job's and the CLI's call.
	 *
	 * @param int $limit At most this many attempts in one pass
	 * Every call leaves a run record (ConfigboxScheduledJobsHelper), which is how the back office
	 * tells whether deliveries are on a schedule: the console command and a platform's own
	 * scheduler count, the maintenance job and a click do not.
	 *
	 * @param bool $force Every pending or failed delivery, due or not (the CLI's --now)
	 * @param string|null $trigger ConfigboxScheduledJobsHelper::TRIGGER_*; default: console on the command line, manual otherwise
	 * @return array {attempted: int, delivered: int, failed: int, dead: int}
	 */
	public static function deliverDue($limit = 100, $force = false, $trigger = null) {

		$startedAt = ConfigboxScheduledJobsHelper::recordStart(ConfigboxScheduledJobsHelper::JOB_WEBHOOKS_DELIVER, $trigger);

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getNormalizedTime('now', 'datetime');

		// Customer webhooks' deliveries held too long are dropped first, so a webhook switched on again
		// never sends them.
		ConfigboxCustomerWebhooks::expireHeld();

		$db->setPreparedQuery(
			"SELECT `delivery`.`id` FROM `#__configbox_webhook_deliveries` AS `delivery`
			INNER JOIN `#__configbox_webhooks` AS `webhook` ON `webhook`.`id` = `delivery`.`webhook_id`
			WHERE `webhook`.`is_active` = 1 AND `delivery`.`status` IN (:pending, :failed)"
			.($force ? "" : " AND `delivery`.`next_attempt_at` <= :now")
			." ORDER BY `delivery`.`id` ASC LIMIT ".max(1, (int) $limit),
			$force ? array('pending' => self::STATUS_PENDING, 'failed' => self::STATUS_FAILED) : array('pending' => self::STATUS_PENDING, 'failed' => self::STATUS_FAILED, 'now' => $now)
		);

		$report = array('attempted' => 0, 'delivered' => 0, 'failed' => 0, 'dead' => 0);

		foreach ($db->loadResultList() ?: array() as $deliveryId) {

			try {
				$delivery = self::attempt((int) $deliveryId);
			}
			catch (Throwable $e) {
				KLog::log('Webhooks: attempting delivery '.intval($deliveryId).' threw: '.$e->getMessage(), self::LOG_CHANNEL);
				continue;
			}

			$report['attempted']++;

			if ($delivery['status'] === self::STATUS_OK) {
				$report['delivered']++;
			}
			elseif ($delivery['status'] === self::STATUS_DEAD) {
				$report['dead']++;
			}
			else {
				$report['failed']++;
			}

		}

		// The documents back to purchasing systems ride on the same schedule (ConfigboxPunchoutDocuments).
		try {
			$report['punchoutDocuments'] = ConfigboxPunchoutDocuments::deliverDue($limit);
		}
		catch (Throwable $e) {
			KLog::log('PunchOut documents: the scheduled delivery failed: '.$e->getMessage(), self::LOG_CHANNEL);
		}

		ConfigboxScheduledJobsHelper::recordFinish(ConfigboxScheduledJobsHelper::JOB_WEBHOOKS_DELIVER, $trigger, $startedAt, 'done', $report);

		return $report;

	}

	/**
	 * Sends the test event to one subscription, whatever its mode or state - the admin's button.
	 *
	 * @param int $webhookId
	 * @return array The delivery row after the attempt
	 * @throws KenedoValidationException when the webhook does not exist
	 */
	public static function sendTest($webhookId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__configbox_webhooks` WHERE `id` = ".intval($webhookId));
		$subscription = $db->loadObject();

		if (!$subscription) {
			throw new KenedoValidationException(KText::sprintf('There is no webhook with ID %s.', intval($webhookId)));
		}

		$key = 'test-'.intval($webhookId).'-'.time();
		$payload = self::envelope(ConfigboxWebhookEvents::TEST, ConfigboxWebhookEvents::testData(), $key, $subscription);
		$delivery = self::createDelivery($subscription, ConfigboxWebhookEvents::TEST, $key, $payload);

		return self::attempt((int) $delivery['id'], true);

	}

	/**
	 * Retries one delivery by hand, whatever its schedule says.
	 *
	 * @param int $deliveryId
	 * @return array The delivery row after the attempt
	 * @throws KenedoValidationException
	 */
	public static function retry($deliveryId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `status` FROM `#__configbox_webhook_deliveries` WHERE `id` = ".intval($deliveryId));
		$status = $db->loadResult();

		if ($status === null) {
			throw new KenedoValidationException(KText::sprintf('There is no webhook delivery with ID %s.', intval($deliveryId)));
		}

		return self::attempt((int) $deliveryId, true);

	}

	/**
	 * The deliveries of a subscription, newest first.
	 *
	 * @param int $webhookId
	 * @param int $limit
	 * @return object[]
	 */
	public static function getDeliveries($webhookId, $limit = 50) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `webhook_id`, `event`, `event_key`, `status`, `attempts`, `next_attempt_at`, `last_attempt_at`, `response_status`, `response_excerpt`, `created_at`, `delivered_at` FROM `#__configbox_webhook_deliveries` WHERE `webhook_id` = ".intval($webhookId)." ORDER BY `id` DESC", 0, max(1, (int) $limit));
		return $db->loadObjectList() ?: array();
	}

	/**
	 * Deliveries older than this many days go, delivered or dead alike - the log is for looking at
	 * last week, not for keeping forever. The maintenance job's call.
	 *
	 * @param int $days
	 * @return int Rows removed
	 */
	public static function pruneDeliveries($days = 30) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("DELETE FROM `#__configbox_webhook_deliveries` WHERE `status` IN (:ok, :dead, :expired) AND `created_at` < :before", array('ok' => self::STATUS_OK, 'dead' => self::STATUS_DEAD, 'expired' => self::STATUS_EXPIRED, 'before' => KenedoTimeHelper::getNormalizedTime('-'.max(1, (int) $days).' days', 'datetime')));
		$db->query();
		return (int) $db->getAffectedRows();
	}

}
