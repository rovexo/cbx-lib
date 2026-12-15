---
title: PunchOut and purchase orders
article: commerce/set-up-punchout-accounts.md
---

Purchasing systems (SAP Ariba, Coupa, SAP S/4HANA, Oracle, Jaggaer and others) send their users into
the shop with PunchOut. The cart goes back to the purchasing system with its prices; the purchase
order that follows is checked against that cart and becomes an order here. Order confirmations, ship
notices and invoices go back.

- The top names your shop's addresses for each protocol (**cXML**, **OCI**, **Secure OCI**) - the
  ones you give to a customer's purchasing team.
- **Supplier network account (SAP Ariba)** - your one supplier account on the network, **On** or
  **Off**: your network ID (ANID), the network's sender identity, the shared secret and where
  documents go.
- **PunchOut accounts** - one per purchasing system and customer, mostly made by the customer's
  administrator with a system access. **Show settings** opens what you set: the addresses carts may go
  back to, the buyer's network ID, your supplier number, where documents go, which documents to send,
  and whether **Purchase orders are approved in the buyer's system**. **Send a test document** tries
  the connection.
- **Purchase orders received** - every purchase order, its answer and the order it became.
- **Documents sent to purchasing systems** - what went back, its status and the last answer. A
  document that was not taken is tried again by itself; **Send again** retries it now.

Purchase orders are taken only while Commerce is on; carts still go back without it.
