# CBX 4 — breaking changes log (for customizations)

The running, dated index of every core change that can break customization code in `data/customization/`.
**Append a new entry at the top whenever core work introduces another breaking change.** Each entry links
to the playbook that carries the detailed fix.

> **The move to services is not in this log.** This log is about CBX 3 → CBX 4: renamed tables, models, fields
> and markup. What the service architecture (`src/`, `Rovexo\CbxCore\`, ES modules) changed for custom code
> is in [Breaking changes of the service architecture](../customization/cbx_services_breaking_changes.md), and
> the way to bring a customization up to it in
> [Upgrading a customization to the service architecture](../customization/cbx_upgrade_to_services.md).

Legend: 🟢 auto-converted (shim present, code still works, deprecation logged) · 🟡 partial (safe cases
shimmed, some need manual edits) · 🔴 manual (must edit your customization).

---

## 2026-12-26 — Five changes of the last weeks that had no entry (found by a store's upgrade from 3.8.38) 🟡

A store that came from 3.8.38 was upgraded with nothing but the documentation. These five changes were in the code
and in no entry; none of them ends in an error message, which is why they are easy to miss.

| Since | What changed | How it shows in a customization | Do |
|---|---|---|---|
| 2026-12-13 (system plugin, every platform) | The request's customer follows the website account that is signed in on **every storefront request** (`ConfigboxUserHelper::syncWithPlatformUser()`). Before, a customer record was made or bound only at the moment of the sign-in (`onLoginUser()`) | A signed-in website account always has a customer record: where it has none, the next storefront page makes one in the default customer group. Code that takes "signed in, and no customer record" for a state of its own (staff, say) never meets it; a test that takes the link away for a moment ends with two records for one account | From 4.2 an observer of `onCbxCustomerBeforeMadeForAccount(bool &$make, int $hostAccountId, string $occasion)` keeps an account without a record: set `$make = false` ([Events and observers](../customization/com_configbox_events_and_observers.md), "Customer / auth"). Before 4.2 there is no way to keep the record from being made: decide by the customer group instead |
| update 3.8.69 | The setting "Sign-in page" (`login_page` in the settings table) is `configbox` after the update. On Joomla the system plugin then sends a guest from every way to Joomla's own login (a members' menu item, a link to `com_users`) to ConfigBox's sign-in page | A members' page answers `303` to ConfigBox's sign-in page and no longer to the site's own login page; the site's own login page and its design are passed by | To keep the site's own login: an update script of the store that sets `login_page` to `platform`, or Settings → Customer sign-in. The guide: `docs/technical/com_configbox_login_page.md` |
| update 3.8.78 | The API's description is public while the API is on: `/cbx-api/v1/openapi.json`, `/cbx-api/v1/schemas/…` and `/cbx-api/v1/docs` answer without a token. The index and every record still need one | A test that expects `401` from `openapi.json` without a token gets `200`. The description names every entity with its fields, a store's own included | Expect `200` in such a test and keep `401` for the index and the records. Tell the store's owner that the description is public: it names fields, never data, and there is no switch for it other than the API itself |
| 2026-12-16 (the configurator's new design, see that entry) | `configurator.setBtnState(btn, 'processing')` no longer sets the CLASS `processing` on the button (it toggles `.is-busy` and `aria-busy`) | A guard `if (btn.hasClass('processing')) return;` before `setBtnState(btn, 'processing')` never holds: a second click runs the whole chain again (a picker rendered twice, a request sent twice) | Ask `configurator.getBtnState(btn) === 'processing'`, which works in both versions; in new code `btn.classList.contains('is-busy')` |
| updates 3.8.162, 3.8.190, the phone-number update of 2026-12-17 and the Commerce tables | Update scripts change data of the store: the Commerce tables of parties are filled from the customers (`#__cbx_party`, `#__cbx_party_relationship`), also on a store that keeps the classic checkout; on Joomla seven user groups (Direct customers, Sales partners, Approvers, Store approvers, Quote pricing, Regional sales managers, Store staff) and four access levels are made; phone numbers of customers, companies and the store are rewritten to one field with the country code (a country code is assumed where none was given) | Nothing breaks. A store's own list of user groups or access levels has new entries; an export or a comparison of customer data from before and after the update differs in the phone columns; a test that expects the party tables to be empty finds a row per customer | Tell the store's owner before the update. `configbox_general.log` lists what was made and how many numbers were rewritten |

---

## 2026-12-25 — The form token counts in the posted field and the header only, not in the address 🔴

A task that changes something answers a POST with the session's form token. The token is taken from the posted field
`cb_form_token` or from the header `X-CB-Form-Token`. A request whose address carries `cb_form_token` is treated as one
without the field, also when it posts the field as well (Joomla adds an address's values to the posted ones, so the two
cannot be told apart there). The header counts in any case. A field sent as a list (`cb_form_token[]=...`) is refused with
403 like any other wrong token. The component's own scripts and forms never put the token into an address.

| Your code | What happens now | Do |
|---|---|---|
| A form with `<?php echo ConfigboxFormTokenHelper::getHiddenField();?>`, a script that uses `configbox/server` | works as before | - |
| A form or script that posts to an address with `&cb_form_token=...` in it | 403 `FORM_TOKEN_INVALID` | put the token into the form as a hidden field, or send it as the header `X-CB-Form-Token`, and take it out of the address |
| A link (GET) with the token in it, checked by your own task with `requestHasValidToken()` | the check fails | make it a POST form; a task that changes something should not answer a GET |

Guide: [Tasks and responses](../customization/com_configbox_tasks_and_responses.md), §13 "The request guard and the form token".

## 2026-12-23 — With Commerce on, the cart offers only Commerce's checkout and quote request 🟡

The cart no longer shows the classic *Checkout*, *Request a quote* and *Save cart* beside "New checkout
(preview)" and "New quote request (preview)" while Commerce is in **evaluation**: a fresh store whose setup
assistant switched Commerce on showed a shopper four buttons. With Commerce on (evaluation or live) the cart
offers Commerce's *Checkout* and *Request a quote*; with Commerce off the classic ones. No button says
"preview" any more. `ConfigboxCommerce2Settings::showsClassicCartButtons()` is true only with Commerce off;
the evaluation setting `classic_cart_buttons` and its switch on the Commerce screen are gone.

| Your code | What happens now | Do |
|---|---|---|
| A store in evaluation that kept the classic buttons | its cart offers Commerce's checkout and quote request | switch Commerce off to go back to the classic cart |
| CSS or tests for `.button-commerce2-checkout-preview` / `.button-commerce2-quote-preview` | not rendered | `.button-commerce2-checkout-direct` / `.button-commerce2-quote-direct` |
| Language overrides of `COMMERCE2_STORE_EXIT_PREVIEW`, `CART_REQUEST_QUOTE_PREVIEW`, `COMMERCE2_SWITCH_CLASSIC_*` | not read any more | - |
| PHP calling `ConfigboxBuyingOptions::getCartExitLabel($options, $onRequest, true)` | the third argument is ignored | drop it |
| A post to `controller=commerce2switch&task=setClassicCartButtons` | the task is gone | - |

## 2026-12-23 — The dashboard is one personal list, "Waiting for you" 🔴

The cards are gone: what waits is one list of rows by urgency (Today, This week, When you have time), and it holds only
what the signed-in person may decide or fix. The figures stand beside it, the Commerce panel is folded under it
(*All figures*), the assistant's box is on top where the back-office assistant is set up, and setup, health, licence,
server, news and catalog make the line *Your store* at the bottom. Parts, kinds of rows, events and hooks:
[The dashboard](../customization/com_configbox_dashboard.md).

| Your code | What happens now | Do |
|---|---|---|
| A copy of `admindashboard/default.php` | draws the old cards and misses the list | take the stock `default.php` over, or override a part (`greeting`, `queue`, `queue_item`, `figures`, `status`) |
| An override of `admindashboard/territories.php` or `taxexemptions.php` | removed: the map is not on the dashboard, exemptions are rows of the list | a row kind of your own (`dashboard_queue_kinds/<key>.php`) or `onConfigboxDashboardQueueItems` |
| A copy of `admindashboard/setup.php` | still drawn, as the detail of the row "Store setup" | none |
| CSS or scripts on `.cb-dash-territories`, `.cb-dash-recommendations`, `.cb-dash-account-requests`, the health and system cards | no match | the hooks in [The dashboard](../customization/com_configbox_dashboard.md#5-styles); `.cb-dash-issue--critical/--warning/--tip` are on the health rows |
| Tests that open the dashboard and look for a card | the card is a row: `.cb-dash-queue-item[data-queue-kind="…"]` | see the kinds in the guide |

## 2026-12-22 — Account requests and Approvals are redrawn; a new company through its whole form 🔴

One line per request that opens to the decision, in the back office and on the storefront. "A new company" opens the
complete company form in a dialog. Parts, hooks and events:
[Account requests](../customization/com_configbox_back_office_screens.md#3-account-requests) and
[the page Approvals](../customization/storefront/more-commerce-pages.md#approvals).

| Your code | What happens now | Do |
|---|---|---|
| A copy of `companies/default.php` that shows the requests | the requests are the part `companies/requests.php`; the script the old cards used, `configbox/accountRequests`, is gone | take the stock `default.php` over and override `requests.php` or a smaller part |
| A copy of `companies/partnerrequest.php`, `companyrequest.php`, `agentrequest.php`, `machinerequest.php` or `changerequest.php` | rendered inside the new row, with the old markup: it can look and work wrongly | copy the stock part again and make your change there; for one more fact use `onConfigBoxAccountRequestCard` |
| A copy of `approvals/default.php` | reads `$this->filters`, which is gone | copy the stock template again |
| A copy of `approvals/adjust.php` | no longer used: the prices are in `approvals/quote.php` | override `approvals/quote.php` |
| CSS or scripts on `.cb-approval-card`, `.cb-agent-request-card`, `.cb-machine-request-card`, `.cb-approval-told`, `.cb-approval-facts` (back office) or `.cb-approval-adjust` (storefront) | no match | the selectors in the two pages above |
| A script that waits for the page to be replaced after a decision on Approvals | the row changes in place | listen to `cb:request-decided` |
| Code that sends "Create company" with only a name, as the old card did | goes on working | nothing |

## 2026-12-22 — The Conversation Journal is now "Conversations", and redrawn (3.8.472) 🟡

One line per conversation, a tab for customers' AI agents, and a page that reads like the conversation. Parts and events:
[the Conversations pages](../customization/com_configbox_back_office_screens.md#5-the-conversations-pages).

| Your code | What happens now | Do |
|---|---|---|
| A copy of `adminchatconversations/default.php` or `adminchatconversation/default.php` | is still used, but lacks the variables and markers of the new pages | start again from the core part, and copy only the part you change |
| A copy of `adminchatconversation/agent.php` | is not used any more | move your change to `flowitem.php`, `reports.php` or `agentwordforword.php` |
| CSS or tests on `.cadv-reference`, `.cadv-turn`, `.cadv-stat-card`, `.cadv-filter-pill` | match nothing | use the `cbc-*` classes and `data-cbc-*` markers |
| Links with `filter_source=both` | open the tab "Visitors" | use `filter_source=human` or `agent` |
| Links with several `filter_with_...=1` | show the conversations with **any** of them, no longer those with all | nothing. `getJournalList()` itself still means all of them, unless the filter `match` is `any` |
| Conversations as records (API, MCP) | have the new field `in_cart_at`; `cart_position_id` stays as it was | nothing |

## 2026-12-22 — The Recommendations screen is redrawn 🟡

Tabs, groups and a page per recommendation instead of a dialog; every save stays on the page. Parts, events and hooks:
[the Recommendations screen](../customization/com_configbox_back_office_screens.md#4-the-recommendations-screen).

| Your code | What happens now | Do |
|---|---|---|
| A copy of `adminchatrecommendations/overview.php` | is not used any more | move your change to `todo.php`, `pills.php` or `foldin.php` |
| A copy of another part of `adminchatrecommendations/` | is still used, but misses what the new script needs to save | start again from the core part |
| CSS on the old classes (`.cbr-callout`, `.cbr-overview`, the detail dialog) | matches nothing | use the new `cbr-*` classes |
| Tests that open the detail in `.modal.show` | the row leads to a page (`&rec=<id>`); `[data-cbr-detail-rec]` stands on it | wait for the page; only the questions a change asks are dialogs |
| Code that reads the answer of the screen's tasks | the answer holds the part `detail` rendered again, or `issues` per field | read `cbr:saved` instead |

## 2026-12-22 — A date that is no longer allowed stops the checkout (3.8.471) 🟡

A cart can wait until a date in it lies outside its question's limits. Such a cart cannot be ordered until the date is changed,
unless the calendar question's setting `calendar_blocks_checkout` is No (Yes is the default, for existing questions too). Quotes
are not affected. See [the cart page](../customization/storefront/cart.md) and
[the event](../customization/com_configbox_events_and_observers.md).

| Your code | What happens now | Do |
|---|---|---|
| An overridden cart template `positions.php` | the checkout is refused as described, but the product line does not show the reason or the link to the question | load the part `lineissues` as the core template does |
| Code that sends carts to the checkout or places orders through ConfigBox's controllers or the storefront tools | can be refused because of a date | show the message; or set the question to No |
| Code that makes orders by a way of its own | not asked | call `ConfigboxCheckoutIssues::getForCart()` |
| Scripts that read the configurator's `#configurator-data` blob, or question records from the API | each question carries `calendar_blocks_checkout`, and since 3.8.436 `calendar_calc_min` and `calendar_calc_max` (with their `_display_value`) | nothing |

## 2026-12-22 — A question type that asks nothing: text with calculated values (3.8.437) 🟢

Available from CBX 4.1. The new question type `calculatedinfo` shows calculated values and takes no answer. Nothing changes
until a store uses it. See [Live figures in a question type of your own](../customization/com_configbox_custom_question_types.md#210-a-type-that-shows-live-figures-or-takes-no-answer).

| Your code | What happens now | Do |
|---|---|---|
| Scripts that read the configurator's `#configurator-data` blob, or question records from the API | each question carries more keys, whatever its type: `info_text`, `info_calculation_1` to `_5`, `info_unit_1` to `_5` and `info_unit_weight`, `info_decimals_1` to `_5` and `info_decimals_weight` (texts per language and the calculations' `_display_value` too) | nothing |
| Code that goes through all questions and expects each to take an answer | a question of this type never has one | skip those whose `takesSelection()` is false (`takesSelection` in the runtime API) |

## 2026-12-22 — Record ids are numbers on every key: joined columns and multiselect ids 🟡

The record's own numeric columns were cast already (`KenedoModel::castRecordValues()`), but two kinds of keys still came
out as the strings mysqli hands over. Both are cast now, in every `getRecord()`/`getRecords()` - so in the entity API
(`/cbx-api/v1/<entity>/{id}`, list rows, the MCP entity tools, webhook `resource`s) and in PHP alike:

1. **The columns a join carries over** (`joinedby_*`, and the keys a `joinAdditionalProps` entry names, like
   `part_pack_size`): each is cast the way its own model's read casts the column (new `KenedoProperty::getReadCast()` /
   `getSelectCasts()`). A question's `joinedby_page_id_to_pages_product_id` is `5`, not `"5"`; an answer's
   `joinedby_question_id_to_questions_page_id` and a city's `joinedby_county_id_to_counties_state_id` likewise; a decimal
   column is a float. Text stays text, a flag on a varchar column stays `"1"`/`"0"` (as on the parent's own read), every
   `*_display_value` stays a string, and NULL stays NULL.
2. **A multiselect's ids** (`product_list_ids`, `country_ids`, `customer_group_ids`, a zone's `countries`, a country's
   `zones`) are an array of numbers. `settings.active_languages` holds language tags and stays strings.

The read schemas, list-row schemas, OpenAPI document, PHP record stubs and `generated/js/records.d.ts` say the same.

| Your code | What happens now | Do |
|---|---|---|
| A client of the entity API or a webhook receiver that compares these ids with strings (`=== "5"`) | the comparison fails | compare numbers, or cast |
| A client generated from the OpenAPI document or the schemas | regenerated, the fields above become `integer`/`number` (`integer[]` for the multiselects) | regenerate |
| PHP customization that reads these keys strictly (`=== '5'`, `in_array($id, $record->country_ids, true)` with a string) | the strict comparison fails; loose ones (`==`, `in_array` without `true`) work as before | compare loosely or cast with `(int)` |
| `KenedoPropertyMultiselect::getAssignments()` | unchanged - still what the xref table holds | nothing |

## 2026-12-21 — The API description says what the entity API serves: nulls, choice types, rules, list rows 🟡

The entity API's answers (`/cbx-api/v1/<entity>` and `/{id}`) are **unchanged**. Their description was wrong in four ways
and is corrected: the read schemas under `generated/schemas/read`, the new list-row schemas under `generated/schemas/list`,
the OpenAPI document (`<Entity>Read`, `<Entity>ListRow`), the PHP record stubs and `generated/js/records.d.ts`.

1. **More fields can be null.** Fields from a side table (the cards, quantity, length, dimensions, stabiliser and cable
   outlet fields of a store's question types), optional translatables (`description`, `title_discount_1` …) and columns
   that hold NULL in old rows (`tax_name`, the custom-field labels of the settings, …) now say `string | null`. They always
   could arrive as null.
2. **Choice values have the type they arrive in.** A choice field on a text column (`enable_reviews`, `b2b_mode`,
   `desc_display_method`, `pm_regular_show_prices` …) was described as `enum: [0, 1, 2]` and serves `"2"`; it is now
   `enum: ["0", "1", "2"]` - plus `""` when the field is optional. A choice field on an int column keeps integer values.
   `chat-event.event_type` has no enum any more (other events are written too): its choices are `x-configbox-known-values`.
3. **A rule field is described as the authoring form** it is read in (`RuleAuthoring`, null, or `{raw, reason}`), no
   longer as a string.
4. **List rows have their own schema** (`<Entity>ListRow`, `schemas/list/<entity>.json`) with every listing column
   required. A row never had the full record's fields.

| Your code | What happens now | Do |
|---|---|---|
| A client generated from the OpenAPI document or the JSON schemas (TypeScript, Java, …) | regenerated, the fields above become nullable, choice fields string enums, rules an object type | handle `null`; compare choice values as strings (`=== "1"`), as the API always sent them |
| A client that validates answers against the schemas | answers that failed validation pass | nothing |
| Code that reads `generated/js/records.d.ts` or the record stubs with strict null checks | the same fields are `string \| null` / `?string` | handle `null` |
| A store's own property definitions | a side-table field (`storeExternally`) is described as nullable; a column with old NULL rows can say `'readNullable' => true` | regenerate (`configbox:generate-types`); see [the keys](../technical/com_configbox_property_definition_settings.md#17-readnullable-readtype-openchoices--what-a-read-serves-where-the-definition-alone-does-not-say) |

## 2026-12-21 — `order.created` is sent for every Commerce order, also straight from the cart 🟢

Until now only an order made from a quote sent the webhook `order.created`. An order placed straight from the cart - the
checkout on account or by an offline method, the checkout paid online, `cbx_shop_place_order` - sent none. Now every order
sends it once: at once when it is placed, or, paid online, when the payment is in (just before `order.paid`, the order
arrives paid and `confirmed`). `context.quoteId` is `null` for these orders. An order that waits for an approval is still
sent when it is approved. Orders already placed get no late event. See
[the event](../technical/reference/webhooks/orders-and-payments.md#order-created).

| Your code | What happens now | Do |
|---|---|---|
| A receiver that subscribes to `order.created` | gets cart orders too | expect `context.quoteId` to be `null` |
| A receiver that took cart orders from `order.paid`, or read new orders from the API, because `order.created` did not come | gets them twice: by `order.created` and its old way | drop the workaround, or skip orders it knows (the `resource.id`) |
| Code that sends `order.created` itself through `ConfigboxWebhookEvents::emit()` for cart orders | the receiver gets two | remove it; `ConfigboxWebhookEvents::orderCreated()` sends it once per order and request |
| Code that reads `agent_label` of an order made by `cbx_shop_place_order` right after `Commerce2FreezeService::freeze()` | it is set already (it was written after the freeze) | nothing |

## 2026-12-20 — Quotes and orders take the tax rate of the address's county or city 🟡

A Commerce document was taxed at the state's rate even where the county or city of its address had one. Now the most
specific place counts, found from the county chosen or the city typed. New addresses in the checkout have a field
**County** where the store has such rates. Orders already placed are unchanged. See
[Set up taxes](../admin-guide/commerce/set-up-taxes.md#county-and-city-rates).

| Your code | What happens now | Do |
|---|---|---|
| An overridden `commerce2checkout/newaddress.php` | works, without the field **County**: the typed city alone decides | take over `.commerce2-county-row` from the shipped part |
| An overridden `commerce2checkout/default.php` | works, but the counties are missing in the form | take over `data-counties` |
| Your own place for an address, by postal code for example | - | `onConfigboxFindAddressPlace` |

## 2026-12-20 — The cart leads straight to the checkout and the quote request; visitors need no account 🟡

With Commerce on the cart has **Checkout**, **Request a quote**, **Save cart for later** and **Sign in** of its own. The page
"Checkout & quotes" that asked which of the two is gone: `commerce2exit` shows the one way named by `for=checkout` or
`for=quote`. Visitors order and request quotes without signing in, and get an account on the way. A saved cart is a copy
and stays as saved. See [the cart's ways out](../customization/storefront/cart.md#the-ways-out).

| Your code | What happens now | Do |
|---|---|---|
| A link to `controller=commerce2exit` or `/cart/checkout-or-quote` | leads to the cart, or to the only way open | link to `ConfigboxStepAddresses::getExitLink($cartId, $way)` or `getCheckoutLink($cartId)` |
| Styles or scripts on `.button-commerce2-exit`, `.cart-buttons-commerce2-direct[data-exit-url]` | nothing matches | `.button-commerce2-checkout-direct`, `.button-commerce2-quote-direct` |
| An overridden `cart/commerce2buttons.php` with `$this->commerce2Direct`, `urlCommerce2Checkout`, `urlCommerce2Quote` or `urlCommerce2Exit` | works: the variables are still filled, with the two ways as the buttons of a buyer with nothing to choose. Sign in and a saved cart are missing where your part printed them itself | print `$this->waysOut`, or drop the override for the event `onConfigboxGetCartWaysOut` |
| An overridden `commerce2exit/self.php` | works, but a visitor has no fields for their details | print `$this->guestDetailsHtml` where `$this->isGuest` |
| Code that counts on a visitor signing in before an order or a quote | visitors order | set `$allowed` to false in `onConfigboxCommerceGuestAllowed` |
| Code that finds a saved cart by the live cart's id | the record's `cart_id` is the copy's | `ConfigboxSavedCarts`, `onConfigboxSavedCartLineCopied` for tables of your own |
| `onConfigBoxAfterSaveCart` with `$orderId` 0 | no longer fired where the cart could not be saved | nothing |

## 2026-12-20 — A store outside the EU: a VAT ID no longer exempts a delivery at home 🟢

`ConfigboxUserHelper::isVatFree()` exempted a customer with a VAT ID in the store's own country when that country was marked
**In EU VAT Area**, although the prices were shown with tax. Now the order says what the price says: tax is charged. A home
country marked **VAT free**, deliveries abroad, stores in the EU and orders already placed are unchanged. See
[Tax treatment](../technical/com_configbox_tax_treatment.md).

| Your code | What happens now | Do |
|---|---|---|
| Relies on `isVatFree()` being true for a customer with a VAT ID at home (store outside the EU) | false | nothing; mark the country **VAT free** if nobody there pays tax |
| Calls `ConfigboxTaxTreatment::legacyIsVatFree()` | unchanged, the old rule | ask `forCustomer()` |

## 2026-12-19 — Every form that sets a password checks the password rules 🟡

The registration, the company account request, the sales partner application, the security page and the change with a code by
e-mail use `ConfigboxPasswordRules`: at least 10 characters (or the host's own minimum when longer, 12 on a default Joomla),
a letter, a digit, not the e-mail address, not a common password. Passwords in use keep working. On Magento its own rule
counts, and Magento checks the rest when it makes the account.

| Your code | What happens now | Do |
|---|---|---|
| A script that posts to `user/registerUser` with a shorter password | 422 `REGISTRATION_INVALID`, issue `WEAK` on `password` | send one that meets the rules |
| An overridden `register.php`, `loginform.php`, `content.php` (accountsecurity), `companyaccount.php` or partner application | works; the hint at the field is missing | print `ConfigboxPasswordRules::getHint()` at the field |
| Own code that calls the platform's `passwordMeetsStandards()` | still there, no longer asked by these forms except on Magento | use `ConfigboxPasswordRules::getProblem()` |

## 2026-12-19 — An answer that could not be saved no longer reaches the cart unnoticed 🟢

A failed `makeSelection` is repeated once, then told on the question, and `configurator.prepareToFinish()` answers false until
the server has the answer. `cbSelectionRequestFailed` now fires for every question type, with the question's id and the
answer; `serverResponseReceived` no longer fires for an answer that names no question (a lost session). See
[Configurator questions, 4.5a](../technical/com_configbox_configurator_questions.md).

## 2026-12-19 — The entity API refuses values it cannot store 🟡

A picture's or file's name, a list of child records and (on a create) a value outside a field's fixed choices were
answered with success and dropped. Now the answer is a 422 that names the field. The same holds for the MCP tools
`cbx_create_entity` and `cbx_update_entity` and for code that calls `ConfigboxEntityApiHelper::create()` or `update()`.
See [Entity API](../technical/com_configbox_entity_api.md).

| Your code | What happens now | Do |
|---|---|---|
| A script that sends a picture's name, a list of child records or an unknown choice | 422 | leave the field out; upload the file, or store the child records through their own entity |
| A property type of your own that fills its column itself | still drops the value | override `getUnwritableReason()` with the reason |

## 2026-12-19 — A conversation's review is given up after three failed attempts (3.8.373) 🟡

Each review of a conversation is a paid AI request, and one that failed was sent again every hour without end. Now it is
tried three times with a growing pause and then given up; the journal shows which and why, with **Try again**. Every
conversation starts with 0 attempts after the update. See
[The analysis layers](../technical/com_configbox_chat_advisor.md#9-the-analysis-layers).

| Your code | What happens now | Do |
|---|---|---|
| An override of `adminchatconversation/lessons.php` or `adminchatconversations/default.php` | works, but shows neither the reason nor the filter | take over the new parts from core |
| Code that calls `ConfigboxChatAdvisorHelper::analyzeIdleConversations()` | leaves out reviews that wait after a failure or were given up | pass `true` as the fifth argument only when a person asked for the run |

Find hits: `grep -rln "analyzeIdleConversations\|cadv-lessons" data/customization`

## 2026-12-19 — The checkout asks for a required address field a saved address lacks 🟡

A required field of your own on the address (`addressForms` with `checkout`) was not asked for when a customer chose a
saved address from before the field. Now the checkout of a cart and of a quote asks for it below the address and places no
order without it. See [Extending stock models](../customization/com_configbox_extending_stock_models.md).

| Your code | What happens now | Do |
|---|---|---|
| An override of `commerce2checkout/savedaddresses.php`, with required address fields of your own | without the new part `addressmissing` nothing is asked for, as before | set `$this->addressesToComplete` and load `addressmissing` below each list, as core does |

Find hits: `find data/customization/templates/commerce2checkout -name savedaddresses.php`

## 2026-12-19 — ShapeDiver removed (3.8.372, engine 3.8.30) 🔴

ShapeDiver 3D visualisation is gone - hidden in the back office first (December 2026), now the code and the
data. Migration 3.8.372 sets every product whose visualisation was `shapediver` to `none` (the product ids
go to the upgrade log) and drops the columns `#__configbox_products.shapediver_model_data`,
`#__configbox_questions.is_shapediver_control`, `#__configbox_questions.shapediver_parameter_id` and
`#__configbox_answers.shapediver_choice_value`. A product's visualisation is `none` or `composite` now.

| Your code | What happens now | Do |
|---|---|---|
| Reads or writes the four columns (SQL, `$product->shapediver_model_data`, the entity API, the configurator's `#configurator-data` blob, a webhook consumer) | the column is gone: SQL fails, the property is empty, the API no longer returns it and refuses it as an unknown field (422); so does changing `visualization_type` to `shapediver`, while a product created with it gets an empty visualisation | drop the field |
| A property customization that put `shapediver` back into `visualization_type` or showed the ShapeDiver fields (the December 2026 docs example) | names a definition core no longer has; the ShapeDiver choice has nothing to render | remove it |
| Calls `ConfigboxShapediverHelper` or `ConfigboxAddonHelper::hasAddon('shapediver')` | the class is gone; the add-on is no longer one of the base licence's engine add-ons | remove the call |
| Imports a product package exported before 3.8.372 | the ShapeDiver fields in it are ignored; a product whose visualisation was `shapediver` keeps that value and shows no visualisation (its orders get the product picture) | pick none or composite on the product |
| Uses the property types `shapedivermodel`, `shapediverparameter`, `shapediverparametervalue`, `shapedivergeometry` | the types are gone | remove the property or give it a type of its own in `properties/` |
| Overrides `sdvisualization/default.php`, loads `configbox/shapediverV2` / `configbox/adminShapediverV2`, or styles `.view-sdvisualization` / `#sdv-container-canvas` | the view, the modules and the styles are gone | remove it |
| Reads `question.data('file')` / `'file-contents'` / `'file-url'` on an upload question | the upload script no longer keeps the file in the element's data (it was there for ShapeDiver) | read the selection's file record (`getFileUrl()` / the upload's selection) instead |
| Translates the `SHAPEDIVER_*` keys and the other ShapeDiver texts in `overrides.ini` | the keys are no longer asked for | remove them |

Find hits: `grep -rniE "shapediver|sdvisualization|file-contents" data/customization/`

## 2026-12-19 — The areas' head is one line; Log out moves to the Account tab 🟡

The customer area and the sales partner area show the title, the company beside it and **Configure a product** on one
line. The role, "Private customer" and "Sales partner" badges and "Signed in as ... Log out" left the head. See
[Customer area](../customization/storefront/customer-area.md#the-frame-on-every-tab).

| Your code | What happens now | Do |
|---|---|---|
| A copy of `commerce2customer/portal_head.php` or `commerce2partner/portal_head.php` | works as before, with its badge and its Log out on the same line; the Account tab then has a second Log out | start again from the new part, or override `commerce2customer/signed_in.php` with an empty one |
| A copy of `commerce2customer/default.php` or `commerce2partner/default.php` that calls `renderView('portal_head')` | has no Log out on a wide screen | add the two lines after the tab's part that render `signed_in` |
| Styles or scripts on `.c2p-portal-head .cb-signed-in`, `.c2p-portal-head .cb-sign-out` | nothing to find in the head | use `.c2p-area-signed-in` (Account tab), or the phone list's `.c2p-tabs-menu-sign-out` |
| Styles or scripts on `.c2p-portal-head .commerce2-company-own-role` | the class is on the role in "What you may order" of the Company tab | open `tab=company` |
| Scripts that read `.commerce2-customer-kind` | only there while a company account is requested ("Company account requested") | nothing, or ask for the company state class on the view's root (`.commerce2-company-state-<state>`) |
| Code that takes `ConfigboxCommerce2Partner::getProductListUrl()` returning `''` as "no partner list chosen" | it falls back to the shop's list for continue shopping (`continue_list_id`), so the partner area and a partner's order page lead there | ask `getAreaProductListId()` |

## 2026-12-19 — Customization audit: every part can be overridden, custom.css comes last, own address fields, mail and quote events 🟡

| Your code | What happens now | Do |
|---|---|---|
| Rules in `custom.css` with `!important` or a raised specificity, because a page's stylesheet came after it | `custom.css` is the last ConfigBox stylesheet on every page, also after a view came by XHR (Joomla, WordPress, Magento, standalone) | nothing; the workaround can go. A rule that lost until now wins: look at the sign-in, account, product list and configurator pages once |
| Files in `data/customization/templates/` for `adminapitokens/usage`, `invitations/list`, `agentactivity/entries` or `checkmenu`, the licence notices or the help panel's content, that had no effect | they are used | check that they are up to date, or remove them |
| A copy of `adminapitokens/default.php`, `adminapitoken/default.php` or `adminapitokens/usage.php` | the token just made is `$this->mintedToken` (it was the local variable `$mintedToken`), and the part is loaded with `renderPartOf()` | copy the new lines |
| A template of the product page that calls `$this->renderView('<part>')` | renders the part; it rendered the whole product page again, without end | nothing |
| Code that calls `getPropertyDefinitions()` to list fields | unchanged: core's fields only. Core's own lists (settings on the command line, the assistant's map of the back office, inherited values) now include the store's | use `getEffectivePropertyDefinitions()` |
| The classic quotation's PDF | loads your `custom.css` (the address missed a slash) | look at the PDF once, when your `custom.css` has rules for general elements |
| Subclasses or overrides of the quote mails (`ConfigboxQuotePricing::send($to, $subject, $html, $text)`) | `send($to, array $mail)`; the HTML comes from the view `commerce2quotemail` | override the templates, or use `onConfigboxCommerceBeforeQuoteMail` |
| Code that reads an order's or quote's address snapshot | it may hold one more key, `store_fields`, when the store has fields of its own on the address - also those only the staff may read | code that gives the address to customers, partners or other services takes it from `ConfigboxAddressStoreFields::getPublicSnapshot()` |
| A field of your own on the address (`model_property_customization/address.php`) | stays the back office's until it says `addressForms`; quotes and orders made from now on keep a copy of it, and do not print it | add `addressForms` to ask customers for it, `'onDocuments' => true` to print a staff field |
| A copy of `commerce2checkout/newaddress.php`, `commerce2customer/tab_addresses.php` or `commerce2partner/tab_customers.php` | keeps working, without own address fields | call `ConfigboxAddressStoreFields::renderFields()` as the stock templates do |

New, nothing to do: `onConfigboxCommerceBeforeQuoteMail`, `onConfigboxCommerceBeforeMail` and six quote events
([Events](../customization/com_configbox_events_and_observers.md)); `attachments` in `onConfigboxCommerceBeforeOrderMail`.

## 2026-12-18 — Answer layouts, answer prices as a surcharge, the price bar's switches (3.8.368) 🟢

New settings, all off or as before by default: a question's **How the answers are laid out** and **Lines shown**,
Settings › Configurator › **Answer prices**, **Price bar stays at the bottom of the screen**, **Second amount in the price bar**,
**View selections link on phones**, Settings › Storefront pages › the sort choices and **Order of the category
chips**, a product's **Gallery picture shape**, and an **Ordering** for the product lists. Nothing changes until a
store uses them. See [Configurator](../customization/storefront/configurator.md),
[Product page](../customization/storefront/product-page.md) and [Product list](../customization/storefront/product-list.md).

| Your code | What happens now | Do |
|---|---|---|
| A copy of `configuratorpage/pricebar.php` | goes on working and ignores the three new switches | to honour them, read `$this->priceBarSticky`, `$this->showBarSecondLine` and `$this->showSummaryLink` as the stock part does (`.cb-pricebar-inflow`, no `data-cb-obstruction` when not sticky) |
| A copy of `question/answer_pricing.php` with **Answer prices** set to surcharges | shows full prices on load; after a selection the script writes the surcharge text into its `.answer-price-<id>` | copy the stock part's surcharge branch (`$this->showSurcharges`) |
| A copy of `question_textarea/default.php` | keeps its fixed `rows="3"` | print `$this->rows` |
| A copy of `productmedia/default.php` | keeps 4:3 whatever the product says | print `$this->galleryCssClasses` on the `section` |
| Styles keyed on the `.question` wrapper's class list | every radio-button and picture question has one more class, `cb-answer-layout-<layout>` (`grid` by default) | nothing |
| Scripts that read the configurator's `#configurator-data` blob | each question carries two more keys, `answer_layout` and `textarea_rows` | nothing |
| Code that reads `getPricing()` | with surcharges on, each answer has `priceSurchargeText` and friends and each question `priceSurchargeLongest`; the figures are unchanged | nothing |

## 2026-12-18 — The remaining storefront pages follow the store's colour scheme; account page in parts; number fields 🟡

The sign-in page, the classic account page and its profile, and the dealer locator now follow the store's colour scheme
(Settings › Storefront) like the other storefront pages; the areas fold their head into the tab menu on a phone; the
account page is split into parts; a number field says when it gets text or a fraction. See
[Sign-in, classic account](../customization/storefront/classic-quotes-and-account.md#the-classic-account),
[Customer area](../customization/storefront/customer-area.md#the-frame-on-every-tab) and
[Pricing, approvals, dealer locator](../customization/storefront/more-commerce-pages.md).

| Your code | What happens now | Do |
|---|---|---|
| A copy of `user/default.php` (the classic account) | still works, but in the old markup without the new parts | start again from the new `default.php`, or override only the part you need: `account_address`, `account_orders`, `account_links`, `account_connections` |
| Styles for the account page's `table.table`, `.btn` buttons, `.account-billing-address` / `.account-delivery-address` blocks, the "Your Account" `h1` | the page uses `cb-card`, `.cb-account-table`, `cb-btn` / `cb-link` and `.cb-account-*` classes; `storefront.css` is loaded on every layout of `user` (it was sign-in and register only) | style the new classes, or the storefront tokens |
| Styles that set the dealer locator's colours through `--cb-locator-*` in `light-dark()` | the tokens are read from the storefront tokens now (`--cb-primary`, `--cb-text`, `--cb-surface`, `--cb-ground`, `--cb-border`); the store's scheme decides, not the host's | set the `--cb-locator-*` token on `.cb-locator-view` as before; it still wins |
| A copy of `commerce2customer/default.php` or `commerce2partner/default.php` | keeps its own head, which then stays on a phone; the Overview's phone button stays hidden | nothing, or call `$this->renderView('portal_head')` instead of the `header.c2p-portal-head` block |
| A copy of `commerce2partner/tabs.php` | works; its phone list has no Log out | add the `data-sign-out-*` attributes of the new `tabs.php` to the `nav` |
| A page title of your own set in a template (`setDocumentTitle`) on the areas, the locator, the account, the quote or order page | the view sets the browser title itself now (`$setsDocumentTitle`, `getDocumentTitleText()`), before the template runs, so a template's own call still wins | nothing |
| Scripts or tests that send `12.5` or text to a whole-number setting (`configbox:config:set`, the settings form) | refused with "The value for %s must be a whole number." / "… is not a number." (a decimal setting still takes `12.5`); text was stored as 0 before | send a whole number |
| Styles or scripts that expect reviews strictly newest first | the visitor's language comes first, then the others with a language badge (`.cb-review-language`); each group newest first | override `ConfigboxViewReviews::sortByLanguage()` for another order |
| Texts with "Rezension" in German overrides | the German pack says "Bewertung" throughout | adapt your `overrides.ini` if it quotes the old word |
| Scripts or tests that click `.button-commerce2-exit` in the cart of a signed-in buyer who is no sales partner or agent | that buyer's cart has `.button-commerce2-checkout-direct` ("Checkout", straight into the checkout) and `.button-commerce2-quote-direct` ("Request a quote", the exit page with `for=quote`, the quote request only); the exit button stays for guests, sales partners' and agents' people and beside the classic buttons; the exit page itself is unchanged under its address (`.cart-buttons-commerce2-direct[data-exit-url]`) | click the new buttons, or follow `data-exit-url` |
| Scripts that read the checkout's review (`[data-review="shipping"]`, `[data-review="billing"]`) | a saved address reads "Title · street, postal code city" (the country only where it is not the store's), from the card's `data-review-text`; it was the title only | compare with `toContain`, or read `data-review-text` |
| CSS that places Joomla's "back to top" (`.back-to-top-link`) or the advisor's button over the cart on a phone | below 768px the cart's phone bar keeps room at its end (`.cb-cart-phonebar .cb-pricebar-inner` padding) and the advisor's button stands in it; "back to top" is hidden while the bar shows; the product actions keep `--cbadv-actions-room` on a phone too | to have the button above the bar again, take the padding of the bar's row away in `custom.css` |
| Scripts, tests or overrides that fill or read the checkout's `#contact_email` | a signed-in person with an e-mail address gets no field: the shipping section says where the order e-mails go (`.commerce2-order-mails[data-order-mails-to]`; a sales partner ordering a customer's quote: to the partner, not the customer). Only an account without an address gets the field, and placing the order now checks it on the server and keeps it on the person (`#__cbx_party.email`); before, the posted value was ignored. In a partner's checkout of a customer's quote that names no address, the customer's default addresses are chosen first | read `data-order-mails-to`; fill `contact_email` only where the field exists |
| Scripts or tests that read the checkout's on-account sentence, the review's payment row or its trust line | `COMMERCE2_CHECKOUT_ON_ACCOUNT` reads "On account - you receive an invoice."; the review's payment row says "Choose in step 3" (`COMMERCE2_CHECKOUT_REVIEW_PAYMENT_NONE`, `data-review-none`) until a method is chosen instead of "—"; on account the review has no `.commerce2-trust-note` | read the new texts; an `overrides.ini` that quotes the old sentence keeps working |
| Scripts or tests that read the review's Ship to / Bill to rows or expect its trust line before a method is chosen | before an address is entered the rows say "Enter in step 1" / "Enter in step 2" (Bill to says step 1 while billed to the delivery address; `COMMERCE2_CHECKOUT_REVIEW_ADDRESS_NONE`, `data-review-none`) instead of "—"; `.commerce2-trust-note` carries `hidden` until a payment method is chosen | read the new texts; wait for a method before reading the trust line |
| Label texts in title case ("Email Address", "First Name", "Postal Code", "VAT Number" ...) | sentence case ("Email address", "First name" ...). The `KText` keys are the same, so `overrides.ini` entries still apply | nothing; tests that compare the exact English text adapt |

## 2026-12-18 — Order page follow-ups: Selections, the folded form, addresses, the Stripe API's HTTP 🟡

The back office says "Selections" for a line's selections, folds the order's record fields under "Edit the order", prints
e-mail addresses that break only before `@` and dots, and leaves unknown subdivision codes out of address lines. The Stripe
provider's API calls go through `Commerce2DelegatedHttp`. A Stripe return whose intent was cancelled leads to the checkout
with `payment=cancelled`. See [the back office's screens](../customization/com_configbox_back_office_documents.md#a-commerce-order-view-salesorder).

| Your code | What happens now | Do |
|---|---|---|
| A test or script reading the back-office line toggle "Your Selections" | says "Selections" (`BACKOFFICE_LINE_SELECTIONS`); the customer pages keep "Your Selections" | match the new text, or pass `heading` to `renderLineDetails()` |
| A copy of `selectionlist/line.php` | still prints "Your Selections" everywhere | print `$this->heading` |
| A copy of `salesorder/default.php` | still requires the form unfolded | call `$this->renderView('editform')`, or leave it if you want the fields open |
| A test or script filling the order's record fields | the fields are hidden until "Edit the order" is pressed (`.cb-form-fields-toggle`); the buttons stay in view | press the toggle first |
| Code reading `ConfigboxCountryHelper::getRegionLine()` for an unknown subdivision code | leaves the code out ("Frankreich", not "FR-33, Frankreich"); a known state is still named | nothing |
| Code reading the text of a fact in `getFactListHtml()` | an e-mail address comes in `<span class="cb-email">` pieces with `<wbr>` (the text is the same) | read the text, not the HTML |
| A Stripe return with a cancelled intent | ledger `cancelled`, the checkout says "You cancelled the payment." (`payment=cancelled`, was `failed`) | nothing |
| A test that arms `agentPaymentMock` for `api.stripe.com` | now also answers the Stripe provider's own API calls (Checkout Sessions, intents) | arm only what the test needs |

## 2026-12-18 — The back office's Commerce order page shows the order; the quote's Raised by moves into Dates (3.8.366) 🟡

The Commerce order page draws the order from its frozen rows in new parts `head`, `facts`, `payment`, `notes` and `lines`
before the record's form, and links quote and order both ways. Online payments that have not gone through (`P-`) get a page of
their own. Update 3.8.366 adds `cbx_order.ordered_on_account`. See
[the back office's screens](../customization/com_configbox_back_office_documents.md#a-commerce-order-view-salesorder).

| Your code | What happens now | Do |
|---|---|---|
| A copy of `salesorder/amounts.php` | still works; the stock part is no longer two cards but one `cb-doc-amounts cb-doc-summary` block inside the order's card, with `cb-order-partner-earnings` and `cb-order-taxes` | re-copy it if you want it to match the new card |
| A copy of `salesorder/default.php` | your page lacks the order's sections | add `$this->renderView('head')` … `renderView('lines')` as the stock template does |
| A copy of `quote/notes.php` | it still prints **Raised by** with `cb-quote-sales-partner`; the stock `facts` now prints it in the Dates box too (`cb-quote-raised-by`) | drop the block from your copy |
| Code or tests reading the partner box's Commission on a quote | shows the rate frozen with the quote, not the partner's current rate | nothing |
| Code reading the tax-treatment line of a document (`ConfigboxCommerceHelper::getTaxTreatmentHtml()`) | starts with "Tax treatment:" (key `TAX_TREATMENT_HEADING`) instead of "VAT:" | match the new text or the class |
| A script calling the classic orders' `update_status` with the order's current status | answers `changed: false` with a message and sends no e-mail | read `changed` |
| A test or script reading the back office's number cells (materials weights, payoff ratios, percentages, amounts) | in the reader's number format, `197,46 kg` in German | match the locale; CSV and machine output keep the dot |
| `KenedoPropertyPublished` filter labels | a property can name its two choices with `filterChoices` | nothing |

## 2026-12-18 — Your Selections on the quote and order pages 🟡

Each line of the Commerce 2 quote and order pages (customer area and partner area) shows its answers as one summary
line and **Your Selections**, a disclosure that opens every question with its answer by the product's pages, in the
reader's language, with the answer's price where it may show and the configuration code at the end (view
`selectionlist`, template `line` with the parts `line_summary` and `line_details`). "Show all 23 selections" is gone from
these two pages. See [Quote and order pages](../customization/storefront/quote-and-order.md#a-lines-selections).

| Your code | What happens now | Do |
|---|---|---|
| A copy of `commerce2quote/default.php` or `commerce2order/default.php` | stops with an error: it calls `ConfigboxSelectionList::fromLineConfigs()`, which is gone | replace the line's `.commerce2-line-code` block and the `renderList(...fromLineConfigs(...))` call with `<?php echo $this->getLineSelectionsHtml($line);?>` |
| Styles or scripts for `.cb-selections-toggle`, `.cb-selection-extra` or "Show fewer" on these two pages | not there any more (the back office's quote and the classic pages keep them) | use `.cb-line-selections-toggle` / `.cb-line-selections-panel`; the event `cbx:disclosure` |
| Styles for `.commerce2-line-code` under the line's title | printed only for a line without selections; otherwise the code is the last row of the list, `tr.cb-line-selections-code` | style that row |
| Styles that reach nested cells through `.commerce2-lines-table td` | the stock rules now use child combinators (`.commerce2-lines-table > tbody > tr > td`) so the selections' table keeps its own look; a rule of yours with the old selector also hits the selections' cells | narrow it the same way |

## 2026-12-18 — "Who is this for?", "Show more" in the areas, documents in the customer's language 🟡

The cart exit asks a sales partner's person "Who is this for?" (a customer or themselves) and shows only the chosen
part; the customer is chosen in one searchable select that applies at once. The quotes and orders lists of both areas
show 25 and "Show more" adds 25 (the partner area no longer stops at 200), and on a phone their filters fold behind one
"Filter" button. Quote and order documents are written in the customer's account language, whoever opens them. See
[Checkout and quotes](../customization/storefront/checkout-and-quotes.md), [Customer area](../customization/storefront/customer-area.md)
and [Partner area](../customization/storefront/partner-area.md).

| Your code | What happens now | Do |
|---|---|---|
| A copy of `commerce2exit/default.php` | goes on working, but shows both parts one under the other and never asks | render `whofor` when `$this->asksWhoFor`, as the stock template does |
| A copy of `commerce2customerpicker/default.php` | its select becomes a searchable Tom Select and choosing a customer sends the bind form at once (`configbox/commerce2exit`); the old "choose, then confirm" marking is gone | nothing; to keep the button, take the class `is-auto` off the form in your own script |
| A script or test that picks the exit's customer with `selectOption()` on the visible select and presses "Use this customer" | the select is hidden behind the Tom Select, the button hidden while the script runs | set the select's value and send its `change` event, or choose in the Tom Select; wait for the bound name (`.commerce2-exit-bound-name`) |
| A copy of `commerce2customer/list_paging.php` | `$this->paging` has `total`, `shown` and `urlMore` now; `page`, `pages`, `from`, `to`, `urlPrevious` stay filled for one page, `urlNext` is the "Show more" address | use `urlMore`; the stock part prints "Showing x of y" and "Show more" |
| Links to `…/quotes?page=3` in either area | show the first 75 (page × 25) | nothing; new links use `show=75` |
| Code that expected 20 rows a page in the customer area, or at most 200 in the partner area | 25 at first, then as many as "Show more" asked for (at most 1000 in one page) | nothing |
| Code that reads a quote or order PDF's language from the page | the document is in the customer's account language (when the store has it active); a customer without a shop account still gets the page's | nothing; `Commerce2QuoteDocument::inCustomerLanguage()` is the switch |
| Scripts that read the staff quote pricing page's amounts (`.cb-quote-pricing-line-total`, `-list-unit`, totals) | formatted with the currency ("€ 7,560.00"), and "Valid until" as a date of the reader's language | read the inputs' `value` (still raw) or the API |

## 2026-12-18 — The customer area and the partner area are split into parts 🟡

Every tab of both areas is a part of its own now, loaded with `renderView()`, and so are the lists, the filter bar and
the parts the two areas share. A store overrides one tab (`tab_quotes.php`) alone, and a copied `default.php` still
finds the parts it did not copy. The pages look the same. See [Customer area](../customization/storefront/customer-area.md#parts-and-what-they-read)
and [Partner area](../customization/storefront/partner-area.md#parts-and-what-they-read).

| Your code | What happens now | Do |
|---|---|---|
| A copy of `commerce2customer/tab_overview.php`, `tab_quotes.php` or `tab_orders.php` that requires `lists.php` and calls `$renderQuotes()`, `$renderOrders()`, `$renderFilters()`, `$renderPaging()`, `$renderEmpty()` | fatal error: `lists.php` is gone | `$this->renderView('list_quotes')`, `list_orders`, `list_paging`; for the filter bar set `$this->listTab` and `$this->listStatuses` and render `list_filters`; for an empty list set `$this->emptyClass` and `$this->emptyText` and render `list_empty` |
| A copy of `commerce2customer/default.php` | goes on working; it now renders each tab with `$this->renderView('tab_<tab>')` instead of a require with `is_file()` | nothing; a copy that keeps the require still finds only its own copied tabs |
| A copy of `commerce2customer/tab_company.php`, `tab_addresses.php`, `tab_overview.php` that requires `company_change.php`, `currency_card.php`, `currency_tile.php` or `timezone_card.php` | the require points into the customization folder: fatal error unless copied along | `$this->renderView('currency_card')` and so on; set `$this->changePart` (`button`, `status`, `dialog`) before rendering `company_change` |
| A copy of `commerce2customer/company_change.php` | reads `$this->changePart`, not a local `$changePart` | read `$this->changePart` |
| A copy of `commerce2partner/default.php` | goes on working as before, as long as it keeps its own closures; the stock template keeps only the states and the frame and renders `tab_<tab>.php` | for a change to one tab, drop the copy and override that tab's part |
| A copy of `commerce2partner/default.php` that used `$people` / `$this->people` | the view no longer sets `$people` (nothing in core read it) | `ConfigboxCommerce2Partner::getPeople((int) $this->partner->id)` |
| A copy of `approvals/adjust.php` | reads `$this->adjustItem` and `$this->adjustEntry`; the decision form sets both before each item | read the two properties instead of the locals `$item` and `$adjust` |
| A copy of `commerce2quote/default.php` | goes on working; the stock template renders `customerdialog` with `renderView()` | `$this->renderView('customerdialog')` instead of the require, so an override of the dialog alone is used |
| An override of `rfq/tracking_code.php` or `saveorder/tracking_code.php` | **printed now**, at the end of the page (before, the view rendered it and the page never printed it) | check that its code is what you want on the page |
| A script that waits on `cbx:view-ready` for the areas | fires a second time for the AI agents and Account tabs' content, with `detail.view` `agentaccess` or `accountsecurity` | filter by `detail.view` |

## 2026-12-18 — Stores on Commerce now send order e-mails; the account mail sends no password (3.8.365) 🟡

**Stores with Commerce (eval or live) now mail their customers and themselves about orders**: order received (at once,
also for invoice and open payments), payment received (when it comes later), shipped, cancelled - and the store a
new order and a payment received, to **Email Sales**. **On for new and existing stores**; each mail can be switched
off or given its own text in **Settings → Order e-mails**. Orders from before the update get no mails afterwards. See
[E-mails](../technical/com_configbox_emails.md#6-commerce-order-e-mails).

**The account mail has a link to choose the password.** When the shop makes an account (checkout, quote request, the
back office), the link opens the form for it (`controller=passwordsetup`, once, 7 days - setting
`password_setup_validity_days`).

| Your code | What happens now | Do |
|---|---|---|
| A store on Commerce that mails its customers itself (an observer on `onConfigboxCommerceOrderPlaced`, a webhook to a mail service) | the customer gets both mails | switch the order e-mails off in Settings → Order e-mails, or drop your own |
| A notification template (classic Notifications) that a Commerce store relied on | Commerce orders never fired them; nothing changes there | nothing |
| A copy of `emailcustomerregistration/default.php` that prints `$this->passwordClear` | prints "Choose it yourself at <link>" there (or how to get a password when the host makes it) - never the password, never a gap | take the stock template's button (`$this->passwordSetupUrl`) instead |
| Code calling `ConfigboxUserHelper::sendRegistrationEmail($user, $password)` | the password is ignored; the mail has the link | nothing |
| An override of the text `COMMERCE2_APPROVAL_MAIL_INTRO` | the approver's mail uses `COMMERCE2_APPROVAL_MAIL_INTRO_TOTAL` (the amount formatted in the quote's currency) | move your wording to the new key |
| Specs or tools that read the approval or agent mails' `body` | unchanged; the `html` now has a button and the link once more below it | nothing |
| A requester whose approver approved, or a customer whose AI agent's order the store accepted, when that made the order | gets the order mail (which names who approved and their note) instead of the approval's "is ordered" mail | nothing |

## 2026-12-18 — Back-office polish: quote filters, request cards, dashboard with Commerce on, agent activity filter 🟡

Several back-office screens were reworked. See [Back-office screens](../customization/com_configbox_back_office_screens.md).

| Your code | What happens now | Do |
|---|---|---|
| A copy of `quotes/filters.php`, or code/tests that open the quote filter panel (`details.cb-quote-filters`, `.cb-fold-summary`, `.cb-quote-filters-active`) | the panel is a plain `.card.cb-quote-filters` folded behind the list's Filters button (`KenedoView::$listFiltersHtml`); there is no `<details>`, no own head and no "n active" badge - the Filters button is marked `.cb-filters-toggle--in-use` instead | drop the `<details>`/`<summary>` from your copy; open the panel with `.cb-filters-toggle` |
| A copy of `quotes/default.php` | it rendered the filters part itself; the list template now does | remove the `renderView('filters')` from your copy, or the panel shows twice |
| A copy of `companies/default.php` | goes on working; the stock template renders the sales partner's card through the part `partnerrequest` | nothing; to change the card, override `companies/partnerrequest.php` |
| A copy of a request card (`companyrequest.php`, `agentrequest.php`, `machinerequest.php`, `changerequest.php`) or CSS/tests reading its layout | goes on working with the old layout; the stock cards have a `.cb-approval-head` and the sections `.cb-approval-told` / `.cb-approval-decide`, facts as `dl.cb-approval-facts`; a direct customer's "add to a company you have" and a partner's "create the company" fold away unless they are the likely way | nothing; take the new structure over if you want it |
| Code or tests that expect the dashboard's "Store at a glance" band (`.cb-dash-pulse`) or the classic Latest orders with Commerce on | with Commerce on (eval or live) neither shows - the band holds classic checkout figures, and Customers and Published products go with it; the territory map card (`.cb-dash-territories`) comes first where sales partners are on | read the figures from the Commerce panel; override `admindashboard/pulse.php` / `territories.php` to change the cards |
| A copy of `admindashboard/default.php` | goes on showing the band; the stock template renders it from the part `pulse` and the map from `territories` | take the two `renderView()` calls over |
| A copy of `salespartnermap/default.php` | goes on working; the stock template reads `$this->initialMode` for the pressed view and leaves the toolbar and table out with `$this->embedded` | nothing |
| Links or tests that use Agent activity's "For whom" filter with a person (`actor=u:<id>`) | still filter on that person; the filter is now "Company", searchable: the companies first, the customers without a company in a group of their own - a person who belongs to a company is chosen through their company | nothing |
| Tests that read the companies toolbar's "Add a company" | the button says "Add", like every list | match "Add" |
| CSS or tests on the Recommendations head (`.cbr-mode`, `.cbr-callouts`, `.cadv-band`, `.cadv-reconcile-bar`) | all inside one card, part `adminchatrecommendations/overview.php`; `[data-cadv-band]` is on the card, the class `.cadv-band` is gone | target `.cbr-overview` and the data attributes |
| Tests that read the companies' counts on the Account requests screen (`.cb-sales-partner-counts`), or the fragments `COMMERCE2_COMPANY_COUNT_*` / `COMMERCE2_PARTNER_COUNT_*` in `overrides.ini` | the requests screen shows only the declined requests, in `.cb-requests-declined-count` (absent while none); the companies line reads its words from `ConfigboxViewCompanies::getCountText()` with the whole-phrase keys `COMMERCE2_COUNT_*` (singular and plural), the old fragment keys are no longer read | read `.cb-requests-declined-count`; move overrides to the `COMMERCE2_COUNT_*` keys |

## 2026-12-18 — The AI advisor says a rule as a sentence; its operator keys are gone 🔴

The advisor's `availableWhen` (catalog block, `preview_selection`, the finder's `choiceNotes`) and the sentence that
replaces a half-said restriction are one finished sentence now ("IP66 is only available with Stainless steel 1.4301,
brushed or Stainless steel 1.4404 (Material) or with Solid door, … (Door)."), no longer "Material is … OR Door is …".
See [Language overrides](../customization/com_configbox_language_overrides.md#example-how-the-ai-advisor-words-a-rule).

| Your code | What happens now | Do |
|---|---|---|
| `overrides.ini` with `CHATADVISOR_RULE_IS`, `_IS_NOT`, `_IS_BELOW`, `_IS_OR_BELOW`, `_IS_OR_ABOVE`, `_IS_ABOVE`, `_AND`, `_OR`, `_NOT` or `_ONLY_IF` | ignored: the keys are no longer read | word the sentence with `CHATADVISOR_RULE_ONLY_WITH`, `_NOT_WITH`, `_ANSWER_OF`, `_WORD_OR`, `_OR_WITH`, `_AND_WITH`, `_OTHER_THAN`, `_BELOW`, `_UP_TO`, `_FROM`, `_ABOVE` |
| A prompt of your own (house rules) that quotes the "… OR …" form | the advisor gets the sentence | quote the sentence form, or nothing |

## 2026-12-18 — Save cart opens a dialog over the cart 🟡

"Save cart for later" in the cart no longer leads to the Save cart page: it opens the dialog "Save your cart" over the
cart (`configbox/saveorder`, rendered by `saveorder/getSaveDialog` from `views/saveorder/tmpl/dialog.php` and its
parts). The page stays for direct links and without JavaScript. See [Cart](../customization/storefront/cart.md#save-cart-in-a-dialog).

| Your code | What happens now | Do |
|---|---|---|
| A copy of `cart/cartbuttons.php` | its Save cart link goes on leading to the page; it does not open the dialog | give the link `data-cb-save-cart data-cart-id="<?php echo (int) $this->cart->id;?>"` (and `aria-haspopup="dialog"`), as the stock template does |
| A script that waits for the Save cart page after the cart's link was pressed (tracking, a test) | no page loads; the dialog opens and, once saved, says so in place | listen for the native event `cbCartSaved` (bubbles to `document`, `detail`: `cartId`, `accountUrl`) |
| A copy of `saveorder/default.php` | goes on working; the stock page now prints one lead line under the title with `$this->renderView('intro')` | add it if you want the line; override `saveorder/intro.php` to change it on the page and in the dialog at once |
| `configbox/customerformpage.submit()` called from a script of your own | resolves with the answer now (null when nothing was sent); a sixth argument `{onSuccess}` keeps the page in place instead of following `redirectUrl` | nothing, unless you want the answer |
| Code reading `saveorder/saveOrder`'s answer | `data` carries `cartId`, `loggedIn`, `signedInNow`, `csrfToken` and `refreshUrl` besides `redirectUrl` | nothing |

## 2026-12-18 — The Commerce checkout's steps have readable addresses 🟡

The cart exit, the checkout (also a quote's), the address form on the way and the payment page have addresses in the
visitor's language: `/en/cart/checkout-or-quote`, `/en/checkout`, `/en/checkout/quote/7`, `/en/checkout/addresses`,
`/en/checkout/payment/9` (German `/de/warenkorb/kasse-oder-angebot`, `/de/kasse`, …); the classic quote request
`/en/cart/request-quote`, its thank-you page `/en/cart/quote-requested/9` and saving the cart for later, `/en/cart/save`. See
[Addresses of the checkout's steps](../customization/storefront/step-addresses.md). Old addresses still work and lead on.

| Your code | What happens now | Do |
|---|---|---|
| A test, script or tracking rule (a funnel goal) that looks for `commerce2exit`, `commerce2checkout`, `task=bridge`, `quote_id=`, `view=rfq`, `rfqthankyou` or `view=saveorder` in the address bar or in `redirectUrl` of the quote request | the address bar shows the readable address (`/cart/checkout-or-quote`, `/checkout`, `/checkout/payment/9`, `/checkout/quote/7`) | match the new addresses, or the view's root class (`.commerce2-exit-view`, `.commerce2-checkout-view`, `.commerce2-payment-bridge-view`) |
| Code that reads `checkoutUrl` of the assistants' tools (MCP, agent access) or the approval mail's link for `quote_id=` | it is the quote's checkout's address, `/en/checkout/quote/7.html` | read the id from your own data, not from the link |
| A link of your own to the cart exit or the checkout (`controller=commerce2exit&cart_id=…`) | still works; built by the router it becomes the readable address, the cart's id only for another cart than the visitor's | build it with `ConfigboxStepAddresses::getExitLink()` / `getCheckoutLink()` |
| A store with Commerce (eval or live) whose menu item **Checkout** (`view=checkout`) was opened without an order | it showed "No order ID provided"; now it opens the Commerce checkout of the visitor's cart. A classic checkout names its order and stays classic | nothing; to keep the old behaviour override `ConfigboxControllerCheckout::display()` |
| Code of your own that calls `ConfigboxModelOrderrecord::orderBelongsToUser()` | it is false for an order that does not exist, an order without a user and a visitor without a user id | nothing |
| The partner and customer areas' save addresses (`act=save`, e.g. a customer form's post) | `save` is a translated word now: `/de/partner-area/…/speichern` and so on (it is the key of the save-cart step, `/de/warenkorb/speichern`); the English `save` is still read in every language | nothing, unless your code builds those addresses by hand: build them with `KLink::getRoute()` |
| A product or product list stored with the URL segment `kasse` (or the checkout's word in another language) | keeps its page; a new or changed segment with the word gets a number (`kasse-2`) | nothing |
| A copy of `commerce2checkout`'s view class that built `$base` from `Commerce2QuoteService::checkoutLink()` | that link is a `view=` link now; with `&task=` appended it still works, but its address is the component's | build task links with `controller=commerce2checkout&quote_id=` |

## 2026-12-17 — Classic orders: the tax is calculated on the line's whole quantity (3.8.358) 🟡

**New classic orders can differ by a cent or more from what the same cart gave before - more for articles that cost
cents.** The tax of an order line is now the tax of its whole quantity, rounded once, as the cart always calculated
it. Before, the order rounded the tax of one piece and multiplied: 10 x 49.90 at 19 % showed 593.81 in the cart and was
ordered and paid at 593.80; 1,000 x 0.037 was taxed 10.00 instead of 7.03. Now cart summary, order overview, order,
payment amount, invoice, quotation, order slip and e-mails agree to the cent, with and without Commerce, with net and
with gross prices.

**Existing orders and sent quotations keep their amounts**, also when a sent quotation is ordered later. Each order says
which rule it follows (`cbcheckout_order_records.tax_rounding`: `line` for new ones, NULL for older ones); the migration
adds the column and changes no data. A checkout that was open during the update takes the new rule as the customer
goes on. Stores that compare orders with their accounting should **note the date of the update**: that is where the
calculation changes.

| Your code | What happens now | Do |
|---|---|---|
| A report or an export that works out an order's tax as `tax of one piece × quantity` | off by the rounding for orders from the update on | tax of the line's net (`ConfigboxDiscountSplit::lineTax($net, $rate)`) when `ConfigboxOrderTaxRounding::isPerLine($orderRecord)`, else as before |
| Code reading the recurring amounts of an order position (`totalRecurringNet` / `Tax` / `Gross`) | for new orders they count the quantity, and the product's and every selection's recurring price (before: one piece, and the last selection replaced the sum) | do not multiply by the quantity yourself |
| A reader of the commerce API's or the webhooks' `checkout-order`: `positions[].priceNet`, `positions[].lineNet`, `totalNet` | `priceNet` is the price of one piece, `lineNet` the line, `totalNet` their sum. Before, the line's net stood in `priceNet` and was multiplied by the quantity again: ten at 49.90 were reported as 499.00 each and 4,990.00 in total. Orders with quantity 1 are unchanged | remove a correction of your own; correct what you stored for orders with a quantity over 1 |
| The dashboard's net order value | the same mistake, the same correction: lower than before where orders had quantities over 1 | nothing |
| Code calling `ConfigboxModelCart::getDiscountShares()` | returns `key => [net, tax]` instead of `key => net` | take the first entry |
| The runtime API's price of a configuration with a quantity (`price.total`, MCP too) | the line's tax, not the piece's times the quantity - what the cart shows | nothing |
| An override of `record/default.php`, `commerce2checkout/summary.php`, `commerce2quote`, `commerce2order`, `commerce2quotepdf/lines.php`, `cart/positions.php` or `blockcart` printing `(int) $position->quantity` | still works; the stock templates write "1,000" / "1.000" | `ConfigboxCurrencyHelper::getFormattedInteger($quantity)` |

## 2026-12-17 — Tax by state: product, delivery and payment fee use the same place, with and without a saved address 🟡

**Amounts change for customers in a state (county, city) with a tax rate of its own.** Placed orders and frozen quotes stay
as they are. Stores without state, county or city rates are not affected.

| Who | What happens now | Do |
|---|---|---|
| With Commerce on: a signed-in customer without a saved address, whose account names a state | product and quote / order lines are taxed at the state's rate. Before, the product took the country's rate and delivery on the same page the state's | nothing |
| With Commerce on: a customer whose address is in another state or country than their account | delivery and payment fees in the cart are taxed for the address, as the product. Before, for the account | nothing |
| Code reading a treatment from `Commerce2FreezeService::documentTreatment()` | `deliveryCountryId` and `deliveryStateId` are set without an address, too (`deliveryCountyId`, `deliveryCityId` from an account) | nothing |
| An override of `ConfigboxViewCart` calling `withoutTax()` | gone | `Commerce2FreezeService::feeFor($fee, $treatment)` |

## 2026-12-17 — Cart and checkouts, follow-ups: "Back to cart", Undo's focus, the phone bar's short label 🟡

| Your code | What happens now | Do |
|---|---|---|
| An override of `checkout/default.php` | the stock template has a "Back to cart" link above "Your address" (`a.cb-checkout-back`) | copy the link, inside `if ($this->canGoBackToCart)` |
| A script that sets `history.state.cbCartCheckout` to open the checkout | it opens on a reload and on Back / Forward only; after a click on a link to the cart the cart shows | `configbox/cart::openCheckout` |
| CSS or JS relying on `aria-invalid` on a cart line's quantity field | not set any more: the field has its valid quantity back; the message under it stays | select `.cb-cart-quantity-error:not(:empty)` |
| Text matching "Enter a quantity between 1 and N." (cart page, API `INVALID_QUANTITY`) | "Enter a whole number between 1 and N." | match on the code |
| A script relying on Undo having the focus after Remove | with the keyboard yes, with a pointer the message has it (`p.cb-cart-line-removed`, `tabindex="-1"`). The 5 s stand still while Undo has the focus or the pointer | - |
| An override of `cart/phonebar.php` | `$this->primaryExit['barLabel']` is the short label for the bar ("Checkout"); the stock template prints it and gives the full label as `aria-label`. A label that does not fit beside the total goes under it; the total never shrinks | print `barLabel` |
| CSS for `.commerce2-step-edit` relying on its hidden place | `display: none` until the section is done; where the title leaves no room Edit goes under it | - |

## 2026-12-18 — Prices on request close the classic cart too 🟢

With Commerce on trial and the classic cart buttons on, a customer whose quotes are priced on request (their sales
partner's *Pricing*, their group's *Prices in quotes* or the store's *Pricing of new quotes*) got "Add to cart" in the
configurator and "Buy as shown" on the product page, because the classic cart could still be saved. Now the classic cart
offers such a customer nothing, as it did for hidden prices: the configurator has "Add to a quote" only, the product page
"Ask for a quote as shown", and the classic checkout is closed (`ConfigboxBuyingOptions::needsStorePrice()` is true for
them). The same holds for a product that hides its price and a customer who may save carts.

| Your code | What happens now | Do |
|---|---|---|
| An observer of `onConfigBoxCartNeedsStorePrice` | is asked for such customers' carts with `true` | set `false` to give them the classic checkout back |

---

## 2026-12-18 — Magento: "Add to Cart" only for customers who may order, "Add to a quote" beside it 🟡

## 2026-12-18 — Site search: the hand-over to the host is a platform method; Magento's Catalog Search gets the documents 🟡

| Your code | What happens now | Do |
|---|---|---|
| A platform class of your own implementing `InterfaceKenedoPlatform` | the interface has `updateSearchIndex(array $productIds)`; `ConfigboxSearchIndexHelper::flushPendingUpdates()` calls it instead of naming Joomla and WordPress | implement it: hand the products to your host's search and return `true`, or return `NULL` where there is none |
| A search of your own fed from ConfigBox | there is an event for it now: `onConfigboxSearchIndexUpdate($productIds)`, after the host's search | register an observer for it and read the documents with `ConfigboxSearchIndexHelper::getDocument()` |
| A Magento store | after `setup:upgrade` the product attribute `cbx_search_text` exists, and Catalog Search finds CBX products by their questions, answers and descriptions | run `bin/magento configbox:search-index` once; Magento's indexer (cron) re-reads the products. Results show only products with Visibility "Search" or "Catalog, Search" |

---

## 2026-12-18 — Magento: "Add to Cart" only for customers who may order, "Add to a quote" under it 🟡

| | |
|---|---|
| **What changed** | On a CBX product's page Magento's quantity and **Add to Cart** show only to somebody whose CBX customer group has **Checkout** on (and who may order otherwise: prices that do not come on request, a partner company that may place orders, no reason of the store's own). Somebody who may request quotes gets **Add to a quote**, under Magento's **Add to Cart** or in its place; somebody who may do neither gets the sentence "Please contact us". Both are Magento layout block `cbx.product.buying` (template `Rovexo_Cbx::product/view/buying.phtml`), which a store can move with layout XML. Visitors count as the default customer group. Magento's cart refuses such a product for the others - product page, REST, GraphQL, reorder, a move from the wish list - and a cart that already holds one is not checked out. A product whose own **Show Prices** is off cannot be carted straight away: it is quoted. Plain Magento products are unchanged. |
| **Who is affected** | Magento stores whose customer groups have **Checkout** off, and themes that override `configbox-configurator.phtml`. |
| **What to do** | Check **Checkout** and **Quotation request** of every customer group, the default group first: it decides for visitors. A theme override of `configbox-configurator.phtml` needs no change: the buttons are not in it. To place or change them, see [Moving CBX's buttons on the product page](../platform/magento2/com_configbox_magento2_platform_guide.md#moving-cbxs-buttons-on-the-product-page). |

---

## 2026-12-17 — Small faults before the release 🟡

| Your code | What happens now | Do |
|---|---|---|
| A template or view that reads `$this->partyId` in the partner area, the customer area, the quotes, the addresses, or a quote or order page | it is 0 for somebody signed in who has not done anything in the shop yet: opening a page no longer makes their party, the first thing they save does | treat 0 as "has nothing yet". Code of your own that stores something for the person asks `ConfigboxCommerce2Party::resolveOrCreateCurrentParty()`, code that only shows something `getCurrentPartyId()` |
| A `custom.css` that sizes storefront fields under 16px, or reads `--cb-text-md` for them | on a touch screen (`pointer: coarse`) every field of the component's pages now writes at 16px at least, so iPhone Safari no longer zooms the page in on focus; a desktop is unchanged | set `--cb-field-font-size` instead of sizing the fields; a rule of your own that sizes a field uses `var(--cb-field-text)` (storefront design guide, section 4) |
| A copy of one of these templates whose form has no `method`: `accountsecurity/content.php`, `user/loginform.php`, `commerce2partner/quotedialog.php`, `commerce2payment/default.php`, `partnerlocator/default.php`, `chatadvisor/form.php`, `invitations/default.php`, `adminassistant/default.php` | it goes on working once the page's script is ready; a form without a method, sent before that, puts its fields into the address | add `method="post"` to the form. In the security page the password form also gets `action="<?php echo hsc($this->urlChangePassword);?>"` and `ConfigboxFormTokenHelper::getHiddenField()`, and the passkey button starts `disabled` (the script unlocks it) |
| A copy of `checkoutdelivery/default.php` or `checkoutpayment/default.php` | the script now compares the checked option with the option rendered `checked` and stores a difference when it starts and after a reload | keep `checked="checked"` on the option the order has, and the `#subview-delivery` / `#subview-payment` ids and `.option-control` on the inputs |
| `ConfigboxUserHelper::getSalutationDropdown()` in a template of your own | its first option is now "Please choose" with an empty value, nothing is preselected, and an empty salutation is stored as empty | where your store requires the salutation, the Customer Fields settings say so; mails greet through `ConfigboxUserHelper::getGreeting()` |
| A copy of `emailinvoice/default.php` or `emailcustomerregistration/default.php` | it greets "Dear  Lang" with two spaces when the salutation is empty | print the greeting with `ConfigboxUserHelper::getGreeting($key, $firstName, $lastName, $salutation)` |
| A copy of `user/register.php` | "Repeat Password" has no mark and an empty one passes until the comparison | give the field `data-required="1"` and `data-message-missing="<?php echo hsc(KText::_('REGISTER_PASSWORD_REPEAT_MISSING', 'Repeat the password.'));?>"` |
| CSS of your own for the dealer locator that sets colours for a light page | the locator is light and dark now, from `light-dark()` tokens | set the `--cb-locator-*` tokens instead (both schemes in one `light-dark()`), and `--cb-locator-accent` for the store's colour. `--cb-locator-danger` is gone (unused) |
| A test or script that reads the stage of a partner's deal in the back office's quote as "Name (key)" | it shows the name only | read the key from `data-stage-key` on `.cb-quote-deal` |
| A platform class of your own implementing `InterfaceKenedoPlatform` | the interface has `setUserLanguage($userId, $languageTag)` (the sample data stores a person's language with it) | implement it: `true` when changed, `false` when it already was that one, `NULL` where the platform keeps no language per account |
| Tests or scripts that look for the shared test accounts or the direct-customer company by their former names | the accounts and the company have ordinary names now (`docs/testing/accounts.md`) | find them by address, or take the name from the suite's list of accounts |

## 2026-12-17 — Customer webhooks: a developer reference, and the panel's help fold 🟡

The Webhooks panel of the AI agents tab (`agentaccess`) links to the new developer reference
(`/cbx-api/v1/docs/webhooks`, view `webhookdocs`, see
[The webhook reference](../customization/storefront/webhook-reference.md)). Its help fold shows the two complete
receivers of the reference instead of the short snippets, and names the header `X-CBX-Delivery`.

| Your code | What happens now | Do |
|---|---|---|
| `CWH_HELP_HEADERS_TEXT` in `overrides.ini` (four `%s`) | not used any more; the fold reads `CWH_HELP_HEADERS_ALL` (five `%s`: event, webhook, delivery, attempt, signature) | move your wording to `CWH_HELP_HEADERS_ALL` and add the third `%s` |
| An override of `agentaccess/content.php` | keeps working; the stock template now loads `webhooks` with `renderView('webhooks')` | override `agentaccess/webhooks.php` alone instead, if that is the part you changed |
| A file `agentaccess/webhooks.php` in your customization folder | was never loaded (`content.php` required the core file); now it is used | check it is current, or remove it; the stock part links to the reference with `.webhook-docs-link` and `$this->webhookDocsUrl` (empty while customer webhooks are off) |
| Code reading `filterDocument()`'s field lists | now the constants `ConfigboxApiRepresentation::PARTY_HIDDEN_FIELDS` and friends; the output is the same | read the constants |
| `CWH_PAUSED_OWNER` in `overrides.ini` | not used any more: a paused customer webhook now keeps its events (for 3 days, `CBX_CUSTOMER_WEBHOOK_HOLD_DAYS`) and the panel reads `CWH_PAUSED_OWNER_HELD` (one `%s`: the days); a delivery held longer is `expired` (`CWH_LOG_EXPIRED`) | move your wording to `CWH_PAUSED_OWNER_HELD` |
| `CWH_MAIL_PAUSED_BODY` in `overrides.ini` | not used any more; the auto-pause e-mail reads `CWH_MAIL_PAUSED_BODY_HELD`, which adds `{hold_days}` (events older than that are not sent) | move your wording to `CWH_MAIL_PAUSED_BODY_HELD` and say how long events are kept |
| Code or a receiver reading delivery `status` from `/v1/my/webhooks/{id}` | a new value `expired` (not sent, held longer than the hold days); a paused customer webhook gets deliveries made (held) instead of none | treat `expired` like `dead` |
| A receiver relying on `changes` being absent from `quote.deal_stage_changed` | a partner who sees `deal` now gets `changes` with `deal.stageId` and the other dotted fields | nothing, unless your receiver refused unknown keys |

---

## 2026-12-17 — Sales territories map: calmer partner colours 🟢

| Your code | What happens now | Do |
|---|---|---|
| Nothing of your own | the partners' colours are blues, greens, teals and violets instead of a full rainbow, ten instead of eight; shared ground is striped in slate instead of amber, its marks are grey instead of yellow | nothing |
| `custom.css` sets some of `--cbm-series-1` … `--cbm-series-8` | your values still win, now in the dark scheme too (the core sets the tokens with `:where()`); the ones you did not set have the new colours, and 9 and 10 exist | look at the mix, set the missing ones; `docs/customization/com_configbox_sales_territories_map.md` |
| `custom.css` styles `.cb-map-selected` | the class is still on the selected ground, its outline is drawn above the map by `.cb-map-selection-line` and `.cb-map-selection-edge` | style those, or set `--cbm-select` and `--cbm-select-edge` |
| `custom.css` relied on `--cbm-series-1` for the light scheme only | it applies to the dark scheme as well | add a `[data-bs-theme="dark"] .cb-partner-map` rule with the dark value |

---

## 2026-12-18 — Accepting a quote leads into the checkout 🟡

**Accept and check out** (the quote page, the quotes lists) no longer turns a quote straight into an
order: it opens the Commerce checkout for the quote (`controller=commerce2checkout&quote_id=…`) with the quote's lines and
prices fixed, its addresses chosen and its reference and cost centre carried over. Paying first, the order exists once
the payment went through, and only then is the quote converted (`converted_order_id`, the order's `origin_quote_id`, the
webhooks `quote.accepted` and `order.created`). Leaving the checkout leaves the quote open; it can be checked out again
until its validity date. On account (sales partners, company accounts allowed to) the order is made at once.
`cbx_shop_accept_quote` answers a customer who pays first with `ordered: false` and `checkoutUrl` (or
`payment.paymentUrl` with a method that pays online) instead of an order. **Approving** a quote above somebody's limit
makes the order only on account; where the person who asked pays first, it makes the quote approved and mails them the
link into its checkout, where they pay (no second approval; `cbx_shop_decide_approval` answers `ordered: false` with
`checkoutUrl`, the webhook `quote.approval_decided` has `orderId: null`). The **store's approval of an AI agent's
order** follows the same rule: on account it makes the order, for a customer who pays first it makes the quote
store-approved - the customer is mailed the checkout link, `cbx_shop_get_quote` carries `checkoutUrl`, and the agent's
or the customer's next accept is not held again (`ConfigboxAgentAccess::requesterChecksOut()`; the webhook
`quote.store_approval_decided` has `orderId: null`). A quote that names **no address** is taxed in its
checkout for the address chosen there - net prices and discount as quoted, only the tax follows. A shop that runs its own
checkout (Magento, WooCommerce), ACP/UCP and the API's accept stay as they were.
[Checkout & quotes](../customization/storefront/checkout-and-quotes.md#the-commerce-checkout).

| Your code | What happens now | Do |
|---|---|---|
| An override of `commerce2quote/default.php` that posts the accept form itself, or a script reading the accept answer | `acceptQuote` answers the page's XHR with `data.redirectUrl` (the checkout) and no `html`; the plain post redirects there | follow `data.redirectUrl`, as `commerce2quotepage.js` does |
| An observer on `onConfigboxCommerceBeforePlaceOrder` / `onConfigboxCommerceOrderOnAccount` that reads the cart | in the checkout of a quote `$spec->cartId` is 0 and `$spec->quoteId` set; `$cart` is null | read the quote (`$spec->quoteId`) where it matters |
| An integration calling `cbx_shop_accept_quote` and expecting an order | for a customer who pays first: `ordered: false` with `checkoutUrl` / `payment.paymentUrl` | hand the link to the customer, or pass an offline `payment_method_id` where the store allows it |
| A webhook consumer waiting for `quote.accepted` right after the customer pressed Accept | sent when the order exists, after the payment | nothing, unless it relied on the press itself |
| Code that reads the order id from `ConfigboxCommerce2Mandate::decide()` / `quote.approval_decided` | 0 / `null` on approval for somebody who pays first | send them to `Commerce2QuoteService::checkoutLink()`; the order follows the payment |
| Code that reads the order id from `ConfigboxAgentAccess::decideStoreApproval()` / `quote.store_approval_decided`, or the back office's "it is an order now" | 0 / `null` when the store approves for a customer who pays first | the customer (or their agent) checks the quote out; the order carries the store's note and decision then |
| Code that reads an address-less quote's tax onto its order | the order's tax is the chosen address's (`tax_treatment`, lines, tax rows, totals) | read the order, not the quote |

---

## 2026-12-18 — No order before an online payment; the Commerce checkout is one page 🔴

With a payment method that pays online (any provider whose `isOffline()` is false) the Commerce checkout makes no order
until the payment went through. **Pay** freezes the cart into a row of `#__cbx_order` that waits for its payment
(`awaiting_payment` = 1, a placeholder `order_number` `P-…`, the new column `checkout_state`; migration 3.8.359), hidden
from every list, count, mail, API and export; the cart stays open. The paid outcome (return, webhook, confirmation or a
status check) turns it into the order: next order number, `created_at` now, cart closed, mails and webhooks. Invoice and
bank transfer place the order at once, as before. The assistants' and API payments (MCP, ACP, UCP, agent pay links)
still create the order first. Sales partners, and company accounts of a customer group with the new **Company
accounts may order without paying first** (`order_on_account`, off by default), order on account: no payment method,
the order at once and unpaid (`ConfigboxBuyingOptions::ordersOnAccount()`, event `onConfigboxCommerceOrderOnAccount`).
The checkout itself is one page: all four sections open, one button at the end.
[Checkout & quotes](../customization/storefront/checkout-and-quotes.md#the-commerce-checkout).

| Your code | What happens now | Do |
|---|---|---|
| A query of your own over `#__cbx_order` (a report, an export, a count, a sum) | also sees rows that wait for their payment, which are not orders | add `ConfigboxCommerce2Provisional::sqlVisible('o')` (or `awaiting_payment = 0`) to its WHERE |
| An observer on `onAfterStoreRecord` for new orders (a mail, an ERP push) | fires for the waiting row too, with the `P-…` number, before anything was paid | listen to the new `onConfigboxCommerceOrderPlaced($orderId, $how)` instead, which fires once the order exists |
| A payment provider of your own whose `isOffline()` returns false | its orders wait for the paid outcome through `Commerce2PaymentService::applyOutcome()`, which promotes them; its cancel URL is now `commerce2payment&task=cancel` with a nonce, back to the checkout | report `paid` through `applyOutcome()` (as before); a provider that only learns the result by asking should implement `getPaymentStatus()`, which the checkout and the housekeeping use |
| An override of `commerce2checkout/default.php` | still renders, but without the new parts, the notice and the one button's words; its Continue/Edit buttons do nothing (the script no longer folds) | start again from the new `default.php` and override the part you need (`shipping`, `billing`, `payment`, `review`, `sectionhead`, `newaddress`, `notice`) |
| CSS or scripts for `.commerce2-step`, `[data-step]`, `.commerce2-step-head`, `-num`, `-title`, `-body`, `-edit`, `-summary`, `-continue`, `-message`, `.is-complete`, `.is-open` | gone | `.commerce2-section[data-section]` (shipping, billing, payment, review), `.commerce2-section-head`, `-title`, `-body`, `.commerce2-payment-message` |
| `$this->defaultAddressId` in an override of `savedaddresses.php` | still set, but the choice is `selectedShippingId` / `selectedBillingId` (after a cancelled payment those of that payment) | read the new ones |
| Language overrides of `COMMERCE2_CHECKOUT_CONTINUE`, `COMMERCE2_CHECKOUT_EDIT`, `COMMERCE2_CHECKOUT_SUMMARY_SAME_ADDRESS` | removed | drop them; new keys `COMMERCE2_CHECKOUT_PAY_AMOUNT`, `COMMERCE2_CHECKOUT_PAYING`, `COMMERCE2_CHECKOUT_TRUST_ONLINE`, `COMMERCE2_PAYMENT_CANCELLED_TITLE`, `COMMERCE2_PAYMENT_FAILED_TITLE`, `COMMERCE2_PAYMENT_YOUR_ORDER`, `COMMERCE2_PAYMENT_BACK_TO_CHECKOUT` |

## 2026-12-17 — The product advisor: one floating button in the store's corner (update 3.8.350) 🟡

| Your store or code | What happens now | Do |
|---|---|---|
| "Product advisor" in the price bar and in the cart's summary | gone; one button floats bottom right on every page with the advisor | choose another corner in **Corner of the product advisor** |
| A store with the product finder on | the product page has it too | nothing |
| A button of your own with the class `chatadvisor-toggle` | still opens the panel; the floating one is not shown while yours is visible | nothing |
| An override of `configuratorpage/pricebar.php` with `$this->showAdvisor`, or of `cart/default.php` with the advisor's button | `ConfigboxViewConfiguratorpage::$showAdvisor` is gone, so the button is too; the cart's `$showAdvisor` is there, its button keeps working and replaces the floating one | remove the block |
| `$advisorToggleRendered` on the configurator view; `ConfigboxViewChatadvisor::setToggleInPage()`, `hasToggleInPage()` | gone; the script sees whether the page has a button | remove the calls |
| A host page that renders the `chatadvisor` view and adds `chatadvisor.css` and the init call itself | the view brings both (`renderView()`, with a wrapper that carries the corner and the colour scheme) | remove yours |
| An override of `chatadvisor/default.php` | Bootstrap's `card`, `btn`, `form-control` and the Font Awesome icons are gone: `cb-btn`, `cb-field` and `ConfigboxStorefrontIconHelper`. The script no longer swaps icon classes on Expand and Move: Expand has both icons in the markup and the style sheet shows one; Move has one arrow that the style sheet mirrors | copy the stock template, or only the part you change: `toggle.php`, `header.php`, `form.php` |
| CSS on `.chatadvisor-*` | rewritten on the storefront's tokens; the round phone button is 48px. Bars are measured (`--cbadv-edge`), so an offset of your own for a bar is no longer needed | check your rules |
| CSS on `.cb-cart-advisor` or `.cb-pricebar .chatadvisor-toggle` | matches nothing | remove it |
| The language keys of the product finder's switch and its tooltip | new keys; the texts say "product list and product pages" | translate them again if you had changed them |
| A website page that is not CBX's | a small inline script there opens the advisor after a link from a conversation. Joomla's system plugin prints it | another host: print `ConfigboxChatAdvisorHelper::getPageScript(true)` |

---

## 2026-12-17 — Product lists have addresses of their own; every earlier address word redirects 🟡

A list has a **SEF Segment** (`label`, string type 19; migration 3.8.355 fills it from the title, on WordPress from the post's
name). The tabs above the cards are links to the lists' pages: `/products/workshop.html` instead of
`/products.html?cb_cat=12`. Old addresses redirect (301). An override of `productlist/default.php` keeps working; its tabs load the
page instead of switching in place until it has the new parts.

| Your code | What happens now | Do |
|---|---|---|
| A link or script with `cb_cat=<id>` | redirects to the list's address; with XHR, POST or `output_mode=view_only` it still answers with that category | link to `KLink::getRoute('index.php?option=com_configbox&view=productlist&list_id=<id>')` |
| An override of `productlist/default.php` | the tabs are a template part, `filter.php`; the head is a region (`data-cb-plist-region="head"`), the quick-edit buttons too (`edit`); the root has `data-cb-plist-host-parts` | copy the stock template again, to switch in place |
| CSS or scripts with `data-cb-plist-all` | gone; a tab that opens in place has `data-cb-plist-in-place` | select that, or `.cb-plist-filter` |
| `ConfigboxViewProductlist`: the current category in `getBrowsingUrl()` | a category is a list of its own: `$this->listId` is the category's, `$this->tabListId` the one whose row is shown, `$this->categoryId` is 0 on that one | compare `$this->listId` with `$this->tabListId` |
| A featured product, a manual order or a description on a category list | shown on its page (before, the main list's were) | check the lists |
| A layout file named `filter`, `notfound`, `reviews_modal` or `metadata` in `templates/productlist/` | a part of the page; no longer offered as a list's **Template** | name a template of your own otherwise |
| Saving a product whose SEF Segment another one has was refused (422 in the API) | it is saved with a number behind the word (`desk-2`); the form shows a message, the API answers with `notices`. Pages are refused as before | read `label` from the answer |
| `ConfigboxModelProducts::storeOldUrlSegments()`, `ConfigboxModelPages::storeOldUrlSegments()` | gone; `ConfigboxUrlSegmentHelper::keepFormerSegment()` runs where the segment is stored, whoever stores it | remove the override |
| CSS for `.cb-product-card-actions` below the price, or for `.cb-plist-sort` on one line | Buy stands at the left edge and Configure at the right (`justify-content: space-between`, one action alone left); the sort's label goes above its field where both do not fit | nothing, or set your own `justify-content` / `flex-wrap` |
| SQL on `#__configbox_oldlabels` that expects one row per record and language | one row per former word (unique key `word_of_record`, was `uniqe_strings`) | order by `created`, newest first |

New and free to use: the event `onConfigboxGetReservedAddressWords`, `KenedoModel::addStoreNotice()` (a message after a
successful save), `KenedoPlatform::p()->setCanonicalUrl()`, `isAddressWordTaken()`.

## 2026-12-17 — The (i) of an answer stands beside the name, a greyed-out tile is greyer 🟡

A text tile's (i) left the top-right corner: it stands beside the first line of the name, left of the check mark, at
24px (a 44px tap on touch screens). On picture tiles it is level with the check mark. A tile whose answer cannot be
chosen gets a surface of its own, its name, price and box at half and its picture grey. Nothing to do without CSS
of your own for these.

| Your code | What happens now | Do |
|---|---|---|
| CSS placing `.answer > .cb-answer-info` (`top`, `right`, 28px size) | one rule for all tiles from the tokens `--cb-info-size` and `--cb-info-inset`; a text tile's `top` comes from `--cb-info-line-middle`, which `configbox/tilelayout` sets | set the tokens on `.answer` instead; drop own `top`/`right` |
| CSS reserving room with `padding-right` on a tile with an (i) | gone: only the name's first line leaves the button's width free (a float in `.answer-title::before`); where the price stands beside the name `.cb-tile-text` has a `margin-right` | style the name, not the tile's padding |
| CSS for `.cb-tile:has(input:disabled)` | a background (`--cb-tile-disabled-surface`), name/price/box at `--cb-tile-disabled-opacity`, picture `--cb-tile-disabled-picture-opacity` (.35) and `--cb-tile-disabled-picture-filter` (grey) | tune the tokens |
| A notification element template of your own (`notifications/elements/*.html.php`) reading `$orderRecord->status` | it reads the NEW status (the one the mail is about); before, it read the one before the change, because the status is written after the mail is built. A sent quotation's mail shows prices now | compare with `$status` if you relied on the old value |

## 2026-12-17 — "Not available with your selection" stands in the answer's tile 🟡

The line under a question's tiles is gone; each greyed-out tile says so itself, below its name and price. Picture
tiles side by side have the short "Not available". Nothing to do without overrides of question templates.

| Your code | What happens now | Do |
|---|---|---|
| An override of `question_radiobuttons/default.php` or `question_images/default.php` | keeps its line under the tiles: it still renders `answers_note`, which is there for that only | in each tile render `answer_note` after `answer_pricing` and print `$this->getAnswerInputDescription()` on the `<input>`; drop `answers_note` |
| An override of `question_checkbox/default.php` | no line, as before | the same; the method takes the ids the input is described by already: `getAnswerInputDescription('question-error-<id>')` |
| An override of `question/answers_note.php` | has no effect in the stock templates | move it to `question/answer_note.php`, which is printed once per answer |
| CSS for `.cb-answers-note` | several in a question, inside `.cb-tile-text`, one line each; it always takes its place and is made visible with `visibility`. `.is-short` has the short form | style the text only |
| CSS for picture tiles side by side | the price stands at the bottom of the tile (`margin-top: auto`), above the line, so a row's prices line up | `margin-top: 0` on `.cb-tile-stacked .cb-tile-aside` for the old place |
| A question view of your own that puts narrow tiles side by side | the whole sentence | return `true` from `hasNarrowTiles()` for the short form |
| Texts | new key `ANSWERS_NOT_AVAILABLE_SHORT`; `ANSWERS_NOT_AVAILABLE_WITH_SELECTION` is shorter in nine languages | keep an override short: 31 letters fit two tiles in a row |

---

## 2026-12-17 — Everybody sees the buttons they can use; direct customers get "Add to a quote" 🔴

With Commerce on, everybody sees only the buttons that apply to them - by their customer group's "Enable
checkout" and "Enable Quotation Request", the pricing of their quotes, and for a sales partner "May place
orders". One helper decides everywhere: `ConfigboxBuyingOptions`. "Add to a quote" is there for direct
customers too, for quotes of their own.

**Visitors who are not signed in count as the default customer group.** Where that group has checkout or
quotation requests off, they see fewer buttons than before: no "Add to cart" and no "Buy", or no "Add to a
quote", or neither - then a sentence with a sign-in. Nothing to do where the default group may do both. Else
check it: Customer groups › the default group › Permissions.

| Your code | What happens now | Do |
|---|---|---|
| An override of `cart/commerce2buttons.php`, or code that expects `.button-commerce2-exit` in every cart | `$this->showCommerce2Exit` is false where the customer may neither order nor request a quote; `$this->commerce2ExitLabel` is "Checkout", "Request a quote" or "Checkout / request a quote" | print `$this->commerce2ExitLabel`; take nothing as always there |
| An override of `product/default.php` | the stock page says "Ask for a quote as shown" / "Ask for a quote" (keys `PRODUCT_PAGE_QUOTE_AS_SHOWN`, `PRODUCT_PAGE_QUOTE`) where the visitor may ask for quotes but not order (`$this->buyLeadsToQuote`); an override keeps saying "Buy as shown" | print the label by `$this->buyLeadsToQuote` |
| An override of `cart/cartbuttons.php` | the stock part prints `$this->blockedMessage` where no button is left; without it the customer reads no reason | add the notice `.cb-cart-blocked` |
| An override of `cart/summary.php` | where a product hides its price the stock part prints why there is no total (the new part `nototal.php`) | add `$this->renderView('nototal')` where `$this->noTotalSentence !== ''` |
| An override of `cart/default.php` | the heading "Summary" is there only while `$this->showSummaryHeading`; else the box is labelled "Cart actions" | take over both |
| An override of `cart/phonebar.php` or `cart/refresh.php` | the bar can hold `$this->noTotalSentence`; the answer after a quantity change carries the buttons and the bar too, and `cart.js` swaps them when their words change | copy the stock templates again |
| An override of `commerce2partner/quotedialog.php` | opens for direct customers as well: `$this->dialogAsksCustomer` is false, `$this->dialogAsksReference` true, and their quotes are told apart by `customer_reference`. Without the new part `quotedialog_reference.php` they cannot give a reference or a note | copy the stock template again |
| An override of `finishbuttons/default.php` | two new parts, `quotebutton.php` and `cartbutton.php`. A visitor without any button reads `$this->blockedMessage`; after a sign-in on the page the buttons of the person's own group come out of `<template class="cb-finish-after-sign-in">`, and the quote button takes its `data-alone-class` or `data-beside-class` | copy the stock template again |
| A script that keeps a reference to `.trigger-add-to-cart` or `.trigger-add-to-quote` | a sign-in on the page removes the one that does not apply, or brings one; the new native event `cbFinishButtonsUpdated` (bubbles to `document`) carries in `detail` what applies | look the button up when you need it |
| `ConfigboxCommerce2Partner::getConfiguratorFinishOptions()` | still there, and asks `ConfigboxBuyingOptions::forConfigurator()`; takes the product id | pass the product, so that its price switches count |
| A module class of your own extending or calling `Commerce2QuoteService::pickPricingMode()` | a third argument, the customer group, whose "Prices in quotes" stands between the company's and the store's | pass it |
| The language key `COMMERCE2_PARTNER_QUOTE_ONLY_PARTNERS` | gone; `QUOTE_NOT_AVAILABLE_USE_CART` | move an override of the text |

---

## 2026-12-17 — Hidden prices: no classic checkout, and the classic quotation waits for the store 🔴

A cart is ordered only at prices the customer was shown. It concerns customer groups with "Enable
price display in configurator and cart" off, and carts with a product whose "Show prices" is No. One check
decides: `ConfigboxBuyingOptions::needsStorePrice($cart)`.

**Check this if your store hides prices and takes orders all the same** (a shop for dealers with fixed terms,
samples without a price): the cart has no **Checkout** any more. Either show the prices, or take the old
behaviour back with the observer below. Accepted quotes, orders placed before, PunchOut and orders from the back
office are as they were; placed orders keep showing their prices.

| Your code | What happens now | Do |
|---|---|---|
| Links or scripts calling `cart/checkoutCart`, `view=checkout`, `checkout/placeOrder` for such a cart | refused with the reason; `isPermittedAction('checkoutOrder')` is false. Saved carts and checkouts that were open fall under it too | lead to the quote request |
| The classic quote request, **Commerce off** | the order record waits at status 14 "Quotation requested" (was 11) whatever the group's quotation switches say: no PDF, no download, no amount on the thank-you page, in the account or in the customer's mail. Set it to "Quotation sent" and the customer sees the price and can order from the account | watch for status 14; give it a notification to yourself. An observer on status 11 of `onConfigBoxSetStatus` runs when you send it |
| The classic quote request, **Commerce on trial** with the classic buttons | the cart offers Commerce's **Request a quote** only; `view=rfq` leads there, `rfq/processQuotationRequest` is refused | nothing |
| An override of `cart/summary.php` or `cart/cartbuttons.php` | a group without prices reads "Prices on request – you receive them with your quote." in `$this->noTotalSentence`; `$this->blockedMessage` is set with Commerce off as well | print both as the stock parts do |
| An override of `userorder/buttons.php` | `$this->urlCheckoutOrder` of such a sent quotation is the checkout page of its record, not the cart | print the url as it is |
| A notification element `order_overview` of your own | prints the prices also for a request that waits | ask `ConfigboxConfiguratorApiHelper::mayShowRecordPrices($orderRecord)`, as the stock element does |
| **You want the old behaviour** | - | an observer: `function onConfigBoxCartNeedsStorePrice(&$needsPrice, $cart) { $needsPrice = false; }`, for all carts or for some |

---

## 2026-12-17 — The name of a payment method is a text per language 🟡

`title` of the Commerce payment methods (`payment-provider`) is translatable (strings of type 142). The
update copies today's name into every active language, so a store looks as before until it translates it.

| Your code | What happens now | Do |
|---|---|---|
| SQL reading `#__cbx_payment_provider.title` | the column is a copy of the **main language's** name, written with every save | `ConfigboxModelPaymentProvider::getEnabledProviders()` gives the rows with the name in the reader's language in `title` |
| SQL or an import writing the column | shown only while the method has no text in `#__configbox_strings` (type 142) | store through the model with `title_en_GB`, `title_de_DE`, …; a plain `title` without them counts for all languages |
| API clients reading or writing `payment-provider` | `title_en_GB`, `title_de_DE`, … beside `title` | write the language's own field |

---

## 2026-12-17 — Hidden question prices take the page subtotals along; the classic quotation ends with its button 🟡

| Your code | What happens now | Do |
|---|---|---|
| A store with "Show question prices" off that relied on the subtotal per configurator page in the overview | not in the overview nor in `pricing.pages` / `pricing.tree.pages` of the makeSelection answer. Base price and totals stay | switch question prices on if the subtotals shall show |
| An override of `blockpricing/default.php` printing `$page[$this->priceKey]` | still prints it, as the view has the whole pricing | print it only while `$this->showQuestionPrices` |
| Links to `view=rfq`, `view=quotation&from_cart=1` or `&from_configurator=1`, or code posting `rfq/processQuotationRequest` | refused where the cart does not offer the classic buttons: Commerce live, or on trial with them switched off. `ConfigboxPermissionHelper::isPermittedAction('requestQuote')` says so. Quotations requested before stay available, saved carts stay as they are | lead to the cart exit (`controller=commerce2exit`) |

---

## 2026-12-17 — A calculation that is a price is not evaluated where prices are hidden 🟡

| Your code | What happens now | Do |
|---|---|---|
| A question type or script calling `server.getCalculationResult()` (task `configuratorpage/getCalculationResult`) for a calculation that is a question's or an answer's price, reads a price, or is used by price calculations only (a rate per square metre) | refused with 403 `PRICE_HIDDEN` where the product or the customer group hides question prices; the promise rejects with a sentence. Elsewhere, and for every other calculation (limits, weights, quantities, texts, calculations nothing uses), nothing changes | handle the rejection as any other failure. For a part of a price formula that is no price itself (an area), empty `$kinds` in an observer of `onConfigBoxGetCalculationPriceKinds` |

---

## 2026-12-17 — Payment follow-ups: Stripe's fields, the result pages, the address book, the cart with Commerce on, passkey names 🟡

| Your code | What happens now | Do |
|---|---|---|
| A script that calls `stripeElements.getFonts()` (`configbox/payments/stripeelements`) | the method is gone; Stripe gets `fonts: []` and a system font stack (`fontFamily`). Our font file was refused by the browser (CORS) on every page | hand your font over in `cbx:stripe-options` from a host that allows it - example in [checkout-and-quotes.md](../customization/storefront/checkout-and-quotes.md#technical-details) |
| A listener of `cbx:stripe-options` that sets `payment` from scratch | `event.detail.payment` now starts with `defaultValues.billingDetails` (the order's billing address) | add to it instead of replacing it |
| A script that reads the box `.commerce2-bridge-error` / `.cbx-onsite-message-error` for a declined card | a declined card (`card_error`) is said only at Stripe's field; the box stays closed. `commerce2payment`'s `showDeclined()` takes no argument and shows our texts | read Stripe's field, or listen for the element's `change` event |
| Overrides of `paymentresult` / `psp_connectors/banktransfer/result.php`, an `overrides.ini` with `THANK YOU FOR YOUR ORDER.` | the result page's heading is `PAYMENTS_RESULT_THANKS_TITLE` ("Thank you for your order", no full stop); the old key is still used by the Authorize.net SIM connector | move the override to the new key |
| An override of `paymentresult/transfer.php` | the core shows the IBAN in groups of four (`ConfigboxPaymentUrls::formatIban()`) and copies it without spaces (`ibanCompact()`); the amount is `cbdocprice()`; `$transferRow` takes a fourth argument, what is copied | do the same, or keep yours |
| CSS for `.payment-result-card` with its `max-width` | the result card spans the payment page's width; the card with the provider's form is as wide as the payment page's form column | adjust your rule |
| An override of `commerce2order/default.php` | the core prints the payment instructions through the part `payment` (instructions or the method's sentence, `$this->paymentNote`); a copied `default.php` keeps the old block and shows no sentence for the invoice | call `$this->renderView('payment')` there |
| Links to `view=commerce2addresses` / `controller=commerce2addresses` | a customer is sent to the customer area's Addresses tab (with `cart_id`: its form, and back to Checkout & quotes after saving). Only a sales partner's people still see the old page, on the way through Checkout & quotes. `task=save` is unchanged | link to `ConfigboxCommerce2CustomerArea::getAddAddressLink($cartId)` |
| An override of `commerce2exit/addressfields.php` or `referencefields.php` | the links carry `.commerce2-add-address-link`, the reference and the note `data-keep-typed` - without them the typing is lost on the way to the address book | add both |
| The cart with Commerce on | no classic delivery or payment method is named, preselected or added to the total, and the hint that they were preselected is gone: the Commerce checkout asks for the payment itself. The classic checkout's summary (eval mode with the classic buttons) is unchanged | nothing - a cart override that prints `$this->cart->payment` finds `null` there |
| An override of `commerce2customer/tab_addresses.php` | after saving, the tab is loaded with `address_saved` (and `address_added` for a new one) or `address_removed`; the core marks that card `.is-added` / `.is-saved` and puts `data-xhr-focus` on it (or on the list after a removal), and configbox/xhrforms scrolls to and focuses what carries it | print `$this->savedAddressId` / `savedAddressIsNew` / `addressRemoved` the same way |
| A script or listener that names a passkey, or reads its name | a passkey saved without a name is named "Passkey added on <date>" (`ACCOUNT_SECURITY_PASSKEY_DEFAULT_NAME`, in the customer's language) on every platform - on Joomla it was `PLG_SYSTEM_WEBAUTHN_LBL_DEFAULT_AUTHENTICATOR_LABEL`, on WordPress and Magento "Passkey". A name that is still an untranslated language key is listed as that default | nothing |

---

## 2026-12-17 — Product reviews are a section of the product page; the list's dialog is gone 🟡

The stars in the product list and under the product's name lead to the reviews at the end of the product's page. Reviews
show only where the product shows them (its **Enable Reviews**, else **Reviews for Products**).

| Your code | What happens now | Do |
|---|---|---|
| An override of `productlist` | the rating line is a plain link; `reviews_modal` renders nothing, `#reviews-modal` is gone. `$urlsReviewsPage` is the address of the reviews, '' where the product shows none | remove the call |
| An override of `product` | no rating line and no reviews | print `$this->ratingLine` under the title and `$this->reviews` as the last section |
| An override of `reviews` or `reviewform` | works; the answer stands in `.feedback-message`. It also appears at the end of the product page, where a page heading of its own (`<h1>`) is a second one | start from the new templates; `$this->isPartOfProductPage` says where it is |
| CSS for `.rating-star` with `.full-star`, `.half-star`, `.empty-star` (icon font) | the stars are SVG: `.cb-stars` > `.cb-star`, filled by the true fraction | the colour is the token `--cb-rating` |
| `view=reviews` of a product that shows no reviews | 404 | switch reviews on |
| A script that posts to `reviews/storeReview` and reads `feedback` | success is `data.stored` with `meta.feedback`; a refusal is 404, 422 (`validationIssues` per field), 429 or 500 - it used to say `success: true` even when nothing was saved. The rating has to be a whole number from 1 to 5 | use `server.request()`: `response.ok`, `messages`, `validationIssues` |
| `getStructuredData($productId)` | without ratings; on the configurator page search engines are no longer told of reviews that page does not show | pass `true` as the second argument where your page shows them |

New and free to use: the reviews and the form are made of parts that can be overridden alone, the review model can carry fields of
your own into the form and the list, and there are events before and after storing and for the notification mail. See *Customize the
reviews* in [the page's guide](../customization/storefront/product-page.md#customize-the-reviews).


---

## 2026-12-17 — Payment pages and the classic order page in the storefront design 🟡

The Commerce payment page (`commerce2payment`), the payment result page (`paymentresult`) and the classic order
page (`userorder`). Tasks, `data-*` attributes, `#commerce2-stripe-element`, `#commerce2-3ds-container`,
`#cbx-purchase-data` and the polling are the same. The payment page was styled by `commerce2-exit.css`; its rules are gone
from there.

| Your code | What happens now | Do |
|---|---|---|
| CSS for `.commerce2-payment-bridge-view` / `.commerce2-bridge-*`, `.payment-result-*`, `.view-userorder` | the pages load `storefront.css` and `payment.css` (`userorder.css`), use the `cb-*` components and follow the store's colour scheme | drop rules that only restyled the old pages; set `--cb-*` tokens |
| An override of `commerce2payment/default.php` | old markup without styles; the script expects `.cb-payment-message-title` / `-text` in the error box, `input[data-card]` fields and `texts` in the page's JSON | start again from the stock template |
| An override of `paymentresult/payments.php` or `default.php`, or `userorder/default.php` | keeps rendering, in the new styles | start again from the stock template |
| A connector's own `result.php` with `<div id="com_configbox" class="cb-content">` as wrapper | works, without the store's colour scheme | `<div <?php echo $this->getViewAttributes();?>>` |
| A payment client module of your own (`configbox/custom/...`) | `mount()` gets `hooks.texts` as well; nothing else changed | use them for labels and messages |
| An override of `commerce2exit/default.php` | keeps rendering; the stock template now loads `self`, `agent`, `cart`, `addressfields` and `referencefields` as parts | override the one part you changed instead |
| Code setting a provider's test line by the provider row's test mode | `isTestMode($settings)` of the provider decides it; the base class says no | override the method in your own provider |
| JS that pressed "Pay" right after the page loaded | the button is disabled until the form is ready | wait for `:not([disabled])` |

---

## 2026-12-17 — The customer form: labels above, messages under the fields, sign-in in the dialog 🟡

The address form of the classic checkout, the quotation request, Save cart, the account page and the back
office (`views/customerform`), and the registration, in the storefront's components (component diary 2026-12-17
"customer form", job SD-F1). Field names, ids, `.customer-field-<name>`, the state classes (`unused-field`,
`has-no-data`, `uses-*-instead`, `required-field`) and `configbox/customerform`'s functions are unchanged.

| Your code | What happens now | Do |
|---|---|---|
| An override of `customerform/address_fields.php` | still renders, without the new look: the stock template has `.customer-form-row`s from `address_rows.php` (one partial for billing and delivery), built with the view's `getTextFieldHtml()` / `getPhoneFieldHtml()` / `getFieldHtml()`. Messages reach it in `.invalid-feedback`; the check before sending reads `data-required` / `data-message-missing`, which an old override does not have, so there only the server checks | rebuild it from the stock template, adding your fields with those two methods |
| An override of `customerform/login.php` (`#show-login`, `.login-box`, `.recover-box`, `.change-password-box`, `.trigger-login`, `.trigger-recover-password`, `.trigger-request-verification-code`, `.trigger-change-password`, `.trigger-cancel-recovery`) | nothing handles those buttons any more: "Sign in" (`.trigger-customer-sign-in`) opens the store's sign-in card in a dialog (`configbox/loginModal`) - with the second step, passkeys and forgotten passwords, which the old box did not know - and the form loads again with the customer's address | delete the override, or put a `.trigger-customer-sign-in` button in it |
| CSS for `.view-customerform .form-floating`, `.form-control`, `.form-select`, the Bootstrap columns | on the storefront the fields are `.cb-label`, `.cb-field`, `.cb-error-text` (storefront.css), above each other in `.form-field`; only the back office still has Bootstrap's fields, with the label above | style the `--cb-*` tokens |
| CSS that sets `--cb-border` to change the fields' border | fields, searchable selects, steppers and the configurator's dropdowns take `--cb-field-border` (at least 3:1, light and dark), 1 px. Cards, lines and answer tiles keep `--cb-border` | set `--cb-field-border` too |
| A page of your own around the form | `customerform.validate()` is new: call it before sending; it marks what is missing and takes the focus there. `displayValidationIssues()` takes `field` and `fieldName` and focuses the first field itself | `if (!customerform.validate()) return;`, and drop your own focus line |
| Code or texts matching "Billing City is required." and its like (form answers, entity API, MCP) | the message says what to do: "Enter the city.", "Choose the country." (`CUSTOMER_FIELD_*`, `COMMERCE2_FIELD_*`). `field` still names the field. A state or county is no longer reported missing on top of a missing country or state above it, nor a city from the list without a county | match on `field` and the status, not the sentence |
| An override of `user/register.php` | keeps working without messages under the fields: the stock template has `.cb-form-field` boxes with `<id>_error` lines; `REGISTRATION_INVALID` now carries `validationIssues` for `email`, `password`, `passwordconf` | copy the stock template |
| An override of `user/editprofile.php` | keeps working; the stock template puts the form in a `.cb-card` with `.cb-btn`s, which show "Saving…" while the request runs (`is-busy`; was `processing`) | copy the stock template |
| An override of `partnerlocator/default.php` (the dealer locator) | still works, but its contact dialog keeps Bootstrap's look and says nothing under the fields. The fields are `.cb-form-field` / `.cb-field` with an `<id>_error` line (were `.cb-locator-input`, `.form-control`, `.cb-locator-issue[data-issue-for]`), the buttons `.cb-btn`. Ids, `.cb-dealer-contact-*`, `data-cb-track` and the events are unchanged | copy the dialog from the stock template |
| CSS for `.cb-locator-modal .form-control`, `.modal-header`, `.btn` and the like | the dialog has the storefront's look | style the `--cb-*` tokens |
| A dialog of your own moved to the end of `<body>` | has no Bootstrap and no storefront styles there, its `.btn-close` no icon: both apply inside `.cb-content` only. `configbox/dialogHost` is new and what every storefront dialog uses; `kenedo.getModalParent()` gives such a host on the storefront, too (was `<body>`) | `dialogHost.add(modalElement)`: puts it at the end of the page, in a `.cb-content` with the store's colour scheme |
| A field of your own on the customer (`model_property_customization/customers.php`) | a form or request without it keeps the stored value; it was emptied before. New: with `'customerForms' => array('checkout', …)` the form has the field itself, and the server checks it; a form that does not have it cannot change it | drop an override that only added the field, and set `customerForms`; set it to `false` for a field only the staff may change (`docs/customization/storefront/classic-checkout.md`, "Your own fields in the form") |
| PHP calling `ConfigboxCountryHelper::createStateSelect()` / `createCountySelect()` / `getCitySelect()`, `ConfigboxUserHelper::getSalutationDropdown()` or the time zone selects | one more, optional parameter at the end: `$attributes` for the `<select>` | nothing |

---

## 2026-12-17 — Back office: quotes, orders and the classic orders in one design 🟡

The quotes list, the quote and order views, the classic orders list and the classic order view were built
anew on the admin's own look (component diary 2026-12-17 "back-office quotes and orders", job SD-B1).

| Your code | What happens now | Do |
|---|---|---|
| A link to the quotes list with Kenedo filters (`filter_quote$status=…`, `filter_quote$customer_reference=…`) | the list has one filter panel; Kenedo's filter row shows only the filters of fields you added yourself, and those parameters do nothing for the quote's own fields | `ConfigboxQuotePricing::getListLink(array('status' => 'sent', 'partner' => $id, 'reference' => '…'))` (`qp_apply=1&qp[…]`); without filters it resets |
| `ConfigboxCommerce2Dashboard::getListLink()` | gone | `getQuotesLink()` / `getOrdersLink()` |
| An override of `quote/default.php` or `salesorder/default.php` | keeps rendering, in the old layout with bare decimals; the busy state of the quote's buttons comes from `configbox/quoteRecord` now, on the same classes | copy the stock template. New helpers: `ConfigboxCommerceHelper::getFactListHtml()`, `getAmountRowsHtml()`, `getTotalsRows()`, `getEarningsRows()`, `getTaxTreatmentHtml()` |
| CSS or scripts reading the quote's or order's amounts (`.cb-quote-line-list-price`, `.cb-quote-line-total`, `.cb-quote-totals`, `.cb-order-taxes`) as bare decimals | they are formatted with their currency; totals and earnings are tables (`table.cb-amounts`). `.cb-quote-unit-price` and its `data-list-price` stay bare decimals | read the API, or the input |
| The text `LINE_PRICES_BELOW_LIST_LINE` (six values, the currency its own) | replaced by `LINE_PRICES_BELOW_LIST_ITEM`: five values, every amount formatted with its currency | translate the new key if you had overridden the old one |
| An override of `adminorder/default.php` or `adminorder/materials.php` | keeps rendering, but its styles (`fieldset`, `table.cb-order-info`) are gone, and the status and invoice buttons show no spinner without a `<button>` holding a `.spinner-border` | copy the stock template; the facts are `$this->billingFacts`, `$this->shippingFacts`, `$this->otherFacts`, `$this->customFacts` |
| The order's materials were loaded by path, so they could not be overridden alone | `templates/adminorder/materials.php` in the customization folder replaces the Materials section of the classic order AND of Commerce › Orders | in it, use `$this->materialsOrderId` and `$this->materialsReadOnly` (true on a Commerce order) |
| An override of `salesorder/default.php` that includes `adminorder/tmpl/materials.php` by path | the part reads its order from the classic order's view and fails there | `echo $this->getMaterialsHtml();` |
| An override of `adminorders/default.php` | keeps working without the quick row; `$this->kindLinks`, `$this->hasActiveFilter` are new | copy the row and the one `.cb-filter--fields` block |
| Scripts calling `configbox/adminOrders` `initOrdersListOnce()` or `initOrderEach()` | gone, they were empty; `initOrdersListEach()` and `initOrderOnce()` stay | remove the call |
| The texts `QUOTE_FILTER_FROM_BOTH`, `QUOTE_FILTER_PRICING_BOTH` and "Search for Customer" | gone from the language packs: the pickers say "All", the field is labelled "Customer" | nothing, or drop your overrides |
| `ConfigboxModelOrders::getOrders()` / `getTotalRecords()` with a filters array | an optional `filter_kind` (`quotations`, `saved`, `orders`); without it nothing changes | nothing |
| CSS on `.cb-api-usage`'s folding (`.cb-api-usage-chevron`, `.cb-api-usage > summary`) | it is the admin's common folding card: `details.card.cb-fold > summary.cb-fold-summary > .cb-fold-chevron` | select those |
| A copy of `quote`, `salesorder`, `adminorder`, `adminorders` or `quotes` `/default.php` | still replaces the whole screen | override only the part you changed (`quote/prices.php`, `adminorder/status.php` …): `docs/customization/com_configbox_back_office_documents.md` |
| A copy of `company/default.php`, `companies/default.php` that requires a card or the summary by path | the cards read the request from `$this->request` now | `$this->request = $employee; $this->renderView($typeDefinition['card']);`, `$this->renderView('summary');` - or override the card alone |
| A customization's list that printed its own "nothing found" below an empty generated list | every generated list says it itself (`.cb-list-empty`, `KenedoViewHelper::getEmptyListHtml()`) | remove yours |

---

## 2026-12-17 — Magento: CBX's back office screens are in the admin's language 🟢

Until now they were always in the store's main language, whatever the admin had chosen for Magento's own screens.

| What | What changes | What to do |
|---|---|---|
| An admin whose *Interface Locale* differs from the store's main language | CBX's screens, product and customer names included, are in the admin's language, like Magento's. A language that is not active in CBX gives the store's main language; another country's version of an active one (de-AT when de-DE is active) gives that one | nothing; to keep the store's language, choose it under *Account Setting → Interface Locale* |
| `admin.css`: sizes in `rem` | all go through `--cbx-rem` now; same sizes on Joomla and WordPress, readable ones in Magento's admin | nothing |

## 2026-12-17 — The store's country on PDFs and mails is named in their language 🟢

| Your code | What happens now | Do |
|---|---|---|
| `ConfigboxCountryHelper::getCountryName($id)`, `$this->shopCountryName` in the PDF and e-mail templates | the name in the language of the page or document ("Österreich"), before always the store's name from the country table ("Austria") | nothing for display. Code that stores the name or compares with it: use the country's id or `getCountry2Code($id)` |

---

## 2026-12-17 — The price switches and the permissions hold everywhere 🟡

A product's "Show Prices" / "Show question prices" (regular and recurring, with the store's defaults) count
together with the customer group's "Enable price display" in the overview, the price bar, the product pages, the API,
the answers, the pages' own data, the cart and the customer's saved carts. A price the store hides is in no
payload. Stores that show prices see no difference.

| Your code | What happens now | Do |
|---|---|---|
| A store that set "Show question prices" to No only to shorten the overview | the prices beside the answers and per selection in the cart are gone as well; the totals stay. "Show Prices" off hides question prices too, whatever their own switch says | set "Show question prices" back to Yes if the answers shall name their prices |
| A question template printing `$answerPresentation->price` / `wasPrice` / `priceRecurring` / `wasPriceRecurring` | a hidden price is 0 there; `$this->showPricing` is true when the answers show a regular or a recurring price, `$this->showRegularPrices` / `$this->showRecurringPrices` say which | print the regular and the recurring part each under its own flag |
| Scripts reading prices from `#configurator-data`, the makeSelection answer (`pricing`) or the Magento price answer (`m2configurator/getPricing`) | hidden figures are missing; with no price to show at all `pricing` is missing and `cbPricingChange` does not fire. The containers (`total`, `pages`, `questions`, `answers`, `totalPlusExtras`) stay | do not expect a figure |
| An override of `cart/positions.php` asking `$this->displayPricing` per line | `$displayPricing` is about the cart's TOTAL and false as soon as one line hides its price, so such an override shows no line price in that cart | ask `$this->shownPrices[$position->id]` (`regular`, `recurring`, `questions`, `questionsRecurring`) per line |
| An override of `cart/summary.php` printing recurring totals on `$this->cart->usesRecurring` | still prints them where they are hidden | add `&& $this->displayRecurringPricing` |
| An override of `blockcart/default.php` | `$showPricing` is about the block's total, too | ask `$this->shownPrices[$positionid]` per line and `$this->showRecurringPricing` for the recurring total |
| An override of `blockcart/default.php` printing a line's price by `$position->{$this->totalKey}` | prints nothing, and never did: a line has no such total | use `$position->{$this->lineKey}` and `$position->{$this->lineKeyRecurring}` |
| An override of `record/default.php` relied on for the customer's order page | a cart that is saved, in checkout or waiting for its quotation is rendered with `record/withoutprices.php` where the customer may not see its prices; quotations and placed orders still use `default.php` | override `withoutprices.php` as well |
| An override of `user/default.php` printing each record's total | still prints it | ask `ConfigboxConfiguratorApiHelper::mayShowRecordPrices($orderRecord)` |
| Code posting to `rfq/processQuotationRequest` or `saveorder/saveOrder`, or linking to the two forms | refused where the cart's button is missing: the customer group's permission, the cart's status, or prices on request. Nothing is stored and no account is made; the forms lead back to the cart with the reason | link only where `ConfigboxPermissionHelper::isPermittedAction()` says so |
| Links to the classic checkout (`view=checkout&order_id=…`, `cart/checkoutCart`, `checkout/placeOrder`) | refused once Commerce is live, for a customer group without checkout and for a sales partner with "May place orders" off - `isPermittedAction('checkoutOrder')` answers for all of them. A record that was placed still opens for its payment | use the Commerce checkout |
| A sales partner with "May place orders" off ordering for itself through the cart exit or the Commerce checkout | refused (`ConfigboxCommerce2DirectOrder::getBlocker()`), as accepting a quote and the AI assistants' `place_order` did before | switch "May place orders" on, or let it request a quote |

---

## 2026-12-17 — "Add to a quote": rows, a searchable customer select; one look for radios and check boxes 🟡

| Your code | What happens now | Do |
|---|---|---|
| An override of `commerce2partner/quotedialog.php` using `$this->dialogCustomers`, `$this->dialogCustomerOptional` | both are gone: the customer part is a template of its own, `quotedialog_customer.php`, shown while `$this->dialogAsksCustomer`, with the select from `$this->dialogCustomerSelectHtml` | copy the stock templates again |
| `.form-check`, `.form-check-input`, `.commerce2-quote-dialog-spinner` in the dialog | each choice is a row, `label.cb-option.commerce2-quote-dialog-choice`; the button gets `is-busy` with its two labels | select the new classes |
| An override of `commerce2quote/customerdialog.php` reading `$this->customerChoices`, or the form's `data-customers` | gone: `$this->customerSelectHtml`, `$this->currentCustomer`; the details are on the option (`data-customer`) | copy the stock template again |
| CSS that styled the browser's or Bootstrap's radio buttons and check boxes in `.form-check`, `.cb-option`, `.cb-check` on a page with `storefront.css` (also `accent-color`) | they are drawn by `storefront.css`: border `--cb-text-muted`, the chosen one filled with `--cb-primary`. Switches stay Bootstrap's | change the tokens, or override the section "Radio buttons and check boxes" |
| A test or script filling `customer_phone` in the customer dialogs of the quote page and the partner area | the named input is hidden (`ConfigboxPhoneHelper::renderField()`) | type into `.cb-phone-number` |
| `.commerce2-quote-accept-total` below 1100 px | hidden, the items' table ends with the same total right above | nothing |
| The language keys `COMMERCE2_QUOTE_COPY_DONE`, `COMMERCE2_QUOTE_AMEND_DONE` | gone; `COMMERCE2_QUOTE_COPIED` and `COMMERCE2_QUOTE_AMENDING` (the quote number only) and, when an item is missing, `COMMERCE2_QUOTE_COPIED_COUNT` | move an override of the text to the new key |

New and free to use: `ConfigboxCustomerSelectHelper::getSelectHtml()` prints a select for a partner's customers that
`configbox/tomselect` makes searchable, on the server where there are more than 50.

---

## 2026-12-17 — Mails and store PDFs in the storefront's colours 🟡

Colours and type only; no template or placeholder changed.

| Your code | What happens now | Do |
|---|---|---|
| `ConfigboxMailHelper::ACCENT` was blue (`#1d4ed8`) | the storefront's default primary, `#0E5A5E`: mail buttons and links, the line under the logo, the bar beside a quoted message, and the line under the letterhead of every store PDF | an overridden `emailtemplate` or `pdfdocument` template keeps your colours; compare it with the stock one if both should match |
| Table headings and box labels of the quote, order and quotation PDFs were in capitals | as written | set `text-transform` in an override of `commerce2quotepdf/head.php` or `pdfdocument/styles.php` |

---

## 2026-12-17 — The classic quotation request, its thank-you page and Save cart in the storefront design 🟡

The views `rfq`, `rfqthankyou` and `saveorder` use `storefront.css` and the customer form's look of the checkout
(`checkout.css`). An override of their templates keeps working.

| Your code | What happens now | Do |
|---|---|---|
| `.trigger-request-quotation`, `.trigger-save-order` as links with `btn` | `<button>`s with `cb-btn`; while the request runs they have `is-busy` (before: `processing`) | select the new classes |
| A problem that belongs to no field opened a browser dialog | it stands above the buttons in `.cb-request-failure` | add that node to an overridden template, else the visitor sees nothing |
| `configbox/rfq`, `configbox/saveorder` sent the form themselves | both use `configbox/customerformpage` (`submit(button, view, controller, task, extraData)`); their entry points stayed | nothing |
| The e-mail variant of the thank-you page had the class `quotation-download` like the download one | `quotation-email` | select the new class |
| `.wrapper-buttons`, `.form-control` rules for `.view-rfq` in `general.css` | gone | nothing |

---

## 2026-12-17 — The customer area, partner area and approval pages in the storefront design 🔴

The views `commerce2customer`, `commerce2partner`, `commerce2company`, `agentaccess`, `accountsecurity`,
`quotepricing`, `approvals`, `invitation` and `commerce2unavailable` use the storefront's design system. An
override of one of their templates keeps working (every `data-*` attribute, `c2p-*` hook and form field is
unchanged), but its Bootstrap classes get no styling of the areas any more; copy the stock template again.

| Your code | What happens now | Do |
|---|---|---|
| CSS or scripts selecting `.btn…` inside `.commerce2-partner-view` | buttons are `cb-btn` with `cb-btn-primary` / `-outline` / `-danger` / `-sm`; actions in a table row and secondary actions are `cb-link` | select the new classes, or the button's own class (`.button-commerce2-…`), which stayed |
| `.form-control`, `.form-select`, `.form-label`, `.alert…` in these views | `.cb-field` (a short select stands in `<span class="cb-select">` with its icon), `.cb-label`, `.cb-notice` (`cb-notice-danger`) | select the new classes |
| `.c2p-badge-<status>` (`-open`, `-pending`, `-completed`, `-cancelled`, …) | gone; a badge is `cb-badge c2p-badge`, with `cb-badge-strong` for what needs the reader and `cb-badge-quiet` for what is over. The row keeps `status-<status>` / `data-status` | select the row |
| `commerce2-partner.css` defined light-only `--cb-*` colours of its own on `.commerce2-partner-view`, among them `--cb-surface-2`, `--cb-surface-3`, `--cb-success`, `--cb-warning`, `--cb-danger-soft`, `--cb-shadow-sm` | gone; the sheet uses the tokens of `storefront.css`, which these views load in front of it, in light and dark | set the tokens of `storefront.css`; replace the names that are gone |
| `.c2p-portal-head` held the title, the badge and the company in one line | `.c2p-portal-title` in it: the title with the badge beside it, `.c2p-portal-company` below | nothing, unless your CSS positioned them |
| The tables of colleagues and of quotes waiting for prices scrolled sideways on a phone | they are cards (`cb-line-cards`, each cell names itself with `data-label`) | add `data-label` to the cells of an overridden table |
| `.cb-invitation-spinner`, `.cb-invitation-submit-idle`, `.cb-invitation-submit-busy` | gone; the button gets `is-busy` and holds `cb-btn-label-idle` / `cb-btn-label-busy` | copy the stock template |
| `ConfigboxViewCommerce2quote::$statusLabels`, `ConfigboxViewQuotepricing::getStatusClass()` | gone | `ConfigboxStorefrontCommerceHelper::getQuoteState($quote, $partyId)` gives the label and the badge class |

What the **customer and the sales partner** read for a quote's status changed (texts only, the status values in
the database, the API and the webhooks are the same; the back office keeps its names):

| Status | Before | Now |
|---|---|---|
| `draft`, `sent` | Draft / Awaiting acceptance | "Ready to accept" where the reader can accept it now; "Open" where not (waiting for an approval, above the reader's own limit, a sales partner's own draft, a partner who may not order) |
| `converted` | Converted | Ordered |
| `declined` (by the store) | Declined | Declined by us |

The keys are `COMMERCE2_QUOTE_STATE_READY`, `_OPEN`, `_ORDERED` and `_DECLINED` (frontend, all 20 languages). The
status filter of both areas has one entry "Open" (`filter_status=draft`) for `draft` and `sent`;
`filter_status=sent` is no longer offered.

---

## 2026-12-17 — The quote page in the storefront design 🔴

The Commerce 2 quote page (`commerce2quote/default.php`, `customerdialog.php`) is rebuilt on the storefront's
design system (component diary 2026-12-17 "storefront design: quotes"). An override of either template keeps
rendering, but in the old look and without the page's new styling; copy the stock template again.

| Your code | What happens now | Do |
|---|---|---|
| An override of `commerce2quote/default.php` | the page loads `storefront.css` + `commerce2-quote.css`, no longer `commerce2-partner.css`; the old Bootstrap classes (`btn`, `form-control`, `c2p-*`) of your copy get no quote-page styling | copy the stock template; keep the `data-quote-part` / `data-quote-form` attributes and the `commerce2-save-state` / `commerce2-accept-control` nodes, `configbox/commerce2quotepage` relies on them |
| CSS selecting `.commerce2-quote-detail-view …` in `commerce2-partner.css` (or overriding it) | gone from that sheet; the page's rules live in `assets/css/commerce2-quote.css` on `--cb-*` tokens (light and dark) | move your overrides to the new class names below |
| `.commerce2-quote-topbar .btn`, `.commerce2-doc-buttons .btn` | the buttons are `cb-btn` (`cb-btn-primary` / `cb-btn-outline`); Back above the title is a text link `a.cb-link.button-commerce2-quote-back-top`, Back under the page a `cb-btn` | select `.cb-btn` |
| The layout: status, validity and the accept form in the facts bar / under the lines | three parts: `.commerce2-quote-offer` (lines, totals, earnings, deal), `.commerce2-quote-decision` (status panel, approval, accept) and `.commerce2-quote-details` (parties, addresses, notes). From 1100 px the decision stands beside the other two; below that they follow each other in this order, also in the document | nothing, unless your CSS positioned these blocks |
| Inputs `.form-control` on the page and in the customer dialog | `.cb-field`; labels `.cb-label`; the dialog's error summary `.cb-error-text` | select the new classes |
| The `c2p-spinner` spans in the earnings and dialog buttons | removed; a busy button gets `.is-busy` (spinner from `storefront.css`) | nothing |
| The inline `<script>` that marked Amend / Copy busy | moved into `configbox/commerce2quotepage` (forms with `commerce2-busy-form`) | keep the class on an overridden Amend / Copy form |
| `.commerce2-card*`, `.commerce2-lines-table`, `.commerce2-doc-buttons` rules in `commerce2-checkout.css` | moved to `storefront.css` ("Documents" section), shared by the order and the quote page | nothing |
| The order of the page's head: Back and the buttons, then `.commerce2-quote-head` | `.commerce2-quote-head` (title, badges) stands inside `.commerce2-quote-topbar`, between Back and the buttons; Amend is inside `.commerce2-quote-store-message` where the store wrote one | nothing, unless your CSS or script relied on the order |
| `.commerce2-accept-blocker` on a requested, declined or returned quote | gone there - the notice, the status or the store's message says it; an expired quote and one that cannot be ordered online keep it | nothing |
| An override of `commerce2quote/default.php` without `.commerce2-line-unit-price` | a line of more than one piece does not name its unit price ("€ 100.00 each", `RECORD_PRICE_EACH`); the selections are one comma-separated line without a template change | add the line under the title |
| `.commerce2-quote-reference`, `.commerce2-quote-cost-center` in the status panel | only while the reader cannot accept the quote; with the accept form on the page both stand in its fields | nothing |
| `.commerce2-btn-danger` (Decline) | `cb-btn-danger` of `storefront.css` | select the new class |
| A full-width `cb-btn-block` with one label only | keeps its spinner while busy (before: none); one with `cb-btn-label-busy` is unchanged | nothing |

---

## 2026-12-17 — The cart exit ("Checkout & quotes") in the storefront design 🟡

Component diary 2026-12-17 "cart exit in the storefront design". Form field names, tasks, form tokens and the
`button-commerce2-*` classes are the same.

| Your code | What happens now | Do |
|---|---|---|
| CSS for `.commerce2-exit-view` / `.commerce2-exit-*` | the page loads `storefront.css` and `commerce2-checkout.css`, uses the `cb-*` components and follows the store's colour scheme (`cb-scheme-*` on the wrapper). `commerce2-exit.css` no longer defines `--cb-*` tokens for this page | drop rules that only restyled the old page; set `--cb-*` tokens instead |
| CSS or JS taking `.commerce2-exit-self` / `.commerce2-exit-agent` for a card | they are the groups; the cards in them are `.commerce2-exit-card` (one to check out, one to request a quote) | select `.commerce2-exit-card` |
| An override of `commerce2exit/default.php` | it still posts, but has the old markup in the new styles, and shows prices' figures without the cart | start again from the stock template; new view variables `$blockedMessage`, `$boundCustomerName`, `$totalText`, `$linesHtml` |
| An override of `commerce2customerpicker/default.php` | `configbox/commerce2exit` expects `data-bound-customer-id` on the bind form and the fields' `<id>_error` lines | start again from the stock template |
| JS relying on a second form for "Create order for customer" | quote and order are one form; the pressed button sends `target_type` (`quote` / `order`), so the reference and the note reach the order too | read `target_type` from the button |
| An override of `commerce2checkout/summary.php` | keeps rendering; the lines are now in `summarylines.php`. `$showLineDetails` (or `line_details=1` on `commerce2checkout::summary()`) adds picture and selections - off in the checkout | `$this->renderView('summarylines')` if you want them |

---

## 2026-12-17 — Phone numbers: one field with the country code, one way of writing them 🟡

Every phone number is one text with its country code first, "+43 1 555 0116"; the form field shows the code
(a searchable list) and the number in one frame. Migration 3.8.335 rewrites what is stored. Reference:
[Phone numbers](../technical/com_configbox_phone_numbers.md). Columns, field names and API fields are the same.

| Your code | What happens now | Do |
|---|---|---|
| An override that prints its own `<input name="…phone…">` | still works: what is typed is put into the common form when it is saved, where it can be read | `echo ConfigboxPhoneHelper::renderField($name, $value, …)` for the new field |
| An override of `commerce2partner/default.php`, `commerce2customer/companyaccount.php`, `commerce2customer/company_change.php`, `customerform/address_rows.php` | keeps its plain phone input, which still works | take the phone field's lines from the stock template |
| A script or test that fills or reads the field by its `name` | the named input is hidden and has the whole number; setting it (`.value`, `.val()`) updates what is shown. The visible number input has the old `id` and no `name` | type into `#<id>`; read by `name` |
| Code comparing or parsing stored numbers ("0664/123 45 67") | they read "+43 664 123 45 67" after the migration. One without a country code got the code of the customer's country; the old text is kept for 90 days. With no country known it is as it was (the upgrade log has the counts) | `ConfigboxPhoneHelper::parse()` |
| A customization property for a phone number | unchanged | `'type' => 'phone'`, `'countryField' => '<country field>'` ([`phone`](../technical/property-types/phone.md)) |
| Your own look for the field | - | override `templates/phonefield/default.php` ([Customizing](../technical/com_configbox_phone_numbers.md#customizing)) |
| Code or an API client storing a company's `company_phone` (60 characters), a regional sales manager's `phone` (60) or the store's numbers (100) | a text longer than the column is refused with a message. `company_phone` is a `phone` property now, its number gets the company's country code | shorten it |
| `cbx_shop_save_address` | takes `phone` and `email` (they were dropped); the address list has `phone` | nothing |

Lands with it, for Magento:

| Your code | What happens now | Do |
|---|---|---|
| An override of the `m2configurator` view class | on Magento too, answers chosen before the questions are bound are kept: `prepareTemplateVars()` prints `ConfigboxViewConfiguratorpage::getEarlyEntriesJs()` into the product page | call `parent::prepareTemplateVars()` |
| A purchasing system (cXML) whose addresses carry a `<Phone>` | the number is kept with the address and reaches the Magento order; an address without one takes the order's or the customer's | nothing |

---

## 2026-12-17 — `addProductToCart` takes a POST with the form token 🟡

A product goes into the cart from a form of the shop, not from a link.

| Your code | What happens now | Do |
|---|---|---|
| A "Buy" link in a template override or your own markup (`href="…task=addProductToCart…"`) on the product list, product page or cart | works with JavaScript on: `configbox/cart` sends it as a POST. Without it the visitor gets "This can only be done with a button on the page. Nothing was changed." | use the stock `<form class="cb-buy-form" method="post" action="…">` with `ConfigboxFormTokenHelper::getHiddenField()` and a `<button type="submit">` |
| Such a link on any other page (an article, a module, a landing page, an e-mail) or opened from a bookmark | refused with that message | link to the product page or the configurator. On a ConfigBox view of your own, add `configbox/cart::initLinkTasks` to `getJsInitCallsOnce()` |
| `{linkbuy}` / `#linkbuy` in a product's long description, as `<a href="{linkbuy}">` | becomes a button with the link's text, classes and attributes; it looks like a text link where your classes say nothing else | CSS selecting `a` there: select your class |
| `{linkbuy}` anywhere else (an `onclick`, a form's `action`) | still the address; opening it is refused | write it as a link |
| The title and picture of a list product with neither a page nor a configurator | no link any more (it put the product in the cart); its Buy button does that. `$urlsProductLink` keeps the address for overrides | in an override: link only if `$this->hasProductLink($product)` |
| A script or API client posting to `cart/addProductToCart` without the form token | 403 `FORM_TOKEN_INVALID` | `server.request()` sends the token; API clients use `configuratorpage/startConfiguration` and `cart/finishConfiguration` |
| `ConfigboxChatAdvisorHelper::getCatalogIndex()`: `addToCartUrl` | gone | `buyable` |
| A chat panel of your own reading `uiCommands` | adding a product comes as `{command: 'buyProduct', productId}` instead of `openUrl` | `chatadvisor.buyProduct(productId)` |

---

## 2026-12-17 — An entered 0 % on a state, county or city is a tax rate (update 3.8.330) 🔴

Until now a 0 below the country was ignored and the broader rate applied. It is a rate now: the place is
tax-free for that tax class. An empty field means "no rate of its own". The update turns every 0 stored on a
state, county or city into an empty field, so **no place becomes tax-free by updating**; a country's 0 keeps
its meaning.

Delivery and payment fees and classic orders looked the rate up on their own and differed from the cart: they
did take a state's 0, and they **added** county and city rates to the state's. Every reader follows one rule
now - the most specific place's rate replaces the others.

| Your store or code | What happens now | Do |
|---|---|---|
| A state, county or city with a 0 entered on purpose | an empty field after the update - the broader rate applies, as it did for products before | enter 0 again |
| A state with a tax code but no rate, or a stored 0 | delivery and payment fees and new classic orders there were taxed 0 %; they get the country's or default rate now, like the products | enter 0 if that was intended |
| County or city rates entered as a share, to be added to the state's | the cart already took them alone; fees and new classic orders do too | enter the full rate (state + county + city) on the most specific place |
| Classic orders already placed | unchanged: they keep the rule they were placed with (`most_specific_wins` = 0 on `#__cbcheckout_order_tax_class_rates`) | nothing |
| Code reading `#__configbox_tax_class_rates.tax_rate` or `#__cbcheckout_order_tax_class_rates.tax_rate` | can be NULL: no rate of its own | skip NULL; better, call `ConfigboxPrices::getTaxRateForPlace()` |
| Code writing 0 into these columns for "no rate" | makes the place tax-free | write NULL, or no row |
| A state, county, city or country created through the entity API or MCP, which take no tax rates | no rate is stored (before: a 0 for every tax class - which made a new country tax-free) | nothing |
| `ConfigboxUserHelper::$taxRates` | gone | `ConfigboxPrices::findRateForPlace()` |

---

## 2026-12-17 — Magento: ConfigBox's own product list and product page are gone 🟡

| Your store or code | What happens now | Do |
|---|---|---|
| Magento: an address with `view=productlist` or `view=product` | Magento's "page not found" page. Magento's catalogue has those pages; the configurator is not affected | link to the Magento category or product |
| Magento: "Continue shopping" and "Configure a product" | lead to the shop's start page | nothing |
| Magento: the `url` of a product no Magento product sells (product feed, API, AI assistants) | its configurator instead of ConfigBox's product page; the shop's start page for one without configurator pages | nothing |
| A platform class of your own (`InterfaceKenedoPlatform`) | needs `hostOwnsProductPages()` | return `false` to keep ConfigBox's pages |
| Joomla, WordPress | unchanged | nothing |

---

## 2026-12-17 — The default product picture is a neutral box, as a PNG (update 3.8.331) 🟢

| Your store or code | What happens now | Do |
|---|---|---|
| A store showing the shipped crossed-out camera | shows the new picture; the setting names `default_prod_image.png`. The old file stays in `data/store/public/default_images/` | nothing |
| A store with a default picture of its own | unchanged | nothing |
| Code using `assets/images/default_prod_image.jpg` | the file is gone | `default_prod_image.png` (source beside it as `.svg`) |

---

## 2026-12-17 — Storefront settings: colour scheme, featured product, page size; the overview's cart button settings are gone 🟡

Four new settings (updates 3.8.326 and 3.8.327; component diary 2026-12-17 "storefront part C"). Every
default keeps what the store does today.

| Your code | What happens now | Do |
|---|---|---|
| Reads or writes `pm_regular_show_cart_button` / `pm_recurring_show_cart_button` (product or settings record, entity API, `CONFIGBOX_PM_…_SHOW_CART_BUTTON`) | the fields and their columns are gone - the overview has had no cart button of its own since the storefront design, so nothing read them. An API write naming one is refused as an unknown field; a product package that carries them imports as before | delete the lines |
| CSS that restates `--cb-*` tokens per `data-bs-theme` | the store can choose Light or Dark against the website: every storefront view then carries `cb-scheme-light` or `cb-scheme-dark` | restate the values for those classes too - [admin theming §6](../technical/com_configbox_admin_theming.md#6-the-storefronts-colour-scheme) |
| A script of yours that appends a dialog with its own `.cb-content` wrapper to `<body>` | it follows the website's scheme, not the store's choice | append it with `configbox/dialogHost::add(wrapper)` |
| Reads `ConfigboxViewProductlist::DEFAULT_PAGE_SIZE` | the constant is gone | `ConfigboxModelProductList::getPageSize()`, or the view's `$pageSize` |
| An override of `productlist/default.php` without the featured product's block | a list's **Featured product** is taken out of the cards and shown nowhere | copy the `cb-plist-featured` block from the stock template |
| A platform class of your own implementing `InterfaceKenedoPlatform` | `hasProductListPage($listId)` is new | implement it |

---

## 2026-12-17 — Configurator, third polish round: long names, early answers, the price bar 🟡

Component diary 2026-12-17 "configurator: German names and early clicks". Nothing to do for a store that
does not style the configurator or add a question type.

| Your code | What happens now | Do |
|---|---|---|
| A custom question type reading its fields' `input` / `change` events | it also gets the events of what the visitor chose or typed before its handlers were bound, dispatched again right after `.questions-init-done` (`configurator.replayEarlyEntries()`) | nothing - handle them as any other |
| Your own click handler on `.trigger-switch-page`, `.trigger-add-to-cart` or `.trigger-add-to-quote` | a click before the view has `.view-init-done` and `.questions-init-done` does not reach it; the control shows `.is-busy` and is clicked again once the page is ready (after ten seconds without the scripts its link is followed) | nothing |
| A question's `<input>`s meant to be filled in by the browser (autofill, Back) | they get `autocomplete="off"`, and after Back every field shows what the server sent | nothing |
| CSS or JS counting on `.is-stacked` only where a title takes a second line beside its price | also where a single word does not fit beside its price or check mark, priced or not, and where a title without a price takes two lines (a rule can set a price later) | nothing |
| CSS relying on answer names never breaking inside a word | a word is hyphenated (from twelve letters) or broken only where it is wider than a tile as wide as the question (`.cb-answers.is-hyphenated`), and in a check box's tile; the view carries `lang` | `hyphens: manual; overflow-wrap: normal` in your stylesheet to keep the old behaviour |
| CSS for `.cb-answers-note` as a line of its own under the tiles | it shares the line of the question's error (negative margin) and gives way to an error | style the text only |
| CSS counting on every text tile of a question keeping the (i)'s corner free when one of them has an (i) | only the tile with the (i) does | nothing |
| CSS for the price bar's buttons from 768 to 1199 px | less padding, a finish button at least 12 rem and as wide as its name (the busy label wraps inside); where the buttons have a row of their own the finish buttons fill it | restate your own padding |
| CSS placing things in a question by its spacing | heading, description, control and error line are 8 px apart (`.question { gap }`, was 14); the next heading follows 42 px below the control (was 56), error line included | restate `gap` on `.question`, `row-gap` on `.configurator-page-questions` |
| CSS for the stacked text tile's grid (`.cb-answers.is-stacked .cb-tile`, its title and check mark) | no grid any more: the check mark is centred at the right of every text tile, the name and price stack in `.cb-tile-text` beside it | style `.cb-tile-text` |
| CSS or JS counting on two or three text tiles in a row | a question with a word wider than its tile has one in a row (`.cb-answers.has-long-words`), picture tiles too | nothing |
| CSS for `.cb-product-card-picture img` with a `transform` of its own | it is scaled to 1.12 while a card with a link is hovered or has the keyboard focus (not with reduced motion, no hover on touch) | `transform: none` on the same selectors to switch it off |
| CSS selecting `.cb-summary` | its last rules are gone; the overview is `.cb-configurator-summary` | select that |
| A template or script checking `$a->pickerImageSrc` (or `pickerImageSrc` in the page's data) for `''` to tell a picture that loads later | it holds a blank picture (`data:image/…`) instead; an answer that shows greyed out has its real picture from the start | check `pickerPreloadAttributes` |

## 2026-12-17 — Cart, checkouts and order page, polish: Copy/Remove are POST forms, Undo, the checkout in the history, wording 🟡

Polish round on the cart, the classic checkout, the Commerce checkout and the order page (component diary
2026-12-17 "storefront cart and checkout polish", job SD-C3). Overrides of the templates below keep rendering;
these are the points where they fall behind.

| Your code | What happens now | Do |
|---|---|---|
| Copy / Remove in an override of `cart/positions.php` as links (`<a class="button-copy-product" href="…task=copyCartPosition…">`, `button-remove-product`) | with the page's script they still work (`configbox/cart` still takes such a link over). Without it they never did: both tasks are `GUARD_FORM` by the verb in their name, so a GET is refused (an XHR GET answers 405, a navigation is sent back with a message). The stock template has a `<form class="cb-line-action-form" method="post">` with the form token and a `<button type="submit">` - a form of its own, `display: contents` | render the form (`ConfigboxFormTokenHelper::getHiddenField()`), keep the `button-*` classes on the button |
| CSS or JS selecting `a.button-copy-product` / `a.button-remove-product` | they are `<button>`s now | select the class without the tag |
| A script that expects Remove to take the line away at once (`.cb-cart-line.is-removing`, a reload) | the line gives way to "<Product> removed. Undo" (`.cb-cart-line.is-removed` + `p.cb-cart-line-removed`); the removal is sent after 5 s, or before anything that reads the cart (a quantity, Checkout, Copy, a link out of the cart, leaving the page). GA's remove tracking still fires on the click, Undo or not | wait for the `removePosition` answer, not the click |
| Code calling `ConfigboxControllerCart::MAX_CART_QUANTITY` | gone. A cart line takes a whole number from 1 to its quantity question's maximum, else 99,999 (`ConfigboxCartQuantity::DEFAULT_MAX`; a line that already carries more keeps that as its maximum) - for the cart page, the runtime API, MCP and the advisor alike; out of range answers 400 `INVALID_QUANTITY` "Enter a quantity between 1 and N." | `ConfigboxCartQuantity::getMaximum($position)` |
| An override of `cart/positions.php` without the quantity box (`.cb-cart-quantity-box`, `p.cb-cart-quantity-error#cart-quantity-<id>-error`, `data-max` / `data-range-message` on the field) | a refused quantity still goes back to the stored one and nothing is sent, but the message has nowhere to show | copy the stepper block from the stock template |
| An override of `cart/default.php` / `emptycart.php` relying on `$showPageHeading` | gone: the cart always has its visible H1 (the menu item's page title, else "Cart"). The classic checkout makes the tab say "Checkout" and adds a history entry (Back: the cart, Forward: the checkout) | print `$this->pageHeading` in an `<h1>` |
| An override of `cart/default.php` without `phonebar.php` | no bottom bar on phones | `$this->renderView('phonebar')` after the layout when `$this->primaryExit` |
| The floating "Product advisor" button on the cart page | was in the summary card for a while; floating again since 2026-12-17 (entry above) | nothing |
| CSS or text matching the summary's hints ("The tax rate may change…", "This method is automatically chosen…", "Subtotal Products") | one hint under the total (`.cart-summary-hint`, inside `.commerce2-tax-basis` with Commerce); "Subtotal" | the new keys `CART_HINT_*`, `CART_SUBTOTAL` |
| An override of `record/default.php` (the order overview in the classic checkout, quotation PDF, e-mails, the admin and customer order views), or text matching it | "Item" (was "Position"), "2 × Title", "€ 100.00 each" (was "(Price per item …)"), the tax as a muted line "excl. 19 % tax" (no brackets); those notes (`.position-unit-price`, `.position-tax-rate`, `.delivery-tax`, `.payment-tax`) are `<div>`s now, so each has its own line in PDFs, e-mails and the admin too, "Subtotal" (was "Subtotal Products") | the `RECORD_*` keys; nothing if you do not match on the text |
| The order button's label | `TEXT_ORDER_BUTTON` is "Order and pay" / "Zahlungspflichtig bestellen" (was "Buy now" / "Jetzt kaufen") in the shipped packs; a store's own label still wins (language overrides). From 768 px the button sits right-aligned, as wide as its text, at least 240 px | nothing |
| The Commerce checkout's order button in German | `COMMERCE2_CHECKOUT_PLACE_ORDER` is "Zahlungspflichtig bestellen" (was "Bestellung aufgeben"); the other languages keep their text ("Place order") | nothing |
| An override of `commerce2checkout/default.php` | a done section folds to `p.commerce2-step-summary` lines and Edit is a disclosure (`aria-expanded`, `aria-controls="commerce2-step-body-N"`); each address field has its message line `#<prefix>_<field>_error` and `data-message-missing`; the e-mail `data-message-invalid`; the form's `data-text-address` / `data-text-email` are gone (`data-text-same-as-shipping` is new); `$urlBackToExit` is gone - "Back to cart" leads to the cart | copy the step head, the field blocks and the back link from the stock template |
| `COMMERCE2_CHECKOUT_PAYMENT_INVOICE`, or an override of `commerce2checkout/default.php` printing it in the review | the key is gone: the review's payment row is "—" until a method is chosen. Where the store offers none (`.commerce2-no-payment`) the payment section no longer passes as done | print `—` in `[data-review="payment"]` and give the notice `tabindex="-1"` |
| An override of `cart/summary.php` looping over `$commerce->taxesByRate` | those are the lines' taxes alone; with a paid delivery or payment method the rows do not add up to the payable amount. The stock template loops over `$this->commerceTaxRows` (the fees' tax included, per rate). For a customer who pays no VAT delivery and payment are net, in the total too | loop over `$this->commerceTaxRows` |
| The "Check out" exit on an eval store | labelled "New checkout (preview)" (`COMMERCE2_STORE_EXIT_PREVIEW`) where the classic exits show beside it | nothing |
| CSS for the order page's selections as a bulleted list | one muted comma-separated line (`.commerce2-line-config` in `storefront.css`, the quote page has the same); the folding is unchanged | style the line |

---

## 2026-12-17 — Product list and product page: "Buy" is a POST form; tab title, focus, small pictures 🟡

Second review round on the storefront's product list and product page (component diary 2026-12-17
"storefront design part B3"). Overrides of `productlist/default.php`, `product/default.php` and
`productmedia/default.php` keep working; these are the points where they fall behind.

| Your code | What happens now | Do |
|---|---|---|
| "Buy" / "Buy as shown" in an override of `productlist/default.php` or `product/default.php` as a link (`<a class="link-buy" href="…task=addProductToCart…">`) | still works where JavaScript is on: `configbox/cart` sends such a link (a plain GET is refused, see "Buying by plain link is closed"). The stock templates now render a POST form instead - something that changes the cart is not a link | copy the stock `<form class="cb-buy-form" method="post" action="…">` with `ConfigboxFormTokenHelper::getHiddenField()` and a `<button type="submit" class="… link-buy">`; `configbox/cart` sends any form whose action names `task=addProductToCart`, and without JavaScript the task redirects (to the cart, or the configurator when a choice is missing) instead of answering JSON |
| CSS or JS selecting `a.link-buy` / `a.cb-product-card-buy` | the stock Buy is a `<button>` inside `form.cb-buy-form` (`display: contents`, so the button lays out as before) | select `.link-buy` without the tag |
| GA Enhanced Ecommerce's add-to-cart tracking on a Buy button | after the hit it submits the button's form (before: followed its `href`) | nothing |
| An override of `productlist/default.php` without `data-cb-plist-title` on the `[data-cb-plist]` root | the browser tab keeps the server's title when the filter changes in place (the server titles a filtered list "<Category> - <list>" either way) | add `data-cb-plist-title="<?php echo hsc($this->documentTitle);?>"` |
| CSS giving `.cb-product-card` a border, or reading its box as the picture's | the card has a 2 px border in `--cb-border` that turns `--cb-text-muted` on hover (as a tile); the picture sits inside it | take the card's border into account |
| A script counting on every small picture being in the tab order (`.cb-gallery-thumb`, `.cb-gallery-dialog-thumb`) | one tab stop per row: the current picture `tabindex="0"`, the others `-1`; the arrow keys move along the row | arrow keys |
| CSS for `.cb-gallery-dialog-image` as a box filling the stage (`object-fit: contain`) | the picture's own box, centred in the stage, as large as it allows, rounded; on a phone the stage sits under the title instead of the middle of the screen | style the stage, or the picture as a picture |

## 2026-12-17 — Storefront polish, second round: the colour picker's hex field, sentence-case labels 🟡

Second polish round on the configurator storefront (component diary 2026-12-17 "storefront design part A
polish 2"). Nothing to do for a store that does not override the colour picker's template or call the
texts below.

| Your code | What happens now | Do |
|---|---|---|
| An override of `question_colorpicker/tmpl/default.php` | a hex field left (or Enter) with something that is not a colour is refused: nothing is sent, the question shows the field's `data-hex-error` text and the field is `aria-invalid`. Without the attribute the field takes the stored colour back instead | add `data-hex-error="<?php echo hsc(KText::_('COLORPICKER_HEX_ERROR', 'Enter a colour like #0E5A5E.'));?>"` to `.color-picker-hex`, as the stock template does |
| `KText::_('Change Color')` / `KText::_('Change Date')` in an override | the stock templates say `'Change colour'` / `'Change date'`; the packs' key `CHANGE COLOR` is now `CHANGE COLOUR` (`CHANGE DATE` is unchanged), so `'Change Color'` prints English in every language | use `'Change colour'` |

---

## 2026-12-16 — Storefront polish: light by default, the quote button on a phone's last step, RAL names 🟡

Follow-up round to the storefront design below (component diary 2026-12-16 "storefront design part A
polish"). Nothing to do for a store that does not override the configurator's templates or style it.

| Your code | What happens now | Do |
|---|---|---|
| A host page without `data-bs-theme` relied on the storefront following the visitor's dark system setting | the storefront renders **light** when the host declares no scheme; an explicit `data-bs-theme` on `<html>` or an ancestor is followed as before | stamp `data-bs-theme` from your theme's own switch, or put the class `cb-scheme-auto` on `<body>` (or the view) to follow the system setting - [admin theming §6](../technical/com_configbox_admin_theming.md#6-the-storefronts-colour-scheme) |
| An override of `configuratorpage/tmpl/navigation.php` | on a phone's last step the stock navigation carries "Add to a quote" beside Back (`.cb-page-nav-phone-finish`, rendered by `getFinishButtonsHtml(…, 'quote')`) and the price bar hides its own then; without that copy the bar keeps both buttons on a row above the price, as before | to get the one-row bar, add the block from the stock `navigation.php` |
| `getFinishButtonsHtml()` / `ConfigboxViewFinishbuttons` | a fourth argument / `setOnly('cart'\|'quote')` renders one button alone; the quote button keeps its secondary classes wherever the cart is offered | nothing - the defaults are unchanged |
| Code reading a RAL colour question's output value (overview, cart, quote, order line, `outputValue` in the APIs) as the bare code "5010" | it is "RAL 5010 Gentian blue", in the reader's language - what the field shows. The selection itself stays the bare code | read the selection for the code |
| CSS styling the stacked tiles' `.cb-tile-text` as a flex column (a question whose prices go under the titles, `.cb-answers.is-stacked`) | a stacked text tile is a grid: title over the tile's width, price under it, the check mark at the end of the price's line (`.cb-tile-text` is `display: contents`) | style `.answer-title` / `.cb-tile-aside` |

## 2026-12-16 — Product list and product page review fixes: empty state, Buy, the large view 🟡

Review round on the storefront's product list and product page (component diary 2026-12-16 "storefront
design part B review fixes"). Overrides of `productlist/default.php` and `productmedia/default.php` keep
working; these are the points where they can fall behind.

| Your code | What happens now | Do |
|---|---|---|
| `KText::_('PRODUCTLIST_EMPTY')` in a product list override | the key is gone from the language packs; the override prints its English fallback in every language | `PRODUCTLIST_EMPTY_CATEGORY` ("No products in this category yet.") |
| A link in `.cb-plist-empty` that the page's script loaded in place | only `.cb-plist-empty-link[data-cb-plist-all]` (the unfiltered list of the same page) is loaded in place; any other link is a normal link | add `data-cb-plist-all` where the link is the same page's "All" |
| The empty state's link from `$this->urlAllCategories`, shown only for a chosen category | `$this->urlShowAllProducts`: the unfiltered list for a chosen category, else the store's continue-shopping list (`continue_list_id`) when that is another list, else '' | use `urlShowAllProducts` |
| CSS for `.cb-product-card-buy` as a text link | it is `cb-btn cb-btn-outline` (the card's size set in productlist.css), and hidden on the phone's compact card (below 576 px) | style the button classes |
| CSS reading the large view's caption below the picture, or its `min-height` | `.cb-gallery-dialog-caption` lies on the picture's stage (lower left), `hidden` when the picture has no title | position your own caption if you moved it |
| A productmedia override without the large view's small pictures | works as before; the large view then has none (`.cb-gallery-dialog-thumb[data-index]` buttons in the `<template>` are what the script binds) | copy the `.cb-gallery-dialog-thumbs` block from the stock template to get them |

---

## 2026-12-17 — Configurator page layout: reading order, the host's header, the standard tablet 🟡

The page layout's polish round (component diary 2026-12-17 "page layout polish"). The customization
guide's *The page layout: what a configurator page template must keep* has the contract.

| Your code | What happens now | Do |
|---|---|---|
| CSS or JS that relies on the blocks' DOM order (`.cb-layout-area-left` before `-right`, the overview before the questions) | the side area holding the questions comes first in the DOM (the standard preset: questions, then picture and overview); `order-md-N` / `order-lg-N` put the areas back in their places | select by class, not by position (`:first-child`, `+`); an own `default.php` renders the areas in the order `getAreas()` returns |
| CSS that sets `--cb-sticky-top` on `.cb-content.view-configuratorpage` or `.view-product` | still works; the component no longer declares it there, and reads it (anywhere up the tree) before its own measurement of the host's header | nothing - or set it on `:root`; the variable the rules use is now `--cb-sticky-at` |
| Selectors on the phone's `order-N` or `order-md-0` / `order-lg-0` of the block columns | emitted only where the order differs from the DOM's | key on `.cb-layout-block-<name>` |
| A product on the standard preset, seen on a tablet (768-991 px) | the picture across the top, the questions left (7 of 12), the overview right (sticky) - was picture and overview left of a 5-of-12 questions' column | nothing (the preset is stored by name); a product that wants the old arrangement picks Custom |
| The page layout field's `PAGE_LAYOUT_MOVE_UP` / `_DOWN` in a language override | two `%s` now: the block, then the screen size ("Move %s up, %s") | add the second `%s` |

## 2026-12-16 — Configurator page layout per product, rendered in Bootstrap 5 columns (3.8.325) 🔴

A product picks its page layout (product form › *Page layout*; store default in *Settings ›
Configurator*). `views/configuratorpage/tmpl/default.php` now renders it as a Bootstrap 5 row
(`ConfigboxPageLayout`, `helpers/pagelayout.php`); the playbook is the customization guide's *The page
layout: what a configurator page template must keep*.

| Your code | What happens now | Do |
|---|---|---|
| An override of `configuratorpage/default.php` from before 3.8.325 (picture and overview in `.cb-configurator-aside`, questions in `.cb-configurator-main`) | still renders the old arrangement (configurator.css keeps it for `.cb-configurator:not(.cb-layout)`), ignoring the product's layout | copy the stock `default.php` and re-apply your change, or override one block only (`block_visualization.php`, `block_overview.php`, `block_configurator.php`) |
| CSS that places the blocks with its own grid on `.cb-configurator` | `.cb-configurator` is a `.row`; areas (`.cb-layout-area-top/-left/-right`) are columns (`col-12 col-md-N col-lg-N`), each block sits in a column div of its own (`.cb-layout-block-<name>`) | arrange through the layout, or style by the `.cb-layout-*` classes; don't set `display`/`grid` on the row |
| CSS/JS for the layout's first-draft classes (never released): `.cb-layout-<size>-left-N`, `-single`, `-has-top`, `.cb-layout-hide-<size>`, `.cb-layout-phone-order-N`, `--cb-layout-tablet-areas` / `-rows` | not rendered | Bootstrap's `col-md-N` / `col-lg-N`, `d-*-none`, `order-*` on the block columns; `.cb-layout-wide-<size>` for a full-width block |
| A question template override for radio-button or picture answers | still works; without the frame its tiles stand one per row (pictures two) since 2026-12-17 - the counts come from the frame's container queries | wrap `.cb-answers` in `<div class="cb-answers-frame">` (the stock templates do): the tiles then follow the questions' column (container query) |
| The page layout field's text `PAGE_LAYOUT_WIDTHS_VALUE` in a language override | gone; the slider shows percentages | `PAGE_LAYOUT_WIDTHS_PERCENT` ("Left %s % · right %s %", the two `%s` replaced in order, not sprintf) |

## 2026-12-16 — Cart, checkouts and order page in the storefront design: markup and hooks 🔴

The cart, the classic checkout, the Commerce checkout and the Commerce order page moved onto the storefront
design (`storefront.css`, `cart.css`, `checkout.css`, `commerce2-checkout.css`; component diary 2026-12-16
"storefront design part C1"). The behaviour hooks stayed on the new elements (`.position-row[data-position-id]`,
`.button-checkout` / `-get-quotation` / `-save-order` / `-commerce2-exit` / `-remove-product` / `-edit-product` /
`-copy-product`, `.cart-buttons`, `.wrapper-cart-summary`, `.wrapper-checkout-view`, `tr.grand-total .item-price`,
`.sub-total-tax`, `.trigger-place-order`, `#payment-option-N`, `input[name=delivery_id]`, `.commerce2-step[data-step]`
and its Continue/Edit, `.commerce2-place-order`, the order page's `commerce2-*` classes). Overrides of the stock
templates keep working only as far as they use them.

| Your code | What happens now | Do |
|---|---|---|
| A cart template override renders `positioncontrols`, or reads `$this->position` | the template and the property are gone | the line's controls are in `positions.php` (`.cb-cart-line-foot`) |
| CSS/JS for the cart's position modal (`.trigger-show-position-details`, `#cart-position-N .modal`, `.trigger-close-modal`) or the quantity pencil (`.trigger-edit-quantity`, `.quantity-edit-box`, `.trigger-store-quantity`) | no modal, no pencil: selections are a `configbox/disclosure` panel (`.cb-cart-details-toggle`), the quantity a stepper (`.cb-cart-stepper`, `.cb-cart-quantity`, `.trigger-step-up` / `-down`) | target the new elements; the stepper stores by itself once the clicks settle |
| The cart summary listing the lines (`tr.position-row` in `table.cart-summary`) | the summary has the figures only; the lines are cards (`.cb-cart-line.position-row`) | read prices from `.cb-cart-line .item-price` |
| JS waiting for the classic checkout's `slideUp()` of `.cart-buttons`, or for `.processing` on its buttons | the cart view gets `is-checking-out` (exits hidden at once); buttons and methods toggle `.is-busy` | wait for the view's class or the button's `is-busy` |
| `alert()` from the cart or the classic checkout | the page's dialog (`configbox/dialog`, template `#cb-dialog-error` rendered by the cart view) | click `.cb-dialog-confirm` |
| A Commerce checkout override with the text field `*_subdivision_code` | a select of ISO 3166-2 codes per country, from the form's `data-subdivisions` (`ConfigboxCountryHelper::getSubdivisionLists()`) | post the same field name; the value is still the code |
| A Commerce checkout override with "Add a new address" (`ship_*` / `bill_*` fields) | the fields are now read: `placeOrder` uses a group's new address when the form posts `shipping_address_new=1` / `billing_address_new=1` (hidden fields the stock template renders, kept in step by `configbox/commerce2checkout`), checks it and stores it in the buyer's address book. Before, the typed fields were ignored | render the two hidden fields (`$newAddress` in `views/commerce2checkout/tmpl/default.php`) and set them to 1 while the new address is the choice |
| PHP calling `ConfigboxControllerCommerce2Checkout::resolveAddressIds()` | renamed `getAddressChoice()`; each of the two answers is a saved address id, or a new address's fields (array, not stored yet) | treat an array as an unsaved address; `ConfigboxViewCommerce2Checkout::prepareSummaryVars()` takes either |
| A Commerce checkout, cart-exit or address book override that lists `$this->addresses` | the list has the company's addresses too (`is_company_address`), so an old override shows them among the person's own; the checkout's rows moved into the part `savedaddresses.php` (`$this->addressGroup`) | group them by `is_company_address`, or drop the override of the rows and override the part |
| PHP calling `ConfigboxCommerce2Party::partyMayUseAddress()` | removed, nothing called it | `ConfigboxModelAddress::mayUseAddress($addressId, $partyId)`; who may change an address is still `addressBelongsToParty()` |
| PHP calling the protected `ConfigboxControllerCommerce2Exit::defaultValidUntil()` | removed: an order has no validity | `Commerce2QuoteService::defaultValidUntil()` |
| PHP calling `ConfigboxControllerCommerce2Checkout::getAddressChoice()` | throws `KenedoValidationException` for a chosen address the person may not use, where it answered 0 | catch it and show the message |
| CSS for the cart-exit screen or the payment bridge in `commerce2-checkout.css` | they load `commerce2-exit.css`; the bridge no longer carries `.commerce2-checkout-view` | move the rules to `commerce2-exit.css`'s scope (`.commerce2-exit-view`, `.commerce2-payment-bridge-view`) |
| An override of `views/checkout/tmpl/default_orderbuttons.php` or of the Commerce checkout's place-order button | full width (and the busy spinner beside the label) come from the class `cb-btn-block` now, no longer from `.wrapper-order-buttons .cb-btn` / `.commerce2-place-order` | add `cb-btn-block` to the button |
| Language overrides of `COMMERCE2_STORE_ORDER_THANK_YOU` / `COMMERCE2_STORE_ORDER_CONFIRMED_INTRO` / `COMMERCE2_CHECKOUT_ORDER_PLACED` (the system message after the Commerce checkout) | not read any more | `COMMERCE2_STORE_ORDER_RECEIVED` / `COMMERCE2_STORE_ORDER_RECEIVED_INTRO` |

Behaviour: which exits the cart offers per Commerce mode is `ConfigboxCommerce2Settings::showsClassicCartButtons()`
(the template's `$this->showClassicCartButtons`): **live** - the Commerce exit only (no classic Checkout,
quotation request or Save cart); **eval** - the Commerce exit plus the classic ones unless the store's
`classic_cart_buttons` setting is off; **off** - the classic ones. An override of `cartbuttons.php` that
tests `canCheckout` / `canRequestQuote` / `canSaveOrder` alone shows them in live too - test
`$this->showClassicCartButtons` as well.

## 2026-12-16 — The configurator storefront's new design: markup, partials and hooks 🔴

The configurator page and every stock question type were redesigned (`assets/css/storefront.css`,
`configurator.css`; component diary 2026-12-16 "storefront design part A"). Template overrides of the
stock templates keep working only as far as they use the hooks below.

| Your code | What happens now | Do |
|---|---|---|
| A template override calls `getViewOutput('question_desc_modal')`, `'question_pricing'`, `'loading_symbol'`, `'answer_edit_buttons'` or the slider's `'descriptions'` | renders nothing - the partials are gone | `question_heading` (title + description), `answer_pricing` / `answer_extras` with `$this->currentAnswer` |
| CSS or JS for `.sticky-block`, `.view-picker`, `.trigger-show-selections`, `.top-part` / `.bottom-part`, `.nav-tabs` / `.tab-style` / `.cb-tabs-scroll` on the configurator page | no such markup; `configurator.initStickyBlock`, `initTabBarScroll`, `initSelectionImageSwitcher` and `blockPricing.toggleSelectionsVisibility` are gone | page layout `.cb-configurator` / `-aside` / `-main` (the aside is `position: sticky`, top `--cb-sticky-top`); steps `.cb-steps` / `.cb-step[aria-current=step]`; overview groups are `configbox/disclosure` buttons |
| Selectors `.answers > .form-group`, `.radio`, `.checkbox`, `.configbox-image-button-wrapper`, `.wrapper-input`, `.form-range`, `.help-block`, `.trigger-show-file-browser` | not rendered | `.cb-answers`, `.cb-tile`, `.cb-tile-picture`, `.cb-slider-input`, `.cb-slider`, `.validation-message-target`, the drop zone `<label>` |
| Popover content read from `data-content` / `data-toggle` | Bootstrap 5 attributes: `data-bs-content`, `data-bs-toggle` | read the `data-bs-*` ones |
| `configurator.setBtnState()` swapping a button's HTML (`data-btn-text-state-processing`) | toggles `.is-busy` and `aria-busy`; the button's HTML stays. **The class `processing` is no longer set** (added 2026-12-26): a guard `btn.hasClass('processing')` never holds, so a second click runs again | render an idle and a busy label (`.cb-btn-label-idle` / `.cb-btn-label-busy`); guard with `configurator.getBtnState(btn) === 'processing'` |
| A script waits for `window.confirm` on a rule conflict, or for `alert()` after a failed add to cart | the page's own dialogs (`configbox/dialog`, templates `#cb-dialog-rule-change`, `#cb-dialog-error`) | click `.cb-dialog-confirm` / the dismiss button |
| CSS/JS reading the recurring overview as `.price-recurring` | it is `.pricing-recurring` (what configurator.js always looked for) | use `.pricing-recurring` |
| A script that drives the dropdown question's list with arrow keys and expects each key to choose (review round, same day) | the list is a `role="listbox"`: arrows move a highlight (`.is-active`, `aria-activedescendant`), Enter or Space chooses, Escape closes without choosing; the radio inputs stay (out of the tab order) | choose with Enter, or check `#answer-input-<id>` as before |
| A popover opened by focusing its (i) button (`data-bs-trigger="focus"`) | opens and closes on click/tap (iOS Safari never focused it); Escape and a click elsewhere close it; `aria-expanded` follows | click the button |
| The `.cb-btn-strong` button style | removed: Next is the accent primary (one primary colour per page) | `.cb-btn-primary` |
| A host's own bottom-corner button under the price bar | the bar publishes its height as `--cb-pricebar-height` on `<html>`; Cassiopeia's `.back-to-top-link` is lifted by it | `bottom: calc(var(--cb-pricebar-height, 0px) + 1rem)` on yours |

---

## 2026-12-16 — Commerce 2 live: the cart offers only the Commerce 2 button (4.0.x) 🟡

In Commerce 2 **live** the cart no longer shows the classic flow's *Save cart*, *Request quote* and
*Checkout* next to "Checkout / request a quote": live means switched over. In **eval** the store chooses
on the Commerce 2 switch screen (setting `classic_cart_buttons` in the Commerce settings store, default
on - stores evaluating see no change). Off is unchanged. The rule is
`ConfigboxCommerce2Settings::showsClassicCartButtons()`; the cart view carries it as
`$showClassicCartButtons`, which `cart/tmpl/cartbuttons.php` checks before each of the three.

| Your code | What happens now | Do |
|---|---|---|
| A store in live whose people used the classic buttons | they see only the Commerce 2 button | nothing - or go back to eval if the classic flow is still wanted |
| An override of `cart/tmpl/cartbuttons.php` | it keeps showing the three buttons in live | add `$this->showClassicCartButtons &&` to their conditions |

Also fixed the same day, without a fix needed: the cart's tax summary showed a rate twice ("Plus 19% tax"
and again at 0.00) for a product with a recurring tax rate - the recurring rate was keyed "19", the
one-time one "19.00" (`ConfigboxModelCart::addGroupedTaxes()`); and a 0 % product no longer adds a 0.00 row.

---

## 2026-12-16 — A customer group without checkout does not accept quotes into orders (4.0.x) 🔴

The rule: "customer groups without checkout cannot order, just getting quotes. The rest is handled
off the application." `Commerce2QuoteService::getAcceptBlocker()` now answers "To order, please contact
us." (`COMMERCE2_QUOTE_BLOCKER_NO_CHECKOUT`) for a quote whose ordering group has *Enable checkout* off -
the END customer's group for a sales partner's quote for a customer that has one, else the group of the
person who raised it (`Commerce2QuoteService::buyerGroupMayNotOrder()`). Every way to accept goes
through it: the quote page (the note stands where Accept was), `acceptQuote`, the partner's "place the
order", company approvers, PunchOut purchase orders, the storefront MCP / agent tools and the API's
`acceptable` flag. The store's own approval of an agent's order is not asked. Viewing the quote and its
PDF is unchanged. There is no back-office "convert to order" to fall back on - the order is made outside
the shop.

| Your code | What happens now | Do |
|---|---|---|
| A group with *Enable checkout* off whose people accepted quotes online | the quote shows "To order, please contact us."; `accept` throws `KenedoValidationException` with that sentence; `acceptable` is false | switch the group's checkout on, or take the order outside the shop |
| Code that calls `Commerce2QuoteService::accept()` for such a quote | refused as above | the same |

Also in 4.0.x, without a fix needed: a cart that became an order or a quote is never the session's
cart again (`ConfigboxModelCart::getSessionCartId()` lets go of it) - a second checkout in one session
used to order the first order's lines again; and county and city tax rates replace the state's rate as
numbers (`ConfigboxPrices::getTaxRateForPlace()` ran them together as text).

## 2026-12-16 — Entity schema identifiers move from rovexo.com to cbx-configurator.com (4.0.x) 🔴

The 2026-12-15 move (below) covered the resource schemas only. The entity schemas now follow: every
record's read and write JSON Schema under `generated/schemas/read/` and `generated/schemas/write/` had an
`$id` of `https://rovexo.com/configbox/schemas/{read,write}/<entity>.json`, and so did the references
inside them - a write schema's `x-configbox.readSchema` and a foreign key's `x-configbox-references.schema`.
They now sit next to the resource schemas: `https://www.cbx-configurator.com/schemas/cbx/read/<entity>.json`
and `…/schemas/cbx/write/<entity>.json`. All three schema families are built on one constant,
`ConfigboxApiResourceSchemas::SCHEMA_ROOT_ID`. The ids are names, not addresses anyone fetches; a client
that compares or resolves them as strings breaks.

| Your code | What happens now | Do |
|---|---|---|
| A schema registry or an Ajv `addSchema()` / `getSchema()` keyed by the old `$id` (`https://rovexo.com/configbox/schemas/read/product.json`) | the schema registers under `https://www.cbx-configurator.com/schemas/cbx/read/product.json`; a lookup by the old key finds nothing | key and look up by the new `$id` |
| A `$ref` to the old URL, in your own schema or a customization's | it no longer resolves against the served schemas (Ajv: `can't resolve reference`) | point the `$ref` at the new `$id` |
| Code that follows `x-configbox.readSchema` or a foreign key's `schema` by matching the old prefix | the values carry the new prefix | match `…/schemas/cbx/read/` (or take the entity name from `x-configbox.entity`) |
| A cached or committed copy of `generated/schemas/{read,write}/*.json`, `openapi.json` or the Postman collection | the copy names the old identifiers | regenerate or download it (`configbox:generate-types`, `configbox:api:export`) |

Not affected: the schemas' contents, the record classes and TypeScript declarations (they never carried
the ids), and the REST paths that serve the schemas (`/cbx-api/v1/schemas/{read,write}/<entity>.json`).

## 2026-12-16 — Commerce applies the customer group's switches; only sales partners act for customers (4.0.x) 🔴

The Commerce cart exit, the Commerce checkout and the storefront MCP follow the same two rules as the
classic cart.

**Customer group and product price switches** (`ConfigboxCommerce2DirectOrder`). Ordering a cart straight
away - "Check out now", the exit's order paths, `cbx_shop_place_order` - needs what the classic
checkout needs: the group's *Enable price display* and *Enable checkout*, no product in the cart whose
*Show prices* resolves to no, and prices that do not come on request. A quote is priced by the store
(`requested`) when the group may not see prices or a product in the cart hides its prices - also a quote
started with "Add to a quote" - and such a product is not added to a quote with calculated prices. A
group without *Enable Quotation Request* gets no Commerce quote from the cart exit, "Add to a quote" or
`cbx_shop_request_quote`. Accepting a quote: see the entry above (a group without checkout does not).

**Acting for customers** (`ConfigboxCommerce2Party::isAgent()`, `Commerce2QuoteService::assertMayActFor()`).
Only the people of an approved sales partner, and staff (*Decide approvals* or *Price quotes*), add,
pick or raise documents for customers. A party that merely owns customers is no agent. The cart exit's
`addCustomer` follows the same rule.

| Your code | What happens now | Do |
|---|---|---|
| A customer group with *Enable checkout* off (or *Enable price display* off) whose people used "Check out now" | the exit offers "Request a quote" only; the checkout sends them back with the reason; `cbx_shop_place_order` is refused | switch the group's checkout on, or let them order by accepting a quote |
| A product with *Show prices* = no that customers order through Commerce | no direct order; its quote is a request the store prices | show its prices, or price its quotes |
| A customization or script that calls `controller=commerce2exit&task=addCustomer` / `bindCustomer` / `agentQuote` for a customer outside any sales partner | refused ("Only sales agents can create documents for other customers."), nothing is written | make the account a sales partner's person |
| Code that reads `ConfigboxCommerce2Party::isAgent()` for a party that merely owns customers | `false` | keep the customers with a sales partner, or ask `agentOwnsCustomer()` |

Also changed, without a fix needed: a buyer with a company limit who checks out goes through a quote
that is accepted at once - above the limit it waits for an approval, as an accepted quote does
(`ConfigboxCommerce2DirectOrder::place()`); and a tax class's state rates now apply - to classic orders
(`ConfigboxPrices::getTaxRateForPlace()` never found them) and to Commerce orders, by the state of the
delivery address.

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

CBX 4 starts over on Magento under its own names. Nothing changes for Joomla or WordPress.
The URL route (`/configbox/…`), the custom option type `configbox`, the product attribute
`configbox_product_id`, the shared `Configbox*` classes and the database tables keep their names. (The tables were
renamed later, by update 3.8.800: [bc-table-names](../customization/cbx_services_breaking_changes.md#bc-table-names).)
`bin/magento setup:upgrade` carries a database over: the data patches carry their old names as aliases (none
runs twice), and the patch `Rovexo\Cbx\Setup\Patch\Data\MoveFromRovexoConfigbox` renames the admin roles'
ACL rules, the `cbx_permissions` attribute's source model and drops the old `setup_module` rows. (4.0.0 named the engine package `rovexo/cbx`; from 4.0.1 it is
`rovexo/cbx-lib`, the name of its public repo. Require `rovexo/cbx-magento:^4.0`, which installs the latest
4.x; 4.0.0 itself cannot be installed.)

| Your code | What happens now | Do |
|---|---|---|
| `composer.json` requires `rovexo/configbox-magento2` / `rovexo/configbox-php` | those packages are gone from Packagist (removed 2026-12-15) - `composer update` fails | require `rovexo/cbx-magento:^4.0` (it pulls `rovexo/cbx-lib`) |
| PHP or XML naming `Rovexo\Configbox\…` (a plugin, a preference, a `type` in di.xml, an observer) | the class does not exist | `Rovexo\Cbx\…` - same class names after the namespace |
| A module that declares `<sequence><module name="Rovexo_Configbox"/></sequence>`, or a template / asset id `Rovexo_Configbox::…` | the module does not exist; the file is not found | `Rovexo_Cbx`, `Rovexo_Cbx::…` |
| The customization module `Rovexo_ConfigboxCustomizations` in `app/code/Rovexo/ConfigboxCustomizations/` | the lib no longer looks there: custom CLI commands, observers, properties, overrides and the release number are not found | rename it `Rovexo_CbxCustomizations` in `app/code/Rovexo/CbxCustomizations/` (registration.php, module.xml with `<sequence>Rovexo_Cbx</sequence>`, its namespace) |
| Data patches of that module, attributes with a model class of it, its ACL ids in roles | under the new name every patch counts as new and runs again; a stored class name stops the page that reads the attribute | give each patch its old class name in `getAliases()`. From 4.2 `setup:upgrade` carries the attributes and the roles over; before it, by SQL. Where else a name can be stored: [On Magento](../customization/cbx_upgrade_to_services.md#magento), step 3 |
| The theme's folder `<theme>/Rovexo_Configbox/` | its templates are no overrides any more; nothing says so | `<theme>/Rovexo_Cbx/` |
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

A task that changes something is asked for with a form of the page or by a script, no longer with a link.
`KenedoController::execute()` now asks every task for its **request guard** before it runs it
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
| `cart/editCartPosition` links | unchanged on the shop; refused when opened from another site | - |
| `cart/addProductToCart` links | refused, see "`addProductToCart` takes a POST with the form token" (2026-12-17) | a POST form |
| A customization posting `id`, `platform_user_id` or `group_id` with the storefront customer form (`user/store`, `rfq/processQuotationRequest`, `saveorder/saveOrder`) | ignored: the visitor's own record, host account link and customer group are kept (`ConfigboxUserHelper::pinCustomerDataToCurrentUser()`) | set the customer group in the back office or in an observer, never from the form |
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
the main language's: the setting *Default language* (`language_tag`, *Shop Manager default language* before 4.2) if that language is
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
| Parses the REST quote / order shape strictly | new `lines[].prices`, `listTotal`, `partner.partnerTotalTax/Gross`, order `discountPercent`; answers to buyers (customer and partner keys) have no `priceOverridden` / `overrideReason`; a partner's customer gets the partner's prices | accept the new fields; read those two with a store's key |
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

Classic orders keep the settings of the payment methods they were offered, not their credentials:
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

## 2026-12-12 — Text answers are text everywhere; PDFs run no PHP 🟡

A free-text answer (text box, text area, anything without answers) is printed as text on every page, in every
mail and in every PDF: the views escape the output value. The header and footer of a PDF are drawn by plain PHP
code, not by `<script type="text/php">` blocks: dompdf runs neither PHP nor JavaScript, scripts are stripped
from PDF HTML, and local files are read from the component and data folders only. Details: [PDF documents](../technical/com_configbox_pdf_documents.md).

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

## 2026-12-12 — Upload questions: a file goes by its stored name 🟡

An upload question's record is `{name, file, size, type}`. The server finds the file by its stored name,
inside the upload folder; an answer carries no `path` and no `url`, and one that a client sends is ignored. Details: [Upload questions](../technical/com_configbox_upload_questions.md).

| Your code | What happens | Do |
|---|---|---|
| A client (headless storefront, app, script) reading `path` or `url` from an upload question's `selection` in any runtime API answer, the configurator's `makeSelection` answer or an MCP tool result | both keys are gone; the record is `{name, file, size, type}` | show the file the customer uploaded from your own copy; for a stored line link to the store's cart or order page, which builds the download link itself |
| A client sending an upload record back without the file (re-saving a configuration) | still works when the record names a file stored for that question (`file`, or an old record's `path` ending in one); `size`, `type`, `path`, `url` are ignored and re-measured | nothing - or send only `{name, file}` |
| A client sending a record that names any other file | **422 `SELECTION_REJECTED`**; on write paths without validation (Magento re-edit, `testautomation`) the selection is dropped | upload the file |
| A customization reading `$record['path']` / `$record['url']` from a stored upload selection | new records have neither | `ConfigboxQuestionUpload::resolveStoredFile($record)` for the path, `::getFileUrl($record)` for the address |
| A customization reading an upload selection's `url` in a `postMakeSelection()` hook | still there in the hook; stripped after it | as above |
| A custom question type whose stored selection carries server-side detail | goes out as it is stored | override `getPublicSelection()` |
| Uploads with `.php`, `.phtml`, `.phar` and similar extensions allowed on a question | always refused | nothing |

Stored names of new uploads have a 32-character random part. No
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
| 3.8.46 | One company table for sales partners and direct customers (the two renames above, `company_type`), a company record for companies that buy for themselves and for every shop account that names a company. The company has the customer group of its accounts; where those are in different groups it has none, and each person keeps their own. |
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

`KenedoController::execute()` checks once, for every task, whether it is a back-office task and whether the
caller may run it; the line `$this->isAuthorized() or $this->abortUnauthorized();` in a task is not needed. Two
overridable methods carry it: **`requiresBackOfficeAccess($task)`** (is this task back office? — the
`admin*` name is only the default) and `isAuthorized($task)` (may this caller run it?, as before). The
task name reaching both is the method's **declared** spelling, so `in_array()` comparisons are safe.

| Your customization | What happens | Do |
|---|---|---|
| An `admin*` controller | its tasks ask `isAuthorized()` without a line of their own | nothing |
| A **back-office** controller **not** named `admin*` (a tool page, an importer, a sync screen) | a storefront controller to CBX unless it declares itself — the name does not say it | override `requiresBackOfficeAccess()` to `return true` (or return true for the back-office tasks only) |
| A **storefront** controller with a table-backed model that never overrode `store`/`delete`/`getRecords`/… | those **inherited** tasks need `core.manage`: they work on *any* record of the model | nothing, unless a storefront caller really used one — then write your own task, with an ownership check |
| A storefront controller with **its own** `store()`/`save()`/`delete()`/… | unaffected — writing your own takes the task over (as `user::store` and `commerce2addresses::save` do) | make sure yours checks ownership |
| An `isAuthorized($task)` override that compares `$task` | unaffected; it gets the declared task name | nothing |
| A task that must answer **without** a login on an `admin*` controller (a webhook, a cron trigger) | refused by the gate unless `isAuthorized()` lets it through | keep (or add) the `isAuthorized()` override that returns `true` for that task |

Detail: `technical/com_configbox_kenedo_controller.md` §7.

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
| update `3.5.3` let strings of long-deleted options shadow the right answer titles | update `3.5.3` | 🟢 fixed 2026-09-20, in every release of 4.0 | [pre-upgrade-checklist.md](pre-upgrade-checklist.md) §3 |
| update `3.6.5` froze on a foreign key **held by** a stock column a site retyped | update `3.6.5` | 🟢 fixed 2026-09-20, in every release of 4.0: the column is skipped and logged | pre-upgrade-checklist.md §2 |
| update `3.8.18` adds a persistent pseudo-customer row | 2026-08-25 | 🟡 | CHEATSHEET §2, customer block |
| SQL views / triggers / routines and **SQL stored as data** follow no rename | — | 🔴 | pre-upgrade-checklist.md §5–§6 |

**Why a checklist of its own.** `ConfigboxUpdateHelper::applyUpdates()` runs every core script, then
every customization script. Anything a core script trips over therefore cannot be fixed by the release
that carries the new core — it has to ship, and run, on the **old** core first. That is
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

> **One store's layout, as an example:** `accordionflow.js` is mounted as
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

**On MariaDB `ONLY_FULL_GROUP_BY` is left out** (since 4.2, `KenedoDatabase::getSqlModeFor()`). MariaDB's
mode of that name refuses statements that MySQL accepts, those with a column that depends on the grouped key: in 4.1.1 and before,
the product tree of the back office failed there with error 1055. Your own `GROUP BY` statements need no change for MariaDB; for a
site that may move to MySQL, write them to MySQL's rule all the same.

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
> A site with 73 `admin`-prefixed models of its own met all four new rows on the first request. Look
> at your filters first: a filter key that is not recognised is **ignored**, and the query returns the
> unfiltered set. A filter of your own that decides what a customer sees has to use the new name. Table of derived names: [CHEATSHEET](CHEATSHEET.md) §15; greps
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

## Configuration codes come from a generator (3.8.660)

A product has a field `configuration_code_generator` (`none`, `pattern`, `automatic`, or a store's own). Migration 3.8.660
sets `pattern` where a pattern was written, so existing codes stay as they are.

| Area | Old | New | Status |
|---|---|---|---|
| Turning a code on | writing `configuration_code_pattern` | the generator; the first pattern written to a product without one still turns `pattern` on | 🟢 imports and API clients keep working |
| Turning it off | clearing `configuration_code_pattern` | `configuration_code_generator` = `none`; clearing the pattern alone is refused while the generator is `pattern` | 🔴 update |
| PHP | `ConfigboxBomHelper::configurationCodeOfCartPosition()` | `$position->configurationCode` from `getCartDetails()`, or `ConfigboxConfigurationCodes::forSelections()` | 🔴 rename calls |
| Overridden `selectionlist/table`, `commerce2quote/default`, `commerce2order/default`, `cart/positions`, `quote/prices`, `salesorder/lines` | the code at the end of the selections | the code under the line's title: `ConfigboxSelectionList::renderCode($line->configuration_code)` | 🟡 a copied template shows no code until the call is added |

Guide: [Configuration codes](../customization/com_configbox_configuration_codes.md).

## Geolocation services come from a registry (3.8.740)

`geolocation_type` keeps its two MaxMind values; `ipinfo`, `ip2location`, `cloudflare` and a store's own are new. The installed
database file and the MaxMind account stay as they are.

| Area | Old | New | Status |
|---|---|---|---|
| PHP | `ConfigboxLocationHelper::getMaxMindLocation…()` | `ConfigboxGeolocation::locate($ip)`; `getLocationByIp()`, `getCountryCodeByIp()` and the others are unchanged | 🟢 the old ones were protected |
| Lookup override | `overrideGetLocationByIp($ip)` | still asked first; a provider in `geolocation_providers/` is the new way | 🟢 |
| MaxMind licence key | plain, up to 64 characters | encrypted from the next time it is entered, `varchar(255)` | 🟢 |
| Commerce checkout | a new address starts with the store's country | with geolocation on, with the visitor's country and state, where the checkout offers them | 🟡 behaviour |
| Mississippi | FIPS code 20 (Kansas') | 28 | 🟢 migration |

Guide: [Geolocation providers](../customization/com_configbox_geolocation_providers.md).

## `ConfigboxViewHelper::minifiedJsBuildIsStale()` answers false (4.2)

4.1.0 removed the method. A site template that still called it answered every storefront page with an error 500.

| Area | Old | New | Status |
|---|---|---|---|
| PHP, site templates | `ConfigboxViewHelper::minifiedJsBuildIsStale()` | back as a deprecated method that always answers `false`: the setting for minified scripts alone decides | 🟢 no error any more; remove the call |
