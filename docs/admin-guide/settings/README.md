---
sidebar_label: Store settings
sidebar_position: 1
description: The global Settings screen, your store information, the customer-fields matrix and languages.
---

# Store settings

> **Audience:** store admins · **Scope:** the store-wide configuration screens · **Last reviewed:** 2026-12-13

**TL;DR** — Three screens configure the store globally: **Settings** (one big, sectioned form of
shop-wide switches), **Store Information** (your company identity, used on invoices, quotes and
emails), and **Customer Fields** (which address/customer fields appear — and are required — in
each flow). Languages, the custom-field labels and the lists a store sets up once - payment
methods, shipping, countries, currencies, tax classes, customer groups - live inside Settings too,
and so do the store-wide rules for quotes and sales partners.

> **Platform note (Magento 2):** of the three screens only **Settings** exists on Magento-hosted stores,
> and it hides the sections that belong to CBX's own checkout, the payment, shipping and
> country lists among them (Magento owns cart, checkout and emails there). **Store Information** and **Customer Fields** are hidden entirely, and
> languages follow your Magento store views. With the AI add-on the menu also has **Languages**, where
> [AI translates your texts](add-a-language.md). See
> [CBX on Magento 2](../magento2/README.md).

## Articles

- **[Your licence and add-ons](your-licence-and-add-ons.md)** — what your licence includes, the
  three add-ons, free 4-week previews, Check now, and what happens when an add-on ends.
1. **[Keep your store information current](keep-store-information-current.md)** — the company
   identity behind invoices, quotes and emails.
2. **[Tailor the customer fields](tailor-the-customer-fields.md)** — decide, per flow, what
   personal data you collect.
3. **[Tour the Settings sections](tour-the-settings-sections.md)** — every section in the order
   it appears, the lists included.
4. **[Decide who may do what](decide-who-may-do-what.md)** — roles for your staff, invitations, and who handles
   which requests.
   **[Manage keys](manage-api-tokens.md)** — the keys programs and AI tools use to work with your store.
5. **[Connect webhooks](connect-webhooks.md)** — have the store tell other systems what happened,
   as signed JSON POSTed to a URL and retried until it arrives.
   **[Let customers set up webhooks](customer-webhooks.md)** — the webhooks customers and sales
   partners make for themselves in their account, and how you allow, watch, pause or delete them.
6. **[Set the time zones](set-the-time-zones.md)** — which time zone customers, guests and staff
   see dates and times in, and the fallbacks you set.
7. **[Protect customer sign-ins](protect-customer-sign-ins.md)** — ask for an authenticator app or a
   passkey after the password, and reset it for a customer who lost their phone.
8. **[Choose where customers sign in](choose-the-sign-in-page.md)** — ConfigBox's own sign-in page or
   your website's, and what customers see on it.
9. **[Locate visitors by IP address](locate-visitors-by-ip-address.md)** — choose a geolocation service (MaxMind, IPinfo,
   IP2Location.io, Cloudflare), set it up in its portal, and upload or download MaxMind's database file.
10. **[Follow your conversions](follow-your-conversions.md)** — report every step to the order to Google Tag
    Manager and Analytics, set Google up from the store, and read the store's own list of events.
11. **[Add a language](add-a-language.md)** — have your catalogue translated by AI, check the texts in your shop, and show
    the language to customers when you are ready.

## The Settings screen

![The Settings screen](./img/settings.webp)

One form, gathered into **eight sections**, each with a heading and one line saying what is in it.
Inside a section the groups are folded - all but **Currencies, Taxes and Salutations** - and open
with a click on their heading. A feature that is switched off hides its settings and shows a
one-line note instead; what you set is kept.

| Section | Its groups |
|---|---|
| **Store basics** | Languages · Time zones · Currencies, Taxes and Salutations · Countries and regions |
| **Configurator and catalog** | Configurator (with the selection overview on configurator pages) · Custom Fields · Reviews · Materials lists |
| **Quotes and prices** | Quotes (Commerce: automatic or manual pricing, validity, who prices, your own line prices) · Quote and order pages |
| **Checkout and payments** | Checkout · Payment Methods · Shipping · Invoicing · Classic checkout |
| **Customers and sales partners** | Direct customers · Sales partners · Customer Groups · Invitations · Approvals · Customer sign-in · Sign-in security |
| **AI assistants** | AI Configurator Assistant · Customers' AI Assistants · AI Backend Assistant |
| **Connections and tracking** | Connectors · Structured Data and Google Analytics · IP Geolocation tracking |
| **Licence and maintenance** | Licence key · Maintenance · Analysis and Debugging |

**Payment Methods**, **Shipping**, **Countries and regions**, **Currencies, Taxes and Salutations**
and **Customer Groups** hold lists, not switches; an entry opens in a dialog over Settings. They
are not in the CBX menu. [Tour the Settings sections](tour-the-settings-sections.md) walks every
group, and [Which setting applies](../commerce/which-setting-applies.md) says which level wins when
a store setting can be overridden per customer group, company or product.

## Store Information

Your company identity: name, logo, address, contact details, bank account, VAT/registration data.
These feed the placeholders on **invoices, quotations, emails and legal pages** — keep them
current; a wrong IBAN here ends up on real invoices.

![Store Information](./img/store-information.webp)

## Customer Fields

A matrix over every customer/address field: for each of the four flows — **Checkout, Quotation,
Save Order, Profile** — you tick whether the field is **shown** and whether it is **required**.
This is how you require the VAT number at checkout but not in the profile, or hide the phone
field from quotations entirely.

![Customer Fields](./img/customer-fields.webp)

## Good to know

- Most Settings entries take effect immediately on the storefront — change, reload, verify.
- Feature-gating switches (shipping, invoicing, reviews, geolocation, analytics) hide whole
  areas of the admin/storefront when off — if a screen an article mentions is missing, check
  the corresponding switch here first.
