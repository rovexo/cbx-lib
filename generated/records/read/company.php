<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Customer\Models\CompanyModel::getPropertyDefinitions()
 * Table:      #__cbx_company
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Customer\Models\CompanyModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_company record, as returned by
 * Rovexo\CbxCore\Customer\Models\CompanyModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/company.json.
 *
 * @property ?string $address_line1                           Street — First line of the company's address. [varchar(255) NULL]
 * @property ?string $address_line2                           Address line 2 — Second line of the company's address. [varchar(255) NULL]
 * @property ?string $agent_access                            AI agent use — The company's (or sales partner's) level in the decision whether an AI agent may act for its people: `inherit` - as the levels above say (the store setting `agent_access_company` or `agent_access_partners`, then the customer group's `agent_access`); `everyone` - allowed; `on_request` - not until a request is approved; `none` - not allowed. Each person's own `agent_use` can say otherwise; the most specific level that is not `inherit` decides. Read only while the company is approved. [varchar(16) NULL; logical: enum]
 * @property ?string $application_note                        Application note — Asked of a person who requests a sales partner account; their answer is kept with the request. Not used on the company record. [varchar(255) NULL]
 * @property ?string $applied_at                              Added at — When the store added the company (UTC). [datetime NULL]
 * @property ?string $buyer_reference                         Buyer reference — EN 16931 BT-10: the reference the company wants on its e-invoices; for German public-sector buyers the Leitweg-ID that XRechnung requires. An order can carry its own. [varchar(255) NULL]
 * @property string  $change_requested                        Change requested — Read-only. 1 while the sales partner has asked to change its company details and the store has not decided yet; the request itself is decided in the company form (saving applies it) or declined. [tinyint(1) NOT NULL; logical: enum]
 * @property ?string $city                                    City — City of the company's address. [varchar(255) NULL]
 * @property ?float  $commission_percent                      Commission — The partner's commission, as a percentage of the net value of what it sells. Empty = the store's default. A product's own percentage wins over this one; a `sales-partner-product` row wins over both. [decimal(5,2) NULL; applies when company_type in [sales_partner] and override_commission in [1]]
 * @property ?string $company_email                           Company e-mail — The company's general e-mail address. The welcome e-mail goes here too. [varchar(255) NULL]
 * @property string  $company_name                            Company name — The company's name, as it is printed on its quotes and orders. [varchar(255) NOT NULL; form-required]
 * @property ?string $company_phone                           Company phone — The company's phone number. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NULL]
 * @property string  $company_type                            Company type — What the company is to the store: `direct_customer` buys for itself, `sales_partner` sells the store's products on. The partner settings (partner code, pricing mode, customer disclosure, commission, overage, product rates, regional sales manager, territories) only mean something for a `sales_partner`; they are ignored for a `direct_customer`. [varchar(16) NOT NULL; form-required; logical: enum]
 * @property ?string $contact_first_name                      Contact first name — First name of the person the store talks to at the company. [varchar(255) NULL]
 * @property ?string $contact_last_name                       Contact last name — Last name of the person the store talks to at the company. [varchar(255) NULL]
 * @property ?string $contact_role                            Contact position — The contact person's position at the company. [varchar(255) NULL]
 * @property ?string $country_code                            Country — Country of the company's address, as a two-letter ISO code (AT, DE, …). [varchar(255) NULL]
 * @property ?int    $country_id                              Country (reference) — The country of the company's address, as the id of a country in the store's list. Kept in step with `country_code`: set either one. [int unsigned NULL; references country]
 * @property ?int    $county_id                               County — The county of the company's address, as the id of a county of the chosen state. Only where the store keeps counties for that state. [int unsigned NULL; references county]
 * @property ?string $created_at                              Created at — When the record was created (UTC). [datetime NULL]
 * @property string  $customer_disclosure                     Customer disclosure — Whether the partner must name the customer a document is for: `required`, `optional` (it may raise documents for a customer it does not disclose), or `inherit` (the store's setting). [varchar(16) NOT NULL; logical: enum; applies when company_type in [sales_partner]]
 * @property ?int    $customer_group_id                       Customer group — The customer group everybody who signs in for the company gets, which decides their prices. REQUIRED for a `sales_partner`: creating or updating one without a group is refused. Optional for a `direct_customer`: empty leaves each person in the group of their own account. [int unsigned NULL; references customer-group]
 * @property ?string $decided_at                              Status changed at — When the store last changed the status (UTC). [datetime NULL]
 * @property ?int    $decided_by_user_id                      Decided by — The host user id of whoever last changed the status. Empty when done from the CLI or with an API key. [int unsigned NULL]
 * @property ?string $decision_note                           Message to the suspended company — The store's message to a suspended sales partner: its employees see it in the storefront partner area (and get it as `messageFromStore` from the storefront tools) while the company is `suspended`. No e-mail is sent. Cleared when the status goes back to `approved`. [varchar(255) NULL; applies when company_type in [sales_partner] and status in [suspended]]
 * @property string  $employee_visibility                     What employees see — What the partner's employees (not its supervisors) see: `own` (the quotes and orders they raised or bought themselves), `all` (every document of the partner), `inherit` (the store setting `partner_employee_visibility`). Partners that existed before 3.8.265 were set to `all`. [varchar(16) NOT NULL; logical: enum; applies when company_type in [sales_partner]]
 * @property ?string $geo_hash                                Address fingerprint — A hash of the address the coordinates were looked up for; a changed address is looked up again. Read-only. [char(40) NULL]
 * @property ?string $geo_source                              Coordinates from — How `latitude` and `longitude` came about: `manual` (entered - kept when the address changes), `osm` or `google` (looked up from the address), empty while there are none. Read-only. [varchar(16) NULL]
 * @property int     $id                                      ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?float  $latitude                                Latitude — Latitude of the partner's pin on the dealer locator, in decimal degrees (WGS 84). Looked up from the address on saving unless set together with `longitude`; a pair that was set is kept (`geo_source` `manual`). Send both empty to have them looked up again. [decimal(9,6) NULL; applies when company_type in [sales_partner]]
 * @property string  $locator_listed                          Shown on the dealer locator — Whether the sales partner is listed on the storefront dealer locator (`1`, default) or left off it (`0`). Only approved (not suspended) sales partners are listed either way, and only while the store has the dealer locator switched on. [tinyint(1) unsigned NOT NULL; logical: boolean; applies when company_type in [sales_partner]]
 * @property ?string $logo                                    Logo — The sales partner's logo, shown on its details in the storefront dealer locator. The file name of the original upload; the resized copy the locator shows (at most 480 x 240 pixels, WebP) is `logo_locator_href`. [varchar(255) NULL; applies when company_type in [sales_partner]]
 * @property string  $logo_href                               derived; URL of `logo`, '' when unset
 * @property string  $logo_locator_href                       derived; URL of the locator mutation of `logo`, '' when unset
 * @property string  $logo_locator_path                       derived; filesystem path of the locator mutation of `logo`, '' when unset
 * @property string  $logo_path                               derived; filesystem path of `logo`, '' when unset
 * @property ?float  $longitude                               Longitude — Longitude of the partner's pin on the dealer locator, in decimal degrees (WGS 84). See `latitude`. [decimal(9,6) NULL; applies when company_type in [sales_partner]]
 * @property string  $may_place_orders                        May place orders — Whether the partner can place orders and accept quotes. When off it can only raise quotes. [tinyint(1) NOT NULL; logical: boolean; applies when company_type in [sales_partner]]
 * @property ?float  $overage_percent                         Overage share — The share of the overage (what the partner sells for above the store's price) that the partner keeps, as a percentage. Empty = the store's default. Same precedence as the commission. [decimal(5,2) NULL; applies when company_type in [sales_partner] and override_overage in [1]]
 * @property string  $override_commission                     Own commission — Whether the partner has a commission of its own (`commission_percent`). Off, the store's default applies. Turned on by itself when a percentage is sent without it. [tinyint(1) NOT NULL; logical: boolean; applies when company_type in [sales_partner]]
 * @property string  $override_overage                        Own overage share — Whether the partner has an overage share of its own (`overage_percent`). Off, the store's default applies. Turned on by itself when a percentage is sent without it. [tinyint(1) NOT NULL; logical: boolean; applies when company_type in [sales_partner]]
 * @property ?string $partner_code                            Partner code — The store's own code for the company (its ERP or contract number). Unique among the sales partners; empty when the store does not use codes. [varchar(64) NULL; applies when company_type in [sales_partner]]
 * @property ?string $partner_line_prices                     May change prices for its customers — The sales partner's own level in whether it may set what it charges its customers per quote line: `inherit` - its customer group's `partner_line_prices`, else the store setting; `allow`; `deny`. The most specific level that is not `inherit` decides. Read for sales partners only. [varchar(16) NULL; logical: enum; applies when company_type in [sales_partner]]
 * @property ?int    $party_id                                Company party — The organization party that stands for the company on quotes and orders. Created with the record; its people are the parties that work at it. Read-only. [int unsigned NULL]
 * @property ?string $postal_code                             Postal code — Postal code of the company's address. [varchar(255) NULL]
 * @property ?int    $preferred_currency_id                   Preferred currency — ID of the currency (GET /currencies) the company's people see prices and new quotes in; null for the store's default currency. Only an enabled currency is accepted; one disabled later counts as null. The commerce REST API (/v1/companies, /v1/parties) also takes the ISO code as `preferredCurrency`. [int unsigned NULL]
 * @property string  $pricing_mode                            Quote pricing — How this partner's quotes get their prices: `auto` (calculated at once), `on_request` (released by the store), `inherit` (the customer group's `quote_pricing_mode`, else the store's setting). [varchar(16) NOT NULL; logical: enum; applies when company_type in [sales_partner]]
 * @property ?int    $regional_sales_manager_id               Regional sales manager — The regional sales manager who looks after the partner (see regional-sales-manager). Empty = nobody is assigned yet. [int unsigned NULL; references regional-sales-manager; applies when company_type in [sales_partner]]
 * @property ?string $regional_sales_manager_id_display_value derived; display value of the referenced record, NULL when unset
 * @property ?string $registration_number                     Registration number — The company's number in its commercial register. [varchar(255) NULL]
 * @property ?string $sales_region                            Sales region — The region or market the company sells in. [varchar(255) NULL; applies when company_type in [sales_partner]]
 * @property ?int    $state_id                                State or province — The state or province of the company's address, as the id of a state of the chosen country. Empty when the country has none or none was chosen. [int unsigned NULL; references state]
 * @property string  $status                                  Status — Whether the company is active (`approved`) or paused (`suspended`). Only the employees of an active partner can keep customers and raise documents for them. A company is not applied for or approved - the store keeps it; what is approved is each employee. Writing a new status stamps `decided_at` and fires the `partner.decided` webhook. [varchar(16) NOT NULL; logical: enum]
 * @property ?string $tax_id                                  VAT ID — The company's VAT identification number. [varchar(255) NULL]
 * @property array   $territories                             Sales territories — The sales partner's territories, as a list of codes: a two-letter ISO country code for a whole country (`AT`), an ISO 3166-2 code for a state or province (`AT-7`, `US-CA`). Writing the list replaces the partner's territories; leaving the field out keeps them. Ignored for a `direct_customer` and while the store has sales territories switched off. An overlap with another partner is allowed. [derived, a shape the property declares - see the JSON schema; applies when company_type in [sales_partner]]
 * @property ?string $updated_at                              Updated at — When the record was last changed (UTC). [datetime NULL]
 * @property ?string $website                                 Website — The company's website. [varchar(255) NULL]
 * @property ?string $welcome_sent_at                         Welcome e-mail sent at — When the welcome e-mail last went out (UTC). Empty when none was sent. [datetime NULL]
 */
class ConfigboxRecordCompany extends stdClass {}
