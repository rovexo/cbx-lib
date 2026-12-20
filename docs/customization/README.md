---
description: "What you can change in CBX and how deep it goes: templates and texts, question types, rule conditions and formula terms, fields and screens, events, payment methods, AI tools and CLI commands. Each with its own guide, all upgrade-safe."
---

# Customize CBX without forking it

Every store has something no standard product covers: a price that comes from the ERP, a question
type nobody else needs, a screen in a fixed layout. CBX has a **customization layer** built for
exactly that. Your code sits beside the product, not inside it, and stays yours through every update.

Every guide states its contract exactly (where the file goes, what it must be called, what it
receives), names the traps, and works through an example. The
**[overview & extension-point map](com_configbox_customization_overview.md)** puts all of them on one
page, with the resolution rule and a decision guide that starts from the smallest mechanism.

## Ask an AI first: this documentation is an MCP server

> **The quickest way into any customization is to ask.** This whole documentation is a public
> **MCP server**. Connect your coding agent or chat assistant once, then ask your detail question
> in your own words: *"Which mechanism adds a customs tariff number to products, and which files
> do I write?"* It searches these guides, reads the right ones in full and answers from the
> documented contracts: file names, class names, method signatures and the traps. No sign-in, no
> API key, no cost.
>
> ```text
> https://docs.cbx-configurator.com/api/mcp
> ```
>
> In Claude Code, one command in any project:
>
> ```bash
> claude mcp add --transport http cbx-docs https://docs.cbx-configurator.com/api/mcp
> ```
>
> Chat apps and other MCP clients: [Use these docs from your AI agent](https://docs.cbx-configurator.com/ai-agents).

### What a coding agent works from

A coding agent such as Claude Code does not have to reverse-engineer CBX before it writes a line.
Three sources give it the whole picture, so it starts with the right mechanism and writes small,
upgrade-safe code instead of spending its time analysing the core:

| Source | What the agent gets from it |
|---|---|
| **This documentation, over MCP** | Answers to detail questions, searched across every guide and reference page of the current version. |
| **The `docs/` folder in the package** | The same guides as plain text. They ship inside the CBX component of every installation, so they match the installed version exactly and need no network. On Joomla the folder is `components/com_configbox/docs/`, on WordPress `wp-content/plugins/configbox/app/docs/`. |
| **Your store's own MCP server** | What this installation *is* and what it has already been customized with, across every extension point (`cbx_describe_install`, `cbx_describe_customization`). It comes with the *AI agents, procurement and API* add-on; see [Connect your own AI assistant](../admin-guide/ai-assistant/connect-your-own-ai-assistant.md). |

With those three, little is left for the agent to work out on its own: it reads the
[decision guide](com_configbox_customization_overview.md#4-decision-guide--pick-the-smallest-mechanism),
picks the lightest mechanism, writes the file where CBX looks for it, and checks the result against
the store. To put your agent on that route from the first prompt, add a few lines to your
project's `CLAUDE.md` (or `AGENTS.md`):

```markdown
## CBX
- CBX documents itself: the component's `docs/` folder (exactly the installed version) and the
  `cbx-docs` MCP server. Read them before reading core code.
- Customizations go into the customization directory only, never into core files. Start with
  `docs/customization/README.md` and the decision guide in the customization overview.
- Before changing anything, ask the store's MCP server what is already customized
  (`cbx_describe_customization`).
```

## Design your own storefront

Most stores want the shop to look like their own brand, and some want it to work differently too.
The storefront section describes **every screen a shopper can reach**, written so that a designer,
an AI design tool such as Claude Design, and a coding agent can each take it from there without
reading core code or clicking through a demo store.

> **For the next CBX 4 release.** The storefront section describes the storefront that comes with
> the next CBX 4 release; on CBX 4.0.x several screens look different.

**Start at [Designing a custom storefront](storefront/README.md).** It has the way of working, from
the questions to ask about the store through to handing the design to code, and links everything
else:

- **One page per screen.** There are eleven, from the product list and the configurator to the cart,
  both checkouts, the quote and order pages and the customer and sales partner areas. Each page has
  the same headings: what the screen is for and where it is reached from, pictures in light and
  dark, wide and on a phone, every part on it, what every control does, how the screen connects to
  others, its variants, states and messages (in their exact words), the phone layout, the data
  behind it, and the settings that change it. Each page ends with the technical details: the view
  and its templates, root element and classes, stylesheets, scripts, requests and text keys.
- **[The flows](storefront/flows.md).** Every user story as a diagram, one row per variant, with
  each screen linked to its page. The flows show what comes before and after the screen you design.
- **[What decides a screen's variant](../functional/com_configbox_storefront_screens.md).** The
  five things that change most screens: the Commerce mode, the price state, the visitor, net or
  gross, and whether the visitor is signed in.
- **[The storefront design guide](com_configbox_storefront_design.md).** The rules every screen
  follows: tokens for colour, type and shape, light and dark, states, icons, how the copy reads,
  the component classes, and a checklist.

**For a design tool.** Give it the overview's address, or the plain-text version an agent reads
best, and ask it to follow the links:
`https://docs.cbx-configurator.com/docs/customization/storefront/index.md`. Every page is also
listed in [`llms.txt`](https://docs.cbx-configurator.com/llms.txt), and the MCP server above
searches and reads them all.

**For a coding agent.** Every screen is customizable with the methods below: template overrides,
your own CSS on the `--cb-*` tokens, AMD scripts hooked to stable classes and
events, text overrides, and model and view overrides for the data. Each screen page names its
files and links the guides a coding agent needs under "Where a coding agent looks".

**On Magento** the product page is Magento's: to place CBX's "Add to a quote" and the sentence elsewhere on
it, read [Moving CBX's buttons on the product page](../platform/magento2/com_configbox_magento2_platform_guide.md#moving-cbxs-buttons-on-the-product-page)
(layout XML, a theme template, CSS, and what stays on the CBX side).

## What you can extend

Nearly everything, each with its own guide. Pick an area.

### Look and wording

Change what customers and staff see, without touching how it works.

| You want to … | How | Guide |
|---|---|---|
| Reword any label or message | One text file per language overrides any interface text CBX displays. No code. | [Language overrides](com_configbox_language_overrides.md) |
| Change the layout of a screen | Put a template with the same name beside the standard one and yours is used, in the store and in the back office. | [Views & templates](com_configbox_overriding_views_and_templates.md) |
| Design a custom storefront | Start here: every screen with its parts, variants, states, messages, phone layout and settings, the user story flows, and how to work. | [Designing a custom storefront](storefront/README.md) |
| Re-brand or design the storefront | The design rules: what to ask first, how the copy reads, colour, type and shape tokens, states, icons and component classes. One CSS rule changes the accent. | [Storefront design guide](com_configbox_storefront_design.md) |
| Add your own styles and scripts | Your CSS and AMD JavaScript modules are picked up automatically, with no build step. | [Assets & JavaScript](com_configbox_assets_and_amd.md) |
| Rewrite the on-screen help | Append to or replace the help your staff see in the back office, and add articles of your own. | [On-screen help](com_configbox_help_customization.md) |
| E-mails, quotes and PDF documents in your layout | Every mail is framed by one template with the store's logo and details, and the PDFs (quote, order, invoice, slip) draw their pages and header and footer from templates. Override them like any other template. | [E-mails](../technical/com_configbox_emails.md) · [PDF documents](../technical/com_configbox_pdf_documents.md) |
| The order e-mails of a Commerce store | Each mail's body is a template with parts (`commerce2ordermail`: `default`, `store`, `summary`, `lines`, `totals`, `addresses`, `payment`); `onConfigboxCommerceBeforeOrderMail` changes recipients, subject and text or stops a mail; `onConfigboxCommerceOrderCreated` and `onConfigboxCommerceOrderPaid` say when an order exists and when it is paid. | [E-mails](../technical/com_configbox_emails.md#6-commerce-order-e-mails) · [Events](com_configbox_events_and_observers.md) |
| The quote e-mails, and every other Commerce e-mail | The quote mails are templates (`commerce2quotemail`: `requested`, `released`, `declined`, with the parts `facts` and `lines`), changed or stopped by `onConfigboxCommerceBeforeQuoteMail`. The account, sales partner, approval and invitation mails are texts (language overrides) in the one frame, with `onConfigboxCommerceBeforeMail`. | [E-mails](../technical/com_configbox_emails.md#7-commerce-quote-e-mails) · [Events](com_configbox_events_and_observers.md) |

### Questions and rules

Teach the configurator things only your products need.

| You want to … | How | Guide |
|---|---|---|
| A question type of your own | A control nobody else needs. It declares the fields rules and formulas can read, so it can price itself and take part in rules. | [Custom question types](com_configbox_custom_question_types.md) |
| Decide what a selection means | Set the value, the article number on the order line and the validation for a question type. | [Custom question types](com_configbox_custom_question_types.md) |
| Rule conditions of your own | Let a rule depend on stock, the weekday or data from another system. The rule editor offers your conditions next to the built-in ones. | [Custom rule conditions](com_configbox_custom_rule_conditions.md) |
| Question types the AI advisor can operate | Describe your own question type so the advisor, and every headless client, can understand and set it. | [Question types and AI](com_configbox_question_types_and_ai.md) |

### Pricing and materials

Bring your own numbers and your own part logic into calculations.

| You want to … | How | Guide |
|---|---|---|
| Formula terms of your own | A building block that reads an outside figure: an ERP price, an exchange rate, a stock level. The calculation editor offers it next to the built-in terms. | [Custom calc term types](com_configbox_custom_calc_term_types.md) |
| Part logic no table expresses | A materials row kind of your own, such as a run cut into segments or a stair with a riser per step. | [Custom materials row kinds](com_configbox_custom_bom_row_kinds.md) |
| A payment method | Add a payment provider or an offline method as one folder. | [Payment connectors](com_configbox_payment_connectors.md) |

### Data and screens

Store more, show more, and add screens of your own.

| You want to … | How | Guide |
|---|---|---|
| Extra fields on products, orders, customers | Add a field to an existing form and list. Around 28 field types ship with CBX. | [Extending stock models](com_configbox_extending_stock_models.md) |
| Extra fields in the Commerce address forms | Add a field to the address: the Commerce checkout and the customer and partner area ask for it, and quotes and orders keep and print it. | [A field on the address](com_configbox_extending_stock_models.md#45-a-field-on-the-address-the-commerce-checkout-and-the-areas) |
| Extra fields in the classic customer form | The same for the classic checkout, the quotation request and the profile. | [Your own fields in the form](storefront/classic-checkout.md#your-own-fields-in-the-form) |
| A field type of your own | When no shipped field type fits, write one, with its own input, validation and storage. | [Custom properties](com_configbox_custom_properties.md) |
| Whole new screens | Add your own controllers, models and views with their own data and logic. Your own data can take part in the [entity API](../technical/com_configbox_entity_api.md). | [Controllers & models](com_configbox_overriding_controllers_and_models.md) |
| Your entries in the back-office menu | Add your screens to the menu, and remove, rename or reorder the standard entries. | [The back-office menu](com_configbox_admin_menu.md) |
| The quote, order and company screens your staff work on | Replace one section of a screen, or add a line such as an ERP number to a box with an event. | [Quote, order and company screens](com_configbox_back_office_documents.md) |
| The back-office lists, the dashboard's first cards, account request cards, the Recommendations head | A list's own filter panel behind the Filters button, the dashboard's map or classic band, one kind of request card, searchable filters. | [Back-office screens](com_configbox_back_office_screens.md) |
| Other colours on the sales territories map | One CSS rule per partner colour, in the light and the dark scheme. | [Sales territories map](com_configbox_sales_territories_map.md) |

### Events and integrations

React when something happens, and connect the systems around the store.

| You want to … | How | Guide |
|---|---|---|
| React to what happens | Observers for add to cart, checkout, order status changes, tax, delivery and payment options, stored records and more. Purely additive, so the safest way to extend. | [Events & observers](com_configbox_events_and_observers.md) |
| Shape the order workflow | Status events and status codes let you send a placed order to your ERP or start your own process. The guide works through an order webhook. | [Events & observers](com_configbox_events_and_observers.md) |
| Tell other systems without code | Signed, retried webhooks when an order, payment, quote, customer or product changes, set up in the back office. | [Outbound webhooks](../technical/com_configbox_webhooks.md) |
| Make products findable by your data | Put your own fields, such as an article number, into the site search and weight them, or answer searches with a search provider of your own. | [Customizing the site search](com_configbox_site_search_customizing.md); start with [getting started](com_configbox_site_search_getting_started.md), reference: [site search](com_configbox_site_search.md) |

### AI assistants

Extend what the AI advisor and your customers' own agents know and can do.

| You want to … | How | Guide |
|---|---|---|
| Teach the assistants your products | Add sources such as data sheets, certifications or a specification database. | [Product information sources](com_configbox_product_information_sources.md) |
| Give the assistants new abilities | Declare a tool once, such as reserving a date or working on a quote. The advisor and customers' agents can both use it. | [Custom assistant tools](com_configbox_custom_tools.md) |

### Operations

Tools for the people who run and deploy the store.

| You want to … | How | Guide |
|---|---|---|
| Your own command-line commands | Exports, imports and one-off jobs for operators and scheduled tasks. A faulty command cannot affect the standard ones. | [Custom CLI commands](com_configbox_custom_cli_commands.md) |
| Types and schemas that include your fields | One command writes record classes and JSON schemas, your own fields included, and its `--check` fails a deploy when they are out of date. | [Type generation](../technical/com_configbox_type_generation.md) |
| Database changes with your customization | Versioned, idempotent update scripts for the columns and tables your code needs. | [Migrations](../technical/com_configbox_migrations.md) |

### Core behaviour

When nothing else fits, there is still a supported way.

| You want to … | How | Guide |
|---|---|---|
| Change how a standard function behaves | Extend a standard class and change only the one method you need. | [Controllers & models](com_configbox_overriding_controllers_and_models.md) |
| The escape hatch | Replace a framework class or run code at start-up. Supported and documented, with the maintenance cost stated plainly. | [System overrides & boot hooks](com_configbox_system_overrides_and_boot_hooks.md) |

## Why it survives updates

- **Your code has its own place.** Customizations live in one directory that updates never touch.
  You never edit a file that ships with CBX, so an update cannot overwrite your work.
- **One rule to learn.** Put a file where CBX looks for it, name it as the guide says, and CBX picks
  it up. Templates replace, fields and texts merge, observers run alongside.
- **The smallest change that does the job.** A wording change needs no code; a layout change needs
  one template. The [decision guide](com_configbox_customization_overview.md#4-decision-guide--pick-the-smallest-mechanism)
  starts with the lightest mechanism, so you have less to maintain.
- **Its own database updates.** A customization that needs a column or a table brings its own
  versioned update scripts, run by the same command as the product's
  ([migrations](../technical/com_configbox_migrations.md)).
- **Breaking changes are written down.** When an update changes something custom code relies on,
  the [breaking changes log](../migration-to-cb4/breaking-changes-log.md) says what changed and
  what to do, with a before and after.

## Where your code lives

One directory per install, resolved by `KenedoPlatform::p()->getDirCustomization()` and placed where
the host's updates cannot reach it:

| Platform | Customization directory |
|---|---|
| Joomla | `components/com_configbox/data/customization/` |
| WordPress | `wp-content/plugins/configbox-customization/` (beside the plugin, not inside it) |
| Magento 2 | `app/code/Rovexo/CbxCustomizations/view/customizations/` |

The guides write paths in the Joomla spelling (`data/customization/<x>`); resolve `<x>` against
your platform's directory. The overview's [§1.1](com_configbox_customization_overview.md#11-where-the-layer-lives-per-platform)
has the particulars.

```
data/customization/
  templates/                         ← override view templates / markup (customization-first)
  language_overrides/<tag>/          ← overrides.ini — change UI text (loaded last)
  assets/  (css, javascript)         ← custom CSS / AMD JS modules (configbox/custom)
  model_property_customization/      ← add or retune fields on stock models (merge)
  properties/        + tmpl/         ← custom Kenedo property types (+ form templates)
  question_types/                    ← custom question type classes (ConfigboxQuestion<Type>)
  rule_condition_types/              ← rule conditions for non-question sources (CustomCondition<Type>)
  calc_term_types/                   ← formula terms for non-question sources (CustomCalcTerm<Type>)
  bom_row_kinds/                     ← materials row kinds (CustomBomRowKind<Key>)
  custom_observers/                  ← event observers (+ a #__configbox_connectors row)
  psp_connectors/                    ← payment method connectors (folder per method)
  controllers/  models/  views/      ← NEW classes only (core-first: they do not shadow core)
  system_overrides/                  ← replace a core class / boot hooks (escape hatch)
  cli/commands.php                   ← custom CLI commands
  updates/                           ← customization-track DB migrations
```

Exactly how each kind resolves (shadow, merge, register or boot-time pre-emption, and which side
wins) varies per mechanism; the [overview](com_configbox_customization_overview.md) maps all of it.
The directory is the integrator's own code and is not part of the component repository, so these
guides describe the contracts you build against rather than checked-in examples.

## Before you start

- **The framework.** CBX runs on its own MVC framework, Kenedo. If its controllers, models and
  property-driven forms are new to you, read [Kenedo MVC](../technical/com_configbox_kenedo_mvc.md)
  (§4, properties) first.
- **What is new for integrators.** [Latest features: platform & extensibility](../features/latest/platform-and-extensibility.md)
  covers the extension points added recently and the move from a silent `false` to exceptions.
- **Upgrading existing customizations to CBX 4.** [Migrating to 4.0](../migration-to-cb4/README.md)
  holds the dated breaking changes log, a cheat sheet of every renamed identifier, and a playbook per
  customization kind: what the core converts for you and what you change by hand.
- **Back-office markup changed.** If you override admin templates or style the back office, see the
  [admin UI migration](com_configbox_admin_ui_migration.md).
