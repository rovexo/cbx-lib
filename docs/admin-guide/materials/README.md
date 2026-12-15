---
sidebar_label: Materials lists
sidebar_position: 1
description: Turn a configuration into the list of parts production needs - a parts catalogue from your ERP, rows that say which part is needed when, and a frozen list on every order.
---

# Materials lists

> **Audience:** store admins, production and purchasing · **Scope:** what a materials list is and where its screens are · **Last reviewed:** 2026-09-22

> **Add-on:** Materials lists are part of the add-on **Bill of materials**. Without it their screens are hidden and their data is kept. See [Your licence and add-ons](../settings/your-licence-and-add-ons.md).

**New to materials lists?** Start with [Build your first materials list](build-your-first-materials-list.md) - one product, from the first part to a checked list, step by step.

**TL;DR** — A **materials list** (a bill of materials) says which **parts** a configured product
needs, in what quantity. You write it once per product as **rows** — *four levelling feet,
always* · *the steel profile, cut to four pieces of 850 mm, when the frame is steel* · *one
worktop, chosen by the surface answer* — and every order of that product gets its own list frozen
onto it, line by line, for production and purchasing to work from. The parts themselves come from
your ERP through a **part source**, or you type them by hand until the ERP confirms them.

## What you get

- **A parts catalogue** — every part with its number, title, unit, pack size, weight and cost,
  imported from the ERP or typed by hand. The number is what everything matches on.
- **Rows per product** — each row names what is needed (a fixed part, a part chosen by an
  answer, a part number built from answers, or a whole kit), how much (a number, a calculation, or
  pieces cut to length), and when (a condition in the same editor the rules use).
- **A preview** that shows the list for any set of answers, with the reason every line is there
  and why the other rows are not.
- **Reference configurations** — saved configurations with the list they are supposed to give,
  run again after every change, so a rule edit that breaks another configuration is caught by
  the check and not by production.
- **The order's materials** — frozen when the order is placed, correctable by a planner, exported
  as CSV, printed as a production sheet, sent to the shop manager with the order email.

## Articles

1. **[Build your first materials list](build-your-first-materials-list.md)** — start here: parts,
   a kit, rows on one product, the preview, reference configurations, the check, and setting the
   list ready - in the order you have to do them, with the mistakes most people make.
2. **[Build a materials list](build-a-materials-list.md)** — rows, groups, the four kinds of row,
   quantities and cuts, attributes for production, the configuration code, and setting the list
   ready.
3. **[Keep the parts catalogue in sync](keep-the-parts-catalogue-in-sync.md)** — parts by hand,
   part sources (a CSV file, an ERP's API with presets, a feed pushed in), imports and what they
   do to your parts.
4. **[Check a materials list](check-a-materials-list.md)** — the preview, reference
   configurations, the materials check, where a part is used, replacing a part everywhere, seeding
   from SKUs, and the spreadsheet round trip.
5. **[Work with an order's materials](work-with-an-orders-materials.md)** — the frozen list on
   the order, corrections, the purchasing and cut lists, the production sheet, weight and cost.

## The words

| Word | Meaning |
|---|---|
| **Part** | Something production or purchasing orders or picks - a hinge, a metre of profile, a screw. Identified by its **part number**. |
| **Part source** | Where parts come from - a CSV export, an ERP's API, or a feed your ERP pushes in. |
| **Row** | One statement in a product's list: *this part, this much, when this holds*. |
| **Group** | Rows under one shared condition, optionally with a promise - *exactly one of these applies*. |
| **Kit** | A named bundle of parts with quantities, shared across products - *the drawer set*. |
| **Line** | What a row yields for one configuration: a part and a quantity. A kit row yields several. |
| **Reference configuration** | A saved set of answers with the list it should give - your regression check. |

## For developers

Everything this guide describes, down to the tables, the resolver's arithmetic, the API, the
MCP tools and the customization seams, is in the developer reference:
[Materials lists (BOM)](../../technical/com_configbox_materials_lists.md). Its worked examples
are the three demo products (the shelving unit, the cable tray, the conference table).
