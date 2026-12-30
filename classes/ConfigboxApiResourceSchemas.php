<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The JSON Schema (2020-12) of every commerce representation, declared once.
 *
 * `configbox:generate-types` writes each to generated/schemas/resources/<type>.json and the
 * TypeScript declarations to generated/js/resources.d.ts; the REST surface serves the files under
 * /cbx-api/v1/schemas/resources/<type>.json; the OpenAPI document inlines them as `<Type>Resource`
 * components and the webhook payloads reference those. A mapped resource's schema is derived from
 * its `fields` declaration in ConfigboxApiResources - the same declaration its serializer reads - so
 * the two cannot disagree; a composed resource's schema is written out here next to its siblings.
 *
 * Shared shapes (Money, PartyRef, AddressSnapshot) live in `$defs` of each file and are referenced as
 * `#/$defs/<Name>`; the OpenAPI document turns those into `#/components/schemas/<Name>`.
 */
class ConfigboxApiResourceSchemas {

	/**
	 * The root every CBX schema `$id` is built on: `resources/<type>.json` here, and the entity schemas'
	 * `read/<entity>.json` / `write/<entity>.json` (ConfigboxTypeGenerator), which also name it in their
	 * `readSchema` and foreign-key `schema` references. Identifiers, not addresses anyone fetches.
	 */
	const SCHEMA_ROOT_ID = 'https://www.cbx-configurator.com/schemas/cbx/';

	const SCHEMA_BASE_ID = self::SCHEMA_ROOT_ID.'resources/';

	/**
	 * Every resource's schema, by type.
	 *
	 * @return array<string, array>
	 */
	public static function getSchemas() {

		$schemas = array();

		foreach (ConfigboxApiResources::getResources() as $type => $resource) {
			$schemas[$type] = self::getSchema($type);
		}

		return $schemas;

	}

	/**
	 * One resource's schema, complete with `$schema`, `$id` and `$defs`.
	 *
	 * @param string $type
	 * @return array
	 */
	public static function getSchema($type) {

		$resource = ConfigboxApiResources::getResource($type);

		if (!empty($resource['schema'])) {
			$body = call_user_func(array(__CLASS__, $resource['schema']));
		}
		else {
			$body = self::fromFields($resource['fields']);
		}

		$schema = array(
			'$schema' => 'https://json-schema.org/draft/2020-12/schema',
			'$id' => self::SCHEMA_BASE_ID.$type.'.json',
			'title' => $resource['label'],
			'description' => $resource['description'],
			'type' => 'object',
		) + $body + array('additionalProperties' => false);

		$used = self::usedDefs($schema);

		if ($used) {
			$defs = self::getSharedDefinitions();
			$schema['$defs'] = array();
			foreach ($used as $name) {
				$schema['$defs'][$name] = $defs[$name];
			}
		}

		return $schema;

	}

	/**
	 * The shapes several resources share.
	 *
	 * @return array<string, array>
	 */
	public static function getSharedDefinitions() {

		return array(
			'Money' => array(
				'type' => 'object',
				'title' => 'Money',
				'description' => 'An amount in a currency, as decimal strings - never a JSON number. gross and tax are null where only the net is known.',
				'required' => array('net', 'gross', 'tax', 'currency'),
				'additionalProperties' => false,
				'properties' => array(
					'net' => self::dec('Net amount.'),
					'gross' => self::dec('Gross amount (net plus tax), or null where it is not known.'),
					'tax' => self::dec('gross minus net, or null.'),
					'currency' => self::str('ISO 4217 code.', false),
				),
			),
			'PartyRef' => array(
				'type' => 'object',
				'title' => 'Party reference',
				'description' => 'A person or organization as another resource names it. The whole party is GET /commerce/parties/{id}.',
				'required' => array('id', 'kind', 'name', 'email', 'phone', 'taxId', 'companyId'),
				'additionalProperties' => false,
				'properties' => array(
					'id' => self::int('The party\'s id.', false),
					'kind' => self::enum(ConfigboxCommerceEnums::keys('partyKind'), 'person or organization.', false),
					'name' => self::str('The name shown for the party.', false),
					'email' => self::str('E-mail address - the party\'s own, or its shop account\'s.'),
					'phone' => self::str('Phone number.'),
					'taxId' => self::str('Tax / VAT number.'),
					'companyId' => self::int('The company the party belongs to (or is), if any.'),
				),
			),
			'AddressSnapshot' => array(
				'type' => 'object',
				'title' => 'Address on a document',
				'description' => 'The address as it was frozen onto the document. Changing the address later does not change it.',
				'required' => array('addressId', 'recipientName', 'organization', 'phone', 'email', 'line1', 'line2', 'postalCode', 'city', 'countryCode', 'subdivisionCode', 'taxId', 'taxIdType'),
				'additionalProperties' => false,
				'properties' => array(
					'addressId' => self::int('The address record it was copied from.'),
					'recipientName' => self::str('Recipient.'),
					'organization' => self::str('Company line.'),
					'phone' => self::str('Phone.'),
					'email' => self::str('E-mail.'),
					'line1' => self::str('Street and number.'),
					'line2' => self::str('Second line.'),
					'postalCode' => self::str('Postal code.'),
					'city' => self::str('City.'),
					'countryCode' => self::str('ISO 3166-1 alpha-2.'),
					'subdivisionCode' => self::str('ISO 3166-2 state or province.'),
					'taxId' => self::str('Tax / VAT number.'),
					'taxIdType' => self::str('Which kind of number taxId is.'),
				),
			),
		);

	}

	/**
	 * The `$defs` names a schema references.
	 *
	 * @param array $schema
	 * @return string[]
	 */
	protected static function usedDefs(array $schema) {
		$json = json_encode($schema);
		$used = array();
		foreach (array_keys(self::getSharedDefinitions()) as $name) {
			if (strpos($json, '"#\/$defs\/'.$name.'"') !== false) {
				$used[] = $name;
			}
		}
		return $used;
	}

	// =============================================================================================
	// Builders
	// =============================================================================================

	protected static function nullable($type, $nullable) {
		return $nullable ? array($type, 'null') : $type;
	}

	public static function int($description, $nullable = true) {
		return array('type' => self::nullable('integer', $nullable), 'description' => $description);
	}

	public static function str($description, $nullable = true) {
		return array('type' => self::nullable('string', $nullable), 'description' => $description);
	}

	public static function bool($description) {
		return array('type' => 'boolean', 'description' => $description);
	}

	public static function dec($description, $nullable = true) {
		return array('type' => self::nullable('string', $nullable), 'pattern' => '^-?[0-9]+\\.[0-9]+$', 'description' => $description.' A decimal string.');
	}

	public static function dateTime($description) {
		return array('type' => array('string', 'null'), 'format' => 'date-time', 'description' => $description.' ISO 8601, UTC.');
	}

	public static function date($description) {
		return array('type' => array('string', 'null'), 'format' => 'date', 'description' => $description.' YYYY-MM-DD.');
	}

	public static function enum(array $values, $description, $nullable = true) {
		$out = array('type' => self::nullable('string', $nullable), 'enum' => $values, 'description' => $description);
		if ($nullable) {
			$out['enum'][] = null;
		}
		return $out;
	}

	public static function ref($name, $description, $nullable = true) {
		if ($nullable) {
			return array('description' => $description, 'oneOf' => array(array('$ref' => '#/$defs/'.$name), array('type' => 'null')));
		}
		return array('description' => $description, '$ref' => '#/$defs/'.$name);
	}

	public static function obj(array $properties, $description, $nullable = false) {
		return array(
			'type' => self::nullable('object', $nullable),
			'description' => $description,
			'required' => array_keys($properties),
			'additionalProperties' => false,
			'properties' => $properties,
		);
	}

	public static function arr(array $items, $description) {
		return array('type' => 'array', 'description' => $description, 'items' => $items);
	}

	/**
	 * @param array $properties
	 * @return array {required, properties}
	 */
	protected static function body(array $properties) {
		return array('required' => array_keys($properties), 'properties' => $properties);
	}

	/**
	 * A mapped resource's schema, from the same declaration its serializer reads.
	 *
	 * @param array $fields
	 * @return array
	 */
	public static function fromFields(array $fields) {

		$properties = array();

		foreach ($fields as $key => $field) {
			$properties[$key] = self::fieldSchema($field);
		}

		return self::body($properties);

	}

	/**
	 * @param array $field [column, type, description, ...]
	 * @return array
	 */
	public static function fieldSchema(array $field) {

		$nullable = empty($field['nn']);
		$description = $field[2];

		switch ($field[1]) {
			case 'int':
				return self::int($description, $nullable);
			case 'decimal':
			case 'percent':
				return self::dec($description);
			case 'bool':
				return self::bool($description);
			case 'datetime':
				return self::dateTime($description);
			case 'date':
				return self::date($description);
			case 'enum':
				return self::enum($field['enum'], $description, $nullable);
			default:
				return self::str($description, $nullable);
		}

	}

	// =============================================================================================
	// The composed resources
	// =============================================================================================

	/**
	 * @return array
	 */
	protected static function documentLine() {

		return self::obj(array(
			'id' => self::int('The line\'s id.', false),
			'productId' => self::int('The product, if it still exists.'),
			'title' => self::str('The product title, frozen with the line.', false),
			'sku' => self::str('The product\'s SKU, frozen with the line.', false),
			'configurationCode' => self::str('The configuration code, made by the product\'s generator (`configuration_code_generator`) and frozen with the line. NULL when the product has none or it could not be made.'),
			'quantity' => self::int('How many.', false),
			'unitPrice' => self::ref('Money', 'Price of one unit - an override by the store if there is one.'),
			'lineTotal' => self::ref('Money', 'The line total, net and with its tax.'),
			'taxRate' => self::dec('The tax rate in percent, frozen with the line.'),
			'taxStatus' => self::str('taxable, exempt, reverse, zero or nontaxable.'),
			'priceOverridden' => self::bool('Whether the store changed the calculated unit price. Store readers only - a customer or partner key does not get it.'),
			'overrideReason' => self::str('Why it was changed. Store readers only.'),
			'prices' => self::obj(array(
				'list' => self::layerSchema('The list price: what the product calculated when the line was made - kept whatever prices follow.', false),
				'approver' => self::layerSchema('The store\'s own price, set by a pricer, an approver or an administrator; null while the line is at its list price. `unitPrice` / `lineTotal` are this price where it is set.', true, array(
					'setById' => self::int('The back-office user who set it; null from an API key or the CLI.'),
					'setBy' => self::str('Their name.'),
					'setAt' => self::dateTime('When it was set.'),
					'belowList' => self::bool('Whether this price is below the list price - allowed for the store, and warned about when it is saved.'),
					'belowListBy' => self::dec('How much below the list price, per unit; null when it is not below it.'),
				)),
				'partner' => self::layerSchema('What the sales partner charges its customer; null where it set no price. Never below the list price, nor below the store\'s price where that is higher.', true, array(
					'enteredUnitNet' => self::dec('The unit price the partner entered (the layer\'s unitNet is never below the store\'s).'),
					'setByPartyId' => self::int('The partner\'s person who set it.'),
					'setAt' => self::dateTime('When it was set.'),
				)),
			), 'The line\'s three prices, for store readers only (back-office tokens, webhooks): a customer or partner key gets none of this.', true),
			'partner' => self::obj(array(
				'commissionPercent' => self::dec('Commission percentage frozen onto the line.'),
				'commission' => self::ref('Money', 'Commission earned on the line (net).'),
				'overagePercent' => self::dec('The partner\'s share of the overage, in percent.'),
				'overage' => self::ref('Money', 'The partner\'s share of what it charges above the store\'s price (net).'),
				'partnerUnitPriceNet' => self::dec('The unit price the partner charges its own customer, net.'),
			), 'What the sales partner earns on this line; null on documents without a partner.', true),
			'selections' => self::arr(self::obj(array(
				'questionId' => self::int('The question.'),
				'answerId' => self::int('The answer chosen, for a question with answers.'),
				'question' => self::str('The question\'s title, frozen with the line.', false),
				'value' => self::str('The answer or the value entered, as shown on the document.', false),
				'price' => self::ref('Money', 'What this selection added to the unit price, or null.'),
				'shown' => self::bool('Whether documents and the customer see this selection (false for internal ones).'),
			), 'One question of the configuration and what was chosen.'), 'What was configured on the line.'),
			'updatedAt' => self::dateTime('When the line last changed.'),
		), 'One line of the document.');

	}

	/**
	 * One price layer of a line (ConfigboxLinePrices).
	 *
	 * @param string $description
	 * @param bool   $nullable
	 * @param array  $extra
	 * @return array
	 */
	protected static function layerSchema($description, $nullable, array $extra = array()) {
		return self::obj(array(
			'unitNet' => self::dec('Unit price, net.', false),
			'net' => self::dec('Line total, net.', false),
			'tax' => self::dec('Tax on the line total at the line\'s rate.', false),
			'gross' => self::dec('Line total with tax.', false),
		) + $extra, $description, $nullable);
	}

	/**
	 * @return array
	 */
	protected static function taxesSchema() {
		return self::arr(self::obj(array(
			'name' => self::str('The tax\'s name frozen with the rate (e.g. VAT), or null.'),
			'rate' => self::dec('Rate in percent.', false),
			'taxable' => self::dec('Net amount taxed at this rate, in the document\'s currency.', false),
			'amount' => self::dec('Tax at this rate, in the document\'s currency.', false),
			'kind' => self::enum(array('primary', 'secondary'), 'primary: the tax of the rate (VAT, GST, HST ...); secondary: a second tax the place charges besides it (PST, QST, RST ...) - each its own entry with its own name and rate. A combined rate without a second tax is one primary entry.', false),
		), 'Tax at one rate.'), 'The tax per rate, from the document\'s frozen rates - a rate made of two taxes (GST 5 % + PST 7 %) as two entries. Empty for a tax-free document.');
	}

	/**
	 * @return array
	 */
	protected static function taxPlaceSchema() {
		return self::obj(array(
			'taxationCountry' => self::str('ISO code of the country whose tax rate was charged - the store\'s own for a sale to a consumer in another EU country while the One-Stop Shop does not apply; null where no tax is due or for documents made before 3.8.406.'),
			'deliveryCountry' => self::str('ISO code of the delivery country (XI for Northern Ireland), or null.'),
			'oss' => self::bool('Taxed at another EU member state\'s rate under the One-Stop Shop - declared in the store\'s OSS return.'),
			'exemptionId' => self::int('The customer\'s tax exemption the document was made with, or null.'),
			'exemptionCertificate' => self::str('Its certificate number as it was when the document was made, or null.'),
		), 'Where the document is taxed, and the customer\'s tax exemption.', false);
	}

	/**
	 * @return array
	 */
	protected static function discountByRateSchema() {
		return self::arr(self::obj(array(
			'rate' => self::dec('Rate in percent.', false),
			'discount' => self::dec('The share of the discount on this rate (net, positive), in the document\'s currency.', false),
			'tax' => self::dec('What that share takes off the tax at this rate (positive).', false),
		), 'The discount\'s share on one tax rate.'), 'A discount on the whole document split over its tax rates by each rate\'s share of the net total, rounded to the cent with the remainder on the largest share - the shares add up to `discount` exactly. `taxes` already shows each rate after its share. Empty without a discount.');
	}

	/**
	 * @return array
	 */
	protected static function partnerSchema() {
		return self::obj(array(
			'commission' => self::ref('Money', 'Commission the sales partner earns on the document (net).'),
			'overage' => self::ref('Money', 'Its share of what it charges its customer above the store\'s price (net).'),
			'deducted' => self::ref('Money', 'What refunds of the order took back from the commission and the overage share (net, positive), where the store deducts it (setting `partner_refund_deduction`); zero otherwise and for a quote.'),
			'partnerTotalNet' => self::dec('Net total at the prices the partner charges its own customer, or null.'),
			'partnerTotalTax' => self::dec('The tax on that total, or null.'),
			'partnerTotalGross' => self::dec('That total with tax, or null.'),
		), 'What the sales partner that raised the document earns; null without a partner.', true);
	}

	/**
	 * The sales partner's deal on a quote (Commerce2DealService::project) - CRM-shaped: see
	 * docs/technical/com_configbox_deal_pipeline.md for the mapping to Pipedrive and Salesforce.
	 *
	 * @return array
	 */
	protected static function dealSchema() {
		return self::obj(array(
			'status' => self::enum(array('open', 'won', 'lost'), 'open, won or lost - the partner\'s sales outcome, apart from the quote\'s own status. Pipedrive status; Salesforce IsWon / IsClosed.', false),
			'isWon' => self::bool('status is won (Salesforce IsWon).'),
			'isClosed' => self::bool('status is won or lost (Salesforce IsClosed).'),
			'stageId' => self::int('The stage (entity deal-stage) the deal is in; null when its stage was deleted. Pipedrive stage_id.'),
			'stageKey' => self::str('The stage\'s stable key, e.g. negotiation - for mapping to a CRM\'s stages. Salesforce StageName.'),
			'stageName' => self::str('The stage\'s title in the reader\'s language.'),
			'stagePosition' => self::int('1 for the first stage of the pipeline, and so on.'),
			'probability' => self::int('Win probability in percent, 0 to 100: the stage\'s default, 100 when won, 0 when lost. Salesforce Probability, Pipedrive probability.'),
			'value' => self::dec('What the partner\'s customer pays, net: the partner\'s prices where it set them, else the store\'s. Pipedrive value, Salesforce Amount.'),
			'currency' => self::str('ISO 4217 code of value - the quote\'s currency.'),
			'expectedCloseDate' => self::date('When the partner expects to close the deal, or null. Pipedrive expected_close_date, Salesforce CloseDate.'),
			'lostReason' => self::str('Why a lost deal was lost, as the partner wrote it. Pipedrive lost_reason.'),
			'stageChangedAt' => self::dateTime('When the deal last moved to another stage (Pipedrive stage_change_time).'),
			'wonAt' => self::dateTime('When it was won (Pipedrive won_time).'),
			'lostAt' => self::dateTime('When it was lost (Pipedrive lost_time).'),
			'closedAt' => self::dateTime('When it was won or lost (Pipedrive close_time).'),
		), 'The sales partner\'s deal on its quote - its sales tracking towards its customer, separate from the quote\'s status. Null for a quote no sales partner raised; served to the store and that partner only. Changed with the action deal.', true);
	}

	/**
	 * @return array
	 */
	protected static function storeApprovalSchema() {
		return self::obj(array(
			'status' => self::str('pending, approved or declined.', false),
			'requestedAt' => self::dateTime('When the agent\'s order was submitted.'),
			'decidedAt' => self::dateTime('When the store decided.'),
			'decidedById' => self::int('The back-office user who decided.'),
			'note' => self::str('The store\'s message to the customer.'),
		), 'The store\'s approval of an order an AI agent placed; null when the store holds nothing.', true);
	}

	/**
	 * @return array
	 */
	protected static function quote() {

		return self::body(array(
			'id' => self::int('The quote\'s id.', false),
			'number' => self::str('The quote number the customer sees.', false),
			'status' => self::enum(ConfigboxCommerceEnums::keys('quoteStatus'), 'requested (Price requested - manual pricing, the store has not set the prices yet), draft, sent (Awaiting acceptance - prices released, ready to accept), accepted, declined, expired, converted.', false),
			'pricingMode' => self::enum(ConfigboxCommerceEnums::keys('quotePricingMode'), 'auto (calculated when raised) or on_request (the store releases the prices).', false),
			'pricesReleased' => self::bool('Whether the buyer may see the prices.'),
			'validUntil' => self::date('Last day the quote can be accepted, or null.'),
			'expired' => self::bool('Whether the quote ran out: validUntil (a day in the store\'s time zone) has passed, it was not ordered, and no acceptance from within its validity waits on an approval. An expired quote cannot be accepted, only copied into a new quote.'),
			'acceptable' => self::bool('Whether the quote can be accepted right now.'),
			'currency' => self::str('ISO 4217 code of every amount in the quote, frozen with it. Writable (PATCH, as `currency` or `currencyId`) only while the quote is a draft; otherwise 422.', false),
			'currencyId' => self::int('ID of the currency (GET /currencies). Null only for an old quote whose code the store has no currency for.'),
			'currencyRate' => self::dec('The currency\'s rate against the base currency when the quote was made (amount = base amount x rate); null for an old quote in another currency, whose rate was not recorded.'),
			'customerReference' => self::str('The buyer\'s own reference, typically a purchase order number.'),
			'costCenter' => self::str('The cost centre the buyer books the purchase to.'),
			'buyerNote' => self::str('What the buyer wrote when raising the quote.'),
			'author' => self::ref('PartyRef', 'Who raised the quote.'),
			'customer' => self::ref('PartyRef', 'Who the quote is for.'),
			'createdById' => self::int('The party that created the record, if different from the author (an assistant acting for them).'),
			'handedOverFromId' => self::int('The member of a buying company who made this record, when a company administrator took them out of the company account and the record went to that administrator (author, and customer where it was the member); null otherwise.'),
			'handedOverAt' => self::dateTime('When the record was handed over to the company administrator; null when it never was.'),
			'customerUndisclosed' => self::bool('A sales partner raised it for a customer of its own without naming them.'),
			'salesPartnerId' => self::int('The sales partner (a company id) that raised it for a customer, or null.'),
			'billingAddress' => self::ref('AddressSnapshot', 'Billing address frozen onto the quote.'),
			'shippingAddress' => self::ref('AddressSnapshot', 'Delivery address frozen onto the quote.'),
			'lines' => self::arr(self::documentLine(), 'The quote\'s lines, in order.'),
			'total' => self::ref('Money', 'Net and gross total.'),
			'listTotal' => self::ref('Money', 'The lines at their list prices (what the products calculated), before any discount. Store readers only.'),
			'discount' => self::ref('Money', 'Total reduction across the quote (net). `total` is after it.'),
			'discountByRate' => self::discountByRateSchema(),
			'discountPercent' => self::dec('The quote\'s own discount in percent of the lines\' net, or null. `discount` is this plus any customer-group discount from the cart. Set with the action line-prices.'),
			'discountReason' => self::str('Why the discount was granted.'),
			'taxes' => self::taxesSchema(),
			'taxPlace' => self::taxPlaceSchema(),
			'partner' => self::partnerSchema(),
			'deal' => self::dealSchema(),
			'approval' => self::obj(array(
				'status' => self::str('pending, approved or declined.', false),
				'reason' => self::str('Which limit the order is above: order_limit, month_limit, connection_limit, connection_month_limit.'),
				'limit' => self::ref('Money', 'The limit it is above (net).'),
				'note' => self::str('What the buyer wrote to the approvers.'),
				'requestedAt' => self::dateTime('When the approval was asked for.'),
				'requestedBy' => self::ref('PartyRef', 'The buyer who asked.'),
				'decidedAt' => self::dateTime('When it was decided.'),
				'decidedBy' => self::ref('PartyRef', 'The colleague who decided.'),
				'decisionNote' => self::str('What the approver wrote.'),
			), 'A colleague\'s approval of an order above the buyer\'s limit; null when none was asked.', true),
			'storeApproval' => self::storeApprovalSchema(),
			'placedByAgent' => self::str('The AI agent that placed it, as the connection named itself; null for a person.'),
			'orderId' => self::int('The order the quote became, or null.'),
			'source' => self::enum(ConfigboxCommerceEnums::keys('documentSource'), 'native (made in this store), legacy_import (imported) or punchout (from a purchasing system\'s PunchOut cart or purchase order).', false),
			'releasedAt' => self::dateTime('When the store released the prices.'),
			'releasedById' => self::int('The back-office user who released them.'),
			'releasedBy' => self::str('The name of the person who released them.'),
			'requestedAt' => self::dateTime('When the buyer asked for prices (the last time, after an amendment). Null for a quote priced automatically.'),
			'revision' => self::int('1 for the quote as raised, one more for every amendment the buyer sent after the store returned it.'),
			'storeMessage' => self::str('What the store wrote to the buyer when it declined the request or returned it for changes.'),
			'declinedAt' => self::dateTime('When the store declined the request or returned it for changes.'),
			'declinedById' => self::int('The back-office user who declined or returned it.'),
			'internalNote' => self::str('The store\'s own note on the quote - for the store\'s people only, never shown to the customer or the sales partner. Present for store tokens only.'),
			'internalNoteUpdatedAt' => self::dateTime('When the internal note was last changed.'),
			'internalNoteUpdatedById' => self::int('The back-office user who last changed the internal note.'),
			'createdAt' => self::dateTime('When the quote was raised.'),
			'updatedAt' => self::dateTime('When it last changed.'),
		));

	}

	/**
	 * @return array
	 */
	protected static function order() {

		return self::body(array(
			'id' => self::int('The order\'s id.', false),
			'number' => self::str('The order number the customer sees.', false),
			'status' => self::enum(ConfigboxCommerceEnums::keys('orderStatus'), 'pending, confirmed, partly_shipped (part of it has left), shipped, completed or cancelled.', false),
			'paid' => self::bool('Whether the order is paid.'),
			'paidAt' => self::dateTime('When it was paid.'),
			'currency' => self::str('ISO 4217 code of every amount in the order, fixed when it was placed (a change is refused with 422).', false),
			'currencyId' => self::int('ID of the currency (GET /currencies). Null only for an old order whose code the store has no currency for.'),
			'currencyRate' => self::dec('The currency\'s rate against the base currency when the order was made; null for an old order in another currency.'),
			'customerReference' => self::str('The buyer\'s own reference.'),
			'costCenter' => self::str('The cost centre.'),
			'buyerNote' => self::str('What the buyer wrote.'),
			'author' => self::ref('PartyRef', 'Who placed the order.'),
			'customer' => self::ref('PartyRef', 'Who the order is for.'),
			'createdById' => self::int('The party that created the record, if different from the author.'),
			'handedOverFromId' => self::int('The member of a buying company who made this record, when a company administrator took them out of the company account and the record went to that administrator (author, and customer where it was the member); null otherwise.'),
			'handedOverAt' => self::dateTime('When the record was handed over to the company administrator; null when it never was.'),
			'approvedBy' => self::ref('PartyRef', 'The colleague who approved it, for an order above the buyer\'s limit.'),
			'customerUndisclosed' => self::bool('A sales partner placed it for a customer of its own without naming them.'),
			'salesPartnerId' => self::int('The sales partner (a company id) that placed it, or null.'),
			'billingAddress' => self::ref('AddressSnapshot', 'Billing address.'),
			'shippingAddress' => self::ref('AddressSnapshot', 'Delivery address.'),
			'quoteId' => self::int('The quote it was made from.'),
			'lines' => self::arr(self::documentLine(), 'The order\'s lines - a faithful copy of the quote\'s.'),
			'total' => self::ref('Money', 'Net and gross total.'),
			'listTotal' => self::ref('Money', 'The lines at their list prices, before any discount. Store readers only.'),
			'discount' => self::ref('Money', 'Total reduction (net). `total` is after it.'),
			'discountByRate' => self::discountByRateSchema(),
			'discountPercent' => self::dec('The quote\'s own discount in percent, copied from it, or null.'),
			'taxes' => self::taxesSchema(),
			'taxPlace' => self::taxPlaceSchema(),
			'partner' => self::partnerSchema(),
			'payment' => self::obj(array(
				'providerKey' => self::str('The payment provider that handled it.'),
				'transactionId' => self::str('The provider\'s transaction reference.'),
			), 'How it was paid. The attempts are GET /commerce/payments?filter[orderId]={id}.'),
			'storeApproval' => self::storeApprovalSchema(),
			'placedByAgent' => self::str('The AI agent that placed it; null for a person.'),
			'source' => self::enum(ConfigboxCommerceEnums::keys('documentSource'), 'native (made in this store), legacy_import (imported) or punchout (from a purchasing system\'s PunchOut cart or purchase order).', false),
			'createdAt' => self::dateTime('When the order was made.'),
			'updatedAt' => self::dateTime('When it last changed.'),
		));

	}

	/**
	 * @return array
	 */
	protected static function company() {

		return self::body(array(
			'id' => self::int('The company\'s id.', false),
			'partyId' => self::int('The organization party behind it - what members name as companyPartyId.'),
			'type' => self::enum(array('sales_partner', 'direct_customer'), 'sales_partner (sells on to customers of its own) or direct_customer (buys for itself).', false),
			'status' => self::enum(ConfigboxCommerceEnums::keys('companyStatus'), 'approved (active) or suspended.', false),
			'name' => self::str('Company name.', false),
			'partnerCode' => self::str('The partner code (sales partners).'),
			'email' => self::str('Company e-mail.'),
			'phone' => self::str('Company phone.'),
			'website' => self::str('Website.'),
			'taxId' => self::str('Tax / VAT number.'),
			'registrationNumber' => self::str('Company registration number.'),
			'address' => self::obj(array(
				'line1' => self::str('Street and number.'),
				'line2' => self::str('Second line.'),
				'postalCode' => self::str('Postal code.'),
				'city' => self::str('City.'),
				'countryCode' => self::str('ISO 3166-1 alpha-2.'),
			), 'The company\'s address.'),
			'contact' => self::obj(array(
				'firstName' => self::str('First name.'),
				'lastName' => self::str('Last name.'),
				'role' => self::str('Their role in the company.'),
			), 'The contact person.'),
			'salesRegion' => self::str('Where the partner says it sells (free text; the territories are the store\'s record).'),
			'customerGroupId' => self::int('The customer group the company\'s people get.'),
			'regionalManagerId' => self::int('The regional sales manager who looks after it.'),
			'pricingMode' => self::str('inherit (the store\'s), auto or on_request - how its quotes are priced.', false),
			'mayPlaceOrders' => self::bool('Whether its people may order, not only quote.'),
			'customerDisclosure' => self::str('inherit, optional or required - whether its documents must name the customer.', false),
			'employeeVisibility' => self::str('A sales partner: what its employees (not its supervisors) see - own (the quotes and orders they raised or bought themselves), all (every document of the partner) or inherit (the store setting partner_employee_visibility). Null for other companies.'),
			'preferredCurrencyId' => self::int('The currency (GET /currencies) its people see prices and new quotes in; null for the store\'s default. Writable as an id or as the ISO code in preferredCurrency; only an enabled currency is taken (else 422).'),
			'preferredCurrency' => self::str('ISO 4217 code of preferredCurrencyId.'),
			'commission' => self::obj(array(
				'override' => self::bool('Whether percent replaces the store\'s and the products\' commission.'),
				'percent' => self::dec('Commission percentage.'),
			), 'The company\'s own commission terms.'),
			'overage' => self::obj(array(
				'override' => self::bool('Whether percent replaces the store\'s overage share.'),
				'percent' => self::dec('Overage share percentage.'),
			), 'The company\'s own overage terms.'),
			'territoryIds' => self::arr(array('type' => 'integer'), 'The partner\'s territories (GET /commerce/territories/{id}); empty for a direct customer.'),
			'memberCount' => self::int('How many people belong to it.', false),
			'applicationNote' => self::str('What the company wrote when it applied.'),
			'decisionNote' => self::str('What the store wrote with its last decision (e.g. why it is suspended).'),
			'appliedAt' => self::dateTime('When it applied or was added.'),
			'decidedAt' => self::dateTime('When its status was last decided.'),
			'createdAt' => self::dateTime('When the record was made.'),
			'updatedAt' => self::dateTime('When it last changed.'),
		));

	}

	/**
	 * @return array
	 */
	protected static function member() {

		return self::body(array(
			'id' => self::int('The membership\'s id.', false),
			'companyId' => self::int('The company.'),
			'companyPartyId' => self::int('The company\'s organization party.', false),
			'partyId' => self::int('The person.', false),
			'person' => self::ref('PartyRef', 'The person.'),
			'role' => self::enum(array('buyer', 'approver', 'admin'), 'buyer, approver or admin in a direct-customer company; null for a sales partner\'s people.'),
			'partnerRole' => self::enum(array('employee', 'supervisor'), 'A sales partner\'s person: employee, or supervisor (sees every quote and order of the partner, invites, suspends and takes colleagues out); null in a direct-customer company.'),
			'orderLimitNet' => self::dec('What the person may order alone per order (net); null for no limit.'),
			'orderLimitMonthNet' => self::dec('What the person may order alone per calendar month (net); null for no limit.'),
			'primary' => self::bool('Whether this is the person\'s main company.'),
			'validFrom' => self::dateTime('From when the membership counts.'),
			'validTo' => self::dateTime('Until when it counts; null for open-ended.'),
			'suspendedAt' => self::dateTime('When an administrator of the company (or the store) suspended the person; null while they are active. A suspended person cannot sign in, and their API keys and AI agent connections are refused until the suspension is lifted.'),
			'createdAt' => self::dateTime('When the person was added.'),
			'updatedAt' => self::dateTime('When role or limits last changed.'),
		));

	}

	/**
	 * @return array
	 */
	protected static function party() {

		return self::body(array(
			'id' => self::int('The party\'s id.', false),
			'kind' => self::enum(ConfigboxCommerceEnums::keys('partyKind'), 'person or organization.', false),
			'name' => self::str('The name shown for the party.', false),
			'firstName' => self::str('First name (a person).'),
			'lastName' => self::str('Last name (a person).'),
			'email' => self::str('E-mail - the party\'s own, or its shop account\'s.'),
			'phone' => self::str('Phone.'),
			'taxId' => self::str('Tax / VAT number.'),
			'taxIdType' => self::str('Which kind of number taxId is.'),
			'customerId' => self::int('The shop account (customer) of a party that logs in.'),
			'companyId' => self::int('The company it belongs to (or is).'),
			'ownerPartyId' => self::int('For a sales partner\'s own customer: the partner\'s person who keeps it.'),
			'anonymous' => self::bool('A customer a sales partner keeps to itself.'),
			'preferredCurrencyId' => self::int('The currency (GET /currencies) new quotes for this party are made in - a sales partner quoting for its customer starts in it; null leaves it to the company or the store. Writable as an id or as the ISO code in preferredCurrency; only an enabled currency is taken (else 422).'),
			'preferredCurrency' => self::str('ISO 4217 code of preferredCurrencyId.'),
			'defaultBillingAddressId' => self::int('The address used for billing unless another is chosen.'),
			'defaultShippingAddressId' => self::int('The address used for delivery unless another is chosen.'),
			'createdAt' => self::dateTime('When the party was made.'),
			'updatedAt' => self::dateTime('When it last changed.'),
		));

	}

	/**
	 * @return array
	 */
	protected static function accountRequest() {

		return self::body(array(
			'id' => self::int('The request\'s id.', false),
			'requestType' => self::enum(array('sales_partner', 'direct_customer'), 'sales_partner (to sell on) or direct_customer (a company account to buy with).', false),
			'status' => self::enum(ConfigboxCommerceEnums::keys('salesPartnerEmployeeStatus'), 'pending, approved or rejected.', false),
			'person' => self::ref('PartyRef', 'Who asked.'),
			'companyAsTyped' => self::str('The company name as the person typed it - not the company\'s record.'),
			'companyInfo' => array('type' => 'object', 'description' => 'The other answers of the request form, by field name (informative).'),
			'companyId' => self::int('The company the person belongs to once approved.'),
			'decisionNote' => self::str('What the store wrote with its decision.'),
			'decidedById' => self::int('The back-office user who decided.'),
			'requestedAt' => self::dateTime('When the person asked.'),
			'decidedAt' => self::dateTime('When the store decided.'),
			'createdAt' => self::dateTime('When the record was made.'),
			'updatedAt' => self::dateTime('When it last changed.'),
		));

	}

	/**
	 * @return array
	 */
	protected static function agentRequest() {

		return self::body(array(
			'id' => self::int('The request\'s id.', false),
			'customerId' => self::int('The customer account asking.'),
			'name' => self::str('The customer\'s name.', false),
			'email' => self::str('The customer\'s e-mail.'),
			'company' => self::str('The company they named.'),
			'software' => self::str('Which AI software they want to use.'),
			'purpose' => self::str('What they want it for.', false),
			'intent' => self::str('What the agent should be allowed: browse, quote or order.', false),
			'status' => self::str('pending, approved or declined.', false),
			'language' => self::str('The language they asked in.'),
			'decisionNote' => self::str('What the store wrote with its decision.'),
			'decidedById' => self::int('The back-office user who decided.'),
			'requestedAt' => self::dateTime('When they asked.'),
			'decidedAt' => self::dateTime('When the store decided.'),
		));

	}

	/**
	 * @return array
	 */
	protected static function invitation() {

		return self::body(array(
			'id' => self::int('The invitation\'s id.', false),
			'email' => self::str('Where it was sent.', false),
			'firstName' => self::str('First name.'),
			'lastName' => self::str('Last name.'),
			'language' => self::str('Language of the e-mail and the page.'),
			'kind' => self::str('sales_partner (an employee of a sales partner) or direct_customer (a direct customer, with or without a company).', false),
			'companyId' => self::int('The company the person joins.'),
			'role' => self::str('The role in that company.'),
			'note' => self::str('The personal line in the e-mail.'),
			'status' => self::str('sent, opened, accepted, withdrawn or expired.', false),
			'invitedById' => self::int('The back-office user who invited.'),
			'invitedByName' => self::str('Who invited, as named in the e-mail.'),
			'timesSentAgain' => self::int('How often it was sent again.', false),
			'customerId' => self::int('The shop account it led to.'),
			'existingAccount' => self::bool('The person had an account already and was added right away.'),
			'sentAt' => self::dateTime('When it was (last) sent.'),
			'openedAt' => self::dateTime('When the link was first opened.'),
			'expiresAt' => self::dateTime('Until when the link works.'),
			'acceptedAt' => self::dateTime('When it was accepted.'),
			'withdrawnAt' => self::dateTime('When the store withdrew it.'),
			'createdAt' => self::dateTime('When the invitation was made.'),
			'updatedAt' => self::dateTime('When it last changed.'),
		));

	}

	/**
	 * @return array
	 */
	protected static function checkoutOrder() {

		$address = self::obj(array(
			'company' => self::str('Company.'),
			'firstName' => self::str('First name.'),
			'lastName' => self::str('Last name.'),
			'line1' => self::str('Street and number.'),
			'line2' => self::str('Second line.'),
			'postalCode' => self::str('Postal code.'),
			'city' => self::str('City.'),
			'countryCode' => self::str('ISO 3166-1 alpha-2.'),
			'email' => self::str('E-mail.'),
			'phone' => self::str('Phone.'),
		), 'An address of the order.');

		return self::body(array(
			'id' => self::int('The order\'s id.', false),
			'status' => self::int('The order status id (the store\'s own list of statuses).', false),
			'paid' => self::bool('Whether it is paid.'),
			'paidAt' => self::dateTime('When it was paid.'),
			'comment' => self::str('The customer\'s comment.'),
			'storeId' => self::int('The store it was placed in.', false),
			'customerId' => self::int('The customer account.'),
			'currency' => self::str('ISO 4217 code of the base currency.'),
			'customer' => self::obj(array(
				'billing' => $address,
				'shipping' => $address,
				'vatNumber' => self::str('VAT number.'),
				'language' => self::str('The customer\'s language.'),
			), 'The customer as frozen with the order.'),
			'positions' => self::arr(self::obj(array(
				'id' => self::int('The position\'s id.', false),
				'productId' => self::int('The product.', false),
				'productTitle' => self::str('The product title as frozen with the order.', false),
				'sku' => self::str('SKU.', false),
				'quantity' => self::int('How many.', false),
				'priceNet' => self::dec('Unit price, net, base currency.'),
				'lineNet' => self::dec('Line total, net.'),
				'weight' => array('type' => array('number', 'null'), 'description' => 'Weight of one unit.'),
			), 'One position.'), 'The configured products ordered.'),
			'totalNet' => self::dec('Net total of the positions.'),
			'createdAt' => self::dateTime('When it was placed.'),
		));

	}

	/**
	 * @return array
	 */
	protected static function commerceSettings() {

		return self::body(array(
			'id' => self::int('Always 1.', false),
			'mode' => self::enum(ConfigboxCommerceEnums::keys('commerceMode'), 'off (classic checkout only), eval (both) or live.', false),
			'quotePricingMode' => self::str('auto or on_request - how quotes are priced unless a company says otherwise.', false),
			'quoteValidityDays' => self::int('How many days a quote can be accepted.', false),
			'salesPartnersEnabled' => self::bool('Whether sales partners are switched on.'),
			'customerDisclosure' => self::str('required or optional - whether partners\' documents must name the customer.', false),
			'territoriesEnabled' => self::bool('Whether territories are switched on.'),
			'companyAccountMode' => self::str('How company accounts come about (off, self-service or on request).', false),
			'agentAccessMode' => self::str('Who may shop through an AI agent.', false),
			'agentOrdersHeld' => self::bool('Whether orders AI agents place wait for the store\'s approval.'),
			'invitationValidityDays' => self::int('How many days an invitation link works.', false),
		));

	}

	// =============================================================================================
	// The webhook envelope
	// =============================================================================================

	/**
	 * The envelope every webhook delivery carries. `resource` is filled per event with the resource
	 * component in the OpenAPI document.
	 *
	 * @param array|null $resourceSchema
	 * @return array
	 */
	public static function webhookEnvelope($resourceSchema = null) {

		return array(
			'type' => 'object',
			'required' => array('event', 'id', 'occurredAt', 'site', 'webhook', 'resourceType', 'resourceId', 'resource'),
			'properties' => array(
				'event' => array('type' => 'string', 'description' => 'The event key, e.g. quote.prices_released. Also in the X-CBX-Event header.'),
				'id' => array('type' => 'string', 'description' => 'The event\'s idempotency key: the same for every retry of one event, different for every new one. Key your handling on it.'),
				'occurredAt' => array('type' => 'string', 'format' => 'date-time', 'description' => 'When the event happened, ISO 8601 UTC.'),
				'site' => array('type' => 'string', 'description' => 'The store\'s base URL.'),
				'webhook' => array('type' => 'integer', 'description' => 'The subscription\'s id.'),
				'resourceType' => array('type' => array('string', 'null'), 'description' => 'The resource type, e.g. quote; null for the test event.'),
				'resourceId' => array('type' => array('integer', 'null'), 'description' => 'The resource\'s id.'),
				'resource' => ($resourceSchema !== null) ? $resourceSchema : array('description' => 'The resource exactly as its GET returns it under `data`, at the moment of the event; null when it was deleted.'),
				'changes' => array('type' => 'object', 'description' => 'For a change: field => {from, to}, field names as in the resource. Absent otherwise.'),
				'context' => array('type' => 'object', 'description' => 'What the event knows and the resource does not (a decision note, the limit an order was above). For a deleted resource, `before` holds its last representation.'),
				'materials' => array('description' => 'With "Include the order\'s materials": the order-materials document on order events.'),
			),
		);

	}

}
