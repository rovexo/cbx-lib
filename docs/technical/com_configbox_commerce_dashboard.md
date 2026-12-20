# The dashboard's Commerce panel

> **Audience:** developers · **Scope:** `ConfigboxCommerce2Dashboard`, `views/commerce2dashboard`,
> `configbox/commerceDashboard` · **Last reviewed:** 2026-12-13

The admin guide describes what the panel shows (`admin-guide/getting-started/check-the-dashboard.md`).
This page is about how it is built.

## Pieces

| Piece | What it does |
|---|---|
| `helpers/commerce2dashboard.php` — `ConfigboxCommerce2Dashboard` | All figures: `mayShow()`, `getPanel()`, the filtered list links (`getQuotesLink()`, `getOrdersLink()`) |
| `views/commerce2dashboard/` — `ConfigboxViewCommerce2dashboard` | The panel as an embeddable piece (`getHtml()`); no controller opens it |
| `assets/javascript/commerceDashboard.js` — `configbox/commerceDashboard::initPanel` | Range switch, the four trend figures, two SVG column charts with hover/keyboard tooltips, the table view |
| `assets/css/dashboard.css` (`.cb-c2dash*`), `assets/css/admin-theme.css` (`--cb-chart-*`) | Layout; chart colours for light, dark and OS-dark |
| `helpers/updates/3.8.121.php` | Index on `created_at` of `#__cbx_quote` and `#__cbx_order` |

**Where it shows.** `ConfigboxViewAdmindashboard` renders it under the pulse band when
`mayShow()` and drops the classic *Recent orders* card then; `ConfigboxViewManagerhome` renders it
for a restricted regional sales manager (the dashboard sends them home -
`ConfigboxCommerce2ManagerScope::HOME_INSTEAD`). Both views add `getInitCall()` to their
`getJsInitCallsEach()`. With Commerce off (`mode` = `off`) the dashboard is as before.

**Who sees it.** `mayShow()` = Commerce on and `ConfigboxBackOfficePermissions::mayOpenController()`
for `quotes` and `salesorders`. Today every back-office login passes; when the proposed `sales.view`
capability maps those controllers, the panel follows without a change here. Every query carries
`ConfigboxCommerce2ManagerScope::getPartnerCondition()`, so a restricted manager's figures are their
partners' only; the store-approval queue (`ConfigboxAgentAccess`) is closed to them, and the own /
partner split is not offered (everything they see is partner sales).

## Figures

- **Status tiles** - `GROUP BY status` on quotes, `GROUP BY status, paid` on orders, all time, as the
  lists count them (stored `status`; a sent quote past `valid_until` stays *sent* until somebody
  tries to accept it - the Sent tile says how many are overdue). *Waiting for your approval* is
  `ConfigboxAgentAccess::getPendingStoreApprovals()` (agent orders, still quotes) and links to
  `salesorders&show=agentorders`.
- **Links** - `getQuotesLink()` goes through `ConfigboxQuotePricing::getListLink()`, which replaces every
  filter of the quotes list by the ones given. `getOrdersLink()` sets every filter of the orders list's
  model: the counted one to its value, every other to `all`. Kenedo lists remember filters per session; without the reset a sales partner
  chosen yesterday would make the list disagree with the tile.
- **Money** - one figure per document: `total_net` when the store's default customer group
  (`ConfigboxCommerce2Company::getStoreDefaultGroupId()`) is in B2B mode, else `total_gross`. Only
  base-currency documents are summed.
- **Trend** - per store day for 24 months back (the previous period of the 12-month range), then added
  up into the three ranges in PHP: 30 days by day, 12 ISO weeks, 12 calendar months, each with the
  period of the same length before. Orders: count, value, partner count and value, cancelled left
  out. Quotes: count, partner count, *became orders* (`converted_order_id` set or status
  `converted`) - by the day the quote was created, whenever it converted, so the latest days'
  conversion still grows.
- **Latest** - the newest six of quotes and orders together (`UNION ALL` of two `LIMIT 6`).

All three ranges travel with the page (`data-trends`), so the switch needs no request and no task -
which also keeps the panel inside the manager scope's screen allow-list.

## Time zones

`created_at` is stored in the normalized zone (`KenedoTimeHelper::$normalizedTimeZoneName`, UTC).
Days are the **store's**: `ConfigboxCommerce2Dashboard::getStoreZoneName()` asks
`ConfigboxTimeZoneHelper::getStoreZoneName()` (Settings › Time zones, else the website's zone - see
[Time zones](com_configbox_time_zones.md)) and falls back to UTC when that is no valid zone. The
panel names the zone it used.

`getLocalDayExpression()` turns a stored time into its store date without MySQL's time zone tables:
between two clock changes the store zone is a fixed number of seconds off the storage zone, so the
date is `DATE(DATE_ADD(created_at, INTERVAL <offset> SECOND))`; a `CASE` picks the stretch
(`DateTimeZone::getTransitions()` over the range, both zones). Checked against
`CONVERT_TZ` for Europe/Vienna (DST), Pacific/Auckland, America/Los_Angeles and Asia/Kolkata (half-hour
offset): every day of the 30-day range and every month of the 12-month range agreed. (That check
ran from a development console command; the E2E spec checks the trend in the zone the site has.)

A first version handed SQL one boundary per day inside `INTERVAL()` (731 arguments): correct, but
MySQL spent ~30 ms per query just parsing it (EXPLAIN alone took as long). The CASE has a handful of
branches.

## Performance

Measured on a worktree slot with the demo data (~470 orders, ~700 quotes), PHP 8.4, MySQL 8.4, on a
busy development machine:

| Part | Time |
|---|---|
| Status tiles (quotes + orders) | 2 - 5 ms |
| Trend, all three ranges (two queries) | 8 - 18 ms (one outlier of 38 ms under load) |
| Latest six | 1 - 2 ms |
| Whole panel, as the page reports it (`data-build-ms`) | 11 - 25 ms |

No cache: the figures are cheap, and a cache would show a stale dashboard right after an order.
With `idx_*_created_at` the trend reads only the last 24 months; the status tiles use `idx_*_status`.

## Charts

Built per the dataviz method: form = KPI row (stat tiles with delta) plus two stacked column charts
(one measure each - no dual axis); a legend for two series, tooltips on hover and on keyboard focus
(arrow keys), the table view as the accessible twin. Colours:

| Token | Light | Dark | Use |
|---|---|---|---|
| `--cb-chart-1` | `#257de0` | `#338ced` | Own sales |
| `--cb-chart-2` | `#f47230` | `#e76624` | Through sales partners |
| `--cb-chart-3` | `#00b894` | `#00a888` | Quotes that became orders |
| `--cb-chart-muted` | `#c4c9ce` | `#5c636a` | The rest of the quotes (de-emphasis grey) |

The categorical three pass the validator in both modes (light on `#ffffff`: CVD dE 12.6, normal-vision
28.1; dark on `#212529`: 12.8 / 27.4, all >= 3:1); slots 2 and 3 are under 3:1 on white, which is why
the legend, tooltip and table carry every value. The muted grey is a deliberate non-categorical
grey (it fails the chroma floor by design) and separates from slot 3 by dE 10.5 / 15.7 (CVD).

## Tests

`tests/specs/backend/dashboard-commerce-panel.spec.ts` (C2-DASH-01..06).
