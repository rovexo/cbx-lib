# Customization — Assets (CSS) & JavaScript (ES modules and AMD)

How to add your own **CSS** and **JavaScript** to the CBX frontend/admin without a build step. Two
things make this different from a normal Joomla extension: there is **no bundler/build pipeline** — the
scripts are served one by one, as **ES modules** that import each other by name — and CBX has a small set
of **auto-detected customization entry points** plus a per-view/per-property asset-injection engine that
also works for XHR-loaded views. This guide maps all of it.

**Your scripts in the AMD format keep working.** Before CBX 4.2 every script was an AMD module
(`define([...], function() {})`), loaded by RequireJS. The component's own scripts are ES modules now; a
script of yours can be either, and both kinds can use each other (§3). Nothing has to be rewritten.

Read `com_configbox_customization_overview.md` first. For attaching CSS/JS to a *specific property type*,
see `com_configbox_custom_properties.md` §8 — this guide covers the install-wide entry points and the
loader; that one covers per-property asset hooks. All paths are relative to the component
root `docroot/components/com_configbox/`.

---

## 1. The mental model

- **No build step.** There is no webpack/rollup/npm bundling for the component. Every script is a file of
  its own, loaded when something asks for it.
- **Modules have names, and the page's import map says where each name is.** `configbox/questions` is
  `assets/javascript/questions.js`, `cbj` is the component's jQuery, `configbox/custom/gallery` is
  `javascript/gallery.js` in your customization assets. The server writes the map
  (`ConfigboxViewHelper::getScriptModules()`): it adds `.min` and the cache buster to each URL, so a
  script never spells out a path. One name is one URL, which is what makes a module exist once on a page.
- **Three ways to get a module**, all by its name:

  ```js
  import questions from 'configbox/questions';                          // in an ES module
  cbimport('configbox/questions').then(function (questions) { });      // anywhere: a promise
  cbrequire(['cbj', 'configbox/questions'], function (cbj, questions) { });   // anywhere: a callback
  ```

  What you get is the module's default export — the same object the AMD module used to return.
- **The loader is `assets/main.js`.** It sets up `cbimport` and `cbrequire`, runs the init calls of the
  views (§4) and loads RequireJS only when a script in the AMD format is asked for. A page whose scripts
  are all ES modules never loads RequireJS.
- **A server→client config gateway.** The server writes its settings for the scripts as JSON into the page
  (the element `#cb-app-config`); the module `configbox/server` has them as `server.config` (no extra
  XHR). Two of the values are the XHR endpoints: `urlEndpointBase` (a
  `/…/cbx-api/__CONTROLLER__/__TASK__` template) and the `urlXhr` fallback — `server.js` posts every
  `request`/`submitForm`/`injectHtml`/… call to the resolved endpoint. See
  `../platform/joomla/com_configbox_sef_urls.md` §6.
- **The `configbox/custom` names** are your customization JS dir, so any script under it is loadable by
  name.
- **Auto-detected entry points.** Certain customization files load automatically just by **existing** — no
  registration. (`custom.css`, `custom.js`, `custom_questions.js`.)
- **A view-asset engine.** Each rendered view declares its stylesheets and JS init-calls; the loader injects
  them, de-duplicated, on first paint **and** on later XHR injection. Properties plug into the same engine.

**Browsers:** import maps need Chrome/Edge 89, Firefox 108 or Safari 16.4 (March 2023) or later.

---

## 2. The auto-detected entry points (drop a file, done)

The simplest customization: create one of these files and it loads everywhere, no config or registration.

| File | Loads as | Trigger |
|---|---|---|
| `data/customization/assets/css/custom.css` | a global stylesheet, always the **last** CBX stylesheet, so it can override | `file_exists()` check in `KenedoView::getStyleSheetUrls()`; kept last as below |
| `data/customization/assets/javascript/custom.js` | the module **`configbox/custom/custom`**, loaded at app start | `requireCustomJs` flag set by `file_exists()` (`helpers/view.php`, `getAmdLoaderJs()`); loaded in `main.js` |
| `data/customization/assets/javascript/custom_questions.js` | a second auto entry point for question/configurator JS | `requireCustomQuestionJs` flag (same place) |

**`custom.css` stays last, also with several views on a page and with views that arrive later.** Each view
lists its stylesheets with `custom.css` at the end. When a second view on the page adds a stylesheet (the chat
advisor, the sign-in form, a question type), the platform moves `custom.css` behind it again
(`KenedoPlatform::getUrlsWithCustomCssLast()`). A stylesheet that a view brings by XHR goes into the page *before*
`custom.css` (`insertStylesheet()` of `configbox/server`; `main.js`, `kenedo.addStylesheet()` and the dialogs use
it). So a rule in `custom.css` with the same specificity as core's wins. A script of yours that loads a stylesheet
should call `server.insertStylesheet(url)` too. Host template stylesheets can still come after `custom.css`.
On Joomla, WordPress, Magento and standalone alike. (Before this release, a view after the first one, and every
view loaded by XHR, put its stylesheet *after* `custom.css`.)

So:

```css
/* data/customization/assets/css/custom.css — site-wide style overrides, loaded last */
#com_configbox .cb-configurator-help { background: #f5f7ff; padding: 1rem; }
```

```js
// data/customization/assets/javascript/custom.js  (module name: configbox/custom/custom)
import cbj from 'cbj';                     // cbj is CBX's namespaced jQuery

cbj(document).on('click', '.cb-configurator-help', function () { /* … */ });
// Use document-delegated handlers here: this module loads once at app start.
```

The same in the AMD format, which works as before:

```js
define(['cbj'], function (cbj) {
    'use strict';
    cbj(document).on('click', '.cb-configurator-help', function () { /* … */ });
});
```

> `custom.js` is your **global init module** — loaded once per page. Use document-delegated event handlers
> (`cbj(document).on(...)`) so they survive XHR view injection. For per-view/per-property init that must run
> on each injection, use the view-asset engine (§4) or property hooks (custom-properties §8), not here.

---

## 3. Loading your own modules — the `configbox/custom` names

Any script under `data/customization/assets/javascript/` has the name
`configbox/custom/<path-without-.js>`:

```
data/customization/assets/javascript/widgets/gallery.js   ⇒  module name  "configbox/custom/widgets/gallery"
```

**As an ES module** — what it exports as default is what others get:

```js
// data/customization/assets/javascript/widgets/gallery.js
import cbj from 'cbj';
import configurator from 'configbox/configurator';

export default {
    init: function (view) { /* wire up gallery within `view` */ }
};
```

**Or in the AMD format** — what the function returns is what others get:

```js
define(['cbj', 'configbox/configurator'], function (cbj, configurator) {
    return {
        init: function (view) { /* wire up gallery within `view` */ }
    };
});
```

Either way, get it from anywhere (your `custom.js`, a property's `getJsInitCalls*`, another module):

```js
cbrequire(['cbj', 'configbox/custom/widgets/gallery'], function (cbj, gallery) { gallery.init(cbj(document)); });
```

### The two formats together

| | ES module | AMD module |
|---|---|---|
| How CBX tells | the file has an `import` or `export` statement at the start of a line | everything else |
| Is loaded by | the browser, through the import map | RequireJS, which `main.js` loads at the first such script |
| Gets a component module | `import x from 'configbox/x'` | in its `define([...])` list, as ever |
| Gets a module of yours in the other format | `cbrequire([...])` or `cbimport()` where it is used (it cannot `import` an AMD module) | in its `define([...])` list |
| Can be named in `getJsInitCallsOnce/Each()` | yes: `'configbox/custom/widgets/gallery::init'` | yes, the same |

A module exists once on the page whichever way it was asked for: an AMD module that lists
`configbox/configurator` gets the very object the component's ES modules import.

**After adding an ES module** to the folder, the import map picks it up by itself (the list is kept in the
cache and renewed when a script of the folder changes). A browser that already has the page open needs a
reload.

**From AMD to an ES module.** There is no need to, but a tool does it for a script or a folder:

```bash
node build/amd-to-esm.mjs <file or folder>           # says what it would do
node build/amd-to-esm.mjs --write <file or folder>   # does it
```

The tool is in the component's repository (`build/`), not in a release package. It turns the
`define([...])` list into `import` lines and the `return` into `export default`, and leaves
alone, with the reason, what it cannot convert safely: a script that lists a library which is no ES module
(`cbj.ui`, `cbj.chosen`, a payment provider's script by URL), or one that returns in the middle. It needs
the `typescript` npm package to read the scripts. An ES module is always in strict mode: a variable
without `const`/`let` is an error there.

### Names you can use

**`cbj`** (namespaced jQuery 3.7 — always use this, not a global `$`), `bootstrap` (Bootstrap 5) and
`cbj.bootstrap` (its jQuery plugins), `tomselect`, `configbox/sortable`, `configbox/dragdrop`,
`configbox/calendar`, `configbox/colorpicker`, plus the app modules (`configbox/server`,
`configbox/configurator`, `configbox/cart`, `configbox/user`, …): every file in `assets/javascript/` is
`configbox/<file name>`, and `kenedo` is the framework's script. Through `cbrequire` or an AMD
module's list only: `cbj.ui` and `cbj.chosen` (below) and `tinyMCE`.

The libraries set no global: `window.jQuery`, `window.bootstrap` and `window.TomSelect` are the host's or
nothing. Bootstrap 5 dispatches native events: listen with
`element.addEventListener('hidden.bs.modal', …)`, not with jQuery's `.on()`.

**Bootstrap keeps to `.cb-content`.** Bootstrap serves its data attributes (`data-bs-toggle`,
`data-bs-dismiss`) with listeners on the whole document, and many hosts load a Bootstrap of their own
(Joomla's back office and templates, WordPress themes). Two copies answering one click toggle a menu
twice: it opens and closes at once. So the component's copy answers data attributes only inside
`.cb-content` - the wrapper its Bootstrap styles stand under - and leaves the host's markup to the host
(`configbox/bootstrapScope`; the name `bootstrap` is `assets/javascript/bootstrap.js`, which loads the
library `bootstrap.library` within that scope). Components you create in a script
(`new bootstrap.Modal(element)`) work anywhere. A modal told to close while it still fades in closes as
soon as it is there; Bootstrap itself would ignore the call. If your own markup with Bootstrap data attributes
stands outside `.cb-content`, widen the scope from a custom script:

```js
import scope from 'configbox/bootstrapScope';
scope.selector += ', .my-own-wrapper';
```

### `cbrequire` and `cbimport`

- `cbrequire(['a', 'b'], function (a, b) {}, function (error) {})` — loads and calls back; the third
  argument is optional. It is called when a module did not load (not when your callback throws: that
  is an error of the page, in the console). A module that did not load is tried again the next time it
  is asked for - a payment provider's script after a network fault, say.
- `cbrequire('a')` — a module that is loaded already, at once; throws when it is not.
- `cbrequire.defined('a')` — whether it is loaded; `cbrequire.specified('a')` — whether it was asked for.
- `cbrequire.toUrl('configbox/custom/pictures/a.svg')` — the URL of a file beside your scripts.
- `cbimport('a')` — a promise of the module.

Both exist once `main.js` has run. An inline script in a template that may run earlier waits for it:
`document.addEventListener('cbx:view-ready', …)` (§4), or a check for `typeof window.cbrequire`.

### Dragging: `configbox/sortable` and `configbox/dragdrop`

The component moves things by dragging with two small modules of its own. They work with a mouse, a finger
and a pen (Pointer Events), need no stylesheet of their own, and are there for your modules too.

**`configbox/sortable`** reorders the children of an element, or the columns of a table. What is dragged
stays in the page and is shifted with the pointer, so a table row keeps its widths and a field its value.

```js
cbrequire(['configbox/sortable'], function (sortable) {

    const list = sortable.make(document.querySelector('.my-list'), {
        items: 'li:not(.my-add-row)',       // which children move; all of them when left out
        handle: '.my-grip',                 // where to grab; the whole item when left out
        onStart: function (item) {},        // return false to refuse the drag
        onUpdate: function (item) {}        // the order changed
    });

    list.toArray();                         // the ids of the items, in order
    list.disable();                         // while you store the order
    list.enable();

    sortable.makeColumns(document.querySelector('table.my-table'), {
        columns: 'th.my-column',            // the cells of the first row whose columns move
        handle: '.my-grip'
    });

});
```

| | |
|---|---|
| Events (on the element, bubbling) | `cbx:sort-start` (cancel it to refuse the drag), `cbx:sort-update`, `cbx:sort-end`; `event.detail.item` is the item, for columns the cell of the first row |
| Classes | `cb-sortable` on the element, `cb-sortable-handle` on a grip, `cb-sorting` on what is dragged (for a column: each of its cells), `cb-sorting-active` on `<html>` meanwhile, `cb-sortable-disabled` while disabled |
| Keys | Escape puts the item back |
| Lists in lists | each list is made sortable by itself; a press belongs to the innermost one |

`sortable.get(element)` gives the object of an element that is sortable already. The component's own
lists can be listened to the same way: the record lists (`.cb-list--sortable tbody`), the product tree
(`.cb-tree-page-list`, `.cb-tree-question-list`, `.cb-tree-answer-list`) and the price table
(`.cb-matrix-table`) all send these events.

**`configbox/dragdrop`** drags a thing onto a place. A copy follows the pointer; a drop outside every
place glides back. The rule editor and the formula editor build their chips with it.

```js
cbrequire(['configbox/dragdrop'], function (dragdrop) {

    dragdrop.makeDraggable(cbj('.my-chip'), {
        opacity: 0.8,
        start: function (event, ui) {},     // `this` is the chip; a good moment to show the places
        stop: function (event, ui) {}       // after the drop, or after the glide back
    });

    dragdrop.makeDropZone(cbj('.my-place'), {
        hoverClass: 'drag-over',
        drop: function (event, ui) {}       // `this` is the place; ui.helper is the copy, ui.draggable the chip
    });

});
```

| | |
|---|---|
| Events (bubbling) | `cbx:drag-start` and `cbx:drag-stop` on the thing (`detail.helper`; on stop also `detail.dropped`), `cbx:drop` on the place (`detail.draggable`, `detail.helper`) |
| Classes | `cb-draggable` on a thing, `cb-dragging` on the copy, `cb-drop-zone` on a place, `cb-dragging-active` on `<html>` meanwhile |
| Keys | Escape gives the drag up |

`ui.helper` and `ui.draggable` are jQuery objects, the way jQuery UI handed them over, and the classes
`ui-draggable-handle` and `ui-draggable-dragging` are still set: selectors written for the old editors
keep matching.

### A calendar: `configbox/calendar`

The date question's calendar is a module of the component's own, and yours to use: a month to pick a day
from, with an earliest and a latest date, in the reader's language, for mouse, finger and keyboard.

```js
cbrequire(['configbox/calendar'], function (calendar) {

    const place = document.querySelector('.my-calendar');   // an empty element; the calendar is drawn into it

    calendar.open(place, {
        selected: '2027-01-12',             // YYYY-MM-DD; nothing is marked when left out
        minDate: '2026-12-31',              // days before it cannot be picked
        maxDate: '',
        firstDay: 1,                        // 0 Sunday, 1 Monday; the language's own when left out
        locale: 'de-DE',                    // month and day names; the page's language when left out
        isDayAllowed: function (date) {     // a Date; false greys the day out
            return date.getDay() !== 0;
        },
        onSelect: function (iso) {          // '2027-01-14'
            calendar.close(place);
        }
    });

    calendar.setDate(place, '2027-02-01');                  // or null for no date
    calendar.setLimits(place, {minDate: '2027-01-05'});     // also while it is open
    calendar.isOpen(place);

    calendar.formatDate('d.m.yy', calendar.parseIso('2027-01-04'), 'de-DE');    // 4.1.2027
    calendar.toIso(new Date());

});
```

| | |
|---|---|
| Events (on the element, bubbling) | `cbx:calendar-options` before it shows: `detail.options` is what `open()` got and may be changed; `cbx:calendar-select` when a day is picked (`detail.date`, cancel it to refuse the day); `cbx:calendar-month` when another month shows (`detail.year`, `detail.month` from 1); `cbx:calendar-open`, `cbx:calendar-close` |
| Classes | `cb-cal` on the calendar, `cb-cal-header`, `cb-cal-title`, `cb-cal-month`, `cb-cal-year`, `cb-cal-prev`, `cb-cal-next`, `cb-cal-grid`, `cb-cal-cell`, `cb-cal-day`, with `-today`, `-selected` and `-disabled` on cells and days; `cb-cal-open` on the element while it is open |
| Keys | The arrows move by day and week, Home and End to the ends of the week, Page Up and Page Down by month (with Shift by year), Enter or Space picks. A day that cannot be picked is skipped |
| Date formats | jQuery UI's letters: `d dd` day, `m mm` month number, `M MM` month name, `y yy` year, `D DD` day name, `'text'` |

The date question's calendar is opened by `configbox/questions`. To change it for a store, listen on the
page - no copy of a core script is needed:

```js
// No deliveries on week-ends, for every date question of the page
document.addEventListener('cbx:calendar-options', function (event) {
    event.detail.options.isDayAllowed = function (date) {
        return date.getDay() !== 0 && date.getDay() !== 6;
    };
});
```

Its looks are in `assets/css/configurator.css` under "Calendar": the `--cb-*` tokens colour it, and
`custom.css` wins over every rule. The names jQuery UI's calendar had (`ui-datepicker`,
`ui-datepicker-month`, `ui-datepicker-next`, `ui-state-disabled`, `ui-state-active`, `hasDatepicker` on
the element ...) are still set beside the new ones, so a selector written for the old calendar keeps
matching. What does not carry over: `.datepicker('option', ...)` on the question's calendar - use the
event above or `calendar.setLimits()`.

### A colour picker: `configbox/colorpicker`

The colour question's picker: a field of saturation and brightness to point into and a bar of hues under
it, for mouse, finger and keyboard.

```js
cbrequire(['configbox/colorpicker'], function (colorpicker) {

    const picker = colorpicker.make(document.querySelector('.my-place'), {
        color: '#0e5a5e',
        labelArea: 'Saturation and brightness',     // what a screen reader says for the field ...
        labelHue: 'Hue',                            // ... and for the bar
        onMove: function (hex) {},                  // while the visitor drags or holds a key
        onChange: function (hex) {}                 // on release
    });

    picker.setColor('#ff8800');                     // sends no event
    picker.getColor();                              // '#ff8800'

});
```

| | |
|---|---|
| Events (on the element, bubbling) | `cbx:color-move` and `cbx:color-change`, with `detail.color` (`#rrggbb`) |
| Classes | `cb-colorpicker`, its parts `cb-colorpicker-area` and `cb-colorpicker-hue`, `cb-colorpicker-handle` on their handles, `cb-colorpicker-active` on a part while it is dragged |
| Custom properties (on `.cb-colorpicker`) | `--cb-colorpicker-hue` (degrees), `--cb-colorpicker-x`, `--cb-colorpicker-y`, `--cb-colorpicker-hue-x` (per cent), `--cb-colorpicker-color` |
| Keys | In the field the arrows change saturation and brightness by 1 %, with Shift by 10 %; Home and End go to the ends of the saturation, Page Up and Page Down change the brightness by 10 %. In the bar the arrows turn the hue by 1 degree, with Shift by 10, Page Up and Page Down by 30 |

In the colour question the picker is drawn into the panel the swatch names in `aria-controls`. The panel's
`data-color` is the colour it starts from, `data-label-area` and `data-label-hue` are the two texts
(`COLORPICKER_AREA`, `COLORPICKER_HUE`). A copy of `question_colorpicker` from before this picker - with
`.wrapper-flat-spectrum` and the field `.spectrum-input` in it - keeps working: the picker is drawn into
that panel, the field is hidden, and both parts are read as "Change colour". Spectrum's own markup
(`.sp-container`, `.sp-dragger` ...) is gone, and with it any style written for it.

### jQuery UI and Chosen for your own scripts

**jQuery UI and Chosen stay in the package** (`cbj.ui`, `cbj.chosen`) for stores whose own scripts use
them. The component itself uses neither any more: prefer the modules above and `tomselect` in new code.

Because no screen of the component needs jQuery UI, no page loads it by itself. A script that uses one of
its widgets names `cbj.ui` in its list, and gets the library and - once per page, before every other
stylesheet - its stylesheet:

```js
define(['cbj', 'cbj.ui'], function (cbj) {
    cbj('.my-list').sortable();
});
```

A script that called `.sortable()` or `.datepicker()` without naming `cbj.ui`, counting on a script of the
component having loaded it, stops working. `configbox:customization:check` on the console finds those
(`script.needs-ui`), and a script that still asks for a library that is gone (`script.gone`): jQuery
Dragtable (`cbj.dragtable`), jQuery UI Touch Punch (`cbj.touchpunch`), Colorbox, Spectrum
(`cbj.spectrum`) and CodeMirror (`codemirror`).

> **Context:** for scripts in the AMD format CBX runs RequireJS under the context `'CB'`. Use
> **`cbrequire`**, not the global `require`, to stay in CBX's context and avoid clashes with other
> software on the page (on Magento the global `require` is Magento's).

---

## 4. The view-asset engine (per-view CSS + JS, XHR-safe)

This is how CBX loads assets for a *specific view*, including views injected by XHR after the initial
page load — the mechanism your properties and custom views plug into.

**Server side:** each rendered `.cb-content` view wrapper carries data attributes — `data-stylesheets`,
`data-init-calls-once`, `data-init-calls-each` — built from the view's `getStyleSheetUrls()` +
`getPropertyStyleSheetUrls()` and its JS init calls. The stylesheet list is **merged, de-duplicated,
minified-variant-resolved and cache-busted** (`getOptimizedStylesheetUrls()` in
`src/Framework/Mvc/View.php`).

**Client side** (`main.js`): on first paint and on every `cbViewInjected` event,
`onViewsInjected()` walks each `.cb-content:not(.view-init-started)` and:

- marks the view **`view-init-started`** immediately, claiming it so the next `cbViewInjected` does
  not walk it again;

- **injects its stylesheets** if not already in `<head>` (de-duped against `#cb-stylesheets`);
- parses each JS init call of the form **`"moduleId::method"`**, `cbrequire`s the modules, and calls
  `module.method(view)` — passing the **view (a jQuery collection)** as the argument;
- runs **`init-calls-once`** at most once per page (tracked in `doneModuleCalls`) and **`init-calls-each`**
  every time the view appears;
- marks the view **`view-init-done`** and fires **`cbViewInitialized`** once those calls have actually run.

### Knowing when a view is ready

**The two markers are a start line and a finish line, and only the finish line means ready.**
`view-init-started` is set *synchronously*, before anything else happens to the view, while the init
calls themselves sit inside an asynchronous `cbrequire` callback. So a view carries
`view-init-started` while its modules are still loading and its handlers do not exist yet.
`view-init-done` is added when they do.

That gap is silent and it bites: CBX's buttons are `<a>` elements with no `href`
(`<a class="… trigger-add-to-cart">`), so a click landing in the gap does *nothing at all* — no
navigation, no console error, nothing to see. Code that waited on the start line therefore worked on
a warm cache and failed on a cold one.

> **Renamed from `view-processed` (2026-08-16).** That name read like a finish line and was used as
> one all over the codebase and the E2E suite; it never was one. The pair `view-init-started` /
> `view-init-done` cannot be misread the same way. If you have a customization keying off
> `view-processed`, it is now `view-init-started` — but check first whether it actually wanted
> `view-init-done`, because that is what almost every such use meant.
>
> **A stale `view-processed` fails SILENTLY, and the failure does not look like a wrong class.** The
> selector simply never matches, so a wait hangs to its full timeout and then reports the *view* it
> was waiting for — it reads as a slow page, not a name that no longer exists. A `hasClass` check is
> worse: quietly always false, with nothing to time out at all. **Grep for the old name; do not
> expect a failing run to point you at it.** (From the Magento port, where two E2E selectors hung to
> a 180 s timeout and the failure named the admin view rather than the class.)

`view-init-done` closes it. It is added, and `cbViewInitialized` fired on `document` with the view
element as its argument, only after every init call for that view has returned:

```js
// In-page: run after ConfigBox has bound the view's handlers.
cbj(document).on('cbViewInitialized', function(event, view) {
    if (view.hasClass('view-cart')) { /* the cart's handlers are live */ }
});
```

```js
// From outside the page (a browser test, a screenshot script): wait for the class.
await page.locator('.kenedo-view.view-cart.view-init-done').waitFor();
```

A view with no init calls at all gets both immediately — there is nothing to wait for. If an init
call throws (a `moduleId::method` that does not exist), the stamp deliberately never lands, so a
waiter fails against *that* view instead of timing out somewhere unrelated later.

> **It means the init calls RETURNED, not that everything they started has settled.** An init call
> that itself `cbrequire`s more modules is still working after it returns, and `view-init-done` is
> already on. Whatever a handler binds *synchronously* is guaranteed — that covers the delegated
> `trigger-…` click handlers, which is what almost every caller actually needs. Anything bound
> deeper needs its own marker, which is exactly what `.questions-init-done` is: `initConfiguratorPage`
> returns (and `view-init-done` lands) two module loads before the question types have bound theirs.

Two narrower markers predate this one and remain, because they answer narrower questions:
`body.cb-admin-ready` (Kenedo's shared admin handlers are bound — set once per page, so it says
nothing about a view injected afterwards) and `.questions-init-done` on the configurator page (every
*question type* has bound its handlers, which happens inside the configurator's own init). What a
visitor chooses or types before that is not lost: the `input` and `change` events of the questions'
fields are dispatched again right after the class lands. A click on a button of yours is not.

You rarely call this engine directly. You **feed** it via:

- **Property assets** — `getStyleSheetUrls()` / `getJsInitCallsOnce()` / `getJsInitCallsEach()` on a
  property (the most common path). Fully covered in `com_configbox_custom_properties.md` §8.
- **View assets** — override `getStyleSheetUrls()` on a custom view to add view-scoped CSS (it flows through
  the same pipeline, §2's `custom.css` is appended via this method too).

> **`…Each` must be idempotent.** A view can be injected (and thus initialized) more than once. Scope work
> to the passed `view` and guard already-initialized nodes with a marker class — see the property guide §8
> for the canonical pattern.

---

## 5. Third-party libraries and replacing a module

**A library that is an ES module** (or a module of yours outside the customization assets): name it in the
import map with the global function `cbGetCustomScriptModules()` — name => full URL, with `.js`:

```php
// In a boot/settings file or a system_overrides file (loaded at boot) — see the boot-hooks guide.
function cbGetCustomScriptModules() {
    return array(
        'mylib' => KenedoPlatform::p()->getUrlCustomizationAssets().'/javascript/vendor/mylib.esm.js',
    );
}
```

Then `import mylib from 'mylib'` and `cbrequire(['mylib'], …)` work anywhere.

**Replacing a module of the component.** The same function with the name of a component module makes
every script that imports it get yours instead — write it as an ES module with the same default export:

```php
function cbGetCustomScriptModules() {
    return array(
        'configbox/tilelayout' => KenedoPlatform::p()->getUrlCustomizationAssets().'/javascript/tilelayout.js',
    );
}
```

Prefer the hooks of a module (its events, `registerQuestionType()` and the like) over replacing it: a
replaced module misses what later versions add to the original.

**A library in the AMD or UMD format, or a plain script:** as before, with `cbGetCustomRequirePaths()`
and `cbGetCustomRequireShims()`. Their return values go into the RequireJS configuration:

```php
function cbGetCustomRequirePaths() {
    return array(
        // module id => URL (no .js extension). Point at your customization assets.
        'mylib' => KenedoPlatform::p()->getUrlCustomizationAssets().'/javascript/vendor/mylib.min',
    );
}

function cbGetCustomRequireShims() {
    return array(
        // For non-AMD libs: declare exports/deps so RequireJS can load them.
        'mylegacylib' => array('deps' => array('cbj'), 'exports' => 'MyLegacyLib'),
    );
}
```

Then `cbrequire(['mylib'], function (mylib) { … })` works anywhere, and an AMD module can list it. An ES
module gets it with `cbrequire` where it uses it. **A RequireJS path cannot replace a module of the
component any more** (the component's scripts find each other through the import map):
`configbox:customization:check` reports such a path as `script.replaces-module`.

Define these functions where boot code lives (the customization settings dir or `system_overrides/`) — see
`com_configbox_system_overrides_and_boot_hooks.md`. (For a *property's* JS you usually don't need any of
this — `configbox/custom/...` already resolves your dir, §3.)

---

## 6. Minification & cache busting (what to know)

Both are admin settings (`use_minified_js`, `use_minified_css`, `use_assets_cache_buster`) and are handled
for you — but a few behaviors affect how you ship files:

- **`.min` files are build artifacts, not sources.** In the CBX repos they are gitignored and
  generated by `build/minify-js.sh` / `build/minify-css.sh` (inside the component) at packaging time.
  A release install has them; a development checkout does not — and does not need them:
- **CSS:** when `use_minified_css` is on, the pipeline swaps `foo.css` → `foo.min.css` **only if that file
  exists** (for both system and customization assets, `KenedoView::getOptimizedStylesheetUrls()`). So shipping a `.min.css`
  alongside your `.css` is optional; if absent, your plain file is used.
- **JS:** when `use_minified_js` is on, the import map points every component module at its `.min.js`
  (and RequireJS does the same for the component's few AMD scripts). **Your customization scripts are
  served as you wrote them** — ship plain `.js`, in either format; a `.min.js` beside it is never asked
  for.
- **The settings decide, not the files.** A release package has the `.min.js` files; a development
  checkout has none, so a dev site switches "use minified JS" off.
- **The minifier is esbuild** (`build/minify-js.sh`, since CBX 4.2; Closure Compiler before): each script
  on its own, nothing bundled, for ES2021 browsers. The script names the esbuild version and fetches it
  once with npm, so every release is minified by the same version; nothing is installed by hand.
- **Cache busting** appends `?version=…` to system + customization asset URLs (in the import map, in
  RequireJS's `urlArgs` and on stylesheets). After changing a file, a cache-buster bump (or disabling the buster in dev)
  ensures clients reload it.

---

## 7. Deployment checklist

```
data/customization/assets/
  css/
    custom.css                      ← auto-loaded site-wide, last (override layer)
    <feature>.css                   ← view/property-scoped CSS (referenced from getStyleSheetUrls)
  javascript/
    custom.js                       ← auto-loaded global init module (configbox/custom/custom)
    custom_questions.js             ← auto-loaded question/configurator init module
    <path>/<module>.js              ← any module, ES or AMD → name "configbox/custom/<path>/<module>"
    vendor/<lib>.js                 ← third-party libs (cbGetCustomScriptModules or cbGetCustomRequirePaths)
```

1. **Site-wide tweak?** Drop `css/custom.css` and/or `javascript/custom.js` — they auto-load, no config.
2. **A reusable module?** Put it under `javascript/…` and get it as `configbox/custom/…` (§3). Use
   `cbj`, not a global `$`; use `import` or `cbrequire`, not `require`.
3. **Per-view/per-property assets?** Feed the view-asset engine via property hooks (custom-properties §8) or
   a view's `getStyleSheetUrls()` (§4). Make `…Each` init idempotent.
4. **Third-party library?** Name it with `cbGetCustomScriptModules()` (an ES module) or
   `cbGetCustomRequirePaths()`/`cbGetCustomRequireShims()` (AMD, UMD, plain) in a boot/system-override file (§5).
5. **Ship plain files** — no `.min` needed for `configbox/custom` JS (§6); `.min.css` optional.
6. **Bust the cache** after changes (or disable the buster in dev).
7. **Verify manually** — confirm assets load on a **full page load and after an XHR view injection** (admin
   forms often inject), and that init runs once vs. each as intended. The core's end-to-end suite does not know your customization, so add a test of your own
   ([Testing your customization](com_configbox_customization_overview.md#testing-your-customization)).

---

## 8. Conventions & gotchas

- **No build.** Ship ES modules (`import`/`export default`) or `define(...)` files; there is no bundler.
- **Use `cbj` and `cbrequire`/`import`.** `cbj` is the namespaced jQuery; `cbrequire` and `cbimport` are
  CBX's loader. Don't assume a global `$`/`require`.
- **One format per file.** A file with `import`/`export` is an ES module and must not call `define()`.
- **An ES module cannot `import` an AMD module** (`cbj.ui`, `cbj.chosen`, your own AMD scripts): it gets
  them with `cbrequire` where it uses them.
- **Do not read the loader's insides.** `requirejs.s.contexts.CB`, the tags `#cb-require-tag` and
  `#cb-main-file-tag` are gone or not on every page (`script.loader-internals` in the customization
  check). Use `cbrequire.defined()` and `server.config`.
- **Auto entry points load by existing** — `custom.css`, `custom.js`, `custom_questions.js`. No registration;
  just create them. `custom.css` loads **last** (override-friendly).
- **`configbox/custom/...` are your names** for arbitrary modules → `data/customization/assets/javascript/`.
- **Don't `.min` your custom JS** — it is served as written (§6).
- **`…Each` JS is idempotent**; views inject more than once. Scope to the passed `view`, guard with a marker
  class.
- **Scope your CSS** to `#com_configbox`/the view/property wrapper so it can't leak; `custom.css` is global
  by design but still scope its selectors.
- **Module names, paths and shims need a boot hook** — `cbGetCustomScriptModules`,
  `cbGetCustomRequirePaths` and `cbGetCustomRequireShims` are read at boot; define them where boot code
  runs (§5, boot-hooks guide).

---

## See also

- `com_configbox_custom_properties.md` §8 — attaching CSS/JS to a specific **property type**
  (`getStyleSheetUrls`, `getJsInitCallsOnce/Each`) — the per-property side of the same engine.
- `../technical/com_configbox_configurator_questions.md` — what `custom_questions.js` is *for*: the
  configurator question/answer loop, the `configurator.registerQuestionType()` interface, and the
  `cb*` custom events a question module hooks into (§4, §7).
- `com_configbox_system_overrides_and_boot_hooks.md` — where to define `cbGetCustomScriptModules` and
  `cbGetCustomRequirePaths`/`…Shims` (boot-time functions).
- `com_configbox_overriding_views_and_templates.md` — adding view-scoped CSS via a custom view's
  `getStyleSheetUrls()`.
- `assets/main.js` — the loader: `cbimport`/`cbrequire`, RequireJS on demand for AMD scripts and the
  bridge between the two formats, the view-asset engine.
- `src/Framework/Assets/ScriptModules.php` — which scripts are ES modules and what the import map
  holds; a [service class](com_configbox_service_classes.md) a store can replace.
- `helpers/view.php` — `getScriptModules()` (the import map), `getAmdLoaderJs()` (the settings for the
  scripts, the auto-detected entry-point flags, the `cbGetCustom…` hooks).
- `build/amd-to-esm.mjs` — converts a script from AMD to an ES module; `build/vendor-esm.php` — makes the
  ES module form of the libraries the component brings.
- `../internal/modernization/rewriting-customizations.md` — what changed for existing customizations.
- `src/Framework/Mvc/View.php` — the stylesheet pipeline (`getStyleSheetUrls()`,
  `getOptimizedStylesheetUrls()`).
