---
sidebar_position: 4
sidebar_label: The setup assistant, step by step
description: Every step of the setup assistant explained for somebody new to CBX - what it is for, your options and their trade-offs, what suits a small shop or a B2B manufacturer, an example, and what happens next.
---

# The setup assistant, step by step

> **Audience:** store owners and admins setting up CBX for the first time · **Scope:** each step of the
> setup assistant, as decision help · **Last reviewed:** 2026-12-14

**TL;DR** — Each step of the setup assistant says on screen, in a few lines, what it is for and what
happens if you skip it. This article is the longer version: for every step your **options**, what
they mean for your customers, what usually suits a **small shop** and what suits a **manufacturer
selling to businesses (B2B)**, an **example**, and **what happens next**. Nothing here is final - every
choice can be changed later in **Settings**, and the assistant can be run again from the dashboard.
How the assistant works as a whole (the progress list, skipping, the dashboard card) is in
[Set up the store](run-the-setup-wizard.md).

On every step, **Read more** opens this article at that step's section, beside the step - you do not
lose what you were doing. **What do these words mean?** under it explains the terms the step uses.

Two kinds of store are used as examples throughout:

- **A small shop** - one person or a small team, customers order and pay online, maybe a handful of
  business customers.
- **A B2B manufacturer** - machines, cabinets, systems made to order; customers are companies, prices
  are often agreed per customer, orders go through quotes and approvals, some customers buy through
  dealers.

## What will you use?

The first step decides which steps follow. Tick what your store offers now; you can tick more later
and the new steps join the list.

**Your options.**

- **Online shop** - customers configure, put products into the cart and pay at checkout. Brings the
  steps *Payment and shipping* and *Menu items*.
- **Quotes for business customers** - customers ask for a quote, you send it with prices, they accept
  online. Brings *Quotes and their prices*, *Website groups* and *Who decides account requests*.
- **Sales partners** - dealers and resellers sell for you and earn commission.
- **Company accounts** - several people of one customer company buy together, with roles, limits and
  approvals inside their company.
- **AI assistant on your website** - a chat that helps visitors choose and configure. Needs an
  account with an AI provider, such as Anthropic, OpenAI, Google or Mistral AI.
- **Customers' AI agents** - your customers' own AI programs configure, ask for quotes and order for
  them.
- **Purchasing systems** - buyers come from SAP Ariba, Coupa and similar systems (PunchOut).

Quotes, sales partners, company accounts and AI agents work through **Commerce**, CBX's system for
quotes, company and partner accounts and their orders. If Commerce is off, ticking one of them switches
it on **for evaluation**: everything works, and your present checkout stays the default until you
switch Commerce to **Live** in the Settings. Nothing you leave unticked is switched off.

**Small shop or B2B manufacturer?** A small shop usually ticks *Online shop* and perhaps *AI assistant*.
A B2B manufacturer typically ticks *Quotes*, *Company accounts* and, with a dealer network, *Sales
partners*; *Online shop* only if some products are sold at a fixed price.

**Example.** A maker of control cabinets sells to panel builders through quotes, and to a few regular
customers who reorder online. It ticks *Online shop*, *Quotes*, *Company accounts* - 9 steps follow.

**What happens next.** *Save and continue* switches on what is needed and goes to the next step.

## Your store's e-mail address

The **Email Sales** of your store information. Order confirmations, quotes and account e-mails go to
customers from this address, and their replies come back to it. Your copy of every new order and quote
request arrives here too.

**Your options.** Any address you read. A shared inbox (sales@, orders@) works better than a person's
own address: it survives holidays and staff changes.

**Small shop or B2B manufacturer?** Small shop: the address customers already know. B2B: the sales
team's shared inbox; the people who price quotes and decide requests are told separately (later steps).

**Example.** `orders@example.com`, read by the two people in the office.

**What happens next.** Nothing visible - the next order sends its e-mails from it. If e-mails land in
spam, ask whoever runs your website to set up the address for sending (SPF and DKIM records).

## Website groups for your kinds of account

Your website sorts its user accounts into **website groups**. The assistant makes one group (and an
**access level** of the same name) for each kind of account the shop has: **direct customers**,
**sales partners**, **store approvers**, the people who **price quotes**, and the store's **staff** and
**managers**. With them, a menu item can be shown to one kind only (the partner area to partners,
the Approvals page to approvers), and choosing a person for a role in a later step puts them into the
right group.

Not to be confused with **customer groups**: those are CBX's own grouping for **prices** - each
customer is in one, and a customer group can get a discount, prices with or without tax, or no prices.
A person has both: a website group says what they see, a customer group what they pay.

**Your options.**

- **Create the missing groups** - one click; needs a Super User. Recommended for every store with
  quotes, partners or company accounts.
- **Accounts in no group** - if your website had user accounts before the shop, the ones the
  assistant could not place are listed with when they registered, last signed in and which company
  their customer record names. Tick the customers among them, choose their website group and,
  if you like, a customer group (**Manage customer groups** adds or changes one in a window), then
  **Put ... into the group**. Readers of your website who are not customers can stay as they are.
- **Skip** - the shop works all the same, but every account sees the same menu, and the people who
  approve or price get no menu item of their own.

**Small shop or B2B manufacturer?** A small shop with only an online shop has no groups step. Any
store with quotes or partners should create the groups - it costs nothing and later steps rely on them.

**Example.** After creating the groups, 14 old accounts are listed. Eleven are known customers: tick
them, *Direct customers*, customer group *Regular customers*, done. Three are newsletter readers -
leave them.

**What happens next.** New customers are put into their group by the shop when they sign up or order.

## Who decides account requests

Some requests wait for a person at your store: a dealer asks to become a **sales partner**, a
customer asks for a **company account**, somebody asks to connect an **AI agent**, or an agent's order
waits to be approved. Whoever you choose is told by e-mail and decides on the **Approvals** page (in
the back office, and on your website for those without back-office access). This is about accounts,
not about quotes and orders - those have steps of their own.

**Your options.**

- **You** - the account you are signed in with.
- **Somebody else** - type part of a name or e-mail address; any account of your website can be
  chosen. They are named in the setting (that is what lets them decide) and put into the **Store
  approvers** website group, which shows them the Approvals menu item.
- **Somebody else for one kind of request** - a different person for, say, sales partner requests
  than for company accounts.
- **Decide later** - nobody is told. Requests wait until somebody opens the Approvals page; the
  dashboard keeps reminding you.

**Small shop or B2B manufacturer?** A small shop: you. A manufacturer: the sales manager for partner
and company requests; somebody technical for AI agent requests.

**Example.** Sales partner requests go to the head of sales, everything else to the office manager.

**What happens next.** The next request arrives by e-mail with a link straight to it. Several people
per kind can be set in **Settings › Approvals** (**All approval settings**).

## Quotes and their prices

A **quote** is a written offer with prices and a date until which it is valid; the customer accepts
it online and it becomes an order.

**Your options.**

- **Pricing of new quotes**:
  - **Automatic pricing** - the quote is priced at once, the same way as the cart. The customer gets
    it immediately. Best when your configurator prices everything correctly.
  - **Manual pricing** - the request comes to you first: the customer sees no prices until somebody
    at the store sets and releases them. Best when prices depend on things the configurator cannot
    know (freight, the customer's volume, special builds). Customers who may not see prices always
    get their quotes this way.
- **A quote is valid for** - days from the day it is issued. 30 is common; shorter when your material
  costs move quickly.
- **Who prices requested quotes** and **Who prices quotes that wait for prices** - who gets the
  e-mail for each quote that waits: **You**, **Somebody else** (put into the *Quote pricing* website
  group) or **Decide later**. Regional sales managers price their own partners' quotes either way.

**Small shop or B2B manufacturer?** A small shop: automatic pricing, 30 days. A B2B manufacturer:
often manual pricing with the sales team pricing, and 14 to 30 days. A mix is possible: each sales
partner can be set differently on its record.

**Example.** A manufacturer sets manual pricing, 21 days, and the two sales engineers price. A
customer configures a cabinet and asks for a quote; both engineers get the e-mail, one prices it,
the customer gets the quote and accepts it.

**What happens next.** Quotes appear under **Commerce › Quotes**. With manual pricing and nobody
chosen to price, requests wait without anybody being told - the step stays on *Needs you*.

## Sales partners

**Sales partners** - dealers, resellers, agents - sell your products to customers of their own and
have a partner area on your website for their quotes, orders and customers.

**Your options.**

- **Commission** - what a partner earns, as a share of the net value of what it sells at your
  prices. A partner, a product, or a partner for one product can have its own percentage; the most
  specific wins.
- **Partners need to name their customers** - whether every partner quote or order must say who it is
  for. Yes protects you from partners selling into each other's accounts; No keeps the partner's
  customers private.
- **Enable sales partner territories** - partners get countries or regions on a map; two partners
  sharing an area are flagged.
- **Send the welcome e-mail when a company is approved** - on, or send it yourself from the record.

If some partners may **order straight from the cart** but get their prices only on request, the step
lists them: a name opens the partner's record in a window, and **Let them order from the cart** gives
those it can fix automatic pricing, after showing you which ones.

**Small shop or B2B manufacturer?** A small shop rarely has partners. A manufacturer with dealers:
a commission between 5 and 15 %, partners name their customers, territories on if dealers have areas.

**Example.** 10 % commission, customers must be named, territories by country: the dealer for Austria
sees requests from Austria in its area.

**What happens next.** Dealers apply through your website (or you invite them); the requests go to the
people from *Who decides account requests*.

## Company accounts

A **company account** is one account for a customer company, shared by its colleagues: the company's
addresses, its own prices, roles, order limits and approvals inside the company before an order goes
out.

**Your options.**

- **Open to everyone** - a customer sets up a company account in the customer area and uses it at
  once. Little work for you; anybody can call themselves a company.
- **On request** - the customer applies, the request waits under **Account requests**, and the
  company account exists once somebody at your store approves it. Lets you check who you are dealing
  with before they get company prices.

**Small shop or B2B manufacturer?** A small shop with a few business customers: open to everyone.
A manufacturer with negotiated prices: on request.

**Example.** On request; the office manager checks the company's VAT number and approves.

**What happens next.** The approved company's administrator invites colleagues from the customer area.

## Customers' AI agents

More and more buyers let an AI program - ChatGPT, Claude, a company's own agent - work for them. Here
you decide whose **AI agents** may configure, ask for quotes and order in your store.

**Your options.**

- **AI agents for personal accounts / company accounts / sales partners** - for each kind of account:
  everyone, only after a request you approve, or nobody.
- **Orders placed by AI agents are** - **accepted automatically** (an order like any other) or **held
  until you approve them** (it waits under Orders as *Agent orders waiting for approval*; you and the
  customer get an e-mail). A limit the customer set for their agent always comes first.

**Small shop or B2B manufacturer?** A small shop: everyone, orders accepted. A manufacturer: company
accounts and partners on request, orders held at first - loosen it once you trust it.

**Example.** Company accounts may use agents after approval; agent orders are held. A buyer's agent
configures three conveyors and orders; the order waits, you approve, it becomes an order.

**What happens next.** Customers connect their agent in their customer area; requests go to the
people from *Who decides account requests*.

## AI assistant

The **AI assistant** is a chat on your website. It knows your products, answers visitors' questions
and helps them find and configure the right product. It runs on the AI provider and model you choose:
Anthropic (Claude, recommended), OpenAI, Google Gemini, Moonshot AI (Kimi), xAI, Mistral AI, DeepSeek or
MiniMax. It needs an **API key** from an account with that provider - a long code like a password; its
use is billed to that account.

**Your options.**

- **Enable the configurator advisor** - the chat on product pages, helping with the product the
  visitor is configuring.
- **Enable the product finder on product list and product pages** - the chat on product lists and product pages, helping to choose
  *which* product.
- **Model** - the list shows every model as *Provider · Model*. Not sure? Keep the recommended one.
- **The provider's API key** - the step asks for the key of the model's provider only. Create an account
  there (the address is under the field), add a payment method, create a key, paste it and click
  **Check key**. It never reaches the visitor's browser; keep it secret.
- **Where your data goes** - the provider receives what visitors write. The note under the key says where
  it is processed; [Choose your AI provider](../ai-assistant/choose-your-ai-provider.md) compares them all.
- **The evaluation of the conversations**, which brings the recommendations of the next step, is done by
  the same model. If you chose another one for it in the Settings, that one stays, and the line under the
  model names it - its provider then receives the conversations too.
- Persona, greeting and house rules are under **Settings › AI assistants** (**All assistant settings**) -
  the defaults work.

**Small shop or B2B manufacturer?** Both benefit. A small shop: the product finder first. A
manufacturer with complex products: the configurator advisor first.

**Example.** Key pasted, both switched on. A visitor asks which conveyor fits a 40 kg load; the
assistant suggests one and opens its configurator.

**What happens next.** The chat shows on your website at once. Costs depend on use - set a monthly
limit in your account with the provider.

## Who acts on what visitors ask for

The AI assistant reads its conversations again and notes what your store should act on:
**recommendations** such as product information that was missing, products visitors asked for and
did not find, likely faults, unhappy visitors.

**Your options.**

- **Supervisor** - one person who gets every recommendation first, hands each to a colleague with a
  deadline, and completes it when the work is done. Good when several people are involved.
- **No supervisor** - each group of recommendations (product information, product ideas, service ...)
  goes straight to its person.
- **The people for each group** - one person per group; more in the Settings.
- **Decide later** - the recommendations are still made and listed in the back office, but nobody is
  told.

**Small shop or B2B manufacturer?** A small shop: no supervisor, you for every group. A manufacturer:
the product manager as supervisor.

**Example.** Visitors keep asking whether a cabinet comes in stainless steel. The recommendation goes to
the product manager, who adds the option.

**What happens next.** Recommendations need the scheduled jobs (last step) to run.

## Payment and shipping

Customers who order from the cart choose at checkout **how to pay** and **how the order reaches them**.
They can only choose what is **active**. The step lists your payment and shipping methods;
**Add or change payment methods** and **Add or change shipping methods** open the lists in a window,
where **Add** adds one and a click on one changes it. Close the window with **Done** and the step
shows what you changed.

**Your options.**

- **Payment methods** - *bank transfer* and *cash on delivery* need no account with anybody; card and
  wallet payments need an account with a payment service (Stripe, PayPal ...), whose keys you enter on
  the method. At least one must be active, or customers cannot finish an order. A new method is
  saved first and then shows the settings of the payment service you chose.
- **Shipping methods** - each with its price, and the countries it delivers to. Needed when you send
  goods; a store that only sells services can leave them out.

**Small shop or B2B manufacturer?** A small shop: a card payment service plus bank transfer, one or two
parcel services. A manufacturer: bank transfer against your invoice (business customers expect to pay on invoice) and freight by
quote, or *collection* for customers who send their own truck.

**Example.** *Bank transfer, 30 days* for company accounts, *Card* for everybody; shipping *Parcel* up to
30 kg and *Freight forwarder* above.

**What happens next.** The checkout offers what is active. Payment methods can be limited to
customer groups and countries on their record.

## Purchasing systems

Large companies often buy through a **purchasing system**. With **PunchOut** their buyer starts in
that system, shops in your store, and the cart goes back to their system for approval; the purchase
order that follows becomes an order here, and your confirmations and invoices go back the same way.

**Your options.** Nothing needs setting up until a customer asks for it. Then:

1. The customer's administrator connects their purchasing system with a **system access** in their
   customer area - the identity and the secret are theirs.
2. Their purchasing team needs your **addresses**: the step shows them with **Copy** buttons - **cXML**
   (SAP Ariba, Coupa and most others) and **OCI** (SAP systems).
3. In **PunchOut and purchase orders** you check that connection's settings: where carts may go back
   to, and where your documents go.

If you sell through **SAP Business Network (Ariba)**, your store is one supplier account there; enter
it once under **PunchOut and purchase orders**.

**Small shop or B2B manufacturer?** A small shop: skip. A manufacturer selling to large industrial
customers: expect to be asked - keep the step for when it happens.

**Example.** A car maker's purchasing department wants to buy spare parts from SAP Ariba. Their
administrator sets up the system access; you send them the cXML address; their test purchase arrives
in the list.

**What happens next.** Purchase orders are only taken while the shop's own checkout (Commerce) is on.

## Menu items for the shop's pages

Pages such as the cart, the sign-in page, the customer area, the partner area and the Approvals page
only appear on your website once a **menu item** leads to them. **Create the missing menu items** adds
the ones your store needs, in every language of the site, each shown only to the accounts it is for
(through the **access levels** of the website groups).

**Your options.** Create them here, or add them yourself in the website's menus if your site has a
designer who places every page by hand. **See the menu on your website** opens your site in a new tab.

**Small shop or B2B manufacturer?** Either: create them, then move them where they fit your menu.

**Example.** After the click, the main menu has *Cart* and *Sign in*; partners see *Partner area*
after signing in.

**What happens next.** Rename or move the items in the website's menu manager as you like - the shop
finds them by what they open, not by their name.

## Scheduled jobs

Some work has to happen even when nobody visits the site: reading the AI assistant's conversations
and making recommendations from them, passing messages on to systems you connected (webhooks),
checking card payments that are still open, updating part prices from your suppliers. Your web server starts
this work at set times through its **scheduler**, often called **cron**.

**Your options.** The step shows one line per job your store needs, already filled in for your site,
with **Copy**:

- **Add them yourself** in your hosting control panel - most have a page called *Cron jobs* or
  *Scheduled tasks*: paste the line, set it to run as shown.
- **Send them** to whoever runs your server or to your hosting provider's support - they know what to
  do with them.

**Check again** looks whether the jobs have run since; a job counts as running once the server has run
it on schedule. What each job does and what happens without it:
[Schedule the recurring scripts](schedule-the-recurring-scripts.md).

**Small shop or B2B manufacturer?** Everybody needs the jobs the step lists - it lists only those your
store's features need.

**What happens next.** The dashboard warns about any job that stops running.

## All set?

The last step lists every step with where it stands. **Go to the dashboard** finishes. What is still
missing stays on the dashboard's **Store setup** card, marked **Skipped in the setup assistant** where
you skipped it, with a link straight back to the step.

## Your first product

With the store set up, build what it sells under **Products**. A product has **pages**; each page asks
**questions**; each question has **answers** to choose from, with a price where one applies. Rules show
or hide answers, calculations work out prices that depend on sizes or quantities.

- Start with [How a product fits together](../products/how-a-product-fits-together.md) - five minutes
  that save hours.
- Then [Add a product](../products/add-a-product.md) and
  [Add pages and questions](../products/add-pages-and-questions.md).
- Or open the **Assistant** tab on the right edge of the screen and describe your product - it builds a
  first version with you, which you then refine.

Put the product into a **product list** and a menu item on your website, and visitors can configure it.
