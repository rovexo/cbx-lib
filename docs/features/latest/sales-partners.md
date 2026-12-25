---
sidebar_label: "Sales partners"
sidebar_position: 13
description: "A dealer channel inside the store — account requests and approval, company records with employees, commission and overage, partner pricing, a partner area on the storefront, regional sales managers and sales territories on a world map."
---

# Latest features: sales partners (the dealer channel)

> **Licence:** part of the add-on **Sales partner portal** - not in the base licence. It can be tried free for 4 weeks.

**Dealers, agents and resellers sell your configurable products from inside your own store.** A sales
partner is a company that sells to customers of its own. Its employees sign in to your shop, keep
their customers there, and raise quotes and orders for them — at the prices you set for that company —
while you see every document and the company earns a commission.

← [Back to Latest features](README.md)

## At a glance

**Value:** Your dealers, agents and resellers quote and sell your configurable products themselves —
with the real configurator, at the prices you set for them, while you see every document.

**For:** merchant (manufacturers and brands with a dealer network) · sales partner · the store's
regional sales managers.

**Problem it solves:** Dealers either phone inside sales for every quote or work from price lists that
are out of date the day a rule or price changes. Commission is worked out in spreadsheets, and nobody
sees at a glance who sells where.

**Key benefits:**
- Dealers apply on your storefront; you approve each person for a company.
- Partners configure, quote and (if you allow it) order for their own customers, in a partner area of
  their own — searchable lists, forms that save in place, customer details asked as your customer
  field settings say.
- Partners set their own selling price; commission and overage are calculated and frozen on every
  line.
- Partners keep their company details current by asking: a change request you apply - adjusted if
  need be - or decline with a message, and the partner hears either way.
- Regional sales managers see and manage only their own partners.
- A world map shows who sells where and how much — through partners and direct.
- A public **dealer locator** sends buyers to the partner near them: a map, search by country and postal
  code or the browser's location, each partner's logo and details, and a contact form whose message
  goes to the partner's team. The store's AI assistant and customers' own agents find partners too.

**Proof points:**
- **Commission and overage resolved over five levels** — store, partner, product, product for a
  customer group's partners, product at one partner — and frozen onto quote and order lines.
- **Three ways to bring a partner in**: the storefront application ("Become a partner"), adding an
  existing shop account, or an invitation e-mail with a one-time link.
  → [Invite a person](../../admin-guide/commerce/invite-a-sales-partners-employee-or-a-customer.md)
- **Regional sales manager view**: a linked back-office user sees only their partners, with eight
  switches deciding what they may change; every record is checked by address, not only hidden.
  → [Give a regional sales manager their own view](../../admin-guide/commerce/give-a-regional-sales-manager-their-own-view.md)
- **The territory map** colours the world by partner, shows orders or quotes per country, state or
  territory for any period, with the change against the period before.
- **Webhooks** (`partner.applied`, `partner.decided`) and API entities for companies, managers, rates
  and territories.
- **Company change requests with approval**: the partner proposes field changes or writes what is
  wrong; you get an e-mail, a dashboard card and a **Change requested** marker and filter in the
  companies list; the company form opens filled in with what was asked, so **Save** applies it.
  Also through the partner's AI agent (`cbx_shop_request_company_change`) - pinned by
  `tests/specs/backend/company-change-requests.spec.ts`.
  → [When a partner asks to change its company details](../../admin-guide/commerce/work-with-sales-partners.md#when-a-partner-asks-to-change-its-company-details)
- **The partner area's forms save without a page load and mark refusals at the field**; its lists
  filter with searchable selects; the customer form follows the store's Customer fields settings —
  pinned by `tests/specs/frontend/area-forms-xhr.spec.ts` and `partner-area-lists.spec.ts`.

**What sets it apart:**
- One configurator for the store and its dealers — no separate dealer price list to maintain.
- Approval is per person, not per company: people come and go, the company record stays with you.
- Prices can be held back until staff release them, and a partner may keep its end customer anonymous
  if you allow it.
- A partner's own AI assistant can work its customers and quotes through the same rules.

**Platforms:** Joomla: built and tested · WordPress: ships with Commerce; demo partners and the screens
render, not verified end to end · Magento 2: partial — quotes in CBX, the purchase in Magento's own
checkout; the partner quote page renders.

**Visuals:**
- [The territory map](img/sales-territories-map.webp) — dark version too
- [A partner's company record](img/company-record.webp) — dark version too
- [The account requests queue](img/account-requests.webp) — dark version too
- [Account requests on the dashboard](../../admin-guide/getting-started/img/dashboard-account-requests.webp) — dark version too
- [A regional sales manager's home page](../../admin-guide/commerce/img/regional-manager-home.webp)
- [The sales partner settings](../../admin-guide/commerce/img/sales-partner-settings.webp) — dark version too

![The Sales territories screen: a world map coloured by sales partner, with the figures per territory](img/sales-territories-map.webp)

---

## Who it is for, and the problem it solves

Manufacturers and brands that sell through a **dealer network, sales agents or resellers** — and whose
products are too configurable for a price list in a PDF.

Without it, a dealer either phones your inside sales for every quote, or works from a spreadsheet that
is out of date the day a rule or a price changes. With it, the dealer uses the same configurator your
own customers use, so every quote passes the real rules and the real prices, and it lands in your
back office as a document you can see, release and fulfil.

## What you can do with it

### Take in partners

- **A "Become a partner" page on the storefront.** A visitor fills in their own account (first name,
  last name, e-mail address, password) and what they tell you about their company, and sends it. The
  shop account exists from that moment; until you decide, they use the shop as a regular customer.
- **You choose what the application asks for.** For each piece of company data: asked, required, or
  not asked. The company name is always asked for.
- **You hear about a request three ways:** an e-mail to the addresses you named in the settings, an
  **Account requests** card on the dashboard, and a count next to **Commerce › Account requests** in
  the menu.
- **Decide on one screen.** Each request shows the person, what they said about their company, and —
  when the name sounds like a company you already keep — which one. Then:
  - **Approve** for one of your existing companies,
  - **Create the company and approve**, when it is a new one: the whole company form opens, filled in from the request, or
  - **Decline**, and tell them why if you like. A declined person may apply again.

  ![The Account requests screen: one line per request; a line opens to the details and the decision](img/account-requests.webp)

- **A welcome e-mail** goes to the approved person — automatically on approval if you switch that on,
  or written and sent from the company's record. Subject and text are yours, with placeholders for
  the company, the contact, the partner area's address, the commission and the regional sales manager.

### Keep the company record

A sales partner is one record under **Commerce › Companies**:

- **The company** — name, an optional unique **partner code**, address (country, state or province,
  county chosen from the store's own lists) and contact data.
- **Employees** — who signs in for the company. **Add a user account** searches your shop accounts;
  removing somebody takes them out of the company and leaves their shop account alone. A person
  belongs to one company.
- **Status** — active or suspended, and its **regional sales manager**. Suspending keeps the data
  and closes the partner area for its employees, who read there the message you left them; no
  e-mail is sent.
- **Sales territories** — the countries, states or provinces the partner sells in.
- **Prices and conditions** — the **customer group** (and with it the price level) the company buys
  at, whether its quotes have **automatic pricing** or **manual pricing**, whether it **may
  place orders** or only raise quotes, and whether it must **name its customers** to you or may keep
  them to itself.
- **Commission and overage** — the company's own percentages where they differ from the store's, and
  different ones for single products.
- **Sales partner customers** — the customers the company keeps with you.

A summary card above the form links to the partner's customers, quotes and orders - each list opens
filtered to the company - and shows its earnings so far, the manager and whether the welcome e-mail
went out. Where a setting falls back to the store's, the form says which value applies to this
partner - see [Which setting applies](../../admin-guide/commerce/which-setting-applies.md).

### Keep the company details current: change requests

The company record is yours, so a partner does not edit it - it **asks**:

- On the partner area's **Company** tab the partner changes the fields that are no longer right
  (name, contact, address, VAT ID and the rest of what the application asks), or only writes what
  should change, and sends the request. Its details stay as they are until you decide.
- One request is open at a time: sending another replaces it, and **Withdraw** takes it back. The tab
  shows its status - waiting, applied or declined with your message, each field with what it was and
  what was asked.
- You get an e-mail (the sales partner notification addresses), a **Company details changes** card on
  the dashboard, and a **Change requested** badge and filter in the companies list.
- **Applying is saving.** Opened from the request, the company form is filled in with what was asked
  and a panel above it shows the difference; adjust anything and save, and the request is applied.
  **Decline, change nothing** takes a message instead. The partner gets an e-mail either way.
- A partner's AI agent can read the company details (`cbx_shop_get_company_details`) and send or
  withdraw the same request (`cbx_shop_request_company_change`); the request says it came through
  the agent, and the agent's journal records it.

![A sales partner's company record: the summary card and the Employees list](img/company-record.webp)

### Pay partners two ways: commission and overage

- **Commission** is a percentage of the net value of what the partner sells, at your prices.
- **Overage** is for partners who set their own price to their customer: the partner enters that price
  on the quote, and earns a share of what it sells for above your price. The quote has a customer's
  copy that carries the partner's price.
- Each figure is resolved on its own, from the most specific setting that exists: the store's default,
  the company's own rate, a product's rate, a product's rate for the partners of one customer group,
  or a rate for one product at one company. The result is
  **frozen onto the quote and order lines** when they are raised, so a later change of rates does not
  rewrite history.

### Price quotes automatically or by hand

- **Automatic pricing or manual pricing.** **Pricing of new quotes** in the settings decides for the
  store; a partner's record or its customer group can say otherwise. With manual pricing a quote is
  raised with the status **Price requested** and shows no figures; the people who price quotes (or a
  regional sales manager, if allowed) release the prices, and the person who asked gets the e-mail
  *Your quote … has its prices* in their language. A partner whose quotes have manual pricing cannot
  order straight from the cart; it orders by accepting the released quote.
- **Prices in layers.** Each line keeps its **list price**; staff may set **their own price** next to
  it and a **discount on the quote** in percent; the partner then sets **its price to its customer**
  on top. Each layer keeps who set it and when, and each reader sees only theirs: the partner's
  customer sees the partner's prices, the partner sees the store's.
  → [Set your own prices on quotes](../../admin-guide/commerce/set-your-own-prices-on-quotes.md)
- **Validity.** A quote is valid until a day in the store's time zone; after it, it can no longer be
  accepted and becomes *expired*. While the buyer holds the prices, the store can only lower them. → [Quote validity](../../admin-guide/commerce/quote-validity.md)

### Give partners a place to work: the partner area

A signed-in employee of an approved partner gets a **partner area** on the storefront:

- **Customers** — the partner adds and edits its own customers, with a **customer type** of
  *Company* or *Personal account*. A partner's customer gets no login and no e-mail from the store; the
  details are used on the quotes and orders raised for them. **Which details the form asks for, and
  which are required, is the store's choice** in **Customer fields** (the *Account* column) — e-mail,
  phone, VAT number and the address fields; the name is always required, and where the store does
  not require a street the address as a whole is optional. The same settings decide the customer
  area's address book (company and second line, postal code, state, county). The server checks them
  too, so a form sent around the page's own checks is refused field by field. The list of customers
  can be searched by name, e-mail or phone and filtered by customer type, by open quotes or open
  orders (or none yet) and by country; each customer's quote and order counts lead to that
  customer's quotes and orders.
- **Quotes** and **Orders** — everything the company raised, visible to all of its employees, with a
  search by number, reference or customer, and filters by customer and status.
- **Every filter is a searchable list** — type a few letters to find a customer among hundreds; it
  works with the keyboard and on a phone, where the filters stack.
- **Made for phones and tablets too.** On a phone the quotes, orders, customers and approvals lists
  become one card per document with each figure labelled, and View, PDF and Edit become buttons a
  thumb can hit; wider tables scroll inside their card, with a shadow at the edge that has more. On a
  touch screen every button of the areas is at least 44 px high.
- **Every form saves without a page load.** Adding a customer, changing an address, a colleague or
  an application is sent in the background: the button shows it is busy, a field the store requires
  is checked as the partner leaves it, what the server refuses is marked under the field it concerns
  with a line above the form counting the problems, and the changed list is put in place with a short
  notice. A post that does not come from the page (no form token) is refused. Without JavaScript the
  forms post as before.
- **"Add a customer"** and a customer's **Edit** open the customer form in a window over the list,
  without loading the page again; the focus is on its first field, a refused field is marked in the
  window, **Escape** closes it. Without JavaScript they lead to the form on the page.
- **What it earns** — commission and overage per document and in total.
- **The company** — its data, its conditions and who signs in for it.

To quote, the employee configures a product as any customer would and chooses **Add to a quote**
right in the configurator: the configuration goes into one of the company's open quotes as a
further line, or into a new quote started on the spot - for one of the partner's customers, or for
a new customer named there and then. The way through the cart still works for a partner that may
place orders; a partner that may not gets the quote button only. Quote documents name the partner.

**The quote page** is where a partner finishes a quote: it enters **Your unit price** per line (what
its customer pays — not below the list price, nor below what the partner pays the store; no cap above it), the customer's order
reference and cost centre, and sees its commission and overage per line update as it types. Each field
saves itself ("Saving…", "Saved"), accepting and approving happen without a page reload, and the
quote's PDF and the customer's copy with the partner's prices sit side by side. A partner's AI
assistant can do the same through the [buying tools](agentic-procurement.md).
→ [The partner quote page, technically](../../technical/com_configbox_partner_area_and_quote_from_configurator.md#the-quote-page-saves-without-page-loads)

The store can put a **Configure a product** button on the area that leads to a product list of its
choice. Every page of the area - each tab, quote, order and document - has a readable address below
the area's menu entry, in each language of the shop, and documents open as PDF in a new tab.

### Organise the field: regional sales managers and territories

- **Regional sales managers** are your own staff who look after partners. Each partner has one; the
  companies list warns when an active partner has none. A manager's record lists their partners.
- **A manager's own view** (Joomla). Link a manager's record to the user they sign in with and the
  back office narrows itself for them: a home page **My sales partners**, and lists, records and the
  map showing only their partners with those partners' customers, quotes, orders and account
  requests - no settings, no catalog, nobody else's partners. A record that is not theirs is refused
  by address as well, not just hidden. **My sales partners** carries the dashboard's Commerce panel,
  narrowed to their partners.
- **Sales territories** (a switch in the settings) assign a partner whole countries, or single states
  and provinces. Two partners may share a territory — the store warns, it does not refuse, because a
  shared territory can be intended.
- **The map.** **Commerce › Sales territories** draws the world coloured by partner and puts figures on
  it: orders or quotes, **Through partners** or **Own sales**, per country, state or partner territory,
  for a period you choose (shortcuts from one day to all time, or a custom range) with the change
  against the period before, and a **Trend** view. A territory can be assigned from the map, and a
  company opened from it, without leaving the screen.

### Send buyers to the partner near them: the dealer locator

A public page, **Find a dealer**, lists your approved sales partners on a map - a world map the store
draws itself (no third party involved) or Google Maps with your API key. Visitors search by country and
postal code or let their browser say where they are; the nearest partners come first with their
distance, and partners that sell in that country without sitting there are marked. Each partner's
details show its logo (uploaded on the company record and resized for the page), address, route
planner, phone and website, and a **Send a message** dialog whose message is e-mailed to every
non-suspended employee of the partner - the visitor's address is never shown to anybody else, and
the partner answers them directly.

- **On or off in Settings**, off by default. Off, every address of the page answers "not found" and its
  menu entries are unpublished; on, a **Find a dealer** entry appears in every language's main menu.
- **Per partner:** *Show on the dealer locator*, the logo, and coordinates set by hand where the
  address lookup (OpenStreetMap, Google or none, made by your server and cached) would miss.
- **Measurable:** stable element ids, `data-cb-track` attributes, DOM events and Google Tag Manager
  `dataLayer` entries for search, open, contact and sent - with nothing the visitor typed in them.
- **AI:** the store's assistant answers "is there a dealer near Linz?" and, once the visitor confirms,
  passes their message on (`find_dealers`, `get_dealer`, `contact_dealer`); customers' own agents get
  the same through the [storefront MCP server](mcp-server.md). The partner's e-mail says when a
  message came that way.
- **Anti-spam:** rate limits on search and contact, a hidden trap field, the form token.

### See whose customer is whose

**Commerce › All customers** lists every customer of the store with a **Customer of** column and filter:
direct customers, customers of sales partners, or the customers of one partner.

## How it works, at a glance

1. Set **This store works with sales partners** to **Yes** in **Settings**, section **Sales partners**, and
   set the store-wide commission and overage; name who is told about requests in **Settings**, section
   **Approvals**.
2. A person applies on the storefront; their request waits under **Account requests**.
3. You approve the person **for a company** — the request is the person's, the company record is yours.
   What the applicant typed about their company is information for you; what counts is the record you keep.
4. The company's customer group decides its prices; its record decides quoting, ordering and earnings.
5. Employees work in the partner area; their documents appear in your **Quotes** and **Orders** with the
   partner, the commission and the overage on them.

## What makes it different

- **The partner uses the real configurator.** Every quote passes the same rules and calculations as a
  direct order — there is no separate dealer price list to maintain.
- **Approval is per person, not per company.** People come and go; the company record, its conditions
  and its customers stay with you.
- **Prices can be held back.** A partner whose quotes have manual pricing sees its request without
  figures until somebody in your back office releases the prices.
- **The store never has to know the end customer.** Where you allow it, a partner raises a document
  without naming who it is for; it is billed to the partner and marked as such.
- **It reaches other systems.** Decisions fire [webhooks](webhooks.md) (`partner.applied`,
  `partner.decided`); companies, regional sales managers, a partner's product rates and territories are
  entities of the [HTTP API](http-api.md); and an approved partner's own AI assistant can work its
  customers and quotes through the [buying tools](agentic-procurement.md).

## Requirements, limits and platform availability

- **Part of Commerce**, the store's module for quotes, orders, companies and customers. Commerce is
  switched on per store and is off by default; sales partners have their own switch inside it and can
  be switched off again — the storefront pages, the menu entries and the agent tools then go away,
  and the companies list stays.
- **Platforms.** Built and tested on **Joomla**. The feature is in the shared CBX application, but it
  has **not been verified on WordPress**, and on **Magento 2** the cart, checkout and orders belong to
  Magento, so CBX's own shop screens are not shown there.
- **The dealer locator** is verified on Joomla; its menu entries are switched with it on Joomla only
  (on WordPress remove the entry by hand when you switch it off). Google Maps needs your own API key;
  without one, or when Google refuses it, the page uses the built-in map.
- **Storefront pages need a menu entry** each to get a clean address (for example
  `/become-a-partner` and `/partner-area`).
- **Commission is bookkeeping.** CBX calculates and records what a partner earns; it does not pay out,
  issue statements or credit notes.
- **The applicant gets an e-mail when they apply** — that the request has arrived — and one when you
  decline, carrying your message to them. The welcome e-mail goes out on approval, if you switch
  that on, or when you send it from the company's card. The store is told only if recipients
  are named under **Settings › Approvals › Who decides**.
- **Territories describe, they do not route.** A territory does not send quotes or leads to a partner.
- **Regional sales managers get no notifications.** A manager's record can be linked to a back-office
  user, who then gets their own narrowed view (see above); what that user may change is set by eight
  "Regional sales managers may" switches in the settings.
- **Partners do not add colleagues themselves** — the store adds a colleague's shop account to the
  company, or sends them an [invitation](../../admin-guide/commerce/invite-a-sales-partners-employee-or-a-customer.md)
  that creates the account already in the company.
- **Languages.** The storefront pages of this feature (application, partner area, quotes) have every
  text translated into German, French, Canadian French, Norwegian, Swedish, Danish, Finnish, Dutch, Spanish, European and Brazilian Portuguese, Italian, Polish, Czech, Slovak, Hungarian, Romanian, Russian and Turkish. The back-office
  screens' templates are translated too; their form and list labels have not been checked language
  by language — check before promising a back office in a language other than English or German.
- **The storefront has no dark mode**; the back-office screens follow the admin's light or dark scheme.

## Where to read more

- [Admin Guide: work with sales partners](../../admin-guide/commerce/work-with-sales-partners.md) — the
  whole round, step by step
- [Admin Guide: give a regional sales manager their own view](../../admin-guide/commerce/give-a-regional-sales-manager-their-own-view.md)
- [Admin Guide: set up customer groups](../../admin-guide/commerce/set-up-customer-groups.md) — the
  prices and permissions a company gets
- [Admin Guide: fill a demo store](../../admin-guide/getting-started/fill-a-demo-store.md) — the
  Fjordholm sample store, with partners in several regions and currencies, their regional managers,
  territories, customers, and quotes and orders in every state, to try the channel before you set it up
- [Admin Guide: set up the dealer locator](../../admin-guide/commerce/set-up-the-dealer-locator.md) —
  switching it on, the map, the place lookup, partner logos and pins, the tracking hooks
- [Webhooks: the events and their payloads](../../technical/com_configbox_webhooks.md)
- [API tokens and scopes](../../technical/com_configbox_api_tokens_and_scopes.md) — the `customers`
  area holds companies, territories and regional sales managers
- [Companies and B2B accounts](b2b-companies.md) — the same company record for customers that buy for
  themselves

---

*Next: [companies and B2B accounts](b2b-companies.md) · [agentic procurement](agentic-procurement.md) ·
[back to Latest features](README.md)*
