# Time zones: stored in UTC, shown in the reader's zone

> **Audience:** component developers · **Scope:** how times are written, converted and shown ·
> **Last reviewed:** 2026-12-30

**TL;DR** — Every `datetime` CBX writes is **UTC**. Write "now" with `KenedoTimeHelper::nowUtc()`;
in SQL, `NOW()` is UTC too because ConfigBox's own connection runs at `time_zone = '+00:00'`. Show a
time with `KenedoTimeHelper::getFormatted()` (the reader's zone, decided by
`ConfigboxTimeZoneHelper::getReaderZoneName()`), or with `getFormattedIn()` when the reader is not
the one making the request (an e-mail, a PDF). Machine output - the REST API, webhooks, MCP tools -
stays UTC and is never localised.

`ConfigboxTimeZoneHelper` is the old static name and forwards to the services in `src/Store/TimeZones/`
(`ReaderZone`, `CustomerZones`, `PlaceZones`, `BuiltInStateZones`, `BrowserZone`, `StoreZone`, `ZoneNames`,
`ZoneOptions`, `ZoneSelects`, `PostedZone`); `StoreDays` is new there. A store changes a rule with a class of the same name under
`CbxCustom\` ([service classes](../customization/com_configbox_service_classes.md)).

## Writing

| Do | Don't |
|---|---|
| `KenedoTimeHelper::nowUtc()` / `nowUtc('Y-m-d H:i:s', $timestamp)` | `date('Y-m-d H:i:s')` - that is PHP's default zone, which on most hosts is not UTC (Joomla does not set it; WordPress does) |
| `UTC_TIMESTAMP()` or `NOW()` on ConfigBox's connection | `NOW()` on the host's connection (`JFactory::getDbo()`, `$wpdb`) - those keep the server's zone |
| `KenedoTimeHelper::getNormalizedTime($input)` for a time a person typed in their zone | storing what a form posted as it is |
| `strtotime($stored.' UTC')` to read a stored time back as a timestamp | `strtotime($stored)` - reads it in PHP's zone |

`KenedoDatabase::connect()` sends `SET SESSION ... time_zone = '+00:00'` (the Magento class does the
same), so `NOW()`, `CURDATE()`, `DATE_SUB(NOW(), ...)` and `CURRENT_TIMESTAMP` defaults all work in
UTC, whatever the server's `@@global.time_zone`. No table uses `TIMESTAMP` columns.

Date-only columns (`valid_until`, `stat_date`, `session_day`, a material list's validity) are UTC
days.

## Days

A day is not a UTC day: in Vienna the first of January begins at 23:00 UTC of the 31st of December. Never put
`' 00:00:00'` behind a day to compare it with a stored time, and never cut a stored time to its first ten characters to
get its day. `Rovexo\CbxCore\Store\TimeZones\StoreDays` does both:

| Method | Answers |
|---|---|
| `today()`, `todayPlus($days)` | the store's day, `Y-m-d` |
| `getStart($day)`, `getEnd($day)` | the day's first moment and its last second, in UTC |
| `getStartOfNext($day)` | the first moment of the day after, for a comparison with `<` |
| `getDayOf($utc)` | the day a stored time belongs to |

Without a zone it is the **store's** day: tax periods (One-Stop Shop, EC Sales List, the distance-selling year), the day
a tax rate or an exemption applies, "once a day" of the reminder mails. For a list that a person filters by day, name the
**reader's** zone as the last argument (`KenedoTimeHelper::getOutputTimeZoneName()`): the filters of the quote lists and
the period of the assistant's conversations do. It is right on the days clocks change, which have 23 or 25 hours.

By design in UTC days: the date-only columns above, and the range of days of the sales territory map.

## Showing

`KenedoTimeHelper`:

| Method | Converts | Use |
|---|---|---|
| `getFormatted($utc, $format)` | UTC → the reader's zone | pages, admin views, anything rendered for the current request |
| `getFormattedIn($utc, $format, $zone, $withZone)` | UTC → the zone given (`''` = the reader's); `$withZone` appends `EST` / `UTC+03:00` | e-mails, PDFs, a "Now:" line |
| `getFormattedOnly($time, $format)` | nothing | formatting a UTC value as UTC |
| `getNormalizedTime($local)` | the reader's zone → UTC | input |
| `getOutputTimeZoneName()` | | the zone a page is in |
| `setOutputTimeZoneName($zone)` | | rendering for somebody else (restore it afterwards) |

The `datetime` property type converts in admin listings (values with a time; date-only values are
shown as they are).

## Whose zone

`ConfigboxTimeZoneHelper::getReaderZoneName()` is registered as Kenedo's output-zone resolver in
`helpers/init.php` (`KenedoTimeHelper::setOutputTimeZoneResolver()`). It decides:

| Reader | Order |
|---|---|
| Back office (`isAdminArea()`) | platform user's own zone (`KenedoPlatform::getUserOwnTimezoneName()`) → browser → store default |
| Storefront, a ConfigBox user in the session | `cbx_users.timezone` (old name `configbox_users`) → billing state/country map → browser → store default |
| Storefront, a signed-in platform user without a customer record | platform user's own zone → browser → store default |
| Guest | browser → store default |

- **Browser:** `assets/javascript/timezone.js` (module `configbox/timezone`, started from `main.js`)
  writes `Intl.DateTimeFormat().resolvedOptions().timeZone` into the cookie `cbx_tz` (path `/`, one
  year, `SameSite=Lax`). The server reads it and remembers it in the session
  (`browser_timezone`, context `com_configbox`). The very first request of a visit has no cookie
  yet - and neither do Joomla's own admin login and dashboard, which do not load the script - so
  the back office follows the browser from the first ConfigBox screen on.
- **Map:** `getZoneForPlace($countryId, $stateId)`: `cbx_states.timezone` (old name `configbox_states`) → the built-in
  table for US/CA/AU/BR/MX/RU (`getBuiltInStateZones()`, keyed by ISO 3166-2 code or normalised
  name; migration 3.8.97 copies it onto the states) → `cbx_countries.timezone` (old name `configbox_countries`) → the
  country's only zone (`DateTimeZone::listIdentifiers(PER_COUNTRY)`).
- **Store default:** setting `timezone_default` (Settings › *Store basics* › Time zones, group
  `timezone_start`, 46-48 - see [Settings screen](com_configbox_settings_screen.md));
  `ConfigboxTimeZoneHelper::getStoreZoneName()` answers it, empty = the website's zone
  (`KenedoPlatform::p()->getSiteTimezoneName()`), else UTC.
- **E-mails:** `getZoneForEmail($address)` / `getCustomerZoneName($id)` - the same order without
  the browser. `observers/Notifications.php` sets the recipient's zone for each mail; the approval
  mail (`Sales\Approvals\Company\ApprovalMails::tellApprovers()`) and the invitation mail format per recipient.
- **PDFs:** the quotation PDF uses the customer's zone (the partner's for the partner layout) and
  names it.

Only IANA names (`DateTimeZone::listIdentifiers()`) are accepted (`isValid()`); a stored value that
is not one is ignored.

## Storage

| Column | Holds |
|---|---|
| `cbx_users.timezone` | the customer's own choice; NULL = decided by the address |
| `cbx_countries.timezone`, `cbx_states.timezone` | the map; NULL = automatic |
| `cbx_config.timezone_default` (old name `configbox_config`) | the store default; NULL = the website's |

All `VARCHAR(64) NULL`, utf8mb4_unicode_ci (migration `3.8.97`). The forms post a field `timezone`;
`ConfigboxTimeZoneHelper::storeFromRequest($cbUserId)` saves it after a registration (on the record
the sign-in settled on), `setCustomerZone()` from the customer area's card. The propdef comes from
`ConfigboxTimeZoneHelper::getPropertyDefinition()` (a `searchable` dropdown of every zone, grouped
labels "Region / City (UTC±hh:mm)").

## The 3.8.97 conversion

Before 3.8.97 some writers stored server time: `date()` in the payments core, the chat advisor
family (conversations, turns, recommendations, evidence, outreach), the tracking stamp on orders; and
`NOW()` in SQL (reconciliation, notes, relays, recommendation updates). Migration `3.8.97` converts
those columns once from the zone they were written in to UTC:

- PHP writers from `date_default_timezone_get()`, MySQL writers from the server's session zone - and
  the columns both wrote to only when the two agree.
- The agent journal's turns (`surface = 'mcp'`) were UTC from the start and are left alone.
- Each column is converted in its own transaction and recorded in the sysvar
  `utc_conversion_3_8_97_columns`; the sysvar `utc_conversion_3_8_97` marks the whole conversion
  done and holds its report (also logged to the `upgrade` log). A re-run never shifts a column
  twice.

## Platforms

**Rule:** whenever ConfigBox needs a platform's zone it asks the platform layer. Nothing outside
`external/kenedo/platforms/` reads Joomla's configuration or user params, WordPress options, Magento's
scope configuration or PHP's ini settings for a zone - every platform answers the same calls:

| `KenedoPlatform` method | Returns |
|---|---|
| `getSiteTimezoneName()` | The website's zone, an IANA name; `'UTC'` when the platform names none or an invalid one |
| `getUserOwnTimezoneName($userId = NULL)` | The zone the platform user chose in their own account; `''` when none |
| `getUserTimezoneName($userId = NULL)` | Their own zone, else the site's |
| `getConfigOffset()` | **Deprecated** since 3.8.97 - returns `getSiteTimezoneName()`; kept for old callers |

| | `getSiteTimezoneName()` reads | `getUserOwnTimezoneName()` | PHP zone (`date()`) | Connection |
|---|---|---|---|---|
| Joomla | Global Configuration, Website Time Zone (`offset`) | user param `timezone` | the server's (`date()` was local) | `+00:00` |
| WordPress | Settings, General, Timezone: `timezone_string`; a bare "UTC+2" (`gmt_offset`) becomes `Etc/GMT-2`, a fractional offset `UTC` | user meta `cbx_timezone` - the "Time zone" field the cbx-wordpress adapter adds to the wp-admin profile (WordPress has no zone per user) | WordPress forces UTC | `+00:00` (Kenedo's own connection) |
| Magento 2 | `general/locale/timezone` of the current store (scope config) | `''` (admin users have none) | UTC | `+00:00` (its own DB class) |
| Standalone | PHP's default zone (`date.timezone`) | session `user_tz` | | `+00:00` |

`date_default_timezone_get()` outside the platforms is only right where PHP's own zone is meant - the zone
old `date()` writers wrote in (the 3.8.97 conversion) - never as "the site's zone". TZ-09 checks the rule.

## Tests

`tests/specs/frontend/time-zones.spec.ts` (TZ-01 to TZ-09), with the testautomation task
`probeTimeZones` (it reports `siteZone`, the platform layer's answer).

@see ../../helpers/timezone.php
@see ../../src/Framework/Time/Times.php
@see ../../helpers/updates/3.8.97.php
