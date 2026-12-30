---
slug: /technical/
sidebar_label: Developer Reference
description: The reference for CBX internals - Kenedo, the API surfaces, the engines and the tooling.
---

# Developer Reference

> **Audience:** developers building on, integrating with, or debugging CBX · **Scope:** the
> component's internals and machine interfaces · **Last reviewed:** 2026-12-14

**What this is** — the reference for how CBX actually works under the hood: the Kenedo
framework it runs on, the four API surfaces it exposes, the engines that evaluate rules and
prices, and the tooling around migrations, the CLI and code generation. If you are styling,
overriding or extending a store rather than digging into internals, start with
[Customization](../customization/README.md) instead; if you are evaluating CBX, the
[functional overview](../functional/com_configbox_evaluation.md) is the shorter read.

## Start here

- **[The four ways in](com_configbox_api_surfaces.md)** — the map of every API surface
  (admin UI, HTTP API, CLI, MCP) and how they converge on one shared layer. Read this first;
  every other API page assumes it.
- **[Kenedo MVC](com_configbox_kenedo_mvc.md)** — the framework overview: controllers, the
  metadata-driven mini-ORM, views, and the conventions the whole component follows.
- **[Reference: MCP tools, webhooks and CLI commands](reference/README.md)** — every tool of the
  back-office and the storefront MCP server, every webhook event with its payload, and every
  `configbox:*` command, with inputs, outputs, permissions and examples. Generated from the code
  (English only), so it is always current.

**Coming back after a while?** [Latest features](../features/latest/README.md) is the what's-new
track — what has landed since the 4.0 line opened, per surface. The developer-facing cuts are
[the HTTP API](../features/latest/http-api.md), [the CLI](../features/latest/cli.md),
[the MCP server](../features/latest/mcp-server.md) and
[platform & extensibility](../features/latest/platform-and-extensibility.md); each links straight
back into the pages below.

## The Kenedo framework

| Page | What it covers |
|---|---|
| [Kenedo MVC](com_configbox_kenedo_mvc.md) | The architecture in one page — read before the deep dives |
| [KenedoController](com_configbox_kenedo_controller.md) | Tasks, request → response lifecycle, authorization |
| [KenedoModel](com_configbox_kenedo_model.md) | Property definitions, reads, the store pipeline, delete/copy |
| [KenedoView](com_configbox_kenedo_view.md) | View resolution, templates, assets |
| [KenedoDatabase](com_configbox_kenedo_database.md) | Queries, prepared statements, transactions, escaping discipline |
| [Logging](com_configbox_logging.md) | KLog's log files, the PHP error handler (ConfigBox's errors kept, everyone else's handed back), repeating warnings |
| [MVC tasks in depth](com_configbox_mvc_tasks.md) | What each base task really does, including `copy()`'s two-pass id mapping |
| [Property definition settings](com_configbox_property_definition_settings.md) | Every key a `getPropertyDefinitions()` entry accepts |
| [Property types](com_configbox_property_types.md) | The type system — with [one page per type](property-types/README.md) |
| [Phone numbers](com_configbox_phone_numbers.md) | One text with the country code first — the parser, the form field, the calling codes, migration 3.8.335 |
| [Time zones](com_configbox_time_zones.md) | Every time stored in UTC, shown in the reader's zone — writing "now", showing, whose zone, the 3.8.97 conversion |

## APIs and integration

| Page | What it covers |
|---|---|
| [The four ways in](com_configbox_api_surfaces.md) | The map — surfaces, auth, convergence |
| [Reference: MCP, webhooks, CLI](reference/README.md) | **Generated per item:** each MCP tool (back office and storefront) with its input table, output fields, scope or customer permission level and an example; each webhook event with its payload and example body; each CLI command with its options, exit codes and examples |
| [API contract](com_configbox_api_contract.md) | The response-shape contract and its migration ledger |
| [API tokens and scopes](com_configbox_api_tokens_and_scopes.md) | **The credential every API caller presents** — the areas, the four rules, presets, where tokens are minted |
| [Entity API](com_configbox_entity_api.md) | REST CRUD over every registered entity — for API clients |
| [HTTP API internals](com_configbox_http_api.md) | How the HTTP surface is built — for component developers |
| [Runtime API](com_configbox_runtime_api.md) | The headless configurator and cart — sessions, selections, checkout |
| [MCP server](com_configbox_mcp_server.md) | Driving CBX from an AI assistant — tools and semantics |
| [MCP server internals](com_configbox_mcp_server_internals.md) | How the MCP server is built |
| `com_configbox_ai_surface.html` | **The picture** — what MCP is, how a conversation runs, two transports converging, the scope grid, the tools by area. Open it in a browser |
| [Frontend requests](com_configbox_frontend_requests.md) | The storefront JS request layer and its response envelope |
| [Type generation](com_configbox_type_generation.md) | Generated JSON schemas, PHP record stubs and TypeScript types |
| [Storefront MCP server](com_configbox_storefront_mcp.md) | A customer's own AI assistant shopping the store: browsing, configuring, the cart, and on a Commerce store quotes, orders, approvals and sales partners |
| [WebMCP on the configurator page](cbx_webmcp.md) | Experimental, off by default: the page's tools for the assistant in the visitor's own browser |
| [Agent activity log](com_configbox_agent_activity_log.md) | What AI agents did over MCP, written down: levels, the tool map, what a row holds, the back office screen, the customer's own list, retention |
| [Agent journal and feedback](com_configbox_agent_journal_and_feedback.md) | What goes wrong for customers' AI agents, kept as sessions in the conversation journal, analysed and relayed like conversations; the feedback the store asks for before the cart or a quote |
| [PunchOut (OCI and cXML)](com_configbox_punchout.md) | A purchasing system sends its user into the shop and takes the cart back as a requisition |
| [Webhooks](com_configbox_webhooks.md) | Outbound events — orders, quotes, sales partners, payments, products — the envelope, the signature, delivery and retries |
| `com_configbox_api_wiring.html` | **The four ways in as a diagram** — browser, HTTP, MCP and CLI converging on the shared layer. Open it in a browser |
| [Commerce API](com_configbox_commerce_api.md) | One canonical REST shape per commerce resource (orders, quotes, companies, partners, account requests …), shared by webhooks and agents; the customer's own view `/v1/my` |
| [Agent commerce protocols](com_configbox_agent_commerce_protocols.md) | ACP and UCP checkout sessions, AP2 mandates, signed agents, and payments an agent makes with a delegated credential (per-PSP matrix) |
| [Agent access and order approval](com_configbox_agent_access_and_order_approval.md) | Who may use an AI agent (the cascade), the agent's level, optional limits, and the store's approval of agent orders |
| [System accesses (machine access)](com_configbox_machine_access.md) | Purchasing systems, ERPs and iPaaS flows as members of the customer's company: requested and approved like an account, with their own limits |

## Commerce: documents, pricing and payments

| Page | What it covers |
|---|---|
| [Approvals](com_configbox_approvals.md) | The one model behind every yes/no — account requests, change requests, held agent orders, price releases — its kinds, recipients and website groups |
| [Manual pricing](com_configbox_quote_pricing.md) | Quotes priced by hand: who prices and is told, the request and release e-mails, the storefront pricing pages, decline / return / amend, the internal note |
| [Deal pipeline on sales partner quotes](com_configbox_deal_pipeline.md) | The partner's deal on its quote - stages, open / won / lost, expected close date, the REST action and webhooks, and how it maps to Pipedrive and Salesforce |
| [Quote validity](com_configbox_quote_validity.md) | `valid_until` as a day in the store's time zone, expiry, prices only lowered while the buyer has them, the partner floor at the list price |
| [Quote line prices](com_configbox_quote_line_prices.md) | A quote line's three price layers (list, approver, partner) and the quote discount |
| [Document currency and discounts](com_configbox_document_currency.md) | Quotes, orders and payments naming their currency by id, preferred currencies, and a document discount split over its tax rates |
| [Tax treatment](com_configbox_tax_treatment.md) | `ConfigboxTaxTreatment`: domestic, intra-Community supply, export — who pays VAT and why, asked by every channel |
| [Modification times](com_configbox_commerce2_modification_times.md) | When `updated_at` on quotes, orders and their lines changes, for "what changed since" questions |
| [Payments](com_configbox_payments.md) | The classic checkout's payment subsystem: provider contract, ledger, state machine, settlement, admin surfaces |
| [Payment secrets](com_configbox_payment_secrets.md) | Where PSP credentials live, who reads them, what an order keeps (nothing), rotation — the PCI side |
| [E-mails](com_configbox_emails.md) | Every mail ConfigBox sends: the store's frame, plain text as HTML, absolute addresses |
| [Selection lists](com_configbox_selection_lists.md) | A line's selections folded on quote and order pages, shortened in mails, complete in PDFs |

## Accounts, partners and the storefront areas

| Page | What it covers |
|---|---|
| [Customer area and company requests](com_configbox_customer_area_and_company_requests.md) | The direct customer's area, and asking for a company account that the store approves |
| [Partner area and quote from the configurator](com_configbox_partner_area_and_quote_from_configurator.md) | How the partner area is addressed, and a finished configuration becoming a quote line without the cart |
| [Invitations](com_configbox_invitations.md) | Inviting a sales partner's employee or a direct customer to an account: the record, the link, the mail |
| [Sign-in page](com_configbox_login_page.md) | ConfigBox's own sign-in page and modal, and the setting that chooses it over the platform's login |
| [Account security](com_configbox_account_security.md) | Second sign-in step (TOTP), backup codes, passkeys, the store's per-kind policy, staff reset |
| [Regional manager scope](com_configbox_regional_manager_scope.md) | Narrowing a regional sales manager's back office to their own sales partners |
| [Back-office permissions](com_configbox_permissions.md) | Capabilities beyond "may open ConfigBox" — `settings` and `approvals`, and how each platform grants them |
| [Bulk group assignment](com_configbox_bulk_group_assignment.md) | Setting the customer group or a website group for many companies or customers at once |

## Engines

| Page | What it covers |
|---|---|
| [Rule engine](com_configbox_rule_engine.md) | Rule JSON, evaluation, PHP/JS parity |
| [Calculation engine](com_configbox_calculation_engine.md) | Formula, matrix and code evaluation |
| [Configurator questions](com_configbox_configurator_questions.md) | Question state, selections and the configurator lifecycle |
| [Product media gallery](com_configbox_product_media.md) | The product page slideshow: the media table, the storefront module, what agents and search engines get |
| [The image endpoint](com_configbox_visualization_endpoint.md) | Generated images and 3D models: what CBX sends to a program that draws a configuration, what it takes back, what it keeps, and the store's own endpoint for other programs |
| [Upload questions](com_configbox_upload_questions.md) | The stored file record, its public form, what a client may send back, copies and removals |
| [PDF documents and output values](com_configbox_pdf_documents.md) | How quotations, slips, invoices and the other PDFs are made (dompdf without PHP, the page decoration), and why a selection's output value is text that every page, mail and PDF escapes |
| [Configurator client store](com_configbox_configurator_store.md) | The page's client-side state tree — actions, selectors, the legacy bridge |
| [Customer identity](com_configbox_customer_identity.md) | ConfigBox users and platform users — the per-request binding, and the switch that makes the configurator a signed-in-customers feature |
| [Materials lists (BOM)](com_configbox_materials_lists.md) | **The reference for the materials system** — the data model, the resolver's quantity pipeline, row kinds, groups, references and the check, freezing onto orders, the parts catalogue and its sources, the ERP hand-over, every interface, the customization seams, three worked products |

## Operations and tooling

| Page | What it covers |
|---|---|
| [Settings screen](com_configbox_settings_screen.md) | The Settings form's sections, groups and position ranges, and how fields hide when their feature is off |
| [Setup assistant](com_configbox_setup_assistant.md) | The step-by-step setup after the first-run wizard, its role pickers, and how a check declares its step |
| [Setup checklist](com_configbox_setup_checklist.md) | The dashboard's setup checks, the direct-customer switch, platform (website) groups per kind of account, menu items |
| [Commerce dashboard](com_configbox_commerce_dashboard.md) | How the dashboard's Commerce panel is built — figures, list links, when it shows |
| [Migrations](com_configbox_migrations.md) | Versioned update scripts, idempotency, the failure freeze |
| [Product transfer](com_configbox_product_transfer.md) | Exporting a product and importing it into another install |
| [Editor image upload](com_configbox_editor_image_upload.md) | Dropping an image into a rich-text field — downscale, WebP, where it lands |
| [CLI commands](com_configbox_cli_commands.md) | Every `configbox:*` console command |
| [The cache](com_configbox_cache.md) | The cache service: `remember()`, stores (shared memory, files, your own), purging, clearing by tag, what it costs |
| [Language tooling](com_configbox_language_tooling.md) | How a text becomes an ini key (`KText::getIniKey()`: `__QUOT__`, `__EQ__`, `__WORD__YES` …) and `build/language-audit.py`, which finds what a language lacks and merges translations |
| [Chat advisor](com_configbox_chat_advisor.md) | The in-product AI assistant's architecture |
| [AI providers](com_configbox_ai_providers.md) | The model registry, the gateway to every provider, keys, the mock and admitting a model |
| [Authoring assistant](com_configbox_authoring_assistant.md) | The back-office chat panel that builds catalogs — a client of the MCP tool layer |
| [An administrator's own Claude app](com_configbox_assistant_app.md) | Sign-in, rights, tools and the tabs that follow |
| [Product builder on the storefront](com_configbox_storefront_builder.md) | The builder session, drafts and what keeps them from visitors |
| [Host stylesheets](com_configbox_host_stylesheets.md) | How host-platform styling reaches component views |
| [Admin theming](com_configbox_admin_theming.md) | Light / dark / auto: the `--cb-*` token layer and how each platform resolves the scheme |

## Reading tips

- Pages are **point-in-time engineering docs tracking current master** — each states its scope
  in the first paragraph and links its siblings; trust the page over your memory of an older
  release.
- The encoded engine helpers (rules, calculation, configurator) are documented here by
  behavior and interface; their sources are not part of this repository.
