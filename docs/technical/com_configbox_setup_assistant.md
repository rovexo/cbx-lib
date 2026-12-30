# The setup assistant - and how a check declares its step

> **Audience:** developers · **Code:** `helpers/setupassistant.php` (`ConfigboxSetupAssistant`),
> `helpers/setupchecks.php` (`ConfigboxSetupChecks::CHECKS`), `src/Assistant/Controllers/Admin/SetupAssistantController.php`,
> `views/adminsetupassistant`, `assets/javascript/setupAssistant.js`, `assets/css/setupassistant.css`
> · **Specs:** `tests/specs/backend/setup-assistant.spec.ts`, `setup-assistant-shortcuts.spec.ts`,
> `setup-assistant-recommendations.spec.ts`, `setup-assistant-ai-provider.spec.ts`, `setup-assistant-guide.spec.ts`,
> `setup-assistant-redesign.spec.ts` · **Customization:** `docs/customization/com_configbox_setup_assistant_steps.md` · **Admin guide:**
> `docs/admin-guide/getting-started/run-the-setup-wizard.md` ("Set up the store": the procedure) and `getting-started/setup-assistant-step-by-step.md` (a section per step - the
> decision help every step's Read more opens) · **Since:** 2026-12-13, one procedure since 3.8.520

## What it is

One procedure in six phases (`getPhases()`: `store`, `legal`, `selling`, `people`, `ai`, `live`), one step
per page, `controller=adminsetupassistant&step=<key>`. The first-run wizard (`adminpostinstall`) is its first
phase now: `adminpostinstall`'s `display()` redirects to the assistant (its tasks stay for old links), and the
dashboard redirects there while `wantsWelcome()` (nobody welcomed yet, or an upgrade brought steps the store has
not seen). No step: the welcome (first time / upgrade, `getWelcomeKind()`), else the overview.

| Phase | Steps (key) |
|---|---|
| store | `aihelper`, `licence`, `business`, `prices` (classes in `classes/setup_steps/`), `features` |
| legal | `country`, `legal` (with the accessibility part), `eutax`, `invoices`, `privacy` |
| selling | `shop`, `quotes`, `procurement`, `bom` |
| people | `accounts` (groups + company accounts), `partners`, `roles` (who decides, who prices, who acts) |
| ai | `assistant`, `agents` |
| live | `menu`, `jobs`, `summary` |

Old keys still resolve (`resolveKey()`): `notifications` → `business`, `groups`/`companies` → `accounts`,
`approvals`/`recommendations` → `roles`, `accessibility` → `legal`; migration `3.8.520` rewrote stored states the
same way. Required: the store phase's steps except `aihelper`, and `shop` when the store sells online - `skipStep`
refuses them (409 `STEP_REQUIRED`). Readiness (`getProgress()`: `total`, `done`, `requiredLeft`, `readyToSell`,
per-phase counts) is the one end state shared by the summary step and the dashboard card.

Features (`FEATURE_*`): `shop`, `quotes`, `partners`, `companies`, `assistant`, `agents`, `procurement`;
`COMMERCE_FEATURES` = quotes, partners, companies, agents. Steps are an open set: classes from
`classes/setup_steps/` and the customization's `setup_steps/`, then `onConfigboxGetSetupSteps` - see the
customization page.

Platform gates: `business` is not on Magento; `prices` asks no languages on WordPress and no currencies/prices on
Magento (`asksLanguages()` / `asksPrices()`); groups and menu items only where the platform has them.

## One source of truth

The assistant owns no setting and no check:

| | Comes from |
|---|---|
| A step's fields | the Settings screen's own properties (`ConfigboxModelConfig`; `ConfigboxModelShopData` for the sales address), rendered by their property types (`getBodyAdmin()`, property JS init calls collected by the view from `$this->properties`) |
| Storing them | `ConfigboxSetupAssistant::storeFields()`: every record field that is NOT the step's is put into the request from the stored record (so it is stored unchanged whatever is posted), then `getDataFromRequest()` + `ConfigboxEntityApiHelper::runStorePipeline()` - the Settings save's pipeline. Validation answers 422 with field issues, shown next to the field |
| A step's state | the checklist items that name the step (`ConfigboxSetupChecks::CHECKS`), made one by one with `runCheck($key)` - never `getItems()`, whose `document-currencies` check writes |
| The jobs step | `ConfigboxScheduledJobsHelper` (`isNeeded`, `getStatus`); cron lines by `ConfigboxSetupAssistant::getCronLine()` in the guide's format, with this site's root |
| Roles (who decides requests, who prices quotes) | `ConfigboxSetupAssistant::getRoles()` / `getRoleView()` / `storeRoles()`, see [Roles](#roles) |
| Action steps | the dashboard card's tasks `admindashboard.createPlatformGroups` / `createMenuItems` (with `cb_form_token`), then `confirmStep` |
| Feature switches | `chooseFeatures()`: `ConfigboxCommerce2Settings::setMode('eval')` when Commerce is off and a Commerce feature is chosen; `partners_enabled`, `customers_enabled`, `agent_enabled`, `ai_advisor_enabled` through `storeFields()`. Never switches anything off, never goes to `live` |

## What a step tells a newcomer

Under its intro every step shows a card (`.cb-sa-explain`) from `getStepGuides()`, merged into the step
by `getSteps()`:

| Key | Shown as |
|---|---|
| `about` | **What it is for:** - what the step is for and what it changes for the shop and its customers |
| `skip` | **If you skip it:** ('' on the first step, which cannot be skipped) |
| `terms` | keys of `getTerms()` (term + one line), behind the disclosure **What do these words mean?** (`.cb-disclosure` from general.css / disclosure.js, the chevron; the hint lists the terms) |
| `help` | the id of the step's section in `HELP_ARTICLE` (`getting-started/setup-assistant-step-by-step.md`): **Read more** is `ConfigboxHelpHelper::getArticleLinkHtml()` with that anchor, so help.js opens the drawer AT the section. The id is the heading's slug (`ConfigboxHelpHelper::slugify()`): rename both together - SETUP-GD-01 fails on a missing section |

The first step's `.cb-sa-help-note` points out the help (Read more on each step, the Help tab, that the
Assistant tab is the authoring assistant and not the visitors' AI assistant). The screen's help drawer
(`getScreenArticleMap()`, `_screens/adminsetupassistant.md`) opens the step-by-step article too.

A new step adds its `getStepGuides()` entry and a `##` section in the article.

## Work on the step, not elsewhere

A step never sends the owner away. Saving is XHR (`storeStep`, busy → *Saved* + toast → the next step via
`kenedo.loadSubview`); a refusal marks the field and lists it in `.cb-sa-validation` with links. Leaving with
unsaved changes asks (`dialog_leave`). Links to other back-office screens carry `.cb-sa-panel-link` and open in the
side panel (`openPanel()`: a Bootstrap modal docked right, `.cb-sa-panel` - not an offcanvas, because a Kenedo
form's *Save and close* inside a `.modal` hides that modal); closing it refreshes the step's state. External pages
(licence portal, provider consoles, help URLs) keep a new tab.

| Step | On the page |
|---|---|
| fields / roles steps | the Settings fields and the role pickers, stored by `storeStep` |
| accounts | the dashboard's task, the accounts in no group (`assignAccounts`), customer groups in a dialog |
| partners | the one-click fix, a partner's record in a dialog |
| shop | the payment and shipping methods; **Add or change ...** injects `adminpaymentmethods` / `adminshippingmethods` into `.cb-sa-list-modal` (`openListDialog()`) |
| procurement | PunchOut accounts, the cXML and OCI addresses with Copy |
| summary | ready to sell or not, needed / can wait, three ways to the first product |

Checklist items a step settles on the page (`$inlineItems`) are listed without their link to another screen.

## How a check declares its step - add both

`ConfigboxSetupChecks::CHECKS` maps every check key to its method and the assistant step that sets
it up:

```php
const CHECKS = array(
    'store-email'   => array('method' => 'checkStoreEmail', 'step' => 'notifications'),
    'quote-pricers' => array('method' => 'checkQuotePricers', 'step' => 'quotes'),
    'unpayable-orders' => array('method' => 'checkUnpayableOrders', 'step' => ''), // data, not setup
    ...
);
```

**A new feature adds both:** its check (a method returning the item or `null`, plus its key in
`CHECKS`) and the step that sets it up - an existing step's key, or a new entry in
`ConfigboxSetupAssistant::getSteps()`:

```php
'mystep' => array(
    'type' => 'fields',                       // features | fields | action | jobs | links | summary
    'features' => array(self::FEATURE_QUOTES), // or self::EVERY_STORE
    'title' => KText::_('...'), 'intro' => KText::_('...'),
    'model' => 'ConfigboxModelConfig', 'recordId' => 1,
    'fields' => array('my_setting'),          // Settings property names
    'roles' => array(self::ROLE_PRICERS),      // optional: people to choose (see Roles)
    'links' => array('Label' => $url),         // optional, any type
),
```

A new feature the owner can choose: a `FEATURE_` constant, its entry in `getFeatures()`, its
detection in `getFeaturesInUse()`, and what `chooseFeatures()` switches on. Steps appear in the
order of `getSteps()`; place a step after the ones it needs (approvals after groups: choosing a
person puts them into the group, which the groups step makes).

A check that applies only to a feature the store does not switch (an online shop is not a switch)
may read the owner's choice: `checkPaymentMethods()` asks `ConfigboxSetupAssistant::getChosenFeatures()`.

## State

System variable `setup_assistant` (JSON): `features`, `done`, `skipped`, `chosenAt`, `finishedAt`, `seenVersion`
(the CBX version whose steps the admin has seen - steps with a later `since` are **New**), `welcomedAt`, `readyAt`,
`remindAfter`. A step's state (`getStepState()`):

| State | Shown as | When |
|---|---|---|
| `done` | Done / Done · from your shop | nothing fails, saved/confirmed, or `isDoneFromData()` (class steps) |
| `todo` | 1 thing missing / N things missing | one of its checks fails, or (jobs) a needed job has not run |
| `skipped` | Set up later | the owner chose *Set up later* (as `todo` otherwise) |
| `review` | Open / Required / New | a step without checks, not saved yet |

**Setting up later is not ignoring**: `skipStep` never calls `ConfigboxSetupChecks::setIgnored()`. The dashboard
card (`admindashboard` parts `setup`, `setup_step`, `setup_check`) groups the steps like the summary and lists
each checklist item under the step that names it (`step` in `ConfigboxSetupChecks::CHECKS`).

## Roles

A step's `roles` ask for PEOPLE, not for a Settings field: `approvals` (the step *Who decides
account requests* - named so it is not taken for quote and order requests; replaces the
`approval_recipients` field there) and `pricers` (on *Quotes and their prices*; replaces
`quote_pricers`). Since 3.8.285 being named is what lets an account decide or price, as under
Permissions › Who handles what. Where the back office has users of its own (Magento), every role offers those.

| | |
|---|---|
| Rows | `approvals`: `default` (every kind) plus each store kind `inUse` except `price_release` (behind *Somebody else for one kind of request*); `pricers`: `default` |
| Offered (`getRoleCandidates()`) | before anything is typed: the signed-in person, the accounts named or holding the permission, every member of a back-office group (`listPlatformGroups()` → `backOffice`) and of the store's groups `staff`, `managers`, `store_approvers`, `pricers`. Unblocked, with an e-mail; "You" first. "Somebody else" and the kinds' selects are remote Tom Selects (`data-picker-search-url` → `adminpicker&task=accounts`) that search **every account of the site** |
| Group (`whyRoleCannotBeGiven()`) | only says whether the chosen account can be put into the role's group (groups set up, the group exists, the person may edit users) - the grant text under the role says which. Choosing works either way |
| Posted | `roles[<role>__<row>]` = account id, `later`, `keep` (row names several people, groups or addresses), `same` (a kind: no row of its own); "Somebody else" posts `other` + `roles_other[<role>__<row>]` |
| Choosing an account | any unblocked account (`ConfigboxApprovalRecipients::getAccount()`); named: the row's `users` = that one account, or `ConfigboxQuotePricing::setAccountIds([id])`. The list's own sync puts it into the role's group, noted as the store's doing - so removing it from the list in Settings takes it out again; a Super User only when a Super User chooses |
| Decide later | stores nothing; the step is marked **skipped** (`markSkipped`), even when its fields were saved - the checklist keeps the item |

Every choice is validated before anything is stored (422 with the row as field, `role-<role>__<row>`).
Joomla's `addUserToPlatformGroup()` now clears `Access` statics, so the step's state, read in the
same request, sees the new permission.

**Not offered:** regional sales managers - a manager is a record per region with its own screen, no
check asks for one; the AI agent request approver (`agent_request_approver`) is a mode
(staff / manager), not a person.

## The starting-data note

The first step (`features`) shows a note that the install set up currencies, tax classes and tax
rates, linking to `reference_lists_start` and `countries_start` in the Settings - not steps (setup
stays short for people demoing). Not on Magento (the host keeps them).

## Tasks (`ConfigboxControllerAdminsetupassistant`)

POST only, the session's `cb_form_token`, "Edit ConfigBox settings" (the dashboard card's rules);
JSON via `ConfigboxApiResponse`. `remindLater` (upgrade welcome), `storeFeatures` (features[]), `storeCompliance` (country step: country_id, buyer_types, delivery_areas[], compliance_switches[], compliance_disclaimer, compliance_acknowledged), `storeStep` (step + the step's
fields as the Settings form posts them, + `roles[]`/`roles_other[]`), `confirmStep`, `skipStep` (step; 409 for a required one), `finish`,
`assignAccounts`, `fixPartnerPricing`; `getStepState` and `getCustomerGroups` (read only). A step that is not one of the store's answers 404. A `custom` step (a class) stores through its `store()`;
`onConfigboxSetupStepBeforeStore` fires first, and a fields step refuses empty `neededFields`. Answers carry
`nextUrl` and the step's `state`, `stateLabel`, `items`, `jobs`; the page stays on a saved fields step whose state is
still `todo` and shows what is missing.

## The groups step's accounts in no group

`ConfigboxGroupBackfill::getUnplacedAccounts($withDetails)` is the stored report's `uncertain` list,
LIVE: dropped are accounts now in any group of a `ConfigboxSetupGroups::ROLES` role, blocked,
deleted or back-office ones. The checklist item `groups-backfill` counts the same list, so an
account placed in the website's own user list leaves too. Details (`getAccountDetails()`): the host's
`getPlatformUserDates()` (Joomla `registerDate` / `lastvisitDate` with `lastVisitKnown` = an empty
last visit means never; WordPress `user_registered`, no last sign-in; Magento `created_at`), the
host's groups of the account, and the newest non-temporary `#__cbx_users` (old name `#__configbox_users`) row (customer group,
`billing_company_name`, `billing_country_id`) - else the company the party works at. No order or
quote counts: the backfill left exactly the accounts that have none.

`assignAccounts` (ids, website_group_id, customer_group_id optional): validation issues per field
(`ids`, `website_group_id`, `customer_group_id`); only ids the step lists are touched; then
`ConfigboxGroupAssignment::changeWebsiteGroup(KIND_PLATFORM_USERS, ...)` - the lists' bulk rules
(back-office groups and Super Users for Super Users only, `forgetAutomatic()`, permissions log) -
and `setCustomerGroup(KIND_PLATFORM_USERS, ...)` (the customer record's group column; no record
yet = skipped with the reason). Accounts now in the chosen group are `placed` and taken off the
stored list (`forgetUncertain()`). The page offers the host's non-back-office groups, setup groups
first. Magento has no groups step (`supportsPlatformGroupSetup()` false); WordPress groups are role
slugs - ids are never cast to int.

"Manage customer groups" injects `admincustomergroups` (`server.injectHtml`) into a Bootstrap 5
dialog whose body is an `.intra-list`: Kenedo opens New/edit in the stacked `.intra-list-modal-nested`
dialog (validation in its `.cb-messages`), Save refreshes the list. On `hidden.bs.modal` (native
listener) `getCustomerGroups` refills the select.

## The AI assistant step's provider

The step shows the Settings' own `ai_model` picker ("Provider · Model") and a key field per provider
that has a model for the chat (`ConfigboxAiModels::getProvidersFor(USE_CHAT)`) - a provider verified
later joins by itself. There is no provider setting: the model decides it.

- **One key on show.** `getAiKeyChoices()` says which model choices need which key; the view turns it
  into `$shownFor` (field => other field, values). The template writes `data-shown-for` /
  `data-shown-for-values` and hides the others on the server, `showDependentFields()` follows the
  picker. The Settings' key fields have no `appliesWhen`: there every key shows. `next()` does not post a
  hidden field, so its stored key stays.
- **Nothing chosen yet** preselects the property's default, the model the advisor runs on then.
- **`$fieldHelps`** replaces a property's `helpText` on the step where that one speaks of the Settings
  screen.
- **The evaluation moves with the chat.** `ai_analysis_model` is a setting of its own, Claude by default.
  Left alone, a store with another provider's key only never got an analysis or a recommendation, and a
  store that changed provider kept sending whole conversations to the old one - both silently. So
  `storeStep` asks `getSeparateAnalysisModel()` before the save: while the analysis model has no key, or is
  the chat's model, it moves to the new one (`moveAnalysisToChatModel()`). One chosen apart, with its key,
  stays, and the model's help names it. The Settings do not do this: there both pickers are in view.
- **Changing the model hides "Still missing"**, which speaks of the stored choice, until the next save.

The providers themselves: [AI providers](com_configbox_ai_providers.md).

## The sales partners step's fix

`getPartnerPricingFixPlan()` - one entry per partner `getPartnersWithOrderPricingConflict()` flags:
fixable unless its customer group has `enable_see_pricing` = 0 (the group decides first in
`getEffectivePricingMode()`, and changing the group would change it for everybody in it).
`fixPartnerPricing(ids)` sets `pricing_mode` = `auto` through `ConfigboxEntityApiHelper::updateForModel()`
(the company model's validation, manager scope, webhook) - only for ids that are flagged and fixable
at that moment. `getStepState` for `partners` carries the `plan`, so the page lists the partners
(each opens `kenedo.openDetailsFormModal(null, null, 'companies', 'edit', id)`) and the confirm is
built from the plan as it is when clicked.

Fix links of the open items (`fixLink`) open in a new tab in the assistant; the dashboard keeps its
links. A Settings field's help shown in a step has its links removed with their text (the
territories' "Open the map" would otherwise be dead text after `strip_tags`).

## The first steps

There are none any more: licence, business (store information), languages, currencies and prices are the
store phase's steps. `prices` stores languages, currencies (the base currency and the others with their rates)
and the VAT rate / price display in one transaction - it rewrites every tax class's rate and every customer
group's display, which the guide says. An install that ran the old wizard (`post_install_done`) shows those steps
as **Done · from your shop**.

## Not covered

Magento and standalone: no groups/menu steps (the platform says it cannot); the jobs step shows
Magento's fallback lines. WordPress: the cron lines are WP-CLI ones although WP-Cron usually runs
the jobs (the guide says so).
