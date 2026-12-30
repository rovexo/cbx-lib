---
description: "The Commerce ways out of the cart for designers: the quote request, \"Who is this for?\" for sales partners, the customer picker, the one-page Commerce checkout with its order summary, the payment page, the address book, states, messages, phone layout and settings."
---

# Checkout & quotes, and the Commerce checkout

With Commerce on, the cart's **Checkout** opens the one-page **Commerce checkout** and **Request a quote** the quote
request. There is no page in between that asks which of the two: the view `commerce2exit` shows the one way the cart's
button named. Only somebody who acts for customers (a sales partner's person, store staff) stops there before the checkout
too, to say who the order is for. Where a payment provider needs it, the payment page follows. Visitors need no account
for either: they give their details, and get an account on the way.
US-4, US-6.1, US-6a.4.

| | |
|---|---|
| **Views** | `commerce2exit` (with `commerce2customerpicker`), `commerce2checkout`, `commerce2payment`, `commerce2addresses` |
| **Reached from** | **Checkout** and **Request a quote** in the [cart](cart.md#the-ways-out) (`cart-exits-commerce`, `cart-exits-on-request`) |
| **Leads to** | [The Commerce checkout](#the-commerce-checkout), then the payment provider, [the payment page](#the-payment-page) or [the order page](quote-and-order.md#the-order); [the quote page](quote-and-order.md#the-quote); the [partner area's Quotes](partner-area.md#quotes) after an order for a customer; [the address book](#the-address-book); back to the [cart](cart.md) |
| **Exists when** | Commerce is on. Visitors sign in first only where the store wants it (`onConfigboxCommerceGuestAllowed`). Not on Magento, where Magento checks out. |
| **Look** | Checkout & quotes, the Commerce checkout and the payment page: storefront design (`storefront.css`, `commerce2-checkout.css`; plus `commerce2-exit.css` and `payment.css` for the first and the last). The address book: older markup without styles, not yet in the storefront design. |
| **Templates** | `views/commerce2exit/tmpl/default.php` (Checkout & quotes) with its parts `whofor` ("Who is this for?"), `self`, `agent`, `addressfields`, `referencefields`, `cart`, and `views/commerce2customerpicker/tmpl/default.php` (the customer part's choice of a customer) for an agent; `views/commerce2checkout/tmpl/default.php` (one page) with `notice`, `shipping`, `billing`, `payment`, `review`, `sectionhead`, `savedaddresses`, `addressmissing`, `newaddress`, `summary` (order summary rail) and `summarylines`; `views/commerce2payment/tmpl/default.php` (payment page) with `message`, `cardfields`, `waiting`, `order`; `views/commerce2addresses/tmpl/default.php` (address book). Each can be [overridden alone](#what-a-store-can-change) |
| **Root element** | `div.cb-content.kenedo-view` plus `.view-commerce2exit.commerce2-exit-view`, `.view-commerce2checkout.commerce2-checkout-view`, `.view-commerce2payment.commerce2-payment-bridge-view`, `.view-commerce2addresses.commerce2-addresses-view`; checkout sections `section.cb-section.commerce2-section[data-section]` (`shipping`, `billing`, `payment`, `review`; all open, nothing folds), rail `.commerce2-summary-rail`, the one button `.button-commerce2-place-order` |
| **Styles** | Commerce checkout: `assets/css/storefront.css`, `assets/css/commerce2-checkout.css`, `tom-select.bootstrap5.css`; Checkout & quotes: the same plus `assets/css/commerce2-exit.css`; the payment page: the first two plus `assets/css/payment.css`; address book: none of its own |
| **Scripts** | Once: `configbox/commerce2exit::initExitPage` (also "Who is this for?" and the customer select), `configbox/commerce2checkout::initCheckoutPage`, `configbox/commerce2payment::initBridge` (reads the JSON in `#commerce2-payment-bridge-data`); the address book has none |
| **Requests** | Pages, by their [addresses](step-addresses.md): `/en/cart/quote` (`view=commerce2exit&for=quote`), `/en/cart/checkout` (`&for=checkout`, for people who act for customers), `/en/checkout` (`view=commerce2checkout`; a quote's `/en/checkout/quote/<id>`), `/en/checkout/payment/<order id>` (`view=commerce2payment`, after Place order), `/en/checkout/addresses` (`view=commerce2addresses&cart_id=`); the old `controller=…` addresses lead there; `commerce2checkout`: `placeOrder` (form post), `summary` (XHR, live figures); other tasks below |
| **Data** | `$this->cart` (`ConfigboxCartData` from `ConfigboxModelCart::getCartDetails()`); what the visitor may do here, `$this->mayOrder`, `$this->mayQuote`, `$this->blockedMessage`, from `ConfigboxBuyingOptions::forCart()` (the same answer as the cart's and the configurator's buttons), and `$this->noTotalSentence` (`getNoTotalSentence()`, printed by `self.php` and `agent.php`); the visitor's addresses (rows of the `address` model's table); the summary's `$this->figures` (from `Commerce2FreezeService`); for an agent `$this->customers` (`party` rows); the payment page's `$this->order` (a `sales-order` row). See [Data](#data) |
| **Texts** | `COMMERCE2_CHECKOUT_*`, `COMMERCE2_STORE_*`, `COMMERCE2_EXIT_*` (among them `COMMERCE2_EXIT_WHO_FOR`, `COMMERCE2_EXIT_FOR_CUSTOMER`, `COMMERCE2_EXIT_FOR_CUSTOMER_HINT`, `COMMERCE2_EXIT_FOR_YOURSELF`, `COMMERCE2_EXIT_FOR_YOURSELF_HINT`, `COMMERCE2_EXIT_CHANGE_CUSTOMER`, `COMMERCE2_EXIT_CUSTOMER_APPLYING`), `COMMERCE2_ADDRESS_*`, `COMMERCE2_PAYMENT_*`, `COMMERCE2_FIELD_*` in `language/<tag>/frontend.ini`; override in `language_overrides/<tag>/overrides.ini` |

## Questions for this screen

Ask these after the [nine questions](../com_configbox_storefront_design.md#1-questions-to-ask-before-designing-a-screen)
about the store. If nobody answers, use the defaults in brackets.

1. Who is here: a customer or company member buying for themselves, or a **sales partner** working for a
   customer? *(a customer)*
2. May the visitor **order directly**, **request a quote**, or both? *(both)*
3. Does a company member have a **limit** that turns an order into a quote that needs approval? *(no)*
4. Does a partner have to **name the customer**, and are there customers already? *(yes, some)*
5. Are there saved **addresses**, and is delivery to another address? *(one address, used for both)*
6. Which **payment methods** are offered, and does one need fields or another website? *(card and invoice)*

The wording of this screen, text by text: [Default texts](texts/checkout-and-quotes.md).

## What it looks like

Pictures taken in a demo store, in light and dark (the docs show the one that matches your reading theme). A signed-in customer with one saved address; the Commerce checkout is shown down to its billing section ("Review & place order" follows below it). The page "Checkout & quotes" has no picture yet.

![The Commerce checkout on a wide screen: Back to cart, the title "Checkout" with the badge "Secure checkout", section 1 "Shipping address" with the contact e-mail, the saved address chosen and "Add a new address", section 2 "Billing address" with "Billing address same as shipping"; on the right the order summary with the line, net total, VAT 19 %, total, "Tax for delivery to Linz, Austria." and "Your details are handled securely."](img/checkout-1440.webp)

*The Commerce checkout · wide screen, 1440 px*

![The Commerce checkout on a phone: Back to cart, title and badge, "Show order summary" folded with the total, then the shipping section with the saved address and the billing section.](img/checkout-390.webp)

*The Commerce checkout · phone, 390 px wide*

![The payment page on a wide screen: Back to checkout, the title "Complete your payment", the card "Card details" with the test card line, Card number, Expiry date and Security code as fields with their labels inside, and Pay with the amount; on the right "Your order" with the line, net total, VAT and total.](img/payment-page-1440.webp)

*The payment page (the demo card provider) · wide screen, 1440 px*

![The payment page on a phone: Back to checkout, the title, "Your order" shrunk to its total and standing first, then the card details with Pay.](img/payment-page-390.webp)

*The payment page · phone, 390 px wide*

## Checkout & quotes

Cards on the left (`commerce2-exit-card`), the cart beside them from 992px. The heading and the browser
tab name the way the cart's button named: "Request a quote", or "Checkout" for people who act for customers; the card
has no title of its own. **Back to cart** stands above the heading.

The former choice between the two is gone. Its addresses (`/en/cart/checkout-or-quote`, `controller=commerce2exit` without
`for`) lead to the cart where both ways are open, else to the one that is (`ConfigboxStepAddresses::getExitTarget()`).

| Variant | Visitor | Content |
|---|---|---|
| `exit-guest` | Visitors, for a quote | "Your details" with "Have an account? **Sign in**" on its title row, then their details: e-mail address, first and last name, company and phone (the last two optional), reference and note. **Sign in** switches the card to the [sign-in](#the-sign-in-in-your-details), and what was typed stays; an address that has an account gets a notice under the field with its own **Sign in**. Sending makes the account, signs the visitor in and sends the e-mail with the link to choose a password (view `commerce2guestdetails`) |
| `exit-self` | Customers and company members | The quote request with "A quote is non-binding. You accept it when you are ready.", billing and shipping address ("Manage addresses", or "You have no saved addresses yet. You can request the quote without one." with **Add an address**), "Your reference (optional)" and "Note (optional)" where the group allows quotes. With prices on request the quote card says so |
| `exit-for-customer` | Partner people and store staff | "Who is this for?" with **A customer** (chosen first) and **Yourself**, and only the chosen part below (see under the table). Opened with **Checkout** it offers the order only, with **Request a quote** the quote only. The customer part: one searchable select that binds the customer as soon as one is chosen, a chosen customer by name with **Change**, **Add a customer** with name, e-mail and "Withhold this customer's details" (folded; open when there are none yet), then reference, note, and **Create quote for customer** or **Create order for customer** (the latter only where the partner may order and its pricing is automatic), which waits until a customer is chosen ("Choose a customer above first."). **Yourself** holds the quote request of `exit-self`, or **Check out now** into the checkout. Somebody who acts for customers but may neither order nor ask for a quote for themselves gets the customer part alone, under the title *For a customer* |
| `exit-blocked` | Neither ordering nor quoting is allowed | No card: "Your account can't order or request quotes online. Please contact us." and **Back to cart** |

**Who is this for?** Somebody who can make the cart a quote or order for a customer *and* for themselves
(a sales partner's person who may also check out or ask for a quote, store staff) is asked first. Two large
choices, **A customer** ("A quote or order in your customer's name") and **Yourself** ("For your own
company"), a radio group under the heading "Who is this for?"; **A customer** is chosen to begin with. Only
the chosen part shows below: the customer part, or the cards of `exit-self` without a title of their own.
Switching needs no script: the stylesheet shows the part of the checked radio. The reference and the note are
in both parts, but only one part is on the screen, so what is typed in one is copied into the other and goes
along when the person switches. The radios are outside every form and never sent: each part's own button says
what is made.

**The customer part.** One searchable select of the agent's customers, "Choose a customer", the same select
as the configurator's quote dialog (a long list asks the server as the person types). Choosing a customer
binds the cart to them at once: the select is busy ("Choosing the customer…") and the page opens again with
the customer named. A chosen customer shows by name under "For customer", with **Change**, which opens the
same select. Below: **Add a customer** (folded; open where the agent has no customer yet, with "You have no
customers yet. Add one below." above it), then the reference, the note, **Create quote for customer** (the
main button) and **Create order for customer**. Both wait, with "Choose a customer above before creating a
quote or order.", until a customer is chosen.

**The cart** ("Your cart", "N items") lists each line with its picture and main selections, then the
figures for the addresses chosen. With prices hidden or on request it has the lines alone.
**Below 992px** it folds into one line with the total.

**Whose addresses.** A member of a company chooses from their own addresses, then from their company's under
"Your company's addresses" (a group in the two selects here, a second list with that heading in the
checkout). The default is the person's own, for somebody without one the company's. Members who are
suspended, and members of a company the store has not approved, get none of the company's.

An order above a company member's limit becomes a quote that waits for approval. The button that was
pressed shows it is busy, and no other button can be pressed meanwhile. Empty cart: "Your cart is
empty." with **Continue Shopping**, as on the empty cart page.

## The Commerce checkout

One page, two columns from 992px:

1. **Back to cart**, the title "Checkout" and a badge "Secure checkout" (`cb-badge-quiet`).
2. After a payment the customer left or that failed, a notice above the form: "You cancelled the payment.
   No money was taken." or "The payment did not go through. No money was taken." (`cb-notice`). The
   addresses and the method of that payment are chosen again.
3. Four numbered sections, five where the store offers delivery methods (`cb-section`), all open, one under the other - plain headings, no steps, no
   **Continue**:
   - **Shipping address**: contact e-mail, saved addresses as option rows ("Use a saved address",
     "Your company's addresses"), "Add a new address" (open from the start when there are none);
   - **Billing address**: "Billing address same as shipping";
   - **Delivery**, only where the store offers delivery methods: see [Delivery](#delivery) below;
   - **Payment**: one option row per payment provider;
   - **Review & place order**: Ship to and Bill to (a saved address as "Billing · Lagergasse 57, 8020 Graz", the country only where it is not the store's: the card's `data-review-text` from `getAddressReviewText()`, which a view class of the store's own can override), Payment - until filled the rows say where: "Enter in step 1" / "Enter in step 2", "Choose in step 3" (`reviewAddressNoneShipping`, `reviewAddressNoneBilling`, `reviewPaymentNone`, on `data-review-none`) - and, once a method is chosen, a note that changes with the provider
     ("You won't be charged now — this order is billed by invoice.", "Your order is placed once the
     payment has gone through." for a method that pays online, or "You pay with the method you chose
     once you place the order."), and the one button: **Place order** (busy "Placing your order…"), or
     for a method that pays online **Pay €119.00** with the total (busy "Opening the payment…").
4. **Order summary** on the right (`cb-summary-card`, stays in view while scrolling): "N items", the
   lines, subtotal, discount, net total, tax per rate, total, a tax-exempt note where it applies,
   and "Your details are handled securely."

### Delivery

With **Offer delivery methods in the checkout** on (**Settings → Shipping**), section 3 is **Delivery**, and Payment and Review are 4 and 5.
It lists the store's shipping methods and the live prices of its carriers for the delivery address, each with
its delivery time and price, pick-ups last. The chosen one is a row of the review and of the order summary, and is in the total.

- **No address yet:** a line asks for it. **While prices are asked for:** "Getting the delivery prices for your
  address…" with carriers, "Finding delivery options…" without. The section and the summary are asked for again
  whenever the address or the choice changes.
- **One method** is shown without a choice; the checkout of a quote shows the quote's delivery, fixed.
- **No method fits:** the section offers a quote request and the contact link, or the order can be placed and the
  store tells the cost later, as the store's rule says.

Parts: `deliverymethods` (the section), `deliverybody` (what is asked for again), `deliveryoption`, `deliverysingle`, `deliverypickup`,
`deliverynone`, `deliverylater`, `deliverygone`, `deliveryhint`, `deliverytotal` (the summary's row) and `reviewdelivery`. Hooks: `[data-cbx-delivery]`,
`input[name="delivery_option"]` and the event `cbxDeliveryChanged`. How to change the methods, prices and parts:
[Delivery methods in the checkout](../com_configbox_delivery_methods.md); a carrier of your own:
[Carriers and shipments](../cbx_carriers_and_shipments.md).

### Your details, errors and small screens

A visitor gets **Your details** above the sections (view `commerce2guestdetails`), with the
[sign-in](#the-sign-in-in-your-details) in the same card. A customer who is signed in gets "Signed in as **name** ·
e-mail" with **Sign out** at the top of the shipping section, above the saved addresses (part `signedin`).

Field errors under each field: "Enter your e-mail address.", "Enter a valid e-mail address, like
name@example.com.", "Enter the street and house number.", "Enter the postal code.", "Enter the
city.", "Choose the country." The state field shows only for countries with subdivisions.
"No payment methods are available right now. Please contact us to complete your order."
(`cb-notice`) when none is set up; "Your cart is empty — there's nothing to check
out." with **Continue Shopping**, as above.

**Below 992px** the summary is folded behind "Show order summary" with the total, above the
sections. **Below 576px** the cards lose their inset and field rows stack.

**No order before the payment.** With a method that pays online (any provider whose `isOffline()` is
false) **Pay** makes no order yet: the cart is frozen into a row that waits for its payment
(`awaiting_payment` = 1, a placeholder number `P-…`, `checkout_state` with the cart, a nonce and the cart's
fingerprint), hidden from every list, count, mail, API and export. The cart stays the cart. When the payment
goes through - the customer's return, the provider's webhook, the page's confirmation or a status check,
whichever comes first - that row becomes the order: it takes the next order number and the time, the cart is
closed (if it still holds what was paid for), and the mails and webhooks go out. Cancelled, failed or expired:
the customer is back in the checkout with the notice; no order, no mail, no number used up. Invoice and bank
transfer place the order at once, as before.

**On account, without paying first.** Anybody of an approved sales partner, and people who order for a company
account whose customer group has **Company accounts may order without paying first**, choose no method: the
Payment section says "On account - you receive an invoice." (`COMMERCE2_CHECKOUT_ON_ACCOUNT`), the review's row says
"On account" and its reassurance line under the rows is left out, and
**Place order** places the order at once, unpaid, with the amount due on the order page (and **Pay now** there
where a card method is offered). One place decides, `ConfigboxBuyingOptions::ordersOnAccount()`; the event
`onConfigboxCommerceOrderOnAccount` changes the answer per order. Private customers never order on account.

**Approvals come first on both paths.** Within a company member's limit: on account the order is placed at once;
paying first the payment is made and then the order exists. Above the limit nothing is paid and no order is
made: the cart becomes a quote that waits for an approver, as before. On account, the approval makes the order
(invoiced). Paying first there is still no order before the payment: the approval makes the quote **approved**,
the person who asked gets an e-mail that links into the quote's checkout, and the quote page and the lists offer
**Continue to checkout**. They pay there like for any quote; the amount is fixed, so nothing is approved twice
(`ConfigboxCommerce2Mandate::requesterChecksOut()`, which follows `ConfigboxBuyingOptions::ordersOnAccount()`). The
store's own approval of an AI agent's order works the same way (`ConfigboxAgentAccess::requesterChecksOut()`): paying
first, the customer is mailed the checkout link and the agent reads `checkoutUrl` on the quote. Should
its prices or tax change before it is ordered (a partner's customer prices, another customer), the approval is
withdrawn and the limits apply again - the store's approval of an agent's order as well, so the agent's next accept
waits for the store again (`Commerce2QuoteService::withdrawApproval()`).

**The checkout of a quote.** Accepting a quote (**Accept and check out** on the quote page, its link in the
quotes lists; the quote e-mails' "Open the quote" leads to the quote page) opens the same checkout for the quote: `view=commerce2checkout&quote_id=…` (`/en/checkout/quote/<id>`)
(`Commerce2QuoteService::checkoutLink()`). Above the sections a line names the quote: "Quote Q-000123, at the
quoted prices" and how long it is still valid ("3 days left", "Last day today"). The quote's lines and prices
are fixed - no repricing, no quantities to change; its discount, reference and cost centre go onto the order.
Its addresses are chosen at the start; another one may be picked, but an address that would tax the order
differently than the quote is refused ("This address is taxed differently from the quote, so its prices would
change…"). A quote that names no address (a partner's quote for a customer without one) was only taxed
provisionally: its tax follows the address chosen - VAT follows the destination. Its net prices and its discount
stay; in a store taxed by the EU rules the summary updates as the address changes, with the note "Tax for the chosen address"
(`.commerce2-summary-tax-basis`), and the order is taxed for that address as it is made, before anything is paid
(`Commerce2QuoteService::retaxForAddress()`, inside `Commerce2ConvertService::convert()`). The rules are those of any order:

- paying first: **Pay** freezes a copy of the quote that waits for its payment (as for a cart); the quote stays
  **open** and becomes accepted - converted, with its order - only when the payment went through. Cancelled or
  failed: back in the quote's checkout with the notice, the quote open and unchanged, and the quote page then
  offers **Continue to checkout**;
- on account (sales partners always; a company account whose group allows it): **Place order** makes the order
  at once and the quote is converted;
- a quote a partner made for its customer and that the customer accepts: **the customer's own group decides**,
  not the partner's;
- approvals: approving the quote is the approval; the checkout asks for none again (its net amount cannot change).
  A quote above the limit and not approved shows **Ask for approval** and waits, as before.

Leaving the checkout leaves the quote open; there is no half-accepted state. Until its validity date the quote
page and the quotes lists offer the checkout again, with the days left; after it the checkout is refused with
the quote's expired sentence and the quote offers only **Copy into a new quote**. Without a validity date the
quote stays open. A shop that runs its own checkout (Magento, WooCommerce) keeps accepting into its cart.

A row that never got paid is dropped after
`provisional_order_retention_days` (Commerce settings, default 7) by the store's housekeeping; one with a
payment that is paid or pending never is.

### The sign-in in "Your details"

The same card on the checkout, the quote request and the configurator's dialog "Add to a quote" (view
`commerce2guestdetails`):

1. **Your details**, and on the title row the quiet line "Have an account? **Sign in**". Without JavaScript it is a link
   to the sign-in page, which leads back. With it, it switches the card.
2. **Sign in**: the title says "Sign in", the details are hidden (kept as typed) and the card shows the lead "Use your
   saved addresses and your prices. Your cart stays as it is.", the e-mail address (the one typed as a guest, carried
   over), the password with "Forgot your password?" on its label row and the eye, **Sign in** across the card, "or",
   **Sign in with a passkey** where the platform has passkeys, and "No account? **Continue as a guest**", which switches
   back.
3. A wrong password: the card's own alert says so, and the password is emptied and marked "Enter your password again.".
4. The second step, when the account has one: the title "Confirm it is you", the account's address, the code of the
   authenticator app (`autocomplete="one-time-code"`, `inputmode="numeric"`), **Confirm and sign in**, then **Use a
   passkey instead** and **Use a backup code instead** where the account has them, the help line and **Back to sign
   in**. An account whose only factors the platform checks on its own page (Joomla's MFA methods other than the
   authenticator app) gets **Continue to confirm** in place of the code field, and that page.
5. An address typed as a guest that has an account gets a notice under the field once it is left: "This address has
   an account. Sign in to use your saved addresses and prices." with **Sign in** (part `accountnotice`, read out
   politely). **Sign in** switches the card with that address and the lead "There is already a customer account with
   this e-mail address..."; "Use another e-mail address" leads back to an empty address field. The visitor may carry on
   with the details instead; the order or quote itself is refused for that address and opens the sign-in.
6. Signed in, the page opens again as the customer's: saved addresses, their prices, the same cart, what was typed.

**For password managers** the sign-in is a form of its own, in the page from the start and only hidden: a visible
`<input type="email" name="email" autocomplete="username webauthn">`, `<input type="password"
autocomplete="current-password">` and a real `<button type="submit">`, in a `<form method="post" action>` to
`user/loginUser`. A form cannot stand in another form, so the forms (sign-in, second step, the two of a forgotten
password) are printed **after** the page's form (part `signinforms`) and hold nothing but the form token. The fields in
the card name them with the HTML attribute `form="<id>"`, so `form.elements` of the sign-in holds e-mail and password
one after the other; each part of the card that holds such fields carries `data-form-part="<id>"`. `configbox/loginForm`
still sends the form over XHR. The guest address stays `autocomplete="email"`. A store's override of a host template
(`commerce2checkout/default.php`, `commerce2exit/self.php`, `commerce2partner/quotedialog.php`) must keep printing the
forms after its form (`$this->guestSignInFormsHtml`, `$this->dialogGuestSignInFormsHtml`); without them the line stays
the link to the sign-in page.

## The payment page

After **Pay** (or **Place order** for an order that is already placed), where the provider takes the card on the shop's own page. Two columns as in the
checkout: the card form left, the order (lines, net, VAT, total) right. **Below 992px** the order
shrinks to its number and total and stands first. "Back to your order" on top leaves the page and
cancels nothing. For a payment from the checkout (no order yet) the order is headed "Your order" and the link
says "Back to checkout": it cancels the payment attempt and goes back to the checkout with the notice.

| State | What the shopper sees |
|---|---|
| The form | "Card details": card number, expiry date, security code, and **Pay %s** with the amount. Each label stands inside its 56px field and moves up, at 12px, with focus or a value; "MM/YY" shows on focus only. The two short fields share a row while both labels fit, else they stack |
| Not ready yet | **Pay %s** is disabled and paler, at its full size, until the page's script (or the provider's fields) are ready |
| A wrong field | Red frame and label, and a line under the field: "Enter all digits of the card number.", "Enter month and year, for example 08/29.", "This date has passed.", "Enter the 3 or 4 digits of the security code." The first wrong field has the focus |
| Checking | "Checking your card…" in the button |
| The bank's check | A second card, "Confirm with your bank", with the bank's frame (3-D Secure) |
| Declined | "The card was declined." above the fields, with the provider's reason or "No money was taken. Check the details or use another card." |
| Not started | "The payment could not be started." **Pay** stays disabled |
| Waiting | A card with a spinner, "We are waiting for the payment to be confirmed", instead of the form |
| No answer | "We do not know yet whether the payment went through" and "Please do not pay again…". The page keeps asking, and goes to the order or says that the card was declined |
| Late | After about two minutes: "This takes longer than usual. You may close this page…" |

"No money was taken" stands only where the provider said so, or where the payment could not be started at all. "Your card details go straight to the
payment provider." stands only under fields the provider draws itself. The line with the test card numbers
shows only while the provider says that payments are simulated (`isTestMode()`). An order that is paid already leads to its order page.

**Whose fields.** The shop draws the fields of the test providers and of Braintree. Stripe draws its own, in
frames: CSS does not reach them. They get the storefront's colours and radius, floating labels, light and
dark, and the page's language through its Appearance API (`assets/javascript/payments/stripeelements.js`). The
font is the system font the storefront falls back to: Stripe's frame may load a font file only where the store's
server allows it (CORS), and the browser would refuse ours with an error on every page. Stripe's fields start with
the order's billing address (name, e-mail, phone, address, country), so the country is the order's, not one Stripe
guesses from the visitor's IP address. A declined card is said once, at Stripe's card number field, in the
customer's language; the box above the fields (`.commerce2-bridge-error`) is for what belongs to no field (the fields
did not load, the payment could not be started, a payment declined after the bank's check).

## The address book

The address book is the customer area's **Addresses** tab. **Add an address** (no address yet) and **Manage
addresses** under the address selects of Checkout & quotes open that tab with its form, and the form leads back:
after **Save** the customer is on Checkout & quotes again with the new address chosen for invoice and delivery, and
what they typed into **Your reference** and **Note** is still there. **Back to checkout** beside **Save** goes back
without a new address.

- The way back is the request's `return_to`: a link of this component before routing
  (`index.php?option=com_configbox&...`), so it never leads to another site; anything else is ignored. It travels
  base64url-encoded (`ConfigboxCommerce2CustomerArea::encodeReturnLink()`; `getAreaLink()` encodes a `return_to`
  parameter itself) - the router hands a plain link's `&` on undecoded, and its `controller=` took the request over. It survives
  the sign-in (a visitor whose session ended signs in and finds the form open) and a refused save. On the way back
  the new address's id comes as `address_id`; Checkout & quotes takes it only if it is one of the buyer's usable
  addresses, and says so above the selects: `p.cb-notice.commerce2-address-added` (`$this->addedAddressNotice`,
  `COMMERCE2_EXIT_ADDRESS_ADDED` "Address saved. %s is chosen for the invoice and the delivery."). `ConfigboxCommerce2CustomerArea::getAddAddressLink($cartId)` builds the link,
  `ConfigboxCommerce2CustomerArea::getReturnLink()` reads the way back.
- The reference and the note are kept in the browser's `sessionStorage` while the customer is away
  (`configbox/commerce2exit`): fields marked `data-keep-typed`, when a link `.commerce2-add-address-link` is
  followed. A custom template keeps both, or the typing is lost on the way.
- The old page `commerce2addresses` is no page of its own any more: opened by `view=` or `controller=`, it sends a
  customer to the Addresses tab (with `cart_id`: its form and the way back). A sales partner's people have no address
  book in the partner area: for them the old page stays the way to add an address of their own on the way through
  Checkout & quotes, unstyled (label, recipient, organisation, two address lines, postal code, city, state or
  province code, country code, **Save address**); without a cart it sends them to the partner area.
  `controller=commerce2addresses&task=save` stays for scripts that post to it.

## Interactions

What each control does, what the visitor sees while it works, and where they end up. Every form on
these pages is a plain form post that loads the next page; only the figures of the cart and of the
order summary are fetched by XHR. Messages after a post (success or refusal) are the website's own
system messages, shown where the host template puts them.

**Checkout & quotes**

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Back to cart** | Loads the cart | Normal link | [Cart](cart.md) | Same |
| **Your cart** (the folded line with the total) | Unfolds the cart under it (`aria-expanded`) | The total stays in the line | Stays open until closed | Only below 992px; from 992px the cart is always shown beside the cards |
| **Billing address**, **Shipping address** | Asks for the cart's figures for the two addresses (XHR `commerce2checkout` › `summary`), since the tax follows the address | The figures dim (`is-updating`, `aria-busy`) until the new ones replace them; a failed request keeps the old ones | The figures and the phone line's total are new; the pictures stay | Same; a list of more than ten is searchable |
| **Manage addresses**, **Add an address** | Loads the address book for this cart | Normal link | [The address book](#the-address-book) | Same |
| **Check out now** (people who act for customers, for themselves) | Loads the Commerce checkout | The button is busy, and every other button is disabled. Opened in a new tab (Ctrl or Cmd), the page stays as it is. | [The Commerce checkout](#the-commerce-checkout) | Same |
| **Request a quote** | Raises a quote from the cart with the addresses, reference and note | Busy "Creating the quote…", every other button disabled | The [quote page](quote-and-order.md#the-quote) with "Your quote has been created." A refusal comes back to this page with its reason: "That address is not one of yours, or it was removed already." where a posted address is neither the person's nor their company's, "Something went wrong creating your document. Please try again." else | Same |
| **A customer**, **Yourself** (Who is this for?) | Shows that part and hides the other; nothing is sent | The radio is checked | What was typed into the reference and the note is in the other part too. Kept while the person goes to add an address and comes back | Same; the two choices stack |
| **Customer** (the select, "Choose a customer") | Searchable at once; choosing a customer sends the bind form, which binds the cart to them | The select is dimmed and busy, "Choosing the customer…" is read out | This page again with "Customer selected.", the customer's name under "For customer"; or "That customer is not assigned to you." The reference and the note keep what was typed | Same |
| **Change** (beside the chosen customer) | Opens the select under the name (a `<details>`, also without the script) | The arrow turns | The focus goes into the select's search | Same |
| **Use this customer** | Only without the script: sends the choice | Busy | As choosing with the script | Same |
| **Add a customer** (the folded row) | Opens the new customer's fields | `aria-expanded` | Focus in **Customer name** | Same |
| **Add a customer** (button) | Checks the fields, then adds the customer and binds the cart to them | "Please enter a customer name." or "Enter a valid e-mail address, like name@example.com." under the field, the first one focused, nothing sent; a marked field clears as it is typed in. Sending: busy | This page again with "Customer added and selected." or "The customer could not be added." The reference and the note keep what was typed | Same |
| **Withhold this customer's details** | Ticks the box | None | The customer is listed as "anonymous" | Same |
| **Create quote for customer** | Raises the quote for the bound customer | Busy "Creating the quote…" | The [quote page](quote-and-order.md#the-quote) in the partner area, "Your quote has been created." | Same |
| **Create order for customer** | Places the order for the bound customer | Busy "Creating the order…" | The new [order](quote-and-order.md#the-order) in the partner area, "Your order has been placed." | Same |

Back in the browser from the next page makes the buttons work again (they are not left busy). An
order above a company member's limit, from this page or the checkout, lands on the
[quote page](quote-and-order.md#the-quote) of the quote that waits for approval, with the reason.

**The Commerce checkout**

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Place order** / **Pay €…** | Checks every section's fields in the browser, then posts the form | A field that is missing or wrong is marked and says so under itself ("Enter your e-mail address.", "Enter a valid e-mail address, like name@example.com.", "Enter the street and house number.", "Enter the postal code.", "Enter the city.", "Choose the country."); the Payment section says "Please choose a payment method." in its message line. The first marked field takes the focus; nothing on the page moves. Complete: the button turns busy | Invoice and the like: the order page. A method that pays online: the provider's page or the payment page; the order exists once the payment went through | Same |
| A saved address (option row) | Chooses it for shipping or billing | The order summary dims while it is priced for the address (XHR `summary`) | An open "Add a new address" of that group closes; the review lines follow | Same |
| **Add a new address** | Opens the new address fields; they become the group's choice | None | The saved choice is taken away; closed again, the first saved address is chosen | Same |
| **Country** (new address) | Fills **State or province** with the country's states, or leaves it unused | The summary dims while it is priced for the country | The state field keeps its place either way | Same; searchable |
| **State or province**, **Postal code** (new address) | Prices the summary again | The summary dims | None | Same |
| **Billing address same as shipping** | Hides or shows the billing addresses | The summary dims while it is priced again | The review's Bill to follows | Same |
| A payment method (option row) | Chooses it | None | The review's Payment, the note and the button follow: "You won't be charged now — this order is billed by invoice." for invoice; for a method that pays online "Your order is placed once the payment has gone through." and **Pay** with the total; else "You pay with the method you chose once you place the order." | Same |
| **Show order summary** | Unfolds the summary above the sections | `aria-expanded` | Stays open until closed | Only below 992px |
| **Place order** | Checks every section, then posts the order | An incomplete section opens again with its marks and its first field focused; nothing is sent. Sending: busy "Placing your order…" until the next page opens | The payment provider's page, [the payment page](#the-payment-page), or the [order page](quote-and-order.md#the-order), which says thank you itself. A refusal comes back here with its reason ("Please choose or add a billing address.", "Please enter the new address in full: street and number, postal code, city and country.", "Please choose a payment method.", "The address could not be saved."). A payment that could not start lands on the order page with "We couldn't start the payment. Please try again or choose another method." | Same (always full width) |
| **Back to cart** | Loads the cart | Normal link | [Cart](cart.md) | Same |

Back in the browser from the order page leaves **Place order** usable again. Without JavaScript the
form posts as it is, and the server checks everything again.

**The payment page and the address book**

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Pay %s** | Checks the card in the browser, then confirms the payment (XHR `commerce2payment` › `confirm`); with the provider's own fields, the provider confirms first (3-D Secure opens inline) | Disabled until the script and the fields are ready. A wrong field is marked with its own message and the first one focused, nothing is sent. Sending: busy "Checking your card…". Declined: "The card was declined." with the provider's reason; the fields stay filled | Paid: the [order page](quote-and-order.md#the-order) with its thank-you. Still pending, or no answer: the page waits as below. The confirm request settles the order by itself; a webhook is not needed for it | Numeric keypad |
| The page itself while it waits (no card to enter, or after **Pay**) | "We are waiting for the payment to be confirmed"; asks the server every 3 seconds for about 2 minutes (XHR `status`) | The turning clock | Paid: the order page. Failed: the form again with "The card was declined." (without a form: "Your payment was not completed"). After 2 minutes: "This takes longer than usual…" | Same |
| **Back to your order** | Loads the order; a payment that is under way goes on | Normal link | The [order page](quote-and-order.md#the-order) | Same |
| **Save address** (address book) | Posts the new address | Normal page load | [Checkout & quotes](#checkout--quotes) for the same cart with "Address saved.", or "The address could not be saved." and the reasons | Same |
| **Back** (address book) | Loads Checkout & quotes for the cart | Normal link | [Checkout & quotes](#checkout--quotes) | Same |

## How it connects

| Direction | Screen | When |
|---|---|---|
| From | [Cart](cart.md#the-ways-out) → [Checkout & quotes](#checkout--quotes) | **Request a quote** in `cart-exits-commerce` and `cart-exits-on-request`; **Checkout** for people who act for customers |
| From | [Cart](cart.md#the-ways-out) → [Commerce checkout](#the-commerce-checkout) | **Checkout**, for everybody else |
| From | [Sign-in page](classic-quotes-and-account.md#sign-in) → [Checkout & quotes](#checkout--quotes) | Only without JavaScript, and only where the store wants visitors to sign in first; with it the sign-in opens over the cart |
| From | [Checkout & quotes](#checkout--quotes) → [Commerce checkout](#the-commerce-checkout) | **Check out now**, where the visitor may order directly |
| From | An AI assistant's payment link → [payment page](#the-payment-page) | The assistant placed the order and the provider takes the payment on the page; the customer signs in and pays |
| To | The payment provider's page | **Place order** with a provider that takes the payment on its own page; it returns to the order page |
| To | [Payment page](#the-payment-page) | **Place order** with a provider that takes the card on the page or needs 3-D Secure |
| To | [Order page](quote-and-order.md#the-order) | After **Place order** with invoice, after a payment, **Back to your order**, or a payment that could not start |
| To | [Quote page](quote-and-order.md#the-quote) | **Request a quote**, **Create quote for customer**, or an order above a member's limit |
| To | [Order page](quote-and-order.md#the-order) in the partner area | **Create order for customer** |
| To | [Address book](#the-address-book) and back | **Manage addresses**, **Add an address** |
| To | [Cart](cart.md) | **Back to cart**; an empty cart; Commerce switched off; a cart that is not the visitor's ("This cart does not belong to your account.") |

<!-- FLOWS: generated by docs/internal/tools/storefront_flows.py -->
**In these flows:** [From product to order, by Commerce mode](flows.md#from-product-to-order-by-commerce-mode) · [Leaving the cart](flows.md#leaving-the-cart) · [Requesting a quote and turning it into an order](flows.md#requesting-a-quote-and-turning-it-into-an-order) · [Buying as a team, with limits and approval](flows.md#buying-as-a-team-with-limits-and-approval)
<!-- /FLOWS -->

## Data

What the templates have to show, where it comes from, and its shape. Each template reads from `$this`,
its view object; the view classes (`src/Sales/Views/Commerce2ExitView.php` and `Commerce2CheckoutView.php`,
`src/Customer/Views/Commerce2CustomerPickerView.php` and `Commerce2AddressesView.php`,
`src/Payment/Views/Commerce2PaymentView.php`) declare their properties with doc comments, so they are the list of what a template can
use.

### Data: Checkout & quotes

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `cart`, `hasItems` | The cart the visitor came from, with its lines | `ConfigboxModelCart::getCartDetails()` | `ConfigboxCartData` (see [the cart's Data](cart.md#data)); boolean |
| `summaryHtml`, `totalText`, `linesHtml`, `urlSummary` | The cart's figures as a quote or order would get them, for the addresses the selects start on, already rendered by the Commerce checkout's `summary` layout; the total for the folded phone line; without prices, the lines alone (`summarylines` layout); where the script asks for new figures | the view `commerce2checkout` (`prepareSummaryVars()`), see below | HTML strings, string |
| `addresses`, `defaultBillingAddressId`, `defaultShippingAddressId` | The addresses the visitor may use, their own first, then the approved company's they work at; the ones the billing and delivery selects start on | `ConfigboxModelAddress::getUsableAddresses()`, `Commerce2FreezeService::defaultAddressIds()` | Rows of `#__cbx_address` (`address` model, see below) with `is_company_address` added; ids |
| `countText`, `formPrefix` | "2 items"; keeps the ids of `referencefields` apart | the view class; the part that renders it | Strings |
| `authorPartyId`, `isAgent` | Who is acting; whether they act for customers (partner people, store staff) | `ConfigboxCommerce2Party::resolveOrCreateCurrentParty()`, `isAgent()` | Id, boolean |
| `mayOrder`, `mayQuote`, `blockedMessage`, `showPricesOnRequestNote` | Which cards show, the reason when neither does, the prices-on-request note | `ConfigboxCommerce2DirectOrder::getBlocker()`, the customer group, `ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote()` | Booleans, string |
| `exitChoices`, `exitChoice`, `asksWhoFor` | Who the cart can become a quote or order for, in order: `customer` (somebody who acts for customers, `ConfigboxCommerce2Party::isAgent()`), `self` (where `mayOrder` or `mayQuote`); the choice open to begin with (`customer` where there is one); whether the page asks "Who is this for?" (two choices) | `prepareExitChoices()` | Array of strings; string; boolean |
| `customers`, `boundCustomerPartyId`, `boundCustomerName`, `customerPickerHtml` | Agent only: the customers they may work for, the one the cart is bound to, the picker already rendered | `ConfigboxCommerce2Party::listCustomersForAgent()`, the cart's `cbx_customer_party_id`, the view `commerce2customerpicker` | Rows of `#__cbx_party` with `id`, `kind`, `display_name`, `first_name`, `last_name`, `email`, `phone`, `tax_id`, `is_anonymous`, `preferred_currency_id`, `default_billing_address_id`, `default_shipping_address_id`; id; string; HTML string |
| `urlCheckout`, `urlSelfQuote`, `urlAgentQuote`, `urlBindCustomer`, `urlAddAddress`, `urlBackToCart`, `urlCheckoutOrder` | Where the buttons and forms go | `KLink::getRoute()` | Strings |

The customer picker (`commerce2customerpicker`) gets `customers`, `boundCustomerPartyId`,
`boundCustomerName`, `cartId` and `urlBindCustomer` from Checkout & quotes, and builds `urlAddCustomer`
and `customerSelectHtml` itself: the searchable select from `ConfigboxCustomerSelectHelper::getSelectHtml()`
(name `customer_party_id`, id `commerce2-pick-customer`, empty with "Choose a customer" while nobody is
bound).

### Data: the Commerce checkout and its order summary

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `cart`, `hasItems` | The cart being checked out | `ConfigboxModelCart::getCartDetails()` | `ConfigboxCartData` |
| `ordersOnAccount`, `onAccountNote`, `onAccountLabel` | Whether this person orders on account (no method to choose), what the Payment section and the review then say | `ConfigboxBuyingOptions::ordersOnAccount()`, `KText` | Boolean, strings |
| `selectedShippingId`, `selectedBillingId`, `sameAsShipping`, `selectedProviderId`, `paymentNotice` | What is chosen when the page opens: the default address and the first method, or after a payment the customer left those of that payment; why the customer is back (`cancelled`, `failed`, '') | `restoreChoices()` from the cart's row that waits for its payment; `?payment=` | Ids, boolean, string |
| `addresses`, `defaultAddressId`, `contactEmail`, `contactEmailKnown`, `orderMailsForCustomer` | The saved addresses the visitor may use (own and company; in a sales partner's checkout of its customer's quote the customer's too, chosen first where the quote names none), the one chosen first (the default delivery address, else the first). The order's e-mails go to the person who places the order (also a sales partner ordering for its customer) at their own address: where it is known (`contactEmailKnown`) the section says so (`getOrderMailsSentence()`, `.commerce2-order-mails[data-order-mails-to]`, texts `COMMERCE2_CHECKOUT_ORDER_MAILS_TO_YOU` / `_TO_YOU_NOT_CUSTOMER`) and asks for nothing; an account without one gets the field `contact_email`, checked on the server and kept on the person | `ConfigboxModelAddress::getUsableAddresses()`, `ConfigboxCommerce2Party::getContactEmail()`, `commerce2checkout::takeContactEmail()` | Rows of `#__cbx_address` with `is_company_address`; id; string; bool; string |
| `countryList`, `subdivisions` | The countries for a new address; the states per country | `ConfigboxCountryHelper::getCountryList()`, `getSubdivisionLists()` | Plain arrays |
| `counties`, `countyRequired` | The counties per state code, for the field **County** (empty: no such field); whether one must be chosen | `ConfigboxAddressPlace::getCountyLists()`, `getCountyMode()` | Array of `[id, name]` lists; boolean |
| `paymentProviders`, `trustNote`, `trustNoteInvoice`, `trustNoteOnline`, `trustNoteOther`, `trustNoteHidden` | The payment methods that are published, installed and configured; the review note for the chosen one (hidden until one is chosen), and the notes for the script to swap | `ConfigboxModelPaymentProvider::getEnabledProviders()`, `KText` | Rows of `#__cbx_payment_provider` (`payment-provider` model), each with `billedByInvoice` and `paysOnline` added; strings |
| `submitLabel`, `submitBusyLabel`, `placeOrderLabel`, `payLabelPattern`, `placingLabel`, `payingLabel` | The button's words for the chosen method, and all of them for the script (`%s` in the pattern is the total) | `KText` | Strings |
| `sectionKey`, `sectionNumber`, `sectionTitle`, `addressGroup`, `newAddressPrefix` | Set by a section part for the parts it loads (`sectionhead`, `savedaddresses`, `newaddress`) | the section parts | Strings, number |
| `addressesToComplete` | Set by `savedaddresses` for the part `addressmissing`: the addresses of the list above it | `addressmissing` | List of address rows |
| `figures`, `taxesByRate` | The order summary as the order will freeze it for the chosen addresses: per line net, tax, rate and gross; subtotal, discount, net, tax, gross; the tax per rate | `prepareSummaryVars()`: `Commerce2FreezeService::figuresForTreatment()` in the visitor's currency (`figuresIn()`) | Plain object (`lines`, `subtotal`, `discount`, `discountGross`, `net`, `tax`, `gross`, `taxesByRate`); `taxesByRate` a list of `{rate, amount}` |
| `taxTreatment`, `taxBasis`, `summaryShippingAddressId` | How the order would be taxed (for the tax-exempt note), which address the tax is for, in words | `Commerce2FreezeService::treatmentForSnapshots()`, `previewBasis()` | Plain object, described at `ConfigboxTaxTreatment::build()`; array; id |
| `showNetPrices`, `showLineDetails` | Net or gross line prices; whether the summary's lines carry picture and selections | `ConfigboxPrices::showNetPrices()`, the parent view | Booleans |
| `partyId`, `urlPlaceOrder`, `urlSummary`, `urlBackToCart` | Who is ordering; where the form posts, where the script asks for new figures, the way back | the view class | Id, strings |

The `summary` request (`controller=commerce2checkout&task=summary`) renders the same `summary.php`
with the figures for the addresses sent.

### Data: the payment page and the address book

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `order`, `orderId` (`commerce2payment`) | The order to pay, only when it is the visitor's (as author or customer) | `ConfigboxModelSalesOrder::getOrderForParty()` | A row of `#__cbx_order` (`sales-order` model, see below); id |
| `provider`, `providerRow` (`commerce2payment`) | The payment provider and its settings row | `Commerce2PaymentProviderRegistry::getProvider()`, `#__cbx_payment_provider` | `Commerce2PaymentProvider`; a `payment-provider` row |
| `clientAssets`, `clientPayload` (`commerce2payment`) | The provider's scripts and their config; the latest attempt's client data (client secret, next action …) | the provider's `getClientAssets()`; the `raw_response` of the order's latest row in `#__cbx_payment` | Plain arrays (`clientPayload` may be `null`); the template writes them into `#commerce2-payment-bridge-data` |
| `isTestMode` (`commerce2payment`) | Payments are only simulated: the line with the test card numbers shows | the provider's `isTestMode()` | Boolean |
| `lines`, `taxesByRate` (`commerce2payment`) | The order's lines and its tax per rate; both empty where the reader must not see the store's prices (the customer of a sales partner) | `ConfigboxModelSalesOrder::getOrderLines()`, `Commerce2QuoteService::getTaxesByRate()` | Rows of `#__cbx_order_line`; a list of `{rate, amount}` |
| `showNetPrices` (`commerce2payment`) | "Your order" shows the prices without tax (the customer group's B2B mode and the order's buyer type, as on the checkout); `aside.commerce2-payment-order[data-cb-prices="net\|gross"]` says which. The template's figures come from the view's `getLineAmount($line)`, `getSubtotal()`, `getDiscount()` and `getTaxLineLabel($tax)` ("VAT 19%" under a net total, "incl. 19% VAT" otherwise, in the page's language: `Commerce2QuoteService::taxLineLabel()`) - use them in an override of the part `order` instead of the raw columns | `ConfigboxPrices::groupShowsNet()`, `ConfigboxBuyerType::forDocument()` | Boolean |
| `flow`, `showCardForm`, `providerDrawsFields` (`commerce2payment`) | What the script does (`tokenize`, `element`, `stripe`, `klarna`, `postfinance`, else it waits); whether a card is entered here; whether the fields are the provider's | the provider's config, else the attempt | String, booleans |
| `returnUrl`, `cancelUrl`, `urlConfirm`, `urlStatus`, `partyId` (`commerce2payment`) | Back from the provider, **Back to your order**, the `confirm` and `status` requests | `KLink::getRoute()` | Strings, id |
| `billingDetails` (`commerce2payment`) | The order's billing address as payment providers name it, for Stripe's fields to start with | the order's frozen billing address (`getBillingDetails()`) | `{name, email, phone, address: {line1, line2, city, postal_code, state, country}}`, empty values left out |
| `urlAddAddress`, `addedAddressId` (`commerce2exit`) | **Add an address** / **Manage addresses**: the customer area's Addresses tab and back; the address just added there, chosen for both selects | `ConfigboxCommerce2CustomerArea::getAddAddressLink()`, the request's `address_id` | String; id, 0 for none |
| `addresses`, `partyId`, `cartId`, `urlSave`, `urlBack` (`commerce2addresses`, a sales partner's people only) | The visitor's addresses (a company member's include the company's), the cart to return to, where **Save address** posts, **Back** | `ConfigboxModelAddress::getUsableAddresses()`, the request | Rows of `#__cbx_address`; ids; strings |

Addresses, customers, payment providers and orders are rows read with plain SQL from the tables of
KenedoModel models, so their fields are the stored fields of those models' generated records, without
the derived ones (such as `*_display_value`): `address` (`generated/records/read/address.php`),
`party` (`party.php`), `payment-provider` (`payment-provider.php`) and `sales-order`
(`sales-order.php`), with JSON schemas under `generated/schemas/read/`. See
[KenedoModel](../../technical/com_configbox_kenedo_model.md) and
[Type generation](../../technical/com_configbox_type_generation.md). Addresses, payment providers and
the order are read whole, so a field a store added to the model, with its column, comes along;
`customers` takes a fixed list of columns and leaves added fields out. The cart is not a
property-driven model; `ConfigboxCartData` is its shape.

The same data as a customer's AI agent reads it:
[`cbx_shop_get_cart`](../../technical/reference/storefront-mcp/cbx_shop_get_cart.md),
[`cbx_shop_list_addresses`](../../technical/reference/storefront-mcp/cbx_shop_list_addresses.md),
[`cbx_shop_list_customers`](../../technical/reference/storefront-mcp/cbx_shop_list_customers.md),
[`cbx_shop_get_order`](../../technical/reference/storefront-mcp/cbx_shop_get_order.md). The order as
the Commerce API and webhooks give it: [`order`](../../technical/reference/webhooks/payload-order.md).

To give a template more to show, override the view class or the model as
[Controllers & models](../com_configbox_overriding_controllers_and_models.md) describes, and read the
added value from `$this` in your template override.

## What a store can change

**Parts.** Each of these is loaded with `renderView()`, so a file of the same name in
`data/customization/templates/<view>/` replaces it alone. What it needs is on `$this`.

| Override | What it shows | Reads from `$this` | Keep |
|---|---|---|---|
| `commerce2exit/whofor.php` | "Who is this for?" and the two parts under it | `exitChoices`, `exitChoice` | `.commerce2-exit-whofor`, the radios `name="commerce2_exit_for"` with the values `customer` and `self`, each part `.commerce2-exit-for.commerce2-exit-for-<choice>[data-exit-for]` (`.is-chosen` on the one shown first) |
| `commerce2exit/self.php` | The cards to check out and to request a quote | `mayOrder`, `mayQuote`, `isAgent`, `asksWhoFor`, `showPricesOnRequestNote`, `noTotalSentence`, `urlCheckout`, `urlSelfQuote` | `.commerce2-exit-form`, the form token, the button classes |
| `commerce2exit/agent.php` | A quote or order for a customer | `customerPickerHtml`, `customers`, `boundCustomerPartyId`, `asksWhoFor`, `noTotalSentence`, `showPricesOnRequestNote`, `mayOrder`, `mayQuote`, `urlAgentQuote` | the buttons' `name="target_type"`, `.commerce2-exit-agent-form` |
| `commerce2exit/addressfields.php` | Billing and shipping address | `addresses`, `defaultBillingAddressId`, `defaultShippingAddressId`, `urlAddAddress` | the two selects' names |
| `commerce2exit/referencefields.php` | Reference and note, in both paths | `formPrefix` (for the ids) | the names `customer_reference`, `buyer_note` and `data-keep-typed` (what keeps and copies the typed text) |
| `commerce2exit/cart.php` | The cart beside the cards | `summaryHtml`, `linesHtml`, `countText`, `urlSummary` | `#commerce2-exit-cart`, `[data-summary-url]` |
| `commerce2customerpicker/default.php` | The choice of a customer: the select, the chosen customer with **Change**, **Add a customer** | `customers`, `boundCustomerPartyId`, `boundCustomerName`, `customerSelectHtml`, `urlBindCustomer`, `urlAddCustomer` | `form.commerce2-bind-customer-form[data-bound-customer-id]` with its `select` and `button[type=submit]`, `.commerce2-bind-customer-state[data-text-busy]`, `.commerce2-add-customer-toggle`, `form#commerce2-add-customer.commerce2-add-customer-form` and its fields' `data-required` / `data-validate` / `data-message-*` |
| `commerce2checkout/notice.php` | Why the customer is back from a payment | `paymentNotice` | nothing |
| `commerce2checkout/quotenote.php` | Which quote is checked out, and the days left | `quote`, `quoteNote`, `quoteDaysLeft` (empty for a cart) | `.commerce2-quote-checkout-note[data-quote-id]` |
| `commerce2checkout/shipping.php`, `billing.php`, `payment.php`, `review.php` | One section each | see the table above: `contactEmail`, `contactEmailKnown`; `sameAsShipping`; `paymentProviders`, `selectedProviderId`; `trustNote*`, the button's labels | `section.commerce2-section[data-section]`, the field names, `data-required` and the `data-message-*`, the radios' `data-billed-by-invoice` and `data-pays-online`, the button's `data-label-*` / `data-busy-*` |
| `commerce2checkout/sectionhead.php` | A section's number and title | `sectionKey`, `sectionNumber`, `sectionTitle` | the title's id `commerce2-section-title-<key>` (the section is labelled by it) |
| `commerce2checkout/savedaddresses.php` | The saved addresses of one section | `addressGroup`, `addresses`, `selectedShippingId`, `selectedBillingId` | `.commerce2-address-cards[data-address-group]`, the radios' names, the call of `addressmissing` |
| `commerce2checkout/addressmissing.php` | The store's own required address fields that a saved address has no value for | `addressesToComplete`, `addressGroup`, `selectedShippingId`, `selectedBillingId` | `data-address-missing` with the address's id, `hidden`, the fields' prefix (`ConfigboxAddressStoreFields::getMissingPrefix()`) |
| `commerce2checkout/newaddress.php` | The new address of one section | `addressGroup`, `newAddressPrefix`, `addresses`, `countryList`, `counties`, `countyRequired` | `.commerce2-county-row` with `<prefix>_county_id` (a script fills and shows it), the field names `<prefix>_…`, the hidden `<group>_address_new`, `details.commerce2-newaddress[data-address-group]` |
| `commerce2checkout/summary.php`, `summarylines.php` | The order summary; its lines (also on Checkout & quotes) | `figures`, `taxesByRate`, `cart`, `showNetPrices`, `showLineDetails`, `taxTreatment`, `taxBasis` | `.commerce2-summary-figures` |
| `commerce2guestdetails/default.php` | "Your details": title row with "Have an account? Sign in", the guest fields, the sign-in | `isCard`, `urlSignIn`, `urlCheck`, `urlReturn`, `emailHint`, `asksCompany`, `purpose`, `getEntry()` | `section.commerce2-guest-details` with `data-check-url` and `data-return-url`, the title's id `commerce2-section-title-guest` and its `data-text-details` / `-signin` / `-second` / `-recover`, `a.commerce2-guest-signin-link` (its href is the way without script), `.commerce2-guest-fields`, the field names `guest_*` and their `<id>_error`, the calls of `accountnotice` and `signin` |
| `commerce2guestdetails/accountnotice.php` | "This address has an account..." with **Sign in**, under the e-mail field | nothing | the outer `aria-live` element, `.commerce2-guest-account-notice` (hidden until needed), `.commerce2-guest-account-signin` |
| `commerce2guestdetails/signin.php` | The sign-in's card, hidden until used, and its three parts | nothing | `#commerce2-guest-signin.cb-login.cb-login--inplace.cb-login--section.commerce2-guest-signin-card`, `.cb-login-card`, the calls of the parts |
| `commerce2guestdetails/signin_password.php` | Lead, alert, e-mail, password, Sign in, the passkey, "Continue as a guest" | `signInFormIds['signin']`, `offerPasskeySignIn`, `urlReturn` | `.cb-login-panel--signin`, `.commerce2-guest-signin-lead` with `data-text-open` / `-exists`, `.cb-login-form[data-form-part]`, `form="..."` on every field, `name="email"` with `autocomplete="username webauthn"`, `name="password"` with `current-password`, `button[type=submit][name=submitform]`, the hidden `return_success`, `.cb-login-summary[data-form-issues-summary]`, `.cb-login-forgot`, `.cb-login-reveal`, `.cb-login-passkey`, `.commerce2-guest-signin-close`, `.cb-login-other-email` |
| `commerce2guestdetails/signin_second.php` | The second step | `signInFormIds['second']` | `.cb-login-panel--second`, `.cb-login-second-form[data-form-part]`, the lead's `data-text-<method>`, `.cb-login-second-account-name`, `input[name=code]`, the hidden `method`, `.cb-login-second-submit`, `.cb-login-second-passkey`, `.cb-login-second-continue`, `.cb-login-second-switch[data-method]`, `.cb-login-second-elsewhere`, `.cb-login-second-back` |
| `commerce2guestdetails/signin_recover.php` | "Forgot your password?": code by e-mail, new password | `signInFormIds['recover_request']`, `['recover_change']` | `.cb-login-panel--recover`, `.cb-login-recover-request` / `-change` with `data-form-part`, `recover_email`, `verification_code`, `new_password`, `.cb-login-back` |
| `commerce2guestdetails/signinforms.php` | The sign-in's forms, after the page's form | `signInFormIds`, `urlLoginTask`, `loginFormAttributes` | each form's `id` (the fields name it) and class (`cb-login-form`, `cb-login-second-form`, `cb-login-recover-request`, `cb-login-recover-change`), the sign-in form's `data-msg-*` including `data-msg-password-again` |
| `commerce2checkout/signedin.php` | "Signed in as" with Sign out, above the saved addresses | `signedInName`, `signedInEmail`, `urlAfterSignOut` | `.cb-sign-out` with `data-return` and `data-busy-label` (configbox/signout) |
| `commerce2payment/cardfields.php` | Card number, expiry date, security code | nothing | `input[data-card]`, the `data-message-*` texts, `.cb-error-text` |
| `commerce2payment/message.php` | Declined, or not started | nothing | `.commerce2-bridge-error` with `.cb-payment-message-title` and `-text` |
| `commerce2payment/waiting.php` | Waiting for the provider | `showCardForm` | `.commerce2-bridge-processing` with `.cb-payment-state-title` and `-text` |
| `commerce2payment/order.php` | The order beside the card form | `order`, `lines`, `taxesByRate` | nothing |

**Script events of the sign-in.** Native and bubbling, so a script of the store's can listen on the card or the page:
`cb-guest-mode` on `.commerce2-guest-details` whenever the card switches (`detail.mode` `details` or `signin`,
`detail.exists` whether the address typed has an account); `cb-guest-account-notice` on the card when the notice under
the address shows or goes (`detail.shown`); `cb-login-panel` on the sign-in's card when it shows another
step (`detail.panel` `signin`, `second` or `recover`, `detail.method` for the second step); `cb-login-success` once
signed in (`detail` the answer's data). Texts: `COMMERCE2_GUEST_ACCOUNT_NOTICE`, `COMMERCE2_GUEST_SIGNIN_QUESTION`, `COMMERCE2_GUEST_SIGNIN_LEAD`,
`COMMERCE2_GUEST_NO_ACCOUNT`, `COMMERCE2_GUEST_CONTINUE_AS_GUEST`, `LOGIN_PASSWORD_AGAIN`,
`LOGIN_SECOND_STEP_LEAD_ELSEWHERE`, `LOGIN_SECOND_STEP_CONTINUE_ELSEWHERE`, `COMMERCE2_CHECKOUT_SIGN_OUT`,
`COMMERCE2_CHECKOUT_SIGNING_OUT` and the sign-in card's `LOGIN_*`.

**Data and rules.** Which addresses a person may use is the event `onConfigboxGetUsableAddresses(&$addresses, $partyId)`:
what an observer takes out is neither offered nor accepted, what it adds is both
([Events and observers](../com_configbox_events_and_observers.md)). Payment methods are records, and a
store can bring providers of its own ([Payment connectors](../com_configbox_payment_connectors.md)).

**Look.** The `--cb-*` tokens and the classes below in `custom.css`; the payment pages' rules are in
`assets/css/payment.css`.

**Events.** `onConfigboxCommerceOrderOnAccount(&$onAccount, $partyId, $company, $cart)` decides whether a person
orders without paying first (`$cart` is null in the checkout of a quote); `onConfigboxCommerceBeforePlaceOrder(&$spec, $providerRow, $paysOnline)` (`$providerRow`
null on account; `$spec->quoteId` set in the checkout of a quote, `$spec->cartId` 0) before the checkout freezes
the cart or the quote (change the spec, or throw to stop it); `onConfigboxCommerceOrderPlaced($orderId, $how)` once a checkout
order exists (`offline` or `on_account` at once, `paid` when its payment made it); `onConfigboxCommercePaymentCancelled($orderId,
$paymentId, $wasProvisional)` when the customer cancels at the provider
([Events and observers](../com_configbox_events_and_observers.md)).

**One payment for one cart.** A customer may have the payment page of the same cart or quote open in two windows. Once
one of them is paid, the other leads to the order that exists and takes no money. The open payment is ended at the
provider where it can be: a provider of your own does that in `withdrawPayment($ctx)` and returns true only when no money
can come in for it any more (Stripe's session expires; the base class returns false). The same is asked of it when the
customer cancels. Where both payments went through
all the same, both orders stay, and the store reads in its e-mail and on the order's page that one needs a refund;
`onConfigboxCommercePaidTwice($orderId, $otherOrderId)` tells your own code.

**Payments nobody reports.** The job "Check on open payments" (`configbox:payments:poll`, see
[Schedule the recurring scripts](../../admin-guide/getting-started/schedule-the-recurring-scripts.md#check-on-open-payments))
asks each open payment that has not changed for half an hour about its state. A provider of your own answers in
`settleOpenPayment($ctx)` (the base class reads `getPaymentStatus($ctx)`). Only there may it take money the customer
approved where nothing tells the store, such as PayPal's card fields, with the same checks as its payment page. If
its payments need the job, `needsScheduledCheck($settings)` returns true: the setup assistant then lists the job and
the dashboard warns while it does not run (the base class returns false). Both are asked for with `method_exists()`,
so a provider without the base class needs neither.

`onConfigboxCommerceQuoteRequested($quoteId, $revision)` says that somebody asked for a quote, once it is complete; the
other quote events (prices saved and released, returned, declined, accepted) are on the same page. The general
`onAfterStoreRecord` fires earlier, before a quote's totals and address copies are written.

**Your own fields in a new address.** A field you add to the address with the key `addressForms` is asked for below the
stock ones, checked, stored with the address and kept on the order
([A field on the address](../com_configbox_extending_stock_models.md#45-a-field-on-the-address-the-commerce-checkout-and-the-areas)).
Its HTML is the part `commerce2customer/address_store_fields.php`.

**Not open today.** The address fields of Checkout & quotes for an AI agent or a quote request (`addressfields.php`) are
fixed; a field of your own is asked for in the checkout and the areas. The address book is one template without styles.

### The assistant on these pages

With the AI assistant and its permission **Assistant may help in the checkout** on, the chat panel is in the Commerce
checkout and on the quote request and fills in the form. A store can change:

- **What it knows and may fill in:** the event
  [`onConfigboxGetChatCheckoutPage`](../com_configbox_events_and_observers.md#ai-assistant).
- **Address fields of your own** are known to it without more, by their label.
- **Tools of your own:** a [custom tool](../com_configbox_custom_tools.md) that names `checkout` or `quoterequest` in
  `surfaces`.
- **Where it is shown:** `onConfigboxChatAdvisorIsAvailable($surface)`.
- **Its look and texts:** the panel's parts, as in the configurator ([Customizing the
  advisor](configurator.md#customizing-the-advisor)); `isOnCheckout()` tells a part where it is. Texts:
  `AI_GREETING_CHECKOUT`, `AI_GREETING_QUOTE_REQUEST`, `AI_NOTICE_CHECKOUT_DATA`, `AI_QUOTE_NOT_SENT`.
- **Script events** (bubbling): `cbChatCheckoutState` from the form, `detail.state`, before the form's state goes to the
  server; `cbChatCheckoutApplied` from the view, `detail.commands`, after it filled something in.

It works with the controls' names (`ship_line1`, `payment_provider_id`, `buyer_type` in `[data-cb-buyer-type]`, ...), `data-required` and
`.commerce2-section[data-section]`: keep them in a template of your own. Not open to change: it never accepts the terms
and never places an order.

## Technical details

Where a coding agent looks:

- Change the markup: [Overriding views and templates](../com_configbox_overriding_views_and_templates.md), with the templates in the table above.
- Restyle: [the design guide](../com_configbox_storefront_design.md) for tokens and component classes, [Assets and AMD](../com_configbox_assets_and_amd.md) for `custom.css`.
- Add behaviour: [Assets and AMD](../com_configbox_assets_and_amd.md) for your own modules and `cbViewInjected`; other systems learn of a quote, an order or a payment through the webhooks; the events there are, in [Events and observers](../com_configbox_events_and_observers.md).
- Change a text: [Language overrides](../com_configbox_language_overrides.md), with the keys above.
- Change what a request does: [Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md) (controllers `commerce2exit`, `commerce2checkout`, `commerce2payment`, `commerce2addresses`).
- Payment: [Payment connectors](../com_configbox_payment_connectors.md); the payment states and the way back after a payment in [Payments](../../technical/com_configbox_payments.md#15-the-post-payment-journey-v12); why the figures change with the address in [Tax treatment](../../technical/com_configbox_tax_treatment.md); limits and approval in [Approvals](../../technical/com_configbox_approvals.md); an AI assistant's orders and payment links in [AI agents and order approval](../../technical/com_configbox_agent_access_and_order_approval.md).
- What the screens are for: [US-4](../../functional/com_configbox_user_stories.md#epic-4--checkout), [US-6.1](../../functional/com_configbox_user_stories.md#epic-6--request-a-quote), [US-6a.4, US-6a.7, US-6a.8](../../functional/com_configbox_user_stories.md#epic-6a--sales-partners-and-company-accounts-commerce); what decides the variants: [the ways out of the cart](../../functional/com_configbox_storefront_screens.md#3-the-ways-out-of-the-cart) and [who the visitor is](../../functional/com_configbox_storefront_screens.md#13-who-the-visitor-is).

- Tasks: `commerce2exit`: `selfQuote`, `agentQuote`, `bindCustomer`, `addCustomer` (form posts; `checkoutOrder` still exists but **Check out now** links to the checkout, `/en/checkout`, instead); `commerce2payment`: `confirm`, `status` (XHR, `output_mode=view_only`), `handleReturn` (back from the provider); `commerce2addresses&task=save`.
- The Commerce checkout form (`form.commerce2-checkout-grid`) carries `data-summary-url`; on a change of address or country the module asks `task=summary` and replaces the figures in `summary.php` (`.commerce2-summary-totals`, `.commerce2-summary-grand`, `[data-tax-treatment]`). Fields carry `data-required`, `data-validate`, `data-message-missing`, `data-message-invalid` for the client checks; a custom template keeps them.
- The saved addresses of a checkout section are a part of their own, `views/commerce2checkout/tmpl/savedaddresses.php`: `$this->addressGroup` says whose (`shipping`, `billing`), `$this->addresses` has the rows with `is_company_address`. Keep `.commerce2-address-cards[data-address-group]` around the radios `shipping_address_id` / `billing_address_id`. Which addresses are offered and accepted is the event `onConfigboxGetUsableAddresses` ([Events and observers](../com_configbox_events_and_observers.md)).
- Section parts: `.commerce2-section-head`, `.commerce2-section-title` (with `.cb-section-number`), `.commerce2-section-body`; errors `.commerce2-payment-message`, `.commerce2-field-error`; the notice `.commerce2-payment-notice[data-payment-notice]`. The one button is `.commerce2-place-order` with `.cb-btn-label-idle` / `.cb-btn-label-busy`; `configbox/commerce2checkout` sets its words from `data-label-place`, `data-label-pay` (`%s` = the summary's total, `.commerce2-summary-toggle-total`), `data-busy-place`, `data-busy-pay`, following the chosen radio's `data-pays-online`.
- Payments from the checkout: the provider's cancel URL is `controller=commerce2payment&task=cancel&order_id=…&nonce=…` (`ConfigboxCommerce2Provisional::cancelLink()`); it checks the nonce, marks the open attempt cancelled in the ledger and goes back to `commerce2checkout&cart_id=…&payment=cancelled` (`&quote_id=…` for a quote; `ConfigboxCommerce2Provisional::checkoutLink()` knows which). Lists and counts hide rows that wait for their payment with `ConfigboxCommerce2Provisional::sqlVisible($alias)`: a store's own query over `#__cbx_order` adds it too.
- The checkout of a quote: `checkout_state` carries `quoteId` instead of a cart; the row is made by `Commerce2QuoteService::acceptForPayment()` (`Commerce2ConvertService::convert($quoteId, true)`: the copy, no number, the quote not linked), and the payment's success calls `Commerce2QuoteService::finishPaidQuote()`, which links the quote (`converted_order_id`, `origin_quote_id`), sends the webhooks `quote.accepted` and `order.created` and wins a partner's deal. Figures in the summary come from the quote (`ConfigboxViewCommerce2Checkout::prepareQuoteSummaryVars()`, amounts through `formatPrice()`, the quote's currency). `commerce2quotes&task=acceptQuote` answers the page's XHR with `data.redirectUrl` (the checkout), which `commerce2quotepage.js` follows.
- Checkout & quotes: the two paths are `section.commerce2-exit-path.commerce2-exit-self` and `.commerce2-exit-agent`; inside them the cards `.commerce2-exit-card` (`.commerce2-exit-checkout`, the quote card `form.commerce2-exit-form`), the picker `.commerce2-customer-picker` (`.has-bound-customer`) with `form.commerce2-bind-customer-form[data-bound-customer-id]` and `form.commerce2-add-customer-form` (opened by `.commerce2-add-customer-toggle`). A bound customer sits in `details.commerce2-change-customer` > `summary.commerce2-change-customer-toggle` (`.commerce2-exit-bound-name`, `.commerce2-change-customer-label` with **Change**), the bind form inside it. The agent's form is `form.commerce2-exit-agent-form`; while nobody is bound its buttons are printed `disabled` with `p.commerce2-pick-customer-hint`.
- "Who is this for?": `div.commerce2-exit-whofor[data-exit-choice]` > `fieldset.commerce2-exit-choice` (legend `.commerce2-exit-choice-title`, `.cb-options.commerce2-exit-choice-options[role=radiogroup]` with `label.cb-option.commerce2-exit-choice-option.commerce2-exit-choice-<customer|self>`), then `div.commerce2-exit-for.commerce2-exit-for-<customer|self>[data-exit-for]`. `commerce2-exit.css` shows the part of the checked radio with `:has()`; `.is-chosen` (set by the server on the first choice, and by the script) does it for a browser without `:has()`. Restyle the choice through `.cb-option` and the tokens; keep the radios' name and values and the parts' `data-exit-for`.
- `configbox/commerce2exit`: `initWhoFor` toggles `.is-chosen` and `data-exit-choice`, copies every `[data-keep-typed]` field to its namesake in the other part on `input`, and keeps the choice in `sessionStorage` while the person follows **Add an address** (`.commerce2-add-address-link`). `initCustomerPicker` makes the select a Tom Select that always searches (`data-always-search`), gives the bind form `.is-auto` (which hides **Use this customer**) and sends it with `requestSubmit()` on a change, the form `.is-busy` and `aria-busy` meanwhile, the state line filled from `data-text-busy`; **Change** opened puts the focus into the select. `initKeepTyped` keeps the reference and the note in `sessionStorage` while the bind or add-customer form reloads the page, and while the person adds an address. A store's script that changes the picker keeps the bind form a real form: without the script it is what sends the choice. Buttons `.button-commerce2-checkout`, `.button-commerce2-self-quote`, `.button-commerce2-agent-quote`, `.button-commerce2-agent-order`, `.button-commerce2-bind-customer`, `.button-commerce2-add-customer`. The cart is `aside.commerce2-exit-cart`; its figures sit in `.commerce2-exit-summary[data-summary-url]` (`.commerce2-summary-figures` is replaced), the phone line is `.commerce2-summary-toggle` with `.commerce2-summary-toggle-total`; the address selects are `select[name=billing_address_id]`, `select[name=shipping_address_id]` in the self path's form.
- The payment page serves every provider from one template: the flow (`tokenize`, `element`, `stripe`, `klarna`, `paypal`, `form`, `postfinance`, `poll`) comes from `#commerce2-payment-bridge-data`; parts `.commerce2-card-form`, `.commerce2-card-fields`, `.commerce2-3ds-container`, `.commerce2-bridge-processing`, `.commerce2-bridge-error`. Our own fields are `.cb-float` (label + `input[data-card]`) in a `.cb-card-field` with its `.cb-error-text`; `configbox/cardfields` formats and checks them. `.commerce2-pay-button` is printed `disabled` and opened by the script: a custom template keeps that, or a press before the script is there sends the plain form.
- **PayPal in the shop** is the part `paypal.php` (override it in `templates/commerce2payment/`): `[data-paypal="wallet"]` takes PayPal's buttons, `[data-paypal="number|expiry|cvv"]` the card fields, each in a `[data-paypal-field]` with its `.cb-error-text[data-message]`; keep these attributes and `.commerce2-paypal-card-form`. The Pay button is the part `paybutton.php`, shared with the other card forms. The card form shows only where the PayPal account takes cards.
- **PayPal's options:** `cbx:paypal-options` bubbles from `[data-paypal="wallet"]` before PayPal's script loads. `event.detail.sdk` are the script's parameters (`disable-funding`, `enable-funding`, `locale` …), `event.detail.button` the style of the buttons (`color`, `height`, `borderRadius`, `label`), `event.detail.card` the style of the card fields. Register the listener on `document` before the payment page's script runs:

  ```js
  document.addEventListener('cbx:paypal-options', (event) => {
    event.detail.sdk['disable-funding'] = 'paylater';
    event.detail.button.color = 'black';
  });
  ```
- PostFinance Checkout in the shop is the part `postfinance.php` of `commerce2payment`: a `.commerce2-postfinance-method` per method with its radio button `postfinance_method` and the place for PostFinance's fields, `.commerce2-postfinance-fields[data-method]` (needs an `id`). The methods are in `$this->clientPayload['methods']` (`id`, `title`, `description`, `image`). The fields are in PostFinance's frame, where `custom.css` doesn't reach; their look is set in PostFinance.
- **A provider's own form on the payment page** is the flow `form`. The provider's `getClientAssets()` returns `config.part` (a template part of `commerce2payment`, with `$this->methods` and the rest of the payload) and `config.module` (a script module with `init(page)`). The module opens the Pay button, and on a press calls the page's `confirm()` with what the provider needs. A provider with steps of its own between the press and the end (Redsys: 3-D Secure) calls `page.send(credential)` for each step - it posts to `/confirm` and answers what came back, `null` when nothing did - and hands the last answer to `page.handleAnswer(answer)`, which shows it as `confirm()` would. `/confirm` takes a free-form `data` field besides `intent_id`, `token`, `nonce` and `method`: the provider reads it in `confirmPayment()` as `$client['data']` (Redsys sends JSON there). Mollie and Redsys are built this way; a provider in the customization folder can use it, too. Its `handleCallback()` may answer the webhook with a page instead of plain text - for a frame that a bank posts into, as Redsys's 3-D Secure frames: set `ackBody` and `ackContentType = 'text/html; charset=utf-8'` on the `Commerce2PaymentOutcome` (only `text/plain` and `text/html` are sent; anything else goes out as `text/plain`).
- **Mollie** is the part `mollie.php` (override it in `templates/commerce2payment/`): the methods are radios `input[name="method"]` in `.commerce2-mollie-methods` with a `[data-method]` on each label; `.commerce2-mollie-card` holds the card's fields, a `[data-mollie-field="cardHolder|cardNumber|expiryDate|verificationCode"]` each, with `.cb-hosted-field-input` for Mollie's frame and an `.cb-error-text`. Leave a field out by leaving out its box. The methods themselves come from the event `onCbxMollieMethods`.
- **Braintree** is the part `braintree.php` of `commerce2payment` (override it in `templates/commerce2payment/`): the test-mode notice `.commerce2-braintree-testhint` and `[data-braintree-dropin]`, where `configbox/payments/braintreedropin` mounts Braintree's Drop-in with the attempt's client token (`$this->clientPayload['clientToken']`). The Drop-in's own markup takes the `--cb-*` tokens in `payment.css` (`.commerce2-braintree-dropin .braintree-…`); the card's inputs are in Braintree's frames, where `custom.css` doesn't reach. `cbx:braintree-options` bubbles from `[data-braintree-dropin]` before the Drop-in is made (again when the page turns light or dark): `event.detail.options` are the options of `braintree.dropin.create()` (`card.overrides.styles` starts with the page's colours; add `paypal`, `googlePay`, `card.cardholderName.required` and so on; leave `authorization` and `container` alone). `cbx:braintree-request` bubbles before each Pay: `event.detail.options` are those of `requestPaymentMethod()`, with `threeDSecure` (`amount`, `email`, `billingAddress` from the order; add `additionalInformation`). A bank that could not confirm the buyer gets no charge. On the server, `onCbxBraintreeChargeRequest(&$input, $ctx)` changes the input of the charge (`chargePaymentMethod`: `paymentMethodId`, `transaction`; keep `amount` and `orderId`), and `onCbxBraintreeNotification($kind, $subject, $orderId)` fires for every verified webhook (`$subject` is the notification's `SimpleXMLElement`, `$orderId` 0 where the transaction is not this store's) - for a store's own handling of disputes:

  ```js
  document.addEventListener('cbx:braintree-options', (event) => {
    event.detail.options.card.cardholderName = { required: true };
  });
  ```
- **Square** is the part `square.php` of `commerce2payment` (override it in `templates/commerce2payment/`): the test-mode notice `.commerce2-square-testhint` and `[data-square-card]`, where `configbox/payments/squarecard` attaches Square's card form (Web Payments SDK) with the attempt's application id and location (`$this->clientPayload['applicationId']`, `['locationId']`). The card's inputs are in Square's frame, where `custom.css` doesn't reach; the box itself is `.commerce2-square-card` in `payment.css`. `cbx:square-options` bubbles from `[data-square-card]` before the form is made (again when the page turns light or dark): `event.detail.options` are the options of Square's `payments.card()` (`style` starts with the page's colours under Square's selectors `input`, `.input-container`, `.message-text` and so on; `postalCode` with the billing postcode). `cbx:square-verification` bubbles before each Pay: `event.detail.details` are the verification details of `card.tokenize()` (`amount`, `currencyCode`, `intent`, `billingContact` from the order, `customerInitiated`, `sellerKeyedIn`), with which Square runs the bank's check. On the server, `onCbxSquarePaymentRequest(&$request, $ctx)` changes the CreatePayment request (`source_id`, `amount_money`, `location_id`, `reference_id`, `note`, `buyer_email_address`; keep `amount_money`, `reference_id` and `idempotency_key`), and `onCbxSquareNotification($type, $event, $orderId)` fires for every verified webhook (`$event` the decoded notification, `$orderId` 0 where the payment is not this store's):

  ```js
  document.addEventListener('cbx:square-options', (event) => {
    event.detail.options.style['.input-container'].borderRadius = '12px';
  });
  ```
- Nexi Checkout in the shop is the part `nexi.php` of `commerce2payment`: the test-mode notice `.commerce2-nexi-testhint` and the frame's place `#commerce2-nexi-checkout[data-nexi-checkout]` (keep the `id`: Nexi's script mounts into it). `configbox/payments/nexicheckout` adds `has-provider-button` to `.commerce2-card-form`, which hides `.commerce2-pay-button`: the frame has Nexi's own Pay button. The fields are in Nexi's frame, where `custom.css` doesn't reach.
- **The look of Nexi's checkout:** `cbx:nexi-options` bubbles from `#commerce2-nexi-checkout` before the frame is made; `event.detail.options` are the options of `Dibs.Checkout` (`checkoutKey`, `paymentId`, `containerId`, `language`, `theme`). The `theme` starts with the page's `--cb-text`, `--cb-primary`, `--cb-link`, `--cb-radius-control` and font; Nexi's keys are `textColor`, `primaryColor`, `linkColor`, `backgroundColor`, `fontFamily`, `buttonRadius`, `buttonTextColor` and others. A theme set in Nexi's portal wins over it. Leave `checkoutKey`, `paymentId` and `containerId` alone:

  ```js
  document.addEventListener('cbx:nexi-options', (event) => {
    event.detail.options.theme.buttonRadius = '999px';
  });
  ```

- **The look of Mollie's card fields:** they sit in Mollie's frames and take the `--cb-*` tokens, light and dark. `cbx:mollie-options` bubbles before the fields are made, and again when the page turns light or dark: `event.detail.styles` are the `styles` of Mollie's components (`base`, `valid`, `invalid`), `event.detail.options` the options of `Mollie()` (`locale`, `testmode`; first time only). Register the listener on `document` before the payment page's script runs:

  ```js
  document.addEventListener('cbx:mollie-options', (event) => {
    event.detail.styles.base.fontSize = '18px';
  });
  ```

- **Apple Pay** is the part `applepay.php` (the amount) with `applepaybutton.php` in it (Apple's button and the texts around it; Mollie's part uses it, too). `.commerce2-applepay[data-state]` is `loading`, `ready`, `busy` or `unavailable`, and `payment.css` shows the parts of a state. `[data-applepay-button]` is the button's place. `cbx:applepay-options` bubbles from there before the button is made, and again when the page turns light or dark: `event.detail.button` is Apple's button. With Stripe these are the options of the Express Checkout Element, and `event.detail.elements` those of Stripe's `elements()` (first time only). With Mollie they are `{style, type, locale}` of `<apple-pay-button>`, and `event.detail.request` is Apple's `ApplePayPaymentRequest` for the sheet; the amount that is charged stays the order's. Keep Apple's rules for its button. Register the listener on `document` before the payment page's script runs:

  ```js
  document.addEventListener('cbx:applepay-options', (event) => {
    event.detail.button.buttonType = { applePay: 'order' }; // Stripe; with Mollie: event.detail.button.type = 'order'
  });
  ```

- **Another processor for Apple Pay:** a folder `applepay_processors/<key>/` in the customization folder with a `processor.php`, whose class `Commerce2ApplepayProcessor<Key>` extends `Commerce2PaymentProviderBase` (`getKey()` returns `applepay`). `getTitle()` and `renderSettings($settings)` are its choice and its fields in the settings, `getSettingKeys()` the names of those fields, `getClientAssets()` names in `config.module` the script module that puts the button into its place, and `startPayment()`, `confirmPayment()` and `handleCallback()` are a provider's. `ownsWebhook(Commerce2PaymentCallback $req)` says which webhook calls are its own. A folder with the key `stripe` or `mollie` replaces ours.
- **Which methods of a provider the store offers:** a provider that returns a list from `getMethodChoices()` (`id => {title, default, help}`) gets the tick list with `renderMethodChoices($settings)` in its settings, stores it as `method_<id>` (add `getMethodSettingKeys()` to `getSettingKeys()`) and asks `isMethodOffered($id, $settings)`. A provider in the customization folder can use it. To add a method to the list of a shipped one, extend its class there.
- **Redsys** is the part `redsys.php` (override it in `templates/commerce2payment/`): the methods are radios `input[name="method"]` (`card`, `bizum`, or `redsys` for Redsys's page) in `.commerce2-redsys-methods` with a `[data-method]` on each label; `.commerce2-redsys-card` holds the card's fields, a `[data-redsys-field="card-number|card-expiration|cvv"]` each, with the element `#redsys-card-number`, `#redsys-card-expiration`, `#redsys-cvv` for Redsys's frame. Keep those ids, the hidden `#redsys-token` and `#redsys-error` (Redsys's script writes into them) and `#redsys-pay-button`, where Redsys's own pay button sits hidden: the page's Pay presses it. Redsys's error codes of the fields show in `.commerce2-redsys-field-error`, in the texts of the panel's `data-errors` (keys `COMMERCE2_PAYMENT_REDSYS_ERROR_*`).
- **The look of Redsys's card fields:** Redsys takes CSS text for its frames, which `configbox/payments/redsysinsite` makes from the `--cb-*` tokens. `cbx:redsys-options` bubbles from `.commerce2-redsys-card` before the fields are made (for every try, and when the page turns light or dark): `event.detail.styles` holds `box` (the card number's container), `input` (the card number), `field` (expiry and code) and `button` (Redsys's hidden button), `event.detail.placeholders` holds `number`, `expiry` and `cvv`. Each frame's page keeps the browser's 8 px margin, which the default styles take back with `margin:-8px`. Register the listener on `document` before the payment page's script runs:

  ```js
  document.addEventListener('cbx:redsys-options', (event) => {
    event.detail.styles.input += 'font-size:18px;';
    event.detail.placeholders.number = '';
  });
  ```

- Stripe's card fields are in Stripe's own frame, where `custom.css` doesn't reach. They take the `--cb-*` tokens (`--cb-primary`, `--cb-surface`, `--cb-text`, `--cb-text-muted`, `--cb-field-border`, `--cb-danger`, `--cb-radius-control`), light and dark. To change more, listen for `cbx:stripe-options`, which bubbles from `#commerce2-stripe-element` (on the classic payment result page from `.stripe-element-slot`) before the fields are made and again when the page turns light or dark: `event.detail.elements` are the options of Stripe's `elements()` (`appearance`, `locale`, `fonts` - empty by default), `event.detail.payment` those of the Payment Element (`layout`, `wallets`, `defaultValues.billingDetails` with the order's billing address …; first time only). Register the listener on `document` before the payment page's script runs.
- **TWINT (Worldline)** is the part `worldlinetwint.php` of `commerce2payment` (override it in `templates/commerce2payment/`), with `configbox/payments/worldlinetwint` as its module. Keep the hooks: `[data-twint-root]` around it, the steps `[data-twint-step="start"]` and `[data-twint-step="code"]`, the image `[data-twint-qr]`, the code `[data-twint-token]`, the line `[data-twint-status]`, the button `[data-twint-renew]` and the texts in `script.commerce2-twint-texts`. An open code is in `$this->clientPayload['twint']` (`qrCode` as a data URI, `pairingToken`, `shownAt`), so a reload shows it again. Two events bubble from `[data-twint-root]`: `cbx:twint-code-shown` (`detail.pairingToken`, `detail.qrCode`) when a code appears and `cbx:twint-code-expired` when the wait for the app ran out. The QR code stands on white in both schemes, as scanners need; everything else takes the `--cb-*` tokens. The request to Worldline: event `onCbxWorldlinePaymentRequest`.
- **Saferpay** pays on the shop's page by default (input_mode `embedded`): the part `saferpayfields.php` of `commerce2payment` (override it in `templates/commerce2payment/`) holds the test hint `.commerce2-saferpay-testhint` and `[data-saferpay-form]` with one box `[data-saferpay-field="cardnumber|expiration|cvc"]` per field. Its placeholders keep Saferpay's ids `fields-card-number`, `fields-expiration` and `fields-cvc` and need a height; `configbox/payments/saferpayfields` replaces them with Saferpay Fields' frames, where `custom.css` doesn't reach (the boxes are `.cb-hosted-field` in `payment.css`, `.is-focused` / `.is-invalid` set by the module, the error line `.commerce2-saferpay-field-error`). `cbx:saferpay-options` bubbles from `[data-saferpay-form]` before the fields are made and again when the page turns light or dark: `event.detail.options` are the options of `SaferpayFields.init()` (`style` - CSS text per Saferpay selector, starting with the `--cb-text`, `--cb-text-muted` and `--cb-danger` colours -, `language`, `placeholders`; add `cssUrl` for a style sheet of your own). `[data-saferpay-drawn]` counts the drawings. Where the bank asks for its check, Saferpay's 3-D Secure page opens in `.commerce2-saferpay-challenge` inside `#commerce2-3ds-container`; its end comes back to the webhook address with `sfp_frame=1` and tells the page by `postMessage`. On the server, `onCbxSaferpayTransactionRequest(&$request, $ctx)` changes the `Transaction/Initialize` request (`Payment`, `Payer`, `ReturnUrl`, `RedirectNotifyUrls`, `Authentication`; keep `PaymentMeans` and the addresses). With input_mode `hosted` the customer pays on Saferpay's page (ACTION_REDIRECT) instead; its look is Saferpay's - a *Payment Page configuration* in the Saferpay Backoffice, named in the request's `ConfigSet` through the event `onCbxSaferpayPaymentPageRequest`, which changes the request to `PaymentPage/Initialize`. The return and the notification name the ledger row (`payment_id`) and a key only the store can make (`sfp_key`).
- **Authorize.net** pays on the shop's page by default (input_mode `embedded`, Accept.js): the part `authorizenetcard.php` of `commerce2payment` (override it in `templates/commerce2payment/`) holds the test hint `.commerce2-authorizenet-testhint` and `[data-authorizenet-card]` with the shop's own card fields - it renders the shared part `cardfields` (`#cc_number`, `#cc_exp`, `#cc_cvc`) and adds the billing postcode `#cc_zip` (`data-card="zip"`, filled from `$this->clientPayload['postalCode']`). These are page inputs, styled by `custom.css` like any other. `configbox/payments/authorizenetaccept` sends them with Accept.js: before that the bubbling, cancelable event `cbx:authorizenet-card` fires on the part (`event.detail.secureData` - `authData` and `cardData` as `Accept.dispatchData()` takes them; `preventDefault()` stops the payment), after it `cbx:authorizenet-nonce` (`event.detail.response`, Accept.js's answer). On the server, `onCbxAuthorizenetTransactionRequest(&$request, $ctx)` changes the `createTransactionRequest` that charges the nonce (keep `payment.opaqueData`, `amount` and `order.invoiceNumber`). With input_mode `hosted` the part is `authorizenet` (`views/commerce2payment/tmpl/authorizenet.php`, the test hint and the line before the customer is sent on) with the module `configbox/payments/authorizenethosted`, which posts the form token to Authorize.net's payment form. Before posting it fires the bubbling, cancelable DOM event `cbx:authorizenet-form` on the part (`detail`: `action`, `fields`, `target`); `preventDefault()` keeps the customer on the page, e.g. to open the form in a frame of your own with the token in `fields.token`. The request for the token goes through `onCbxAuthorizenetHostedPageRequest`. Authorize.net's webhook address has no query string: the shared webhook asks the published providers' `recognizesWebhook($req)` when a message names no `provider_key` - a provider of your own with the same restriction implements it. Its return and cancel addresses carry no `&` either (Authorize.net cuts them there): they go through the task `commerce2payment.relay`, whose one parameter `to` is the base64url-encoded query of the handleReturn or cancel address (`Commerce2ProviderAuthorizenet::relayUrl()`).
- **Why a card was declined.** A provider's declined outcome may carry a reason code; the payment page shows the matching text of `texts.declineReasons` in its bridge data (`incorrect_cvc`, `expired_card`, `insufficient_funds`, `invalid_card`, `authentication_required`, `card_not_supported` - keys `COMMERCE2_PAYMENT_DECLINED_CVC`, `_EXPIRED`, `_FUNDS`, `_INVALID_CARD`, `_AUTHENTICATION`, `_NOT_SUPPORTED`, overridable in `overrides.ini`) and the general text for any other code.
- **PayU** is the part `payu.php` of `commerce2payment` (override it in `templates/commerce2payment/`): the test-mode notice `.commerce2-payu-testhint`, the panel `[data-payu-form]` (its `data-error` is the line for a card PayU could not read, key `COMMERCE2_PAYMENT_PAYU_ERROR_CARD`), the fields `[data-payu-field="number|date|cvv"]` with the elements `#payu-number`, `#payu-date` and `#payu-cvv`, where `configbox/payments/payusecureform` renders PayU's Secure Form inputs (keep those ids), and `.commerce2-payu-field-error`. The inputs are PayU's frames, where `custom.css` doesn't reach: their colours come from the `--cb-*` tokens and follow the page's light or dark scheme. `cbx:payu-options` bubbles from `[data-payu-form]` before the fields are made: `event.detail.options` is what every field gets (`style` with `basic`, `invalid` and `placeholder`, `lang`; add `fonts`), `event.detail.fields.number|date|cvv` what one field gets (e.g. `placeholder`, `label`, `cardIcon`) - see PayU's Secure Form documentation. Pay tokenizes the card and posts the token to `/confirm`; PayU's page of 3-D Secure (`payload.step` `threeds`) loads in a hidden frame `.commerce2-payu-challenge` in `#commerce2-3ds-container` and shows instead of the form only when the bank asks the customer. On the server, `onCbxPayuOrderRequest(&$request, $ctx)` changes the body of `POST /api/v2_1/orders` (e.g. `description`, `buyer`, `products`, `additionalDescription`; keep `totalAmount`, `currencyCode`, `extOrderId`, `notifyUrl`, `continueUrl` and `payMethods`), and `onCbxPayuNotification($order, $orderId)` fires for every notification whose signature is the POS's (`$order` the notification's `order` array, `$orderId` 0 where it is not this store's order). Its extOrderId names the ledger row and a key only the store can make (`Commerce2ProviderPayu::extOrderIdOf()`).
- **A provider offered in some currencies only** answers `getCurrencies($settings)` with the ISO codes it takes (TWINT: `['CHF']`; Saferpay: its setting **Currencies**; Authorize.net and PayU: their setting **Currency**); the checkout leaves it out for an order in another currency. A provider without the method is offered in every currency.
- **The payment page's form flow, per provider:** `config.formTitle` replaces the page's heading, and `config.waitSeconds` how long the page keeps asking for the result after Pay (the default is about two minutes) - TWINT waits five minutes, the time the customer has to confirm in the app.
- Klarna is the part `klarna.php` of `commerce2payment`: the sentence above and `#commerce2-klarna-widget`, where Klarna draws its own frame (`custom.css` doesn't reach into it). An own part keeps the element with that id. `configbox/payments/klarna` fills it and opens Klarna's window. To change what Klarna is asked for, listen on `document` for `cbx:klarna-options`, which bubbles from `#commerce2-klarna-widget` once, before the widget is made: `event.detail.load` are the options of `Klarna.Payments.load()` (`payment_method_categories`, `instance_id` ...), `event.detail.authorize` those of `authorize()`. Example: `event.detail.load.payment_method_categories = ['pay_later'];`
- A provider whose window reports back to the page that opened it sets `opensWindow` in `getClientAssets()`. The payment page then goes out with `Cross-Origin-Opener-Policy: same-origin-allow-popups`, whatever the site sends otherwise.
- **The store's own font in Stripe's fields.** By default Stripe gets no font file and draws its fields in the system font. A store whose server sends its font files with `Access-Control-Allow-Origin` (Stripe loads them from `https://js.stripe.com`), or that has a stylesheet with `@font-face` rules on a host that allows it, hands it over in the event - one font file, or `cssSrc` for a stylesheet:

  ```js
  document.addEventListener('cbx:stripe-options', (event) => {
    const { elements } = event.detail;
    // Only on the first call: the change to light or dark hands over the appearance alone
    if (elements.fonts) {
      elements.fonts.push({ family: 'Store Sans', src: 'url(https://fonts.example.com/store-sans.woff2)', weight: '400' });
      // or: elements.fonts.push({ cssSrc: 'https://fonts.example.com/store-sans.css' });
    }
    elements.appearance.variables.fontFamily = "'Store Sans', system-ui, sans-serif";
  });
  ```

  Without CORS on that host the browser refuses the file and the console shows an error on every payment page - the reason the core hands none over.
- **Stripe's fields start with the order's billing address** (`$this->billingDetails` of `commerce2payment`, written into `#commerce2-payment-bridge-data` as `billingDetails`; on the classic result page `data-billing-details` of `.cbx-onsite-payment`, handed to the client module as `hooks.billingDetails`). Change it in the event (`event.detail.payment.defaultValues.billingDetails`), or on the server by overriding the view's `getBillingDetails()`.
- **Errors at the field, not twice.** A declined card (`card_error`) and a wrong entry (`validation_error`) are left to Stripe's field; `.commerce2-bridge-error` (classic: `.cbx-onsite-message-error`) opens only for what belongs to no field. Its texts are `COMMERCE2_PAYMENT_DECLINED_TITLE` / `COMMERCE2_PAYMENT_DECLINED_TEXT` (overrides.ini).
- The line with the test card numbers (`.commerce2-card-testhint`) shows only while the provider's `isTestMode($settings)` says so: always for the simulated card, for Stripe with a `pk_test_` key. Own providers answer it by overriding the method.

### The order summary and its tax

| Part | What it needs on `$this` |
|---|---|
| `summary` (`commerce2checkout`) | `$this->figures` (finished net, tax per rate, gross), `$this->taxTreatment`, `$this->showNetPrices`, `$this->summaryShippingAddressId`. Keep `.commerce2-summary-figures[data-tax-treatment][data-shipping-address-id]`: the script replaces it when the address changes |
| `summarylines` (`commerce2checkout`) | `$this->cart->positions`, `$this->figures->lines[$key]` (`net`, `gross`; null without prices), `$this->showLineDetails`. Quantities: `ConfigboxCurrencyHelper::getFormattedInteger()` writes "1,000" in the language's way |
| `default` (`checkout`, the [classic checkout](classic-checkout.md)) | `$this->canGoBackToCart` and `$this->backToCartUrl` for the link `a.cb-checkout-back`; the link has no part of its own |

Product, delivery and payment fee are taxed for one place: the delivery address; without an address, the place
in the customer's account. `Commerce2FreezeService::documentTreatment()` decides the place, `lineTax()` and
`feeFor()` apply it, on this page and in the quote and order it becomes.

- **To change the rate**, use the back office's rates per country, state, county and city. There is no event for a
  line's tax: the same rate is asked for by the cart, the checkout, the quote and the order, and an event in one
  of them would show a tax the stored order does not have. A store that gets its rates elsewhere replaces the
  method behind `ConfigboxPrices::findRateForPlace()`, `findRate()` of the service `Pricing\Tax\PlaceTaxes`
  ([Service classes](../com_configbox_service_classes.md)).
  Classic orders read the rates stored with the order, so such a store needs Commerce or writes its rates into the
  back office.
- **Do not** change `tax_rate`, `tax_amount` or the totals of a stored quote or order, or calculate a tax in a
  template: page, PDF, e-mail, payment and webhook all read the stored figures.
- **After it is ordered**, react to a [webhook](../../technical/com_configbox_webhooks.md#events) instead of changing
  the figures.

The override paths per platform are in [Overriding views and templates](../com_configbox_overriding_views_and_templates.md); scripts in [Assets and AMD](../com_configbox_assets_and_amd.md).

## Settings that change it

| Setting | Where | Effect |
|---|---|---|
| Commerce mode, classic cart buttons | Commerce switch | Whether the pages are reached |
| **Enable checkout**, **Enable Quotation Request** | Customer group | Check out now, Request a quote |
| **Pricing of new quotes**; a partner's **Pricing** and **May place orders** | Settings › Quotes; company record | Prices on request; Create order for customer |
| A company member's limits | Customer area › Company | Over-limit orders become quotes |
| **Partners need to name their customers** | Settings › Sales partners | The customer picker |
| Payment providers | Settings › Payment Methods | The Payment section; a provider that pays online makes the button **Pay** and the order wait for the payment |
| **Company accounts may order without paying first** (`order_on_account`) | Customer group | People ordering for a company account of the group order on account: no payment method, the order is invoiced. Sales partners always do |
| `provisional_order_retention_days` | Commerce settings (`ConfigboxCommerce2Settings`, default 7) | How long a payment that was never made keeps its hidden row |
| **Offer delivery methods in the checkout** (`checkout_delivery_methods`), carriers under Commerce › Carriers | Settings › Shipping; Commerce › Carriers | The section Delivery and what it offers |
| **Customer fields**, Account column | Settings › Customer fields | Address fields |

## Easy to overlook

- A visitor asks for a quote and orders without signing in. Whether somebody has an account already is said only after they entered the address.
- The view is still called `commerce2exit`, and its classes `commerce2-exit-*`; overrides of its parts keep working.
- With prices hidden there is no figure anywhere on these pages, and no note either.
- Flows: [From product to order](flows.md#from-product-to-order-by-commerce-mode),
  [Requesting a quote](flows.md#requesting-a-quote-and-turning-it-into-an-order),
  [Buying as a team](flows.md#buying-as-a-team-with-limits-and-approval).
