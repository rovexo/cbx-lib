---
sidebar_label: Which features your store needs
sidebar_position: 1
description: Per country and kind of buyer - Germany, Austria, the rest of the EU, Switzerland, the UK, Canada and the US - which of CBX's legal and tax features are required, recommended or your choice, what CBX does not cover, and why every answer here is best effort and not legal or tax advice.
---

# Which legal and tax features your store needs

> **Available from CBX 4.1.0.** CBX 4.0.x has neither Settings › Legal and tax nor the setup step *Your country
> and the law*, and most of the features on this page are new in 4.1.0 as well.

> **Audience:** store owners · **Scope:** the legal and tax features of CBX, Settings › Legal and tax, the setup
> assistant's step *Your country and the law* · **Last reviewed:** 2026-12-21

> **Best effort, not legal or tax advice.** We researched these rules carefully and keep them up to date as well as we
> can. Still, laws differ from country to country, they change, and only you know your business. Nothing in CBX is
> legal or tax advice, and CBCRV LLC, the licensor of CBX, takes no responsibility for whether your store meets the law.
> Please have your setup checked by your own lawyer or tax adviser.
>
> **Rules last checked:** 21 December 2026

**What this is** — CBX has a set of features that help a store meet the law and its tax office: the legal checkout,
the withdrawal button, the VAT check of EU business customers, the EU One-Stop Shop, tax-exempt customers, invoices
and e-invoices, cookie consent and the data protection tools. Which of them your store needs depends on three
things: **the country of your business**, **who buys from you** (consumers, businesses or both) and **where you
deliver**. This page lists the answer for each country group CBX has rules for, and links to a page per topic.

The setup assistant asks the same three questions in its step **Your country and the law** and shows the same list;
**Settings › Legal and tax** has one switch per feature. Both read the same country rules as this page, with the
same "last checked" date.

**On Magento 2** the checkout is Magento's own, and Magento works out the tax of the orders. So CBX does not offer
these features there: the legal checkout, the withdrawal button, the EU One-Stop Shop and its return, the EC Sales
List, tax-exempt customers, invoices for checkout orders and e-invoices. Their switches are not shown, and the setup
assistant leaves out its steps *Legal texts and withdrawal* and *Invoices and e-invoices*. Use Magento's own settings,
or an extension, for them. Cookie consent, the record of who opens customer data, *Ask before the AI chat* and the
data protection tools work on Magento 2 as well.

## Why we say this

Every page in this section, the setup assistant's step, the Settings section and the back-office AI assistant's
answers about law and tax carry the same note: *best effort, not legal or tax advice*. Here is why.

- **How the rules were researched.** For each country group we read the laws themselves and the pages of the
  authorities that apply them - EUR-Lex for EU law, the German Federal Central Tax Office (BZSt) and the Federal
  Ministry of Finance, Austria's business service portal (USP), the European Commission's VAT pages, the Canada
  Revenue Agency and Revenu Québec - and checked the points that matter most for an online store against them.
  Where we could not confirm a point from such a source, the page says so: *(to be checked by an adviser)*.
- **When.** The date at the top of each page is the day the rules were last checked. Laws change; we check again
  with every release.
- **You decide.** CBX shows what it found and switches features on and off as you say. Whether your store needs a
  feature depends on things only you know - your customers, your products, your turnover, your registrations. If
  you are unsure, ask your lawyer or tax adviser, and show them this page.

## The three questions

1. **Country of your business** - the country in your Store information. The rules of that country, and of the EU
   when it is in the EU, decide what is required.
2. **Who buys from you?** - *consumers* (private persons), *businesses*, or *both*. Most consumer law protects
   consumers only: a store that sells only to businesses can leave several features off
   ([Selling only to businesses](selling-only-to-businesses.md)). This is **not** the same as showing prices with
   or without VAT, which is a separate setting of your customer groups.
3. **Where do you deliver?** - within your country, to other EU countries, or outside the EU. Sales to consumers or
   businesses in other EU countries bring in the EU's VAT rules.

CBX decides per order, not per customer group, whether a buyer is a consumer: an order without a VAT ID and without
a company name is a consumer's; company accounts, sales partners and orders from purchasing systems (PunchOut) are
always a business's.

## The features at a glance

| Feature (switch in Settings › Legal and tax) | What it does | Laws it relates to | Page |
|---|---|---|---|
| **Checkout with legal texts for consumers** | Terms box at the checkout (never pre-ticked), a record of what each customer accepted and which version, every version of your legal texts, the legal PDFs in the order e-mail, the "Order with obligation to pay" button | EU Consumer Rights Directive 2011/83/EU (Art. 6, 8); Germany § 312j BGB; UK Consumer Contracts Regulations 2013 | [Legal texts and withdrawal](../commerce/legal-texts-and-withdrawal.md) |
| ↳ **Withdrawal button** | "Withdraw from contract" on a consumer's order page during the withdrawal period, confirmation, e-mails, the withdrawal on the back-office order | EU Directive 2023/2673 (new Art. 11a of 2011/83/EU), applies from 19 June 2026 | [Legal texts and withdrawal](../commerce/legal-texts-and-withdrawal.md) |
| **VAT-free sales to businesses in other EU countries** | No VAT for an EU business customer in another member state whose VAT ID the EU's VIES service confirms; the consultation number as proof; the EC Sales List | EU VAT Directive 2006/112/EC Art. 138 and 262 | [VAT-free sales to EU businesses](vat-free-sales-to-eu-businesses.md) |
| **EU One-Stop Shop** | The customer's country's VAT for consumers in other EU countries, the EUR 10,000 threshold count, the quarterly OSS return with the BZSt file for Germany | EU VAT Directive Art. 33, 59c, 369a-369k | [Do I need the One-Stop Shop?](do-i-need-the-one-stop-shop.md) |
| **Tax-exempt customers** | Customers with an exemption certificate buy without tax, or without the second tax | US state sales tax; Canadian PST | [Sales tax in the US](sales-tax-in-the-us.md) · [Taxes in Canada](taxes-in-canada.md) |
| **Invoices for checkout orders** | Invoice made when an order is paid (or by hand), one number series, PDF stored, mailed, downloadable | EU VAT Directive Art. 220-240; Germany § 14 UStG; Canada GST/HST invoice rules | [Issue invoices](../orders/issue-invoices.md) |
| ↳ **E-invoices** | ZUGFeRD / Factur-X, XRechnung or Peppol BIS file by EN 16931 next to each invoice; the buyer reference (Leitweg-ID) | EN 16931; Germany's e-invoicing duty from 2025/2027/2028; Belgium from 2026; France from 2026/2027 | [E-invoicing](../orders/e-invoicing.md) |
| **Wait for cookie consent** | Google Analytics, maps and videos from other sites load only after the visitor's yes in your cookie banner | ePrivacy Directive 2002/58/EC Art. 5(3); Germany § 25 TDDDG; GDPR; UK PECR; Québec Law 25 | [Data protection around the world](../settings/data-protection-gdpr.md) |
| **Record who opens customer data** | The Staff activity list: who in your team opened, changed, downloaded or anonymised a customer's data | GDPR Art. 5(2) and 32 (accountability, security) | [Data protection around the world](../settings/data-protection-gdpr.md) |
| **Ask before the AI chat** | An "I agree" click before a visitor's first message to the AI assistant; the notice that it is an AI shows anyway | EU AI Act (Regulation 2024/1689) Art. 50 for the notice; the click is optional | [Data protection around the world](../settings/data-protection-gdpr.md) |
| Data protection tools - *built in* | Data inventory, "Download all data", "Anonymise on a deletion request", the customer's own "Your data" download | GDPR Art. 15, 17, 20; UK GDPR; Swiss FADP; PIPEDA; Québec Law 25; US state privacy laws | [Data protection around the world](../settings/data-protection-gdpr.md) |
| Accessibility - *built in* | Skip link, visible focus, error summary, keyboard use of the whole storefront | European Accessibility Act (Directive 2019/882), from 28 June 2025 | [Make your store accessible](../settings/make-your-store-accessible.md) |
| Second tax - *built in* | A rate with a name and a second tax (GST + PST); shown when your country is Canada or a rate already uses it | Canada's GST/HST, PST, QST | [Taxes in Canada](taxes-in-canada.md) |

How the switches depend on each other, and what "off" does, is on
[Turn legal and tax features on and off](turn-legal-and-tax-features-on-and-off.md).

## Decision guide per country

The words in the tables are the ones the setup assistant shows: **Required by law** - the law asks for it for a
store like yours; **Required past EUR 10,000** - required once you pass the threshold; **Recommended** - not
strictly required, but expected or a cheap protection; **Your choice** - decide by your business; **Not needed** /
**Not for your country** - the rule does not apply to you.

"Consumers" below means you sell to consumers (alone or besides businesses). For a store that sells to businesses
only, see the last column of the first table and [Selling only to businesses](selling-only-to-businesses.md).

### Germany (DE)

| Feature | Consumers | Businesses only |
|---|---|---|
| Checkout with legal texts for consumers | **Required by law** - pre-contract information, the "button solution" of § 312j BGB, confirmation on a durable medium | Recommended (proof of your terms) |
| Withdrawal button | **Required by law** since 19 June 2026 | Not needed |
| VAT-free sales to businesses in other EU countries | Recommended if you sell to EU businesses abroad | Recommended if you sell to EU businesses abroad |
| EU One-Stop Shop | **Required past EUR 10,000** of sales to consumers in other EU countries a year | Not needed |
| OSS return as the BZSt file | Yes - the BZSt portal's CSV import file | - |
| Tax-exempt customers | Your choice | Your choice |
| Invoices for checkout orders | Recommended (or make them in your accounting software) | Recommended |
| E-invoices | Recommended if you also sell to businesses; your choice if you sell to consumers only | Recommended - German businesses must be able to receive e-invoices since 1 January 2025, and send them to German businesses from 1 January 2027 (previous year's turnover over EUR 800,000) and from 1 January 2028 (everyone). Ask your adviser what this means for your store |
| Wait for cookie consent | **Required by law** if you use Google Analytics, Google Maps or external videos (§ 25 TDDDG) | the same |
| Record who opens customer data | Recommended | Recommended |

Invoices and the records behind them are kept for **8 years** in Germany since 1 January 2025 (§ 14b UStG, § 147 AO).

### Austria (AT)

| Feature | Consumers | Businesses only |
|---|---|---|
| Checkout with legal texts for consumers | **Required by law** (Fern- und Auswärtsgeschäfte-Gesetz, FAGG, implementing the EU directive) | Recommended |
| Withdrawal button | **Required by law** since 19 June 2026 | Not needed |
| VAT-free sales to businesses in other EU countries | Recommended if you sell to EU businesses abroad | Recommended |
| EU One-Stop Shop | **Required past EUR 10,000** | Not needed |
| OSS return | CSV to transfer; you file through FinanzOnline (see "Not covered") | - |
| E-invoices | Your choice | Your choice - federal authorities need e-invoices (ebInterface or Peppol) |
| Wait for cookie consent | **Required by law** with Google Analytics, maps or videos | the same |
| Others | as for Germany | as for Germany |

Austria keeps books and invoices for **7 years** (§ 132 BAO) *(to be checked by an adviser)*.

### Other EU countries

The EU directives make most of the list the same in every member state: legal checkout and withdrawal button
**required** for consumer sales, the One-Stop Shop **required past EUR 10,000**, VIES-checked VAT-free sales to EU
businesses **recommended**, cookie consent **required** with analytics, maps or videos. What differs is e-invoicing:

| Country | E-invoices |
|---|---|
| Belgium | **Required** for invoices between Belgian businesses since 1 January 2026, through Peppol (CBX makes the Peppol file; sending it needs a Peppol access point) |
| France | Every business must be able to **receive** e-invoices from 1 September 2026; large and mid-sized businesses **issue** them from 1 September 2026, small ones from 1 September 2027 - through a certified platform (PDP). Factur-X is one of the accepted formats; CBX does not connect to a platform *(to be checked by an adviser)* |
| Poland | KSeF, the national e-invoicing system, is mandatory since 2026 - **not covered by CBX** |
| Italy | e-invoicing through the SdI (FatturaPA) - **not covered by CBX** *(to be checked by an adviser)* |
| Others | public-sector buyers in every member state can receive EN 16931 e-invoices; Peppol or XRechnung-style files usually work - check what your buyers ask for |

Retention periods for invoices differ by country (typically 5 to 10 years) *(to be checked by an adviser)*.

### Switzerland (CH)

| Feature | Recommendation |
|---|---|
| Checkout with legal texts for consumers | Recommended - Swiss law has no statutory terms box, but the record proves what was agreed |
| Withdrawal button | Can stay off - Switzerland has no general right of withdrawal for online purchases |
| VAT-free EU sales, One-Stop Shop | Not for your country |
| Tax-exempt customers | Can stay off |
| Invoices, e-invoices | Invoices recommended; e-invoices your choice (no general duty) |
| Wait for cookie consent | On by default, your choice - Swiss law (FADP, Telecommunications Act art. 45c) asks you to tell visitors about cookies and let them refuse; visitors from the EU must say yes first, so keep it on if you have any |
| Record who opens customer data | Recommended |

See [Selling from Switzerland or the UK](selling-from-switzerland-or-the-uk.md).

### United Kingdom (UK)

| Feature | Recommendation |
|---|---|
| Checkout with legal texts for consumers | **Required by law** for consumer sales (Consumer Contracts Regulations 2013) |
| Withdrawal button | Can stay off - the 14-day cancellation right exists, the EU's button duty does not apply in Great Britain *(to be checked by an adviser)* |
| VAT-free EU sales, One-Stop Shop | Not for your country |
| Wait for cookie consent | **Required** with analytics, maps or videos (UK GDPR and PECR) |
| Invoices | Recommended (VAT invoices for VAT-registered customers) |

See [Selling from Switzerland or the UK](selling-from-switzerland-or-the-uk.md).

### Canada (CA)

| Feature | Recommendation |
|---|---|
| Checkout with legal texts for consumers | Recommended - Québec and Ontario require clear disclosure before an online sale |
| Withdrawal button | Not for your country - no general right of withdrawal; provincial laws give a cancellation right mainly when the disclosure was missing *(to be checked by an adviser)* |
| Tax-exempt customers | Recommended - PST exemptions |
| Second tax | Built in - GST with PST or QST, set per province |
| Wait for cookie consent | Recommended for customers in Québec (Law 25) |
| Invoices | Recommended - GST/HST registrants' invoices must carry certain details |

See [Taxes in Canada](taxes-in-canada.md).

### United States (US)

| Feature | Recommendation |
|---|---|
| Checkout with legal texts for consumers | Recommended - not required by law, but proof of your terms |
| Withdrawal button, EU tax features | Not for your country |
| Tax-exempt customers | Recommended - resellers and non-profits with certificates |
| Wait for cookie consent | Your choice - not required in the US; turn it on if you sell to Europe too |
| Invoices | Your choice |
| Data protection tools | Built in - several states give customers the right to see and delete their data |

See [Sales tax in the US](sales-tax-in-the-us.md).

### Any other country

CBX has no rules on file for other countries yet. The setup assistant lists every feature as *your choice*; decide
with your adviser. If you sell to consumers in the EU from outside it, the EU's consumer rules usually apply to
those sales as well *(to be checked by an adviser)*.

## What CBX does not cover

Some duties exist that CBX does not take care of. Plan them elsewhere:

- **Austria: filing the OSS return.** CBX computes the return; Austria takes it through FinanzOnline, which can
  import an XML file. CBX does not make that file - enter the figures or use your accounting software.
- **Poland: KSeF.** Invoices to Polish businesses must go through the national KSeF system. CBX does not connect to it.
- **Italy's SdI and France's certified platforms (PDP).** CBX makes Factur-X files but does not send them.
- **Sending Peppol invoices.** CBX makes the file; sending needs a contract with a Peppol access point.
- **US: "Do not sell or share my personal information".** California and other states ask businesses that sell or
  share personal data to offer this link. CBX itself does not sell or share data; if your website's other tools
  (advertising, analytics) do, the link is your website's.
- **US sales tax nexus, filing and rate updates.** CBX charges the rates you enter; it does not tell you where you
  must register, does not file returns and does not connect to tax services.
- **The lowest price of the last 30 days** for price reductions (EU Price Indication Directive, Art. 6a). CBX does
  not track it; if you announce reductions, show it yourself.
- **Your legal texts.** CBX shows, versions and attaches them, but it ships no legal texts of its own. The setup
  assistant offers templates with your company details filled in and the places you must complete marked
  **[fill in]**; with the AI helper connected, the assistant can also draft a first version. A template or a draft
  is only a starting point and not legal advice: the texts are yours, so have them checked by your lawyer.
- **Newsletters.** CBX sends none; it only records the customer's newsletter consent.
- **Automatic deletion of customer data.** Nothing is deleted on its own; you anonymise a customer when a deletion
  request comes in.
- **Refunds of money.** You refund through your payment provider; CBX records the refund and your credit note.

## Let the AI assistant help you decide

The back-office AI assistant reads these pages. Ask it, for example, *"Do I need the One-Stop Shop?"* or *"Can I turn
off the withdrawal button? We only sell to businesses."* It looks at your store's own figures - your sales to
consumers in other EU countries, your orders by kind of buyer - recommends one answer, links this guide and the
switch, and ends with the note *Best effort, not legal or tax advice - please check with your adviser.* It switches a
feature only after your explicit yes, and never turns off one that is required by law for your country: for those
it gives you the link, so you decide on the screen yourself.

## In this section

- [Turn legal and tax features on and off](turn-legal-and-tax-features-on-and-off.md)
- [Selling only to businesses (B2B): what you can leave off](selling-only-to-businesses.md)
- [Do I need the One-Stop Shop?](do-i-need-the-one-stop-shop.md)
- [VAT-free sales to EU businesses and the VIES check](vat-free-sales-to-eu-businesses.md)
- [Taxes in Canada: GST, HST, PST and QST](taxes-in-canada.md)
- [Sales tax in the US and tax-exempt customers](sales-tax-in-the-us.md)
- [Selling from Switzerland or the UK](selling-from-switzerland-or-the-uk.md)

Elsewhere in the guide: [Legal texts and withdrawal](../commerce/legal-texts-and-withdrawal.md) ·
[E-invoicing](../orders/e-invoicing.md) · [Issue invoices](../orders/issue-invoices.md) ·
[Data protection around the world](../settings/data-protection-gdpr.md) ·
[Make your store accessible](../settings/make-your-store-accessible.md) ·
[Set up taxes](../commerce/set-up-taxes.md)
