# com_configbox — the storefront MCP server (headless, agentic shopping)

**A customer's AI assistant can shop the store on their behalf** — browse the catalog, configure a
product through its rules, watch the price move, and work the cart — over the **Model Context
Protocol**, with no browser and no rendered page anywhere in the loop.

> **Every tool, parameter by parameter:** the generated [reference of the storefront tools](reference/storefront-mcp/README.md)
> lists each tool's input, output, the customer permission level it needs and an example.

This is the *storefront* half of CBX's MCP surface. The other half — authoring the catalog, running
the store — is [the back-office MCP server](com_configbox_mcp_server.md), and the two are
**deliberately unreachable from each other** (§4). If you are integrating an assistant that manages a
store, read that document instead; this one is about assistants that *shop* it.

> **Scope today:** browse · configure · price · cart. **Checkout is not here** — addresses, delivery,
> payment and the PSP bridge still render pages, and exposing them is a separate phase. An agent takes
> the customer to the point of paying and hands them a URL.

All paths below are relative to the component root (`components/com_configbox/` on Joomla).

---

## 1. The shape of it

```mermaid
flowchart LR
  subgraph AGENT["The customer's AI assistant"]
    C["MCP client"]
  end
  subgraph STORE["The CBX store"]
    R["POST /cbx-api/mcp\nresource server"]
    A["/cbx-api/oauth/*\nauthorization server"]
    E["Configurator engine\nrules · calculations · cart"]
  end
  C -- "1. discovers" --> A
  C -- "2. bearer token" --> R
  R -- "acts AS one customer" --> E
  A -. "issues customer-bound token" .-> C
```

One HTTP endpoint, `POST /cbx-api/mcp`, speaking JSON-RPC 2.0 over Streamable HTTP. The protocol
version is negotiated in-band (`2025-06-18`, `2025-03-26`, `2024-11-05`), so **the URL carries no
version segment** — and could not, because the URL *is* the OAuth audience: moving it would invalidate
every token ever issued.

---

## 2. Connecting

### The self-service route (OAuth 2.1) — what a real agent uses

The MCP authorization spec is OAuth 2.1, and CBX hosts its **own** authorization server: it is a
platform-neutral component, and none of its hosts (Joomla, WordPress, Magento 2) ships an AS to
borrow. A client needs to be told nothing but the endpoint:

```
https://<your-store>/cbx-api/mcp
```

From there it discovers everything else. The unauthenticated `401` carries an RFC 9728 challenge
that also names the scope to ask for:

```http
WWW-Authenticate: Bearer realm="ConfigBox API",
  resource_metadata="https://<store>/.well-known/oauth-protected-resource/cbx-api/mcp",
  scope="shop:view"
```

(A request that sent a token the server does not accept gets the same with `error="invalid_token"`.)

which names the authorization server, whose own metadata
(`/.well-known/oauth-authorization-server`) names `/cbx-api/oauth/{authorize,token,register}`.
The client registers itself (RFC 7591, public clients only), sends the customer to `/authorize`, and
the customer **signs in and consents in their own browser**. The agent never sees the password.

| Step | What happens |
|---|---|
| `/register` | Dynamic client registration. Public clients only — `token_endpoint_auth_method: none`, PKCE is the proof of possession. Redirect URIs must be HTTPS or loopback, no fragment. The `client_name` is the client's own claim: it is stored as one line of plain text of at most 80 characters (markup, control and direction-changing characters removed; `AI assistant` when nothing is left), and the answer carries the name as stored. |
| `/authorize` | Validates `client_id`, **exact-match** `redirect_uri`, PKCE `code_challenge` (S256 only) and the `resource` (RFC 8707). A guest gets the server's own sign-in card; then a consent screen naming the scopes in plain language. Both cards show what the application **calls itself** (said to be unchecked) and where it **will send the customer back to** - the host of the redirect address, the one thing about a self-registered client the server knows. The redirect back carries `iss` (RFC 9207) beside `code` and `state`, and beside `error` when the request was refused or denied; the metadata says `authorization_response_iss_parameter_supported: true`. |
| `/token` | `authorization_code` with PKCE verification and a single-use atomic burn; `refresh_token` with **rotation**. Access tokens live 1 h, refresh tokens 30 d. Both are opaque and stored server-side, so revocation is immediate. A refresh token whose connection was turned off, or whose client is no longer on file, is `invalid_grant`. |

**A connection** is the pair *client × customer*: every access token, refresh token and unexchanged
code one client holds for one customer (`ConfigboxApiTokenHelper::getConnectionKey()`). It is what a
customer turns off (§7), what the request limit counts (tokens doc §12) and what an idempotency key
belongs to (§3). A token the store minted by hand has no client and is a connection by itself.

**Registered clients are cleaned up** by the scheduled clean-up (`ConfigboxOauthHelper::prune()`,
called from `ConfigboxModelCleanup`): a self-registered client nobody ever authorized goes a day
after it registered; one without a live token that has not been used for 90 days goes with its dead
refresh tokens (it registers again when its person connects it again); authorization codes go when
they have expired. Machine clients are never removed by it.

**Why the AS has its own sign-in card** rather than bouncing to the shop's login: a storefront customer
is frequently *not* a host-login account. On Joomla, CBX creates customers as platform users without a
frontend-login usergroup, so the host login refuses them outright. The card runs the same sequence as
`ConfigboxControllerUser::loginUser()` — resolve by e-mail, authenticate, log in, merge the guest's
cart and orders — so signing in there is equivalent to signing in on the shop. Failures answer **one**
message for every cause, so the form is not an account-enumeration oracle.

### The store-minted route — for your own integrations

For a service you run yourself, mint a token on the CLI and skip the flow:

```bash
# An agent acting for one specific customer: the full configurator and that customer's cart.
php cli/joomla.php cbx:key:create "Concierge bot" \
    --permission=shop:manage --for-customer=1234

# An anonymous browsing tier: products and structure at public-group pricing, read-only.
php cli/joomla.php cbx:key:create "Catalog bot" --permission=shop:view
```

Either way the token goes in `Authorization: Bearer …`.

---

## 3. Identity is the design

Everything that makes this correct follows from one decision: **every tool call runs as a specific
customer.**

| Token | Acts as | Sees |
|---|---|---|
| `shop:view`, no customer | the shared **public user** (the store's default group) | products and structure, at public-group pricing. Read-only. |
| `shop:view --for-customer=N` | customer N | the same, at N's group pricing. |
| `shop:manage --for-customer=N` | customer N | the full configurator and N's cart; on a Commerce 2 store also N's quotes, orders, addresses and - for a sales partner - its customers. May **request** quotes. |
| `shop:order --for-customer=N` | customer N | everything `shop:manage` does, plus the three **binding** tools: `cbx_shop_accept_quote`, `cbx_shop_place_order` and `cbx_shop_decide_approval`. |

**Buying (Commerce 2 stores).** A filled cart becomes a quote with `cbx_shop_request_quote` and an
order with `cbx_shop_accept_quote` / `cbx_shop_place_order`; `cbx_shop_get_account` says how quotes
are priced, whether the connection may buy and where a sales partner stands. A quote priced on
request carries **no money keys** until the store releases it. `request_quote`, `accept_quote`,
`place_order` and `decide_approval` take an `idempotency_key`: a retry with the same key gets the
first call's answer (marked `replayed`), not a second document. The key belongs to the customer, the
**connection** and the tool: two assistants of one person that pick the same string do not get each
other's answer, and an assistant that retries after renewing its access token still gets its own. `cbx_shop_apply_as_sales_partner` asks for exactly the company details the
store's settings ask for (its input schema is built from them). A sales partner reads what it earns
on its own quotes and orders (`earnings`: commission and its share of the overage) and sets its
prices to its customer with `cbx_shop_set_customer_prices`; nobody else sees those keys. The buyer's
order reference and cost centre are set on a quote without accepting it with
`cbx_shop_set_quote_details`. Every input of the storefront quote page has its tool, and page and tool
share one rule set: `Commerce2CommissionService::setCustomerPrices()` (refusals name the field,
`customer_unit_price[<line id>]`, one per line) and `Commerce2QuoteService::setBuyerDetails()`
(`customer_reference`, `cost_center`). The tools
are listed in §5 (*Buying*) and live in `helpers/storefrontcommerce.php`.

Pricing is a **customer-group** property (`enable_see_pricing`), and the runtime projections already
omit price keys for a group that may not see them. So there is no "hide prices from the agent" switch
to get right and no second code path to keep in step: get the identity right and correct pricing
falls out. A customer in a no-pricing group gets the same tools with the price keys **absent** — not
zeroed, absent, so there is nothing to leak.

`shop:manage` **requires** a bound customer and mint refuses it without one. The anonymous tier
is read-only precisely because all anonymous callers share one user, and therefore one cart: letting
them write would let them see each other's work.

---

## 4. Isolation is bidirectional

A customer-bound token is a standing impersonation credential. If it could also call the back-office
entity tools, it would read *every* customer's data while wearing one customer's identity — the
classic confused-deputy hole.

**A token holds storefront scopes or back-office scopes. Never both.** Enforced at mint
(`ConfigboxApiTokenHelper::normaliseScopes()`), and it shows in the tool listing:

- A storefront token sees only `cbx_shop_*`. The generic `cbx_get_entity` is never offered to it,
  because `ANY_READ`/`ANY_WRITE` are not satisfied by a storefront scope.
- The basic lists every key of the store reads are closed to a customer's key, on the
  MCP surface *and* the REST one. Such a key gets `403` on `/cbx-api/v1/tax-class/1`.
- A back-office token holds no storefront scope, so it never sees the shopping tools.

Neither set is a subset of the other. Within the storefront set, ownership is re-checked against the
acting customer on **every call** — a `cart_position_id` or `cart_id` belonging to someone else is
refused, not merely hidden.

---

## 5. The tools

All prefixed `cbx_shop_`: eighteen for browsing, configuring and the cart, four that work on a whole
specification (§9a), and sixteen for buying on a Commerce 2 store.

### Browsing — available to the public tier

| Tool | Does |
|---|---|
| `list_products` | The configurable products in the short form of the shared product information (below). |
| `search_products` | The catalogue through the store's own search (Smart Search on Joomla, the built-in scorer otherwise): finds a product by an option it offers or a word the store indexed, best match first. Takes `query` (required) and `limit` (1-50, default 20). Products that sit in no product list are not in the search. |
| `get_product` | One product in the long form of the shared product information (below), and its full structure: pages, questions, answers (with `imageUrl` where the store gave an answer a picture), prices, and the selection format each question takes. Pass `cart_position_id` to fold in a live configuration's state. |
| `list_product_information` | What EXTRA information this store publishes about a product — photometrics, manuals, certifications, whatever it has. Returns each source's id, title and description; it does not return the content. |
| `get_product_information` | Reads one of those sources. Takes `source`, and `query` when the source accepts one. |

#### One product information for agents and the assistant

What an agent reads about a product and what the store's AI assistant is told about it come from
one builder, `ConfigboxStorefrontCatalogHelper`, so neither knows something the other does not and
a price is hidden from both or from neither.

| | Fields | Used by |
|---|---|---|
| Short form, `projectProduct()` | `id`, `title`, `sku`, `isConfigurable`, `description` (400 characters), `lists`, `url`, `imageUrl` + `imageAlt`, `identifiers` (gtin, mpn, brand, eclass, unspsc), `orderUnit`, `leadTimeDays`, `baseWeight`, `aiAdvice`, and the price state | `list_products`, `search_products`; the assistant's catalogue brief and `find_products` (its short facts: price, lead time, the advice cut to 200 characters) |
| Long form, `getProductDetails()` | the short form with the whole `description`, `longDescription` and `detailPanes` (`{title, text}` per pane of the product page, plain text) | `get_product`, `start_configuration`; the assistant's `get_product_details`; the configurator assistant's digest |

`imageUrl` is the product's picture as an absolute public address (the store's default picture
where the product has none); `imageAlt` is what the shop writes as its alt text. Pictures are addresses, not MCP image content: an answer of
twenty colours stays a few hundred bytes, and a client shows or opens an address when its person
asks to see something.

**The picture of a configuration** is asked for, not sent along: `get_configuration` with
`include_image: true` answers with `image: {url, alt}` - the product's layered visualization with
the chosen answers merged into one PNG, or its generated image (`ConfigboxStorefrontCatalogHelper::getConfigurationImage()`).
The merged file is made once per combination of layers and kept in the public position-images folder as
`configuration-<hash>.png`, so asking again costs nothing and the address names no customer. A
product with neither answers with `imageNote`. The store's AI assistant has the
same on its own `get_configuration` (`include_image`), for a visitor who asks for the picture. The long form carries `media` -
further pictures, videos and embeds (`type`, `url` / `embedUrl`, `title`, `alt`, `thumbnail`) -
where the store has the product media gallery (`ConfigboxProductMediaHelper`); without it a product
has its one picture.

**The price state - `priceStatus` - and never a price of 0.**

| `priceStatus` | Means | Figures |
|---|---|---|
| `shown` | The product has a price this customer may see. | `basePrice`; or with `priceDependsOnConfiguration` `fromPrice`, what its starting configuration costs. `priceText` is the store's own wording where it wrote one. |
| `not_available_yet` | The product costs 0 and so does its starting configuration: it is not priced yet. It is not free. | none (`basePrice` net and gross null); `priceNote` says to request a quote |
| `on_request` | This customer gets prices in a quote. | no price field at all; `priceNote` says to request a quote |

`on_request` is one gate, `ConfigboxConfiguratorApiHelper::canSeePricing()`: the customer group may
not see prices (`enable_see_pricing`), **or** quotes have "Manual pricing" - the quote
pricing mode `on_request` of the sales partner the customer works for, else the store's
(`quote_pricing_mode`). The product's own switches (`pm_*_show_prices`) close it per product. The
gate sits in the runtime API, so it holds for products, answers, configurations and carts alike,
for the browser's runtime API, the storefront tools and the assistant's briefing; the assistant's
prompt then says that prices are given in a quote. The storefront's own pages are not changed by
it. A product card whose product has no price of its own shows what its starting configuration
costs ("from ...") or "Price on request" (`ConfigboxStorefrontCatalogHelper::getPriceDisplay()`,
which applies both gates).

**The last two are the store's own knowledge, not ConfigBox's.** A configurator describes what can be
*chosen*; it says nothing about how a product performs or how it is installed. Sites contribute that
through the `onConfigboxGetProductInformationSources` observer event (see
[Events & Observers](../customization/com_configbox_events_and_observers.md)), and an agent that never
asks ends up answering those questions from whatever it happens to believe.

Two tools rather than one so discovery is cheap: list the sources, decide what is worth reading, then
fetch. **A large source will often answer an un-narrowed fetch with a table of contents** — that is the
intended shape, not a failure, and the second call with a `query` is how you get to the part you need.
A store that declares nothing simply has neither tool do anything useful; the listing says so in a
sentence rather than returning an empty object.

The `mode` a site declared (`inline` vs `fetch`) is deliberately not exposed here: it is about the cost
of a *chat prompt's* cached prefix, which has no bearing on an MCP caller, and both kinds are readable.

### Configuring — needs a customer-bound token

| Tool | Does |
|---|---|
| `start_configuration` | Begins a configuration; returns the `cart_position_id` every later call takes. |
| `get_configuration` | Where it stands: selections, open questions, completeness, running price. `include_availability: true` adds the compact "what can I still pick" view — see §6. |
| `set_selection` | Choose or clear one answer. Returns the new price and what the choice changed. If it would clear other answers the server asks for confirmation; repeat with `confirmed: true`. |
| `preview_selection` | What *would* change — price before/after, which questions would open or close — **without committing**. Leaves no trace. |
| `explain_question` | Why a question or answer is unavailable: the governing rule taken apart into its conditions, which currently fail, and what would satisfy them. |
| `add_to_cart` | Finishes a complete configuration into the cart. Refused while required questions are open. |

#### A file upload question takes the address of the file

An assistant has no file to hand over, so the selection of a file upload question is the address
the store can download the file from - as an object or as its JSON text:

```json
{"cart_position_id": 5163, "question_id": 623777, "selection": {"url": "https://example.com/logo.png"}}
```

The store downloads the file and stores it exactly like one uploaded in the shop: in the upload
folder under a generated name (`<position>-<question>-<n>.<ext>`), as the same selection record
(`name`, `file` - the stored name -, `size`, `type`, plus `source`: host and path of where it came
from). The answer carries `uploadedFile: {name, sizeBytes, type, source}`.

**No tool answer says where a file lies on the server.** An upload selection leaves the store in
its public form everywhere - `{"name", "file", "size", "type"}`
(`ConfigboxQuestionUpload::toPublicSelection()`, which the runtime API applies): the customer's
name for the file, the stored name, size and type; never a path or a data-folder address. That goes
for a file a customer uploaded in the shop as well. A second file replaces the first; clearing the question
removes it; copying a line copies it. The question's `selectionFormat` says all of this, with its
file types and size limit. A bare file name is refused with a sentence that shows the URL form.
`preview_selection` checks the form of the address only and downloads nothing (`uploadNote`);
`apply_selections` takes the same form per entry.

**The download is a request the store makes inside its own network**, so
(`helpers/remotefile.php`, `ConfigboxRemoteFileHelper`):

| Rule | What it closes |
|---|---|
| `http` and `https` only; no `user:password@`; no port below 1024 except 80 and 443; a host made of digits is refused | other protocols, credentials in logs, other spellings of an IP address |
| The host is resolved by the store and **every** address it has must be public: loopback, private, link-local (the cloud metadata block), carrier-grade NAT, multicast and reserved ranges are refused, IPv4 and IPv6, with an IPv4 address wrapped in IPv6 unwrapped first | reading something inside the store's network |
| The connection goes to the address that was checked (`CURLOPT_RESOLVE`) | a name that answers differently the second time (DNS rebinding) |
| Redirects are followed by hand, at most 3, each checked like the first | a public address that redirects inwards |
| 15 seconds for the whole download | a server that never finishes |
| Reading stops at the question's "Maximum file size" (20 MB where the question sets none); a `Content-Length` over it is refused before the body | filling the disk |
| The type comes from the file's bytes: it must be one of the question's MIME types, and the stored extension follows the bytes - never the name in the address. Pages and scripts are refused whatever the question allows | a web page or a script called `logo.png` |

A refusal says which of these it was - the address is not allowed, the file is not reachable, too
big, the wrong type - and that nothing was stored. It is recorded in the agent journal as a failure,
and in the activity log (entry `upload_from_url`, kept at the "changes" level, outcome *refused*
with the reason). A stored file gets the same entry with outcome *ok*. Both name the source as
**host and path; the query string is never logged** (a signed link carries its secret there) - the
arguments kept with an entry are cut the same way.

Only a tool call downloads. The runtime API a browser talks to does not: a visitor uploads a file,
as before.

**The store's own address is refused too** - it reaches itself over a loopback or private address.
The E2E suite serves its fixture files from the site, so the system variable
`remote_file_allow_own_host` = `1` lets the site's own host name through (a literal address stays
refused). Nothing but the test automation controller sets it (`setRemoteFileOwnHost`), and its
`resetAgentAccess` clears it. Never set it on a production store.

### The cart — needs a customer-bound token

| Tool | Does |
|---|---|
| `get_cart` | Every line with its summary and `lineTotal`, the cart totals, and a `url` the customer can open. |
| `set_cart_quantity` | Change a line's quantity. Refused when the product takes its quantity from a question instead. |
| `remove_cart_line` | Remove a line. Not undoable — the configuration goes with it. |
| `copy_cart_line` | Duplicate a line as a new unfinished configuration — "the same again but in blue". |
| `edit_cart_line` | Reopen a line for editing. **Note it leaves the cart** until re-added. |
| `save_cart` | Save the cart for later and return its `url`. Not a copy — the saved cart stays live. |
| `list_saved_carts` | The customer's saved carts, newest first, each with its `url`. |

**A cart that became a quote or an order is closed.** `request_quote` and `place_order` use the
cart up: its lines become the document, `Commerce2FreezeService` marks the cart
(`cbx_closed_at`, `cbx_closed_doc_type`, `cbx_closed_doc_id`), and the customer continues in a
fresh cart - `request_quote` answers with `quotedCartId`, `currentCartId` and a `cartNote`; a
configuration that was still in progress moves to the fresh cart. From then on
(`ConfigboxStorefrontMcpHelper::guardClosedCart()`):

- `set_selection`, `apply_selections`, `add_to_cart`, `edit_cart_line`, `set_cart_quantity` and `remove_cart_line` on a
  line of the closed cart are refused; the refusal names the quote (number and id) and says what to
  do instead - `revise_quote`, or `copy_cart_line`;
- `copy_cart_line` of such a line is allowed, and the copy goes into the customer's **current**
  cart (`copiedFrom` and the `note` say so) - "that quoted item again, but changed";
- `request_quote` and `place_order` with the closed cart's `cart_id` are refused naming what it
  became; without `cart_id` they use the current cart.

A quote is frozen from the moment it is requested: it is a copy of the cart's lines, and nothing
done in a cart afterwards changes it. `revise_quote` does not edit it either - it rebuilds the
quote's lines in the current cart, where they are changed and quoted anew; the old quote stays
valid. (Only a sales partner's person can add lines to a quote that is still being put together,
and only in the partner area - not through a tool.) Carts that became a document before update
3.8.63 carry no mark and are not guarded.

**The one exception: amending a returned quote (3.8.190).** When the store answers a quote that
waits for prices with "return for changes" (status `returned`, its reason in `storeMessage`),
`amend_quote` puts the quote's lines into the current cart and marks the cart as amending that quote
(`cbx_amends_quote_id`). The next `request_quote` then does not raise a new quote: it gives **the
same quote** the cart's lines - same number, `revision` + 1, back to `requested`, the store told
again (`Commerce2QuoteService::amendFromCart()`). Everything in the cart goes in, so the assistant
looks at `get_cart` first. A quote the store **declined** (final) is not amendable; `revise_quote`
starts a new request from it. See [Manual pricing](com_configbox_quote_pricing.md).

`add_to_cart` takes a **`feedback`** argument the store may require - how configuring went, see
[the agent journal and the feedback gate](com_configbox_agent_journal_and_feedback.md). `get_cart`
lists configurations that are out of the cart (reopened, copied, never added) under `inProgress`.
`revise_quote` (Commerce 2) puts a quote's lines back into the cart to change them, `amend_quote`
(Commerce 2, 3.8.190) does the same for a quote the store returned for changes and makes the next
`request_quote` send that quote again, and `report_problem` lets the assistant tell the store what
went wrong.

### Buying — Commerce 2 stores, needs a customer-bound token

Offered only while Commerce 2 is on; the four sales-partner tools only while the store works with
sales partners. All need `shop:manage`, except the three marked **order**, which need
`shop:order`.

| Tool | Does |
|---|---|
| `get_account` | Who the connection acts as and what it may do: the customer, `orders.mandate` (limits), `company` (their company and role), `salesPartner` (where a sales partner stands, `customerDisclosure`, commission and overage rates), how quotes are priced and how orders can be paid. |
| `apply_as_sales_partner` | Asks for a sales partner account for this customer. The input schema is the company details the store's settings ask for. The answer is `pending` until the store decides. |
| `list_customers`, `save_customer` | Sales partners: the customers the company keeps - a name and contact details, no login. `save_customer` takes `kind` (`person` / `organization`), `name`, `email`, `phone`, `tax_id` and an optional `address`. |
| `list_addresses`, `save_address` | The addresses a quote or order can use - the customer's own and their company's (`isCompanyAddress`: used, not changed here), or with `customer_id` those of a partner's customer. `save_address` requires `line1`, `city`, `country_code`. |
| `request_quote` | The cart becomes a quote: priced at once, or `requested` without prices where the store prices on request. Not binding. Optional `customer_id`, `billing_address_id`, `shipping_address_id`, `customer_reference`, `cost_center`, `note`. |
| `list_quotes`, `get_quote` | The quotes this customer can see; `list_quotes` filters by `status` (`returned`: sent back for changes; `declined`: final). `pricesReleased: false` means the money keys are absent. Since 3.8.190 a quote also carries `requestedAt`, `revision`, `storeMessage` and `declinedAt` (the store's answer, while returned or declined) and `mayAmend`; never the store's internal note. `url` is the quote's page and `documentUrl` its PDF, as readable addresses inside the customer's area of the shop (`.../customer-area/quotes/12`, `.../partner-area/quotes/12/pdf`; the words are the language's own) on the address the store is configured for (`live_site`, else the host the request came to) - `ConfigboxCommerce2Partner::getDocumentLinkForParty()`. The customer signs in there; orders the same. A quote or order an assistant made reads "You, via <assistant>" in the customer's and the partner's area (`ConfigboxAgentAccess::getAuthorLine()`). |
| `amend_quote` | A quote the store **returned for changes** (`quote_id`): its lines go into the cart and the cart amends it - the next `request_quote` sends the same quote as the next revision. Answers like `revise_quote`, plus `amends` (`quoteId`, `quoteNumber`, `nextRevision`, `storeMessage`) and `next`. Refused for any other status. Withheld wherever `request_quote` is. |
| `set_customer_prices` | Sales partners: what the partner charges its customer per line of one of its quotes (`quote_id`, `prices[]` of `line_id` + `unit_price_net`; null takes a price off). A price below the store's is refused. |
| `accept_quote` (**order**) | Accepts the quote at its prices. A customer who orders on account (a sales partner; a company whose group allows ordering without paying first), or a `payment_method_id` that does not pay online (invoice, bank transfer), gets the **order** now, as before. Anybody else pays first, as in the shop's checkout of a quote: the answer is `ordered: false, awaitingPayment: true` with the `quote`, `checkoutUrl` (the quote's checkout, where the customer picks addresses and pays) and `next`; with a `payment_method_id` that pays online also `payment` (`state` `awaiting_customer`, `paymentUrl`). No order exists and the quote stays open until the payment went through; then `cbx_shop_get_quote` shows its `orderId`. A cancelled payment leaves the quote open and unchanged; it can be accepted again until its validity date. An agent platform's checkout (ACP, UCP) stays order-first. Optional `payment_method_id`, `customer_reference`, `cost_center`. Where the shop places agent orders itself (Magento, `agent_host_orders`), the answer adds `shopOrderNumber` (the shop's own order number) and `payment.state` `arranged_by_shop`. |
| `place_order` (**order**) | Orders the cart without a quote first. Requires `billing_address_id`. Refused where the customer may not see prices or the store prices on request. |
| `list_approvals` | The orders waiting for an approval that this customer can see, each with `mayDecide` and `whyNot`. |
| `decide_approval` (**order**) | `decision`: `approve` (places the order - or, where the person who asked pays first, answers `ordered: false` with `checkoutUrl`: they pay in the quote's checkout) or `decline`; optional `note`. |
| `list_orders`, `get_order` | The orders this customer can see, and one in full. A quote's and an order's `totals.taxes` is its tax per rate (`{name, rate, amount}`, from the rates the document was frozen with): show the rate wherever you show the tax. |

### Finding a dealer — while the store runs its dealer locator

The store's sales partners as the dealer locator page shows them (`ConfigboxDealerTools`, the same
code the storefront's own AI advisor runs as `find_dealers` / `get_dealer` / `contact_dealer`).
Listed only while the locator is switched on (Settings > Sales partners > Dealer locator) and refused
by name otherwise. Only listed partners, only their public details - never an employee's e-mail
address.

| Tool | Does |
|---|---|
| `find_dealers` (**public tier**) | The partners nearest to a place: `country` (ISO code or a name in any of the store's languages), `postal_code` and/or `city`, `limit` (default 3, at most 10). Nearest first, each with `address`, `addressText`, `phone`, `website`, `distanceKm` (straight line; null without a place), `inCountry` (sits or sells in the country searched), `canContact` and `pageUrl` - the locator page with that partner's details, map and contact form open. `origin` is where the place was found, null when it could not be (then ranked by country). Rate-limited like the page's own search (`locator_search`). |
| `get_dealer` (**public tier**) | One partner by `dealer_id`: the same, plus `sellsIn` (sales territories), `directionsUrl` and `logoUrl`. |
| `contact_dealer` (`shop:manage`, customer-bound) | Sends the partner a message in the customer's name - the locator's contact form: `dealer_id`, `name`, `email` (the customer's own), `message`, optional `phone`, `postal_code`. E-mailed to the partner's active employees, who answer the customer directly. Not binding. A message with something to correct comes back `sent: false` with `issues` per field (not a tool error); 5 messages an hour per customer (`locator_contact`). Permission level *Request quotes* (`ConfigboxAgentPermission`). |

**Plus whatever the site declared.** A store's own tools (`onConfigboxGetCustomTools`) are merged
into this registry by `getTools()`, which is what carries them into the scope table, the annotations,
`tools/list` and `tools/call` with no further wiring. They obey the same rules as the tools above: a
tool that declares `writes` needs `shop:manage` **and** a customer-bound connection, its
callback runs as that customer, and the call lands in the customer's activity list under the name the
declaration gave it. The advisor-only result keys (`openUrl` and friends) are dropped here, where
there is no page to drive — the address itself still travels, as `url`. See
[custom assistant tools](../customization/com_configbox_custom_tools.md).

---

## 6. Two things the protocol forced, and how they are solved

### Statelessness — the configurator is session-stateful, MCP is not

A browser keeps a cookie; an MCP client sends one authenticated request at a time with no cookie.
CBX keeps **two** things in the session, and both had to be restored per call:

- **The in-progress configuration.** `ConfigboxConfiguration::setSelection()` ends in
  `storeSelectionsInSession()`; only a *finished* position is flushed to the database. Over MCP a
  selection evaporated with the request that made it.
- **Which cart is "the" cart.** That is a session pointer; a cart row carries no "open" flag. With no
  session, every call built a brand-new cart.

`ConfigboxStorefrontMcpHelper` restores what a browser would have kept, rather than changing the
engine: `persistConfiguration()` flushes the position's selections after a write, and
`restoreCartContext()` points the session at the customer's newest cart *that still accepts
additions* — so a checked-out cart is never shown as the current basket.

> **Both bugs reported success in the very response that caused them** — `set_selection` answered
> `accepted: true` having persisted nothing. They are pinned by
> `tests/specs/api/mcp-storefront-statefulness.spec.ts`, whose assertions all read back in a **later**
> request, with each call on its own cookie-less context. A version of that spec using a shared
> HTTP client passed against the broken build.

### Availability — answers interact, and re-reading has to be affordable

Answering one question routinely makes answers elsewhere impossible. An agent that does not re-read
availability will offer the customer an option that is already ruled out.

The obvious re-read is unaffordable. Measured on a real 21-question product:

| Route to "what can I still pick?" | Bytes |
|---|---|
| The full product structure | **100,856** |
| `get_configuration` | 9,746 — *but it carries no answers at all* |
| `get_configuration` with `include_availability` | **9,487 added** |

So `include_availability` returns, for each question that still applies, its answers split into
`selectable` and `unselectable` as **answer-id → title maps** — nothing else. Small enough that
calling it after every selection is the obvious thing to do, which is what the server's instructions
tell clients to do. `selectable` is computed with the same expression the full structure uses, so the
two can never disagree.

---

## 7. What the customer sees and controls

An assistant holding a standing credential raises two questions for the person whose account it is,
and the account page answers both:

- **Connected assistants** — which agents hold access, and since when.
- **Agent activity** — what each has done, in plain language ("Started configuring Workbench",
  "Added Workbench to the cart"): the customer's own part of the
  [agent activity log](com_configbox_agent_activity_log.md). Reads and single selections are there
  when the store records everything; by default it records what binds somebody and what changes something.
- **Turn off** — ends the **connection**, and bites on the assistant's next call: every access token
  the assistant holds for this customer, its refresh tokens and any consent not yet exchanged are
  revoked, so it cannot renew itself (`ConfigboxOauthHelper::endConnection()`). A machine client is
  switched off as a client - its secret gets no new token until the store sets one up again. The way
  back for an assistant is the customer connecting it again. Scoped to the owner: a request to
  revoke someone else's token is refused, not merely hidden. An operator revoking an OAuth-issued
  token (`cbx:key:revoke`, the tokens screen) ends the connection the same way.
- The list shows **one row per connection**, not per access token, and marks a name that a
  self-registered application gave itself as such.

---

## 8. Response conventions worth knowing

- **Money is decimal strings**, never JSON numbers — a double cannot hold `0.1`. `formatted` is
  display sugar in the store's locale; never parse it. It is the amount the customer is shown: net for
  a customer group in B2B mode, gross for B2C (and for B2B when the store shows gross to B2B customers
  too); guests get the default customer group's mode.
- **A top-level `total` is a count** (`list_products`, `list_saved_carts`, and the entity API's
  matching-records-before-paging). One cart line's money is **`lineTotal`** — not `total`, which would
  collide with the count convention, and not `price`, which a reader would take for the unit price.
- **A price key that may not be shown is absent, not zero.** Test for absence.
- **Every question says what it takes**: `selectionFormat`, a sentence ("One answer id from
  `answers`.", "A whole number from 50 to 400, digits only, e.g. 300."). A value of the wrong kind is
  refused with what is accepted.
- **An argument the tool does not know is named**, not silently dropped: `ignoredArguments` with a
  note listing what the tool takes.
- **`cbx_shop_*` answers are compact JSON** (no indentation) - a configuration is a third the size.
- **Lists page**: `list_quotes` and `list_orders` take `limit` (default 20, at most 100) and `offset`
  and answer `total`, `returned` and, when there is more, `nextOffset`.
- **A tool that succeeds returns a populated object.** An empty payload is reported as an error, never
  as a success — a write that says it worked and did nothing is the worst shape a bug can take.
- **A tool the token's scope does not cover is HTTP `403`**, with
  `WWW-Authenticate: Bearer error="insufficient_scope", scope="<the scope needed>", resource_metadata="…"`
  — the step-up signal of the MCP authorization section: the token is good, the grant is too narrow,
  and a client can ask its person for more. The body is still the JSON-RPC answer with the tool error
  in words. `401` stays what it was: no token, or one the server does not accept. (A tool that takes
  any of several scopes names none in the header.)

---

## 9. Store settings

The **Customers' AI Assistants (Agentic Storefront)** group in the store settings, stored in its own
table `#__cbx_config_storefront_mcp` (old name `#__configbox_config_storefront_mcp`) through Kenedo's `storeExternally` — the same pattern
`#__cbx_config_ai` (old name `#__configbox_config_ai`) uses for the chat advisor, and for the same reason: a feature's settings
belong to the feature rather than to an ever-widening `#__cbx_config` (old name `#__configbox_config`) row.

| Column | Default | Governs |
|---|---|---|
| `agent_enabled` | `1` | The whole surface. Off: `getToolDefinitions()` returns nothing and `run()` refuses. |
| `agent_allow_anonymous` | `1` | Whether an unbound token may browse at all. |
| `agent_may_use_cart` | `1` | The eight cart tools, withheld as a set (`getCartToolNames()`). |
| `agent_house_rules` | `NULL` | Appended to the storefront `instructions` at `initialize`. |
| `agent_connection_days` | `30` | `ConfigboxOauthHelper::getRefreshTtl()` — the refresh token's lifetime. |
| `agent_log_level` | `2` | What the agent activity log records: 1 what binds somebody (orders, quotes, approvals, account requests, deletions), 2 also changes, 3 also selections and look-ups (`ConfigboxAgentLogHelper::getRecordedLevel()`). |
| `agent_activity_retention_days` | `90` | How long the agent activity log is kept; `0` = for good (`ConfigboxAgentLogHelper::prune()`). |
| `agent_log_detail_retention_days` | `14` | How long its finest entries (level 3) are kept; `0` = as long as the rest. |

The consent-screen note is **not** a column: it is a `translatable` property (`langType` 130) in
`#__cbx_strings` (old name `#__configbox_strings`), because a customer reads it and should read it in their own language. The
house rules deliberately are not — a model reads those, applies them whatever language it then
speaks, and N translations would be N chances for behaviour to drift.

**Every default preserves what the product did before the settings existed.** The feature shipped
open, and the documentation tells operators there is nothing to switch on; a column defaulting to `0`
would have made that false on every install that ran the migration. These switches take capability
away, deliberately — they do not grant it.

> **Two gates, not one.** Each switch is enforced both by withholding tools from the listing and by
> refusing the call. Filtering `tools/list` alone is not a control: a client can call a tool it never
> listed, from a cached listing or by name. The registry itself is *not* emptied when the feature is
> off — doing that starves `getScopeForTool()`, whose fail-closed path then tells the caller the store
> has a ConfigBox bug when in fact the operator turned the feature off.

**Reading them.** Through `CbSettings::getInstance()->get(…)` like any other setting. That works only
because the settings load was rebuilt on `KenedoModel`: the old implementation ran one flat
`SELECT * FROM #__cbx_config`, a table with none of these columns, so every `storeExternally`
key silently returned `NULL`. `CbSettings::loadExternalSettings()` now asks the model which keys are
external and where each lives, so nothing has to be kept in step by hand — see that method for the
three failure modes it has to survive (re-entrancy, a schema behind the code, and a fresh install).
What it asks the model is kept in the ConfigBox cache as a read plan (`getExternalReadPlan()`: the keys,
the side tables and the query), so a request builds the settings form's ~350 property definitions only
when the cache was purged or the model's files changed; the values themselves are read fresh on every
request.

## 9a. Finding, specifying, limits (since 3.8.43)

**Which products.** The published ones that are in a published product list, as a visitor finds them; `/llms.txt`
and the product feed name the same. A product in no list is reachable by its address only. A store without
a published list, and one whose products the host's own shop shows (Magento), names every published
product. The event `onCbxStorefrontProducts` changes the selection.

**The catalogue.** `cbx_shop_list_products` searches (`query`: every word has to occur in the title,
an identifier or the description; title and identifier matches first) and pages (`limit` 1-100,
default 25; `offset`; the answer's `nextOffset` is `null` on the last page). Each product carries, on
top of the runtime projection: `description`, `url`, `imageUrl`, `identifiers` (`gtin`, `mpn`,
`brand`, `eclass`, `unspsc` - only what the store filled in, in the product form's *Identifiers for
purchasing systems* group), `orderUnit` (UN/ECE Rec. 20), `leadTimeDays` and `baseWeight`.
**`leadTimeDays` is the product's dispatch time, not the configuration's** - the store keeps one
figure per product. The tool declares an `outputSchema`, and every tool result that is a JSON object
is also returned as `structuredContent`.

**A product priced by its configuration is not free.** Many configurable products have no price of
their own: the base price is 0 and every figure comes from the answers. Such a product carries
`priceDependsOnConfiguration: true`, a `basePrice` with no figure (`net` and `gross` `null`) instead of
0.00, and `fromPrice` - what the configuration a customer starts with (the product's preset answers)
costs, priced by the engine. `fromPrice` is the STARTING configuration, not a search for the cheapest:
other choices can cost more or less. It is absent when that configuration costs nothing (a product
with no preset answers, or no prices at all). Every other product has
`priceDependsOnConfiguration: false` and its `basePrice` as before. All three sit behind the same price
gate as `basePrice`. The figure is computed once per product and currency on a throwaway cart
position (`ConfigboxConfiguratorApiHelper::getFromPrice()`, as a new visitor in the store's default
customer group) and cached until the next cache clear. The runtime API's product projection
(`getStructure`, `startConfiguration`), the product page's JSON-LD offer (`minPrice` = the from price,
no offer at all rather than a price of 0) and `/llms.txt` ("from …" or "price depends on the
configuration") say the same.

**Without a token.** A store that sets the system variable `storefront_public_catalog` to `1` answers
the read tools for a caller that sends no `Authorization` header: the shared public user, public
prices, read-only, limited by `mcp_public`. It also needs `agent_enabled` and `agent_allow_anonymous`.
A caller that does send a header is never downgraded - a bad token stays a `401`.

**Discovery.** Four public documents, served by `src/Api/Controllers/DiscoveryController.php`; every host reads their
addresses from `src/Framework/Http/EndpointAddresses.php`. All answer 404 while the add-on `ai` or `agent_enabled` is off:

| Address | What |
|---|---|
| `/llms.txt` | Plain-text signpost: the MCP endpoint, how to authenticate, the products with prices as a visitor sees them (net or gross, labelled). |
| `/.well-known/ai-catalog.json` | The catalogue for assistants (Agentic Resource Discovery 1.0, `application/ai-catalog+json`): one entry, the storefront's MCP server, with 2 to 5 sample questions, leading to the card below. From 4.2. |
| `/cbx-api/mcp/server-card` | The MCP server card in the format of the server-card extension (SEP-2127, experimental; `application/mcp-server-card+json`): name, version, description, `remotes`. No tools, nothing about signing in. Before 4.2 this address gave the card of the next row. |
| `/.well-known/mcp.json` | CBX's own, older card: endpoint, transport, protocol revisions, authentication, the tools. Unchanged. |

The first two are built by `src/Agents/Discovery/` as a visitor who is not signed in sees the store, carry an `ETag` and
answer 304. Each storefront page with a part of CBX links to the catalogue in its head (`<link rel="ai-catalog">`). The back
office's MCP server is in neither. In a folder (`example.com/shop`) both name the full addresses, but a program looks for the
catalogue at the root of the domain, so only the link leads there; and the sign-in documents (`helpers/oauth.php`) and
`mcp.json` leave the folder out, so an assistant cannot sign in to such a store. How a store changes the documents:
[what assistants can find out about your store](../customization/cbx_assistant_discovery.md).

The product page's schema.org JSON-LD (store setting *structured data*) gains `url`, `gtin`, `mpn`,
`brand` and an `Offer` - the offer only for a visitor who may see the price.

**Protocol revisions.** `2025-06-18`, `2025-03-26` and `2024-11-05` with the `initialize` handshake,
and `2026-07-28` without one: `server/discover` answers what the server speaks; a request that names
its revision in `_meta["io.modelcontextprotocol/protocolVersion"]` gets `resultType` (and `ttlMs` /
`cacheScope: "private"` on `tools/list`); an unknown revision is HTTP 400 with JSON-RPC `-32022` and
the supported list; a `MCP-Protocol-Version` header that disagrees with the body is 400 / `-32020`;
an unknown method is 404 / `-32601` for such a request. Older clients see no difference. Not
implemented from that revision: `Origin` validation, `Mcp-Method` / `Mcp-Name` header checks and
`x-mcp-header` parameters (the server reads the body).

**A specification in one call** (`helpers/storefrontspec.php`; composed from the single-step tools,
so every answer passes the same rules):

| Tool | Does |
|---|---|
| `apply_selections` | Several answers at once. Each is reported `accepted`, `refused` (with the store's reason), `changed_later` (accepted, then replaced or cleared by a later answer) or `skipped` (`stop_on_refusal`). `otherChanges` lists questions nobody named whose answer moved. Nothing is rolled back. |
| `configure_from_code` | A configuration code from this customer's (or their company's) quotes and orders becomes a configuration again, reported the same way. Codes on nobody's document of theirs are "not found" - a code is not a key to somebody else's configuration. |
| `compare_configurations` | Two to five configurations side by side: one row per question, `differs`, each one's price and code. |
| `reorder` | An earlier order back into the cart at today's prices; each line says what it cost then and now, and a line whose answers are no longer accepted is left out with its `cartPositionId`. |

The **configuration code** is the product's code pattern filled in (`configuration_code_pattern`,
question internal names and answer SKUs). It is frozen onto quote and order lines
(`configuration_code`), printed on the documents and returned as `configurationCode`.

**Limits and approvals** (the services under `src/Customer/Mandates/`, `src/Customer/BuyingCompanies/` and `src/Sales/Approvals/Company/` (old names: `ConfigboxCommerce2Mandate` in `helpers/commerce2mandate.php`); Commerce 2). Three things can cap what is
ordered, and the lowest wins: the connection's own ceiling (see the tokens doc §12), the person's
per-order limit in their company, and their monthly limit there. A company (`/…controller=commerce2company`
in the storefront) has members with the roles *buyer*, *approver* and *administrator*. An order above
a limit is not refused: `cbx_shop_place_order` / `accept_quote` answer `ordered: false,
awaitingApproval: true` with the reason, the limit and an `approveUrl` (`place_order` also with
`quotedCartId`, the cart it was placed from - the agent activity log links the steps that led to it); the quote waits; the
approvers are mailed (webhook `quote.approval_requested`). An approver decides on the quote page or
with `cbx_shop_decide_approval` (`list_approvals` shows what waits) - within their OWN limit, and
never their own request. A connection's ceiling is lifted by the customer in person, never by the
connection. `cbx_shop_get_account` states all of it under `orders.mandate` and `company`.
`cost_center` is an argument of `request_quote`, `accept_quote` and `place_order` and is printed on
the documents; an order's `documentUrl` is its confirmation as a PDF.

**Who may use an agent, the customer's own limits, the store's approval** (since 3.8.58;
[agent access and order approval](com_configbox_agent_access_and_order_approval.md)). A call for an
account that may not use agents is answered `403 AGENT_USE_NOT_ENABLED` - the connection is not
ended. A connection has no limit unless the customer set one (per order, per calendar month:
`orders.mandate.connectionPerMonthNet`, `connectionOrderedThisMonthNet`; reason
`connection_month_limit`). Where the store holds agent orders (`orders.storeApproval: "hold"`),
`place_order` and `accept_quote` answer `ordered: false, awaitingStoreApproval: true` and the quote
carries `storeApproval: {status, note, decidedAt}`. Quotes and orders say `placedByAgent`. On a host
that owns cart or checkout the matching tools are not offered.

## 10. Where the pieces live

| What | Where |
|---|---|
| The tools | `helpers/storefrontmcp.php` (`ConfigboxStorefrontMcpHelper`) |
| The buying tools (quotes, orders, addresses, sales partners) | `helpers/storefrontcommerce.php` (`ConfigboxStorefrontCommerceHelper`) |
| Identity binding, the storefront area, the isolation rule | `src/Api/Tokens/` (`TokenRows`, `TokenScopes`); `helpers/apitokens.php` forwards |
| MCP wiring — scopes, annotations, definitions, dispatch | `helpers/mcp.php` |
| Transport handover, audience validation, the 401 and 403 challenges, the per-connection request limit | `src/Api/Controllers/ApiV1Controller.php` (`handleMcp()`, `answerMcp()`, `refuse()`) |
| Ending a connection, cleaning up registered clients, client names | `helpers/oauth.php` (`endConnection()`, `prune()`, `sanitiseClientName()`) |
| Projections — structure, configuration, availability, cart | `helpers/configuratorapi.php` |
| The OAuth authorization server | `helpers/oauth.php`, `src/Api/Controllers/OAuthController.php` |
| Discovery routing (`.well-known` → oauth controller) | the host's system plugin (`matchOauthDiscovery()`) |
| The customer's connections and revocation | `helpers/apiactivity.php` |
| The agent activity log (recording, the customer's list) | `helpers/agentlog.php`, `views/accountagentactivity/` — see [Agent activity log](com_configbox_agent_activity_log.md) |
| The settings group | `src/Store/Models/ConfigModel.php` (the `agent_*` propdefs) |
| Catalogue search and projection, JSON-LD, `llms.txt`, the older server card | `helpers/storefrontcatalog.php`, `src/Api/Controllers/DiscoveryController.php` |
| The catalogue for assistants, the server card, the link in the page | `src/Agents/Discovery/` |
| Batch selections, codes, comparison, reorder | `helpers/storefrontspec.php` |
| Roles, limits, approvals | `src/Customer/BuyingCompanies/`, `src/Customer/Mandates/`, `src/Sales/Approvals/Company/`, `src/Customer/Controllers/Commerce2CompanyController.php` |
| The dealer tools (also the advisor's) | `helpers/dealertools.php` (`ConfigboxDealerTools`), on `helpers/partnerlocator.php` |
| Rate limits | `helpers/ratelimit.php` |
| PunchOut (OCI / cXML) | `helpers/punchout.php`, `src/Api/Controllers/PunchOutController.php` - see `com_configbox_punchout.md` |
| Their storage | `helpers/updates/3.8.22.php` (`#__cbx_config_storefront_mcp`) |
| Reading them | `classes/CbSettings.php` (`loadExternalSettings()`) |

## 11. See also

- [The back-office MCP server](com_configbox_mcp_server.md) — authoring the catalog, running the store
- [API tokens and scopes](com_configbox_api_tokens_and_scopes.md)
- [The runtime API](com_configbox_runtime_api.md) — the same engine over plain HTTP, no MCP
- [API surfaces](com_configbox_api_surfaces.md) — which surface answers what
- [The agent journal and the feedback gate](com_configbox_agent_journal_and_feedback.md)
- Admin Guide: [Let your customers' AI assistants shop](../admin-guide/ai-assistant/let-your-customers-ai-assistants-shop.md)
- For customers: [Connect your AI assistant to the shop](../customer-guide/connect-your-ai-assistant.md)
- Admin Guide: [Let customers use their own AI assistant](../admin-guide/ai-assistant/let-customers-use-their-own-assistant.md)
