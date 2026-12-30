# Recommendations as work - people, supervisor, statuses, deadlines

> **Audience:** developers · **Since:** 3.8.290 · **Last reviewed:** 2026-12-22

The conversation analysis (`ConfigboxChatReconcilerHelper`) keeps a backlog of recommendations
(`#__cbx_chat_recommendations` (old name `#__configbox_chat_recommendations`), see [the chat advisor](com_configbox_chat_advisor.md) §9).
Since 3.8.290 that backlog is **work for people**: each group's people are user accounts, one
optional supervisor hands items out with a deadline, every item has a status, an assignee, a notes
thread and a history, and the software vendor's items can be reviewed and redacted before they are
sent. The rules live in one class, `ConfigboxRecommendationWorkflow`
(`helpers/recommendationworkflow.php`); every writer goes through it.

## The model

### Columns added to `#__cbx_chat_recommendations` (3.8.290)

| Column | Meaning |
|---|---|
| `deadline` DATE NULL | the day it should be done by, in the store's calendar; past it while active = overdue |
| `created_by_id` / `created_by_name` | the person who wrote it by hand; NULL / '' for the analysis' ones |
| `evidence_notes` TEXT | for a hand-written one: what it is based on (it has no evidence rows) |
| `reopened_at` DATETIME | when visitors hit a completed one again and it went back to open |
| `last_reminded_at` DATETIME | the last overdue reminder (at most one a day); cleared on reassignment and on a new deadline |
| `vendor_review` VARCHAR(16) | for `stakeholder = vendor`: `pending`, `sent`, `dismissed`, NULL = not reviewed (automatic relay, or not the vendor's) |
| `vendor_reviewed_by_id` / `_name` / `_at` | who sent it or kept it back, and when |

Existing columns used: `status`, `status_note` (the reason of the last change; required to
dismiss), `status_changed_at`, `status_source` (`admin`, `agent`, `api`, `reconciler`),
`assigned_to_id` / `assigned_to_name` (since 3.8.12), and the notes table
`#__cbx_chat_recommendation_notes` (old name `#__configbox_chat_recommendation_notes`) (since 3.8.12) as the thread. On
`#__cbx_chat_recommendation_evidence` (old name `#__configbox_chat_recommendation_evidence`), `redacted_at` marks a quote changed or removed for the
vendor.

### `#__cbx_chat_recommendation_history`

One row per change: `event` (`created`, `status`, `assigned`, `deadline`, `vendor_sent`,
`vendor_dismissed`, `edited`, `emailed`), `from_value`, `to_value`, `note`, `user_id`, `user_name`
(user 0 / '' = the analysis), `created_at` (UTC). FK cascade on the recommendation; utf8mb4 /
utf8mb4_unicode_ci spelled out.

### Statuses

`open` → `in_progress` → `ready_for_review` → `completed`, and `dismissed` (with a reason) from any
active status. `ACTIVE_STATUSES` = open, in_progress, ready_for_review. Completed and dismissed can
only be reopened (to `open`). 3.8.290 moved the words of before: `done` → `completed`; `sent` (it only
said "e-mailed") → `open`; `regressed` → `open` with `reopened_at` and a history row. The reconciler
now calls `reopenFromEvidence()` when evidence arrives on a completed item; a dismissed one stays
dismissed.

The status also travels to the Insights Hub in the relay's envelope (`status`, free text of up to 20
characters at the hub - the new words fit; the hub's own docs still describe the old set).

## The people (settings)

Kept in the Commerce settings store (`ConfigboxCommerce2Settings`, table `#__cbx_commerce2_sysvar`):

| Key | Value | Settings field |
|---|---|---|
| `recommendation_recipients` | JSON `{audience: {users: [ids]}}` for catalog, product-owner, developers, team | `recommendation_recipients` (property `recommendationrecipients`, the approvers' account list: `tmpl/accountlist.php`, `accountList.js`) |
| `recommendation_supervised` | '1' / '0' | `recommendation_supervised` (boolean) |
| `recommendation_supervisor` | platform user id | `recommendation_supervisor` (property `account`: one account, remote Tom Select over `adminpicker&task=accounts`) |
| `recommendation_vendor_reviewer` | platform user id; 0 = the supervisor | `recommendation_vendor_reviewer` (property `account`, shown while `ai_vendor_relay` is off) |

`isSupervised()` needs the switch on AND a supervisor. **One supervisor, not several**: the supervisor
is the single point where new items arrive and get triaged; two would hand the same item out twice
and each wait for the other. Super Users and holders of the permission stand in for them. The vendor
is no audience of people - its items go to the Insights Hub relay.

The setting fields use `loadValue` / `storeValue` (`loadSetting()`, `storeSetting()`); the account
lists mark accounts that cannot open the back office (`ConfigboxBackOfficeAccounts::canOpenBackOffice()`),
since every e-mail links there.

### Magento 2

Magento keeps admin users and customers apart, each with ids of their own, and the recommendations are
worked in the back office. So everybody named here - supervisor, vendor reviewer, recipients, assignee,
creator - is an **admin user id** there. Every lookup goes through `ConfigboxBackOfficeAccounts`
(`helpers/backofficeaccounts.php`): the account, the picker (`adminpicker&task=staffaccounts`), the
address lookup of the migration, the e-mail's recipient. On Joomla and WordPress, with one user table,
it answers with `ConfigboxApprovalRecipients`. The pickers offer the active admin users whose role opens
ConfigBox. Never look such an id up with `ConfigboxApprovalRecipients::getAccount()`: on Magento that is
the customer who happens to have the same number. Approvers and quote pricers are the other way round -
they may work on the website, so theirs are customer ids.

The same goes for every record of what the team did in the back office: the staff activity
(`ConfigboxStaffAudit::record()`), who handled a privacy request (`#__cbx_privacy_requests.done_by_*` (old name `#__configbox_privacy_requests`); a customer's
own download stays the customer's), who reset sign-in security, who saved a legal text version, recorded a withdrawal by
hand or the goods received back, issued an invoice, marked a refund or a payment, uploaded a credit note, invited
somebody, edited or pushed materials. They take `ConfigboxBackOfficeAccounts::getCurrentUserId()` and store the name from
`ConfigboxBackOfficeAccounts::getFullName()` - never `KenedoPlatform::p()->getUserId()` / `getUserFullName()`, which on
Magento are the storefront customer (nobody, in the admin). So do API keys made or revoked in the back office and a
company's status changed there. Decisions in the approvals queue may be made on the website too, so they record where
they were made (`decided_in_back_office`, 3.8.710): the back-office user for a decision in the back office, the
website account otherwise - see [Approvals](com_configbox_approvals.md#deciding---first-decision-wins).

The setup assistant's step `recommendations` (role `ROLE_RECOMMENDATIONS` in `ConfigboxSetupAssistant`,
after the AI assistant step, no website group) writes the same keys: supervisor (you / somebody else /
no supervisor / decide later) and one account per group.

## Who may do what

| | Supervised | Direct (no supervisor) |
|---|---|---|
| sees the list | supervisor, assignees, creators, vendor reviewer, admins | the group's people, assignees, creators, vendor reviewer, admins |
| sees an item | supervisor: all; others: assigned to them / written by them; vendor items: the vendor reviewer | + the items of their groups |
| manages (assign, deadline, complete, dismiss, reopen) | supervisor, the item's creator, admins; vendor items: the vendor reviewer | the group's people, the assignee, the creator, admins |
| works (in progress, ready for review, notes) | managers + the assignee | managers + the assignee |
| creates | supervisor, admins | admins, the people of a group (for their groups) |

"Admins" (`isAdmin()`): the command line, a Super User, and holders of the permission
`conversations:manage`, never a regional sales manager by the permission (only by being named).
`getAllowedStatuses()` gives the buttons: an assignee in supervised mode cannot complete or dismiss,
only hand in for review. A completed or dismissed item can only be reopened. The software vendor's
items are not worked on in the store: no in progress, ready for review or hand-over for them - while
one waits for its review only Send and Keep it back lead out; otherwise it can be completed or
dismissed.

### The permission

The recommendations belong to the area `conversations`: `conversations:view` reads them all, `conversations:manage` also
works on them. Without it a person sees what they are named for: supervisors, assignees and the people of a group.
Being named opens the tasks of the workflow only (`NamedPeople::RECOMMENDATION_TASKS`: status, notes, hand-over, sending);
saving, copying and deleting records and reading the conversations stay with the area. The menu entry and every task ask
the same gate. See [permissions](com_configbox_permissions.md).

A regional sales manager reaches the screen when named (the controller checks each item), gets a menu entry then, and
the panel on their home page.

## The screen

`controller=adminchatrecommendations` (`views/adminchatrecommendations`), redrawn on 2026-12-22.

**The list** has tabs (`&section=`): `todo`, `vendor`, and for journal readers
(`currentUserMayViewJournal()`) `demand` and `assistant`. "To do" and "For the software vendor" put the
rows in groups (`getGroups()`): ready for your review, do first, worth doing, later, by effect against effort
(`getWorthKey()`). Shortcuts and filters are links and a GET form, all in the address: `f_status`,
`f_audience`, `f_assignee`, `f_overdue`, `f_source`, `f_vendor`, `filter_source`.

**One recommendation is a page of its own** (`&rec=<id>`, the e-mails link there), with the way back to the
list as it was filtered and to its neighbours. Until 2026-12 it was a Bootstrap dialog.

**Saving** never loads a page. Tasks: `statusAjax`, `assignAjax`, `deadlineAjax`, `noteAjax`, `createAjax`,
`vendorReviseAjax`, `vendorSendAjax`, `vendorKeepAjax`. Each answers with the part `detail` rendered again
(`answerWorkflow()`), or with what is wrong per field; the rules for a change are in
`ConfigboxRecommendationWorkflow`, so a refusal reads the same on the screen, in the API and over MCP.
`listAjax` renders the list again with the filters in use.

**Several at once:** `dismissSelectedAjax`, `vendorSendSelectedAjax`, `vendorKeepSelectedAjax` take
`recommendation_ids` (comma list, at most `MAX_SELECTED` = 500) and `note`, and answer through
`answerSelected()`: how many went through, and which did not with the reason for each. The workflow's
`dismissMany()` and `sendManyToVendor()` check every item as for a single one. A send uses the relay's own batches;
when the vendor asks to wait (`vendor_relay_retry_after`) the rest stays waiting.

**Going back in the browser** may restore the page without asking the server; the module then asks for the
part again (`pageshow` with `persisted`), and the dashboard reloads.

The parts, the events and the hooks are in
[the customization guide](../customization/com_configbox_back_office_screens.md#4-the-recommendations-screen).

**Retired from the screen:** the AI-written e-mail per group ("Write an email about these",
`composeAjax` / `sendAjax`, `ConfigboxChatOutreachHelper`). The tasks remain for journal readers and
now send to the group's accounts, but no button offers them: the assignment e-mails and the daily
digest of new items replaced them. Being e-mailed no longer changes the status (a history row
`emailed` instead).

The dashboard panel "Your recommendations" (`panel.php`, `ConfigboxViewAdminchatrecommendations::renderPanel()`)
is on `admindashboard` and `managerhome` for whoever has something to act on (`getSummary()`,
`getPanelItems()`).

## E-mails

Plain text in the store's frame (`ConfigboxMailHelper::frameText()`), one per person, in that person's
language and zone (`ConfigboxApprovalRecipients::notify()` with `forAccountId()`), each with a link
to `...&rec=<id>`. Recorded in `ConfigboxRecommendationWorkflow::$dispatched` for the tests.

| Kind | To | When |
|---|---|---|
| `assigned` | the assignee (not when they took it themselves) | assign |
| `review` | the supervisor, else the creator | → ready_for_review |
| `sent_back` | the assignee | ready_for_review → in_progress / open |
| `completed` | creator, supervisor, assignee (not the actor) | → completed |
| `overdue` | each assignee (their overdue items), the supervisor (all) | daily |
| `new` | the supervisor, else each group's people | daily, items created since the last digest (sysvar `recommendation_digest_last`) |

### The daily run

`sendReminders()` is the scheduled job `recommendation_reminders` (`configbox:recommendations:remind`,
hourly; `ConfigboxScheduledJobsHelper::runRecommendationReminders()`), needed whenever an active
recommendation exists - independent of the AI assistant. Until 2026-12 it ran only at the end of
`ConfigboxChatAdvisorHelper::analyzeIdleConversations()`, so a store without the assistant sent no
reminders; the analysis still calls it at its end, which is harmless: an item is reminded of at most
once a day (`last_reminded_at` before today's start) and the list goes out once a day.
`last_reminded_at` is stamped only for what a mail went out about - the assignee's, or the supervisor's
(which names all of them). An item whose assignee has no address or is blocked, or whose mail the mailer
refused, is not stamped where no supervisor heard of it either: the next run tries again.
`markVendorReviewDue()` runs in both places too (and when the list opens): new vendor items become
`pending` while the relay is off.

## The software vendor

While `ai_vendor_relay` is off, vendor items wait (`vendor_review = pending`) for the vendor reviewer
(or the supervisor, or an admin), on their own tab. On its page they edit title, text, the summing-up question and
each quote (`reviseForVendor()`: changed in place on the rows, `redacted_at` stamped, `updated_at`
bumped), then:

- **Send** - `ConfigboxRecommendationVendorSend::sendOne()`, a **subclass of
  `ConfigboxChatVendorRelayHelper`**: `chatvendorrelay.php` is not changed, and the subclass reaches
  its protected parts, so the send is the relay's own - the same envelope and install identity
  (`adoptIdentity()`, `getInstallEnvelopePart()`), the quotes switch (`ai_vendor_relay_verbatim`),
  `sendBatch()` with its per-row result and the relay log (`#__cbx_chat_recommendation_relays` (old name `#__configbox_chat_recommendation_relays`),
  hub id). Pressing Send is the consent for that one item; the switch is not asked, the URL is
  (`checkUrl()`). On success the item is `completed` with `vendor_review = sent` (`updated_at` left
  alone so the change is not "due" again) and the hub's answer is shown.
- **Keep back** - dismissed with the reason, `vendor_review = dismissed`, and `relayed_at = updated_at`,
  so switching the relay on later does not send it - unless new evidence changes it.

Known limit, by design: switching the automatic relay on later sends every vendor item not reviewed
yet - that is what the switch means.

With the relay on nothing changes: items are sent after each sweep and the list shows them as sent
(relay log).

## API and webhooks

The entity `chat-recommendation` carries the new fields (with `apiTitle` / `apiDescription`).
`ConfigboxModelChatRecommendations::store()` checks a write against the workflow - visibility,
`getAllowedStatuses()` for a status, a reason to dismiss, managing for assignee/deadline (taking it
yourself allowed to whoever may work on it), `mayCreate()` for a new one - stores it, and hands the
change to `afterApiStore()` (history, e-mails, webhook). Notes are the `chat-recommendation-note`
entity.

Webhook events (`ConfigboxWebhookEvents`, resource `chat-recommendation`, group Recommendations):
`recommendation.created` (by a person, back office or API), `recommendation.assigned` (changes
`assigned_to_id` - in the back office, with `cbx_change_recommendation` and, since 4.2, through the REST
API and the MCP entity tools: `afterApiStore()` emits it once per changed assignee),
`recommendation.status_changed` (changes `status`; `context.by` names the actor).
The analysis' own new items fire no event.

## Migration 3.8.290

Columns, history table, status words, and two steps that must not freeze the updates:
`convertContactsToAccounts()` turns the old `ai_contact_<group>_email` settings into accounts (an
address of an account becomes it, others are dropped and logged; the vendor contact is skipped; does
nothing once recipients exist) and keeps a one-time notice (sysvar
`recommendation_recipients_conversion_notice`, shown and cleared by the recipients field);
`decidePermission()`. The `ai_contact_*` properties stay, invisible.

## Tests and demo

- `tests/specs/backend/recommendation-workflow.spec.ts` - REC-WF-01 recipients picked as accounts,
  02 contacts converted, 03 supervisor mode end to end, 04 direct mode, 05 a supervisor's own
  recommendation, 06 the overdue reminder, 07 who is named for nothing sees nothing, 09 the reminders as a
  scheduled job of their own (and `configbox:recommendations:remind`).
- `tests/specs/backend/recommendation-saves.spec.ts` - REC-UI-01…08, saving without a page load, messages at the
  field, a customization's part and field.
- `tests/specs/backend/recommendation-selection.spec.ts` - REC-SEL-01…06, several at once, against a local stand-in
  for the vendor's hub.
- `tests/specs/backend/setup-assistant-recommendations.spec.ts` - SETUP-REC-01/02, the setup step.
- testautomation `recommendationsProbe` (`settings`, `seed`, `remove`, `remind`, `runJob`, `access`, `convert`).
- Demo: `tools/setup-demo-recommendations.php` (outer repo) - four back-office staff of the Fjordholm
  store (Ingrid Solberg as supervisor), recipients per group, and items in every status with notes,
  history, an overdue one and one written by a person. Idempotent; writes rows directly, sends no
  e-mail.
