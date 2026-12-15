# CBX on Magento 2 — Platform Guide

> **Audience:** integrators and developers running CBX on Magento 2 · **Scope:** what is different about the Magento 2 edition — installation, the admin area, connecting products, and which jobs Magento handles instead of CBX · **Last reviewed:** 2026-07-21
>
> **Store admins:** the task-oriented manual is the [Admin Guide](../../admin-guide/README.md) —
> start with its [CBX on Magento 2](../../admin-guide/magento2/README.md) section, which
> covers the division of labor and product connection in plain language. This document is the
> technical counterpart.

**TL;DR** — On Magento 2, CBX is the **configurator engine only**; Magento is the shop.
You build products, questions, rules and calculations in CBX (**Configbox >
Administration** in the Magento backend) and attach a CBX product to a Magento catalog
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
| Product catalog, listings, product pages | **Magento** | CBX's own product listings are not used. |
| Cart & checkout | **Magento** | The configured item goes into Magento's cart as a product with a custom option; Magento runs checkout. CBX has no storefront checkout here. |
| Orders & order management | **Magento** | Configured selections, SKUs and prices are embedded in the Magento order line item. CBX's Orders screen is hidden. |
| Customers & accounts | **Magento** | Shoppers are Magento customers/guests. CBX does not manage identities on this platform. |
| Transactional email | **Magento** | CBX sends **no email** on Magento — order confirmations etc. are Magento's. CBX's Notifications screen is hidden. |
| Tax | **Magento** | CBX reads the Magento product's tax class/rate so configurator prices match the store. |
| Currency & price display | **Magento** | Store currency and locale come from Magento's store configuration. |
| Languages | **Magento** (store views) | CBX derives its language list from the locales of your Magento store views; translatable CBX content gets one tab per store-view language. |
| Shipping & payment methods | **Magento** | CBX's shipping/payment screens are hidden. |
| Discounts & promotions | **Magento** (cart rules) | CBX pricing produces the item price; Magento cart price rules apply on top. |

## 2. Installing and updating

CBX ships as two Composer packages: `rovexo/cbx-magento` (the Magento module,
`Rovexo_Cbx`) and `rovexo/cbx-lib` (the platform-independent engine it depends on).

```bash
composer require rovexo/cbx-magento
bin/magento module:enable Rovexo_Cbx
bin/magento setup:upgrade
```

The pieces layer like this — the module plugs CBX into Magento, the engine underneath
is platform-independent, and `setup:upgrade` is what touches the database:

```mermaid
flowchart TD
    CR["composer require rovexo/cbx-magento"] --> MOD["Rovexo_Cbx<br>Magento 2 module"]
    MOD -->|"depends on"| ENG["rovexo/cbx-lib<br>platform-independent engine"]
    SU["bin/magento setup:upgrade"] -->|"recurring setup step<br>applies CBX migrations"| DB[("CBX tables in<br>Magento's database")]
```

- **Database setup and every later schema/data update run inside `setup:upgrade`.**
  The module registers a recurring setup step that applies CBX's own migration
  scripts — there is no separate CBX installer or update button. After a
  `composer update` of the CBX packages, run `bin/magento setup:upgrade` as you
  would for any module.
- **Requirements:** Magento 2.4.4 or later (tested on 2.4.9), **PHP 8.1 – 8.4** (Composer refuses other versions), and the
  PHP extensions gd, json, mbstring, mysqli, openssl, soap, xml and zip. The pricing/rule engine ships
  ionCube-encoded, so the server needs the **ionCube Loader** for its PHP version: loader 13 covers PHP
  8.1 – 8.2, loader 14 PHP 8.1 – 8.3, loader 15 PHP 8.1 – 8.4. Without it the CBX admin says so, and a
  storefront page that needs the engine stops with the loader's message.
- **License:** CBX licenses are **domain-bound**. If the license is missing or expired,
  a notice dialog appears in the Magento backend with a link to enter a new key (license
  management lives in the CBX dashboard). Staging/dev hostnames need to be whitelisted
  for your key — contact Rovexo support with the hostname.
- **CLI:** the full `configbox:*` command suite is registered on `bin/magento` — cache
  clearing, migrations (`configbox:migrate`, `configbox:migrate:unblock`), reading/writing
  settings from scripts (`configbox:config:*`), and task running. See the
  [CLI commands reference](../../technical/com_configbox_cli_commands.md); the commands are
  identical on every platform, only the binary (`bin/magento`) differs.

## 3. The CBX area in the Magento backend

- **Menu:** a top-level **CBX** entry. Its flyout carries CBX's own menu (dashboard, products,
  orders, settings and the rest, filtered by what the user may do), with the product tree as an
  expandable first column. The CBX pages draw no menu of their own on Magento.
- **Permissions:** ACL resources under **Configbox** in *System > Permissions > User Roles*:
  `Rovexo_Cbx::administration` opens the CBX area; inside it, `Rovexo_Cbx::settings` (edit
  settings), `::approvals` (decide approvals), `::price_quotes` (price quotes) and
  `::recommendations` (see all recommendations) grant single capabilities, and
  `::regional_manager_only` makes the role a regional sales manager. Inside the area, CBX trusts
  the Magento backend login.
- **Nothing under Stores > Configuration.** CBX deliberately adds no section to
  Magento's system configuration. All CBX settings live in the CBX area's own
  **Settings** screen (or via `bin/magento configbox:config:*`).
- **Reduced menu compared to Joomla/WordPress:** because Magento owns commerce (§1), the
  CBX admin menu on Magento shows **Dashboard, Products, Calculations, Materials, Product
  Transfer**, the **AI Assistant** group (with Agent activity), the **Automation** group (API
  Tokens, Webhooks), and **Settings, Help**. Product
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

1. Build the product in CBX first (Configbox > Administration > Products) — pages,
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
- There is no CBX order record to manage; do **not** look for orders inside the
  CBX area (the screen does not exist on Magento). Order status, invoices, credit
  memos, shipment and all emails are standard Magento.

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

CBX features that are part of its own checkout on other platforms — quotation/RFQ
flow, saved carts, CBX customer accounts, CBX reviews — are **not available** on
Magento; use Magento equivalents where they exist.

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
  returns its storefront URL. The chat advisor's product finder, the CBX product list and the CBX
  product page all build their configurator links through it. When no mapped product qualifies,
  the link falls back to the ConfigBox route above, which still renders the configurator on a bare
  page. Customizations handing out such links should call the same method rather than
  `KLink::getRoute()` with the `configuratorpage` query.
- **The quote is the cart** (`KenedoPlatform::p()->hostOwnsCart()` is true here). A configuration
  becomes a quote item only through the product page's add-to-cart form, which the module turns
  into a cart option carrying the configuration and which marks the position finished
  (`Model\BuyRequest\ConfigurationApplier`); ConfigBox's own cart task and cart page play no part.
  Anything that adds "for" the visitor — the chat advisor's `add_to_cart` tool — therefore
  validates and then submits that form (`#product_addtocart_form`) from the page instead of
  calling ConfigBox's cart, with `in_cart=1` (`getHostCartSubmitFields()`) so Magento shows the
  cart afterwards whatever `checkout/cart/redirect_to_cart` says; see the chat advisor doc §4.
- **Content Security Policy:** the module ships a CSP whitelist for the external hosts
  CBX may use (`*.shapediver.com` for 3D visualization, `*.fontawesome.com`,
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

Not covered yet: Magento's cart page and checkout still show the prices and let such a customer order
without a quote. On Magento the shop owns those, so which way it should go is an open decision.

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
  Configbox > Administration > Settings.
- **Don't expect CBX to send any email on Magento.** If a mail-dependent CBX
  feature from another platform is mentioned in the docs, it does not fire here.
- **Run `bin/magento setup:upgrade` after every CBX composer update** — skipping it
  leaves CBX's database migrations unapplied (a failed migration blocks further
  updates until `configbox:migrate:unblock`).
- **A staging copy under a different hostname needs its own license whitelisting** —
  domain-bound licensing (§2) otherwise degrades rules/features there.
- **Template/asset customizations** belong in the optional companion module
  `Rovexo_CbxCustomizations`, not in the module or library themselves — see the
  [customization overview](../../customization/com_configbox_customization_overview.md).
