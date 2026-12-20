# Licensing — the entitlement, the add-ons and their gates

> **Audience:** developers working on CBX and integrators · **Scope:** `ConfigboxLicense` and
> everything that asks it · **Last reviewed:** 2026-12-14
>
> The product decisions are in `docs/internal/specs/com_configbox_licensing_addons_spec.md` (decided
> 2026-12-14). This page says how the component implements them.

**TL;DR** — The licence server answers a POST with an **Ed25519-signed entitlement (compact JWS)**.
The component stores it verbatim, verifies it on every request (once, memoised) and answers
`ConfigboxLicense::has('portal'|'ai'|'bom')`. Everything that belongs to an add-on asks that - through
the feature switch it already had wherever one exists. The check runs **once per UTC day, after the
response** of the first request of the day, or from cron; a failed check keeps the stored entitlement
(valid three days). The storefront is never locked by licensing, and data is never deleted when an
add-on ends.

## 1. The pieces

| File | Class | What |
|---|---|---|
| `helpers/license.php` | `ConfigboxLicense` | `has()`, `getAddon()`, `getState()`, `getDomainRole()`, the daily check, Check now, the nudge, notices, links, the controller map and the menu filter, the development entitlement |
| `helpers/licenseverifier.php` | `ConfigboxLicenseVerifier` | layer 1: the JWS - header, signature, `aud`, `domain.host`, `nonce`, `nbf`, `iat`; the test key rules |
| `helpers/licencekeys.php` | `ConfigboxLicenceKeys` | the public keys the licence server signs with (`kid` => base64url): production `2026-12`. Kept in step with the engine's `ENTITLEMENT_KEYS` |
| `helpers/licenseexport.php` | `ConfigboxLicenseExport` | the 90-day ZIP of an add-on's data (no secrets) |
| `views/adminlicense/` | | the Licence and add-ons screen (`default`), the card in place of an unlicensed screen (`card`), the notices partial (`notices`) |
| `controllers/adminlicense.php` | | `storeLicenseKey` (checks a new key at once), `checkNow`, `backfillMaterials`, `exportAddonData` |
| `build/licence-mock/` | | the development licence server - never part of a release (the packager deletes `build/`) |

Signature verification uses `ConfigboxAgentSignature::verifyEd25519()`: the sodium extension, else
the `sodium_compat` library the host ships (Joomla `libraries/vendor/paragonie/sodium_compat`,
WordPress `wp-includes/sodium_compat`). Magento 2.4 requires `ext-sodium` itself.

## 2. Has, state, enforcement

`has($addon)` is true when the add-on is listed in the verified entitlement, today is between its
`start` and `end`, the token is not past its `exp`, there is no `denial`, and the licence is `active`
or `expired` within `graceEnd`.

**The grace for a token that cannot be used right now** (`getGraceEnd()`, decided 2026-12-16). A
partner opened a quote PDF in the very second the stored token turned unusable; for that request the
`portal` add-on counted as missing, every partner page switched off and the partner read "This store
does not work with sales partners". So `has()` asks the strict answer first and, only when that is
no, the grace:

| The stored token | What stays on | Until |
|---|---|---|
| verifies (this installation's), past its `exp` | what the token grants, read with every rule but `exp` (a denial, a suspended or ended licence, an ended add-on still apply) | `exp` + 24 h |
| refused `BAD_AUD` / `BAD_HOST` (written for another address or key of this store - a request under another host name rebound it, the check after the response replaces it) or `NOT_YET_VALID` | the add-ons THIS identity (key + address) had by its last strictly verified token - system var `licence_addons_verified`, one record per identity, the newest four | that token's `exp` (at most 3 days after issue) + 24 h |
| refused for anything else (bad signature, unknown key - e.g. the test key with the development mode off -, malformed), or none stored | nothing | - |

The records are written from the strict answer only (never from a graced one, so the grace cannot
renew itself), once per token, when it verifies and is not past `exp`. A copied database on a new
address has no record of its own identity and gets nothing; a record of a test-key token counts only
in development mode. A token that verifies and is current always decides alone. `configbox:licence:status`
prints `Grace until` while a grace runs; the back office's "could not check" notice uses its
non-paused wording meanwhile. The encoded `ConfigboxAddonHelper::hasProductAddon()` still answers
strictly - the grace is a plaintext step in `has()`, like every call site (D1).

**Enforced (since job LE, 2026-12-15).** `DEFAULT_SERVER_URL` is the production licence server,
`https://licenses.cbx-configurator.com/v5` (the request goes to `…/v5/v1/entitlement`), and its signing
key - kid `2026-12` - is in `ConfigboxLicenceKeys::KEYS` and in the encoded engine's
`ConfigboxAddonHelper::ENTITLEMENT_KEYS` (both CB4 sets, engine 3.8.29). A system var
`licence_server_url` overrides the default (`self` = the development mock, development hosts only).
`isEnforced()` is therefore true on every installation except one whose `licence_server_url` is `self`
on a host that is not a development host and that never stored a token - the "ship dark" mode of the
spec's §11 is gone.

What enforcement touches and what it never touches: it gates the three add-ons (portal, ai, bom) and,
for an expired licence past its grace or a suspended one, catalog changes (D6). It never touches the
storefront and never the engine's own add-ons: with v1 enforced, `ConfigboxAddonHelper::getAddons()`
answers all five engine add-ons (rules, calculations, visualisation, copying,
ga_enhanced_ecommerce; `shapediver` went with ShapeDiver in engine 3.8.30) with or without a token, and `ConfigboxRulesHelper::checkLicense()` returns at
once - the legacy `getAddons.php` / `license_data` check no longer runs.

| Case | What the server answers | State | Add-ons | Catalog |
|---|---|---|---|---|
| No licence key | 400 `BAD_REQUEST` (an empty proof), unsigned | `unchecked` ("not checked yet"; Check now says "could not be reached"); retried hourly | off | editable |
| Development host (`localhost`, `*.ddev.site`, `*.test`, …) with a CBX 4 key the server knows | signed, role `development`, no domain listing needed (D10) | as the licence | as the licence | as the licence |
| Development host, development mode (`dev-install`, `licence_server_url = self`) | the local mock; production is never asked | as the mock says | as the mock says | as the mock says |
| A key the server does not know | 404 `KEY_UNKNOWN`, unsigned | `key_unknown`; a token stored before keeps applying until its `exp` | off (without a stored token) | editable |
| A CBX 2/3 key the server knows | signed `KEY_NOT_FOR_CB4` (the generation gate - before the domain role, so on development hosts too) | `key_not_for_cb4` - "This licence key is for CBX 2/3. CBX 4 needs a CBX 4 licence." with a link | off | **editable** |
| A cancelled licence or a revoked key | signed `KEY_CANCELLED` | `expired` | off | locked (D6) |
| A denial this version does not know | signed, any other `denial` | `denied` - "refused by the licence server (CODE)", never `active` | off | editable |
| Server unreachable, a token stored | nothing (timeout 10 s, connect 5 s, after the response) | unchanged; `check_failing` after a day without success; retried hourly | on until the token's `exp` (3 days after issue) + the 24-hour grace, then paused | unchanged |
| Server unreachable, never checked | nothing | `unchecked` | off from the first request | editable |

`getState()`: `not_live` · `unchecked` · `active` · `expiring` (term ends within 30 days, not
renewing) · `expired_grace` · `expired` · `suspended` · `check_failing` (no success for over a day,
or past `exp`) · `domain_not_licensed` · `key_unknown` · `key_not_for_cb4` · `denied` (a denial this
version does not know).

The denials a token can carry: `KEY_SUSPENDED` (→ `suspended`), `KEY_CANCELLED` (→ `expired`),
`KEY_NOT_FOR_CB4` (→ `key_not_for_cb4`, catalog NOT locked: the store had no CBX 4 licence to lose),
`DOMAIN_NOT_LICENSED` (→ `domain_not_licensed`).

## 3. The check

| Trigger | How |
|---|---|
| daily | `observers/System.php` calls `scheduleDailyCheck()` on every web request. When `isDue()` (another UTC day than `licence_checked_on`, an hour after a failure, a nudge's hint, another identity), it registers a shutdown function that registers the real one last, which calls `fastcgi_finish_request()` and then `refresh('daily')`. Without PHP-FPM only back-office requests do it. |
| cron | `configbox:licence:refresh` (scheduled job `licence_refresh`, needed only without PHP-FPM) |
| Check now | `adminlicense.checkNow` - once a minute |
| new key | `adminlicense.storeLicenseKey` - at once (decision D13) |
| nudge | `POST /cbx-api/v1/licence/nudge` - a signed JWS (`typ cbx-nudge+jwt`) for this identity, at most 10 minutes old; answers 202 and pulls after the response (once a minute). Never gated. |

`refresh()` POSTs `{schema, install: {proof, identity, siteUrl, platform, …}, trigger, lastIat, nonce}`
to `<server>/v1/entitlement` with verified TLS (10 s, connect 5 s, no redirects, HTTPS only). The
proof is `sha256('cbx-licence-proof|v1|' . key)`; the identity `cbx-` + 40 hex of
`sha256(proof . '|' . siteUrl)` - the vendor relay's construction with its own prefix. The key never
leaves the install. The answer's token must verify with this request's `nonce`; then it is stored.
A failure records `licence_last_error` and logs a warning - nothing else changes.

**Not ready** (`ConfigboxLicense::getNotReady()`): a site with no address (a console without HTTP_HOST,
`--live-site`, a recorded `licence_site_url` or a shop website - the Joomla console's `joomla.invalid`
placeholder counts as none) or without a licence key (except on the development mock, which needs none) has
nothing the server could answer. `refresh()` / `checkNow()` then return `NOT_READY` with what is missing,
without a request: no `licence_last_attempt`, no error, no lock, `isDue()` false. The CLI exits 0 with a
warning, the `licence_refresh` job records `done`, Check now answers 409, `licence:status` prints
`Next check : NOT_READY - …`.

**The site URL identifies the installation** (`ConfigboxLicense::getSiteUrl()`), and where it comes from
depends on who asks:

- **A web request** uses the platform's base URL - the address it was made to - and records it in the system
  var `licence_site_url`. Magento names the default store view's address (`getInstallationUrl()`), so a shop
  with a domain per store view has one identity, not several. A copied database on another web host is
  therefore another identity: its first web request records the new address, the stored token no longer
  verifies there, and the site needs (and pulls) an entitlement of its own.
- **The console and cron** use the recorded `licence_site_url` and nothing the command line says. Joomla's
  `--live-site` (and `live_site` in configuration.php), `HTTP_HOST` and WP-CLI's `--url` only decide which
  URLs a command PRINTS - `configbox:api:export --live-site=https://store.example.com` on staging exports the
  live store's URLs and still runs as the staging installation. Only before any web request recorded an
  address does the console fall back to what it is told (`getClaimedSiteUrl()`: the platform's URL, else
  `HTTP_HOST`, else the store website).
- **No console call rebinds the token to another host**: the immediate re-check a development site makes
  when its stored token belongs to another identity (`getEntitlement()`, `key_changed`) runs in web requests
  only, and `configbox:licence:refresh` checks for the recorded address. The one command that binds the
  licence to the host it is given is `configbox:licence:dev-install` (development hosts only; it records
  that host first - a slot copied from another site starts with that site's address).

Decision (2026-12-15, round 4 job AY): before, the console identified the installation by whatever URL the
call was given, so an add-on command with `--live-site` saw a token for another `aud`/`host` and was refused
(`addon_required: ai`), and on a development site it refreshed the licence for that host and overwrote the
good token. The trade-off of the fix: on a copied database the console keeps using the ORIGINAL's recorded
address (and its add-ons) until the copy's first web request records its own - web requests are what decide
an installation's address. The encoded check (`ConfigboxAddonHelper`) asks `getIdentity()`/`getSiteHost()`
for `aud`/`host`, and its development test-key gate reads the same recorded address on the console (engine
3.8.29).

### System vars

`licence_entitlement`, `licence_entitlement_iat`, `licence_checked_on`, `licence_last_attempt`,
`licence_last_success`, `licence_last_error`, `licence_first_failure`, `licence_refresh_hint`,
`licence_refresh_lock`, `licence_server_url`, `licence_dev_mode`, `licence_site_url`,
`licence_addons_seen`, `licence_addons_ended` (add-on => {at, source}, for the export window and the
preview-ended notice), `licence_bom_backfill` (when `bom` ended, while the backfill is on offer).
`configbox:licence:status` prints them as a person reads them.

## 4. The gates

| Surface | Gate | Where |
|---|---|---|
| Sales partners | `Commerce2Partner::isEnabled()` = `has('portal')` and the switch; `isSwitchedOn()` is the switch alone (deal stages, base) | `helpers/commerce2partner.php` |
| Territories | `Commerce2Territory::isEnabled()` | `helpers/commerce2territory.php` |
| Regional managers | every task refused with the licence notice; the manager stays restricted | `ConfigboxCommerce2ManagerScope::assertMayRunTask()` |
| Customers' agents, customer keys, ACP/UCP | `ConfigboxStorefrontMcpHelper::isEnabled()` | `helpers/storefrontmcp.php` |
| Customer webhooks | `ConfigboxCustomerWebhooks::isEnabled()` | `helpers/customerwebhooks.php` |
| PunchOut | `ConfigboxPunchoutHelper::isAvailable()`; OCI and cXML answer 403 (cXML status), a refused purchase order tells the store by e-mail once a day | `helpers/punchout.php`, `controllers/punchout.php` |
| Chat advisor, product finder | `ConfigboxChatAdvisorHelper::isConfigured()`; the analysis sweep only prunes | `helpers/chatadvisor.php` |
| AI authoring panel | `ConfigboxAdminAssistant::isConfigured()` | `helpers/adminassistant.php` |
| Bill of materials | `ConfigboxBomHelper::isAvailable()`: freezing on new orders (Commerce 2 and classic), the order's materials section and tasks, ERP push, materials e-mail, part sync in the cleanup, the dashboard warning, the product form's Materials list group (`invisible`), the webhook *include materials* part | `helpers/bom.php` and its callers |
| Back-office screens | `ConfigboxLicense::CONTROLLERS` (+ `CONTROLLER_TASKS` for the order's materials tasks), checked in `KenedoController::execute()` after the permission checks: `display` renders the card, any other task answers 403 `ADDON_REQUIRED` | `external/kenedo/classes/KenedoController.php` |
| Menu | entries of unlicensed screens dropped, empty groups too, one muted entry per add-on (D4) | `ConfigboxLicense::filterMenuDefinition()` from `ConfigboxAdminMenuHelper` |
| Settings | the add-on's groups `invisible`, one note with a link to the licence screen; values kept | `ConfigboxModelConfig::addScreenLayout()` |
| Setup assistant | feature shows **Not in your licence** with Try / Order; its steps are not offered; new feature `bom` | `helpers/setupassistant.php` |
| REST API | `authenticateAnyScope()`: without `ai`, store keys and back-office tokens get 403 `ADDON_REQUIRED`; customer-side tokens get `API_ACCESS_NOT_ENABLED` / `AGENT_USE_NOT_ENABLED` (never licence wording). The description endpoints: `openapi.json`, `schemas`, `postman.json` → `ADDON_REQUIRED`, `docs` → a neutral page. Areas `materials` (bom) and `partner` (portal) need their add-on too (`ConfigboxApiTokenHelper::AREA_ADDONS`); GET stays allowed for 90 days after the end (D5); minting a key for such an area is refused | `controllers/apiv1.php`, `helpers/apitokens.php` |
| MCP | the HTTP endpoint goes through the same authentication gate; stdio `configbox:mcp` exits 2; `ConfigboxMcpHelper::TOOL_ADDONS` drops materials tools (bom) and partner tools (portal) from `tools/list`, a direct call answers a tool error `ADDON_REQUIRED` (storefront tools: `TOOL_NOT_AVAILABLE`) | `helpers/mcp.php` |
| Webhooks | `ConfigboxWebhookHelper::isEventLicensed()` in `dispatch()` and `anyoneListens()`: no delivery row without `ai`; `territory.*` need portal, `materials.*` bom. Queued deliveries still go out | `helpers/webhooks.php` |
| CLI | `ConfigboxCliHelper::COMMAND_ADDONS` - refused commands print `addon_required: <id> — …` on stderr and exit 2. Joomla and Magento: `AbstractConfigboxCommand::bootKenedo()`. WordPress' wrapper must call `getAddonRefusal()` the same way | `helpers/cli.php` |
| Scheduled jobs | `isNeeded()`: `materials_sync` without bom false, `webhooks_deliver` without ai only while deliveries wait, `chat_analysis` without ai while conversations exist (retention), `licence_refresh` only without PHP-FPM | `helpers/scheduledjobs.php` |
| Customer area | the AI agents tab follows the agents switch; the Agent activity tab needs `ai` | `ConfigboxCommerce2CustomerArea::getTabs()` |
| Catalog lock (D6) | after an expired licence's grace, or while suspended, the catalog screens refuse their write tasks (403 `LICENCE_EXPIRED`) | `ConfigboxLicense::answerUnlicensedController()` |

The problem answer:

```json
{ "type": "https://www.cbx-configurator.com/api/errors/addon-required", "title": "Add-on required",
  "status": 403, "code": "ADDON_REQUIRED", "addon": "ai", "reason": "addon_required: ai",
  "detail": "AI agents, procurement and API is not part of this CBX licence. (addon_required: ai)",
  "errors": [...], "validationIssues": [] }
```

## 5. When an add-on ends and returns

Nothing is deleted. After each successful check `noteAddonChanges()` records when an add-on that was
licensed stopped being so (`licence_addons_ended`) and, when `bom` returns, offers the backfill once:
`ConfigboxBomHelper::getOrdersMissingMaterials($since)` / `backfillOrders()` resolve each Commerce
order line's stored configuration (`#__cbx_order_line_config`) against the current lists and mark the
lines "Resolved later on …" in `reason`. Classic-checkout orders are not backfilled.

The export (`exportAddonData`, 90 days after the end, D5) writes one JSON file per table of the
add-on plus `manifest.json`; columns whose name says secret, token hash, password, key or encrypted
are dropped.

## 6. Development sites and tests

The mock in `build/licence-mock/` plays the licence server: `server.php?p=/v1/entitlement` signs with
the TEST key pair in `keys.php`. The component accepts that key only when all hold:

1. the site is a development host (`localhost`, `*.local`, `*.test`, `*.example`, `*.invalid`,
   `*.ddev.site`, `*.lndo.site`, …);
2. the system var `licence_dev_mode` is `1` (set by `configbox:licence:dev-install`);
3. `build/licence-mock/keys.php` exists - `build/` never ships;
4. the token carries `"env": "test"`.

**Every development site and every worktree slot runs, once:**

```bash
HTTP_HOST=cbx-joomla.ddev.site php cli/joomla.php configbox:licence:dev-install
```

It points `licence_server_url` at `self` (this site's own mock), switches the development mode on,
writes the mock's default state (all three add-ons, complimentary, `exp` a year out) and runs the
first check. It binds the licence to the host it is given (`HTTP_HOST`, or `--live-site`) and records
it as the site's address. From then on the site checks daily against its own mock. A slot copied from a
database that had it installed re-checks by itself on its first WEB request (another identity → an
immediate check in development mode); console commands before that run as the original site. `--addons=portal,ai` installs fewer; `--remove` switches it off.

**Magento** serves only `pub/`, so the mock file has no URL of its own: the dev site's customization module
(`Rovexo_CbxCustomizations`, never part of a release) includes it at `/cbxlicencemock/index/index`, which
`KenedoPlatformMagento2::getLicenceMockPath()` names. The command there:
`HTTP_HOST=cbx-magento.ddev.site php bin/magento configbox:licence:dev-install`.

When the site's name leads nowhere from inside its own container (port 443 of the machine belongs to another proxy),
the check and the mock's nudge try `127.0.0.1:443` once, TLS verified against the site's name - for the server `self` only.

The mock's routes and state are described in its file header; the suite drives it through
`tests/support/licence.ts` (spec `tests/specs/backend/licence-addons.spec.ts`).

## 7. The encoded engine

Engine 3.8.29 (both CB4 sets, encoded in `helpers/encoded/`):

- **The trusted check lives in the encoded `ConfigboxAddonHelper`** (decision D1): `verifyJws()`,
  `getEntitlement()`, `hasProductAddon()`, its own key list `ENTITLEMENT_KEYS` and its own test-key
  gate (development host, `licence_dev_mode`, `build/licence-mock/keys.php`, `env: test`).
  `ConfigboxLicenseVerifier::verify()` and `ConfigboxLicense::has()` delegate to it when the engine has
  it and fall back to their plaintext copies with an older engine. **Going live means adding the
  production key to both lists** and re-encoding.
- **`checkLicense()` with the v1 licence enforced:** returns at once - no network call, no `die()`;
  the base licence carries every engine add-on (`getAddons()` answers the six, or `engine.addons`).
- **Before v1 is live** the legacy check still runs, hardened: no `evalCode`, verified TLS only (no
  plain-TCP fallback), the mailer e-mail and name no longer sent, `unserialize` limited to
  `stdClass`, never a `die()` (a refusal or failure is logged; rules keep applying). After a failure
  it waits an hour (`license_check_failed_at`) so an unreachable licence manager does not cost every
  visitor request its timeout. `loadActivatedAddons()` uses verified HTTPS and fails soft. It still
  asks on every request until it gets a list - unlike the check above it is not fail-open: without
  a list the engine add-ons (rules, calculations, ...) are off, so a key entered or a manager back
  must count on the next request. Only its warning ("no usable add-on list from the licence
  manager") is limited: at most once a day for the same key and manager (`addons_check_warned`, the
  time and a hash of both); another key is reported at once, a good answer clears the mark. Before,
  a store without a licence key logged a line on every request.
