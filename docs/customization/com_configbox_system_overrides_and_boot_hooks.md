# Customization — System Overrides & Boot Hooks (the escape hatch)

The **last-resort** customization mechanism: replacing a framework/helper **class** that has no per-type
loader, and running your own **PHP at boot** (or at DB-connect) — defining global hook functions, registering
script modules, seeding settings. These are the most powerful and the most dangerous tools in the layer,
because a class override replaces the *whole* class and you inherit the job of keeping it in sync with every
core update.

Reach for this only when a targeted mechanism doesn't fit. To change **one method of a controller, a model,
a view class or a service** you do not need it: a small class under `CbxCustom` in the customization folder's
`src/` does that without a copy (§3.1). It is also where the **boot-time hook functions** other guides
reference live (`cbGetCustomScriptModules`, `getPostDbConnectQueries`, …).

Read `com_configbox_customization_overview.md` first. All paths are relative to the component root
`docroot/components/com_configbox/`. File references can move between versions:
check them against the code of your installation.

---

## 1. Why this is the escape hatch (use a targeted mechanism first)

Before using anything here, confirm none of these fits — they're smaller and don't drift:

| To change… | Prefer | Not this |
|---|---|---|
| Add a **new** controller (no core file of that name) | customization `controllers/` | system_overrides |
| One **method** of a controller, model or view class | a class under `CbxCustom` in `src/` (§3.1) | system_overrides |
| One **method** of a service | the same, for the service ([Service classes](com_configbox_service_classes.md)) | system_overrides |
| A model's **data/fields** | `model_property_customization/` | system_overrides |
| A model's behavior by **reacting** to store/copy/delete | an **observer** | system_overrides |
| A screen's markup | a **template** override | system_overrides |
| Displayed text | `language_overrides/` | system_overrides |

`system_overrides/` is justified when the thing you must change is a **helper class** that has no service
behind it, **and** reacting/extending isn't enough. Even then, prefer asking the vendor for a hook.

---

## 2. How the boot override works (and its one hard limit)

CBX's class autoloader is **lazy**: `init.php` only *registers* class→path mappings
(`KenedoAutoload::registerClass()`), and a class file is `require`d **the first time that class is
referenced** (`KenedoAutoload::loadClass()`, `external/kenedo/classes/KenedoAutoload.php`). Nothing
core is loaded just by booting.

At the end of boot, `init.php` fires `onConfigboxInitialized` (`helpers/init.php`), which runs
`ObserverSystem::onConfigboxInitialized()` → **`ConfigboxOverridesHelper::loadOverrideFiles()`**
(`observers/System.php`). That method **eagerly `require_once`'s** your override files
(`helpers/overrides.php`). So a class you *define* in a `system_overrides/` file is **already in
memory** before core code first references that class name — and because the class now exists, PHP's
autoloader is **never invoked for it**, so the core file that would have defined it is **never loaded**.
That's the whole trick: **you occupy the class name first.**

```php
// helpers/overrides.php (abridged) — runs at onConfigboxInitialized
$folder = KenedoPlatform::p()->getDirCustomizationSettings();          // 1) settings dir first
foreach (sorted($folder/*.php) as $file) require_once($file);

$folder = KenedoPlatform::p()->getDirCustomization().'/system_overrides';  // 2) then system_overrides
foreach (sorted($folder/*.php) as $file) require_once($file);          // (display_errors on for these)
```

> ⚠️ **The hard limit: a class can't already be loaded.** Eager pre-emption only works for classes **not
> yet referenced** when `loadOverrideFiles()` runs. If some code touched the core class *before*
> `onConfigboxInitialized` (so its file was already `require`d), then defining the same class name in
> `system_overrides/` causes a **fatal "cannot redeclare class"**. In practice most domain/helper classes
> are loaded well after boot, so this works — but **verify** your target isn't loaded during early boot,
> and test.

The same holds for controllers, models and view classes (`KenedoController::getController()`,
`KenedoModel::getModel()`, `KenedoView::getView()`): a class that is declared under the old name
(`ConfigboxControllerCart`) when the object is made is used, and the component's class in `src/` is not
loaded (`src/Framework/Mvc/ClassLocator.php`). A copy made for an earlier version goes on working that way.

> ⚠️ **Needs Joomla package 4.0.1, WordPress 4.0.2, Magento 4.0.3 or later.** In older versions the loaders of controllers, models and views
> require the core file without looking whether the class exists, so an override of one of them stops
> the whole site with *Cannot redeclare class*. Helpers and framework classes are not affected.

Your file **declares the whole class** (§3): a copy of core's, with your change in it. A class cannot
extend the core class of the same name: PHP has room for one class per name, and loading the core file
takes that name. `class_alias()` does not help. It gives the class a second name and leaves the first one
taken, so declaring it again is fatal. (Earlier versions of this page recommended that pattern. It never
worked.)

### 2.1 Load order & the `_` prefix

Within each folder, files are sorted with **underscore-prefixed names first**, then case-insensitive alpha
(`ConfigboxOverridesHelper::loadOverrideFiles()`). Use a leading `_` on a file that must load before the others (e.g. a
base class your other overrides extend). The **settings dir loads before `system_overrides/`**, so settings
files can define things the overrides rely on.

---

## 3. Overriding a class via `system_overrides/`

First the way that needs no copy (§3.1), then the replacement of a whole class (§3.2).

### 3.1 Controllers, models and views

The component's controllers, models and view classes are in `src/<Area>/Controllers/`, `Models/` and `Views/`.
To change a method, write a class at the same path under `CbxCustom` in the customization folder's `src/`. It
extends the component's class and holds only what you change:

1. Look the class up in `compat/mvc-map.php`: `ConfigboxControllerCart` is
   `Rovexo\CbxCore\Sales\Controllers\CartController`, in `src/Sales/Controllers/CartController.php`.
2. Write the file at the same path in `data/customization/src/`, with `CbxCustom` in the place of
   `Rovexo\CbxCore`.
3. Declare the method as the component does: add no types to it, and leave `protected` what is `protected`.
4. In a file with a namespace, every other class needs a `use` line or a leading backslash (`\KText`).

```php
<?php
// data/customization/src/Sales/Controllers/CartController.php

namespace CbxCustom\Sales\Controllers;

class CartController extends \Rovexo\CbxCore\Sales\Controllers\CartController
{
    function addProductToCart() {
        // your change
        parent::addProductToCart();
    }
}
```

Your class is made wherever the component makes the object: `getController()`, `getModel()`, `getView()` and a
request. A view you extend this way keeps its templates and their overrides in `templates/<view>/`. A wrong
path gives no error, the class is just never made: the upgrade guide says
[how to see which class is made](cbx_upgrade_to_services.md#r-mvc-override).

**You have a copy in `system_overrides/` from an earlier version?** It goes on working, but every update can
change the class it was copied from: compare it with the class in `src/` after each update. Better, turn it
into a class as above with the changed methods only and delete the copy
([the steps](cbx_upgrade_to_services.md#r-mvc-override)). Do not keep both: both are in effect then, and the
customization check warns (`override.both`).

### 3.2 Helpers

**A helper that hands its work to services** (it has the line `const CBX_FACADE`): replace the service, not the
helper. The services behind a helper are named in the helper's own methods. For the price format of
`ConfigboxCurrencyHelper::getFormatted()`:

```php
<?php
// data/customization/src/Pricing/PriceFormatter.php

declare(strict_types=1);

namespace CbxCustom\Pricing;

class PriceFormatter extends \Rovexo\CbxCore\Pricing\PriceFormatter
{
    public function format(float $price, bool $symbol = true, bool $emptyOnZero = false, int $decimals = 2): string
    {
        // your altered formatting
        return parent::format($price, $symbol, $emptyOnZero, $decimals);
    }
}
```

A copy of such a helper in `system_overrides/` still answers the old static calls, but new code asks the
service, which asks your copy only for some methods
([bc-copy](cbx_services_breaking_changes.md#bc-copy)). Guide: [Service classes](com_configbox_service_classes.md).

**A helper without a service** can only be replaced as a whole: declare the class with the same name in
`data/customization/system_overrides/`. There is no `parent::`, so **start from the core class** and edit a
copy, keeping the diff small.

```php
<?php
// data/customization/system_overrides/ConfigboxRatingsHelper.php - a copy of helpers/ratings.php
defined('CB_VALID_ENTRY') or die();

// Same class name as core → this definition wins (loaded before core would autoload it).
class ConfigboxRatingsHelper {

    // … copy the core class body, change only what you need …

    static function getStarsText($rating) {
        // CUSTOM: your text
    }

    // … all other core methods reproduced verbatim …
}
```

Replace `__DIR__` where the copy uses it: it now points to `system_overrides/`.

> **You now own this class.** Every core bug fix or change to it in future updates will *not* reach your
> install — your copy shadows it. **Re-diff against the core class after every component update.** If the
> class is large, consider whether an observer or a different seam avoids the copy.

---

## 4. Boot hook functions (run code, register hooks)

`system_overrides/` files (and settings-dir files) are plain PHP run at boot, so they're also where you
**define the global functions** other parts of CBX look for. The framework calls a function *if it
exists*:

| Function | Read by | Purpose | Guide |
|---|---|---|---|
| `cbGetCustomScriptModules()` | `helpers/view.php` | name script modules in the import map, or put yours in the place of one of the component's | `com_configbox_assets_and_amd.md` §5 |
| `cbGetCustomRequirePaths()` | `helpers/view.php` | the same for libraries in the AMD format: RequireJS module paths (`appConfig.customPaths`) | `com_configbox_assets_and_amd.md` §5 |
| `cbGetCustomRequireShims()` | `helpers/view.php` | add RequireJS shims | `com_configbox_assets_and_amd.md` §5 |
| `getPostDbConnectQueries()` | `external/kenedo/classes/KenedoDatabase.php` | SQL to run right after each DB connect (§5) | this guide |
| `postMakeSelection(&$response)` | `ConfiguratorPageController::sendResponse()` (`src/Configurator/Controllers/ConfiguratorPageController.php`) | append data to EVERY makeSelection response — the seam for anything a widget must update live per selection change (a composed product code, a stock indicator). The parameter is by reference; add keys, never replace the array. A frontend module reads them off the `serverResponseReceived` event | `com_configbox_custom_question_types.md` (the code-composition pattern) |
| `getReleaseNumber()` | `helpers/view.php` | append a custom token to the asset cache-buster (`?version=`), so customization CSS/JS updates invalidate browser caches — bump the returned string whenever customization assets change; an empty string adds nothing | `com_configbox_assets_and_amd.md` |

```php
// data/customization/system_overrides/_hooks.php  (leading _ → loads early)
<?php
defined('CB_VALID_ENTRY') or die();

function cbGetCustomScriptModules() {
    return array('mylib' => KenedoPlatform::p()->getUrlCustomizationAssets().'/javascript/vendor/mylib.esm.js');
}
```

> These are **plain global functions**, not classes — so they don't hit the redeclare limit (§2). Defining
> them in `system_overrides/` (or the settings dir) is the supported way to register boot-time hooks.

---

## 5. The DB-connect hook — `getInitQueries.php`

Separate from the `loadOverrideFiles()` flow and fired **earlier**: right after each database connection,
`KenedoDatabase` includes `system_overrides/getInitQueries.php` (if present) and runs the queries returned
by `getPostDbConnectQueries()` (`external/kenedo/classes/KenedoDatabase.php`):

```php
// data/customization/system_overrides/getInitQueries.php
<?php
defined('CB_VALID_ENTRY') or die();

function getPostDbConnectQueries() {
    return array(
        "SET SESSION sql_mode = ''",          // e.g. relax a strict mode for legacy data
        "SET SESSION group_concat_max_len = 1000000",
    );
}
```

Use it for **session-level DB settings** the whole request needs (SQL mode, timezone, concat limits). It
runs on **every** connection — keep the list short and side-effect-free. This file is special-cased by
name; it does not need a class.

On a host that hands its own connection to CBX (`SharedConnection`) it is not run: that connection belongs to the application.

---

## 6. Boot-time settings files (`data/store/private/settings/`)

`loadOverrideFiles()` loads a **second** set of PHP files first: those in
`getDirCustomizationSettings()` = `data/store/private/settings/` (`general.php`). Same eager
`require_once`, same `_`-first ordering, loaded **before** `system_overrides/`. This is a separate slot from
`data/customization/` (it lives under `data/store/private/`), intended for **install-local boot settings**
(e.g. defining constants/hook functions for one deployment). For shipped/versioned customization code,
prefer `system_overrides/`; use the settings dir for per-install boot tweaks that shouldn't travel with the
code. Both run at the same boot point and can define the hook functions in §4.

---

## 7. Deployment checklist

```
data/customization/
  src/<Area>/…/<Class>.php  ← change methods of a controller, model, view class or service (extends core's)
  system_overrides/
    _<base>.php             ← (optional) loads first (leading underscore) — e.g. a shared base
    <Class>.php             ← replace a helper class (same class name; reproduce unchanged methods)
    _hooks.php              ← define cbGetCustomScriptModules, postMakeSelection, etc.
    getInitQueries.php      ← getPostDbConnectQueries() — SQL per DB connect (special-cased)
data/store/private/settings/
    *.php                   ← per-install boot settings (loaded before system_overrides, not shipped code)
```

1. **Exhaust targeted mechanisms first** (§1). Only override a class if nothing smaller fits.
2. **Confirm the target isn't loaded during early boot** (the redeclare limit, §2) — test on a real page.
3. **A controller, model, view class or service:** write the class under `CbxCustom` in `src/` (§3.1, §3.2).
   **A helper without a service:** define the class in `system_overrides/<Class>.php`, a copy of the core
   class with the same name and your changes (§3.2). Use a leading `_` if another override must load after a
   shared base.
4. **For hooks/boot code**, define plain functions (`cbGetCustomScriptModules`, `getPostDbConnectQueries`,
   …) — these are safe and don't hit the redeclare limit (§4–§5).
5. **For per-install boot tweaks**, use `data/store/private/settings/` instead of shipping a system override
   (§6).
6. **Verify manually** — exercise the affected behavior, watch the error log (system overrides run with
   `display_errors` on, `overrides.php`), and confirm DB-connect queries took effect. The core's end-to-end suite does not know your customization, so add a test of your own
   ([Testing your customization](com_configbox_customization_overview.md#testing-your-customization)).
7. **After every component update, re-diff each overridden class** against the new core version — this is
   the standing maintenance cost of this mechanism.

---

## 8. Conventions & gotchas

- **Escape hatch, not default.** Prefer controllers/templates/property-injection/observers/language-overrides;
  override a class only when no per-type seam exists (§1).
- **Same class name wins by loading first** — but only if the class **isn't already loaded** when overrides
  run; otherwise it's a fatal redeclare (§2). A class in `system_overrides/` is a whole class, never a
  subclass of core's (that is what `CbxCustom` in `src/` is for, §3.1): don't `require` the core file in it, and don't try `class_alias()` (§2).
- **You inherit maintenance.** A replaced class won't get core updates; re-diff after every upgrade. Keep
  overrides minimal.
- **`_`-prefixed files load first**, settings dir before `system_overrides/` (§2.1, §6).
- **Hook functions are plain functions** — safe to define here (`cbGetCustomScriptModules`,
  `cbGetCustomRequirePaths`, `getPostDbConnectQueries`) (§4–§5).
- **`getInitQueries.php` runs on every DB connect** — keep it minimal, session-level only (§5).
- **Settings dir is per-install, not shipped code** (`data/store/private/settings/`) — different intent from
  `data/customization/` (§6).
- **No top-level side effects beyond what you intend** — these files run at boot, eagerly, every request.
  Guard with `defined('CB_VALID_ENTRY') or die();`.
- **Escape/sanitize as everywhere** — `getQuoted()` backtick-quotes **identifiers**, `getEscaped()`
  escapes **values** (inside quotes you add) — or bind values with `setPreparedQuery($sql, $params)`
  and skip manual escaping.

---

## See also

- `com_configbox_customization_overview.md` — the extension-point map (this is the **eager pre-emption /
  boot-include** mechanism) and the per-kind precedence rules that route here.
- `com_configbox_overriding_controllers_and_models.md` — changing the behavior of an existing core
  **controller**, **model** or view class (the per-type folders are core-first).
- `cbx_upgrade_to_services.md` — from a copy to a `CbxCustom` class, step by step.
- `com_configbox_assets_and_amd.md` §5 — `cbGetCustomScriptModules`, `cbGetCustomRequirePaths` and
  `cbGetCustomRequireShims` (defined here).
- `com_configbox_events_and_observers.md` — usually a safer alternative to replacing a class.
- `helpers/overrides.php` — `loadOverrideFiles()`: the two folders, `_`-first ordering, eager include.
- `helpers/init.php` + `observers/System.php` — the boot point that triggers overrides.
- `external/kenedo/classes/KenedoAutoload.php` — the lazy autoloader that makes pre-emption possible.
- `external/kenedo/classes/KenedoDatabase.php` — the `getInitQueries.php` / `getPostDbConnectQueries`
  hook.
