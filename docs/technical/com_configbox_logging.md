# Logging: KLog's files and the PHP error handler

> **Audience:** component developers, support · **Scope:** where ConfigBox writes what, and what it
> does with PHP errors that are not its own · **Last reviewed:** 2026-12-26

**TL;DR** — `KLog::log($message, $channel)` appends a line to one file per channel in
`<log path>/configbox/`. While ConfigBox is loaded, `KLog::handleError()` is PHP's error handler:
errors raised in **ConfigBox's own files** are logged to ConfigBox's files and kept there; errors
from **anywhere else** (the host CMS, other plugins) are noted and then **handed back**, so the
site's own error log and display settings work as they would without ConfigBox.

## 1. Where the files are

`KenedoPlatform::p()->getLogPath()` plus `/configbox`:

| Platform | Directory |
|---|---|
| Joomla | the site's log path (Global Configuration → Server; usually `administrator/logs`) + `/configbox` |
| WordPress | `wp-content/uploads/cb-logs/configbox` |
| Magento 2 | `var/log/configbox` |
| Standalone | `<root>/logs/configbox` |

## 2. The channels

| Channel (second argument) | File | What goes there |
|---|---|---|
| `debug` | `configbox_debug.log` | Diagnostics; harmless notes such as a skipped settings read during an update |
| `warning` | `configbox_warnings.log` | Something degraded but the request carried on |
| `error`, `exception` | `configbox_errors.log` | Faults, with a backtrace |
| `db_error` | `configbox_db_errors.log` | A failed query, with caller and backtrace (see §4) |
| `php_error` | `configbox_php_messages.log` | PHP notices/warnings raised in ConfigBox files |
| `php_platform_errors` | `configbox_php_platform_errors.log` | PHP notices/warnings raised outside ConfigBox (a copy - see §3) |
| `deprecated` | `configbox_deprecated.log` | Deprecations raised in ConfigBox's own code (not vendored libraries), and what a store still writes the old way (§5) |
| `upgrade` | `configbox_upgrade_errors.log` | What the updates did: every script's start and end |
| `upgrade_errors` | `configbox_upgrade_errors.log` | What went wrong in an update: a failure's details, what a person has to look at. In the same file, so that it stands where it happened |
| `payment`, `payment_tracking`, `permissions`, `authorization`, `external_apis`, `inconsistencies`, `cleanup`, `calculation_code_error` | `configbox_<channel>.log` | Their subsystem |
| anything else | `<channel>.log` | A custom channel |

## 2.1 A host with a log of its own

A host may bring a class for `HostLog`: it gets each line and says whether the file is written as well. See
[Platform interfaces](../customization/com_configbox_platform_interfaces.md#events-log-and-cache-of-the-host). Joomla, WordPress and
Magento have none, and the files are written as described here.

## 2a. Rotation and retention (since 2026-12-21)

Log lines can hold e-mail and IP addresses, so the files do not grow and stay for ever:

- **By size.** Before a line is written, `KLog::rotateIfTooBig()` checks the channel's file (once per file and
  request). At **Settings → Data protection → Start a new log file at (MB)** (`log_max_size_mb`, default 20; 0 =
  never) the file is renamed to `<name>.<YYYY-mm-dd-HHii>.log` (UTC; `-1`, `-2` … when that name is taken) and
  the line starts a new file.
- **By age.** The daily clean-up (`ConfigboxModelCleanup::pruneLogFiles()` → `KLog::removeRotatedFiles()`)
  deletes **put-aside** files older than **Keep log files for (days)** (`log_retention_days`, default 90; 0 =
  keep). The file being written is never deleted, however old; files that do not match the put-aside pattern
  (your own, a hand-made copy) are left alone.
- **Where the limits come from.** Kenedo does not read CBX settings: the component hands KLog a provider at init
  (`KLog::setLimitProvider()` in `helpers/init.php`). It is asked once per request; a line logged while it is
  being asked (the settings' own query failing, say), or any failure in it, gets the defaults
  (`KLog::DEFAULT_MAX_SIZE_MB`, `KLog::DEFAULT_RETENTION_DAYS`). `KLog::getLimits()` returns what applies.

An unknown controller or view in a request is written to `configbox_warnings.log` with its name only, without
the visitor's IP address, country or the request itself.

## 2b. The visitor's address (trusted proxies)

`ConfigboxLocationHelper::getClientIpV4Address()` (IPv4 or IPv6 despite the name; the session row, geolocation
and some payment connectors read it; the service behind it is `Rovexo\CbxCore\Framework\Http\ClientAddress`, the
proxies are `Framework\Http\TrustedProxies`) takes **`REMOTE_ADDR`** - never `Client-IP`, `X-Forwarded-IP` or
`X-Forwarded-For` on their own, which any caller can send. Same rule as
`ConfigboxRateLimitHelper::getClientAddress()`.

Behind a load balancer or CDN, list its addresses or CIDR ranges in **Settings → Data protection → Trusted
proxies** (`trusted_proxies`; commas, spaces or line breaks). When `REMOTE_ADDR` is one of them,
`X-Forwarded-For` is read **from the right** and the first entry that is not a trusted proxy is the visitor;
anything left of it is not believed, a non-address ends the walk. Helpers: `getClientAddress($server = null,
$trustedProxies = null)`, `isTrustedProxy($address, $proxies)`, `parseProxyList($text)`,
`getTrustedProxies()`. On Magento behind Varnish (Magento's recommended page cache) or a load balancer, `REMOTE_ADDR` is the
proxy's address: list it, or every visitor looks like the proxy. The rate limiter keeps `REMOTE_ADDR` only (configure the proxy to pass the real address
as `REMOTE_ADDR` - nginx `real_ip`, Apache `mod_remoteip` - if you need it there).

## 3. The PHP error handler

`external/kenedo/helpers/init.php` installs `KLog::handleError()` through the platform's
`setErrorHandler()` (Joomla, WordPress and standalone call `set_error_handler()`; Magento 2's
implementation is empty, Magento keeps its own handler). The handler it replaces - what
`set_error_handler()` returned - is kept with `KLog::setPreviousErrorHandler()`.

**From a ConfigBox file** (anything under the component directory, the encoded engine included):

- E_STRICT and the old `create_function()` deprecation: dropped.
- Deprecations: `configbox_deprecated.log`, except those from vendored libraries under `external/`
  (everything there but `kenedo/` - dompdf, PHPExcel, the composer tree), which are dropped.
- Everything else: `configbox_php_messages.log`, with a backtrace in debug mode or for E_ERROR.
- Logged **regardless of `error_reporting()`** - clients rarely can give access to the server's
  log, or run with error reporting off - and then treated as handled. Not handed on, so ConfigBox's
  own notices never start printing into pages or JSON responses on a site with `display_errors` on.

**From anywhere else:**

- Non-deprecations get a copy in `configbox_php_platform_errors.log` (useful when a support case
  only has ConfigBox's logs). Platform deprecations are not copied - a single Joomla back-office
  sweep raised over 11,000 of them, none ConfigBox's to fix.
- Then the error is **handed back**: to the handler KLog replaced if there was one (Joomla's
  deprecation logger, a debugging plugin), otherwise to PHP's standard handling (the handler
  returns `false`). PHP then does what the site is configured to do: `error_reporting`, `@`,
  `log_errors` / `error_log` (WordPress' `WP_DEBUG_LOG` debug.log is this), `display_errors`.
  Nothing is shown that would not be shown without ConfigBox; a production site with
  `display_errors` off stays silent.

Until 2026-12 the handler kept every error to itself, so once ConfigBox booted the host's own
error log stayed empty - even for other plugins' notices, which ended up only in ConfigBox's file.
Nothing in the history said that was intended (the 2022 change that stopped writing platform
errors at all was about the file's size, and the file came back since).

One caveat of handing on: PHP calls a handler only for the error types it registered for, but
`set_error_handler()` does not report that mask, so the previous handler may receive a type it did
not ask for. Joomla's and the common debugging handlers accept any type. And a host whose handler
turns errors into exceptions (Laravel does, Symfony can) now gets other code's notices as exceptions
while ConfigBox is loaded - which is what that host does without ConfigBox. On a WordPress site with
`WP_DEBUG` on (`WP_DEBUG_DISPLAY` defaults to on with it), other plugins' notices now print where
WordPress prints them - into a ConfigBox JSON response too, the same as into any other response.

## 4. Repeating warnings and expected failures

A warning written on every request is noise that buries the lines that matter. Two places keep
theirs to what is new:

- **The legacy add-on list** (encoded engine, `ConfigboxAddonHelper::loadActivatedAddons()`): when the
  licence manager gives no list (no licence key, an unknown key, no connection), the warning is
  written at most once a day for the same key and manager (`addons_check_warned`: the time and a
  hash of both). It still asks on every request - without a list the engine add-ons are off, so a
  key entered must work on the next request. Another key is a new state and is reported at once; a
  good answer clears the mark. See [Licensing](com_configbox_licensing.md).
- **Settings during an update script** (`CbSettings::loadExternalSettings()`): the settings record
  joins side tables that later update scripts create. While a script runs
  (`ConfigboxUpdateHelper::getScriptInProgress()`), the tables are checked first and the read skipped
  if one is missing, so a fresh install no longer logs a failed query for it. Outside updates a
  missing table is a real fault and is still logged.

How a failed query reaches the log differs by connection: KenedoDatabase writes `db_error` when the
query returns false (as on WordPress); where mysqli is in exception mode (as on Joomla - PHP 8.1+'s
default), a plain `setQuery()`/`query()` failure is thrown as a `mysqli_sql_exception` before that
and shows up wherever the caller catches it. Prepared queries log `db_error` on every platform.

## 5. Old-style use: what a store still writes the old way (since 2026-12-26)

A store's customization may go on with the table names from before the rename and with the class names
and class files from before the namespaces: all of it keeps working. `Rovexo\CbxCore\Framework\Compat\OldStyleUse`
writes one line per place to `configbox_deprecated.log`, so that a store can find what it has left to
turn. The lines begin `Old style:` (`grep 'Old style:' configbox_deprecated.log`). The store's side of it:
[Find what is still old-style: the log](../customization/cbx_upgrade_to_services.md#old-style-log).

| Kind | When it is noted | Who tells the service |
|---|---|---|
| `table name` | A statement in which an old table name was translated to the new one, on a database that has the new names | `KenedoDatabase::nameTablesAsTheDatabaseDoes()`, for a statement that came back changed |
| `class name` | A file of the customization folder is the first in the process to ask for a class by its old name (an alias of `compat/map.php`) | `Framework\Autoloader::load()`, through the listener that `external/kenedo/helpers/init.php` sets with `Autoloader::tellOldNames()` |
| `class file` | `controllers/<short name>.php`, `models/<short name>.php` or `views/<short name>/view.html.php` is loaded from the customization folder | `KenedoModel::getModel()`, `KenedoView::getView()`, `KenedoController::getController()` and `controllerExists()`, `KenedoAutoload::loadClass()` |
| `model name` | A model is asked for with the prefix Admin (`ConfigboxModelAdminquestions`), by whatever code except the update scripts and the engine | `KenedoModel::getModel()` |
| `file name` | `model_property_customization/admin<name>.php`, or the name of a model that was renamed or merged, is read | `KenedoModel::getCustomPropertyDefinitions()` |

One line of each kind, as KLog writes it (time, channel, the line's id, who logged, the text). A class file
at the old place of a class of the component (`controllers/cart.php`) is told the class to write instead
(`Now: the class CbxCustom\Sales\Controllers\CartController in src/ of the customization folder, which
extends Rovexo\CbxCore\Sales\Controllers\CartController`, section `r-mvc-override`):

```
2026-12-26 14:03:11	deprecated	k3v9x0a2bq	Rovexo\CbxCore\Framework\Compat\OldStyleUse->writeLine (Line 350)	Old style: table name #__configbox_products in a statement, at /var/www/html/components/com_configbox/data/customization/observers/prices.php, line 15. Now: #__cbx_products. It keeps working. Guide: docs/customization/cbx_upgrade_to_services.md#r-sql
2026-12-26 14:03:11	deprecated	p0c4m7t1zs	Rovexo\CbxCore\Framework\Compat\OldStyleUse->writeLine (Line 350)	Old style: class name ConfigboxModelProduct, at /var/www/html/components/com_configbox/data/customization/observers/prices.php, line 10. Now: Rovexo\CbxCore\Catalog\Models\ProductModel. It keeps working. Guide: docs/customization/cbx_upgrade_to_services.md#look-up-an-old-name
2026-12-26 14:03:11	deprecated	h8d2w5r6ny	Rovexo\CbxCore\Framework\Compat\OldStyleUse->writeLine (Line 350)	Old style: controller class ConfigboxControllerStock from a class file of the old kind, at /var/www/html/components/com_configbox/data/customization/controllers/stock.php, line 6. Now: a class under CbxCustom\ in src/<Area>/Controllers/ of the customization folder. It keeps working. Guide: docs/customization/cbx_upgrade_to_services.md#r-mvc-new
```

**Where a statement comes from** is read from the call (`debug_backtrace()` without arguments, 10 steps, 40
when those do not settle it). The file that sent the statement decides: a file of the customization folder
or of the host (a plugin, a site template, a script) is the place. A file of the component sends an old name
only when it was handed one (a table name as an argument): then the nearest file of the customization folder
further out in the call is the place, and the component's file when there is none.

**What is not noted:**

- Statements while update scripts run (`UpdateProgress::getScript()` names one): the scripts were written
  with the old names and keep them. The database class asks, not the service: the service is made from the
  host's paths and the kernel alone, so a class file can be noted in a process that has no database.
- The code that keeps old names on purpose, as `build/table-names-sweep-rules.php` lists it: the encoded
  engine (known by its classes, wherever its files are), `helpers/updates/`, the code that renames the tables
  (`OldStyleUse::KEPT_ON_PURPOSE`, `ENGINE_CLASSES`). A unit test holds the two lists together.
- A database that still has the old names (before update `3.8.800`): nothing is old style there yet.
- A class name whose class is loaded already. The name is an alias then, PHP answers it without asking the
  autoloader, and nothing can see the use. So the log has a class name only where a store's file was the
  first of the request to ask, in its own code (`new ConfigboxModelProduct()`, `extends ConfigboxViewQuestion`,
  `class_exists('…')`): the framework's names (`KenedoModel`, `KText`) are loaded before a store's code runs
  and almost never show.
- A class name handed to a factory (`KenedoModel::getModel('ConfigboxModelProduct')`): the component asks
  for the class there, and the component's own code hands such names in many places.
- The old static classes (`ConfigboxTaxTreatment::normalizeVatId()`): they are classes of their own, not
  aliases. The customization check lists every use of them (`name.old`, a note).

**Once a day per place.** A place is the kind, what was used, the file and the line. What was written today
is kept in `cbx_old_style_use_seen.txt` beside the log files: the day (UTC) and under it one 16-character hash per
place. On another day the file starts anew. Delete it to have every place written again today. Two requests
that see a new place in the same moment can both write it. It is a file and not a cache entry, because a
statement is noted while it is on its way and the cache asks the database for its keys, and because the
cache is emptied by every save in the back office.

**Nothing is written in the middle of a statement.** A use is kept for the request, and the lines are
written at its end (`Kernel::atEndOfRequest()`, the piece `old-style use log`). KLog may read a setting
before its first line, and a statement inside another one is what the database class from before the
interfaces cannot take. `Cbx::get(OldStyleUse::class)->getSeen()` gives what the request saw so far, written
or not: kind, what, what to write now, file, line, the guide's section, and whether a line was written.

**Never in the way.** A failure to read the call, to remember or to write is swallowed, and so is a service
that cannot be made (a store's class in its place that fails): each place that tells it catches. When the file of
the day cannot be written, no line is written either: a line with every request would be worse than none.
On a host that names no log folder nothing is queued.

**What it costs**, measured on the unit level (10,000 translations, PHP 8.5 without opcache):

| Statement | Before | With the log |
|---|---|---|
| Names no table of the component | 0.34 µs | 0.35 µs |
| New names only | 0.39 µs | 0.40 µs |
| An old name | 0.87 µs | 3.1 µs |

A statement without an old name gets one comparison of what came back with what went in: 0.01 to 0.02 µs,
measured in one process against the method as it was. A statement with an old name pays for the look at
the call and a second reading of the statement, each time it is sent (2.3 µs). A class asked by its old name for the first time costs 0.45 µs more
(a look at four steps of the call), once per name and process; a loaded class file costs 0.13 µs.

**A store replaces the service** with `CbxCustom\Framework\Compat\OldStyleUse`: other folders that count
as the store's (`getStoreFolders()`), another text (`getLine()`), another place for the lines
(`writeLine()`), other code that is left out (the constants `KEPT_ON_PURPOSE` and `ENGINE_CLASSES`).
