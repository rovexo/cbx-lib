---
sidebar_label: "Latest features"
sidebar_position: 1
description: "What's new in CBX since the 4.0 line opened — the storefront, the admin and its native look, the HTTP API, the CLI, the MCP server, the AI assistants, payments and commerce, shipping, sales partners, B2B companies, agentic procurement, prices and tax display, legal, tax and data protection (GDPR), accounts and sign-in, documents and branding, site search, catalog operations, AI translations of the catalogue, the extension layer and nineteen more interface languages. Up to and including CBX 4.2."
---

# Latest features

**What has landed in CBX since the 4.0 line opened** — the work of July to December 2026, across every
surface the product has: the storefront and the configurator, the admin, the HTTP API, the CLI, the
MCP server, the AI assistants, payments and commerce, shipping, the dealer channel, B2B accounts, buying
by software, site search, catalog operations, translations and the extension layer.

**New in 4.2:** [AI translations of the catalogue](translations.md) ·
[shipping with carriers' prices, Dispatch and parcel tracking](shipping.md) ·
[a new foundation for developers](platform-and-extensibility.md#the-new-foundation-in-42)

Each article stands alone: what the feature is, who it is for, what you can do with it, how it works,
and — stated as plainly as the capabilities — what it needs, where it stops and on which host
platform it runs.

This is part of the [Features track](../README.md), and it keeps that track's one hard rule: **every
claim below links to the documentation that describes it in full.** A claim with no link is a bug in
this page.

> **Looking for the upgrade story instead?** "What's new" in the sense of *CBX 2/3 → CBX 4* — the
> answer-model collapse, the renames, what breaks and what it costs — is a different question with
> its own set of pages: [for decision makers](../../migration-to-cb4/whats-new-for-decision-makers.md) ·
> [for operators](../../migration-to-cb4/whats-new-for-operators.md) ·
> [for developers](../../migration-to-cb4/whats-new-for-devs.md). **This** page is what has been
> built *since* that line opened.

---

## The twenty-five areas

| Area | What changed |
|---|---|
| **[Configurator & storefront](configurator-and-storefront.md)** | An AI advisor beside the configurator, a reactive client store, an honest checkout, readiness signals a test can wait on |
| **[The admin](admin-experience.md)** | A back office that looks like the host's own (Joomla done; Magento in progress; WordPress in draft), light and dark, the menu in the host's sidebar, a setup assistant that asks what the store will use, Settings in eight sections, folded list filters, rules as icons, grouped forms, reworked rule and formula editors, a dashboard with a setup checklist and a Commerce panel, times in the reader's zone, on-screen help |
| **[The HTTP API](http-api.md)** | A token-authenticated REST surface over the whole catalog, described by OpenAPI 3.1, plus a runtime API that configures a product without a browser |
| **[The CLI](cli.md)** | The `configbox:*` suite on all three hosts, deploy gates that exit non-zero, and a `custom` namespace for site-specific commands |
| **[The MCP server](mcp-server.md)** | Typed tools that let an AI assistant read, author and operate a store — over stdio or over HTTP with a scoped token |
| **[AI in the back office](ai-back-office.md)** | Run the store by asking: an AI Backend Assistant on every back-office screen that builds products, rules and prices and runs the store while you watch, [products built on the shop's own page and released with a click](ai-back-office.md#build-a-product-in-the-shop-on-the-real-page), the same abilities for your own AI tool, and the documentation as an MCP server that answers any question |
| **[The agentic storefront](agentic-storefront.md)** | Your customers' own AI assistants can browse, configure and fill a cart — headless over MCP, with per-customer pricing and OAuth 2.1 consent |
| **[The AI assistant](ai-assistant.md)** | Two assistants on one configuration: the configurator chat advisor, which helps through the checkout and the quote request too, and a product finder that works the whole catalog and hands the visitor over. Both act through the same API the page uses, journal what they do up to the cart, and file what they could not do |
| **[Conversation insights](ai-assistant.md#what-it-could-not-do-becomes-data)** | Every assistant conversation reviewed for you: what visitors wanted and did not get, in their own words, turned into a self-maintaining to-do list per team - content, product, developers, the store team, the vendor - with figures on how it moves and an e-mail the assistant drafts |
| **[Payments & commerce](payments-and-commerce.md)** | A payment subsystem designed from requirements — a ledger, a state machine, fourteen providers, a poll command — and a commerce module for quotes, orders and companies |
| **[Shipping](shipping.md)** | New in 4.2: live prices of USPS, Canada Post, EasyPost and Sendcloud in the checkout, a Dispatch screen to pack orders and print labels and papers, several parcels per order with their status, partly shipped orders (not on Magento 2) |
| **[Sales partners](sales-partners.md)** | A dealer channel in the store: account requests and approval, company records with employees, commission and overage, partner pricing, quotes priced automatically or by hand with prices in layers, a partner area, regional sales managers, sales territories on a world map, a public dealer locator with map, search and contact form |
| **[Companies (B2B accounts)](b2b-companies.md)** | A company record behind every business customer: several people on one account, roles, per-order and monthly limits, approvals for what goes above them |
| **[Agentic procurement](agentic-procurement.md)** | Software that buys: a customer's assistant requests quotes and places orders within a spending mandate, systems order unattended, and purchasing systems PunchOut and send purchase orders - four end to end (SAP Ariba, Coupa, Oracle, Dynamics 365), two more for the cart |
| **[Site search](site-search.md)** | The catalog in the site's own search box (Joomla Smart Search): per language, options included, current by itself, and the same search for the AI assistants |
| **[Catalog operations](catalog-operations.md)** | Move a product between installs, delete one and its whole graph, copy one and control what travels |
| **[AI translations](translations.md)** | New in 4.2: add a language and have the catalogue translated by your store's AI or by your own AI agent, check the texts in the shop, and show the language to customers when it is ready |
| **[Platform & extensibility](platform-and-extensibility.md)** | New in 4.2: services under `src/`, one core class replaced by one of your own, `cbx_` tables, ES modules, and a check for customizations. Also: generated record classes and schemas, prepared statements, exceptions, pluggable product knowledge for the AI assistants, and what the customization layer learned to extend |
| **[Materials lists](materials-lists.md)** | A bill of materials resolved from the configuration, a parts catalogue synced from the ERP, a regression check for the list, and every order carrying its frozen materials |
| **[Prices & tax display](prices-and-tax-display.md)** | Net or gross by customer group, "VAT 19 %" next to every tax amount, "from" prices for configurable products, EU VAT decided from the document's own addresses, discounts split over tax rates, documents in the customer's currency, and prices on request that no page, search engine or AI assistant can see |
| **[Legal, tax & data protection (GDPR)](legal-and-data-protection.md)** | The customer's own data download, export and anonymising on request, a record of who opens customer data, tracking that waits for cookie consent, the legal checkout and the withdrawal button, the EU One-Stop Shop, invoices and e-invoices - and a country guide that says which of them a store needs. Best effort, not legal or tax advice |
| **[Accounts & sign-in](accounts-and-sign-in.md)** | The store's own sign-in page and a sign-in card that lets the interrupted action carry on, invitations with a one-time link, customer and partner areas, one signed-in state with the website, and a second sign-in step and passkeys - optional, suggested or required per kind of account (Joomla) |
| **[Documents & branding](documents-and-branding.md)** | The store's logo and details on every e-mail and PDF, one A4 design for all eight document types, the configuration code on each line |
| **[Languages](../platforms-and-languages.md#languages-currencies-and-taxes)** | Nineteen more interface languages besides English - German, French, Canadian French, Norwegian (Bokmål), Swedish, Danish, Finnish, Dutch, Spanish, European and Brazilian Portuguese, Italian, Polish, Czech, Slovak, Hungarian, Romanian, Russian and Turkish - for the storefront and the back office alike, each screen translated as it lands |
| **[Webhooks](webhooks.md)** | The store tells other systems what happened — signed JSON POSTed the moment it happens, retried on a schedule, every delivery on record, the order's materials riding along |

---

## If you only read one screenful

- **Your catalog now has a programmable surface.** `GET` / `POST` / `PATCH` / `DELETE`
  `/cbx-api/v1/{entity}` covers every registered entity, authenticated with bearer tokens whose scopes
  are `<area>:<level>` — so an integration can be given orders without the catalog. The OpenAPI 3.1
  document, Postman collection and browsable HTML reference are *generated from the models
  themselves*, so they cannot describe fields that do not exist. → [The HTTP API](http-api.md)

- **An AI assistant can operate the product — as a shopper, as an author, and as an operator.** The
  [chat advisor](ai-assistant.md) sits beside the configurator and makes selections in the visitor's
  own session; the [MCP server](mcp-server.md) lets an assistant build products, write rules, author
  calculations and run admin operations — over stdio, or over HTTP with a scoped token. Everything
  runs the same validation an admin form runs.

- **Build a product by describing it, on the shop's real page**. The assistant sits beside the
  storefront, the product grows in the shop's own design, and only your own people see it until somebody presses
  **Release**. A product that is already public is changed in a hidden working copy and stays the same product, so links,
  carts, quotes and orders keep working.
  → [Build a product in the shop](ai-back-office.md#build-a-product-in-the-shop-on-the-real-page)

- **Your own Claude app works in the back office**. Type in the Claude app or Claude Code; it works with your
  account's rights and on your own subscription, and your screen follows along.
  → [Your own Claude app](ai-back-office.md#your-own-claude-app-works-in-the-back-office)

- **Products in 3D, drawn from what the customer chose**. CBX hands the selections to a program of yours
  and shows what it sends back: an image, or a 3D model the customer turns around. It suits products made to measure.
  → [Images and 3D models](configurator-and-storefront.md#each-configuration-drawn-as-it-is-in-3d-too)

- **And your customers can bring their *own* assistant.** The
  [agentic storefront](agentic-storefront.md) is a headless MCP surface where the assistant a customer
  already uses browses the catalog, configures a product through its real rules and fills their cart —
  at that customer's group pricing, behind standards-based **OAuth 2.1** consent, with a connected-
  assistants list and an off switch on their own account page. You pay for no inference and prompt no
  model: your store is a capability of theirs.

- **And you can teach those assistants what your products actually *are*.** A configurator describes
  what can be *chosen* — it holds nothing about photometrics, installation, materials or certifications,
  so an assistant asked "is this bright enough for a 4-metre ceiling?" answers from general knowledge
  about your category. Confidently, and sometimes wrongly. One observer method now plugs your own
  knowledge in: **small and always relevant goes `inline`** into the prompt's cached prefix, **long or
  occasional becomes something the assistant fetches on demand**, and a **one-line `summary` form**
  feeds the product finder's catalog brief, so your matching copy reaches the model for 200 products
  without paying for 200 documents. All of it reaches the chat advisor, the product finder *and* your
  customers' own agents over MCP through the same registry — so the doors cannot give different
  answers. → [Product information sources](../../customization/com_configbox_product_information_sources.md)

- **The assistant now works the catalog, not just one product.** A visitor who does not yet know
  *which* product they need was previously on their own: the advisor lived inside a configurator, so it
  could only help once they had already chosen. A second assistant — its own switch, the same key,
  model and persona — sits on your **product list pages**, knows your **whole catalog** rather than the
  products on screen, asks what the job actually needs, and then **hands the visitor over**: it opens
  the right product's configurator, or drops a non-configurable product straight into the cart. The
  handover is the point; advice that leaves someone to go hunting has not finished the job.
  <br><br>
  It stays affordable because the knowledge is **two sets, not one**. A lean line per product —
  what it is, what it starts at, where it lives — rides in every conversation so the assistant can
  *recognise* candidates; the depth is fetched only for the two or three products a conversation
  actually shortlists. Your own copy plugs into both halves, and products your customer groups may not
  be offered are filtered out of the catalog entirely, so nothing is proposed that cannot be bought.
  → [The product finder](../../technical/com_configbox_chat_advisor.md)

- **Everything the AI assistants can do, in one list.** Advise a visitor inside the configurator
  and make the selections for them ([chat advisor](ai-assistant.md)); find the right product across
  the whole catalog and hand the visitor over ([product finder](../../technical/com_configbox_chat_advisor.md));
  let your customers' own assistants browse, configure, quote and order under their consent and
  limits ([agentic storefront](agentic-storefront.md), [agentic procurement](agentic-procurement.md));
  let AI shopping platforms check out ([ACP / UCP](../../admin-guide/ai-assistant/let-ai-platforms-check-out.md));
  and let your own team's assistant build products, write rules and run the back office
  ([MCP server](mcp-server.md)). Every action any assistant takes is on record, per customer and
  store-wide ([agent activity](../../admin-guide/ai-assistant/see-what-assistants-did.md)), and none
  can do anything the person it acts for could not do themselves.

- **Every conversation tells you what to fix next.** A store usually learns *that* a visitor left,
  never *why*. Here each assistant conversation is reviewed automatically, and what it turns up
  becomes work for the people who can act on it:
  - **Real demand, measured.** What visitors asked for and the shop could not offer, in their own
    words, counted live ("asked 5x") - evidence for the next product or option, not a guess.
    → [What visitors asked for](../../admin-guide/ai-assistant/send-recommendations-to-your-team.md#the-other-tabs)
  - **A to-do list that maintains itself.** Findings are grouped by who can fix them - catalog &
    marketing, product owner, developers, the software vendor, the whole team - each backed by the
    conversations that raised it and ranked by payoff for the effort. A supervisor hands them out
    with a deadline - or each group's people take them - and they move from open to in progress,
    ready for review and completed, with notes, reminders and a dashboard panel. A fix that did not
    hold comes back. → [Work on recommendations](../../admin-guide/ai-assistant/send-recommendations-to-your-team.md)
  - **Content gaps close themselves fast.** A missing specification, dimension or comparison is filed
    for whoever writes product content; once added, the assistant knows it from then on.
    → [Work the wishlist](../../admin-guide/ai-assistant/work-the-wishlist.md)
  - **Findings reach people, not a dashboard.** One press drafts an e-mail per group for its contact;
    what was sent, to whom and covering which items is kept on record.
  - **You see whether it works.** Per 30 days: how many conversations reached the cart, how often a
    visitor was unhappy or a selection refused, and whether the assistant's reading of the visitor's
    mood actually predicts the outcome.
  - **Every conversation can be read in full** - the visitor's words, each selection made and why -
    behind a stricter permission than the rest of the admin, and deleted after the retention you set.
    → [Read the conversations](../../admin-guide/ai-assistant/read-the-conversation-journal.md)

- **Built to be automated and integrated.** Nothing in the store needs a person at a screen to reach
  another system:
  - **A REST API over everything** - catalog, customers, quotes, orders, payments - described by a
    generated OpenAPI 3.1 document with a browsable reference served by the store itself, so an
    integration is written against what exists. → [The HTTP API](http-api.md)
  - **Keys scoped to the job.** A store key opens only the areas it needs; customers and sales
    partners can create their own keys for their own quotes and orders from their account, from
    presets such as "See products and prices" or "Keep my customers in sync". → [Manage keys](../../admin-guide/settings/manage-api-tokens.md) ·
    [for customers](../../customer-guide/use-api-keys.md)
  - **Events instead of polling.** Webhooks send signed JSON the moment an order is paid or changes
    status, a quote is accepted, a payment changes state or a customer registers - retried until it arrives, every delivery on
    record - so the ERP, CRM or an integration platform such as Make, n8n or Zapier reacts at once.
    Customers and sales partners can register webhooks of their own, for their own quotes and
    orders, from their account or their API key - each delivery carries only what that account sees.
    → [Webhooks](webhooks.md) · [for customers](../../customer-guide/receive-webhooks.md)
  - **Purchasing systems and AI agents connect natively** - OCI / cXML PunchOut, ACP / UCP checkout,
    MCP - and **operations run from the command line** with deploy gates.
    → [Agentic procurement](agentic-procurement.md) · [The CLI](cli.md)

- **Dealers sell from inside your store.** A [sales partner](sales-partners.md) is a company whose
  employees sign in to your shop, keep their customers there and raise quotes and orders for them
  with the real configurator, at the prices you set for that company. People ask for an account on
  the storefront and you approve each of them for a company; the company earns a commission, or a
  share of what it sells for above your price; regional sales managers and territories organise the
  field, and a world map shows who sells where. Quotes get their prices automatically or by hand
  (**Manual pricing**: *Price requested*, then released by your staff), and each line keeps its list
  price, your own price and the partner's price to its customer side by side
  ([set your own prices on quotes](../../admin-guide/commerce/set-your-own-prices-on-quotes.md)).
  Part of Commerce, built and tested on Joomla.

- **A business customer is a company, not a login.** [Companies](b2b-companies.md) put several people
  on one account, with the customer group — and so the prices — taken from the company. The company's
  own administrator gives colleagues a role and a limit per order and per month; an order above a
  limit is parked for an approver instead of refused.

- **Software can buy, within a mandate.** [Agentic procurement](agentic-procurement.md) takes a
  customer's assistant past the cart: quotes and orders behind a third level of consent, a ceiling per
  connection, and the buyer's company limits on top. Machine clients order with nobody present, and
  purchasing systems punch out into the shop over **OCI or cXML** and send the purchase order back:
  **four purchasing systems end to end** (SAP Ariba, Coupa, Oracle Fusion Procurement, Dynamics 365
  SCM) with confirmations, ship notices and invoices going back, **plus the PunchOut cart for SAP
  S/4HANA / SRM and Jaggaer**. AI shopping platforms check out over **ACP or UCP** - on invoice with the
  buyer's PO number, or paying by card token or Google Pay through the store's payment provider - with
  **AP2 mandates** and agents identified by **Visa, Mastercard and Web Bot Auth** signatures.

- **The back office looks like the host's.** On Joomla, CBX is styled as Joomla's own admin, in light
  and dark, with its menu and product tree in Joomla's sidebar; on Magento the menu sits in Magento's own
  flyout and the skin is in progress; the WordPress skin is a draft, not reviewed yet. On every host: filters folded behind a button, rules shown as
  icons in lists, every form in groups, reworked rule and formula editors, and a dashboard that opens
  with the store's figures. → [The admin](admin-experience.md)

- **Setting up asks what you will use.** A setup assistant in six phases - your store, legal and tax,
  selling, customers and partners, AI, going live - asks whether the store is an online shop, quotes
  for businesses, works with sales partners, company accounts, AI assistants or purchasing systems, and
  which country's law applies, and goes through only the steps those need, each saying live whether it
  is done. The Settings screen reads as eight
  sections, settings of features that are off stay hidden, a **Store setup** card on the dashboard lists what is still missing, and every date is
  shown in the reader's own time zone. → [Set up the store](../../admin-guide/getting-started/run-the-setup-wizard.md) ·
  [The admin](admin-experience.md#settings-in-eight-sections)

- **VAT and currency follow the document.** Each quote and order gets its VAT treatment - domestic,
  VAT-free intra-Community supply, VAT-free export, standard - from its own billing and delivery
  addresses, and records it; a discount on a document with several rates is split over them; and a
  document stays in the currency the customer bought in. → [Prices and tax display](prices-and-tax-display.md#who-pays-vat)

- **Data protection has tools, not only a policy.** Customers download their own data; staff export or anonymise a
  person's data on request, keeping what tax law says must stay; the store records who opened customer data, and
  tracking waits for cookie consent. A country guide says which legal and tax features a store needs (best
  effort, not legal or tax advice). → [Legal, tax and data protection](legal-and-data-protection.md)

- **Accounts can take a second step.** On Joomla, customers protect their sign-in with an
  authenticator app, backup codes or passkeys (and sign in with a passkey alone); the store makes it
  optional, suggested or required per kind of account, and resets it with a reason on record.
  → [Accounts and sign-in](accounts-and-sign-in.md#protect-the-account-a-second-step-and-passkeys)

- **The store speaks twenty languages out of the box.** The storefront and the back office now ship
  in German, French, Canadian French, Norwegian (Bokmål), Swedish, Danish, Finnish, Dutch, Spanish, European and Brazilian Portuguese, Italian, Polish, Czech, Slovak, Hungarian, Romanian, Russian and Turkish as well as English - the
  customer area, the partner area, the sign-in and every e-mail and PDF included - and every new screen
  is translated as it lands. → [Platforms and languages](../platforms-and-languages.md#languages-currencies-and-taxes)

- **Products are in the site's search.** On Joomla, [Smart Search indexes the catalog](site-search.md)
  — every published product, per language, findable by the names of its options — and the AI
  assistants search with the same index.

- **Operations got real tooling.** [`configbox:migrate --status`](cli.md) exits non-zero while schema
  work is pending, so a deploy can gate on it; settings, tokens, types, orphaned strings, payments
  polling and product transfer all have commands; the whole suite runs on Joomla, WordPress and
  Magento 2 from one shared core.

- **Taking money is a subsystem now, not a folder of connectors.** A payment ledger, an explicit state
  machine, settlement by return / webhook / poll, an admin ledger UI and a
  [roster of fourteen providers](payments-and-commerce.md) that come bundled with CBX.

- **The checkout knows what shipping costs, and the order leaves from the same back office** (new in 4.2). USPS,
  Canada Post, EasyPost and Sendcloud give their price for the buyer's address and the configured size. Dispatch lists
  what has to go out: pack it in one or more parcels, print pick lists, packing slips and, with EasyPost or Sendcloud,
  labels. The customer sees every parcel on the order's page. → [Shipping](shipping.md)

- **Another language without typing it all again** (new in 4.2). AI translates products, questions, answers, e-mails and
  checkout texts, on your store's AI key or through an AI agent you already pay for. You check the texts in the shop
  while customers see nothing of them, then switch the language on. → [AI translations](translations.md)

- **A configuration says what to build it from.** A product's [materials list](materials-lists.md)
  turns the answers into the parts production needs — fixed parts, grids chosen by answer, part-number
  patterns, kits, cuts — frozen onto every order, synced from the ERP's item master, and checked against
  saved configurations after every change.

- **The store tells the world what happened.** A [webhook](webhooks.md) names a URL, a secret and
  the events it wants — an order placed or paid, a customer registered, a product saved — and gets
  each one as signed JSON the moment it happens, retried until it arrives, with the order's
  materials riding along where an ERP wants them.

- **A product can move, and a product can go.** [Product transfer](catalog-operations.md) packages a
  product's whole graph — pages, questions, answers, panes, rules, calculations, images — validates the
  package before writing anything, and re-aims every reference on arrival. Deleting one is the same
  graph in reverse: behind a typed confirmation, and refused if anything outside the product still
  needs a piece of it.

---

## How this page is maintained

Same rule as the rest of the [Features track](../README.md): a capability earns a line here **once it
has landed and once it is documented**, and the line carries the link. Work that is built but not yet
merged, or merged but not yet described anywhere, waits.

*Last reviewed: 2026-12-27.*
