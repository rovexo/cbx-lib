---
sidebar_position: 4
sidebar_label: Set up the store
description: The setup assistant - one procedure in six phases, from your licence and business to going live. What is required, what can wait, and how the dashboard keeps the rest.
---

# Set up the store

> **Available from CBX 4.1.0:** the setup assistant in six phases as this page describes it. CBX 4.0.x has the
> earlier one in two parts: the first steps (licence key, languages, tax basis, store information, currencies), then
> *What will you use?* and the steps those features need.

> **Audience:** store admins setting up a new store, or taking up a new feature · **Scope:** the
> setup assistant, from the welcome to the end · **Last reviewed:** 2026-12-23

**TL;DR** — The **setup assistant** is one procedure in six phases: **Your store**, **Legal and tax**,
**Selling**, **Customers and partners**, **AI** and **Go live**. It opens by itself the first time you
open CBX. The steps of *Your store* are **required**, *Payment and shipping* when you sell online, and
the store is ready to sell only once the legal texts its checkout shows are written (no **[fill in]**
left); everything else can be **set up later** - your shop works without it, and the dashboard's
**Store setup** card keeps it. Each step says what it is for in one line; **More about this** says
more. Everything happens on the step's page: saving does not reload it, and other screens you need
open in a panel beside the step. You can open the assistant again any time from the menu
(**Setup assistant**, right under **Dashboard**) or the dashboard card.

## Before you start

- Have your **licence key** to hand — it is in your account on the CBX website. A demo licence is
  already in when you start from one.
- Know which **country** your business operates from and whether you show prices **with VAT**
  (consumers) or **without** (businesses).
- If you want the AI helper: the **AI agents, procurement and API** add-on in your licence, and
  the **key** of your account with an AI provider. Which one:
  [Choose your AI provider](../ai-assistant/choose-your-ai-provider.md).
- For the scheduled jobs, know who administers your web server (or your hosting provider's support).

## The welcome

The first time, a welcome says what the next minutes do, how long they take (computed from the steps
your store will see) and what is required. **Let's start** goes to the first step; **Look around first**
goes to the dashboard, where the Store setup card says how many steps are left before you can sell.

After an **update** that brought steps your store has not seen, the welcome says what the shop already
has (**Done · from your shop** - nothing is asked again) and what is **new or still open**. **Show me the
new things** goes there; **Remind me later** asks again in a few days.

Coming back after that, the assistant opens on its **overview**: where each phase stands, and
**Continue with the next open step**.

## The phases and their steps

| Phase | Steps | Notes |
|---|---|---|
| **Your store** | Your AI helper · Your licence · Your business · Languages, currencies and prices · What will you use? | all required except the AI helper; *What will you use?* decides which of the following steps your store sees |
| **Legal and tax** | Your country and the law · Legal texts and withdrawal · Taxes in the EU · Invoices and e-invoices · Data protection | follow from your country and whom you sell to |
| **Selling** | Payment and shipping · Quotes and their prices · Purchasing systems · Bill of materials | each for the feature that brings it; *Payment and shipping* is required when you sell online |
| **Customers and partners** | Customer accounts · Sales partners · Who handles what | website groups and company accounts; who decides requests and prices quotes |
| **AI** | AI assistant · Customers' AI agents | on your website, and your customers' own agents |
| **Go live** | Menu items · Scheduled jobs · All set? | the end shows whether your store is ready to sell |

What each step asks, with options and examples: [The setup assistant, step by step](setup-assistant-step-by-step.md).

> **Platform note:** on **WordPress**, *Languages, currencies and prices* leaves out the languages (WordPress
> keeps them). On **Magento 2**, *Your business* is not shown and the currencies, taxes and prices are
> Magento's own settings; the legal, invoice, shop and menu steps are not part of the procedure there.

## On a step

At the top, the store's name, how many steps are done and how many required ones are left, **Ask the
assistant** (with an AI helper connected) and **Close – continue later**. Under it the phases, each with a
bar per step; click a phase to go to it. On the left the steps, grouped by phase (the other phases folded,
with a chevron); on the right the current step.

A step shows where it is (*Legal and tax · step 2 of 5*), its title with its state, **one line** on what it
is for, and **More about this** - what it is for in more words, what setting it up later means, the words
it uses, and a link to its section of the guide, which opens beside the step.

| State | Means |
|---|---|
| **Done** | nothing is missing here, or you saved the step |
| **Done · from your shop** | your shop already had it - from the first-run wizard of an older version, or set in the Settings |
| **1 thing missing** / **2 things missing** | something is missing - the box on the step says what, with a link to fill it in |
| **Set up later** | you chose to set it up later; the dashboard keeps it |
| **Required** | your store cannot sell without it |
| **New** | a step your version of CBX did not have yet |
| **Open** | a step you have not looked at yet |

At the bottom: **Back**, **Set up later** (only where the shop works without the step) and **Save and
continue**. While a step is saved its button says **Saving…**; then **Saved** appears beside it, a short
message confirms it, and the next step comes in. A field that is wrong is marked where it is, and a box at
the top lists what to fix, each line a link to its field. Leaving a step with changes you have not saved
(Back, another step, Close) asks first: **Stay**, **Leave without saving** or **Save and leave**.

Links to other screens (Store information, the user list, the payment methods ...) open in a **panel
beside the step**; their own Save and close closes the panel, and the step shows where it stands now.
Everything works with the keyboard: Tab to a field or button, Enter or Space to use it.

The fields are the same fields as in **Settings** (and **Store Information**), with the same checks -
what you save in the assistant is what the Settings show, and the other way round.

**Saved, but still missing.** When you save a step and what it is about is still not in order (you saved
the quote settings but chose nobody to price), the step says **Saved. Something is still missing.** and
the box lists it - fix it, or go on; the dashboard keeps it.

### Choosing people for a role

**Who handles what** asks for people, not for settings: who decides account requests, who prices
quotes that wait for prices, and who gets what visitors ask for in the AI chat. The step shows the
people of each role; **Change** opens the choices:

![Who handles what: the people for account requests, quote prices and visitor wishes, each with Change](./img/setup-assistant-role-approvals.webp)

- **You** - the account you are signed in with.
- **Somebody else** - any account of your website. Type part of a name or an e-mail address into
  the list to find them; before you type it offers the back office (Super Users, administrators,
  managers, your store staff) and the people named already. Whoever you choose is named in the
  setting - which lets them decide (or price) - and put into the website group of the role,
  **Store approvers** or **Quote pricing**, which shows them the menu item.
- **Keep as it is** - shown when the setting already names several people; nothing changes.
- **Decide later** - nobody is chosen now. The step counts as **Set up later**, and the dashboard keeps
  the item until somebody is chosen.

For account requests, **Somebody else for one kind of request** opens a list per
kind your store has (sales partner account requests, company account requests ...): **The same as
for every kind**, or a person of its own - searchable the same way. Several people for one kind are
set in **Settings › Approvals** (**All approval settings**).

Putting somebody into the group needs the group itself (the step **Customer accounts** makes it); without it they are named and may decide all the same, only the menu item is
not shown to them yet. A Super User chosen by somebody who is none is named, but left out of the
group - they may do everything anyway.

**Action steps** run what the dashboard's buttons run. The step turns **Done** once the groups or
menu items are there.

**Accounts in no group.** When the groups were set up, accounts that had no quote, order, saved
address or company in the shop were left as they are - readers of your website, customers from
before the shop. **Customer accounts** lists them with what helps you decide:
when they registered and last signed in, the company and country their customer record names, and
the groups they are in now. Tick the customers among them (or **Tick all**), choose the **Website
group** (Direct customers, Sales partners ...) and, if you like, a **Customer group (prices)**, then
press **Put ... into the group**. The rows go as soon as the accounts are in the group - the page
stays where it is, and whoever was left alone is named with the reason. **Manage customer groups**
opens your customer groups in a window: add, change or remove one there, and the list to choose
from has it once you close the window. **Open the user list** opens the website's own user list in
the panel beside the step.

**Sales partners that may order, but get their prices on request.** The step **Sales partners**
lists them; click a name to open the partner's record in a window over the step. **Let them order
from the cart** shows which partners would change - their own **Pricing** becomes **Automatic
pricing**, so their quotes are calculated right away and they can order from the cart, as their
records say - and which cannot be changed here: a partner whose customer group may not see prices
keeps its prices on request until the customer group is changed. Confirm, and the list shows what
is left.

![An action step: the menu items that are missing, and the button that creates them](./img/setup-assistant-action-menu.webp)

**Scheduled jobs** shows one line per job your store needs, already filled in with this site's
folder - copy them and send them to whoever administers the server, or add them yourself in the
hosting control panel. **Check again** looks whether the jobs have run since; a job only counts as
running once the server has run it on schedule. What each job does, and what happens without it:
[Schedule the recurring scripts](schedule-the-recurring-scripts.md).

![The scheduled jobs step: a line per job with a Copy button](./img/setup-assistant-jobs.webp)

### At the end

![The last step: where each step stands](./img/setup-assistant-summary.webp)

**All set?** shows the result: **your store is ready to sell**, or **Almost there – 1 thing before you can
sell**. Under it two lists - what selling needs, and what can wait - each step with its state and a button
that opens it, then three ways to your first product. **Go to the dashboard** finishes; you can finish
while a required step is open, the dashboard card then stays amber until it is done.

Selling also needs the legal texts your checkout shows: while the legal checkout is on, the store is not ready to
sell until the terms, the delivery information and (with the withdrawal button) the withdrawal policy are written
and have no **[fill in]** places left - and the shop has a privacy policy. The end screen lists them under
**Still missing**, with the way to write them.

The dashboard's **Store setup** card reads exactly the same states, grouped the same way: **Needed for
selling**, **Can wait**, and **Show what is done**. A checklist item of the dashboard is shown under the
step it belongs to, with **Finish in the assistant** to go straight back to the step.

![The Store setup card after the assistant, with the skipped item marked](./img/setup-assistant-dashboard.webp)

## Taking up a new feature later

Open **Setup assistant** (in the menu under **Dashboard**), go to **What will you use?** in *Your store*,
tick the new feature and **Save and continue**. The steps you did before show as **Done**; the new
ones come in their place.

## Good to know

- **Only people who may change the settings** can use the assistant (it changes the store's
  settings). Creating user groups needs a Super User.
- **Setting up later is not ignoring.** The items of a step you set up later stay on the dashboard; an item you
  **Ignore** on the dashboard leaves it. See [Set up the store: the checklist](set-up-the-store-the-checklist.md).
- **Languages, currencies and prices** writes the VAT rate into every tax class and the price display into
  every customer group. Goods taxed differently, or a customer group with its own display, are changed
  afterwards in **Settings** and **Customer groups**.
- **Choosing a person never takes anybody out of a group.** To take a role away, remove the person
  from the website group (**Users › Groups**) and from the setting in **Settings**.

## Troubleshooting

- **A step is missing from the list.** Steps appear only for the features you ticked, and some only on
  some platforms (see the platform note above).
- **"1 thing missing" on the jobs step after you added the lines.** The server has not run the job yet -
  wait until its time has come (the hourly ones run at a few minutes past the hour), then **Check
  again**.
- **The licence key is rejected.** Keys are bound to a domain. Your licence covers one
  live address and three test addresses; add a test address to the licence in your account on the CBX website.
  Local development addresses need no registration. See
  [Test and development sites](../settings/your-licence-and-add-ons.md#test-and-development-sites).
