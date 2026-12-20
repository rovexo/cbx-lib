# Playbook: controllers, models, property types, admin JS and templates — the API-level changes

The renames have their own playbooks. This one covers what changed in the **behaviour** of the base
classes a customization extends or calls — `KenedoController`, `KenedoModel`, `KenedoProperty`, the
admin JavaScript, and the template lookup. Every claim names the code that proves it. Written from a
migration of a site with about 150 customization controllers, 120 models and 250 views; identifiers
are in the [CHEATSHEET](CHEATSHEET.md), greps in its pack.

**Read with:** [exceptions-and-validation.md](exceptions-and-validation.md) (the error protocol),
[model-property-customizations.md](model-property-customizations.md) (property *definitions*),
`../customization/com_configbox_admin_ui_migration.md` (admin class renames).

| § | Layer | Worst failure if ignored |
|---|---|---|
| 1 | Controllers | JS reads `response.success`, treats a refusal as success |
| 2 | Models — the error bag, `canDelete()` | fatal in an importer; a delete you meant to refuse goes through |
| 3 | Models — records and reads | strict comparisons flip; loops get slow |
| 4 | Custom property types | the whole edit form 500s; an upload limit disappears |
| 5 | Admin JavaScript and CSS | buttons that do nothing; hidden field groups reappear |
| 6 | Template overrides | the stock template renders instead of yours, silently |
| 7 | What did **not** change | — |

---

## 1. Controllers

**Base tasks answer with `ConfigboxApiResponse`** 🔴 — `KenedoController::store()`, `delete()`,
`copy()`, `publish()`, `storeOrdering()` (`apply`, `ajaxDelete`, `ajaxPublish`, `unpublish` route to
them). The outcome is the HTTP status; a 2xx body is `{data, meta}`, a failure is problem+json with
`code`, `detail`, `errors[]`, `validationIssues[]`. Gone: the `success` key, top-level `errors` /
`messages`, the server-side redirect after store, and the `show_list=1` / `quickedit=1` request modes.

| Task | 2xx payload (`response.data`) | Refusals |
|---|---|---|
| `store` | `id`, `wasInsert`, `record` · `meta.feedback` — 201 on insert, 200 on update | 422 `VALIDATION_FAILED` |
| `copy` | `ids`, `newId`, `redirectUrl` (advisory — the server does not redirect) | 409 `COPY_NOT_POSSIBLE`, 404 |
| `delete` | `ids`, `deleted` | 409 `RECORD_IN_USE`, 400 `NO_RECORDS_SELECTED` |
| `publish` | `ids`, `published` | 409 `PUBLISH_FAILED` |
| `storeOrdering` | `ordered` | 400 `INVALID_ORDERING` |

What breaks is **your JS and your controllers that called these tasks and read the old shape**:

```js
// BEFORE — on CBX 4 `data.success` is undefined, `undefined === false` is false:
// every refusal now takes the success path (e.g. removes the row of a record that was NOT deleted)
server.makeRequest('adminthings', 'delete', {ids: id}).done(function(data) {
    if (data.success === false) { showErrors(data.errors); return; }
    row.remove();
});

// AFTER — one choke point, normalised for migrated and legacy endpoints alike
const response = await server.request('adminthings', 'delete', {ids: id});
if (!response.ok) { showErrors(response.errors); return; }
row.remove();
```

A controller of yours that **overrides** one of these tasks and still emits `{success: …}` keeps
working with your own JS — it is your contract. Mixed is what fails: your JS against the base task.

**Other changes in the base class:**

- `isAuthorized()` — web requests are unchanged; **a CLI process passes the admin gate**
  (`substr(PHP_SAPI, 0, 3) == 'cli'`). Shell access is the credential, as for MCP. It is what makes
  `configbox:run-task <admincontroller> display` usable for headless checks — and it means a cron
  script can now reach admin controllers that used to refuse it.
- In `view_only` output mode (every XHR, every `/cbx-api/…` call) an uncaught exception is answered as
  problem+json with the exception's code as status (`configbox.php`), not as the host's HTML error
  page. JS that sniffed for an HTML error body sees JSON.
- New protected helpers worth using instead of hand-rolled ones: `sendJsonResponse($data)`,
  `getRequestedRecordIds()`, `finishResponse($code)`.
- A custom **list task** is driven from JS through `kenedo.registerListTaskHandler()` (§5) — the
  controller side is an ordinary task method.

**The generic endpoint** is `/cbx-api/<controller>/<task>`; `v1` and `mcp` are taken as first segments
— see [pre-upgrade-checklist.md](pre-upgrade-checklist.md) §1 if your site ever ran a different
frontname.

```
grep -rnE "task['\"]? *[:=] *['\"]?(store|apply|delete|ajaxDelete|copy|publish|unpublish|ajaxPublish|storeOrdering)\b|\.success *(===?|!==?)|show_list|quickedit" data/customization/
```

## 2. Models — the retired error bag, and `canDelete()`

`setError()`, `setErrors()`, `getError()`, `getErrors()`, `resetErrors()` are **removed** from
`KenedoModel` and `KenedoProperty` — calling one is a fatal. The existing playbook covers *callers*
(`=== false` against `store()` and friends). What a large customization actually has more of is
**producers**: the site's own model methods that did `setError(); return false;`. Conversion recipes,
including rollback-and-rethrow for multi-statement writers:
**[exceptions-and-validation.md](exceptions-and-validation.md) §1 "Your own models that produce errors"**.

Two facts to carry from there, because they fail silently rather than fatally:

- **`KenedoModel::delete()` ignores what `canDelete()` returns.** It calls `$this->canDelete($id)`
  inside `try { … } catch (KenedoValidationException $e)` and nothing else. An override that returns
  `false` no longer stops anything. (A *property's* `canDelete()` returning `false` is still honoured —
  the model turns it into an exception.)
- An override of `delete()` that wraps `if ($this->canDelete($id) == false)` must expect a **throw**
  instead.

## 3. Models — records and reads

**Records carry real ints and floats** 🔴 — `getRecord()` and `getRecords()` run
`KenedoModel::castRecordValues()`: every column whose property declares an integer or
decimal/float `dataType` (ids, joins, ordering, numbers, calculations) arrives as `int` / `float`.
`NULL` stays `NULL`; booleans and `published` stay the strings `'1'` / `'0'`; everything else is
untouched. Loose comparisons do not notice. These do:

```php
if ($record->id === '5')                         // never true any more
if (ctype_digit($record->page_id))               // meant for strings; an int argument is deprecated since PHP 8.1
in_array($record->group_id, array('1','2'), true) // strict against a string list
json_encode($record)                              // "id":5 where a consumer was sent "id":"5"
```

```
grep -rnE "(===|!==) *'[0-9]|ctype_digit\(|in_array\([^)]*true *\)" data/customization/
```

**Nothing is memoized** 🟡 — the old core cached `getRecord()` / `getRecords()` per argument list for
the length of the request. Every read is a query now (`forgetRecord()` / `forgetRecords()` remain as
no-ops, so existing calls are harmless). Correctness improves; a `getRecords()` with identical filters
inside a loop becomes N queries. Hoist it.

**Filter keys** are `'<modelname>.<property>'` (or the bare property name —
`KenedoProperty::getFilterColRef()`). The qualified form carries the **new** model name
(`'products.published'`), and a key no property recognises is *ignored*: the unfiltered set comes back
— [CHEATSHEET](CHEATSHEET.md) §15.

**`prefill_<foreign key>`** — `KenedoView` builds the "add" link of an embedded list as
`&prefill_<foreignKeyField>=<id>`, and `KenedoModel::initData()` reads `prefill_<propertyName>`. The
parameter follows the column rename: `prefill_element_id` → `prefill_question_id`. Code of yours that
reads `KRequest::getInt('prefill_element_id')` — typically inside a `model_property_customization`
function, to tailor the form to the parent — gets `0`.

**`KenedoModelLight` subclasses** still resolve, but inherit `KenedoModel::__construct($component)`,
which refuses an empty component. Through `getModel()` that is supplied; `new ConfigboxModelX()` throws.

**Joining answers where you joined options.** A lookup that fetched *one* option id by SKU and updated
its side-table row must become "all answer ids with that SKU" + `WHERE answer_id IN (…)`: a shared
option fanned out into N answers. The three-table join `options → xref → elements` is one hop now,
`answers a JOIN questions q ON q.id = a.question_id`. A join property's
`'groupby' => 'element_id_display_value'` becomes `question_id_display_value`.

**API documents of your own** that pass stored rules through verbatim change shape with the rule
vocabulary (`ElementAttribute` / `elementId` → `QuestionProperty` / `questionId` / `selected`), and any
`option_id` you exposed has no source (`intval(null)` is `0` — silent). Version the document and tell
its consumers.

## 4. Custom property types (`data/customization/properties/`)

**A type without a template throws, and subclasses of stock types are types without a template** 🔴 —
`KenedoProperty::getAdminTemplateFile()` looks for `<type>.php` where `<type>` is the **definition's
`type` string**, in the customization's and then core's `properties/tmpl/`. It does not walk the class
hierarchy. So `class KenedoPropertyMydropdown extends KenedoPropertyDropdown` looks for
`mydropdown.php`, finds nothing, and `getBodyAdmin()` throws — taking the **whole edit form** down (on
3.x a missing template rendered an empty body, which is why these survived unnoticed). Pseudo
properties that exist only for a side effect (a delete guard, a computed note) are the other carrier.

```php
// thin variant of a stock type: reuse the parent's template
protected function getAdminTemplateFile() {
	return KenedoPlatform::p()->getComponentDir('com_configbox').'/external/kenedo/properties/tmpl/dropdown.php';
}
```

Find them — every type class with no template of its name and neither override:

```sh
cd data/customization/properties
for f in *.php; do t="${f%.php}"
  [ -f "tmpl/$t.php" ] || grep -qE "function (getAdminTemplateFile|getBodyAdmin)\(" "$f" || echo "NO TEMPLATE: $t"
done
```

**`getType()` is the definition's type string, and stock code switches on it.**
`KenedoProperty::getPossibleFilterValues()` keys a dropdown filter's options by *value* only when
`getType()` is exactly `'string'`, and by record id otherwise — while `getWheres()` compares the
column. A subclass of `string` with `addDropdownFilter` therefore filters on ids and matches nothing.
Override `getPossibleFilterValues()`, or `getType()` to return `'string'` (templates and CSS read
`$propertyDefinition['type']`, not `getType()`). This predates CBX 4; it surfaces now because
replacing a *copy* of a stock type by a subclass is the natural port (next paragraph).

**Replace copies of the stock `file` / `image` type by subclasses.** A CB3 idiom was to copy
`file.php` for a specialised upload field. The stock type has since gained file hygiene on delete
(`getDeletionFilePaths()`, `getPropertyFilePaths()`, deferred removal at the outermost commit — log
entry 2026-08-11) and writes its base-table column with an UPDATE instead of an upsert. A copy has
none of it; `extends KenedoPropertyFile` plus your one or two real overrides does. The upsert trap
applies to **any** custom type that writes its own base column after `store()`:
`INSERT … ON DUPLICATE KEY UPDATE` validates its INSERT half even when the duplicate is certain, and
under strict mode a NOT NULL column without a default refuses it. Use UPDATE.

**The error bag is in more methods than `check()`.** Mapping that worked across `check()`,
`canDelete()`, `store()`, `copy()`, `delete()`: a refusal the operator can fix →
`throw KenedoValidationException::forProperty($this, $msg)`; a failure they cannot →
`throw KenedoSystemException::logged($detail)` (it writes the log line — drop your own `KLog` call).

**Declare storage.** `getStorageKind()` (`'column'` or not) and `getDefaultDataType()` on a custom type
drive the generated schema, the typed-record cast (§3) and the API types; a type that says nothing gets
a guess (log entry 2026-07-27, "`dataType` / `nullable`"). A definition holding a secret sets
`'apiSensitive' => true` so the record API never returns the value (`KenedoProperty::isApiSensitive()`).

**`'size'` means two things, and the shim knows one.** `modernizeOldPropertySettings()` maps the legacy
`'size'` key to `maxFileSizeKb` **only when `type == 'file'`** — and that cap is enforced now, where
3.x ignored it, so an old `'size' => '300'` may start refusing uploads. For every other type,
**`image` included**, `'size'` becomes `maxLength`: an image definition's `'size'` is *not* an upload
cap. Write `'maxFileSizeKb'` explicitly on both.

```
grep -rnE "'size' *=>" data/customization/model_property_customization/ data/customization/models/
```

## 5. Admin JavaScript and CSS

**The list/form task events were removed, not renamed** 🔴 (log entry 2026-07-25):
`cbListTaskTriggered`, `cbListTaskResponseReceived`, `cbFormTaskTriggered`,
`cbFormTaskResponseReceived`, `cbFormTaskResponseReceivedGlobal`, `cbDefaultHandlersAttached`, the
`.default-handlers-attached` class. A module that waits for `cbDefaultHandlersAttached` binds nothing;
its button logs `Unknown list task "x"` and does nothing.

```js
// custom list task - keyed by TASK NAME, globally (not per list)
cbrequire(['kenedo', 'configbox/server'], function(kenedo, server) {
	kenedo.registerListTaskHandler('recalculate', async function(list, btn) {
		const response = await server.request('adminthings', 'recalculate', {ids: kenedo.getCheckedListItemIds(list).join(',')});
		kenedo.reloadListWithMessages(list, response);
	});
	kenedo.registerAfterFormSave(function(form, task, response) {
		if (form.data('view') !== 'adminquestion') return;   // was taskInfo.viewName === 'adminelement'
		const record = response.data.record;                 // was response.data.*
		const wasInsert = response.data.wasInsert;           // was response.wasInsert
	});
});
```

`kenedo.registerFormTaskHandler(task, (form, btn) => Promise)` is the form counterpart. The handler
body above mirrors what `kenedo.runListTask()` does itself for `copy` and `remove`.
`kenedo.registerSubviewReadyFunction()` is shimmed onto the `cbx:view-ready` event;
`runSubviewReadyFunctions()` is gone (log entry 2026-08-17).

**Chosen → Tom Select** (admin only). `chosen.css` is no longer loaded on admin views, so custom admin
JS calling `.chosen()` still *runs* (the AMD path `cbj.chosen` exists) and renders an unstyled widget.
Core's `admin.js` already enhances every `select.cb-list-filter`, `select.join-select`,
`select.make-me-chosen` and `select.chosen-dropdown` in the backend — "make this filter searchable"
code is redundant; delete it.

| Chosen | Tom Select |
|---|---|
| `cbj(el).chosen()` | `cbrequire(['configbox/tomselect'], t => t.enhance(el))` |
| `cbj(el).trigger('chosen:updated')` after rebuilding `<option>`s (ignored now) | `el.tomselect.sync()` |
| CSS `.chosen-container` | `.ts-wrapper` |
| CSS `.chosen-container-single .chosen-single` | `.ts-control` (the arrow sprite rules `.chosen-single div b` have no counterpart) |

Frontend views of yours that load `chosen.css` themselves are unaffected.

**Markup** — the class renames are in `../customization/com_configbox_admin_ui_migration.md` §4. What
bit in practice, beyond that table:

- **No wrapper carries an `id` any more — fields *and* field groups.** `properties/tmpl/groupstart.php`
  renders `<div class="cb-field-group cb-field-group-<name> property-name-<name> …">`. The classic
  customization rule `.view-adminproduct #property-name-reviews_start { display: none }` stops
  matching and **the hidden group reappears** in the form. Use `.cb-field-group.property-name-<name>`.
  Grep: `#property-name-`.
- The answer form **regrouped**: recurring pricing and weight are groups of their own
  (`recurring_pricing_start`, `weight_start`). CSS that hid the individual fields leaves two empty
  titled boxes — hide the groups.
- List-filter wrappers are `<div class="cb-filter … <alias>_<column>">`, the alias being the **model
  name** — it changes with the `admin` prefix (CHEATSHEET §15).
- `.intra-listing` → `.intra-list`; `.kenedo-filter-list` and `.tasks-and-filters` have no successor.
- The product tree and main menu are `cb-tree-*` / `cb-menu-*`. A full copy of
  `templates/adminmainmenu/default.php` keeps linking controllers that no longer exist
  (`adminoptions`, `admintemplates`, `adminlistings`) and misses the toggle JS, which looks for
  `.cb-menu-item > .cb-menu-subitems` — re-base it on the new template (`$this->showEcommerceItems`).
- A **hand-rolled** admin view whose template and JS agree on `.kenedo-*` names keeps working — it is
  a closed contract — but is unstyled, since `admin.css` styles `cb-*` only. Do not blindly rename its
  wrapper to `.cb-list`: kenedo.js delegates list behaviour to that class, and your view would
  suddenly get it.
- A **fork** of a core admin view (a copied product tree + its JS) carries old template classes *and*
  old controller names (`adminelements`, `adminoptionassignments` in its `storeOrdering` calls). Only
  a sweep that includes `data/customization/assets/javascript` finds those.
- AMD ids: `cbj.colorbox` is removed; `configbox/productlisting` → `configbox/productlist`.
- A `cbj(el).on('shown.bs.modal', …)` **does** hear Bootstrap 5's native events (jQuery binds real DOM
  listeners). The reverse does not work — `cbj(el).trigger('hidden.bs.modal')` does not reach native
  listeners — and `.modal()` / `.tooltip()` exist only once `cbj.bootstrap` has been loaded.

**Rule-editor sub-views** (`views/adminruleeditor_<type>/`): besides the slimmed `getQuestions()` rows
(CHEATSHEET §5), a palette blueprint must carry **every key your `getConditionHtml()` reads** — an
undefined array key is promoted to an exception by the admin error handler and the whole editor
answers 500. Markup to match: `ul.cb-rule-conditions-list`, spans `cb-rule-condition-name` /
`-operator` / `-value`, and a wrapper with `class="<?php $this->renderViewCssClasses();?>"` plus
`data-view-id`.

```
grep -rnE "cbListTask|cbFormTask|cbDefaultHandlers|default-handlers-attached|runSubviewReadyFunctions|\.chosen\(|chosen:updated|chosen-container|#property-name-|#view-|#item-id-|intra-listing" data/customization/assets/
```

## 6. Template overrides

**A `templates/<view>/` directory for a view that no longer exists is silently dead.**
`KenedoView` looks in `data/customization/templates/<current view name>/` only. After the renames
`templates/productlisting/`, `templates/adminlistings/`, `templates/adminelements/`,
`templates/adminoptionassignments/` are never consulted — no error, the stock template renders.
Compare `ls data/customization/templates/` with the core's `views/`.

**Question templates — the answer presentation split** (log entry 2026-08-07 has the full table). What
to know beyond it: an un-rebased override does not fatal. It reads `$answer->cssId`,
`->cssClasses`, `->applies`, `->isSelected`, `->pickerImageSrc` … off records that no longer carry
them — `null` — and renders answers with an empty `id` and `class`, so **no `.answer` exists for
core's or your click handlers to match**. (Derived from the code; on the site behind this page the
override was re-based before its first render.)

```
grep -rnE -e "->(cssId|cssClasses|isSelected|disableControl|pickerImageSrc|pickerPreload[A-Za-z]+|optionImage[A-Za-z]+|showAvailibilityInfo)\b" data/customization/templates/ data/customization/views/
```

- You may keep iterating `$this->question->answers` when you need the records (answer groups, side-table
  fields) — take the render state from `$this->answers[$answer->id]`. `$answer->cssClasses .= ' x'`
  becomes `$this->answers[$answer->id]->addCssClass('x')`.
- A template that **injects a synthetic answer** (a "not required" tile) must build a
  `ConfigboxAnswerPresentation` for it and add it to `$this->answers`.
- Partials included from a question template read `$answer->element_id` → `question_id`; `null` →
  `intval` → your endpoint is called with question id `0`. The element→question pack finds it **only
  if templates are in the sweep**.
- A configurator-page template that re-runs `prepareTemplateVars()` (to swap in another product) must
  reset `$this->questions` and the new `$this->questionsData` next to `questionsHtml`, or
  `#configurator-data` carries both products' questions.
- **Customer form overrides:** the field shell is `.customer-field > .form-field` with the label
  *before* the input and the message's element after it, `.invalid-feedback.cb-error-text` with the id
  `<field>_error` (CB3: `.validation-tooltip`). Build your fields with the view's `getTextFieldHtml()`
  and `getFieldHtml()` and all of it is right. `customerform.js` writes a message into `<field>_error`,
  else into the field's `.invalid-feedback` — an override with neither validates and shows no text.
- **Language overrides** under a renamed core key are never read. General check: keys your
  `language_overrides` define that the new core's `.ini` files no longer contain.

**Custom question types without a type class keep working** on the base class. `registerQuestion()`
is still shimmed; a CB3 module that already carries all nine handlers needs only the rename
(CHEATSHEET §4). A type whose selection is **not** an answer id should declare
`calc-matrix-axis="none"` on the `<view>` element of its `metadata.xml`, or the matrix editor offers it
as an answers axis.

## 7. Verified unchanged — do not spend time here

- The `makeSelection` request parameters (`questionId`, `selection`, `confirmed`, `cart_position_id`,
  `productId`, `pageId`) and response keys (`requestedChange`, `originalValue`,
  `configurationChanges`, `itemVisibility`, `validationValues`, `pricing`, `missing*Selections`).
- All `cb*` jQuery events of the configurator, and `serverResponseReceived`.
- Custom top-level keys you add to `#configurator-data` — they survive into the store and come back
  from `getConfiguratorData('myKey')`; `postMakeSelection` extras in the response.
- `server.makeRequest()` and `config.urlXhr`. `server.endpointUrl()` / `config.urlEndpointBase` are
  core API now.
- Observers registered from `system_overrides/` during `onConfigboxInitialized` still receive that same
  event in the same dispatch.
- The observer events themselves (`onAfterStoreRecord` / `CopyRecord` / `DeleteRecord`) fire with the
  same arguments — only the **value** of `$modelName` changed (CHEATSHEET §15).
