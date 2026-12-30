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
| **The `docs/` folder in the package** | The same guides as plain text. They ship inside the CBX component of every installation, so they match the installed version exactly and need no network. On Joomla the folder is `components/com_configbox/docs/`, on WordPress `wp-content/plugins/configbox/app/docs/`, on Laravel and Symfony `vendor/rovexo/cbx-lib/docs/`. |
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
your own CSS on the `--cb-*` tokens, scripts (ES modules or AMD) hooked to stable classes and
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
| Add your own styles and scripts | Your CSS and JavaScript modules (ES modules or AMD) are picked up automatically, with no build step. | [Assets & JavaScript](com_configbox_assets_and_amd.md) |
| Rewrite the on-screen help | Append to or replace the help your staff see in the back office, and add articles of your own. | [On-screen help](com_configbox_help_customization.md) |
| E-mails, quotes and PDF documents in your layout | Every mail is framed by one template with the store's logo and details, and the PDFs (quote, order, invoice, slip) draw their pages and header and footer from templates. Override them like any other template. | [E-mails](../technical/com_configbox_emails.md) · [PDF documents](../technical/com_configbox_pdf_documents.md) |
| The order e-mails of a Commerce store | Each mail's body is a template with parts (`commerce2ordermail`: `default`, `store`, `summary`, `lines`, `totals`, `addresses`, `payment`); `onConfigboxCommerceBeforeOrderMail` changes recipients, subject and text or stops a mail; `onConfigboxCommerceOrderCreated` and `onConfigboxCommerceOrderPaid` say when an order exists and when it is paid. | [E-mails](../technical/com_configbox_emails.md#6-commerce-order-e-mails) · [Events](com_configbox_events_and_observers.md) |
| Invoices of checkout orders, refunds, credit notes, e-invoices | Step in before and after an invoice is issued, a refund is recorded or a credit note uploaded; change the EN 16931 data; add an e-invoice format of your own; send e-invoices to a Peppol access point; override the invoice and refund cards, the customer's documents and the mails. | [Invoices and refunds](com_configbox_invoices_and_refunds.md) |
| Taxes, the One-Stop Shop, exemptions, VAT reports | Change the rate of a place, the One-Stop Shop decision, the threshold, the exemptions and the report rows with events; add exemption kinds; override the VAT reports screen, the dashboard tile and the tax lines of documents. | [Taxes](com_configbox_taxes.md) |
| The legal layer of the checkout | The terms box and links, the made-to-spec notice, the delivery line, the withdrawal on the order page and the order confirmation's legal part are template parts; events decide who is a consumer, whether an order can be withdrawn from, and change the withdrawal mails. | [The legal layer](com_configbox_legal_checkout.md) |
| The shop's orders in the customer area | Where the host runs the shop (Magento): change which of its orders the Orders tab lists (`onCbxAccountOrdersListed`), show an order with CBX's own view instead of the shop's page in the frame (`onCbxAccountOrderOpened`), override the list, the order page and the short view, switch it all off. | [The shop's orders in the customer area](com_configbox_customer_area_host_orders.md) |
| "I'm buying as" | Decide a customer's buyer type yourself (`onConfigboxBuyerTypeResolve`), react to it being kept or corrected, override the block shared by the checkout, quote request and customer area and the back-office panel, change its fields and texts, hook into `cbBuyerTypeChanged`. | [Buyer type](com_configbox_buyer_type.md) |
| Delivery methods in the checkout | Add delivery options of your own (a carrier's live prices), change or remove options with an event, change which method is chosen at first, override the section's parts, hook into `cbxDeliveryChanged`. | [Delivery methods](com_configbox_delivery_methods.md) |
| Carriers and shipments | Add a carrier module of your own, change what carriers are asked and what buyers pay, read an order's shipments, react to a delivered parcel. | [Carriers and shipments](cbx_carriers_and_shipments.md) |
| Dispatch | Make labels and book pick-ups with a carrier module of your own, change how orders are packed, refuse or change a parcel, hold parcels back, tell your ERP what left, override the screens and papers. | [Dispatch](cbx_dispatch.md) |
| The VAT ID check | Add a provider of your own beside VIES, answer or change a check with `onConfigboxBeforeVatIdCheck` / `onConfigboxAfterVatIdCheck`, react to a check made again, override the back-office panel and the customer notice. | [VAT ID check](com_configbox_vat_id_check.md) |
| The setup assistant | Add a step of your own (`setup_steps/<key>.php`, class `CustomSetupStep<Key>`) or replace a shipped one, move, remove or add steps and phases (`onConfigboxGetSetupSteps`), step in before and after a step is stored, skipped or the store becomes ready to sell, override any part of the steps, the welcome, the overview and the dashboard's Store setup card. | [The setup assistant](com_configbox_setup_assistant_steps.md) |
| Legal and tax switches and country rules | Add or change a country's rules (`compliance/country_rules.php`, `onConfigboxGetComplianceRules`), add a feature (`onConfigboxGetComplianceFeatures`), react when one is turned off (`onConfigboxComplianceFeatureOff`), override the switch rows, the setup assistant's country step and its parts. | [Legal and tax: country rules and switches](com_configbox_compliance.md) |
| The AI assistant on law and tax | Decide which legal and tax switches an AI may flip (`onConfigboxBeforeAgentComplianceChange`), reword the disclaimer line, add or shadow pages of the Legal and tax guide the assistant answers from. | [The AI assistant on law and tax](com_configbox_legal_and_tax_assistant.md) |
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
| Configuration codes made your way, or by your ERP | A code generator: a small PHP class that becomes a choice on the product form. | [Configuration codes](com_configbox_configuration_codes.md) |
| Where the buttons for a link to the configuration stand, and what a link carries | A template part, two methods of a question type, and events. | [Links to a configuration](com_configbox_configuration_links.md) |
| Another service that says where a visitor is | A geolocation provider: a small PHP class that becomes a choice in the Settings. | [Geolocation providers](com_configbox_geolocation_providers.md) |
| An image or a 3D model of each configuration, drawn by your code | A visualization renderer: a small PHP class that becomes a choice on the product form and in the Settings. A program outside CBX needs no PHP: [the image endpoint](../technical/com_configbox_visualization_endpoint.md). | [Visualization renderers](com_configbox_visualization_renderers.md) |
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
| The quote, order and company screens your staff work on | Replace one section of a screen, add a line such as an ERP number to a box with an event, or add a filter of your own to the quote lists. | [Quote, order and company screens](com_configbox_back_office_documents.md) |
| The dashboard | Rows of your own in "Waiting for you" (`dashboard_queue_kinds/<key>.php`, class `CustomDashboardQueueKind<Key>`), change or remove rows with events, override the headline, the assistant's box, the figures and the line "Your store". | [The dashboard](com_configbox_dashboard.md) |
| The back-office lists, account request cards, the Recommendations head | A list's own filter panel behind the Filters button, the dashboard's classic band, one kind of request card, searchable filters. | [Back-office screens](com_configbox_back_office_screens.md) |
| Other colours on the sales territories map | One CSS rule per partner colour, in the light and the dark scheme. | [Sales territories map](com_configbox_sales_territories_map.md) |

### Events and integrations

React when something happens, and connect the systems around the store.

| You want to … | How | Guide |
|---|---|---|
| React to what happens | Observers for add to cart, checkout, order status changes, tax, delivery and payment options, stored records and more. Purely additive, so the safest way to extend. | [Events & observers](com_configbox_events_and_observers.md) |
| Shape the order workflow | Status events and status codes let you send a placed order to your ERP or start your own process. The guide works through an order webhook. | [Events & observers](com_configbox_events_and_observers.md) |
| Tell other systems without code | Signed, retried webhooks when an order, payment, quote, customer or product changes, set up in the back office. | [Outbound webhooks](../technical/com_configbox_webhooks.md) |
| Keep the storefront accessible | The focus ring is a set of tokens, the skip link and a form's problems have hooks, texts and an event, price changes are announced through one shared live region; notes for your own template parts. | [Accessibility](com_configbox_accessibility.md) |
| Follow conversions | What the storefront tells Tag Manager and Google Analytics, the Tracking IDs of products and lists, and how to add events, fields and a destination of your own. | [Conversion tracking](com_configbox_conversion_tracking.md) |
| Connect your cookie banner | Your consent tool (Cookiebot, Complianz, Klaro, your CMS's own) tells CBX what the visitor agreed to with one window event; Google Analytics, Google Maps and other sites' videos wait for it. Your own scripts can wait for a category the same way. | [Cookie consent](com_configbox_cookie_consent.md) |
| Answer data protection requests with your own data | Add your own tables to the customer's data download and to the anonymisation on a deletion request, react before and after, log your own back-office screens in Staff activity. | [Privacy tools](com_configbox_privacy_tools.md) |
| Change the storefront builder | Its bar, toolbar and release dialog are templates; an event can stop a release or tell another system about it. | [Customizing the storefront builder](com_configbox_storefront_builder_customizing.md) |
| Make products findable by your data | Put your own fields, such as an article number, into the site search and weight them, or answer searches with a search provider of your own. | [Customizing the site search](com_configbox_site_search_customizing.md); start with [getting started](com_configbox_site_search_getting_started.md), reference: [site search](com_configbox_site_search.md) |
| Have your own fields translated | Fields you added are translated with the catalogue; say what a field is for, keep one out, or change a translation before it is stored. | [Translating the catalogue](com_configbox_catalogue_translation.md) |

### AI assistants

Extend what the AI advisor and your customers' own agents know and can do.

| You want to … | How | Guide |
|---|---|---|
| Teach the assistants your products | Add sources such as data sheets, certifications or a specification database. | [Product information sources](com_configbox_product_information_sources.md) |
| Change the back-office assistant | Override the panel's parts, add suggestions for your screens, let it read and fill your own fields, give it tools on the screen, follow it with events. | [Customizing the back-office assistant](com_configbox_back_office_assistant.md) |
| Give the assistants new abilities | Declare a tool once, such as reserving a date or working on a quote. The advisor and customers' agents can both use it. | [Custom assistant tools](com_configbox_custom_tools.md) |
| Give the assistant in the visitor's browser other tools (experimental) | Add a tool to the configurator page, change one of CBX's or take it away. | [Custom tools: WebMCP](com_configbox_custom_tools.md#the-assistant-in-the-visitors-browser-webmcp) |
| Decide what assistants find out before they connect | Change the sample questions, add an entry to the catalogue at `/.well-known/ai-catalog.json`, or change the MCP server card. | [What assistants can find out about your store](cbx_assistant_discovery.md) |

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
| Service classes | Change one method of a service with a small class that extends it, instead of copying a core class. | [Service classes in `src/`](com_configbox_service_classes.md) |
| Bring an existing customization up to the service architecture | Run the check, follow the recipe of each finding, verify. Written so that an AI coding agent can do it alone. | [Upgrading to the service architecture](cbx_upgrade_to_services.md) |
| See what the service architecture changed for custom code | Every difference with who is affected, what still works, what to do and how to verify. | [Breaking changes of the service architecture](cbx_services_breaking_changes.md) |
| Tasks and responses | A controller task may return a response (page, JSON, redirect, file, nothing) or keep echoing; code below a task ends it with a response; two events fire around every task; a switch makes redirects and ends of a request inside a task catchable. | [Tasks and responses](com_configbox_tasks_and_responses.md) |
| Platform interfaces | Ask the host for folders, addresses, accounts and mail through typed interfaces; put your own class behind one. | [Platform interfaces](com_configbox_platform_interfaces.md) |
| The database interface | Read and change CBX tables with one call per statement; put your own class behind it, or let a host share its connection. | [The database interface](com_configbox_database_interface.md) |
| Request and session | Read what the visitor sent and what CBX remembers about them through two objects; put your own request, session or HTML filter in. | [Request and session](com_configbox_request_and_session.md) |
| The escape hatch | Replace a whole helper class or run code at start-up. Supported and documented, with the maintenance cost stated plainly. | [System overrides & boot hooks](com_configbox_system_overrides_and_boot_hooks.md) |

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
  what to do, with a before and after. The move of the core to services has a page of its own:
  [breaking changes of the service architecture](cbx_services_breaking_changes.md), with
  [the guide for upgrading a customization](cbx_upgrade_to_services.md).

## Where your code lives

One directory per install, resolved by `KenedoPlatform::p()->getDirCustomization()` and placed where
the host's updates cannot reach it:

| Platform | Customization directory |
|---|---|
| Joomla | `components/com_configbox/data/customization/` |
| WordPress | `wp-content/plugins/configbox-customization/` (beside the plugin, not inside it) |
| Magento 2 | `app/code/Rovexo/CbxCustomizations/view/customizations/` |
| Laravel | `cbx/customization/` in the application's folder |
| Symfony | `cbx/customization/` in the application's folder |

The guides write paths in the Joomla spelling (`data/customization/<x>`); resolve `<x>` against
your platform's directory. The overview's [§1.1](com_configbox_customization_overview.md#11-where-the-layer-lives-per-platform)
has the particulars.

```
data/customization/
  templates/                         ← override view templates / markup (customization-first)
  language_overrides/<tag>/          ← overrides.ini — change UI text (loaded last)
  assets/  (css, javascript)         ← custom CSS / JS modules (configbox/custom)
  model_property_customization/      ← add or retune fields on stock models (merge)
  properties/        + tmpl/         ← custom Kenedo property types (+ form templates)
  question_types/                    ← custom question type classes (ConfigboxQuestion<Type>)
  rule_condition_types/              ← rule conditions for non-question sources (CustomCondition<Type>)
  calc_term_types/                   ← formula terms for non-question sources (CustomCalcTerm<Type>)
  configuration_code_generators/     ← configuration codes (CustomConfigurationCodeGenerator<Key>)
  geolocation_providers/             ← geolocation services (CustomGeolocationProvider<Key>)
  visualization_renderers/           ← images and 3D models (CustomVisualizationRenderer<Key>)
  bom_row_kinds/                     ← materials row kinds (CustomBomRowKind<Key>)
  custom_observers/                  ← event observers (+ a #__cbx_connectors row)
  psp_connectors/                    ← payment method connectors (folder per method)
  controllers/  models/  views/      ← NEW classes only (core-first: they do not shadow core)
  src/                               ← namespaced classes (CbxCustom\…): replace a service or one method of a
                                       core controller, model or view; own classes the new way
  system_overrides/                  ← replace a whole helper class / boot hooks (escape hatch)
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
- **Upgrading existing customizations to the service architecture.** CBX moved its code under `src/`
  (services, the framework, controllers, models and views; every old class name still works, the old class
  files are gone: a `require_once` of one has to be deleted) and renamed its
  tables to `cbx_…` (the old names are translated). Most custom code needs no change. [Upgrading to the service architecture](cbx_upgrade_to_services.md)
  is the step-by-step guide, for people and for AI coding agents;
  [the breaking changes](cbx_services_breaking_changes.md) list every difference.
- **Back-office markup changed.** If you override admin templates or style the back office, see the
  [admin UI migration](com_configbox_admin_ui_migration.md).
