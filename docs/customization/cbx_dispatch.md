---
description: "Packing, packing slips, labels and handing over: add labels and pick-ups to a carrier module of your own, change how an order is packed, step in before parcels leave, change the screens and the papers."
---

# Dispatch: packing, labels, handing over

> **Scope:** `Rovexo\CbxCore\Sales\Shipping\Dispatch\…` (`src/Sales/Shipping/Dispatch/`) · **Audience:** developers customizing
> a store · **See also:** [Carriers and shipments](cbx_carriers_and_shipments.md), [Service classes](com_configbox_service_classes.md)

*Commerce, Dispatch* lists the orders that are paid or on account and still have something to ship. It works without any
carrier: the staff pack, print and mark as shipped. Prices, labels, customs details, pick-ups and the state of parcels show
only while an active carrier account has a module that can do them (`DispatchFeatures`).

Settings, *Dispatch* switches the whole of it off (`dispatch_enabled`). On Magento it does not exist: orders and shipping are
Magento's there.

## The parts

| Part | What it does |
|---|---|
| `DispatchOrders`, `DispatchOrder` | The orders that wait, and one order with its lines, parcels and address |
| `Package`, `Packages` | A parcel and its contents, tables `cbx_packages` and `cbx_package_items` |
| `PackingSuggestion` | How an order could be packed, from the sizes of the products |
| `Packing` | Keeps, packs and opens parcels |
| `HandOver`, `OrderProgress` | Parcels leave: shipments, one e-mail per order, the order's status |
| `Labels`, `Customs`, `Pickups` | What a carrier makes, sells and books |
| `LabelFiles`, `LabelKeeping` | Labels and customs papers: files in `private/labels`. A label goes 90 days after its parcel left, everything with the order's address |
| `OrderShippingList` | The column of the orders list that says where the parcels are, and its filter. It is called *Shipments* beside the method's column *Delivery*; without delivery methods in the checkout it is called *Delivery* and names the method too |

A parcel is `draft` while it is being packed, `packed` while it waits for the carrier, and `handed_over` after. An order
becomes `partly_shipped` when some of its pieces have left and `shipped` with the last one; an order that is picked up
becomes `completed`. Buying a label does not change the order's status.

What the database keeps beside the parcels:

| Where | What |
|---|---|
| Table `cbx_carrier_pickups` | One row per pick-up booked: `account_id`, the carrier's confirmation (`reference`), `day`, `from_time`, `until_time`, the number of `parcels`, `price` and `currency` where the carrier names one. Written by `Pickups` |
| `cbx_order`.`pick_list_at` | When the order was last on a printed pick list, empty when never |
| `cbx_order`.`customs_details` | The customs details as entered for the order, JSON. Written by `Customs` |

## Labels from a carrier module of your own

Let the module implement `MakesLabels` beside `CarrierModule`. The staff then see its prices with a button that buys.

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Sales\Shipping\Carriers\Modules;

use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccount;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierModule;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierProblem;
use Rovexo\CbxCore\Sales\Shipping\Carriers\HttpCall;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\Label;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\LabelRequest;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\MakesLabels;

class HaulierModule implements CarrierModule, MakesLabels
{
    // getKey(), getTitle(), getConfigFields() and quote() as in "Carriers and shipments"

    public function buyLabel(LabelRequest $request, CarrierAccount $account): \Generator
    {
        $headers = ['Authorization' => 'Bearer ' . $account->need('token')];
        [$answer] = yield [HttpCall::postJson('https://api.haulier.example/labels', [
            'service' => $request->service,
            'kg' => $request->parcel->weight,
            'reference' => $request->reference,
            'to' => ['name' => $request->to->name, 'street' => $request->to->street, 'postalCode' => $request->to->postalCode, 'city' => $request->to->city],
        ], $headers)->withTimeout(40)];

        $made = $answer->json();
        if ($made->float('price') > $request->price) {
            throw new CarrierProblem(CarrierProblem::NOT_SERVED, 'The price has changed.');
        }

        return new Label($made->string('id'), $made->string('number'), 'Our haulier', $made->float('price'), 'EUR', (string) \base64_decode($made->string('png')));
    }

    public function cancelLabel(string $reference, CarrierAccount $account): \Generator
    {
        [$answer] = yield [HttpCall::postJson('https://api.haulier.example/labels/' . \rawurlencode($reference) . '/cancel', [], ['Authorization' => 'Bearer ' . $account->need('token')])];

        return $answer->status === 200;
    }
}
```

- **A label costs money.** Do not buy one for more than `$request->price`. Send `$request->reference` along: it is the same
  when the same parcel is tried again, so that a lost answer does not buy a second label.
- The message of a `CarrierProblem` is what the staff read. Give the carrier's own words.
- The label is a PNG. One that lies on its side is turned. A field from `Rovexo\CbxCore\Sales\Shipping\Dispatch\LabelPaper::getField()` in `getConfigFields()` lets
  the store choose between label printer and A4.
- `$request->customs` holds the customs details when the parcel crosses a customs border, otherwise null. Return the
  carrier's papers as `customsPdf`.
- Implement `BooksPickups` as well, and the packed parcels of the module can be picked up: `offerPickup()` gives the price,
  `bookPickup()` books it and returns the confirmation.

## Events

| Event | Arguments | When |
|---|---|---|
| `onCbxDispatchOrders` | `(array &$ids)` | The ids of the orders that are to be shipped, before they are read: leave some out |
| `onCbxPackingSuggested` | `(array &$packages, DispatchOrder $order)` | How the order could be packed: your own boxes |
| `onCbxPackageBeforePacked` | `(Package &$package, DispatchOrder $order)` | A parcel is about to be packed. Change it, or throw a `Rovexo\CbxCore\Framework\Errors\ValidationException` to refuse: its message is shown |
| `onCbxPackagePacked` | `(Package $package, DispatchOrder $order)` | It is packed |
| `onCbxLabelsPlanned` | `(array &$offers, DispatchOrder $order, array $packages)` | The services and prices are known: remove some, for example those that are too slow |
| `onCbxLabelBought` | `(Package $package, Label $label, DispatchOrder $order)` | A label is bought and kept |
| `onCbxLabelCancelled` | `(Package $package)` | The carrier takes a label back |
| `onCbxDispatchCustomsNeeded` | `(bool &$needed, DispatchOrder $order)` | Whether the order crosses a customs border: for the Canary Islands and the like |
| `onCbxPickupBooked` | `(int $id, PickupRequest $request, array $packages)` | A pick-up is booked |
| `onCbxPackagesBeforeHandedOver` | `(array &$packages, DispatchOrder $order)` | Parcels are about to leave: an empty list holds them back |
| `onCbxPackagesHandedOver` | `(array $packages, DispatchOrder $order, string $status)` | They have left, and the order has this status. The place to tell your ERP |

```php
class ObserverWarehouse
{
    /** Heavy parcels need a second person: refuse them until somebody splits them */
    public function onCbxPackageBeforePacked(&$package, $order)
    {
        if ($package->weight > 31.5) {
            throw new \Rovexo\CbxCore\Framework\Errors\ValidationException('This parcel is too heavy. Split it.');
        }
    }
}
```

A `Package` does not change. `$package = $package->with(['carrier' => 'Own van']);` gives another one.

## Screens and papers

| To change | Use |
|---|---|
| The list | `templates/admindispatch/`: `default.php`, `filters.php`, `selection.php`, `toship.php`, `order.php` (one row), `packed.php`, `group.php` (the parcels of one carrier), `pickup.php`, `moving.php` |
| Packing an order | `templates/admindispatchpack/`: `parcels.php`, `parcel.php`, `item.php`, `packed.php`, `address.php`, `label.php`, `own.php` (sending without a label from here) |
| Prices for several orders | `templates/admindispatchlabels/`: `prices.php`, `ready.php` |
| Customs details | `templates/admindispatchcustoms/default.php` |
| Pick list, packing slip, label, hand-over list | `templates/admindispatchpapers/`: `picklist.php`, `slip.php`, `label.php`, `handover.php`, `styles.php` |
| The order's card "Shipments": what is in the parcels | `templates/salesorder/parcels.php` |
| The mail "order shipped" | `templates/commerce2ordermail/shipments.php`, with `$this->parcelContents` and `$this->restFollows` |
| The words | language keys `CBX_DISPATCH_…`, `CBX_PACK_…`, `CBX_LABEL_…`, `CBX_CUSTOMS_…`, `CBX_PICKUP_…` |
| The look | `custom.css`; classes `cb-dispatch-…` and `cb-pack-…` |

The script `configbox/adminDispatch` fires `cbPackScanned` on the item's row for each piece that is scanned (detail `code`,
`scanned`, `pieces`). It works with the hooks `data-cb-dispatch-…` and `data-cb-pack-…`: keep them in a changed template.

The products' customs details are the fields `customs_tariff_number` and `customs_origin_country`.

Every class above can be replaced by one at the same path under `CbxCustom\` that extends it.
