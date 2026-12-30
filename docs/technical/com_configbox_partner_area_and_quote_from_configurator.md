# The partner area's addresses, and a quote straight from the configurator

How the storefront's partner area is addressed, and how a finished configuration becomes a line of
a quote without going through the cart page. For the admin's view see the guide's
`admin-guide/commerce/work-with-sales-partners.md`. Source references are point-in-time (component
**3.8.x**, December 2026); verify against the code.

## The pieces

| Piece | Where |
|---|---|
| Area controller, routing, the two configurator endpoints | `src/Customer/Controllers/Commerce2PartnerController.php` |
| Links, Back, the product-list setting, who may do what | `helpers/commerce2partner.php` (`ConfigboxCommerce2Partner`) |
| Route parsing for the area | `router.php` (`ConfigboxParseRoute`, the `SEGMENT_AREA` branch) |
| Line freezing | `helpers/commerce2freeze.php` (`Commerce2FreezeService`) |
| Quote rules | `helpers/commerce2quote.php` (`Commerce2QuoteService`) |
| The dialog | `views/commerce2partner/tmpl/quotedialog.php` with its parts `quotedialog_customer.php` and `quotedialog_reference.php` (each loaded with `renderView()`), `assets/javascript/commerce2quotedialog.js` |
| The buttons | `views/configuratorpage/tmpl/{default,navigation}.php`, `views/blockpricing/tmpl/default.php` |

## Addresses

Everything in the area has an address below the area's menu item (or below the word `partner-area`
where there is none):

| Address | What it is |
|---|---|
| `…/partner-area` | overview |
| `…/partner-area/quotes`, `/orders`, `/customers`, `/company`, `/activity`, `/ai-agents`, `/security` | the tabs (`ai-agents` while customers' AI agents are on, `security` where account security is available - [Account security](com_configbox_account_security.md)) |
| `…/partner-area/customers/12`, `/customers/new` | the customer form, for one customer or empty |
| `…/partner-area/customers/save`, `…/partner-area/apply` | form targets (POST only) |
| `…/partner-area/quotes/12` | a quote; `/pdf`, `/customer-pdf` the documents; `/accept`, `/prices`, `/approval`, `/details`, `/amend`, `/copy` what can be done with it (POST only; `DOCUMENT_ACTS`) |
| `…/partner-area/orders/7`, `/orders/7/pdf` | an order and its document |

The table shows the English words. **The words a visitor reads are the language's own**
(`/de/partnerbereich/angebote/12/pdf`); the menu item's own alias is the site's.

### The word map

`ConfigboxCommerce2Partner::PATH_WORDS` (`helpers/commerce2partner.php`) is the one map of these
words, for every platform: Joomla's router reads it today, and the WordPress and Magento adapters
are to read the same methods rather than keep words of their own.

One row per language (the row key in `PATH_WORDS`), one column per logical name; `pdf` is `pdf` everywhere. Generated from the map - when you add a row, regenerate the table.

| Row | `area` | `request` | `quotes` | `orders` | `customers` | `company` | `new` | `customer-pdf` | `customer-area` |
|---|---|---|---|---|---|---|---|---|---|
| `en` English | partner-area | partner-account-request | quotes | orders | customers | company | new | customer-pdf | customer-area |
| `cs` Czech | partnerska-zona | stante-se-partnerem | nabidky | objednavky | zakaznici | firma | nova | pdf-zakaznika | zakaznicka-zona |
| `da` Danish | partneromraade | bliv-partner | tilbud | ordrer | kunder | virksomhed | ny | kunde-pdf | kundeomraade |
| `de` German | partnerbereich | partner-werden | angebote | auftraege | kunden | firma | neu | kunden-pdf | kundenbereich |
| `es` Spanish | area-de-socios | hacerse-socio | presupuestos | pedidos | clientes | empresa | nuevo | pdf-cliente | area-de-clientes |
| `fi` Finnish | kumppaniportaali | ryhdy-kumppaniksi | tarjoukset | tilaukset | asiakkaat | yritys | uusi | asiakas-pdf | asiakasportaali |
| `fr` French | espace-partenaire | devenir-partenaire | devis | commandes | clients | societe | nouveau | pdf-client | espace-client |
| `fr-ca` Canadian French | espace-partenaire | devenir-partenaire | soumissions | commandes | clients | societe | nouveau | pdf-client | espace-client |
| `hu` Hungarian | partnerportal | legyen-partnerunk | arajanlatok | rendelesek | ugyfelek | ceg | uj | ugyfel-pdf | ugyfelportal |
| `it` Italian | area-partner | diventa-partner | preventivi | ordini | clienti | azienda | nuovo | pdf-cliente | area-clienti |
| `nb` Norwegian | partneromrade | bli-partner | tilbud | ordrer | kunder | firma | ny | kunde-pdf | kundeomrade |
| `nl` Dutch | partneromgeving | partner-worden | offertes | bestellingen | klanten | bedrijf | nieuw | klant-pdf | klantomgeving |
| `pl` Polish | strefa-partnera | zostan-partnerem | oferty | zamowienia | klienci | firma | nowy | pdf-klienta | strefa-klienta |
| `pt-br` Brazilian Portuguese | area-do-parceiro | seja-parceiro | orcamentos | pedidos | clientes | empresa | novo | pdf-cliente | area-do-cliente |
| `pt-pt` European Portuguese | area-de-parceiro | tornar-se-parceiro | orcamentos | encomendas | clientes | empresa | novo | pdf-cliente | area-de-cliente |
| `ro` Romanian | portal-partener | devino-partener | oferte | comenzi | clienti | companie | nou | pdf-client | cont-client |
| `ru` Russian | kabinet-partnera | stat-partnerom | predlozheniya | zakazy | klienty | kompaniya | novyi | pdf-klienta | lichnyi-kabinet |
| `sk` Slovak | partnerska-zona | stat-sa-partnerom | cenove-ponuky | objednavky | zakaznici | firma | novy | pdf-zakaznika | zakaznicka-zona |
| `sv` Swedish | partneromrade | bli-partner | offerter | order | kunder | foretag | ny | kund-pdf | kundomrade |
| `tr` Turkish | is-ortagi-paneli | is-ortagi-ol | teklifler | siparisler | musteriler | firma | yeni | musteri-pdf | musteri-paneli |

The map also holds the words of the partner area's further tabs (`activity`, `agents` = `ai-agents`,
`security`), of the customer area (`customer-area`, `company-request`, `approvals`, `addresses`,
`edit` - see [Customer area](com_configbox_customer_area_and_company_requests.md)) and of the
invitation landing page (`invitation`); read them in `PATH_WORDS` itself.

- **Logical names are the English words** and the values of the request parameters `tab` and
  `act`. Code - controllers, views, `getAreaLink()`, `getDocumentLink()` - only ever sees those;
  a translated word exists in the address and nowhere else.
- `getPathWord($key, $langTag)` gives the word for building, `getPathKey($word, $langTag)` the
  logical name for reading, `getPathWords($langTag)` the whole language. The language is matched
  by its full tag first (`pt-pt`, `pt-br`, `fr-ca`), then by its two-letter code, so `de-AT` reads
  the German words. A full-tag row may hold only the words that differ: `fr-ca` names only
  `soumissions`, the rest come from `fr`, and reading also accepts the `fr` word (`/devis/12` still
  opens for a Canadian visitor).
- **Building writes the link's language; reading accepts that language's word and the English
  one**, in every language. `/de/partnerbereich/quotes/12` (an old link, a bookmark) opens the
  same page as `/de/partnerbereich/angebote/12`.
- A language without an entry, and a word an entry leaves out, fall back to English.
- Words are lowercase ASCII letters and dashes, unique within a language, and never an English
  word with a different meaning.
- **Form targets stay English everywhere** - `apply`, `customers/save`, and a quote's `accept`,
  `prices`, `approval`, `details`, `amend`, `copy`. They are only ever posted to; no visitor reads them in a link.
- To add a language, add its entry to `PATH_WORDS`. Nothing else names these words.

- **Building.** `ConfigboxCommerce2Partner::getAreaLink($tab, $params)` gives the unrouted link,
  `getDocumentLink($type, $id, $act)` the link of a quote or order - an area link for somebody of
  an approved partner, the classic `controller=commerce2quotes|commerce2order` link for everybody
  else. `ConfigboxControllerCommerce2Partner::getUrlSegments()` turns `tab`, the id and `act` into
  path segments, in the words of the link's language.
- **Parsing.** `ConfigboxParseRoute()` hands the segments after the area to the controller's
  `getSegmentMatching()` (which parameter each segment is) and `getSegmentParsing()` (the word
  back to its logical name). `display()` then either shows a tab or - for a quote or order -
  delegates to `ConfigboxControllerCommerce2Quotes` / `…Commerce2Order` with the task named in
  `ConfigboxCommerce2Partner::DOCUMENT_ACTS`. The quote and order pages are not duplicated: the
  area only gives them an address. Acts that write run on POST only.
- **Back.** `getBackUrl($key, $fallback)` returns the page of the area the visitor came from. It
  reads the Referer, accepts it only when it is a page of the area on this host and not a quote
  or order page, and remembers it in the session so it survives a reload of the document page.
  Anything else gets the fallback (the area's list for a partner, the quotes page otherwise).
- **The product list.** `partner_area_list_id` in the Commerce settings store (`cbx_commerce2_sysvar`),
  edited as a `pseudojoin` setting in `src/Store/Models/ConfigModel.php` (group `partner_area_start`, inside
  Sales partners). `getProductListUrl()` returns the list's routed address; without one chosen that of the
  shop's "continue shopping" list (`continue_list_id`), and `''` for neither or a list that is gone or unpublished - the template prints the button only for a non-empty address.

## The customer form's place fields

The form uses the storefront's own cascading selects (`ConfigboxCountryHelper::createCountrySelect`
/ `createStateSelect` / `createCountySelect`, driven by `assets/javascript/customerform.js`). The
address table is ISO-coded, so `ConfigboxStorefrontCommerceHelper::resolveAddressPlace()` turns the
chosen ids into `country_code` and - where the state has one - `subdivision_code`. Most states of
the stock list have **no** ISO code, and the table has no county column, so the chosen state and
county are also kept in the address's `custom_fields` (`state_id`, `state_name`, `county_id`,
`county_name`; `setAddressRegion()`), which is what `getAddressPlace()` reads to set the selects
again.

## A configuration into a quote

### Who gets which button

`ConfigboxBuyingOptions` (`helpers/buyingoptions.php`) is the one place that decides, for the configurator's
finish buttons, *Buy* in the product list, *Buy as shown* on the product page, the cart's exit, its phone bar
and the checkout-and-quotes screen:

| Method | For |
|---|---|
| `forConfigurator($productId)` | CBX's finish buttons: `quote`, `cart`, `quoteNeedsLogin`, `message` (the sentence where there is neither) |
| `forCart($cart)` | `mayOrder`, `mayQuote`, `orderBlocker`, `quoteBlocker`, `blockedMessage` (where neither applies), `known` (signed in), `needsLogin` (the quote button signs the visitor in first) |
| `forProduct($productId)` | one product, no cart involved, the same answer as `forCart()`: for a product page, the host's own too (see below) |
| `offersBuying($productId)` | whether *Buy* applies |
| `getCartExitLabel()`, `getNoTotalSentence($cart)` | the words on the cart's button; why a cart has no total |

It asks what the requests themselves ask, so a button and its address never disagree:
`ConfigboxCommerce2DirectOrder::getBlocker()` (group's *Enable checkout*, automatic prices, a partner's *May
place orders*) and `getQuoteRequestBlocker()` (group's *Enable Quotation Request*).

- **Not signed in:** the default customer group decides - the group `ConfigboxUserHelper::getGroupId()` gives a
  visitor, which decides about their prices too. After a sign-in on the page `configuratorpage / getFinishOptions`
  tells what the person's own group allows, and `commerce2quotedialog.js` (`updateFinishButtons`) takes buttons away
  or brings them, from the `<template class="cb-finish-after-sign-in">` the view printed (event
  `cbFinishButtonsUpdated`).
- **Signed in:** the quote button where quotes may be requested; the cart button where the person may order, or
  the classic cart still offers something (its buttons are shown and the group may save carts, check out or
  request a quotation).
- **A product that hides its prices**, with Commerce on, is not ordered straight away: the quote button alone where quotes may be requested, else the sentence (the classic cart's Add to cart aside). With Commerce off, its hidden prices close only the classic checkout.
- A visit from a purchasing system has the cart only.

**The classic cart** asks the same helper, in one method: `needsStorePrice($cart)` - the visitor sees no prices, or a
product in the cart hides its price. Then `ConfigboxPermissionHelper::isPermittedAction('checkoutOrder')` is false (button,
`cart/checkoutCart`, checkout page, placing), and a classic quotation is not made by itself: with Commerce on the
request belongs to the Commerce quote, with Commerce off the order record waits at status 14 (controllers `rfq`,
`quotation`). For an order record it follows `mayShowRecordPrices()`, so a quotation that was sent and a placed order are
not touched. Event `onConfigBoxCartNeedsStorePrice` overrules it.

#### On the host's own product page (Magento)

`ConfigboxBuyingOptions::forProduct($productId)` is plain PHP and knows no exception for a host that runs its own
checkout: `mayOrder` is for the host's cart button, `mayQuote` for a quote button, `blockedMessage` for neither.
What the answer depends on:

| Who | What counts |
|---|---|
| Store | Commerce off, on trial or live; sales partners on; *Pricing of new quotes* |
| Product | *Show Prices* of the one-off price, with the store's setting it may follow |
| Visitor | signed in or not; inside a PunchOut session or not |
| Customer group | price display, checkout, quotation request, *Prices in quotes*: the default group for everybody not signed in; else the company's, for somebody of a company with one; else the person's own |
| Sales partner company | approved, *May place orders*, *Pricing* (signed in only) |
| Observers | `onConfigBoxGetOrderBlocker`, `onConfigBoxGetQuoteBlocker` |
| Language | the sentences only |

Nothing else: not the cart, not the configuration, not the currency. So everybody who is not signed in gets the
same answer for a product, and a page cache may keep it - until one of the records above is saved. A cart has its own method, `forCart($cart)`.

A quote button outside the configurator's markup carries the attribute `data-cb-add-to-quote`. The configurator
has to be on the page (it holds the configuration); with Commerce on it registers the handler on the document, so a
button put in later works too. The button need not know who the visitor is: the server asks for the sign-in where one is
missing, and the same step goes on afterwards. From a script:
`cbrequire(['configbox/commerce2quotedialog'], (dialog) => dialog.addToQuote(button))`.

After a sign-in on the page the native event `cbFinishButtonsUpdated` is sent from the configurator and bubbles to
the document. Its `detail`:

| Key | For |
|---|---|
| `mayOrder`, `mayQuote`, `needsLogin`, `blockedMessage` | buttons the host draws itself: the answer of `forProduct()` for the product on the page |
| `quote`, `cart`, `message` | CBX's own two buttons, which are updated already. `cart` can be true where `mayOrder` is false (the classic cart still offers something): a host goes by `mayOrder`. |

```js
document.addEventListener('cbFinishButtonsUpdated', (event) => {
	hostCartButton.hidden = !event.detail.mayOrder;
});
```

Buttons with the attribute `data-cb-add-to-quote` are removed where no quote applies.

How a quote gets its prices: `Commerce2QuoteService::pickPricingMode()` - a group that may not see prices makes
every quote a request, then the company's `pricing_mode`, then the customer group's `quote_pricing_mode`, then
the store's.

### The round trip

1. **Add to a quote** (`.trigger-add-to-quote`) checks for missing selections exactly as *Add to
   cart* does, then asks `commerce2partner / getQuoteDialog` for the dialog's HTML.
2. The dialog lists `Commerce2QuoteService::getQuotesOpenForLines()` (the 200 newest, with a search field
   above ten) and, for a new quote, asks somebody of a sales partner who it is for (`quotedialog_customer.php`,
   while `$dialogAsksCustomer`) and everybody for a reference and a note (`quotedialog_reference.php`,
   while `$dialogAsksReference`); the note is shown to whoever prices the quote, on Approvals and on the pricing page. The select is `ConfigboxCustomerSelectHelper::getSelectHtml()`: up to 50
   customers are printed, more are searched on the server (`commerce2partner / findCustomers`) by name,
   company and e-mail address - each person among the customers of their own company only.
3. Submitting posts to `commerce2partner / putConfigurationInQuote` with `cartPositionId` and
   either `quote_id` or, for a new quote, `customer_id` (an id, `new` with `customer_name`, or `0`
   for no customer where the store allows it). A direct customer's new quote is for themselves, with
   `customer_reference` and `buyer_note`; a customer sent along is ignored.
4. The endpoint marks the position finished, then either
   `Commerce2QuoteService::createFromCart()` with `positionIds` (a new quote of that one position)
   or `Commerce2QuoteService::addPositionToQuote()`; removes the position from the cart; leaves a
   one-time notice for the quote page in the session; answers with the quote's address.

### Open for lines

A quote takes further lines when all of this holds:

- it is a quote of the person's sales partner company (`sales_partner_id`), or for everybody else one they
  raised for themselves (author and customer are the person, no sales partner) - not a colleague's;
- its status is `draft` under *Automatic pricing* (`pricing_mode` `auto`), `requested` under *Manual
  pricing* (`on_request`, the store names the prices) - and its `pricing_mode` is the one a quote raised now would get;
- it has not expired;
- nobody is being asked to approve it.

`resolveLinePricingMode()` is the mode the line would get: a product that hides its prices makes it `on_request`.
`addPositionToQuote()` re-checks this against the same list, so a quote id from the request that is
not open is refused.

### One pricing path

Lines are frozen in one place, `Commerce2FreezeService::writeLines()`: `freeze()` (a whole cart or
the positions named in `positionIds`) and `appendToQuote()` both go through it. After appending,
the quote's totals are the sums of **all** its lines, the tax breakdown is rebuilt, and
`Commerce2CommissionService::applyToDocument()` freezes the percentages onto the new lines and
adds up the earnings - prices a partner already set for its customer on the other lines are kept.

## The quote page saves without page loads

The page of one quote (`views/commerce2quote`) sends every form by XHR
(`assets/javascript/commerce2quotepage.js`); without the script the same forms post the plain way.

- **Fields that save themselves:** a partner's *Your unit price* per line (`/prices`, one line per
  request) and the buyer's order reference and cost centre (`/details`). Each is checked as it is left
  by `configbox/formissues` (`data-number`, `data-min` and their `data-msg-*` texts, printed by
  `ConfigboxViewCommerce2Quote::getCustomerPriceAttributes()` in the server's own words), then sent; the
  note next to the field says *Saving...* and *Saved*. The answer is
  `{success, errors, messages, data: {issues, html}}`: `issues` (field name => message) are marked on the
  fields, and from `html` - the page as it is now - the parts marked `data-quote-part` (the facts bar,
  commission and overage per line, the earnings totals) replace theirs. Nothing is calculated or
  formatted in the browser; fields are never replaced.
- **Forms that change the quote:** accepting (with the reference and cost centre) and approving or
  declining. The button is busy until the answer; the whole view is then replaced by `html`, whose notice
  says what happened.
- **One rule set:** `Commerce2CommissionService::setCustomerPrices()` (every line checked, refusals per
  field `customer_unit_price[<line id>]`, the rule in `getCustomerPriceProblem()`) and
  `Commerce2QuoteService::setBuyerDetails()` (`customer_reference` at most 255, `cost_center` at most 64
  characters; `''` clears, `null` leaves; refused once the quote is an order). The storefront MCP tools
  `cbx_shop_set_customer_prices`, `cbx_shop_set_quote_details` and `cbx_shop_accept_quote` call the same
  methods. There is no store-side cap on a partner's mark-up - only "not below our price".
- **Form token:** every writing form carries `cb_form_token` (`ConfigboxFormTokenHelper`, a secret in
  ConfigBox's own session); `acceptQuote`, `setCustomerPrices`, `decideApproval` and `saveQuoteDetails`
  refuse a request without it.

## Tests

`tests/specs/frontend/commerce2-sales-partners.spec.ts` (in the Joomla project): the addresses in
both languages, PDFs in a new tab, Back, the product-list setting, and the three ways through the
dialog including the company that may not order.
`tests/specs/frontend/commerce2-partner-quote-page.spec.ts`: the quote page's layout, inline checks, XHR
saves, accepting in place, the form token and the MCP tools that do the same.
