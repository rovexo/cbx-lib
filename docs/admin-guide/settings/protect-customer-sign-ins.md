---
sidebar_position: 8
sidebar_label: Protect customer sign-ins (two-factor, passkeys)
description: Ask customers for a second step when they sign in - an authenticator app or a passkey - and reset it for a customer who lost their phone.
---

# Protect customer sign-ins

> **Audience:** store admins · **Scope:** Settings > Sign-in security and Customer sign-in, the customer record, a company's record · **Last reviewed:** 2026-12-22

**What this does** — Customers can add a **second step** to their sign-in: a six-digit code from an
authenticator app on their phone (Google Authenticator, Microsoft Authenticator, 1Password and the
like), with ten **backup codes** for when the phone is not at hand. They can also add **passkeys**,
which sign in with a fingerprint, a face or the device PIN instead of the password. You decide for
which accounts this is optional, suggested or required, and you reset it for a customer who lost
their phone.

Customers set it all up themselves under **Account** (the page Account security) - a tab of the partner area and the
customer area. Nothing is set up for them, and you never see their codes.

> **On Joomla** the second step and the passkeys are the website's own: a customer who set them up in
> the shop is asked for them on the website's login too. Joomla's plugins **Multi-factor
> Authentication - Authenticator app** and **System - WebAuthn Passkeys** must be enabled (they are
> on a fresh installation). Without them the section does not appear.
>
> **On WordPress and Magento** the shop keeps them itself, encrypted, and the website's own login
> asks for them too once ConfigBox's integration guards it - until then the section does not appear.
> On Magento this is for customers only; your admin users keep Magento's own two-factor
> authentication.

## Choose who needs a second step

Open **Settings**, unfold **Sign-in security** and choose for each kind of account:

| Choice | What the customer gets |
|---|---|
| **Optional - offered in the account** | Account security is in their account. Nothing else changes. |
| **Recommended - suggested after signing in** | After signing in they see "Protect your account" with the set-up and **Not now**. Not now is remembered. |
| **Required - must be set up to continue** | After signing in they land on Account security and cannot open anything else of their area until an authenticator app or a passkey is set up. An AI assistant cannot be connected before either. |

The kinds of account:

- **Store staff** - people who also work in your back office, when they sign in on the storefront.
  (Your back-office login follows the website's own settings.)
- **Sales partners** - the people of your sales partners.
- **Company accounts** - members of a company account of a customer who buys for themselves.
- **Personal accounts** - everybody else.

Somebody who is two kinds at once gets the stricter one - staff first, then sales partner, then
company. Press **Save**.

## Reset a customer who lost access

When a customer lost their phone **and** their backup codes, they cannot sign in. Make sure it is
really them - for example call them back on a number you already have - then:

1. Open **Customers** and the customer.
2. The card **Sign-in security** shows how the account is protected: authenticator apps and passkeys
   with their names, when they were added and last used, and how many backup codes are left. It
   never shows a code or a key.
3. Press **Reset two-factor sign-in**, write why (it is kept in the log - for example "Lost phone,
   called back on the number in the order") and press **Reset**.

Their authenticator apps, backup codes and passkeys are removed. The customer gets an e-mail about it,
signs in with the password alone, and is asked to set up Account security again. The card lists
every reset with when, who and why.

### Regional sales managers

On a sales partner's record, the summary lists the partner's people as **Second step on** or
**Password only**. Administrators reset a person from there too (**Reset two-factor sign-in**, with
the reason in the dialog).

A regional sales manager may do this for the people of their own sales partners only when you allow
it: **Settings > Sales partners > Regional sales managers may > Reset the second sign-in step of a
sales partner's people**. It is off until you switch it on.

## Wrong passwords lock the account for a while

Somebody who guesses a customer's password gets ten tries: **10 wrong passwords within 15 minutes
lock the account for 15 minutes**. While it is locked the right password is refused too, and the
sign-in says "Too many wrong passwords for this account, so it is locked for a while. Please try again
later, or reset your password." An e-mail address that has no account is treated exactly the same,
so nobody can find out which addresses are your customers.

- The customer can always **reset the password** ("Forgot your password?" on the sign-in page); the
  new password ends the lock at once. Signing in with a passkey works during a lock too.
- **You can lift it:** open **Customers** and the customer. While the account is locked - or had
  wrong passwords lately - the card **Wrong passwords** shows it; press **Unlock now**. If you are not
  sure who tried, ask the customer to reset the password instead.
- **Change the numbers** under **Settings > Customer sign-in**: *Lock an account after* (wrong
  passwords; **0** switches the lock off), *Within* (minutes) and *Keep it locked for* (minutes).
- Separately, the shop limits the sign-in attempts of one internet address (300 in 10 minutes);
  that one is generous because colleagues in an office share an address.

## Good to know

- **Lost the phone but has backup codes:** the customer signs in with a backup code (each works
  once), removes the old app under Account security and sets up the new phone. No reset needed.
- **Backup codes** are shown to the customer once, when they are made. They can make new ones at any
  time - the old ones then stop working.
- **A passkey** signs in without the password: on the sign-in page the customer enters the e-mail
  address and chooses **Sign in with a passkey**.
- **Too many wrong codes** lock the sign-in for a few minutes; a reset unlocks it.
- **Changing the password** is in Account security as well.
- **WordPress and Magento: keep the site's secret keys.** The shop encrypts the authenticator apps
  with a key made from the website's own secret (WordPress's security keys and salts in
  wp-config.php, Magento's encryption key). Changing those keys - after a break-in, or with
  Magento's **Change encryption key** - makes every customer's authenticator app and backup codes
  stop working (passkeys keep working). Those customers then need a reset as above.
