---
sidebar_position: 14
sidebar_label: Connect SAP Business Network (Ariba)
description: Take PunchOut and purchase orders from buyers on SAP Business Network (SAP Ariba) - your supplier account once, the buyer's network ID per customer.
---

# Connect SAP Business Network (Ariba)

> **Audience:** store admins, with access to your company's SAP Business Network supplier account ·
> **Scope:** the supplier network account in the shop, the buyer's network ID per customer, testing ·
> **Last reviewed:** 2026-12-13

**What this does** — Buyers that use SAP Ariba do not connect to your shop one by one. On **SAP
Business Network** (formerly Ariba Network) your company is **one supplier account**, with one network
ID (ANID), and every Ariba buyer reaches you through it: the network sends their PunchOut requests and
purchase orders to your shop as "AribaNetwork", with the shared secret of your supplier account, and
says which buyer it is by the buyer's own ANID. So in the shop you enter your network account **once**,
and on each customer's PunchOut account the **buyer's ANID** - that is how a request finds the right
customer, and so the right prices.

Order confirmations, ship notices and invoices go back the same way: to the network, from your ANID to
the buyer's.

## Before you start

- You need your company's **SAP Business Network supplier account** and a person who may change its
  configuration.
- The shop's own checkout (**Commerce**) must be on for purchase orders.
- For each buying customer: a PunchOut account in the shop (usually the customer sets one up with
  their system access) and the **buyer's ANID** - ask the customer, or read it from their trading
  relationship request in your network account.

## Steps

1. **In your SAP Business Network account**, open the electronic order routing / cXML configuration
   and note or set:
   - your **ANID** (it starts with `AN`);
   - the **shared secret** for cXML;
   - as the **PunchOut URL** and the **order URL**, the shop's cXML address:
     `https://<your shop>/cbx-api/punchout/cxml` (both the same).
2. **In the shop**, open **Commerce** → **PunchOut and purchase orders**, section **Supplier network
   account (SAP Ariba)**:

   ![The supplier network account](./img/punchout-network.jpeg)

   | Field | Enter |
   |---|---|
   | **Take requests through the network** | On |
   | **Your network ID (ANID)** | your ANID, for example `AN01234567890` |
   | **Sender identity of the network** | leave `AribaNetwork` unless SAP tells you otherwise |
   | **Shared secret** | the shared secret from step 1 (kept encrypted; leave it empty later to keep it) |
   | **Where documents go (production)** | the network's cXML address for documents from suppliers, from your network account |
   | **Where documents go (test account)** | the same for your test account, if you use one |

   Press **Save**. The state shows **On**.
3. **For each Ariba customer**, open their PunchOut account below, enter the **Buyer's network ID
   (ANID)** and press **Save**. Leave **Address for documents** empty: documents then go through the
   network.
4. **Test with the customer.** They start a PunchOut from Ariba, fill a cart, transfer it, and send a
   test purchase order. It appears under **Purchase orders received**; confirm the order and check that
   the confirmation appears under **Documents sent** as sent.

## Good to know

- **One shop, one network account.** Several Ariba buyers - one ANID each - all use the same network
  account in the shop.
- **A request for another supplier is refused.** The network addresses each document to a supplier
  ANID; one not addressed to yours is turned away.
- **Customers that connect directly** (Coupa, Oracle, Dynamics 365, an SAP system with OCI) do not use
  the network: their PunchOut account has its own identity, secret and document address.
- **Purchase orders must be the cart** - see
  [PunchOut and purchase orders](set-up-punchout-accounts.md#when-a-purchase-order-comes-in).
- **Not yet run against the live network.** The exchange follows SAP's published cXML; plan a test order
  with SAP's test account before going live.

## Troubleshooting

- **The network gets "401"** — the sender identity, the shared secret or your ANID in the shop does not
  match the network account; or no PunchOut account carries the buyer's ANID.
- **A document stays "Trying again"** — check **Where documents go** and the shared secret.

For developers → `docs/technical/com_configbox_punchout.md` §6.
