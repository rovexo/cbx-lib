# Functional Reference — Admin Configuration & Settings

A **functional** description of every configuration option a shop admin can set in CBX — what
each option is *for* and what it *affects* in the running application. This is usage-centric (a
behavior specification to guide the refactor), not an implementation description; for how settings
are stored/rendered, see the technical docs.

This is the first of the planned "all admin forms, described functionally" set. It covers the
dedicated **Settings** area:
1. **Configuration** — the global settings screen (one big multi-section form).
2. **Shop Data** — the company identity used on invoices, quotes, emails and legal pages.
3. **Customer Fields** — which address/customer fields appear (and are required) in each flow.

> Settings that live on *other* entities (customer groups' B2B/B2C & discounts, currencies, tax
> classes, payment/shipping methods, geography, notifications, products/pages/questions/options) are
> noted where they interact with these screens but are documented as their own forms in later
> functional docs.

The three screens and what each one drives:

```mermaid
flowchart LR
    S["Settings area"] --> C["Configuration: global shop-wide options"]
    S --> SD["Shop Data: company identity"]
    S --> CF["Customer Fields: show/require matrix"]
    C --> CE["Checkout, configurator, invoicing, reviews, analytics, maintenance behavior"]
    SD --> SE["Invoices, quotes, emails, legal pages"]
    CF --> FE["Which fields appear and block submission in each flow"]
```

---

## 1. Configuration (the "Settings" screen)

A single screen of grouped sections. Most options are global toggles that change shop-wide behavior.

> Verified against the live backend (3.4.1): the screen is the **"Settings"** menu item (heading
> "Settings"). The embedded managers (Currencies, Tax Classes, Salutations, Customer Groups) render as
> **inline tables** right inside it. **WordPress URLs is correctly absent on Joomla** (platform-specific).
> The final "Debugging" section is labelled **"Analysis and Debugging"** in the UI. (Shop Data is the
> separate **"Store Information"** menu item; see §2.)
>
> The screen also holds three folded groups with lists that used to be menu entries of
> their own: **Payment Methods**, **Shipping** (Shippers, Shipping Zones, Shipping Methods) and
> **Countries and regions** (Countries, States, Counties, Cities; the group was called *Geography*
> before 2026-12-13). Their entries open in a dialog. The forms are described in
> [commerce setup](com_configbox_commerce_setup.md). Not on Magento 2.
>
> Since 2026-12-13 the groups sit in eight titled sections (the developer view, with group keys and
> positions, is [the Settings screen](../technical/com_configbox_settings_screen.md)):
> **Store basics** (WordPress URLs, Languages, Time zones, Currencies, Taxes and Salutations,
> Countries and regions) · **Configurator and catalog** (Configurator with the nested **Selection
> overview on configurator pages**, Custom Fields, Reviews, Materials lists) · **Quotes and prices**
> (Quotes, only while Commerce is on; Quote and order pages) · **Checkout and payments** (Checkout,
> Payment Methods, Shipping, Invoicing, Classic checkout) · **Customers and sales partners** (Direct
> customers, Sales partners, Customer Groups, Invitations, Approvals, Customer sign-in, Sign-in
> security) · **AI assistants** (the three AI assistant groups) · **Connections and tracking**
> (Connectors, Structured Data and Google Analytics, IP Geolocation tracking) · **Licence and
> maintenance** (Licence key, Maintenance, Analysis and Debugging). A group whose feature is off is
> hidden.

### 1.1 WordPress URLs *(WordPress integration only)*
- **URL Segment for Cart Page** / **URL Segment for Account Page** — the URL slugs used for the cart
  and customer-account pages when CBX runs inside WordPress. Affects the public URLs of those
  pages. (Irrelevant on Joomla, where menu items/routing supply the URLs.)

### 1.2 Languages
- **Default language** — stands first in every form, and only its texts are required. The shop shows it where a
  translation is missing; e-mails use it when the customer's language is not known.
- **Active Languages** — the set of languages the shop offers. Affects which language tabs appear on
  translatable fields and which front-end languages customers can use; all translatable content
  (product names, questions, etc.) is maintained per active language.
- **Embedded managers** (shown inline on the screen for convenience): **Currencies**, **Tax Classes**
  and **Salutations** in the group **Currencies, Taxes and Salutations**, and **Customer Groups** in
  a folded group of its own right below it — quick access to those entity lists from within
  Configuration (each is its own form; see their functional sections).

### 1.3 Configurator
Controls the configurator page behavior and back-office display aids.
- **Configurator for signed-in customers only** (`configurator_requires_login`) — a guest gets a
  sign-in note instead of the configurator.
- **Show page tabs** (`page_nav_show_tabs`) — show the per-page tab navigation in the configurator.
- **Show prev/next buttons** (`page_nav_show_buttons`) — show **Back** and **Next** under the questions,
  on every platform. A product can decide for itself (**Display in configurator**).
- **Block continuing if selections are missing** — prevent moving to the next page / adding to cart
  while required answers are missing. Affects whether required-field gating is enforced during
  navigation.
- **Cart button on last page only** — show the add-to-cart button only on the final configurator
  page. Affects where customers can complete the configuration.
- **Display conversion table** — show a currency conversion table (the exchange rates of the
  other currencies) under the currency switcher. Affects the currency block.
- **Default Product Image** — fallback image used when a product has none (shipped: a neutral box, `assets/images/default_prod_image.png`, copied to the data store at installation; an update never replaces a store's own picture). Affects listings/detail
  pages for image-less products.
- **Show internal question names in backend** / **Show internal answer names in backend** — display
  the admin-only internal names (instead of customer-facing titles) when building configurators.
  Affects back-office readability only.
- **Weight Unit** — the unit label (e.g. kg/lb) shown for weights. Affects weight display and
  shipping weight presentation.

### 1.4 Selection overview on configurator pages (the "price module")
A group nested inside **Configurator**. Controls the live **price/selection breakdown** shown beside the configurator. Two parallel sets of
toggles exist — one for **Regular** pricing and one for **Recurring** (subscription) pricing — plus
shared options.

Shared:
- **Overview to show first** — whether Regular or Recurring totals lead. Affects ordering for
  products that have both.
- **Show delivery options** / **Show payment options** — include estimated delivery/payment lines in
  the overview. Affects what cost lines appear before checkout.
- **Show net in B2C mode** — show net (ex-tax) prices even for consumer (B2C) customers. Affects
  whether B2C buyers see net alongside gross.

Per pricing type (**Regular** and **Recurring**), the same set of switches:
- **Show overview** — master switch for that overview.
- **Show Prices** — show prices at all (vs. just selections). Not only in the overview: switched off, the
  store names no price of the product anywhere - answers, price bar, product list and product page, cart,
  the pages' own data, the API and the assistants - and a cart with such a product shows no total.
- **Show Configurator Pages** — group the overview by configurator page.
- **Show questions** — list individual questions.
- **Show question prices** — show the price contribution of each question. Switched off, the answers in the
  configurator and the selections in the cart name no price either; the total stays. Prices per question
  need **Show Prices**, too.
- **Expand Configurator Pages** — how page groups are expanded: **All**, **No Page**, or **Active page
  only**. Affects the default expand/collapse state.
- **Show taxes** — show tax lines in the overview.

The recurring pair does the same for recurring prices alone. Each product can decide otherwise on its own
form. A price that is switched off is left out of what the store sends, not only of what it shows.

Together these let an admin tune how detailed the live cost breakdown is for regular vs. recurring
pricing.

### 1.4a Storefront pages
- **Colour scheme of the storefront** — *Same as the website* (default: an explicit light or dark mode of
  the website, light without one), *Light*, *Dark* (both win over the website) or *Same as the visitor's
  device*. Affects every page in the storefront design: configurator, product list, product page, cart,
  checkout, order page and their dialogs.
- **Products per page in product lists** — how many cards a product list shows at first and adds with each
  "Show more" (default 12, 4 to 96). Not on Magento.

### 1.5 Quotes *(only while Commerce is switched on)*
The store-wide rules for Commerce's quotes. Kept in the Commerce settings store
(`ConfigboxCommerce2Settings`), not in the settings table - the form only edits them.
- **Pricing of new quotes** — **Automatic pricing** (the customer sees the calculated
  prices at once) or **Manual pricing** (the quote arrives as a price request, without prices for the
  customer, until staff set and release them on the quote). Customers who may not see prices always get quotes the second
  way; a sales partner company can be set differently on its own record. With **Manual
  pricing** the storefront shows those customers no prices at all - lists, product pages,
  configurator, cart - and says "Prices on request" instead; they order through a quote only.
  Guests belong to no sales partner, so the store's choice applies to them. See the admin guide, *Quotations and saved carts*.
- **A quote is valid for** — the number of days (1 to 3650) a newly issued quote can be accepted.
  Affects the validity date printed on the quote; existing quotes keep theirs.

### 1.6 Sales partners *(only while Commerce is switched on)*
How the store works with sales partners - companies that raise quotes and orders for customers of
their own. Kept in the Commerce settings store as well.
- **Turn on sales partners** — the master switch. Off: nobody can apply, the sales
  partner screens, the map and the assistant's partner tools are withheld, and the group shows
  nothing but this switch. What is stored about partners, and the settings below, are kept.
- **Commission** / **Share of the overage** — the store-wide percentages a partner earns: on the
  net value of what it sells at the store's prices, and on what it sells for above them. A product,
  a partner, or a partner's rate for one product overrides them - the most specific one applies.
- **Partners need to name their customers** — whether a partner's quote or order has to say who it
  is for. Each partner company can be set differently on its record.
- **Enable sales partner territories** — whether partners are assigned countries or single states.
  Affects the company record (territories block) and the **Sales territories** map.
- *(Since 3.8.150 the former **Who is notified about a new request** is gone: who is told about a
  new sales partner request is set in the section **Approvals**, **Who is told about new
  approvals**.)*
- **Send the welcome e-mail when a company is approved** — automatic, or sent by hand from the
  company record.
- **Welcome e-mail** — subject and text per active language, with placeholders such as
  `{company}` and `{portal_url}`. Left empty, the built-in text is sent.
- **What the application asks for** — per piece of company data: **Required**, **Optional** or
  **Not asked**. The company name is always required.

### 1.7 Checkout
Controls the checkout experience and defaults.
- **Continue-shopping listing** (`continue_listing_id`) — the product listing a customer is sent to
  when they choose to keep shopping. Affects post-add-to-cart navigation.
- **Default Customer Group** — the group assigned to new/guest customers. Affects pricing, tax mode
  (B2B/B2C), permitted features and discounts for anyone not otherwise grouped.
- **Default Country** — the country assumed before a customer enters an address. Affects initial tax
  calculation, and delivery/payment option availability.
- **Disable Shipping** — turns off the entire delivery/shipping step and shipping costs. Use for
  digital/service products. Affects whether delivery methods and address-shipping fields appear.

The two checkout defaults and what they steer before a customer identifies themselves:

```mermaid
flowchart LR
    NG["New or guest customer"] --> DG["Default Customer Group"]
    DG --> GE["Pricing, tax mode, permitted features, discounts"]
    NA["No address entered yet"] --> DC["Default Country"]
    DC --> CE["Initial tax calculation, delivery and payment availability"]
```

### 1.8 Classic checkout
The options of the classic checkout - the one a store uses while Commerce is switched off. With
Commerce on, its quotes and orders take the place of that flow and these have no effect. While Commerce is
being evaluated both can be used; once it is **live** the classic checkout no longer starts, also not
by its address. An order placed before can still be paid.
- **Show SKU in checkout record** — includes option SKUs in the order's line items. Affects what the
  customer/admin sees in the order/cart record.
- **Preselect newsletter opt-in** — whether the newsletter checkbox is checked by default at
  registration/checkout. Affects the default opt-in state.
- **Show delivery address fields by default** — whether the separate delivery (shipping) address is
  expanded by default vs. "same as billing". Affects the address form's initial state.
- **Show recurring customer login** — whether returning customers are shown a login prompt in the
  cart. Affects the cart UI for logged-out users.
- **Explicit agreement to terms** — require an explicit "I accept the Terms" checkbox before ordering.
  Affects whether the T&C acceptance gate appears and is enforced.
- **Explicit agreement to refund policy** — same, for the refund policy.

### 1.9 Invoicing
- **Enable Invoicing** — master switch for PDF invoice generation. Affects whether invoices exist at
  all.
- **Send invoice via email** — automatically email the invoice to the customer. Affects post-payment
  email behavior.
- **Invoice Generation** — *when* an invoice is created: **Automatic** (on order), **Automatic after
  Clearance** (once payment confirmed), or **After Manual Upload** (admin uploads it). Affects the
  trigger point and whether invoices are system- or human-generated.
- **Invoice Number Prefix** / **Invoice Number Start** — the prefix and starting number for the
  invoice numbering series. Affects the human-readable invoice numbers.

The three generation modes differ only in *when* and *by whom* the invoice comes into being:

```mermaid
flowchart TD
    O["Order placed"] --> M{"Invoice Generation mode"}
    M -- "Automatic" --> A["Invoice created on order"]
    M -- "Automatic after Clearance" --> B["Invoice created once payment is confirmed"]
    M -- "After Manual Upload" --> C["Admin uploads the invoice PDF"]
    A --> E["Optionally emailed to the customer"]
    B --> E
    C --> E
```

### 1.10 Reviews
- **Reviews for Products** — enable customer product reviews/ratings. Affects whether the review
  form/stars appear on product pages and listings.
- **Review notification email address** — where new-review notifications are sent (for moderation).
  Affects who is alerted when a review is submitted.

### 1.11 Custom Fields (labels)
CBX provides extra free-form "custom" fields on several entities; here the admin sets their
**display labels** so they're meaningful. Setting a label is what makes the corresponding custom
field usable/identifiable across the app:
- **Product custom fields 1–6** — labels for product-level custom fields.
- **Question custom fields 1–4** plus **two translatable** question custom fields (5–6) — labels for
  question-level custom fields.
- **Answer (assignment) custom fields 1–4** — labels for per-assignment custom fields.
- **Global answer (option) custom fields 1–6** — labels for option-level custom fields.

Effect: these labels appear wherever the custom field is shown/edited, and the fields can be
referenced in rules, calculations and templates. (This is the app's lightweight "add your own
attributes" mechanism.)

### 1.12 Connectors
- **Connectors** — register custom integration/observer code modules (uploaded extension hooks) and
  their run order. Affects which custom server-side behaviors run (the main no-core-edit extensibility
  point for integrators).

### 1.13 IP Geolocation tracking
- **Enable geolocation** — detect the customer's country by IP. Affects the pre-fill of country and
  initial tax/availability before an address is entered.
- **Geolocation service** — MaxMind's database file on the server, MaxMind's web service, IPinfo, IP2Location.io,
  Cloudflare's headers, or one of the store's own. Only the chosen service's settings show; those of the others are kept.
- **Database file** — which MaxMind file is installed and how old it is (a warning after 30 days); upload a `.mmdb` or
  `.tar.gz`, or have the store download it. A wrong file is refused and the installed one stays.
- **MaxMind account ID** / **MaxMind licence key** — for MaxMind's web service and the download.
- **Try it** — one lookup with the settings as they are typed, and the reason when it fails.
- A failing web service holds nobody up: it is not asked again for five minutes, and visitors choose their country themselves.
  Guide: [Locate visitors by IP address](../admin-guide/settings/locate-visitors-by-ip-address.md).

### 1.14 Structured Data
- **Use structured data** — emit SEO structured data (e.g. Product/Review schema). Affects rich
  results / SEO markup on product pages.
- **Use structured data in…** — which page types get structured data. Affects scope of the markup.

### 1.14a Conversion tracking (`tracking_start`)
Stored in `#__cbx_config_tracking` (old name `#__configbox_config_tracking`). Everything below shows once **Track conversions** is on.
- **Track conversions** (`tracking_enabled`) — the storefront puts each step of a visitor into the page's `dataLayer`.
- **Tag Manager container ID**, **Load Tag Manager on the store's pages**, **Start with consent denied** — the last
  one shows only when CBX loads the container; a default set after Tag Manager started would come too late.
- **GA4 Measurement ID** (`tracking_measurement_id`) — `G-...`.
- **Who reports to Google Analytics** (`tracking_ga4_sender`) — the browser or the store's server, never both.
- **Send to**, **Measurement Protocol API secret** (encrypted), **Google servers**, **Address of your container** —
  for the server.
- **Count orders without online payment** (`tracking_offline_purchase`) — when placed, or when marked paid.
- **Keep a record of the events**, **Keep events for** — the own table and its retention in days; 0 keeps them.

### 1.15 Maintenance
Housekeeping intervals for automatic cleanup.
- **Temporary user lifetime** (`usertime`) — how long abandoned guest/temporary customer records are
  kept before deletion. Affects cleanup of incomplete sessions.
- **Unordered cart lifetime** (`unorderedtime`) — how long un-ordered carts/positions are kept.
- **Cleanup interval** (`intervals`) — how often the cleanup routine runs.
- **Label expiry** (`labelexpiry`) — expiry handling for generated labels/temporary artifacts.

Effect: controls automatic pruning of stale data so the database doesn't accumulate abandoned
sessions.

### 1.16 Licence key
- **Licence key** (`product_key`) — the CBX product/licence key. Affects license validity
  status (drives a dashboard warning when missing/expired; not a functional kill-switch).
- **License Manager Satellites** — the license-server endpoints used to validate the key. Affects
  where license checks are sent.

### 1.17 Debugging / Performance
Developer/operations switches:
- **Selection-call profiling** (`enable_performance_tracking`) — log performance of configurator
  selection calls. Affects diagnostic logging.
- **Use minified JS** / **Use minified CSS** — serve minified vs. source assets. Affects asset
  delivery (turn off for debugging front-end code).
- **Use assets cache buster** — append cache-busting tokens to asset URLs. Affects browser caching of
  JS/CSS after updates.
- **RequireJS loading method** — load the JS loader **Immediately** or **on window onload**. Affects
  front-end script load timing/compatibility.

---

## 2. Shop Data (Settings → Shop Data)

The company's identity record. It supplies placeholders used on **invoices, quotations, emails and
legal pages**, and the contact details shown to customers.

- **Identity:** Shop Name, Shop Website, Logo (used on invoices/PDFs).
- **Address:** Address 1, Address 2, ZIP Code, City, Country, State.
- **Contact:** Phone (Sales), Phone (Support), Email (Sales), Email (Support), Fax.
- **Banking** (used on invoices / for bank-transfer payment): Bank Name, Bank Account Holder, Bank
  Account Number, Bank Code, BIC, IBAN.
- **Legal/registration:** VAT IN, tax registration number outside the EU (GST/HST ...: printed on invoices beside that tax), Company register, Managing director, Legal Venue.
- **Shop Description** (translatable) — descriptive text usable in templates/communications.

Effect: changing any field updates what appears on generated documents (invoices/quotes), transactional
emails, and customer-facing contact/legal information. (The Terms & Conditions and Refund Policy texts
referenced at checkout are also maintained as part of the shop's legal content.)

---

## 3. Customer Fields (Settings → Customer/User Fields)

A **matrix** that decides, for every customer/address field, whether it is **shown** and whether it is
**required** — separately in each of four flows:

- **Checkout** — the standard buying flow.
- **Quotation** — the request-a-quote flow.
- **Save Order** — the save-cart-for-later flow.
- **Profile** — the account profile-editing screen.

For each field there are therefore up to eight switches (show + require × the four contexts). Fields
covered include the typical billing/delivery set: company, salutation, first/last name, address lines,
ZIP, the country→state→county→city chain, VAT IN, phone, language, newsletter, etc.

```mermaid
flowchart TD
    F["One customer/address field, e.g. VAT IN"] --> A["Checkout: show? required?"]
    F --> B["Quotation: show? required?"]
    F --> C["Save Order: show? required?"]
    F --> D["Profile: show? required?"]
```

Effect: this is how an admin tailors data collection per flow — e.g. require VAT IN only at checkout
for B2B, hide phone in quotations, make company optional in the profile. It directly drives which
fields render and which block submission when empty, in each respective form.

---

## 4. Notes for the refactor (functional observations)

- **B2B vs B2C is per customer group, not global.** Tax mode (net/gross), feature permissions
  (see-prices, checkout, save, request/download/email quote) and volume discounts live on the
  *Customer Group* form, while Configuration only sets the *default* group and a few B2C display
  nuances (e.g. "show net in B2C"). A refactor should keep group-scoped commerce policy distinct from
  global display settings.
- **The "Selection overview" section is a large matrix of display toggles** (regular × recurring × 8
  switches). Functionally it's "how detailed is the live price breakdown" — a candidate for a single,
  cleaner presentation-config object rather than ~20 booleans.
- **Custom-field labels are the app's flexible-attributes mechanism.** Six product, six question, four
  answer-assignment and six option custom fields exist; giving them labels activates them across
  rules, calculations and templates. A refactor might replace these fixed slots with proper typed
  custom attributes.
- **Several toggles are platform-specific** (WordPress URLs) or operational (Maintenance intervals,
  Debugging) rather than merchandising — worth separating "store policy" from "platform/ops" settings.
- **Many settings gate whole features** (Disable Shipping, Enable Invoicing, Reviews, Geolocation,
  GA). These are the feature flags a refactored architecture would likely model explicitly as
  capabilities/modules.
