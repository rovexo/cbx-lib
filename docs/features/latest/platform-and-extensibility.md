---
sidebar_label: "Platform & extensibility"
sidebar_position: 10
description: "What's new for developers and integrators — generated record classes and schemas, prepared statements, exceptions instead of a silent false, and the new customization hooks."
---

# Latest features: platform and extensibility

**The part that decides whether a customized store is still updatable in three years.** Two threads
here: the core got harder to get wrong (generated types, prepared statements, exceptions instead of
silent `false`), and the customization layer got more places to hook into without forking anything.

← [Back to Latest features](README.md)

## At a glance

**Value:** Customize CBX deeply for a client and still install every update — on Joomla, WordPress or
Magento 2.

**For:** developer · agencies and integrators · merchant (whose customized store stays updatable).

**Problem it solves:** Most configurator projects get stuck at the second update, when custom changes
to the core collide with a new release. And integrations break when the data they rely on changes
shape unannounced.

**Key benefits:**
- One application on three host platforms, with the differences per host documented.
- An upgrade-safe place for all of a site's own code, with many supported extension points.
- Your product knowledge and your own actions for the AI assistants, from the same place.
- Generated types and schemas that always match the data, checked in CI.

**Proof points:**
- **More than a dozen extension points** — templates, models and fields, question types, rule
  conditions, calculation terms, payment providers, CLI commands, on-screen help, events, frontend
  assets, wording, AI knowledge and AI tools. → [The customization layer](../customization-layer.md)
- **Generated PHP record classes, JSON Schemas and TypeScript types** from the models;
  `configbox:generate-types --check` fails on drift.
- **Prepared statements** for new database queries, with named or positional placeholders.
- **Customizations get their own versioned migration track**, applied like the core's.

**What sets it apart:**
- Only the pricing and rules engine is encoded (five files); everything else is readable PHP you can
  debug against.
- A custom field, model or tool appears in the API, the MCP server and the generated types without
  extra wiring.

**Platforms:** Joomla: built and tested · WordPress: ships, its own customization folder next to the
plugin · Magento 2: ships.

**Visuals:**

---

## One application, three hosts — still true, and now proven per surface

The same CBX runs inside Joomla, WordPress and Magento 2: same admin screens, same data model, same
release. What is new is how far that parity is carried — the [CLI suite](cli.md) is the same suite on
all three, the [MCP server](mcp-server.md) runs on all three, and the platform guides say where each
host genuinely differs rather than leaving it to be discovered.

- [Joomla](../../platform/joomla/com_configbox_joomla_platform_guide.md) ·
  [WordPress](../../platform/wordpress/com_configbox_wordpress_platform_guide.md) ·
  [Magento 2](../../platform/magento2/com_configbox_magento2_platform_guide.md)
- [Joomla SEF routing](../../platform/joomla/com_configbox_sef_urls.md) ·
  [CBX on Magento 2, for operators](../../admin-guide/magento2/README.md)

## Records and schemas that cannot drift from the models

CBX generates, from each model's property definitions, a **PHP record class** and a **JSON schema** per
entity — in a single pass, so the two cannot disagree — plus TypeScript types. That is what gives an
editor autocompletion on a record that is otherwise a plain `stdClass`, and what lets the
[OpenAPI document](http-api.md) and the [MCP tool schemas](mcp-server.md) describe the real fields
rather than a hand-maintained approximation of them.

`configbox:generate-types --check` fails on drift, so CI can hold the line.

- [Type generation](../../technical/com_configbox_type_generation.md#2-one-artifact-set-committed-customization-baked-in)
- [Property definition settings — storage, validation, and the keys they get confused with](../../technical/com_configbox_property_definition_settings.md)
- [The property types, one article each](../../technical/property-types/README.md)

## Prepared statements

`KenedoDatabase` gained a real mysqli prepared-statement path with named or positional placeholders and
IN-list expansion. It is the **sanctioned path for new queries**; the historic string-built queries stay
as they are, because half-converting a query is worse than either end state.

- [KenedoDatabase: the prepared path, and when to use which](../../technical/com_configbox_kenedo_database.md#3-prepared-statements--setpreparedquery-253)

## Refusals became exceptions

CBX used to report a refusal by returning `false` and parking a sentence in `setError()`. That protocol
is retired in favour of exceptions — which matters to customization code specifically: a custom
property type or model that still returns `false` keeps working, but one that throws nothing and
reports nothing will **silently accept bad data**. Read the first section of the guide if you maintain
anything in the customization layer.

- [Errors are exceptions now — what customization code has to change](../../migration-to-cb4/exceptions-and-validation.md)
- [The breaking-changes log](../../migration-to-cb4/breaking-changes-log.md) ·
  [the AI cheatsheet](../../migration-to-cb4/CHEATSHEET.md)

## The customization layer, extended

This is the feature that keeps customized CBX stores updatable for years: one directory that updates
never touch. What it can now hold:

| Extend | Guide |
|---|---|
| Templates, views, controllers, models | [views & templates](../../customization/com_configbox_overriding_views_and_templates.md) · [controllers & models](../../customization/com_configbox_overriding_controllers_and_models.md) |
| Fields on stock models | [extending stock models](../../customization/com_configbox_extending_stock_models.md) · [custom properties](../../customization/com_configbox_custom_properties.md) |
| A new kind of question | [custom question types](../../customization/com_configbox_custom_question_types.md) · [and making them legible to AI](../../customization/com_configbox_question_types_and_ai.md) |
| **Knowledge the AI assistants answer from** | [product information sources](../../customization/com_configbox_product_information_sources.md) |
| **Actions the AI assistants can take** | [custom assistant tools](../../customization/com_configbox_custom_tools.md) |
| A new rule condition | [custom rule conditions](../../customization/com_configbox_custom_rule_conditions.md) |
| A new calculation building block | [custom calc term types](../../customization/com_configbox_custom_calc_term_types.md) |
| A payment provider | [payment connectors](../../customization/com_configbox_payment_connectors.md) |
| An image or a 3D model of each configuration (from CBX 4.1.0) | [visualization renderers](../../customization/com_configbox_visualization_renderers.md) · [the image endpoint](../../technical/com_configbox_visualization_endpoint.md) for a program outside CBX |
| **Site-specific CLI commands** | [custom CLI commands](../../customization/com_configbox_custom_cli_commands.md) |
| The admin's on-screen help | [help customization](../../customization/com_configbox_help_customization.md) |
| Behaviour at defined points | [events & observers](../../customization/com_configbox_events_and_observers.md) · [system overrides & boot hooks](../../customization/com_configbox_system_overrides_and_boot_hooks.md) |
| Frontend JS/CSS | [assets & AMD](../../customization/com_configbox_assets_and_amd.md) |
| Wording | [language overrides](../../customization/com_configbox_language_overrides.md) |

- [Start here: the customization overview](../../customization/com_configbox_customization_overview.md)
- [The deep-dive feature article on the layer](../customization-layer.md)

## The assistants can be taught your product knowledge

The customization layer used to stop at behaviour: screens, fields, rules, commands. It now extends to
**what the AI assistants know**, which matters because the gap was invisible. A configurator is a
complete description of what a customer can *choose* and says nothing about what the product *is* — so
an assistant answered questions about performance, installation and materials from general knowledge,
fluently, without ever signalling that it had nothing to go on.

One observer method closes it. Each source declares what it holds, in the words a customer would use,
and picks how it travels:

- **`inline`** — content goes into the prompt's cached prefix: paid for once per conversation, always
  present. For something small and nearly always relevant.
- **`fetch`** — only the *description* goes up front, and the assistant calls for the content when it
  needs it. For a manual, a photometric table, a remote lookup — anything most conversations never
  mention and all of them would otherwise pay for.

The same registry serves the [chat advisor](ai-assistant.md) and an agent on the
[agentic storefront](agentic-storefront.md), through one reader, so the two surfaces cannot drift into
different answers to the same question. A declaration that fails validation is skipped with a log line
rather than taken half-applied: extra knowledge must never cost a visitor their conversation.

- [Product information sources](../../customization/com_configbox_product_information_sources.md)

## And they can be given things to do

The same seam, for actions rather than knowledge. What an assistant could DO was a fixed list of
shopping steps, which is the right vocabulary for a consumer shop and the wrong one wherever the person
at the configurator is an agent or a dealer working a quote, a project or a reservation. That work is
already in the store's own controllers and models; what was missing was a way for a conversation to
reach it.

A tool is declared once and offered on both surfaces — the on-site panel and a customer's own MCP
client. Its callback runs **as the acting customer**, so site code written against
`ConfigboxUserHelper::getUserId()` is correct in both places; `writes` decides the MCP scope and whether
an unbound connection may call it at all; an `available` callback is where the store's own rule about
who may use it lives. A tool can also finish by **handing the visitor over** to the page where the rest
of the job happens, which is what keeps a conversation from having to reimplement a screen.

- [Custom assistant tools](../../customization/com_configbox_custom_tools.md)

## The catalog is in the site search

On Joomla, products are now found by the site's own search box: **Smart Search** indexes every published
product — in a product list or not — once per language, linked to its configurator, with its product lists as a
filter and its configurator's answers as (lightly weighted) search words. The index follows the catalog
by itself — saves, publish toggles and deletes re-index the products they touch at the end of the
request.

What a product says to the search is a document the component builds and a store extends: an observer
adds fields — keywords, materials, data from an ERP — each with a **context** (which Smart Search bucket,
with its admin-set multiplier) and a **boost** (how many times it counts there), and can re-weight or drop
the built-in ones the same way.

Properties of the product's **pages, questions and answers** can be made searchable the same way — an
answer's article number, an option's description, a store's own custom field — by declaring them, per
property, with a context and boost. And the **AI assistants search with it**: the chat advisor's product
finder and the storefront MCP's new `cbx_shop_search_products` ask the store's catalog search, through
one provider interface a WordPress or Magento search can implement too; until one does, a built-in
scorer over the same documents answers.

- [Site search](../../customization/com_configbox_site_search.md) — the reference
- [Site search: getting started](../../customization/com_configbox_site_search_getting_started.md)
- [Site search: customizing what is indexed](../../customization/com_configbox_site_search_customizing.md)

## Customizations get their own migration track

A customization can ship versioned, idempotent update scripts of its own, applied on the same
freeze-on-failure terms as the core track — and `configbox:migrate --status` and
`configbox:migrate:unblock` both understand the distinction.

- [Migrations, core and customization tracks](../../technical/com_configbox_migrations.md)

## A heads-up for anyone with admin-UI customizations

The upcoming major release modernizes the admin form and list markup, CSS and JavaScript, and
**deliberately introduces breaking changes** to the admin HTML structure and class names. There is a
guide that says exactly what changed and how to amend custom CSS, custom admin JS and overridden
backend templates. Read it before that release, not after.

- [Admin UI migration guide](../../customization/com_configbox_admin_ui_migration.md)

## For anyone automating CBX

Views announce their own readiness (`view-init-done`, and the `cbViewInitialized` event) at the point
their handlers exist, not when the markup appeared — which removes a whole family of intermittent
failures from browser automation. The marker was renamed from `view-processed` on 2026-08-16 because
the old name invited exactly the wrong reading.

- [View attributes and the readiness markers](../../technical/com_configbox_kenedo_view.md#51-the-wrapper-carries-the-manifest--getviewattributes-906)
- [The AMD loader](../../customization/com_configbox_assets_and_amd.md)
- [How the storefront talks to the server](../../technical/com_configbox_frontend_requests.md)

## The framework itself

- [Kenedo MVC: lifecycle, tasks, properties](../../technical/com_configbox_kenedo_mvc.md)
- [KenedoController](../../technical/com_configbox_kenedo_controller.md) ·
  [KenedoModel](../../technical/com_configbox_kenedo_model.md) ·
  [KenedoView](../../technical/com_configbox_kenedo_view.md)
- [Every MVC task, including the recursive copy](../../technical/com_configbox_mvc_tasks.md)
- [Host-adaptation stylesheets](../../technical/com_configbox_host_stylesheets.md)

---

*[Back to Latest features](README.md) · [the Features track](../README.md)*
