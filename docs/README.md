# CBX — Developer Documentation

Documentation for **CBX by Rovexo** — a product configurator + e-commerce platform built
on the custom, platform-abstracted **"Kenedo"** MVC framework.

**These docs live inside the component on purpose.** The component is mounted by every host
platform — Joomla (`components/com_configbox`), WordPress (`wp-content/plugins/configbox/app`),
Magento 2 (`cb-lib`), Laravel and Symfony (`vendor/rovexo/cbx-lib`) — and it ships wholesale in every release package. So whatever platform or
install you are reading this on: these docs describe *your* CBX, and an AI assistant
working on a customized site can (and should) be pointed straight at this directory.

## How this documentation is organised

- **`features/`** — **audience: evaluators** (shop owners, agencies, decision-makers): the
  capability **showcase** — what CBX can do, argued in marketing fashion but with every claim
  backed by a link into the documentation. Start at `features/README.md`; its deep-dive sections
  (e.g. `features/customization-layer.md`) each showcase one capability area, and
  **`features/latest/README.md`** is the what's-new hub — what has landed since the 4.0 line opened,
  one child article per surface (storefront, admin, HTTP API, CLI, MCP, the agentic storefront,
  AI assistant, payments,
  catalog operations, extensibility).
- **`admin-guide/`** — **audience: store admins, not developers**: the task-oriented,
  plain-language manual for the people who set up and run a CBX store (Docusaurus-ready).
  **Send non-developers here**; running on Magento 2, they should start with
  `admin-guide/magento2/README.md`.
- **`customer-guide/`** — **audience: the store's customers and sales partners** (not admins):
  connecting an AI assistant or a purchasing system, API keys, approving requests and pricing
  quotes on the website, the shop's currency, account security, quotes returned or declined.
  Its index is `customer-guide/README.md`.
- **`functional/`** — **usage-centric**: what the application does, from the user's/admin's
  point of view. True regardless of implementation. Source material for the admin guide, with
  more exhaustive per-option detail.
- **`technical/`** — **implementation-centric** (published as the *Developer Reference*): how the
  code works — the Kenedo MVC framework, the API surfaces, the rule/calculation engines, the
  commerce subsystems, migrations, the CLI. Its index is `technical/README.md`.
- **`testing/`** — the cross-platform test material: the shared dev-site accounts, the sample data
  every platform seeds, the feature checklist each platform's E2E suite must prove, the CLI/MCP
  parity inventory and the per-platform E2E adapter proposal. The sample data and the
  test-automation controller are in development checkouts only, not in release packages.
- **`customization/`** — **task-centric**: how-to guides for extending CBX through its
  upgrade-safe customization layer (`data/customization/`) without modifying core files.
  **Start with `customization/com_configbox_customization_overview.md`.**
- **`migration-to-cb4/`** — the CBX 4 breaking-changes record and the playbooks for
  making existing customizations CB4-compatible. For AI agents: load
  `migration-to-cb4/CHEATSHEET.md` first.
- **`platform/<name>/`** — docs that apply to **one host platform only** (e.g. Joomla SEF
  routing). On WordPress, ignore `platform/joomla/`, and so on.
- **`internal/`** — Rovexo-internal working documents (architecture analysis with refactor
  strategy, specs, the encoded-sources build workflow). **Excluded from release packages**;
  present only in repo checkouts.

Machine/dev-environment setup (DDEV, xdebug, database dumps) is deliberately **not** here — it
belongs to each platform project's own repo (`docs/environment/` there), because it describes
the machine, not the software.

## How platform differences are handled

CBX behaves near-identically across its host platforms — that is what Kenedo's platform
abstraction (`KenedoPlatform`) is for. Docs are therefore written **platform-neutral by
default**, and divergences are handled two ways, never by forking a document per platform:

1. **Small divergence** → an inline callout at the exact point it applies:
   > **Platform note (WordPress):** …
2. **Wholly platform-specific topic** → its own doc under `platform/<name>/`.

If you add a doc or a divergence, follow the same two rules.

## The documents

### Functional — what the app does
| Doc | Covers |
|---|---|
| `functional/com_configbox_configuration.md` | every admin configuration/settings option |
| `functional/com_configbox_configurator_building.md` | building a product: Product → Pages → Questions → Answers → Detail Panes → Lists |
| `functional/com_configbox_commerce_setup.md` | groups, currencies, tax, geography, shipping, payment |
| `functional/com_configbox_operations.md` | running the shop: orders, customers, reviews, notifications |
| `functional/com_configbox_calculation_authoring.md` | how admins build calculations (formula/code/matrix) |
| `functional/com_configbox_rule_authoring.md` | how admins build conditional show/hide rules |
| `functional/com_configbox_user_stories.md` | end-user (frontend) capabilities as user stories |
| `functional/com_configbox_storefront_screens.md` | every storefront screen and its variants: what settings, customer group and visitor change |
| `functional/com_configbox_evaluation.md` | the technical facts for evaluators: what CBX is, system requirements and ionCube, integration surfaces, commerce scope, operating, licensing |

### Technical — how the code works
The full index — every page, grouped (the Kenedo framework, APIs and integration, commerce
documents and payments, accounts and storefront areas, engines, operations and tooling) — is
**`technical/README.md`**, the *Developer Reference*. Entry points:

| Doc | Covers |
|---|---|
| `technical/com_configbox_kenedo_mvc.md` | **start here for the code** — the Kenedo framework: lifecycle, tasks, properties |
| `technical/com_configbox_api_surfaces.md` | **start here for the APIs** — the four ways in (browser, HTTP, MCP, CLI), where they converge, and how each authenticates |
| `technical/com_configbox_api_tokens_and_scopes.md` | **start here for access** — the bearer token, the seven `area:level` scopes, presets, where tokens are minted |
| `technical/com_configbox_property_types.md` | **start here for property types** — the settings every type accepts, the storage kinds, `storeExternally`; one article per type in `technical/property-types/` |

### Customer guide — for the store's customers and sales partners
| Doc | Covers |
|---|---|
| `customer-guide/connect-your-ai-assistant.md` | connect an AI assistant to the shop |
| `customer-guide/connect-your-purchasing-system.md` | **for company administrators**: connect a purchasing system, ERP or Power Automate - PunchOut, purchase orders, sign-in methods, limits |
| `customer-guide/use-api-keys.md` | give your own software (ERP, purchasing system, CRM) its own API key, and what it can do |
| `customer-guide/receive-webhooks.md` | have the shop tell your own software at once when a quote or order changes - signed, with only what you see |
| `customer-guide/approve-requests-on-the-website.md` | **for the people who decide** - at the store, or a company's approvers: the Approvals page on the website, and pricing quotes on the website |
| `customer-guide/when-the-shop-returns-or-declines-your-quote.md` | a quote returned for changes or declined, amending and copying a quote |
| `customer-guide/set-prices-for-your-customers.md` | **for sales partners**: the store's price per quote line, your price to the customer, what you earn |
| `customer-guide/choose-your-currency.md` | prices and quotes in the currency you prefer, and why an existing quote keeps its currency |
| `customer-guide/protect-your-account.md` | two-factor sign-in, backup codes, passkeys, and a lost phone |

### Testing — the cross-platform test material
| Doc | Covers |
|---|---|
| `testing/accounts.md` | the accounts every dev site carries, with the same e-mail and role on every platform |
| `testing/sample-data.md` | the one sample data set every platform seeds (the Fjordholm demo store) |
| `testing/feature-checklist.md` | what every platform's E2E suite must prove, per feature, with the spec IDs |
| `testing/cli-and-mcp-inventory.md` | the parity inventory of console commands and MCP tools across platforms |
| `testing/e2e-adapter.md` | proposal: the shared E2E suite's per-platform adapter |

### Customization — how to extend CBX
`customization/com_configbox_customization_overview.md` is the map and decision guide; the
other docs each cover one extension point (views/templates, model fields, custom properties,
controllers/models, rule conditions, observers, the back-office menu, payment connectors,
assets/AMD, language overrides, custom CLI commands, system overrides).
`customization/storefront/README.md` leads into designing a custom storefront: one page per screen
and the user story flows. `customization/com_configbox_storefront_design.md` holds the storefront's
design rules (tokens, component classes, re-branding) for people and AI design tools. See `customization/README.md` for that track's
own index.

**The service architecture.** CBX is moving its PHP code to services under `src/`.
`customization/cbx_services_breaking_changes.md` lists every difference a customization can feel;
`customization/cbx_upgrade_to_services.md` is the guide for bringing a customization folder up to date. For
AI agents: load the guide first, it stands alone.

### CB4 migration — fixing customizations after the breaking changes
See `migration-to-cb4/README.md`. The `migration-to-cb4/CHEATSHEET.md` is the flat old → new identifier
lookup; the per-domain playbooks carry worked conversions and decision procedures.

## Suggested reading order

- **Evaluate CBX (what can it do?):** `features/README.md` — the capability showcase, every
  claim linked to the documentation behind it.
- **Catch up (what changed lately?):** `features/latest/README.md` — the what's-new hub and its nine
  per-area articles. For the CBX 2/3 → CBX 4 *upgrade* story instead, `migration-to-cb4/README.md`.
- **Run the store (non-developers):** `admin-guide/README.md` — task-by-task articles with
  screenshots. On Magento 2, start with `admin-guide/magento2/README.md`; on Joomla, WordPress,
  Laravel or Symfony with the host article in `admin-guide/getting-started/platform/`.
- **Set the store up on a host (integrators):** the platform guide for your host —
  `platform/joomla/com_configbox_joomla_platform_guide.md`,
  `platform/magento2/com_configbox_magento2_platform_guide.md`,
  `platform/wordpress/com_configbox_wordpress_platform_guide.md`,
  `platform/laravel/com_configbox_laravel_platform_guide.md` or
  `platform/symfony/com_configbox_symfony_platform_guide.md` — for installation, what ships,
  storefront wiring, ACL and the CLI. On Symfony the guide is the overview of five more pages in
  the same folder: `com_configbox_symfony_quickstart.md` (the installation, step by step),
  `com_configbox_symfony_configuration.md` (every setting), `com_configbox_symfony_deployment.md`
  (production and updates), `com_configbox_symfony_extending.md` (how an application changes CBX)
  and `com_configbox_symfony_troubleshooting.md` (symptoms and what to do).
- **Understand what CBX does:** `functional/com_configbox_configuration.md` →
  `configurator_building` → `commerce_setup` → `operations` → `user_stories` → `storefront_screens`.
- **Understand the code:** `technical/com_configbox_kenedo_mvc.md` → `kenedo_controller` →
  `kenedo_model` → `kenedo_view` → `configurator_questions` → the two engines → `migrations`.
- **Extend a site:** `customization/com_configbox_customization_overview.md`, then the doc for
  your extension point.
- **Upgrade a customized site to CB4:** `migration-to-cb4/CHEATSHEET.md`, then the playbooks it
  points into.

## Key source locations (paths relative to this component)

Some docs write source paths in the Joomla form (`docroot/components/com_configbox/<path>`).
Resolve `<path>` against your host's component root instead: Joomla
`docroot/components/com_configbox/`, WordPress `docroot/wp-content/plugins/configbox/app/`,
Magento 2 `cb-lib/`.

| Area | Path |
|------|------|
| Kenedo framework | `external/kenedo/` (`classes/`, `properties/`, `platforms/`, `tmpl/`) |
| Controllers / models / views | `controllers/`, `models/`, `views/` |
| Question types (stock) and the fields rules/formulas read | `classes/question_types/`, `classes/ConfigboxQuestion.php`, `classes/ConfigboxQuestionField.php` |
| Rule condition types (non-question sources; the question condition is generic) | `classes/rule_condition_types/` |
| Calculation term types (non-question sources; the question term is generic) | `classes/calc_term_types/` |
| Encoded engine bundles | `helpers/encoded/{13,14,15}/` (rules, calculation, configurator, addon) |
| Migrations | `helpers/update.php`, `helpers/updates/`, `data/customization/updates/` |
| Customization layer | `data/customization/` (Joomla; WordPress: `wp-content/plugins/configbox-customization/`, Magento 2: the `Rovexo_CbxCustomizations` module's `view/customizations/` — see `customization/com_configbox_customization_overview.md` §1.1) |
| Frontend JS (ES modules, no build step) | `assets/javascript/` |

The core pricing/rule/calculation engine ships **ionCube-encoded** (`helpers/encoded/`); its
plaintext sources are not part of this repo or of any release. Treat the encoded helpers as a
black box with the behaviour documented in `technical/com_configbox_rule_engine.md` and
`technical/com_configbox_calculation_engine.md`.
