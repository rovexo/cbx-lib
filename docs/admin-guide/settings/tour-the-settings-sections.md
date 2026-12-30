---
sidebar_position: 4
sidebar_label: Tour the Settings sections
description: A guided walk through every section of the Settings screen — what each one decides, which switches matter, and where to go deeper.
---

# Tour the Settings sections

> **Audience:** store admins · **Scope:** every section of the Settings screen · **Last reviewed:** 2026-12-27

**What this does** — The [Settings](README.md) screen holds the store-wide defaults and the lists a
store sets up once. Its groups are gathered into **nine sections**, in the order an owner works
through them: legal and tax first, then the store's basics, the catalog, prices, checkout, customers and partners,
AI, the connections to other systems, and last the technical housekeeping. This article walks all of
them, in the order they appear. Anything set here is the *default* — many of these can be overridden
per product, customer group or sales partner.

Open **Settings** in the CBX menu. Each section has a heading and one line saying what is in it;
below it, its groups are folded except **Currencies, Taxes and Salutations**. Click a group's heading
to open it, and press **Save** at the top after changing a setting. A link from another screen - the
dashboard's **Store setup** card, the **Settings** link above the quote list or the invitations -
opens its group and scrolls to it.

![The Settings screen with its sections folded](img/settings.webp)

**A feature that is switched off hides its settings.** Turn off sales partners, direct customers,
invoicing, reviews, the conversation journal, customers' AI assistants, the back-office assistant or
IP geolocation, and the settings that belong to it disappear, with a one-line note in their place.
Nothing is lost: what you set is kept and shows again when you switch the feature back on.

## Which section do I need?

| Section | Groups | What you decide there |
|---|---|---|
| [Legal and tax](#legal-and-tax) | The switches · Legal checkout · EU One-Stop Shop · VAT ID check · Invoicing · E-invoices · Data protection | Which legal and tax features your store uses, with what the law of your country asks; their settings. See [Turn legal and tax features on and off](../legal-and-tax/turn-legal-and-tax-features-on-and-off.md) |
| [Store basics](#store-basics) | Languages · Time zones · Address of your shop (Joomla) · Currencies, Taxes and Salutations · Countries and regions | The languages, currencies, taxes and countries of the store. Day one |
| [Configurator and catalog](#configurator-and-catalog) | Configurator · Custom Fields · Reviews · Materials lists | How the configurator pages navigate and what the summary shows; your own extra fields |
| [Quotes and prices](#quotes-and-prices) | Quotes · Quote and order pages | Automatic or manual pricing, quote validity (Quotes: Commerce) |
| [Checkout and payments](#checkout-and-payments) | Checkout · Payment Methods · Shipping · Dispatch · Invoicing · Classic checkout | How customers pay, how goods travel, whether invoices exist |
| [Customers and sales partners](#customers-and-sales-partners) | Direct customers · Sales partners · Customer Groups · Invitations · Website groups · Customer sign-in · Sign-in security | Who buys from you, on which terms, the customer groups that set prices and payment, the website groups, how people sign in (mostly Commerce) |
| [AI assistants](#ai-assistants) | AI providers · Translations · AI Configurator Assistant · Customers' AI Assistants · AI Backend Assistant | The three assistants and what they may do |
| [Connections and tracking](#connections-and-tracking) | Connectors · Structured Data and Google Analytics · IP Geolocation tracking | Other systems, search engines, analytics |
| [Licence and maintenance](#licence-and-maintenance) | Licence key · Maintenance · Analysis and Debugging | Rarely: your licence, data clean-up, debugging switches |

## Legal and tax

*What the law and your tax office ask of your store, and which of it you use.* On top: who the recommendations
are for (your country and your answers in the setup assistant) and the disclaimer. Below: one switch per feature,
with what the rules say for your country - *Required by law*, *Recommended*, *Your choice*, *Built in*. A feature
that needs another one sits under it and says so while the other is off. Turning off something the law requires
for your store asks you to confirm you checked with your adviser. Below the switches stand the settings of the
features that are on: the legal checkout and withdrawal, the One-Stop Shop, the VAT ID check, invoicing, e-invoices
and data protection. Details: [Turn legal and tax features on and off](../legal-and-tax/turn-legal-and-tax-features-on-and-off.md).

## Store basics

*Languages, time zones, currencies and taxes, and the countries you sell to.*

### Languages

The shop-wide language setup:

- **Active Languages** — the languages the store runs in. Every translatable field (titles,
  headings, answers) then shows one input per language. On WordPress the list has the languages of
  CBX Languages or WPML; tick a new one here to show it in the shop. See
  [Languages on WordPress](../getting-started/platform/languages-on-wordpress.md).
- **Default language** — the language that comes first in every form. Only its texts have to be filled in. Where a
  translation is missing, your shop shows this language. E-mails use it when the customer's language is not known.

### Time zones

- **Default time zone** — dates and times are shown in each reader's own time zone; this one is
  for whoever the store knows nothing better about. *Same as the website* follows the website's
  own setting. The whole order of precedence is in
  [Set the time zones](set-the-time-zones.md).

### Address of your shop

Only on Joomla. WordPress and Magento keep the address themselves.

- **Shop address** — your server sends some e-mails by itself, such as reminders. It does this with
  [scheduled jobs](../getting-started/schedule-the-recurring-scripts.md) (cron jobs), which run without anybody opening
  a page of your shop. Such a job cannot see which domain your shop runs on. Enter it here, for example
  `https://www.example.com`, and the links in these e-mails lead to your shop. If your shop is in a folder, add the
  folder: `https://www.example.com/shop`.

While the field is empty, CBX works the address out from the website in Store information and from your shop's visits, and
shows it under the field. Fill it in when that is not the right one, or when your shop can be opened under more than one
address. Change it when your shop moves to another domain, and on a copy of your shop. The
dashboard tells you when it differs from the address your shop runs on.

### Currencies, Taxes and Salutations

The one group that starts open. It holds three lists, used all over the store:

- **Currencies** — with **Make Default** and **Make Base**; see
  [Manage currencies](../commerce/manage-currencies.md).
- **Tax Classes** — see [Set up taxes](../commerce/set-up-taxes.md).
- **Salutations** — the forms of address offered in address forms, each with its gender.

## Configurator and catalog

*How the configurator behaves, and what your products, questions and answers carry.*

### Configurator

How configurator pages navigate and what they show.

| Setting | What it does |
|---|---|
| **Configurator for signed-in customers only** | A guest sees a note asking them to sign in instead of the configurator. Staff in the back office are never affected |
| **Show page navigation using tabs** | Page tabs above the questions |
| **Show page navigation with next and previous buttons** | Next/previous buttons below the questions |
| **Block continuing if selections are missing** | Disables next/finish while required questions are unanswered — overridable per product |
| **Show cart button only on last page** | Keeps the cart button off the intermediate pages |
| **Display conversion table** | A currency conversion table below the currency block |
| **Default Product Image** | Used in lists wherever a product has no image of its own. CBX ships a plain box that suits light and dark pages; upload a picture to use your own |
| **Show internal question names in backend** | Useful when several questions share a title |
| **Show internal answer names in backend** | The same, for answers |
| **Weight Unit** | The unit shown wherever weights appear |
| **Length unit** | The unit of every product size in the store, for shipping. Changing it does not convert sizes you already entered |

The two **internal names** switches only change the *back office*. Turn them on while building a
big configurator — telling three questions called "Colour" apart is much easier with their
internal names visible.

The group also contains two groups of their own: **Selection overview on configurator pages** - next - and **Links to a
configuration**, which says whether customers can share what they configured, and for how many days a short link works. See
[Let customers share a configuration](../products/links-to-a-configuration.md).

### Selection overview on configurator pages

A group inside **Configurator**: open Configurator first, then click this heading. It
controls how detailed the live **price summary** beside the configurator is — the running
breakdown the customer watches while choosing.

![The Selection overview section](img/settings-selection-overview.webp)

The section itself holds the settings that apply to both overviews:

| Setting | What it does |
|---|---|
| **Overview to show first** | Which of the two overviews leads, regular or recurring |
| **Show delivery option** | The delivery line in the summary |
| **Show payment option** | The payment line |
| **Show net in B2C mode** | Net amounts even in a gross-priced B2C store |

Below it, under the sub-headings **Regular Prices** and **Recurring Prices**, the same seven
switches are repeated, so a
subscription product can show its recurring breakdown at a different level of detail than its
one-off prices — see [charge recurring prices](../pricing/recurring-pricing.md):

| Setting | What it does |
|---|---|
| **Show overview** | The overview as a whole |
| **Show Prices** | Prices at all. **No** hides them everywhere in the store: in the overview, beside the answers, in the product list, on the product page and in the cart, which then shows no total |
| **Show Configurator Pages** | Group the lines by configurator page |
| **Expand Configurator Pages** | Whether those groups start open |
| **Show questions** | The question titles |
| **Show question prices** | A price per question, the price beside each answer and per selection in the cart. Needs **Show Prices**; the total stays visible without it |
| **Show taxes** | The tax lines |

Turn detail up while you're testing pricing, down for a cleaner storefront. Products can also
override the overview detail individually.

### Generated product images

For products whose visualization is a **Generated image**: the program, or your developer's renderer, that
makes an image or a 3D model of what the customer chose. Enter it here for all products; a product can have one of its own.
**Make an image** tries it, **Discard all kept images** has every image made again. See
[Show generated images and 3D models](../products/show-generated-images.md).

### Storefront pages

How the pages your customers see look and behave, beside the configurator's own settings above.

| Setting | What it does |
|---|---|
| **Colour scheme of the storefront** | The colours of the configurator, product lists, product pages, cart, checkout and order page. **Same as the website** (the default) follows the light or dark mode your website sets and is light where it sets none. **Light** and **Dark** stay that way whatever the website does. **Same as the visitor's device** follows the visitor's own setting, unless the website sets a mode itself |
| **Products per page in product lists** | How many products a list shows at first, and how many more each **Show more** adds. 12 unless you change it, from 4 to 96; a multiple of 12 fills the rows on every screen size. Not on Magento, which has its own lists |

### Custom Fields

CBX gives you spare fields on products, questions, assignments and answers. This group names
them — a field stays hidden until you give it a label here.

![The Custom Fields section](img/settings-custom-fields.webp)

| Slots | Where they appear |
|---|---|
| 6 product fields | The product form |
| 4 question fields + a translatable one | The question form |
| 4 assignment fields | Product-to-list assignments |
| 6 answer fields | The answer rows |

Label a field and it appears on that form; blank the label and it disappears again — the stored
values are kept either way. Templates read these to print your own data on the storefront.

### Reviews

Two settings: whether **customers may review products** at all, and the **email address** that is
notified when a new review arrives - shown only while reviews are on. The product-level switch on each product form overrides the
store-wide one, so you can allow reviews generally and suppress them on a single product.

Reviews you receive are moderated on the **Reviews** screen.

### Materials lists

Two settings for stores that keep [materials lists](../materials/README.md): the order status at
which the materials list is sent to the shop manager, and the status at which it is handed to the
ERP.

## Quotes and prices

*How quotes get their prices, and what the quote and order pages show.*

### Quotes

Shown while Commerce is switched on. The rules every new quote follows. Who prices the quotes that
wait for prices is chosen under **Permissions > Who handles what**, see
[Price quotes by hand](../orders/quotations-and-saved-carts.md#price-quotes-by-hand-manual-pricing).

| Setting | What it does |
|---|---|
| **Pricing of new quotes** | **Automatic pricing** - the customer sees the calculated prices at once - or **Manual pricing**: the quote arrives as a price request, without prices for the customer, until you set and release them on the quote. Customers who may not see prices always get their quotes that way. With **Manual pricing** the storefront shows those customers no prices at all and says "Prices on request" instead; they order through a quote only - see [Quotations and saved carts](../orders/quotations-and-saved-carts.md) |
| **A quote is valid for** | How many days a new quote can be accepted (1 to 3650). The date is printed on the quote; quotes that exist already keep theirs |

A sales partner can be set differently on its own record. The quote list shows both settings in
the line above it - see [Handle quotations and saved carts](../orders/quotations-and-saved-carts.md).

### Quote and order pages

A configured item can carry dozens of selections, and a quote with a few such items becomes a long
scroll. **Selections shown before 'Show all'** decides how many of an item's selections a page lists
before it folds the rest behind a **Show all 23 selections** button (it turns into **Show fewer**
once pressed). The default is **6**; **0** shows every selection everywhere.

It applies wherever an item's selections are listed on screen - the quote and order pages of the
customer area and the partner area, the quote in the back office, the cart's and the order's
**Details**, and the order history in the customer's account.

**Show the configuration code to customers** puts each item's [configuration code](../products/configuration-codes.md) under
its name: in the cart, on quote and order pages, on PDFs and in e-mails. It is off by default; you see the code on quotes
and orders either way.

- **E-mails** cannot unfold anything: the order overview in an order e-mail lists the same number
  and then says "and 17 more selections". The customer's copy links to the order page in their
  account; the store's own copy has no link.
- **PDF documents** - quotes, the quotation, the order slip and the invoice - are never shortened.
  They always list every selection.

## Checkout and payments

*Checkout, payment methods, shipping and invoices.*

### Checkout

The defaults every checkout starts from.

![The Checkout section](img/settings-checkout.webp)

| Setting | What it does |
|---|---|
| **Product List for continue shopping** | The product list customers return to from "continue shopping" links |
| **Default Customer Group** | The group a brand-new customer lands in |
| **Show gross prices to B2B customers too** | B2B customer groups see gross prices, tax included, like B2C groups - instead of net prices with the tax added on top |
| **Default Country** | The country assumed when detection fails or is unavailable |
| **Disable Shipping** | Turns shipping off across the system — checkout then has no shipping step |

### Payment methods, shipping, countries and regions

Three groups that hold lists instead of switches (**Countries and regions** sits under *Store basics*). They are set up once and rarely touched, so
they live here and not in the CBX menu. Open the group, then **Add** an entry or click one to
open it - the entry opens in a dialog over Settings, and closing it brings you back to the list:

![The Shipping section opened, with its three lists](img/settings-shipping.webp)

- **Payment Methods** — one list; while Commerce is switched on, a second list, **Payment
  providers**, sits below it. See [Set up payment methods](../commerce/set-up-payment-methods.md).
- **Shipping** — three lists: **Shippers**, **Zones** and **Shipping Methods**. See
  [Set up shipping](../commerce/set-up-shipping.md). Above them, **Offer delivery methods in the checkout** lets customers choose how
  their order is delivered. Live prices of carriers are set up under **Commerce → Carriers**: see
  [Show the prices of your carriers](../commerce/show-carriers-prices.md).
- **Countries and regions** — four lists: **Countries**, **States**, **Counties** and **Cities**, where
  place-specific tax rates are kept. See [Set up taxes](../commerce/set-up-taxes.md).

Each list has its own **Add**, **Remove** and **Copy** buttons; the longer ones also have
**Filters**. Nothing in these lists waits for the **Save** button of Settings - an entry is saved
in its own dialog.

These three groups do not exist on Magento-hosted stores, where Magento owns payment, shipping
and countries.

### Dispatch

- **Pack and ship orders in CBX** — on, the menu has **Commerce → Dispatch** with everything that is to be shipped. Switch it off if you ship outside CBX.
- **Text on the packing slip** — a few lines for the customer, in each language of the store.

See [Pack and ship orders](../orders/pack-and-ship.md).

### Invoicing

Controls whether and when invoices exist. With invoices off, the group shows the switch and a note; the rest is kept and shows again when you switch them on:

- **Invoices on/off**, and **when they generate** — automatically **when the order is paid**,
  automatically **after you release it** (clearance), or **manually** (you upload the PDF). This
  choice decides which invoice actions appear on each order.
- **Email delivery** — whether a released invoice is emailed to the customer automatically.
- **Invoice numbering** — the **prefix** and the **starting number** for your invoice series.
- **Payment term in days** — the due date an unpaid invoice names (0: payment on receipt).

The mode you pick here is exactly what [process an order](../orders/process-an-order.md) reacts
to when it shows (or hides) the invoice buttons. What the invoice itself says:
[issue invoices](../orders/issue-invoices.md).

### Classic checkout

What the classic checkout shows and asks for. These apply to the classic checkout only - the one
your store uses while Commerce is switched off. While Commerce is switched on, the group stays where
it is (you may go back), and its first line says the settings are not used because the new Commerce
checkout is switched on, with a link to the Commerce switch.

| Setting | What it does |
|---|---|
| **Show SKU in checkout record** | Shows product and option SKUs in checkout, notification emails and the order record |
| **Preselect newsletter opt-in** | Ticks the newsletter box for the customer on every form |
| **Show delivery address fields by default** | Expands the delivery address form; customers can choose "same as billing" to hide it |
| **Show recurring customer login** | Offers a login form on quotation-request and save-order forms |
| **Explicit agreement to terms** | Requires ticking the terms before an order can be placed |
| **Explicit agreement to refund policy** | Same, for the refund policy |

The two **explicit agreement** switches are the ones to check against your local consumer law
before going live.

## Customers and sales partners

*Who buys from you, how they get their accounts, and the customer groups that decide their prices and payment.*

### Direct customers

Shown while Commerce is switched on. Whether you sell to customers directly, and how a customer
who buys for themselves gets a company account - the account colleagues order with together.

| Setting | What it does |
|---|---|
| **Turn on direct customers** | The switch for direct customers. Set to **No** when you sell through sales partners only: nobody is offered a company account, the sign-in page no longer offers a customer account, and the group shows this switch and a note saying so. Customers with an account keep it, with their quotes and orders, and the settings below are kept |
| **Company accounts for direct customers** | **Open to everyone**: a customer sets it up in the customer area and uses it at once. **On request**: the customer fills in an application, it waits under **Commerce › Account requests**, and the company account exists once you approve it |

Who is told about a new company account request is set under **Permissions > Who handles what**.

The whole round is in
[Companies that buy for themselves](../commerce/companies-that-buy-for-themselves.md).

### Sales partners

Shown while Commerce is switched on. Whether your store works with sales partners - companies that
raise quotes and orders for customers of their own - and on which terms.

| Setting | What it does |
|---|---|
| **Turn on sales partners** | The switch for all of it. Set to **No**, customers cannot apply, the sales partner screens and the map are not shown, and the group shows this switch and a note saying so - and the partner settings in other groups hide too: **Website group for sales partners** (Website groups), the sales partners' second sign-in step (Sign-in security) and **AI agents for sales partners**. Partners, territories, their documents and the settings below are kept |
| **Commission** | What a partner earns of the net value of what it sells, at your prices - unless a product or the partner has a percentage of its own |
| **Share of the overage** | What a partner keeps of what it sells for above your price |
| **Partners need to name their customers** | Whether a partner's quote or order has to say who it is for |
| **Enable sales partner territories** | Lets you assign countries or single states to each partner, and switches the map on |
| **Send the welcome e-mail when a company is approved** | Set to **No**, you send it from the company's record when you want to |
| **Welcome e-mail** | Subject and text per language. Left empty, the text shown in grey is sent |
| **What the application asks for** | **Required**, **Optional** or **Not asked**, for each piece of company data |

Who is told about a new request is set under **Permissions > Who handles what**.

The whole round - requests, approval, commission, territories - is in
[Work with sales partners](../commerce/work-with-sales-partners.md).

### Customer Groups

One list, **Customer Groups** — your customer segments, each deciding how prices are shown, what
its customers may do, how they may pay and what volume discount they get. It sits with the
customers and sales partners because every customer and every partner's customer belongs to one.
See [Set up customer groups](../commerce/set-up-customer-groups.md). Not Commerce's: it shows
whether Commerce is on or off.

This list does not exist on Magento-hosted stores.

### Invitations

Shown while Commerce is switched on. **Invitation links are valid for** - how many days the link in an
invitation e-mail works. See [Invite people](../commerce/invite-a-sales-partners-employee-or-a-customer.md).

### Website groups

Shown while Commerce is switched on. The groups of your website that accounts are put into. Who decides
requests is chosen under **Permissions > Who handles what**.

| Setting | What it does |
|---|---|
| **Website group for approvers** | One group of your website, shown as a tree and searchable. People you name to decide requests or to price quotes are added to this group. It only decides who sees the menu items for that. |
| **Website group for sales partners** | The group of your website the people of your approved sales partners are put into |
| **Website group for direct customers** | The group every other customer account is put into |
| **Website group for company approvers** | The group the approvers and administrators of your customers' companies are put into |

Accounts are put into their group when they are created and when they sign in. These are groups
of your website, not customer groups - they show menu items and pages to a kind of account, and
set no prices. The group settings are there on Joomla and WordPress only.

The whole round - who decides, the **Approvals** page of your website, the groups - is in
[Decide approvals](../commerce/decide-approvals.md).

### Customer sign-in

One setting, **Sign-in page**: whether customers sign in on **ConfigBox's sign-in page** (which also
signs them in to the website, offers Log out to somebody signed in already and leads to becoming a
sales partner or opening a customer account) or on **the website's own**. Every page that asks for a
sign-in follows it - see [Choose where customers sign in](choose-the-sign-in-page.md).

### Sign-in security

Per kind of account - store staff, sales partners, company accounts, personal accounts - whether a
second sign-in step (an authenticator app or a passkey) is optional, suggested after signing in, or
required. See [Protect customer sign-ins](protect-customer-sign-ins.md).

## AI assistants

*The assistant on your configurator pages, your customers' own AI assistants, and the assistant in the back office.*

### AI providers

One API key per AI provider: Anthropic, OpenAI, Google Gemini, xAI, Mistral AI, DeepSeek,
Moonshot AI (Kimi) and MiniMax. Every assistant below uses the key of the provider whose model you
choose for it. Each field has a **Check key** button and a note on where that provider processes
your data. See [Choose your AI provider](../ai-assistant/choose-your-ai-provider.md).

![The AI providers group](img/ai-providers-keys.webp)

### Translations

**Provider and model for translations** is the model CBX translates your catalogue with when you add a language and let CBX
do the work. Leave it on the recommended one unless you have a reason. It needs the key of its provider, which bills it by
tokens. If your own AI agent translates, it uses its own model and this setting does not matter. See
[Add a language](add-a-language.md).

### AI Configurator Assistant

The chat advisor that helps visitors through the configurator. It needs the API key of its model's
provider, entered under **AI providers** at the top of this section, before the panel appears at all.
See [Choose your AI provider](../ai-assistant/choose-your-ai-provider.md).

![The AI Configurator Assistant section](img/settings-ai-assistant.webp)

| Setting | What it does |
|---|---|
| **Enable the chat advisor** | Shows the panel on configurator pages and on the cart |
| **Corner of the product advisor** | The corner of the page the advisor's button floats in: bottom right, bottom left, top right or top left. The window opens there too, until a visitor moves it. On phones the window always opens from the bottom |
| **Model** | *Provider · Model*. Smaller models are cheaper and faster; larger ones advise better |
| **Model for the journal analysis** | Used for the lessons and Insights reports, which run rarely; may be another provider than the chat's |
| **Persona** | Neutral advisor, sales agent, or technical consultant |
| **Greeting** | The panel's first message; empty means the default |
| **House rules for the assistant** | Your own instructions — shop facts, what to emphasise, what never to promise |
| **Assistant may add the configuration to the cart** | Off means it advises and selects, the visitor completes the purchase |
| **Assistant may navigate the configurator** | Lets it switch pages and scroll to a question |
| **Assistant may change the cart** | Lets it change a line's quantity, remove it, copy it or reopen it — the same things the cart's own buttons do. It always asks before removing |
| **Messages per visitor per hour** | A lid on API spend |
| **Keep the diagnostic journal** | Records conversations for the [Conversations](../ai-assistant/read-the-conversation-journal.md) |
| **Also write the journal to a log file** | Mirrors each turn into a log file as well; off by default |
| **Delete journalled conversations after (days)** | The journal stores what visitors typed — this is the retention limit |
| **Analyse finished conversations** | Lets the scheduled task write the lessons-learned review |
| **Route all recommendations through a supervisor** and **Supervisor** | One person who gets every new recommendation first and hands it out. See [Decide who acts on recommendations](../ai-assistant/decide-who-acts-on-recommendations.md) |
| **Who acts on what visitors ask for** | Per group (catalog & marketing, product owner, developers, the whole team) the user accounts that get its recommendations |
| **Who reviews what goes to the software vendor** | While vendor recommendations are not sent automatically: who reads and sends them. Nobody chosen: the supervisor. See [Review what goes to the software vendor](../ai-assistant/review-what-goes-to-the-software-vendor.md) |

The journal's own settings sit in a block **Conversation journal and recommendations**, and show only while **Keep the diagnostic journal** is on; the vendor relay's address and quotes in **Vendor recommendations** show only while the relay is on. The rest stays visible whichever assistant is on - the persona, greeting and rules serve the configurator assistant and the product finder alike, and the keys under **AI providers** serve every AI feature.

Two of these deserve a deliberate decision rather than a default. **An API key is a spending
credential** — anyone holding it can spend on your account. And **the journal stores what
visitors typed**, so the retention setting is a privacy decision, not just housekeeping.

### The other two assistant sections

- **Customers' AI Assistants (Agentic Storefront)** — whether customers may connect an AI
  assistant of their own to your store, and what it may do there. Behind the switch, in four
  blocks: *Who may connect, and what assistants may do*, *Activity and journal*, *Orders placed by
  AI agents* and *Agent platforms (ACP, UCP)*. Switched off, the group shows the switch and a note. While it is on, your
  shop also publishes [a small file that says so](../ai-assistant/let-your-customers-ai-assistants-shop.md#what-an-assistant-can-find-out-before-it-connects).
  At the end, and independent of the switch: *The assistant in the visitor's browser (experimental)*, off by default, with a field for
  [your trial tokens](../ai-assistant/let-your-customers-ai-assistants-shop.md#the-assistant-in-the-visitors-browser-experimental).
  See [Let customers use their own assistant](../ai-assistant/let-customers-use-their-own-assistant.md).
- **AI Backend Assistant** — the assistant that works with you in the back
  office: whether it is on, which model it uses, what it may change, whether your screen follows it
  and how many safety copies it keeps. Its settings show while it is on. See
  [Run your store with the AI Backend Assistant](../ai-assistant/run-your-store-with-the-backend-assistant.md).

## Connections and tracking

*Other systems you connect, search engines and analytics, and where your visitors come from.*

### Connectors

The setup for **payment and shipping connectors** — each connector contributes its own settings
here once it is enabled, so what you see depends on which connectors your store uses.

### Structured Data and Google Analytics

Two related jobs, SEO markup and ecommerce tracking.

| Setting | What it does |
|---|---|
| **Show Structured Data on Shop-Pages** | Emits product structured data for search engines |
| **Where should the system show product structured data** | Which pages carry it |
| **Use Google Analytics Ecommerce Tracking** | Ecommerce tracking with Google Analytics 4 |
| **Measurement ID** | The `G-` ID of your GA4 web stream (old `UA-` IDs no longer work) |
| **Measurement Protocol API secret** | Lets the store report a purchase from the server once it is paid; without it, only the browser reports |
| **Conversion tracking for offline payments** | When an offline payment (bank transfer, invoice) counts as a conversion |
| **Use Google Analytics Enhanced Ecommerce Tracking** | Purchases carry their product lines |

With **Wait for cookie consent** on (Data protection), nothing is sent to Google before the visitor agreed to
statistics in your cookie banner - see *Data protection (GDPR)* and, for your web developer,
`docs/customization/com_configbox_cookie_consent.md`.

### IP Geolocation tracking

Guesses from the IP address where a visitor is, so the store can preselect the country (with some services also state, city
and postal code). Choose the **Geolocation service** — MaxMind as a **database file on this server** or as a **web service**,
**IPinfo**, **IP2Location.io** or **Cloudflare** — and fill in the settings that appear for it. **Try it** looks an address up
before you save. How to get the account, key or file at each service:
[Locate visitors by IP address](locate-visitors-by-ip-address.md).

The service settings show while tracking is on. This only ever *preselects*; the customer can always change their country.

## Data protection

One group: whether Google Analytics, Google Maps and videos from other sites wait for the visitor's consent, the
address of your privacy policy, the proxies whose visitor address CBX may believe, how long log files and the staff
activity log are kept, and how many years orders stay untouched when a customer is anonymised. All of it is explained
in [Data protection (GDPR)](data-protection-gdpr.md).

## Licence and maintenance

*Your licence key, clean-up of old data, and tools for looking into problems.*

### Licence key

Your **Licence key**. If CBX starts
reporting licence problems after a domain change, this is the first place to look.

### Maintenance

How long CBX keeps data that never turned into an order.

![The Maintenance section](img/settings-maintenance.webp)

| Setting | What it does |
|---|---|
| **User Lifetime** | How long unregistered users without orders are kept |
| **Unordered Orders Lifetime** | How long abandoned (unordered) orders are kept |
| **Maintenance Intervals** | How often the cleanup runs |
| **Old Alias Lifetime** | How long old URL aliases still redirect — set this to your search engine's re-indexing interval, 28 days if unsure |

The first two are a housekeeping *and* a privacy control: they decide how long an abandoned cart
with a visitor's data survives.

### Analysis and Debugging

Asset loading and profiling. These are the switches to reach for when the storefront misbehaves
after a customization.

![The Analysis and Debugging section](img/settings-debugging.webp)

| Setting | What it does |
|---|---|
| **Enable profiling for selection XHR calls** | Times the calls the configurator makes on every selection |
| **Use minified CBX Javascript files** | Serve minified JS |
| **Use minified CBX Stylesheet files** | Serve minified CSS |
| **Use assets cache buster query string** | Appends a version to asset URLs so browsers pick changes up |
| **Loading method for requirejs** | How the script loader is attached to the page |

Turning the two **minified** switches off serves the readable sources — the usual first step when
a developer needs to debug the storefront. Turn them back on for production: minified assets are
what your customers should be downloading.

## Good to know

- Most Settings entries take effect immediately — change, reload the storefront, verify.
- Feature switches (shipping, invoicing, reviews, sales partners, AI) **hide whole areas** of the
  admin and storefront when off - and on this screen, the settings that belong to them, with a
  note in their place. What you set is kept. If a setting an article mentions is missing, check
  its switch first.
- On WordPress an extra **Wordpress URLs** group appears at the top of *Store basics*, holding the URL segments
  for the cart and account pages.
- **Looking for Countries, Shipping or Payment Methods in the menu?** They were menu entries of
  their own in earlier versions. They are groups of this screen now - the countries in
  **Countries and regions**.
- **Looking for the sales partner settings, or the settings above the quote list?** Both are
  groups of this screen now: **Sales partners** and **Quotes**.
- **Every setting sits in a group.** The groups are the only level that folds; nothing stands
  loose between or after them.
- While Commerce is switched off, **Quotes**, **Direct customers**, **Sales partners**,
  **Invitations** and **Website groups** are not shown; the sections *Quotes and prices* and *Customers
  and sales partners* say so, with a link to switch Commerce on.
- Two related screens sit beside Settings: [Store Information](keep-store-information-current.md)
  (your company identity on documents) and [Customer Fields](tailor-the-customer-fields.md)
  (which personal data each flow collects).
