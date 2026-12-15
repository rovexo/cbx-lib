# CBX 4 — breaking changes log (for customizations)

The running, dated index of every core change that can break customization code in `data/customization/`.
**Append a new entry at the top whenever core work introduces another breaking change.** Each entry links
to the playbook that carries the detailed fix.

Legend: 🟢 auto-converted (shim present, code still works, deprecation logged) · 🟡 partial (safe cases
shimmed, some need manual edits) · 🔴 manual (must edit your customization).

---

## 2026-12-15 — Release packages leave out the sample data and the test-automation controller (4.0.1) 🔴

From 4.0.1 on, the Joomla, WordPress and Magento packages no longer carry the component's
`sampledata/` folder (the Fjordholm demo store, about 7 MB) or `controllers/testautomation.php` (the
E2E suite's fixture seam). Both stay in the component repository for development, demo and test sites.

| Your code | What happens now | Do |
|---|---|---|
| A deploy or provisioning script runs `configbox:sampledata:seed` (`wp configbox sampledata-seed`) on a store installed from a package | it prints "Sample data isn't part of release packages; it's available in development checkouts" and exits with 1; nothing is written | seed from a development checkout, or drop the step |
| A customization or script calls `controller=testautomation` (or `ConfigboxControllerTestautomation`) | 404 `NOT_FOUND` ("The requested controller does not exist"); `configbox:run-task testautomation …` fails | it was never an API; use the entity API, the CLI or `configbox:custom` |
| Reads files under `sampledata/` (pictures, the definition) | they are not on a fresh install from a package | copy what you need into `data/customization/` |

A store upgraded from an earlier package keeps the files that package put there: the installer deletes
only what `helpers/retired_files.txt` names, and neither path is on it.

## 2026-12-15 — Magento: the packages are rovexo/cbx-lib and rovexo/cbx-magento, the module is Rovexo_Cbx 🔴

CBX 4 starts over on Magento under its own names (Martin's decision). Nothing changes for Joomla or WordPress.
The URL route (`/configbox/…`), the custom option type `configbox`, the product attribute
`configbox_product_id`, the shared `Configbox*` classes and the database tables keep their names.
`bin/magento setup:upgrade` carries a database over: the data patches carry their old names as aliases (none
runs twice), and the patch `Rovexo\Cbx\Setup\Patch\Data\MoveFromRovexoConfigbox` renames the admin roles'
ACL rules, the `cbx_permissions` attribute's source model and drops the old `setup_module` rows. (4.0.0 named the engine package `rovexo/cbx`; from 4.0.1 it is
`rovexo/cbx-lib`, the name of its public repo. Require `rovexo/cbx-magento ^4.0.1`.)

| Your code | What happens now | Do |
|---|---|---|
| `composer.json` requires `rovexo/configbox-magento2` / `rovexo/configbox-php` | those names get no CBX 4 release | require `rovexo/cbx-magento` (it pulls `rovexo/cbx-lib ^4.0`) |
| PHP or XML naming `Rovexo\Configbox\…` (a plugin, a preference, a `type` in di.xml, an observer) | the class does not exist | `Rovexo\Cbx\…` - same class names after the namespace |
| A module that declares `<sequence><module name="Rovexo_Configbox"/></sequence>`, or a template / asset id `Rovexo_Configbox::…` | the module does not exist; the file is not found | `Rovexo_Cbx`, `Rovexo_Cbx::…` |
| The customization module `Rovexo_ConfigboxCustomizations` in `app/code/Rovexo/ConfigboxCustomizations/` | the lib no longer looks there: custom CLI commands, observers, properties, overrides and the release number are not found | rename it `Rovexo_CbxCustomizations` in `app/code/Rovexo/CbxCustomizations/` (registration.php, module.xml with `<sequence>Rovexo_Cbx</sequence>`, its namespace) |
| An ACL check or a role export with `Rovexo_Configbox::settings` (or any `Rovexo_Configbox::…`) | `setup:upgrade` renamed the stored rules; a hard-coded old id matches nothing | `Rovexo_Cbx::…` |
| Code that instantiates `Rovexo_Configbox_KenedoLoader` | still works (a deprecated subclass, kept while the dev checkouts move) | `Rovexo_Cbx_KenedoLoader` |
| CSS or a test that targets the admin menu entry `#menu-rovexo-configbox-configbox` | Magento derives the id from the menu item: `#menu-rovexo-cbx-configbox` | the new id |
| An install from the vendor path `vendor/rovexo/configbox-php` (flat or `src/Rovexo/Configbox`) | the lib is looked for in `vendor/rovexo/cbx-lib` only | install `rovexo/cbx-lib` |

## 2026-12-15 — API identifiers move to cbx-configurator.com: problem `type` URIs and schema `$id`s 🔴

CBX's website moved from configbox.at to **cbx-configurator.com**, and the identifiers the API hands out
moved with it. They are names, not addresses anyone fetches, but a client that compares them as strings
breaks. Built in one place each: `ConfigboxApiResponse::TYPE_BASE` and
`ConfigboxApiResourceSchemas::SCHEMA_BASE_ID`.

| Your code | What happens now | Do |
|---|---|---|
| Matches an RFC 9457 problem's `type` (`https://www.configbox.at/api/errors/validation-failed`, `…/record-in-use`, `…/addon-required`, …) | the type is `https://www.cbx-configurator.com/api/errors/<slug>`; the slug is unchanged | match the new base, or better the slug or the `code` field (`VALIDATION_FAILED`), which did not change |
| Resolves or compares a resource schema's `$id` (`https://www.configbox.at/schemas/cbx/resources/order.json`) - a schema registry, an Ajv `addSchema()` key, a `$ref` to it | the `$id` is `https://www.cbx-configurator.com/schemas/cbx/resources/<type>.json` | register and reference the new `$id` |
| Keeps a copy of `openapi.json`, the Postman collection, `generated/schemas/resources/*.json` or `generated/js/records.d.ts` | the copy names the old identifiers | download / regenerate it (`configbox:api:export`, `configbox:generate-types`) |

Not affected: the `code` of every problem, the HTTP statuses, the schemas' contents, the REST and MCP
paths (they are on your own store), and the legacy setting `license_manager_satellites` (its default
stays `licenses.configbox.at`, the licence manager of the older engines).

## 2026-12-15 — WordPress: CBX pages wrap the block theme's header and footer like every other page 🟢

On a block theme, CBX's own storefront pages (partner area, customer area, approvals, sign-in, …:
`external/kenedo/platforms/wordpress/tmpl/index.php`) printed the theme's header and footer with
`block_template_part()`. That prints the part's inner blocks only. They are now rendered as
`core/template-part` blocks, the way WordPress's template canvas renders them on every other page. So:

| Your code | What happens now | Do |
|---|---|---|
| A plugin or theme filter on `render_block_core/template-part` (a language picker, a banner in the header) | now runs on CBX pages too | - |
| CSS that relied on the header's first group being a direct child of `.wp-site-blocks` on CBX pages (`body > .wp-site-blocks > .my-header-group`) | the group sits inside `<header class="wp-block-template-part">` (and the footer inside `<footer …>`), the same as on the theme's own pages | target the selector the theme's own pages need |

Classic themes are unchanged (`get_header()` / `get_footer()`).

## 2026-12-15 — Tasks that change something answer a POST with the form token only 🔴

A plain GET to the storefront's `controller=user&task=removeOrder&cid[0]=<id>` deleted the order: a link
or an image tag on any other site could make a signed-in visitor's browser do it (cross-site request
forgery). `KenedoController::execute()` now asks every task for its **request guard** before it runs it
(`docs/technical/com_configbox_kenedo_controller.md` §7a): a task that changes something - every generic
record task that writes (`store`, `apply`, `delete`, `copy`, `publish`, `storeOrdering`, …) and every task
whose name starts with a verb like `remove`, `save`, `set`, `accept`, `decide`, `revoke`, `send`, `add`,
`create`, `copy`, `release` - answers only a **POST carrying the session's form token** (field
`cb_form_token` or header `X-CB-Form-Token`). Storefront and back office alike.

| Your code | What happens now | Do |
|---|---|---|
| A template link to a task that changes something (`<a href="…task=removeOrder…">`, `task=removeCartPosition`, `task=copyCartPosition`, `task=checkoutCart`, an admin `task=delete` link) | the GET is refused: **405** `METHOD_NOT_ALLOWED` (or, opened as a page, the message "This can only be done with a button on the page" and back) - nothing changes | make it a `<form method="post">` with `<?php echo ConfigboxFormTokenHelper::getHiddenField();?>` and a button. The cart's remove/copy links keep working while `cart.js` runs (it posts them). |
| A server-rendered `<form method="post">` to such a task | works while JavaScript runs (`main.js` adds the token); without JavaScript **403** `FORM_TOKEN_INVALID` | print `ConfigboxFormTokenHelper::getHiddenField()` in the form |
| JS calling a task through `configbox/server` or `cbj.ajax` | works - the token is sent as a header automatically | - |
| JS calling a task with `fetch()` or a raw `XMLHttpRequest` | **403** `FORM_TOKEN_INVALID` | add the header `X-CB-Form-Token: server.config.formToken` (or the field `cb_form_token`) |
| A custom controller task that changes something, with a name that does not say so (`doIt`) | not guarded (as before) | declare it: `getTaskGuards()` returning `array('doIt' => KenedoController::GUARD_FORM)` |
| A custom task that only reads, named with one of the verbs (`setupInfo`, `addressList`) | GET refused | rename it, or declare `GUARD_NONE` in `getTaskGuards()` |
| A custom callback another system calls (PSP, ERP) with a verb name | refused | declare `GUARD_NONE` and check the caller yourself (signature, secret, key) |
| Runtime API clients (cookie jar, no browser) calling `startConfiguration`, `setSelection`, `finishConfiguration`, cart `removePosition`/`copyPosition`/`editPosition`/`setCartPositionQuantity`, `loginUser`, `logoutUser`, `registerUser`, `user/store` | unchanged by POST; a GET is refused (405); a browser posting from another site is refused | send them by POST (the documented way) |
| `configuratorpage/makeSelection` or `addConfigurationToCart` by GET | **405** | POST |
| `cart/addProductToCart`, `cart/editCartPosition` links | unchanged on the shop; refused when opened from another site | - |
| A customization posting `id`, `platform_user_id` or `group_id` with the storefront customer form (`user/store`, `rfq/processQuotationRequest`, `saveorder/saveOrder`) | ignored: the visitor's own record, host account link and customer group are kept (`ConfigboxUserHelper::pinCustomerDataToCurrentUser()`) - a posted id overwrote another customer's record and a posted host account id led to a password-less sign-in as that account | set the customer group in the back office or in an observer, never from the form |
| E2E specs posting to tasks with `page.request` | **403** `FORM_TOKEN_INVALID` | `headers: await formTokenHeaders(page.request)` (`tests/support/form-token.ts`), or `CbEndpoint.useFormToken()` |

Not affected: the REST API and MCP (`/cbx-api/v1/…`, `/cbx-api/mcp`, keys and tokens), agent commerce,
OAuth, PunchOut, payment callbacks (IPN, return, webhook, bridge), `testautomation`, the CLI.

---

## 2026-12-14 — Licensing: the store API, webhooks and MCP need the add-on "AI agents, procurement and API" 🔴

CBX is licensed as a base licence plus three add-ons - `portal` (Sales partner portal), `ai` (AI
agents, procurement and API), `bom` (Bill of materials) - and the component now asks the signed
entitlement before it runs an add-on's surface (`ConfigboxLicense::has()`,
`docs/technical/com_configbox_licensing.md`). **Until the licence server is live the gating is not
enforced** (`ConfigboxLicense::isEnforced()`): an install without a configured server keeps every
add-on. Development sites install a full entitlement with `configbox:licence:dev-install`.

| Your code | What happens without the add-on | Do |
|---|---|---|
| Calls `/cbx-api/v1/…` with a store API key (ERP sync, headless configurator) | 403 `application/problem+json`, `code` `ADDON_REQUIRED`, `addon` `ai`, `reason` `addon_required: ai`. The key is not revoked and works again when `ai` returns | branch on `code`/`addon`; the store needs `ai` for any integration over the API |
| Reads `openapi.json`, `schemas/*`, `postman.json` | the same 403; `docs` renders "The API of this shop is not switched on." | - |
| Uses `/cbx-api/v1/materials/…` or the partner area | needs `bom` / `portal` as well: 403 with that `addon` (GET stays allowed for 90 days after the add-on ended) | - |
| Listens to store webhooks | no event is dispatched without `ai` (no delivery row; subscriptions kept); `territory.*` also need `portal`, `materials.*` and the *include materials* part `bom` | - |
| Uses the back-office MCP server (`configbox:mcp`, `/cbx-api/mcp` with a back-office token) | stdio exits 2 with `addon_required: ai — …` on stderr; HTTP answers 403 `ADDON_REQUIRED`. `cbx_resolve_materials` / `cbx_check_materials` need `bom` (not listed, a call answers a tool error with `code` `ADDON_REQUIRED`) | use the base CLI commands for deployments (migrate, cache, product export) |
| Runs `configbox:token:mint`, `api:export`, `generate-types`, `agentlog:link`, `chatadvisor:relay`, `punchout:account`, `client:create`, `materials:sync`, `materials:verify` | exit code **2**, one stderr line `addon_required: <id> — …` | treat exit 2 as "not licensed", not as a failure of the run |
| Calls `Commerce2Partner::isEnabled()` / `ConfigboxStorefrontMcpHelper::isEnabled()` / `ConfigboxPunchoutHelper::isAvailable()` / `ConfigboxChatAdvisorHelper::isConfigured()` / `ConfigboxCustomerWebhooks::isEnabled()` in a customization | they now also answer false without the add-on | for the store's own switch alone use `Commerce2Partner::isSwitchedOn()` |
| Overrides `views/adminlicense/tmpl/default.php` or the dashboard's licence card | the screen was rewritten (licence, add-ons, Check now); the card is rendered server-side, `admindashboard.getLicenseInfo` is gone | take over the new templates |
| Customer-area tab list (`getTabs()`) | the `activity` tab needs `ai` | - |

---

## 2026-12-14 — Configurator page: underline tabs, the image answers' (i) in the title, a full-width picture 🟡

Three storefront look changes in `assets/css/configurator.css` and two templates; no class was renamed.

- **Page tabs** (`views/blocknavigation`) are underline tabs: no box, the current page in the accent
  colour with a 3px bar under it, the others muted, one hairline under the bar; on a narrow screen the bar
  scrolls sideways (configurator.js keeps the current tab in view and toggles `cb-tabs-more-start` /
  `cb-tabs-more-end` on the `ul` to fade an edge). The rules are scoped to
  `.cb-content.block-navigation.tab-style .nav.nav-tabs …` and reset background, border, radius and shadow,
  so a host template's `.nav-tabs` look (Cassiopeia's boxed bar) no longer shows. Colours are custom
  properties on the wrapper: `--cb-configurator-tab-accent` (default `--cb-primary`, what `.btn-primary`
  uses), `--cb-configurator-tab-muted`, `--cb-configurator-tab-line`. The link gains `aria-selected`.
- **Image answers** (`views/question_images`): the info icon (tooltip and modal) now sits **inside**
  `.answer-title`, after a new `.answer-title-text` span, glued to the last word, with the class
  `answer-info-icon`; it used to be a sibling of the `label`. The answer modal itself stays where it was.
  An input with an icon gets `aria-labelledby` (title text and price). A click on the icon no longer
  selects the answer (configurator.js cancels the label's default).
- **Product picture**: the 50px inset left and right of `.wrapper-visualization` from 992px up is gone;
  the picture spans the column like the selections overview.

| Your code | What happens | Do |
|---|---|---|
| Styles the tabs through `.nav-tabs .nav-link` / `.active` with a selector weaker than the core's | the core's underline look wins | raise your selector's weight, or set the three custom properties on `.block-navigation` |
| Overrides `views/question_images/tmpl/default.php` | your copy keeps the icon under the title; the click guard only acts on `label .answer-info-icon` | take over the new title markup if you want the icon on the title's line |
| Positions or finds the answer's icon as a sibling of the label (`.answer > .cb-popover`, `label + .fa-info-circle`) | it is inside `.answer-title` now | use `.answer .answer-info-icon` |
| Relies on the 50px inset of the picture (e.g. an overlay placed against it) | the picture is 100px wider at 992px and up | re-check the overlay; add the margin back on `.wrapper-visualization` in your CSS if you want the inset |

---

## 2026-12-14 — Sales partner supervisors; employees may see only their own quotes and orders (update 3.8.265) 🟡

A sales partner's person is an **Employee** or a **Supervisor** (`#__cbx_party_relationship.partner_role`:
`supervisor`, NULL = employee - not `role`, which still marks a buying company's member only). A partner
says what its employees see in `#__cbx_company.employee_visibility`: `own`, `all`, or `inherit` the store
setting `partner_employee_visibility` (default `own`). **Existing partners were set to `all` by the
update**, so nothing changes for them until the store says otherwise; partners made from now on follow
the store setting. Supervisors see everything. `Commerce2QuoteService::visibilityCondition()` narrows for
an employee who sees their own documents only: what they raised (`author_party_id`) or bought
(`customer_party_id`) - so the partner area, document pages and PDFs, `/v1/my/*`, the MCP tools,
approvals and spec search all follow. A supervisor invites, changes roles, suspends and removes
colleagues (`ConfigboxCommerce2PartnerTeam`); a partner's employee can now be suspended like a buying
company's member (`isSuspendedPlatformUser()` no longer requires `role`).

| Your code | What happens | Do |
|---|---|---|
| An API client acting as an ordinary employee of a NEW sales partner (or one the store set to `own`) lists `/v1/my/quotes`, `/v1/my/orders` or calls `cbx_shop_list_quotes` | it gets the employee's own documents only, a colleague's document answers 404 | make the person a supervisor, or set the partner's `employeeVisibility` to `all` |
| Reads `salesPartner.earnedOnOrders` of `cbx_shop_get_account` | for an employee who sees their own documents, it sums their own orders; the account gains `salesPartner.role` and `salesPartner.seesDocuments` (`company` / `own`) | accept the fields |
| Parses the `member` / `company` shape strictly | new `member.partnerRole` (`employee` / `supervisor`, null in a buying company), `company.employeeVisibility` | accept them |
| Queries partner documents with `sales_partner_id = …` for a signed-in person | still returns the whole company's | go through `visibilityCondition()` for what a person may see |
| Invites into a sales partner with `ConfigboxInvitationHelper::invite()` | unchanged for staff; with the new 4th argument (`$inviterPartyId`, a supervisor) an existing account gets a link too and joins after accepting (`acceptWithAccount()`) | nothing for staff invitations |
| Overrides `views/commerce2partner/tmpl/default.php` (Company tab) | "Who signs in for the company" (`.commerce2-partner-people`) is replaced by `colleagues.php` ("Accounts in this company") | take over the require of `colleagues.php` |

---

## 2026-12-14 — A text without a translation is shown in the store's main language 🟡

Until now a product, question or answer text missing in a language was empty on the website. It is now
the main language's: the setting *Shop Manager default language* (`language_tag`) if that language is
active, else the first active one (`KenedoLanguageHelper::getMainLanguageTag()`; on Joomla the first one installed,
`#__languages` by `lang_id`, so the choice no longer depends on the database's row order). This holds for **texts
to be shown**: a record's plain key (`$product->title`), `ConfigboxCacheHelper::getTranslation()` and
`getOrderTranslation()` **without** a language argument, and the site search. The keys per language
(`title_de_DE`), both methods **with** a language argument, copies, exports and orders hold what is stored,
`''` included. URL segments (types 17 and 18) never fall back.

| Your code | What happens | Do |
|---|---|---|
| Leaves a text empty in one language to hide it there (`if ($question->description)`) | the main language's text is shown | enter a text in that language, or test the key per language (`description_de_DE`) |
| Finds missing translations by an empty `$record->title` | finds none | test the key per language |
| Reads `#__configbox_strings` with SQL | as before: no fallback | use `getTranslation()` |

---

## 2026-12-14 — Company members can be suspended; removing one hands their quotes and orders over (update 3.8.235) 🟡

A buying company's administrator can **suspend** a member (`#__cbx_party_relationship.suspended_at`,
`suspended_by_party_id`) and **remove** one (`ConfigboxCommerce2Mandate::removeMember()`). A suspended
member cannot sign in on any platform (ConfigBox's sign-in answers 403 `ACCOUNT_SUSPENDED`; a signed-in
session is signed out by `ConfigboxUserHelper::syncWithPlatformUser()`; Joomla's own login is refused by
the user plugin), and `ConfigboxApiTokenHelper::verify()` refuses every token bound to them. Removing a
member now moves their quotes and orders to the removing administrator (`author_party_id`, and
`customer_party_id` where it was the member - not a sales partner's documents) and records the maker in
the new `handed_over_from_party_id` / `handed_over_at`; their API tokens, OAuth refresh tokens and
codes are revoked, their personal system accesses ended, and the company's systems they owned get the
administrator as owner. The REST/webhook `member` shape gains `suspendedAt`, quotes and orders gain
`handedOverFromId` / `handedOverAt`. The Company tab's member form opens in a dialog
(`configbox/formmodal`); so do the partner's "Add a customer" / "Edit".

| Your code | What happens | Do |
|---|---|---|
| Expects a removed member to keep their quotes and orders (author / customer = the member) | they belong to the administrator now (also when staff remove them in the Employees list) | read `handed_over_from_party_id` for who made it |
| Deletes a buying company's only active administrator through `ConfigboxModelCompanyusers::delete()` | refused (validation) | make somebody else administrator first |
| Signs customers in its own way (`KenedoPlatform::login()` directly) | a suspended member gets in, but the next storefront request signs them out | go through `ConfigboxLoginHelper::attemptSignIn()` / `ConfigboxUserHelper::loginUser()`, or check `ConfigboxCommerce2Mandate::isSuspendedPlatformUser()` |
| Counts administrators of a company itself | a suspended administrator is not an active one | use the active count (`suspended_at IS NULL`) |
| Overrides `tab_company.php` or the partner's customers tab | Edit / Add no longer scroll to the form on the page; the links carry `data-form-modal` | keep the attribute and the form's id, or the links fall back to the page |
| Parses the member / quote / order shape strictly | new fields `suspendedAt`, `handedOverFromId`, `handedOverAt` | accept them |

## 2026-12-14 — A deal on every sales partner quote; partner prices applied together (3.8.250) 🟢

Additive - nothing existing changes shape, but code that compares quote payloads or lists exactly will see
the new parts. See [the deal pipeline](../technical/com_configbox_deal_pipeline.md).

| Your code | What happens | Do |
|---|---|---|
| Reads the REST quote (`GET /commerce/quotes/{id}`) or a quote webhook's `resource` | it carries `deal` (null for a quote no sales partner raised; left out for a buyer who is not that partner) | ignore it, or read it |
| Lists webhook events (`ConfigboxWebhookEvents::getKeys()`, the OpenAPI `webhooks`) | four more: `quote.deal_stage_changed`, `quote.deal_won`, `quote.deal_lost`, `quote.deal_updated` | subscribe if you want them |
| Accepts a partner's quote (`Commerce2QuoteService::accept()`, MCP `cbx_shop_accept_quote`, the page) | unchanged - and the deal becomes won (`quote.deal_won` fires after `order.created`) | nothing |
| Writes `deal_*` columns of `#__cbx_quote` directly (entity API `quote`, SQL) | allowed but bypasses the rules, timestamps and webhooks | use the REST action `deal` or `Commerce2DealService::update()` |
| Overrides `views/commerce2quote/tmpl/default.php` | the price form has Apply / Discard (no autosave on blur), the deal panel and the accept label `acceptLabel` are new | merge the template |
| Scripts that drove a partner price by leaving the field (blur) | nothing is saved | press Apply (`.button-commerce2-set-customer-prices`) or submit the form |
| Uses configbox_strings type 150 | it is the deal stage title now | move yours |

---

## 2026-12-13 — Quoted prices hold until expiry; partners floored at the list price; the partner's discount passed on (3.8.230) 🟡

A quote's `valid_until` is a day in the store's time zone. After it `Commerce2QuoteService::accept()`
refuses ("This quote expired on ... Copy it into a new quote") unless an acceptance from within the
validity waits for an approval, and `markExpiredQuotes()` gives such quotes the status `expired`. While the
buyer has the prices (`draft`, `sent`) `ConfigboxLinePrices::setStorePrices()` only lowers them (or raises
the discount). A sales partner's price may not be below the list price. The partner's customer copy carries
the store's discount to the partner. See [Quote validity](../technical/com_configbox_quote_validity.md).

| Your code | What happens | Do |
|---|---|---|
| Raises a line price or lowers `discount_pct` of a draft/sent quote through `setStorePrices()` / REST `line-prices` | refused (422) | price it while `requested`, or copy the quote into a new one |
| Accepts quotes past `valid_until` (an import, a script) | refused, the quote becomes `expired` | copy it (`copyToCart()`) and raise a new quote |
| Compares `valid_until` with a UTC date | off by a day near midnight for a store outside UTC | use `Commerce2QuoteService::storeToday()` / `hasExpired()` |
| Writes a partner price below the list price | `setCustomerPrices()` refuses it | `getCustomerPriceFloor()` names the minimum |
| Reads the partner's customer copy expecting no discount | it carries `discount` (the store's discount to the partner as the same share of the partner's prices), `discountByRate`, `discountPercent` | show the discount |

---

## 2026-12-13 — Quote line prices in layers; the quote discount applies (update 3.8.205) 🟡

Quote and order lines keep the **list price** (what the product calculated) beside the store's own
(**approver**) price and the **partner's** price, each with tax, gross, who and when; quotes and orders gain
`list_total_*`, `partner_total_tax/gross`, `cart_discount`, and orders `discount_pct`. `cbx_quote.discount_pct`
now **applies**: `total_discount` = the cart's discount + that share of the lines' net. Two settings decide who
may set prices (`quote_own_line_prices`; `partner_line_prices` on the store, customer groups and partner
companies). See [Quote line prices](../technical/com_configbox_quote_line_prices.md).

| Your code | What happens | Do |
|---|---|---|
| Reads `line_total_net` / `tax_amount` of a released line as the calculated price | they are what the store charges (approver price, else list) - as before | read `list_line_net` / `list_tax_amount` for the calculated price |
| Writes `price_override_net` directly | the approver columns and the tax row do not follow | call `ConfigboxLinePrices::setStorePrices()` |
| Writes `partner_unit_price_net` directly | the partner layer and the earnings do not follow; the partner setting is skipped | call `Commerce2CommissionService::setCustomerPrices()` |
| Sets `discount_pct` on a quote and expects nothing to change | the discount applies on the next change of prices (or at once through the model or the API) | remove it where it was only a note |
| Parses the REST quote / order shape strictly | new `lines[].prices`, `listTotal`, `partner.partnerTotalTax/Gross`, order `discountPercent`; buyers (customer and partner keys) no longer get `priceOverridden` / `overrideReason`; a partner's customer gets the partner's prices | accept the new fields; don't rely on the removed ones for buyers |
| Calls `Commerce2QuoteService::release()` with changed prices while the store setting is off | refused (422) | switch the setting on, or release at the calculated prices |

---

## 2026-12-13 — Customer group discounts are sizes: positive only, negatives converted (update 3.8.230) 🟡

`ConfigboxCustomerGroupHelper::getDiscount()` / `getDiscountRecurring()` used to ADD the entered
discount to the price, so a group set up as the form, the admin guide and the sample data show it
("Discount Percentage 10", "from 1,000: 5") gave no discount - its tier never won - and only a negative
entry discounted. Now a discount is a size: **10 means 10 % off**, the helper returns it as the
reduction callers add (`percentage` / `amount` <= 0). **Negative values are refused** by the customer
group form (`min` 0 on `discount_factor_N`, `discount_amount_N`, `discount_recurring_factor_N`,
`discount_recurring_amount_N`; percentages at most 100): "The value for ... cannot be negative."
**Update 3.8.230 converts** every negative value already stored to its absolute value (logged with a
count in the general log), so what customers pay does not change.

| Your code | What happens | Do |
|---|---|---|
| A group with a positive discount that was (unknowingly) without effect | it now discounts | check your customer groups' discount tiers |
| Relied on a positive value as a SURCHARGE | it is a discount now | a group surcharge is not supported; price it in the product or a calculation |
| Writes a negative discount into `#__configbox_groups` (SQL, an import) | the form refuses it on the next save; the value is still read as its size | write the size, 0 or more |
| Reads `discount_factor_N` / `discount_amount_N` from the group record yourself | positive since 3.8.230 | go through `getDiscount()` |

---

## 2026-12-13 — Documents name their currency by id; quote currency frozen; document discounts split by rate (update 3.8.195) 🟡

Quotes, orders and payments gain `currency_id` (FK, `ON DELETE RESTRICT`) and quotes and orders
`currency_rate`; companies, parties and shop accounts gain `preferred_currency_id`. Commerce 2 documents
are now made **in the customer's currency** (amounts = base x rate) instead of always the base currency,
and they carry the cart's customer-group discount (before, it was dropped) split over the tax rates. See
[Document currency](../technical/com_configbox_document_currency.md).

| Your code | What happens | Do |
|---|---|---|
| Reads `cbx_quote.total_*` / `cbx_order.total_*` assuming the base currency | they are in the document's currency | divide by `currency_rate` (`ConfigboxDocumentCurrency::toBase()`) |
| Reads `total_net` as the sum of the lines | it is after the document discount now | add `total_discount` back, or sum the lines |
| PATCHes a quote's or order's currency over REST | 422 unless the quote is a draft; a draft is recalculated | send `currencyId` (or `currency`) only on drafts |
| Parses the REST quote / order / company / party shape strictly | new fields `currencyId`, `currencyRate`, `discountByRate`, `preferredCurrencyId`, `preferredCurrency`; `/v1/my` gains `preferredCurrency` | accept the new fields |
| Deletes currencies | refused while documents use one | disable it instead |
| Inserts into `cbx_company` / `cbx_party` / `configbox_users` with `''` for unknown columns | `preferred_currency_id` is an int FK: `''` is refused | send NULL |

## 2026-12-13 — Payment secrets off the orders: connectors read the live method (update 3.8.200) 🟡

Classic orders no longer keep the credentials of the payment methods they were offered:
`#__cbcheckout_order_payment_methods.params` (and so `$orderRecord->payment->params`) holds the
method's settings **without its secrets** - stripped when an order is placed, and for older orders by
migration 3.8.200. Connectors get the secrets at payment time from the live, encrypted method through
`ConfigboxPaymentSecrets`. The payment options of the cart and checkout carry no secrets either. See
[Payment secrets](../technical/com_configbox_payment_secrets.md).

| Your code | What happens | Do |
|---|---|---|
| A connector shipped with CBX | rewired: `bridge.php` reads `$this->pspSettings`, the IPN class gets the live settings | nothing |
| Your own connector (`data/customization/psp_connectors/...`) without `<name>_get_secret_setting_keys()` | keeps working as before - nothing of it is stripped, its settings stay plain text | add the function listing its secret settings, then the next three rows apply |
| Your connector's `bridge.php` reads a secret from `$this->orderRecord->payment->params` | empty once the secret is declared | read `$this->pspSettings->get(...)` (frozen settings + live secrets) |
| Your connector's `settings.php` prints a secret into its input's `value` | the template sees a presence flag (`'1'`) instead of the value | `<?php echo ConfigboxPaymentSecrets::renderConnectorSecretInput($this, 'key');?>` |
| Your code reads a secret from `$orderRecord->payment->params` elsewhere (a capture task, a report) | empty | `ConfigboxPaymentSecrets::getSettingsForOrder($orderRecord)` or `ConfigboxPaymentSecrets::get($methodId, $key)` |
| Your IPN class logs `$this->settings` | it now holds the decrypted secrets | log `ConfigboxPaymentSecrets::redact($this->settings, 'name')`, or nothing |
| Your template reads `$paymentOption->params` / `->settings` of a checkout payment option | no secrets in them | nothing, unless you used a secret there - which you should not |

**Behaviour change for everybody:** an unpaid order whose payment method was deleted or moved to another
connector cannot be charged online any more (there is no credential for it); the dashboard's setup
checklist lists such orders. Rotating a PSP key on the method now takes effect on old orders' next
payment action too.

---

## 2026-12-13 — VAT by the EU rules: domestic customers with a VAT ID pay VAT (update 3.8.180) 🟡

For a store whose company country is in the EU, `ConfigboxUserHelper::isVatFree()` no longer exempts
every customer with a VAT ID in the "EU VAT area": **a customer in the store's own country pays VAT**,
VAT ID or not, and a VAT ID only exempts a delivery to another member state when its prefix is the
buyer's country (EL for Greece, XI for Northern Ireland). Deliveries outside the EU are VAT-free
exports whether there is a VAT ID or not. EU membership comes from a list of ISO codes in
`ConfigboxTaxTreatment`, not from the countries' **VAT free** / **In EU VAT Area** flags, which now
only drive stores outside the EU (unchanged for them). One helper decides for every channel:
`ConfigboxTaxTreatment` (`helpers/taxtreatment.php`); see
[Tax treatment](../technical/com_configbox_tax_treatment.md).

**Existing orders are unchanged.** A classic order now records its treatment
(`#__cbcheckout_order_records.tax_treatment`, set whenever its address is stored); orders placed
before 3.8.180 have none and keep the old rule. Commerce 2 quotes and orders record it in
`#__cbx_quote.tax_treatment` / `#__cbx_order.tax_treatment` and on each line (`tax_status`,
`taxability_reason`).

| Your code | What happens | Do |
|---|---|---|
| Relies on `isVatFree()` being true for a domestic customer with a VAT ID | it is false now - they pay VAT | nothing, unless you sell something the EU treats differently (services: see the technical note) |
| Calls `ConfigboxPrices::getTaxRateForPlace()` with a VAT ID | still works; the exemption is now `ConfigboxTaxTreatment::forPlace()` | nothing |
| Overrides the cart or record template's "No tax is charged ..." line | the core template prints the treatment's note instead (Article 138 / 146) | read `$this->cart->taxTreatment->note` / `$this->orderRecord->taxTreatment->note` |
| Sets the countries' **In EU VAT Area** flag to steer the exemption | ignored for an EU store | nothing - the ISO list decides |

---

## 2026-12-13 — Documents print their issue date; tax per rate carries its net amount 🟡

- **Issue date.** The quote, order and invoice PDFs and the legacy quotation label their date "Issue date"
  (`COMMERCE2_PDF_ISSUE_DATE`, replacing `Date` on the documents and `INVOICE_PDF_INVOICE_DATE` on the
  invoice) and print the stored issue time as a date: a Commerce quote its release time (was: when it was
  made, with the time of day), an order when it was placed. A template override of
  `commerce2quotepdf/tmpl/meta.php` or `quotation/tmpl/default.php` that copies the old row keeps the old
  label and date; call `$this->issuedAt()` / use `$this->issuedOn`. `ConfigboxModelInvoice::writeInvoice()`
  now requires the date.
- **`taxes` gains `taxable`.** `Commerce2QuoteService::getTaxesByRate()`, the projections' `totals.taxes`,
  MCP and REST `taxes` carry the net amount per rate next to `rate` and `amount` (additive).
- **`tax_breakdown` is a list per rate** `{jurisdiction, name, rate, taxable, amount}`, built from the lines
  by `Commerce2FreezeService::buildTaxBreakdown($docType, $docId, $jurisdiction)` (was: one aggregate entry,
  `buildTaxBreakdown($cart, $totalTax)`, protected). Code that read `tax_breakdown[0]['amount']` as the
  total reads `total_tax` instead.
- **Commerce PDF tax rows** come from `totals.taxes` (the frozen rate rows), no longer from the lines.

## 2026-12-13 — The invoice is a Commerce document; the old invoice view is gone (update 3.8.170) 🔴

The invoice of a classic-checkout order is now rendered by the Commerce document view
(`views/commerce2quotepdf`, template `invoice.php`) through one class, `ConfigboxInvoiceDocument`: the
same letterhead, address blocks, line table (configuration code and selections on each line) and totals
as the quote and the order confirmation, plus invoice date, delivery date, customer number, due date,
the net amount per tax rate and the note on a tax-exempt supply. The view `views/invoice`
(`ConfigboxViewInvoice`, `default.php`, `header_footer.php`) and `assets/css/pdf-invoice.css` are
removed. Stored invoices are not made again: invoices released before the update keep their old look.
File names (`<number>_<unique>.pdf`) and the download URL (`controller=invoice&order_id=…`,
`Invoice_<number>.pdf`) are unchanged. Details:
[PDF documents](../technical/com_configbox_pdf_documents.md#the-invoice).

| Your code | What happens | Do |
|---|---|---|
| A template override `invoice/default.php` or `invoice/header_footer.php` | no longer used - nothing renders the `invoice` view | move your changes to an override of `commerce2quotepdf/invoice.php` (and `header_footer.php`, which all Commerce documents share); the order record is `$this->orderRecord`, the invoice data `$this->invoice`, the lines `$this->quote['lines']` |
| CSS overriding `pdf-invoice.css`, or `custom.css` rules for `.view-invoice` | the file is gone; the invoice no longer links `custom.css` | put the rules into an override of `commerce2quotepdf/head.php` (shared by quote, order and invoice) or of `pdfdocument/styles.php` (every PDF) |
| Code calling `KenedoView::getView('ConfigboxViewInvoice')` | fatal: the class is gone | `ConfigboxInvoiceDocument::render($orderId, $number, $date)` (HTML and PDF) or `::getView()` |
| Code calling `ConfigboxModelInvoice::getParsedInvoiceTemplate()` or `changeInvoice()` | fatal: both are removed (neither had a caller; `changeInvoice()` updated no row) | none needed; upload a new invoice with `insertInvoice()` |
| A payment connector's `invoice.php` | still included on the invoice, after the payment note; `$this` is now `ConfigboxViewCommerce2Quotepdf` with the same `$this->orderRecord` | nothing, unless it reads other properties of the old view |
| A `commerce2quotepdf/lines.php` override | still used; its tax rows lack the net amount an invoice must state per rate | copy the core template's tax rows (`COMMERCE2_PDF_TAX_PLUS_ON` / `_INCL_ON`, `$taxRate['taxable']`) |

Migration 3.8.170 adds `invoice_payment_days` (Settings → Invoicing → Payment term in days, 0 = pay on
receipt) to the settings.

---
## 2026-12-13 — Secrets are write-only and some are stored encrypted (property type `secret`) 🔴

A new property type, [`secret`](../technical/property-types/secret.md), holds credentials. A stored
value is shown as "Stored - ends in ‧‧‧‧1234" with Replace, an empty submit keeps it, and it is never
in the page or the record API. The record API returned none of these fields before either, so API
clients are not affected. Code that reads the value **from the record** is:

| Your code | What happens | Do |
|---|---|---|
| reads `ai_api_key` from the settings record (`ConfigboxModelConfig::getRecord(1)`, the `#__configbox_config_ai` table) | gets `enc:v1:…` once the key has been saved again | `ConfigboxSecretStore::decrypt($value)` (passes plaintext through) |
| reads a webhook's `secret` or `headers` from `ConfigboxModelWebhooks::getRecord()` | the model no longer decrypts the secret, and the headers are now stored encrypted | `ConfigboxSecretStore::decrypt()` both |
| reads a Commerce 2 provider's `settings` JSON from `#__cbx_payment_provider` | its secret settings are `enc:v1:…` after the next save | `Commerce2ProviderSecrets::decryptAll($settings)` |
| a form template override that writes `data-record="<?php echo hsc(json_encode($this->record));?>"` | still works, but puts the stored secrets into the page | serialize `$this->getRecordForClient()` instead |

The webhook format field is named `payload_format` (it was never released as `format`: Joomla rewrites
a request's `format` on every admin form post).

## 2026-12-13 — One design for every PDF: A4, shared letterhead and blocks, new footer; configuration code on documents (update 3.8.70) 🟡

The customer, sales partner and details blocks of every PDF (legacy quotation, invoice, manufacturing
slip; Commerce 2 quote, partner copy, customer copy, order) share one look: grey blocks with a dark
left rule, one line height, tops aligned, the details block in a lighter grey. A person and their
company are printed once each (`ConfigboxCountryHelper::getAddressNameLines()`). Line items can carry
the product's configuration code (new setting **Settings → Materials lists → Print the configuration
code on quotes, orders and invoices**, off by default); legacy orders now freeze it in
`#__cbcheckout_order_positions.configuration_code`.

All store PDFs now share one view (`views/pdfdocument`: `styles`, `letterhead`), come out on **A4**
(they were US Letter - the paper option never reached dompdf) at **150 dpi**, and have a new footer
(rule, headed columns, DejaVu Sans, page number in it). Details:
[PDF documents](../technical/com_configbox_pdf_documents.md#one-set-the-shared-view-a4-150-dpi).

| Your code | What happens | Do |
|---|---|---|
| CSS in px for a PDF (a `custom.css`, a template override's inline styles) | px are smaller now (150 instead of 96 per inch) | write pt or mm (1px at 96 dpi = 0.75pt) |
| A `header_footer` override of `quotation`, `invoice` or `adminorderslip` | still used; it draws the former logo-and-rule letterhead on top of the new HTML one | pass `false` as the fourth argument of `drawStoreDecoration()`, as the core template does |
| A stylesheet that sets `html { margin: 0 }` for a PDF | the page margins are gone (dompdf puts the @page margin on `html`) | set `body`'s margin instead |
| Code calling `ConfigboxDomPdfHelper::getDomPdfObject()` and layouting in px | 150 dpi | pass `ConfigboxDomPdfHelper::DPI_LEGACY` |
| A template override of `quotation`, `invoice` or `adminorderslip` → `default.php` | still used, in the old layout; the new CSS no longer right-aligns its details column | compare with the core template (`party-block`, `data-block`, `block-label`) |
| CSS overriding `pdf-quotation.css` / `pdf-invoice.css` / `pdf-orderslip.css` | the wrapper height, bold keys and right alignment are gone; font is DejaVu Sans | check your override against the new rules |
| A template override of `commerce2quotepdf` → `default.php`, `partner.php`, `customer.php` or `order.php` | still used; it lacks the shared `meta` block | copy the core template's parties table |
| A template override of `record` or `position` | still used; it never prints the configuration code | copy the `configuration_code` lines from the core template |

Migration 3.8.70 adds `show_configuration_code` to the settings and `configuration_code` to the order
positions. Orders placed before it have no code.

---

## 2026-12-13 — Store logo and details on every mail and PDF; dompdf 3.1.6, no remote fetches 🟡

Every e-mail goes out as HTML in the store's frame (logo, store details) - the Commerce 2 mails were
plain text. Relative addresses in mails are made absolute attribute by attribute. The PDFs' header and
footer are drawn by one shared method, the Commerce 2 documents got the footer, dompdf is 3.1.6 and
fetches nothing over the network. Details: [E-mails](../technical/com_configbox_emails.md),
[PDF documents](../technical/com_configbox_pdf_documents.md).

| Your code | What happens | Do |
|---|---|---|
| A template override of `emailtemplate` → `default.php` | still used; it lacks the new layout and footer lines | compare with the core template, or drop the override |
| Code reading `ConfigboxCommerce2CustomerMail` / `PartnerMail` / `Mandate::$dispatched[...]['body']` | unchanged: the text as written; the sent HTML is the new `html` key | nothing |
| A PDF template showing a picture from another server by URL | not drawn (remote access is off) | put the file into the data or customization folder |
| A `header_footer` override of `quotation`, `invoice` or `adminorderslip` | still used as it is | nothing; to get the new footer, call `$this->pdfPage->drawStoreDecoration(…)` |
| Code requiring `external/dompdf-1.2.2/autoload.inc.php` | the folder is gone | use `ConfigboxDomPdfHelper::getDomPdfObject()` / `render()` |
| A template override of `commerce2quotepdf` → `lines.php` | still used; it prints one tax total without the rate | copy the core template's totals: `$this->taxRates`, `$this->b2b`, `$this->linePrices($line)` |
| A notification text with `{element_…}` followed by another placeholder on the same line | the snippet is filled in now (it was left as text) | nothing |

No migration.

---

## 2026-12-12 — Text answers are text everywhere; PDFs run no PHP (security) 🟡

A free-text answer (text box, text area, anything without answers) was printed as HTML in the cart,
the configurator's price overview, the order record of the admin, the mails and the quotation, slip
and invoice PDFs - and those PDFs were made by dompdf with PHP enabled, because their header and
footer were `<script type="text/php">` blocks. A guest typing such a block into a text box (or into
the comment of a quotation request) and asking for a quotation ran PHP on the server; with a
quotation notification set up (status 11 attaches the quotation PDF) nobody even had to download it.
Verified on the old build. Now every page, mail and PDF escapes the output value, dompdf runs neither
PHP nor JavaScript, scripts are stripped from PDF HTML, and local files are readable from the
component and data folders only. Details: [PDF documents](../technical/com_configbox_pdf_documents.md).

| Your code | What happens | Do |
|---|---|---|
| A custom question type whose `getOutputValue()` returns HTML on purpose | the markup shows as text in cart, overview, order, mails and PDFs | override `public static function outputIsHtml() { return true; }` - and escape the customer's part of the markup yourself |
| A template override of `quotation`, `invoice` or `adminorderslip` → `header_footer.php` (a `<script type="text/php">` block) | dompdf ignores it: the PDF has no header, footer or page numbers | port it to the new form: plain PHP drawing with `$this->pdfPage->canvas`, `->fontMetrics`, `->number`, `->count` (copy the core template) |
| A template override of `quotation`, `invoice` or `adminorderslip` → `default.php` | its `$this->renderView('header_footer')` now draws nothing (harmless) | remove the call |
| A template override of `position`, `cart` → `positions` or `blockpricing` that prints `output_value` / `outputValue` | safe: the views hand the value over escaped already | do not escape it a second time |
| A template override that prints `output_value` with `hsc()` already | double-escaped (`&amp;lt;`) | drop the `hsc()` |
| Code that makes PDFs with `ConfigboxDomPdfHelper::getDomPdfObject()` and `loadHtml()` | still works, without PHP in the HTML | use `ConfigboxDomPdfHelper::render($html, $decorationView)`, which strips scripts and draws the page decoration |
| JavaScript reading the configurator's `cbSelectionChange` `outputValue` | unchanged (plain text, as before); the price overview now inserts it as text | insert it with `.text()`, never `.html()` |
| A PDF template loading a stylesheet or image by local path outside the component and data folders | dompdf refuses to read it | move the file into the customization folder (or load it by URL) |
| A notification PDF attachment template (`notification_snippets/…pdf.php`) with a `<script type="text/php">` block (page numbers, footer) | the block is stripped: no page numbers, no footer | draw them in CSS, or make the PDF yourself with `ConfigboxDomPdfHelper::render()` and `addPageDecoration()` |
| An answer title with markup or an HTML entity (`&reg;`, `<sup>`) | the cart and the configurator's price overview now show it literally - as the order record and the PDFs already did | write the character itself (`®`) |
| A notification text whose placeholders (`{billing_first_name}`, `{comment}`, …) were meant to carry markup | the values go into the mail body escaped (they are what the customer typed); the subject is unchanged | nothing - put markup into the notification text, not into the data |

No migration; stored orders are unchanged and print escaped.

---

## 2026-12-12 — Back-office menu regrouped, Settings groups reordered, textareas full width 🟡

No migration; what moved is code.

| Your customization | What happens | Do |
|---|---|---|
| An `onConfigboxGetAdminMenu` observer writing into `$sections['shop']` or `['shopsetup']` | While Commerce is on, `shop` is absent; Orders, Customers and Notifications are in the new `legacycheckout` section, Customer Fields is in the Commerce group, Reviews in `shopsetup` | check `isset()` and look the item up where it is now ([the menu guide](../customization/com_configbox_admin_menu.md) §2) |
| An observer reading or placing items in `$sections['system']` next to `adminapitokens` / `adminwebhooks` | They moved into the Automation group (section `automation`, group `adminautomation`); `system` holds Settings and Help | insert into `$sections['automation']['items']['adminautomation']['children']` |
| An observer placing an item after `agentactivity` in `system` | Agent activity is a child of the AI Assistant group (section `assistant`), which is now always present | insert into `$sections['assistant']['items']['adminchatadvisor']['children']` |
| A `model_property_customization` for the settings model that places a field with `positionForm` relative to core numbers | Every settings position was renumbered when the groups were reordered | read the new numbers from `models/config.php` (its header lists the group order) |
| A property definition giving a `textarea` a `style` with `width` / `max-width` / `min-width` | The width is dropped: textareas always take the field's full width, like text inputs. Height and other styles stay | nothing, unless the narrow box was wanted - then style it in CSS |

Item ids did not change, so `unset()` of an id works once it is looked up in the right section.
WordPress and Magento render the same menu markup and need no change of their own.

---

## 2026-12-12 — Upload questions: the server path no longer goes out or comes in (security) 🟡

An upload question's stored record used to carry the absolute server `path` and the data-folder `url`,
every answer sent both (to guests too), and a record a client sent back was stored as given - so a
made-up `path` let a guest have a file elsewhere on the server copied into the public upload folder
(copy the cart line) or deleted (clear the upload), and a made-up `url` put markup into the cart,
order and quotation pages and PDFs. Now the server finds a file from its stored name only, inside the
upload folder. Details: [Upload questions](../technical/com_configbox_upload_questions.md).

| Your code | What happens | Do |
|---|---|---|
| A client (headless storefront, app, script) reading `path` or `url` from an upload question's `selection` in any runtime API answer, the configurator's `makeSelection` answer or an MCP tool result | both keys are gone; the record is `{name, file, size, type}` | show the file the customer uploaded from your own copy; for a stored line link to the store's cart or order page, which builds the download link itself |
| A client sending an upload record back without the file (re-saving a configuration) | still works when the record names a file stored for that question (`file`, or an old record's `path` ending in one); `size`, `type`, `path`, `url` are ignored and re-measured | nothing - or send only `{name, file}` |
| A client sending a record that names any other file | **422 `SELECTION_REJECTED`**; on write paths without validation (Magento re-edit, `testautomation`) the selection is dropped | upload the file |
| A customization reading `$record['path']` / `$record['url']` from a stored upload selection | new records have neither | `ConfigboxQuestionUpload::resolveStoredFile($record)` for the path, `::getFileUrl($record)` for the address |
| A customization reading an upload selection's `url` in a `postMakeSelection()` hook | still there in the hook; stripped after it | as above |
| A custom question type whose stored selection carries server-side detail | it went out as stored | override `getPublicSelection()` |
| Uploads with `.php`, `.phtml`, `.phar` and similar extensions allowed on a question | always refused now (they could run as programs in the served folder) | nothing |

Stored names of new uploads have a 32-character random part instead of a number up to 1000. No
migration: old records keep working as they are.

---

## 2026-12-12 — "Secure Checkout" and "Block Headings" are removed (3.8.49) 🟡

Two settings left the Settings screen together with what they stored.

| Your customization | What happens | Do |
|---|---|---|
| A template override of a storefront block (`blockcart`, `blockcurrencies`, `blocknavigation`, `blockpricing`, `blockvisualization`) that prints `$this->blockTitle` inside `if ($this->showBlockTitle)` | both view properties are gone; PHP 8 warns about an undefined property and the heading stays away | remove the heading from the override, or print a text of your own (`KText::_()`) |
| Code reading `CbSettings::getInstance()->get('blocktitle_cart')` (or `_currencies`, `_navigation`, `_pricing`, `_visualization`) | returns the fallback (`NULL` unless you pass one) | drop the read |
| Code passing `CbSettings::getInstance()->get('securecheckout')` as the third argument of `KLink::getRoute()` | the setting is gone, the read returns `NULL` - which is what the core passes now: links keep the scheme of the request | drop the argument |
| API clients writing `securecheckout` or `blocktitle_*` on the `settings` entity | the properties are gone from the schema | stop sending them |

Migration 3.8.49 drops the column `securecheckout` from `#__configbox_config` and deletes the block
heading texts (`#__configbox_strings`, types 70 to 74). Guarded, can run again.

The Settings screen is regrouped in the same update (Configurator, Quotes, Sales partners, Checkout,
Classic checkout, Invoicing, then the lists; "Countries" is "Geography"). Property names did not
change, so a `model_property_customization` for the settings model keeps working - but one that
places a field with `positionForm` relative to the old numbers lands somewhere else: every position
below 3000 was renumbered.

---

## 2026-12-12 — Commerce: payment methods, shipping and countries move into Settings; companies for existing customers (3.8.42–3.8.48) 🟡

Two things an integrator notices after this update: three back-office menu entries are gone, and
customers that name a company now have a **company record** that can decide their customer group.

**The menu.** **Payment Methods**, **Shipping** (Shippers, Shipping Zones, Shipping Methods) and
**Countries** (Countries, States, Counties, Cities) are no longer menu entries. They are lists in
folded groups of the **Settings** screen, and their entries open in a dialog. The `shopsetup` menu
section holds Store Information, Customer Fields and Notifications only. Where Commerce is switched
on, **Payments** sits in the **Commerce** group instead of the shop list; the group gains
**Companies** and the sales partner entries; **Customers & Contacts** is called **All customers**;
**Addresses** and **Party Relationships** are no longer in the menu (their screens still exist and
are reached from the records). **Payment providers** (`adminpaymentproviders`) is no longer in the
**Commerce** group either: it is a second list in the **Payment Methods** group of Settings, shown
while Commerce is switched on.

**Companies.** One table, `#__cbx_company`, holds every company the store deals with - sales
partners and companies that buy for themselves (`company_type`) - and `#__cbx_company_user` names
its people. Migration 3.8.46 gives every existing shop account that names a company in its billing
address such a record: the account's address becomes the company's address and its customer group
the company's group. Accounts join one company when they share a VAT number, or the same name
(legal form and punctuation aside) in the same country and postal code. Accounts without a company
name stay as they are. **Nothing changes for these customers at checkout** - the company starts with
the group the account already had.

| Your customization | What happens | Do |
|---|---|---|
| Docs, onboarding notes or links that say "open **Payment Methods** / **Shipping** / **Countries** in the menu" | the entries are gone | point to **Settings** and the group of that name. The controllers (`adminpaymentmethods`, `adminshippers`, `adminzones`, `adminshippingmethods`, `admincountries` …) still exist, so a direct link keeps working |
| An `onConfigboxGetAdminMenu` observer or menu template override that places items relative to `adminpaymentmethods`, `admincountries`, `adminshippers` … or expects `adminpayments` in `shop` | `insertItem()` finds no such item and appends at the end; with Commerce on, `adminpayments` is a child of the `commerce2` group | anchor on an item that exists (`adminshopdata`, `adminuserfields`, `adminnotifications`), and look for `adminpayments` in both places |
| Code that reads a customer's group straight from `#__configbox_users.group_id` | misses the company: for a signed-in account whose company is active and names a group, the **company's group** counts (`ConfigboxCommerce2Company::getCustomerGroupIdForPlatformUser()`, applied in `ConfigboxUserHelper::getUser()`) | read the group from `ConfigboxUserHelper::getUser()`, never from the column |
| Code or reports that change a customer's group on the account | has no effect while the account's company names a group | change the group on the company (**Commerce › Companies**), or clear it there |
| SQL or code against `#__cbx_sales_partner` / `#__cbx_sales_partner_employee` (installs that ran 3.8.42–3.8.45 before 3.8.46) | renamed to `#__cbx_company` / `#__cbx_company_user`; `sales_partner_id` on the people table is `company_id`. `sales_partner_id` on territories, product rates, quotes and orders keeps its name | use the new names; the API entity is `company` |
| SQL or code reading `contact_name` of a sales partner | split into a first and a last name by 3.8.44 and dropped | read `contact_first_name` and `contact_last_name` |

**The migrations**, one line each. All are guarded and can run again after a partial failure; the
sales partner and company parts do nothing on an install without the Commerce tables:

| Version | Does |
|---|---|
| 3.8.42 | Sales partners (`#__cbx_sales_partner`), quotes priced on request (`pricing_mode`, release columns), the buyer's reference and note on quotes and orders, and the idempotency ledger. |
| 3.8.43 | Company memberships with a role and order limits, an order limit on tokens and OAuth connections, machine clients, quotes that wait for an approval, the cost centre, configuration codes on quote and order lines, the product identifiers for purchasing systems (`gtin`, `mpn`, `brand`, `eclass_code`, `unspsc_code`, `order_unit`), the rate-limit table, and PunchOut accounts and sessions. |
| 3.8.44 | Regional sales managers (`#__cbx_regional_sales_manager`), sales partner territories (`#__cbx_sales_partner_territory`), the contact person's name split into first and last name. |
| 3.8.45 | The approval moves from the company to the person: `#__cbx_sales_partner_employee`, and the store's own `partner_code` for a company. Waiting or declined applications become account requests of their people. |
| 3.8.46 | One company table for sales partners and direct customers (the two renames above, `company_type`), a company record for companies that buy for themselves and for every shop account that names a company. |
| 3.8.47 | A company's place is chosen from the store's countries, states and counties (`country_id`, `state_id`, `county_id`); a company's own commission and overage share are switched on explicitly (`override_commission`, `override_overage`) - turned on where a company already had a percentage of its own, so nothing a company earns changes. |
| 3.8.48 | A product's commission and overage share per customer group (`#__cbx_product_group_rate`). A new level between a partner's own row for the product and the product's percentages; empty until somebody adds a row, so nothing a company earns changes. |

Details: `technical/com_configbox_api_tokens_and_scopes.md` (the entities `company`,
`regional-sales-manager`, `sales-partner-product`, `product-group-rate`, `sales-partner-territory`),
`technical/com_configbox_webhooks.md` (`partner.applied`, `partner.decided`),
`customization/com_configbox_admin_menu.md` (the menu's sections).

**Why:** payment methods, shipping and countries are set up once and rarely touched again, so they
do not earn a place in the daily menu. And what a store agrees with a business customer - its
prices first of all - belongs to the company, not to each of its people separately.

```
grep -rln "adminpaymentmethods\|admincountries\|adminshippers\|adminzones\|adminshippingmethods" data/customization/
grep -rn "group_id" data/customization/ | grep -i "configbox_users"
grep -rln "cbx_sales_partner\b\|cbx_sales_partner_employee\|contact_name" data/customization/
```

---

## 2026-12-11 — the back-office menu is data; add items with `onConfigboxGetAdminMenu` 🟡

The ConfigBox admin menu is no longer defined in the markup of `views/adminmainmenu/tmpl/default.php`.
Its items, their order and their gates (shop screens left out on Magento, the AI conversation journal
only for whom may read it, Commerce 2 only while it is switched on) now live in **one definition**,
`ConfigboxAdminMenuHelper` (`helpers/adminmenu.php`). The template is one consumer of it.
**`ConfigboxAdminMenuHelper::getMenuSections()`** gives any host the gated, translated and routed
menu, including the controller of each link.

The reason is the host's own menu. Joomla's admin sidebar now carries the ConfigBox menu (system
plugin, *ConfigBox menu in the admin sidebar*, on by default; it moves ConfigBox's rendered menu
there). WordPress's and Magento's menus are to follow, built from `getMenuSections()`, because a host
menu that registers its own entries cannot read a PHP template. An item that exists only in markup
will not reach them.

A site adds its own screens with a by-reference event instead:

```php
// data/customization/custom_observers/MyMenu.php - registered with a connector row
class ObserverMyMenu {
    function onConfigboxGetAdminMenu(&$sections) {
        ConfigboxAdminMenuHelper::insertItem($sections['shop']['items'], 'adminexports', array(
            'title'      => 'Exports',              // a KText key or plain text
            'controller' => 'adminexports',
        ), 'adminorders');                          // after Orders; omit to append
        unset($sections['shop']['items']['adminreviews']);
    }
}
```

The core sections are `catalog`, `shop`, `shopsetup`, `assistant`, `commerce2` and `system`; `shop`,
`shopsetup`, `assistant` and `commerce2` are absent wherever their gate is closed, so check before
writing into one. Write a section of your own (`$sections['mytools'] = array('items' => …)`) for a
group that has to be there regardless. An item needs a `title` and a `controller`, a `url` or
`children`.

| Your customization | What happens | Do |
|---|---|---|
| `templates/adminmainmenu/extra_menu_items.php` (the old way to add items) | still rendered at the end of ConfigBox's own menu, so on Joomla it still shows (in the column, or in the admin sidebar, which takes that menu over). It is logged as deprecated on every request that renders it. **Its items are missing from every menu built from the definition**: WordPress's and Magento's native menus once they take the ConfigBox menu, and anything else reading `getMenuSections()` | move the items to an `onConfigboxGetAdminMenu` observer and delete the file |
| A full override `templates/adminmainmenu/default.php` | still renders as ConfigBox's own menu; `$this->showEcommerceItems` and `$this->showCommerce2Items` are still set for it. Menus built from the definition ignore it, the same as above | port the differences to an observer and delete the override, or rebase it on `$this->menuSections` |
| CSS or JS that targets `.cb-menu-item.item-<name>` / `.cb-menu-list` | unchanged: the menu renders byte-identical markup (verified against the old template for the default, Commerce 2 and Magento item sets) | nothing |
| Nothing menu-related | unaffected | nothing |

**Why:** a menu item defined in markup reaches one host's menu at most. One definition keeps the
in-page column and every host's native menu showing the same items, gates and site additions.

```
ls data/customization/templates/adminmainmenu/
grep -rln "extra_menu_items\|adminmainmenu" data/customization/
```

---

## 2026-09-19 — a back-office controller declares itself; the generic record tasks are back office 🟡

`KenedoController` no longer decides "back office" by the controller's name alone, and the check now
runs in `execute()`, once, for every task — so a task that forgets
`$this->isAuthorized() or $this->abortUnauthorized();` is no longer reachable by anybody. Two
overridable methods carry it: **`requiresBackOfficeAccess($task)`** (is this task back office? — the
`admin*` name is only the default) and `isAuthorized($task)` (may this caller run it?, as before). The
task name reaching both is the method's **declared** spelling, so `in_array()` comparisons are safe.

| Your customization | What happens | Do |
|---|---|---|
| An `admin*` controller | unchanged — except that its tasks are now gated even where they forgot their own `isAuthorized()` line (several core ones had) | nothing |
| A **back-office** controller **not** named `admin*` (a tool page, an importer, a sync screen) | still open to anybody unless it declares itself — the gate cannot guess | override `requiresBackOfficeAccess()` to `return true` (or return true for the back-office tasks only) |
| A **storefront** controller with a table-backed model that never overrode `store`/`delete`/`getRecords`/… | those **inherited** tasks now need `core.manage`. They read and write *any* record of the model with no ownership check, so they were a way to read or edit that table anonymously | nothing, unless a storefront caller really used one — then write your own task, with an ownership check |
| A storefront controller with **its own** `store()`/`save()`/`delete()`/… | unaffected — writing your own takes the task over (as `user::store` and `commerce2addresses::save` do) | make sure yours checks ownership |
| An `isAuthorized($task)` override that compares `$task` | unaffected, and now reliably fed the declared task name | nothing |
| A task that must answer **without** a login on an `admin*` controller (a webhook, a cron trigger) | refused by the gate unless `isAuthorized()` lets it through | keep (or add) the `isAuthorized()` override that returns `true` for that task |

**Why:** the name rule left every controller under another name unauthenticated. The Commerce 2 mode
switch (`commerce2switch`) switched a site's checkout for an anonymous caller, and its record screens
(`parties`, `partyrelationships`, `addresses`, `quotes`, `salesorders`) listed, stored and deleted
parties, addresses, quotes and orders for one; the generic record tasks did the same for any
storefront controller that had a model. Detail: `technical/com_configbox_kenedo_controller.md` §7.

```
grep -rnE "class .*Controller.* extends KenedoController" data/customization/controllers/ | grep -v "/admin"
```

---

## 2026-09-18 — field report from a large migration: breaks this log never recorded, and three places it was wrong 🔴

A heavily customized site (about 150 controllers, 120 models and 250 views in `data/customization/`)
was taken from core 3.5.0 to 3.8.37 in one pass. Nothing below is a new core change — every item is
an **earlier** change that was either never logged or logged as safer than it is. The underlying
changes keep their own dates; entries written today are marked *documented retroactively*.

**Corrections to what this guide said** (fixed in place today):

| The guide said | The code says | Fixed in |
|---|---|---|
| Rename `model_property_customization/adminelements.php` → `adminquestions.php`, the option files → `adminanswers.php` | The loader's own base is the model class name after `ConfigboxModel`: **`questions.php` / `answers.php`**. `adminquestions` / `adminanswers` are neither that nor a declared alias, so a file of that name is **never loaded** | [CHEATSHEET](CHEATSHEET.md) §10, [model-property-customizations.md](model-property-customizations.md), deep dive §3.4 |
| "The `admin` prefix is gone from model class names 🟢 … customization code runs unchanged" | True for `getModel('ConfigboxModelAdmin<core model>')` only. Four things break, three of them silently — see the amended entry [below](#2026-07-27--the-admin-prefix-is-gone-from-model-class-names-) | that entry, CHEATSHEET §0 #7–#10, §15 |
| Copy bucket `$copyIds['adminelements']` → `$copyIds['adminquestions']` | The bucket is keyed by model name — `questions` / `answers`; the `admin` spelling is written too, for old readers. Use `KenedoModel::getCopiedId()`, which also leaves references **outside** the copy alone instead of nulling them | CHEATSHEET §11, deep dive §3.9 |
| `com_configbox_admin_ui_migration.md`: "the wrapper `id` is still `property-name-<name>`" | No field or field-group wrapper carries an `id` (entry 2026-08-17). `#property-name-<group>_start { display:none }` rules stopped matching and hidden groups reappeared | that document |

**Breaks that had no entry** — each now has one at its own date, or a row where a reader meets it:

| Break | Changed | Kind | Where |
|---|---|---|---|
| product listing → product list: tables, columns, models, views, URL parameter, template directories, language keys | 2026-07-11, update `3.5.1` | 🟡 URLs aliased · 🔴 everything else | entry [2026-07-11](#2026-07-11--product-listing--product-list-update-351--documented-retroactively-2026-09-18) |
| base controller tasks answer with HTTP status + envelope; the admin list/form task **events** are gone | 2026-07-25 | 🔴 | entry [2026-07-25](#2026-07-25--base-controller-tasks-answer-with-status-codes-the-admin-task-events-are-gone--documented-retroactively-2026-09-18) |
| `getRecord()` / `getRecords()` are not memoized | 2026-07-26 | 🟡 performance | [controllers-models-and-properties.md](controllers-models-and-properties.md) §3 |
| a property type without a template **throws** (was: empty body) — also hits subclasses of stock types | 2026-07-26 | 🔴 | [model-property-customizations.md](model-property-customizations.md) §4b |
| strict `sql_mode` on the CBX connection; `utf8mb4` connection charset a day later | 2026-07-27 / 28 | 🔴 run-time only | entry [2026-07-27](#2026-07-27--the-cbx-database-connection-runs-in-strict-sql-mode--documented-retroactively-2026-09-18) |
| records carry real `int` / `float` values | 2026-07-27 | 🔴 for strict comparisons | controllers-models-and-properties.md §3 |
| `delete()` ignores what `canDelete()` **returns** | 2026-07-27 | 🔴 silent | [exceptions-and-validation.md](exceptions-and-validation.md) §1 |
| the error bag is a fatal inside **producers** (`validateData()`, `canDelete()`, importers), which the `=== false` sweep never finds | 2026-07-27 | 🔴 | exceptions-and-validation.md §1 |
| a CLI process passes the admin gate | 2026-07-31 | 🟢 (know it) | controllers-models-and-properties.md §1 |
| update `3.5.3` lets strings of long-deleted options shadow the right answer titles | update `3.5.3` | 🔴 **data, unrecoverable after the run** | [pre-upgrade-checklist.md](pre-upgrade-checklist.md) §3 |
| update `3.6.5` freezes on a foreign key **held by** a stock column a site retyped | update `3.6.5` | 🔴 freezes all updates | pre-upgrade-checklist.md §2 |
| update `3.8.18` adds a persistent pseudo-customer row | 2026-08-25 | 🟡 | CHEATSHEET §2, customer block |
| SQL views / triggers / routines and **SQL stored as data** follow no rename | — | 🔴 | pre-upgrade-checklist.md §5–§6 |

**Why a checklist of its own.** `ConfigboxUpdateHelper::applyUpdates()` runs every core script, then
every customization script. Anything a core script trips over therefore cannot be fixed by the release
that carries the new core — it has to ship, and run, on the **old** core first. Two of the items above
are of that kind, and one of them destroys data if skipped. That is
**[pre-upgrade-checklist.md](pre-upgrade-checklist.md)**.

**Data half:** the pre-upgrade script (orphaned option strings, outbound keys) and a post-upgrade
script (key restoration, view rebuild, stored SQL) — skeletons in the checklist.

**Playbooks:** [pre-upgrade-checklist.md](pre-upgrade-checklist.md) ·
[controllers-models-and-properties.md](controllers-models-and-properties.md).

## 2026-09-07 — scroll offsets measure ALL pinned chrome, not the header 🟡

`configurator.getStickyHeaderHeight()` is now **`configurator.getTopObstructionHeight()`**, and it
answers a different question: not "how tall is the header" but "how much of the viewport's top is
covered". Two changes behind the rename, both of which move the number your scrolls land on:

- **Pinned bars STACK, and all of them count.** A covered band is grown downwards through the
  fixed/sticky bars (walked top-first): a bar joins the band when it starts inside what is covered
  so far, and extends it to its own bottom. A store pinning a 60px header with a 300px floating
  product visualization under it used to measure **60**; it now measures **360**. `position: sticky`
  counts only while pinned at the very top — further down it travels with the content, and absorbing
  it would swallow the page. The band is capped at 60% of the viewport height.
- **`window.stickyHeaderHeight` is a FLOOR, not the answer.** It used to short-circuit the function
  and be returned verbatim. A template declares the static header it knows about at page load; the
  block that actually covers the question often appears only on scroll. The measurement now starts
  from the declared value and may exceed it.

New alongside it: **`getBottomObstructionHeight()`** (the pinned totals/next bar — content under it
is not visible either) and **`getPinnedBars()`** (the raw bars, if you need your own arithmetic).

| Your customization | What happens | Do |
|---|---|---|
| Calls `configurator.getStickyHeaderHeight()` | **keeps working** — kept as a deprecated alias delegating to `getTopObstructionHeight()`, so you get the better measurement without editing anything. The alias is silent (no console warning: it is called during scrolling) | rename at leisure |
| Declares `window.stickyHeaderHeight` and expects that exact value back | gets a number **≥** what it declared, whenever the page pins anything below the header | nothing, if the declaration was meant as "clear my header" — that still holds. If it was a deliberate *cap*, it no longer is; there is no cap knob |
| A custom **page flow** (accordion, wizard, tabs) that scrolls the step it reveals | works, but probably carries the same two defects the shipped flow did — see below | apply both edits |
| Reads `configurator.getPinnedBars()`-shaped data of its own | unaffected — new API, nothing removed | nothing |

**The two defects a copied scroll almost certainly has.** The shipped accordion flow
(`customization/assets/javascript/accordionflow.js` in cbx-joomla) had both, and any flow that
copied the core's scroll convention has them too:

1. Its correction pass called `scrollTo({behavior: 'auto'})`, meaning to jump. **`'auto'` follows CSS
   `scroll-behavior`**, which templates set to `smooth` — so the correction animated from wherever
   the first scroll had reached, and could be overtaken by the next re-render. Use **`'instant'`**.
2. Its "already fully visible, leave it alone" test compared `rect.bottom <= window.innerHeight`, so
   a step sitting behind the pinned totals bar counted as visible and the correction never fired.
   Compare against `window.innerHeight - configurator.getBottomObstructionHeight()`.

**Kind:** 🟢 for the rename (aliased) · 🟡 for page flows and anything that copied the scroll code —
those are manual edits, and nothing warns you.

```
grep -rnE "getStickyHeaderHeight|stickyHeaderHeight|scrollTo\(|behavior: *['\"]auto['\"]|innerHeight" data/customization/assets/javascript/
```

> **EFKA specifically:** `accordionflow.js` is mounted as
> `Rovexo_ConfigboxCustomizations/view/base/web/javascript/accordionflow.js`. cbx-joomla's copy has
> been updated (new names + both fixes above); the Magento copy has **not** — it keeps working on the
> alias, but still corrects with `'auto'` and still ignores the bottom bar. Port the two edits.

**Data half:** none — this is frontend JS only, no schema and no stored value changes.

**Playbook:** [custom page flows: the reveal contract](../customization/com_configbox_question_types_and_ai.md),
and [the chat advisor's scroll](../technical/com_configbox_chat_advisor.md) for the full rules.

## 2026-09-07 — the question type is fixed once a question is saved 🟡

`question_type` was an ordinary dropdown: a saved radio-buttons question could be turned into a text
box, a calendar or a slider. Its answers, its rules and formulas (which read fields the old type
declared), its type-specific settings and every stored selection then referred to a kind of value the
question no longer produces — a rule that never holds, a formula on its fallback, a cart line the type
cannot render. The type is now decided at the **first save**. Afterwards the model accepts only a
change to a type the stored type's class lists as compatible — `ConfigboxQuestion::getCompatibleTypes()`,
a static method per type class: the four answer-taking types among each other (`radiobuttons`,
`dropdown`, `images`, `checkbox` — the selection stays an answer id), the three text types among each
other (`textbox`, `textarea`, `choices`); every other stock type is fixed. The check is
`KenedoPropertyQuestiontype::check()` on the model, so the form, the entity API, the MCP tools and the
product transfer are refused alike, with an issue on `question_type`
(`QUESTION_TYPE_CHANGE_REFUSED` / `QUESTION_TYPE_CHANGE_REFUSED_COMPATIBLE`). The form shows only the
compatible types on a saved question, and the type as plain text when there are none.

| Your customization | What happens | Do |
|---|---|---|
| A custom question type (`ConfigboxQuestion<Type>`) | fixed once saved — the base class declares no compatible types | declare `public static function getCompatibleTypes()` returning the type names it may become, if any. Two types are compatible when a stored selection means the same thing to both |
| A `model_property_customization/questions.php` that redefines `question_type` with `'type' => 'dropdown'` | the lock is gone — the property is an ordinary dropdown again | keep `'type' => 'questiontype'` (the property type that carries the lock) and change only the keys you need |
| An importer, fixture or script that creates a question and sets its type in a second write | the second write is refused unless the two types are compatible | set the type in the create; to change the kind of a question, create a new one |
| Product transfer packages | unaffected — an import creates questions, it does not retype existing ones | nothing |

**Kind:** 🟡 manual for custom types (declare what they may become) and for writers that retype after
the fact · 🟢 everything else.

```
grep -rnE "question_type" data/customization/model_property_customization/ data/customization/classes/ data/customization/system_overrides/
```

**Data half:** none — existing questions keep their type, nothing is rewritten.

**Playbook:** [custom question types](../customization/com_configbox_custom_question_types.md), §2.9 "Two more things a type may declare" (`getCompatibleTypes()`).

## 2026-09-07 — question conditions compare by field kind: an unanswered number is no longer 0 🟡

The question condition (`ConfigboxConditionQuestionProperty`) compared everything the way the old
`ElementAttribute` did — `version_compare(floatval($is), floatval($should))`, with an unanswered
question reading as `0`. It now asks the field's kind (`ConfigboxQuestionField::matches()`):

| | Before | Now |
|---|---|---|
| Unanswered question, ordering operator (`<`, `<=`, `>`, `>=`) | compared as `0` — "Width < 5" held while Width was still empty | **false** — nothing there is nothing to order |
| Unanswered question, `==` / `!=` a value | compared as `0` | `==` false, `!=` true |
| Empty condition value | compared as `0` | means **"not answered"**: `==` holds while unanswered, `!=` while answered, orderings never |
| Numbers | `version_compare` — `2.10 > 2.5` | numerically — `2.5 > 2.10`, with a relative tolerance so `0.1 + 0.2 == 0.3` |
| Dates (a calendar question's `selected`) | as version strings | by calendar day |
| Choices (an answer id, a slot name) and texts | as version strings | as strings, `==` / `!=` only; an ordering stored by an older editor falls back to numbers |

The first row is the one that changes outcomes on an existing catalogue: a rule that showed or hid
something on "a number question **below** a threshold" used to hold before the customer typed
anything. Find such rules with the audit below and decide per rule whether "not answered" should
count — if it should, add the question's **"not answered"** chip with OR in the editor (it stores an
empty value, which is exactly that case).

| Your customization | What happens | Do |
|---|---|---|
| Stored rules with an ordering on a number or date field that relied on unanswered = 0 | no longer hold while the question is unanswered | audit (below); add the "not answered" chip where the old behaviour was wanted |
| A custom question type's `getFieldValue()` that returns `0` or `''` for "nothing there" | `0` compares as a number, `''` as unanswered | return **`null`** for nothing there — a quantity of zero and no quantity are different things to a rule |
| A custom condition class with a comparison of its own | untouched — the change is inside the question condition | nothing; if you copied `version_compare` from `ElementAttribute`, consider `ConfigboxQuestionField::compare()` |

**Kind:** 🟡 a behaviour change on stored data; no code breaks.

```sql
-- the rules with an ordering operator, to read through once (the same for #__configbox_answers)
SELECT id, rules FROM #__configbox_questions WHERE rules LIKE '%"operator":"<%' OR rules LIKE '%"operator":">%';
```

**Data half:** nothing rewritten.

**Playbook:** [the rule engine](../technical/com_configbox_rule_engine.md) §4.3 and the kinds table in
[custom question types](../customization/com_configbox_custom_question_types.md), §2.6 "Rules and formulas — the type declares its fields".

## 2026-09-07 — the Joomla installer removes files this version no longer ships 🟡

A Joomla package install copies the new files and deletes nothing, so an upgrade left every file of the
old version in place that the new one did not overwrite. ConfigBox discovers some of its parts by
scanning directories — rule condition types, calc term types, payment providers — and on a 3.4.4 site
upgraded to 3.8.28 the retired `ConfigboxConditionElementAttribute.php` was still in place: the rule
editor listed it as an extra "Answers to questions" category with the old question picker under it.
**`helpers/retired_files.txt`** names every retired file and directory (one path per line, relative to
`components/com_configbox`, a trailing slash for a directory); the installer script removes them after
the copy, best effort and logged, and `tools/make-package.sh` refuses to build a package that still
ships one of them.

| Your customization | What happens | Do |
|---|---|---|
| Lives in `data/customization/` | untouched — the list names paths under `components/com_configbox` only | nothing |
| Patched a **core** file that is on the list (an `admin`-prefixed model, `helpers/calculation.php`, a retired view) | the file is deleted at the next upgrade | move the change into the customization layer — `system_overrides`, `model_property_customization`, templates |
| `require`s a listed file (`classes/datahelpers/ConfigboxListingData.php`, `external/geoip2-2.13.0/`, `assets/kenedo/external/jquery-3.6.1/`) | fatal after the upgrade | drop the include and use the current equivalent next to it |
| Deploys by unpacking the zip over the tree instead of installing the package | nothing is removed | delete the listed paths yourself — the list is the contract |

**Kind:** 🟡 manual only for code that reaches into a retired core file.

```
grep -rnE "geoip2-2\.13|ConfigboxListingData|helpers/(calculation|rules|configurator|addon|shapediver)\.php|models/admin[a-z]+\.php|jquery-3\.(4|6)\.1|tinymce-5\.7\.1" data/customization/
```

**Data half:** none.

**Playbook:** [the Joomla platform guide](../platform/joomla/com_configbox_joomla_platform_guide.md) §3, the
install contract.

## 2026-09-07 — configurator page template overrides: `$this->pricingView` is back, `missingPageSelections` is a list 🟢

A client template for `views/configuratorpage/` (in `data/customization/templates/configuratorpage/`)
that renders the pricing block a second time — a running total next to the full overview, say — used
`$this->pricingView` on 3.4.x. The property had gone missing along the way, and such a template died
with "Call to a member function on null" after the upgrade. It is a public property again: the
`ConfigboxViewBlockpricing` instance that rendered `$this->selectionsHtml`, so
`$this->pricingView->getViewOutput('<layout>')` renders it once more with another layout.
`$this->missingPageSelections` is a plain list (`array_values`) of the page's missing required
selections, so `count()`, `foreach` and `json_encode` behave as on a list.

**Kind:** 🟢 restored; nothing to change unless you worked around the missing property.

## 2026-09-06 — what a rule or formula can read off a question is declared by the question type; per-type condition and term classes are superseded 🟡

A condition about a question — its answer, its entry, its price, a member of a composite selection such
as the width of a dimensions question — used to need a condition class per question type when the stock
question condition could not express it, a term class for the formula side, and an editor sub-view for
each. The question type now declares its fields once — `getRuleFields()`, `getCalcFields()` and
`getFieldValue($key, $selection, $answerId, $selections)` on `ConfigboxQuestion<Type>` — and the one
generic question condition (`ConfigboxConditionQuestionProperty`) and term
(`ConfigboxCalcTermQuestionProperty`) render, validate, evaluate, copy, transfer and describe them. The
editors are question-first: the chips sit under the question, grouped by the field's `group`; condition
classes are listed under **"Other conditions"**, term classes under their own headings.

Nothing stops working — this entry is here because the class you may have written is now the long way
round, and because the AI authoring tools describe fields, not classes.

| Your customization | What happens | Do |
|---|---|---|
| A condition or term class of your own **about a question** (`CustomConditionWidthOf…`, `CustomCalcTermAreaOf…`) | still discovered by the directory scan, still evaluates the rules and formulas stored with its type, listed under "Other conditions" | declare the same thing as fields on the type, rewrite the stored items of your type into question items, delete the class — the recipe is in the playbooks' §0 |
| A condition or term class that is **not** about a question (weekday, customer group, stock level) | unchanged | nothing |
| Editor sub-views of your own, `views/adminruleeditor_<type>/` and `views/admincalcformula_<type>/` | still rendered for your own type; the core QuestionProperty ones are gone | remove together with the class |
| `cbx_describe_rules` / `cbx_describe_calculations` for an assistant | the question's fields are described from the declaration; a custom class's own keys are not described at all | declare fields to be described |

**Kind:** 🟡 superseded, not broken.

```
grep -rnE "^class Custom(Condition|CalcTerm)" data/customization/rule_condition_types/ data/customization/calc_term_types/
```

**Data half:** the rules and formulas stored with your type are yours to rewrite — with
`ConfigboxRulesJsonHelper::walk()` from a customization update script (playbook §0).

**Playbook:** [custom question types](../customization/com_configbox_custom_question_types.md), §2.6 "Rules and formulas — the type declares its fields" · [custom rule conditions](../customization/com_configbox_custom_rule_conditions.md) §0 ·
[custom calc term types](../customization/com_configbox_custom_calc_term_types.md) §0.

## 2026-09-06 — one stored vocabulary for question conditions and terms: `selected`, `field`, flat 🟢

Rule conditions and formula terms about a question named the selection three ways
(`selectedAnswer.id`, `selection`, `selected`), the field two ways (`field` in a rule, `fieldPath` in a
term) and, in data written before 3.6, nested the fields under a `data` wrapper. One vocabulary now:

```json
{"type":"QuestionProperty","questionId":42,"field":"selected","operator":"==","value":"57"}
```

`answerId` sits next to `field` for a field declared per answer; a term carries `fallbackValue` instead
of `operator`/`value`; `questionId` is an int, except a term's `"regarding"` marker.

| Old | New |
|---|---|
| `"field":"selectedAnswer.id"`, `"field":"selection"` | `"field":"selected"` |
| `"fieldPath":"…"` (terms) | `"field":"…"` |
| `{"type":"QuestionProperty","data":{…}}` | the keys at the top level |
| `"questionId":"42"` | `"questionId":42` |

| Your customization | What happens | Do |
|---|---|---|
| Rules in `#__configbox_questions.rules` and `#__configbox_answers.rules`, formulas in `#__configbox_calculation_formulas.calc` | rewritten by migration **3.8.26** | nothing |
| A `rule`-typed property of your own — on a model of your own, or added to a core model through `model_property_customization` | rewritten by migration **3.8.29**, which walks the models the way 3.5.2 did | nothing — the migration log has a `3.8.29: rewrote N of M …` line per column |
| Rule JSON in a table of your own that no model declares | **not** rewritten — but the question condition and term now normalize every item on read, so it evaluates correctly anyway | rewrite it once from a customization update script: `ConfigboxRulesJsonHelper::normalizeColumn('#__my_table', 'rules', 'my rule', '1.2.0');` |
| Code that **writes** conditions or terms — importers, fixtures, the `data-*` attributes of a custom chip | the old names are read correctly, but the editors, the API, the transfer and the AI tools expect the new ones, and a re-save through the rule editor stores what the chip says | emit `selected` and `field`; a chip: `data-field="selected"` |
| Code that **reads** a stored item and switches on the field (`case 'selectedAnswer.id':`) | sees `selected` after the migration | read `selected`, or run the item through `ConfigboxRulesJsonHelper::normalizeItem()` first |

**Kind:** 🟢 auto-converted — migrations 3.8.26 and 3.8.29, and normalization on read in the two
question type classes · 🟡 for writers.

```
grep -rnE "selectedAnswer\.id|['\"]selection['\"]|fieldPath" data/customization/
```

**Data half:** 3.8.26 (core columns), 3.8.29 (every `rule` column a model declares),
`ConfigboxRulesJsonHelper::normalizeColumn()` for a table of your own. Every rewrite is counted in
`logs/configbox/configbox_upgrade_errors.log`; a value that does not decode as JSON is left as it is and
named there.

**Playbook:** [the cheat sheet](CHEATSHEET.md) §7.

## 2026-09-06 — `ConfigboxPrices::getQuestionPrice()` and the other question and answer price helpers take the selection set 🔴

`getQuestionPrice($questionId, $getNet, $inBaseCurrency)` priced the **live** configuration — the
session's selections — whoever called it. A rule evaluated on a preview, a formula term, a read for
another cart position all priced the wrong set, and the mistake was invisible on a dev site where the
live set is the one being looked at. The helpers now take the selections as a required argument:

| Before | Now |
|---|---|
| `getQuestionPrice($qId, $getNet, $inBase)` | `getQuestionPrice($qId, array $selections, $getNet, $inBase)` |
| `getQuestionPriceRecurring($qId, $getNet, $inBase)` | `getQuestionPriceRecurring($qId, array $selections, $getNet, $inBase)` |
| `getQuestionWeight($qId)` | `getQuestionWeight($qId, array $selections)` |
| `getAnswerPrice($aId, $qId, $getNet, $inBase)` | `getAnswerPrice($aId, $qId, array $selections, $getNet, $inBase)` |
| `getAnswerPriceRecurring($aId, $qId, $getNet, $inBase)` | `getAnswerPriceRecurring($aId, $qId, array $selections, $getNet, $inBase)` |
| `getAnswerWeight($aId)` | `getAnswerWeight($aId, array $selections)` |
| `getElementPrice()`, `getElementPriceRecurring()`, `getElementWeight()` (deprecated aliases) | unchanged — default to the live set |

| Your customization | What happens | Do |
|---|---|---|
| Calls `ConfigboxPrices::getQuestionPrice($id, true)` or any of the six above with the old arity | a `TypeError` / `ArgumentCountError` at call time (PHP 8 does not coerce a bool into an array) | pass the set — `ConfigboxConfiguration::getInstance()->getSelections()` for the live one — or call `ConfigboxQuestion::getQuestion($id)->getPrice()` (and `->answers[$answerId]->getPrice()` for an answer), which default to the live set |
| Calls the deprecated `getElement*()` aliases | keep working with the live default | migrate when convenient |
| A custom condition or term class that prices a question while evaluating | received `$selections` all along — pass **that** set, never the live one | use the `$selections` argument of `getEvaluationResult()` / `getTermResult()` |

**Kind:** 🔴 manual — a fatal at call time, so it is found on the first request that reaches it.

```
grep -rnE "ConfigboxPrices::get(Question|Answer)(Price|PriceRecurring|Weight)\(" data/customization/
```

**Data half:** none.

**Playbook:** [the cheat sheet](CHEATSHEET.md) §4.

## 2026-09-06 — an answer says whether its price is static or calculated: `price_calculated`, `price_recurring_calculated` 🟢

The answer form showed the static prices and the price calculations side by side, and the engine ran
the calculation whenever one was set. Two columns make the choice explicit — migrations 3.8.27 and
3.8.28: `price_calculated` 0 prices the answer with `price` and its group overrides, 1 with `calcmodel`
and its calculation overrides; `price_recurring_calculated` does the same for the recurring price. The
backfill marked an answer with a calculation set as calculated, once, together with adding the column.

| Your customization | What happens | Do |
|---|---|---|
| Writes an answer's `calcmodel` through the model, the entity API or a transfer package without the switch | `ConfigboxModelAnswers::store()` infers the switch from `calcmodel` / `calcmodel_recurring` when it is not sent (or sent at its default on an insert) | nothing; send the switch explicitly to store a calculation without using it |
| Sends the switch on an update | the admin's word — a calculation that is set does not flip it back | nothing |
| Raw SQL inserts into `#__configbox_answers` with a `calcmodel` | the switch stays 0 and the static price applies | set `price_calculated = 1` (`price_recurring_calculated` for the recurring one) |
| Reads the pricing cache expecting a set `calcmodel` to always apply | a calculated price applies only while its switch is 1 | read the switch |
| A `model_property_customization/answers.php` that hides the price groups with `appliesWhen` | the core price fields carry `appliesWhen` on the switch now | keep yours — both apply |

**Kind:** 🟢 auto (backfill and `store()` inference) · 🟡 raw SQL writers.

**Data half:** 3.8.27 and 3.8.28, each only together with adding its column.

## 2026-08-19 — a customization's own child records now travel in transfer packages, and land 🟡

A `childentries` you hang off a product has always been *collected* by a transfer export — the
export walks the record graph, so your records went into the package. They could not come out
again: the importer compared against a fixed six-model const, so a site with such a relation
produced packages that **could not be imported anywhere, including back into itself**. Four things
refused them (the const, a fixed parent-key list, the file property's write, and pass-two's column
update); all four are fixed, and the round trip works.

**What changes for you.** Records that previously never arrived now do.

| | Before | Now |
|---|---|---|
| Your childentries records in a package | collected, then refused at import | created on the target |
| Which models an import may create | literal const, six core models | derived from the graph: reachable from Products through childentries that pass the export's own gates |
| Parent key of your child records | `NULL` → "Column 'x' cannot be null" | taken from the owning property's `foreignKeyField` |

**🟡 The one thing to check.** `exportWithParent` defaults to **true**, so a childentries whose
records are *local to this site* — a log, a usage history, an audit trail — will now be written
into the target install. It was already leaving your site inside the package; the difference is
that it now lands. Set `'exportWithParent' => false` on that property (the same setting the copy
and delete walks read as `copyWithParent` / `deleteWithParent`).

A relation is only walked at all if it **names a parent relation** — `viewFilters`,
`foreignKeyField` and `viewClass` all present. One that does not is skipped, as it always was:
without a filter, "the children of this record" is every record of the child model.

**Safety is unchanged.** An import still cannot create a tax class, a customer group or a
salutation: those are *references*, not childentries of a product, so they are resolved by name
and never conjured. That property was what the const protected, and the derived set preserves it.

---

## 2026-08-19 — a side-table value column must be NULLABLE, or saves of that model fail 🔴

Not a new rule, but the first time it is written down where a porter will look: it decides whether
your customization's own columns work at all, and it fails in a way that names the wrong culprit.

`KenedoProperty::store()` writes **every declared column of a side table on every save** — a radio
question's save still writes the `cards` and `dimensions` columns, because `appliesWhen` governs
the admin form, not the write. A value that is absent or empty is written as `NULL`. So:

```sql
ADD `dim_cut_warning_enabled` VARCHAR(1) NOT NULL DEFAULT '1'   -- WRONG, and not obviously so
ADD `dim_cut_warning_enabled` VARCHAR(1) NULL DEFAULT '1'       -- what to write
```

**The `DEFAULT` does not save you.** A default applies when the column is *omitted* from the
statement, and `store()` never omits it — it names the column and passes `NULL`. The save is
refused outright with **"Column 'dim_cut_warning_enabled' cannot be null"**, and the record that
fails is usually one your property does not even apply to.

Where it bites hardest: importing a transfer package built on a site whose customization layer
does **not** declare the field. The package carries no value, the importer stores `NULL`, and the
whole product rolls back on the first question.

The matching rule for the *record* tables of a customization's own models is the opposite and
still holds: their own columns (`published`, `ordering`, a filename) are legitimately `NOT NULL`.
This is about **value columns of property side tables** only.

> Two related fixes landed the same day, so a partial record no longer fails on a technicality:
> `store()` treats a property that is **not set at all** the same as one set to `''` (it used to
> raise "Undefined property", which on Magento is a fatal, not a notice — see the CHEATSHEET's
> warnings-as-exceptions note), and a non-external `file` property now UPDATEs its column instead
> of `INSERT … ON DUPLICATE KEY UPDATE`, whose INSERT half MySQL validates even when the duplicate
> is certain, so a NOT NULL parent key with no default refused the write.

---

## 2026-08-17 — admin markup drops its generated ids: view wrappers, property wrappers, list rows, filter controls 🔴

The Kenedo admin markup carried generated `id` attributes that were never safe to duplicate —
and the moment a form holds two embedded lists of the same child model (the custom-question-type
answers-list pattern), duplicate they did. All four families are gone; **the classes, which were
always there alongside, are the selector surface now**:

- **`id="view-<viewname>"`** on view wrappers — gone everywhere (the kenedo default form, every
  hand-rolled admin template, the invoice/quotation/orderslip PDFs, PSP result pages). Select
  with the class `view-<viewname>` (on the `getViewAttributes()` wrapper it always sat next to);
  scripts that need the view NAME read `data-view-id`, which the hand-rolled templates now emit
  like the generic wrapper always has.
- **`id="property-name-<prop>"`** on property and group wrappers — gone. The identical CLASS
  `property-name-<prop>` has always been on the same element. URL fragments of the form
  `#property-name-<prop>` (the AI settings deep links, bookmarks) keep scrolling: kenedo.js now
  honours that hash against the class.
- **`id="item-id-<recordId>"`** on list rows — gone without replacement. `data-item-id` on the
  same `<tr>` is the machine-readable handle and always was.
- **`id="<table>_<column>"`** on list filter inputs/selects (search boxes, dropdown filters,
  translatable search, join filters) — gone without replacement. Submission runs on the `name`;
  the handlers are class-delegated.

`KenedoProperty::getCssId()` still exists and still answers `property-name-<prop>` (customization
code may call it), but nothing in core writes it into markup any more.

Two mechanisms follow from the same cleanup:

**Every listing has a state instance key.** The remembered list state (user filters, pagination,
sorting) is stored under `KenedoView::getListInstanceKey()` — default: the lowercased view name,
so standalone list pages keep the exact state slots they always had. Embedded lists override it:
childentries sets `<childview>-<propertyName>`, so two intra-lists of the same child model on one
form no longer share sort/page/filter state. The key travels with list refreshes as the
`list_instance_key` request parameter (part of `listingData`). A view embedding a listing by hand
sets `$view->listInstanceKey` before `prepareTemplateVars()`.

**The subview-ready registry is gone; views announce themselves with an event.** On every
processing pass (initial page load and every XHR injection), each view wrapper dispatches the
bubbling native event **`cbx:view-ready`** with `detail: {view, wrapper}` — `detail.wrapper` is
the instance, so listeners work even with the same view twice on a page. The convention for
future lifecycle events: `cbx:<subject>-<state>`, native CustomEvent, bubbling, facts in
`detail`. (Native deliberately: jQuery-triggered events are invisible to `addEventListener`.)

| Your customization | What happens | Do |
|---|---|---|
| CSS/JS selecting `#view-<name>`, `#property-name-<prop>`, `#item-id-<n>` or a filter id | Selector matches nothing — styles vanish, scripts no-op silently | Switch to the class (`.view-<name>`, `.property-name-<prop>`, `.cb-list-row[data-item-id="<n>"]`); filter controls: select by `name` or `.cb-list-filter` 🔴 |
| Templates echoing `getCssId()` into an `id=` attribute | Still renders, but reintroduces the duplicate-id hazard | Drop the id, keep `renderCssClasses()` 🔴 |
| Links to `…#property-name-<prop>` | Keep working (kenedo.js scrolls to the class) | Nothing 🟢 |
| `kenedo.registerSubviewReadyFunction(...)` | Keeps working through a deprecation shim (translated into a `cbx:view-ready` listener; logged to the console) | Move to `document.addEventListener('cbx:view-ready', …)` at leisure 🟢 |
| `kenedo.runSubviewReadyFunctions(...)` / reading `kenedo.subviewReadyFunctions` | Gone — TypeError | Dispatch or listen for `cbx:view-ready` instead 🔴 |
| Hand-built list refresh URLs | Still work, but write state under the view-name key | Include the list's `list_instance_key` parameter (it is in `.cb-list-data`) 🟡 |

## 2026-08-13 — two breaks a real CB3 port surfaced, written down: slimmed rule-helper rows, enforced JS handler set 🔴

Porting the Beta Calco (CB3) custom question types to CBX 4 hit two breaks that had never made
this log — both are core changes from earlier CB4 work, recorded now with their fixes so the next
port does not rediscover them the hard way.

**`ConfigboxRulesHelper::getQuestions()` rows no longer carry the question type.** The rows are
slimmed to `id, title, product_id, page_id, answer_count`. Every CB3-era rule-condition or
calc-term panel filters questions by type by reading it off the row
(`$question->question_type == 'lof'` — verified in a real CB3 customization); in CBX 4 that raises
an undefined-property warning which the admin error handler promotes to an exception, so the
**whole rule editor answers 500**, not just your tab. Resolve the type through the factory instead:
`ConfigboxQuestion::getQuestion((int)$row->id)->question_type`, in a try/catch for rows deleted
mid-edit.

**`configurator.registerQuestionType()` enforces the full nine-handler set.** The CB3-era
`configurator.registerQuestion()` name still works (deprecated alias), but registration now throws
— listing the missing methods — unless the object carries all nine handlers, and the throw
surfaces inside `initQuestions()`'s page walk: one incomplete module takes the **entire
configurator page** down (it never reaches `questions-init-done`). Port with
`configurator.defineQuestionType(type, methods)`, which fills the handlers you don't need with
no-ops and gives you standard validation-message handling.

| Your customization | What happens | Do |
|---|---|---|
| Rule condition / calc term panel reading `->question_type` (or `->element_type`) off `getQuestions()` rows | Rule editor 500s the moment your tab renders | Resolve via `ConfigboxQuestion::getQuestion()` (try/catch) 🔴 |
| JS type module registering fewer than nine handlers | The whole configurator page dies in `initQuestions()` | Register through `defineQuestionType()` 🔴 |
| `configurator.registerQuestion()` by name | Works (deprecated alias) | Rename to `registerQuestionType()` at leisure 🟢 |

Both failure modes are **loud in the browser but silent in the code**: nothing greps as obviously
wrong, the code was correct CB3. Find the hits with the CHEATSHEET's *question-type
customizations* grep (its Grep pack), which also flags the third porting trap in this family —
`getPrice()`/`getWeight()` overrides on type classes, which are **not consulted** (price through a
`calcmodel` formula instead; see CHEATSHEET §4 and
`customization/com_configbox_custom_question_types.md` §3).

**No data half.** Code-only; nothing to migrate.

**Key reference:** CHEATSHEET §4 (methods callouts) and §5 (slimmed rows) — both added with this
entry.

## 2026-08-11 — `getSku()` is now a `ConfigboxQuestion` method, and the order record calls it 🟡

The order record used to read the SKU it freezes onto a line straight off the answer
(`$answer->sku`). It now asks the question — `ConfigboxModelOrderRecord::createOrderRecord()` does
`$configuration->option_sku = (string) $question->getSku($selection->selection);` — so a custom
question type can put a SKU on an order line for a selection that is a typed value rather than an
answer id. The base implementation returns the picked answer's `sku`, so **for every stock question
type the frozen value is byte-identical to before**, including the `''` a non-answer selection wrote.

Three ways a customization can be affected — the first two are about the **name** being taken, the
third about an override that now misses a hook:

| Your customization | What happens | Do |
|---|---|---|
| A question sub-class that already declares `getSku()` with an **incompatible signature** (no parameter, extra required parameters) | **Fatal on load** — PHP rejects the incompatible override | Change it to `getSku($selection)`, or rename yours |
| A question sub-class that already declares `getSku($selection)` (or `getSku($x)`) as *its own* helper | No error — but core now **calls** it at checkout, so whatever it returns starts landing in `option_sku` | Check what it returns for a stored selection. If it was never meant for order lines, rename it |
| A `system_overrides/` copy of `ConfigboxModelOrderRecord` | Keeps the old `$answer->sku` read, so question sub-classes are ignored — silently | Port the one line, or drop the override (§ "Check for a purpose-built hook first" in `customization/com_configbox_overriding_controllers_and_models.md` §4) |

**Kind:** needs a manual edit in the first two cases, and there is no shim — the name is either
compatible or it is not. Case 1 **fatals** on load (`Declaration of X::getSku() must be compatible
with ConfigboxQuestion::getSku($selection)`), which is loud. Cases 2 and 3 are **silent**: no error,
just a SKU that appears (or fails to appear) on order lines. Find both in one command:

```bash
grep -rn "function getSku" data/customization/
grep -rln "ConfigboxModelOrderRecord\|createOrderRecord" data/customization/system_overrides/
```

**No data half.** This is a code change only: `ConfigboxAnswer::$sku` is unchanged, the
`#__cbcheckout_order_configurations.option_sku` column is unchanged, the API's answer projection
(`ConfigboxConfiguratorApiHelper::projectAnswer()`) still emits the answer's own `sku`, and no order
rows are rewritten — the SKU is frozen at checkout, so existing orders keep what they were placed
with.

**Playbook:** `customization/com_configbox_custom_question_types.md` §3 — "Giving the order line a
SKU", with a worked override and the four rules the caller relies on.

## 2026-08-11 — `platforms` hides a property instead of removing it 🟡

**Every property now exists on every platform.** `KenedoModel::getProperties()` no longer filters on
the `platforms` key — there is one shape on Joomla, WordPress, Magento 2 and standalone, stored,
readable and writable everywhere, because there is one schema and one set of migrations.

`platforms` still says where a property *applies*, but it now governs **presentation only**:
`KenedoProperty::isVisible()` is false where it does not apply (the field gets the same
`invisible-field` class an `'invisible'` definition produces) and `isRequired()` is false with it —
that second half is load-bearing, or a hidden field could refuse a save nobody can satisfy.

Why: while the runtime shape differed per host, three surfaces disagreed about which fields exist —
the entity API's writable set (filtered), the generated schemas (the union) and
`cbx_describe_entity` (the union). On Magento, describe advertised `baseprice` and the create then
refused it.

| Area | Old | New | Status |
|---|---|---|---|
| `getProperties()` on a host the property excludes | property **absent** | property present, hidden, never required | 🔴 code using absence as a platform test — `isset($props['baseprice'])`, `array_key_exists(...)` — is now always true. Test the platform with `KenedoPlatform::getName()`, or ask `$property->appliesToThisPlatform()` |
| A **custom** definition declaring `'platforms'` | dropped the property on other hosts | hides it there | 🟡 the intent (not in the form, never required) still holds; the property is inert rather than gone |
| Reading/writing such a field off-platform | not possible — no property | accepted, stored, round-trips, nothing reads it | 🟢 |
| `getPropertiesForAllPlatforms()` | the unfiltered union, different from `getProperties()` | same set as `getProperties()` | 🟢 kept because it says what the caller means |
| `$property->isRequired()` | the declaration | the declaration **for the running platform** | 🟡 code generating docs or schemas from it now varies per host — read `$definition['required']` for the declaration |
| Generated schemas | no platform information | `x-configbox-platforms` on read AND write, plus a sentence of prose | 🟢 additive |

### New: `platformDefaults`, when a host needs a different starting value

The per-platform if-blocks these declarations replaced did two things — `['invisible'] = true` **and**
`['default'] = 0` — and `platforms` expresses only the first. The companion key carries the second:

```php
'platforms'        => array('joomla', 'wordpress', 'standalone'),
'platformDefaults' => array('magento2' => 0),
```

It changes the value a **new record is born with** on that host and nothing else — the column, its
DB-level default and every existing row are identical everywhere. Resolved inside
`KenedoProperty::getPropertyDefinition('default')`, so every caller that builds a blank record picks
it up: **a customization reading that accessor gets a platform-specific answer now.** Code that wants
the platform-neutral declaration reads `$definition['default']` from the array, which is what type
generation does. Reported as `x-configbox-platform-defaults`.

Playbook: [`model-property-customizations.md` §4.6](model-property-customizations.md) — the fix for
the absence test, with the two replacements. Key reference:
`../technical/com_configbox_property_definition_settings.md` §11–12.

## 2026-08-11 — deleting a record removes its files at the outermost commit 🟡

Deletion grew a cascade (`ConfigboxProductDeleteHelper`, and the `cbx_delete_product_deep` tool)
that walks a product's graph deepest-first inside one transaction. Two pieces of it reach
customization code.

**A property that owns files should say so.** `KenedoProperty::getDeletionFilePaths($id)` is new;
the base returns `array()`, and the file/image properties return the paths the record owns.
`KenedoModel::getDeletionFilePaths($ids)` collects them, and `KenedoDatabase::deferUntilCommit()`
runs the removal **after the outermost commit** — so a rollback anywhere in the cascade leaves every
file where it was, which is the one thing a rollback cannot undo by itself.

| Area | Old | New | Status |
|---|---|---|---|
| `KenedoProperty::delete()` signature | `($id, $data)` | **unchanged** | 🟢 deliberately: a third `$dryRun` parameter would have made every existing 2-parameter override an incompatible signature, a fatal on PHP 8 |
| A custom property type that owns files and unlinks them **inside** `delete()` | ran immediately | still runs immediately | 🟡 works, but a rolled-back delete has already destroyed the file. Move the paths into `getDeletionFilePaths()` and let core defer them |
| Custom code inside a delete needing to know what else is going | no way to ask | `KenedoModel::isBeingDeleted($modelName, $id)` — true for anything in the current cascade, registered under both the current and the legacy `admin`-prefixed model name | 🟢 additive |
| Deleting a product that has pages | refused | **still refused** — the cascade is a separate, explicitly confirmed operation | 🟢 |

`beginDeletionScope()` / `endDeletionScope()` bracket the walk; `isBeingDeleted()` is what a
shared-record guard should consult, so a record another product still uses is never taken along.

Reference: `helpers/productdelete.php`, and `tests/check-after-commit-queue.php` in the Joomla site
repo for the nesting behaviour.

## 2026-08-07 — the configurator stopped decorating questions and answers 🔴

`ConfigboxViewQuestion` used to write everything it computed for rendering onto the
`ConfigboxQuestion` and `ConfigboxAnswer` objects themselves — the css classes, the `applies` flag,
the resolved image URLs — and, worse, **straight over record columns**: `price` stopped being the
answer's price column and became the customer's current price, `description` became content-modified
HTML, `minval`/`maxval` became the *calculated* bounds rather than the static ones, and
`availibility_date` — a DATE column — came to hold the sentence "Available on 3 March 2026".

That state now lives on the **view** (`ConfigboxViewQuestion`) for the question, and on one
**`ConfigboxAnswerPresentation`** per answer — `$this->answers`, keyed by answer id, each holding a
reference to the answer it describes. The records are never written to. Two things follow:

1. A question or answer read *after* a render now holds its own columns. Code that relied on
   `$answer->price` being the live price after the view ran gets the raw column instead.
2. **Template overrides for question views must be updated.** Record reads are unchanged
   (`$answer->title`, `$answer->id`, `$question->question_type`, …) — only the view-computed values
   moved.

### Fixing a question-view template override

The loop changes, with the record aliased back so every record read in the body stays as it was:

```php
// before
<?php foreach ($this->question->answers as $answer) { ?>

// after
<?php foreach ($this->answers as $answerPresentation) {
    $answer = $answerPresentation->answer; ?>
```

Then move the view-computed reads across. `$this->question->X` → `$this->Y` — they are now
properties of the view itself, alongside `$this->selection`, `$this->price` and `$this->outputValue`:

| Old | New |
|---|---|
| `$this->question->applies()` | `$this->applies` |
| `$this->question->disableControl` | `$this->disableControl` |
| `$this->question->description` | `$this->description` (content-modified) |
| `$this->question->minval` / `maxval` | `$this->minValue` / `$this->maxValue` |
| `$this->question->elementImageSrc` | `$this->imageSrc` |
| `$this->question->elementImageCssClasses` | `$this->imageCssClasses` |
| `$this->question->elementImagePreloadAttributes` | `$this->imagePreloadAttributes` |
| `$this->question->getCssClasses()` | `$this->getCssClasses()` (or `$this->questionCssClasses`, unchanged) |

`$answer->X` → `$answerPresentation->Y`:

| Old | New |
|---|---|
| `$answer->cssId` | `$answerPresentation->cssId` |
| `$answer->cssClasses` | `$answerPresentation->getCssClasses()` |
| `$answer->applies` | `$answerPresentation->applies` |
| `$answer->disableControl` | `$answerPresentation->disableControl` |
| `$answer->isSelected` | `$answerPresentation->isSelected` |
| `$answer->description` | `$answerPresentation->description` (content-modified) |
| `$answer->price` / `price_recurring` | `$answerPresentation->price` / `priceRecurring` |
| `$answer->was_price` / `was_price_recurring` | `$answerPresentation->wasPrice` / `wasPriceRecurring` |
| `$answer->showAvailibilityInfo` | `$answerPresentation->showAvailabilityInfo` (typo fixed) |
| `$answer->availibility_date` (the sentence) | `$answerPresentation->availabilityText` |
| `$answer->pickerImageSrc`, `pickerPreload*`, `optionImage*` | same names on `$answerPresentation` |

`addCssClass()` / `removeCssClass()` / `getCssClasses()` are **gone from `ConfigboxQuestion` and
`ConfigboxAnswer`**. The question's live on the view (`$this->addCssClass(...)`), the answer's on its
`ConfigboxAnswerPresentation`. Custom question-type *views* that called `$question->addCssClass(...)`
in `prepareTemplateVars()` call `$this->addCssClass(...)`.

### What did NOT change

**`#configurator-data` is byte-compatible.** `ConfigboxViewQuestion::getConfiguratorData()` and
`ConfigboxAnswerPresentation::jsonSerialize()` emit the record's keys with the computed values over
the top — under the historical names,
typos included (`showAvailibilityInfo`, `availibility_date`, `elementImageSrc`). Storefront and
customization **JavaScript needs no changes**. Three deliberate exceptions, all additive or fixes:

- `elementImageSrc` now carries the image URL instead of always being `null` — see the fix below.
- `elementImageCssClasses` / `elementImagePreloadAttributes` are now always present (`''` when the
  question has no image) instead of appearing only for questions that have one.
- A question's `cssClasses` map no longer contains an empty-string key when the question has no
  custom classes, and the rendered `class` attribute loses the double space that produced.

### Two fixes that ride along

- **Question illustrations were rendering with an empty `src`.**
  `views/question/tmpl/question_decoration.php` reads `elementImageSrc`, which was declared and read
  but assigned by nothing, anywhere. `$this->imageSrc` now carries `el_image_href`. If
  a site relied on question images being invisible, they will now appear.
- **Cross-render leakage.** `ConfigboxQuestion::getQuestion()` returns a `clone`, and a clone is
  shallow — every clone shared one set of `ConfigboxAnswer` objects. A second render in the same
  process therefore saw the first render's decoration: content modifiers applied twice, and a
  `selected` class left on an answer that had since been deselected. With nothing decorating the
  records, this cannot happen.

## 2026-07-31 — frontend endpoints answer the envelope: login/logout, customer-form save, cart links 🟡

The response-contract migration reached the storefront's remaining `{success: …}` endpoints. The
outcome now travels in the **HTTP status**; a 2xx body is `{data, meta}`, a 4xx/5xx body is RFC 9457
problem details (`{code, detail, errors[], validationIssues[]}`). There is **no `success` key** on
any of these anymore — customization JS that reads `response.success` sees `undefined`, which is
falsy, so an unconverted success handler runs its FAILURE branch.

| Endpoint | Old answer | New answer |
|---|---|---|
| `user::loginUser` | `{success, errorMessage}`, or a redirect for form posts | `200` + `data:{loggedIn, userId}` / `401` problem `LOGIN_FAILED`. Never redirects — the client navigates (the form's `return_success`/`return_failure` inputs are read by `user.js`) |
| `user::logoutUser` | `{success: true}` | `200` + `data:{loggedOut}` |
| `user::store` (customer form) | `{success, errors[], validationIssues[]}` with `fieldName` keys | `200` + `data:{id}` + `meta.feedback` / `422` problem whose `validationIssues` use **`field`** (not `fieldName`) / `500 STORE_FAILED` |
| `cart::addProductToCart` | `303` redirect to the cart or configurator page | `201` + `data:{cartPositionId, complete, redirectUrl, cart?\|missingSelections?}`. The client navigates to `data.redirectUrl` |
| `cart::removeCartPosition` / `editCartPosition` / `copyCartPosition` | redirect flow | **unchanged but deprecated** (logged as a legacy call). Stock links keep working: `configbox/cart::initLinkTasks` intercepts any `<a>` whose href names one of these tasks — customization template overrides included — and calls the envelope twins `removePosition`/`editPosition`/`copyPosition`, navigating on the response |
| `testautomation::*` (E2E only) | `{success, error}` | envelope / problem+json. Only the Playwright suite consumes this |

**What you need to do in customization JS** (the mechanical rewrite, one call site at a time):

1. Replace `server.makeRequest('user', 'store', data).done(function(response) { if (response.success === false) … })`
   with the choke point:
   ```js
   const response = await server.request('user', 'store', data);
   if (!response.ok) {
       // response.errors: display-ready strings; response.validationIssues: [{field, code, message}]
       return;
   }
   // response.data holds the payload, response.meta.feedback the success sentence
   ```
   `server.request()` resolves a normalised `CbResponse` for BOTH shapes (it still understands
   legacy endpoints), so converting a caller is safe even before every endpoint migrated. Full
   field table and worked examples: `docs/technical/com_configbox_frontend_requests.md`.
2. Field-level display: issues from these endpoints carry `field`; the model's own arrays carry
   `fieldName`. `customerform.js`'s `displayValidationIssues()` accepts both — code copying its old
   loop must read `issues[i].field || issues[i].fieldName`.
3. Login/logout callers: branch on `response.ok` (the status), never on a `success` key or an
   `errorMessage` string. A failed login is a **401**, not a 200-with-flag.
4. Templates: keep the stock link markup (or any markup whose href names the task) and the
   interception drives it — nothing to change. Only code that **scripts** `addProductToCart` over
   HTTP must read the `201` envelope and follow `data.redirectUrl` itself.
5. Anything still calling the deprecated redirect tasks directly shows up in the CBX log as
   a legacy call with the exact replacement named.

## 2026-07-27 — the CBX database connection runs in strict SQL mode 🔴 (documented retroactively 2026-09-18)

`KenedoDatabase::createDatabaseLink()` used to open every connection with `sql_mode = ''` — lax mode,
whatever the server's default. It now sets the MySQL 8.0 defaults explicitly:
`ONLY_FULL_GROUP_BY, STRICT_TRANS_TABLES, NO_ZERO_IN_DATE, NO_ZERO_DATE, ERROR_FOR_DIVISION_BY_ZERO,
NO_ENGINE_SUBSTITUTION` (Magento 2: the same, in `KenedoDatabaseMagento2`). Since 2026-07-28 the
connection charset is `utf8mb4` instead of `utf8`.

**Why.** Lax mode turned real write errors into silent implicit defaults — an INSERT that omitted a
NOT NULL column stored `''` with a warning nobody read.

Custom raw SQL written under lax mode breaks **at run time only**, statement by statement:

| Your SQL | Now |
|---|---|
| `SELECT a, b … GROUP BY a` with `b` neither aggregated nor functionally dependent | error 1055 |
| `''` written to an INT / DECIMAL / DATE column | error 1366 / 1292 (was: `0` / zero date) |
| INSERT that omits a NOT NULL column without a default (`insertObject()` with a partial object) | error 1364 |
| a string longer than its column | error 1406 (was: truncated) |
| `'0000-00-00'` dates | refused |
| division by zero in SQL | error instead of NULL |

```
grep -rnE "GROUP BY|insertObject\(|INSERT +(IGNORE +)?INTO|REPLACE +INTO|0000-00-00" data/customization/
```

There is no mechanical fix — read each hit. `GROUP BY` statements are the ones to run once by hand.

**Escape hatch, and what it costs.** A `getPostDbConnectQueries()` function in
`data/customization/system_overrides/getInitQueries.php` returns statements the connection runs
*after* core has set the mode, so `SET SESSION sql_mode = ''` there restores the old behaviour for the
whole site (Joomla and WordPress; the Magento 2 connection class does not read the hook). It is a way
to go live on schedule, not a place to stay: core's own write paths are written for strict mode, core
update scripts assume it (3.6.5 cleans values *because* an ALTER would otherwise fail), and every
silent truncation it re-enables is one you will not hear about. Prefer fixing the statements; if you
must use it, narrow it (`REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY,', '')`) and remove it again.

**Kind:** 🔴 manual, found only by exercising each statement. **Data half:** none from core; rows
holding `''` in numeric columns of **your** tables will refuse their next strict UPDATE — clean them in
a customization update script.

**Playbook:** [pre-upgrade-checklist.md](pre-upgrade-checklist.md) §7.

## 2026-07-27 — customer fields renamed: billing_*/shipping_* snake_case, gender columns dropped 🔴

The customer record (`#__configbox_users`) and the frozen order snapshot (`#__cbcheckout_order_users`)
carried three naming families: glued `billing*` columns, UN-prefixed columns that actually meant the
shipping address, and oddballs (`vatin`, `samedelivery`, id-references without `_id`). All renamed to
one convention — `billing_first_name`, `shipping_country_id`, `billing_postal_code`,
`shipping_address_line_1`, `vat_number`, `shipping_same_as_billing` — aligned with the commerce2
vocabulary. The dead `gender`/`billinggender` columns are dropped (the values become augment-time
derivations from the salutation). The rename reaches the Customer Fields configuration rows
(`user_field_definitions.field_name`), the customerform's input names and CSS-class/DOM contracts, the
validation-issue `fieldName` values, and the **operator-authored template placeholders** —
`helpers/updates/3.7.0.php` renames the columns, rewrites the field-definition rows and converts stored
notification texts ({billingfirstname} → {billing_first_name}, {country} → {shipping_country_name}, …) 🟠.
No shims: customization code referencing old names needs manual edits.

Playbook: [customer-field-rename.md](customer-field-rename.md).

## 2026-07-27 — file/image properties persist the filename by default; four option tags removed 🟢

Uploading a file and recording where it went were separate decisions. `image` and `file` only wrote
the uploaded name to their column behind a `SAVE_FILENAME` option tag; a definition that omitted it
uploaded the file to the data folder, left the column untouched, and reported nothing — the form came
back empty and the record pointed at the old file or at nothing. All ten shipped definitions carried
the tag, which is the clearest evidence it was never a real choice.

Persisting is now the default, with `NO_SAVE_FILENAME` to opt out.

Separately, three option tags were carried by 32 shipped definitions while being read by nothing — in
the framework, the views, the controllers or the encoded engine (checked against the plaintext
sources, since the bundles are opaque to grep).

| Tag | Old | New | Status |
|---|---|---|---|
| `SAVE_FILENAME` | persisted the filename | now the default; tag removed from definitions | 🟢 |
| `NO_SAVE_FILENAME` | — | opts out of persisting | new |
| `PRESERVE_EXT` | inert | removed | 🟢 |
| `NOFILTERSAPPLY` | inert | removed | 🟢 |
| `SKIPDEFAULTFIELD` | inert | removed | 🟢 |

**What you need to do:** nothing, in almost every case. An unknown option tag is ignored, so a
customization still listing any of these keeps working — `SAVE_FILENAME` is simply redundant now, and
the other three always were. Delete them when you next touch the definition.

**The one case that changes behaviour:** a custom `image`/`file` definition that *deliberately*
omitted `SAVE_FILENAME` will now start writing the filename to its column. If your customization
manages that column itself, add `NO_SAVE_FILENAME`. Nothing in stock did this.

Detail: `docs/technical/property-types/image.md`, `docs/technical/property-types/file.md`.

---

## 2026-07-27 — translation keys use underscores: `title_en_GB`, not `title-en-GB` 🔴

A translatable property named its per-language keys `<field>-<languageTag>`. A hyphen is not a legal
identifier character in most languages a client is written in, so `record.title-en-GB` reads as a
subtraction and every consumer had to use bracket access or rename the key on its way out. The
separator **and** the tag are now underscored at the point the key is built.

| Area | Old | New | Status |
|---|---|---|---|
| Record key for a translatable field | `$record->{'title-en-GB'}` | `$record->title_en_GB` | 🔴 rename in custom code |
| Form field name posted by the admin | `title-en-GB` | `title_en_GB` | 🔴 custom templates must follow |
| Reading a value in a custom model/property | hand-built `$name.'-'.$tag` | `KenedoLanguageHelper::getTranslationKey($name, $tag)` | 🔴 use the helper, do not concatenate |
| Translations from the record API | `{"title": {"en-GB": …}}` | `"title": "…"` plus `"title_en_GB": "…"` | 🔴 the nested map is gone entirely — read the flat per-language keys |
| **Sending** a translation to the API | `{"title": {"en-GB": …}}` | `{"title_en_GB": "…"}` | 🔴 the nested form is refused with 422, naming the key to use |
| MCP tool input keys | `title-en-GB` | `title_en_GB` | 🔴 update authoring scripts |

**Use the helper, not string concatenation.** `KenedoLanguageHelper::getTranslationKey()` is now the
single place the key is built, so the read side, the write side, the API projection, the MCP schemas
and type generation all derive it identically. The key had been assembled in **six** places, and
three of them were only found by chasing a failing test — including
`checkForDuplicateUrlSegment()`, which is *silent* when a key does not resolve. Concatenating your
own is how you join that list.

**Only `translatable` was affected.** Every other property already used an underscore — `image`'s
`_href`, `file`'s `_path`, `join`'s `_display_value`. The convention existed; one type was not
following it.

@see [exceptions-and-validation.md](exceptions-and-validation.md) for the other change of the same day

---

## 2026-07-27 — property definitions gain `dataType` / `nullable`, and update 3.6.5 normalises 187 columns 🟡

Property definitions now describe their **storage**, and update `3.6.5` moves the columns to match.
Both matter to customization code: a custom property type that says nothing about storage gets a
guess, and a customization that reads or writes an affected column may see a different type.

| Area | Old | New | Status |
|---|---|---|---|
| Custom property **type** | inherited storage silently | must declare `getStorageKind()` / `getDefaultDataType()`, or generation warns | 🟡 works, but the generated column is a guess until you declare |
| Custom **property definition** | no storage keys | may set `dataType`, `nullable` | 🟢 optional; defaults come from the type |
| Boolean columns | mixed `int` / `tinyint(1)` / `varchar(1)` | `varchar(1)` NOT NULL with the declared default | 🟡 custom SQL comparing to `0`/`1` as **integers** should compare to `'0'`/`'1'` |
| Plain text columns | `varchar(16 … 1024)`, inconsistent | `varchar(255)` | 🟡 custom SQL is unaffected; custom **schema** assumptions may not be |
| Dropdown columns | assorted widths | `varchar(50)` | 🟡 as above |
| Price-override blobs | `varchar(1024)` | `TEXT` | 🟢 wider, nothing truncates |
| `#__configbox_questions.maxval` / `minval` | `varchar(255)` | `decimal(20,8)`, non-numeric values nulled | 🔴 custom code storing a non-number there will now fail |
| 22 columns incl. `xref_list_product.list_id` / `product_id` | NULL allowed | **NOT NULL** | 🔴 custom inserts must supply them |
| Foreign keys pointing at a changed column | — | realigned automatically, constraint restored | 🟢 including keys on **your** tables |

**`varchar(1000)` was tried and is impossible**, in case you are tempted: utf8mb4 charges 4 bytes per
character, so a `varchar(1000)` column costs 4000 bytes of MySQL's 65535-byte row limit —
`#__configbox_questions` alone would need about 132000. The migration failed with "Row size too
large" before settling on 255.

**The migration refuses rather than invents.** A column that would have to narrow below the data it
holds is skipped with a log line; a NOT NULL change on a column holding NULLs is skipped rather than
backfilled with a value nobody chose. Clean the rows and re-run.

**Your foreign keys are handled.** MySQL will not modify a column another key points at, and
`FOREIGN_KEY_CHECKS=0` does **not** lift that — the type compatibility of a key is structural. The
migration looks the referencing side up in `information_schema`, so a key from your own
customization table is dropped, realigned and restored with its original delete/update rules rather
than being broken or silently skipped.

@see [../technical/com_configbox_property_definition_settings.md](../technical/com_configbox_property_definition_settings.md)

---

## 2026-07-27 — errors are exceptions; `setError()` / `getErrors()` are GONE 🔴

A refusal used to be `false` plus a string in `setError()`. That could not say whether the problem
was the caller's ("you left the title empty") or the system's ("the database is gone"), so every
layer guessed — and during `copy()`, which recurses into child entities, each level caught,
flattened the reason to a string and returned `false`. A fixable problem reached the operator as
*"A system error occurred during copying. Please notify your service provider."*

Refusals are now exceptions, and they say which kind they are:

| Class | Means | Answered with |
|---|---|---|
| `KenedoValidationException` | the caller can fix it | **422**, per-field issues |
| `KenedoSystemException` | the caller cannot | **500**, detail to the log only |
| `KenedoException` | base of both | — |

| Area | Old | New | Status |
|---|---|---|---|
| Custom property type's `check()` | `setError($msg); return false;` | `throw KenedoValidationException::forProperty($this, $msg)` | 🟡 `false` is still read as a refusal, but it can no longer carry a reason — it becomes "reported failed validation but gives no error message" |
| Code calling `validateData()` | `if (… === false) { getErrors(); }` | `try { … } catch (KenedoValidationException $e) { $e->getIssues(); }` | 🔴 **it never returns `false` any more.** `if (… === false)` is now dead code that lets a refused save look like a successful one |
| Code calling `store()` / `copy()` / `delete()` / `publish()` | `false` on any failure | returns its value, THROWS on any failure | 🔴 same — the `false` branch is unreachable, so an unconverted caller treats every failure as success |
| Reading `$model->getErrors()` after a failure | the messages | **fatal error, the method is gone** | 🔴 catch the exception and read `getMessages()` / `getIssues()` |
| `setError()` / `setErrors()` / `getError()` / `getErrors()` / `resetErrors()` | worked | **removed from `KenedoModel` and `KenedoProperty`** | 🔴 throw instead |
| Rollback on a failed `copy()` / `store()` | driven by the `false` return | driven by the exception unwinding; transactions roll back identically | 🟢 no change needed |
| A 500's log identifier | — | `meta.logIdentifier` on the problem body | 🟢 new; the detail itself stays in the log |
| Where a nested failure happened | lost | `meta.failedAt`, outermost first | 🟢 new; every level a `KenedoException` passes through adds itself |
| Extending `KenedoModelLight` | a model with an error bag and no constructor | **deprecated** — it is now an empty subclass of `KenedoModel` | 🔴 the four error methods are gone, and `KenedoModel::__construct()` requires a component: an override that skips `parent::__construct($component)` now throws |
| `catch (Exception)` around a Kenedo write | caught most things | **catch `Throwable`** | 🔴 an `Error` (e.g. `count(NULL)` on PHP 8) is not an `Exception`; catching the narrower type skipped the ROLLBACK and left the savepoint stack off by one |

**Why you should migrate rather than wait.** A refusal you throw arrives at the operator with its
reason and its field intact, through any number of recursion levels. One you report with
`setError()` + `false` is flattened by the first layer that catches it, and what the operator sees
is an apology for a system error that never happened.

**What breaks LOUDLY:** calling `setError()`, `setErrors()`, `getError()`, `getErrors()` or
`resetErrors()` on a model or property is now a fatal error. That is deliberate — a silent no-op
would leave customization code believing it had reported something.

**What breaks SILENTLY, and matters more:** a caller that still tests `if ($model->store($data) ===
false)`. Those methods do not return `false` any more, so the branch never runs and **a failed save
reads as a successful one**. Search your customizations for `=== false` against `store()`,
`copy()`, `delete()`, `publish()` and `validateData()` and replace each with a `try`/`catch`.

**Status: the conversion is complete.** Every call is gone — `KenedoModel`, `KenedoController`,
`KenedoProperty`, all ten stock property types, all fourteen models that had them, and the
controllers and helpers that read them. `KenedoSystemException` is now genuinely thrown (it never
was before), and carries the identifier of the log entry holding its detail. The compatibility shim
in `validateData()` that read `getErrors()` after a `false` return is removed.

`KenedoModelLight` is **deprecated** and now an empty subclass of `KenedoModel`, so code naming it
still resolves. It was the last place in the component where the retired protocol survived; the six
models that extended it (cart, cartposition, configuratorpage, cleanup, product, productlist) never
used the error bag and are plain `KenedoModel`s now.

Untouched on purpose, because they are separate error bags rather than this one:
`ConfigboxJsonResponse::setErrors()`, the `KenedoPlatform` implementations' internal bag, and
`ConfigboxUserHelper::addError()`.

@see [exceptions-and-validation.md](exceptions-and-validation.md) — the playbook

---

## 2026-07-27 — the `admin` prefix is gone from model class names 🟡

**What changed.** Every `ConfigboxModelAdmin<X>` is now `ConfigboxModel<X>` — file names too
(`models/adminquestions.php` → `models/questions.php`). `ConfigboxModelAdminReviews` folded into the
existing `ConfigboxModelReviews`. Controllers keep their names; this is models only.

**A shim keeps old callers working.** `KenedoModel::getModel('ConfigboxModelAdminQuestions')` (any
casing) is rewritten to the new name and logged once per name to the `deprecated` log, so
customization code and frozen migration scripts run unchanged. Update at leisure; the log tells you
where.

**The one thing to check in custom code: filter names.** Filter keys derive from the model name, so
`'adminquestions.page_id'` is now `'questions.page_id'` — the old key is silently ignored, not
shimmed (filters are data, not classes). Grep your customization for `'admin` followed by a dot-key
and update. Error-message breadcrumbs ("copy of questions ID …") changed the same way.

| Area | Old | New | Status |
|---|---|---|---|
| `getModel('ConfigboxModelAdminX')` | worked | works via shim, logged deprecated | 🟢 update at leisure |
| `class MyModel extends ConfigboxModelAdminX` | worked | class is gone — extend `ConfigboxModelX` | 🔴 rename |
| Filter keys `'adminx.field'` | matched | match nothing | 🔴 rename |
| `x-configbox.model` in schemas | `ConfigboxModelAdminX` | `ConfigboxModelX` | 🟢 regenerate types |
| **A model your customization declares** as `ConfigboxModelAdmin<X>` (`models/admin<x>.php`) | worked | the shim rewrites **every** `ConfigboxModelAdmin…` name, yours included, then looks for `<x>.php`: *"Model file for class … not found"* | 🔴 rename file and class (check core has no `models/<x>.php` first) |
| `model_property_customization/admin<x>.php` for products, customers, customer groups, lists, … | loaded | **never looked for** — only the questions and answers models declare legacy aliases | 🔴 rename file **and** function; silent |
| Observer guards `if ($modelName != 'admincustomers') return;` | passed | `$modelName` is `'customers'` — the handler always returns early | 🔴 silent |
| Join aliases `xref_admin<a>_admin<b>`, sort keys `translation_admin<x>_<prop>.text`, select aliases `joinedby_<prop>_to_admin<x>_…`, list-filter CSS classes `.admin<x>_<column>` | matched | derived from the model name, so they changed too | 🔴 ignored filter / `Unknown column` |

> **Amended 2026-09-18** (rows 5–8, status 🟢 → 🟡). The entry originally said customization code runs
> unchanged. That holds for one shape only — asking `getModel()` for a **core** model by its old name.
> A site with 73 `admin`-prefixed models of its own met all four new rows on the first request. The
> one to treat as a security matter: a filter key that is no longer recognised is **ignored**, so the
> query returns the unfiltered set — where the filter was the customer-group gate, that is an access
> control failure, not a cosmetic one. Table of derived names: [CHEATSHEET](CHEATSHEET.md) §15; greps
> in its pack "the `admin` prefix and every name derived from a model name".

---

## 2026-07-26 — assignment lookups get a real API, and `city_to_country` is corrected 🟡

**What changed.** Every relation in `ConfigboxCacheHelper::getAssignments()` is now also available as a
named method on **`ConfigboxAssignmentsHelper`** (`getProductIdForQuestion()`,
`getProductQuestionIds()`, `getZoneIdsForCountryId()`, …). Core no longer reads the array anywhere; it
loads only the slice it needs and memoises per request instead of materialising the whole catalog.

`getAssignments()` is **unchanged and still supported** — same 24 keys, same `element_*` aliases, still
cached. Migrating is a quality move, not a forced one, and the guards disappear with it: point lookups
return `null` and collections return `array()`, so the undefined-key-becomes-fatal-500 trap goes away.

**The one thing that actually breaks.** `city_to_country` used to be keyed by **county id as well as
city id** — the build wrote each county's country into the city map. Cities and counties are separate
tables with separate auto-increments, so their ids overlap and a city lookup could return a *county's*
country, silently, for whichever ids collided. Counties now populate their own **`county_to_country`**
map and `city_to_country` holds only cities.

| Area | Old | New | Status |
|---|---|---|---|
| Custom code reading any `*_to_*` assignment key | worked | still works, unchanged | 🟢 migrate at leisure |
| Custom code reading `city_to_country` with a **county** id | returned the county's country | returns `null` | 🔴 use `county_to_country` / `getCountryIdForCounty()` |
| Custom code reading `city_to_country` with a **city** id | could return a *county's* country on an id collision | always the city's country | 🟢 the bug is gone |
| Custom code working around that collision | needed | now wrong | 🔴 delete the workaround |
| `shippingmethod_to_zone` via the new helper | one-element array | `getZoneIdForShippingMethod()` returns a scalar | 🟡 only if you migrate |

Full old-key → new-method table, the mechanical transform and a grep pack:
**[assignments-lookups.md](assignments-lookups.md)**.

---

## 2026-07-25 — base controller tasks answer with status codes; the admin task events are gone 🔴 (documented retroactively 2026-09-18)

Two changes of the same refactor ("one server choke point"), both reaching customization JS.

**`KenedoController`'s base tasks** — `store` / `apply`, `delete`, `copy`, `publish` / `unpublish`,
`storeOrdering` (and the aliases `ajaxDelete`, `ajaxPublish`) — answer with a `ConfigboxApiResponse`:
the outcome is the **HTTP status**, a 2xx body is `{data, meta}`, a failure is problem+json. There is
no `success`, no `errors`/`messages` at the top level and no server-side redirect; `show_list=1` and
`quickedit=1` are gone. A `.done()` handler testing `data.success === false` now treats every refusal
as success (`undefined === false` is false) — it removes the tree row of a record the server refused
to delete. Payloads: store → `data.id`, `data.wasInsert`, `data.record`; copy → `data.newId`,
`data.redirectUrl` (advisory); delete → `data.ids`.

**The list/form task events no longer exist** — not renamed, removed: `cbListTaskTriggered`,
`cbListTaskResponseReceived`, `cbFormTaskTriggered`, `cbFormTaskResponseReceived`,
`cbFormTaskResponseReceivedGlobal`, `cbDefaultHandlersAttached` and the `.default-handlers-attached`
class. A custom list-task module that waits for `cbDefaultHandlersAttached` binds nothing; the button
logs `Unknown list task "x"` to the console and does nothing else.

| Old | New |
|---|---|
| listen for `cbListTaskTriggered`, switch on the task | `kenedo.registerListTaskHandler(task, (list, btn) => Promise)` — keyed by task name, globally |
| listen for `cbFormTaskTriggered` | `kenedo.registerFormTaskHandler(task, (form, btn) => Promise)` |
| listen for `cbFormTaskResponseReceivedGlobal`, parse the body | `kenedo.registerAfterFormSave((form, task, response) => …)` — `response.data.record`, `response.data.wasInsert`; the view name is `form.data('view')` |
| build an XHR, read `success` | `await server.request(controller, task, data)` → `response.ok`, then `kenedo.reloadListWithMessages(list, response)` |

```
grep -rnE "cbListTask|cbFormTask|cbDefaultHandlers|default-handlers-attached|\.success *(===?|!==?)" data/customization/assets/
```

**Kind:** 🔴 manual, silent. **Data half:** none.
**Playbook:** [controllers-models-and-properties.md](controllers-models-and-properties.md) §1 and §5.

---

## 2026-07-20 — migration removes customization FK constraints on retiring core tables 🟡

**What changed.** The CB4 migration scripts now apply an explicit constraint policy to foreign keys that
**customization side tables** (`#__configbox_external_*`, the documented convention) hold on the three
retiring core tables:

- `3.5.2` removes external FKs on `#__configbox_elements` **before** renaming it to
  `#__configbox_questions`.
- `3.5.3` removes external FKs on `#__configbox_xref_element_option` and `#__configbox_options` before
  dropping them. The xref case previously **re-pointed** such constraints to `#__configbox_answers`;
  it now removes them instead — re-creating constraints on schema the core does not own is brittle.

Removed constraints are **not re-created**. Data and id columns are untouched and keep matching the
successor tables (`element_id` → `#__configbox_questions.id`; xref-referencing columns →
`#__configbox_answers.id`, ids identical) — sites that want the integrity back re-add the FK from a
`data/customization/updates/` script. Every removal is logged to `configbox_upgrade_errors.log` with
that instruction.

**Tables outside the `external_` convention are never touched.** Their FKs follow the `3.5.1`/`3.5.2`
renames automatically (InnoDB carries inbound constraints across a `RENAME TABLE`), but an FK on a
table `3.5.3` **drops** makes that `DROP TABLE` fail and freezes the migration — deliberately. The
script logs which constraint blocked it; the site removes/re-points it, then
`configbox:migrate:unblock` + `configbox:migrate`.

| Area | Old | New | Status |
|---|---|---|---|
| `external_*` FK on the xref table | re-pointed to `#__configbox_answers`, rules preserved | **removed**, not re-created | 🟡 re-add from your own update script if wanted |
| `external_*` FK on `#__configbox_options` | dropped | dropped (unchanged) | 🟡 re-link data via the `option_id` breadcrumb (§3.8) |
| `external_*` FK on `#__configbox_elements` | carried across the rename | **removed** before the rename | 🟡 re-add against `#__configbox_questions` if wanted |
| Non-`external_` FK on a retiring table | xref/options: auto-handled; elements: carried | renames: carried (unchanged); **drops: migration freezes until the site fixes it** | 🔴 site's own responsibility |

Details: the "FKs may get removed" contract note in
[answers-collapse-deep-dive.md](answers-collapse-deep-dive.md) §3.8.

---

## 2026-07-20 — answer creation now refuses an orphan row 🔴

**What changed.** `ConfigboxModelAnswers::store()` rejects an **insert** whose `question_id` is
empty: it logs the reason to `logs/configbox/` and returns false with a user-facing error. Updates are
unaffected, so pre-existing orphaned rows can still be repaired by assigning a question and re-saving.

**Why.** The option/answer collapse shims `ConfigboxModelAdminoptions`,
`ConfigboxModelAdminoptionassignments` and `ConfigboxModelAdminxrefelementoptions` onto the answers model.
That is correct for reads, but it made the pre-CB4 two-step creation idiom (create option → create xref
linking it to the question) silently write **two** answer rows: an orphan with no `question_id`, plus a
real one whose `option_id` points at the orphan. No exception, no log line, on every create. `question_id`
is nullable and has no FK, so the database could not catch it either. This turns that silent data
corruption into a loud, immediate failure.

| Area | Old | New | Status |
|---|---|---|---|
| Two-step create via the shimmed option/xref models | wrote 2 answer rows, silently | insert refused, logged, `store()` returns false | 🔴 rewrite as a single `adminanswers` create with `question_id` set |
| Rollback `$optionModel->delete($optionId)` after a failed two-step create | deleted the option row | that id is an **answer** id — can delete a live answer | 🔴 delete the rollback with the two-step create |
| Insert with `question_id` set (any correct code) | worked | works | 🟢 no action |

Detection query for damage already written, plus the full narrative:
§3.10 of [answers-collapse-deep-dive.md](answers-collapse-deep-dive.md).

---

## 2026-07-20 — core stops reading its own legacy cache aliases 🟢

**What changed.** Core now reads the canonical assignment-map keys (`question_to_product`,
`page_to_question`) instead of the deprecated `element_to_product` / `page_to_element` aliases it had
drifted onto — in `ConfigboxCacheHelper::getQuestionData()`, `ConfigboxModelQuestions`, and the
question and configurator-page views. The aliases are **still populated**, so nothing customization-side
changes; core reading its own deprecation shims was simply blocking their eventual retirement.

Two of those reads were also **unguarded**. The assignments map contains only *published* questions on
published pages and products, so an unpublished or mid-creation question is legitimately absent — the
undefined-key warning becomes a fatal 500 wherever warnings are exceptions (Magento developer mode). Now
guarded.

| Area | Old | New | Status |
|---|---|---|---|
| Custom code reading `element_to_product` / `page_to_element` | worked | still works (alias) | 🟢 update at leisure |
| Direct `$ass['question_to_product'][$id]` reads in custom code | — | guard with `isset()` — absence is legitimate | 🔴 guard it |

---

## 2026-07-11 — product listing → product list (update 3.5.1) 🟡 (documented retroactively 2026-09-18)

**What changed.** The "product listing" concept is a **product list** end to end — code, UI wording
and database. `helpers/updates/3.5.1.php` renames `#__configbox_listings` → `#__configbox_lists`,
`#__configbox_xref_listing_product` → `#__configbox_xref_list_product`, the columns `listing_id` →
`list_id`, `continue_listing_id` → `continue_list_id`, `product_detail_panes_in_listings` →
`product_detail_panes_in_lists`, recreates the foreign keys and the unique key under the new names, and
rewrites Joomla menu-item links (`view=productlisting` → `view=productlist`, `listing_id=` →
`list_id=`). Models, controllers, views, the data class, cache keys, the AMD module, storefront CSS
classes, two language keys and the WordPress post type / meta key moved with it. Kenedo's *generic*
"listing" (any admin list) was deliberately left alone.

**Why.** One word for one thing; "listing" already meant "any admin list" inside Kenedo.

| Area | Status |
|---|---|
| Old controller / view names **in a URL** (`view=productlisting`, `controller=adminlistings`, …) | 🟢 shim — `KenedoController::getControllerClass()` maps the four legacy names; nothing is logged |
| URL parameter `listing_id=` outside Joomla menu items | 🔴 not aliased — the view resolves and shows no list |
| Raw SQL on the two tables / three columns; `$product->product_listing_ids`, `->listing_id` | 🔴 manual — property reads go `null` silently |
| `ConfigboxModelAdminlistings` (now `ConfigboxModelLists`), `ConfigboxListingData`, class names of the controllers/views | 🔴 manual — the later `Admin*` shim strips the prefix only, it does not know `listings` → `lists` |
| `data/customization/templates/productlisting/` | 🔴 **silently dead** — the view looks in `templates/productlist/`; the stock template renders |
| `model_property_customization/adminlistings.php` | 🔴 silently not loaded → `lists.php` + `customPropertyDefinitionsLists()` |
| `language_overrides` for `FIELD_LABEL_PRODUCT_LISTING_IDS` / `TOOLTIP_PRODUCT_LISTING_IDS` | 🔴 silently unused → `…_PRODUCT_LIST_IDS` |
| Foreign keys from **your** tables to `#__configbox_listings` | 🟢 InnoDB carries inbound constraints across the `RENAME TABLE` |

Full old → new table and the grep pack: [CHEATSHEET](CHEATSHEET.md) §2 "Product listing → product
list". A general check for the language-key case: list the keys your `language_overrides` define that
the new core's `.ini` files no longer contain.

**Data half:** core's is complete. Yours: any table of your own with a column *named* `listing_id` is
untouched and keeps working — renaming it is optional and needs its own update script.

**Operators:** the admin menu and forms say "Product lists"; nothing to relearn.

---

## 2026-07 — configurator client-state store 🟢

The configurator page's client state moved from a **write-once jQuery blob** to a **Redux-style store**
(new AMD module `configbox/store`, `assets/javascript/store.js`). Previously the state lived in
`#configurator-data`'s jQuery `.data('json')` and was essentially set once; now a single store owns it and
maintains it through interactions (selection round-trips update `missingProductSelections`, `pricing`,
per-question `selections`, …). **Fully backward-compatible** — nothing to change for most customizations.

| Area | Old | New | Status |
|---|---|---|---|
| Client state owner | write-once jQuery `.data('json')` blob on `#configurator-data` | `configbox/store` (immutable tree, `dispatch`/`getState`/`subscribe`/selectors) | 🟢 no action |
| JS accessors `configurator.getConfiguratorData` / `setConfiguratorDataItem` / `replaceConfiguratorData` / `getQuestionPropValue` / `questionHasProperty` | read/wrote the blob directly | thin **shims** over the store (same signatures/behaviour) | 🟢 keep using them |
| Reading `#configurator-data` **`data-json` attribute** directly | held the live-ish value | holds only the **frozen initial seed**; the store mirrors a fresh snapshot into the element's jQuery `.data('json')` on every change | 🟡 if you read the raw attribute for *current* state, read the store (or `configurator.getConfiguratorData()`) instead |
| New API | — | `configurator.getStore()` + the `configbox/store` module (`actions`, `selectors`, `MERGE_SERVER_RESPONSE`) | 🟢 optional, for new code |

Note: CBX's jQuery is AMD-scoped (`cbj`) — it is **not** a global (`window.jQuery`/`$`/`cbj` are
undefined on the page). Reach the store/jQuery via `cbrequire(['configbox/store'], …)`.

See [whats-new-for-devs.md](whats-new-for-devs.md).

---

## 2026-07 — element → question rename 🟡

**What changed.** The core configurator entity was called **`element`** in the code, DB and admin MVC but
**`question`** in the UI/frontend. CBX 4 finishes the transition — `element` → `question` **everywhere**:
the DB table `#__configbox_elements` → `#__configbox_questions`, every `*element_id*` and feature column, the
admin model/controller/view classes, the pricing/assignment cache keys, the ionCube rules/calc engine, the
rule/calc condition classes + their stored JSON, and the calc-formula DSL tokens. The entity's **id is
unchanged**, so carts/orders/rules/formulas/translations keep pointing at the right rows — only names changed.

**What broke for customizations.**

| Area | Old | New | Status |
|---|---|---|---|
| DB table | `#__configbox_elements` | `#__configbox_questions` | 🔴 update raw SQL |
| Question-id columns | `element_id`, `element_id_a..d`, `column_element_id`, `row_element_id`, `multielementid` | `question_id`, `question_id_a..d`, `column_question_id`, `row_question_id`, `multiquestionid` | 🔴 update raw SQL |
| Feature columns | `element_custom_1..4`, `element_css_classes`; order-config `element_type`/`element_code`; config `label_element_custom_*`, `pm_*_show_element(price)s` | `question_*` equivalents | 🔴 update raw SQL / property reads |
| Model class | `ConfigboxModelAdminelements` | `ConfigboxModelQuestions` | 🟢 `getModel()` aliases old→new |
| Admin controller/views | `adminelements`/`adminelement` (+ editor sub-views `*_elementattribute`) | `adminquestions`/`adminquestion` (`*_questionproperty`) | 🔴 update `controller=`/`view=`/`getView()` |
| Answer→question join prop | `element_id` (join `adminelements`), `joinedby_element_id_to_adminelements_*` | `question_id` (join `adminquestions`), `joinedby_question_id_to_adminquestions_*` | 🔴 update filter/prop names |
| `model_property_customization/` file | `adminelements.php` | still loads onto the renamed model | 🟢 `getLegacyCustomizationAliases()=['adminelements']` |
| Pricing API | `ConfigboxPrices::getElementPrice/…Recurring/getElementWeight` | `getQuestionPrice/…Recurring/getQuestionWeight` | 🟢 legacy aliases kept |
| Assignment cache keys | `element_to_product`, `product_to_element`, `element_to_page`, `page_to_element`, `answer_to_element`, `element_to_answer` | `question_to_*` / `*_to_question` | 🟢 old keys kept as aliases |
| Pricing cache keys | `calcModelByElement`(+Recurring/Weight), `taxClassIdByElement`(+Recurring), `regardingElement` | `*ByQuestion`, `taxClassIdByQuestion*`, `regardingQuestion` | 🟢 old keys kept as aliases |
| Rule/calc classes | `ConfigboxConditionElementAttribute`, `ConfigboxCalcTermElementAttribute` | `…QuestionProperty` | 🔴 rename a custom subclass/ref |
| Rule/calc JSON | `"type":"ElementAttribute"`, `"elementId"` | `"type":"QuestionProperty"`, `"questionId"` | 🟢 migrated in stored data (incl. custom rule columns) |
| Calc DSL tokens | `ElementAttribute(`, `ElementEntry(`, `ElementPrice(`, `ElementPriceRecurring(`, `RegardingElement(` | `QuestionProperty(`, `QuestionSelection(`, `QuestionPrice(`, `QuestionPriceRecurring(`, `RegardingQuestion(` | 🟡 stock migrated; **hard rename, no alias** — external calc code you owe |

**Not touched** (do not rename): Joomla core `#__extensions.element` / `#__updates.element`; WordPress WPML
`$translation->element_id` in `helpers/wordpress.php`.

**Playbook:** [element-question-rename.md](element-question-rename.md) — full before → after tables (DB /
model / views / pricing / caches / engine / DSL), the per-file decision procedure, worked conversions, and
the shim inventory. **The DB migration ships in the core** (`helpers/updates/3.5.2.php`, applied by
`configbox:migrate`) and does not touch `data/customization/`.

**Core shims that do the auto-conversion** (verify these):
- `KenedoModel::getModel()` — aliases `ConfigboxModelAdminelements` → `ConfigboxModelQuestions` (logs a
  legacy call).
- `ConfigboxModelQuestions::getLegacyCustomizationAliases()` returns `['adminelements']` — keeps loading
  your `model_property_customization/adminelements.php`.
- `ConfigboxCacheHelper` assignment build — `$legacyAssignmentKeyAliases` + `$legacyPricingKeyAliases`
  re-expose the old `element_*` / `*ByElement` / `regardingElement` cache keys as aliases.
- `ConfigboxPrices::getElementPrice()` / `getElementPriceRecurring()` / `getElementWeight()` — `@deprecated`
  aliases of the `getQuestion*` methods.
- **No shim** for the rule/calc `type` strings or the calc DSL tokens — those are a hard rename; the migration
  rewrites the stored data instead. The stored-rules migration is **model-driven**, so a customization's own
  `rule`-typed column is converted too; calc/rule JSON you store in a table the core can't discover is a data
  migration **you owe** (`data/customization/updates/`).

---

## 2026-07 — Admin light / dark / auto theming 🟢

**What changed.** The CBX **admin** area now supports light / dark / auto colour schemes. The
deciding anchor is the standard **`data-bs-theme="light|dark"`** attribute (CBX's namespaced
Bootstrap 5.3 colour-mode system, scoped to `.cb-content`). On Joomla the Atum template already sets it on
`<html>` and CBX inherits it; on other platforms a new `KenedoPlatform::getAdminColorScheme()`
resolves the host preference and CBX stamps the attribute, with `prefers-color-scheme` as the
auto/OS fallback. Every hardcoded colour in the admin CSS was replaced with `--cb-*` custom properties
defined in the new `assets/css/admin-theme.css` (light defaults + a dark override + the auto block).

**What broke for customizations.** Nothing breaks functionally — light mode is pixel-identical, so
existing custom CSS keeps rendering. But custom admin CSS/templates will **look wrong in dark mode** until
they adopt the tokens:

| Area | Old | New | Status |
|---|---|---|---|
| Admin colours | hardcoded hex in `admin.css` / `general.css` / editors / `properties/*.css` | `var(--cb-*)` tokens in `assets/css/admin-theme.css` | 🟢 light unchanged |
| Your `custom.css` (admin) | hardcoded hex | should reference `--cb-*` tokens so it flips | 🟡 works in light; **hardcoded colours won't flip in dark** |
| Third-party admin widgets (Tom Select, jQuery UI) you skin | hardcoded light colours | core ships dark overrides scoped to `[data-bs-theme="dark"] .cb-content` | 🟡 re-check any widget CSS you added |
| New platform method | — | `KenedoPlatform::getAdminColorScheme()` (interface + all 5 impls) | 🔴 a custom `KenedoPlatform` subclass must implement it |

**What to do:** in your admin `custom.css`, replace hardcoded colours with the `--cb-*` tokens (see the full
token list in `assets/css/admin-theme.css`) so your styling flips with the scheme; for any admin colour
that must differ in dark, add a `[data-bs-theme="dark"] .cb-content <your-selector> { … }` rule. Frontend
(configurator/cart) and PDF CSS are intentionally light-only — leave them. **No dedicated playbook** (it's
a token-adoption task, not a structural break); the tokens are self-documented in `admin-theme.css`.

**Core mechanism:** `assets/css/admin-theme.css` (the token palette + dark/auto blocks + vendor overrides),
`KenedoView::getStyleSheetUrls()` (loads it first on admin), `KenedoView::getViewAttributes()` (stamps
`data-bs-theme` off-Joomla), `KenedoPlatform::getAdminColorScheme()` (per-platform scheme resolution).

---

## 2026-07 — Answer/option model collapse 🟡

**What changed.** The two-table answer model was collapsed into one. The former "global option"
(`#__configbox_options`) and the per-question "answer/xref" (`#__configbox_xref_element_option`) became a
single **`#__configbox_answers`** table with a clean 1:n relationship to questions. The answer's identity
is its own id (unchanged from the old xref id), so carts, orders and rules kept working.

**Migration status: ships and runs automatically.** `helpers/updates/3.5.3.php` performs the whole collapse
(schema, data, `#__configbox_strings` + frozen `cbcheckout_order_strings` re-key, the
`cbcheckout_order_configurations.xref_id → answer_id` rename, dropping the two old tables) during the
package install/upgrade; `3.6.2.php` backfills the `answers.option_id` breadcrumb on databases that were
collapsed before that column existed. **Your customization's own tables are the exception** — any FK into
`#__configbox_options` is dropped and the rows left untouched for you to re-link via `answers.option_id`.
See §3.8 of [answers-collapse-deep-dive.md](answers-collapse-deep-dive.md).

**What broke for customizations.**

| Area | Old | New | Status |
|---|---|---|---|
| Models | `ConfigboxModelAdminoptions`, `ConfigboxModelAdminoptionassignments`, `ConfigboxModelAdminxrefelementoptions` | `ConfigboxModelAnswers` | 🟢 `getModel()` aliases old→new |
| Admin controllers/views | `adminoptions`, `adminoptionassignments`, `adminxrefelementoptions` (+ singular) | `adminanswers` / `adminanswer` | 🔴 update `controller=`/`view=` URLs & links |
| DB tables | `#__configbox_options`, `#__configbox_xref_element_option` | `#__configbox_answers` | 🔴 update raw SQL |
| Answer title/description strings | `#__configbox_strings` keyed by `option_id` (types 5/15/60/61) | keyed by the **answer id** | 🔴 update `getTranslation()` keys |
| The `option_id` join ("Reused Answer") | property on the answer model | **removed** (1:n, no shared option) | 🔴 remove references |
| `model_property_customization/` files | `adminoptions.php`, `adminoptionassignments.php`, `adminxrefelementoptions.php` | merged onto `adminanswers` | 🟡 auto-loaded; see playbook |
| External storage key | `foreignTableKey => 'option_id'` | `=> 'answer_id'` | 🟡 remapped in code; table needs an `answer_id` column + data re-key — join `#__configbox_answers`.`option_id` to do it |
| Cache keys | `*ByXref`, `xref_to_*` / `*_to_xref` assignment maps | `*ByAnswer`, `answer_to_*` / `*_to_answer` | 🔴 update if you read the pricing/assignment caches |
| Pricing API | `ConfigboxPrices::getXref*()` | `ConfigboxPrices::getAnswer*()` | 🔴 rename calls |
| Frozen order config | `cbcheckout_order_configurations.xref_id` + `.option_id` | `.answer_id` (option_id dropped) | 🔴 update if you read order configs |

**Playbook:** [model-property-customizations.md](model-property-customizations.md) (covers the
`model_property_customization/` files in full). Other kinds (overridden controllers/views referencing the
old names, raw-SQL customizations, cache/price-API consumers) follow the same old→new mapping in the table
above; dedicated playbooks will be added if a real customization needs one.

**Core shims that do the auto-conversion** (so you can verify the behaviour):
- `KenedoModel::getModel()` — aliases the three old model class names to `ConfigboxModelAnswers`
  (same pattern as the older `CbcheckoutModelOrder`→`ConfigboxModelOrderrecord` alias). Logs a legacy call.
- `KenedoModel::getCustomPropertyDefinitions()` + `getLegacyCustomizationAliases()` — the answers model
  also loads the three legacy `model_property_customization` files and merges them, remapping
  `foreignTableKey 'option_id' → 'answer_id'` and dropping the removed `option_id` join. A legacy file that
  errors (references a dropped table/deleted property) is **logged and skipped**, not fataled.
- `ConfigboxModelAnswers::normaliseLegacyCustomPropertyDefinitions()` — the per-model fix-ups.
