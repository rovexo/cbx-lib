---
description: "The cart screen for designers: its parts, the ways out of the cart per Commerce mode and price state, the PunchOut cart, every state and message, the phone bar, and the settings that change it."
---

# Cart

The cart lists what the shopper configured and leads them on: to a checkout, a quote, a saved cart or
back to their purchasing system. On stores without Commerce the classic checkout opens on the same
page, under the lines. With Commerce the cart offers up to four ways on: **Checkout**, **Request a quote**,
**Save cart for later** and, for visitors, **Sign in**; each leads straight to its page or opens over the cart. US-3.1 to US-3.5.

| | |
|---|---|
| **View** | `cart` (templates `default`, `positions`, `lineissues`, `summary`, `cartbuttons`, `commerce2buttons`, `cartlinks`, `punchoutbuttons`, `phonebar`, `dialogs`, `emptycart`, `notfound`) |
| **Reached from** | The finish button "Add to cart" in the configurator, "Buy" on the product list or product page, the mini cart |
| **Leads to** | The classic checkout (same page), the Commerce checkout, the quote request, Save cart, or the purchasing system: see the [cart's exits](#the-ways-out) |
| **Exists when** | Always, except on Magento, where Magento runs the cart |
| **Look** | Storefront design: `storefront.css` components, layout in `cart.css` |
| **Templates** | `views/cart/tmpl/default.php` (the page), `positions.php` (lines), `summary.php` (totals; includes `nototal.php` where a product hides its price), `cartbuttons.php` (all ways out; includes `commerce2buttons.php`, the Commerce buttons, and `cartlinks.php`, the quiet links under them), `punchoutbuttons.php`, `phonebar.php`, `dialogs.php`, `emptycart.php`, `notfound.php`, `refresh.php` (lines, summary, exits and phone bar after a quantity change), `metadata.php` (GA data); view class `views/cart/view.html.php` |
| **Root element** | `div.cb-content.kenedo-view.view-cart` > `.cb-cart-layout`: `.cb-cart-lines` (`.cb-cart-positions` > `.cb-card.cb-cart-line[data-position-id]`), `.cb-cart-summary-card` (`.wrapper-cart-summary`, `.cb-cart-actions`), `.wrapper-checkout-view` (the classic checkout is loaded here), phone bar `.cb-cart-phonebar`. States: `.is-checking-out` on the view, `.is-busy` on buttons |
| **Styles** | `assets/css/storefront.css` (tokens, `cb-*` components), `assets/css/cart.css`, `assets/css/checkout.css` (for the checkout in the same page); `chatadvisor.css` when the advisor is on |
| **Scripts** | Once: `configbox/cart::initCartPage` (`assets/javascript/cart.js`, also binds `initLinkTasks`), `configbox/disclosure::initOnce`, `configbox/saveorder::initSaveCartDialog` (the group may save carts); each: `configbox/cart::initCartPageEach`, `configbox/chatadvisor::initPanel` (advisor on). Conversion events: `data-cb-tracking` on the wrapper, read by `configbox/tracking` ([Conversion tracking](../com_configbox_conversion_tracking.md)) |
| **Requests** | Page: `option=com_configbox&view=cart` (optional `cart_id`); XHR to `controller=cart`: `setCartPositionQuantity`, `reloadCartSummary` (`part=lines`), `removePosition`, `editPosition`, `copyPosition`, `checkoutCart` (answers `checkoutViewUrl`, `view=checkout&order_id=<id>&output_mode=view_only`, loaded into `.wrapper-checkout-view`); exits `view=rfq` (`/en/cart/request-quote`), `view=saveorder` ([`/en/cart/save`](step-addresses.md)) (the page; with JavaScript the dialog: `controller=saveorder&task=getSaveDialog`, then `saveOrder`), with Commerce `view=commerce2checkout` ([`/en/checkout`](step-addresses.md)) and `view=commerce2exit&for=quote` ([`/en/cart/quote`](step-addresses.md)) |
| **Data** | `$this->cart` (`ConfigboxCartData` from `ConfigboxModelCart::getCartDetails()`) with its lines; with Commerce on, `$this->commerceFigures` and the tax rows. See [Data](#data) |
| **Texts** | `CART_*` (e.g. `CART_REQUEST_QUOTE`, `CART_SAVE_FOR_LATER`), `QUANTITY_*`, `PUNCHOUT_*`, `DIALOG_*`; some keys are the English text (`KText::_('Checkout')`). Override in `language_overrides/<tag>/overrides.ini` |

## Questions for this screen

Ask these after the [nine questions](../com_configbox_storefront_design.md#1-questions-to-ask-before-designing-a-screen)
about the store. If nobody answers, use the defaults in brackets.

1. Which **ways out** does this visitor get? They follow from the Commerce mode, the customer group and the
   price state. *(Commerce off: **Checkout**, **Request a quote** and **Save cart for later**)*
2. How many lines, and how many selections per line before "Show all"? *(two lines)*
3. Can the quantity be changed in the cart (the product needs a quantity question that allows it)? *(yes)*
4. Does the cart show delivery, a discount, or no tax (a VAT number that shifts the liability)?
   *(delivery, no discount, normal tax)*
5. Is the cart changing or copying a **quote**? *(no)*
6. Did the visitor come from a company's **purchasing system** (PunchOut)? *(no)*
7. Is there a list for **Add another product**? *(yes)*

The wording of this screen, text by text: [Default texts](texts/cart.md).

## What it looks like

Pictures of the next CBX 4 release, taken in a demo store before it was final, in light and dark (the docs show the one that matches your reading theme). They show one variant each; the text below covers the others.

![The cart on a wide screen: a line card with picture, title, price, answer chips, "All selections and prices", the quantity stepper and Change, Copy, Remove; on the right the summary card with net price, tax, payable amount and the way on (a picture from before the cart had Checkout, Request a quote, Save cart and Sign in of its own); the product advisor's round button in the bottom-right corner.](img/cart-1440.webp)

*The cart · wide screen, 1440 px*

![The cart on a phone: the line card stacked, and the phone bar fixed at the bottom with the amount and the button; above it the back-to-top button and the advisor's round corner button.](img/cart-390.webp)

*The cart · phone, 390 px wide*

## What is on it

On a wide screen, top to bottom and left to right:

1. **Title**: the host menu item's page title, else "Cart".
2. **Quote note**, only when the cart amends or copies a quote (`cb-notice`).
3. **The lines** (`section.cb-cart-lines`), one `cb-card` per product:
   - the picture in a 4:3 box (hidden when the product has none);
   - the title and the line price (a second price column for recurring prices);
   - the selections as chips, as many as **Selections shown before 'Show all'** allows;
   - "All selections and prices", a disclosure that opens a `cb-summary-table` of every answer;
   - the foot: the quantity stepper (`cb-stepper`) and the actions Change, Copy and Remove.
4. **Add another product**, a link under the lines.
5. **The summary card** on the right (`cb-summary-card`): "Summary", the figures (net, discount,
   delivery, payment, tax, payable amount), hints, the prices-on-request note, and **the exits**.
6. **The checkout**, opening under the lines once the shopper chooses Checkout (Commerce off). See
   [Classic checkout](classic-checkout.md).

## Interactions

What each control does, what the shopper sees while it works, and where they end up. Nothing on
the cart reloads the page except leaving it.

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **−** / **+** on the stepper | The number changes at once; it is stored 0.45 s after the last click, so quick clicks make one request | The line's price and the summary dim (`aria-busy`) until the new figures replace them in place; − is disabled at 1, + at the line's maximum | Focus stays on the button; a refused quantity jumps back and the line says why: "Enter a whole number between 1 and %s." | Same |
| Typing a quantity | Stored when the field is left or Enter is pressed; ↑ and ↓ step it | As above | As above | Numeric keypad (`inputmode=numeric`) |
| **All selections and prices** | A disclosure opens the full table of answers and prices under the chips | `aria-expanded` on the button | Stays open until closed | Table scrolls sideways if needed |
| **Change** | Asks the server to reopen the line, then loads the configurator with it | The link is busy until the configurator loads | The [configurator](configurator.md), on the line's configuration; finishing updates this line instead of adding one | Same |
| **Copy** | Copies the line, then loads the configurator with the copy | Busy, as Change | The [configurator](configurator.md), on the copy; it becomes a new line | Same |
| **Remove** | The line gives way at once to "%s removed." with **Undo**; the removal is sent after 5 s, or sooner when the shopper does anything that leaves the page | The summary dims until the figures without the line are in | Pressed with the keyboard, the focus moves to **Undo** and the 5 s wait while it is there (also while the pointer is on Undo); pressed with a pointer, the message has the focus. Undo brings the line back and focuses its Remove | Same |
| **Checkout** (classic) | Opens the [classic checkout](classic-checkout.md) under the lines, without leaving the page | The button is busy; a skeleton holds the checkout's place | The page scrolls to the checkout and its first heading takes the focus. The tab title becomes "Checkout" and a history entry is added, so Back closes it. The exits, the advisor and the line actions fade out of use. | The phone bar hides |
| **Request a quote** (classic) | Loads the quote request page | Normal link | [The classic quote request](classic-quotes-and-account.md#the-classic-quote-request) | Same |
| **Save cart for later** | Opens the dialog "Save your cart" over the cart ([Save cart in a dialog](#save-cart-in-a-dialog)); the link is dimmed while it loads | The dialog's states, below | Stays on the cart; without JavaScript, or with a modifier key, the save page (`saveorder`) in [Sign-in, classic account and classic quotes](classic-quotes-and-account.md#the-classic-quote-request) | The dialog fills the screen |
| **Checkout** (Commerce) | Opens the Commerce checkout. Somebody who orders for customers (a sales partner's person, store staff) says first who it is for | Normal link | [The Commerce checkout](checkout-and-quotes.md#the-commerce-checkout), or ["Who is this for?"](checkout-and-quotes.md#checkout--quotes) | Same |
| **Request a quote** (Commerce) | Opens the quote request, for people who act for customers with "Who is this for?" | Normal link | [The quote request](checkout-and-quotes.md#checkout--quotes) | Same |
| **Sign in** (visitors) | Opens the store's sign-in over the cart | The link is busy until the dialog stands | The same cart, loaded again as the account; a notice says so where the total changed. Without JavaScript the sign-in page, and back | Same |
| **Transfer cart to purchasing system** | Sends the cart back to the buyer's system | A bare "being transferred" page | The purchasing system; refusals stay in the shop with their reason | No phone bar |
| **Add another product** / **Continue Shopping** | Loads the product list set in the settings | Normal link | [Product list](product-list.md) | Same |
| **Product advisor** (floating button) | Opens the chat window beside the cart | Not shown until its script has loaded | [The product advisor](configurator.md#the-product-advisor) | Same |
| The phone bar's button | The same as the summary's first button | As that button | As that button | Only below 768px, while the summary's buttons are out of view |

Anything that leaves the page while a removal still waits first sends the removal, then carries
on; if the server refuses it, the line comes back and a dialog says why. Errors from the server open
the dialog "That did not work" with **OK**; the focus returns where it was.

## How it connects

| Direction | Screen | When |
|---|---|---|
| From | [Configurator](configurator.md#the-finish-buttons), **Add to cart** | Every finish variant but quote-only partners |
| From | [Product list](product-list.md) and [product page](product-page.md), **Buy** / **Buy as shown** | The product can be bought without configuring; a missing choice sends the shopper to the configurator instead |
| From | The [mini cart](#the-mini-cart-and-the-currency-switch), **To cart** | Wherever the host places it |
| From | The [payment result page](classic-checkout.md#the-payment-result-page), a failed, cancelled or expired payment | The cart reopens with its checkout |
| To | [Configurator](configurator.md) | **Change**, **Copy** |
| To | [Classic checkout](classic-checkout.md) (same page) | `cart-exits-classic` |
| To | [The classic quote request](classic-quotes-and-account.md#the-classic-quote-request), the save page | `cart-exits-classic`, by customer group |
| To | [The Commerce checkout](checkout-and-quotes.md#the-commerce-checkout) | **Checkout** in `cart-exits-commerce`; a sales partner's person says who it is for first |
| To | [The quote request](checkout-and-quotes.md#checkout--quotes) | **Request a quote** in `cart-exits-commerce`, `cart-exits-on-request` |
| To | [Saved carts](customer-area.md#saved-carts) | From the dialog, once a cart is saved |
| From | [Saved carts](customer-area.md#saved-carts) | **Open in cart** |
| To | The purchasing system | `cart-exits-punchout` |
| To | [Product list](product-list.md) | **Add another product**, **Continue Shopping** |

<!-- FLOWS: generated by docs/internal/tools/storefront_flows.py -->
**In these flows:** [From product to order, by Commerce mode](flows.md#from-product-to-order-by-commerce-mode) · [Prices: shown, on request or hidden](flows.md#prices-shown-on-request-or-hidden) · [Finishing a configuration: which buttons, for whom](flows.md#finishing-a-configuration-which-buttons-for-whom) · [Leaving the cart](flows.md#leaving-the-cart) · [Requesting a quote and turning it into an order](flows.md#requesting-a-quote-and-turning-it-into-an-order) · [Purchasing systems and AI assistants](flows.md#purchasing-systems-and-ai-assistants)
<!-- /FLOWS -->

## Variants

| Variant | When | What changes |
|---|---|---|
| `cart-exits-*` | [The ways out](#the-ways-out) | The buttons in the summary |
| `prices-shown` / `-on-request` / `-hidden` | [Price state](../../functional/com_configbox_storefront_screens.md#12-price-state-shown-on-request-or-hidden) | Line prices, details, summary and the phone's total bar; with prices on request the note "Prices on request – you receive them with your quote." |
| `tax-b2c` / `tax-b2b` | [Net or gross](../../functional/com_configbox_storefront_screens.md#14-net-or-gross) | Gross with the tax it includes, or net with the tax added on top. The cart's customer group counts. |
| `commerce-figures` | Commerce on and prices shown | The summary is taxed for the customer's default address, with "Tax may change with your address." |
| `editable` / `locked` | The cart's status allows editing | Change, Copy, Remove and the stepper. The stepper also needs a quantity question that allows it; otherwise the quantity is plain text. |
| `no-shipping` | **Disable Shipping** | No delivery line |
| `quote-amend` | The cart changes or copies a quote | "This cart amends quote %s. Asking for a quote sends it to the store again as revision %s." or "This cart is based on quote %s. Asking for a quote raises a new quote." |
| `reverse-charge` | The customer's VAT number makes the order tax-exempt | "No tax is charged. The tax liability is shifted to the recipient of the supply." and "Customer VAT IN: %s" |
| `punchout` | A purchasing-system visit | [The PunchOut cart](#the-punchout-cart) |

## The ways out

| Variant | When | Buttons in the summary |
|---|---|---|
| `cart-exits-classic` | Commerce off | **Checkout**, **Request a quote** and **Save cart for later**, each only where the customer group allows it (**Enable checkout**, **Enable Quotation Request**, **Enable Save Order**). No Checkout where the cart's prices are hidden (see `cart-no-total`, `cart-no-prices`). The first one shown is the main button. |
| `cart-exits-commerce` | Commerce on (evaluation or live; since 23 December 2026 the cart never shows the classic buttons beside Commerce's) | **Checkout** (the main button) and **Request a quote**, each only where the customer may; **Request a quote** is the main button where there is no Checkout. Under them as quiet links **Save cart for later** (**Enable Save Order**) and, for a visitor, "Already have an account? **Sign in**". A visitor gets what the default customer group may do. The phone bar has the main button only. |
| `cart-exits-none` | The same, or Commerce off and the cart's prices are hidden, and the customer may neither order nor request a quote | No button and no phone bar; a notice instead: "Your account can't order or request quotes online. Please contact us." (or the store's own reason). A guest reads "You can't order or request quotes online without signing in. …" with the button **Sign in** (`.cb-cart-sign-in`). |
| `cart-no-total` | A product in the cart hides its price, the customer sees prices otherwise | In place of the figures, and in the phone bar over its button: "There is no total, because not every price is shown here. You receive it with your quote." (the last sentence only where a quote can be requested). Nobody checks such a cart out: the exit is **Request a quote**, with Commerce on the Commerce one. |
| `cart-no-prices` | The customer group sees no prices | No figures. Where a quote can be requested: "Prices on request – you receive them with your quote." and **Request a quote**, no Checkout. Else no heading "Summary"; the box is read as "Cart actions" |
| `cart-exits-on-request` | Prices on request | No Checkout, classic or Commerce; **Request a quote** is the main button. Save cart stays if the group allows it. |
| `cart-exits-punchout` | A purchasing-system visit | Only **Transfer cart to purchasing system** |

With Commerce off, a group that has all three permissions off gets a cart with **no way forward**:
design for an empty action area.

**Who signs in.** A visitor orders and requests quotes without an account; they get one on the way. Where a store wants the
sign-in first (`onConfigboxCommerceGuestAllowed`), the buttons stay and open the sign-in over the cart
(`data-cb-sign-in-first`); then the shopper goes on to what they pressed. Signing in from the cart keeps the cart in front
of them, also where the account has an earlier one. Prices, taxes and ways out follow the account, and where the total
changed the cart says so (`.cb-cart-prices-changed`).

**To change the ways out** listen to `onConfigboxGetCartWaysOut(&$ways, $cart)`: take one away, rename it, reorder them or
add your own ([Events and observers](../com_configbox_events_and_observers.md#cart--checkout--order)). Who may order or ask for a quote is
decided before it, by `ConfigboxBuyingOptions`.

Flow: [Leaving the cart](flows.md#leaving-the-cart).

## The PunchOut cart

A buyer who came from their company's purchasing system sees the note "You came here from your
purchasing system. When the cart is as you want it, transfer it - the order is then placed from
there." and one button, **Transfer cart to purchasing system**. No phone bar, no "Add another
product". The refusals ("Your cart is empty, so there is nothing to transfer yet.", "A product in
your cart is not configured completely yet. Please finish it before you transfer the cart.") and
"Your cart is being transferred to your purchasing system ..." are bare pages with their own inline
style, outside the storefront design. Flow:
[Purchasing systems and AI assistants](flows.md#purchasing-systems-and-ai-assistants).

## The mini cart and the currency switch

Two small pieces a host places in its own module positions (US-3.4):

- **Mini cart** (`blockcart`): quantities and titles, "Total" and "Total Recurring Charges" while
  prices are shown, **To cart**; "There are no products in your cart." when empty.
- **Currency switch** (`blockcurrencies`): only with **Customers may switch currency in the
  storefront**, and a rate table with **Display conversion table**.

Both are older markup with no styles of their own, not yet in the storefront design.

## States and messages

| State | What the shopper sees |
|---|---|
| `cart-empty` | "You have no products in your cart." and **Continue Shopping** (only when **Product List for continue shopping** is set) |
| Resumed checkout | An empty cart whose order's payment failed, was cancelled or expired: a skeleton (`cb-skeleton`), then the checkout reopens |
| `cart-not-found` | "This cart does not exist." A signed-out visitor is sent to sign in first. |
| Line removed | The line gives way to "%s removed." with **Undo** (`role=status`; Undo takes the focus after a key press). The removal is sent after 5 seconds, which stand still while Undo has the focus or the pointer; the summary is dimmed meanwhile. |
| Quantity out of range | "Enter a whole number between 1 and %s." under the stepper (`cb-error-text`, announced). Its two lines are reserved, so nothing moves. The field has its valid quantity back and is not marked invalid. − and + are disabled at 1 and at the maximum. |
| Quantity fixed by the configuration | "The quantity of this item is set in its configuration. Please edit the item to change it." |
| Errors | A dialog "That did not work" with **OK** (`cb-dialog-alert`), for example "The checkout could not be opened. Please try again." or "A system error occurred. Please try again later." |
| Checkout open | The exits, the advisor and the prices-on-request note are hidden; the line actions fade to 45 %. |
| Advisor loading | The button is not shown until its script has run. |

Summary hints: "Delivery and payment are preselected; you can change both at checkout. Tax may change
with your address." (classic), its first sentence alone, or "Tax may change with your address."
(Commerce). With Commerce on, the summary names no classic delivery or payment method and adds none to the
total: the Commerce checkout asks for the payment itself, from its own methods. The summary the classic checkout
reloads (eval mode with the classic buttons) keeps them. The discount row is titled by the customer group's discount tier, else "Discount".

## Phone and tablet

- **Below 992px** everything is one column: the lines, then the summary, then the checkout. From
  992px the summary card sits on the right, 20 to 27.5rem wide, and stays in view while scrolling.
- **Below 768px** a total bar is fixed to the foot of the window. It slides in only while the
  summary's first button is out of view, is hidden while the checkout is open, keeps clear of the
  phone's home indicator, and has the advisor's button stand at its end (the row keeps room for it, as the
  configurator's price bar does); the host template's back-to-top button is hidden while it is there.
- **In a narrow bar** (320 px, or a theme with wide margins) the bar's button goes under the total at its
  full width, and a long label wraps. The bar's own width decides, not the window's.
- **Below 576px** the panel padding shrinks, the line picture goes full width, the title drops to
  2rem, the payable amount drops one size, and a long amount wraps under its label.

## Data

What the templates have to show, where it comes from, and its shape. Every cart template reads from
`$this`, the view object; `views/cart/view.html.php` declares each property with a doc comment, so
that file is the list of what a template can use.

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `cart` | The cart: its lines, the totals (net, tax, gross; regular and recurring), discount, delivery and payment, the taxes per rate, the customer and their customer group, whether the customer is tax-free | `ConfigboxModelCart::getCartDetails()` | `ConfigboxCartData` (`classes/datahelpers/ConfigboxCartData.php`) |
| `cart->positions` | One per line: product, quantity, weight, what was chosen, the line's prices and totals | the same | `ConfigboxCartPositionData[]`; each has `productData` (`ConfigboxProductData`) and `selections` (`ConfigboxCartPositionSelectionsData[]`), all in `classes/datahelpers/` |
| `commercePreview`, `commerceFigures`, `commerceTaxRows`, `commerceTaxBasis` | Commerce on and prices shown: the totals the quote or order made from this cart would get, for the customer's default address; the tax rows (`{rate, amount}`); which address the tax is for. `null` or empty otherwise | `ConfigboxConfiguratorApiHelper::commerceCartPreview()`, `Commerce2FreezeService` | Plain objects and arrays, described in the view class's doc comments; no class of their own |
| `positionImages`, `positionUrls`, `quantityMaximums` | Per line, keyed by the line's id: the picture's HTML, the Change, Copy and Remove addresses, the highest quantity allowed | the view class | Arrays keyed by `position->id` |
| `canCheckout`, `canRequestQuote`, `canEditOrder`, `displayPricing`, `showPricesOnRequest`, `showClassicCartButtons`, `primaryExit`, `inPunchout`, `showAdvisor`, `deliveryIsDisabled` | Which exits and prices the page shows (see [Variants](#variants)) | permissions (`ConfigboxPermissionHelper`), settings, the Commerce mode | Booleans; `primaryExit` names the exit drawn as the main button |
| `url…` (`urlCheckout`, `urlGetQuotation`, `urlSaveOrder`, `urlContinueShopping`, `urlCartSummary`, …) | The addresses of the exits and of the requests the script sends | the view class (`KLink::getRoute()`) | Strings |
| `pageHeading`, `quoteNote`, `cartNotFound`, `resumeCheckoutUrl` | The heading, the note under the quote exit, the not-found state, a checkout to go back to | settings, the view class | Strings and booleans |

The cart and its lines are not property-driven models (`ConfigboxModelCart` and
`ConfigboxModelCartPosition` define no properties), so there is no generated record class or API
schema for them; the data classes above are the shape. `ConfigboxProductData` is a data class too; the product's stored record has a generated shape,
`generated/records/read/product.php` (see [Type generation](../../technical/com_configbox_type_generation.md)).
The same cart as a customer's AI agent reads it: [`cbx_shop_get_cart`](../../technical/reference/storefront-mcp/cbx_shop_get_cart.md).

To give a template more to show, override the view class or the model as
[Controllers & models](../com_configbox_overriding_controllers_and_models.md) describes, and read the
added value from `$this` in your template override.

## Save cart in a dialog

"Save cart for later" opens the dialog "Save your cart" over the cart, in the storefront's dialog look. The server
renders it (`saveorder/getSaveDialog`, with the page's guards: the cart is the visitor's, and the customer group has
**Enable Save Order**) and decides its state; `assets/javascript/saveorder.js` drives it. It is a Bootstrap 5 modal at
the end of the page in a `.cb-content` of its own, so it works on a host's page outside ConfigBox's views.

| State | Shown when | What it shows |
|---|---|---|
| `save-dialog-form` | A guest, or somebody signed in whose account misses a field the Save Order form asks for | The lead (what saving does), for a guest "Already have an account? **Sign in**", the customer form of Save Order (fields and required ones as **Customer Fields** › Save Order say, in the storefront's field style). Where it asks for no address it is headed "Your details" and starts with the e-mail address, **Cancel** and **Save cart** |
| `save-dialog-errors` | Save cart with a field missing or refused | The message under each field, the first one has the focus; nothing typed is lost. The server's refusals stand at their field too; what is about no field stands above the buttons. An e-mail address that has an account opens the sign-in in the same dialog, with a sentence that says so (`.cb-save-cart-account-exists`) |
| `save-dialog-sign-in` | **Sign in** in the dialog | The store's sign-in card in place of the form, with the e-mail typed into the form; **Back to the form**. Once signed in, the dialog loads again for the person: their address in the form, and what was typed or chosen (selects, the newsletter choice, "Same as billing") in the fields their account leaves empty or at the form's default - or, with everything there, it saves at once |
| `save-dialog-saving` | Signed in, and the account has everything the form asks for | No form: "Saving your cart..." while it saves |
| `save-dialog-saved` | Saved | "Your cart is saved" and where it is found again ([Saved carts](customer-area.md#saved-carts) in the customer or partner area; with Commerce off the account's list of orders); **Back to the cart** and the way to the list. A visitor got an account and is signed in; the cart loads again when the dialog closes, since prices and ways out follow the account |

Saving is the page's: `saveorder/saveOrder` stores the address, sets up and signs in the account of a guest (the
e-mail with the link to choose a password goes out, as after a visitor's order) and **copies** the cart: the saved cart is an
order record with status 8 on a cart of its own, so it stays as saved whatever happens to the live one. Opening it
makes another copy (`ConfigboxSavedCarts`). Escape and Cancel close
the dialog, a click beside it does not (what was typed stays); the focus starts in the first field (on "Your cart is
saved" once saved), stays inside, and goes back to the link. On a phone the dialog fills the screen and its content
scrolls between the title and the buttons.

**To change it** (customization folder, nothing in core):

| What | How |
|---|---|
| A part of the dialog | Override one of `views/saveorder/tmpl/`: `dialog.php` (the shell: title, panels), `dialog_form.php` (the form panel), `intro.php` (the lead - also on the page), `dialog_sign_in_prompt.php`, `dialog_saving.php`, `dialog_saved.php`, `dialog_buttons.php`. Data on `$this`: `cartId`, `isSignedIn`, `saveAtOnce`, `customerFormHtml` (the customer form, rendered without its own sign-in line), `urlAccount`, `urlCart` |
| The form's fields | **Customer Fields** (show / require for Save Order); a store's own customer fields through `model_property_customization/customers.php` show in the form like the stock ones |
| Looks | `custom.css` with the classes `.cb-save-cart-dialog`, `.cb-save-cart-panel` (`[data-save-cart-panel="form|sign-in|saving|saved"]`), `.cb-save-cart-lead`, `.cb-save-cart-sign-in`, `.cb-save-cart-saving`, `.cb-save-cart-saved`, `.cb-save-cart-actions`, and the storefront tokens |
| Texts | `SAVE_CART_*` in `overrides.ini` (title, leads, buttons, the saved message), `SAVED_CART_*` for the list |
| A button of your own | Any element with `data-cb-save-cart` and `data-cart-id` opens the dialog (a link keeps its address for a browser without JavaScript) |
| React to a saved cart | The native event `cbCartSaved` bubbles to `document`; `detail`: `cartId`, `accountUrl`. Server side: `onConfigBoxAfterSaveCart` (`$orderId, $cartId, $customerId`; `$cartId` is the live cart, the record's `cart_id` the saved copy) once the saved cart is written, and `onCustomerRegistration` when a guest got an account ([Events and observers](../com_configbox_events_and_observers.md)) |
| What saving does | Override the controller `saveorder` ([Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md)): `getSaveDialog()`, `saveOrder()`, the guards in `getRefusal()`; the view's `prepareDialog()` and `hasCompleteCustomerData()` are protected or public, not private |

What cannot be changed from the customization folder: the dialog's steps themselves (form, sign-in, saving, saved) and
their order live in `saveorder.js`; a store changes what each step shows, not that they exist. The sign-in card in
the dialog is the store's sign-in card (`user/loginform.php`), changed there for every place it shows.

## Technical details

Where a coding agent looks:

- Change the markup: [Overriding views and templates](../com_configbox_overriding_views_and_templates.md), with the templates in the table above.
- Restyle: [the design guide](../com_configbox_storefront_design.md) for tokens and component classes, [Assets and AMD](../com_configbox_assets_and_amd.md) for `custom.css`.
- Add behaviour: [Assets and AMD](../com_configbox_assets_and_amd.md) for your own modules and `cbViewInjected`; server-side reactions in [Events and observers](../com_configbox_events_and_observers.md).
- Change a text: [Language overrides](../com_configbox_language_overrides.md), with the keys above.
- Change who may do what: `ConfigboxBuyingOptions` decides about the exits and their words; step in with `onConfigBoxGetOrderBlocker` and `onConfigBoxGetQuoteBlocker`, and for hidden prices in the classic cart with `onConfigBoxCartNeedsStorePrice` ([Events and observers](../com_configbox_events_and_observers.md)). Templates read `$this->buyingOptions`, `$this->blockedMessage`, `$this->noTotalSentence`, `$this->showSummaryHeading`.
- Change what a request does: [Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md) (controller `cart`).
- What the screen is for: [US-3.1 to US-3.5](../../functional/com_configbox_user_stories.md#epic-3--cart); what decides its variants: [the ways out of the cart](../../functional/com_configbox_storefront_screens.md#3-the-ways-out-of-the-cart).

- Hooks the script needs, keep them in an override: `.cb-cart-line[data-position-id]`, `.cb-cart-quantity` with `.trigger-step-down` / `.trigger-step-up` inside `.cb-cart-stepper`, `[data-cart-swap]` (parts replaced after a quantity change), `.trigger-checkout-cart`, `.trigger-undo-remove`, `.wrapper-checkout-view`. Remove, Change and Copy are matched by the task in their form action or link (`task=removeCartPosition`, `editCartPosition`, `copyCartPosition`), not by class.
- Exit buttons carry stable hook classes: `.button-checkout`, `.button-get-quotation`, `.button-save-order`, `.button-commerce2-checkout-direct`, `.button-commerce2-quote-direct` (in evaluation beside the classic buttons `.button-commerce2-checkout-preview`, `.button-commerce2-quote-preview`), `.cb-cart-sign-in-link[data-cb-cart-sign-in]`, `.button-punchout-return`, `.button-continue-shopping`. Save cart also needs `data-cb-save-cart` and `data-cart-id` to open its dialog.
- The phone bar is `.cb-pricebar.cb-cart-phonebar` with `data-cb-obstruction` (counts as a pinned bar for scrolling).

### Changing one part

Copy only the part you change to `data/customization/templates/cart/<part>.php`. The others stay core's, and
they go on calling yours through `$this->renderView('<part>')`.

| Part | What it needs on `$this` |
|---|---|
| `phonebar` | `$this->primaryExit`: `label` (the summary's full label), `barLabel` (the short one for the bar), `href`, `hook` (the class of the summary's button, for `data-exit`); `$this->totalPayable`; `$this->displayPricing`. Keep `.cb-cart-phonebar`, `.cb-cart-phonebar-exit[data-exit]` and `data-cb-obstruction`. Not rendered when there is no exit |
| `positions` | `$this->cart->positions`, and `$this->shownPrices[<position id>]` for the prices a line may show (`regular`, `recurring`, `questions`, `questionsRecurring`). Keep `.cb-cart-quantity-error` after the stepper (empty, `aria-live`, named in the field's `aria-describedby`): the refusal is written there |
| `commerce2buttons`, `cartlinks` | `$this->waysOut`: one entry per way, `kind` `button` or `link`, with `label`, `barLabel`, `href`, `cssClass`, `icon`, `attributes` and for a link `lead`. Keep the attributes: they open the dialogs |
| `lineissues` (from CBX 4.1) | `$this->lineIssues`: what of this line cannot be ordered any more, such as a date outside its limits by now (`ConfigboxCheckoutIssues::getForCart()`, with `urlChange`, the way to the question - `''` for a product that is switched off, which can only be removed; `ConfigboxCheckoutIssues::describe()` puts one in words). `positions` shows it only for a line that has some. The refusal is on the server, whatever the template shows |
| `summary`, `cartbuttons`, `dialogs` | as in the templates table at the top of this page; the figures come from `$this->cart`, shown only with `$this->displayPricing` / `$this->displayRecurringPricing` |

Styling: the actions of a line are `.cb-cart-line-actions` (no underline at rest, underlined under the pointer
and with the focus), the message is `.cb-cart-quantity-error`. Texts: `CART_PHONEBAR_CHECKOUT` is the bar's short
label, `QUANTITY_*` the messages. The summary's first exit comes from `ConfigboxViewCart::getPrimaryExit()`
(`protected`).

### The tax, and what must stay as it is

The tax is worked out on a line's whole quantity and rounded once, in the cart, the classic order and the
Commerce documents alike ([Tax treatment](../../technical/com_configbox_tax_treatment.md#the-rounding-one-tax-per-line)).
A template prints finished figures; it never calculates one.

| You want | Use |
|---|---|
| Another rate for a place or a product | The rates in the back office (tax classes, countries, states, counties, cities), the tax class of the product |
| Another price before the tax | `onConfigBoxCartProcessingBeforeDiscounts(&$cartDetails)`. The classic order works its figures out again from its stored net prices: do the same in `onConfigBoxLoadOrderRecordBeforeDiscounts(&$record)`, otherwise cart and order differ |
| Other delivery or payment fees, or their tax | `onConfigboxGetDeliveryOptions`, `onConfigboxGetPaymentOptions` ([events](../com_configbox_events_and_observers.md#pricing--tax--shipping--payment)) |
| Another way of rounding | A replacement of the whole class `ConfigboxDiscountSplit` (`lineTax()`, `overLines()`) in [`system_overrides/`](../com_configbox_system_overrides_and_boot_hooks.md#3-overriding-a-class-via-system_overrides). Every place asks it, so they keep agreeing |

Leave alone, because the figures would no longer fit the stored order and the amount paid:

- `#__cbcheckout_order_records.tax_rounding`: it says by which rule an order's tax is worked out on every load.
  Changing it changes the total of a placed order.
- A tax or total calculated in a template, or a figure changed in `onConfigBoxCartProcessingAfterPositions` only:
  the order does not know of it.
- `onConfigboxGetTaxRate` does not change what the customer pays.

The override paths per platform are in [Overriding views and templates](../com_configbox_overriding_views_and_templates.md); scripts in [Assets and AMD](../com_configbox_assets_and_amd.md).

## Settings that change it

| Setting | Where | Effect |
|---|---|---|
| **Enable checkout**, **Enable Quotation Request**, **Enable Save Order** | Customer group | Which classic exits show |
| **Enable price display in configurator and cart**, **Tax display mode** | Customer group | Price state, net or gross |
| Commerce mode, classic cart buttons | Commerce switch | Which exits show |
| **Pricing of new quotes** | Settings › Quotes | Prices on request |
| **Product List for continue shopping** | Settings › Checkout | "Add another product" and "Continue Shopping" |
| **Selections shown before 'Show all'** | Settings › Quote and order pages | Chips per line |
| **Disable Shipping** | Settings › Shipping | The delivery line |
| **Default Product Image** | Settings | The picture of a line whose product has none |
| **Customer Fields**, Save Order column | Customer Fields | What a visitor is asked to save a cart |
| Discount tiers ("For net order totals starting at", "Discount Percentage", "Title") | Customer group | The discount row |
| **Enable the configurator advisor**, **Corner of the product advisor** | Settings › AI Configurator Assistant | The floating [advisor button](configurator.md#the-product-advisor); not shown while the checkout is open |

## Easy to overlook

- Long product names wrap; a long chip is cut with an ellipsis and shows its full text on hover.
- A composite picture stacks its layers inside the 4:3 box.
- Recurring prices add a second price column, on the lines and in the summary.
- Copy and Remove are forms: design them as buttons that look like links (`cb-link`, `cb-link-quiet`).
- Opening the checkout changes the browser tab's title to "Checkout" and adds a history entry, so
  Back closes it.
- With Commerce off and every group permission off, the summary has no button at all.
