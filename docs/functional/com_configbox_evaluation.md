---
sidebar_position: 1
sidebar_label: "Evaluating CBX"
slug: "/functional/evaluation"
description: "What CBX runs on, how it integrates, and what a technical evaluation should know - requirements, ionCube, APIs, licensing."
---

# Evaluating CBX — the technical facts

For the person deciding whether CBX fits their company's stack: what it is, what it runs on,
how it integrates, where its boundaries are, and the things a technical evaluation should know
before anyone builds a prototype. Everything here is covered in depth elsewhere in this
documentation — this page is the map.

> **Evaluating how fast it moves, not just what it does?**
> [Latest features](../features/latest/README.md) is the what's-new track — everything that landed
> since the 4.0 line opened, one article per surface, with every claim linked to the documentation
> behind it.

## What it is

CBX is a **product configurator and e-commerce platform** by Rovexo. A product is modeled as a
tree — Product → Pages → Questions → Answers — with a rule engine (conditional show/hide/
require logic), a calculation engine (formula, matrix and code-based pricing, weights,
recurring prices) and a commerce layer (cart, checkout, quotations, orders, customers). The
same application core runs on four hosts:

```mermaid
flowchart LR
  subgraph CORE["Shared application core"]
    K["Kenedo framework<br/>(platform abstraction)"]
    E["Pricing / rules engine<br/>(ionCube-encoded)"]
    C["Commerce: cart, checkout,<br/>orders, quotations"]
  end
  J["Joomla 4.0 – 6.x<br/>(component)"] --- CORE
  W["WordPress ≥ 5.0<br/>(plugin)"] --- CORE
  M["Magento 2<br/>(composer module)"] --- CORE
  S["Standalone PHP"] --- CORE
```

On Joomla and WordPress, CBX is the **full shop** (its own product lists, cart, checkout,
orders). On Magento 2 the division is deliberate: CBX is the configurator; **Magento owns
cart, checkout and orders** — a configured item travels as a custom option on the Magento
product. Details: the [platform guides](../platform/joomla/com_configbox_joomla_platform_guide.md).

## System requirements

| | Joomla | WordPress | Magento 2 |
|---|---|---|---|
| Host version | Joomla 4.0 – 6.x (4.4 or later recommended) | WordPress 6.5 – 7.x | Magento 2.4.4+, PHP 8.1 – 8.5 (module via `composer require rovexo/cbx-magento:^4.0`) |
| PHP | 8.1 – 8.5 | 8.1 – 8.5 | per your Magento version |
| PHP extensions | `gd`, `json`, `mbstring`, `mysqli`, … (installer-enforced) | `gd`, `mbstring`, `mysqli`, `xml`, `zip`, `openssl`, … (activation-checked) | standard Magento stack |
| Database | MySQL (InnoDB, real foreign keys, `utf8mb4`) | same | same |
| ionCube Loader (free) | 15.5+ on PHP 8.5, 15+ on 8.4, 14+ on 8.3, 13+ below | same | same |

**Laravel** (new in 4.2): Laravel 13, PHP 8.3 or later, MySQL 8 or MariaDB 10.6, or later, the same ionCube Loader; installed with Composer
from the download (`rovexo/cbx-laravel`), together with `spatie/laravel-permission` for the staff's roles.
→ [Laravel platform guide](../platform/laravel/com_configbox_laravel_platform_guide.md)

**Symfony** (new in 4.2): Symfony 7.4 or 8, PHP 8.2 or later as PHP-FPM or Apache's module, MySQL 5.7 or MariaDB 10.6, or later,
the same ionCube Loader; installed with Composer from the download (`rovexo/cbx-symfony`). The bundle brings the accounts and
roles of customers and staff itself and needs no other package for them.
→ [Symfony platform guide](../platform/symfony/com_configbox_symfony_platform_guide.md)

### About the ionCube Loader — smaller than it sounds

Two facts put this row in proportion:

- **Only a minimal slice of the codebase is encoded**: the five files of the pricing/rules/
  calculation engine. Everything else — every controller, model, view, template, the frontend
  JavaScript, and the entire [customization layer](../customization/com_configbox_customization_overview.md)
  (overrides, custom properties, custom rule conditions and calc terms, boot hooks) — is plain,
  readable PHP. You customize and debug against open code; the encoded engine sits behind
  documented interfaces you never need to open.
- **The loader is a solved problem, not a project.** It's a free, standard PHP extension that
  most shared-hosting panels (cPanel, Plesk) ship preinstalled or enable with one click; on your
  own servers it's a routine one-file extension install, and
  [ioncube.com's wizard](https://www.ioncube.com/loaders.php) hands you the right build for any
  PHP. CBX's installers check for it and tell you plainly if it's missing — nothing fails
  silently.

## Integration surfaces

Four ways in, all first-class and all reading/writing through one shared service layer, so no
surface can disagree with another:

- **REST API** (`/cbx-api/v1/…`) — resource CRUD over every entity the models describe, RFC 6750
  bearer tokens with read/write scopes, OpenAPI 3.1 document served by the API itself, JSON
  Schema per entity, RFC 9457 `problem+json` errors. See [the entity API](../technical/com_configbox_entity_api.md)
  and [the API contract](../technical/com_configbox_api_contract.md).
- **Runtime API** — configure a product, drive a cart and check out **without a browser**
  (headless storefronts, mobile apps, agents): [the runtime API](../technical/com_configbox_runtime_api.md).
- **MCP server** — the same catalog CRUD exposed as tools for AI assistants
  (`configbox:mcp`): [the MCP server](../technical/com_configbox_mcp_server.md).
- **CLI** — migrations, cache, config, API tokens, type generation, task execution
  (`configbox:*` on Joomla, `wp configbox …` on WordPress, `bin/magento configbox:…` on Magento 2): [the CLI suite](../technical/com_configbox_cli_commands.md).
- **Webhooks** — signed JSON POSTed to your URL when an order, payment, customer, product, quote
  or approval changes, retried until it arrives:
  [webhooks](../technical/com_configbox_webhooks.md).
- **PHP events** — in-process hooks (`onConfigBoxAddToCart`, `onConfigBoxSetStatus`, …) you
  subscribe to with an observer class —
  [events and observers](../customization/com_configbox_events_and_observers.md).
- **Generated types** — JSON Schemas, PHP record stubs and TypeScript types are generated from
  the same model metadata the API serves: [type generation](../technical/com_configbox_type_generation.md).

### The five-minute API test

On a dev install (Joomla shown; WordPress mirrors it with `wp configbox`):

```bash
# 1. Mint a read token
php cli/joomla.php cbx:key:create eval --preset=reading

# 2. First request
curl -H "Authorization: Bearer <token>" https://your-site.example/cbx-api/v1/products

# 3. The API describes itself
curl -H "Authorization: Bearer <token>" https://your-site.example/cbx-api/v1/openapi.json
```

## Commerce scope

- **Multilingual by design**: every translatable field carries one value per active language
  (stored in CBX's own string store, not host language files); the admin shows one input per
  language; the API serves flat `title_en_GB`-style keys.
- **Multi-currency** with a shipped currencies module; **taxes** with tax classes, per-country
  rates, EU VAT handling and B2B/B2C display modes — configured in the setup wizard and
  editable later.
- **Orders are frozen snapshots**: at checkout the configuration, prices and tax rates are
  copied into dedicated order tables, so later catalog edits never rewrite history.
- Quotations and saved carts alongside direct orders; payment methods/providers pluggable via
  [payment connectors](../customization/com_configbox_payment_connectors.md).

## Operating it

- **Updates** are a package re-install on Joomla (no one-click updater in Joomla's Update
  screen — deliberate, see the platform guide) and standard plugin/composer flows elsewhere.
- **Schema migrations run themselves**: versioned, idempotent scripts apply on boot and are
  driveable/inspectable from the CLI (`configbox:migrate --status`) — [migrations](../technical/com_configbox_migrations.md).
- **3.x → 4.0**: version 4.0 renames the catalog vocabulary (elements/options → questions/
  answers) with a fully automated data migration; the [migration section](../migration-to-cb4/element-question-rename.md)
  documents every rename, and this documentation is published for both versions (see the
  version switcher above).

## Licensing

CBX is commercial software: a licence key (entered in the first-run setup wizard, editable later under Settings › Licence key)
activates an install, managed through the Rovexo Client Center. Editions and terms:
[CBX pricing](https://www.cbx-configurator.com/en/pricing) and [licence terms](https://www.cbx-configurator.com/en/terms). For pre-sales questions,
[request a demo](https://www.cbx-configurator.com/en/request-a-demo) on www.cbx-configurator.com reaches the team directly.

## Where to go deeper

The 60-second architecture read is [the four ways in](../technical/com_configbox_api_surfaces.md);
the honest internals live under Developer Reference (the Kenedo framework, both engines, the
HTTP API); building a first product is the [Admin Guide's getting-started path](../admin-guide/getting-started/README.md).
