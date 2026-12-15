---
sidebar_label: "Materials lists"
sidebar_position: 11
description: "What's new for production — a bill of materials resolved from the configuration, a parts catalogue synced from the ERP, a regression check for the list, and every order carrying its frozen materials."
---

# Latest features: materials lists

> **Licence:** part of the add-on **Bill of materials** - not in the base licence. It can be tried free for 4 weeks.

**A configuration now says what to build it from.** A product's materials list turns the customer's
answers into the parts production and purchasing need — resolved by the same engine that prices and
validates, frozen onto every order, and checked against saved configurations after every change so a
rule edit that breaks another configuration is found by the check, not by the shop floor.

← [Back to Latest features](README.md)

## At a glance

**Value:** Every configured order arrives with its parts list — what to cut, pick and buy — ready for
production and your ERP.

**For:** merchant (manufacturers: production planning, purchasing) · integrator (ERP connection).

**Problem it solves:** A configurator that sells a product it cannot describe for production leaves
someone to translate every order into parts by hand. That is slow, and mistakes show up on the shop
floor.

**Key benefits:**
- The customer's answers turn into parts and quantities automatically, by the same engine that prices.
- Parts come from the ERP's item master — by file, by API or pushed in.
- Every order keeps its frozen materials, with purchasing and cut lists and a production sheet.
- Changes to the list are checked against saved reference configurations before they reach an order.
- The order's materials go to the ERP as one document, or along with a webhook.

**Proof points:**
- **Four ways a row names its part** — fixed, chosen by answer (grids over one or two questions),
  part-number pattern, kit — plus custom row kinds; quantities as numbers, calculations or pieces cut
  to length, with scrap and rounding. → [Materials lists, technically](../../technical/com_configbox_materials_lists.md)
- **Parts import from CSV files, a drop folder, a REST API, or a push** from an on-premise
  ERP; presets for Business Central, SAP Business One, weclapp, Xentral, Odoo, Haufe X360 and JTL-Wawi
  (marked untested until run against a real tenant).
- **Reference configurations** re-run after every change and report exactly what differs;
  `configbox:materials:verify` runs them in CI or cron.
- **Production sheet PDF** without costs, purchasing and cut lists as CSV, weight and cost roll-ups
  with the margin.

**What sets it apart:**
- Every row whose condition holds applies (no first-match surprises), and groups can promise
  "exactly one" or "at least one" row — the two classic faults of condition-based lists are caught.
- A materials problem never blocks a customer's checkout; it shows up as a problem line for the
  planner.

**Platforms:** Joomla: built and tested · WordPress: ships (same application), not separately verified
· Magento 2: ships (same application), not separately verified.

**Visuals:**
- [A materials list row with a fixed part](../../admin-guide/materials/img/row-fixed-part.jpeg) — dark version too
- [A grid: parts chosen by answer](../../admin-guide/materials/img/row-grid.jpeg) — dark version too
- [The preview of a configuration's materials](../../admin-guide/materials/img/preview.jpeg) — dark version too
- [The materials check](../../admin-guide/materials/img/check.jpeg) — dark version too
- [An order's materials](../../admin-guide/materials/img/order-materials.jpeg) — dark version too
- [The parts catalogue](../../admin-guide/materials/img/parts-list.jpeg) — dark version too
- Visual wanted: the production sheet PDF.

---

## The method: a super list, resolved per configuration

The list is written once per product as **rows** — *four levelling feet, always* · *the steel profile,
cut to four pieces of 850 mm, when the frame is steel* · *one worktop, chosen by the surface answer*.
Every row whose condition holds applies; nothing is first-match. Rows can sit in **groups** that share
a condition and may promise *exactly one* or *at least one* of their rows applies — the cheap form of
what solver-based checkers do, aimed at the two classic faults of condition-based lists: a part counted
twice by overlapping conditions, and a combination nobody wrote a row for.

Four ways for a row to name what it needs — and a fifth that is yours to write:

- **A fixed part.**
- **Chosen by answer** — a grid over one question's answers, or one cell per pair of answers of two,
  each cell a part or *no part needed*. An undecided cell is a gap the check reports and a problem line
  on an order that lands on it — never silence.
- **By part-number pattern** — `PRF-{frame}-{width}`, filled from the chosen answers' SKUs and looked
  up in the catalogue; an unknown number is a problem line carrying the number.
- **A kit** — a named bundle shared across products; one line per part, times the kit's quantity.
- **A custom kind** — one PHP class under `bom_row_kinds/` for what none of the above expresses: it
  declares its settings (rendered on the row form, stored with the row, written over the API as
  fields) and yields part numbers with factors; the resolver does the quantities, scrap, rounding,
  reasons and problem lines. The shipped `runlength` kind fills a run length with standard segments,
  a joiner between every two and an end cap at each end.

Quantities are a number, a calculation, or **pieces cut to length** (× width), with scrap and one
rounding step on the line total — up to a whole unit, or up to whole packs. **Attributes for
production** (a colour code from an answer's SKU, an engraving the customer typed, a calculation's
result) and a product-level **configuration code** travel with every line.

- [Admin Guide: build your first materials list - the walk-through to start with](../../admin-guide/materials/build-your-first-materials-list.md)
- [Admin Guide: build a materials list](../../admin-guide/materials/build-a-materials-list.md)
- [The developer reference: tables, the resolver, references, freezing, sources, the hand-over, every interface](../../technical/com_configbox_materials_lists.md)

## Parts from the ERP, three ways

The catalogue is a mirror of the ERP's item master, matched on the **part number** — the one key a
person, a spreadsheet, an import and a product package all agree on. Parts are never deleted by an
import; one the source stops delivering becomes **obsolete**, and the check flags every row still
pointing at it. A part typed by hand is **provisional** until an import delivers its number, then it is
**adopted** with its identity kept, so every row pointing at it still does.

- **A CSV file** the ERP exports — semicolons or commas, decimal commas, Windows-1252 or UTF-8, leading
  zeros kept. Or a **drop folder**: the ERP drops its export there, each run takes the newest file and
  moves it to `processed/`, a run finding nothing does nothing, and a folder of changes-only files never
  obsoletes a part.
- **A REST API described by settings** — how to log in (a token header, basic auth, a session login,
  OAuth2 client credentials), how the pages follow each other (a next link, offset + limit, page + size,
  a cursor, a Link header), a changed-since filter in the ERP's date format, where the list is, which
  field is which, and what "active" means. **Presets** for Business Central, SAP Business One, weclapp,
  Xentral, Odoo, Haufe X360 and JTL-Wawi fill the settings — every one marked **untested** until it has
  run against a real tenant, because the values come from vendor documentation.
- **Pushed in** — an on-premise ERP that cannot be reached from the web posts its parts to
  `POST /materials/parts` in batches; the same adoption and obsoleting as an import.

Imports are page-wise and resumable (an ERP's rate limit is a fact, not an accident), run on the
site's schedule — a full run daily, incremental runs where the source can filter — and only a
complete full run may say what disappeared.

- [Admin Guide: keep the parts catalogue in sync](../../admin-guide/materials/keep-the-parts-catalogue-in-sync.md)
- [`configbox:materials:sync`](../../technical/com_configbox_cli_commands.md)

## The list is checked, not trusted

**Reference configurations** are saved answers with the list they are supposed to give. All of them
run again after every change to rows, groups, grids, kits or attributes and report *pass* or exactly
what differs — a part added, a part gone, a quantity changed; *accept* re-baselines one. The
**materials check** lists what each product's list forgets: obsolete or unconfirmed parts, undecided
cells, patterns naming no question, answers no row mentions, failing references, rows no reference
ever uses. **Where-used** finds a part across every row, cell and kit; **replace everywhere** swaps it
in one audited step. A **spreadsheet round trip** exports every row and every grid cell — undecided
cells with an empty part number to fill in — and imports the edited file as a diff that applies a
delta and never removes a row. `configbox:materials:verify` runs the references for cron and CI.

- [Admin Guide: check a materials list](../../admin-guide/materials/check-a-materials-list.md)

## Every order carries its materials

When an order is placed, every position of a product whose list is **ready** gets its resolved
materials frozen line by line — the part's identity, the cut dimensions, the attributes, the
reason, the problem if any, the list revision. A list in progress freezes nothing; a materials
problem never blocks a checkout. On the order screen: corrections a planner makes (the original
kept), the purchasing list and the cut list as CSV, a **production sheet** PDF with tick boxes and
no costs, weight and cost roll-ups with the margin against the net price, and the CSVs attached to the
shop manager's order email at the status of your choice. The runtime API the browser uses never
carries a part number.

- [Admin Guide: work with an order's materials](../../admin-guide/materials/work-with-an-orders-materials.md)
- The API: `materials/resolve`, `materials/position/{id}`, `materials/order/{id}` under the
  `materials` scope area, and the `part`, `part-source`, `materials-kit`, `materials-group`,
  `materials-row`, `materials-row-attribute` and `materials-reference` entities.

## Handed to the ERP

An order's frozen materials become **one document** — the order and its customer, each position with
its configuration code and lines carrying the ERP's own item ids, the purchasing list, the totals, an
**idempotency key** that changes only when the lines do. A REST part source with a **push URL** takes
it (POST, PUT or PATCH, with the source's login, the document as is or through a body template), and
answers with the document number the ERP assigned. It goes by hand from the order screen, at the
**order status** the shop picks, or over `POST /materials/order/{id}/push`; every attempt is recorded
on the order — taken with the ERP's number, or refused with the ERP's words — and the status change
never waits for it. `GET /materials/order/{id}/document` hands the same document to anyone else.

## What it taught the framework

Built as it was asked for — "any core improvements you see along the way, do them" — the feature left
the framework with seams it lacked: one declaration per model of **which product a rule may refer to**
(`getRuleScopeProductId`), a generic scan for **rules naming an answer** across every rule-bearing
model, a property's **own wire shape** for the type generator (`getApiValueSchema`), **transfer hooks**
for a property that keeps references in a side table, and a product import that finally re-aims
**every join into the package**, not only the parent key. And a limitation on record: two joins to one
model share one table alias in Kenedo.

*Status: phases 1–6 of the proposal and, of phase 7, the assistant's materials authoring, the
pluggable row kinds, the CSV drop folder and the hand-over of an order's materials to the ERP landed
2026-09-22; the REST presets are unverified against real
tenants; what remains of phase 7 (OAuth authorization-code sources, rebuilding a frozen list from
explicit selections) is open; the [webhooks](webhooks.md) carry the materials document since the same day.*
