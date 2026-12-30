---
sidebar_label: Approve orders placed by AI agents
sidebar_position: 8
description: Have every order an AI assistant places wait until you approved it — and how to approve or decline one.
---

# Approve orders placed by AI agents

> **Audience:** store owners and back-office staff · **Scope:** the setting "Orders placed by AI
> agents are" and the list "Agent orders waiting for approval" · **Last reviewed:** 2026-12-27

**What this does** — A customer's AI assistant can place orders in the customer's name. By default
such an order is an order right away, like one the customer places. If you would rather look at
each one first, have them **held**: the order waits until you approved it.

## Choose what happens to agent orders

1. Open **Settings** and unfold **Customers' AI Assistants (Agentic Storefront)**.
2. Set **Orders placed by AI agents are**:

   | Choice | What it means |
   |---|---|
   | **Accepted automatically** | The order is placed at once. |
   | **Held until you approve them** | Nothing is ordered yet. The order waits in **Agent orders waiting for approval**. |

3. Save.

Your store does not limit what an assistant may order. A customer can set limits for their own
assistant — a largest single order and a total per calendar month. An order above the customer's
limit first waits for the customer. Only when they approved it does it come to you.

## Approve or decline a waiting order

When an order waits, the people named under **Permissions > Who handles what**
(row **Orders placed by AI agents**, or **Every kind that names nobody**) get an e-mail, and so does the
customer. Somebody with the right **Approve AI agent orders** can decide it too.
They can decide it here or on your website's **Approvals** page - whoever decides first decides.
See [Decide approvals](../commerce/decide-approvals.md).

1. Open **Commerce › Agent orders to approve** (the screen is titled *Agent orders waiting for approval*). The number next to it counts what is
   waiting. The order list shows a notice as well.
2. Each waiting order shows the customer, the assistant that placed it, the positions and the total.
   The quote number opens the full quote.
3. Write a **message to the customer** if you want to.
4. Choose **Approve** or **Decline**.

![The list of agent orders waiting for approval](img/agent-orders-waiting.webp)

**Approve** turns it into an order. It appears in your order list and the customer gets an e-mail
with your message. **Decline** orders nothing. The customer reads your message. The assistant cannot
simply try the same order again, but the customer can still place it themselves.

## See that an order came from an assistant

An order or quote an assistant placed says **By an AI agent** with the assistant's name on its
page. An order you approved also shows your message.

## Related

- [Decide who may use an AI agent](../ai-assistant/decide-who-may-use-an-ai-agent.md)
- [See what assistants did](../ai-assistant/see-what-assistants-did.md)
- [Process an order](process-an-order.md)
