# com_configbox — Configurator Questions & Answers, in Detail

> **Scope:** how the configurator's **questions** and **answers** are rendered to HTML, how the
> browser reacts to a selection, how that selection round-trips to the server, and how the server's
> answer is applied back to the page — the whole live-configurator loop, end to end ·
> **Last reviewed:** 2026-08-02

The goal is that anyone using the **customization layer** — a `custom_questions.js` module, a
template override, a custom question type — can see exactly where their code plugs in and what
contract it must honour.

All paths are relative to `docroot/components/com_configbox/`. Source references track **current
master** (sampled at the last-reviewed date above); exact line numbers drift, so verify against the
code before relying on one — the function names are the stable anchors. The two frontend files at
the centre of this are `assets/javascript/configurator.js` (the engine) and
`assets/javascript/questions.js` (the thirteen built-in question types).

---

## 0. Mental model

A configurable **product** has ordered **pages**; each page has ordered **elements** (the things
this doc calls **questions**); a choice-type question has **answers** (options). The customer works
through the pages; every time they touch a control, one question's selection is sent to the server,
the server re-runs rules + pricing for the *whole* configuration, and sends back a set of
**instructions** the browser applies to the page it already has.

Four ideas carry the whole system:

1. **One question per view, keyed by type.** Each question is rendered by its own view
   (`ConfigboxViewQuestion_<Type>`) into a self-contained `<div class="question" …>`. The page view
   concatenates them. There is no monolithic form.

2. **The DOM is the state — sort of.** Each question wrapper carries its current value in
   `data-selection` / `data-output-value` and its type in `data-question-type`. But the wrapper is
   *not* authoritative: the **server** holds the real configuration (`ConfigboxConfiguration`). The
   DOM is a mirror the JS keeps in sync.

3. **One selection at a time, over XHR.** There is no form submit and no batch of selections. A
   change to question *N* sends only question *N*'s value to the task
   `configuratorpage / makeSelection`. The server persists it, then recomputes everything.

4. **The response is instructions, not (question) HTML.** `makeSelection` returns a **JSON object** —
   "select this, deselect that, hide these questions, these are the new prices, this field's min is
   now 5" — and the client mutates the existing DOM. It does **not** return re-rendered *question*
   markup. (Page navigation and the initial paint do fetch HTML — see §4.6; and a customization can
   add its own HTML fragment to the response via `postMakeSelection` — see §7.4.)

The rest of this document is: how a question is built server-side (§1–§2), the markup contract each
type emits (§3), how the JS wires itself to that markup (§4), the round-trip in both directions
(§5–§6), and — the payoff — the customization seams (§7).

> **Validated against a live site.** Every DOM-contract claim (§3–§4), the `makeSelection` request
> payload (§5), and the full response schema (§6) in this document were confirmed by driving a real,
> heavily-customized production configurator (Beta-Calco) — including the `postMakeSelection` seam
> (§7.4), the deprecated-`registerQuestion` alias, and the 13 built-in types coexisting with custom
> ones. Where a real deployment diverges from stock behavior, it is called out inline.

---

## 1. Server-side: from a page to a stack of questions

The orchestrator is **`ConfigboxViewConfiguratorpage`** (`views/configuratorpage/view.html.php`),
*not* the product view. `views/product/` is a product-detail/landing page; it only links to the
configurator (`views/product/view.html.php:108`).

`prepareTemplateVars()` builds the page (`views/configuratorpage/view.html.php:335`):

1. **page → product** via the assignments helper:
   `ConfigboxAssignmentsHelper::getProductIdForPage($this->pageId)` (`:342`).
2. Load the product and page models; abort if either is unpublished.
3. **product → pages** — `$pageModel->getPages()` for tab/button nav and `pageSequence`.
4. **page → questions** — again from the assignments helper (`:503`):
   ```php
   $questionIds = ConfigboxAssignmentsHelper::getPageQuestionIds($this->pageId);
   ```
   The list order **is** the question ordering. The helper's per-request memo uses the canonical
   CB4 key `page_to_question` (`helpers/assignments.php:204-214`); the legacy whole-catalog
   `ConfigboxCacheHelper::getAssignments()` blob still exists for customizations, with the old
   `page_to_element` name kept only as a **deprecated alias** — its own comment says to move
   custom code to the `question_*` keys (`helpers/cache.php:607-618`). New code uses the helper
   methods, not the blob.
5. **The core render loop** (`:513-523`) — one view per question, keyed by type:
   ```php
   foreach ($questionIds as $questionId) {
       $question = ConfigboxQuestion::getQuestion($questionId);
       $questionViewClass = 'ConfigboxViewQuestion_'.ucfirst($question->question_type);  // type → view
       $view = KenedoView::getView($questionViewClass);
       $view->questionId = $questionId;
       $view->prepareTemplateVars();
       $this->questionsHtml[$questionId] = $view->getViewOutput();                        // captured HTML
       $this->questions[$questionId]     = $view->question;
   }
   ```
   Each question's HTML string is captured to `$this->questionsHtml` keyed by question id.
6. The page template emits them: `echo implode('', $this->questionsHtml);` inside
   `<div class="configurator-page-questions">` (`views/configuratorpage/tmpl/default.php:35`).

### The client bootstrap blob

Alongside the questions, the page view serializes a JSON object and drops it into the DOM
(`views/configuratorpage/view.html.php:557-571`, emitted at `tmpl/default.php:77`):

```html
<div id="configurator-data" data-json="{…}"></div>
```

It carries `cartPositionId`, `productId`, `pageId`, `pageSequence`, `questions`, `dateFormat`,
`blockNavigationOnMissing`, `changeUrlsOnNav`, `missingPageSelections`, `missingProductSelections`.
The frontend reads it via `configurator.getConfiguratorData(key)` (`configurator.js:1398`) and keeps
it current with `setConfiguratorDataItem` (`:1424`). This is the client's picture of the
configuration; `pricing` gets added to it after the first `makeSelection`.

### How the JS gets loaded (the view-asset engine)

The page view declares its init calls (`views/configuratorpage/view.html.php:239-254`):

```php
function getJsInitCallsOnce() { $calls[] = 'configbox/configurator::initConfiguratorPage'; … }
function getJsInitCallsEach() { $calls[] = 'configbox/configurator::initConfiguratorPageEach'; … }
```

These `moduleId::method` strings feed the view-asset engine in `assets/main.js:159-302`, which
`cbrequire`s the module and calls `module.method(view)` — once per page for `…Once`, on every XHR
injection for `…Each`. (This is the same engine documented in
`customization/com_configbox_assets_and_amd.md` §4.) So `initConfiguratorPage` runs once and attaches
all the document-level handlers; `initConfiguratorPageEach` runs on every (re)paint and wires up the
questions currently on the page.

---

## 2. The question and answer objects

### `ConfigboxQuestion` (`classes/ConfigboxQuestion.php`)

`ConfigboxQuestion::getQuestion($id)` (`:99`) is a factory: it resolves a per-type subclass
`ConfigboxQuestion<Type>` from `classes/question_types/` (or the customization dir), falling back to
the base class, and returns a **clone** of a cached instance. Constructor runs `loadData()` +
`loadAnswers()`.

Fields the templates and engine lean on: `question_type`, `title`, `title_display`
(`heading`|`label`|other), `description` + `desc_display_method`, `required`, `rules`,
`default_value`/`prefill_on_init`, `unit`, `input_restriction`, `minval`/`maxval` and their
`set_min_value`/`set_max_value` modes (`none`|`static`|`calculated`), `slider_steps`, `choices`,
`display_while_disabled` (`hide` vs grey-out), `el_image`, `element_css_classes`, and
`answers` (`ConfigboxAnswer[]`).

Key methods:
- **`applies()`** → `ConfigboxRulesHelper::ruleIsFollowed($this->rules, 'question', $this->id)`
  (`:651`). *This is the question's connection to the rule engine.* Empty rules ⇒ `true`. (The
  code literally passes `' question'` with a stray leading space — harmless, since the record-type
  string is only used to label error logging, but don't grep for an exact `'question'` match.)
- **`getOutputValue($selection = null)`** (`:313`) — the human-readable label for a raw selection
  (see §2.3).
- **`getSku($selection)`** — the SKU a selection stands for. Base implementation: the picked answer's
  `sku` column, or `NULL` (no selection, no matching answer, empty column). Unlike `getOutputValue()`
  the argument is required — `NULL` means "nothing selected", not "look it up". Its one core caller is
  `ConfigboxModelOrderRecord::createOrderRecord()`, which freezes `(string) $question->getSku(...)`
  into `#__cbcheckout_order_configurations.option_sku`; a custom type overrides it to put a derived
  part number on an order line (`customization/com_configbox_custom_question_types.md` §3).
- **`getMinimumValue()`/`getMaximumValue()`** (`:473`) — for `calculated` mode call
  `ConfigboxCalculation::calculate(...)`.
- **`isValidValue($value)`** (`:398`) — upload extension/MIME/size, else min/max range. Returns
  `true` or an error message string.
- **`getInitialValue()`** (`:366`) — default answer or `default_value` prefill.
- **`onBeforeSetSelection()`** (`:164`) — upload handling (moves the file, rewrites the selection JSON;
  a record without a file must name one already stored for the question).
- **`getPublicSelection($selection)`** / static **`getPublicSelectionOf($questionId, $selection)`** — the
  selection as it may leave the server. Passthrough for the base types; the upload type drops the server
  path and URL. Every answer that carries a selection goes through it
  ([Upload questions](com_configbox_upload_questions.md) §5).

### `ConfigboxAnswer` (`classes/ConfigboxAnswer.php`)

Constructed per option from a data row. Fields: `id`, `title`, `description`+`desc_display_method`,
`price`/`price_recurring`/`was_price`/`was_price_recurring`, `sku`, `rules`, `default`, `available`,
`availibility_date`, `disable_non_available`, `option_image`(+`_href`), `option_picker_image`(+`_href`),
`display_while_disabled`. Its rules hook mirrors the question's:
**`applies()`** → `ConfigboxRulesHelper::ruleIsFollowed($this->rules, 'option_assignment', $this->id)`
(`ConfigboxAnswer.php:114`).

The base question view builds a **`ConfigboxAnswerPresentation`** per answer holding the runtime
fields the templates use: `isSelected`, `disableControl`, `cssId`, the css classes, `pickerImageSrc`,
`optionImageSrc`, the resolved prices and the availability text. The answer itself is not written
to — it keeps its own columns, so `$answer->price` is the price column and
`$answerPresentation->price` is what the customer pays. Templates iterate `$this->answers` (a view
property) and read the record through `$answerPresentation->answer`.

The QUESTION has no such object: what the view computes for it — `applies`, `disableControl`,
`minValue`/`maxValue`, the content-modified `description`, the image src and classes — are
properties of `ConfigboxViewQuestion` itself, alongside `selection`, `price` and `outputValue`.

Until 2026-08-07 the view wrote all of that onto the answer instead, over the record columns; see
`migration-to-cb4/breaking-changes-log.md` for the mapping if you maintain a template override.

### `selection` vs `getOutputValue()` — the two representations

Every question carries two values, both emitted on the wrapper (`view.html.php:328-339`):

| | What it is | Source |
|---|---|---|
| **`selection`** (`data-selection`) | the machine value the server stores | `ConfigboxConfiguration::getInstance()->getSelection($id)` |
| **`outputValue`** (`data-output-value`) | the human-readable label | `$question->getOutputValue()` |

What `selection` actually contains depends on the type:

| Type family | `selection` is… |
|---|---|
| checkbox / radiobuttons / dropdown / images | the chosen **answer id** (integer) |
| choices | the chosen **choice text** |
| textbox / textarea / slider / colorpicker / ralcolorpicker | the raw **text / number / colour string** |
| calendar | a normalized **datetime string** |
| calculatedinfo | nothing: it takes no answer (`takesSelection()` is false) |
| upload | a **JSON string** `{name, file, size, type}` — the stored file's name, never its server path (older records also carry `path`/`url`, which nothing reads any more and no answer sends out); see [Upload questions](com_configbox_upload_questions.md) |

`getOutputValue()` turns that into a label — the answer's `title` for choice types, a formatted date
for calendar, the file name for upload, the number + `unit` for numeric inputs (`:313-361`).

### Where the selection lives — `ConfigboxConfiguration` (`classes/ConfigboxConfiguration.php`)

A **singleton per cart position**: `getInstance($positionId = NULL)` (`:18`); with no id it resolves
the current position via `ConfigboxModelCartposition::getId()`. Two backends: the **session** is the
live working store, the **DB** table `#__configbox_cart_position_configurations` is the persisted
copy. The constructor prefers session over DB (`:45-50`), filtering to questions still in the product.
Reads/writes:

- `getSelection($questionId)` (`:344`) — simulated selection if set, else the real one, else `null`.
- `getSelections($includeSim = true)` (`:320`) — merges simulated over real; **this is the map the
  rule engine evaluates against**.
- `setSelection($questionId, $value)` (`:285`) — fires `ConfigboxQuestion::onBeforeSetSelection()`
  (upload handling), sets/unsets the value (a `null` value is a removal), and **immediately persists
  to the session**. The DB copy is written later (`storeSelectionsInDb()`, e.g. when the position is
  finalized).
- `unsetSimSelections()` — drop the temporary "what-if" selections used during inconsistency checks.

---

## 3. The thirteen question types and the markup contract

The per-type views (`views/question_<type>/view.html.php`) are almost all empty subclasses of
`ConfigboxViewQuestion` — e.g. `class ConfigboxViewQuestion_Checkbox extends ConfigboxViewQuestion {}`.
The markup lives in each `tmpl/default.php`. Two subclasses add data:
`ConfigboxViewQuestion_Calendar` injects a localized calendar-locale JSON into the wrapper's data
attributes, and `ConfigboxViewQuestion_Ralcolorpicker` loads the RAL palette and resolves the
selected colour/group.

**Every type shares the wrapper contract:**

```html
<div id="question-<id>"
     class="question type-<type> applying-question|non-applying-question …"
     data-question-id="<id>"
     data-question-type="<type>"
     data-selection="<machine value>"
     data-output-value="<label>">

  <!-- getViewOutput('question_edit_buttons')  -->
  <!-- getViewOutput('question_heading')       -->
  <!-- getViewOutput('question_decoration')    -->
  … the type's control: <div class="cb-answers"> tiles, a field row, … …
  <!-- getViewOutput('validation_feedback'): <p class="cb-error-text validation-message-target"
       id="question-error-<id>"> - fields point at it with aria-describedby -->
</div>
```

The registered type names (`questions.js:1758-1769`) are: `calendar`, `colorpicker`,
`ralcolorpicker`, `checkbox`, `choices`, `dropdown`, `images`, `radiobuttons`, `slider`, `textbox`,
`textarea`, `upload`, `calculatedinfo`.

### Choice types — `name="question-<id>"`, `value` = answer id

| Type | Control | Notes |
|---|---|---|
| **checkbox** (`question_checkbox`) | one `<input type="checkbox">` in a `.cb-tile` | Renders **only the first answer**; a boolean toggle bound to that answer's id. |
| **radiobuttons** (`question_radiobuttons`) | `<input type="radio">` per answer, each in a `.cb-tile` `<label>` | Tiles in `.cb-answers`; with an answer image (`option_image`) on any answer they are picture tiles (`.cb-answers-pictures`, `.cb-tile-stacked`). |
| **dropdown** (`question_dropdown`) | radio inputs in a list opened by a button | `<button class="configbox-dropdown-trigger" aria-haspopup="listbox" aria-expanded aria-controls>` over `.configbox-dropdown` (`role="listbox"`, `[hidden]` while closed), each answer a `role="option"` with `aria-selected`: the arrows, Home and End move a highlight (`.is-active`, `aria-activedescendant`), Enter or Space chooses, Escape closes without choosing, a letter jumps to the next answer starting with it; from ten answers a search field filters the rows and keeps the focus. Not a native `<select>`. |
| **images** (`question_images`) | picture tiles | radios, **or a checkbox when there is exactly one answer**. Picture: `option_picker_image`, else `option_image`. |

All four share the per-answer pricing (`answer_pricing.php`: `.answer-price-display` with
`.answer-price-<id>` etc., hidden with the `hidden` attribute at 0), the description button and dialog
(`answer_extras.php` → `description_button.php` / `description_dialog.php`: a Bootstrap 5 popover or
modal opened by a 44px button beside the tile, never inside the `<label>`; a popover opens and closes
on click or tap, Escape or a click elsewhere closes it), and availability (`.xref-available`, the
engine's "Not available" / "Available on …" in the tile). Where a rule can
grey an answer out (`ConfigboxAnswerPresentation::$canBecomeUnavailable`), its radio, image or check box
tile ends with `answer_note.php`: `.cb-answers-note`, "Not available with your selection", or "Not
available" where `ConfigboxViewQuestion::hasNarrowTiles()` (pictures side by side) and where the sentence
does not fit on one line (`configbox/tilelayout` puts `.is-short` on the lines of that question). The line
always takes its place and is visible while the answer does not apply, so no tile changes its height; until
then a text tile has its name and price in the middle. The input's
`aria-describedby` names the whole sentence (`#answer-note-<id>`) for that time
(`getAnswerInputDescription()`, `configurator.describeAnswerInput()`), and an answer's description starts
with it where the tile has the short form. These layout decisions are made per question by
`configbox/tilelayout`, from title lengths at the tiles' width and never from what is chosen: as soon
as one text tile's title does not fit on one line beside its price, or a word of it not at all, every price and
check mark of the question goes under its title (`.is-stacked`);
picture tiles go four in a row only while every title fits two lines (`.has-long-titles`); a question with a word
wider than its tile, or a first word that does not fit beside the (i), has one tile in a row (`.has-long-words`). Only a word wider than that tile is
hyphenated (`.is-hyphenated`), in the view's own language (`lang` on the configurator page's view). Answer wrappers are `#answer-<answerId>`, inputs `#answer-input-<answerId>` (kept
in the tile, visually hidden, so keyboard and change events are the input's own).

### Free-value and special types

| Type | Control | Field id / name | Value carried |
|---|---|---|---|
| **choices** (`question_choices`) | chips (`.cb-chip` with a radio) from the question's `choices` (newline-split); a choice literally `custom` is the chip "Other", which opens `.configbox-choice-custom` | `name="choice-<id>"`, class `.configbox-choice-field` (+ `.configbox-choice-custom-field`) | the **choice text** |
| **slider** (`question_slider`) | `<input type="range" class="cb-slider">` mirrored to a number box, limits under it | `#cb-slider-<id>` + `.cb-slider-input` (`#input-question-<id>`), `.cb-slider-min/-max` | a number; min/max/step from question settings |
| **textbox** (`question_textbox`) | `<input type="text" class="cb-field">` (with `drives_cart_quantity`: − and + buttons, `.trigger-step-down/-up`) | `#input-question-<id>` | free text/number, optional `unit`. With `drives_cart_quantity` the entry is the cart line's quantity (`providesCartQuantity()`: a whole number of at least 1, kept in step by `ConfigboxConfiguration::setSelection()` and the cart's quantity edit; on Magento the entry becomes the Magento line's quantity, and a quantity changed there goes back through the question - module `Observer/CartQuantityChanged`) |
| **textarea** (`question_textarea`) | `<textarea>` | `#input-question-<id>` | free text |
| **calendar** (`question_calendar`) | readonly field + calendar button (`.trigger-show-calendar`, `aria-expanded`) opening jQuery UI's datepicker under it | `#input-<id>` (with `data-selection`), `#input-display-<id>` | normalized date string |
| **colorpicker** (`question_colorpicker`) | swatch button (`.color-picker-output`, opens Spectrum in `.wrapper-flat-spectrum`), hex field `.color-picker-hex`, eyedropper `.trigger-pick-screen-color` where the browser has `EyeDropper` | `.spectrum-input` | colour string (e.g. `#aabbcc`) |
| **ralcolorpicker** (`question_ralcolorpicker`) | a field button (`.trigger-show-ralcolorpicker`) opening a dialog: group chips `.trigger-filter-ral-colors`, swatches `.trigger-pick-ral-color` (`aria-pressed`) | `.ral-color-input` (wrapper adds `data-selection-group-id`) | the bare RAL code |
| **upload** (`question_upload`) | `.upload-drop-zone` - the file field's `<label>`, so a click opens the chooser and a drop hands the file over; `.upload-progress` while it uploads | `.trigger-remove-file`, `.upload-current-file` (`[hidden]` without a file) | JSON file descriptor |
| **calculatedinfo** (`question_calculatedinfo`, from CBX 4.1) | none: the text in `.cb-question-info`, each value in a `span.cb-display-value[data-display-value="<key>"]`, its unit in `.cb-display-unit`; `aria-busy` while a selection is on its way | none | none |

> **Contract note.** Choice types post their value under a real input `name` (`question-<id>` /
> `choice-<id>`); the free-value types carry their value only in a field addressed by **CSS id** and
> ship it to the server via XHR (§5). So don't assume a question value is reachable by input `name` —
> the JS reads each type from its own selector.

### Shared sub-templates (`views/question/tmpl/`)

Pulled in with `$this->getViewOutput('<name>')`, which runs through the same 5-slot precedence chain
as the main template (§ next):

- **`question_heading.php`** — the title as `<h2 class="question-title" id="question-title-<id>">`
  (`title_display` heading) or as the `<label>` of the field named by `$this->labelFor` (label), with
  the description button (popover or dialog) or the inline description (`desc_display_method` 1 / 2 / 3).
- **`question_decoration.php`** — the element image (`<img class="question-decoration …">`) when
  `el_image` is set.
- **`question_edit_buttons.php`** — quick-edit buttons when `ConfigboxPermissionHelper::canQuickEdit()`.
- **`validation_feedback.php`** — `<p class="cb-error-text validation-message-target"
  id="question-error-<id>">`, filled by `configurator.showQuestionError()`.
- **`answer_pricing.php` / `answer_extras.php`** — an answer's prices and availability, and what sits
  beside its tile (description button and dialog, quick-edit). Both read `$this->currentAnswer`.
- **`answer_note.php`** — the last line of a tile a rule can grey out (see above); reads
  `$this->currentAnswer`. `answers_note.php`, the line under all tiles it replaces, is there only for
  stores' own question templates that still render it.
- **`description_button.php` / `description_dialog.php`** — the (i) button and the description dialog,
  reading `$this->describedItem` (`describe('question'|'answer')` prepares it).

Gone since the storefront design (2026-12): `loading_symbol.php`, `question_pricing.php`,
`question_desc_modal.php`, `answer_edit_buttons.php` and the slider's `descriptions.php`.

### How type → view → template resolves

Three parallel resolutions all key off `question_type`:

1. **View class** — `'ConfigboxViewQuestion_'.ucfirst($type)` in the page loop
   (`configuratorpage/view.html.php:515`). `checkbox` → `ConfigboxViewQuestion_Checkbox`.
2. **View file** — `KenedoView::getView()` derives the view name from the class
   (`external/kenedo/classes/KenedoView.php:195`): `ConfigboxViewQuestion_Checkbox` → dir
   `views/question_checkbox/`, checking the customization dir first.
3. **Template** — the base view's overridden `renderView()` (`views/question/view.html.php:360-405`)
   tries **five** paths in order:
   1. Joomla template override (`…/templates/<yourtemplate>/html/com_configbox/question_<type>/`)
   2. `data/customization/templates/question_<type>/<template>.php`
   3. `data/customization/templates/question/<template>.php` (the base question dir)
   4. `views/question_<type>/tmpl/<template>.php` (the type's own template — normally wins)
   5. `views/question/tmpl/<template>.php` (base fallback)

That chain — and the customization slots (2) and (3) — is why you can override one type's markup, or
the shared heading/decoration for **all** types, without touching core (see
`customization/com_configbox_overriding_views_and_templates.md`). The model class resolves the same
way: `'ConfigboxQuestion'.ucfirst($type)` from `classes/question_types/`.

---

## 4. Client-side: how the JS wires itself to the markup

### 4.1 The two modules

- **`configbox/configurator`** (`configurator.js`, deps `cbj`, `configbox/server`, `cbj.bootstrap`) —
  the engine. Returns a singleton object of methods. Its two entry points are `initConfiguratorPage`
  (once: attach all document-delegated handlers and custom-event listeners, `:15`) and
  `initConfiguratorPageEach` (each paint: `initQuestions()`, image preloading, sticky block, popovers,
  modals, `:91`).
- **`configbox/questions`** (`questions.js`, deps `cbj`, `configbox/configurator`) — defines thirteen
  per-type handler objects and, at the bottom, **registers** each with
  `configurator.registerQuestionType(...)` (`:1758-1769`). It returns nothing; it exists to register.

### 4.2 `initQuestions` — binding a type object to each question

`configurator.initQuestions()` (`configurator.js:653`) `cbrequire`s `configbox/questions` and,
**conditionally, `configbox/custom/custom_questions`** when `server.config.requireCustomQuestionJs`
is true. Then, for each `.question` on the page:

```js
var type = cbj(this).data('questionType');                 // from data-question-type
var questionType = configurator.getQuestionType(type);     // the registered object
if (!questionType) throw 'type "'+type+'" not registered — make/register it in custom_questions.js';
if (questionType.initEach) questionType.initEach();

cbj(this).on('cbQuestionActivation',      questionType.onQuestionActivation);
cbj(this).on('cbQuestionDeactivation',    questionType.onQuestionDeactivation);
cbj(this).on('cbAnswerActivation',        questionType.onAnswerActivation);
cbj(this).on('cbAnswerDeactivation',      questionType.onAnswerDeactivation);
cbj(this).on('cbSystemSelectionChange',   questionType.onSystemSelectionChange);
cbj(this).on('cbValidationChange',        questionType.onValidationChange);
cbj(this).on('cbValidationMessageShown',  questionType.onValidationMessageShown);
cbj(this).on('cbValidationMessageCleared',questionType.onValidationMessageCleared);

if (first time this type is seen) questionType.init();     // once per type per page
```

Once all are bound the view gets `.questions-init-done`, and `replayEarlyEntries()` hands the types what
the visitor chose or typed before that: a short script in the page itself
(`ConfigboxViewConfiguratorpage::getEarlyEntriesJs()`; on WordPress and Magento the shell view prints it) notes the `input` and `change` events of the
questions' fields from the start, and they are dispatched again on their fields - once per field and kind,
for types bound just now, not for a disabled field or a radio button no longer chosen. A type that listens
to its fields' `input` / `change` (custom ones too) therefore gets an early answer like any other. The same
script keeps the fields at what the server sent when the browser fills in its own last state (Back): the
stored configuration wins, and nothing is sent.

It also holds a click on `.trigger-switch-page`, `.trigger-add-to-cart` or `.trigger-add-to-quote` until the view
has both `.view-init-done` and `.questions-init-done`: the control gets `.is-busy` and `aria-busy` at once, and is
clicked again when the page is ready, so the normal handlers send the early answers first. Only the last held
click counts. After ten seconds without the scripts a link is followed and a button without a URL given back
(the early answers are lost then). A click with a modifier key on a link is left to the browser.

So a question of an **unknown type throws** — every type on a page must be registered. `init()` runs
once per type; `initEach()` runs for every question of that type on every paint. The eight `cb*`
custom events are the type object's callback interface (§7).

### 4.3 The DOM contract the JS relies on

- **Find a question:** `cbj('.question[data-question-id='+id+']')`
  (`configurator.getQuestionDiv`, `:1389`), or `#question-<id>`.
- **Type dispatch:** the `type-<name>` class (e.g. `.question.type-slider`) and `data-question-type`.
- **Selection state on the wrapper:** written by `updateSelection` (`:1155-1156`):
  `question.data('selection', selection); question.data('outputValue', outputValue);`.
- **Applying/greying:** `.applying-question` / `.non-applying-question` on the wrapper;
  `.applying-answer` / `.non-applying-answer` on `#answer-<id>`. `display_while_disabled` decides
  hide vs grey (`hide-non-applying` / `grey-out-non-applying`).
- **Selected option:** `.selected` on the `.answer`, and `#answer-input-<id>` `.prop('checked', …)`.
- **Validation:** `.has-error` on the `.form-group`; message HTML into `.validation-message-target`.
- **Global config:** `#configurator-data[data-json]` via `getConfiguratorData`/`setConfiguratorDataItem`.

### 4.4 Reacting to user input

Each type's handlers are attached in `init` (document-delegated) or `initEach` (per question), and
all converge on **`configurator.sendSelectionToServer(questionId, selection)`**. Highlights:

- **checkbox / radiobuttons / images / dropdown** — `change` on the input; toggle `.selected`; send
  the answer id (checkbox sends `val()` when checked, `''` when unchecked).
- **textbox / textarea** — `input` **delayed 400 ms** through `configurator.scheduleSelectionSend()`.
- **slider** — range and text box mirror each other; store on `change`, or on the text input's
  `input` **delayed 700 ms** (`scheduleSelectionSend()`); the range only sends if the value changed.
- **colorpicker** — Spectrum's `change` sends immediately; `move` sends **delayed 400 ms**.

  Every delayed store goes through `configurator.scheduleSelectionSend(key, send, delayMs)` rather
  than a bare timeout, so the configurator knows it is pending: `isSettled()` answers false while it
  waits, and `flushScheduledSelectionSends()` sends it at once - add to cart, page navigation
  (`queueRequest`) and an upload do that before they act.
- **calendar** — the datepicker's `onSelect` sends the picked date. The limits stand on the question's
  wrapper as `data-min-date` / `data-max-date` (`YYYY-MM-DD`, absent without a limit) and as
  `.cb-earliest-date` / `.cb-latest-date` below the field; `onValidationChange` moves both when a
  calculated limit changes (`setLimit()`).

  The server decides: `ConfigboxQuestionCalendar::getMinimumValue()` / `getMaximumValue()` return the limit
  as `YYYY-MM-DD` from `calendar_validation_type_min|max` - `days` (from today), `date` (fixed) or
  `calculated` (`calendar_calc_min|max`, a calculation returning a date; a small number is taken for a
  mistaken day count, logged and ignored) - and `isValidValue()` refuses a date beyond them on every
  surface. `getStructure` hands them out as `constraints.min` / `max`. A stored date that falls outside
  later is inconsistent, and the question's `behavior_on_inconsistency` applies.

  Storing refuses a fixed limit that is no real date and a latest date before the earliest
  (`ConfigboxModelQuestions::validateCalendarLimits()`). `getInitialValue()` leaves out a default date
  beyond a limit that is not calculated.
- **choices** — `change` on the radio sends the choice text; `keyup` on the custom field sends when
  it changes (and checks its radio).
- **upload** — drag/drop or browse builds a `FormData` and its **own** `XMLHttpRequest` with a
  progress bar (it needs multipart, so it is not `sendSelectionToServer`), but it is queued like
  every other selection through `configurator.enqueueSelectionRequest()` (§4.5): it sends pending
  delayed stores first, counts as a round-trip (`serverRequestSent`), and fires
  `serverResponseReceived` with the parsed JSON when done. Remove-file sends `''`.

> **There is no batch.** Each change sends exactly one question's value. The client keeps no list of
> all selections to submit — the server is the source of truth.

### 4.5 Concurrency

**Every makeSelection goes through one queue** - `configurator.enqueueSelectionRequest(run)`, used by
`sendSelectionToServer` and by the upload's XHR. A request starts only when the previous one has
answered. Two overlapping requests for one cart position each start from the same configuration and
the one stored last wins, so without the queue a selection could silently vanish (seen with two
widgets storing in the same tick, and with a text answer and an upload made in quick succession -
the file was stored, the cart line never got it).

`configurator.requestsInFlight` counts round-trips (`serverRequestSent` / `serverResponseReceived`);
`isSettled()` is true when nothing is in flight, no delayed store is pending and no input changed
in the last 600 ms. `configurator.queueRequest(fn)` sends pending delayed stores, then runs `fn` once
the whole queue is empty (immediately when it already is) - used for **add to cart**, **page
navigation** and the quote dialog, so those never act on a configuration that is still being
stored. Requests are not aborted or sequence-numbered; the queue keeps them in order.

### 4.5a When a request fails

A request that fails (no connection, a 5xx, an answer that is no JSON) is repeated once after a second, inside
its place in the queue. When that fails too, the answer is **unsaved**: the server may or may not have it.

- The answer stays on the screen; its question says "This answer is not saved yet…" (the same message element
  as a refused entry) and `cbSelectionRequestFailed` fires with `[questionId, selection]`.
- It is sent again after the next request that works, and before anything that needs the stored configuration
  (`queueRequest()`: add to cart, the quote dialog, page navigation).
- `prepareToFinish()` answers false while an answer is unsaved. Magento's own button checks the same in
  `configbox/m2` (`hasUnsavedSelections()`, `resendUnsavedSelections()`, `reportUnsavedSelections()`).
- After three rounds, and at once when trying again cannot help (a 4xx, a session or configuration that is
  gone), nothing is sent any more and the question asks to reload the page.
- A newer answer to the same question replaces the failed one, which is then neither repeated nor reported.

The round-trip counts as ended when `cbSelectionRequestFailed` fires; no `serverResponseReceived` follows. The
event also ends a resend that is no longer needed because a newer answer took its place.

### 4.6 What *does* fetch HTML

Two flows fetch server-rendered markup rather than instructions:
- **Initial paint** — the configurator page is normal server-rendered HTML (§1).
- **Page navigation** — `switchPage` (`configurator.js:367`) requests the next page's HTML
  (`configuratorpage / getPageHtml`, controller `:48`) and injects it, firing `cbViewInjected` so the
  view-asset engine re-runs `initConfiguratorPageEach` and re-binds the new questions.

The per-selection `makeSelection` round-trip (next) carries **no HTML**.

---

## 5. The round-trip, client → server

### The request

`configurator.sendSelectionToServer(questionId, selection, confirmed)` (`configurator.js:959`):

```js
cbj(document).trigger('serverRequestSent');
// optimistic visualization update …
server.makeRequest('configuratorpage', 'makeSelection', {
    languageTag:      server.config.languageTag,
    questionId:       questionId,
    selection:        selection,
    confirmed:        confirmed ? '1' : '0',
    cart_position_id: configurator.getCartPositionId(),
    productId:        configurator.getProductId(),
    pageId:           configurator.getPageId()
}).done(function(response) {
    cbj(document).trigger('serverResponseReceived', [response]);
});
```

(Shortened: a failed request is repeated and then reported, §4.5a.)

`server.makeRequest(controller, task, data)` (`server.js:93`) POSTs to the generic API endpoint —
`server.endpointUrl(controller, task)`, which yields `/{lang}/cbx-api/configuratorpage/makeSelection.html`
on a SEF Joomla site (and falls back to `server.config.urlXhr` when no endpoint template is present,
e.g. SEF off) — with `option=com_configbox&controller=configuratorpage&task=makeSelection&output_mode=view_only&lang=…`
still sent in the body, `dataType: 'json'`. If any value is a `File`/`FileList` it switches to
`FormData` automatically (that's how upload posts its file). It returns the jqXHR promise. The endpoint
mechanism is documented in `platform/joomla/com_configbox_sef_urls.md` §6.

### The server task

`ConfigboxControllerConfiguratorpage::makeSelection()` (`controllers/configuratorpage.php:101`) reads
`questionId`, `selection`, `pageId`, `confirmed`, `languageTag`, then delegates the whole computation
to a helper and JSON-encodes the result:

```php
$response = ConfigboxConfiguratorHelper::getMakeSelectionResponse($questionId, $selection, $pageId, $gotConfirmation);
$this->sendResponse($response);   // → json_encode, application/json
```

`sendResponse()` (`:129`) also calls a global **`postMakeSelection($response)`** if one is defined —
a customization hook to enrich the response before it goes out (`:132`).

### What the server does — `getMakeSelectionResponse` (`configurator.php`, encoded)

This is the entire server-side sequence. It builds an associative array `$response`:

1. **Set up** — cart-position model, `ConfigboxConfiguration::getInstance()`, validate
   `cart_position_id` and `questionExists($questionId)`; on failure set `$response['error']` and return.
2. **Record** `requestedChange` (`{questionId, selection, outputValue}`) and `originalValue` (the
   pre-change selection, for reverting).
3. **Guard** (only if selection is non-empty): `$question->applies()` (rules — else
   `error: 'Question does not apply'`) and `$question->isValidValue($selection)` (validation — else
   the error message).
4. **Inconsistencies** — `ConfigboxRulesHelper::getInconsistencies(...)` simulates the change against
   the rules. If any require confirmation and the client hasn't confirmed, return `inconsistencies`
   + a `confirmationText` and stop (the two-phase confirm, see §6).
5. **Resolve inconsistencies** — for each, either `setSelection(...)` a replacement (→
   `configurationChanges.add`) or clear it (→ `configurationChanges.remove`).
6. **Persist the requested change** — `$configuration->setSelection($questionId, $selection)`,
   `unsetSimSelections()`. (Upload questions get their full file info folded into `requestedChange`
   here.)
7. **Auto-selects / prefills** — `ConfigboxRulesHelper::getAutoSelectItems(...)` → more
   `configurationChanges.add`.
8. **Validation values** — `getDynamicValidationValues($pageId)` → `validationValues` (recomputed
   min/max for calculated bounds).
9. **Item visibility** — `getPageItemVisibility($pageId)` → `itemVisibility` (which questions/answers
   now show/hide).
10. **Missing selections** — `getMissingSelections(...)` for page and product →
    `missingPageSelections` / `missingProductSelections`.
11. **Pricing** — if `ConfigboxPermissionHelper::canSeePricing()`, `getPricing()` → `pricing`.
12. **Display values** (from CBX 4.1) — after the engine, in the controller's `sendResponse()`:
    `ConfigboxQuestion::getPageDisplayValues($pageId)` → `displayValues`, the figures the page's questions show
    (`{questionId: {key: text}}`; absent when there are none, on an error and while a confirmation is open).

Note the ordering: **persist first, then recompute rules → auto-selects → validation → visibility →
pricing** against the new configuration. The rule and calculation engines are ionCube-encoded, but
`getMakeSelectionResponse` itself is part of that engine — `helpers/init.php` loads the plaintext copy
on this dev machine (path-based bypass) and the `helpers/encoded/{13,14,15}/` copy in production; the
public API is identical, so the sequence above is authoritative either way. (See
`technical/com_configbox_rule_engine.md` and `com_configbox_calculation_engine.md`.)

---

## 6. The round-trip, server → client

The `.done` handler fires `serverResponseReceived`, handled by
**`configurator.processServerResponse(event, data)`** (`configurator.js:1008`). The response is a set
of **instructions**, applied in this order:

| Response key | Client action |
|---|---|
| `error` | `showValidationError(requestedChange.questionId, error)` and stop |
| `confirmationText` (+ `originalValue`) | The rule-change dialog (`configbox/dialog`, `cb-dialog-rule-change`, `assets/javascript/configurator.js`); if confirmed, re-send with `confirmed=true`; if cancelled, `updateSelection(...originalValue..., 'system')` to revert |
| `requestedChange` | `updateSelection(questionId, selection, outputValue, 'user')` |
| `validationValues` | `processValidationUpdate(...)` → per-question `cbValidationChange` |
| `itemVisibility` (`{questions:{qid:bool}, answers:{qid:{aid:bool}}}`) | `processItemVisibility(...)` → `cbQuestionActivation`/`Deactivation`, `cbAnswerActivation`/`Deactivation`. An answer's event fires when its state changed - and for EVERY answer of a question that becomes visible in this response: a type's `onQuestionActivation` enables all of the question's inputs, and an answer a rule still rules out had the same state (false) while the question was hidden, so without that it stayed clickable until a reload |
| `configurationChanges` (`add`/`remove`) | `processAutomaticSelections(...)` → `updateSelection(..., 'system')` |
| `displayValues` | `processDisplayValues(...)`: writes each value into the question's `[data-display-value]` elements, then `cbDisplayValuesChange` on the question |
| `pricing` | trigger `cbPricingChange` (also carries each question's `outputValue`/`showInOverview`, refreshing the selections overview) |
| `missingPage/ProductSelections` | store, then fire `cbRequiredPage/ProductSelectionsMissing/Made` |

A real captured response (picking a `radiobuttons` answer, live) — note the top-level `cart_position_id`
and the trailing `htmlConfiguratorControls` a `postMakeSelection` customization added:

```
cart_position_id, requestedChange {questionId, selection, outputValue:"Pendant"},
originalValue, configurationChanges {add, remove}, validationValues,
itemVisibility {questions, answers}, missingProductSelections [], missingPageSelections [],
pricing, htmlConfiguratorControls        ← custom key (§7.4)
```

`updateSelection(questionId, selection, outputValue, source)` (`:1142`) writes the new value onto the
wrapper's `data-selection`/`data-outputValue`, and fires `cbSystemSelectionChange` (when
`source === 'system'`) and always `cbSelectionChange` (`:1160-1178`). The type object's
`onSystemSelectionChange` handler is what reflects a **server-driven** change (an auto-select or an
inconsistency fix) back into that type's control — because the user didn't touch it, so nothing else
would.

`processItemVisibility` compares the response against the cached `questions` blob and only fires
activation/deactivation events for questions/answers whose applying-state actually **changed**; the
engine's own handlers (`:424-455`) toggle the `applying-*`/`non-applying-*` classes, and each type's
handlers enable/disable their inputs. `cbPricingChange` drives the running total, per-answer price
spans, and the selections overview.

**The key asymmetry:** the browser never receives new question HTML from a selection. It receives a
description of *what changed* and mutates the DOM it already has. A custom question type is therefore
responsible for reflecting these instructions into its own markup, through the callback interface
below.

---

## 7. Customization seams

This is where `custom_questions.js` and custom question types plug in. The auto-loaded entry point
is `data/customization/assets/javascript/custom_questions.js` (module id
`configbox/custom/custom_questions`), pulled in by `initQuestions` when it exists (§4.2; the
auto-detection is in `customization/com_configbox_assets_and_amd.md` §2).

### 7.1 Registering a question type

```js
define(['cbj', 'configbox/configurator', 'configbox/server'], function (cbj, configurator, server) {
    "use strict";

    var questionMytype = {
        init:                     function () { /* once per page: document-delegated handlers */ },
        initEach:                 function () { /* optional: per question, every paint (idempotent!) */ },
        onSystemSelectionChange:  function (event, questionId, selection) { /* reflect a server-driven change */ },
        onQuestionActivation:     function (event, questionId) { /* question now applies */ },
        onQuestionDeactivation:   function (event, questionId) { /* question no longer applies */ },
        onAnswerActivation:       function (event, questionId, answerId) {},
        onAnswerDeactivation:     function (event, questionId, answerId) {},
        onValidationChange:       function (event, questionId, minMax) { /* new min/max */ },
        onValidationMessageShown: function (event, questionId, message) {},
        onValidationMessageCleared: function (event, questionId) {}
    };

    configurator.registerQuestionType('mytype', questionMytype);
});
```

`registerQuestionType(type, obj)` (`configurator.js:596`) **requires all of** `init`,
`onQuestionActivation`, `onQuestionDeactivation`, `onAnswerActivation`, `onAnswerDeactivation`,
`onSystemSelectionChange`, `onValidationChange`, `onValidationMessageShown`,
`onValidationMessageCleared` — it **throws** if any is missing, listing them, even if your type
doesn't need them (stub them empty). `initEach` is optional. `registerQuestion` is a **deprecated
alias** (`:585`). The `type` string must match the question's `question_type` /
`data-question-type` — a page with an unregistered type throws in `initQuestions` (§4.2).

The stub the product ships at `data/_customization/assets/javascript/custom_questions.js` registers a
`headingonly` type (all-empty handlers) and a full `lof` (length-of-something) type — read it as a
worked template. Its `lof` type shows the whole pattern: bind inputs in `initEach`, POST to a custom
controller task via `server.makeRequest('bcconfigurator', 'storeLofValues', data)`, and then call
`configurator.sendSelectionToServer(questionId, JSON.stringify(response.values))` so the **standard**
rule/pricing round-trip still runs for the stored value.

### 7.2 The client API a custom type can call

| Function | Purpose |
|---|---|
| `configurator.sendSelectionToServer(questionId, value)` | run the standard `makeSelection` round-trip for a value |
| `configurator.getCartPositionId()` / `getProductId()` / `getPageId()` | current context ids |
| `configurator.getCurrentSelection(questionId)` | the question's stored value |
| `configurator.getQuestionDiv(questionId)` | the `.question` wrapper |
| `configurator.getQuestionPropValue(questionId, prop)` / `questionHasProperty(...)` | read a question setting from the config blob |
| `configurator.getConfiguratorData(key)` / `setConfiguratorDataItem(key, val)` | read/update the `#configurator-data` blob |
| `server.makeRequest(controller, task, data)` | the XHR primitive → jqXHR promise (auto-`FormData` for files); posts to the `/cbx-api/…` endpoint, see `platform/joomla/com_configbox_sef_urls.md` §6 |

### 7.3 The custom events (all triggered on `document` unless noted)

Beyond the eight per-type callbacks (which are these same events, bound to the wrapper), a
customization can `.on(...)` any of these globally:

- **Round-trip:** `serverRequestSent`, `serverResponseReceived` (`configurator.js:961`, `985`),
  `cbViewInjected` (fired after XHR HTML injection).
- **Selection:** `cbSelectionChange` (any change), `cbSystemSelectionChange` (server-driven only)
  (`:1168`, `:1178`).
- **Visibility:** `cbQuestionActivation`, `cbQuestionDeactivation`, `cbAnswerActivation`,
  `cbAnswerDeactivation` (`:1224-1258`).
- **Validation:** `cbValidationChange` (`:1193`), and — which a custom type can also **trigger** to
  drive its own message UI — `cbValidationMessageShown` / `cbValidationMessageCleared`
  (`:1110`, `:1123`).
- **Pricing:** `cbPricingChange` (`:1060`).
- **Required-selection gates:** `cbRequiredPageSelectionsMissing`/`Made`,
  `cbRequiredProductSelectionsMissing`/`Made` (`:1071-1093`).
- **Page nav:** `cbPageSwitchStart`, `cbPageSwitchEnd` (`:373`, `:381`).

### 7.4 Server-side seams

- **`postMakeSelection(&$response)` — extend the response.** A global function (define it in a
  `system_overrides/` file); `sendResponse()` calls it with the response **by reference** so you can
  add keys to the `makeSelection` JSON (`controllers/configuratorpage.php:132`). The keys can be
  anything, **including a server-rendered HTML fragment** — pair it with a `serverResponseReceived`
  listener that reads your key and injects it. This is the canonical way to push extra state through
  the per-selection round-trip. Real-world example (Beta-Calco):

  ```php
  // system_overrides/postMakeSelection.php — runs after every makeSelection
  function postMakeSelection(&$response) {
      ob_start();
      KenedoView::getView('ConfigboxViewBcconfiguratorcontrols')->display();
      $response['htmlConfiguratorControls'] = ob_get_clean();   // a custom key
  }
  ```
  ```js
  // custom JS — consume the custom key on every response
  cbj(document).on('serverResponseReceived', function (e, response) {
      if (response.htmlConfiguratorControls) {
          cbj('.sticky-wrapper-controls').replaceWith(response.htmlConfiguratorControls);
      }
  });
  ```
  So while the *built-in* keys are instructions rather than markup (§6), a customization is free to add
  markup — the "no HTML" rule is about the core payload, not a hard limit.
- **A custom controller task** — as the `lof` example does, POST to your own
  `controller/task` via `server.makeRequest`, do type-specific work, then feed the result back into
  the standard flow with `sendSelectionToServer` (so rules/pricing still re-run for the stored value).
  New controllers go in `data/customization/controllers/` (see
  `customization/com_configbox_overriding_controllers_and_models.md`).
- **Custom template / view class** for the type's markup — a `question_<type>` template override or a
  `ConfigboxViewQuestion_<Type>` view (`customization/com_configbox_overriding_views_and_templates.md`).
- **A custom question model** — `ConfigboxQuestion<Type>` in `classes/question_types/` (or the
  customization dir) to control `applies()`, `isValidValue()`, `getOutputValue()`, `getSku()` (the
  SKU frozen onto the order line), storage normalization, etc.

> **`initEach` must be idempotent.** A question can be (re)initialized on every paint and every XHR
> view injection. Scope your work to the current question, and guard already-wired nodes with a marker
> class — the same rule as the view-asset engine's `…Each` init calls.

---

## 8. Gotchas & things to know

- **The response has no *question* HTML (by default).** Per-selection updates are JSON instructions;
  the client mutates the DOM. Don't expect `makeSelection` to return re-rendered questions — but note a
  `postMakeSelection` customization *can* add HTML (§7.4).
- **Selection sends are serialized.** One queue for every makeSelection (§4.5). A custom type that
  delays its store must use `configurator.scheduleSelectionSend()`, not a bare timeout, or add to
  cart can run before the store is sent. A custom type that posts its own request must queue it with
  `configurator.enqueueSelectionRequest()`.
- **The `#configurator-data` blob and the response are both extensible.** Integrators add their own
  keys — a view override can add to the initial blob (Beta-Calco ships `isLoggedIn`,
  `originalProductId`, analytics ids, …), and `postMakeSelection` adds to each response. Read the blob
  with `getConfiguratorData(key)`; read response keys in a `serverResponseReceived` handler.
- **Custom question modules compose with core, they don't replace it.** A customization's configurator
  JS is a *separate* AMD module that **depends on** `configbox/configurator` (e.g. Beta-Calco's
  `configbox/custom/configurator`), so the core `processServerResponse`/`updateSelection` still run and
  the custom module layers extra behavior on top — it does not shadow the core module.
- **`checkbox` renders one answer; `images` flips to a checkbox for one answer.** Type behavior isn't
  a pure function of the control — it depends on the answer count too.
- **Value addressing varies by type.** Choice types have a real input `name` (`question-<id>` /
  `choice-<id>`); free-value types carry their value only in a CSS-id-addressed field. Read each type
  by its own selector.
- **Upload is the odd one out.** It bypasses `sendSelectionToServer` (multipart), builds its own
  `FormData` XHR in the selection queue, and triggers `serverRequestSent` / `serverResponseReceived` by
  hand. Its payload keys are maintained inline — keep them in sync with the standard path if you touch
  it, and keep its `X-Requested-With` header (Magento refuses the upload without it).
- **Every type on a page must be registered**, and a registered object must implement all nine
  required methods or registration throws. Stub the ones you don't need.

---

## See also

- `customization/com_configbox_assets_and_amd.md` — the AMD loader, the `custom_questions.js`
  auto-entry-point, and the view-asset engine (`initConfiguratorPage…` init calls).
- `customization/com_configbox_overriding_views_and_templates.md` — overriding a `question_<type>`
  template or the shared `question/` sub-templates (the 5-slot precedence chain).
- `customization/com_configbox_custom_properties.md` — the admin-form side of question/answer fields
  (Kenedo properties), distinct from the frontend question *types* here.
- `technical/com_configbox_rule_engine.md` — `applies()` / `getInconsistencies()` / `getAutoSelectItems()`
  internals (the encoded rules engine).
- `technical/com_configbox_calculation_engine.md` — `getDynamicValidationValues()` and calculated
  min/max (the encoded calc engine).
- `functional/com_configbox_configurator_building.md` — the admin view of building
  Product → Pages → Questions → Options.
- `assets/debug/JsonResponses.min.js` — the JSDoc reference for the `makeSelection` response shape
  (`JsonResponses.configuratorUpdates`).
- Key source: `assets/javascript/configurator.js`, `assets/javascript/questions.js`,
  `assets/javascript/server.js`, `views/configuratorpage/view.html.php`,
  `views/question/view.html.php`, `views/question_*/tmpl/default.php`,
  `controllers/configuratorpage.php`, `helpers/encoded/<v>/configurator.php` (encoded — see §5),
  `classes/ConfigboxQuestion.php`,
  `classes/ConfigboxAnswer.php`, `classes/ConfigboxConfiguration.php`,
  `models/cartposition.php` (`getPricing`, `getPageItemVisibility`, `getDynamicValidationValues`,
  `getMissingSelections`).