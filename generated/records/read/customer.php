<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Customer\Models\CustomersModel::getPropertyDefinitions()
 * Table:      #__cbx_users
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Customer\Models\CustomersModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_users record, as returned by
 * Rovexo\CbxCore\Customer\Models\CustomersModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/customer.json.
 *
 * @property string  $agent_use                            AI agent use — The customer's own level in the decision whether an AI agent (a connected assistant, a machine client, a PunchOut account) may act for them: `inherit` - as the levels above say (the store setting for the customer's kind `agent_access_personal` / `agent_access_company` / `agent_access_partners`, then the customer group's `agent_access`, then the company's or sales partner's `agent_access`); `everyone` - allowed; `on_request` - not until a request is approved; `none` - not allowed. The most specific level that is not `inherit` decides. Before 3.8.95 the values were `default`, `enabled` and `blocked`; they are still accepted and read as `inherit`, `everyone` and `none`. Takes effect on the agent's next call; connections are not ended. [varchar(16) NOT NULL; logical: enum]
 * @property string  $billing_address_line_1               Billing address line 1 — Street and number for the invoice. [varchar(255) NOT NULL]
 * @property string  $billing_address_line_2               Billing address line 2 — Additional billing address line. [varchar(255) NOT NULL]
 * @property string  $billing_city                         Billing city — City name for the invoice, as free text. [varchar(255) NOT NULL]
 * @property ?int    $billing_city_id                      Billing city record — Reference to a managed city record, on stores that use one. Mutually exclusive with the free-text `billing_city`. [int unsigned NULL; references city]
 * @property ?string $billing_city_id_display_value        derived; display value of the referenced record, NULL when unset
 * @property string  $billing_company_name                 Billing company — Company name on the invoice. [varchar(255) NOT NULL]
 * @property ?int    $billing_country_id                   Billing Country — The country of the billing address (a `country` id). [int unsigned NULL; form-required; references country]
 * @property ?int    $billing_county_id                    Billing County — The county of the billing address (a `county` id). Empty where the state has none. [int unsigned NULL; references county]
 * @property string  $billing_email                        Billing email — Contact email for invoicing. [varchar(255) NOT NULL; form-required]
 * @property string  $billing_first_name                   Billing first name — First name on the invoice. [varchar(255) NOT NULL; form-required]
 * @property string  $billing_last_name                    Billing last name — Last name on the invoice. [varchar(255) NOT NULL; form-required]
 * @property string  $billing_phone                        Billing phone — Contact phone for invoicing. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NOT NULL]
 * @property string  $billing_postal_code                  Billing postal code — Postal code for the invoice. [varchar(255) NOT NULL]
 * @property ?int    $billing_salutation_id                Billing salutation — Form of address on the invoice. [int unsigned NULL; form-required; references salutation]
 * @property ?string $billing_salutation_id_display_value  derived; display value of the referenced record, NULL when unset
 * @property ?int    $billing_state_id                     Billing State — The state or province of the billing address (a `state` id). Empty where the country has none. [int unsigned NULL; references state]
 * @property ?string $created                              Created — When the customer record was first written. [datetime NULL]
 * @property ?string $custom_1                             Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL]
 * @property ?string $custom_2                             Custom field 2 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL]
 * @property ?string $custom_3                             Custom field 3 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL]
 * @property ?string $custom_4                             Custom field 4 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL]
 * @property ?int    $group_id                             Customer group — Group deciding which price overrides and payment methods apply to this customer. [int unsigned NULL; form-required; references customer-group]
 * @property ?string $group_id_display_value               derived; display value of the referenced record, NULL when unset
 * @property int     $id                                   ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $is_temporary                         Temporary record — Whether this customer was created by a guest checkout rather than a registration. Temporary customers are removed by the cleanup task once their carts expire. [int unsigned NOT NULL; logical: boolean]
 * @property string  $language_tag                         Preferred Language — The language the customer gets e-mails and documents in, as a tag such as en-GB. One of the store's active languages. [varchar(5) NOT NULL]
 * @property string  $newsletter                           Newsletter opt-in — Whether the customer consented to marketing email. [varchar(1) NOT NULL; logical: boolean]
 * @property ?int    $platform_user_id                     Host user account — Id of the matching user in the host CMS. Empty for a guest who never registered. [int unsigned NULL]
 * @property ?int    $preferred_currency_id                Preferred currency — ID of the currency (GET /currencies) the customer sees prices in once signed in; null for the store's default. The company's preferred currency, where the customer buys for one, counts first. [int unsigned NULL]
 * @property string  $shipping_address_line_1              Delivery address line 1 — Street and number for delivery. [varchar(255) NOT NULL]
 * @property string  $shipping_address_line_2              Delivery address line 2 — Additional delivery address line. [varchar(255) NOT NULL]
 * @property string  $shipping_city                        Delivery city — City name for delivery, as free text. Where the store uses a managed city list, `shipping_city_id` carries the reference instead. [varchar(255) NOT NULL]
 * @property ?int    $shipping_city_id                     Delivery city record — Reference to a managed city record, on stores that use one. Mutually exclusive with the free-text `shipping_city`. [int unsigned NULL; references city]
 * @property ?string $shipping_city_id_display_value       derived; display value of the referenced record, NULL when unset
 * @property string  $shipping_company_name                Delivery company — Company name for delivery, when shipping to a business. [varchar(255) NOT NULL]
 * @property ?int    $shipping_country_id                  Country — The country of the delivery address (a `country` id). [int unsigned NULL; references country]
 * @property ?int    $shipping_county_id                   County — The county of the delivery address (a `county` id). Empty where the state has none. [int unsigned NULL; references county]
 * @property string  $shipping_email                       Delivery email — Contact email for the delivery. [varchar(255) NOT NULL]
 * @property string  $shipping_first_name                  Delivery first name — Recipient's first name for delivery. [varchar(255) NOT NULL]
 * @property string  $shipping_last_name                   Delivery last name — Recipient's last name for delivery. [varchar(255) NOT NULL]
 * @property string  $shipping_phone                       Delivery phone — Contact phone for the delivery. A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record's country, where that is known. [varchar(255) NOT NULL]
 * @property string  $shipping_postal_code                 Delivery postal code — Postal code for delivery. [varchar(255) NOT NULL]
 * @property ?int    $shipping_salutation_id               Delivery salutation — Form of address for the delivery recipient. [int unsigned NULL; references salutation]
 * @property ?string $shipping_salutation_id_display_value derived; display value of the referenced record, NULL when unset
 * @property string  $shipping_same_as_billing             Billing same as delivery — Whether the billing fields mirror the delivery fields. When set, the `billing_*` fields are not maintained separately and should be read from their `shipping_*` counterparts. [varchar(1) NOT NULL; logical: boolean]
 * @property ?int    $shipping_state_id                    State — The state or province of the delivery address (a `state` id). Empty where the country has none. [int unsigned NULL; references state]
 * @property ?string $timezone                             Time zone — IANA time zone name the customer chose (e.g. `America/New_York`). Times shown to the customer, and in e-mails and documents to them, use it. Empty: decided by their billing address, else their browser, else the store default. [varchar(64) NULL; logical: enum]
 * @property string  $vat_number                           VAT identification number — Customer's VAT identification number, with its country prefix (EL for Greece, XI for Northern Ireland). Checked against the EU's VIES service when the customer saves it; accepted unchecked when VIES cannot be reached. For a store in the EU, a VAT ID of the buyer's own member state - not the store's - makes a delivery to another member state VAT-free (intra-Community supply); a customer in the store's own country pays VAT with or without one. [varchar(255) NOT NULL]
 */
class ConfigboxRecordCustomer extends stdClass {}
