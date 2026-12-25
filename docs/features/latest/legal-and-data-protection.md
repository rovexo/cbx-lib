---
sidebar_label: "Legal, tax & data protection (GDPR)"
sidebar_position: 17.5
description: "From CBX 4.1.0: tools for the GDPR and similar laws - the customer's own data download, export and anonymising on request, the staff activity record, waiting for cookie consent - plus the legal checkout, the withdrawal button, the EU One-Stop Shop, invoices and e-invoices, and a country guide that says which of them a store needs. Best effort, not legal or tax advice."
---

# Latest features: legal, tax and data protection (GDPR)

**The tools a store needs to answer the law, in one place.** A customer downloads their own data; staff export or
anonymise a person's data on request; the store records who in the team opened customer data; tracking, maps and
videos wait for the visitor's yes. Around them: the legal checkout, the withdrawal button, the EU's VAT rules and
invoices. A country guide and the setup assistant say which of these a store needs, and Settings › Legal and tax
switches each one. Available from CBX 4.1.0.

← [Back to Latest features](README.md)

> **Best effort, not legal or tax advice.** CBX gives you tools and our research on the rules; whether your store
> meets the law is for you and your adviser to decide.
> [Why we say this](../../admin-guide/legal-and-tax/README.md#why-we-say-this)

## At a glance

**Value:** The duties of the GDPR and of consumer and VAT law come with tools in the store, so they do not need a
developer or a spreadsheet.

**For:** merchant · store admin · the store's data protection officer · developer (who connects a cookie banner or
adds data of their own).

**Problem it solves:** A configurator store keeps a lot about its customers - addresses, VAT numbers, uploaded
files, conversations with the AI assistant. When a customer asks for a copy or asks to be forgotten, somebody has to
find all of it, keep what tax law says must stay, and prove later that the request was answered.

**Key benefits:**
- Customers download their own data; staff answer any other request with one button.
- Anonymising keeps the orders tax law makes you keep, and records the request without personal data.
- Nothing is deleted on its own: you decide.
- One switch per legal or tax feature, with what the country rules say about it.

**Proof points:**
- **"Download my data"** in the customer's account: a ZIP with every area that holds something about them, and their
  uploaded files. → [Data protection](../../admin-guide/settings/data-protection-gdpr.md#send-me-my-data-right-of-access-data-portability)
- **Download all data** and **Anonymise on a deletion request** on the customer screen, with the request's reference.
  → [Data protection](../../admin-guide/settings/data-protection-gdpr.md#delete-my-data-right-to-erasure)
- **Staff activity**: who opened, changed, downloaded or anonymised a customer's data, read-only.
  → [Data protection](../../admin-guide/settings/data-protection-gdpr.md#staff-activity)
- **Wait for cookie consent**: Google Analytics, Google Maps and videos from other sites load only after the
  visitor's yes in the store's own cookie banner. → [Cookie consent](../../customization/com_configbox_cookie_consent.md)
- **A data inventory, a sub-processor list, a record-of-processing template and privacy policy building blocks** in
  the guide. → [Data protection](../../admin-guide/settings/data-protection-gdpr.md#what-cbx-keeps-and-where)

**What sets it apart:**
- The host's own privacy tools include the store's data: Joomla's Users › Privacy, WordPress's Export and Erase
  Personal Data. → [Privacy tools](../../customization/com_configbox_privacy_tools.md)
- A store's own data areas join the export and the anonymising, upgrade-safe.
  → [Privacy tools](../../customization/com_configbox_privacy_tools.md)

**Platforms:** Joomla and WordPress: everything on this page, with the host's privacy tools included · Magento 2:
the data protection tools, cookie consent and the staff activity record; the legal checkout, the withdrawal button,
the One-Stop Shop, tax exemptions, invoices and e-invoices are not there, because the checkout and the tax are
Magento's own. → [Which legal and tax features your store needs](../../admin-guide/legal-and-tax/README.md)

---

## Who it is for, and the problem it solves

Every store that keeps data about people - which is every store. In the EU and the UK the GDPR gives customers the
right to a copy of their data and to have it deleted, and asks the store to protect it and to know who looked at it.
Switzerland, Canada and several US states have similar laws. A store that sells to consumers also meets consumer law
(the terms, the right of withdrawal) and, in the EU, VAT rules for sales to other member states.

## What you can do with it

### Data protection (GDPR and similar laws)

- **Let customers serve themselves.** A signed-in customer downloads all their data from their account.
  → [Send me my data](../../admin-guide/settings/data-protection-gdpr.md#send-me-my-data-right-of-access-data-portability)
- **Answer any other request** - by e-mail, from a guest who ordered once - from the customer screen: see what is
  kept in each area, download it, or anonymise it with the request's reference. Orders within the retention period
  stay as they are; the request is recorded without personal data.
  → [Delete my data](../../admin-guide/settings/data-protection-gdpr.md#delete-my-data-right-to-erasure)
- **Know who looked.** The staff activity list shows who in the team opened, changed, downloaded or anonymised a
  customer's data. → [Staff activity](../../admin-guide/settings/data-protection-gdpr.md#staff-activity)
- **Keep tracking until the visitor agrees.** With *Wait for cookie consent* on, analytics, maps and videos wait for
  the yes in your banner; a "Load map" or play button stands in their place.
  → [Cookies and browser storage](../../admin-guide/settings/data-protection-gdpr.md#cookies-and-browser-storage)
- **Tell visitors they talk to an AI.** The chat always says so; *Ask before the AI chat* adds an "I agree" click.
  → [Data protection](../../admin-guide/settings/data-protection-gdpr.md#around-the-world-which-law-which-tools)
- **Keep logs in check.** Log files are put aside and removed after the days you set.
  → [The settings](../../admin-guide/settings/data-protection-gdpr.md#the-settings)

### Consumer law, VAT and invoices

- **The legal checkout and the withdrawal button**: a terms box, a record of what each customer accepted and which
  version, and a button with which a consumer withdraws online.
  → [Legal texts and withdrawal](../../admin-guide/commerce/legal-texts-and-withdrawal.md)
- **The EU's VAT rules**: VAT-free sales to EU businesses after a VIES check, and the One-Stop Shop with its return.
  → [VAT-free sales to EU businesses](../../admin-guide/legal-and-tax/vat-free-sales-to-eu-businesses.md) ·
  [Do I need the One-Stop Shop?](../../admin-guide/legal-and-tax/do-i-need-the-one-stop-shop.md)
- **Invoices and e-invoices** for checkout orders: ZUGFeRD / Factur-X, XRechnung or Peppol BIS.
  → [Issue invoices](../../admin-guide/orders/issue-invoices.md) · [E-invoicing](../../admin-guide/orders/e-invoicing.md)

### Decide what your store needs

- **A guide per country** - Germany, Austria, the rest of the EU, Switzerland, the UK, Canada, the US - lists each
  feature as required, recommended or your choice.
  → [Which legal and tax features your store needs](../../admin-guide/legal-and-tax/README.md)
- **The setup assistant asks** where your business is, who buys from you and where you deliver, and shows the same
  list with a switch per feature. → [The setup assistant, step by step](../../admin-guide/getting-started/setup-assistant-step-by-step.md#your-country-and-the-law)
- **Switch features on and off** in Settings › Legal and tax; nothing is deleted when one goes off.
  → [Turn legal and tax features on and off](../../admin-guide/legal-and-tax/turn-legal-and-tax-features-on-and-off.md)

## Where it stops

- **Not legal or tax advice.** The guide and the setup assistant are our best effort; have your setup checked by your
  own lawyer or tax adviser. → [Why we say this](../../admin-guide/legal-and-tax/README.md#why-we-say-this)
- **No automatic deletion.** Customer data stays until you act on a request.
  → [The settings](../../admin-guide/settings/data-protection-gdpr.md#the-settings)
- **No cookie banner of its own.** CBX waits for the yes of the banner your website uses.
  → [Cookie consent](../../customization/com_configbox_cookie_consent.md)
- **No legal texts of its own.** CBX shows, versions and attaches your texts; the setup assistant offers templates
  and, with the AI helper, a first draft that you complete and have checked.
  → [Legal texts and withdrawal](../../admin-guide/commerce/legal-texts-and-withdrawal.md)
- **What else is not covered** - filing in Austria, Poland's KSeF, sending Peppol invoices, US sales tax filing -
  is listed in the guide. → [What CBX does not cover](../../admin-guide/legal-and-tax/README.md#what-cbx-does-not-cover)

## Documentation

- Admin Guide: [Data protection (GDPR) - and around the world](../../admin-guide/settings/data-protection-gdpr.md) ·
  [Which legal and tax features your store needs](../../admin-guide/legal-and-tax/README.md) ·
  [Legal texts and withdrawal](../../admin-guide/commerce/legal-texts-and-withdrawal.md) ·
  [Make your store accessible](../../admin-guide/settings/make-your-store-accessible.md)
- Customization: [Privacy tools](../../customization/com_configbox_privacy_tools.md) ·
  [Cookie consent](../../customization/com_configbox_cookie_consent.md) ·
  [Legal and tax switches](../../customization/com_configbox_compliance.md) ·
  [Legal checkout](../../customization/com_configbox_legal_checkout.md)
