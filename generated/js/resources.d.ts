/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * The commerce resources as the REST API returns them (GET /cbx-api/v1/commerce/...) and as
 * webhooks carry them (`resource`). Twin of generated/schemas/resources/*.json.
 *
 * Regenerate: php cli/joomla.php configbox:generate-types
 */

/** An amount in a currency, as decimal strings - never a JSON number. gross and tax are null where only the net is known. */
type CbxMoney = { net: string | null; gross: string | null; tax: string | null; currency: string };

/** A person or organization as another resource names it. The whole party is GET /commerce/parties/{id}. */
type CbxPartyRef = { id: number; kind: "person" | "organization"; name: string; email: string | null; phone: string | null; taxId: string | null; companyId: number | null };

/** The address as it was frozen onto the document. Changing the address later does not change it. */
type CbxAddressSnapshot = { addressId: number | null; recipientName: string | null; organization: string | null; phone: string | null; email: string | null; line1: string | null; line2: string | null; postalCode: string | null; city: string | null; countryCode: string | null; subdivisionCode: string | null; taxId: string | null; taxIdType: string | null };

/** Quote: A Commerce quote: who raised it for whom, its lines with what was configured on each, the frozen tax rates, its totals, where it stands (pricing, approval, store approval) and the order it became. */
interface CbxQuoteResource {
	/** The quote's id. */
	id: number;
	/** The quote number the customer sees. */
	number: string;
	/** requested (Price requested - manual pricing, the store has not set the prices yet), draft, sent (Awaiting acceptance - prices released, ready to accept), accepted, declined, expired, converted. */
	status: "requested" | "draft" | "sent" | "accepted" | "declined" | "returned" | "expired" | "converted";
	/** auto (calculated when raised) or on_request (the store releases the prices). */
	pricingMode: "auto" | "on_request";
	/** Whether the buyer may see the prices. */
	pricesReleased: boolean;
	/** Last day the quote can be accepted, or null. YYYY-MM-DD. */
	validUntil: string | null;
	/** Whether the quote ran out: validUntil (a day in the store's time zone) has passed, it was not ordered, and no acceptance from within its validity waits on an approval. An expired quote cannot be accepted, only copied into a new quote. */
	expired: boolean;
	/** Whether the quote can be accepted right now. */
	acceptable: boolean;
	/** ISO 4217 code of every amount in the quote, frozen with it. Writable (PATCH, as `currency` or `currencyId`) only while the quote is a draft; otherwise 422. */
	currency: string;
	/** ID of the currency (GET /currencies). Null only for an old quote whose code the store has no currency for. */
	currencyId: number | null;
	/** The currency's rate against the base currency when the quote was made (amount = base amount x rate); null for an old quote in another currency, whose rate was not recorded. A decimal string. */
	currencyRate: string | null;
	/** The buyer's own reference, typically a purchase order number. */
	customerReference: string | null;
	/** The cost centre the buyer books the purchase to. */
	costCenter: string | null;
	/** What the buyer wrote when raising the quote. */
	buyerNote: string | null;
	/** Who raised the quote. */
	author: CbxPartyRef | null;
	/** Who the quote is for. */
	customer: CbxPartyRef | null;
	/** The party that created the record, if different from the author (an assistant acting for them). */
	createdById: number | null;
	/** The member of a buying company who made this record, when a company administrator took them out of the company account and the record went to that administrator (author, and customer where it was the member); null otherwise. */
	handedOverFromId: number | null;
	/** When the record was handed over to the company administrator; null when it never was. ISO 8601, UTC. */
	handedOverAt: string | null;
	/** A sales partner raised it for a customer of its own without naming them. */
	customerUndisclosed: boolean;
	/** The sales partner (a company id) that raised it for a customer, or null. */
	salesPartnerId: number | null;
	/** Billing address frozen onto the quote. */
	billingAddress: CbxAddressSnapshot | null;
	/** Delivery address frozen onto the quote. */
	shippingAddress: CbxAddressSnapshot | null;
	/** The quote's lines, in order. */
	lines: Array<{ id: number; productId: number | null; title: string; sku: string; configurationCode: string | null; quantity: number; unitPrice: CbxMoney | null; lineTotal: CbxMoney | null; taxRate: string | null; taxStatus: string | null; priceOverridden: boolean; overrideReason: string | null; prices: { list: { unitNet: string; net: string; tax: string; gross: string }; approver: { unitNet: string; net: string; tax: string; gross: string; setById: number | null; setBy: string | null; setAt: string | null; belowList: boolean; belowListBy: string | null } | null; partner: { unitNet: string; net: string; tax: string; gross: string; enteredUnitNet: string | null; setByPartyId: number | null; setAt: string | null } | null } | null; partner: { commissionPercent: string | null; commission: CbxMoney | null; overagePercent: string | null; overage: CbxMoney | null; partnerUnitPriceNet: string | null } | null; selections: Array<{ questionId: number | null; answerId: number | null; question: string; value: string; price: CbxMoney | null; shown: boolean }>; updatedAt: string | null }>;
	/** Net and gross total. */
	total: CbxMoney | null;
	/** The lines at their list prices (what the products calculated), before any discount. Store readers only. */
	listTotal: CbxMoney | null;
	/** Total reduction across the quote (net). `total` is after it. */
	discount: CbxMoney | null;
	/** A discount on the whole document split over its tax rates by each rate's share of the net total, rounded to the cent with the remainder on the largest share - the shares add up to `discount` exactly. `taxes` already shows each rate after its share. Empty without a discount. */
	discountByRate: Array<{ rate: string; discount: string; tax: string }>;
	/** The quote's own discount in percent of the lines' net, or null. `discount` is this plus any customer-group discount from the cart. Set with the action line-prices. A decimal string. */
	discountPercent: string | null;
	/** Why the discount was granted. */
	discountReason: string | null;
	/** The tax per rate, from the document's frozen rates - a rate made of two taxes (GST 5 % + PST 7 %) as two entries. Empty for a tax-free document. */
	taxes: Array<{ name: string | null; rate: string; taxable: string; amount: string; kind: "primary" | "secondary" }>;
	/** Where the document is taxed, and the customer's tax exemption. */
	taxPlace: { taxationCountry: string | null; deliveryCountry: string | null; oss: boolean; exemptionId: number | null; exemptionCertificate: string | null };
	/** What the sales partner that raised the document earns; null without a partner. */
	partner: { commission: CbxMoney | null; overage: CbxMoney | null; deducted: CbxMoney | null; partnerTotalNet: string | null; partnerTotalTax: string | null; partnerTotalGross: string | null } | null;
	/** The sales partner's deal on its quote - its sales tracking towards its customer, separate from the quote's status. Null for a quote no sales partner raised; served to the store and that partner only. Changed with the action deal. */
	deal: { status: "open" | "won" | "lost"; isWon: boolean; isClosed: boolean; stageId: number | null; stageKey: string | null; stageName: string | null; stagePosition: number | null; probability: number | null; value: string | null; currency: string | null; expectedCloseDate: string | null; lostReason: string | null; stageChangedAt: string | null; wonAt: string | null; lostAt: string | null; closedAt: string | null } | null;
	/** A colleague's approval of an order above the buyer's limit; null when none was asked. */
	approval: { status: string; reason: string | null; limit: CbxMoney | null; note: string | null; requestedAt: string | null; requestedBy: CbxPartyRef | null; decidedAt: string | null; decidedBy: CbxPartyRef | null; decisionNote: string | null } | null;
	/** The store's approval of an order an AI agent placed; null when the store holds nothing. */
	storeApproval: { status: string; requestedAt: string | null; decidedAt: string | null; decidedById: number | null; note: string | null } | null;
	/** The AI agent that placed it, as the connection named itself; null for a person. */
	placedByAgent: string | null;
	/** The order the quote became, or null. */
	orderId: number | null;
	/** native (made in this store), legacy_import (imported) or punchout (from a purchasing system's PunchOut cart or purchase order). */
	source: "native" | "legacy_import" | "punchout";
	/** When the store released the prices. ISO 8601, UTC. */
	releasedAt: string | null;
	/** The back-office user who released them. */
	releasedById: number | null;
	/** The name of the person who released them. */
	releasedBy: string | null;
	/** When the buyer asked for prices (the last time, after an amendment). Null for a quote priced automatically. ISO 8601, UTC. */
	requestedAt: string | null;
	/** 1 for the quote as raised, one more for every amendment the buyer sent after the store returned it. */
	revision: number | null;
	/** What the store wrote to the buyer when it declined the request or returned it for changes. */
	storeMessage: string | null;
	/** When the store declined the request or returned it for changes. ISO 8601, UTC. */
	declinedAt: string | null;
	/** The back-office user who declined or returned it. */
	declinedById: number | null;
	/** The store's own note on the quote - for the store's people only, never shown to the customer or the sales partner. Present for store tokens only. */
	internalNote: string | null;
	/** When the internal note was last changed. ISO 8601, UTC. */
	internalNoteUpdatedAt: string | null;
	/** The back-office user who last changed the internal note. */
	internalNoteUpdatedById: number | null;
	/** When the quote was raised. ISO 8601, UTC. */
	createdAt: string | null;
	/** When it last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** Order: A Commerce order: a faithful copy of the quote it came from (same lines, prices and tax rates), with its status, payment state and the parties involved. */
interface CbxOrderResource {
	/** The order's id. */
	id: number;
	/** The order number the customer sees. */
	number: string;
	/** pending, confirmed, partly_shipped (part of it has left), shipped, completed or cancelled. */
	status: "pending" | "confirmed" | "partly_shipped" | "shipped" | "completed" | "cancelled";
	/** Whether the order is paid. */
	paid: boolean;
	/** When it was paid. ISO 8601, UTC. */
	paidAt: string | null;
	/** ISO 4217 code of every amount in the order, fixed when it was placed (a change is refused with 422). */
	currency: string;
	/** ID of the currency (GET /currencies). Null only for an old order whose code the store has no currency for. */
	currencyId: number | null;
	/** The currency's rate against the base currency when the order was made; null for an old order in another currency. A decimal string. */
	currencyRate: string | null;
	/** The buyer's own reference. */
	customerReference: string | null;
	/** The cost centre. */
	costCenter: string | null;
	/** What the buyer wrote. */
	buyerNote: string | null;
	/** Who placed the order. */
	author: CbxPartyRef | null;
	/** Who the order is for. */
	customer: CbxPartyRef | null;
	/** The party that created the record, if different from the author. */
	createdById: number | null;
	/** The member of a buying company who made this record, when a company administrator took them out of the company account and the record went to that administrator (author, and customer where it was the member); null otherwise. */
	handedOverFromId: number | null;
	/** When the record was handed over to the company administrator; null when it never was. ISO 8601, UTC. */
	handedOverAt: string | null;
	/** The colleague who approved it, for an order above the buyer's limit. */
	approvedBy: CbxPartyRef | null;
	/** A sales partner placed it for a customer of its own without naming them. */
	customerUndisclosed: boolean;
	/** The sales partner (a company id) that placed it, or null. */
	salesPartnerId: number | null;
	/** Billing address. */
	billingAddress: CbxAddressSnapshot | null;
	/** Delivery address. */
	shippingAddress: CbxAddressSnapshot | null;
	/** The quote it was made from. */
	quoteId: number | null;
	/** The order's lines - a faithful copy of the quote's. */
	lines: Array<{ id: number; productId: number | null; title: string; sku: string; configurationCode: string | null; quantity: number; unitPrice: CbxMoney | null; lineTotal: CbxMoney | null; taxRate: string | null; taxStatus: string | null; priceOverridden: boolean; overrideReason: string | null; prices: { list: { unitNet: string; net: string; tax: string; gross: string }; approver: { unitNet: string; net: string; tax: string; gross: string; setById: number | null; setBy: string | null; setAt: string | null; belowList: boolean; belowListBy: string | null } | null; partner: { unitNet: string; net: string; tax: string; gross: string; enteredUnitNet: string | null; setByPartyId: number | null; setAt: string | null } | null } | null; partner: { commissionPercent: string | null; commission: CbxMoney | null; overagePercent: string | null; overage: CbxMoney | null; partnerUnitPriceNet: string | null } | null; selections: Array<{ questionId: number | null; answerId: number | null; question: string; value: string; price: CbxMoney | null; shown: boolean }>; updatedAt: string | null }>;
	/** Net and gross total. */
	total: CbxMoney | null;
	/** The lines at their list prices, before any discount. Store readers only. */
	listTotal: CbxMoney | null;
	/** Total reduction (net). `total` is after it. */
	discount: CbxMoney | null;
	/** A discount on the whole document split over its tax rates by each rate's share of the net total, rounded to the cent with the remainder on the largest share - the shares add up to `discount` exactly. `taxes` already shows each rate after its share. Empty without a discount. */
	discountByRate: Array<{ rate: string; discount: string; tax: string }>;
	/** The quote's own discount in percent, copied from it, or null. A decimal string. */
	discountPercent: string | null;
	/** The tax per rate, from the document's frozen rates - a rate made of two taxes (GST 5 % + PST 7 %) as two entries. Empty for a tax-free document. */
	taxes: Array<{ name: string | null; rate: string; taxable: string; amount: string; kind: "primary" | "secondary" }>;
	/** Where the document is taxed, and the customer's tax exemption. */
	taxPlace: { taxationCountry: string | null; deliveryCountry: string | null; oss: boolean; exemptionId: number | null; exemptionCertificate: string | null };
	/** What the sales partner that raised the document earns; null without a partner. */
	partner: { commission: CbxMoney | null; overage: CbxMoney | null; deducted: CbxMoney | null; partnerTotalNet: string | null; partnerTotalTax: string | null; partnerTotalGross: string | null } | null;
	/** How it was paid. The attempts are GET /commerce/payments?filter[orderId]={id}. */
	payment: { providerKey: string | null; transactionId: string | null };
	/** The store's approval of an order an AI agent placed; null when the store holds nothing. */
	storeApproval: { status: string; requestedAt: string | null; decidedAt: string | null; decidedById: number | null; note: string | null } | null;
	/** The AI agent that placed it; null for a person. */
	placedByAgent: string | null;
	/** native (made in this store), legacy_import (imported) or punchout (from a purchasing system's PunchOut cart or purchase order). */
	source: "native" | "legacy_import" | "punchout";
	/** When the order was made. ISO 8601, UTC. */
	createdAt: string | null;
	/** When it last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** Payment: One payment attempt against a Commerce order, as the payment provider reported it. Written by the payment service only. */
interface CbxPaymentResource {
	/** The payment's id. */
	id: number;
	/** The order it pays. */
	orderId: number | null;
	/** Which payment provider handled it (its key, e.g. stripe). */
	providerKey: string | null;
	/** The payment provider record's id. */
	providerId: number | null;
	/** Where the attempt stands. */
	status: "initiated" | "pending" | "paid" | "failed" | "cancelled" | "refunded" | null;
	/** The amount, in `currency`. A decimal string. */
	amount: string | null;
	/** ISO 4217 code. */
	currency: string | null;
	/** The provider's reference for the transaction. */
	transactionId: string | null;
	/** When the attempt started. ISO 8601, UTC. */
	createdAt: string | null;
	/** When it last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** Company: A company the store deals with: a sales partner (sells on to customers of its own) or a direct customer (buys for itself), with its details, terms, its regional sales manager and, for a partner, its territories and rates. */
interface CbxCompanyResource {
	/** The company's id. */
	id: number;
	/** The organization party behind it - what members name as companyPartyId. */
	partyId: number | null;
	/** sales_partner (sells on to customers of its own) or direct_customer (buys for itself). */
	type: "sales_partner" | "direct_customer";
	/** approved (active) or suspended. */
	status: "approved" | "suspended";
	/** Company name. */
	name: string;
	/** The partner code (sales partners). */
	partnerCode: string | null;
	/** Company e-mail. */
	email: string | null;
	/** Company phone. */
	phone: string | null;
	/** Website. */
	website: string | null;
	/** Tax / VAT number. */
	taxId: string | null;
	/** Company registration number. */
	registrationNumber: string | null;
	/** The company's address. */
	address: { line1: string | null; line2: string | null; postalCode: string | null; city: string | null; countryCode: string | null };
	/** The contact person. */
	contact: { firstName: string | null; lastName: string | null; role: string | null };
	/** Where the partner says it sells (free text; the territories are the store's record). */
	salesRegion: string | null;
	/** The customer group the company's people get. */
	customerGroupId: number | null;
	/** The regional sales manager who looks after it. */
	regionalManagerId: number | null;
	/** inherit (the store's), auto or on_request - how its quotes are priced. */
	pricingMode: string;
	/** Whether its people may order, not only quote. */
	mayPlaceOrders: boolean;
	/** inherit, optional or required - whether its documents must name the customer. */
	customerDisclosure: string;
	/** A sales partner: what its employees (not its supervisors) see - own (the quotes and orders they raised or bought themselves), all (every document of the partner) or inherit (the store setting partner_employee_visibility). Null for other companies. */
	employeeVisibility: string | null;
	/** The currency (GET /currencies) its people see prices and new quotes in; null for the store's default. Writable as an id or as the ISO code in preferredCurrency; only an enabled currency is taken (else 422). */
	preferredCurrencyId: number | null;
	/** ISO 4217 code of preferredCurrencyId. */
	preferredCurrency: string | null;
	/** The company's own commission terms. */
	commission: { override: boolean; percent: string | null };
	/** The company's own overage terms. */
	overage: { override: boolean; percent: string | null };
	/** The partner's territories (GET /commerce/territories/{id}); empty for a direct customer. */
	territoryIds: Array<number>;
	/** How many people belong to it. */
	memberCount: number;
	/** What the company wrote when it applied. */
	applicationNote: string | null;
	/** What the store wrote with its last decision (e.g. why it is suspended). */
	decisionNote: string | null;
	/** When it applied or was added. ISO 8601, UTC. */
	appliedAt: string | null;
	/** When its status was last decided. ISO 8601, UTC. */
	decidedAt: string | null;
	/** When the record was made. ISO 8601, UTC. */
	createdAt: string | null;
	/** When it last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** Member: A person's place in a company: the company, the role (buyer, approver, admin) and what they may order alone (per order, per month, net). Sales partners' people carry no role. */
interface CbxMemberResource {
	/** The membership's id. */
	id: number;
	/** The company. */
	companyId: number | null;
	/** The company's organization party. */
	companyPartyId: number;
	/** The person. */
	partyId: number;
	/** The person. */
	person: CbxPartyRef | null;
	/** buyer, approver or admin in a direct-customer company; null for a sales partner's people. */
	role: "buyer" | "approver" | "admin" | null;
	/** A sales partner's person: employee, or supervisor (sees every quote and order of the partner, invites, suspends and takes colleagues out); null in a direct-customer company. */
	partnerRole: "employee" | "supervisor" | null;
	/** What the person may order alone per order (net); null for no limit. A decimal string. */
	orderLimitNet: string | null;
	/** What the person may order alone per calendar month (net); null for no limit. A decimal string. */
	orderLimitMonthNet: string | null;
	/** Whether this is the person's main company. */
	primary: boolean;
	/** From when the membership counts. ISO 8601, UTC. */
	validFrom: string | null;
	/** Until when it counts; null for open-ended. ISO 8601, UTC. */
	validTo: string | null;
	/** When an administrator of the company (or the store) suspended the person; null while they are active. A suspended person cannot sign in, and their API keys and AI agent connections are refused until the suspension is lifted. ISO 8601, UTC. */
	suspendedAt: string | null;
	/** When the person was added. ISO 8601, UTC. */
	createdAt: string | null;
	/** When role or limits last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** Party: A person or an organization the store deals with - a customer buying for themselves, a company's person, a sales partner's own customer (ownerPartyId names the partner's person who keeps it). */
interface CbxPartyResource {
	/** The party's id. */
	id: number;
	/** person or organization. */
	kind: "person" | "organization";
	/** The name shown for the party. */
	name: string;
	/** First name (a person). */
	firstName: string | null;
	/** Last name (a person). */
	lastName: string | null;
	/** E-mail - the party's own, or its shop account's. */
	email: string | null;
	/** Phone. */
	phone: string | null;
	/** Tax / VAT number. */
	taxId: string | null;
	/** Which kind of number taxId is. */
	taxIdType: string | null;
	/** The shop account (customer) of a party that logs in. */
	customerId: number | null;
	/** The company it belongs to (or is). */
	companyId: number | null;
	/** For a sales partner's own customer: the partner's person who keeps it. */
	ownerPartyId: number | null;
	/** A customer a sales partner keeps to itself. */
	anonymous: boolean;
	/** The currency (GET /currencies) new quotes for this party are made in - a sales partner quoting for its customer starts in it; null leaves it to the company or the store. Writable as an id or as the ISO code in preferredCurrency; only an enabled currency is taken (else 422). */
	preferredCurrencyId: number | null;
	/** ISO 4217 code of preferredCurrencyId. */
	preferredCurrency: string | null;
	/** The address used for billing unless another is chosen. */
	defaultBillingAddressId: number | null;
	/** The address used for delivery unless another is chosen. */
	defaultShippingAddressId: number | null;
	/** When the party was made. ISO 8601, UTC. */
	createdAt: string | null;
	/** When it last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** Address: A postal address of a party - for billing, delivery or both. Documents keep a frozen copy; changing an address never rewrites a quote or order. */
interface CbxAddressResource {
	/** The address's id. */
	id: number;
	/** The party it belongs to. */
	partyId: number | null;
	/** A name for it, e.g. Head office. */
	label: string | null;
	/** Who receives post there. */
	recipientName: string | null;
	/** Company line. */
	organization: string | null;
	/** Phone number for this address. */
	phone: string | null;
	/** E-mail address for this address. */
	email: string | null;
	/** Street and number. */
	line1: string | null;
	/** Second address line. */
	line2: string | null;
	/** Postal code. */
	postalCode: string | null;
	/** City. */
	city: string | null;
	/** ISO 3166-1 alpha-2. */
	countryCode: string | null;
	/** ISO 3166-2 code of the state or province. */
	subdivisionCode: string | null;
	/** Tax / VAT number for documents to this address. */
	taxId: string | null;
	/** Which kind of number taxId is, e.g. eu_vat. */
	taxIdType: string | null;
	/** What a check of taxId said. */
	taxIdValidationStatus: string | null;
	/** When taxId was checked. ISO 8601, UTC. */
	taxIdValidatedAt: string | null;
	/** When it was added. ISO 8601, UTC. */
	createdAt: string | null;
	/** When it last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** Account request: A person's request for a company account: to become a sales partner, or to buy as a company (requestType). Pending until the store approves or declines it; approved, the person belongs to companyId. */
interface CbxAccountRequestResource {
	/** The request's id. */
	id: number;
	/** sales_partner (to sell on) or direct_customer (a company account to buy with). */
	requestType: "sales_partner" | "direct_customer";
	/** pending, approved or rejected. */
	status: "pending" | "approved" | "rejected";
	/** Who asked. */
	person: CbxPartyRef | null;
	/** The company name as the person typed it - not the company's record. */
	companyAsTyped: string | null;
	/** The other answers of the request form, by field name (informative). */
	companyInfo: {  };
	/** The company the person belongs to once approved. */
	companyId: number | null;
	/** What the store wrote with its decision. */
	decisionNote: string | null;
	/** The back-office user who decided. */
	decidedById: number | null;
	/** When the person asked. ISO 8601, UTC. */
	requestedAt: string | null;
	/** When the store decided. ISO 8601, UTC. */
	decidedAt: string | null;
	/** When the record was made. ISO 8601, UTC. */
	createdAt: string | null;
	/** When it last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** Agent request: A customer's request to shop through an AI agent, where the store decides who may. */
interface CbxAgentRequestResource {
	/** The request's id. */
	id: number;
	/** The customer account asking. */
	customerId: number | null;
	/** The customer's name. */
	name: string;
	/** The customer's e-mail. */
	email: string | null;
	/** The company they named. */
	company: string | null;
	/** Which AI software they want to use. */
	software: string | null;
	/** What they want it for. */
	purpose: string;
	/** What the agent should be allowed: browse, quote or order. */
	intent: string;
	/** pending, approved or declined. */
	status: string;
	/** The language they asked in. */
	language: string | null;
	/** What the store wrote with its decision. */
	decisionNote: string | null;
	/** The back-office user who decided. */
	decidedById: number | null;
	/** When they asked. ISO 8601, UTC. */
	requestedAt: string | null;
	/** When the store decided. ISO 8601, UTC. */
	decidedAt: string | null;
}

/** Agent connection: What a customer lets one connected AI assistant order: per order and per calendar month (net). One row per connection that has limits. */
interface CbxAgentConnectionResource {
	/** The row's id. */
	id: number;
	/** The customer account the connection acts for. */
	customerId: number | null;
	/** At most this much per order (net, store currency); null for no limit. A decimal string. */
	orderLimitNet: string | null;
	/** At most this much per calendar month (net); null for no limit. A decimal string. */
	orderLimitMonthNet: string | null;
	/** When the limits last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** Invitation: An invitation to an account in the shop - into a company with a role, or a plain customer account. Never carries the link or its token. */
interface CbxInvitationResource {
	/** The invitation's id. */
	id: number;
	/** Where it was sent. */
	email: string;
	/** First name. */
	firstName: string | null;
	/** Last name. */
	lastName: string | null;
	/** Language of the e-mail and the page. */
	language: string | null;
	/** sales_partner (an employee of a sales partner) or direct_customer (a direct customer, with or without a company). */
	kind: string;
	/** The company the person joins. */
	companyId: number | null;
	/** The role in that company. */
	role: string | null;
	/** The personal line in the e-mail. */
	note: string | null;
	/** sent, opened, accepted, withdrawn or expired. */
	status: string;
	/** The back-office user who invited. */
	invitedById: number | null;
	/** Who invited, as named in the e-mail. */
	invitedByName: string | null;
	/** How often it was sent again. */
	timesSentAgain: number;
	/** The shop account it led to. */
	customerId: number | null;
	/** The person had an account already and was added right away. */
	existingAccount: boolean;
	/** When it was (last) sent. ISO 8601, UTC. */
	sentAt: string | null;
	/** When the link was first opened. ISO 8601, UTC. */
	openedAt: string | null;
	/** Until when the link works. ISO 8601, UTC. */
	expiresAt: string | null;
	/** When it was accepted. ISO 8601, UTC. */
	acceptedAt: string | null;
	/** When the store withdrew it. ISO 8601, UTC. */
	withdrawnAt: string | null;
	/** When the invitation was made. ISO 8601, UTC. */
	createdAt: string | null;
	/** When it last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** System access: An access for a purchasing or ERP system (ConfigboxMachineAccess): the request and the access are one row - which system, for which company, what it may do, its limits and status. Never carries a secret. */
interface CbxMachineAccessResource {
	/** The access's id. */
	id: number;
	/** company, partner or personal - whose account the system orders for. */
	kind: string | null;
	/** The company (party id) the system orders for; null for a personal account. */
	companyId: number | null;
	/** The customer account that asked for it. */
	customerId: number | null;
	/** The name the customer gave the access. */
	name: string | null;
	/** Which purchasing or ERP system. */
	software: string | null;
	/** read, quotes or orders. */
	powers: string | null;
	/** client_secret, private_key_jwt or api_key. */
	authMethod: string | null;
	/** At most this much per order (net); null for no limit. A decimal string. */
	orderLimitNet: string | null;
	/** At most this much per calendar month (net); null for no limit. A decimal string. */
	orderLimitMonthNet: string | null;
	/** cxml, oci or empty for no PunchOut. */
	punchoutProtocol: string | null;
	/** pending, active, declined or revoked. */
	status: string | null;
	/** The OAuth client id of the access, once active. */
	clientId: string | null;
	/** When it was requested. ISO 8601, UTC. */
	requestedAt: string | null;
	/** When it became active. ISO 8601, UTC. */
	activatedAt: string | null;
	/** When its current secret was made. ISO 8601, UTC. */
	secretSetAt: string | null;
	/** When it was ended. ISO 8601, UTC. */
	revokedAt: string | null;
	/** When it last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** Territory: Where a sales partner sells: a country, or one region of it. Two partners may hold the same territory. */
interface CbxTerritoryResource {
	/** The assignment's id. */
	id: number;
	/** The sales partner (a company id). */
	salesPartnerId: number | null;
	/** ISO 3166-1 alpha-2. */
	countryCode: string | null;
	/** ISO 3166-2 code of a state or province; empty for the whole country. */
	regionCode: string | null;
	/** When it was assigned. ISO 8601, UTC. */
	createdAt: string | null;
	/** When it last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** Partner product rate: A sales partner's own commission and overage share for one product - the first thing the commission resolution looks at. */
interface CbxPartnerProductRateResource {
	/** The rate's id. */
	id: number;
	/** The sales partner (a company id). */
	salesPartnerId: number | null;
	/** The product. */
	productId: number | null;
	/** Commission in percent of the net value at the store's price; null leaves it to the next rule. A decimal string. */
	commissionPercent: string | null;
	/** The partner's share of what it charges above the store's price, in percent; null leaves it to the next rule. A decimal string. */
	overagePercent: string | null;
	/** When it was made. ISO 8601, UTC. */
	createdAt: string | null;
	/** When it last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** Customer-group product rate: A product's commission and overage share for the sales partners of one customer group (the group of the partner's company). */
interface CbxGroupProductRateResource {
	/** The rate's id. */
	id: number;
	/** The product. */
	productId: number | null;
	/** The customer group of the partner's company. */
	customerGroupId: number | null;
	/** Commission in percent; null overrides nothing. A decimal string. */
	commissionPercent: string | null;
	/** Overage share in percent; null overrides nothing. A decimal string. */
	overagePercent: string | null;
	/** When it was made. ISO 8601, UTC. */
	createdAt: string | null;
	/** When it last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** Regional sales manager: One of the store's own staff who looks after sales partners. A company names one in regionalManagerId. */
interface CbxRegionalManagerResource {
	/** The manager's id. */
	id: number;
	/** The back-office login, when the manager has one. */
	platformUserId: number | null;
	/** First name. */
	firstName: string | null;
	/** Last name. */
	lastName: string | null;
	/** The name shown to partners. */
	displayName: string | null;
	/** E-mail address. */
	email: string | null;
	/** Phone number. */
	phone: string | null;
	/** Internal notes. */
	notes: string | null;
	/** Whether the manager is active. */
	active: boolean;
	/** When the record was made. ISO 8601, UTC. */
	createdAt: string | null;
	/** When it last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** PunchOut account: A purchasing system that punches out into the shop (OCI or cXML) and the customer account it shops as. The secret is never shown. */
interface CbxPunchoutAccountResource {
	/** The account's id. */
	id: number;
	/** A name for the purchasing system. */
	title: string | null;
	/** oci or cxml. */
	protocol: string | null;
	/** The user name (OCI) or identity (cXML) the system logs in with. */
	identity: string | null;
	/** The customer account its carts belong to. */
	customerId: number | null;
	/** Whether the account may log in. */
	active: boolean;
	/** When the system last punched out. ISO 8601, UTC. */
	lastUsedAt: string | null;
	/** When the account was made. ISO 8601, UTC. */
	createdAt: string | null;
	/** When it last changed. ISO 8601, UTC. */
	updatedAt: string | null;
}

/** Checkout order (classic): An order of the classic checkout (the one in use while Commerce is off): status, customer addresses, positions and net total. */
interface CbxCheckoutOrderResource {
	/** The order's id. */
	id: number;
	/** The order status id (the store's own list of statuses). */
	status: number;
	/** Whether it is paid. */
	paid: boolean;
	/** When it was paid. ISO 8601, UTC. */
	paidAt: string | null;
	/** The customer's comment. */
	comment: string | null;
	/** The store it was placed in. */
	storeId: number;
	/** The customer account. */
	customerId: number | null;
	/** ISO 4217 code of the base currency. */
	currency: string | null;
	/** The customer as frozen with the order. */
	customer: { billing: { company: string | null; firstName: string | null; lastName: string | null; line1: string | null; line2: string | null; postalCode: string | null; city: string | null; countryCode: string | null; email: string | null; phone: string | null }; shipping: { company: string | null; firstName: string | null; lastName: string | null; line1: string | null; line2: string | null; postalCode: string | null; city: string | null; countryCode: string | null; email: string | null; phone: string | null }; vatNumber: string | null; language: string | null };
	/** The configured products ordered. */
	positions: Array<{ id: number; productId: number; productTitle: string; sku: string; quantity: number; priceNet: string | null; lineNet: string | null; weight: number | null }>;
	/** Net total of the positions. A decimal string. */
	totalNet: string | null;
	/** When it was placed. ISO 8601, UTC. */
	createdAt: string | null;
}

/** Commerce settings: How Commerce is set up in this store: whether it is on, how quotes are priced and how long they are valid, whether partners must name their customers, how company accounts and AI agents are handled. One resource, id 1. Written in the back office and through the settings entity. */
interface CbxCommerceSettingsResource {
	/** Always 1. */
	id: number;
	/** off (classic checkout only), eval (both) or live. */
	mode: "off" | "eval" | "live";
	/** auto or on_request - how quotes are priced unless a company says otherwise. */
	quotePricingMode: string;
	/** How many days a quote can be accepted. */
	quoteValidityDays: number;
	/** Whether sales partners are switched on. */
	salesPartnersEnabled: boolean;
	/** required or optional - whether partners' documents must name the customer. */
	customerDisclosure: string;
	/** Whether territories are switched on. */
	territoriesEnabled: boolean;
	/** How company accounts come about (off, self-service or on request). */
	companyAccountMode: string;
	/** Who may shop through an AI agent. */
	agentAccessMode: string;
	/** Whether orders AI agents place wait for the store's approval. */
	agentOrdersHeld: boolean;
	/** How many days an invitation link works. */
	invitationValidityDays: number;
}
