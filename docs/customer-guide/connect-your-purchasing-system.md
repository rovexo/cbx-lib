---
sidebar_label: Connect your purchasing system or ERP
description: For company administrators - let your purchasing system (SAP Ariba, Coupa, Oracle, Dynamics 365, SAP), your ERP or Power Automate work in the shop for your company.
---

# Connect your purchasing system or ERP

> **For:** administrators of a company account in a shop that runs on ConfigBox, and people at its
> sales partners · **Last reviewed:** 2026-12-13
>
> The shop shows the same values, with its own addresses, in your account: tab **AI agents**, part
> **Connect your purchasing or ERP system** (the jump link at the top of the tab leads there).

Software of your company can work in the shop without a person at a browser: a **purchasing system**
whose buyers shop here and send the purchase order (PunchOut), an **ERP** that reorders at night, an
**integration flow** (Power Automate, SAP Integration Suite) or an agent on your own servers. It gets a
**system access** of its own: it shops as one more buyer of your company, at your company's prices,
within the limits you set - and it stays when people come and go.

## Ask for an access

1. Open your account, tab **AI agents**, part **Connect your purchasing or ERP system**, and press **Ask for an
   access for a system** (or **Set up a system**). The form opens under the button; **Close** folds it
   away again.
2. Say which system it is, what it should do, who the technical contact is - and what it may do:
   **See products and prices**, **Configure products and request quotes**, or **Order - within the
   limits below**. With PunchOut, choose **cXML** (SAP Ariba, Coupa, Oracle, Dynamics 365, Jaggaer) or
   **OCI** (SAP S/4HANA, SAP SRM).
3. Depending on the shop, the access is ready at once or after the shop approved it (you get an
   e-mail).

![Asking for an access](./img/system-request-form.jpeg)

Only an **administrator** of the company account can set systems up.

## Put the values into your system

Press **Create the secret** (shown once - copy it now) and open **What to enter in your system**:
the token URL, the client ID, the scope, the MCP and REST addresses, and with PunchOut the PunchOut URL
and the identity or user name. Each has a **Copy** button. **Check the setup** goes through everything
a call needs and says what is missing.

![The access with its check](./img/system-checked.jpeg)

### With PunchOut, the order comes back by itself

The buyer shops in the shop, transfers the cart to your purchasing system, and approves it there as
usual. Your system then sends the purchase order to the **same cXML address** - the shop turns it into
an order and sends back an order confirmation, a ship notice (with the tracking number) and an invoice.
Set the shop's address as your system's order URL and tell the shop where your system takes those
documents.

Rules of the shop for purchase orders:

- **One purchase order per transferred cart, with all its lines** - the configured products and their
  prices are checked against the cart.
- **Another quantity: open the cart again** from your system (edit) and transfer it again. A change
  order may change the reference and the addresses only.
- A cancellation works until the order is shipped.

**SAP Ariba:** your company connects to the shop's supplier account on SAP Business Network - give the
shop your **ANID**; there are no own credentials to enter.

## How your system signs in

Under **How the system signs in** you choose what your system supports:

![How the system signs in](./img/system-signin.jpeg)

| Method | For |
|---|---|
| **Client ID and secret** | most systems: SAP BTP and Integration Suite, Business Central, iPaaS tools |
| **Client ID and a key (private_key_jwt)** | systems that sign with their own private key - no shared secret. Paste the public key (PEM) or the address of its key set (JWKS) |
| **API key** | tools that cannot fetch a token, such as **Power Automate** custom connectors. In the connector: security type "API Key", parameter name `X-CBX-Api-Key`, location Header |

Switching ends what the system used before at once.

## Replace a secret without a gap

Next to **New secret** you choose what happens to the old one: it stops at once (after a leak), or it
keeps working for 1 hour, 1 day, 3 days or 7 days while you change your system. The page then says
until when the old one works. The same for the PunchOut secret.

![Choosing how long the old secret works](./img/system-overlap.jpeg)

## Limits, addresses, and what it did

- **Largest single order** and **total per calendar month**: an order above them is not placed - it
  waits for your company's approvers, like a buyer's order. At a sales partner, your colleagues
  approve it.
- **Only from these addresses**: the system may call only from the addresses or ranges you list.
- The system is listed on your company tab as a **System**, with its limits and a **Manage** link.
- The shop's agent activity log records what it does, under the access's name.

![The system on the company tab](./img/system-company-systems.jpeg)

**End access** stops it at once; its quotes and orders stay.
