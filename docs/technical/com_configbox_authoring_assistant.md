# The back-office assistant

> **Scope:** the chat panel in the ConfigBox administration that does the administrator's work — builds
> and edits the catalog, runs the store as far as its reach allows, explains CBX from the installed
> documentation and points the admin to any screen, record, group or field — how it
> reuses the MCP tool layer instead of adding one, how it keeps the admin's own screen in step with
> what it is doing, the safety guarantees it enforces in code rather than in a prompt, its settings,
> and the journal it shares with the storefront advisor · **Last reviewed:** 2026-12-16

An administrator describes what they want; the assistant builds it — products, pages, questions,
answers, rules and calculations — shows every step as it happens, moves the admin's screen to
whatever it just touched, and verifies the result before saying it is done.

All paths below are relative to the component root.

---

## 1. The finding this is built on

Before a line of it existed, the back-office tool layer was driven end to end over MCP stdio: a
complete product with pages, custom question types, a rule and a calculation, authored entirely
through `ConfigboxMcpHelper`'s registry. **The authoring capability already existed.** What was
missing was a conversation, a pair of eyes and a front door.

So this is not an authoring feature. It is a **client** of one:

```
                        ConfigboxMcpHelper::executeTool()
                                    ▲
        ┌───────────────────────────┼───────────────────────────┐
        │                           │                           │
   MCP stdio                  MCP over HTTP              the admin panel
   (shell access              (POST /cbx-api/mcp,        (this page —
    is the boundary)           OAuth 2.1 bearer)          core.manage)
```

The panel's tools **are** `ConfigboxMcpHelper::getToolDefinitions()`, mapped three keys wide into
the shape the Messages API wants (`name`, `description`, `input_schema`), and every call goes
through `executeTool()`. A tool added for Claude Cowork arrives in the panel the same day, and the
reverse holds. The one tool this surface adds is `show_screen`, which writes nothing — it navigates.

**Since December 2026 that holds for knowledge as well.** The back-office map, links, the installed
documentation and Commerce (`cbx_describe_backoffice`, `cbx_backoffice_link`, `cbx_search_docs`,
`cbx_read_doc`, `cbx_list_docs`, `cbx_describe_commerce`, `cbx_*_commerce_record*`) are registry tools
(MCP server reference, §3h), not lines of this panel's briefing: what an assistant here knows, an
assistant in Cowork knows too. The briefing only says when to reach for them.

The two clients are therefore interchangeable in capability. A store that would rather work from
Cowork mints a `catalog:write` token and gets the same reach; a store that would rather not open an
HTTP surface at all uses the panel and never mints one.

| | Panel | Cowork / MCP over HTTP |
|---|---|---|
| Tools | The registry, minus `cbx_shop_*`, plus `show_screen` | The registry, filtered by the token's scopes |
| Authorization | Host permission `com_configbox.core.manage` | Bearer token scopes |
| Reach | The `ai_admin_reach` setting (catalog / store / everything) | Whatever the token was minted with |
| Sees the admin's screen | Yes — it drives it (`show_screen`) and links to it | No — it gives the admin links (`cbx_backoffice_link`) |
| Model and key | The store's own settings | The client's |

---

## 2. Files

| Path | What it is |
|---|---|
| `helpers/adminassistant.php` | `ConfigboxAdminAssistantHelper` — the turn loop, the tool bridge, the safety guarantees, the journal writes |
| `controllers/adminassistant.php` | The tasks: `startConversation`, `sendMessage`, `getActivity`, `stopTurn`, `listConversations`, `loadConversation`, `deleteConversation`, `uploadImage`. **The permission check lives here** |
| `views/adminassistant/` | The panel shell. Every runtime string is a `data-label-*` attribute — this component translates in PHP, never in JavaScript |
| `assets/javascript/adminassistant.js` | AMD module `configbox/adminassistant` — the transcript, the poll, the navigation |
| `assets/css/adminassistant.css` | Tokens only (`--cb-*`); local `--cbaa-*` for sizing |
| `helpers/productsnapshot.php` | `ConfigboxProductSnapshotHelper` — naming, listing and pruning the automatic safety copies |
| `helpers/imagefetch.php` | `ConfigboxImageFetchHelper` — fetching an image from a URL safely enough to put on a product (SSRF guard, manual redirects, byte sniffing, size cap), and `assertFitsProperty()`: whether the TARGET FIELD takes it, by that field's own allow lists |
| `helpers/assistantupload.php` | `ConfigboxAssistantUploadHelper` — images an administrator adds to the chat box: kept per administrator, found by id, turned into image blocks and upload lines, pruned with the conversations |
| `helpers/updates/3.8.34.php`, `3.8.35.php`, `3.8.36.php` | `#__configbox_config_admin_assistant`, the settings side table, its retention column, and the nullability every externally stored settings group needs |
| `models/config.php` | The settings group `ai_admin_start` … `ai_admin_end` |

---

## 3. Authorization — the constraint the tool layer deliberately does not carry

`ConfigboxMcpHelper` checks each tool's scope against the granted set, but it does not decide the
grant: stdio's comes from the command line (shell access is the boundary), the HTTP transport's from
the bearer token it authenticated. **A new in-process caller inherits neither.** Without a check of its own, any
logged-in back-end user — a shop assistant with access to one order screen — would hold
`catalog:write` through a chat box.

Two things provide it:

1. **The controller's name.** `KenedoController::isAuthorized()` routes a controller whose name
   starts with `admin` to the host's `com_configbox.core.manage`. The name `adminassistant` is
   load-bearing, not cosmetic, and every task opens with
   `$this->isAuthorized() or $this->abortUnauthorized();`.

2. **A narrower grant than the admin has by hand.** `getScopeGrant()` reads `ai_admin_reach` and
   sets the granted scopes for the turn — `catalog` by default, which is *less* than a Super User
   could do through the normal screens. Storefront scopes are never in the grant, and
   `getToolDefinitions()` additionally refuses any `cbx_shop_*` tool explicitly: "shop as a
   customer" is exactly the capability nobody expects an admin panel to have.

   **What the assistant may also read** (`ai_admin_read_also`, migration 3.8.680, CBX 4.1.0) adds scope areas at
   `read` only on top of `catalog` or `store` (`store` gets the law and tax figures of `cbx_get_store_health` without
   it): `orders`, `customers`, `system` (`getReadAlsoChoices()`, event
   `onConfigboxGetAdminAssistantReadAlsoChoices`). The reach still decides what it changes; `everything` reads them
   all already. `narrowToAdministrator()` drops an area whose screens (`controllers` of the choice) the administrator
   may not open (`ConfigboxBackOfficePermissions::mayOpenController()`). `describeReach()` names exactly what the
   model may read and what not, and points to this setting for what is closed - before, its "you may read more than
   you may change" sent the model into an `orders:read` refusal.

   **The conversations area is in every reach** (December 2026): recommendations say what to improve in
   the catalog, so the panel reads them and sets their status whatever the reach.
   `narrowToAdministrator()` takes it away from whoever sees neither the recommendations nor the
   journal. A screen offers the panel a message with a button carrying `data-cb-assistant-prompt`: the
   panel opens with the text in the box, not sent.

   **Not even `everything` includes `code:write` — decided, 2026-09-14.** The rule the whole scope
   model rests on is that permission to run PHP on the server is spelled out by hand and never rides
   in on a convenience — no mint preset includes it — and a three-option dropdown in a settings screen
   is exactly such a convenience. So the widest reach is `getFullGrant()` minus the code scope, and the
   option says so in its own words. An administrator writes a code calculation in the calculations
   screen as before; what they cannot do is hand that to a chat panel by picking the widest-sounding
   option. This was left open for a second opinion when it was built and has been confirmed since, so
   the system prompt now says it outright: writing or importing a code calculation is refused **by
   design**, the model builds everything else and tells the admin that part is theirs, offering a
   formula or a matrix where one would do.

---

3. **Never more than the administrator at the panel may do by hand** (`narrowToAdministrator()`,
   December 2026). The reach is the store's decision about the assistant, not a promotion for whoever
   is using it. Without the *Edit ConfigBox settings* permission (`ConfigboxBackOfficePermissions`) the
   store area is read-only for the turn — they cannot open Settings, so their assistant cannot change
   it. The conversations area stays for whoever may see the journal (`currentUserMayViewJournal()`) **or**
   has recommendations on their list (`ConfigboxRecommendationWorkflow::maySeeList()` - a group's
   recipients, the supervisor, assignees), as the Recommendations screen does; someone with only the
   latter is refused the transcripts per call - the journal tools and every `chat-*` entity read ask
   the journal gate again (`ConfigboxMcpBackOfficeHelper::assertActingUserMayReadEntity()`), and the
   recommendation tools act as that person in the workflow, with its own checks. Without either the
   area leaves the grant, as those screens leave their menu. A Commerce change is asked once more per call
   (`ConfigboxMcpBackOfficeHelper::assertActingUserMayChange()`): deciding an approval needs the
   person's `approvals` capability, and any change needs the type's screen to be one they may open -
   the REST actions underneath trust their caller. A regional sales manager never reaches the
   panel at all: `adminassistant` is not on their screen allow-list. The briefing states the resulting
   reach in words (`describeReach()`) and tells the model to say so, with a link to the setting, when a
   request falls outside it.

## 4. The safety guarantees, and why they are code

### The snapshot is taken by `ensureSnapshot()`, not by the model

Before the **first write of a turn against a product that already existed**, the whole product is
exported to a restorable package with `cbx_export_product`. A product the same turn created is
exempt: there is nothing to restore it to.

This started life as a line in the system prompt, which is not the same thing. The model skipped it,
in as many words, in the journal: *"Renaming it now — no need for a backup since this is a small,
reversible change."* It was right about the change and wrong about the rule, and the one run where
it decides that is the run the snapshot existed for.

The products a write targets are resolved from the **database**, not from what the model passed —
below a page the product is two or three joins away and the model never names it. `resolveWriteTargets()`
covers product, page, question, answer, calculation, example and detail pane for create, update and
delete, plus `cbx_delete_product_deep`, `cbx_set_calculation` and `cbx_restore_product_snapshot`.

It is **plural** because one call can touch several products: an exact-mode `cbx_import_product_package`
writes over every product its package carries, and those ids are inside the zip rather than in the
arguments (`ConfigboxMcpHelper::getPackageProductIds()` reads the manifest for them). That was the one
write to an existing product that took no backup at all.

**A failed snapshot refuses the write** — and every later write to that product in the same turn, not
just the one that triggered it. The marker is two-state (exported, or tried and failed) for exactly
that reason: a one-way flag set before the attempt makes the second write look already-protected, so
a store whose `product_transfer` directory is unwritable would have had its first write refused and
every one after it let through silently. The refusal is handed back as a `tool_result` rather than
thrown, so the model can tell the admin what happened and carry on with work that does not touch
that product.

### A truncated tool call is dropped, not executed

When a round is cut off by the output-token limit, it ends mid-block, and the block it ends in is the
last one. If that is a `tool_use`, its arguments are whatever had been emitted before the cut — and
a `cbx_create_entity` with half its fields writes without complaint, because a missing field simply
looks unset. The last block is therefore dropped from both the echoed content and the call list when
`stop_reason` is `max_tokens`; the two must move together, since every `tool_use` sent back needs a
matching `tool_result`. Verified by forcing a 90-token budget: the API does return the partial block.

### The destructive tools still need words

`cbx_delete_product_deep`, `cbx_import_product_package` in `exact` mode, and
`cbx_restore_product_snapshot` require the admin to have asked for that in the conversation in so
many words. That gate *is* prompt-level, and is stated as such — but all three are snapshotted like
any other write, so it is no longer the only thing standing between a wrong call and a lost catalog.

`cbx_check_product_package` reports exactly what an import would do and changes nothing, which is
still the tool to reach for first.

---

## 5. The snapshots themselves

`ConfigboxProductSnapshotHelper` owns the whole lifecycle, because three places need the same answer
to *"is this file one of ours, and which product is it of"* — the assistant writes them, a tool lists
them, and the pruner **deletes** them. A convention understood in three places is one that drifts in
three places, and the one that drifts is the pruner.

**The name is the ownership model.** Snapshots live in the ordinary product-transfer directory,
beside packages a human exported by hand from the Product Transfer screen, and the pruner must never
touch theirs. So every automatic one is `cbx-autosnapshot-<productId>-<UTC stamp>-<hex>.zip`, and
`productIdFromName()` recognises nothing else. A subdirectory would have been tidier and does not
work: `resolveTransferPath()` refuses any argument with a directory part over HTTP, which is exactly
what makes it safe.

**Retention** is `ai_admin_snapshot_keep`, default 10 per product (migration `3.8.35`), applied after
each successful export. One snapshot per turn that touches a product adds up, and nothing else prunes
that directory.

### The trap that bit twice: a path argument is not a path

`resolveTransferPath()` hands a **trusted** caller's argument straight back and requires an
**untrusted** one to be a bare file name. So the same string cannot be right for both, and being
wrong is silent in either direction: a bare `out` name from the in-process panel resolved against the
process's working directory and wrote the first automatic snapshot into `docroot/administrator`, and
later a restore could not find a file it had listed a second earlier.

`ConfigboxMcpHelper::transferArgument($absolutePath)` is the one place that decides, and it sits
directly above the resolver whose behaviour it mirrors. `ConfigboxProductSnapshotHelper::pathFor()`
returns a real path; a caller passing it to a tool wraps it in `transferArgument()`.

### Restoring

`cbx_list_product_snapshots` (read) reports what exists for a product, newest first;
`cbx_restore_product_snapshot` (write, destructive) puts one back. The restore is deliberately thin —
it delegates to `cbx_import_product_package` in `exact` mode, because the validation pass, the
blocker refusal, the `acknowledge_warnings` gate and the code-scope check are the whole safety story
of an exact-mode import, and a restore **is** an exact-mode import.

Which means a restore does not undo the last edit: it makes the product identical to the copy,
**deleting** every page, question and answer created since, and saved cart rows that referred to a
deleted question with them. The tool description and the system prompt both say so in those terms.
A snapshot named but not found is an error rather than a fallback to the newest — the difference
between undoing a bad edit and losing a good day's work.

Restoring is itself a write to an existing product, so `ensureSnapshot()` snapshots the current state
first. That is not circular: it is what makes restoring the *wrong* snapshot recoverable.

**A product with a code calculation could not be restored at all**, and that was the sharpest edge on
this whole feature. Exporting is `catalog:write`; importing a package that carries PHP wanted
`code:write`, which no preset grants and the assistant never has. So the products where a mistake is
most expensive got a backup with no way back, and the refusal arrived as a complaint about importing
foreign PHP — which is not what a restore of this install's own copy is. The gate asks a sharper
question now (`packageInstallsForeignCode()`): an `exact` import whose code calculations are
byte-identical to the ones already stored under those ids installs nothing and needs nothing extra.
Code that DIFFERS still needs `code:write`, and so does every `new`-ids import. Pinned by three tests
in `mcp-product-transfer.spec.ts`, which run under a real `catalog:write`-only grant rather than the
suite's full one.

**In the panel**, a snapshot row carries a **Restore this** button — and it does not restore. It
writes the request into the composer, naming that exact copy, and leaves the sending to the admin.
A one-click prune in a trail someone is skimming is not a thing to ship; the composer grows to fit
the sentence so they can read all of it before they send it.

---

## 6. The turn loop

```
admin types
  └─ POST adminassistant::startConversation      (first message only — see §7)
  └─ POST adminassistant::sendMessage            long: dozens of tool calls
       └─ ConfigboxAdminAssistantHelper::handleMessage
            ├─ openTurn()                        row written BEFORE the work
            ├─ for round 1..MAX_ROUNDS (40)
            │    ├─ stopRequested()?             → stop, reply lists what was built
            │    ├─ Messages API call
            │    ├─ drop a truncated tool_use    (max_tokens)
            │    ├─ journal the commentary       (event_type reasoning)
            │    └─ for each tool_use
            │         ├─ forgetCachesBetweenToolCalls()
            │         ├─ ensureSnapshot()        → may refuse
            │         ├─ executeTool()
            │         └─ appendEvent()           record_written / tool_call / navigate
            └─ closeTurn()                       reply, tokens, duration
```

### Text next to a navigating call is the answer, not the planning

The model naturally writes its summary and, in the same round, points the admin's screen at what it
is describing. Filed as commentary, that text went into the activity trail — which collapses itself
when a turn ends — and the reply was left a stub: a run that was *asked* what the verification said
answered "Done", with the report two clicks away.

So a round whose tool calls are **all** `show_screen` has its text carried into the reply instead.
`show_screen` changes nothing, so text beside it is the assistant talking to the admin. A round that
goes on to act drops anything carried — a summary followed by more work was not the summary.

### A turn never ends with nothing said

A round that produces neither text nor a tool call would end the turn with a blank reply, and the
panel then shows a stopped spinner above no answer — which reads as a crash, right after the catalog
changed. Instead the journal answers: what the turn wrote, listed from its `record_written` events.
The `stop_reason` is recorded either way, which is how "the model ended the turn without saying
anything. Stop reason max_tokens" became a diagnosable line rather than a mystery.

### Stopping

A build runs for minutes, and closing the tab does not stop it — the endpoint sets
`ignore_user_abort(true)` on purpose, because half a built product with no journal entry is worse
than a finished one nobody watched. `stopTurn` therefore writes a `stop_requested` event, which the
loop reads between rounds. That is one small indexed read per round, and stopping costs at most one
model call — which is why the panel says "Stopping…" rather than pretending it was instant. The turn
then ends the ordinary way, with a reply listing what was built.

---

## 7. Keeping the admin in the loop

The ConfigBox administration navigates by AJAX: `kenedo.loadSubview(url)` swaps a screen into
`.configbox-ajax-target`. The panel is rendered by `ConfigboxViewAdmin` **outside** that target, so
it is never re-rendered by a screen change — the conversation, the in-flight request and the poll all
survive the assistant navigating the admin around. With a full page load per navigation, every step
would kill the request that produced it.

`show_screen` takes any screen of the back-office map (`ConfigboxBackOfficeMap`, MCP reference §3h) —
a screen id such as `quotes` or `adminconfig`, an entity name such as `product` or `settings`, or the
older names (`page`, `materials-check` …) — an optional `id`, `open` (groups of the form to unfold) and
`focus` (a field to point at). It resolves through the same `resolveLink()` an MCP client's links come
from, for the screens this administrator may open, so a refused screen comes back as a tool error that
names what there is. `product-tree` is the panel's own: not a page but the menu beside it (below).

Until December 2026 the screens were a hand-kept list of nineteen — catalog, materials, settings and the
dashboard. The assistant could not show an order, a quote, a customer or a webhook, and could not open
the one group of Settings it was talking about.

URLs are built with `KLink::getRoute($url, false)` — **unencoded**. The default encodes for markup,
which turns `&controller=…` into `&amp;controller=…`; this URL is JSON on its way to
`loadSubview()`, and encoded it loses every parameter after the first while still looking right in
the address bar.

Every write also gets a "Show me" link built the same way, so an admin who turned follow-along off
can still jump to any step — for any entity with a screen, and for a Commerce change (a quote released,
a company suspended) as well.

**Links in replies.** The model writes `[label](url)` with URLs from `cbx_backoffice_link`;
`ConfigboxChatAdvisorHelper::renderModelText()` renders them on the already-escaped text and only for
`http(s)`, `index.php?` and site paths, so a `javascript:` address stays text. In the panel a link into
this back office (same origin, same entry point, `option=com_configbox`) opens as a subview through
`navigate()` — a full page load would end the turn's request and its poll — and anything else opens in
a new tab. **Pointing at a field** is `focus=<field>` on the URL: `kenedo.showRequestedField()` runs
after a page load and after every subview, unfolds the groups around the field, scrolls it to the middle
and marks it (`.cb-field--pointed-at`, tokens only) for four seconds. Pinned by
`tests/specs/backend/assistant-backoffice-navigation.spec.ts`. The panel's **Follow along** toggle flips this mid-conversation and the
`ai_admin_follow_along` setting supplies its default.

When the panel is open on a viewport of 1200px or more, `body.cb-assistant-open` gets
`padding-right`, so the drawer sits *beside* the administration rather than on top of the record it
just opened. Joomla's admin chrome is all in normal flow, so the header, sidebar and content reflow
together.

---

## 7a. Small things that decide whether the panel feels finished

None of these is architecture. All of them were wrong, and each was the kind of wrong that makes a
tool feel unfinished rather than broken.

- **The caret goes back in the box when a turn ends** — but only if the panel is open and the admin
  is not typing somewhere else. The panel is deliberately not modal (§3), a turn can end minutes
  after it started, and `finishResumedTurn()` ends turns this page never began: stealing focus out of
  a form the admin is filling in would cost more than the click it saves.
- **Sending scrolls to what you sent.** `renderMessage()` scrolls as it appends, and then the empty
  steps block appended under it pushed the admin's own words back off the bottom — so sending looked
  like nothing had happened.
- **The trail of a long build was CLIPPED, and that is what "Show steps does nothing" really was.**
  The transcript is a flex column, and a flex item whose `overflow` is not `visible` loses the
  automatic minimum size that keeps every other item at its content height. The steps block is the
  only item with `overflow:hidden` (for its rounded corners), so it alone was squeezed into whatever
  space was left and clipped the rest of its rows — forty steps rendered, a dozen reachable, and the
  transcript never grew, so there was nothing to scroll to either. `flex:0 0 auto` on that block is
  the whole fix, and it is load-bearing rather than tidy.
- **Steps arriving no longer yank the transcript down.** It follows the tail only while the admin was
  AT the tail when they arrived — a flag updated on scroll, not a measurement taken after appending,
  because measuring afterwards answers about the thing just added: one thirty-line reply is instantly
  taller than the panel, and the transcript would have stopped following its own work for good. That
  is also what makes **Show steps** worth having: it used to call `scrollToEnd()`, which — since every
  event had already scrolled there — did nothing. It opens the steps and takes you back to them now,
  and is hidden while there is nowhere to jump to. Its scroll listener is bound **directly**, not
  delegated: `scroll` does not bubble, so a delegated handler is dead code.
- **The composer is one field with the button inside it.** As a textarea beside a fixed-height
  button they never lined up: `fitComposer()` grows the box from two rows to nine, and a button
  beside it is either bottom-aligned (drifting from the text) or centred (drifting from the last
  line). Two CSS rules there carry a parent selector on purpose — the component's namespaced
  Bootstrap has `.cb-content textarea` and `.cb-content button`, which outrank a lone class, and left
  the self-sizing box with a drag-to-resize grip and the round button a rounded square.
- **Markdown is rendered, not displayed.** The model writes `**bold**` whether or not anybody asked,
  in replies and in its running commentary alike. `renderModelText()` (the advisor's renderer) does
  both now: replies through `replyHtml`, trail rows through `detailHtml`. A reload re-renders from a
  `bubbles` array kept beside `messages` — `messages` is what goes back to the model and the Messages
  API takes a role and a content and nothing else, so the HTML cannot live in it.

## 8. The activity trail is a poll, not a stream

The POST that runs a turn does not answer until the turn is finished. The trail comes from a second,
tiny request — `getActivity` — against journal rows the server writes **as it goes**. No SSE holding
an FPM worker open behind a client's nginx, no streaming parser, and a trail that is still there when
the admin closes the tab and comes back.

That requires the conversation reference to exist **before** the long request starts, which is what
`startConversation` is for. Without it, the first build of every conversation — the one that matters
— ran behind an empty spinner and then dumped twenty steps at the end.

### Following along means the MENU tree, not a page in the middle

`show_screen` moves the admin's screen, and one of its screens is not a page at all. Loading
`adminproducttree` into the middle put a second copy of the sidebar where the record under discussion
should have been, and left the real tree — the one the admin navigates by — stale and collapsed. So
`product-tree` carries **no url**: it opens the "Products" section of the main menu and re-reads the
tree there, opening the branch it was given and closing the rest.

Three things make that work, and each has a reason to be where it is:

- **`resolveTreeBranch()` (PHP) walks up.** Opening the branch for a question means knowing its page
  and its product, and the browser has ids, not a hierarchy. The event carries
  `{productId, open: {products, pages, questions}, activeType, activeId}`; `open` is the WHOLE answer,
  so naming one branch closes the others — a tree with six products expanded shows nobody anything.
- **`productTree.reloadTree()` (JS) re-reads rather than toggling classes.** The sidebar tree is
  rendered once, when the page loads. A product the assistant has just built is not in it, so
  toggling a class would open a branch that does not contain what it is meant to show. **The reload
  IS the refresh** — which is why the assistant can ask for one with no branch at all
  (`show_screen product-tree` with no id), and is told to do exactly that after adding or deleting
  pages, questions or answers.
- **The menu section is opened with `addClass`, never a synthesised click.** The menu's own handler
  toggles, so clicking an already-open section would close it.

A record screen still loads in the middle **and** opens its branch beside it — which is what clicking
that record in the tree would have done. Screens with no node in the tree (calculations, settings,
the dashboard) resolve to no branch and just navigate.

### The conversations are in the journal, so they outlive the browser

`sessionStorage` holds the conversation the panel is showing, and it lives exactly as long as the
tab. A logout, a browser restart, a second window — and the thread of a build that had already
changed the live catalog was gone, while the journal had held every word of it the whole time. The
history is the way back to it, and there is nothing to migrate: `chat_turns` has carried
`visitor_message` and `reply` from the start, so a conversation is reconstructible in full.

Three endpoints, each gated the way `getActivity` is:

| Task | Answers with | Gate |
|---|---|---|
| `listConversations` | the caller's own authoring conversations, newest activity first — or those that mention `search` anywhere: the words it was opened with, how many messages, whether one is still running — plus how many days they are kept | `user_id` + `persona` **in the WHERE**, not in a check afterwards |
| `loadConversation` | one conversation as **turns** — message, that turn's trail, the rendered reply | `loadOwnConversation()` |
| `deleteConversation` | gone, with its turns and events through the FKs' `ON DELETE CASCADE` | `loadOwnConversation()`, and a **running** conversation is refused |

Details that are decisions rather than plumbing:

- **A listing is the one endpoint where a missing predicate needs no guessed reference to leak.** It
  would hand over every administrator's conversations at once, so ownership is part of the query.
- **Turns, not a flat list of messages.** The panel shows a turn as three things — what was asked,
  what was done, what was answered — and a flat message list would resume a conversation with its
  work invisible. `getEvents()` carries `turnId` so the trail can go back under the message that
  caused it.
- **The running turn is not given a reply**, and the panel resumes into its busy state and polls for
  the ending. Handing the model a trailing user message with no answer would also make the next send
  two user messages in a row, which the API refuses.
- **Deleting a running conversation is refused rather than raced.** The turn is executing in another
  request that outlives the browser on purpose and journals as it goes; deleting the rows out from
  under it leaves that loop writing onto a turn that is not there. Stop it first — the panel says so.
- **A conversation with no turns is never listed.** `startConversation()` writes the row before the
  first message is sent, so an abandoned panel leaves one, and a list of those is a list nobody reads.
- **Search is over everything said, both sides**, not just the opener: the words an admin remembers
  ("the bench lamp") are as often in the fourth message as the first. It is a `LIKE` with `!` as its
  escape character — a backslash means different things under `NO_BACKSLASH_ESCAPES` — so a search
  for `_` or `50%` finds those characters rather than every conversation. The fragment and its
  parameters are built under one condition, because `setPreparedQuery()` refuses either without the
  other. The panel sends a search 250ms after the last keystroke and draws only the newest answer.
- **Deleted 60 days after the last message** (`CONVERSATION_RETENTION_DAYS`), with the images
  uploaded into them. **Its own rule, not the storefront journal's.** `ai_journal_retention_days` is a
  promise about what *visitors* typed — 0 by default, so an upgrade never deletes a corpus — and it
  used to prune these rows too: a store keeping visitor chats a week lost its build history with
  them, and one keeping them for ever never forgot a build. `pruneJournal()` now leaves the author
  persona alone, and `pruneExpiredConversations()` runs from **two** places: the maintenance cleanup,
  so a store where nobody opens the list still forgets on schedule, and the list itself before it
  reads, so an expired conversation is never offered for want of a cleanup that has not come round.
  By last activity; a row that never had a turn falls back to when it was made, which is what finally
  clears the empty rows `startConversation()` leaves. The list always says how long they are kept.
- **The panel asks before deleting, in place.** No `window.confirm`: a dialog blocks the page the
  panel is sitting on, and the Restore affordance already set the pattern for this surface.

Pinned by `tests/specs/backend/assistant-conversations.spec.ts`, which is token-free.

### Pictures and files in the chat box

The admin adds a picture, or another file a field of the store takes, with the paperclip, by pasting (a screenshot is the common case) or by
dropping a file anywhere on the panel. It serves two purposes that are usually different messages —
"this is the lamp", then "use it as the product image" — so the file has to outlive the request that
carried it.

| Step | Where | What happens |
|---|---|---|
| Upload | `uploadImage` → `ConfigboxAssistantUploadHelper::store()` | **At once, not with the message**: a file the assistant cannot use is refused while the admin is looking at the box they put it in. Size first (5 MB), then the **bytes** (`getimagesize()` — jpg, png, gif, webp, bmp, tif; never SVG, which is markup that can carry script), then 8000 px a side (the Messages API's limit). **A file that is no picture** (a gallery video, a store's own data sheet field) is kept when an image or file field the admin may write takes its extension and MIME type, up to that field's `maxFileSizeKb` (`inspectOtherFile()`); `REFUSED_EXTENSIONS` (scripts, markup, SVG) are refused whatever a field lists. Kept as `data/store/private/assistant_uploads/<user id>/<32 hex>.<ext>` plus a `.json` beside it |
| Send | panel → `sendMessage` | The message carries `attachments: [{id, name, width, height}]` — **references, never bytes**. The transcript is posted with every message and persisted to `sessionStorage`; one photo as base64 would bloat the one and overflow the other |
| Model | `sanitizeHistory()` | Each id is looked up **in the caller's own folder only** — an id from someone else's conversation, expired or made up, is silently left out, so a message cannot probe for one. Every message gets one line per image: `[Image upload <id>: <name>, <w> x <h> px]`, or `[File upload <id>: <name>, <n> KB]`. The **newest** message also gets the images themselves as base64 image blocks, before its text; older messages keep only their lines, because re-sending every image every turn multiplies its cost by the conversation's length, and the model's own reply already says what it made of it |
| Journal | `openTurn()` | `visitor_message` is stored **with** the lines, so a conversation resumed from the journal still names its images. The panel turns the lines back into image chips (`splitUploadLines()`, the same pattern as `MARKER_PATTERN`) and keeps them in what it posts next |
| Attach | `attach_uploaded_file` | This surface's own tool, **derived from `cbx_attach_image`'s definition** — the same grant-aware entity list, withheld exactly when that tool is. It resolves the id in the caller's folder, copies the file (attaching deletes what it is handed, and one upload may go on several records) and calls `ConfigboxMcpHelper::attachImageFile()`, which applies the **same scope check and audit line** `executeTool()` gives `cbx_attach_image`, the same field check and the same store. It is snapshotted and described in the trail exactly like `cbx_attach_image` |

**Which fields.** `ConfigboxMcpHelper::getAttachableFields()`: every image field, and every file field that declares both
`allowedExtensions` and `allowedMimeTypes` — so the product gallery (`product-media`) and a store's own fields, but not a
connector's PHP file. A record that cannot exist without its file is created by the same call: `fields` instead of `id`; in
the builder it is a draft like any new record. Where the field is not in use on the record (`appliesWhen`: a picker image on
a question without pictures) the file is stored and the answer carries a `warning`.

**The target field's own allow lists decide, for a URL and an upload alike.** Image fields differ —
a product image takes jpg, jpeg, gif, tif, bmp and png; an option picker image only jpg and png; none
takes webp — and their `allowedExtensions`, `allowedMimeTypes` and `maxFileSizeKb` are what an
administrator's own upload is held to. `ConfigboxImageFetchHelper::assertFitsProperty()` checks those
three before anything is stored and names what the field takes when it refuses. It is stricter than
the property's own check in one respect: the MIME test is never skipped for want of the fileinfo
extension — it falls back to the type `getimagesize()` read from the same bytes. The fetcher's own
list used to decide instead; it accepted WebP, fetched it, and the store then refused it in a
message about a MIME type.

BMP and TIFF can go on a field that takes them but are not sent to the model, which reads only jpeg,
png, gif and webp; it works from the upload line instead.

Pinned by `tests/specs/backend/assistant-image-upload.spec.ts` (token-free, the upload endpoint real)
and the WebP refusal in `tests/e2e-shared/specs/api/mcp-attach-image.spec.ts`.

### Where the settings end: customization

`getCustomizationBriefing()` tells the assistant what to answer when a wish goes beyond the settings (a question designed
differently, a new behaviour): first what a setting does, then that this is work for a developer or an AI coding agent in the
customization folder, with the pages of the public documentation, and the offer to write the brief. The addresses come from
`ConfigboxDocsLibrary::getWebsiteUrl()`, which also gives `cbx_search_docs` and `cbx_read_doc` their `url`; it follows the
route rule of the documentation site. The website documents the newest release: a page new in a development version answers
404 there until that release. The event `onConfigboxGetCustomizationLinks` changes the links.

### A turn outlives its page, so its ENDING has to be pollable too

`sendMessage` sets `ignore_user_abort`, so a build finishes whether or not the browser is still
there — half a product with no journal entry is far worse than a finished one nobody watched. The
consequence is easy to miss: the reply is delivered in that request's response, and after a reload
there is no such response coming. Three things had to be true for the panel that comes back to end
the turn properly, and none of them were:

1. **The conversation reference has to be in storage from the moment it exists.** It was persisted
   only when a turn ENDED, so a reload during the very first turn of a conversation restored nothing
   at all — no transcript, no reference, no poll.
2. **A resumed panel is busy but is NOT awaiting a reply of its own.** `setBusy(true)` sets both, and
   the poll stops on "the server says not running AND no reply of mine is in flight". Resuming
   therefore armed a condition that could never come true: the spinner ran for ever over work that
   had long finished.
3. **The reply has to come down the poll.** `getActivity` returns `running` from the newest turn row,
   and now returns that row's `reply` (and its rendered HTML) with it — `getTurnState()` reads both in
   one query. A NULL reply means running; no turn row at all means not running, which is a distinction
   `loadResult()` cannot make and a conversation opened but not yet used runs straight into.

Pinned by `assistant-panel.spec.ts` — "a turn that outlives its page finishes in the panel that comes
back", which stubs a six-second turn, reloads into it, and asserts the answer arrives in a panel that
never asked for it.

### `getActivity` answers only for the caller's own authoring conversations

The endpoint takes a reference from the request, and `core.manage` says someone may run the
assistant — not that they may read every conversation on the store. `loadOwnConversation()` is the
one place every caller-supplied reference goes through: it requires the `AADV-` shape, `persona =
'author'`, and the current **host** user id. A wrong reference and an unowned one give the same
answer — an empty trail — so the endpoint is not an oracle for which references exist.

Note that `user_id` on an authoring conversation holds the **host** account id (the back-office
user), not a ConfigBox customer id as it does on the storefront. The back office has no customer;
before this every admin conversation landed on `user_id` 0.

Pinned by `tests/specs/backend/assistant-conversation-ownership.spec.ts`, which is token-free.

---

## 9. The journal is shared — and the pipeline over it is not

Conversations, turns and events live in `#__configbox_chat_conversations`, `_turns` and `_events`,
the same tables the storefront advisor uses. The shape fits (`surface`, `reply`, `product_id` and
`cart_position_id` were already nullable) and a second set would drift.

What must **not** be shared is everything downstream of a shopper conversation. Left alone, an
admin's internal authoring conversation would be analysed with the storefront lessons-learned
prompt, folded into a product recommendation, and — with `ai_vendor_relay` on — quoted to the CBX
Insights Hub.

One named discriminator, `ConfigboxChatAdvisorHelper::PERSONA_AUTHOR`, is applied at every point the
two would mix. It is safe because the storefront's persona is a closed choice list — advisor, sales,
consultant — that `author` is not on and cannot be selected into.

| Reader | Excluded by |
|---|---|
| `ConfigboxChatAdvisorHelper::analyzeIdleConversations()` | `persona <> 'author'` |
| `ConfigboxChatReconcilerHelper::reconcile()` | the same, behind the sweep |
| `ConfigboxChatVendorRelayHelper::relayPending()` | nothing reaches it — closed upstream |
| The advisor journal list, its stat cards, trend and satisfaction aggregates | `buildJournalWheres()` and both aggregates that do not use it |

`ConfigboxUsageStatsHelper`'s `conversations_total` deliberately still counts everything: an
install-size signal, not a behavioural one, and no content leaves with it.

---

## 10. Settings

Their own side table, `#__configbox_config_admin_assistant` (migration `3.8.34`), and their own
group in the settings form. All they share with the storefront advisor is the **API keys**
— one per provider, see [AI providers](com_configbox_ai_providers.md) — resolved through
`ConfigboxChatAdvisorHelper::getSettings()`. The model may come from a different provider than the advisor's.

| Field | Default | What it does |
|---|---|---|
| `ai_admin_enabled` | `0` | **Off.** It writes to the live catalog with no undo, so an upgrade must not silently acquire an assistant with `catalog:write` |
| `ai_admin_model` | empty — *Recommended, currently Claude Sonnet 5* | Authoring is long-horizon work with many tool calls; a cheaper model loses the thread of a twenty-step build. **Empty is a listed choice**, not a missing one: the settings row exists before anyone opens the group, and an edit form renders what it loaded rather than the declared default — so it used to say "none selected" on a store that was running Sonnet |
| `ai_admin_max_tokens` | `8000` | See below |
| `ai_admin_reach` | `catalog` | `catalog`, `store` or `everything` — the scope grant for a turn. None of the three includes `code:write` |
| `ai_admin_read_also` | empty | Comma-separated scope areas read on top of the reach: `orders`, `customers`, `system` (property type `checkboxes`). Shown for `catalog` and `store` only. From CBX 4.1.0 |
| `ai_admin_snapshot_keep` | `10` | Automatic safety copies kept per product. 0 means the default, never "delete them all" — `prune()` reads it the same way |
| `ai_admin_follow_along` | `1` | Default for the panel's own toggle |

**Why 8000 and not the advisor's 2000.** A round here is a short plan *plus* the tool calls it
makes, and a tool call's arguments are whole records — a product with its translated fields is
hundreds of tokens before any of the six that follow it. At 2000, a build round was cut before it
emitted a single complete block and the turn ended having done nothing. The runtime floor is 1000.

`ai_advisor_enabled` and the storefront's persona, greeting, house rules, rate limit and `ai_may_*`
permissions are storefront-shaped and mean nothing here; none of them gate this surface.

---

## 11. The caching trap this surface exposed

`ConfigboxQuestion::getQuestion()` builds an instance once per process and clones it for every caller
after. That instance carries the question's **rules**, its validation, its calculation model and its
answers — everything a write can change — and `ConfigboxCacheHelper::purgeCache()` did not reach it:
purging clears the runtime cache the instance was *built from*, not the instance.

So a process that read a question, wrote it and read it again was served the pre-write object. An
authoring assistant does exactly that — write a rule, then verify the product — and a correct rule
appeared to have no effect at all, through four rounds of the assistant re-reading it, finding it
correct, clearing the cache and getting the same wrong answer. The same rule verified correctly from
a fresh process.

**This was never a panel bug.** The MCP stdio server and the HTTP transport are long-lived in the
same way, and had it too. The fix is at the source:

- `ConfigboxQuestion::forget()` drops the instances.
- `ConfigboxCacheHelper::forgetProcessCache()` calls it, so the cache and what was built from it are
  forgotten together rather than at each call site that remembers to.
- `purgeCache()` calls `forgetProcessCache()` — a purge is a forget plus a generation bump.
- The per-call boundary is the named `ConfigboxMcpHelper::forgetCachesBetweenToolCalls()`
  (`KenedoModel::forgetAllRecords()` + `ConfigboxAssignmentsHelper::forget()` +
  `forgetProcessCache()`), used by `dispatchInProcess()` and by this surface's `runTool()`.

See `com_configbox_mcp_server_internals.md` for why in-process dispatch is not equivalent to
process-per-call in general.

---

## 12. Related pages

- [MCP server](com_configbox_mcp_server.md) — the tool registry, the semantics, `cbx_verify_product`
- [MCP server internals](com_configbox_mcp_server_internals.md) — transports, dispatch, isolation
- [API tokens and scopes](com_configbox_api_tokens_and_scopes.md) — what a `catalog:write` token can do
- [Chat advisor](com_configbox_chat_advisor.md) — the storefront assistant and the journal it shares
- [Admin theming](com_configbox_admin_theming.md) — the `--cb-*` tokens the panel is built from
