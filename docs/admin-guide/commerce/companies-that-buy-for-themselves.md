---
sidebar_position: 9
sidebar_label: Companies that buy for themselves
description: Company accounts for business customers - open to everyone or on request, who belongs to one, their roles, spending limits and approvals, and the customer area they use.
---

# Companies that buy for themselves

> **Audience:** store admins · **Scope:** direct-customer companies in Commerce › Companies, requests for a company account, and the Customer area your customers use · **Last reviewed:** 2026-12-27

**What this does** — A business customer is rarely one person. A company account puts the
colleagues of one company together: they see each other's quotes and orders, the company's
customer group gives all of them the same prices, and the company itself decides how much each
of them may order without asking a colleague. You keep the company; the company keeps its own
people.

> **Where this lives:** **Commerce › Companies** and **Commerce › Account requests** in the CBX
> menu, and **Settings › Direct customers**, for you. The **Customer area** on the storefront, for
> the customer. All of it needs Commerce switched on.

## The two kinds of company

**Commerce › Companies** lists two kinds, told apart by the **Type** column:

| Type | What it is |
|---|---|
| **Direct customer** | The company buys from you for itself. This article |
| **Sales partner** | The company sells your products on to customers of its own - see [Work with sales partners](work-with-sales-partners.md) |

A direct customer's record is the shorter one: partner code, commission, territories and the
company's own customers only show for sales partners.

## How a company comes to be

There are four ways, and they end in the same record. Which of the first two your customers get
is your choice - see [Open to everyone, or on request](#open-to-everyone-or-on-request).

**The customer sets it up.** A signed-in customer opens the **Customer area**, goes to
**Company**, enters the **Company name** (and, optionally, the **VAT ID**) and presses **Set up
the account**. They become the company's administrator. Nothing waits for your approval.

**The customer asks for it, and you approve.** With company accounts set to **On request**, the
same place holds an application instead - see
[Handle a request for a company account](#handle-a-request-for-a-company-account).

**You create it from a customer.** Open **Customers**, open the customer, and find the box
**Company** below the form. For a customer who belongs to no company, choose **Direct customer**
and press **Create company and assign**. The company is made from the customer's company name,
billing address and VAT ID, and the customer is put in it.

**You add it yourself.**

1. Open **Commerce › Companies** and press **Add a company**.
2. Choose the **Type** **Direct customer**, enter the **Company name** and what else you know,
   and **Save**.
3. In the section **Employees**, press **Add a user account** and pick the shop accounts of the
   people who sign in for the company.

![A direct customer's company record](./img/company-record-direct.webp)

The first person of a company is its administrator; whoever is added after that is a buyer until
an administrator of the company says otherwise.

## Open to everyone, or on request

Open **Settings** and the section **Direct customers**. Its first setting, **Turn on direct
customers**, must be **Yes** - switched off, no company accounts are offered at all (see
[Set up the store: the checklist](../getting-started/set-up-the-store-the-checklist.md)).

| Setting | What it does |
|---|---|
| **Company accounts for direct customers** | **Open to everyone**: a customer sets the company account up and uses it at once. **On request**: the customer fills in an application and the company account exists once you approve it |

Who is told about a new request is set in **Permissions > Who handles what**, row **Company account
requests**. Name nobody there and the people of **Every kind that names nobody** are told - see
[Decide approvals](decide-approvals.md).

Switching to **On request** changes nothing for company accounts that exist already. Until a
request is approved the customer orders as a private customer, exactly as before.

## Handle a request for a company account

1. The customer opens **Customer area › Company** (a visitor: the page **Request a company
   account**, where they also enter name, e-mail address and password for their shop account).
   They tell you the company's name, VAT ID and address, who you talk to, and **what they plan to
   buy, and roughly how much**. They get an e-mail saying the request has arrived.
2. You hear about it the same three ways as about a sales partner request: the e-mail, the
   **Account requests** card on the **Dashboard**, and the number next to **Commerce › Account
   requests** in the menu.
3. Open **Commerce › Account requests**. Sales partner requests and company account requests wait
   in the same list, one line each; the line says which it is - **Sales partner** or **Direct customer** - and
   the tabs above the list show one kind only. Click a line to open it.

   ![A company account request on the Account requests screen](./img/account-requests-types.webp)

4. Say which company it is for, and decide:
   - **A new company**, then **Create the company and approve**: the whole company form opens, filled in with the name,
     address and VAT ID from the request. Choose the **Customer Group** its people get, add what is missing, and
     confirm. The person administers the company from then on.
   - A company account you have already: when the name sounds like one of your companies, it is offered first. Otherwise
     choose **One of your companies** and type its name. Press **Approve**. The person joins it as a buyer.
   - **Decline**: you can tell them why, then press **Decline the request**.

   **Add a message** sends a few words along with an approval. They are part of the e-mail the person gets and are shown
   to them in the customer area. Somebody you declined can send the request again.

A regional sales manager with a view of their own does not see company account requests: they
belong to no sales partner.

## What you set on the company

| Section | What you do there |
|---|---|
| **The company** | **Type**, **Company name**, address and contact data |
| **Employees** | Who signs in for the company. **Add a user account** adds somebody, **Remove** takes the ticked rows out - their shop accounts stay |
| **Status** | **Active** or **Suspended** |
| **Prices and conditions** | **Customer Group** - the group everybody in the company is put in. Leave it at **No group for the company - each person keeps their own** and each person keeps their own |

The customer group is the one that matters commercially: set it here once and it counts for
everybody who belongs to the company. On a customer's own record, the **Company** box then says
that the group comes from the company.

To give several companies a group at once - or to put their people into a website group - tick them
in **Commerce › Companies** and use **Set customer group**, **Add to website group** or **Remove from
website group**; see [Several companies or people at once](./work-with-sales-partners.md#several-companies-or-people-at-once).

### Change a member's role, limits or AI agents for the company

Usually the company's administrator does this on the storefront (next section). When they ask you
to, do it in the back office:

1. Open the company under **Commerce › Companies**. The **Employees** list shows each person's
   **Role**, **Order limits, net** (*per order*, *per month*, or *no limit*) and **May set up AI
   agents**.
2. Press **Change** in the person's **Role** cell. A dialog opens with **Role**, **May set up AI
   agents**, **Per order, net** and **Per month, net**; leave a limit empty for no limit.
3. Press **Save**. The list updates in place. A refusal - an amount that is not above zero, or
   demoting the company's last administrator - is marked under its field and the dialog stays open.

**Per month** counts the net value of what the person ordered since the first of the month, without cancelled orders. In a
Magento shop that includes the orders from Magento's own checkout. A refund does not give the amount back.

The rule is the same one the company's administrator meets on the storefront, and the change is
logged with your user. The employees of a **sales partner** have no roles or limits, so their list
shows none and offers no **Change**. A regional sales manager does not see **Change**.

On the set-up form and the request form on the storefront, the VAT ID, the address lines, the
postal code and the phone show and are needed as **Settings › Customer fields** says in
its *Account* column - like the storefront's other customer forms. The state is left out where that column hides it, and otherwise stays optional.

## What the company does itself

Roles and spending limits are the company's business, not yours. Its administrator sets them on
the storefront, in the **Customer area** under **Company**:

- **Accounts in this company** lists the members with their **Role**, their limits **Per
  order, net** and **Per month, net**, and **AI agent** - whether they have connected one (*set up
  (2 connections)*, *none*, or *not allowed*). A suspended member is marked **Suspended**.
- **Add a colleague, or change what one may do** takes the e-mail address of the colleague's
  shop account, a role, the two limits and **May set up AI agents**. A limit left empty means no
  limit.
- **Edit** on a member's row opens a window with what the person may do now - role, limits and
  whether they may set up AI agents - and **Save** changes it. A refused value is marked in the
  window; **Escape** or **Cancel** closes it. A company account always keeps at least one
  administrator: demoting the last one is refused on the role field.
- **Suspend** stops a colleague for now without removing anything: they are signed out, cannot
  sign in (the sign-in page tells them an administrator of their company suspended the account),
  and their API keys and AI agent connections are refused. **Reactivate** lets them in again. Nobody
  can suspend themselves, and the last active administrator cannot be suspended.
- **Remove** takes a colleague out of the company account. Their quotes and orders **stay with the
  company**: they move to the administrator who removes them, and still show who made them
  (*"Lea Aigner, handed over to you"*). The confirmation says how many move. Their API keys and AI
  agent connections are switched off, and purchasing systems they had set up for the company are
  looked after by that administrator from then on. Their shop login stays theirs - without access
  to the company's quotes and orders.

**Lifting a suspension yourself.** A suspended person shows a red **Suspended** badge in the company's
**Employees** list (under the role), with **Lift suspension**. Lifting it lets them sign in again at
once; the company's administrator sees them as active again. A regional sales manager does not see the
button.

**Removing somebody yourself.** **Remove** in the company's **Employees** list does the same as the
administrator's Remove: the person's quotes and orders go to an active administrator of the company and
keep who made them, and their API keys and AI agent connections are switched off. If the person is the
company's only active administrator, Remove is refused - make somebody else administrator first.

| Role | May do |
|---|---|
| **Buyer** | Orders up to the limit; above it an approver decides |
| **Approver** | Is told about orders that wait, and approves what is within their own limit |
| **Administrator** | An approver who also decides who belongs to the account |

**Above a limit nothing is refused - it waits.** The buyer sees that the order will wait and
presses **Ask for approval**. The company's approvers get an e-mail; one of them opens the quote
in the customer area under **Approvals** and presses **Approve and order** or **Decline**. Approving is
what turns it into the order; the buyer is told by e-mail either way. Approvers can also decide on
the website's **Approvals** page, which shows everything that waits for them in one place - see
[Decide approvals](decide-approvals.md).

A customer who connected an AI assistant of their own can give that assistant a limit per order
too. The lowest limit that applies counts, and an order above the assistant's limit waits for
the customer - see
[Let customers use their own assistant](../ai-assistant/let-customers-use-their-own-assistant.md).

## When a customer asks to change its company details

The company's record is yours to keep. On the **Company** tab of the customer area, the company
account's **administrators** press **Edit company details** and send a **change request** from the
window that opens - the fields they want changed (name, VAT ID, address, contact person, phone,
e-mail, website, registration number), or only a message. Only the company name has to stay filled
in. One request waits at a time; sending another replaces it, and they can **Withdraw** it until you
decide. Their company stays as it is until you do.

You decide it exactly like a sales partner's request (see
[When a partner asks to change its company details](work-with-sales-partners.md#when-a-partner-asks-to-change-its-company-details)):

- You are told by e-mail (**Permissions > Who handles what**, row **Company
  details changes** or **Every kind that names nobody**), on the dashboard, in **Account requests** under **Company
  details changes**, and by the **Change requested** badge and filter in **Commerce › Companies**.
- Open the company: the panel above the form lists what was asked, the form is **filled in with what
  was asked** - adjust it if need be and **Save** to apply it. Or write a **Message to the customer
  when you decline** and press **Decline, change nothing** (also on the **Account requests** card).
- The customer is told by e-mail - with the values you saved, or with your message - and the
  **Company** tab of their customer area shows the outcome.

Regional sales managers do not see these requests: a company account of a direct customer is not
one of their partners.

## The customer area

Everything a customer who buys for themselves needs is in one place, with the same tabs for a
private customer and for the people of a company:

| Tab | What the customer finds |
|---|---|
| **Overview** | How many quotes are open, how many orders there are, what waits for their approval, the preferred currency (where you sell in more than one, with the way to change it), and the latest quotes and orders |
| **Quotes**, **Orders** | Their own documents - in a company, everybody's - newest first, with a search, a status filter and who made each. A quote or order opens on a page of its own, with the PDF |
| **Approvals** | Orders above a colleague's limit that wait for this person, and the link **All approvals that wait for you, on one page** to the website's **Approvals** page. Only approvers and administrators have the tab |
| **Addresses** | The address book: add, change, remove, and say which address is used by default |
| **Company** | The company with **Edit company details** (administrators - see above), the person's own role and limits, the company's currency, and the accounts in this company. Without a company: the form to set one up, or the request |
| **Agent activity** | What the customer's own AI assistants did in the store in their name |
| **AI agents** | A guide to connecting their own AI assistant: the address, the steps per AI tool, and what your store allows it |

On a tablet or a narrow window the tabs stay on one line: those that do not fit go into a **More**
menu at its end, and the tab the customer is on always stays visible. On a phone the tabs become one
button that names the page the customer is on and opens the list of all of them. A number on a tab -
approvals waiting - shows on **More** or on that button while its tab is in the list. The partner
area's tabs work the same way.

Above the tabs stand the area's title, the company and **Configure a product**. Who is signed in and the
**Log out** button stand at the end of the **Account** tab; on a phone, **Log out** is the last entry of the
list of tabs. A person's role is on the **Company** tab. The address forms in the area offer the shop's own lists of countries,
states, counties and cities, the same as the checkout.

![The customer area of a company's administrator](./img/customer-area-overview.webp)

## What happens next

Quotes and orders of the company's people appear under **Commerce › Quotes** and **Commerce ›
Orders** like any other. An order that waits for an approval inside the company is still a quote
on your side; it becomes an order when the company approves it.

## Good to know

- **A colleague needs a shop account first.** Nobody gets a login created for them: the colleague
  registers in the shop, then the administrator adds them by the e-mail address of that account.
- **A person belongs to one company.** Somebody in another company account cannot be added to a
  second one, and the people of a sales partner cannot join a company account.
- **A company account keeps at least one administrator.** The last one cannot be turned into a
  buyer.
- **No limits set means no limits.** A company that uses none of this orders exactly as a single
  customer would.
- **After an upgrade** you will find companies you did not create: shop accounts that named a
  company were given one, and accounts sharing a VAT number - or the same company name in the same
  country and postal code - were put in the same company. Nothing changes for them at checkout.
- The **Customer area** needs a place in your storefront menu to be found - whoever builds your
  site adds it once, together with the page **Request a company account** for visitors. Old links
  to the Company account page lead into the customer area.
- **One request at a time.** Somebody whose company account request waits cannot ask for a sales
  partner account as well, and the other way round.

## Related

- [Work with sales partners](work-with-sales-partners.md) — the other kind of request in the same
  list.
- [Set up customer groups](set-up-customer-groups.md) — what the company's group decides.
- [Set up PunchOut accounts](set-up-punchout-accounts.md) — for a company that orders through
  its own purchasing system.
- [Manage customers](../orders/manage-customers.md) — the shop accounts behind the people.
