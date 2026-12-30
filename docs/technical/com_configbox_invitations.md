# com_configbox — Invitations to an Account

> **Scope:** how the store invites a sales partner's employee or a direct customer to an account —
> the record, the link, the password rules, the mail, the back-office screen, and what each platform
> has to provide · **Last reviewed:** 2026-12-13

Paths are relative to `docroot/components/com_configbox/`. The admin's side is
[Invite a sales partner's employee or a customer](../admin-guide/commerce/invite-a-sales-partners-employee-or-a-customer.md).

---

## 1. The pieces

| Piece | Where |
|---|---|
| The record: `#__cbx_invitation` | migration `helpers/updates/3.8.56.php` |
| Everything an invitation does | `helpers/invitation.php` — `ConfigboxInvitationHelper` |
| The password rules | `classes/ConfigboxPasswordRules.php` |
| The landing page (storefront) | `src/Customer/Controllers/InvitationController.php`, `views/invitation/`, `assets/javascript/invitation.js`, `assets/css/invitation.css` |
| The back-office screen | `src/Customer/Controllers/InvitationsController.php`, `views/invitations/`, `assets/javascript/invitations.js` |
| "Invite a person" on a company | `views/company/tmpl/summary.php`, `src/Customer/Models/CompanyUsersModel.php` (list task `invitePerson`), `assets/javascript/companyRecord.js` |
| The readable address | `ConfigboxCommerce2Partner::PATH_WORDS['invitation']`, `router.php` |
| The setting | `invitation_validity_days` in the Commerce settings store (`src/Store/Models/ConfigModel.php`, group *Invitations*) |
| Rate limit | `invitation` in `ConfigboxRateLimitHelper::DEFAULTS` (30 openings per 10 minutes per address) |
| Webhooks | `invitation.sent`, `invitation.accepted`, `invitation.withdrawn` (`classes/ConfigboxWebhookEvents.php`) |
| The host's side | `KenedoPlatform::createPlatformUser()` and `changeUserPassword()` |

## 2. The record

`#__cbx_invitation`: who (`email`, `first_name`, `last_name`, `language_tag`), into what (`kind`
`sales_partner` or `direct_customer`, `company_id` or NULL for a single direct customer, `role` for a
direct customer company: buyer, approver, admin), by whom (`invited_by_user_id`, the host's
back-office user, and `invited_by_name` as the mail gives it), `note`, `status`, `token_hash`,
`expires_at`, `sent_at`, `opened_at`, `accepted_at`, `withdrawn_at`, `resend_count`, and what it led
to (`cb_user_id`, `platform_user_id`, `existing_account`, `password_by_host`).

**Status:** `sent` → `opened` (the link was opened) → `accepted`; or `withdrawn`. `expired` is never
written by a job: an open invitation whose `expires_at` has passed *counts* as expired
(`getEffectiveStatus()`), in the list, in the filters and at the link.

One open invitation per address: a second one is refused with "send that one again, or withdraw it".

## 3. The link

- The token is 32 random bytes (`random_bytes`), hex-encoded: 256 bits. The table keeps only its
  SHA-256 (`token_hash`, unique). The clear token exists in the e-mail and nowhere else — not in the
  record, not in a log, not in a webhook.
- It is valid for the setting **Invitation links are valid for … days** (1 to 90, default 7), counted
  from sending. *Send again* makes a new token and a new expiry; the earlier link is dead from then on.
- **GET does not use the link up.** Mail scanners and link previews open links. Opening shows the
  welcome page and at most turns `sent` into `opened`. Only the page's form, sent by POST with a
  password that passes, accepts.
- **Accepting claims the row first.** One `UPDATE … WHERE token_hash = … AND status IN ('sent',
  'opened')` clears the hash and sets `accepted`; whoever changes the row has the link, a second
  request finds nothing. When a later step fails (the host refuses, a database error), the row is
  handed back as it was and the person can try again.
- A link that was used, has expired, was withdrawn or never existed answers with one and the same
  page ("This invitation link does not work any more … ask whoever invited you"), status 200. It
  says nothing about the address, so it cannot be used to find out whether an address has an account.
- The page sends `Cache-Control: no-store`, `Referrer-Policy: no-referrer` and `noindex`: the token
  is in the address.
- The page is rate-limited per address (`rate_limit_invitation`, system variable, `hits/seconds`,
  `0` switches it off): 429 with `Retry-After` and a "please wait" page.

### The address

`…/invitation/<token>` in English, `…/einladung/<token>` in German, and so on — the word comes from
`ConfigboxCommerce2Partner::PATH_WORDS`, the token is the second path segment, and `router.php`
reads both wherever the route anchored (no menu item is needed). On this Joomla site:
`https://…/en/component/configbox/invitation/<token>.html`.

The mail is sent from the back office, where routing yields back-office addresses. So
`ConfigboxInvitationHelper::getStorefrontUrl()` asks the platform for a storefront route in a given
language through the **optional** platform method `getStorefrontRoute($link, $languageTag)` (Joomla:
`Route::link('site', …)` plus the language prefix). A platform without that method gets the plain
`index.php?option=com_configbox&view=invitation&token=…` address, which works everywhere.

Joomla's language filter redirects a bare GET to add `/en/` and lets a POST through; the form posts
to the address the page was opened at, which already carries the language.

## 4. Accepting — what happens on POST

`ConfigboxInvitationHelper::accept($token, $password, $password2)`:

1. The password is checked (`ConfigboxPasswordRules::check()`, then "both fields the same"). A
   failure returns the failed rules; nothing is claimed, nothing created.
2. The row is claimed (see above).
3. The host account: `createPlatformUser(['email', 'firstname', 'lastname', 'locale',
   'sendHostMail' => false], 'invitation')`.
4. The shop account (`#__cbx_users` (old name `#__configbox_users`)) is created or found and linked to the host account, with
   the name and language of the invitation.
5. The password is set through the host: `setHostPassword()`, a wrapper around the platform's
   existing `changeUserPassword($userId, $passwordClear)`. The wrapper catches exceptions and
   **checks the result against what the host then holds** (`passwordsMatch()` on
   `getUserPasswordEncoded()`), because that method answers `true` on hosts that store nothing
   (standalone, Magento). Its answer is `ok`, or a code: `user_not_found`, `refused_by_host`,
   `not_applied`. The clear text is never stored, logged or returned; the shop account gets a copy
   of the host's *hash*, as everywhere else.
6. The person is put into the company (`ConfigboxCommerce2Partner::addPersonByCbUser()`), with the
   role for a direct customer company. A single direct customer gets their party.
7. The row is completed, the person is signed in (`ConfigboxUserHelper::loginUser()`), the webhook
   fires, and the controller redirects (`getLandingLink()`): the partner area for a sales partner's
   employee, the company account (`view=commerce2company`, which redirects into the customer area -
   [Customer area](com_configbox_customer_area_and_company_requests.md)) for a direct customer
   company's person, the customer account (`view=user`) for a single customer.

Outcomes: `signed_in`, `host_mail`, `reset_needed`, `existing_account`, `invalid`, `failed`, `dead`.

**Somebody who has an account already** is not invited: `invite()` adds them to the company right
away (`addPersonByCbUser()` + role), records the invitation as accepted with `existing_account = 1`,
and sends a plain "you were added" e-mail. Without a company there is nothing to add them to, and the
dialog says so. If an address gets an account *between* invitation and acceptance, accepting links
that account, leaves its password alone and tells the person to sign in with the password they have.

## 5. The password rules

`ConfigboxPasswordRules` is the one validator, for the welcome page and for every other form that sets a
password (registration, company account request, sales partner application, security page, change with a code by
e-mail). Forms with one message per field use `getProblem()` and print `getHint()` at the field. Where the host
owns its customers' passwords (`hostSetsPassword()`, Magento), those two answer with the host's rule instead.
Signing in is never checked against the rules, so an older, shorter password keeps working.

The rules:

- at least 10 characters, at most 128,
- at least one letter and one digit,
- not the e-mail address and not its part before the `@`,
- not one of a short built-in list of common passwords (case-insensitive),
- no symbols are forced.

A host that asks for more is respected: the optional platform method `getHostPasswordRules()`
(Joomla: Users › Options › Password Options — minimum length, digits, symbols, upper and lower case)
raises the minimum and adds rules. Joomla's default minimum is 12, so that is what this site shows.

The welcome page lists the rules and ticks them while the person types (`invitation.js` mirrors the
rules it gets as JSON from the server); the server decides, and a refused password comes back with
the failed rules marked and both fields empty.

## 6. A host that owns the password flow (Magento)

`createPlatformUser()` answers `passwordSetByHost`. Where that is true the host has given the person
the way to a password itself — Magento creates the customer without a password and sends its own
welcome e-mail with the set-password link, whatever `sendHostMail` says, and its
`changeUserPassword()` stores nothing. The invitation then runs like this, **decided by that answer
and never by the platform's name**:

1. The store sends the invitation e-mail as everywhere.
2. The person opens the link and confirms on the welcome page.
3. Accepting creates the customer; Magento sends its set-password mail. No password is set by
   ConfigBox, also when the page still asked for one. The row gets `password_by_host = 1`.
4. The page says "Your account is set up — we sent a second e-mail to … with the link to choose your
   password". The person is not signed in; they are after setting the password on Magento's page.
5. The company and the role are attached at step 3 already.

The store remembers the answer (`invitation_password_by_host` in the Commerce settings store). From
the second invitation on, `hostSetsPassword()` is true and the welcome page asks for a confirmation
instead of a password, and the back-office intro text says "a second e-mail lets them choose their
password". Only the very first invitation on such a host shows password fields whose content is
then not used.

A host whose `changeUserPassword()` stores nothing and whose create answer says
`passwordSetByHost = false` (standalone) ends in `reset_needed`: the account exists, and the page
sends the person to the host's "forgot your password" page.

This path is built and not exercised: Joomla always answers `passwordSetByHost = false`.

## 7. The mail

`sendInvitationMail()` / `sendAddedMail()` build HTML and put it into the store's e-mail frame
(`ConfigboxViewEmailtemplate`, the frame of the registration mail), sent through
`KenedoPlatform::sendEmail(…, true)`. The partner mails are written as text and framed by
`ConfigboxMailHelper::frameText()`; a button needs HTML. See [E-mails](com_configbox_emails.md).

The mail is written in the invitee's language (`KText::setLanguage()` for the time of rendering; a
language the store has not activated falls back to the store's default): greeting, who invites and
what for, the personal note as written, one button *Set your password and sign in*, how long the
link works and until which day, the plain link, and "ignore this if you did not expect it".

If the mail cannot be sent, `invite()` removes the row and reports it; `resend()` puts the earlier
token back.

## 8. The back office

**Commerce › Invitations** (`controller=invitations`): the list with status, filters (status,
invited as, name or address), *Invite someone*, and *Send again* / *Withdraw* per row. Tasks answer
JSON (`success`, `message`, `html` = the list as it is now); the dialog's form is HTML from the task
`form`, with `company_id` to open it for a company.

A regional sales manager sees and sends invitations into their own partners' companies only
(`ConfigboxCommerce2ManagerScope`: screen `invitations`, table `#__cbx_invitation` by `company_id`;
`validate()` refuses them any other company and an invitation without one), and only while the
store's switch `invite` (*Regional sales managers may*) is on - it closes `form`, `invite`,
`resend` and `withdraw` ([Regional manager scope](com_configbox_regional_manager_scope.md)).

## 9. Webhooks

| Key | Fires on |
|---|---|
| `invitation.sent` | an invitation was sent, or sent again |
| `invitation.accepted` | an invitation was accepted, or somebody with an account was added right away |
| `invitation.withdrawn` | an invitation was withdrawn; its link stopped working |

Each carries the `invitation` resource exactly as `GET /cbx-api/v1/commerce/invitations/{id}` returns
it ([Commerce REST resources](com_configbox_commerce_api.md), [webhooks](com_configbox_webhooks.md)).
Never the token or the link.

## 10. What a platform provides

| | Joomla | WordPress | Magento 2 | Standalone |
|---|---|---|---|---|
| `createPlatformUser()` | Registered user, random hidden password, username = e-mail, locale; no mail of Joomla's when `sendHostMail` is false; `passwordSetByHost` false | honours `sendHostMail` | sends its mail regardless; `passwordSetByHost` true | — |
| `changeUserPassword()` | stores (User::bind + save) | `wp_set_password()` | answers true, stores nothing → the host-mail path | answers true, stores nothing → `reset_needed` |
| `getStorefrontRoute($link, $languageTag)` (optional) | implemented | not yet: plain address | implemented: `configbox/index/index` in the store view whose locale matches the tag, no form key | — |
| `getHostPasswordRules()` (optional) | implemented | not yet | not needed | — |
| Readable address | `router.php` | the host's own rewrite for `view=invitation` + `token` | not yet: `/<store>/configbox/index/index/?option=com_configbox&view=invitation&token=…` (works) | — |

**Magento, verified end to end 2026-12-12** (cbx-magento `tests/e2e/specs/invitation.admin.spec.ts`,
C2-INVITE-M2-01…03: back-office dialog → mail → cold browser → Magento's set-password mail):

- ConfigBox mail goes through Magento's own transport (`KenedoPlatformMagento2::sendEmail()`; it was
  a stub answering false until that day, so no ConfigBox mail had ever left a Magento store).
- The page is drawn inside the store's page by the module's layout `configbox_index_index` (not
  page-cached); the storefront controller no longer defaults an empty `controller` to the back-office
  dashboard, which turned every `view=` page into a 500.
- Magento's form-key check is waived for `view=invitation` only (`Controller/Index/Index::validateForCsrf`):
  a cold browser's page-cache JS replaces the form key before the form posts, so the POST bounced to the
  home page with "Invalid form key". The token is the secret that authorises the POST.
- Magento's set-password link (the host's mail) lives **2 hours** by default
  (`customer/password/reset_link_expiration_period`), much shorter than the invitation. After that the
  person uses "Forgot your password?", which works.
- First invitation on a fresh store: the password fields show and their content is discarded; the
  done page says a second mail is coming, which is true.

`sendHostMail` (bool, default true) is new in `createPlatformUser()`'s `$data`; it is documented on
the interface. No method was added to `InterfaceKenedoPlatform` for invitations.

## 11. Invitations to work for the store

People who get a role are invited on **Permissions > People** (`src/Access/Staff/Invitations/`). They have a table of their own,
`#__cbx_staff_invitation`: these invitations give roles of the host, not membership of a company. The link, the status words, the
password rules and the page `invitation` are the same as above; `InvitationController` asks `AcceptedInvitations` when a
token is one of these.

- **Who may:** whoever may edit people in the host (`StaffRights::mayAddPeople()`), and only with roles whose rights they have
  themselves. It is asked again when the link is used: if the inviter may not invite any more, or is blocked, the link is dead.
- **Somebody with an account** gets the roles at once and an e-mail; there is no link.
- **Accepting** makes the host's account (`StaffRights::makeAccount()`) with the roles, and its customer record. Then the page
  offers a passkey or an authenticator app, or asks for one where the store requires it for staff.
- **Mails:** `StaffInvitationMails`, type `staffinvitation` in `onConfigboxCommerceBeforeMail`.
- **Events:** `onCbxBeforeStaffInvite`, `onCbxStaffInvited`, `onCbxStaffInvitationAccepted`; see the
  [customization guide](../customization/com_configbox_permissions.md).

## 12. Tests

cbx-joomla: `tests/specs/backend/invitations.spec.ts` (C2-INVITE-01 to -10),
`tests/specs/cli/platform-user.spec.ts` (HOST-USER-01 to -04),
`tests/specs/backend/regional-manager-view.spec.ts` (C2-MGR-14). The e-mails are read from Mailpit
(`tests/support/mail.ts`). Test seams: the testautomation tasks `createPlatformUser`,
`setHostPassword` and `checkPassword`.
