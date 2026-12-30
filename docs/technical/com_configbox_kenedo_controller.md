# com_configbox — KenedoController, in Detail

A deep reference for **`KenedoController`** — the front-controller / request-dispatch layer of CBX's
bespoke "Kenedo" MVC framework — plus the minimum of `KenedoModel` and `KenedoView` needed to see how the
three connect. The goal is that a new hire can **extend `KenedoController` itself** (add a base task, change
dispatch/authorization) with confidence, and a third-party integrator can understand what runs *underneath*
a custom controller they drop into `data/customization/controllers/`.

This is the sibling of `com_configbox_kenedo_view.md` (the view layer). It complements
`com_configbox_kenedo_mvc.md` (the whole-MVC overview) — where that doc summarizes the controller in one
section with a task table, this one is the full picture. All paths are relative to
`docroot/components/com_configbox/`; the framework's classes are in `src/Framework/`, its
platforms, database class and shared templates in `external/kenedo/`.

The base class is `src/Framework/Mvc/Controller.php`. The methods named below are in it
unless another file is named.

> **Where the classes are.** The framework's classes are under `src/Framework/` (`KenedoModel` is
> `Rovexo\CbxCore\Framework\Mvc\Model`), and the component's controllers, models and view classes under
> `src/<Area>/Controllers/`, `Models/` and `Views/` (back office: `Admin/` below; `ConfigboxModelCountries` is
> `Rovexo\CbxCore\Store\Models\CountriesModel`). **Every old class name is an alias of the same class and
> stays**: this page uses the old names. The old class files in `external/kenedo/{classes,helpers,properties}/`,
> `controllers/`, `models/` and `views/<name>/view.html.php` are gone (a class is loaded by its name; a
> `require` of an old path fails: `cbx_services_breaking_changes.md#bc-core-file-paths`); templates and XML files
> are where they were (`views/<name>/tmpl/`, `external/kenedo/tmpl/`). A
> customization's own classes stay in its `controllers/`, `models/`, `views/` folders, or are namespaced
> classes under its `src/`. Lists: `compat/map.php` (`aliases`), `compat/mvc-map.php`; how to ask them:
> `docs/customization/cbx_upgrade_to_services.md#look-up-an-old-name`.

---

## 0. Mental model

A `KenedoController` is a **front controller**: one class per controller name, exposing **tasks** (public
methods) that a request selects by name. The base class ships a **complete CRUD task set** —
`display`, `edit`, `store`, `apply`, `delete`, `copy`, `publish`, `storeOrdering`, `cancel`, the JSON read
tasks `getRecord`/`getRecords`, plus deprecated AJAX aliases — so a concrete controller usually adds
**no task code at all**. It just wires three things:

1. **`getDefaultModel()`** — the `KenedoModel` the tasks read/write (or `NULL`).
2. **`getDefaultView()` / `getDefaultViewList()` / `getDefaultViewForm()`** — the `KenedoView`s the display
   tasks render (or `NULL`).
3. Optional **custom tasks** (extra public methods) for anything the base set doesn't cover.

Key ideas:

- **A "task" is literally a public method.** `execute($task)` is a reflection-guarded dispatcher: it checks
  the method exists and is `public`, then calls `$this->$task()`. Nothing else registers a task.
- **Controllers are true singletons**, resolved by class name through `getController()` (**unlike**
  `KenedoView`, whose "singleton" is vestigial — see `com_configbox_kenedo_view.md` §1.1). Core-first
  resolution; the customization dir only adds *new* controllers.
- **The controller is thin; the model does the work.** `store()`/`delete()`/`copy()`/`publish()` each
  parse the request, delegate to the model, purge cache, and emit a JSON response.
- **Display tasks hand off to a view.** `display()`/`edit()` pick a view, set its `listing` flag, and call
  `wrapViewAndDisplay()` — the seam into `KenedoView` (§4, and `com_configbox_kenedo_view.md` §7).
- **Output is buffered and post-processed.** A task echoes into an output buffer that the entry file passes
  through observers and the platform's renderer — or, if the task set `redirectUrl`, redirects instead.

The rest of this document: the request lifecycle (§1), resolution & naming (§2), `execute()` (§3), the
display tasks and the view handoff (§4), the write tasks in depth — `store` is the spine (§5), the other
tasks (§6), authorization (§7), how the model and view connect (§8), and extending the controller (§9).

---

## 1. The request lifecycle (entry → task → output)

The entry file `configbox.php` boots the framework and hands the request to the kernel
(`src/Framework/Kernel.php`). In short, that is:

```php
initKenedo('com_configbox');                                             // boot the framework
$component      = KRequest::getKeyword('option', 'com_configbox');
$controllerName = KRequest::getKeyword('controller', '');
$viewName       = KRequest::getKeyword('view', '');
$task           = KRequest::getKeyword('task', 'display');               // default task

if ($controllerName || $viewName) {
    $className  = KenedoController::getControllerClass($component, $controllerName, $viewName);
    // 404 if !controllerExists($className)
    $controller = KenedoController::getController($className);           // singleton
    ob_start();
    $controller->execute($task);                                        // run the task
    $output = ob_get_clean();
    if ($controller->redirectUrl) { $controller->redirect(); }          // task asked to redirect
    else {
        KenedoObserver::triggerEvent('onBeforeRender', array(&$output)); // observers can rewrite output
        KenedoPlatform::p()->renderOutput($output);                     // platform emits it
    }
}
```

So the flow is: **request keywords → class name → singleton controller → `execute(task)` → buffered output
→ (redirect | observers + render)**. The controller never prints to the browser directly; it echoes into
the buffer (`ob_start` here, plus per-task `ob_start` in view rendering). The default task is `display`.
(The whole-MVC version of this is `com_configbox_kenedo_mvc.md` §1.)

---

## 2. Resolution & naming

### 2.1 Class name from the request — `getControllerClass()`

```php
$className = ucfirst(strtolower(substr($component, 4))) . 'Controller' . ucfirst(strtolower($namePart));
```

`$namePart` is the `controller` request keyword, or the `view` keyword if no controller was given.
So `option=com_configbox&controller=admincountries` → **`ConfigboxControllerAdmincountries`**.
If both are empty it throws a 400.

### 2.2 Loading the class — `getController()` — a **true** singleton

```php
// in short; the work is in src/Framework/Mvc/Controllers.php, the lookup in ClassLocator.php
$located = $locator->find(ClassLocator::CONTROLLER, $className);        // a class of the component, in src/
if ($located !== null) {
    $class = $locator->getClassToMake($located);                       // a store's CbxCustom class in its place
    return self::$instances[$located->name] ??= new $class($located->component);
}
// not one of the component's: the store's own, data/customization/controllers/<name>.php
require_once($locator->findFile(ClassLocator::CONTROLLER, $className));
return self::$instances[$className] ??= new $className($component);
```

Two things to internalize:
- **Core-first resolution.** A file in `data/customization/controllers/` only loads when core has **no**
  same-named controller — so the customization folder adds *new* controllers, it does **not** shadow a
  core one. To change an existing core controller's behavior, extend it with a class under `CbxCustom` in
  `data/customization/src/`. (Same rule as
  models and view *classes*; see `com_configbox_kenedo_mvc.md` §7.)
- **Real singleton.** Unlike `KenedoView::getView()` (which returns a fresh instance every call), the
  controller registry `self::$instances` is actually populated and reused — one instance per class name
  per request.

There's a legacy `Cbcheckout→Configbox` fallback (`MERGELEGACY`): if `ConfigboxController<X>`
isn't defined but `CbcheckoutController<X>` is, the old class is used and a legacy-call warning is logged.
`controllerExists()` mirrors this resolution for the entry file's 404 check.

### 2.3 The naming convention (CRUD quad)

The plural/singular convention pairs a controller with its two views and a model (worked example:
Countries). The **plural** controller owns everything:

| File | Class | Role |
|---|---|---|
| `src/Store/Controllers/Admin/CountriesController.php` | `ConfigboxControllerAdmincountries` | the controller |
| `src/Store/Models/CountriesModel.php` | `ConfigboxModelCountries` | data + property definitions |
| `src/Store/Views/Admin/CountriesView.php` | `ConfigboxViewAdmincountries` | the **list** view (plural) |
| `src/Store/Views/Admin/CountryView.php` | `ConfigboxViewAdmincountry` | the **form** view (singular) |

Note the asymmetry: **model files and classes lost the `admin` prefix** (`src/Store/Models/CountriesModel.php`,
`ConfigboxModelCountries` — a shim in `KenedoModel::getModel()` still resolves old
`ConfigboxModelAdmin*` names with a deprecation log), while **controllers and views keep it** — the
prefix is what `requiresBackOfficeAccess()` defaults the admin permission gate on (§7) and what
`wrapViewAndDisplay()` wraps the admin chrome around (§4.2), so it stays meaningful there.

`getControllerNameFromClass()` is the inverse (`ConfigboxControllerAdmincountries` →
`admincountries`); tasks use it to build redirect URLs back to themselves.

---

## 3. `execute()` — how a task is dispatched

`execute($task)` is the **only** thing that turns a request keyword into a method call, and it's guarded:

```php
if (method_exists($this, $task) == false)                    throw 'Task not found' (logged);
$reflection = new ReflectionMethod($this, $task);
if ($reflection->isPublic() == false)                        throw 'Task not found' (logged);
$task = $reflection->getName();                   // the DECLARED spelling, see below
$this->executedTask = $task;
if ($this->requiresBackOfficeAccess($task) && $this->isAuthorized($task) == false) {             // the gate
    $this->abortUnauthorized();
}
// … manager scope, back-office permissions, licence …
if (the request guard of $task does not allow this request) { refuse; return; }                  // §7a
$this->$task();
```

Consequences you must design around:
- **A task is a public method.** To add a task, add a `public function myTask()`. To *hide* a helper from
  the request surface, make it `protected`/`private` — `execute()` refuses non-public methods (that's why
  `afterStore`, `wrapViewAndDisplay`, `setRedirect`, `purgeCache`, `abortUnauthorized` are `protected`).
- **The back-office gate runs here**, once, for every task a controller declares as back office (§7).
  Tasks also open with `$this->isAuthorized() or $this->abortUnauthorized();`, which costs nothing; the
  gate does not depend on it.
- **The task name is normalised to the method's declared spelling.** PHP looks methods up
  case-insensitively, so `task=GETRECORDS` runs `getRecords()`; `executedTask` and everything the gate
  compares see `getRecords` either way, so an override may compare task names with `in_array()`.
- **Unknown/private task → logged exception**, surfaced as "Task not found". (The entry file's catch
  suppresses the error-log spam for this specific 404-ish case, `configbox.php`.)

---

## 4. The display tasks & the view handoff

### 4.1 `display()` and `edit()`

These are the read tasks. They differ only in which view they pick and the `listing` flag they set:

```php
function display() {                                    function edit() {
    $this->isAuthorized() or $this->abortUnauthorized();    $this->isAuthorized() or $this->abortUnauthorized();
    $view = $this->getDefaultView();                        $view = $this->getDefaultViewForm();
    $view->listing = true;                                  $view->listing = false;
    $this->wrapViewAndDisplay($view);                       $this->wrapViewAndDisplay($view);
}                                                       }
```

The `listing` flag is the switch the view branches on: `true` → the view renders the model's **list**,
`false` → the **edit form** (`KenedoView::prepareTemplateVars()`, see `com_configbox_kenedo_view.md` §1.2
and §2). `display()` is the default task (§1), so a plain `?option=…&controller=admincountries` shows the
list.

### 4.2 `wrapViewAndDisplay()` — the output-mode chrome

```php
$outputMode = KenedoPlatform::p()->getOutputMode();
if      ($outputMode == 'view_only')                          $view->display();   // bare (AJAX)
elseif  ($outputMode == 'in_html_doc')                        $view->display();   // bare (embed)
elseif  (strpos($view->view,'admin') === 0 && $view->view != 'admin') {
    $wrapper = KenedoView::getView('ConfigboxViewAdmin');
    $wrapper->contentHtml = $view->getHtml();                                     // admin shell wraps it
    $wrapper->display();
}
else                                                          $view->display();
```

So an `admin*` view gets wrapped in the admin chrome (`ConfigboxViewAdmin`: menu + frame) by having its
`getHtml()` string embedded — a controller embedding a view via `getHtml()`, the same idiom views use to
embed each other (`com_configbox_kenedo_view.md` §3.3). AJAX (`view_only`) and component-embed
(`in_html_doc`) render the view bare.

### 4.3 The minimal concrete controller

A CRUD controller is the four view/model factories and nothing else
(`src/Store/Controllers/Admin/CountriesController.php`, full file):

```php
class ConfigboxControllerAdmincountries extends KenedoController {
    protected function getDefaultModel()    { return KenedoModel::getModel('ConfigboxModelCountries'); }
    protected function getDefaultView()     { return $this->getDefaultViewList(); }             // display → list
    protected function getDefaultViewList() { return KenedoView::getView('ConfigboxViewAdmincountries'); }
    protected function getDefaultViewForm() { return KenedoView::getView('ConfigboxViewAdmincountry'); }  // edit → form
}
```

All four factories are `abstract` on the base class, so every controller must implement them —
return `NULL` for the ones it doesn't use (e.g. a pure-AJAX controller with no views).

---

## 5. `store()` — the spine of all saving

Every save (`store`, `apply`, `storeAndNew`) routes through `store()`. The controller's own contribution
is deliberately small — obtain a `$data` object from the request, then hand it to the **shared store
pipeline** — and it always answers with **JSON**:

```php
$this->isAuthorized() or $this->abortUnauthorized();
$model = $this->getDefaultModel();                            // (throws if NULL)
$this->seedRequestFromExistingRecord($model);                 // pre-pipeline step
$data  = $model->getDataFromRequest();                        // request → normalized data object
try {
    // prepareForStorage / isInsert / validateData / store / cache purge, in one place:
    $result = ConfigboxEntityApiHelper::runStorePipeline($model, $data);
}
catch (KenedoValidationException $e) {                        // → 422 + one issue per bad field
    $this->sendValidationFailure($e);            return;
}
catch (KenedoSystemException $e) {                            // → 500 + meta.logIdentifier, no detail
    $this->sendSystemFailure($e, 'STORE_FAILED', …);  return;
}
$this->afterStore($success);                                  // controller hook (override me)
$this->purgeCacheAfterChanges();                              // customization seam; pipeline already purged
$payload = ['id' => …, 'wasInsert' => …, 'record' => $model->getRecord($recordId)];
($isInsert) ? ConfigboxApiResponse::created($payload)         // 201 on insert
            : ConfigboxApiResponse::ok($payload);             // 200 on update
```

**One pipeline, shared with every other surface.** `runStorePipeline()`
(`helpers/entityapi.php`) is `prepareForStorage()` → `isInsert()` → `validateData()` →
`store()` → cache purge, and it is the same call the REST controller, the MCP tools and any
in-process caller run. Only how the `$data` object is *obtained* differs between surfaces — a form
post reads the request, an API call reads a JSON body — and that difference sits above the pipeline,
never inside it. (`isInsert()` is asked after `prepareForStorage()` and before `store()` on purpose:
that window is the only place the answer is right, and getting it wrong turns a 201 into a 200.)

**The two pre-pipeline steps** normalize what a request may carry:

- **`seedRequestFromExistingRecord()`** — **partial-update semantics**: on an update, every
  field the caller did *not* send is seeded from the stored record, so "not sent" means "unchanged".
  Without it, a client sending only `{"title": …}` would blank every other field to its default (the
  first symptom being a NOT NULL column complaining). A field the caller *did* send wins — including
  when it was sent empty, which is how you clear a value. Inserts are left alone: defaults are the
  right answer there.

There is no `=== false` anywhere in that flow, because none of those methods returns `false` any more:
they return their value or throw, and the exception's TYPE is what decides the status code. The two
`send*Failure()` helpers are where every task's answer is shaped, so they cannot drift apart. Each
pipeline step loops the model's properties — the property model is the real engine (see
`com_configbox_kenedo_mvc.md` §3–§4).

**The response is `201` (insert) / `200` (update) with `{id, wasInsert, record}` — and no
`redirectUrl`.** Storing is all this task does; where to go afterwards is entirely the client's
decision, and the client already has what it needs (a detail form carries its own return URL).
Computing navigation server-side meant the same endpoint had to know whether it was being called by a
form, a modal or a script.

`apply()` and `storeAndNew()` are both **just `store()`** — the difference is entirely
client-side (the JS reads the `task` keyword and `wasInsert` and decides whether to reopen a blank form,
stay put, or navigate). `afterStore($success)` is an **empty protected hook** — the canonical
place to run extra logic after a save without reimplementing `store()`.

> **How a save travels.** The edit form is posted as **`FormData` over XHR** to the form's own action
> (`assets/javascript/server.js`, `submitForm()`), so file uploads ride along with the rest of the
> fields and a 422's validation messages arrive as a readable response. The old hidden-iframe submit —
> which existed for exactly the file-upload reason — is gone; if you meet it described in an old
> customization, that story is dead.

---

## 6. The rest of the task catalog

All follow the same shape: **authorize → parse `id`/`ids` → delegate to the model → `purgeCacheAfterChanges()` →
respond (always JSON — see "How a task ends")**.

| Task (line) | What it does | Response |
|---|---|---|
| `getRecord()` | The read half the write tasks always implied. Authorizes, takes `id` (or the first of `ids`/`cid`), optional `language`, reads via `$model->getRecord()`. The record comes back **as the model built it**, minus the `apiSensitive` fields — a translatable carries the requested language in its plain key and every active language in the flat `title_en_GB` keys. `ConfigboxApiRecord::project()` does the withholding and nothing else. | `200` + `data:{record}`; `400 NO_RECORD_SELECTED` / `400 UNKNOWN_LANGUAGE`; `404 RECORD_NOT_FOUND`. |
| `getRecords()` | A page of records. `limit` defaults to `RECORDS_DEFAULT_LIMIT` (50) and is **clamped** to `RECORDS_MAX_LIMIT` (200) whatever the caller asks; `offset` floors at 0. `filters` pass through to the model's own filtering (the names the admin list uses). `data` is always `{items, total, offset, limit}` — `total` counts before paging so a caller can size a pager without a second request. Projection as `getRecord()`. | `200` + `data:{items, total, offset, limit}`; `400 UNKNOWN_LANGUAGE`. |
| `delete()` | Parses `ids`/`id`/legacy `cid` via `getRequestedRecordIds()`, then runs **the same pipeline as every other surface**: `ConfigboxEntityApiHelper::deleteManyForModel()` (delete + cache forgetting live there, shared with REST and MCP). Guards empty selection. | **Always** `ConfigboxApiResponse`: `200` + `data:{ids, deleted}`; `400` if nothing selected; **`409 RECORD_IN_USE`** when a record is still referenced (the model's own "linked with these records" explanation travels). `show_list` and `quickedit` are gone. |
| `ajaxDelete()` | **Deprecated alias** — calls `delete()`. It existed only to force the JSON branch, which is now the only branch. | As `delete()`. |
| `copy()` | Deep-clones record(s) **and their child records/rules/calcs** via `$model->copy()`, in one outer transaction. The clone's `title`/`name` gets a localized " (`KText::_('COPY_NOUN')`)" suffix per active language. | `201` + `data:{ids, newId, redirectUrl}` (`redirectUrl` is **advisory** — the server does not redirect); `400` if nothing selected; **`404 RECORD_NOT_FOUND`** for an id with no record; **`409 COPY_NOT_POSSIBLE`** for a record that cannot be copied (unique value with no copy rule, a validation refusal from the recursion); `500 COPY_FAILED` on anything else, after rollback. |
| `publish()` / `unpublish()` | Flip the `published` flag for the requested ids. No longer renders the list, and now checks whether it worked. | `200` + `data:{ids, published}`; `400` if nothing selected; `409 PUBLISH_FAILED`. |
| `ajaxPublish()` / `ajaxUnpublish()` | **Deprecated aliases** — call `publish()`. | As `publish()`. |
| `storeOrdering()` | Reads `updates` (JSON map `recordId → position`), casts to int, `$model->storeOrdering()`. | `200` + `data:{ordered: n}`; **`400 INVALID_ORDERING`** when `updates` is missing/unparseable; **`500 ORDERING_FAILED`** when the write fails (e.g. the model's table has no `ordering` column). |
| `cancel()` | No model work — `setRedirect()` to the `return` URL, else the controller's list. | Redirect. |
| `save()` / `remove()` / `ajaxRemove()` | **Deprecated aliases** for `store` / `delete` / `ajaxDelete`. | — |

Conventions visible across these:
- **`id` vs `ids`.** Tasks accept a single `id` or a comma-separated `ids`, normalize both to an `int[]`,
  and `intval` every element (the only real input sanitation — see the SQL caveat in
  `com_configbox_kenedo_mvc.md` §8).
- **No task renders a list any more.** `show_list=1` is dead — `delete()` dropped it (with `quickedit=1`)
  and `copy()` no longer reads it either; only a historical docblock still mentions it. A mutation reports
  what it did, and a caller that wants a fresh list asks for one in a second request — which is what the
  admin list JS already does via `refreshList`.
- **`purgeCacheAfterChanges()`** (→ `ConfigboxCacheHelper::purgeCacheAfterChanges()`) runs after every
  mutation: it leaves behind the cache entries made from the tables the request changed and keeps the
  rest (see [The cache](com_configbox_cache.md)). `purgeCache()` still empties the whole cache; a controller
  that overrides it is asked that way after every mutation, as before.
- **Every base task answers through `ConfigboxApiResponse`** now. `ConfigboxJsonResponse` remains only
  for older custom tasks going through `sendJsonResponse()`.

Router hooks (`getUrlSegments`, `getViewNameFromUrlSegments`, `getSegmentMatching`, `getSegmentParsing`)
are stubs the SEF router calls — see `../platform/joomla/com_configbox_sef_urls.md`.

### How a task ends

**A task ends by returning.** It echoes into the output buffer the entry script opened
(`components/com_configbox/configbox.php`), and returning lets that script collect the output, run the
`onBeforeRender` observers and hand it to the platform. A task must not `exit`/`die`: that skips all
three, and makes the task unusable from any long-running process (the CLI commands, the MCP server).

What keeps the host template *off* a JSON response is the **raw output mode**, not an exit. A request
carrying `output_mode=view_only` is mapped to the host's raw document — on Joomla the System -
CBX plugin turns it into `format=raw` — which renders the component output and nothing else.
`KenedoPlatform::getEndpointUrl()` and the admin JS both add it.

| Helper | Use it for |
|---|---|
| **`ConfigboxApiResponse`** | **Any migrated task.** The status carries the outcome; `2xx` bodies are `{data, meta?}` and failures are RFC 9457 problem details with a stable `code`. `store`, `getRecord`, `getRecords`, `delete`, `copy`, `publish` and `storeOrdering` all use it. |
| `sendJsonResponse($data)` (`protected`) | Any JSON reply from a **custom** task. Sets the mime type, encodes, and — when the request is **not** in `view_only` mode — logs a warning, because the caller is about to receive valid JSON buried in a full host page. No base task uses it any more. |
| `finishResponse($code = 0)` (`protected`) | Only when the task has already streamed a **complete** response nothing may be appended to: a PDF or file download, a payment-provider webhook reply. Delegates to `InterfaceKenedoPlatform::endRequest()`. |

`endRequest()` is `exit()` under the hood on every platform (Joomla's `Application::close()` included)
— it is not a gentler shutdown. It exists as a **seam**: platform-agnostic code stops hardcoding a PHP
builtin, each host uses its own documented terminator, and a non-web context can override it. Reach
for raw output mode first; ending the request is the blunter instrument.

> Historical note: these tasks used to end in `die()`, from an era when a component could not trust
> the surrounding page output to be clean. Raw output mode replaced that. If you are copying an old
> customization that calls `die()` in a task, drop it.

---

## 7. Authorization (`requiresBackOfficeAccess`, `isAuthorized`, `abortUnauthorized`)

Authorization is **coarse**, and split into two questions the base class answers separately:

```php
protected function requiresBackOfficeAccess($task) {                // is this task BACK OFFICE?
    if (strpos(getControllerNameFromClass(get_class($this)), 'admin') === 0) { return true; }
    return $this->isGenericRecordTask($task);                       // inherited record tasks: yes
}

public function isAuthorized($task = '') {                          // may this CALLER run it?
    if ($task === '') { $task = $this->executedTask; }
    if ($this->requiresBackOfficeAccess($task) == false) { return true; }
    if (substr(PHP_SAPI, 0, 3) == 'cli') { return true; }           // CLI passes the gate
    return KenedoPlatform::p()->isAuthorized($this->component.'.core.manage', NULL, 20);
}
```

`execute()` asks both before it runs anything (§3), so the gate is in one place; `abortUnauthorized()`
logs to the authorization log and throws a 403 (problem+json on `/cbx-api/`, see the API contract).

**A controller declares what is back office — the name is only the default.** `admin*` is still the
convention, but a back-office controller under another name says so by overriding
`requiresBackOfficeAccess()`, per task or for the whole controller:

```php
protected function requiresBackOfficeAccess($task) {
    return in_array($task, array('getAnswerDropdownData', 'validateRegex'), true)
        || parent::requiresBackOfficeAccess($task);
}
```

The core's own non-`admin*` back-office controllers do exactly this: the Commerce 2 mode switch
(`commerce2switch`) and its record screens (`parties`, `partyrelationships`, `addresses`, `quotes`,
`salesorders`), plus the two authoring helpers on `ajaxapi`.

**The generic record tasks are back office wherever they are inherited**
(`isGenericRecordTask()`): `edit`, `store`/`apply`/`storeAndNew`/`save`, `getRecord`, `getRecords`,
`delete`/`ajaxDelete`/`remove`/`ajaxRemove`, `copy`, `publish`/`unpublish` (+ the ajax aliases) and
`storeOrdering`. They work on *any* record of the controller's model with no ownership check — an admin
screen's whole point, and never a storefront's. A controller that writes **its own** version of one
(`user::store` saves the signed-in customer's profile, `commerce2addresses::save` forces the current
party) has taken that task over and decides for itself; only the inherited implementations are gated.

**A storefront task is not asked about here.** Session and record ownership are the storefront's own
business, and the tasks that deal with a cart position, an order or a quote check it themselves — see
`ConfigboxConfiguratorApiHelper::getOwnedPosition()`, `ConfigboxModelCart::cartBelongsToUser()` and
`ConfigboxModelOrderrecord::orderBelongsToUser()`. A foreign record answers **404**, not 403 (the API
contract's rule: "exists but is not yours" is a way to count the store's carts).

**A CLI process passes the host's admin gate**, as it has no signed-in host user. The permission of the task is then asked of the
key the command runs with (`com_configbox_permissions.md` §5). Web requests are never a CLI SAPI, so the host's `core.manage`
check holds for every browser and HTTP caller on every platform.

Every mutating/reading task also **calls `isAuthorized()` itself at the top**, and keeps doing so — the
gate in `execute()` makes a forgotten call harmless, not the pattern wrong. When you add a task, follow it:

```php
public function myTask() {
    $this->isAuthorized() or $this->abortUnauthorized();
    // …
}
```

> **Which method to override.** "This task is back office" is `requiresBackOfficeAccess($task)` — that is
> the one a controller under a non-`admin*` name needs. "This user may run it" is `isAuthorized($task)`:
> override it for a narrower permission (`adminorders` asks for `core.see_orders`, `adminchatinsights`
> additionally for super-user), or to let a task through that must answer without a login (`oauth` and
> `apiv1` return `true` and authenticate themselves). Do it in your own controller subclass; for a core
> controller that is a class under `CbxCustom` ([how](../customization/cbx_upgrade_to_services.md#r-mvc-override)).

---

## 7a. Request guards — how a task that changes something may be asked for

A task that changes something answers only a request that one of the shop's own pages or a known client sends.
`execute()` asks every task for its **request guard** right before it runs it, after the back-office, manager-scope, permission and licence gates:

```php
$guard = $this->getRequestGuard($task);
if ($guard !== self::GUARD_NONE && Cbx::get(RequestGuard::class)->isAskedFor($guard)   // not on the console, not inside another request
    && $this->guardAllowsRequest($guard) == false) {
    $this->refuseUnguardedRequest($task, $guard);   // answers, the task never runs
    return;
}
```

**Since 4.2 the decision is a service's:** `Rovexo\CbxCore\Framework\Security\RequestGuard` (`allows()`,
`isPost()`, `comesFromAnotherSite()`) and `Framework\Security\FormTokens` (the token). They read the request
that is being answered (`Framework\Http\Request`), never `$_SERVER` or `$_POST`, so a host that hands the
kernel a request of its own is guarded by that request. `guardAllowsRequest()`, `requestIsPost()`,
`requestComesFromAnotherSite()` and `ConfigboxFormTokenHelper` keep their names and forward. A store
replaces either service: [Tasks and responses](../customization/com_configbox_tasks_and_responses.md), §13.

| Guard | Allows | Used for |
|---|---|---|
| `GUARD_NONE` | any request | tasks that show or read; callbacks that prove their caller themselves (see below) |
| `GUARD_FORM` | a **POST** carrying **this session's form token** — the posted field `cb_form_token` or the header `X-CB-Form-Token`; never the address (a request with the field in its query string is treated as one without the field) | **the default for every task that changes something** — storefront and back office |
| `GUARD_API` | a POST with the token, **or** a POST no browser sent from another site (`Sec-Fetch-Site` same-origin/none; without it `Origin`/`Referer` naming this host; none of the three = not a browser) | the runtime API (`ConfigboxRuntimeApiCatalog`: configurator and cart tasks), sign-in/out, registering, the customer form — used by API clients with a cookie jar that have no page to take a token from |
| `GUARD_LINK` | any method, but not from another site | low-harm links of the cart and checkout: `cart/editCartPosition`, `checkout/backToCart` (and the legacy `editorder`) |

**Which guard a task gets** — `getRequestGuard($task)`, in this order:
1. what the controller declares in `getTaskGuards()` (task ⇒ `GUARD_*`);
2. a generic record task (`GENERIC_RECORD_TASKS`): `GUARD_FORM` for every one that writes — `store`,
   `apply`, `storeAndNew`, `save`, `delete`, `ajaxDelete`, `remove`, `ajaxRemove`, `copy`, `publish`,
   `unpublish`, `ajaxPublish`, `ajaxUnpublish`, `storeOrdering` — inherited or the controller's own
   version; `GUARD_NONE` for `edit`, `getRecord`, `getRecords`;
3. the task's **name**: its first word (camelCase or snake_case, an `ajax` prefix ignored) in
   `STATE_CHANGING_VERBS` (`store`, `save`, `delete`, `remove`, `set`, `accept`, `decline`, `decide`,
   `revoke`, `send`, `create`, `add`, `copy`, `release`, `reset`, `mark`, `place`, …) ⇒ `GUARD_FORM`;
   anything else ⇒ `GUARD_NONE`.

So a new task called `removeWidget` (or `decide`, `markPaid`) is guarded without anyone remembering to;
the odd ones whose names do not say it (`makeBase`, `newSecret`, `retry`, `convertNext`, `statusAjax`…)
are declared in their controller's `getTaskGuards()`. A whole controller
that authenticates every request otherwise overrides `getRequestGuard()` to return `GUARD_NONE` with the
reason: `apiv1` (key/token in `Authorization`), `agentcommerce` (agent key or signed request),
`testautomation` (superuser credentials per request), `discovery` (read only).

**Not guarded, on purpose (they prove their caller themselves):** payment callbacks — `ipn/processIpn`
(each PSP connector's `processTransactionFeedback()` checks the notification), `paymentresult/save_payment_info`
(the connector's file), `paymentgateway/*` and `commerce2payment/{bridge,handleReturn,webhook,status}`
(signature, or the provider re-checked server-side); PunchOut (`punchout/*`, the buyer system's shared
secret or signed cXML); OAuth (`oauth/register` is RFC 7591 dynamic registration from anywhere, the
consent screen checks its own state); `agenthandoff/open` (a one-time secret in the link).

**Also not asked:** the CLI (whoever runs `cli/joomla.php` owns the site), and a task run **inside**
another request by `ConfigboxCliHelper::runTask()` — the MCP server's tool calls and the chat advisor's
cart changes (`KenedoController::$internalDispatchDepth`); that request was checked already.

**The refusals** (`refuseUnguardedRequest()`, logged to the `authorization` log):
- not a POST: **405** `METHOD_NOT_ALLOWED` with `Allow: POST`; when a visitor's browser opened the address
  as a page (an old bookmark, a template link) instead the message *"This can only be done with a button
  on the page. Nothing was changed."* on the page they came from;
- a POST without a valid token: **403** `FORM_TOKEN_INVALID`, with the session's current token in
  `meta.formToken` (a page of another site cannot read the answer); a plain form post (no JavaScript) gets
  the message and goes back to the form;
- `GUARD_LINK` from another site: **403** `CROSS_SITE_REQUEST`, or for a page load a redirect to the
  start page with *"A link on another website tried to do this in the shop. Nothing was changed."*

**Where the token comes from.** `ConfigboxFormTokenHelper` keeps one random token per ConfigBox session
(`KSession`, the same on the storefront and in the back office). The page hands it to its scripts in their
settings (`formToken`, `ConfigboxViewHelper::getAmdLoaderJs()`), and `configbox/server`:
- sends it as `X-CB-Form-Token` on **every** non-GET request through `cbj` (an `ajaxPrefilter` — so
  `request()`, `makeRequest()`, `submitForm()`, `fetchHtml()`, `injectHtml()` and any `cbj.ajax` of a
  module or customization are covered);
- puts the hidden field `cb_form_token` into every same-origin POST form of the page — at load, when a
  view becomes ready (`cbx:view-ready`), and at the moment any form is submitted (`main.js`);
- on **403 `FORM_TOKEN_INVALID`** with a newer `meta.formToken` (the session ended while the page was open,
  or the page came from a full-page cache) takes that token and sends the request once more
  (`request()`, `requestUrl()`, `submitForm()`).

Kenedo's detail form (`external/kenedo/tmpl/default-form.php`) prints the hidden field server-side, as do
the customer area's forms and the account page's *Remove* form, so they work without JavaScript too.

### Writing a task in a customization

- A task that **changes something** needs nothing extra if its name starts with one of the verbs and it is
  called the shop's way (a `<form method="post">` on a ConfigBox page, or `configbox/server`). Check with
  `$controller->getRequestGuard('myTask')`.
- If its name does not say so (`approveAll` does; `doIt` does not), declare it:

  ```php
  protected function getTaskGuards() {
      return array('doIt' => KenedoController::GUARD_FORM) + parent::getTaskGuards();
  }
  ```
- Call it **by POST**, never by a link. A server-rendered form prints
  `<?php echo ConfigboxFormTokenHelper::getHiddenField();?>` (always - `main.js` arms forms too, but only
  once the scripts have loaded, so a quick click on a slow page would go without it); a script uses `configbox/server` (or sends
  the header itself: `server.config.formToken`). `fetch()` does not go through `cbj`, so add
  `headers: {'X-CB-Form-Token': server.config.formToken}` yourself.
- A task that only shows or reads something must not start with one of the verbs (or declare
  `GUARD_NONE`). A callback from another system (a payment provider, an ERP) declares `GUARD_NONE` **and
  checks its caller itself** — a signature, a shared secret, an API key.
- E2E specs that post to a task directly take the token with `tests/support/form-token.ts`
  (`formTokenHeaders(page.request)`), or `CbEndpoint.useFormToken()`.

`tests/specs/api/request-guards.spec.ts` pins the refusals for a table of storefront and back-office tasks.

---

## 8. How the Model and View connect (the minimum)

`KenedoController` is the C; here's just enough of M and V to see the wiring. Full detail:
`com_configbox_kenedo_model.md` (the model in depth), `com_configbox_kenedo_view.md` (the view in depth),
and `com_configbox_kenedo_mvc.md` §3.

### 8.1 Controller → View

`display()`/`edit()` get a view from the factories, set `listing`, and call `wrapViewAndDisplay()` (§4).
The view then pulls its data from the **same model** the controller uses (`getDefaultModel()`), so
controller and view agree on the data source without passing it between them. The full view side —
`prepareTemplateVarsList/Form()`, the property loop, assets, the `.view-<name>` wrapper — is
`com_configbox_kenedo_view.md`.

### 8.2 Controller → Model

The write tasks delegate to the model and never touch SQL themselves:
- `store()` → `getDataFromRequest`, then the shared pipeline's `prepareForStorage` / `isInsert` /
  `validateData` / `store`, catching `KenedoValidationException` (422) and `KenedoSystemException`
  (500) (§5).
- `delete()`/`ajaxDelete()` → `$model->delete($ids)`, via
  `ConfigboxEntityApiHelper::deleteManyForModel()`.
- `copy()` → `$model->copy()` (recursive deep-clone; see `com_configbox_mvc_tasks.md`).
- `publish()` → `$model->publish($ids, $publish)`.
- `storeOrdering()` → `$model->storeOrdering($ordering)`.

The model's behavior is itself **property-driven** (each of the above loops the model's `KenedoProperty`
set) — the single most important concept in Kenedo, covered in `com_configbox_kenedo_mvc.md` §4.

---

## 9. Extending KenedoController

**To build a new admin CRUD screen** (most common): you don't extend the base class beyond the four
factories (§4.3). All tasks come for free; the real work is the model's `getPropertyDefinitions()` and a
migration for the column. The `adminmvcmaker` admin tool scaffolds the whole quad.

**To add behavior to a screen without a template/JS override:**
- Add a **custom task** — a `public function myTask()` (remember: authorize first, §3/§7). Reachable at
  `?option=com_configbox&controller=<name>&task=myTask`. New controllers go in
  `data/customization/controllers/` (core-first; §2.2).
- Override **`afterStore($success)`** — the empty hook that runs after every save. Ideal for
  side effects (notify, sync, recompute) without reimplementing `store()`.
- Override **`getListingTasks()`/`getDetailsTasks()` on the model** to change a screen's toolbar buttons
  (`com_configbox_kenedo_view.md` §7.3).

**To modify `KenedoController`'s own behavior** (the "improve the framework" case): the base class lives in
`external/kenedo/` and is shared across all platforms — treat changes as framework-level.
- The extension points are the **overridable methods**: the task methods themselves, `afterStore()`,
  `requiresBackOfficeAccess()`, `isAuthorized()`, `wrapViewAndDisplay()`, and the `getDefault*` factories.
  Prefer overriding a method (or adding a new hook like `afterStore`) over inlining logic into `execute()`.
- **`execute()` is the dispatch chokepoint.** It already carries the back-office gate (§3/§7); anything
  else cross-cutting (timing, an audit log) would go there too — but changing it touches every request, so
  change it deliberately and test broadly.
- **Controllers are real singletons** (`self::$instances`, §2.2) — one instance per class per request, so
  instance state set by one task is visible to another within the same request. Don't rely on that across
  requests.
- **No DI, no namespaces, `KRequest`/`KLog`/`KLink`/`KenedoPlatform::p()` statics, manual JSON via
  `json_encode`/`ConfigboxJsonResponse`.** Match the surrounding style; don't introduce PSR/Joomla-MVC
  idioms (see `com_configbox_kenedo_mvc.md` §8 for the framework-wide caveats).

**Gotchas worth internalizing:**
- A task is a **public** method; helpers must be `protected`/`private` or they become request-reachable.
- **A back-office controller that is not named `admin*` must say so** — override
  `requiresBackOfficeAccess()` (§7). The name is the default, not the only answer, and a controller that
  neither carries the prefix nor declares itself answers anybody.
- **Storefront tasks carry no permission check at all** — ownership is theirs to enforce, and a task that
  takes a record id from the request must check it (§7).
- The **generic record tasks are back office wherever they are inherited**, so a storefront controller
  with a table-backed model does not hand its table out. Writing your own `store()`/`delete()` takes the
  task over — and its ownership checks are then yours to write (§7).
- Under a **CLI SAPI the admin gate passes automatically** (§7).
- Customization controllers are **core-first / new-only** — they add controllers, they don't shadow core
  ones (extend those under `CbxCustom`).
- `apply`/`storeAndNew` are `store()`; the post-save behavior is decided client-side from `task` and
  `wasInsert` — the server sends no `redirectUrl`.

---

## See also

- `technical/com_configbox_kenedo_model.md` — the **model layer** in depth (the other side of the C→M
  delegation in §5/§8): the property-driven CRUD engine, the `store()` two-phase save, `copy()`, and the
  model customization seams.
- `technical/com_configbox_kenedo_view.md` — the **view layer** in depth (the other half of the C↔V
  handoff in §4): CRUD vs multi-purpose views, assets, curryable setters, `.view-<name>` CSS isolation.
- `technical/com_configbox_kenedo_mvc.md` — the whole MVC overview: the request lifecycle (§1), the base
  task table (§2), the property-driven model (§3–§4), customization/override precedence (§7), and
  framework caveats (§8). Read alongside this doc.
- `technical/com_configbox_mvc_tasks.md` — each base task in even more detail, with the deep dive on
  `copy()` (recursive deep-clone + two-pass ID remapping).
- `../platform/joomla/com_configbox_sef_urls.md` — the controller's SEF router hooks (`getUrlSegments`,
  `getViewNameFromUrlSegments`, `getSegmentMatching/Parsing`).
- `customization/com_configbox_overriding_controllers_and_models.md` — the integrator's how-to: adding a
  new controller vs. changing a core one, and the `Cbcheckout→Configbox` fallback.
- Key source: `src/Framework/Mvc/Controller.php` (`getController`, `getControllerClass`,
  `execute`, `display`/`edit`, `store`, `getRecord`/`getRecords`,
  `delete`/`copy`, `publish`, `storeOrdering`, `cancel`,
  `isAuthorized`, `wrapViewAndDisplay`), `helpers/entityapi.php`
  (`runStorePipeline`, `deleteManyForModel`), `configbox.php` (entry dispatch),
  `src/Framework/Mvc/Model.php`
  (`getDataFromRequest`/`validateData`/`store`/`delete`/`publish`/`storeOrdering`), and controller
  `admincountries` (minimal CRUD quad).
