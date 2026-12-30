<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Sales\Models\QuoteModel::getPropertyDefinitions()
 * Table:      #__cbx_quote
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Sales\Models\QuoteModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_quote record, as returned by
 * Rovexo\CbxCore\Sales\Models\QuoteModel::getRecord() and ::getRecords().
 *
 * getRecord() and getRecords() HYDRATE into this class (KenedoModel::hydrateRecord()); it
 * extends stdClass so dynamic properties stay allowed and consumers keep their loose ways.
 * It holds shape only - no methods, no logic, ever (see the type-generation docs).
 * Numeric columns arrive as real ints and floats - KenedoModel::castRecordValues() converts
 * them on read. Everything else is a string; the column type each field maps to is noted.
 *
 * THIS IS THE IN-PROCESS SHAPE, NOT THE API RESPONSE. The API projects a record before
 * answering (ConfigboxApiRecord::project): translatables become a language map and lose the
 * flat <field>_<languageTag> keys below, and writeOnly fields are dropped. What a client
 * receives is generated/schemas/read/quote.json.
 *
 * @property ?int    $author_party_id           Raised by — The party that authored the quote. [int unsigned NULL; form-required; references party]
 * @property ?int    $billing_address_id        Billing address — Address used for invoicing. A frozen reference - editing the address record does not rewrite a document that already used it. [int unsigned NULL; references address]
 * @property ?string $buyer_note                Note from the buyer — What the buyer wrote when raising the document: a delivery wish, a question about the configuration, context for whoever prices a request. [varchar(255) NULL]
 * @property ?string $buyer_type                Buyer type — Whether the buyer said they buy as a private person (`private`: a consumer - prices with VAT, the consumer texts and the right of withdrawal) or for a company (`company`), frozen when the quote was made; it never changes with the customer afterwards. Carried into the order when the quote is accepted - no switch at acceptance. Null for quotes made before this was recorded: then the old guess applies (a company name or VAT ID on the billing address, an intra-EU VAT-free delivery, PunchOut, a company account or sales partner make a business). [varchar(16) NULL; logical: enum]
 * @property ?string $buyer_type_source         Buyer type source — Where `buyerType` came from: `checkout`, `quote_request`, `quote` (taken from the accepted quote), `company_account`, `partner`, `punchout`, `store_fixed` (the store sells to one side only), `staff`, `store` (a store's own code). [varchar(24) NULL]
 * @property ?float  $cart_discount             Discount from the cart — The customer-group discount the cart carried, a fixed amount. The quote's discount is this plus discount_pct of the lines' net. [decimal(20,4) NULL]
 * @property ?float  $commission_pct            Commission — Agent commission on this quote, as a percentage of its value. [decimal(5,2) NULL]
 * @property ?float  $commission_total          Commission — What the sales partner earns as commission: each line's net value at the store's price times the percentage frozen onto the line. Empty without a sales partner. [decimal(20,4) NULL]
 * @property ?int    $converted_order_id        Converted to order — The sales order this quote became when it was accepted. Empty while the quote is still open. [int unsigned NULL]
 * @property ?string $cost_center               Cost centre — The cost centre the buyer books the purchase to. Free text (64 characters), printed on the document; the store does not interpret it. [varchar(255) NULL]
 * @property ?string $created_at                Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL]
 * @property ?int    $created_by_party_id       Created by — The party that raised this record - an agent, or the customer themselves. [int unsigned NULL]
 * @property string  $currency                  Currency code — ISO 4217 code the document's amounts are expressed in, frozen with the document - never relabelled when the store's currency is edited later. [char(3) NOT NULL]
 * @property ?int    $currency_id               Currency — ID of the currency (see /currencies) every amount of the quote is in. Writable only while the quote is a draft (status draft, no approval pending); a quote that has been sent or requested keeps its currency - a change is refused with 422. [int unsigned NULL]
 * @property ?float  $currency_rate             Exchange rate — The currency's rate against the base currency when the quote was made (amount = base amount x rate). Empty for an old quote in another currency than the base one, whose rate was not recorded. [decimal(10,5) NULL]
 * @property ?int    $customer_party_id         Customer — The party this quote is for. [int unsigned NULL; form-required; references party]
 * @property ?string $customer_reference        Customer reference — The buyer's own reference for the document - typically a purchase order number. Free text, printed on the document; the store does not interpret it. [varchar(255) NULL]
 * @property string  $customer_undisclosed      Customer not disclosed — True when a sales partner raised the document for a customer of its own without naming them. `customer_party_id` then names the partner's own person, not the end customer. Set when the document is raised. [tinyint(1) NOT NULL; logical: boolean]
 * @property ?string $deal_closed_at            Deal closed — When the deal was won or lost - empty while it is open. [datetime NULL]
 * @property ?string $deal_expected_close_date  Deal expected close date — When the sales partner expects to close the deal. Pipedrive expected_close_date, Salesforce CloseDate. [date NULL]
 * @property ?string $deal_lost_at              Deal lost — When the deal was lost. [datetime NULL]
 * @property ?string $deal_lost_reason          Deal lost reason — Why the sales partner lost the deal, in its words. Empty unless the deal is lost. [varchar(255) NULL]
 * @property ?int    $deal_probability          Deal win probability — Win probability in percent: the stage's default when the deal moved there, 100 when won, 0 when lost. [tinyint unsigned NULL]
 * @property ?string $deal_stage_changed_at     Deal stage changed — When the deal last moved to another stage. [datetime NULL]
 * @property ?int    $deal_stage_id             Deal stage — ID of the deal stage (entity deal-stage) the sales partner's deal is in. Empty for a quote no sales partner raised. Pipedrive stage_id; the stage's key maps to Salesforce StageName. [int unsigned NULL]
 * @property ?string $deal_status               Deal status — `open`, `won` or `lost` - the sales partner's outcome with its customer, separate from `status` (the quote's own lifecycle). A quote that became an order is won. Empty for a quote no sales partner raised. [varchar(16) NULL; logical: enum]
 * @property ?string $deal_won_at               Deal won — When the deal was won - marked won, or the quote became an order. [datetime NULL]
 * @property ?float  $discount_pct              Discount — The quote's own discount in percent (0 to 100) of the lines' net after their prices, on top of any customer-group discount from the cart (cart_discount); total_discount is the sum. Changeable while the quote is open and the store setting quote_own_line_prices is on; refused otherwise. [decimal(5,2) NULL]
 * @property ?string $discount_reason           Discount reason — Why the discount was granted. Free text, for audit. [varchar(255) NULL]
 * @property ?string $handed_over_at            Handed over at — When the quote was handed over to a company administrator (see `handedOverFromPartyId`), UTC. Null when it never was. [datetime NULL]
 * @property ?int    $handed_over_from_party_id Handed over from — The party (a member of a buying company) whose quote this was before a company administrator took them out of the company account. The quote then went to that administrator (`authorPartyId`, and `customerPartyId` where it was the member); this keeps who made it. Null for a quote that was never handed over. [int unsigned NULL]
 * @property int     $id                        ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?float  $list_total_gross          List total, gross — The list total with tax. [decimal(20,4) NULL]
 * @property ?float  $list_total_net            List total, net — The lines at their list prices - what the products calculated - before any discount. The quote's totals are at the store's prices, which are the approver prices where one was set. [decimal(20,4) NULL]
 * @property ?float  $list_total_tax            List total, tax — The tax on the list total, at the lines' rates. [decimal(20,4) NULL]
 * @property ?float  $overage_total             Overage share — The sales partner's share of what it charges its customer above the store's price. Zero while the partner has entered no customer prices. [decimal(20,4) NULL]
 * @property ?float  $partner_total_gross       Partner's total to its customer, gross — What the sales partner charges its customer, with tax. Empty while the partner has entered no prices. [decimal(20,4) NULL]
 * @property ?float  $partner_total_net         Partner's net total to its customer — Net total at the prices the sales partner charges its own customer. Empty while the partner has entered none; the store's totals are never changed by it. [decimal(20,4) NULL]
 * @property ?float  $partner_total_tax         Partner's total to its customer, tax — The tax on what the sales partner charges its customer, at the lines' rates. Empty while the partner has entered no prices. [decimal(20,4) NULL]
 * @property string  $pricing_mode              Pricing mode — How the quote gets its prices. `auto` (automatic pricing): calculated when it was raised. `on_request` (manual pricing): the buyer sees no prices until the store sets and releases them, which moves `status` from `requested` (Price requested) to `sent` (Awaiting acceptance). [varchar(16) NOT NULL; logical: enum]
 * @property string  $quote_number              Quote number — Human-readable reference shown to the customer. Assigned on creation and unique per store. [varchar(40) NOT NULL]
 * @property ?string $released_at               Prices released at — When the store released the prices of a quote priced on request. Empty for a quote that was calculated, and for one still waiting. [datetime NULL]
 * @property ?int    $released_by_user_id       Prices released by — Id of the person (the host system's user account) who released the prices - in the back office, on the website's pricing or approvals page. Empty when the prices were calculated, or released by an API token or the command line, which act for no person. [int unsigned NULL]
 * @property string  $released_in_back_office   Released in the back office — True when the prices were released by a back-office user (Magento's admin user), whose id releasedById is then. Always false where back-office users and website accounts are one (Joomla, WordPress). [tinyint(1) unsigned NOT NULL; logical: boolean]
 * @property ?string $requested_at              Prices requested at — When the buyer asked for prices of a quote priced by hand (the last time, after an amendment). Empty for a quote priced automatically. [datetime NULL]
 * @property ?int    $sales_partner_id          Sales partner — ID of the sales partner (the company) that raised the quote for a customer of its own. Empty when the buyer raised it for themselves. [int unsigned NULL; references company]
 * @property ?int    $shipping_address_id       Delivery address — Address used for delivery. A frozen reference. [int unsigned NULL; references address]
 * @property string  $source                    Source — Where this record came from: the storefront, an import, or someone creating it by hand. [varchar(16) NOT NULL; logical: enum]
 * @property string  $status                    Status — Where the document stands in its lifecycle. [varchar(16) NOT NULL; logical: enum]
 * @property ?string $tax_treatment             VAT treatment — How the quote is taxed, decided when it was made. `domestic`: delivered in the store's own country, VAT charged. `intra_eu_exempt`: delivered to another EU member state, to a buyer with a VAT ID of that state - VAT-free intra-Community supply. `export_exempt`: delivered outside the EU - VAT-free export. `standard`: VAT charged (a consumer in another member state, or a VAT ID that does not match the buyer's country). `exempt`: VAT-free by the country settings of a store outside the EU. `customer_exempt`: the customer holds a valid tax exemption certificate (no tax; the certificate is named in the document's `taxPlace`). Empty for documents made before the rules were recorded. [varchar(32) NULL; logical: enum]
 * @property float   $total_discount            Discount total — Total reduction applied across the quote. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL]
 * @property float   $total_gross               Gross total — Net total plus tax total. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL]
 * @property float   $total_net                 Net total — Sum of the line totals before tax. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL]
 * @property float   $total_tax                 Tax total — Sum of the tax amounts across the lines. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL]
 * @property ?string $updated_at                Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL]
 * @property ?string $valid_until               Valid until — The last day the quote can be accepted (through the end of that day in the store's time zone); after it the quote is expired and can only be copied. Empty means it does not expire. [date NULL]
 * @property ?int    $vat_id_check_id           VAT ID check record — The stored check (the name and address VIES has on record are kept there). Engine-owned. [int unsigned NULL]
 * @property ?string $vat_id_check_ref          VIES consultation number — The consultation number (requestIdentifier) VIES gave for the check - the proof that it was made. Only a check that named the store's own VAT ID gets one; null otherwise. [varchar(64) NULL]
 * @property ?string $vat_id_check_status       VAT ID check — What the VIES check of the buyer's VAT ID said when the quote was taxed: `valid` (VIES confirmed the VAT ID), `invalid`, `unavailable` (VIES did not answer - VAT charged unless the store accepts and flags; checked again by the scheduled job), `bad_input` (not shaped as a VAT ID of its country), `unsupported` (no service checks IDs of that country), `unchecked`. Null when the quote needed no check (no intra-Community exemption was in question). [varchar(16) NULL; logical: enum]
 * @property ?string $vat_id_checked_at         VAT ID checked at — When the VIES check was made (UTC). [datetime NULL]
 * @property string  $vat_id_not_verified       VAT ID not verified — True when the quote would have been a VAT-free intra-Community supply but VIES did not confirm the VAT ID when it was made. VAT was charged - unless the store's policy is to accept and flag. Stays true after a later re-check confirms the ID: the quote was made without the confirmation. [tinyint unsigned NOT NULL; logical: boolean]
 */
class ConfigboxRecordQuote extends stdClass {}
