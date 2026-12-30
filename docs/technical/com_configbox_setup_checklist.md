# Setup checklist, direct-customer switch, platform groups and menu items

> **Audience:** developers · **Since:** 2026-12-13 · Admin guide:
> `docs/admin-guide/getting-started/set-up-the-store-the-checklist.md`

## Pieces

| | Where |
|---|---|
| The checks | `helpers/setupchecks.php` - `ConfigboxSetupChecks::getItems()` |
| Host user groups per kind of account | `helpers/setupgroups.php` - `ConfigboxSetupGroups` |
| Storefront menu items | `helpers/setupmenu.php` - `ConfigboxSetupMenu` |
| Dashboard card | `views/admindashboard` (template, view vars), `assets/javascript/dashboard.js` (`initSetupChecks`), `assets/css/dashboard.css` |
| Tasks | `src/Store/Controllers/Admin/DashboardController.php`: `ignoreSetupCheck` (key, ignored), `createPlatformGroups`, `createMenuItems` - JSON (`ConfigboxApiResponse`), POST only, with the session's form token (`ConfigboxFormTokenHelper`, `cb_form_token`; the card carries it as `data-form-token`, a missing or wrong one answers 403 and changes nothing), "Edit ConfigBox settings" required; groups also need a Super User |
| Host side | `InterfaceKenedoPlatform` "Store setup" methods; Joomla and WordPress implemented, Magento / standalone answer "not supported" |
| Direct-customer switch | `customers_enabled` (Commerce settings store, default `1`) - `ConfigboxCommerce2CustomerArea::isEnabled()` |

No migration: `customers_enabled` is a key of the Commerce key/value store with a code default, the
ignore list and the remembered groups are system variables (`setup_checks_ignored`,
`setup_platform_group_<role>`).

## Checks and the setup assistant

Every check is registered in `ConfigboxSetupChecks::CHECKS` (key => method, assistant step);
`getItems()` walks it, `runCheck($key)` makes one. Steps: `store-email` notifications; the three
notify checks, `approvals-permission`, `approvals-recipients` approvals; `quote-pricers` quotes;
`partner-order-pricing` partners; `platform-groups` and `groups-backfill` groups; `menu-items` menu;
`ai-assistant-key` assistant; `payment-methods` shop; `document-currencies`, `preferred-currencies`,
`unpayable-orders` none (about the store's data, not its setup). Each item carries `step` and
`skippedInAssistant`. Two checks came with the assistant: `ai-assistant-key` (Important: the
configurator advisor or product finder is on, `ConfigboxChatAdvisorHelper::getSettings()` has no
`apiKey`; link Settings › AI) and `payment-methods` (Important: the owner chose *Online shop* in the
assistant, the host does not own checkout, no published payment method; link the payment methods).
How a new check declares its step: `com_configbox_setup_assistant.md`.

`url-rewriting` (Important, step `procurement`, `'dashboard' => false`): the addresses under `/cbx-api/`
do not reach the shop. `ConfigboxUrlRewritingHelper::getStatus()` asks the site itself for `/cbx-api/`
(ConfigBox answers `application/problem+json`; anything else is the host's or the server's answer) and
falls back to the host's setting, `KenedoPlatform::isUrlRewritingOn()` (Joomla `sef` + `sef_rewrite`,
WordPress a permalink structure, Magento `web/seo/use_rewrites`, standalone null), when no answer comes.
A good answer is kept in the session for five minutes, a problem is asked again on every load. The
check is left out of `getItems()` (the dashboard's Store setup card) because the dashboard shows it on
the Health card (`ConfigboxModelDashboard::getIssues()`, key `url-rewriting`); the fix text is the
host's (`getFixText()`), the link the help article `getting-started/switch-on-url-rewriting.md` at the
host's section. The E2E suite provokes it through the system variable `url_rewriting_check_path`.

## Items

An item is the Health list's shape plus `level` (`important` / `recommended`), `why`, `fixTask`,
`ignored`. Only failing checks that apply are returned; ignored ones are returned too, flagged, and
the template hides them behind "Show ignored". Keys (the order of `CHECKS`): `store-email`, `store-website`, `site-address`,
`notify-partner-requests`, `notify-company-requests`, `notify-agent`, `partner-order-pricing`,
`document-currencies`, `preferred-currencies`, `approvals-permission`, `approvals-recipients`, `second-administrator`,
`quote-pricers`, `ai-assistant-key`, `payment-methods`, `platform-groups`, `groups-backfill`,
`unpayable-orders`, `menu-items`. Important ones sort first.

`partner-order-pricing` (Important) lists the active sales partners whose "May place orders" is on
while their quotes are priced on request (`ConfigboxCommerce2Partner::getPartnersWithOrderPricingConflict()`),
one `problemItems` entry per partner naming the level that decides (group may not see prices / own
setting / store setting); link: the Companies list filtered to sales partners. Such a partner cannot
order straight from the cart (`getOrderBlocker()`), only accept a quote once its prices are released
(`getPermissionOrderBlocker()` is all `Commerce2QuoteService::accept()` asks).

| Key | Level | When | Fix |
|---|---|---|---|
| `store-email` | important | Email Sales under Store Information is empty | link: Store Information |
| `store-website` | recommended | Shop Website under Store Information has another main domain than the shop's own address (`KenedoPlatform::getUrlBase()`; subdomains do not count, event `onConfigboxGetShopHosts` names more addresses). Not while the field is empty, nor on a development host that names a live one | link: Store Information |
| `site-address` | recommended | Joomla only: the setting **Shop address** names another host than the shop's own address (`www.` does not count, event `onConfigboxGetShopHosts` names more addresses). Not while the setting is empty. Also on a copy of the shop, whose job e-mails would link to the original | link: Settings › Address of your shop |
| `notify-partner-requests`, `notify-company-requests`, `notify-agent` | important | the kind applies and nobody who may decide it is told - its own row and the row `default` of `approval_recipients` (`ConfigboxApprovalRecipients::getDeciders()`); e-mail-only addresses do not count | link: Permissions › Who handles what |
| `approvals-permission` | recommended | Commerce on, and no role holds the right **Approve accounts** (`isCapabilityGrantedToAnyGroup()`, a platform without that method is skipped) | link: Permissions |
| `approvals-recipients` | recommended; important while requests wait that nobody else is told about | Commerce on, and somebody named under Who handles what cannot act: blocked, gone, or something they need is missing (`StuckRequests::getUnready()`, `ReadyCheck`) | link: Permissions |
| `second-administrator` | recommended | the store has exactly one full administrator who is not blocked: nobody could reset that person's sign-in | link: Permissions › People |
| `quote-pricers` | recommended | Commerce on, the kind `price_release` is in use (manual pricing, or quotes waiting), and **People who price quotes** (`quote_pricers`, `ConfigboxQuotePricing::getAccountIds()`) is empty (3.8.190) | link: Permissions › Who handles what |
| `platform-groups` | recommended | a group or access level is missing (the role `pricers` - group and level **Quote pricing** - included while Commerce is on), regional sales managers are outside their group, or a group could not be made for want of its parent (see below) | task `createPlatformGroups` |
| `groups-backfill` | recommended | Commerce on, groups available, and the last backfill report (`ConfigboxGroupBackfill::getLastReport()`) has uncertain accounts - the first 20 listed, then "and n more" pointing at `configbox:groups:backfill --dry-run` | link: the platform's user list (`getUserListUrl()`, else com_users) |
| `menu-items` | recommended | a storefront page has no menu item in a shown menu (the Approvals page and the Quotes pricing page, key `quote_pricing`, access level Quote pricing, included while Commerce is on) | task `createMenuItems` |

Recipient checks read the deciders per kind from the Approvals recipients (`approval_recipients`,
see `com_configbox_approvals.md`), not the pre-3.8.162 e-mail lists; the "goes to a hidden setting"
item is gone with them. A new kind of approval gets its row there, not a setting of its own.

**Missing parent (`platform-groups`).** The roles customers, partners and approvers belong under
Registered (com_users' "New User Registration Group" if that is no admin group), store_approvers
under approvers. When the parent is not there, `ensureAll()` / `createMissing()` skip the role and
log it, keep it in the system variable `setup_groups_missing_parent`, and nothing fails. The item
lists the role as missing with the extra text "It could not be made: the group Registered, which it
belongs under, is not there ..." telling the admin to make such a group (or set "New User
Registration Group"), then press the button again.

## "Direct customers off"

`ConfigboxCommerce2CustomerArea::isEnabled()` false (and Commerce on) gates: the request page
(visitor: `ConfigboxViewCommerce2Unavailable` reason `customers_off`; signed in: to the area),
`commerce2customer::apply`, `commerce2company::create`, the MCP tool `cbx_shop_request_company_account`
(withheld and refused), the sign-in page's "Open a customer account" (`ConfigboxLoginHelper::getRegisterLinks`),
the area's Company tab for non-members (kept for members and for a pending/declined request), the
queue's direct-customer kind (`hasQueue()` - kept while requests wait). The settings
`company_accounts_mode` / `company_request_notify_emails` (the latter an invisible legacy field since
3.8.162 - the recipients are `approval_recipients`) hide (appliesWhen `customers_enabled=1`) and
are not stored while off (`ConfigboxCommerce2SettingsFields::isDormantCustomerSetting`, the partner
rule's twin - `customers_enabled` has the group's lowest position so it is stored first).
`company_accounts_mode` has no `default` any more: a re-shown field would get it over the stored choice.

The Companies list's type filter offers no "Direct customer" (propdef `filterChoices`, read by the Kenedo dropdown's list filter only - the field still accepts and labels the value).

Not gated, on purpose: the customer area itself, orders and quotes, the shop's own registration page.

## What a platform implements

```php
supportsPlatformGroupSetup();                       // false: the checklist leaves groups out
findPlatformGroupForRole($role, array $titles);     // role: ConfigboxSetupGroups::ROLES - customers | partners | approvers | store_approvers | pricers | managers | staff
createPlatformGroupForRole($role, $title);
getPlatformGroupTitle($groupId);
addUserToPlatformGroup($platformUserId, $groupId);  // additive
isUserInPlatformGroup($platformUserId, $groupId);
// For the bulk website-group actions (com_configbox_bulk_group_assignment.md):
listPlatformGroups();                                // [{id, title, depth, backOffice}] ; [] = not supported
removeUserFromPlatformGroup($platformUserId, $groupId);
getPlatformGroupIdsOfUser($platformUserId);
getStorefrontMenuLanguages();                       // [] : the checklist leaves menu items out
storefrontMenuItemExists(array $page, $languageTag);
createStorefrontMenuItem(array $page, $languageTag, $title);
```

`$page` = `key` (partner_area, customer_area, cart, sign_in, log_out), `link` (ConfigBox's own link
or ''), `hostPage` (`login` / `logout` / '' - the host's own pages), `access` (`all`, `signed_in`,
`guests`).

**Joomla.** Groups: customers/partners under the com_users registration group (Registered);
managers/staff under Public with `core.login.admin`, `core.manage` on com_configbox (the permissions of CBX come from `Access\ReadyRoles`),
managers also `cbx.regionalmanager`, both in the view level Special (the same rules
`tools/setup-shared-accounts.php` gives its groups). Managers are found by the permission, the
others by title (translated, English, and "CBX Regional Managers" / "CBX Back Office"). Menus: one
language per Home item while the language filter is on, else `*`; an item counts only in a menu a
published `mod_menu` shows; new items go into the Home item's menu (note `configbox-setup`, alias
numbered when taken); an item of that language in an unshown menu is moved instead (address kept).
Items are Public except Log out (Registered) - an item that is a page's address must stay reachable.

**WordPress.** Groups are roles, and a group id is the role's slug (the remembered system variable
holds the slug; `getStoredGroupId()` keeps non-numeric ids as strings). Customers and partners are
the roles `cbx_direct_customer` / `cbx_sales_partner`, created with `read` only (like Subscriber).
Managers are found as the first role carrying `configbox_regional_manager` (normally the adapter's
`cbx_regional_manager`); staff as `cbx_back_office` (`edit_pages`, `configbox_settings` denied - the
role `tools/setup-shared-accounts.php` makes). Either is created with those capabilities when absent.
Any role is also found by its name (the titles the helper passes). `addUserToPlatformGroup` =
`WP_User::add_role` - added, never replacing. The sign-in hook is the adapter's `wp_login` handler
(`configbox_on_wp_login()`), which ConfigBox's own sign-in fires too; it skips accounts that may open
the back office (`edit_pages`), because unlike Joomla's storefront-only hook it also sees wp-admin
sign-ins.
Menu: the header's navigation. In a block theme that is the `wp_navigation` post the header template
part refers to (else the newest published); entries are appended as `core/navigation-link` blocks
(home-relative custom links), and Sign in / Log out is one `core/loginout` block - it reads Log in to
a guest, Log out (with WordPress's nonce) to a member, so either page counts as present when the
navigation has one. In a classic theme it is the menu at the `primary` location (else the first
registered), items via `wp_update_nav_menu_item()`; with Polylang one menu per language (location
`<location>___<slug>`). Entries the checklist adds carry the class `cbx-setup-menu`. Tested on the
block theme only (cbx-wordpress `tests/e2e/specs/setup-checklist.admin.spec.ts`); the classic-menu
and Polylang branches have not run anywhere yet, and WPML is not handled (a WPML site gets its
default language's menu only).
The legal pages (`'menu' => 'legal'` in `ConfigboxSetupMenu::getPages()`) go into the **footer** instead
(Joomla: a menu in the template position "footer"), `getFooterNavigation()`. Block theme: ConfigBox's own
navigation block in the footer template part (class `cbx-legal-navigation`, its links written in the block),
else a saved navigation the footer refers to (the owner's). A footer with neither (Twenty Twenty-Five writes
its navigations in place) gets that block appended at its end - in the footer the site shows (the owner's
edited one, else the theme's, saved as the site's own); nothing else in it changes, and a second run finds
the block and adds nothing. Not a new `wp_navigation` post: a header navigation without a `ref` shows
WordPress's newest one (Twenty Twenty-Five's does), so a new post would take over the header. Classic
theme: the menu at the registered location `footer` (else the first whose name contains "footer"), per
language with Polylang; a menu "Legal" is made and put there when the location has none. No footer to
add to: the header, as before. A legal page already in the header (earlier versions) counts as present.
Hiding (`setStorefrontMenuItemsVisible()`) covers both navigations. F15 (journeys) checks the footer.

**Magento: decided, not supported.** `supportsPlatformGroupSetup()` and `getStorefrontMenuLanguages()`
answer false / `[]`, so the checklist leaves both items out.
- **Groups:** a Magento customer has ONE customer group, and ConfigBox already uses it for prices (a
  company's Customer Group, group prices, prices on request). Moving accounts into a "customers" or
  "partners" group at sign-in would replace that group. Back-office access is Magento's admin roles with
  the ConfigBox ACL resources, set up in Magento's role editor.
- **Menu:** Magento has no generic storefront menu (the top menu is the category tree; header links are
  layout blocks).

## Accounts into their group

`ConfigboxUserHelper::onLoginUser` (Joomla's user plugin, every storefront sign-in) calls
`ConfigboxSetupGroups::applyToAccount()`: approved partner employee -> partners group, else (not an
applicant, direct customers on) -> customers group; a company's approver or administrator also ->
approvers; only groups remembered (Settings › Approvals › Website group for ...); additive except
for the Direct customers membership the store noted itself when the account becomes a sales partner
(3.8.225, `#__cbx_website_group_auto` - see com_configbox_approvals.md); back-office accounts untouched. Since 3.8.162 also on account creation
(`ConfigboxUserHelper::registerPlatformUser()`), and existing accounts are placed once by the
backfill (`configbox:groups:backfill [--dry-run]`, check `groups-backfill`) - see
`com_configbox_approvals.md`.
A sales partner applicant gets neither kind: the partner request page (`src/Customer/Controllers/Commerce2PartnerController.php`)
registers and signs them in with `ConfigboxSetupGroups::$suspended` set, and `applyToAccount()` leaves
an account with a pending or former partner record alone. On approval
(`ConfigboxCommerce2Partner::addPersonParty()`) `onBecamePartner()` takes back the noted Direct
customers membership (`leaveAutomatic('customers')`) and places the account at once. A note is cleared
by `forgetAutomatic()` whenever an administrator decides (bulk website-group actions, the setup
assistant's role pickers); saving the account in Joomla's Users screen deletes all its notes
(`ConfigboxUserHelper::onAfterStoreUser()`) - from then on the membership is theirs. Specs: RJ-01, RJ-04, RJ-16 (`tests/specs/frontend/role-journeys.spec.ts`).
WordPress calls it from its `wp_login` handler; Magento will from its own sign-in hook once it implements groups.

## Tests

`tests/specs/backend/setup-checklist.spec.ts` (SETUP-01 … SETUP-07);
`partner-order-pricing`: `tests/specs/backend/partner-order-pricing-conflict.spec.ts` (C2-ORD-PRC-06).
