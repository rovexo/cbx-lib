<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The developer reference of customer webhooks: what the software of a customer or a sales partner
 * receives (ConfigboxCustomerWebhooks), and how it answers. Served by the store, in its name, without
 * a sign-in:
 *
 *   GET /cbx-api/v1/docs/webhooks               the page (view `webhookdocs`, its parts overridable)
 *   GET /cbx-api/v1/docs/webhooks/openapi.json  the same as OpenAPI 3.1: the events a customer can
 *                                               choose (`webhooks`) and the /v1/my endpoints a receiver
 *                                               uses (read the current state, manage its webhooks)
 *
 * ONE SOURCE. Both are built here, from what the deliveries are built from:
 *
 *   - the events: ConfigboxCustomerWebhooks::getEvents() - an event the catalogue offers is documented,
 *     one it drops is gone;
 *   - `context`: ConfigboxCustomerWebhooks::getContextKeys(); `changes`: what scopeData() keeps;
 *   - `resource`: the store's schema of the quote or order (ConfigboxApiResourceSchemas, the same as in
 *     /v1/openapi.json) without what the party filter takes out, with the partner-only fields and the
 *     fields of an unreleased quote marked - both lists declared once on ConfigboxApiRepresentation;
 *   - the delivery rules: ConfigboxWebhookHelper's constants (timeout, retry schedule, the pause).
 *
 * The page is English, like the store's API reference: the field names, the examples and the samples
 * are, and a reference in two languages is one nobody can search. The links to it are translated.
 *
 * NOTHING OF THE STORE'S. Only the customer events, no internal field, made-up example data - the
 * page is public. A store adds a note or changes the document through the event
 * onConfigboxGetCustomerWebhookDocument(&$document), and the page through its template parts.
 *
 * @see docs/customization/storefront/webhook-reference.md
 * @see docs/customer-guide/receive-webhooks.md
 */
class ConfigboxCustomerWebhookDocs extends ConfigboxOpenApiHelper {

	/** The page and the file, below /cbx-api/v1/. */
	const PATH_PAGE = 'docs/webhooks';
	const PATH_DOCUMENT = 'docs/webhooks/openapi.json';

	/** The guide for the people who set webhooks up - the other half of this reference. */
	const GUIDE_URL = 'https://docs.cbx-configurator.com/docs/customer-guide/receive-webhooks';

	/** Schema keyword: a field only the sales partner that raised the document gets. */
	const X_PARTNER_ONLY = 'x-cbx-partner-only';

	/** Schema keyword: a field left out while the quote's prices are not released. */
	const X_UNRELEASED_ABSENT = 'x-cbx-absent-until-prices-released';

	/** What the schema's description says before the field's own words, for each mark. */
	const NOTE_PARTNER_ONLY = 'Sales partners only - missing for anybody else. ';
	const NOTE_UNRELEASED = 'Missing while the prices are not released (`pricesReleased` false). ';

	/** The component names of the resources as a customer or partner gets them. */
	const SCHEMA_QUOTE = 'MyQuote';
	const SCHEMA_ORDER = 'MyOrder';

	// ---------------------------------------------------------------------------------------------
	// Where
	// ---------------------------------------------------------------------------------------------

	/**
	 * @return string The absolute address of the page
	 */
	public static function getPageUrl() {
		return self::getApiBaseUrl().'/'.self::PATH_PAGE;
	}

	/**
	 * @return string The absolute address of the OpenAPI file
	 */
	public static function getDocumentUrl() {
		return self::getApiBaseUrl().'/'.self::PATH_DOCUMENT;
	}

	/**
	 * @return string e.g. https://shop.example.com/cbx-api/v1
	 */
	public static function getApiBaseUrl() {
		return rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/cbx-api/v1';
	}

	/**
	 * @return string The store's name, '' without one
	 */
	public static function getStoreName() {
		$store = ConfigboxStoreHelper::getStoreRecord();
		return ($store && !empty($store->shopname)) ? trim((string) $store->shopname) : '';
	}

	// ---------------------------------------------------------------------------------------------
	// How a delivery goes - read from the sender, never restated
	// ---------------------------------------------------------------------------------------------

	/**
	 * The numbers of the delivery machinery.
	 *
	 * @return array{timeout: int, connectTimeout: int, retries: string[], attempts: int, pauseAfter: int, signatureTolerance: int, logSize: int, max: int, holdDays: int}
	 */
	public static function getDeliveryFacts() {

		$retries = array();
		foreach (ConfigboxWebhookHelper::RETRY_SCHEDULE as $seconds) {
			$retries[] = self::describeSeconds((int) $seconds);
		}

		return array(
			'timeout'            => ConfigboxWebhookHelper::TIMEOUT_SECONDS,
			'connectTimeout'     => 3,
			'retries'            => $retries,
			'attempts'           => count(ConfigboxWebhookHelper::RETRY_SCHEDULE) + 1,
			'pauseAfter'         => ConfigboxCustomerWebhooks::PAUSE_AFTER_FAILURES,
			'signatureTolerance' => ConfigboxWebhookHelper::SIGNATURE_TOLERANCE,
			'logSize'            => ConfigboxCustomerWebhooks::LOG_SIZE,
			'max'                => ConfigboxCustomerWebhooks::getMax(),
			'holdDays'           => ConfigboxCustomerWebhooks::getHoldDays(),
		);
	}

	/**
	 * @param int $seconds
	 * @return string "1 minute", "30 minutes", "2 hours", "1 day"
	 */
	protected static function describeSeconds($seconds) {
		foreach (array(86400 => 'day', 3600 => 'hour', 60 => 'minute') as $unit => $name) {
			if ($seconds >= $unit && $seconds % $unit === 0) {
				$count = (int) ($seconds / $unit);
				return $count.' '.$name.(($count === 1) ? '' : 's');
			}
		}
		return $seconds.' seconds';
	}

	/**
	 * Every header a delivery carries, in the order they are sent (ConfigboxWebhookHelper::send()).
	 *
	 * @return array<string, string> name => what it holds
	 */
	public static function getHeaders() {
		return array(
			'Content-Type'    => '`application/json`.',
			'Accept'          => '`application/json`.',
			'User-Agent'      => '`ConfigBox-Webhooks/1`.',
			'X-CBX-Event'     => 'The event, e.g. `quote.prices_released` - the same as `event` in the body.',
			'X-CBX-Delivery'  => 'The delivery: one per event and webhook, the same on every retry of it. It is the `id` of the entries in GET /v1/my/webhooks/{id} `deliveries`.',
			'X-CBX-Webhook'   => 'Which of your webhooks it is for - the same as `webhook` in the body.',
			'X-CBX-Attempt'   => 'Which try this is: 1 for the first, up to '.(count(ConfigboxWebhookHelper::RETRY_SCHEDULE) + 1).'.',
			'X-CBX-Signature' => '`t=<unix time>,v1=<hex>`: v1 is the HMAC-SHA256 of `<t>.<raw body>` with your signing secret. See "Check the signature".',
		);
	}

	// ---------------------------------------------------------------------------------------------
	// The events
	// ---------------------------------------------------------------------------------------------

	/**
	 * What a developer needs per event, in English - the reference's own words. Keyed by the event;
	 * an event of ConfigboxCustomerWebhooks::getEvents() without an entry here is still documented,
	 * with the label customers see.
	 *
	 * @return array<string, array{when: string, changes?: array<string, string>, changesNote?: string, contextNotes?: array<string, string>}>
	 */
	protected static function getEventTexts() {
		return array(
			ConfigboxWebhookEvents::QUOTE_REQUESTED => array(
				'when' => 'A quote was raised for you - in the shop, by your sales partner, or by an AI agent or software of yours - or asked for again after you changed a request the shop returned. With pricing on request (`pricingMode` on_request) the quote has no prices yet: `quote.prices_released` follows.',
			),
			ConfigboxWebhookEvents::QUOTE_PRICES_RELEASED => array(
				'when' => 'The shop set the prices of a quote that waited for them. From now on `pricesReleased` is true, the prices are in `resource`, and the quote can be accepted until `validUntil`.',
			),
			ConfigboxWebhookEvents::QUOTE_UPDATED => array(
				'when' => 'Something you see on a quote changed: its reference, cost centre, note, currency, discount or prices.',
				'changesNote' => 'Each changed top-level field of `resource`, with `from` and `to`. Only fields whose new value is the one in `resource`: a change you cannot see (the store\'s own price to your sales partner, a price that is not released) is left out, so `changes` can be missing although the event came. Compare with your copy when you need to be sure.',
			),
			ConfigboxWebhookEvents::QUOTE_ACCEPTED => array(
				'when' => 'The quote was accepted and became an order. `order.created` follows for the order.',
			),
			ConfigboxWebhookEvents::QUOTE_DECLINED => array(
				'when' => 'The shop declined the request for a quote. Final: the quote cannot be asked for again.',
				'contextNotes' => array('message' => 'Missing for the customer of a sales partner on a quote the partner raised: the message is written to the partner.'),
			),
			ConfigboxWebhookEvents::QUOTE_RETURNED => array(
				'when' => 'The shop returned the request for changes. Change it and ask for it again: `quote.requested` follows with `context.revision`.',
				'contextNotes' => array('message' => 'Missing for the customer of a sales partner on a quote the partner raised: the message is written to the partner.'),
			),
			ConfigboxCustomerWebhooks::EVENT_QUOTE_EXPIRED => array(
				'when' => 'The quote\'s validity (`validUntil`, a day in the shop\'s time zone) ran out before it was accepted. Sent by the shop\'s nightly run, so it can come some hours after midnight.',
				'changes' => array('status' => 'From `draft` or `sent` to `expired`.'),
			),
			ConfigboxCustomerWebhooks::EVENT_DEAL_STAGE_CHANGED => array(
				'when' => 'Sales partners only: one of your quotes moved to another stage of your deal pipeline. `resource.deal` holds the deal as it is now. Winning or losing a deal is not this event.',
				'changesNote' => 'What changed in the deal, keyed `deal.<field>`: `deal.stageId` and `deal.stageKey`, and with them any other field of the deal that changed (`deal.status`, `deal.probability`, `deal.expectedCloseDate`, `deal.lostReason`).',
			),
			ConfigboxWebhookEvents::QUOTE_APPROVAL_REQUESTED => array(
				'when' => 'Somebody in your company ordered above their limit: the order waits for a colleague\'s approval. `resource.approval` holds the request.',
			),
			ConfigboxWebhookEvents::QUOTE_APPROVAL_DECIDED => array(
				'when' => 'A colleague approved or declined such an order. Approved, it became an order: `order.created` follows.',
			),
			ConfigboxWebhookEvents::QUOTE_STORE_APPROVAL_REQUESTED => array(
				'when' => 'An AI agent of yours ordered, and the shop looks at agents\' orders before it accepts them. `resource.storeApproval` holds the request.',
			),
			ConfigboxWebhookEvents::QUOTE_STORE_APPROVAL_DECIDED => array(
				'when' => 'The shop approved or declined such an order. Approved, it became an order: `order.created` follows.',
			),
			ConfigboxWebhookEvents::ORDER_CREATED => array(
				'when' => 'An order was placed - in the checkout (paid online: once the payment is in), by an AI agent of yours, from an accepted quote, or from one a colleague or the shop approved. Once per order.',
			),
			ConfigboxWebhookEvents::ORDER_STATUS_CHANGED => array(
				'when' => 'The order was confirmed, partly shipped, shipped, completed or cancelled. Also sent when a payment confirms a pending order (with `order.paid`).',
				'changes' => array('status' => '`from` the status before, `to` the status now: pending, confirmed, partly_shipped, shipped, completed or cancelled.'),
			),
			ConfigboxWebhookEvents::ORDER_PAID => array(
				'when' => 'The payment of the order arrived, or the shop marked the order paid.',
				'changes' => array(
					'paid' => 'From false to true.',
					'status' => 'From `pending` to `confirmed`, when the payment confirmed the order. Missing otherwise.',
				),
			),
		);
	}

	/**
	 * The fields of `context` a customer webhook may carry, with their schemas.
	 *
	 * @return array<string, array>
	 */
	protected static function getContextSchemas() {
		return array(
			'revision' => array('type' => 'integer', 'description' => 'Which request this is: 2 for the first one asked for again after the shop returned it, and so on. Missing on the first request.'),
			'orderId' => array('type' => array('integer', 'null'), 'description' => 'The order it became - read it at GET /v1/my/orders/{id}. null when it did not become one.'),
			'message' => array('type' => array('string', 'null'), 'description' => 'What the shop wrote to you.'),
			'reason' => array('type' => 'string', 'enum' => array('connection_limit', 'company_limit', 'connection_month_limit', 'company_month_limit'), 'description' => 'Which limit the order is above: of the AI agent (connection) or of the person in the company, per order or per month.'),
			'approved' => array('type' => 'boolean', 'description' => 'true: approved, it became an order; false: declined.'),
			'note' => array('type' => array('string', 'null'), 'description' => 'What the colleague wrote with the decision.'),
			'quoteId' => array('type' => array('integer', 'null'), 'description' => 'The quote the order was made from - read it at GET /v1/my/quotes/{id}. null for an order placed straight from the cart.'),
		);
	}

	/**
	 * Every event a customer or a sales partner can choose, plus the test event, with everything the
	 * reference says about it.
	 *
	 * @return array<string, array{key: string, label: string, when: string, resource: ?string, partnerOnly: bool, changes: array<string, string>, changesNote: string, context: array<string, array>, example: array}>
	 */
	public static function getEvents() {

		$texts = self::getEventTexts();
		$contextSchemas = self::getContextSchemas();
		$events = array();

		foreach (ConfigboxCustomerWebhooks::getEvents(true) as $key => $event) {

			$text = isset($texts[$key]) ? $texts[$key] : array();

			$context = array();
			foreach (ConfigboxCustomerWebhooks::getContextKeys($key) as $contextKey) {
				$schema = isset($contextSchemas[$contextKey]) ? $contextSchemas[$contextKey] : array('description' => '');
				if (!empty($text['contextNotes'][$contextKey])) {
					$schema['description'] .= ' '.$text['contextNotes'][$contextKey];
				}
				$context[$contextKey] = $schema;
			}

			$events[$key] = array(
				'key' => $key,
				'label' => (string) $event['label'],
				'when' => isset($text['when']) ? $text['when'] : (string) $event['text'],
				'resource' => ConfigboxWebhookEvents::getResourceType($key),
				'partnerOnly' => !empty($event['partner']),
				'changes' => isset($text['changes']) ? $text['changes'] : array(),
				'changesNote' => isset($text['changesNote']) ? $text['changesNote'] : '',
				'context' => $context,
			);
			$events[$key]['example'] = self::getExample($events[$key]);
		}

		$events[ConfigboxWebhookEvents::TEST] = array(
			'key' => ConfigboxWebhookEvents::TEST,
			'label' => 'The test event',
			'when' => 'Only when you press "Send test event" in your account or call POST /v1/my/webhooks/{id}/test. Sent at once, whatever events the webhook has chosen and also while it is paused, signed like every delivery. It carries no document: `resourceType`, `resourceId` and `resource` are null.',
			'resource' => null,
			'partnerOnly' => false,
			'changes' => array(),
			'changesNote' => '',
			'context' => array('message' => array('type' => 'string', 'description' => 'A sentence saying that this is the test event.')),
		);
		$events[ConfigboxWebhookEvents::TEST]['example'] = self::getExample($events[ConfigboxWebhookEvents::TEST]);

		return $events;
	}

	// ---------------------------------------------------------------------------------------------
	// The shapes
	// ---------------------------------------------------------------------------------------------

	/**
	 * The quote or the order as a customer or sales partner gets it: the store's schema without what
	 * the party filter takes out, the partner's fields and an unreleased quote's prices marked as
	 * missing at times. Its `$defs` point at the components (Money, PartyRef, AddressSnapshot).
	 *
	 * @param string $type quote|order
	 * @return array
	 */
	public static function getResourceSchema($type) {

		$schema = ConfigboxApiResourceSchemas::getSchema($type);
		unset($schema['$schema'], $schema['$id'], $schema['$defs']);

		$schema['title'] = ($type === 'quote') ? 'The quote as you see it' : 'The order as you see it';
		$schema['description'] = 'Exactly what GET /v1/my/'.$type.'s/{id} returns under `data` for you. Fields marked "sales partners only" come only to the sales partner that raised the document'
			.(($type === 'quote') ? '; the prices only once the shop released them (`pricesReleased`).' : '.');

		$schema = self::dropFields($schema, ConfigboxApiRepresentation::PARTY_HIDDEN_FIELDS[$type]);
		$schema = self::markFields($schema, ConfigboxApiRepresentation::PARTNER_ONLY_FIELDS, self::X_PARTNER_ONLY, self::NOTE_PARTNER_ONLY);

		// Descriptions written for the store's own endpoints, in the customer's terms.
		$customerWords = array(
			'currency' => 'ISO 4217 code of every amount in the '.$type.', frozen with it.',
			'currencyId' => 'The shop\'s id of the currency. Null only for an old '.$type.' whose code the shop has no currency for.',
			'payment' => 'How it was paid.',
		);
		foreach ($customerWords as $field => $words) {
			if (isset($schema['properties'][$field])) {
				$schema['properties'][$field]['description'] = $words;
			}
		}

		$line = $schema['properties']['lines']['items'];
		$line = self::dropFields($line, ConfigboxApiRepresentation::PARTY_HIDDEN_LINE_FIELDS);
		$line = self::markFields($line, ConfigboxApiRepresentation::PARTNER_ONLY_LINE_FIELDS, self::X_PARTNER_ONLY, self::NOTE_PARTNER_ONLY);
		$line['properties']['selections']['items']['properties']['price']['description'] = 'What this choice added to the unit price; null where the shop does not show it (always for the customer of a sales partner, and where the shop set the line\'s price itself).';

		if ($type === 'quote') {
			$note = self::NOTE_UNRELEASED;
			$schema = self::markFields($schema, ConfigboxApiRepresentation::UNRELEASED_HIDDEN_FIELDS, self::X_UNRELEASED_ABSENT, $note);
			$line = self::markFields($line, ConfigboxApiRepresentation::UNRELEASED_HIDDEN_LINE_FIELDS, self::X_UNRELEASED_ABSENT, $note);
			$selection = $line['properties']['selections']['items'];
			$selection = self::markFields($selection, array('price'), self::X_UNRELEASED_ABSENT, $note);
			$line['properties']['selections']['items'] = $selection;
		}

		$schema['properties']['lines']['items'] = $line;

		return self::markOpenMaps(self::pointDefsAtComponents($schema));
	}

	/**
	 * @param array    $schema An object schema
	 * @param string[] $fields
	 * @return array Without the fields
	 */
	protected static function dropFields(array $schema, array $fields) {
		foreach ($fields as $field) {
			unset($schema['properties'][$field]);
		}
		$schema['required'] = array_values(array_diff($schema['required'], $fields));
		return $schema;
	}

	/**
	 * @param array    $schema An object schema
	 * @param string[] $fields
	 * @param string   $keyword
	 * @param string   $note   Put before the field's description
	 * @return array With the fields no longer required and marked
	 */
	protected static function markFields(array $schema, array $fields, $keyword, $note) {
		foreach ($fields as $field) {
			if (!isset($schema['properties'][$field])) {
				continue;
			}
			$schema['properties'][$field][$keyword] = true;
			$schema['properties'][$field]['description'] = $note.(isset($schema['properties'][$field]['description']) ? $schema['properties'][$field]['description'] : '');
		}
		$schema['required'] = array_values(array_diff($schema['required'], $fields));
		return $schema;
	}

	/**
	 * The body of one event, as a schema.
	 *
	 * @param array $event An entry of getEvents()
	 * @return array
	 */
	public static function getEnvelopeSchema(array $event) {

		$envelope = ConfigboxApiResourceSchemas::webhookEnvelope();
		$properties = $envelope['properties'];

		// The order's materials ride only on the store's own webhooks.
		unset($properties['materials']);

		$properties['event'] = array('type' => 'string', 'const' => $event['key'], 'description' => 'Always '.$event['key'].' - also in the header X-CBX-Event.');
		$properties['id'] = array('type' => 'string', 'description' => 'The event\'s id: the same on every retry, and in every webhook of yours that gets the event. Handle each id once.');
		$properties['site'] = array('type' => 'string', 'description' => 'The shop\'s address. Do not trust it for anything: what proves that the shop sent a delivery is the signature.');
		$properties['webhook'] = array('type' => 'integer', 'description' => 'Your webhook\'s id - also in the header X-CBX-Webhook.');

		if ($event['resource'] === null) {
			$properties['resourceType'] = array('type' => 'null', 'description' => 'null: the test event carries no document.');
			$properties['resourceId'] = array('type' => 'null', 'description' => 'null.');
			$properties['resource'] = array('type' => 'null', 'description' => 'null.');
		}
		else {
			$name = ($event['resource'] === 'quote') ? self::SCHEMA_QUOTE : self::SCHEMA_ORDER;
			$properties['resourceType'] = array('type' => 'string', 'const' => $event['resource'], 'description' => 'Always '.$event['resource'].'.');
			$properties['resourceId'] = array('type' => 'integer', 'description' => 'The '.$event['resource'].'\'s id - for GET /v1/my/'.$event['resource'].'s/{id}.');
			$properties['resource'] = array('$ref' => '#/components/schemas/'.$name, 'description' => 'The '.$event['resource'].' as it was when the event happened: what GET /v1/my/'.$event['resource'].'s/{id} returned for you at that moment.');
		}

		$properties['occurredAt'] = array('type' => 'string', 'format' => 'date-time', 'description' => 'When the event happened, ISO 8601 UTC. The delivery can be later, and a retry much later.');

		unset($properties['changes'], $properties['context']);

		if ($event['changes'] || $event['changesNote'] !== '') {
			$change = array('type' => 'object', 'required' => array('from', 'to'), 'additionalProperties' => false, 'properties' => array(
				'from' => array('description' => 'The value before.'),
				'to' => array('description' => 'The value now - the one in `resource`.'),
			));
			$changes = array('type' => 'object', 'description' => trim('What changed, field => {from, to}. Missing when nothing you see changed. '.$event['changesNote']));
			if ($event['changes']) {
				$changes['properties'] = array();
				foreach ($event['changes'] as $field => $text) {
					$changes['properties'][$field] = $change;
					$changes['properties'][$field]['description'] = $text;
				}
				$changes['additionalProperties'] = false;
			}
			else {
				$changes['additionalProperties'] = $change;
			}
			$properties['changes'] = $changes;
		}

		if ($event['context']) {
			$properties['context'] = array(
				'type' => 'object',
				'description' => 'What the event knows beyond the document. A field is missing when the event had nothing for it.',
				'properties' => $event['context'],
				'additionalProperties' => false,
			);
		}

		$required = array('event', 'id', 'occurredAt', 'site', 'webhook', 'resourceType', 'resourceId', 'resource');
		if ($event['key'] === ConfigboxWebhookEvents::TEST) {
			$required[] = 'context';
		}

		return array(
			'type' => 'object',
			'title' => $event['key'],
			'required' => $required,
			'additionalProperties' => false,
			'properties' => $properties,
		);
	}

	// ---------------------------------------------------------------------------------------------
	// Examples - made up, so the page shows nobody's data
	// ---------------------------------------------------------------------------------------------

	/**
	 * A made-up body of the event: a fictitious company, example.com addresses, the reference's own
	 * figures.
	 *
	 * @param array $event An entry of getEvents() without `example`
	 * @return array
	 */
	public static function getExample(array $event) {

		$key = $event['key'];
		$base = 'https://shop.example.com/';

		$body = array(
			'event' => $key,
			'id' => $key.':'.(($event['resource'] === 'order') ? '2051' : '1042').':2026-11-24T09:15:02Z',
			'occurredAt' => '2026-11-24T09:15:02Z',
			'site' => $base,
			'webhook' => 17,
			'resourceType' => $event['resource'],
			'resourceId' => null,
			'resource' => null,
		);

		if ($key === ConfigboxWebhookEvents::TEST) {
			$body['id'] = 'test-17-1795511702';
			$body['context'] = array('message' => 'This is the test event. Your endpoint is reachable and the signature can be checked against it.');
			return $body;
		}

		$partner = !empty($event['partnerOnly']);

		if ($event['resource'] === 'order') {
			$status = ($key === ConfigboxWebhookEvents::ORDER_STATUS_CHANGED) ? 'shipped' : (($key === ConfigboxWebhookEvents::ORDER_PAID) ? 'confirmed' : 'pending');
			$body['resourceId'] = 2051;
			$body['resource'] = self::exampleOrder($status, $key === ConfigboxWebhookEvents::ORDER_PAID);
		}
		else {
			$status = 'sent';
			$released = true;
			if ($key === ConfigboxWebhookEvents::QUOTE_REQUESTED) {
				$status = 'requested';
				$released = false;
			}
			elseif ($key === ConfigboxWebhookEvents::QUOTE_DECLINED) {
				$status = 'declined';
				$released = false;
			}
			elseif ($key === ConfigboxWebhookEvents::QUOTE_RETURNED) {
				$status = 'draft';
				$released = false;
			}
			elseif ($key === ConfigboxCustomerWebhooks::EVENT_QUOTE_EXPIRED) {
				$status = 'expired';
			}
			elseif (in_array($key, array(ConfigboxWebhookEvents::QUOTE_ACCEPTED, ConfigboxWebhookEvents::QUOTE_APPROVAL_DECIDED, ConfigboxWebhookEvents::QUOTE_STORE_APPROVAL_DECIDED), true)) {
				$status = 'converted';
			}
			$body['resourceId'] = 1042;
			$body['resource'] = self::exampleQuote($status, $released, $partner, $key);
		}

		switch ($key) {
			case ConfigboxWebhookEvents::QUOTE_REQUESTED:
				$body['context'] = array('revision' => 2);
				break;
			case ConfigboxWebhookEvents::QUOTE_UPDATED:
				$body['changes'] = array('customerReference' => array('from' => 'PO-4471', 'to' => 'PO-4471-B'));
				break;
			case ConfigboxWebhookEvents::QUOTE_ACCEPTED:
				$body['context'] = array('orderId' => 2051);
				break;
			case ConfigboxWebhookEvents::QUOTE_STORE_APPROVAL_DECIDED:
				$body['context'] = array('approved' => true, 'orderId' => 2051);
				break;
			case ConfigboxWebhookEvents::QUOTE_DECLINED:
				$body['context'] = array('message' => 'We cannot build this width with a steel frame. Please ask us for the 1,600 mm version.');
				break;
			case ConfigboxWebhookEvents::QUOTE_RETURNED:
				$body['context'] = array('message' => 'Please add the delivery address of your second site.');
				break;
			case ConfigboxCustomerWebhooks::EVENT_QUOTE_EXPIRED:
				$body['changes'] = array('status' => array('from' => 'sent', 'to' => 'expired'));
				break;
			case ConfigboxCustomerWebhooks::EVENT_DEAL_STAGE_CHANGED:
				$body['changes'] = array(
					'deal.stageId' => array('from' => 2, 'to' => 3),
					'deal.stageKey' => array('from' => 'proposal', 'to' => 'negotiation'),
					'deal.probability' => array('from' => 40, 'to' => 60),
				);
				break;
			case ConfigboxWebhookEvents::QUOTE_APPROVAL_REQUESTED:
				$body['context'] = array('reason' => 'company_limit');
				break;
			case ConfigboxWebhookEvents::QUOTE_APPROVAL_DECIDED:
				$body['context'] = array('approved' => true, 'note' => 'Fine for the new workshop.', 'orderId' => 2051);
				break;
			case ConfigboxWebhookEvents::ORDER_CREATED:
				$body['context'] = array('quoteId' => 1042);
				break;
			case ConfigboxWebhookEvents::ORDER_STATUS_CHANGED:
				$body['changes'] = array('status' => array('from' => 'confirmed', 'to' => 'shipped'));
				break;
			case ConfigboxWebhookEvents::ORDER_PAID:
				$body['changes'] = array('paid' => array('from' => false, 'to' => true), 'status' => array('from' => 'pending', 'to' => 'confirmed'));
				break;
		}

		// Only what the event documents: an example never shows a field its schema does not have.
		if (empty($event['context'])) {
			unset($body['context']);
		}
		elseif (isset($body['context'])) {
			$body['context'] = array_intersect_key($body['context'], $event['context']);
		}

		return $body;
	}

	/**
	 * @param string $currency
	 * @param string $net
	 * @param string $rate
	 * @return array Money
	 */
	protected static function exampleMoney($net, $rate = '19.00', $currency = 'EUR') {
		$tax = number_format((float) $net * (float) $rate / 100, 2, '.', '');
		return array('net' => $net, 'gross' => number_format((float) $net + (float) $tax, 2, '.', ''), 'tax' => $tax, 'currency' => $currency);
	}

	/**
	 * @return array[] The made-up people and the address of the examples
	 */
	protected static function exampleParties() {
		$buyer = array('id' => 311, 'kind' => 'person', 'name' => 'Alex Example', 'email' => 'alex@buyer.example.com', 'phone' => '+43 1 2345678', 'taxId' => null, 'companyId' => 58);
		$address = array(
			'addressId' => 402, 'recipientName' => 'Alex Example', 'organization' => 'Example Workshops Ltd', 'phone' => '+43 1 2345678',
			'email' => 'purchasing@buyer.example.com', 'line1' => 'Sample Street 12', 'line2' => null, 'postalCode' => '1010',
			'city' => 'Vienna', 'countryCode' => 'AT', 'subdivisionCode' => null, 'taxId' => 'ATU12345678', 'taxIdType' => 'eu_vat',
		);
		return array($buyer, $address);
	}

	/**
	 * @param bool   $released
	 * @param bool   $partner
	 * @param string $quantityNet
	 * @return array A document line
	 */
	protected static function exampleLine($released, $partner) {
		$line = array(
			'id' => 5120,
			'productId' => 7,
			'title' => 'Workbench',
			'sku' => 'WB-1400',
			'configurationCode' => 'WB-1400-ST40-BE',
			'quantity' => 2,
			'unitPrice' => self::exampleMoney('1400.00'),
			'lineTotal' => self::exampleMoney('2800.00'),
			'taxRate' => '19.00',
			'taxStatus' => 'taxable',
			'partner' => array(
				'commissionPercent' => '10.00',
				'commission' => array('net' => '280.00', 'gross' => null, 'tax' => null, 'currency' => 'EUR'),
				'overagePercent' => '50.00',
				'overage' => array('net' => '0.00', 'gross' => null, 'tax' => null, 'currency' => 'EUR'),
				'partnerUnitPriceNet' => null,
			),
			'selections' => array(
				array('questionId' => 21, 'answerId' => 64, 'question' => 'Frame', 'value' => 'Steel, 40 mm', 'price' => self::exampleMoney('120.00'), 'shown' => true),
				array('questionId' => 22, 'answerId' => 70, 'question' => 'Surface', 'value' => 'Oiled beech', 'price' => null, 'shown' => true),
			),
			'updatedAt' => '2026-11-24T09:14:40Z',
		);
		if (!$partner) {
			unset($line['partner']);
		}
		if (!$released) {
			unset($line['unitPrice'], $line['lineTotal'], $line['taxRate']);
			foreach ($line['selections'] as $index => $selection) {
				unset($line['selections'][$index]['price']);
			}
		}
		return $line;
	}

	/**
	 * @param string $status
	 * @param bool   $released
	 * @param bool   $partner
	 * @param string $event
	 * @return array A made-up quote as a customer (or its sales partner) gets it
	 */
	protected static function exampleQuote($status, $released, $partner, $event) {

		list($buyer, $address) = self::exampleParties();

		$quote = array(
			'id' => 1042,
			'number' => 'Q-001042',
			'status' => $status,
			'pricingMode' => 'on_request',
			'pricesReleased' => $released,
			'validUntil' => '2026-12-24',
			'expired' => ($status === 'expired'),
			'acceptable' => ($status === 'sent'),
			'currency' => 'EUR',
			'currencyId' => 1,
			'currencyRate' => '1.00000',
			'customerReference' => 'PO-4471',
			'costCenter' => 'Workshop 2',
			'buyerNote' => 'Delivery to the side entrance, please.',
			'author' => $buyer,
			'customer' => $buyer,
			'createdById' => null,
			'handedOverFromId' => null,
			'handedOverAt' => null,
			'customerUndisclosed' => false,
			'salesPartnerId' => $partner ? 33 : null,
			'billingAddress' => $address,
			'shippingAddress' => $address,
			'lines' => array(self::exampleLine($released, $partner)),
			'total' => self::exampleMoney('2800.00'),
			'discount' => array('net' => '0.00', 'gross' => null, 'tax' => null, 'currency' => 'EUR'),
			'discountByRate' => array(),
			'discountPercent' => null,
			'discountReason' => null,
			'taxes' => array(array('name' => 'VAT', 'rate' => '19.00', 'taxable' => '2800.00', 'amount' => '532.00', 'kind' => 'primary')),
			'taxPlace' => array('taxationCountry' => 'AT', 'deliveryCountry' => 'AT', 'oss' => false, 'exemptionId' => null, 'exemptionCertificate' => null),
			'partner' => array(
				'commission' => array('net' => '280.00', 'gross' => null, 'tax' => null, 'currency' => 'EUR'),
				'overage' => array('net' => '0.00', 'gross' => null, 'tax' => null, 'currency' => 'EUR'),
				'deducted' => array('net' => '0.00', 'gross' => null, 'tax' => null, 'currency' => 'EUR'),
				'partnerTotalNet' => null,
				'partnerTotalTax' => null,
				'partnerTotalGross' => null,
			),
			'deal' => array(
				'status' => 'open', 'isWon' => false, 'isClosed' => false, 'stageId' => 3, 'stageKey' => 'negotiation',
				'stageName' => 'Negotiation', 'stagePosition' => 3, 'probability' => 60, 'value' => '2800.00', 'currency' => 'EUR',
				'expectedCloseDate' => '2026-12-15', 'lostReason' => null, 'stageChangedAt' => '2026-11-24T09:15:02Z',
				'wonAt' => null, 'lostAt' => null, 'closedAt' => null,
			),
			'approval' => null,
			'storeApproval' => null,
			'placedByAgent' => null,
			'orderId' => ($status === 'converted') ? 2051 : null,
			'source' => 'native',
			'releasedAt' => $released ? '2026-11-23T15:02:11Z' : null,
			'releasedBy' => $released ? 'Sam Seller' : null,
			'requestedAt' => '2026-11-22T08:30:00Z',
			'revision' => ($event === ConfigboxWebhookEvents::QUOTE_REQUESTED) ? 2 : 1,
			'storeMessage' => null,
			'declinedAt' => null,
			'declinedById' => null,
			'createdAt' => '2026-11-22T08:30:00Z',
			'updatedAt' => '2026-11-24T09:15:02Z',
		);

		if ($event === ConfigboxWebhookEvents::QUOTE_APPROVAL_REQUESTED || $event === ConfigboxWebhookEvents::QUOTE_APPROVAL_DECIDED) {
			$decided = ($event === ConfigboxWebhookEvents::QUOTE_APPROVAL_DECIDED);
			$colleague = array('id' => 312, 'kind' => 'person', 'name' => 'Robin Sample', 'email' => 'robin@buyer.example.com', 'phone' => null, 'taxId' => null, 'companyId' => 58);
			$quote['approval'] = array(
				'status' => $decided ? 'approved' : 'pending',
				'reason' => 'company_limit',
				'limit' => array('net' => '2000.00', 'gross' => null, 'tax' => null, 'currency' => 'EUR'),
				'note' => 'For the new workshop.',
				'requestedAt' => '2026-11-24T09:15:02Z',
				'requestedBy' => $buyer,
				'decidedAt' => $decided ? '2026-11-24T10:02:40Z' : null,
				'decidedBy' => $decided ? $colleague : null,
				'decisionNote' => $decided ? 'Fine for the new workshop.' : null,
			);
		}

		if ($event === ConfigboxWebhookEvents::QUOTE_STORE_APPROVAL_REQUESTED || $event === ConfigboxWebhookEvents::QUOTE_STORE_APPROVAL_DECIDED) {
			$decided = ($event === ConfigboxWebhookEvents::QUOTE_STORE_APPROVAL_DECIDED);
			$quote['placedByAgent'] = 'Purchasing assistant';
			$quote['storeApproval'] = array(
				'status' => $decided ? 'approved' : 'pending',
				'requestedAt' => '2026-11-24T09:15:02Z',
				'decidedAt' => $decided ? '2026-11-24T11:20:00Z' : null,
				'decidedById' => $decided ? 4 : null,
				'note' => $decided ? 'Thank you, we are on it.' : null,
			);
		}

		if ($event === ConfigboxWebhookEvents::QUOTE_DECLINED || $event === ConfigboxWebhookEvents::QUOTE_RETURNED) {
			$quote['storeMessage'] = ($event === ConfigboxWebhookEvents::QUOTE_DECLINED)
				? 'We cannot build this width with a steel frame. Please ask us for the 1,600 mm version.'
				: 'Please add the delivery address of your second site.';
			$quote['declinedAt'] = '2026-11-24T09:15:02Z';
			$quote['declinedById'] = 4;
		}

		if (!$partner) {
			unset($quote['partner'], $quote['deal']);
		}

		if (!$released) {
			unset($quote['total'], $quote['discount'], $quote['taxes']);
		}

		return $quote;
	}

	/**
	 * @param string $status
	 * @param bool   $paid
	 * @return array A made-up order as a customer gets it
	 */
	protected static function exampleOrder($status, $paid) {

		list($buyer, $address) = self::exampleParties();

		return array(
			'id' => 2051,
			'number' => 'O-002051',
			'status' => $status,
			'paid' => $paid,
			'paidAt' => $paid ? '2026-11-24T09:15:02Z' : null,
			'currency' => 'EUR',
			'currencyId' => 1,
			'currencyRate' => '1.00000',
			'customerReference' => 'PO-4471',
			'costCenter' => 'Workshop 2',
			'buyerNote' => 'Delivery to the side entrance, please.',
			'author' => $buyer,
			'customer' => $buyer,
			'createdById' => null,
			'handedOverFromId' => null,
			'handedOverAt' => null,
			'approvedBy' => null,
			'customerUndisclosed' => false,
			'salesPartnerId' => null,
			'billingAddress' => $address,
			'shippingAddress' => $address,
			'quoteId' => 1042,
			'lines' => array(self::exampleLine(true, false)),
			'total' => self::exampleMoney('2800.00'),
			'discount' => array('net' => '0.00', 'gross' => null, 'tax' => null, 'currency' => 'EUR'),
			'discountByRate' => array(),
			'discountPercent' => null,
			'taxes' => array(array('name' => 'VAT', 'rate' => '19.00', 'taxable' => '2800.00', 'amount' => '532.00', 'kind' => 'primary')),
			'taxPlace' => array('taxationCountry' => 'AT', 'deliveryCountry' => 'AT', 'oss' => false, 'exemptionId' => null, 'exemptionCertificate' => null),
			'payment' => array('providerKey' => $paid ? 'stripe' : null, 'transactionId' => $paid ? 'pi_EXAMPLE0000000000' : null),
			'storeApproval' => null,
			'placedByAgent' => null,
			'source' => 'native',
			'createdAt' => '2026-11-24T09:10:00Z',
			'updatedAt' => '2026-11-24T09:15:02Z',
		);
	}

	// ---------------------------------------------------------------------------------------------
	// The field tables of the page
	// ---------------------------------------------------------------------------------------------

	/**
	 * A schema as rows, one per field, nested fields with their path (lines[].unitPrice.net).
	 *
	 * @param array  $schema
	 * @param array  $components The document's components.schemas
	 * @param string $prefix
	 * @param array  $flags      What the parent passes on: partnerOnly, unreleased
	 * @return array[] {path, type, description, nullable, required, partnerOnly, unreleased, ref (the named shape, not expanded)}
	 */
	public static function getFieldRows(array $schema, array $components, $prefix = '', array $flags = array()) {

		$rows = array();
		$schema = self::resolve($schema, $components);
		$required = isset($schema['required']) ? $schema['required'] : array();

		foreach ((isset($schema['properties']) ? $schema['properties'] : array()) as $name => $property) {

			$resolved = self::resolve($property, $components);
			$ref = self::refName($property);
			$path = ($prefix === '') ? $name : $prefix.'.'.$name;
			$rowFlags = array(
				'partnerOnly' => !empty($flags['partnerOnly']) || !empty($property[self::X_PARTNER_ONLY]),
				'unreleased' => !empty($flags['unreleased']) || !empty($property[self::X_UNRELEASED_ABSENT]),
			);

			$rows[] = array(
				'path' => $path,
				'type' => self::describeType($resolved),
				'nullable' => self::isNullable($resolved),
				'required' => in_array($name, $required, true),
				// The marks are columns of the table: their notes come off the words.
				'description' => str_replace(array(self::NOTE_PARTNER_ONLY, self::NOTE_UNRELEASED), '', isset($property['description']) ? (string) $property['description'] : (isset($resolved['description']) ? (string) $resolved['description'] : '')),
				'partnerOnly' => !empty($property[self::X_PARTNER_ONLY]),
				'unreleased' => !empty($property[self::X_UNRELEASED_ABSENT]),
				'ref' => $ref,
			);

			// A named shape (Money, a party, an address, the quote) has a table of its own.
			if ($ref !== '') {
				continue;
			}

			$object = self::objectOf($resolved, $components);
			if ($object !== null) {
				$rows = array_merge($rows, self::getFieldRows($object, $components, $path, $rowFlags));
			}

			$items = self::itemsOf($resolved, $components);
			if ($items !== null) {
				$rows = array_merge($rows, self::getFieldRows($items, $components, $path.'[]', $rowFlags));
			}
		}

		return $rows;
	}

	/**
	 * @param array $schema
	 * @return string The component a property names ($ref, or a oneOf of a $ref and null), '' for none
	 */
	public static function refName(array $schema) {
		if (isset($schema['$ref'])) {
			return substr((string) $schema['$ref'], strlen('#/components/schemas/'));
		}
		if (isset($schema['oneOf']) && is_array($schema['oneOf'])) {
			foreach ($schema['oneOf'] as $branch) {
				if (isset($branch['$ref'])) {
					return substr((string) $branch['$ref'], strlen('#/components/schemas/'));
				}
			}
		}
		return '';
	}

	/**
	 * @param array $schema
	 * @param array $components
	 * @return array The schema behind a $ref, or the non-null branch of a oneOf with null
	 */
	protected static function resolve(array $schema, array $components) {

		if (isset($schema['$ref'])) {
			$name = substr((string) $schema['$ref'], strlen('#/components/schemas/'));
			return isset($components[$name]) ? self::resolve($components[$name], $components) : $schema;
		}

		if (isset($schema['oneOf']) && is_array($schema['oneOf'])) {
			foreach ($schema['oneOf'] as $branch) {
				if (!(isset($branch['type']) && $branch['type'] === 'null')) {
					$resolved = self::resolve($branch, $components);
					$resolved['x-cbx-nullable'] = true;
					return $resolved;
				}
			}
		}

		return $schema;
	}

	/**
	 * @param array $schema Resolved
	 * @param array $components
	 * @return array|null The schema if it is an object with properties
	 */
	protected static function objectOf(array $schema, array $components) {
		return !empty($schema['properties']) ? $schema : null;
	}

	/**
	 * @param array $schema Resolved
	 * @param array $components
	 * @return array|null The item schema of an array of objects
	 */
	protected static function itemsOf(array $schema, array $components) {
		if (!isset($schema['items']) || !is_array($schema['items'])) {
			return null;
		}
		$items = self::resolve($schema['items'], $components);
		return !empty($items['properties']) ? $items : null;
	}

	/**
	 * @param array $schema Resolved
	 * @return string e.g. "string (date-time)", "Money", "array of objects"
	 */
	protected static function describeType(array $schema) {

		if (isset($schema['const'])) {
			return 'string, always "'.$schema['const'].'"';
		}

		if (isset($schema['title']) && in_array($schema['title'], array('Money', 'Party reference', 'Address on a document'), true)) {
			return $schema['title'];
		}

		$types = isset($schema['type']) ? (array) $schema['type'] : array();
		$types = array_values(array_diff($types, array('null')));

		if (!$types) {
			if (isset($schema['properties'])) {
				return 'object';
			}
			return isset($schema['type']) ? 'null' : 'any';
		}

		$type = $types[0];

		if ($type === 'array') {
			$items = isset($schema['items']) ? $schema['items'] : array();
			return (!empty($items['properties']) || (isset($items['type']) && $items['type'] === 'object')) ? 'array of objects' : 'array';
		}

		if ($type === 'string' && isset($schema['pattern']) && strpos((string) $schema['pattern'], '\\.') !== false) {
			return 'decimal string';
		}

		if ($type === 'string' && isset($schema['format'])) {
			return 'string ('.$schema['format'].')';
		}

		if (isset($schema['enum'])) {
			$values = array_values(array_filter($schema['enum'], function ($value) {
				return $value !== null;
			}));
			return 'one of: '.implode(', ', $values);
		}

		return $type;
	}

	/**
	 * @param array $schema Resolved
	 * @return bool
	 */
	protected static function isNullable(array $schema) {
		if (!empty($schema['x-cbx-nullable'])) {
			return true;
		}
		return isset($schema['type']) && is_array($schema['type']) && in_array('null', $schema['type'], true);
	}

	// ---------------------------------------------------------------------------------------------
	// The samples
	// ---------------------------------------------------------------------------------------------

	/**
	 * A complete receiver that checks the signature - shown on the page and in the account's fold,
	 * and run by the suite against a real delivery.
	 *
	 * @param string $language php|node
	 * @return string
	 */
	public static function getSample($language) {
		$file = ($language === 'node') ? 'receiver.mjs.txt' : 'receiver.php.txt';
		$path = KenedoPlatform::p()->getComponentDir('com_configbox').'/views/webhookdocs/samples/'.$file;
		return is_file($path) ? (string) file_get_contents($path) : '';
	}

	// ---------------------------------------------------------------------------------------------
	// The page
	// ---------------------------------------------------------------------------------------------

	/**
	 * The page: view `webhookdocs`, each part overridable in customization/templates/webhookdocs/.
	 *
	 * @return string A whole HTML document
	 */
	public static function renderPage() {
		$view = KenedoView::getView('ConfigboxViewWebhookdocs');
		$view->prepareTemplateVars();
		return $view->getViewOutput('default');
	}

	// ---------------------------------------------------------------------------------------------
	// The OpenAPI document
	// ---------------------------------------------------------------------------------------------

	/**
	 * The /v1/my paths a receiver uses: who the key acts as, the quotes and orders to read the current
	 * state, the webhooks to manage.
	 *
	 * @return array path => operations
	 */
	protected static function getMyPaths() {

		$keep = array('/v1/my', '/v1/my/quotes', '/v1/my/quotes/{id}', '/v1/my/orders', '/v1/my/orders/{id}', '/v1/my/webhooks', '/v1/my/webhooks/{id}', '/v1/my/webhooks/{id}/test');
		$paths = array_intersect_key(self::buildAccountPaths(), array_flip($keep));

		// The quote and the order as the person gets them.
		$json = json_encode($paths, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$json = str_replace(
			array('"#/components/schemas/'.self::getResourceSchemaName('quote').'"', '"#/components/schemas/'.self::getResourceSchemaName('order').'"'),
			array('"#/components/schemas/'.self::SCHEMA_QUOTE.'"', '"#/components/schemas/'.self::SCHEMA_ORDER.'"'),
			$json
		);

		return json_decode($json, true);
	}

	/**
	 * The whole document: OpenAPI 3.1 with the customer events as `webhooks` and the /v1/my paths.
	 *
	 * @return array
	 */
	public static function buildWebhookDocument() {

		$storeName = self::getStoreName();
		$facts = self::getDeliveryFacts();

		$webhooks = array();
		foreach (self::getEvents() as $key => $event) {
			$description = $event['when'];
			if ($event['partnerOnly']) {
				$description = 'Sales partners only. '.$description;
			}
			$webhooks[$key] = array('post' => array(
				'tags' => array('Webhooks'),
				'summary' => $event['label'],
				'description' => $description,
				'operationId' => 'customerWebhook'.str_replace(' ', '', ucwords(str_replace(array('.', '_'), ' ', $key))),
				'requestBody' => array('required' => true, 'content' => array('application/json' => array(
					'schema' => self::getEnvelopeSchema($event),
					'examples' => array('default' => array('summary' => 'Made-up data', 'value' => $event['example'])),
				))),
				'responses' => array(
					'2XX' => array('description' => 'Taken. Any 2xx within '.$facts['timeout'].' seconds; the body of the answer is not read.'),
					'default' => array('description' => 'Anything else - another status, a redirect (not followed), no answer within '.$facts['timeout'].' seconds - is a failed attempt, tried again after '.implode(', ', $facts['retries']).'.'),
				),
			) + ($event['partnerOnly'] ? array(self::X_PARTNER_ONLY => true) : array()));
		}

		$paths = self::getMyPaths();

		// Every component the paths and the webhooks name, and what those name in turn.
		$pool = array_merge(
			self::buildEnvelopeSchemas(),
			self::buildResourceSchemas(),
			array(self::SCHEMA_QUOTE => self::getResourceSchema('quote'), self::SCHEMA_ORDER => self::getResourceSchema('order'))
		);
		$components = array(
			'securitySchemes' => array(
				'bearerAuth' => array(
					'type' => 'http',
					'scheme' => 'bearer',
					'description' => 'An API key you made in your account (tab AI agents, API keys), sent as `Authorization: Bearer <key>`. Reading needs a key that may read your account; setting up, changing and deleting webhooks needs `account:manage` (the presets "Configure products and request quotes", "Order - within the limits" and "Keep my customers in sync").',
				),
			),
			'schemas' => array(),
			'parameters' => array(),
			'responses' => array(),
		);
		$sources = array('schemas' => $pool, 'parameters' => self::buildCommonParameters(), 'responses' => self::buildCommonResponses());

		$queue = array($paths, $webhooks);
		while ($queue) {
			$node = array_shift($queue);
			preg_match_all('#"\\#/components/(schemas|parameters|responses)/([A-Za-z0-9_]+)"#', json_encode($node, JSON_UNESCAPED_SLASHES), $matches, PREG_SET_ORDER);
			foreach ($matches as $match) {
				list(, $section, $name) = $match;
				if (!isset($components[$section][$name]) && isset($sources[$section][$name])) {
					$components[$section][$name] = $sources[$section][$name];
					$queue[] = $sources[$section][$name];
				}
			}
		}

		// The shared shapes speak of the store's endpoints; a customer's key reaches the /my ones only.
		if (isset($components['schemas']['PartyRef'])) {
			$components['schemas']['PartyRef']['description'] = 'A person or organization as the document names it.';
		}

		foreach (array('schemas', 'parameters', 'responses') as $section) {
			ksort($components[$section]);
			if (!$components[$section]) {
				unset($components[$section]);
			}
		}

		$document = array(
			'openapi' => '3.1.0',
			'info' => array(
				'title' => ($storeName !== '' ? $storeName.' - ' : '').'Webhooks for customers and sales partners',
				'version' => 'v1',
				'summary' => 'What the software of a customer or a sales partner receives from this shop, how it answers, and the endpoints it uses with an API key.',
				'description' => 'The events a webhook set up in a customer account or a sales partner\'s account can receive (`webhooks`), and the /v1/my endpoints to read the current state and to manage the webhooks (`paths`). Each delivery is a signed POST; answer any 2xx within '.$facts['timeout'].' seconds. The page '.self::getPageUrl().' explains it all, with samples.',
				'x-cbx-application-version' => (string) KenedoPlatform::p()->getApplicationVersion(),
			),
			'servers' => self::buildServers(),
			'tags' => array(
				array('name' => 'Webhooks', 'description' => 'What a webhook of yours receives, one entry per event.'),
				array('name' => 'My account', 'description' => 'Read the current state of a quote or order, and manage your webhooks, with an API key from your account.'),
			),
			'security' => array(array('bearerAuth' => array())),
			'paths' => $paths,
			'webhooks' => $webhooks,
			'components' => $components,
			'externalDocs' => array('description' => 'How to set webhooks up in your account', 'url' => self::GUIDE_URL),
		);

		// A store adds a note, an example or a field of its own here; the page reads the same document.
		KenedoObserver::triggerEvent('onConfigboxGetCustomerWebhookDocument', array(&$document));

		return $document;
	}

}
