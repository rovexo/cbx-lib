---
sidebar_label: Turn features on and off
sidebar_position: 2
description: The switches in Settings › Legal and tax - what each one turns on, which ones depend on another, what "off" does (the screens go, the data stays) and why CBX asks before you turn off one the law requires for your store.
---

# Turn legal and tax features on and off

> **Available from CBX 4.1.0.** CBX 4.0.x does not have it.

> **Audience:** store owners · **Scope:** Settings › Legal and tax, the setup assistant's step *Your country and
> the law* · **Last reviewed:** 2026-12-21

> **Best effort, not legal or tax advice.** We researched these rules carefully and keep them up to date as well as we
> can. Still, laws differ from country to country, they change, and only you know your business. Nothing in CBX is
> legal or tax advice, and CBCRV LLC, the licensor of CBX, takes no responsibility for whether your store meets the law.
> Please have your setup checked by your own lawyer or tax adviser.
>
> **Rules last checked:** 21 December 2026 · [Why we say this](README.md#why-we-say-this)

**What this does** — Every legal and tax feature of CBX has one switch, in the first section of **Settings**:
**Legal and tax**. A feature that is off has no screens, no menu entries and does nothing; a feature you turn on again
comes back exactly as you left it.

## Before you start

- Answer the setup assistant's step **Your country and the law** first (country, who buys from you, where you
  deliver). The section's top line repeats your answers ("Recommendations for: Germany · consumers and businesses ·
  delivering in the EU") and each switch carries the badge for your store: *Required by law*, *Required past EUR
  10,000*, *Recommended*, *Your choice*. **Change in the setup assistant** changes the answers.
- Switching needs the right to edit the Settings.

## Steps

1. Open **Settings** in the CBX menu. **Legal and tax** is the first section.
2. Read the badge and the one line under each feature. **Why** on a badge links the guide page behind it.
3. Turn the switches you want on or off.
4. Press **Save**. The screens of a feature you switched on appear in the menu on the next page load.

Below the list, the section holds the settings groups of the features - *Legal texts and withdrawal*, *EU One-Stop
Shop*, *VAT ID check*, *Invoicing*, *E-invoicing*, *Data protection*. A group whose feature is off shows one line:
*Switched off. The settings for it show when you switch it on - what you set before is kept.*

## The switches

| Switch | Needs | What "off" means |
|---|---|---|
| **Checkout with legal texts for consumers** | your legal texts written in Store information | No terms box, no legal PDFs in the order e-mail, no consumer notices. Each order still records silently which texts applied, and the button keeps saying "Order with obligation to pay". |
| ↳ **Withdrawal button** | Checkout with legal texts for consumers | No "Withdraw from contract" on order pages, no withdrawal page or e-mails. Withdrawals already declared stay on their orders. The made-to-specification setting belongs to it. |
| **VAT-free sales to businesses in other EU countries** | a store in the EU | Every EU business pays VAT like a consumer. The VIES checks, the "Check the VAT ID again" panel, the background re-check and the EC Sales List go. Check results already on documents stay. There is no separate switch for the VIES check: there is no exemption without a check. |
| **EU One-Stop Shop** | a store in the EU | Consumers in other EU countries are taxed as before CBX had OSS (the delivery country's rate you entered, otherwise your default rate). The threshold tile, the OSS return, its exports and the OSS checks go. The EU VAT rate table and what orders recorded stay. |
| **Tax-exempt customers** | - | The Tax exemptions menu, the customer card and the group field go, and **exemptions stop applying: tax is charged**. The certificates stay. |
| **Invoices for checkout orders** | - | No new invoices. Existing invoices, their numbers and files stay downloadable. Refunds and credit notes stay available. |
| ↳ **E-invoices** | Invoices for checkout orders | No new XML. Stored e-invoices stay downloadable; the buyer reference (Leitweg-ID) field is hidden on customers, its values kept. |
| **Wait for cookie consent** | - | Analytics, maps and videos load at once, without waiting for the visitor's yes. |
| **Record who opens customer data** | - | Nothing new is recorded. The Staff activity list stays readable. |
| **Ask before the AI chat** | the AI assistant | No "I agree" step. The notice that the visitor talks to an AI shows anyway. |

**Built in, no switch:** the data protection tools (they do nothing by themselves, and answering a request for one's
data is a duty almost everywhere), accessibility (nothing to turn off), the second tax on a rate (turning it off would
change prices), the versions of your legal texts and the newsletter consent log (records kept as proof).

## Features that depend on another

- A dependent feature (Withdrawal button, E-invoices) is greyed out while its parent is off, with the reason:
  *Needs "Invoices for checkout orders". Switch that on first.*
- Turning a parent off while its dependent is on asks once: *Turn off invoices? E-invoices goes off with it.* -
  **Keep on** or **Turn both off**.
- Turning a dependent on while its parent is off offers to turn both on.

## Turning off what the law requires for your store

When a switch has the badge *Required by law* for your country and kind of buyer, turning it off opens a dialog that
says why it is required ("For a store in Germany that sells to consumers, EU law has required this button since 19
June 2026"), what goes off, and asks you to tick *I have checked with my adviser that my store does not need it*.
**Turn off anyway** works once the box is ticked; CBX records who chose it and when.

The back-office AI assistant never turns off such a feature for you. It explains, and links the switch, so the
warning and the tick stay with you.

## What happens next

- **Nothing is deleted.** Settings, records, documents, legal-text versions, VAT checks and exemption certificates
  stay when a feature is off. Turn it on again and everything is back as it was, including the modes and numbers you
  set before.
- Orders placed while a feature was off keep what they were placed with: switching the One-Stop Shop on later does
  not re-tax them.

## Good to know

- **Your answers in the setup assistant only recommend.** They preset the switches the first time; after that only
  you change them.
- The assistant's badges come from CBX's country rules, which carry the date they were last checked. A new release
  may change a badge - read the release notes when a badge moves.
- On a store that sells only to businesses, see [Selling only to businesses](selling-only-to-businesses.md) for what
  you can safely leave off.
