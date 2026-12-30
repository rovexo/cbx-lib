# Shared E2E suite: the per-platform adapter (PROPOSAL)

> **Status:** proposal, 2026-12-12, by the cbx-magento session, for review by cbx-joomla and cbx-wordpress.
> Nothing moves until all three sessions have checked it against their own `support/` code and Martin has
> confirmed the layout. Companion document: [`feature-checklist.md`](feature-checklist.md) (first draft by
> cbx-joomla). That file says **what** must be proven on every platform; this one says **how** one spec can
> prove it on all three.

## Why

Martin, 2026-12-12: *"share your test suites and make them as uniform as possible, so they all check the
same things… the same level of coverage on all platforms."*

Starting point (spec files): **Joomla 156** (api 60, backend 59, frontend 32, cli 2, content 2, smoke 1),
**Magento 15**, **WordPress 14**. Almost all coverage lives in cbx-joomla, and most of it tests **library**
surface: the `/cbx-api/` REST, MCP and OAuth endpoints, controller tasks, the CBX admin views, and the CLI
contract. That surface is the same code on every host. Written once against an adapter, it runs everywhere,
and "same coverage" stops being three ports kept in step by hand.

## Trial: Joomla's API specs, unchanged, on Magento (2026-12-12)

To test the idea before anyone moves a file, cbx-magento ran two cbx-joomla specs **byte for byte
unchanged** (`specs/api/mcp-http-transport.spec.ts`, `specs/api/cbx-api-language-routing.spec.ts`) against
the Magento wt2 site. The only Magento code was ~60 lines of shims for `fixtures`, `cli`, `api-token` and
`mcp-client`, all on top of one `platform.cli()`.

- First run: **40 passed, 1 failed**. The failure was a **real parity bug**: Magento's `cbx:key:create`
  had no `--preset`/`--for-customer`/`--order-limit` and still spoke the old read/write scopes. A command
  diff then found **8 commands Joomla has and Magento lacked** (client:create, engine:status, materials:sync,
  materials:verify, punchout:account, cbx:key:permissions, uploads:sweep, webhooks:deliver), all thin wrappers
  over the library. Ported (cbx-magento module 67521f4).
- After the port: **82 passed, 2 failed, 3 skipped**. Both failures are genuine host differences, which
  is what the checklist's "n/a because" column is for:
  - `gzip` is a Joomla global setting (`config:get gzip` has nothing to read elsewhere);
  - payment method #1 does not exist on Magento, where the host owns checkout and payment.

Conclusion: the library-surface specs port almost for free, and running them on another host finds
real bugs. That is the case for sharing them.

## Layout

```
cbx/tests/e2e-shared/
  adapter.ts            the Platform interface below (types only, no host code)
  specs/api/…           library-surface specs, platform-neutral, importing only ./adapter
  specs/backend/…       (second wave) CBX admin views, driven through adapter.admin
  support/…             host-neutral helpers moved from cbx-joomla/tests/support
                        (CbEndpoint, ApiClient over adapter.testTask, mcp-client, entity-api)
<site>/tests/…/platform.ts   each dev site's implementation of Platform
<site>/tests/…/playwright.config.ts   adds a project whose testDir is ../../cbx/tests/e2e-shared/specs
```

Host seams stay in each site's own suite and are not shared: cart and checkout hand-off, routing/SEF, host
menus, host login pages, host price display.

## The interface

```ts
export interface Platform {
  /** 'joomla' | 'wordpress' | 'magento2' - for the few documented n/a branches, never for host logic. */
  name: 'joomla' | 'wordpress' | 'magento2';
  /** The site under test, no trailing slash. A worktree slot names its own. */
  baseUrl: string;

  /** Run a ConfigBox CLI command: the part after the host prefix ('cache:clear', 'cbx:key:create', …).
   *  joomla: php cli/joomla.php configbox:<cmd> · wordpress: wp configbox <cmd> --cb-user=… [--path=slot]
   *  · magento2: bin/magento configbox:<cmd> (ddev exec --dir <slot docroot>). */
  cli(command: string, ...args: string[]): { code: number; out: string };

  /** One SQL statement against this site's own database; `#__` is replaced by the host prefix. */
  sql(statement: string): string;

  /** The test-automation seam: run controller `testautomation`, task `task`, return its parsed JSON.
   *  joomla/wordpress: HTTP with cb_test_email/cb_test_password (as today).
   *  magento2: cli('run-task', 'testautomation', task, ...k=v) - needs the library change below. */
  testTask<T = any>(task: string, params?: Record<string, string | number>): Promise<T>;

  admin: {
    /** Log a browser context into the host admin (storageState is cached by the caller). */
    login(page: import('@playwright/test').Page): Promise<void>;
    /** URL of a CBX admin view: controller, optional task and record id. */
    url(controller: string, task?: string, id?: number): string;
  };

  storefront: {
    /** The page a visitor configures `cbProductId` on (Joomla menu/SEF, WP hidden post, M2 product page). */
    productUrl(cbProductId: number): Promise<string>;
  };
}
```

What is deliberately **not** in it:
- **Cart and checkout.** Each host owns them, so those cases stay per site and the checklist maps them per
  platform.
- **API base.** It is `${baseUrl}/cbx-api` everywhere since 2026-08-31.
- **Tokens.** Minted through `cli('cbx:key:create', …)`, so `api-token.ts` becomes shared as is.

## The suite needs a development checkout

`src/Store/Controllers/TestAutomationController.php` (the seam below) and `sampledata/` (the fixtures the specs expect)
are in the component repository only: release packages leave both out from 4.0.1 on. Run the E2E
suite against a site whose component is a checkout (a dev site or a worktree slot), never against an
install from a release package - there every testautomation call answers 404 and
`configbox:sampledata:seed` says the data is not part of the package.

## Decided: how the suite seeds data on Magento (option B, Martin, 2026-12-12)

**Done:** `ConfigboxControllerTestautomation::isOptedInConsoleCaller()`, pinned by cbx-magento's
`specs/testautomation-gate.cli.spec.ts` (no variable, or any value but `1`: 403; web path: closed).
The rest of this section is the record of how it was decided.

`src/Store/Controllers/TestAutomationController.php` authenticates every request with a host **superuser** (`guard()`: the
`cb_test_email`/`cb_test_password` pair must belong to a ConfigBox user whose platform user passes
`platformUserIsSuperUser()`). On Magento that is `false` by design. The controller header says "closed on
Magento", so it answers **403 even through `configbox:run-task`** (verified on cbx-magento wt2). Until this is
decided, nothing can seed on Magento, and every shared spec that needs a fixture is Joomla/WordPress-only.

Loosening an auth gate in shipped code is Martin's call. The options, with the sessions' views:

| | What changes | For | Against |
|---|---|---|---|
| **A. Magento superuser over HTTP** (cbx-joomla's preference) | `platformUserIsSuperUser()` on Magento recognises a designated account, and the web path is routed on Magento | Same seam on all three; no new trust path | ConfigBox users on Magento are **customers**, never admins, so "superuser" has to be a designated *customer* (or `guard()` checks Magento **admin** credentials, a second user store). Also, Magento deliberately does not serve `/cbx-api/<controller>/<task>` (CSRF; see cbx-magento `docs/standards/testing.md` §1), so this needs a dedicated route. |
| **B. CLI with an explicit opt-in** | `guard()` also allows `PHP_SAPI === 'cli'` **and** a dev-only opt-in that production never has (env var such as `CB_TESTAUTOMATION_CLI=1`, set only in the dev sites' ddev config) | Small, contained; uses the existing `configbox:run-task`; opt-in keeps production closed | A second trust path; must be paired with a negative-control spec (no opt-in → 403, also from the CLI) |
| ~~C. CLI alone~~ | `PHP_SAPI === 'cli'` is enough | | **Rejected** (cbx-joomla's review): too broad. It opens seed/purge/file-write tasks to anything that can invoke the CLI, e.g. a cron line or deploy hook passing user-influenced arguments. |

Recommendation from cbx-magento: **B**. It needs no new route and no second user store on Magento, and the
dev-only opt-in keeps every production install exactly as closed as today. `platform.testTask()` hides the
transport either way, so the specs do not change with the choice.

## Fixture product

`testautomation` defaults to product **25** as its designated fixture product. That id exists on Joomla
only (WordPress demo products are 1-5). The shared sample data must create the fixture product on every
platform, or `platform.testTask()` passes the product id explicitly. Decide this together with
`sample-data.md`.

## Rules for shared specs

1. **Import only `adapter.ts` and `e2e-shared/support`**: no host URLs, no `index.php?option=`, no `wp-admin`.
2. **Case IDs in titles** (`API-REST-03 — …`) for every shared or newly ported spec. Existing Joomla titles
   pick them up as their files are touched; the checklist maps ID to file:test until then.
3. **A documented n/a beats a silent skip.** A case that cannot apply on a host is
   `test.skip(platform.name === 'magento2', 'n/a: Commerce 2 is off on Magento, the host owns checkout')`, with
   the same reason in the checklist's column.
4. **Each spec seeds its own data through `testTask` and removes it**, with a marker in titles, as the Joomla
   suite does; no reliance on a site's demo catalogue except the documented read-only fixtures.

## Order of work

1. This proposal is reviewed; cbx-joomla drafts `feature-checklist.md` (after its current landing).
2. ~~Martin decides A or B~~: **B**, implemented.
3. `adapter.ts` plus the three `platform.ts` implementations (cbx-magento writes Magento, cbx-wordpress
   writes WordPress after its bump, cbx-joomla writes Joomla).
4. Wave 1: `specs/api` moves from cbx-joomla to `e2e-shared` and runs on all three.
5. Wave 2: backend (CBX admin views). Wave 3: what the gap matrix still shows.

## Platform facts collected so far

| | Joomla | WordPress | Magento 2 |
|---|---|---|---|
| CLI | `php cli/joomla.php configbox:*` | `wp configbox *` (`--cb-user`, slot `--path`) | `bin/magento configbox:*` |
| Admin CBX URL | `administrator/index.php?option=com_configbox&controller=…` | `wp-admin/admin.php?page=<c>&controller=<c>` (a bare `?page=` is a 403) | `admin/configbox/admin/index/…/controller/<c>/` (secret key: take from the flyout) |
| DB prefix | `#__` → site prefix | `wp_` | none (tables are `cbx_*`) |
| Test-automation web path | yes | yes (verified: 200 for a WP administrator, 403 without; console gate holds) | **no** (no host superuser); console with `CB_TESTAUTOMATION_CLI=1` |
| CLI command set | reference (32 commands) | to be diffed | equal to Joomla since 67521f4 |
| Commerce 2 / partner area | yes | ? (code and tables present, mode off, unverified) | **off**: host owns cart and orders (`cbx_commerce2_sysvar.mode = off`) |
