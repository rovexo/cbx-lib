<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     ConfigboxModelSalesOrder::getPropertyDefinitions()
 * Table:      #__cbx_order
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * ConfigboxModelSalesOrder, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_order record - the storage-data object
 * ConfigboxModelSalesOrder::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordSalesOrder.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string|null $author_party_id           Raised by — The party that authored the order.
 * @property int|string|null $billing_address_id        Billing address — Address used for invoicing. A frozen reference - editing the address record does not rewrite an order that already used it.
 * @property string          $buyer_note                Note from the buyer — What the buyer wrote when raising the document: a delivery wish, a question about the configuration, context for whoever prices a request.
 * @property string          $carrier                   Carrier — Who delivers the order (free text, 64 characters). Goes into the cXML ShipNoticeRequest for an order that came from a purchasing system.
 * @property float|string    $cart_discount             Discount from the cart — The customer-group discount the cart carried, a fixed amount. The order's discount is this plus discount_pct of the lines' net.
 * @property float|string    $commission_pct            Commission % — Agent commission on this order, as a percentage of its value.
 * @property float|string    $commission_total          Commission — What the sales partner earns as commission: each line's net value at the store's price times the percentage frozen onto the line. Empty without a sales partner.
 * @property string          $cost_center               Cost centre — The cost centre the buyer books the purchase to. Free text (64 characters), printed on the document; the store does not interpret it.
 * @property string          $created_at                Created — When this record was first written. Set once, on insert, and maintained automatically - never send it.
 * @property int|string      $created_by_party_id       Created by — The party that raised this record - an agent, or the customer themselves.
 * @property string          $currency                  Currency code — ISO 4217 code the document's amounts are expressed in, frozen with the document - never relabelled when the store's currency is edited later.
 * @property int|string      $currency_id               Currency — ID of the currency (see /currencies) every amount of the order is in. Fixed when the order is placed.
 * @property float|string    $currency_rate             Exchange rate — The currency's rate against the base currency when the order was made (amount = base amount x rate). Empty for an old order in another currency than the base one, whose rate was not recorded.
 * @property int|string|null $customer_party_id         Customer — The party this order is for.
 * @property string          $customer_reference        Customer reference — The buyer's own reference for the document - typically a purchase order number. Free text, printed on the document; the store does not interpret it.
 * @property bool|string     $customer_undisclosed      Customer not disclosed — True when a sales partner raised the document for a customer of its own without naming them. `customer_party_id` then names the partner's own person, not the end customer. Set when the document is raised.
 * @property float|string    $discount_pct              Discount — The quote's own discount in percent, copied from the quote the order was made from; total_discount already includes it.
 * @property string          $handed_over_at            Handed over at — When the order was handed over to a company administrator (see `handedOverFromPartyId`), UTC. Null when it never was.
 * @property int|string      $handed_over_from_party_id Handed over from — The party (a member of a buying company) whose order this was before a company administrator took them out of the company account. The order then went to that administrator (`authorPartyId`, and `customerPartyId` where it was the member); this keeps who made it. Null for a order that was never handed over.
 * @property int|string      $id                        Identifies the record on an update; empty or absent on a create.
 * @property string          $import_batch_id           Import batch — Groups records that arrived in the same import run, so one run can be traced or reversed.
 * @property float|string    $list_total_gross          List total, gross — The list total with tax.
 * @property float|string    $list_total_net            List total, net — The lines at their list prices - what the products calculated - before any discount. The order's totals are at the store's prices, which are the approver prices where one was set.
 * @property float|string    $list_total_tax            List total, tax — The tax on the list total, at the lines' rates.
 * @property string          $order_number              Order number — Human-readable reference shown to the customer. Assigned on creation and unique per store.
 * @property int|string      $origin_quote_id           Originating quote — The quote this order was created from, when it came from one.
 * @property float|string    $overage_total             Overage share — The sales partner's share of what it charges its customer above the store's price. Zero while the partner has entered no customer prices.
 * @property bool|string     $paid                      Paid — Whether payment has been settled in full. Setting it to true marks the order paid by hand exactly as the order screen's "Mark paid" does: a settled payment record, a pending order moved on to confirmed, order.paid sent.
 * @property string          $paid_on                   Paid on — When the order was settled.
 * @property float|string    $partner_total_gross       Partner's total to its customer, gross — What the sales partner charges its customer, with tax. Empty while the partner has entered no prices.
 * @property float|string    $partner_total_net         Partner's net total to its customer — Net total at the prices the sales partner charges its own customer. Empty while the partner has entered none; the store's totals are never changed by it.
 * @property float|string    $partner_total_tax         Partner's total to its customer, tax — The tax on what the sales partner charges its customer, at the lines' rates. Empty while the partner has entered no prices.
 * @property int|string|null $sales_partner_id          Sales partner — ID of the sales partner (the company) that raised the order for a customer of its own. Empty when the buyer raised it for themselves.
 * @property string          $shipped_at                Shipped on — When the order left the store (UTC). The ship notice's shipment date; empty means "when the status became shipped".
 * @property int|string|null $shipping_address_id       Delivery address — Address used for delivery. A frozen reference.
 * @property string          $source                    Source — Where this record came from: the storefront, an import, or someone creating it by hand.
 * @property string          $status                    Status — Where the document stands in its lifecycle.
 * @property string          $tax_treatment             VAT treatment — How the order is taxed, decided when it was made. `domestic`: delivered in the store's own country, VAT charged. `intra_eu_exempt`: delivered to another EU member state, to a buyer with a VAT ID of that state - VAT-free intra-Community supply. `export_exempt`: delivered outside the EU - VAT-free export. `standard`: VAT charged (a consumer in another member state, or a VAT ID that does not match the buyer's country). `exempt`: VAT-free by the country settings of a store outside the EU. Empty for documents made before the rules were recorded.
 * @property float|string    $total_discount            Discount total — Total reduction applied across the order. Stored as a decimal, in the document's currency.
 * @property float|string    $total_gross               Gross total — Net total plus tax total - what the customer pays. Stored as a decimal, in the document's currency.
 * @property float|string    $total_net                 Net total — Sum of the line totals before tax. Stored as a decimal, in the document's currency.
 * @property float|string    $total_tax                 Tax total — Sum of the tax amounts across the lines. Stored as a decimal, in the document's currency.
 * @property string          $tracking_number           Tracking number — The carrier's tracking number (128 characters). Goes into the ship notice as ShipmentIdentifier.
 * @property string          $updated_at                Last changed — When this record was last written. Maintained automatically - never send it.
 */
class ConfigboxWriteSalesOrder extends stdClass {}
