---
sidebar_position: 13
sidebar_label: Decide approvals
description: Everything that waits for the store's yes or no - the lists of people who decide it, the Approvals page on your website, the website group for approvers, and the setup checklist items that go with it.
---

# Decide approvals

> **Audience:** store admins · **Scope:** the Settings section **Approvals** (who decides), the permission **Decide approvals**, the storefront page **Approvals**, the website groups and the setup checklist items that go with them · **Last reviewed:** 2026-12-14

:::note CBX 4.0 looks a bit different
This guide shows CBX 4.1. CBX 4.0 does the same, but on your website's **Approvals** page each item is
open from the start, and the recent decisions are at the bottom under **Decided lately** instead of on a tab.
A new company is created from the request at once, and you complete it in its record afterwards. The company
form that opens while you approve comes with 4.1.

:::

**What this does** — Several things in your store wait for somebody's yes or no: a company that
wants to become a sales partner, a customer who asks for a company account, a partner that wants
its company details changed, a customer who asks to use an AI agent, an order an AI agent placed,
a quote whose prices you release. All of them are decided the same way, by the people you list
for them. Those people are told by e-mail, see everything that waits for them on one page of your
website, and whoever decides first decides.

> **Where this lives:** who decides is in **Settings**, section **Approvals** (shown while Commerce
> is switched on); the page is a menu item of your website. The back-office screens you know stay
> where they are.

## What waits for a decision

| Kind | What waits | Where else you find it in the back office |
|---|---|---|
| **Sales partner account requests** | A company's request to become a sales partner | **Commerce › Account requests** |
| **Company account requests** | A customer's request for a company account | **Commerce › Account requests** |
| **Company details changes** | A partner's or a company account's request to change its company details | The company's record in **Commerce › Companies** |
| **AI agent use** | A customer's request to use an AI agent | **Commerce › Account requests** |
| **Orders placed by AI agents** | An order an AI agent placed, held until you approve it | **Commerce › Agent orders to approve** |
| **Quotes waiting for prices** | A quote with manual pricing, waiting for your prices | The quote in **Commerce › Quotes**; on the website also the **Quotes** pricing page |

**Orders above a limit** - a company member's order above what the company lets them spend - is
not the store's to decide. It goes to that company's own approvers. They decide it in their
customer area or on the same **Approvals** page, and nobody at your store is told.

## Who decides

1. Open **Settings** and the section **Approvals**.
2. **Who decides** has one list per kind of request, and a first list **Every kind**. Only the
   kinds your store works with are shown.
3. To add somebody, type part of their name or e-mail address into **Add** under the list and pick
   them. Any user account of your website can be added - your staff, or a customer who decides for
   you. To take somebody off, press **Remove** next to them.
4. Press **Save**. Nothing changes until you save.

Fill in **Every kind** with the people who decide everything. Fill in a kind's own list only where
other people decide it; **a kind that lists nobody uses Every kind**.

**Being on a list is what lets somebody decide.** They can approve and decline in the back office
and on the website's **Approvals** page, and they get **one e-mail per new request**, in their own
language, with a link to the page.

Only user accounts can be listed. People without an account cannot decide; to inform them, give
them an account (or forward the e-mails from somebody's mailbox).

### The website group for approvers

Under the lists, **Website group for approvers** chooses one group of your website. The dropdown
shows the groups as a tree - a group further down is indented with a dash per level - and you can
type to find one.

> People who approve are added to this group. It only decides who sees the Approvals menu item.

Everybody you add to a list is put into this group; everybody you remove is taken out again, unless
they were in it before you added them. The group does not let anybody decide - the lists do. Give
the **Approvals** menu item the access level of this group (the access level **Approvers** includes
it already). Choose **None - nobody is put in a group** if you show the menu item some other way.

The quote pricers have their own group, **Website group for quote pricing** in **Settings ›
Quotes**, next to **People who price quotes** - a list that works the same way.

### The permission "Decide approvals"

Besides the lists, the permission **Decide approvals** (on Joomla under **System › Global
Configuration › ConfigBox › Permissions**) lets a whole group decide - your store staff, your
regional sales managers, Super Users always. They see the requests on the page and in the back
office, but are told by e-mail only if they are on a list.

**Quotes waiting for prices are the exception.** They are decided by the permission **Price
quotes**, not **Decide approvals**, and who is told is set in **Settings › Quotes** - see
[Price quotes by hand](../orders/quotations-and-saved-carts.md#price-quotes-by-hand-manual-pricing).
Somebody in **Store approvers** without **Price quotes** does not see them on the page.

**Regional sales managers** may decide less than your other staff:

| Kind | A regional sales manager decides |
|---|---|
| **Sales partner account requests** | Requests in their own territory, and only while your store lets managers decide requests |
| **Company details changes** | For the companies of their own partners |
| **AI agent use** | Where the AI agent settings let the customer's regional sales manager decide. Such a request goes to that manager, not to the people under **Who decides** |
| **Quotes waiting for prices** | The quotes of their own partners, while your store lets managers release the prices of quotes |
| **Company account requests**, **Orders placed by AI agents** | Never |

Somebody who is on no list and has no permission still sees a request on the back-office screens,
but cannot decide it.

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

The items have no back-office button any more: what used to need the back office for a quote is
done on the page. A quote's pricing page still has **In the back office**, which opens a new tab.

The customer area's **Approvals** tab links here too: **All approvals that wait for you, on one
page**.

## The back-office screens are shortcuts

The screens you used so far work as before: **Account requests**, a company's change requests on
its record, the agent orders waiting in **Orders**, a quote's price release. They and the page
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
| **Store approvers** | Approvers | Your own people who decide the store's approvals - everybody on the lists of **Who decides** is put in it. This group holds **Decide approvals** |
| **Quote pricing** | Registered | Your people who price quotes on the website - everybody on **People who price quotes** is put in it. This group holds **Price quotes** |

With them come the access levels **Sales partners**, **Direct customers**, **Approvers** and
**Quote pricing**. The **Approvers** level is the one the **Approvals** menu item uses, **Quote
pricing** the one of the **Quotes** pricing page; both also include your store staff and regional
sales managers.

**Which group gets whom** is set in **Settings › Approvals**: **Website group for approvers**
(your own people on the lists), **Website group for sales partners**, **Website group for direct
customers** and **Website group for company approvers** (the approvers and administrators of your
customers' companies). Each dropdown shows the groups as a tree and can be searched. Choose **None -
nobody is put in a group** to leave a kind out.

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

## What happened to the e-mail addresses

Until December 2026 the people told about approvals could also be groups and plain e-mail
addresses (**Others, by e-mail only**). Since then it is all about user accounts. The update
changed what you had:

- an e-mail address that belongs to an account of your website became that account - who can
  decide now;
- a group became its members who could decide approvals;
- an address that belongs to no account was removed.

The first time you open **Settings › Approvals** after the update, a note lists who was put on the
lists with their account and which addresses were removed. It is shown once. To keep somebody
whose address was removed, make them an account and add it.

## The setup checklist

The dashboard's **Store setup** card has these items for approvals:

| Item | Level | What to do |
|---|---|---|
| **Nobody is told about new sales partner requests** / **company account requests** / **AI agent requests and agent orders** | Important | Nobody who can decide is named for that kind, nor under **Every kind**. **Open the setting** and pick people |
| **Only Super Users can decide approvals** | Recommended | No group holds **Decide approvals**. **Open the permissions** and give it to **Store approvers** or your staff's group |
| **Some people named to decide approvals cannot sign in** | Recommended | Lists the accounts on **Who decides** or **People who price quotes** that are blocked or no longer on your website. **Open the setting** and remove them, or unblock their accounts |
| **Nobody is told about quotes that wait for prices** | Recommended | **People who price quotes** in **Settings › Quotes** names nobody. **Open the setting** and pick people |
| **`n` accounts are in no group of your shop** | Recommended | The accounts the upgrade could not place (the first 20). **Open the user list** and put the customers among them in **Direct customers** or **Sales partners** |
| **User groups for your kinds of account are missing** | Recommended | Also says when a group could not be made because Registered is missing. **Create the missing groups** |
| **Pages of the shop are missing from the menu** | Recommended | Includes the **Approvals** page and the **Quotes** pricing page. **Create the missing menu items** |

See [Set up the store: the checklist](../getting-started/set-up-the-store-the-checklist.md).

## Good to know

- **Super Users can always decide**, whatever the groups say.
- **A partner request decided on the page** can be approved for one of your existing companies or
  as a new company - the same choice as on **Account requests**. Completing the new company (partner
  code, prices, territories) is done on its record afterwards.
- **Only accounts are told.** A shared mailbox or a colleague who only needs to know needs an
  account of their own to be on a list - and whoever is on a list can decide.
- **The customers' side is unchanged:** whoever asked gets the decision by e-mail, wherever you
  decided it.

> **Platform note:** the permission, the groups and the access levels are set up on Joomla. On
> WordPress the groups are roles and there are no access levels - show the **Approvals** menu
> entry to approvers with your theme's or a plugin's visibility rules; this has not been checked on
> a running WordPress store yet. On Magento 2 approvals are not wired yet, and the website group
> settings are not shown.

## Related

- [Work with sales partners](work-with-sales-partners.md) — the requests to become a sales partner.
- [Companies that buy for themselves](companies-that-buy-for-themselves.md) — company account
  requests, and the orders a company's own approvers decide.
- [Approve orders placed by AI agents](../orders/approve-orders-placed-by-ai-agents.md)
- [Decide who may use an AI agent](../ai-assistant/decide-who-may-use-an-ai-agent.md)
- [Set up the store: the checklist](../getting-started/set-up-the-store-the-checklist.md)
