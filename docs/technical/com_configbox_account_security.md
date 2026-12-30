# Account security: second sign-in step, backup codes, passkeys, staff reset

> **Audience:** developers of every CBX platform · **Last reviewed:** 2026-12-13

Customers can protect their account with a **second sign-in step** - a code from an authenticator
app (TOTP), with ten one-time **backup codes** - and with **passkeys** (WebAuthn), which sign in
without the password. They set it up under **Account security** (the tab **Account** - `ACCOUNT_TAB_TITLE`, route word `security` unchanged - of the partner area and the
customer area, or a page of its own). The store decides per kind of account whether it is optional,
suggested after signing in, or required. Staff reset a customer who lost their phone; the reset is
logged and the customer e-mailed.

The factors are reached through platform methods (`KenedoPlatform`). **On Joomla** they live in
Joomla's own stores - its multi-factor authentication (`#__user_mfa`, the `multifactorauth` plugins)
and its passkeys (`plg_system_webauthn`, `#__webauthn_credentials`) - so a factor set up in ConfigBox
works on Joomla's own login, and the other way round. **On WordPress, Magento 2 and standalone**, which
have no store for a storefront customer's factors, they live in **ConfigBox's own factor store**
(`ConfigboxSignInFactorStore`, see below) - the secrets encrypted with a key derived from the
platform's own secret, the backup codes hashed, passkeys verified by a small WebAuthn implementation
of ConfigBox's own.

## Pieces

| Piece | Where |
|---|---|
| Platform methods (the seam) | `external/kenedo/interfaces/KenedoPlatform.php`, section "Account security"; Joomla: `administrator/components/com_configbox/src/Host/Accounts/JoomlaAccountSecurity.php`; WordPress, Magento 2, standalone: delegate to ConfigBox's own factor store |
| ConfigBox's own factor store | `helpers/signinfactorstore.php` (`ConfigboxSignInFactorStore`), `helpers/totp.php` (`ConfigboxTotp`), `helpers/webauthn.php` (`ConfigboxWebAuthn`), encryption `payments/core/ConfigboxSecretStore.php` |
| Policy, prompt, pending sign-in, reset, log | `helpers/accountsecurity.php` - `ConfigboxAccountSecurity`, `ConfigboxAccountSecurityMail` |
| Sign-in with the second step | `helpers/login.php` - `ConfigboxLoginHelper::attemptSignIn()`, `completePendingSignIn()`, `completeSignIn()`, `getAfterSignInUrl()`; tasks in `src/Customer/Controllers/UserController.php` |
| The sign-in card's second step and passkey button | `views/user/tmpl/loginform.php`, `assets/javascript/loginForm.js`, `assets/javascript/passkeys.js` (`configbox/passkeys`), `assets/css/login.css` |
| The section "Account security" | `src/Customer/Controllers/AccountSecurityController.php`, `views/accountsecurity/` (`content.php` is shared by the page and both areas' tab), `assets/javascript/accountSecurity.js`, `assets/css/accountsecurity.css` |
| Agent sign-in (OAuth) | `src/Api/Controllers/OAuthController.php` - `login()`, `secondStep()`, `renderSecondStep()`, the check in `renderConsent()` |
| Back office | customer record card (`views/admincustomer`, task `admincustomers.resetSignInSecurity`); company record summary (`views/company/tmpl/summary.php`, task `companies.resetPersonSignIn`, `assets/javascript/companyRecord.js`) |
| Settings | Settings > **Sign-in security** (`src/Store/Models/ConfigModel.php`, group `signin_security_start`, positions 860-865, section *Customers and sales partners*; `signin_second_step_partner` hides while sales partners are off), kept in the Commerce key/value store (`ConfigboxCommerce2SettingsFields`) |
| Tables (migrations `3.8.146`, `3.8.147`) | `#__cbx_signin_security` (old name `#__configbox_signin_security`), `#__cbx_signin_security_resets` (old name `#__configbox_signin_security_resets`), `#__cbx_signin_factor_use` (old name `#__configbox_signin_factor_use`); the own store's `#__cbx_signin_factors` (old name `#__configbox_signin_factors`) |
| Rate limits | `helpers/ratelimit.php`: `signin` (per address), `signin_second_step` (per account) |
| Lock after wrong passwords | `helpers/signinlockout.php` (`ConfigboxSignInLockout`), table `#__cbx_signin_lockouts` (old name `#__configbox_signin_lockouts`) (migration `3.8.551`), settings in Settings > **Customer sign-in**, customer record card `views/admincustomer/tmpl/signinlock.php` (task `admincustomers.unlockSignIn`) |
| Tests | `tests/specs/frontend/account-security.spec.ts` (ACCSEC-01..08, Joomla), `tests/specs/api/account-security-own-store.spec.ts` (OWNSTORE-01..05, the own store), testautomation task `accountSecurity` |

## What a platform implements

Every method is in the interface, so every platform has it. `getAccountSecuritySupport()` decides
whether ConfigBox shows the security parts: with both answers `false` the security sections, the settings
group, the customer card, the passkey button and the second step are all absent, and signing in is
exactly what it was. The Account page itself stays - tab **Account** in the areas, link **Your account**
(`ACCOUNT_PLAIN_TITLE`) on the account page - with the password and **Your data** (the data download of the
privacy tools), because every customer must be able to reach their data.
`ConfigboxAccountSecurity::isAccountPageOffered()` decides that (always `true`; a customization can override the
helper), `isAvailable()` the security parts; the view has `$this->securityAvailable` for templates.

A factor is described as an array - never with a secret:

| Key | Meaning |
|---|---|
| `id` | Stable id within the account (Joomla: `mfa:<#__user_mfa.id>`, `passkey:<credential id>`; own store: `own:<row id>`) |
| `kind` | `authenticator`, `backup_codes`, `passkey`, or `other` (a factor ConfigBox cannot check itself - Joomla's e-mail code, a YubiKey) |
| `title` | The name the customer gave it |
| `createdAt`, `lastUsedAt` | UTC `Y-m-d H:i:s` or `''` - ConfigBox fills `lastUsedAt` from its own use log where the platform does not know it |
| `remaining` | Backup codes left (`backup_codes` only) |

| Method | Returns |
|---|---|
| `getAccountSecuritySupport()` | `['secondFactor' => bool, 'passkeys' => bool]` |
| `getSignInFactors($platformUserId)` | factor arrays |
| `needsSecondSignInStep($platformUserId)` | whether a password sign-in must be followed by a second step |
| `startAuthenticatorSetup($platformUserId, $accountLabel, $issuer)` | `['secret' => base32, 'uri' => otpauth://...]` - the pending secret is kept server-side (session) |
| `confirmAuthenticatorSetup($platformUserId, $code, $title)` | `['ok', 'factorId', 'backupCodes' => string[] (only when this made the first ones), 'message' => '' \| 'NO_SETUP' \| 'WRONG_CODE']` |
| `createBackupCodes($platformUserId)` | the new codes (the old ones stop working) |
| `checkSecondFactorCode($platformUserId, $kind, $code)` | `$kind` `authenticator` or `backup_code`; a backup code is used up |
| `removeSignInFactor($platformUserId, $factorId)` | bool |
| `removeAllSignInFactors($platformUserId)` | bool - the staff reset; also the passkeys |
| `getPasskeyRegistrationOptions($platformUserId)` | the browser's `PublicKeyCredentialCreationOptions` as JSON, or `''` |
| `savePasskey($platformUserId, $response, $title)` | `['ok', 'factorId', 'message']`; `$response` is the browser's answer as the passkeys script encodes it |
| `renamePasskey($platformUserId, $factorId, $title)` | bool |
| `getPasskeySignInOptions($platformUserId)` | `PublicKeyCredentialRequestOptions` JSON, or `''` (no passkey) |
| `checkPasskeySignIn($platformUserId, $response)` | bool - the assertion is valid and belongs to this account |
| `confirmSecondSignInStep()` | tells the platform's session the second step passed (so it does not ask again) |
| `getSecondSignInStepUrl($returnUrl)` | the platform's own page for factors of kind `other`, or `''` |

### Joomla (implemented)

- **Authenticator app and backup codes** are Joomla MFA records (`#__user_mfa`, method `totp` and
  `backupcodes`), created through com_users' `MfaTable`, so Joomla encrypts their options at rest and
  makes the ten backup codes when the first method is added (and removes them with the last). The
  pending TOTP secret is in Joomla's session key `com_users.totp.key`, the one com_users uses.
  Codes are checked through Joomla's own `onUserMultifactorValidate` event; backup codes through
  `BackupcodesModel::isBackupCode()`, which burns the code. Only exactly 8 digits are tried (an empty
  string would match a burned slot).
- Support: `secondFactor` when the MFA plugin `totp` is enabled; `passkeys` when the system plugin
  `webauthn` is.
- **Passkeys** are `plg_system_webauthn` credentials, through the plugin's own authentication helper
  and credential repository: registration and sign-in options, attestation and assertion checks,
  labels. They are username-bound (not discoverable), so "Sign in with a passkey" needs the e-mail
  address first - as on Joomla's own login.
- **Session:** after the password, ConfigBox does not call Joomla's `login()` until the second step
  passed (Joomla would otherwise send every page to its captive MFA page). `confirmSecondSignInStep()`
  sets `com_users.mfa_checked = 1`. A passkey sign-in counts as both steps, as Joomla's own
  passwordless login does.
- **Factors ConfigBox cannot check** (Joomla's e-mail code, WebAuthn-as-MFA, YubiKey) are listed as
  `other`; the sign-in card offers "Use another way to confirm", which signs into Joomla without
  confirming the step, so Joomla's captive page asks for it. An account with no factor ConfigBox can check
  (only `elsewhere` in `secondStep.methods`) gets no code field: the second panel opens on **Continue to
  confirm** (`.cb-login-second-continue`, lead `LOGIN_SECOND_STEP_LEAD_ELSEWHERE`), which does the same.
- Joomla's administrator login applies Joomla's own MFA rules. It lets somebody through who has only a passkey, or nothing;
  `SignInRequirement` says what such a person owes when the store requires a second step for staff.

### WordPress, Magento 2, standalone: ConfigBox's own factor store

WordPress core has no factor store, Magento's `Magento_TwoFactorAuth` protects admin users only, and
standalone has no users of its own. On these three platforms every account security method is a
one-line delegation to **`ConfigboxSignInFactorStore`** (`helpers/signinfactorstore.php`), built with
the platform object. A host that keeps no factors extends
`Rovexo\CbxCore\Framework\Platform\Standalone\StoredAccountSecurity`, which has these delegations. Support answers
`true` when PHP has sodium (both) and OpenSSL (passkeys) - **and, on WordPress and Magento, only once
the platform's own sign-in is guarded** (`KenedoPlatformWordpress::$signInGuardInstalled`,
`KenedoPlatformMagento2::$signInGuardInstalled`, set by the wiring below). Until then the feature stays
off there: a customer could otherwise set up a second step and still sign in on wp-login or Magento's
login with the password alone. On Magento the store serves storefront **customers** (platform user id
= customer entity id); admin users keep Magento's own 2FA.

`needsSecondSignInStep()` is true for an **authenticator app** only - as on Joomla: a passkey signs in
on its own (passwordless) but does not make the password ask for more, so a customer with only a
passkey keeps the password as a way in on a new device. Where the store's setting is *Required*, `SignInRequirement` asks a
passkey owner for the passkey or a backup code after the password. Backup codes come with an app and with a passkey.

| Piece | What it does |
|---|---|
| `#__cbx_signin_factors` (migration `3.8.147`) | one row per factor: `platform_user_id`, `kind` (`authenticator` \| `backup_codes` \| `passkey`), `title`, `secret`, `credential_id` / `credential_hash` (passkeys, the hash unique), `sign_count`, `last_step`, `created_at`, `last_used_at`. Factor ids are `own:<row id>`. Empty on Joomla. |
| `ConfigboxTotp` (`helpers/totp.php`) | RFC 6238: HMAC-SHA1, 6 digits, 30 s, one step either side. `verify()` returns the step it matched and refuses steps at or before `last_step`, so **a code counts once** (stored with a conditional UPDATE - two requests with the same code cannot both win). Secrets are 160 bits, base32. |
| Authenticator secret | encrypted at rest with `ConfigboxSecretStore` (sodium secretbox, `enc:v1:`), key derived from the platform's secret - WordPress `AUTH_KEY`, Magento's `crypt/key` from `env.php`, standalone a generated system var. The pending secret of a set-up waits in ConfigBox's session (KSession), encrypted the same way. |
| Backup codes | ten 8-digit codes, stored as **HMAC-SHA256 with a key derived from the same secret** (`ConfigboxSecretStore::deriveKey()`), so a database dump alone cannot be brute-forced. A used code's hash is blanked (conditional UPDATE). Made with the first app, replaced as a set by `createBackupCodes()`, removed with the last app. |
| `ConfigboxWebAuthn` (`helpers/webauthn.php`, ~400 lines, no library) | the WebAuthn subset: options (ES256 `-7` and RS256 `-257`, attestation `none`, resident key preferred, user verification preferred); CBOR decoding of the attestation object and the COSE key (definite lengths only); COSE to PEM (P-256 SPKI; RSA SPKI built in DER, at least 2048 bits); checks of client data type, challenge, origin and `crossOrigin`, the RP ID hash, the user-present flag, the signature over `authenticatorData ‖ SHA-256(clientDataJSON)` with `openssl_verify()`, and the signature counter (must grow unless both are 0). **Not done:** attestation statements are not verified (any `fmt` is accepted as if it were `none` - the store does not care which make of authenticator it is), no metadata service, no EdDSA, no token binding. |
| Challenges | 32 random bytes in KSession with the user, the ceremony (`create`/`get`) and the time; **taken** (deleted) by the next check, right or wrong; 5 minutes. |
| Relying party | RP ID = the host of the platform's `getUrlBase()` (WordPress `siteurl`, Magento the store's base URL). The expected origin uses the request's own scheme and port when the request is for that host (Magento's unsecure base URL may say `http://` on an https page), else the base URL's. A second domain of the same store cannot use the passkeys. |
| User handle | `HMAC-SHA256(platform user id)` with a derived key - stable, no personal data. |
| `confirmSecondSignInStep()` / `ConfigboxSignInFactorStore::isSecondStepConfirmed($id)` | a KSession marker of the user who passed the second step in this session - for the platform wiring, should it need one. `getSecondSignInStepUrl()` is `''`: every factor is checked on ConfigBox's card. |

Logging: refusals of passkeys go to `custom_account_security` with the reason (no keys, no
challenges); codes are never logged.

The WordPress and Magento platforms have `$signInGuardInstalled` off, so on a WordPress or Magento
site the feature stays off until their sessions wire the guard. **Verified** on this Joomla site through the standalone platform's methods (the same delegation as
WordPress and Magento): `tests/specs/api/account-security-own-store.spec.ts` (OWNSTORE-01..05) - TOTP
with the encrypted secret and one use per code, hashed backup codes, an ES256 passkey from Chromium's
virtual authenticator (a real browser ceremony), RS256 and ES256 from a software authenticator in the
spec, and the refusals (another origin, another RP ID, a counter that does not grow, a challenge used
twice, a passkey of another account). **Not verified:** the platforms themselves - the WordPress and Magento
delegation runs on neither here, nor do `getUrlBase()`, `getUserName()` / `getUserFullName()` and the
secret on those hosts; and the wiring below.

### Wiring on WordPress

**Done in cbx-wordpress** (adapter `configbox.php`): `configbox_guard_second_sign_in_step()` on
`authenticate` at priority 50, registered at plugin load outside the `shouldInitCb()` gate;
`configbox_init_kenedo()` sets `$signInGuardInstalled` from that filter's presence. Application
passwords are **refused** for accounts with a second step (no exemption - an application password
would otherwise be a way around the step); accounts without one keep them. Mind that REST's Basic
auth checks application passwords WITHOUT the `authenticate` filter (`determine_current_user` ->
`wp_validate_application_password()`), so the guard also sits on
`wp_authenticate_application_password_errors` (`configbox_guard_application_password()`). "Account security" is
linked from ConfigBox's account page (`/account/`), which the storefront's "My account" opens - no
WooCommerce on that site. Tested by cbx-wordpress `tests/e2e/specs/account-security*.spec.ts`
(ACCSEC-WP-* for the guard). The steps below are the reference for that wiring.

ConfigBox's own sign-in page, the sign-in modal, Account security and the OAuth card all ask for the
second step by themselves - nothing to do for them. What WordPress itself must be taught, in the
CBX WordPress plugin:

0. **Switch it on where the guard is registered:** set
   `KenedoPlatformWordpress::$signInGuardInstalled = true` in the same place the filter of (1) is
   added. Without it ConfigBox shows no account security at all on WordPress (deliberately: an
   unguarded wp-login would make the second step decorative).
   **Boot guard:** wp-login.php can run without ConfigBox booted. The filter checks
   `class_exists('KenedoPlatformWordpress', false)` (or boots ConfigBox the way the plugin's init
   does); if ConfigBox cannot boot, it lets the sign-in through and logs it - a broken ConfigBox must
   not lock everybody out of WordPress.
1. **`authenticate` filter, priority 50** (after WordPress's password check at 20): when the result is
   a `WP_User` (the password was right), `KenedoPlatformWordpress::$checkingPasswordForConfigbox` is
   `false` (ConfigBox's own sign-in sets it while it checks a password, and asks for the second step
   itself) and `KenedoPlatform::p()->needsSecondSignInStep($user->ID)`, return a `WP_Error`
   (`cbx_second_step`) whose message links to ConfigBox's own sign-in page
   (`ConfigboxLoginHelper::getOwnLoginUrl($redirectTo)` - also when the store's setting "Sign-in page"
   is "the website's own": ConfigBox's card is the only one that can ask for the step). Only after a right password, so the answer tells nothing an
   attacker did not know. This covers `wp-login.php`, `wp_signon()` and XML-RPC.
2. **Application passwords** (REST, `wp_authenticate_application_password`) also run the
   `authenticate` filter. Decide: let them through (they are separate, revocable secrets - the usual
   choice of WordPress 2FA plugins) by skipping the guard when
   `did_action('application_password_did_authenticate')` or the request is a REST request with
   Basic auth.
3. **Account pages:** link "Account security" from the customer's account menu (WooCommerce
   `woocommerce_account_menu_items` if the shop runs it, else the theme's menu) to
   `ConfigboxAccountSecurity::getPageUrl()`. Sales partners and company customers also have the tab
   in their area.
4. **Sign-ins without a password** (a plugin's magic link, social login, "log in as" tools) do not run the
   `authenticate` filter. ConfigBox's own password-less sign-ins already go through
   `ConfigboxUserHelper::loginUser()`, which refuses protected accounts; third-party ones are the
   site's choice.
5. **OAuth consent** (agents): nothing to wire - `src/Api/Controllers/OAuthController.php` asks for the second step on
   its own card and refuses consent while a required set-up is missing. A visitor who is already
   signed in to WordPress reached that state through a guarded sign-in (1).
6. **Back office:** the customer record's "Sign-in security" card and its reset work as on Joomla
   (`removeAllSignInFactors()`). A WordPress admin who signs in on wp-login is guarded by (1) only if
   they set up factors on the storefront.

### Wiring on Magento 2

Wired since 2026-12-13 (cbx-magento). What the CBX Magento module adds:

0. **Switched on by the guard's presence.** `Rovexo_Cbx_KenedoLoader::initKenedo()` (every Magento
   boot path goes through it) sets `KenedoPlatformMagento2::$signInGuardInstalled = true` when the
   module's `Rovexo\Cbx\Plugin\Customer\SecondSignInStep` exists. An older module without it
   keeps the feature off. Otherwise a customer could set up a second step Magento's login form never asks for.
1. **`Plugin\Customer\SecondSignInStep`, `afterAuthenticate` on
   `Magento\Customer\Api\AccountManagementInterface`.** Registered in the module's global `etc/di.xml`,
   so every area is covered:
   - `customer/account/loginPost`;
   - the checkout's AJAX login (`customer/ajax/login`);
   - REST and GraphQL customer tokens (`CustomerTokenService`).

   It runs after a right password only:
   - It boots ConfigBox if needed. If that fails, it lets the sign-in through and logs it: a broken
     ConfigBox must not lock every customer out.
   - It lets `$checkingPasswordForConfigbox` through: ConfigBox's own sign-in asks for the step itself.
   - Otherwise, for an account where `needsSecondSignInStep()` is true, it throws a `LocalizedException`:
     "This account is protected with a second sign-in step. Please sign in on the store's sign-in page,
     which asks for it."

   Per way of signing in:
   - **Login form:** the plugin also sets a flag in the customer session. Magento sends the browser back
     to its login page, and `Plugin\Customer\LoginPageRedirect` forwards it once to ConfigBox's sign-in
     page, whatever the "Sign-in page" setting. The sentence shows there, and the card asks for password
     and code.
   - **AJAX login** (the sign-in inside the checkout, and Magento's popup): `Plugin\Customer\SecondStepFromCheckout`
     answers with a `redirectUrl` to ConfigBox's sign-in page, which Magento's script follows. The sentence shows
     there, and the customer comes back to the page they were on.
   - **REST / GraphQL customer tokens: refused.** The safe default. A token would be a way past the second step; such a customer's
     integration uses a ConfigBox API key. Magento's token service replaces the sentence with its own
     "The account sign-in was incorrect ..." (401) - it reveals nothing about the account.
2. **Persistent cart / "Remember me"** (`Magento_Persistent`) restores a customer without a password,
   but only as a guest-with-cart until they sign in, and that sign-in asks the guard. Nothing to wire.
3. **Account pages:** "Account security" in `customer_account_navigation` (the module's
   `view/frontend/layout/customer_account.xml`, block `Block\Account\SecurityLink`). It links to
   `ConfigboxAccountSecurity::getPageUrl()` and hides itself while `isAvailable()` is false.
4. **Admin users** are not affected: Magento's `Magento_TwoFactorAuth` stays in charge of them, and
   ConfigBox's back office there reads its own admin session (`getBackOfficeUserId()`).
5. **OAuth consent:** as on WordPress, nothing to wire.
6. **Sign-ins without a password** (Magento's "Login as Customer", social login modules) are not
   the guard's matter: "Login as Customer" is a staff action, third-party ones are the site's choice.
7. **Passwords ConfigBox sets** (Account security's "Change password", the sign-in page's "Forgot your
   password", an invitation's password): `KenedoPlatformMagento2::changeUserPassword()` goes through
   Magento's own reset (a one-off token, then `AccountManagement::resetPassword()`). That applies Magento's
   password rules and ends the customer's other sessions.
8. **Encryption key:** the authenticator secrets are encrypted with a key derived from Magento's
   `crypt/key`. "Change encryption key" in Magento's admin therefore invalidates authenticator apps and
   backup codes; passkeys survive. The store's staff reset is the way back for a customer.
9. **Passkeys:** the RP ID is the host of the store's base URL. The expected origin takes the request's own
   scheme for that host, so a base URL that says `http://` on an https page does not break them; see
   "Relying party" above.

Tests: cbx-magento `tests/e2e/specs/account-security.frontend.spec.ts` (ACCSEC-M2-01..03):
- an app set up through the account link, then password + code;
- the secret encrypted at rest;
- Magento's form, AJAX login and REST tokens refuse the protected account and let a plain one in;
- a passkey sign-in into Magento.

### Standalone

The standalone host has no accounts, so it has no account security either. The class
`KenedoPlatformStandalone` stays as the test harness of the store: it delegates to it like the other two
(testautomation `accountSecurity`, `op=ownStore`, builds one on any host).

## Flows

### Sign-in (ConfigBox's sign-in page and the modal)

1. `user/loginUser` → `ConfigboxLoginHelper::attemptSignIn()`: rate limit `signin` per address,
   the lock per account (`SIGNIN_LOCKED` while it lasts - the password is not checked), password check
   (ConfigBox account, else the platform's by username); a wrong one is counted toward the lock, a
   right one clears the count.
2. No second step needed: `completeSignIn()` (platform login, ConfigBox session user, cart merge) →
   answer with `redirect` - or the account security prompt (`getAfterSignInUrl()`).
3. Second step needed: nothing is signed in yet. The pending sign-in is in ConfigBox's session
   (`cbx_signin_pending`: account, remember, tries, start; 10 minutes). The answer carries
   `secondStep.methods` (some of `authenticator`, `backup_code`, `passkey`, `elsewhere`); the card
   shows its second panel.
4. `user/verifySecondStep` (method + code, or the passkey answer) →
   `ConfigboxAccountSecurity::checkPendingSecondStep()`: rate limit `signin_second_step` per account
   (10 per 15 minutes) and 5 tries per pending sign-in; then `completePendingSignIn()` with the step
   confirmed. Locked or expired: back to e-mail and password.
5. "Forgot your password" with sign-in after the change: the same pending second step.

### Passwordless with a passkey

`user/getPasskeySignInOptions` (e-mail) → the browser → `user/signInWithPasskey` → `checkPasskeySignIn()`
→ `completeSignIn(..., true)`. Rate-limited like the password. The answer to an address without a
passkey says so (as Joomla's login does) - see Security notes.

### The prompt after signing in

`ConfigboxAccountSecurity::getPromptMode()` per account: `''` when the account is protected or the
policy is `optional` (and nothing was reset); `recommended` - "Protect your account" with **Not now**
(remembered: `prompt_dismissed_at`); `required` - no way around it. After a staff reset the prompt
comes back once even under `optional`. The sign-in goes to Account security with `prompt=1` and the
original destination in `return`; when the customer finished, a card says so with **Continue**.
Required mode is also enforced at the areas' entry (`src/Customer/Controllers/Commerce2CustomerController.php`,
`src/Customer/Controllers/Commerce2PartnerController.php`): every tab but `security` redirects there.

### Agent sign-in (OAuth consent)

`oauth/login` uses `attemptSignIn(..., 'oauth')`. With a second step the card asks for the app code
or a backup code (`oauth/secondStep`, carrying `request_id` and the request's nonce like every card of
the flow); the consent card follows only after it. An account whose policy is `required` and that has
nothing set up gets no consent card - it is asked to set up Account security in the shop first. A
session that is already signed in reached that state through one of the sign-ins above.

### Password-less sign-ins elsewhere

`ConfigboxUserHelper::loginUser()` signs a customer in without a password (checkout registration,
quotation request, save-cart with "create an account", an accepted invitation). It refuses an
account that needs a second step (logged in `custom_account_security`) - the customer signs in
themselves. Punchout passes `$skipSecondStepCheck` (the buyer's system proved itself with the
punchout credentials). New registrations (`user/registerUser`, the partner and company applications) sign
in an account that was made in that request and has no factors. `checkout` goes through
`loginUser()` too.

## The section "Account security"

`view=accountsecurity` sends somebody with an area to the area's tab (`security`, path words
`kontosicherheit` / `securite-du-compte` / `seguridad-de-la-cuenta` / `sicurezza-account` /
`kontosikkerhet` / `kontosakerhet`); everybody else gets the page. Tasks (all POST, signed-in
non-temporary customer, form token `cb_form_token`, JSON answers): `startAuthenticator` (secret and a
QR code made on the server as SVG with the vendored chillerlan library - the secret never leaves the
shop), `confirmAuthenticator`, `createBackupCodes`, `removeFactor` (refused for the last factor while
the policy is `required`), `getPasskeyOptions`, `addPasskey`, `renamePasskey`, `dismissPrompt`,
`changePassword` (current password first; rate limit `signin`). Backup codes are shown only in the
answer that made them; the page itself never carries a secret.

## Settings

Settings > **Sign-in security**: `signin_second_step_staff`, `_partner`, `_company`, `_personal`,
each `optional` | `recommended` | `required` (defaults: staff `recommended`, the rest `optional`). The
kind of an account is the strictest that applies: staff (a back-office user), then a person of a
sales partner, then a member of a company account, else personal. Regional sales managers may reset
the people of their own partners only when the store switches on **Regional sales managers may >
Reset the second sign-in step** (`manager_may_security_reset`, off by default -
`ConfigboxCommerce2ManagerScope::SWITCH_DEFAULTS`).

## Locking an account after wrong passwords

The rate limit `signin` counts per address and is generous (300 tries in 10 minutes - offices share an
address), so slow guessing, or guessing from many addresses, is not stopped by it. `ConfigboxSignInLockout`
counts the wrong passwords **per account** on top of it:

- **The numbers** (system variables, on the Settings screen under **Customer sign-in**, with `apiTitle` /
  `apiDescription` for the API): `signin_lockout_attempts` - wrong passwords that lock (default **10**,
  `0` switches the lock off); `signin_lockout_window_minutes` - within how long (default **15**);
  `signin_lockout_minutes` - how long the lock lasts (default **15**). Generous on purpose: a customer who
  mistypes a few times never meets it.
- **What is counted:** every password ConfigBox checks to sign somebody in - `user/loginUser` (the
  sign-in page and modal) and `oauth/login` (an AI agent's sign-in card), both through `attemptSignIn()`.
  Not counted: passkeys, the codes of the second step (their own limit, `signin_second_step`), and the
  current password the Account security section asks for from somebody signed in already. The platform's
  own login page (Joomla's `com_users`, `wp-login.php`, Magento's customer login) is the platform's and
  follows its own rules.
- **Per account:** the count is kept under `account:<platform user id>`, so the e-mail address and the
  login name of one account count together. Something typed that names no account is counted under
  `login:<sha256 of the lower-cased text>` and locked the same way: an unknown address gets exactly the
  answers a real one gets (401 `LOGIN_FAILED`, then 429 `ACCOUNT_LOCKED`), so nobody learns which
  addresses have an account. The address itself is not stored.
- **While locked** the right password is refused too, with "Too many wrong passwords for this account,
  so it is locked for a while. Please try again later, or reset your password." (`LOGIN_ACCOUNT_LOCKED`).
  The attempts during a lock are not counted and do not lengthen it; after it the full number of tries is
  there again. Signing in with a passkey still works.
- **Ending it early:** a right password clears the count. A new password - "Forgot your password" with
  the code from the e-mail, the Account security section, anything through
  `ConfigboxUserHelper::changeUserPassword()` - ends the lock; the password reset itself is not locked.
  Staff see the lock (or the wrong passwords counted lately) on the customer record, card **Wrong
  passwords**, and lift it with **Unlock now** (`admincustomers.unlockSignIn`, POST with the form token).
- **Events:** `onConfigboxSignInLocked($platformUserId, $cbUserId, $lockedUntil, $failures)` when an
  account is locked (`''` and `0` for an address without an account; `$lockedUntil` UTC), and
  `onConfigboxSignInUnlocked($platformUserId, $cbUserId, $how)` when a lock or count is lifted early
  (`$how` `staff` or `password`). See the [event catalog](../customization/com_configbox_events_and_observers.md).
  A lock is also written to the `configbox` log as a warning.
- **The card** is the template part `signinlock` of the customer record
  (`views/admincustomer/tmpl/signinlock.php`), overridable like every part; its texts are `SIGNIN_LOCK_ADMIN_*`.
- **Table** `#__cbx_signin_lockouts`: `subject`, `platform_user_id`, `failures`,
  `first_failure_at`, `last_failure_at`, `locked_at`, `locked_until` (UTC). Rows without a lock whose
  last wrong password is two days old are pruned on the way.

## What is owed after the password

`SignInRequirement` answers for the back office and for ConfigBox's sign-in page: nothing (`NOTHING`, also when the host asks for the
second step itself), `USE_PASSKEY` (they have one, so the password alone does not do), `SET_UP` (required, and they have nothing
yet) or `USE_LINK` (their sign-in was reset). A passkey owner's password works on its own unless the store **requires** the second
step. Backup codes are offered with the first authenticator app or passkey, and count for both.

## Somebody lost their passkey or app

1. Backup codes, if they kept them.
2. **Ask for help** on the sign-in page (`Help\HelpRequestStore`): it tells the people who may reset. It resets nothing.
3. A colleague resets (`Help\SignInResets::reset()`): on the person's page under Permissions, on the customer record or on the
   company. They must confirm that they spoke to the person. `Help\ResetRights`: nobody resets themselves, a full administrator is
   reset by another one, staff by whoever may change their account in the host, customers by people with `customers:manage`. Never
   a key or an assistant.
4. For the only full administrator: a command on the server, with the server key (`resetOnServer()`). It prints the link.

A reset removes every factor. The person gets a link that works once, for 24 hours, together with their password. Until they
used it, the password alone lets nobody in (`Help\OpenResets`). When the device was **stolen**, asking for help and resetting also
sign the person out everywhere, and their keys and connected apps rest until the sign-in is set up again
(`OpenResets::isPaused()`).
Events: `onCbxSignInHelpAsked`, `onCbxBeforeSignInReset`, `onCbxSignInReset`.

## Staff reset

`ConfigboxAccountSecurity::resetFactors($cbUserId, $reason)`: a reason is required; the factor names
are noted; `removeAllSignInFactors()`; a row in `#__cbx_signin_security_resets` (customer, who -
back-office user id and name -, when, why, what was removed); the use log of the account is cleared;
`setup_requested_at` is set (the prompt comes back); the second-step rate limits of the account are
reset; `KLog` category `custom_account_security`; the customer gets an e-mail
(`ConfigboxAccountSecurityMail::sendResetNotice()`). On the customer record it is a card with the
factors (never a secret), the reset form and the reset history; on a company's record the summary
lists its people as protected or not, with a reset button each.

## Security notes

- **Requests that change something** (removing a factor, renaming a passkey, changing the password,
  staff reset) answer only a POST carrying the session's form token - the request guard every task
  passes (`com_configbox_kenedo_controller.md` §7a, "Request guards"), on top of the section's own check.
- **Secrets at rest, Joomla:** Joomla's own storage - the MFA options are encrypted by `MfaTable`
  with the site secret, passkeys are public keys. ConfigBox's tables hold dates, the reset log and
  SHA-256 hashes of factor ids.
- **Secrets at rest, own store (WordPress, Magento, standalone):** authenticator secrets encrypted
  (sodium secretbox, key derived from the platform's secret - a database dump alone does not decrypt
  them; standalone without a platform secret keeps a generated key in the system vars, i.e. the same
  database); backup codes as keyed hashes; passkeys as public keys. Changing the platform secret
  (WordPress salts, Magento crypt key) makes the authenticator apps and backup codes unusable - the
  customers then need a staff reset.
- **Never logged:** codes, secrets and the browser's WebAuthn answers are not written to any log. The
  log names customers, factor kinds and staff.
- **The QR code** is made on the server (no third-party service sees the secret); the page shows the
  secret only in the answer of `startAuthenticator`.
- **TOTP replay:** on Joomla, as in Joomla's own login, a code can be used again within its window;
  the own store accepts each code once (`last_step`). The rate limits and the 5 tries per pending
  sign-in bound guessing.
- **User verification is not required:** passkeys are asked for with user verification
  "preferred" and the UV flag is not checked, so on an authenticator without a PIN or biometrics a
  passwordless passkey sign-in proves possession only - as Joomla's passkeys behave.
- **Rotating the platform secret** (WordPress salts, Magento's "Change encryption key", which adds a
  new key to `crypt/key`) changes the key the own store derives: authenticator
  apps and backup codes of every customer stop working, passkeys keep working. The customers then
  need a staff reset.
- **Passkey sign-in and account discovery:** asking for passkey options with an e-mail address tells
  whether that address has a passkey, as Joomla's own passkey login does. Rate-limited per address.
- **CSRF:** the storefront tasks require the session form token; the OAuth cards the request's nonce.
- **The password-less sign-ins** listed above refuse protected accounts.

## Tests

`tests/specs/frontend/account-security.spec.ts`: ACCSEC-01 app set-up and sign-in (codes computed in
the spec, `tests/support/totp.ts`), 02 a backup code works once, 03 required mode, 04 recommended and
"Not now", 05 passkey via Chromium's virtual authenticator (CDP `WebAuthn`), 06 staff reset on the
customer record, 07 regional manager reset behind the switch, 08 OAuth card. Throwaway accounts
`test-automation-2fa@…` and `test-automation-2fa-passkey@…` are cleared before each test
(testautomation `accountSecurity`, `op=clear`).

`tests/specs/api/account-security-own-store.spec.ts`: ConfigBox's own factor store through the
standalone platform's methods on the Joomla site (testautomation `accountSecurity`, `op=ownStore`,
platform user ids `e2e-own-store-*`): 01 TOTP, encrypted secret, a code once; 02 hashed backup codes;
03 ES256 passkey through Chromium's virtual authenticator; 04 RS256 and the refusals; 05 ES256 from the
software authenticator (`tests/support/soft-authenticator.ts`) and no double registration.
