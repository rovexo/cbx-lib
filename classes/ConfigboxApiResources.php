<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Access\Permissions;

/**
 * The commerce resources of the REST API - ONE table that says, per resource, where it is served,
 * which scope area guards it, how it is listed and filtered, which writes and actions it offers and
 * how its representation is built. The REST surface, the webhooks, the type generator, the OpenAPI
 * document and (Stage 2) the agent and assistant tools all read it, so a resource added here is
 * everywhere at once.
 *
 * A resource is either MAPPED - `table` plus `fields` (representation key => column, type,
 * description), the serializer and the schema both derived from that one declaration - or COMPOSED -
 * a `serializer` method on ConfigboxApiRepresentation and a `schema` method on
 * ConfigboxApiResourceSchemas, for documents with lines, nested parties and money.
 *
 * @see ConfigboxApiRepresentation        the serializers and the viewer filter
 * @see ConfigboxApiResourceSchemas       the schemas
 * @see ConfigboxApiResourceActions       the writes, through the services the admin and storefront use
 * @see docs/technical/com_configbox_commerce_api.md
 */
class ConfigboxApiResources {

	/** The URL segment under /cbx-api/v1/ the resources live in. */
	const PATH_PREFIX = 'commerce';

	const DEFAULT_LIMIT = 50;
	const MAX_LIMIT = 200;

	/**
	 * Every resource, by type.
	 *
	 * @return array<string, array> type => descriptor: path, area, label, description, table,
	 *         (fields | serializer + schema), filters, order, where, updatedColumn, write, actions
	 */
	public static function getResources() {

		static $resources = null;

		if ($resources !== null) {
			return $resources;
		}

		$quotes = ConfigboxApiTokenHelper::AREA_QUOTES;
		$orders = ConfigboxApiTokenHelper::AREA_ORDERS;
		$payments = ConfigboxApiTokenHelper::AREA_PAYMENTS;
		$connections = ConfigboxApiTokenHelper::AREA_CONNECTIONS;
		$customers = ConfigboxApiTokenHelper::AREA_CUSTOMERS;
		$store = ConfigboxApiTokenHelper::AREA_SETTINGS;

		$resources = array(

			'quote' => array(
				'path' => 'quotes', 'area' => $quotes, 'label' => 'Quote',
				'description' => 'A Commerce quote: who raised it for whom, its lines with what was configured on each, the frozen tax rates, its totals, where it stands (pricing, approval, store approval) and the order it became.',
				'table' => '#__cbx_quote', 'serializer' => 'quote', 'schema' => 'quote',
				'filters' => array(
					'status'         => array('column' => 'status', 'type' => 'enum', 'enum' => ConfigboxCommerceEnums::keys('quoteStatus'), 'description' => 'Only quotes with this status.'),
					'pricingMode'    => array('column' => 'pricing_mode', 'type' => 'enum', 'enum' => ConfigboxCommerceEnums::keys('quotePricingMode'), 'description' => 'auto or on_request.'),
					'customerId'     => array('column' => 'customer_party_id', 'type' => 'int', 'description' => 'Only quotes for this party.'),
					'authorId'       => array('column' => 'author_party_id', 'type' => 'int', 'description' => 'Only quotes raised by this party.'),
					'salesPartnerId' => array('column' => 'sales_partner_id', 'type' => 'int', 'description' => 'Only quotes a sales partner (a company id) raised.'),
					'approvalStatus' => array('column' => 'approval_status', 'type' => 'string', 'description' => 'pending, approved or declined - quotes parked for a colleague\'s approval.'),
					'dealStatus'     => array('column' => 'deal_status', 'type' => 'enum', 'enum' => array('open', 'won', 'lost'), 'description' => 'Only sales partner quotes whose deal is open, won or lost.'),
					'dealStageId'    => array('column' => 'deal_stage_id', 'type' => 'int', 'description' => 'Only sales partner quotes whose deal is in this stage.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
				'write' => array('entity' => 'quote', 'update' => true, 'fields' => array(
					'customerReference' => 'customer_reference', 'costCenter' => 'cost_center', 'buyerNote' => 'buyer_note',
					// The currency, by id or ISO code - refused (422) once the quote is no draft any more.
					'currencyId' => 'currency_id', 'currency' => 'currency',
				)),
				'actions' => array(
					'release' => array(
						'description' => 'Release the prices of a quote that waits for them (status requested), optionally changing line prices first. The customer sees the prices and can accept the quote.',
						'arguments' => array(
							'unitPrices' => array('type' => 'object', 'description' => 'Line id => new unit net price (decimal string or number). Lines left out keep the calculated price.'),
							'validUntil' => array('type' => 'string', 'description' => 'YYYY-MM-DD. Empty: the store\'s validity from today.'),
							'reason' => array('type' => 'string', 'description' => 'Why prices were changed; kept on each changed line.'),
						),
						'permission' => Permissions::QUOTES_PRICE,
						'run' => 'quoteRelease',
					),
					'decline' => array(
						'description' => 'Answer a quote that waits for prices without prices: decline it for good, or return it to the buyer for changes (they may amend it and ask again). The message goes to the buyer.',
						'arguments' => array(
							'message' => array('type' => 'string', 'description' => 'What the problem is - shown to the buyer and e-mailed to them.', 'required' => true),
							'outcome' => array('type' => 'string', 'enum' => array('declined', 'returned'), 'description' => 'declined (final, the default) or returned (the buyer may amend it).'),
						),
						'permission' => Permissions::QUOTES_PRICE,
						'run' => 'quoteDecline',
					),
					'line-prices' => array(
						'description' => 'Set the store\'s own unit prices of lines of an open quote (requested, draft or sent), take them off again, and set the quote\'s own discount in percent. The list price (what the product calculated) stays on each line. Refused (422) while the store setting quote_own_line_prices is off or once the quote is closed.',
						'arguments' => array(
							'unitPrices' => array('type' => 'object', 'description' => 'Line id => unit net price (decimal string or number); null or "" takes the store\'s own price off the line, which is then at its list price again. Lines left out keep what they have.'),
							'discountPercent' => array('type' => 'string', 'description' => 'The quote\'s own discount, 0 to 100, on the lines\' net after the line prices - added to any customer-group discount the quote got from the cart. "" or null removes it; left out keeps it.'),
							'reason' => array('type' => 'string', 'description' => 'Why prices were changed; kept on each line given a price.'),
						),
						'permission' => Permissions::QUOTES_PRICE,
						'run' => 'quoteLinePrices',
					),
					'internal-note' => array(
						'description' => 'Set the store\'s internal note on a quote (empty removes it). Never shown to the customer or the sales partner.',
						'arguments' => array(
							'note' => array('type' => 'string', 'description' => 'The note.'),
						),
						'run' => 'quoteInternalNote',
					),
					'store-approval' => array(
						'description' => 'Approve or decline an order an AI agent placed that the store holds for approval. Approved, it becomes the order.',
						'arguments' => array(
							'decision' => array('type' => 'string', 'enum' => array('approve', 'decline'), 'description' => 'approve or decline.', 'required' => true),
							'note' => array('type' => 'string', 'description' => 'A message to the customer (kept with the decision).'),
						),
						'permission' => Permissions::ORDERS_APPROVE,
						'run' => 'quoteStoreApproval',
					),
					'deal' => array(
						'description' => 'Change the deal of a sales partner\'s quote - its stage, status (open, won, lost), expected close date, lost reason or probability. The same rules as the partner area: a stage change needs an open deal, won sets the probability to 100 and lost to 0, a quote that became an order stays won. Fires quote.deal_stage_changed, quote.deal_won, quote.deal_lost or quote.deal_updated. 422 for a quote without a sales partner.',
						'arguments' => array(
							'stageKey' => array('type' => 'string', 'description' => 'Move to the stage with this key (entity deal-stage).'),
							'stageId' => array('type' => 'integer', 'description' => 'Or move to the stage with this id.'),
							'status' => array('type' => 'string', 'enum' => array('open', 'won', 'lost'), 'description' => 'open (reopen), won or lost.'),
							'lostReason' => array('type' => 'string', 'description' => 'Why it was lost (with status lost, or on a lost deal); at most 255 characters.'),
							'expectedCloseDate' => array('type' => 'string', 'description' => 'YYYY-MM-DD; empty takes it off.'),
							'probability' => array('type' => 'integer', 'description' => '0 to 100, on an open deal - until the next stage change sets the stage\'s default again.'),
						),
						'run' => 'quoteDeal',
					),
				),
			),

			'order' => array(
				'path' => 'orders', 'area' => $orders, 'label' => 'Order',
				'description' => 'A Commerce order: a faithful copy of the quote it came from (same lines, prices and tax rates), with its status, payment state and the parties involved.',
				'table' => '#__cbx_order', 'serializer' => 'order', 'schema' => 'order',
				// An order that waits for its online payment is nobody's yet (ConfigboxCommerce2Provisional)
				'where' => ConfigboxCommerce2Provisional::sqlVisible(),
				'filters' => array(
					'status'         => array('column' => 'status', 'type' => 'enum', 'enum' => ConfigboxCommerceEnums::keys('orderStatus'), 'description' => 'Only orders with this status.'),
					'paid'           => array('column' => 'paid', 'type' => 'bool', 'description' => 'true or false.'),
					'customerId'     => array('column' => 'customer_party_id', 'type' => 'int', 'description' => 'Only orders for this party.'),
					'authorId'       => array('column' => 'author_party_id', 'type' => 'int', 'description' => 'Only orders placed by this party.'),
					'salesPartnerId' => array('column' => 'sales_partner_id', 'type' => 'int', 'description' => 'Only orders a sales partner (a company id) placed.'),
					'quoteId'        => array('column' => 'origin_quote_id', 'type' => 'int', 'description' => 'The order a quote became.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
				'write' => array('entity' => 'sales-order', 'update' => true, 'fields' => array(
					'status' => 'status', 'paid' => 'paid', 'customerReference' => 'customer_reference', 'costCenter' => 'cost_center',
					// Taken so a change is refused with a reason (422): an order's currency is fixed.
					'currencyId' => 'currency_id', 'currency' => 'currency',
				)),
			),

			'payment' => array(
				'path' => 'payments', 'area' => $payments, 'label' => 'Payment',
				'description' => 'One payment attempt against a Commerce order, as the payment provider reported it. Written by the payment service only.',
				'table' => '#__cbx_payment',
				// The attempts of an order that waits for its online payment come with the order, once it exists
				'where' => "`order_id` NOT IN (SELECT `id` FROM `#__cbx_order` WHERE `awaiting_payment` = 1)",
				'fields' => array(
					'id'            => array('id', 'int', 'The payment\'s id.', 'nn' => true),
					'orderId'       => array('order_id', 'int', 'The order it pays.'),
					'providerKey'   => array('provider_key', 'string', 'Which payment provider handled it (its key, e.g. stripe).'),
					'providerId'    => array('provider_id', 'int', 'The payment provider record\'s id.'),
					'status'        => array('status', 'enum', 'Where the attempt stands.', 'enum' => ConfigboxCommerceEnums::keys('paymentStatus')),
					'amount'        => array('amount', 'decimal', 'The amount, in `currency`.'),
					'currency'      => array('currency', 'string', 'ISO 4217 code.'),
					'transactionId' => array('transaction_id', 'string', 'The provider\'s reference for the transaction.'),
					'createdAt'     => array('created_at', 'datetime', 'When the attempt started.'),
					'updatedAt'     => array('updated_at', 'datetime', 'When it last changed.'),
				),
				'filters' => array(
					'orderId' => array('column' => 'order_id', 'type' => 'int', 'description' => 'The payments of one order.'),
					'status'  => array('column' => 'status', 'type' => 'enum', 'enum' => ConfigboxCommerceEnums::keys('paymentStatus'), 'description' => 'Only payments with this status.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
			),

			'company' => array(
				'path' => 'companies', 'area' => $customers, 'label' => 'Company',
				'description' => 'A company the store deals with: a sales partner (sells on to customers of its own) or a direct customer (buys for itself), with its details, terms, its regional sales manager and, for a partner, its territories and rates.',
				'table' => '#__cbx_company', 'serializer' => 'company', 'schema' => 'company',
				'filters' => array(
					'type'              => array('column' => 'company_type', 'type' => 'enum', 'enum' => array('sales_partner', 'direct_customer'), 'description' => 'sales_partner or direct_customer.'),
					'status'            => array('column' => 'status', 'type' => 'enum', 'enum' => ConfigboxCommerceEnums::keys('companyStatus'), 'description' => 'approved (active) or suspended.'),
					'regionalManagerId' => array('column' => 'regional_sales_manager_id', 'type' => 'int', 'description' => 'The companies one regional sales manager looks after.'),
					'countryCode'       => array('column' => 'country_code', 'type' => 'string', 'description' => 'ISO 3166-1 alpha-2.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
				'write' => array('entity' => 'company', 'create' => true, 'update' => true, 'fields' => array(
					'type' => 'company_type', 'name' => 'company_name', 'partnerCode' => 'partner_code', 'email' => 'company_email',
					'phone' => 'company_phone', 'website' => 'website', 'taxId' => 'tax_id', 'registrationNumber' => 'registration_number',
					'addressLine1' => 'address_line1', 'addressLine2' => 'address_line2', 'postalCode' => 'postal_code', 'city' => 'city',
					'countryCode' => 'country_code', 'contactFirstName' => 'contact_first_name', 'contactLastName' => 'contact_last_name',
					'contactRole' => 'contact_role', 'salesRegion' => 'sales_region', 'customerGroupId' => 'customer_group_id',
					'regionalManagerId' => 'regional_sales_manager_id', 'pricingMode' => 'pricing_mode', 'mayPlaceOrders' => 'may_place_orders',
					'customerDisclosure' => 'customer_disclosure', 'overrideCommission' => 'override_commission', 'commissionPercent' => 'commission_percent',
					'overrideOverage' => 'override_overage', 'overagePercent' => 'overage_percent', 'employeeVisibility' => 'employee_visibility',
					// The preferred currency, by id or ISO code (an enabled currency; null for the store's default).
					'preferredCurrencyId' => 'preferred_currency_id', 'preferredCurrency' => 'preferred_currency_id',
				)),
				'actions' => array(
					'status' => array(
						'description' => 'Make a company active (approved) or suspend it. A suspended sales partner can no longer raise quotes or orders; its people are told.',
						'arguments' => array(
							'status' => array('type' => 'string', 'enum' => array('approved', 'suspended'), 'description' => 'approved or suspended.', 'required' => true),
							'note' => array('type' => 'string', 'description' => 'What the store tells the company.'),
						),
						'run' => 'companyStatus',
					),
				),
			),

			'member' => array(
				'path' => 'members', 'area' => $customers, 'label' => 'Member',
				'description' => 'A person\'s place in a company: the company, the role (buyer, approver, admin) and what they may order alone (per order, per month, net). Sales partners\' people carry no role.',
				'table' => '#__cbx_party_relationship', 'serializer' => 'member', 'schema' => 'member',
				'where' => "`relation` = 'works_at' AND (`valid_to` IS NULL OR `valid_to` > UTC_TIMESTAMP())",
				'filters' => array(
					'companyPartyId' => array('column' => 'to_party_id', 'type' => 'int', 'description' => 'The members of one company (the company\'s party id, `company.partyId`).'),
					'partyId'        => array('column' => 'from_party_id', 'type' => 'int', 'description' => 'The memberships of one person.'),
					'role'           => array('column' => 'role', 'type' => 'enum', 'enum' => array('buyer', 'approver', 'admin'), 'description' => 'buyer, approver or admin.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
			),

			'party' => array(
				'path' => 'parties', 'area' => $customers, 'label' => 'Party',
				'description' => 'A person or an organization the store deals with - a customer buying for themselves, a company\'s person, a sales partner\'s own customer (ownerPartyId names the partner\'s person who keeps it).',
				'table' => '#__cbx_party', 'serializer' => 'party', 'schema' => 'party',
				'filters' => array(
					'kind'         => array('column' => 'kind', 'type' => 'enum', 'enum' => ConfigboxCommerceEnums::keys('partyKind'), 'description' => 'person or organization.'),
					'ownerPartyId' => array('column' => 'owner_agent_party_id', 'type' => 'int', 'description' => 'The customers a sales partner\'s person keeps.'),
					'email'        => array('column' => 'email', 'type' => 'string', 'description' => 'Exact e-mail address.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
				'write' => array('entity' => 'party', 'update' => true, 'fields' => array(
					'name' => 'display_name', 'firstName' => 'first_name', 'lastName' => 'last_name', 'email' => 'email', 'phone' => 'phone',
					'taxId' => 'tax_id', 'taxIdType' => 'tax_id_type',
					// The preferred currency, by id or ISO code (an enabled currency; null for none).
					'preferredCurrencyId' => 'preferred_currency_id', 'preferredCurrency' => 'preferred_currency_id',
				)),
			),

			'address' => array(
				'path' => 'addresses', 'area' => $customers, 'label' => 'Address',
				'description' => 'A postal address of a party - for billing, delivery or both. Documents keep a frozen copy; changing an address never rewrites a quote or order.',
				'table' => '#__cbx_address',
				'fields' => array(
					'id'                     => array('id', 'int', 'The address\'s id.', 'nn' => true),
					'partyId'                => array('party_id', 'int', 'The party it belongs to.'),
					'label'                  => array('label', 'string', 'A name for it, e.g. Head office.'),
					'recipientName'          => array('recipient_name', 'string', 'Who receives post there.'),
					'organization'           => array('organization', 'string', 'Company line.'),
					'phone'                  => array('phone', 'string', 'Phone number for this address.'),
					'email'                  => array('email', 'string', 'E-mail address for this address.'),
					'line1'                  => array('line1', 'string', 'Street and number.'),
					'line2'                  => array('line2', 'string', 'Second address line.'),
					'postalCode'             => array('postal_code', 'string', 'Postal code.'),
					'city'                   => array('city', 'string', 'City.'),
					'countryCode'            => array('country_code', 'string', 'ISO 3166-1 alpha-2.'),
					'subdivisionCode'        => array('subdivision_code', 'string', 'ISO 3166-2 code of the state or province.'),
					'taxId'                  => array('tax_id', 'string', 'Tax / VAT number for documents to this address.'),
					'taxIdType'              => array('tax_id_type', 'string', 'Which kind of number taxId is, e.g. eu_vat.'),
					'taxIdValidationStatus'  => array('tax_id_validation_status', 'string', 'What a check of taxId said.'),
					'taxIdValidatedAt'       => array('tax_id_validated_at', 'datetime', 'When taxId was checked.'),
					'createdAt'              => array('created_at', 'datetime', 'When it was added.'),
					'updatedAt'              => array('updated_at', 'datetime', 'When it last changed.'),
				),
				'filters' => array(
					'partyId' => array('column' => 'party_id', 'type' => 'int', 'description' => 'The addresses of one party.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
				'write' => array('entity' => 'address', 'create' => true, 'update' => true, 'delete' => true, 'fields' => array(
					'partyId' => 'party_id', 'label' => 'label', 'recipientName' => 'recipient_name', 'organization' => 'organization',
					'phone' => 'phone', 'email' => 'email', 'line1' => 'line1', 'line2' => 'line2', 'postalCode' => 'postal_code',
					'city' => 'city', 'countryCode' => 'country_code', 'subdivisionCode' => 'subdivision_code', 'taxId' => 'tax_id', 'taxIdType' => 'tax_id_type',
				)),
			),

			'account-request' => array(
				'path' => 'account-requests', 'area' => $customers, 'label' => 'Account request',
				'description' => 'A person\'s request for a company account: to become a sales partner, or to buy as a company (requestType). Pending until the store approves or declines it; approved, the person belongs to companyId.',
				'table' => '#__cbx_company_user', 'serializer' => 'accountRequest', 'schema' => 'accountRequest',
				'filters' => array(
					'requestType' => array('column' => 'request_type', 'type' => 'enum', 'enum' => array('sales_partner', 'direct_customer'), 'description' => 'sales_partner or direct_customer.'),
					'status'      => array('column' => 'status', 'type' => 'enum', 'enum' => ConfigboxCommerceEnums::keys('salesPartnerEmployeeStatus'), 'description' => 'pending, approved or rejected.'),
					'companyId'   => array('column' => 'company_id', 'type' => 'int', 'description' => 'The requests that led into one company.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
				'actions' => array(
					'decision' => array(
						'description' => 'Approve or decline the request. Approving a sales partner request without companyId makes a new company from what the person told; with companyId the person joins that company.',
						'arguments' => array(
							'decision' => array('type' => 'string', 'enum' => array('approve', 'decline'), 'description' => 'approve or decline.', 'required' => true),
							'note' => array('type' => 'string', 'description' => 'What the store tells the person.'),
							'companyId' => array('type' => 'integer', 'description' => 'An existing company to put the person in.'),
						),
						'permission' => Permissions::CUSTOMERS_APPROVE,
						'run' => 'accountRequestDecision',
					),
				),
			),

			'agent-request' => array(
				'path' => 'agent-requests', 'area' => $customers, 'label' => 'Agent request',
				'description' => 'A customer\'s request to shop through an AI agent, where the store decides who may.',
				'table' => '#__cbx_agent_request', 'serializer' => 'agentRequest', 'schema' => 'agentRequest',
				'filters' => array(
					'status'     => array('column' => 'status', 'type' => 'string', 'description' => 'pending, approved or declined.'),
					'customerId' => array('column' => 'cb_user_id', 'type' => 'int', 'description' => 'The requests of one customer account.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => '',
				'actions' => array(
					'decision' => array(
						'description' => 'Approve or decline the request; the customer is e-mailed.',
						'arguments' => array(
							'decision' => array('type' => 'string', 'enum' => array('approve', 'decline'), 'description' => 'approve or decline.', 'required' => true),
							'note' => array('type' => 'string', 'description' => 'What the store tells the customer.'),
						),
						'permission' => Permissions::CUSTOMERS_APPROVE,
						'run' => 'agentRequestDecision',
					),
				),
			),

			'agent-connection' => array(
				'path' => 'agent-connections', 'area' => $customers, 'label' => 'Agent connection',
				'description' => 'What a customer lets one connected AI assistant order: per order and per calendar month (net). One row per connection that has limits.',
				'table' => '#__cbx_agent_connection',
				'fields' => array(
					'id'                 => array('id', 'int', 'The row\'s id.', 'nn' => true),
					'customerId'         => array('cb_user_id', 'int', 'The customer account the connection acts for.'),
					'orderLimitNet'      => array('order_limit_net', 'decimal', 'At most this much per order (net, store currency); null for no limit.'),
					'orderLimitMonthNet' => array('order_limit_month_net', 'decimal', 'At most this much per calendar month (net); null for no limit.'),
					'updatedAt'          => array('updated_at', 'datetime', 'When the limits last changed.'),
				),
				'filters' => array(
					'customerId' => array('column' => 'cb_user_id', 'type' => 'int', 'description' => 'The connections of one customer account.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
			),

			'invitation' => array(
				'path' => 'invitations', 'area' => $customers, 'label' => 'Invitation',
				'description' => 'An invitation to an account in the shop - into a company with a role, or a plain customer account. Never carries the link or its token.',
				'table' => '#__cbx_invitation', 'serializer' => 'invitation', 'schema' => 'invitation',
				'filters' => array(
					'status'    => array('column' => 'status', 'type' => 'string', 'description' => 'sent, opened, accepted, withdrawn (expiry is worked out on read: `status` in the representation says expired).'),
					'companyId' => array('column' => 'company_id', 'type' => 'int', 'description' => 'The invitations into one company.'),
					'email'     => array('column' => 'email', 'type' => 'string', 'description' => 'Exact e-mail address.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
				'create' => array(
					'description' => 'Invite somebody: the invitation e-mail goes out with a link that is valid for the store\'s validity period.',
					'arguments' => array(
						'email' => array('type' => 'string', 'description' => 'Where the invitation goes.', 'required' => true),
						'firstName' => array('type' => 'string', 'description' => 'First name.'),
						'lastName' => array('type' => 'string', 'description' => 'Last name.'),
						'language' => array('type' => 'string', 'description' => 'Language of the e-mail and the page, e.g. de-DE.'),
						'kind' => array('type' => 'string', 'description' => 'sales_partner (an employee of a sales partner) or direct_customer (a direct customer, with or without a company).'),
						'companyId' => array('type' => 'integer', 'description' => 'The company to join (required for sales_partner).'),
						'role' => array('type' => 'string', 'description' => 'buyer, approver or admin (a direct-customer company).'),
						'note' => array('type' => 'string', 'description' => 'A personal line in the e-mail.'),
					),
					'run' => 'invitationCreate',
				),
				'actions' => array(
					'resend' => array('description' => 'Send the invitation again, with a fresh link.', 'arguments' => array(), 'run' => 'invitationResend'),
					'withdraw' => array('description' => 'Withdraw the invitation; its link stops working.', 'arguments' => array(), 'run' => 'invitationWithdraw'),
				),
			),

			'machine-access' => array(
				'path' => 'machine-accesses', 'area' => $connections, 'label' => 'System access',
				'description' => 'An access for a purchasing or ERP system (ConfigboxMachineAccess): the request and the access are one row - which system, for which company, what it may do, its limits and status. Never carries a secret.',
				'table' => '#__cbx_machine_access',
				'fields' => array(
					'id'                 => array('id', 'int', 'The access\'s id.', 'nn' => true),
					'kind'               => array('kind', 'string', 'company, partner or personal - whose account the system orders for.'),
					'companyId'          => array('company_party_id', 'int', 'The company (party id) the system orders for; null for a personal account.'),
					'customerId'         => array('owner_cb_user_id', 'int', 'The customer account that asked for it.'),
					'name'               => array('name', 'string', 'The name the customer gave the access.'),
					'software'           => array('software', 'string', 'Which purchasing or ERP system.'),
					'powers'             => array('powers', 'string', 'read, quotes or orders.'),
					'authMethod'         => array('auth_method', 'string', 'client_secret, private_key_jwt or api_key.'),
					'orderLimitNet'      => array('order_limit_net', 'decimal', 'At most this much per order (net); null for no limit.'),
					'orderLimitMonthNet' => array('order_limit_month_net', 'decimal', 'At most this much per calendar month (net); null for no limit.'),
					'punchoutProtocol'   => array('punchout_protocol', 'string', 'cxml, oci or empty for no PunchOut.'),
					'status'             => array('status', 'string', 'pending, active, declined or revoked.'),
					'clientId'           => array('client_id', 'string', 'The OAuth client id of the access, once active.'),
					'requestedAt'        => array('requested_at', 'datetime', 'When it was requested.'),
					'activatedAt'        => array('activated_at', 'datetime', 'When it became active.'),
					'secretSetAt'        => array('secret_set_at', 'datetime', 'When its current secret was made.'),
					'revokedAt'          => array('revoked_at', 'datetime', 'When it was ended.'),
					'updatedAt'          => array('updated_at', 'datetime', 'When it last changed.'),
				),
				'filters' => array(
					'status'    => array('column' => 'status', 'type' => 'string', 'description' => 'pending, active, declined or revoked.'),
					'companyId' => array('column' => 'company_party_id', 'type' => 'int', 'description' => 'The accesses of one company (party id).'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
			),

			'territory' => array(
				'path' => 'territories', 'area' => $customers, 'label' => 'Territory',
				'description' => 'Where a sales partner sells: a country, or one region of it. Two partners may hold the same territory.',
				'table' => '#__cbx_sales_partner_territory',
				'fields' => array(
					'id'             => array('id', 'int', 'The assignment\'s id.', 'nn' => true),
					'salesPartnerId' => array('sales_partner_id', 'int', 'The sales partner (a company id).'),
					'countryCode'    => array('country_code', 'string', 'ISO 3166-1 alpha-2.'),
					'regionCode'     => array('region_code', 'string', 'ISO 3166-2 code of a state or province; empty for the whole country.'),
					'createdAt'      => array('created_at', 'datetime', 'When it was assigned.'),
					'updatedAt'      => array('updated_at', 'datetime', 'When it last changed.'),
				),
				'filters' => array(
					'salesPartnerId' => array('column' => 'sales_partner_id', 'type' => 'int', 'description' => 'The territories of one partner.'),
					'countryCode'    => array('column' => 'country_code', 'type' => 'string', 'description' => 'Every assignment in one country.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
				'create' => array(
					'description' => 'Give a sales partner a territory. Assigning one it already holds changes nothing.',
					'arguments' => array(
						'salesPartnerId' => array('type' => 'integer', 'description' => 'The sales partner (a company id).', 'required' => true),
						'countryCode' => array('type' => 'string', 'description' => 'ISO 3166-1 alpha-2.', 'required' => true),
						'regionCode' => array('type' => 'string', 'description' => 'ISO 3166-2; empty for the whole country.'),
					),
					'run' => 'territoryAssign',
				),
				'delete' => 'territoryUnassign',
			),

			'partner-product-rate' => array(
				'path' => 'partner-product-rates', 'area' => $customers, 'label' => 'Partner product rate',
				'description' => 'A sales partner\'s own commission and overage share for one product - the first thing the commission resolution looks at.',
				'table' => '#__cbx_sales_partner_product',
				'fields' => array(
					'id'                => array('id', 'int', 'The rate\'s id.', 'nn' => true),
					'salesPartnerId'    => array('sales_partner_id', 'int', 'The sales partner (a company id).'),
					'productId'         => array('product_id', 'int', 'The product.'),
					'commissionPercent' => array('commission_percent', 'percent', 'Commission in percent of the net value at the store\'s price; null leaves it to the next rule.'),
					'overagePercent'    => array('overage_percent', 'percent', 'The partner\'s share of what it charges above the store\'s price, in percent; null leaves it to the next rule.'),
					'createdAt'         => array('created_at', 'datetime', 'When it was made.'),
					'updatedAt'         => array('updated_at', 'datetime', 'When it last changed.'),
				),
				'filters' => array(
					'salesPartnerId' => array('column' => 'sales_partner_id', 'type' => 'int', 'description' => 'The rates of one partner.'),
					'productId'      => array('column' => 'product_id', 'type' => 'int', 'description' => 'The rates for one product.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
				'write' => array('entity' => 'sales-partner-product', 'create' => true, 'update' => true, 'delete' => true, 'fields' => array(
					'salesPartnerId' => 'sales_partner_id', 'productId' => 'product_id', 'commissionPercent' => 'commission_percent', 'overagePercent' => 'overage_percent',
				)),
			),

			'group-product-rate' => array(
				'path' => 'group-product-rates', 'area' => $customers, 'label' => 'Customer-group product rate',
				'description' => 'A product\'s commission and overage share for the sales partners of one customer group (the group of the partner\'s company).',
				'table' => '#__cbx_product_group_rate',
				'fields' => array(
					'id'                => array('id', 'int', 'The rate\'s id.', 'nn' => true),
					'productId'         => array('product_id', 'int', 'The product.'),
					'customerGroupId'   => array('group_id', 'int', 'The customer group of the partner\'s company.'),
					'commissionPercent' => array('commission_percent', 'percent', 'Commission in percent; null overrides nothing.'),
					'overagePercent'    => array('overage_percent', 'percent', 'Overage share in percent; null overrides nothing.'),
					'createdAt'         => array('created_at', 'datetime', 'When it was made.'),
					'updatedAt'         => array('updated_at', 'datetime', 'When it last changed.'),
				),
				'filters' => array(
					'productId'       => array('column' => 'product_id', 'type' => 'int', 'description' => 'The rates of one product.'),
					'customerGroupId' => array('column' => 'group_id', 'type' => 'int', 'description' => 'The rates of one customer group.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
				'write' => array('entity' => 'product-group-rate', 'create' => true, 'update' => true, 'delete' => true, 'fields' => array(
					'productId' => 'product_id', 'customerGroupId' => 'group_id', 'commissionPercent' => 'commission_percent', 'overagePercent' => 'overage_percent',
				)),
			),

			'regional-manager' => array(
				'path' => 'regional-managers', 'area' => $customers, 'label' => 'Regional sales manager',
				'description' => 'One of the store\'s own staff who looks after sales partners. A company names one in regionalManagerId.',
				'table' => '#__cbx_regional_sales_manager',
				'fields' => array(
					'id'             => array('id', 'int', 'The manager\'s id.', 'nn' => true),
					'platformUserId' => array('platform_user_id', 'int', 'The back-office login, when the manager has one.'),
					'firstName'      => array('first_name', 'string', 'First name.'),
					'lastName'       => array('last_name', 'string', 'Last name.'),
					'displayName'    => array('display_name', 'string', 'The name shown to partners.'),
					'email'          => array('email', 'string', 'E-mail address.'),
					'phone'          => array('phone', 'string', 'Phone number.'),
					'notes'          => array('notes', 'string', 'Internal notes.'),
					'active'         => array('published', 'bool', 'Whether the manager is active.'),
					'createdAt'      => array('created_at', 'datetime', 'When the record was made.'),
					'updatedAt'      => array('updated_at', 'datetime', 'When it last changed.'),
				),
				'filters' => array(
					'active' => array('column' => 'published', 'type' => 'bool', 'description' => 'true or false.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
				'write' => array('entity' => 'regional-sales-manager', 'create' => true, 'update' => true, 'delete' => true, 'fields' => array(
					'platformUserId' => 'platform_user_id', 'firstName' => 'first_name', 'lastName' => 'last_name', 'displayName' => 'display_name',
					'email' => 'email', 'phone' => 'phone', 'notes' => 'notes', 'active' => 'published',
				)),
			),

			'punchout-account' => array(
				'path' => 'punchout-accounts', 'area' => $connections, 'label' => 'PunchOut account',
				'description' => 'A purchasing system that punches out into the shop (OCI or cXML) and the customer account it shops as. The secret is never shown.',
				'table' => '#__cbx_punchout_account',
				'fields' => array(
					'id'         => array('id', 'int', 'The account\'s id.', 'nn' => true),
					'title'      => array('title', 'string', 'A name for the purchasing system.'),
					'protocol'   => array('protocol', 'string', 'oci or cxml.'),
					'identity'   => array('identity', 'string', 'The user name (OCI) or identity (cXML) the system logs in with.'),
					'customerId' => array('cb_user_id', 'int', 'The customer account its carts belong to.'),
					'active'     => array('published', 'bool', 'Whether the account may log in.'),
					'lastUsedAt' => array('last_used', 'datetime', 'When the system last punched out.'),
					'createdAt'  => array('created_at', 'datetime', 'When the account was made.'),
					'updatedAt'  => array('updated_at', 'datetime', 'When it last changed.'),
				),
				'filters' => array(
					'customerId' => array('column' => 'cb_user_id', 'type' => 'int', 'description' => 'The accounts of one customer account.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => 'updated_at',
			),

			'checkout-order' => array(
				'path' => 'checkout-orders', 'area' => $orders, 'label' => 'Checkout order (classic)',
				'description' => 'An order of the classic checkout (the one in use while Commerce is off): status, customer addresses, positions and net total.',
				'table' => '#__cbx_classic_order_records', 'serializer' => 'checkoutOrder', 'schema' => 'checkoutOrder',
				'filters' => array(
					'status'     => array('column' => 'status', 'type' => 'int', 'description' => 'The order status id.'),
					'customerId' => array('column' => 'user_id', 'type' => 'int', 'description' => 'The orders of one customer account.'),
				),
				'order' => '`id` DESC', 'updatedColumn' => '',
			),

			'commerce-settings' => array(
				'path' => 'settings', 'area' => $store, 'label' => 'Commerce settings',
				'description' => 'How Commerce is set up in this store: whether it is on, how quotes are priced and how long they are valid, whether partners must name their customers, how company accounts and AI agents are handled. One resource, id 1. Written in the back office and through the settings entity.',
				'singleton' => true, 'serializer' => 'commerceSettings', 'schema' => 'commerceSettings',
			),

		);

		return $resources;

	}

	/**
	 * What a change of a resource needs: the permission its action names, else managing the resource's area. An
	 * update that says whether an order is paid needs the payments as well.
	 *
	 * @param string $type
	 * @param string $change    create, update, delete or the name of an action
	 * @param array  $arguments What is sent with it
	 * @return string[] Every one of them is needed
	 */
	public static function getPermissionsFor($type, $change, array $arguments = array()) {

		$resource = self::getResource($type);

		if (!$resource) {
			return array();
		}

		if (!empty($resource['actions'][$change]['permission'])) {
			return array((string) $resource['actions'][$change]['permission']);
		}

		$needed = array(ConfigboxApiTokenHelper::scope($resource['area'], ConfigboxApiTokenHelper::LEVEL_MANAGE));

		if ($type === 'order' && $change === 'update' && array_key_exists('paid', $arguments)) {
			$needed[] = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_PAYMENTS, ConfigboxApiTokenHelper::LEVEL_MANAGE);
		}

		return $needed;
	}

	/**
	 * @param string $type
	 * @return array|null
	 */
	public static function getResource($type) {
		$resources = self::getResources();
		return isset($resources[$type]) ? $resources[$type] : null;
	}

	/**
	 * The type served at a path segment (`quotes` => `quote`).
	 *
	 * @param string $path
	 * @return string|null
	 */
	public static function getTypeForPath($path) {
		foreach (self::getResources() as $type => $resource) {
			if ($resource['path'] === $path) {
				return $type;
			}
		}
		return null;
	}

	/**
	 * @return string[]
	 */
	public static function getTypes() {
		return array_keys(self::getResources());
	}

	/**
	 * The ids of one page of a resource, and how many there are in all.
	 *
	 * @param string $type
	 * @param array  $filters name => value, the names the resource declares, plus updatedSince
	 * @param int    $limit
	 * @param int    $offset
	 * @return array{ids: int[], total: int, limit: int, offset: int}
	 * @throws KenedoValidationException on an unknown filter or a value of the wrong kind
	 */
	public static function listIds($type, array $filters, $limit, $offset) {

		$resource = self::getResource($type);

		if (!$resource) {
			throw new KenedoNotFoundException('There is no commerce resource "'.$type.'".');
		}

		$limit = max(1, min(self::MAX_LIMIT, (int) $limit ?: self::DEFAULT_LIMIT));
		$offset = max(0, (int) $offset);

		// Quotes past their validity say `expired` (status=expired finds them).
		if ($type === 'quote') {
			Commerce2QuoteService::markExpiredQuotes();
		}

		if (!empty($resource['singleton'])) {
			return array('ids' => array(1), 'total' => 1, 'limit' => $limit, 'offset' => 0);
		}

		$where = array();
		$params = array();

		if (!empty($resource['where'])) {
			$where[] = $resource['where'];
		}

		$declared = isset($resource['filters']) ? $resource['filters'] : array();

		foreach ($filters as $name => $value) {

			if ($name === 'updatedSince') {

				if (empty($resource['updatedColumn'])) {
					throw new KenedoValidationException('The resource "'.$type.'" keeps no change time, so it cannot be filtered by updatedSince.');
				}

				$time = strtotime((string) $value);

				if ($time === false) {
					throw new KenedoValidationException('updatedSince must be an ISO 8601 time, e.g. 2026-12-01T00:00:00Z.');
				}

				$where[] = '`'.$resource['updatedColumn'].'` >= :updatedSince';
				$params['updatedSince'] = gmdate('Y-m-d H:i:s', $time);
				continue;
			}

			if (!isset($declared[$name])) {
				$known = array_keys($declared);
				if (!empty($resource['updatedColumn'])) {
					$known[] = 'updatedSince';
				}
				throw new KenedoValidationException('Unknown filter "'.$name.'" for '.$resource['path'].'. Filters: '.($known ? implode(', ', $known) : 'none').'.');
			}

			$filter = $declared[$name];
			$key = 'f_'.preg_replace('/[^a-z0-9]/i', '', $name);
			$value = self::castFilter($name, $filter, $value);

			$where[] = '`'.$filter['column'].'` = :'.$key;
			$params[$key] = $value;
		}

		$whereSql = $where ? ' WHERE '.implode(' AND ', $where) : '';

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `".$resource['table']."`".$whereSql, $params);
		$total = (int) $db->loadResult();

		$db->setPreparedQuery("SELECT `id` FROM `".$resource['table']."`".$whereSql." ORDER BY ".(isset($resource['order']) ? $resource['order'] : '`id` DESC')." LIMIT ".$offset.", ".$limit, $params);
		$ids = array_map('intval', $db->loadResultList() ?: array());

		return array('ids' => $ids, 'total' => $total, 'limit' => $limit, 'offset' => $offset);

	}

	/**
	 * @param string $name
	 * @param array  $filter
	 * @param mixed  $value
	 * @return mixed
	 * @throws KenedoValidationException
	 */
	protected static function castFilter($name, array $filter, $value) {

		$value = is_array($value) ? '' : trim((string) $value);

		switch ($filter['type']) {

			case 'int':
				if (!ctype_digit($value)) {
					throw new KenedoValidationException('The filter '.$name.' takes a whole number.');
				}
				return (int) $value;

			case 'bool':
				if (!in_array($value, array('true', 'false', '1', '0'), true)) {
					throw new KenedoValidationException('The filter '.$name.' takes true or false.');
				}
				return in_array($value, array('true', '1'), true) ? 1 : 0;

			case 'enum':
				if (!in_array($value, $filter['enum'], true)) {
					throw new KenedoValidationException('The filter '.$name.' takes one of: '.implode(', ', $filter['enum']).'.');
				}
				return $value;

			default:
				return $value;
		}

	}

	/**
	 * Whether a record of the resource exists.
	 *
	 * @param string $type
	 * @param int    $id
	 * @return bool
	 */
	public static function exists($type, $id) {

		$resource = self::getResource($type);

		if (!$resource) {
			return false;
		}

		if (!empty($resource['singleton'])) {
			return ((int) $id === 1);
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `".$resource['table']."` WHERE `id` = :id".(!empty($resource['where']) ? ' AND '.$resource['where'] : ''), array('id' => (int) $id));

		return ((int) $db->loadResult() > 0);

	}

}
