---
sidebar_position: 10
sidebar_label: PunchOut and purchase orders
description: Let a customer's purchasing system (SAP Ariba, Coupa, Oracle, Dynamics 365, SAP S/4HANA) send its users into your shop, take the cart back, send the purchase order and get confirmations, ship notices and invoices.
---

# PunchOut and purchase orders

> **Audience:** store admins · **Scope:** the PunchOut and purchase orders screen - making, re-keying and ending accounts, where
> the documents go, the purchase orders received, the documents sent; the same on the command
> line and through AI agents · **Last reviewed:** 2026-12-15

> **Add-on:** PunchOut and purchase orders are part of the add-on **AI agents, procurement and API**. Without it their screens are hidden and their data is kept. See [Your licence and add-ons](../settings/your-licence-and-add-ons.md).

**What this does** — Large customers do not order in a shop. Their purchasing system (SAP Ariba,
Coupa, Oracle, Microsoft Dynamics 365, SAP S/4HANA and the like) sends its user *into* your shop, lets
them configure and fill a cart there, and takes the cart back. That is **PunchOut**. The cart goes
through the customer's approval in their system, and then their system sends you the **purchase
order**. CBX takes it and it becomes an order in your shop - but only if it is exactly the cart that
went back, with the same configurations and the same prices. When you confirm, ship and get paid, the
purchasing system is told: an **order confirmation**, a **ship notice** and an **invoice** go back to it.

CBX speaks the two formats purchasing systems use: **cXML** (Ariba, Coupa, Oracle, Dynamics 365,
Jaggaer) and **OCI** (SAP). Purchase orders and the documents back are cXML; an SAP system without
Ariba sends its orders by its own channels (IDoc, EDI), which CBX does not take.

## Before you start

- **Purchase orders need the shop's own checkout** (Commerce). Without it, carts still go back to the
  purchasing systems, and orders reach you the way the customer's orders always have.
- **Usually the customer sets PunchOut up themselves**, as part of a system access - see
  [Give purchasing and ERP systems access](give-purchasing-systems-access.md). The identity and the
  secret are theirs. What you set is below.
- **For SAP Ariba** your shop is one supplier account on SAP Business Network for every buyer: set that
  up once - see [Connect SAP Business Network (Ariba)](connect-sap-business-network.md).

## The screen

Open **Commerce** → **PunchOut and purchase orders** (also reached from **System accesses**). It
shows, from the top: the addresses to give the buying side, the supplier network account, one fold per
PunchOut account, the purchase orders received and the documents sent.

### An account's settings

Open an account's fold:

![A PunchOut account's settings](./img/punchout-account.webp)

| Setting | What it does |
|---|---|
| **Addresses carts may go to** | One address beginning per line. The cart goes back only to an address that starts with one of them. Empty: any https address the purchasing system names |
| **Buyer's network ID (ANID)** | Only for buyers that come through SAP Business Network - see the Ariba page |
| **Your supplier number in the buyer's SAP (VENDOR)** | Sent with every OCI cart line |
| **Address for documents**, **Your identity there**, **Shared secret there** | Where the buyer's system takes order confirmations, ship notices and invoices, and how your shop signs them. The buying side gives you these. Empty with a network ID: the network account's address is used |
| **Documents to send** | Order confirmation, ship notice, invoice - each can be left out |
| **Purchase orders are approved in the buyer's system** | On (the default): your company limits do not apply again - the purchasing system ran its own approval. Off: an order above a buyer limit waits for the company's approvers in your shop |

Press **Save**. **Send a test document** sends a test to the address you entered and shows whether the
purchasing system took it.

### When a purchase order comes in

It appears under **Purchase orders received** with its number, type (new, change, cancellation), the
answer your shop gave and the order it made. The order is an ordinary order in **Orders**, with the
purchase order number as its reference, the delivery and billing address from the purchase order, and
"PunchOut" as where it came from.

Your shop refuses a purchase order - and tells the purchasing system why - when:

- it names lines your shop did not send, or another price, quantity or article number than the cart had;
- it orders only some lines of a cart, or lines of two carts in one order;
- the same order number came before with other lines.

The buyer then corrects it in their system - for another quantity, by opening the cart again from
their system. A **change** may change the reference and the addresses; a **cancellation** cancels the
order while it is not shipped yet. The same purchase order sent twice never makes two orders.

### The documents back

| You do | The purchasing system gets |
|---|---|
| Set the order to **confirmed** | an order confirmation |
| Set it to **cancelled** (or the buyer cancels) | a rejection |
| Set it to **shipped** - enter the **carrier** and the **tracking number** on the order first | a ship notice with them |
| The order is paid (by the payment provider, or you mark it paid) | an invoice with the order's lines and totals |

![The documents sent to purchasing systems](./img/punchout-documents.webp)

A document the purchasing system does not take is tried again: after 1 minute, 5 minutes,
30 minutes, 2 hours, 6 hours and a day. A refusal is not tried again by itself - read the **Last
answer**, fix the cause with the customer and press **Send again**.

## Make an account yourself

For a customer who does not set PunchOut up in your shop's account area, make the account here:

1. Under **PunchOut accounts** press **New PunchOut account**.
2. **Customer** - type a name or e-mail address and pick the customer. Whoever arrives through the
   account shops as this customer, at this customer's prices.
3. **What the purchasing system speaks** - **OCI** (SAP SRM, SAP S/4HANA) or **cXML** (SAP Ariba,
   Coupa, Oracle, Jaggaer). Ask the customer if unsure.
4. **Identity** - what the purchasing system signs in as: the user name (OCI) or the sender identity
   (cXML). Agree on it with the customer.
5. **Name** - for your own list; empty means the identity. Press **Set up the account**.

![New PunchOut account](./img/punchout-new-account.webp)

The shop makes the **secret** and shows it **once**, with a **Copy** button and everything to give the
customer. Copy it now - the shop keeps no readable copy, and after you leave the page nobody can show it
again.

![The secret, shown once, with what to give the customer](./img/punchout-secret-once.webp)

Give the customer:

| | OCI | cXML |
|---|---|---|
| Address | `https://<your shop>/cbx-api/punchout/oci` (secure OCI: `/cbx-api/punchout/secureOci`) | `https://<your shop>/cbx-api/punchout/cxml` - for setup, purchase orders and profile alike |
| Signs in with | `USERNAME` = the identity, `PASSWORD` = the secret | the identity as sender, the secret as `SharedSecret` |

Then open the new account's fold and enter its settings (the table above).

### A new secret, or ending an account

In the account's fold:

- **New secret** - the shop makes a new secret and shows it once. Choose how long **the old secret keeps
  working** (no, one hour, one day, three or seven days), so the customer can switch their purchasing
  system over without a gap. Choose *No* when the old secret got into the wrong hands.
- **Revoke** - asks first, then turns the account off for good: the purchasing system can no longer sign
  in. Its purchase orders and documents stay. To use PunchOut again, set up a new account.

An account the customer set up with a **system access** shows neither button: its secret is changed and
it is ended under **System accesses**, so the customer is told by e-mail.

### From the command line

The same, for scripts and automation, on the server's command line from the site's folder:

```
php cli/joomla.php configbox:punchout:account acme --for-customer=42                    # OCI
php cli/joomla.php configbox:punchout:account acme-ariba --protocol=cxml --for-customer=42
php cli/joomla.php configbox:punchout:account                                           # list
php cli/joomla.php configbox:punchout:account --new-secret=3 --overlap=24               # old secret 24 h more
php cli/joomla.php configbox:punchout:account --revoke=3
```

The secret is printed once, on the last line. Details: [`configbox:punchout:account`](../../technical/reference/cli/punchout-account.md).

### Through an AI agent (MCP)

The back-office assistant (with its reach set to *Everything*) and outside AI agents connected with an
API key that holds **Access: write** and **Customers: write** (the account shops as a customer) can do the same with the tools `cbx_create_punchout_account`,
`cbx_list_punchout_accounts`, `cbx_new_punchout_secret` and `cbx_revoke_punchout_account` - for example
"set up an OCI PunchOut account for ACME's purchasing". The secret is in the agent's answer once; the
agent activity log records what was done, never the secret.

## Good to know

- **Prices follow the customer** the account shops as - its customer group or its company.
- **The people stay unknown to your shop.** Everybody arriving through one account is the same
  customer to you.
- **Nothing is ordered at the PunchOut.** The cart that goes back is kept as a quote; the order exists
  when the purchase order arrives.
- **Tested against the published formats**, not yet against each purchasing system's live service.
  Plan a test order with each new customer.

## Troubleshooting

- **The purchase order was refused with 406** — the order is not the cart. The **Answer** column says
  which line and what differs.
- **409** — the order number was used before with other lines, or the order is already shipped.
- **450** — the shop's own checkout (Commerce) is off.
- **A document stays "Trying again"** — the address is not reachable; check it with **Send a test
  document**.

For developers → `docs/technical/com_configbox_punchout.md`.
