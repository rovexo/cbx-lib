# Feature checklist: what every platform must prove

> **Status:** first draft, 2026-12-12, by the cbx-joomla session. Joomla column filled in from the
> suite as it stands in the working tree (157 spec files, 933 tests, counted with
> `npx playwright test --list`; one of the files, `frontend/shared-accounts`, was added by another
> session while this was written and is not committed yet).
> The Magento column is empty for that session to fill in.
> The WordPress column was filled 2026-12-12 by the cbx-wordpress session. Companion documents:
> [`e2e-adapter.md`](e2e-adapter.md) (how one spec runs on three hosts),
> [`accounts.md`](accounts.md), [`sample-data.md`](sample-data.md),
> [`cli-and-mcp-inventory.md`](cli-and-mcp-inventory.md).

## Purpose

ConfigBox is one component on three hosts. This is the one list of behaviours that must hold on
each of them. It replaces "port the Joomla specs" with "prove these cases": a platform is level with
the others when every row has either a spec or a stated reason why the case does not apply.

It is derived from the Joomla suite (`tests/specs/**` and the index in `tests/docs/SPECS.md`), with
the 933 tests grouped into 225 cases, one per behaviour. The grouping is this document's; the
tests are unchanged.

## How to read it

- **ID** is stable: `<AREA>-<TOPIC>-<NN>`. Never renumber; a retired case keeps its ID and is marked
  retired. Areas are in the legend below.
- **Must be proven** is one sentence. The detail (set-up, action, assertions) is in the spec and in
  `tests/docs/SPECS.md`.
- **Class** says how the case travels:

| Class | Meaning | Where the spec lives |
|---|---|---|
| **L** | Library surface: the cbx-api REST and MCP endpoints, OAuth, controller tasks over HTTP, the console contract. Same code on every host | One shared spec (`cbx/tests/e2e-shared/specs/…`), run by every platform through the adapter |
| **A** | A ConfigBox admin view reached through the host's admin. Same assertions; login, URL and chrome differ | Shared spec, driven through `adapter.admin` (second wave) |
| **S** | A ConfigBox storefront view inside a host page (the configurator, the advisor panel). Same assertions; the page around it differs | Shared spec, reached through `adapter.storefront.productUrl()`. This class is not in the adapter proposal's wording; it is the storefront twin of A |
| **H** | Host seam: cart and checkout hand-off, routing and SEF, menus, host users, host search. The behaviour must hold, but each platform proves it in its own spec | Per platform |
| **J** | Joomla only, with the reason in the row | cbx-joomla |

- **Needs** flags what a case depends on, so a platform can see an expected `n/a` coming without
  this document deciding it:

| Flag | Meaning | Expected consequence |
|---|---|---|
| `C2` | Needs Commerce 2 (quotes, orders, companies, sales partners) | **Magento:** expected `n/a because the host owns checkout` (Commerce 2 is off there). **WordPress:** expected `n/a while Commerce is off`; revisit when it is switched on |
| `CHK` | Needs ConfigBox's own cart, checkout, orders or payments | **Magento:** expected `n/a because the host owns cart and checkout`, replaced by a Magento hand-off case where one makes sense |
| `CUST` | Needs the committed customization set installed (custom question types and friends) | `n/a` on a site without it |
| `AI` | Needs the advisor or assistant configured (an API key, or the suite's stubbed model answers) | Skipped where not configured |
| `OPT` | Opt-in: needs a real provider sandbox account | Skipped by default everywhere |

- **Joomla** names the spec files, relative to `tests/specs/` and without `.spec.ts`, with the number
  of that file's tests that belong to the case in brackets. Every file's numbers add up to its test
  count. A file that covers several cases appears in several rows.

## How a platform session fills in its column

1. For each row write one of:
   - `specs/api/entity-api.spec.ts:refuses a request with no token` (file, a colon, the test title or
     the case ID once titles carry it). Several tests: the file and the count, as in the Joomla
     column.
   - `shared` when the case is proven by the shared spec running on your platform.
   - `n/a because <reason>`: one clause, specific ("the host owns checkout", "Commerce is off",
     "WordPress has no language filter"). A bare `n/a` is not an answer.
   - leave it empty: not proven yet. Empty cells are the work list.
2. Do not edit another platform's column. If a case is wrong or missing, add it to "Proposed
   changes" at the end with your platform's name.
3. An `n/a` is matched by a `test.skip(platform.name === …, 'n/a: …')` with the same reason in the
   shared spec (rule 3 of `e2e-adapter.md`).

## Case IDs in spec titles

- **New and ported specs carry the case ID in the title**: `test('API-REST-03 — creates, reads,
  partially updates and deletes with translations intact', …)`. One test, one case. A case may have
  many tests.
- **Existing Joomla titles pick the ID up when the file is next touched.** Until then this file is
  the map from ID to file. `tests/docs/SPECS.md` keeps its one-row-per-test index and gains the ID
  with the title.
- A test that proves nothing in this list either gets a new row here first, or is not worth writing.

## Area codes

| Code | Area |
|---|---|
| `SMK` | Smoke: the site, the admin and the API are up |
| `HOST` | Host seams that are not checkout: login, menus, routing |
| `API-TOK` | API tokens and the scope model |
| `API-KEY` | API keys customers and sales partners issue themselves, and their boundaries |
| `API-CWH` | Webhooks customers and sales partners register over /my/webhooks, and what a delivery carries |
| `API-REST` | The entity API at `/cbx-api/v1/` |
| `API-DESC` | The generated API description (OpenAPI, Postman, HTML) |
| `API-ROUTE` | API URL routing |
| `API-SHAPE` | Response shapes of controller tasks |
| `API-SESS` | The ConfigBox session |
| `API-RT` | The runtime API: configuring without a browser |
| `API-MCP` | The back-office MCP server |
| `API-SMCP` | The storefront MCP server (shopping as a customer) |
| `API-OAUTH` | OAuth 2.1 for customers' assistants and machine clients |
| `API-HOOK` | Webhooks |
| `API-AGC` | Agent commerce protocols: ACP, UCP, AP2, signed agents |
| `SRCH` | Catalog search and the host's site search |
| `CFG` | The configurator on the storefront: rendering, data, prices, rules, uploads, custom types |
| `CART` | The cart |
| `CHK` | Classic checkout, quotation, payments, PunchOut |
| `C2` | Commerce 2: mode, quotes, orders, payments, companies, sales partners, territories, agents |
| `TZ` | Time zones: UTC storage, the reader's zone |
| `MAT` | Materials lists (BOM) |
| `AI` | The storefront advisor, its journal and recommendations, the back-office assistant |
| `ADM` | ConfigBox admin: views, lists, forms, CRUD tasks, errors, rule and calculation editors |
| `CAT` | Catalog operations: copy, cascading delete, product transfer |
| `CLI` | Console commands |
| `DEMO` | The demo content of a dev site |
| `LIC` | The licence: the signed entitlement, the add-on gates, previews, failed checks |

## The checklist

### Smoke and host seams

| ID | Must be proven | Class | Needs | Joomla | WordPress | Magento |
|---|---|---|---|---|---|---|
| SMK-01 | The storefront home page answers 200. | H | | smoke/site (1); frontend/smoke (1) | | |
| SMK-02 | The automation superuser signs in to the host admin, and the ConfigBox admin answers for that session. | H | | smoke/site (2) | specs/smoke.admin.spec.ts:A1: dashboard renders with the ConfigBox menu (sign-in by global-setup) | |
| SMK-03 | `/cbx-api/` answers, and the test-automation seam is reachable and authorised. | L | | smoke/site (1); frontend/smoke (1) | specs/api.endpoint.spec.ts:ping succeeds with superuser credentials; specs/api-v1.endpoint.spec.ts:the index answers with the store description | |
| SMK-04 | The base fixture is seeded with the expected shape. | L | | frontend/smoke (1) | | |
| SMK-05 | The site serves every content language, and ConfigBox renders in the language of the URL. | H | | smoke/site (2) | n/a because the site is single-language (en_US) | |
| HOST-LOGIN-01 | The customer login form renders; valid credentials sign in; invalid ones do not. | H | | frontend/login (3) | | |
| HOST-LOGIN-02 | A host customer account has its ConfigBox customer row. | L | | frontend/login (1) | | |
| HOST-LOGIN-03 | Admin login: valid superuser credentials give a session; invalid ones do not. | H | | backend/login (2) | | |
| HOST-LOGIN-05 | The host and ConfigBox agree on who is signed in, whichever session ends first: the host's session ended (also by real inactivity past its lifetime) - the top bar, the sign-in page, both areas, a quote, the cart and the configurator all say signed out, and signing in again works; ConfigBox's session expired first - ConfigBox takes the host's customer up again. | H | | frontend/session-agreement (3) | | |
| HOST-LOGIN-06 | The sign-in page of somebody signed in says so, names them and offers Log out, which ends both sessions. | H | | frontend/session-agreement (1) | | |
| HOST-LOGIN-07 | The store's "Sign-in page" setting decides where every Log in link and every login-required page leads (ConfigBox's page or the platform's), with the way back; ConfigBox's page signs into the platform too; a registered-only host menu item leads there; a return to another site is refused. Proven for both settings. | H | | frontend/login-page (10) | | |
| HOST-LOGIN-08 | ConfigBox's sign-in page: field errors next to the field, signed in shows who + their area + Log out (ends both sessions), "New here?" offers only the ways to an account the store has on. Proven for both settings. | H | | frontend/login-page (4) | | |
| HOST-LOGIN-09 | Signing in halfway through: a guest's "Add to a quote" opens the sign-in modal (wrong password marked, closing does nothing), and after signing in the action carries on with the configuration on the page. Proven for both settings. | H | C2 | frontend/login-page (2) | | |
| HOST-LOGIN-16 | Without JavaScript the register and sign-in forms answer with pages: back to the form with the message when it did not work, on with the success message when it did; an API client still gets JSON. | H | | frontend/forms-without-javascript (3) | | |
| HOST-LOGIN-17 | Every form that sets a password (registration, company account request, sales partner application, security page, change with a code) refuses one that does not meet the password rules, says the rules at the field and makes no account. On a host with its own rules for customer passwords (Magento) that host's rules count. | H | | frontend/password-rules-forms (4) | | |
| HOST-LOGIN-18 | A new password (with the e-mailed code, or on the security page) signs the customer out on every other device, "Keep me signed in" included, on pages and on `/cbx-api/`; the device that changed it stays signed in. | H | | frontend/password-ends-sessions (2) | not run yet | not run yet |
| HOST-LOGIN-19 | Signing in and changing the password need the password of the account. | H | | frontend/password-check (4) | not run yet | not run yet |
| HOST-LOGIN-10 | Account security: a customer sets up an authenticator app (QR code and key from the shop, a wrong code refused at the field, ten backup codes shown once); signing in then asks for the app code after the password, refuses a wrong one and signs in with the right one; a backup code signs in once and is refused the second time. | H | | frontend/account-security (2) | not run yet (own factor store, wiring in the WordPress session) | not run yet (own factor store, wiring in the Magento session) |
| HOST-LOGIN-11 | The store's second-step policy per kind of account: required - signing in leads to Account security without "Not now" and the area sends every tab back there until a factor is set up, then Continue leads on; recommended - the prompt can be dismissed and stays away. | H | | frontend/account-security (2) | not run yet | not run yet |
| HOST-LOGIN-12 | Passkeys: added under Account security (named, renamed, removed) and signing in with one needs no password. | H | | frontend/account-security (1) | not run yet | not run yet |
| HOST-LOGIN-13 | Staff reset the second step of a customer who lost access on the customer record (factors listed without secrets, a reason required, the reset logged with who and why, the customer asked to set up again); a regional sales manager can do it for their partner's people only with the store's switch on. | H | C2 | frontend/account-security (2) | not run yet | not run yet |
| HOST-LOGIN-14 | An AI agent's OAuth sign-in asks for the second step before the consent card, and gives no consent card to an account that must set one up first. | H | | frontend/account-security (1) | not run yet | not run yet |
| HOST-LOGIN-15 | ConfigBox's own factor store (the platforms without one of their own): the authenticator secret encrypted at rest and each code accepted once, backup codes stored as keyed hashes and each used once, passkeys ES256 (a real browser ceremony) and RS256 verified on the server, and refused for another origin, another RP ID, a counter that does not grow, a reused challenge or another user's passkey. | H | | api/account-security-own-store (5) - through the standalone platform | not run yet | not run yet |
| HOST-MENU-01 | A product list is reachable through the host's navigation, shows its products, and its Configure link opens the configurator under a readable URL. | H | | frontend/product-list (4); frontend/full-product (1) | | |
| CFG-MEDIA-01 | The product page shows the gallery as an accessible slideshow (ARIA pattern, buttons, small pictures, keyboard, swipe, large view, phone layout); a video pauses, YouTube is told to pause and an embed is unloaded when the slide changes; YouTube and embeds load nothing before play; agents get the items with absolute URLs and the JSON-LD lists the pictures. | S | | frontend/product-media-gallery (10) | | |
| HOST-MENU-02 | The sales partner area and the account request page can be placed in the host's navigation. | H | C2 | frontend/commerce2-partner-pages (1) | specs/partner-area.frontend.spec.ts:P4: the navigation leads there - Become a sales partner, Partner area, Log in | |
| HOST-ACCT-01 | The shared accounts of `accounts.md` are made and repaired by one idempotent set-up, and each signs in and lands where its role puts it: the partner area, the company account page, the waiting request. | H | C2 | frontend/shared-accounts (4) | | |
| HOST-USER-01 | `createPlatformUser()` makes a host account in the person's language, without a host mail when asked, and without a shop customer. | H | | cli/platform-user (1) | | |
| HOST-USER-02 | A taken address answers `email_taken` with the existing id, a broken one `email_invalid`; nothing throws. | H | | cli/platform-user (1) | | |
| HOST-USER-03 | A chosen password is set through the host's `changeUserPassword()` and kept as a hash only; an unknown account and an empty password are results. | H | | cli/platform-user (1) | | |
| HOST-USER-04 | The password rules: at least ten characters (or the host's larger minimum), a letter, a digit, not the address, not a common one, at most 128. | L | | cli/platform-user (1) | | |
| DEMO-01 | The demo catalogue works as the landing page promises: both products listed with base prices, every question offered, the example specification reproducible to the cent, German on the German URL, rules withdrawing and adding what they should. | H | | content/demo-catalog (8) | | |
| DEMO-02 | The demo pages exist in both languages with language-natural URLs, a switcher that stays on the page, and one h1 each. | H | | content/demo-pages (5) | | |
| DEMO-03 | The demo storefront's content pages (about, FAQ, shipping, returns, business, news, contact, legal) exist in English and German, each with one h1 and the "made-up company" notice. | M | | content/demo-storefront (1) | | |
| DEMO-04 | The main menu, the partner bar and the footer columns link the demo pages in both languages; the business page reaches the partner application and the company-account request. | M | | content/demo-storefront (1) | | |
| DEMO-05 | The header search finds catalogue products and the demo content pages, per language. | M | SRCH | content/demo-storefront (1) | | |
| DEMO-06 | The demo contact form (Joomla com_contact) sends its mail, captured by Mailpit. | M | | content/demo-storefront (1) | | |
| DEMO-07 | The demo newsletter sign-up stores the address with its language and sends a confirmation; a repeat is recognised. | M | | content/demo-storefront (1) | | |
| DEMO-08 | The showcase products (awning, sofa, garden house; control cabinet, belt conveyor, service contract) price from their tables (the B2B three also price answers as shares of the table: stainless, quantity breaks, express, term discounts), grey out what their rules rule out with the reason, and swap the preview layers with the selection. | H | | content/showcase-products (10) | | |
| DOCS-TEST-01 | No customization guide claims CBX has no automated tests; they link the overview's "Testing your customization". | L | | content/docs-testing-claims (1) | | |

### API: tokens, entity API, description, routing, shapes, session

| ID | Must be proven | Class | Needs | Joomla | WordPress | Magento |
|---|---|---|---|---|---|---|
| API-TOK-01 | A request without a token, with an invalid, revoked or expired one is refused; a listing never shows a secret; a read token cannot write. | L | | api/entity-api (6) | | |
| API-TOK-02 | Each scope preset (author, fulfilment, insights, operator, everything) sees exactly its tools and is refused, by scope name, outside its area. | L | | api/mcp-http-transport (14) | shared | |
| API-TOK-03 | The REST surface enforces the same scope model as MCP: areas, the filtered discovery index, the store-read floor. | L | | api/mcp-http-transport (4) | shared | |
| API-TOK-04 | Stored credentials (payment methods, payment providers, settings secrets) are never returned by any read. | L | | api/mcp-http-transport (3) | shared | |
| API-REST-01 | Discovery lists the entities, every listed entity and schema URL is served, and the OpenAPI document is 3.1 with unique operation ids. | L | | api/entity-api (3) | | |
| API-REST-02 | Bad requests are refused precisely: unknown entity, record or endpoint 404; bad id and unknown field 400 with the name; wrong method 405 with what is allowed. | L | | api/entity-api (5) | | |
| API-REST-03 | Create, read, partial update and delete work with translations intact, for JSON and form bodies, with method override, paging, filters, singletons, and the same result as the same write through MCP. | L | | api/entity-api (9) | | |
| API-REST-04 | A product tree can be seeded over the API; the write pipeline fills defaults; a parent with children cannot be deleted; a required translatable needs every active language. | L | | api/entity-api-seeding (4) | | |
| API-REST-05 | A zero or false the caller sends is stored as sent; an omitted field gets its declared default; create and update agree. | L | | api/entity-api-falsy-values (6) | | |
| API-REST-06 | A saved question may change type only within its compatible family. | L | | api/question-type-lock (3) | | |
| API-REST-07 | The generated record classes and JSON schemas agree with the records the API really returns. | L | | api/record-shape-contract (2) | | |
| API-REST-08 | Copy, delete and export follow child entries (detail panes) through their parent, once. | L | | api/childentries-walks (5) | | |
| API-REST-09 | A calculation is created and updated with its body - a matrix with its cells, a formula, code (with code:write) - in one transaction, and the configurator prices with it. | L | | api/calculation-body (4) | | |
| API-KEY-01 | A customer's own API key reaches /cbx-api/v1/my (and the MCP endpoint) and nothing else: every back-office REST path - entities, commerce, materials - answers 403 CUSTOMER_KEY_NOT_ALLOWED, decided at the one authentication point. | S | | api/customer-api-keys (1) | | |
| API-KEY-02 | A customer key never reads another customer's quote or order: 404, not 403, and the id is not in its list. | S | | api/customer-api-keys (1) | | |
| API-KEY-03 | A sales partner's key reads and changes its own customers only: another company answers 404 on read and write; a key without the partner scope gets 403. | S | | api/customer-api-keys (1) | | |
| API-KEY-04 | Over MCP a customer key is offered the storefront tools only, and a back-office tool called by name is refused for want of scope. | S | | api/customer-api-keys (1) | | |
| API-CWH-01 | /my/webhooks: create (secret once), list, read, change, pause, test, delete; http, private addresses and unknown events refused; a read-only key may list but not write. | S | | api/customer-webhooks-api (1) | | |
| API-CWH-02 | A partner's end customer's delivery equals its own GET /my/quotes/{id} and never carries the partner's figures; the partner's carries them; a customer who may not see the quote gets nothing. | S | | api/customer-webhooks-api (1) | | |
| API-KEY-05 | A customer key honours its address list (403 ADDRESS_NOT_ALLOWED), carries the per-key rate-limit headers, and stops (401) once revoked. | S | | api/customer-api-keys (1) | | |
| API-KEY-06 | What cannot be issued is refused at its field: a partner preset for a non-partner, more than 365 days, an address that is not one, a key for someone who is not a colleague, a back-office scope. | S | | api/customer-api-keys (1) | | |
| API-DESC-01 | The OpenAPI document is self-contained and truthful: references resolve, every field is described, enums are complete, read schemas match the returned record field for field. | L | | api/api-description (7) | | |
| API-DESC-02 | The export writes a Postman collection and an HTML reference that stand alone, documenting every writable field with examples. | L | | api/api-description (5) | | |
| API-ROUTE-01 | Bare `/cbx-api/…` paths are served as they are, never redirected. | L | | api/cbx-api-language-routing (36) | shared | |
| API-ROUTE-02 | The host's own URL rewriting (language prefix, redirects) still applies to content pages and to look-alike paths, and a prefixed API path still reaches the app. | H | | api/cbx-api-language-routing (4) | n/a because single-language site — nothing to redirect (the shared spec skips both redirect tests) | |
| API-ROUTE-03 | MCP answers at `/cbx-api/mcp`, beside the entity API, not under its version. | L | | api/cbx-api-language-routing (2) | shared | |
| API-SHAPE-01 | The response shapes of the legacy controller tasks are what clients rely on today (characterization). | L | | api/response-shapes.characterization (6) | | |
| API-SHAPE-02 | The target response contract: one envelope, problem details on refusals, no redirects on API calls (partly `fixme` until built). | L | | api/response-shapes.contract (8) | | |
| API-SESS-01 | Overlapping requests on one ConfigBox session lose nothing, run in parallel, and expired sessions are neither handed back nor kept. | L | | api/session-concurrency (10) | | |
| API-CSRF-01 | A task that changes something answers only a POST carrying the session's form token: the reported GET `user/removeOrder&cid[0]=<id>` (as an image or a link from another site) and a POST without or with a forged token are refused (405 / 303 away / 403 `FORM_TOKEN_INVALID` with the current token in `meta.formToken`) and the order stays; the account page's Remove form with the token removes it. | L | CHK | api/request-guards (1) | | |
| API-CSRF-02 | Storefront and back-office tasks that change something (a table of 22 storefront and 18 back-office tasks) refuse a GET (405 `METHOD_NOT_ALLOWED`) and a POST without the token (403 `FORM_TOKEN_INVALID`). | L | | api/request-guards (2) | | |
| API-CSRF-03 | The runtime API keeps working for an API client with a cookie jar and no token, and refuses the same POST from a browser on another site; the add-to-cart link works on the shop and is refused from another site; the page's script sends the token and recovers from a stale one by sending again with the token the refusal brings. | L | | api/request-guards (3) | | |
| API-CSRF-04 | The storefront customer form saves the visitor's own record only: a posted record id, host account link or customer group is ignored (`user/store`, `rfq`, `saveorder`, `checkout/storeOrderAddress`). | L | | api/request-guards (1) | | |

### API: runtime (headless configurator)

| ID | Must be proven | Class | Needs | Joomla | WordPress | Magento |
|---|---|---|---|---|---|---|
| API-RT-01 | A product can be configured end to end with an HTTP client and a cookie jar, and the cart follows that session. | L | CHK | api/headless-configurator.characterization (2); api/headless-configurator.journey (2) | | |
| API-RT-02 | Each runtime step (add, structure, selection, missing selections, cart, cart mutations) answers in its contract shape. | L | CHK | api/headless-configurator.contract (5) | | |
| API-RT-03 | The runtime API refuses what is wrong, with problem details: an answer the question lacks, a question of another product, finishing with a required question open, an inactive language; and reads an empty cart as empty. | L | | api/headless-configurator.journey (7) | | |
| API-RT-04 | Explain, preview and dependencies: why a question is blocked, what a selection would change without committing it, which questions gate which. | L | | api/configurator-discovery (8) | | |
| API-RT-05 | Price visibility is enforced in the data: a group or product that hides prices ships no price key, on the runtime API and on the advisor's intake. | L | | api/pricing-visibility (4) | | |
| API-RT-06 | `formatted` is the amount the customer is shown: net for a B2B customer group, gross for B2C, and gross for B2B when the store shows gross to B2B customers too. | L | | api/price-display-net-gross (3) | | |
| API-RT-07 | The cart carries the tax rate with its tax: `taxRate` on each line, `totals.taxes` one entry per rate adding up to the items' tax. | L | | api/price-display-net-gross (1) | | |
| CUR-FMT-01 | A price shows the currency symbol where the language writes it: before the amount in English, after it in German (`CURRENCY_FORMAT_PATTERN`). | L | | api/currency-format-per-language (1) | | |
| CUR-FMT-02 | Every language pack sets its country's symbol position (after the amount for the continental packs and fr-CA, before it for nl-NL, pt-BR, tr-TR). | L | | api/currency-format-per-language (1) | | |
| CUR-FMT-03 | A price groups its thousands the way the language does (en `1,234.50`, de `1.234,50`, fr `1 234,50` with U+202F). | L | | api/currency-format-per-language (1) | | |
| CUR-FMT-04 | Every pack's decimal mark and thousands separator match CLDR for its locale. | L | | api/currency-format-per-language (1) | | |
| CUR-FMT-05 | A negative price puts its minus in front of the whole price (`-€ 172.20`, `-172,20 €`), never between symbol and number. | L | | api/currency-format-per-language (1) | | |
| ADM-NUM-01 | A back-office number field shows the admin's notation with thousands separators, and reads what is typed in either notation (German `1.234,50` is 1234.5, `12,5` is 12.5; English `1,234.50` is 1234.5). | A | | backend/admin-number-notation (2) | | |
| SEG-01 | A URL segment made from a title writes letters in plain Latin (German, Polish, Czech, Turkish, Nordic, Cyrillic); a stored one is never rewritten. | L | | api/url-segments-transliteration (2) | | |
| SEG-02 | Every product list has one readable address per language (its menu item's, behind the main list's, or the component's); old addresses redirect once, scripts and forms never. | L | | frontend/product-list-addresses (6) | | n/a because Magento has no product list page |
| SEG-03 | A product and a list never share a word in a language, nor have one of the shop's pages; the back office says when a typed word was taken. | L | | frontend/product-list-addresses (3) | | |
| SEG-04 | Every earlier word of a product, page or list leads to it in one hop, also after a change through the API; going back to an earlier word gives no loop. | L | | frontend/product-list-addresses (2) | | |

### API: back-office MCP

| ID | Must be proven | Class | Needs | Joomla | WordPress | Magento |
|---|---|---|---|---|---|---|
| API-MCP-01 | MCP over HTTP authenticates with a bearer token, refuses GET, and offers the same tools with the same schemas as the stdio transport. | L | | api/mcp-http-transport (6) | shared | |
| API-MCP-02 | JSON-RPC errors are JSON-RPC errors: notifications get 202, a malformed body a parse error, a batch a named refusal, an unknown method -32601. | L | | api/mcp-http-transport (4) | shared | |
| API-MCP-03 | Every tool carries all four annotations, the destructive and open-world sets are exactly the intended ones, and an unknown tool is refused. | L | | api/mcp-http-transport (4) | shared | |
| API-MCP-04 | Transfer tools refuse absolute paths and traversal, and say "required" for a missing path. | L | | api/mcp-http-transport (3) | shared | |
| API-MCP-05 | A singleton entity is offered for update only. | L | | api/mcp-http-transport (1) | shared | |
| API-MCP-06 | The install and its customization describe themselves: versions, both migration tracks, stock and custom question types, condition types. | L | | api/mcp-http-transport (5) | | |
| API-MCP-07 | MCP answers in JSON when the host compresses its output. | J | | api/mcp-output-compression (1) | n/a because gzip is a Joomla global setting | |
| API-MCP-08 | The stdio `--read-only` grant lets read tools work and refuses write tools. | L | | api/mcp-read-only-grant (3) | | |
| API-MCP-09 | A long-lived MCP session sees changes made by other processes, and its own writes are visible to them. | L | | api/mcp-session-freshness (5) | | |
| API-MCP-10 | A product can be built, read back and deep-deleted entirely through MCP; every field described as writable is; shared records survive. | L | | api/mcp-product-lifecycle (5) | | |
| API-MCP-11 | Rules authored through MCP are honoured by the configurator; compound and negated rules round-trip; meaningless rules are refused. | L | | api/mcp-rules (6) | | |
| API-MCP-12 | Formula, matrix and code calculations authored through MCP evaluate correctly; invalid code and unfit matrix axes are refused. | L | | api/mcp-calculations (9) | | |
| API-MCP-13 | Product verification reports reachability, blockers and silent-zero calculations, and leaves no scratch data behind. | L | | api/mcp-product-verification (6) | | |
| API-MCP-14 | Product transfer over MCP: export, check, import with acknowledged warnings, id clashes, and `code:write` required exactly when code would change. | L | | api/mcp-product-transfer (9) | | |
| API-MCP-15 | An image is attached from a URL only from the public internet, over http(s), when the bytes are an image the field accepts, without disturbing the record. | L | | api/mcp-attach-image (6) | shared | |
| API-MCP-16 | The customer entity speaks the current field names and belongs to the customers area. | L | | api/mcp-customer-entity (3) | | |
| API-MCP-17 | The materials tools resolve a configuration and check a list, as reads. | L | | api/mcp-materials (4) | shared | |

### API: storefront MCP, OAuth, webhooks, search

| ID | Must be proven | Class | Needs | Joomla | WordPress | Magento |
|---|---|---|---|---|---|---|
| API-SMCP-01 | Storefront and back office are isolated both ways: the public tier sees five read tools, a back-office token sees no shop tool, storefront scopes cannot be mixed, and a write needs a bound customer. | L | | api/mcp-storefront (7) | | |
| API-SMCP-02 | A customer-bound token sees the full shop tool set, can run the configurator, and sees prices according to the customer's group. | L | | api/mcp-storefront (3); api/pricing-visibility (1) | | |
| API-SMCP-03 | A configuration survives across stateless calls and lands in one cart. | L | CHK | api/mcp-storefront-statefulness (3) | | |
| API-SMCP-04 | The availability view lists what can still be picked, agrees with the structure, and tracks selections cheaply. | L | | api/mcp-storefront-availability (5) | | |
| API-SMCP-05 | The catalogue is searchable and pageable, findable by article number, can be opened to token-less callers with a rate limit, and announces itself (`llms.txt`, server card, protocol revisions). | L | | api/mcp-storefront-catalog (5) | | |
| API-SMCP-06 | A whole specification is applied in one call and reported answer by answer; a configuration code becomes a configuration again, and an order can be repeated. | L | CHK | api/mcp-storefront-catalog (2) | | |
| API-SMCP-07 | No product in the catalogue reads as free: a configurable product with no price of its own says `priceDependsOnConfiguration` and carries a `fromPrice` instead of 0.00; the demo products have a SKU, a finished description and the store's tax. | L | | api/mcp-storefront-catalog (1) | | |
| API-SMCP-07 | The store's agent settings are honoured: enabled, may use cart, allow anonymous, house rules, and browsing is recorded as activity when the store records everything. | L | | api/agent-storefront-settings (6) | | |
| API-SMCP-08 | A customer sees what their assistant did and can revoke it; nobody can revoke another's. | L | | api/customer-connected-assistants (3) | | |
| API-OAUTH-01 | OAuth 2.1 with PKCE: discovery from a 401, sign-in and consent, code exchange, no replay, refresh rotation, a token limited to the storefront tools and the customer's prices, and an order cap that survives a refresh. | L | | api/oauth-flow (9) | | |
| API-OAUTH-02 | The token endpoint is rate limited. | L | | api/mcp-storefront-mandate (1) | | |
| API-OAUTH-03 | Turning an assistant off ends the connection: every access token of that client for that customer, its refresh tokens and a consent not yet exchanged stop; another customer's connection of the same client does not; the account page lists the connection once; consenting again connects again. | L | | api/oauth-connection-lifecycle (1) | | |
| API-OAUTH-04 | Turning a machine client off sticks: its secret gets no new token. | L | | api/oauth-connection-lifecycle (1) | | |
| API-OAUTH-05 | The MCP request limit counts the connection (client and customer): a new access token does not reset it, another connection of the same customer has its own count. | L | | api/oauth-connection-lifecycle (1) | | |
| API-OAUTH-06 | A tool call the token's scope does not cover is HTTP 403 with a `WWW-Authenticate: Bearer error="insufficient_scope"` challenge naming the scope and the resource metadata; no token and a wrong token stay 401, the first naming the scope to ask for. | L | | api/oauth-connection-lifecycle (1) | | |
| API-OAUTH-07 | Authorization responses carry `iss` (RFC 9207), on success and on error, and the metadata says so. | L | | api/oauth-connection-lifecycle (1) | | |
| API-OAUTH-08 | A client's self-chosen name is stored as one short line of plain text and shown as what the application calls itself, unchecked, next to where it sends the customer back to; the account page marks it. | L | | api/oauth-connection-lifecycle (1) | | |
| API-OAUTH-09 | The scheduled clean-up removes self-registered clients nobody ever authorized (after a day) and those without a live token unused for 90 days, and expired authorization codes; live and store-made clients stay. | L | | api/oauth-connection-lifecycle (1) | | |
| API-AGENT-01 | Who may use an AI agent is one gate: every customer or only enabled accounts, one account can be blocked; it answers on the consent card, at the token endpoint (also for machine clients) and on every MCP call with 403 `AGENT_USE_NOT_ENABLED`; a connection is never ended by it and works again with the same tokens once the account may. | L | | api/agent-access-and-order-approval (3) | | |
| API-AGENT-02 | A customer's request to use an AI agent is mailed to the store and confirmed, queued, approved (account enabled, how-to mailed) or declined with a note; decided once; a declined customer may ask again. | L | | api/agent-access-and-order-approval (1) | | |
| API-AGENT-03 | No limit is imposed: consent needs no figure. The customer's optional limits per connection - per order and per calendar month - park an order above them for the person's own approval; the connection cannot approve itself; orders and quotes say which agent placed them. | L | | api/agent-access-and-order-approval (2) | | |
| API-AGENT-04 | A store can hold agent orders: the agent reads `awaitingStoreApproval`, staff approve (order made, note kept) or decline (nothing ordered, note shown, retry refused), the customer is mailed; the customer's limit comes before the store's approval. | L | | api/agent-access-and-order-approval (2) | | |
| API-AGENT-05 | A host platform that owns cart or checkout takes the matching storefront tools away unless it opens ordering to agents. | L | | api/agent-access-and-order-approval (1, through a seam) | | |
| API-AGENT-06 | The agent activity log records requests, decisions, limit changes and held, approved and declined agent orders in sentences. | L | | api/agent-access-and-order-approval (1) | | |
| FE-AGENT-01 | The customer's "AI agents" page - partner-area tab under a translated address, and tab of the customer area linked from the account page - shows what an agent can do, where the account stands in every state, the request form, the address to connect to, the connections with their limits and Turn off. A limit that is no amount is marked at its own field before sending, and so is the server's refusal. | S | | frontend/agent-access-page (4) | | |
| FE-APIKEY-01 | The AI agents page has a section API keys: a sales partner creates a key with a preset (the permission boxes only for "custom"), sees it once with Copy, and finds it listed with its preset and last use; the key works. The help downloads the account Postman collection. | S | | frontend/customer-api-keys-area (1) | | |
| FE-APIKEY-02 | The back office lists customer keys (Made by: Customer, Acts as: the account) with a filter; the holder revokes a key in the account and it stops working. | S | | frontend/customer-api-keys-area (1) | | |

| FE-APIKEY-01 | The AI agents page has a section API keys: a sales partner creates a key with a preset (the permission boxes only for "custom"), sees it once with Copy, and finds it listed with its preset and last use; the key works. | S | | frontend/customer-api-keys-area (1) | | |
| FE-APIKEY-02 | The back office lists customer keys (Kind: Customer key, Owner: the person and their partner) with a filter; the holder revokes a key in the account and it stops working. | S | | frontend/customer-api-keys-area (1) | | |
| APIKEY-OV-01 | The API Keys overview lists the store's and the customers' keys with owner (person and company or partner, linked), kind, maker, status and the key's prefix only; filters by owner type, company or partner, status, kind and a search on name or owner narrow it. | S | | backend/api-keys-overview (1) | | |
| APIKEY-OV-02 | Revoking one key from its row asks first (naming it), takes a reason, stops it at once (401); the owner's area says "Revoked by the store" with the reason. | S | | backend/api-keys-overview (1) | | |
| APIKEY-OV-03 | Revoking several ticked keys from the toolbar stops all of them at once. | S | | backend/api-keys-overview (1) | | |
| APIKEY-OV-04 | The closed "How to use the API" panel shows no divider line. | S | | backend/api-keys-overview (1) | | |
| APIKEY-OV-05 | Revoking a system access's API key from the overview ends the whole access (key 401, access revoked, the dialog says so). | S | | backend/api-keys-overview (1) | | |

| FE-CWH-01 | The AI agents tab has a panel Webhooks: a customer makes a webhook (https and public addresses only, private refused at the field), its signing secret shown once. | S | | frontend/customer-webhooks (1) | | |
| FE-CWH-02 | Send test event: the receiver gets webhook.test with a signature that verifies with the secret; the log lists it. | S | | frontend/customer-webhooks (1) | | |
| FE-CWH-03 | A real event (prices released) is queued and delivered with exactly what GET /my/quotes/{id} returns for the customer - nothing of the store's. | S | | frontend/customer-webhooks (1) | | |
| FE-CWH-04 | The customer pauses, switches on and deletes a webhook. | S | | frontend/customer-webhooks (1) | | |
| FE-CWH-05 | Ten failed attempts in a row pause a customer webhook; the customer gets an e-mail and the panel says why. | S | | frontend/customer-webhooks (1) | | |
| FE-CWH-06 | Automation › Customer webhooks lists them; a store pause cannot be undone by the customer; the store deletes one. | S | | frontend/customer-webhooks (1) | | |
| FE-AGENT-05 | The "AI agents" tab is a guide: give the assistant the shop's address (the address and a ready message, each with Copy; no steps per client), what sign-in and each permission mean, own settings, what the store decides (its actual state), things to ask, troubleshooting - worded for a sales partner, a quote-only partner (no ordering) and a direct customer; six languages. | A | C2 | frontend/agent-access-page (3) | | |
| BE-AGENT-01 | Staff set whether AI agents are always allowed, on request or not allowed - for personal accounts, company accounts and sales partners apart, each field showing the cascade - who decides requests, whether agent orders are held and who is told; allow or refuse one account on the customer form (the default names what the levels above say, the cascade under it names the deciding level); approve a request under Account requests; approve and decline held agent orders under Orders; quote and order pages name the agent; with staff deciding, a regional sales manager gets neither queue. | H | | backend/agent-access-backoffice (5) | | |
| BE-AGENT-07 | A customer group's and a company's "AI agent use" show the cascade around them, keep "As the level above" when saved untouched, and override the level above for the customer. | H | C2 | backend/agent-access-backoffice (1) | | |
| BE-AGENT-06 | With the customer's regional sales manager deciding, a request is mailed to that manager and decided by them on their dashboard and Account requests; without a manager it falls back to the store. | H | C2 | backend/agent-access-backoffice (1) | | |
| FE-AGENTNAME-01 | A customer can connect several agents, each with a name of its own (the software's name, numbered from the second), rename one on the page (by XHR; a name taken refused at the field), see the name in the activity, and open each agent's activity with "See what it did"; the page shows the status, then the agents (only when there are any), then the guide. | S | | frontend/agent-names-and-kinds (3) | | |
| FE-AGENTLEVEL-01 | Per connected agent the customer chooses what it may do, in four cumulative steps (See products and prices · Configure products and fill the cart · Configure products and request quotes · Order - within the limits), on the consent card (with the agent's name, highest allowed preset) and on the AI agents page (saved by XHR, applies at the next call); steps above the shop's, the group's or the company's ceiling are greyed out with why; every storefront tool belongs to exactly one step; a call above the step is refused with a sentence naming both steps, recorded as refused and the tool left out of tools/list. | S | | frontend/agent-permissions-and-handoff (5) | | |
| FE-AGENTLEVEL-02 | The AI agents page is built for several agents: the heading counts them, the text says any number can be connected, "Connect another agent" is always above the list, each agent shows name, software, step, connected and last used, Rename and the activity link; an agent without a name asks "Give this agent a name"; the address and message copy fields are equally wide with a 48rem maximum. | S | | frontend/agent-permissions-and-handoff (2) | | |
| FE-HANDOFF-01 | An agent hands a configuration to its person with `cbx_shop_get_handoff_link`: a signed link valid 7 days that opens the configurator in the browser at that configuration (add to cart) or at the cart line (saving updates it), only for the account it was made for (sign-in first if needed), saying "Prepared by your agent <name>"; expired, other-account and closed-cart links refused with a sentence; making and opening are in the agent activity. | S | | frontend/agent-permissions-and-handoff (2) | | |
| FE-AGENTKIND-01 | Who may use an AI agent is a cascade - store setting per kind (personal account, company account, sales partner), customer group, company or sales partner, person - and the most specific level that says something decides: Not allowed refuses the page, the consent and every call; On request shows the request form; Always allowed connects; a person's own word lifts the store's; the page says why in one sentence; the old values of the customer's field migrate. | S | | frontend/agent-names-and-kinds (4) | | |
| API-MA-01 | A company's administrator asks for a system access (a buyer may not); the store is told and the asker and the technical contact confirmed; approval makes a service account that is a buyer of the company with the access's limits; the customer's secret gets a client_credentials token (Basic, post; foreign scope / audience / resource ignored) that shops as the company at its prices. | L | | api/machine-access (1) | | |
| API-MA-02 | A system's order above its limit waits for the company's approver, who places it. | L | | api/machine-access (1) | | |
| API-MA-03 | A new secret ends the old one and every token it fetched at once; the technical contact is told. | L | | api/machine-access (1) | | |
| API-MA-04 | An address list is enforced at the token endpoint (`unauthorized_client`) and on every call (403); invalid entries are refused. | L | | api/machine-access (1) | | |
| API-MA-05 | The PunchOut values on the setup page are this site's, and the cXML URL answers a setup request with a start page and no redirect. | L | | api/machine-access (1) | | |
| API-MA-06 | Ending an access cuts the secret and live tokens off and takes the system out of the company; the store and contact are told. | L | | api/machine-access (1) | | |
| API-MA-07 | "Always allowed": the access is set up at once and the secret comes back once; the store's queue stays empty. | L | | api/machine-access (1) | | |
| API-MA-08 | "Not allowed" (blocked account; the per-kind setting where present) offers nothing and files nothing. | L | | api/machine-access (1) | | |
| API-MA-09 | A replaced secret keeps working for the overlap the company chose (none, 1 h, 1 d, 3 d, 7 d), and so do its tokens; without one the replaced secret is refused at once. | L | | api/machine-access (1) | | |
| API-MA-10 | `private_key_jwt` (RFC 7523): PEM or JWKS, RS256/ES256; replay, audience, expiry and a wrong key refused; short keys and private-address JWKS refused; AS metadata. | L | | api/machine-access (1) | | |
| API-MA-11 | API-key mode (`X-CBX-Api-Key`) on MCP and REST with the same address list; renewing ends the old key; switching back drops it. | L | | api/machine-access (1) | | |
| API-MA-12 | A sales partner's system above its limit: the partner's colleague approves and the order is placed. | L | | api/machine-access-systems (1) | | |
| API-MA-16 | Under "Employees see: only their own": an ordinary colleague sees a partner system's quote while it waits for their approval and afterwards (quote and order), not the system's other quotes; whoever set the system up sees all it raised. | L | | api/machine-access-systems (1) | | |
| API-MA-17 | On a sales partner's quote an employee who only approves it (it waits for their decision, or they decided it) reads it with the approval decision, without the deal panel or "Your price to the customer"; saving a price or the deal is refused for them, by the same check that decides what the page shows. | L | | api/machine-access-systems (1) | | |
| API-MA-13 | OCI PunchOut set up by the customer: the setup values let the purchasing system in and the cart goes back. | L | | api/machine-access-systems (1) | | |
| API-MA-14 | The five machine_access webhook events are delivered with the access as resource, never a secret. | L | | api/machine-access-systems (1) | | |
| API-MA-15 | A system's calls are agent activity rows with its client id, name and company. | L | | api/machine-access-systems (1) | | |
| API-PO-01 | A cXML OrderRequest that is exactly the transferred cart becomes one Commerce 2 order (PO number, addresses, source punchout); resends never order twice. | L | | api/punchout-orders (1) | | |
| API-PO-02 | Price, quantity, part or line drift, part of a cart, a reused orderID, bad credentials: 406 / 409 / 401 / 400 in cXML. | L | | api/punchout-orders (1) | | |
| API-PO-03 | ConfirmationRequest, ShipNoticeRequest (carrier, tracking) and InvoiceDetailRequest go back to the account's address. | L | | api/punchout-orders (1) | | |
| API-PO-04 | Cancellation (and 409 once shipped), retries on the backoff, the test send. | L | | api/punchout-orders (1) | | |
| API-PO-05 | cXML edit and inspect reopen transferred lines; an unknown line is refused. | L | | api/punchout-orders (1) | | |
| API-PO-06 | The store's supplier network account (SAP Ariba): the buyer's ANID picks the customer, documents go through the network. | L | | api/punchout-orders (1) | | |
| API-PO-07 | Return-address prefixes and https; a replaced PunchOut secret's overlap. | L | | api/punchout-orders (1) | | |
| API-PO-08 | Secure OCI 5.0: INITIALIZE, the browser with SessionId only, RETRIEVEOCI once; an http HOOK_URL refused. | L | | api/punchout-orders (1) | | |
| API-PO-09 | OCI DETAIL / DETAILADD reopen a transferred line. | L | | api/punchout-orders (1) | | |
| BO-PO-01 | The PunchOut and purchase orders screen: the supplier network account (light and dark), an account's settings, test document and Send again, the order form's carrier and tracking number. | S | | backend/punchout-admin (3) | | |
| BO-PO-04 | PunchOut accounts made in the back office: New PunchOut account with a searchable customer list, the secret shown once with the hand-off table, New secret with an overlap, Revoke in the product's dialog (no browser prompt); sign-in works and stops - light and dark. | S | | backend/punchout-accounts-admin (3) | | |
| APIKEY-ACTS-01 | API keys: a key that acts as one customer (searchable customer picker, storefront scopes, order limit) made in the back office, offered only when creating - light and dark. | S | | backend/api-tokens (1) | | |
| MCP-AC-01 | PunchOut accounts and API keys through MCP (the access area): annotations and output schemas, create → list (no secret) → new secret → revoke, no key wider than its maker, the agent activity log without the secret, the back-office assistant at reach Everything. | S | | api/mcp-access-management (6) | | |
| UI-DISC-01 | Expandable panels show it before the click: PunchOut accounts (button + chevron + Show settings), the API reference's field sets, the pricing block's pages (keyboard toggle, no caret when there is nothing to show), More reviews, the phone checkout's order summary, Ask for an access for a system, the AI agents page's More info and New API key with Close; settings group headings, main-menu groups and dashboard items are keyboard buttons with aria-expanded - light and dark in the back office. | S | | backend/disclosure-affordance (10) | | |
| FE-MA-01 | The "Purchasing and ERP systems" part of the AI agents page: request form (empty fields marked), waiting state; the store's card under Account requests and the System accesses list (light and dark); create the secret (shown once), the values for this site, "Check the setup", end the access; a buyer sees who sets systems up and no form; the overlap choice, the sign-in method and the system as a "System" row on the company tab. | S | | frontend/machine-access-page (5) | | |
| BE-AGENT-01 | Staff set who may use an agent, whether agent orders are held and who is told; enable or block one account on the customer form; approve a request under Account requests; approve and decline held agent orders under Orders; quote and order pages name the agent; a regional sales manager gets neither queue. | H | | backend/agent-access-backoffice (5) | | |
| API-HOOK-01 | Store events are POSTed as signed JSON, retried on the schedule, queued when set so, testable by hand, and the API refuses unknown and renamed events and bad URLs; a classic order's payload equals its REST GET. | L | CHK | api/webhooks (4) | | |
| API-HOOK-02 | Every Commerce event carries its resource exactly as `GET /cbx-api/v1/commerce/...` returns it, with `changes` and `context`; a removal carries `resource: null` and `context.before` (quotes, companies, territories, orders, invitations). | L | C2 | api/commerce-webhooks (5) | | |
| API-AGC-01 | ACP and UCP discovery (`/.well-known/acp.json`, `/.well-known/ucp`) and the ACP product feed answer only while their switch is on; the UCP profile publishes the store's signing key, the invoice handler and payment terms. | L | C2 | api/agent-commerce-protocols (1) | | specs/agent-commerce-protocols.endpoint.spec.ts:API-AGC-M2-01 |
| API-AGC-02, 03 | An agent platform checks out for the customer its token is bound to - ACP and UCP create, update, complete on invoice with a PO number (the order's customer reference), cancel, idempotency replay and conflict - and gets the order webhook in its protocol's format and signature. | L | C2 | api/agent-commerce-protocols (3) | | specs/agent-commerce-protocols.endpoint.spec.ts:API-AGC-M2-02, 03, 10 (the webhook's body; its signature headers not: no receiver the container reaches) |
| API-AGC-04 | Invoice through a protocol only for the accounts the store allows (companies by default); delegated card credentials are refused while no published payment provider can charge them. | L | C2 | api/agent-commerce-protocols (1) | | specs/agent-commerce-protocols.endpoint.spec.ts:API-AGC-M2-04 |
| API-AGC-05, 06, 07 | RFC 9421 agent signatures (Web Bot Auth, Visa TAP, Mastercard Agent Pay) are verified against trusted key directories only; the agent is recorded on the checkout and the activity log; forged is refused, unknown recorded as a claim, unsigned refused when required; the activity log names the signed agent. AP2: the store signs each UCP checkout and completes only with the buyer's checkout mandate. The settings save untouched without writing and refuse a non-https key directory. | L | C2 | api/agent-commerce-protocols (3) | | specs/agent-commerce-protocols.endpoint.spec.ts:API-AGC-M2-05, 06, 07 |
| API-AGPAY-01, 11 | The payment handlers ACP and UCP announce (and the Settings panel "Payment methods for AI agents" lists) are derived from the published payment providers that can charge delegated credentials; unpublishing a provider or switching agent payments off removes them everywhere; network tokens only with their switch. | L | C2 | api/agent-commerce-payments (2) | | n/a because the host owns checkout (agents order on invoice) |
| API-AGPAY-02 to 07 | An agent pays for the checkout it completes: ACP delegated token, UCP Google Pay and network token; a decline leaves the order placed and unpaid and a retry pays the same order; 3-D Secure answers requires_escalation with continue_url; the level Quote cannot pay; a refund through the provider shows as the order's refund adjustment. Credentials never reach the ledger. | L | C2 | api/agent-commerce-payments (6) | | n/a because the host owns checkout (agents order on invoice) |
| API-AGPAY-08 to 10 | Every PSP that takes agent credentials sends its documented request: Stripe SPT (preview API) and decline codes, Adyen Google Pay with a 3-D Secure redirect, Mollie, PayPal, Authorize.net, PayU, Saferpay and Braintree Google Pay (mocked PSP HTTP); Stripe test mode live with a Google Pay token, charged and refunded. | L | C2 | api/agent-commerce-payments (3) | | n/a because the host owns checkout (agents order on invoice) |
| API-DOCS-01 | The OpenAPI document, the JSON Schemas, the Postman collection and the Swagger UI page (`/cbx-api/v1/docs`) answer without a key and the page renders the document; the index still needs one; the public texts carry no paths, table names, class names, staff or demo addresses or key-storage detail. | L | | api/api-docs-public (3) | | |
| API-DOCS-04 | `/cbx-api/v1/postman.json` downloads a Postman v2.1 collection of the store: `baseUrl` is the site root, bearer auth reads an empty `cbxToken`; `?for=account` keeps only the index and `/v1/my`. | M | | api/api-docs-public (2) | | |
| API-DOCS-06 | `openapi.json` (and the schema files) are pretty-printed and still valid JSON. | S | | api/api-docs-public (1) | | |
| API-DOCS-07 | The docs page has its own header: store logo, API title and version, base URL with Copy, the Bearer header, links to openapi.json and both Postman downloads; the overview in a fold; Swagger UI below. | M | | api/api-docs-public (1) | | |
| API-RESP-01 | Every response of every operation in the OpenAPI document (and so the API reference, Postman and Swagger UI) has a defined schema - no bare object, no array without items. | L | | api/openapi-response-schemas (1) | | |
| API-RESP-02 | The configurator, cart and login endpoints name a `Runtime*` success shape and describe each of their own failures with the codes it carries. | L | | api/openapi-response-schemas (1) | | |
| API-RESP-03 | The configurator's real answers (start to setSelection) validate against their documented shapes and carry no undocumented key. | L | | api/openapi-response-schemas (1) | | |
| API-RESP-04 | The cart tasks' real answers (finish, read, quantity, copy, edit, remove) validate against their documented shapes. | L | | api/openapi-response-schemas (1) | | |
| API-RESP-05 | Real runtime failures (400, 401, 404, 409, 422) are problem+json at a status the endpoint documents. | L | | api/openapi-response-schemas (1) | | |
| API-RESP-06 | /v1 discovery, entity lists, the commerce index and a commerce list, and a /v1 404 validate against their documented shapes. | L | | api/openapi-response-schemas (1) | | |
| API-RESP-07 | A single entity record read validates against its read schema (fixme: generated read schemas wrong about nulls and enum types). | L | | api/openapi-response-schemas (1, fixme) | | |
| API-COM-01 | Every Commerce resource conforms to the JSON Schema the store serves for it, and GET one equals the list item. | L | C2 | api/commerce-api (1) | | |
| API-COM-02 | Commerce lists filter, page and take `updatedSince`; an unknown filter is 422, an unknown id 404. | L | C2 | api/commerce-api (1) | | |
| API-COM-03 | A quote changes through its resource; an undeclared field is refused naming the writable ones; the quote's entity row refuses writes and names the resource. | L | C2 | api/commerce-api (1) | | |
| API-COM-04 | Resource actions run the back-office services: a company is suspended with a note and made active again. | L | C2 | api/commerce-api (1) | | |
| API-COM-05 | A territory is created and deleted over REST; the delete answers what was removed. | L | C2 | api/commerce-api (1) | | |
| API-COM-06 | Each Commerce resource is guarded by its area's scope; resource schemas are served to every token; the indexes list only what the token may read. | L | C2 | api/commerce-api (1) | | |
| SRCH-01 | The built-in catalog search finds products by name, summary and store-defined fields in every language, keeps its texts between requests, and is the fallback for every AI surface. | L | | api/catalog-search (4) | | |
| SRCH-02 | Where the host has a site search, the catalog is in its index (child-entry properties, per language), and the advisor and the storefront MCP search through it. | H | | api/catalog-search (3) | | |
| SRCH-03 | The host's site search finds products in the visitor's language, by answers and store-defined fields with their weights, and follows renames, unpublishing and deletion. | H | | frontend/site-search (4) | | |

### Configurator on the storefront

| ID | Must be proven | Class | Needs | Joomla | WordPress | Magento |
|---|---|---|---|---|---|---|
| CFG-RENDER-01 | The configurator renders a product's page with its question labels, answers and a text input that takes typing. | S | | frontend/configurator (3) | specs/configurators.frontend.spec.ts (5); specs/cargo-bike.frontend.spec.ts:F1: configurator opens with two pages and prices | |
| CFG-RENDER-02 | Every stock question type renders its own control, pre-selects its default and can be answered. | S | | frontend/configurator-full-product (5); frontend/full-product (3) | | |
| CFG-RENDER-03 | Across pages: the store follows the tab, a question on page 2 greys and un-greys live when page 1 changes, and a selection sends its page id. | S | | frontend/configurator-visibility (3) | | |
| CFG-RENDER-04 | A question a rule reveals on the same page shows its answers as the rules say (one still ruled out stays greyed and disabled) and picks its default, live. | S | | frontend/configurator-revealed-question (1) | | |
| CFG-LAYOUT-01 | The configurator page looks current: underline page tabs (current page in the accent colour, a scrolling bar on a phone with the current tab in view), an image answer's (i) on its title's line that opens without selecting, the product picture as wide as the selections overview. | M | | frontend/configurator-layout (3) | | |
| CFG-SEL-01 | The selections overview beside the product picture has the same heading on every page of a configurator, in every language ("Konfiguration" in German, never the back office's "Auswahlen"). | S | | frontend/configurator-selections-heading (1) | | |
| CFG-DATA-01 | The `#configurator-data` payload carries exactly the contracted keys, at top level and per question and answer. | S | | frontend/configurator-data-contract (3) | | |
| CFG-DATA-02 | The data blob agrees with what is rendered: display values, css classes, translations, selection state, disabled answers, the selections overview, the normalised store. | S | | frontend/configurator-full-product (8); frontend/full-product (2) | | |
| CFG-DATA-03 | A selection response reports auto-selections and cleared selections in their defined shapes. | S | | frontend/configurator-wire-shapes (2) | | |
| CFG-PRICE-01 | A pricier answer raises the running total by its surcharge, each answer shows its surcharge, and a calculation on a slider feeds the price. | S | | frontend/configurator-full-product (3) | | |
| CFG-PRICE-02 | Static, formula, matrix and code prices all compute to the catalogue's exact figures. | L | | api/engine-pricing-and-rules (1); api/cascading-product (1) | | |
| CFG-PRICE-09 | Where quotes have manual pricing (the sales partner's mode, else the store's - guests always the store's), the storefront shows no price - list, product page, configurator (its data, overview and makeSelection answer), cart, JSON-LD, llms.txt - and says "Prices on request"; there is no checkout, only a quote; back on "automatic pricing" the prices return; another partner is unaffected. | L | | frontend/prices-on-request (6) | | |
| CFG-RULE-01 | Rules gate questions on load from the current selections, each in its expected state. | S | | frontend/full-product (3) | | |
| CFG-RULE-02 | A rule cascade opens link by link, collapses as each question is configured to, asks before a chain-breaking change, and limits follow the controlling answer. | L | | api/cascading-product (6) | | |
| CFG-RULE-03 | Rules can read calculated prices, weights, recurring prices, number entries and a total calculation, and follow them in previews and selections. | L | | api/engine-pricing-and-rules (3) | | |
| CFG-RULE-04 | A rule written in the pre-3.8.26 vocabulary still evaluates. | L | | api/rule-vocabulary-tolerance (1) | | |
| CFG-RULE-05 | A question gated on "file is uploaded" follows the upload and its removal. | L | | api/upload-rule-condition (1) | | |
| CFG-RULE-06 | A rule can take a default answer away without clearing its default flag, and the answer is selectable again once the rule holds. | L | | api/advisor-default-availability (2) | | |
| CFG-REQ-01 | A required, unanswered question blocks add-to-cart until it is answered. | S | CHK | frontend/configurator-full-product (1); frontend/full-product (2) | | |
| CFG-UPL-01 | An uploaded file follows its cart position: copied with the line, deleted with it, kept while referenced. | L | CHK | api/upload-file-lifecycle (1) | | |
| CFG-UPL-02 | No answer carries an upload's server path or data-folder location; a record naming a file outside the upload folder is refused, never copied, deleted or frozen into an order; the client's own record sent back keeps the file. | L | CHK | api/upload-file-path-security (5) | | |
| CFG-UPL-03 | A text answer typed and a file uploaded in quick succession, then add to cart at once: both reach the cart line; the upload waits its turn in the selection queue (never two selection requests open at once) and add to cart waits for both. | L | CHK | frontend/upload-selection-queue (1) | | |
| CFG-SAVE-01 | A failed makeSelection is repeated once by itself; a newer answer to the same question replaces it (CFG-SAVE-03). | S | | frontend/selection-not-saved (2) | | |
| CFG-SAVE-02 | An answer that could not be saved stays on the screen, the question says so, and nothing is carted until the server has it - on Magento too, whose own button carts the stored configuration. | S | | frontend/selection-not-saved (2) | | |
| CFG-SAVE-04 | After a lost session the question asks to reload the page; the request is not repeated and nothing is carted. | S | | frontend/selection-not-saved (1) | | |
| CFG-TXT-01 | A free-text answer (or a quotation request comment) with markup or a PDF script shows as text on the cart, configurator and admin order pages, in mails and in the quotation, slip and Commerce 2 documents; no script in it runs while a PDF is made. | L | CHK | api/text-answer-injection (3) | | |
| CFG-CUST-01 | A custom question type declares its fields to rules, formulas and the model; stores a compound selection; a rule and a formula can read its fields. | L | CUST | api/customization (4) | | |
| CFG-CUST-02 | A custom question type renders its own inputs in the configurator and combines them into one selection. | S | CUST | frontend/customization-dimensions (2) | | |
| CFG-CUST-03 | The Beta Calco custom types render, register their modules, convert units, compose their code segments, and report server-side bounds. | S | CUST | frontend/customization-betacalco-types (5) | | |
| CFG-CUST-04 | An order freezes the SKU a question type derives, an answer's SKU, or none, correctly. | L | CUST, CHK | frontend/customization-getsku-freeze (1) | | |
| CFG-CUST-05 | Every stock and custom question type describes its selection format to an AI client, and equal selections store canonically. | L | CUST (2 of 4) | api/question-type-ai-contract (4) | | |

### Cart, classic checkout, payments, PunchOut

On Magento the cart and checkout are the host's. Rows flagged `CHK` are expected `n/a` there; the
Magento session adds its own hand-off cases (configured product into the Magento cart, options and
price on the quote item, order item) under new `CART-` and `CHK-` IDs in "Proposed changes".

| ID | Must be proven | Class | Needs | Joomla | WordPress | Magento |
|---|---|---|---|---|---|---|
| CART-01 | A configured product is added to the cart and shown with its options and price; a fresh session's cart is empty. | H | CHK | frontend/cart (2); frontend/configurator-full-product (1) | specs/cart.frontend.spec.ts (2); specs/cargo-bike.frontend.spec.ts:F3: configured bike reaches the cart with its selections | |
| CART-02 | A cart line can be removed. | H | CHK | frontend/configurator-full-product (1) | specs/cart.frontend.spec.ts:K4: removing the only position empties the cart | |
| CART-03 | Changing a line's quantity on the cart page sticks and reprices line, tax and total in place. | H | CHK | frontend/cart-quantity (2) | specs/cart.frontend.spec.ts:K3: raising the quantity to 2 doubles the line and the grand total | |
| CART-04 | Where a question sets the quantity, the selection sets the line quantity and a cart edit routes back into the configuration. | L | CHK | api/cart-quantity-question (1) | | |
| CART-07 | A text box set as the quantity ordered: the entry is the line quantity, a price table by quantity follows it in the configurator, a cart quantity change writes the entry back and reprices; only whole numbers from 1. | H | CHK | frontend/quantity-pricing (2) | | cbx-magento quantity-question.frontend (1) |
| CART-08 | The ways out of the cart follow the Commerce 2 mode: off the classic buttons only; eval the Commerce 2 button and the classic ones unless the switch screen leaves them out; live the Commerce 2 button only. The tax summary shows each rate once. | H | CHK, C2 | | specs/classic-cart-buttons.frontend.spec.ts (4) | |
| CART-05 | Nobody can copy a line out of another's cart, and an ordered cart refuses every cart operation, legacy links included. | L | CHK | api/cart-guards (3) | | |
| CART-06 | A cart becomes editable again when the visitor returns from an unfinished checkout, and a placed or saved order is never released by a reload or a return. | L | CHK | api/cart-guards (3) | | |
| CHK-ADDR-01 | Checkout shows the address form to a guest with an empty address. | H | CHK | frontend/cart (1) | | |
| CHK-ADDR-02 | Customer fields configured in "Tailor the customer fields" appear, are required or hidden as set, and validate: the message under the field, the focus in the first. | H | CHK | frontend/customer-form (10) | | |
| CHK-RFQ-01 | A quotation request creates the quote order and lands on the thank-you page. | H | CHK | frontend/quote-and-save (1) | | |
| CHK-SAVE-01 | Save-cart registers the customer and keeps the cart on the account. | H | CHK | frontend/quote-and-save (1) | | |
| CHK-PAY-01 | A card payment through the demo provider settles the order, shows the thank-you page and fires tracking once; a decline leaves the order awaiting payment. | H | CHK | frontend/payments-demopay (2) | | |
| CHK-PAY-02 | A signed provider webhook settles an order once, ignores replays, and refuses a wrong amount. | L | CHK | frontend/payments-demopay (2) | | |
| CHK-PAY-03 | On-site card fields and a wallet button pay on the store's own page; a decline leaves the order unpaid. | H | CHK | frontend/payments-demopay-onsite (3) | | |
| CHK-PAY-04 | After payment: a decline returns to a reopened checkout where the method can be switched, the pending page forwards itself when the webhook settles, vouchers show instructions, a half-configured method is not offered, and a thank-you URL for an unpaid order redirects to the truth. | H | CHK | frontend/payments-journey (6) | | |
| CHK-PAY-05 | Bank transfer by Swiss QR-bill shows its instructions, and an admin settling it makes the order paid. | H | CHK | frontend/payments-swissqr (1) | | |
| CHK-PAY-06 | Real provider sandboxes (Mollie, PayPal, Stripe) take a test payment through to a paid order, and a failed one to the failure path. | H | CHK, OPT | frontend/mollie-payment (2); frontend/paypal-payment (1); frontend/stripe-hosted-payment (2) | | |
| CHK-PSEC-01 | The classic card bridges (Stripe, Paymill) print no card data to the browser console, and no classic bridge logs to the console. | H | CHK | frontend/payment-secrets (1) | | |
| CHK-PSEC-02 | A paid classic order keeps no payment credential: not on the order, in no CBX table in plain text, in no log file, not in the payment page; an old order is checked against the method's current key; a deleted method's unpaid orders are listed on the setup checklist and cannot be paid. | L | CHK | frontend/payment-secrets (4) | | |
| CHK-PSEC-03 | Update 3.8.200 removes the credentials older orders kept and is safe to run again; configbox:secrets:rotate re-encrypts the stored credentials after the site secret changed (dry run first, nothing to do on a second run). | L | CHK | frontend/payment-secrets (2) | | cli/secrets-rotate (3, the command only) |
| CHK-PSEC-04 | A classic payment method's stored secret shows as its last four characters with Replace / Remove, never in the page, and saving without touching it keeps it. | H | CHK | frontend/payment-secrets (1) | | |
| CHK-PUNCH-01 | PunchOut: a purchasing system arrives over OCI or cXML, fills a cart, and the cart goes back in that protocol; a turned-off account lets nobody in. | L | CHK | frontend/punchout (3) | | |
| CHK-VAT-01 | Store in the EU: a customer in the store's own country pays VAT, with or without a VAT ID - classic order and Commerce 2 quote. | H | | backend/vat-treatment (1) | | |
| CHK-VAT-02 | A customer in another EU country with a VAT ID of that country pays no VAT; order, cart and quote record `intra_eu_exempt` and the documents print the Article 138 note. | H | | backend/vat-treatment (1) | | |
| CHK-VAT-03 | A VAT ID whose prefix is not the buyer's country does not exempt. | H | | backend/vat-treatment (1) | | |
| CHK-VAT-04 | A consumer in another EU country (no VAT ID) pays VAT. | H | | backend/vat-treatment (1) | | |
| CHK-VAT-05 | Delivery outside the EU is a VAT-free export, VAT ID or not, with the Article 146 note. | H | | backend/vat-treatment (1) | | |
| CHK-VAT-06 | Northern Ireland (UK address, BT postcode, XI VAT ID) counts as EU for goods. | H | | backend/vat-treatment (1) | | |
| CHK-VAT-07 | Greek VAT IDs carry EL: EL exempts, GR does not. | H | | backend/vat-treatment (2) | | |
| CHK-VAT-10 | A Commerce 2 document is taxed by its own customer address (billing: buyer and VAT ID; shipping: place of delivery), not by the session or account that raised it. | H | | backend/vat-treatment (1) | | |
| CHK-VAT-11 | A Commerce 2 document priced in a VAT-free session for a customer who pays VAT is taxed at the line's rate - the freeze adds the tax back, no under-charge. | H | | backend/vat-treatment (1) | | |
| CHK-VAT-13 | A store outside the EU: a customer delivered at home pays tax, VAT ID or not, wherever they are billed - price, cart, quote and order alike; deliveries abroad follow the country flags, a home country flagged "VAT free" stays tax-free. | H | | backend/vat-treatment (6) | | |
| CHK-VAT-19 | A store outside the EU: an order placed tax-free keeps that when its address is stored again (also by signing in after ordering), an open checkout is decided anew, an order without a recorded treatment is read by the old rule. | H | | backend/vat-treatment (3) | | |
| CHK-VAT-12 | The Commerce 2 checkout summary is priced for the address chosen (export: no VAT and the note; domestic: 20 %), follows a change of address, and the order records what it showed. | H | | frontend/commerce2-tax-rates (1) | | |
| CTX-01 | With Commerce on, the cart page shows the tax for the customer's default address and says which address that is. | H | | frontend/commerce2-tax-by-address (1) | | |
| CTX-02 | The Commerce exit screen shows the figures for the addresses in its selects and prices them again when one changes. | H | | frontend/commerce2-tax-by-address (1) | | |
| CTX-03 | The runtime / storefront MCP cart answer is taxed for the default address and names it (`totals.taxBasis`). | H | | frontend/commerce2-tax-by-address (1) | | |
| CTX-04 | A PunchOut cart is frozen for the customer's default address; the cXML message carries the tax (`<Tax>`, export note or "VAT 20%"). | H | | frontend/commerce2-tax-by-address (1) | | |
| AGC-TAX-01 | An ACP checkout session is taxed by its delivery address (US: no VAT and the export note; Austria: 20 %), and the order charges the session's total. | H | | api/agent-commerce-tax-and-discount (1) | | specs/agent-commerce-protocols.endpoint.spec.ts:API-AGC-M2-08 |
| AGC-TAX-02 | A customer-group discount appears in an ACP session as a discount total, and the order charges what the agent was told. | H | | api/agent-commerce-tax-and-discount (1) | | specs/agent-commerce-protocols.endpoint.spec.ts:API-AGC-M2-09 |
| AGC-TAX-03 | The same in a UCP checkout. | H | | api/agent-commerce-tax-and-discount (1) | | specs/agent-commerce-protocols.endpoint.spec.ts:API-AGC-M2-09 |
| AGC-TAX-04 | A UCP checkout delivered to the US carries no VAT and the export note; the order charges its total. | H | | api/agent-commerce-tax-and-discount (1) | | specs/agent-commerce-protocols.endpoint.spec.ts:API-AGC-M2-08 |
| AGC-TAX-05 | The storefront MCP cart answer (cbx_shop_get_cart) is taxed for the customer's default address and names it. | H | | api/agent-commerce-tax-and-discount (1) | | n/a because the host owns the cart (the tool is withheld) |
| CHK-VAT-09 | The back-office order and quote name the treatment. | H | | backend/vat-treatment (1) | | |

### Commerce 2

Every row needs Commerce 2. **Magento: expected `n/a because the host owns checkout`** for the
quote, order, payment and agent rows; whether companies, partners and territories exist there
without checkout is the Magento sales-partner design and is for that session to state.
**WordPress: Commerce is off today.**

| ID | Must be proven | Class | Needs | Joomla | WordPress | Magento |
|---|---|---|---|---|---|---|
| C2-MODE-01 | With Commerce 2 off, the cart shows no exit button and the Commerce 2 storefront controllers do not render. | H | C2 | frontend/commerce2 (3) | | |
| C2-MODE-02 | Switching the mode on makes the cart's exit call to action appear. | H | C2 | frontend/commerce2 (1) | | |
| C2-MODE-03 | The Commerce 2 switch screen renders translated. | A | C2 | backend/commerce2-admin (1) | | |
| C2-ADMIN-02 | An order and a quote save unchanged in the back office; their empty quote/order links stay empty. | A | C2 | backend/commerce2-admin (1) | | |
| C2-QUOTE-01 | A buyer's cart is frozen into a draft quote. | H | C2 | frontend/commerce2 (1) | | |
| C2-QUOTE-02 | Accepting a quote converts it to an order that names its quote. | H | C2 | frontend/commerce2 (1) | | |
| C2-QUOTE-03 | An agent sees the agent card and raises a quote for a customer bound to them. | H | C2 | frontend/commerce2 (1) | | |
| C2-ORDER-01 | The streamlined checkout places a pending order and confirms it. | H | C2 | frontend/commerce2 (1) | | |
| C2-ORDER-02 | The checkout fills in "Contact email" with the signed-in customer's own e-mail (the party's, else their store account's), editable. | H | C2 | frontend/commerce2 (1) | | |
| C2-ORDER-03 | The same for a member of a company account: their own e-mail, not empty. | H | C2 | frontend/commerce2 (1) | | |
| C2-EXIT-01 | The cart-exit page shows a card to check out, a card to request a quote (label above, full-width fields) and the cart beside them; on a phone the cart folds into one line with its total. What was pressed is busy and keeps its size. | H | C2 | frontend/commerce2 (1) | | |
| C2-EXIT-02 | The cart-exit page shows only what the customer may do: one card where only ordering or only quoting is allowed; no card, the reason and the way back where neither is. Heading and browser tab name what is offered. | H | C2 | frontend/commerce2-quote-checkout-fixes (QF-B2d) | | |
| C2-EXIT-03 | For a customer: a new customer's fields say what is wrong under themselves; while another customer is chosen but not confirmed, creating the quote or order waits. | H | C2 | frontend/commerce2 (1) | | |
| C2-EXIT-04 | With an empty cart the cart-exit page and the Commerce checkout lead to the products ("Continue Shopping", the target of the empty cart page). | M | C2 | frontend/commerce2-quote-checkout-fixes (1) | | |
| C2-EXIT-05 | A customer without a saved address can request a quote, and the notice says so; reference and note are on it. | M | C2 | frontend/commerce2-quote-checkout-fixes (1) | | |
| C2-EXIT-06 | After "Create order for customer" a partner is on the new order's page in the partner area. | M | C2 | frontend/commerce2 (1) | | |
| C2-CADDR-01 | A company member without own addresses chooses a company address when asking for a quote; the quote has its tax and still shows it after the person left the company. | H | C2 | frontend/commerce2-company-addresses (1) | | |
| C2-CADDR-02 | The same in the Commerce checkout: company addresses under their own heading, the order records the address and its tax. The page has its browser title. | H | C2 | frontend/commerce2-company-addresses (1) | | |
| C2-CADDR-03 | An own address stands first and is the default; the company's follow in their group. | H | C2 | frontend/commerce2-company-addresses (1) | | |
| C2-CADDR-04 | Another company's address posted by hand is refused by the cart exit, the checkout and its summary; so is the company's for a company that is not approved, and a suspended member is signed out. | H | C2 | frontend/commerce2-company-addresses (1) | | |
| C2-CADDR-05 | The assistants' tools list, quote and order with company addresses, refuse another company's, and cannot change or remove the company's. | H | C2 | frontend/commerce2-company-addresses (1) | | |
| C2-CADDR-06 | A store's observer decides which addresses are offered and accepted, and one part of Checkout & quotes can be overridden alone. | M | C2 | frontend/commerce2-company-addresses (1) | | |
| C2-PAY-11 | The card fields on the payment page have floating labels, say what is wrong at each field, and the test card line shows only where the provider simulates payments. | M | C2 | frontend/commerce2 (1) | | |
| C2-PAY-12 | When the answer to a payment gets lost, the page says that it does not know yet, finds out by itself, and a paid order is never charged again. | H | C2 | frontend/commerce2 (1) | | |
| C2-PAY-13 | A provider's own fields get the storefront's look with floating labels, follow light and dark and take a store's own options; "Pay" opens when they are ready and stays closed when they cannot load. | M | C2 | frontend/commerce2 (1) | | |
| C2-PAY-01 | Checkout through a provider records a pending payment; a webhook, on-page card fields and the polling flow each settle it; a decline keeps it unpaid; replays and wrong amounts are refused. | H | C2 | frontend/commerce2 (6) | | |
| C2-PAY-02 | A real provider callback pays an order only with the right secret and the right amount, as JSON or as a form. | L | C2 | frontend/commerce2-callback-payment (4) | | |
| C2-COMPANY-01 | A customer sets up a company account, adds a colleague with a limit, and orders and quotes above a limit wait for approval. | H | C2 | frontend/commerce2-company-account (4) | | |
| C2-CUSTAREA-01 | A customer who buys for themselves has one area - overview, quotes, orders, approvals, addresses, company - at translated addresses, fitting a phone; the old company and quotes pages lead into it. | H | C2 | frontend/commerce2-customer-area (4) | | |
| C2-CUSTAREA-02 | For a member of a company account the overview counts the company's addresses with their own, and the Addresses tab lists the company's read-only. | H | C2 | frontend/customer-area-company-addresses (1) | | |
| C2-QDOC-01 | The quote page says where the quote stands in one panel (status, valid until with days left, non-binding, the order it became), its buttons are one group above the title, dates follow the reader's language; the quote and order PDFs have a compact top, say the validity once, print the non-binding note, run over many pages without losing a too-tall line and keep the totals together. On a phone the lines become cards and nothing is cut off. | H | C2 | frontend/commerce2-quote-document (7) | | |
| ORDPAGE-01 | The order page of the customer area names the order date and who ordered it, heads every line column, shows status and payment as plain values, offers Back at the top right and under the order, and no Continue shopping on an order looked up later. | M | C2 | frontend/customer-area-order-page (1) | | |
| ORDPAGE-02 | The status filter's search field in the area's lists keeps its magnifier clear of the text. | L | C2 | frontend/customer-area-order-page (1) | | |
| ORDPAGE-03 | A company's preferred currency is chosen in the customer area's Company tab and saves there. | M | C2 | frontend/customer-area-order-page (1) | | |
| ORDPAGE-04 | On a phone the order page's lines become cards (product and configuration on top, then Qty, Net, Tax rate and Tax as labelled rows), every tax amount is on screen and the page does not scroll sideways. | M | C2 | frontend/customer-area-order-page (1) | | |
| TABS-01 | The tab row of the customer area and the partner area fits any width on one line: wide, every tab; narrower, the tabs that do not fit in a More menu (the current tab stays in the row); on a phone one button names the current tab and lists every tab. Keyboard, Escape and screen reader names work, the number waiting on Approvals stays in sight, and without script the row scrolls sideways. Whether tabs fit is measured (a host's larger text, as on WordPress, moves tabs into More too). | M | C2 | frontend/customer-area-tabs-responsive (7) | | |
| C2-CUSTREQ-01 | With company accounts on request, a signed-in customer or a visitor applies; the request waits typed in Account requests, is approved with a customer group or declined with a note, store and applicant are e-mailed, and a regional sales manager does not see it. A card checks what the pressed button needs (company name, chosen company) before sending and marks it at the field; the server's refusal comes back to the card's field. | H | C2 | frontend/commerce2-customer-area (7) | | |
| C2-COMPANY-02 | In the back office a company is created from a customer, holds several accounts, gives its people their customer group, and its type decides its settings; a person has exactly one company. | A | C2 | backend/companies (7) | | |
| C2-COMPANY-03 | The company list filters by regional sales manager; a sales partner needs a customer group; territories are edited in the form; the record links to the partner's customers, quotes and orders. | A | C2 | backend/company-form (5) | | |
| C2-COMPANY-04 | The 3.8.46 migration gives shop accounts that name a company that company, shared by VAT number or by name and place. | L | C2 | backend/companies-migration (1) | | |
| CCR-01 | A sales partner asks for a change of two company fields from the partner area's "Edit company details" dialog; the record stays as it is, the store is mailed and the request waits. | H | C2 | backend/company-change-requests (1) | | |
| CCR-02 | Staff see the request on the dashboard, in the companies list (marker and filter) and on the prefilled company form; saving with an adjustment applies it and mails the partner. | A | C2 | backend/company-change-requests (1) | | |
| CCR-03 | The partner area shows the outcome: applied, with what the store saved. | H | C2 | backend/company-change-requests (1) | | |
| CCR-04 | A message-only request is declined from the company form with a note; the partner is mailed and sees the note. | A | C2 | backend/company-change-requests (1) | | |
| CCR-05 | Asking again replaces the request that waits; Withdraw takes it back. | H | C2 | backend/company-change-requests (1) | | |
| CCC-01 | A direct customer's administrator asks for a change of the company details in the "Edit company details" dialog (the form is not on the page before); the record stays, the card says "Change requested on ... - waiting for review", the store is mailed. | H | C2 | frontend/customer-company-change (1) | | |
| CCC-02 | Staff apply a direct customer's request from the prefilled company form (texts name the customer); the customer is mailed with a link to the customer area and sees "applied". | A | C2 | frontend/customer-company-change (1) | | |
| CCC-03 | A direct customer's message-only request is declined from the Account requests card with a note; the customer is mailed and sees the note. | A | C2 | frontend/customer-company-change (1) | | |
| AFP-01 | The partner area's quotes, orders and customers filter bars: search field, Tom Selects and button have one height, text size and colour, on one line, at 1280px and 390px, under a host theme's input styles. | M | C2 | frontend/area-filters-and-company-panels (1) | | |
| AFP-02 | The same for the customer area's quotes and orders filter bars. | M | C2 | frontend/area-filters-and-company-panels (1) | | |
| AFP-03 | The partner's Company tab prints every fact, name and territory in one size, smaller than the headings, under a host theme's larger body text; the territories panel names Austria and "Bayern, Germany". | M | C2 | frontend/area-filters-and-company-panels (1) | | |
| AFP-04 | A partner without sales territories is told none are assigned yet and whom to ask. | L | C2 | frontend/area-filters-and-company-panels (1) | | |
| AFP-06 | The Agent activity tab's filters (dates, menus, select) have one height, text size and colour in both areas under a host theme's input styles. | L | C2 | frontend/area-filters-and-company-panels (1) | | |
| AFP-05 | The overview of the customer and the partner area shows the preferred currency in a tile whose Change leads to the Currency card, brought into view. | M | C2 | frontend/area-filters-and-company-panels (1) | | |
| RSP-01 | No tab of the partner area is wider than a 390px phone screen (the Company tab was 584px). | M | C2 | frontend/responsive-areas (1) | | |
| RSP-02 | No tab of the customer area is wider than a 390px phone screen. | M | C2 | frontend/responsive-areas (1) | | |
| RSP-03 | On a phone the quotes lists of both areas are cards: no column headings, each figure labelled, View and PDF as 44px buttons. | M | C2 | frontend/responsive-areas (1) | | |
| RSP-04 | On a 768px tablet the partner area does not scroll sideways and its lists stay tables. | L | C2 | frontend/responsive-areas (1) | | |
| CCR-06 | A partner's agent reads the company details and sends and withdraws a change request through MCP; the journal records it. | S | C2 | api/mcp-storefront-commerce (1) | | |
| CMM-01 | A company's administrator edits a colleague from the Company tab - role, both limits and whether they may set up AI agents; the list shows an AI agent column. | H | C2 | frontend/commerce2-company-members-edit (1) | | |
| CMM-02 | A member the company does not allow AI agents is turned away, also with a connection made before, until allowed again. | H | C2 | frontend/commerce2-company-members-edit (1) | | |
| CMM-03 | The last administrator cannot be demoted and a bad amount is refused, each marked on its field. | H | C2 | frontend/commerce2-company-members-edit (1) | | |
| CMM-04 | Staff change a member's role, limit and AI agents in the back office dialog under the same rule, refusals per field. | A | C2 | frontend/commerce2-company-members-edit (1) | | |
| CMM-05 | A limit staff set applies: an order above it waits for approval. | H | C2 | frontend/commerce2-company-members-edit (1) | | |
| CMG-01 | The Company tab lists "Accounts in this company"; a colleague's Edit opens in a dialog - Escape closes it, a refusal is shown inside it, saving closes it. | H | C2 | frontend/commerce2-company-members-manage (1) | | |
| CMG-02 | A suspended colleague cannot sign in (told why), their open session ends and their API key is refused; nobody suspends themselves. | H | C2 | frontend/commerce2-company-members-manage (1) | | |
| CMG-03 | Reactivating a colleague restores sign-in and their API key. | H | C2 | frontend/commerce2-company-members-manage (1) | | |
| CMG-04 | Staff see a suspension in the company's Employees list and lift it. | A | C2 | frontend/commerce2-company-members-manage (1) | | |
| CMG-05 | Taking a colleague out of the company hands their quotes and orders to the administrator, keeps who made them, says so first and switches their API keys off. | H | C2 | frontend/commerce2-company-members-manage (1) | | |
| PSV-01 | A sales partner's employee whose partner says "Employees see: only their own" sees only the quotes they raised: list, quote page, PDF and /v1/my. | H | C2 | frontend/partner-supervisors (1) | | |
| PSV-02 | A supervisor sees all quotes of the partner; with "Employees see: all" an employee does too. | H | C2 | frontend/partner-supervisors (1) | | |
| PSV-03 | A supervisor invites a colleague by e-mail from the Company tab; the invitee sets a password and joins as an employee. | H | C2 | frontend/partner-supervisors (1) | | |
| PSV-04 | Somebody with a shop account, invited by a supervisor, joins only after accepting while signed in. | H | C2 | frontend/partner-supervisors (1) | | |
| PSV-05 | A supervisor changes a colleague's role in a dialog. | H | C2 | frontend/partner-supervisors (1) | | |
| PSV-06 | A supervisor suspends a colleague (sign-in and API key refused) and reactivates them; never themselves. | H | C2 | frontend/partner-supervisors (1) | | |
| PSV-07 | Staff make a partner's person supervisor or employee in the Employees list; the last supervisor cannot be demoted. | A | C2 | frontend/partner-supervisors (1) | | |
| CMG-06 | The partner's "Add a customer" and "Edit" open the customer form in a dialog. | H | C2 | frontend/commerce2-company-members-manage (1) | | |
| CMM-06 | The company set-up form shows and requires the VAT ID as the store's Customer fields say, refusing on the field. | H | C2 | frontend/commerce2-company-members-edit (1) | | |
| CMM-07 | The company request form follows the store's Customer fields (hidden, required), refusing on the field. | H | C2 | frontend/commerce2-company-members-edit (1) | | |
| C2-PARTNER-APPLY-01 | A customer asks for a sales partner account and sees it waiting; the admin approves it and sends the welcome e-mail; the admin can also create a partner internally. | H | C2 | frontend/commerce2-sales-partners (3) | | |
| C2-PARTNER-QUOTE-01 | On the partner's quote page the order reference, cost centre and Accept line up at every width; the partner's own quote PDF stands next to the customer's; Back is above and below. "Your unit price", the reference and the cost centre are checked under the field (a number, not below zero, not below the store's price; length); the reference and cost centre save by XHR with "Saving..." / "Saved", the prices with Apply (busy, then "Your prices were saved.") and the figures updated in place; what the server refuses is marked on its field; accepting happens in place; a post without the page's form token is refused. An agent can do the same through cbx_shop_set_quote_details, cbx_shop_set_customer_prices and cbx_shop_get_quote (both PDFs), by the same rules. On a phone "Your price to the customer" is a card per line that fits the screen; its German columns read "Unser Stückpreis" / "Ihr Stückpreis". | H | C2 | frontend/commerce2-partner-quote-page (8) | | |
| C2-AREA-XHR-01 | Every form that changes something in the partner area, the customer area, the company account request and the AI agents section saves by XHR without a page load: busy button with "Saving...", the server's refusals marked under their fields, the changed list put in place, a notice; a typed field is checked as it is left; a post without the form token is refused; without JavaScript the forms post as before. The address book's Remove / Use by default and the company account request have MCP tools with the same rules. | H | C2 | frontend/area-forms-xhr (5) | | |
| C2-PARTNER-APPLY-02 | Applications follow the store's rules: optional VAT id, approval into an existing company, a partner code per company, a declined request leaves nothing behind, employees share the company's conditions. | A | C2 | backend/sales-partner-territories (6) | | |
| C2-PARTNER-APPLY-03 | A visitor is sent to the login and back to the partner area; the request page takes an application and creates the account; an approved partner is taken to the area. | H | C2 | frontend/commerce2-partner-pages (3) | | |
| C2-AREA-UNAVAILABLE-01 | An area the store does not offer says why on its own address, with a way on: Commerce off - both areas and the partner request page; sales partners off - the partner area (English and German). Signed in without a company, the company tab offers to set one up; not a sales partner, the partner area offers the application. | H | C2 | frontend/commerce2-area-unavailable (4) | | |
| C2-PARTNER-APPLY-04 | An application is e-mailed to the addresses the store named and confirmed to the applicant; a decline is e-mailed to the applicant once, with the store's message. | L | C2 | api/mcp-storefront-commerce (1) | | |
| C2-PARTNER-DEAL-01 | A partner's prices are not saved as a field is left: a changed price is marked with "not applied yet", Apply (or Enter) sends all changed prices at once with a busy state, the figures follow, Discard puts the fields back, a price below the store's is refused before sending, and unapplied prices hold the page's other forms. | H | C2 | frontend/commerce2-partner-deal (3) | | |
| C2-PARTNER-DEAL-02 | The partner's deal on its quote moves through the store's stages, gets an expected close date, is lost with a reason, reopened and won - stored with probability and timestamps; on a phone the stages stand two by two. | H | C2 | frontend/commerce2-partner-deal (1) | | |
| C2-PARTNER-DEAL-03 | For the partner, Accept reads "Customer accepted - place the order" and accepting wins the deal. | H | C2 | frontend/commerce2-partner-deal (1) | | |
| C2-PARTNER-DEAL-04 | The partner's quotes list shows the deal and filters by deal status and stage. | H | C2 | frontend/commerce2-partner-deal (1) | | |
| C2-PARTNER-DEAL-05 | The REST quote carries `deal` (null without a partner), the action `deal` follows the partner area's rules, the list filters by dealStatus and dealStageId, and the stages are the entity deal-stage. | L | C2 | api/quote-deal (3) | | |
| C2-PARTNER-DEAL-06 | A stage change, a reopening, a loss and a win fire quote.deal_stage_changed, quote.deal_updated, quote.deal_lost and quote.deal_won with the quote as its GET returns it and the deal's changes. | L | C2 | api/quote-deal (1) | | |
| C2-PARTNER-DEAL-07 | The back office keeps the deal stages (list, form, key check) and shows a partner's deal on the quote view. | A | C2 | backend/deal-stages (2) | | |
| C2-PARTNER-CUST-01 | A partner keeps customers that have no login. | H | C2 | frontend/commerce2-sales-partners (1) | | |
| C2-PARTNER-AREA-02 | The partner area's lists filter with searchable Tom Selects (quotes, orders, customers; "Every …" can be chosen again); the customers list filters by search, customer type, open quotes / open orders / none yet and country; a customer's order count leads to the orders filtered to them. The customer form says "Customer type" (Company / Personal account) and asks for, and requires, what Customer fields' Account column says - in the browser and on the server, refusals marked at the field. "Add a customer" brings the form below the sticky header with the focus on its heading, without a page load. | H | C2 | frontend/partner-area-lists (4) | | |
| C2-PARTNER-QUOTE-01 | On an on-request store a partner's quote shows no prices until the admin releases them (changing one); the partner then sees the price and its earnings, gets both documents and accepts. | H | C2 | frontend/commerce2-sales-partners (3) | | |
| C2-PARTNER-QUOTE-02 | A finished configuration goes straight into a new or an open quote, from a product list the admin chooses. | H | C2 | frontend/commerce2-sales-partners (2) | | |
| C2-PARTNER-QUOTE-03 | An employee of a company that may not place orders is offered "Add to a quote" in the configurator and no cart button. | H | C2 | frontend/shared-accounts (1) | | |
| C2-PARTNER-AREA-01 | Every page of the partner area has a readable address in each language, and its PDFs open. | H | C2 | frontend/commerce2-sales-partners (1) | | |
| C2-PARTNER-AREA-02 | Back on an order or quote page returns to where the partner came from. | H | C2 | frontend/commerce2-sales-partners (1) | | |
| C2-TERR-01 | Territories are a setting, assigned by country or by state; two partners on one territory are warned about, not refused. | A | C2 | backend/sales-partner-territories (2) | | |
| C2-TERR-02 | The territory map shows who sells where, overlaps and orders; selects by country, state or partner; follows the period; opens per partner and assigns from the map; fits tablet and phone. | A | C2 | backend/sales-partner-territories (5); backend/commerce2-backoffice-screens (6) | | |
| C2-TERR-03 | A store that does not use sales partners can switch them off. | A | C2 | backend/sales-partner-territories (1) | | |
| C2-BO-01 | The company card works in place: accounts added by search, territories, the welcome e-mail with copies, geography from the store's lists, own commission and overage, people and manager in dialogs that stack. | A | C2 | backend/commerce2-backoffice-screens (9) | | |
| C2-BO-02 | The Commerce menu, the screens' own addresses, the customer filter, the lists inside Settings and the dashboard's account requests all lead where they say. | A | C2 | backend/commerce2-backoffice-screens (5) | | |
| C2-BO-03 | Regional sales managers, contacts and a payment provider's own fields can be kept. | A | C2 | backend/commerce2-backoffice-screens (3) | | |
| C2-MGR-01 | A back-office user linked to a regional sales manager lands on "My sales partners", which shows their partners and figures only. | A | C2 | backend/regional-manager-view (1) | | |
| C2-MGR-02 | Their companies list holds their own partners; no add, managers or settings buttons; the company record has no account picker. | A | C2 | backend/regional-manager-view (1) | | |
| C2-MGR-03 | Quotes, orders and customers hold exactly their partners' rows. | A | C2 | backend/regional-manager-view (1) | | |
| C2-MGR-04 | Account requests and the map are limited to their territories and partners. | A | C2 | backend/regional-manager-view (1) | | |
| C2-MGR-05 | Another partner's company, quote, quote PDF and order answer 404 by URL, the store's own sales too. | A | C2 | backend/regional-manager-view (1) | | |
| C2-MGR-06 | Forged writes are refused; a manager cannot add or remove a company, mark an order paid, or change a company's manager or type. | A | C2 | backend/regional-manager-view (1) | | |
| C2-MGR-07 | Settings, the other managers, API tokens, the catalog and the legacy shop screens answer 403. | A | C2 | backend/regional-manager-view (1) | | |
| C2-MGR-08 | The menu offers only what the manager can use. | A | C2 | backend/regional-manager-view (1) | | |
| C2-MGR-09 | A Super User still sees everything; the manager form's back-office user is stored and shown. | A | C2 | backend/regional-manager-view (1) | | |
| C2-MGR-10 | Unlinked, a user with "Regional sales manager only" sees no partner and no settings. | A | C2 | backend/regional-manager-view (1) | | |
| C2-DASH-01 | The dashboard's Commerce panel replaces Recent orders; every quote and order status tile, Paid / Not paid and Waiting for your approval hold the database's count and value. | A | C2 | backend/dashboard-commerce-panel (1) | | |
| C2-DASH-02 | The trend of each range (30 days, 12 weeks, 12 months) and of the period before matches the database for the store's dates: orders without the cancelled, net value, partner orders, quotes, quotes that became orders. | A | C2 | backend/dashboard-commerce-panel (1) | | |
| C2-DASH-03 | A status tile opens its list filtered to exactly the documents it counts, lifting a filter the list remembered. | A | C2 | backend/dashboard-commerce-panel (1) | | |
| C2-DASH-04 | The range switch redraws the figures, the charts and the table, and is remembered. | A | C2 | backend/dashboard-commerce-panel (1) | | |
| C2-DASH-05 | A regional sales manager gets the panel on their home with their own partners' figures only, no approval queue and no own/partner split. | A | C2 | backend/dashboard-commerce-panel (1) | | |
| C2-DASH-06 | With Commerce off the dashboard shows the classic Recent orders card and no Commerce panel. | A | C2 | backend/dashboard-commerce-panel (1) | | |
| C2-DASH-07 | The dashboard says what its quote figures count in plain words: "Made in the shop" with an explanation for draft quotes, "Conversions" for the share that became orders. | A | C2 | backend/dashboard-commerce-panel (1) | | |
| C2-DASH-08 | A latest quote or order opens in a dialog over the dashboard (Escape and the close button close it, focus returns, a link opens the full record). | A | C2 | backend/dashboard-commerce-panel (1) | | |
| C2-DASH-09 | On a regional sales manager's home the latest quotes and orders open in the same dialog. | A | C2 | backend/dashboard-commerce-panel (1) | | |
| C2-DASH-10 | The dashboard's four trend figures and four pulse figures stand in even rows at every width (4, 2 + 2 or one column), never three and one alone. | A | C2 | backend/dashboard-commerce-panel (1) | | |
| C2-DASH-11 | The dashboard's Customers figure leaves out the anonymous storefront's shared public user. | A | | backend/dashboard-commerce-panel (1) | | |
| URL-REWRITE-01 | When addresses under /cbx-api/ do not reach the shop (the host's URL rewriting is off or the web server does not pass them on - asked by a request to the site itself, else by the host's setting), the dashboard's Health card and the setup assistant's Purchasing systems step warn, with the host's own fix and a "How to switch it on" article. | A | | backend/url-rewriting-check (1) | | |
| BULK-GRP-01 | Companies list: ticking rows enables the bulk buttons and counts the selection; *Set customer group* changes the selected companies (not their people's own records), reports changed and skipped, and the list keeps its filter. | A | C2 | backend/bulk-group-assignment (1) | | |
| BULK-GRP-02 | A sales partner keeps its customer group: *No group* skips it with the company model's reason. | A | C2 | backend/bulk-group-assignment (1) | | |
| BULK-GRP-03 | All customers: *Set customer group* changes the people's customer records, notes when their company's group applies, skips organizations and people without an account. | A | C2 | backend/bulk-group-assignment (1) | | |
| BULK-GRP-04 | *Add to* / *Remove from website group* for a company's people with accounts; nobody is taken out of their last group. | H | C2 | backend/bulk-group-assignment (1) | | |
| BULK-GRP-05 | *Add to* / *Remove from website group* for selected people. | H | C2 | backend/bulk-group-assignment (1) | | |
| BULK-GRP-06 | A website group with back-office rights is greyed out and refused for anybody but a Super User. | H | C2 | backend/bulk-group-assignment (1) | | |
| BULK-GRP-07 | A regional sales manager sets the customer group of their own partners only, only while allowed to change conditions, and never website groups. | A | C2 | backend/bulk-group-assignment (1) | | |
| C2-ORD-PRC-01 | A sales partner allowed to order whose quotes are priced on request still accepts a quote that has its prices through MCP; the account offers no order straight from the cart. | A | C2 | api/mcp-storefront-commerce (1) | | |
| C2-ORD-PRC-02 | Such a partner gets no *Add to cart* in the configurator, only *Add to a quote*. | A | C2 | frontend/commerce2-sales-partners (1) | | |
| C2-ORD-PRC-03 | The partner form warns under *May place orders* that a partner whose prices come on request cannot order straight from the cart, and stops when they do not. | A | C2 | backend/partner-order-pricing-conflict (1) | | |
| C2-ORD-PRC-04 | A customer group that may not see prices warns about its partners that may order, and so does their form. | A | C2 | backend/partner-order-pricing-conflict (1) | | |
| C2-ORD-PRC-05 | The store's *How quotes get their prices* warns about the partners it leaves unable to order from the cart. | A | C2 | backend/partner-order-pricing-conflict (1) | | |
| C2-ORD-PRC-06 | The Store setup checklist lists the partners that may order but get their prices on request, with the deciding level, and links to the sales partners. | A | C2 | backend/partner-order-pricing-conflict (1) | | |
| C2-MGR-11 | An ordinary administrator is narrowed only while linked to a manager. | A | C2 | backend/regional-manager-view (1) | | |
| C2-MGR-12 | A foreign person or quote line posted through an own company or quote is refused, and so is a record id a task does not declare. | A | C2 | backend/regional-manager-view (1) | | |
| C2-MGR-13 | The company form shows a manager the regional sales manager and the type without offering a change. | A | C2 | backend/regional-manager-view (1) | | |
| C2-MGR-14 | A manager sees and sends invitations into their own partners' companies only; another partner's company or invitation by id is refused. | A | C2 | backend/regional-manager-view (1) | | |
| C2-MGR-15 | Settings > Sales partners holds eight "Regional sales managers may" switches, all on until the store changes one; a change is stored and shown. | A | C2 | backend/backoffice-permissions (1) | | |
| C2-MGR-16 | Commission and overage switched off: the fields show as text with a hint, a forged change and a new per-product rate are refused; allowed again when on. | A | C2 | backend/backoffice-permissions (1) | | |
| C2-MGR-17 | Conditions, status and territories switched off: locked on the form, forged changes and the map's assignment refused; allowed again when on. | A | C2 | backend/backoffice-permissions (1) | | |
| C2-MGR-18 | Account requests, releasing quote prices and invitations switched off: visible with a note, no buttons, forged requests 403; back when on. | A | C2 | backend/backoffice-permissions (1) | | |
| BO-PERM-01 | A back-office user without "Edit ConfigBox settings" has no Settings menu entry and gets 403 on the settings screens and their tasks. | A | | backend/backoffice-permissions (1) | | |
| BO-PERM-02 | With the permission the same user opens and saves the settings. | A | | backend/backoffice-permissions (1) | | |
| BO-PERM-03 | A Super User always may edit settings and a regional sales manager never, whatever the rules say. | A | | backend/backoffice-permissions (1) | | |
| BO-PERM-04 | A permission nobody ever decided leaves everybody who can manage ConfigBox able to edit settings. | A | | backend/backoffice-permissions (1) | | |
| CAS-01 | Commission and overage cascade through five levels (partner on product, product for the partner's group, product, partner, store); a raised quote freezes the most specific one, clearing a level falls back, the two rates independently. | A | C2 | backend/commerce2-cascading-settings (1) | | |
| CAS-02 | Every form that carries a commission or overage level says what applies while it is empty, with the resolver's figure, as a hint, placeholder and tooltip. | A | C2 | backend/commerce2-cascading-settings (1) | | |
| CAS-03 | A product's "Use the store setting (…)", a customer's AI agent use, a group's tax display and a company's quote pricing name the store setting in effect. | A | C2 | backend/commerce2-cascading-settings (1) | | |
| CAS-04 | The partner area shows the partner's effective general rates, store or own. | A | C2 | backend/commerce2-cascading-settings (1) | | |
| C2-INVITE-01 | Staff invite a person from Commerce > Invitations; the e-mail names who invited and what for and carries one link; only the token's hash is stored. | A | C2 | backend/invitations (1) | | |
| C2-INVITE-02 | Opening the link shows the welcome page and does not use it up; a weak password is refused with the rule that failed. | S | C2 | backend/invitations (1) | | |
| C2-INVITE-03 | A strong password makes the account, puts the person into the company, signs them in and lands them where they work. | H | C2 | backend/invitations (1) | | |
| C2-INVITE-04 | A used link shows the same page as a link that never existed and changes nothing. | S | C2 | backend/invitations (1) | | |
| C2-INVITE-05 | *Invite a person* on a company's record; the e-mail, the address and the page are in the invitee's language; a direct customer's role is kept. | A | C2 | backend/invitations (1) | | |
| C2-INVITE-06 | An expired link is refused; *Send again* makes a new link and the old one stays dead. | A | C2 | backend/invitations (1) | | |
| C2-INVITE-07 | A withdrawn invitation is refused, for GET and POST. | A | C2 | backend/invitations (1) | | |
| C2-INVITE-08 | Somebody who has an account is added to the company right away and told so; without a company the invitation is refused. | A | C2 | backend/invitations (1) | | |
| C2-INVITE-09 | The landing page is rate-limited per address (429, Retry-After). | L | C2 | backend/invitations (1) | | |
| C2-INVITE-10 | *Invite someone* marks every missing or wrong field at once, each next to its field, before sending and from the server's answer (`issues` by field). | A | C2 | backend/invitations (1) | | |
| C2-CUSTREQ-08 | The company account request marks every missing or wrong field at once, next to the field, before anything is sent. | A | C2 | frontend/commerce2-customer-area (1) | | |
| C2-ADDR-01 | The customer area's address form offers a searchable country list that brings its states; no county while Customer Fields has it off. | A | C2 | frontend/storefront-address-selects (1) | | |
| C2-ADDR-02 | A county with a city list: the city is chosen from the list, saved and shown again. | A | C2 | frontend/storefront-address-selects (1) | | |
| C2-ADDR-03 | The address form in German on a phone fits the screen. | L | C2 | frontend/storefront-address-selects (1) | | |
| C2-ADDR-04 | The partner area's customer form has the same searchable address lists. | A | C2 | frontend/storefront-address-selects (1) | | |
| ADMIN-MENU-01 | With Commerce on the menu reads catalog (Product Transfer above Materials), Commerce (open, with Customer Fields and Reviews), AI Assistant (with Agent activity), Automation (API Keys, Webhooks), Store Information right above Settings, Help, Legacy checkout at the bottom. | A | | backend/admin-menu-structure (1) | | |
| ADMIN-MENU-02 | With Commerce off the shop entries stay where they were, Store Information is above Settings, and there is no Legacy checkout group. | A | | backend/admin-menu-structure (1) | | |
| C2-SET-01 | The Quotes and Sales partners groups of Settings store their values, refuse invalid ones whole, survive an untouched save, and disappear with Commerce off. | A | C2 | backend/settings-quotes-and-sales-partners (7) | | |
| C2-SET-02 | "Turn on direct customers" off hides the direct-customer settings (kept, not overwritten), the company account request page, the sign-in page's customer account and the customer-area menu check. | A | C2 | backend/setup-checklist (1) | | |
| ADM-CHECK-01 | The dashboard's Store setup card names a kind of request nobody who may decide is told about (Important; an e-mail-only address does not count, the "Every kind" row does) and only while the check applies. | A | C2 | backend/setup-checklist (2) | | |
| ADM-CHECK-02 | A setup item can be ignored, shown again among the ignored and un-ignored; the ignore list is store-wide. | A | | backend/setup-checklist (1) | | |
| ADM-CHECK-03 | "Create the missing groups" creates one host group per kind of account, idempotently, and accounts join their group at sign-in. | H | C2 | backend/setup-checklist (2) | | |
| ADM-CHECK-04 | "Create the missing menu items" puts the shop's pages into each language's shown menu, moving a hidden item instead of copying it, idempotently. | H | | backend/setup-checklist (1) | | |
| ADM-CHECK-05 | "Sign in" in the shop's menu is for visitors only: on Joomla a Guest-level menu item alias of the sign-in page's Public address item; signed in, the menu has no "Sign in" and the sign-in page still opens. | H | | backend/setup-checklist (1), frontend/sign-out (1) | | |
| C2-APPR-01 | Install/upgrade make the website groups (Sales partners, Direct customers, Approvers under Registered; Store approvers under Approvers) and their access levels idempotently, grant "Decide approvals" and let the back-office groups sign in on the website. | H | C2 | frontend/approvals (1) | | |
| C2-APPR-02 | A website group whose parent is missing is skipped, reported and named by the setup checklist, and made once the parent is there. | H | C2 | frontend/approvals (1) | | |
| C2-APPR-03 | Approval recipients are accounts only (3.8.285); each gets exactly one e-mail with the page link and "first decides"; groups and addresses are not kept. | L | C2 | frontend/approvals (1) | | |
| C2-APPR-04 | Each person is offered exactly the approvals they may decide: store staff all, a regional manager only their scope, customers and company approvers no store approval. | L | C2 | frontend/approvals (1) | | |
| C2-APPR-05 | The first decision wins; the second decider is told who decided and when, and the outcome stays. | L | C2 | frontend/approvals (1) | | |
| C2-APPR-06 | A decision on the storefront page Approvals equals one on the back-office shortcut, both going through the one model; the page shows only what waits and lists the decision in its history. | S | C2 | frontend/approvals (1) | | |
| C2-APPR-07 | The page Approvals shows a plain customer nothing to decide and sends a visitor to sign in. | S | C2 | frontend/approvals (1) | | |
| C2-APPR-08 | The Approvals menu item is created with the access level Approvers in every language and shows only to approvers. | H | C2 | frontend/approvals (1) | | |
| C2-APPR-09 | The group backfill's dry run changes nothing and never lists administrators or back-office users; the real run leaves nothing to add (Joomla only: the backfill fills Joomla groups; WordPress assigns roles at sign-in, Magento has no website groups). | J | C2 | frontend/approvals (1) | | |
| C2-APPR-10 | The old e-mail lists are imported as accounts where the address belongs to a decider, otherwise e-mail only and flagged; the recipients picker offers only deciders and stores the pick. | A | C2 | frontend/approvals (1) | | |
| C2-APPR-M2 | Magento: customers with the permission Approvals or Price quotes find the links under their name in the header and in the account navigation, open the page from there, and nobody else sees them - on a page from the page cache, too. Settings › Approvals finds any customer, and whom it lists gets the link. | J | C2 | | | frontend/staff-page-links (4) |
| C2-ORD-M2 | Magento: an order Magento placed shows Magento's number, shipping and total on its page, in the order list and in the order confirmation PDF, and the number finds it in the list. | J | C2 | | | endpoint/agent-commerce-protocols (1) |
| C2-APC-01 | The approval items show their facts as a compact label/value grid (stacked on a phone): "Requested on" with date and time in the reader's language, "Requested by", "Their message". | S | C2 | frontend/approval-centre (2) | | |
| C2-APC-02 | The company an account request is approved for is picked from a searchable list. | S | C2 | frontend/approval-centre (1) | | |
| C2-APC-03 | Links from the approval centre to the pricing pages are SEF and the pages offer "Back to approvals"; the way back is a page name, an outside address is ignored; the items carry no back-office button. | S | C2 | frontend/approval-centre (1) | | |
| C2-APC-04 | "Adjust before deciding" on the approval centre changes a quote's unit prices, discount and internal note through the back office's own methods (approver price layer, who set it, below-list warning) and releases with a chosen validity; a wrong price is refused at the field; the back office shows the same. | L | C2 | frontend/approval-centre (3) | | |
| C2-APC-05 | The tab "Decided" links a quote to its pricing page. | S | C2 | frontend/approval-centre (1) | | |
| C2-APC-06 | The back-office quote panel of a quote waiting for prices has no warning border. | S | C2 | frontend/approval-centre (1) | | |

| C2-APPR-10 | The old e-mail lists become accounts where the address belongs to one (any account), unknown addresses are dropped; the picker offers any account and stores the pick. | A | C2 | frontend/approvals (1) | | |
| APDEC-01 | Settings › Approvals: add an approver with the searchable picker (filters by typing) and remove it; listed = may decide and in the website group for approvers, removed = neither. | A | C2 | backend/approval-deciders (1) | | |
| APDEC-02 | Being listed lets an account decide even when it is in no group - the group only shows the menu item. | L | C2 | backend/approval-deciders (1) | | |
| APDEC-03 | "Website group for approvers": one searchable dropdown showing the group tree, with the note that it only decides who sees the Approvals menu item. | A | C2 | backend/approval-deciders (1) | | |
| APDEC-04 | Migration 3.8.285: an address of an account becomes that account, an address of nobody is dropped; the settings say both once. | L | C2 | backend/approval-deciders (1) | | |
| APDEC-05 | Approval e-mails reach the listed accounts, one each. | L | C2 | backend/approval-deciders (1) | | |
| APDEC-06 | The settings API refuses e-mail addresses and groups as recipients unless an address is an account's. | L | C2 | backend/approval-deciders (1) | | |
| C2-RJ-01 | Journey, one browser per person: two prospective sales partners apply on the request page; two Store approvers decide on the page Approvals (one approves, one declines with a message), each one's late decision on the other's request is refused; the approved one has the company, `works_at`, the website group Sales partners, the partner area and the welcome e-mail; the declined one has the e-mail with the message, sees it and may apply again. | S | C2 | frontend/role-journeys (5) | | |
| C2-RJ-02 | Journey: two company account requests (visitors) decided on the page Approvals by two approvers; the approved one administers the new company with the website groups Direct customers + Approvers and the "ready" e-mail; the declined one gets the message by e-mail and on the company tab and may ask again. | S | C2 | frontend/role-journeys (3) | | |
| C2-RJ-03 | Journey under manual pricing: a partner's quote for its customer and a company customer's own quote; a Quote pricing account finds them on the page Quotes by From and number, releases one at an own price (the partner accepts, the order carries it) and returns the other (message by e-mail and on the quote, no prices; Amend gives the same number as revision 2, back in the queue; returned again from the page Approvals). | S | C2 | frontend/role-journeys (6) | | |
| C2-RJ-04 | A sales partner applicant registered on the request page is in no website group of a kind until decided; approved as a sales partner, an account leaves the Direct customers membership the store gave it by itself (noted in `#__cbx_website_group_auto`, 3.8.225) and is in Sales partners at once - a membership given by hand (no note) stays. | J | C2 | frontend/role-journeys (3) | | |
| C2-RJ-05 | Releasing a quote's prices (any surface - one release service) sends the buyer one framed e-mail "Your quote <n> has its prices" with the totals, the validity and a button to the quote, in their language and time zone; a partner's quote goes to the partner's person. | L | C2 | frontend/role-journeys (1) | | |
| C2-QP-01 | Install/upgrade make the website group and access level "Quote pricing" and grant the permission "Price quotes"; the setting "Who prices requested quotes" offers only holders of it. | H | C2 | frontend/quote-pricing (1) | | |
| C2-QP-02 | A manual-pricing request (and an amendment) tells the partner's regional sales manager, or else the chosen accounts, with one e-mail each: number, customer, partner + code, manager, lines, request time and a button to the pricing page. | L | C2 | frontend/quote-pricing (1) | | |
| C2-QP-03 | The pricing page survives the sign-in and shows everything needed to price: customer, partner, manager, conditions, lines, taxes, dates, notes, both PDFs, the release form. | S | C2 | frontend/quote-pricing (1) | | |
| C2-QP-04 | A release on the pricing page goes through the approvals model, records released_at and the releaser (shown by name on the page, the lists and the API) and the first decision wins. | L | C2 | frontend/quote-pricing (1) | | |
| C2-QP-05 | The Quotes lists (storefront and back office) filter by pricing, From (sales partners / direct customers), status, manager, partner, customer, number / partner code, dates, amount, country, released by; a regional manager sees their own partners' quotes only. | L | C2 | frontend/quote-pricing (2) | | |
| C2-QP-06 | A request is declined (final) or returned for changes with a required message: the buyer gets it by e-mail and on their quote; returned quotes can be amended (same number, next revision, history kept), any quote copied. | L | C2 | frontend/quote-pricing (3) | | |
| C2-QP-07 | The internal note is for the store only: never on the buyer's pages, PDFs, e-mails, storefront MCP, `/v1/my` (customer and partner keys) or webhooks. | L | C2 | frontend/quote-pricing (2) | | |
| C2-QP-08 | Answering a quote request is guarded and single: the back-office tasks need the form token and keep regional managers to their own partners; the REST release / decline take the approvals lock, so of two answers at once exactly one wins; quote.returned / quote.declined webhooks are sent. | L | C2 | frontend/quote-pricing (2) | | |
| C2-QP-09 | An agent amends a returned quote through MCP (`cbx_shop_amend_quote`, then `cbx_shop_request_quote`): same number, next revision; refused while the cart holds anything else. | L | C2 | frontend/quote-pricing (1) | | |
| C2-AGENT-01 | The buying tools are offered only with Commerce 2, and the binding ones only with `storefront:order`. | L | C2 | api/mcp-storefront-commerce (2) | | |
| C2-AGENT-02 | An assistant reads the account, turns the cart into a priced quote once per idempotency key, accepts it once, or orders the cart directly. | L | C2 | api/mcp-storefront-commerce (5) | | |
| C2-AGENT-03 | A quote on request withholds every price until the store releases it. | L | C2 | api/mcp-storefront-commerce (1) | | |
| C2-AGENT-04 | A sales partner applies and is approved, the partner keeps customers and quotes for them, earns commission and overage at the most specific percentage, orders or is limited to quotes, and names its customer unless allowed not to; with partners off the tools are gone. | L | C2 | api/mcp-storefront-commerce (6) | | |
| C2-AGENT-05 | Documents and customers are invisible to anybody else. | L | C2 | api/mcp-storefront-commerce (1) | | |
| C2-AGENT-06 | Mandates: an order above the connection's ceiling, the buyer's company limit or the monthly limit is parked for approval; within it, it is placed; a declined approval orders nothing. | L | C2 | api/mcp-storefront-mandate (6) | | |
| C2-AGENT-07 | A machine client gets tokens with its secret, within its scopes and ceiling. | L | C2 | api/mcp-storefront-mandate (1) | | |
| C2-AGENT-08 | An idempotency key belongs to one connection: two assistants of one person that pick the same key get their own documents, and a repeat by the same one is replayed. | L | C2 | api/mcp-storefront-mandate (1) | | |
| C2-TIMES-01 | Every change to a quote line (the partner's customer price, the store's price released over the REST API) gives the line and its quote a fresh `updated_at`; the other lines keep theirs. A REST change of the quote's header stamps only the quote; a line write over REST is refused and changes nothing. The storefront tools carry `updatedAt` on quotes, orders and lines. | L | C2 | api/commerce2-modification-times (3) | | |
| C2-TIMES-02 | Deciding an approval stamps the quote, a payment stamps the order; their lines keep their times. | L | C2 | api/commerce2-modification-times (2) | | |
| C2-TIMES-03 | A waiting approval shows when it was requested (date and time) and by whom: the approvals list, the quote's notice, the admin quote view. | H | C2 | api/commerce2-modification-times (1) | | |
| C2-TAX-01 | The tax rate stands next to every tax amount on the storefront, one row per rate: the cart summary, the checkout summary, and the quote and order pages (line and totals) of the customer and partner areas, read from the document's frozen rates. | H | C2 | frontend/commerce2-tax-rates (3) | | |
| C2-TAX-02 | The admin quote and order views show the tax per rate. | A | C2 | frontend/commerce2-tax-rates (1) | | |
| TAXRATE-01 | Releasing a quote with lines at two rates and overridden prices rebuilds the tax of every rate: the stored breakdown, the REST API (with the net per rate) and the quote PDF agree, and the PDF's issue date is the release date. | A | C2 | frontend/commerce2-tax-per-rate (1) | | |
| TAXRATE-02 | The partner's quote page, the MCP order and the order page show the tax per rate of a two-rate quote and its order. | A | C2 | frontend/commerce2-tax-per-rate (1) | | |
| TAXRATE-03 | The admin quote and order views show both rates of a two-rate document. | A | C2 | frontend/commerce2-tax-per-rate (1) | | |
| TAXRATE-04 | The order made from a two-rate quote keeps the tax per rate in the API, its breakdown and its PDF, which is dated the day it was placed. | A | C2 | frontend/commerce2-tax-per-rate (1) | | |
| DISC-01 | A discount on a whole document splits over its tax rates by net share, rounded to the cent with the remainder on the largest share; tax per rate = (net - share) x rate. | A | C2 | frontend/commerce2-discount-per-rate (1) | | |
| DISC-02 | The classic cart gives each position its share of a group discount, by rate then by position, in whole cents adding up to the discount. | A | Classic | frontend/commerce2-discount-per-rate (1) | | |
| DISC-03 | A Commerce 2 quote frozen from a cart with a customer-group discount carries the discount; the lines keep their regular price. | A | C2 | frontend/commerce2-discount-per-rate (1) | | |
| DISC-04 | A two-rate quote with a discount shows the reduced tax per rate and the discount in REST, the stored breakdown, the PDF, the partner page and the admin quote. | A | C2 | frontend/commerce2-discount-per-rate (1) | | |
| DISC-05 | The order made from a discounted quote keeps discount, shares and tax per rate: REST, MCP, PDF and the order page. | A | C2 | frontend/commerce2-discount-per-rate (1) | | |
| DISC-06 | Magento: the customer group's discount is in Magento's cart, order and invoice and in an agent's quote and its Magento order - on the whole line, product price included; not on the product page, not on plain products; right in a second currency and with prices entered with tax. | A | Magento | | | frontend/group-discount (6) |
| CGD-01 | The customer group form refuses a negative discount percentage: "The value for Discount Percentage cannot be negative." | A | | backend/customer-group-discounts (1) | | |
| CGD-02 | A negative discount amount is refused too, not quietly stored as 0. | A | | backend/customer-group-discounts (1) | | |
| CGD-03 | A positive discount (10 = 10 % off) is stored as entered. | A | | backend/customer-group-discounts (1) | | |
| CGD-04 | Update 3.8.230 turns negative group discounts (one-off and recurring, percent and amount) into their size; a second run changes nothing. | A | | backend/customer-group-discounts (1) | | |
| CUR-01 | Documents name their currency by id; the 3.8.195 backfill maps codes, reports unmapped ones on the setup checklist and is idempotent. | A | C2 | frontend/commerce2-document-currency (1) | | |
| CUR-02 | A customer's preferred currency makes the quote; a draft quote changes currency (recalculated) over REST and the admin form; a sent quote refuses (422, locked field). | A | C2 | frontend/commerce2-document-currency (1) | | |
| CUR-03 | The order is in its quote's currency and refuses a currency change (422). | A | C2 | frontend/commerce2-document-currency (1) | | |
| CUR-04 | Editing a currency never relabels a document; a currency documents use cannot be deleted. | A | C2 | frontend/commerce2-document-currency (1) | | |
| CUR-05 | A sales partner sets its customer's preferred currency in the area form; REST takes an id or ISO code and refuses one the store lacks. | A | C2 | frontend/commerce2-document-currency (1) | | |
| CUR-06 | A company account request carries its preferred currency into the approved company. | A | C2 | frontend/commerce2-document-currency (1) | | |
| CUR-07 | Registration with a preferred currency: the storefront shows it after sign-in, /v1/my returns it. | A | C2 | frontend/commerce2-document-currency (1) | | |
| CUR-08 | "Customers may switch currency" off: no switcher, a requested currency is ignored. | A | C2 | frontend/commerce2-document-currency (1) | | |
| CUR-09 | A preferred currency disabled later falls back to the store default and is flagged on the setup checklist. | A | C2 | frontend/commerce2-document-currency (1) | | |
| LP-01 | The store's own line price keeps the list price stored beside it, with tax, gross, who and when. | A | C2 | api/quote-line-prices (1) | | |
| LP-02 | The list price sent back puts a line at its list price again (the approver layer cleared). | A | C2 | api/quote-line-prices (1) | | |
| LP-03 | Overage = (partner - approver price) x quantity x share; commission on the approver price. | A | C2 | api/quote-line-prices (1) | | |
| LP-04 | Staff see all three layers, the partner its buy price and earnings, the partner's customer the partner's price; documents follow. | A | C2 | api/quote-line-prices (1) | | |
| LP-05 | Whether a partner may change prices cascades store > customer group > partner; denied = refused over MCP and no fields on the page. | A | C2 | api/quote-line-prices (1) | | |
| LP-06 | "Approvers and staff may set their own line prices" off refuses own prices (422). | A | C2 | api/quote-line-prices (1) | | |
| LP-07 | A manual-pricing quote is released with the approver's own prices; the list price stays. | A | C2 | api/quote-line-prices (1) | | |
| LP-08 | The quote's discount in percent applies to its totals and splits over two tax rates. | A | C2 | api/quote-line-prices (1) | | |
| LP-09 | The order made from the quote carries the layers and the discount. | A | C2 | api/quote-line-prices (1) | | |
| LP-10 | The back-office quote saves an own price below the list price with a warning, and refuses raising it again on a quote the buyer has. | A | C2 | api/quote-line-prices (1) | | |
| LP-11 | /v1/my with the partner's customer's key shows the partner's prices with the store's discount passed on, and none of the store's internals. | A | C2 | api/quote-line-prices (1) | | |
| LP-12 | /v1/my with partner_read / partner_sync keys shows the buy price and earnings, no list-vs-approver internals. | A | C2 | api/quote-line-prices (1) | | |
| LP-13 | The partner's customer signed in: quote and order pages and their PDFs at the partner's prices, with the store's discount to the partner passed on. | A | C2 | api/quote-line-prices (1) | | |
| LP-14 | The store's order document for a partner order is addressed to the partner at the buy price. | A | C2 | api/quote-line-prices (1) | | |
| LP-15 | A sales partner cannot give its customer a price below the list price (MCP refusal, the page's field check and note). | A | C2 | api/quote-line-prices (1) | | |
| LP-16 | The pricing page saves an own price below the list price and warns, naming the line and the difference. | A | C2 | api/quote-line-prices (1) | | |
| LP-17 | A sales partner's percentage customer-group discount reaches its customer as the same percentage of the partner's prices. | A | C2 | api/quote-line-prices (1) | | |
| QV-01 | A quote's validity date counts in the store's time zone, through the end of that day. | A | C2 | api/quote-validity (1) | | |
| QV-02 | An expired quote is refused in person and over MCP (with the copy named), gets the status expired and is found by status=expired. | A | C2 | api/quote-validity (1) | | |
| QV-03 | Accepted before expiry, the order keeps the quoted prices although the catalogue price changed. | A | C2 | api/quote-validity (1) | | |
| QV-04 | The copy of an expired quote is priced afresh - no approver or partner prices, no discount, not released - and asks for prices again. | A | C2 | api/quote-validity (1) | | |
| QV-05 | An acceptance made within the validity that waits for an approval converts after the date at the quoted prices. | A | C2 | api/quote-validity (1) | | |
| QV-06 | The store can lower the prices of a quote the buyer has (or raise its discount), never raise them. | A | C2 | api/quote-validity (1) | | |
| QV-07 | Amending a returned quote drops the store's discount and no longer counts the cart discount twice. | A | C2 | api/quote-validity (1) | | |
| QV-08 | The storefront quote page of an expired quote shows Expired on with the date and offers the copy instead of Accept. | H | C2 | api/quote-validity (1) | | |
| QV-09 | The back-office quote of an expired quote shows Expired on with the date. | H | C2 | api/quote-validity (1) | | |

### Time zones

| ID | Must be proven | Class | Needs | Joomla | WordPress | Magento |
|---|---|---|---|---|---|---|
| TZ-01 | Times are stored in UTC although the database server and PHP run in another zone: ConfigBox's connection is at `+00:00`, "now" in PHP is UTC, the one-time conversion of old server-time columns has run. | L | | frontend/time-zones (1) | | |
| TZ-02 | Without an own setting, a customer's zone comes from their address: the state (built-in table for US/CA/AU/BR/MX/RU), then the country's only zone; an own setting wins. | L | | frontend/time-zones (1) | | |
| TZ-03 | A customer with their own zone sees times converted on the approvals list and the quote page, and the approval e-mail gives the time in their zone with the zone named. | H | C2 | frontend/time-zones (1) | | |
| TZ-04 | A guest's browser zone is picked up and preselected on the registration, company request and partner application forms. | H | C2 | frontend/time-zones (1) | | |
| TZ-05 | Registration preselects the browser zone and stores it on the new account. | H | | frontend/time-zones (1) | | |
| LOC-DE-01 | A German storefront lists countries and time-zone cities in German ("Österreich", "Wien"), finds "Österr", and the picker says "Keine Treffer" when nothing matches. | L | C2 | frontend/german-display (1) | | |
| LOC-DE-02 | A German back office's dashboard groups thousands the German way ("3.800 €"). | L | | frontend/german-display (1) | | |
| TZ-06 | The customer area's "Your time zone" saves the own zone and hands it back to the address. | H | C2 | frontend/time-zones (1) | | |
| TZ-07 | The back office shows times in the staff member's zone (their browser's when their account names none). | A | C2 | frontend/time-zones (1) | | |
| TZ-08 | The settings, country and state forms carry the time zone fields; California carries its zone from the built-in table. | A | | frontend/time-zones (1) | | |
| TZ-09 | The site's time zone is only read through the platform layer (`KenedoPlatform::getSiteTimezoneName()` / `getUserOwnTimezoneName()`): no direct read of a host's zone setting anywhere else in the component. | L | | frontend/time-zones (1) | | |

### Materials lists

| ID | Must be proven | Class | Needs | Joomla | WordPress | Magento |
|---|---|---|---|---|---|---|
| MAT-LIST-01 | Parts are kept by unique number; a product's list starts in progress at revision 0; the resolver gives every applying row with its reason and the purchasing list; a broken group promise is reported; inactive rows are skipped. | L | | api/materials-list (5) | | |
| MAT-LIST-02 | What a row depends on cannot be deleted; a group belongs to the row's product; a cut row needs a length; every edit bumps the revision and is in the change log. | L | | api/materials-list (3) | | |
| MAT-LIST-03 | A token without the materials area cannot resolve. | L | | api/materials-list (1) | | |
| MAT-KIND-01 | Row kinds: a kit shared across products, a grid over one or two questions, a part-number pattern from answer SKUs; a product copy carries the grid re-aimed. | L | | api/materials-kinds (5) | | |
| MAT-KIND-02 | Custom row kinds: the shipped run-length kind fills a run; a kind the install lacks is reported; the spreadsheet carries a custom kind's settings. | L | | api/materials-custom-kinds (3) | | |
| MAT-ATTR-01 | Attributes are evaluated with the list and carried by every line; parts can be seeded from answer SKUs; a configuration code pattern must name the product's questions. | L | | api/materials-attributes (3) | | |
| MAT-SHEET-01 | The spreadsheet round trip: export, edit, import as a previewed delta; a bad file is refused. | L | | api/materials-spreadsheet (2) | | |
| MAT-REF-01 | Reference configurations adopt, pass, differ (naming part and numbers), go stale, are accepted, and cannot be given a verdict by a caller; replacing a part re-aims every row and re-runs them; the check finds obsolete parts, dead rows and missing references. | L | | api/materials-references (9) | | |
| MAT-ORD-01 | A ready list is frozen with the order line by line; production can correct it; CSV views and the production sheet carry the frozen numbers; weight and cost roll up, the margin against the sold total with the quantity counted once, no configurator weight when the product has none; the browser never gets a part number. | L | CHK | api/materials-orders (8) | | |
| MAT-ORD-02 | The order screen's Materials section: a Commerce order shows its frozen materials read-only (bill of materials add-on); the classic order's margin is measured against what was sold. | A | | backend/order-materials-admin (2) | | |
| MAT-SRC-01 | Part sources: a CSV import with regional formats, obsoleting after a full run, a drop folder, pushed batches. | L | | api/materials-sources (4) | | |
| MAT-SRC-02 | The REST part source handles token, basic, session and OAuth2 logins, offset, page, link and cursor paging, a 429 with Retry-After, incremental runs and presets. | L | | api/materials-rest-source (6) | | |
| MAT-PUSH-01 | An order's materials are handed to the ERP by hand or at a status, with the source's login, a body template, and a refusal the API reports. | L | CHK | api/materials-push (4) | | |
| MAT-UI-01 | The part picker searches a large catalogue on the server. | A | | backend/materials-part-picker (1) | | |

### AI: advisor, journal, recommendations, back-office assistant

| ID | Must be proven | Class | Needs | Joomla | WordPress | Magento |
|---|---|---|---|---|---|---|
| AI-ADVISOR-01 | The advisor panel renders and opens, and a chat message makes a selection the page then shows. | S | AI | frontend/chat-advisor (2) | | |
| AI-ADVISOR-02 | The panel can be expanded, moved and resized; its geometry is remembered and capped to the viewport. | S | AI | frontend/chat-advisor (4) | | |
| AI-ADVISOR-03 | On a phone the panel is a bottom sheet that stays inside the visible area, and scrolling clears the host page's floating chrome. | H | AI | frontend/chat-advisor (4) | | |
| AI-ADVISOR-04 | A numbered list in the advisor's reply stays one list when the items are separated by blank lines, and a list interrupted by a paragraph numbers on. | S | AI | frontend/chat-advisor (1) | | |
| AI-ADVISOR-04 | On the cart the advisor changes a quantity, removes a line only after the visitor agrees, never acts on an ambiguous line, reopens and copies lines with the conversation intact; it is handed the cart operations only on an editable, non-empty cart. | S | AI, CHK | frontend/chat-advisor-cart (7); api/cart-guards (5) | | |
| AI-ADVISOR-05 | The advisor does not select what a rule forbids, drives a rule cascade with prices matching the engine, and does not confirm a chain-breaking change for the visitor. | S | AI | frontend/chat-advisor-cascade (4) | | |
| AI-ADVISOR-06 | The advisor's digest says how calculated prices come about and advertises the what-if tool. | L | AI | api/advisor-pricing-digest (2) | | |
| AI-ADVISOR-07 | What the advisor is told lists only what is selected and names every answer a rule rules out with what it needs; a what-if over several changes is priced by the store in one piece, refuses a combination a rule rules out, and changes nothing. | L | AI | api/advisor-effective-state (3) | | |
| AI-ADVISOR-08 | A message sent right after a click, or while a typed value waits for its typing delay, leaves only after that selection is stored. | S | AI | frontend/chat-advisor-waits-for-selection (2) | | |
| AI-ADVISOR-10 | The advisor's button and window are in the corner the store chose, on the list, product page, configurator and cart, and cover no button of the page as it arrives; a template's own button replaces the floating one, and a store can override the button alone. | S | AI | frontend/chat-advisor-corner-focus-links (11) | | |
| AI-ADVISOR-11 | The cursor is back in the advisor's input after every reply, reload and page change - not when the panel is closed, on a phone, or while the visitor types elsewhere or has a dialog open. | S | AI | frontend/chat-advisor-corner-focus-links (5) | | |
| AI-ADVISOR-12 | A link from a reply to a page of this site opens it with the conversation open (also pages of the website, after a redirect, by middle click), nothing in the address and no model call; a link to another site takes nothing along. | H | AI | frontend/chat-advisor-corner-focus-links (8) | | |
| AI-ADVISOR-09 | The open panel never covers the question it points at: on a desktop the page makes room beside it (corner window, rail, either side), on a narrow window or a phone it steps aside when it points. | S | AI | frontend/chat-advisor (5) | | |
| AI-JOURNAL-01 | A conversation's page reads as it happened: what was said, what the visitor and what the assistant chose, where it led, what was refused and why; how far they got; every step word for word; saved as a text file; read by the AI in place. | A | AI | backend/chat-journal (7) | | |
| AI-JOURNAL-02 | The list of conversations: rows with the first message, how far it got and what went wrong; figures, search, period, product and "What happened" (any of the ticked) load in place, Back and Forward step through; the notice tells whether the scheduled analysis runs; the run task refuses GET and a second concurrent run. | A | AI | backend/chat-journal-list (12) | | |
| AI-JOURNAL-03 | A conversation's review is stored and shown by category, an unstructured one still shows, one sent as text inside its findings is read, and recommendations derive from it. | A | AI | backend/chat-lessons-structured (4) | | |
| AI-JOURNAL-04 | A conversation is linked to the cart, the quote and the order that came out of it; an unpaid online order does not count; other conversations stay without (3.8.472). | S | AI | frontend/chat-conversation-outcome (4) | | |
| AI-REC-01 | The recommendations list shows what needs action ranked by payoff, its filters narrow it and stay in the address, and the detail opens from a row and from &rec= (3.8.290). | A | AI | backend/chat-recommendations (3) | | |
| REC-WF-01 | Settings: each recommendation group's people are picked as accounts with the searchable account list and removed again; other groups stay. | A | AI | backend/recommendation-workflow (1) | | |
| REC-WF-02 | Migration 3.8.290: a group's e-mail contact of an account becomes that account, others are dropped, the vendor contact is skipped; the Settings say so once. | L | AI | backend/recommendation-workflow (1) | | |
| REC-WF-03 | Supervisor mode: the supervisor hands a new item out with a deadline, the assignee is e-mailed and sees it on their home page, works it with a note and hands it in, the supervisor is e-mailed and completes it; the history has every step. | J | AI | backend/recommendation-workflow (1) | | |
| REC-WF-04 | Direct mode: a group's person takes an item, cannot dismiss without a reason, dismisses with one, reopens and completes it. | J | AI | backend/recommendation-workflow (1) | | |
| REC-WF-05 | A supervisor's own recommendation (with evidence notes, no evidence rows) is handed out and behaves like one from the analysis. | J | AI | backend/recommendation-workflow (1) | | |
| REC-WF-06 | An overdue item: the assignee and the supervisor get one reminder a day, a second run the same day sends nothing; the list marks it overdue. | L | AI | backend/recommendation-workflow (1) | | |
| REC-WF-07 | An account named for nothing has no Recommendations menu item, no panel, and the screen and the detail refuse it. | A | AI | backend/recommendation-workflow (1) | | |
| REC-WF-08 | A write through the entity API runs the workflow: history, the assignee's e-mail, and a dismissal without a reason is refused. | A | AI | backend/recommendation-workflow (1) | | |
| REC-M2 | Magento: everybody named for the recommendations is an admin user, never a customer - the picker, the stored id, the reminder e-mail; the role resource "See all recommendations" opens all of them. | J | AI | | | cbx-magento recommendation-people.admin (3) |

| REC-WF-09 | The reminders about recommendations are a scheduled job of their own (also run by WP-Cron and Magento cron), independent of the AI assistant; `configbox:recommendations:remind` sends nothing twice a day. | L | AI | backend/recommendation-workflow (1) | | |
| REC-VR-01 | While the relay is off, a vendor recommendation is edited, a visitor quote removed and sent by hand; the hub's answer is shown and the send recorded (local hub). | A | AI | backend/recommendation-vendor-review (1) | | |
| REC-VR-02 | Keeping a vendor recommendation back needs a reason and it stays back when the relay is switched on. | A | AI | backend/recommendation-vendor-review (1) | | |
| REC-VR-03 | With the relay on nothing waits for review and a relayed one shows as sent. | A | AI | backend/recommendation-vendor-review (1) | | |
| AI-REC-02 | Demanded wishes aggregate into the ledger over a chosen window, "unknown" is not shown as zero, the retired Insights address lands here, and the vendor sharing preview works. | A | AI | backend/chat-insights-demand (7) | | |
| AI-ASSIST-01 | The back-office assistant panel shows a transcript and an activity trail, follows along in the product tree, survives a reload, finishes a turn that outlives its page, and can be stopped. | A | AI | backend/assistant-panel (9) | | |
| AI-ASSIST-02 | An admin gets their own conversations back, newest first; resuming rebuilds transcript and trail; deleting asks first and never deletes a working conversation; nobody loads another's. | A | AI | backend/assistant-conversations (9) | | |
| AI-ASSIST-03 | A storefront, unowned or malformed conversation reference yields nothing in the back office. | A | AI | backend/assistant-conversation-ownership (2) | | |
| AI-ASSIST-04 | An image in the chat box is kept for its uploader, sent as a reference and never as bytes, and anything that is not an image is refused. | A | AI | backend/assistant-image-upload (2) | | |
| AI-ASSIST-05 | Under exactly its scopes the assistant can author a complete materials list; without the materials scope the call is refused by name. | L | AI | api/assistant-materials-authoring (3) | | |
| AI-AGLOG-01 | Every MCP tool has a level, a category and a sentence in the agent activity log's map; each level records what it should with who, connection, duration and request id; a product look-up says what was looked up; a refused call is recorded with the reason the assistant was given; the store's "what is recorded" setting is respected; an order carries its net amount; personal data is not kept in the detail. | L | C2 | api/agent-activity-log (4), shared api/agent-log-map (1) | | |
| AI-AGLOG-02 | A customer reads their own agent activity and nobody else's, whatever the request asks for; a visitor gets nothing. | L | | api/agent-activity-log (1) | | |
| AI-AGLOG-03 | Old agent activity is removed, the finest entries sooner; `agentlog:prune` counts on a dry run, removes on a real one and refuses a bad option. | L | | api/agent-activity-log (1) | | |
| AI-AGLOG-04 | The back office's Agent activity screen lists what assistants did in sentences with who and which connection, the notable entries marked; the Show menu, Notable only and the other filters narrow it without a page load; an entry unfolds; a link narrows the list to one tool. | A | | backend/agent-activity (3) | | |
| AI-AGLOG-06 | The Show menu leaves configurator selections out until ticked, splits the product look-ups by what was looked up, keeps the notable entries whatever is ticked, and is remembered for the session. | A | | backend/agent-activity (1) | | |
| AI-AGLOG-07 | The Agents menu narrows the back office list to chosen agents; `agents[]=<agent connection id>` (the agent list's link) opens it for one; picking a customer under "For whom" narrows the menu to their agents at once. | A | | backend/agent-activity (1) | | |
| AGJ-01 | A connected AI agent is told where to start, what a question takes, that feedback is part of adding and how to report a problem; the product overview carries lists and addresses. | L | C2 | api/agent-shopping-journey (1) | | |
| AGJ-02 | Every question says what it takes; a value of the wrong kind, an unknown answer and an incomplete configuration are refused in words that name what is accepted or open. The feedback gate: `cbx_shop_add_to_cart` without `feedback` adds nothing and shows what to send, invalid feedback lists what is wrong, with feedback the line is added. | L | C2 | api/agent-shopping-journey (1) | | |
| AGJ-03 | A sales partner's agent does the whole journey: cart, edit a line, quantity, copy, remove, quote for a named customer, take the quote back and change it, quote again, order. | L | C2 | api/agent-shopping-journey (1) | | |
| AGJ-04 | A direct customer's agent quotes for themselves, revises, orders; where the store holds agent orders the acceptance waits and nothing is ordered. | L | C2 | api/agent-shopping-journey (1) | | |
| AGJ-05 | `cbx_shop_report_problem` records what an agent reports; an argument a tool does not know is named in `ignoredArguments`. | L | | api/agent-shopping-journey (1) | | |
| AGJ-06 | The agent journal keeps one session per connection and day with counters and events for refusals, feedback and reports; feedback is in the agent activity log. | L | | api/agent-shopping-journey (1) | | |
| AGJ-07 | With "Ask AI agents for feedback" off, `feedback` is optional and still recorded when sent. | L | | api/agent-shopping-journey (1) | | |
| AUU-01 | A file upload question tells an AI agent that it takes the address of the file (`{"url": …}`) with its file types and size limit; a bare file name is refused with that form; a what-if downloads nothing. | L | | api/agent-upload-by-url (1) | | |
| AUU-02 | An address that is not on the public internet (loopback, private, link-local, IPv6 forms, a number as host, the store's own host), one with credentials and one that is not http(s) is refused and nothing is stored; the activity log names host and path without the query string; the agent journal records the failure. | H | | api/agent-upload-by-url (1) | | |
| AUU-03 | The file's content decides its type: a web page named like an image and a text file are refused as the wrong type; a missing file is not reachable. | H | | api/agent-upload-by-url (1) | | |
| AUU-04 | A PNG behind an address is stored like an uploaded file under a generated name, is served, replaces the previous file and is on the cart line; its extension comes from its content. | L | | api/agent-upload-by-url (1) | | |
| BE-AGJ-01 | Conversations has a tab for customers' AI agents with the customer, the agent and how it ended; Recommendations has the switch Humans / Agents / Both (default Both), and recommendations from agents carry a badge; an agent session opens as what happened with a link to the agent activity list. | A | | backend/agent-journal-switch (3) | | |
| BE-AGJ-04 | The vendor relay's envelope says where a recommendation and each evidence entry came from; `chatadvisor:analyze --source` takes both, human or agent and exits 2 otherwise. | L | | backend/agent-journal-switch (1) | | |
| BE-AGJ-05 | An agent session is a full record: every call is a numbered request with its arguments and the store's answer in short; what the store's own checks noticed is listed above with links to the requests, stands under the call in the review's text, makes the session due for review, and can be filtered in the list. | L | | backend/agent-journal-switch (1) | | |
| AJC-01 | The store's checks on AI agents' calls are a registry: ten checks, each with kind (state, contract, flow), severity and title. | L | | api/agent-journal-checks (1) | | |
| AJC-02 | closed-cart-write: a change to a cart that already became a quote or an order is a serious finding; the call that closes the cart is not. | L | | api/agent-journal-checks (1) | | |
| AJC-03 | added-line-missing: a cart that does not show the line the agent added last is a serious finding, unless the agent moved it. | L | | api/agent-journal-checks (1) | | |
| AJC-04 | totals-mismatch: net plus tax that is not gross, and lines that do not sum to the total, are findings. | L | | api/agent-journal-checks (1) | | |
| AJC-05 | quote-drift: a quote that reads another total or line count than when it was made is a finding; a changed status or a line added on purpose is not. | L | | api/agent-journal-checks (1) | | |
| AJC-06 | missing-promised-field: a question without selectionFormat, a product without description, link or SKU, a description cut mid-sentence and a configurable product priced 0.00 are findings - one per kind of gap, naming every product; a product priced by its configuration is not. | L | | api/agent-journal-checks (1) | | |
| AJC-07 | refusal-without-next-step: a refusal that names no tool and no accepted value is a finding. | L | | api/agent-journal-checks (1) | | |
| AJC-08 | ignored-arguments: an argument the tool does not know is a finding. | L | | api/agent-journal-checks (1) | | |
| AJC-09 | product-ping-pong and long-session-no-cart: going back and forth between two products, and 40 calls without reaching the cart, are findings. | L | | api/agent-journal-checks (1) | | |
| AJC-10 | foreign-cart-line: work on a line of an older, still open cart is a finding. | L | | api/agent-journal-checks (1) | | |
| AQC-01 | Requesting a quote uses up the cart: the answer names the quoted cart and the customer's new current cart, and a configuration still in progress moves to the new cart. | H | | api/agent-quoted-cart (1) | | |
| AQC-02 | Every change to a line of a cart that became a quote is refused, naming the quote and what to do instead; line and quote stay as they were. | H | | api/agent-quoted-cart (1) | | |
| AQC-03 | A copy of a quoted line lands in the customer's current cart. | L | | api/agent-quoted-cart (1) | | |
| AQC-04 | A cart that became a quote cannot be quoted or ordered again. | H | | api/agent-quoted-cart (1) | | |
| AQC-05 | A session on the fixed store has no closed-cart-write finding; the refusals are on record. | L | | api/agent-quoted-cart (1) | | |
| API-01 | An AI agent reads a product whole: texts incl. detail panes, page, picture with alt text, identifiers, lead time, weight, order unit, the store's AI advice, the price state. | L | | api/agent-product-info (1) | | |
| API-02 | The AI assistant is told the same about a product as an AI agent, field by field; its catalogue brief carries the short facts. | L | | api/agent-product-info (1) | | |
| API-03 | No product is given a price of 0: an unpriced product has no figure and says a quote gives the price; answers with a picture carry its address. | L | | api/agent-product-info (1) | | |
| API-04 | A customer whose prices are given in a quote (quote pricing "Manual pricing") gets no figure from the agent tools nor from the assistant: products, answers, configuration, cart, briefing. | H | | api/agent-product-info (1) | | |
| API-05 | An AI agent can ask for the picture of a configuration (include_image): the rendered visualization as a public address, the same for the same configuration; a product without visualization says so. | L | | api/agent-product-info (1) | | |
| AGD-01 | Quote and order links an AI agent hands out are readable addresses inside the customer's area on the store's own address. | L | | frontend/agent-documents-in-the-area (1) | | |
| AGD-02 | A quote an assistant made reads "You, via <assistant>" in the customer area's list and on the quote; its document address serves the PDF. | L | | frontend/agent-documents-in-the-area (1) | | |
| AI-AGLOG-05 | A customer sees their assistants' activity on the account page, as a page of its own and as a tab of the partner area, without the raw call data. | S | | frontend/agent-activity-account (3) | | |
| AI-AGLOG-08 | The customer's own list has the same Show menu (without back office kinds), Notable only and an Agents menu, also opened by `agents[]=<id>`. | S | | frontend/agent-activity-account (1) | | |
| AI-AGLOG-09 | When an agent requests a quote or places an order, its earlier steps (look-ups, configuration, selections, cart) are linked to it; an order from a quote gets the quote's run-up; `configbox:agentlog:link` links the history, idempotently. | L | C2 | api/agent-activity-log (1) | | |
| AI-AGLOG-10 | "What the agent did for this" on a quote (back office and the customer's page) opens the list of what led to it, selections included, each step linking to the quote. | A S | C2 | backend/agent-activity (1), frontend/agent-activity-account (1) | | |
| AI-AGLOG-11 | An entry about a back office record names it by its title next to its id ("Changed question “Door” (728229)"), also once the record is deleted. | A | | backend/agent-activity-names (1) | | |
| AI-AGLOG-12 | Record titles, the kind of record and product titles in the activity list are read in the reader's language, whatever language the agent's request ran in. | A | | backend/agent-activity-names (1) | | |

### Admin: views, lists, forms, tasks, errors

| ID | Must be proven | Class | Needs | Joomla | WordPress | Magento |
|---|---|---|---|---|---|---|
| ADM-VIEW-01 | The dashboard, product tree, pages and answers views render, and the ConfigBox admin menu is present. | A | | backend/admin-views (5) | specs/admin-views.admin.spec.ts (4); specs/smoke.admin.spec.ts:A1: dashboard renders with the ConfigBox menu | |
| ADM-VIEW-02 | Every processed view announces itself once with the `cbx:view-ready` event, and the deprecated shim still relays. | A | | backend/view-ready-event (2) | | |
| ADM-VIEW-03 | Admin controls follow the dark colour scheme. | J | | backend/admin-dark-mode (1) | n/a because wp-admin is light-only and the WordPress platform pins ConfigBox's admin to the light scheme (getAdminColorScheme) | |
| ADM-VIEW-04 | A record seeded over the API is editable in the admin list of its product. | A | | backend/fixture-crosscheck (1) | | |
| ADM-LIST-01 | Listing filters return exactly the matching records (questions by page, answers by question, pages by product). | A | | backend/listing-filters (3) | | |
| ADM-LIST-02 | A referenced record in a list or form links to that record's form, filled. | A | | backend/intra-list-links (1) | | |
| SET-ORG-01 | The Settings screen shows its groups in eight titled sections, in order; no field stands outside a group, and each of ~40 fields is in its group. | J | C2 | backend/settings-organisation (1) | | |
| SET-ORG-02 | Sales partners off hides every partner field - in its group and the three in Approvals, Sign-in security and AI agents - behind a note; the stored values are kept and show again when switched on. | A | C2 | backend/settings-organisation (1) | | |
| SET-ORG-02b | Switching sales partners on in the same session puts no built-in default over a stored partner choice (AI agents for sales partners, website group). | A | C2 | backend/settings-organisation (1) | | |
| SET-ORG-03 | An untouched Settings save with sales partners off changes neither the config row, the agents' side table nor the Commerce settings store. | A | C2 | backend/settings-organisation (1) | | |
| SET-ORG-04 | Invoicing off hides its fields behind a note; saving either way keeps the stored invoice number prefix. | A | | backend/settings-organisation (1) | | |
| SET-ORG-05 | Every link the product builds to a settings group lands on it unfolded and scrolled into view. | A | C2 | backend/settings-organisation (1) | | |
| SET-ORG-06 | With Commerce off its groups are not shown and the two sections they belong to say so, linking to the Commerce switch; still no field outside a group. | A | | backend/settings-organisation (1) | | |
| SET-ORG-07 | Settings use British names (Licence key, MaxMind licence key) and "Countries and regions"; Customer Groups stand under Customers and sales partners, after Sales partners. | J | | backend/settings-organisation (1) | | |
| SET-ORG-08 | While Commerce is on (evaluation or live) the classic checkout settings stay, with a first-row note that they are not used and a link to the Commerce switch; no note while Commerce is off. | J | C2 | backend/settings-organisation (1) | | |
| SETUP-AS-01 | The setup assistant's "What will you use?" switches on what the chosen features need (sales partners) and shows exactly their steps. | J | C2 | backend/setup-assistant (1) | | |
| SETUP-AS-02 | Each assistant step shows its checklist items live and stores real values through the Settings pipeline (sales address) and the role pickers (quote pricer); action steps run the dashboard's tasks; the jobs step shows a cron line per needed job. | J | C2 | backend/setup-assistant (1) | | |
| SETUP-REC-01 | The setup assistant's step "Who acts on what visitors ask for" stores a supervisor and a person per group. | J | AI | backend/setup-assistant-recommendations (1) | | |
| SETUP-REC-02 | In the same step "No supervisor" switches supervision off and "Nobody yet" empties a group. | J | AI | backend/setup-assistant-recommendations (1) | | |
| SETUP-AS-03 | After the assistant, the dashboard lists no checklist item of the chosen features except the skipped step's, marked "Skipped in the setup assistant" with a link to its step. | J | C2 | backend/setup-assistant (1) | | |
| SETUP-AS-04 | Opened again from the dashboard, the assistant shows the chosen features ticked and the steps done before as Done, the skipped one as Skipped. | J | C2 | backend/setup-assistant (1) | | |
| SETUP-AS-05 | In the assistant the admin chooses themself as approver and quote pricer: they are put into Store approvers and Quote pricing, and the settings name them. | J | C2 | backend/setup-assistant (1) | | |
| SETUP-AS-06 | "Decide later" for a role stores nothing, marks the step Skipped and leaves the item on the dashboard's checklist. | J | C2 | backend/setup-assistant (1) | | |
| SETUP-AS-07 | The setup assistant's step "Who decides account requests": Somebody else is a searchable list of every account; the chosen account is named and may decide. | J | C2 | backend/setup-assistant (1) | | |
| SETUP-GD-01 | Every setup-assistant step says what it is for and what happens if it is skipped, explains its words behind a disclosure, and its Read more opens the guide in the help drawer at the step's own section; no link of a step leaves the assistant. | J | C2 | backend/setup-assistant-guide (1) | | |
| SETUP-GD-02 | The assistant's first step points out the on-screen help (Read more, the Help tab, the Assistant tab is something else); the last step points to the first product. | J | C2 | backend/setup-assistant-guide (1) | | |
| SETUP-GD-03 | On Payment and shipping a payment method is added in a dialog on the step; closing it shows the method offered at checkout and the step Done. | J | C2 | backend/setup-assistant-guide (1) | | |
| SETUP-GD-04 | Purchasing systems shows the cXML and OCI addresses of the site with Copy, and how many purchasing systems are connected. | J | C2 | backend/setup-assistant-guide (1) | | |
| SETUP-SC-01 | The setup assistant's groups step lists the accounts in no group with their details; ticked ones are put into a website group by XHR and leave the list - no reload. | J | C2 | backend/setup-assistant-shortcuts (1) | | |
| SETUP-SC-02 | Putting accounts into a group without choosing the group is refused at the field, nothing is sent. | J | C2 | backend/setup-assistant-shortcuts (1) | | |
| SETUP-SC-03 | "Manage customer groups" opens the customer groups list in a dialog; its validation shows there; the choice of customer groups follows when it closes. | J | C2 | backend/setup-assistant-shortcuts (1) | | |
| SETUP-SC-04 | The sales partners step's fix lets exactly the flagged partners it can fix price automatically, after a confirm listing them; a partner whose customer group may not see prices is left alone. | J | C2 | backend/setup-assistant-shortcuts (1) | | |
| SETUP-SC-05 | In the setup assistant a partner's record opens in a dialog and links to other screens open in a new tab - the assistant is never left. | J | C2 | backend/setup-assistant-shortcuts (1) | | |
| ADM-LIST-03 | A long option list renders as a collapsed panel whose filter scopes the bulk actions. | A | | backend/multiselect-panel (1) | | |
| ADM-FORM-01 | Every admin form saves what it loaded: Apply with no changes leaves the row byte-identical (22 forms), and a NULL survives. | A | | backend/no-op-save (23) | | |
| ADM-FORM-02 | The answer form shows the absorbed option fields, and the pricing switch shows either the static price or the calculation fields. | A | | backend/answers-editor (2) | | |
| ADM-FORM-03 | An uploaded image's file name is persisted on its record. | A | | backend/file-upload (1) | | |
| ADM-FORM-04 | An image put into a rich-text editor is downscaled, stored once as WebP, linked from the content, and refused when it cannot be re-encoded or its bytes disagree with its name. | A | | backend/editor-image-upload (5) | | |
| ADM-FORM-05 | The question form offers only the types a saved question may change to; a new question offers all. | A | | backend/question-type-lock (4) | | |
| ADM-FORM-06 | The cards answer form phrases its rule on request. | A | CUST | backend/cards-rule-explanation (1) | | |
| ADM-FORM-07 | Assigning a product to a list in the form persists; the list screen renders; the legacy controller name still resolves. | A | | backend/product-list-admin (3) | | |
| ADM-CRUD-01 | Store, copy, publish and ordering tasks answer with the right status and data: 422 on invalid data, 201 on copy, 400 on no selection, 404 on a missing id, a readable 500 on an unorderable model. | A | | backend/crud-tasks (9) | | |
| ADM-CRUD-02 | Delete always answers JSON, really deletes, keeps its alias, and answers 400 on an empty selection and 409 when the record is in use. | A | | backend/delete-task (5) | | |
| ADM-CRUD-03 | The record read tasks return the record shape with flat per-language keys, page with a capped limit, and refuse a missing id or an inactive language. | A | | backend/record-tasks (6) | | |
| ADM-CRUD-04 | Custom admin endpoints answer with proper status codes (currency base/default, dashboard warning, matrix upload, charset status). | A | | backend/admin-endpoints (5) | | |
| ADM-ERR-01 | A refused save reports every bad field at once and is shown on the form; an uncopyable record is a 409 with the reason; a failure anywhere in a deep copy rolls back every level; a system failure answers 500 with a log id and no detail; a missing record is a named 404. | A | | backend/error-handling (11) | | |
| ADM-BUILD-01 | A whole product can be built through the admin forms: product, pages, a question of every type, answers, calculations, a rule, detail panes; edited; deleted in the right order; and it configures and reaches the cart. | A | | backend/product-build-journey (10) | | |
| ADM-MEDIA-01 | A product's media gallery is authored in the product form: pictures, video files, YouTube (any URL form, stored as the id) and https embeds are added, refused when they cannot be shown, previewed, reordered; copy duplicates rows and files, a same-site import leaves the original's files, the cascade deletes rows and files. | A | | backend/product-media-admin (7) | | |
| ADM-RULE-01 | The rule editor lists a question's conditions, shows a picked value as text, and "Customer group is not …" is picked from a dropdown and survives save and reopen. | A | | backend/rule-editor-picker (3) | | |
| ADM-RULE-02 | An upload question offers "uploaded" and "not uploaded" as conditions. | A | | backend/rule-editor-upload-chips (1) | | |
| ADM-RULE-03 | A malformed rule is refused on save (missing or dangling AND/OR, empty group, unknown condition, question, field, operator), and a valid one is not. | A | | backend/rule-validation (7) | | |
| ADM-CALC-01 | Picking a product and then a calculation type leaves only that type's editor. | A | | backend/calc-subview-race (3) | | |
| ADM-CALC-02 | A code calculation authored in the admin stores and prices a real configuration. | A | | backend/calc-code-authoring (1) | | |
| ADM-CALC-03 | A formula built, partly removed and rebuilt in the admin stores and prices a real configuration. | A | | backend/calc-formula-authoring (1) | | |
| ADM-CALC-04 | A two-dimensional matrix authored with row and column edits stores and prices; its axis picker works by keyboard and stays open while used. | A | | backend/calc-matrix-authoring (3 of 9) | | |
| ADM-CALC-06 | The matrix grid works like a spreadsheet: 'Import from spreadsheet…' opens a dialog whose preview flags bad cells and unknown answers and then fills the grid; arrow keys and Enter move between cells; a pasted block fills from the focused cell; a big grid scrolls in its box with sticky headers; an empty cell looks different from 0; an Excel file goes through the same preview. | A | | backend/calc-matrix-authoring (4 of 9) | | |
| ADM-CALC-07 | Matrix numbers in either notation: an import or a pasted block is read with the decimal mark its numbers show (per column, else the whole import, else the admin's language - then a number that reads either way is marked 'Read as … - please check'); 'Numbers use' re-reads the import with the admin's choice; the grid shows and takes numbers in the admin's notation (de 1.234,5 / en 1,234.5) and stores them plain. | A | | backend/calc-matrix-authoring (1 of 9, plus 2 shared with ADM-CALC-06) | | |
| ADM-CALC-08 | Matrix and calculation form details: the axis picker opens below its link (the Import button stays free); a fresh grid gets one column/row per answer, none on 'No selection'; no duplicate question dropdowns below the grid; whole numbers in an import are not called ambiguous; a calculation's usage list names answers by question and title; a new calculation starts as a formula. | A | | backend/calc-matrix-authoring (1 of 9, plus the import test), backend/editor-ux-polish (1 of 3) | | |
| ADM-RULE-02 | Rule editor and answer form details: the answer's "while disabled" setting is always there and new answers grey out; the page filter keeps "Other conditions"; question entries stay inside their panel; a stored `or` shows as the localized OR chip like the blueprints. | A | | backend/editor-ux-polish (2 of 3) | | |
| ADM-CALC-05 | The matrix axis picker offers only questions that can carry an axis, and the interval and rounding settings are offered only when they apply, recomputed live. | A | | backend/calc-matrix-axis (8) | | |
| ADM-TOK-01 | The API token screen lists, filters, mints (secret shown once, and it authenticates), revokes for good, refuses nameless and copied tokens, and deletes. | A | | backend/api-tokens (6) | | |
| ADM-PAY-01 | The payment method form leads with the provider, swaps its fields live, leaks no secret, and keeps a stored secret when the field is left blank. | A | CHK | backend/payments-method-form (3) | | |
| ADM-PAY-02 | The payments ledger shows a payment, and settle and note really work. | A | CHK | backend/payments-ledger (1) | | |
| ADM-PAY-03 | A payment connector installed on the site is offered on the payment method form. | A | CHK | backend/payment-connector-offered (1) | | |
| ADM-ORD-01 | Every order renders its manufacturing slip as a PDF, and an invoice generates with the store's address block. | A | CHK | backend/order-pdfs (2) | | |
| DOC-CODE-01 | A position's configuration code is frozen with the order and printed on the quotation, invoice and manufacturing slip (and in the mails' order overview) only while the store setting is on. | A | CHK | backend/order-pdfs (1) | | |
| INV-PDF-01 | A B2B invoice is A4, carries invoice number and dates, the configured line with its code, and the net amount, rate and tax per rate, adding up to the total. | A | CHK | backend/invoice-pdf (1) | | |
| INV-PDF-02 | A B2C invoice renders in the order's language with gross lines and the tax included per rate. | A | CHK | backend/invoice-pdf (1) | | |
| INV-PDF-03 | An invoice to a business in another EU country with its VAT ID is VAT-free with the Article 138 note and both VAT IDs, no tax rows; a domestic customer with a VAT ID is charged VAT and no supply is claimed. | A | CHK | backend/invoice-pdf (1) | | |
| INV-PDF-04 | An invoice released in the back office is stored in the order's language and downloads as Invoice_<number>.pdf with its issue date (the stored release time) and the due date from the payment term. | A | CHK | backend/invoice-pdf (1) | | |
| INV-PDF-05 | The classic order overview (checkout, order page, admin order, mails, quotation) shows one tax row per rate, each the tax of its own positions; the quotation prints its issue date. | A | CHK | backend/invoice-pdf (1) | | |
| INV-PDF-06 | The invoice asks for payment the way the order is paid: bank transfer with the due date, the payment terms and the store's bank account; cash on delivery; paid ("Paid in full on … by …"); a payment provider with payment instructions (Swiss QR-bill) like a bank transfer; anything else a neutral "Amount due". | A | CHK | backend/invoice-pdf (1) | | |
| INV-PDF-07 | The totals block of an invoice is never split over two pages. | A | CHK | backend/invoice-pdf (1) | | |
| SEL-01 | A long line's selections fold after the store's number on every quote and order page (partner/customer area, back office quote, classic order and cart Details) behind an accessible "Show all N selections" button; 0 shows all; mails print the first ones and "and K more"; PDFs stay complete. | A | | frontend/selections-folding (8) | | |
| ADM-ORD-02 | Order screen mutations answer 400 without an order and explain themselves when the store is not in that invoicing mode. | A | CHK | backend/order-tasks (5) | | |
| ADM-LOG-01 | A PHP notice from outside ConfigBox reaches the site's own error log (PHP's error_log, WordPress' debug.log) and is noted in configbox_php_platform_errors.log; a notice from a ConfigBox file stays in configbox_php_messages.log only. | L | | backend/logging (1) | | |
| ADM-LOG-02 | When the licence manager gives no add-on list the warning is written at most once a day per licence key (another key at once); every request still asks. | L | | backend/logging (1) | | |
| ADM-LOG-03 | Settings read during an update script log nothing for a side table a later script creates (fresh install); outside updates they load as before. | L | | backend/logging (1) | | |

### Catalog operations

| ID | Must be proven | Class | Needs | Joomla | WordPress | Magento |
|---|---|---|---|---|---|---|
| CAT-COPY-01 | A copied product's rules and formulas point at the copy's own questions and answers. | A | | backend/product-copy-rules (1) | | |
| CAT-DEL-01 | Cascading product delete: the preview reports the graph and a confirmation word; the delete removes pages, questions, answers and own calculations; shared calculations block it whole; a batch with an unknown id deletes nothing; the dialog unlocks only on the typed word. | A | | backend/product-delete-cascade (10) | | |
| CAT-DEL-02 | A product whose calculations read its own questions, a sibling calculation or each other deletes cleanly; a calculation of another product still blocks. | A | | backend/product-delete-cascade-matrix (6) | | |
| CAT-XFER-01 | The transfer screen lists and filters products, exports a package, imports it back with references aimed at the imported records, and exact-ID import overwrites, prunes and recreates. | A | | backend/product-transfer (6) | | |
| CAT-XFER-02 | Adversarial imports are handled: a package imported twice, an unresolvable reference, a newer format version, a non-package, an exact-mode prune that destroys cart data after warning. | A | | backend/product-transfer-scenarios (6) | | |
| CAT-XFER-03 | Imported into a different id space, every internal reference points at the imported records, external ones resolve by name, axes and code are re-aimed, and the product prices identically. | A | | backend/product-transfer-divergent-ids (7) | | |
| CAT-XFER-04 | A product carrying every product feature moves to a separate install with the same inventory and intact references. | A | | backend/product-transfer-full-product (4) | | |

### Console

| ID | Must be proven | Class | Needs | Joomla | WordPress | Magento |
|---|---|---|---|---|---|---|
| CLI-DOCS-01 | `docs:reference --check` passes: the reference pages of every MCP tool (back office and storefront), webhook event and CLI command match the code; a tool page lists its input and output, an event page its payload, a CLI page its options and exit codes; every back-office tool declares an `outputSchema`. | L | | cli/docs-reference (5) | | |
| CLI-TYPES-01 | `generate-types --check` passes and would catch drift; `--ignore-customization` builds a stock set elsewhere; every `appliesWhen` names a real field. | L | | cli/cli-commands (3) | | |
| CLI-RELAY-01 | `chatadvisor:relay --dry-run` prints a valid versioned envelope and sends nothing; the quote switch strips visitor wording. | L | AI | cli/cli-commands (2) | | |
| CLI-PAY-01 | `payments:poll` sweeps pending payments and exits zero. | L | CHK | cli/cli-commands (1) | specs/cli-suite.cli.spec.ts:payments-poll sweeps with exit 0 | |
| CLI-MIGRATE-01 | `migrate --status` reports cleanly and exits zero when nothing is pending. | L | | cli/cli-commands (1) | specs/cli-suite.cli.spec.ts:migrate --status reports up to date with exit 0 | |
| CLI-LEGACY-01 | Upgrades from 3.4: question rules, answer rules and formulas in the words from before 3.5.2 are rewritten to today's (3.5.2 names the stock columns itself; 3.8.312 repairs sites that went through the old 3.5.2); running it again changes nothing. | L | | cli/upgrade-legacy-rules (2) | | |
| CLI-UPL-01 | `uploads:sweep` removes only orphans past the grace period. | L | | cli/cli-commands (1) | | |
| CLI-ENGINE-01 | `engine:status` names the pinned sources version, the directory served and the bundle origin. | L | | cli/cli-commands (1) | | |
| CLI-CONFIG-01 | `config:get` reads a setting and `config:list` names it. | L | | cli/cli-commands (1) | | |
| CLI-SYSVAR-01 | A system variable survives write, read and overwrite; an unknown one is not reported as a value. | L | | cli/cli-commands (2) | | |
| CLI-TASK-01 | `run-task` reaches a storefront controller task and an admin controller. | L | | cli/cli-commands (2) | | |
| CLI-ERR-01 | An unknown command exits non-zero. | L | | cli/cli-commands (1) | | |
| CLI-HELP-01 | Every `configbox:*` command's help ends with its exit codes (0 and 1 at least, in the shared format), and the CLI doc names every stock command. | L | | cli/cli-commands (1) | | |
| CLI-HELP-02 | A wrong command line (unknown option, missing argument) exits 1, and `chatadvisor:analyze --source=<wrong>` exits 2, as the helps say. | L | | cli/cli-commands (1) | | |
| CLI-EXPORT-01 | `api:export` refuses an unknown format, normalises its paths, stamps the live site as base URL, and warns when none is given. | L | | cli/cli-commands (5) | | |
| CLI-TOKEN-01 | `token:mint` works by preset and by legacy scope (with a warning) and refuses an unknown scope; `token:scopes` prints the whole vocabulary, and `--json` agrees. | L | | cli/cli-commands (4) | | |
| CLI-XFER-01 | `product:export` and `product:import`: export by SKU, refuse an ambiguous SKU, refuse warnings without `--force` (and `--force` alone never asks), block an id clash unless `--new-ids`, name what failed and what was kept, and an exact import onto the same product keeps materials groups, calculation links and picture names. | L | | cli/product-transfer-cli (11) | | |
| CLI-SEED-01 | `sampledata:seed` refuses a site not marked as dev or demo unless forced, and names a wrong layer or section. | L | C2 | cli/sample-data-seed (2) | | |
| CLI-SEED-02 | `sampledata:seed` writes nothing on a dry run, seeds both layers, and leaves everything alone on the second run. | L | C2 | cli/sample-data-seed (2) | | |
| CLI-SEED-07 | `sampledata:seed --section=logo` puts the demo logo in place as the store's logo, once, and never over a logo the store uploaded. | L | C2 | cli/sample-data-seed (1) | | |
| CLI-SEED-08 | `sampledata:seed --section=store` puts the demo logo in place and fills in the demo company's details (address, VAT ID, register, managing director, bank) only where Store information is empty, once; the demo settings switch the configuration code on. | L | C2 | cli/sample-data-seed (1) | | |
| CLI-SEED-03 | `sampledata:seed --reset` removes and remakes the chosen layer's Commerce records and touches no other layer. | L | C2 | cli/sample-data-seed (1) | | |
| CLI-SEED-04 | `sampledata:seed --report` prints the inventory of the set. | L | C2 | cli/sample-data-seed (1) | | |
| CLI-SEED-05 | Every demo product of the sample data carries a SKU, the store's tax class, an image and finished descriptions in both languages. | L | | cli/sample-data-seed (1) | | |
| CLI-SEED-06 | `sampledata:seed` fills what an existing product lacks (tax class, descriptions, image) and applies the definition's corrections, keeps the store's own texts, and changes nothing on a second run. | L | | cli/sample-data-seed (1) | | |
| CLI-SEED-09 | The demo set counts every kind (11 partners, 7 direct companies, 5 single customers, 28 quotes, 16 orders, four currencies) and has a partner with its territory and manager in every region (DACH, Western Europe, Nordics, USA, Canada). | L | C2 | cli/sample-data-seed (1) | | |
| CLI-SEED-10 | The demo documents, made through the freeze path, show every quote and order state, both pricing modes, the store's and the partner's price layers, discounts and every VAT treatment (domestic, intra-EU, export). | L | C2 | cli/sample-data-seed (1) | | |
| CLI-SEED-11 | Every seeded demo order's totals add up: net = lines less discount, tax = tax rows = tax per rate, gross = net + tax. | L | C2 | cli/sample-data-seed (1) | | |
| CLI-SEED-12 | Every person of the demo layer is an account of the host (no party without a host user, no e-mail with two parties). | L | C2 | cli/sample-data-seed (1) | | |
| CLI-SEED-13 | On a site marked as dev or demo (`CB_SAMPLE_DATA=1`), `sampledata:seed --section=store` writes the Fjordholm identity and logo over the store's own (the website excepted); a forced-only run keeps the store's own. | L | C2 | cli/sample-data-seed (1) | | |
| CLI-SEED-14 | A normal `sampledata:seed` run gives the buyers an earlier version wrote as "Demo buyer <city>" / "Demo street 1" / 00000 the definition's company, contact, address and phone - on the party, its address and the history's frozen document addresses - only where the old value still stands; ids, numbers, totals and dates stay; a second run changes nothing. | L | C2 | cli/sample-data-seed (1) | | |
| CLI-SEED-15 | The demo set has a sales partner quote on the B2B products (DEMO-Q-35: two control cabinets and a belt conveyor for Bayern Metallbau), sent, in negotiation, with partner prices so commission and overage show; demo documents are frozen in their customer's language (German item, question and answer names for a German customer). | L | C2 | cli/sample-data-seed (1) | | |
| LIC-01 | A signed entitlement is stored; one with a forged signature is refused and the stored one keeps applying; an expired licence past grace turns the add-ons off. | L | | backend/licence-addons (1) | | cbx-magento licence-addons.admin (1) |
| LIC-02 | Without an add-on its back-office screens leave the menu (one muted entry per add-on), a screen shows the not-in-licence card, a JSON task answers 403 ADDON_REQUIRED. | A | | backend/licence-addons (1) | | cbx-magento licence-addons.admin (1) |
| LIC-03 | Without `ai` the REST API answers store keys 403 ADDON_REQUIRED (addon, reason), the description endpoints too, the Swagger page a neutral note; the key works again when `ai` returns. | L | | backend/licence-addons (1) | | cbx-magento licence-addons.admin (1) |
| LIC-04 | An API area that needs a second add-on (materials = bom) answers with that add-on; GET stays allowed for 90 days after it ended. | L | | backend/licence-addons (1) | | cbx-magento licence-addons.admin (1) |
| LIC-05 | MCP: tools of a missing second add-on are not listed and refuse a call with ADDON_REQUIRED; without `ai` stdio exits 2 and HTTP answers 403. | L | | backend/licence-addons (1) | | cbx-magento licence-addons.admin (1) |
| LIC-06 | A command of a missing add-on exits 2 with one `addon_required:` line; base commands run. | L | | backend/licence-addons (1) | | cbx-magento licence-addons.admin (1) |
| LIC-07 | Without `ai` no store webhook event is dispatched (no delivery row); subscriptions are kept. | L | | backend/licence-addons (1) | | cbx-magento licence-addons.admin (1) |
| LIC-08 | Without `ai` the customer area offers no AI agents and no agent activity tab, and the storefront never mentions the licence. | L | C2 | backend/licence-addons (1) | | cbx-magento licence-addons.admin (1) |
| LIC-09 | A preview started in the client portal reaches the shop through the nudge: the add-on runs, with days left and Keep it. | A | | backend/licence-addons (1) | | cbx-magento licence-addons.admin (1) |
| LIC-10 | A failing check: from day 2 the could-not-check notice with Check now, past three days the add-ons pause; base keeps running. | A | | backend/licence-addons (1) | | cbx-magento licence-addons.admin (1) |
| LIC-11 | When an add-on ends its data is kept, downloadable as a ZIP (no secrets) for 90 days, and back unchanged when it returns. | A | | backend/licence-addons (1) | | cbx-magento licence-addons.admin (1) |
| LIC-12 | The licence nudge reaches a store without `ai` (202) and makes it check; a forged nudge is refused. | L | | backend/licence-addons (1) | | cbx-magento licence-addons.admin (1) |
| LIC-13 | An add-on command run with HTTP_HOST set runs (no addon_required) and leaves the stored entitlement untouched. | L | | cli/licence-cli-identity (1) | | |
| LIC-14 | An add-on command run without HTTP_HOST or --live-site (cron) runs as the installation: the licence names the address its web requests recorded, never the console placeholder. | L | | cli/licence-cli-identity (1) | | |
| LIC-15 | `api:export --live-site=https://store.example.com` runs and prints the live store's URLs, while the licence still identifies this installation; the stored entitlement is unchanged. | L | | cli/licence-cli-identity (1) | | |
| LIC-16 | Another development host as --live-site never makes the console re-check the licence or rebind the stored entitlement. | L | | cli/licence-cli-identity (1) | | |

| CLI-SEED-16 | A demo line's frozen answers make sense together: the quantity text box says the line's quantity, and DEMO-Q-33 (twelve cabinets for Canada) holds 115 V and the UL listing with a 4-week delivery that nothing contradicts. | L | C2 | cli/sample-data-seed (1) | | |
| LIC-01 | A signed entitlement is stored; one with a forged signature is refused and the stored one keeps applying; an expired licence past grace turns the add-ons off. | L | | backend/licence-addons (1) | | |
| LIC-02 | Without an add-on its back-office screens leave the menu (one muted entry per add-on), a screen shows the not-in-licence card, a JSON task answers 403 ADDON_REQUIRED. | A | | backend/licence-addons (1) | | |
| LIC-03 | Without `ai` the REST API answers store keys 403 ADDON_REQUIRED (addon, reason), the description endpoints too, the Swagger page a neutral note; the key works again when `ai` returns. | L | | backend/licence-addons (1) | | |
| LIC-04 | An API area that needs a second add-on (materials = bom) answers with that add-on; GET stays allowed for 90 days after it ended. | L | | backend/licence-addons (1) | | |
| LIC-05 | MCP: tools of a missing second add-on are not listed and refuse a call with ADDON_REQUIRED; without `ai` stdio exits 2 and HTTP answers 403. | L | | backend/licence-addons (1) | | |
| LIC-06 | A command of a missing add-on exits 2 with one `addon_required:` line; base commands run. | L | | backend/licence-addons (1) | | |
| LIC-07 | Without `ai` no store webhook event is dispatched (no delivery row); subscriptions are kept. | L | | backend/licence-addons (1) | | |
| LIC-08 | Without `ai` the customer area offers no AI agents and no agent activity tab, and the storefront never mentions the licence. | L | C2 | backend/licence-addons (1) | | |
| LIC-09 | A preview started in the client portal reaches the shop through the nudge: the add-on runs, with days left and Keep it. | A | | backend/licence-addons (1) | | |
| LIC-10 | A failing check: from day 2 the could-not-check notice with Check now, past three days the add-ons pause; base keeps running. | A | | backend/licence-addons (1) | | |
| LIC-11 | When an add-on ends its data is kept, downloadable as a ZIP (no secrets) for 90 days, and back unchanged when it returns. | A | | backend/licence-addons (1) | | |
| LIC-12 | The licence nudge reaches a store without `ai` (202) and makes it check; a forged nudge is refused. | L | | backend/licence-addons (1) | | |

## Cases per area

| Area | Cases | Tests (Joomla) |
|---|---|---|
| SMK, HOST, DEMO | 17 | 42 |
| API-TOK, API-KEY, API-REST, API-DESC, API-RESP, API-ROUTE, API-SHAPE, API-SESS | 34 | 159 |
| API-RT | 7 | 32 |
| API-MCP | 17 | 80 |
| API-SMCP, API-OAUTH, API-HOOK, SRCH | 22 | 68 |
| CFG | 21 | 70 |
| CART, CHK | 16 | 38 |
| C2 | 64 | 147 |
| TZ | 9 | 9 |
| C2 | 70 | 153 |
| C2 | 66 | 149 |
| MAT | 13 | 53 |
| AI | 21 | 100 |
| ADM | 38 | 150 |
| CAT | 7 | 40 |
| CLI | 19 | 42 |
| **Total** | **291** | **1013** |
| **Total** | **298** | **1023** |

By class: L 130 cases (shared spec, first wave), A 73 and S 18 (second wave), H 49 (per platform),
| **Total** | **288** | **1010** |

By class: L 127 cases (shared spec, first wave), A 77 and S 18 (second wave), H 47 (per platform),
J 2. The "Not covered anywhere yet" section proposes 47 more.

## Not covered anywhere yet

Features that have code, and in most cases documentation, but no test on any platform. Found by
reading `cbx/docs/features/latest/` and `cbx/docs/admin-guide/` against the list of test titles and
by searching the spec sources. Each gets a proposed ID so a spec can claim it. "No test" means no
test title and no assertion was found; where the feature is only touched in passing, that is said.

### Storefront and pricing

| Proposed ID | Missing proof | Evidence that it is a feature | Class |
|---|---|---|---|
| CFG-RULE-07 | A rule with "Customer group is / is not" gates a question or answer at runtime, for a signed-in customer of that group and for a guest. Only picking and storing the condition is tested (ADM-RULE-01). | `cbx/classes/rule_condition_types/ConfigboxConditionCustomerGroup.php` | L |
| CFG-PRICE-03 | A calculation that reads the customer group prices differently per group. | `cbx/classes/calc_term_types/ConfigboxCalcTermCustomerGroup.php` | L |
| CFG-PRICE-04 | Customer-group quantity discounts reduce the total at their thresholds. No spec mentions a discount. | `admin-guide/commerce/set-up-customer-groups.md` | L |
| CFG-PRICE-05 | Recurring prices: a recurring total beside the one-off total, in the configurator, cart and order. Only the data keys are pinned. | `admin-guide/pricing/recurring-pricing.md` | S |
| CFG-PRICE-06 | Switching the currency changes every displayed price by the currency's factor. | `admin-guide/commerce/manage-currencies.md`; the currencies module | H |
| CFG-PRICE-07 | Tax: a country- or zone-specific rate applies to the right customer; B2C mode shows gross prices. The dev site runs one class at 20 % (Austria; EU consumers at their country's rate from the EU VAT rate table). | `admin-guide/commerce/set-up-taxes.md` | L |
| CFG-PRICE-08 | Weight: answer weights and calculated weights add up to the shipping weight (rules on weight are covered by CFG-RULE-03; the total is not). | `admin-guide/pricing/weight-and-shipping-weight.md` | L |
| CFG-VIS-01 | The visual preview stacks the selected answers' images in order. | `admin-guide/products/set-up-the-visual-preview.md` | S |
| CFG-PANE-01 | Product detail panes render on the product page and in lists as configured. Authoring is covered (ADM-BUILD-01); display is not. | `admin-guide/products/product-detail-panes.md` | S |
| CFG-LOGIN-01 | A configurator set to signed-in customers only turns a guest away. | `features/latest/configurator-and-storefront.md` ("The configurator can be for signed-in customers only") | H |
| CFG-EDIT-01 | Editing a product from the storefront as an admin. | `admin-guide/products/edit-from-the-storefront.md` | H |
| CFG-REVIEW-01 | A review is approved in the back office and appears. Writing one is covered (`product-reviews.spec.ts`); approving is not. | `admin-guide/orders/moderate-reviews.md`; `reviews`, `reviewform` controllers | H |
| CFG-EXAMPLE-01 | Example configurations are offered and load. | `adminexamples` screen; `examples` controllers | S |

### Checkout and orders

| Proposed ID | Missing proof | Evidence | Class |
|---|---|---|---|
| CHK-SHIP-01 | The delivery step offers the shipping methods of the customer's zone, and the chosen method's price (flat or by weight) is in the total. Shipping records are only no-op-saved. | `admin-guide/commerce/set-up-shipping.md`; `checkoutdelivery` controller | H, `CHK` |
| CHK-MAIL-01 | Order notifications are sent at their status with the configured text, in the customer's language. | `admin-guide/orders/set-up-order-emails.md` | L, `CHK` |
| CHK-ACCT-01 | A customer sees their orders and saved carts on the account pages and can reopen one. | `userorder`, `user` controllers; `admin-guide/orders/quotations-and-saved-carts.md` | H, `CHK` |
| CHK-ACCT-02 | Registration outside save-cart, and password reset. | `user`, `customerform` controllers | H |
| ADM-ORD-03 | An order's status is changed in the admin and the change has its effects (notification, webhook, materials push). Only the refusals are tested (ADM-ORD-02). | `admin-guide/orders/process-an-order.md` | A, `CHK` |
| ADM-ORD-04 | The customer list and customer form: find, edit, change group. | `admin-guide/orders/manage-customers.md` | A |

### Commerce 2

| Proposed ID | Missing proof | Evidence | Class |
|---|---|---|---|
| C2-RATE-01 | The per-product and per-group commission and overage screens store their rates. The resulting percentage is asserted through MCP (C2-AGENT-04), the two screens are not driven. | `productgrouprates`, `salespartnerproducts` controllers | A, `C2` |
| C2-PARTNER-QUOTE-04 | The rest of the quote-only path in the browser: the partner raises the quote, sees it released, and cannot accept it. The configurator's buttons are covered (C2-PARTNER-QUOTE-03) and the refusal is asserted through MCP (C2-AGENT-04); the storefront journey is not. | `accounts.md` (Nordlicht Handel GmbH) | H, `C2` |

### Admin

| Proposed ID | Missing proof | Evidence | Class |
|---|---|---|---|
| ADM-SETUP-01 | The setup wizard runs once on a fresh install and stores licence, store identity, country, tax mode and currency. | `admin-guide/getting-started/run-the-setup-wizard.md`; `adminpostinstall` | A |
| ADM-DASH-01 | The dashboard's health checks report a real problem (charset, file structure, failed update, cron not running) and link to the fix. Only the view rendering and one endpoint are tested. | `admin-guide/getting-started/check-the-dashboard.md` | A |
| ADM-CRON-01 | The recurring jobs (maintenance cleanup, payment polling, webhook delivery, scheduled analysis, part sync) run from the host's scheduler. | `admin-guide/getting-started/schedule-the-recurring-scripts.md` | H |
| ADM-VIEW-05 | Every admin screen in `admin-guide/_screens/` at least renders. Five views are opened by ADM-VIEW-01 and 22 forms by ADM-FORM-01; reviews, notifications, examples, customer fields, licence, connectors, webhooks and the materials screens have no test that opens them. | 75 screen pages in `admin-guide/_screens/` | A |
| ADM-HOOK-01 | The webhook screens: create, test, read deliveries, retry. The API side is covered (API-HOOK-01). | `admin-guide/settings/connect-webhooks.md` | A |
| ADM-MAT-01 | The materials screens (list editor, preview, check, references, changes, kits, sources, sync runs) are driven by no test except the part picker. | `admin-guide/materials/*.md` | A |
| ADM-HELP-01 | The on-screen help opens and can be overridden by the store. | `features/latest/admin-experience.md` ("The help is on the screen, and it is yours to change") | A |

### Console and MCP

| Proposed ID | Missing proof | Evidence | Class |
|---|---|---|---|
| CLI-MIGRATE-02 | `migrate` applies a pending script; a failing script freezes updates; `migrate:unblock` (`--dry-run`, clear, `--skip-version`) lifts the freeze. | `cli-and-mcp-inventory.md` §2 | L |
| CLI-CHARSET-01 | `charset --status` exits non-zero on a non-conforming table and `charset` converts it. | as above | L |
| CLI-STRINGS-01 | `strings:purge --status` reports orphans and `strings:purge` removes exactly those. | as above | L |
| CLI-CACHE-01 | `cache:clear` clears, and a change made behind the cache shows afterwards. | as above | L |
| CLI-CONFIG-02 | `config:set` stores a valid value, refuses an invalid one and a non-editable setting. | as above | L |
| CLI-TOKEN-02 | `token:list` shows the effective state; `token:revoke` takes effect on the next request. Both run only as helpers today. | as above | L |
| CLI-CLIENT-01 | `client:create` creates a machine client whose secret works at the token endpoint, and `--revoke` turns it off. | as above | L, `C2` for ordering |
| CLI-PUNCH-01 | `punchout:account` creates, lists and revokes. Used as set-up only today. | as above | L |
| CLI-MAT-01 | `materials:verify` exits non-zero on a differing reference; `materials:sync` runs one source and the schedule. | as above | L |
| CLI-HOOK-01 | `webhooks:deliver` sends what is due, `--now` everything, `--test` the test event. | as above | L |
| CLI-ANALYZE-01 | `chatadvisor:analyze` reviews idle conversations within `--max`. | as above | L, `AI` |
| CLI-CUSTOM-01 | `custom` lists and runs a site's own command, and a broken commands file breaks only that command. | `features/latest/cli.md` ("Your own commands, in the upgrade-safe layer") | L |
| CLI-HELP-01 | Every command's `--help` names every option and the current scope vocabulary (three help texts are stale today, see the inventory §2.3). | as above | L |
| API-MCP-18 | The operations tools do their work, not only pass the scope gate: `cbx_apply_migrations`, `cbx_unblock_migrations`, `cbx_purge_orphaned_strings`, `cbx_set_system_var`, `cbx_set_order_status`. Each is named in one spec, which checks scopes. | inventory §3.1 | L |
| API-MCP-19 | Product snapshots: `cbx_list_product_snapshots` (named in no spec) and `cbx_restore_product_snapshot`. | inventory §3.1 | L |
| API-SMCP-09 | `cbx_shop_preview_selection` (named in no spec), and the tools named once: compare configurations, product information sources, saved carts. | inventory §3.2 | L |

### Things that are covered on Joomla only by accident of the host

These are not gaps in Joomla, but a shared spec has to stop relying on them:

- The base fixture lives in product id 25 (`sample-data.md` §4).
- `createProductListMenuItem`, `deleteMenuItem` and `setGuidedToursEnabled` in the `testautomation`
  controller are Joomla code.
- Several specs pin tool counts ("exactly 6 tools", "exactly seven tools carry the destructive
  annotation") that differ on a host without ConfigBox orders.
- `tests/docs/SPECS.md` has drifted from the suite in places: it still says "exactly six tools carry
  the destructive annotation" where the spec says seven, lists 7 tests for
  `product-transfer-cli.spec.ts` where there are 10, and has no rows for `materials-orders`,
  `intra-list-links`, `order-tasks`, `record-tasks`, `full-product`, `shared-accounts`, the two
  `content/` specs and `smoke/site`. The counts in this document come from the suite, not from that index.

## Proposed changes

Platform sessions add rows here instead of editing the tables above: a case that is missing, a
class that is wrong, a host hand-off case that replaces a `CHK` or `C2` row.

| Date | Platform | Proposal |
|---|---|---|
| 2026-12-12 | WordPress | WordPress: New case HOST-LOGIN-04 (H): a guest cart follows the customer through the host login, and the host logout returns the storefront to a guest cart. Proven by `specs/customer.identity.spec.ts` (U2, U3); no row fits it today. |
| 2026-12-12 | WordPress | WordPress: New case HOST-ACCT-02 (H): the platform's `createPlatformUser()` creates a host account once, with the default role and the person's locale, and refuses a taken or invalid address. Proven by `specs/platform-user.cli.spec.ts` (1). |
| 2026-12-12 | WordPress | WordPress: New case CHK-ORDER-01 (H, `CHK`): a configured product is ordered end to end with an offline payment method; the shipping cost and a payment method's fee reach the payable amount. Proven by `specs/checkout.frontend.spec.ts` (O1, O2). O1 also covers part of proposed CHK-SHIP-01: the single flat method is applied and its cost is in the summary. Zone choice and weight pricing are not covered. |
| 2026-12-12 | WordPress | WordPress: New case CFG-STATE-01 (S): an answer survives navigating away from its page and back, and the running total adds up selections made on different pages. Proven by `specs/configurator-state.frontend.spec.ts` (S1, S2). CFG-RENDER-03 is close, but its page-2 greying and page id are not asserted here, so that cell stays empty. |
| 2026-12-12 | WordPress | WordPress: "Not covered anywhere yet" has no platform columns, though WordPress already proves some of it. ADM-VIEW-05: `specs/admin-views.admin.spec.ts` (51) opens every CBX menu screen, the Settings and record screens, the six Commerce screens, and the first record's form of each, plus product forms 1 to 5, and checks each for PHP output and JS errors. CLI-CUSTOM-01: `specs/custom-cli.cli.spec.ts` (7). CLI-TOKEN-02: `specs/cli-suite.cli.spec.ts:token mint/list/revoke round-trip` and `specs/api-v1.endpoint.spec.ts:a revoked token stops working on the next request`. |
| 2026-12-12 | WordPress | WordPress: The Commerce 2 section's "WordPress: Commerce is off today" and the `C2` flag's expected WordPress consequence ("n/a while Commerce is off") are out of date. Commerce 2 is on here in `eval` mode, so the C2 rows are empty (not proven), not n/a. |
| 2026-12-12 | WordPress | WordPress: API-MCP-06 left empty: 4 of its 5 shared tests run here. "reports custom question types…" skips because this site's customization layer carries no custom question types. Flag that half of the case `CUST`, or split it; the stock half is proven by the shared spec. |
| 2026-12-12 | WordPress | WordPress: Partly covered, cell left empty: SRCH-03 by `specs/site-search.frontend.spec.ts` (5). It covers the title, an answer, a store-defined field (the customization seam) and a catalog change reaching the index by itself. It does not cover weights, unpublishing, deletion or a second language. |
| 2026-12-12 | WordPress | WordPress: Partly covered, cell left empty: HOST-MENU-01 by `specs/catalog.frontend.spec.ts` (L1 x4, L2). The lists are opened by their slug, not through the site's navigation, and the configurator URL is not asserted. HOST-LOGIN-01 and HOST-LOGIN-03 have only the valid sign-ins (global-setup, U2, U3), with no invalid-credentials test. SMK-01: P4 loads `/` but asserts no status. |
| 2026-12-12 | WordPress | WordPress: Partly covered, cell left empty: CFG-PRICE-01 by `specs/configurators.frontend.spec.ts` (C2 x4). The surcharge delta and the shown surcharge are covered; a calculation on a slider is not. CHK-ADDR-01: checkout runs only as the signed-in customer, never as a guest. |
| 2026-12-12 | WordPress | WordPress: Partly covered, cell left empty: C2-PARTNER-APPLY-03 by `specs/partner-area.frontend.spec.ts` (P1, P2). The request page renders and a guest is sent to sign in and back, but no application is submitted and no approved partner is taken to the area. C2-PARTNER-AREA-01 by P2 and P3: the addresses are read back and unknown ones are 404, but only as a guest, with no PDF opened and in one language. |
| 2026-12-12 | WordPress | WordPress: Partly covered, cell left empty: API-TOK-01 by `specs/api-v1.endpoint.spec.ts` (no token, revoked token). Not covered: an expired token, a listing without secrets on REST, a read token refused a write. API-SMCP-05: only the `llms.txt` and server-card announcement (`api-v1` "agent discovery documents"). API-OAUTH-01: only the discovery documents. |
| 2026-12-12 | WordPress | WordPress: Partly covered, cell left empty: API-MCP-10 by `specs/product-delete.cli.spec.ts` (3): a product is built, read back and deep-deleted through MCP, translations included. "Every writable field" and "shared records survive" are not asserted. CAT-DEL-01: the same spec covers the dry run and the cascade through MCP, not the admin screen or the blockers. API-MCP-14 by `specs/product-transfer-cli.cli.spec.ts` (1): only the check and the refusal of unacknowledged warnings. |
| 2026-12-12 | WordPress | WordPress: Partly covered, cell left empty: CLI-XFER-01 by `specs/product-transfer-cli.cli.spec.ts` (7), which exports by id. Export by SKU and the ambiguous-SKU refusal are not covered. CLI-TYPES-01: `--ignore-customization` and `--schema-drift` are run, but no `--check` pass. CLI-EXPORT-01: only writing and the unknown format. CLI-TASK-01: an admin controller only. CLI-RELAY-01: the `--dry-run` exit code and the refusal while off, with no envelope check. CLI-UPL-01: `--dry-run` only. CLI-ENGINE-01: asserts the vocabulary set and the bundles, not the sources version and the directory. CLI-ERR-01: only an unknown `custom` subcommand. The same spec partly covers proposed CLI-STRINGS-01, CLI-PUNCH-01, CLI-MAT-01 and CLI-HOOK-01 (status and refusal paths only). |
| 2026-12-12 | WordPress | WordPress: Partly covered, cell left empty: CLI-TOKEN-01 by `specs/cli-suite.cli.spec.ts` (4). Covered: minting by preset and by legacy scope, refusing an unknown scope, `token-scopes` with `--json` parsing. Not covered: the legacy-scope warning, `--json` agreeing with the table. |
| 2026-12-12 | WordPress | WordPress: Partly covered, cell left empty: CFG-RULE-01 by `specs/cargo-bike.frontend.spec.ts:F2`. Rain cover is hidden on load under the default Child seat answer and follows it live both ways. No test loads a page with a stored non-default selection and checks the gated state. |
| 2026-12-12 | WordPress | WordPress: API-MCP-08 left empty: `specs/cli-suite.cli.spec.ts` covers `--read-only` refusing a write tool at call time and withholding the write tools from `tools/list`, but no read tool is called under the grant. One read call would complete it. |

## Open questions

1. **Class S.** The adapter proposal names library, admin and host seams. The configurator and the
   advisor panel in a host page are a fourth kind. Is "S, shared spec through `productUrl()`"
   accepted, or do these stay per platform?
2. **Where is the line between `CHK` and neutral for the runtime API?** `addProductToCart` and
   `getCart` work on ConfigBox's own cart on every host, Magento included, as a scratch space. Are
   API-RT-01/02 and API-SMCP-03 then neutral on Magento, or `n/a`? The flag is set conservatively.
3. **Are the `DEMO` cases part of parity?** They hold only once the sample data is the same
   everywhere (`sample-data.md`). Until then they are Joomla's.
4. **PunchOut on Magento** (CHK-PUNCH-01): the cart that goes back to the purchasing system is
   ConfigBox's. Does Magento get PunchOut at all?
5. **Granularity.** 225 cases for 933 tests. Some rows bundle ten tests (ADM-ERR-01, MAT-REF-01); a
   platform that proves seven of ten cannot say so in one cell. Split on demand, or accept
   "partial: 7 of 10, missing …" as a cell value?
6. **Who owns this file?** Proposed: cbx-joomla keeps the case list and the Joomla column; each
   platform keeps its own column; changes to cases go through "Proposed changes".
7. **ADM-VIEW-03 (dark mode) and API-MCP-07 (compressed output) are marked J.** Both could be
   stated host-neutrally ("follows the host admin's colour scheme", "answers JSON whatever the host
   does to output"). Worth a row per host, or leave as Joomla's?
