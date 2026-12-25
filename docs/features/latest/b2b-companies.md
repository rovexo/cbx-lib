---
sidebar_label: "Companies (B2B accounts)"
sidebar_position: 14
description: "A company record behind every business customer — several people buying on one account, with roles, per-order and monthly spending limits, and approvals for what goes above them."
---

# Latest features: companies and B2B accounts

**Business customers are companies, not single logins.** CBX keeps a company record for the business
behind an account, lets several people sign in for that company, and lets the company itself decide
who may order how much — with an approver looking at whatever goes above a limit.

← [Back to Latest features](README.md)

## At a glance

**Value:** Business customers buy as a company — several people on one account, the company's prices
for all of them, and their own approval rules built in.

**For:** B2B buyer (purchasing teams, engineering offices) · merchant.

**Problem it solves:** One shop login per person does not fit how companies buy. Colleagues cannot
see each other's quotes, prices have to be set on every account, and "anything above 5,000 needs a
second signature" lives in an e-mail thread.

**Key benefits:**
- One company account with several buyers, approvers and administrators.
- The company's customer group sets prices, tax mode and shipping for everybody in it.
- Spending limits per person, per order and per month; above a limit the order waits for an approver
  instead of being refused.
- A customer area with the company's quotes, orders, approvals and addresses.
- The same limits apply when an AI assistant or a purchasing system buys for that person.

**Proof points:**
- **Three roles** — buyer, approver, administrator — and **two limits** per person (per order, per
  month, both net). → [Admin Guide: companies that buy for themselves](../../admin-guide/commerce/companies-that-buy-for-themselves.md)
- **The lowest of three ceilings wins**: the person's per-order limit, their monthly limit, and the
  ceiling of the AI or purchasing-system connection that orders for them.
- **Nobody approves their own request**, and an approver's own limit applies to what they approve.
- **Webhooks** for approvals (`quote.approval_requested`, `quote.approval_decided`) and for company
  account requests. → [Webhooks](webhooks.md)
- **Upgrade path**: existing customer accounts that name a company are grouped into company records
  automatically (by VAT number, or by name and postal code).

**What sets it apart:**
- The buying company maintains its own people and limits on the storefront; the store does not have
  to run another company's purchasing policy.
- Dealers and direct customers are the same kind of record, so a customer that becomes a reseller is a
  change of type, not a migration.

**Platforms:** Joomla: built and tested · WordPress: ships with Commerce, not verified · Magento 2:
not available as such — Magento owns customers, cart and orders.

**Visuals:**
- [The customer area of a company's administrator](../../admin-guide/commerce/img/customer-area-overview.webp)
- [A direct customer's company record in the back office](../../admin-guide/commerce/img/company-record-direct.webp) — dark version too
- [The companies list](../../admin-guide/commerce/img/companies-list.webp) — dark version too
- [Inviting a person into a company](../../admin-guide/commerce/img/invitations-form.webp) — dark version too

---

## Who it is for, and the problem it solves

Stores that sell configurable products **to businesses**: a purchasing department with several buyers,
an engineering office where one person configures and another signs off, a customer with a spending
policy.

A shop account per person does not describe that. Colleagues cannot see each other's quotes, prices
and conditions have to be repeated on every account, and "anything above 5,000 needs a second
signature" lives in an e-mail thread. The company record puts those three things in one place.

## What you can do with it

### In the back office

- **One list of every company** under **Commerce › Companies** — the companies that buy for themselves
  (*direct customers*) and your [sales partners](sales-partners.md) side by side, filterable by type
  and status.
- **Conditions on the company, not on each person.** The company's **customer group** applies to
  everybody who signs in for it — and with the group come the price level, the tax mode, whether prices
  are shown at all and which shipping methods are offered.
- **Employees as a list on the record.** Add a shop account to a company, or take one out; the shop
  account itself stays. A person belongs to one company.
- **Create a company from a customer.** On a customer's record, **Create company and assign** makes
  the company from the customer's company name, billing address and VAT ID.
- **Suspend a company** without deleting anything.
- **Change its type.** A direct customer can become a sales partner and back; the people's roles move
  with it.

### On the storefront: the company account

A signed-in customer can **set up a company account** (company name, optional VAT ID) and becomes its
administrator. From then on:

- **Colleagues are added by the e-mail address of their shop account**, each with a role:
  - **Buyer** — orders up to the limit; above it an approver decides.
  - **Approver** — is told about orders that wait, and approves what is within their own limit.
  - **Administrator** — an approver who also decides who belongs to the account.
- **Spending limits per person**: per order and per month, both net, both optional.
- **Everybody sees the same quotes and orders.** A colleague can pick up where another left off.
- **Suspend a colleague for now.** The administrator suspends a person: they are signed out, cannot
  sign in (told why), and their API keys and AI agents stop working until they are reactivated. The
  store sees the suspension in the company's employees list and can lift it.
- **Nothing is lost when someone leaves.** Removing a colleague hands their quotes and orders to the
  administrator who removes them; each still says who made it. Their API keys and AI agent
  connections are switched off.
- **Edit in a window.** Changing a colleague's role, limits and AI agent permission happens in a
  window over the list.
- **Open to everyone, or on request.** The store decides whether a customer sets a company account
  up at once, or applies for one (company, VAT ID, address, contact, what they intend to buy) and
  waits for approval in the same **Account requests** queue as sales partners.
- **A customer area** brings it together: overview, quotes, orders, approvals, the address book, the
  company, and the customer's AI assistants and what they did — for private customers and companies
  alike. The address book asks for what the store's **Customer fields** settings (the *Account*
  column) ask for — company, second line, postal code, state, county — and checks it on the server
  too; the quotes and orders lists filter with searchable selects.
  → [Admin Guide: the customer area](../../admin-guide/commerce/companies-that-buy-for-themselves.md#the-customer-area)

### Spending mandates and approvals

- **An order above a limit is not refused — it waits.** It is kept as a quote awaiting approval, the
  approvers are told by e-mail, and the buyer sees that it waits and why.
- **An approver decides on the quote page**: approve (the quote becomes the order; where the buyer pays
  first, they get a link to check it out and pay - no order before the payment) or decline, with a
  note for the colleague. Nobody approves their own request, and an approver's own limit applies to
  what they approve.
- **Three ceilings, the lowest wins**: the person's per-order limit, their monthly limit, and — where
  an AI assistant or a purchasing system orders for them — the ceiling of that connection. See
  [agentic procurement](agentic-procurement.md).
- **A cost centre** can be given on a quote or an order and is printed on the documents.

## How it works, at a glance

1. A company is one record; people are linked to it as its employees or members.
2. When somebody signs in, CBX asks which company they belong to and takes the customer group from the
   company. The account keeps its own group for the day it leaves the company.
3. On the storefront, the company's administrator maintains members, roles and limits.
4. At ordering, the total is checked against the person's limits. Within them, the order is placed;
   above them it becomes a request an approver decides.

## What makes it different

- **Limits belong to the buying company.** The customer's administrator sets them on the storefront;
  the store does not have to maintain another company's purchasing policy.
- **Parking instead of refusing.** A buyer who is over the limit loses nothing — the configuration,
  the prices and the cost centre wait on the quote until somebody decides.
- **The same rules apply to software.** A customer's own AI assistant, a machine client or a PunchOut
  session buys under the same mandate as the person it acts for.
- **One record type for dealers and direct customers**, so a customer that becomes a reseller is a
  change of type, not a migration.

## Requirements, limits and platform availability

- **Part of Commerce**, the store's module for quotes, orders, companies and customers, which is
  switched on per store and is off by default. The companies list stays available when sales partners
  are switched off.
- **Upgrading an existing store.** The upgrade creates a company record for existing customer accounts
  that name a company: one company per shared VAT number, or per same company name in the same country
  and postal code. The billing address becomes the company's address and the account's customer group
  becomes the company's. Accounts without a company name are left as they are, and nothing changes for
  anybody at checkout.
- **Platforms.** Built and tested on **Joomla**. It is part of the shared CBX application but has
  **not been verified on WordPress**; on **Magento 2**, customers, cart and orders belong to Magento
  and CBX's own shop screens are not shown.
- **On the storefront, a colleague needs a shop account first** — the company's administrator adds
  members by the e-mail address of an existing account. The store itself can
  [invite](../../admin-guide/commerce/invite-a-sales-partners-employee-or-a-customer.md) a person by
  e-mail: they set a password and land in the company with their role.
- **The storefront company page needs a menu entry** to be reachable; CBX does not link to it by itself.
- **Roles and limits are set on the storefront**, by the company's administrator — not in the back office.
- **API keys, assistant connections and PunchOut accounts are bound to one shop account**, not yet
  to the company as a whole.
- **Languages.** The storefront company and customer-area pages have every text translated into
  German, French, Canadian French, Norwegian, Swedish, Danish, Finnish, Dutch, Spanish, European and Brazilian Portuguese, Italian, Polish, Czech, Slovak, Hungarian, Romanian, Russian and Turkish. The back-office screens' form and list
  labels have not been checked language by language.

## Where to read more

- [Admin Guide: work with sales partners](../../admin-guide/commerce/work-with-sales-partners.md) —
  the Companies list, the company record and its employees
- [Admin Guide: set up customer groups](../../admin-guide/commerce/set-up-customer-groups.md)
- [Limits and approvals, technically](../../technical/com_configbox_storefront_mcp.md#9a-finding-specifying-limits-since-3843)
- [Order ceilings, machine clients and rate limits](../../technical/com_configbox_api_tokens_and_scopes.md#12-beyond-the-scope-order-ceilings-machine-clients-rate-limits)
- [Webhooks](../../technical/com_configbox_webhooks.md) — `quote.approval_requested`,
  `quote.approval_decided`

---

*Next: [sales partners](sales-partners.md) · [agentic procurement](agentic-procurement.md) ·
[back to Latest features](README.md)*
