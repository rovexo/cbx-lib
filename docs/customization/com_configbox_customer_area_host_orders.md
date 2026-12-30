# Customization — The shop's orders in the customer area

Where the host runs the shop itself (Magento: its cart, checkout and orders), the customer area's **Orders** tab lists
the host's own orders: every order of the customer's shop account, and those of the accounts of their colleagues in
the same company account. CBX keeps none of these orders; it asks the host for them each time.

- **Who sees whose.** `Rovexo\CbxCore\Customer\AccountOrders\AccountOrders` decides it from the person and the company
  account they are a member of now (the rule CBX's quotes follow): their own account's orders and their colleagues'.
  A former member sees their own only, a person without a shop account none. Each order is asked for with these
  accounts again when it is opened, so an order's number alone shows nothing.
- **An order's page** (`tab=orders&order_ref=<number>`) has CBX's head (number, status, date, total, who ordered, the
  quote it came from, CBX's PDF and messages where CBX has a copy) and then the host's own page of the order in a
  frame: whatever the host and its extensions show of an order shows there. Where the host does not show the order to
  this person (a colleague placed it), CBX shows its own short view: lines with their options and configuration
  code, the totals, addresses, payment and shipping, shipments, invoices and the notes the customer may read.
- **The quote** that became one of these orders leads to it ("Show the order").
- **The setting** *Show the shop's orders in the customer area* (Settings, Direct customers; `customer_area_shop_orders`,
  on by default) switched off, the Orders tab opens the host's own page of the customer's orders instead.

## Templates

Each part is loaded with `renderView()` from `views/commerce2customer/tmpl/` and can be overridden on its own in
`templates/commerce2customer/` of the customization folder:

| Part | What it is | Reads |
|---|---|---|
| `tab_host_orders` | The Orders tab: search, status, list, "Show more" | `$this->hostOrders`, `$this->hostOrderStatusLabels`, `$this->filters` |
| `list_host_orders` | The table of orders, also the overview's latest | `$this->hostOrders`, `$this->hostOrderUrls`, `$this->hostOrderPdfUrls`, `$this->hostOrderQuoteUrls` |
| `host_order` | One order's page: head, links, the frame | `$this->hostOrder`, `$this->hostOrderFramed`, `$this->hostOrderCbxUrls` |
| `host_order_reduced` | CBX's short view | `$this->hostOrderDetail` (`AccountOrderDetail`, `null` where the host could not read it) |

The rows are `AccountOrder` objects (readonly; `hostOrderRef`, `createdAt` in UTC, `status`, `statusLabel`,
`grandTotalText`, `placedByName`, `purchaseOrderNumber`, `viewUrl`, and CBX's `cbxOrderId`, `quoteId`, `quoteNumber`).
Every text the host gives is plain text: escape it with `hsc()`.

Hook classes: `commerce2-customer-host-order-row` (with `data-host-order-ref`), `commerce2-host-order`,
`commerce2-host-order-frame`, `commerce2-host-order-reduced`. The frame's height until its page has loaded is
`--cb-host-order-frame-min-height` (32rem).

## Events

```php
class ObserverMyOrders {

	// Leave out what the list should not show: orders of a store view, a channel, a kind of product
	public function onCbxAccountOrdersListed(&$orders, $partyId) {
		$orders = array_values(array_filter($orders, function ($order) {
			return $order->status !== 'fraud';
		}));
	}

	// Show CBX's short view instead of the shop's page, for every order or some
	public function onCbxAccountOrderOpened(&$order, $partyId, &$framed) {
		$framed = false;
	}
}
```

Both are fired by `AccountOrders` (`EVENT_LISTED`, `EVENT_OPENED`). The list event gets one page of rows, so a filter
there makes a page shorter; the count of the tab is the host's.

## Script

`configbox/hostorderframe` makes the frame as tall as the page in it and fires `cb:hostorderframe:loaded` (bubbling,
`detail.height`) on the frame once its page has loaded. It works after an XHR injection too (`initEach`).

## Texts

All keys start with `COMMERCE2_CUSTOMER_HOST_ORDER_` (plus `COMMERCE2_CUSTOMER_FROM_QUOTE`,
`COMMERCE2_CUSTOMER_NO_HOST_ORDERS`, and the setting's `COMMERCE2_CUSTOMERS_SETTINGS_SHOP_ORDERS_*`); override them in
`language_overrides`. The labels of the totals and the statuses are the host's own, in its translations.

## A host of your own

Bind a class for `Rovexo\CbxCore\Framework\Platform\HostAccountOrders`
([Platform interfaces](com_configbox_platform_interfaces.md)). It only ever gets the accounts `AccountOrders` decided
on, and must not find an order of another account by its number. `canShowHostOrderView()` says whether the host's
own page shows an order to a viewer; where it does not, the page in the frame would show an error, and CBX's short
view (`getAccountOrderDetail()`) takes its place.
