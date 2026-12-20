---
sidebar_position: 6
sidebar_label: Handle quotations and saved carts
description: The two non-purchase flows — Request Quote and Save Cart — where they land in Orders, and the quotes of Commerce.
---

# Handle quotations and saved carts

> **Audience:** store admins, back-office staff · **Scope:** the quotation and saved-cart flows; quotes and orders in Commerce; pricing quotes by hand · **Last reviewed:** 2026-12-17

**What this does** — Not every configured cart is a purchase. CBX gives customers two
non-buying exits from the cart — **Request Quote** and **Save Cart** — and both land in the same
**Orders** list as real orders, with their own statuses, so you can follow them up.

## The two flows, from the storefront

Besides **Checkout**, the cart's summary offers **Request a quote** and **Save cart for later**
(the buttons behind **Request Quote** and **Save Cart**):

- **Save cart for later** — saving takes an account. Somebody without one gives their e-mail address and name (the
  fields and which of them are required: **Customer Fields**, column for Save Order), and CBX makes the account,
  signs them in and e-mails them a link to choose a password. An address that has an account signs in right there.
  What is saved is a copy: it stays as it was when the cart changes. With Commerce on it is under **Saved carts** in the
  customer area or the partner area, with **Open in cart** and **Remove**; with Commerce off under **Order History** with
  status **Saved**. Opened, it gets today's prices and rules, and the customer is told which products can't be
  ordered any more.
- **Request a quote** — opens the **Get a quotation** address form; after **Get Quote** the customer
  reaches a "Thank you, your quotation is ready to download" page with a **Download** button. The
  request arrives in **Orders** with status **Quotation requested**, and becomes **Quotation
  sent** once you issue the quote.

Neither is a purchase: no payment is taken, and nothing ships until the customer comes back and
checks out (or you convert the quote).

### When the prices are hidden

A customer group without price display, or a product that does not show its prices: such a cart cannot be checked
out, and its quotation is never sent automatically. With Commerce off:

1. The customer reads "We will process your request and get back to you." - no download, no amount, also in
   their account. The request waits in **Orders** as **Quotation requested**.
2. Open it with **Display** and look at the price. It is the calculated one, and the quotation prints it.
3. Set the status to **Quotation sent**. From then on the customer sees the price in their account and can
   check out from there. The PDF goes out with your notification for that status, where the group has **Quote
   PDF attachment in notification**. A customer without an account has only that e-mail, so set the
   notification up if you take requests from guests.

The classic quotation has no field for another price. To quote one of your own, switch Commerce on: its quotes
are priced by hand (below), and with Commerce on the cart of such a customer leads there by itself.

With Commerce switched to **live** (Settings, Commerce switch) the cart leads to Commerce only: its own
**Checkout** and **Request a quote** stand in place of the classic ones, each only where the customer group
allows it, with **Save cart for later** and, for visitors, **Sign in** below. Nobody needs an account to order or to ask
for a quote; CBX makes one on the way. With the switch on **eval** the cart shows the classic buttons first and Commerce's
as **New checkout (preview)** and **New quote request (preview)**, unless you chose **Offer only the Commerce 2
button** on the same screen.

## Finding them in the back office

Open **Orders** in the CBX menu. Quotations and saved carts sit in the same list as orders:

![The Orders list showing Saved and Quotation-sent rows](img/quotations-saved-carts.jpeg)

The list shows **ID**, **Order** (its **Display** link), **Customer**, **Status** and **Time
Created**. The row of buttons above it says what you are looking at:

| Button | Shows |
|---|---|
| **Everything** | Every record, also carts nobody has ordered yet (**Not ordered**, **In Checkout**) |
| **Quotations** | **Quotation requested** and **Quotation sent** |
| **Saved carts** | **Saved** |
| **Orders** | All the others: from **Ordered** and **Awaiting payment** to **Shipped**, **Cancelled** and **Refunded** |

**Filters** narrows that further: enter a **Customer** (name, company or e-mail), **Date from**, **Date
until** or a **Status** and press **Filter**. **Status** offers only the statuses of the button you
chose. Your choice stays until you change it or press **Reset**. Here, customer "Demo Alex" has a
**Saved** cart and a **Quotation sent**.

## Following up

- **A quotation:** open it with **Display**, review what was configured, and issue the quote —
  the flow produces a **quotation PDF** (not an invoice). Sending it moves the status to
  **Quotation sent**; if the customer accepts, they proceed to a normal order.
- **A saved cart:** it's the customer's to resume from their account — you mostly leave it be, but
  it's visible here so you can see demand that hasn't converted yet.

## Quotes and orders in Commerce

A store that has Commerce switched on keeps quotes as records of their own, under
**Commerce › Quotes**, and the orders that come out of them under **Commerce › Orders**. Customers,
the employees of a sales partner and the members of a company account raise them on the
storefront.

![The Quotes list of Commerce](img/commerce-quotes.jpeg)

**The line above the list** says how new quotes are handled, and - while quotes wait for you -
how many are **waiting for prices**. The two settings behind it apply to every new quote and are
changed in **Settings**, section **Quotes**; the **Settings** button beside the line opens that
section:

| Setting | What it does |
|---|---|
| **Pricing of new quotes** | **Automatic pricing** (the customer sees the calculated prices at once), or **Manual pricing**: the quote then arrives as a price request, without prices for the customer, until you set and release them |
| **A quote is valid for** | How many days a new quote stands (1 to 3650). Quotes that exist already keep their date |

**What customers see with "Manual pricing".** A sales partner can have its own setting (on the
partner's record, **Pricing**); otherwise the store's applies - and guests always go by the
store's. Where quotes have manual pricing, the storefront shows **no prices at all** to those
customers: not on the product list, not on the product page, not in the configurator (no total, no
answer prices, no tax lines), not in the cart and not in the mini cart. Where the price would be it
says **"Prices on request – you receive them with your quote."** The prices are not only hidden -
the pages, the product data in them and the search engine data (JSON-LD) carry none, and the AI
assistant and connected AI agents get none either.

They order through a quote: the cart has no **Checkout** and no classic quotation request, only
Commerce's **Request a quote**, and a sales partner's employee gets **Add to a quote** in the configurator but
no **Add to cart**. Once you have released the prices on a quote, the customer sees them there - in
the quote, its PDF and the e-mail - and can accept it. A customer group that may not see prices
(**Customer groups**, **Enable price display in configurator and cart**) keeps showing nothing in the shop; only the cart has the note, as it offers the quote in place of the checkout.

Whether a sales partner has to name the customer on a quote is a sales partner setting:
**Settings**, section **Sales partners**, **Partners need to name their customers** - see
[Work with sales partners](../commerce/work-with-sales-partners.md).

**The list** shows **Quote no.**, **Raised by**, **Customer**, **Status**, **Pricing**, **Prices**
(when they were asked for, when and by whom they were released), **Net total**, **Gross total** and
**Created**. In a narrow window **Pricing** and **Created** step back. Click a quote number to open the
quote.

**The quote** opens with a summary and, below it, the form:

![A quote raised by a sales partner, with what the partner earns](img/commerce-quote.jpeg)

- The summary names who it was **Raised by** - for a sales partner's employee, the partner
  company is named with them - and the **Customer**. Where a partner chose not to say, it reads
  **Not disclosed by the sales partner**. **Open PDF** shows the quote document.
- Below the lines are **Net total**, the tax per rate and **Total**.
- **Where a sales partner raised the quote**, its **Commission** and **Overage share** stand beside
  them, with the sum, **The sales partner earns**. If the partner entered its own price to its
  customer, **Its customer pays, net** shows that price. The overage is what the partner sells
  for above your price.
- A quote marked **Price requested** has one **Unit price, net** field per line, filled with
  what the product calculates. Change any of them, set **Valid until**, and press **Release
  prices to the customer**. The customer sees no prices before that. On any other open quote the button is
  **Save prices**, and the customer sees the change at once. Either is separate from the form's
  **Save**, which keeps the fields below. You can also return or
  decline it - see [Price quotes by hand](#price-quotes-by-hand-manual-pricing).
- The form has three sections: **The quote** (number, who raised it, customer, status, validity,
  how it got its prices, the buyer's **Customer reference**, **Cost centre** and note),
  **Addresses** (billing and shipping address) and **Amounts** (currency, totals and discount).

**An order** in **Commerce › Orders** is built the same way, with the sections **The order**,
**Addresses** and **Amounts**. Above the form are its totals with the tax per rate; an order that came
through a sales partner also names the **Sales partner** there, with its **Commission**, its **Overage
share**, what **The sales partner earns** and - if the partner set one - what **Its customer pays, net**.

What a partner earns is worked out from the percentages you set - see
[Work with sales partners](../commerce/work-with-sales-partners.md).

## Price quotes by hand (manual pricing)

A quote gets its prices by **Automatic pricing** - the customer sees them at once - or by **Manual
pricing**: the quote arrives as **Price requested**, without prices for the customer, and somebody
of yours sets them. Once released, the quote is **Awaiting acceptance**. The store-wide choice is the
setting **Pricing of new quotes** (Settings, section **Quotes and prices**, group **Quotes**).

### Who prices, and who is told

- **The permission "Price quotes"** decides who may price. On Joomla it is under **System › Global
  Configuration › ConfigBox › Permissions**. Install and upgrade give it to the website group
  **Quote pricing** (under Registered), to **Store staff** and to **Regional sales managers**.
  Super Users always hold it. Put the people who price on the website into **Quote pricing**.
- **Regional sales managers** price only their own sales partners' quotes, and only while
  **Settings › Sales partners › Regional sales managers may › Release the prices of quotes** is on.
  They never see quotes of direct customers.
- **Settings › Quotes › Who prices requested quotes** decides who gets the e-mail:

  | Choice | Who is told |
  |---|---|
  | **The sales partner's regional sales manager - else the people chosen below** | The manager of the partner that raised the quote. Without a partner, without a manager, or when the manager may not price quotes: the people chosen below |
  | **The people chosen below** | Always the people under **People who price quotes** |

- **People who price quotes** offers only accounts that hold **Price quotes**.
- **Website group for quote pricing** (same section) is the group that holds the permission.

Each person told gets **one e-mail per quote**, in their own language and time zone: the quote
number, the customer, the sales partner and its code, the regional sales manager, the lines and
when prices were asked for, and a button **Set the prices**. It opens the quote on your website -
after the sign-in if needed. Several people may be told; **whoever answers first decides**. After
the customer amends a returned quote, the e-mail goes out again.

### The Quotes page on your website

A page for the people who price, so they need no back office. **Dashboard › Store setup › Create
the missing menu items** adds it as **Quotes**, with the access level **Quote pricing**; by hand it
is a menu item of the type **ConfigBox › Quotes (pricing)**.

- **The list** shows all quotes - automatic and manual pricing - with **Quote**, **Status**,
  **Pricing**, **Customer**, **Sales partner** (with its code), **Regional sales manager**,
  **Requested**, **Released** (and by whom) and **Net**. Filter by **Pricing**, **From** (sales
  partners, direct customers or both), **Status**, **Customer or company**, **Sales partner**,
  **Regional sales manager**, **Released by**, **Partner country**, the requested and released
  dates, the net amount, or search for a quote number or partner code. **Price requested only**
  and **Past their validity only** narrow it further.
- **A quote** shows who it is for and from (customer, sales partner, manager, pricing group,
  commission and overage), all its dates in your time zone, the buyer's note, the lines with the
  calculated and the quoted unit price and the tax per rate. For a partner quote there are two PDF
  buttons: **PDF for the end customer** and **PDF for the sales partner**.
- While it waits: set a **Unit price, net** per line and **Valid until**, then **Release prices to
  the customer** - the same as in the back office. Prices cannot be changed here after the
  release.

### Return for changes, or decline

When a request cannot be priced as it is, answer it without prices - on the website's **Quotes**
page, on the quote in **Commerce › Quotes** (**Or answer without prices**) or on the **Approvals**
page:

1. Write a **Message to the customer** - what the problem is. It is required.
2. Press **Return for changes** or **Decline**.

| Answer | Status | What the customer can do |
|---|---|---|
| **Return for changes** | **Returned for changes** | **Amend** the quote and ask for prices again. It keeps its number and gets the next revision; earlier revisions stay visible to you and to them |
| **Decline** | **Declined** - final | Only **Copy into a new quote**, which starts a new request |

The customer gets your message by e-mail, with a button to the quote, and sees it on the quote.

### The internal note

Every quote has an **Internal note** - on the quote in **Commerce › Quotes** and on the website's
pricing page. It shows when and by whom it was last changed. It is for your store only: the
customer and the sales partner never see it - not on their pages, not in a PDF, an e-mail or a
webhook - and it is not copied to the order.

### Filter the Quotes list

**Commerce › Quotes** has one panel for all its filters, **Filter quotes**: those of the website's list
(pricing, from, status, customer, partner, manager, released by, partner country, dates, amount,
quote number or partner code, waiting only, past validity only) and the buyer's **Customer
reference** and **Cost centre**. Click its head to open it, press **Show quotes** to apply. The head says
how many filters are active. They stay while you page and sort, until you press **Reset**. A quote shows a badge **Sales partner quote** or **Direct
customer quote**.

## Good to know

- These share the [order status lifecycle](README.md); a status change can fire its
  **notification** email, same as for orders — see [set up the order emails](set-up-order-emails.md).
- The everyday order routine — reading positions, driving status, invoices, manufacturing slips —
  is in [process an order](process-an-order.md); this article is only the non-purchase side.
- Abandoned quotations of visitors without an account are cleaned up automatically after the lifetime set
  in **Settings → Maintenance**; give real prospects an account so their records persist.
