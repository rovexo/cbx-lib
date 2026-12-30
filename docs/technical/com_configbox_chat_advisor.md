# The configurator chat advisor

> **Scope:** the AI chat assistants on the configurator, the cart and product list
> pages — concept, architecture, the tool surface, page driving, the knowledge model, the wishlist,
> the journal and its analysis layers, and how it relates to the MCP server ·
> **Last reviewed:** 2026-12-17

There are **two assistants sharing one configuration**, each on its own switch:

| | Surface | Enabled by | What it is for |
|---|---|---|---|
| **The configurator advisor** | `configurator`, `cart` | `ai_advisor_enabled` | Getting ONE product's configuration right |
| **The product finder** | `productlist` | `ai_catalog_advisor_enabled` | Working out WHICH product, then handing the visitor over |

The first one goes along into the Commerce checkout and the quote request (`checkout`, `quoterequest`; also needs
`ai_may_assist_checkout`), where it fills in the form: §14.

A store visitor configuring a product gets a floating chat panel. The assistant knows the product
(structure, answers, prices, descriptions, detail panes), talks in the visitor's language, and can
**act**: make selections, explain why something is unavailable, run what-ifs, drive the visitor's
page, and put the finished configuration in the cart.

A visitor on a product list page gets the same panel with a different brief: it knows the **whole
catalog** rather than one product, and its job ends in a handover — opening a product's
configurator, or adding a non-configurable product to the cart. See §13.

Everything either of them does is journaled; everything they *couldn't* do is filed on a
categorized wishlist for the teams that can fix it.

The model can come from any supported provider: the advisor builds an Anthropic Messages request and
the gateway translates it. See [AI providers](com_configbox_ai_providers.md).

All paths below are relative to the component root.

---

## 1. The concept — one state, two clients

The design rests on a single decision: **the assistant is a second client of the same runtime API
the page itself uses.** Its tools are thin wrappers over the `configuratorpage` controller tasks
(`setSelection`, `getConfiguration`, `previewSelection`, `explainQuestion`, `addConfigurationToCart`),
executed in-process **in the visitor's own request and session**.

That answers every "how do web clicks and assistant actions reconcile" question at once:

- There is only ONE configuration state — the session's cart position.
- One validation path — the same ownership, product, selectable and needsConfirmation guards that
  protect the page protect the assistant (and every other headless client).
- One refresh mechanism — after the assistant acts, the panel calls the configurator's own
  `switchPage()`, which re-renders from the server and re-seeds the client store, so the
  assistant's work looks exactly like the visitor's own clicks.

The assistant can therefore never do anything the visitor could not do themselves. There is no
admin surface, no catalog write, no other user's data behind any of its tools.

```
visitor message
  └─ panel (assets/javascript/chatadvisor.js)
       └─ POST cbx-api chatadvisor::sendMessage            (visitor's own session)
            └─ ConfigboxChatAdvisorHelper::handleMessage
                 └─ ConfigboxAiGateway::send ⇄  tools      (server-side loop, ≤ 8 rounds)
                      get_configuration   ─┐
                      set_selection       ─┤
                      preview_selection   ─┤ ConfigboxCliHelper::runTask()
                      explain_question    ─┤   → ConfigboxControllerConfiguratorpage
                      add_to_cart         ─┤
                      edit_configuration  ─┘   (cart surface only)
                      show_page / scroll_to_question  → queued as uiCommands
                      add_wishlist_item / suggest_replies → turn state
       ┌─ reply + stateChanged/addedToCart/openedForEditing flags + uiCommands + quickReplies
  panel renders the reply (markdown), applies page effects in ONE re-render, follows redirects
```

## 2. Configuration

Settings live in the store settings' **AI Configurator Assistant** group (`src/Store/Models/ConfigModel.php`,
`ai_*` fields): the two enable switches, the corner of the button, chat model, analysis model, persona, greeting,
house rules, the four permissions (may add to cart, may drive the page, may change the cart, may help in the checkout), rate
limit, journal switches and retention.

The API keys sit beside it in the **AI providers** group, one per provider; a model choice names its
provider. Which providers and models there are, and how a request reaches them:
[AI providers](com_configbox_ai_providers.md).

**Two switches, one configuration.** `ai_advisor_enabled` turns on the configurator advisor (and
with it the cart), `ai_catalog_advisor_enabled` the product finder on list pages and product pages. Everything else
is shared deliberately — two copies of the key, model, persona and house rules would be two things
to keep in step for no benefit. The catalog switch defaults **off**, including on installs that
already ran the advisor (migration `3.8.38`): the surface is visitor-facing and billed per
conversation, so it is an explicit decision rather than something an update switches on.

`ConfigboxChatAdvisorHelper::isConfigured($surface)` is the gate, and it is asked **per surface** —
by the host page's controller before rendering the panel (which brings its own CSS and init call), and by
`sendMessage()` before accepting a message. A `false` therefore *removes* the feature rather than
hiding it. `onConfigboxChatAdvisorIsAvailable($surface)` receives the surface, so a site can open
one assistant to customers while keeping the other to staff; an observer that declares no parameter
keeps working untouched.
`ConfigboxChatAdvisorHelper::getSettings()` resolves them; a legacy gitignored
`data/store/private/settings/chatadvisor.json` is imported once by migration 3.7.6 and still
works as an override source for the fields it carries.

Without a key (or with the feature off) there is no panel markup, no assets, and the endpoint
refuses. The panel is **one view** — `views/chatadvisor/` — rendered by whichever page wants it
(`ConfigboxControllerConfiguratorpage::display()`, `ConfigboxControllerCart::display()`,
`ConfigboxControllerProductlist::display()`, `ConfigboxControllerProduct::display()`, and `ConfigboxControllerM2configurator` for Magento's
injected fragment). What differs between the surfaces is piped in through the view's setters:
`setSurface()`, and on the cart the binding below. `setSurface()` defers to
`ConfigboxChatAdvisorHelper::normalizeSurface()`, so the panel, the endpoint and the tool
definitions cannot drift apart over what a surface name means — and an unrecognised value always
falls back to the most restricted surface, never the other way round.

It used to be a template inside each host view, and the two copies of the shell were byte-identical
— kept in step by hand, and already drifting. Overriding it is now
`data/customization/templates/chatadvisor/default.php`, once, instead of one file per host view. Its parts
(`toggle.php`, `header.php`, `notice.php`, `form.php`) can be overridden alone:
[Customizing the advisor](../customization/storefront/configurator.md#customizing-the-advisor).

### The notice — what the visitor is told (since 2026-12-21)

`tmpl/notice.php`, between the title bar and the messages, on every surface: the visitor is talking to an AI
(EU AI Act Art. 50), what they write is processed by the provider of the store's chat model
(`ConfigboxAiModels::getProviderName($settings['model'])`), no personal data please (on the checkout and the quote
request: contact and address details are fine, passwords and payment details are not), and a link to the privacy
policy (`ConfigboxPrivacyLinks::getPrivacyPolicyUrl()`: the setting `privacy_policy_url`, then the store's own
privacy page, then the event `onConfigboxGetPrivacyPolicyUrl(&$url)`; no link when none is known).

With `ai_ask_consent` (*Ask visitors to agree before the first message*, `getSettings()['askConsent']`) the notice
carries "I agree": `chatadvisor.js` keeps input and send off until it is clicked (`localStorage.cbChatAdvisorConsent`),
sends `consent=1` with every message, and `ConfigboxControllerChatadvisor::consentIsMissing()` refuses a message
without it before anything else happens (`errorCode` `CONSENT_REQUIRED`) - so nothing reaches the provider.
A store can decide otherwise with `onConfigboxChatAdvisorConsent(&$missing, $surface)`.

### The binding — what grounds a conversation

Every message the panel posts carries a **cart position** and a **product**. The position is what
every tool acts on and what ownership is checked against; the product is whose catalog digest the
assistant is briefed on. Without both, `ConfigboxControllerChatadvisor::sendMessage()` refuses.

| Surface | Where the ids come from |
|---|---|
| Configurator | The view's own attributes (`data-cart-position-id`, `data-product-id`). A configurator page **is** a position, so they are always there. |
| Cart | A stored conversation when one is still valid; otherwise the **binding the page advertises** — `ConfigboxChatAdvisorHelper::getPanelBinding()`, rendered onto the panel as `data-chatadvisor-cart-position-id` / `-product-id` / `-lines`. |

The cart binding exists because there is no configurator view to read: the panel used to take the
ids from `sessionStorage` alone, which meant it only worked for a visitor who had talked to the
advisor on the configurator and travelled here. A cold arrival — back the next day, cart opened from
the menu, storage cleared — got a chat window that answered everything with "Missing
cartPositionId". The page binds to its **first line**, the row at the top of what the visitor is
looking at; that decides which product the assistant knows in depth, not what it can *do*, because
the cart tools take a line id and `list_cart_lines` shows them all.

`data-chatadvisor-lines` is the cart's position→product map, and it does two jobs: a stored
conversation whose line is no longer in the cart is dropped rather than posted and refused, and a
valid one is preferred over the page default so a conversation that travelled here still continues.
**An empty cart renders no panel at all** — nothing to bind to, and a chat window that cannot answer
is worse than none.

### Where the panel comes from — `getPanelHtml()`

The panel is not part of any page's view: the view's `display()` also renders the fragments a page
injects into itself (`getPageHtml`, `switchPage`), which must not bring a second panel. It is added
after the page's view by **`ConfigboxChatAdvisorHelper::getPanelHtml($kind, $view = null)`**, which
returns the HTML ('' where the page gets none) and renders it **once per page**:

| `$kind` | Panel | Needs |
|---|---|---|
| `productlist` | the product finder, by its own switch | - |
| `product` | the product finder, told the product (page context) | `$view`: `ConfigboxViewProduct` after `display()`; a published product |
| `configurator` (`configuratorpage`) | the configuring assistant | - |
| `cart` | the advisor on the cart, bound by `getPanelBinding()` | `$view`: `ConfigboxViewCart` after `display()`; its `showAdvisor` |

On Joomla the four storefront controllers (`productlist`, `product`, `configuratorpage`, `cart`) call it
after `display()`. **A platform that renders the views without those controllers calls it the same
way** - WordPress from its shortcodes, Magento from its blocks: render the view, then echo
`getPanelHtml()` for that kind after it. The once-per-page guard makes a second call (two shortcodes on
one page) harmless.

### The panel's geometry — what the visitor controls

The default is a 360x480 window in the store's corner, which is right for asking one question and
wrong for everything else: on a wide screen it lands **on top of the very questions it is talking
about**, and a long answer is read through a letterbox. Two buttons in the panel header fix that,
and one media query fixes the phone.

| Control | Class / property | What it does |
|---|---|---|
| Expand / Restore | `chatadvisor-tall` | The window becomes a full-height rail flush against its edge. |
| Move | `chatadvisor-side-left` | Which edge that is — the store's corner by default, the other one on request. |
| Width handle | `--cbadv-width` | A grab strip down the window's inner edge; drag, or arrow keys, to any width. Double-click resets. |

**The page makes room for the open panel (since 2026-12-14).** The panel is a fixed overlay, and the
questions column is where a right-hand panel sits: measured on the demo control cabinet, a question
the advisor had just scrolled to was a third covered by the corner window at 1,440 px and half by the
rail — and no vertical scroll fixes a horizontal overlap. So while the panel is open,
`chatadvisor.updatePageRoom()` gives `<html>` the class `chatadvisor-makes-room` (plus
`chatadvisor-makes-room-left`) and the custom property `--cbadv-page-room` (the rendered window's
inner edge to the viewport edge, plus 16 px); `chatadvisor.css` turns that into a padding on `<body>`
on the panel's side, and the host's layout reflows beside the panel. Only where at least
`MIN_PAGE_WIDTH` (720 px) of page is left: on a narrower window, and on a phone's bottom sheet, the
panel floats as before, and **`scrollToQuestion()` closes it to its button first** — the
conversation is kept, one tap brings it back, and the visitor sees what was pointed at. Called from
`applyLayout()`, `setOpen()` and `initPanel()`; pinned by AI-ADVISOR-09 in `chat-advisor.spec.ts`.
A host whose fixed header spans the full width keeps it under the panel — only the page's flow moves.

**The corner** is the store's choice: setting **Corner of the product advisor** (`ai_advisor_corner`,
migration 3.8.350; bottom right, bottom left, top right, top left), on the panel's wrapper as
`data-chatadvisor-corner`. A window that was never moved follows it; a side the visitor chose always wins.
From a top corner the window opens downwards.

**One floating button, clear of what the page needs.** It is part of the panel, on every page that has one.
`chatadvisor.js` places it and `chatadvisor.css` reads what it measured:

| Property | On | What |
|---|---|---|
| `--cbadv-edge` | panel | the bars at the button's edge: the price bar, the cart's bar on a phone, a host's own; in a top corner the site's header |
| `--cbadv-far-edge` | panel | top corner: the bars at the bottom, where the window has to end |
| `--cbadv-dock` | panel | bottom corner: the middle of a bar that keeps room for the button at its end (padding of `.cb-pricebar-inner` at least the button's width: the configurator's price bar on a phone), counted from the window's bottom; the button stands there, in the bar (`getDockingBar`) |
| `--cbadv-end-room` | `html` | padding for the element that ends the page (`.chatadvisor-page-end`, normally the footer), so the last line scrolls free of the button |
| `--cbadv-start-room` | `html` | top corners: padding under the breadcrumbs (`.chatadvisor-page-start`); the button stands in it, so it covers neither the breadcrumbs nor the page's first line |
| `--cbadv-actions-room` | `html` | how far "Configure" and "Buy" move aside where the button reaches over the cards or the product page |
| `--cbadv-button-top` | `html` | for the "back to top" button, which stands above the advisor's |

Where the round button reaches over the content it keeps clear of it by `--cbadv-clearance` (a token on the
panel, `--cb-gap-sm`): in a **bottom corner** the page gets room at its end, so its last line scrolls free (of the host's "back to
top" button too, which stands above ours in the bottom right), and
the button stands above the price bar or the cart's bar (their height plus the gap; a bar that slides in moves
it). In a **top corner** it starts under the site's header and the breadcrumbs, which make room below
themselves for it. The breadcrumbs are found as `nav[aria-label*="breadcrumb"]`, `.breadcrumb` or
`.breadcrumbs`; a template marks its own with `data-chatadvisor-header`. While the page scrolls the button can
pass over content in the middle of the page - that is what the room at the end (or the top) is for. A pinned
column taller than half the window (a configurator's sticky picture) does not count as header.

The button shows its label where that fits beside the page's content, else it is round
(`chatadvisor-labelled`). While the cart's checkout is open it is not shown.

**A button of your own.** Any `<button class="chatadvisor-toggle" disabled>` in a template opens the panel (the
script enables it), and while it is visible the floating one is not shown (`chatadvisor-page-has-button`).

Both are toggles, so each button has to say what the **next** press will do, not what the last one
did. Both of its labels are rendered onto the button server-side as `data-label-*` attributes and
swapped by `chatadvisor.applyLayout()` — the labels are translated, and this component has no way
to translate a string in JavaScript.

Three things about it are less obvious than they look:

- **The expanded window is `position: fixed`, and overrides `max-height`.** The default geometry
  caps the window at the room between the button and the far edge; an expand that only sets `height`
  inherits that cap and stops short of the height its own label promises — which reads as "the feature half-works"
  rather than as a bug. Going fixed also means top and bottom are simply `0`, with no arithmetic
  to keep in step with the toggle's size.
- **A full-height rail covers its own toggle.** That regression is already recorded in
  `chatadvisor.css` from the other direction, when the namespaced Bootstrap took the window's
  `position` and left it sitting on the button that opens it. The toggle is only ever needed to
  OPEN the panel and an open rail carries its own close button, so the floating one stands down while
  the rail is up. A button of the page's own stays: the page makes room for the rail.
- **The geometry is a preference and lives in its own `localStorage` key** (`cbChatAdvisorLayout`),
  never in the conversation's sessionStorage record. `restoreConversation()` removes that record
  wholesale when a transcript turns out to be about another product, and `setOpen()` only mirrors
  it once there are messages — so a layout kept in there would be thrown away by switching
  products, and would never be written at all by a visitor who expanded the panel before typing.
  Neither rule is wrong for a transcript; they are just the wrong rules for a preference. It is
  `localStorage` rather than `sessionStorage` for the same reason: "this is where I want it" is not
  a statement about the current tab.

**The width is a custom property, not a width.** `applyLayout()` sets `--cbadv-width` on the panel
and the stylesheet reads `width: var(--cbadv-width, 360px)`. The obvious implementation — an inline
`style="width: 560px"` on the window — is the wrong one, and fails in a place nobody would look: an
inline style outranks every stylesheet, so it also outranks the phone block's `width: auto`, and a
width chosen on a desktop would strand the bottom sheet at that width on a 390px screen. A custom
property is only read where it is asked for, and the phone block does not ask.

Three more rules the handle follows:

- **The inner edge is the one that moves.** The handle sits on the edge facing the page and swaps
  sides with the panel, so a right-hand panel widens when pulled left and a left-hand one when
  pulled right. The docked edge never moves.
- **Clamped on the way out, never written back.** A stored width wider than the current viewport is
  shown capped at `100vw - 48px` — the stylesheet's own cap, so the number reported to a screen
  reader cannot disagree with what is on screen — but storage keeps the original. Resizing a
  browser window is not changing your mind, and clamping into storage would shrink the choice
  permanently.
- **`0` means "whatever the stylesheet says", which is not the same as 360.** A panel nobody has
  dragged must follow the shipped value, including one a customization changed, rather than pin
  360px over the top of it. That is what a double-click on the handle stores.

The handle is `role="separator"` with `aria-orientation="vertical"` and is focusable: the arrow keys
resize it in 20px steps. A control that can only be dragged does not exist for anyone working by
keyboard, and "choose your own width" would then quietly mean "if you can hold a mouse".
`touch-action: none` on the strip is equally load-bearing — without it a touch drag is claimed by
the page's scrolling and no `pointermove` ever arrives, so the handle is dead on a touch screen
while working perfectly under a mouse. `setPointerCapture` is what keeps the drag alive once the
pointer leaves the 10px strip, which it does on the first pixel of movement.


**On a phone the panel is a bottom sheet.** Below 576px — Bootstrap's own `sm` edge, so the panel
changes shape where the rest of the page already does — the floating window does not survive the
trip: at 390px it becomes a 342px box parked mid-page over the site header, two thirds of it empty,
with a full-width button beside it covering the first question. The shape is wrong, not the numbers.
So the window spans the width and rises from the bottom edge at 70% of the height, the button
is round, 48 px, with its name as the accessible name, and the Move and width controls are hidden — neither has anything to mean
on a sheet that already spans the screen, and a 10px drag strip down the edge of a phone screen
would be a trap for a thumb aiming at the message beside it. Expand still goes to full screen.

That the sheet takes 70% and not all of it is the point rather than a compromise: the advisor
changes the configuration **behind** it, and a visitor who cannot see anything change has no reason
to believe it did.

Two traps live in that media query:

- **`vh` before `dvh`, in that order.** The `vh` line is the fallback a browser without `dvh`
  keeps; browsers that have it take the second.

  **`dvh` is NOT the answer to the keyboard, though, and believing it was cost a round trip.** It
  tracks the browser's own chrome — the address bar growing and shrinking — and stops there.
  Reported from a real iPhone: with the keyboard up the box is too tall and shows only partly, the
  first message cut off and the header not visible at all.

  **Measured** on iOS 26.5 Safari, iPhone 17, 402×874pt, in the Simulator — these are the numbers,
  not a reconstruction:

  | | no keyboard | keyboard up | |
  |---|---|---|---|
  | `100vh` / `100lvh` | 754 / 754 | 754 / 754 | never right — ignores the browser chrome |
  | `100dvh` / `100svh` | 714 / 714 | 714 / 714 | right until the keyboard, then **stale** |
  | `innerHeight` | 714 | 409 | iOS 26 **does** shrink the layout viewport |
  | `visualViewport.height` | 714 | **377** | the only number that stays honest |
  | `env(safe-area-inset-bottom)` | 0 | 0 | says nothing about the floating bar |

  Two different mechanisms across iOS versions, and one pair of properties covers both:

  - **Older iOS** — the layout viewport does not move; the keyboard shrinks only the *visual*
    viewport and Safari pans it up to reveal the input, carrying a `bottom: 0` sheet's header off
    the top of the screen. There the **bottom inset** is what puts it back.
  - **iOS 26** — the layout viewport shrinks instead (714 → 409), so `bottom: 0` is already at the
    keyboard's top edge and the inset computes negative, `409 - (377 + 305)`, and floors to 0.
    There **`max-height` does the work**, because `dvh` is stale at 714 while only 377 is visible.
    `height: 70dvh` would ask for 500px of a 377px screen — which is precisely the "too tall" half
    of the report, and no viewport unit expresses it.

  Verified with the fix in place on iOS 26: the sheet lands at top 32, height 377 — header first on
  screen, input above the keyboard, nothing cut off.

  The fix is two-part, and the first part alone closes the report:

  1. **The sheet does not autofocus its input.** `setOpen()` focuses the input on a desktop, where
     opening a window with a text field in it is a deliberate act whose next step is typing. On a
     phone that reasoning inverts: the tap means "let me see this", and focusing summons the
     keyboard — so the panel's *first frame* is the broken one, before the visitor has read a word.
     Gated on `chatadvisor.isSheet()`, which reads the same 575.98px breakpoint the stylesheet uses.
  2. **`chatadvisor.trackViewport()` publishes what `window.visualViewport` knows** as
     `--cbadv-vv-bottom` (how far the visible area's bottom sits above the layout viewport's) and
     `--cbadv-vv-height` (how tall the visible area is). The phone block consumes them as `bottom`
     and `max-height`: the first pins the sheet to the top of the keyboard, the second stops it
     being taller than the room that is left — which is the "the chatbox ends up too tall" half of
     the same report. Both fall back to the previous geometry where the API is absent, so that path
     is the fallback rather than a degradation.

  Two traps inside part 2. **Listen to `scroll` as well as `resize`** — Safari's pan fires `scroll`
  without a `resize`, and the pan is the half that pushes the header off screen. And **floor the
  bottom inset at 0**: rubber-band scrolling drives it negative, and a negative `bottom` lifts the
  sheet off the screen entirely, which is worse than the bug being fixed.
- **The bottom-right corner belongs to the host page.** Joomla's Cassiopeia parks a `back to top`
  link there at `position: fixed; z-index: 10000; opacity: 0` — invisible, and still first in the
  hit test. Nothing is drawn over the panel, so it looks perfect; `document.elementFromPoint` at
  the centre of the sheet's send button returned the link, and a visitor pressing send got scrolled
  to the top of the page. The panel's `z-index` is therefore **10050**, clearing the 9999/10000
  band host themes conventionally use for sticky headers and back-to-top widgets, and deliberately
  NOT entering the 2147483647 band consent banners use — those have to stay on top of everything.
  So that the host's own control stays reachable, it is moved above the advisor's button where the two
  share the corner (`--cbadv-button-top`).
- **A dialog of the page outranks the button.** At 10050 the button lay over every Bootstrap dialog's
  bottom-right corner, on a phone partly over its main button (the save-cart dialog). While a dialog is
  open (`body.modal-open`) the button is not shown (`body.modal-open .chatadvisor-panel .chatadvisor-toggle`
  in `chatadvisor.css`, like the back-to-top link in `general.css`) and comes back when it closes; an open
  chat window stays as it is. Pinned by CORNER-09.

The E2E cover is in `tests/specs/frontend/chat-advisor.spec.ts` and
`chat-advisor-corner-focus-links.spec.ts`; both are token-free. Its phone test asserts that every control in the sheet **owns its own centre point**,
which is host-agnostic and is what would have caught the `back to top` collision.

## 3. The knowledge model — catalog, prose, live state

The system prompt is built per turn from three blocks (`buildSystemBlocks()`):

1. **Ground rules** — persona, the behavioral contract (see §6), house rules appended last so
   they win.
2. **The catalog digest** (`buildCatalogDigest()`) — pages, questions, answers, prices,
   descriptions, **plus the product's prose**: `getProductKnowledge()` folds in the product's
   description, long description and all **detail panes** (tags stripped). This block contains
   deliberately NO live state, which makes it safe to mark with `cache_control` — Anthropic's
   prompt caching pays for it once per conversation instead of once per message.
   **The catalog digest also says how the calculated prices come about** (`buildPricingDigest()`,
   the digest's `pricing` key): every question and answer whose price is not a fixed amount but a
   calculation — `drivers`, each naming its calculation in `pricedBy` (and `recurringPricedBy`) —
   and the `calculations` themselves, read through the same `ConfigboxMcpCalculationsHelper::read()`
   the MCP admin tools give an authoring assistant: a formula in the authoring vocabulary
   (`{"question": 42, "field": "selected"}`, operators, numbers, functions, `{"calculation": n}`
   references followed transitively), a matrix with its axes, lookup mode and cells (summarised to
   breakpoints and value range above 150 cells), code as it is (cut at 1,500 characters). A
   `howToRead` text explains the vocabulary and the consequence the model is meant to draw: a
   formula that multiplies a length, area or quantity means a smaller value costs less; a matrix
   price only moves at a breakpoint. The block exists because a visitor asked how to bring the
   price down when a shorter run would do it, and the assistant did not know the price depended on
   the length at all — the digest had answer prices and nothing about calculated ones. It is
   constant per product and price visibility, so it rides in the cached block; and it is gated on
   the same two switches as the per-question prices it explains (the group's `enable_see_pricing`,
   the product's `show_questionprices`; recurring calculations only where recurring prices show), so
   a hide-prices visitor's digest has no `pricing` key at all. `getCatalogDigest()` exposes the
   digest as an array for tests (`testautomation::getAdvisorDigest`).
3. **The live state block** — what is selected right now, what applies, what cannot currently be
   picked, what is still open. Small, never cached, re-read every message.

Two hard-won details:

- **The live state also rides WITH the visitor's message**, not only in the system block.
  Measured: with the facts only in a system block above a long transcript, the model kept
  answering from what it had said earlier while the visitor had clicked something else. Recency
  wins.
- **Selections equal to the product's declared defaults are marked** `[matches the preset
  default]` in every snapshot. The selection store keeps no provenance — a default the engine
  applied on first render is stored exactly like a click — so equality with the declared default
  is the honest claim, and the prompt forbids crediting such selections to the visitor.
- **A preset default that a rule has ruled out is named in the LIVE block**, because the split
  puts the two halves of that fact in different places: the catalog digest says `isDefault: true`
  (it is what the shop owner preset, and it cannot vary with a selection without defeating the
  cache), while the live block says the answer cannot be picked. Reported from a live store: the
  advisor told a visitor 19 mm was the default bridge spacing when their configuration offered
  only 17 mm — both facts were in the prompt, one per block, and the model combined them wrongly.
  `buildLiveStateBlock()` now does that join itself and emits one sentence: *"The catalog flags
  these as the preset default, but they are NOT available in this configuration…"*. Only for
  questions that currently apply — when the whole question is off, the "Questions that do NOT
  apply right now" line above it is the stronger statement already.
- **Everything a rule rules out carries its reason, and says it is NOT selected.** Every question
  that does not apply and every answer that cannot be picked is named with what the rule needs and
  what is there now — *"Dimmable LED light in the arms [#…] of Light - needs Drive is Motor with
  remote control (now: Crank handle)"* — read from the same `explainQuestion` blockers the runtime
  API gives (one call per affected question and turn). Reported 2026-12-14 from the showcase awning:
  with the crank chosen the advisor told the visitor the LED light was selected and the motor
  chosen. The catalog block calls both the preset default, the product text says the light "comes
  with the motor", and the live block had only the bare "cannot be selected" — so the model had the
  word "default" twice and no reason once.
- **A rule with an OR is told with its OR.** A rule of several conditions is written out whole, with
  `AND`, `OR` and brackets, each condition with what is there now or "(met)" — *"IP66 … - needs
  Material is Stainless steel 1.4301, brushed (now: Powder-coated steel, RAL 7035) OR Material is
  Stainless steel 1.4404 (now: …) OR Door is Solid door, double-lip gasket and 4-point lock (now: …)"*
  (`describeRule()`, from `explainQuestion`'s rules; a condition that cannot be put in words, such as a
  calculation, falls back to the failing conditions). The ground rules add that one part of an OR is
  enough and that no paid answer is added to meet a rule that is already met, and ask for plain replies
  (no emoji, check marks or "Done!"). Reported 2026-12-18 while filming the control cabinet: asked for
  stainless steel 1.4404 and IP66, the advisor also chose the double-lip door "for IP66 sealing" (+ € 420)
  — the list of failing conditions, separated by semicolons, read as a recipe. Pinned by ADV-STATE-05.
- **The state is the stored one, so the panel waits for the visitor's last click.** The server reads
  the configuration when the turn starts; `chatadvisor.send()` on the configurator goes through
  `configurator.queueRequest()`, which sends a typed value still waiting for its typing delay and
  holds the message until the selection queue is empty. Before, a message sent right after a click
  overtook it and was answered about the configuration as it was before the click (the preset: motor
  and LED light). This is the likeliest reading of the awning report; the journal of that
  conversation was not available to confirm it, so the reason above is fixed as well.

The prose enrichment is advisor-local on purpose: the public runtime API's `projectProduct()`
stays untouched (id/title/sku/price), so its schema does not change because the advisor wants to
read panes.

## 4. The tool surface

**Custom question types describe their selection format themselves.** A custom type whose
selection is structured (the JSON multi-value types) is a black box to the model — the type
name alone says nothing about the value shape, and a model that has to guess guesses wrong
(observed in the journal: `"2000x1000"`, `{"width": ...}` against a `{"w","h","q"}` type,
four failed attempts, then a bug-report wishlist item). The seam is
`ConfigboxQuestion::getSelectionFormatHint()` (base: null): a custom type class overrides it
with one or two sentences stating the exact format, bounds and an example.
`ConfigboxConfiguratorApiHelper::projectQuestion()` emits it as `selectionFormat`, the
catalog digest carries it, and the `set_selection` tool description tells the model to follow
it exactly. With the hint in place the same requests succeed on the first attempt. The
machine-readable companion is `ConfigboxQuestion::getSelectionSchema()` (base: null): a
JSON Schema of the stored value with a description on every property (live bounds
included), emitted as `selectionSchema` beside `selectionFormat` — for the model, and for
any tooling that wants to validate a selection before writing it.


Defined in `getToolDefinitions($surface, $cartPositionId)`, executed by `executeTool()`.

| Tool | What it does | Notes |
|---|---|---|
| `get_configuration` | Full live state + total | |
| `set_selection` | Select / enter / clear one question's value | Write-then-verify: after an accepted write it re-reads the store and returns a `verified` block — `valueNow`, `stuck`, open questions, total, and `nowAvailable` (what the cascade just unlocked, with the allowed options). The assistant may only claim what `verified` says. |
| `preview_selection` | What-if without committing — one change, or **several together** (`changes: [{question_id, selection}]`) | The prompt routes every hypothetical here; `set_selection` is only for actual instructions. **Not** behind the drive permission (it was, by accident, until 2026-09-07 — a shop that switched page-driving off lost every what-if): it commits nothing, and it is how the model turns the `pricing` block into a quotable figure. Runs `ConfigboxConfiguratorApiHelper::previewSelections()`: every change sits in ONE simulated overlay, so rules, calculations and a price table's rounding see the combination and `price.after` is the store's own figure (until 2026-12-14 it took one question, and "the motor and 5 m width" was answered by adding two previews up — €2,650 or €3,070 for the €2,870 the configurator shows). Besides the question-level effects it lists `answersBecomeSelectable` / `answersBecomeUnavailable` (selectable is not selected — a default a rule took away does not come back), and a change a rule rules out in the combination is `wouldBeAccepted: false` with `ANSWER_NOT_AVAILABLE`. Refuses what the `previewSelection` task refuses, in the same problem shape. |
| `explain_question` | Why something is unavailable and what would unlock it | |
| `show_page` | Switch the visitor's page | Queued as a uiCommand; **requires a `reason`** (journaled). Gated by the drive permission. |
| `scroll_to_question` | Bring one question into view (switching page first if needed) | Queued; **requires a `reason`**. Gated by the drive permission. |
| `add_to_cart` | Finish the configuration | Configurator surface only, gated by the add-to-cart permission; **requires a `reason`**. On a platform whose **host owns the cart** (`KenedoPlatform::hostOwnsCart()`, Magento) it does not finish the position into ConfigBox's cart — that cart page is nobody's cart there — but validates (`getMissingSelectionsProduct`; open questions come back as the error) and queues the `submitHostCart` UI command with the platform's `getHostCartSubmitFields()` (Magento: `in_cart=1`, so the store shows its cart afterwards instead of returning to the product page, which is its default): the panel adds those as hidden inputs and submits the host's add-to-cart form (`form[data-cb-host-cart-form]`, else `#product_addtocart_form`) with `requestSubmit()`, so the host's own hooks run as for a click, the host adds its line and shows its cart, and the transcript travels along. |
| `list_cart_lines` | Every line in the cart, with its `cartPositionId` | **Cart surface only**, and NOT behind the edit permission — reading the basket is not changing it. It is also where the model learns the ids: a line it has not been told about cannot be acted on. |
| `ask_which_cart_line` | One tappable button per line, to ask which one is meant | **Cart surface only.** Labels are built from the cart's own lines, never from anything the model wrote, so it cannot offer a line the cart does not have. Colliding labels are qualified by price, and by the cart's **row number** when the prices match too — never by `cartPositionId`, which is a database key a shopper cannot read (and which the assistant started reciting when the labels contained it). It must NAME the lines it is choosing between, at least two of them (`minItems`, and refused server-side): naming none used to mean "offer everything", which made asking free — no thought, no commitment — and a model that cannot name a second line has, by its own reckoning, found one. |
| `set_cart_quantity` | How many of this line the visitor wants | **Cart surface only** (see the gates below). The number replaces the quantity, never adds to it — the description says so, because "make it three" and "three more" are one word apart. |
| `remove_cart_line` | Take the line out of the cart | **Cart surface only**, and **two-turn**: called without `confirmed` it changes nothing and hands back the sentence to put to the visitor; only a `confirmed` in a LATER turn removes anything (same guard as a confirm-selection, see below). In a cart of several lines the answer also carries the **line's own label**, worded exactly as the chooser's buttons would word it, and says to use it — a confirmation reading "this line" over a row of lookalikes asks the visitor to agree to something they cannot see. No undo — the selections go with the line. Withheld when the journal is off, since that is where the guard reads the previous turn from. |
| `copy_cart_line` | Duplicate the line so the visitor can vary it | **Cart surface only**, needs the drive permission too: the copy comes back **unfinished and out of the cart**, so the visitor is handed to the configurator with it. The original is untouched; a second *identical* one is a quantity change, which the description says in as many words. |
| `edit_configuration` | Reopen the cart line item in the configurator | **Cart surface only**, needs the drive permission too; **requires a `reason`**. Goes through the `cart::editPosition` task — so ownership and the order's status are checked while the assistant can still say so — and navigates to the `configuratorUrl` it answers with, optionally landing on a named question's page with a scroll handed off through the stored conversation. |
| `suggest_replies` | 2–3 one-tap answers rendered as buttons | Labels are sent verbatim as the visitor's next message, so transcript, model context and journal all read as if typed. Last call wins. |
| `add_wishlist_item` | File one categorized gap — see §7 | Telemetry, invisible to the visitor. |
| `find_dealers` | The store's sales partners nearest to a place (country, postal code or city) | **Every surface**, while the store runs its dealer locator (`ConfigboxPartnerLocator::isEnabled()`). Answers address, phone, website, straight-line distance, whether each partner sits or sells in that country, `canContact`, and `pageUrl` — the locator page with that partner open. Country by ISO code or by name in any of the store's languages. Rate-limited like the locator page's own search (`locator_search`). See *Local sales partners* below. |
| `get_dealer` | One partner's contact details | Same gate. Adds the countries it sells in, a route planner link and the logo. Never an e-mail address. |
| `contact_dealer` | Send a partner a message in the visitor's name | Same gate, plus the store's *contact form* setting; **two-turn**, like `remove_cart_line`, and withheld without the journal. Sent through `ConfigboxPartnerLocator::sendMessage()` — the contact form's own path, to the partner's active employees — and rate-limited by `locator_contact`. |

**The confirmation guard:** a question set to *behavior_on_changes = confirm* must be confirmed by
the CUSTOMER. The `confirmed` flag in `set_selection`'s input is only forwarded when that exact
question + selection was presented for confirmation in an EARLIER turn of the same conversation —
the only way the visitor can actually have been asked. An over-eager same-turn confirmation is
dropped and journaled as a `dropped_confirmation` event. `remove_cart_line` uses the action-level
twin of the same lookup (`hasPendingActionConfirmation()`), for the same reason: it cannot be
taken back. Both read the previous turn out of `#__cbx_chat_events` (old name `#__configbox_chat_events`), so both depend on the
journal being on — which is why the removal tool is withheld when it is off rather than left to
refuse forever.

**Surface differences:** on the cart, the tools that would change the configuration's SELECTIONS
(`set_selection`, `show_page`, `scroll_to_question`) and `add_to_cart` are withheld entirely — a
tool the model can see is a tool it will eventually offer. What the cart gets instead is the
basket: quantity, remove, copy and reopening the line.

**Which line they act on.** Every cart tool takes an optional `cart_position_id`. In a cart holding
ONE line, leaving it out means that line; in a cart of several it means the chooser, not the bound
line (below). A named line has to be in the SAME cart — a tighter rule than ownership (the tasks
already refuse somebody else's position), so the assistant cannot reach into an old cart of the same
customer that the visitor is not looking at.

**Ambiguity is refused by the server, not discouraged in the prompt.** In a cart with more than one
line, a mutating tool that does not name a line **changes nothing**: it answers `needsLineChoice`
with the choices and puts the buttons on screen. This is a mechanism because wording was measured
and found insufficient — on a two-line cart, "take the fixture product out of my basket" went
straight to `remove_cart_line` on the bound line about half the time even with both lines listed in
the message and the rule stated beside them. Same finding the confirmation guard rests on: wording
moves the odds, a mechanism settles them, and here a guess deletes a line the visitor never pointed
at. A model that genuinely knows says so explicitly and is not slowed down at all — which is why the
lines, with their ids, ride with every cart-surface message.

**The prompt also has to say the mechanism exists.** The first version described only the danger —
"do not guess", three times over — beside a sentence claiming an omitted id "means this one", which
the guard had already made false. So the note now states the guard as the reassurance it is (an
omitted id cannot hit the wrong line, so **call the tool**) and keeps exactly one warning, the one
the guard does not cover: an id the model supplies is acted on as given, so it must name a line
only when the visitor's own words single one out.

**That did not fix the over-asking. It was accepted on 2026-08-11 and that decision was REVERSED on
2026-08-17**, when the matching layer it had ruled out was built and measured. The original
reasoning and its measurement are kept below, because they are still the best account of what the
model is doing; the reversal and its numbers follow at the end of the section.

The reported symptom — *"make the espresso machine three"*, on a cart holding exactly one espresso
machine, answered with a question and no tool call — occurred in roughly two runs in three. It is
measured by `chat-advisor-cart.spec.ts`, which keeps the case behind `CB_CHAT_TUNING=1` precisely
so it documents the behaviour instead of reddening the suite.

What the measuring turned up is worth keeping, because it contradicts the obvious reading:

- **The note is not the problem.** It was dumped and read back: both lines listed with their product
  names, the bound one marked, the decision rule stated twice. The model has everything it needs.
- **It is not confused about the line.** The journal has it naming the right one every time — "I can
  see you've got an Espresso Machine Product in your cart (line #4530)" — and then hesitating over
  what *three* means: "change that one to a quantity of three, or did you mean to add three of…?".
  Sometimes it re-asks which line on top. At least two behaviours, and only one is about the chooser.
- **Wording was measured three ways and moved none of it**: correcting the contradiction, adding the
  "reading what they told you is not guessing" rule, and reframing the note's OPENER, which used to
  cast the model as an explainer ("you explain it, answer questions about it") and then forbid prose
  several hundred words later. Each landed inside the noise of three runs.

Which puts this on the wrong side of the maxim above. There is no mechanism to reach for here: the
failing turns call **no tool at all**, so the server never sees them and has nothing to refuse. Every
guarantee that matters — nothing removed without an informed yes, no line acted on that the visitor
did not point at — is settled by the server and holds regardless of how this turn goes.

**Accepted, 2026-08-11.** What the assistant actually does in the failing runs is ask *"change that
one to a quantity of three, or did you mean to add three more?"* — which is a fair question about a
genuinely ambiguous instruction, asked of the right line. It costs the visitor one turn and cannot
cost them anything else. Against that: wording has been measured three ways and moves it none, and
the only mechanism that could settle it would have to resolve the visitor's words server-side —
a matching layer between what someone typed and the cart's own lines, with its own wrong-line
failure mode, built to save one clarifying question. That trade is not worth taking.

**Reversed, 2026-08-17.** Two of the premises above did not survive being measured again.

The first is "there is no mechanism to reach for here". True of *refusing* — the failing turns call
no tool, so the server never sees them — but the server does not have to refuse. It can **assert**.
Whether a message quotes one line's product title and no other's is text matching, not judgement,
and the file already had the pattern: `getOfferedCartChoices()` resolves a tapped chooser label to
its id and states that id in the note as a fact. `getLineNamedInMessage()` now does the same for a
product name.

The second is "built to save one clarifying question". The A/B says otherwise — one site, one model
(claude-haiku-4-5), six runs an arm, nothing else changed:

| | acted on the right line |
|---|---|
| note without the resolved line | **0 / 6** |
| note with it | **5 / 6** (6 / 7 with the validation run) |

The baseline's six turns each produced a turn row, a reply and **zero events** — the model declining
to act, not a swallowed click. And the failure this section calls "not accepted" was in there:
alongside the fair *"do you want ... three"* question, two runs answered *"I need to clarify which
item you mean. Your basket has two different products"*. So the accepted reading — that it always
knows the line and only hesitates over the quantity — was not what six clean runs showed.

With the mechanism, every acting run called `set_cart_quantity` with an explicit `cart_position_id`,
and **no run re-asked which line**. The one failure named the right line and asked only about the
quantity, which is precisely the behaviour that was accepted.

**The wrong-line failure mode it was rejected for is bounded by strictness.** The match is the
longest run of consecutive title words quoted as a phrase in the message, the winner must beat every
other line outright, a one-word run only counts when it is the whole title, and any tie resolves to
"say nothing" — two of the same product, one title inside another, two titles sharing the quoted
phrase. When it says nothing the note is exactly what it was before. It also states only WHICH line,
never that the model should act, because the same paragraph is reached on a read-only cart.

The spec stays gated behind `CB_CHAT_TUNING=1` — it is a live measurement of a stochastic thing, not
a guarantee — but it is no longer expected to be red. **Reopen it if the shape changes**: a turn that
re-asks WHICH LINE when the visitor named the product is the bug this closed, and one that asks what
"three" means is the question that was accepted.

**The three gates on the cart operations**, all answered when the toolset is built and none of
them at call time:

1. **`ai_may_edit_cart`** — the store's own permission (migration 3.8.11, defaults on). Its own
   setting rather than a reading of `ai_may_add_to_cart`: agreeing that the assistant may complete
   a purchase is not agreeing that it may empty the basket.
2. **`editOrder`** — the order's status, via `ConfigboxPermissionHelper::isPermittedAction()`. A
   cart that has been checked out, ordered or paid is not a basket, and the tasks behind these
   tools refuse it with `409 CART_NOT_EDITABLE`. Asked here so the assistant never offers what the
   store will refuse.
3. **`ai_may_drive_page`**, for `copy_cart_line` and `edit_configuration` only — both hand the
   visitor to the configurator, and a copy nobody is taken to configure is an unfinished line the
   visitor never asked for and cannot see.

The cart-surface note that rides with the visitor's message is built from the same two settings
and the same editable check as the toolset, so the assistant is never handed a tool the prose
forbids (or told it can do something the toolset withheld).

**The model can name a line of THIS cart, and nothing else.** It never supplies a bare position id
that is taken on trust: an id it names is checked against the cart's own lines first, and the tools
go through the cart controller's runtime tasks, which refuse a position belonging to somebody else.
So "remove the other one" works, and reaching outside the basket in front of the visitor does not. The tools go through the cart controller's runtime tasks
rather than the position model, which is where ownership and the status check live.

### The site's own tools

The table above is what ConfigBox ships. A site adds its own through
`onConfigboxGetCustomTools` (`ConfigboxCustomToolsHelper`), and they are merged into each surface's
set by `appendCustomTools()` and dispatched below the `switch` in `executeTool()` — so a store's own
action (put this on a quote, reserve these dates) is reached exactly like a built-in one, and the
same declaration also reaches a customer's own agent over the storefront MCP.

Three things are worth knowing from this side:

- the callback runs **as the acting customer**, established and restored around the call, so site
  code reads the same on both surfaces;
- a result may carry `openUrl` — turned into the panel's `openUrl` uiCommand, behind the SAME
  page-driving permission as `show_page` — plus `refreshConfiguration` (re-render, as after a
  selection) and `configurationGone` (the bound cart position has been consumed, so the transcript
  stops being grounded in it);
- every call is journaled like a built-in action, under the tool's own name as the event type —
  which is why a custom tool name is capped at 32 characters.

The contract, the gates and a worked example:
[custom assistant tools](../customization/com_configbox_custom_tools.md).

### Local sales partners

A visitor who would rather buy from somebody near them — see the product in person, have it fitted,
talk to a local partner — is part of the advisor's job, not a request "unrelated to the product".
While the store runs its dealer locator, every surface gets `find_dealers`, `get_dealer` and (with
the contact form on) `contact_dealer` from `getDealerToolDefinitions()`, merged in through
`getSharedToolDefinitions()`, and the rules get one line (`getDealerRule()`) placed **before**
"decline anything unrelated" — without it a model told to decline the unrelated sent dealer
questions away.

The tools are `ConfigboxDealerTools`, the same code the storefront MCP server's
`cbx_shop_find_dealers` / `cbx_shop_get_dealer` / `cbx_shop_contact_dealer` run, so the advisor and
a customer's own agent see exactly what the locator page shows: listed partners only, their public
details, never an employee's address. A message goes through the store, to the partner's
non-suspended employees (or the company address), like the page's contact form.

**`contact_dealer` asks first, through the tool.** Called without `confirmed` it sends nothing,
records a `needs-confirmation` action and hands the model the question to put (the message, and
the name and address it goes out with). The `confirmed` call in a LATER turn is honoured only when
the previous turn asked about the same partner, the same address, name and message — the action's
`selection` is a fingerprint of the four, so a yes to one text never sends another. A confirmation
nobody asked for is dropped and journaled as `dropped_confirmation`, exactly as for a removal.

## 5. Driving the page

Server side, `show_page` / `scroll_to_question` queue `uiCommands`; the turn's response carries
them together with `stateChanged`. When the assistant changed a selection but asked for no
navigation itself, the server adds a scroll to the last changed question — a selection the
visitor cannot SEE is a selection they do not believe.

Client side, `chatadvisor.applyPageEffects()` unifies everything into **at most one re-render**:

- A page the assistant asked to show wins over staying put; a scroll to a question on another
  page implies that page.
- The refresh is the configurator's own `switchPage(pageId, callback)`. Its built-in
  scroll-to-view is suppressed for the advisor's refresh via the `configurator.noScroll` flag —
  **set before the call and deleted in the callback** (the flag is global configurator state;
  left set, every later visitor-initiated page switch silently loses its scroll).
- `switchPage` invokes the callback only once the view carries `view-init-done` — its init calls
  have run, but layout may still settle (images, panes), so the scroll re-checks its target twice
  during the highlight pulse and corrects without animation if it drifted.

The scroll itself (`chatadvisor.scrollToQuestion()`) follows the configurator's own viewport
convention — the question's top lands below whatever pinned chrome covers the top of the viewport,
with padding — with these rules, all learned in production:

- **A question that is in full view already does not move the page.** It is only highlighted. "Full
  view" means wholly between the pinned chrome at the top and at the bottom; a question that is cut
  off at either end is scrolled.
- **The obstruction is MEASURED per call** (`configurator.getTopObstructionHeight()`), and it is
  not "the header". Templates ship sticky headers without ever setting the
  `window.stickyHeaderHeight` global (an offset of 0 scrolled targets squarely behind a 220px
  header), and they STACK pinned bars: a live store pins a 60px site header at the top with a
  ~300px floating product visualization pinned under it. Measuring only what touches the
  viewport's top edge saw the 60px and missed the 300px, so "let me show you that question"
  pointed at a question nobody could see. So the helper grows a covered band downwards through
  the pinned bars, walking them top-first: a bar joins the band when it starts inside what is
  covered so far, and extends it to its own bottom edge.
- **`window.stickyHeaderHeight` is a declared FLOOR, not the answer.** What a template declares is
  the static header it knows about at page load; the block that covers the question often appears
  only on scroll. The measurement starts from the declared value and may exceed it.
- **A `position: sticky` element only counts while pinned at the very top.** Further down the page
  it is a heading travelling with the content, not chrome over it — absorbing it would grow the
  band over half the page. `position: fixed` bars count wherever they sit.
- **Only bars spanning ≥ 50% of the viewport width count**, and the band is capped at 60% of the
  viewport height: nothing can be scrolled clear of chrome that owns the screen, and landing just
  below a clamped band still shows more of the question than honouring the full measurement.
- **`configurator.getBottomObstructionHeight()`** is the mirror for the pinned totals/next bar most
  configurator templates put at the bottom. It is what "the question is already fully visible, do
  not scroll" has to measure against — a question under the bottom bar is as hidden as one behind
  the header.
- **Scroll targets are clamped at 0**: for elements near the page top the header offset makes the
  computed target negative, and a smooth scroll to a negative position rubber-bands on macOS —
  the page briefly shows blank space above the document.
- **The drift correction scrolls with `behavior: 'instant'`, never `'auto'`.** `'auto'` means
  "whatever CSS `scroll-behavior` says", and templates set `html { scroll-behavior: smooth }` —
  which made the correction animate from wherever the first scroll had reached, and a correction
  that animates can itself be overtaken by the next layout shift.

A template whose floating block is presented some other way entirely (an accordion, tabs) should
claim the reveal through the `cbQuestionRevealRequest` contract above instead — the measurement is
the DEFAULT path, for pages that just scroll.

**The cart-to-configurator handoff:** `edit_configuration` responds with `openedForEditing` +
`redirectUrl` (+ `scrollQuestionId`). The panel stashes the pending scroll in the stored
conversation (sessionStorage — nothing else survives the navigation), navigates, and the
configurator-side panel init consumes it once, pointing at the question. `copy_cart_line` takes the
same road, with the COPY's configurator URL.

**Coming back open is one rule, not a list of arrivals.** A panel the visitor left open reopens on
load, whatever moved the page — added to the cart, a line reopened, a copy, or their own click
through. It used to be spelled out per arrival, and the arrivals nobody spelled out stayed shut:
`copy_cart_line` and an `edit_configuration` naming no question both land in the configurator with
no pending scroll, so the visitor got a new page, no explanation, and a conversation to go looking
for. `wasOpen` is written by `setOpen()` as well as `storeConversation()` — without that it only
ever recorded the state at the last message, and a panel the visitor had deliberately CLOSED would
be forced open again on the next page.

**A changed cart is a page reload, not a re-render.** `set_cart_quantity` and `remove_cart_line`
set `cartChanged`, which the panel answers with `window.location.reload()` — `applyPageEffects()`
is not an option there, because its refresh is the configurator's `switchPage()` and there is no
configurator on the cart page to re-render. It is also what the cart's own Remove button does, and
the transcript survives it (restored from session storage, panel reopened).

The one exception is a removal: it also sets `positionRemoved`, and the panel **drops the stored
conversation** before reloading. Every turn is grounded in a cart position id, and the transcript
carries the one that has just been deleted — kept, it would give the visitor a panel whose next
message can only answer "cart position does not exist". The conversation ends with the line it was
about.

**Reply rendering:** assistant bubbles render a deliberately small markdown subset — bold,
italic, inline code, bullet/numbered lists, paragraphs — escape-first, so model output can never
inject HTML; anything unrecognized stays visible as typed. Visitor bubbles stay verbatim plain
text. The admin journal renders model text through `renderModelText()` (same idea, PHP side),
the assistant's reasoning lines included. A link the model writes with doubled parentheses,
`[label]((url))`, is taken as `[label](url)` by the panel's renderer, and the server rewrites it in
the stored reply (`normalizeLinks()`), so the journal and the transcript show the plain form too;
the prompt asks for one pair of parentheses.

## 6. The behavioral contract (prompt guardrails)

The ground rules encode the failure modes the journal actually caught:

- **Say "let me show you" only with the call.** With page driving on, a reply that tells the
  visitor it is showing or taking them somewhere must call `show_page` / `scroll_to_question` in
  the same turn; with it off, the prompt says the assistant cannot move the page and should say
  where to find the thing instead (seen while filming: a promise to show with nothing moving).
- **Never claim an unverified change.** Report `verified.valueNow`, never the requested value; a
  selection that did not stick is a failed selection whatever the engine said.
- **Answer every part of a compound message** ("add it to the cart, but double-check X") —
  silently dropping either half is a serious failure; accuracy challenges are addressed head-on
  and filed on the wishlist when the data cannot settle them.
- **Questions are answered from live state; hypotheticals go to `preview_selection`;** only an
  actual instruction changes anything.
- **Live state outranks conversation history** — the visitor clicks between messages.
- **Preset defaults are not the visitor's choices** (see §3).
- **Price levers come from the `pricing` block, figures from `preview_selection`.** The block says
  HOW a calculated price moves (a per-foot formula, a matrix stepping at breakpoints, a cheaper
  answer); the what-if says BY HOW MUCH. The model may not present a lever the block does not
  support, and may not guess a figure — "a shorter run would be cheaper" is reasoned, "it would be
  €412" is previewed. A what-if over several changes is ONE preview with all of them, and the figure
  quoted is its `price.after` — figures of separate previews are never added up.
- **Pricing language follows the visitor's customer group.** B2C visitors are told prices are
  final and VAT is never brought up unless asked; B2B visitors get the mixed reality described
  precisely — the `formatted` strings are display values, and no figure is called net or gross
  unless the data's own fields say so for THAT figure.
- **The wishlist hard rule:** saying "I can't" or "I don't have that information" without having
  filed a wishlist item in the same turn is forbidden.
- **Everything the model writes is shown, in order, and it is told so.** The reply is everything
  spoken across the tool rounds (`assembleSpokenReply()`), joined; a sentence before a tool call is
  read by the visitor too. The prompt used to say the opposite ("the visitor never sees it — it goes
  to the diagnostic log"), and `suggest_replies`' result used to say "any text you wrote before this
  call is NOT shown" — both true in the days when only the last round's text was the reply, and both
  the cause, once it was not, of the model writing its answer a second time, paraphrased, under the
  first. Now the prompt says the truth, the tool result says "if the question is already in what you
  wrote, end the turn", and **a round that called nothing but `suggest_replies` is the last round**
  when its text asks a question (≥ 40 characters, contains `?`): the buttons attach to that text, the
  tool result holds nothing to react to, and the loop ends without another API call (journaled as
  `endedAfterQuickReplies`). A buttons-only round whose text has not asked anything yet goes around
  once more.

### What holds without the prompt — accuracy in the code (2026-12-18)

Filming on the demo cabinet showed prompt sentences do not hold on their own: asked to set the cabinet
up for a food plant, the model added the double-lip door (+ € 420) in 3 of 3 takes, once "required for
IP66 with stainless steel"; replies opened with "Perfect!" / "Erledigt!" and ticked items with ✓; a German
take gave 1.4301 the 6 weeks of 1.4404 and called 115 V impossible with the cooling unit. The context was
right every time (checked: the German briefing carries "Strahlwasser", "in 4 Wochen wie Stahl", 400 V's
"Nur beim Kühlgerät" and no rule on 115 V). So the code holds the line:

- **A paid extra a met rule does not need is not selected** (`getUnneededForMetRules()`). `set_selection` of
  a paid answer (price or calculation) that stands as `<question> is <answer>` in another answer's or
  question's rule, while that rule holds without it, answers `{ok: false, selected: false, notNeeded:
  [{rule, needs, metBy}], note}` and selects nothing. The model may repeat the call with
  `wanted_for_itself: true` only when the visitor named the answer or its own description names their use.
  Journaled as outcome `not-needed`, not counted as a refusal.
- **The same whatever the order.** A turn plans its selections in one round; the door may come before the
  stainless steel. After each accepted selection, this turn's earlier paid extras (chosen without the flag)
  are checked again (`undoUnneededExtras()`); one a met rule no longer needs goes back to its previous answer,
  and the result carries `undone` and `undoneNote`. When only this turn's own extras meet a rule, the one
  asked later in the catalog goes (page order, then question order) - so door-then-stainless and
  stainless-then-door both end with the stainless steel. A rule mixing AND and OR without brackets is read
  both ways; only when both readings agree is an answer called not needed.
- **A plan the tools overruled is not said.** The text a round writes before its calls announces what it
  is about to select ("I'll also need the door with the double-lip gasket" - live, 2026-12-18). When that
  round's results held a selection back or put one back, its text is left out of the reply (kept in the
  journal as reasoning, `planDropped` on the round); the visitor reads only the account after the results.
- **The size the visitor named holds a choice that is not the nearest** (`checkStatedSize()`). The turn keeps
  what the visitor wrote in the conversation (`visitorTexts`, the finder's messages included). When every
  answer of the question is a length ("1,000 mm") and the visitor named a size within its range ("etwa 1 m",
  "ca. 100 cm", "about 1 metre", "1,2 m"; "55 m³/h" is no length), a choice that is not the nearest answer to
  any size they named answers `{selected: false, sizeCheck: {visitorSaid, youChose, nearest, atOrAbove}}`,
  journaled `not-the-size-named`. `size_checked: true` takes it when the visitor asked for that very answer.
  A live German take had chosen 800 mm for "etwa 1 m".
- **Every rule with all its alternatives, as one sentence** (`addRuleAlternatives()`, `ruleInWords()`). The
  catalog block gives each question and answer with a rule its `availableWhen` - the whole rule as a
  finished sentence in the page's language, no state: "IP66 gibt es nur mit Edelstahl 1.4301, gebürstet
  oder Edelstahl 1.4404 (Material) oder mit Volltür, Doppellippendichtung und 4-Punkt-Verriegelung (Tür)."
  Alternatives of one question stand together with the question named once; a rule of "is not" conditions
  that must all hold reads "… gibt es nicht mit … oder mit …". `preview_selection` adds it to the answers
  that come or go, the finder's `choiceNotes` carry it too. The prompt says to use the sentence as it
  stands or say nothing about what an answer needs (a German take said IP66 works "nur mit Edelstahl 1.4404
  oder mit einer besonderen Tür", leaving out 1.4301). Until 2026-12-18 it was the operator form "Material
  ist … ODER Tür ist …", which a live German take read out to the visitor word for word.
- **Every word of it is a KText key** a store can override in `overrides.ini`: `CHATADVISOR_RULE_ONLY_WITH`,
  `_NOT_WITH`, `_ANSWER_OF`, `_WORD_OR`, `_OR_WITH`, `_AND_WITH`, `_OTHER_THAN`, `_BELOW`, `_UP_TO`, `_FROM`,
  `_ABOVE` (see the customization page on language overrides). The catalog block stays byte-identical for
  every configuration of a product in a language (ACC-08), so it still caches.
- **A restriction said by halves is completed** (`completeRuleClaims()`; on the configurator against its
  product, in the finder against the products the turn read or opened). A reply sentence that restricts an
  answer or question ("only with", "requires", "no longer offered with", "nur mit", "erfordert", "nicht
  mehr angeboten", "needs"/"braucht"/"erforderlich" unless negated just before, a choice "zwischen"/"between"
  alternatives) and names some but not all alternatives of its rule is replaced by the rule's sentence.
  "Required for IP66" counts with the subject after it (a live English finder reply called the double-lip
  door "required for IP66"; it is one of three ways). Only plain-choice rules count (alternatives joined by
  OR, each "question is answer"); the sentence must name the subject before the restricting words, or
  start with a pronoun after a sentence that names it (a "between" choice: any sentence after one that names
  it), and speak of the alternatives' questions. A subject or alternative is recognised by the words of its
  title its siblings lack (`namingWords()`: codes like "IP66", "1.4301", "UL-508A", and word stems). A
  reply that names two or more of a rule's alternatives but not all anywhere ("1.4404 erfüllt IP66, die
  Doppellippentür ist nicht nötig") gets the rule's sentence as a paragraph of its own. Only a sentence that
  states the rule is replaced: one naming a value of the ruled question ("Anschlussspannung: das Kühlgerät
  braucht 230 V, 400 V oder 115 V"), or one where an alternative stands between the subject and the
  restricting word ("Anschlussspannung: das Kühlgerät braucht eine eigene Zuleitung" - the alternative is what
  needs something), stays as written. Live German what-if takes had their correct voltage sentence replaced.
- **A claimed change is what the turn did** (`checkChangeClaims()`). A sentence that says something was
  added, set or changed ("hinzugefügt", "eingestellt", "added", "set to") and names an answer the
  configuration does not hold after the turn is replaced by what the question has now ("Tür bleibt Volltür,
  eingeschäumte Dichtung.", `CHATADVISOR_CLAIM_STAYS`). Sentences with a negation, "instead" or "or" speak
  of choices and are left alone. A live German take had said the double-lip door "wurde automatisch
  hinzugefügt" while the configuration kept the foamed-in one.
- **No asking after doing** (`dropAskedAndDone()`): a question offering to do something ("Soll ich …?",
  "Shall I …?") that names an answer this turn selected goes ("Soll ich auf 1.000 mm wechseln?" after the
  width was set).
- **No invented grade** (`dropInventedCodes()`): a sentence naming a code of a kind the product's data uses
  (a grade "1.4301", a class "IP66", "UL-508A") that neither the data nor the visitor wrote goes (a German
  take named "Edelstahl 1.4304").
- **A code keeps the store's meaning** (`correctCodeLabels()`): where answer titles read "<code> - <meaning>"
  ("IP66 - staubdicht, starkes Strahlwasser"), a code followed by words of a sibling's meaning and none of
  its own gets its own meaning in their place ("IP66 - Spritzwasserschutz" -> "IP66 - staubdicht, starkes
  Strahlwasser"; splash water is IP54's). The reply's own words after a code ("IP66 - die richtige Wahl")
  stay. The prompt says the same: a code is described only with its title's words.
- **No amount worked out** (`dropUnfoundFigures()`): a sentence naming an amount of money that neither the
  turn's tool results, the prompt's blocks, the conversation nor the configuration after the turn write (as a
  price or a number), and that is no difference of two amounts of one tool result, goes. A German what-if take
  gave the stainless share as "etwa 2.754 €", which did not add up.
- **A list of answers is whole** (`completeChoiceLists()`): two or more answers of one question joined by "or"
  in a sentence that says what is needed or possible for an answer of another question ("Für das Kühlgerät
  braucht es 230 V oder 400 V") get the answers no rule restricts that the list left out, in place ("230 V,
  400 V oder 115 V"). Answers with a rule of their own may rightly be missing; a sentence about a rule whose
  alternatives are that question's answers is completeRuleClaims()'.
- **Links the panel can show** (`sanitizeLinks()`): a Markdown link stays when it goes to http(s), a site
  path or a back-office `index.php?`, or is a `tel:` link around a real number (written without spaces) or
  a `mailto:` around an address; any other keeps only its label ("[Control cabinet Ström](tel:Control
  cabinet Ström)" in a live finder reply). The panel's `linkButton()` renders tel: and mailto: links.
- **No closing wishes** (`plainReply()`): besides cheers that open a paragraph, a sentence that is a wish
  ("Viel Erfolg mit Ihrer Molkerei!", "Good luck with the plant!") goes, and one tacked onto a sentence
  ("…, viel Erfolg!") leaves the full stop.
- **Rules are catalog data** (`getProductRules()`): projected from the `rules` columns with
  `ConfigboxConfiguratorApiHelper::projectRule()` and no configuration, so the finder has them too. Besides
  "must"/"muss", a weak "for that"/"dafür" counts when a list joined by or follows; a sentence starting with
  "Dafür"/"For that" refers to the subject of the sentence before; the alternatives' question names count
  as speaking of them ("Das erfordert die richtige Tür dafür.").
- **The finder sees each choice's own words and rule**: `configuratorAsks[].choiceNotes` = `{choice, says,
  availableWhen}` (`says`: the answer's description - "versandbereit in 4 Wochen"), and a question's own
  `availableWhen`. The finder's rules: take delivery times and restrictions from there, every alternative
  or none.
- **The finder reads each question's guide.** `get_product_details` gives every question its own
  description as `guide` beside its choices, and the finder's rules say to recommend by it. A German
  finder had chosen IP55 ("Strahlwasser") for a cabinet hosed down daily, though the protection class's
  description says that needs IP66.
- **No offer to open what was opened** (`dropOpenOffer()`). In a turn that called `open_configurator`, a
  question offering to open it or take the visitor there ("Shall I open the configurator for you?", "Öffne
  ich den Konfigurator für Sie?", "Soll ich … öffnen?") is removed, and the German verb-first statement
  "Öffne ich den Konfigurator für Sie -" becomes "Ich öffne …".
- **The store's words ride with the choice.** `set_selection`'s `verified.storeSays` holds the chosen
  answer's and its question's descriptions, verbatim, in the page's language. `preview_selection` adds
  `readThis` (`answersBecomeUnavailable` is the complete list of what the changes rule out; `price.after`
  needs nothing added; the other answers of a question that appears are choices, not needs), `storeSays` per
  change, and `comesWith` (the preset answer) on each question that appears.
- **The reply is cleaned** (`plainReply()`): check marks (✓ ✔ ✅ ☑) go, and a cheer opening a paragraph or
  list item ("Perfect!", "Done.", "Perfekt –", "Erledigt,", "Fertig:" and close kin) goes, the next letter becoming a
  capital. "Gerne", "Sehr gut", "Got it" stay - they can be answers - and a reply that was nothing but a
  cheer is kept as it was.
- **Prompt rules beside them:** facts about an answer only from its own text, its question's text, the live
  block or a tool result, never carried over from a similar answer; a restriction only when the live block,
  `explain_question` or `preview_selection` says so; answers named by their catalog titles; on the finder,
  "take me there" opens the configurator in the same turn, and a product's options are named only from
  `get_product_details` (a German finder take offered "IP66 oder IP67"; the cabinet has no IP67). On a German page `getLanguageStyleNotes()` adds
  examples of good and bad German (Sie-Form; "Möchten Sie …?", not "Sollen Sie … probieren?").
  `getLanguageStyleNotes()` is a protected static helper called with `self::`, so a store cannot replace it
  by subclassing; a store adds notes of its own through the advisor's house rules setting.

Pinned by `tests/specs/frontend/chat-advisor-accuracy.spec.ts` (ACC-01 to ACC-10, AI mock, no paid calls).

## 7. The wishlist

One telemetry tool (`add_wishlist_item`) replaces the earlier
`report_unfulfilled_request` / `report_missing_capability` pair — two overlapping tools made the
model pick; one tool with categories makes it file. Each item carries:

- **category** — `content` (missing product information → content managers), `feature-request`
  (missing tool/API ability → the vendor), `bug-report` (observed misbehavior), `translation`,
  `ux-friction`, `other`;
- **title** — one actionable line;
- **details** — what is missing/wrong, why it matters, what it would have enabled;
- **visitor_request** — the triggering ask, near-verbatim, when there was one.

An item WITH a visitor request counts as an **unfulfilled request** (the journal's demand-signal
counter and filter); one without is a gap the assistant noticed itself. Persistence: one `wish`
event per item — category in `category`, title in `detail`, the structure in `payload` — plus
`wish_count`/`unfulfilled_count` on the conversation. The journal UI renders category chip +
title with details and the visitor's words behind an expander; the flat log writes
`WISHLIST [category]:` lines.

The long-term purpose: this is the diagnostic data an installation can eventually ship to the
vendor, so content gaps, feature demand and field bugs aggregate across stores.

## 8. The journal

*Not for the checkout and the quote request: what is said there is never journaled (§14).*

Enabled per settings; gated stricter than the admin area (`currentUserMayViewJournal()` — Joomla
Super Users, WordPress administrators, Magento 2 admin-area users), because it shows visitors'
words verbatim.

Four tables (created by migrations, pruned by retention):

- `#__cbx_chat_conversations` (old name `#__configbox_chat_conversations`) — one row per conversation: reference (`CADV-…`), product,
  cart position, user, model/persona, aggregate counters (turns, tokens, selections, refusals,
  wishes, unfulfilled, errors), `page_url` (**always the configurator URL** — cart-surface turns
  never overwrite it), satisfaction + lessons columns.
- `#__cbx_chat_turns` (old name `#__configbox_chat_turns`) — per turn: visitor message, reply, before/after selection
  snapshots, token/duration accounting, error.
- `#__cbx_chat_conversation_documents` (old name `#__configbox_chat_conversation_documents`) (3.8.472) — which quotes and orders came out of a conversation, see "How far a
  conversation got" below. Since 3.8.540 also the host shop's own orders: `host_order_ref` (the shop's order number) and
  `host_awaiting_payment`.
- `#__cbx_chat_events` — the queryable record of everything inside a turn, one row each:

| event_type | What | Category / detail |
|---|---|---|
| `reasoning` | The model's pre-action rationale | |
| `tool_call` | Every tool invocation with input payload and outcome | |
| `set_selection` | An attempted selection with previous value, acceptance, outcome | category `configuration` |
| `show_page`, `scroll_to_question`, `edit_configuration` | Page actions | category `navigation`, the model's **reason** in `detail` |
| `cart` | Add-to-cart | category `cart`, reason in `detail` |
| `wish` | A wishlist item | see §7 |
| `dropped_confirmation` | A confirmed-flag the guard refused | |
| `error` | A failed turn | |

This taxonomy makes questions like "every refused selection", "all content wishes", or "every
page action and why" plain SQL — for the admin journal and for analysis agents reading through
the MCP server alike (`chat-conversation`, `chat-turn`, `chat-event` entities, read-only).

**How far a conversation got (3.8.472)** — `ConfigboxChatOutcomeHelper` (`helpers/chatoutcome.php`), four stages: asked,
configured, in the cart, on to checkout or quote.

- `noteInCart($positionId)` stamps `chat_conversations.in_cart_at` when the conversation's configuration goes into the
  cart, whoever pressed the button (`src/Sales/Models/CartPositionModel.php`).
- `noteDocument($type, $documentId, $positionIds)` links the quote or the order to the conversations of its lines and fires
  `onConfigboxChatConversationDocument`. A quote is noted when it is requested, an order when it counts as placed: an online
  payment only once it is paid. An order made from a quote belongs to the quote's conversations.
- `noteHostOrder($hostOrderRef, $positionIds, $awaitingPayment)` (3.8.540) does the same for an order of the host shop's
  own checkout, kept by the shop's order number, and fires the event with type `host_order` and the number. The platform
  calls it and follows the order: `setHostOrderAwaitingPayment($ref, $bool)` (counted only once it is paid) and
  `forgetHostOrder($ref)` (cancelled or deleted - the shop has no foreign key into the table). On Magento the module's
  `Observer/ConversationHostOrder` does it (`sales_model_service_quote_submit_success`, `sales_order_save_commit_after`,
  `sales_order_delete_after`); waiting for payment means the states `pending_payment` and `payment_review`.
  `getDocuments()` lists such an order as type `order` with `hostOrder` true, id 0 and the shop's number; the conversation
  links it to the shop's back office through the platform method `getHostOrderAdminUrl($ref)`, where there is one, and
  shows the number without a link otherwise. The reference is Magento's order number (increment id), as
  `cbx_order.host_order_ref`: unique with Magento's default number sequences; a store whose store views share one number
  range would need the entity id here instead.
- `getStageCondition()` / `getStageSql()` are the one place that says what a stage is; the figures, the filter and the rows use them.
- **Not seen:** orders of the classic checkout, and of a host shop whose platform does not call `noteHostOrder()` (only
  Magento does so far). Earlier conversations have a stage only as far as the carts still told when the migration ran.

## 9. The analysis layers

**Lessons (per conversation)** — `analyzeConversation()`: one call on the analysis model over the
full transcript (bubbles, reasoning, tool calls, wishlist items, before/after states). Output: a
tone verdict (stored separately for filtering) and a compact review — what worked, what went
wrong, every wishlist item judged in context, **and gaps the runtime tagging missed** (the
best-effort filing is audited by the reviewer). Runs from the scheduled sweep
([`configbox:chatadvisor:analyze`](com_configbox_cli_commands.md) — which also enforces journal
retention, unconditionally) or per conversation from its journal page.

**Two sources since 3.8.62.** The same sweep also reviews the sessions of customers' own AI agents
(persona `agent`, the [agent journal](com_configbox_agent_journal_and_feedback.md)) with a system
prompt of their own (`analyzeAgentSession()`). `analyzeIdleConversations()` takes a fourth argument,
`$source` (`both` | `human` | `agent`; CLI `--source`, MCP `source`), and the lid `--max` counts both
kinds together. Evidence carries where it came from (`chat_recommendation_evidence.source`), and a
recommendation's `source` is `human`, `agent` or `both` — recomputed whenever evidence is attached.
The Recommendations screen filters by it with the Humans / Agents / Both switch; Conversations has a tab for each.

**A review is tried a limited number of times (since 3.8.373).** Every review is a paid request, and a conversation whose
review failed used to stay due: the hourly job sent it again without end. Now `ConfigboxChatReviewAttemptsHelper` keeps the
failure on the conversation (`review_attempts`, `review_failed_at`, `review_error`, `review_error_detail`).

- After 3 failed attempts the review is given up, with a pause of about 1 hour after the first and 6 hours after the
  second. This holds for the scheduled job, the command and the MCP tool alike.
- An outage is no attempt: no connection, HTTP 401, 402, 403, 404, 408, 409, 425, 429 or 5xx, an account without credit
  (`ConfigboxAiProviderException::isOutage()`). The review waits for the first pause; after two outages in a row the run
  stops and leaves the rest for the next one. A request that was sent and timed out counts, because it may be charged.
- A failure from before the last turn no longer counts: a conversation that goes on starts again.
- A person may always try: "Read them now" takes the failed ones after all others, and the conversation's page has
  **Try again**. Such an attempt is counted too, so a review that fails again stays given up.
- The journal shows how many were given up, with a filter (`filter_review_given_up`), and the page says why.
- The limits are open to a store: `onConfigboxGetChatReviewLimits`; `onConfigboxChatReviewFailed` tells of a failure.

**The review's shape (since 3.8.51).** The model files the review through a tool,
`record_review` (`getAnalysisToolDefinition()`; `tool_choice` is `auto` — the current models
refuse a forced tool call — and the prompt asks for exactly this one call). Its input is
validated by `normalizeStructuredLessons()` (a review or a list of findings that arrives as JSON text
in `findings` is read first, `unwrapReviewInput()`) and stored in two columns of `chat_conversations`:

- `lessons_structured` (MEDIUMTEXT, JSON, nullable) — the structure the screens read:

  ```json
  {
    "version": 1,
    "summary": "Two sentences: what the visitor wanted, and whether they got it.",
    "findings": {
      "catalog": [
        {"headline": "Frame finishes are not described", "detail": "One or two sentences.", "quote": "the visitor's own words"}
      ],
      "developers": [
        {"headline": "Repeated the price instead of answering", "detail": "…"}
      ]
    }
  }
  ```

  The categories are the keys of `ConfigboxChatOutreachHelper::STAKEHOLDERS` — `catalog`,
  `product-owner`, `developers`, `vendor`, `team` — unchanged, in that order: one vocabulary for a
  finding and for the recommendation it feeds. A category without findings is absent. `quote` is
  absent when the visitor said nothing quotable. A finding in an unknown category or without a
  headline is dropped; headline is capped at 200 characters, detail and quote at 1000.
- `lessons_learned` (unchanged column) — the same review as text
  (`renderStructuredLessonsAsText()`): the summary, then one `[<category>]` section per category
  with `- headline - detail (visitor: "quote")` lines. Everything that read the prose keeps
  reading this: the journal search, the reconciler's prompt (`LESSONS REVIEW:` — the findings
  arrive already filed under the backlog's stakeholder keys), the Markdown export, the
  `custom_chatadvisor_lessons` log, and the `analysis` field of the API.

`satisfaction` / `satisfaction_note` come from the same tool call. **Fallbacks:** an answer in
plain text is still accepted (`parseAnalysisResponse()`): the text becomes `lessons_learned`,
`lessons_structured` stays NULL, and the tone is read from a trailing `SATISFACTION:` line as
before. Conversations reviewed before 3.8.51 have `lessons_structured` NULL and are shown as
"Review notes"; nothing re-analyses them. The structure adds no column to `chat_recommendations`
or `chat_recommendation_evidence`, and no visitor wording reaches the vendor relay through it —
evidence quotes are still written by the reconciler only.

On the conversation page (`views/adminchatconversation/tmpl/lessons.php`) each category block lists
its findings; a finding whose quote equals (case- and punctuation-insensitively) the quote of an
evidence row for this conversation links to that recommendation, the category's remaining
recommendations are listed under it.

`storeAnalysisResponse()` is the half after the model call (parse, store, log) and
`ConfigboxChatReconcilerHelper::reconcileOneWithAnswer()` runs one conversation through the
reconciler with the model left out. Both exist for the test suite (`testautomation` tasks
`chatStoreAnalysisResponse`, `chatReconcileWithAnswer`).

**The recommendation backlog (over the journal)** — `ConfigboxChatReconcilerHelper`: the corpus
analysis maintains a durable backlog instead of writing snapshot reports. One row per distinct
problem (`chat_recommendations`), owned by one stakeholder, with a status lifecycle
(since 3.8.290: open → in_progress → ready_for_review → completed | dismissed — the workflow, with
people, a supervisor, deadlines and a history, is [its own document](com_configbox_recommendation_workflow.md));
the conversations backing it are
`chat_recommendation_evidence` rows carrying the CADV reference and the visitor's quote captured
at reconcile time, so the justification survives retention pruning. The reconciler runs after the
lessons sweep, over ONLY the conversations analysed since its last visit (`reconciled_at`
watermark), against a compact summary of the existing backlog, and emits validated mutations:
attach evidence / open (refused without evidence) / rescore. New evidence on a `completed`
recommendation opens it again (`ConfigboxRecommendationWorkflow::reopenFromEvidence()`, `reopened_at`
and a history row) — the fix did not hold; `dismissed` rows accumulate evidence silently but stay
dismissed. Emails sent through `ConfigboxChatOutreachHelper::sendToContact()` are recorded in
`chat_outreach` (+ join) with the exact approved text and a history row `emailed` per covered item;
since 3.8.290 they no longer change the status.
Migration 3.8.9 created the tables and seeded the backlog once from the newest snapshot report.

The old `ConfigboxChatInsightsHelper::generateReport()` pipeline (one call over up to 300
conversations, `chat_insight_reports`/`_items`) is **gone** — helper, report partial, JS module and
the analyze tasks with it. Migration 3.8.9 seeded the backlog from the newest report first, so
nothing was lost; keeping a picker onto frozen duplicates of a self-maintaining list only invited
reading a stale copy. The **Conversation Insights screen is gone too (merged into Recommendations)**:
the assistant scorecard with the 30-day movement and the live demand ledger (below) are tabs of it
(`&section=assistant|demand`), and the relay's state with its envelope preview (`relayPreviewAjax`, now on
controller `adminchatrecommendations`) sits on the tab "For the software vendor" (`&section=vendor`).
`controller=adminchatinsights` remains as a redirect to Recommendations. Migration
**3.8.10** drops the two `chat_insight_*` tables — safe only because of the ordering: 3.8.9 seeds
the backlog from the newest report, and update scripts run in version order, so every install gets
its seed before the source is removed.

**The demand ledger (on Recommendations, tab "What visitors asked for")** — the raw feed under the curated backlog: every
`wish` event whose `outcome` carries the visitor's request, aggregated live by category and wish
title over a selectable window (30/90 days, all time). Plain SQL over `chat_events` ×
`chat_turns` × `chat_conversations` — no analysis run, no reconciler, no tokens — so it is
current the moment a visitor asks for something the shop cannot do, where the backlog only knows
after the lessons sweep AND the reconciler have both run. The demand-signal distinction from §7
is load-bearing here: an item filed **without** a visitor request is a gap the assistant noticed
itself and deliberately stays out of the ledger — the ledger's claim is *measured demand*, in the
visitors' own words, each group expandable to its quotes and journal references. The time window
filters on the TURN's `created_at` (events carry no timestamp of their own).

**A conversation is told twice (since 3.8.472).** `prepareFlow()` makes the page's main part: what the visitor and the
assistant said, where the visitor was, and in between what was done, in plain words. `addOwnChanges()` compares the state after
one turn with the state before the next, so what the visitor chose on the page is told apart from what the assistant chose.
Below, folded away, stands "Every step, word for word", which is the timeline described next.

**That timeline shows ONE card per action.** A tool call and what it meant are two rows in
`chat_events` by design (raw call for debugging, semantic row for querying), and rendering both put
every wishlist item and every selection on screen twice — once as unreadable JSON, once as a card.
`ConfigboxViewAdminchatconversation::buildTimeline()` pairs them back through `TOOL_EVENT_PAIRS`:
the semantic row supplies the human reading, the tool row supplies the raw input behind the
expander. Unpaired tool calls (`get_configuration`, `explain_question`, `preview_selection`,
`suggest_replies`) stand alone as `lookup` cards, and a semantic row whose tool row is missing —
pre-pairing history — still renders. Question and answer ids are resolved to labels, so a selection
reads `Battery capacity: 750 Wh (was 625 Wh)` rather than three ids.

**Recommendations (per stakeholder)** — `ConfigboxChatOutreachHelper`: the stakeholder registry
and the AI-written e-mail per group. *Since 3.8.290 the screen is the workflow's list
([com_configbox_recommendation_workflow.md](com_configbox_recommendation_workflow.md)); the contacts
below became user accounts per group (`recommendation_recipients`), `getContact()` reads them, and the
compose/send tasks remain for journal readers without a button on the screen.* The history: Each of the five sections was already written FOR a
named reader; `STAKEHOLDERS` maps reader → section (`catalog`→product-explanation,
`product-owner`→unfulfilled, `developers`→bug, `vendor`→proposal, `team`→frustration), each with two
settings (`ai_contact_<suffix>_name` / `_email`, migration 3.8.8.1). The screen
(`adminchatrecommendations`) renders every audience's panel server-side and switches with a class
toggle; `composeEmail()` has the analysis model write a short persuasive email from that audience's
findings (verbatim, so it frames and prioritises but cannot invent), and `sendToContact()` sends
**what the sender approved**, not a re-composition. Composing and sending are two tasks on purpose —
nothing leaves without a human having read it.

**The team layer (migration 3.8.12)** — the backlog stopped assuming one reader. A recommendation
can be **assigned** (`assigned_to_id` + `assigned_to_name`, the name denormalized so "who owned
this" survives account deletion the way evidence quotes survive retention pruning) and carries a
**note thread** (`chat_recommendation_notes` — the team's discussion on the record next to the
evidence; `status_note` stays what it was, the reason attached to one status change). Assignable
users are the journal-gate circle (`getAssignableUsers()`: enumerable on Joomla — active accounts
filtered through the same super-user check the gate uses; other platforms degrade to "take it
yourself"). The screen gets an assignee select and note form per card (ajax:
`assignAjax`/`noteAjax`), an "Only mine" filter per panel, and Insights shows the personal count.
Assignment was workflow, not access control — *since 3.8.290 it is both: who may assign, and who
sees an item, follows the supervisor / recipients / assignee rules of the workflow document.* MCP/entity surface: the new fields on `chat-recommendation` and the
`chat-recommendation-note` entity — an analysis agent should read the thread before re-raising an
item, because a note often says why it sits.

**Source on the wire (3.8.62).** Each relayed recommendation carries `source` (`human` | `agent` |
`both`) and each evidence entry `source` (`human` | `agent`); an agent entry's `conversationRef` is
the agent session's reference (`AGNT-…`). A recommendation whose source changes counts as changed
and is sent again.

**The vendor relay (migration 3.8.13)** — the automated way the `vendor` items reach the
software vendor. `ConfigboxChatVendorRelayHelper::relayPending()` runs after the reconciler in
the analysis sweep (and by hand via `configbox:chatadvisor:relay`, whose `--dry-run` prints the
exact envelope without sending): every vendor recommendation that is new or changed since its
last transmission (`relayed_at` watermark) is POSTed to the configured endpoint
(`ai_vendor_relay_url`, default the CBX Insights Hub at `https://insights.cbx-configurator.com`;
migration 3.8.361 moved stores still on the former default `https://insights.rovexo.com`, which keeps
serving the API, and left custom values alone) as a **versioned envelope** —
`schemaVersion`, install identity, and the recommendations with their evidence quotes. **Strictly opt-in** (`ai_vendor_relay`, default
off): the payload quotes visitor conversations, and that never leaves an install without the
operator's say-so. Fail-soft: a down endpoint costs a log line, and the next sweep re-offers
everything still unsent. The receiving side — ingest upsert semantics, the read API, the MCP
tools a vendor-side agent triages with — is the `cbx-insights-hub` project's `docs/API.md`;
its schema version moves in lockstep with `ConfigboxChatVendorRelayHelper::SCHEMA_VERSION`.

**Store identity, proved by the licence key (2026-12, no migration).** Several stores can share
a licence key, so the key no longer names a store. `getInstallIdentity()` sends
`proof = sha256("cbx-insights-proof|v1|" . key)` and `identity = "cbx-" . substr(sha256(proof . "|"
. siteUrl), 0, 40)`; the hub recomputes the identity and refuses a mismatch, so nobody can post as
a store without its key, and neither hash yields the key. The siteUrl must be the same in web and
scheduled runs (`getStableSiteUrl()`: platform base URL; under the Joomla console `HTTP_HOST`, else
the shop data's website; always https - Magento answers http in cron when its unsecure base URL
is http - lowercased, no trailing slash). The identity last sent is the sysvar
`vendor_relay_identity`; when it differs and anything was ever sent, every vendor row is due again
and a real run clears the stamps and the relay log before sending (`identityChanged()` /
`adoptIdentity()`, a preview changes nothing). The preview shows the proof shortened: it is a
credential. `install.language` carries the store's language tags. Unlicensed installs send
`site-<hash of the URL>` and no proof (unverified at the hub).

**The quotes are their own switch (migration 3.8.37)** — `ai_vendor_relay_verbatim`, default
**on**. With it off, every `evidence[].quote` and the representative `customerQuestion` go out
`null` (both can be a visitor's wording); the recommendation, its numbers, and the analysis's own
`note` all still go. Flipping the switch makes every recommendation last delivered under the other
setting due again (the log's `verbatim_sent` differs from the setting), and since the hub replaces
what it holds on every resend, turning quotes off erases the wording at the vendor too.
The default is deliberate and is not a privacy position — `ai_vendor_relay` is already an
explicit opt-in whose own label says the payload carries the visitor quotes, so defaulting the
new switch to off would have silently stopped the quote flow on every install that had already
consented to exactly that. This adds the ability to relay *without* the wording; it does not
re-ask a question already answered. Note this is **one gate, not two**: the hub has no consent
record, so there is no second, hub-side gate for a store's setting to disagree with.

**The relay log (migration 3.8.37)** — `#__cbx_chat_recommendation_relays` (old name `#__configbox_chat_recommendation_relays`), one row per
recommendation that has been attempted, written `INSERT .. ON DUPLICATE KEY UPDATE` against a
unique `recommendation_id` so an overlapping manual run and scheduled sweep cannot double up.
It records `status`, an accumulating `attempts`, `last_error`, `sent_at` and `verbatim_sent`.
Two things it is **not**: it does not decide what gets sent — `relayed_at` remains the
watermark, so a recommendation that changes after it was relayed goes again — and
`verbatim_sent` records *what actually left*, not what the setting says now. Those two disagree
the moment someone flips the switch between sends, and the row is the honest one. Before this
the relay wrote only three system vars (`vendor_relay_last_at`, `_last_error`, `_last_count`),
which answer "did the last run work" but never "which of my recommendations is stuck";
`configbox:chatadvisor:relay` now warns when anything sits on a failed last attempt.

**Per-item outcomes, batches and backoff (migration 3.8.52)** — the hub answers per item
(`202 {accepted, rejected, results[]}`, or a `422 all-rejected` problem carrying the same
`results` when every item failed), and the relay reads that answer row by row:

- **Stored** → `status` `sent`, the hub's id kept in the log's new `hub_id`, `relayed_at` stamped.
- **Rejected** (with the hub's code and reason in `last_error`) → `status` `rejected`, stamped:
  it is not offered again until it changes. One bad row no longer holds back the rest - before,
  the whole batch was refused and the same request failed on every sweep.
- **Whole request failed** → nothing stamped. Temporary (429, 5xx, timeout, transport) also sets
  `vendor_relay_retry_after` from the hub's `Retry-After` (default 15 minutes, at most 6 hours),
  and runs before then send nothing. Permanent (400, 401, a redirect) is a configuration problem:
  it ends the run, shown in the admin and the CLI.
- An answer without `results` (an older hub) means every row in the request was stored.

The stamp is the row's own `updated_at` **as read**, not a clock reading: the reconciler writes
`updated_at` from both PHP's and MySQL's clocks, and comparing a stamp from one against a change
from the other could hide a change made right after a send. Due-ness lives in one place
(`ConfigboxChatVendorRelayHelper::countDue()` / `dueCondition()`), which the admin's pending
count uses as well.

Requests are cut by encoded size (`MAX_BATCH_BYTES`, under the hub's 1 MiB cap) and at most
`MAX_PER_BATCH` rows; each recommendation sends its newest `MAX_EVIDENCE` (50) evidence entries;
a run makes at most `MAX_REQUESTS_PER_RUN` requests and the next run continues; a `413` halves the
request, and a single row still too large is recorded as rejected. Redirects are not followed
(curl would repeat the POST as a GET) - the error names the target. The endpoint must be
`https://`, except for local hosts (`localhost`, `host.docker.internal`, `*.ddev.site`, `*.test`,
`*.local`, `*.internal`) so a dev site can point at a local hub.

**Impact sizing (migration 3.8.14)** — two additive envelope fields answer "how big is this":
each recommendation carries `impactedVisitors` (DISTINCT users across its evidencing
conversations — guests have user rows, so this is people; null when retention pruned the
evidence first, the reader falls back to `occurrences`), and the install carries `usage` — the
local usage statistics. Those are `#__cbx_usage_stats` (old name `#__configbox_usage_stats`): one row per day of RUNNING TOTALS
(users, cart positions, orders, conversations, turns, products), written by
`ConfigboxUsageStatsHelper::snapshotToday()` in the analysis sweep **regardless of any relay
opt-in** — the store's own record of how much it is used. The envelope sends the current totals
plus the closest snapshot from ~30 days back: two points, one trend, a recommendation's reach
sized against real store activity. Totals rather than per-day deltas on purpose — a delta
between any two snapshots is always computable, the reverse is not, and a missed cron day
costs nothing.

Two traps this hit, worth not re-learning:

- **`CbSettings` cannot read the AI settings — fixed 2026-08-09.** They are `storeExternally`
  fields in `#__cbx_config_ai` (old name `#__configbox_config_ai`), while `CbSettings` does a plain
  `SELECT * FROM #__cbx_config` (old name `#__configbox_config`) — a table with no `ai_` columns — so `get('ai_…')` silently
  returned the NULL fallback for every one of them. **Everything the admin saved in this group was
  ignored at runtime** (key, models, journal switches, retention); dev machines never noticed
  because the legacy `chatadvisor.json` supplied the key and flipped `enabled` on.
  `ConfigboxChatAdvisorHelper::getConfigRow()` now reads that table directly and `getSettings()`
  resolves from it — deliberately not via `ConfigboxModelConfig::getRecord()` (which builds every
  property definition in the store settings, on a path that runs per chat message) and deliberately
  not by teaching `CbSettings` about external tables (it is constructed during bootstrap, where its
  own `KText` comment already warns about circular init). `ConfigboxChatOutreachHelper` reads the
  same row, so the two can never disagree about where the AI settings live.
- **The view template must emit `$this->getViewAttributes()`** on its root element. A hand-written
  class list loses `data-init-calls-once`, and the script module never loads — here that showed up as
  audience tabs that render perfectly and do nothing.

The conversation page runs the analysis over XHR: `analyzeAjax` (controller
`adminchatconversations`) answers with the lessons panel re-rendered from its own template, which
`configbox/adminChatConversation` swaps into the page while showing a live in-flight state — no
reload; the plain `analyze` form post is the no-JS fallback. The "Read them now"
button of the list (`runAnalysisAjax`, POST only) runs `ConfigboxChatAnalysisScheduleHelper::runNow()` — the
scheduled sweep itself, capped at 3 conversations. The modules go through `configbox/server` like
every other admin mutation.

**A budget lesson that applies to both:** the Claude 5 family thinks by default, and
`max_tokens` caps thinking PLUS visible text. The analysis call runs with generous headroom
(16000, `ConfigboxChatReviewAttemptsHelper::getLimits()`; with 6000 most failed reviews had spent everything on reasoning) and
marks a review INCOMPLETE if it still hits the cap; the chat call raises its budget and pins
effort low when the configured model is a 5-family model. Truncated-at-1000-tokens reviews (33
characters of visible text after a long hidden reasoning pass) were a real production failure.

## 10. Security

- **The API key never leaves the server** — it lives in the settings and is used in the
  server's call to the chosen provider only.
- **The assistant can only do what the visitor could.** Every tool runs as the session's user
  against the visitor's own cart position; no impersonation, no admin surface, no catalog writes.
  The cart operations are the sharpest case and they hold to it exactly: the position id is
  injected server-side, and the tools call the same controller tasks the cart page's own buttons
  call — which resolve the position through `requireOwnedPosition()` and refuse a cart whose order
  has moved on. A tool is not a second way in; it is the same door.
- **Prompt injection is bounded by the same fact.** Visitor text goes into messages, never the
  system prompt; a hostile conversation can at worst call the visitor-scope tools above.
- **A link in a reply is untrusted text.** Whether it belongs to this site - and so takes the
  conversation along (§13.6b) - is decided by the browser's URL parser (the module's internal `isOwnSiteUrl()`: same
  origin, http or https), never by comparing strings. Every other link opens with
  `rel="noopener noreferrer"` and leaves no record.
- The per-session **rate limit** caps API spend; it is a lid, not a security boundary.
- The journal is **privilege-gated** (see §8) and **retention-pruned** (see §9).

## 11. Where the MCP server docks in

The MCP server (`docs/technical/com_configbox_mcp_server.md`) and the chat advisor are two AI
surfaces over the same store with **deliberately different trust models**:

| | Chat advisor | MCP server |
|---|---|---|
| Who drives it | An anonymous store visitor | An operator's AI assistant, with a key |
| Scope | The visitor's own cart position, runtime API only | The catalog: describe/list/get over every entity, create/update/delete over the authoring subset |
| Writes | Selections on the visitor's configuration, and that line in their cart | Products, pages, questions, answers, lists, calculations, **detail panes** |

The MCP server has **no runtime tools** — no configuring, no cart. That is not an oversight: it
runs on stdio with no session and no acting customer, so "does this visitor own this cart
position?" has no answer there. Cart work belongs to the surface that has a visitor.

They meet in three places:

1. **The content loop.** The advisor's product knowledge is the catalog's own prose —
   descriptions and detail panes. Those are exactly what the MCP server can author
   (`product-detail-pane` is writable for this reason): a content manager's assistant closes a
   `content` wishlist item by writing the missing pane, and the advisor knows it from the next
   conversation on. Gap found by the visitor-facing AI, fixed through the authoring-facing AI.
2. **The telemetry loop.** `feature-request` wishlist items are field evidence for what the
   MCP/runtime API should grow next; the journal tables are themselves readable through the MCP
   server (`chat-conversation`, `chat-turn`, `chat-event`), so an analysis agent can mine them
   with real queries.
3. **One entity registry.** The MCP server's entity names, the REST surface and the generated
   schemas come from the same registry (`ConfigboxEntityApiHelper`); the advisor's runtime tools
   sit beside them on the same controller tasks the page uses. There is no second description of
   the store anywhere in the AI stack.

What the advisor does NOT use the MCP server for: its own tools are in-process runtime calls in
the visitor's session, not MCP calls — the back-office MCP tools need an operator's grant (stdio, a
back-office token, or the administrator at the assistant panel) and are never handed to a visitor.

## 12. Testing

- `tests/specs/frontend/chat-advisor.spec.ts` — panel presence/toggle, token-free; skips when
  unconfigured. The real-conversation specs are opt-in behind `CB_CHAT_LIVE=1` because they spend
  tokens.
- `tests/specs/frontend/chat-advisor-corner-focus-links.spec.ts` — the corner, what the button may not
  cover, the cursor, and the conversation that comes along when a link from a reply is opened; the messages
  are answered by the test.
- `tests/specs/frontend/chat-advisor-cascade.spec.ts` — live conversations against the
  E2E-CASCADE product: rule refusals, driving the whole cascade with engine-verified prices, the
  confirmation guard, explain-without-changing.
- `tests/specs/api/cart-guards.spec.ts` — the cart operations, from both ends and **token-free**:
  the ownership and status guards on the tasks behind the tools, and the advertised toolset itself
  through `testautomation/getAdvisorTools`. Because the advisor withholds rather than refuses,
  what it is HOLDING is the thing to assert — and it is computed without an API key, so this runs
  on any store.
- `tests/specs/api/advisor-effective-state.spec.ts` — **token-free, on the payload**: what the model
  is told (`testautomation/getAdvisorBriefing`, built by the same `buildTurnContext()`
  `handleMessage()` sends) and what the conversation-free tools answer
  (`testautomation/runAdvisorTools`, several calls in one request as one turn runs them). Pins the
  showcase awning: crank chosen → no LED, no motor in the selections, the LED light unavailable with
  its reason; motor + 500 cm previewed at the configurator's €2,870 and nothing changed.
- `tests/specs/frontend/chat-advisor-waits-for-selection.spec.ts` — the panel's message leaves only
  after the last click (or typed value) is stored; the advisor's request is answered by the test.
- The **AI Challenge Lab** product list (built by `tests/tools/build-ai-challenge-catalog.py` +
  `enhance-ai-challenge-catalog.py` in the cbx-joomla repo) is a standing manual test bed:
  products spanning complexity (multi-level cascades, interval matrices, chained formulas, code
  calcs, calculated min/max) and information depth — including one deliberately
  information-starved product to provoke `content` wishlist items.

---

## 13. The product finder (the `productlist` surface)

A visitor on a product list page is not configuring anything yet — they are **choosing**. That is a
different job with a different failure mode: the configurator advisor fails by getting a selection
wrong, this one fails by recommending a product the store does not sell, or by giving good advice
and leaving the visitor to find the product themselves.

Enabled by `ai_catalog_advisor_enabled` (§2), mounted by `ConfigboxControllerProductlist::display()` and
`ConfigboxControllerProduct::display()` (which tells it the product of the page, §13.6a), and on stores with listing pages of their own by whatever controllers render them.

### 13.1 The short set and the long set

This is the central design decision, and the reason the surface is affordable.

| | What it is | Where it lives | Cost |
|---|---|---|---|
| **Short set** | One line per product: title, SKU, the lists it sits in, a ~420-char summary, the starting price, `configurable`, `configuratorUrl`, `buyable` | `getCatalogIndex()`, in the system prompt on **every** turn (cached block) | Paid every conversation |
| **Long set** | The full description, what the configurator asks, and every pluggable source the store declared | `get_product_details` / `get_product_information`, on demand | Paid per product actually considered |

A product finder has to know the range **before** the visitor has said anything, so something must
ride in the prefix. A full knowledge document per product is 20–200× the size of a summary line and
is wanted for two or three products per conversation — putting all of it in the prefix would mean
paying for the entire catalog in depth to answer *"what do you have for a stairwell?"*. So the
prefix carries **recognition** and nothing more, and depth is fetched once the conversation has
narrowed.

`CATALOG_INDEX_MAX_PRODUCTS` (250) and `CATALOG_INDEX_SUMMARY_CHARS` (420) bound the prefix. Past
the cap the index is truncated (with a log line) and `find_products` becomes the way in — searching
is cheaper than briefing.

**Why 420 and not 300.** A summary has to carry the facts *and* a sentence — what the product is
for, how it mounts, how much light, what colour temperature. At 300 the facts lost: measured on a
206-product catalog, 141 of 158 summaries filled the whole budget with marketing prose and the fact
tail was cut off every time, leaving the model to tell a dozen siblings apart by their intro text.
The extra characters are cheap because this block carries `cache_control`, is identical for every
visitor with the same price visibility, and is read from the prompt cache on all but the first
request. **A store's `summary` callback should therefore put its facts first** — the trim cuts the
tail, so whatever leads survives.

`configuratorUrl` is the **platform's** link, `KenedoPlatform::p()->getConfiguratorPageUrl()`, not a
`getRoute()` of the configuratorpage query: on Joomla, WordPress and standalone those are the same
URL, but on Magento the configurator lives on the host's product page, and that page — the one the
store sells from — is what the visitor must be sent to when the assistant opens a product (see the
Magento platform guide §6). `buyable` says the product
can be put in the cart (its "Show buy button"); there is no address to buy at, because buying is a POST.

### 13.2 What the catalog is, and who may see it

The index is built from **every published product** — the site search's definition
(`Catalog\Search\IndexableProducts::getIds()`), so the assistant offers exactly what a
visitor can find. Products in a published list come first, in the store's own list order; products in
no list follow. A list is one way to reach a product, not a condition for being sold.

Core knows about publishing and nothing else. A store that gates products per customer group, per
country or per contract narrows the list through
**`onConfigboxFilterCatalogIndexProductIds($productIds)`**: return the subset you allow, or `NULL`
for no opinion. It **intersects** — every observer with an opinion must allow a product for it to
survive — so a mistake there costs a proposal rather than leaking one. Same reasoning as the
availability veto, and a throwing observer withholds the whole catalog.

That single check doubles as the access check for every tool on this surface: each one validates the
product id it was given against the index, so a product the visitor may not be offered is reported
as not existing rather than described or linked.

### 13.2a What the assistant is told about a product - the same as an AI agent

A product's entry in the catalogue brief, `find_products`, `get_product_details` and the
configurator's digest take their product information from the builder the storefront MCP tools use
(`ConfigboxStorefrontCatalogHelper::projectProduct()` / `getProductDetails()`, see
[the storefront MCP server](com_configbox_storefront_mcp.md), "One product information for agents
and the assistant"). The brief stays short - title, lists, summary, `priceFrom`, `leadTimeDays`,
the store's `aiAdvice` cut to 200 characters, and `priceStatus` only when the product has no
shown price; `get_product_details` adds the picture (`imageUrl`, `imageAlt`), `identifiers`,
`orderUnit`, `baseWeight`, the whole `aiAdvice`, `priceNote` and the `detailPanes` (`{title, text}`).

`priceFrom` is the store's own wording, else the list card's figure, else - for a product priced by
its configuration - what its starting configuration costs. It is never 0: a product without a price
carries `priceStatus: not_available_yet` instead, and a visitor whose prices are given in a quote
(`ConfigboxConfiguratorApiHelper::canSeePricing()` false - customer group, or quote pricing
"Manual pricing") gets `on_request`, no figure anywhere and a prompt that says prices are given
in a quote.

The store's per-product AI advice (`ai_agent_advice`) reached the configurator assistant before
(the digest's `product` is the runtime projection, which carries `aiAdvice`); the product finder
gets it since 3.8.63.

### 13.3 Pluggable information, in three layers

Product information sources (`onConfigboxGetProductInformationSources`, documented in
[customization/com_configbox_product_information_sources.md](../customization/com_configbox_product_information_sources.md))
work exactly as they do on the configurator surface, plus:

- **`summary` (new, optional).** A callback `summary($productId)` returning a short form. It is what
  the catalog index uses for that product's line. This is how a store's own matching copy reaches
  the model cheaply: one line per product for choosing, with the depth left behind a `fetch`. A
  `fetch` source carrying a `summary` is the intended combination.
- **`onConfigboxGetCatalogInformationSources()` (new).** STORE-WIDE knowledge, declared in the same
  shape with the same two modes — selection guides, comparison data, what distinguishes the ranges.
  There is nowhere to hang that off a single product, because it is about the relationships between
  them. A `fetch` callback is called as `callback($query, $context)` — no product id, because there
  is no product. `inline` sources ride in a cached block of their own, separate from the catalog
  block so editing a guide does not invalidate the catalog's cache entry.

### 13.4 The tools

Built from nothing rather than filtered out of the configurator set — none of those tools applies
here, and building up is how the set stays honest.

| Tool | Gated by | What it does |
|---|---|---|
| `find_products` | — | The store's catalog search (`Catalog\Search\CatalogSearch` — Smart Search on Joomla, the built-in scorer otherwise; see the site search guide § 7), kept to this visitor's catalog and including products past the prefix cap; then products whose summary line matches a word |
| `get_product_details` | — | The long set from core's own data: full description, **what the configurator asks** (question and answer titles, capped), and the product's declared sources |
| `get_product_information` | — | One source, with `detail` of `short` (the `summary` callback) or `full`. Same tool name as on the configurator surface on purpose — same job |
| `get_catalog_information` | a fetchable catalog source exists | One store-wide source |
| `open_configurator` | `ai_may_drive_page` | **The handover.** Queues an `openUrl` UI command |
| `add_product_to_cart` | `ai_may_add_to_cart` | Straight to cart — and **refuses a configurable product outright**, not merely discouraged in the description: a line added without its options is a line the customer did not want, and this is the only tool here that writes anything |

`suggest_replies` and `add_wishlist_item` come from `getSharedToolDefinitions()`, which both
surfaces use — they are about offering a tap and telling the team what is missing, which belongs
everywhere.

Note that `get_product_details` deliberately does **not** return the configurator's catalog digest.
That digest exists to *configure* a product and carries every rule, price, default and selection
format; deciding between products needs a much smaller reading. Handing over the full digest for
each of five candidates would spend the conversation's budget on rules for products the visitor is
about to rule out.

### 13.5 The handover, and the wishlist

**A shortlist is links; the handover is the tool.** Every product the finder names is written as a
markdown link to the `configuratorUrl` its catalog entry carries, so a reply proposing three
candidates arrives as three buttons the visitor can open and compare — the panel already renders
`[label](url)` as a pill button (§ the reply renderer), and the link travels inside the reply text,
so it survives a reload with the transcript. `open_configurator` is for the moment *after* they have
decided: it moves the visitor, which while they are still choosing takes the other candidates away
from them. Two prompt details carry this, and both were wrong before they were written down: the
catalog block introduces `configuratorUrl` as *the product's own page* and only then as what the
tool consumes (described as tool plumbing, it was read as tool plumbing, and products were named
with no way to reach them), and the rule that subordinates links to the handover is emitted **only
when `ai_may_drive_page` is on** — on a store without the permission it pointed at a tool the model
was not holding and talked it out of the one mechanism it did have.

`open_configurator` comes back as a `{command: 'openUrl', url}` UI command, `add_product_to_cart` as
`{command: 'buyProduct', productId}`. `applyPageEffects()` checks for them **first and returns** — once the browser is leaving
there is nothing to re-render, and the configurator effects below it would try to switch a page on a
page that has no configurator.

`add_product_to_cart` reports the add as *queued, not done*: it runs as the visitor's own request in
their own session, sent by the panel with the form token (`chatadvisor.buyProduct()`), which keeps the
cart's guards and tracking on the normal path. The panel stays busy until the cart opens; a refusal is said
in the chat.

**The conversation goes with the visitor.** Before the panel follows an `openUrl`, it marks the
stored transcript as handed over (`stashHandover()`), and the configurator panel on the other side
adopts it (§13.6). When the adopted transcript carries that marker, the panel dispatches
**`cbChatAdvisorHandover`** on `document` (bubbling, `detail: {productId, cartPositionId, url}`),
once. A host whose configurator sits behind something — a collapsed band, a tab, a "Configure"
button — listens for it and opens that up: the visitor said "yes, open it" and the assistant answered
"opening it for you", so landing them on a page where the configurator is still folded away is the
promise broken by one click. A visitor who merely *walks* to a product after chatting gets the
transcript too, but no event — nothing they did not ask for is unfolded.

**On a store that configures for signed-in customers only** (`configurator_requires_login`, see
`com_configbox_customer_identity.md`) a guest's hand-over lands on a page that shows a sign-in note
instead of a configurator. The finder is told so, in both places it matters: the rules block carries
a paragraph for a visitor who is not signed in — the gate, and the platform's sign-in and
account-registration links (`getPlatformLoginLink()`, `getPlatformRegisterLink()`) as Markdown links
the panel turns into buttons — and `open_configurator`'s tool result says it too, because that is
what the model is reading while it writes the hand-over sentence. The hand-over still goes to the
product page, whose sign-in link brings the customer back there, where the configurator's panel
adopts the conversation.

This surface collects the **most valuable wishlist items in the system**: demand for something the
range does not have. Every time a visitor wants a product, size, rating or capability that is not in
the catalog, that is measured product demand with a real customer behind it, and the prompt pushes
hard for a `content` item naming the wanted thing.

### 13.6 Conversation storage — one transcript, finder to cart

The panel keeps **one** transcript in `sessionStorage` (`cbChatAdvisor`), on every surface. A
visitor who is advised towards a product, opens its configurator and puts the result in the cart has
one conversation the whole way: each page's panel shows what was said on the previous one, and the
server sees the whole exchange (it re-grounds every turn in the page the message comes from, so the
earlier turns are context, never instructions).

What makes that safe is that the stored record says **which surface wrote it**, and the stale rules
in `restoreConversation()` read that:

| Stored by | On the finder | On the configurator | On the cart |
|---|---|---|---|
| the finder (`productlist`) | restored | **adopted**: re-bound to the page's position and product, re-stored as a configurator transcript | restored, bound to the first line |
| the configurator or the cart | restored (the server zeroes the binding on this surface) | restored if it is about this position and product, else dropped | restored if its line is still in the cart, else dropped |

The finder used to keep its transcript under a key of its own (`cbChatAdvisorCatalog`), on the
reasoning that its job ended at the hand-over. Watched on a real store, that is exactly where the
experience broke: "I'll take you straight to the configurator" was followed by a product page with an
empty advisor that knew nothing of the two metres and the shop window just discussed. The second key
had protected a configurator transcript from the finder's stale check — the finder now simply has
none. A transcript still under the old key (a tab open across the deploy) is read once and moved.

**The journal row follows the same path.** `resolveConversation()` binds a row the finder started
(position 0) to the first configuration it reaches — same user, so an echoed reference cannot
re-point a row at somebody else's configuration — and keeps appending finder turns (position forced
to 0 there) to the row they belong to. A reference bound to one configuration arriving with another
still starts a fresh row: that *is* a different conversation.

### 13.6a Where the finder is — the page context

Core mounts the finder on its product list page and its prompt says so. The product page and the pages of
the website that follow an own link (§13.6b) are elsewhere, and a host may put it anywhere — a shopping
cart, a home page —
and then "the list below" is the wrong frame for a visitor looking at their basket. The host view
describes the page through **`ConfigboxViewChatadvisor::setPageContext()`** (one or two lines of
plain text — what page it is, what is on it, where the checkout is); it is rendered as
`data-chatadvisor-page-context`, the panel sends it with every message as `pageContext`, and
`handleMessage()` puts it beside the visitor's words on the productlist surface (stripped of markup,
bounded, journaled in `prompt_note` like the cart note). The other surfaces ignore it.

### 13.6b Open after its own links

A visitor who opens a link from a reply finds the panel open on the page it leads to, with the same
conversation and the cursor in the input. Nothing about it is in the address.

Links open in a new tab, and a new tab has no `sessionStorage` of the old one (the link has `noopener`; a
middle click never copies it). So the click writes a record for the new tab to pick up:

| Step | Where |
|---|---|
| Click, middle click or keyboard on a `.chatadvisor-link` of this site; opening the context menu on it counts too, for "Open in new tab" | `chatadvisor.writeLinkRecord()`: the address and the conversation go to `localStorage` under `cbChatAdvisorLinks` |
| The next page loads | `chatadvisor.takeLinkRecord()` takes the record whose address is the page's own, or the page's from before a redirect, and removes it. It is adopted on every surface, also where `restoreConversation()` would otherwise drop a conversation about another configuration |
| Nobody picks it up | it is void after 60 seconds |

From there on the new tab has its own copy; both tabs go on under one `conversationRef`. The server copes:
every turn is grounded in the page it comes from, the journal shows the turns in the order they came in, and
a confirmation asked for in one tab no longer counts once the other tab had a turn in between (the assistant
asks again).

**Pages without a panel** - the website's own: `ConfigboxChatAdvisorHelper::getPageScript()` is a small inline
script the host's loader prints on every page. It does nothing unless a record is waiting for this address,
or this tab has a conversation with the panel open. Then it fetches the panel (`chatadvisor/getPagePanel`:
style sheets, HTML, loader) and adds it to the page, as the product finder. Needs the product finder's switch.
On Joomla the system plugin prints it.

Arriving never sends a message: no page load costs a model call.

### 13.6c The cursor

After every reply, and after a page load or a page change of the configurator during a conversation with the
panel open, `chatadvisor.focusInput()` puts the cursor in the input, without scrolling. Not when the panel is
closed, on a phone (the keyboard would cover the sheet), while the visitor types in another field, or while a
dialog is open. The reply is announced by the message log's `aria-live="polite"`.

### 13.7 What it costs, and what to watch

- The index is rebuilt **once per request** (memoised). On a 206-product catalog it measured ~1.4 s
  and ~87 KB of JSON, which is the dominant per-turn cost on this surface. The block carries
  `cache_control`, so the *model* side is cached; the *build* is not.
- A store whose products have neither a `summary` source nor a description gets a line with just a
  title, lists and price. That is honest but thin — it is the cue to write product copy or declare a
  `summary` source.

## 14. The checkout and the quote request (`checkout`, `quoterequest`)

Since 2026-12-21. Server: `helpers/chatcheckout.php` (`ConfigboxChatCheckoutHelper`, extends the advisor's helper).
Browser: `assets/javascript/chatcheckout.js`. Migration 3.8.461 adds the setting `ai_may_assist_checkout` (on).

**The state is in the browser.** Both pages are one form; nothing is stored until it is sent. So the tools do not write to
the server: they check the value there and answer with `uiCommands`, which the page carries out with its own controls and
native `input` / `change` events. The page's scripts then check, price and summarise as after typing.

| Who does it | What |
|---|---|
| The assistant | "I'm buying as" with a company's name and VAT ID, contact details, addresses (new and saved), "same as shipping", payment method, reference and note, "Who is this for?", showing a part of the page |
| The assistant after a yes | sending a quote request. `send_quote_request` only asks at first; it sends in a LATER message, for the same cart (session `chatcheckout_pending_quote`). Filling in the last thing missing registers the question too (models ask without calling the tool). A reply without a question mark, or any turn in between, drops it |
| The visitor only | the box that accepts the terms, the order or pay button, signing in, passwords, a partner's quote for a customer. There is no tool and no `uiCommand` for them |

**"I'm buying as"** (`buyer_type`) is required and decides consumer rights, prices and tax, so the assistant asks and never
concludes it from an address. "A company" needs the company's name, which the visitor must have written (`wasSaid()`). The
name and the VAT ID are refused while "a company" is not chosen. Where the account or the store decides the type there is no
such field (`getBuyerFields()`). The model is told that the choice is made, not which one.

There is no delivery method to choose in the Commerce checkout: the assistant takes the delivery address and says what the
page says about delivery costs.

**What reaches the AI provider.** What the visitor writes on these pages; the names of the fields and which are filled,
empty or wrong - never what is in them; saved addresses by label and city; the payment methods; the total as shown, where
this person sees prices. `readState()` takes nothing else from the browser.

**What is kept.** Nothing on the server: no journal, so no analysis and no vendor relay. In the browser's `sessionStorage`
the messages carry `private: true`; `getMessagesToSend()` leaves them out on every other page, whose conversations are
journaled.

**No invented data.** `wasSaid()` refuses a value the visitor did not write in the conversation. Countries, states and
counties must be in the page's lists. `getPage()` asks the same questions as the pages' controllers (whose cart or quote,
who may order), on every message.

**The language of the reply.** An address pulls the model into its language: an English message with a German address was
mostly answered in German. So `fill_form_fields` has it name the language of the visitor's sentences (`visitor_language`)
and its answer repeats it (`writeYourReplyIn`), the last thing the model reads before it replies. A message of data only
("Anna Huber, Lindenstraße 12, Hamburg") should get the page's language, but often still gets the address's.

**From the cart:** `open_checkout` (`checkout` or `quote`), offered for the ways the cart itself offers, when Commerce is
live and the assistant may drive the page.

| uiCommand | Payload |
|---|---|
| `fillFields` | `fields: [{name, value}]`, in order (the country before the state, `buyer_type` before the company's fields) |
| `chooseAddress` | `group` (`shipping`, `billing`), `addressId` |
| `sameAddress` | `same` |
| `choosePayment` | `paymentMethodId` |
| `chooseWhoFor` | `who` |
| `showOnPage` | `target`: `details`, `buying_as`, `sign_in`, `delivery_address`, `billing_address`, `payment`, `review`, `addresses`, `reference_and_note`, `summary`, `button` |
| `submitQuote` | - |

To change it: [Checkout & quotes](../customization/storefront/checkout-and-quotes.md#the-assistant-on-these-pages). On
Magento the checkout is Magento's: `hostOwnsCheckout()` keeps the assistant out.

## 15. The code behind it: services, and replacing one

The assistant's code is a set of services under `Rovexo\CbxCore\Assistant\Advisor\`, one per job. The class
`ConfigboxChatAdvisorHelper` is still there: each of its static methods forwards to a service, so the method names
this page uses (`handleMessage()`, `executeTool()`, `getToolDefinitions()`, `getPanelHtml()` ...) keep working, also
in a store's code. Which old method is which service method: the file `compat/map.php` of the component
(how to read it: [the upgrade guide](../customization/cbx_upgrade_to_services.md#look-up-an-old-name)).

| Folder | What is there |
|---|---|
| `Settings\` | `AdvisorSettings`, `AdvisorSurfaces`, `AdvisorAvailability` (the one gate, §2) |
| `Panel\` | `AdvisorPanel`, `PanelPlacement` |
| `Knowledge\`, `Finder\`, `Briefing\` | What the model is told (§3, §13): information sources, the catalog index, the catalog and the live half of a product |
| `ToolSet\`, `Tools\` | Which tools a surface offers, and what runs when the model calls one (§4) |
| `Conversation\` | A turn from the request to the reply: `AdvisorTurns::handle()` |
| `Replies\` | The reply checks (§6) |
| `Journal\`, `Reviews\` | The journal and the analysis layers (§8, §9) |
| `Transport\` | `ModelTransport`: the one place that sends to a model |

One line per service: [Service classes in `src/`](../customization/com_configbox_service_classes.md), section 3.

### Replacing a service

A class of the same path under `CbxCustom\`, in `<customization>/src/`, that extends the service is used in its
place: by the other services and by the old static names alike. A store that wants notes for one more language:

```php
<?php
// <customization>/src/Assistant/Advisor/Briefing/LanguageNotes.php

declare(strict_types=1);

namespace CbxCustom\Assistant\Advisor\Briefing;

class LanguageNotes extends \Rovexo\CbxCore\Assistant\Advisor\Briefing\LanguageNotes
{
    public function get(string $languageTag): string
    {
        return strncmp($languageTag, 'fr', 2) === 0 ? "- FRANCAIS: Vouvoyez le client.\n" : parent::get($languageTag);
    }
}
```

| To change | Replace |
|---|---|
| Whether the assistant is there for a visitor | an observer of `onConfigboxChatAdvisorIsAvailable`, or `Settings\AdvisorAvailability::isAvailable()` |
| The wording or the list of built-in tools on a surface | the family's class under `ToolSet\` (`ConfiguratorToolDefinitions`, `CartToolDefinitions`, `FinderToolDefinitions`, `SharedToolDefinitions`) |
| What a built-in tool does | the family's class under `Tools\` (`SelectionTools`, `CartLineTools`, `FinderTools` ...); a tool is a public method `(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array` |
| How a text is cut for a prompt | `Knowledge\PromptText::shorten()` |
| The caps of the pricing digest | the constants `MAX_CALCULATIONS`, `MAX_MATRIX_CELLS`, `MAX_CODE_CHARS` of `Briefing\PricingDigest` |
| How a review's answer is read | `Reviews\ReviewAnswers::unwrapInput()`, `normalize()` |
| Where requests to the model go (a proxy, a recorder) | `Transport\ModelTransport::send()` |

Rules:

- **Tools of your own stay an event**: `onConfigboxGetCustomTools`
  ([custom assistant tools](../customization/com_configbox_custom_tools.md)). No class is needed for them.
- **A constructor of your own is rarely needed.** The services take the services they ask by constructor (the
  table below); a class without a constructor of its own gets them all. If yours has one, take the same arguments
  and hand them to `parent::__construct()`; ask for anything more with `Cbx::get()` inside a method. The folder
  `Interim\` of earlier development builds is gone and was never in a release.

  | Service | Takes, besides what it had |
  |---|---|
  | `Journal\PendingQuestions` | `Tools\RuntimeApi` (whether two selections mean the same) |
  | `Replies\AnswerMatchers`, `Replies\RuleClaimChecks` | `Briefing\ProductStructure`, `Briefing\RuleSentences` |
  | `Replies\CodeChecks` | `Briefing\ProductStructure` |
  | `Replies\ChoiceListChecks` | `Briefing\RuleSentences` |
  | `Tools\SelectionTools`, `Tools\CartLineTools`, `Tools\DealerTools` | `Journal\PendingQuestions` (was the visitor asked before) |
  | `Tools\SelectionPreviews` | `Briefing\RuleExplanations`, `Briefing\RuleSentences`, `Briefing\ProductStructure` |
  | `Tools\UnneededExtras` | `Briefing\RuleExplanations` |
  | `Tools\FinderTools` | `Finder\CatalogIndex`, `Finder\ProductSearch`, `Finder\ProductDetails`, `Knowledge\InformationSources`, `Knowledge\InformationReader`, `Settings\AdvisorAvailability` |
  | `Tools\StoreTools` | `Settings\AdvisorSettings`, `ToolSet\StoreToolDefinitions` |
  | `Briefing\ProductStructure`, `Briefing\RuleExplanations` | `Tools\RuntimeApi` |
  | `Briefing\TurnBriefing` | `Conversation\SelectionSnapshots` |
  | `Briefing\ConfiguratorBriefing`, `ToolSet\ToolDefinitions`, `ToolSet\SharedToolDefinitions` | `Settings\AdvisorSettings` |
  | `ToolSet\CartToolDefinitions` | `Tools\CartLines` |
  | `Finder\FinderBriefing` | `Settings\AdvisorSettings`, `Settings\AdvisorAvailability` |
- **Send nothing to a model yourself** from a replaced service: call `ModelTransport::send()`, never
  `ConfigboxAiGateway`. It is the one place the assistant's services send from, so a store's proxy or recorder
  there sees every request.
- A subclass of `ConfigboxChatAdvisorHelper` that overrides a method no longer changes what the assistant does: the
  services do not call the old class. Replace the service.

### Events: unchanged

| Event | Fired by |
|---|---|
| `onConfigboxChatAdvisorIsAvailable` | `Settings\AdvisorAvailability` |
| `onConfigboxGetChatAdvisorCorner` | `Panel\PanelPlacement` |
| `onConfigboxGetProductInformationSources`, `onConfigboxGetCatalogInformationSources` | `Knowledge\InformationSources` |
| `onConfigboxFilterCatalogIndexProductIds` | `Finder\CatalogIndex` |
| `onConfigboxGetCustomTools` | `ConfigboxCustomToolsHelper`, as before |
| `onConfigboxGetChatReviewLimits`, `onConfigboxChatReviewFailed` | the classes around the reviews that did not move, as before |

Names, arguments and what an observer may leave are as before. What differs for odd input and what was kept:
[Breaking changes of the service architecture](../customization/cbx_services_breaking_changes.md#bc-advisor).
