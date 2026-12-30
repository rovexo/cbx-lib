# CBX — Features

**What CBX can do, at a glance.** This track is the showcase: each section makes the case for
one capability area the way you would to a prospect or a decision-maker — and then backs every claim
with links into the documentation that describes it in full. If a claim here has no link, treat that
as a bug in this track.

**Audience:** people evaluating CBX — shop owners, agencies, integrators scoping a project —
anyone who needs the "why", not yet the "how". For the how: the [Admin Guide](../admin-guide/README.md)
(running a store), [functional/](../functional/com_configbox_evaluation.md) (exhaustive behavior),
[technical/](../technical/README.md) (the code), and
[customization/](../customization/README.md) (extending it).

> **New here? Start with this page.**
> **→ [Overview](overview.md)** — the product story, every feature grouped and in one line, and a
> glossary of CBX terms in customer language.
> Every feature page opens with an **At a glance** section in one fixed format (see
> [How a feature page is written](#how-a-feature-page-is-written) below), so the pages can be read
> side by side.

> **Already know CBX and want to know what changed?**
> **→ [Latest features](latest/README.md)** — what has landed since the 4.0 line opened, area by area:
> [configurator & storefront](latest/configurator-and-storefront.md) ·
> [the admin](latest/admin-experience.md) · [the HTTP API](latest/http-api.md) ·
> [the CLI](latest/cli.md) · [the MCP server](latest/mcp-server.md) ·
> [the agentic storefront](latest/agentic-storefront.md) ·
> [the AI assistant](latest/ai-assistant.md) ·
> [payments & commerce](latest/payments-and-commerce.md) ·
> [shipping](latest/shipping.md) ·
> [sales partners](latest/sales-partners.md) ·
> [companies (B2B accounts)](latest/b2b-companies.md) ·
> [agentic procurement](latest/agentic-procurement.md) ·
> [site search](latest/site-search.md) ·
> [catalog operations](latest/catalog-operations.md) ·
> [AI translations](latest/translations.md) ·
> [materials lists](latest/materials-lists.md) ·
> [webhooks](latest/webhooks.md) ·
> [prices & tax display](latest/prices-and-tax-display.md) ·
> [accounts & sign-in](latest/accounts-and-sign-in.md) ·
> [documents & branding](latest/documents-and-branding.md) ·
> [platform & extensibility](latest/platform-and-extensibility.md).
> (For the CBX 2/3 → CBX 4 *upgrade* story instead, see
> [migration-to-cb4/](../migration-to-cb4/README.md).)

---

## A real product configurator, not a form builder

**→ [The product configurator, in full](product-configurator.md)**

Customers compose products step by step — pages, questions, answers — with a **live price** at every
click, conditional show/hide logic, quantity and text inputs, image uploads, and an optional **live
picture** of the product, built from layered images. Configurations are first-class objects:
they can be saved, re-edited from the cart, and they freeze into the order exactly as configured.

- [Building a product: Product → Pages → Questions → Answers](../functional/com_configbox_configurator_building.md)
- [What end-customers can do, as user stories](../functional/com_configbox_user_stories.md)
- [Admin Guide: create your first product](../admin-guide/README.md)

## Pricing and logic without a developer

Store admins author **conditional rules** ("show the motor question only for the cargo frame") and
**calculations** (formula, code, or matrix — e.g. price by width × height lookup) in the admin UI.
The rule and calculation engines evaluate live in the configurator and again server-side, so the
price the customer sees is the price the order stores.

- [How admins author rules](../functional/com_configbox_rule_authoring.md) ·
  [the engine underneath](../technical/com_configbox_rule_engine.md)
- [How admins author calculations](../functional/com_configbox_calculation_authoring.md) ·
  [the engine underneath](../technical/com_configbox_calculation_engine.md)

## Commerce built in — or your platform's

CBX ships a complete flow around the configurator: cart, checkout, customer accounts,
quotations, invoices, order processing, transactional e-mails, taxes, shipping and payment methods
(extensible PSP connectors). On Magento 2, CBX instead plugs its configurator into Magento's
own cart/checkout/orders — you choose the commerce brain per platform.

In CBX's Commerce checkout, carriers such as USPS, Canada Post, EasyPost and Sendcloud can give their live price for
the configured size, and **Dispatch** gets the order out: parcels, papers, labels, tracking.

- [Shipping: carriers' prices, Dispatch and tracking](latest/shipping.md)
- [Commerce setup: groups, currencies, taxes, shipping, payment](../functional/com_configbox_commerce_setup.md)
- [Running the shop: orders, customers, notifications](../functional/com_configbox_operations.md)
- [Admin Guide: commerce](../admin-guide/README.md) ·
  [CBX on Magento 2](../admin-guide/magento2/README.md)

## A dealer channel, and business customers as companies

Manufacturers rarely sell only direct. CBX's commerce module lets **sales partners** — dealers, agents,
resellers — work inside your store: people ask for an account on the storefront, you approve each of
them for a company, and from then on they keep their customers, raise quotes and orders with the real
configurator at that company's prices, and earn a commission or a share of what they sell for above
your price. Regional sales managers and territories organise the field, with a world map of who sells
where. Customers that buy for themselves are **companies** too: several people on one account, with
roles, order limits per person and an approver for what goes above them. The module is switched on
per store; it is built and tested on Joomla.

- [Sales partners (the dealer channel)](latest/sales-partners.md)
- [Companies and B2B accounts](latest/b2b-companies.md)
- [Admin Guide: work with sales partners](../admin-guide/commerce/work-with-sales-partners.md)

## Software can buy from the store

A customer's own AI assistant can browse, configure and fill a cart over the Model Context Protocol —
and, where the customer allows it and within a spending limit, request quotes and place orders.
Purchasing systems punch out into the shop, take a configured cart back, and send the purchase order
for it. **On Joomla with Commerce, works with four purchasing systems end to end** - SAP Ariba (SAP Business Network), Coupa, Oracle Fusion Procurement and Microsoft Dynamics 365 Supply Chain Management - via cXML PunchOut and purchase orders, with order confirmations, ship notices and invoices sent back; **plus the PunchOut cart for SAP S/4HANA / SAP SRM** (OCI, including secure OCI 5.0) **and Jaggaer** (its sign-in and order channel inferred, not sourced). Tested against the cXML 1.2 and OCI 4.0/5.0 standards these systems use, not against a live instance; one purchase order per PunchOut cart, with the cart's quantities. Companies set their systems up themselves - with a secret, a key
(`private_key_jwt`) or an API key for Power Automate.

- [The agentic storefront](latest/agentic-storefront.md)
- [Agentic procurement: quotes, orders, mandates, PunchOut](latest/agentic-procurement.md)
- [PunchOut, technically](../technical/com_configbox_punchout.md)

## A back office that looks like the platform it runs on

The CBX back office takes the look of its host. On **Joomla** that work is done: CBX is styled as
Joomla's own admin, in light and dark, with its menu and product tree in Joomla's sidebar. On
**Magento 2** the CBX menu sits in Magento's own flyout and the skin is in progress; on **WordPress**
the menu sits in the WordPress admin menu and the skin is a draft, not reviewed yet. On every
host, lists fold their filters behind a button and show rules as icons, forms are grouped, and the
dashboard opens with the store's figures.

- [The admin, in full](latest/admin-experience.md)
- [Host stylesheets and the native skins](../technical/com_configbox_host_stylesheets.md)

## Products in the site's own search

On Joomla (and, without weighting, on WordPress), the site's search box finds products next to articles — per language, and by the names of
a product's options, so "oak" finds the table that comes in oak. The index follows the catalog by
itself, and the AI assistants search with it.

- [Site search](latest/site-search.md)
- [Site search: getting started](../customization/com_configbox_site_search_getting_started.md)

## One application, three host platforms

The same CBX application runs inside **Joomla**, **WordPress** and **Magento 2** — same admin
screens, same data model, same release. Your team's platform choice doesn't fork the product, and a
store can migrate hosts without rebuilding its catalog. A platform-abstraction layer (Kenedo) keeps
behavior identical; each host gets a native integration (menus/SEF on Joomla, shortcodes and
hidden post types on WordPress, catalog integration on Magento 2).

- [Platforms and languages](platforms-and-languages.md)
- Platform guides: [Joomla](../platform/joomla/com_configbox_joomla_platform_guide.md) ·
  [WordPress](../platform/wordpress/com_configbox_wordpress_platform_guide.md) ·
  [Magento 2](../platform/magento2/com_configbox_magento2_platform_guide.md)

## Multi-language, multi-currency, B2B-ready

Every customer-facing text — product names, questions, answers, URL segments — is translatable
in-place (flag icons next to each field), with per-language SEF URLs. Currencies, tax classes and
geography-aware rates are built in. Customer **groups** are the B2B policy hub: per-group discounts
and tax mode, whether a group sees prices at all, per-group shipping methods, and quotation (RFQ)
workflows alongside direct orders.

AI can translate the whole catalogue into a language you add, with your store's AI key or through your own AI agent.
You check the texts in the shop before customers see them *(add-on: AI agents, procurement and API)*.

- [AI translations](latest/translations.md)
- [Configuration & settings, per option](../functional/com_configbox_configuration.md)
- [Commerce setup: groups, currencies, tax, geography](../functional/com_configbox_commerce_setup.md)

## Operations tooling that respects your deploy pipeline

A full CLI suite ships on every platform (`wp configbox …`, `php cli/joomla.php configbox:…`,
`bin/magento configbox:…`): cache clearing, **deploy-gate migration status** (non-zero exit while
work is pending), guided recovery from failed migrations, settings read/write with UI-grade
validation, and `run-task` to exercise any endpoint headlessly. Schema updates are versioned,
idempotent scripts with an explicit freeze-on-failure design. There is even an **MCP server**, so an
AI assistant can read and author your catalog — products, rules, calculations — through typed tools.

- [The CLI command suite](../technical/com_configbox_cli_commands.md)
- [Database migrations](../technical/com_configbox_migrations.md)
- [The MCP server](../technical/com_configbox_mcp_server.md)

## Move a product between installs, logic and all

A configured product is not one record — it is pages, questions, answers, detail panes, the rules
wired through all of it, every calculation any of it uses, and the images hanging off any of those.
**Product transfer** packages the whole graph as a zip and imports it into another CBX install:
build on staging and push to live, or lift a product from one client's site to another. References
are **re-aimed on arrival** — a rule that named answer 412 on the source names the right answer here
— while things that belong to the target, like tax classes and customer groups, are matched by name
and never invented. The import is **checked before anything is written**: blockers stop it,
warnings are shown for the operator to acknowledge, and a package can be imported either as fresh
products or under the original IDs to overwrite what is there. Both halves have a command-line
equivalent, so it drops into a deploy script.

- [Admin Guide: move products between sites](../admin-guide/products/move-products-between-sites.md)
- [Product transfer: the package format, both import modes, and what is validated](../technical/com_configbox_product_transfer.md)

## Smaller things that make the admin's day easier

Not headline capabilities — the everyday friction that gets filed down release by release.

- **Images straight into any rich-text field.** Drag a photo onto a product description, paste one
  from the clipboard, or pick it in the editor's image dialog. It is stored where an extension
  update will not touch it, scaled down to a sensible web size, and converted to **WebP** — so a
  6000-pixel camera original does not become a several-megabyte product page. Uploading the same
  picture twice reuses the first one rather than filling the disk with copies.

- [Editor image upload: what happens to the file and where it lands](../technical/com_configbox_editor_image_upload.md)

## The customization layer — extend it without forking it

Agencies and in-house developers get a **supported, upgrade-safe extension layer**: override
templates, add fields to stock models, write event observers, payment connectors, custom rule
conditions, custom admin field types, frontend JS/CSS modules — and even **site-specific CLI
commands** — all in one directory that updates never touch. A single class of the core can be replaced by a small one of
your own, and a command checks the folder against a new version before you update. This is the feature that keeps
customized CBX stores updatable for years.

**→ [The customization layer, in full](customization-layer.md)** (this track's deep-dive section)

## What has changed lately

The sections above describe CBX as it stands. **[Latest features](latest/README.md)** is the other
cut of the same product: what has landed since the 4.0 line opened — across the storefront, the admin,
the HTTP API, the CLI, the MCP server, the AI assistant, payments, shipping, catalog operations, translations and the
extension layer — one child article per area, same linking rule.

| Article | In one line |
|---|---|
| [Configurator & storefront](latest/configurator-and-storefront.md) | An AI advisor beside the configurator, a reactive client state, headless configuration, checkout corrections |
| [The admin](latest/admin-experience.md) | The host's own look (Joomla done, Magento in progress, WordPress in draft), light and dark, sidebar menu, setup assistant, Settings in eight sections, list filters, rule icons, grouped forms, editors, dashboard with setup checklist and Commerce panel, time zones |
| [The HTTP API](latest/http-api.md) | Token-authenticated REST over every entity, generated OpenAPI 3.1, a runtime API for headless configuration |
| [The CLI](latest/cli.md) | The `configbox:*` suite on all three hosts, deploy gates, site-specific commands |
| [The MCP server](latest/mcp-server.md) | Typed tools that let an AI assistant read, author and operate a store |
| [The agentic storefront](latest/agentic-storefront.md) | Customers shop through their own AI assistant, with their prices and OAuth 2.1 consent |
| [Agentic procurement](latest/agentic-procurement.md) | Assistants and machine clients that request quotes and order within a mandate; purchasing systems via PunchOut and purchase orders - four end to end, two for the cart |
| [The AI assistant](latest/ai-assistant.md) | The configurator chat advisor, up to the checkout and the quote request, and the product finder |
| [Payments & commerce](latest/payments-and-commerce.md) | The payment ledger and state machine, fourteen providers, and the commerce module for quotes, orders and companies |
| [Shipping](latest/shipping.md) | New in 4.2: carriers' live prices in the checkout, Dispatch for packing, papers and labels, parcels with their status, partly shipped orders |
| [Sales partners](latest/sales-partners.md) | The dealer channel: requests, approval, company records, commission and overage, automatic or manual quote pricing, prices in layers, partner area, managers, territories and the map |
| [Companies (B2B accounts)](latest/b2b-companies.md) | Company records, members with roles, spending limits and approvals |
| [Site search](latest/site-search.md) | The catalog in Joomla's Smart Search, per language, options included |
| [Catalog operations](latest/catalog-operations.md) | Move, copy and delete a product with its whole graph |
| [AI translations](latest/translations.md) | New in 4.2: the catalogue translated into a language you add, checked in the shop, then shown to customers |
| [Materials lists](latest/materials-lists.md) | A bill of materials resolved from the configuration and frozen onto every order |
| [Webhooks](latest/webhooks.md) | Signed, retried JSON events to other systems |
| [Prices & tax display](latest/prices-and-tax-display.md) | Net or gross by customer group, the tax rate next to every amount, EU VAT by the document's addresses, documents in the customer's currency, prices on request |
| [Legal, tax & data protection (GDPR)](latest/legal-and-data-protection.md) | GDPR tools (the customer's data download, export and anonymising on request, staff activity, cookie consent), the legal checkout and withdrawal, the EU One-Stop Shop, invoices and e-invoices, a country guide - not legal or tax advice |
| [Accounts & sign-in](latest/accounts-and-sign-in.md) | A sign-in page and modal, a second sign-in step and passkeys, invitations, customer and partner areas, one signed-in state |
| [Documents & branding](latest/documents-and-branding.md) | Logo and store details on every e-mail and A4 PDF, the configuration code on each line |
| [Platform & extensibility](latest/platform-and-extensibility.md) | New in 4.2: services under `src/`, `cbx_` tables, ES modules, a check for customizations. Also generated types, prepared statements, exceptions, and what the customization layer can extend |
| [The customization layer](customization-layer.md) | The upgrade-safe extension layer, in depth |

**→ [Latest features](latest/README.md)** (this track's what's-new section)

---

## How a feature page is written

These rules hold for every page in this track — the pages under [latest/](latest/README.md), the
evergreen pages next to this file, and any page added later. They exist so the track can be handed to
somebody who writes marketing material (a person, or a tool such as Claude Design) without a second
round of fact-checking.

### 1. The page opens with "At a glance"

Directly under the H1 (and the page's own bold lead, if it has one), a `## At a glance` section with
these labels, **in this order, with these exact names**, so the pages can be read side by side and
parsed by a tool:

```markdown
## At a glance

**Value:** One sentence, the benefit to the reader — not the mechanism. ("Dealers quote your
configurable products themselves, at their own prices" — not "a partner_id column on quotes".)

**For:** Who uses it, from this fixed list: merchant (the store owner and their staff) · sales
partner · B2B buyer · end customer · developer · AI agent. Add a word of context where it helps.

**Problem it solves:** One or two sentences, in the customer's words.

**Key benefits:**
- Three to five bullets. Each one a benefit a buyer would say out loud.

**Proof points:**
- A concrete, true capability or number — a standard implemented, a count, a limit, a test — with a
  link to where it is documented or tested. No invented metrics, no customer results we do not have.

**What sets it apart:**
- How it differs from a typical configurator or shop plugin — only what the code supports. Say what
  we do, not what competitors fail to do; never name a competitor.

**Platforms:** Joomla: … · WordPress: … · Magento 2: … — each one of *built and tested*, *ships,
not verified*, *not available*, or a short note (for example "Magento owns the cart").

**Status:** Only when part of the feature is not finished: what is shipped, what is in progress.

**Visuals:**
- [What the picture shows](relative/path/to/image.webp) — light version; say "dark version too"
  when a `-dark` twin exists.
```

### 2. The rest of the page is the factual body

Below **At a glance**, keep (or write) the plain account: what it is, what you can do with it, how it
works, what makes it different, and — stated as plainly as the capabilities — requirements, limits and
platform availability, then links to the documentation. Latest-features pages also keep their
"← Back to Latest features" link and their "Next:" footer.

### 3. Truth rules

- **Every claim is traceable** to code, a spec in the test suite or another document. A claim with no
  link is a bug in this track.
- **Shipped means merged to master.** Work on a branch is "in progress" and is described as such, or
  not at all.
- **"Runs on all three platforms" is said only where it is true.** Much of what landed in late 2026 is
  built and tested on Joomla only; say so on the page.
- **No hype words without substance.** "Powerful", "seamless", "revolutionary" and "best-in-class" say
  nothing; a number, a standard or a capability says something.
- **Numbers are re-checked when the page is reviewed** — counts drift as the product grows.

### 4. Pictures

Pictures live with the documentation that owns them: `../admin-guide/<system>/img/` (and
`latest/img/` for pictures only this track uses). Admin screenshots come in a light and a dark
version (`name.webp` and `name-dark.webp`, WebP like every documentation picture); the storefront has no dark mode. Link to them by relative
path — never copy a picture into this track when the Admin Guide already has it.

---

*Every capability above is documented in depth — start at the [Admin Guide](../admin-guide/README.md)
(running a store), the [Developer Reference](../technical/README.md) or
[customization](../customization/README.md).
Found a claim without a link, or a capability without a section? Extend this track; it is maintained
with the product.*
