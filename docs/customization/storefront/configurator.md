---
description: "The configurator for designers: page layout presets, steps, every question type, the configuration overview, the price bar and finish buttons, the product advisor, rules and missing answers, every state, dialog and message, the phone layout, and the settings that change them."
---

# Configurator

The shopper steps through the questions, sees the picture and the price change, and finishes into
the cart or a quote. This is the heart of the storefront and the screen with the most variants.
US-2.1 to US-2.11.

| | |
|---|---|
| **View** | `configuratorpage` (templates `default`, `block_configurator`, `block_overview`, `block_visualization`, `navigation`, `pricebar`, `dialogs`, `agenthandoff`, `pagenotfound`; `magento` on Magento). A configurator page can name its own template. |
| **Parts from other views** | `question_*` (one per question type, sharing `question`), `blockpricing` (the overview), `blocknavigation` (steps), `blockvisualization` (the composite picture), `generatedvisualization` (a generated image or 3D model), `finishbuttons`, `chatadvisor`, `productdetailpanes` |
| **Reached from** | **Configure** on the [product list](product-list.md#interactions) or [product page](product-page.md#interactions), **Buy** there when an answer is missing, **Change** and **Copy** on a [cart](cart.md#interactions) line, an AI assistant's hand-off link, a link or menu item |
| **Leads to** | The [cart](cart.md) (**Add to cart**), or the [quote page](quote-and-order.md#the-quote) inside the [sales partner area's Quotes tab](partner-area.md#quotes) (the "Add to a quote" dialog); a guest's **Add to a quote** first opens the [sign-in](classic-quotes-and-account.md#sign-in) dialog: see [How it connects](#how-it-connects) |
| **Exists when** | Always. With **Configurator for signed-in customers only**, a guest gets the sign-in page instead. |
| **Look** | Storefront design: `storefront.css` components, layout, overview and price bar in `configurator.css`. The RAL colour dialog is older markup. |
| **Templates** | `views/configuratorpage/tmpl/default.php` (loops the page layout; a page's **Template** field names another file in `templates/configuratorpage/`), blocks `block_configurator.php`, `block_overview.php`, `block_visualization.php`, plus `navigation.php`, `pricebar.php`, `dialogs.php`, `agenthandoff.php`, `pagenotfound.php` (HTTP 410), `magento.php`; view class `src/Configurator/Views/ConfiguratorPageView.php` |
| **Root element** | `div.cb-content.kenedo-view.view-configuratorpage[lang][data-product-id][data-page-id][data-cart-position-id]` plus the page's own **CSS classes**; layout row and columns `.cb-layout-*`; script hooks `.cb-configurator-main`, `#cb-configurator-summary.wrapper-selections`, `.wrapper-visualization .visualization`, `.cb-pricebar`, `#configurator-data` |
| **Styles** | `assets/css/storefront.css` (tokens, `cb-*` components), `assets/css/configurator.css` (layout, overview, price bar, the calendar); the advisor brings `chatadvisor.css` |
| **Scripts** | Once: `configbox/configurator::initConfiguratorPage` (`assets/javascript/configurator.js`), `configbox/stickytop::init`, `configbox/disclosure::initOnce`, `configbox/commerce2quotedialog::initQuoteDialog` (quotes offered); each: `configbox/configurator::initConfiguratorPageEach`, with the advisor `configbox/chatadvisor::initPanel`. Ready marker `.questions-init-done`. Conversion events: `data-cb-tracking` on the wrapper, read by `configbox/tracking` ([Conversion tracking](../com_configbox_conversion_tracking.md)) |
| **Requests** | Page: `option=com_configbox&view=configuratorpage&prod_id=<id>&page_id=<id>`; XHR to `controller=configuratorpage`: `makeSelection`, `getPageHtml` (page switch), `getMissingSelectionsPage`, `getMissingSelectionsProduct`, `addConfigurationToCart`; quote dialog: `controller=commerce2partner&task=getQuoteDialog`, `putConfigurationInQuote` |
| **Data** | `$this->product` and `$this->page` (product and page records), `$this->questions` (`ConfigboxQuestion` objects, which are question records) with each question's HTML in `$this->questionsHtml`, the missing answers, and `$this->configuratorDataJson` for the scripts; in a question template `$this->question` and `$this->answers` (`ConfigboxAnswerPresentation[]`). See [Data](#data) |
| **Texts** | `CONFIGURATOR_*`, `PRICEBAR_*`, `DIALOG_*`, `AGENT_HANDOFF_*`, `NEXT_PAGE_NAMED`, `PAGE_STILL_LOADING`, `PRICES_ON_REQUEST_NOTE`, `COMMERCE2_PARTNER_QUOTE_DIALOG_*` (the quote dialog). Many of these have their English only as the default in the template, not in `language/en-GB/frontend.ini`; the other languages' `frontend.ini` carry them. Override in `language_overrides/<tag>/overrides.ini` either way. The advisor's texts are English text used as the key (`KText::_('Product advisor')`). |

## Questions for this screen

Ask these after the [nine questions](../com_configbox_storefront_design.md#1-questions-to-ask-before-designing-a-screen)
about the store. If nobody answers, use the defaults in brackets.

1. Which **Configurator page layout** does the product use? *(picture and overview left)*
2. One page or several, and steps as **tabs** or as **Back and Next**? *(several, tabs)*
3. Is there a picture, and which kind: layered answer pictures or the product's picture?
   *(layered pictures)*
4. Which **question types** does the product have, how many answers does the longest question have, and
   do answers have pictures? *(picture tiles, a dropdown, a number field)*
5. Which **finish buttons** does this visitor get, on every page or only on the last? *(**Add to cart**, every page)*
6. Do the answers show prices, and does the overview show the price of each selection? *(yes)*
7. May the shopper go on while answers are missing (**Block Navigation if selections are missing.**)? *(yes)*
8. Is the **configurator advisor** (AI chat) turned on? *(no)*

The wording of this screen, text by text: [Default texts](texts/configurator.md).

## What it looks like

Pictures taken in a demo store, in light and dark (the docs show the one that matches your reading theme). They show one variant each; the text below covers the others.

![The configurator in the standard layout: the picture left, the questions as text tiles with prices right (the chosen tile has a check), the overview card under the picture, the sticky price bar with the amount, "net · incl. tax", Add to a quote and Add to cart, and the product advisor's round button in the bottom-right corner.](img/configurator-1440.webp)

*The configurator in the standard layout · wide screen, 1440 px*

![The configurator on a phone: picture, the question as one column of tiles, the price bar with the amount, "net · View selections", Add to cart and, docked at its end, the advisor's round button.](img/configurator-390.webp)

*The configurator · phone, 390 px wide*

## Page layout

The product's **Configurator page layout**, else the store's, places three blocks: the questions,
the picture and the overview, with the price bar under them.

| Preset | Arrangement |
|---|---|
| `standard` | Picture and overview left, questions right |
| `configurator-left` | Questions left, picture and overview right |
| `picture-top` | Picture across the top, questions and overview below |
| `one-column` | One column: picture, questions, overview |
| `no-picture` | Questions and overview, no picture |
| `custom` | Per desktop, tablet and phone: each block's place, whether it shows, the side column's width |

The questions block is always shown and comes first in the page source; the layout only places it.
A block hidden at every screen size is not rendered at all. On Magento the configurator uses its own
template and ignores the layout.

## What is on it

1. **Head**: the product title (`cb-title`), then the steps as tabs (`cb-steps`). With button
   navigation, phones show "Step %s of %s" with a segmented bar (`cb-progress`) instead of the
   tabs. Wider screens show the tabs where they are on, and no step indicator with buttons only. With
   more than one page and no tabs, the heading is the product name, a dash and the page name.
2. **The page's description**, then **the questions** (see below).
3. **Page navigation** (`cb-page-nav`): **Back** and **Next: %s** with the next page's name. On Magento too
   (`navigation.php`, loaded by `magento.php`), there without a cart or quote button.
4. **The picture**: layered answer images over a base image, or the product's
   picture.
5. **The overview** "Your configuration" (`cb-card`): pages, questions, answers, prices, totals, tax,
   delivery and payment, as the product's overview settings allow.
6. **Detail panes** as tabs, where switched on.
7. **The price bar** (`cb-pricebar`), fixed to the foot of the window: the amount, "net · %s incl.
   tax · Ships in %s days", and the finish buttons; on a phone with button
   navigation, **Next** before the last page. Three store switches in Settings › Configurator change it
   (see [The price bar's switches](#the-price-bars-switches)).

## The questions

Every question shares one frame: a heading (as a heading, a label, or none: **How should the title
be displayed?**), a description (inline, a popover, or a dialog behind an (i) button: **How should
the description be displayed?**), an optional decoration image, the answers and an error line.
Radio-button and picture questions whose answers a rule can switch off add the note "Not available
with your selection", which keeps its space, so nothing moves when a rule switches.

Each type is a view of its own, `question_<type>`, sharing the frame from `question`.

| Type | Looks like |
|---|---|
| `question_dropdown` | A custom list box, "Please choose". From ten answers it adds a search field ("Search", read as "Search the answers"; "No answer matches your search.") |
| `question_radiobuttons` | Text tiles (`cb-tile`), or picture tiles when the answers have pictures |
| `question_checkbox` | One tile with a check box (`cb-tile-box`) |
| `question_images` | Picture tiles (`cb-tile-stacked`); a single answer is one wide tile with a check box |
| `question_choices` | Chips (`cb-chips`); "Other" reveals a field "Your own value" |
| `question_textbox` | A field with its unit; as a quantity question, − and + ("One fewer", "One more") and "Sets the number of items in the cart" |
| `question_textarea` | A field of three rows, or as many as the question's **Lines shown** (`textarea_rows`, 1-50; the view's `$rows`). It does not limit what is typed |
| `question_slider` | A range with a number field, minimum and maximum under it |
| `question_calendar` | A read-only field, "No date selected", with a calendar button (read as "Change date"); a date picker; "Earliest date: %s" |
| `question_colorpicker` | A swatch button (read as "Change colour") and a hex field; an eyedropper "Pick a colour from the screen" where the browser has one |
| `question_ralcolorpicker` | A tile that opens a dialog with colour groups as chips and swatches (`cb-swatch`) |
| `question_upload` | A drop zone "Drop a file here or choose one", a progress bar, the file as a tile with an × button (read as "Remove the file") |
| `question_calculatedinfo` | No control: a card without a border (`.cb-question-info`) with the store's text, calculated values and the weight in it. Labels are muted; each value stands out (`.cb-display-value`), its unit after it (`.cb-display-unit`); a two-column table lines the values up on the right. The values change with every selection and are dimmed until the new ones arrive (`aria-busy`). "–" stands for a value there is none for. Greyed out by a rule, the card is dashed |

Each answer tile can carry a price (`cb-tile-aside`, with a was-price and a recurring price), and an
availability ("Not available", "Available on %s"). A question or answer that a rule switches off is
hidden or greyed out (**What to do while the question is disabled**; per answer the same, or "like
question"). A greyed-out tile has a dashed border and a surface a step off the paper; its name, price and box are dimmed to
half, its picture grey at 35 %. Tune it in `custom.css` with `--cb-tile-disabled-surface`,
`--cb-tile-disabled-opacity`, `--cb-tile-disabled-picture-opacity` and `--cb-tile-disabled-picture-filter`.
Where a rule greys an answer out, its tile says so in its last line: "Not available with your selection" in text
tiles and check boxes; "Not available" where pictures stand side by side, and where the sentence does not fit on
one line (decided per question; the answer's description then starts with the whole sentence). Screen readers read
the whole sentence with the answer. Only tiles a rule can grey out keep one line free for it, so nothing but the
name and price inside the tile moves. In a row of picture tiles the names start at one height and the prices stand
at one height. Rows of a drop-down are greyed out without a line.
Change the words with `ANSWERS_NOT_AVAILABLE_WITH_SELECTION` and `ANSWERS_NOT_AVAILABLE_SHORT` in
`overrides.ini`, the line with your own `templates/question/answer_note.php`, its look with `.cb-answers-note`.

**Tile columns follow the questions column, not the screen**: text tiles 1, then 2 from 340px and 3
from 620px of column width; picture tiles 2, then 3 from 420px and 4 from 620px, but 3 when titles
are long. Every tile is at least 52px tall (`--cb-control-height`).

### Answer layouts

A radio-button or picture question has **How the answers are laid out** (`answer_layout`). The view
(`ConfigboxViewQuestion::getAnswerLayout()`, `$this->answerLayout`) puts it on the question's wrapper as the
class `cb-answer-layout-<layout>`; `configurator.css` ("Answer layouts") does the rest, so a copied question
template keeps working and needs nothing new.

| Layout | Class | Looks like |
|---|---|---|
| Grid (default) | `cb-answer-layout-grid` | The tiles above; `configbox/tilelayout` decides stacking and long titles |
| One per row | `cb-answer-layout-row` | One answer per row, the price at the right edge (under the name below 340px of column); a picture 56 × 56 at the left. Where one answer has an (i), every answer keeps its room, so the prices line up |
| Compact | `cb-answer-layout-compact` | Each answer as wide as its text, at least 44px high, a picture 24 × 24; the chosen one is filled with the accent and has no check mark. The (i) is a button of its own after the answer. With surcharge prices the price part is as wide as the question's longest price text (`.answer-surcharge-sizer`), so no answer moves to another row |
| Large pictures | `cb-answer-layout-pictures` | 1, then 2 from 420px and 3 from 620px of column; the picture box 4:3, the picture shown whole (`object-fit: contain`). A radio-button question without answer pictures shows the grid |

Not laid out: a picture question with one answer (an on/off tile) and every other type - they get
`cb-answer-layout-grid`. `configbox/tilelayout` leaves the other layouts alone (it only decides
`.is-hyphenated`).

**A layout of your own:** add a choice to the question model's `answer_layout` property in
`model_property_customization/questions.php` (see [Custom properties](../com_configbox_custom_properties.md)),
e.g. `'cards' => 'Cards'`, and style `.cb-answer-layout-cards` in `custom.css`. Any value of letters, digits and
dashes is passed on as the class.

### Answer prices as a surcharge

Settings › Configurator › **Answer prices** (`answer_price_display`): **Full price** (default) or **What it costs
more or less**. With the second, each answer of a radio-button, picture or drop-down question shows the difference
to the answer chosen now, in the place of its price:

| Case | Shown | Read to screen readers (`.answer-surcharge-spoken`) | Key |
|---|---|---|---|
| Costs more | + € 370.00 | € 370.00 more than your choice | `ANSWER_SURCHARGE_MORE`, `ANSWER_SURCHARGE_MORE_SPOKEN` |
| Costs less | − € 330.00 (a real minus sign) | € 330.00 less than your choice | `ANSWER_SURCHARGE_LESS`, `ANSWER_SURCHARGE_LESS_SPOKEN` |
| Costs the same | same price | same price as your choice | `ANSWER_SURCHARGE_SAME_PRICE`, `ANSWER_SURCHARGE_SAME_PRICE_SPOKEN` |
| The chosen answer | selected | nothing extra: the control says it | `ANSWER_SURCHARGE_SELECTED` |
| Nothing chosen yet | + € 2,540.00 / no extra cost | € 2,540.00 more | `ANSWER_SURCHARGE_MORE_NO_CHOICE_SPOKEN`, `ANSWER_SURCHARGE_NO_EXTRA_COST` |
| All answers cost the same | no price text | | |
| Monthly price | + € 4.00 per month, on its own line, only where it differs | | |

A check box always shows what it adds. A drop-down shows the texts in its open list only; closed, it shows the
chosen answer without a price. No struck-through old price in this mode. The overview, the price bar, the cart and
every document keep the full prices. The basis is the price the customer sees anyway (net or gross, their price
list, the current quantity). After each selection every text of the question changes together: the pricing update
(`ConfigboxModelCartposition::getPricing()`) carries them as `priceSurchargeText`, `priceSurchargeSpoken`,
`priceRecurringSurchargeText`, … per answer and `priceSurchargeLongest` per question, and
`configurator.updateAnswerPrices` writes them. Where the customer may not see prices there is no text at all - the
keys name a price, so `pricingForBrowser()` drops them with the figures.

- **Texts:** the keys above, in `overrides.ini`.
- **Rules:** the observer event `onConfigboxAnswerSurcharges` (see [Events](../com_configbox_events_and_observers.md))
  receives the texts of one question after they are made, by reference, for the page and every update.
- **Markup:** `templates/question/answer_pricing.php` - the surcharge branch reads `$this->showSurcharges`,
  `$this->surchargeLongest` and `$this->currentAnswer->surcharge`. Keep `.answer-price-<id>`,
  `.answer-price-wrapper` and `.answer-surcharge-spoken-<id>` for the updates.
- **Look:** `.answer-surcharge`, `.answer-surcharge-text`, `.answer-surcharge-sizer` in `custom.css`. In every layout
  the price part keeps the room of the question's longest possible text (the hidden `.answer-surcharge-sizer` in the
  same cell), so no tile changes size when the choice changes. That text (`priceSurchargeLongest`) is made from the
  stock words and is not passed through `onConfigboxAnswerSurcharges`: a store that makes the texts longer widens
  `.answer-surcharge-sizer` (or sets a `min-width` on `.answer-surcharge`) itself.

**The (i) button** is one rule for every tile kind: 24px (`--cb-info-size`), on touch screens a 44px tap
around it. In a text tile it stands beside the first line of the name, the tile's padding from the edge
(`--cb-info-inset`), left of the check mark's column, so a chosen tile has the two side by side; the name
keeps only the button's width free and the price stands under the name (`configbox/tilelayout` sets
`--cb-info-line-middle` on the `.answer`). On picture tiles and swatches it sits over the picture's
top-right corner, level with the check mark at the top-left; in a list row at its end. Set either token
in `custom.css` on `.cb-content`, a question or one `.answer` to move it.

## Interactions

What each control does, what the shopper sees while it works, and where they end up. Everything
on the configurator works in place; only finishing and plain links leave the page. One table per
part of the screen.

**Steps and page navigation**

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| A step tab | Fetches the other page and replaces the whole view in place: questions, picture, overview and price bar. Answers still waiting are sent first. A click on the current step does nothing. | The step is busy at once, its number turns into a spinner. After 150 ms a skeleton of three questions replaces the questions (the picture and overview stay as they are); after 4 s "Still loading…" | The new page fades in and is scrolled to if its top is out of view. "Step %s of %s: %s" is announced and the heading takes the focus. The address changes with a history entry; the tab title's page part follows. | Hidden when button navigation is on too; the scroll goes to the step header |
| **Next: %s** | As a step tab, to the next page. With **Block Navigation if selections are missing.** the current page is checked first. | The button is busy (`.is-busy`, `aria-busy`); the skeleton as above. Answers missing: "Please choose an answer." or "Please make a selection in this field." under each such question, the button is given back. | Answers missing: the page stays and scrolls smoothly to the first missing question; the focus stays on the button and there is no step announcement, but each message sits in a polite live region. Otherwise as a step tab. | Before the last page the bar's **Next** (no page name) stands in for the finish buttons |
| **Back** | As a step tab, to the previous page. Never checked for missing answers. | Busy, as Next | As a step tab | Same |
| The browser's Back / Forward | Switches to that history entry's page in place, without the missing-answers check | Skeleton as above | As a step tab | Same |
| A click before the scripts are ready | Held: the step, button or finish button is busy until the page is ready, then the last click is carried out | Busy state | After 10 s without scripts a link is followed as a plain link | Same |

**The automatic scroll.** Wherever the page scrolls by itself - to a step, to the first missing
answer, to the overview, to a question the assistant points at - it travels eased at both ends and
slowly enough to follow: 450 ms plus 0.6 ms per pixel, at most 1,400 ms. The shopper's own wheel,
touch or keys stop it at once; with *reduce motion* set in the system it jumps. Set the timing in
`custom.css` on `:root` with `--cb-scroll-duration-base`, `--cb-scroll-duration-per-px` and
`--cb-scroll-duration-max` (a 0 maximum makes every scroll a jump); they are read once per page load.
Scripts scroll the same way with `configurator.smoothScrollTo(top)` (`configbox/configurator`), and
`cbScrollEnd` is triggered on the document, with the position, when a scroll arrives.

**Answering the questions**

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| A text or picture tile (radio buttons, pictures) | Click or tap; a real radio button lies under each tile, so the keyboard works as in any radio group. Chosen and stored at once (XHR `makeSelection`) | The tile gets the accent border and a check; the price bar mutes the amount and reads "Updating price…" until the answer is in | The prices, the overview, the picture layer and other questions follow. Clicking a chosen tile again does not unchoose it. | Same |
| A check box tile (check box; a picture question with one answer) | Click or Space toggles it; stored at once, unticked means no answer | As above | Unticking removes the answer and its picture layer | Same |
| The dropdown button | Opens the list; ↓ / ↑ on the button open it too. In the list ↓ ↑ Home End move, Enter or Space chooses, a letter jumps, Esc or Tab closes | The button shows the chosen answer and its price, else "Please choose"; answers switched off are skipped | The list closes and the focus returns to the button; stored at once. There is no empty choice. | Same |
| The dropdown's search (ten answers or more) | Filters the answers as the shopper types (title contains, ignoring case and accents) | "No answer matches your search." when none does | The first match is highlighted; the filter stays when the list closes | Same |
| A chip (choices) | Chosen and stored at once | The chip is checked | Another chip closes and empties the own-value field | Same; the chips wrap |
| **Other** (choices) | Opens the field "Your own value" | The field takes the focus | What is typed is stored 0.4 s after the last key; emptying it removes the answer | Same |
| Text box, text area | Stored 0.4 s after the last change (pasting counts) | "Updating price…" from the moment the request goes out | A refused value keeps standing, with the server's message under the field | Same |
| **−** / **+** of a quantity question (read as "One fewer", "One more") | Changes the number by one, never below 1; stored 0.4 s later | The field changes at once | Sets the line's quantity in the cart ("Sets the number of items in the cart"); "Please enter a whole number of at least 1." for anything else | Numeric keypad |
| Slider and its number field | Dragging updates the number live and stores on release; a valid number typed moves the slider and is stored 0.4 s later | Out of range or not a number, on leaving the field or Enter: "Enter a value between %s and %s." | The slider goes back to the stored value; finishing stops at this question until it is corrected | Decimal keypad |
| The calendar field or its button (read as "Change date") | Opens a calendar under the field - above it where the price bar would cover it; picking a day closes it and stores it at once | The field shows the date | The focus goes to the button. A click outside or Esc closes the calendar (Esc puts the focus on the button). Arrows, Home, End, Page Up and Page Down move through the days, Enter or Space picks. A chosen date cannot be cleared. The calendar is `configbox/calendar` ([Assets & AMD](../com_configbox_assets_and_amd.md)): its `cbx:calendar-options` event lets a store block days | Same |
| The colour swatch (read as "Change colour"), the hex field, the eyedropper | The swatch opens and closes a colour picker (`configbox/colorpicker`: a field of saturation and brightness and a bar of hues, both also moved with the arrow keys), whose changes are stored as they come. A valid `#RRGGBB` in the field is stored 0.4 s later. The eyedropper picks from the screen and stores at once. | An invalid entry, on leaving the field or Enter: "Enter a colour like #0E5A5E."; an emptied field takes the stored colour back | Esc closes the picker and the focus returns to the swatch | The eyedropper shows only where the browser offers one |
| The RAL tile | Opens a dialog "Change RAL colour" with group chips and swatches | Pointing at or focusing a swatch names it under the swatches | A click on a swatch shows it on the tile, closes the dialog and stores it. **Close**, Esc or a click outside close it; the focus returns to the tile. | Same |
| The upload zone | A click opens the file chooser; a file can also be dropped on it | The zone is highlighted while a file is dragged over. A bar with the file name and "n %" while it uploads. Before sending: "Choose one file only.", "This file type is not accepted. Accepted types: %s.", "This file is larger than %s MB. Choose a smaller one."; afterwards on failure "The file could not be uploaded. Please try again." | The file as a tile with a check and its name | Same |
| The file tile's × (read as "Remove the file") | Removes the file and stores an empty answer at once | None, no confirmation | The drop zone is back | Same |
| The picture | Not a control: no click or zoom. Layered pictures switch the answer's layer at once, before the server answers; a removed answer's layer fades out in 0.2 s. | None | **Keep my selection** puts the earlier layer back | Same |
| The (i) button (read as "About %s") | Opens the description as a popover or a dialog, as **How should the description be displayed?** says | `aria-expanded` on the popover's button | A popover closes on a second click, a click elsewhere or Esc (the focus returns to the button); a dialog closes with **Close** | 44px tap area on touch screens |

Every answer goes into one queue, so requests never overlap; typed and dragged values wait 0.4 s
after the last change. The questions stay usable while a request runs. A value the server refuses
stays on screen with its message under the question (shown after 0.2 s, `aria-live`), the question
gets `aria-invalid`, and finishing stops at it. Rules switch other questions or answers off: hidden,
or greyed out with a dashed border, as the question's settings say; a switched-off question loses its
answer, except that a slider keeps its value and a RAL tile keeps showing its colour.

When an answer would undo other answers, the dialog **Change your selection?** opens with the
server's explanation, **Keep my selection** and **Change it**. The focus starts on **Change it**,
which stores the answer and lets the rules change the others. **Keep my selection**, Esc or a click
outside put the earlier answer back without a request. The focus then returns where it was. Further
answers, finishing and the advisor wait until the dialog is answered.

**The price bar, the overview and finishing**

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **View selections** | Scrolls smoothly to the overview "Your configuration" | None | The overview's heading takes the focus | Only below 768px, and only where the layout shows the overview on phones |
| **Product advisor** (floating button) | Opens the chat window: see the advisor's table below | Not shown until its script has loaded | The chat window beside the page | A 48px round button above the price bar |
| **Add to cart** | Sends waiting answers, then checks the whole product (XHR `getMissingSelectionsProduct`), then adds it (`addConfigurationToCart`) | The button reads "Adding to cart…" (`.is-busy`, `aria-busy`) and stays busy while the cart loads | The [cart](cart.md). When editing a cart line, the line is updated instead of a new one added. Answers missing: the configurator switches to the page of the first missing question (the address does not change), shows the messages and brings the question into view; the button is given back. A refusal: the dialog "That did not work" with "We cannot add the configuration to the cart." and **OK**. | In the bar; with button navigation, the bar's **Next** takes its place before the last page |
| **Add to a quote** | As Add to cart, the missing-answers check; then the quote dialog is fetched (`commerce2partner` › `getQuoteDialog`) | "Adding to the quote…" until a dialog is open, also while the sign-in dialog is | The quote dialog. Closing the sign-in dialog without signing in gives the button back. A refusal shows in a browser alert, for example "Your account cannot request quotes online. Please contact us." | Moves under the questions where the page has no button Next |
| A page row in the overview | Opens or closes that page's answers in place (`aria-expanded`) | None | The focus stays on the row. After a page switch the rows open as **Expand Configurator Pages** says. The rows do not switch pages. | Narrow: names above values |
| A detail pane's tab | Shows that pane in place (Bootstrap tabs; arrow keys move between tabs) | The tab is marked selected | The focus stays on the tab | Same |

**The quote dialog** ("Add this configuration to a quote")

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **One of your open quotes** (radios: number · customer or "Not disclosed" · "1 item" / "%s items" · net total) | Chooses that quote; the first one is chosen when the dialog opens and takes the focus | The radio is checked | **Add to the quote** puts the configuration in this quote | Same |
| **Search** (more than ten open quotes) | Keeps the quotes whose number and customer ("Number or customer"; a direct customer's own quotes: number and reference) hold every word typed. The quote chosen stays in sight: where it is no match, it stands at the top under "Selected", apart from the matches | "No open quote found" when nothing matches; the list scrolls by itself, so **A new quote** stays in view | Enter does not send the dialog; Esc empties the field first, a second Esc closes the dialog | Same |
| **A new quote** | Shows the fields for a new quote. Without a quote that can still take a line there is no choice, only "You have no quote you can still add to - this starts a new one."; that is also what somebody sees whose quotes are all past changing (ready to accept, accepted) | The fields below appear | **Who is the quote for?** | Same |
| **Who is the quote for?** | A searchable select with its dropdown arrow, also while closed: "Choose a customer", the partner's customers, "A new customer", "Without naming a customer" (left out when partners must name their customers) | Any change hides the error box | "A new customer" shows the name field | Same |
| **Name of the new customer** | Only with "A new customer"; "You can add the address and contact details later, under Customers in the partner area." | "Enter the name of the new customer." if left empty on sending | The new customer is created with the quote | Same |
| **Add to the quote** | Puts the configuration in the quote (XHR `putConfigurationInQuote`) | The button is disabled and shows a spinner. Errors in the red box at the top: "The configuration is not complete yet.", "Enter the name of the new customer.", "Choose who the quote is for.", "The configuration could not be put in a quote. Please try again." | The [quote page](quote-and-order.md#the-quote) in the [partner area](partner-area.md#quotes), with the notice "The new quote %s starts with your configuration." or "Your configuration is in quote %s now." The configuration leaves the cart. | Same |
| **Cancel**, the × (read as "Cancel"), Esc, a click outside | Closes the dialog | None | Back on the configurator; the focus is not given back to **Add to a quote** | Same |

**The product advisor**

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Product advisor** (floating button) | Opens or closes the chat window; not modal, the page stays usable | `aria-expanded`; disabled until its script has loaded | The focus goes to the message field; on a wide screen the page makes room beside the window | Below 576px the window is a sheet over the page and the field does not take the focus |
| A button of the store's own (an override that places a button with the class `chatadvisor-toggle`, in the price bar or anywhere) | The same as the floating button, which is then hidden | As the floating button | The window opens beside the store's button | Same |
| Move (read as "Move the advisor to the left" / "…right") | Docks the window on the other side | The label swaps | Remembered in this browser | Hidden |
| Expand (read as "Expand the advisor to full height" / "Restore the advisor size") | Full height and back | The label swaps | Remembered | The sheet goes from 70 % to full height |
| The width handle ("Resize the advisor width") | Drag, or ← → in steps of 20px; a double click resets | The window's width follows | Remembered | Hidden |
| Close (read as "Close the product advisor") | Closes the window; the conversation is kept | None | The focus returns to the button that opened it; Esc does the same while the focus is in the window | The only way out of the sheet |
| The field "Type your question…" and the send button (read as "Send"), or Enter | Sends the message; waiting answers are stored first | The message appears; the field and the send button are disabled and typing dots show until the reply | The reply, sometimes with quick-reply buttons. When the advisor changes the configuration, the page is redrawn as after a page switch (it may switch page and highlight a question for 2.6 s); when it adds to the cart, the [cart](cart.md) loads. Errors as a chat message: "Something went wrong. Please try again." or "The advisor is unreachable right now. Please try again in a moment." | Same |

The stock templates place the advisor's button only as the floating one in the store's corner; the price
bar has none of its own since CB4 (see the breaking-changes log). A store that wants it in the price bar
overrides `configuratorpage/pricebar.php` and adds a button with `chatadvisor-toggle` and
`aria-controls="chatadvisor-window"`.

Nothing on the configurator asks before the shopper leaves, and there are no keyboard shortcuts
beyond those above. The dialogs (rule conflict, error, quote, RAL colour, description) are
Bootstrap dialogs with its defaults: Esc and a click outside close them. The error dialog takes the
focus on **OK** and gives it back where it was; the quote dialog does not give the focus back.

## How it connects

| Direction | Screen | When |
|---|---|---|
| From | [Product list](product-list.md#interactions), **Configure**, or a card's title without a product page | `card-configurable` |
| From | [Product page](product-page.md#interactions), **Configure %s** | The product has a configurator |
| From | [Product list](product-list.md#interactions) or [product page](product-page.md#interactions), **Buy** / **Buy as shown** | A required answer is missing: the page of the first missing question, with a message listing them |
| From | [Cart](cart.md#interactions), **Change** and **Copy** | The line can be edited; the configurator opens on the first page |
| From | An AI assistant's hand-off link | The configuration was prepared by the shopper's agent (`agent-handoff`); a guest signs in first. A link that is unknown, expired or for another account leads to the cart with a message. |
| From | [Sign-in](classic-quotes-and-account.md#sign-in) | **Configurator for signed-in customers only**: the sign-in returns here |
| To | [Sign-in](classic-quotes-and-account.md#sign-in) page (`loginrequired`) | **Configurator for signed-in customers only**, a guest: "Please sign in to configure this product." and **Sign in** in place of the configurator |
| To | [Cart](cart.md) | **Add to cart** (`finish-cart`, `finish-cart-and-quote-guest`, `finish-partner-orders`); the advisor adding to the cart |
| To | The [sign-in](classic-quotes-and-account.md#sign-in) dialog | A guest's **Add to a quote** (`finish-cart-and-quote-guest`) |
| To | [Quote page](quote-and-order.md#the-quote) in the [partner area](partner-area.md#quotes) | **Add to a quote**, then **Add to the quote** (`finish-cart-and-quote-guest` once signed in as a partner, `finish-partner-orders`, `finish-partner-quote-only`) |
| To | [The product advisor](#the-product-advisor) (panel on this page) | `advisor` |

<!-- FLOWS: generated by docs/internal/tools/storefront_flows.py -->
**In these flows:** [From product to order, by Commerce mode](flows.md#from-product-to-order-by-commerce-mode) · [Prices: shown, on request or hidden](flows.md#prices-shown-on-request-or-hidden) · [Finishing a configuration: which buttons, for whom](flows.md#finishing-a-configuration-which-buttons-for-whom) · [Quoting and ordering for a partner's customer](flows.md#quoting-and-ordering-for-a-partners-customer) · [Purchasing systems and AI assistants](flows.md#purchasing-systems-and-ai-assistants)
<!-- /FLOWS -->

## Variants

| Variant | When | What changes |
|---|---|---|
| `steps-tabs` | More than one page and **Show page navigation using tabs** | Tabs above the questions |
| `steps-buttons` | More than one page and **Show page navigation with next and previous buttons** | Back, and Next with the next page's name; on phones also the step count "Step %s of %s" |
| `steps-single` | One page | No step navigation |
| `block-on-missing` | **Block Navigation if selections are missing.** | Going forward (Next, or a later step) first checks the current page; with answers missing, the shopper stays and the questions say so. Next and Add to cart are dimmed to 45 % while answers are missing, but stay pressable. Adding to the cart or a quote always checks the whole product, with or without this setting. |
| `visual-composite` / `visual-picture` | **What type of visualization do you want to use?** | Layered answer images; the product's picture. **Generated image**: an image or 3D model made of the selections, see [visualization renderers](../com_configbox_visualization_renderers.md) |
| `prices-*` | [Price state](../../functional/com_configbox_storefront_screens.md#12-price-state-shown-on-request-or-hidden), plus the product's **Show Prices** | Price bar: the total (net with the gross beside it for B2B, gross with "incl. tax" for B2C) and the shipping time; with prices on request the note; hidden: nothing. Answer tiles show prices only while prices are shown. |
| `finish-*` | [The finish buttons](#the-finish-buttons) | The buttons in the bar |
| `advisor` | **Enable the configurator advisor** (AI licence) | The floating [advisor button](#the-product-advisor) and its chat window |
| `agent-handoff` | An AI assistant prepared the configuration | A notice "Prepared by your agent %s" |
| `detail-panes` | **Show product detail panes in configurator pages** | The product's panes as tabs |

## The finish buttons

| Variant | Visitor | Buttons |
|---|---|---|
| `finish-cart` | Anybody who may order and not request quotes; everybody while Commerce is off; a purchasing-system visit | **Add to cart** |
| `finish-cart-and-quote-guest` | A guest, where the default customer group may do both | **Add to cart** and **Add to a quote** (its dialog asks for the visitor's details, or they sign in there) |
| `finish-partner-orders` | Signed in and may do both: a customer, somebody of a company, a partner person whose company may place orders | **Add to cart** and **Add to a quote** |
| `finish-partner-quote-only` | Anybody who may only request quotes: checkout is off for the group, prices come on request, the partner company may not place orders, or the product hides its prices | **Add to a quote** only |
| `finish-none` | Anybody who may do neither | No button, one sentence: "Your account can't order or request quotes online. Please contact us." A guest reads "You can't order or request quotes online without signing in. …" with **Sign in** beside it |

Somebody who is not signed in counts as a member of the **default customer group**. After a sign-in on
the page their own group decides, and the buttons change in place: one can go, one can come. While
Commerce is on trial and the classic cart buttons are kept, **Add to cart** stays as long as the classic
cart offers something (saving the cart, for example).

The quote button is secondary next to Add to cart and primary on its own. The buttons show on every
page, or only on the last one with **Show cart button only on last page**. "Add to a quote" opens a
dialog: a direct customer's own open quotes or a new one with a reference and a note; for a partner
person an open quote of the partner, or a new one for a kept customer, a new customer, or nobody
named (unless partners have to name their customers); see [Interactions](#interactions) for its
fields. Never draw a button a visitor does not get.
Flow: [Finishing a configuration](flows.md#finishing-a-configuration-which-buttons-for-whom).

**On Magento** the configurator draws no finish button: the product page is Magento's, and the Rovexo_Cbx
module follows the same answer (`ConfigboxBuyingOptions::forProduct()`, through `Model\BuyingOptions`):

- Magento's quantity and **Add to Cart** only for somebody who may order the product. For anybody else the
  stylesheet hides them (`.box-tocart .field.qty`, `.box-tocart .action.tocart`, while the page holds
  `[data-cb-m2-buying][data-may-order="0"]`), and the cart refuses the product all the same - the product
  page, REST, GraphQL, a reorder, a move from the wish list (`Model\BuyRequest\ConfigurationApplier`, with
  the component's sentence). Keeping it on the wish list is no order and stays open.
- **Add to a quote** for somebody who may ask for a quote, the same dialog as on the other platforms:
  secondary under Magento's Add to Cart and as wide for somebody who may also order, primary in its place
  for somebody who may not.
- A visitor asks for a quote without signing in: the dialog takes their details, the account is made on the way
  (`ConfigboxGuestAccount`), and the dialog says that the request was sent. They are not signed in by it. A guest who
  orders a CBX product in Magento's checkout gets an account the same way (`Model\SilentAccount`), with the order and
  its addresses; other orders and addresses that have an account already are left alone. One mail goes out, CBX's,
  with a link to choose a password; Magento's welcome mail is kept back for these accounts. A store says no for an
  order with an observer of the Magento event `rovexo_cbx_guest_order_account_before` (`order`, `transport`): it sets
  `create` to `false` in the `transport` object. For quote requests it is `onConfigboxCommerceGuestAllowed`.
- The `finish-none` sentence where neither applies. (Magento's header has the sign-in, so no **Sign in**
  stands beside it.)
- A cart that holds a CBX product its customer may not order is not checked out: the cart page has the
  sentence where **Proceed to Checkout** was, the checkout page sends back to the cart, and placing the order
  is refused (`Model\OrderBlocker`). Nothing is taken out of the cart. A cart of plain Magento products is not
  asked about; nor are orders staff place in the admin, PunchOut carts (they go back to the purchasing system)
  and accepted quotes becoming orders.

Magento caches its product pages per kind of visitor (`Observer\BuyingOptionsContext`, HTTP context key
`cbx_buying`), and cleans that cache when CBX's customer groups or settings are saved
(`Model\ComponentObserver\PageCache`). The quote button and the sentence are Magento layout block
`cbx.product.buying` (`Block\Product\View\Buying`, template `product/view/buying.phtml`), by default a
child of Magento's `product.info.addtocart.additional`. A store moves it with layout XML, changes it in a
theme, or reorders it with CSS: [Moving CBX's buttons on the product page](../../platform/magento2/com_configbox_magento2_platform_guide.md#moving-cbxs-buttons-on-the-product-page).
Its hooks: `[data-cb-m2-buying]` (with `data-may-order`), `[data-cb-add-to-quote]` and
`.cb-m2-buying-blocked`; after a sign-in on the page `configbox/m2` updates them on the native event
`cbFinishButtonsUpdated` (its `detail`: `mayOrder`, `mayQuote`, `needsLogin`, `blockedMessage`), which a
theme's own script can listen to as well.
A store's own reason (`onConfigBoxGetOrderBlocker`, `onConfigBoxGetQuoteBlocker`) closes Magento's buttons
and cart like CBX's.

## The overview

"Your configuration" (`blockpricing`). Each product decides its parts (product › price overview;
each *Yes*, *No* or *Use default from settings*): **Show overview**, **Show Prices**, **Show
Configurator Pages**, **Show questions**, **Show question prices** (with each page's subtotal), **Expand Configurator Pages**
(all, none, the active page), **Show taxes**, **Show delivery option**, **Show payment option**,
**Show net in B2C mode**. Products with recurring prices get a second overview; **Overview to show
first** orders the two. Labels: "Base price", "Net price" (or "…for %s items", "…per item"), "Gross
total", "Total", "Including %s tax" / "Plus %s tax", "Delivery", "Payment".

## The product advisor

A floating button in the corner the store chose (**Corner of the product advisor**) opens a chat window: a
header "Product advisor" with move, expand and close, the messages, a typing indicator, a field "Type your
question…" and **Send**. Its greeting is the store's **Greeting**. The same button and window are on the
product list, the product page (there as the product finder) and the cart, and, with the product finder on, on the website's own pages while a conversation is open (the host
prints `ConfigboxChatAdvisorHelper::getPageScript()`; Joomla's system plugin does).

- The button shows its label where that fits beside the page's content, else it is a 48px circle. It stands
  above the price bar and other fixed bars, in a top corner under the website's header.
- From a top corner the window opens downwards. Where the page is wide enough it makes room for the window.
- Below 576px the window is a sheet from the bottom, whatever the corner.
- Look: `chatadvisor.css` on the storefront's tokens, so it follows the colour scheme.
- To place the button yourself, put `<button type="button" class="cb-btn chatadvisor-toggle" disabled>` in your
  template; the floating one is not shown while yours is visible.
- A link in a reply to a page of the same site opens it with the conversation open; after every reply the cursor is
  back in the field (not on a phone).

### Customizing the advisor

Each part can be overridden alone, in `data/customization/templates/chatadvisor/`:

| Part | Keep | Reads from `$this` |
|---|---|---|
| `toggle.php`: the floating button | `.chatadvisor-toggle`, `disabled`; put its text in `.chatadvisor-toggle-label` beside an icon: it is hidden where it has no room | nothing needed; `getSurface()` is `configurator`, `cart`, `productlist` (also the product page and the website's pages), `checkout` or `quoterequest` |
| `header.php`: title, move, expand, close | `.chatadvisor-side`, `.chatadvisor-expand` with their `data-label-*`, `.chatadvisor-close`; each can be left out | nothing |
| `notice.php`: that it is an AI, who processes the messages, the privacy policy, the "I agree" step | `.chatadvisor-notice-agree` on the button when `asksForConsent()`; texts are the keys `AI_NOTICE_*` (also changeable in `overrides.ini`). Leaving the notice out is your decision under the EU AI Act (Art. 50) and the GDPR - keep what it says | `getProviderName()`, `getPrivacyPolicyUrl()` ('' = no link), `asksForConsent()` |
| `form.php`: input and send button | `.chatadvisor-form`, `.chatadvisor-input`, `.chatadvisor-send` | nothing |
| `default.php`: the whole panel | `.chatadvisor-panel` with its `data-chatadvisor-*` attributes, `.chatadvisor-window`, `.chatadvisor-messages` | `getSurface()`, `hasBinding()`, `getCartPositionId()`, `getProductId()`, `getCartLines()`, `getPageContext()`, `getGreeting()` |

- **Another place.** The four corners are the setting. Another corner on some pages:
  [`onConfigboxGetChatAdvisorCorner`](../com_configbox_events_and_observers.md#ai-assistant). In `custom.css`, on
  `.cb-content .chatadvisor-panel`: `--cbadv-gap` (distance from the edges), `--cbadv-button` (size) and `--cbadv-clearance` (the space it keeps to the page's last line, to the breadcrumbs and to "Configure" and "Buy"); or `right`,
  `left`, `top` and `bottom`. The wrapper carries `data-chatadvisor-corner`.
- **Clear of the page.** In a bottom corner the page's end gets room (`.chatadvisor-page-end`) and the button stands
  above the price bar and the cart's bar; in a top corner it stands under the header and the breadcrumbs, which get
  room below themselves (`.chatadvisor-page-start`). Breadcrumbs of your own: put `data-chatadvisor-header` on
  them. A bar of your own pinned to the window: `data-cb-obstruction="bottom"` (or `"top"`). **On a phone the
  button stands in the configurator's price bar and in the cart's phone bar** instead of above them, so it never lies over the answers: the bar's
  row (`.cb-pricebar-inner`) keeps room at its end (`chatadvisor.css`), and the script docks the button in any
  bottom bar whose row has at least the button's width as padding on the button's side. A bar of your own takes
  part with that padding; take the padding away to have the button above the bar again (a store's bar of its own
  in a template override is tested: `phone-floating-overlaps.spec.ts` PHONE-04). Joomla Cassiopeia's
  "back to top" button is hidden under the price bar and the cart's bar on a phone (`configurator.css`, `cart.css`).
  Where the button and "back to top" stand over the content, the product cards' and the product page's actions
  ("Configure", "Buy as shown") end before them (`--cbadv-actions-room`, on a phone too; PHONE-05/06).
- **State classes** on `.chatadvisor-panel`: `chatadvisor-open`, `-ready`, `-top`, `-side-left`, `-tall`, `-labelled`,
  `-busy`, `-page-has-button`; on `<html>` `chatadvisor-makes-room` and `-makes-room-left`. The script sets
  `--cbadv-edge`, `--cbadv-far-edge`, `--cbadv-dock`, `--cbadv-width`, and on `<html>` `--cbadv-page-room`, `--cbadv-end-room`, `--cbadv-start-room`,
  `--cbadv-actions-room`, `--cbadv-button-top`: read them, don't set them.
- **Events**, with `event.detail`: `cbChatAdvisorToggle` `{open, surface}` (bubbling, from the panel) when the window
  opens, closes or arrives open with the page; `cbChatAdvisorHandover` `{productId, cartPositionId, url}` on
  `document` when the product finder brought the visitor to a configurator.
- **The "I agree" step** (setting *Ask visitors to agree before the first message*): the panel carries
  `data-chatadvisor-ask-consent="1"`; input and send button stay off until `.chatadvisor-notice-agree` is clicked,
  which stores `localStorage.cbChatAdvisorConsent = '1'`, adds `is-consent-given` to the panel and fires the bubbling
  `cbChatAdvisorConsentGiven` from it. Until then the input shows its `data-placeholder-consent` ("Please agree
  first"); afterwards the full notice (`.chatadvisor-notice-full`) gives way to the one-line reminder
  `.chatadvisor-notice-short` (CSS on `is-consent-given`). Every message then carries `consent=1`; the endpoint refuses one without it
  (`errorCode` `CONSENT_REQUIRED`). To take the agreement from your own cookie banner instead, answer
  `onConfigboxChatAdvisorConsent(&$missing, $surface)` (server) and set the localStorage key from the banner's
  callback (browser). The privacy policy link comes from `ConfigboxPrivacyLinks::getPrivacyPolicyUrl()`
  (setting, then the store's own page, then `onConfigboxGetPrivacyPolicyUrl(&$url)`).
- **Who gets it, and what it knows and does:** `onConfigboxChatAdvisorIsAvailable`,
  [information sources](../com_configbox_product_information_sources.md), [tools](../com_configbox_custom_tools.md).
- **A page of your own:** `KenedoView::getView('ConfigboxViewChatadvisor')->setSurface('productlist')->setPageContext('…')->renderView()`;
  the panel brings its style sheets and script. For the stock pages (list, product, configurator, cart),
  `echo ConfigboxChatAdvisorHelper::getPanelHtml($kind, $view)` after the view gives the panel those pages get,
  once per page - what a platform's own page code (WordPress shortcodes, Magento blocks) calls; see the technical
  doc's "Where the panel comes from".
- **Not customizable:** the messages, links and suggestions are written by the script (style them by class); the check
  which links are of this site, the 60 seconds a link is remembered, and the width from which the page makes room
  (720px beside the window) are fixed in the script.

## States and messages

| State | What the shopper sees |
|---|---|
| `page-not-found` | "This page does not exist or is not active." |
| `login-required` | "Please sign in to configure this product." and **Sign in** where the host has a sign-in page (older markup) |
| Empty page | "There are no questions on this page." |
| Page switch | A skeleton after 150 ms, "Still loading…" after 4 s, then a fade. "Step %s of %s: %s" is announced and the focus moves to the heading. |
| Price updating | The meta line reads "Updating price…" and the amount is muted |
| Adding | "Adding to cart…" in place of the button's label until the cart loads; "Adding to the quote…" until the quote dialog (or the sign-in dialog) is open |
| Missing answer | "Please choose an answer." / "Please make a selection in this field." under the question |
| Out of range | "Enter a value between %s and %s.", "Enter a colour like #0E5A5E.", "Choose one file only.", "The file could not be uploaded. Please try again." |
| Rule conflict | A dialog "Change your selection?" with **Keep my selection** and **Change it** |
| Error | A dialog "That did not work" with **OK**: "We cannot add the configuration to the cart." A refusal of the quote dialog itself shows there too; errors inside the quote dialog show in its red box. |
| Signed in from **Add to a quote**, no quotes for this account | A dialog "No quotes for your account" with **OK**: "You cannot request quotes online with your account. Please put your configuration in the cart instead." The button is gone, the configuration stays |
| Advisor loading | The button is not shown until its script has run |

## Phone and tablet

- **From 992px** the column that is not the questions stays in view while scrolling; the questions
  column scrolls.
- **768 to 991px** the side column stays in view where the layout splits; a flat tablet layout
  stacks the blocks.
- **Picture across the top** is about 40 % of the window's height.
- **Below 768px**:
  - with button navigation, only "Step x of y" and the bar show, not the numbered steps;
  - the price bar shows the amount and "net · View selections" (the link is left out when the
    layout hides the overview on phones);
  - with button navigation, before the last page, **Next** (without the page's name) takes the
    finish buttons' place in the bar;
  - wherever the page has no button Next (the last page, or every page with tabs only) and both
    cart and quote are offered, "Add to a quote" moves under the questions, beside Back where there
    is one.
- Narrow step rows put the numbers above the names; a narrow overview puts names above values.

## Data

What the templates have to show, where it comes from, and its shape. Every template reads from
`$this`, the view object; each view class declares its properties with doc comments, so these files
are the list of what a template can use: `src/Configurator/Views/ConfiguratorPageView.php` for the
page, `QuestionView.php` beside it (and `Question<Type>View.php`) for a question, and the
block views named below.

### Data: the configurator page

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `product` | The product: title, page navigation switches, visualization type, dispatch time, prices | `ConfigboxModelProduct::getProduct()`, which is `ConfigboxCacheHelper::getProduct()` | The `product` record (`generated/records/read/product.php`, `ConfigboxRecordProduct`) plus what `ConfigboxCacheHelper::augmentProduct()` adds: prices and tax rates, `isConfigurable`, `firstPageId`, `prod_image_href`, `priceLabel`. `classes/datahelpers/ConfigboxProductData.php` lists the keys by hand |
| `page`, `prevPage`, `currPage`, `nextPage` | The page shown (its `description` already run through content plugins), and its neighbours, `null` where there is none | `ConfigboxModelConfiguratorPage::getPage()` and `getPages()`, which read `ConfigboxModelPages` | The `page` record (`generated/records/read/page.php`, `ConfigboxRecordPage`) plus `url`. `classes/datahelpers/ConfigboxPageData.php` lists the keys by hand |
| `questions` | The page's questions, keyed by question id, each with its answers in `answers` | `ConfigboxQuestion::getQuestion()`, from `ConfigboxModelQuestions::getRecords()` and `ConfigboxModelAnswers::getRecords()` (cached by `ConfigboxCacheHelper`) | `ConfigboxQuestion` (or the question type's subclass), which extends the generated `ConfigboxRecordQuestion` (`generated/records/read/question.php`); each answer is a `ConfigboxAnswer`, which extends `ConfigboxRecordAnswer` (`generated/records/read/answer.php`) |
| `questionsHtml` | Each question's HTML, keyed by question id, in the page's order | the question type's view (`ConfigboxViewQuestion_<Type>`), see the next table | Strings |
| `questionsData` | What each question's view worked out (applies, bounds, description, picture, the answers' presentation) over the record's own keys | `ConfigboxViewQuestion::getConfiguratorData()` | Plain arrays keyed by question id |
| `configuratorDataJson` | What the scripts read from `#configurator-data`: `missingProductSelections`, `cartPositionId`, `cartQuantity`, `hasQuantityQuestion`, `productId`, `pageId`, `product`, `page`, `questions` (the `questionsData`), `dateFormat`, `blockNavigationOnMissing`, `pageSequence`, `changeUrlsOnNav`, `configurationLinkCode`, `configurationLinkInUrl`, `sessionPending` (the page was drawn before the visitor had a session, see [A new visitor's session](#a-new-visitors-session)), `restoreCode` (the selections, for starting the configuration anew). Without permission to see prices, the price keys are taken out | the view class | JSON string |
| `missingProductSelections`, `missingPageSelections` | The required questions still unanswered, in the product and on this page | `ConfigboxModelCartPosition::getMissingSelections()` | Plain arrays with `title`, `id`, `pageId`, `productId`, `message` |
| `cartPositionId`, `agentHandoff` | The cart line being configured; whether a customer's AI agent prepared it (`name`, `mode`) or `null` | `ConfigboxModelConfiguratorPage::ensureProperCartEnvironment()`, `ConfigboxAgentHandoff::getNotice()` | Int; plain array or `null` |
| `pageLayout`, `showSummaryLink` | Where the picture, the overview and the questions go per screen size; whether the price bar links to the overview | `ConfigboxPageLayout::forProduct()` | `ConfigboxPageLayout` (ask it `showsBlock()`); boolean |
| `selectionsHtml`, `pricingView` | The overview, ready HTML; the view that rendered it, with its `pricing` | `ConfigboxViewBlockpricing` (see the blocks below) | String; `ConfigboxViewBlockpricing` |
| `visualizationHtml`, `tabNavigationHtml`, `productDetailPanes`, `pageEditButtonsHtml` | The picture, the steps, the product's panes, the quick edit buttons, each as ready HTML | `ConfigboxViewBlockvisualization` (or `ConfigboxViewSdvisualization`), `ConfigboxViewBlocknavigation`, `ConfigboxViewProductdetailpanes`, `ConfigboxQuickeditHelper` | Strings |
| `showTabNavigation`, `showButtonNavigation`, `blockNavigationOnMissing`, `showPrevButton`, `showNextButton`, `showFinishButton`, `showAddToCart`, `showAddToQuote`, `quoteNeedsLogin`, `showQuoteUnderQuestions`, `showVisualization`, `showProductDetailPanes`, `showBarPrices`, `showNetPrices`, `canQuickEdit`, `showPageHeading`, `useGaEnhancedTracking` | What the page shows (see [Variants](#variants) and [The finish buttons](#the-finish-buttons)) | the product's and the store's settings, `ConfigboxCommerce2Partner::getConfiguratorFinishOptions()`, `ConfigboxConfiguratorApiHelper`, `ConfigboxChatAdvisorHelper` | Booleans |
| `pageSequence`, `pageNumber`, `pageAnnouncement`, `pageHeading`, `dispatchText` | The product's page ids in order, the page's position from 1, what a page switch announces ("Step 2 of 3: …"), the H1, "Ships in %s days" | the view class | Ints and strings |
| `nextButtonClasses`, `prevButtonClasses`, `finishButtonClasses`, `urlFinishButton` | The navigation buttons' classes, trigger classes included; `urlFinishButton` is always `''` (Add to cart is sent by the script) | the view class | Strings |
| `structuredData`, `params` | The JSON-LD (when the store puts it on the configurator); the host page's parameters | `ConfigboxModelProduct::getStructuredData()`; the host | JSON string; `KStorage` |

`configuratorPage`, `elements` and `element` are old names (deprecated): `configuratorPage` is `page`,
`elements` holds the same objects as `questions`.

### Data: a question

A question type's template (`views/question_<type>/tmpl/default.php`) and the shared parts in
`views/question/tmpl/` read from the question's view, `ConfigboxViewQuestion` or its type's subclass.

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `question` | The question record: title, type, unit, display settings, a store's own fields. The view never writes to it | `ConfigboxQuestion::getQuestion()` | `ConfigboxQuestion` (or the type's subclass), shape `ConfigboxRecordQuestion` (`generated/records/read/question.php`) |
| `answers` | One per answer, keyed by answer id, in the answers' order: the answer record in `->answer`, and what the view worked out: `cssId`, `applies`, `disableControl`, `isSelected`, `price`, `priceRecurring`, `wasPrice`, `wasPriceRecurring`, `showAvailabilityInfo`, `availabilityText`, `description`, the picker and option pictures | the view class (`prepareTemplateVars()`) | `ConfigboxAnswerPresentation[]` (`classes/ConfigboxAnswerPresentation.php`); `->answer` is a `ConfigboxAnswer`, shape `ConfigboxRecordAnswer` (`generated/records/read/answer.php`) |
| `selection`, `outputValue` | The current answer, and how it reads | `ConfigboxConfiguration::getSelection()`, `ConfigboxQuestion::getOutputValue()` | Depends on the question type (`mixed`); string |
| `applies`, `disableControl`, `minValue`, `maxValue`, `description` | Whether the question's rule holds, whether the input is disabled, the bounds in force now, the description after content plugins | the view class, from the question's rules and calculations | Booleans; numbers or `null`; string |
| `imageSrc`, `imageCssClasses`, `imagePreloadAttributes`, `questionCssId`, `questionCssClasses`, `questionDataAttributes`, `showHeading`, `showLabel`, `labelFor`, `hasAnswerPictures`, `hasRuleBoundAnswers`, `hasValidationMessage`, `validationMessage` | The decoration picture, the wrapper's id, classes and data attributes, how the title shows and what it labels, whether the tiles show pictures, whether a rule can switch an answer off, the error line | the view class | Strings and booleans |
| `currentAnswer`, `describedItem` | Set while a template renders: the answer in hand (for the shared answer parts), and what the description button and dialog show | the view class (`describe()`) | `ConfigboxAnswerPresentation` or `null`; plain array or `null` |
| `product`, `priceLabel`, `priceLabelRecurring`, `showPricing`, `showPricesOnRequest`, `canQuickEdit` | The product (as on the page), its price labels, whether prices show | `ConfigboxModelProduct::getProduct()`, `ConfigboxConfiguratorApiHelper`, `ConfigboxPermissionHelper` | As above; strings and booleans |

Some types add their own: `question_calendar` `earliestDate`; `question_ralcolorpicker` `ralColors`,
`ralColorGroups`, `selectedColorId`, `selectedColorGroupId`; `question_upload` `acceptedTypes`,
`extensions`, `maxBytes`, `uploadLimitsText`, `tooLargeText`, `typeNotAcceptedText`. Each is declared
in its type's view class.

### Data: the blocks

| View | On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|---|
| `blockpricing` (overview) | `pricing` | The totals, per page, per question and per answer, delivery, payment and taxes, each with a `…Formatted` counterpart | `ConfigboxModelCartPosition::getPricing()` | A nested plain array, described key by key in that method's doc comment |
| `blockpricing` | `showPages`, `showQuestions`, `showPrices`, `showQuestionPrices`, `showTaxes`, `showDelivery`, `showPayment`, `expandPages`, `mode`, `canSeePricing`, `showPricesOnRequest` | What the overview shows; `b2b` (net prices) or `b2c` | the product's price overview fields (`pm_regular_*`, `pm_recurring_*`, `pm_show_delivery_options`, `pm_show_payment_options`), the store's `disable_delivery`, `ConfigboxPrices::showNetPrices()`, `ConfigboxConfiguratorApiHelper` | Booleans, an int and a string |
| `blocknavigation` (steps) | `pages`, `pageId` | The product's published pages, in order; the current one | `ConfigboxModelConfiguratorPage::getPages()` | `page` records plus `url`, as `page` above |
| `blockvisualization` (picture) | `visualizationSlots`, `urlBaseImage` | Every picture the composite can hold, per question and answer (`type`, `css_classes`; an answer's also `css_id`, `visualization_image` as a URL, `selected`); the base picture | `ConfigboxProductImageHelper::getVisualizationImageSlots()`, the product's `visualization_base_image_href` | Plain objects (rows of the visualization query plus those keys); string |
| `generatedvisualization` (generated image) | `picture`, `imageUrl`, `isGenerated`, `product`, `cartPositionId` | The kept image, or `pending` until `configbox/visualization` has it made; the address to show first; whether that is a generated one | `ConfigboxVisualization::getForPosition()` | Object with `state`, `imageUrl`, `modelUrl`; string; boolean; the `product` record; int |
| `finishbuttons` | `showCart`, `showQuote`, `quoteNeedsLogin`, `cartClasses`, `quoteClasses` | Which finish buttons show and their classes | `ConfigboxCommerce2Partner::getConfiguratorFinishOptions()` | Booleans and strings |
| `chatadvisor` | `surface`, `cartPositionId`, `productId`, `cartLines`, `toggleInPage`, `pageContext` (protected) | Which page the panel sits on, the cart line and product a conversation binds to, every cart line's product, whether the page has its own open button, what the host page says about itself. The conversation itself is loaded by `assets/javascript/chatadvisor.js` | the view class | Strings, ints, an array of ints keyed by cart line id, a boolean; no records |

The product, its pages, questions and answers are property-driven models (`ConfigboxModelProducts`,
`ConfigboxModelPages`, `ConfigboxModelQuestions` and `ConfigboxModelAnswers` define their properties,
see [KenedoModel](../../technical/com_configbox_kenedo_model.md)), so their shape is generated
([Type generation](../../technical/com_configbox_type_generation.md)); the API schemas are
`generated/schemas/read/product.json`, `page.json`, `question.json` and `answer.json`. Records can carry
fields a store added through `model_property_customization/`: they appear in `getRecord()` and
`getRecords()`, so in `$this->product`, `$this->page`, every `$this->question` and every
`$answerPresentation->answer`, and, once the store re-runs `configbox:generate-types`, in its
generated shapes. A question type of its own can add properties to its view class
([Custom question types](../com_configbox_custom_question_types.md)). The product as the Commerce API
and webhooks give it: [`product` payload](../../technical/reference/webhooks/payload-product.md). The
same product and configuration as a customer's AI agent reads them:
[`cbx_shop_get_product`](../../technical/reference/storefront-mcp/cbx_shop_get_product.md) and
[`cbx_shop_get_configuration`](../../technical/reference/storefront-mcp/cbx_shop_get_configuration.md).

To give a template more to show, override the view class or the model as
[Controllers & models](../com_configbox_overriding_controllers_and_models.md) describes, and read the
added value from `$this` in your template override.

## Technical details

Where a coding agent looks:

- Change the markup: [Overriding views and templates](../com_configbox_overriding_views_and_templates.md), with the templates in the tables above and below; a configurator page's **Template** field picks another page template, and the question slots are described under the table below.
- Restyle: [the design guide](../com_configbox_storefront_design.md) for tokens and component classes, [Assets and AMD](../com_configbox_assets_and_amd.md) for `custom.css`.
- Add behaviour: [Assets and AMD](../com_configbox_assets_and_amd.md) for your own modules, `cbViewInjected` and the jQuery events listed below; server-side reactions, such as `onConfigBoxAddToCart`, in [Events and observers](../com_configbox_events_and_observers.md).
- Change a text: [Language overrides](../com_configbox_language_overrides.md), with the keys above.
- Change what a request does: [Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md) (controllers `configuratorpage` for answers, page switches, missing answers and Add to cart; `commerce2partner` for the quote dialog; `chatadvisor` for the advisor).
- A question type of your own, or how a type's answers reach AI assistants: [Custom question types](../com_configbox_custom_question_types.md) and [Question types and AI](../com_configbox_question_types_and_ai.md); how questions, rules and the selection request work: [Configurator questions](../../technical/com_configbox_configurator_questions.md); the advisor: [Chat advisor](../../technical/com_configbox_chat_advisor.md).
- What the screen is for: [US-2.1 to US-2.11](../../functional/com_configbox_user_stories.md#epic-2--configure-a-product); what decides its variants: [the finish buttons](../../functional/com_configbox_storefront_screens.md#2-the-finish-buttons), [price state](../../functional/com_configbox_storefront_screens.md#12-price-state-shown-on-request-or-hidden) and [signed in or not](../../functional/com_configbox_storefront_screens.md#15-signed-in-or-not-for-the-configurator).

| Part | Template | Classes to target |
|---|---|---|
| Question (every type) | `views/question_<type>/tmpl/default.php`, shared sub-templates in `views/question/tmpl/` (`question_heading`, `question_decoration`, `description_dialog`, `validation_feedback`, `answer_pricing`, `answer_note` ...) | `#question-<id>.question.type-<type>`, state `.applying-question` / `.non-applying-question`, `.hide-non-applying` / `.grey-out-non-applying`; `data-question-id`, `data-question-type`; tiles `.cb-answers-frame` > `.cb-answers` (`--cb-tiles`) |
| Overview | `views/blockpricing/tmpl/default.php`, `footer.php` | `.pricing-total-gross`, `.pricing-total-net`, `.cb-summary-price`, `.cb-disclosure-row` |
| Steps | `views/blocknavigation/tmpl/default.php` | `.block-navigation .cb-steps .cb-step.trigger-switch-page` |
| Picture | `views/blockvisualization/tmpl/default.php` | `.visualization-frame`, `.base-image` |
| Generated image or 3D model | `views/generatedvisualization/tmpl/default.php`, part `status.php` | `.cb-visualization`, `-stage`, `-image`, `-model`, `-status`, `-busy`, `-note` |
| Finish buttons | `views/finishbuttons/tmpl/default.php` with the parts `quotebutton.php` and `cartbutton.php` (place with `$this->getFinishButtonsHtml()`) | `.trigger-add-to-cart`, `.trigger-add-to-quote` (keep them); `.cb-finish-blocked` (the sentence), `.trigger-finish-sign-in`, the `<template class="cb-finish-after-sign-in">` with the buttons a sign-in may bring. A quote button of your own anywhere on the page: the attribute `data-cb-add-to-quote`; the event `cbFinishButtonsUpdated` says after a sign-in what applies ([details](../../technical/com_configbox_partner_area_and_quote_from_configurator.md#on-the-hosts-own-product-page-magento)) |
| Advisor | `views/chatadvisor/tmpl/default.php` with the parts `toggle.php`, `header.php`, `form.php`: [Customizing the advisor](#customizing-the-advisor) | `.chatadvisor-panel`, `.chatadvisor-messages`, `.chatadvisor-toggle` |

- A question template override has two slots: `templates/question_<type>/<layout>.php` (one type) and `templates/question/<layout>.php` (every type), tried in that order before core.
- jQuery events a script can listen to with `cbj(document).on(...)` (page-wide ones are fired on `document`, per-question ones on the question's div and bubble up): `cbSelectionChange`, `cbPricingChange`, `cbPageSwitchStart` / `cbPageSwitchEnd`, `cbQuestionActivation` / `cbQuestionDeactivation`, `cbAnswerActivation` / `cbAnswerDeactivation`, `cbValidationChange`, `cbRequiredPageSelectionsMade` / `...Missing`, `cbRequiredProductSelectionsMade` / `...Missing`, `cbSelectionRequestFailed` (question id and answer: an answer could not be saved, or a newer one took its place). What the question then says comes from the texts `CONFIGURATOR_ANSWER_NOT_SAVED` and `CONFIGURATOR_ANSWER_RELOAD_NEEDED` (`overrides.ini`); it is shown through `cbValidationMessageShown` like every message on a question. A finish button of your own calls `configurator.prepareToFinish()` first, which refuses while an answer is not saved. A flow that hides questions answers `cbQuestionRevealRequest`.
- On a page switch the script wraps the view in `.configurator-page-wrapper` and replaces its content with `getPageHtml` (it names the page's own configuration, `cart_position_id`), then fires `cbViewInjected`.
- `cbConfigurationRestored` (jQuery, on `document`) with `{cartPositionId, previousCartPositionId, reason, leftOutCount}`: the page works with another configuration from now on - see [A new visitor's session](#a-new-visitors-session). A script of yours that keeps the cart position id takes the new one here, or asks `configurator.getCartPositionId()` each time.
- Hooks the scripts need, keep them in an override: `.trigger-switch-page` with `data-page-id` and a real `href` (steps, Back, Next, the bar's Next), `.cb-page-nav-next` (dimmed by Block Navigation), `.trigger-add-to-cart` / `.trigger-add-to-quote` with `data-needs-login` for a guest, `.cb-pricebar-summary-link` and `#cb-configurator-summary`, `.chatadvisor-toggle` with `aria-controls="chatadvisor-window"`, `.cb-configurator-main` and `.cb-page-skeleton` (the loading state), `[data-page-announcement]`. The dialogs are `<template id="cb-dialog-rule-change">` and `<template id="cb-dialog-error">` in `dialogs.php`; the quote dialog is `views/commerce2partner/tmpl/quotedialog.php` (`assets/javascript/commerce2quotedialog.js`).
- **The quote dialog's parts.** `quotedialog.php` (the dialog: title, the open quotes with their search, **A new quote**, the buttons; reads `dialogQuotes`, `dialogQuotesCut`, `dialogShowsPrices`, `dialogAsksCustomer`, `dialogAsksReference`) renders `quotedialog_customer.php` (a partner's "Who is the quote for?"; reads `dialogCustomerSelectHtml`, `dialogHasCustomers`) and `quotedialog_reference.php` (the reference and note of a new quote, for sales partners too since 4.2; reads nothing) with `renderView()`, so each can be overridden alone in `data/customization/templates/commerce2partner/`. The data comes from `ConfigboxViewCommerce2Partner::prepareQuoteDialog()`: at most 200 open quotes (`DIALOG_QUOTES_MAX`; `dialogQuotesCut` adds "Your newest %s open quotes are listed."), more than ten get the search field. The customer select prints 50 customers and asks the server for more as the person types (`ConfigboxCustomerSelectHelper`, `PRINT_MAX`, `SEARCH_MAX`); its first option "Choose a customer" (value `''`, `data-placeholder`) labels the empty field and is no row of the list - `configbox/tomselect` makes any other `''` option with a label a real choice ("None"), so a select of a store's own marks its prompt `data-placeholder` the same way. The script reads, and an override keeps: `.commerce2-quote-dialog`, `.commerce2-quote-dialog-form`, `-quotes`, `-choice`, `-title`, `-search`, `-selected-label`, `-no-match`, `-new-fields`, `-customer-name`, `-error`, `.button-commerce2-quote-dialog-submit`, and the field names `quote_id`, `customer_id`, `customer_name`, `customer_reference`, `buyer_note`. While a search is on, the chosen row that is no match carries `.is-kept-selected` and `.commerce2-quote-dialog-selected-label` shows; the customer select sits in `span.cb-select.commerce2-quote-dialog-customer-select` with the arrow icon. After a quote was made the page goes on to the quote, with no DOM event first; the only event of the module is `cbFinishButtonsUpdated` after a sign-in, described above.

The override paths per platform are in [Overriding views and templates](../com_configbox_overriding_views_and_templates.md); scripts in [Assets and AMD](../com_configbox_assets_and_amd.md).

## A new visitor's session

ConfigBox's session (`KSession`, the `cb_…` cookie) starts with the first thing written to it, not with the first page view. On most
storefront pages that is at once - the form token of the page's forms is kept in the session, so that a sign-in or a currency change
works at the first try. The configurator page is the exception. A visitor
without the cookie gets the configurator page drawn on a **provisional** session: the temporary user, cart and configuration the page
needs are made, but no session and no cookie (`KSession::beginProvisional()` in `ConfigboxViewConfiguratorpage::display()`; the
page's data says `sessionPending: true`). The page's script, `configbox/configurationsession`, then starts the configuration under the
visitor's session before anything else is sent (`configuratorpage.restoreConfiguration` with the page's `restoreCode`); the answer brings
the cookie and the session's form token. Pages a new visitor opens at the same instant take turns for that with a Web Lock
(`navigator.locks`, name `cbx-configuration-session`): the first one makes the session, the others come with its cookie, and every tab has
a configuration of its own in the one cart.

That page carries no form token until its configuration is started (it would be nobody's). A POST form of the site sent meanwhile -
the currency picker beside the configurator, a sign-in box - waits for the start, gets the session's token and is sent then; a start
that failed is tried once more for it. A store's own script that sends such a form should use `form.requestSubmit()`, not
`form.submit()`, which fires no submit event and so cannot be held.

No page waits for the lock longer than 10 seconds, and none holds it longer: a tab whose request hangs does not stop the visitor's
other tabs. A page that waited that long goes on without the lock, and a holder lets go of it while its own request goes on; the
safety net below heals a second session that may come of it.

**The safety net.** When the server says the page's configuration is not the visitor's (`404 CART_POSITION_NOT_FOUND` from
`makeSelection` or `getVisualization`, `code: CART_POSITION_NOT_FOUND` from `addConfigurationToCart`) - the session ended, or a browser
without Web Locks (an `http://` address) started two sessions after all - the page starts its configuration anew the same way, with the
selections of the latest answer, and goes on: the answer is sent again, the picture asked for again, the page drawn again
(`configurationSession.redraw()`). The configuration of somebody else is never taken over; the new one is always a new cart position.
`makeSelection` refuses a configuration that is not the visitor's.

**For a store's script:** `configbox/configurationsession` has `whenReady()` (a promise, settled once the page's configuration is the
visitor's - wait for it before a request of your own that names the cart position), `recover()`, `redraw()`,
`usePosition(answer)` (the page shows another configuration the server made for the visitor, as a link's) `withSessionLock(fn)`
(for a request of your own that may start the session) and `withSessionLockForNewVisitor(fn)` with `noteSession()`: the lock only while
this browser has no session with the site yet, as `configbox/m2` does for Magento's `getConfiguratorHtml` - a returning visitor's product
pages load side by side. The mark is the `localStorage` key `cbx-configuration-session`, set after an answer that made or used the
session and removed by `recover()`. On the server,
`onConfigboxAfterRestoreConfiguration` `($positionId, $productId, $leftOut)` follows each restart (on Magento also the
configuration a new visitor's first `getConfiguratorHtml` makes, with `$leftOut` empty) ([Events and
observers](../com_configbox_events_and_observers.md)). Texts: `CONFIGURATION_RESTORE_FAILED` when it could not be started.

## The price bar's switches

Three store switches in Settings › Configurator, no per-product setting; each adds or removes a class or a part
of `configuratorpage/pricebar.php`, which stays an overridable template part. The view sets:

| Setting | View variable | Off |
|---|---|---|
| **Price bar stays at the bottom of the screen** (`pricebar_sticky`) | `$priceBarSticky` | The bar gets `.cb-pricebar-inflow` and stands in the page after the questions; it loses `data-cb-obstruction="bottom"`, publishes no `--cb-pricebar-height`, and on a phone the advisor button no longer docks in it - it floats clear of the content as elsewhere |
| **Second amount in the price bar** (`pricebar_second_line`) | `$showBarSecondLine` | With net prices, no gross amount beside them (`.cb-pricebar-second-amount`): "net · Ships in … days". The tax statement ("net", "incl. tax") and the dispatch time always stay; with gross prices there is no second amount, so nothing changes |
| **View selections link on phones** (`pricebar_summary_link`) | `$showSummaryLink` (also false where the page layout hides the overview on a phone) | No `.cb-pricebar-summary-link` |

Not switches: hiding prices (the price settings), the advisor, the quantity, the delivery estimate and which
buttons show have their own settings. A store's own `pricebar.php` reads the three variables.

## Settings that change it

| Setting | Where | Effect |
|---|---|---|
| **Configurator page layout** | Product, Settings › Configurator | The preset |
| **Show page navigation using tabs** / **with next and previous buttons** | Product | Steps |
| **Block Navigation if selections are missing.** | Product | Next waits |
| **Show cart button only on last page** | Product, Settings | Where the finish buttons show |
| **What type of visualization do you want to use?** | Product | The picture |
| **Show product detail panes in configurator pages** | Product | Panes |
| Price overview settings (above) | Product, Settings › Selection overview | The overview |
| **Dispatch Time** | Product | "Ships in %s days" |
| **Links to a configuration** (address bar, two buttons, days) | Settings › Configurator | `getConfigurationLinksHtml()` in the overview, see [Links to a configuration](../com_configbox_configuration_links.md) |
| Question and answer settings (title and description display, while disabled, availability) | Question, answer | The question's frame |
| **Turn on sales partners**, a partner's **May place orders** and **Pricing** | Settings, company record | The finish buttons |
| **Configurator for signed-in customers only** | Settings › Configurator | Sign-in page for guests |
| **Enable the configurator advisor**, **Corner of the product advisor**, **Greeting** | Settings › AI Configurator Assistant | The advisor |
| **Colour scheme of the storefront** | Settings › Storefront pages | Light, dark or the website's |
| **Answer prices** | Settings › Configurator | Full prices or surcharges on the answers |
| **Price bar stays at the bottom of the screen**, **Second amount in the price bar**, **View selections link on phones** | Settings › Configurator | The price bar |
| **How the answers are laid out** | Question (radio buttons, pictures) | Grid, one per row, compact, large pictures |
| **Lines shown** | Question (multi-line text) | The field's height |
| Page CSS classes | Configurator page | Classes on the view, for a page's own styling |

## Easy to overlook

- Design tiles for two-line titles. A word is not divided to keep more tiles in a row: a question with a word wider than its tile gets one tile
  in a row (names are hyphenated only when a word does not fit that one tile either), and all its prices stand beside the names or all below. `configbox/tilelayout` decides it and
  sets classes on the question's `.cb-answers`: `is-stacked`, `has-long-titles`, `has-long-words`, `is-hyphenated`.
  Restyle them in `custom.css`: `--cb-tiles` is the number in a row, `hyphens` on `.answer-title` the hyphenation. To decide
  differently, point `configbox/tilelayout` at your own module with the same `init()` in `cbGetCustomScriptModules()`
  ([Assets and AMD](../com_configbox_assets_and_amd.md)).
- A dispatch time of 1 currently reads "Ships in 1 days".
- The price bar sits above everything else on the page; host widgets in the bottom corners must
  clear it.
- Products with many pages: the step tabs scroll sideways and never break a name mid-word.
- Flows: [From product to order](flows.md#from-product-to-order-by-commerce-mode),
  [Prices](flows.md#prices-shown-on-request-or-hidden),
  [Finishing a configuration](flows.md#finishing-a-configuration-which-buttons-for-whom).
