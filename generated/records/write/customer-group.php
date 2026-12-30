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
 * WRITE shape of one #__cbx_groups record - the storage-data object
 * Rovexo\CbxCore\Customer\Models\CustomerGroupsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordCustomerGroup.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $agent_access                     AI agent use — The customer group's level in the decision whether an AI agent may act for a customer: `inherit` - as the store setting for the customer's kind says; `everyone` - allowed; `on_request` - not until a request is approved; `none` - not allowed. The customer's company or sales partner (`agent_access`) and the customer (`agent_use`) can say otherwise; the most specific level that is not `inherit` decides. For members of a company the company's customer group is the one read.
 * @property string          $b2b_mode                         Tax display mode — In B2B mode, prices in the configuration are displayed net and price overviews are displayed in the form net plus tax is gross. In B2C, no net prices are shown and the included tax is displayed along with the gross price.
 * @property string          $custom_1                         Custom Field 1
 * @property string          $custom_2                         Custom Field 2
 * @property string          $custom_3                         Custom Field 3
 * @property string          $custom_4                         Custom Field 4
 * @property float|string    $discount_amount_1                Discount amount, one-off level 1 — The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.
 * @property float|string    $discount_amount_2                Discount amount, one-off level 2 — The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.
 * @property float|string    $discount_amount_3                Discount amount, one-off level 3 — The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.
 * @property float|string    $discount_amount_4                Discount amount, one-off level 4 — The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.
 * @property float|string    $discount_amount_5                Discount amount, one-off level 5 — The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.
 * @property float|string    $discount_factor_1                Discount percentage, one-off level 1 — The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.
 * @property float|string    $discount_factor_2                Discount percentage, one-off level 2 — The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.
 * @property float|string    $discount_factor_3                Discount percentage, one-off level 3 — The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.
 * @property float|string    $discount_factor_4                Discount percentage, one-off level 4 — The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.
 * @property float|string    $discount_factor_5                Discount percentage, one-off level 5 — The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.
 * @property float|string    $discount_recurring_amount_1      Discount amount, recurring level 1 — The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.
 * @property float|string    $discount_recurring_amount_2      Discount amount, recurring level 2 — The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.
 * @property float|string    $discount_recurring_amount_3      Discount amount, recurring level 3 — The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.
 * @property float|string    $discount_recurring_amount_4      Discount amount, recurring level 4 — The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.
 * @property float|string    $discount_recurring_amount_5      Discount amount, recurring level 5 — The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.
 * @property float|string    $discount_recurring_factor_1      Discount percentage, recurring level 1 — The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.
 * @property float|string    $discount_recurring_factor_2      Discount percentage, recurring level 2 — The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.
 * @property float|string    $discount_recurring_factor_3      Discount percentage, recurring level 3 — The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.
 * @property float|string    $discount_recurring_factor_4      Discount percentage, recurring level 4 — The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.
 * @property float|string    $discount_recurring_factor_5      Discount percentage, recurring level 5 — The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.
 * @property float|string    $discount_recurring_start_1       For net order totals starting at:
 * @property float|string    $discount_recurring_start_2       For net order totals starting at:
 * @property float|string    $discount_recurring_start_3       For net order totals starting at:
 * @property float|string    $discount_recurring_start_4       For net order totals starting at:
 * @property float|string    $discount_recurring_start_5       For net order totals starting at:
 * @property string          $discount_recurring_type_1        Discount Type
 * @property string          $discount_recurring_type_2        Discount Type
 * @property string          $discount_recurring_type_3        Discount Type
 * @property string          $discount_recurring_type_4        Discount Type
 * @property string          $discount_recurring_type_5        Discount Type
 * @property float|string    $discount_start_1                 For net order totals starting at:
 * @property float|string    $discount_start_2                 For net order totals starting at:
 * @property float|string    $discount_start_3                 For net order totals starting at:
 * @property float|string    $discount_start_4                 For net order totals starting at:
 * @property float|string    $discount_start_5                 For net order totals starting at:
 * @property string          $discount_type_1                  Discount Type
 * @property string          $discount_type_2                  Discount Type
 * @property string          $discount_type_3                  Discount Type
 * @property string          $discount_type_4                  Discount Type
 * @property string          $discount_type_5                  Discount Type
 * @property bool|string     $enable_checkout_order            Enable checkout
 * @property bool|string     $enable_request_quotation         Enable Quotation Request
 * @property bool|string     $enable_save_order                Enable Save Order
 * @property bool|string     $enable_see_pricing               Enable price display in configurator and cart
 * @property int|string      $id                               Identifies the record on an update; empty or absent on a create.
 * @property int|string|null $joomla_user_group_id             Platform Group — The user group of your platform CMS. Choose one to assign new customers to that group.
 * @property bool|string     $order_on_account                 Company accounts may order without paying first — 1: people ordering for a company account (a direct-customer company) of this customer group place the Commerce order at once, on account - no payment step; the order is unpaid with an invoice to follow. 0: they pay online first where an online payment method is offered (the order exists once the payment went through). Approved sales partners always order on account; private customers of the group never do. An observer of `onConfigboxCommerceOrderOnAccount` can change the answer per order.
 * @property string          $partner_line_prices              Sales partners may change prices — The customer group's level in whether a sales partner (whose company is in this group) may set what it charges its customers: `inherit` - the store setting `partner_line_prices`; `allow`; `deny`. A partner company's own `partner_line_prices` can say otherwise; the most specific level that is not `inherit` decides.
 * @property bool|string     $quotation_download               Automated quotation download
 * @property bool|string     $quotation_email                  Quote PDF attachment in notification — You need to have a notification for the status Quotation Sent. You can manage notifications at Order Management -> Notifications.
 * @property string          $quote_pricing_mode               Prices in quotes — How the quotes of this customer group get their prices: `inherit` - the store setting `quote_pricing_mode`; `auto` - calculated and shown at once; `on_request` - the customer sees no prices in the shop and in the quote until staff set and release them, and cannot order straight from the cart. Decided in this order: a group that may not see prices (`enable_see_pricing` off) is always on request; then a sales partner company's own `pricing_mode`; then this; then the store setting.
 * @property string          $title                            Name
 * @property string|null     $title_discount_1_de_DE           de-DE text of `title_discount_1`; NULL when the request did not carry it
 * @property string|null     $title_discount_1_en_GB           en-GB text of `title_discount_1`; NULL when the request did not carry it
 * @property string|null     $title_discount_2_de_DE           de-DE text of `title_discount_2`; NULL when the request did not carry it
 * @property string|null     $title_discount_2_en_GB           en-GB text of `title_discount_2`; NULL when the request did not carry it
 * @property string|null     $title_discount_3_de_DE           de-DE text of `title_discount_3`; NULL when the request did not carry it
 * @property string|null     $title_discount_3_en_GB           en-GB text of `title_discount_3`; NULL when the request did not carry it
 * @property string|null     $title_discount_4_de_DE           de-DE text of `title_discount_4`; NULL when the request did not carry it
 * @property string|null     $title_discount_4_en_GB           en-GB text of `title_discount_4`; NULL when the request did not carry it
 * @property string|null     $title_discount_5_de_DE           de-DE text of `title_discount_5`; NULL when the request did not carry it
 * @property string|null     $title_discount_5_en_GB           en-GB text of `title_discount_5`; NULL when the request did not carry it
 * @property string|null     $title_discount_recurring_1_de_DE de-DE text of `title_discount_recurring_1`; NULL when the request did not carry it
 * @property string|null     $title_discount_recurring_1_en_GB en-GB text of `title_discount_recurring_1`; NULL when the request did not carry it
 * @property string|null     $title_discount_recurring_2_de_DE de-DE text of `title_discount_recurring_2`; NULL when the request did not carry it
 * @property string|null     $title_discount_recurring_2_en_GB en-GB text of `title_discount_recurring_2`; NULL when the request did not carry it
 * @property string|null     $title_discount_recurring_3_de_DE de-DE text of `title_discount_recurring_3`; NULL when the request did not carry it
 * @property string|null     $title_discount_recurring_3_en_GB en-GB text of `title_discount_recurring_3`; NULL when the request did not carry it
 * @property string|null     $title_discount_recurring_4_de_DE de-DE text of `title_discount_recurring_4`; NULL when the request did not carry it
 * @property string|null     $title_discount_recurring_4_en_GB en-GB text of `title_discount_recurring_4`; NULL when the request did not carry it
 * @property string|null     $title_discount_recurring_5_de_DE de-DE text of `title_discount_recurring_5`; NULL when the request did not carry it
 * @property string|null     $title_discount_recurring_5_en_GB en-GB text of `title_discount_recurring_5`; NULL when the request did not carry it
 * @property string          $tracking_name                    Name in reports — `customer_group` in GA4, at most 36 characters. Empty: the group's title.
 *
 * Not part of this object - these property types assemble no value of their own:
 *   - tax_exemptions (childentries)
 */
class ConfigboxWriteCustomerGroup extends stdClass {}
