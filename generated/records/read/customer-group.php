<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Customer\Models\CustomerGroupsModel::getPropertyDefinitions()
 * Table:      #__cbx_groups
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Customer\Models\CustomerGroupsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_groups record, as returned by
 * Rovexo\CbxCore\Customer\Models\CustomerGroupsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/customer-group.json.
 *
 * @property ?string $agent_access                     AI agent use — The customer group's level in the decision whether an AI agent may act for a customer: `inherit` - as the store setting for the customer's kind says; `everyone` - allowed; `on_request` - not until a request is approved; `none` - not allowed. The customer's company or sales partner (`agent_access`) and the customer (`agent_use`) can say otherwise; the most specific level that is not `inherit` decides. For members of a company the company's customer group is the one read. [varchar(16) NULL; logical: enum]
 * @property string  $b2b_mode                         Tax display mode — In B2B mode, prices in the configuration are displayed net and price overviews are displayed in the form net plus tax is gross. In B2C, no net prices are shown and the included tax is displayed along with the gross price. [varchar(50) NOT NULL; logical: enum]
 * @property string  $custom_1                         Custom Field 1. [varchar(255) NOT NULL]
 * @property string  $custom_2                         Custom Field 2. [varchar(255) NOT NULL]
 * @property string  $custom_3                         Custom Field 3. [varchar(255) NOT NULL]
 * @property string  $custom_4                         Custom Field 4. [varchar(255) NOT NULL]
 * @property float   $discount_amount_1                Discount amount, one-off level 1 — The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL; applies when discount_type_1 in [amount]]
 * @property float   $discount_amount_2                Discount amount, one-off level 2 — The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL; applies when discount_type_2 in [amount]]
 * @property float   $discount_amount_3                Discount amount, one-off level 3 — The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_amount_4                Discount amount, one-off level 4 — The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_amount_5                Discount amount, one-off level 5 — The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_factor_1                Discount percentage, one-off level 1 — The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL; applies when discount_type_1 in [percentage]]
 * @property float   $discount_factor_2                Discount percentage, one-off level 2 — The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL; applies when discount_type_2 in [percentage]]
 * @property float   $discount_factor_3                Discount percentage, one-off level 3 — The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_factor_4                Discount percentage, one-off level 4 — The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_factor_5                Discount percentage, one-off level 5 — The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_recurring_amount_1      Discount amount, recurring level 1 — The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_recurring_amount_2      Discount amount, recurring level 2 — The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_recurring_amount_3      Discount amount, recurring level 3 — The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_recurring_amount_4      Discount amount, recurring level 4 — The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_recurring_amount_5      Discount amount, recurring level 5 — The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_recurring_factor_1      Discount percentage, recurring level 1 — The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_recurring_factor_2      Discount percentage, recurring level 2 — The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_recurring_factor_3      Discount percentage, recurring level 3 — The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_recurring_factor_4      Discount percentage, recurring level 4 — The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_recurring_factor_5      Discount percentage, recurring level 5 — The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused. [decimal(20,4) NOT NULL]
 * @property float   $discount_recurring_start_1       For net order totals starting at:. [decimal(20,4) NOT NULL]
 * @property float   $discount_recurring_start_2       For net order totals starting at:. [decimal(20,4) NOT NULL]
 * @property float   $discount_recurring_start_3       For net order totals starting at:. [decimal(20,4) NOT NULL]
 * @property float   $discount_recurring_start_4       For net order totals starting at:. [decimal(20,4) NOT NULL]
 * @property float   $discount_recurring_start_5       For net order totals starting at:. [decimal(20,4) NOT NULL]
 * @property string  $discount_recurring_type_1        Discount Type. [varchar(50) NOT NULL; logical: enum]
 * @property string  $discount_recurring_type_2        Discount Type. [varchar(50) NOT NULL; logical: enum]
 * @property string  $discount_recurring_type_3        Discount Type. [varchar(50) NOT NULL; logical: enum]
 * @property string  $discount_recurring_type_4        Discount Type. [varchar(50) NOT NULL; logical: enum]
 * @property string  $discount_recurring_type_5        Discount Type. [varchar(50) NOT NULL; logical: enum]
 * @property float   $discount_start_1                 For net order totals starting at:. [decimal(20,4) NOT NULL]
 * @property float   $discount_start_2                 For net order totals starting at:. [decimal(20,4) NOT NULL]
 * @property float   $discount_start_3                 For net order totals starting at:. [decimal(20,4) NOT NULL]
 * @property float   $discount_start_4                 For net order totals starting at:. [decimal(20,4) NOT NULL]
 * @property float   $discount_start_5                 For net order totals starting at:. [decimal(20,4) NOT NULL]
 * @property string  $discount_type_1                  Discount Type. [varchar(50) NOT NULL; logical: enum]
 * @property string  $discount_type_2                  Discount Type. [varchar(50) NOT NULL; logical: enum]
 * @property string  $discount_type_3                  Discount Type. [varchar(50) NOT NULL; logical: enum]
 * @property string  $discount_type_4                  Discount Type. [varchar(50) NOT NULL; logical: enum]
 * @property string  $discount_type_5                  Discount Type. [varchar(50) NOT NULL; logical: enum]
 * @property string  $enable_checkout_order            Enable checkout. [varchar(1) NOT NULL; logical: boolean]
 * @property string  $enable_request_quotation         Enable Quotation Request. [varchar(1) NOT NULL; logical: boolean]
 * @property string  $enable_save_order                Enable Save Order. [varchar(1) NOT NULL; logical: boolean]
 * @property string  $enable_see_pricing               Enable price display in configurator and cart. [varchar(1) NOT NULL; logical: boolean]
 * @property int     $id                               ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?int    $joomla_user_group_id             Platform Group — The user group of your platform CMS. Choose one to assign new customers to that group. [int unsigned NULL; form-required; references Rovexo\CbxCore\Customer\Models\PlatformGroupsModel; only where a customer group stands for a group of the host (Joomla, Magento)]
 * @property string  $order_on_account                 Company accounts may order without paying first — 1: people ordering for a company account (a direct-customer company) of this customer group place the Commerce order at once, on account - no payment step; the order is unpaid with an invoice to follow. 0: they pay online first where an online payment method is offered (the order exists once the payment went through). Approved sales partners always order on account; private customers of the group never do. An observer of `onConfigboxCommerceOrderOnAccount` can change the answer per order. [varchar(1) NOT NULL; logical: boolean]
 * @property ?string $partner_line_prices              Sales partners may change prices — The customer group's level in whether a sales partner (whose company is in this group) may set what it charges its customers: `inherit` - the store setting `partner_line_prices`; `allow`; `deny`. A partner company's own `partner_line_prices` can say otherwise; the most specific level that is not `inherit` decides. [varchar(16) NULL; logical: enum]
 * @property string  $quotation_download               Automated quotation download. [varchar(1) NOT NULL; logical: boolean]
 * @property string  $quotation_email                  Quote PDF attachment in notification — You need to have a notification for the status Quotation Sent. You can manage notifications at Order Management -> Notifications. [varchar(1) NOT NULL; logical: boolean]
 * @property ?string $quote_pricing_mode               Prices in quotes — How the quotes of this customer group get their prices: `inherit` - the store setting `quote_pricing_mode`; `auto` - calculated and shown at once; `on_request` - the customer sees no prices in the shop and in the quote until staff set and release them, and cannot order straight from the cart. Decided in this order: a group that may not see prices (`enable_see_pricing` off) is always on request; then a sales partner company's own `pricing_mode`; then this; then the store setting. [varchar(16) NULL; logical: enum]
 * @property string  $title                            Name. [varchar(255) NOT NULL; form-required]
 * @property ?string $title_discount_1                 Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_discount_1_de_DE           derived; de-DE text of `title_discount_1`
 * @property string  $title_discount_1_en_GB           derived; en-GB text of `title_discount_1`
 * @property ?string $title_discount_2                 Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_discount_2_de_DE           derived; de-DE text of `title_discount_2`
 * @property string  $title_discount_2_en_GB           derived; en-GB text of `title_discount_2`
 * @property ?string $title_discount_3                 Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_discount_3_de_DE           derived; de-DE text of `title_discount_3`
 * @property string  $title_discount_3_en_GB           derived; en-GB text of `title_discount_3`
 * @property ?string $title_discount_4                 Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_discount_4_de_DE           derived; de-DE text of `title_discount_4`
 * @property string  $title_discount_4_en_GB           derived; en-GB text of `title_discount_4`
 * @property ?string $title_discount_5                 Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_discount_5_de_DE           derived; de-DE text of `title_discount_5`
 * @property string  $title_discount_5_en_GB           derived; en-GB text of `title_discount_5`
 * @property ?string $title_discount_recurring_1       Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_discount_recurring_1_de_DE derived; de-DE text of `title_discount_recurring_1`
 * @property string  $title_discount_recurring_1_en_GB derived; en-GB text of `title_discount_recurring_1`
 * @property ?string $title_discount_recurring_2       Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_discount_recurring_2_de_DE derived; de-DE text of `title_discount_recurring_2`
 * @property string  $title_discount_recurring_2_en_GB derived; en-GB text of `title_discount_recurring_2`
 * @property ?string $title_discount_recurring_3       Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_discount_recurring_3_de_DE derived; de-DE text of `title_discount_recurring_3`
 * @property string  $title_discount_recurring_3_en_GB derived; en-GB text of `title_discount_recurring_3`
 * @property ?string $title_discount_recurring_4       Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_discount_recurring_4_de_DE derived; de-DE text of `title_discount_recurring_4`
 * @property string  $title_discount_recurring_4_en_GB derived; en-GB text of `title_discount_recurring_4`
 * @property ?string $title_discount_recurring_5       Title. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_discount_recurring_5_de_DE derived; de-DE text of `title_discount_recurring_5`
 * @property string  $title_discount_recurring_5_en_GB derived; en-GB text of `title_discount_recurring_5`
 * @property ?string $tracking_name                    Name in reports — `customer_group` in GA4, at most 36 characters. Empty: the group's title. [varchar(36) NULL]
 */
class ConfigboxRecordCustomerGroup extends stdClass {}
