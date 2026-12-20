# Storefront screens and their variants

Every screen a customer can reach in a CBX storefront: what it is for, and how it changes with the
store's settings, the customer's group and who the visitor is. One store can show the same screen in
several ways. A guest may see prices where a sales partner sees "Prices on request". A store on
Commerce may have a different set of exits from the cart than a classic one. This page names those
ways, so the people and tools that design, build or check a storefront can cover each of them.

It complements three other pages:

- [Frontend user stories](com_configbox_user_stories.md) say what a customer wants to do. This
  page refers to them by number (US-2.4) instead of repeating them.
- [Storefront design guide](../customization/com_configbox_storefront_design.md) holds the design
  rules: the tokens, states, icons and component classes every screen uses.
- [Views & templates](../customization/com_configbox_overriding_views_and_templates.md) says how to
  change a screen's markup, and which class names and hooks a template must keep.

Each screen is listed under its **view name**: the folder under `views/`, which is also the name a
template override uses. Each variant has a **short name** in `code` style, so a design, a test or a
design-system preview can refer to it. The variant names are this page's own labels, not names in
the code; the layout variants use the presets' names in the code.

---

## 1. What decides the variant

Five things decide most of what a customer sees. Every screen below varies along some of them.

### 1.1 Commerce: off, evaluation or live

Commerce is the second commerce module (quotes, orders, company accounts, sales partners). Its
switch has three positions:

| Mode | Storefront |
|---|---|
| **Off** (the default) | The classic cart and checkout only. None of the Commerce screens exist; their addresses show the *not available* page. |
| **Evaluation** | Everything Commerce adds, next to the classic cart buttons. The store can untick the classic buttons on the switch screen to try the new way out of the cart on its own. |
| **Live** | The cart's classic buttons (Checkout, Request a quote, Save cart) give way to Commerce's own **Checkout** and **Request a quote**, with **Save cart for later** and **Sign in** under them. |

Commerce never replaces the classic configurator, product list or product page. It adds screens
(the areas, the quote and order pages, the Commerce checkout), and it changes the cart's exits and
the configurator's finish buttons.

Two Commerce settings switch whole groups of screens on or off (Settings):

- **Turn on sales partners** (it also needs the licence's portal add-on). Off: no sales partner
  area, no request page, no dealer locator and no "Become a sales partner" link.
- **Turn on direct customers**, with **Company accounts for direct customers** (*Open to everyone*
  or *On request*). Off (with Commerce on): no company accounts and no "Open a customer account" link on
  the sign-in page. With Commerce off the link is always there and leads to registration.

### 1.2 Price state: shown, on request or hidden

Every place that shows a price is in one of three states for a given visitor:

| State | When | What the customer sees |
|---|---|---|
| `prices-shown` | The customer group has **Enable price display in configurator and cart** on, and prices are not on request. | Prices. |
| `prices-on-request` | Commerce is on, the group may see prices, and the effective **Pricing** is *Manual pricing* (see below). | No figures. Where the price would be: "Prices on request – you receive them with your quote." The visitor orders through a quote. |
| `prices-hidden` | The customer group has **Enable price display in configurator and cart** off. | No figures **and no note**: the place stays empty. |

How the effective pricing is found, for prices on request:

1. Commerce off: never on request.
2. The visitor works for an approved sales partner: the partner's **Pricing**, on its company
   record. *Global setting* passes on to the store's choice.
3. Everybody else (guests, direct customers, company members): the store's **Pricing of new
   quotes**. There is no separate setting for guests; a guest also gets the
   **Default Customer Group**, which decides the price display switch above.

A product can also keep its own prices off the page: **Show Prices** in the product's price
overview settings (Yes, No, or *Use default from settings*). It applies to the product list, the
product page, the configurator's price bar and its overview. It does not change the cart.

The hidden state applies on the product list, the product page, the configurator (price bar,
overview, answer prices, and the price data in the page source), the cart, the mini cart and the
total column of the order history. For the whole picture of which setting wins, see
[Which setting applies](../admin-guide/commerce/which-setting-applies.md).

### 1.3 Who the visitor is

| Visitor | Who | Typical screens |
|---|---|---|
| `guest` | Not signed in | List, product, configurator, cart, classic checkout, sign-in |
| `customer` | Signed in, buys for themselves | The above, account or customer area, quotes, orders |
| `company-buyer` / `company-approver` / `company-admin` | Member of a company account, by role, with optional per-order and per-month limits | Customer area with the Company and Approvals tabs |
| `partner-applicant` | Asked to become a sales partner; waiting, declined or paused | Sales partner area in its waiting, declined or paused state |
| `partner-person` | Works for an approved sales partner | Sales partner area, "Add to a quote", quotes for their customers |
| `punchout-buyer` | Came from a company's purchasing system | Configurator and a cart that transfers back instead of checking out |
| `pricer` | Prices quotes (in **People who price quotes**, or a regional sales manager allowed to release prices) | The quote pricing page |

### 1.4 Net or gross

The customer group's **Tax display mode** decides it: *B2C* shows gross prices with the tax included
in them; *B2B* shows net prices with the tax added on top. The store setting **Show gross prices to
B2B customers too** makes B2B groups see gross prices as well. Name the two
variants `tax-b2c` and `tax-b2b`. On the cart and in the checkout the group of the cart counts,
elsewhere the visitor's.

> **Platform note (Magento 2):** Magento runs the cart and checkout. The configurator has no
> ConfigBox finish button, the configurator page uses its own Magento template and ignores the page
> layout, and net or gross follows Magento's own tax display setting. An accepted quote goes into
> Magento's cart.

### 1.5 Signed in or not, for the configurator

**Configurator for signed-in customers only** (store setting). On: a guest who opens a
configurator gets the `loginrequired` page instead ("Please sign in to configure this product.").
The product list and product page still offer "Configure".

---

## 2. The finish buttons

The configurator ends with one or two buttons. The same buttons appear wherever a template or the
summary card places them. Which ones a visitor gets is decided in one place for every template, so
a design must not invent its own.

| Variant | Visitor | Buttons |
|---|---|---|
| `finish-cart` | Anybody who may order and not request quotes; everybody while Commerce is off; a purchasing-system visit | **Add to cart** |
| `finish-cart-and-quote-guest` | A guest, where the default customer group may do both | **Add to cart** and **Add to a quote** (which asks for the visitor's details in its dialog and makes an account) |
| `finish-partner-orders` | Signed in and may do both: a customer, somebody of a company, a partner person whose company may place orders | **Add to cart** and **Add to a quote** |
| `finish-partner-quote-only` | Anybody who may only request quotes: checkout is off for the group, prices come on request, the partner company may not place orders, or the product hides its prices | **Add to a quote** only |
| `finish-none` | Anybody who may do neither | No button, one sentence: "Your account can't order or request quotes online. Please contact us." A guest reads "You can't order or request quotes online without signing in. …" with **Sign in** beside it |

Somebody who is not signed in counts as a member of the **default customer group**. After a sign-in on
the page their own group decides, and the buttons change in place: one can go, one can come. While
Commerce is on trial and the classic cart buttons are kept, **Add to cart** stays as long as the classic
cart offers something (saving the cart, for example).

The buttons appear on every configurator page, or only on the last one when **Show cart button
only on last page** is on (product setting, or the store's default). On a phone's last step "Add to
a quote" moves under the questions, next to Back. "Add to a quote" opens a dialog: a direct customer
chooses one of their own open quotes or starts a new one, with a reference and a note; a partner person an
open quote of the company, or a new one for a kept customer, a new customer, or (unless the partner has to
name its customers) nobody named.

---

## 3. The ways out of the cart

| Variant | When | Buttons in the cart's summary |
|---|---|---|
| `cart-exits-classic` | Commerce off | **Checkout**, **Request a quote** and **Save cart for later**, each only where the customer group allows it (**Enable checkout**, **Enable Quotation Request**, **Enable Save Order**). The first one shown is the main button. |
| `cart-exits-eval` | Commerce in evaluation, classic buttons kept | The classic buttons as above, plus **New checkout (preview)** and **New quote request (preview)**. |
| `cart-exits-commerce` | Commerce live, or in evaluation without classic buttons | **Checkout** (straight to the checkout) and **Request a quote** (to the quote request), each only where the customer may; **Save cart for later** where the group allows it; **Sign in** for visitors. Somebody who acts for customers says who it is for first. |
| `cart-exits-on-request` | Prices on request | Classic Checkout and Request a quote are not offered. Commerce offers **Request a quote** only. Save cart stays if the group allows it. |
| `cart-exits-punchout` | A purchasing-system visit | Only **Transfer cart to purchasing system**, with a note on where the visitor came from. No checkout, no Commerce exit, no "Add another product". |

With Commerce off, a group that has all three permissions off gets a cart with no way forward:
design for an empty action area. **Add another product** (and Continue Shopping on the empty cart)
appears only when **Product List for continue shopping** is set.

---

## 4. The screens

Each screen has its own page in [Designing a custom storefront](../customization/storefront/README.md):
what is on it, its variants, its states and messages, its phone layout and the settings that change
it.

| Screen | Views | Page |
|---|---|---|
| Product list | `productlist` | [Product list](../customization/storefront/product-list.md) |
| Product page, reviews | `product`, `productmedia`, `productdetailpanes`, `reviews`, `reviewform` | [Product page and reviews](../customization/storefront/product-page.md) |
| Configurator | `configuratorpage`, `question` and the `question_*` types, `blockpricing`, `blocknavigation`, `blockvisualization`, `finishbuttons`, `chatadvisor` | [Configurator](../customization/storefront/configurator.md) |
| Cart, PunchOut | `cart` | [Cart](../customization/storefront/cart.md) |
| Classic checkout | `checkout`, `checkoutaddress`, `checkoutdelivery`, `checkoutpayment`, `checkoutpspbridge`, `customerform`, `record`, `paymentresult` | [Classic checkout](../customization/storefront/classic-checkout.md) |
| Sign-in, classic account, classic quotes | `user`, `userorder`, `position`, `rfq`, `rfqthankyou`, `saveorder`, `terms`, `refundpolicy`, `loginrequired` | [Sign-in, classic account and classic quotes](../customization/storefront/classic-quotes-and-account.md) |
| Checkout & quotes, Commerce checkout | `commerce2exit`, `commerce2customerpicker`, `commerce2checkout`, `commerce2payment`, `commerce2addresses` | [Checkout & quotes](../customization/storefront/checkout-and-quotes.md) |
| Quote, order | `commerce2quote`, `commerce2order` | [Quote and order pages](../customization/storefront/quote-and-order.md) |
| Customer area | `commerce2customer` (also the company request page), `agentaccess`, `accountagentactivity`, `accountsecurity` | [Customer area](../customization/storefront/customer-area.md) |
| Sales partner area | `commerce2partner` (also the application page), `invitation` | [Sales partner area](../customization/storefront/partner-area.md) |
| Pricing, approvals, dealer locator | `quotepricing`, `approvals`, `partnerlocator`, `commerce2unavailable` | [Pricing, approvals, dealer locator](../customization/storefront/more-commerce-pages.md) |

The [flows](../customization/storefront/flows.md) show the user stories as paths across these
screens, one row per variant.

---

## 5. Not covered here

- E-mails and PDF documents (the classic quotation `quotation`, `commerce2quotepdf`, `pdfdocument`,
  invoices, and the e-mail views `emailtemplate`, `emailinvoice`, `emailcustomerregistration`):
  see [E-mails](../technical/com_configbox_emails.md) and
  [PDF documents](../technical/com_configbox_pdf_documents.md).
- Back-office screens whose view names do not start with `admin`: `quote`, `quotes`, `salesorder`,
  `salesorders`, `companies`, `company`, `companyusers`, `invitations`, `machineaccesses`,
  `agentactivity`, `punchoutadmin`, `salespartnermap`, `managerhome` (a regional sales manager's
  home), and the record lists `address`, `addresses`, `party`, `parties`, `partyrelationship`,
  `partyrelationships`, `productgrouprate`, `productgrouprates`, `salespartnerproduct`,
  `salespartnerproducts`, `salespartnerterritory`, `salespartnerterritories`, `regionalsalesmanager`,
  `regionalsalesmanagers`.
- The back office, including `commerce2switch` and `commerce2dashboard`:
  [Admin Guide](../admin-guide/README.md).
- Sub-views that render inside the screens above: `selectionlist`, `sdvisualization`; the cart,
  quote and order lines use `selectionlist` for their selections.
- `commerce2company` and `commerce2quotes`: their addresses lead to the tabs of the customer and
  partner areas.
- `customview`: a menu item that shows a store's own view by name; what it shows is the store's.
- Host wrappers and plumbing: `m2configurator`, `m2visualization`, `wpconfigurator`, `ajaxapi`,
  `blank`, and the `examples` and `examples1` views.

## 6. Decided by

For developers, the functions behind the variants above:

| Decision | Function |
|---|---|
| Commerce mode, classic cart buttons | `ConfigboxCommerce2Settings::getMode()`, `isEnabled()`, `showsClassicCartButtons()` |
| Prices shown, on request, hidden | `ConfigboxConfiguratorApiHelper::canSeePricing()`, `pricesAreOnRequest()`, `showsPricesOnRequestNote()`, `mayShowPrices()` |
| Ordering without a quote | `ConfigboxConfiguratorApiHelper::mayOrderWithoutQuote()` |
| Customer group permissions | `ConfigboxPermissionHelper::isPermittedAction()` |
| Net or gross | `ConfigboxPrices::showNetPrices()`, `groupShowsNet()` |
| Finish buttons, *Buy*, the cart's exit and its words | `ConfigboxBuyingOptions` |
| Configurator page layout | `ConfigboxPageLayout::forProduct()` |
| Sign-in for the configurator | `ConfigboxPermissionHelper::canUseConfigurator()` |
