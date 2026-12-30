<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Api\Webhooks\WebhookAttempts;
use Rovexo\CbxCore\Api\Webhooks\WebhookDeliveries;
use Rovexo\CbxCore\Api\Webhooks\WebhookDispatcher;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Api\Webhooks\WebhookLicence;
use Rovexo\CbxCore\Api\Webhooks\WebhookQueue;
use Rovexo\CbxCore\Api\Webhooks\WebhookRequests;
use Rovexo\CbxCore\Api\Webhooks\WebhookSignatures;
use Rovexo\CbxCore\Api\Webhooks\WebhookSubscriptions;
use Rovexo\CbxCore\Api\Webhooks\WebhookTestEvents;
use Rovexo\CbxCore\Api\Webhooks\WebhookTransport;
use Rovexo\CbxCore\Cbx;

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
 *
 * THE NAME FROM BEFORE THE NAMESPACES. Every method forwards to a service; new code asks for that.
 * Rovexo\CbxCore\Api\Webhooks:
 *   WebhookDispatcher      an event happened: one delivery per webhook that wants it
 *   WebhookSubscriptions   which webhooks listen to an event
 *   WebhookLicence         which add-on an event needs
 *   WebhookEnvelopes       what a delivery carries
 *   WebhookDeliveries      the delivery records: made, read, counted, pruned
 *   WebhookAttempts        one attempt of a delivery and what it leaves; the retry by hand
 *   WebhookRequests        the request of an attempt: its headers, its signature
 *   WebhookSignatures      the signature, and a new secret
 *   WebhookTransport       THE ONLY PLACE THAT SENDS (a test or a comparison puts its own in its place)
 *   WebhookDeliverySwitch  delivery off for a run (`$deliveryDisabled` below switches it off as well)
 *   WebhookQueue           the scheduled pass over what is due
 *   WebhookTestEvents      the test event of the back office
 *   WebhookClock           now, for all of them
 */
class ConfigboxWebhookHelper {

	const CBX_FACADE = true;

	const LOG_CHANNEL = WebhookEvents::LOG_CHANNEL;

	const STATUS_PENDING = WebhookDeliveries::STATUS_PENDING;
	const STATUS_OK = WebhookDeliveries::STATUS_OK;
	const STATUS_FAILED = WebhookDeliveries::STATUS_FAILED;
	const STATUS_DEAD = WebhookDeliveries::STATUS_DEAD;
	/** A customer webhook's delivery held longer than ConfigboxCustomerWebhooks::getHoldDays() - not sent. */
	const STATUS_EXPIRED = WebhookDeliveries::STATUS_EXPIRED;

	const MODE_IMMEDIATE = WebhookSubscriptions::MODE_IMMEDIATE;
	const MODE_QUEUED = WebhookSubscriptions::MODE_QUEUED;

	/** Consecutive failures after which a subscription pauses itself. */
	const PAUSE_AFTER_FAILURES = WebhookAttempts::PAUSE_AFTER_FAILURES;

	/** Seconds until the next attempt, by the number of attempts made; past the end a delivery is dead. */
	const RETRY_SCHEDULE = WebhookAttempts::RETRY_SCHEDULE;

	/** Seconds a receiver may take before the delivery counts as failed. Short: a checkout waits for it. */
	const TIMEOUT_SECONDS = WebhookTransport::TIMEOUT_SECONDS;

	/** Seconds a signature's timestamp may be off before a receiver should refuse it. */
	const SIGNATURE_TOLERANCE = WebhookSignatures::TOLERANCE;

	/**
	 * Events that need a second add-on on top of `ai` (spec §5): territories are the sales partner
	 * portal, materials the bill of materials. `quote.deal_*` needs `ai` only (the pipeline is base).
	 */
	const EVENT_PREFIX_ADDONS = WebhookLicence::EVENT_PREFIX_ADDONS;

	/**
	 * @var bool Set while the suite is running, so a dispatch in a test never goes to a real URL by accident - see
	 *           testautomation. The services read it (WebhookDeliverySwitch): while it is TRUE nothing is attempted.
	 */
	public static $deliveryDisabled = false;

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
		return Cbx::get(WebhookDispatcher::class)->dispatch((string) $event, $data, (string) $key, $onlyWebhookId ? (int) $onlyWebhookId : null);
	}

	/**
	 * Whether any active webhook wants the event - so a payload is not even built otherwise.
	 * Memoised per request; the table missing (an install mid-migration) reads as nobody.
	 *
	 * @param string $event
	 * @return bool
	 */
	public static function anyoneListens($event) {
		return Cbx::get(WebhookSubscriptions::class)->anyoneListens((string) $event);
	}

	/**
	 * Whether the licence lets the event be sent: `ai`, and the add-on its prefix needs.
	 *
	 * @param string $event
	 * @return bool
	 */
	public static function isEventLicensed($event) {
		return Cbx::get(WebhookLicence::class)->isEventLicensed((string) $event);
	}

	/**
	 * @param string $event
	 * @return string The add-on the event needs besides `ai`, or ''
	 */
	public static function getEventAddon($event) {
		return Cbx::get(WebhookLicence::class)->getEventAddon((string) $event);
	}

	/**
	 * Deliveries still waiting to go out (pending or failed and retried) - what the delivery pass has
	 * to do after `ai` ended.
	 *
	 * @return int
	 */
	public static function countQueuedDeliveries() {
		return Cbx::get(WebhookDeliveries::class)->countQueued();
	}

	/**
	 * One attempt at one delivery: signs, sends, records the answer, schedules the next attempt or
	 * marks it delivered or dead, and keeps the subscription's failure count.
	 *
	 * @param int $deliveryId
	 * @param bool $byHand A retry someone asked for: counts, but never pauses the subscription
	 * @return array The delivery row after the attempt
	 */
	public static function attempt($deliveryId, $byHand = false) {
		return Cbx::get(WebhookAttempts::class)->attempt((int) $deliveryId, (bool) $byHand);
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
		return Cbx::get(WebhookSignatures::class)->sign((string) $secret, (int) $timestamp, (string) $body);
	}

	/**
	 * The subscription's extra headers, one `Name: value` per line.
	 *
	 * @param string $text
	 * @return array name => value
	 */
	public static function parseHeaders($text) {
		return Cbx::get(WebhookRequests::class)->parseHeaders((string) $text);
	}

	/**
	 * A random secret for a new subscription.
	 *
	 * @return string
	 */
	public static function generateSecret() {
		return Cbx::get(WebhookSignatures::class)->generateSecret();
	}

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
		return Cbx::get(WebhookQueue::class)->deliverDue((int) $limit, (bool) $force, ($trigger === null) ? null : (string) $trigger);
	}

	/**
	 * Sends the test event to one subscription, whatever its mode or state - the admin's button.
	 *
	 * @param int $webhookId
	 * @return array The delivery row after the attempt
	 * @throws KenedoValidationException when the webhook does not exist
	 */
	public static function sendTest($webhookId) {
		return Cbx::get(WebhookTestEvents::class)->send((int) $webhookId);
	}

	/**
	 * Retries one delivery by hand, whatever its schedule says.
	 *
	 * @param int $deliveryId
	 * @return array The delivery row after the attempt
	 * @throws KenedoValidationException
	 */
	public static function retry($deliveryId) {
		return Cbx::get(WebhookAttempts::class)->retry((int) $deliveryId);
	}

	/**
	 * The deliveries of a subscription, newest first.
	 *
	 * @param int $webhookId
	 * @param int $limit
	 * @return object[]
	 */
	public static function getDeliveries($webhookId, $limit = 50) {
		return Cbx::get(WebhookDeliveries::class)->getOf((int) $webhookId, (int) $limit);
	}

	/**
	 * Deliveries older than this many days go, delivered or dead alike - the log is for looking at
	 * last week, not for keeping forever. The maintenance job's call.
	 *
	 * @param int $days
	 * @return int Rows removed
	 */
	public static function pruneDeliveries($days = 30) {
		return Cbx::get(WebhookDeliveries::class)->prune((int) $days);
	}

}
