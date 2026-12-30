---
description: "Sign-in, the classic customer account, the classic quote request and Save cart for designers: the sign-in card and its links, account, order history, profile, registration, the quote request and its thank-you page, saved carts, states, messages and settings."
---

# Sign-in, classic account and classic quotes

The pages a shopper of a store without Commerce uses around the cart: signing in, the customer
account with its order history, requesting a quote and saving a cart for later. The sign-in card is
also used with Commerce. US-5.3 to US-5.5, US-6.1 to US-6.3, US-7.1 to US-7.6.

| | |
|---|---|
| **Views** | `user` (layouts `default`, `login`, `register`, `editprofile`; the card `loginform`), `userorder`, `position`, `rfq`, `rfqthankyou`, `saveorder`, `terms`, `refundpolicy`, `loginrequired` |
| **Reached from** | The host's account and sign-in links; the [cart's](cart.md#the-ways-out) **Request a quote** and **Save cart for later**; a visitor's **Checkout** or **Request a quote** where the store wants the sign-in first ([Checkout & quotes](checkout-and-quotes.md#checkout--quotes) asks to sign in first); **Add to a quote** in the [configurator](configurator.md#the-finish-buttons) for a guest (the sign-in dialog); the [payment result page](classic-checkout.md#the-payment-result-page) (**View your order**) |
| **Leads to** | After sign-in: the page the visitor came from, else the [partner area](partner-area.md#overview), the [customer area](customer-area.md#overview) or [the classic account](#the-classic-account); the [partner application](partner-area.md#states-before-the-area), the [company request page](customer-area.md#company) or registration; from the quote request the [thank-you page](#the-classic-quote-request); back to the [cart](cart.md) |
| **Exists when** | Sign-in: always. Account and classic quotes: Commerce off. Not on Magento. |
| **Look** | The quote request, its thank-you page, Save cart, the customer form, the address page and the registration are in the storefront design (`storefront.css`, `checkout.css`, `customerform.css`, `login.css`). The sign-in card uses the tokens (`login.css`) on Bootstrap controls. The order's page (`userorder`) is in the storefront design too. The account page is older Bootstrap markup, not yet in the storefront design. |
| **Templates** | `views/user/tmpl/`: `default` (account, + `account_address`, `account_orders`, `account_links`, `account_connections`), `login`, `loginform` (the sign-in card, page and dialog), `register`, `editprofile`; `views/userorder/tmpl/default.php` (+ `buttons`, `orderaddress`, `notfound`); `views/position/tmpl/default.php` (a line's details); `rfq`, `rfqthankyou`: `default` + `tracking_code`; `saveorder`: `default` (+ `intro`, `tracking_code`) and the dialog over the cart `dialog` (+ `dialog_form`, `intro`, `dialog_sign_in_prompt`, `dialog_saving`, `dialog_saved`, `dialog_buttons`; see [Cart](cart.md#save-cart-in-a-dialog)); `terms`, `refundpolicy`, `loginrequired`: `default` |
| **Root element** | `div.cb-content.kenedo-view.view-<view>` (`view-user`, `view-userorder`, `view-rfq` ...); sign-in card `.cb-login` (`.cb-login--modal` in the dialog) > `.cb-login-card`, `.cb-login-title`, `.cb-login-field`, `.cb-login-submit`, `.cb-login-passkey`, `.cb-login-register`; registration `.cb-register-form`; the rest Bootstrap (`btn`, `form-control`, `form-floating`) |
| **Styles** | `user`: `assets/css/login.css` (tokens on Bootstrap controls), `tom-select.bootstrap5.css`; the embedded customer form brings `customerform.css`; `rfq`, `rfqthankyou`, `saveorder`: `assets/css/storefront.css`, `assets/css/checkout.css`; `userorder`: the same two (`checkout.css` for the order's table) plus `assets/css/userorder.css`; `position`, `terms`, `refundpolicy`, `loginrequired`: no stylesheet of their own (Bootstrap and `general.css`) |
| **Scripts** | `user`: once `configbox/user::initUserPage`, `configbox/signout::initSignOut`, `configbox/loginForm::initLoginForms`; `rfq`: `configbox/rfq::initRfqPage`; `saveorder`: `configbox/saveorder::initSaveOrderPage` (the page), `configbox/saveorder::initSaveCartDialog` (the dialog, bound by the cart); the sign-in dialog elsewhere: `configbox/loginModal` (`assets/javascript/loginModal.js`, opened by **Add to a quote** for a guest and when a server answer is `LOGIN_REQUIRED`; it shows ConfigBox's card whatever the setting **Sign-in page** (`login_page`) says) |
| **Requests** | Pages `option=com_configbox&view=user` (`layout=login`, `register`, `editprofile`), `view=userorder&order_id=`, `view=rfq` ([`/en/cart/request-quote`](step-addresses.md)), `view=rfqthankyou&order_id=` (`/en/cart/quote-requested/<id>`), `view=saveorder` ([`/en/cart/save`](step-addresses.md)) (the dialog: task `saveorder/getSaveDialog`), `view=terms`, `view=refundpolicy`; tasks below |
| **Data** | Sign-in card: links and switches from `ConfigboxLoginHelper` (`$this->registerLinks`, `$this->areaLinks`); account: `$this->customer` (`ConfigboxUserData`) and `$this->orderRecords` (`ConfigboxOrderData[]`); order page and thank-you page: `$this->orderRecord` (`ConfigboxOrderData`); quote request and Save cart: the customer form, already rendered. See [Data](#data) |
| **Texts** | Sign-in: `LOGIN_*` (most with an English default, `KText::_('LOGIN_CLOSE', 'Close')`); account `ACCOUNT_*`, `AGENT_*`, `API_*`; older pages use English text as the key. Override in `language_overrides/<tag>/overrides.ini` |

## Questions for this screen

Ask these after the [nine questions](../com_configbox_storefront_design.md#1-questions-to-ask-before-designing-a-screen)
about the store. If nobody answers, use the defaults in brackets.

1. Which page: sign-in, registration, the account, an order, the quote request, its thank-you page or
   **Save cart**? *(design the one asked for; they share the form fields)*
2. Does the store use CBX's **sign-in page** or the website's own? *(CBX's)*
3. Does the sign-in page also invite **sales partners** and **direct customers** to apply? *(no)*
4. Is a second sign-in step required? *(no)*
5. After a quote request: can the quote be **downloaded at once**, or does the store send it later? *(later)*
6. Does the store offer **invoices** for download? *(no)*

The wording of this screen, text by text: [Default texts](texts/classic-quotes-and-account.md).

## What it looks like

Pictures taken in a demo store, in light and dark (the docs show the one that matches your reading theme). They show one variant each; the text below covers the others.

![The sign-in card: e-mail, password with Forgot your password and a show-password button, Keep me signed in, Sign in, Sign in with a passkey, and under "New here?" the link cards Become a sales partner and Open a customer account.](img/sign-in-1440.webp)

*The sign-in card · wide screen, 1440 px*

![The sign-in card on a phone, full width.](img/sign-in-390.webp)

*The sign-in card · phone, 390 px wide*

## Sign-in

A card at most 440px wide (`.cb-login-card`) with panels for the password, the second step and
password recovery. Busy labels: "Signing in...", "Checking...", "Waiting for your passkey...". A
problem with a field shows under that field ("Please fill in this field.", "Login failed. Please
check your email address and password."); anything else goes into a red box at the top of the form
(`role=alert`), such as a cancelled or unsupported passkey. The second step offers three ways to
confirm and a note for a lost phone.
"Keep me signed in" only where the platform supports it.

Under the card, "New here?" and link cards:

- **Become a sales partner** – "Sell our products to your customers." While sales partners are on.
- **Open a customer account** – "Order for yourself or your company." Hidden only when Commerce is
  on and direct customers are off. It leads to the company request page with Commerce on and
  company accounts *On request*, else to registration.

Signed in, the card shows the initials, "Welcome back" and links to the areas. "You are already
signed in." on the sign-in page itself. Below 520px the card loses padding and its title shrinks.

## The classic account

`user`, layout `default`: "Your account" with the signed-in bar, then **Addresses** (billing and delivery
address side by side from 768px, **Change**), "Order history", the links to "Account security" and "Use an
AI assistant with your account", and the connected assistants. Every layout of `user` (the account, the
profile, sign-in, register) loads `storefront.css` and follows the store's colour scheme; the account page's
own rules are in `login.css` (`.cb-account-page`, `.cb-account-title`, `.cb-account-table`, `.cb-account-links`).

The account page is made of parts, each overridable alone: `account_address.php` (one address card; reads
`$this->accountAddressKind`, `billing` or `delivery`, which `default.php` sets before each of the two
calls), `account_orders.php` (Order history), `account_links.php` (the two links) and
`account_connections.php` (connected assistants and Agent activity).

| Variant | When | What changes |
|---|---|---|
| `account-temporary` | The visitor has no real account yet | "Your account is temporary, when you provide your address, we set you up with a permanent customer account and send your password via email." instead of addresses |
| `order-history` | Always | Order ID, Date, Total, Status, Actions (Display, Remove, **Download invoice**); **Total** only while prices are shown; Download invoice once the invoice is released, with **Enable Invoicing** |
| `connected-assistants` | AI agents are switched on and the customer connected one | "Connected assistants" and "Agent activity" |
| `signed-in-bar` | The login layout, signed in | "Signed in as" with links to the areas |

Also: `editprofile` (the customer form in its Profile form, **Close** and **Save**), `register`
("The password confirmation does not match the password."; "Preferred currency" when customers may
switch currency), and links to "Account security" and "Use an AI assistant with your account".

`userorder` shows one order: "Order %s", the order record in a card with **Details** per line, beside it
the address and "Status of your order is %s." (under 992px the address comes first, then the order record, then the status), then **Go to your customer account**, and **Checkout** for a quotation that can still be ordered.
"This order does not exist." when it is not found. `position` is a cart or order line in full, in a
dialog: title, SKU, configuration code, picture, the selections with "Show all", base price and
total.

## The classic quote request

| Page | What is on it |
|---|---|
| `rfq` | "Get a quotation": the customer form (Quotation), a comment, **Back to cart**, **Get Quote**. The only form that offers "Set up an Account" as a choice (with a popover: "With an account you can access your quotation requests and orders. You get your password via email."). |
| `rfqthankyou` | "Thank you", then one of three, by the customer group: "Thank you, your quotation is ready to download." with **Download** (**Automated quotation download**); "Thank you for your quotation request. We sent you an email with your quotation attached." (**Quote PDF attachment in notification**); or "Thank you for your quotation request. We will process your request and get back to you." Always the last one where the cart's prices are hidden: the request waits as "Quotation requested", without a PDF or an amount, until the store sends it. Then **Continue Shopping** (with a list set) and **Go to account page** (signed in). Shown for the visitor's own request; without its number the page is not found. |
| `saveorder` | "Save Cart": one line on what saving does, the customer form (Save Order), **Back**, **Save**. The page is for direct links and a browser without JavaScript: the cart's link opens [the dialog](cart.md#save-cart-in-a-dialog) |

Field problems show on the fields of the customer form; every other error on these pages is a
browser alert ("A system error occurred. Please try again later.", "Login failed.", "Cart data not
found."), and the buttons show no busy state. A redesign should move both into the storefront's
dialog and busy buttons. Flow:
[Requesting a quote](flows.md#requesting-a-quote-and-turning-it-into-an-order).

## Other pages

- `terms`, `refundpolicy`: "Terms and Conditions" or "Refund Policy" and the store's text. An empty
  text leaves just the heading.
- `loginrequired`: "Please sign in to configure this product." and **Sign in**.

## Interactions

What each control does, what the visitor sees while it works, and where they end up. The sign-in
card works by XHR in place; the account, quote and Save cart pages load a new page after each action.

**The sign-in card** (the sign-in page and the sign-in dialog)

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Sign in** | Checks the two fields in the browser, then sends them (XHR `user` › `loginUser`) | An empty field gets "Please fill in this field." under it and the first one takes the focus; nothing is sent. Sending: the button is disabled with a spinner and "Signing in...". A wrong password: "Login failed. Please check your email address and password." under **Password**. Too many tries ("Too many sign-in attempts. Please wait a few minutes and try again.") or a suspended account ("An administrator of your company suspended this account. Please contact them if you need access again.") show in the red box at the top of the form. | On the page: the address the visitor came from, else their first area ([partner area](partner-area.md#overview), [customer area](customer-area.md#overview), or [the classic account](#the-classic-account)). Where the store wants this account to set up a second sign-in step, the [Account security](customer-area.md#account) page comes first. In the dialog: see below. An account with a second step: the panel "Confirm it is you". | Same |
| The eye beside **Password** | Shows the password as text, and back | The label switches between "Show password" and "Hide password"; the eye is crossed out while the text shows | Focus returns to the password field | Same |
| **Forgot your password?** | Swaps to the panel "Set a new password"; an e-mail address typed above is copied over | None | Focus in **Email Address** | Same |
| **Send the code** | Asks for a code by e-mail (XHR `sendPasswordChangeVerificationCode`) | Empty: "Please fill in this field." in the panel's red box. Sending: disabled with a spinner. A refusal: its reason in the red box | The second part: the note "We have sent a verification code to your email address. Please enter the code and pick a new password.", **Verification Code**, **New password**, **Save and sign in**; focus in the code field | Same |
| **Save and sign in** | Sets the new password and signs in (XHR `changePasswordWithCode`) | Disabled with a spinner; a refusal in the red box | As after **Sign in**, or the second step where the account has one | Same |
| **Back to sign in** | Back to the password panel; a second step that was waiting is cancelled | None | Focus in **Email Address**; the password is emptied when coming from the second step | Same |
| **Sign in with a passkey** | Uses the e-mail address above, then the browser's passkey prompt | "This browser cannot use passkeys. Please sign in with your password." where it cannot; busy "Waiting for your passkey..."; "The passkey was not used. You can try again." when the prompt was closed | As after **Sign in** | Same |
| **Confirm and sign in** (second step) | Sends the code (XHR `verifySecondStep`) | Empty: "Please fill in this field." in the red box. Busy "Checking...". A wrong code: the reason in the red box and the code selected for retyping | As after **Sign in**. A step that took too long or had too many wrong codes goes back to the password panel with the reason, the password emptied and focused. | Numeric keypad |
| **Use the authenticator app instead**, **Use a backup code instead**, **Use a passkey instead** | Switches the way to confirm; only the ways the account has are offered | The lead changes: "Open your authenticator app and enter the six-digit code it shows for this shop.", "Enter one of your backup codes. Each code works once." or "Use your passkey to confirm it is you." | Focus in the code field, or on **Use my passkey** | Same |
| **Use my passkey** | The browser's passkey prompt | Busy "Waiting for your passkey..."; "The passkey was not used. You can try again." | As after **Sign in** | Same |
| **Use another way to confirm** | Hands over to the website's own page for a factor only it can check | Disabled while it asks | The website's page | Same |
| **Become a sales partner** | Loads the sales partner application | Normal link | [The application page](partner-area.md#states-before-the-area) | Same |
| **Open a customer account** | Loads the way to an account the store offers | Normal link | The [company request page](customer-area.md#company) (Commerce on, company accounts *On request*), else registration (on Magento, Magento's own) | Same |
| **Log out** (signed in) | Signs out of the store and the website | Disabled, "Logging out..." | The store's home page | Same |
| **Partner area**, **Customer area**, **Your account** (signed in) | Loads the area | Normal link | [Partner area](partner-area.md#overview), [customer area](customer-area.md#overview), [the classic account](#the-classic-account) | Same |

The sign-in dialog opens over the page when an action needs a signed-in customer: **Sign in** in the [cart](cart.md#the-ways-out), a way on
where the store wants visitors to sign in first, or any request whose session
ended while a store keeps the configurator for signed-in customers only. The focus starts in
**Email Address**. The ×, Esc or a click beside it closes it without signing in, and the action is
not done. Signed in, the dialog closes, the page stays as it is, the website's own "Log in" control is
replaced by its signed-in state, and the action that needed the sign-in is sent again. Where the
store wants the account security set up first, the page goes to that page instead.

**The classic account, profile, registration and order page**

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Change** (addresses) | Loads the profile | Normal link | "Your delivery and billing information": the customer form with **Close** and **Save** | Same |
| **Save** (profile) | Sends the customer form (XHR `user` › `store`) | Field problems on the fields (red border, message under each); any other refusal in a browser alert. The button shows "Saving…" | The account page | Same |
| **Close** (profile) | Loads the account page | Normal link | [The classic account](#the-classic-account) | Same |
| **Display** (order history) | Loads the record | Normal link | The order page `userorder` for placed orders and quotations; a record still at the cart stage (such as a saved cart) opens in the [cart](cart.md) | Same |
| **Remove** (order history) | Sends a form (`removeOrder`) | Normal page load | The account page again, with the website's message "Order removed." or why it could not be removed | Same |
| **Download Invoice** | Downloads the invoice PDF | The browser's download | Stays on the page | Same |
| **Account security** | Loads the account security page | Normal link | Password, authenticator app, backup codes and passkeys; the same section as the [customer area's Account tab](customer-area.md#account) | Same |
| **Use an AI assistant with your account** | Loads the AI agents page | Normal link | How to connect an assistant and what it may do; the same section as the [customer area's AI agents tab](customer-area.md#ai-agents) | Same |
| **Turn off** (Connected assistants) | Sends a form that revokes the assistant's access | Normal page load | The account page with "That assistant can no longer use your account." | Same |
| **Register** | Checks the password confirmation, then sends the form (XHR) | A mismatch: "The password confirmation does not match the password." under **Repeat Password**, nothing sent. A refusal: every field red and the reason in a red box above the buttons; typing clears both | The account page (signed in) | Same |
| **Cancel** (registration) | Loads the sign-in page | Normal link | [The sign-in card](#sign-in) | Same |
| **Go to your customer account** (order page) | Loads the account page | Normal link | [The classic account](#the-classic-account) | Same |
| **Checkout** (order page) | Loads the quotation's cart | Normal link | The [cart](cart.md) with the quotation's lines, to check out | Same |
| **Details** (a line of the order record) | Opens the line in full in a dialog | None | Closed with the ×, Esc or a click beside it | Same |

**The quote request, its thank-you page and Save cart**

| Control | What happens | Feedback | Afterwards | Phone |
|---|---|---|---|---|
| **Get Quote** | Sends the customer form and the comment (XHR `rfq` › `processQuotationRequest`) | Field problems on the fields. Other refusals in a browser alert: "A system error occurred. Please try again later.", "Login failed.", "Cart data not found." No visible busy state. | The thank-you page | Same |
| **Set up an Account** **Yes** / **No**, and its info icon | Chooses whether the quote request creates an account; the icon opens a popover with "With an account you can access your quotation requests and orders. You get your password via email." | None | None | Same |
| **Back to cart** (quote request) | Loads the cart | Normal link | [Cart](cart.md) | Same |
| **Download** (thank-you page) | Downloads the quotation PDF | The browser's download | Stays on the page | Same |
| **Continue Shopping** (thank-you page) | Loads the product list | Normal link | [Product list](product-list.md) | Same |
| **Go to account page** (thank-you page) | Loads the account page | Normal link | [The classic account](#the-classic-account), where the request is in the order history | Same |
| **Save** (Save Cart) | Sends the customer form (XHR `saveorder` › `saveOrder`) | As **Get Quote** | [Saved carts](customer-area.md#saved-carts) in the customer or partner area; with Commerce off [the classic account](#the-classic-account) and its order history | Same |
| **Back** (Save Cart) | Loads the cart | Normal link | [Cart](cart.md) | Same |
| **Sign in** (`loginrequired`) | Loads the sign-in page with the configurator as the way back | Normal link | [The sign-in card](#sign-in), ConfigBox's or the website's (setting **Sign-in page**) | Same |

The customer form on these pages behaves as in the checkout: **Same as billing**, the country lists,
**Sign in** for returning customers and the field marks are described in
[the classic checkout's interactions](classic-checkout.md#interactions).

## How it connects

| Direction | Screen | When |
|---|---|---|
| From | The website's sign-in and account links | Always; setting **Sign-in page** decides whether ConfigBox's sign-in page or the website's is used |
| From | [Cart](cart.md#the-ways-out), **Request a quote** → quote request | `cart-exits-classic`, with **Enable Quotation Request** |
| From | [Cart](cart.md#the-ways-out), **Save cart for later** → Save Cart | `cart-exits-classic`, with **Enable Save Order** |
| From | [Checkout & quotes](checkout-and-quotes.md#checkout--quotes) → sign-in page | Only where the store wants visitors to sign in first and JavaScript is off; then back |
| From | [Cart](cart.md#the-ways-out), **Sign in** → sign-in dialog | A visitor; also **Checkout** and **Request a quote** where the store wants the sign-in first |
| From | [Configurator](configurator.md#states-and-messages) → `loginrequired` | **Configurator for signed-in customers only**, a guest |
| From | [Payment result page](classic-checkout.md#the-payment-result-page), **View your order** → order page | After a classic checkout |
| To | [Partner area](partner-area.md#overview), [customer area](customer-area.md#overview) | After sign-in with no page to return to, for partner people and direct customers of a Commerce store |
| To | [Account security](customer-area.md#account) | After sign-in, when the store wants the account to set up a second step |
| To | [Partner application](partner-area.md#states-before-the-area), [company request page](customer-area.md#company) | **Become a sales partner**, **Open a customer account** (company accounts *On request*) |
| To | [Cart](cart.md) | **Back to cart**, **Back**, **Checkout** on the order page, **Display** for a saved cart |
| To | [Product list](product-list.md) | **Continue Shopping** on the thank-you page, when **Product List for continue shopping** is set |
| To | The [Account security](customer-area.md#account) and [AI agents](customer-area.md#ai-agents) pages | **Account security**, **Use an AI assistant with your account** on the classic account |

<!-- FLOWS: generated by docs/internal/tools/storefront_flows.py -->
**In these flows:** [Leaving the cart](flows.md#leaving-the-cart) · [Requesting a quote and turning it into an order](flows.md#requesting-a-quote-and-turning-it-into-an-order) · [Becoming a sales partner](flows.md#becoming-a-sales-partner) · [Accounts: classic and Commerce](flows.md#accounts-classic-and-commerce)
<!-- /FLOWS -->

## Data

What the templates have to show, where it comes from, and its shape. Each template reads from `$this`,
its view object; the view classes (in `src/Sales/Views/`: `UserOrderView.php`, `RfqView.php`,
`RfqThankYouView.php` and `SaveOrderView.php`; in `src/Customer/Views/`: `UserView.php` and
`LoginRequiredView.php`; in `src/Store/Views/`: `TermsView.php` and `RefundPolicyView.php`;
`src/Configurator/Views/PositionView.php`) declare their properties
with doc comments, so they are the list of what a template can use. The customer form, the order
record and a line's details are views of their own, described in
[the classic checkout's Data](classic-checkout.md#data).

### Data: the sign-in card

`ConfigboxViewUser::prepareLoginForm()` fills these, for the sign-in page (`layout=login`) and for the
sign-in dialog (`controller=user&task=getLoginForm`).

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `registerLinks` | The link cards under "New here?" | `ConfigboxLoginHelper::getRegisterLinks()` | Arrays with `key`, `title`, `text`, `url` |
| `areaLinks`, `signedInName`, `signedInBarHtml` | Signed in: the links to the areas, the name, the "Signed in as" bar | `ConfigboxLoginHelper::getAreaLinks()`, `getSignedInName()`, `ConfigboxUserHelper::getSignedInBarHtml()` | Arrays with `key`, `title`, `url`; string; HTML string |
| `isLoggedIn`, `loginInModal`, `offerRemember`, `offerPasskeySignIn` | Signed in or not, page or dialog, whether "Keep me signed in" and passkeys are offered | `ConfigboxUserHelper::isSignedInCustomer()`, `ConfigboxLoginHelper`, `ConfigboxAccountSecurity::supportsPasskeys()` | Booleans |
| `loginReturnUrl`, `urlLoginTask`, `loginFormAttributes` | Where to go after signing in, where the form posts, the form's `data-msg-*` texts | `ConfigboxLoginHelper::toSafeReturnUrl()`, `KLink::getRoute()`, `ConfigboxFormIssuesHelper::getFormAttributes()` | Strings |

### Data: the classic account

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `customer`, `isTemporaryAccount` | The customer with their addresses; whether the account is still temporary | `ConfigboxUserHelper::getUser()` | `ConfigboxUserData` (see [the customer form's data](classic-checkout.md#data-the-customer-form)); boolean |
| `orderRecords` | The order history, newest first: orders, quotations and saved carts of this customer | `ConfigboxModelOrders::getUserOrders()`, which loads each with `ConfigboxModelOrderrecord::getOrderRecord()` | `ConfigboxOrderData[]`; the view adds `statusString` (the status title) and `toUserOrders` (whether **Display** opens the order page rather than the cart) |
| `apiConnections`, `apiActivity`, `urlRevokeToken` | The connected AI assistants and what they did; where **Turn off** posts. Empty for a temporary account | `ConfigboxApiActivityHelper::getConnectionsForCustomer()`, `ConfigboxViewAccountagentactivity::getPanelHtml()` | Objects with `id`, `name`, `scopes`, `client_id`, `created`, `expires`, `last_used`, `revoked`, `self_named`; HTML string; string |
| `customerFormHtml` | The profile form (`layout=editprofile`), already rendered | the view `customerform`, form type `profile` | HTML string |
| `urlCustomerAccount`, `urlEditForm`, `urlSelf`, `viewAttributes` | The account page, the profile, the page itself (forms post here), the root's `data-url-after-store` | `KLink::getRoute()`, the request | Strings |

The account page also carries the sign-in card's data above (`prepareTemplateVars()` ends by calling
`prepareLoginForm()`).

### Data: the order page

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `orderRecord` | The order, when it belongs to the visitor | `ConfigboxModelOrderrecord::getOrderRecord()` | `ConfigboxOrderData` |
| `orderRecordHtml` | The order record, already rendered | the view `record` | HTML string |
| `orderStatusString` | The status title ("Ordered", "Quotation sent" …) | `ConfigboxModelOrderrecord::getOrderStatuses()` | String |
| `canCheckout`, `urlCheckoutOrder`, `urlBackToAccount` | **Checkout**, offered for a quotation (status 11 "Quotation sent" or 14 "Quotation requested"), and its address; **Go to your customer account** | the view class | Boolean, strings |

### Data: the quote request, its thank-you page and Save cart

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `customerFormHtml` (`rfq`, `saveorder`) | The customer form, already rendered | the view `customerform`, form type `quotation` or `saveorder` | HTML string |
| `cartId`, `urlCart`, `viewAttributes` (`rfq`, `saveorder`) | The cart being asked about or saved, the way back to it, the root's `data-*` attributes | the request, `KLink::getRoute()` | Integer, strings |
| `showQuotationDownload`, `showQuotationEmail`, `showRequestConfirmation`, `urlQuotationDownload` (`rfqthankyou`) | Which of the three thank-you texts shows, and the PDF's address | the customer group (**Automated quotation download**, **Quote PDF attachment in notification**) | Booleans, string |
| `orderRecord` (`rfqthankyou`) | The quotation request just made, for a conversion snippet | `ConfigboxModelOrderrecord::getOrderRecord()` | `ConfigboxOrderData` |
| `showContinueButton`, `urlContinueShopping`, `showAccountLink`, `urlAccount` (`rfqthankyou`) | **Continue Shopping** and **Go to account page** | settings, signed in or not | Booleans, strings |
| `trackingCode` (`rfq`, `rfqthankyou`, `saveorder`) | The `tracking_code` part, already rendered | the view's `tracking_code.php` | HTML string |

### Data: the other pages

| On `$this` | What it holds | Comes from | Shape |
|---|---|---|---|
| `terms` (`terms`), `refundPolicy` (`refundpolicy`) | The store's text | the store record, `ConfigboxStoreHelper::getStoreRecord()` (fields `tac`, `refundpolicy`) | HTML strings |
| `loginUrl` (`loginrequired`) | The sign-in address, with the configurator as the way back; `''` where the platform has none | `ConfigboxLoginHelper::getLoginUrl()` | String |

The classic orders, quotations and saved carts are not property-driven models, so `ConfigboxOrderData`
is their shape; the same order as the Commerce API and webhooks give it:
[`checkout-order`](../../technical/reference/webhooks/payload-checkout-order.md). The customer is the
row of the `customer` model and the store record a `store` record, both with a generated shape; see
[the classic checkout's Data](classic-checkout.md#data) for what that means for fields a store added.

To give a template more to show, override the view class or the model as
[Controllers & models](../com_configbox_overriding_controllers_and_models.md) describes, and read the
added value from `$this` in your template override.

## Technical details

Where a coding agent looks:

- Change the markup: [Overriding views and templates](../com_configbox_overriding_views_and_templates.md), with the templates in the table above.
- Restyle: [the design guide](../com_configbox_storefront_design.md) for tokens and component classes, [Assets and AMD](../com_configbox_assets_and_amd.md) for `custom.css`.
- Add behaviour: [Assets and AMD](../com_configbox_assets_and_amd.md) for your own modules, `cbViewInjected` and the jQuery event `cbLogin` (fired after a sign-in in the dialog or the customer form); server-side reactions (a quote requested, a customer registered) in [Events and observers](../com_configbox_events_and_observers.md).
- Change a text: [Language overrides](../com_configbox_language_overrides.md), with the keys above.
- Change what a request does: [Overriding controllers and models](../com_configbox_overriding_controllers_and_models.md) (controllers `user`, `rfq`, `saveorder`, `userorder`, `invoice` for Download Invoice).
- The sign-in page, the dialog and the setting **Sign-in page**: [ConfigBox's sign-in page](../../technical/com_configbox_login_page.md); the second step and passkeys: [Account security](../../technical/com_configbox_account_security.md); the connected assistants: [AI agents and order approval](../../technical/com_configbox_agent_access_and_order_approval.md) and [API tokens and scopes](../../technical/com_configbox_api_tokens_and_scopes.md).
- What the screens are for: [US-5.3 to US-5.5](../../functional/com_configbox_user_stories.md#epic-5--orders-invoices--post-purchase), [US-6.1 to US-6.3](../../functional/com_configbox_user_stories.md#epic-6--request-a-quote), [US-7.1 to US-7.6](../../functional/com_configbox_user_stories.md#epic-7--account--profile); what decides the variants: [the ways out of the cart](../../functional/com_configbox_storefront_screens.md#3-the-ways-out-of-the-cart) and [signed in or not, for the configurator](../../functional/com_configbox_storefront_screens.md#15-signed-in-or-not-for-the-configurator).

- Tasks: `controller=user`: `loginUser`, `logoutUser`, `store` (profile), `registerUser` (form post), `getLoginForm` (dialog), password tasks (`sendPasswordChangeVerificationCode`, `changePasswordWithCode`) and passkey / second-step tasks; `controller=rfq&task=processQuotationRequest`; `controller=saveorder&task=saveOrder`, `controller=saveorder&task=getSaveDialog` (the dialog over the cart).
- `loginform.php` is the one sign-in card: the page (`layout=login`) and the sign-in dialog (`controller=user&task=getLoginForm`, `$this->loginInModal`) both render it; the sign-in in "Your details" of the Commerce checkout has parts of its own (`commerce2guestdetails/signin*.php`, see [Checkout & quotes](checkout-and-quotes.md#the-sign-in-in-your-details)). Its `data-*` attributes (`data-busy-label`, `data-msg-cancelled`, `data-text-passkey` ...) carry texts for `loginForm.js`; keep them in an override.
- `loginrequired` is not reached by address: the configurator page (`controller=configuratorpage`, display) and on Magento `m2configurator` render it instead of the configurator when **Configurator for signed-in customers only** is on. Classes `.loginrequired-note`, `.loginrequired-login`.
- `rfq` and `saveorder` embed the customer form (`.wrapper-customer-form`, see the classic checkout); their buttons are `.trigger-request-quotation` and `.trigger-save-order`.
- `tracking_code.php` in `rfq`, `rfqthankyou`, `saveorder` is a place for a conversion snippet: empty in core, meant to be overridden.

The override paths per platform are in [Overriding views and templates](../com_configbox_overriding_views_and_templates.md); scripts in [Assets and AMD](../com_configbox_assets_and_amd.md).

## Settings that change it

| Setting | Where | Effect |
|---|---|---|
| **Enable Quotation Request**, **Enable Save Order** | Customer group | Whether the quote request and Save cart exist |
| **Automated quotation download**, **Quote PDF attachment in notification** | Customer group | The thank-you text - unless the cart's prices are hidden (`ConfigboxBuyingOptions::needsStorePrice()`, event `onConfigBoxCartNeedsStorePrice`) |
| **Enable Invoicing** | Settings › Invoicing | Download Invoice |
| **Customer fields** | Settings › Customer fields | Fields per form |
| **Turn on sales partners**, **Turn on direct customers**, **Company accounts for direct customers** | Settings | The sign-in links |
| Sign-in security policy | Settings › Sign-in security | The second step |
| **Sign-in page** | Settings › Customer sign-in | ConfigBox's sign-in page or the website's |

## Easy to overlook

- The checkout and Save cart create an account without asking; only the quote request offers it.
- Remove in the order history is a form: a button that looks like a link.
- Flow: [Accounts: classic and Commerce](flows.md#accounts-classic-and-commerce).
