---
description: "Change how the Commerce checkout offers delivery methods: add options of your own (a carrier's live prices), change or remove options with an event, change the rule for the method chosen at first, decide what happens when no method fits, add a line to the settings' check, override the section's parts, hook into the page script, restyle it."
---

# Delivery methods in the checkout

> **Scope:** `Rovexo\CbxCore\Sales\Delivery\…` (`src/Sales/Delivery/`), the checkout's section "Delivery" and
> what the order keeps of it · **Audience:** developers customizing a store · **See also:**
> [Set up shipping](../admin-guide/commerce/set-up-shipping.md), [The legal layer](com_configbox_legal_checkout.md),
> [Taxes](com_configbox_taxes.md), [Carriers and shipments](cbx_carriers_and_shipments.md), [Service classes](com_configbox_service_classes.md)

A store can let buyers choose how their order reaches them: **Settings → Shipping → "Offer delivery methods
in the checkout"** (`checkout_delivery_methods`, off by default). On, the Commerce checkout has a section
"Delivery" between the addresses and the payment. It lists the store's shipping methods for the delivery
address and the cart's weight; the chosen one is added to the total and becomes a line of the order. Off,
the checkout is as it was and says "Included" or "plus shipping" (`checkout_delivery_costs`).

The feature applies to the Commerce checkout, on every platform that has it: Joomla, WordPress, Laravel, Symfony
and standalone. On Magento the checkout and
its shipping are Magento's own, and the switch does nothing there.

## How it works

| Step | Where |
|---|---|
| The options for an address and a weight | `DeliveryMethods::getOptions(DeliveryContext)`: every source's options (`DeliverySources`), taxed (`DeliveryTaxes`), cheapest first, pick-ups last |
| The store's shipping methods as options | `ShippingMethodOptions` (a `DeliveryOptionSource`), over the classic rule country → zone → weight band (`ClassicDeliveryMethods`) |
| What the section shows | `DeliveryMethods::getOffer()` gives a `DeliveryOffer`: its `state` (`no_address`, `none`, `later`, `offered`, `quoted`, `on_request`), the options, the chosen one, and the method that went away after an address change |
| No method for the address | The store's rule `checkout_delivery_none` (`DeliverySettings::getNoMethodRule()`): `quote` (default) gives the state `none` - the order cannot be placed online, the section offers a quote request and the contact link. `later` gives the state `later` - the order can be placed, and the store tells the delivery cost afterwards |
| The method chosen at first | `DeliveryMethods::pickDefault()`: the store's rule `checkout_delivery_preselect` - `cheapest` (default), `first` (the first in the store's list) or `none` (the buyer must choose). A pick-up is never chosen for the buyer |
| Placing the order | `DeliveryMethods::choose()` checks the posted choice against the options for the address again. A choice that is not offered is refused (`DeliveryChoiceRefused`) and the buyer is back in the section |
| The order | `DeliveryFreeze::freeze()` is the delivery step of the freeze (`Commerce2FreezeService`). `DeliveryLines::write()` adds the delivery as a line (`line_kind = 'delivery'`, no product) with its own tax row, so totals, taxes by rate, currency conversion and documents follow. The line's `product_snapshot` keeps the method as it was chosen. The order itself notes the option's key and title (`delivery_key`, `delivery_title`) for the orders list |
| An order whose cost is told later | No delivery line. `DeliveryLines::markCostToldLater()` sets the order's `delivery_key` to `later`; `DeliveryLines::isCostToldLater($order)` reads it. The checkout, the order page, the order e-mail and the back-office order say "plus shipping" and that the buyer learns the cost before the goods are shipped |

**Tax.** The delivery is taxed like the goods of the order: with the method's tax class, for the delivery
country, and without VAT where the order has none (a company abroad with a checked VAT ID, an export). A
pick-up is taxed for the store's country. **Discounts** of a customer group or a sales partner are on the
goods, not on the delivery; a sales partner earns no commission on it.

**Quotes.** A quote request asks nothing about delivery. The person who prices the quote adds it on the
quote's page in the back office (`QuoteDelivery`): one of the store's methods for the quote's address and
weight, or a delivery in their own words with a net price. It is a line of the quote; the quote's checkout
shows it fixed, marked "As quoted", and the order made from the quote carries it.

**"Delivery information".** Under the methods the section links to the store's own page about delivery costs,
destinations and times: the text "Delivery information" of **Settings → Store information** (`deliveryinfo`, one
text per language, shown by the view `deliveryinfo`). The order page has the same link for an order with a
delivery: beside "Invoice (PDF)" once the order has documents, in the card "Delivery" before that. A store
without that text has no link. The URL is `$this->urlDeliveryInfo` in both views (from
`ConfigboxLegalAcceptance::getPageUrls()`); to send buyers elsewhere, override the part `deliveryinfolink`.

## Add options of your own

A class in `<customization>/src/Sales/Delivery/Sources/` that implements `DeliveryOptionSource` is picked up
without any registration. Its options stand beside the store's methods.

```php
<?php
// <customization>/src/Sales/Delivery/Sources/CourierOptions.php
declare(strict_types=1);

namespace CbxCustom\Sales\Delivery\Sources;

use Rovexo\CbxCore\Sales\Delivery\DeliveryContext;
use Rovexo\CbxCore\Sales\Delivery\DeliveryOption;
use Rovexo\CbxCore\Sales\Delivery\DeliveryOptionSource;

class CourierOptions implements DeliveryOptionSource
{
    public function getOptions(DeliveryContext $context): array
    {
        if ($context->countryCode !== 'AT' || $context->weight > 20) {
            return [];
        }

        $option = new DeliveryOption();
        $option->kind = 'courier';
        $option->key = 'courier-same-day';   // unique among all options
        $option->title = 'Courier, same day';
        $option->carrier = 'City courier';
        $option->taxClassId = 1;             // the store's tax class; the service works out rate and tax
        $option->setPrice(39.0, 0.0);        // net

        return [$option];
    }
}
```

Give `net` and `taxClassId` only. The service taxes the option for the order. Whatever the order should
remember beyond the standard fields goes into `$option->extra` (an array); it is kept in the order line's
snapshot.

A column of your own on the shipping methods (added through
`model_property_customization/shippingmethods.php`) reaches `$option->extra` under its name without code.

## Events

Register observers as described in [Events & observers](com_configbox_events_and_observers.md).

| Event | Arguments | Use |
|---|---|---|
| `onCbxDeliveryBeforeOffer` | `(array &$options, DeliveryContext $context)` | The options are known and taxed, before the default is chosen and the section is drawn. Remove, add, reorder or reprice options (`$option->setPrice($net, $option->taxRate)`). `$options` is keyed by the options' keys. |
| `onCbxDeliveryChosen` | `(DeliveryOption $option, DeliveryContext $context)` | The buyer's choice passed the check when the order is placed. Throw a `KenedoValidationException` to refuse it; the message shows at the Delivery section. |
| `onCbxDeliveryBeforeFreeze` | `(DeliveryOption &$option, string $documentType, int $documentId)` | Just before the delivery becomes a line of an order or a quote (`$documentType` is `order` or `quote`). Change the price, or put facts for your systems into `$option->extra`. |
| `onCbxQuoteDeliveryBeforeSet` | `(int $quoteId, string $key)` | A member of staff sets a quote's delivery in the back office (`$key`: an option's key, `custom` or `none`). Throw a `KenedoValidationException` to refuse it. |
| `onCbxDeliveryReadiness` | `(array &$lines, array $facts)` | The check "Ready to go?" in Settings → Shipping is about to be drawn. `$lines` is the list of `DeliveryCheckLine`, `$facts` what was counted. Add a line, change one, take one out. See [The check in the settings](#the-check-in-the-settings). |

The classic event `onConfigboxGetDeliveryOptions` still decides which of the store's shipping methods apply
to a country and a weight.

## The check in the settings

While the switch is on, **Settings → Shipping** shows "Ready to go?" (`DeliveryReadiness::getLines()`, drawn by
`external/kenedo/properties/tmpl/deliverycheck.php`):

| Line (`key`) | Says |
|---|---|
| `methods` | "N methods are active in N zones, covering N countries." - the published methods, the zones they belong to and the countries of those zones |
| `uncovered` | "Countries you sell to without a method (N)" - a row that opens the list, with a search box above ten countries. **The countries a store sells to are its published countries** (Settings → Countries); buyers can only choose those in the checkout |
| `weightless` | "N products have no weight and count as 0 kg." - published products whose own weight is 0 and whose answers and questions add none; "Show them" opens the list, each product links to its form |

The check counts the store's shipping methods. It does not know what a source of your own offers
(`DeliverySources`), so a store with one corrects the lines in the event `onCbxDeliveryReadiness`. `$facts` holds
`methods`, `zones`, `countries`, `soldTo` (numbers), `uncovered` (`[{id, name}]`) and `weightless` (`[{id, title}]`).

```php
<?php
// data/customization/custom_observers/DeliveryCheck.php   (→ class ObserverDeliveryCheck)
use Rovexo\CbxCore\Sales\Delivery\DeliveryCheckLine;

class ObserverDeliveryCheck {

    function onCbxDeliveryReadiness(&$lines, $facts) {

        // a line of our own: the courier's account
        $line = new DeliveryCheckLine('courier', DeliveryCheckLine::STATE_ATTENTION, 'The courier account has no API key yet.');
        $line->linkText = 'Enter it';
        $line->linkUrl = 'index.php?option=com_configbox&controller=adminconfig';
        $lines[] = $line;

        // our courier covers Switzerland: take it out of the list
        foreach ($lines as $existing) {
            if ($existing->key === 'uncovered') {
                $existing->items = array_values(array_filter($existing->items, function ($item) { return $item['text'] !== 'Switzerland'; }));
            }
        }
    }

}
```

A `DeliveryCheckLine` has `key`, `state` (`ok`, `attention`, `info` - the icon), `text`, an optional link
(`linkText`, `linkUrl`) and an optional list (`addItem($text, $url)`): with `itemsToggle` empty the whole line is
the row that opens the list, with a text ("Show them") that text is the button. `itemsSearch` is the search box's
placeholder (shown above ten items), `itemsNote` and `itemsLinkText`/`itemsLinkUrl` stand under the list. A line
without text is not drawn. URLs starting with `index.php?` are routed and come back to the Shipping settings.

## Replace a method of the service

The services are made by the container, so a class of the same name under `CbxCustom\…` takes the place of the
core one ([Service classes](com_configbox_service_classes.md)). To choose the first method by your own rule:

```php
<?php
// <customization>/src/Sales/Delivery/DeliveryMethods.php
declare(strict_types=1);

namespace CbxCustom\Sales\Delivery;

use Rovexo\CbxCore\Sales\Delivery\DeliveryOption;

class DeliveryMethods extends \Rovexo\CbxCore\Sales\Delivery\DeliveryMethods
{
    public function pickDefault(array $options): ?DeliveryOption
    {
        // the fastest method first
        $fastest = null;
        foreach ($options as $option) {
            if (!$option->isPickup && $option->deliveryDays !== null && ($fastest === null || $option->deliveryDays < $fastest->deliveryDays)) {
                $fastest = $option;
            }
        }

        return $fastest ?? parent::pickDefault($options);
    }
}
```

## Template parts

All parts are loaded with `renderView()`, so a file of the same name in the customization folder replaces
one part alone. What a part needs is on `$this`.

| View | Part | Shows |
|---|---|---|
| `commerce2checkout` | `deliverymethods` | Section 3 "Delivery": heading, the loading block, the body, the message line |
| | `deliverybody` | The body for the offer's state; the script replaces it after an address change |
| | `deliveryoption` | One option of a list (`$this->deliveryOption`) |
| | `deliverysingle` | The only option, as a plain line without a radio button |
| | `deliverypickup` | The pick-up's address, opening note and map link under the chosen pick-up |
| | `deliveryhint` | "Enter your delivery address to see delivery options." |
| | `deliverynone` | No method for the address: the notice, "Request a quote instead", "Contact us" |
| | `deliverylater` | No method for the address, and the store takes the order: the notice that the cost is told later |
| | `deliveryinfolink` | The link "Delivery information" at the end of the section, under the message line |
| | `deliverygone` | The notice after an address change took the chosen method away |
| | `deliverytotal` | The summary's delivery line (in place of the part `delivery` of the switched-off checkout) |
| | `reviewdelivery` | The row "Delivery" of the review |
| `commerce2order` | `delivery` | The card "Delivery" on the order page and the confirmation page; for an order whose cost is told later it says so |
| | `deliveryinfolink` | The link "Delivery information": in the part `documents` beside "Invoice (PDF)", or in the part `delivery` while the order has no documents (`$this->deliveryInfoPlace`) |
| `commerce2ordermail` | `lines`, `addresses` | The delivery line and "Pick-up at" in the order mails |
| | `totals` | "Delivery: plus shipping" and the note under the totals for an order whose cost is told later (`$this->deliveryLaterNote`) |
| `salesorder` (back office) | `delivery` | The box "Delivery" of an order: method, carrier, ship to or pick-up at, weight, cost, note |
| `quote` (back office) | `delivery` | The quote's delivery and the form that sets it |
| Settings (back office) | `properties/tmpl/deliverycheck.php` | The check "Ready to go?" - a property template, overridden like every property template |

Useful methods of the checkout view for your parts: `getDeliveryPriceText($option)`,
`getDeliveryPriceNote($option)` ("plus VAT" for a buyer who sees net prices), `getDeliveryFactsText($option)`,
`getDeliveryToLine()`, `getDeliveryReviewText()`.

## JavaScript

Module `configbox/checkoutdelivery` (an ES module; `cbimport('configbox/checkoutdelivery')` from a store's
script). It works on a full page load and after the section was replaced by the summary's answer.

Hooks in the markup:

| Hook | Is |
|---|---|
| `[data-cbx-delivery]` | The section; `aria-busy="true"` while options are looked up |
| `[data-cbx-delivery-body]` | What is replaced after an address change |
| `[data-cbx-delivery-state]` | The body's state: `data-cbx-delivery-state` (`no_address`, `none`, `later`, `offered`, `quoted`), `data-chosen`, `data-blocked` (`1` only for `none`) |
| `[data-cbx-delivery-none]`, `[data-cbx-delivery-later]` | The notice when no method fits: the order is blocked, or taken with the cost told later |
| `input[name="delivery_option"]` | The choice; `data-title`, `data-pickup` |
| `[data-cbx-delivery-message]` | The message of the section (validation, a refusal from the server) |
| `[data-cbx-summary-delivery]` | The summary's delivery line |

Event **`cbxDeliveryChanged`**, dispatched on the section and bubbling, after the buyer chose a method and
after the options were loaded again:

```js
document.addEventListener('cbxDeliveryChanged', (event) => {
	const { key, title, isPickup, state } = event.detail;
	// key: the option's key ('' when none is chosen); state: the offer's state
});
```

**The order button during a lookup.** While the options are looked up the order button
(`.commerce2-place-order`) stays on and says "Updating your total…". A press in that time is not lost and
orders nothing yet: `configbox/commerce2checkout` remembers it (`orderPressed`), the button is busy
(`is-busy`, `aria-busy="true"`), and when the answer is there `finishOrderPress()` decides. The buyer agreed
to the total they saw, so:

| When the answer is there | What happens |
|---|---|
| The same total and the same delivery method | The form is sent as a click sends it: every section is checked first |
| Another total, or another method | No order. The line above the button says "Your total is now … Please check it and press the button again." (or names the new method where only that changed); the next press orders |
| The lookup failed | No order. The delivery and the total show a dash, the line says that nothing was ordered; the next press asks for the total again and then decides the same way |
| No method for the address | No order, the button is off, the Delivery section says what to do |

A failed lookup nobody pressed during counts too: the next press asks again before anything is ordered. The
line is `[data-cbx-order-note]` (`.commerce2-order-note`, part `review`, `role="status"`, empty until it has
something to say; in a store's older copy of `review` the script adds it). Its texts are
`CBX_DELIVERY_PRESS_AGAIN_TOTAL`, `CBX_DELIVERY_PRESS_AGAIN_METHOD` (each with `%s`) and
`CBX_DELIVERY_PRESS_AGAIN_FAILED`, open to `overrides.ini`. A store's script that sends the form itself asks `checkoutDelivery.isBusy(form)`
(`import checkoutDelivery from 'configbox/checkoutdelivery'`) and waits for `cbxDeliveryChanged` or for
`aria-busy` to go. Before 4.2 the button was switched off (`disabled`) during the lookup: a script or a style
that relied on that sees an enabled button now.

The check in the settings is the module `configbox/adminDeliveryCheck`. Its hooks: `[data-cbx-delivery-check]`
(the block), `[data-cbx-delivery-check-line="<key>"]` (a line), `[data-cbx-delivery-check-toggle]`,
`[data-cbx-delivery-check-panel]`, `[data-cbx-delivery-check-search]`, `[data-cbx-delivery-check-item]`. The rows
that open are the shared `.cb-disclosure` buttons (`aria-expanded`, `aria-controls`).

## Styles

Classes `cbx-delivery-*` in `assets/css/commerce2-checkout.css` (`.cbx-delivery-option`,
`.cbx-delivery-single`, `.cbx-delivery-pickup`, `.cbx-delivery-none`, `.cbx-delivery-gone`,
`.cbx-delivery-hint`, `.cbx-delivery-busy`, `.cbx-delivery-price`, `.cbx-delivery-price-note`,
`.cbx-delivery-message`, `.cbx-delivery-later`, `.cbx-delivery-info`), `.commerce2-order-note` above the order button, `.cbx-summary-delivery` in the summary,
`.cbx-order-delivery` and `.cbx-order-delivery-info` on the order page, `.cb-quote-delivery` and
`.cbx-delivery-check-*` (`assets/css/admin.css`) in the back office. They use the `--cb-*` tokens, carry no
inline styles and no `!important`, so `custom.css` wins. The link "Delivery information" is a `.cb-link`: marked
by its colour and its icon, underlined with the pointer on it and with the keyboard's focus.

## Data

| Where | What |
|---|---|
| `#__cbx_config.checkout_delivery_methods`, `checkout_delivery_preselect`, `checkout_delivery_none` | The switch, the rule for the first choice and the rule when no method fits (`quote` or `later`; model `ConfigboxModelAdminconfig`) |
| `#__cbx_order.delivery_key`, `delivery_title` | What the order goes by: an option's key (`method-<id>`, a source's own key, `custom`), `later` for a cost told later, `NULL` without a delivery; the title as it was when the order was placed. Written by `DeliveryLines`, since migration 3.8.820 (older orders are filled from their delivery line) |
| `#__cbx_shipping_methods.is_pickup`, `pickup_address`; texts `buyer_note`, `pickup_note` | A method's "This is a pick-up", its address, the note for the buyer and the opening note (model `ConfigboxModelAdminshippingmethods`; add fields through `model_property_customization`) |
| `#__cbx_order_line.line_kind`, `#__cbx_quote_line.line_kind` | `delivery` for the delivery line, `NULL` for goods |
| The line's `product_snapshot` | `kind`, `title` ("Delivery: …"), `methodTitle`, `deliveryKind`, `deliveryKey`, `methodId`, `carrier`, `note`, `deliveryDays`, `isPickup`, `pickupAddress`, `pickupNote`, `taxClassId`, `weight`, `extra` |

In the API a document's lines carry `kind` (`product` or `delivery`) and, for the delivery, an object
`delivery` (`method`, `methodId`, `carrier`, `deliveryDays`, `isPickup`, `pickupAddress`, `pickupNote`,
`note`). Both are additions; existing fields are unchanged. An order placed through the API or by an agent
gets the method the store's rule chooses for its delivery address.

**The orders list.** While the switch is on, Commerce → Orders has a column "Delivery" and a filter by method
(the property `delivery_key` of the model `salesorder`; a picker above ten choices can be searched). The choices
come from `OrderDeliveryList::getChoices()`: the store's methods, every other key an order carries, "Another
delivery" and "Cost told later". Two methods of one name are told apart by their zone. A source of your own shows
with the title its orders were placed with.
A row of the API's list (`GET /v1/salesorder`) carries `delivery_key` on every store, `null` where an order has none:
only the back office's column and filter follow the switch. The column is taken off in
`SalesOrdersView::withoutColumnsOfSwitchedOffFeatures()`; a store class of that name under `CbxCustom\` can show it
always or take off others.

## Texts

All texts are `KText` keys starting with `CBX_DELIVERY_` and can be changed in `overrides.ini`
([Language overrides](com_configbox_language_overrides.md)).

## What cannot be customized

The delivery is always one line per document, and its tax always follows the order's tax treatment. A store
that needs several delivery lines or a tax rule of its own for deliveries changes the option in
`onCbxDeliveryBeforeFreeze`; there is no setting for it.

An order whose delivery cost is told later stays without a delivery line: the back office has no function that
adds the delivery to a placed order. The store agrees the cost with the buyer and invoices it its own way.
