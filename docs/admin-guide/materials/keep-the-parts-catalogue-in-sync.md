---
sidebar_position: 4
sidebar_label: Keep the parts catalogue in sync
description: Fill the parts catalogue from your ERP - a CSV export, the ERP's API with a preset, or a feed the ERP pushes in - and understand what an import does to your parts.
---

# Keep the parts catalogue in sync

> **Audience:** store admins, purchasing · **Scope:** parts and part sources · **Last reviewed:** 2026-09-22

**New to materials lists?** Start with [Build your first materials list](build-your-first-materials-list.md) - one product, from the first part to a checked list, step by step.

**What this does** — Keeps **CBX → Materials → Parts** a mirror of your ERP's item master, so
every materials row points at a part the ERP knows, by its number.

## Before you start

- Decide how the parts reach the site. Three ways, and you can mix them:
  - a **CSV file** the ERP exports (on the server, at a URL, or dropped into a folder);
  - the ERP's **REST API**, described in settings - with a **preset** for the common systems;
  - a **pushed** source, where a script or an integration platform posts the parts to the CBX
    API - for an ERP behind a firewall that cannot be reached from the web.
- You can also type parts by hand at any time. A hand-made part is **provisional** until an
  import delivers the same part number - then it is **adopted**: the ERP's title, unit and
  details take over, and the part keeps its identity, so every row pointing at it still does.

## Steps

1. Go to **CBX → Materials → Part sources** and click **Add**. Give the source a **title** and
   pick the **adapter**.

   ![A CSV part source](img/part-source-csv.jpeg)

2. For a **CSV file**: enter the **file path or URL** and name the **columns** - the part number
   and the title are needed, the unit, pack size, weight, cost, revision and an active column are
   optional. Semicolons or commas, decimal commas, Windows-1252 or UTF-8 - all are detected. A
   number like `004711` keeps its zeros.

   The path may be a **folder** instead of a file - a **drop folder**. The ERP (or a nightly
   script) drops its export there; each run takes the **newest file** matching the pattern
   (`*.csv` unless you say otherwise), imports it, and moves it into the folder's `processed`
   subfolder with the run's time in front of its name. A run that finds no file does nothing -
   not a failed run, not an empty catalogue, just "nothing to import". By default a dropped file
   is taken as the **whole catalogue**, so a part missing from it goes obsolete; turn **Each file
   holds the whole catalogue** off when the files carry changes only, and nothing goes obsolete.
3. For a **REST API**: pick a **preset** for your system if there is one, save, and fill in the
   credentials the preset left empty - the token, or the client id and secret. Without a preset,
   describe the endpoint: the **URL**, how to **log in** (a token in a header, basic auth, a
   session login, OAuth2 client credentials), how the **pages** follow each other, the
   **changed-since filter** if the API has one, where the **list** is in the answer, and which
   **field** is the part number, the title, the unit and so on. Presets are marked **untested**
   until they have run against a real system: check the values against your ERP's documentation.
   A REST source can also **take orders**: fill in a **push URL** (with `{order_id}` and
   `{idempotency_key}` where the ERP wants them), the request (POST, PUT or PATCH), optionally a
   **push body** template when the ERP needs its own shape (`{lines}`, `{document}`,
   `{configuration_codes}`, `{order_id}`, `{idempotency_key}`), and **where the answer holds the
   document id**. The same login as the import. The order screen then shows a hand-over button
   for this source - [Work with an order's materials](work-with-an-orders-materials.md).
4. For a **pushed** source there is nothing to configure: save it and note its **ID** - that is
   what the script calling the API names.
5. Save, then click **Test the connection**. The verdict says what was reached and what the first
   part looks like. Fix what it names, then click **Import every part now**. The **Import runs**
   list below the source shows every run with what it found: seen, created, updated, adopted,
   obsoleted.

   ![The parts catalogue after an import](img/parts-list.jpeg)

## What happens next

- Parts are **never deleted** by an import - materials rows point at them. A part the source no
  longer delivers becomes **obsolete** after a complete full import; the check then flags every
  row that still points at it.
- Imports run on a schedule with the site's other recurring jobs: a full import once a day, and
  in between an incremental one where the source supports a changed-since filter. An incremental
  run never marks anything obsolete - it cannot see what disappeared. A run that fails half-way
  changes nothing about what it did not see.
- A failed last import shows up on the **Dashboard**.

## Good to know

- **Import what changed** is the incremental run; **Import every part now** the full one. The
  full one is the only one that can obsolete.
- A part number belongs to one source. If two sources deliver the same number, the second is
  skipped and the run's log says so - that is a configuration to fix in the ERP, not something to
  resolve here.
- Part costs are the one thing on a materials list many stores will not show every back-office
  user: only super users see them, and they never go on a production sheet.
