---
sidebar_position: 4
sidebar_label: Set up the store
description: The first steps (licence, languages, taxes, store information, currencies), then the setup assistant - say what your store will use and go through what each feature needs.
---

# Set up the store

> **Audience:** store admins setting up a new store, or taking up a new feature · **Scope:** the
> first steps and the setup assistant · **Last reviewed:** 2026-12-14

**TL;DR** — Setting up has two parts. The **first steps** run once, the first time you open CBX:
licence key, languages, tax basis, store information and currencies. Then the **setup assistant**
asks **what your store will use** - an online shop, quotes for business customers, sales partners,
company accounts, the AI assistant, your customers' AI agents, purchasing systems - and takes you
only through the steps those need. Each step shows, live, whether it is **Done** or **Needs you**.
When you reach the end, everything Important and Recommended for the features you chose is set up -
except what you skipped, which waits on the dashboard. You can open the assistant again any time:
**Dashboard → Store setup → Run the setup assistant again**.

## Before you start

- Have your **licence key** to hand — it is in your account on the CBX website.
- Know which **country** your business operates from and whether you sell mainly **B2B** or
  **B2C**.
- For the AI assistant, have the **API key** of your account with an AI provider. Which one:
  [Choose your AI provider](../ai-assistant/choose-your-ai-provider.md).
- For the scheduled jobs, know who administers your web server (or your hosting provider's support).

## Part 1: The first steps

The six steps below are what a **Joomla**-hosted store sees. Two hosts see fewer — see the platform
note after the last step.

1. **Welcome to CBX** — enter your **licence key** and click **Next**.

   ![The first wizard step, asking for the licence key](./img/wizard-license.jpeg)

2. **Language settings** — pick the languages your store will run in. Every language you select
   adds an input box to **every** translatable field from then on — product titles, questions,
   answers, descriptions. Pick the languages you will actually publish.

3. **Taxes** — set your **Default VAT rate**, the **Country** your company operates from, and
   whether the store is **B2B or B2C**.

   ![The taxes step, with the B2B/B2C explanation](./img/wizard-taxes.jpeg)

   - **B2B or B2C** decides how prices are *displayed*: in **B2B** net with tax listed separately,
     in **B2C** gross with the included tax stated. Each customer group can override it later — see
     [Set up customer groups](../commerce/set-up-customer-groups.md).
   - Products with different rates are handled by **tax classes** later, not here.

4. **Store Information** — your **Store Name**, **Store Website** and the **Email for
   notifications**. This ends up on invoices and in e-mails, so use the legal name and a monitored
   address. See [Keep your store information current](../settings/keep-store-information-current.md).

5. **Currencies** — define your **base currency** (name, symbol and code), then add further
   currencies with their **Rate**. **Every price you type anywhere in CBX is in the base
   currency** - changing it after you have priced a catalog means re-checking every price.

6. **All done!** — click **Continue with the setup assistant** (or **To the CBX Dashboard** to do it
   later; the dashboard offers it).

> **Platform note:** on **WordPress** the **Language settings** step is skipped. On **Magento 2**
> the first steps stop after **Language settings**: taxes, store information and currencies are
> Magento's own settings — see [CBX on Magento 2](../magento2/README.md).

The first steps run once. Afterwards their answers live in the normal screens:

| Set in the first steps | Lives afterwards in |
|---|---|
| Licence key | **Dashboard** |
| Languages | **Settings** |
| Default VAT rate, country, B2B/B2C | **Settings**, and per group in **Customer Groups** |
| Store name, website, notification e-mail | **Store Information** |
| Currencies | **Settings**, in the **Currencies, Taxes and Salutations** section |

## Part 2: The setup assistant

**Dashboard → Store setup → Open the setup assistant** (after the first steps it opens by itself).

Every step explains in a few lines what it is for and what happens if you skip it. **Read more** on a
step opens [The setup assistant, step by step](setup-assistant-step-by-step.md) at that step in the
help drawer - your options, what suits a small shop or a B2B manufacturer, examples and what happens
next.

On the left is the list of your steps, each with where it stands; click one to go to it. On the
right is the current step, with **Back**, **Skip this step** and **Save and continue** (or
**Continue**) at the bottom. Everything works with the keyboard: Tab to a field or button, Enter or
Space to use it.

| State | Means |
|---|---|
| **Done** | nothing the dashboard checks for is missing here, or you saved the step |
| **Needs you** | something is missing - the yellow box on the step says what |
| **Skipped** | you skipped it; what is missing stays on the dashboard |
| **Not looked at yet** | a step nothing checks, which you have not saved yet |

### What will you use?

![The first step of the assistant: tick what your store will offer](./img/setup-assistant-features.jpeg)

Tick what your store will offer. The assistant switches on what is off - **Turn on sales partners**,
**Turn on direct customers**, **AI agents**, the **configurator advisor** - and, where quotes, sales
partners, company accounts or AI agents need it, switches **Commerce** on for evaluation (never to
Live; your current checkout keeps working). **Nothing you leave unticked is switched off** - that
is done in the Settings. Your choice is remembered; when you open the assistant again it is ticked.

Above the features, a note reminds you that installing CBX set up **currencies, tax classes and tax
rates** to start with. They are not steps of the assistant (setting up stays short), but have a
look whether they fit your store - the note links to **Currencies and tax classes** and to **Tax
rates by country and region** in the Settings.

### The steps, and which features bring them

| Step | Shown for | What you do there |
|---|---|---|
| **Your store's e-mail address** | every store | the **Email Sales** of the store information: the store's e-mails come from it, your copies of new orders and quote requests go to it |
| **Website groups for your kinds of account** | quotes, sales partners, company accounts, AI agents | **Create the missing groups** (Super Users only) - a user group and access level each for direct customers, sales partners, approvers and the people who price quotes. Accounts from before the shop that could not be put into a group are listed here too, with **Open the user list** - put the customers among them into their group yourself |
| **Who decides account requests** | the same | who is told about and decides sales partner and company account requests, AI agent use and held agent orders (not quotes and orders - those have steps of their own): **You**, **Somebody else**, or **Decide later** - see [Choosing people for a role](#choosing-people-for-a-role) |
| **Quotes and their prices** | quotes, sales partners | whether quotes show prices at once or wait for you, how long a quote is valid, and **who prices** the quotes that wait (**You**, **Somebody else** or **Decide later**) |
| **Sales partners** | sales partners | commission, whether partners must name their customers, sales territories, the automatic welcome e-mail |
| **Company accounts** | company accounts | whether a company account is given at once or on request |
| **Customers' AI agents** | AI agents | who may connect an agent, and whether agent orders wait for your approval |
| **AI assistant** | AI assistant | where the assistant shows (configurator, product lists), its model, and the API key of that model's provider |
| **Payment and shipping** | online shop | your payment and shipping methods; **Add or change ...** opens their lists in a window - at least one payment method must be published |
| **Purchasing systems** | purchasing systems | the addresses a customer's purchasing system needs, with **Copy**, and whether purchase orders are taken; **PunchOut and purchase orders** for each connection's settings |
| **Menu items for the shop's pages** | online shop, quotes, sales partners, company accounts | **Create the missing menu items** - cart, sign-in, the partner and customer areas, Approvals, in every language - and a link to see them on your website |
| **Scheduled jobs** | every store | the lines for the server's scheduler (cron) for the jobs your store needs, with **Copy** buttons |
| **All set?** | every store | where each step stands; **Go to the dashboard** |

The fields are the same fields as in **Settings** (and **Store Information**), with the same
checks - what you save in the assistant is what the Settings show, and the other way round.

![A step with fields: what is still missing above, the settings below](./img/setup-assistant-fields-quotes.jpeg)

**Saved, but still missing.** When you save a step and what it is about is still not in order
(you saved the quote settings but chose nobody to price), the step stays and says **Saved. This
is still missing:** - fix it, or **Skip this step**.

### Choosing people for a role

**Who decides account requests** and **Who prices quotes that wait for prices** (on **Quotes and
their prices**) ask for a person, not for a setting:

![Who decides account requests: You, Somebody else, Decide later](./img/setup-assistant-role-approvals.jpeg)

- **You** - the account you are signed in with.
- **Somebody else** - any account of your website. Type part of a name or an e-mail address into
  the list to find them; before you type it offers the back office (Super Users, administrators,
  managers, your store staff) and the people named already. Whoever you choose is named in the
  setting - which lets them decide (or price) - and put into the website group of the role,
  **Store approvers** or **Quote pricing**, which shows them the menu item.
- **Keep as it is** - shown when the setting already names several people; nothing changes.
- **Decide later** - nobody is chosen now. The step counts as **Skipped**, and the dashboard keeps
  the item until somebody is chosen.

Under **Who decides account requests**, **Somebody else for one kind of request** opens a list per
kind your store has (sales partner account requests, company account requests ...): **The same as
for every kind**, or a person of its own - searchable the same way. Several people for one kind are
set in **Settings › Approvals** (**All approval settings**).

Putting somebody into the group needs the group itself (the step **Website groups for your kinds of
account** makes it); without it they are named and may decide all the same, only the menu item is
not shown to them yet. A Super User chosen by somebody who is none is named, but left out of the
group - they may do everything anyway.

**Action steps** run what the dashboard's buttons run. The step turns **Done** once the groups or
menu items are there.

**Accounts in no group.** When the groups were set up, accounts that had no quote, order, saved
address or company in the shop were left as they are - readers of your website, customers from
before the shop. **Website groups for your kinds of account** lists them with what helps you decide:
when they registered and last signed in, the company and country their customer record names, and
the groups they are in now. Tick the customers among them (or **Tick all**), choose the **Website
group** (Direct customers, Sales partners ...) and, if you like, a **Customer group (prices)**, then
press **Put ... into the group**. The rows go as soon as the accounts are in the group - the page
stays where it is, and whoever was left alone is named with the reason. **Manage customer groups**
opens your customer groups in a window: add, change or remove one there, and the list to choose
from has it once you close the window. **Open the user list** opens the website's own user list in
a new tab.

**Sales partners that may order, but get their prices on request.** The step **Sales partners**
lists them; click a name to open the partner's record in a window over the step. **Let them order
from the cart** shows which partners would change - their own **Pricing** becomes **Automatic
pricing**, so their quotes are calculated right away and they can order from the cart, as their
records say - and which cannot be changed here: a partner whose customer group may not see prices
keeps its prices on request until the customer group is changed. Confirm, and the list shows what
is left.

Links to other screens (the user list, the sales partners, the payment methods ...) open in a new
tab, so the assistant stays where you are.

![An action step: the menu items that are missing, and the button that creates them](./img/setup-assistant-action-menu.jpeg)

**Scheduled jobs** shows one line per job your store needs, already filled in with this site's
folder - copy them and send them to whoever administers the server, or add them yourself in the
hosting control panel. **Check again** looks whether the jobs have run since; a job only counts as
running once the server has run it on schedule. What each job does, and what happens without it:
[Schedule the recurring scripts](schedule-the-recurring-scripts.md).

![The scheduled jobs step: a line per job with a Copy button](./img/setup-assistant-jobs.jpeg)

### At the end

![The last step: where each step stands](./img/setup-assistant-summary.jpeg)

**All set?** lists every step with its state, and points to what comes next: your first product.
**Go to the dashboard** finishes. What is still
missing - from a skipped step, or something you could not do yet - stays in the dashboard's **Store
setup** card, marked **Skipped in the setup assistant** where you skipped it, with **Set it up in
the assistant** to go straight back to the step.

![The Store setup card after the assistant, with the skipped item marked](./img/setup-assistant-dashboard.jpeg)

## Taking up a new feature later

Open **Dashboard → Store setup → Run the setup assistant again**, tick the new feature on **What
will you use?**, and **Save and continue**. The steps you did before show as **Done**; the new
ones come in their place.

## Good to know

- **Only people who may change the settings** can use the assistant (it changes the store's
  settings). Creating user groups needs a Super User.
- **Skipping is not ignoring.** A skipped step's items stay on the dashboard; an item you
  **Ignore** on the dashboard leaves it. See [Set up the store: the checklist](set-up-the-store-the-checklist.md).
- **The assistant does not re-run the first steps**: they overwrite tax rates and customer groups
  in bulk. Change those in **Settings** and **Store Information** - the note on **What will you
  use?** links there.
- **Choosing a person never takes anybody out of a group.** To take a role away, remove the person
  from the website group (**Users › Groups**) and from the setting in **Settings**.

## Troubleshooting

- **A step is missing from the list.** Steps appear only for the features you ticked, and the
  groups and menu items steps only on Joomla.
- **"Needs you" on the jobs step after you added the lines.** The server has not run the job yet -
  wait until its time has come (the hourly ones run at a few minutes past the hour), then **Check
  again**.
- **The licence key is rejected.** Keys are bound to a domain. Your licence covers one
  live address and three test addresses; add a test address to the licence in your account on the CBX website.
  Local development addresses need no registration. See
  [Test and development sites](../settings/your-licence-and-add-ons.md#test-and-development-sites).
