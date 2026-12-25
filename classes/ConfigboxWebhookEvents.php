<?php
defined('CB_VALID_ENTRY') or die();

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
 */
class ConfigboxWebhookEvents {

	// Quotes
	const QUOTE_REQUESTED = 'quote.requested';
	const QUOTE_PRICES_RELEASED = 'quote.prices_released';
	const QUOTE_ACCEPTED = 'quote.accepted';
	const QUOTE_APPROVAL_REQUESTED = 'quote.approval_requested';
	const QUOTE_APPROVAL_DECIDED = 'quote.approval_decided';
	const QUOTE_STORE_APPROVAL_REQUESTED = 'quote.store_approval_requested';
	const QUOTE_STORE_APPROVAL_DECIDED = 'quote.store_approval_decided';
	const QUOTE_UPDATED = 'quote.updated';
	const QUOTE_DECLINED = 'quote.declined';
	const QUOTE_RETURNED = 'quote.returned';
	// A sales partner's deal on its quote (Commerce2DealService) - its sales tracking, not the document's status
	const QUOTE_DEAL_STAGE_CHANGED = 'quote.deal_stage_changed';
	const QUOTE_DEAL_WON = 'quote.deal_won';
	const QUOTE_DEAL_LOST = 'quote.deal_lost';
	const QUOTE_DEAL_UPDATED = 'quote.deal_updated';

	const QUOTE_EXPIRED = 'quote.expired';

	// Orders and payments
	const ORDER_CREATED = 'order.created';
	const ORDER_STATUS_CHANGED = 'order.status_changed';
	const ORDER_PAID = 'order.paid';
	const PAYMENT_STATUS_CHANGED = 'payment.status_changed';

	// Companies and their people
	const COMPANY_CREATED = 'company.created';
	const COMPANY_UPDATED = 'company.updated';
	const COMPANY_STATUS_CHANGED = 'company.status_changed';
	const MEMBER_ADDED = 'member.added';
	const MEMBER_CHANGED = 'member.changed';
	const MEMBER_REMOVED = 'member.removed';

	// Requests and invitations
	const ACCOUNT_REQUEST_CREATED = 'account_request.created';
	const ACCOUNT_REQUEST_DECIDED = 'account_request.decided';
	const AGENT_REQUEST_CREATED = 'agent_request.created';
	const AGENT_REQUEST_DECIDED = 'agent_request.decided';
	const INVITATION_SENT = 'invitation.sent';
	const INVITATION_ACCEPTED = 'invitation.accepted';
	const INVITATION_WITHDRAWN = 'invitation.withdrawn';

	// Territories
	const TERRITORY_ASSIGNED = 'territory.assigned';
	const TERRITORY_UNASSIGNED = 'territory.unassigned';

	// Catalog and materials
	const PRODUCT_SAVED = 'product.saved';
	const PRODUCT_DELETED = 'product.deleted';
	const MATERIALS_IMPORT_FINISHED = 'materials.import_finished';
	const MATERIALS_PUSHED = 'materials.pushed';

	// The classic checkout (the one in use while Commerce is off)
	const CHECKOUT_ORDER_STATUS_CHANGED = 'checkout_order.status_changed';
	const CHECKOUT_ORDER_PAID = 'checkout_order.paid';
	const CHECKOUT_PAYMENT_STATE_CHANGED = 'checkout_payment.state_changed';
	const CHECKOUT_CUSTOMER_REGISTERED = 'checkout_customer.registered';

	// System accesses (ConfigboxMachineAccess) - purchasing and ERP systems
	const MACHINE_ACCESS_REQUESTED = 'machine_access.requested';
	const MACHINE_ACCESS_DECIDED = 'machine_access.decided';
	const MACHINE_ACCESS_CREATED = 'machine_access.created';
	const MACHINE_ACCESS_SECRET_ROTATED = 'machine_access.secret_rotated';
	const MACHINE_ACCESS_REVOKED = 'machine_access.revoked';

	// Recommendations from the conversations with the AI assistant (ConfigboxRecommendationWorkflow)
	const RECOMMENDATION_CREATED = 'recommendation.created';
	const RECOMMENDATION_ASSIGNED = 'recommendation.assigned';
	const RECOMMENDATION_STATUS_CHANGED = 'recommendation.status_changed';

	const TEST = 'webhook.test';

	/**
	 * The keys of earlier releases and the key each became - migration 3.8.71 rewrites stored
	 * subscriptions with it, and a write naming an old key is told the new one.
	 *
	 * @return array<string, string[]> old key => new keys
	 */
	public static function getRenamedKeys() {
		return array(
			'order.status_changed'           => array(self::CHECKOUT_ORDER_STATUS_CHANGED),
			'order.paid'                     => array(self::CHECKOUT_ORDER_PAID),
			'payment.state_changed'          => array(self::CHECKOUT_PAYMENT_STATE_CHANGED),
			'customer.registered'            => array(self::CHECKOUT_CUSTOMER_REGISTERED),
			'quote.released'                 => array(self::QUOTE_PRICES_RELEASED),
			'partner.applied'                => array(self::ACCOUNT_REQUEST_CREATED),
			'partner.decided'                => array(self::ACCOUNT_REQUEST_DECIDED, self::COMPANY_STATUS_CHANGED),
			'customer.applied'               => array(self::ACCOUNT_REQUEST_CREATED),
			'customer.decided'               => array(self::ACCOUNT_REQUEST_DECIDED),
			'agent_access.requested'         => array(self::AGENT_REQUEST_CREATED),
			'agent_access.decided'           => array(self::AGENT_REQUEST_DECIDED),
			'agent_order.approval_requested' => array(self::QUOTE_STORE_APPROVAL_REQUESTED),
			'agent_order.approval_decided'   => array(self::QUOTE_STORE_APPROVAL_DECIDED),
		);
	}

	/** While the observers of onConfigboxGetWebhookEvents run: an observer asking for the events gets the stock ones. */
	protected static $collecting = false;

	/**
	 * Every event: its group (the resource), label, when it fires and which resource it carries - the
	 * stock events, and those a store's customization adds through the observer event
	 * onConfigboxGetWebhookEvents(array &$events). An added event carries `origin` => 'customization';
	 * the store fires it with emit(). See docs/customization/com_configbox_events_and_observers.md.
	 *
	 * @return array<string, array{group: string, label: string, carries: string, resource: ?string, origin?: string}>
	 */
	public static function getEvents() {

		$events = self::getStockEvents();

		if (self::$collecting) {
			return $events;
		}

		self::$collecting = true;

		try {
			$added = array();
			KenedoObserver::triggerEvent('onConfigboxGetWebhookEvents', array(&$added));
			foreach ($added as $key => $event) {
				// A stock key stays as it is; an added one needs a group, a label and a resource type (or null).
				if (isset($events[$key]) || !is_string($key) || !is_array($event) || empty($event['group']) || empty($event['label']) || !array_key_exists('resource', $event)) {
					continue;
				}
				$events[$key] = array(
					'group' => (string) $event['group'],
					'resource' => ($event['resource'] !== null) ? (string) $event['resource'] : null,
					'label' => (string) $event['label'],
					'carries' => isset($event['carries']) ? (string) $event['carries'] : '',
					'origin' => 'customization',
				);
			}
		}
		catch (Throwable $e) {
			KLog::log('Webhooks: onConfigboxGetWebhookEvents failed: '.$e->getMessage(), ConfigboxWebhookHelper::LOG_CHANNEL);
		}
		finally {
			self::$collecting = false;
		}

		return $events;
	}

	/**
	 * The events the component itself fires - what the generated webhook reference documents.
	 *
	 * @return array<string, array{group: string, label: string, carries: string, resource: ?string}>
	 */
	public static function getStockEvents() {

		$quotes = KText::_('WEBHOOK_GROUP_QUOTES', 'Quotes');
		$orders = KText::_('WEBHOOK_GROUP_ORDERS', 'Orders and payments');
		$companies = KText::_('WEBHOOK_GROUP_COMPANIES', 'Companies and their people');
		$requests = KText::_('WEBHOOK_GROUP_REQUESTS', 'Requests and invitations');
		$territories = KText::_('WEBHOOK_GROUP_TERRITORIES', 'Territories');
		$catalog = KText::_('WEBHOOK_GROUP_CATALOG', 'Catalog');
		$materials = KText::_('WEBHOOK_GROUP_MATERIALS', 'Materials');
		$checkout = KText::_('WEBHOOK_GROUP_CHECKOUT', 'Classic checkout');
		$systems = KText::_('WEBHOOK_GROUP_SYSTEM_ACCESSES', 'Purchasing and ERP systems');
		$recommendations = KText::_('WEBHOOK_GROUP_RECOMMENDATIONS', 'Recommendations');

		return array(

			self::QUOTE_REQUESTED => array('group' => $quotes, 'resource' => 'quote',
				'label' => KText::_('WEBHOOK_EVT_QUOTE_REQUESTED', 'A quote was raised'),
				'carries' => KText::_('WEBHOOK_EVT_QUOTE_REQUESTED_WHEN', 'In the shop, by a sales partner or by an AI agent. Its pricing mode says whether the prices wait for the store.')),
			self::QUOTE_PRICES_RELEASED => array('group' => $quotes, 'resource' => 'quote',
				'label' => KText::_('WEBHOOK_EVT_QUOTE_PRICES_RELEASED', 'The prices of a quote were released'),
				'carries' => KText::_('WEBHOOK_EVT_QUOTE_PRICES_RELEASED_WHEN', 'Somebody at the store released the prices of a quote that was priced on request.')),
			self::QUOTE_ACCEPTED => array('group' => $quotes, 'resource' => 'quote',
				'label' => KText::_('WEBHOOK_EVT_QUOTE_ACCEPTED', 'A quote was accepted'),
				'carries' => KText::_('WEBHOOK_EVT_QUOTE_ACCEPTED_WHEN', 'The quote became an order; the order\'s id is in it.')),
			self::QUOTE_APPROVAL_REQUESTED => array('group' => $quotes, 'resource' => 'quote',
				'label' => KText::_('WEBHOOK_EVT_QUOTE_APPROVAL_REQUESTED', 'An order waits for a colleague\'s approval'),
				'carries' => KText::_('WEBHOOK_EVT_QUOTE_APPROVAL_REQUESTED_WHEN', 'A buyer ordered above their limit; the order waits as a quote until an approver of the company decides.')),
			self::QUOTE_APPROVAL_DECIDED => array('group' => $quotes, 'resource' => 'quote',
				'label' => KText::_('WEBHOOK_EVT_QUOTE_APPROVAL_DECIDED', 'A colleague approved or declined an order'),
				'carries' => KText::_('WEBHOOK_EVT_QUOTE_APPROVAL_DECIDED_WHEN', 'Approved, the quote became an order - or, where the customer pays first, it goes to its checkout and orderId is empty.')),
			self::QUOTE_STORE_APPROVAL_REQUESTED => array('group' => $quotes, 'resource' => 'quote',
				'label' => KText::_('WEBHOOK_EVT_QUOTE_STORE_APPROVAL_REQUESTED', 'An AI agent\'s order waits for the store'),
				'carries' => KText::_('WEBHOOK_EVT_QUOTE_STORE_APPROVAL_REQUESTED_WHEN', 'The store holds what AI agents order until somebody approves it.')),
			self::QUOTE_STORE_APPROVAL_DECIDED => array('group' => $quotes, 'resource' => 'quote',
				'label' => KText::_('WEBHOOK_EVT_QUOTE_STORE_APPROVAL_DECIDED', 'The store approved or declined an AI agent\'s order'),
				'carries' => KText::_('WEBHOOK_EVT_QUOTE_STORE_APPROVAL_DECIDED_WHEN', 'Approved, the quote became an order - or, where the customer pays first, it goes to its checkout and orderId is empty.')),
			self::QUOTE_DECLINED => array('group' => $quotes, 'resource' => 'quote',
				'label' => KText::_('WEBHOOK_EVT_QUOTE_DECLINED', 'The store declined a quote request'),
				'carries' => KText::_('WEBHOOK_EVT_QUOTE_DECLINED_WHEN', 'A quote that waited for prices was declined for good; the store\'s message to the customer is with it.')),
			self::QUOTE_RETURNED => array('group' => $quotes, 'resource' => 'quote',
				'label' => KText::_('WEBHOOK_EVT_QUOTE_RETURNED', 'The store returned a quote request for changes'),
				'carries' => KText::_('WEBHOOK_EVT_QUOTE_RETURNED_WHEN', 'The customer may amend the quote and ask for prices again; the store\'s message to the customer is with it.')),
			self::QUOTE_EXPIRED => array('group' => $quotes, 'resource' => 'quote',
				'label' => KText::_('WEBHOOK_EVT_QUOTE_EXPIRED', 'A quote expired'),
				'carries' => KText::_('WEBHOOK_EVT_QUOTE_EXPIRED_WHEN', 'Its validity ran out before it was accepted; its status is expired now.')),
			self::QUOTE_UPDATED => array('group' => $quotes, 'resource' => 'quote',
				'label' => KText::_('WEBHOOK_EVT_QUOTE_UPDATED', 'A quote\'s reference, cost centre, note or prices changed'),
				'carries' => KText::_('WEBHOOK_EVT_QUOTE_UPDATED_WHEN', 'What changed is listed with the quote.')),
			self::QUOTE_DEAL_STAGE_CHANGED => array('group' => $quotes, 'resource' => 'quote',
				'label' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_STAGE_CHANGED', 'A sales partner moved its deal to another stage'),
				'carries' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_STAGE_CHANGED_WHEN', 'The quote with its deal; the stage before and after are listed with it.')),
			self::QUOTE_DEAL_WON => array('group' => $quotes, 'resource' => 'quote',
				'label' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_WON', 'A sales partner won its deal'),
				'carries' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_WON_WHEN', 'The partner marked it won, or the quote became an order.')),
			self::QUOTE_DEAL_LOST => array('group' => $quotes, 'resource' => 'quote',
				'label' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_LOST', 'A sales partner lost its deal'),
				'carries' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_LOST_WHEN', 'With the reason the partner gave.')),
			self::QUOTE_DEAL_UPDATED => array('group' => $quotes, 'resource' => 'quote',
				'label' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_UPDATED', 'A sales partner changed its deal otherwise'),
				'carries' => KText::_('WEBHOOK_EVT_QUOTE_DEAL_UPDATED_WHEN', 'The expected close date or the probability changed, or the deal was reopened - what changed is listed with it.')),

			self::ORDER_CREATED => array('group' => $orders, 'resource' => 'order',
				'label' => KText::_('WEBHOOK_EVT_ORDER_CREATED', 'An order was placed'),
				'carries' => KText::_('WEBHOOK_EVT_ORDER_CREATED_WHEN', 'From the checkout (paid online: once the payment is in) or from an accepted or approved quote, in the shop or by an AI agent. With the materials included, the frozen materials list rides along where the order has one.')),
			self::ORDER_STATUS_CHANGED => array('group' => $orders, 'resource' => 'order',
				'label' => KText::_('WEBHOOK_EVT_ORDER_STATUS_CHANGED', 'An order changed status'),
				'carries' => KText::_('WEBHOOK_EVT_ORDER_STATUS_CHANGED_WHEN', 'Confirmed, shipped, completed or cancelled - the status before and after.')),
			self::ORDER_PAID => array('group' => $orders, 'resource' => 'order',
				'label' => KText::_('WEBHOOK_EVT_ORDER_PAID', 'An order was paid'),
				'carries' => KText::_('WEBHOOK_EVT_ORDER_PAID_WHEN', 'The payment provider reported it, or somebody marked it paid.')),
			self::PAYMENT_STATUS_CHANGED => array('group' => $orders, 'resource' => 'payment',
				'label' => KText::_('WEBHOOK_EVT_PAYMENT_STATUS_CHANGED', 'A payment changed status'),
				'carries' => KText::_('WEBHOOK_EVT_PAYMENT_STATUS_CHANGED_WHEN', 'A payment attempt started, was paid, failed or was cancelled.')),

			self::COMPANY_CREATED => array('group' => $companies, 'resource' => 'company',
				'label' => KText::_('WEBHOOK_EVT_COMPANY_CREATED', 'A company was added'),
				'carries' => KText::_('WEBHOOK_EVT_COMPANY_CREATED_WHEN', 'A sales partner or a company that buys for itself - from an approved request, in the back office or through the API.')),
			self::COMPANY_UPDATED => array('group' => $companies, 'resource' => 'company',
				'label' => KText::_('WEBHOOK_EVT_COMPANY_UPDATED', 'A company\'s details changed'),
				'carries' => KText::_('WEBHOOK_EVT_COMPANY_UPDATED_WHEN', 'What changed is listed with the company.')),
			self::COMPANY_STATUS_CHANGED => array('group' => $companies, 'resource' => 'company',
				'label' => KText::_('WEBHOOK_EVT_COMPANY_STATUS_CHANGED', 'A company was suspended or made active again'),
				'carries' => KText::_('WEBHOOK_EVT_COMPANY_STATUS_CHANGED_WHEN', 'With the store\'s message to the company.')),
			self::MEMBER_ADDED => array('group' => $companies, 'resource' => 'member',
				'label' => KText::_('WEBHOOK_EVT_MEMBER_ADDED', 'Somebody was added to a company'),
				'carries' => KText::_('WEBHOOK_EVT_MEMBER_ADDED_WHEN', 'With their role and what they may order alone.')),
			self::MEMBER_CHANGED => array('group' => $companies, 'resource' => 'member',
				'label' => KText::_('WEBHOOK_EVT_MEMBER_CHANGED', 'A person\'s role or limits in a company changed'),
				'carries' => KText::_('WEBHOOK_EVT_MEMBER_CHANGED_WHEN', 'What changed is listed with the membership.')),
			self::MEMBER_REMOVED => array('group' => $companies, 'resource' => 'member',
				'label' => KText::_('WEBHOOK_EVT_MEMBER_REMOVED', 'Somebody was taken out of a company'),
				'carries' => KText::_('WEBHOOK_EVT_MEMBER_REMOVED_WHEN', 'The membership as it was.')),

			self::ACCOUNT_REQUEST_CREATED => array('group' => $requests, 'resource' => 'account-request',
				'label' => KText::_('WEBHOOK_EVT_ACCOUNT_REQUEST_CREATED', 'Somebody asked for a sales partner or company account'),
				'carries' => KText::_('WEBHOOK_EVT_ACCOUNT_REQUEST_CREATED_WHEN', 'The person and what they say about their company, waiting for a decision.')),
			self::ACCOUNT_REQUEST_DECIDED => array('group' => $requests, 'resource' => 'account-request',
				'label' => KText::_('WEBHOOK_EVT_ACCOUNT_REQUEST_DECIDED', 'A request for an account was approved or declined'),
				'carries' => KText::_('WEBHOOK_EVT_ACCOUNT_REQUEST_DECIDED_WHEN', 'Approved, it names the company the person belongs to now.')),
			self::AGENT_REQUEST_CREATED => array('group' => $requests, 'resource' => 'agent-request',
				'label' => KText::_('WEBHOOK_EVT_AGENT_REQUEST_CREATED', 'A customer asked to use an AI agent'),
				'carries' => KText::_('WEBHOOK_EVT_AGENT_REQUEST_CREATED_WHEN', 'Who asks, which software, what for - waiting for a decision.')),
			self::AGENT_REQUEST_DECIDED => array('group' => $requests, 'resource' => 'agent-request',
				'label' => KText::_('WEBHOOK_EVT_AGENT_REQUEST_DECIDED', 'A request to use an AI agent was approved or declined'),
				'carries' => KText::_('WEBHOOK_EVT_AGENT_REQUEST_DECIDED_WHEN', 'With the store\'s message to the customer.')),
			self::INVITATION_SENT => array('group' => $requests, 'resource' => 'invitation',
				'label' => KText::_('WEBHOOK_EVT_INVITATION_SENT', 'Somebody was invited to an account'),
				'carries' => KText::_('WEBHOOK_EVT_INVITATION_SENT_WHEN', 'Also when an invitation is sent again. Never the link itself.')),
			self::INVITATION_ACCEPTED => array('group' => $requests, 'resource' => 'invitation',
				'label' => KText::_('WEBHOOK_EVT_INVITATION_ACCEPTED', 'An invitation was accepted'),
				'carries' => KText::_('WEBHOOK_EVT_INVITATION_ACCEPTED_WHEN', 'Also when somebody who had an account already was added to a company right away.')),
			self::INVITATION_WITHDRAWN => array('group' => $requests, 'resource' => 'invitation',
				'label' => KText::_('WEBHOOK_EVT_INVITATION_WITHDRAWN', 'An invitation was withdrawn'),
				'carries' => KText::_('WEBHOOK_EVT_INVITATION_WITHDRAWN_WHEN', 'Its link stopped working.')),

			self::TERRITORY_ASSIGNED => array('group' => $territories, 'resource' => 'territory',
				'label' => KText::_('WEBHOOK_EVT_TERRITORY_ASSIGNED', 'A sales partner got a territory'),
				'carries' => KText::_('WEBHOOK_EVT_TERRITORY_ASSIGNED_WHEN', 'A country, or a region of it.')),
			self::TERRITORY_UNASSIGNED => array('group' => $territories, 'resource' => 'territory',
				'label' => KText::_('WEBHOOK_EVT_TERRITORY_UNASSIGNED', 'A territory was taken from a sales partner'),
				'carries' => KText::_('WEBHOOK_EVT_TERRITORY_UNASSIGNED_WHEN', 'The territory as it was.')),

			self::PRODUCT_SAVED => array('group' => $catalog, 'resource' => 'product',
				'label' => KText::_('WEBHOOK_EVT_PRODUCT_SAVED', 'A product was saved'),
				'carries' => KText::_('WEBHOOK_EVT_PRODUCT_SAVED_WHEN', 'The product record as the API reads it.')),
			self::PRODUCT_DELETED => array('group' => $catalog, 'resource' => 'product',
				'label' => KText::_('WEBHOOK_EVT_PRODUCT_DELETED', 'A product was deleted'),
				'carries' => KText::_('WEBHOOK_EVT_PRODUCT_DELETED_WHEN', 'The id of the product that is gone.')),

			self::MATERIALS_IMPORT_FINISHED => array('group' => $materials, 'resource' => 'part-source',
				'label' => KText::_('WEBHOOK_EVT_MATERIALS_IMPORT_FINISHED', 'A parts import finished'),
				'carries' => KText::_('WEBHOOK_EVT_MATERIALS_IMPORT_FINISHED_WHEN', 'The part source, and the run - ok or failed, with the counts.')),
			self::MATERIALS_PUSHED => array('group' => $materials, 'resource' => 'checkout-order',
				'label' => KText::_('WEBHOOK_EVT_MATERIALS_PUSHED', 'An order was handed to the ERP'),
				'carries' => KText::_('WEBHOOK_EVT_MATERIALS_PUSHED_WHEN', 'The order, the part source it went to, and whether the ERP took it.')),

			self::CHECKOUT_ORDER_STATUS_CHANGED => array('group' => $checkout, 'resource' => 'checkout-order',
				'label' => KText::_('WEBHOOK_EVT_CHECKOUT_ORDER_STATUS_CHANGED', 'A classic checkout order changed status'),
				'carries' => KText::_('WEBHOOK_EVT_CHECKOUT_ORDER_STATUS_CHANGED_WHEN', 'At checkout and on every status change after. With the materials included, the frozen materials list rides along.')),
			self::CHECKOUT_ORDER_PAID => array('group' => $checkout, 'resource' => 'checkout-order',
				'label' => KText::_('WEBHOOK_EVT_CHECKOUT_ORDER_PAID', 'A classic checkout order was paid'),
				'carries' => KText::_('WEBHOOK_EVT_CHECKOUT_ORDER_PAID_WHEN', 'With the payment that settled it.')),
			self::CHECKOUT_PAYMENT_STATE_CHANGED => array('group' => $checkout, 'resource' => 'checkout-order',
				'label' => KText::_('WEBHOOK_EVT_CHECKOUT_PAYMENT_STATE_CHANGED', 'A classic checkout payment changed state'),
				'carries' => KText::_('WEBHOOK_EVT_CHECKOUT_PAYMENT_STATE_CHANGED_WHEN', 'The order, with the payment and its state before and after.')),
			self::CHECKOUT_CUSTOMER_REGISTERED => array('group' => $checkout, 'resource' => 'customer',
				'label' => KText::_('WEBHOOK_EVT_CHECKOUT_CUSTOMER_REGISTERED', 'A customer registered'),
				'carries' => KText::_('WEBHOOK_EVT_CHECKOUT_CUSTOMER_REGISTERED_WHEN', 'The customer account as the API reads it.')),

			self::MACHINE_ACCESS_REQUESTED => array('group' => $systems, 'resource' => 'machine-access',
				'label' => KText::_('WEBHOOK_MACHINE_ACCESS_REQUESTED', 'An access for a purchasing or ERP system was requested'),
				'carries' => KText::_('WEBHOOK_EVT_MACHINE_ACCESS_REQUESTED_WHEN', 'Waiting for a decision - which system, for which company, what it may do and its limits. Never a secret.')),
			self::MACHINE_ACCESS_DECIDED => array('group' => $systems, 'resource' => 'machine-access',
				'label' => KText::_('WEBHOOK_MACHINE_ACCESS_DECIDED', 'A request for a system access was approved or declined'),
				'carries' => KText::_('WEBHOOK_EVT_MACHINE_ACCESS_DECIDED_WHEN', 'With the note of the decision.')),
			self::MACHINE_ACCESS_CREATED => array('group' => $systems, 'resource' => 'machine-access',
				'label' => KText::_('WEBHOOK_MACHINE_ACCESS_CREATED', 'A system access got its first secret and can be used'),
				'carries' => KText::_('WEBHOOK_EVT_MACHINE_ACCESS_CREATED_WHEN', 'Never the secret itself.')),
			self::MACHINE_ACCESS_SECRET_ROTATED => array('group' => $systems, 'resource' => 'machine-access',
				'label' => KText::_('WEBHOOK_MACHINE_ACCESS_ROTATED', 'A system access got a new secret'),
				'carries' => KText::_('WEBHOOK_EVT_MACHINE_ACCESS_ROTATED_WHEN', 'Which secret (the access or its PunchOut account) and until when the old one still works. Never the secret itself.')),
			self::MACHINE_ACCESS_REVOKED => array('group' => $systems, 'resource' => 'machine-access',
				'label' => KText::_('WEBHOOK_MACHINE_ACCESS_REVOKED', 'A system access was ended'),
				'carries' => KText::_('WEBHOOK_EVT_MACHINE_ACCESS_REVOKED_WHEN', 'Its secrets and tokens stopped working.')),

			self::RECOMMENDATION_CREATED => array('group' => $recommendations, 'resource' => 'chat-recommendation',
				'label' => KText::_('WEBHOOK_EVT_RECOMMENDATION_CREATED', 'A recommendation was added'),
				'carries' => KText::_('WEBHOOK_EVT_RECOMMENDATION_CREATED_WHEN', 'Written by somebody at the store. Those of the conversation analysis come in its runs and fire no event.')),
			self::RECOMMENDATION_ASSIGNED => array('group' => $recommendations, 'resource' => 'chat-recommendation',
				'label' => KText::_('WEBHOOK_EVT_RECOMMENDATION_ASSIGNED', 'A recommendation was handed to somebody'),
				'carries' => KText::_('WEBHOOK_EVT_RECOMMENDATION_ASSIGNED_WHEN', 'Its assignee changed; who did it is in the context.')),
			self::RECOMMENDATION_STATUS_CHANGED => array('group' => $recommendations, 'resource' => 'chat-recommendation',
				'label' => KText::_('WEBHOOK_EVT_RECOMMENDATION_STATUS_CHANGED', 'The status of a recommendation changed'),
				'carries' => KText::_('WEBHOOK_EVT_RECOMMENDATION_STATUS_CHANGED_WHEN', 'Open, in progress, ready for review, completed or dismissed - the old and the new status are in the changes.')),

			self::TEST => array('group' => KText::_('Testing'), 'resource' => null,
				'label' => KText::_('The test event'),
				'carries' => KText::_('Sent with the button on the webhook, to any URL whatever it subscribed to.')),
		);

	}

	/**
	 * @return string[] The event keys
	 */
	public static function getKeys() {
		return array_keys(self::getEvents());
	}

	/**
	 * @param string $key
	 * @return bool
	 */
	public static function isKnown($key) {
		return array_key_exists((string) $key, self::getEvents());
	}

	/** Where the webhook reference lives on the documentation site: one page per group, an anchor per event. */
	const REFERENCE_URL = 'https://docs.cbx-configurator.com/docs/technical/reference/webhooks';

	/**
	 * The groups' text keys with their English titles - the reference's page names are the English titles
	 * (ConfigboxDocsReferenceHelper writes webhooks/<slug of the title>.md), whatever the reader's language.
	 */
	const GROUP_TITLES = array(
		'WEBHOOK_GROUP_QUOTES' => 'Quotes',
		'WEBHOOK_GROUP_ORDERS' => 'Orders and payments',
		'WEBHOOK_GROUP_COMPANIES' => 'Companies and their people',
		'WEBHOOK_GROUP_REQUESTS' => 'Requests and invitations',
		'WEBHOOK_GROUP_TERRITORIES' => 'Territories',
		'WEBHOOK_GROUP_CATALOG' => 'Catalog',
		'WEBHOOK_GROUP_MATERIALS' => 'Materials',
		'WEBHOOK_GROUP_CHECKOUT' => 'Classic checkout',
		'WEBHOOK_GROUP_SYSTEM_ACCESSES' => 'Purchasing and ERP systems',
		'WEBHOOK_GROUP_RECOMMENDATIONS' => 'Recommendations',
	);

	/**
	 * Where an event's data shape is described: its section in the webhook reference (the envelope, and the
	 * resource it carries linked from there). Without a key, or for one the reference has no page for: the
	 * reference's start, with the envelope, the headers and the signature.
	 *
	 * @param string $key An event key, '' for the reference itself
	 * @return string
	 */
	public static function getReferenceUrl($key = '') {

		$events = self::getEvents();

		if ($key !== '' && isset($events[$key])) {
			foreach (self::GROUP_TITLES as $textKey => $english) {
				if (KText::_($textKey, $english) === $events[$key]['group']) {
					$page = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($english)), '-');
					return self::REFERENCE_URL.'/'.$page.'#'.str_replace(array('.', '_'), '-', $key);
				}
			}
		}

		return self::REFERENCE_URL.'/';
	}

	/**
	 * The resource type an event carries.
	 *
	 * @param string $key
	 * @return string|null
	 */
	public static function getResourceType($key) {
		$events = self::getEvents();
		return isset($events[$key]) ? $events[$key]['resource'] : null;
	}

	// ---------------------------------------------------------------------------------------------
	// Emitting
	// ---------------------------------------------------------------------------------------------

	/** @var bool[] order id => true: order.created went out for that order in this request (orderCreated()) */
	protected static $ordersCreated = array();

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

		$orderId = (int) $orderId;

		if (!$orderId || isset(static::$ordersCreated[$orderId])) {
			return array();
		}

		static::$ordersCreated[$orderId] = true;

		return self::emit(self::ORDER_CREATED, $orderId, array(), array('quoteId' => $quoteId ? (int) $quoteId : null), 'created');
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

		try {

			// Whether or not a webhook listens: what happened, for the store's observers and conversion tracking
			KenedoObserver::triggerEvent('onConfigboxCommerceEvent', array((string) $event, (int) $id, $context));

			if (!ConfigboxWebhookHelper::anyoneListens($event)) {
				return array();
			}

			$type = self::getResourceType($event);
			$occurredAt = gmdate('Y-m-d\TH:i:s\Z');

			$resource = ($before === null) ? self::getResource($type, (int) $id) : null;

			if (is_array($resource) && $settled) {
				$resource = array_merge($resource, array_intersect_key($settled, $resource));
			}

			if ($before !== null) {
				$context['before'] = $before;
			}

			$payload = array(
				'resourceType' => $type,
				'resourceId'   => (int) $id,
				'resource'     => $resource,
				'occurredAt'   => $occurredAt,
			);

			if ($changes) {
				$payload['changes'] = array();
				foreach ($changes as $field => $change) {
					$payload['changes'][$field] = array('from' => $change[0], 'to' => $change[1]);
				}
			}

			if ($context) {
				$payload['context'] = $context;
			}

			return ConfigboxWebhookHelper::dispatch($event, $payload, $event.':'.(int) $id.':'.(($keyPart !== '') ? $keyPart : $occurredAt));

		}
		catch (Throwable $e) {
			KLog::log('Webhooks: building '.$event.' for '.(int) $id.' failed: '.$e->getMessage(), ConfigboxWebhookHelper::LOG_CHANNEL);
			return array();
		}

	}

	/**
	 * A resource as its GET returns it: a commerce resource's representation, or an entity's record.
	 *
	 * @param string $type
	 * @param int    $id
	 * @return array|null
	 */
	public static function getResource($type, $id) {

		if ($type === null) {
			return null;
		}

		if (ConfigboxApiResources::getResource($type)) {
			$resource = ConfigboxApiRepresentation::get($type, $id);
			if (is_array($resource)) {
				foreach (self::getWithheldFields($type) as $field) {
					unset($resource[$field]);
				}
			}
			return $resource;
		}

		try {
			return ConfigboxEntityApiHelper::getOne($type, $id);
		}
		catch (KenedoNotFoundException $e) {
			return null;
		}

	}

	/**
	 * The fields of a resource's GET that no webhook carries: the store's internal note on a quote goes to no
	 * subscriber, whoever they are.
	 *
	 * @param string $type
	 * @return string[]
	 */
	public static function getWithheldFields($type) {
		return ($type === 'quote') ? array('internalNote', 'internalNoteUpdatedAt', 'internalNoteUpdatedById') : array();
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

		$changes = array();

		if (!is_array($before) || !is_array($after)) {
			return $changes;
		}

		foreach ($after as $key => $value) {
			if (in_array($key, $ignore, true)) {
				continue;
			}
			$old = array_key_exists($key, $before) ? $before[$key] : null;
			if ($old !== $value) {
				$changes[$key] = array($old, $value);
			}
		}

		return $changes;

	}

	/**
	 * @return array
	 */
	public static function testData() {
		return array(
			'resourceType' => null,
			'resourceId'   => null,
			'resource'     => null,
			'occurredAt'   => gmdate('Y-m-d\TH:i:s\Z'),
			'context'      => array('message' => 'This is the test event. Your endpoint is reachable and the signature can be checked against it.'),
		);
	}

	/**
	 * A classic checkout payment, for checkout_payment.* and checkout_order.paid.
	 *
	 * @param object $payment A #__configbox_payments row
	 * @return array
	 */
	public static function checkoutPaymentData($payment) {
		return array(
			'id'          => (int) $payment->id,
			'orderId'     => (int) $payment->order_id,
			'provider'    => (string) $payment->provider,
			'providerRef' => (string) ($payment->provider_ref ?? ''),
			'state'       => (string) $payment->state,
			'amountMinor' => (int) $payment->amount_minor,
			'currency'    => (string) $payment->currency,
			'createdAt'   => ConfigboxApiRepresentation::dateTime($payment->created ?? null),
			'updatedAt'   => ConfigboxApiRepresentation::dateTime($payment->updated ?? null),
		);
	}

}
