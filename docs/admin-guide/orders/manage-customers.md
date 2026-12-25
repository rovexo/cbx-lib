---
sidebar_position: 4
sidebar_label: Manage customers
description: Customer records — addresses, VAT numbers, group membership, guest accounts, and the All customers list of Commerce.
---

# Manage customers

> **Audience:** store admins, back-office staff · **Scope:** the Customers screen, and All customers in Commerce · **Last reviewed:** 2026-12-12

**What this does** — The customer record is the account behind orders: addresses, contact data,
VAT number, language, and — commercially decisive — the **customer group**. Here you fix typos,
upgrade someone to the trade group, or link a store customer to their site login.

## Steps

1. Open **Customers** in the CBX menu and open a record (the orders list links here from each order too):

   ![The customer form](./img/customer-edit.webp)

2. What you'll actually edit:
   - **Billing Address** — company, salutation, name, address, country/state, email, phone.
   - **Delivery Address** — a separate block; **Same as billing** collapses it.
   - **VAT IN** — the VAT number; for EU B2B customers this drives reverse-charge handling, so
     fixing a wrong one matters.
   - **Customer group** — move the customer between segments; their pricing mode, permissions
     and discounts change with it (see
     [customer groups](../commerce/set-up-customer-groups.md)).
   - **Language** and **Newsletter** — communication preferences; notifications use the
     customer's language.
   - **Platform User ID** — the linked site account; this link is how a login lands on this
     customer record (and in the group its platform group maps to).
3. **Save**.

In a store with Commerce switched on, a box **Company** below the form says which company the
customer belongs to, and links to it. When that company names a customer group, **the company's
group counts** and the group chosen on the customer only applies while they belong to no company.
For a customer without a company, **Create company and assign** makes one from the company name,
billing address and VAT ID - see
[Companies that buy for themselves](../commerce/companies-that-buy-for-themselves.md).

## What happens next

Changes apply to the account and to **future** orders. Placed orders keep the address data they
were ordered with — that's deliberate (the order is the historical record); the order screen
links back here for the current data.

## All customers, in a store with Commerce

A store that has Commerce switched on has a second list, **Commerce › All customers**. It holds
one entry for everybody the store sells to - people and organizations, your own customers and the
customers your sales partners keep with you:

![The All customers list with the Customer of column](./img/all-customers.webp)

- The list shows **Name**, **Type** (**Person** or **Organization**), **Customer of**,
  **Email** and **Phone**.
- **Customer of** says whose customer somebody is: **Direct** for your own, the sales partner's
  name for a customer a partner keeps, and **Sales partner** for the partner companies
  themselves.
- To see one kind only, press **Filters** and choose under **Customer of**: **All customers**,
  **Direct customers**, **Customers of sales partners**, or **Customers of** one particular
  partner. The same bar narrows the list by **Type**, by name, e-mail address or phone number,
  and by **Buys as**.

Open an entry to change it. Its fields are in the section **General**: **Type**, **Name**,
**Email**, **Phone**, **Tax ID** with its **Tax ID type**, **Customer of**, the **Default billing
address** and **Default shipping address**, and **Details withheld**. Below them is the list of
the customer's **Addresses** - add or open an address right there.

Addresses and the links between people and organizations are kept on the records they belong to.
They are not menu entries of their own: an address is on its customer, and who signs in for a
company is on the company, under **Employees** (see
[Work with sales partners](../commerce/work-with-sales-partners.md) and
[Companies that buy for themselves](../commerce/companies-that-buy-for-themselves.md)).

## Good to know

- **Guest checkouts** create temporary records ("No customer account" rows in the orders list
  are their earliest stage). Completed purchases become permanent customers; abandoned
  temporaries are pruned automatically after the lifetime set in **Settings → Maintenance**.
- Which fields customers themselves see and must fill (checkout, quotation, profile) is the
  [Customer Fields matrix](../settings/tailor-the-customer-fields.md) — not this screen.
- **Customers** and **All customers** are two lists for two systems: **Customers** holds the
  shop accounts with the addresses checkout uses; **All customers** is who quotes and orders in
  Commerce are raised for.
- The **custom fields** at the bottom are free-form slots (labels from **Settings**) — usable
  for internal notes like a CRM id, and readable by rules.
