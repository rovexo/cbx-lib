---
sidebar_position: 12
sidebar_label: Invite somebody to an account
description: Send a person an e-mail with a link that works once; they choose a password and are signed in - in the right company, with the right role.
---

# Invite a sales partner's employee or a customer

> **Audience:** store admins · **Scope:** Commerce › Invitations, **Invite a person** on a company, the setting **Invitation links are valid for** · **Platform:** Joomla, Magento (WordPress: being added) · **Last reviewed:** 2026-12-12

**What this does** — You enter a person's e-mail address and name, and say what they are invited
to: a sales partner's company, a company that buys for itself, or a customer account of their own.
They get one e-mail with one button. On the page behind it they choose a password and are signed
in — already in the right company, with the right role. Nobody has to register first, and you
never see or send a password.

**Before you start**

- Commerce is switched on. For a sales partner's employee, the sales partner's company exists
  ([Work with sales partners](work-with-sales-partners.md)); for somebody of a company that buys for
  itself, that company exists ([Companies that buy for themselves](companies-that-buy-for-themselves.md)).
- The site can send e-mail.

## Steps

1. **Open Commerce › Invitations** and press **Invite someone**. Or open the company and press
   **Invite a person** on its card or in its list of people — the company is then chosen already.

   ![The list of invitations](./img/invitations-list.webp)

2. **Fill in the invitation.**

   | Field | What to enter |
   |---|---|
   | **E-mail address** | Where the invitation goes. It is also what the person signs in with. |
   | **First name**, **Last name** | As the e-mail should address them. |
   | **Language of the e-mail** | The e-mail and the page behind the link are in this language. |
   | **Who are you inviting?** | An *employee of a sales partner*, or a *direct customer*. |
   | **Company** | The sales partner; or, for a direct customer, their company — or *No company* for a customer on their own. |
   | **Role in the company** | Only for a company that buys for itself: buyer, approver or administrator. |
   | **Personal note** | Optional. Goes into the e-mail as you write it. |

   ![The invitation dialog](./img/invitations-form.webp)

3. **Press Send invitation.** The list shows the person as **Sent**.

## What the person gets

An e-mail that says who invited them and to what, with the button **Set your password and sign
in**, and how long the link works. The page behind it shows the store, the company and their e-mail
address, asks for a password twice and for their time zone. The password needs at least ten characters (more if your
site asks for more), a letter and a digit, and must not be their e-mail address or one of the
passwords everybody tries first. The page ticks each rule off while they type.

![The page where the person chooses a password](./img/invitations-welcome.webp)

After that they are signed in and land where they work: the partner area, the company's account, or
their customer account.

**On Magento** the person does not choose the password on this page: Magento looks after its
customers' passwords. The page asks them to confirm, sets up their account in the store view of
their language, and Magento sends a second e-mail, its own, with a link to set the password. **That
second link works for 2 hours** (Magento's setting *Customers › Customer Configuration › Password
Options › Recovery Link Expiration Period*, 2 unless you change it), much less than the invitation.
Somebody who misses it uses **Forgot your password?** on the sign-in page, which works the same way.

## What the status tells you

| Status | Meaning | What you can do |
|---|---|---|
| **Sent** | The e-mail went out; the link was not opened yet. | Send again, Withdraw |
| **Opened** | The link was opened; no password was chosen yet. | Send again, Withdraw |
| **Accepted** | The person chose a password and has their account. | — |
| **Expired** | The link was not used in time. | Send again, Withdraw |
| **Withdrawn** | You took the invitation back. | Invite the person anew |

**Send again** sends a new e-mail with a new link. The earlier link stops working at once.
**Withdraw** makes the link stop working.

## Good to know

- **The link works once.** Used, expired and withdrawn links all show the same page, which asks
  the person to request a new invitation.
- **Somebody who has an account already is not invited.** They are added to the company right away
  and get an e-mail that says so; they keep their password. The list shows the invitation as
  *Accepted* with the note *Had an account - added right away*. Without a company there is nothing to
  add them to, and the dialog tells you.
- **Missing or wrong entries are marked where they are.** Press **Send invitation** with fields
  left empty and every one of them is marked at once, with what is missing written under the
  field. The dialog sends nothing until they are filled in.
- **One open invitation per address.** For a second one, send the first again or withdraw it.
- **How long a link works** is a setting: press **Settings** on the Invitations screen, open the
  group **Invitations** and change **Invitation links are valid for** (1 to 90 days, 7 unless you
  change it). Invitations that are out already keep their
  date.
- **A regional sales manager** who signs in to the back office sees and sends invitations into
  their own sales partners' companies only
  ([Give a regional sales manager their own view](give-a-regional-sales-manager-their-own-view.md)).
- **Webhooks:** `invitation.sent` and `invitation.accepted`.

## If something does not work

| What you see | Why | What to do |
|---|---|---|
| *The invitation e-mail could not be sent, so nobody was invited.* | The site could not hand the e-mail to its mail server. | Check the site's mail settings, then invite again. |
| The person says the link does not work. | It was used, has expired or was withdrawn — or they opened an earlier e-mail after you sent the invitation again. | Press **Send again** and ask them to use the newest e-mail. |
| The person sees *Please wait a moment*. | The page was opened very often from their network in a short time. | They wait a few minutes and open the link again. |
