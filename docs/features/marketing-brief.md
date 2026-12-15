# CBX — marketing brief

*A self-contained brief for whoever writes CBX's website and marketing material — a person or a tool
such as Claude Design. Everything here is traceable to the feature pages in this folder, which link on
to the code and the documentation. Last reviewed: 2026-12-13.*

---

## 1. What CBX is, in one paragraph

CBX (ConfigBox, by Rovexo) is a **product configurator with a complete B2B commerce layer**. It runs
**inside Joomla, WordPress or Magento 2**. Customers build made-to-order products step by step with a
live price; rules make sure only buildable combinations can be ordered; calculations work out prices,
weights and parts lists. Around it: quotes and orders, business customers as companies with spending
limits, a dealer channel with commission and territories, an AI advisor for visitors, and interfaces
through which **customers' own AI assistants and purchasing systems can buy**.

## 2. Audience segments

| Segment | Who they are | What they care about | Lead with |
|---|---|---|---|
| **Manufacturers selling made-to-order** (primary) | Owners, sales and e-commerce leads at companies making furniture, lighting, windows and doors, machinery, signage, equipment | Fewer quote requests by phone, orders that can actually be built, prices that are always right | [The configurator](product-configurator.md), [prices](latest/prices-and-tax-display.md), [materials lists](latest/materials-lists.md) |
| **B2B sellers with dealer networks** | Brands selling through dealers, agents and resellers | Dealers quoting correctly without calling inside sales, commission without spreadsheets, who sells where | [Sales partners](latest/sales-partners.md), [companies](latest/b2b-companies.md) |
| **Forward-looking B2B commerce teams** | Heads of digital sales, procurement-facing sales teams | Being buyable by AI assistants and purchasing systems | [Agentic storefront](latest/agentic-storefront.md), [agentic procurement](latest/agentic-procurement.md), [AI assistant](latest/ai-assistant.md) |
| **Agencies and integrators** | Web agencies building Joomla, WordPress or Magento shops for manufacturers | Platform fit, customizing without losing updates, API and ERP integration | [Platforms](platforms-and-languages.md), [customization layer](customization-layer.md), [HTTP API](latest/http-api.md), [webhooks](latest/webhooks.md), [CLI](latest/cli.md) |
| **Store operators** (secondary, for retention) | The people who run the store day to day | An admin that is easy to learn, help on the screen | [The admin](latest/admin-experience.md) |

## 3. Positioning

**For manufacturers who sell configurable products — directly, through dealers and to businesses —
CBX is the configurator and B2B commerce layer that lives inside their existing website and gets every
order right, whoever or whatever places it.**

Unlike a form builder with surcharges, CBX runs a real rules and pricing engine. Unlike a separate
configurator service, it lives inside the website and shop the customer already has. Unlike a
consumer shop plugin, it handles companies, approvals, quotes, dealers and buying by software.

## 4. Tone of voice

- **Plain and concrete.** Say what it does and for whom. Prefer a number, a standard or a capability
  to an adjective. No "revolutionary", "seamless", "best-in-class", "AI-powered everything".
- **Confident but honest.** The product's documentation states its limits openly (unverified payment
  providers, Joomla-only features); the marketing keeps that credibility. Under-promise rather than
  round up.
- **Benefit first, mechanism second.** "Dealers quote your products themselves, at their own prices"
  — then, if needed, how.
- **The customer's words**, not ours: "options", "choices", "price on request", "dealer"; avoid
  internal terms (Kenedo, property definitions, controllers, entities).
- **Calm about AI.** AI features are real and specific (an advisor that makes selections, assistants
  that order within limits). Describe what they do; do not sell "AI" as a mood.

## 5. Core messages

1. **Sell made-to-order products online — and get every order right.** Rules on every click, checked
   again on the server; the order keeps the configuration exactly as chosen.
2. **The right price for every customer.** Net or gross by customer group, the tax rate spelled out,
   individual prices on request — hidden in the data, not just on the page.
3. **Your dealers sell from inside your store.** Same configurator, their prices, your commission rules,
   territories on a map.
4. **Business customers buy as companies.** Buyers, approvers, spending limits; above a limit an order
   waits instead of failing.
5. **Ready for buyers that are not people at a browser.** Customers' AI assistants (over MCP) and
   purchasing systems (PunchOut) buy through the same rules and limits.
6. **An AI advisor that sells and listens.** It makes selections for the visitor — and turns what it
   could not do into a ranked list of what customers want.
7. **Inside the website you already have.** Joomla, WordPress or Magento 2; looks like the admin it
   lives in; customizations survive updates.

## 6. Feature hierarchy

**Hero features** (lead with these; they carry the homepage and the main feature pages):

| Hero | Why it leads | Page |
|---|---|---|
| The product configurator (rules, calculations, live price, 2D/3D preview) | The core reason to buy | [product-configurator.md](product-configurator.md) |
| Sales partners (the dealer channel) | Rare in configurator products; strong B2B differentiator | [latest/sales-partners.md](latest/sales-partners.md) |
| Companies with spending limits and approvals | What B2B buyers expect, rarely found in shop plugins | [latest/b2b-companies.md](latest/b2b-companies.md) |
| Agentic storefront and agentic procurement | New and distinctive: buyable by AI assistants and purchasing systems | [latest/agentic-storefront.md](latest/agentic-storefront.md), [latest/agentic-procurement.md](latest/agentic-procurement.md) |
| The AI advisor and product finder | Visible, demo-able, measurable demand capture | [latest/ai-assistant.md](latest/ai-assistant.md) |

**Supporting features** (feature grid, comparison tables, "and also"):
[prices & tax display](latest/prices-and-tax-display.md) ·
[materials lists](latest/materials-lists.md) ·
[documents & branding](latest/documents-and-branding.md) ·
[accounts & sign-in](latest/accounts-and-sign-in.md) ·
[payments & commerce](latest/payments-and-commerce.md) ·
[site search](latest/site-search.md) ·
[catalog operations](latest/catalog-operations.md) ·
[the admin](latest/admin-experience.md) ·
[platforms & languages](platforms-and-languages.md).

**For the developer/agency section:**
[HTTP API](latest/http-api.md) · [webhooks](latest/webhooks.md) · [CLI](latest/cli.md) ·
[MCP server](latest/mcp-server.md) · [customization layer](customization-layer.md) ·
[platform & extensibility](latest/platform-and-extensibility.md).

## 7. Proof points that may be used (all verified 2026-12-13)

- Twelve question types ship, including image choices, sliders, RAL colour picker, calendar and file
  upload.
- Three ways to calculate a price: drag-and-drop formula, code expression, price matrix (pastable from
  a spreadsheet).
- Rules and prices are checked again on the server; orders are frozen snapshots.
- 2D layered-image preview, or interactive 3D through ShapeDiver.
- Commission and overage resolved over five levels and frozen on every quote and order line.
- Company roles buyer / approver / administrator; per-order and monthly limits; the lowest of three
  ceilings wins.
- MCP endpoint with OAuth 2.1 sign-in (PKCE, rotating refresh tokens, audience-restricted tokens,
  client self-registration); customers see connected assistants and can switch them off.
- **On Joomla with Commerce, works with four purchasing systems end to end** - SAP Ariba (SAP Business Network), Coupa, Oracle Fusion Procurement and Microsoft Dynamics 365 Supply Chain Management - via cXML PunchOut and purchase orders, with order confirmations, ship notices and invoices sent back; **plus the PunchOut cart for SAP S/4HANA / SAP SRM** (OCI, including secure OCI 5.0) **and Jaggaer** (its sign-in and order channel inferred, not sourced). Tested against the cXML 1.2 and OCI 4.0/5.0 standards these systems use, not against a live instance; one purchase order per PunchOut cart, with the cart's quantities.
- Product identifiers GTIN, MPN, ECLASS, UNSPSC on every product.
- Price hiding is a data guarantee, tested across eleven assistant tools with a test proven to fail
  when the gate is broken.
- Webhooks signed with HMAC-SHA256, retried six times over about a day and a half, 40 event types.
- REST API described by OpenAPI 3.1, exportable as a Postman collection; API keys scoped to nine areas.
- 34 command-line commands on Joomla, the same suite on WordPress and Magento 2.
- Twenty interface language packs: English, German, French, Canadian French, Norwegian, Swedish, Danish, Finnish, Dutch, Spanish, European and Brazilian Portuguese, Italian, Polish, Czech, Slovak, Hungarian, Romanian, Russian and Turkish.
- Fourteen payment providers in the payment subsystem — **always with the status note** (see §8).
- An automated browser test suite of about 190 spec files runs against the Joomla reference site; the
  WordPress and Magento sites run shared suites of their own.

## 8. Claims that must NOT be made

| Do not say | Why | Say instead |
|---|---|---|
| "Everything runs on Joomla, WordPress and Magento" | Commerce, sales partners, companies, agentic procurement, prices on request and the sign-in page are **built and tested on Joomla**; on WordPress they are not verified, and on Magento 2 Magento owns cart, checkout and customers. | "Runs inside Joomla, WordPress or Magento 2. The B2B commerce features are available on Joomla today." Check each feature page's **Platforms** line. |
| "Native look on every platform" | Finished and reviewed on Joomla only; WordPress is a draft, Magento in progress. | "Looks like Joomla's own admin; WordPress and Magento skins are in progress." |
| "Fourteen payment providers, ready to go" | Only Stripe is live-verified; DemoPay (a test fake) and the Swiss QR-bill are tested end to end; Mollie and PayPal are shipped without their end-to-end runs; nine are built from documentation only. | "Thirteen payment providers plus a test provider; Stripe is live-verified, others are built to the providers' published APIs." |
| "Works with any AI model" / "any LLM" | The on-site advisor runs on Anthropic's Claude models only. Customers' own assistants must speak MCP and support OAuth sign-in. | "The on-site advisor runs on Claude. Customers can connect any assistant that supports MCP with OAuth." |
| "Certified for SAP Ariba / Coupa / …" or "works with every purchasing system" | Four systems work end to end and two for the PunchOut cart, tested against their published protocols; nothing is certified or has run against a live instance. Purchase orders by IDoc or EDIFACT (SAP without Ariba) are not taken; a purchase order must be the whole PunchOut cart. | "Works with SAP Ariba, Coupa, Oracle and Dynamics 365 via cXML PunchOut and purchase orders; PunchOut for SAP S/4HANA and Jaggaer." |
| "Compliant with the latest MCP specification" | The newest revision is implemented from the published text but not tested against a reference client; some checks are not implemented. | "Implements the Model Context Protocol." |
| "Translated into twenty languages" for every screen | The language packs exist; the newest screens are translated as they land. The thirteen packs added in December 2026 still wait for a native review. | "Ships with twenty interface languages." Check a feature page before promising a language for it. |
| "ERP integration with SAP, Business Central, …" | The parts presets for Business Central, SAP Business One, weclapp, Xentral, Odoo, Haufe X360 and JTL-Wawi are marked untested. | "Imports parts from CSV, drop folders or any REST API; presets for common ERPs." |
| "Parts import from Excel" | A setting mentions XLSX, but no spreadsheet reader is wired in the import. | "CSV files, drop folders, REST or push." |
| "Pays out commission" | Commission is calculated and recorded; there are no payouts, statements or credit notes. | "Calculates and records commission and overage on every line." |
| "Territories route leads to partners" | Territories describe and visualise; they do not route quotes or leads. | "See who sells where on a world map." |
| Customer counts, revenue uplift, conversion rates, time saved | No such data exists in the documentation. | Nothing — or real, sourced figures once available. |
| "Open source" | CBX is commercial software; the pricing engine is ionCube-encoded (the rest is readable PHP). | "Commercial; everything except the pricing engine is readable, customizable PHP." |
| "Secure" / "certified" without specifics | No certification exists. | Name the specific mechanism (OAuth 2.1, signed webhooks, card data never touches the store). |

## 9. Where the pictures are

- **Admin Guide screenshots**: `docs/admin-guide/<area>/img/*.jpeg`, almost all retaken in the new
  look on 2026-12-12. Admin screens come in **light and dark** (`name.jpeg`, `name-dark.jpeg`); the
  storefront has no dark mode.
  - `products/img/` — the storefront configurator, product lists, media gallery, product tree
  - `pricing/img/` — formula, matrix and code calculations
  - `rules/img/` — the rule editor and rule recipes
  - `commerce/img/` — companies, sales partners, territory map, invitations, customer area, customer
    groups, payment methods
  - `orders/img/` — quotes, orders, payments ledger, agent orders waiting
  - `ai-assistant/img/` — the journal, recommendations, agent consent and sign-in, agent activity
  - `materials/img/` — materials list rows, grids, check, order materials
  - `settings/img/` — store information, e-mail and PDF with logo, sign-in page, webhooks
  - `getting-started/img/` — dashboard, Joomla sidebar menu, list filters
- **Feature-track pictures**: `docs/features/latest/img/` (territory map, company record, account
  requests, form groups, rule editor, site search results).
- **Each feature page's "Visuals" list** names the best pictures for it and the ones that are still
  missing ("Visual wanted").

**Pictures that should not be used as they are:** the WordPress and Magento admin screenshots
(`getting-started/img/wordpress-*.jpeg`, `magento2/img/configbox-admin-dashboard.jpeg`,
`magento2/img/magento-menu-configbox.jpeg`) show the old look; `commerce/img/invitations-welcome.jpeg`
shows a test address; `ai-assistant/img/agent-activity.jpeg` and `connected-assistants.jpeg` predate
the current storefront header; `products/img/product-tree.jpeg` shows an "E2E fixture product" row.

**Most wanted new visuals** (none exist yet): the AI advisor panel beside the configurator in a
conversation; a customer's own AI assistant configuring a product; the partner area and the partner
quote page; a PunchOut round trip; the 2D and 3D previews changing with a selection; "Prices on
request" and "from € …" on the storefront; the A4 quote PDF.

## 10. Source pages

- [Overview: product story, feature map, glossary](overview.md)
- [Features track, including the authoring rules](README.md)
- [Latest features](latest/README.md)
