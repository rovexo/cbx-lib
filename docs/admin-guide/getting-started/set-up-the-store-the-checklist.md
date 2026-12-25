---
sidebar_label: "Set up the store: the checklist"
sidebar_position: 7
description: The Store setup card on the dashboard - who sells here, who is told about requests, user groups and menu items - and how to fix, or ignore, what it lists.
---

# Set up the store: the checklist

> **Audience:** store owners and admins · **Scope:** the dashboard's Store setup card and the two
> switches "Turn on sales partners" and "Turn on direct customers" · **Last reviewed:** 2026-12-13

**TL;DR** — The dashboard's **Store setup** card lists what your store should have set up and has
not. **Important** items mean something gets lost (a request nobody hears of); **Recommended**
items make the store easier to run. Each item says what is wrong and why it matters, and either
fixes it with one click or opens the setting. An item you do not want can be **ignored**. The
card only checks what applies to your store - so first say who you sell to.

**The card is the setup assistant's list of steps.** It reads the assistant's states and groups them the
same way as its end screen: **Needed for selling**, **Can wait**, and **Show what is done**. Each item is
shown under the step it belongs to; **Finish in the assistant** opens that step, and **Continue setup**
(or **Open the setup assistant**) at the top of the card the next open one - see
[Set up the store](run-the-setup-wizard.md). Items whose step you set up later carry **Skipped in the
setup assistant**. The card is amber while the store cannot sell yet. The quickest way to clear the items about **who decides requests** and **who
prices quotes**: in the assistant you can choose yourself or any account of the back office, and it
puts that account into **Store approvers** or **Quote pricing** for you - here, the settings offer
only people who may do it already. **Decide later** there leaves the item on this card.

## 1. Say who you sell to

**Settings → Sales partners → Turn on sales partners** and **Settings → Direct customers → Turn
on direct customers** (both need Commerce switched on).

| | On | Off |
|---|---|---|
| **Sales partners** - companies that sell your products to customers of their own | the partner application, partner area, sales territories and regional sales managers | none of that shows; partners and their documents are kept |
| **Direct customers** - people and companies who buy from you themselves | customers can set up or ask for a company account; the sign-in page offers *Open a customer account* | nobody is offered a company account, the request page says the store does not set them up, the sign-in page no longer offers a customer account, and the direct-customer settings hide |

Switching **direct customers off** locks nobody out: customers who have an account keep it, with
their quotes and orders; members of a company keep their company; a request that is still
waiting can be decided under **Account requests**. Switch it off when you sell through your
sales partners only.

What you choose there is kept while it is switched off - how company accounts are given out,
for example - and is back when you switch it on again.

## 2. Work through the card

**Dashboard → Store setup.** Click an item to open it.

| Item | Level | What to do |
|---|---|---|
| The store has no sales e-mail address | Important | **Open Store Information** and fill in **Email Sales**. Your copies of the order and quote e-mails go there, and the store's e-mails are sent from it. |
| Nobody is told about new sales partner requests | Important | Nobody who can decide sales partner requests is named under **Settings › Approvals › Who decides** - neither in its row nor under **Every kind**. **Open the setting** and pick people. |
| Nobody is told about new company account requests | Important | Only while company accounts are given **on request**. The same, for the row **Company accounts**. |
| Nobody is told about AI agent requests and agent orders | Important | Only while customers must ask to use an agent, or agent orders wait for you. The same, for the rows **AI agent use** and **Orders placed by AI agents**. |
| Only Super Users can decide approvals | Recommended | No group holds the permission **Decide approvals**. **Open the permissions** and give it to the group **Store approvers** or to your staff's group. |
| Some people named to decide approvals cannot sign in | Recommended | Lists the accounts under **Who decides** (or **People who price quotes**) that are blocked or no longer on your website. **Open the setting** and remove them, or unblock their accounts. |
| Nobody is told about quotes that wait for prices | Recommended | Only while quotes can wait for prices (manual pricing). **People who price quotes** in **Settings › Quotes** names nobody. **Open the setting** and pick the people who price quotes. |
| `n` accounts are in no group of your shop | Recommended | Accounts that existed before and could not be placed in a group with certainty (the first 20 are listed). **Open the user list** and put the customers among them into **Direct customers** or **Sales partners**. |
| User groups for your kinds of account are missing | Recommended | **Create the missing groups** (Super Users only). See below. |
| Pages of the shop are missing from the menu | Recommended | **Create the missing menu items**. See below. |
| The AI assistant is switched on but has no API key | Important | **Open the setting** (Settings › AI assistants › AI providers) and enter the key of the provider the line names - the provider of the assistant's model - or choose a model of a provider whose key you have entered. Without it the assistant's panel stays hidden. See [Choose your AI provider](../ai-assistant/choose-your-ai-provider.md). |
| Customers cannot pay: no payment method is published | Important | Only when you ticked **Online shop** in the setup assistant and CBX runs your checkout. **Open the payment methods** and publish at least one. |

An item disappears as soon as what it asks for is done.

For the recipient items, only people who can decide count - an address under **Others, by e-mail
only** does not. How approvals work as a whole is in
[Decide approvals](../commerce/decide-approvals.md).

### User groups

CBX suggests one website user group per kind of account:

| Group | Who | May |
|---|---|---|
| **Direct customers** | people who buy for themselves | sign in to the website (under Registered) |
| **Sales partners** | the people of your approved sales partners | sign in to the website (under Registered) |
| **Regional sales managers** | back-office users who look after their own sales partners | log in to the administrator and open CBX - only their own partners, never the settings; sign in to the website to use the **Approvals** page |
| **Store staff** | your staff | log in to the administrator and open CBX, not its settings; sign in to the website to use the **Approvals** page |
| **Approvers** | everybody who decides on the website - the approvers and administrators of your customers' companies | sign in to the website (under Registered) |
| **Store approvers** | your own people who decide the store's approvals | sign in to the website (under Approvers); holds the permission **Decide approvals** |
| **Quote pricing** | your own people who price quotes on the website (while Commerce is on) | sign in to the website (under Registered); holds the permission **Price quotes** - which **Store staff** and **Regional sales managers** get as well |

With them you can show each kind its own pages, menus and modules, and see in the website's user
list who is who. The button creates only the groups that are missing - a group that already
does the job counts (on Joomla, any group marked *Regional sales manager only*; and the groups
named *CBX Regional Managers* and *CBX Back Office* by earlier setups). Pressing it again changes
nothing. It also puts the logins linked to your regional sales managers into their group.

Install and upgrade create these groups for you, together with the access levels **Sales
partners**, **Direct customers**, **Approvers** and **Quote pricing**. Nobody is put into **Quote
pricing** automatically - add the people who price yourself. **If the group Registered is missing**, the
groups that belong under it are not created; the item then says so. Make a group for accounts that
sign in to the website (or set **New User Registration Group** in the user options), then press
**Create the missing groups**.

From then on, **accounts land in their group when they are created and when they sign in**:
somebody of an approved sales partner gets *Sales partners*, any other customer *Direct customers*,
and a company's approvers and administrators *Approvers* as well. Which group is used for each is
set in **Settings › Approvals**. Groups are added, not taken away - except that a customer you
approve as a sales partner leaves the *Direct customers* group the store had given them (never one
you gave them yourself). Somebody whose sales partner application is still waiting gets none.

No group is suggested for a sales partner's **administrators**: who administers a partner is a
role inside that company, and it can differ per company.

### Menu items

Visitors find the cart, the sign-in page, the partner area, the customer area and the Approvals
page through the menu. CBX checks that the site's menus have an item for each - in every language of the site,
because each language has a menu of its own:

- **Partner area** (while sales partners are on), **Customer area** (while direct customers are on)
- **Approvals** (while Commerce is on) - created with the access level **Approvers**, so only
  approvers see it
- **Quotes** (while Commerce is on) - the pricing page for the people who price quotes, created
  with the access level **Quote pricing**; see
  [Price quotes by hand](../orders/quotations-and-saved-carts.md#price-quotes-by-hand-manual-pricing)
- **Cart**, **Sign in** (CBX's sign-in page or the website's own, as **Settings → Customer sign-in**
  says; shown to visitors who are not signed in), **Log out** (shown to people who are signed in)

An item only counts when it is in a menu the site actually shows. **Create the missing menu
items** adds them to the menu that holds the language's Home item. Where the page already has an
item in a hidden menu (one that only gives it its address), that item is moved instead, so the
address stays the same. Pressing the button again changes nothing.

**Sign in** is the exception: its page has to open for everybody (a customer who is already signed
in and follows a link to it is told so, not refused), but the menu should offer it to visitors only.
So the sign-in page keeps its own item, open to everybody, in the hidden menu, and the main menu
gets a *Menu Item Alias* of it with the access level **Guest**. A site whose menu shows a sign-in item
open to everybody gets the item listed as missing - pressing the button moves it into the hidden
menu and puts the alias in its place.

> **Platform note:** the groups and the menu items are set up on Joomla and WordPress. On WordPress the groups are
> user roles, and the menu items go into the site's navigation. On Magento 2 the card leaves them out.

## 3. Ignore what you do not want

Open an item and click **Ignore**. It leaves the list; the card shows **Show ignored (n)**, which
brings ignored items back into view, marked *Ignored*, with **Show it again**. Ignoring is for the
whole store, not per person. Only somebody who may change the settings can ignore an item or use
the buttons.

## What the card does not check

- **Company order approvals** go to the company's own approvers, not to the store.
- **Quotes waiting for you to release their prices** have no fall-back to **Every kind**: nobody is
  told unless you fill in their own row under **Who decides**. They wait in the
  quote list and on the **Approvals** page either way.

## Related

- [Read the dashboard](check-the-dashboard.md)
- [Decide approvals](../commerce/decide-approvals.md)
- [Work with sales partners](../commerce/work-with-sales-partners.md)
- [Companies that buy for themselves](../commerce/companies-that-buy-for-themselves.md)
- [Give a regional sales manager their own view](../commerce/give-a-regional-sales-manager-their-own-view.md)
