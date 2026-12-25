# The private folders check

> **Audience:** developers · **Scope:** `ConfigboxPrivateFolders` (`helpers/privatefolders.php`) and where the
> dashboard shows it · **Last reviewed:** 2026-12-21

`<customer data>/private` (invoices, credit notes, quotations) and `<store data>/private` (settings, uploads,
dompdf's font cache, MaxMind databases) lie below the web root on every platform
(`KenedoPlatform::getDirDataCustomer()` / `getDirDataStore()`, public addresses from `getUrlDataCustomer()` /
`getUrlDataStore()`). CBX serves their files itself, after its own checks; the web server must not. The `.htaccess`
CBX writes there is read by Apache only. Install docs for each web server:
[Protect the private folders](../admin-guide/getting-started/protect-the-private-folders.md).

## How the check works

1. **Canary.** Each folder gets `cbx-access-check-<token>.txt` holding `ConfigboxPrivateFolders::CANARY_TEXT`. The
   token is random, made once and kept in the system variable `private_folders_canary`, so the same file is asked
   each time and nothing piles up. The folder is created if missing.
2. **Request.** curl asks `<folder url>/<canary>` (4 s timeout, certificate not verified - the site asks itself,
   redirects followed, first 4 KB only).
3. **Verdict per folder:**
   - `reachable` - 200 (or 206) and the body holds the canary text;
   - `protected` - any other answer below 500 (403, 404, a login page, the CMS's own page with 200);
   - `unknown` - no answer (no curl, loopback blocked, timeout), a 5xx, the canary not writable, or no absolute
     address. Never shown as all-clear.
4. **Kept.** The result is stored in the system variable `private_folders_check` (JSON: `at`, `signature`,
   `folders`) for `KEEP_SECONDS` (12 h). A different folder list (signature = md5 of the list after the event)
   checks again at once. `getStatus(true)` asks again.

`getOverallState()`: reachable if any folder is, else unknown if any is, else protected.

## Where it shows

| Where | What |
|---|---|
| Dashboard Health card, live host | `ConfigboxModelDashboard::getIssues()` - a warning with key `private-folders`, one problem line per folder, "Check again" (`fixLink`) |
| Dashboard Health card, development host | `getPerformanceTips()` - the same item as a tip (information): `ConfigboxLicense::isDevelopmentHost(getSiteHost())`. The tip shows `data-issue="private-folders"`, the folder lines and "Check again" (`.cb-dash-tip-fix`); any tip with `key`, `problemItems` or `fixLink` gets them |
| "Check again" | `admindashboard` task `checkPrivateFolders` (GUARD_NONE: it changes nothing of the store), back to the dashboard |
| Store health (MCP `cbx_get_store_health` / `cbx_fix_store_issue`) | item `private-folders`, fix kind `here` = check again; only the web server's rule resolves it |

Nothing is shown while every folder is protected.

## Extension points

- Event `onConfigboxGetPrivateFolders(&$folders)` (augment): key => `label`, `dir`, `url`. Fired before every check.
  Catalogue: [events and observers](../customization/com_configbox_events_and_observers.md).
- The class is not final, its methods are protected: a system override can replace a step (`ask()`,
  `checkFolder()`, `getDashboardItem()`).
- Texts: `PRIVATE_FOLDERS_*` keys, overridable in `overrides.ini`.

## Tests

`tests/specs/backend/private-folders-check.spec.ts` (Joomla): the dev nginx serves the folders - information state,
canary downloadable without a login; a store observer pointing the folders at `/.ht…` (nginx answers 403) - no item.
