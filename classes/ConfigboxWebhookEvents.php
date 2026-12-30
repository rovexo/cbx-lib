<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Api\Webhooks\ResourceChanges;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEventReference;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Api\Webhooks\WebhookPayloads;
use Rovexo\CbxCore\Api\Webhooks\WebhookResources;
use Rovexo\CbxCore\Cbx;

/**
 * The events a webhook can subscribe to, and how each becomes a payload. ONE table: the
 * subscription form's checkboxes, the property's validation, the API's vocabulary, the OpenAPI
 * `webhooks` section and the docs all read it, so an event added here is everywhere at once. The
 * keys are published identifiers - a receiver switches on them - so pick one once and keep it.
 *
 * Events are grouped by the RESOURCE they are about, and every payload carries that resource exactly
 * as its REST GET returns it (ConfigboxApiRepresentation for the commerce resources, the entity
 * record for catalog entities) - never a shape of its own. What the event knows beyond the resource
 * (the limit an order was above, the note of a decision) is `context`; what changed is `changes`.
 * See docs/technical/com_configbox_commerce_api.md §4.
 *
 * @see ConfigboxWebhookHelper::dispatch
 * @see ObserverWebhooks
 *
 * THE NAME FROM BEFORE THE NAMESPACES. Every method forwards to a service; new code asks for that.
 * Rovexo\CbxCore\Api\Webhooks:
 *   WebhookEvents          the catalogue: the events, their groups and resources (and a store's own)
 *   WebhookEventReference  where an event is documented
 *   WebhookEmitter         fires an event about a resource; order.created once per order
 *   WebhookResources       a resource as its GET returns it, without what no webhook carries
 *   ResourceChanges        the changes between two pictures of one resource
 *   WebhookPayloads        the data of the test event and of a classic checkout payment
 */
class ConfigboxWebhookEvents {

	const CBX_FACADE = true;

	const QUOTE_REQUESTED = WebhookEvents::QUOTE_REQUESTED;
	const QUOTE_PRICES_RELEASED = WebhookEvents::QUOTE_PRICES_RELEASED;
	const QUOTE_ACCEPTED = WebhookEvents::QUOTE_ACCEPTED;
	const QUOTE_APPROVAL_REQUESTED = WebhookEvents::QUOTE_APPROVAL_REQUESTED;
	const QUOTE_APPROVAL_DECIDED = WebhookEvents::QUOTE_APPROVAL_DECIDED;
	const QUOTE_STORE_APPROVAL_REQUESTED = WebhookEvents::QUOTE_STORE_APPROVAL_REQUESTED;
	const QUOTE_STORE_APPROVAL_DECIDED = WebhookEvents::QUOTE_STORE_APPROVAL_DECIDED;
	const QUOTE_UPDATED = WebhookEvents::QUOTE_UPDATED;
	const QUOTE_DECLINED = WebhookEvents::QUOTE_DECLINED;
	const QUOTE_RETURNED = WebhookEvents::QUOTE_RETURNED;
	// A sales partner's deal on its quote (Commerce2DealService) - its sales tracking, not the document's status
	const QUOTE_DEAL_STAGE_CHANGED = WebhookEvents::QUOTE_DEAL_STAGE_CHANGED;
	const QUOTE_DEAL_WON = WebhookEvents::QUOTE_DEAL_WON;
	const QUOTE_DEAL_LOST = WebhookEvents::QUOTE_DEAL_LOST;
	const QUOTE_DEAL_UPDATED = WebhookEvents::QUOTE_DEAL_UPDATED;

	const QUOTE_EXPIRED = WebhookEvents::QUOTE_EXPIRED;

	// Orders and payments
	const ORDER_CREATED = WebhookEvents::ORDER_CREATED;
	const ORDER_STATUS_CHANGED = WebhookEvents::ORDER_STATUS_CHANGED;
	const ORDER_PAID = WebhookEvents::ORDER_PAID;
	const PAYMENT_STATUS_CHANGED = WebhookEvents::PAYMENT_STATUS_CHANGED;

	// Companies and their people
	const COMPANY_CREATED = WebhookEvents::COMPANY_CREATED;
	const COMPANY_UPDATED = WebhookEvents::COMPANY_UPDATED;
	const COMPANY_STATUS_CHANGED = WebhookEvents::COMPANY_STATUS_CHANGED;
	const MEMBER_ADDED = WebhookEvents::MEMBER_ADDED;
	const MEMBER_CHANGED = WebhookEvents::MEMBER_CHANGED;
	const MEMBER_REMOVED = WebhookEvents::MEMBER_REMOVED;

	// Requests and invitations
	const ACCOUNT_REQUEST_CREATED = WebhookEvents::ACCOUNT_REQUEST_CREATED;
	const ACCOUNT_REQUEST_DECIDED = WebhookEvents::ACCOUNT_REQUEST_DECIDED;
	const AGENT_REQUEST_CREATED = WebhookEvents::AGENT_REQUEST_CREATED;
	const AGENT_REQUEST_DECIDED = WebhookEvents::AGENT_REQUEST_DECIDED;
	const INVITATION_SENT = WebhookEvents::INVITATION_SENT;
	const INVITATION_ACCEPTED = WebhookEvents::INVITATION_ACCEPTED;
	const INVITATION_WITHDRAWN = WebhookEvents::INVITATION_WITHDRAWN;

	// Territories
	const TERRITORY_ASSIGNED = WebhookEvents::TERRITORY_ASSIGNED;
	const TERRITORY_UNASSIGNED = WebhookEvents::TERRITORY_UNASSIGNED;

	// Catalog and materials
	const PRODUCT_SAVED = WebhookEvents::PRODUCT_SAVED;
	const PRODUCT_DELETED = WebhookEvents::PRODUCT_DELETED;
	const MATERIALS_IMPORT_FINISHED = WebhookEvents::MATERIALS_IMPORT_FINISHED;
	const MATERIALS_PUSHED = WebhookEvents::MATERIALS_PUSHED;

	// The classic checkout (the one in use while Commerce is off)
	const CHECKOUT_ORDER_STATUS_CHANGED = WebhookEvents::CHECKOUT_ORDER_STATUS_CHANGED;
	const CHECKOUT_ORDER_PAID = WebhookEvents::CHECKOUT_ORDER_PAID;
	const CHECKOUT_PAYMENT_STATE_CHANGED = WebhookEvents::CHECKOUT_PAYMENT_STATE_CHANGED;
	const CHECKOUT_CUSTOMER_REGISTERED = WebhookEvents::CHECKOUT_CUSTOMER_REGISTERED;

	// System accesses (ConfigboxMachineAccess) - purchasing and ERP systems
	const MACHINE_ACCESS_REQUESTED = WebhookEvents::MACHINE_ACCESS_REQUESTED;
	const MACHINE_ACCESS_DECIDED = WebhookEvents::MACHINE_ACCESS_DECIDED;
	const MACHINE_ACCESS_CREATED = WebhookEvents::MACHINE_ACCESS_CREATED;
	const MACHINE_ACCESS_SECRET_ROTATED = WebhookEvents::MACHINE_ACCESS_SECRET_ROTATED;
	const MACHINE_ACCESS_REVOKED = WebhookEvents::MACHINE_ACCESS_REVOKED;

	// Recommendations from the conversations with the AI assistant (ConfigboxRecommendationWorkflow)
	const RECOMMENDATION_CREATED = WebhookEvents::RECOMMENDATION_CREATED;
	const RECOMMENDATION_ASSIGNED = WebhookEvents::RECOMMENDATION_ASSIGNED;
	const RECOMMENDATION_STATUS_CHANGED = WebhookEvents::RECOMMENDATION_STATUS_CHANGED;

	const TEST = WebhookEvents::TEST;

	const REFERENCE_URL = WebhookEventReference::REFERENCE_URL;

	const GROUP_TITLES = WebhookEventReference::GROUP_TITLES;

	/**
	 * The keys of earlier releases and the key each became - migration 3.8.71 rewrites stored
	 * subscriptions with it, and a write naming an old key is told the new one.
	 *
	 * @return array<string, string[]> old key => new keys
	 */
	public static function getRenamedKeys() {
		return Cbx::get(WebhookEvents::class)->getRenamedKeys();
	}

	/**
	 * Every event: its group (the resource), label, when it fires and which resource it carries - the
	 * stock events, and those a store's customization adds through the observer event
	 * onConfigboxGetWebhookEvents(array &$events). An added event carries `origin` => 'customization';
	 * the store fires it with emit(). See docs/customization/com_configbox_events_and_observers.md.
	 *
	 * @return array<string, array{group: string, label: string, carries: string, resource: ?string, origin?: string}>
	 */
	public static function getEvents() {
		return Cbx::get(WebhookEvents::class)->getAll();
	}

	/**
	 * The events the component itself fires - what the generated webhook reference documents.
	 *
	 * @return array<string, array{group: string, label: string, carries: string, resource: ?string}>
	 */
	public static function getStockEvents() {
		return Cbx::get(WebhookEvents::class)->getStock();
	}

	/**
	 * @return string[] The event keys
	 */
	public static function getKeys() {
		return Cbx::get(WebhookEvents::class)->getKeys();
	}

	/**
	 * @param string $key
	 * @return bool
	 */
	public static function isKnown($key) {
		return Cbx::get(WebhookEvents::class)->isKnown((string) $key);
	}

	/**
	 * Where an event's data shape is described: its section in the webhook reference (the envelope, and the
	 * resource it carries linked from there). Without a key, or for one the reference has no page for: the
	 * reference's start, with the envelope, the headers and the signature.
	 *
	 * @param string $key An event key, '' for the reference itself
	 * @return string
	 */
	public static function getReferenceUrl($key = '') {
		return Cbx::get(WebhookEventReference::class)->getUrl((string) $key);
	}

	/**
	 * The resource type an event carries.
	 *
	 * @param string $key
	 * @return string|null
	 */
	public static function getResourceType($key) {
		return Cbx::get(WebhookEvents::class)->getResourceType((string) $key);
	}

	/**
	 * order.created for a Commerce order that has just come into being - the one way every path sends it, so each
	 * order is announced ONCE:
	 *  - Commerce2FreezeService::freeze()                   an order straight from the cart (checkout on account or
	 *                                                       by an offline method, cbx_shop_place_order, a buyer
	 *                                                       without a limit) - not one that waits for its payment
	 *  - Commerce2ConvertService::convert()                 a quote that became the order (accepted, approved,
	 *                                                       PunchOut, ACP/UCP, the host shop's order)
	 *  - Commerce2ConvertService::linkPaidCopy()            a quote paid online, once the money is in
	 *  - ConfigboxCommerce2Provisional::finishPromotion()   a cart paid online, once the money is in (and a paid
	 *                                                       quote copy whose quote became another order meanwhile)
	 * A provisional order (waiting for its online payment) is invisible and not an order yet: it is announced when
	 * it is promoted, just before its order.paid. Every path makes its order once (the freeze claims the cart, the
	 * conversion the quote, the promotion the paid flag); the guard here keeps a second path in the same request -
	 * finishPromotion() after linkPaidCopy() - from announcing it twice.
	 *
	 * @param int      $orderId
	 * @param int|null $quoteId The quote the order was made from; null for an order from the cart
	 * @return array[] The deliveries made
	 */
	public static function orderCreated($orderId, $quoteId = null) {
		return Cbx::get(WebhookEmitter::class)->orderCreated((int) $orderId, $quoteId ? (int) $quoteId : null);
	}

	/**
	 * Fires an event about a resource: builds the resource exactly as its GET returns it and hands
	 * the payload to the dispatcher. Never throws, and builds nothing when no webhook listens.
	 *
	 * @param string     $event   An event key of this class
	 * @param int        $id      The resource's id
	 * @param array      $changes field => [from, to] - field names as in the resource
	 * @param array      $context What the event knows beyond the resource
	 * @param string     $keyPart What makes this occurrence unique (default: the time) - the
	 *                            idempotency key is "<event>:<id>:<keyPart>"
	 * @param array|null $before  For a removal: the resource as it was (the resource itself is null)
	 * @param array      $settled Resource fields whose write is under way in the same event (the
	 *                            classic order status: observers run in no fixed order) - the
	 *                            resource then reads as its GET will once the event has run
	 * @return array[] The deliveries made
	 */
	public static function emit($event, $id, array $changes = array(), array $context = array(), $keyPart = '', $before = null, array $settled = array()) {
		return Cbx::get(WebhookEmitter::class)->emit((string) $event, (int) $id, $changes, $context, (string) $keyPart, $before, $settled);
	}

	/**
	 * A resource as its GET returns it: a commerce resource's representation, or an entity's record.
	 *
	 * @param string $type
	 * @param int    $id
	 * @return array|null
	 */
	public static function getResource($type, $id) {
		return Cbx::get(WebhookResources::class)->get(($type === null) ? null : (string) $type, (int) $id);
	}

	/**
	 * The fields of a resource's GET that no webhook carries: the store's internal note on a quote goes to no
	 * subscriber, whoever they are.
	 *
	 * @param string $type
	 * @return string[]
	 */
	public static function getWithheldFields($type) {
		return Cbx::get(WebhookResources::class)->getWithheldFields(($type === null) ? null : (string) $type);
	}

	/**
	 * The changes between two representations of one resource, for `changes`.
	 *
	 * @param array|null $before
	 * @param array|null $after
	 * @param string[]   $ignore Keys that change with every write (updatedAt)
	 * @return array field => [from, to]
	 */
	public static function diff($before, $after, array $ignore = array('updatedAt')) {
		return Cbx::get(ResourceChanges::class)->diff($before, $after, $ignore);
	}

	/**
	 * @return array
	 */
	public static function testData() {
		return Cbx::get(WebhookPayloads::class)->getTestData();
	}

	/**
	 * A classic checkout payment, for checkout_payment.* and checkout_order.paid.
	 *
	 * @param object $payment A #__cbx_classic_payments row
	 * @return array
	 */
	public static function checkoutPaymentData($payment) {
		return Cbx::get(WebhookPayloads::class)->getCheckoutPayment($payment);
	}

}
