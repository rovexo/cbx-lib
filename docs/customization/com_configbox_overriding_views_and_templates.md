# Customization — Overriding Views & Templates

The most common customization task: **change what a screen looks like** without editing core files. This
guide covers the two layers that produce a screen — the **template** (the markup, the usual target) and
the **view class** (the data prep behind it, rarely overridden) — how each resolves, the exact precedence
order (with one important asymmetry between them), what variables a template has, and a worked example.

Read `com_configbox_customization_overview.md` first for the layer map and the resolution rule this guide
specialises. All paths are relative to the component root `docroot/components/com_configbox/`. Source
references are point-in-time (component **3.4.1**) — verify against the code.

---

## 1. View vs. template — which one do you want?

A CBX screen is rendered by two cooperating pieces:

- **The view class** — `views/<view>/view.html.php`, a `KenedoView` subclass. It *prepares the data*:
  loads the record(s), assigns `$this->record` / `$this->records` / `$this->properties`, builds links,
  computes the page title. It decides **what data** the screen has.
- **The template** — `views/<view>/tmpl/<layout>.php`, a plain PHP file. It *renders the markup* using the
  data the view prepared. It decides **how the data looks**.

> **Rule of thumb: 90% of the time you want a template override.** Changing markup, layout, classes, the
> order of fields on a page, adding a wrapper or a bit of static content — all template work. Override the
> *view class* only when you need to change the *data* a screen has (load an extra record, change a query,
> alter the page title logic). Template overrides are smaller and drift less across updates.

---

## 2. Overriding a template (the common case)

### 2.1 The resolution chain

Template selection happens in `KenedoView::renderView()` (`external/kenedo/classes/KenedoView.php:459-506`).
It builds **three candidate paths** and uses the **first that exists**:

```php
$viewName = strtolower( basename( dirname($this->getViewPath()) ) );   // e.g. "product"

$templatePaths['templateOverride'] = KenedoPlatform::p()->getTemplateOverridePath($this->component, $viewName, $template);
                                     // → JPATH_SITE/templates/<active-template>/html/<component>/<view>/<layout>.php
$templatePaths['customTemplate']   = KenedoPlatform::p()->getDirCustomization().'/templates/'.$viewName.'/'.$template.'.php';
                                     // → data/customization/templates/<view>/<layout>.php
$templatePaths['defaultTemplate']  = dirname($this->getViewPath()).'/tmpl/'.$template.'.php';
                                     // → views/<view>/tmpl/<layout>.php   (the shipped core template)

foreach ($templatePaths as $templatePath) {
    if (is_file($templatePath)) { include($templatePath); break; }   // first match wins
}
```

So the precedence, highest first, is:

| Slot | Path | When to use |
|---|---|---|
| **1. Joomla template override** | `templates/<active-template>/html/com_configbox/<view>/<layout>.php` (`general.php:1040`) | Markup that is specific to *one Joomla site template* (the Joomla-native slot). |
| **2. Customization template** | `data/customization/templates/<view>/<layout>.php` | **The platform-neutral, upgrade-safe slot — use this by default.** |
| **3. Core template** | `views/<view>/tmpl/<layout>.php` | The shipped default. Don't edit it; copy it up to slot 2. |

Use **slot 2** (`data/customization/templates/`) for customization work. Slot 1 is the Joomla-specific
escape hatch (handy if the same install runs multiple Joomla templates that need different markup); slot 3
is core and off-limits.

### 2.2 Identifying the view and layout names

You need two names to place a template: the **view name** (the directory) and the **layout name** (the
file).

- **View name** = the core view directory under `views/`. E.g. the product page is `views/product/`, so the
  view name is `product`; the radio-button question widget is `views/question_radiobuttons/`.
- **Layout name** = the value of the `layout` request keyword, defaulting to `default`
  (`renderView()`, `:466-472`). Most views ship a `default.php`; some ship extra layouts
  (`views/product/tmpl/` has `default.php`, `notfound.php`, `metadata.php`). The layout name is sanitised
  against path traversal before use (`:474-475`), so it is always a bare filename.

Therefore, to override the product page's default layout you create:

```
data/customization/templates/product/default.php
```

> **Copy, don't reference.** Start by copying the core template
> `views/<view>/tmpl/<layout>.php` to `data/customization/templates/<view>/<layout>.php`, then edit the
> copy. There is no "parent template" call — your file fully *replaces* the core one for that view+layout.
> Copy **only the one layout file you need to change**; other layouts of the same view keep using core.

### 2.3 What a template can use (`$this` is the view)

The template is `include()`d **inside the view object's scope**, so `$this` is the `KenedoView` subclass
and every property the view prepared is available. The view runs `prepareTemplateVars()`
(`:282-293`) before rendering, which assigns different variables for **list** vs **form/detail** screens:

**Detail/form views** (`prepareTemplateVarsForm()`, `:375-402`) expose:

| In the template | Is | From |
|---|---|---|
| `$this->record` | the loaded record (or `initData()` defaults for a new one) | `:380-385` |
| `$this->properties` | the model's `KenedoProperty` objects (drive the form) | `:390` |
| `$this->pageTitle` | computed page title | `:392-398` |
| `$this->formAction` | the form's submit URL | `:387` |
| `$this->pageTasks` | toolbar tasks (save/delete/…) | `:400` |

**List views** (`prepareTemplateVarsList()`, `:295-373`) expose `$this->records`, `$this->properties`
(listing columns), `$this->pagination`, `$this->filters`/`$this->filterInputs`, `$this->orderingInfo`,
`$this->listingData`, `$this->pageTasks`.

Custom views (your own frontend screens) typically assign their own variables in the view class via
`$this->assign($key, $value)` (`:516-518`) or by setting `$this->foo` directly, then read `$this->foo` in
the template.

> **Escaping is your job.** Templates output directly. Use `hsc()` on every dynamic value
> (`hsc($this->record->title)`); the codebase has no auto-escaping. For property-driven forms, render
> each property through its own output methods rather than reading raw columns — see the property guide.

### 2.4 A worked template override

Suppose you want the product page to show a short "configurator help" banner above the configurator. You
do **not** need new data, so a template override is enough.

1. Find the core template: `views/product/tmpl/default.php`.
2. Copy it to the customization slot: `data/customization/templates/product/default.php`.
3. Edit the copy — add your banner near the top, keeping the rest intact:

```php
<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewProduct */   // $this is the view; see the core template's existing header
?>

<div class="cb-configurator-help">
    <?php echo hsc(KText::_('CB_CUSTOM_CONFIGURATOR_HELP')); ?>
</div>

<?php /* …the rest of the original core template, unchanged… */ ?>
```

That's it: no class, no controller, no core edit. The next component update overwrites
`views/product/tmpl/default.php` but never your `data/customization/templates/product/default.php`, so
your banner survives.

> Because your copy fully replaces the core template, **re-check it after a component update** that
> changed the original `default.php` — your copy won't have picked up the upstream change. Keep overrides
> minimal (ideally a small diff from core) to make this easy. This is the inherent cost of "replace"
> mechanisms noted in the overview.

### 2.5 Parts: overriding one piece of a screen

A large screen is split into **parts**: files in the same `tmpl/` folder that the main template loads
with `$this->renderView('<part>')`. `renderView()` looks a part up through the same three slots as the
main template, so `data/customization/templates/<view>/<part>.php` replaces that one part and the screen's
other parts stay core's. Copy the part you change, not its parent. The customer area is an example:
`default.php` renders `tab_<tab>.php`, `tab_quotes.php` renders `list_filters.php`, `list_quotes.php`,
`list_paging.php` ([Customer area](storefront/customer-area.md#parts-and-what-they-read)).

A part runs inside the view object, like the main template, but **local variables do not travel**:
`renderView()` includes the file in its own scope. What a part needs is a property of the view, set right
before the part is rendered:

```php
<?php // tab_quotes.php
$this->listTab = 'quotes';
$this->listStatuses = $this->quoteStatusLabels;
$this->renderView('list_filters');   // reads $this->listTab, $this->listStatuses
```

An override that renders a part sets the same properties first. Never load a part with
`require(__DIR__.'/part.php')` or a path into core: such a part cannot be overridden, and a copied parent
runs from the customization folder, where `__DIR__` finds nothing.

Three more methods of `KenedoView` (`external/kenedo/classes/KenedoView.php`) cover the cases
`renderView()` does not:

**`renderPartOf($viewName, $template)`: a part that lives with another view.** Two views that show the
same block keep it in one place. The partner area's Company tab shows the customer area's currency card:

```php
<?php // views/commerce2partner/tmpl/tab_company.php
$this->renderPartOf('commerce2customer', 'currency_card');
```

The part is looked up as if `commerce2customer` rendered it (the platform's template override, then
`data/customization/templates/commerce2customer/currency_card.php`, then core's
`views/commerce2customer/tmpl/currency_card.php`), but `$this` in it is the calling view: it reads what the
caller set. So one override changes both screens. It may read only properties that every view rendering it
sets. A missing part throws, as `renderView()` does.

**`KenedoView::findPartPath($component, $viewName, $template)`: a part printed by code outside a view.**
Static. It answers the path of the file to include, in the same order (template override, customization
folder, core), or `''` where there is none. A helper that prints markup uses it, so a store can override
that markup too:

```php
public static function renderAreaTabs(array $tabs, array $urls, $active, array $counts, $label) {
	$id = 'c2p-tabs-1';   // simplified: the helper counts its instances
	ob_start();
	include KenedoView::findPartPath('com_configbox', 'commerce2partner', 'tabs');
	return ob_get_clean();
}
```

Such a part has no `$this` of a view: it reads the helper's local variables (here `$tabs`, `$urls`,
`$active`, `$counts`, `$label`, `$id`). Its doc comment lists them, and an override keeps to that list.
In the component these work this way: `ConfigboxStorefrontCommerceHelper::renderAreaTabs()` (`commerce2partner/tabs.php`)
and `renderAddressPlaceFields()` (`commerce2partner/address_place.php`), `ConfigboxAddressStoreFields::renderFields()`
(`commerce2customer/address_store_fields.php`), `ConfigboxAgentLogHelper` (`agentactivity/entries.php`, `checkmenu.php`),
the licence notices and the help panel's content.

`build/check-template-includes.py` in the component fails on a part loaded by its path instead; run it over your own
code the same way you run it over core's.

**Back-office lists: the empty state and a line under the table.** Every list (the shared listing template
`external/kenedo/tmpl/default-table.php`) asks its view two things, and both look for a template part of the view's
own first, so a store needs no PHP:

| Part / method | What it gives | Default |
|---|---|---|
| `listempty` / `getListEmptyHtml($isFiltered, $resetUrl)` | what shows when the list has no records; the part finds `$this->listEmptyFiltered` and `$this->listEmptyResetUrl` | "Nothing here yet." / "Nothing matches these filters." with the reset |
| `hideListTableWhenEmpty($isFiltered)` (method only) | whether the empty list leaves out its table, so the empty state stands in its place | `false` |
| `listfooter` / `getListFooterHtml()` | a line under the table, above the pagination; `$this->listTotalCount` and `$this->paginationInfo` are there | nothing |

A part `templates/<view>/listempty.php` or `templates/<view>/listfooter.php` in the customization folder is used for
that list only. Example in core: Staff activity (`adminstaffaudit/listempty.php`, `listfooter.php`).

**`getEmbeddedViewAttributes()`: a view's content inside another view.** Some views are shown both as a
page of their own and inside another view (the AI agents and Account security content inside the tabs of
the customer and the partner area). Inside, the content has no wrapper `div.cb-content` of its own, so
`configbox/main` would not run its init calls. The content's root prints these attributes together with the
class `kenedo-embedded-view`:

```php
<?php // views/accountsecurity/tmpl/content.php ?>
<div class="cb-account-security<?php echo $this->embedded ? ' kenedo-embedded-view' : '';?>"<?php echo $this->embedded ? ' '.$this->getEmbeddedViewAttributes() : '';?>>
```

The method answers `data-view-id`, `data-stylesheets="[]"`, `data-init-calls-once` and
`data-init-calls-each` (the view's `getJsInitCallsOnce()` / `getJsInitCallsEach()`, with its properties'
calls), HTML-escaped. `main.js` treats `.kenedo-embedded-view` like `.cb-content`: it runs the calls on a
full page load and after an XHR injection, and fires `cbx:view-ready` with the embedded view's name. The
host view's classes and stylesheets are not repeated. An override of such a content template keeps the
class and the attributes on its root, or the content's scripts do not start.

### Page layouts: an OPT-IN template in the page form's dropdown

The configurator page has a second, gentler mechanism besides replacing its `default.php`: put an
**additional** template file in

```
getDirCustomization()/templates/configuratorpage/<name>.php      e.g. betacalco.php
```

and `<name>` appears as a choice in the **page form's "Template" dropdown**
(`ConfigboxModelTemplates::getConfiguratorPageTemplates()` scans the folder; file names containing
`_` are treated as partials and skipped). The page record's `layoutname` picks it, resolved in

> ⚠️ **A layout the customization does not ship fails SILENTLY, and looks like nothing happened.**
> The lookup is `templates/configuratorpage/<layoutname>.php`, so a page whose `layoutname` names a
> template you do not have simply falls through to the next candidate — on Magento the platform's
> own `magento.php`, elsewhere the stock `default.php`. There is no warning and no log line: the
> configurator renders, the questions work, and only what YOUR template emitted server-side is
> missing. Ship every name your pages actually use — a one-line `require __DIR__.'/default.php';`
> is enough when the variant is a name rather than a different layout — or clear the column.
`ConfigboxViewConfiguratorpage::display()`.

This is how a redesign ships without touching anything else: pages on layout `default` keep the
stock template, and only the pages an admin explicitly switches use yours. Base the file on the
CURRENT `views/configuratorpage/tmpl/default.php` (same override tax as above), wrap your markup in
a marker class the layout's CSS/JS scope to, and let everything else — question rendering, the
`#configurator-data` payload, the finish button — come through unchanged. Worked examples in the
cbx-joomla site customization: `accordion.php` (a wizard flow) and `betacalco.php` (a brand design
with a live product-code bar).

#### The finish buttons: place them, don't build them

"Add to cart" and "Add to a quote" are the component's. A template calls

```php
<?php echo $this->getFinishButtonsHtml(); ?>                                        // Bootstrap btn / btn-primary / btn-outline-secondary
<?php echo $this->getFinishButtonsHtml('my-primary', 'my-btn', 'my-secondary'); ?>  // your own classes
```

and a view rendered inside the configurator page (a summary card, say) renders the same thing with
`KenedoView::getView('ConfigboxViewFinishbuttons')->setButtonClasses(…)->setShowIcons(true)->getHtml()`.
A template that places the two buttons in different spots asks for one of them with a fourth argument,
`getFinishButtonsHtml(…, 'quote')` (or `->setOnly('quote')`); it renders nothing where that button is
not offered, and the quote button keeps the secondary classes wherever the cart is offered. The stock
page does that on a phone's last step: "Add to a quote" beside Back (`navigation.php`), the cart in
the price bar.

That output already decides **which** buttons this visitor gets — the cart, a quote, both, or the sentence why there is none, and whether
the quote asks a visitor to sign in first (only in a store that wants it, `onConfigboxCommerceGuestAllowed`; see `ConfigboxBuyingOptions::forConfigurator()`; change the decision with
the events `onConfigBoxGetOrderBlocker` and `onConfigBoxGetQuoteBlocker`) — and carries the trigger classes the
component's scripts act on. Everything the buttons *do* is the component's too, and the same for both:
`configurator.prepareToFinish()` sends answers still inside their typing delay, reports a missing answer
or an entry the server refused on its question, and brings that question into view through the reveal
contract (`cbQuestionRevealRequest` — a flow that collapses its questions answers it by opening the
step); then the cart or the quote dialog (with the sign-in) takes over.

So a custom template or view never hand-writes a finish button, its JavaScript, or a check of who may
order. Two things keep a custom question type inside this: debounce its stores with
`configurator.scheduleSelectionSend()` (a bare `setTimeout` is invisible to the flush, and a quick click
on a finish button then carts the entry before the last one), and leave the trigger classes alone.

**On Magento** the configurator draws no finish buttons: Magento's **Add to Cart** and CBX's "Add to a
quote" sit in Magento's product page, and a store places them with Magento's layout XML, a theme template or
CSS. See [Moving CBX's buttons on the product page](../platform/magento2/com_configbox_magento2_platform_guide.md#moving-cbxs-buttons-on-the-product-page).

The agent hand-off notice is a sub-template as well: `<?php echo $this->getViewOutput('agenthandoff'); ?>`.

#### The page layout: what a configurator page template must keep

Since 3.8.325 a product picks its **page layout** (product form › *Page layout*, the store's default in
*Settings › Configurator*): where the picture, the overview and the questions go, per screen size. The
view resolves it into `$this->pageLayout`, a `ConfigboxPageLayout` (`helpers/pagelayout.php`), and the
stock `default.php` is little more than a loop over it:

```php
<div class="<?php echo hsc($this->pageLayout->getContainerClasses());?>">
	<?php foreach ($this->pageLayout->getAreas() as $area => $blocks) { ?>
		<div class="<?php echo hsc($this->pageLayout->getAreaClasses($area));?>">
			<?php foreach ($blocks as $block) { ?>
				<div class="<?php echo hsc($this->pageLayout->getBlockClasses($block));?>">
					<?php echo $this->getViewOutput('block_'.$block);?>
				</div>
			<?php } ?>
		</div>
	<?php } ?>
</div>
```

**It is Bootstrap 5's grid.** The container is a `.row` (with `align-items-start`), each area - top,
left, right, as on desktop - is a column (`col-12`, `col-md-N` on a tablet, `col-lg-N` on a desktop;
N is the layout's 3-9 of 12), and each block has a column div of its own inside it, carrying the rest:
`order-N` for the phone's order (only where it differs from the DOM's), `d-none` / `d-md-none` /
`d-lg-none` where the layout hides it, and on a tablet arranged unlike the desktop its own `col-md-N` /
`order-md-N` / `offset-md-N` (the one block beside the questions there is sticky:
`.cb-layout-tablet-sticky`). Keep the
row and the columns inside `.cb-content` - the storefront's Bootstrap is scoped to it. configurator.css
adds only what Bootstrap has no class for: the gutters from the tokens, the areas stacking their blocks
from 768 px (and dissolving - `display: contents` - on a phone and on such a tablet, so the blocks'
columns are the row's), the sticky side column, and `.cb-layout-wide-<size>` (a block across the page:
the picture itself, centred on the page's ground with rounded corners and no panel behind it, keeps all
of itself in view at about 40 % of the screen's height - a fixed height, so nothing moves as it loads; the overview keeps to 45 rem; Back and Next
stay at the start of the line, with the questions).

**Reading order.** The DOM is what a keyboard and a screen reader follow, so the questions come before
the overview: `getAreas()` returns the top area first, then the side holding the questions, then the
other side, and `getAreaClasses()` adds `order-md-N` / `order-lg-N` to put a left area back on the left.
The standard preset (questions on the right) therefore reads heading, steps, questions, picture,
overview, and still shows picture and overview on the left. A template that renders the page itself
keeps that order - render the areas in the order `getAreas()` gives them, not top/left/right.

**A pinned host header: `--cb-sticky-top`.** Sticky columns stop, and questions and the overview are
scrolled to (`scroll-margin-top`), below the host's pinned header. The component measures it:
`configbox/stickytop` (an init call of the configurator and the product page) looks for a header, nav or
a bar whose class says sticky/fixed - outside `.cb-content`, `position: sticky` or `fixed` with a `top`,
at least half the viewport wide, at most half its height - and publishes its bottom edge on `<html>` as
`--cb-host-header-height`, again whenever that bar changes size and on window resize. The offset used is

```css
--cb-sticky-at: var(--cb-sticky-top, calc(var(--cb-host-header-height, 0px) + var(--cb-gap-lg)));
```

so a template that knows better sets **`--cb-sticky-top`** itself, anywhere up the tree (`:root` is
fine) - for a header that only becomes pinned on scroll, or one the measurement cannot see.
`data-cb-obstruction="top"` on a bar makes it count whatever its size, `"none"` (or `"bottom"`) leaves it
out; `window.stickyHeaderHeight` (a number, or a function returning one) is a floor.

The three blocks are sub-templates of their own - `block_visualization.php`, `block_overview.php`,
`block_configurator.php` - so a template that only wants to change one block overrides that one file
(`templates/configuratorpage/block_overview.php` in the customization folder) and keeps the layout. The
`_` keeps them out of the page form's template dropdown.

The contract, for a template that renders the page itself:

- **Ask before rendering a block.** `getAreas()` lists only the blocks the layout shows at some screen
  size; `$this->pageLayout->showsBlock('overview')` answers the same per block. A block switched off
  everywhere is not even prepared: `$this->visualizationHtml` is empty and `$this->selectionsHtml` is
  not rendered (`$this->pricingView->pricing` is still there - the price bar needs the totals).
- **Keep the hooks the scripts look for:** `.cb-configurator-main` (the questions; the page loader
  swaps it to the skeleton, and the page switch scrolls to it), `#cb-configurator-summary` /
  `.wrapper-selections` (the price bar's "View your configuration" link, and `blockPricing` updates it by
  its `.pricing-*` classes), `.wrapper-visualization .visualization` (the composite picture's layers).
  All of them may be absent - the scripts update what is there - but when present they keep their names.
- **The questions' column must not be sticky, nor scroll on its own.** The advisor, the finish
  buttons and the page switch bring a question into view by scrolling the PAGE (with the pinned bars
  measured - `data-cb-obstruction`). A question inside a sticky or `overflow: auto` column is out of
  reach of that scroll. A column beside the questions may be sticky (`.cb-layout-sticky`).
- **A flow that hides questions** (accordion, wizard) answers `cbQuestionRevealRequest` as described
  above - that is what the advisor's "show this question" goes through first, in every layout.
- **Classes, not inline styles.** The arrangement is all in the classes `getContainerClasses()`,
  `getAreaClasses()` and `getBlockClasses()` return - Bootstrap's grid classes plus `.cb-layout-*` -
  and no style attribute. A custom stylesheet keys on them (`.cb-layout-preset-standard`,
  `.cb-layout-area-right`, `.cb-layout-block-overview`, `.cb-layout-wide-desktop` …); it should not set
  `display` or `grid` on the row.
- **The tiles follow the questions' column.** The stock radio-button and picture templates wrap
  `.cb-answers` in `.cb-answers-frame`, a CSS container: text tiles go one per row under 340 px, two
  from 340, three from 620; picture tiles two under 420, three from 420, four from 620 (three while a
  title takes more than two lines), whatever the screen. The count is the custom property `--cb-tiles`
  on `.cb-answers`; a stylesheet may set it. An override of those templates keeps the frame (without it
  the tiles stand one per row, pictures two) and must not put it around the question's dialogs - a container
  holds `position: fixed` inside it.
- **Magento** keeps its own `magento.php` and does not read the layout.

### Prices a template may print

Whether a price shows is decided once, by the customer group and the product's switches. A template that
prints prices asks the view, never the product record or the group:

| Template | Ask |
|---|---|
| `question/*` (answers) | `$this->showRegularPrices`, `$this->showRecurringPrices`; `$this->showPricing` = either. Hidden prices are 0 on the answer |
| `cart/positions.php`, per line | `$this->shownPrices[$positionId]` with `regular`, `recurring`, `questions`, `questionsRecurring` |
| `cart/summary.php`, `cart/phonebar.php` (totals) | `$this->displayPricing`, `$this->displayRecurringPricing` |
| `blockcart/default.php` | `$this->shownPrices[$positionId]` per line, `$this->showPricing` / `$this->showRecurringPricing` for the totals |
| `record/withoutprices.php` | nothing: it is the order overview for a customer who may not see the prices of a cart that is not ordered yet. `record/default.php` is the one with prices |
| anywhere else | `ConfigboxConfiguratorApiHelper::getShownPrices($productId)`, `mayShowCartTotal($cartDetails)`, `mayShowRecordPrices($orderRecord)` |

Data you hand to a script of your own goes through `withoutHiddenPrices($data, $productId)`, or the page
source still names the price.

### The product page slideshow

The product page's media gallery is its own view, `productmedia`, rendered INTO the product page
template as `$this->productMedia` (an HTML string). So there are three places to change it, smallest
first:

- **Only its proportions or colours** — no template at all. The picture area keeps a fixed aspect
  ratio through the CSS variable `--cb-gallery-ratio` (default `4 / 3`); set it in the custom
  stylesheet, e.g. `.cb-gallery { --cb-gallery-ratio: 16 / 9; }`. All other rules are scoped under
  `.cb-gallery` in `assets/css/productmedia.css`.
- **Where it sits on the product page** — override `product/default.php` and move
  `<?php echo $this->productMedia; ?>` (the stock template puts it in `.cb-product-media`, left of
  the title and buttons). Leaving it out removes the slideshow, and with it the product picture.
- **Its markup** — override `productmedia/default.php`. Keep the `data-cb-gallery` root and the
  class names the module looks for (`.cb-gallery-viewport`, `.cb-gallery-slide`, `.cb-gallery-prev`,
  `.cb-gallery-next`, `.cb-gallery-thumb`, `.cb-gallery-expand`, `.cb-gallery-image`,
  `.cb-gallery-embed` / `.cb-gallery-play`) and the `<template id="…-dialog">` of the large view
  (with `.cb-gallery-dialog-image`, `.cb-gallery-dialog-caption`, `.cb-gallery-dialog-counter` and,
  for its small pictures, `.cb-gallery-dialog-thumb[data-index]`), or the navigation, the large view
  and the stop-on-leave stop working.

The same view renders the gallery anywhere else, e.g. in a custom page:
`KenedoView::getView('ConfigboxViewProductmedia')->setProduct($product)->getViewOutput()`. Script
reacting to slide changes listens for the bubbling `cbGallerySlideChange` event. Details:
`docs/technical/com_configbox_product_media.md`.

---

### The phone number field

Every phone number field, storefront and back office, is the view `phonefield`: override
`phonefield/default.php`. Keep `data-cb-phone` on the frame and `.cb-phone-number` on the input inside it. The
view's methods, the texts, an example and what else can be changed:
[Phone numbers, Customizing](../technical/com_configbox_phone_numbers.md#customizing).

---

### The browser title

A view with `public $setsDocumentTitle = true` sets the browser tab's title (`<title>`) when it is shown as a
storefront page: `KenedoView::display()` passes `getDocumentTitleText()` to
`KenedoPlatform::p()->setDocumentTitle()`, and the platform adds the site's name as it always does. The
default is `getPageTitle()`. These views set it: `commerce2customer`, `commerce2partner`, `partnerlocator`,
`approvals`, `quotepricing`, `commerce2company`, `user` (per layout: Sign in, Register, Your account, Your
delivery and billing information), `commerce2order` ("Order O-…") and `commerce2quote` ("Quote Q-…").
`accountsecurity` and `agentaccess` leave it alone inside an area's tab.

A store changes the words through the page title's `KText` key in `overrides.ini`; for another title, a view
class of its own overrides `getDocumentTitleText()` (return `''` to keep the host's title), or sets
`$setsDocumentTitle = false`.

---

## 3. Overriding a view class (changing the data)

When you need different *data* on a screen — load an extra related record, change which model is used,
alter the page-title logic, add a variable for your template — override the **view class**.

### 3.1 The resolution — and an asymmetry to know about

`KenedoView::getView()` (`:181-226`) builds the same two candidates as the controller/model loaders:

```php
$regularPath = KenedoPlatform::p()->getComponentDir($component).'/views/'.$viewName.'/view.html.php';
$customPath  = KenedoPlatform::p()->getDirCustomization()      .'/views/'.$viewName.'/view.html.php';

if (is_file($regularPath)) { $path = $regularPath; }       // ← regular checked FIRST
elseif (is_file($customPath)) { $path = $customPath; }
```

> ⚠️ **Asymmetry — view *classes* do not follow "customization wins", but templates do.** `getView()`
> checks the **regular (core) path first** (`:202-207`), so a `data/customization/views/<view>/view.html.php`
> is only used when **no core view of that name exists** — i.e. for **brand-new views you add**, not for
> shadowing an existing core view. (**Controllers and models behave the same way** — core-first, new-only;
> see `com_configbox_overriding_controllers_and_models.md`.) The asymmetry that bites is **template vs.
> view class**: a customization *template* (§2.1) shadows core, but a customization *view class* does not.
>
> **Consequences:**
> - To **add a new screen**, put its view class under `data/customization/views/<newview>/view.html.php` —
>   it loads because there is no core `<newview>`.
> - To **change an existing core view's data**, you cannot shadow it via the customization `views/` folder.
>   Use one of these instead: (a) a **template override** if markup is all you need; (b) **add/tweak
>   fields** on the model via `model_property_customization/` (data shape — see the stock-models guide); (c)
>   change the view's data or the **controller** behind it with a whole copy of that class in
>   `system_overrides/`; or (d) as a last resort, a whole copy of the view class there (see the boot-hooks
>   guide; needs the Joomla package 4.0.1, WordPress 4.0.2, Magento 4.0.3 or later). The view keeps using
>   core's `tmpl/` folder and your template overrides. Note that the customization `models/` and `controllers/` folders will **not** help here
>   (core-first, new-only). Confirm the precedence against `getView()` for your component version before
>   relying on it.

### 3.2 Adding a new view (the supported customization `views/` use)

A new view is a directory under `data/customization/views/<view>/` containing `view.html.php` (the class)
and `tmpl/<layout>.php` (its template). The class name follows the framework convention
`ConfigboxView<Viewname>` (the component+view derivation in `getComponentNameFromClass()` /
`getViewNameFromClass()`, `:259-265`):

```php
// data/customization/views/myreport/view.html.php
<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewMyreport extends KenedoView {

    function display() {
        // Prepare whatever data the template needs:
        $this->assign('rows', ConfigboxMyreportHelper::getRows());
        $this->assign('pageTitle', KText::_('CB_MY_REPORT'));

        // Render via the standard template chain (slot order from §2.1):
        $this->renderView();   // uses tmpl/default.php unless 'layout' says otherwise
    }
}
```

```php
// data/customization/views/myreport/tmpl/default.php
<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewMyreport */
?>
<h1><?php echo hsc($this->pageTitle); ?></h1>
<table>
    <?php foreach ($this->rows as $row): ?>
        <tr><td><?php echo hsc($row->label); ?></td><td><?php echo hsc($row->value); ?></td></tr>
    <?php endforeach; ?>
</table>
```

A new view usually needs a route to reach it (a controller action and/or a SEF/menu entry). See
`../platform/joomla/com_configbox_sef_urls.md` for giving a custom view its own clean URL (controller hooks + a
`customview` menu item delivered via migration), and the controllers/models guide for the controller side.

---

## 4. Deployment checklist

```
data/customization/
  templates/<view>/<layout>.php        ← override an existing screen's markup (the common case)
  views/<newview>/view.html.php        ← a brand-new view class (new screens only — see §3.1)
  views/<newview>/tmpl/<layout>.php    ← the new view's template
```

1. **Decide template vs. view.** Markup only → template override (§2). Different data → model/controller
   override or new view (§3 and the controllers/models guide).
2. **Find the view name and layout name** (§2.2): view = the `views/<dir>` name; layout = the `layout`
   request keyword (default `default`).
3. **Copy the core template up** to `data/customization/templates/<view>/<layout>.php` and edit the copy.
   Keep the diff from core as small as possible.
4. **Escape all output** with `hsc()`; read view-prepared data via `$this->…`.
5. **For a new view**, place the class + template under `data/customization/views/<newview>/` and wire a
   route to it.
6. **Verify manually** — load the screen, and for XHR-injected admin forms confirm it renders after
   injection too, not only on full reload. The core's end-to-end suite does not know your customization, so add a test of your own
   ([Testing your customization](com_configbox_customization_overview.md#testing-your-customization)).
7. **After each component update**, re-diff any template override against the (possibly changed) core
   template so you don't ship a stale copy.

---

## 5. Conventions & gotchas

- **Template precedence ≠ view-class precedence.** Templates: customization beats core. View *classes*:
  core beats customization (regular path first, `:202`) — the customization `views/` slot is for *new*
  views only. This is the single most surprising thing in this area (§3.1).
- **Copy only the layout you change.** A view can have several templates; overriding `default.php` does not
  affect `notfound.php` etc. The same holds for parts (§2.5): override the part, not the template that loads it.
- **Parts read `$this`, not locals.** `renderView()` and `renderPartOf()` pass no local variables on; a part
  that `findPartPath()` includes reads the including function's locals instead (§2.5).
- **`$this` is the view, not the model.** Read `$this->record`, `$this->records`, `$this->properties`,
  `$this->pageTitle`. The properties are `KenedoProperty` objects — render through them, don't hand-roll
  field HTML from raw columns where a property already does it.
- **Escape everything.** No auto-escaping; `hsc()` on every dynamic value. SQL is hand-built mysqli — never
  let raw request data reach a query from a view.
- **The layout name is sanitised, the view name is structural.** You can't traverse paths via `layout`
  (`:474-475`); the view name comes from the resolved view directory, not from request input.
- **Match the idioms.** Plain PHP templates, no namespaces/PSR-4, static helpers. Don't introduce a
  templating engine or modern Joomla layout APIs into Kenedo views.

---

## See also

- `com_configbox_customization_overview.md` — the extension-point map and the resolution rule.
- `com_configbox_overriding_controllers_and_models.md` — change the data/behavior behind a screen
  (controllers and models are core-first too; override existing ones via `system_overrides/`).
- `com_configbox_custom_properties.md` — how form/list fields render (templates lean on property output).
- `technical/com_configbox_kenedo_mvc.md` — the view lifecycle (`display` → `prepareTemplateVars` →
  `renderView`).
- `technical/com_configbox_kenedo_view.md` — **`KenedoView` in depth**: the layer under this guide —
  CRUD vs multi-purpose views, how a view controls its CSS/JS, curryable setters, and the
  `.view-<viewname>` CSS-isolation convention your override templates should follow.
- `../platform/joomla/com_configbox_sef_urls.md` — giving a new custom view its own clean URL.
- `external/kenedo/classes/KenedoView.php` — `getView()` (`:181`), `renderView()` (`:459`),
  `prepareTemplateVars*()` (`:282`, `:295`, `:375`), `renderPartOf()`, `findPartPath()`,
  `getEmbeddedViewAttributes()` (§2.5).
