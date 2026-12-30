<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Customer\Models\PartyModel::getPropertyDefinitions()
 * Table:      #__cbx_party
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Customer\Models\PartyModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_party record, as returned by
 * Rovexo\CbxCore\Customer\Models\PartyModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/party.json.
 *
 * @property ?string $buyer_company_name          Company name — The company a person buys for, given with buyer type `company`. Copied onto the billing address of new orders and quotes. Not the name of a company account (see companies). [varchar(255) NULL; applies when kind in [person]]
 * @property ?string $buyer_reference             Buyer reference — EN 16931 BT-10: the reference the customer wants on its e-invoices; for German public-sector buyers the Leitweg-ID that XRechnung requires. An order can carry its own; empty here falls back to the customer's company. [varchar(255) NULL]
 * @property ?string $buyer_type                  Buys as — What the customer said at checkout, in the quote request or in the customer area ("I'm buying as"): `private` (a consumer: prices with VAT, consumer rights such as withdrawal) or `company` (a business). Null: not chosen yet - asked at the next checkout. Company accounts, sales partners and PunchOut buyers are always treated as `company`, whatever this says. Changing it never changes orders or quotes already made; they keep their own `buyerType`. [varchar(16) NULL; logical: enum; applies when kind in [person]]
 * @property ?string $buyer_type_changed_at       Buyer type set at — When `buyerType` was set last, UTC. Written by the store, never send it. [datetime NULL]
 * @property ?string $buyer_type_source           Buyer type set by — Where `buyerType` was set last: `checkout`, `quote_request`, `account` (customer area), `staff` (back office), `store` (a store's own code). Written by the store, never send it. [varchar(24) NULL]
 * @property ?string $created_at                  Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL]
 * @property ?int    $default_billing_address_id  Default billing address — Address pre-selected for invoicing. Documents keep their own address references, so changing this does not alter an order that already exists. [int unsigned NULL; references address]
 * @property ?int    $default_shipping_address_id Default delivery address — Address pre-selected for delivery. Documents keep their own address references. [int unsigned NULL; references address]
 * @property string  $display_name                Display name — The name used wherever the party is shown as one string. For an organization this is the company name; for a person it is normally derived from the first and last name. [varchar(255) NOT NULL; form-required]
 * @property ?string $email                       Email — Primary contact address for the party. [varchar(255) NULL]
 * @property ?string $first_name                  First name — Given name. Meaningful when `kind` is a person. [varchar(255) NULL; applies when kind in [person]]
 * @property int     $id                          ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $is_anonymous                Details withheld — Allows the sales partner to withhold this customer's details. [varchar(1) NOT NULL; logical: boolean]
 * @property string  $kind                        Party type — Whether this party is a person or an organization. Decides which name fields carry meaning: a person uses `first_name`/`last_name`, an organization uses `display_name`. [varchar(16) NOT NULL; logical: enum]
 * @property ?string $last_name                   Last name — Family name. Meaningful when `kind` is a person. [varchar(255) NULL; applies when kind in [person]]
 * @property ?int    $owner_agent_party_id        Customer of — The sales partner who keeps this customer. Empty for your own, direct customers. [int unsigned NULL; references party]
 * @property ?string $phone                       Phone — Primary contact number for the party. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NULL]
 * @property ?int    $platform_user_id            Host user account — Id of the matching user in the host system (the Joomla or WordPress user). Empty for a party that has no login. [int unsigned NULL]
 * @property ?int    $preferred_currency_id       Preferred currency — ID of the currency (GET /currencies) new quotes for this party are made in; null leaves it to the company or the store. Only an enabled currency is accepted; one disabled later counts as null. The commerce REST API (/v1/companies, /v1/parties) also takes the ISO code as `preferredCurrency`. [int unsigned NULL]
 * @property ?string $tax_id                      Tax ID — Tax registration number used as a hint; the address is authoritative for tax. [varchar(255) NULL]
 * @property ?string $tax_id_type                 Tax ID type — Which scheme `tax_id` belongs to, e.g. an EU VAT number or an ABN. Determines how it is interpreted, not whether it is valid. [varchar(50) NULL; logical: enum]
 * @property ?string $updated_at                  Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL]
 */
class ConfigboxRecordParty extends stdClass {}
