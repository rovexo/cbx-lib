---
sidebar_label: "Customer identity"
description: "How a ConfigBox user relates to the host platform's user, how the two are kept in step per request, and the switch that makes the configurator a signed-in-customers feature."
---

# Customer identity — ConfigBox users, platform users, and the sign-in gate

ConfigBox has its own notion of a customer, and so does every host it runs on. This page says
how the two relate, how they are kept in step, and how a store restricts the configurator to
signed-in customers.

---

## 1. Two identities

| | Where it lives | What it is for |
|---|---|---|
| **ConfigBox user** | a `#__cbx_users` (old name `#__configbox_users`) row, remembered as `user_id` in ConfigBox's **own** session (`KSession`, the `cb_…` cookie backed by `#__cbx_session` (old name `#__configbox_session`) — independent of the host's session; it starts with the first write, see [A new visitor's session](../customization/storefront/configurator.md#a-new-visitors-session)) | owns carts, cart positions and orders; carries the address data, the customer group (pricing, permissions), the language |
| **Platform user** | a Joomla user, a WordPress user, a Magento customer | the host's account: login, password, the host's own profile |

The link between them is the row's **`platform_user_id`**. A row without one is a **temporary
guest user** (`is_temporary = 1`) — every visitor who starts configuring gets one, because a cart
position needs an owner, and the cleanup reaps it when its session is gone.

Nothing happens automatically on the ConfigBox side when somebody signs in to the host. The host
has to say so:

- **Joomla** does it through its user plugin, which calls `ConfigboxUserHelper::onLoginUser()`
  at login and `logoutUser()` at logout, **and** through its system plugin, which calls
  `ConfigboxUserHelper::syncWithPlatformUser()` on every site request (`onAfterRoute` - see
  "Two sessions, two clocks" below).
- **Magento** calls `syncWithPlatformUser()` from the module's `InitKenedo` observer, on every
  storefront request.
- **WordPress** hooks `wp_login` / `wp_logout` only (the plugin's `configbox.php`) and does not
  call the sync yet - it has the gap described below.

## 2. `syncWithPlatformUser()` — the per-request binding

The host-agnostic answer to "who is signed in, and is the ConfigBox session acting as them?". It
asks the platform (`KenedoPlatform::isLoggedIn()`, `getUserId()`) and compares with the session's
user:

| Platform says | Session acts as | Outcome |
|---|---|---|
| signed in, customer *C* | *C*'s ConfigBox user | nothing (the common case: one session read, one memoised user lookup) |
| signed in, *C* | a **guest** user | *C*'s user is found by `platform_user_id` or **created**; name and e-mail are copied from the platform; the guest's carts and orders **move** to *C* (`moveUserOrders()`), so a configuration started before signing in is not lost |
| signed in, *C* | **another customer's** user | the session switches to *C*; nothing moves, that cart was the other customer's |
| nobody | a platform-linked user | a logout happened: the session is **detached** from the user and its cart, so the next person at that browser starts as a guest and cannot see the customer's cart |
| nobody | a guest, or nobody | nothing |

The name comes through `getUserProfile()` when the platform has it (Magento's platform class
adds it, because Magento keeps first and last name apart) and through `getUserFullName()` split
on the last space otherwise — the same split `onLoginUser()` has always done. The write itself —
`platform_user_id`, the names, the e-mail, `is_temporary = 0` — is `linkUserToPlatformUser()`,
shared with `onLoginUser()`.

Runs once per request (memoised); `syncWithPlatformUser(true)` forces a re-run for a caller that
knows the platform's login state changed mid-request. Never in the admin area, where the
customer session holds nobody and the acting user is whatever an admin task set.

**Why per request and not on the host's login/logout events.** Every way the answer can change
is covered by asking at the start of each request: the login form, a persistent "remember me"
session restored at request start, an admin's "login as customer", a logout in another tab. An
event-driven binding sees only the login form — and on Magento `customer_logout` fires *before*
the session is cleared, so a logout observer still sees a signed-in customer.

**Two sessions, two clocks.** The host's session (Joomla: Global Configuration → *Session
Lifetime*) and ConfigBox's own (`KSession`, 24 hours since the last request) run out
independently, and a host tells nobody when its session times out - Joomla's
`onUserAfterLogout` only fires for a real log-out. Without the sync the two can disagree about
who is signed in, in either direction. **The host's session decides**; the per-request sync makes ConfigBox follow it either way
(rows 2 and 4 of the table). The sign-in page also asks the platform (`isLoggedIn` there is
"signed in for the host AND a registered ConfigBox user"), and when it says "already signed in" it
shows `getSignedInBarHtml()` - who is signed in, and Log out, which ends both sessions.
Pinned by `tests/specs/frontend/session-agreement.spec.ts` (cbx-joomla).

**Where the sign-in and sign-out entry points are:**

| | Sign in | Sign out | Session follows the host |
|---|---|---|---|
| Joomla | ConfigBox's `view=user&layout=login` (the `loginUser` task -> `KenedoPlatform::login()` -> Joomla `onUserLogin` -> the user plugin's `onLoginUser()`); the top bar's `mod_login` override links there | the `logoutUser` task (`signout.js`, the "Signed in as" bar) or Joomla's own `user.logout` (top bar) -> `onUserAfterLogout` -> `logoutUser()` terminates the ConfigBox session | system plugin `onAfterRoute` -> `syncWithPlatformUser()` |
| WordPress | ConfigBox's login view or the WordPress login; `KenedoPlatform::login()` sets the auth cookie | `wp_logout` hook -> `logoutUser()` + cart reset | not yet (only the login/logout hooks) |
| Magento | Magento's customer login (`getPlatformLoginLinkTo()`), or ConfigBox's login view (`login()` signs into the customer session) | `logoutUser` task -> `KenedoPlatform::logout()` (detaches the ConfigBox user too) | `InitKenedo` observer -> `syncWithPlatformUser()` |

## 3. The sign-in gate — `configurator_requires_login`

A store-wide setting (Settings → Configurator → *Configurator for signed-in customers only*,
default off; column added by migration 3.8.39). When on, `ConfigboxPermissionHelper::
canUseConfigurator()` answers the one question every way into the configurator asks:

| Request | Passes? |
|---|---|
| admin area, CLI | yes — the store's own staff and shell, as in `KenedoController::isAuthorized()` |
| the platform says signed in | yes |
| acting as a registered customer **without** a platform session — a storefront API token or MCP call bound to that customer, whose ConfigBox user carries a `platform_user_id` | yes |
| the public user of the anonymous tier, a temporary guest, nobody | **no** |

The third rule is safe on Magento only because the per-request sync detaches a session after a
logout *before* the gate is asked; on Joomla the user plugin terminates the session at logout.

**Where it is enforced** — one check in front of each entry, never a line per task:

| Entry | On refusal |
|---|---|
| `ConfigboxControllerConfiguratorpage::execute()` — every task of the page controller, before the task is looked up | `display` renders `ConfigboxViewLoginrequired`; every other task answers the API contract's **403 `LOGIN_REQUIRED`**, built by `ConfigboxLoginHelper::getLoginRequiredResponse()`: `meta.loginUrl` = the store's sign-in page (setting "Sign-in page") back to the Referer, `meta.loginModal: true` |
| `ConfigboxControllerM2configurator::execute()` — the Magento fragment path | `getConfiguratorHtml` renders the login-required view as the fragment; the pricing and visualization tasks answer 403 with `meta.loginUrl` |
| `configbox/server` on the storefront (`normaliseResponse()`) | on a 403 `LOGIN_REQUIRED` with `meta.loginModal`, `request()` / `requestUrl()` / `submitForm()` open the sign-in modal and, once signed in, send the request again (once); without `loginModal` it navigates to `meta.loginUrl` - a configurator left open across a logout, or under an expired session, lets the visitor sign in rather than showing a refusal they cannot act on. See `com_configbox_login_page.md` |
| `ConfigboxViewM2configurator::display()` — what the Magento product page renders | the login-required view instead of the loader, so the page never asks for the fragment (no assets, no init call) |
| the Magento module's `ConfigurationApplier::apply()` — the add-to-cart | a `LocalizedException` the cart controller shows as a message |

**`ConfigboxViewLoginrequired`** is the note the visitor sees: a sentence and the platform's
sign-in link (`KenedoPlatform::getPlatformLoginLink()`; on Magento the customer login with a
`referer` back to the page, built by `Magento\Customer\Model\Url`). A theme overrides the
template as `templates/loginrequired/default.php` in the customization folder.

## 4. What a host platform provides

| Method | Magento 2 | Joomla / WordPress |
|---|---|---|
| `isLoggedIn()`, `getUserId()` | the storefront customer session; 0 in the admin area | the host's user |
| `getUserName()` | the customer's e-mail | the username |
| `getUserFullName()` | "First Last" from the customer repository | the host's name |
| `getUserProfile()` *(optional, not in the interface)* | first name, last name, e-mail apart | — (the sync falls back to the full name) |
| `getGroupIdForNewAccounts()` *(optional, not in the interface)* | — | Joomla: the group of Users > Options > New User Registration Group, for an account of a customer group that names no website group. WordPress: — |
| `getPlatformLoginLink()` | `customer/account/login` with the referer — the current page on a GET (Magento's own rule), the request's `Referer` header on an XHR POST when it is the store's own origin | the host's login route |
| `platformUserEditFormIsReachable()`, `userCanEditPlatformUsers()`, `getPlatformUserEditUrl()` | in the admin area: the admin's customer form, gated on `Magento_Customer::manage` | the host's user edit form |

## 5. Known limits

- A customer who signs in on one browser and configures on another has two ConfigBox sessions
  acting as the same user — correct, and the same as Joomla.
- `moveUserOrders()` moves carts and order records; it does not merge two carts, and a cart the
  other customer owned stays theirs (the session only drops its `cart_id`).
- The platform's customer **group** is not mapped onto the ConfigBox customer group here; a new
  ConfigBox user gets the store's default group, as `createNewUser()` always did.

## 6. The services behind the old names (4.2)

`ConfigboxUserHelper` is a forwarding class: every public static method works as before and calls a
service under `Rovexo\CbxCore\Customer`. A store changes one method with a class of its own in the
customization folder's `src/Customer/` ([Service classes](../customization/com_configbox_service_classes.md)).

| Question | Service |
|---|---|
| Who does the request act as; is somebody signed in on the website; is this the back office | `RequestCustomer` - the only class that reads the session and asks the host for it. A host with another notion of "the request's user" replaces this one class |
| A customer's record, a customer by address or account, a new one | `Customers`, `NewCustomerRecords`, `AddressDetails` |
| The per-request binding of section 2, and what follows a sign-in, a stored or a deleted account | `HostAccountSync`. `sync()` never redirects: `getPageToAskAgain()` names the page a suspended person is sent to again, and `ConfigboxUserHelper::syncWithPlatformUser()` does the redirect |
| Password check, signing in and out | `SignIns`, `Passwords` |
| A website account for a customer, and the mail about it | `AccountRegistration` (`composeMail()` writes the mail without sending it) |
| The address a classic order keeps | `OrderAddresses` (read), `OrderAddressWriter` (write) |
| Customer groups, salutations, the address form's fields | `CustomerGroups`, `Salutations`, `CustomerFields` |
| What went wrong | `CustomerErrors`; `ConfigboxUserHelper::$error` and `$errors` are copies made by the old methods |

What the services remember for a request (the customers read, the order addresses, the salutations, the
field definitions, the website groups, "the sync ran") is in the service objects, each with a `forget()`.
The old class's statics `$users`, `$orderAddresses`, `$salutations`, `$userFields` and
`$memoizedPlatformGroupIds` are still declared and no longer filled.
