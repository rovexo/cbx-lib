# CBX — overview

**CBX is a product configurator with a complete B2B commerce layer, built into the website a
manufacturer already has.** Customers build made-to-order products step by step and see the right
price at every click; dealers and business buyers quote and order with the same tool; and, newly,
software can buy too — a customer's AI assistant, an unattended system or a purchasing system.

*Every line links to a feature page; each feature page opens with an "At a glance" section.*

---

## The product story

**Made-to-order products do not fit an ordinary shop.** A workbench, a light fitting, a window or a
machine comes in thousands of combinations, many of which cannot be built. Without a configurator,
customers fill in a request form and wait for a quote — and the quote is often wrong.

**CBX turns the product into a guided conversation.** A product is a set of pages with questions;
rules decide which answers fit together; calculations work out the price, the weight and even the parts
list. The customer sees a live price and a picture that follows their choices, and the order arrives
exactly as configured — with the parts production needs.

**Most configured products are sold business to business, so CBX does B2B properly.** Business
customers buy as companies, with buyers, approvers and spending limits. Prices follow the customer:
net or gross, hidden, or "on request" until a quote releases them. Dealers sell from inside the store
with their own prices and commission, and regional sales managers look after them on a world map.

**And it is ready for buyers that are not people at a browser.** A customer's own AI assistant can
browse, configure, quote and order through a standard interface (MCP), within limits the customer
sets; purchasing systems punch out into the shop over OCI or cXML and send their purchase orders
back (four systems end to end, two more for the cart); and the store's own AI advisor
helps visitors choose — and records what they asked for that the store could not yet offer.

**It runs inside Joomla, WordPress or Magento 2, and in your own Laravel or Symfony application**, looks like
the admin it lives in, speaks twenty
languages, and keeps a store's own customizations safe across updates. Integrators get a REST API,
webhooks and a command-line suite.

---

## What the licence includes

Everything is part of the **base licence** except three **add-ons**. Each add-on can be tried free for
4 weeks; when one ends nothing is deleted (see the admin guide's *Your licence and add-ons*).

| Licence | What it adds |
|---|---|
| **Base** | The configurator, the shop, quotes and orders with the deal pipeline, company accounts with approvals, payments, shipping, documents, 20 languages, site search, the command line for deployment and operations. One live domain plus three test domains. No API, no webhooks. |
| **Sales partner portal** (add-on) | Sales partners with their own area, commission and partner pricing, regional sales managers, territories and the map. |
| **AI agents, procurement and API** (add-on) | The store's REST API and webhooks, the AI assistant and conversation insights, the MCP server and authoring assistant with the agent activity log, translating the catalogue with AI, customers' own AI agents, purchasing systems (PunchOut, purchase orders), AI checkout platforms, API keys and webhooks for customers. |
| **Bill of materials** (add-on) | Materials lists per product, parts from the ERP, the materials of every order and the production sheet, the hand-over to the ERP. Its API and webhook events also need *AI agents, procurement and API*. |

In the feature map below, a feature of an add-on says so after its line.

## Feature map

The main features are marked ★.

### Configurator

| Feature | In one line |
|---|---|
| ★ [The product configurator](product-configurator.md) | Customers build the exact product step by step, with rules, live price and a live picture |
| [Configurator & storefront: what's new](latest/configurator-and-storefront.md) | Product media gallery, "from" prices, a configurator for signed-in customers only, headless configuration |
| [Site search](latest/site-search.md) | Products found by the website's own search box — even by the name of an option |

### Pricing & rules

| Feature | In one line |
|---|---|
| ★ [The product configurator](product-configurator.md#what-the-store-team-gets) | A visual rule editor and three ways to calculate prices — formula, code, price matrix |
| [Prices & tax display](latest/prices-and-tax-display.md) | Net or gross by customer group, the tax rate next to every amount, EU VAT by the document's addresses, documents in the customer's currency, prices on request |
| [Materials lists](latest/materials-lists.md) | Every configured order arrives with its parts list, synced with the ERP *(add-on: Bill of materials)* |

### Commerce & B2B

| Feature | In one line |
|---|---|
| ★ [Sales partners](latest/sales-partners.md) | Dealers quote and sell your products from inside your store, with commission, territories and a map *(add-on: Sales partner portal)* |
| ★ [Companies (B2B accounts)](latest/b2b-companies.md) | Business customers buy as companies, with roles, spending limits and approvals |
| [Accounts & sign-in](latest/accounts-and-sign-in.md) | A sign-in page and modal, a second sign-in step and passkeys, invitations with a one-time link, customer and partner areas |
| [Payments & commerce](latest/payments-and-commerce.md) | Quotes that become orders; fourteen bundled payment providers |
| [Shipping](latest/shipping.md) | Carriers' live prices in the checkout, a screen to pack orders and print labels and papers, every parcel with its status |
| [Documents & branding](latest/documents-and-branding.md) | Your logo and details on every e-mail and every A4 PDF; the configuration code on each line |

### AI & agents

| Feature | In one line |
|---|---|
| ★ [The AI assistant](latest/ai-assistant.md) | An advisor beside the configurator that makes selections and helps through the checkout and the quote request, and a product finder on product lists *(add-on: AI agents, procurement and API)* |
| ★ [The agentic storefront](latest/agentic-storefront.md) | Customers shop through their own AI assistant, at their own prices, with consent they control *(add-on: AI agents, procurement and API)* |
| ★ [Agentic procurement](latest/agentic-procurement.md) | Assistants and purchasing systems quote and order within mandates; four purchasing systems end to end (SAP Ariba, Coupa, Oracle, Dynamics 365) via cXML PunchOut and purchase orders, PunchOut for SAP S/4HANA and Jaggaer *(add-on: AI agents, procurement and API)* |
| [Build a product in the shop](latest/ai-back-office.md#build-a-product-in-the-shop-on-the-real-page) | Describe a product, watch it grow on the shop's own page, release it when it is ready *(add-on: AI agents, procurement and API)* |
| [AI translations](latest/translations.md) | The catalogue translated into a language you add, checked in the shop before customers see it *(add-on: AI agents, procurement and API)* |
| [The MCP server](latest/mcp-server.md) | An AI assistant builds products, rules and calculations in the back office *(add-on: AI agents, procurement and API)* |

### Operations & integration

| Feature | In one line |
|---|---|
| [The admin](latest/admin-experience.md) | A back office that looks like the host's own, a setup assistant, Settings in eight sections, a dashboard with a setup checklist, help on every screen |
| [Catalog operations](latest/catalog-operations.md) | Move a product with all its logic between sites; copy and delete whole products safely |
| [The HTTP API](latest/http-api.md) | A REST API over the whole store, described by OpenAPI 3.1, with scoped API keys *(add-on: AI agents, procurement and API)* |
| [Webhooks](latest/webhooks.md) | Signed events to other systems the moment something happens, retried until delivered *(add-on: AI agents, procurement and API)* |
| [The CLI](latest/cli.md) | A command-line suite for deploys and automation, the same on all three hosts |

### Platforms

| Feature | In one line |
|---|---|
| [Platforms & languages](platforms-and-languages.md) | One application inside Joomla, WordPress, Magento 2, Laravel or Symfony; twenty interface languages |
| [Platform & extensibility](latest/platform-and-extensibility.md) | Services you can replace one class at a time, a check for customizations before an update, generated types and the extension points |
| [The customization layer](customization-layer.md) | Client-specific code in one folder that updates never touch |

---

## Glossary — CBX terms in customer language

| Term | What it means |
|---|---|
| **Product** | Something you sell. A *configurable* product has a configurator; a simple one is just added to the cart. |
| **Configurator** | The step-by-step tool where a customer chooses the options of a product and sees the price. |
| **Page** | One step of the configurator (for example "Frame", "Worktop", "Accessories"). |
| **Question** | One choice the customer makes on a page ("Which frame?"), shown as buttons, images, a dropdown, a slider, a text field, an upload and so on. |
| **Answer** | One option of a question ("Steel"), with its own price, picture and description. |
| **Rule** | A condition that decides whether a question or answer is available ("only with the steel frame"). Unavailable options are hidden or greyed out. |
| **Calculation** | A formula, price table (matrix) or short expression that works out a price, weight or limit from the customer's choices. |
| **Configuration** | The set of choices a customer made for one product. It can be saved, changed again, quoted and ordered. |
| **Configuration code** | A short code built from the choices (for example `CT-OAK-ABS-BLK-900`) that identifies a configuration on documents and in other systems. |
| **Product list** | A catalog page on the storefront listing products. |
| **Detail pane** | A tab of extra information on a product page (specifications, delivery). |
| **Customer group** | A class of customers (for example consumers and trade) with its own prices, net or gross display, discounts and permissions. |
| **Quote** | A priced offer for one or more configurations, as a page and a PDF. It can be accepted and becomes an order. |
| **Prices on request** | The store shows no prices; with manual pricing the customer receives them with a quote, once your staff set them. |
| **Order** | A purchase. It keeps the configuration, prices and tax rates exactly as they were when it was placed. |
| **Carrier** | The company that brings the parcel (for example USPS), or a service such as Sendcloud that reaches several of them. |
| **Dispatch** | The back-office screen that lists the orders to ship: pack them, print labels and papers, hand them over. |
| **Commerce** | The quote-and-order module for business selling: quotes, orders, companies, sales partners. Switched on per store. |
| **Company** | A business customer as one account, with several people in it. |
| **Buyer / Approver / Administrator** | The roles of people in a company: a buyer orders within a limit, an approver decides on orders above it, an administrator also manages the people. |
| **Spending limit (mandate)** | How much a person — or an AI assistant acting for them — may order per order and per month before an approver has to decide. |
| **Sales partner** | A dealer, agent or reseller that sells your products to its own customers from inside your store. |
| **Partner area / customer area** | The pages on the storefront where partners and customers find their quotes, orders, customers or company. |
| **Commission / overage** | What a sales partner earns: a percentage of the sale, or a share of what it sells above your price. |
| **Regional sales manager** | A member of your staff who looks after a set of sales partners. |
| **Sales territory** | The countries or regions a sales partner sells in, shown on a world map. |
| **Materials list** | The parts a configuration is built from, worked out automatically and attached to every order. |
| **AI advisor / product finder** | The store's own AI assistant: beside the configurator it advises and makes selections; on product lists it finds the right product. |
| **Agentic storefront** | The way a customer's own AI assistant shops the store, through a standard interface. |
| **MCP (Model Context Protocol)** | The open standard through which AI assistants use tools. CBX offers MCP for shopping and for back-office work. |
| **PunchOut (OCI, cXML)** | The standard way a company's purchasing system opens a supplier's shop and takes the filled cart back as a requisition; the purchase order follows from the purchasing system. |
| **Webhook** | A message the store sends to another system when something happens (an order placed, a quote accepted). |
| **API key** | A credential that lets another system use the store's API, limited to the areas it needs. |
| **Customization layer** | The folder where a store's own code and design changes live, safe from updates. |
