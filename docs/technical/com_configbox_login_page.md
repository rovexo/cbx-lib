# ConfigBox's sign-in page, the sign-in modal and the setting "Sign-in page"

> **Audience:** developers of every CBX platform · **Last reviewed:** 2026-12-13

ConfigBox has a sign-in page of its own that signs into the host platform too, a modal with the same
card for signing in halfway through an action, and a store setting that decides whether the
storefront sends people to ConfigBox's page or to the platform's login.

## Pieces

| Piece | Where |
|---|---|
| Setting `login_page` (`configbox` \| `platform`) | `#__cbx_config` (old name `#__configbox_config`), migration `3.8.69`; form: Settings > Customer sign-in (`src/Store/Models/ConfigModel.php`, group `login_page_start`, positions 855-857, section *Customers and sales partners*) |
| One helper for links, return URLs and the sign-in itself | `helpers/login.php` - `ConfigboxLoginHelper` |
| The card (page and modal) | `views/user/tmpl/loginform.php`; the page is `views/user/tmpl/login.php` (route `view=user&layout=login`) |
| Tasks | `user/loginUser` (sign in, JSON), `user/getLoginForm` (the card for the modal), `user/logoutUser`, `user/sendPasswordChangeVerificationCode` + `user/changePasswordWithCode` (forgot password) |
| Scripts | `configbox/loginForm` (card behaviour), `configbox/loginModal` (`ensureLoggedIn()`), `configbox/server` (LOGIN_REQUIRED → modal → retry) |
| Styles | `assets/css/login.css`, scoped under `.cb-login`, `--cb-*` tokens with fallbacks |
| Joomla only | `Accounts/SignInPage.php` of the Joomla host, `cassiopeia_cbx` mod_login override |

## ConfigboxLoginHelper

- `getLoginPage()` / `usesOwnLoginPage()` - the setting; a platform whose `getPlatformLoginLink()` is
  `''` (standalone) always uses ConfigBox's.
- `getLoginUrl($return)` - **every** "please sign in" link and redirect goes through it:
  ConfigBox's page with `return_success`, or the platform's via the optional seam
  `getPlatformLoginLinkTo($return)` (Joomla: com_users `return` base64; WordPress: `wp_login_url()`;
  Magento: `customer/account/login` with `referer`), falling back to `getPlatformLoginLink()`.
  `ConfigboxCommerce2Partner::getLoginUrl()` delegates here, so the areas, the account request,
  the invitation landing page and the agent access page follow the setting.
- `toSafeReturnUrl($candidate)` - the open-redirect guard. Accepts an absolute URL of this origin
  (scheme, host and port), a root path (not `//`, not `/\`) or a non-SEF `index.php?...` link;
  anything else becomes `''`. Used for the page's hidden field AND again by `loginUser`.
- `getLoginRequiredResponse($detail)` - the 403 `LOGIN_REQUIRED` with `meta.loginUrl` (this
  page, back to the Referer) and `meta.loginModal: true`. The configurator tasks answer it.
- `signIn($login, $password, $remember)` - the ONE sign-in path: ConfigBox account by e-mail →
  `KenedoPlatform::authenticate()` → `KenedoPlatform::login($username, $remember)` → ConfigBox
  session; without a ConfigBox account, the address is tried as the platform's login name and the
  ConfigBox account is created by `syncWithPlatformUser(true)`. Guest carts and orders move over.
- The password check: `ConfigboxUserHelper::authenticateUser()` asks `KenedoPlatform::authenticateAccount($platformUserId, $password)`
  where the platform has it (Joomla), else `authenticate()` with the e-mail address. Joomla's authentication plugins are
  asked.
- `getRegisterLinks()` - "Become a sales partner" while sales partners are on; "Open a customer
  account" → none while Commerce is on and direct customers are off (`customers_enabled`), the company
  account request when Commerce is on and `company_accounts_mode = request`, else the platform's own
  registration where it `ownsCustomerRegistration()` (Magento), else the registration layout.
- `getAreaLinks()` - partner area / customer area / account page for somebody signed in.

## A new password ends the other sessions

`KenedoPlatform::changeUserPassword()` signs the account out on every other device and keeps the one that changes the password; ConfigBox's own session (its own
cookie) follows the host's on the next request, page or `/cbx-api/` (`syncWithPlatformUser()`). Joomla: the platform class
calls `UserHelper::destroyUserSessions()` and keeps the session that changes the password; the "Keep me signed in" keys go
with the saving (System - Remember Me plugin, which needs `password_clear` on the user object), the current device's included: it stays
signed in until its session ends. WordPress: `wp_set_password()` ends every sign-in, the current one included
(the cookie holds a piece of the password's hash), so the platform class sets a new cookie for the current session, as
`wp_update_user()` does. Magento: `resetPassword()` ends the sessions itself. **Joomla finds the sessions in its
session table, so with "Track Session Metadata" off (Global Configuration > System) the others stay signed in until they
run out** - the same as with Joomla's own password reset.

## `user/loginUser` answers

| Case | Status | Body |
|---|---|---|
| e-mail or password empty | 422 `VALIDATION_FAILED` | `validationIssues` on `email` / `password` |
| wrong credentials | 401 `LOGIN_FAILED` | an issue on `password` |
| success | 200 | `loggedIn, userId, name, redirect` (checked `return_success`, else the first area - or Account security when the store wants a second step set up), `securityPrompt` (`''` \| `recommended` \| `required`), `areas[]`, `csrfToken{name,value}`, `refreshUrl` |
| password right, the account has a second step | 200 | `loggedIn: false`, `secondStep.methods[]` - the card shows its second panel; nothing is signed in yet |
| too many attempts | 429 `TOO_MANY_ATTEMPTS` | rate limit `signin` per address |
| the account had too many wrong passwords | 429 `ACCOUNT_LOCKED` | an issue on `password`; the right password too while the lock lasts, and an address without an account the same way (`ConfigboxSignInLockout`, see [the lock](com_configbox_account_security.md#locking-an-account-after-wrong-passwords)) |

Field issues go next to their field through `configbox/formissues`. The second step (`user/verifySecondStep`,
`user/getSecondStepPasskeyOptions`, `user/continueSecondStepElsewhere`, `user/cancelSecondStep`) and
the passkey sign-in (`user/getPasskeySignInOptions`, `user/signInWithPasskey`) are described in
[com_configbox_account_security.md](com_configbox_account_security.md).

## The modal and the retry

`loginModal.ensureLoggedIn()` resolves `true` at once for somebody signed in, `true` after a sign-in
in the modal, `false` when it is closed. After a sign-in it
1. renames the platform's hidden form-token inputs to the new token name,
2. fetches `refreshUrl` (a fresh request in the new session) and swaps the host's account control
   (`.cbx-account-control`, or anything marked `data-cb-session-region`),
3. triggers jQuery `cbLogin` with the answer.

`server.request()`, `requestUrl()` and `submitForm()` handle a 403 `LOGIN_REQUIRED` with
`meta.loginModal`: open the modal (loaded lazily - it depends on `configbox/server`), and when the
visitor signed in, **send the same request again once**. The retry is a new request, made after the
refresh request above, so a host that binds its session or its page-cache vary cookie only on the
next request (Magento) sees the customer on the retry. A LOGIN_REQUIRED without `loginModal` (older
producers) still navigates to `meta.loginUrl`.

"Add to a quote" on the configurator: a guest gets the button while sales partners are on, marked
`data-needs-login`. Pressing it awaits `ensureLoggedIn()` **outside** the configurator's request
queue, then runs the usual steps - the cart position moved to the customer with the guest's carts,
so the configuration on the page is the one that goes in.

## Joomla wiring

- `HostUsers::login($username, $remember = false)` (`Accounts/SignIn.php` of the Joomla host) dispatches `onUserAfterLogin` after
  `onUserLogin` (what `CMSApplication::login()` does): the cookie authentication plugin sets "Remember
  me", the action log records the sign-in. `supportsRememberedLogin()` = plugin
  `authentication/cookie` enabled.
- System plugin `onAfterRoute` → `SignInPage::sendGuestsThere()` of the Joomla host (setting = `configbox`, GET, guest,
  HTML): an unauthorised menu item (access level) → ConfigBox's page with the item as return;
  `com_users` `view=login` → ConfigBox's page with its base64 `return` or the remembered
  `users.login.form.data.return`; `view=registration` → the customer account link. POSTs (com_users'
  own form, logout) are untouched, and ConfigBox's own login view is never redirected (no loop).
- The template's `mod_login` override (signed out) links to `ConfigboxLoginHelper::getLoginUrl()`.
- Specs (cbx-joomla): `tests/specs/frontend/login-page.spec.ts` (LOGIN-01..09), `login.spec.ts`,
  `sign-out.spec.ts`.

## WordPress wiring

Shared code: `getPlatformLoginLinkTo()` (`wp_login_url($return)`), `supportsRememberedLogin()` (true),
`login($username, $remember)` → `wp_set_auth_cookie($id, $remember)`. The adapter (cbx-wordpress
`configbox.php`):
- **`login_url` filter** → `getOwnLoginUrl($redirect)` while `usesOwnLoginPage()` and nobody is
  signed in (for somebody signed in WordPress builds wp-login.php *actions* on it, e.g. Exit Recovery
  Mode). Covers the header's core/loginout block, `wp_loginout()` and the Meta widget, the comment
  form's "You must be logged in" and every `getPlatformLoginLink*()` caller. **Not the way into
  wp-admin:** a `redirect` inside wp-admin (`auth_redirect()` on `/wp-admin/` or `wp-admin/profile.php`)
  keeps wp-login.php (`configbox_is_admin_address()`). **Re-entrant:** `getLoginPage()` asks `getPlatformLoginLink()` = `wp_login_url()`, so the
  inner call answers "not ours" and gets WordPress's link.
- **`login_init`**: **wp-login.php is WordPress's own form for everybody** (decided 2026-12-15) - the
  way into the back office that does not depend on ConfigBox. Before the sign-in it cannot tell an
  administrator from a customer, so it no longer sends guests to the card (it did until 2026-12-15).
  Only `action=register` is taken over → the customer link, **in either setting**.
- **`login_redirect` filter** (`configbox_login_redirect()`), after a wp-login.php sign-in: staff
  (`edit_pages`, or `configbox_regional_manager`) go where they were going - wp-admin by default, with
  no storefront page in between (Account security's prompt is not shown there). A customer whose only
  destination was wp-admin's start page (no `redirect_to`, or `/wp-admin/`) goes to the shop's home
  page; a `redirect_to` they asked for (a storefront page, `wp-admin/profile.php`) is kept.
- **`register_url` filter** → the customer link of `getRegisterLinks()`, in either setting: WordPress's
  own registration form asks for a user name, and every registration makes the address the login. `createPlatformUser()` and `registerUser()` both create the WordPress user with
  the address as `user_login` (fallback to the local part only for an address WordPress cannot take).
- **The page:** `/account/?layout=login` - the `cb_internal` "account" post, `[configbox view=user]`.
  The shortcode hands the request's `layout` (login, register, editprofile) to the view, since
  `renderView()` reads it only with `option=com_configbox`.
- **Header refresh after a modal sign-in:** the loginout block is marked `data-cb-session-region`.
- **The card asks for the e-mail address and tolerates a login name** (a text field): `signIn()` falls
  back to `getUserIdByUsername()`, which on WordPress resolves a login name or an address.
- Specs (cbx-wordpress): `login-page.frontend.spec.ts` LOGIN-01…09 and LOGIN-11 (every login and
  register link WordPress makes) per setting, LOGIN-10 (an administrator reaches wp-admin through
  wp-login.php by login name, with no prompt in between), LOGIN-13 (a customer on wp-login.php lands in the shop), LOGIN-12 (registration: the address is the login, no user name field); `session-agreement.frontend.spec.ts` SESSION-01/02/04.

## Magento wiring

Shared code: `authenticate()` (AccountManagement), `login($email)` (customer session + `regenerateId`,
drops `mage-cache-sessid`), `getPlatformLoginLinkTo()` (`customer/account/login` with `referer`),
`ownsCustomerRegistration()` (true: "Open a customer account" is Magento's `customer/account/create`
unless company accounts are on request). ConfigBox binds its session per request in
`Observer\InitKenedo`, and the page-cache vary cookie updates on the next request; the modal's retry is
a new request, so it sees the customer. Migration 3.8.69 keeps `platform` on Magento.

With `login_page = configbox` (module `Rovexo_Cbx`, `etc/frontend/di.xml`; one gate,
`Model\LoginPage`):
- **`Plugin\Customer\LoginPageUrl`** on `Magento\Customer\Model\Url`: `getLoginUrl()` → ConfigBox's
  page, carrying Magento's `referer` (or the page the link is printed on) as `return_success`. This
  covers the header **Sign In** and every other caller. `getRegisterUrl()` → the company account
  request, only while company accounts are on request (the header **Create an Account**); otherwise
  Magento's form stays.
- **`Plugin\Customer\LoginPageRedirect`** on `Magento\Customer\Controller\Account\Login::execute`, for
  a guest: a redirect to ConfigBox's page with the `referer`, else the session's before-auth URL. This
  is where every guest redirect ends up: `Session::authenticate()` (customer/account/*, wishlist,
  newsletter, order history) builds `customer/account/login` directly, not through `Url`.
- The page is `configbox/index/index/.../view/user/layout/login/` (the module's generic route).
- **Signing in at the checkout:**
  - Inside the checkout customers sign in in place, whatever the setting: its **Sign In** button opens Magento's
    form there. Only an account with a second sign-in step goes to ConfigBox's page, which asks for it, and comes
    back (`Plugin\Customer\SecondStepFromCheckout`).
  - Magento's **sign-in popup** in front of it (Proceed to Checkout for a guest where guest checkout is off) goes to
    ConfigBox's page, returning to the checkout. The address reaches the script as `cbxSignInUrl` in
    `window.authenticationPopup` (`Plugin\Customer\LoginPagePopup`).
  - RequireJS mixins in `view/frontend/web/js/` act on it.
- **Stays Magento's in both settings:** the e-mail step's inline password field (a form inside the
  checkout, not a way to a sign-in page), and forgot / reset password.
- **After changing the setting, clean the full-page cache** (`bin/magento cache:clean full_page`). The
  header's Sign In and the popup's address are part of cached pages.
- `getOwnLoginUrl()` uses `KLink::getShareableRoute()`: the header is full-page cached, so the link must
  not carry one visitor's form key.
- Re-entry: `ConfigboxLoginHelper::getLoginPage()` asks `getPlatformLoginLink()`, which is
  `Url::getLoginUrl()`, the plugin's own subject. `Model\LoginPage` answers "Magento's link" inside
  that question.
- **XHR posts must send `X-Requested-With`.** Magento checks a non-XHR POST's form key against the
  `form_key` cookie, which its page-cache script renews after load; a key in a form's `action` does not
  follow. `server.submitForm()` sends the header (as jQuery's `ajax()` does). A raw `XMLHttpRequest` or
  `fetch` POST to a storefront task has to send it too.
- **Known limitation: a message can be lost to a request still in flight.** A ConfigBox task that sends a
  sentence and redirects puts the sentence into Magento's message storage:
  `sendSystemMessage()`, then e.g. the agent hand-off's "This link has expired", or the second sign-in
  step's refusal. Magento shows that storage through its customer-data `messages` section. If the page
  before still has a `customer/section/load` request in flight when the browser leaves it, that request
  can take the sentence into its own answer for a page that is gone, and the next page shows nothing.
  It is Magento's own race; its own redirects with messages have it too. It only happens when somebody
  leaves a page within a moment of loading it. Specs wait for the previous page's requests to finish
  before such a navigation (HANDOFF-M2-01's `settle()`).
- A protected account (second sign-in step) that signs in on Magento's form is refused and forwarded once
  to this page, in either setting: see com_configbox_account_security.md, "Wiring on Magento 2".
- Spec: `tests/e2e/specs/login-page.frontend.spec.ts` in cbx-magento, LOGIN-M2-01..08 in both
  settings (SESSION-04 inside 04). It asserts Magento's session on `/customer/account/`. Magento's
  product page has no "Add to a quote", so 08 drives `loginModal.ensureLoggedIn()` directly.
