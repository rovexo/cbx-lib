# Customization — Overview & Extension-Point Map

The orientation guide for the whole customization track. It explains **what the customization layer is**,
**the one rule that governs almost all of it** (your file shadows the core file; yours wins), **every
extension point** CBX exposes and where each resolves in code, and a **decision guide** that maps
"I want to change X" to the right mechanism. Read this first; the other guides in this folder are deep
dives into the individual mechanisms listed here.

All paths below are relative to the component root `docroot/components/com_configbox/` unless stated
otherwise. File and line references can move between versions:
check them against the code of your installation.

---

## 1. What the customization layer is

`data/customization/` is CBX's **supported extension point**. Files you place there:

- **shadow their core counterparts** — the framework looks in `data/customization/` *before* the core
  location and uses the first file it finds, so your file pre-empts the shipped one;
- **survive component updates** — updates overwrite core files (`src/`, `controllers/`, `models/`, `views/`,
  `external/kenedo/`, `helpers/`), but never touch `data/customization/`;
- **are local code, not part of this repository** — the directory is **gitignored** (it is the
  integrator's own code). These guides therefore describe the *contracts you build against*, not
  checked-in examples.

### 1.1 Where the layer lives, per platform

Every mechanism in this document is anchored to **one method**,
`KenedoPlatform::p()->getDirCustomization()` — and each platform adapter resolves it to a location
that its host's update mechanism cannot touch. The docs in this track write paths as
`data/customization/<x>` (the Joomla spelling); **resolve `<x>` against your platform's directory**:

| Platform | `getDirCustomization()` resolves to | Source |
|---|---|---|
| **Joomla** | `components/com_configbox/data/customization/` | `administrator/components/com_configbox/src/Host/Site/JoomlaPaths.php` |
| **WordPress** | `wp-content/plugins/configbox-customization/` — a **sibling directory of the `configbox` plugin**, deliberately outside it | `external/kenedo/platforms/wordpress/general.php` |
| **Magento 2** | the **`Rovexo_CbxCustomizations` module's** `view/customizations/` directory — conventionally `app/code/Rovexo/CbxCustomizations/view/customizations/` | `external/kenedo/platforms/magento2/general.php` |
| **Laravel** | `cbx/customization/` in the application's folder (setting `customization_dir` in `config/cbx.php`) | the host package's `src/Platform/LaravelPaths.php` |
| **Symfony** | `cbx/customization/` in the application's folder (setting `cbx.customization_dir` in `config/packages/cbx.yaml`) | the bundle's `src/Host/SymfonyHost.php` (`getCustomizationDir()`) |
| **Standalone** | `data/customization/` in the component | `src/Framework/Platform/Standalone/StandaloneSettings.php` |

Platform particulars:

- **WordPress:** plugin updates replace the whole `configbox` plugin folder, so the layer must live
  outside it. `configbox-customization` is **not a real WordPress plugin** — no plugin header, no
  activation; ConfigBox reads the directory itself. (The in-plugin `app/data/customization/` is the
  pre-3.3.0 **legacy** location, still exposed as `getOldDirCustomization()` for the 3.3.0 movers.)
- **Magento 2:** the layer sits inside a real (but skeletal) Magento module,
  `Rovexo_CbxCustomizations`, which declares `<sequence>Rovexo_Cbx</sequence>` so it
  loads after the base module; the module also carries any Magento-level overrides
  (routes/blocks/templates), while ConfigBox auto-discovers its own subtree at
  `view/customizations/` by the folder conventions in this track (`view/customizations/` is a
  ConfigBox convention, not a Magento area). If the module is not installed,
  `getDirCustomization()` falls back to a tmp path — i.e. the layer is effectively off. Assets are
  the one relocation: they live at the module's `view/base/web/` (Magento's static-content path),
  not under `view/customizations/assets/`.
- **Joomla:** `data/customization/` sits inside the component dir but is preserved across updates
  (the installer does not clear it).

> **Platform note (Laravel):** the folder belongs to the application and is committed with it; Composer
> never writes there. What the host package itself lets you change (views, settings, classes) is in the
> [Laravel platform guide](../platform/laravel/com_configbox_laravel_platform_guide.md#11-changing-it--the-customization-layer).

> **Platform note (Symfony):** the folder belongs to the application and is committed with it; Composer
> never writes there. What the bundle itself lets you change (your own class behind a contract, Twig
> templates, the back office's frame, services, listeners for CBX's events) is in the
> [Symfony platform guide](../platform/symfony/com_configbox_symfony_platform_guide.md#10-customizing)
> and in [Extending CBX on Symfony](../platform/symfony/com_configbox_symfony_extending.md).

**The golden rule:** never edit core files. Anything you change in `src/`, `controllers/`, `models/`,
`views/`, `external/kenedo/` or `helpers/` is lost on the next update. Put your change in `data/customization/`
instead, using the matching mechanism below.

---

## 2. The one resolution rule (and its variations)

Almost every mechanism is the **same idea**: build two candidate paths — a customization path and a core
path — and use one if it exists. The mechanisms differ only in **which path is preferred**. A
customization-first loader (e.g. PSP connectors, `helpers/psp.php`) checks `data/customization/` first
so your file *shadows* core; a core-first loader (the class loaders) checks core first so your file only
loads as a *new* addition. The shape is otherwise identical:

```php
$regularPath = KenedoPlatform::p()->getComponentDir($component) .'/controllers/'. $filename;  // core
$customPath  = KenedoPlatform::p()->getDirCustomization()       .'/controllers/'. $filename;  // customization

if ($path == '') {
    if (is_file($regularPath)) {                // class loaders are CORE-first:
        $path = $regularPath;                   //   core wins …
    }
    elseif (is_file($customPath)) {             //   … customization is the fallback (new files only)
        $path = $customPath;
    }
}
require_once($path);
```

> **Where the core classes are now.** The component's controllers, models and view classes live under
> `src/<Area>/Controllers/`, `Models/` and `Views/` as namespaced classes (all 544;
> `compat/mvc-map.php` lists them), and the framework under `src/Framework/`. Every old class name is an
> alias. The old class files in `controllers/`, `models/`, `views/<name>/view.html.php` and
> `external/kenedo/{classes,helpers,properties}/` are **gone**: a `require_once` of one stops the request
> (`cbx_services_breaking_changes.md#bc-core-file-paths`). Templates and XML files are where they were
> (`views/<name>/tmpl/`). A core class is found through the list; the file rule below is what finds
> **your** classes, and it never loads a file of the
> component's folder for a class that moved. Details: `cbx_services_breaking_changes.md#bc-mvc-names`.
>
> The example above is the file rule of the controller loader (`KenedoController::getController()`;
> `src/Framework/Mvc/ClassLocator.php`, `findFile()`). **All three class loaders — controllers, models,
> and view classes — are core-first**, so the customization `controllers/`/`models/`/`views/` folders add
> *new* classes and do not shadow existing core ones. To change an existing core class, extend it
> with a class under `CbxCustom` in `src/` (§3). Customization-*first* loaders (properties, PSP
> connectors, and the template chain) flip the two `is_file` checks. Rule condition types and calc
> term types are NOT among them: `ConfigboxCondition<Type>` / `ConfigboxCalcTerm<Type>` resolve before
> `CustomCondition<Type>` / `CustomCalcTerm<Type>`, so a custom type can add a name, never replace a
> stock one.

The mechanisms differ in **two dimensions**:

- **Resolution mode** — how the customization version takes effect:
  - **Customization-first shadow** (properties, PSP connectors): the loader checks
    `data/customization/` *first*, so your file is picked *instead of* the core file — you can shadow an
    existing core file **or** add a new one.
  - **Core-first / new-only** (controllers, models, view classes): the loader checks the **core** path
    first and only falls back to `data/customization/` when no core file of that name exists. This slot is
    for **new** controllers/models/views; it does **not** shadow an existing core one. See the ⚠ note after
    the table.
  - **Template fallback chain** (view templates): three candidates tried in order — Joomla template
    override → customization template → core template (first that exists is used).
  - **Merge / append** (model property injection, language overrides): your data is *combined* with the
    core data, not substituted for it.
  - **Eager pre-emption at boot** (system overrides, boot/settings hooks): your files are `require_once`'d
    early so a class/function you define is in memory *before* the core would lazily load its version. This
    is how you change an *existing* core class — including a core controller, model, or view.
  - **Registration** (events/observers): your code is *added to* a dispatch list and runs alongside core
    observers.
- **Naming contract** — what the file must be called and (for class-based mechanisms) what class/function
  it must declare. These are the contracts that trip people up; each guide states its contract precisely.

Keep these two questions in mind for any mechanism: *does mine replace or combine with the core's?* and
*what exactly must I name the file/class/function so the loader finds it?*

---

## 3. The extension-point map

Every supported extension point, the directory it lives in, how it resolves, and the dedicated guide.

| You want to … | Put it in `data/customization/` … | Resolution | Contract (file / class / fn) | Guide |
|---|---|---|---|---|
| Change a screen's HTML | `templates/<view>/<tmpl>.php` | Fallback chain (`KenedoView::renderView()`) | file named like the core template | `com_configbox_overriding_views_and_templates.md` |
| Add a **new** view's class logic | `views/<view>/view.html.php` (etc.) | New views only — see ⚠ note (`KenedoView::getView()`) | class `ConfigboxView<Name>` | `com_configbox_overriding_views_and_templates.md` |
| Add a **new** controller | `controllers/<name>.php` | New controllers only — see ⚠ note (`KenedoController::getController()`) | class `ConfigboxController<Name>` | `com_configbox_overriding_controllers_and_models.md` |
| Add a **new** model | `models/<name>.php` | New models only — see ⚠ note (`KenedoModel::getModel()`) | class `ConfigboxModel<Name>` | `com_configbox_overriding_controllers_and_models.md` |
| Add a new field type (widget) | `properties/<type>.php` + `properties/tmpl/<type>.php` | First-match shadow (`KenedoModel::getPropertyObject`) | class `KenedoProperty<Type>` | `com_configbox_custom_properties.md` — but check `../technical/com_configbox_property_types.md` first |
| Add a field to a **stock** model | `model_property_customization/<model>.php` | Merge (`KenedoModel::getProperties()`) | fn `customPropertyDefinitions<Model>()` | `com_configbox_extending_stock_models.md`; type from `../technical/com_configbox_property_types.md` |
| Add a new **question type** | `views/question_<type>/` (+ optional `question_types/ConfigboxQuestion<Type>.php`) | The **view folder** registers the type; the class is first-match (`ConfigboxQuestion.php`) | class `ConfigboxQuestion<Type>` | `com_configbox_custom_question_types.md` |
| Change what a selection *means* (its output value, comparable value, **order-line SKU**, validation) | `question_types/ConfigboxQuestion<Type>.php` | Sub-class, per question type | overridable methods on `ConfigboxQuestion` | `com_configbox_custom_question_types.md` §3 |
| Let rules compare, and formulas read, something about a **question** of your type | `question_types/ConfigboxQuestion<Type>.php` | Declared by the type: `getRuleFields()` / `getCalcFields()` / `getFieldValue()` (`ConfigboxQuestion.php`) | `ConfigboxQuestionField` objects | `com_configbox_custom_question_types.md` §3 |
| Add a rule condition about something that is **not** a question (stock, weekday, external data) | `rule_condition_types/CustomCondition<Type>.php` | New types only: both folders are included, and `ConfigboxCondition<Type>` resolves before `CustomCondition<Type>`, so a stock type cannot be shadowed (`ConfigboxCondition.php`) | class `CustomCondition<Type>` | `com_configbox_custom_rule_conditions.md` |
| Add a formula term about something that is not a question | `calc_term_types/CustomCalcTerm<Type>.php` | New types only, same resolution as conditions (`ConfigboxCalcTerm.php`) | class `CustomCalcTerm<Type>` | `com_configbox_custom_calc_term_types.md` |
| Make a product's **configuration code** your own way, or let another system give it out | `configuration_code_generators/<key>.php` | New generators only: the component's `classes/configuration_code_generators/` and `none` cannot be taken. Settings are fields `csetting_<key>_<name>`. See `com_configbox_configuration_codes.md` |
| Let another service say **where a visitor is** | `geolocation_providers/<key>.php` | New providers only: the component's `classes/geolocation_providers/` cannot be shadowed, `onConfigboxGeolocationProviders` can remove or replace one | class `CustomGeolocationProvider<Key>`; settings are fields `gsetting_<key>_<name>` | `com_configbox_geolocation_providers.md` |
| Draw an **image or a 3D model** of each configuration | `visualization_renderers/<key>.php` | New renderers only: the component's `classes/visualization_renderers/` and `store` cannot be taken, `onConfigboxVisualizationRenderers` can remove or replace one | class `CustomVisualizationRenderer<Key>`; settings are fields `vsetting_<key>_<name>` | `com_configbox_visualization_renderers.md` |
| Add a **materials row kind** — an algorithm deciding which parts a row needs (a run in segments, a stair per step) | `bom_row_kinds/<key>.php` | New kinds only: the component's `classes/bom_row_kinds/` resolves first, a shipped key cannot be shadowed (`ConfigboxBomRowKindRegistry.php`) | class `CustomBomRowKind<Key>` | `com_configbox_custom_bom_row_kinds.md` |
| React to a domain event | `custom_observers/<File>.php` (+ DB connector) | Registration, before/after core (`KenedoObserver`, `src/Framework/Events/Observers.php`) | class `Observer<File>` | `com_configbox_events_and_observers.md` |
| Add your screens to the back-office menu, or remove / reorder core entries | `custom_observers/<File>.php` (+ DB connector) | By-reference event on the menu definition (`src/Store/BackOffice/Menu/`) | method `onConfigboxGetAdminMenu(&$sections)` | `com_configbox_admin_menu.md` |
| Change a section, or add a line, on the back office's quote, order and company screens | `templates/<view>/<part>.php`, or `custom_observers/<File>.php` | Fallback chain per part; by-reference event | file named like the core part; method `onConfigboxGetDocumentFacts(&$facts, $document, $box, $record)` | `com_configbox_back_office_documents.md` |
| Change the colours of the sales territories map | `assets/css/custom.css` | CSS cascade (core tokens have no specificity) | `.cb-partner-map { --cbm-series-1: … }` | `com_configbox_sales_territories_map.md` |
| Add/replace a payment method | `psp_connectors/<name>/` | First-match shadow (`helpers/psp.php`) | connector file layout | `com_configbox_payment_connectors.md` |
| Change one method of a **service** (a class under `Rovexo\CbxCore\`) | `src/<Area>/<Class>.php` | Your class extends the service and is used in its place (`src/Framework/Container.php`) | class `CbxCustom\<Area>\<Class>` | `com_configbox_service_classes.md` |
| Add a **filter to the quote lists** (back office and the storefront page of the people who price) | `src/Sales/Quotes/Filters/<Name>.php` | Every class in the folder that extends `QuoteListFilter` is a filter (`src/Sales/Quotes/QuoteListFilters.php`) | class `CbxCustom\Sales\Quotes\Filters\<Name>` | `com_configbox_back_office_documents.md` §5 |
| Change one method of a **controller, model or view class** of the component (all of them are under the namespace; `compat/mvc-map.php` lists them) | `src/<Area>/{Controllers,Models,Views}/[Admin/]<Class>.php` | Your class extends the component's and is made in its place by `getModel()`, `getView()`, `getController()` and a request (`src/Framework/Mvc/ClassLocator.php`) | class `CbxCustom\<same path>` | `cbx_upgrade_to_services.md#r-mvc-override` |
| Add a controller, model or view of your own **as a namespaced class** (the old way in `controllers/`, `models/`, `views/` keeps working) | `src/<Area>/{Controllers,Models,Views}/[Admin/]<Name>{Controller,Model,View}.php` | Found by its short name: the class's `SLUG`, else its name without the kind, lower case | class `CbxCustom\<Area>\Controllers\<Name>Controller` | `cbx_upgrade_to_services.md#r-mvc-new` |
| Replace a **whole** core class (a helper without a service; copies from earlier versions) | `system_overrides/<Class>.php` | Eager pre-emption at boot (`helpers/overrides.php`) | same class name as core | `com_configbox_system_overrides_and_boot_hooks.md` |
| Run code/SQL at boot or DB-connect | `system_overrides/` (incl. `getInitQueries.php`) | Eager include; the queries run in `KenedoDatabase::createDatabaseLink()` | fn `getPostDbConnectQueries()` etc. | `com_configbox_system_overrides_and_boot_hooks.md` |
| Change displayed text | `language_overrides/<tag>/overrides.ini` | Merge (`KText::getLanguageFiles()`) | INI keys | `com_configbox_language_overrides.md` |
| Add CSS / JS modules | `assets/css/…`, `assets/javascript/…` | the `configbox/custom` names in the import map (`ConfigboxViewHelper::getScriptModules()`), RequireJS for AMD scripts (`assets/main.js`) | an ES module (`import`/`export default`) or AMD `define(...)` | `com_configbox_assets_and_amd.md` |
| Add a site-specific CLI command | `cli/commands.php` | Read when a call can be about it (`Framework\Console\CustomCommands`) | file returns name → `callback` defs | `com_configbox_custom_cli_commands.md` |
| Add a CLI command with its own name, options and help | `src/Commands/<Name>Command.php` | `Framework\Console\CommandList` | extends `Framework\Console\Command` | `com_configbox_custom_cli_commands.md` |
| Replace a CLI command of the component | `src/<Area>/Commands/<Name>Command.php` | `Framework\Console\CommandList` | same path under `CbxCustom\`, extends the component's | `com_configbox_custom_cli_commands.md` |
| Add a DB column/table a customization needs | `updates/<version>.php` | Customization migration track | versioned, idempotent script | `technical/com_configbox_migrations.md` |

> ⚠️ **The class loaders are "core wins" — they add new classes, they don't shadow core.** All three
> class loaders check the **core** path first and fall back to `data/customization/` only when **no core
> file of that name exists**:
> - **Controllers** — `KenedoController::getController()`. The customization `controllers/` slot is for **new
>   controllers** only; it does **not** shadow an existing core controller.
> - **Models** — `KenedoModel::getModel()`. The customization `models/` slot is for **new models** only;
>   it does **not** shadow an existing core model.
> - **Views (classes)** — `KenedoView::getView()`. For **new views** only; does **not** shadow an
>   existing core view.
>
> So to change an **existing core controller, model, or view** you cannot drop a same-named file in the
> customization `controllers/`/`models/`/`views/` folder (the check warns: `override.shadow`). To replace
> one method, write a class under `CbxCustom` at the component class's path in `src/`
> (`cbx_upgrade_to_services.md#r-mvc-override`): no copy of the class is needed. Beyond that: for the data shape of a **model**, use
> `model_property_customization/`; for the markup of a **view/screen**, a **template** override. A whole copy
> of the class in `system_overrides/` still works, but has to be compared after every update. **Templates** (not view classes) *do* follow
> the "customization wins" fallback chain. See `com_configbox_overriding_controllers_and_models.md` and
> `com_configbox_overriding_views_and_templates.md` §3.1.

> **System overrides are an escape hatch, not the default.** Prefer the targeted mechanism (override the
> specific controller/model/view/template/service). Reach for `system_overrides/` only when the thing you must
> change is a helper class with no service behind it — and know that replacing the *whole*
> class means you inherit the maintenance of keeping it in sync with core updates.

---

## 4. Decision guide — pick the smallest mechanism

Work top-down; stop at the first row that fits. Smaller mechanisms are less code to maintain across
updates.

1. **Only the wording/labels change?** → `language_overrides/` (no PHP at all).
2. **Only the markup/layout of one screen?** → a **template** override (`templates/<view>/…`). No class.
3. **A field needs adding to an existing admin form/list?** → **model property injection**
   (`model_property_customization/`) + a migration for the column. No core edits. Pick its `type`
   from the shipped catalogue: `../technical/com_configbox_property_types.md` §4.
4. **A field type/widget that doesn't exist yet?** → a **custom property** (`properties/`). Check
   the catalogue first — `../technical/com_configbox_property_types.md`, one article per type under
   `../technical/property-types/`. One of the ~28 shipped types usually fits, and a `string` with
   `USE_TEXTAREA`, a `dropdown` fed by a `modelMethod`, or a `json` column covers most of what people
   write a new class for.
5. **Behavior of one controller action or model method?** → first look for an observer or a hook (7.). If
   none fits, write a class under `CbxCustom` at the component class's path in `src/` that extends it and
   holds the changed method only (`cbx_upgrade_to_services.md#r-mvc-override`). A file of your own with
   the core class's short name in the per-type `controllers/`/`models/` folders does not do it: those
   folders can't shadow an existing core class — they're core-first.
6. **Conditional-logic vocabulary (rules)?** → if the condition is about a **question**, declare a
   field on the question type (`getRuleFields()`); a **custom rule condition type** only for a source
   that is not a question (stock, weekday, external data). Pricing has the same split:
   `getCalcFields()` on the type, a custom calc term type for other sources.
7. **You need to *react* to something happening (order placed, record stored, user logs in)?** →
   an **event observer** (`custom_observers/`). This is additive and the safest way to inject logic.
8. **A payment integration?** → a **PSP connector**.
9. **Custom front-end interactivity/styling?** → **assets** (CSS + JS modules under `assets/`), wired via the
   `configbox/custom` names, or attached to a property (see the properties guide §8).
10. **Products should be found by your own data (a custom field, an article number, an ERP code)?** →
    declare it to the **site search** document: `'siteSearch'` on a property, or an observer for
    `onConfigboxGetSearchIndexFields`. See
    [customizing the site search](com_configbox_site_search_customizing.md).
11. **Work an operator or cron initiates (exports, imports, one-off fixes)?** → a **custom CLI command**
    (`cli/commands.php`, surfaced as `wp configbox custom <command>`). Additive and isolated: a broken
    commands file cannot affect the stock CLI suite.
12. **None of the above — you must change a method of a core class?** → a class under `CbxCustom` in
    `src/` that extends the controller, model, view class or service. Only for a helper without a service:
    `system_overrides/`, accepting the sync cost. Consider asking the vendor for a hook instead.

A useful tie-breaker: **prefer "combine/add" mechanisms (observers, property injection, language
overrides) over "replace" mechanisms (class shadows, system overrides)** — additive changes don't drift
out of sync when the core file they would have replaced gets updated.

---

## 5. Layer layout (full)

```
data/customization/                       ← getDirCustomization(); gitignored, upgrade-safe
  controllers/<name>.php                  ← a NEW controller (ConfigboxController<Name>); does NOT shadow a core controller
  models/<name>.php                       ← a NEW model (ConfigboxModel<Name>); does NOT shadow a core model
  views/<view>/…                          ← a NEW view class; does NOT shadow a core view
  templates/<view>/<tmpl>.php             ← override a view template (markup only)
  properties/<type>.php + tmpl/<type>.php ← custom Kenedo property type
  model_property_customization/<model>.php← inject property defs into a stock model
  question_types/ConfigboxQuestion<Type>.php ← custom question type class, incl. its rule/calc fields
  rule_condition_types/CustomCondition<Type>.php ← rule condition type for a non-question source
  calc_term_types/CustomCalcTerm<Type>.php ← calc term type for a non-question source
  configuration_code_generators/<key>.php ← configuration codes (CustomConfigurationCodeGenerator<Key>)
  geolocation_providers/<key>.php ← geolocation services (CustomGeolocationProvider<Key>)
  visualization_renderers/<key>.php ← images and 3D models (CustomVisualizationRenderer<Key>)
  bom_row_kinds/<key>.php                 ← materials row kind (CustomBomRowKind<Key>)
  custom_observers/<File>.php             ← event observers (registered via DB connectors)
  psp_connectors/<name>/                  ← payment connectors
  src/<Area>/<Class>.php                  ← a service class of your own (CbxCustom\<Area>\<Class>), extends the component's
  src/<Area>/Models/<Name>Model.php       ← a model (Controllers/, Views/ alike): a method of a moved core class replaced, or a class of your own
  src/Sales/Quotes/Filters/<Name>.php     ← a filter of your own in the quote lists (extends QuoteListFilter)
  system_overrides/<Class>.php            ← eager class/function pre-emption at boot
  system_overrides/getInitQueries.php     ← SQL run right after each DB connect
  language_overrides/<tag>/overrides.ini  ← text overrides per language tag
  assets/css/…  assets/javascript/…       ← custom CSS + JS modules (configbox/custom)
  cli/commands.php                        ← custom CLI commands (`wp configbox custom <command>`)
  updates/<version>.php                   ← customization-track DB migrations
```

Two paths people confuse with the customization layer but which are **separate**:

- **`data/store/private/settings/`** — `getDirCustomizationSettings()`
  (`general.php`). Boot-time settings/override PHP files loaded by `loadOverrideFiles()` *before* the
  `system_overrides/` files (`helpers/overrides.php`). Covered in the boot-hooks guide.
- **Joomla template overrides** — `getTemplateOverridePath(...)` under the active site template, tried
  *before* `data/customization/templates/` in the template chain (`KenedoView::renderView()`). This is the
  Joomla-native override slot; the customization slot is the platform-neutral one.

---

## 6. Cross-cutting rules (apply to every guide)

- **Override the minimum.** Subclass and override one method; copy one template and change a few lines.
  Never copy a whole core file to change one part of it — you inherit its future bug fixes as drift.
- **Escape on output, sanitize on input.** SQL is traditionally hand-built mysqli: `getQuoted()`
  backtick-quotes **identifiers**, `getEscaped()` escapes **values** (add the surrounding quotes
  yourself) — or bind values with `setPreparedQuery($sql, $params)` and skip manual escaping
  entirely. In templates use `hsc()`;
  validate/normalize request data before it touches a query. (The database layer in full:
  `technical/com_configbox_kenedo_database.md`.)
- **Schema changes go through migrations.** A property/model maps existing columns; it never creates them.
  Deliver any new column/table via a customization migration (`updates/<version>.php`), guarded with
  `ConfigboxUpdateHelper::tableFieldExists()`/`tableExists()`. See `technical/com_configbox_migrations.md`.
- **Match the surrounding idioms.** No namespaces, no PSR-4, static singletons, PHP templates, script modules
  served without a build step. Follow Kenedo conventions, not modern Joomla/PSR ones.
- **Verify, then pin it with a test of your own.** Exercise the real admin form / frontend flow after every
  change, including XHR-injected views (many admin forms load via XHR, not full reloads). The core's
  end-to-end suite does not know your customization — see
  [Testing your customization](#testing-your-customization).
- **Customization wins — so don't shadow by accident.** A file at `data/customization/properties/string.php`
  replaces the built-in `string` type install-wide. Use a fresh name unless replacement is the goal.

### Testing your customization

CBX's core is covered by an end-to-end suite (Playwright, several hundred specs driving a real dev site
through the storefront, the admin, the HTTP/MCP APIs and the CLI). What it proves is listed in the component's `docs/testing/feature-checklist.md`. It knows nothing about your
customization, and it does not ship with the component — so a customization needs tests of its own:

- **Test the behaviour, through the real site.** A browser test (Playwright, Cypress, Selenium) that loads
  the admin form or the configurator page your change touches and asserts what a user sees. Run it against
  a staging copy of the shop, never production.
- **Seed through the public surfaces.** Create the products, questions and customers a test needs through
  the entity API (`technical/com_configbox_entity_api.md`) or the admin forms, and delete them afterwards,
  so the test does not depend on hand-made data.
- **Cover the XHR path.** Many admin forms are injected without a page load; assert after the injection,
  not only after a full reload.
- **Wait for the page's JavaScript.** Check that the script loader is defined
  (`typeof window.cbrequire === 'function'`) before calling into it, or the test fails at random on a cold
  page load.
- **Run them after every component update.** That is when an override goes stale; the test tells you
  before your customers do.

---

## 7. Prerequisites & reading order

Read `technical/com_configbox_kenedo_mvc.md` first if the Kenedo MVC model (controllers → models →
properties → views/templates) is unfamiliar; this overview assumes that vocabulary.

Suggested path through this folder:

1. **This overview** (the map and the decision guide).
2. `com_configbox_overriding_views_and_templates.md` — the most common task (change a screen).
3. `com_configbox_extending_stock_models.md` + `com_configbox_custom_properties.md` — add data/fields.
4. `com_configbox_overriding_controllers_and_models.md` — change behavior.
5. `com_configbox_events_and_observers.md` — react to events (the safest injection point).
6. The domain/integration guides — `com_configbox_custom_rule_conditions.md`,
   `com_configbox_custom_bom_row_kinds.md`, `com_configbox_configuration_codes.md`, `com_configbox_configuration_links.md`, `com_configbox_geolocation_providers.md`, `com_configbox_visualization_renderers.md`,
   `com_configbox_payment_connectors.md`, `com_configbox_delivery_methods.md`, `cbx_carriers_and_shipments.md`,
   `cbx_dispatch.md`, `com_configbox_catalogue_translation.md`. The full list is in `docs/customization/README.md`.
7. `com_configbox_assets_and_amd.md`, `com_configbox_language_overrides.md` — presentation polish.
8. `com_configbox_system_overrides_and_boot_hooks.md` — last-resort class replacement and code at boot.

---

## See also

- `customization/cbx_upgrade_to_services.md` — bringing an existing customization up to the service
  architecture (`src/`, `Rovexo\CbxCore\`): the check, a recipe per finding, a verification checklist. Written
  for AI coding agents as well. `customization/cbx_services_breaking_changes.md` lists every difference.
- `customization/com_configbox_custom_properties.md` — the first and most complete guide (the style/depth
  bar for this track).
- `technical/com_configbox_kenedo_mvc.md` — the framework these mechanisms hook into.
- `technical/com_configbox_migrations.md` — delivering the schema a customization needs.
- `src/Framework/Mvc/Controller.php`, `…/Model.php`, `…/View.php` — the loaders
  that implement the resolution rule.
- `helpers/overrides.php`, `src/Framework/Events/Observers.php` — the boot-override and observer
  mechanisms.
