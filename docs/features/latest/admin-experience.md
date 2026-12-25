---
sidebar_label: "The admin"
sidebar_position: 3
description: "What's new in the CBX back office — it looks like the host's own admin (Joomla done, WordPress and Magento in draft), in light and dark, with its menu in the host's sidebar, a setup assistant, Settings in eight sections, folded list filters, rules shown as icons, grouped forms, reworked rule and formula editors, a dashboard with a store setup checklist and a Commerce panel, times in the reader's own zone, on-screen help, and new screens."
---

# Latest features: the admin

**The back office now looks like the admin it lives in, and got a lot of small repairs and a few whole
new screens.** The look is the visible part — on Joomla, CBX is styled as Joomla's own back office, in
light and dark, with its menu in Joomla's sidebar. Most of the rest is the kind of thing nobody puts
on a feature list and everybody notices on day two: a list whose filters are out of the way, a form
that saves the same way everywhere, a refusal that explains itself, help that is already on the screen.

← [Back to Latest features](README.md)

## At a glance

**Value:** A back office your team already knows how to use — it looks and behaves like the admin of
the website it runs in.

**For:** merchant (store owners and back-office staff) · agencies handing a store to a client.

**Problem it solves:** A plugin with its own look inside a website's admin is a second program to
learn. Long forms, cluttered lists and silent errors cost time every day.

**Key benefits:**
- On Joomla, CBX looks like Joomla's own admin, in light and dark, with its menu in Joomla's sidebar.
- Lists stay readable: filters folded away, rules shown as icons, drag-and-drop ordering.
- Long forms read as a handful of headings — every field sits in a named, collapsible group.
- A dashboard that opens with the store's figures and health checks, a checklist of what is not set
  up yet and, with Commerce on, quotes and orders at a glance.
- A setup assistant that asks what the store will use and goes through only what that needs.
- Settings in eight sections; settings of features that are off stay out of the way.
- Every date and time in the reader's own time zone.
- Help for every screen, on the screen.

**Proof points:**
- **Every backend list and form has its own help note**, written from the shipped Admin Guide, and a
  store can extend or replace it. → [On-screen help](../../customization/com_configbox_help_customization.md)
- **Store at a glance:** orders and net order value of the last 30 days against the 30 before, and
  carts, quotes and orders per week over twelve weeks. → [Check the dashboard](../../admin-guide/getting-started/check-the-dashboard.md)
- **A refused delete says why** ("linked with these records") instead of failing silently.
- **Rules are checked when they are saved**, not when a customer meets them.
- **A setup step changes only what it shows**: saving a step of the setup assistant leaves every other
  setting exactly as it was. → [Set up the store](../../admin-guide/getting-started/run-the-setup-wizard.md)

**What sets it apart:**
- One application with one set of screens on three hosts; only the skin differs per host.
- Dark mode follows the host admin's own setting — nothing to configure.
- The menu is one definition for every host, so a customization adds its screens once for all three.

**Platforms:** Joomla: native look done and reviewed · WordPress: the CBX menu sits in the WordPress
admin menu; the skin is a draft, not reviewed · Magento 2: the CBX menu and product tree sit in
Magento's own flyout menu (since 2026-12-12); the skin is being brought to the Joomla level. The
screens and behaviour are the same on all three.

**Visuals:**
- [The dashboard inside the Joomla admin](../../admin-guide/getting-started/img/dashboard.webp) — dark version too
- [The CBX menu and product tree in Joomla's sidebar](../../admin-guide/getting-started/img/joomla-sidebar-cbx.webp) — dark version too
- [A list with its filters opened](../../admin-guide/getting-started/img/list-filters.webp) — dark version too
- [A form with collapsible groups](img/admin-form-groups.webp) — dark version too
- [The rule editor](img/admin-rule-editor.webp) — dark version too
- [The Commerce panel on the dashboard](../../admin-guide/getting-started/img/dashboard-commerce.webp)
- [The setup assistant: what will the store use?](../../admin-guide/getting-started/img/setup-assistant-features.webp) — dark version too
- [A setup assistant step: how quotes get their prices](../../admin-guide/getting-started/img/setup-assistant-fields-quotes.webp) — dark version too

---

## It looks like the back office it lives in

**What it is.** CBX runs inside Joomla, WordPress or Magento 2, and its back office is meant to look
like the host's own: the same screens and the same behaviour everywhere, with the host's buttons,
form fields, tables, type and colours. A store admin who knows the host's admin should not feel they
have left it when they open CBX.

**Who it is for.** The people who work in the back office every day — and agencies who hand a store
over to a client and do not want to explain a second user interface.

![The CBX dashboard inside the Joomla admin, in Joomla's own look](../../admin-guide/getting-started/img/dashboard.webp)

**Where it stands, per host — stated plainly:**

| Host | State |
|---|---|
| **Joomla** (Atum admin template) | **Done.** The native look is finished and reviewed, in light and dark. |
| **WordPress** | **Draft.** The CBX menu sits in the WordPress admin menu; the skin has not been reviewed on a live WordPress admin yet. |
| **Magento 2** | **In progress.** The CBX menu, product tree included, sits in Magento's own flyout menu and the screen has no menu column of its own (since 2026-12-12); the skin is being brought to the Joomla level. |

Everything else in this article that is not marked *Joomla* is shared code and works on all three
hosts — the lists, the forms, the editors and the dashboard are the same application everywhere; only
the skin is per host. (Those shared changes were reviewed on Joomla; on WordPress and Magento they
are live but have not had the same visual review.)

**How it works.** One stylesheet per host maps CBX's own design tokens onto the host's values and
restyles the toolbar, buttons, menu, tables, field groups and editors. No markup differs per host, so
a customization written for one host's back office works on the others.

- [Host stylesheets and the native skins](../../technical/com_configbox_host_stylesheets.md#3a-native-skins--nativecss)
- [Admin Guide: log in and find CBX](../../admin-guide/getting-started/log-in-and-find-cbx.md)

## The menu sits in the host's sidebar (Joomla)

On Joomla, the CBX menu — the **product tree** included — sits in Joomla's own admin sidebar, under
**Components › CBX**, instead of in a column of its own beside the content. The sidebar is wider on
CBX screens so the tree has room, the current screen is highlighted, and its group opens by itself.

![The CBX menu with the product tree inside Joomla's admin sidebar](../../admin-guide/getting-started/img/joomla-sidebar-cbx.webp)

A switch brings the column back: the option **ConfigBox menu in the admin sidebar** of the plugin
**System - ConfigBox**. On Magento the menu sits in Magento's own flyout; on WordPress in the
WordPress admin menu.

The menu itself is now **one definition for every host**, which is also what lets a customization add
its own screens to it — once, for all three — through an event rather than by editing a template.

- [Add your screens to the back-office menu](../../customization/com_configbox_events_and_observers.md)
- [The Joomla platform guide](../../platform/joomla/com_configbox_joomla_platform_guide.md)

## Lists you can read at a glance

Every list screen in the back office got the same set of improvements:

- **A Filters button.** Filters are folded away until you need them; the button shows when a filter
  is in use, and each list remembers whether you left its filters open.
- **Rules as icons.** Where a record carries a rule (a question that only shows under a condition, an
  answer that is only available with another), the list shows an icon with the rule's text as a
  tooltip; an eye on a row or in the column heading shows the texts in full. Rows without a rule
  stay empty, so the exceptions stand out.
- **Drag to reorder.** The ordering column is a grip; it is dimmed while the list is sorted by another
  column and says how to get back to the set order.
- **Less noise.** The ID number is hidden unless it is the link that opens the record, and columns
  drop out on a narrow screen instead of forcing a sideways scroll.
- **Filters say what they do.** The choice that shows everything reads *Status: all* (not "No Status
  filter").
- **Change many at once.** On **Companies** and **All customers**, tick rows and **Set customer
  group**, **Add to website group** or **Remove from website group**; the list says how many changed
  and why any were skipped. → [Bulk group assignment, technically](../../technical/com_configbox_bulk_group_assignment.md)

![A list with its filters opened from the Filters button](../../admin-guide/getting-started/img/list-filters.webp)

- [A tour of the admin screens](../../admin-guide/getting-started/the-admin-screens.md)

## Forms in groups

Every field in every form sits in a named, collapsible group, so a long form — a product, a question,
the settings — reads as a handful of headings rather than a wall of fields. On the Commerce screens,
a quote or an order is grouped as **The quote** / **The order**, **Addresses** and **Amounts**.

![A form with its fields in collapsible groups](img/admin-form-groups.webp)

Everything that folds shows that it does before the click: a chevron at the start of the heading that
turns when it opens, and where a panel holds settings, **Show settings** / **Hide settings**. The
toggles are buttons, so they work with the keyboard and a screen reader.

Where a setting can be made in more than one place — store, customer group, company, customer — the
field says which value applies and where it comes from.
→ [Which setting applies](../../admin-guide/commerce/which-setting-applies.md)

## Settings in eight sections

The Settings screen reads as eight sections, each with a heading and one line saying what is in it:
**Store basics**, **Configurator and catalog**, **Quotes and prices**, **Checkout and payments**,
**Customers and sales partners**, **AI assistants**, **Connections and tracking** and **Licence and
maintenance**. Settings of a feature that is switched off — invoicing, reviews, the conversation
journal, sales partners, direct customers, customers' AI agents and others — are hidden, with a
one-line note where the switch is; with Commerce off its sections say so and link to the switch. A
link to a group opens it and scrolls it into view. Some names changed on the way: **Licence key**,
**Countries and regions** (was Geography), and Customer Groups sit under *Customers and sales
partners*.

- [Admin Guide: tour the Settings sections](../../admin-guide/settings/tour-the-settings-sections.md)
- [The Settings screen, technically](../../technical/com_configbox_settings_screen.md)

### Where a visitor is

- **Five geolocation services to choose from**: MaxMind's database file on the server, MaxMind's web service, IPinfo,
  IP2Location.io or Cloudflare. Only the chosen one's settings show, and **Try it** checks them before saving.
- **MaxMind's file by upload or download** from the Settings, with its date and a warning when it is out of date. No more FTP.
- The checkout starts with the visitor's country and state. A developer can
  [add another service](../../customization/com_configbox_geolocation_providers.md).
  → [Locate visitors by IP address](../../admin-guide/settings/locate-visitors-by-ip-address.md)

## Times in the reader's own time zone

Every date and time is stored in UTC and shown in the zone of whoever reads it: a customer's own
setting, else their billing address's state or country, else the browser, else the store's default;
staff see their site account's zone or their browser's. E-mails and quote PDFs use the recipient's
zone and name it. Customers choose a zone when they register and on their area's **Your time zone**
card; countries and states carry a zone of their own.

- [Admin Guide: set the time zones](../../admin-guide/settings/set-the-time-zones.md)
- [Time zones, technically](../../technical/com_configbox_time_zones.md)

## Rule and formula editors

The editors where an admin builds a condition ("show this question only when…") or a price formula
were reworked:

- They take the **whole window**, and only the content scrolls.
- **Operators and brackets are colour-coded** (in light and in dark), and a hint says that the operator
  inside a condition can be clicked to change it.
- **A dropped term stays where it was dropped**, an emptied canvas shows its hint again, and a
  question that has nothing to offer the formula says so.

![The rule editor: a condition built from a question, an operator and an answer](img/admin-rule-editor.webp)

- [Build a rule](../../admin-guide/rules/build-a-rule.md) ·
  [build a calculation](../../admin-guide/pricing/build-a-calculation.md)

## A dashboard that shows the store

The dashboard opens with **Store at a glance**: orders and net order value of the last 30 days against
the 30 days before, open customers, published products, and a chart of carts, quotations and orders
per week over the last twelve weeks. Below it, the health checks as before, and the newest five news
items with the older ones folded behind **Show older news**. With sales partners in use, a card lists
the **account requests** that wait for a decision.

- **Store setup** — a checklist card of what the store should have and has not: a sales address, who
  is told about requests, the website groups for customers, partners and staff, the menu items for
  the customer and partner areas, and more. Items are marked Important or Recommended, many have a
  one-click fix, and any can be ignored (and shown again).
- **Commerce** — with Commerce on, a full-width panel replaces *Recent orders*: a tile per quote and
  order status with count and value, each opening the list filtered to exactly those; a trend over 30
  days, 12 weeks or 12 months (order value, orders, quotes, the share that became orders — own sales
  and through sales partners, against the period before); and the latest quotes and orders. A
  regional sales manager gets the same panel on **My sales partners**, narrowed to their partners.

![The Commerce panel on the dashboard](../../admin-guide/getting-started/img/dashboard-commerce.webp)

- [Admin Guide: read the dashboard](../../admin-guide/getting-started/check-the-dashboard.md) ·
  [set up the store: the checklist](../../admin-guide/getting-started/set-up-the-store-the-checklist.md)
- [The Commerce panel, technically](../../technical/com_configbox_commerce_dashboard.md) ·
  [the setup checklist, technically](../../technical/com_configbox_setup_checklist.md)

## Order lines with their details

In an order, every line that has selections, a description or a picture has a **Details** button: the
picture, the SKU and what was chosen, as it was frozen when the order was placed.

- [Admin Guide: process an order](../../admin-guide/orders/process-an-order.md)

## Dark mode, and one button family

The CBX backend follows the host admin's **light / dark / auto** preference — menus, forms, lists, the
calculation and rule editors, the dropdowns. Nothing to configure inside CBX; it reads the admin
template's own choice, and on hosts whose template does not announce it, the resolved scheme is stamped
on each view so `prefers-color-scheme` still works.

- [What operators see](../../migration-to-cb4/whats-new-for-operators.md)
- [Host-adaptation stylesheets — how CBX blends into three different admin chromes](../../technical/com_configbox_host_stylesheets.md)
- [The `data-bs-theme` stamp, and where it is and is not emitted](../../technical/com_configbox_kenedo_view.md#51-the-wrapper-carries-the-manifest--getviewattributes-906)

## The help is on the screen, and it is yours to change

Every backend list and form carries a short note in a help drawer, written from the shipping Admin
Guide rather than maintained separately. On a customized install that would be worse than nothing — so
the notes are extensible: append to any screen's note, add your own articles in a **Customizations**
section, or shadow a shipped article entirely, all from the upgrade-safe customization layer.

- [On-screen help: amend, extend or shadow it](../../customization/com_configbox_help_customization.md)
- [A tour of the admin screens](../../admin-guide/getting-started/the-admin-screens.md)

## One way to save, and refusals that say why

Every base admin task — store, delete, copy, publish, reorder — now authorizes, delegates to the model,
purges the cache and answers with **one typed JSON envelope**. The `ajax*` variants that existed only to
force the JSON branch are deprecated aliases; no task renders a list any more. The practical effect is
that a refusal carries its reason: deleting a record something else still points at returns
`409 RECORD_IN_USE` **with the model's own "linked with these records" explanation**, instead of a
silent failure or a generic error.

- [Every base task, its parameters and its exact responses](../../technical/com_configbox_kenedo_controller.md#6-the-rest-of-the-task-catalog)
- [The response envelope contract](../../technical/com_configbox_api_contract.md)

## New screens

### API keys

Minting, listing and revoking the API keys (bearer tokens) that authenticate the HTTP API is an admin
screen under **Automation → API Keys**, with per-key scopes and expiry — you do not need shell access to give an integration a key, and you do not
need to hand out a superuser account either.

- [Admin Guide: manage API keys](../../admin-guide/settings/manage-api-tokens.md) ·
  [what the keys authorize](http-api.md)

### Product transfer

Export a product — its pages, questions, answers, detail panes, rules, calculations and images — as a
package, and import it into another install. The screen validates a package **before anything is
written**: blockers stop the import, warnings are shown for the operator to acknowledge.

- [Admin Guide: move products between sites](../../admin-guide/products/move-products-between-sites.md)
- [The package format, both import modes, and what is validated](../../technical/com_configbox_product_transfer.md#5-validation-runs-before-anything-is-written)

### The payment ledger

A filterable list of every payment (state, provider, test mode, date, order number), each row opening a
detail view with the **full event timeline**, the provider's references, and the actions an operator
actually needs: mark settled, mark failed, add a note, check with the provider. A refused transition
shows its reason rather than dressing up as success. Alongside it: a payment-methods form that leads
with the provider and swaps its configuration fields live, and a recent-events view for when a webhook
misbehaves. Payment methods, shipping and countries are set up once, so they are lists inside
**Settings** rather than menu entries of their own.

- [Admin surfaces, and how provider secrets are stored](../../technical/com_configbox_payments.md#8-admin-surfaces)
- [Admin Guide: track payments](../../admin-guide/orders/track-payments.md) ·
  [set up payment methods](../../admin-guide/commerce/set-up-payment-methods.md) ·
  [choose a provider](../../admin-guide/commerce/payment-providers.md)

### The assistant's conversations and its reports

If the store runs the [AI assistant](ai-assistant.md), the admin reads what visitors asked it: one row per
conversation with how far the visitor got – asked, configured, in the cart, on to checkout or quote – and what
went wrong. The page of a conversation tells what the visitor chose, what the assistant chose, what was not possible and
why, and links the quote and the order that came out of it. Every filter updates the list in place, with Back and
Forward restoring it. What the conversations teach becomes recommendations.

- [Read the conversations](../../admin-guide/ai-assistant/read-the-conversation-journal.md)
- [Work the wishlist](../../admin-guide/ai-assistant/work-the-wishlist.md) ·
  [work on recommendations](../../admin-guide/ai-assistant/send-recommendations-to-your-team.md) ·
  [decide who acts on them](../../admin-guide/ai-assistant/decide-who-acts-on-recommendations.md)

### Companies, account requests and sales territories

With Commerce switched on, the menu gains a **Commerce** group: quotes and orders, payments,
**Companies**, **Account requests** (with a count while somebody waits), **Sales territories** — a
world map of who sells where — **Regional sales managers** and **All customers**.

- [Sales partners](sales-partners.md) · [companies and B2B accounts](b2b-companies.md)
- [Admin Guide: work with sales partners](../../admin-guide/commerce/work-with-sales-partners.md)

### Webhooks

A screen to name a URL, pick the events and watch the deliveries, with a test button and a retry.

- [Webhooks](webhooks.md) · [Admin Guide: connect webhooks](../../admin-guide/settings/connect-webhooks.md)

## Deleting a product is a first-class operation

A product is a graph, so deleting one is too. The admin deletes the product **and** its pages,
questions, answers, detail panes, examples, its own calculations and their translations and files —
behind a typed confirmation, and refused outright if anything outside the product still needs one of
those records. A calculation that belongs to no product, or is used by another one, is left alone.
Products referenced by past orders should be retired rather than deleted, and the guide says so.

- [Admin Guide: copy and retire products](../../admin-guide/products/copy-and-retire-products.md)
- [What travels on a copy, and what a child list can opt out of](../../technical/property-types/childentries.md)
- [The same operation as a tool: `cbx_delete_product_deep`](mcp-server.md)

## Setup, health and the recurring jobs

- [Set up the store](../../admin-guide/getting-started/run-the-setup-wizard.md) — one **setup
  assistant** in six phases (from CBX 4.1.0; 4.0.x has the earlier one in two parts): **Your store**,
  **Legal and tax**, **Selling**, **Customers and partners**, **AI** and **Go live**. It opens by itself
  the first time CBX is opened, starting with an optional AI helper that explains each step and drafts
  a first version of the legal texts. *What will you use?* — an online shop, quotes for business
  customers, sales partners, company accounts, the AI assistant, customers' AI agents, purchasing
  systems, a bill of materials — decides which steps follow, and *Your country and the law* which legal
  and tax steps. The steps of *Your store* are required, *Payment and shipping* when the store sells
  online, and the store is ready to sell once the legal texts its checkout shows are written; everything
  else can be **set up later**. Each step says in one line what it is for, works on its own page
  (other screens open in a panel beside it) and shows live whether it is *Done* or what is missing.
  Where a step needs a person (who decides requests, who prices quotes) it asks **You**, **Somebody
  else**, **Keep as it is** or **Decide later**. After an update the welcome lists the steps that are
  new. It opens again from the menu or the dashboard's **Store setup** card; unticking a feature
  switches nothing off. Step by step:
  [the setup assistant, step by step](../../admin-guide/getting-started/setup-assistant-step-by-step.md).
  → [The setup assistant, technically](../../technical/com_configbox_setup_assistant.md)
- [Fill a demo store](../../admin-guide/getting-started/fill-a-demo-store.md) — the Fjordholm sample
  store: a workshop range, sales partners in every region with their managers, customers in several
  countries and currencies, and quotes and orders in every state.
- [The dashboard is a health check](../../admin-guide/getting-started/check-the-dashboard.md) — the
  first place to look, including whether the database is on the charset CBX expects.
- [Schedule the recurring scripts](../../admin-guide/getting-started/schedule-the-recurring-scripts.md)
  — the jobs that want a cron entry, now that several of them exist ([see the CLI](cli.md)).

## Authoring rules and prices

The rule editor validates a rule **when it is saved**, rather than letting a broken condition sit in the
catalog until a customer meets it; calculations come in three forms (formula, code expression, matrix
lookup) and each has a guide with worked examples.

- [Build a rule](../../admin-guide/rules/build-a-rule.md) ·
  [rule recipes](../../admin-guide/rules/rule-recipes.md) ·
  [control what happens on change](../../admin-guide/rules/control-what-happens-on-change.md)
- [Build a calculation](../../admin-guide/pricing/build-a-calculation.md) ·
  [price with a matrix](../../admin-guide/pricing/price-with-a-matrix.md) ·
  [write a code expression](../../admin-guide/pricing/write-a-code-expression.md) ·
  [recurring pricing](../../admin-guide/pricing/recurring-pricing.md)

---

*Next: [the HTTP API](http-api.md) · [the CLI](cli.md) ·
[back to Latest features](README.md)*
