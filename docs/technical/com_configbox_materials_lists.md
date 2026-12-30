---
sidebar_label: Materials lists (BOM)
sidebar_position: 26
description: The reference for the materials-list system - the data model, the resolver and its quantity pipeline, row kinds, groups, attributes, references and the check, freezing onto orders, the parts catalogue and its sources, the ERP hand-over, every interface, the customization seams, and three worked products.
---

# Materials lists (BOM) — the reference

> **Audience:** developers integrating with, extending or debugging the materials system, and
> the admin who wants to know exactly what the resolver does · **Scope:** everything from the
> tables to the interfaces; how-to reading is in the [Admin Guide](../admin-guide/materials/README.md)
> · **Last reviewed:** 2026-09-23 · **Code:** `helpers/bom.php` (the resolver, freezing, references,
> the check), `helpers/bompush.php` (the hand-over), `parts/` (the catalogue's sources),
> `models/bom*.php` and `models/part*.php`, `classes/ConfigboxBomRowKind*.php`

**What this is.** A product's *materials list* turns a configuration - the customer's answers -
into the parts production and purchasing need: which parts, how many, cut to what, carrying
which production attributes, and why. It is written once per product as rows, resolved per
configuration by the same rule and calculation engines that price and validate the product,
frozen onto every order the moment it is placed, checked against saved reference configurations
after every change, and handed to the ERP as one document. This page is the complete reference;
the admin guide says how to build one, this page says what happens when you do.

**Where things are.**

| Concern | Code | Admin | Guide |
|---|---|---|---|
| The resolver, freezing, references, the check | `helpers/bom.php` (`ConfigboxBomHelper`) | Materials → Preview / Check | [Build](../admin-guide/materials/build-a-materials-list.md) · [Check](../admin-guide/materials/check-a-materials-list.md) |
| Rows, groups, kits, attributes, references, history | `src/Catalog/Models/BomItemsModel.php`, `bomgroups.php`, `bomkits.php`, `bomkititems.php`, `bomchoices.php`, `bomitemattributes.php`, `bomreferenceconfigs.php`, `bomchanges.php` | Materials → Rows / Groups / Kits / References / History | [Build](../admin-guide/materials/build-a-materials-list.md) |
| Row kinds (the fifth kind is yours) | `classes/ConfigboxBomRowKind.php`, `ConfigboxBomRowKindRegistry.php`, `classes/bom_row_kinds/` | the row form's "Which part" radio | [Custom row kinds](../customization/com_configbox_custom_bom_row_kinds.md) |
| The parts catalogue and its sources | `src/Catalog/Models/PartsModel.php`, `partsources.php`, `partsyncruns.php`, `parts/core/`, `parts/sources/` | Materials → Parts / Part sources / Import runs | [Keep the catalogue in sync](../admin-guide/materials/keep-the-parts-catalogue-in-sync.md) |
| The ERP hand-over | `helpers/bompush.php` (`ConfigboxBomPushHelper`) | the order's Materials tab | [Work with an order's materials](../admin-guide/materials/work-with-an-orders-materials.md) |
| The spreadsheet round trip | `helpers/bomspreadsheet.php` | Materials → Check | [Check](../admin-guide/materials/check-a-materials-list.md) |
| Webhooks carrying materials | `helpers/webhooks.php`, `classes/ConfigboxWebhookEvents.php` | Webhooks | [Webhooks](com_configbox_webhooks.md) |
| The design and the research behind it | `docs/internal/specs/com_configbox_bom_proposal.md` | | |

---

## 1. The model in one page

A **part** is one entry of the catalogue: a part number (the key everything agrees on), a
title, a unit (`pc`, `m`, `m2`, `kg`, …), an optional pack size, weight and unit cost, a status,
and - when an ERP delivers it - the source it came from and the id it has there.

A **row** of a product's materials list says: *when this condition holds, the product needs
this part in this quantity*. The condition is an ordinary ConfigBox rule over the product's
questions (the same vocabulary as answer and question rules; empty means always). "This part"
is decided by the row's **kind**:

| Kind | The part is … | Stored as |
|---|---|---|
| `part` | one fixed part | `part_id` |
| `choice` | chosen by the answer(s) of one or two questions - a **grid** with one cell per answer (or per pair of answers), each cell a part or *no part needed*; a cell nobody filled in is an undecided cell | `row_question_id`, `column_question_id`, cells in `#__cbx_bom_item_choices` (old name `#__configbox_bom_item_choices`) |
| `pattern` | the part whose number a **pattern** yields - `PRF-{frame}-{width}` filled from the chosen answers' SKUs (or the typed entry of a free-input question), looked up in the catalogue | `part_number_pattern` |
| `kit` | every part of a named **kit** (a bundle shared across products), each times the kit's quantity of it | `kit_id` |
| *custom* | whatever a small PHP class says - the shipped `runlength` fills a length with standard segments, joiners and end caps | `kind` = the class key, settings in `kind_settings` |

"This quantity" is decided by the row's **measure**: a *quantity* (a fixed number, or a
calculation's result), or *cut to size* (pieces × length × width in a length unit, converted to
the part's unit). Either way the row may add **scrap** (a percentage) and **round** the line's
total - up to a whole unit, or up to whole packs of the part's pack size. The quantity is *per
configured unit*; a cart position of three multiplies it before the rounding.

Rows can sit in a **group**. A group carries one condition for all its rows (written once, and
the preview reports "group X does not apply" once instead of per row) and may **promise** that
*exactly one* or *at least one* of its rows applies. The promise is what catches the two classic
faults of a condition-based list: a part counted twice because two conditions overlap, and a
combination nobody wrote a row for. A row that holds and yields nothing on purpose - a grid cell
saying *no part needed*, a quantity of 0 - still keeps the promise.

A row may carry **attributes for production**: named values - a colour code from an answer's
SKU, an engraving the customer typed, a calculation's result, a fixed text - that travel with the
line to the production sheet, the CSV, the frozen order and the ERP. A product with a
**configuration code** ([how it is made](../customization/com_configbox_configuration_codes.md)) has it on every
line as the attribute `configuration_code`. It is never a key; it is for the shop floor and the ERP.

The **resolver** takes a product, a selection map and a position quantity and gives back the
lines (each with its part, quantity, cut, attributes, and a *reason* in words), the rows that did
not apply and why, the problems (what could not be resolved - never dropped silently), the
purchasing view (identical parts summed), the cut list, and the totals. Nothing is first-match:
every row whose condition holds applies.

A **reference configuration** is a saved selection map with the result the list is supposed to
give for it. Every change to the list runs every reference again and reports what changed - a
regression test for the list, so a rule edit that breaks another configuration is found by the
check, not by the shop floor. The **check** (per product and across all) adds the findings no
reference can give: obsolete parts, undecided cells, rows no reference ever exercises, answers no
row mentions, unknown part numbers.

The product's list has a **status** (draft / active) and a **revision**. Only an *active* list is
frozen onto an order; the revision is bumped by every change and stamped on every frozen line, so
an order says which version of the list it was built from.

On checkout the resolver runs once per cart position and the lines are **frozen** into the
order's own table - a copy production can trust, immune to later edits of the list. A planner can
correct a frozen quantity, remove a line or add a part; every correction is logged on the line.
The frozen materials feed the production sheet (PDF), two CSV views, the ERP **hand-over** (one
JSON document per order, pushed to a REST source or fetched over the API) and the webhooks.

The **parts catalogue** is a mirror of the ERP's item master, matched on the part number. A
**part source** (a CSV file, a drop folder, a REST endpoint, or a class of your own) imports it in
full or incrementally; a part the source stops delivering becomes *obsolete*, never deleted; a part
typed by hand is *provisional* until an import delivers its number and *adopts* it with its
identity kept. A source may also *take orders back*: the hand-over pushes an order's document to
it.

### 1.1 Vocabulary

| Word | Means | Not to be confused with |
|---|---|---|
| materials list, list | a product's rows, groups and attributes as a whole - what the admin builds | the *frozen* materials of an order |
| row (`materials-row`, `bom_items`) | one "when … then this part, this much" | a *line* - what a row yields for one configuration |
| line | one resolved entry: part, quantity, reason | a frozen line (`order_bom_lines`) - the same, written to an order |
| cell (`bom_item_choices`) | one entry of a grid row: an answer (pair) → a part, or no part | |
| kit (`bom_kits`, `bom_kit_items`) | a named bundle of parts with quantities, shared across products | a group |
| group (`bom_groups`) | rows sharing a condition, optionally with a promise | a kit |
| kind | how a row names its part: part, choice, pattern, kit, or a custom key | measure |
| measure | how a row says how much: a quantity or a cut | kind |
| attribute (`bom_item_attributes`) | a named value a line carries to production | an answer's attribute |
| configuration code | what the product's generator makes of a configuration; an attribute on every line | a part number, a SKU |
| reference (`bom_reference_configs`) | a saved selection map with the expected result | an order |
| the check | the findings report per product, plus where-used and replace-everywhere | the reference run, which the check includes |
| revision (`products.bom_revision`) | bumped on every change to the list; stamped on frozen lines | the part's `revision` (the ERP's) |
| status (`products.bom_status`) | draft / active: whether orders freeze the list | the part's status |
| part status | active / provisional / obsolete | the list status |
| source (`part_sources`) | where the catalogue's parts come from, and where orders may go | a webhook |
| sync run (`part_sync_runs`) | one import, with its counts and its verdict | a push |
| push (`order_bom_pushes`) | one hand-over of an order's document to one source | a webhook delivery |
| hand-over document | the order's materials as one JSON document | the production sheet |

---

## 2. The data model

Every table below is created by **one** update script, `helpers/updates/3.8.41.php` - guarded
(`tableExists` / `tableFieldExists`), every constraint named, `utf8mb4` / `utf8mb4_unicode_ci`.
The row kinds, measures, rounding, group promises, attribute sources and reference results are
string columns with the constants named in §2.15; the JSON columns are engine-owned and have no
property definition (the API never writes them directly).

```
products ──< bom_groups ──< bom_items ──< bom_item_choices   (grid cells)
   │              │             │  ├──< bom_item_attributes
   │              │             │  ├──> parts ──> part_sources ──< part_sync_log
   │              │             │  ├──> bom_kits ──< bom_kit_items ──> parts
   │              │             │  └──> calculations (quantity, pieces, length, width)
   ├──< bom_reference_configs   └──> questions (row/column axis)
   └──  bom_changes (no FK - the log outlives the product)

order_positions ──< cbx_classic_order_bom_lines    order_records ─ cbx_classic_order_bom_pushes ─ part_sources
cbx_order_line  ──< cbx_order_line_bom             (Commerce 2, when that table exists)
```

### 2.1 `#__cbx_bom_parts` - the catalogue

| Column | Type | Meaning |
|---|---|---|
| `id` | int unsigned, PK | |
| `part_number` | varchar(100), **unique install-wide** | the ERP's article number - the one key a person, a CSV, a product package and an adopting import agree on; a string, leading zeros kept |
| `title` | varchar(255) | the description as the ERP has it; not translatable |
| `description` | text, null | longer text for the people reading a list |
| `unit` | varchar(20), default `pc` | the unit quantities are counted in, as the ERP names it (`pc`, `m`, `m2`, `kg`, `l`); free text - the resolver recognises the length and area units of §3.5 |
| `pack_size` | decimal(20,4), null | units per pack, for rows that round to packs |
| `weight` | decimal(20,4), null | per unit, in the store's weight unit |
| `unit_cost` | decimal(20,4), null | per unit, base currency; shown only to users who may see costs |
| `revision` | varchar(40) | the ERP's revision of the part; frozen onto order lines |
| `status` | varchar(20), default `active` | `active` · `provisional` (made by hand, adopted by the next import delivering the number) · `obsolete` (no longer in its source; kept because rows may point at it) |
| `source_id` | int unsigned, null, FK → part_sources (SET NULL) | the import it came from; empty for a hand-made part |
| `external_id` | varchar(190), null | the source system's own key; unique per source (`source_id`, `external_id`) |
| `source_payload` | mediumtext, null | the raw imported record, JSON |
| `last_synced_at` | datetime, null | when an import last confirmed it |
| `last_sync_run_id` | int unsigned, null | the run that last delivered it - a complete full run marks every part it did **not** deliver obsolete by this id, not by timestamps |
| `created_at`, `updated_at` | datetime | |

Delete guard: refused while any row, grid cell or kit item names it (`describeUsesOfPart()`).
The pickers offer active and provisional parts; obsolete ones are never offered.

### 2.2 `#__cbx_part_sources` - where parts come from

| Column | Type | Meaning |
|---|---|---|
| `id` | PK | |
| `title` | varchar(200) | "Business Central, live" |
| `source_key` | varchar(60) | the adapter: `csv`, `rest`, `push`, or a customization's key (§8) |
| `settings` | mediumtext, null | the adapter's settings blob, secrets encrypted; write-only over the API (`apiSensitive`), posted as `ssetting_<adapter>_<field>` |
| `is_active` | tinyint, default 1 | whether the scheduled sync includes it (an inactive source still runs by hand) |
| `last_sync_at` | datetime, null | when the last run finished, whatever its outcome |
| `last_sync_status` | varchar(20) | `ok`, `failed`, or empty before the first run |
| `last_sync_message` | varchar(500) | the counts, or the error |
| `ordering` | int | |

Delete guard: refused while a part points at it.

### 2.3 `#__cbx_part_sync_log` - the import runs (`part-sync-run`)

Read-only everywhere (the model refuses edits; the API lists and reads). Written by
`ConfigboxPartSyncHelper` in chunks of 200 parts per transaction.

| Column | Type | Meaning |
|---|---|---|
| `id` | PK | |
| `source_id` | FK → part_sources (CASCADE) | |
| `mode` | varchar(20), default `full` | `full` (the whole catalogue; what was not seen goes obsolete) · `incremental` (what changed since the last successful run) |
| `started_at`, `finished_at` | datetime | `finished_at` empty while it runs |
| `status` | varchar(20), default `running` | `running` · `ok` · `failed` (a run the source had nothing for is *skipped* and never logged) |
| `seen_count`, `created_count`, `updated_count`, `adopted_count`, `obsoleted_count` | int | the counts |
| `state` | mediumtext, null | the adapter's resume point (a next link, an offset, a cursor) - a run that hits its request budget stops cleanly and continues on the next tick |
| `message` | text, null | the counts of a finished run, or the error of a failed one |

### 2.4 `#__cbx_bom_groups` - rows under one condition (`materials-group`)

| Column | Type | Meaning |
|---|---|---|
| `id` | PK | |
| `product_id` | FK → products (CASCADE) | a group never moves between products |
| `title` | varchar(255) | "Drawer set, four drawers"; carried onto frozen lines as `group_title` |
| `rules` | text, null | the condition; empty = always. The API takes the nested authoring form (`{"all": [{"question": 11, "operator": "==", "value": 22}]}`, with `any` and `not`), never the stored token stream |
| `expect` | varchar(20), default `''` | the promise: `''` · `exactly_one` · `at_least_one` |
| `published` | tinyint, default 1 | an inactive group takes its rows out |
| `ordering` | int | per product |

Its own table rather than a parent row: Kenedo aliases a join by the parent model's name, so a
self-referential join would collide with itself.

### 2.5 `#__cbx_bom_items` - the rows (`materials-row`)

| Column | Type | Meaning |
|---|---|---|
| `id` | PK | |
| `product_id` | FK → products (CASCADE) | a row never moves between products |
| `group_id` | null, FK → bom_groups (CASCADE) | must be a group of the same product |
| `kind` | varchar(20), default `part` | `part` · `choice` · `pattern` · `kit` · a custom kind's key |
| `part_id` | null, FK → parts (RESTRICT) | kind `part`; forced null otherwise |
| `part_number_pattern` | varchar(255), null | kind `pattern`; at least one `{internal_name}` placeholder, each a question of the product; forced null otherwise |
| `kit_id` | null, FK → bom_kits (RESTRICT) | kind `kit`; forced null otherwise |
| `kind_settings` | mediumtext, null | a custom kind's settings blob, written through the `ksetting_<kind>_<field>` fields the kind declares - never directly |
| `row_question_id` | null, FK → questions (RESTRICT) | kind `choice`: the grid's rows - a question of the product with predefined answers |
| `column_question_id` | null, FK → questions (RESTRICT) | kind `choice`, optional: the grid's columns; must differ from the row axis |
| `measure` | varchar(20), default `quantity` | `quantity` · `cut` |
| `quantity` | decimal(20,4), default 1 | per configured unit, in the part's unit; overridden by the calculation; forced to 1 on a cut row |
| `quantity_calculation_id` | null, FK → calculations (RESTRICT) | wins over `quantity` |
| `scrap_percent` | decimal(7,4), default 0 | added before the rounding; 10 = ten percent more |
| `rounding` | varchar(20), default `none` | `none` · `whole` · `pack` (needs a pack size on the part - validated) |
| `cut_pieces`, `cut_pieces_calculation_id` | decimal / FK | pieces per configured unit; empty = one |
| `cut_length`, `cut_length_calculation_id` | decimal / FK | one of the two is required on a cut row |
| `cut_width`, `cut_width_calculation_id` | decimal / FK | for sheet material; with a width the consumption is an area |
| `cut_unit` | varchar(10), default `mm` | `mm` · `cm` · `m` · `in`; anything else is reset to `mm` |
| `rules` | text, null | the condition; same shape as a group's |
| `valid_from`, `valid_to` | date, null | a part changeover on a date without touching the condition; `valid_from <= valid_to` |
| `is_finished_item` | tinyint, default 0 | kind `part` only: the part IS the configured product as the ERP stocks it |
| `note` | varchar(255) | a maintainer's note; never on an order |
| `published` | tinyint, default 1 | |
| `ordering` | int | per product |

The four calculation FKs, the two question FKs, the part and the kit FKs are RESTRICT as a
backstop; the readable refusals come from the models' delete guards (§5.2). Besides the columns
the model has `what` and `how_many` (the two derived listing columns), `choices` (the grid,
below), `attributes` (child entries) and the dynamic `ksetting_*` rows of a custom kind.

### 2.6 `#__cbx_bom_item_choices` - the grid cells

A property, not a model (`KenedoPropertyBomchoices`, derived storage): the row's `choices`.

| Column | Type | Meaning |
|---|---|---|
| `bom_item_id` | FK → bom_items (CASCADE) | |
| `x` | bigint, default 0 | the **column** answer id (`column_question_id`'s answer); 0 without a second axis |
| `y` | bigint, default 0 | the **row** answer id |
| `part_id` | null, FK → parts (RESTRICT) | the part; **null is a decided "no part needed"**; a **missing row** is an undecided cell |

Primary key (`bom_item_id`, `x`, `y`). API value: a list of `{row_answer_id, column_answer_id,
part_id | null}`; the admin form posts `choices[<row answer>][<column answer>] = '' | 'none' |
<part id>` (`none` is a form sentinel for null; absent = leave the cells alone).

### 2.7 `#__cbx_bom_item_attributes` (`materials-row-attribute`)

| Column | Type | Meaning |
|---|---|---|
| `id` | PK | |
| `bom_item_id` | FK → bom_items (CASCADE) | |
| `name` | varchar(60) | the key production or the ERP sees: `colour`, `engraving`, `drill_pattern` |
| `source` | varchar(20), default `text` | `text` · `answer_code` · `entry` · `calculation` |
| `value` | varchar(255) | for `text`; forced empty otherwise |
| `question_id` | null, FK → questions (RESTRICT) | for `answer_code` and `entry`; must belong to the row's product |
| `calculation_id` | null, FK → calculations (RESTRICT) | for `calculation` |
| `ordering` | int | per row |

### 2.8 `#__cbx_bom_kits` and `#__cbx_bom_kit_items` (`materials-kit`, `materials-kit-item`)

A kit: `id`, `name` (varchar 200 - a product transfer matches a kit by this name on the target
install), `note`, `ordering`. Unconditional, one level (parts, not kits), shared across
products; the condition sits on the row. Delete guard: refused while a row names it.

A kit item: `id`, `kit_id` (FK → kits, CASCADE), `part_id` (FK → parts, RESTRICT), `quantity`
(decimal(20,4), default 1, must be positive), `ordering`.

### 2.9 `#__cbx_bom_reference_configs` (`materials-reference`)

| Column | Type | Meaning |
|---|---|---|
| `id` | PK | |
| `product_id` | FK → products (CASCADE) | |
| `title` | varchar(255) | what the configuration stands for |
| `selections` | mediumtext | JSON `{"<questionId>": <answerId or entry>, …}`; keys digits, values scalar |
| `expected` | mediumtext, null | JSON `{"parts": [{"partNumber", "unit", "quantity"}], "problems": []}`; empty on create → the first run adopts its result |
| `last_run_at` | datetime, null | read-only |
| `last_result` | varchar(20) | read-only: `''` · `pass` · `differs` · `error` · `stale` |
| `last_diff` | mediumtext, null | read-only JSON `{"actual", "added", "removed", "changed", "problems"}` - so "accept" needs no second resolution |
| `ordering` | int | |

The run columns are the runner's: the model restores them from the stored record on every
update and nulls them on insert.

### 2.10 `#__cbx_bom_changes` - the history (`materials-change`)

Read-only. `id`, `product_id` (**no FK** - a deleted product's log is still a log),
`revision` (the list's revision **after** the change), `record_type` (`row` · `group` ·
`reference` · `product`), `record_id`, `action` (`create` · `update` · `delete`), `summary`
(varchar 500, in words), `before` / `after` (JSON), `user_id`, `changed_at`. Indexed by
(`product_id`, `revision`).

### 2.11 Columns on `#__cbx_products`

| Column | Type | Meaning |
|---|---|---|
| `bom_status` | varchar(20), default `draft` | `draft` (built, not frozen onto orders) · `active` (every order line gets its materials); anything else is coerced to `draft`; a product copy starts as `draft` with revision 0 |
| `bom_revision` | int unsigned, default 0 | read-only; bumped by every change; frozen onto lines as `definition_revision` |
| `configuration_code_pattern` | varchar(255) | `WB-{frame}-{width}`; filled per configuration into the `configuration_code` attribute of every line; never a key |

The products model also exposes `materials_groups`, `materials_rows` and `materials_references`
as child entries (the product's list travels with a product transfer).

### 2.12 The frozen lines - `#__cbx_classic_order_bom_lines` and `#__cbx_order_line_bom`

No model; written and read by `ConfigboxBomHelper`. The legacy table keys by `order_id` +
`position_id` (FK → order positions, CASCADE - the only FK); the Commerce 2 table, created only
when `#__cbx_order_line` exists, keys by `order_id` + `line_id` (FK → order lines). Both share
the same 30 columns:

| Column | Meaning |
|---|---|
| `bom_item_id`, `part_id` | provenance, **no FK** - the definition may change or vanish, the order may not |
| `group_title`, `kit_name` | the group's title and the kit's name at freeze time |
| `part_number`, `part_title`, `part_revision`, `part_status`, `source_key`, `external_id`, `unit` | the part as it was |
| `quantity_per_unit` | before the position quantity |
| `quantity` | the line total, scrap and rounding applied |
| `cut_pieces`, `cut_length`, `cut_width`, `cut_unit` | the cut |
| `attributes` | JSON `name => value`, incl. `configuration_code`; null when none |
| `unit_weight`, `unit_cost` | the part's, at the time |
| `definition_revision` | the product's `bom_revision` that produced the line |
| `is_finished_item` | |
| `is_manual`, `original_quantity`, `edited_by`, `edited_at`, `is_removed` | the corrections (§6.2) |
| `reason` | the resolver's story, or "Added by hand" |
| `problem` | varchar(500); cleared when a planner corrects the quantity |
| `ordering` | within the position |

### 2.13 `#__cbx_classic_order_bom_pushes` - the hand-overs

No model, no FKs (a push record outlives its source). `id`, `order_id`, `source_id`,
`source_title` (at push time), `status` (`ok` · `failed`), `trigger_kind` (`manual` · `status` ·
`api`), `idempotency_key` (varchar 100 - changes only when the lines do), `erp_document_id`
(what the ERP answered), `message` (the confirmation or the error), `pushed_by`, `pushed_at`.
One row per attempt: a failed push and its retry are both on record.

### 2.14 Settings (`#__cbx_config`)

| Setting | Meaning |
|---|---|
| `bom_email_status` | the order status at which the shop-manager notification carries the materials as CSV attachments (the purchasing list, all lines, the cut list); 0 = never |
| `bom_push_status` | the order status at which the frozen materials are pushed to every active source that can take orders; 0 = by hand only |

### 2.15 The constants

| Where | Constants |
|---|---|
| `ConfigboxModelParts` | `STATUS_ACTIVE` `active` · `STATUS_PROVISIONAL` `provisional` · `STATUS_OBSOLETE` `obsolete` |
| `ConfigboxPartSyncHelper` | `MODE_FULL` `full` · `MODE_INCREMENTAL` `incremental` · `STATUS_RUNNING` · `STATUS_OK` · `STATUS_FAILED` · `STATUS_SKIPPED` (never logged) · `CHUNK` 200 |
| `ConfigboxModelBomItems` | `KIND_PART` · `KIND_CHOICE` · `KIND_PATTERN` · `KIND_KIT` · `MEASURE_QUANTITY` · `MEASURE_CUT` · `ROUNDING_NONE` `none` · `ROUNDING_WHOLE` `whole` · `ROUNDING_PACK` `pack` |
| `ConfigboxBomHelper::getRowKindChoices()` | the four kinds plus every registered custom kind, with labels |
| `ConfigboxModelBomGroups` | `EXPECT_NOTHING` `''` · `EXPECT_EXACTLY_ONE` · `EXPECT_AT_LEAST_ONE` |
| `ConfigboxModelBomItemAttributes` | `SOURCE_TEXT` · `SOURCE_ANSWER_CODE` · `SOURCE_ENTRY` · `SOURCE_CALCULATION` |
| `ConfigboxModelBomReferenceConfigs` | `RESULT_NONE` `''` · `RESULT_PASS` · `RESULT_DIFFERS` · `RESULT_ERROR` · `RESULT_STALE` |
| `ConfigboxBomPushHelper` | `STATUS_OK` · `STATUS_FAILED` · `TRIGGER_MANUAL` · `TRIGGER_STATUS` · `TRIGGER_API` |
| `KenedoPropertyBomchoices` | `TABLE` · `NO_PART` `none` (the form sentinel for a null cell) |
| `ConfigboxBomHelper` | `LOG_CHANNEL` `custom_bom` |

---

## 3. The resolver - from selections to lines

`ConfigboxBomHelper::resolve($productId, array $selections, $positionQuantity = 1)` is the one
function every surface calls: the preview, the API's `materials/resolve`, the MCP tool, the
reference run, the check, and the freeze at checkout (`resolveForPosition($positionId)` loads a
cart position's selections and quantity and calls it). `$selections` is the configurator's
selection map - `questionId => answerId | typed value`, exactly what `ConfigboxConfiguration::getSelections()`
gives - so the resolver evaluates the very same rules and calculations the storefront does, on
the very same input.

### 3.1 The pass

1. **The product.** `bom_status`, `bom_revision` and `configuration_code_pattern` are read; the
   result carries `status` and `revision`. A pattern is filled at once (§3.6); a placeholder it
   cannot fill is a product-level problem, and the code is still built with what it could fill.
2. **Groups, decided once each.** For every group: inactive → does not hold ("Group X is
   inactive"); its rule is evaluated (`evaluateRule`, the rule engine on the selection map); an
   evaluation error is a product-level problem and the group does not hold; otherwise the group
   holds or not, with its reason in words ("Group X applies - Answer in Frame is Steel").
3. **Rows, in their ordering.** For every row, the first of these that applies decides:
   - inactive → skipped ("The row is inactive");
   - its group does not hold → skipped with the group's reason;
   - its group is missing from the loaded set (inactive) → skipped;
   - `valid_from` in the future or `valid_to` in the past (compared as `Y-m-d` against today) →
     skipped, naming the date;
   - its rule cannot be evaluated → **a problem line** with quantity 0 (never silence);
   - its rule does not hold → skipped ("The row's condition does not hold - …");
   - otherwise the row holds. Its reasons so far: the group's reason (if any) and "The row
     always applies" or "The row's condition holds - …".
4. **What the row yields** (§3.2) - zero, one or several lines, and possibly skipped entries
   (a grid cell saying no part). Each line gets its reasons joined with ` · `: the group's, the
   row's, the kind's (which cell, which pattern, which kit) and the quantity's (§3.3).
5. **A quantity of 0 without a problem** is not a line: it goes among the skipped entries as
   "The quantity is 0 - …" - the calculation said none, or the row says 0 on purpose - and the
   row still counts as applied for its group's promise. (A negative calculation result is a
   problem; `-0` is normalised to `0`.)
6. **Attributes** (§3.6) are evaluated per line; one that cannot be evaluated is a problem on
   the line. The configuration code, when there is one, is added as `attributes.configuration_code`.
7. **The finished item.** The first line without a problem whose row is flagged
   `is_finished_item` becomes `finishedItem` - "this configuration is the stocked article
   X" - and the other lines are for information.
8. **Group promises** (§3.4) are checked once all rows are through.
9. **Views of the result:** `flattened` (identical parts summed - the purchasing view; cut lines
   never merge across different dimensions), `cutList` (the lines with a cut), `totals`.

Every row that holds is processed. There is no first-match, no "stop at the first problem", no
ordering dependency other than the order of the lines in the output.

### 3.2 What a row yields, by kind

| Kind | Yields | And when it cannot |
|---|---|---|
| `part` | one line of `part_id` | no part set → a problem line "The row names no part" |
| `choice` | the part in the cell the current answer(s) pick, with the kind reason "cell Steel x 1200"; a cell saying *no part* → a skipped entry with that reason; the row's factor for the line is 1 | no answer chosen for an axis → a problem line naming the question; no cell for the answer (pair) → a problem line "undecided cell …" |
| `pattern` | the part whose number `fillPattern()` yields (§3.5), kind reason "part number PRF-ST-1200 from pattern PRF-{frame}-{width}" | a placeholder with nothing to fill → a problem line naming the placeholder; a number the catalogue lacks → a problem line **carrying that number** (`partNumber` set, `partId` 0) so the check and the order say what is missing |
| `kit` | one line per kit item, `factor` = the item's quantity, kind reason "from kit Power module 2+2, 2 per kit"; an obsolete kit part is a problem on its line | a kit with no items → nothing (and the check reports the empty kit) |
| custom | what the kind's `resolve()` yields (§11.1): part numbers with factors and a reason each, looked up in the catalogue like a pattern's | `fail()` → one problem line with the kind's message; a number the catalogue lacks → a problem line carrying it |

A kit row's quantity, scrap and rounding apply to **each** line of the kit: base quantity ×
the kit item's quantity (the `factor`) × scrap, then the rounding. Pack rounding on a kit row
rounds the parts that have a pack size and leaves the others whole (a bundle of runners, a
handle and screws is not eight problems); on a plain part row a missing pack size is a problem.

### 3.3 The quantity pipeline

`makeLine()` computes every line the same way, whatever the kind:

```
base      = fixed quantity | calculation result             (measure = quantity)
          | pieces × length [× width] → the part's unit     (measure = cut, §3.5)
base      = base × factor                                   (a kit item's quantity; 1 otherwise)
base      = base × (1 + scrap% / 100)                        (when scrap > 0)
quantityPerUnit = round(base, 4)                            ← what ONE configured unit needs
total     = base × positionQuantity                         (the cart position's quantity)
total     = ceil(total)                                     (rounding = whole)
          | ceil(total / packSize) × packSize               (rounding = pack; the part's pack size)
quantity  = round(total, 4), -0 → 0                         ← what the order line needs
```

Points that matter:

- **The rounding is one step, on the line total, after the position quantity.** Two units of
  a product needing 0.6 m each are 1.2 m → 2 m whole, not 2 × 1 m. That is the purchasing
  answer; the per-unit figure is still there as `quantityPerUnit`.
- **A calculation replaces the fixed quantity** ("Wins over the fixed quantity"); it is not
  multiplied with it. The fixed field is ignored while a calculation is chosen.
- **A calculation's result is a per-unit count, unrounded.** 7400 mm / 1500 + 1 = 5.93
  brackets; the row's *whole* rounding makes 6. To round **before** multiplying with something
  else - four screws per bracket - round inside the formula: `ceil(len / 1500 + 1) * 4` (§4).
- **Scrap is a percentage of the base**, applied before the position quantity and before the
  rounding; the reason says "plus 3% scrap".
- **A calculation that throws or gives a non-number is a problem on the line**, never a silent
  zero; a negative result is a problem too; **zero is an answer** ("no label holders") and the
  row ends among the skipped (§3.1 step 5).
- Every step that changed the figure adds to the line's reason: "Quantity from calculation
  Brackets along the run gives 5.9333, times 2 configured units, rounded up to 12".
- `unitWeight` and `unitCost` come from the part; the totals multiply them by `quantity`. A
  line whose part has no weight (or cost) leaves the total unknown (`null`), not zero.

### 3.4 Group promises

After all rows: for every group that is active and holds, the rows that **applied** are counted
(a row applied when it held and yielded lines - or yielded nothing on purpose). Then:

| `expect` | Problem when |
|---|---|
| `any` | never |
| `exactly_one` | applied ≠ 1: "Group X promises exactly one of its rows, but N apply." |
| `at_least_one` | applied = 0: "Group X promises at least one of its rows, but none applies." |

A promise failure is a **product-level problem** (in `problems`, counted in `totals.problems`,
frozen onto the order as a line with only a problem) - the shop floor sees it, the reference run
sees it, the check reports the reference as differing.

### 3.5 Cuts, units and patterns

**A cut row** says pieces (fixed or a calculation), a length and optionally a width (each fixed
or a calculation), and the unit the dimensions are in: `mm`, `cm`, `m`, `in`, `ft`. The
consumption in the **part's** unit:

| Part unit | Consumption |
|---|---|
| an area unit (`m2`, `cm2`, `mm2`, `in2`/`sqin`, `ft2`/`sqft`) and a width is given | pieces × length × width, converted |
| a length unit (`mm`, `cm`, `m`, `in`, `ft`) | pieces × length, converted |
| anything else (`pc`, `kg`, …) | the pieces; the dimensions ride along on the line's `cut` |

The `cut` block on the line (`pieces`, `length`, `width`, `unit`) is what the cut list and the
production sheet print ("1 × 3.2 × 1.1 m"); the quantity is the consumption after scrap and
rounding (3.52 m² + 12 % = 3.9424 m²). A missing or non-positive length is a problem line. The
reason spells the arithmetic out: "1 pieces of 3.2 x 1.1 m make 3.52 m2, plus 12% scrap".

**A pattern** (`part_number_pattern` on a row, `configuration_code_pattern` on the product) is
text with `{internal_name}` placeholders naming the product's questions. `fillPattern()`
replaces each with the chosen answer's **SKU** (for a question with answers) or the **typed
entry** (for a free-input question); a placeholder naming no question of the product is refused
at save time ("names {x}, which is no question of the product"), and a placeholder with nothing
to fill at resolve time (no answer chosen, an answer without a SKU) is a problem naming it.
The filled number is looked up in the catalogue; a hit is the line's part, a miss is a problem
line carrying the number. Patterns are the way to write one row for a whole family of parts
(`UPR-{height}-{depth}` for 3 × 2 uprights) - the check's *seed rows from the answers' SKUs*
does the opposite: one row per answer.

### 3.6 Attributes and the configuration code

An attribute row (`bom_item_attributes`) on a row has a `name` and a `source`:

| `source` | Value | Needs |
|---|---|---|
| `text` | the fixed `value` | |
| `answer_code` | the chosen answer's SKU of `question_id` | a question with answers |
| `entry` | what the customer typed into `question_id` | a free-input question |
| `calculation` | the result of `calculation_id` | a calculation of the product |

A source that needs a question refuses to save without one, or with another product's. At
resolve time an attribute whose value cannot be determined (no answer chosen, an answer without a
SKU, a calculation that fails) is a **problem on the line**, and the attribute is omitted. The
attributes are a flat `name => value` map on the line (`attributes`), frozen as JSON, printed on
the production sheet and the CSV (one `attr:<name>` column each in the production view), and
part of the hand-over document.

The configuration code is `configurationCode` on the result **and** `attributes.configuration_code` on every
line, so a line never travels without the code of the configuration it belongs to. It is what
the ERP and the shop floor label the job with - never a key of anything in ConfigBox. It comes from the product's
generator ([Configuration codes](../customization/com_configbox_configuration_codes.md)) and is not part of the materials
add-on. A frozen list has the code of its order line; a list resolved for a preview has one only from generators that
work it out from the configuration alone (`isRepeatable()`). A code made later ("Generate the code again") is written into
the frozen list too (`ConfigboxBomHelper::setCodeOfFrozenMaterials()`).

### 3.7 The result

`resolve()` returns one array; the API's `materials/resolve`, the MCP tool and the preview show
it as is (the preview adds the words). Its keys:

| Key | Holds |
|---|---|
| `productId`, `revision`, `status` | the product, its list revision and status at the time |
| `positionQuantity` | the multiplier the caller asked for |
| `configurationCode` | the configuration code, or `''` |
| `lines[]` | the resolved lines, in row order (kit lines in kit-item order) - see below |
| `skipped[]` | the rows (and cells) that did not yield: `rowId`, `groupId`, `groupTitle`, `partNumber`, `partTitle`, `what` (the pattern, the grid's axes, the kit, a custom kind's description - for a row with no fixed part), `why`, `applied` (the row held and yielded nothing on purpose) |
| `problems[]` | product-level problems in words: the configuration code, a group's condition, a group's promise |
| `flattened[]` | the purchasing view, keyed by part number and unit: `partId`, `partNumber`, `partTitle`, `partStatus`, `unit`, `quantity` (summed), `lines` (how many merged), `unitWeight`, `unitCost`; a problem line with no quantity is left out |
| `cutList[]` | the lines with a `cut` |
| `totals` | `lines` (count), `weight` (kg, or `null` when any line's part has none), `cost` (or `null`), `problems` (product-level + lines with a problem) |
| `finishedItem` | the first clean line of a row flagged as the finished item, or `null` |

One **line**:

| Key | Holds |
|---|---|
| `rowId`, `groupId`, `groupTitle`, `kind` | where it came from |
| `partId`, `partNumber`, `partTitle`, `partStatus`, `partRevision`, `unit` | the part (`partId` 0 with a `partNumber` = a number the catalogue lacks) |
| `sourceKey`, `externalId` | the part's source and its id there (the ERP's), for the hand-over |
| `quantityPerUnit` | what one configured unit needs, after scrap, before the position quantity and the rounding |
| `quantity` | the line total, after the position quantity and the rounding - what the order needs |
| `cut` | `null`, or `{pieces, length, width, unit}` |
| `attributes` | `name => value`, including `configuration_code` |
| `unitWeight`, `unitCost` | from the part, or `null` |
| `isFinishedItem` | the row's flag |
| `reason` | the whole story in words, ` · `-separated |
| `problem` | `''`, or what could not be resolved - a line with a problem has the quantity it could compute (often 0) and is counted in `totals.problems` |

Everything a surface shows - the preview's "Why" column, the production sheet's lines, the
frozen order lines, the hand-over document - is a projection of this array.

---

## 4. Calculations in a materials list

Quantities, pieces, lengths and widths may each come from a **calculation** of the product - a
formula, a matrix or code, evaluated by the calculation engine on the selection map exactly as a
price calculation would be ([Calculation engine](com_configbox_calculation_engine.md)). What is
specific to materials:

- **Formula fields that count.** A question's `selected` field is the typed number of a
  free-input question or the chosen answer's id of one with answers - for a quantity, the
  latter is useless. `selectedAnswer.sku` is the chosen answer's SKU **as a number** (`null`
  when it is not numeric): a "Shelf levels 3/4/5/6/8" dropdown whose SKUs are `3`..`8` gives the
  level count; a "Grommets None/1/2/4" dropdown with SKUs `0`,`1`,`2`,`4` gives the count. The
  authoring assistant and the MCP describe tool list it under *Related to answers*.
- **Rounding inside the formula.** The row's rounding (§3.3) comes after the position
  quantity, so a count that is multiplied by something else inside the formula must be rounded
  there: `ceil(length / 1500 + 1) * 4` screws for the brackets. `ceil`, `floor`, `round`, `min`
  and `max` are the registry (`ConfigboxCalcTermFunction::getAllowedFunctions()`); the formula
  editor and `cbx_describe_calculations` list them. Any other name is refused at authoring and at
  evaluation.
- **Precedence is arithmetic.** `length / 1500 + 1 * 4` is `length / 1500 + 4`. A bracket is a
  `group` term in the authoring vocabulary (`{"group": [ … ]}`), a nested array in the stored
  JSON.
- **A calculation is a per-unit figure.** It never sees the position quantity; the resolver
  multiplies afterwards.
- **Rules on free-input questions** compare numbers only when the question is restricted to
  them: a `>` on a textbox needs `input_restriction: integer` (or a numeric type), or the rule
  editor refuses the operator.
- **What a failing calculation does:** a problem on the line, the calculation's message
  included; the resolver never turns an exception into a silent 0.
- **Known engine gap.** A question's *price multiplier* (`multiplicator`) is applied to a
  matrix or code calculation's result but not to a formula's - the engine returns the formula
  as is. For a per-metre price on a length question, put the factor into the formula
  (`length / 1000 * 38`). This concerns pricing, not materials, but the sample products meet it.

---

## 5. References and the check

### 5.1 A reference configuration

A reference (`bom_reference_configs`) is a product, a title, a **selection map** (the same
`questionId => selection` JSON the resolver takes) and an **expected** snapshot. It is saved
from the preview ("Save as reference" keeps the selections *and* the current result), over the
API/MCP (`materials-reference` with `selections`; the first run adopts what it finds), or by
hand.

The **snapshot** (`snapshotForReference()`) is deliberately narrow: the purchasing view - part
number, unit, summed quantity per part, sorted - plus the problems (product-level, and per line as
`partNumber: problem`). Reasons, row ids, attributes and ordering are not part of it, so a
cosmetic change (a note, a reordered row, a reworded reason) never fails a reference; a different
part, quantity or problem does.

**A run** (`runReference()`):

| Result | When |
|---|---|
| `pass` | the actual snapshot equals the expected one |
| `differs` | parts were added, removed, or changed quantity, or the problems differ - the diff (`added`, `removed`, `changed` with from/to, `problems`) is stored with the run |
| `stale` | a selection names an answer or question that no longer exists: the configuration cannot be ordered any more, so the list it would give says nothing (`findStaleSelections()`) |
| `error` | the resolver threw |

The first run of a reference without an expected snapshot **adopts** the actual one as expected
(the baseline - so the run after that is the first real comparison; a reference saved from a
result that already carries problems adopts those too). "Accept" (`acceptReferenceResult()`)
makes the latest actual snapshot the expected one and logs it in the product's history.

**When references run:** on every change to the list (`runReferencesAfterChange()` is called
by the models of rows, cells, groups, attributes, kits, the product's pattern and status, and by
*replace part everywhere*), on demand per product and per reference (the preview, the check
screen, the API, the MCP tool, the CLI), and by the check across all products.

### 5.2 The check

`checkProduct($productId)` returns findings, each `{level: danger|warning|info, text, rowId?,
referenceId?}`. What it looks at, and the finding (the row is named as "materials row X of
product Y, ID n"):

| Level | Finding |
|---|---|
| danger | a `part` row **names no part** · a row's part is **obsolete** · a row **rounds to packs** but the part has no pack size · a `choice` row **names no question** to choose by · a grid has **undecided cells** (an answer or pair no cell covers - `undecidedCellsOfRow()` names them) · a `pattern` row has **no pattern**, or its pattern **names a placeholder that is no question** of the product · a pattern or custom-kind row yields a **part number the catalogue does not have** (resolved through the references' selections) · a `kit` row names a kit that **holds no parts** · a custom-kind row's kind is one **this install does not have** (a customization is missing) or the kind says the row **is not set up** (`getConfigurationProblem()`) · a reference reports **differs** or **error** |
| warning | a row's part is **provisional** ("which no import has confirmed yet") · **no row or group mentions** an answer of a question the list otherwise depends on ("None of Back panel - fine if the same parts apply either way, a gap otherwise"; a question none of whose answers is ever named is left alone) · the product has **no reference configuration** · a reference is **stale** |
| info | the product has **no rows** yet · the list is **still in progress** (draft), so orders get no materials · a row is **never used** by any reference (`findRowsNoReferenceTriggers()` resolves every reference and marks the rows that yielded lines or held and yielded nothing on purpose - "a dead row, or a missing reference") |

"Mentions" means: named as an axis answer of a grid, in a cell, in a row's or group's rule, or as
a SKU a pattern would use.

`checkAllProducts()` runs it for every product with rows and is what the check screen's
overview, the dashboard's count (`countProductsInTrouble()`) and the CLI use.

**Where is a part used** (`describeUsesOfPart()`): every row, grid cell, kit item and
custom-kind setting naming it, across products - the same list the part's delete guard shows.
**Where is an answer / a question used** (`describeUsesOfAnswer()`, `describeUsesOfQuestion()`):
grid axes and cells, attributes, pattern placeholders, the product's configuration code pattern,
custom-kind settings - scoped to the question's product, and the reason an answer or question in
use refuses to be deleted.

**Replace a part everywhere** (`replacePart($from, $to)`): re-aims every row, cell and kit
item from one part to another across all products, logs one history entry per affected
product, and runs the affected products' references. The old part stays in the catalogue.

**Seed rows from the answers' SKUs** (`seedFromSkus($productId)`): for every answer with a SKU,
a provisional part with that number when the catalogue has none, and a row of one of it when the
answer is chosen; safe to run again (what is there stays). The quick way from a SKU-labelled
catalogue to a first list.

**The spreadsheet round trip** (`ConfigboxBomSpreadsheetHelper`): every row and grid cell -
undecided ones included - as CSV; edited in a spreadsheet and imported: the preview lists what
would change (`row:<field>:<from>><to>`, `new:kind:>…`), the import applies exactly that and
never removes a row. Custom-kind settings travel as one `settings` column of `name=value` pairs.

### 5.3 Status, revision and the history

`products.bom_status` is `draft` until the admin sets the list *ready* (the preview, the
product form, the API): only an **active** list is frozen onto orders - a half-built list on an
order is worse than none, because production would trust it. `products.bom_revision` is bumped
by every change to rows, cells, groups, attributes, kits (for every product using the kit), the
patterns and the status; the resolver reports it, and every frozen line carries the revision it
was resolved from (`definition_revision`), so an order says which version of the list built it.

Every change is one entry in the product's **history** (`bom_changes`,
`ConfigboxBomChangesHelper::recordProductChange()`): who, when, a summary in words ("Row
BEAM-{width}-{load} changed: rounding none → whole", "Accepted the new result of reference …",
"Part X replaced by Y on 3 rows"), and the before/after as JSON.

---

## 6. Freezing onto orders

### 6.1 When and what

`createOrderRecord()` (the legacy checkout) calls `freezeForLegacyPosition()` for every cart
position inside its transaction; the Commerce 2 order line does the same through
`freezeForCommerce2Line()` (into `#__cbx_order_line_bom`, when that table exists). A **quote**
freezes nothing - its materials are a preview, and the list may legitimately improve before it
becomes an order.

`freezeLines()`:

1. A product whose list is not `active` freezes **nothing**.
2. The cart position's selections are loaded and resolved with the position's quantity.
3. Every line becomes one row of `order_bom_lines`, in order; every product-level problem
   becomes a row with only a problem; the list revision is stamped on each (`definition_revision`).
4. **A failure of the resolver itself becomes one row with the problem and a log entry** (the
   `custom_bom` log channel). A materials problem never blocks a checkout.

A frozen line holds everything the resolved line held (§3.7) - part id and number, title, unit,
status and revision at the time, source key and external id, per-unit and total quantity, the
cut as columns, the attributes as JSON, the reason, the problem - plus the correction columns.

### 6.2 Corrections

A production planner may **correct** a frozen line (`correctFrozenLine($lineId, $quantity,
$removed)`) - a new quantity, or removed and back - and **add a part** to a position
(`addFrozenLine($orderId, $positionId, $partId, $quantity)`). The resolver's figure is kept
(`original_quantity`, set on the first correction), the line is flagged `is_manual` and stamped
with who and when (`edited_by`, `edited_at`), a corrected quantity clears the line's `problem`
(it is no longer the resolver's problem to report), a removed line stays in the table flagged
`is_removed` (the CSVs, the PDF and the hand-over leave it out, the order screen shows it as
removed), and an added line has no row behind it and the reason "Added by hand". Nothing is
ever deleted from an order's materials.

### 6.3 What is built from the frozen lines

| Output | Function | What |
|---|---|---|
| The order screen's Materials tab (classic; Commerce › Orders read-only through `getFrozenMaterialsOfCommerce2Order()`, `$materialsReadOnly`); one template for both, `adminorder/materials.php`, which a store can override | `getFrozenMaterialsOfOrder()` → `assembleFrozen()` - `priceNet` is the position's frozen total (quantity included, not multiplied again), `configuratorWeight` the per-unit weight times the quantity, null when the product has none | per position: the lines with reasons and attributes, the purchasing view of the whole order, the totals (weight, cost, margin against the net price when the user may see costs), the corrections form, the hand-over block |
| Purchasing list CSV | `getFrozenMaterialsCsv($orderId, 'purchasing')` (the default) | identical parts summed across the order: `Order;Part number;Part;Quantity;Unit;External id;Source` |
| All lines CSV | `getFrozenMaterialsCsv($orderId, 'lines')` | one line per frozen line: `Order;Position;Product;Group;Part number;Part;Quantity;Unit;Per unit;External id;Source;Revision;Attributes;Problem` - the attributes as `name=value` pairs in one column |
| Cut list CSV | `getFrozenMaterialsCsv($orderId, 'cut')` | the lines with a cut only: `Order;Position;Part number;Part;Pieces;Length;Width;Unit;Quantity;Quantity unit` |
| Production sheet PDF | `adminordermaterialspdf` view + `ConfigboxDomPdfHelper` | per position: the configuration code as a stamp, the lines with cut and attributes and a tick box; then the purchasing list with the ERP's ids and the weight |
| The hand-over document | `ConfigboxBomPushHelper::getOrderMaterialsDocument()` | §8 |

The CSVs are UTF-8 with a BOM and `;`-separated - what a DACH Excel opens without an import
dialog. Costs and margins are shown only to users who may see them
(`currentUserMaySeeCosts()`).

---

## 7. The parts catalogue and its sources

### 7.1 Parts

The catalogue (`#__cbx_bom_parts` (old name `#__configbox_parts`), §2.1) is a mirror of the ERP's item master keyed by the
**part number** - unique install-wide, across sources. Three statuses:

| Status | Comes about | Means |
|---|---|---|
| `active` | delivered by an import, or set by hand | usable |
| `provisional` | made by hand (the part form, the row form's picker, *seed rows from SKUs*) | usable, flagged by the check as "no import has confirmed yet"; the next import delivering the number **adopts** it - id kept, so every row pointing at it still does |
| `obsolete` | a complete full import did not deliver it | kept (rows may point at it), never offered by the pickers, every row still pointing at it is a `danger` finding and a problem on the line |

Parts are **never deleted by an import**. A part is deleted by hand only while no row, cell or
kit item names it (`describeUsesOfPart()` is the delete guard's text). A part's `revision` (the
ERP's) travels onto frozen lines; a change of revision after an order does not touch the order.

### 7.2 Sources and the sync

A **source** (`#__cbx_part_sources` (old name `#__configbox_part_sources`), §2.2) names an adapter (`source_key`) and holds its
settings blob (secrets encrypted at rest through `ConfigboxSecretStore`; a blank secret on save
keeps the stored value; the API never returns the blob). `ConfigboxPartSyncHelper` runs a
source:

- **`run($sourceId, $mode, $maxPages)`** - one run: opens a log row (`part_sync_log`, status
  `running`), asks the adapter for pages (`fetchPage()` with a `ConfigboxPartSyncState` carrying
  the cursor, the `since` of an incremental run and the page count), lands every page in chunks
  of 200 parts per transaction (create / update / adopt by part number), and finishes the row
  with the counts (`ok`) or the error (`failed` - the catalogue is left as it was for the page
  that failed). A run that hits its page budget stops cleanly with its resume point in `state`
  and continues on the next tick (`startOrContinue()`, `runPage()`).
- **Modes.** `full` = the whole catalogue; when the run is complete and the adapter
  `deliversWholeCatalogue()`, every part of that source it did not deliver is marked obsolete -
  by the run id (`last_sync_run_id`), not by timestamps. `incremental` = what changed since the
  last successful run (`supportsIncremental()` adapters honour `since`, with an overlap); an
  incremental run **never** obsoletes.
- **Nothing to import** (`getNothingToImportReason()` - a drop folder between drops): no run,
  no log row, no obsoleting; the schedule reports *skipped*.
- **`runScheduled($trigger)`** runs every active, non-pushed source the way the cron does
  (`configbox:materials:sync` without `--source`), and records the run
  (`ConfigboxScheduledJobsHelper`, job `materials_sync`): while such a source exists and no
  scheduled run happened in the last day, the part sources screens and the dashboard say so - the
  maintenance cleanup's run and a click on Import do not count (`com_configbox_cli_commands.md` §1.21).
- **`afterRun()`** lets an adapter tidy up (the CSV drop folder moves the file to
  `processed/`); **`materials.import_finished`** is dispatched to the webhooks when a run is done.
- **`landPushed($sourceId, $parts, $complete)`** is the push source's way in (§7.3).

### 7.3 The shipped adapters

| Adapter | Settings (`ssetting_<key>_<name>`) | Notes |
|---|---|---|
| `csv` | `path` (a file, or a **folder** = a drop folder), `file_pattern` (`*.csv`), `whole_catalogue` (toggle: a complete file obsoletes what it lacks), the column names `col_part_number`, `col_title`, `col_external_id`, `col_description`, `col_unit`, `col_pack_size`, `col_weight`, `col_unit_cost`, `col_revision`, `col_active` (+ `active_inverted`), `page_size` | `;` or `,`, decimal commas, Windows-1252 or UTF-8, leading zeros kept. A drop folder: each run takes the **newest** matching file (pinned in the cursor for the run's pages), moves it to `processed/` after the run, a run finding nothing is skipped, and a folder of changes-only files never obsoletes when `whole_catalogue` is off |
| `rest` | request (`url`, `method` GET/POST, `query_template`, `body_template`, `extra_headers`), auth (`auth_type` none / header / basic / session / oauth2 with the matching fields; tokens and passwords are secrets), paging (`pagination` none / next_link / offset / page / cursor / link_header, `page_size`, `next_link_path`, `cursor_path`, `cursor_param`, `offset_base`), incremental (`since_filter`, `since_format`, `since_overlap_minutes`), mapping (`list_path`, `map_part_number`, `map_title`, `map_external_id`, `map_description`, `map_unit`, `map_pack_size`, `map_weight`, `map_unit_cost`, `map_revision`), status (`status_mode` none / flag / inverted / values / two_flags / dates, `status_path`, `status_second_path`, `status_active_values`), transport (`requests_per_minute`, `timeout_seconds`, `verify_ssl`), a `preset` that fills the lot for known ERPs, and the **push** block of §8 | Business Central's OData, weclapp, a generic JSON list - the mapping is dotted paths into each record |
| `push` | none | the ERP calls **`POST /cbx-api/v1/materials/parts`** (§10.2) with the parts; `isPushed()` keeps it out of the schedule; the form shows the URL and the source id to send |

A custom adapter is a class under the customization's `parts/sources/<key>/source.php`
(§11.2). The form renders `getConfigFields()` as rows of the source form, evaluates each field's
visibility against the others (`appliesWhen` on the blob's values), and shows the adapter's
`getConfigurationProblem()` or `getReadyText()` as the status row; *Test connection* calls
`testConnection()` without importing; *Import every part now* / *Import what changed* call
`run()` in the two modes.

---

## 8. The hand-over to the ERP

### 8.1 The document

`ConfigboxBomPushHelper::getOrderMaterialsDocument($orderId)` builds one JSON document from an
order's frozen materials (it throws when the order has no frozen lines):

```json
{
  "document": "configbox.order-materials", "version": 1,
  "idempotencyKey": "cbx-order-347-3f9c2a1b7e0d",
  "generatedAt": "2026-09-23 00:49:23",
  "site": "https://shop.example.com/",
  "order": { "id": 347, "createdOn": "…", "status": "…",
             "customer": { "company", "firstName", "lastName", "email", "vatNumber",
                           "shipping": { "company", "name", "address", "postCode", "city", "country" } } },
  "positions": [ { "positionId": 313, "productTitle": "Conference table", "quantity": 1,
                   "configurationCode": "CT-OAK-SOLID-CHR-1100",
                   "lines": [ { "lineId", "partNumber", "externalId", "sourceKey", "title", "revision",
                                "quantity", "quantityPerUnit", "unit",
                                "cut": null | { "pieces", "length", "width", "unit" },
                                "attributes": { "configuration_code": "…", "length_mm": "3200" },
                                "isFinishedItem", "isManual", "group", "kit", "problem" } ] } ],
  "purchasing": [ { "partNumber", "partTitle", "unit", "quantity", "externalId", "sourceKey" } ],
  "totals": { "weight", "cost", "priceNet", "margin", "marginPercent", "configuratorWeight" },
  "revisionRange": "178", "problems": [ "…" ]
}
```

- **`idempotencyKey`** = `cbx-order-<id>-<12 hex>` over the sorted `lineId:partNumber:quantity:unit`
  of every non-removed line: it changes only when the lines do, so an ERP that keys on it never
  books the same order twice, and a corrected list arrives as a **new** document.
- Removed lines are left out; corrected ones carry `isManual`.
- `country` is the ISO 2-letter code.
- The same document is what `GET materials/order/{id}/document` serves, what a webhook with
  *include materials* attaches to an order event, and what a REST source's push sends.

### 8.2 Pushing

`pushOrder($orderId, $sourceId, $trigger)` asks the source's adapter `supportsPushingOrders()`
(REST: a push URL is set), calls `pushOrderMaterials($settings, $document)`, and records **one
row per attempt** in `order_bom_pushes` with `ok` or `failed`, the ERP's document id (what the
`push_id_path` found in the answer), the message (the confirmation, or the endpoint's status and
body excerpt), who and when, and the trigger:

| Trigger | When |
|---|---|
| `manual` | the button on the order's Materials tab (per source) |
| `status` | `observers/Orders.php`: the order reached the status in the `bom_push_status` setting → `pushOrderToAllSources()`; a failure is logged to `custom_bom` and never blocks the status change |
| `api` | `POST materials/order/{id}/push` |

`materials.pushed` goes to the webhooks after every attempt. The REST adapter's push settings:
`push_url` (with `{order_id}` and `{idempotency_key}` placeholders), `push_method` (POST / PUT
/ PATCH), `push_body_template` (empty = the whole document as JSON; otherwise a template with
`{document}`, `{lines}`, `{configuration_codes}`, `{order_id}`, `{idempotency_key}`),
`push_id_path` (a dotted path into the answer, default `id`). The import request's `method` and
`body_template` are separate settings. A source the ERP cannot answer for at all still records
the attempt, so the planner sees "did not take the order - the endpoint answered 404 …" on the
order and can push again after the fix.

---

## 9. Webhooks and notifications

Three touch points, all in [Webhooks](com_configbox_webhooks.md)'s machinery:

- **`materials.import_finished`** - `{source: {id, title, adapter}, run: {id, mode, status,
  message, startedAt, finishedAt, seen, created, updated, adopted, obsoleted}}`; once per finished
  run.
- **`materials.pushed`** - `{order: …, push: {id, status, erpDocumentId, message, sourceId,
  sourceTitle, trigger, idempotencyKey}}`; once per attempt.
- **Any order event with *include materials*** (`order.status_changed`, `order.paid`,
  `payment.state_changed`): the envelope gains `materials` = the hand-over document (§8.1), or
  `null` when the order has no frozen lines. A pull-style ERP subscribes to `order.status_changed`
  with materials and needs no push URL at all.

The shop-manager **notification** (`observers/Notifications.php`) attaches the three CSVs
(purchasing, all lines, cut list) to the status e-mail when the order reaches the status in
`bom_email_status` (0 = never); only orders of products whose list is active carry them.

---

## 10. Interfaces

### 10.1 The entity API

Every materials model is an entity of the [Entity API](com_configbox_entity_api.md) in the
**`materials`** area (scopes `materials:view` / `materials:manage`; the `production` token preset
is `materials:manage` + `orders:view`). Paths `GET|POST /cbx-api/v1/<entity>`,
`GET|PATCH|DELETE /cbx-api/v1/<entity>/<id>`; schemas at `/cbx-api/v1/schemas/{read,write}/<entity>.json`.

| Entity | Model | Operations | Notes |
|---|---|---|---|
| `part` | `ConfigboxModelParts` | all | `part_number` unique; `status` one of the three |
| `part-source` | `ConfigboxModelPartSources` | all | settings as `ssetting_<adapter>_<field>`; the blob is never read back |
| `part-sync-run` | `ConfigboxModelPartSyncRuns` | list, read | |
| `materials-kit`, `materials-kit-item` | `ConfigboxModelBomKits`, `…KitItems` | all | |
| `materials-group` | `ConfigboxModelBomGroups` | all | `rules` in the authoring form |
| `materials-row` | `ConfigboxModelBomItems` | all | `choices` as a list of `{row_answer_id, column_answer_id, part_id or null}`; custom-kind settings as `ksetting_<kind>_<field>`; the derived `what` / `how_many` columns are not part of the record |
| `materials-row-attribute` | `ConfigboxModelBomItemAttributes` | all | |
| `materials-reference` | `ConfigboxModelBomReferenceConfigs` | all | `selections` as an object; `expected` optional (the first run adopts); the run columns are read-only |
| `materials-change` | `ConfigboxModelBomChanges` | list, read | |

The products entity carries `bom_status`, `bom_revision` (read-only) and
`configuration_code_pattern`, and the child entries `materials_groups`, `materials_rows`,
`materials_references` (which is how a product transfer carries the list: the rows, cells,
groups, attributes and references travel in the package; the parts and kits they name are
external references resolved on the target by part number and kit name, and one the target lacks
is reported by the transfer's validation before anything is written).

Every write goes through the models' `prepareForStorage()` / `validateData()`, so the API is
refused for the same reasons the form is: a pattern naming no question of the product, a grid
axis of another product, a pack rounding without a pack size, a `valid_to` before `valid_from`,
a delete of something in use.

### 10.2 The materials resource

`src/Api/Controllers/ApiV1Controller.php::handleMaterials()`, envelope `{data: …}`. The served OpenAPI document
(`/cbx-api/v1/openapi.json`, `configbox:api:export`) lists these six operations and the ten
entities under the **Materials** tag:

| Method | Path | Scope | Gives |
|---|---|---|---|
| GET | `materials/resolve?product=<id>&s[<questionId>]=<selection>…&quantity=<n>` | `materials:view` | the resolver's result (§3.7) for any selection map - nothing is stored |
| GET | `materials/position/<cartPositionId>` | `materials:view` | the same for a live cart position (its selections and quantity) |
| GET | `materials/order/<orderId>` | `materials:view` | the frozen materials: `positions` (each with its lines), `flattened`, `cutList`, `problems`, `revisionRange`, `hasLines`, `totals` |
| GET | `materials/order/<orderId>/document` | `materials:view` | the hand-over document (§8.1) - the pull-style ERP integration |
| POST | `materials/order/<orderId>/push` `{source_id?}` | `materials:manage` | pushes to one source, or to every pushable one; `{pushes: [{id, status, erpDocumentId, message, sourceId, sourceTitle}]}`; a refusal is `PUSH_REFUSED` |
| POST | `materials/parts` `{source, complete, parts: [{partNumber, title, unit?, externalId?, description?, packSize?, weight?, unitCost?, revision?, active?}]}` | `materials:manage` | the ERP pushes its item master into a `push` source; `{run, status, batch, seen, created, updated, adopted, obsoleted, complete}`; `complete: true` on the last batch obsoletes what the batches did not deliver; the whole batch is refused when an entry lacks `partNumber` or `title` |

A selection for a question with answers is the answer id; for a free-input question the typed
value; questions left out are unanswered (a rule on them does not hold, a pattern placeholder on
them is a problem).

### 10.3 MCP

Two tools of their own ([MCP server](com_configbox_mcp_server.md)), plus the generic entity
tools (`cbx_describe_entity`, `cbx_list_entities`, `cbx_get_entity`, `cbx_create_entity`,
`cbx_update_entity`, `cbx_delete_entity`) over every entity of §10.1 - `part-sync-run` and
`materials-change` are read-only over MCP:

| Tool | Parameters | Gives |
|---|---|---|
| `cbx_resolve_materials` | `product_id`, `selections` `{questionId: selection}`, `quantity` | the resolver's result |
| `cbx_check_materials` | `product_id` | the references re-run and the check's findings |

`cbx_describe_customization` lists the row kinds (`materialsRowKinds`: key, label, class,
origin, the settings as `ksetting_*` fields with type, choices and help), so an assistant can
write a custom-kind row without reading the class. The [authoring assistant](com_configbox_authoring_assistant.md)
uses all of this to build a list from a conversation; its outline knows the materials entities and
both tools.

### 10.4 CLI

| Command | Options | Does |
|---|---|---|
| `configbox:materials:sync` | `--source=<id>`, `--mode=full\|incremental` | imports from one source, or runs every active one as the schedule does; exit 1 when a source failed |
| `configbox:materials:verify` | `--product=<id>`, `--stale-fails` | runs every reference and reports per reference; exit 1 when one differs (the CI hook for a list) |
| `configbox:webhooks:deliver` | `--now`, `--limit=<n>`, `--test=<id>` | sends the due deliveries |

(The [CLI commands](com_configbox_cli_commands.md) page, §1.17-1.19, has every option.)

### 10.5 Admin screens

| Screen | Controller / view | Tasks beyond CRUD |
|---|---|---|
| Parts, Part sources, Import runs | `adminparts`, `adminpartsources`, `adminpartsyncruns` | sources: `testConnection`, `sync` (`mode`) |
| Rows, Groups, Kits, Kit items, Attributes, History | `adminbomitems`, `adminbomgroups`, `adminbomkits`, `adminbomkititems`, `adminbomitemattributes`, `adminbomchanges` | plain Kenedo lists and forms; the rows list has the derived *Part* and *Quantity* columns; the row form shows the fields of the chosen kind and measure |
| References | `adminbomreferences` | `run` (`product_id` or `ids[]`), `accept` (`id`) |
| Preview | `adminbompreview` | a product and its questions as a form, or a cart position id; `resolve=1` shows the materials with the reasons, the purchasing list, the rows that do not apply; `saveReference`, `runReferences`, `acceptReference` |
| Check | `adminbomcheck` | the overview per product with counts; the findings; `runAll`; `replacePart` (`from_part_id`, `to_part_id`); *where is a part used*; `seedFromSkus`; `exportRows` / `importRows` (`apply=1`) |
| The order's Materials tab | `adminorders` | `materialsCsv` (`view`), `materialsPdf`, `correctMaterialsLine`, `addMaterialsLine` (a remote part picker), `pushMaterials` (`source_id`) |

The help button maps the build screens to *build-a-materials-list* and the check screens to
*check-a-materials-list* (`helpers/help.php`).

---

## 11. Customization

### 11.1 A row kind of your own

When none of the four kinds expresses how a row's parts follow from the configuration, a kind is
one class - [Custom row kinds](../customization/com_configbox_custom_bom_row_kinds.md) is the
guide; the contract:

| Method | Says |
|---|---|
| `getKey()`, `getLabel()` | the key stored in `bom_items.kind`, the radio's label |
| `getConfigFields()` | the settings, declared like a part source's: `{name, type: text\|select\|toggle\|secret\|info, label, required?, choices?, default?, helpText?}`; rendered as rows of the row form, written as `ksetting_<key>_<name>` fields, stored in the blob |
| `getConfigurationProblem($settings)` | a sentence while the row is not set up (the form's status row, the check's finding) |
| `resolve($row, $settings, $selections, $context)` | the yield: `part($number, $factor, $reason)` for each part number with its factor (the resolver multiplies with the row's quantity, scrap and rounding and looks the number up), `skip($why)`, `fail($text)` |
| `getPossiblePartNumbers($row, $settings)` | what the where-used and the check may look for |
| `describe($row, $settings)` | the words for the lists ("a run of run_length in segments of TRAY-100-ZN-3000") |

The context gives `getSelection(internalName)`, `getSku(internalName)`, `getNumber(source)`
(an internal name, `calc:<id>` or a literal number) and `hasPart(number)`. Files:
`classes/bom_row_kinds/<key>.php` → `ConfigboxBomRowKind<Key>` in the component,
`<customization>/bom_row_kinds/<key>.php` → `CustomBomRowKind<Key>`; the component's key wins.
The shipped `runlength` is the reference implementation. A kind is offered to the row form, the
API, the spreadsheet (`settings` column) and the assistant the moment its file exists.

### 11.2 A part source of your own

`<customization>/parts/sources/<key>/source.php`, a class extending `ConfigboxPartSource`:
`getKey()`, `getTitle()`, `getConfigFields()`, `isConfigured()`, `testConnection()`,
`fetchPage($settings, $state)` returning a `ConfigboxPartPage` (the `ConfigboxPartData` items,
`done`, the next cursor); optionally `supportsIncremental()`, `deliversWholeCatalogue()`,
`getNothingToImportReason()`, `afterRun()`, `supportsPushingOrders()` +
`pushOrderMaterials()`. Registered by its folder (`ConfigboxPartSourceRegistry`).

### 11.3 Other seams

- **Calculation functions**: a global `getAdditionalCalcFunctions()` (the customization's
  `calculation_functions/calculation_functions.php`) adds to the registry; a function there is
  usable in any quantity, pieces, length or width calculation.
- **Rule condition types and calc term types** work in a row's or group's rule and in its
  calculations as anywhere else.
- **Language**: every string is `KText`; overrides in the customization's language files.
- **Templates**: the preview, the order's Materials tab and the production sheet are Kenedo
  views with the usual template override.

---

## 12. Testing seams

`src/Store/Controllers/TestAutomationController.php` (per-request superuser credentials, no session) has a seam for
every step the E2E suite needs, so a spec can place an order headlessly, read the frozen lines,
push to a fixture ERP and see what it received:

| Seam | Parameters |
|---|---|
| `materialsPlaceOrder` | `product_id`, `quantity`, `s[<questionId>]` - a temporary user, a cart, one finished position, `createOrderRecord()` |
| `materialsOfOrder`, `materialsCsv` (`view`), `materialsPdf` | `order_id` |
| `materialsCorrectLine` (`line_id`, `quantity`, `removed`), `materialsAddLine` (`order_id`, `position_id`, `part_id`, `quantity`) | |
| `materialsCheckProduct`, `materialsSeedFromSkus`, `materialsExportRows`, `materialsImportRows` (`csv`, `apply`), `materialsCopyProduct` | `product_id` |
| `materialsReplacePart` (`from_part_id`, `to_part_id`), `materialsAcceptReference` (`id`) | |
| `materialsSyncSource` (`source_id`, `mode`, `max_pages`), `materialsTestSource` (`source_id`) | |
| `materialsWriteFixtureFile` (`path`, `content`, `encoding`), `materialsListFixtureFolder` (`path`, `remove`) | CSV and drop-folder fixtures under the data store's `imports/` |
| `materialsWriteRestFixture` (`fixture`), `materialsRestFixture` (`op`, paging and auth variants), `materialsRestFixtureOrders` | the fake ERP: serves parts every way a REST source can be configured, and records the orders pushed to it (`op=order`) |
| `materialsPushOrder` (`order_id`, `source_id`), `materialsPushesOfOrder`, `materialsSetOrderStatus` (`status`) | |
| `webhookReceiver`, `webhookArmReceiver`, `webhookReceived`, `webhookDeliverDue`, `webhookDeliveries`, `webhookSendTest`, `webhookRetry`, `webhookDispatch`, `webhookEmit` | the fake receiver and the delivery pass; `webhookEmit` fires an event for an id through `ConfigboxWebhookEvents::emit()` |

The specs (`tests/specs/api/materials-*.spec.ts`, `mcp-materials`, `backend/materials-part-picker`,
`api/webhooks`, and the sample data builder `sampledata/builders/bom-samples.php`) are the executable version of
this page; `tests/docs/SPECS.md` indexes them.

---

## 13. Three products, worked

The sample data (`configbox:sampledata:seed`, section `catalog`; builder
`sampledata/builders/bom-samples.php`) seeds three products - CBX-DEMO-0003 to -0005 - the way a
mid-market manufacturer would set them up, every step through the entity API. A product that is
there is left alone. They
are the demo site's materials examples and the reference for what every construct above does in
practice. The figures below are the resolver's own (`materials/resolve` on each product's
reference configurations).

### 13.1 Industrial shelving unit - patterns, a grid, a kit, packs, an attribute

**The configuration.** Height (2000/2500/3000, SKUs `2000`…), bay width (1000/1300), depth
(400/600), shelf levels (3/4/5/6/8, SKUs `3`…`8`), load class (L/M/H), surface (galvanised or
powder-coated, SKU `ZN`/`PC`), a colour dropdown that only appears for powder-coating (a question
rule on Surface), a back panel, anti-tip anchoring, and a typed number of label holders
(`input_restriction: integer`). Code pattern `SH-{height}-{width}-{depth}-{levels}{load}-{surface}`.

**The list.**

| Row | Kind / measure | Says |
|---|---|---|
| Uprights | pattern `UPR-{height}-{depth}`, quantity 4 | four per bay, the part from height × depth (3 × 2 numbers, one row) |
| Foot plates | part `FOOT-PL`, quantity 4 | always |
| Beams | pattern `BEAM-{width}-{load}`, quantity from calculation *Beams per bay* = `selectedAnswer.sku` of Levels × 2 | two per level, the part from width × load |
| Shelf panels | grid over Bay width × Depth (4 cells), quantity from *Levels* = `selectedAnswer.sku` of Levels | one per level |
| Bolts | part `BOLT-M8x16` (pack 100), quantity from *Bolts per bay* = levels × 8, rounding **pack** | |
| Back panel | pattern `BACK-{width}`, quantity from *Levels*, when Back panel = full | |
| Anchoring | kit *Anchoring set* (2 brackets, 4 anchors), when Anchoring = yes | |
| Label holders | part `LBL-HOLD-70` (pack 50), quantity from *Label holders as typed* = the entry, rounding pack | 0 typed → the row is skipped, "The quantity is 0" |
| Powder coating | group **Surface** (promise: exactly one): part `PC-RAL` (a service line) when powder-coated, with attributes `ral` = answer code of Colour and `gloss` = "matt"; a **zero-quantity row** of `PC-RAL` when galvanised keeps the promise honest | |

**Reference "2500 × 1300 × 600, 5 levels, medium, powder-coated blue, anchored, 12 label
holders"** → code `SH-2500-1300-600-5M-PC`, 10 lines, weight 166.44 kg, cost € 394.60:

```
UPR-2500-600      4 pc   part number UPR-2500-600 from pattern UPR-{height}-{depth} · Quantity 4
FOOT-PL           4 pc
BEAM-1300-M      10 pc   Quantity from calculation Beams per bay gives 10
PNL-1300-600      5 pc   cell 1300 mm x 600 mm · Quantity from calculation Levels gives 5
BOLT-M8x16      100 pc   Quantity from calculation Bolts per bay gives 40, rounded up to 1 packs of 100
BACK-1300         5 pc   The row's condition holds - Answer in Back panel is Full-height back panel
ANC-BRKT          2 pc   from kit Anchoring set, 2 per kit
ANC-M10           4 pc   from kit Anchoring set, 4 per kit
LBL-HOLD-70      50 pc   Quantity from calculation Label holders as typed gives 12, rounded up to 1 packs of 50
PC-RAL            1 pc   Group Surface always applies · … Answer in Surface is Powder-coated   attrs: ral=RAL5010, gloss=matt
```

The same configuration ordered **twice** (position quantity 2): uprights 8, beams 20, bolts 80 →
still **one pack of 100**, label holders 24 → still one pack of 50, coating 2. The rounding is on
the line total, once.

**Reference "2000 × 1000 × 400, 3 levels, light, galvanised, bare, 0 label holders"** → 5 lines:
uprights, feet, 6 beams, 3 panels, 1 pack of bolts (24). Skipped: the back panel and the
anchoring kit (conditions), the label holders ("The quantity is 0"), the coating line
(condition) - and the zero row of `PC-RAL` applied ("The quantity is 0 - Quantity 0"), which is
what keeps the Surface group's promise: exactly one row applied.

**What the check says.** Two warnings - no row mentions *None* of Back panel, nor *No* of
Anti-tip anchoring: true, and fine, the same parts apply either way. No dead rows: the zero row
counts as used.

### 13.2 Cable tray run - a custom kind per combination, calculations, a cut, a code

**The configuration.** A typed run length in mm (integer), tray width (100/200/300), material
(galvanised `ZN` or stainless `V2A`), a cover (none / along the whole run, SKU `COV`), the fixing
(wall brackets `WALL` / ceiling pendants `CEIL`). Code pattern `CT-{tray_width}-{material}-{fixing}`.
The run is priced per metre: the length question's price calculation is *Run price - 38 per
metre* (`length / 1000 * 38`), material and cover add per answer.

**The list.**

| Row | Kind / measure | Says |
|---|---|---|
| Tray segments | group **Tray segments** (exactly one); six `runlength` rows, one per width × material, each: length from `run_length` in mm, segment `TRAY-<w>-<m>-3000` of 3000, short segment `TRAY-<w>-<m>-1000` of length 1000, joiner `JOIN-<w>-<m>`, end cap `CAP-<w>-<m>`; condition width = w and material = m | the kind's part numbers are fixed per row, so the combinations are rows |
| Brackets | pattern `BRKT-{fixing}-{tray_width}`, quantity from *Brackets along the run* = `length / 1500 + 1`, rounding **whole** | one every 1.5 m plus one |
| Screws | part `SCR-6x40` (pack 50), quantity from *Screws for the wall brackets* = `ceil(length / 1500 + 1) * 4`, pack, when wall | four per bracket - the count rounded up **inside** the formula |
| Rods | part `RAIL-M8-1000`, quantity from *Rods for the pendants* = `ceil(length / 1500 + 1) * 2`, when ceiling | |
| Cover | pattern `COV-{tray_width}-{material}`, **cut**: 1 piece × length from *Run length in metres* (`length / 1000`) in m, 3 % scrap, rounding whole, when covered; attributes `material_code` = answer code of Material, `run_length_mm` = the entry | the part is per metre |

**Reference "7.4 m, 200 mm, galvanised, covered, wall"** → `CT-200-ZN-WALL`, 7 lines, 12.24 kg,
€ 164.60:

```
TRAY-200-ZN-3000   2 pc   a run of 7400 mm in segments of 3000
TRAY-200-ZN-1000   2 pc   the remainder of 1400 mm in short segments of 1000
JOIN-200-ZN        3 pc   one joiner between every two of 4 segments
CAP-200-ZN         2 pc   an end cap at each end
BRKT-WALL-200      6 pc   Quantity from calculation Brackets along the run gives 5.9333, rounded up to 6
SCR-6x40          50 pc   Quantity from calculation Screws for the wall brackets gives 24, rounded up to 1 packs of 50
COV-200-ZN         8 m    Length from calculation Run length in metres gives 7.4, 1 pieces of 7.4 m make 7.4 m, plus 3% scrap, rounded up to 8
```

Five of the six runlength rows are skipped with the group's row conditions; the rods row with
"Answer in Fixing is Ceiling pendants". The order's net price is € 311.20 (7.4 × 38 + 30 for
the cover) against € 164.60 of materials.

**Reference "12 m, 300 mm, stainless, open, ceiling"** → `CT-300-V2A-CEIL`, 5 lines: 4
segments (an exact multiple - no short piece), 3 joiners, 2 caps, 9 brackets (12000 / 1500 + 1
= 9, nothing to round), 18 rods. Without `ceil` in the rods formula, `round(x + 1.5)` had given
20 here - the classic off-by-one of rounding an exact count "up".

**Why a short segment length matters.** Without it the kind yields one short piece for any
remainder - 1400 mm covered by a 1000 mm piece. With `short_length` = 1000 the remainder takes
two; a remainder that would take three (2500 mm) becomes a standard segment instead.

### 13.3 Conference table - cuts from calculations, a grid over two questions, a `>` rule, kits

**The configuration.** A typed length in mm (1600-4800, integer), width (900/1100/1300), top
(oak veneer `OAK` / walnut `WAL` / laminate `LAM`), edge (ABS `ABS` / solid lipping `SOLID`), leg
frame (black `BLK` / chrome `CHR` / oak A-legs `OAKL`), cable grommets (None/1/2/4, SKUs
`0`/`1`/`2`/`4`), power module (none / 2+2 / 4+HDMI). Code pattern
`CT-{top_material}-{edge}-{frame}-{table_width}`; priced per metre of length (*Table price - 220
per metre of length*) plus the answers.

**The list.**

| Row | Kind / measure | Says |
|---|---|---|
| Top | group **Top** (exactly one): three part rows (`SHT-OAK-19`, `SHT-WAL-19`, `SHT-LAM-19`, parts per m²), each **cut**: 1 piece × length from *Length in metres* × width from *Width in metres* (`selectedAnswer.sku` of Width / 1000), unit m, 12 % scrap; condition Top = the material; attributes `length_mm`, `width_mm` = the entries | the width comes from a dropdown's SKU |
| Edge banding | grid over Top × Edge (6 cells: `EDGE-ABS-OAK` … `EDGE-SOLID-WAL`; one cell *no part*), **cut** 1 piece × length from *Perimeter in metres* (`(length + width) * 2 / 1000`, a group term), unit m, 8 % scrap, rounding whole (the part is per metre) | |
| Leg frame | pattern `FRM-{frame}-{table_width}`, quantity 1 | |
| Cross bar | part `FRM-CROSS`, when *Length* `>` 3000 | a numeric rule on the integer textbox |
| Grommets | part `GROM-80` (pack 10), quantity from *Grommets as chosen* = `selectedAnswer.sku` of Grommets, pack, when Grommets ≠ None | |
| Power | group **Power** (exactly one): kit *Power module 2+2* when 2+2, kit *Power module 4+HDMI+USB-C* when 4+HDMI, a zero-quantity row of `PWR-HOUSING` when none | |

**Reference "3200 × 1100 oak, solid lipping, chrome, 2 grommets, 2+2 power"** →
`CT-OAK-SOLID-CHR-1100`, 9 lines, 80.82 kg, € 697.58:

```
SHT-OAK-19      3.9424 m2   Length from calculation Length in metres gives 3.2, Width from calculation Width in metres gives 1.1, 1 pieces of 3.2 x 1.1 m make 3.52 m2, plus 12% scrap     cut 1 × 3.2 × 1.1 m   attrs: length_mm=3200, width_mm=1100
EDGE-SOLID-OAK     10 m     chosen by Oak veneer and Solid wood lipping · Length from calculation Perimeter in metres gives 8.6, 1 pieces of 8.6 m make 8.6 m, plus 8% scrap, rounded up to 10
FRM-CHR-1100        1 pc    part number FRM-CHR-1100 from pattern FRM-{frame}-{table_width}
FRM-CROSS           1 pc    The row's condition holds - Entry in Length in mm (1600 to 4800) is above 3000
GROM-80            10 pc    Quantity from calculation Grommets as chosen gives 2, rounded up to 1 packs of 10
PWR-HOUSING         1 pc    Group Power always applies · … · from kit Power module 2+2, 1 per kit
PWR-SOCKET          2 pc    from kit Power module 2+2, 2 per kit
PWR-USB             2 pc    from kit Power module 2+2, 2 per kit
CABLE-3M            1 pc    from kit Power module 2+2, 1 per kit
```

The order's net price is € 1,329 (3.2 × 220 + 240 + 90 + 150 + 145). The production sheet
prints the top's cut ("1 × 3.2 × 1.1 m") and its attributes next to the line, the edge's cut
("1 × 8.6 m"), and the purchasing list with 80.82 kg.

**Reference "2000 × 900 laminate, ABS, black, no extras"** → 3 lines: the laminate sheet
2.016 m² (1.8 + 12 %), 7 m of `EDGE-ABS-WHT` (5.8 + 8 % = 6.264 → 7), the black 900 frame.
Skipped: the other two sheets, the cross bar ("is above 3000" does not hold at 2000), the
grommets (Grommets is None), both power kits - and the zero row of `PWR-HOUSING` applied, keeping
the Power group's promise.

### 13.4 What the three products exercise

| Construct | Where |
|---|---|
| pattern rows, incl. one placeholder from a typed entry | shelving uprights/beams/back, tray brackets/cover, table frame |
| a grid over one question, over two questions, with a *no part* cell | shelving panels; table edge |
| a kit, kits in a group with a promise | shelving anchoring; table power |
| a custom kind, one row per combination in a promising group | tray segments |
| a calculation on a dropdown's SKU (`selectedAnswer.sku`) | shelving beams/panels/bolts, table width, table grommets |
| `ceil` inside a formula, a group term for precedence | tray screws and rods; table perimeter |
| cut rows: a length from a calculation; length × width; per-metre and per-m² parts; scrap | tray cover; table top and edge |
| pack rounding, whole rounding | shelving bolts/labels, tray screws, table grommets; tray brackets, table edge |
| a zero-quantity row keeping a promise; a calculation giving 0 | shelving surface, table power; shelving label holders |
| attributes from an answer code, an entry, a fixed text | shelving coating; tray cover; table top |
| a configuration code from SKUs | all three |
| a `>` rule on an integer textbox; a question rule hiding a question | table cross bar; shelving colour |
| per-metre pricing through a question's price calculation | tray, table |

---

## 14. Troubleshooting

| Symptom | Where to look | Usually |
|---|---|---|
| An order has no materials at all | the product's list status | the list is `draft` - only an `active` list is frozen. The check says "The list is still in progress" |
| An order has one line with a problem and nothing else | the `custom_bom` log channel (`logs/configbox/custom_bom.log`) | the resolver threw (a broken calculation, a missing table) - the line carries the message |
| A line says "no part with number X" | the catalogue, the pattern, the answers' SKUs | the pattern filled to a number the catalogue lacks (a SKU with a typo, a part not yet imported); the check names it; an import that delivers the number adopts a provisional one |
| A line says "undecided cell" | the grid row | an answer (pair) with no cell - the check lists every undecided cell; the spreadsheet export shows them as empty cells to fill |
| A line reads "-0" or 0 with a problem | the calculation | fixed in 3.8.41: 0 is now a skipped line; a negative result is the problem |
| The quantity is one too many | the formula | `round(x + 0.5)` on an exact count; use `ceil` |
| The screws are 8.93 instead of 24 | the formula | operator precedence - `a / b + 1 * 4`; wrap the sum in a group term |
| The rows list says "Calculation" with the wrong name, or "1 x ? m" | - | fixed in 3.8.41 (the four calculation joins shared one alias); the column looks names up itself now |
| A dropdown gives "no field selected" in the formula editor | the question | the numeric field is `selectedAnswer.sku` - `selected` is the answer's id |
| A rule with `>` is refused on a textbox | the question | set `input_restriction` to integer (or a numeric type) |
| A reference is `stale` | the reference's selections | an answer or question it names is gone - save the reference again from the preview |
| A reference `differs` after a change you meant | the reference's last run | read the diff, then *Accept* to make the new result the expected one |
| Deleting a question is refused | the message | it names where: a grid's axis, an attribute, a pattern placeholder, the product's code pattern, a custom-kind setting - all of the question's own product |
| The margin on the order screen is negative | the product's prices | the materials cost is what the parts say; the price is what the answers and price calculations say - the two are not related by the system |
| A per-metre price multiplier does nothing | the question's price calculation | a formula ignores the question's multiplier (engine); put the factor into the formula |
| The push says "did not take the order" | the push's message on the order screen, the source's settings | the endpoint's answer is quoted; a 404 means the URL, a 401 the credentials, a 422 the body template or the id path |
| An import skipped | the run's message | the drop folder had no new file; a changes-only file after a full one is fine |
| A part is `obsolete` but still needed | the source | the last full import did not deliver it; the row keeps pointing at it and the check flags it; adopt by hand or fix the export |

---

## 15. Glossary

- **adopt** - an import delivering the number of a *provisional* part takes it over: the
  part's id stays, every row pointing at it still does, the status becomes active.
- **applied** - a row whose condition held and that yielded lines, or held and yielded nothing
  on purpose; what a group's promise counts.
- **attribute** - a named value a line carries to production (`text`, `answer_code`, `entry`,
  `calculation`).
- **cell** - one entry of a grid row: an answer (pair) → a part, or *no part*.
- **check** - the findings report per product; also the screen with where-used, replace
  everywhere, seed from SKUs and the spreadsheet round trip.
- **configuration code** - what the product's generator makes of a configuration; an attribute on every line.
- **cut** - a row measured as pieces × length (× width); the line carries the dimensions and
  the consumption in the part's unit.
- **dead row** - a row no reference configuration ever exercises.
- **differs / pass / stale / error** - a reference run's verdicts.
- **draft / active** - the list's status; only active lists are frozen onto orders.
- **finished item** - a row flagged as the stocked article for a configuration; the other lines are for information.
- **flattened** - the purchasing view: identical parts summed.
- **frozen** - an order's materials, resolved at checkout and written to the order's own table.
- **grid** - a `choice` row: the part chosen by the answer(s) of one or two questions.
- **group** - rows sharing a condition, optionally with a promise.
- **hand-over** - one document per order pushed to (or fetched by) the ERP.
- **kind** - how a row names its part: `part`, `choice`, `pattern`, `kit`, or a custom key.
- **kit** - a named bundle of parts with quantities, shared across products.
- **measure** - `quantity` or `cut`.
- **obsolete** - a part the source no longer delivers; never deleted, flagged by the check.
- **pack rounding** - the line total rounded up to whole packs of the part's pack size.
- **pattern** - text with `{internal_name}` placeholders filled from SKUs and entries.
- **promise** - a group's `exactly_one` / `at_least_one`; a failure is a product-level problem.
- **provisional** - a part typed by hand, not yet confirmed by an import.
- **reason** - the line's story in words; every surface prints it.
- **reference (configuration)** - a saved selection map with the expected purchasing view.
- **revision** - the list's change counter; stamped on every frozen line.
- **row** - one "when … then this part, this much".
- **scrap** - a percentage added to the base quantity.
- **skipped** - a row (or cell) that yielded nothing, with why.
- **snapshot** - what a reference compares: part number, unit, quantity per part, plus the problems.
- **source** - where parts come from (CSV, drop folder, REST, custom) and where orders may go.
- **sync run** - one import with its counts and verdict.
