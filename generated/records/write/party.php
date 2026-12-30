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
 * WRITE shape of one #__cbx_party record - the storage-data object
 * Rovexo\CbxCore\Customer\Models\PartyModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordParty.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $buyer_company_name          Company name — The company a person buys for, given with buyer type `company`. Copied onto the billing address of new orders and quotes. Not the name of a company account (see companies).
 * @property string          $buyer_reference             Buyer reference — EN 16931 BT-10: the reference the customer wants on its e-invoices; for German public-sector buyers the Leitweg-ID that XRechnung requires. An order can carry its own; empty here falls back to the customer's company.
 * @property string          $buyer_type                  Buys as — What the customer said at checkout, in the quote request or in the customer area ("I'm buying as"): `private` (a consumer: prices with VAT, consumer rights such as withdrawal) or `company` (a business). Null: not chosen yet - asked at the next checkout. Company accounts, sales partners and PunchOut buyers are always treated as `company`, whatever this says. Changing it never changes orders or quotes already made; they keep their own `buyerType`.
 * @property string          $buyer_type_changed_at       Buyer type set at — When `buyerType` was set last, UTC. Written by the store, never send it.
 * @property string          $buyer_type_source           Buyer type set by — Where `buyerType` was set last: `checkout`, `quote_request`, `account` (customer area), `staff` (back office), `store` (a store's own code). Written by the store, never send it.
 * @property string          $created_at                  Created — When this record was first written. Set once, on insert, and maintained automatically - never send it.
 * @property int|string|null $default_billing_address_id  Default billing address — Address pre-selected for invoicing. Documents keep their own address references, so changing this does not alter an order that already exists.
 * @property int|string|null $default_shipping_address_id Default delivery address — Address pre-selected for delivery. Documents keep their own address references.
 * @property string          $display_name                Display name — The name used wherever the party is shown as one string. For an organization this is the company name; for a person it is normally derived from the first and last name.
 * @property string          $email                       Email — Primary contact address for the party.
 * @property string          $first_name                  First name — Given name. Meaningful when `kind` is a person.
 * @property int|string      $id                          Identifies the record on an update; empty or absent on a create.
 * @property bool|string     $is_anonymous                Details withheld — Allows the sales partner to withhold this customer's details.
 * @property string          $kind                        Party type — Whether this party is a person or an organization. Decides which name fields carry meaning: a person uses `first_name`/`last_name`, an organization uses `display_name`.
 * @property string          $last_name                   Last name — Family name. Meaningful when `kind` is a person.
 * @property int|string|null $owner_agent_party_id        Customer of — The sales partner who keeps this customer. Empty for your own, direct customers.
 * @property string          $phone                       Phone — Primary contact number for the party. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known.
 * @property int|string      $platform_user_id            Host user account — Id of the matching user in the host system (the Joomla or WordPress user). Empty for a party that has no login.
 * @property int|string      $preferred_currency_id       Preferred currency — ID of the currency (GET /currencies) new quotes for this party are made in; null leaves it to the company or the store. Only an enabled currency is accepted; one disabled later counts as null. The commerce REST API (/v1/companies, /v1/parties) also takes the ISO code as `preferredCurrency`.
 * @property string          $tax_id                      Tax ID — Tax registration number used as a hint; the address is authoritative for tax.
 * @property string          $tax_id_type                 Tax ID type — Which scheme `tax_id` belongs to, e.g. an EU VAT number or an ABN. Determines how it is interpreted, not whether it is valid.
 * @property string          $updated_at                  Last changed — When this record was last written. Maintained automatically - never send it.
 *
 * Not part of this object - these property types assemble no value of their own:
 *   - addresses (childentries)
 */
class ConfigboxWriteParty extends stdClass {}
