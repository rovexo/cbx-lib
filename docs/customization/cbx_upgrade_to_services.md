---
description: "Step-by-step guide for bringing a store's customization folder up to the service architecture of CBX, its namespaced controllers, models and views and its renamed tables: the order of work for an agent, the check and its rule ids, the old-to-new lookup, recipes with before and after code, a worked example and a verification checklist. Written so that an AI coding agent can do the job alone."
---

# Upgrading a customization to the service architecture

This page is for whoever brings a store's customization folder up to a CBX that has its code under `src/`
(services, the framework, controllers, models and views) and its tables under `cbx_…` names: a developer or
an AI coding agent. It stands alone. You need the customization folder and the component.

**An AI agent starts at [Order of work for an agent](#agent-order)** and follows it step by step.

<a id="summary"></a>
## If you only read one page

1. **Most of the folder needs no change.** Old static calls (`ConfigboxUserHelper::getUser()`), template
   overrides, model property customizations, own question types, own controllers, models and views,
   classes that extend a component class by its old name (`extends ConfigboxViewQuestion`), observers,
   update scripts, own SQL with `#__` and AMD scripts all keep working. **One thing does not:** a line that
   loads a class file of the component by its path (`require_once …/external/kenedo/properties/dropdown.php`,
   `…/models/products.php`). Those files are gone and the line stops the request; delete it
   ([r-core-path](#r-core-path)).
2. **Run the check.** It reads the folder as source and runs nothing:

   ```bash
   php build/customization-check.php <customization folder> --json      # in a checkout of the component
   php cli/joomla.php configbox:customization:check --json              # on an installation (Joomla form)
   ```

   Exit code 0: no errors. Exit code 1: errors. Exit code 2: wrong usage.
3. **Fix every error, look at every warning, leave the notes.** Each finding has a `code` (the rule id,
   printed in brackets before the finding); the [table of codes](#rule-ids) names the fix. `--rule <id>`
   lists one kind at a time.
4. **Run the greps for what the check cannot see**: [the list](#greps).
5. **Do not rewrite calls that work.** No finding and no grep hit means no change.
6. **Never edit the component.** A change goes into the customization folder: a class under
   `<customization>/src/` that extends a service, an observer, a template override.
7. **Verify**: [the checklist](#verify).
8. **Before any of this**: know which version the store comes from, take the new component in from a release
   package and update the database: [Before the folder](#before-the-folder). A store from an older CBX 4
   release has more to do than this page lists (above all the request guard, [r-task-guard](#r-task-guard)),
   and code of the store outside the customization folder (its site template, its plugins) is read by nothing
   unless you point the check at it.

Every difference with its entry: [Breaking changes of the service architecture](cbx_services_breaking_changes.md).

What still runs the old way on a site: `grep 'Old style:' <log folder>/configbox/configbox_deprecated.log`
([the log](#old-style-log)).

### Index

| Id | Recipe | How often it is needed |
|---|---|---|
| [r-static-call](#r-static-call) | A call of an old static name | Never required. Thousands of such calls in a real folder keep working |
| [r-task-end](#r-task-end) | A redirect inside `catch (Throwable)` | A handful per folder |
| [r-task-guard](#r-task-guard) | A task that changes something answers only a POST with the form token | Only a store that comes from CBX 3, or from CBX 4 before about update 3.8.265. Then: every webhook, API endpoint and link of the store that names such a task |
| [r-script-amd](#r-script-amd) | Own scripts in the AMD format | Usually no change |
| [r-script-ui](#r-script-ui) | A script that uses jQuery UI | Per script that uses it |
| [r-script-replace](#r-script-replace) | A script or library replaced or removed | Rare |
| [r-package](#r-package) | A PHP package the component no longer brings | Folders with imports or exports |
| [r-template](#r-template) | Template overrides | No change. The check reads them |
| [r-model-properties](#r-model-properties) | Model property customizations, own property types | No change |
| [r-kinds](#r-kinds) | Own question types, calculation terms, rule conditions, other kinds | No change |
| [r-observer](#r-observer) | Observers and events | No change, one table to read |
| [r-sql](#r-sql) | Own SQL | No change for statements with `#__` through the component's database class, although the tables are renamed. SQL sent another way needs the new names. Written-out prefixes are noted (`sql.prefix`), comparisons with an old name warned of (`table.compare`) |
| [r-controller](#r-controller) | Own controllers and models | No change, one grep |
| [r-mvc-override](#r-mvc-override) | Replace a method of a controller, model or view class of the component | When you want it: a class under `CbxCustom`, no copy |
| [r-mvc-new](#r-mvc-new) | Your own controller, model or view: the old way, and the new way | No change. The new way for new code; converting an existing class is optional and has six steps |
| [r-declaration](#r-declaration) | A method or a property declared unlike the parent's | Only classes that extend a typed class |
| [r-core-path](#r-core-path) | A class file of the component or the framework loaded, tested or read by its old path | **An error: the files are gone.** Delete the `require_once`. Eight files in one of the two real folders, none in the other |
| [r-copy](#r-copy) | A copy of a moved class in `system_overrides/` | None in the two real folders (one copied question type class) |
| [r-subclass](#r-subclass) | A class that extends a moved static class | Rare |
| [r-reflection](#r-reflection) | Reflection on a moved class, gone static properties | Rare, mostly test code |
| [r-cache](#r-cache) | Own use of the cache | No change for most |
| [r-cli](#r-cli) | Own console commands and tasks run from the console | No change, one code |
| [r-constructor](#r-constructor) | A store class in `src/` with a constructor of its own | Only folders that have `src/` already |
| [r-framework-names](#r-framework-names) | The framework's old names; new code against the namespaced ones | No change for most. One grep for class names read as texts |
| [r-class-names-written](#r-class-names-written) | A class name the component wrote down (logs, transfer packages, exports, entity lists, generated types, page data), read by your code or a tool | Only where such a text is compared: one grep. What was written before is still read |
| [r-new-class](#r-new-class) | New code: a class of your own in `src/` | When you add something |

"Real folder" here means two large customizations of production stores that were examined for this
guide: about 1,700 PHP files and 92 scripts, 7,000 old static calls. The check found no error in either.

---

<a id="before-the-folder"></a>
## Before the folder: the store's version, the component's files, the database

The order of work below starts when the new component is in place and its database is up to date. This
section is how to get there on a **test copy** of the store, and what to look at before the first command.
Every point of it cost time in a real upgrade (a store with 1,600 PHP files, from core 3.8.38).

<a id="where-from"></a>
### 1. Where the store comes from

This page and the [breaking changes](cbx_services_breaking_changes.md) cover what the move to `src/` and the
table rename changed. **They start at the release before that move.** A store on an older CBX 4 release also
gets everything that changed in between, and that is written down elsewhere: in
[the CBX 4 log](../migration-to-cb4/breaking-changes-log.md), newest entry first, each with its date and
many with the number of the update script they came with ("update 3.8.330").

1. Before you copy anything, ask the old installation for its version and keep the answer:

   ```bash
   php cli/joomla.php configbox:migrate --status      # "Installed core version:  3.8.38"
   ```

2. List the log's entries and find where the store stands: every entry that names a number above the
   installed version applies, and so does every entry above it in the file.

   ```bash
   grep -nE '^## 20' <component>/docs/migration-to-cb4/breaking-changes-log.md                # all, newest first
   grep -nE '^## 20.*\b3\.[0-9]+\.[0-9]+' <component>/docs/migration-to-cb4/breaking-changes-log.md   # those with a number
   ```

   Read the entries marked 🔴 first, then the 🟡 ones that name something the folder has (a template it
   overrides, a controller it calls).

3. **The entry that matters most: the request guard** ("Tasks that change something answer a POST with the
   form token only"). Look whether the store's OLD component knows the word:

   ```bash
   grep -c GUARD_FORM <old component>/external/kenedo/classes/KenedoController.php     # 0, or "No such file": r-task-guard applies to this store
   ```

   If it applies, [r-task-guard](#r-task-guard) is part of the work, and it is the part that the customization
   check does not see: webhooks, API endpoints and links of the store answer 405 or 403 until it is done.

4. **Which of the entries name something the folder has.** A store that is a year behind has more than a
   hundred entries above it. This script reads the log, takes from each newer entry the names in the column
   "Your code" and looks for them in the folder. An entry it prints must be read; an entry it does not print
   names nothing the folder uses (it can still change what a page looks like). Save it outside the site and
   run it with the date of the store's release (the date of the entry that names its version, or the day
   before the first entry that applies):

   ```python
   #!/usr/bin/env python3
   # log-sweep.py <breaking-changes-log.md> <customization folder> <date of the store's release, YYYY-MM-DD>
   import os, re, sys

   log, folder, since = sys.argv[1], sys.argv[2], sys.argv[3]
   entries = re.split(r'(?m)^## (?=\d{4}-\d{2}-\d{2} )', open(log, encoding='utf-8').read())[1:]

   files = []
   for root, dirs, names in os.walk(folder):
       dirs[:] = [d for d in dirs if d not in ('vendor', 'node_modules')]
       for name in names:
           if name.endswith(('.php', '.phtml', '.js', '.ts', '.mjs', '.css', '.ini', '.xml', '.yml', '.j2', '.sh')) and '.min.' not in name:
               path = os.path.join(root, name)
               files.append((os.path.relpath(path, folder), open(path, encoding='utf-8', errors='replace').read()))

   for entry in entries:
       head = entry.splitlines()[0]
       if head[:10] <= since:
           continue
       names = []
       for line in entry.splitlines():
           if line.startswith('|') and not line.startswith(('| Your code', '|-', '| -')):
               for name in re.findall(r'`([^`]+)`', line.split('|')[1]):          # the column "Your code"
                   name = re.sub(r'\(.*$', '', name).replace('…', '').strip()
                   if len(name) >= 6 and ' ' not in name and re.search(r'[_:>.(#/$-]|[a-z][A-Z]', name):
                       names.append(name)
       hits = []
       for name in dict.fromkeys(names):
           where = [path for path, text in files if name in text]
           if 0 < len(where) <= 25:                                               # more than 25: a word of the store's own
               hits.append('   `%s`: %s' % (name, ', '.join(where[:4]) + (' …' if len(where) > 4 else '')))
       if hits:
           print('## ' + head + '\n' + '\n'.join(hits))
   ```

   ```bash
   python3 log-sweep.py <component>/docs/migration-to-cb4/breaking-changes-log.md <customization folder> 2026-12-11
   ```

   On one real store (1,700 files, a year of own development) it printed 55 of 116 entries; about half of
   those were a class name in a style sheet and needed no change. It is a filter, not a verdict: it finds a
   name only where the entry writes it in backticks, and it does not read the store's tests or its code
   outside the folder. Run it on those folders too: the browser tests, the site's theme, the scripts that
   set up or deploy the store.

5. **What a real store from 3.8.38 ran into, in the order it showed.** Each of these stopped something, and
   only the first is found by the check. Look for all of them before the first page is opened:

   | What changed | How it shows | Find it | Do |
   |---|---|---|---|
   | The request guard (log, 2026-12-15) | A webhook, an OAuth endpoint, an export by address or a test's own HTTP call answers 405 or 403 | [grep 15](#greps) | [r-task-guard](#r-task-guard) |
   | `configurator.setBtnState(btn, 'processing')` no longer sets the class `processing` (log, 2026-12-16, the row about the button's HTML). It sets `is-busy`, `aria-busy` and the state that `configurator.getBtnState(btn)` answers. The spinner it put into the button and the frozen width are gone too | **No error.** A guard `if (btn.hasClass('processing')) return;` before `setBtnState(btn, 'processing')` never holds, so a second click runs the whole handler again: a panel is fetched and rendered twice, the second rendering replaces the first while the visitor types in it, and a request that was under way refreshes an element that is no longer in the page. Styles on `.processing` of such a button no longer apply | `grep -rnE "hasClass\(.processing.\)" <folder>/assets/javascript`, then keep the hits whose function also calls `setBtnState`; `grep -rn "\.processing" <folder>/assets/css` | Ask the state: `if (configurator.getBtnState(btn) === 'processing') return;` (the old component has `getBtnState()` too, so the line works before and after). A script that sets the class itself (`btn.addClass('processing')`) is not affected. For the look: style `.is-busy` beside `.processing` |
   | The ShapeDiver columns are dropped by update 3.8.372 (log, 2026-12-19): `shapediver_model_data` of `#__cbx_products`, `is_shapediver_control` and `shapediver_parameter_id` of `#__cbx_questions`, `shapediver_choice_value` of `#__cbx_answers` | `Unknown column 'q.is_shapediver_control' in 'where clause'` in whatever task runs the statement | `grep -rni -e shapediver -e sdvisualization <folder>` | Remove the condition; where the same file must run on both versions, ask first: `ConfigboxUpdateHelper::tableFieldExists('#__cbx_questions', 'is_shapediver_control')` |
   | The add-ons are licensed (log, 2026-12-14): `ConfigboxStorefrontMcpHelper::isEnabled()`, `ConfigboxChatAdvisorHelper::isConfigured()`, `ConfigboxCustomerWebhooks::isEnabled()`, the store API and the partner area also ask `ConfigboxLicense::has()` | On a copy that has no entitlement, tools of the store for customers' own AI assistants answer "This store is not open to customers' own AI assistants", the store API answers 403 `ADDON_REQUIRED`. `configbox:licence:status` says `State: unchecked` and `Add-on ai: not licensed` | `php cli/joomla.php configbox:licence:status` on the copy, after the update | See "The licence on a test copy", below |
   | The columns a join carries onto a record are cast to numbers, and the model's cast map names them (log, 2026-12-22) | Code that reads the protected `getCastMap()` by reflection and takes every key for a property of the model: `Call to a member function getPropertyDefinition() on null` | `grep -rn -e getCastMap -e getSelectCasts <folder>` | Skip a key that `getProperties()` does not have |
   | A phone number is one field with the country code (log, 2026-12-17): in the back office's forms too, the input with the field's name is hidden | A browser test that fills `input[name="billing_phone"]` waits until its time is up ("element is not visible") | `grep -rn -e billing_phone -e shipping_phone -e customer_phone <the store's tests>` | Type into the visible input, `.cb-phone-number`, inside the field's frame |
   | `ConfigboxViewHelper::minifiedJsBuildIsStale()` no longer looks at the files (in no log): it always answers false; in 4.1.0 and 4.1.1 it was gone | On 4.1.0 and 4.1.1 every storefront page answers 500 when the site template calls it; from 4.2 nothing stops | [bc-minified-scripts](cbx_services_breaking_changes.md#bc-minified-scripts) | The same entry |
   | The component's forms have new groups (in no log). Since 4.0, product: `media` 110010-110030, `materials` 1400000-1490000, `partner_earnings` 1500000-1590000, `purchasing` 1600000-1690000; answer: `general` 25000-45900. Since 4.1, product: `page_layout` 369100-369300, `tracking` 421000-429000, `configuration_code` 1350000-1370000; question: `info` 9100-9950 | **No error.** A field or a group of the store at such a `positionForm` is inside the new group, and most of the product's are closed: the store's panel seems to be gone | `form.group` of the check; then open the forms and look | [r-model-properties](#r-model-properties) |
   | Every back-office page makes requests of its own: the Help panel (`controller=adminhelp`, since 4.0) and the assistant (`adminassistantapp`, since 4.1; in no log) | A browser test that waits for *any* `POST` of the back office after "Save" takes the Help panel's answer for its own, looks into the database before the save is done, and fails now and then | `grep -rn -A3 waitForResponse <the store's tests>`: a condition without the controller's name | Wait for the request that saves: the address names the form's controller, and no `adminhelp` |
   | The component's models and controllers are no files in `models/` and `controllers/` | A list made with `glob()` is empty and nothing says so; the store's audits and tests look only at the store's own models. A test that reads the folder itself stops: `ENOENT: no such file or directory, scandir '…/com_configbox/controllers'` | [grep 14](#greps); in the store's tests: `grep -rn -e com_configbox/models -e com_configbox/controllers -e com_configbox/views <the store's tests>` | [r-core-path](#r-core-path) |
   | The setting "Sign-in page" (`login_page` in `#__cbx_config`, update 3.8.69; in no log) is `configbox` after the update. On Joomla the system plugin then sends a guest from every way Joomla has to its own login (a members' menu item, a link to `com_users`' login or registration) to ConfigBox's sign-in page | **No error.** A members' page answers `303` to `/component/configbox/user?layout=login&return_success=…` and no longer to the site's own login page; the store's own login page, its design and what hangs on it are passed by | `SELECT login_page FROM #__cbx_config`; `curl -sk -o /dev/null -w '%{http_code} %{redirect_url}\n' https://<site>/<a members' page>` before and after the update | To keep the site's own login: an update script of the store with `UPDATE #__cbx_config SET login_page = 'platform' WHERE login_page = 'configbox'` (so that every copy of the store gets it), or Settings > Customer sign-in. The guide: `docs/technical/com_configbox_login_page.md` |
   | The API's description is public (since 3.8.78; in no log): `/cbx-api/v1/openapi.json`, `/cbx-api/v1/schemas/…` and `/cbx-api/v1/docs` answer without a token while the API is on. The index `/cbx-api/v1/` and every record still need one | A test of the store that expects `401` from `openapi.json` for a caller without a token gets `200`. The description names every entity of the registry with its fields, a store's own models among them, never data | `grep -rn "openapi.json" <the store's tests>` | Expect `200` there and keep `401` for the index and the records. Say in your report that the description is public: the store's owner may not know |
   | The update fills the Commerce tables of parties from the customers (`#__cbx_party`, `#__cbx_party_relationship`), also on a store that keeps the classic checkout | A test that proves "a refused request stored nothing" by expecting these tables empty finds thousands of rows (one real store: 7,438 parties and 3,992 relationships for 4,096 customers; `#__cbx_address` and `#__cbx_quote` stay empty) | `grep -rn -e cbx_party -e cbx_address -e cbx_quote <the store's tests>` | Compare the rows before and after the request, or look for the request's own marker, in place of "the table is empty" |
   | The request's customer follows the website account that is signed in, on **every storefront request** (`ConfigboxUserHelper::syncWithPlatformUser()`, called by the system plugin; in no log). 3.8.38 made or bound the customer record only at the moment the account signed in (`onLoginUser()`) | **No error.** An account that is signed in on the storefront always has a customer record: where it has none (the record was deleted, or its `platform_user_id` was changed), the next storefront page makes a new one in the default customer group and the session acts as that one. Code that takes "signed in, and `ConfigboxUserHelper::getUserIdByPlatformUserId($id)` answers nothing" for a state of its own (staff without a customer record) no longer meets that state on the storefront. A test that takes the link away for a moment ends with two records for one account, and every later test of that session runs as a customer outside its group | `grep -rn -e getUserIdByPlatformUserId -e platform_user_id <folder> <the store's tests>`. After a test run: `SELECT platform_user_id, COUNT(*) FROM #__cbx_users WHERE platform_user_id > 0 GROUP BY platform_user_id HAVING COUNT(*) > 1` must find no pair the run made (a store can have old pairs: run it before the tests too) | The back office never binds. From 4.2 an observer of **`onCbxCustomerBeforeMadeForAccount(bool &$make, int $hostAccountId, string $occasion)`** keeps an account without a record by setting `$make = false` ([Events and observers](com_configbox_events_and_observers.md), "Customer / auth"): that is the way to keep a rule of the store that stands on the record's absence. Decide by something the website account carries (its user group, say), not by a ConfigBox record. Without such an observer the record is made, and the rule needs something the record carries instead (its customer group, a field of the store): name which of the two you chose in your report, the store's owner decides. A second record a run left behind carries the account's name and e-mail, so code that finds a customer by e-mail finds it too. Unbind it and take the address off: `UPDATE #__cbx_users SET platform_user_id = NULL, is_temporary = '1', billing_email = '' WHERE id = <the newer id>` |

   **The licence on a test copy.** After the update a copy of the store asks the licence server like the shop
   does, as a development host if its address is one (`*.ddev.site`, `*.test`, `localhost`). A copy that may
   not or cannot reach the server has no entitlement, and every surface of an add-on is off there: that is the
   copy, not the store's code. The development mock that `configbox:licence:dev-install` needs
   (`build/licence-mock/`) is **not in a release package**; a copy made from a package has it only if you put
   the two files of the component's source there, and then:

   ```bash
   php cli/joomla.php configbox:licence:dev-install --live-site=https://<the copy's address>
   php cli/joomla.php configbox:licence:status        # State: active, Add-on portal/ai/bom: licensed (complimentary …)
   ```

   On Magento the two files go to `vendor/rovexo/cbx-lib/build/licence-mock/`, and they need an address, because
   Magento serves `pub/` only: a small module on the copy, never in the store's repository, with the front name
   `cbxlicencemock` and a controller `Index/Index` that defines `CB_LICENCE_MOCK_ROUTE` as
   `/cbxlicencemock/index/index` and includes `server.php`. Without it the command says
   `HTTP_404: The licence server could not be reached`. The command is `php bin/magento configbox:licence:dev-install`.

   Do not end with `--remove` on a copy that must stay off the network: it points the copy at the production
   licence server again. Take the two files away instead, and leave `licence_server_url` at `self`
   ([Before the update runs](#before-the-update)). Two things the mock leaves behind: it keeps its state in
   `data/licence-mock/state.json`, in the store's data folder, which `git status` then shows as untracked
   (delete it with the two files, never commit it); and taking the component in once more with
   `rsync --delete` removes `build/licence-mock/` again, so put the two files back before the next test
   run (without them the copy's next licence check ends with the last error `HTTP_404` in
   `configbox:licence:status`, and a copy that never had an answer stays at `State: unchecked`). For the
   shop itself: its licence must hold the add-on of
   every surface it uses (`ai` for customers' AI assistants, the visitors' assistant, the store API, webhooks
   and the back-office MCP server; `portal` for the partner area; `bom` for the bill of materials). Say in
   your report which of them the store's own code calls.

<a id="take-the-component-in"></a>
### 2. Take the component in

**With the package** (`pkg_configbox-<version>.zip` on Joomla, the plugin's zip on WordPress): install it over
the old version with the host's installer. It removes the files the new version no longer has.

**By file** (a store that keeps the component in its own repository): copy from the **release package**, never
from a checkout of the component's repository. On Joomla the component's files are the folder `site/` inside
`com_configbox.zip` inside the package, the back-office wrapper is `admin/`, and each plugin and module is a
zip of its own.

```bash
rsync -a --delete --exclude '/data/' <unpacked package>/com_configbox/site/ <site>/components/com_configbox/
```

`--delete` matters (the component removes the old files that `helpers/retired_files.txt` names by itself
with the first request, but the list does not name every old script and template);
`--exclude '/data/'` keeps the store's own folder. What a checkout has and a release must not bring into a store:

| In a checkout | Why it must stay out |
|---|---|
| `.git/` | A repository inside the store's repository |
| `.gitignore` | It has the line `/data`. Lying in the store's `components/com_configbox/`, it makes git ignore every **new** file of the customization folder, without a word |
| `build/`, `tests/`, `sampledata/`, `composer.json`, `phpcs.xml.dist`, `docs/internal/` | Development only; `build/` is why the check is a console command on an installation |
| `src/Store/Controllers/TestAutomationController.php` | An endpoint for the component's own test suite. Never on a store |

And what a release has that a checkout lacks: the minified scripts and style sheets (`*.min.js`, `*.min.css`).
**The settings decide whether a page asks for them, not the files**: with "Use minified JS" on (the default) and
no `.min.js` files, every script of the component answers 404. Either take them from the package, or switch the
setting off on that copy (`UPDATE #__cbx_config SET use_minified_js = '0', use_minified_css = '0'`, then
`configbox:cache:clear`). `ConfigboxViewHelper::minifiedJsBuildIsStale()`, which used to look at the files,
always answers false now: [bc-minified-scripts](cbx_services_breaking_changes.md#bc-minified-scripts).

After the copy, compare once: `diff <(cd <package>/site && find . -type f | sort) <(cd <site>/components/com_configbox && find . -type f -not -path './data/*' | sort)`
prints nothing.

On Joomla, a package may bring plugins the store never had (`plugins/finder/configbox`, `plugins/privacy/configbox`).
Files alone do nothing: Joomla runs only what its extension list holds. Install them (`extension:discover`,
`extension:discover:install`) only if the store wants them; a store with a search plugin of its own leaves
`finder/configbox` out.

<a id="magento"></a>
#### On Magento

The component is the Composer package `rovexo/cbx-lib`, the module is `rovexo/cbx-magento` (`Rovexo_Cbx`). A store
that still has `rovexo/configbox-php` and `rovexo/configbox-magento2` changes the packages, the module's name and the
name of its own customization module in one step
([the log's entry](../migration-to-cb4/breaking-changes-log.md), 2026-12-15, "Magento: the packages are …").

**Order.** Rename in the store's code first, then the packages, then `setup:upgrade`:

1. **The store's customization module** `app/code/Rovexo/ConfigboxCustomizations/` (`Rovexo_ConfigboxCustomizations`)
   becomes `app/code/Rovexo/CbxCustomizations/` (`Rovexo_CbxCustomizations`). The component looks for the new name
   only: with the old one every override, own controller and own field is silently not there. Names to replace, in
   the module, the themes, `app/etc/config.php`, deploy scripts and tests:

   | Old | New |
   |---|---|
   | `Rovexo_ConfigboxCustomizations`, `Rovexo\ConfigboxCustomizations\` | `Rovexo_CbxCustomizations`, `Rovexo\CbxCustomizations\` |
   | `Rovexo_Configbox::`, `Rovexo_Configbox/`, `<module name="Rovexo_Configbox"/>`, `Rovexo\Configbox\` | `Rovexo_Cbx::`, `Rovexo_Cbx/`, `<module name="Rovexo_Cbx"/>`, `Rovexo\Cbx\` |
   | the theme's folder `<theme>/Rovexo_Configbox/` | `<theme>/Rovexo_Cbx/`. With the old name its templates are no overrides any more, and nothing says so |
   | `vendor/rovexo/configbox-php`, `vendor/rovexo/configbox-magento2` | `vendor/rovexo/cbx-lib`, `vendor/rovexo/cbx-magento` |

2. **Data patches of the store's module.** Magento keeps the class names of the patches that ran. Under the new
   name each of them is new and runs a second time. Give each one its old name:

   ```php
   public function getAliases(): array
   {
       return [\Rovexo\ConfigboxCustomizations\Setup\Patch\Data\AddSomething::class];
   }
   ```

3. **Names that are stored in the database.** `setup:upgrade` carries the customization module's old name over in
   `eav_attribute` (source, backend, frontend and attribute models) and in the admin roles' rules
   (`authorization_rule`). Without that, the first page that reads such an attribute stops with "Class … does not
   exist". The rest is the store's own and is looked for by hand:

   ```sql
   SELECT path, LEFT(value, 120) FROM core_config_data WHERE value LIKE '%ConfigboxCustomizations%';
   SELECT layout_update_id, handle FROM layout_update WHERE xml LIKE '%Rovexo%Configbox%';
   SELECT instance_id, instance_type FROM widget_instance WHERE instance_type LIKE '%Rovexo%Configbox%';
   SELECT identifier FROM cms_block WHERE content LIKE '%Rovexo%Configbox%';
   SELECT identifier FROM cms_page WHERE content LIKE '%Rovexo%Configbox%' OR layout_update_xml LIKE '%Rovexo%Configbox%';
   ```

4. **Queries through Magento's own connection.** `$resource->getTableName('configbox_products')` has no `#__`, so
   [grep 10](#greps) does not see it, and nothing translates it: the statement fails with "Base table or view not
   found", or fails unseen where it stands in a `try`. Use the new name:

   ```bash
   grep -rnE "['\"\` .](configbox|cbcheckout)_[a-z_]+" --include='*.php' --include='*.phtml' --include='*.xml' --include='*.ts' --include='*.sql' --include='*.sh' app/code deploy tests
   ```

   The store's own tables (names the component does not have, see `compat/table-names.php`) keep their names.

5. **The packages.** On a test copy, before the new packages come in, keep the licence question on the copy (never on
   the live shop):

   ```bash
   bin/magento configbox:sysvar:set licence_server_url self
   ```

   Then:

   ```bash
   composer remove --no-update rovexo/configbox-magento2 rovexo/configbox-php
   composer require --no-update rovexo/cbx-magento:<version>
   composer update rovexo/cbx-magento rovexo/cbx-lib rovexo/configbox-magento2 rovexo/configbox-php
   bin/magento setup:upgrade            # the component's updates and the store's run in here
   bin/magento configbox:migrate --status
   bin/magento configbox:customization:check
   bin/magento cache:flush
   ```

   A store whose `app/etc/config.php` is in git and is imported at the deploy: `Rovexo_Configbox` and
   `Rovexo_ConfigboxCustomizations` out, `Rovexo_Cbx` and `Rovexo_CbxCustomizations` in.

6. **A copied template of the module** (`Rovexo_Cbx/templates/…` in the theme) is compared with the module's file:
   blocks that were added there since are missing in the copy without a message.

7. **A theme without RequireJS** (Hyvä): stand-ins for `jquery` and `mage/validation` go. See [bc-magento-scripts](cbx_services_breaking_changes.md#bc-magento-scripts).

8. **Browser tests that read the admin's secret key** out of a link:
   [bc-magento-admin-address](cbx_services_breaking_changes.md#bc-magento-admin-address).

<a id="before-the-update"></a>
### 3. Before the update runs

| Look for | How | Why |
|---|---|---|
| Triggers of the store whose statements name a component table | `SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE();` | Update `3.8.800` renames the tables and leaves triggers as they are. One that names a renamed table fails each time it fires afterwards, and the statement that fired it fails too, a later update script included. Drop it **first** and make it again afterwards: [bc-table-names](cbx_services_breaking_changes.md#bc-table-names-triggers), "A trigger of the store" |
| Views of the store on component tables | `SELECT TABLE_NAME, DEFINER FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE();` | Nothing to do before the update: it makes each of them again with the new names. Note the views whose `DEFINER` is not the site's database account: those are the ones the database may refuse, and you make them again after the update with the statement it prints: [bc-table-names](cbx_services_breaking_changes.md#bc-table-names-views), "A view of the store" |
| Tables of the store that should be renamed too | `database/table_names.php` in the customization folder | The pairs count only if they are there before the update |
| The licence server | `php cli/joomla.php configbox:sysvar:set licence_server_url self` on a **test copy** | From the first page request on, the component asks the vendor's licence server once a day, with the store's key and the copy's address. `self` keeps the request on the copy (it fails there, and the stored licence keeps applying). Never set it on the live site. [Licensing](../technical/com_configbox_licensing.md) |
| Outside services the store calls | The store's own settings | The update itself calls nothing. A copy of a live database carries live keys (payment, AI, CRM): the same care as with any copy |

Two things about the order:

- **The component's update scripts run first, the store's (`<folder>/updates/`) after them.** A script of the
  store therefore cannot drop a trigger in time. Dropping it is a step by hand before the update, on every
  environment (or a release of its own on the old component); making it again is a script of the store.
- A trigger made by another database account may be refused to the site's own account
  (`ERROR 1227 (42000): Access denied; you need (at least one of) the … privilege(s)`): drop it with an
  account that may.

<a id="run-the-update"></a>
### 4. Run the update

```bash
php cli/joomla.php configbox:migrate --status        # what is pending; exit 1 while something is
php cli/joomla.php configbox:migrate -v              # runs it; minutes on a large database
php cli/joomla.php configbox:migrate --status        # exit 0
php cli/joomla.php configbox:engine:status           # "Bundles: match"
```

What the last `--status` prints when all is well, and what is **not** a problem in it:

```
 Installed core version:  3.8.820
 Latest shipped version:  3.8.820
 Customization version:   0.6.25
 Table names:             cbx_... (122 tables renamed)

 ! [NOTE] 140 tables with an old-style name are not ConfigBox's own (the store's, or a newer version's) and keep
 !        their names: …

 [OK] ConfigBox is up to date - nothing pending.
```

- **The number of renamed tables is at most 125** (125 with every table the component ever had). A database
  that never had some of them shows fewer. Which: compare `compat/table-names.php` with
  `SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE '%\_cbx\_%'`.
- **The note about old-style tables is expected** in a store with tables of its own named `…configbox_…`. They
  keep their names and work. It is a note, not a warning, and the exit code is 0.
- `#__configbox_system_vars` stays beside `#__cbx_system_vars` on purpose.

**What `configbox:migrate` prints about views and triggers.** Read these lines; the update went on in every
case:

```
 ! [NOTE] 2 views of this database named renamed tables and were made again with the cbx_ names (CREATE OR
 !        REPLACE with the statement the database holds, only the table names changed): jos_my_view_orders,
 !        jos_my_view_users.

 [WARNING] The view jos_bi_orders names renamed tables and could NOT be made again with the cbx_ names: Access
           denied; you need (at least one of) the … privilege(s) for this operation. Every read of it fails
           until it is made again. The statement to run, with a database account that may: CREATE OR REPLACE …

 [WARNING] The trigger jos_my_count_pages on the table jos_cbx_pages names a renamed table by its old name. It
           was left as it is: it fails when it fires, and the statement that fired it fails with it, until the
           trigger is made again with the cbx_ names …
```

| Line | Do |
|---|---|
| `[NOTE] … views … were made again` | Nothing. Read each view once (`SELECT COUNT(*) FROM <view>`) |
| `[WARNING] The view … could NOT be made again` | Run the statement at the end of the line with a database account that may (the view's definer, or an administrator). The same line is in the upgrade log |
| `[WARNING] … views of this database could not be read by the database account` | Look at them with an account that has `SHOW VIEW`: `SHOW CREATE VIEW <view>`. If one names a `configbox_…` or `cbcheckout_…` table, make it again with the `cbx_…` name |
| `[WARNING] The trigger … names a renamed table by its old name` | Drop it and make it again with the new names: [bc-table-names](cbx_services_breaking_changes.md#bc-table-names-triggers) |

Later, `configbox:migrate --status` and the dashboard keep a warning for each view and trigger that still
names an old table.

The update stops at `3.8.800` only when tables are there under both names with rows in both, or when the
tables stayed busy; the message says which, nothing was renamed, and every script before it is done. If a
**later** script stops with `Table '…configbox_…' doesn't exist` (error 1146), a trigger of the store fired:
drop the trigger, then `php cli/joomla.php configbox:migrate -v --clear-failed-flag`.

Update `3.8.830` matters only for a database that an earlier build of this branch renamed: there the parts
of the materials lists are `<prefix>cbx_parts`, and the script renames them to `<prefix>cbx_bom_parts`. On a
store that comes from a release it finds nothing to do.

**A new script of the store that is not listed as pending.** The list of a folder's scripts is remembered in
the cache with the folder's times. On a development site whose files come through a file share (Docker on
macOS or Windows), a new file may not change the folder's time inside the container. `configbox:migrate` and
every other console command read the folder each time, so the command line sees the script. A **page** of
such a site can still take the remembered list, and so not apply the script when the component starts: run
`php cli/joomla.php configbox:migrate`, or `configbox:cache:clear`.

<a id="outside-the-folder"></a>
### 5. Store code outside the customization folder

The check and the greps below read the customization folder. A store usually calls the component from other
places too: its site template (`templates/<name>/index.php`, `error.php`, page-builder add-ons), plugins of its
own, console scripts and cron jobs. **Nothing reads them unless you do**, and one line there can stop every
page: a template that calls a method which is gone answers 500 on the whole storefront, and no CBX log has a
line about it (the host's error page shows it: "Call to undefined method …").

Find the places, then run the check on each:

```bash
grep -rlE --include='*.php' "Configbox[A-Z][A-Za-z0-9]*::|Kenedo[A-Z][A-Za-z]*::|initKenedo\(|#__(configbox|cbcheckout|cbx)_" \
  <site> --exclude-dir=com_configbox --exclude-dir=configbox --exclude-dir=cbcheckout --exclude-dir=vendor | sed 's#/[^/]*$##' | sort | uniq -c
php cli/joomla.php configbox:customization:check --notes --dir=<site>/templates/<name>
```

How to read the output there:

- **`class.gone` for a class of the customization folder is a false alarm.** The check read only the folder you
  named, so `ConfigboxModelMyThing` of the customization folder looks missing. Leave those out:
  `… | grep -A1 -E '^ ?\[' | grep -v -A1 'class.gone'`, and look at a `class.gone` only if the class is not the
  store's.
- `method.gone`, `property.gone`, `path.core` and `catch.task-end` mean there what they mean in the folder.
- SQL: the same rule as in the folder. Through `KenedoPlatform::getDb()` old table names are translated;
  through the host's database object they are not. Find the second kind:

  ```bash
  grep -rnE --include='*.php' "#__(configbox|cbcheckout)_[a-z_]+" <those folders> | grep -v "KenedoPlatform::getDb"   # then read which database object each file uses
  ```

  A Joomla plugin that builds its statements with `$this->getDatabase()` / `Factory::getDbo()` (a Smart Search
  plugin of the store, for example) needs the new names written out: `#__cbx_products`, not
  `#__configbox_products`. It shows only when the plugin runs: `Table '….<prefix>configbox_products' doesn't exist`.

---

<a id="agent-order"></a>
## Order of work for an agent

Follow the steps in this order. Each step says when it is done. `<folder>` is the customization folder,
`<component>` the component's folder; the commands are for a checkout of the component (on an installation:
`php cli/joomla.php configbox:customization:check`, see [Run the check](#run-the-check)).

**Step 0. The new component is in place and the database is up to date**:
[Before the folder](#before-the-folder), all five points. Done when `configbox:migrate --status` exits 0 and
you know the version the store came from.

**Step 1. Run the check on the whole folder and keep its output.**

```bash
php <component>/build/customization-check.php <folder> --notes > /tmp/check-before.txt; echo "exit $?"
tail -1 /tmp/check-before.txt
```

Always the whole folder, never a part of it: a class of the folder that the check did not read is reported as
`class.gone`. Exit 0: no errors. Exit 1: errors. Exit 2: wrong usage.

On an installation the same step is (the count is the last line that is not empty, and each finding starts
with one space: [Run the check](#run-the-check)):

```bash
php cli/joomla.php configbox:customization:check --notes > /tmp/check-before.txt; echo "exit $?"
grep -E 'errors?, [0-9]+ warnings?, [0-9]+ notes?' /tmp/check-before.txt
```

**Step 2. Errors first, one rule at a time.** `--rule <id>` lists one kind. For each finding, open the recipe
the [table of rule ids](#rule-ids) names, change the code as its before/after shows, and run the rule again.

```bash
php <component>/build/customization-check.php <folder> --rule class.gone
```

Order: `path.core` (a `require_once` of a removed file stops every request that loads the file it is in: fix
it first, [r-core-path](#r-core-path)), `class.gone`, `class.unqualified`, `method.gone`, `method.gone-inherited`, `property.gone`,
`reflection.gone` (PHP stops at these lines), then `package.gone`, `script.gone`, `script.replaces-module`, then `constructor.arguments`,
`method.declaration`, `property.type`, `property.static`, `class.final` (only folders with `src/`). Done when
the check exits 0.

**Step 3. Warnings: read each, change or explain.** `catch.task-end`, `script.needs-ui`,
`script.loader-internals`, `request.superglobal`, `copy`, `copy.service`, `override.both`, `override.shadow`,
`custom.not-subclass`, `method.declaration`, `path.list`, and `path.core` where the check could not follow the path
([r-core-path](#r-core-path): find where the path starts; in the component's folder it is an error). A warning you leave gets one line in your report that says why
the case cannot happen. Done when every warning is changed or explained.

**Step 4. The greps for what the check cannot see**: [the list](#greps), and the greps of
[bc-table-names](cbx_services_breaking_changes.md#bc-table-names) and
[bc-mvc-names](cbx_services_breaking_changes.md#bc-mvc-names). Read each hit against its recipe. Done when
each hit is changed or explained. If the recipe for the request guard applies to the store
([Where the store comes from](#where-from), point 3), the notes `task.guard` and [r-task-guard](#r-task-guard) belong to
this step (`--rule task.guard` lists the tasks), and so does the same work for [the store's code outside the folder](#outside-the-folder).

**Step 5. Notes: these may stay for good.** Do not "fix" them.

| Note | Why it may stay |
|---|---|
| `name.old` | The old static name forwards, for good. Rewriting gains nothing and can break: a service refuses what the old name cast |
| `extends.moved` | The old name of a moved class is an alias of it, for good |
| `script.amd` | AMD scripts keep working |
| `package.own` | The folder brings the package itself. Only make sure its autoloader is loaded |
| `copy`, `copy.service` as notes | The copy has every method. It still has to be compared after every update: better move its change into `src/` ([r-copy](#r-copy), [r-mvc-override](#r-mvc-override)) |
| `sql.prefix` | Works bare and in backticks (`` FROM `jos_configbox_products` ``); not inside a quoted text (`'…'`, `"…"`). Better `#__`: [r-sql](#r-sql) |
| `name.text` | Read the line once: a comparison of a class name is false now ([r-framework-names](#r-framework-names)). If the line is right, the note stays |
| `script.global` | Read the file once: a global of the component's libraries is undefined now ([r-script-amd](#r-script-amd)) |
| `task.guard` | Most of these tasks are called by the store's own forms and scripts, which send the token. **Not to be left unread if [r-task-guard](#r-task-guard) applies to the store**: then each task needs its caller looked up |

**Step 6. Optional modernization. Only when the store's owner asked for it**; a folder is up to date without
it.

| What | Recipe | Gain |
|---|---|---|
| A `system_overrides/` copy of a static class becomes a class in `src/` with the changed method only | [r-copy](#r-copy) | No comparing after every update |
| A `system_overrides/` copy of a controller, model or view becomes a `CbxCustom` class at the same path | [r-mvc-override](#r-mvc-override) | The same |
| An own controller, model or view becomes a class under `CbxCustom\<Area>\{Controllers,Models,Views}` | [r-mvc-new](#r-mvc-new), "Converting an existing class" | None at run time. One style with new code |
| SQL names the `cbx_…` tables | [r-sql](#r-sql), "Turning the folder's statements to the new names" | Ready for the major version that ends the old names |
| AMD scripts become ES modules | [r-script-amd](#r-script-amd) | None at run time |

Do not rewrite old static calls (`ConfigboxUserHelper::getUser()`) and do not rename the framework's old names
(`KenedoModel`, `KText`): both stay for good.

**Step 7. Prove the result on the store's site.** A test copy of the store, never the live one.

1. `php -l` on every file you changed:
   `find <folder> -name '*.php' -newer /tmp/check-before.txt -exec php -l {} \; | grep -v '^No syntax errors'`
   prints nothing.
2. The check again, whole folder: exit 0, and `diff <(sed 's/ - .*//' /tmp/check-before.txt | sort) <(php <component>/build/customization-check.php <folder> --notes | sed 's/ - .*//' | sort)`
   shows only findings that went (lines with `<`) and none that came (lines with `>`) which you cannot explain.
3. `php cli/joomla.php configbox:migrate --status`: exit 0, nothing pending, `Table names: cbx_...`. A
   `[NOTE]` that lists old-style tables which are the store's own is expected
   ([Run the update](#run-the-update)); a `[WARNING]` is not.
4. For classes you wrote or moved under `<folder>/src/`: add this command to `<folder>/cli/commands.php`
   (make the file if there is none; [Custom CLI commands](com_configbox_custom_cli_commands.md)) and ask it for
   each class. Remove it when you are done.

   ```php
   <?php
   // <folder>/cli/commands.php
   return array(
   	'which-class' => array(
   		'shortdesc' => 'Says which class is made for a controller, a model or a view.',
   		'callback'  => function (array $args, array $options) {
   			$kind = isset($args[0]) ? $args[0] : '';
   			$name = isset($args[1]) ? $args[1] : '';
   			try {
   				if ($kind === 'model') { $object = KenedoModel::getModel($name); }
   				elseif ($kind === 'view') { $object = KenedoView::getView($name); }
   				elseif ($kind === 'controller') { $object = KenedoController::getController($name); }
   				else { echo "Usage: which-class model|view|controller <class name>\n"; return 2; }
   			} catch (Throwable $e) {
   				echo $name.' cannot be made: '.$e->getMessage()."\n";
   				return 1;
   			}
   			if (!is_object($object)) { echo $name." is not found\n"; return 1; }
   			$file = str_replace(KenedoPlatform::p()->getDirCustomization(), '<customization folder>', (string) (new ReflectionClass($object))->getFileName());
   			echo $name.' is made as '.get_class($object).' ('.$file.")\n";
   			return 0;
   		},
   	),
   );
   ```

   ```bash
   php cli/joomla.php configbox:custom which-class model ConfigboxModelSalutations
   ```

   ```
   ConfigboxModelSalutations is made as CbxCustom\Customer\Models\SalutationsModel (<customization folder>/src/Customer/Models/SalutationsModel.php)
   ```

   For a class that replaces a **service**: `Cbx::container()->getImplementation(Service::class)` names your
   class ([the worked example](#worked-example), step 5).
5. Tasks of your controllers, from the console:
   `php cli/joomla.php configbox:run-task <controller> <task> name=value`.
6. In a browser, signed out and signed in: the [checklist](#verify). No error in the browser console, and
   the logs are clean. **Set the old log files aside before the run**, so that every line you find afterwards
   is from it. The folder is `configbox/` in the host's log folder (Joomla: `$log_path` in
   `configuration.php`, often `administrator/logs` or `logs`), one file per kind:

   | File | Holds | After the run |
   |---|---|---|
   | `configbox_errors.log` | Errors the component logged | Must not exist or be empty |
   | `configbox_php_messages.log` | PHP warnings and notices, with file and line | Read each kind once: `sed -E 's/^[^\t]*\t[^\t]*\t[^\t]*\t//' configbox_php_messages.log \| cut -c1-200 \| sort \| uniq -c \| sort -rn`. A line in a file of the customization folder is the store's; many identical lines from ONE second usually have one cause further up (a property type that failed to load leaves every record without its fields) |
   | `configbox_warnings.log` | Warnings of the component, among them "a catch block took the TaskEnded" ([r-task-end](#r-task-end)) and a failed licence check | Read |
   | `configbox_authorization.log` | Every request the request guard refused ([r-task-guard](#r-task-guard)) | Must be empty for the store's own pages and callers |
   | `configbox_deprecated.log` | Old ways that still work. The lines that begin `Old style:` are about the store's own code: an old table name, an old class name, a class file of the old kind, each with the place and the new name ([the log](#old-style-log)) | May stay. `grep 'Old style:'` is the list of what you can still turn |
   | `configbox_upgrade_errors.log` | What the update scripts did, also when all went well | No line that says "failed" |

   An error that stops the page before the component can log it (a gone method called in the site template)
   is in none of them: the host's error page and PHP's own error log have it.

**Step 8. Report**: the check's last line before and after, each warning and grep hit you left and why, what
you changed (file and recipe id), and what you could not verify.

---

<a id="mental-model"></a>
## The mental model in ten lines

1. The component's logic is moving from static classes (`ConfigboxCurrencyHelper`) to **services**: plain
   classes under `src/` with the namespace `Rovexo\CbxCore\`, typed, with small methods.
2. You get a service from the container: `Cbx::get(PriceFormatter::class)`. One object per request.
3. A service names the services it needs in its constructor. The container fills them in.
4. **The old static class is still there.** Each of its public static methods calls a service. The file
   `compat/map.php` lists which.
5. A store **replaces a service** with a class of the same path under `<customization>/src/`, namespace
   `CbxCustom\`, which extends the service. The container then makes the store's class for everybody: new
   code, old static calls, templates.
6. Kenedo, the framework, **moved as it was** and keeps every old name as an alias: `KenedoModel`,
   `KenedoController`, `KenedoView`, properties, `KText`, `KLog`. The component's own controllers, models
   and view classes moved the same way (`ConfigboxModelProducts` is
   `Rovexo\CbxCore\Catalog\Models\ProductsModel`; the old name is an alias). The old class **files** are gone:
   a class is loaded by its name, never by a `require` of its file ([r-core-path](#r-core-path)).
   Question type classes, templates and your own classes are not moved. Everything you know about
   overriding them holds. Only the **text** of a class name is another one
   ([r-framework-names](#r-framework-names)).
7. Events are unchanged. An observer is still the first choice for stepping in.
8. The component's scripts are ES modules. A store's scripts may be ES modules or AMD.
9. A redirect ends a task by an exception (`TaskEnded`, an `Error`), not by ending the process.
10. The tables of the component are renamed to `cbx_…` by an update script. The old names keep working in
    statements through the component's database class
    ([bc-table-names](cbx_services_breaking_changes.md#bc-table-names)).
11. The change is not finished: what is still to come is [planned](#planned-next).

Where the code is:

| Path in the component | What |
|---|---|
| `src/` | The services. `src/Cbx.php` is the entry: `Cbx::get()`, `Cbx::make()`, `Cbx::container()` |
| `src/Framework/` | The framework (Kenedo), moved as it was |
| `src/<Area>/Controllers/`, `Models/`, `Views/` (back office: `Admin/` below) | The component's controllers, models and view classes, moved as they were |
| `compat/map.php` | Generated. `facades`: service → old class → service method → old static method. `aliases`: old class name in lower case → class |
| `compat/mvc-map.php` | Generated. The moved controllers, models and views: `slugs` (kind → short name → class), `oldNames` (old name in lower case → class), `classes` (class → kind, short name, side, old name) |
| `compat/table-names.php` | The renamed tables: old name → new name, without prefix |
| `helpers/`, `classes/` | The old static classes. One that forwards has the constant `CBX_FACADE` |
| `controllers/`, `models/`, `views/<short name>/view.html.php`, `external/kenedo/{classes,helpers,properties}/` | **No class files of moved classes any more** (637 files removed; no class file of the component is left there). `views/<short name>/tmpl/`, the XML files and `external/kenedo/properties/tmpl/` are the real templates, unchanged. `external/kenedo/helpers/init.php` is still the boot |
| `helpers/retired_files.txt` | The files the component deletes from a shop after an update (`RetiredFiles`). Between `# BEGIN moved classes` and `# END moved classes`: the old path of every moved class |
| `build/customization-check.php` | The check, for a checkout. Not in a release package |
| `docs/customization/` | The guides. This page, the breaking changes, [the service list](com_configbox_service_classes.md) |

---

<a id="commands"></a>
## Commands

<a id="run-the-check"></a>
### Run the check

```bash
# A checkout of the component (the folder with src/ and build/):
php build/customization-check.php <customization folder>                  # errors and warnings
php build/customization-check.php <customization folder> --notes          # and the notes
php build/customization-check.php <customization folder> --json           # a list, with the rule id as "code"
php build/customization-check.php <customization folder> --rule sql.prefix   # one rule only, its notes included
php build/customization-check.php <customization folder> --rule copy,copy.service --json
php build/customization-check.php <customization folder> --component=<other component folder>
php build/customization-check.php --help                                  # the options and every rule id

# An installation: the same check as a console command. WordPress and Magento: their own console.
php cli/joomla.php configbox:customization:check [--dir=<folder>] [--notes] [--json]
```

Plain output, two lines per finding: the rule id in brackets, the severity, the file and the line; then
what is wrong and what to do. The last line counts:

```
[property.gone] error   controllers/demo.php:5
        There is no static property ConfigboxUserHelper::$users (the class forwards to services now, and what it remembered is theirs)
1 error, 0 warnings, 0 notes - 2117 component classes read, 9.3 s
```

The rule id is the first thing of a finding's first line, so one kind is one grep:

```bash
php build/customization-check.php <customization folder> --notes | grep -A1 '^\[catch.task-end\]'
```

**The console command prints the same findings in the console's own frame**: a title, each finding indented
by one space, and the count in a block of its own, without the seconds, followed by an empty line:

```
ConfigBox — Customization Folder
================================
 [path.core] error   properties/mysku.php:4
         require_once names …/external/kenedo/properties/string.php: that file is gone …

 [ERROR] 8 errors, 1 warning, 65 notes - 2134 component classes read
```

(` [OK] 0 errors, 0 warnings, 66 notes - …` when there is no error.) So on an installation a grep must allow
the space, and `tail -1` gives an empty line:

```bash
php cli/joomla.php configbox:customization:check --notes | grep -A1 -E '^ ?\[catch\.task-end\]'
php cli/joomla.php configbox:customization:check --notes | grep -E '^ ?\[[a-z.-]+\] ' | awk '{print $1, $2}' | sort | uniq -c   # how many of each
```

With `--dir=<folder>` the command reads another folder than the installation's customization folder (the path
as the PHP process sees it; in a container that is the container's path). Use it for
[the store's code outside the folder](#outside-the-folder).

`--json` has the same findings as a list, the rule id as `code`:

```json
{"severity": "error", "code": "property.gone", "message": "…", "file": "controllers/demo.php", "line": 5}
```

**`--rule <id>`** (also `--rule=<id>`; several with commas, or the option given again) leaves only the
findings of those rules, in the plain output and in `--json`. Notes of a named rule are listed without
`--notes`. The last line and the exit code are then of what is listed: `1 error, 0 warnings, 0 notes of
property.gone - …`. An id that is no rule ends with exit code 2 and the list of ids. `--rule` and `--help`
are options of `build/customization-check.php`; with the console command, filter the `--json` list by
`code` or grep the plain output as above.

**What the check reads.** PHP classes and calls in every `.php` file of the folder: controllers, models,
views, **templates** (`tmpl/`, `templates/`: PHP between HTML), the folder's **own libraries** (`libs/`,
`lib/`) and `updates/`. Not read for PHP findings: `vendor/` (also `libs/vendor/`), `node_modules/` and
`assets/`. Scripts (`.js`, and `.php` files for script findings) everywhere except `vendor/`, `libs/`,
`lib/`, `node_modules/` and `*.min.js`.

**What it cannot see**: a class or a method named by a variable, what a called method does further down,
and anything that only shows with data. For those: [the greps](#greps) and the
[checklist](#verify).

<a id="rule-ids"></a>
### The rule ids

| `code` | Severity | Means | Fix |
|---|---|---|---|
| `class.gone` | error | A class is used that neither the component nor the folder has | "There is no class Cbx without its import": put `use Rovexo\CbxCore\Cbx;` at the top of the file (a file without a namespace needs it too; the old names like `KenedoModel` need none). Otherwise: A typo, or a class removed in CBX 4: [the CBX 4 log](../migration-to-cb4/breaking-changes-log.md). One false alarm: the check was run on a part of the folder (run it on the whole folder) |
| `class.unqualified` | error | A file with a namespace (`src/`) names a class of the component or of PHP without a `use` line or a backslash: `KRequest`, `catch (Throwable $e)`. PHP looks for it in the file's own namespace | [r-mvc-new](#r-mvc-new), step 3 |
| `method.gone` | error | A static method is called that the class does not have, or `parent::x()` that no parent has | The same. For `parent::`: [r-subclass](#r-subclass). `ConfigboxViewHelper::minifiedJsBuildIsStale()`: [bc-minified-scripts](cbx_services_breaking_changes.md#bc-minified-scripts). A method that neither the CBX 4 log nor `compat/map.php` has: look for what it did in the old component's file and for the setting or service that does it now ([List what a service offers](#list-a-service)) |
| `method.gone-inherited` | error | `self::x()` or `static::x()` in a class that extends a class of the component, and neither the class nor a parent has `x()`. As a rule a protected method of a static class that forwards now | [r-subclass](#r-subclass) |
| `property.gone` | error | `Class::$property` that is not there | [r-reflection](#r-reflection) |
| `reflection.gone` | error | Reflection asks a class of the component for a property or a method it does not have: `new ReflectionProperty('ConfigboxX', 'y')`, `new ReflectionMethod(…)`, `ReflectionClass(…)->getProperty('y')`, `->getMethod('y')`, `->setStaticPropertyValue('y', …)` | [r-reflection](#r-reflection) |
| `constructor.arguments` | error | `parent::__construct()` gets fewer arguments than the service's constructor needs | [r-constructor](#r-constructor) |
| `method.declaration` | error or warning | A method overrides one with another declaration: return type missing, fewer parameters, static against not static, lower visibility, a narrowed parameter. Warning: a type the check cannot compare | [r-declaration](#r-declaration) |
| `property.type`, `property.static` | error | A property is declared unlike the parent's | [r-declaration](#r-declaration) |
| `class.final` | error | The folder extends a class that is `final` | [r-declaration](#r-declaration) |
| `package.gone` | error | A PHP package is used that the component no longer brings, and the folder has no copy | [r-package](#r-package) |
| `package.own` | note | The same, and the folder brings its own copy | Make sure its autoloader is loaded: [r-package](#r-package) |
| `script.gone` | error | A script names a library that was removed | [r-script-replace](#r-script-replace) |
| `script.replaces-module` | error | `cbGetCustomRequirePaths()` names a module of the component | [r-script-replace](#r-script-replace) |
| `script.needs-ui` | warning | A script calls a jQuery UI widget without naming `cbj.ui` | [r-script-ui](#r-script-ui) |
| `script.loader-internals` | warning | A script reads RequireJS internals or the old loader tags | [r-script-replace](#r-script-replace) |
| `script.global` | note | A script, or an inline script in a `.php` file, reads `window.jQuery`, `window.bootstrap`, `window.TomSelect`, `window.define` or `window.requirejs`. One note per file | [r-script-amd](#r-script-amd), point 2 |
| `script.amd` | note | How many scripts of the folder are in the AMD format. One note for the folder, at the first such script. They keep working | Nothing. [r-script-amd](#r-script-amd) |
| `catch.task-end` | warning | `catch (Throwable)` or `catch (Error)` around a redirect or an end of the request (`finishResponse()` of a download too). Only calls written in the `try` block itself are seen: for the others, look in the log for "took the TaskEnded" | [r-task-end](#r-task-end) |
| `request.superglobal` | warning | A controller reads `$_GET`, `$_POST` or `$_REQUEST` | [r-cli](#r-cli) |
| `task.guard` | note | Tasks of an own controller that answer only a POST with the form token, because of the first word of their name. One note per controller, with the tasks. Not listed: a task declared in `getTaskGuards()`, and a task the component's class has too | [r-task-guard](#r-task-guard) |
| `task.unguarded` | note | Tasks of an own back-office controller whose name does not say whether they change something (`autopopulate`). They count as reading: a plain address runs them, and the `view` permission of the area is enough. Not listed: a task declared in `getTaskGuards()`, and names that begin with a reading word (`get`, `show`, `export` …) | Name each that writes: `'autopopulate' => self::GUARD_FORM` in `getTaskGuards()`, before the controller names its area. [r-task-guard](#r-task-guard) |
| `api.area` | warning | A model of the store has `getEntityName()` and no `getApiArea()`, so no API key opens its records (403 `INSUFFICIENT_SCOPE`) | `public function getApiArea() { return 'catalog'; }`: [Overriding models](com_configbox_overriding_controllers_and_models.md) |
| `sql.prefix` | note | A statement names a table of the component with its prefix written out (`jos_configbox_products`) instead of `#__`. One note per text, with the tables it names | [r-sql](#r-sql) |
| `table.compare` | warning | Something is compared with the old name of a table: `getTableName() == '#__configbox_products'`, `case`, a list in `in_array()`. The component answers the new name, so it is never equal and nothing says so. Only names with `#__`; not seen: keys of a list, the arms of a `match` | Write the new name the warning gives: [bc-table-names](cbx_services_breaking_changes.md#bc-table-names) |
| `template.incomplete` | warning | A copy of one of the component's templates lacks a part people need (asking for help at sign-in, resetting a sign-in) | Add the lines the entry names: [bc-signin-help](cbx_services_breaking_changes.md#bc-signin-help) |
| `form.group` | warning | A field group in `model_property_customization/` begins at a `positionForm` inside a group of the component that is closed: its fields are hidden in there, and nothing says so. Only positions written as numbers are seen | Move the whole group to positions from 5000000 up: [r-model-properties](#r-model-properties) |
| `copy` | warning or note | A file of the folder declares a class of the component. Warning when the copy lacks methods the component has | [r-copy](#r-copy) |
| `copy.service` | warning or note | The copied class forwards to a service now. Warning when it names methods new code no longer asks the copy for | [r-copy](#r-copy) |
| `name.old` | note | An old name that still works; the note names the new one | Nothing: [r-static-call](#r-static-call). For a model name with `Admin`: [r-model-properties](#r-model-properties) |
| `override.both` | warning | A copy of a moved controller, model or view class and a `CbxCustom` class at its path: both are in effect | [r-mvc-override](#r-mvc-override) |
| `override.shadow` | warning | A file at the old-style place of a controller, model or view of the component (`controllers/cart.php`) | [r-mvc-override](#r-mvc-override) |
| `custom.not-subclass` | warning | A `CbxCustom` class at the path of a moved controller, model or view that does not extend it: never made | [r-mvc-override](#r-mvc-override) |
| `extends.moved` | note | Classes that extend a moved controller, model or view by its old name. One note per parent. They go on working | Nothing. [r-controller](#r-controller) |
| `path.core` | error or warning | A line names the old file of a class that moved under `src/` (`controllers/x.php`, `models/x.php`, `views/x/view.html.php`, `external/kenedo/classes|helpers|properties/x.php`): the file is gone. Error: `require`, `include`, a file test or a file read whose path leads into the component. Warning: the check cannot follow where the path starts, or the path is only named | [r-core-path](#r-core-path) |
| `path.list` | warning | A list of the component's classes made from its old folders (`glob($componentDir.'/models/*.php')`, `scandir()`, a directory iterator): the list is empty or not complete, and PHP says nothing | [r-core-path](#r-core-path) |
| `name.text` | note | `get_class()` or reflection on one line with the old name of a moved class, or with "Model", "View", "Controller". One note per file | [r-framework-names](#r-framework-names), "A class name read as a text" |

Severity: an **error** stops PHP or the page when the line runs. A **warning** works on some hosts or
until a later version, and needs a look. A **note** works; it says what to know.

<a id="look-up-an-old-name"></a>
### Look up an old name

Four generated lists in the component answer every "what is X now". They are in every release; ask them with
`php -r`, from any folder. `<component>` is the component's folder.

| You have | Ask | List |
|---|---|---|
| An old static method (`ConfigboxTaxTreatment::normalizeVatId()`) | Lookup 1 | `compat/map.php`, key `facades` |
| An old class name: of the framework (`KenedoModel`, `KText`), a controller, a model, a view (`ConfigboxModelProducts`) | Lookup 2 | `compat/map.php`, key `aliases` |
| A short name (`admincountries`, `products`, `question`) | Lookup 3 | `compat/mvc-map.php`, key `slugs` |
| An old file (`models/products.php`, `external/kenedo/properties/dropdown.php`) | The file is gone ([r-core-path](#r-core-path)). Lookup 2 with the class the file declared (`ConfigboxModelProducts`, `KenedoPropertyDropdown`), then the path rule below | - |
| A new class name, and you want the old one | Lookup 4 | `compat/map.php`, key `legacyNames` |
| An old table name (`configbox_products`, `cbcheckout_order_records`) | Lookup 5 | `compat/table-names.php` |

**Lookup 1: an old static method.**

```bash
# All methods of an old class:
php -r '$m = require $argv[1]; foreach ($m["facades"] as $s => $o) foreach ($o[$argv[2]] ?? [] as $n => $old) if (!isset($argv[3]) || $argv[3] === $old) echo "$argv[2]::$old() -> $s::$n()\n";' <component>/compat/map.php ConfigboxCurrencyHelper

# One method:
php -r '…the same…' <component>/compat/map.php ConfigboxTaxTreatment normalizeVatId
```

```
ConfigboxTaxTreatment::normalizeVatId() -> Rovexo\CbxCore\Pricing\Tax\VatIdFormat::normalize()
```

No output means: the class does not forward (`KRequest` is not moved; `KText` and `KenedoModel` are aliases:
lookup 2), or the method name is wrong. To see the forwarding line itself, open the old class: it is one
line per method.

```bash
grep -n "function normalizeVatId" -A3 <component>/helpers/taxtreatment.php
```

**Lookup 2: an old class name.** Any letter case.

```bash
php -r '$m = require $argv[1]; echo $m["aliases"][strtolower($argv[2])] ?? "no moved class has this old name", "\n";' <component>/compat/map.php ConfigboxModelProducts
```

```
Rovexo\CbxCore\Catalog\Models\ProductsModel
```

`KenedoPropertyDropdown` gives `Rovexo\CbxCore\Framework\Properties\Types\DropdownProperty`. "no moved class
has this old name" means one of: a static class that forwards (lookup 1), a class that did not move
(`KRequest`, `KSession`, `KenedoPlatform`, `KenedoDatabase`, question type classes), a class of the store, or a
typo.

**The path rule.** A class's file is its name: `Rovexo\CbxCore\Catalog\Models\ProductsModel` is
`<component>/src/Catalog/Models/ProductsModel.php`. A store's class `CbxCustom\Catalog\Models\ProductsModel`
is `<customization folder>/src/Catalog/Models/ProductsModel.php`.

**Lookup 3: a short name.** The kind is `controller`, `model` or `view`.

```bash
php -r '$m = require $argv[1]; echo $m["slugs"][$argv[2]][$argv[3]] ?? "not in the list", "\n";' <component>/compat/mvc-map.php controller admincountries
```

```
Rovexo\CbxCore\Store\Controllers\Admin\CountriesController
```

**Lookup 4: the old name of a class.**

```bash
php -r '$m = require $argv[1]; echo implode(", ", $m["legacyNames"][ltrim($argv[2], "\\")] ?? ["no old name"]), "\n";' <component>/compat/map.php 'Rovexo\CbxCore\Store\Controllers\Admin\CountriesController'
```

```
ConfigboxControllerAdmincountries
```

In running code: `\Rovexo\CbxCore\Framework\Compat\OldNames::of($objectOrClassName)`. The other way round,
today's name for a name of any version: `\Rovexo\CbxCore\Framework\Compat\NewNames::of($name)`.

**Lookup 5: a table.** Without the prefix and without `#__`.

```bash
php -r '$t = require $argv[1]; echo $t[$argv[2]] ?? "not a table of the component: it keeps its name", "\n";' <component>/compat/table-names.php cbcheckout_order_records
```

```
cbx_classic_order_records
```

**Everything at once**, for reading: a checkout of the component's repository has
`docs/internal/modernization/old-and-new-names.md`, a table of every old name, its new name and how the old
one keeps working (2,200 lines; not in a release). `grep -n 'ConfigboxModelProducts' <that file>`.

<a id="list-a-service"></a>
### List what a service offers

A service's path is its class name: `Rovexo\CbxCore\Pricing\Tax\VatIdFormat` is
`src/Pricing/Tax/VatIdFormat.php`.

```bash
grep -nE "^\s+(public|protected) (static )?function|^\s+(public|protected) const" <component>/src/Pricing/Tax/VatIdFormat.php
ls <component>/src/Pricing/Tax/                    # the neighbours
grep -rn "VatIdFormat" <component>/src --include='*.php' -l   # who asks it
```

Each service has a class comment that says what it does and which events it fires. The services by
area, with what a store would replace them for: [Service classes](com_configbox_service_classes.md), section 3.

<a id="greps"></a>
### The greps for what the check cannot see

Run them in the customization folder. `OLD` is the list of forwarding classes, made from the map:

```bash
OLD=$(php -r '$m = require $argv[1]; $c = []; foreach ($m["facades"] as $olds) { $c += array_flip(array_keys($olds)); } echo implode("|", array_keys($c));' <component>/compat/map.php)
```

| # | Finds | Command | If it hits |
|---|---|---|---|
| 1 | Classes that extend a moved static class | `grep -rnE --include='*.php' "extends +($OLD)\b" .` | [r-subclass](#r-subclass): a method the subclass **overrides** to change what the component does. (Its calls of gone methods are the check's: `method.gone`, `method.gone-inherited`) |
| 2 | Reflection and bound closures the check cannot read | `grep -rnE --include='*.php' 'Reflection(Class\|Property\|Method\|Object)\|Closure::bind\|->bindTo\(' .` | [r-reflection](#r-reflection), when the class or the member is named by a variable, or a closure is bound to one of `$OLD`. (Names written as texts are the check's: `reflection.gone`) |
| 4 | Catch-alls around a call that redirects further down | `grep -rnE --include='*.php' 'catch *\( *\\?(Throwable\|Error)\b' .` | [r-task-end](#r-task-end), when a method the block calls can redirect. (A redirect written in the block itself is the check's: `catch.task-end`.) A large folder has hundreds of hits: [r-task-end](#r-task-end), "Narrowing grep 4", says how to get from them to the few that count |
| 5 | The form token in an address | `grep -rnE --include='*.php' --include='*.js' 'cb_form_token=' .` | [bc-form-token](cbx_services_breaking_changes.md#bc-form-token) |
| 7 | Inline scripts that call `cbrequire` | `grep -rn --include='*.php' 'cbrequire' .` | [r-script-amd](#r-script-amd) |
| 8 | Workarounds for fixed bugs | the greps in [bc-fixed-answers](cbx_services_breaking_changes.md#bc-fixed-answers) | Drop the workaround |
| 9 | Names of new controller methods | `grep -rnE --include='*.php' 'function +(takeRedirect\|executeTask\|playOutResponse\|getResponses)\(' controllers` | [r-controller](#r-controller) |
| 10 | Written-out table prefixes outside a statement | `grep -rnE --include='*.php' "[^#_a-zA-Z0-9][a-z0-9]+_(configbox\|cbcheckout)_[a-z]" .` | [r-sql](#r-sql), for a table name that stands alone in a text (`tableExists('jos_configbox_products')`) or is put together from pieces. (A name inside a statement is the check's: `sql.prefix`) |
| 11 | Foreign keys and indexes dropped by a written-out name | `grep -rnE --include='*.php' 'DROP +(FOREIGN KEY\|INDEX\|KEY) ' .` | [r-sql](#r-sql) |
| 12 | The name of a framework class read as a text | `grep -rnE --include='*.php' "get_class\(\|get_parent_class\(\|get_called_class\(\|->getShortName\(\)\|getDeclaringClass\(\)\|\['class'\]" .` | [r-framework-names](#r-framework-names), when the class asked is one of the framework's |
| 13 | A removed class file of the component whose name is put together at run time | `grep -rnE --include='*.php' "(controllers\|models)/['\"]? *\. *[$]\|views/['\"]? *\. *[$]\|external/kenedo/(classes\|helpers\|properties)/['\"]? *\. *[$]" .` | [r-core-path](#r-core-path), when the path leads into the component's folder |
| 14 | Lists of the component's classes made from its folders | `grep -rnE --include='*.php' "(glob\|scandir\|opendir\|DirectoryIterator\|FilesystemIterator)\(.*(controllers\|models\|views\|external/kenedo)" .` | [r-core-path](#r-core-path): the folders hold no moved class any more. A list of the store's **own** folder (`glob($customizationDir.'/models/*.php')`) is fine. The check reports such a list (`path.list`) where the folder is named in the call or in the variable it gets; PHP says nothing: `glob()` of a folder that is gone answers an empty list, and the code goes on with the store's own classes only |
| 15 | Tasks of the store's controllers that the request guard holds to a POST with the form token. **Only for a store that comes from CBX 3, or from CBX 4 before about update 3.8.265** ([Where the store comes from](#where-from)) | `--rule task.guard` of the check, or the two commands in [r-task-guard](#r-task-guard) | [r-task-guard](#r-task-guard), for each task that something other than `configbox/server` calls |
| 16 | A table's old name put together at run time, which a search for whole names passes over | `grep -rnE --include='*.php' "#__(configbox\|cbcheckout)_['\"{$]" .` | [r-sql](#r-sql). In a statement it is translated and goes on working; write `#__cbx_` in front, after a look into `compat/table-names.php` for each name it can become (some changed more than the first word). The [log](#old-style-log) names each such line when it runs |

The numbers are fixed: the recipes name them. Greps 3 and 6 are no longer needed, and 1, 2, 4, 10,
14 and 15 have less to find, because the check has rules for them now:

| Was | Is now | What is left for the grep |
|---|---|---|
| Grep 1, for calls of gone protected methods | `method.gone-inherited` (and `method.gone` for `parent::`) | Overridden methods |
| Grep 2, for reflection | `reflection.gone` | Names in variables, bound closures |
| Grep 3, static properties of moved classes in templates | `property.gone`: templates are read | Nothing |
| Grep 4, catch-alls in templates and libraries | `catch.task-end`: templates and the folder's libraries are read | Redirects inside called methods |
| Grep 6, globals of the loader and the libraries | `script.global` | Nothing |
| Grep 10, written-out table prefixes | `sql.prefix` | Names outside a statement |
| Grep 14, lists made from the component's folders | `path.list` | A folder name that comes from a function or a property |
| Grep 15, tasks the request guard holds | `task.guard` | An own `store()`, `delete()` … that another system calls: the component's class has these tasks too, so the check leaves them out |

In `grep -E` patterns inside a table the `|` is written `\|` only for the table's sake: type a plain `|`.

<a id="old-style-log"></a>
### Find what is still old-style: the log

The check reads the folder. The log says what **ran**: the component writes a line when code of the store
uses a table name from before the rename, asks for a class by its old name, or has a file of the old
kind loaded. All of it keeps working, so none of the lines is an error. They are a list of what you can turn
when you want to, with the place and the new name.

**Where.** `configbox_deprecated.log` in the folder `configbox/` of the host's log folder (Joomla: `$log_path`
in `configuration.php`, often `administrator/logs`; WordPress: `wp-content/uploads/cb-logs`). The file has
other lines as well; the ones meant here begin with `Old style:`.

```bash
grep 'Old style:' <log folder>/configbox/configbox_deprecated.log
# Each place once, without time and id:
grep -h 'Old style:' <log folder>/configbox/configbox_deprecated*.log | sed -E 's/^.*(Old style:)/\1/' | sort -u
```

**What a line looks like.** Time, `deprecated`, the line's id, who wrote it, then the text: what was used,
the file and the line of your code, what to write now, and the section of this guide.

| Kind | Written when | Recipe |
|---|---|---|
| Table name | A statement that names `#__configbox_products` goes through the component's database class | [r-sql](#r-sql) |
| Class name | A file of the folder is the first of the request to ask for a class by its old name: `new ConfigboxModelProduct()`, `extends ConfigboxViewQuestion`, `class_exists('ConfigboxModelProduct')` | [Look up an old name](#look-up-an-old-name) |
| Class file | `controllers/<name>.php`, `models/<name>.php` or `views/<name>/view.html.php` of the folder is loaded | [r-mvc-new](#r-mvc-new) for a class of your own, [r-mvc-override](#r-mvc-override) for a file at the place of a class of the component |
| Model name | `KenedoModel::getModel('ConfigboxModelAdminquestions')`: the prefix Admin is gone since CBX 4. Code outside the folder is named too (a plugin, a module of the host) | [Look up an old name](#look-up-an-old-name) |
| File name | `model_property_customization/adminquestions.php` is read for the model `questions` | [r-model-properties](#r-model-properties) |

```
2026-12-26 14:03:11	deprecated	k3v9x0a2bq	Rovexo\CbxCore\Framework\Compat\OldStyleUse->writeLine (Line 350)	Old style: table name #__configbox_products in a statement, at /var/www/html/components/com_configbox/data/customization/observers/prices.php, line 15. Now: #__cbx_products. It keeps working. Guide: docs/customization/cbx_upgrade_to_services.md#r-sql
2026-12-26 14:03:11	deprecated	p0c4m7t1zs	Rovexo\CbxCore\Framework\Compat\OldStyleUse->writeLine (Line 350)	Old style: class name ConfigboxModelProduct, at /var/www/html/components/com_configbox/data/customization/observers/prices.php, line 10. Now: Rovexo\CbxCore\Catalog\Models\ProductModel. It keeps working. Guide: docs/customization/cbx_upgrade_to_services.md#look-up-an-old-name
2026-12-26 14:03:11	deprecated	h8d2w5r6ny	Rovexo\CbxCore\Framework\Compat\OldStyleUse->writeLine (Line 350)	Old style: controller class ConfigboxControllerStock from a class file of the old kind, at /var/www/html/components/com_configbox/data/customization/controllers/stock.php, line 6. Now: a class under CbxCustom\ in src/<Area>/Controllers/ of the customization folder. It keeps working. Guide: docs/customization/cbx_upgrade_to_services.md#r-mvc-new
```

A class file at the place of a class of the component (`controllers/cart.php`) is told the class to write:
`Now: the class CbxCustom\Sales\Controllers\CartController in src/ of the customization folder, which extends
Rovexo\CbxCore\Sales\Controllers\CartController`.

**One line per place and day.** A place is what was used, the file and the line. The same place is written
again on the next day (UTC), so a log from one day is the whole list of that day, and a place you turned
stops showing. The lines are written at the end of the request, never in the middle of a statement. To have
every place written again today, delete `cbx_old_style_use_seen.txt` in the same folder.

**What an empty log says.** No line with `Old style:` after a day of traffic and a run of your tests means:

- no statement of the store with an old table name went through the component's database class, and
- no class file of the old kind was loaded from the folder,

in the pages and tasks that ran. It does **not** say that the folder has no old class name:

- A class name is seen only when your file is the first of the request to ask for the class. Once the class
  is loaded the old name is an alias that PHP answers itself. `KenedoModel`, `KText` and the framework's other
  names are loaded before your code runs and almost never show (they need no change:
  [r-framework-names](#r-framework-names)).
- A name handed to a factory (`KenedoModel::getModel('ConfigboxModelProduct')`) is asked for by the component.
- The old static names (`ConfigboxTaxTreatment::normalizeVatId()`) are classes of their own and never show.
- Code that did not run did not write: a task nobody called, a branch for a case that did not come up.
- Nothing is written while update scripts run, and nothing on a database that still has the old table names
  (before update script `3.8.800` ran).
- SQL that goes another way than the component's database class (the host's database object, PDO, a file) is
  not translated and not seen. It needs the new names today: [r-sql](#r-sql).

Files of yours **outside** the folder that send a statement through the component's database class (a plugin,
a module, a script with the component loaded) get lines as well, with their own place
([Store code outside the customization folder](#outside-the-folder)).

**The same, without running anything.** The check and two greps find statically what the log finds at run
time, and what it cannot see:

```bash
# Old static names (a note each; nothing to do) and class files at the place of a class of the component:
php build/customization-check.php <customization folder> --rule name.old,override.shadow,extends.moved
# Old table names behind the placeholder (the log's "table name"):
grep -rnE --include='*.php' '#__(configbox|cbcheckout)_' <customization folder>
# Class files of the old kind (the log's "class file"):
ls <customization folder>/controllers <customization folder>/models <customization folder>/views 2>/dev/null
```

The check has no rule for an old table name behind `#__` (it is translated, so it is no finding); the grep is
the static answer. Written-out prefixes are the check's (`sql.prefix`).

**For your own tools.** `Cbx::get(\Rovexo\CbxCore\Framework\Compat\OldStyleUse::class)->getSeen()` gives what
this request saw so far, as a list of `kind`, `what`, `instead`, `file`, `line`, `guide` and `logged` - also for
places that were written earlier today. A test of yours can run a task and assert that the list is empty. To
change the text, the place the lines go to, or what counts as the store's code, replace the service with
`CbxCustom\Framework\Compat\OldStyleUse` ([r-new-class](#r-new-class)); the technical side is in
[Logging, §5](../technical/com_configbox_logging.md).

---

<a id="decision-procedure"></a>
## Decision procedure per file

For each file of the folder, in this order:

1. **Has the check a finding with severity `error` for it?** Fix it with the recipe of its code. Stop only
   when the check shows no error.
2. **Has it a `warning`?** Read the recipe. Change the code, or decide that the case cannot happen and
   write down why.
3. **Has one of the [greps](#greps) a hit in it?** Read the recipe.
4. **Is the file under `system_overrides/` and declares a class?** [r-copy](#r-copy), also without a
   warning: a copy has to be compared with the component after every update.
5. **Nothing of the above?** Leave the file alone.

By kind of file:

| File | Usually |
|---|---|
| `views/*/tmpl/*.php`, `templates/*` | No change. [r-template](#r-template) |
| `views/*/view.html.php`, `controllers/*.php`, `models/*.php` | No change. [r-controller](#r-controller) |
| `model_property_customization/*.php`, `properties/*.php` | No change. [r-model-properties](#r-model-properties) |
| `question_types/`, `calc_term_types/`, `rule_condition_types/` and other kinds | No change. [r-kinds](#r-kinds) |
| `custom_observers/*.php`, `system_overrides/Observer*.php` | No change. [r-observer](#r-observer) |
| `updates/*.php` | No change. They are checked for gone classes and methods |
| `system_overrides/<a class of the component>.php` | [r-copy](#r-copy) |
| `system_overrides/<functions>.php` | No change, unless `cbGetCustomRequirePaths()`: [r-script-replace](#r-script-replace) |
| `assets/javascript/*.js` | No change unless a `script.*` finding. [r-script-amd](#r-script-amd) |
| `src/**/*.php` | [r-constructor](#r-constructor) and the declaration codes |

---

## Recipes

<a id="r-static-call"></a>
### r-static-call — A call of an old static name

**Nothing to do.** `ConfigboxCurrencyHelper::getFormatted(12.5)` works, and a store's replacement of the
service reaches it. The check's note `name.old` ("… still works; it is `PriceFormatter::format()` now") is
this case: it informs, it does not ask for a change.

Use the service in **new** code, or when you need its typed answer:

```php
// Before (still fine)
$vatId = ConfigboxTaxTreatment::normalizeVatId($input);

// After (new code)
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\Tax\VatIdFormat;

$vatId = Cbx::get(VatIdFormat::class)->normalize((string) $input);
```

Rules when you do rewrite:

- **Cast.** A service takes typed values: `(int) $row->id`, `(float) $row->price`, `(string) $text`. The
  old name casts for you.
- **The answer can differ in type.** `ConfigboxCurrencyHelper::getCurrency()` gives the record it always
  gave; `CurrencyContext::get()` gives a `Currency` object whose `$record` is that record. Read the
  service's method before you swap.
- In a class of your own, name the service in the constructor instead of calling `Cbx::get()`:
  [r-new-class](#r-new-class).
- `use` lines work in any PHP file, also one without a namespace (a template, a controller).

Verify: the page that runs the code shows the same value as before.

<a id="r-task-end"></a>
### r-task-end — A redirect inside `catch (Throwable)`

Code `catch.task-end`. On every platform a redirect inside a task throws `TaskEnded`, which is an `Error`. A
catch-all around it takes the redirect.

```php
// Before
try {
    $model->store($data);
    $this->setRedirect($url);
    $this->redirect();
} catch (Throwable $e) {
    KLog::log($e->getMessage(), 'error');
}

// After, variant 1: hand the end of the task on
try {
    $model->store($data);
    $this->setRedirect($url);
    $this->redirect();
} catch (\Rovexo\CbxCore\Framework\Http\TaskEnded $ended) {
    throw $ended;
} catch (Throwable $e) {
    KLog::log($e->getMessage(), 'error');
}

// After, variant 2: redirect after the block (also runs on a CBX from before the change)
$redirectTo = null;
try {
    $model->store($data);
    $redirectTo = $url;
} catch (Throwable $e) {
    KLog::log($e->getMessage(), 'error');
}
if ($redirectTo !== null) {
    $this->setRedirect($redirectTo);
    $this->redirect();
}
```

`catch (Exception $e)` needs no change. The check reads templates and the folder's own libraries too. It
does not see a redirect inside a method that the `try` block calls: for each catch-all of grep 4, follow
the calls in the block.

**Narrowing grep 4.** A large folder has hundreds of catch-alls (282 in one real folder), nearly all around
calls to other systems and imports. Do not read them one by one. Start from the other end:

1. List every line of the folder that ends a task the CBX way. There are few (8 in that folder):

   ```bash
   grep -rnE --include='*.php' "(->|::)(redirect|endRequest|finishResponse|endTask)\(" . | grep -v '/vendor/'
   ```

2. For each hit, look at the method it is in and at the methods that call that method. A catch-all counts
   only if the line, or a call that leads to it, stands inside its `try`. A hit with no `try` around it and no
   caller that wraps it needs nothing.
3. These do **not** count, whatever stands around them: the host's own redirect
   (`\Joomla\CMS\Factory::getApplication()->redirect()`, `wp_redirect()`: not CBX, it ends the process as
   always), your own `exit` and `die`, and an `endRequest()` in an observer of `onConfigboxInitialized` (no
   task runs yet).
4. What steps 1 to 3 cannot show is a catch-all around a call of a **component** method that redirects
   (`ConfigboxUserHelper::…` sign-in helpers inside a `try`, for example). The log shows it when it happens:
   after the browser run of step 7, look for the warning

   ```bash
   grep -rn "a catch block took the TaskEnded" <the site's log folder>/configbox/
   ```

   It names the task. No line: no catch-all took an end of a task in what you ran.

Verify: no `catch.task-end` in the check; the browser arrives at the target page; the grep of point 4 finds
nothing.

<a id="r-task-guard"></a>
### r-task-guard — A task that changes something answers only a POST with the form token

**Only for a store that comes from CBX 3, or from CBX 4 before about update 3.8.265**
([Where the store comes from](#where-from)). The check lists the
tasks (`task.guard`, a note per controller); who calls them it cannot know. The full description: [Tasks and responses](com_configbox_tasks_and_responses.md), §13.

Before a task runs, the controller asks for its guard. A task is held to `GUARD_FORM` (a POST
that carries the session's form token) when it is a generic record task that writes (`store`, `apply`,
`delete`, `copy`, `publish` …) **or its name starts with one of 82 verbs** (`add`, `create`, `import`, `revoke`,
`run`, `send`, `set`, `start`, `store`, `submit`, `sync`, `update` … the full list is in §13). Every other
task has `GUARD_NONE`. A refused request gets `405` (not a POST) or `403` (no valid token), and a line in
the log `configbox_authorization.log`.

**1. List the tasks of the folder the guard holds**: `php <component>/build/customization-check.php <folder>
--rule task.guard`. It leaves out what `getTaskGuards()` declares already, so the list gets shorter as you work. By
hand, with the component's own list of verbs (this also shows an own `store()` or `delete()`):

```bash
VERBS=$(sed -n '/const STATE_CHANGING_VERBS/,/);/p' <component>/src/Framework/Mvc/Controller.php | grep -oE "'[a-z]+'" | tr -d "'" | paste -sd'|' -)
grep -rnE "^[[:space:]]*(public +)?function +(($VERBS)([A-Z_][A-Za-z0-9_]*)?|ajax(Delete|Remove|Publish|Unpublish)) *\(" controllers
grep -rlE "function +(getTaskGuards|getRequestGuard)" controllers      # controllers that declare guards already
```

(93 tasks in 49 controllers in one real folder. A JavaScript function inside a PHP text may show up as a
false hit.)

**2. For each task, find who calls it** (`grep -rn "<taskName>" assets templates views ../../.. --include='*.js' --include='*.php'`)
and sort it into one of four kinds:

| Who calls the task | What happens now | Do |
|---|---|---|
| A script through `configbox/server` (`server.makeRequest()`, `server.request()`, `server.injectHtml()`), `cbj.ajax()` / `cbj.post()` / `.load(url, data)` with a POST, or a form on a CBX page | Works: the token is sent as the header `X-CB-Form-Token`, and `main.js` puts the field into the page's POST forms | Nothing |
| A script with `fetch()` or `new XMLHttpRequest()` | `403 FORM_TOKEN_INVALID`; a GET gets `405` | Send a POST with the header (below) |
| A link, a redirect or an address somebody opens (`<a href="…task=removeItem…">`, a link in an e-mail, a scheduler that opens a URL) | `405`, or for a page load the message "This can only be done with a button on the page" | A `<form method="post">` with `<?php echo ConfigboxFormTokenHelper::getHiddenField();?>`. For an address another system opens: the next row |
| **Another system**: a webhook of a CRM or payment provider, an OAuth or API endpoint of the store, a test harness, a cron job that opens a URL | `403` or `405`. **The endpoint is dead and nothing in the store says so** until the other system complains | Declare the task unguarded and keep proving the caller in the task itself (below) |

Before and after, a script that sends its own request:

```js
// Before
fetch(module.getUrlStart());                                   // a GET to task=startSheetGeneration

// After
fetch(module.getUrlStart(), {
	method: 'POST',
	headers: {'X-CB-Form-Token': server.config.formToken || ''}   // server: the module 'configbox/server'
});

// XMLHttpRequest: after xhr.open('post', …)
xhr.setRequestHeader('X-CB-Form-Token', server.config.formToken || '');
```

Before and after, a task another system calls. It must check its caller itself (a shared secret compared
with `hash_equals()`, a signature, client credentials, a bearer token); if it does not, add that first.

```php
// Before: nothing declared. The webhook's POST has no form token: 403.
class ConfigboxControllerMyCrm extends KenedoController {

	function updateQuote() {
		if (!$this->isAuthorized()) { http_response_code(401); return; }   // checks the webhook's credentials
		// …
	}

}

// After
class ConfigboxControllerMyCrm extends KenedoController {

	/**
	 * updateQuote() is posted by the CRM's webhook and cannot carry a form token; isAuthorized() checks the
	 * webhook's credentials.
	 */
	protected function getTaskGuards() {
		return array('updateQuote' => self::GUARD_NONE) + parent::getTaskGuards();
	}

	// …
}
```

The same file runs on an older component too. A task that only **reads**
and is named with a verb (`setupInfo`, `runReport` as a download link) gets `GUARD_NONE` the same way, or a
new name. Never declare `GUARD_NONE` for a task that changes something on the word of a signed-in browser
alone: that is what the guard is for. `GUARD_API` (a POST with the token, or a POST that no browser sent from
another site) is for tasks of the store that API clients with a cookie jar call.

**3. The component's own tasks that the folder calls** follow the same rule: a template link to
`task=removeCartPosition`, `copyCartPosition`, `checkoutCart`, `removeOrder`, an admin `task=delete` link, a
GET to `configuratorpage/makeSelection`. The table in the CBX 4 log's entry "Tasks that change something
answer a POST with the form token only" lists them.

```bash
grep -rnE --include='*.php' --include='*.js' "task=(remove|copy|delete|store|set|add|checkout|send|create)[A-Za-z]*" templates views assets
```

**4. Tests of the store** that post to a task with a bare HTTP client (`page.request.post()` in Playwright,
`curl`) get `403` too: read the token once (`input[name=cb_form_token]` on any CBX page of the same session,
or `meta.formToken` of the 403 answer) and send it as the header `X-CB-Form-Token`.

Verify: run every page and every outside caller once (the webhook's test delivery, the API client, the cron
job's URL), then read the refusals. An empty result means nothing was refused:

```bash
grep -c . <the site's log folder>/configbox/configbox_authorization.log
```

<a id="r-script-amd"></a>
### r-script-amd — Own scripts in the AMD format

**Nothing to do.** A script of the folder that starts with `define([...], function () { … })` is loaded by
RequireJS, which `main.js` fetches when the first such script is asked for. It gets the same objects as
the component's ES modules.

Check three things:

1. An **inline script in a template** that calls `cbrequire(…)` at once can run before `main.js`. Wrap it:

   ```html
   <script>
   document.addEventListener('cbx:view-ready', function () {
       cbrequire(['cbj', 'configbox/custom/widgets/gallery'], function (cbj, gallery) { gallery.init(cbj(document)); });
   });
   </script>
   ```

   Better: name the call in the view's `getJsInitCallsOnce()` or `getJsInitCallsEach()` as
   `'configbox/custom/widgets/gallery::init'`, and have no inline script.
2. The script does not read `window.jQuery`, `window.bootstrap` or `window.define`. It lists `'cbj'` and
   `'bootstrap'` in its `define()`. The check notes each file that reads one: code `script.global`.
3. Bootstrap 5 events are native: `element.addEventListener('hidden.bs.modal', …)`, not `cbj(…).on()`.

Converting to ES modules is optional. The check says how many scripts of the folder are in the AMD
format (code `script.amd`, one note); `grep -rlE '(^|[^.[:alnum:]_])define\(' --include='*.js' .` lists
them. In a checkout of the component:

```bash
node build/amd-to-esm.mjs <file or folder>           # says what it would do
node build/amd-to-esm.mjs --write <file or folder>   # does it
```

```js
// AMD (keeps working)
define(['cbj', 'configbox/configurator'], function (cbj, configurator) {
    return { init: function (view) { /* … */ } };
});

// ES module
import cbj from 'cbj';
import configurator from 'configbox/configurator';

export default {
    init(view) { /* … */ }
};
```

An ES module is in strict mode, cannot `import` an AMD module (use `cbrequire` or `cbimport` where it
needs one) and must not use syntax newer than ES2021.

Verify: load each page that uses the script with the browser console open.

<a id="r-script-ui"></a>
### r-script-ui — A script that uses jQuery UI

Code `script.needs-ui`.

```js
// Before: worked while a core script loaded jQuery UI first
define(['cbj'], function (cbj) {
    cbj('.my-list').sortable();
});

// After
define(['cbj', 'cbj.ui'], function (cbj) {
    cbj('.my-list').sortable();
});
```

Or use the component's own modules and need no jQuery UI: `configbox/sortable`, `configbox/dragdrop`,
`configbox/calendar`, `configbox/colorpicker` ([Assets and modules](com_configbox_assets_and_amd.md), §3).

The date question's calendar is not jQuery UI's datepicker any more. Change its options with the event
`cbx:calendar-options` or `calendar.setLimits()` of the module `configbox/calendar`.

Verify: no `script.needs-ui`; use the widget in the browser.

<a id="r-script-replace"></a>
### r-script-replace — A script or library replaced or removed

| Code | Before | After |
|---|---|---|
| `script.gone` for `cbj.colorbox`, `cbj.spectrum`, `cbj.dragtable`, `cbj.touchpunch`, `codemirror` | The component brought the library | Use the component's module (`configbox/colorpicker`, `configbox/sortable`), or put the library into `assets/javascript/vendor/` and map it with `cbGetCustomRequirePaths()` (AMD or plain) or `cbGetCustomScriptModules()` (ES module) |
| `script.replaces-module` | `cbGetCustomRequirePaths()` returned `'configbox/tilelayout' => …` | Write the replacement as an ES module with the same default export and return it from `cbGetCustomScriptModules()`: name → full URL **with** `.js` |
| `script.loader-internals` | `requirejs.s.contexts.CB`, `cbrequire.undef()`, `#cb-require-tag` | `cbrequire.defined('name')`; settings from the `config` of the module `configbox/server` |

```php
// system_overrides/cbGetCustomScriptModules.php
function cbGetCustomScriptModules() {
    return array(
        'configbox/tilelayout' => KenedoPlatform::p()->getUrlCustomizationAssets().'/javascript/tilelayout.js',
    );
}
```

Prefer a module's events and hooks over replacing it: a replaced module misses what later versions add.

Verify: no `script.*` finding; the page works with the console open.

<a id="r-package"></a>
### r-package — A PHP package the component no longer brings

Codes `package.gone`, `package.own`. Affected: PhpSpreadsheet, ZipStream, `markbaker/complex`,
`markbaker/matrix`, `psr/simple-cache`, `composer/pcre`.

To **read** a spreadsheet, use the component's reader and need no package:

```php
// Before
$sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->toArray();

// After
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Spreadsheet\SpreadsheetReader;

$rows = Cbx::get(SpreadsheetReader::class)->read($path, $originalFileName);
```

To **write** one, or for anything else of the package, bring it yourself:

```bash
cd <customization folder> && composer require phpoffice/phpspreadsheet
```

and load the autoloader before the first use, for every request, in an observer:

```php
// custom_observers/Packages.php (or system_overrides/ObserverPackages.php, as the folder does it)
class ObserverPackages {
    function onConfigboxInitialized() {
        require_once KenedoPlatform::p()->getDirCustomization().'/vendor/autoload.php';
    }
}
```

Verify: no `package.gone`; run the import or export.

<a id="r-template"></a>
### r-template — Template overrides

**Nothing to do** for the mechanism: a copy of a template in the customization folder is found first, and
`$this->renderView('part')` looks there first too.

The check reads templates like any other PHP file of the folder: a class, a static method or a static
property that is gone is reported with the template's path and line (`class.gone`, `method.gone`,
`property.gone`; `ConfigboxUserHelper::$users` in a template stops the page), and so are a catch-all
around a redirect and an inline script that reads a global.

One thing it does not report:

1. An override of `views/adminlicense/tmpl/notices.php`: inside it `self::` is no longer
   `ConfigboxLicense`. Write the class name.

A template copied from an older version of the component can lag behind its original for reasons that
have nothing to do with services. Compare it with the component's template when the page looks wrong.

Verify: open each overridden page once, signed in and signed out, with PHP errors logged.

Guide: [Overriding views and templates](com_configbox_overriding_views_and_templates.md).

<a id="r-model-properties"></a>
### r-model-properties — Model property customizations and own property types

**Nothing to do, with one exception below.** `model_property_customization/<model>.php` and `properties/` work as before. The file
name is the model's short name (`products.php`), which did not change with the move of the models. A
`'modelClass' => 'ConfigboxModelProducts'` in a definition is as it was. The shipped property types moved and
keep their old names: a type of yours that extends one, or takes the place of one, works as before
([r-framework-names](#r-framework-names)).

**One thing to do, where it applies:** a file in `properties/` that begins with `require_once` of the parent
type's file (`…/external/kenedo/properties/dropdown.php`). That file is gone and the line stops the request.
Delete the line ([r-core-path](#r-core-path)).

A model asked under a name with `Admin` (`KenedoModel::getModel('ConfigboxModelAdminproducts')`, or
`'modelClass' => 'ConfigboxModelAdmincalculations'` in a definition) is served under the name without it. The
check notes it as `name.old`. Rename when you touch the file.

**A group of the store's own belongs at positions from 5000000 up.** A form sorts its fields by `positionForm`, and a
group takes in everything between its start and its end. The component puts nothing at 5000000 or above, in any form,
now or later; anywhere below, the next version may open a group around yours. Move the start, the fields and the end
together. The check finds such a group (`form.group`). A single field that you want inside a group of the component
stays where it is.

A file `model_property_customization/admin<name>.php` is read for the model `<name>`. To turn it, move its function
into `<name>.php` and name it `customPropertyDefinitions<Name>()`: file and function change together, because a
function under another name is passed over without a word. If `<name>.php` is there already only to include the old
file and pass its definitions on, the new file takes its place, and the old one goes.

Guide: [Extending stock models](com_configbox_extending_stock_models.md),
[Custom properties](com_configbox_custom_properties.md).

<a id="r-kinds"></a>
### r-kinds — Own question types, calculation terms, rule conditions and other kinds

**Nothing to do.** The base classes and registries did not move: question types, calculation term types,
rule condition types, materials row kinds, payment connectors, VAT ID providers, geolocation providers,
setup steps, custom tools of the assistant.

One finding is common: `copy` for a question type class of the component that the folder has copied
(for example `ConfigboxQuestionRadiobuttons`) and that lacks a method the component gained. Add the
method from the component's class, or better extend the component's class under a name of your own
instead of copying it.

Guides: [Custom question types](com_configbox_custom_question_types.md),
[calculation terms](com_configbox_custom_calc_term_types.md),
[rule conditions](com_configbox_custom_rule_conditions.md),
[materials row kinds](com_configbox_custom_bom_row_kinds.md),
[payment connectors](com_configbox_payment_connectors.md).

<a id="r-observer"></a>
### r-observer — Observers and events

**Nothing to do.** Event names and argument lists are unchanged; services fire the same events the static
classes fired.

Read one table: [bc-observer-values](cbx_services_breaking_changes.md#bc-observer-values). It lists the
few events whose argument has another type now (an action as text, a deadline as text), and what an
observer may leave.

An observer stays the first choice. Replace a service only when no event is at the place you need.

Guide: [Events and observers](com_configbox_events_and_observers.md).

<a id="r-sql"></a>
### r-sql — Own SQL

**Nothing to do** for existing statements through `KenedoPlatform::getDb()`.

```php
$db = KenedoPlatform::getDb();
$db->setQuery("SELECT `title` FROM `#__configbox_products` WHERE `id` = ".intval($id));
$title = $db->loadResult();
```

**The tables are renamed.** Update script `3.8.800` renames `configbox_…` and `cbcheckout_…` to `cbx_…`
(`#__configbox_products` is `#__cbx_products` now; the pairs are in `compat/table-names.php`). The statement
above keeps working: the database class translates an old name to the one the database has, through all of
4.x. What is not translated, and what to do about a view, a trigger or a table of your own:
[bc-table-names](cbx_services_breaking_changes.md#bc-table-names). In short:

| Works with the old names | Does not |
|---|---|
| `#__configbox_…` in a statement through `KenedoPlatform::getDb()` or the `Database` interface | SQL through the host's database object, cron jobs, reports, backup lists |
| A written-out prefix, bare or in backticks (`FROM jos_configbox_products`, `` JOIN `jos_configbox_pages` ``) | An empty prefix and a name without `#__` |
| `ConfigboxUpdateHelper::tableExists()`, `tableFieldExists()`, `keyExists()`, `getFkConstraintName()` | A written-out prefix inside a quoted text (`'…'` or `"…"`; backticks are not quotes here), unless the text is exactly one table's name; patterns (`LIKE 'jos_configbox_%'`); bound table names |

New code writes the new names. Existing statements can stay.

**A written-out prefix** (code `sql.prefix`):

```php
// Before
$db->setQuery("SELECT `title` FROM jos_configbox_products WHERE `id` = ".intval($id));
if (ConfigboxUpdateHelper::tableExists('jos_configbox_products')) { … }

// After
$db->setQuery("SELECT `title` FROM `#__cbx_products` WHERE `id` = ".intval($id));
if (ConfigboxUpdateHelper::tableExists('#__cbx_products')) { … }
```

**Turning the folder's statements to the new names (optional).** Nothing requires it through 4.x. The
component's list makes the script, longest name first, and the script changes `#__<old name>` where the name
ends there:

```bash
php -r '$t = require $argv[1]; uksort($t, fn ($a, $b) => strlen($b) - strlen($a)); foreach ($t as $old => $new) { echo "s/#__{$old}(?![A-Za-z0-9_])/#__{$new}/g;\n"; }' <component>/compat/table-names.php > /tmp/cbx-tables.pl
cd <customization folder>
grep -rlE --include='*.php' '#__(configbox|cbcheckout)_' . | grep -vE '^\./(updates|vendor|libs/vendor)/' | xargs perl -i -p /tmp/cbx-tables.pl
git diff --stat          # read the diff: only table names changed
```

- It changes statements, the answer of a model's `getTableName()` and comments. All three are fine: a model
  whose `getTableName()` says `#__cbx_…` reads and writes the same table.
- It leaves a table of your own alone (it is not in the list), and names without `#__`.
- **Leave `updates/` alone**: those scripts ran, and they run again as written on a new installation.
- **Do not change table names that are no SQL**: what an observer of `onConfigboxCacheChanges($tables, …)`
  compares `$tables` with (the cache is told the old names, without prefix: `configbox_products`), and keys
  of lists of your own. The script does not touch them, because they have no `#__`.
- What is left with an old name afterwards: `grep -rnE --include='*.php' '(configbox|cbcheckout)_[a-z_]+' . | grep -v '#__cbx_'`.
  Read each hit against the table in [bc-table-names](cbx_services_breaking_changes.md#bc-table-names).

Verify: `php -l` on each changed file; `configbox:migrate --status` says `Table names: cbx_... (<n> tables
renamed)`, where n is at most 125 (fewer on a database that never had some of the tables, more with pairs of
your own: [Run the update](#run-the-update)); open the pages and run the tasks your SQL serves. A task of the
back office runs from the console as one of its users:
`php cli/joomla.php configbox:run-task <controller> <task> --user=<e-mail of a back-office account>`.

Rules:

- Always `#__` for the prefix. Never `jos_configbox_products` or `jos_cbx_products` written out.
  The check notes each statement that does (code `sql.prefix`, a note: bare or in backticks it is translated,
  inside a quoted text mostly not). Replace the prefix with `#__` and run the statement through
  `KenedoPlatform::getDb()`; a statement sent another way (the host's own database object) gets `#__`
  filled in only if that object does it, and no old name translated. Grep 10 finds the names that stand
  outside a statement.
- Never drop or change a foreign key or an index by a written-out name. In an update script ask for the
  name: `ConfigboxUpdateHelper::getFkConstraintName($table, $column)`; guard with `keyExists()`,
  `tableFieldExists()`, `tableExists()`.
- A statement inside code that runs between a service's calls does not disturb the service: the
  interface has no "last query".

New code in a class of `src/` takes the database interface:

```php
use Rovexo\CbxCore\Framework\Database\Database;

public function __construct(protected Database $database)
{
}

public function getTitle(int $productId): ?string
{
    return $this->database->getValue('SELECT `title` FROM `#__cbx_products` WHERE `id` = :id', ['id' => $productId]);
}
```

Every value comes back as text or `null`. A refused statement throws
`Rovexo\CbxCore\Framework\Database\DatabaseException`.

Guide: [The database interface](com_configbox_database_interface.md).

At run time the component names every place that still sends an old table name: one line per place and day
in `configbox_deprecated.log` ([Find what is still old-style: the log](#old-style-log)).

<a id="r-controller"></a>
### r-controller — Own controllers and models

**Nothing to do** for the classes: `KenedoController` and `KenedoModel` moved under a namespace with their
code as it was, their old names are aliases, and the overriding rules hold
([r-framework-names](#r-framework-names)).

The component's **own** controllers, models and view classes moved under the namespace as well (all 544;
`compat/mvc-map.php` lists them). A class of yours that extends one by its old name -
`class ConfigboxViewQuestion_Mytype extends ConfigboxViewQuestion` - goes on working: the old name is an alias
of the class. The check says so once per parent (`extends.moved`, a note). To replace a method of such a
class: [r-mvc-override](#r-mvc-override). Your own classes the new way: [r-mvc-new](#r-mvc-new).

Two greps:

- Grep 9: a controller method named `takeRedirect`, `executeTask`, `playOutResponse` or `getResponses`
  clashes with a new method of `KenedoController`. Rename yours.
- A task that returns a value **and** echoes: the returned response wins and the echo is not sent. Let a
  task do one of the two.

Guide: [Overriding controllers and models](com_configbox_overriding_controllers_and_models.md),
[Tasks and responses](com_configbox_tasks_and_responses.md).

<a id="r-mvc-override"></a>
### r-mvc-override — Replace a method of a controller, a model or a view class of the component

The component's own controllers, models and view classes moved under the namespace:
`ConfigboxModelSalutations` is `Rovexo\CbxCore\Customer\Models\SalutationsModel`,
`ConfigboxControllerAdmincountries` is `Rovexo\CbxCore\Store\Controllers\Admin\CountriesController`,
`ConfigboxViewQuestion` is `Rovexo\CbxCore\Configurator\Views\QuestionView`. The old name is an alias of the
same class and stays. Short names (`salutations`, `admincountries`: in addresses, permissions and template
folders) do not change, and templates stay in `views/<short name>/tmpl/`. The class behind an old name:
[lookup 2](#look-up-an-old-name).

**For each of them**, a method is replaced without copying the class. Write a class with the same
path under `CbxCustom` in the customization folder's `src/`, and let it extend the component's class:

```php
<?php
// <customization folder>/src/Customer/Models/SalutationsModel.php

namespace CbxCustom\Customer\Models;

class SalutationsModel extends \Rovexo\CbxCore\Customer\Models\SalutationsModel
{
	function getPropertyDefinitions() {
		$definitions = parent::getPropertyDefinitions();
		$definitions['gender']['listCellWidth'] = '120px';
		return $definitions;
	}
}
```

`KenedoModel::getModel('ConfigboxModelSalutations')`, `getModel()` with the namespaced name, a request that
names the controller, `KenedoView::getView('ConfigboxViewAdminsalutations')` - every way the component makes the
object gives **your** class. It is one object whatever name it was asked with. Rules:

- The path under `src/` and the class name are the component's, with `CbxCustom` in the place of
  `Rovexo\CbxCore`. The class **must extend** the component's class (by either name), or it is never made
  (check rule `custom.not-subclass`).
- Do not add parameter or return types to an overridden method, and keep `protected` what is `protected`.
- Your class has the short name of the class it stands in for: permissions, addresses and templates are the
  same.
- `new ConfigboxModelSalutations()` and `class X extends ConfigboxModelSalutations` still mean the component's
  class. The stand-in takes effect where the component **makes** the object, which is everywhere it uses one.

**The three classes that moved last** (`ConfigboxModelPaymentMethods`, `ConfigboxViewPaymentresult`,
`ConfigboxControllerCommerce2Order`) follow the same rules as every other one. A copy of one of them in
`system_overrides/` keeps working (it is the class, under both names) and is a `copy` finding of the check
like any other: replace it with a `CbxCustom` class that holds only the method.

**From a copy to a `CbxCustom` class**, when the folder has a copy of a moved controller, model or view in
`system_overrides/` (check rule `copy`):

1. Find what the copy changed: compare it with the component's class,
   `diff <(sed 1,20d system_overrides/ConfigboxModelSalutations.php) <(sed 1,20d <component>/src/Customer/Models/SalutationsModel.php)`
   (the first lines differ by the namespace and the `use` lines).
2. Write the `CbxCustom` class as above, with the changed methods only. In a file with a namespace every
   class name needs a `use` line or a leading backslash: [r-mvc-new](#r-mvc-new), step 3.
3. Delete the copy. Keeping both is the warning `override.both`.

**Verify.** The check shows none of `override.both`, `override.shadow`, `custom.not-subclass`. On the store's
site the command `which-class` of [the order of work](#agent-order), step 7, names your class:

```
ConfigboxModelSalutations is made as CbxCustom\Customer\Models\SalutationsModel (<customization folder>/src/Customer/Models/SalutationsModel.php)
```

Without your class, or with a typo in its path, it names `Rovexo\CbxCore\Customer\Models\SalutationsModel`:
a wrong path gives **no error**, the class is just never made.

**What the check says.**

| Rule | Means | Do |
|---|---|---|
| `override.both` (warning) | A copy in `system_overrides/` **and** a `CbxCustom` class for the same class. Both are in effect: the copy is the class, the `CbxCustom` class extends the copy and is made | Keep one. Usually: move what the copy changes into the `CbxCustom` class and delete the copy |
| `override.shadow` (warning) | A file of yours at the old-style place of a component class (`models/products.php`, `controllers/cart.php`, `views/cart/view.html.php`). For a model or a view it is never loaded. For a controller it is loaded in the place of the component's only when a request names the controller before any code asked for it | Do not count on it. Write the `CbxCustom` class, or the copy in `system_overrides/` |
| `custom.not-subclass` (warning) | A `CbxCustom` class at the path of a moved class that does not extend it | Let it extend the component's class |
| `extends.moved` (note) | Classes of yours extend a moved class by its old name (your question views extend `ConfigboxViewQuestion`) | Nothing. It is here so that you know |

<a id="r-mvc-new"></a>
### r-mvc-new — Your own controller, model or view: the old way keeps working, and the new way

**The old way keeps working, unchanged.** `controllers/hello.php` with `class ConfigboxControllerHello extends
KenedoController`, `models/things.php` with `ConfigboxModelThings`, `views/hello/view.html.php` with
`ConfigboxViewHello` and its templates in `views/hello/tmpl/` are found as before. Nothing to do.

A class file of the old kind that is loaded gets one line per day in `configbox_deprecated.log`, with the
file and the place under `src/` it would have the new way ([the log](#old-style-log)). It is a note, not a
fault.

**The new way**, for code you write from now on: a class under `CbxCustom` in `src/<Area>/Controllers/`,
`Models/` or `Views/` (back-office classes in a folder `Admin/` below, if you like). `<Area>` is a word of
your choice.

```php
<?php
// <customization folder>/src/Shop/Controllers/HelloController.php

namespace CbxCustom\Shop\Controllers;

use KenedoController;
use KenedoModel;

class HelloController extends KenedoController
{
	protected function getDefaultModel() {
		return KenedoModel::getModel(\CbxCustom\Shop\Models\GreetingsModel::class);
	}

	protected function getDefaultView() { return null; }
	protected function getDefaultViewList() { return null; }
	protected function getDefaultViewForm() { return null; }

	function display() {
		echo hsc($this->getDefaultModel()->getGreeting());
	}
}
```

- **The short name** is the class's short name without `Controller`, `Model` or `View`, in lower case:
  `HelloController` is `hello`, `Admin\GreetingsController` is `greetings`. To have another one - the back
  office's `admin...` names, or a name with an underscore like a question view's `question_cards` - say it:
  `public const SLUG = 'admingreetings';`.
- A request finds the controller by its short name (`index.php?option=com_configbox&controller=hello`), code
  by the class name (`KenedoModel::getModel(GreetingsModel::class)`) or by the old-style name of the short name
  (`KenedoModel::getModel('ConfigboxModelGreetings')`).
- A view's templates are where they always are: `<customization folder>/views/<short name>/tmpl/`.
- A file by the old rule comes first: if `controllers/hello.php` exists, it answers to `hello`.
- Permissions, tasks, property definitions, events: as in a class written the old way. No types on methods the
  framework declares without.

#### Converting an existing class to the new way (optional)

**It changes nothing a visitor or the back office sees, and nothing requires it.** Do it for a class you are
working on anyway, one class at a time. Each step below was run on three classes of real stores: a model that
extends the component's answers model, the view of an own question type, and a storefront controller.

**Step 1. Find every mention of the class.** In the customization folder:

```bash
grep -rn "ConfigboxModelStockOptions" --include='*.php' --include='*.js' --include='*.xml' .
```

| The mention | After the conversion |
|---|---|
| A text handed to a factory: `KenedoModel::getModel('ConfigboxModelStockOptions')`, `KenedoView::getView('…')`, `'modelClass' => 'ConfigboxModelStockOptions'`, `ConfigboxModelStockOptions::class` in a file **without** a namespace (it is that text) | Works: the factory finds your class by its short name, and the check knows it. Write the new name when you touch the line (step 5) |
| A request: `controller=accessoryrecommendation`, a view name in a link | Works, unchanged |
| A name the component puts together: `'ConfigboxViewQuestion_'.ucfirst($type)` for a question type's view | Works, unchanged |
| `new ConfigboxModelStockOptions()`, `extends ConfigboxModelStockOptions`, `instanceof`, a type declaration, a static call or a constant (`ConfigboxModelStockOptions::X`), `class_exists('ConfigboxModelStockOptions')` | **Stops working**: `Class "ConfigboxModelStockOptions" not found`, and `class_exists()` says false. The old-style name is no class any more. Write the namespaced name there, or do not convert this class |
| A doc comment (`/** @var $this ConfigboxViewQuestion_Cards */` in a template) | Nothing breaks. Write the new name for your editor's sake |

**Step 2. Write the new file.** `src/<Area>/Models/<Name>Model.php` (or `Controllers/…Controller.php`,
`Views/…View.php`); `<Area>` is a word of your choice, the same for the whole folder (`Shop`).

```php
// Before: <customization folder>/models/stockoptions.php
<?php
defined('CB_VALID_ENTRY') or die();

KenedoModel::getModel(ConfigboxModelAnswers::class);

class ConfigboxModelStockOptions extends ConfigboxModelAnswers {

	public function getFallbackAnswerDropdownOptions() {
		$questionId = KRequest::getInt('prefill_question_id', 0);
		// …
		$selectOption = new stdClass();
		// …
	}
}
```

```php
<?php
// After: <customization folder>/src/Shop/Models/StockOptionsModel.php

namespace CbxCustom\Shop\Models;

use ConfigboxModelAnswers;
use KenedoModel;
use KRequest;
use stdClass;

class StockOptionsModel extends ConfigboxModelAnswers {

	public function getFallbackAnswerDropdownOptions() {
		$questionId = KRequest::getInt('prefill_question_id', 0);
		// …
		$selectOption = new stdClass();
		// …
	}
}
```

- The methods are copied as they are: no types added, no reformatting.
- Lines before the class go: `defined('CB_VALID_ENTRY') or die();`, a `require_once` of the parent's file, a
  call that only loads the parent (`KenedoModel::getModel(ConfigboxModelAnswers::class);`). The parent is
  found by its name.
- The parent may be written by its old name with a `use` line (as above) or by its namespaced name
  (`extends \Rovexo\CbxCore\Catalog\Models\AnswersModel`): it is the same class.
- The short name must stay what it was, or addresses, permissions, the template folder and
  `model_property_customization/<short name>.php` no longer fit. `ConfigboxModelStockOptions` had `stockoptions`,
  and `StockOptionsModel` has it too. Where the rule does not give the old short name, say it:

  ```php
  // was: class ConfigboxViewQuestion_Cards extends ConfigboxViewQuestion, in views/question_cards/view.html.php
  namespace CbxCustom\Shop\Views;

  use ConfigboxViewQuestion;

  class QuestionCardsView extends ConfigboxViewQuestion
  {
      public const SLUG = 'question_cards';
  ```

**Step 3. Give every class name in the file a `use` line (or a leading backslash).** The check finds what is
missing (`class.unqualified`, for classes of the component, of the folder and of PHP). In a file with a namespace PHP reads `KRequest` as
`CbxCustom\Shop\Models\KRequest`:

```
Class "CbxCustom\Shop\Models\KRequest" not found
```

when the line runs, not before. Worse, `catch (Throwable $e)` and `catch (Exception $e)` without a `use` line
give **no error at all**: they catch nothing, and the exception goes through. Functions and constants need
nothing (`hsc()`, `json_encode()`, `KPATH_DIR_CB` are found). List the names the file uses:

```bash
grep -oE "(new|instanceof|extends|implements|catch *\() *[A-Za-z_][A-Za-z0-9_]*|(^|[^\\\\A-Za-z0-9_>\$:])[A-Z][A-Za-z0-9_]*::" src/Shop/Models/StockOptionsModel.php \
  | grep -oE "[A-Za-z_][A-Za-z0-9_]*(::)?$" | sed 's/::$//' | grep -vxE "self|static|parent|class" | sort -u
```

```
ConfigboxCacheHelper
ConfigboxModelAnswers
curve
KenedoModel
KRequest
stdClass
the
```

Write one `use <name>;` line for each under the `namespace` line, except the class's own name. A word the
grep took from a comment (here `curve` and `the`, from "new curve" and "extends the …") is no class: leave
it out. The grep does not see class names in
parameter and return types, in `@var` comments or in a `catch` with several classes
(`catch (A | B $e)`): read the file once for those.

**Step 4. Delete the old file** (`models/stockoptions.php`, `controllers/…php`, `views/<short name>/view.html.php`).
A file by the old rule comes first, and with both in place the old one answers. Keep everything else of a
view's folder: `views/<short name>/tmpl/`, `metadata.xml`, and for a question type its class in
`question_types/`.

**Step 5. Run the check.**

```bash
php -l src/Shop/Models/StockOptionsModel.php
php build/customization-check.php <customization folder>
```

`class.unqualified` is a missing `use` line (step 3). `class.gone` with the old-style name is one of the uses
that stop working (`new`, `extends`, a type: the table in step 1): write the namespaced name there. A text handed to
a factory needs no change, but the namespaced name is what an editor can follow:

```php
// Before
'modelClass' => ConfigboxModelStockOptions::class,
$model = KenedoModel::getModel('ConfigboxModelStockOptions');

// After
'modelClass' => \CbxCustom\Shop\Models\StockOptionsModel::class,
$model = KenedoModel::getModel(\CbxCustom\Shop\Models\StockOptionsModel::class);
```

A class of another package without a `use` line is not reported: the check cannot know it.

**Step 6. Prove it on the store's site** with the command `which-class` ([the order of work](#agent-order),
step 7), then run what the class does:

```bash
php cli/joomla.php configbox:custom which-class model ConfigboxModelStockOptions
php cli/joomla.php configbox:custom which-class view ConfigboxViewQuestion_Cards
php cli/joomla.php configbox:run-task accessoryrecommendation getRecommendations questionId=1
```

```
ConfigboxModelStockOptions is made as CbxCustom\Shop\Models\StockOptionsModel (<customization folder>/src/Shop/Models/StockOptionsModel.php)
ConfigboxViewQuestion_Cards is made as CbxCustom\Shop\Views\QuestionCardsView (<customization folder>/src/Shop/Views/QuestionCardsView.php)
[]
```

Then call each method of the class once (open the form or the page that uses it): a missing `use` line shows
only when its line runs. What stays as it was, measured on the three classes: the model's name
(`getModelName()`: `stockoptions`) and table, the view's template folder, the list of own question types, the
controller's address.

Guide: [Overriding controllers and models](com_configbox_overriding_controllers_and_models.md),
[Overriding views and templates](com_configbox_overriding_views_and_templates.md).

<a id="r-core-path"></a>
### r-core-path — A class file of the component loaded, tested or read by its old path

Code `path.core`. The classes that moved under `src/` have no file at their old path any more
([bc-core-file-paths](cbx_services_breaking_changes.md#bc-core-file-paths)). Gone, from the component's folder:

- `controllers/<short name>.php`, `models/<short name>.php`, `views/<short name>/view.html.php`
- `external/kenedo/classes/<Class>.php`, `external/kenedo/helpers/<name>.php`,
  `external/kenedo/properties/<type>.php`

Not gone: `external/kenedo/helpers/init.php`, templates (`…/tmpl/…`), XML files, and the files of the
customization folder itself. The exact list of removed files: `<component>/helpers/retired_files.txt`,
between `# BEGIN moved classes` and `# END moved classes`.

**How it shows.** `require` and `require_once` stop the request on the line:

```
PHP Warning:  require_once(/…/com_configbox/external/kenedo/properties/string.php): Failed to open stream: No such file or directory in /…/customization/properties/mytype.php on line 4
PHP Fatal error:  Uncaught Error: Failed opening required '/…/com_configbox/external/kenedo/properties/string.php' (include_path='.:/usr/share/php') in /…/customization/properties/mytype.php:4
```

`include` warns and goes on. `is_file()` and `file_exists()` answer `false`. `file_get_contents()` warns and
answers `false`.

**Step 1. Find the lines.** The check, then two greps for what it cannot see:

```bash
php <component>/build/customization-check.php <folder> --rule path.core
```

The check finds the path however it is built. All of these are found (each is an error):

```php
require_once KenedoPlatform::p()->getComponentDir('com_configbox') . '/external/kenedo/properties/string.php';
require_once(KPATH_DIR_CB.'/models/products.php');
require_once JPATH_SITE . '/components/com_configbox/controllers/cart.php';
require_once __DIR__ . '/../../../external/kenedo/classes/KenedoModel.php';
require_once(dirname(__FILE__).'/../../..'.'/models/products.php');
include_once dirname(__DIR__, 3) . '/views/cart/view.html.php';
$dir = KenedoPlatform::p()->getComponentDir('com_configbox');
require_once $dir . '/external/' . 'kenedo/helpers/' . 'file.php';
if (is_file(KPATH_DIR_CB . '/controllers/cart.php')) { … }
$source = file_get_contents(KPATH_DIR_CB . '/models/products.php');
```

A list made from one of the folders has a code of its own, `path.list` (a warning). Not found by the check,
because the file name is not in the line, or the folder's name comes from somewhere else:

```bash
grep -rnE --include='*.php' "(controllers|models)/['\"]? *\. *[$]|views/['\"]? *\. *[$]|external/kenedo/(classes|helpers|properties)/['\"]? *\. *[$]" .
grep -rnE --include='*.php' "(glob|scandir|opendir|DirectoryIterator|FilesystemIterator)\(.*(controllers|models|views|external/kenedo)" .
```

Read each hit: does the path lead into the **component's** folder? A path into the customization folder
(`getDirCustomization() . '/models/' . $name . '.php'`) is not affected.

**Step 2. Change each line.**

| The line | Change |
|---|---|
| `require`, `require_once`, `include`, `include_once` of a removed file | **Delete the line.** Nothing takes its place: the class is loaded when its name is first used |
| `is_file()`, `file_exists()` of a removed file | `class_exists('<old class name>')`; for a controller `KenedoController::controllerExists('ConfigboxControllerCart')` |
| `file_get_contents()`, `filemtime()`, `md5_file()` of a removed file | The same call on `(new ReflectionClass('<old class name>'))->getFileName()` |
| A list of the component's classes from a folder (`glob()`, `scandir()`) | `Cbx::get(\Rovexo\CbxCore\Framework\Mvc\ClassLocator::class)->getCoreShortNames('model')` (or `'controller'`, `'view'`): the short names, moved or not. The old class name is `'ConfigboxModel' . ucfirst($shortName)`. The list also holds the component's models that have no properties and no table (`option`, `quotation`): before `getTableName()` or `getProperties()`, ask `method_exists($className, 'getProperties')` |
| The path as second argument of `KenedoModel::getModel()`, `KenedoView::getView()`, `KenedoController::getController()` | Leave the argument out. (It still works: the path of a moved class is not opened) |
| A warning "the check cannot follow where the path starts" | Find what the variable holds. The component's folder: change as above. The customization folder or another place: leave it, and say so in your report |

The class of a file: `controllers/cart.php` declared `ConfigboxControllerCart`, `models/products.php`
`ConfigboxModelProducts`, `views/cart/view.html.php` `ConfigboxViewCart`,
`external/kenedo/properties/dropdown.php` `KenedoPropertyDropdown`, `external/kenedo/classes/KenedoModel.php`
`KenedoModel`, `external/kenedo/helpers/file.php` `KenedoFileHelper`. The finding names it.

```php
// Before: properties/mytype.php
<?php
defined('CB_VALID_ENTRY') or die();
require_once KenedoPlatform::p()->getComponentDir('com_configbox') . '/external/kenedo/properties/string.php';

class KenedoPropertyMytype extends KenedoPropertyString {

// After
<?php
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyMytype extends KenedoPropertyString {
```

```php
// Before
require_once(KPATH_DIR_CB.'/models/products.php');
$model = new ConfigboxModelProducts();
if (is_file(KPATH_DIR_CB.'/controllers/cart.php')) { … }
$source = file_get_contents(KPATH_DIR_CB.'/models/products.php');
foreach (glob(KPATH_DIR_CB.'/models/*.php') as $file) { $names[] = basename($file, '.php'); }

// After
$model = KenedoModel::getModel('ConfigboxModelProducts');
if (KenedoController::controllerExists('ConfigboxControllerCart')) { … }
$source = file_get_contents((new ReflectionClass('ConfigboxModelProducts'))->getFileName());
$names = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Mvc\ClassLocator::class)->getCoreShortNames('model');
```

**Step 3. Verify.**

```bash
php <component>/build/customization-check.php <folder> --rule path.core | tail -1
# 0 errors, 0 warnings, 0 notes - … component classes read, … s
find <folder> -name '*.php' -newer <a file from before your work> -exec php -l {} \;
```

Then on a test installation: for each changed property type, open a back-office form of a model that uses
it and save the record; for other files, the page or task that runs the line. The PHP log has no
`Failed opening required` and no `Failed to open stream`.

**Old files left behind by an update.** The component deletes the removed files itself, with the first
request after the new files arrived: a package or a copy by hand, on every platform
(`Rovexo\CbxCore\Framework\Updates\RetiredFiles`; the log `configbox_info` names the count). Until that
request, and where the cache folder cannot be written and the web server may not delete in the component's
folder, the old class files are still there. The component does not load them, but a `require_once` of one
in the customization then ends in "Cannot declare class …, because the name is already in use". Deleting the
`require_once` is right in both cases. The clean-up spares `data/`, the customization folder and every file
`helpers/retired_files.txt` does not name: **do not put a store's file at a listed path or into a listed
folder**, it would go with the next update.

<a id="r-copy"></a>
### r-copy — A copy of a moved class in `system_overrides/`

Codes `copy`, `copy.service`. The folder has a file that declares a class of the component, to change
one or two methods.

**Step 1. Find what the copy changed.** Compare it with the component's class of the version it was
copied from. If you do not have that version, compare with the forwarding class of today and read each
method that is more than one forwarding line.

**Step 2. Find the service for each changed method**: [look up an old name](#look-up-an-old-name).

**Step 3. Write one class per service** under `<customization>/src/`, with the changed method only.

```php
// Before: system_overrides/ConfigboxTaxTreatment.php, a copy of the whole class with one changed method
class ConfigboxTaxTreatment {
    // … every method of the component's class, copied …
    public static function normalizeVatId($vatId) {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', str_replace('/', '', (string) $vatId)));
    }
}
```

```php
<?php
// After: <customization>/src/Pricing/Tax/VatIdFormat.php, and the copy is deleted

declare(strict_types=1);

namespace CbxCustom\Pricing\Tax;

class VatIdFormat extends \Rovexo\CbxCore\Pricing\Tax\VatIdFormat
{
    public function normalize(string $vatId): string
    {
        return parent::normalize(str_replace('/', '', $vatId));
    }
}
```

**Step 4. Delete the copy.** Do not keep the copy and the service class for the same method.

Notes:

- A changed method that was **protected** in the old class is a method of some service now, perhaps with
  another name. Search `src/` for a word from its body or its comment.
- A copy that only **adds** methods of its own: move them into a class of your own
  ([r-new-class](#r-new-class)) and change your callers.
- A copy that stays for now keeps answering old static calls. Services ask it only for methods with
  built-in types ([bc-copy](cbx_services_breaking_changes.md#bc-copy)). It has to be compared with the
  component after every update.

Verify: no `copy` or `copy.service` for the class; the [prove script](#worked-example) names your class
for the service; the changed behaviour shows on a page of the component.

<a id="r-subclass"></a>
### r-subclass — A class that extends a moved static class

Codes `method.gone-inherited` (`self::x()`, `static::x()`) and `method.gone` (`parent::x()`), and grep 1.
Three cases:

| The subclass | Do |
|---|---|
| Only adds methods of its own and calls public methods of the parent | Works. Better: stop extending, call the old name or the service |
| Calls `self::x()`, `static::x()` or `parent::x()` of a **protected** method that is gone: the check reports it | Find the service method (search `src/` for the method's job), ask the service |
| Overrides a method to change what the component does | Replace the service: a class under `<customization>/src/` as in [r-copy](#r-copy), step 3 |

```php
// Before: changed how the AI assistant reads a review's answer
class MyAdvisor extends ConfigboxChatAdvisorHelper {
    protected static function unwrapReviewInput(array $input) {
        $input = parent::unwrapReviewInput($input);
        // … the store's change …
        return $input;
    }
}
```

```php
<?php
// After: <customization>/src/Assistant/Advisor/Reviews/ReviewAnswers.php

declare(strict_types=1);

namespace CbxCustom\Assistant\Advisor\Reviews;

class ReviewAnswers extends \Rovexo\CbxCore\Assistant\Advisor\Reviews\ReviewAnswers
{
    public function unwrapInput(array $input): array
    {
        $input = parent::unwrapInput($input);
        // … the store's change …
        return $input;
    }
}
```

The check says nothing where it cannot be sure: a parent that is not the component's or the folder's, a
class with `__call` or `__callStatic`, a file that declares a class without a name, and `static::x()`
when any class of the folder declares `x()`.

Verify: no `method.gone-inherited` and no `method.gone`; grep 1 has no hit that overrides a gone method;
the behaviour is changed on a page of the component.

<a id="r-reflection"></a>
### r-reflection — Reflection on a moved class, and static properties that are gone

Codes `property.gone` (`Class::$property`) and `reflection.gone` (a property or a method asked for by
reflection, the class and the member written as texts), and grep 2 for what is named by a variable.

```php
// Before
$users = ConfigboxUserHelper::$users;                         // gone: stops the page
ConfigboxUserHelper::$users = array();                        // "forget what you read"

$memo = new ReflectionProperty('ConfigboxChatAdvisorHelper', 'settings');
$memo->setAccessible(true);
$memo->setValue(null, null);                                  // no effect any more

// After
$user = ConfigboxUserHelper::getUser($id);                    // read through the method
ConfigboxUserHelper::resetUserCache();                        // forget

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorSettings;

Cbx::get(AdvisorSettings::class)->forget();                   // the service's own method
```

Two cases of reflection. A property or a method that is **gone** throws a `ReflectionException` where it
is asked for: the check reports it as `reflection.gone`. A property the old class **still declares** but
no longer reads is set without an error and without an effect: the check cannot tell, so read grep 2's
hits on classes of `$OLD` one by one.

Which properties are gone, which work and what to ask instead:
[bc-static-properties](cbx_services_breaking_changes.md#bc-static-properties).

For a test that needs a prepared answer, put a double into the container instead of writing a memory:

```php
Cbx::container()->set(AdvisorSettings::class, $double);   // $double extends AdvisorSettings
```

Verify: no `property.gone` and no `reflection.gone`; grep 2 is clean or explained; the test runs.

<a id="r-cache"></a>
### r-cache — Own use of the cache

**Nothing to do** for `ConfigboxCacheHelper::getFromCache()`, `writeToCache()`, `isInCache()`,
`purgeCache()` and the getters (`getTranslation()`, `getAssignments()`, `getProduct()` …).

What changed around them: a save no longer empties the whole cache, only the entries made from the
tables that changed ([bc-cache](cbx_services_breaking_changes.md#bc-cache)). So:

- After a change the cache cannot see (a file, another process, the host's own tables), call
  `ConfigboxCacheHelper::purgeCache()`.
- To have everything emptied after certain saves, observe `onConfigboxCacheChanges($tables, &$purgeAll)`.

New code:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;

$rows = Cbx::get(CacheEntries::class)->remember('my_report_'.$productId, function () use ($productId) {
    // reads through CBX's database class: the tables are noted for the entry
    return MyReport::build($productId);
});
```

Verify: change the data, reload the storefront page, see the new value.

Guide: [The cache](../technical/com_configbox_cache.md).

<a id="r-cli"></a>
### r-cli — Own console commands, and tasks run from the console

**Nothing to do** for own commands (`configbox:custom <name>`). A class that extends a command class of Joomla,
Magento or WordPress, and a script that searches a command's text: [bc-cli](cbx_services_breaking_changes.md#bc-cli).

Code `request.superglobal`: a controller that reads `$_GET`, `$_POST` or `$_REQUEST` does not get the
parameters when its task is run from the console (`configbox:run-task`), by an MCP tool or by another
task.

```php
// Before
$id = (int) $_POST['id'];

// After
$id = KRequest::getInt('id');
```

A script that boots CBX itself (a cron script of the store) and ends with `exit` is not affected.

Verify: `php cli/joomla.php configbox:run-task <controller> <task> id=5` gets the parameter.

Guide: [Custom CLI commands](com_configbox_custom_cli_commands.md).

<a id="r-constructor"></a>
### r-constructor — A store class in `src/` with a constructor of its own

Code `constructor.arguments`. A service gained an argument, always at the end.

```php
// Before: the service had no constructor argument when this was written
namespace CbxCustom\Configurator\Links;

class LinkSettings extends \Rovexo\CbxCore\Configurator\Links\LinkSettings
{
    public function __construct(protected \CbxCustom\Shop\LinkRules $rules)
    {
        parent::__construct();                     // "Too few arguments" when the class is made
    }
}
```

Fix: read the service's constructor (`grep -n "__construct" -A3 <component>/src/<path>.php`), take **all**
of its parameters, with their types, and pass them on. Your own parameters come after them.

```php
// After: the service's constructor is  __construct(protected SchemaReader $schema), a parameter it did not have before
public function __construct(\Rovexo\CbxCore\Framework\Database\Schema\SchemaReader $schema, protected \CbxCustom\Shop\LinkRules $rules)
{
    parent::__construct($schema);
}
```

**Best: have no constructor.** A class without one never breaks this way. When your class needs another
service, ask for it where you use it: `Cbx::get(\CbxCustom\Shop\LinkRules::class)`.

Never write `new Service(…)`. Use `Cbx::get()`.

Verify: no `constructor.arguments`; the [prove script](#worked-example) makes the class.

<a id="r-declaration"></a>
### r-declaration — A method or a property declared unlike the parent's

Codes `method.declaration`, `property.type`, `property.static`, `class.final`. PHP refuses the class when it
is loaded: `Declaration of CbxCustom\…::normalize($vatId) must be compatible with
Rovexo\CbxCore\…::normalize(string $vatId): string`.

Read the parent's declaration and copy it, types and defaults included:

```bash
grep -n "function normalize" <component>/src/Pricing/Tax/VatIdFormat.php
```

```php
// Before
public function normalize($vatId)
{
    return parent::normalize(str_replace('/', '', $vatId));
}

// After: the parent says  public function normalize(string $vatId): string
public function normalize(string $vatId): string
{
    return parent::normalize(str_replace('/', '', $vatId));
}
```

- A **service** (a class outside `Framework\Mvc`, `Framework\Properties` and the `Controllers`, `Models`,
  `Views` folders) declares types: copy them. A **controller, model, view or property** of the framework or
  the component declares none on most methods: add none.
- `property.type`, `property.static`: declare the property exactly as the parent does
  (`protected static array $x = [];` stays static and typed), or drop your declaration and use the parent's.
- `class.final`: a class of the component that is `final` cannot be extended. Step in with an event
  ([r-observer](#r-observer)) and report the class: services are not meant to be `final`.
- A `method.declaration` **warning** (a type the check cannot compare): load the class once, as below.

Verify: none of the four codes in the check; `php -l <file>`; the class loads - `which-class` of
[the order of work](#agent-order), step 7, for a controller, model or view, or the
[prove script](#worked-example) for a service.

<a id="r-framework-names"></a>
### r-framework-names — The framework's old names, and new code against the namespaced ones

**Nothing to do for code that works.** `KenedoModel`, `KenedoController`, `KenedoView`, `KenedoProperty`,
`KenedoPropertyDropdown`, `KText`, `KLog`, `KLink`, `KenedoException` and the other old names of the
framework are aliases of the classes under `Rovexo\CbxCore\Framework`. They are not deprecated and get no
note from the check. Do not rewrite them.

**Find the few places that read a class name as a text**
([bc-framework-names](cbx_services_breaking_changes.md#bc-framework-names) has the table):

```bash
grep -rnE --include='*.php' "get_class\(|get_parent_class\(|get_called_class\(|->getShortName\(\)|getDeclaringClass\(\)|\['class'\]" .
```

For each hit that is about a framework class: compare with `instanceof` or `is_a()`, ask a property for
`getType()`, a model for `getModelName()`. To compare two names as texts use
`Rovexo\CbxCore\Framework\Compat\NewNames::same()`, which takes the old and the namespaced name on either
side; where the old name is needed as a text, `Rovexo\CbxCore\Framework\Compat\OldNames::of()`.

```php
// Before: false since the move
if (get_class($property) === 'KenedoPropertyDropdown') { … }
$type = strtolower(str_replace('KenedoProperty', '', get_class($property)));

// After
if ($property instanceof KenedoPropertyDropdown) { … }
$type = $property->getType();
```

**A class name read as a text** (code `name.text`) is the same case for the component's controllers, models
and views, which moved too:

```php
// Before: false since the move
if (get_class($model) === 'ConfigboxModelProducts') { … }
$name = strtolower(str_replace('ConfigboxModel', '', get_class($model)));

// After
if ($model instanceof ConfigboxModelProducts) { … }
$name = $model->getModelName();                                               // 'products'
$old = \Rovexo\CbxCore\Framework\Compat\OldNames::ofCore($model);            // 'ConfigboxModelProducts'
$new = \Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($model);            // 'Rovexo\CbxCore\Catalog\Models\ProductsModel'
```

The component itself writes the namespaced name wherever it writes a class name down (logs, packages,
exports): [r-class-names-written](#r-class-names-written).

A view's and a controller's short name: `KenedoView::getViewNameFromClass(get_class($view))`,
`KenedoController::getControllerNameFromClass(get_class($controller))`. The note `name.text` is one per file
and stays after the fix when the line still has `get_class()` beside a class name: read the line, then leave
the note. Verify: run the line's code path with a model of the component.

**A `require_once` of a framework file has to go.** A property type of the store that begins with
`require_once …/external/kenedo/properties/dropdown.php;` stops the request now: the file is gone (check rule
`path.core`, an error). Delete the line: `class KenedoPropertyMine extends KenedoPropertyDropdown` finds its
parent by name ([r-core-path](#r-core-path)).

**The store's models, controllers, views and property types keep their names and folders.** They are found
by them: `ConfigboxModelStock` in `models/stock.php`, `KenedoPropertyMine` in `properties/mine.php`. Inside
such a file either name of the base class is the same class:

```php
// <customization>/models/stock.php - both lines declare the same thing
class ConfigboxModelStock extends KenedoModel { … }
class ConfigboxModelStock extends \Rovexo\CbxCore\Framework\Mvc\Model { … }
```

**New code in `<customization>/src/`** names the framework by its namespaced names, with `use`:

```php
<?php
// <customization>/src/Shop/StockNotes.php

declare(strict_types=1);

namespace CbxCustom\Shop;

use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Logging\Log;
use Rovexo\CbxCore\Framework\Mvc\Model;
use Rovexo\CbxCore\Framework\Texts\Text;

class StockNotes
{
    public function describe(Model $model, int $id): string
    {
        $record = $model->getRecord($id);

        if (!$record) {
            Log::log('No record ' . $id . ' in ' . $model->getModelName(), 'warning');
            throw new ValidationException(Text::_('STOCK_NO_RECORD', 'There is no such record.'));
        }

        return (string) $record->title;
    }
}
```

`Cbx::get(\CbxCustom\Shop\StockNotes::class)->describe(KenedoModel::getModel('ConfigboxModelStock'), 5)` -
the model made under its old name is a `Model`, and the exception is caught by `catch (KenedoException $e)`
as well as by `catch (ValidationException $e)`.

| Old name | In new code |
|---|---|
| `KenedoModel`, `KenedoModelLight`, `KenedoController`, `KenedoView` | `Rovexo\CbxCore\Framework\Mvc\Model`, `LightModel`, `Controller`, `View` |
| `KenedoProperty`, `KenedoProperty<Type>` | `…\Framework\Properties\Property`, `…\Framework\Properties\Types\<Type>Property` |
| `KenedoException`, `KenedoValidationException`, `KenedoSystemException`, `KenedoNotFoundException` | `…\Framework\Errors\FrameworkException`, `ValidationException`, `SystemException`, `NotFoundException` |
| `KText`, `KenedoLanguageHelper` | `…\Framework\Texts\Text`, `Languages` |
| `KLog`, `KenedoProfiler` | `…\Framework\Logging\Log`, `Profiler` |
| `KLink`, `KenedoRouterHelper` | `…\Framework\Http\Link`, `Routes` |
| `KenedoObserver`, `KenedoHtml`, `KenedoObject`, `KStorage` | `…\Framework\Events\Observers`, `Html\Html`, `Data\PlainObject`, `Data\Storage` |
| `KenedoFileHelper`, `KenedoTimeHelper`, `KenedoViewHelper` | `…\Framework\Files\Files`, `Time\Times`, `Mvc\ViewTools` |
| `KenedoPlatform`, `KenedoDatabase`, `KRequest`, `KSession` | Not moved. New code asks the services: `Framework\Platform\…`, `Framework\Database\Database`, `Framework\Http\Request`, `Framework\Session\Session` |

Rules for new code: do not add a return type or a typed property of your own to a method or property you
override from these classes (their types come with a major version); do not cut a short name out of a class
name (`$model->getModelName()`, `$property->getType()`); do not declare the constants `SLUG` or `COMPONENT`
on a model, controller or view for another purpose - the component reads them on namespaced classes.

**Verify.** `configbox:customization:check` shows what it showed before. Open a list and a record form of one
of your models, save a record, and run each changed line.

---

<a id="r-class-names-written"></a>
### r-class-names-written — A class name the component wrote down, read by your code or a tool

**Nothing to do for code that only calls classes.** This recipe is for code or a tool that **reads a text the
component wrote** and compares it with a class name. Since this version the component writes the name under
the namespace where it wrote the old name before
([bc-class-names-written](cbx_services_breaking_changes.md#bc-class-names-written) has the reasons and what
stays readable).

**The outputs that carry the namespaced name now:**

| Output | The text | Before | Now |
|---|---|---|---|
| The log files | The class at the start of a line, and class names inside the component's messages | `ConfigboxModelProducts->store (Line 412)` | `Rovexo\CbxCore\Catalog\Models\ProductsModel->store (Line 412)` |
| The kept text of a failed update (`failed_update_error`) | The exception's class | `KenedoDatabaseException: …` | `Rovexo\CbxCore\Framework\Errors\DatabaseException: …` |
| The console's report of a failure | `class` of each exception | old name | namespaced name |
| `configbox:strings:check --list`, `configbox:strings:purge --status` | `<model>.<property>` | `ConfigboxModelQuestions.title` | `Rovexo\CbxCore\Catalog\Models\QuestionsModel.title` |
| A transfer package, `products/<id>.json` | `modelName`, `model` of a reference, the keys of `ownedIds` | old names, `formatVersion` 1 | namespaced names, `formatVersion` 2 |
| `KenedoModel::getExportData()`, `getChildRelations()`, `ConfigboxModelCalculations::getTypeModelClasses()` | `modelName`, `model`, the values | old names | namespaced names |
| The MCP tool `cbx_describe_entity` | `model` | old name | namespaced name |
| `generated/records/read/*.php`, `generated/records/write/*.php`, `generated/js/records.d.ts` | The comments that name the model | old name | namespaced name, after `configbox:generate-types` |
| The page of a record form | `ownerModel` of an embedded list (`.cb-list-data-ownerModel`), callables in `data-property-definition` | old name | namespaced name |

A class of the store that stands in for one of the component (`CbxCustom\Catalog\Models\ProductsModel`) is
written as the component's class in everything but log lines and exception texts, which name the class that
ran. A model of the store at its old-style place (`ConfigboxModelStock`) keeps its name everywhere.

**Find the places.** In the customization folder, and in whatever of the store reads these outputs (a script
that compares exports, a log watcher, an alert rule, a test):

```bash
grep -rnE --include='*.php' --include='*.js' --include='*.py' --include='*.sh' "modelName|ownedIds|externalReferences|ownerModel|getChildRelations|getTypeModelClasses|getExportData|\['model'\]" .
grep -rnE "ConfigboxModel[A-Za-z]+|ConfigboxController[A-Za-z]+|ConfigboxView[A-Za-z]+|Kenedo[A-Za-z]+Exception" <the store's log watchers, alert rules, scripts outside the folder>
```

A hit matters when a text **from one of the outputs above** is compared with, cut at or looked up by an old
class name. A call of a class by its old name does not.

**Do.** In PHP, compare through `NewNames`, which takes either form on both sides:

```php
use Rovexo\CbxCore\Framework\Compat\NewNames;

// Before: false for a package or an export of this version
foreach ($tree['childRecords'] as $node) {
    if ($node['modelName'] === 'ConfigboxModelPages') { … }
}
$pageIds = $package['ownedIds']['ConfigboxModelPages'];

// After: right for a text of either form
foreach ($tree['childRecords'] as $node) {
    if (NewNames::same($node['modelName'], 'ConfigboxModelPages')) { … }
}
$pageIds = NewNames::inKeys($package['ownedIds'])[NewNames::of('ConfigboxModelPages')] ?? [];
```

`NewNames::of($name)` gives today's name of a class for a text of any version, `NewNames::ofCore()` the same
and the component's class for a stand-in of the store, `NewNames::inKeys()` a list keyed by class names with
today's names as keys. A short name is the same for both forms: `$model->getModelName()`,
`\Rovexo\CbxCore\Framework\Mvc\ClassNames::slugOf($name, 'Model')` for a namespaced name.

In a tool outside PHP, accept both forms. The pairs are in the component:

```bash
php -r '$m = require $argv[1]; foreach ($m["legacyNames"] as $new => $olds) { echo $olds[0], "\t", $new, "\n"; }' <component>/compat/map.php
```

A log watcher that matches a class name: match the short name with either start, for instance
`(ConfigboxModelProducts|Catalog\\Models\\ProductsModel)->store`.

**A package your tool writes** may keep the old names and `formatVersion` 1: the import reads it. A package
the component exports cannot be imported by a site with an older component: update that site first.

**Where your own text has to stay as it was** (a file another system reads), take the old name:
`\Rovexo\CbxCore\Framework\Compat\OldNames::ofCore($model)`.

**Verify.** Run each changed line with a text of each form. For packages: import one that was exported before
the update, and export one after it. For a log watcher: read a line that was written after the update.

---

<a id="r-new-class"></a>
### r-new-class — New code: a class of your own in `src/`

A class of the store lives under `<customization>/src/`, namespace `CbxCustom\`, at a path that **no
service has**. The folder is autoloaded: no `require`. It names what it needs in its constructor.

```php
<?php
// <customization>/src/Shop/VatIdNotes.php

declare(strict_types=1);

namespace CbxCustom\Shop;

use Rovexo\CbxCore\Pricing\Tax\VatIdFormat;

class VatIdNotes
{
    public function __construct(protected VatIdFormat $format)
    {
    }

    public function describe(string $vatId): string
    {
        return $this->format->normalize($vatId) . ($this->format->isWellFormed($vatId) ? ' is shaped right' : ' is not shaped right');
    }
}
```

Use it anywhere: `Cbx::get(\CbxCustom\Shop\VatIdNotes::class)->describe($vatId)`.

Rules: `protected`, never `private`; no `final`; no static properties for things of one request (they
outlive a request on some hosts); new names use `Cbx`, not `Configbox`.

---

<a id="worked-example"></a>
## A complete worked example

The store wants VAT IDs written with slashes (`ATU/1234/5678`) to be accepted. Every part below was run
as written.

**1. Find the service.**

```bash
php -r '$m = require $argv[1]; foreach ($m["facades"] as $s => $o) foreach ($o[$argv[2]] ?? [] as $n => $old) if (!isset($argv[3]) || $argv[3] === $old) echo "$argv[2]::$old() -> $s::$n()\n";' <component>/compat/map.php ConfigboxTaxTreatment normalizeVatId
```

```
ConfigboxTaxTreatment::normalizeVatId() -> Rovexo\CbxCore\Pricing\Tax\VatIdFormat::normalize()
```

**2. Read the method's declaration.**

```bash
grep -n "function normalize" <component>/src/Pricing/Tax/VatIdFormat.php
```

```
    public function normalize(string $vatId): string
```

**3. Write the class**, at the same path, under `<customization>/src/`:

```php
<?php
// <customization>/src/Pricing/Tax/VatIdFormat.php

declare(strict_types=1);

namespace CbxCustom\Pricing\Tax;

class VatIdFormat extends \Rovexo\CbxCore\Pricing\Tax\VatIdFormat
{
    public function normalize(string $vatId): string
    {
        return parent::normalize(str_replace('/', '', $vatId));
    }
}
```

**4. Run the check.**

```bash
php build/customization-check.php <customization folder>
```

```
0 errors, 0 warnings, 0 notes - 2117 component classes read, 9.3 s
```

**5. Prove that the class is used**, without a site. Save this script outside the component and the
customization folder:

```php
<?php
// php prove.php <component folder> <customization folder>

declare(strict_types=1);

[$script, $component, $customization] = $argv;

define('CB_VALID_ENTRY', true);
require_once $component . '/src/Framework/Autoloader.php';

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Autoloader;
use Rovexo\CbxCore\Pricing\Tax\VatIdFormat;

Autoloader::register($component . '/src', $component . '/compat/map.php', static fn (): string => $customization);

echo 'Made for the service:  ', Cbx::container()->getImplementation(VatIdFormat::class), "\n";
echo 'Through the service:   ', Cbx::get(VatIdFormat::class)->normalize('atu/1234/5678'), "\n";

require_once $component . '/helpers/taxtreatment.php';
echo 'Through the old name:  ', ConfigboxTaxTreatment::normalizeVatId('atu/1234/5678'), "\n";
```

```
Made for the service:  CbxCustom\Pricing\Tax\VatIdFormat
Through the service:   ATU12345678
Through the old name:  ATU12345678
```

Without the store's class the first line names `Rovexo\CbxCore\Pricing\Tax\VatIdFormat` and the other
two give `ATU/1234/5678`.

The script works for services that need no database and no host (pure calculation, formats). For any
other service, verify on a test installation: `Cbx::container()->getImplementation(X::class)` in a
custom console command, or the page itself.

**6. Know the limits of an override.**

- A typo in the path or the letter case means the class is never used, **without an error**. Step 5
  catches it.
- A constant read with `self::` in the service is not replaced by a constant of your class. Read how the
  service reads it (`self::` or `static::`) before you rely on it; override the method when it is `self::`.
- A method of the service that is `private` cannot be replaced. Services use `protected`; report one that
  does not.

---

<a id="verify"></a>
## Verification checklist

Done means every line holds:

- [ ] `php build/customization-check.php <folder> --json` (or `configbox:customization:check --json`)
      exits 0 and lists no warning that is not explained in your notes.
- [ ] `--rule path.core` ends with `0 errors, 0 warnings`: no line loads a removed class file of the component
      ([r-core-path](#r-core-path)).
- [ ] Each of the [greps](#greps) is clean, or each hit is read and explained.
- [ ] `php -l` passes for every PHP file you changed:
      `find <folder> -name '*.php' -newer <a file from before your work> -exec php -l {} \;`
- [ ] For each class under `<customization>/src/` that replaces a service:
      `Cbx::container()->getImplementation(Service::class)` names your class.
- [ ] No file of the component is changed: `git -C <component> status --short` is empty.
- [ ] No class of yours is in the namespace `Rovexo\CbxCore\`; none is `final`; no method is `private`.
- [ ] On a test installation, signed out and signed in: the configurator of one product, the cart, the
      checkout up to the payment step, one back-office list and one edit screen, and each page your folder
      overrides. No PHP error in the log, no error in the browser console.
- [ ] For each controller, model or view under `<customization>/src/`: `which-class` names your class
      ([the order of work](#agent-order), step 7), and each of its methods ran once.
- [ ] `configbox:migrate --status` has no warning (a note about the store's own old-style tables is none),
      and its line `Table names:` says `cbx_...`.
- [ ] The store's code outside the customization folder (site template, own plugins, console scripts) was
      read by the check with `--dir`, and its SQL through the host's database object names the `cbx_…`
      tables ([Store code outside the customization folder](#outside-the-folder)).
- [ ] If [r-task-guard](#r-task-guard) applies to the store: every task of grep 15 has a caller that sends the token or
      a declared guard, and `configbox_authorization.log` stayed empty through the run.
- [ ] A view or trigger of the store that was dropped for the update is back, on the new table names.
- [ ] On Joomla: every task of your controllers that redirects arrives at its target.
- [ ] The store's own tests, if it has any, pass. Expect the tests themselves to need the same two changes
      as the code: a test that reads the component's old folders (`components/com_configbox/models/x.php`
      to see whether a model exists) finds nothing there ([r-core-path](#r-core-path); a test that cannot ask
      PHP reads `compat/mvc-map.php`: under `slugs`, `model` has one line per short name,
      `'products' => 'Rovexo\\CbxCore\\Catalog\\Models\\ProductsModel'`), and a test that posts
      to a guarded task with a bare HTTP client gets 403 until it sends the form token
      ([r-task-guard](#r-task-guard), point 4).

Report with your work: the check's last line before and after, the grep hits you explained, and what
you could not verify.

---

<a id="do-not"></a>
## What not to do

| Do not | Because | Instead |
|---|---|---|
| Edit a file of the component | The next update overwrites it | A class in `<customization>/src/`, an observer, a template override |
| Put a class into the namespace `Rovexo\CbxCore\` | The autoloader looks in the component's `src/` for it | `CbxCustom\` |
| Copy the sources of the encoded engine (`helpers/encoded/`, rules, calculations, configurator) or try to replace them | They are not open; a copy stops working with the next version | Events, own calculation terms, own rule conditions |
| Call `ConfigboxAiGateway` from a replaced assistant service or a tool | The assistant's services send through one place | `ModelTransport::send()` |
| Make a service with `new` | It misses the store's replacement and breaks when the constructor grows | `Cbx::get()` or a constructor parameter |
| Add a constructor to a class that replaces a service without need | It breaks when the service gains an argument | No constructor; `Cbx::get()` where needed |
| Rewrite working old static calls in bulk | No gain, and typed services refuse what the old name cast | Leave them |
| Keep a `system_overrides/` copy **and** a service class for the same method | Two answers, depending on who asks | One of them |
| Write a table prefix, a foreign key name or an index name out | Prefixes differ per installation; names will change | `#__`, `getFkConstraintName()` |
| Catch `Throwable` or `Error` around a redirect without handing `TaskEnded` on | The redirect is swallowed | [r-task-end](#r-task-end) |
| Read `window.jQuery`, `window.bootstrap`, `window.define` | The component sets no global | `import` or the `define()` list |
| Use ES2022 or later in a script | The release build targets ES2021 | ES2021 |
| Set an old class's protected memory by reflection | Nothing reads it | The service's `forget()` or a double in the container |
| Compare `get_class($x)` with a class name of the component | A store's class or an alias may answer | `instanceof` |
| `require_once` a class file of the component (`…/models/products.php`, `…/external/kenedo/properties/dropdown.php`) | The file is gone; the request stops | Nothing: name the class, it is loaded by its name ([r-core-path](#r-core-path)) |

---

<a id="planned-next"></a>
## Planned next

**None of this is built.** It is here so that code written today survives it. Nothing below is a reason to
change a working customization now.

| Planned | What is intended | Write today |
|---|---|---|
| **The old table names are removed**. The tables are renamed since update `3.8.800` ([bc-table-names](cbx_services_breaking_changes.md#bc-table-names)); the old names are translated through 4.x | With a major version after 4.x a statement has to name `cbx_…` | New code: the new names, with `#__`, never a written-out prefix. No foreign key or index by a written-out name. No table name built from pieces (`'#__configbox_'.$name`) where a full name can be written |
| **Types on the classes stores extend** (`KenedoModel`, `KenedoView`, `KenedoController`, `KenedoProperty`, question types) | With a major version, and a tool that adds the types to a customization | Nothing. Do not add return types of your own to overridden methods now |
| **More static classes forward** | Each one is listed in `compat/map.php` when it does; this page's rules apply | Prefer public methods and services over reflection and protected members |

After every update of the component: run the check again. It is the contract.
