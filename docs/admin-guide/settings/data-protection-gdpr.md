---
sidebar_position: 9
sidebar_label: Data protection (GDPR)
description: The data protection laws of the EU, the UK, Switzerland, Canada and the US side by side, what CBX keeps about your customers and visitors, for how long, who else receives it, and how to answer a request for a copy of someone's data or for its deletion.
---

# Data protection (GDPR) - and around the world

> **Audience:** store admins · **Scope:** Settings > Data protection, the customer screens, Staff activity, the
> customer's Account page · **Last reviewed:** 2026-12-21

> **Best effort, not legal or tax advice.** We researched these rules carefully and keep them up to date as well as we
> can. Still, laws differ from country to country, they change, and only you know your business. Nothing in CBX is
> legal or tax advice, and CBCRV LLC, the licensor of CBX, takes no responsibility for whether your store meets the law.
> Please have your setup checked by your own lawyer or tax adviser.
>
> **Rules last checked:** 21 December 2026 · [Why we say this](../legal-and-tax/README.md#why-we-say-this)

**What this is** — A guide to the personal data your store keeps, and the tools CBX gives you for the duties the
EU's General Data Protection Regulation (GDPR) and similar laws (UK GDPR, Switzerland's FADP, Canada's PIPEDA,
California's CCPA) set: telling people what you keep, giving them a copy, deleting it when they ask, and knowing who
in your team looked at it.

## Around the world: which law, which tools

Which texts your privacy policy needs, how long you must keep orders and whether you need a consent banner depends on
your country and your customers'. The texts on this page are neutral building blocks to adapt. The table shows the
laws CBX's tools were built for; the rights in it are what customers can ask of you.

| Where | Law | Customers' main rights | Cookies and tracking | What CBX gives you |
|---|---|---|---|---|
| **EU / EEA** | GDPR (Regulation 2016/679); ePrivacy Directive; Germany § 25 TDDDG | access, copy (portability), correction, erasure, objection; answer within one month | consent before non-essential cookies and other sites' content | all tools below; **Wait for cookie consent** required with analytics, maps or videos |
| **United Kingdom** | UK GDPR, Data Protection Act 2018, PECR | as under the GDPR | consent before non-essential cookies | the same |
| **Switzerland** | Federal Act on Data Protection (FADP), since 1 September 2023 | access, correction, deletion, copy | less strict; consent where profiling is high-risk *(to be checked by an adviser)* | the same; consent recommended if you serve EU visitors |
| **Canada** | PIPEDA (federal); Québec's Law 25 | access, correction; Québec: also deletion and portability | Québec: tracking that can identify or profile a person off by default | the tools; **Wait for cookie consent** recommended for Québec customers *(to be checked by an adviser)* |
| **United States** | state laws: California CCPA/CPRA and about twenty others | know, delete, correct; opt out of the "sale" or "sharing" of personal data | no general consent duty | the tools for access and deletion; **no "Do not sell or share" link** - CBX does not sell or share data; if your website's tools do, the link is your website's |

**Switches in Settings › Legal and tax:** **Wait for cookie consent**, **Record who opens customer data** and **Ask
before the AI chat** - each with what the law of your country says about it. The data protection tools themselves are
built in: they do nothing by themselves and are needed to answer a request almost anywhere. More:
[Which legal and tax features your store needs](../legal-and-tax/README.md).

**The AI assistant and the EU AI Act.** Visitors must be told they talk to an AI (Regulation 2024/1689, Art. 50,
applying from 2 August 2026). CBX's chat always shows that notice; **Ask before the AI chat** adds an "I agree" click,
which some data protection officers want - optional. Settings › AI warns when the chosen model is processed outside
the EU and EEA, which needs a transfer basis under the GDPR (for example the EU-US Data Privacy Framework or standard
contractual clauses) *(to be checked by an adviser)*.

## The settings

**Settings > Data protection** holds everything in one place:

| Setting | What it does | Default |
|---|---|---|
| Ask for consent before tracking and other sites' content | Google Analytics, Google Maps and videos from other sites wait until the visitor agreed in your cookie banner. See [Cookie consent](../../customization/com_configbox_cookie_consent.md) for connecting your banner. | on for new stores, off for stores that existed before |
| Privacy policy page | The address of your privacy policy. The AI assistant's notice and the customer's Account page link to it. | empty (the store's own page, if it has one) |
| Trusted proxies | The addresses of your load balancer or CDN - on Magento also Varnish, when it serves the pages. Only behind one of these does CBX believe the visitor's address a proxy passes on; otherwise a visitor could pretend to come from anywhere. | empty |
| Keep log files for (days) / Largest log file (MB) | Log files can contain addresses and e-mail addresses. A full file is put aside and removed after the days given. | 90 days, 20 MB |
| Record staff activity / Keep staff activity for (days) | Who in your team opened, changed, downloaded or anonymised a customer's data. 0 keeps the entries. | on, 0 |
| Keep orders for (years) | Orders within this period stay as they are when you anonymise a customer, because tax law makes you keep them. | 10 years |

**Nothing is deleted automatically.** Customer records, quotes, orders and conversations stay until you act on a
request. The only things CBX removes on its own are technical: put-aside log files, expired sign-in links, guest
carts that were never ordered, and AI agent activity older than its retention setting (Settings > AI).

## What CBX keeps, and where

| Area | What | Where you see it | How long |
|---|---|---|---|
| Customer record | Name, e-mail, phone, billing and delivery address, company, VAT number, language, your own customer fields | Customers (classic) / Commerce > Customers | until anonymised |
| Commerce customer and addresses | Name, e-mail, phone, VAT number, address book | Commerce > Customers | until anonymised |
| Quotes | The addresses at the time of the quote, the customer's reference, messages | Commerce > Quotes | until anonymised |
| Orders and invoices | The addresses at the time of the order, the items, prices and tax, the invoice | Commerce > Orders, Orders (classic) | the statutory retention period (see above) |
| Carts and saved carts | The configured products, uploaded files | the customer's Account page | guest carts: until cleaned up; saved carts: until anonymised |
| Uploaded files | Files a customer uploaded in the configurator | with the cart, quote or order | as the cart, quote or order |
| Conversations with the AI assistant | The visitor's messages and the replies, if the assistant is on; not what is said in the checkout and on the quote request | AI Assistant > Conversations | the assistant's retention setting |
| AI agent activity | What an AI agent did for a customer | AI Assistant > Agent activity | Settings > AI (default 90 days) |
| Accepted terms and consent | When the customer accepted which version of your terms, the withdrawals they declared (with their message), each change of their newsletter consent | the order page in the back office | kept as proof; the withdrawal message goes when anonymised |
| Sign-in data | Second-step factors, passkeys, sign-in links, connected AI agents | the customer's Account page | until removed or anonymised |
| Session | The ConfigBox session (cart, choices, sign-in) | - | ends 24 hours after the last visit |
| Log files | Requests, errors, payment messages; may contain addresses | the server's log folder | Settings > Data protection |
| Staff activity | Who in your team opened what, by record number only | Settings menu > Staff activity | Settings > Data protection |

The website itself (Joomla, WordPress, Magento, or your Laravel or Symfony application) keeps the website account -
user name, e-mail, password - and its own logs. Its own privacy tools cover those; in an application of your own
that is what your developer built for it.

## Cookies and browser storage

CBX sets two cookies, both needed for the shop to work, so they need no consent:

| Cookie | What for | Lifetime |
|---|---|---|
| `cb_` followed by 32 characters | The ConfigBox session: the cart, the configurator's choices, the sign-in. Sent over HTTPS only, cannot be read by scripts. | 24 hours after the last visit, renewed while the visitor is active |
| `cbx_tz` | The browser's time zone, so dates and times show in the visitor's zone | 1 year |

In the browser's storage (no cookies, nothing sent to the server) CBX remembers screen preferences such as the
assistant's layout, the visitor's agreement to the assistant's note, and their consent choice for the current tab.
None of this identifies the visitor.

Other sites only come into play when you switch them on: Google Analytics (with your Measurement ID), Google Maps
(dealer locator with the Google provider) and videos from YouTube or Vimeo in product media. With **Ask for consent**
on, none of them is contacted before the visitor agreed in your banner; until then a "Load map" or play button stands
in their place. Your cookie banner lists their cookies.

## Who else receives data (sub-processors)

List those you use in your privacy policy and your record of processing. CBX only sends data to them when you have
set them up:

| Service | When | What it receives |
|---|---|---|
| AI provider (the one you chose in Settings > AI) | the AI assistant, back-office AI | the visitor's messages and the product data; no prices where prices are hidden. In the checkout and on the quote request also the contact and address details a visitor writes to the assistant, and their saved addresses by name and city (Settings > AI, *Assistant may help in the checkout*). Settings > AI warns when the chosen model is processed outside the EU and EEA. The chat tells visitors they are talking to an AI and links your privacy policy; Settings > AI can make them agree first. |
| Payment providers (those you switched on) | at checkout | the order total, and the customer's name, e-mail and address as far as the provider requires them |
| Google Analytics | with a Measurement ID and API secret | an anonymous client id and the order totals; with consent required, only for visitors who agreed |
| Google Maps | dealer locator with the Google provider | the visitor's address (IP) when the map loads; with consent required, only after "Load map" |
| Geolocation service (MaxMind web service, IPinfo or IP2Location.io) | Settings > IP Geolocation tracking, with one of the web services | the visitor's address (IP), once per visit; nothing with the database file or Cloudflare ([choose a service](locate-visitors-by-ip-address.md)) |
| VAT number check (the EU's VIES service) | when a customer enters a VAT number | the VAT number |
| ConfigBox licence server | once a day | the site's address and the licence key; no customer data |
| CBX Insights Hub | only with the vendor relay switched on (Settings > AI) | product wishes distilled from visitors' conversations, with short quotes of what visitors wrote |
| Your e-mail server | every mail | the recipient's address and the mail |

## Answering a request

### "Send me my data" (right of access, data portability)

A **signed-in customer** downloads it themselves: **Account > Account security > Your data > Download my data** (where your website has no second sign-in step or passkeys, the link is called **Your account**). It
gives a ZIP file with a `data.json` (every area above that holds something about them) and a `files` folder with the
files they uploaded. Three downloads an hour at most.

For anybody else - a request by e-mail, a guest who ordered once - open the person in **Commerce > Customers** (or
**Customers** in the classic checkout) and press **Download all data** in the **Data protection** card at the bottom.
Check who is asking before you send it.

### "Delete my data" (right to erasure)

1. Check who is asking - the request should come from the address you have on file, or be confirmed through it.
2. Open the person in **Commerce > Customers** and look at the **Data protection** card: it lists what is kept in each
   area.
3. Open **Anonymise on a deletion request**, enter the reference of the request (a ticket number, the date of the
   mail), tick the confirmation and press **Anonymise**.

What happens:

- Names, e-mail addresses, phone numbers, street addresses and VAT numbers are overwritten in the customer record, the
  Commerce customer, the address book and the quotes. The country stays, so your statistics by country still add up.
- Carts, saved carts, uploaded files (except those of orders you keep), conversations with the AI assistant and sign-in
  data are deleted. AI agent activity keeps the action but loses who it was for.
- What the customer accepted (terms, newsletter consent) stays as your proof - it holds no name or address; a
  withdrawal keeps its date but loses the customer's message and e-mail address.
- **Orders within the retention period stay as they are**, invoices included: tax law makes you keep them. They
  keep the customer's name and addresses until then. The card says how many were kept. Orders older than the period are anonymised like the rest.
- The request is recorded with its date, who answered it, the reference and what was done - without any personal
  data, so you can prove later that you answered.

Anonymising cannot be undone. Download the data first if you may need it for something the law allows you to keep it
for (a dispute, for instance).

**The website account** stays - delete it in the website's user management. On **Joomla** you can also handle the
whole request in Joomla's own **Users > Privacy > Requests**: the ConfigBox privacy plugin adds the store's data to an
export and anonymises it with a removal request. When you delete a Joomla user, CBX tells you what it still keeps about
them and links to the customer screen, where you can anonymise it.

On **Magento**, deleting a customer in **Customers > All Customers** removes CBX's customer record with it and nothing
else; the message after the deletion tells you what CBX still keeps and links to the customer screen, where you can
anonymise it. Magento itself has no request handling for erasure; if you use an extension for that, its erasure step is
where a developer calls CBX's anonymising (see [Privacy tools](../../customization/com_configbox_privacy_tools.md)).

## Staff activity

**Settings menu > Staff activity** lists who in your team opened, saved, deleted or downloaded a customer, a company,
an order or a quote, who downloaded all data of a person, and who anonymised one - with the date, by record number. Filter by
person, action or kind of record. The list itself holds no customer data.

## Record of processing - a template

The GDPR asks most businesses to keep a record of processing (Art. 30). Adapt this for the shop:

| | |
|---|---|
| Purpose | Selling configurable products; quotes, orders, delivery, invoicing; customer accounts; product advice through the AI assistant (if used) |
| Legal basis | Contract (Art. 6(1)(b)); legal obligation for invoices and orders (Art. 6(1)(c)); legitimate interest for logs and staff activity (Art. 6(1)(f)); consent for analytics and other sites' content (Art. 6(1)(a)) |
| Categories of people | Customers, prospective customers, contacts at customer companies, sales partners |
| Categories of data | Identity and contact data, addresses, VAT numbers, order and payment data, uploaded files, messages to the assistant, technical data (IP address in logs) |
| Recipients | See "Who else receives data" |
| Transfers outside the EU | Depending on the AI provider and payment provider chosen |
| Retention | Orders and invoices: the statutory period; everything else until a deletion request; logs: Settings > Data protection |
| Security | HTTPS, encrypted secrets, two-step sign-in for customers and staff, staff activity log, back-office permissions |

## Privacy policy building blocks

Neutral texts to adapt - they describe what the software does, not your business:

> **Customer account and orders.** When you create an account, ask for a quote or place an order, we store your name,
> e-mail address, phone number, addresses, VAT number (if given) and the products you configured, to process the quote
> or order and to provide your account. We keep orders and invoices for the period tax law requires.

> **Product configurator.** While you configure a product, a session cookie remembers your choices and your cart. It
> is necessary for the shop to work and expires 24 hours after your last visit.

> **AI product advisor.** If you use the product advisor, your messages are sent to our AI provider [name, country] to
> generate the replies. Please do not enter personal data you do not want to share. We keep the conversations for
> [period] to improve our advice.

> **Your rights.** You can download a copy of your data in your account (Account security, or Your account). To have your data
> deleted, contact us at [address]; we anonymise everything we are not required to keep.

## For developers

The tools are open to a store's customization: your own data areas in the export and the anonymisation, events before
and after, the card's template parts, more back-office screens in the staff activity log. See
[Privacy tools](../../customization/com_configbox_privacy_tools.md).
