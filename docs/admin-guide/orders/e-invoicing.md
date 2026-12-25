---
sidebar_position: 3
sidebar_label: E-invoicing
description: Have every invoice made as an e-invoice too - ZUGFeRD / Factur-X, XRechnung or Peppol BIS - and what your customers and you need for it.
---

# E-invoicing

> **Available from CBX 4.1.0.** CBX 4.0.x does not have it.

> **Audience:** store admins · **Scope:** invoices of checkout orders (and of classic orders, as a download) · **Last reviewed:** 2026-12-21

> **Best effort, not legal or tax advice.** We researched these rules carefully and keep them up to date as well as we
> can. Still, laws differ from country to country, they change, and only you know your business. Nothing in CBX is
> legal or tax advice, and CBCRV LLC, the licensor of CBX, takes no responsibility for whether your store meets the law.
> Please have your setup checked by your own lawyer or tax adviser.
>
> **Rules last checked:** 21 December 2026 · [Why we say this](../legal-and-tax/README.md#why-we-say-this)

**What this does** — Besides the PDF, each invoice is made as a structured e-invoice by the European standard
EN 16931 that accounting software reads without typing. In Germany and other EU countries businesses must be able to
receive e-invoices, and public authorities require them.

**Not on Magento 2.** E-invoices come with CBX's invoices, and on Magento the invoices are Magento's own. Use Magento's
own settings, or an extension, for e-invoices.

## Who needs e-invoices, and from when

The switch is **E-invoices** in **Settings › Legal and tax**; it needs **Invoices for checkout orders**.

| Country | Duty | What CBX offers |
|---|---|---|
| **Germany** | Every business must be able to **receive** e-invoices since 1 January 2025. **Issuing** to German businesses is required from 1 January 2027 if your turnover in 2026 was over EUR 800,000, and from 1 January 2028 for everyone. Until then a PDF is allowed with the buyer's consent. A plain PDF is not an e-invoice; ZUGFeRD (profile EN 16931 or higher) and XRechnung are. Public-sector buyers want XRechnung with their **Leitweg-ID**. | ZUGFeRD 2.3, XRechnung 3.0 |
| **Belgium** | E-invoices between Belgian businesses through Peppol since 1 January 2026 | Peppol BIS 3.0 file; sending needs an access point |
| **France** | Receiving from 1 September 2026 for all businesses; issuing from 1 September 2026 (large and mid-sized) and 1 September 2027 (small), through a certified platform (PDP) *(to be checked by an adviser)* | Factur-X (= ZUGFeRD) file; no platform connection |
| **Austria** | E-invoices to federal authorities (ebInterface or Peppol); none between businesses | Peppol BIS 3.0 file |
| **Poland** | KSeF, the national system, mandatory since 2026 | **Not covered** |
| **Italy** | SdI (FatturaPA) for invoices between Italian businesses *(to be checked by an adviser)* | **Not covered** |
| **Other EU countries** | Public-sector buyers accept EN 16931 e-invoices; more countries plan B2B duties (EU "VAT in the digital age", from 2030) | ZUGFeRD, Peppol |
| **Switzerland, UK, Canada, US** | No general duty | Can stay off |

## Choose the format

Go to **Settings › E-invoicing** and choose **E-invoice format**:

| Format | What it is | For whom |
|---|---|---|
| **ZUGFeRD 2.3 / Factur-X** | A normal PDF (PDF/A-3) with the XML inside | Everyone - a person reads the PDF, software the XML. The usual choice. |
| **XRechnung 3.0** | XML (UN/CEFACT CII) | German public-sector buyers; they need their **Leitweg-ID** as buyer reference. |
| **Peppol BIS Billing 3.0** | XML (UBL) | Buyers who receive invoices through the Peppol network. |
| **None - PDF only** | | |

- **Offer the XML download to customers** puts **E-invoice (XML)** next to the invoice PDF on the customer's order page.
- **Your Peppol participant ID** (e.g. `9930:DE123456789`) - only for Peppol.

## What it needs

- In **Store Information**: your VAT ID and company register number, address, e-mail, and your bank (IBAN, BIC) for
  invoices paid by transfer. The settings warn when the VAT ID or register number is missing.
- For XRechnung: the buyer's **buyer reference (Leitweg-ID)**. Enter it on the customer (Customers), on their company
  (Companies), or for one order on the order (**Edit the order**). Customers can enter their own in their account
  (**Addresses › Buyer reference for e-invoices**) and on their company's details. Without one the order number is
  used.

## Peppol: sending is up to you

ConfigBox makes Peppol-ready XML; it does not send it. Sending through the Peppol network needs a contract with an
access point provider. Download the XML from the order (**Invoice › E-invoice XML**) and upload it to your provider,
or have a developer connect the provider (see the customization guide's *Invoices, refunds and e-invoices*).

## Leitweg-ID and Peppol IDs

- **Leitweg-ID** - the address of a German public-sector buyer, given to you when they order (format like
  `04011000-1234512345-06`). It goes into the buyer reference (BT-10). Without it, an authority's portal refuses the
  XRechnung.
- **Peppol participant ID** - your address in the Peppol network, scheme and number, for example `9930:DE123456789`
  (German VAT ID) or `0208:0123456789` (Belgian company number). Your access point provider registers it.

## Good to know

- **A second tax that is not VAT** (Canada's PST, a US sales tax) cannot be written in an EN 16931 e-invoice. Such an
  invoice gets its PDF only; the order says so.
- VAT-free deliveries carry the right exemption: intra-EU supply (category K), export (G), tax-exempt customer (E).
- An invoice issued before you chose a format gets its XML (XRechnung, Peppol) when it is first downloaded; a
  ZUGFeRD PDF is made only when the invoice is issued.
