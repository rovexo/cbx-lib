---
sidebar_label: "Accounts & sign-in"
sidebar_position: 18
description: "Customers, business buyers and sales partners sign in once and land where they work — a sign-in page and modal of the store's own, a second sign-in step and passkeys, invitations with a one-time link, a customer area, and one signed-in state shared with the website."
---

# Latest features: accounts and sign-in

**Signing in is one step, and it ends where the person works.** CBX has a sign-in page of its own that
signs into the website too, a sign-in card that opens on top of the page when an action needs it and
then carries on, invitations that set an account up in the right company with one link, and areas for
customers and sales partners that say who is signed in. Accounts can be protected with a second
sign-in step or a passkey, and the store decides for whom that is optional, suggested or required.

← [Back to Latest features](README.md)

## At a glance

**Value:** Customers, business buyers and dealers get into their account in one step and land where
they work — without losing what they were doing.

**For:** end customer · B2B buyer · sales partner · merchant (who invites and approves people).

**Problem it solves:** In a store inside a website, the shop and the website often disagree on who is
signed in, a sign-in throws away the configuration in progress, and setting up an account for a
dealer's new employee means passwords sent by e-mail.

**Key benefits:**
- A clean sign-in page with "Forgot your password?", "Keep me signed in" and the ways to a new account.
- A sign-in card opens over the page when needed, and the action carries on afterwards with the
  configuration intact.
- Invite a person by e-mail: they choose a password and land signed in, in the right company and role.
- Customer area and partner area with everything in one place, and who is signed in at the top.
- The store and the website always agree on who is signed in, and Log out ends both.
- A second sign-in step (authenticator app, backup codes) and passkeys, set up by the customer, with
  a reset in the back office for someone who lost their phone.

**Proof points:**
- **Sign-in page setting**: the store's own page or the website's (Joomla, WordPress or Magento
  login); every "Log in" link and every page that needs a sign-in follows it and returns the person to
  where they came from. → [Admin Guide: choose where customers sign in](../../admin-guide/settings/choose-the-sign-in-page.md)
- **Password reset by e-mail code**, not by a link to guess.
- **Invitation links work once** and expire (seven days by default); only a hash of the token is
  stored; passwords need at least ten characters, a letter and a digit, and the page ticks each rule
  off while typing. → [Admin Guide: invite a person](../../admin-guide/commerce/invite-a-sales-partners-employee-or-a-customer.md)
- **Customer area tabs**: overview, quotes, orders, approvals, addresses, company, agent activity,
  AI agents and account security. → [The customer area](../../admin-guide/commerce/companies-that-buy-for-themselves.md#the-customer-area)
- **The configurator can be reserved for signed-in customers**, enforced on every configurator request
  and on add-to-cart. → [Customer identity](../../technical/com_configbox_customer_identity.md)
- **Sign-in security per kind of account** — store staff, sales partners, company accounts, personal
  accounts — each *optional*, *recommended* (suggested after signing in, with **Not now**) or
  *required* (nothing else in the area opens, and no AI agent can be connected, until it is set up).
  A reset needs a written reason, is logged and e-mailed to the customer.
  → [Admin Guide: protect customer sign-ins](../../admin-guide/settings/protect-customer-sign-ins.md)

**What sets it apart:**
- Signing in halfway through does not lose work: the interrupted action (for example "Add to a quote")
  carries on by itself.
- One account model for consumers, company buyers and dealers' employees — invitations, requests and
  approvals all arrive in one queue.

**Platforms:** Joomla: built and tested · WordPress: the sign-in page and invitations are being wired
(not verified); the shared session state is still being completed · Magento 2: Magento's own sign-in
stays the default; invitations work with Magento's own password step. Sign-in security (second step,
passkeys) is **Joomla only** for now: on WordPress and Magento the code is there but stays switched
off, and the section does not appear, until the website's own login is guarded as well.

**Status:** The store's own sign-in page and modal, and sign-in security, landed on 2026-12-13 and are
tested on Joomla; the WordPress and Magento entry points are still to be wired.

**Visuals:**
- [The store's own sign-in page](../../admin-guide/settings/img/sign-in-page.jpeg)
- [The sign-in setting](../../admin-guide/settings/img/settings-sign-in.jpeg) — dark version too
- [Inviting a person](../../admin-guide/commerce/img/invitations-form.jpeg) — dark version too
- [The invitations list](../../admin-guide/commerce/img/invitations-list.jpeg) — dark version too
- [The page behind the invitation link](../../admin-guide/commerce/img/invitations-welcome.jpeg) — needs retaking (old top bar, a test address)
- [The customer area](../../admin-guide/commerce/img/customer-area-overview.jpeg)
- Visual wanted: the sign-in card opening over the configurator after "Add to a quote".
- Visual wanted: Account security in the customer area (authenticator app, backup codes, passkeys)
  and the **Sign-in security** card on a customer record.

---

## What you can do with it

### Choose where customers sign in

**Settings › Customer sign-in** decides between the store's own sign-in page and the website's. The
store's page signs in to the website as well; someone already signed in sees who they are, **Log out**
and links to their pages; **New here?** offers the ways to an account the store has switched on
(become a sales partner, open a customer account). On Joomla, links to Joomla's own login page lead to
the store's page too.

### Sign in halfway through

Where an action needs a signed-in customer — **Add to a quote** in the configurator, or a page whose
session ran out — the same sign-in card opens on top of the page, and after signing in the action
carries on with the configuration as it was.

### Invite people

Staff invite a sales partner's employee, a member of a buying company (with a role) or a customer on
their own: one e-mail, one button, a page to choose a password, and they are signed in where they work.
Invitations are listed with their state under **Commerce › Invitations**; webhooks announce when one
is sent and accepted. Somebody who already has an account is added to the company at once and told
so by e-mail. Regional sales managers invite people into their own partners' companies only.

### Ask for an account

People can also ask on the storefront: **Become a partner** for a dealer's employee, or a company
account for a business that buys for itself (switched on with **Turn on direct customers**). The
requests wait under **Commerce › Account requests**, and the store approves each person for a company
or declines with a message. → [Sales partners](sales-partners.md) · [companies](b2b-companies.md)

### Protect the account: a second step and passkeys

Under **Account** — a tab of the customer and the partner area — customers set up a
six-digit code from an **authenticator app** on their phone, get ten **backup codes** shown once, add
**passkeys** (fingerprint, face or device PIN) and change their password. With a passkey they sign in
without the password: e-mail address, then **Sign in with a passkey**. On the sign-in card the second
step follows the password on the same card; too many wrong codes lock the sign-in for a few minutes.

**Settings › Sign-in security** decides, per kind of account, whether this is optional, recommended
or required; somebody who is two kinds at once gets the stricter choice. In the back office the
customer record's **Sign-in security** card lists the apps and passkeys (never a code or a key) and
**Reset two-factor sign-in** removes them after you write why; every reset is kept with when, who and
why. A sales partner's record shows its people as **Second step on** or **Password only**, and a
regional sales manager may reset their own partners' people only when the store switches that on
(**Regional sales managers may › Reset the second sign-in step of a sales partner's people**, off by
default).

On Joomla the second step and the passkeys are the website's own (Joomla's multi-factor
authentication and WebAuthn plugins): set up in the shop, they are asked for on the website's login
too, and the other way round.
→ [Admin Guide: protect customer sign-ins](../../admin-guide/settings/protect-customer-sign-ins.md) ·
[technically](../../technical/com_configbox_account_security.md)

### One signed-in state

On every storefront request, CBX and the website agree on who is signed in: a website login is a CBX
customer (created on first sight, a guest's carts carried into the account), and **Log out** ends both
and lands on the shop's home page. Areas that are switched off say so instead of redirecting.

## Requirements, limits and platform availability

- Invitations, the customer area and company accounts are part of **Commerce**, switched on per store.
- No bulk invitations, no CSV import of people and no reminder e-mail.
- "Keep me signed in" needs the website's support (on Joomla the plugin *Authentication - Cookie*).
- Sign-in security needs Joomla's plugins *Multi-factor Authentication - Authenticator app* and
  *System - WebAuthn Passkeys* (on by default); without them the section does not appear. Store
  staff's back-office login follows the website's own settings.
- Built and tested on **Joomla**; see the platform line above for WordPress and Magento.

## Where to read more

- [The sign-in page, technically](../../technical/com_configbox_login_page.md)
- [Invitations, technically](../../technical/com_configbox_invitations.md)
- [Sign-in security (second step, passkeys, resets), technically](../../technical/com_configbox_account_security.md)
- [Customer identity — the binding and the gate](../../technical/com_configbox_customer_identity.md)
- [The customer area and company requests](../../technical/com_configbox_customer_area_and_company_requests.md)

---

*Next: [documents and branding](documents-and-branding.md) · [prices and tax display](prices-and-tax-display.md) ·
[back to Latest features](README.md)*
