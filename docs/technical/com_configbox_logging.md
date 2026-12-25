# Logging: KLog's files and the PHP error handler

> **Audience:** component developers, support · **Scope:** where ConfigBox writes what, and what it
> does with PHP errors that are not its own · **Last reviewed:** 2026-12-21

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
| `deprecated` | `configbox_deprecated.log` | Deprecations raised in ConfigBox's own code (not vendored libraries) |
| `upgrade_errors` | `configbox_upgrade_errors.log` | Every update script's start and end, and a failure's details |
| `payment`, `payment_tracking`, `permissions`, `authorization`, `external_apis`, `inconsistencies`, `cleanup`, `calculation_code_error` | `configbox_<channel>.log` | Their subsystem |
| anything else | `<channel>.log` | A custom channel |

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

What is not logged any more: an unknown controller or view in a request used to write the visitor's IP
address, country and the whole request (`$_REQUEST`) to `configbox_warnings.log`; it now writes the name only.

## 2b. The visitor's address (trusted proxies)

`ConfigboxLocationHelper::getClientIpV4Address()` (IPv4 or IPv6 despite the name; the session row, geolocation
and some payment connectors read it) takes **`REMOTE_ADDR`** - never `Client-IP`, `X-Forwarded-IP` or
`X-Forwarded-For` on their own, which any caller can send. It used to take them first. Same rule as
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
