# CBX on Joomla — Platform Guide

> **Audience:** integrators and developers running CBX on Joomla · **Scope:** what is specific to the Joomla edition — installation, the extensions that ship, storefront wiring, ACL, the Joomla wrapper, the CLI and repairs · **Last reviewed:** 2026-12-30
>
> **Store admins:** the task-oriented manual is the [Admin Guide](../../admin-guide/README.md) —
> start with [CBX on Joomla](../../admin-guide/getting-started/platform/cbx-on-joomla.md),
> which covers the same ground in plain language. This document is the technical counterpart.

**TL;DR** — Joomla is CBX's **reference host**: CBX owns the entire shop (configurator,
cart, checkout, orders, customers, email, tax, shipping, payment) and Joomla supplies the site
around it — pages, menus, users, template and ACL. Nothing in the general documentation is
switched off. The Joomla-specific work is **wiring the storefront with menu items**, which is also
what drives SEF routing.

---

## 1. Division of labor — what Joomla owns, what CBX owns

Unlike the Magento edition, almost everything belongs to CBX. This table exists mainly to
show how little Joomla is responsible for:

| Concern | Owned by | Notes |
|---|---|---|
| Configurator (pages, questions, answers, rules, calculations, visualization) | **CBX** | The whole configurator reference applies unchanged. |
| Product lists, product pages | **CBX** | Surfaced through Joomla menu items — see §4. |
| Cart & checkout | **CBX** | CBX runs its own storefront checkout. |
| Orders, invoices, manufacturing slips | **CBX** | `cbx_order*` tables for Commerce orders, `cbx_classic_order_*` for the classic checkout; the Orders screen is fully present. |
| Customers & customer groups | **CBX**, on top of Joomla identities | Shoppers authenticate as Joomla users; the CBX customer record holds address, group and B2B data. See §6. |
| Transactional email | **CBX** | The Notifications screen drives per-status emails; CBX sends them through Joomla's mailer. |
| Tax, currencies, shipping, payment | **CBX** | All configured in CBX's **Settings** screen: payment methods, shipping and countries are lists in folded groups there, not menu entries of their own. |
| Languages | **Joomla** site languages + CBX's own strings | Joomla supplies the language list; CBX translates its content in its own edit screens (EAV `#__cbx_strings` (old name `#__configbox_strings`)), not through Joomla language files. |
| Pages, menus, navigation | **Joomla** | Menu items are how the storefront becomes reachable — §4. |
| Users, groups, access levels, ACL | **Joomla** | CBX adds its own actions to Joomla's permission system — §5. |
| Template / look and feel | **Joomla** | CBX views render inside the site template. |

## 2. Installing and updating

CBX ships as a **Joomla package** (`pkg_configbox`) installed through
**System → Install → Extensions**. The package installs the component plus the module and plugins
listed in §3, and sets `blockChildUninstall`, so the parts cannot be removed individually.

- **Requirements** (checked by the installer script, `installer_file.php`, which stops with a readable message
  before anything is changed):
  - Joomla **4.0 – 6.x** (4.4 or later is recommended). Joomla 3 is refused by the package's own script
    before the first extension is installed.
  - PHP **8.1 – 8.5**, with the extensions `gd`, `json`, `mbstring`, `mysqli`, `soap`, `xml`, `zip`,
    `openssl` and `reflection`.
  - The **ionCube Loader**, because the pricing and rule engine ships encoded: version 13 or later, at least
    14 on PHP 8.3, 15 on PHP 8.4 and 15.5 on PHP 8.5.
  - The database version is not checked. Joomla 5 and 6 themselves need MySQL 8.0.13 or later.
- **Installing in the browser:** **System → Install → Extensions → Upload Package File**, with
  `pkg_configbox-<version>.zip` as it was downloaded. The file is large (about 90 MB), so PHP's
  `upload_max_filesize` and `post_max_size` must be above that.
- **Installing on the command line:** `php cli/joomla.php extension:install --path=/path/to/pkg_configbox-<version>.zip`.
- **Updating** is the same install of the newer package over the existing one (`method="upgrade"`). Never
  uninstall first. The manifest carries an `<updateservers>` entry but it is **commented out**, so
  Joomla's Update component will *not* offer CBX updates — do not expect one-click updates in
  **System → Update**. The CBX **Dashboard** says when a newer version is out.
- **Database schema and data updates** are CBX's own, not Joomla's: versioned scripts under
  `helpers/updates/<version>.php` (and a store's own under `data/customization/updates/`), applied by
  `ConfigboxUpdateHelper::applyUpdates()` on the next request and from the CLI. When and how they run
  after an update, and how to repair a failed one, is in §7a. Full detail:
  [migrations](../../technical/com_configbox_migrations.md).
- **Licensing** is domain-bound. CBX asks for the key the first time it is opened (the setup wizard);
  later it is on the **Licence and add-ons** screen, reached from the Dashboard's licence card.
  `configbox:licence:status` shows it on the command line.

## 3. What the package installs

| Extension | Type | Job |
|---|---|---|
| **CBX** (`com_configbox`) | component | The application itself — site and administrator |
| **System - ConfigBox** (`plg_system_configbox`) | system plugin | Boots CBX into the request; serves the `/cbx-api/…` XHR endpoint; holds the switch for the menu in Joomla's admin sidebar — §8a |
| **User - ConfigBox** (`plg_user_configbox`) | user plugin | Keeps Joomla users and CBX customer records in step |
| **Authentication - ConfigBox** (`plg_authentication_cbcheckout`) | authentication plugin | Lets customers authenticate during checkout |
| **ConfigBox - Console commands** (`plg_console_configbox`) | console plugin | Registers the `configbox:*` and `cbx:*` CLI commands — §7 |
| **Smart Search - ConfigBox** (`plg_finder_configbox`) | finder plugin | Adds the catalog to Joomla's Smart Search: every published product, once per language, with its product lists as a search filter. Setup: [site search](../../customization/com_configbox_site_search_getting_started.md) |
| **Privacy - ConfigBox** (`plg_privacy_configbox`) | privacy plugin | Lets Joomla's Privacy component include ConfigBox in an export or removal request |
| **ConfigBox Currencies** (`mod_configboxcurrencies`) | site module | Optional currency switcher for a template position |

The names are the ones Joomla shows in **System → Manage → Plugins** and **Content → Site Modules**; the
component itself is listed as **CBX**. Eight extensions. The two last plugins came later than the others: a site that is updated by copying files
instead of installing the package has their files but not the extensions, because only Joomla's installer
registers a plugin (Extensions → Discover finds them).

The release is built by `tools/make-package.sh`; the shipped set is declared by the `MODULES` /
`PLUGINS` tables at the top of that script **and** `<files>` in `tools/pkg_configbox.xml` — adding
an extension means editing both, and nowhere else.

**The component manifest is the install contract, not the zip.** Two rules, both learned the hard
way on an upgrade of an existing 3.4.4 site (2026-09-06):

- It declares **`<element>com_configbox</element>`**. Joomla derives the element from `<name>` when
  none is given, and the name has read `CBX` since 2026-08-28 — a site that installed ConfigBox as
  `com_configbox` would otherwise get a *second* component `com_cbx` (with a colliding admin menu
  item) while its `com_configbox` stays at the old version.
- Its `<files folder="site">` / `<files folder="admin">` lists name **every** top-level folder and
  file the package ships. Joomla copies what the manifest names and nothing else, silently: a
  release once shipped `generated/` inside the zip but not in the manifest, and every install fataled
  on the first record class. `make-package.sh` now fails the build when a staged entry is not named;
  adding a top-level directory to the component means adding it to the manifest in the same change.
- **The installer deletes nothing on its own.** An upgrade keeps every file of the old version that the
  new one does not overwrite, and ConfigBox discovers some parts by scanning directories
  (`classes/rule_condition_types`, `classes/calc_term_types`, the payment providers) - on the 3.4.4
  site the retired `ConfigboxConditionElementAttribute.php` was still there and the rule editor offered
  it as a second "Answers to questions" category. So the component keeps the list of what earlier
  versions shipped and this one does not in **`helpers/retired_files.txt`**; the installer script's
  postflight removes those paths (best effort, never failing the install), and `make-package.sh` refuses
  a package whose staged files include any entry on the list, because the removal runs *after* the copy.
  CBX also works through the list once at runtime (`Framework/Updates/RetiredFiles.php`), so files copied by
  hand are cleaned up as well; it never touches `data/` or the customization folder.
  Retiring a file, a view or a vendored library version means adding it to that list in the same change.

## 4. Wiring the storefront — menu items and SEF

**A CBX view reaches visitors only through a published Joomla menu item.** This is the one
structural difference from the other hosts (WordPress uses a shortcode; Magento uses the catalog).

The CBX group of the Menu Item Type picker offers (titles from `views/<view>/tmpl/*.xml`):

| Group | Types |
|---|---|
| Catalog | *Product List*, *Product*, *Configurator Page*, *Shopping Cart* |
| Accounts | *Customer Account Page*, *Customer Login Form Page*, *Customer Register Form*, *Edit Customer Account Page*, *Customer area*, *Company account request* |
| Sales partners and staff | *Sales partner area*, *Sales partner account request*, *Dealer locator*, *Approvals*, *Quotes (pricing)*, *Order listing for shop managers* |
| Legal pages | *Terms and Conditions Page*, *Refund Policy Page*, *Privacy Notice Page*, *Delivery Information Page*, *Imprint Page*, *Model Withdrawal Form Page* |
| Your own pages | *Custom* (an anchor for a custom view, see the SEF doc) |

There is deliberately **no Checkout type** — checkout is reached from the cart. *Approvals* and *Quotes
(pricing)* are meant for staff: set the menu item's access level accordingly (the XML's description says which).

**The setup assistant can make them.** Its *Menu items* step creates the missing items in every language
the site has (with Joomla's language filter, in the menu that holds that language's Home item), each with the
access level of the accounts it is for, and puts the legal pages into a footer menu
(`Host/Site/JoomlaStorefrontMenu.php`).

**You need far fewer items than it looks.** The router resolves a configurator URL by walking from
the most specific menu item to the least: an exact `configuratorpage` item → a parent `product`
item → any `productlist` item. One Product List item therefore gives every product and
configurator step a URL beneath it; per-product items are for deliberate site structure, not a
requirement.

Readable paths (`/en/demo-products/car/motor.html`) come from the **SEF Segment** field on
products and pages, which is translatable and must be unique per language. The full round trip —
`ConfigboxRouter`, the controller SEF hooks, custom-view anchors and the `/cbx-api/` endpoint — is
documented separately in [SEF URLs](com_configbox_sef_urls.md); read that before adding a custom
view with its own clean URL.

**What Global Configuration → Site → SEO must say:**

| Setting | Needed | Why |
|---|---|---|
| Search Engine Friendly URLs (`$sef`) | **Yes** | Without it there are no readable paths, and the `/cbx-api/` rules are not attached at all (the system plugin registers them only when SEF is on) |
| Use URL Rewriting (`$sef_rewrite`) | **Yes** | Everything under `/cbx-api/` — PunchOut, the AI advisor, customers' AI agents (MCP, OAuth), the HTTP API — and `/llms.txt`, `/.well-known/…` must reach `index.php` without `index.php` in the path. CBX counts rewriting as on only when both settings are on (`Host/Site/JoomlaUrls.php`), and the dashboard's Health card warns otherwise. The web server needs Joomla's rule too: `htaccess.txt` renamed to `.htaccess` on Apache, `try_files $uri $uri/ /index.php?$args;` on nginx |
| Add Suffix to URL (`$sef_suffix`) | either | With it, pages and endpoints end in `.html` (`/en/cbx-api/cart/reloadCartSummary.html`); CBX reads both forms |

User guide for the same: [Switch on URL rewriting](../../admin-guide/getting-started/switch-on-url-rewriting.md#joomla).

**Multilingual sites.** Turn on Joomla's **System - Language Filter** plugin, give each content language its
own menu with a Home item, and tick the same languages under **Settings → Languages → Active Languages** in CBX
(its translatable fields then show one input per language). CBX takes its language list from Joomla's content languages (`#__languages`). The
system plugin must run after the language filter so that endpoint addresses come out as `/{lang}/cbx-api/…`:
the installer sets that order, and every request corrects it if somebody moved it
(`Host/Routes/PluginOrder.php`). If the order cannot be changed, CBX stops with a message saying to move
**System - ConfigBox** behind **System - Language Filter** under **System → Plugins**.

## 5. ACL — the actions CBX registers

CBX declares its own actions in `access.xml`. They are set on CBX's own screen, **Permissions**, and stored in Joomla's
rules of the component, so **System → Global Configuration → CBX → Permissions** shows the same.

| Action | Meaning |
|---|---|
| `core.admin` | Joomla's own: change the component's permissions |
| `core.manage` | Open CBX in the back office. Alone it opens no area |
| `cbx.<area>.view`, `cbx.<area>.manage` | See, or see and change, an area: `catalog`, `materials`, `quotes`, `orders`, `payments`, `customers`, `conversations`, `settings`, `connections`, `system` |
| `cbx.code.manage` | Edit templates, connectors and other code |
| `cbx.customers.approve`, `cbx.orders.approve`, `cbx.quotes.price`, `cbx.customers.privacy` | The separate rights, in no area |
| `cbx.regionalmanager` | Marks a group as regional sales managers: only their own sales partners |

They are **for people who work for the store, not customers**. See
[permissions](../../technical/com_configbox_permissions.md).

## 6. Identity — Joomla users and CBX customers

Shoppers sign in with their Joomla account; CBX does not run a second login. The user plugin
maps the Joomla user to a CBX customer record, and a guest cart is moved onto the account on
login rather than discarded. The system plugin keeps the two in step on every storefront request:
a signed-in Joomla user without a customer record gets one - unless a store's observer of
`onCbxCustomerBeforeMadeForAccount` says no (staff who sign in on the storefront, say; see
`docs/customization/com_configbox_events_and_observers.md`, "Customer / auth"). Address, company and VAT data live on the CBX side, not in the
Joomla user profile. Guest ordering is available where the configuration allows it.

## 7. Command line

The `configbox:*` suite runs on Joomla's console:

```bash
php cli/joomla.php list configbox                     # what there is; "list cbx" for the key commands
php cli/joomla.php configbox:cache:clear
php cli/joomla.php configbox:migrate [--status] [--clear-failed-flag]
php cli/joomla.php configbox:migrate:unblock [--dry-run] [--skip-version=<version> [--track=core|customization]]
php cli/joomla.php configbox:platform:check [--all]
php cli/joomla.php configbox:engine:status
php cli/joomla.php configbox:charset [--status]
php cli/joomla.php configbox:licence:status
php cli/joomla.php configbox:customization:check
php cli/joomla.php configbox:run-task <controller> [<task>] [key=value ...] [--user=<selector>]
php cli/joomla.php configbox:config:get|config:set|config:list ...
php cli/joomla.php configbox:sysvar:get|sysvar:set|sysvar:list ...
php cli/joomla.php cbx:key:server [--reset]
```

The commands that should run on a schedule (webhook delivery, payment checks, the assistant's review and
others) and their cron lines are in
[Schedule the recurring scripts](../../admin-guide/getting-started/schedule-the-recurring-scripts.md#joomla).

**Every command runs with a key.** Without the environment variable `CBX_KEY` it uses the installation's
**server key**, a file at `components/com_configbox/data/store/private/server-key.php` that the first command
creates. Run the commands as the user the website runs as, so that the file can be written and read. After
the database was copied from another site, or when the file is lost, the commands refuse to run until
`cbx:key:server --reset` makes a new one. The `cbx:key:*` commands make keys of their own, for example for
an AI agent on the server, which the server key is not accepted for.

**Links in the command's output.** The console has no request to read the site's address from. Commands that
write links (mails from scheduled jobs, `run-task`) take it from Joomla's `--live-site=https://your-store.example`
option, else `live_site` in `configuration.php`, else **Settings › Store basics › Address of your shop**, else the
address visitors used last. Details: [CLI commands](../../technical/com_configbox_cli_commands.md).

Note the **colon-separated** names here — the WP-CLI wrapper hyphenates the same commands
(`wp configbox cache-clear`), because WP-CLI subcommands cannot contain colons. `--user` accepts an
e-mail, a CBX user id or `platform:<host-user-id>`; on WordPress the same option is
`--cb-user`, since WP-CLI reserves `--user`. `migrate --status` reports whether work is
outstanding without applying anything, so deploy scripts can gate on its exit code.

The commands are classes of the component (`src/<Area>/Commands/`), the same on every website system. The
**console plugin** hands them to Joomla's console and must be enabled for `php cli/joomla.php list` to
show them; it starts CBX only when one of its commands runs. `configbox:platform:check` says whether
Joomla gives CBX everything it needs. Full reference:
[CLI commands](../../technical/com_configbox_cli_commands.md).

## 7a. After an update, and repairing a failed one

**When the database update runs.** The installer copies the files, removes the retired ones and then
(`installer_file.php`, `applyDatabaseUpdates()`):

| How the package was installed | The database update |
|---|---|
| Fresh install, or CBX was not started in that request (usually `php cli/joomla.php extension:install`) | runs at once in the installer, then the caches are cleared |
| Upload in the administrator over an existing CBX (the system plugin has started the old version) | runs with the **next page** that opens, normally the one the installer shows next. Joomla says so in a message. On a large store that page can take minutes: let it load |
| `extension:install` where the old version had already started CBX (an older console plugin) | runs after the package's last extension, in a new PHP process (`configbox:migrate`, then `configbox:cache:clear`). If that fails or cannot be started, `extension:install` ends with exit code 1 and names the command that finishes it |
| Files copied by hand (a Git deploy) | runs with the next request that starts CBX, or with `configbox:migrate`. Plugins new to this version are not registered: **System → Install → Discover** |

The reason for the split: the request that installs the package may already hold the old version's classes
in memory, and the scripts may only run with the new ones.

**Check it worked:** the Dashboard names a failed update; `configbox:migrate --status` exits 0 only when
nothing is pending or frozen; `configbox:platform:check` and `configbox:engine:status` (the encoded engine
matches the component) should both report no faults. A store with its own customization runs
`configbox:customization:check` after every update.

**When a script fails.** CBX stops at the failing script, sets `failed_update_detected` and runs no later
script until somebody lifts it. Nothing is rolled back, so the backup is the only way back.

1. Read the cause: the Dashboard, `configbox:migrate:unblock --dry-run` (the failing script, the error and
   the tail of the log), or the log itself, `configbox_upgrade_errors.log` in CBX's log folder (§9).
2. Fix the cause the message names.
3. `configbox:migrate:unblock`, then `configbox:migrate`. Or both in one: `configbox:migrate --clear-failed-flag`.
   Scripts that already ran are skipped.
4. Only for a script whose effect is already in the schema: `configbox:migrate:unblock --skip-version=<version>`
   counts that script and all below it as applied without running them (`--track=customization` for a
   store's own scripts).
5. `configbox:cache:clear`.

**Other repairs.**

- **Pages look wrong after an update:** `configbox:cache:clear`, empty Joomla's cache (**System → Clear
  Cache**), and compare any overridden template with the new one (§9). On PHP with APCu and
  `apc.enable_cli` off, the CLI cannot reach the web server's APCu cache: reload PHP-FPM.
- **"ConfigboxComponent not found" after files were copied by hand:** delete
  `administrator/cache/autoload_psr4.php`; Joomla writes it again
  ([SEF URLs](com_configbox_sef_urls.md#how-the-router-is-registered)).
- **CBX commands missing from `php cli/joomla.php list`:** enable **ConfigBox - Console commands**.
- **Commands refuse to run with "The server key does not work":** `cbx:key:server --reset` (§7).
- **Tables not on `utf8mb4_unicode_ci`:** `configbox:charset --status`, then `configbox:charset`.
- **`/cbx-api/` answers Joomla's "page not found":** URL rewriting (§4).

## 8. How CBX sits in Joomla: the host

CBX does not use Joomla's MVC. Everything Joomla asks of it, and everything it asks of Joomla, is in one folder:
**`administrator/components/com_configbox/src/Host/`**, namespace `Rovexo\CbxJoomla`. It is written for Joomla 4.0 to 6 and
takes Joomla's services from Joomla's own container.

| Folder | What it does |
|---|---|
| `Start.php` | Starts CBX. Every way into CBX from Joomla goes through it: the component on the website and in the administrator, the plugins, the module, the installer, the router. The first one starts CBX, the others find it started |
| `JoomlaHost.php` | Names the class for each of the [platform interfaces](../../customization/com_configbox_platform_interfaces.md) |
| `Site/`, `Page/`, `Accounts/` | Those classes: paths, addresses, languages, settings, mail and the search index; the document, messages and the response; accounts, groups, permissions and sign-in security |
| `Component/ComponentDispatcher.php` | Joomla's dispatcher for the component: request → `Kernel::handle()` → response → `Page/JoomlaDelivery.php` |
| `Plugins/`, `Routes/` | What the plugins do. The plugins themselves (`plugins/system/configbox` and so on) are only the file Joomla looks for |

`services/provider.php` and `src/Extension/ConfigboxComponent.php` are what Joomla 4 and later wants of a component. Its
menu item fields (Product, Product list, Configurator page) are in `src/Field/`.

**From your own Joomla extension** start CBX like this:

```php
$autoload = JPATH_ADMINISTRATOR . '/components/com_configbox/src/Host/autoload.php';

if (is_file($autoload)) {
    require_once $autoload;

    if (\Rovexo\CbxJoomla\Start::tryCbx()) {
        // CBX is there. false: it could not be started, and why is in CBX's error log
    }
}
```

`initKenedo('com_configbox')` keeps working.

**To change something here**, a store does not touch the folder. It extends the class of the interface in its
customization folder, as described in
[the platform interfaces, §3](../../customization/com_configbox_platform_interfaces.md#3-putting-your-own-class-in).

## 8a. The back office inside Joomla's administrator

**The header.** Every CBX screen carries Joomla's own page header with the title **CBX** and a cube
icon (`ToolbarHelper::title()` in `Component/ComponentDispatcher.php` of the Joomla host, §8;
the text is the language key `COM_CONFIGBOX`).

**The menu sits in Joomla's admin sidebar.** On a CBX screen the whole CBX menu — the product tree
included — is shown in Joomla's sidebar under **Components › CBX**, instead of in a column of its
own beside the content. The sidebar is wider on CBX screens to make room for the tree. The current
screen is highlighted and its group is open on load.

On a CBX screen the **CBX** entry is one of Atum's parent entries, built in the browser with the markup
`mod_menu` writes for a component with a submenu (`li.parent.mm-active`, `a.has-arrow`,
`ul.mm-collapse.collapse-level-2.mm-show`), before Joomla's deferred `admin-menu.js` sets up MetisMenu. So it
has Atum's arrow and folds like Banners or Contacts; the CBX menu goes into that list once MetisMenu is
done, so its own groups are not taken for submenus. The script is in `views/admin/tmpl/default.php`, which a
store can override like any view template. No `#__menu` rows are involved: the menu stays the one built
from `Store\BackOffice\Menu\MenuSections` (permissions, licence, customization). Pinned by journey J01.

| | |
|---|---|
| Switch | **System › Plugins › System - ConfigBox › ConfigBox menu in the admin sidebar** (plugin parameter `admin_sidebar_menu`) |
| Default | Yes |
| Set to No | The menu goes back into its own column beside the content, exactly as before. |
| Applies to | Admin templates with Atum's sidebar. The move happens in the browser, and only when the page has that sidebar with a link to the component; with any other admin template the menu stays in its column whatever the switch says. |

The code reads the switch in `ConfigboxViewAdmin::isMenuInHostSidebar()`; the sidebar's styles are
`assets/css/hosts/joomla-admin-atum-sidebar.css`. What the menu holds is the same on every host and
defined once, in `Store\BackOffice\Menu\CoreMenu` — to add your own entries see
[the back-office menu](../../customization/com_configbox_admin_menu.md). The look of the screens
themselves (the Atum skin, light and dark) is described in
[host stylesheets](../../technical/com_configbox_host_stylesheets.md).

## 9. File locations

| What | Where |
|---|---|
| Application code | `components/com_configbox/` (`src/`, namespace `Rovexo\CbxCore`: controllers, models, views, commands; `views/<view>/tmpl/` the templates; helpers, Kenedo) |
| Admin wrapper, ACL, the Joomla host | `administrator/components/com_configbox/` (`access.xml`, `services/`, `src/Host/` — §8) |
| Plugins and the module | `plugins/{system,user,console,finder,privacy}/configbox/`, `plugins/authentication/cbcheckout/`, `modules/mod_configboxcurrencies/` |
| Customization folder | `components/com_configbox/data/customization/` (templates, `src/` with namespace `CbxCustom\`, `updates/`, `language_overrides/`, assets). Not touched by an update. Guide: [customization](../../customization/README.md) |
| Joomla template override | `templates/<site template>/html/com_configbox/<view>/<layout>.php` — looked at before the customization folder's `templates/<view>/<layout>.php` |
| Store and customer files | `components/com_configbox/data/store/`, `.../data/customer/`; private parts (invoices, the server key) in their `private/` folders, which need a rule of their own on nginx: [protect the private folders](../../admin-guide/getting-started/protect-the-private-folders.md) |
| Encoded engine | `components/com_configbox/helpers/encoded/{13,14,15}/` |
| Logs | `configbox/` in Joomla's log folder (Global Configuration, *Path to Log Folder*; by default `administrator/logs/configbox/`). The update log is `configbox_upgrade_errors.log`; more in [logging](../../technical/com_configbox_logging.md) |

`components/com_configbox/data/` is the store's: back it up with the database, and never replace it when copying
a new version's files by hand.

## 10. Reading map — the general docs from a Joomla seat

Joomla is the reference host, so **everything applies**: nothing is hidden and no system is owned
by the host. Read in this order:

1. [Admin Guide](../../admin-guide/README.md) — the operator manual, screenshots taken from a
   Joomla store, plus the [Joomla host article](../../admin-guide/getting-started/platform/cbx-on-joomla.md).
2. `functional/` — behavior specs.
3. `technical/` — implementation reference, including
   [migrations](../../technical/com_configbox_migrations.md) and
   [CLI commands](../../technical/com_configbox_cli_commands.md).
4. `customization/` — the upgrade-safe customization layer.
5. [SEF URLs](com_configbox_sef_urls.md) — Joomla-only routing detail.

## 11. Gotchas

- **No Joomla update-server updates.** The `<updateservers>` entry is commented out; updating
  means installing the package again.
- **The package blocks child uninstall.** Remove CBX through the package, not by
  uninstalling the component or a plugin on its own.
- **A missing menu item silently degrades URLs.** Without a matching published item, links fall
  back to `/component/configbox/…` (with SEF off, `index.php?option=com_configbox&…`) instead of
  clean paths — see §4 and the SEF doc.
- **The console plugin must stay enabled** or the CLI commands vanish from `joomla.php list`.
- **Schema updates run on init.** Opening any CBX page after deploying new code applies
  outstanding migration scripts — take a database snapshot before deploying, not after. A failed
  script freezes the rest: §7a.
- **URL rewriting off breaks `/cbx-api/`.** Pages still work with SEF alone, but PunchOut, the AI
  advisor, agents and the API do not (§4).
- **A copied site needs its own server key** (`cbx:key:server --reset`) and its address registered for
  the licence.
- **CBX's language content is not in Joomla language files.** Product, question and answer
  text lives in `#__cbx_strings` and is edited in the CBX screens; the `.ini` files
  only cover the interface chrome.
