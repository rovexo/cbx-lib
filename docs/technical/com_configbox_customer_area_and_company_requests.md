# The customer area, and the request for a company account

How a customer who buys for themselves finds their quotes, orders, addresses and company in one
place, and how a store can make company accounts something that is asked for and approved. For the
admin's view see the guide's `admin-guide/commerce/companies-that-buy-for-themselves.md`. Source
references are point-in-time (component **3.8.57**, December 2026); verify against the code.

## The pieces

| Piece | Where |
|---|---|
| Area and request-page controllers | `src/Customer/Controllers/Commerce2CustomerController.php`, `src/Customer/Controllers/Commerce2CustomerRequestController.php` |
| Modes, links, tabs, the request and its decision, the queue's type registry | the services under `src/Customer/Area/` (links, tabs, product list), `src/Customer/CompanyAccounts/` (offer, request fields, request, decision, the applicant's account) and `src/Customer/AccountRequests/` (the kinds on the Account requests screen). `ConfigboxCommerce2CustomerArea` (`helpers/commerce2customerarea.php`) keeps the old names and passes each call on |
| The four e-mails | `helpers/commerce2customermail.php` (`ConfigboxCommerce2CustomerMail`) |
| The area's view and tabs | `views/commerce2customer/` (`tmpl/default.php`, `tab_*.php`, the list parts `list_quotes.php`, `list_orders.php`, `list_filters.php`, `list_paging.php`, `list_empty.php`, `companyaccount.php`, and the parts shared with the partner area `company_change.php`, `currency_card.php`, `currency_tile.php`, `timezone_card.php`); each part is loaded with `renderView()` and can be overridden alone ([Customer area](../customization/storefront/customer-area.md#parts-and-what-they-read)) |
| A company request in the back office | `views/companies/tmpl/companyrequest.php`; the new company's form: `views/companyrequestform`, `helpers/companyfromrequest.php` |
| Route parsing and building | `router.php` (the `customer-area` / `company-request` block), path words in `ConfigboxCommerce2Partner::PATH_WORDS` |
| Settings | `src/Store/Models/ConfigModel.php` (group `company_accounts_start`, *Direct customers*, 720-724), `helpers/commerce2settingsfields.php` |
| Schema | `helpers/updates/3.8.57.php` |
| Styles | `assets/css/commerce2-partner.css` (the area shares the partner area's `c2p-*` classes) |

## The setting

`company_accounts_mode` (Settings › Direct customers; only while `customers_enabled` is on - with direct
customers off see `com_configbox_setup_checklist.md`, "Direct customers off"):

| Value | Meaning |
|---|---|
| `open` (default) | A signed-in customer sets up a company on the area's company tab and administers it at once - what every install did before 3.8.57 |
| `request` | The company tab is an application. `commerce2company.create` refuses, and the company exists once staff approve the request |

Who is told about a request: since 3.8.162 the deciders of the row `direct_customer` of
**Approvals recipients** (`approval_recipients`; empty row: the row `default`), one e-mail per person
through `ConfigboxApprovalRecipients::notify(ConfigboxApprovals::TYPE_DIRECT_CUSTOMER, ...)` - see
`com_configbox_approvals.md`. `company_request_notify_emails` is kept only as an invisible legacy
field: writing it (API clients of before) sets that row. With nobody to tell no store e-mail is
sent, and the queue and the setup checklist (`notify-company-requests`) say so.

Existing company accounts are untouched by the mode: it only decides how a *new* one comes to be.

## The request

A request is a row of `#__cbx_company_user` - the same table that holds sales partner
applications and memberships - with `request_type = 'direct_customer'` (3.8.57 adds the column;
existing rows are `sales_partner`). While it waits it has `status = 'pending'` and no `company_id`;
the company data the applicant typed sits in the row's own columns, as it does for a partner
application.

- **Who may ask:** a signed-in customer who belongs to no company, and a visitor - the request
  form then also asks for name, e-mail address and password and creates the shop account first
  (`registerApplicant`), exactly as the partner application does. One open request per person; a
  pending company request blocks a sales partner application and the other way round.
- **Fields** (`getRequestFields()`): company name, VAT ID, two address lines, postal code, city,
  country (state where the country has states), the contact person's first and last name, phone,
  *what you plan to buy, and roughly how much*, and a free message. Required: company name, the
  first address line, postal code, city, country, the contact person's name and the purchase intent.
- **Until it is decided** the applicant orders as a private customer. `getStateForParty()` answers
  `none` / `pending` / `rejected` / `member`; the area's head shows it as a badge.
- **Approve** (`decide()` with `approved`): either an existing direct-customer company is named, or
  `createCompanyForRequest()` makes one from the request, with the chosen customer group. The
  applicant becomes `admin` of a company made for them and `buyer` of an existing one. A request that
  is approved already is not approved again - not for the same company and not for another one:
  `decide()` refuses with "This was already decided." (`APPROVALS_ALREADY_DECIDED`) and changes
  nothing. A declined request may still be approved, and an approved one declined.
- **Decline** keeps the row as `rejected` with the note; the applicant reads the note on the
  company tab, finds the form filled with what they sent, and may send it again (the same row goes
  back to `pending`).
- **Where it is decided:** the back office's *Account requests*, and - as approval kind
  `direct_customer` (`ConfigboxApprovals::TYPE_DIRECT_CUSTOMER`) - the storefront Approvals page for
  Store approvers. The first decision wins; a late one is refused ("already decided by ..."). The
  Approvals page offers no customer group: a company approved there has none of its own.
- **Website groups** (`ConfigboxSetupGroups::applyToAccount()`, at account creation and sign-in): the
  applicant is placed in *Direct customers*, and as the new company's `admin` also in *Approvers* -
  see [Setup checklist](com_configbox_setup_checklist.md#accounts-into-their-group). A sales partner
  applicant is never placed in Direct customers (3.8.225).
- **Role journeys:** `tests/specs/frontend/role-journeys.spec.ts` plays both kinds of account request
  end to end, one browser per person - RJ-01..05 and RJ-16 the sales partner application, RJ-06..08
  the company account request (approve one, decline another with a message, may ask again),
  RJ-09..15 quotes under manual pricing.

### E-mails

| Kind | To | When |
|---|---|---|
| `store` | the deciders above, each in their own language | a request came in; carries the company, the purchase intent and the queue's address with `request_type=direct_customer` |
| `received` | the applicant | same moment; carries the request page's address |
| `approved` | the applicant | the company and the customer area's address |
| `rejected` | the applicant | the note, and that the customer account is unaffected |

They are sent in the applicant's language (the store mail in each recipient's), and their wording
follows the sales partner mails in `helpers/commerce2partnermail.php`.

### Webhook events

`customer.applied` (payload `request`) and `customer.decided` (`request`, `company`, `fromStatus`,
`toStatus`); `request.requestType` is `direct_customer` - see `com_configbox_webhooks.md`.

## The queue's type registry

*Commerce › Account requests* (`src/Customer/Controllers/CompaniesController.php`, `show=requests`) lists every request
type from one registry, `Customer\AccountRequests\AccountRequestKinds::getAll()` (old name
`ConfigboxCommerce2CustomerArea::getRequestTypeRegistry()`):

| Key | Meaning |
|---|---|
| `label`, `labelPlural`, `badgeClass` | how the type reads on a card, in the filter and on the dashboard |
| `card` | the template a request of this type opens to (`partnerrequest`, `companyrequest`, ...) |
| `open` | whether such requests can come in right now (partners switched on; company accounts on request) |
| `managerSees` | whether a regional sales manager with a restricted view sees the type |
| `emptyText` | what the filtered list says when nobody waits |
| `findSimilar` | callable naming existing companies that sound like the request |

A further type - an AI agent's access request, say - is one more entry and a card template; the
filter, the counts, the dashboard card and the menu badge read the registry. `getPendingForQueue()`
drops types that are not open and, for a restricted regional manager, types with `managerSees`
false: a company request belongs to no sales partner, so no manager sees one, and
`companies.decide` refuses it for them.

## The area

One view, `commerce2customer`, with tabs from `getTabs()` (an ordered `key => label` list - a new
tab is one entry there plus a `tab_<key>.php`, which `default.php` renders with `renderView()`, so a store's
own one in `data/customization/templates/commerce2customer/` is found too):

| Tab | Shows |
|---|---|
| overview | counts (open quotes, orders, waiting approvals, addresses, people), the latest quotes and orders |
| quotes / orders | the company's documents (a private customer: their own), newest first, with search, status filter and who made each; the newest 25 and **Show more** (`show`, 25 more each time; `ConfigboxStorefrontCommerceHelper::getShowCount()`, `makePaging()`), search and filters over all of them |
| approvals | orders above a colleague's limit that wait for this person - only for approvers and administrators |
| addresses | the address book: add, edit, make default, remove; below it the person's time zone card (`timezone_card.php`) and - for somebody without a company account - the preferred currency card (`currency_card.php`; the view's `$currencyTab` says which tab holds it, the form posts `act=currency` to that tab) |
| company | the company, the person's role and limits, the company's preferred currency (`currency_card.php`), the people, the form to add a colleague - or, without a company, the set-up form (open) or the request (on request) |
| activity | what the person's AI assistants did in their name: `ConfigboxViewAccountagentactivity::getPanelHtml(false)`, the block the partner area shows at `/partner-area/activity` |
| agents | only while customers' AI agents are switched on (`ConfigboxAgentAccess::isSwitchedOn()`): how to connect an assistant (`ConfigboxViewAgentaccess`) |
| security | only where `ConfigboxAccountSecurity::isAvailable()`: password, authenticator app, backup codes, passkeys ([Account security](com_configbox_account_security.md)) |

The tab row is `ConfigboxStorefrontCommerceHelper::renderAreaTabs()` (markup
`views/commerce2partner/tmpl/tabs.php`, included through `KenedoView::findPartPath()`, so a copy in
`data/customization/templates/commerce2partner/tabs.php` replaces it), shared with the partner area. Every tab is a link with
`aria-current="page"` on the current one; numbers (`$tabCounts`) sit next to the label.
`configbox/storefrontarea::initTabsEach` fits it to the width (Priority+): all tabs when they fit;
otherwise the tabs that do not fit are hidden in the row and copied into a "More" disclosure (button
with `aria-expanded`, a list of real links; Escape closes and returns focus, arrow keys move, a click
outside or tabbing out closes), the current tab always kept in the row; below 768 px or with room for
fewer than three tabs (`.is-compact`) the row is replaced by one full-width button that names the
current tab and lists every tab. The numbers of the tabs in the menu add up on the button. Whether the tabs fit is measured, not derived from the window width: the row is measured again when its width or the host's type (font size, family, a web font arriving, a late stylesheet) changes - WordPress's Ollie theme, with 18.6 px body text, needs More at 1280 px. Without
script the row is one line that scrolls sideways with a fade at the edge. Copies in the menu carry
`.c2p-tabs-menu-link`, not `.c2p-tab`, so tab selectors stay unique. Spec:
`tests/specs/frontend/customer-area-tabs-responsive.spec.ts`.

The quote and order pages are the shared `commerce2quote` / `commerce2order` views; their *Back*
leads into whichever area the reader belongs to. The order page shows its number, order date, who
ordered it ("You", the colleague's name, with the assistant when one placed it) and who approved it,
status and payment as badges; *Back* sits at the top right and under the order next to the PDF.
*Continue shopping* is offered only on the thank-you page ("Thank you, we have received your order")
straight after the checkout. It is in the storefront design (`storefront.css` + `commerce2-checkout.css`,
shared with the Commerce checkout), so it follows the store's colour scheme, light and dark. The old entry points -
`controller=commerce2company`, `commerce2quotes`, `commerce2addresses` without a cart - redirect
into the area, so existing links keep working.

The company tab carries a hidden `.commerce2-company-invite-hook[data-hook="company-invitations"]`
below the people list: the place where a company administrator's own invitations would plug in.
Nothing is built behind it; the store invites people from the back office
([Invitations](com_configbox_invitations.md)).

### Addresses

Below the area's menu item, or below the word `customer-area` where there is none:

| Address | What it is |
|---|---|
| `…/customer-area` | overview |
| `…/customer-area/quotes`, `/orders`, `/approvals`, `/addresses`, `/company`, `/activity` | the tabs |
| `…/customer-area/quotes/12`, `/orders/7` | a quote, an order (`/pdf` below it for the document) |
| `…/customer-area/addresses/edit/3` | the address form |
| `…/company-request` | the request page for visitors |

Every word is translated through `ConfigboxCommerce2Partner::PATH_WORDS`
(`/de/kundenbereich/adressen`); when parsing, `isPathWord()` accepts the language's word and the
English one.

### Menu items

`tools/setup-customer-area.php` in the Joomla project (re-runnable) adds *Customer area* /
*Kundenbereich* to the storefront's utility menu and a hidden item for the request page. Other
hosts link the two views themselves: `view=commerce2customer` and `view=commerce2customerrequest`.

## Customer fields on the Company tab's forms

The set-up form and the request form follow Settings → Customer fields, *Account* column, through
`ConfigboxStorefrontCommerceHelper::getAccountFieldModes()` - like the partner customer form and the
address book. `getRequestFields()` maps `tax_id`, `address_line1/2`, `postal_code`, `state_id` and
`company_phone` (`REQUEST_FIELD_MODES`): hidden fields are left out, the rest are needed as the
column says; the state follows only "hidden" and stays optional, because `cbx_shop_request_company_account` cannot name one. Company name, city, country, contact and
the two texts keep their own rule. `getRequestFields(false)` gives every field - the back office
and the store's e-mail use it to show what was once asked. `ConfigboxCommerce2Mandate::createCompany()`
applies the VAT ID's mode (issue on `company_tax_id`), so the set-up form and
`cbx_shop_request_company_account` refuse alike.

## Members: role, limits and AI agents

`ConfigboxCommerce2Mandate::setMemberMandate()` is the one rule for a member's role, both limits and
`agents_allowed`: it collects issues per field (`member_role`, `order_limit_net`,
`order_limit_month_net`, `agents_allowed`, and the last administrator on `member_role`). It changes
people who belong to the company only: for anybody else it refuses with "That person does not belong
to this company." (`COMMERCE2_COMPANY_NOT_A_MEMBER_STAFF`) before it looks at a field. Adding a colleague
is `saveMember()`'s matter (it checks who may join). Callers:
`saveMember()` (the Company tab; `member_party_id` edits an existing member instead of adding by
e-mail) and `setMemberMandateByStaff()` (the back office, `ConfigboxControllerCompanies::saveMemberMandate`,
JSON with `issues` and the refreshed list; refused for sales partners and for regional sales
managers; logged with the staff user's id). The companyusers model shows `member_role`,
`member_limits` and `member_agents` as list columns. There is no member webhook event to fire.

The Company tab's **Edit** (and the partner's **Add a customer** / **Edit**) open the server's own form in
a Bootstrap 5 dialog: `assets/javascript/formmodal.js` fetches the link's page with
`output_mode=view_only`, takes the form named by `data-form-modal` out of it, gives its ids a suffix
(so it never clashes with the page's own empty form; label `for`, `aria-*` and the address cascade's
`data-*-select-id` follow) and shows it inside the view. Sending stays `configbox/xhrforms`', which
dispatches `cb:xhrform-saved` on the form and waits for the dialog to close before it puts the fresh
view in. Without the script the links lead to the form on the page, as before.

## Suspending and removing members (3.8.235)

- **Suspend / Reactivate** (`commerce2company.suspendMember` / `reactivateMember`,
  `ConfigboxCommerce2Mandate::suspendMember()` / `reactivateMember()`): `suspended_at` and
  `suspended_by_party_id` on the `works_at` row, written with explicit SQL (NULL to lift). Not on
  oneself; never the last ACTIVE administrator - `countAdmins()` counts only active ones, and a
  suspended administrator cannot administer (`assertAdmin()`). Fires `member.changed` with
  `suspendedAt`. Staff lift it from the Employees list (`companies.liftMemberSuspension`,
  `liftSuspensionByStaff()`, logged with the staff user).
- **The gates** read `ConfigboxCommerce2Mandate::isSuspendedPlatformUser()` (one query per request,
  memoised): `ConfigboxLoginHelper::attemptSignIn()` after the password passed (`SIGNIN_SUSPENDED`,
  the sign-in endpoint answers 403 `ACCOUNT_SUSPENDED` on `password`, the OAuth card says it too),
  `completeSignIn()` (second step, passkey), `ConfigboxUserHelper::loginUser()` (invitations,
  PunchOut), `onLoginUser()` (Joomla's own login page) and `syncWithPlatformUser()` - which runs on
  every storefront request on Joomla, WordPress and Magento and signs a suspended account out with the
  reason as a message. `ConfigboxApiTokenHelper::verify()` refuses tokens bound to a suspended
  customer (API keys, OAuth access tokens, MCP). Suspended approvers get no approval e-mails.
- **Remove** (`removeMember()`), in one transaction: the member's quotes and orders get the
  administrator as `author_party_id`, and as `customer_party_id` where it was the member and no sales
  partner raised it; `handed_over_from_party_id` / `handed_over_at` record the maker (written once);
  `created_by_party_id` is left as it was, so monthly limits keep counting what each person ordered.
  The company's machine accesses the member owned get the administrator as owner; the membership row
  is deleted. Afterwards the member's API tokens, OAuth refresh tokens, unused codes and own machine
  clients are revoked and their personal machine accesses ended. `getHandoverCounts()` counts with the
  same condition, for the confirmation (`describeRemoval()`). Lists show "<maker>, handed over to you"
  (`ConfigboxAgentAccess::getAuthorLine()`); an approval decided later is mailed to the administrator,
  not the leaver. The leaver's shop login, open carts and agent log stay theirs (history). The back
  office's Employees list Remove (`ConfigboxModelCompanyusers::delete()`) goes through
  `removeMemberByStaff()` first: the same hand-over, to the company's first other active administrator,
  refused when there is none.
- A page request that `syncWithPlatformUser()` signs out is redirected to itself (GET, not XHR): the
  host drew the header with the account it had already loaded, and the message shows on the signed-out
  page.
- The dialogs use `backdrop: 'static'` - a click beside a long form does not throw it away; Escape,
  Cancel and the cross close it. After a save the focus goes to the same row's link in the fresh view
  (`cb:xhrform-replaced`).

## Company change requests (sales partners)

## Company change requests (sales partners and direct customers' company accounts)

`ConfigboxCommerce2CompanyChange` (`helpers/commerce2companychange.php`) keeps requests in
`#__cbx_company_change_request` (migration 3.8.85): `status` pending | applied | declined |
withdrawn, `proposed_values` / `previous_values` / `applied_values` as JSON, `message`,
`decision_note`, `via_agent`. Only the fields that differ are kept; a new request replaces the open
one. `#__cbx_company.change_requested` mirrors "one waits" for the list's badge and filter
(`filter_company$change_requested`); the company model's `store()` leaves it alone.

- Who may ask: anybody of an approved sales partner; for a `direct_customer` company the company
  account's administrators only (`ConfigboxControllerCommerce2customer::getCompanyForChangeRequest()`).
  `ConfigboxCommerce2CompanyChange::isPossibleFor()` takes both kinds; `getFields($companyType)` gives a
  direct customer the partner profile without `PARTNER_ONLY_FIELDS` (`sales_region`), and only the
  locked company name is required for it (the partner application's field modes do not apply).
- Partner area: `controller=commerce2partner&tab=company`, `act=change-request|change-withdraw`.
- Customer area: `controller=commerce2customer&tab=company`, the same two `act`s.
- Storefront UI, shared by both areas: `views/commerce2customer/tmpl/company_change.php`, rendered three
  times by each Company tab (the customer area with `renderView()`, the partner area with
  `renderPartOf('commerce2customer', 'company_change')`), each time with `$this->changePart` = `button` ("Edit company details" in the company card's head), `status` (the
  newest request; "Change requested on … - waiting for review", applied, declined; Withdraw and
  "Change the request") and `dialog` (a Bootstrap 5 modal holding the form). The views set
  `changeRequest`, `changeSections`, `changeFieldsBySection`, `changeValues`, `countries`,
  `urlRequestChange`, `urlWithdrawChange`, `mayRequestChange`. `configbox/commerce2companychange`
  opens the dialog (`[data-c2p-dialog="<modal id>"]`, Bootstrap by import, native events) and clears
  the backdrop when `configbox/xhrforms` replaces the view after a successful send; a refused send
  is marked inside the still open dialog.
- Back office: the request registry's `company_change` card (`ConfigboxCommerce2CustomerArea`), the
  company form's panel (`views/company/tmpl/changerequest.php`) - the form opens prefilled unless
  `change_view=current`, and a save that carries `apply_change_request` = the open id applies it
  (`ConfigboxControllerCompanies::afterStore()`); `declineChangeRequest` (JSON with `ajax=1`).
  Regional sales managers need the `requests` switch.
- E-mails: `ConfigboxCommerce2PartnerMail::notifyStoreOfChangeRequest()` (to the deciders of the
  kind `company_change` in `approval_recipients`)
  and `notifyPartnerOfChangeDecision()` - which points a direct customer to the customer area's
  Company tab and a partner to the partner area's. The back office texts (panel, Account requests
  card) say "customer" instead of "partner" for a `direct_customer` company. A regional sales
  manager neither sees nor decides a direct customer's request (they are outside the partner scope).
- Schema: none needed for direct customers - the table is keyed by `company_id` and
  `change_requested` is on every company.
- MCP: `cbx_shop_get_company_details`, `cbx_shop_request_company_change` (partners only; removed
  with the rest of the partner tools when sales partners are off).

## Test seam

`controller=testautomation`: `setCommerce2CompanyAccounts`, `applyCommerce2CompanyAccount`,
`decideCommerce2CompanyRequest`, `resetCommerce2CompanyAccount`, `seedCommerce2CustomerArea` - the
apply and decide tasks answer with the e-mails they sent. Specs in the Joomla project:
`tests/specs/frontend/commerce2-customer-area.spec.ts`,
`tests/specs/frontend/commerce2-company-members-edit.spec.ts` (members, agents, customer fields) and
`tests/specs/backend/company-change-requests.spec.ts`.

## Not built

- Invitations sent by a company's own administrator from the Company tab (hook only, see above).
- Storefront adapters for WordPress and Magento beyond what the shared views give them.
