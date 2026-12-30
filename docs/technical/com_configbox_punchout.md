# com_configbox — PunchOut and purchase orders (OCI and cXML)

A purchasing system (SAP Ariba, Coupa, Oracle, Dynamics 365, Jaggaer, SAP S/4HANA / SRM ...) does not
order in a shop. It sends its user INTO the shop, lets them fill a cart there, and takes the cart back
as a requisition. The requisition goes through the buyer's own approval, and then the buyer's system
sends the **purchase order** - for cXML systems a `cXML OrderRequest`. ConfigBox takes both: the
PunchOut, and since 3.8.145 the purchase order, which becomes a Commerce 2 order. The documents that
follow - order confirmation, ship notice, invoice - go back to the buyer's system.

Everything is a serializer over the cart and its configurations - no second catalogue, no second
pricing.

Since 3.8.43 (PunchOut), 3.8.145 (purchase orders, documents back, edit / inspect, secure OCI, the
supplier network, the back-office screen). Code: `helpers/punchout.php` (`ConfigboxPunchoutHelper`),
`helpers/punchoutorder.php` (`ConfigboxPunchoutOrderHelper`), `helpers/punchoutdocuments.php`
(`ConfigboxPunchoutDocuments`), `src/Api/Controllers/PunchOutController.php`, `src/Api/Controllers/PunchOutAdminController.php`. Tables:
`#__cbx_punchout_account`, `#__cbx_punchout_session`, `#__cbx_punchout_line`,
`#__cbx_punchout_order_request`, `#__cbx_punchout_document`.

**On Magento** the buyer fills MAGENTO'S cart, so that is the cart that goes back
(`ConfigboxPunchoutHelper::getHostCart()`, the module's `Model/Punchout/SessionCart.php`):

- A session gets an empty Magento cart of its own; what the account's customer had in theirs stays.
- On the way back every line becomes a finished ConfigBox position, frozen at **what Magento charges**:
  the product's own price (special, tier and group prices too) plus the configuration, cart price rules
  taken off, and the ConfigBox customer group's discount. Amounts are in the store's base currency, also
  when the buyer looks at another one.
- A product without a ConfigBox configuration, or with further Magento options, is refused by name: a
  requisition line has to be one the shop can match an order to. The cart stays as it is.
- Edit and inspect put the lines back into Magento's cart. The checkout leads back to the cart.
- **Purchase orders become Magento orders** when the store says so: `punchout_host_orders` with
  `punchout_host_payment_method` and `punchout_host_shipping_method` (Settings; off by default -
  `ConfigboxCommerce2Settings::purchaseOrdersBecomeHostOrders()`). Until then an OrderRequest is answered 450.
  They are independent of the settings for AI agents' orders.
  - The order is checked against the transferred cart like everywhere (§4), then
    `Model/HostOrder/AgentOrderPlacer` places it for the account the PunchOut connection shops as, at the
    transferred prices. The `cbx_order` is its mirror (`host_order_ref`). One order per purchase order,
    also when the request died after Magento had placed it: the purchasing system's resend finishes it.
  - Shipping is Magento's: it comes **on top** of the purchase order's total and is on the invoice.
  - Staff work in Magento. `Observer/HostOrderChanged` brings status, payment, carrier and tracking
    numbers to the mirror (`ConfigboxHostOrderMirror::follow()`), which sends confirmation, ship notice and
    invoice. The invoice carries Magento's invoice number.
  - A cancellation cancels the Magento order, a change puts the new addresses and order number into it,
    both only before it is invoiced or shipped (409 after that). An address in another country is refused: it
    would change tax and shipping.

**The price sent is after the customer group's discount**, on every platform. The quote keeps that
discount on the document (`ConfigboxDocumentDiscount`), the line keeps its regular price; a requisition
has prices per line only, so `freezeRequisition()` takes each line's share off (`getByLine()`). An order
is held to the price that was sent. The unit price has two decimals, so with a quantity above 1 the lines
can differ from the quote's total by cents.

## 1. Accounts

An account is what the purchasing system signs in with. It is **bound to one shop customer**:
whoever arrives through it shops as that customer, so the prices are that customer's. The buying
organisation's individual users stay unknown to the shop.

**Who makes them.** Usually the customer's administrator, as part of a system access (the AI agents
page, "Purchasing and ERP systems"): the account is bound to the access's own service account in the
company and ended with it - see `com_configbox_machine_access.md`. The CLI makes one directly:

```
php cli/joomla.php configbox:punchout:account acme --for-customer=42                    # OCI
php cli/joomla.php configbox:punchout:account acme-ariba --protocol=cxml --for-customer=42
php cli/joomla.php configbox:punchout:account                                           # list
php cli/joomla.php configbox:punchout:account --revoke=3
```

**What the store sets on an account** (back office: *Commerce › PunchOut and purchase orders*,
`ConfigboxPunchoutHelper::saveAccountSettings()`):

| Setting | Column | Meaning |
|---|---|---|
| Addresses carts may go to | `return_url_prefixes` | one URL beginning per line; empty = any https address |
| Buyer's network ID (ANID) | `network_id` | the buyer's identity on the store's supplier network (§6) |
| Purchase orders are approved in the buyer's system | `orders_approved_upstream` | on (default): the company's limits are not applied again (§4.3) |
| Address for documents, your identity there, shared secret there | `outbound_url`, `outbound_identity`, `outbound_secret` (encrypted) | where confirmations, ship notices and invoices go (§5) |
| Documents to send | `outbound_documents` | any of confirmation, ship notice, invoice |
| Your supplier number in the buyer's SAP | `oci_vendor_id` | sent as OCI `VENDOR` |

**Secrets.** Stored as a hash. A new secret can keep the old one working for an overlap the customer
chooses (none, 1 hour, 1 day, 3 days, 7 days; `ConfigboxPunchoutHelper::setSecret()`), so the buyer's
system can be switched without a gap. The page shows "The previous PunchOut secret still works and
ends at ...".

## 2. OCI

| | |
|---|---|
| Catalogue URL | `https://<shop>/cbx-api/punchout/oci` |
| Parameters | `USERNAME`, `PASSWORD`, `HOOK_URL`; optionally `~TARGET`, `FUNCTION`, `PRODUCTID`, `OCI_VERSION`, `HTTP_CONTENT_CHARSET` |
| Secure OCI (OCI 5.0) | `https://<shop>/cbx-api/punchout/secureOci` (server to server) |

The browser arrives (GET or POST), is signed in as the account's customer and lands on the shop's
front page (or the system variable `punchout_landing_url`). The cart page shows **Transfer cart to
purchasing system** instead of the checkout. That posts one group of fields per line to `HOOK_URL`:

| Field | Content |
|---|---|
| `NEW_ITEM-DESCRIPTION[n]` | product title (40 characters) |
| `NEW_ITEM-QUANTITY[n]`, `-UNIT[n]` | quantity; the product's order unit, `C62` (piece) by default |
| `NEW_ITEM-PRICE[n]`, `-CURRENCY[n]`, `-PRICEUNIT[n]` | net unit price of the configured product |
| `NEW_ITEM-VENDORMAT[n]` | the configuration code where the line has one, else the SKU, else `CBX-<product id>` (40 characters) |
| `NEW_ITEM-EXT_PRODUCT_ID[n]` | the line's auxiliary id (`CBX-` + 20 hex characters, §4.1) |
| `NEW_ITEM-LONGTEXT_n:132[]` | the answers, as "question: answer; ..." |
| `NEW_ITEM-LEADTIME[n]`, `-MATGROUP[n]`, `-MANUFACTMAT[n]` | dispatch days, ECLASS code, manufacturer part number - when the product has them |
| `NEW_ITEM-VENDOR[n]` | the account's `oci_vendor_id`, when set |

**Reopening a line (OCI's edit / inspect).** `FUNCTION=DETAIL` with `PRODUCTID=<auxiliary id>` shows
the line read-only and sends it back unchanged; `FUNCTION=DETAILADD` puts the line back into the cart
to be changed and sent back. The ids must be lines this account was sent.

**Secure OCI.** The credentials and `HOOK_URL` never pass through the browser:

1. The buyer's server POSTs `FUNCTION=INITIALIZE` with `USERNAME`, `PASSWORD`, `HOOK_URL`. The answer
   is `<ocisecurity><SessionId/><SessionTransmissionId/><URL/></ocisecurity>`; the browser is sent to
   the `URL` (which carries only the one-time `SessionId`).
2. The transfer posts only `~OkCode=ADDI` to `HOOK_URL` - no cart in the browser.
3. The buyer's server POSTs `FUNCTION=RETRIEVEOCI` with the credentials and the
   `SessionTransmissionId` and gets the cart as `OCIField` / `OCIValue` pairs - once.

`HOOK_URL` must be https (an http address is refused with 400 on every OCI entry). GET on
`secureOci` is 405, wrong credentials 401, an unknown or fetched transmission id 404.
**Not verified against a live SAP system:** the element names of the INITIALIZE answer follow SAP's
OCI 5.0 description; SAP's exact parameter names may need adjusting on a first connection.

## 3. cXML

| | |
|---|---|
| Setup, order and profile URL | `https://<shop>/cbx-api/punchout/cxml` (also `/cbx-api/punchout/order`) |
| Credentials | Sender `Identity` = the account's identity, `SharedSecret` = its secret - or the store's supplier network (§6) |

**`PunchOutSetupRequest`** is answered with a `PunchOutSetupResponse` naming a one-time `StartPage`.
The browser opens it and shops as above; the transfer posts a `PunchOutOrderMessage` as
`cxml-urlencoded` to the `BrowserFormPost` URL, with the `BuyerCookie` echoed, a `Total` and one
`ItemIn` per line (`SupplierPartID` = configuration code, SKU or `CBX-<product id>`,
`SupplierPartAuxiliaryID` = the line's auxiliary id, `UnitPrice`, `Description` = title and answers,
`UnitOfMeasure`, `Classification` UNSPSC or ECLASS, and where the product has them
`ManufacturerPartID`, `ManufacturerName`, `LeadTime`). `operationAllowed` is `edit`.

`operation="edit"` and `operation="inspect"` with `ItemOut` lines naming their
`SupplierPartAuxiliaryID` reopen those lines: edit puts them back into the cart, inspect shows them and
sends them back unchanged (`operationAllowed="inspect"`).

**`ProfileRequest`** answers which transactions the URL takes: `ProfileRequest`,
`PunchOutSetupRequest` (operations create, edit, inspect) and `OrderRequest`.

**`OrderRequest`** - §4.

Answers, always a well-formed cXML `Response` with a `Status`:

| `Status` | HTTP | When |
|---|---|---|
| 200 | 200 | set up (`StartPage` in the answer); the order is placed, changed or cancelled; a resend of a document already taken |
| 201 | 200 | the order was taken and waits for an approver of the company (§4.3) |
| 400 | 200 / 400 | no `payloadID`, no `orderID`, no `ItemOut` lines, a return URL that is not https; HTTP 400 when the body is not cXML or declares entities |
| 401 | 200 | the sender's identity or shared secret was not accepted |
| 406 | 200 | the order is not exactly the cart that went back (§4.1), or there is no order to change / cancel |
| 409 | 200 | the orderID was used with other lines; the cart was ordered already under another orderID; the order is shipped and can no longer be changed or cancelled |
| 429 | 429 | too many requests (with `Retry-After`) |
| 450 | 200 | a request this URL does not take, or purchase orders while the shop's own checkout (Commerce 2) is off |

## 4. Purchase orders (cXML OrderRequest)

### 4.1 The order must be the cart

When a cart is transferred it is **frozen into a quote** of the account's customer (source `punchout`)
and every line gets a random auxiliary id that names exactly that frozen line (`#__cbx_punchout_line`).
The OrderRequest's `ItemOut` lines name those ids (`SupplierPartAuxiliaryID`). Each line is checked:

- the auxiliary id is one this account was sent;
- the supplier part id, the quantity, the unit price and the currency are the ones sent;
- the order carries every line of that one cart and nothing else.

Anything else is **406** with the line that differs. So the configured product, its configuration and
its price cannot drift between the cart and the order. This is strict on purpose, and it means:

- **one purchase order per PunchOut cart** - an order that combines two carts, or orders only some
  lines of one, is refused;
- **another quantity needs a new PunchOut** (or an edit, §3) - the buyer's system cannot change it in
  the order;
- an `update` may change **header data only** (§4.2).

### 4.2 Types

| `type` | What happens |
|---|---|
| `new` | the quote is accepted as an order: company and buyer account from the PunchOut account, `customer_reference` (PO number) = `orderID`, ship-to and bill-to from the order when they are complete addresses, `source` = `punchout` |
| `update` | the same lines with another reference, ship-to or bill-to are taken (200); other lines are 406 ("changed lines need a new PunchOut"); a shipped order is 409 |
| `delete` | the order is cancelled while it is pending or confirmed (200; a second cancel is 200 too); once shipped it is 409 |

Every document is kept by its `payloadID` with the answer it got: **a resend gets the same answer and
never a second order.** A second `new` with an `orderID` that already has an order is the same order
when its lines are the same (200) and a conflict when they are not (409).

### 4.3 Who approved it - the company's limits

A purchase order arrives after the buyer's own approval workflow. So by default
(`orders_approved_upstream` = on) **the company's order limits in this shop are not applied again**:
the order is placed at once. With the setting off, the limits of the account it shops as apply: above
them the order waits for an approver of the company, the answer is **201**, and the order confirmation
follows the decision.

## 5. Documents back to the buyer's system

For orders that came in as an OrderRequest:

| Document | When | Content |
|---|---|---|
| `ConfirmationRequest type="accept"` | the store confirms the order | the order's reference and total |
| `ConfirmationRequest type="reject"` | the order is cancelled (by the store, or by the buyer's `delete`) | |
| `ShipNoticeRequest` | shipped (or completed without having been shipped) | carrier and tracking number when the order has them (order form, Commerce 2) |
| `InvoiceDetailRequest` | paid - a provider's payment, or marked paid in the back office | the order's lines and totals, numbered as the order (Commerce 2 keeps no invoice document of its own) |

**Where they go:** the account's document address, identity and shared secret - or, for a buyer on the
store's supplier network without an address of its own, the network's document URL with the store's
ANID as From / Sender, the buyer's ANID as To and the network's shared secret.

**How:** queued in `#__cbx_punchout_document` once per occasion, sent right after the change and
retried after 1 min, 5 min, 30 min, 2 h, 6 h and 24 h by the scheduled webhook delivery. A 2xx cXML
answer is delivered; a 4xx other than 429 is a refusal that is not retried by itself; everything else
is retried. The back office lists every document with its attempts and last answer, can **send again**,
and can **send a test document** to an account's address without an order.

Not sent: `ConfirmationRequest type="detail"` (line-level changes by the supplier) - the shop does not
change lines of an order.

## 6. The supplier network (SAP Ariba / SAP Business Network)

On SAP Business Network a supplier is **one** network account (its ANID) for all its buyers. A buyer's
documents arrive with the network as the Sender (`AribaNetwork`) and the network's shared secret, the
buyer's ANID as a From credential and the supplier's ANID as To. So:

- The store enters its **network account once** (back office, *PunchOut and purchase orders*): on/off,
  its ANID, the network's sender identity (`AribaNetwork` by default), the shared secret, and the
  document URLs (production and test). Stored as system variables `punchout_network_*`; the secret
  encrypted.
- Each customer's PunchOut account gets the **buyer's ANID** (`network_id`). A request through the
  network is matched to the account whose `network_id` is among the From identities; a document not
  addressed To the store's ANID is refused (401).

Admin guide: `admin-guide/commerce/connect-sap-business-network.md`.

## 7. What holds

- One answer for an unknown identity, a wrong secret and a switched-off account.
- 30 setups a minute per address (`punchout_setup`), answered 429 with `Retry-After`.
- A cXML document that declares entities is refused unread; its DOCTYPE is never fetched.
- Return addresses must be https and, where the account lists prefixes, start with one of them.
  `~TARGET` is accepted only as a plain frame name.
- A start link works once; a session returns one cart in a fresh cart of its own, lasts eight hours at
  most, and ends if the browser signs in as somebody else.
- An empty cart, an unfinished configuration or a price this customer may not see is not transferred.
- A PunchOut account shops under the store's rule about who may use agents (`ConfigboxAgentAccess`).

## 8. Not built / not verified

- **Not certified or run against a live buyer system.** Every flow is tested against a buyer system
  played by the test suite, from the published cXML 1.2 and OCI 4.0/5.0 descriptions.
- Orders by **IDoc or EDIFACT** (how SAP S/4HANA without Ariba usually sends its purchase order).
- Orders that combine carts, order part of a cart or change a quantity (§4.1).
- `ConfirmationRequest type="detail"`; a supplier-side invoice document beyond the order's figures.
- Per-user identities inside one account; TLS client certificates.
- D365's optional `H_USERID` / `H_PASSWORD` headers are not read (the shared secret is).

## 9. Tests

- `tests/specs/frontend/punchout.spec.ts` - both PunchOut flows end to end, refusals, one-time links,
  revocation.
- `tests/specs/api/punchout-orders.spec.ts` - PO-01 an order that is the cart · PO-02 drift refused
  with the right status · PO-03 confirmation, ship notice, invoice · PO-04 cancellation, retries, test
  send · PO-05 cXML edit / inspect · PO-06 the supplier network · PO-07 return addresses and the
  secret's overlap · PO-08 secure OCI · PO-09 OCI DETAIL / DETAILADD.
- `tests/specs/backend/punchout-admin.spec.ts` - BO-PO-01..03, the back-office screen.
- `tests/specs/api/machine-access-systems.spec.ts` - MA-13, OCI set up by the customer.
