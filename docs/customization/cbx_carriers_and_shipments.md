---
description: "Carriers' live shipping prices and the status of shipments: add a carrier module of your own, change what a carrier is asked and what buyers pay, say which parcels an order has, react to a delivered parcel, read an order's shipments."
---

# Carriers and shipments

> **Scope:** `Rovexo\CbxCore\Sales\Shipping\…` (`src/Sales/Shipping/`) · **Audience:** developers customizing a
> store · **See also:** [Delivery methods in the checkout](com_configbox_delivery_methods.md),
> [Dispatch](cbx_dispatch.md) (packing and labels), [Service classes](com_configbox_service_classes.md)

A store can have accounts with several carriers. For each it chooses a **carrier module**: USPS, Canada Post,
EasyPost, Sendcloud, or one of your own. The Commerce checkout and quotes then offer the carriers' prices beside
the store's shipping methods, and the parcels of an order get a status. All carriers are asked at the same time; one
that does not answer is left out and logged, the others and the store's own methods stay.

Sendcloud tells the status only of parcels it knows: those with a label from there, or registered there for tracking.
The other three tell it for any number of theirs.

On Magento the checkout and its shipping are Magento's own; carriers' prices are not offered there.

## How a price comes about

| Step | Where |
|---|---|
| The size of a piece as configured | `ConfiguredSize` (product, answers, calculations) |
| The parcels of a cart or a quote | `Delivery\DeliveryParcels`, packed by `Parcels\ParcelPacker`: kilograms and centimetres |
| The store's accounts | `Carriers\CarrierAccounts`, table `cbx_carrier_accounts`, record `ConfigboxModelCarrierAccounts` |
| Where the parcels start | `Carriers\ShipFrom`: the address in Store Information |
| Asking | `Carriers\CarrierRates::ask()`, through `CarrierRunner` and `CarrierTransport` |
| Answers kept for half an hour | `Carriers\KeptQuotes`, table `cbx_carrier_quotes`: the price a buyer chose holds when the order is placed. No address is stored, only a hash |
| What the buyer pays | `Carriers\SellingTerms::getPrice()`: the carrier's price in the store's base currency, plus the markups |
| The options | `Carriers\CarrierDeliveryOptions`, a delivery option source like any other |

An option of a carrier has the kind `carrier`. Its `extra` keeps `carrierAccountId`, `carrierModule`,
`carrierService`, `carrierPrice`, `carrierCurrency` and `carrierTest`, and goes onto the order with it.

A carrier gives no price while a parcel has a side or a weight of 0, and its price is not offered while its currency
is not among the store's currencies.

### The size of a piece

`ConfiguredSize` starts with the product's own size and changes it by what the customer chose. All fields are in the store's length
unit, the setting `dimensionunits` (`mm`, `cm`, `m`, `in` or `ft`; table `cbx_config`). Changing the unit does not convert sizes that are there.

| Record | Fields |
|---|---|
| Product | `size_length`, `size_width`, `size_height`; packing: `parcel_pieces`, `parcel_padding`, `parcel_weight` |
| Answer | `size_mode`; a number for each side (`size_length`, `size_width`, `size_height`) or a calculation (`size_length_calc`, `size_width_calc`, `size_height_calc`) |
| Question without answers | `size_mode` and the three calculations |

`size_mode` says what the sides do: `adds` adds them to the product's size (the default), `at_least` makes the piece at least that large. Everything that
adds is added first, then the largest "at least" of each side counts, so the order of the questions does not matter
(`PieceSize`). A side never gets smaller than 0.

## Accounts in the API

The entity `carrier-account` lists and changes the accounts (model `carrieraccounts`). It belongs to the area *settings*: a key needs `settings:view`
or `settings:manage`, not a right for the catalog. The answers never contain the stored access data (`settings`). See
[API tokens and scopes](../technical/com_configbox_api_tokens_and_scopes.md).

## A carrier module of your own

Put a class into `<customization>/src/Sales/Shipping/Carriers/Modules/`. It is found by its place; nothing registers
it. It then stands in the list of carriers, with its fields in the form.

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Sales\Shipping\Carriers\Modules;

use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccount;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierModule;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierProblem;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierRate;
use Rovexo\CbxCore\Sales\Shipping\Carriers\HttpCall;
use Rovexo\CbxCore\Sales\Shipping\Carriers\RateRequest;

class HaulierModule implements CarrierModule
{
    public function getKey(): string
    {
        return 'haulier';
    }

    public function getTitle(): string
    {
        return 'Our haulier';
    }

    public function getConfigFields(): array
    {
        return [['name' => 'token', 'type' => 'secret', 'label' => 'Token', 'required' => true]];
    }

    public function quote(RateRequest $request, CarrierAccount $account): \Generator
    {
        $weight = 0.0;
        foreach ($request->parcels as $parcel) {
            $weight += $parcel->weight;
        }

        [$answer] = yield [new HttpCall(
            'POST',
            'https://api.haulier.example/prices',
            ['Authorization' => 'Bearer ' . $account->need('token'), 'Content-Type' => 'application/json'],
            \json_encode(['to' => $request->to->postalCode, 'kg' => $weight], \JSON_THROW_ON_ERROR)
        )];

        if ($answer->status !== 200) {
            throw new CarrierProblem(CarrierProblem::ANSWER, 'Status ' . $answer->status);
        }

        return [new CarrierRate('kerbside', 'Kerbside delivery', 'Our haulier', $answer->json()->float('price'), 'EUR')];
    }
}
```

- `quote()` does not send anything itself. It **yields** a list of calls and gets the answers back in the same order,
  as often as it needs to (a token first, prices then). That is how all carriers are asked at once.
- `$account->need('token')` throws a `CarrierProblem` when the setting is empty. Fields of the type `secret` are stored
  encrypted.
- Ask one price for equal parcels: `$request->getParcelGroups()` gives each kind with its count.
- Implement `TracksShipments` as well, and the module gives the status of shipments: `track()` gets the tracking
  numbers and returns a `TrackingResult` per number.
- Implement `MakesLabels` and `BooksPickups`, and it makes labels and books pick-ups: [Dispatch](cbx_dispatch.md).

A class at the path of one of the shipped modules (`Modules/UspsModule.php`) that extends it replaces that module.

## Events

| Event | Arguments | When |
|---|---|---|
| `onCbxCarrierBeforeQuote` | `(RateRequest &$request, array &$accounts)` | Before the carriers are asked: other parcels, fewer accounts |
| `onCbxCarrierAfterQuote` | `(array &$quotes, RateRequest $request)` | All have answered: one `CarrierQuote` per account, with its rates or its problem. What you change is kept for half an hour |
| `onCbxDeliveryBeforeOffer` | `(array &$options, DeliveryContext $context)` | The options are known and taxed: remove, reprice, reorder. The place for "free from 100 euros" |
| `onCbxCarrierReadiness` | `(array &$lines)` | "Before carriers can give a price" under the list of carriers is about to be drawn: add a `DeliveryCheckLine`, change or remove one |
| `onCbxShipmentStatusChanged` | `(Shipment $before, TrackingResult $result)` | A carrier reports another status than before |
| `onConfigboxCommerceTrackingUrl` | `(&$url, $carrier, $trackingNumber, $order)` | The carrier's own tracking page |

## Shipments

An order has any number of shipments (table `cbx_shipments`), each with a tracking number and the account that is
asked about it.

```php
$shipments = Cbx::get(Shipments::class);
$shipments->add($orderId, 'USPS', $trackingNumber);

foreach ($shipments->getOfOrder($orderId) as $shipment) {
    $shipment->status;      // TrackingStatus
    $shipment->expectedOn;  // Y-m-d or ''
    $shipment->events;      // newest first
}
```

- The order's own fields `carrier` and `tracking_number` still work. The shipment that stands for them follows them
  when the order is stored, and is added by the scheduled job when they were written past the model.
- The account is found by the carrier's name (the module's or the account's), or it is the one whose service the
  buyer chose. Without one the shipment has no status, only the link.
- The status is one of `announced`, `in_transit`, `out_for_delivery`, `ready_for_pickup`, `delivered`, `problem`,
  `returned`, `unknown`.
- The job `configbox:shipments:update` runs every hour and asks about each parcel every two hours until it has arrived, for 60 days
  at most (`ShipmentUpdates`).
- `addToOrder()` is what the back office uses: the first number of an order also becomes the order's own. `remove()`
  clears the order's fields too when the shipment stood for them.

### Where people see them

One service puts a shipment into words everywhere: `ShipmentTexts` (status, expected day, the four steps, what several
parcels say together). Replace it with a class at the same path under `CbxCustom\` to change the words' logic; the words
themselves are language keys (`CBX_SHIPMENT_…`, `CBX_TRACKING_…`).

| Where | To change |
|---|---|
| Order in the back office: card "Shipments" | `templates/salesorder/shipments.php`, one row: `templates/salesorder/shipment.php` |
| Order in the back office: the carrier's own price and the parcels it was for, in "Delivery" | service `FrozenParcels`; the order keeps them in its delivery line (`extra.carrierPrice`, `extra.carrierParcels`) |
| The customer's order page | `templates/commerce2order/tracking.php`, one parcel: `templates/commerce2order/trackingparcel.php` |
| Lists of orders in the customer area and the sales portal: column "Delivery" | service `ShipmentListCell`; the column shows on a page where at least one order has a shipment |
| The mail "order shipped": all parcels of the order | `templates/commerce2ordermail/shipments.php` |
| The link to the carrier's page | event `onConfigboxCommerceTrackingUrl` |

The look comes from classes, so `custom.css` can change it: `cbx-tracking-…` on the customer's order page (`cbx-tracking-parcel` with its state in
`data-status`, `cbx-tracking-steps`, `cbx-tracking-events`, `cbx-tracking-link`) and `cb-shipment-…` in the back office's card
(`cb-shipment-head`, `cb-shipment-number`, `cb-shipment-carrier`, `cb-shipment-events`, `cb-shipment-note`).

"Tell the customer by e-mail" in the card "Shipments" sends the mail "order shipped" also while the order's own status is
not "shipped" yet.

## Replacing a part

Every class above can be replaced by one at the same path under `CbxCustom\` that extends it. Often useful:

| Class | For |
|---|---|
| `Parcels\ParcelPacker` | Your own way of packing, for example fixed boxes |
| `Carriers\ShipFrom` | Another place the parcels start |
| `Carriers\CarrierDeliveryOptions` | How a carrier's price becomes an option of the checkout |
| `Shipments\ShipmentAccounts` | Which account is asked about a tracking number |

## The back-office screens

*Commerce, Carriers* lists the accounts (`admincarrieraccounts`), and the form has "Try it".

| To change | Use |
|---|---|
| The fields and columns | `model_property_customization/carrieraccounts.php` |
| What the list says before there is a carrier | `templates/admincarrieraccounts/listempty.php` |
| "Before carriers can give a price" | event `onCbxCarrierReadiness(array &$lines)`, a list of `Rovexo\CbxCore\Sales\Delivery\DeliveryCheckLine`; the look in `templates/admincarrieraccounts/listfooter.php` |
| "Try it" | `properties/tmpl/carriertry.php`; the script `configbox/adminCarriers` fires `cbCarrierTried` (detail `ok`, `message`, `rates`) on `[data-cb-carrier-try]` |
| The states in the list | the service `CarrierStates`, replaced with a class at the same path under `CbxCustom\` |

A module whose carrier always answers in one currency can implement `HasFixedCurrency`. The list then says before the
first order that the store has no exchange rate for it.

The list says "Working" only after the carrier has answered with the settings as they are. Saving the account starts
over with "Not asked yet".

A list of your own can show such states too: the property type `liststate` takes a function `state` that gets the record
and returns a `Rovexo\CbxCore\Framework\Properties\ListState`. A filter comes with
`addDropdownFilter`, `filterChoices` (a function that gives value => words) and `filterWhere` (a function of the value and the
table's alias that gives the SQL condition).
