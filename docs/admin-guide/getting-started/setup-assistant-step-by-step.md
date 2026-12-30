---
sidebar_position: 4
sidebar_label: The setup assistant, step by step
description: Every step of the setup assistant explained for somebody new to CBX - what it is for, your options and their trade-offs, what suits a small shop or a B2B manufacturer, an example, and what happens next.
---

# The setup assistant, step by step

> **Audience:** store owners and admins setting up CBX for the first time · **Scope:** each step of the
> setup assistant, as decision help · **Last reviewed:** 2026-12-27

**TL;DR** — Each step of the setup assistant says on screen, in a few lines, what it is for and what
happens if you skip it. This article is the longer version: for every step your **options**, what
they mean for your customers, what usually suits a **small shop** and what suits a **manufacturer
selling to businesses (B2B)**, an **example**, and **what happens next**. Nothing here is final - every
choice can be changed later in **Settings**, and the assistant can be run again from the dashboard.
How the assistant works as a whole (the phases, the list of steps, setting a step up later, the dashboard
card) is in [Set up the store](run-the-setup-wizard.md).

The steps come in six phases: **Your store**, **Legal and tax**, **Selling**, **People**,
**AI** and **Go live**. The steps of *Your store* are required, *Payment and shipping* when you sell
online, and the legal texts the checkout shows must be written (no **[fill in]** left) before the store is
ready to sell; every other step can be **set up later** - the shop works without it, and the dashboard's
Store setup card keeps it on the list.

On every step, **More about this** opens what the step is for, what setting it up later means and the
words it uses; its guide link opens this article at that step's section, beside the step - you do not
lose what you were doing. With an AI helper connected, **Ask the assistant about this** opens the
assistant with a question about the step.

Two kinds of store are used as examples throughout:

- **A small shop** - one person or a small team, customers order and pay online, maybe a handful of
  business customers.
- **A B2B manufacturer** - machines, cabinets, systems made to order; customers are companies, prices
  are often agreed per customer, orders go through quotes and approvals, some customers buy through
  dealers.

## Your AI helper

The first step, and optional. It needs two things: the **AI agents, procurement and API**
add-on in your licence ([Your licence and add-ons](../settings/your-licence-and-add-ons.md)), and a key from an
AI provider. Then the assistant beside each step explains what the step is for in your words, fills in what you
describe, and can draft a first version of your legal texts - a starting point you complete, have checked and
save yourself. The key is the same one Settings › AI uses; it is stored there and serves the AI assistant on
your website too, if you set that up later.

Without the add-on the step says that the AI helper comes with it, offers **Try free for 4 weeks** where you can
still try it, and **Continue** goes on. Everything else in the setup works the same.

**Your options.**

- **Connect a provider** - choose Anthropic, OpenAI, Google, Mistral AI or another provider, paste the
  key from your account with them and **Check the key**. *Connect and continue* stores it.
- **Skip – set up without AI** - everything works without it; the buttons that ask the assistant are
  simply not there. You can add a key in Settings › AI any time.

**Small shop or B2B manufacturer?** Both benefit the same way; the costs are small (a whole setup costs
a few cents with the provider). Where your company's rules keep data inside the EU, choose a provider
that processes in the EU - the step says which ones do.

**Example.** The owner already has an Anthropic account, pastes the key, the check says it works, and
the assistant answers on every following step.

**What happens next.** The back-office assistant is switched on. Its model and other options are in
Settings › AI.

## Your licence

The licence key of your CBX subscription. It is checked with the CBX licence server for your website's
address. A **demo licence** works like a full one for its time, add-ons included.

**Your options.** Keep the key that is there (the step shows how it ends and until when it runs), or
**Replace the key** with a new one. No key yet? The link under the field opens your account, where you
order one or start a demo.

**What happens next.** Add-ons you have not ordered say that they are not in your licence, with a free
trial where there is one.

## Your business

Who sells: your store's **name**, its **country** (it decides the VAT and the legal steps that follow)
and the **e-mail address** its e-mails come from. The address and VAT ID are folded under *Address and
VAT ID* - invoices need them, you can add them later. All of it is in **Store information**, where you
can change it any time.

### The e-mail address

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

## Languages, currencies and prices

The languages your store speaks, the currency your prices are in, and whether customers see prices
with or without VAT.

**Your options.**

- **Languages** - every text you write (product names, descriptions, legal texts) gets one field per
  language you tick.
- **Main currency** - you enter every price in it. The list is searchable.
- **More currencies for customers** - each with its rate per one unit of the main currency; customers
  choose among them on the website.
- **How prices are shown** - for each customer group: *With VAT* for consumers, the price they pay;
  *Without VAT* for businesses, VAT is added at checkout. A new store has only its default group (the one
  guests and new customers are in), so this is one question; with more groups each gets its row, the default
  group first - a trade group can show net prices while everybody else sees gross ones. It is the same
  setting as **Tax display mode** (B2C / B2B) in the customer group's form. **Add or change customer groups**
  opens the list in a window; closing it loads the step again with your groups.
- **Standard VAT rate** - your country's standard rate, put into every tax class. Goods taxed
  differently get their own rate in the tax classes.

**Small shop or B2B manufacturer?** A small shop shows prices with VAT; a B2B manufacturer usually
without. Selling to both? Keep the default group with VAT and give your trade customers a group without.

**What happens next.** Your products' prices are entered in the main currency; documents (quotes,
invoices) can be issued in the other currencies too.

## What will you use?

The last step of *Your store* decides which steps follow. Tick what your store offers now; you can tick
more later and the new steps join the list. Each tile says which steps it brings.

**Your options.**

- **Online shop** - customers configure, put products into the cart and pay at checkout. Brings the
  steps *Payment and shipping* and *Menu items*.
- **Quotes for business customers** - customers ask for a quote, you send it with prices, they accept
  online. Brings *Quotes and their prices*, *Customer accounts* and *Who handles what*.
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

**What happens next.** *Save and continue* switches on what is needed and goes to the next phase,
*Legal and tax*.

## Your country and the law

Consumer law, VAT and invoicing rules depend on three things, and this step asks them: the **country of your
business** (from Store information - changing it here changes it there), **who buys from you** (consumers, businesses
or both) and **where you deliver**. From your answers the assistant lists every legal and tax feature of CBX as
*required by law*, *recommended*, *your choice*, *not needed* or *not for your country*, each with one line why, and
with its switch. Under the list, one tick confirms that the list is not legal or tax advice - once per store, CBX
remembers who ticked it and when.

**Your options.** Switch on what you need. A feature the list calls required asks before it goes off. A store that
has no orders yet gets the list's recommendations as they are; a running store sees what it has now, with
"Recommended: on" where the list says otherwise. The same switches are under **Settings › Legal and tax**.

**Small shop or B2B manufacturer?** A shop selling to consumers in the EU needs the legal checkout and the withdrawal
button. A manufacturer selling only to businesses does not - "Businesses" takes them off the list of required
features. Why each answer matters: [Which legal and tax features your store needs](../legal-and-tax/README.md).

**Example.** A store in Germany selling to consumers and businesses in the EU: legal checkout, withdrawal button and
cookie consent required; VAT-free sales to EU businesses, invoices and e-invoices recommended; tax-exempt customers
your choice.

**What happens next.** *Save and continue* stores the answers and the switches; a step follows for each group of
features that is on. *Set up later* changes nothing and keeps a reminder on the dashboard.

## Legal texts and withdrawal

Which of your legal texts are written - terms, privacy notice, withdrawal policy, model withdrawal form, delivery
information, accessibility statement and the optional imprint (only if your website has none of its own; it never counts
as missing). **Write it**, **Edit** or **Change** opens the text in an editor over the step, one tab per language. CBX
ships no legal texts of its own: **Use the template** puts in a template with your company details filled in and every
place you must complete marked **[fill in]**, and with the AI helper connected **Let the assistant draft it** writes a first
version. A template or a draft is not legal advice - complete it and have it checked by your lawyer. A text with
**[fill in]** left says *Has gaps* and does not count as written. Below: whether your products are
made to the customer's specification (then consumers cannot withdraw from those orders), how delivery costs are
shown, and the withdrawal period with when it starts: for goods **When the customer receives the goods** (what EU and
UK law say; CBX counts from the day the order is marked as shipped), **When the order is placed** only for services and
digital content. *Set up later* keeps a reminder on the dashboard.

### Accessibility

Nothing to set: what CBX does for visitors with a disability, and what is left to you (describing your pictures,
readable colours, an accessibility statement). See [Make your store accessible](../settings/make-your-store-accessible.md).

## Taxes in the EU

For stores in the EU, only for what is switched on: whether you are registered for the One-Stop Shop (and since
when), and what happens when the EU's VIES service cannot confirm a customer's VAT ID. See
[Do I need the One-Stop Shop?](../legal-and-tax/do-i-need-the-one-stop-shop.md) and
[VAT-free sales to EU businesses](../legal-and-tax/vat-free-sales-to-eu-businesses.md).

## Invoices and e-invoices

When a checkout order gets its invoice (when it is paid, when you issue it, or never - your accounting software makes
them), and the e-invoice format: ZUGFeRD for most, XRechnung for German public-sector buyers, Peppol for buyers on
that network. See [E-invoicing](../orders/e-invoicing.md).

## Data protection

Which privacy policy the shop links to, and how long the record of who in your team opened customer data is kept.
See [Data protection (GDPR)](../settings/data-protection-gdpr.md).

## Payment and shipping

Customers who order from the cart choose at checkout **how to pay** and **how the order reaches them**.
They can only choose what is **active**. The step lists your payment and shipping methods;
**Add or change payment methods** and **Add or change shipping methods** open the lists in a window,
where **Add** adds one and a click on one changes it. Close the window with **Done** and the step
shows what you changed.

With **Commerce** switched on, the checkout customers use is Commerce's: the step then lists and opens
your **payment providers** (also in the CBX menu under **Commerce › Payment providers**), because that is
what this checkout offers. A provider shows **Offered at checkout** only when it is active and all its
settings are filled in; **Not offered yet – settings missing** means you still have to open it and fill
them in. With Commerce off, the step works on the classic payment methods.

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
- **Prices for quotes that wait for prices** - who gets the e-mail for each quote that waits:
  **You**, **Somebody else** (put into the *Store approvers* website group) or **Decide later**. With
  **The sales partner's regional sales manager first** switched on, a partner's quote goes to its
  manager and the people you chose get the others.

**Small shop or B2B manufacturer?** A small shop: automatic pricing, 30 days. A B2B manufacturer:
often manual pricing with the sales team pricing, and 14 to 30 days. A mix is possible: each sales
partner can be set differently on its record.

**Example.** A manufacturer sets manual pricing, 21 days, and the two sales engineers price. A
customer configures a cabinet and asks for a quote; both engineers get the e-mail, one prices it,
the customer gets the quote and accepts it.

**What happens next.** Quotes appear under **Commerce › Quotes**. With manual pricing and nobody
chosen to price, requests wait without anybody being told - the step stays on *Needs you*.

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

## Bill of materials

Every order gets its **materials list** and production sheet. Choose at which order status the list is
mailed to you and handed to your ERP. Shown when your licence has the materials add-on.

**Your options.** For the e-mail and for the hand-over to your ERP: an order status (for example
*Confirmed*), or never.

**What happens next.** If you set it up later, the lists are made all the same; you open them on the
order. See [Build a materials list](../materials/build-a-materials-list.md).

## Customer accounts

How your customers' accounts are organised: the **website groups** that decide what each kind of
account sees, and **company accounts**, where several people of one customer company buy together.

### Website groups for your kinds of account

Your website sorts its user accounts into **website groups**. The assistant makes one group (and an
**access level** of the same name) for each kind of account the shop has: **direct customers**,
**sales partners**, **approvers**, **store approvers** (who decide requests and price quotes) and
**regional sales managers**. With them, a menu item can be shown to one kind only (the partner area to partners,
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

### Company accounts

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

## Your staff

Who works in the back office, and what each person may do. People get **roles**, such as *Quote desk* or
*Finance*. A role opens the parts of CBX its people need; the rest is not shown to them. A person can have
several roles (on Magento, one).

- **People with access** lists everybody with their roles. **Ready** means the person has all they need to
  work; otherwise the list says what is missing. Full administrators may do everything.
- **Invite somebody** sends an e-mail with a link. The person chooses their own password. Only somebody who may
  add users to your website sees the button.
- **Passkey or authenticator app for your staff**: *Recommended* asks everybody and lets them leave it out,
  *Required* lets nobody in without one - you included - and *Optional* asks nobody.

**Only one full administrator?** Then no colleague can let you back in when you lose your passkey or app. Make a
second one in the user administration of your website.

**After an update** the step shows **Your roles** (in Joomla: user groups): what each role that opens CBX may do now. The update gave
them the rights for their everyday work. Check the list, press **Change** where a role should have more or less,
then **This is right – continue**.

**If you set it up later.** Everybody who has access keeps it.

**What happens next.** You change roles and people any time under **Permissions**.

## Who handles what

The people at your store who act on what comes in: who decides **account requests**, who **prices
quotes** that wait for prices, and who acts on what visitors ask for. Each can be you, somebody else,
or decided later.

### Who decides account requests

Some requests wait for a person at your store: a dealer asks to become a **sales partner**, a
customer asks for a **company account**, somebody asks to connect an **AI agent**, or an agent's order
waits to be approved. Whoever you choose is told by e-mail and decides on the **Approvals** page (in
the back office, and on your website for those without back-office access). This is about accounts,
not about quotes and orders - those have steps of their own.

**Your options.**

- **You** - the account you are signed in with.
- **Somebody else** - type part of a name or e-mail address; any account of your website can be
  chosen, and several: tick each one, search again for the next - the ones ticked stay above the
  list. They are named in the setting (that is what lets them decide) and put into the **Store
  approvers** website group, which shows them the Approvals menu item.
- **Somebody else for one kind of request** - a different person for, say, sales partner requests
  than for company accounts.
- **Decide later** - nobody is told. Requests wait until somebody opens the Approvals page; the
  dashboard keeps reminding you.

**Small shop or B2B manufacturer?** A small shop: you. A manufacturer: the sales manager for partner
and company requests; somebody technical for AI agent requests.

**Example.** Sales partner requests go to the head of sales, everything else to the office manager.

**What happens next.** The next request arrives by e-mail with a link straight to it - to each of the
people you chose. The same people are on **Permissions > Who handles what**.

### Who acts on what visitors ask for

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

## Menu items for the shop's pages

Pages such as your products, the cart, the sign-in page, the customer area, the partner area and the
Approvals page only appear on your website once a **menu item** leads to them. **Create the missing menu
items** adds the ones your store needs, in every language of the site, each shown only to the accounts it
is for (through the **access levels** of the website groups).

- **Products** leads to a product list: the one *Continue shopping* leads to, or else your first one. Where
  you have products but no product list, the assistant makes one called *Products* with all of them. The
  sample product of the end screen goes into it too.
- **Your legal pages** - terms, privacy notice, withdrawal policy, delivery information, accessibility
  statement and imprint - get an item each once the text is written and has no *[fill in]* left. On Joomla
  they go into a menu in the footer: the footer menu called *Legal* where there is one, else a new menu with
  a menu module *Legal* in the template position *footer* (move the module elsewhere if your template has
  no such position). On WordPress they go into the site's navigation; Magento has no menu for them.

The step's *Still missing* names each of them, the legal pages with "in the footer".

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
store's features need. For example, the check on open payments appears as soon as PayPal takes cards in your
shop: without it, a card payment whose browser closed at the wrong moment is never charged.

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
