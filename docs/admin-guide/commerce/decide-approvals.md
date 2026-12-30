---
sidebar_position: 13
sidebar_label: Decide approvals
description: Everything that waits for the store's yes or no - who decides it, the Approvals page on your website, the website group for approvers, and the setup checklist items that go with it.
---

# Decide approvals

> **Audience:** store admins · **Scope:** who decides requests (the screen **Permissions**), the storefront page **Approvals**, the website groups and the setup checklist items that go with them · **Last reviewed:** 2026-12-27

**What this does** — Several things in your store wait for somebody's yes or no: a company that
wants to become a sales partner, a customer who asks for a company account, a partner that wants
its company details changed, a customer who asks to use an AI agent, an order an AI agent placed,
a quote whose prices you release. All of them are decided the same way, by the people whose role says so
or whom you name for them. Named people are told by e-mail, everybody sees what waits for them on one
page of your website, and whoever decides first decides.

> **Where this lives:** who decides is on the screen **Permissions** in the CBX menu (see
> [Decide who may do what](../settings/decide-who-may-do-what.md)); the page is a menu item of your
> website. Requests are also listed on the back-office screens below.

## What waits for a decision

| Kind | What waits | Where else you find it in the back office |
|---|---|---|
| **Sales partner account requests** | A company's request to become a sales partner | **Commerce › Account requests** |
| **Company account requests** | A customer's request for a company account | **Commerce › Account requests** |
| **Company details changes** | A partner's or a company account's request to change its company details | The company's record in **Commerce › Companies** |
| **AI agent use** | A customer's request to use an AI agent | **Commerce › Account requests** |
| **Access for systems** | A customer's request to connect a system of theirs | **Commerce › Account requests** |
| **Orders placed by AI agents** | An order an AI agent placed, held until you approve it | **Commerce › Agent orders to approve** |
| **Quotes waiting for prices** | A quote with manual pricing, waiting for your prices | The quote in **Commerce › Quotes**; on the website also the **Quotes** pricing page |

**Orders above a limit** - a company member's order above what the company lets them spend - is
not the store's to decide. It goes to that company's own approvers. They decide it in their
customer area or on the same **Approvals** page, and nobody at your store is told.

## Who decides

Two things let somebody decide: a right in their role, or their name under **Who handles what**.

### The rights in a role

| Right | Decides |
|---|---|
| **Approve accounts** | Sales partner and company account requests, company details changes, AI agent use, access for systems |
| **Approve AI agent orders** | Orders placed by AI agents |
| **Price quotes** | Quotes waiting for prices |

Give them on **Permissions > Roles**. Ready-made roles carry them: **Customer service** approves accounts,
**Quote desk** prices quotes, **Store manager** and **Store approvers** have all three. Full
administrators may always decide. See [Decide who may do what](../settings/decide-who-may-do-what.md).

### Who is told

1. Open **Permissions > Who handles what**.
2. Press **Change** on the row of a kind. **Every kind that names nobody** is the first row: fill it
   with the people who decide everything, and a kind's own row only where other people decide it.
   **Quotes waiting for prices** always has its own list.
3. Type part of a name or an e-mail address to add somebody - your staff, or a customer who decides
   for you. On Magento you pick administration users whose role opens CBX, no customers. **Remove** takes
   them off.
4. Press **Save**.

Named people get **one e-mail per new request**, in their own language, with a link to the page.
Naming somebody lets them decide that kind only, also without the right. Only somebody who has the
right for a kind can choose its people. If you name nobody, everybody with the right may decide, but
nobody is told by e-mail.

On **AI agent use** and **Quotes waiting for prices** you can also switch on **Ask the regional manager
first**.

Only user accounts can be named. To inform somebody without one, give them an account.

### The website group for approvers

Open **Settings**, section **Website groups**. **Website group for approvers** chooses one group of your
website. The dropdown shows the groups as a tree - a group further down is indented with a dash per
level - and you can type to find one.

People you name to decide requests or to price quotes are put into this group, and taken out again when
you remove them, unless they were in it before. The group does not let anybody decide - it only shows
them the menu items. Give the **Approvals** menu item the access level of this group (the access level
**Approvers** includes it already). Choose **None - nobody is put in a group** if you show the menu item
some other way.

### Regional sales managers

A regional sales manager decides for their own sales partners only, with the rights of their role:

| Kind | A regional sales manager decides |
|---|---|
| **Sales partner account requests** | Requests in their own territory |
| **Company details changes** | For the companies of their own partners |
| **AI agent use**, **Access for systems** | Where the regional manager is asked first: for the companies they look after |
| **Quotes waiting for prices** | The quotes of their own partners |
| **Company account requests**, **Orders placed by AI agents** | Never |

Somebody who may open a request in the back office but has no right for it and is not named cannot
decide it.

## The Approvals page

The page on your website where people see what waits for them and decide it. It is for your own
staff and for the approvers of your customers' companies.

### Give it a menu item

- **Dashboard › Store setup**, item **Pages of the shop are missing from the menu**, button
  **Create the missing menu items**. The **Approvals** item is created with the access level
  **Approvers**, so only approvers see it in the menu.
- Or by hand: a new menu item of the type **ConfigBox › Approvals**, access level **Approvers**.

Your back-office staff sign in on the website with their usual user name to use it. A visitor who
is not signed in is asked to sign in first.

### What people see on it

The page shows **exactly what the signed-in person may decide** - nothing more:

![The Approvals page: tabs with counts, one line per request, and an open request with the company to choose, Approve and Decline](./img/approvals-page.webp)

- **Tabs** at the top: **All**, one per kind that has something waiting (**Accounts**, **Quotes**, **Orders** and so
  on), and **Decided**. Each says how many wait.
- **One line per request**: who asked, what for, the amount where there is one, and how long ago. The oldest comes
  first. Click a line to see the details and decide; click it again to close it.
- **A request for an account** shows their own words and what they told you, and asks which company it is for:
  - the company of yours that sounds like theirs, when there is one;
  - **A new company**. **Create the company and approve** opens the whole company form, filled in from the request.
    Check it, add what is missing (prices, customer group, regional sales manager and so on) and confirm. The company
    is made and the request approved in one step;
  - another of your companies - type a few letters of the name.
- **A quote waiting for prices** shows its lines. Change a **Unit price**, give a **Discount on the quote** or set
  **Valid until**, then press **Release prices to the customer**. **Save for later** keeps what you entered without
  deciding; the customer still sees no prices. The rules are those of the back-office quote and the **Quotes** pricing
  page: your setting for own prices, a warning below the list price. Only people who may price the quote can change
  prices.
- **Return for changes** (quotes) and **Decline** ask for the reason first. A quote needs one; for other requests it is
  optional.
- **Add a message** sends a few words along with an approval. **Internal note**, on a quote, is for your store's people
  only.
- **Look at it in full** opens the item itself; every page opened from here has **Back to approvals**.
- **All quotes waiting for prices** opens the **Quotes** pricing list.
- **Decided** lists the recent decisions, with what it was, the decision, by whom and when. A quote links to its pricing
  page; another request links to its back-office screen (in a new tab) for your staff who work in the back office.

A quote's pricing page has **In the back office**, which opens a new tab.

The customer area's **Approvals** tab links here too: **All approvals that wait for you, on one
page**.

### On Magento: sign in on the website

On Magento the people who decide are users of the administration. They can use the Approvals page without opening the
administration:

1. Open the link in the e-mail about a request, or the address shown under **Permissions › Who handles what ›
   Deciding on the website**.
2. Sign in with your user name and password of the administration.
3. Confirm the second step, if your administration asks for one: the code from your authenticator app or from Authy, or
   your security key.

You then see what waits for you, decide, and price quotes. You are not signed in to the administration. After 30 minutes
without activity the page signs you out.

- A customer account does not work there.
- A security key works when your shop and your administration have the same domain. Duo works in the administration only.
- Wrong passwords count as in the administration: after too many the user is locked for a while.
- If your administration is open to certain networks only, that does not hold for this page.

Somebody with **Settings: Manage** can switch this off in the same place. The e-mails then lead to the back office.

## The back-office screens are shortcuts

**Account requests**, a company's change requests on
its record, the agent orders waiting in **Orders**, a quote's price release: these back-office screens and the page
decide the same thing in the same way, and leave the same record behind. Use whichever is at hand.

## First decision wins

Several people can be told about the same approval. **Whoever decides first decides.** A second
person who tries afterwards - on the page or in the back office - is not able to decide again,
and is told:

> This was already decided by `<name>` on `<date>`.

## Website groups

Separate from your customer groups (which set prices and payment), CBX puts accounts into
**groups of your website**, so you can show each kind of account its own menu items and pages.

Install and upgrade create them:

| Group | Under | Who is in it |
|---|---|---|
| **Sales partners** | Registered | The people of your approved sales partners |
| **Direct customers** | Registered | Every other customer account |
| **Approvers** | Registered | Everybody who decides on the website - the approvers and administrators of your customers' companies, and your own approvers through the group below |
| **Store approvers** | Approvers | Your own people who decide the store's approvals and price quotes on the website - everybody named under **Who handles what** is put in it. The group is made with the three rights to decide |

With them come the access levels **Sales partners**, **Direct customers** and **Approvers**. The
**Approvals** menu item uses **Approvers**, which also includes your store approvers and regional sales
managers.

**Which group gets whom** is set in **Settings**, section **Website groups**: **Website group for approvers**
(your own people), **Website group for sales partners**, **Website group for direct customers** and
**Website group for company approvers** (the approvers and administrators of your customers' companies).
Each dropdown shows the groups as a tree and can be searched. Choose **None - nobody is put in a group**
to leave a kind out.

Accounts are put into their group **when they are created and every time they sign in**.
Back-office accounts are not touched, and somebody whose sales partner application still waits gets
no group until you approve it.

Groups are added, not taken away - with one exception: when you approve a customer as a sales
partner, they leave *Direct customers* if the store had put them there by itself, and they are in
*Sales partners* right away. A group you gave somebody yourself stays: one you added with **Add to
website group**, one you set on the account in the website's user screen, or one they had before
this version.

**If the group Registered is missing**, the groups that belong under it are not created. Nothing
else fails, and the dashboard's setup checklist says what to do: make a group for accounts that
sign in to the website (or set the **New User Registration Group** in the user options), then
press **Create the missing groups**.

### Accounts that existed before

The upgrade puts existing accounts into their groups once, but only where that is certain:

- the people of an approved sales partner → **Sales partners**
- members of a company → **Direct customers** (and **Approvers** for its approvers and
  administrators)
- accounts with a quote, an order (also from before Commerce) or a saved address → **Direct
  customers**

Applicants get nothing; administrators, back-office and blocked accounts are left alone. Everybody
else is **uncertain** and stays as they were - the setup checklist lists them, so somebody who
knows them can put them in the right group in the website's user list.

Your developer or host can run the same thing again from the command line:
`configbox:groups:backfill`, with `--dry-run` to only see what it would do.

## The setup checklist

The dashboard's **Store setup** card has these items for approvals:

| Item | Level | What to do |
|---|---|---|
| **Nobody is told about new sales partner requests** / **company account requests** / **AI agent requests and agent orders** | Important | Nobody who can decide is named for that kind. **Open Who handles what** and pick people |
| **Only full administrators can decide requests** | Recommended | No role has the right **Approve accounts**. **Open Permissions** and give it to a role, or name people under **Who handles what** |
| **Requests wait, and nobody who is told about them can act** / **Some people who handle requests cannot do it yet** | Important / Recommended | Lists named people and what is missing, for example a blocked account. **Open Who handles what** and name somebody else, or put it right on the person's page under **Permissions > People** |
| **Nobody is told about quotes that wait for prices** | Recommended | Nobody is named for **Quotes waiting for prices**. **Open Who handles what** and pick people |
| **`n` accounts are in no group of your shop** | Recommended | The accounts the upgrade could not place (the first 20). **Open the user list** and put the customers among them in **Direct customers** or **Sales partners** |
| **User groups for your kinds of account are missing** | Recommended | Also says when a group could not be made because Registered is missing. **Create the missing groups** |
| **Pages of the shop are missing from the menu** | Recommended | Includes the **Approvals** page and the **Quotes** pricing page. **Create the missing menu items** |

See [Set up the store: the checklist](../getting-started/set-up-the-store-the-checklist.md).

## Good to know

- **Full administrators can always decide**, whatever the roles say.
- **A partner request decided on the page** can be approved for one of your existing companies or
  as a new company - the same choice as on **Account requests**. Completing the new company (partner
  code, prices, territories) is done on its record afterwards.
- **Only accounts are told.** A shared mailbox or a colleague who only needs to know needs an
  account of their own to be named - and whoever is named can decide.
- **The customers' side is unchanged:** whoever asked gets the decision by e-mail, wherever you
  decided it.

> **Platform note:** the groups and the access levels are set up on Joomla. On
> WordPress the groups are roles and there are no access levels - show the **Approvals** menu
> entry to approvers with your theme's or a plugin's visibility rules; this has not been checked on
> a running WordPress store yet. On Magento 2 your administration users decide in the back office
> or on the website ([below](#on-magento-sign-in-on-the-website)), and the website group settings are not shown.

## Related

- [Work with sales partners](work-with-sales-partners.md) — the requests to become a sales partner.
- [Companies that buy for themselves](companies-that-buy-for-themselves.md) — company account
  requests, and the orders a company's own approvers decide.
- [Approve orders placed by AI agents](../orders/approve-orders-placed-by-ai-agents.md)
- [Decide who may use an AI agent](../ai-assistant/decide-who-may-use-an-ai-agent.md)
- [Set up the store: the checklist](../getting-started/set-up-the-store-the-checklist.md)
