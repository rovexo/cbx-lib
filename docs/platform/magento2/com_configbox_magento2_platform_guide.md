# CBX on Magento 2 — Platform Guide

> **Audience:** integrators and developers running CBX on Magento 2 · **Scope:** what is different about the Magento 2 edition — installation, the admin area, connecting products, and which jobs Magento handles instead of CBX · **Last reviewed:** 2026-12-30
>
> **Store admins:** the task-oriented manual is the [Admin Guide](../../admin-guide/README.md) —
> start with its [CBX on Magento 2](../../admin-guide/magento2/README.md) section, which
> covers the division of labor and product connection in plain language. This document is the
> technical counterpart.

**TL;DR** — On Magento 2, CBX is the **configurator engine only**; Magento is the shop.
You build products, questions, rules and calculations in CBX (the **CBX**
entry in the Magento backend) and attach a CBX product to a Magento catalog
product via a **custom option of type "CBX Configuration"**. Cart, checkout, orders,
customers, emails, tax and currency are all Magento's — CBX's own commerce screens are
hidden on this platform. Updates ride on `composer` + `bin/magento setup:upgrade`.

---

## 1. Division of labor — what Magento owns, what CBX owns

This is the one table to internalize; it decides which parts of the general CBX
documentation apply to you. In one picture: CBX produces the configured item, and
everything from the cart onward is Magento's.

```mermaid
flowchart LR
    subgraph CBX ["CBX — configurator engine"]
        CONF["Pages · questions · answers<br>rules · calculations · visualization"]
    end
    subgraph MAG ["Magento — the shop"]
        SHOP["Catalog · cart · checkout · orders<br>customers · email · tax · currency"]
    end
    CONF -->|"configured item, via a custom option"| SHOP
```

| Concern | Owned by | Notes |
|---|---|---|
| Product configurator (pages, questions, answers, rules, calculations, visualization) | **CBX** | The whole [configurator-building reference](../../functional/com_configbox_configurator_building.md) applies unchanged. |
| Product catalog, listings, product pages | **Magento** | CBX's own product list and product page answer "page not found" (`hostOwnsProductPages()`). |
| Cart & checkout | **Magento** | The configured item goes into Magento's cart as a product with a custom option; Magento runs checkout. CBX has no storefront checkout here. |
| Orders & order management | **Magento** | Configured selections, SKUs and prices are embedded in the Magento order line item. Without Commerce, CBX has no Orders screen. With Commerce, its **Commerce > Orders** holds CBX's record (a mirror) of an order placed from a quote or by a purchasing system (§5); the order itself is Magento's, and the rest of the shop's orders have no CBX record. |
| Customers & accounts | **Magento** | Shoppers are Magento customers/guests; Magento signs them in. With Commerce, CBX keeps a person for a customer who asks for quotes or uses the customer area, tied to the Magento customer, and the company accounts they belong to (§5a). |
| Order email | **Magento** | Order confirmations, invoices and shipments are Magento's - see [Order e-mails on Magento](#order-e-mails-on-magento). CBX's Notifications screen is hidden. CBX's other mails (invitations, quotes, approvals) go out through Magento's mail transport. |
| Tax | **Magento** | CBX reads the Magento product's tax class/rate so configurator prices match the store. |
| Currency & price display | **Magento** | Store currency and locale come from Magento's store configuration. |
| Languages | **Magento** (store views) | CBX derives its language list from the locales of your Magento store views; translatable CBX content gets one tab per store-view language. |
| Shipping & payment methods | **Magento** | CBX's shipping/payment screens are hidden. |
| Discounts & promotions | **Magento** (cart rules) | CBX pricing produces the item price; Magento cart price rules apply on top. |
| Product details | **Magento** | The product page is Magento's, with Magento's own description and detail tabs; the configurator sits in it. CBX's **detail panes** are not shown on Magento, whatever the product's display settings say. |

## 2. Installing and updating

CBX 4 ships as two Composer packages on Packagist: `rovexo/cbx-magento` (the Magento module,
`Rovexo_Cbx`) and `rovexo/cbx-lib` (the platform-independent engine it depends on - Composer installs
it with the module; do not require it yourself). Require version 4:

```bash
composer require rovexo/cbx-magento:^4.0
bin/magento module:enable Rovexo_Cbx
bin/magento setup:upgrade
```

Make a backup of the database first. In production mode, deploy the shop afterwards as after every new module. Name the
languages of your store views and admins:

```bash
bin/magento setup:di:compile
bin/magento setup:static-content:deploy en_US
bin/magento cache:flush
```

Run `bin/magento configbox:search-index` once, so that Magento's search finds products by their questions and answers.

**Update:** make a backup, then:

```bash
bin/magento maintenance:enable
composer update rovexo/cbx-magento rovexo/cbx-lib
bin/magento setup:upgrade
bin/magento configbox:search-index
bin/magento cache:flush
bin/magento maintenance:disable
```

Keep visitors out with maintenance mode until `setup:upgrade` has run: CBX updates its database only there, and until
then the new files work with the database of the old version. Always update both packages together; a new module needs
a matching engine, and with the module alone Composer may keep the old engine without a word. In
production mode, deploy the shop as above after `setup:upgrade`, before `cache:flush` and `maintenance:disable`. If the
shop uses Varnish or a CDN, empty its page cache too.

**Remove:** make a backup and take the CBX Configuration option off your products, so that nobody orders them without a
configuration. Then:

```bash
bin/magento module:disable Rovexo_Cbx
composer remove rovexo/cbx-magento
bin/magento setup:upgrade
```

Disable in the same command every module of yours that depends on `Rovexo_Cbx` (for example `Rovexo_CbxCustomizations`):
Magento refuses to disable a module another enabled one needs.

**While CBX is off, a cart that still holds a configured product cannot be opened**: Magento answers its cart page
and mini cart with an error, because the option type "CBX Configuration" is unknown without the module. The shop's
other pages, its own products, customer accounts, past orders and the admin work. Empty such carts first, or switch
CBX off at a quiet time and on again soon. Switched on again (`module:enable`, `setup:upgrade`), the carts open with
their configured lines as before.

In production mode, deploy the shop as above. Please use these commands instead of `bin/magento module:uninstall`, which
stopped with an error in our test on Magento 2.4.9. CBX's tables stay in the database (`cbx_…`; before
4.2 `configbox_…` and `cbcheckout_…`), so your products are there again if you install CBX later.

If `setup:upgrade` asks for the ionCube Loader, it is missing on the command line or too old for your PHP version. Install
it and run `bin/magento setup:upgrade` again; nothing has to be removed first.

> **ConfigBox 3 packages are gone.** `rovexo/configbox-magento2` and `rovexo/configbox-php` are no longer
> on Packagist and get no further releases. A store on ConfigBox 3 moves to CBX 4 by requiring
> `rovexo/cbx-magento:^4.0` instead - see the
> [breaking-changes log](../../migration-to-cb4/breaking-changes-log.md) for what changes for custom code.

The pieces layer like this — the module plugs CBX into Magento, the engine underneath
is platform-independent, and `setup:upgrade` is what touches the database:

```mermaid
flowchart TD
    CR["composer require rovexo/cbx-magento:^4.0"] --> MOD["Rovexo_Cbx<br>Magento 2 module"]
    MOD -->|"depends on"| ENG["rovexo/cbx-lib<br>platform-independent engine"]
    SU["bin/magento setup:upgrade"] -->|"recurring setup step<br>applies CBX migrations"| DB[("CBX tables in<br>Magento's database")]
```

- **Database setup and every later schema/data update run inside `setup:upgrade`.**
  The module registers a recurring setup step that applies CBX's own migration
  scripts — there is no separate CBX installer or update button. After a
  `composer update` of the CBX packages, run `bin/magento setup:upgrade` as you
  would for any module.
- **Requirements:** Magento 2.4.4 or later (tested on 2.4.9), **PHP 8.1 – 8.5** (Composer refuses other versions), and the
  PHP extensions gd, json, mbstring, mysqli, openssl, soap, xml and zip. The pricing/rule engine ships
  ionCube-encoded, so the server needs the **ionCube Loader** for its PHP version: loader 13 covers PHP
  8.1 – 8.2, loader 14 PHP 8.1 – 8.3, loader 15 PHP 8.1 – 8.4, loader 15.5 also PHP 8.5. Without it the CBX admin says so, and a
  storefront page that needs the engine stops with the loader's message.
- **License:** CBX licenses are **domain-bound**. On a new shop, **CBX > Dashboard** opens a short guide that asks for
  the key first; later it is changed on the dashboard under **Licence and add-ons**. A key for ConfigBox 2 or 3 is not
  accepted. If the license is missing or expired, a notice dialog appears in the Magento backend with a link to enter a
  new key. A licence covers one live
  address and three test addresses, added in the client area of the CBX website; local development
  addresses need no registration.
- **CLI:** the full `configbox:*` command suite is registered on `bin/magento` — cache
  clearing, migrations (`configbox:migrate`, `configbox:migrate:unblock`), reading/writing
  settings from scripts (`configbox:config:*`), and task running. See the
  [CLI commands reference](../../technical/com_configbox_cli_commands.md); the commands are
  identical on every platform, only the binary (`bin/magento`) differs.

## 3. The CBX area in the Magento backend

- **Menu:** a top-level **CBX** entry. Its flyout carries CBX's own menu (dashboard, products,
  orders, settings and the rest, filtered by what the user may do), with the product tree as an
  expandable first column. The CBX pages draw no menu of their own on Magento.
- **Permissions:** each CBX permission is an ACL resource under **Configbox** in *System > Permissions >
  User Roles* (`quotes:manage` is `Rovexo_Cbx::perm_quotes_manage`). `Rovexo_Cbx::administration` is
  the menu entry, and `::regional_manager_only` makes the role a regional sales manager. CBX's own
  **Permissions** screen shows and changes the same rights, with explanations. CBX checks them on every
  screen and task. An admin user has one role: for somebody who needs two, the screen makes a new role
  with everything both have, Magento's own rights included. Later changes to the two do not reach it.
- **Who handles what** names admin users here, no customers. Everybody whose role opens CBX can be
  picked. They are told by e-mail, with a link into the back office, and decide the kind they are named
  for there, also without the right in their role. The update to 4.2 turns customers named before into
  the admin users with the same e-mail address. The dashboard and the log say who has none. How it works
  inside: [Permissions](../../technical/com_configbox_permissions.md).
- **Nothing under Stores > Configuration.** CBX deliberately adds no section to
  Magento's system configuration. All CBX settings live in the CBX area's own
  **Settings** screen (or via `bin/magento configbox:config:*`).
- **Reduced menu compared to Joomla/WordPress:** because Magento owns commerce (§1), the
  CBX admin menu on Magento shows **Dashboard, Products, Calculations, Materials, Product
  Transfer**, the **AI Assistant** group (with Agent activity), the **Automation** group (**Keys**,
  **Webhooks**, **Customer webhooks**), **Languages**, and **Settings, Help**. Product
  Lists, Orders, Customers, Payments, Reviews, Store Information, Customer Fields and
  Notifications are hidden — those jobs are done in the corresponding Magento screens. The
  Settings screen likewise hides options that only make sense with CBX's own cart/checkout;
  that includes its **Payment Methods**, **Shipping** and **Countries** groups, which hold those
  lists on the other platforms (they are not menu entries anywhere).
- **The Commerce group on Magento.** Where Commerce is switched on, the **Commerce** group shows
  **Quotes, Orders, Companies** and **All customers**, plus the sales partner
  entries (**Account requests, Sales territories, Regional sales managers**, or the single dimmed
  **Sales partners** entry marked *off* while sales partners are switched off). **Payments** — the
  ledger — is not part of it on Magento: payments are Magento's. **Payment providers** is not a
  menu entry on any platform: the list sits in the Settings group **Payment Methods**, which
  Magento does not have.

## 4. Making a Magento product configurable

A CBX product is attached to a Magento catalog product through a **custom option**:

1. Build the product in CBX first (CBX > Products) — pages,
   questions, answers, rules, calculations, as in the
   [configurator-building reference](../../functional/com_configbox_configurator_building.md).
2. Edit (or create) the Magento product: **Catalog > Products > … > Customizable Options >
   Add Option**.
3. Set the option type to **"CBX Configuration"** (under the *rovexo* group) and pick
   the CBX product from the dropdown that appears.
4. Save. The configurator now renders automatically on that product's storefront page — in
   the product-options area, with the visualization in the media/gallery area. **No widget,
   CMS block or manual placement is needed** (or possible); the custom option is the only
   attachment point.

The attachment, in one picture — the custom option is the only link between the two
products, and it is also what makes the configurator appear on the storefront page:

```mermaid
flowchart LR
    MP["Magento catalog product"] --> CO["Customizable option<br>type: CBX Configuration"]
    CO -->|"selects"| CP["CBX product<br>built in the CBX admin"]
    MP -->|"renders automatically"| SF["Storefront product page<br>configurator in the options area,<br>visualization in the gallery area"]
```

The CBX↔Magento product link is kept in a mapping maintained on product save/delete,
and **survives product duplication** — duplicating the Magento product copies the link to the
same CBX product.

> **One CBX custom option per Magento product.** The product link supports exactly one
> CBX product; adding a second CBX option is not supported and silently keeps
> only one of the links.

## 5. What happens in cart, checkout and orders

When the customer adds a configured product to the cart, CBX stores the full
configuration in its own tables and writes a **summary into the Magento quote item's custom
option value**: the selected answers as formatted text, the answer **SKUs**, and the net/gross
totals. From there on the flow is pure Magento:

- The cart and checkout show the configured selections as the custom option's value; the
  item price is the CBX-calculated price (tax per the product's Magento tax class).
- The Magento **order** carries the same selection summary and SKUs on the line item — this
  is what fulfilment works from (answer SKUs are set on CBX answers; see the
  configurator-building reference).
- **Wishlists** work: the configuration is preserved when a configured product is added to a
  wishlist and later moved to the cart.
- **The cart follows CBX's prices.** Each time Magento works out the cart, every configured line is brought up to
  date with what CBX prices now for the signed-in customer: a changed price, a customer group's own prices after
  signing in, an answer that is no longer sold. An order keeps the line as it was when it was placed.
- **A line that can no longer be ordered as it is** (for example a date that now lies outside its question's
  limits) carries an error under the line, as Magento does for an item out of stock: the checkout sends the
  customer back to the cart, and every way of placing the order (checkout, REST, GraphQL) refuses it until the
  customer changes the configuration. A store adds its own reasons with the event `onConfigBoxGetCheckoutIssues`.
- Order status, invoices, credit memos, shipment and all order emails are standard Magento. Look for orders in
  **Sales > Orders**; CBX's **Commerce > Orders** (with Commerce) lists only the orders placed from a quote or by a purchasing system.

The whole handoff as a sequence:

```mermaid
sequenceDiagram
    actor Shopper
    participant CBX
    participant Magento
    Shopper->>CBX: Configure product, add to cart
    CBX->>CBX: Store full configuration in CBX tables
    CBX->>Magento: Write summary to the quote item's custom option<br/>selections as text, answer SKUs, net/gross totals
    Shopper->>Magento: Cart, checkout, payment
    Magento->>Magento: Order line item keeps the summary and SKUs
    Note over Magento: Fulfilment, invoices, emails — standard Magento
```

CBX features that are part of its own checkout on other platforms — saved carts and CBX reviews — are **not
available** on Magento; use Magento equivalents where they exist. Quotes are available where Commerce is switched
on: buyers use **Add to a quote** under **Add to Cart**, and staff find the quotes under **Commerce > Quotes** in the
CBX area.

### 5a. The customer area on Magento

With Commerce and its customers switched on, CBX's customer area (quotes, company account, colleagues) works on
Magento too; the customer signs in with their Magento account.

- **Its Orders tab lists the shop's orders**: the Magento orders of the customer's account, and with a company
  account those of their colleagues, each with who placed it, its amount and the quote it came from. Guest orders
  are not listed. An order opens with Magento's own order page inside the customer area, without the shop's
  header; a colleague's order opens the same way, without **Reorder**. Somebody of another company, or a visitor,
  gets nothing.
- **The setting** *Show the shop's orders in the customer area* (Commerce settings, `customer_area_shop_orders`,
  on by default): switched off, the Orders tab opens Magento's own **My Orders** instead. Choose that if other
  extensions change the shop's orders in a way the list does not show.
- **Colleagues are found through CBX**: a member of a company account counts with their Magento customer. A member
  CBX knows no customer of (for example one brought in by an import) is tied to one by
  `bin/magento configbox:company-members:link --apply`, only where the member's e-mail address is that of exactly
  one confirmed customer and no other CBX person names that customer; without `--apply` it only lists what it would
  do, and the rest with the reason. The update to 4.2 ran it once by itself.
- **A store can step in** with the events `onCbxAccountOrdersListed` and `onCbxAccountOrderOpened`, for example to
  show CBX's short view of an order instead of Magento's page. The short view shows the subtotal and shipping the way
  the store's tax display for orders does (without tax, with tax, or both). Details:
  [The shop's orders in the customer area](../../customization/com_configbox_customer_area_host_orders.md).

### Order e-mails on Magento

Every order is a Magento order, so Magento mails it, with its own templates (Marketing > Email Templates) and
switches (Stores > Configuration > Sales > Sales Emails). CBX's own Commerce order e-mails stay silent
(`ConfigboxCommerce2OrderMail::isSilent()`) and their settings are not shown.

| Moment | Does the customer get a mail? |
|---|---|
| Order placed: the shop's checkout, an AI agent's order, a purchasing system's order | yes, Magento's order confirmation |
| Order placed when staff approve an AI agent's order in the back office | yes: Magento itself mails orders placed in its storefront and APIs only, so `AgentOrderPlacer::confirm()` has it send the confirmation there |
| Shipped | only if staff tick **Email Copy of Shipment** while they create the shipment; it is not ticked by default |
| Cancelled | no: Magento has no such mail. Staff can add a comment to the order with **Notify Customer by Email** |

### AI agents placing shop orders (3.8.65)

Off by default. Commerce settings → **AI agents may place shop orders**, with a **payment method**
(an enabled offline one: check / money order, bank transfer, purchase order, cash on delivery) and a
**shipping method** for those orders. All three must be set, or agents keep preparing quotes the customer
completes in the shop (`ConfigboxCommerce2Settings::agentsMayPlaceHostOrders()`).

Switched on, `cbx_shop_accept_quote` places a **Magento order** (`AgentOrderPlacer`, in the module):

- for the accepting person's shop account (else the quote customer's, when that is a person with one);
- in a cart of its own, never the customer's shopping cart; the lines are the quote's frozen lines, priced at
  the line's unit net (custom price), the configuration text taken from the quote, not today's product;
- with the quote's address, the store's agent shipping method (its charge comes **on top** of the quoted
  total, and the agent's answer says so) and the agent payment method, the customer reference as PO number;
- only if Magento comes to the quote's own figures, net and tax. A discount on the quote's total, another
  currency or another tax rate refuses the order instead of changing its price.

What would stop it is checked when the agent accepts. Where agent orders are held for approval, the order is
placed when staff approve it. The ConfigBox order is the order's **mirror** (`convert()` plus the Magento
number in `host_order_ref`, on quote and order), and the Magento order carries `ext_order_id`
`cbx-quote-<id>` and a status comment. It is placed once: the quote is claimed with the reserved order number
first, so a retry or a second approval finds the order instead of placing another.

A person accepting a quote still gets "contact us": people order through the shop's own checkout.
`cbx_shop_place_order` and `cbx_shop_reorder` stay withheld (orders start from a quote here); `get_order` and
`list_orders` read the mirrors. Spec: `tests/e2e/specs/agent-host-order.endpoint.spec.ts` in cbx-magento.

**Agent platforms (ACP, UCP)** check out the same way once they are switched on, with several lines and on
invoice only - see "On Magento 2" in
[Agent commerce protocols](../../technical/com_configbox_agent_commerce_protocols.md).

## 6. Storefront behavior notes

- **URLs:** CBX storefront requests (configurator AJAX etc.) all go through
  `<store-url>/configbox/index/index?controller=…&task=…` and carry Magento's `form_key`.
  There are no per-view "pretty" CBX URLs on Magento — relevant when reading logs or
  debugging with support.
- **Links that leave the session go through `KLink::getShareableRoute()`, never `getRoute()`.**
  `KLink::getRoute()` puts the visitor's `form_key` into every storefront route (and the back office
  puts its secret key into every admin route). The storefront's own forms need it: they post to those
  routes without a hidden `form_key` field, and Magento's CSRF check refuses the POST without it.
  A link handed to somebody else (an assistant's tool answer, a mail, an invitation, a webhook,
  anything stored for later) must not carry the sender's key. `KLink::getShareableRoute($url)`
  returns the same address, absolute and without `form_key` or `key`. The platform method behind it
  is `KenedoPlatformMagento2::getShareableRoute()`; platforms without one fall back to an absolute
  `getRoute($url, false)`. A customization that mails or exports a ConfigBox link should use it
  too. A form's `action` stays `getRoute()`.
- **Links to "configure this product" point at the Magento product page.** The configurator has
  no page of its own on Magento — it is embedded in the product page — so
  `KenedoPlatform::p()->getConfiguratorPageUrl($productId)` resolves the Magento product carrying
  the `configbox_product_id` attribute (enabled and visible on its own; the first match) and
  returns its storefront URL. The chat advisor's product finder builds its configurator links through
  it. When no mapped product qualifies,
  the link falls back to the ConfigBox route above, which still renders the configurator on a bare
  page. Customizations handing out such links should call the same method rather than
  `KLink::getRoute()` with the `configuratorpage` query.
- **ConfigBox has no product list or product page of its own here.** `view=productlist` and
  `view=product` answer with Magento's "page not found" page, because the platform says
  `hostOwnsProductPages()`; the configurator is not affected. Nothing in the component links to them:
  `ConfigboxStorefrontCatalogHelper::getProductUrl()` (the product feed, `llms.txt`, the API's and the AI
  assistants' `url`) gives the mapped Magento product's page, or the configurator of a product no Magento
  product sells (the shop's start page when it has no configurator pages), and `getProductListUrl()` ("Continue shopping", "Configure a product") the shop's start
  page in the current store view. Customizations should ask these two as well.
- **The quote is the cart** (`KenedoPlatform::p()->hostOwnsCart()` is true here). A configuration
  becomes a quote item only through the product page's add-to-cart form, which the module turns
  into a cart option carrying the configuration and which marks the position finished
  (`Model\BuyRequest\ConfigurationApplier`); ConfigBox's own cart task and cart page play no part.
  Anything that adds "for" the visitor — the chat advisor's `add_to_cart` tool — therefore
  validates and then submits that form (`#product_addtocart_form`) from the page instead of
  calling ConfigBox's cart, with `in_cart=1` (`getHostCartSubmitFields()`) so Magento shows the
  cart afterwards whatever `checkout/cart/redirect_to_cart` says; see the chat advisor doc §4.
  The advisor offers its cart tools only to visitors who may order the product, as the product page's
  own button does (`Assistant\Advisor\Tools\CartAccess`).
- **Content Security Policy:** the module ships a CSP whitelist for the external hosts
  CBX may use (`*.fontawesome.com`,
  `*.configbox.at`, `data:` images). If you run a **custom** CSP setup in restrict mode and
  see blocked resources on configurator pages, check these hosts first.
- **Caching:** CBX caches product/configurator structure server-side (APCu when available,
  file cache otherwise). Normal admin edits invalidate caches themselves. After changing CBX
  data outside the admin UI (imports, direct DB work), clear with `bin/magento configbox:cache:clear`
  — or simply flush the Magento cache: **`bin/magento cache:flush` / `cache:clean` and the admin's
  Cache Management buttons clear the CBX caches too** (the module observes Magento's
  cache-flush events; CLI clears reach web APCu via a shared cache-generation stamp).

All the cache-clearing paths converge on the same cache:

```mermaid
flowchart TD
    A["Normal edits in the CBX admin"] -->|"invalidate automatically"| CACHE[("CBX structure cache<br>APCu or file")]
    B["bin/magento configbox:cache:clear<br>after imports / direct DB work"] --> CACHE
    C["bin/magento cache:flush / cache:clean<br>or the admin's Cache Management buttons"] -->|"module observes<br>cache-flush events"| CACHE
```

- **Search:** Magento's Catalog Search finds a CBX product by what its configurator offers (its questions,
  answers, descriptions, product lists, a store's own fields): CBX writes the product's search text into the hidden
  attribute `cbx_search_text`, per store view and language, whenever CBX content changes, and Magento's indexer
  re-reads just those products (with **Update by Schedule**: at its next cron run). The full run is
  `bin/magento configbox:search-index`. Details: [Site search § 6, Magento](../../customization/com_configbox_site_search.md#magento).

### Moving CBX's buttons on the product page

A Magento product page that carries the configurator has two sets of buying controls. They belong to
different owners, and each is moved with its owner's tools:

| What | Whose | Where it comes from | Move or change it with |
|---|---|---|---|
| Quantity and **Add to Cart** | Magento's | `Magento_Catalog::product/view/addtocart.phtml`, block `product.info.addtocart.additional` (a CBX product has a custom option, so Magento always uses this block, not `product.info.addtocart`) | Your theme's `catalog_product_view.xml` and template overrides, as for any Magento product |
| **Add to a quote** and the sentence for somebody who may do neither | CBX's | Block `cbx.product.buying` (`Rovexo\Cbx\Block\Product\View\Buying`), template `Rovexo_Cbx::product/view/buying.phtml` | Layout XML, a theme template, CSS; texts and who sees what on the CBX side |
| Who may order, who may ask for a quote | CBX's | `ConfigboxBuyingOptions` (customer groups, quote pricing, sales partners, the events `onConfigBoxGetOrderBlocker` / `onConfigBoxGetQuoteBlocker`) | CBX's settings and a customization observer, never the template |

**Where CBX's block is by default.** `cbx.product.buying` is a child of Magento's
`product.info.addtocart.additional`. Magento's `addtocart.phtml` prints its children inside
`.box-tocart .actions` right after the button, so "Add to a quote" stands under **Add to Cart**, as wide
(the module's `catalog_product_view.xml`). For somebody who may not order, CBX's stylesheet hides Magento's
quantity and **Add to Cart** (`.box-tocart .field.qty`, `.box-tocart .action.tocart`) wherever the block is,
and "Add to a quote" becomes the primary button. The block renders nothing on a product without the
configurator.

**Wherever you put it, it keeps working.** Nothing finds the block or the button by position:

- `[data-cb-m2-buying]` is the block. Its `data-may-order` (`1`/`0`) says whether Magento's button applies.
- `[data-cb-add-to-quote]`: any element with it opens the "Add to a quote" dialog for the configuration on
  the page (`configbox/commerce2quotedialog`, one click handler on the document). `data-needs-login` asks for
  the sign-in first. `data-alone-class` / `data-beside-class` are its classes without and with a cart button.
- `.cb-m2-buying-blocked` is the sentence; its first child takes the text.
- After a sign-in on the page, the native event `cbFinishButtonsUpdated` bubbles up to the document with
  `detail`: `mayOrder`, `mayQuote`, `needsLogin`, `blockedMessage`. `configbox/m2` updates the block on it;
  a theme's own script can listen to it too. The configurator's XHR updates never re-render the block.
- Magento's full-page cache keeps one page per kind of visitor (`Observer\BuyingOptionsContext`), so the
  block is right for every visitor in any container of the product page.

Keep one `cbx.product.buying` per page, on the product page (the button needs the configurator on the
same page).

#### 1. Move the block with layout XML (most stores)

In your theme, `app/design/frontend/<Vendor>/<theme>/Magento_Catalog/layout/catalog_product_view.xml`, or in
a module of your own with `<sequence><module name="Rovexo_Cbx"/></sequence>`, at
`view/frontend/layout/catalog_product_view.xml`:

```xml
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="urn:magento:framework:View/Layout/etc/page_configuration.xsd">
    <body>
        <!-- Above the price, in the product info column -->
        <move element="cbx.product.buying" destination="product.info.main" before="product.info.price"/>
    </body>
</page>
```

Other destinations work the same way:

```xml
<!-- Below Magento's whole add-to-cart form, before "Add to Wish List" -->
<move element="cbx.product.buying" destination="product.info.main" after="product.info"/>

<!-- Under the product's description tabs -->
<move element="cbx.product.buying" destination="content" after="product.info.details"/>
```

For one product only, use Magento's per-product handle as the file name:
`catalog_product_view_sku_<SKU>.xml` or `catalog_product_view_id_<id>.xml`. The test suite's fixture
does that: `Rovexo_CbxCustomizations/view/frontend/layout/catalog_product_view_sku_TEST-PRODUCT.xml`.

To take the block away, use `<referenceBlock name="cbx.product.buying" remove="true"/>`. Then customers who
may only ask for quotes have no button on the product page, so do it only together with a button of your own
(below) or a store that sells everything directly. The cart refuses what a customer may not order either way.

#### 2. Change its markup in your theme

Copy `Rovexo/Cbx/view/frontend/templates/product/view/buying.phtml` to
`app/design/frontend/<Vendor>/<theme>/Rovexo_Cbx/templates/product/view/buying.phtml` and change it. Keep
the `data-` attributes and the two label spans, which the scripts use. Everything the template needs comes
from the block: `getBuyingOptions()` (`mayOrder`, `mayQuote`, `needsLogin`, `blockedMessage`),
`getQuoteButtonClass()`, `CLASS_ALONE` / `CLASS_BESIDE` and `text($key, $default)`.

A button of your own anywhere else on the product page (a sticky bar, a second button at the foot) needs
no CBX template at all: give it `data-cb-add-to-quote`, and it opens the same dialog.

```html
<button type="button" class="action secondary" data-cb-add-to-quote>Request a quote</button>
```

Show it only where `[data-cb-m2-buying]` shows its own; the server refuses a quote that does not apply
anyway.

#### 3. Reorder with CSS only

In the default place the block and Magento's button share one grid in `.box-tocart .actions`. In CBX's
`custom.css` (see [Storefront design](../../customization/com_configbox_storefront_design.md)) or in your
theme's styles:

```css
/* "Add to a quote" before "Add to Cart" */
.box-tocart .actions > .cb-m2-buying {
	order: -1;
}

/* The two side by side instead of stacked */
.box-tocart .actions:has(> .cb-m2-buying) {
	grid-template-columns: repeat(2, max-content);
}
.box-tocart .action.tocart {
	white-space: nowrap;
}
```

CBX sets the grid's columns inside `:where()`, so any rule of yours wins, wherever its stylesheet loads.

#### 4. Move Magento's Add to Cart

That is a Magento theme change, not a CBX one: move `product.info.addtocart.additional` or override
`Magento_Catalog::product/view/addtocart.phtml` in your theme. CBX's block goes with it as long as it is that
block's child. If your `addtocart.phtml` leaves out `<?= $block->getChildHtml('', true) ?>`, print CBX's block
yourself with `<?= $block->getChildHtml('cbx_buying') ?>`, or move it elsewhere with layout XML.

#### 5. The CBX side

What CBX's layer changes, whichever place the block has:

- **The texts**: `COMMERCE2_PARTNER_ADD_TO_QUOTE` ("Add to a quote") and `ADD_TO_QUOTE_BUSY` in the
  customization folder's `overrides.ini` ([Language overrides](../../customization/com_configbox_language_overrides.md)).
  The sentence comes from `ConfigboxBuyingOptions` and its events.
- **Who gets which button**: the customer groups' **Checkout** and **Quotation request**, quote pricing, the
  sales partner's rights, and a customization observer on `onConfigBoxGetOrderBlocker` /
  `onConfigBoxGetQuoteBlocker` ([Events & observers](../../customization/com_configbox_events_and_observers.md)).
  Magento's button, the cart and the checkout follow the same answer.
- **The look**: the classes above and the `--cb-*` tokens in `custom.css`; CBX's rules have low specificity
  and no `!important`.

CBX has no template of its own for this block (no `renderView` part): the markup is a Magento template, so
a theme overrides it the Magento way, as in 2.

#### Which one to choose

| You want | Use |
|---|---|
| The buttons somewhere else on the page | 1, layout XML `<move>` |
| Different markup, an icon, other classes | 2, a theme template |
| A second "Add to a quote" button | 2, any element with `data-cb-add-to-quote` |
| Other order or side by side in the same place | 3, CSS |
| Magento's Add to Cart elsewhere | 4, Magento's own layout and templates |
| Other words, other rules for who sees what | 5, CBX's texts, settings and observers |

### Prices on request (Magento)

Where a customer's quotes have "Manual pricing" (the store's quote pricing mode, or the sales
partner they work for, is on_request), ConfigBox shows no figure: `ConfigboxConfiguratorApiHelper::canSeePricing()`
is the one gate. On Magento a ConfigBox product's figures also come from Magento, so the module follows the
same gate (`Model\PricesOnRequest`):

- the catalog price box on category and product pages shows "Prices on request – you receive them with your
  quote." in its place (`Plugin\Pricing\PricesOnRequestRender`); nothing where the customer group may not
  see prices;
- the product page's price config and the ConfigBox option's price config carry no amounts
  (`Plugin\Catalog\PricesOnRequestJsonConfig`, `Observer\CbPrice`), and `can_show_price` is off, so the
  opengraph price meta is left out;
- m2.js gets no total from `m2configurator/getPricing`, and a line opened from the cart carries no totals;
- the mini cart shows no figure for a ConfigBox line and the note where the subtotal was.

Plain Magento products keep their prices. The full-page cache varies by the gate (HTTP context
`cbx_prices_hidden`), so a guest and a partner's employee never get each other's page. When the STORE's
mode is switched to on_request, clean the full-page cache once (`bin/magento cache:clean full_page`): a
guest's first request carries no vary cookie yet.

Magento's cart page and checkout are not changed: they show the prices as Magento does. Who may order at all is
decided by the customer groups' **Checkout** setting, which the cart and checkout follow.

ConfigBox messages set before a redirect (`KenedoPlatform::sendSystemMessage()`) go through Magento's
message manager: error, warning and notice keep their type; everything else is a success message.

## 7. Reading map — the general docs from a Magento seat

| Doc | On Magento 2 |
|---|---|
| [Admin Guide](../../admin-guide/README.md) | **The admin-facing manual** — its [Magento 2 section](../../admin-guide/magento2/README.md) says which of its systems apply here. Point store admins there first. |
| [Configurator building](../../functional/com_configbox_configurator_building.md) | **Fully applies** — the deep functional reference behind the Admin Guide's product articles. |
| [Rule authoring](../../functional/com_configbox_rule_authoring.md) / [Calculation authoring](../../functional/com_configbox_calculation_authoring.md) | **Fully apply.** |
| [Configuration & settings](../../functional/com_configbox_configuration.md) | Applies to the sections your Settings screen shows; commerce/checkout sections are hidden on Magento (§3). |
| [Commerce setup](../../functional/com_configbox_commerce_setup.md) | **Not used** — currencies, tax, geography, shipping, payment are Magento's (§1). |
| [Operations](../../functional/com_configbox_operations.md) | **Mostly not used** — orders/customers/reviews/notifications are Magento's. The Dashboard and License sections still apply. |
| [Frontend user stories](../../functional/com_configbox_user_stories.md) | The browse/configure epics apply; cart, checkout, orders, account and reviews happen in Magento. |
| [CLI commands](../../technical/com_configbox_cli_commands.md) | **Fully applies**, via `bin/magento`. |

## 8. Gotchas

- **Don't search Stores > Configuration for CBX settings** — there are none; use
  CBX > Settings.
- **Don't expect CBX's order e-mails on Magento.** Orders are mailed by Magento, and a cancelled order by nobody -
  see [Order e-mails on Magento](#order-e-mails-on-magento).
- **Switching CBX off breaks carts that hold a configured product** until it is on again - see §2, Remove.
- **Run `bin/magento setup:upgrade` after every CBX composer update** — skipping it
  leaves CBX's database migrations unapplied (a failed migration blocks further
  updates until `configbox:migrate:unblock`).
- **A staging copy under a different hostname needs its own license whitelisting** —
  domain-bound licensing (§2) otherwise degrades rules/features there.
- **Template/asset customizations** belong in the optional companion module
  `Rovexo_CbxCustomizations`, not in the module or library themselves — see the
  [customization overview](../../customization/com_configbox_customization_overview.md).
