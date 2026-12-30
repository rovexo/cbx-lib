---
description: "Every difference a customization can feel after CBX moved its code under src/ (services, the framework, controllers, models and views; the old class files are gone) and renamed its tables to cbx_: what changed, how it shows, who is affected, what to do and how to verify it."
---

# Breaking changes of the service architecture

CBX moved its PHP code under `src/`, into the namespace `Rovexo\CbxCore\…`: the logic became **services**
(typed classes), and the framework (Kenedo) and the component's controllers, models and view classes moved
there as they were. Every old **name** still works; the old class **files** are gone
([bc-core-file-paths](#bc-core-file-paths)). The component's tables are renamed to `cbx_…`, its scripts
became ES modules, and old libraries were replaced. This page lists every difference a customization can
feel. It is written for the person or the AI agent that brings a customization folder up to date.

- **How to do the work:** [Upgrading a customization to the service architecture](cbx_upgrade_to_services.md).
- **What a service class is:** [Service classes in `src/`](com_configbox_service_classes.md).
- **Changes of the data model from CBX 3 to CBX 4** (renamed tables, models and fields) are a different
  subject: [Migrating to CBX 4](../migration-to-cb4/README.md) and its
  [log](../migration-to-cb4/breaking-changes-log.md).
- **This page starts at the release before the move to `src/`.** A store on an older CBX 4 release gets, in
  the same update, everything that log lists above its version. The largest of it is the **request guard**:
  a task whose name starts with a verb that changes something (`update…`, `send…`, `run…`, `submit…`) answers
  only a POST with the form token, so a webhook, an API endpoint or a link of the store that names such a task
  answers 403 or 405, and no rule of the check sees it. How to tell whether the store is affected and what to
  do: [Where the store comes from](cbx_upgrade_to_services.md#where-from) and
  [r-task-guard](cbx_upgrade_to_services.md#r-task-guard).
- **Code of the store outside the customization folder** (its site template, its own plugins, console scripts)
  feels every entry of this page too and is read by nothing unless you point the check at it:
  [Store code outside the customization folder](cbx_upgrade_to_services.md#outside-the-folder).

## Read this first: most code needs no change

| This keeps working unchanged | Why |
|---|---|
| Calls of the old static names: `ConfigboxCurrencyHelper::getFormatted()`, `ConfigboxUserHelper::getUser()`, `ConfigboxCacheHelper::getTranslation()` and so on | The old class is still there. Each of its public static methods forwards to a service: 1,603 methods of 63 classes, listed in `compat/map.php` |
| Constants of the old classes (`ConfigboxUpdateHelper::TARGET_CHARSET`, `ConfigboxWebhookEvents::QUOTE_UPDATED` …) | They stay on the old class |
| `KText`, `KLog`, `KLink`, `KenedoObserver`, `KenedoHtml`, the Kenedo helpers, the Kenedo exceptions | Moved under `Rovexo\CbxCore\Framework` as they were. The old name is an alias of the same class, with every method ([bc-framework-names](#bc-framework-names)) |
| `KRequest`, `KSession`, `KenedoPlatform` | Not moved. Their methods are as they were |
| Your own controllers, models and views in `controllers/`, `models/`, `views/` of the customization folder | Found by the same rule as before. Their base classes `KenedoModel`, `KenedoController`, `KenedoView` moved and keep their names as aliases: `extends KenedoModel`, a type hint, `instanceof` and `catch (KenedoException $e)` are as they were |
| The component's controllers, models and views by their old names: `KenedoModel::getModel('ConfigboxModelProducts')`, `KenedoView::getView()`, `extends ConfigboxViewQuestion`, a request with `controller=cart` | The classes moved under `src/` (all 544). Every old name is an alias of the same class ([bc-mvc-names](#bc-mvc-names)). The old **files** are gone: a line that loads one by its path fails ([bc-core-file-paths](#bc-core-file-paths)) |
| Template overrides and `$this->renderView('part')` | Not moved (one part differs: [bc-template-parts](#bc-template-parts)) |
| `model_property_customization/`, own property types in `properties/` | Not moved. The shipped types (`KenedoPropertyDropdown` …) moved and keep their names: `extends KenedoPropertyDropdown` works. A `require_once` of the type's old file (`external/kenedo/properties/dropdown.php`) **fails**: delete the line ([bc-core-file-paths](#bc-core-file-paths)) |
| Own question types, calculation terms, rule conditions, materials row kinds, payment providers, VAT ID providers, setup steps | The registries and base classes did not move |
| Observers and the events they hear | Event names and arguments are unchanged (the exceptions for odd values: [bc-observer-values](#bc-observer-values)) |
| Update scripts in `updates/`, with `$db`, `self::` and `ConfigboxUpdateHelper::tableExists()` | Scripts run bound to the old class, as before |
| Own SQL through `KenedoPlatform::getDb()` with `#__` | The old database class keeps every method, and translates the old table names to the renamed tables ([bc-table-names](#bc-table-names)) |
| Scripts in the AMD format (`define([...], function () {})`), `cbrequire([...], fn)` | `main.js` loads RequireJS when the first AMD script is asked for |
| Model names with `Admin` (`ConfigboxModelAdminquestions`) | Served as `ConfigboxModelQuestions`, logged as deprecated. Rename when you touch the file |

**Do not rewrite working calls of old static names.** They are not deprecated by this change. Rewrite a
call only when you need what the service offers (a typed value, one method to override).

## How to use this page

1. Run the check. It reads the folder and the component as source and runs nothing:

   ```bash
   php build/customization-check.php <customization folder> --json      # a checkout of the component
   php cli/joomla.php configbox:customization:check --json              # an installation (Joomla form)
   ```

   Each finding has a `code`, the rule id. The table below leads from the code to the entry. The plain
   output (without `--json`) prints it in brackets at the start of each finding:
   `[catch.task-end] warning controllers/demo.php:12`. `--rule <id>` of `build/customization-check.php`
   lists one rule only; `--help` lists every rule. The check reads templates (`tmpl/`, `templates/`) and
   the folder's own libraries (`libs/`, `lib/`) too, not `vendor/`.
2. Run the greps of the entries that the check cannot see. They are marked **Check: no**.
3. Fix errors first, then warnings. Notes need no change.

### Index

Ranked by how likely a customization is affected. `E` = error, `W` = warning, `N` = note.

| Id | What | Check rule (`code`) | Likely |
|---|---|---|---|
| [bc-joomla-4](#bc-joomla-4) | Joomla 4.0 is the lowest version; Joomla's side of CBX is written anew | no | every shop on Joomla 3; else low |
| [bc-wordpress-6-5](#bc-wordpress-6-5) | WordPress 6.5 is the lowest version; WordPress's side of CBX is written anew | no | every shop on an older WordPress; else low |
| [bc-task-end](#bc-task-end) | A redirect inside `catch (Throwable)` | `catch.task-end` W | high |
| [bc-script-loader](#bc-script-loader) | Scripts: RequireJS is no longer on every page | `script.loader-internals` W, `script.replaces-module` E, `script.global` N, `script.amd` N | high |
| [bc-jquery-ui](#bc-jquery-ui) | Scripts: jQuery UI only for a script that asks | `script.needs-ui` W | high |
| [bc-core-file-paths](#bc-core-file-paths) | The old class files are gone: `require_once` of `external/kenedo/properties/dropdown.php`, `models/products.php` … stops the request | `path.core` E (W where the check cannot follow the path) | medium, and an error on every request where it applies |
| [bc-script-libraries](#bc-script-libraries) | Scripts: five libraries removed | `script.gone` E | medium |
| [bc-minified-scripts](#bc-minified-scripts) | Minified scripts: the setting alone decides; `ConfigboxViewHelper::minifiedJsBuildIsStale()` always answers false | none (grep) | medium for a store that keeps the component in its own repository or has a site template that preloads scripts |
| [bc-php-packages](#bc-php-packages) | PHP: PhpSpreadsheet and five more packages removed | `package.gone` E, `package.own` N | medium |
| [bc-form-token](#bc-form-token) | The form token counts in the posted field and the header only | no | medium |
| [bc-fixed-answers](#bc-fixed-answers) | Calls that answer differently on purpose | no | medium |
| [bc-server-card](#bc-server-card) | `/cbx-api/mcp/server-card` gives the card in MCP's format; the older one is at `/.well-known/mcp.json` | no | low |
| [bc-default-language](#bc-default-language) | Only the default language of a text is required; a language that is not sent keeps its text | no | medium, only with imports, own field types or an own copy of the field's template |
| [bc-cart-weight](#bc-cart-weight) | The weight of a cart and of an order counts the quantity | no | medium, only with weight bands or code that reads a weight |
| [bc-partner-totals](#bc-partner-totals) | What a sales partner earned is one sum in the base currency, after refunds | no | low, only with own templates or code that reads the totals |
| [bc-store-days](#bc-store-days) | The VAT reports, tax rates and day filters go by the store's days | no | low, but look at the first hours of a VAT period once |
| [bc-account-names](#bc-account-names) | A sign-in leaves a delivery address that names somebody else | no | low, only with own code that reads the delivery name as the account's |
| [bc-address-recipient](#bc-address-recipient) | An address names somebody where the account has no name | no | low, only with an override of the checkout's new address |
| [bc-cache](#bc-cache) | A save no longer empties the whole cache | no | medium |
| [bc-copy](#bc-copy) | A `system_overrides/` copy of a moved class | `copy` W/N, `copy.service` W/N | medium |
| [bc-subclass](#bc-subclass) | A class that extends a moved static class | `method.gone-inherited` E (`self::`, `static::`), `method.gone` E (`parent::`) | low |
| [bc-static-properties](#bc-static-properties) | Static properties of moved classes | `property.gone` E | low |
| [bc-reflection](#bc-reflection) | Reflection on a moved class | `reflection.gone` E (members that are gone, named as texts) | low |
| [bc-framework-names](#bc-framework-names) | The framework's classes have namespaced names: `get_class()`, reflection, serialized objects | no | low |
| [bc-mvc-names](#bc-mvc-names) | The component's controllers, models and view classes have namespaced names; the old names stay | `name.text` N, `override.shadow` W, `override.both` W, `custom.not-subclass` W, `extends.moved` N | low |
| [bc-class-names-written](#bc-class-names-written) | Where the component writes a class name down (logs, transfer packages, exports, entity lists, generated types, page data), it is the namespaced name; what was written before is still read | no | low: only code or a tool that compares such a text |
| [bc-superglobals](#bc-superglobals) | A controller that reads `$_GET`, `$_POST`, `$_REQUEST` | `request.superglobal` W | low |
| [bc-database-exception](#bc-database-exception) | A refused statement throws `DatabaseException` | no | low |
| [bc-strict-input](#bc-strict-input) | Lists, objects and words where an id or a text belongs | no | low |
| [bc-calculation-values](#bc-calculation-values) | Calculations: a term, an answer and a field are values, never an expression | no | low: only an own calculation term that returns an expression, or a field that holds one |
| [bc-observer-values](#bc-observer-values) | What some observers get and may leave | no | low |
| [bc-commerce-values](#bc-commerce-values) | A Commerce setting is text; `#__` in a stored value | no | low |
| [bc-table-names](#bc-table-names) | The component's tables are renamed to `cbx_…`; the store's views are made again, its triggers are reported | `sql.prefix` N, `table.compare` W | low for SQL through the database class and for views; a trigger that names a component table fails until it is made again; else see the entry |
| [bc-controller](#bc-controller) | New members of `KenedoController`, the task events | no | low |
| [bc-template-parts](#bc-template-parts) | The part `adminlicense/notices`; names in cached records | no | low |
| [bc-mails](#bc-mails) | Approval mails go through the Commerce mailer | no | low |
| [bc-back-office-logo](#bc-back-office-logo) | The logo of the back office is a part of the dashboard; `.configbox-logo` and its picture are gone | no | low, only with an own logo through `custom.css` |
| [bc-form-problems](#bc-form-problems) | Checkout and quote request: no error summary, sign-in button, `autocomplete` groups, labels inside the quote dialog's fields | no | low, only with overrides of these templates |
| [bc-delivery-templates](#bc-delivery-templates) | Checkout, order page and mails: parts for delivery and parcels that an older override does not load | no | low, but **costs money unseen**: only with an override of `commerce2checkout/default.php` and delivery methods switched on |
| [bc-order-lines](#bc-order-lines) | An order or quote can have a line without a product; new order status `partly_shipped` | no | medium for reports, exports and an ERP connection |
| [bc-dispatch](#bc-dispatch) | Dispatch is on after the update: a menu entry and a column | no | low: training material, tests of the back office |
| [bc-permissions](#bc-permissions) | Permissions of back-office screens, API keys and customer groups | no | low: a connected system with a narrow key, staff without the settings permission |
| [bc-first-visit](#bc-first-visit) | A visitor who only looks has no CBX session | no | low: scripts and tests that expect the session on the first page |
| [bc-order-press](#bc-order-press) | Checkout: a press of the order button waits for the delivery lookup, and may ask for another press | no | low: a browser test that orders, or an override of `deliverymethods` / `review` |
| [bc-cli](#bc-cli) | Console commands are classes of the component; the classes of the hosts and two constants are gone; a few options and texts | no | low: scripts that read a command's text, code that extends a command class |
| [bc-magento-scripts](#bc-magento-scripts) | Magento: a theme without RequireJS (Hyvä) needs no stand-in scripts for `jquery` and `mage/validation` | no | only Magento with such a theme |
| [bc-magento-admin-address](#bc-magento-admin-address) | Magento: back-office addresses carry their parameters in the path | no | low: browser tests and scripts that take an address apart |
| [bc-magento-tax-rate](#bc-magento-tax-rate) | Magento: a configuration's tax rate is Magento's own for the product it is sold as | only if a customization sets or reads `cbtaxrate` | low |
| [bc-magento-shutdown](#bc-magento-shutdown) | Magento: a callback given to `registerShutdownFunction()` runs, and fatal errors reach CBX's log | no | low: only a customization that registers one |
| [bc-magento-together](#bc-magento-together) | Magento: the module and the library start only in versions that belong together | no | low: files copied by hand, a composer update that stopped half-way |
| [bc-magento-page](#bc-magento-page) | Magento: what CBX's views hand over for the page is the module's `MagentoDocument` | only if a customization reads the page's lists from `KenedoPlatformMagento2` | low: own code that reads them; a theme's copy of `assets.phtml` goes on working |
| [bc-constructor](#bc-constructor) | A service's constructor gained arguments | `constructor.arguments` E | only with classes in `src/` |
| [bc-declaration](#bc-declaration) | A method or property declared unlike the service's | `method.declaration` E/W, `property.type` E, `property.static` E, `class.final` E | only with classes in `src/` |
| [bc-seams](#bc-seams) | Seam methods of services are gone | no | only with classes in `src/` |
| [bc-pricing-rows](#bc-pricing-rows) | Rows from four pricing services hold text | no | only with new code |
| [bc-constants](#bc-constants) | A constant of an old class does not follow a replaced service | no | only with classes in `src/` |
| [bc-advisor](#bc-advisor) | The AI assistant for visitors | no | low |
| [bc-long-lived](#bc-long-lived) | A host that answers many requests in one process | no | only such hosts |

Other codes of the check: `class.gone` E and `method.gone` E (a class or a static method that is not
there: a typo, something removed in CBX 4, see the CBX 4 log, or [bc-minified-scripts](#bc-minified-scripts)), `name.old` N (works; the note names the
new one), `sql.prefix` N (a statement names a table with its prefix written out instead of `#__`: see
[bc-table-names](#bc-table-names)), `task.guard` N (tasks of an own controller that answer only a POST with the form
token: new for a store that comes from CBX 3 or from CBX 4 before update 3.8.265, see the upgrade guide,
[r-task-guard](cbx_upgrade_to_services.md#r-task-guard)), `class.unqualified` E (only in files you write under `src/`).

---

## High

<a id="bc-joomla-4"></a>
### bc-joomla-4 — Joomla 4.0 is the lowest version, and Joomla's side of CBX is written anew

**Who is affected:** every shop on Joomla 3. On Joomla 4 and later only code that names a file or a class of the table
below. Check: no.

**Joomla 3.** The installer refuses the package and changes nothing. Files copied by hand do not start either: CBX says why, and
the database stays as it is. Update Joomla first (4.4 or later is recommended), then
CBX: [the order](../migration-to-cb4/pre-upgrade-checklist.md#joomla-3).

**Joomla 4 and later.** What CBX asks Joomla, and what Joomla asks CBX, is now in classes of
`administrator/components/com_configbox/src/Host/`, namespace `Rovexo\CbxJoomla`
([the overview](../platform/joomla/com_configbox_joomla_platform_guide.md#8-how-cbx-sits-in-joomla-the-host)).
`KenedoPlatform::p()` answers every public method it had.

| What you may have | Now | What to do |
|---|---|---|
| A class that extends `KenedoPlatformJoomla` and overrides one of its public methods, or code that puts another object into `KenedoPlatform` (`setPlatform()`, `$platform`) | `KenedoPlatform::p()` still answers with it; CBX itself asks its services and no longer this object. Except for `redirect()`, `endRequest()`, `renderOutput()`, `triggerEvent()` and `getTemplateName()`: where the old code still calls them, your method is asked | put [a class of your own](com_configbox_platform_interfaces.md#3-putting-your-own-class-in) behind the interface that has the method (`Mailer`, `Urls` ...) |
| Own code that calls a `protected` method of `KenedoPlatformJoomla` (`getJUser()`, `getJApplication()`, `getJDocument()`, `getJMailer()`) | gone | ask Joomla: `Factory::getApplication()`, `Factory::getContainer()->get(…)` |
| `KenedoPlatformJoomlaStaffRights`, `KenedoDatabaseJoomla`, or a `require` of their files in `external/kenedo/platforms/joomla/` | gone | `Cbx::get(StaffRights::class)`, `KenedoPlatform::getDb()` |
| A view of your own with a `tmpl/*.xml` for Joomla's menus that has `addfieldpath="…/platforms/joomla/elements"` | the folder is gone; the menu item's form shows an empty text field | write `addfieldprefix="Joomla\Component\Configbox\Administrator\Field"` in its place; the types `product`, `productlist` and `page` keep their names |
| Code that loads `administrator/components/com_configbox/configbox.php` or a class of the plugins (`PlgSystemConfigbox`, `PlgUserConfigbox`) | gone; the plugins keep their names, settings and order in Joomla | start CBX with `Rovexo\CbxJoomla\Start::tryCbx()`, or `initKenedo('com_configbox')` as before |
| Code that compares the answer for an account that does not exist with `null` (`getUserName()`, `getUserFullName()`, `getUserIdByUsername()`) | `''` and `0` | `if (!$name)` works for both |
| A job on the console that makes links with `KLink::getRoute()` | gets the website's address (`/en/cart.html`); before, it got an empty text | nothing |

**How to verify:** open the shop in each language, sign in and out, open the back office, and run
`php cli/joomla.php configbox:platform:check`.

<a id="bc-wordpress-6-5"></a>
### bc-wordpress-6-5 — WordPress 6.5 is the lowest version, and WordPress's side of CBX is written anew

**Who is affected:** every shop on a WordPress before 6.5. On 6.5 and later only code that extends or replaces
`KenedoPlatformWordpress`, or relies on an answer of the second table. Check: no.

**WordPress before 6.5.** Update WordPress first, then CBX. Try both on a copy of the website.

- **Upload** (also with "Replace current with uploaded", and `wp plugin install --force`): WordPress refuses the new version
  before it changes a file. The shop goes on with the version it has.
- **Files copied by hand:** CBX stays off, its pages answer 404, and administrators see a notice. The database is not
  changed, also while the files are still being copied. Update WordPress. To go back to the previous version instead,
  delete the folder `wp-content/plugins/configbox` on the server (by FTP or the file manager of your hosting) and copy
  the previous version's folder there. Not with "Delete" on the Plugins page: that runs the plugin's uninstall, which
  removes every table of CBX. The customization (`wp-content/plugins/configbox-customization`) and the pictures and files
  (`wp-content/uploads/cb-store-data`, `cb-customer-data`) are outside that folder and stay.

**WordPress 6.5 and later.** What CBX asks WordPress is now in classes of the plugin, `wp-content/plugins/configbox/src/Host/`,
namespace `Rovexo\CbxWordpress`. `KenedoPlatform::p()` answers every public method it had, except the ones in the
first table below.

| What you may have | Now | What to do |
|---|---|---|
| A class that extends `KenedoPlatformWordpress` and overrides one of its public methods, or code that puts another object into `KenedoPlatform` (`setPlatform()`, `$platform`) | `KenedoPlatform::p()` still answers with it; CBX itself asks its services and no longer this object. Except for what `external/kenedo/platforms/wordpress/general.php` still declares itself (`redirect()`, `endRequest()`, `triggerEvent()`, `getDb()`): there your method is still asked | put [a class of your own](com_configbox_platform_interfaces.md#3-putting-your-own-class-in) behind the interface that has the method (`Mailer`, `Urls` ...) |
| Own code that uses one of its `protected` methods or properties (`getWpUploadDirInfo()`, `getSiteLanguages()`, `getStorefrontNavigation()`, `$scriptAssets` ...) | gone | ask WordPress (`wp_upload_dir()`), or the interface (`Languages`, `StorefrontMenu`, `Document`) |
| Code that reads `$headScriptDeclarations` or `$bodyScriptDeclarations` of the platform object | gone | hand your own script over with `addScriptDeclaration()`; CBX prints it |
| Code that sets `KenedoPlatformWordpress::$signInGuardInstalled` | still counts | nothing; new code sets `Rovexo\CbxWordpress\WordPressAccountSecurity::$signInGuardInstalled` |
| `renderOutput()`, `renderHeadScriptDeclarations()`, `renderBodyScriptDeclarations()`, `renderStyleSheetLinks()`, `renderStyleDeclarations()`, `renderScriptAssets()`, `renderSystemMessages()`, and the files of `external/kenedo/platforms/wordpress/tmpl/` | gone; `renderOutput()` only echoes what it gets. The plugin's `WordPressDelivery` draws every answer, its `WordPressDocument` prints the head and the scripts | an own way of drawing the page: [a class of your own](com_configbox_platform_interfaces.md#3-putting-your-own-class-in) for `ResponseDelivery` or `Document`; one for `Document` extends `WordPressDocument` or implements `Rovexo\CbxWordpress\PrintsScriptDeclarations`, or prints its scripts itself |
| `KenedoPlatformWordpress::isStepWordTakenByPage()`, `::getStorefrontPagePath()` | gone | `Rovexo\CbxWordpress\StorefrontAddresses::isStepWordTakenByPage()`, `::getStorefrontPagePath()` |
| `takeSystemMessages()` | gone | `Rovexo\CbxWordpress\WordPressMessages::takeSystemMessages()`, through `Cbx::get(Messages::class)` |
| `getStaffRights()` | gone | the contract itself, `Cbx::get(StaffRights::class)` (`listRoles()`, `holds()` ...) |
| `KenedoPlatformWordpress::getSetupMenuAudienceClass()`, `showsSetupMenuAudience()` | gone | the same methods of `Rovexo\CbxWordpress\WordPressStorefrontMenu`, through `Cbx::get(StorefrontMenu::class)` |
| `initialize()`, `getOutputMode()`, `getConfigOffset()`, `autoload()`, `raiseError()`, `registerShutdownFunction()` | answered as on every host; `initialize()` does nothing, the plugin's `WordPressHost::start()` does what it did | nothing |

Answers that are different now:

| Method | Before | Now |
|---|---|---|
| `sendEmail()` with a list for Cc or Bcc | the header was `Cc: Array` | each address of the list gets the mail |
| `addScript()` on a page with `tmpl=component` | the script was not loaded | it is loaded, with `async` and `defer` only when you ask for them |
| `getApplicationVersion()` where the plugin's folder is not named `configbox` | empty | the plugin's version |
| `getDbConnectionData()` with an IPv6 address in `DB_HOST` | a cut-off host name, no port | host and port, read as WordPress reads them |
| `getErrors()` after several failed sign-ins in one request | every message | the last one |
| Permalinks set to "Plain" | CBX set "Post name" again on the next request | "Plain" cannot be saved while CBX is active; activating CBX on a site with "Plain" sets "Post name" |
| `needsSecondSignInStep()`, `checkSecondFactorCode()` and the others for the second step, where the plugin does not guard WordPress's own sign-in | worked with CBX's own factors | "off": no factors, no second step. The plugin always sets the guard up, so this concerns programs that start CBX without the plugin |

**How to verify:** open the shop in each language, sign in and out, open the back office, let the shop send a mail, and run
`wp configbox platform-check`.

<a id="bc-task-end"></a>
### bc-task-end — A redirect or an end of the request inside `catch (Throwable)`

**What changed.** `$this->redirect()`, `KenedoPlatform::p()->redirect()` and
`KenedoPlatform::p()->endRequest()` inside a task no longer end the PHP process at that line. They throw
`Rovexo\CbxCore\Framework\Http\TaskEnded`, which the kernel takes and turns into the response. `TaskEnded`
extends `Error`, not `Exception`. This holds on every platform.

**Who is affected.** Code with `catch (Throwable)` or `catch (Error)` around such a call: the catch-all
takes the end of the task. Code that relied on the process ending there, for example an `exit` in a
`finally` block after a redirect.

- Check: `catch.task-end` (warning), with the line of the catch-all, in every PHP file of the folder,
  templates and its own libraries included. Not seen: a redirect inside a method that the `try` block
  calls.
- Grep: `grep -rnE --include='*.php' 'catch *\( *\\?(Throwable|Error)\b' .`

**Still works.** `catch (Exception $e)` around a redirect: `TaskEnded` passes it. A redirect outside any
`try`. Your own `exit` and `die`.

**Do.** Hand the end of the task on, before the catch-all:

```php
try {
    // ... $this->redirect(); ...
} catch (\Rovexo\CbxCore\Framework\Http\TaskEnded $ended) {
    throw $ended;
} catch (\Throwable $e) {
    // what it did before
}
```

Code that must also run on a CBX from before this change (the class `TaskEnded` is not there) moves the
redirect out of the `try` instead: note the address inside the block and redirect after it.

A store that cannot change its code yet sets the system variable `tasks_end_by_exception` to `0` and keeps
the old ends: `php cli/joomla.php configbox:sysvar:set tasks_end_by_exception 0` on Joomla,
`wp configbox sysvar-set tasks_end_by_exception 0` on WordPress, `bin/magento configbox:sysvar:set
tasks_end_by_exception 0` on Magento.

**Verify.** The check shows no `catch.task-end`. Open the page that redirects: the browser arrives at the
target, and the CBX log has no warning that a catch-all took the end of a task.

Guide: [Tasks and responses](com_configbox_tasks_and_responses.md), §3 and §5.

<a id="bc-script-loader"></a>
### bc-script-loader — Scripts: the component's scripts are ES modules, RequireJS is no longer on every page

**What changed.** The component's 168 scripts are ES modules (`import cbj from 'cbj'`, `export default`).
A page carries an import map (name → URL) and `main.js`. RequireJS is loaded only when a name is asked for
that is not in the import map: a store's AMD script, `cbj.ui`, `cbj.chosen`, a script by URL. The tags
`#cb-require-tag` and `#cb-main-file-tag` are gone. Releases are minified by esbuild for ES2021.

**Who is affected.**

| Your code | Finding | What happens |
|---|---|---|
| Reads `requirejs.s.contexts.CB`, `#cb-require-tag`, `#cb-main-file-tag`, calls `cbrequire.undef()` or `cbrequire.config()` | `script.loader-internals` W | Fails on pages without RequireJS |
| `cbGetCustomRequirePaths()` names a module of the component (`configbox/questions`, `cbj`, `bootstrap`, `kenedo`, `tomselect`, `modelviewer`) | `script.replaces-module` E | The path replaces nothing: the component's scripts no longer ask RequireJS for each other |
| Counts on `window.define` or `window.requirejs` being there on every page | `script.global` N. Not seen: `window.require`; grep: `grep -rnE 'window\.require\b' --include='*.js' --include='*.php' .` | Undefined on pages with ES modules only |
| An inline `<script>` in a template that calls `cbrequire` at once | Check: no. Grep: `grep -rn 'cbrequire' --include='*.php' .` | A race, as before: `cbrequire` exists once `main.js` has run |
| Reads `window.jQuery`, `window.bootstrap` or `window.TomSelect` to get the component's copy | `script.global` N, one note per file, also for an inline script in a `.php` file | The component's libraries set no global |
| A script in the AMD format (`define([...], …)`) | `script.amd` N: one note that counts them | Nothing: it keeps working |

**Still works.** Every AMD script of the store: `define(['cbj', 'configbox/configurator'], …)` gets the
same objects as before. `cbrequire([...], fn)`, `cbrequire('name')`, `cbrequire.defined()`,
`cbrequire.specified()`, `cbrequire.toUrl()`. `cbGetCustomRequirePaths()` and `cbGetCustomRequireShims()`
for libraries of your own. `getJsInitCallsOnce()` / `getJsInitCallsEach()` with `'module::function'`.

**Do.**

- Loader internals: ask `cbrequire.defined('name')` whether a module is loaded; read the server's
  settings from the `config` of the module `configbox/server`.
- A replaced component module: write the replacement as an ES module with the same default export and
  name it in `cbGetCustomScriptModules()` (name → full URL with `.js`).
- An inline script: wait for `main.js`, with `document.addEventListener('cbx:view-ready', …)` or a check
  of `typeof window.cbrequire === 'function'`.
- Globals: `import cbj from 'cbj'` (ES module) or `'cbj'` in the `define()` list (AMD).

Converting your AMD scripts to ES modules is **not needed**. If you want to:
`node build/amd-to-esm.mjs --write <file or folder>` (in a checkout of the component).

**Verify.** The check shows no `script.*` finding. Load each page that uses your scripts in a browser with
the console open: no `ReferenceError` or `TypeError` from your files; your init functions ran.

Guide: [Assets and modules](com_configbox_assets_and_amd.md), §3 and §5.

<a id="bc-jquery-ui"></a>
### bc-jquery-ui — Scripts: jQuery UI is loaded only for a script that asks for it

**What changed.** The component's own scripts no longer use jQuery UI. No page loads the library or its
stylesheet by itself. Both stay in the package: a script that names `cbj.ui` in its `define()` or
`cbrequire()` list gets them. The date question's calendar is `configbox/calendar` (not jQuery UI's
datepicker); sorting and dragging are `configbox/sortable` and `configbox/dragdrop`; the colour question's
picker is `configbox/colorpicker` (not Spectrum).

**Who is affected.**

| Your code | Finding | What happens |
|---|---|---|
| Calls `.sortable()`, `.draggable()`, `.droppable()`, `.resizable()`, `.selectable()` or `.datepicker()` without naming `cbj.ui` | `script.needs-ui` W | "… is not a function": it worked while a core script happened to load jQuery UI first |
| Changes the date question's calendar with `.datepicker('option', …)` on `.cb-calendar` | Check: no. Grep: `grep -rn "datepicker(" --include='*.js' .` | No effect |
| A template that prints `ui-…` markup without any script | Check: no | No styles for it |
| CSS for Spectrum's markup (`.sp-…`) | Check: no. Grep: `grep -rn '\.sp-' --include='*.css' .` | Matches nothing |

**Still works.** A script that names `cbj.ui`. A copy of the `question_colorpicker` template from before
the own picker (the picker is drawn into `.wrapper-flat-spectrum`). The old class names on the calendar,
so CSS and test selectors keep matching.

**Do.** Add `'cbj.ui'` to the list. For the date question's calendar, listen to the event
`cbx:calendar-options` or call `calendar.setLimits()` of the module `configbox/calendar`. For `ui-…`
markup without a script, add the stylesheet in the view's `getStyleSheetUrls()` or restyle with your own
classes.

**Verify.** The check shows no `script.needs-ui`. Use the widget in the browser.

Guide: [Assets and modules](com_configbox_assets_and_amd.md), §3 ("Dragging", "A calendar", "A colour
picker", "jQuery UI and Chosen for your own scripts").

---

## Medium

<a id="bc-core-file-paths"></a>
### bc-core-file-paths — The old class files of the component are gone

**What changed.** The classes that moved under `src/` have **no file at their old path** any more. Until now
a small file stayed there that loaded the class (`class_exists('KenedoPropertyDropdown');`); these 637 files
are removed:

| Old path, from the component's folder | How many | Where the class is |
|---|---|---|
| `controllers/<short name>.php` | 176 | `src/<Area>/Controllers/` (back office: `Controllers/Admin/`) |
| `models/<short name>.php` | 101 | `src/<Area>/Models/` |
| `views/<short name>/view.html.php` | 267 | `src/<Area>/Views/` (back office: `Views/Admin/`) |
| `external/kenedo/classes/<Class>.php` | 17 | `src/Framework/` |
| `external/kenedo/helpers/<name>.php` | 5 | `src/Framework/` |
| `external/kenedo/properties/<type>.php` | 71 | `src/Framework/Properties/Types/<Type>Property.php` |

The exact list is in the component: `helpers/retired_files.txt`, between the lines `# BEGIN moved classes`
and `# END moved classes`. After an update the component deletes these files from the shop itself, on every
platform and however the new files got there (see "An update that left old files behind" below).

**Still there, at the same paths:** `external/kenedo/helpers/init.php` (the boot),
`external/kenedo/classes/KenedoAutoload.php`, `KenedoDatabase.php`, `KenedoPlatform.php`, `KRequest.php`,
`KSession.php`, `external/kenedo/platforms/`, `external/kenedo/interfaces/`; every template and XML file
(`views/<short name>/tmpl/`, `views/<short name>/metadata.xml`, `external/kenedo/properties/tmpl/<type>.php`,
`external/kenedo/tmpl/`). No class file is left in the component's `controllers/` and `models/`: the
folders are empty, or not there at all.

**Still works, unchanged.** Every old class **name**: `extends KenedoPropertyDropdown`,
`KenedoModel::getModel('ConfigboxModelProducts')`, `new`, `instanceof`, static calls. The classes are loaded
by their names; no line has to load a file first. Your own files in the customization folder
(`models/…`, `controllers/…`, `views/…/view.html.php`, `properties/…`) are found as before.
`KenedoModel::getModel($class, $path)`, `KenedoView::getView($class, $path)` and
`KenedoController::getController($class, $path)` with the old path of a moved class still give the class
(the path is not opened).

**How it shows.** A line that opens one of the removed files by its path:

| Code | What PHP does now |
|---|---|
| `require_once KenedoPlatform::p()->getComponentDir('com_configbox') . '/external/kenedo/properties/dropdown.php';` (also `require`) | The request stops on this line. In the log: `PHP Warning:  require_once(/…/com_configbox/external/kenedo/properties/dropdown.php): Failed to open stream: No such file or directory in /…/customization/properties/mytype.php on line 4`, then `PHP Fatal error:  Uncaught Error: Failed opening required '/…/com_configbox/external/kenedo/properties/dropdown.php' (include_path='…') in /…/customization/properties/mytype.php:4` |
| `include` / `include_once` of such a path | `PHP Warning:  include_once(…): Failed to open stream: No such file or directory` and `PHP Warning:  include_once(): Failed opening '…' for inclusion`. The request goes on; the class is still found by its name |
| `is_file()`, `file_exists()`, `is_readable()` of such a path | `false`: the branch for "this version has it" is not taken any more. No message |
| `file_get_contents()`, `filemtime()`, `md5_file()`, `token_get_all(file_get_contents())` of such a path | `PHP Warning:  file_get_contents(…): Failed to open stream: No such file or directory`, the answer is `false` |
| `glob($dir . '/models/*.php')`, `scandir($dir . '/controllers')`, `glob($dir . '/external/kenedo/properties/*.php')` to list what the component has | Nothing: no controller, no model, no property type. No message from `glob()`; `scandir()` of a folder that is not there (the component's `controllers/` and `models/` may be gone) warns and gives `false` |

Where it happens: a `require_once` at the top of a file in `properties/` stops **every page that loads a
model with that property type** - a back-office list or form, and the storefront when the model is read there.
The same line at the top of a file in `system_overrides/` or `observers/` stops every request.

**Who is affected.** A customization with a line that names one of the paths above. The typical case is an
own property type from before classes were found by name:

```php
<?php
defined('CB_VALID_ENTRY') or die();
require_once KenedoPlatform::p()->getComponentDir('com_configbox') . '/external/kenedo/properties/string.php';

class KenedoPropertyMytype extends KenedoPropertyString {
```

Of two large real customization folders one had eight such files (all own property types), the other none.

- Check: `path.core`. An **error** for `require`, `include`, a file test or a file read whose path leads into
  the component. A **warning** where the check cannot follow where the path starts (`$this->base .
  '/models/products.php'`), and where the path is only named (handed to a function, kept in a variable).
  The path is recognised however it is built: after `getComponentDir()`, `KPATH_DIR_CB`, a constant of the
  host (`JPATH_SITE`, `ABSPATH`), `__DIR__ . '/../..'`, `dirname(__FILE__)`, `dirname(__DIR__, 3)`, a variable,
  texts joined with `.`, backslashes. Only removed paths are reported: `external/kenedo/helpers/init.php`, a
  template under `tmpl/` and your own `models/products.php` in the customization folder are not.
- Check: `path.list`, a **warning**, for a list made from the folders (`glob($componentDir . '/models/*.php')`,
  `scandir()`, a directory iterator): it is empty now, or has only what is left, and PHP says nothing.
- What the check cannot see: a path whose file name is not written in the line (`'/models/' . $name . '.php'`),
  and a list whose folder comes from a function or a property. Greps, in the customization folder:

```bash
grep -rnE --include='*.php' "(controllers|models)/['\"]? *\. *[$]|views/['\"]? *\. *[$]|external/kenedo/(classes|helpers|properties)/['\"]? *\. *[$]" .
grep -rnE --include='*.php' "(glob|scandir|opendir|DirectoryIterator|FilesystemIterator)\(.*(controllers|models|views|external/kenedo)" .
```

**Do.**

| Line | Do |
|---|---|
| `require`, `require_once`, `include`, `include_once` of a removed file | Delete the line. The class is loaded when its name is used |
| `is_file()` / `file_exists()` of a removed file, to ask whether the component has the class | `class_exists('ConfigboxModelProducts')`; for "has the component a model, view or controller with this short name": `Cbx::get(\Rovexo\CbxCore\Framework\Mvc\ClassLocator::class)->hasCoreClass('model', 'products')` |
| Reading the file's source or its time | `(new ReflectionClass('ConfigboxModelProducts'))->getFileName()` gives the file the class is in |
| A list from the folders | `Cbx::get(\Rovexo\CbxCore\Framework\Mvc\ClassLocator::class)->getCoreShortNames('model')` (also `'controller'`, `'view'`). The shipped property types: the names that begin with `kenedoproperty` in `compat/map.php`, key `aliases` |
| The path handed to `getModel()`, `getView()`, `getController()` | Leave the argument out |

Recipe with before and after: [the upgrade guide, r-core-path](cbx_upgrade_to_services.md#r-core-path).

**Verify.** `php build/customization-check.php <folder> --rule path.core` ends with `0 errors, 0 warnings`.
Then, on the store's site: open a back-office list and a record form of a model that uses each changed
property type and save the record; open each page the changed files serve. No `Failed opening required` in
the PHP log.

**An update that left old files behind.** From 4.2 the component removes them itself: with the first request
after new files arrived it deletes what `helpers/retired_files.txt` names (`Rovexo\CbxCore\Framework\Updates\RetiredFiles`,
called by the update check). That holds on Joomla, WordPress and Magento, for a package and for files copied
over the old ones by hand (FTP, rsync without `--delete`). It is done once per state of the list; the log
`configbox_info` says how many files went.

What it never deletes: anything in `data/`, the customization folder (wherever the platform keeps it), and a
file the list does not name. **A store's own file in a core folder stays** (and its folder with it), with one
exception: a listed *folder* (a line with a trailing slash, 35 of them: views of removed features, old
libraries) goes whole, with what a store put into it. A customization must not `require_once` a listed
file: before the clean-up ran that loads the **old** class next to the new one, a fatal error "Cannot declare
class …, because the name is already in use"; afterwards the file is not there.

<a id="bc-script-libraries"></a>
### bc-script-libraries — Scripts: libraries the component no longer brings

**What changed.** Removed from the package: jQuery Dragtable (`cbj.dragtable`), jQuery UI Touch Punch
(`cbj.touchpunch`), Colorbox (`cbj.colorbox`), Spectrum (`cbj.spectrum`), CodeMirror 5 (`codemirror`).
Also removed, without a module name of their own: Bootstrap 4.6 and Prototype Chosen. jQuery UI and Chosen
(`cbj.chosen`) stay for stores' scripts.

**Who is affected.** A script or template that names one of the five module names.

- Check: `script.gone` (error).

**Do.** Table columns: `configbox/sortable` (`makeColumns`); the classes `dragtable-drag-handle` and
`dragtable-drag-boundary` are gone from the matrix editor. Touch: the own modules need no Touch Punch. A
colour picker: `configbox/colorpicker`. A lightbox or a code editor: bring the library in the folder's own
assets and map it ([Assets and modules](com_configbox_assets_and_amd.md), §5).

**Verify.** The check shows no `script.gone`.

<a id="bc-minified-scripts"></a>
### bc-minified-scripts — Minified scripts: the setting alone decides

**What changed.** Whether a page asks for `x.min.js` is decided by the setting "Use minified JS"
(`use_minified_js`) and nothing else. The component used to look at the files as well and fell back to the
plain sources when the minified build was missing or older than the sources. That look is gone. The public
method **`ConfigboxViewHelper::minifiedJsBuildIsStale()`** that did it was removed in CBX 4.1.0 and 4.1.1; from
4.2 it is there again as a deprecated stand-in that **always answers false**, so a call no longer stops the
page, and its answer no longer says anything about the files.

**Who is affected.**

| Your code or setup | What happens | Do |
|---|---|---|
| A call of `ConfigboxViewHelper::minifiedJsBuildIsStale()`, typically in the site template's `index.php` to choose which script to preload | On 4.2 and later: no error, the answer is always false. On 4.1.0 and 4.1.1 PHP stops: `Call to undefined method ConfigboxViewHelper::minifiedJsBuildIsStale()`; in a site template that is **every storefront page** (HTTP 500), and only while `use_minified_js` is on | Take the call out (below); the stand-in goes with the other deprecated names |
| The component's files taken from a checkout (no `*.min.js`) while the setting is on | Every script of the component answers 404; the page shows and nothing works | Take the files from a release package, or switch the setting off on that site |
| A template that preloads `assets/main.min.js` or RequireJS by hand | No error. The hint is wasted: `main.js` is loaded as an ES module, RequireJS only for a script in the AMD format | Remove the hints, or leave them |

- Check: nothing reports the call (the method exists). Find it with the grep. A site template is outside the
  customization folder ([Store code outside the customization folder](cbx_upgrade_to_services.md#outside-the-folder)).
- Grep, from the site's root: `grep -rn "minifiedJsBuildIsStale" --include='*.php' . | grep -v com_configbox/`

**Do.**

```php
// Before
$useMinifiedJs = (CbSettings::getInstance()->get('use_minified_js') == 1 && ConfigboxViewHelper::minifiedJsBuildIsStale() == false);

// After
$useMinifiedJs = (CbSettings::getInstance()->get('use_minified_js') == 1);

// After, if the same file must also run on the older component
$useMinifiedJs = (CbSettings::getInstance()->get('use_minified_js') == 1
	&& (!method_exists('ConfigboxViewHelper', 'minifiedJsBuildIsStale') || ConfigboxViewHelper::minifiedJsBuildIsStale() == false));
```

A development site without minified files switches the setting off:
`UPDATE #__cbx_config SET use_minified_js = '0'`, then `php cli/joomla.php configbox:cache:clear`.

**Verify.** The storefront's start page answers 200 with the setting on. In the browser's network list no
script of `components/com_configbox/assets/` answers 404.

Guide: [Assets and modules](com_configbox_assets_and_amd.md), §6.

<a id="bc-php-packages"></a>
### bc-php-packages — PHP packages the component no longer brings

**What changed.** The component reads spreadsheet files itself
(`Rovexo\CbxCore\Framework\Spreadsheet\SpreadsheetReader`). Gone from `external/libraries`:
`phpoffice/phpspreadsheet`, `maennchen/zipstream-php`, `markbaker/complex`, `markbaker/matrix`,
`psr/simple-cache`, `composer/pcre`. HTML Purifier, GeoIP2 and Intervention Image stay.

**Who is affected.** Code that uses `\PhpOffice\PhpSpreadsheet\…`, `\ZipStream\…`, `\Complex\…`,
`\Matrix\…`, `\Psr\SimpleCache\…` or `\Composer\Pcre\…`.

- Check: `package.gone` (error) when the folder has no copy of the package; `package.own` (note) when it
  has one under `vendor/`, `libs/vendor/`, `lib/vendor/` or `libraries/vendor/`.

**Do.** Add the package to the folder's own `composer.json` and load its `vendor/autoload.php` before the
first use: an observer of `onConfigboxInitialized` does that for every request. With `package.own`, make
sure every file that uses the package can rely on that autoloader being loaded. To read a table only, use
the component's reader and need no package:
`Cbx::get(SpreadsheetReader::class)->read($file, $fileName)` gives rows of plain values.

**Verify.** The check shows no `package.gone`. Run the import or export that uses the package.

<a id="bc-form-token"></a>
### bc-form-token — The form token counts in the posted field and the header only

**What applies now.** The token counts in the posted field `cb_form_token` or in the header. A POST whose
address carries it, or a token sent as a list, is refused with 403. The full entry, with the table of cases, is in the CBX 4 log:
[2026-12-25](../migration-to-cb4/breaking-changes-log.md).

**Who is affected.** A form or script that posts to an address with `cb_form_token=` in it.

- Check: no. Grep: `grep -rnE 'cb_form_token=' --include='*.php' --include='*.js' .`

**Still works.** `ConfigboxFormTokenHelper::getHiddenField()` in a form; a script that posts through the
module `configbox/server`; the header `X-CB-Form-Token`.

**Do.** Put the token into the form as a hidden field or send it as the header; take it out of the address.

**Verify.** The POST answers as before and not 403 `FORM_TOKEN_INVALID`.

<a id="bc-fixed-answers"></a>
### bc-fixed-answers — Calls that answer differently on purpose

**What changed.** These calls answer differently since their classes moved. A customization that worked around one of
them has to drop its workaround. Where the first column alone says enough, "Before" is `-`. Check: no, for all of them; the grep finds the calls to look at.

| Call | Before | Now | Grep |
|---|---|---|---|
| `ConfigboxCountryHelper::getCountry()`, `getOrderCountry()` | `custom_translatable_1` held the SECOND own text field, `custom_translatable_2` was not set | Each property holds its own field | `custom_translatable_` |
| `ConfigboxCountryHelper::getZoneCountries()` | Failed on every call | Gives the published countries of a zone | `getZoneCountries` |
| A store's `overrideGetLocationByIp()` | Asked at every call of the five location getters | Asked once per address in a request | `overrideGetLocationByIp` |
| `ConfigboxUserHelper::loginUser()` with `0`, `NULL`, `''` | - | Signs in nobody and gives `FALSE`. Pass `ConfigboxUserHelper::getUserId()` and check the answer | `loginUser(` |
| `ConfigboxUserHelper::getUser($id, true, false)` for somebody without a record | - | Always `NULL` | `getUser(` with a third argument |
| `ConfigboxUserHelper::getPlatformGroupId()` | Asked the database again each time for a group without a website group | Once per request and group. After your own SQL on the groups: `Cbx::get(CustomerGroups::class)->forget()` | `getPlatformGroupId` |
| `ConfigboxPermissionHelper::canSeePricing($id)`, `canSaveOrder()`, `canCheckoutOrder()`, `canRequestQuotation()`, `canGetB2BMode()` with the id of a customer who has no record | - | No permission. For the visitor of the request pass `null` or `0`, not the text `'0'` | `ConfigboxPermissionHelper::` |
| `ConfigboxLoginHelper::completeSignIn()` without an account (`NULL`, `0`, `''`, `'0'`, `FALSE`, `TRUE`), or with a customer that is no number | - | Refused | `completeSignIn(` |
| `ConfigboxCommerce2ManagerScope::forget()` | - | Forgets the ids worked out for the account, like `flushCache()` | `ConfigboxCommerce2ManagerScope::forget` |
| `ConfigboxCommerce2ManagerScope::$actingUserId` set to what is no account id (a word, `TRUE`, a fraction) | - | Somebody who sees nothing. A whole number, also as text, is the account as before | `actingUserId` |
| `ConfigboxCommerce2Mandate::setMemberMandate()` for somebody who is no member of the company | - | Refused | `setMemberMandate` |
| The store's Remove of a sales partner's person who wrote quotes or orders, with no other active supervisor | The person stayed, without an answer | Refused with a message (`PARTNER_TEAM_REMOVE_NO_SUPERVISOR`): name another supervisor first | - |
| An emptied e-mail, phone or tax id of a partner company | Stayed on the organization record | Cleared there too | - |
| A short link code that collides; a malformed code | A failure; a line in the log | Drawn again up to five times; refused quietly | - |
| A recommendation assigned through the API | `recommendation.assigned` could be emitted twice; a reminder was stamped also when no mail went | Once; only when the mail went | - |
| The back office's Quotes list with a day set | An SQL error | Works | - |
| Names of linked records in cached records (`ConfigboxCacheHelper::getProduct()` and the like) | In the language of whoever filled the cache | In the reader's language; a name without a translation is the main language's | - |
| Storing a payment method that has a provider AND a legacy connector (back office, entity API, MCP) | PHP's `Error` "Call to undefined method … setError()": a server error, nothing stored | Refused with `KenedoValidationException` at the field `provider` (422 over the API), nothing stored. Send one of the two. A store's `prepareForStorage()` of `ConfigboxModelPaymentMethods` lets the exception pass | `connector_name` |
| `ConfigboxControllerCommerce2Order::backToOwnOrder($orderId)` | A PHP warning on every download of an invoice, e-invoice or credit note that is not there | `backToOwnOrder($orderId, $withdrawalSent = false)`. A store class that overrides it with one parameter stops PHP when it loads: add the parameter | `backToOwnOrder` |
| `ConfigboxViewPaymentresult`: the template values `$user`, `$total`, `$placeOrderPermitted` | Made at run time, a deprecation notice on every showing | Declared `public` and untyped. A store class that declares one of them itself with a type, as `protected` or `private`, or `static` stops PHP when it loads: declare it `public` and untyped, or drop the line | `placeOrderPermitted` |
| The `direction` of a sort instruction for `getRecords()` (and of a list's address) | - | `ASC` or `DESC`, in any spelling; everything else is `ASC`. To sort by several columns give a list of instructions: `[['propertyName' => 'sku', 'direction' => 'DESC'], ['propertyName' => 'title']]` | `'direction'` |
| `getRecord`, `getRecords`, `delete`, `copy`, `publish`, `storeOrdering` of a controller whose `getDefaultModel()` gives nothing | PHP's `Error`: a server error | `KenedoNotFoundException`, 404 | - |
| `KenedoProperty::store()`, `delete()` of a field with `storeExternally`, when the database refuses | The driver's exception (`mysqli_sql_exception`) | `Rovexo\CbxCore\Framework\Database\DatabaseException`, with the same code | `mysqli_sql_exception` |
| A copy of a record without a value for such a field, in a column that takes no NULL | Refused when the column's default was not found | The definition's default, else the column's | - |
| The picker of a calculation (a question's, an answer's or a product's form) and the calculation in a list | Asked `ConfigboxModelCalculations::getRecords()`, so a store's change to that method changed the picker | Reads the names alone, from `Rovexo\CbxCore\Configurator\Calculations\CalculationNames`. To offer others, replace that class with `CbxCustom\Configurator\Calculations\CalculationNames`. Its records have `id` and `name`, no other field | `getCalculations\b`, a store's own `models/calculations.php` |
| `mutations` of an image field: `outputQuality`, and the mode `cover` | The picture library's own quality; the picture's own size | The quality of the definition, for `jpg` and `webp`; scaled until it fills the size. New uploads only: pictures that are there stay as they are. A type of yours that repaired either in `makeMutation()` can drop that | `outputQuality\|'cover'` |
| A copy of a record with an image field without `appendSerial` or `FILENAME_TO_RECORD_ID` | Refused | Gets a picture of its own, named `-1`, `-2` … | - |
| A file field with several things wrong about an upload | Names the first | Names all, as an image field does | - |
| `KenedoPropertyTaxclassrates::readRate()`, `readNumber()`, `hasSecondTax()`; `normalise()` of `KenedoPropertyOrdermails` and `KenedoPropertyPartnerwelcometexts` | Protected methods | Gone: `Pricing\Tax\PlaceTaxRates`, `Sales\Commerce\TextsPerLanguage::normalize()` | `readRate\|hasSecondTax\|normalise(` |
| A search for a number in a list, `getRecords()` filters of number and price fields | A number typed in the reader's notation (`1.234,50`) was cut at its first mark | Read as in a form. A plain number with a point stays what it is | - |
| A group price that comes in through the API as a text (`"1.500"`) | Read in the notation of the language | A plain number: one and a half | `price_overrides` |
| `KenedoPropertyNumber::readInNotation()` | A protected method | Gone: `Framework\Properties\Numbers\NumberNotation` | `readInNotation` |
| `KenedoPropertyRule::collectRuleErrors()`, `collectConditionErrors()`, `collectCombinatorErrors()`, `getItemKind()`, `itemIsNegation()`, `describeSubject()`, `describePosition()`, `isList()` | Protected static methods | Gone: `Configurator\Rules\RuleProblems`; `getRuleErrors()` stays. A condition of your own says what is wrong with it in `getValidationErrors()`, as before | `collectRuleErrors`, `collectConditionErrors`, `collectCombinatorErrors` |
| Settings of payment methods, part sources, carriers, renderers, code generators | On payment methods, a program had to send all of them | A setting that is not sent keeps its value, everywhere. After a change of provider the fields of the new one start as declared | - |
| `KenedoPropertyProvidersetting::getRegistryDefinitions()` | The list of the kinds, fixed | Forwards to `Framework\Properties\Modules\ModuleKinds`, where a store can add a kind. The entry `payments` names the field `provider` as `keyProperty` (it said `provider_key`) | `getRegistryDefinition` |
| The attribute `data-stylesheets` of a view, `getOptimizedStylesheetUrls()` | With a `custom.css`: an object with numbers as names (`{"0": …}`) | Always a list | `data-stylesheets` |
| Variables of `renderView()` and `renderPartOf()` in a template: `$template`, `$viewName`, `$viewFolder`, `$templatePath`, `$templatePaths` | Set by accident | **Not set.** Read `$this`: `$this->view` is the view's name | `\$(viewName\|viewFolder\|templatePaths?)\b` in `templates/` |

**Verify.** For each grep hit, read the code around it for a workaround of the old behaviour and remove
it. Then run the feature.

<a id="bc-cache"></a>
### bc-cache — A save no longer empties the whole cache

**What changed.** A cache entry knows the tables it was made from. A save through CBX leaves behind every
entry that was not made from a table the request changed. Before, any save in the back office emptied the
whole cache.

**Who is affected.**

- Code that changes data **outside a statement of the request** (a file, another process, the host's own
  tables) and counted on the next back-office save to renew the cache.
- Code that keeps data in a variable of its own, read before a cache entry was built from it.
- A `system_overrides/` copy of `ConfigboxCacheHelper` that read or filled `ConfigboxCacheHelper::$cache`:
  the property is gone ([bc-static-properties](#bc-static-properties)).

- Somebody who drops or renames a table or a column by hand, past CBX: that a table or a column is there is
  kept in the cache. Purge it afterwards. A new table or column is seen at once, and a script of yours in
  `updates/` needs nothing.

Check: no. Grep: `grep -rnE --include='*.php' 'purgeCache|writeToCache|getFromCache' .`

**Still works.** `ConfigboxCacheHelper::purgeCache()` empties everything. `getFromCache()`,
`writeToCache()` and `isInCache()` work, and such an entry gets its tables noted too. A controller of
your own that calls `$this->purgeCache()` keeps emptying the whole cache. Own SQL through CBX's database
class on a CBX table clears the entries made from that table.

**Do.** After a change the cache cannot see, call `ConfigboxCacheHelper::purgeCache()`. To have the whole
cache emptied after certain saves, observe `onConfigboxCacheChanges($tables, &$purgeAll)` and set
`$purgeAll`. New code builds an entry with `Cbx::get(CacheEntries::class)->remember($key, fn () => …)`.

**Verify.** Change the data your code depends on, reload the storefront page, and see the new value.

Guide: [The cache](../technical/com_configbox_cache.md).

<a id="bc-copy"></a>
### bc-copy — A `system_overrides/` copy of a class that forwards to services now

**What changed.** 63 static classes forward to services (the list: the keys under each service in
`compat/map.php`). The component's own code asks the services, not the old class. A store's copy of such
a class in `system_overrides/` is treated like this:

| Who asks | What answers |
|---|---|
| Code that calls the old static name (your templates, your classes, old component code) | The copy, as before |
| A service method tied to a static method that the copy declares, where the service method takes and gives built-in types only (`int`, `float`, `string`, `bool`, `array`, `mixed` …, also nullable) | The copy: the container makes a stand-in class that forwards to it. It is written once to the cache folder (`cbx-compat/`); the cache folder must be writable |
| A service method with a class or a union type in its declaration (a `Currency` where the copy gives a record) | The component's method. The copy is passed by |
| Code inside a service that used to be a protected static method of the old class | The component's. The copy's protected methods exist only inside the copy |
| What the old class remembered in static properties | The services' own memory. The copy's properties are its own |
| A store's class under `CbxCustom\` for the same service | That class wins over the stand-in for services; the copy still wins for old static calls. Do not keep both for one method |

**Who is affected.** A folder with a file in `system_overrides/` that declares one of the 63 classes.

- Check: `copy` (warning when the copy lacks methods the component has, else a note) and one
  `copy.service` per service the class became (a warning that names the methods new code no longer asks
  the copy for, else a note).

**Do.** Move each changed method into a class of the service's name under `<customization>/src/` and
delete the copy: recipe [r-copy](cbx_upgrade_to_services.md#r-copy). Which service has the method:
`compat/map.php`.

**Verify.** The check shows no `copy` and no `copy.service` for the class. The behaviour you changed is
still changed, through an old static call and on a page of the component.

<a id="bc-subclass"></a>
### bc-subclass — A class that extends a static class which forwards now

**What changed.** A forwarding class has public static methods that call a service, and nothing else.

1. **Its protected static methods and properties are gone**, with these exceptions:
   `ConfigboxUpdateHelper` keeps nine protected methods as forwarders; `ConfigboxCommerce2PartnerMail`
   keeps `send()`, `getStorefrontUrl()` and `siteRoot()`; `ConfigboxChatAdvisorHelper` keeps all of its
   protected methods ([bc-advisor](#bc-advisor)).
2. **Overriding a method in a subclass no longer changes what the component does.** The old code called
   `static::method()` or `self::method()` inside the class; now the component calls the service. Your
   subclass's method answers only where your own code calls your subclass.

**Who is affected.** A class with `extends Configbox…` or `extends Commerce2PaymentService` of one of
the 63 classes. Neither of two large real customization folders examined for this page has one.

- Check: `method.gone-inherited` (error) for `self::method()` and `static::method()` that neither the
  class nor a parent has, and `method.gone` (error) for `parent::method()` that no parent has. **Not
  seen:** a read of `self::$property`, and an override that no longer takes effect.
- Grep, from the customization folder (the list of class names comes from the map):

  ```bash
  php -r '$m = require $argv[1]; $c = []; foreach ($m["facades"] as $olds) { $c += array_flip(array_keys($olds)); } echo implode("|", array_keys($c));' <component>/compat/map.php > /tmp/cbx-old-classes.txt
  grep -rnE --include='*.php' "extends +($(cat /tmp/cbx-old-classes.txt))\b" .
  ```

**Do.** Replace the service that has the method now: [r-subclass](cbx_upgrade_to_services.md#r-subclass).
The guide's tables per area ([Service classes](com_configbox_service_classes.md), section 3) say which
service does what.

**Verify.** The check shows no `method.gone-inherited` and no `method.gone`. The grep finds nothing, or
each hit only adds methods of its own. The behaviour is changed on a page of the component, not only in
your own call.

<a id="bc-static-properties"></a>
### bc-static-properties — Static properties of classes that forward now

**What changed.** What an old class remembered in static properties is the services' memory now.

| Property | State |
|---|---|
| `ConfigboxUserHelper::$users`, `$orderAddresses`, `$salutations`, `$userFields`, `$memoizedPlatformGroupIds` | **Gone.** PHP stops with "Access to undeclared static property". Read through `getUser()`, `getOrderAddress()`, `getSalutations()`, `getUserFields()`, `getPlatformGroupId()`; make them read again with `resetUserCache()`, `resetOrderAddressCache()` |
| `ConfigboxUserHelper::$error`, `$errors` | Work. They are copies, renewed by every old method that can change them. A service that adds an error is not in them until an old method runs: `getError()` and `getErrors()` are always right |
| `ConfigboxUserHelper::$assignGroupsOnCreation`, `ConfigboxCommerce2ManagerScope::$actingUserId`, `ConfigboxWebhookHelper::$deliveryDisabled` | Work as before: set them, the services read them |
| `ConfigboxQuotePricing::$dispatched`, `ConfigboxCommerce2PartnerMail::$dispatched`, `ConfigboxCommerce2Mandate::$dispatched`, `ConfigboxRecommendationWorkflow::$dispatched` | Filled only by the old name's methods. Code that asks the services reads the service (`RecommendationMails::getDispatched()` and the like) |
| `ConfigboxCacheHelper::$cache`, `$empty` | **Gone.** Ask the service that holds the data; make it forget with `ConfigboxCacheHelper::forgetProcessCache()` |
| `ConfigboxComplianceRules::$rules`, `$features` | **Gone.** `ConfigboxComplianceRules::forget()` makes the request read again |
| `ConfigboxApprovals::$actingUserId`, `$mayDecideStore`; `ConfigboxApprovalRecipients::$accounts`, `$config` | **Gone** (they were protected). Ask `ActingAccount::getId()`, `StoreDeciders::mayDecide()`, `RecipientAccounts::get()`, `RecipientLists::getAll()`; both classes' `flushCache()` still forget |
| `KenedoModel::$deletionScope`, `$memoPropertyClassNames`, `$memoFileOwningProperties` | **Gone** (they were protected). Use `KenedoModel::beginDeletionScope()`, `isBeingDeleted()`, `endDeletionScope()`; the class of a property type is in `Cbx::get(\Rovexo\CbxCore\Framework\Mvc\PropertyClasses::class)` |
| Every other protected static property of the 63 classes | **Gone**, except in `ConfigboxChatAdvisorHelper`, where they are still declared and no longer read or filled |

**Who is affected.** Code that reads or writes `OldClass::$property`.

- Check: `property.gone` (error), for `Name::$property` written with the class's name, in templates too.
  **Not seen:** `self::$property` or `parent::$property` in a subclass, and a class name held in a
  variable.
- Grep: `grep -rnE --include='*.php' '\b(Configbox[A-Za-z0-9]+|Commerce2PaymentService)::\$[a-zA-Z_]+' .`

**Do.** Read through the method or the service named above.

**Verify.** The check shows no `property.gone`; the grep's hits are all in the "work" rows.

<a id="bc-reflection"></a>
### bc-reflection — Reflection on a class that forwards now

**What changed.** A protected or private member that code reached with `ReflectionProperty`,
`ReflectionMethod` or `Closure::bind()` is gone with the move, or it is still declared and holds nothing
(`ConfigboxChatAdvisorHelper`'s static properties). Writing such a property has no effect on what the
component does.

**Who is affected.** Test helpers and diagnostic code that set an old class's memory by reflection.

- Check: `reflection.gone` (error) where a property or a method that is **gone** is asked for with the
  class and the member written as texts: `new ReflectionProperty('ConfigboxUserHelper', 'users')`,
  `new ReflectionMethod(…)`, `(new ReflectionClass(…))->getProperty('users')`, `->getMethod(…)`,
  `->getStaticPropertyValue(…)`, `->setStaticPropertyValue(…)`. PHP throws a `ReflectionException` there.
  **Not seen:** a member that is still declared and holds nothing, a class or a member named by a
  variable, `Closure::bind()`.
- Grep: `grep -rnE --include='*.php' 'Reflection(Class|Property|Method)|Closure::bind|->bindTo\(' .`
  Then read each hit: is its target one of the 63 classes?

**Do.** Use the service's public method: a `forget()` to empty a memory, a setter where there is one
(`CommerceSettings::pretend()`, `UpdateProgress::setScript()`). To put a prepared answer in place for a
test, set a double in the container: `Cbx::container()->set(Service::class, $double)`.

**Verify.** The check shows no `reflection.gone`. Run the test or the tool that used reflection.

---

## Low

<a id="bc-framework-names"></a>
### bc-framework-names — The framework's classes have namespaced names

**What changed.** The framework's classes moved under `Rovexo\CbxCore\Framework`, with their code as it
was: `KenedoModel` is `Rovexo\CbxCore\Framework\Mvc\Model`, `KenedoController` is `…\Mvc\Controller`,
`KenedoView` is `…\Mvc\View`, `KenedoProperty` is `…\Properties\Property`, the 71 shipped property types
are `…\Properties\Types\<Type>Property`, `KText` is `…\Texts\Text`, `KLog` is `…\Logging\Log`,
`KenedoException` is `…\Errors\FrameworkException`, and so on (93 classes; `compat/map.php`, key
`aliases`, has all of them). **Every old name is an alias of the same class.** Not moved: `KenedoPlatform`,
`KenedoDatabase`, `KRequest`, `KSession`, the templates, and your own controllers, models and views in the
customization folder. The component's own controllers, models and views moved too:
[bc-mvc-names](#bc-mvc-names).

**Still works, unchanged.** `class X extends KenedoModel` (and every other old name), a parameter or
return type written with an old name, `catch (KenedoException $e)`, `$x instanceof KenedoModel`,
`is_a($x, 'KenedoModel')`, `is_subclass_of()`, a static call (`KText::_()`), a callable
`array('KLog', 'log')`, `KenedoModel::getModel('ConfigboxModelProducts')`, `KenedoView::getView()`,
a property type named in a definition (`'type' => 'dropdown'`), an own type in `properties/`, an own type
that takes the place of a shipped one (`properties/dropdown.php`), a `system_overrides/` copy of a framework
class, and `unserialize()` of an object stored under an old name.

**No longer works:** `require_once` of an old framework file (`external/kenedo/properties/dropdown.php`,
`external/kenedo/classes/KenedoModel.php`). The file is gone and the line stops the request:
[bc-core-file-paths](#bc-core-file-paths).

**Who is affected.** Code that reads the **name** of a framework class as a text and compares, cuts, stores
or shows it:

| Code | What it gives now | Do |
|---|---|---|
| `get_class($e) === 'KenedoValidationException'`, `get_class($property) == 'KenedoPropertyDropdown'` | The namespaced name, so the comparison is false | `$e instanceof KenedoValidationException`; for a property `$property->getType() === 'dropdown'` |
| `get_parent_class($model) === 'KenedoModel'` | `Rovexo\CbxCore\Framework\Mvc\Model` | `$model instanceof KenedoModel`, `is_subclass_of($model, 'KenedoModel')` |
| `get_class($x) === KenedoModel::class` | False. In a file without a namespace `KenedoModel::class` is the text `KenedoModel`; `get_class()` never gives an alias | The same |
| A type cut out of the class name: `str_replace('KenedoProperty', '', get_class($property))` | The namespaced name, uncut | `$property->getType()` |
| `(new ReflectionClass('KenedoModel'))->getName()`, `->getShortName()`, `->getFileName()` | The namespaced name, `Model`, a file under `src/Framework/` | Ask for what you need by `instanceof`; to compare two names `NewNames::same()` (below) |
| `$method->getDeclaringClass()->getName() === 'KenedoProperty'` ("does the type bring its own method?") | The namespaced name | `NewNames::same($method->getDeclaringClass()->getName(), 'KenedoProperty')` |
| `debug_backtrace()` entries and `$e->getTrace()`: `$frame['class'] === 'KLog'` | The namespaced name; `$frame['file']` is under `src/Framework/` | `is_a($frame['class'], 'KLog', true)` |
| A log line, a mail or a page that prints `get_class()` of a framework object or exception | The namespaced name is printed, as in the component's own lines | Nothing, or `OldNames::of()` to keep the old text |
| A class name stored in the database, a file or a queue and compared later | Values stored before the update hold the old name, new ones the namespaced one | Compare with `NewNames::same($stored, 'KenedoModel')` or `is_a($stored, 'KenedoModel', true)`: both take either form |
| `serialize()`, `var_export()` of a framework object (`KenedoObject` …) kept in the session, a cache or a file | Written with the namespaced name from now on. Reading an old text works | Nothing for an update. **Going back to an older release:** empty the cache and the sessions, the older code cannot read the new name |
| A file path of the framework built by hand to **read** it (`file_get_contents()`, `glob('…/external/kenedo/properties/*.php')` to list types) | The old files are gone: a warning and `false`, an empty list; the code is under `src/Framework/` | Ask the class, not the file: `(new ReflectionClass($property))->getFileName()`. Check rule `path.core`, [bc-core-file-paths](#bc-core-file-paths) |

The component's own texts say the namespaced names too, since this version: the log's caller, the stored
text of a failed update, a product transfer package, console output
([bc-class-names-written](#bc-class-names-written)). Only the picker's address keeps the old name.

**Two names of one class**, where a text is compared or needed:

```php
use Rovexo\CbxCore\Framework\Compat\NewNames;
use Rovexo\CbxCore\Framework\Compat\OldNames;

NewNames::same(get_class($e), 'KenedoValidationException');   // true: either may be the old or the namespaced name
NewNames::of('KenedoPropertyDropdown');                       // 'Rovexo\CbxCore\Framework\Properties\Types\DropdownProperty'

OldNames::of($property);        // 'KenedoPropertyDropdown' for a shipped type, its own name for yours
OldNames::of(get_class($e));    // 'KenedoValidationException'
OldNames::ofParent($model);     // 'KenedoModel'
```

Check: no rule (the check cannot know what a compared text means). Its notes do not list the framework's old
names: they stay for good. Greps, in the customization folder:

```bash
grep -rnE --include='*.php' "get_class\(|get_parent_class\(|get_called_class\(|->getShortName\(\)|getDeclaringClass\(\)|\['class'\]" .
grep -rnE --include='*.php' "(===?|!==?|strpos|stripos|str_replace|substr|preg_match|in_array|case) *\(? *['\"](Kenedo|K(Text|Log|Link|Storage))" .
grep -rnE --include='*.php' "(file_get_contents|glob|scandir|is_file|file_exists)\(.*external/kenedo/(classes|helpers|properties)" .
```

Read each hit: is a framework class (or an object of one) what is asked? A hit on your own classes
(`get_class($this)` in your model, `ConfigboxModelMine::class`) is not affected: your classes keep their
names. In two large real customization folders the greps found 18 lines: none compares or cuts a framework
name; a few print the class of an exception or of a property into a log line or a test answer, which shows
the namespaced name now.

**Verify.** Run the code path of each changed line. Then open a record form with one of your own property
types and save it; run a task of one of your controllers that throws a `KenedoValidationException`.

Guide: [the upgrade guide, r-framework-names](cbx_upgrade_to_services.md#r-framework-names).

---

<a id="bc-mvc-names"></a>
### bc-mvc-names — The component's controllers, models and view classes have namespaced names

**What changed.** The component's own controllers, models and view classes moved under the namespace, by
area: `ConfigboxModelProducts` is `Rovexo\CbxCore\Catalog\Models\ProductsModel`, `ConfigboxControllerCart` is
`Rovexo\CbxCore\Sales\Controllers\CartController`, `ConfigboxControllerAdmincountries` is
`Rovexo\CbxCore\Store\Controllers\Admin\CountriesController`, `ConfigboxViewQuestion` is
`Rovexo\CbxCore\Configurator\Views\QuestionView`. All 544 classes moved: 176 controllers, 101 models,
267 view classes. `compat/mvc-map.php` lists them with kind, short name and old name
([how to look one up](cbx_upgrade_to_services.md#look-up-an-old-name)). **Every old name is an alias of the
same class**, for good. The old **file** (`models/products.php`, `controllers/cart.php`,
`views/question/view.html.php`) is gone: [bc-core-file-paths](#bc-core-file-paths).

Not changed: short names (`products`, `admincountries`: in addresses, permissions and folder names), the
templates and XML files in `views/<short name>/tmpl/`, texts, events, what a request answers.

Three classes moved after the others, with the same rules: the model `ConfigboxModelPaymentMethods`
(`Rovexo\CbxCore\Payment\Models\PaymentMethodsModel`), the view `ConfigboxViewPaymentresult`
(`Rovexo\CbxCore\Payment\Views\PaymentResultView`) and the controller `ConfigboxControllerCommerce2Order`
(`Rovexo\CbxCore\Sales\Controllers\Commerce2OrderController`). An old fault of each was mended in the same
step.

One more class got a new name with the move of the API controller: `ConfigboxApiResponseSent` is
`Rovexo\CbxCore\Api\ResponseSent`. `catch (ConfigboxApiResponseSent $e)` works as before.

**Still works, unchanged.** `KenedoModel::getModel('ConfigboxModelProducts')`, `KenedoView::getView()`,
`KenedoController::getController()` and a request with the old names; `class X extends ConfigboxViewQuestion`
(your own question views), `extends ConfigboxModelAnswers`; `new`, `instanceof`, `is_a()`, type declarations,
`::class`, static calls and constants with an old name; a copy of the class in `system_overrides/` (the copy
is the class, under both names); your own controllers, models and views in `controllers/`, `models/`,
`views/`; `model_property_customization/`; template overrides; a model name with `Admin`
(`ConfigboxModelAdminproducts`).

**Who is affected, and how it shows.** No case in this entry gives a PHP error by itself: the code runs and
takes another branch, or reads another text. (A line that loads or reads an old **file** is the one case with
an error: [bc-core-file-paths](#bc-core-file-paths).)

| Code | What it gives now | Do |
|---|---|---|
| `get_class($model) === 'ConfigboxModelProducts'`, `get_class($view) == 'ConfigboxViewCart'`, a `switch (get_class($x))` | `get_class()` gives `Rovexo\CbxCore\Catalog\Models\ProductsModel`: the comparison is false, the `default` branch runs | `$model instanceof ConfigboxModelProducts`. Check rule `name.text` |
| A short name cut out of the class name: `strtolower(str_replace('ConfigboxModel', '', get_class($model)))` | The namespaced name in lower case, with backslashes | `$model->getModelName()`, `KenedoView::getViewNameFromClass(get_class($view))`, `KenedoController::getControllerNameFromClass(get_class($controller))`: all three give the short name for either kind of name; for the old name as a text `\Rovexo\CbxCore\Framework\Compat\OldNames::ofCore($model)` |
| `(new ReflectionClass('ConfigboxModelProducts'))->getName()`, `->getShortName()`, `->getFileName()`, `->getNamespaceName()` | `Rovexo\CbxCore\Catalog\Models\ProductsModel`, `ProductsModel`, the file under `src/`, `Rovexo\CbxCore\Catalog\Models` | `OldNames::ofCore()` for the name; ask the class, not the file |
| `debug_backtrace()`, `$e->getTrace()`: `$frame['class'] === 'ConfigboxControllerCart'`, a file tested with `strpos($frame['file'], '/controllers/')` | The namespaced name; the file is under `src/<Area>/Controllers/` | `is_a($frame['class'], 'ConfigboxControllerCart', true)` |
| **Reading** a controller, model or view file of the component: `file_get_contents()`, `token_get_all()`, `filemtime()` as a cache key, a patch applied to the file | The old file is gone: a warning and `false`. The code is in `src/<Area>/<Controllers|Models|Views>/` | Ask the class: `(new ReflectionClass('ConfigboxModelProducts'))->getFileName()`. Check rule `path.core` (error), [bc-core-file-paths](#bc-core-file-paths) |
| A list of the component's controllers, models or views made from the folders (`glob($dir.'/models/*.php')`, `scandir($dir.'/controllers')`) | Nothing is found | `Cbx::get(\Rovexo\CbxCore\Framework\Mvc\ClassLocator::class)->getCoreShortNames('model')`; [bc-core-file-paths](#bc-core-file-paths) |
| A file of yours with the short name of a component class at the old-style place (`models/products.php`, `views/cart/view.html.php`, `controllers/cart.php`) | As before, and easy to misread: for a model or a view it is never loaded; for a controller only when a request names the controller before any code asked for the class | Check rule `override.shadow`, [r-mvc-override](cbx_upgrade_to_services.md#r-mvc-override) |
| A class name of a model kept in data of your own (a file, a table, a queue) and compared later | What was stored before the update holds the old name, `get_class()` gives the namespaced one from now on. The component writes the namespaced name too ([bc-class-names-written](#bc-class-names-written)) | Compare with `\Rovexo\CbxCore\Framework\Compat\NewNames::same($stored, 'ConfigboxModelProducts')` or `is_a($stored, 'ConfigboxModelProducts', true)`: both take either form |
| `serialize()` of a model, view or controller object kept in a session, a cache or a file | Written with the namespaced name from now on; an old text is read. **Going back to an older release:** empty the cache and the sessions | Nothing for an update |
| A `system_overrides/` copy of a moved class, made from an older version | The copy is the class, as before, and misses what the component's class gained since | Check rule `copy`. Better: a `CbxCustom` class with the changed method only, [r-mvc-override](cbx_upgrade_to_services.md#r-mvc-override) |
| Magento: a generated class map that names the old files | The map points at files that are gone; the classes are found by the component's own loader all the same | `composer dump-autoload` after the update |

The component's own texts say the namespaced names since this version: log lines ("Storing a record of
model Rovexo\CbxCore\Catalog\Models\ProductsModel"), exception texts, a product transfer package, the entity
lists, the generated types, the owner model of an embedded list, console output. What was written before is
still read: [bc-class-names-written](#bc-class-names-written).

**Check and greps.** `name.text`, `override.shadow`, `override.both`, `custom.not-subclass` and
`extends.moved` (a note that only says which of your classes extend a moved class). For what the check cannot
see, in the customization folder:

```bash
grep -rnE --include='*.php' "get_class\(|get_parent_class\(|get_called_class\(|->getShortName\(\)|getDeclaringClass\(\)|\['class'\]" .
grep -rnE --include='*.php' "(file_get_contents|token_get_all|filemtime|md5_file|sha1_file|file)\(.*/(controllers|models|views)/" .
```

Read each hit: is a class of the component (or an object of one) what is asked? A hit on your own classes
(`get_class($this)` in your model) is not affected: your classes keep their names.

**New, and optional.** A method of a moved class can be replaced by a class under `CbxCustom` at the same
path, without copying the class ([r-mvc-override](cbx_upgrade_to_services.md#r-mvc-override)), and your own
controllers, models and views can be written as namespaced classes
([r-mvc-new](cbx_upgrade_to_services.md#r-mvc-new)).

**Verify.** `php build/customization-check.php <folder> --rule name.text,override.shadow,override.both,custom.not-subclass`
lists nothing you have not read, and `--rule path.core` ends with `0 errors, 0 warnings`. On the store's site: open one list and one record form of the back office,
the configurator of a product with one of your question types, and each page your folder overrides; no PHP
error in the log.

<a id="bc-class-names-written"></a>
### bc-class-names-written — Where the component writes a class name down, it is the namespaced name

**What changed.** Until this version the component wrote the name from before the namespaces
(`ConfigboxModelProducts`, `KenedoValidationException`) wherever it wrote a class name into a log, a file or
an answer. It writes the class's name under the namespace now
(`Rovexo\CbxCore\Catalog\Models\ProductsModel`, `Rovexo\CbxCore\Framework\Errors\ValidationException`).
**Code is not affected:** every old name stays an alias of the same class, and
`KenedoModel::getModel('ConfigboxModelProducts')` works as before. Affected is code or a tool of the store
that **reads such a text and compares it**.

| Where | What it holds now |
|---|---|
| Log lines and exception texts of the component: "Storing a record of model …", the copy log, "Template … not found for view …", the class at the start of every log line (`Class->method (Line n)`), the kept text of a failed update (`failed_update_error`), the `class` of each exception the console prints | The class that ran, as `get_class()` gives it: `Rovexo\CbxCore\Catalog\Models\ProductsModel`. For a class of the store that stands in for one of the component: the store's class (`CbxCustom\Catalog\Models\ProductsModel`). A class of the customization folder at its old-style place keeps its name (`ConfigboxModelStock`) |
| A product transfer package (`products/<id>.json`): `modelName` of every record, `model` of every reference (`references`, `externalReferences`), the keys of `ownedIds` | The namespaced name. `manifest.json` says `"formatVersion": 2` |
| `KenedoModel::getExportData()`: `modelName`, and `model` of each reference. `KenedoModel::getChildRelations()`: `model` | The namespaced name |
| The entity list of the MCP server (`cbx_describe_entity`: `model`) and of the type generator; the console's lists of translatable fields (`configbox:strings:check --list`, `configbox:strings:purge --status`: `<model>.<property>`) | The namespaced name |
| The generated record classes (`generated/records/…`) and `generated/js/records.d.ts`: the comments that name the model | The namespaced name, after the next `configbox:generate-types` |
| The page of a record form with an embedded list: the list's `ownerModel` value, sent back with every refresh of the list | The namespaced name |
| A callable in a model's property definitions (`array(__CLASS__, 'method')`), printed into the form as `data-property-definition` | The namespaced name |
| `ConfigboxModelCalculations::getTypeModelClasses()`, and the keys of a product delete's plan and scope | The namespaced name |

In every row, a class of the store that stands in for a model of the component (`CbxCustom\…`) is written as
the component's class, as it was written as the component's old name before. A store's own model
(`ConfigboxModelStock` in `models/stock.php`) keeps its name everywhere.

**Still works, unchanged.** Everything that was written before the update is read:

- A transfer package of format version 1 (an export of an older version, a package kept in a repository)
  imports as before. The other way round does not work: a site that has not been updated refuses a package of
  format version 2 and says to update, as for any newer format.
- A working copy of the builder that was open during the update: its kept maps name the models the old way and
  are read; its "the product was changed meanwhile" test still compares the same content.
- A record form that was open in a browser during the update: the embedded lists refresh, the name they send
  back is read in both forms.
- A copy of the template `childentries.php` in the customization folder that sets `$view->ownerModel` to an
  old name or to `get_class()` of a model.
- An import job that was started before the update and is taken up after it.
- `KenedoModel::getModel()`, `isBeingDeleted()`, a delete scope and the transfer import take a model in either
  form, from a store's code too.

**One place keeps the old name:** the address of the search of a record picker
(`…&controller=adminpicker&task=search&model=ConfigboxModelProducts`). A backslash in an address is not safe
on every platform (on Magento the parameters are part of the path). The picker reads both forms.

**Who is affected.** A script that reads the component's logs for a class name; a tool that reads or writes
transfer packages (a comparison of two exports, a script that builds a package); code that reads `modelName`
or a reference's `model` from `getExportData()`; code that reads the `model` of `getChildRelations()` or the
values of `getTypeModelClasses()` and compares them with a text; an MCP client that tests the `model` of an
entity; a script of the back office that reads `ownerModel` or a callable from the page.

**Find it.** The check has no rule for it (it cannot know what a compared text means). In the customization
folder and in the store's own tools:

```bash
grep -rnE --include='*.php' --include='*.js' --include='*.py' --include='*.sh' "modelName|ownedIds|externalReferences|ownerModel|getChildRelations|getTypeModelClasses|getExportData|\['model'\]" .
grep -rnE "ConfigboxModel[A-Za-z]+|ConfigboxController[A-Za-z]+|ConfigboxView[A-Za-z]+|Kenedo[A-Za-z]+Exception" <the store's log watchers, alert rules, scripts outside the folder>
```

Read each hit: is a text that the component wrote compared with an old class name? A call
(`KenedoModel::getModel('ConfigboxModelProducts')`, `instanceof`, `extends`) is not affected.

**Do.** Compare the class, not the text:

```php
use Rovexo\CbxCore\Framework\Compat\NewNames;

// Before: false since this version
if ($node['modelName'] === 'ConfigboxModelQuestions') { … }

// After: true for a text of either form, of any version
if (NewNames::same($node['modelName'], 'ConfigboxModelQuestions')) { … }
if (is_a($node['modelName'], 'ConfigboxModelQuestions', true)) { … }       // loads the class

NewNames::of('ConfigboxModelQuestions');         // 'Rovexo\CbxCore\Catalog\Models\QuestionsModel'
NewNames::inKeys($package['ownedIds']);          // a list keyed by class names, keyed by today's names
```

A package read through `ConfigboxProductTransferHelper::readProductPackage()` already has today's names,
whatever format it was written in. A tool outside PHP (a log watcher, a script that reads a package) matches
both forms: the old names are in `compat/map.php`
([how to look one up](cbx_upgrade_to_services.md#look-up-an-old-name)). Where a text of your own has to stay
as it was (a file another system reads), `\Rovexo\CbxCore\Framework\Compat\OldNames::ofCore($model)` still
gives the old name.

**Verify.** Run the code path of each changed line with a text of each form. For a tool that reads
packages: export a product and import a package that was exported before the update. For a log watcher: store
a record with the log level that writes the line, and read the line.

Guide: [the upgrade guide, r-class-names-written](cbx_upgrade_to_services.md#r-class-names-written).

---

<a id="bc-superglobals"></a>
### bc-superglobals — A controller that reads `$_GET`, `$_POST` or `$_REQUEST`

**What changed.** A task run by the console (`configbox:run-task`), by an MCP tool or by another task has
its parameters in its own request object, not in PHP's superglobals. In a browser request both are the
same, as before.

**Who is affected.** A controller in `controllers/` that reads the superglobals and whose task is also run
from the console or by a tool.

- Check: `request.superglobal` (warning), one per controller file. Libraries and templates are not looked
  at.

**Do.** Read with `KRequest::getInt()`, `getString()`, `getKeyword()`, `getVar()`.

**Verify.** `php cli/joomla.php configbox:run-task <controller> <task> name=value` gets the parameter.

<a id="bc-database-exception"></a>
### bc-database-exception — A statement the database refuses throws `DatabaseException`

**What changed.** Services read and write through `Rovexo\CbxCore\Framework\Database\Database`. A refused
statement throws `Rovexo\CbxCore\Framework\Database\DatabaseException` (a `RuntimeException`). Its message
is "The database refused the statement: … (error N)", **without the values**. Before, the same failure was
a `mysqli_sql_exception`, a plain `Exception` with the statement and its values in the text, a `FALSE`, or
the code went on with an empty answer.

**Who is affected.** Code around calls into pricing, customers, companies, payments, webhooks, the
regional sales manager's scope or the AI assistant that

- catches `mysqli_sql_exception` by name: it no longer catches these;
- compares the text of the exception's message;
- tests the answer of a write for `TRUE` (`ConfigboxCacheHelper::copyTranslationToOrder()` throws instead
  of answering).

Check: no. Grep: `grep -rnE --include='*.php' 'mysqli_sql_exception|getMessage\(\) *(==|!=|===)|strpos\(\$[a-z]+->getMessage' .`

**Still works.** `catch (Exception $e)` and `catch (Throwable $e)` catch it. Own SQL through
`KenedoPlatform::getDb()` fails as it always did. Update scripts: schema statements go the classic way
and throw the driver's exception.

**Do.** Catch `DatabaseException` (or `Exception`); read the database's error number with `getCode()`
(1062 a duplicate key) and the statement with `getSql()`.

**Verify.** Provoke the failure on a test site (a duplicate key) and see your handling run.

Guide: [The database interface](com_configbox_database_interface.md), §3.

<a id="bc-strict-input"></a>
### bc-strict-input — Lists, objects and words where an id or a text belongs

**What changed.** A service takes typed values. The old static name still casts what callers always
passed (a number as text, `NULL`), so ordinary calls answer as before. Values that were never meant are
handled differently. None of the changes lets more through than before.

| Value passed to an old static name | Before | Now |
|---|---|---|
| A list or an object as an id, an account or a text, in the sign-in, account-security, webhook, change-stamp, back-office-account and time-zone classes | Read as id 1 or the text "Array" (`setCustomerZone(a list)` wrote customer 1's zone) | A `TypeError` |
| The same in the Commerce classes (party, company, change requests, approvals, setup assistant, licence, scheduled jobs) | "Array" with a PHP warning, or an `Error` | Nothing or a refusal, without the warning |
| `TRUE` as a kind, an action, a job key (`isPermittedAction(TRUE, …)`, `getJobTexts(TRUE)`) | Matched the first entry (a loose `switch`) | Matches nothing |
| A sign-in name where a back-office account id is wanted (`ConfigboxPermissionHelper::canSeeOrders('name')`) | Looked up by name on some hosts | An id is wanted |
| A word as a person's or product's id in the partner calls | Unpredictable | 0: nobody, no product |
| `NULL` as the act of a document link | A link ending in `&act=` | No `&act=` |
| An id that is no whole number, to the cache getters (`'12abc'`, `TRUE`) | Found nothing, left a cache key of its own; `TRUE` matched `LIKE '%1%'` | Finds nothing, leaves no key; `TRUE` reads record 1 |

**Who is affected.** Code that passes request input straight into such a call without a cast.

Check: no. There is no single grep. Look at calls where the argument comes from `KRequest::getVar()`,
`$_POST` or a decoded JSON without a cast.

**Do.** Cast at the call: `(int) $id`, `(string) $text`. Check `is_array()` before you pass request
input on.

**Verify.** Call the code with the odd value on a test site: no `TypeError` reaches the visitor.

<a id="bc-calculation-values"></a>
### bc-calculation-values — Calculations: a term, an answer and a field are values

**What changed.** What goes into a calculation from a term's `getTermResult()`, from `QuestionSelection()`,
`QuestionProperty()` and `RegardingQuestion()` is a value: a number as it is, a text as a quoted text. An operator of a
formula is one of `+ - * / %`. Results of ordinary calculations are the same.

**Who is affected.** An own term type (`calc_term_types/`) whose `getTermResult()` returns an expression such as
`'2 * 3'` instead of its result; a code calculation that reads a field in which somebody wrote an expression.

Find: `grep -rn "function getTermResult" -A15 calc_term_types/` and look at what is returned.

**Do.** Calculate in `getTermResult()` and return the number. For an expression in a field, move it into a calculation
and use `Calculation(<id>)`.

**Verify.** Open a product that uses the calculation and compare its price with the shop before the update.

<a id="bc-observer-values"></a>
### bc-observer-values — What some observers get, and what they may leave

**What changed.** Event names and argument lists are unchanged. For these events the type of a value
differs, or a value that is no list or no text is no longer passed on.

| Event | Difference |
|---|---|
| `onConfigBoxGetActionPermission` | The action arrives as text (`'7'` for 7, `''` for `NULL`) |
| `onConfigboxCheckRecommendationChange` | A deadline arrives as text, also when a caller passed a number |
| `onCbxPaymentNote` | With an order that is no object the observer gets an empty object (was: what came, with a warning). A note left that is no plain value gives no note |
| `onConfigBoxGetCalculationPriceKinds` | Leaving something that is no list is a `TypeError` |
| `onConfigboxAssistantScreenTools` | Leaving something that is no list of tools: it is not taken, the component's tools stay |
| `onConfigboxAssistantScreenTool` | A tool name that is no text arrives as the text PHP makes of it |
| `onConfigboxGetComplianceRules`, `onConfigboxGetComplianceFeatures`, `onConfigboxBeforeAgentComplianceChange` | What an observer leaves that is no plain value reads as none (was: the word "Array" with a warning, or a `TypeError`) |
| The event of `ConfigboxUserHelper::setOrderAddress()` | The order id arrives as a number, also when the caller passed text |
| `onConfigboxBeforeTask` | Fires before the task's permission checks; observers are registered before the task, not at the first event |

**Who is affected.** An observer of one of these events that compares with `===` against another type, or
that leaves a value of the wrong kind.

Check: no. Grep (take the event names from the table):
`grep -rnE --include='*.php' 'function +(onConfigBoxGetActionPermission|onConfigboxCheckRecommendationChange|onCbxPaymentNote|onConfigBoxGetCalculationPriceKinds|onConfigboxAssistantScreenTools?|onConfigboxGetCompliance(Rules|Features)|onConfigboxBeforeAgentComplianceChange|onConfigboxBeforeTask)\b' .`

**Do.** Compare loosely or cast; leave a list where a list is asked for.

**Verify.** Trigger the event on a test site and see the observer's effect.

<a id="bc-commerce-values"></a>
### bc-commerce-values — A Commerce setting is text; `#__` inside a stored value

**What changed.**

- `ConfigboxCommerce2Settings::set('my_days', 5)` followed by `get('my_days')` gives `'5'` in the same
  request (it gave the number until the next request). A default that is no text still comes back as
  passed.
- A value that contains `#__` (a setting, a company name) is stored as written. The old insert put the
  table prefix in its place.

**Who is affected.** Code that compares a Commerce setting with `=== true` or `=== 5` right after
setting it.

Check: no. Grep: `grep -rnE --include='*.php' 'ConfigboxCommerce2Settings::(get|set)\(' .`

**Do.** Compare with `'1'`, or cast.

**Verify.** Read the setting after writing it, in one request.

<a id="bc-table-names"></a>
### bc-table-names — The component's tables are renamed to `cbx_…`

**What changed.** An update script (`3.8.800`) renames the tables of the component: `configbox_products`
becomes `cbx_products`, 125 tables in all. The rule: a leading `configbox_` becomes `cbx_` (102 tables); the
20 tables of the classic checkout, `cbcheckout_order_…`, become `cbx_classic_order_…`
(`cbcheckout_order_records` is `cbx_classic_order_records`); `configbox_payments` and
`configbox_payment_events` become `cbx_classic_payments` and `cbx_classic_payment_events`; the parts of the
materials lists, `configbox_parts`, become `cbx_bom_parts` (not `cbx_parts`, which is one letter from
`cbx_party`). The pairs are in
`compat/table-names.php` ([how to look one up](cbx_upgrade_to_services.md#look-up-an-old-name)). Rows, columns and foreign keys are untouched; a foreign key from a store's
table to a component table follows by itself. A view of the store that names a renamed table is made again
with the new names by the same update; a trigger of the store is reported and not changed (both below). One
small table keeps its old name on purpose:
`#__configbox_system_vars` stays beside `#__cbx_system_vars`, with a few rows that stop a release from
before the rename if it is ever started on the database. Do not drop it and do not write to it.

**What keeps working through all of 4.x.** A statement that goes through the component's database class
(`KenedoPlatform::getDb()`, the `Database` interface) may name a table by its old or its new name:

- `#__configbox_products`: translated wherever it stands in the statement.
- The prefix written out (`jos_configbox_products`): translated outside quoted texts and comments. A name in
  backticks counts as outside: `` LEFT JOIN `jos_configbox_questions` AS q `` is translated. "Quoted" means
  `'…'` and `"…"`.
- `ConfigboxUpdateHelper::tableExists('#__configbox_products')`, `tableFieldExists()`, `keyExists()`,
  `getFkConstraintName()` answer the same for either name.
- A foreign key the server named (`…configbox_pages_ibfk_1`) is found under either name.
- A table of your own (`#__configbox_my_table`, `#__my_table`) is not renamed and not translated.
- A statement may also name the **new** name (`#__cbx_products`), in SQL and as the answer of a model's
  `getTableName()`.
- Table names the **cache** is told keep the old form: an observer of `onConfigboxCacheChanges($tables, …)`
  gets `configbox_products`, and a table list of your own that you compare with it stays as it is.

**What does not.** How it shows, in every row but the last five: MySQL's error 1146,
`Table '<database>.<prefix>configbox_products' doesn't exist`, in the place where the statement runs (a
`mysqli_sql_exception`, the host's own database error, or a failing cron job or report).

| Case | What happens | Do |
|---|---|---|
| SQL that does not go through the component's database class: the host's database object (`JFactory::getDbo()`, `$wpdb`, Magento's resource connection), a cron job, a report or BI tool, a backup script with a list of tables | `Table … doesn't exist` | Write the new name there, or send the statement through `KenedoPlatform::getDb()` |
| Statements a store sends when the connection is made (`system_overrides/getInitQueries.php`) | Sent as written, not translated | Write the new name |
| An empty table prefix (common on Magento) and a name without `#__` (`FROM configbox_products`) | Not translated: without a prefix a table name is a word like any other | Write `#__configbox_products` |
| The prefix written out inside a quoted text (`WHERE TABLE_NAME = 'jos_configbox_products'`, `SHOW TABLES LIKE 'jos_configbox_%'`) | Only a text that is exactly one table's name is translated. A pattern for a family is not | Ask `ConfigboxUpdateHelper::tableExists()`, or name both families and `cbx_` in the pattern |
| A table name as a bound value (`TABLE_NAME = :name`) | Not translated: a bound value never passes the statement's text. The lookup finds nothing | Bind the new name, or ask `tableExists()` |
| A table name compared as a text, or used as a key of an array of your own: `$model->getTableName() == '#__configbox_products'` | The component's models answer the new name now (`#__cbx_products`), so the comparison is false. No error | Compare with the new name, or turn both sides with `Cbx::get(TableNames::class)->toNew($name)` (`Rovexo\CbxCore\Framework\Database\TableNames`; it takes the name with or without `#__`). `ConfigboxAssignmentsHelper::forgetForTable()` takes either name |
| A foreign key or index dropped by a name somebody gave it | The name is as it was; only the table in the statement is translated | Ask `getFkConstraintName($table, $column)`, guard with `keyExists()` |
| A view of your own that names a component table | The update makes it again with the new names. A view the database refuses to make again fails on every read, and the update goes on | Nothing before the update. After it, read what `configbox:migrate` printed; for a view it names as not made again, run the statement it gives: ["A view of the store"](#bc-table-names-views), below |
| A trigger of your own whose statements name a component table | The update leaves it and reports it. It fails each time it fires, and the statement that fired it fails with it | Drop it before the update, make it again with the new names after it: ["A trigger of the store"](#bc-table-names-triggers), below |
| A table of your own that you want renamed too | Not renamed unless listed | See below |

**Who is affected.** Every store gets the rename. Code is affected only in the cases of the table.

Check: `sql.prefix` (a note for each statement with a written-out prefix, with the tables it names) and
`table.compare` (a warning for a comparison with an old name; a name used as a key of an array is not seen, the
last grep below finds it).
Grep 10 of the upgrade guide finds names that stand outside a statement. SQL outside the customization
folder (cron jobs, reports) is not seen by the check: look for it by hand. Greps for the rows of the table,
in the customization folder:

```bash
grep -rnE --include='*.php' "getDbo\(\)|\$wpdb|getConnection\(|getTableName\('(configbox|cbcheckout)_" .         # SQL that goes another way
grep -rnE --include='*.php' "(FROM|JOIN|INTO|UPDATE|TABLE) +\`?(configbox|cbcheckout)_[a-z_]+" .                  # no #__ and no prefix
grep -rnE --include='*.php' "LIKE +'[^']*(configbox|cbcheckout)_[^']*%|TABLE_NAME *= *[:?]" .                       # patterns, bound names
grep -rnE --include='*.php' --include='*.sql' "CREATE +(OR +REPLACE +)?([A-Z=_ ]+ +)?(VIEW|TRIGGER)" .               # views and triggers the folder makes
grep -rnE --include='*.php' "getTableName\(\) *[!=]=|[!=]=+ *[^ ;]*getTableName\(\)|\[[^]]*getTableName\(\)\]" .           # a table name compared, or as a key
```

**Do.** Nothing for statements with `#__` through `KenedoPlatform::getDb()`. For the rest, the table above.
New code writes the new names. To turn the folder's statements to the new names in one go (optional):
[r-sql](cbx_upgrade_to_services.md#r-sql).

A table of your own with an old-style name keeps it and works as before; the dashboard lists such tables as
a tip. To have one renamed and translated like the component's, return the pair from
`database/table_names.php` in the customization folder **before** the update runs:

```php
<?php
return array(
	'configbox_my_table' => 'cbx_my_table',
);
```

A pair added after the update: rename the table in an update script of your own first.

<a id="bc-table-names-views"></a>
**A view of the store.** A view keeps the table names it was made with, so it would fail from the rename on.
The update makes it again: right after the rename, every view of the database that names a renamed table is
replaced (`CREATE OR REPLACE`) by the statement the database holds for it (`SHOW CREATE VIEW`), with the new
table names and nothing else changed. You do nothing before the update.

- **What stays.** The view's own name, its columns, `ALGORITHM`, `SQL SECURITY`, `WITH CHECK OPTION` and its
  `DEFINER`. A table name inside a quoted text of the view (`'jos_configbox_products' AS source`) is a value
  and stays as well. A view on a view, a table with the database written in front of it, and an empty table
  prefix are handled. Whoever reads the view from outside (a report, a BI tool) needs no change.
- **One thing that can differ.** The database stores with a view the character set and collation of the
  connection that made it (`SELECT CHARACTER_SET_CLIENT, COLLATION_CONNECTION FROM information_schema.VIEWS`).
  After the update they are those of the component's connection (`utf8mb4`, the server's default collation
  for it). It matters only for quoted texts inside the view that are compared or sorted. If a view of yours
  depends on it, make it again from your own client after the update.
- **What the update tells you.** `configbox:migrate` prints one `[NOTE]` that names the views it made again,
  and one `[WARNING]` for each view it could not make again, with the answer of the database and the finished
  statement. The same lines are in the upgrade log (`configbox_upgrade_errors.log`). The MCP tool `cbx_apply_migrations`
  returns them as `notes`.
- **A view the update could not make again** does not stop the update. Every read of it fails
  (`ERROR 1356 … references invalid table(s)`) until somebody runs the statement from the report. The usual
  reason: the view belongs to another database account (its `DEFINER`), and the site's account may not make a
  view for another account (`ERROR 1227 … Access denied; you need (at least one of) the … privilege(s)`). The
  update does not put the site's account in its place, because with `SQL SECURITY DEFINER` that account decides
  what the view may read. Run the statement with the definer's account or an administrator's.
- **Views it cannot see.** A view whose text the site's account may not read (it lacks `SHOW VIEW`) is listed
  as "could not be read". A view in **another** database that reads this database's tables is not seen at
  all: look for it by hand (the second statement below).

Check after the update, and at any time later:

```bash
php cli/joomla.php configbox:migrate --status    # a [WARNING] lists views and triggers that still name an old table
```

```sql
-- every view of this database, and what it reads: only cbx_ names of the component should be left
-- (MySQL 8; on MariaDB and MySQL 5.7 read VIEW_DEFINITION of information_schema.VIEWS instead)
SELECT VIEW_NAME, TABLE_NAME FROM information_schema.VIEW_TABLE_USAGE WHERE VIEW_SCHEMA = DATABASE();
-- views of other databases on this server that read this one
SELECT TABLE_SCHEMA, TABLE_NAME FROM information_schema.VIEWS
WHERE TABLE_SCHEMA <> DATABASE() AND VIEW_DEFINITION LIKE CONCAT('%`', DATABASE(), '`.%');
```

The dashboard shows "… database views still use old table names and no longer work" while one is left.

A script of the store that makes the view (`updates/` in the customization folder, through
`KenedoPlatform::getDb()`) needs no change: its statement is translated like any other. On a new installation
it makes the view with the new names.

<a id="bc-table-names-triggers"></a>
**A trigger of the store.** The update does not change triggers and does not stop for them. What happens to
one:

| The trigger | After the rename |
|---|---|
| Is on a renamed table and touches only the row it fires for (`SET NEW.title = UPPER(NEW.title)`) | Works. A trigger moves with its table |
| Names a renamed table in its statements (`UPDATE jos_configbox_products …`, on whatever table it is) | **Fails each time it fires** (`ERROR 1146 … Table 'jos_configbox_products' doesn't exist`), and the statement that fired it fails with it: the order, the save, the import is not stored |

The update reports each trigger of the second kind: a `[WARNING]` in `configbox:migrate` and the upgrade log
with its name and its table, a warning in `configbox:migrate --status`, and on the dashboard "… database
triggers still use old table names and fail when they run". It stays there until the trigger is made again.

Find them **before** the update, and plan the change:

```sql
SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE();
SHOW CREATE TRIGGER `jos_my_trigger`;     -- keep the answer
```

**Do**, for a trigger whose statements name a component table:

1. Drop it by hand right before the update, **on every environment** (test, staging, live). A trigger that
   fails stops whatever writes to its table, and that includes the update scripts that run after the rename:
   one of them failing leaves the update half done until the trigger is dropped and the update is run again.
2. Make it again with the new names in a script of the store (`updates/<next number>.php`), which runs after
   the component's scripts. Through `KenedoPlatform::getDb()` the statement may still say `#__configbox_…`:
   it is translated. `DROP TRIGGER IF EXISTS` first makes the script safe to run twice.

```php
// <customization>/updates/<next number>.php
$db = KenedoPlatform::getDb();
$db->setQuery("DROP TRIGGER IF EXISTS `#__my_count_pages`");
$db->query();
$db->setQuery("
	CREATE TRIGGER `#__my_count_pages` AFTER INSERT ON `#__cbx_pages` FOR EACH ROW
	UPDATE `#__cbx_products` SET `custom_1` = `custom_1` + 1 WHERE `id` = NEW.`product_id`
");
$db->query();
```

**Verify.** `configbox:migrate --status` says `Table names: cbx_... (<n> tables renamed)` and has no
warning. n is at most 125; a database that never had some of the tables shows fewer (122 in one real store).
A `[NOTE]` that lists the store's own tables with an old-style name is expected and no warning. No
`[WARNING]` names a view or a trigger. The dashboard has no warning about table names, views or triggers.
Open the pages your own SQL serves, read each view of the store once (`SELECT COUNT(*) FROM <view>`), and run
your cron jobs once.

**If the update stops.** The dashboard and the upgrade log say why: a table that is there under both names
with rows in both (a backup restored on top of a renamed database), or tables that stayed busy. Nothing is
renamed when it stops. A view or a trigger does **not** stop it. Fix the cause, then
`configbox:migrate:unblock` and `configbox:migrate`. There is no way back to an older release other than the
backup from before the update.

**If a later script stops with error 1146 and an old table name** (`Table '…configbox_…' doesn't exist`), a
trigger of the store fired and failed: the tables are renamed, the script that wrote to the trigger's table
is not done. Drop the trigger (`configbox:migrate --status` names it), then `configbox:migrate:unblock` and
`configbox:migrate`; make the trigger again afterwards.

**New lines in `configbox_deprecated.log`.** A store's statement with an old table name, a class asked for by
its old name from a file of the customization folder, and a class file of the old kind each get one line per
place and day that begins `Old style:`. So does a model asked for with the prefix Admin and a file of
`model_property_customization/` under a model's name of before; their lines until now ("Deprecated model class name",
"Deprecated model property customization file") came with every request and are gone. Nothing else changes for them: they keep working. A store that
watches this log for new lines (a monitor, a test that wants it empty) will see them:
[Find what is still old-style: the log](cbx_upgrade_to_services.md#old-style-log). One new file appears beside
the logs, `cbx_old_style_use_seen.txt` (what was written today).

<a id="bc-controller"></a>
### bc-controller — New members of `KenedoController`, and the events around a task

**What changed.** `KenedoController` has four new methods: public `takeRedirect()`; protected
`executeTask()`, `playOutResponse()`, `getResponses()`. `execute()` returns what the task returned. A task
may return a response; when it returns one and echoes as well, the response wins, the echoed output is
not sent and a warning is logged. A returned response also wins over `setRedirect()`. Downloads discard
all output buffers. The work at the end of a request (log, session, order mails, search index, licence
check) runs from one queue; a piece that fails is logged and the rest still runs.

**Who is affected.** A controller of the store that declares a method named `takeRedirect`,
`executeTask`, `playOutResponse` or `getResponses` with another meaning, or one that returns a value from
a task and echoes too.

Check: no. Grep:
`grep -rnE --include='*.php' 'function +(takeRedirect|executeTask|playOutResponse|getResponses)\(' controllers`

**Still works.** A task that echoes and returns nothing. `$this->redirect()`, `setRedirect()`,
`ConfigboxApiResponse::send()`.

**Do.** Rename the clashing method. Let a task either return a response or echo.

**Verify.** Open each task of the controller.

Guide: [Tasks and responses](com_configbox_tasks_and_responses.md).

<a id="bc-template-parts"></a>
### bc-template-parts — The part `adminlicense/notices`

**What changed.** The licence notices are rendered by a service, which includes the part `notices` of the
view `adminlicense` (a store's override first). The part still gets `$notices` and `$asCard`. Inside it
`self::` and `static::` are no longer `ConfigboxLicense`, and `$this` is not the view.

**Who is affected.** A store's override of `views/adminlicense/tmpl/notices.php` that uses `self::`,
`static::` or `$this`.

Check: no. Grep: `grep -rnE 'self::|static::|\$this' views/adminlicense/tmpl/notices.php`

**Do.** Write the class name: `ConfigboxLicense::…`.

**Verify.** Open the dashboard and the licence screen of the back office.

<a id="bc-back-office-logo"></a>
### bc-back-office-logo — The logo of the back office

**What changed.** The CBX logo is in the blue band of the dashboard, as the part `logo` of the view
`admindashboard`. The old CONFIGBOX picture above every screen is gone: the element `.configbox-logo` in
`views/admin/tmpl/default.php`, its rules in the stylesheets and `assets/images/configbox-logo.png`. Joomla,
WordPress and Magento had hidden it.

**Who is affected.** A store whose `custom.css` shows a picture of its own through `.configbox-logo`, or that
uses the old file.

Check: no. Grep: `grep -rn 'configbox-logo' .`

**Do.** Put your own picture into `templates/admindashboard/logo.php`
([Dashboard, The parts](com_configbox_dashboard.md#4-the-parts)). For a picture above every screen, override
`templates/admin/default.php`.

**Verify.** Open the dashboard in the light and the dark scheme.

<a id="bc-form-problems"></a>
### bc-form-problems — Checkout and quote request: problems at the field, sign-in button, auto-fill

**What changed.**

- A failed "Place order" or "Request a quote" no longer shows a box with all problems at the top. The first field with
  a problem takes the focus and is scrolled into view; a problem without a field is a notice above the buttons. The
  templates `commerce2checkout/default.php` and `commerce2exit/self.php` no longer render the part `errorsummary`.
- The server's refusals about the visitor's details and the buyer type are no longer a system message at the top of the
  page: they come back as `data-field-issues` on the view and are shown at their fields.
- "Have an account? Sign in" in `commerce2guestdetails/default.php` is a button (`cb-btn cb-btn-outline cb-btn-sm`), no
  longer a `cb-link`. The hook class `commerce2-guest-signin-link` is the same.
- Address fields carry `autocomplete` with a group: `shipping address-line1`, `billing postal-code`. The visitor's
  details in the checkout are in the group `shipping`. The tokens come from the property definitions
  (`ConfigboxAddressStoreFields::getAutocomplete()`), `$this->getAutocomplete()` in `commerce2guestdetails`.
- The dialog "Add to a quote" (`commerce2partner/quotedialog.php`) is `modal-dialog-centered modal-dialog-scrollable`,
  and its body has `cb-float-fields`: labels inside the fields, which need `placeholder=" "`.
- A `cb-link` with an icon, with `cb-link-accent` or on a `summary` has no underline at rest, nor have the links of
  "Your details" and "Signed in as".

**Who is affected.** A store that overrides one of the templates named above, or `commerce2checkout/newaddress.php`,
`commerce2checkout/shipping.php`, `commerce2buyertype/company.php`, `commerce2customer/address_store_fields.php` or
`commerce2partner/quotedialog_reference.php`. An override keeps working as it is: it keeps what it renders - the summary
box, the link, tokens without a group, labels above a field that has no `placeholder`. Nothing fails.

Check: no. Grep: `grep -rnE "errorsummary|commerce2-guest-signin-link|autocomplete=" data/customization/templates/commerce2*`

**Do.** Compare the override with the new core template and take over what you want: drop the `errorsummary` line, the
button's classes, the `autocomplete` calls, `placeholder=" "`. CSS of your own that styled
`.cb-link.commerce2-guest-signin-link` now meets a button. A test that waits for `[data-cb-error-summary]` waits for the
field's message instead (`#<field id>_error`).

**Verify.** Press "Place order" in an empty checkout: the first field has the focus and its message, the page did not
jump to its top. Let the browser fill in an address: both the details and the delivery address are filled.

Guide: [Accessibility](com_configbox_accessibility.md#when-a-form-has-something-wrong).

<a id="bc-delivery-templates"></a>
### bc-delivery-templates — Checkout, order page and mails: parts for delivery and parcels

**What changed.** The Commerce checkout can offer delivery methods and carriers' live prices, and an order can have
several parcels. The core templates load parts for it. An override made from an older template does not load them.

| Override of | What it lacks | What happens |
|---|---|---|
| `commerce2checkout/default.php` | `$this->renderView('deliverymethods');` between `billing` and `payment` (it prints nothing while delivery methods are off) | **The buyer sees no choice, and the order still gets a delivery method with its cost**: a form that posts no `delivery_option` gets the method the store preselects. Where the store preselects none, the order is refused |
| `commerce2checkout/payment.php`, `review.php` | The section number is `3 + $this->deliverySections` and `4 + $this->deliverySections`; `review.php` also loads the part `reviewdelivery` | A wrong number; the review does not name the delivery |
| `commerce2checkout/summary.php` | The part `deliverytotal` in place of `delivery` while `$this->deliveryOn` | The delivery is missing in the summary |
| `commerce2checkout/summary.php` | The hidden field `shown_total` with `$this->getShownTotal()`, inside `.commerce2-summary-figures` | An order is taken without asking again when the total changed after the page was opened |
| `commerce2order/default.php`, `documents.php` | The parts `delivery`, `deliveryinfolink` and `tracking` | The customer does not see the method or the parcels |
| `commerce2ordermail/default.php` | The part `shipments` (the table with carrier and tracking number moved into it) | The mail names the order's own number only, not every parcel |
| `commerce2ordermail/lines.php`, `addresses.php`, `totals.php` | `isDeliveryLine()`, `getDeliveryFactsText()`, `getDeliveryAddressBlock()`, `$this->deliveryLaterNote` | The delivery appears as if it were a product |
| `commerce2customer/list_orders.php`, `commerce2partner/list_orders.php` | The column "Delivery" with `$this->shipmentsByOrder` | The column is missing |

**Who is affected.** A store that overrides one of these templates. The delivery rows matter once **Offer delivery methods
in the checkout** is switched on; it is off after an update.

Check: no. Grep: `find data/customization/templates -path '*commerce2checkout*' -o -path '*commerce2order*' -o -name 'list_orders.php'`

**Do.** Before you switch delivery methods on, compare each override with the core template and take over the lines above.
Start with `commerce2checkout/default.php`.

**Verify.** With delivery methods on, open the checkout with an address: the section "Delivery" is there. Order, and
compare the method and its cost on the page, on the order and in the mail.

Guides: [Delivery methods](com_configbox_delivery_methods.md), [Carriers and shipments](cbx_carriers_and_shipments.md).

<a id="bc-order-lines"></a>
### bc-order-lines — A line without a product, and the order status `partly_shipped`

**What changed.**

- In a store with delivery methods, an order and a quote carry the delivery as a **line of its own**. In
  `#__cbx_order_line` and `#__cbx_quote_line` it has `line_kind = 'delivery'` and belongs to no product; a product's line has
  `line_kind` NULL. In the API the line has `kind` (`product` or `delivery`) and an object `delivery`.
- An order has a new status, `partly_shipped`, between `confirmed` and `shipped`: set when only a part was handed over. It is in
  the database, in the API and in the webhook `order.status_changed`.

**Who is affected.** Reports, exports, an ERP connection and templates that expect a product on every line, count lines, or know a
fixed list of statuses.

Check: no. Grep: `grep -rnE "cbx_(order|quote)_line|cbcheckout_.*line|'(confirmed|shipped)'" <folder> <reports and connections>`

**Do.** Leave out or book the delivery line on purpose: `COALESCE(line_kind, '') <> 'delivery'`. Keep it in sums: the order's total
contains it. Treat a status you do not know as "in progress", and add `partly_shipped`.

**Verify.** Send an order with a delivery cost and one that is partly shipped through the connection.

Guides: [Delivery methods](com_configbox_delivery_methods.md), [Dispatch](cbx_dispatch.md).

<a id="bc-dispatch"></a>
### bc-dispatch — Dispatch is on after the update

**What changed.** Stores that sell through Commerce get the screen **Dispatch** under Commerce and a column about the parcels in the
orders list. Dispatch is switched on by the update. It changes no order by itself. On Magento it is not there: orders and
shipping are Magento's.

**Do.** To leave it out: Settings, section Dispatch, switch it off (column `dispatch_enabled` of `#__cbx_config`).

Check: no. Guide: [Dispatch](cbx_dispatch.md).

<a id="bc-permissions"></a>
### bc-permissions — Permissions by area, API keys and the command line

**What applies now.**

- *Staff.* What somebody may do is given per area (`quotes:view`, `orders:manage` …), on the screen Permissions or in the website's
  user administration. The update gives every user group that could open CBX the areas of the everyday work. A store that sells with the
  classic checkout takes orders and payments from the permissions that one had (see and edit orders, invoices), and a "Denied" stays one
  in every store. Settings, approvals and
  prices go only to the groups that had the matching right. WordPress's Editors are given nothing, nor is a role on Magento without
  the menu entry of CBX (a regional sales manager's role excepted). Connections, system, PHP code and the export of personal data are with
  the full administrators until they give them to somebody.
- *People named for requests on Magento* are administration users. A customer named before becomes the administration user with the
  same e-mail address; one without is left out, and the dashboard says who. `approval_recipients` and `quote_pricers` take ids of
  administration users.
- *The page Approvals on Magento* is for administration users, who sign in there with their own user and second step. The e-mails about
  new requests lead to it. To leave it out: Permissions, Who handles what, "Deciding on the website". An own `approvals` or
  `quotepricing` template shows who is signed in with `$this->staffBar`; copy that line from the original.
- *Customers on Magento* have no rights in CBX. The customer attribute "ConfigBox permissions" gives none, and the platform method
  `setPlatformUserCapability()` is gone; the dashboard names the customers who had one.
- *Screens of a store's own* open for full administrators only, until they say which permission they need.
- *Records of a store's own* in the API (`getEntityName()`) are closed to every key and assistant until the model names its area with
  `getApiArea()`.
- *The back-office assistant* does what the person at the panel may do, limited per area under Settings (`ai_admin_areas`). The
  setting `ai_admin_read_also` and its event are gone.
- *API keys.* Keys use the same names as the roles. **Every API key made before the update ends**, and so does every connected
  assistant. Make new keys on the screen Keys (menu Automation). System accesses of sales partners and companies go on working.
- *Command line.* `configbox:token:*` is now `cbx:key:*`. The commands use the key in `server-key.php`, which the installation makes; another one
  is given in the environment variable `CBX_KEY`. The MCP server on the command line (`configbox:mcp`) needs a key in `CBX_KEY`: a personal
  or a store key, not the server's.
- *Orders of the classic checkout.* The statuses about money (paid, refunded, incorrect amount, unsupported currency) are set by people with
  `payments:manage`. Confirmed, shipped and cancelled need `orders:manage`.
- *Customer groups and website groups.* A website group that opens the back office or has CBX permissions is chosen by a full administrator.
- *Product packages with PHP code* are imported with `code:manage`, on the command line too.
- *Keys and AI agents of a customer* work while the customer's account does: a blocked, suspended or deleted account ends them.
- *Customer groups.* "Automated quotation download" also decides about the PDF of a Commerce quote in the customer's account. A
  sales partner orders directly only for customers whose group has checkout; for the others they raise a quote.

**Who is affected.** A folder with back-office screens or API records of its own. Systems that call the API with a key. Scripts and cron jobs that
name a `configbox:token:` command or start the MCP server. An override of `commerce2quote/default.php`, `commerce2customer/list_quotes.php`
or `commerce2partner/list_quotes.php`: the address of the PDF is an empty text where the group may not download it.

Check: `screen.permission`. Grep: `grep -rnE "configbox:token|configbox:mcp|urlPdf|urlCustomerPdf|quotePdfUrls" <folder>`

**Do.**

1. Open Permissions after the update and look at the roles.
2. Name the area in the controller of every own screen:

   ```php
   protected function getPermissionArea() {
   	return 'orders'; // or an area of the store's own
   }
   ```

3. Name the area in the model of every own record the API offers: `function getApiArea() { return 'customers'; }`.
4. Make new API keys and enter them in the connected systems.
5. In an override, draw the PDF link only when its address is not empty:

   ```php
   <?php if ($this->urlPdf !== '') { ?>
   	<a href="<?php echo hsc($this->urlPdf);?>">PDF</a>
   <?php } ?>
   ```

Guides: [Areas, roles and screens of a store's own](com_configbox_permissions.md),
[API tokens and scopes](../technical/com_configbox_api_tokens_and_scopes.md).

<a id="bc-signin-help"></a>
### bc-signin-help — Sign-in: help for a lost passkey or app

**What applies now.** At the second step of the sign-in people can ask the store for help. Staff reset the sign-in after they
have spoken to the person. The person then gets a link that works once, for 24 hours, and only with the password. Until they
have set up a new passkey or app, the password alone lets nobody in.

**Who is affected.** A folder with a copy of one of these templates. A copy goes on working, but without the lines below nobody
can ask for help there, and an older reset form on the customer record is refused.

Check: `template.incomplete`.

**Do.** Add to the copy, in the place of the old lines:

| Copy of | Replace | With |
|---|---|---|
| `user/loginform.php` | the line with `LOGIN_SECOND_STEP_LOST` | `<?php echo $this->getLoginHelpHtml($idPrefix);?>` |
| `commerce2guestdetails/signin_second.php` | the line with `LOGIN_SECOND_STEP_LOST` | `<?php echo KenedoView::getView('ConfigboxViewUser')->getLoginHelpHtml('commerce2_guest_', $this->signInFormIds['help']);?>` |
| `commerce2guestdetails/signinforms.php` | nothing: add it next to the other forms | `<form id="<?php echo hsc($this->signInFormIds['help']);?>" class="cb-login-help-form" method="post" novalidate="novalidate"></form>` |
| `admincustomer/default.php` | `<details class="cb-signin-reset">` with its form and script | `<?php $this->renderView('signinreset'); ?>` |
| `accountsecurity/content.php` | nothing: add it above the first section | `<?php if ($this->usedBackupCode) { $this->renderView('backupused'); } ?>` |

The new parts can be overridden alone: `user/loginhelp.php`, `admincustomer/signinreset.php`, `accountsecurity/backupused.php`. The page
of the link is `signinlink/default.php`.

`ConfigboxAccountSecurity::resetFactors()` in a store's own code works as before: it sends no link.

<a id="bc-first-visit"></a>
### bc-first-visit — A visitor who only looks has no session yet

**What changed.** A new visitor who opens a configurator page gets it on a provisional session: no CBX session and no cookie
yet. The page's script `configbox/configurationsession` starts them right after, before it sends anything else.

**Who is affected.** A script or a test that reads the session or its cookie on the first page, and a client of the runtime API
that keeps no cookies: a cart position belongs to the session that got it, and `makeSelection` answers 404 `CART_POSITION_NOT_FOUND` for any other.

Check: no. Grep: `grep -rnE "makeSelection|cartPositionId|document\.cookie" <folder>`

**Do.** Listen for `cbConfigurationRestored`, or read the session after the first answer. A client keeps its cookies between two calls and takes the position from the
answer it got.

Guides: [A new visitor's session](storefront/configurator.md#a-new-visitors-session), [Runtime API](../technical/com_configbox_runtime_api.md).

<a id="bc-order-press"></a>
### bc-order-press — Checkout: the order button while delivery options are looked up

**What changed.** In the Commerce checkout of a store with delivery methods the order button is no longer
`disabled` while the options for an address are looked up. A press waits for the answer. It orders only if the
total and the delivery method are the ones the buyer saw. With another total or method, or after a lookup that
failed, nothing is sent: a line above the button (`[data-cbx-order-note]`, class `commerce2-order-note`,
`role="status"`, in the part `review`) says so and asks for another press.

**Who is affected.** A script or a browser test that presses the button right after it changed the address, and
overrides of `commerce2checkout/deliverymethods.php` and `commerce2checkout/review.php`.

Check: no. Grep: `grep -rnE "commerce2-place-order|data-text-updating-total" <folder> <the store's tests>`

**Still works.** An override of `review.php` without the line: the script puts it above the button.

**Do.**

- A script or a test: wait until no `[data-cbx-delivery][aria-busy="true"]` is on the page before the press, or press again
  when the line has text.
- An override of `deliverymethods.php`: add the attributes `data-text-press-again-total`,
  `data-text-press-again-method` and `data-text-press-again-failed` from the core template. Without them the
  line stays empty, and the buyer is not told why nothing was ordered.
- To place the line yourself in `review.php`:
  `<div class="commerce2-order-note" role="status" data-cbx-order-note></div>`.
- Texts: `CBX_DELIVERY_PRESS_AGAIN_TOTAL`, `CBX_DELIVERY_PRESS_AGAIN_METHOD`, `CBX_DELIVERY_PRESS_AGAIN_FAILED`.

**Verify.** On a test site change the country to one with another delivery price and press the button at once:
no order, the line names the new total. The second press orders.

Guide: [Delivery methods](com_configbox_delivery_methods.md).

<a id="bc-cli"></a>
### bc-cli — Console commands are written once, in the component

**What stays.** Every name, option, argument and exit code, and the store's `cli/commands.php`.

**What applies now.**

- The commands are classes in `src/<Area>/Commands/`. `Joomla\Component\Configbox\Administrator\Console\…` is gone.
  Joomla has this now; the classes of Magento (`Rovexo\Cbx\Console\…`) and WordPress (`ConfigboxCliCommand`) go with
  the updates of their packages.
- `ConfigboxCliHelper::COMMAND_ADDONS` and `RETIRED_COMMANDS` are gone. Ask `ConfigboxCliHelper::getAddonRefusal()` and
  `getRetiredCommandText()`, or `Framework\Console\CommandList`.
- Joomla: a command applies the updates of the database that wait, as it always did on WordPress. The `migrate`
  commands, the ones that only look and the scheduled ones do not
  ([which](../technical/com_configbox_cli_commands.md#2-architecture--where-the-code-lives)).
- An option that takes a number refuses anything else with exit 1.
- A failure nothing caught is one line and exit 1. The place in the code comes with `-v` (WordPress: `--debug`).
- A command refused for its key or a missing add-on prints its one line on standard error and no title.
- Titles start with "CBX", and some sentences of the output differ between the hosts no longer.
- WordPress: a command that takes no options or words refuses them with exit 1, as the others do
  (`wp configbox cache-clear --bogus`).
- WordPress: with `--format`, `strings-purge` prints an empty list when nothing is orphaned and `product-export --list`
  leaves out the line with the number of products. `generate-types --check` ends on "Error:", not "Warning:"; exit 1 as
  before.
- New: `--format=table|csv|json|yaml|count` on the lists, `configbox:platform:check`; `docs:reference`,
  `groups:backfill`, `shipments:update`, `agentpay:refund` and `cbx:signin:reset` on every host.

**Who is affected.** A script that searches a command's text for a word; code that extends or calls a command class.

- Check: no. Grep: `grep -rnE 'Administrator.Console|Cbx.Console|ConfigboxCliCommand|COMMAND_ADDONS|RETIRED_COMMANDS' .`

**What to do.** In scripts, read the exit code or `--format=json`. To change a command, put a class at its path in the
customization folder ([Commands as classes](com_configbox_custom_cli_commands.md#4-commands-as-classes)).

<a id="bc-magento-scripts"></a>
### bc-magento-scripts — Magento: a theme without RequireJS

**What changed.** On a product page `configbox/m2` talks to Magento's own scripts: the validation of the
add-to-cart form and the price box. It asked for `jquery` and `mage/validation` on every theme. A theme without
RequireJS and jQuery (Hyvä) has neither, so each page logged "Script error for "jquery"", and stores put stand-ins at
the address the loader made up (`<theme>/Rovexo_Configbox/web/lib-assets/jquery.js`). Now `configbox/m2` leaves
these three things out when the page has no RequireJS of Magento's own, and an add-to-cart that waited for the
configuration is sent with `form.requestSubmit()`. The component's copy of RequireJS, which is on the page once a
script in the AMD format was asked for, says so: `window.require.isCbxCopy === true`.

**Who is affected.** A Magento store with such a theme.

Check: no. Find the stand-ins: `find app/design -path '*lib-assets*'`

**Do.** Delete the stand-ins. They are not asked for any more. A theme of this kind checks the configuration
before its add-to-cart and shows the price itself, as before: the event `cbPricingChange` carries the prices.

**Verify.** A configurable product as a customer who may buy, with the browser's console open: no 404 for
`jquery.js`, no "Script error". Change an answer and press "Add to cart" at once: one line in the cart, with the
new answer.

<a id="bc-magento-tax-rate"></a>
### bc-magento-tax-rate — Magento: a configuration's tax rate is Magento's own for its product

**What applies now.** The tax of a configuration made on a Magento product page is what Magento charges the
visitor on that product. CBX asks Magento for it, product by product. The session value `cbtaxrate` and the
request value `taxRate` are not read. Without such a page (an AI agent, the back office, the console) the rate
of the CBX tax class applies, as before.

**Who is affected.** A customization on Magento that sets or reads `cbtaxrate`, or that asks for a rate by tax
class only.

**What to do.**

- Name the product instead of a rate:
  `Cbx::get(\Rovexo\CbxCore\Pricing\Tax\HostProductRates::class)->noteShown($cbxProductId, $magentoProductId)`.
  It counts only when that Magento product sells this CBX product.
- Hand the product along when you ask for a rate: `ConfigboxPrices::getTaxRate($taxClassId, $productId)`, and in
  the same way `getTaxes()` and `getLineTax()`. `getProductTaxRate($productId)` needs no change.
- For another source of the rate, put your own class behind the interface `HostTaxes`
  ([platform interfaces](com_configbox_platform_interfaces.md)).

<a id="bc-magento-admin-address"></a>
### bc-magento-admin-address — Magento: back-office addresses carry their parameters in the path

**What changed.** A link of the CBX back office on Magento is
`/<admin>/configbox/admin/index/controller/<name>/…/key/<secret key>/`. It was
`/<admin>/configbox/admin/index/key/<secret key>/?controller=<name>`. An address with a query string is still
answered, with the same secret key.

**Who is affected.** Browser tests and scripts that read the secret key or the controller out of a link.

Check: no. Grep: `grep -rnE 'index.{0,3}/key' <the store's tests>`

**What happens.** The pattern finds nothing, and a request without the key is answered with the dashboard's page (200)
instead of the task's answer.

**Do.** Allow for what may stand before `key/`: `configbox/admin/index/(?:[^\s"'?#]*/)?key/([0-9a-zA-Z]+)`.

<a id="bc-magento-shutdown"></a>
### bc-magento-shutdown — Magento: a callback given to `registerShutdownFunction()` runs

**What changed.** On Magento, `KenedoPlatform::p()->registerShutdownFunction($callback)` did nothing: the callback
never ran. It goes into the kernel's queue for the end of the request now, as on Joomla, WordPress and the
standalone platform, and runs once PHP ends the process. CBX's log hands its own piece to it too: a fatal error of a
CBX page is written to CBX's log as well. Magento's own error handling stays as it is (its report, its error page).

**Who is affected.** A customization on Magento that registers a callback this way and relied on it never running.

**What to do.** Nothing, as a rule. A callback that should not run on Magento leaves the call out there, or asks the
host's name first. For work of your own at the end of a request, the kernel's queue under a name is the better place:
`Cbx::get(Kernel::class)->atEndOfRequest($callback, 'my work')`
([tasks and responses](com_configbox_tasks_and_responses.md)).

<a id="bc-magento-together"></a>
### bc-magento-together — Magento: the module and the library start only together

**What changed.** Magento's side of CBX moved from the library into the module Rovexo_Cbx (package `rovexo/cbx-magento`):
its accounts, addresses, mails, response heads and the rest. A library (`rovexo/cbx-lib`) newer than the module does not
start: CBX says which module part is missing, before it changes anything in the database, also under `setup:upgrade`. The
composer packages require each other's version; this is for files copied by hand and an update that stopped half-way.
In the same way a Magento older than 2.4.4 (magento/framework 103.0.4) is refused at start when the files were copied
there by hand, past Composer's check.

**Who is affected.** A shop that updates only one of the two packages.

**What to do.** Update both together: `composer update rovexo/cbx-magento rovexo/cbx-lib`, then `bin/magento setup:upgrade`.
Do not put the files of an older CBX over the new ones: an older CBX runs every newer file it finds in `helpers/updates`.

<a id="bc-magento-page"></a>
### bc-magento-page — Magento: what CBX's views hand over for the page is the module's `MagentoDocument`

**What changed.** The scripts, script declarations, stylesheets and style declarations a view adds, the page title and the
generator tag are kept by `Rovexo\Cbx\Host\MagentoDocument` in the module, behind the interface `Document`, no longer by
`KenedoPlatformMagento2`. `KenedoPlatform::p()` still answers every public method it had (`addScriptDeclaration()`,
`renderStyleSheetLinks()` …), and the module's `assets.phtml` prints the module's document.

| What you may have | Now | What to do |
|---|---|---|
| Code that reads `$headScriptDeclarations` or `$bodyScriptDeclarations` of the platform object | still answers when read, with the document's lists. Writing to them ends in an error or hides CBX's scripts: appending (`$platform->headScriptDeclarations[] = '…'`) makes PHP's notice "Indirect modification of overloaded property", which Magento turns into an error page; assigning a whole list makes a property of its own that hides the document's list from then on | hand your own script over with `addScriptDeclaration()` (`$toBody = true` for the body); read the lists with the module's `Rovexo\Cbx\Host\MagentoDocument::getHeadScriptDeclarations()` / `getBodyScriptDeclarations()` - the interface `Document` has no reader for them |
| Code that reads the protected `$stylesheetUrls`, `$inlineStyles`, `$scriptAssets`, `$documentTitle` or `$generatorTag` of a class that extends `KenedoPlatformMagento2` | gone | ask the interface: `Document::getDocumentTitle()`, `getGeneratorTag()`; print the stylesheets with `renderStyleSheetLinks()` |
| A class that extends `KenedoPlatformMagento2` and overrides a document method (`addStylesheet()`, `setDocumentTitle()` …) | not asked any more | put [a class of your own](com_configbox_platform_interfaces.md#3-putting-your-own-class-in) behind `Document`, extending `MagentoDocument`: the old script lists above are read through its two readers, so a class that does not extend it ends those reads in an error |

A store theme with its own copy of the module's `view/frontend/templates/assets.phtml` (or the admin one) goes on
working unchanged: the copy calls `renderStyleSheetLinks()` and reads `$platform->headScriptDeclarations`, and both still
answer from the module's document.

**Who is affected.** Own code of the kinds in the table.

Check: no. Grep: `grep -rnE 'headScriptDeclarations|bodyScriptDeclarations|stylesheetUrls|inlineStyles|scriptAssets|documentTitle|generatorTag' app/code app/design --include='*.php' --include='*.phtml'`

**Verify.** A configurator page and CBX's cart: the page source has CBX's stylesheets and its script declarations, and the
browser's console shows no error.

<a id="bc-mails"></a>
### bc-mails — Approval mails go through the Commerce mailer

**What changed.** The mails about an order that waits for a company's approval are sent by the same
mailer as every other plain-text mail of Commerce: the same frame, the same event
(`onConfigboxCommerceBeforeMail`, type `approval`). The method `frame()` of the approval mails is gone.
From `ConfigboxCommerce2PartnerMail`, the protected `getPortalUrl()`, `getApprovalsUrl()`,
`getBackOfficeLink()` and `absoluteUrl()` are gone.

**Who is affected.** A store that changed the frame of approval mails in a class of its own, or a mail
class that extends `ConfigboxCommerce2PartnerMail` and calls one of the four methods.

Check: no. Grep: `grep -rnE --include='*.php' 'getPortalUrl|getApprovalsUrl|getBackOfficeLink|absoluteUrl' .`

**Still works.** A mail class that extends `ConfigboxCommerce2PartnerMail` and uses `send()`,
`getStorefrontUrl()`, `siteRoot()` and `MAIL_TYPE`. Observers of `onConfigboxCommerceBeforeMail`.

**Do.** Change `$mail['html']` in an observer of `onConfigboxCommerceBeforeMail` (by type), or replace
`CommerceMailer` in `src/Sales/Commerce/`. For the links ask `Cbx::get(MailLinks::class)`.

**Verify.** Trigger the mail on a test site with the mailer pointed at a catcher.

---

## Only if the folder already has classes in `src/`, or builds services by hand

A folder from before the services has no `src/` directory and skips this section.

<a id="bc-constructor"></a>
### bc-constructor — A service's constructor gained arguments

**What changed.** When a service starts to ask another service, it gets a new constructor argument,
**always at the end**. This happened to about a hundred services while the areas moved, and will happen
again until the release that ships the architecture.

**Who is affected.** A store class that extends a service **and has a constructor of its own**; code that
makes a service with `new Service(…)`.

- Check: `constructor.arguments` (error): it names the `parent::__construct()` call and what the
  constructor needs now. Not seen: a constructor that never calls the parent's, and `new` by hand.

**Still works.** A store class without a constructor: the container fills the arguments.

**Do.** Take the parent's parameters and pass them on: [r-constructor](cbx_upgrade_to_services.md#r-constructor).
Never make a service with `new`: ask `Cbx::get()` or name it in a constructor.

**Verify.** The check shows no `constructor.arguments`. On an installation the page that uses the service
loads without "Too few arguments".

<a id="bc-declaration"></a>
### bc-declaration — A method or property declared unlike the service's

**What changed.** Services declare parameter and return types. PHP refuses a subclass whose method does
not fit.

- Check: `method.declaration` (error: a missing return type, fewer parameters, static against not static,
  lower visibility, a narrowed parameter; warning: a type the check cannot compare, for example two
  classes), `property.type` and `property.static` (error), `class.final` (error).

**Do.** Copy the method's declaration from the service's file, types and defaults included.

**Verify.** The check shows none of the four codes. `php -l <file>` passes.

<a id="bc-seams"></a>
### bc-seams — Seam methods of services are gone

**What changed.** While areas moved one after the other, a service called a neighbour that had not moved
yet through a small protected method (`emitCreated()`, `tellOfDecision()`, `getManagersCondition()`,
`tellDeciders()`, `getFooter()`, `storeTimeZone()`, `getArticleLinkHtml()` and the like). Once the
neighbour was a service, the caller took it by constructor and the protected method went, or it asks the
service now.

**Who is affected.** A store class in `src/` that overrode such a method to change what the neighbour
was asked.

Check: `method.declaration` does not see it (an override of a method that is gone is just a new method).
Grep each `protected function` of your `src/` classes against the service's file.

**Do.** Replace the neighbour's service: `CbxCustom\Api\Webhooks\WebhookEmitter` for every webhook of
the store, not one method per caller.

**Verify.** Each overriding method in `src/` exists in the class it extends.

<a id="bc-pricing-rows"></a>
### bc-pricing-rows — Rows from four pricing services hold text

**What changed.** Rows that `StoreLinePrices`, `PartnerCustomerPrices`, `DocumentCurrencyRules` and
`DocumentCurrencyConversion` hand out (`getCopy()`, `apply()`, `getChangeBlocker()`,
`quoteFrozenReason()`) hold every value as text or `NULL`, also whole-number columns (`'5'`, not `5`).

**Who is affected.** New code that asks these services and compares with `===` against a number. The old
static names answer as before.

**Do.** Compare with `(int)`, or read through `Rovexo\CbxCore\Framework\Data\Row`.

<a id="bc-constants"></a>
### bc-constants — A constant of an old class does not follow a replaced service

**What changed.** A constant cannot forward. `ConfigboxLicense::CONTROLLERS`,
`ConfigboxChatAdvisorHelper::PRICING_DIGEST_MAX_CALCULATIONS` and the like keep the component's value when
a store's class replaces the service and its constant. The services read their own constant.

**Who is affected.** A store that replaces a service's constant and reads the old class's constant
elsewhere.

**Do.** Read the constant from the service: `Cbx::get(ControllerGate::class)::CONTROLLERS`.

---

## By area

<a id="bc-advisor"></a>
### bc-advisor — The AI assistant for visitors (`ConfigboxChatAdvisorHelper`)

**What changed.** The class forwards to services under `Rovexo\CbxCore\Assistant\Advisor\`. All of its
static methods are still there, the protected ones too.

| Your code | Now | Do |
|---|---|---|
| Calls `ConfigboxChatAdvisorHelper::isConfigured()`, `getSettings()`, `getToolDefinitions()`, `getProductInformationSources()`, `callApi()` … | Works | - |
| Observers of `onConfigboxGetCustomTools`, `onConfigboxGetProductInformationSources`, `onConfigboxGetCatalogInformationSources`, `onConfigboxChatAdvisorIsAvailable`, `onConfigboxGetChatAdvisorCorner`, `onConfigboxFilterCatalogIndexProductIds`, `onConfigboxGetChatReviewLimits`, `onConfigboxChatReviewFailed` | Unchanged | - |
| A class that extends `ConfigboxChatAdvisorHelper` and overrides a method (for example `unwrapReviewInput()`) | The override no longer changes what the assistant does | Replace the service: `ReviewAnswers::unwrapInput()` |
| Reflection on its static properties (`$settings`, `$configRow`, `$memoAvailable` …) | Declared, never filled, never read | `AdvisorSettings::get()`, `AdvisorSettings::forget()` |
| `ConfigboxChatAdvisorHelper::resetSettings()` to make the gate answer again | Forgets the settings; the gate keeps its answer for the request, as before | - |
| Code around a tool or a turn that expected a refused statement to be skipped | A `DatabaseException` | [bc-database-exception](#bc-database-exception) |
| Reads a constant of the old class after replacing a service's constant | The old value | [bc-constants](#bc-constants) |

Check: no for the rows above: the methods and the properties are still declared, so `property.gone`,
`method.gone-inherited` and `reflection.gone` have nothing to report. Grep: `grep -rnE --include='*.php' 'extends +ConfigboxChatAdvisorHelper|ConfigboxChatAdvisorHelper::\$' .`

Kept on purpose, so nothing to change: the journal is pruned by the database's `NOW()`; a tool called by
name runs on any surface (only the tool set offered to the model is limited by surface); `callApi()`
ignores its key argument.

Guide: [The chat advisor](../technical/com_configbox_chat_advisor.md), §15.

<a id="bc-server-card"></a>
### bc-server-card — `/cbx-api/mcp/server-card` gives the card in MCP's format

**Who notices:** a program of yours that reads the store's server card at `/cbx-api/mcp/server-card`.

Until 4.2 the address gave the same document as `/.well-known/mcp.json`. It now gives the card in the format of the MCP
extension: `$schema`, `name`, `version`, `title`, `description`, `websiteUrl`, `remotes`, as
`application/mcp-server-card+json`. `endpoint`, `authentication` and the list of tools are not in it.

**What to do:** read `/.well-known/mcp.json`, which is as it was, or `remotes[0].url` for the address of the server.
More: [what assistants can find out about your store](cbx_assistant_discovery.md).

<a id="bc-default-language"></a>
### bc-default-language — Only the default language of a text is required

**What changed.**

- A required translatable field needs a text in the store's **default language** only. Before, it needed one in every active
  language. The default language is the setting **Default language** (`language_tag`, called "Shop Manager default language"
  before); where none was chosen it is the first active language.
- A language whose key is missing or `NULL` in the data keeps its stored text. Before, saving deleted it. An empty text (`''`)
  still deletes it. In the REST API and the MCP tools a `null` clears the language, and one that is not sent is kept, as before.
- The text `0` is stored. Before, it counted as empty.
- A product, page or product list without a title in a language gets its web address there from the title in the default
  language. An address you do not send stays as it is. The update (3.8.920) and switching on a language make the missing ones for
  records that are there already; an address that is there is not changed. When the AI or a person on the review screen
  translates such a title later, its address follows the translation and the former one redirects for the time set in "Old Alias Lifetime" (not on WordPress, where it stays).
- The form shows the default language first and folds away the fifth and later languages. With the AI add-on and an AI key it has
  the button **Translate**. The star for "required" is at the default language only.
- On WordPress a language added in CBX Languages or WPML is no longer live in CBX at once. The owner switches it on under
  **CBX → Languages** or in the settings, where **Active Languages** now shows on WordPress, too. Languages that are active
  already stay so.

**Who is affected.**

- An import or script that left a language out *in order to* delete its text.
- A check of your own that relied on CBX refusing a record without all translations.
- WordPress: a script that adds a language to the website and expects it in the shop. Switch it on with
  `Cbx::get(LanguageSwitch::class)->switchOn('fr-FR')` (`Rovexo\CbxCore\Catalog\Translation`).
- A property type of your own that extends `KenedoPropertyTranslatable` and overrides `check()` or `store()`: your method still
  decides.
- Your own copy of `properties/tmpl/translatable.php`: it works, but shows neither the fold nor the button nor a star.
- CSS or scripts that expect every `.cb-translation` to be visible, or a star at each of them.

- Check: no.
- Grep: `grep -rnE "KenedoPropertyTranslatable|TranslatableProperty|cb-translation|cb-lang-switcher" <folder>`;
  `find <folder> -name "translatable*.php"`

**Do.** Send `''` for a text you want to delete. To require all languages again for a field, give it a type of your own:

```php
class KenedoPropertyAlltranslations extends KenedoPropertyTranslatable {

	public function getRequiredLanguages() {
		return KenedoLanguageHelper::getActiveLanguages();
	}

}
```

Take the new template over into your copy, or delete the copy and override one of its parts instead
([the parts](com_configbox_catalogue_translation.md#the-button-translate-on-a-form)). The star belongs to
`.cb-translation.is-required`.

**Verify.** Choose the default language in the settings. Save a product with a title in that language only, and open it in the shop
in another language: it shows the title of the default language. Run your import and compare the texts of one product.

<a id="bc-cart-weight"></a>
### bc-cart-weight — The weight of a cart and of an order counts the quantity

**What changed.** The `weight` of a cart, a quote and an order was the sum of one piece of each line. It is now
the sum of piece × quantity. The `weight` of a cart position or a line stays that of one piece.

**Who is affected.** Stores whose shipping methods have weight bands: orders of more than one piece can get
another method, or none where the bands end too early. Code that multiplied the weight itself counts twice.

- Check: no.
- Grep: `grep -rnE --include='*.php' '(cart|order|quote)[A-Za-z]*->weight' .`

**Do.** Check the upper weight of your shipping methods against your largest orders. In code, take the total as
it is, and multiply only the weight of a position or a line.

**Verify.** Put ten pieces of a product into the cart: its weight is ten times that of one.

<a id="bc-partner-totals"></a>
### bc-partner-totals — What a sales partner earned is one sum in the base currency, after refunds

**What changed.** `Commerce2CommissionService::getPartnerTotals()` converts every order into the store's base currency before
it adds up. A store can now also take commission back when an order is refunded (setting **Deduct commission after a refund**,
off as delivered): the new key `deducted` says how much, and `total` is `commission` + `overage` less `deducted`.
`getEarnings()` of one order has the new key `deductions`; its other keys are what they were.

**Who is affected.** Stores with their own copy of `commerce2partner/list_orders`, `commerce2partner/tab_overview` or
`company/summary`: they keep working, but do not show the deductions. Code that adds `commission` and `overage` itself.

- Check: no.
- Grep: `grep -rnE --include='*.php' 'getPartnerTotals|getEarnings\(' .`

**Do.** Read `total` where you mean what the partner has coming. With the setting on, take the lines with
`deductionsByOrder`, `deducted` and the part `company/deductions` over into your copies.

**Verify.** Switch the setting on, record a refund of a partner's order and compare the partner's overview with the company's
record: both show the same sum. Remove the refund: both are as before.

<a id="bc-store-days"></a>
### bc-store-days — The VAT reports, tax rates and day filters go by the store's days

**What changed.** A day begins at midnight in the store's time zone: for the quarter and month of the VAT reports, the year of the
distance-selling threshold, the day a tax rate or an exemption begins or ends, and the daily reminders. The day filters of
the quote lists go by the time zone of the person who looks. Times are stored in UTC as before.

**Who is affected.** Stores whose time zone is not UTC. The reports are counted from the orders each time they are opened, CBX
keeps no copy of what you filed: an order placed around midnight between two periods can stand in another period than in a
report made before the update. Also code with a day filter of its own on a column that holds days without a time.

- Check: no.
- Grep: `grep -rnE --include='*.php' 'extends .*DayFilter' .`

**Do.** Check the store's time zone (Settings › Store basics › Time zones). Then compare the orders of the last hours before and
the first hours after the start of the period you filed last with your return, once. In a day filter on a column without
times, let `hasTimes()` return `false`. In code of your own, take days from
[`StoreDays`](../technical/com_configbox_time_zones.md#days).

**Verify.** Open the VAT report of the quarter you filed last: its figures are those of your return, or differ by the orders
you found.

<a id="bc-account-names"></a>
### bc-account-names — A sign-in leaves a delivery address that names somebody else

**What changed.** When a customer signs in, or their website account is stored, the account's name and e-mail address go into the
billing address as before. The delivery address takes them only where it is empty or had the billing address's. An account
without a name changes no name.

**Who is affected.** Code that takes `shipping_first_name`, `shipping_last_name` or `shipping_email` of a customer for the
account's own.

- Check: search the folder for `shipping_first_name`, `shipping_last_name` and `shipping_email`.

**Do.** For the person who has the account, read the `billing_` columns.

**Verify.** Sign in as a customer whose delivery address names somebody else: both addresses are as they were.

<a id="bc-address-recipient"></a>
### bc-address-recipient — An address names somebody where the account has no name

**What changed.** Somebody who is signed in and whose account has no name (WordPress asks for none) enters a recipient or
a company with a new address, in the checkout and in the customer area. A saved address with neither is not taken for an
order. Everybody else sees no change: without a recipient the delivery goes to the person who orders. The rule is the
service `Rovexo\CbxCore\Customer\AddressRecipients`; the part `commerce2checkout/newaddress.php` reads
`$this->recipientMessage` ('' where nothing is asked).

**Who is affected.** A store that overrides `commerce2checkout/newaddress.php`. The override goes on working: the server
asks for the recipient, and its message stands above the order button instead of at the field.

Check: no. Grep: `find data/customization/templates -path "*commerce2checkout/newaddress.php"`

**Do.** Take the recipient's field over from the core template: `data-required="1"`, `data-required-unless`,
`aria-required`, `aria-describedby`, `data-message-missing` and the message line under it. For another rule put a class at
`src/Customer/AddressRecipients.php` in your customization folder (`isNeeded()`, `isMissing()`).

**Verify.** Sign in with an account without a name and order with recipient and company empty: the page goes to the
recipient's field. With a company alone the order goes through.

<a id="bc-only-where"></a>
### bc-only-where — A core field says what the website has to be, not its name

**What changed.** The `platforms` of the core's fields is a word now (`OnlyWhere::CBX_SHOWS_PRODUCTS`), no longer a list of
names, and the core's `platformDefaults` became `defaultElsewhere`. In the generated schemas such a field has
`x-configbox-only-where` and `x-configbox-default-elsewhere` in the place of `x-configbox-platforms` and
`x-configbox-platform-defaults`.

**Who is affected.** Code that reads or changes these two settings of a **core** field, for example
`in_array('joomla', $propDefs['baseprice']['platforms'])`, and a program that reads the two schema keys.

- Check: search the folder for `'platforms'` and `'platformDefaults'`.

**Still works.** Both settings, with names, in the store's own fields; and in a core field a store sets them on.

**Do.** Ask the field: `$property->appliesToThisPlatform()`. In a definition, compare nothing: set `platforms` to a constant of
`Rovexo\CbxCore\Framework\Platform\OnlyWhere` or to a list of names.

**Verify.** The form shows the fields it showed before.

Guide: [Settings of a property definition](../technical/com_configbox_property_definition_settings.md), §11 and §12.

<a id="bc-long-lived"></a>
### bc-long-lived — A host that answers many requests in one process

**What changed.** CBX can run in a process that lives longer than one request. Services are dropped
between two requests; the static properties of old classes are set back to their declared values.

**Who is affected.** Only a store on such a host. On Joomla, WordPress and Magento every request is a
process of its own and nothing changes.

**Do.** A store class with static properties is named once:
`RequestMemory::addStaticClass('Class', ['what stays'])`. A service that must stay implements
`ProcessScoped`. Anything else observes `onConfigboxForgetRequest`. Never keep something of the request
in a `static` variable inside a function: nothing reaches it.

Guide: [Tasks and responses](com_configbox_tasks_and_responses.md), §12.

---

## Planned, not built yet

Write code today that survives these. Details and rules:
[the upgrade guide, "Planned next"](cbx_upgrade_to_services.md#planned-next).

| Planned | What it will mean | Write today |
|---|---|---|
| **The old table names are removed** (`configbox_…`, `cbcheckout_…`; renamed in 4.2, see [bc-table-names](#bc-table-names)) | With a major version after 4.x the translation of the old names ends | New code writes the `cbx_…` names with `#__`. Never a foreign key or index by a written-out name: ask `ConfigboxUpdateHelper::getFkConstraintName()` |
| **Return types and typed properties on classes that stores extend** (`KenedoModel`, `KenedoView`, `KenedoController`, properties, question types) | Comes with a major version, with a tool that adds them to a customization | Nothing to do now |
