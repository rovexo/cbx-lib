---
sidebar_label: "Sales territories map"
description: "Change the colours and the layout of the back office's sales territories map from your customization folder: the --cbm-* tokens for light and dark, how to bring partner colours of your own, the template, the stable classes, the data attributes and the events of the page."
---

# Customization — The sales territories map

**Commerce › Sales territories** draws the world with one colour per sales partner. This page names what you
can change in it. Read [assets & JavaScript](com_configbox_assets_and_amd.md) first for where `custom.css` goes.

| You want to … | Use |
|---|---|
| Other colours | [the `--cbm-*` tokens in `custom.css`](#1-colours) |
| Change the page around the map | [the template](#2-the-template) |
| Change a label | [a language override](com_configbox_language_overrides.md), keys `COMMERCE2_MAP_…` |
| React when a territory is assigned | [a webhook](../technical/com_configbox_webhooks.md), event `territory.assigned` |

---

## 1. Colours

All colours of the map are custom properties on `.cb-partner-map`. Set the ones you want to change:

```css
/* data/customization/assets/css/custom.css */

/* both schemes */
.cb-partner-map {
	--cbm-series-1: #35618f;
}

/* the dark scheme only */
[data-bs-theme="dark"] .cb-partner-map {
	--cbm-series-1: #8fbdea;
}
```

The core declares the tokens without any specificity (`:where()`), so the first rule wins in the light and in
the dark scheme. Where your back office follows the operating system instead of `data-bs-theme`, put the dark
values into `@media (prefers-color-scheme: dark) { .cb-partner-map { … } }` as well.

| Token | What it colours |
|---|---|
| `--cbm-series-1` … `--cbm-series-10` | the sales partners, in the order they were created. 1 is also the line and bar "Through partners" and the ticked checkboxes, 2 the line and bar "Own sales" |
| `--cbm-other` | all partners for whom no colour is left, together |
| `--cbm-land` | ground without a partner |
| `--cbm-hatch`, `--cbm-hatch-ground` | the stripes of ground that more than one partner has, and what is between them |
| `--cbm-select`, `--cbm-select-edge` | the outline of what is selected or highlighted, and the wider edge of the opposite lightness under the outline of a selected place |
| `--cbm-border`, `--cbm-ocean` | borders between countries, and the sea |
| `--cbm-seq-0` … `--cbm-seq-5` | the value views: a partner without sales, then little to much |
| `--cbm-div-1` … `--cbm-div-5` | the trend view: strongly down, down, about the same, up, strongly up |
| `--cbm-up`, `--cbm-down`, `--cbm-flat` | the arrows and percentages of the trend |

### Partner colours of your own

The map counts the tokens: it starts at `--cbm-series-1` and stops at the first one that is not set.

- **Fewer colours:** end the row early. `--cbm-series-7: initial;` leaves six partners with a colour of their own.
- **More colours:** set `--cbm-series-11` and so on, and say which fill they are:

```css
.cb-partner-map { --cbm-series-11: #b3a27c; }
.cb-map-fill-series-11 { --cbm-fill: var(--cbm-series-11); }
```

Any two partners can share a border, so every pair has to look different, not only neighbours in the list. The
shipped ten are measured for that, also for people who see red and green alike; the first six are the furthest
apart. Let the lightness change from one to the next, not only the hue, and look at both schemes. With many
more than ten the colours come too close: then the shared colour, the search in the legend and the highlighting
tell partners apart better.

## 2. The template

`templates/salespartnermap/default.php` in the customization folder replaces the page; start from a copy of the
core's `views/salespartnermap/tmpl/default.php`. The script `configbox/salesPartnerMap` needs from it:

- `.cb-partner-map` with its `data-url-…` attributes and `script.cb-partner-map-data`,
- `.cb-map-stage` with `svg.cb-map-svg` and, inside it, `.cb-map-viewport`, `.cb-map-countries`, `.cb-map-regions`
  and the pattern `#cb-map-hatch`,
- `.cb-map-tooltip`, `.cb-map-legend`, `.cb-map-panel`, `.cb-map-loading` and the zoom buttons,
- the switches `.cb-map-mode[data-mode]`, `.cb-map-level[data-level]`, `.cb-map-doc[data-doc]` and
  `.cb-period-option[data-period]`,
- for the table below: `.cb-map-table` and `.cb-map-table-rows`.

The dashboard no longer shows the map (since December 2026); its card *Who sells* links to the map's screen. Another
screen can embed it with `ConfigboxViewSalesPartnerMap::$embedded = true` (no title bar, no table) and
`$initialMode = 'trend'`; see [Back-office screens](com_configbox_back_office_screens.md#2-the-dashboard).

## 3. Classes and attributes for your styles and scripts

| Selector | What it is |
|---|---|
| `.cb-map-country[data-code="AT"]`, `.cb-map-region[data-code="AT-4"]` | a country, a state (ISO 3166 codes); a state also has `data-country` |
| `.cb-map-fill-series-1` …, `.cb-map-fill-other`, `.cb-map-fill-overlap`, `.cb-map-fill-empty` | what the ground or a legend swatch is filled with |
| `.cb-map-legend-partner[data-partner-id]`, `.cb-map-partner[data-partner-id]` | a partner in the legend, in the details |
| `.cb-map-selected`; `.cb-map-selection-line`, `.cb-map-selection-edge` | the selected country or state; the two tones of its outline |
| `.cb-map-panel`, `.cb-map-place-title`, `.cb-map-figures`, `.cb-map-overlap-warning` | the details beside the map |
| `.cb-map-table-row[data-country][data-region]`, `.cb-map-table-overlap` | a row of the table, its "Overlap" mark |
| `.cb-map-highlighting`, `.cb-map-hovering` on `.cb-partner-map`; `.cb-map-lit` on ground | a partner is highlighted, pointed at; this ground is part of it |
| `data-mode`, `data-level`, `data-doc`, `data-period` on `.cb-partner-map` | what the switches stand on |

## 4. What cannot be changed this way

- **The views** (Territories, Through partners, Own sales, Trend) and the steps of their scales are fixed in the script.
- **Which partner gets which colour** follows the order in which the companies were created. There is no colour
  field on the company.
- **The outlines** come from the core's `assets/geo/` (Natural Earth, public domain).
- **The details and the legend** are drawn by the script, not by a template. Style them, or hide what you do not
  need; to change what they say, [replace the script](com_configbox_assets_and_amd.md) and maintain your copy.
- The map sends no events of its own for scripts; the `data-` attributes above say what it shows.
