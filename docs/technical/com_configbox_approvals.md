# Approvals - one model, account recipients, website groups

> **Audience:** developers · **Since:** 3.8.162 (accounts only since 3.8.285) · **Last reviewed:** 2026-12-14

Everything in the store that waits for somebody's yes or no goes through one model,
`ConfigboxApprovals` (`helpers/approvals.php`). The back-office screens and panels (Account
requests, the company form's change requests, Orders' held agent orders, a quote's price release),
the storefront page **Approvals** (`view=approvals`) and the customer area's Approvals tab are
shortcuts to it: they list with `getPending()` / `getItem()` and decide with `decide()`. The
services that do the actual work (`ConfigboxCommerce2Partner`, `ConfigboxCommerce2CustomerArea`,
`ConfigboxAgentAccess`, `ConfigboxCommerce2Quote`, `ConfigboxMachineAccess`, ...) are unchanged and
are only called from there.

## The kinds

| Type (`TYPE_*`) | What waits | Scope | Who may decide |
|---|---|---|---|
| `sales_partner` | A company's request to become a sales partner | store | holders of the approvals permission; a regional sales manager (RSM) only for requests in their territory and while the store lets RSMs decide requests |
| `direct_customer` | A request for a company account | store | holders of the permission; RSMs: no |
| `company_change` | A company's request to change its details | store | holders; an RSM for their own partners' companies |
| `ai_agent` | A request to use an AI agent | store | holders; an RSM where the agent settings let the customer's RSM decide (`ConfigboxAgentAccess::mayDecideRequest()`) |
| `machine_access` | A request for system access (job Z) | store | holders, through `ConfigboxMachineAccess::mayDecide()` - only when that class exists (`machineAccessIsInstalled()`) |
| `agent_order` | An order an AI agent placed, held for the store | store | holders; RSMs: no |
| `price_release` | A quote waiting for prices (manual pricing) | store | holders of **Price quotes** (`price_quotes`, not `approvals`); an RSM for their own partners' quotes while the switch `release_prices` is on (`ConfigboxQuotePricing::mayPriceQuote()`). Approve = release the prices; decline = decline for good or return for changes, with a required message. See [Manual pricing](com_configbox_quote_pricing.md) |
| `company_order` | A company member's order above the company's limit | company | the company's approvers (`ConfigboxCommerce2Mandate::getDecisionBlocker()`) - never the store |

`getBlocker($type, $row)` is the single "may this person decide this one" rule; `getPending()`
lists only items without a blocker, so the page shows exactly what its reader may decide.

Each kind names the permission that decides it (`getTypes()` key `capability`): `approvals` for all
store kinds except `price_release`, which is decided by `price_quotes` (3.8.190);
`mayDecideKind($definition)` asks the right one.

## Deciding - first decision wins

`decide($type, $id, $approve, $note, $options)`:

1. takes a MySQL `GET_LOCK('cbx_approval_<type>_<id>')`,
2. re-reads the item (`getState()`); if it is no longer pending it throws
   `ConfigboxApprovalDecidedException` - a `KenedoValidationException` whose message is
   "This was already decided by <name> on <date>." (`describeDecided()`), with the state on `->state`,
3. checks `getBlocker()` again,
4. runs the kind's service and releases the lock.

Options: `mode` (new | existing) and `existing_partner_id` / `company_name` for account requests,
`unit_prices` / `valid_until` for a price release, `outcome` (`declined` | `returned`) for a quote
request answered without prices, `reason` for the log. Every surface calls it the same way, so a
page decision and a back-office decision leave the same record (pinned by APPR-06).

**`price_release` declined** runs `Commerce2QuoteService::decline($id, $note, $outcome, $userId)`:
the note is the message to the buyer and is required; `declined` is final (the buyer may copy the
quote into a new request), `returned` lets the buyer amend the same quote (next revision). `getState()`
reports both as outcome `declined`, with `declined_at` / `declined_by_user_id`. Details:
[Manual pricing](com_configbox_quote_pricing.md).

`actAs($platformUserId)` makes a process without a signed-in user decide as somebody (test
automation); it also narrows `ConfigboxCommerce2ManagerScope` for that user.

**Who decided, and where (3.8.710).** A decision records its decider's id and whether it was made in
the back office: `decided_in_back_office` on `#__cbx_company_user`, `#__cbx_company_change_request`,
`#__cbx_agent_request` and `#__cbx_machine_access`, `store_approval_decided_in_back_office` on
`#__cbx_quote` (and on `#__cbx_order`, copied with the decider). `decidesInBackOffice()` is true in a
back-office request (`isAdminArea()`) unless somebody is acted for; there `getDeciderUserId()` is
`ConfigboxBackOfficeAccounts::getCurrentUserId()`, anywhere else the website account
(`getCurrentUserId()`). `runDecision()` writes the marker after every decision
(`recordWhereDecided()`), and `getState()` / `getHistory()` name the decider with `getDeciderName()`:
the back office's users for 1, the website accounts for 0 and for NULL (decisions from before 3.8.710,
not guessed back). This matters on **Magento**, whose admin users and customers have ids of their own:
an admin user and a customer can have the same number. On Joomla and WordPress both lookups name the same account; the marker is
set there too. A price release records its own (`released_in_back_office`, 3.8.570, set only where the
back office has users of its own), and so does a declined or returned quote request
(`declined_in_back_office`, 3.8.962); a company's order is decided by a party
(`approval_decided_by_party_id`), which needs no marker.

## The permission

Each kind has its right: `customers:approve` for account and sales partner requests and the use of AI agents, `orders:approve` for
the orders of AI agents, `quotes:price` for prices (`ApprovalTypes::PERMISSIONS`; a kind a store adds names its own).
`StoreDeciders::mayDecide($accountId, $kind)` is true for whoever holds the right and for whoever is **named for that
kind** under Permissions › Who handles what. Full administrators always. See [permissions](com_configbox_permissions.md) §4.

- Being named opens that kind only. A person named for AI agent use cannot decide a sales partner request.
- Only somebody who holds the right themselves can name others for it (`NamingRights`).

## Recipients

`ConfigboxApprovalRecipients` (`helpers/approvalrecipients.php`), setting `approval_recipients` in
the Commerce settings store: JSON `{row: {users: [ids]}}` - **accounts only since 3.8.285**. Row
`default` ("Every kind") is used by every kind that names nobody of its own.

**`price_release` is not told through this setting any more (3.8.190).** `resolve('price_release')`
delegates to `ConfigboxQuotePricing::getRecipients(null)`, the form has no row for it, and the
settings **Who prices requested quotes** / **People who price quotes** (Permissions › Who handles what) decide who
is told - the partner's RSM or the chosen accounts. `NO_FALLBACK` still names the kind, so a stale
row could never fall back to **Every kind**.

- `resolve($type)` → one recipient per listed, unblocked account: `email`, `name`, `platformUserId`,
  `canDecide` (always true for a listed account), `language`, `zone` (time zone).
- `notify($type, $send)` sends one e-mail per recipient, switching KText to the recipient's language
  and the recipient's time zone while `$send($recipient)` builds and sends it. The footer
  (`getMailFooter()`) links the page and says "whoever decides first decides".
- `setConfig()` writes the lists **and syncs the website group** (`syncGroup()`): an account added
  goes into the group of the role `store_approvers` (`placeInGroup()` →
  `ConfigboxSetupGroups::addAutomatically()`, noted in `#__cbx_website_group_auto`), an account on
  no list any more leaves it (`releaseFromGroup()`) - only when the note says the store put it
  there, and not while it is a quote pricer in the same group. A Super User is placed only when a
  Super User saves (the bulk tool's rule). `getListGroupId()` honours an explicit **None** (system
  variable set to '').
  `ConfigboxQuotePricing::setAccountIds()` does the same for `quote_pricers` and the role `pricers`.
- The old settings `partner_notify_emails`, `company_request_notify_emails`, `agent_notify_emails`
  are invisible aliases: reading gives the addresses of their row's accounts (`getLegacyList()`),
  writing sets the row (`setLegacyList()`): an address becomes the account with that address. The
  settings API refuses an address of no account (`APPROVALS_RECIPIENTS_NO_ACCOUNT`, in
  `ConfigboxCommerce2SettingsFields::storeLegacyList()`); `setLegacyList()` called directly drops it
  and logs a warning. The property refuses rows with `groups` or `emails`
  (`APPROVALS_RECIPIENTS_ACCOUNTS_ONLY`).

### The form

Permissions › Who handles what. On the settings record it is the property type `approvalrecipients`, which the screen Settings
does not show
(`src/Framework/Properties/Types/ApprovalrecipientsProperty.php`, template `tmpl/approvalrecipients.php`): one
list per row - **Every kind**, then the store kinds in use (`inUse`) and any kind that names
somebody. Each list is the shared partial `tmpl/accountlist.php` (also used by `quotepricers`):
the accounts with **Remove**, and **Add**, a remote Tom Select (`data-picker-search-url` → admin
controller `adminpicker`, task `accounts` → `ConfigboxApprovalRecipients::searchAccounts()` →
the optional platform method `searchPlatformUsers($term, $limit)`, on every platform; without the method it filters the accounts that hold the permission). `assets/javascript/properties/accountList.js`
adds and removes hidden inputs; Save writes. On Magento the task is `staffaccounts`, which finds the admin users whose role
opens CBX ([permissions](com_configbox_permissions.md) §4). The form posts `[__rows][]` for the rows it shows, so
a save keeps the rows of kinds not in use (`getDataFromRequest()` merges); an API write replaces the
whole map.

**Website group for approvers** (`website_group_store_approvers`, system variable
`setup_platform_group_store_approvers`, Joomla and WordPress only) is one dropdown of
`getGroupChoices()` - the platform's groups in tree order with "— " per level (`listPlatformGroups()`
depth; WordPress roles are flat). `searchable` makes it a Tom Select with a search field; the
chosen entry is rendered without the dashes (`configbox/tomselect`, `TREE_INDENT`). A dropdown
property's `helpText` renders the note under it. Changing it puts everybody listed into the new group
(`placeAllInGroup()`) and re-runs `ConfigboxSetupGroups::ensureAccessLevels()`; the old group keeps
its members. The same for `website_group_pricers` (Settings › Quotes). The company approvers' group
is `website_group_approvers`, labelled **Website group for company approvers**.

### The move to accounts only (3.8.285)

`convertToAccountsOnly()`, run by `helpers/updates/3.8.285.php` and testautomation
`approvalsProbe&action=convert`: per row, an e-mail address of an unblocked account becomes that
account; a group becomes its members who could decide (`mayDecideStore()`, not every member -
`getPlatformGroupMemberIds()` is recursive and Registered would list every customer); other
addresses are dropped and logged (`warning`). Everybody listed then goes into the approvers' group.
What was converted and dropped is kept in the system variable
`approval_recipients_conversion_notice` and shown once at the top of the form
(`getConversionNotice()`, `clearConversionNotice()`). Idempotent: a setting without `groups` and
`emails` is left alone.

`importLegacyLists()` (3.8.162, fresh installs and old upgrades) writes the old e-mail lists as raw
rows; 3.8.285 then converts them, so the notice covers them too.

The RSM override of AI agent requests stays: a request decided by the customer's RSM goes to the
RSM (`forAddress()`), not to the recipients.

## Website groups and access levels

`ConfigboxSetupGroups` (`helpers/setupgroups.php`) - extended from the setup checklist's groups:

| Role | Joomla group (default title) | Parent | Holds the permission |
|---|---|---|---|
| `customers` | Direct customers | Registered (com_users' "New User Registration Group" if that is no admin group) | no |
| `partners` | Sales partners | Registered | no |
| `approvers` | Approvers - companies' approvers | Registered | no |
| `store_approvers` | Store approvers | Approvers | yes |
| `pricers` | Quote pricing (3.8.190) | Registered | **Price quotes** only |
| `staff` | Store staff (an existing "CBX Back Office" is reused) | Public | yes, and **Price quotes** |
| `managers` | Regional sales managers | Public | yes, and **Price quotes** |

The back-office groups stay under Public with explicit grants (least privilege, the design of the
regional-manager work). Because Public may not sign in on the website, the setup gives `staff` and
`managers` `core.login.site` (`grantSiteLogin()`), so they can use the Approvals page.

Access levels (`ensureAccessLevels()`): **Sales partners** [partners, Super Users], **Direct
customers** [customers, Super Users], **Approvers** [approvers, store_approvers, staff, managers,
Super Users], **Quote pricing** [pricers, staff, managers, Super Users]. Their ids are kept in
system vars `setup_platform_level_<role>`. `ensureAll()` also seeds `price_quotes` once for pricers,
staff and managers (`grantedPricing` in its result).

**Missing parent:** a role whose parent group is not there is skipped and logged, the roles are kept
in `setup_groups_missing_parent`, and the setup check `platform-groups` says what to do. Nothing
fails.

`ensureAll()` runs on install/upgrade (3.8.162) for every role; the checklist's button
(`createMissing()`) for the roles the store's switches want.

### Settings and assignment

Settings › Approvals › **Website group for approvers / sales partners / direct customers / company
approvers** choose the group per role (`store_approvers`, `partners`, `customers`, `approvers`;
Joomla and WordPress; stored in `setup_platform_group_<role>`). The group of the role `pricers` is
chosen in Settings › Quotes, **Website group for quote pricing**. The lists put their accounts into
the `store_approvers` / `pricers` group (see Recipients), for the menu item only. Being named decides the one kind and nothing
else, so a group that gives permissions of its own - as a new store's *Store approvers* does - takes nobody who is only named:
they join the group *Approvers*, which has none (`ListWebsiteGroups::getKindForNamed()`). An account gets its
group(s) when it is created (`ConfigboxUserHelper::registerPlatformUser()`, unless
`$assignGroupsOnCreation` is off - a partner applicant gets none until approved) and at every sign-in
(`applyToAccount()`): partner employees → partners, company members → customers, a company's
approver or administrator → approvers too. Back-office accounts are never touched.

A visitor applying on the sales partner request page is registered AND signed in with the placement
suspended (`ConfigboxSetupGroups::$suspended`), because that sign-in runs before the request is filed
and would otherwise make them a direct customer (fixed 3.8.225; RJ-01 pins "only Registered").

**What the store gave by itself** (3.8.225, `#__cbx_website_group_auto`): `applyToAccount()` and the
backfill note every membership they ADD (the account was not in the group). Groups are otherwise
never taken away, with one exception: when somebody becomes a sales partner's person
(`ConfigboxCommerce2Partner::addPersonParty()` → `ConfigboxSetupGroups::onBecamePartner()`), the
*Direct customers* membership the store noted is taken away and *Sales partners* is given at once.
How a membership given by hand is told apart: it has no note - given by an administrator before the
store placed the account, or older than 3.8.225 (nothing is backfilled) - and an administrator's own
change clears the note: the bulk actions Add to / Remove from website group
(`ConfigboxGroupAssignment`), and saving the account in the website's own user screen (Joomla's
Users, `ConfigboxUserHelper::onAfterStoreUser()` in the administrator). RJ-16 pins both cases.

### Backfill

`ConfigboxGroupBackfill::run($dryRun)`, CLI `configbox:groups:backfill [--dry-run]`, run once by
3.8.162. Certain only: approved partner's employee → partners; company member → customers (+
approvers for approver/admin); an account with a quote, an order (also from before Commerce 2) or a
saved address → customers. Applicants get nothing; admins, back-office and blocked accounts are
skipped; the rest is "uncertain" - listed in the report (`groups_backfill_report`) and by the setup
check `groups-backfill`.

## The storefront page

Controller `ConfigboxControllerApprovals`, view `views/approvals` (menu type "Approvals"),
`assets/javascript/approvals.js`, `assets/css/approvals.css`. A visitor is sent to sign in; Commerce
off shows the area as unavailable. `getTabDefinitions()` sorts the kinds of `getPending()` into tabs (`kind=` takes a
tab's key or a kind; `kind=decided` shows `getHistory()`), `describeItem()` adds what a row shows. Rows, steps and
sending are `assets/javascript/requestRows.js`, which the back office's Account requests uses too: the answer is JSON
(`ConfigboxXhrFormHelper`, `cb_form_token`), the row becomes a line and no page is fetched. A quote has **Release prices
to the customer**, **Return for changes** and **Decline**; the last two ask for the reason in a second step (required for
a quote). `act=adjust` ("Save for later") stores prices, discount and note without deciding.

**A new company** (`company_choice=new`): `act=company_form` renders the view `companyrequestform` for the dialog
(`assets/javascript/companyRequestForm.js`); it posts to the same `decide` with the company's fields.
`ConfigboxCompanyFromRequest` (`helpers/companyfromrequest.php`) drafts the company from the request, lists the fields
(`ConfigboxModelCompany`'s, a store's own included) and stores it through the model's store pipeline.
`ConfigboxApprovals::decide()` calls it while the request is locked, so a company exists only with its approval. A post
without the company's fields still makes the company from the request alone. **Look at it in full** opens
the pricing page (`ConfigboxQuotePricing::getPageLink($id)`), where the prices can be changed. The setup checklist's menu button
creates the menu item with the access level Approvers (`ConfigboxSetupMenu`, page `approvals`).

**Magento** has no menu items of this kind: customers do not decide there.

## Setup checks

| Key | When |
|---|---|
| `notify-partner-requests`, `notify-company-requests`, `notify-agent` | the kind applies and nobody who may decide is told (e-mail-only addresses do not count) |
| `approvals-permission` | no group holds "Decide approvals" |
| `approvals-recipients` | accounts on the lists (or among the quote pricers) are blocked or gone (3.8.285; before: e-mail-only recipients) |
| `quote-pricers` | quotes can wait for prices and **People who price quotes** names nobody (3.8.190) |
| `platform-groups` | a group or access level is missing, or could not be made for want of its parent |
| `groups-backfill` | accounts the backfill could not place (up to 20 listed) |
| `menu-items` | the Approvals page (or the Quotes pricing page, key `quote_pricing`) has no menu item |

## Platforms

All approval methods are **optional** platform methods, asked through `method_exists` - the
platform interface is unchanged.

### Joomla

Implemented: `canPlatformUser`, `getPlatformUsersWithCapability`, `getPlatformGroupMemberIds`,
`getPlatformUserContact`, `getPlatformUserIdByEmail`, `isPlatformBackOfficeUser`,
`listPlatformUserIds`, `seedCapability`, `grantSiteLogin`, `isCapabilityGrantedToAnyGroup`,
`ensurePlatformAccessLevel`, `getPlatformAccessLevelTitle`, `findSetupGroupParent`.

### WordPress

Groups are roles. Implemented: roles `cbx_approver`, `cbx_store_approver` (`read` +
`configbox_approvals`) and `cbx_quote_pricer` (`read` + `configbox_price_quotes`, 3.8.190), `canPlatformUser` (capability `configbox_<capability>`,
`manage_options` holds all; before any role decides it, `edit_pages` does), the user look-ups,
`seedCapability`, `isCapabilityGrantedToAnyGroup`. WordPress has no access levels: a menu entry the
setup checklist makes carries its audience as a class (`cbx-audience-approvers` for the Approvals page),
`KenedoPlatformWordpress::showsSetupMenuAudience()` says whether the visitor belongs to it, and the
cbx-wordpress adapter hides the entry from everybody else. The backfill is
`wp configbox groups-backfill [--dry-run]`. Tested by cbx-wordpress
`tests/e2e/specs/approvals.frontend.spec.ts` (block theme; classic menus and Polylang have not run).

### Magento 2

Admin users decide, in the back office or on the website's Approvals page (below): by the right in their role, or named under Who handles what
([permissions](com_configbox_permissions.md) §4). A Magento customer belongs to exactly one customer group, which
ConfigBox already uses for prices, so website groups are not assigned there and the settings are hidden. Customers
have no rights in CBX. The customer attribute "ConfigBox permissions" of versions before 4.2 gives none; the update names
on the dashboard who had one and has no admin user who may do the same.

#### The staff sign in on the website

`src/Access/Website/`. The Approvals page and the pricing pages hand their request to
`StaffSignInController::serve($pageLink, $showPage)`. With `&staff=1`, or while somebody of the staff is signed in, it
answers in their place; every other visitor gets the page as before.

| Class | Does |
|---|---|
| `StaffPage` | The switch (`staff_website_signin` in the Commerce settings, on by default), the page's address, and where a mail to an admin user leads (`getMailUrl()`) |
| `StaffSignIn` | The steps: password, second step, the right to decide or to price. Outcomes are its constants |
| `StaffSession` | Who is signed in: ends after 30 minutes without activity, with a new password, with the right gone, when the user or the page is switched off |
| `StaffLimits` | The limits `signin` (per address), `staff_signin` (per user name) and `signin_second_step` (per user); five wrong codes end a sign-in |
| `StaffAtWork` | `runAs($userId, $work)`: the request works as this admin user, and nobody is the customer meanwhile |

`DecisionPlace` counts such a request as the back office, so a decision is recorded with the admin user and
`decided_in_back_office` = 1. The administration stays closed: the sign-in opens these pages only.

The host does the checking, through the optional interface `BackOfficeSignIn`
([platform interfaces](../customization/com_configbox_platform_interfaces.md)). On Magento
(`external/kenedo/platforms/magento2/staffsignin.php`):

- A wrong password counts for Magento's own lock (Admin › Security), and a locked user is refused.
- When Magento wants a CAPTCHA or a new password, the person is asked to sign in to the administration once.
- The second step is what Magento's two-factor module asks this user for: Google Authenticator (or any such app), the token
  of Authy, or a security key. A key works when the shop and the administration have the same domain. Duo returns to the
  administration, so it does not work here; the page says so. Without the module there is no second step.
- A network restriction of the administration (web server, firewall) does not cover this page.

To change it: the parts `password`, `code`, `refused` and `bar` in `<customization>/templates/staffsignin/`, a class of
the same path under `CbxCustom\Access\Website\`, and the events `onBeforeCbxStaffSignIn($userId, &$isAllowed)`,
`onAfterCbxStaffSignIn($userId)` and `onAfterCbxStaffSignOut($userId)`.

## Tests

`tests/specs/frontend/approvals.spec.ts` (APPR-01 … APPR-10), through the testautomation task
`approvalsProbe`. The lists, the group dropdown, the move to accounts and the API refusals:
`tests/specs/backend/approval-deciders.spec.ts` (APDEC-01 … APDEC-06); the setup assistant's
searchable role picker: `setup-assistant.spec.ts` SETUP-AS-07. The testautomation setters of the
old notify lists make a shop account for a spec's inbox address (`ensureNotifyAccounts()`), since
only accounts are told. Quotes waiting for prices: `tests/specs/frontend/quote-pricing.spec.ts` (QP-01 …
QP-13; QP-10 the Approvals page's Return for changes, QP-12 two REST answers at once). Applicants'
and partners' website groups and the release e-mail: `tests/specs/frontend/role-journeys.spec.ts`
(RJ-01, RJ-04, RJ-15, RJ-16).
