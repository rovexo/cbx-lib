# Authoring standard for the Admin Guide

> **Audience:** whoever writes or updates `docs/admin-guide/` · **Scope:** how these articles are
> written and organised · **Last reviewed:** 2026-07-25
>
> This file's leading underscore keeps it out of the Docusaurus sidebar. It is a living standard —
> amend it as the guide grows.

**TL;DR** — The Admin Guide is for the people who **run a CBX store** — not developers. Every
article is a plain-language, task-titled how-to or walkthrough about **screens, buttons, fields and
outcomes**. No code, file paths, class names, SQL or architecture. Organised by system (one folder =
one Docusaurus sidebar category), with screenshots co-located per system.

## Who it's for — and what it is not

- **For:** store owners, shop managers, back-office staff — building products, setting prices,
  processing orders, changing settings. They know their *store*, not the code.
- **Not for:** developers integrating or customizing CBX — that's `docs/technical/` and
  `docs/customization/`. The functional specs in `docs/functional/` are this guide's *source
  material*, not its audience-facing counterpart.
- **The litmus test:** if a sentence needs a file path, class name, DB column or "the
  controller/model" to be true, it belongs in the developer docs, not here.

## Where the guide appears — Docusaurus AND the in-admin Help

These files are not only Docusaurus source. **Every installation renders them live as its
on-screen help**: the guide ships in the release package, and the backend's Help area
(**Help** in the CBX menu, plus the per-screen help drawer) reads `docs/admin-guide/`
straight from disk at request time — folder structure, `_category_.json` and front matter build
the navigation, home cards and search; the articles render through the component's own Markdown
renderer (`ConfigboxHelpHelper`, `helpers/help.php`). No build step: what is in the folder on an
installation *is* its help content. That gives the front matter and structure jobs beyond the
sidebar:

- **Stick to the established construct set** — it is also exactly what the in-admin renderer
  supports: `#`/`##`/`###` headings, paragraphs, `-` and `1.` lists (nested lists, images and
  tables inside items are fine, blank lines between items are fine), pipe tables, `>` quotes,
  admonitions (`:::note Title` … `:::`, also `tip`, `info`, `warning`, `caution`, `danger`; give
  every one a title - the admin box shows no label of its own), fenced code, `![alt](img/….webp)` images, `**bold**`/`*italic*`/`` `code` ``, and relative
  `.md` links. **No inline HTML, no reference-style links, no footnotes** — Docusaurus would
  accept them; the admin renderer intentionally does not.
- **Front matter is load-bearing:** `description` appears on the guide home's system cards and
  in search results; `sidebar_label` is the nav entry; `sidebar_position` orders the nav *and*
  the previous/next footer.
- **`##` headings feed the "On this page" rail and the search index** — keep them short and
  meaningful.
- The `> **Audience:** … · **Scope:** … · **Last reviewed:** …` quote directly under the H1
  renders as the article's meta strip — keep exactly that position and pattern.
- **Numbered lists render as the step rail** (circled numbers) — use them for real sequences
  only, which is the rule anyway.
- **Keep links and image paths relative.** Relative `.md` links become in-admin navigation;
  images resolve against the article's folder.
- **Documented a screen for the first time?** Map it in
  `ConfigboxHelpHelper::getScreenArticleMap()` (`helpers/help.php`) so that screen's help
  drawer opens your article — one line.
- **Screen notes live in `_screens/`.** Every backend list and form has a short note at
  `_screens/<controller>.md` — front matter `title` (the screen's name) and optional `article`
  (the guide article that goes deeper), then two or three sentences and the field list. The help
  drawer shows the note first and the article beneath it. The underscore keeps these out of the
  published guide: they are screen reference, not task articles. **A new backend screen needs a
  note; a renamed field should be fixed in its note as well as in the article.**
- **Installations may extend all of this.** The customization layer can append to (or replace) any
  screen note, add articles in a `Customizations` section, and shadow a shipped article by path —
  see `customization/com_configbox_help_customization.md`. Two consequences when writing here:
  a note you write may be **followed by an installation's own additions**, so keep it about the
  shipped screen and do not close with "that's everything"; and an article you improve may be
  **shadowed** on some installs, which is a reason to fix a shipped article rather than leave
  customers to replace it.
- **Check your article in the backend Help area too**, not only in Docusaurus — it is the
  rendering most readers will actually see.

## Structure

```
admin-guide/
  README.md                  ← landing page: big picture + system list + status
  _authoring-standard.md     ← this file (underscore = not in the sidebar)
  _screens/
    <controller>.md          ← one short note per backend list/form, for the help drawer
  <system>/
    _category_.json          ← sidebar label + position
    README.md                ← the system's landing page: orientation + task list
    <task-article>.md        ← one task = one article, kebab-case filename
    img/                     ← screenshots for this system's articles
```

- **Article titles are tasks in the admin's words** — "Add a product", not "The product form".
- One article = one job. Split sprawling ones.

## The shape of an article

```markdown
---
sidebar_position: N
sidebar_label: <short label>
description: <one line for the gallery/search>
---

# <Do the task, in the admin's words>

> **Audience:** store admins · **Scope:** <the one task> · **Last reviewed:** YYYY-MM-DD

**What this does** — the outcome in one or two plain sentences.

## Before you start        ← access needed / where to be / what to decide
## Steps                   ← numbered, UI-anchored, with screenshots
## What happens next       ← the effect, in plain terms
## Good to know            ← the things people forget
## Troubleshooting         ← optional: "if you don't see X …"
```

## Writing rules

- **Second person, plain language, short steps.** "You", "click", "enter". Define an unavoidable
  term in one line, in place.
- **Name the exact on-screen labels** — verify them against the live admin (or a current
  screenshot), never from memory or old docs. Menu paths in bold: **CBX → Products**.
- **Use the current (CB4) vocabulary**: Product → **Pages** → **Questions** → **Answers**. Do not
  use the retired "element", "option" or "option assignment" terms — if an older screenshot or
  source doc uses them, translate. An answer's library/assignment split no longer exists: an answer
  belongs to exactly one question.
- **Platform-neutral where possible.** CBX runs inside Joomla, WordPress and Magento, and in Laravel and
  Symfony applications; write
  "your site's admin area" and "the CBX menu" rather than host-specific paths. Where a step
  is host-specific, say so in one line; where a host has more to say than a line (login, menu
  location, embedding), give it one article in `getting-started/platform/` (pattern:
  `getting-started/platform/cbx-on-wordpress.md`) and link it from the one-liners. A host that changes **which
  whole systems apply** — Magento 2, where the host owns commerce — gets its own sidebar system
  instead (pattern: `magento2/`), and the affected systems carry one prominent platform note
  each. Screenshots come from the
  Joomla-hosted demo store — except in a host article, whose screenshots come from that host's
  dev store, captured at the same settings. The CBX screens themselves are the same on
  every host.
- **Screenshots:** co-locate in the system's `img/` folder and reference relatively, always with
  meaningful alt text:
  ```markdown
  ![The Products screen](img/products-list.webp)
  ```
  Pictures are **WebP** (`name.webp`, the dark twin `name-dark.webp`), on every platform. Capture
  with the repo's capture script (see below) so they are consistent (same demo data, same window
  size, light theme). Retake the affected screenshots whenever a screen changes visibly.
- **Link only within the Admin Guide.** If a developer note is unavoidable, one line at the very
  bottom: ``For developers → `docs/technical/<doc>.md` `` — a backticked path, **not** a link (the
  Admin Guide is intended as its own Docusaurus instance; cross-instance `.md` links break the
  build).
- **Docusaurus conventions:** kebab-case filenames; folder = category with `README.md` +
  `_category_.json`; `description` front matter on every article; relative `.md` links; wrap
  `<placeholders>` and `{braces}` in backticks so MDX doesn't eat them.

## Screenshots — the capture script

Screenshots are captured, not hand-made: `tests/tools/capture-admin-guide.mjs` (in the Joomla dev
repo, next to the E2E suite) logs into the dev store's admin and captures every screen the guide
references at a fixed size, writing straight into the `img/` folders here. Add new screens to its
target list; re-run after UI changes. Hand-cropped detail shots are fine as a supplement, but the
full-screen baselines come from the script. The scripts write WebP themselves (Playwright
shoots a PNG, `cwebp` from libwebp converts it at quality 80); convert a hand-made picture the same
way (`cwebp -q 80 in.png -o name.webp`, or `-lossless` for a flat diagram). Host-article screenshots come from that host's dev
repo at the same settings — WordPress: `tools/capture-admin-guide.mjs` in `cbx-wordpress`.
Anything sensitive a screen shows (the license key) is blurred in-page by the scripts, never
hand-edited — keep it that way when adding targets.

The `magento2/` system's shots come from the equivalent script in the Magento dev repo instead,
because they show the Magento backend and storefront. Same size, format and rules. In
`cbx-magento`, run it from the E2E suite:

```
cd tests/e2e && npm run capture-admin-guide          # all targets
cd tests/e2e && npm run capture-admin-guide -- cart  # one target
```

It lives at `tests/e2e/tools/capture-admin-guide-m2.mjs` — next to the suite rather than in the
repo's top-level `tools/`, because that is the only place Node resolves `@playwright/test` from.
It reads `MAGENTO_ADMIN_URL/_USER/_PASS` and `MAGENTO_SITE_URL` from `.claude/secrets/credentials.env`,
and blurs the license key **and the licence holder's domain names** in-page. (The retired
`configbox_magento2` harness carried the original version of this script; that copy is dead once
the harness goes.)

## Checklist — an article is done when …

- [ ] The title is a **task** in the admin's words.
- [ ] No code, paths, class names, SQL or architecture — screens, fields and outcomes only.
- [ ] Steps name the **exact, verified** on-screen labels and menu paths.
- [ ] CB4 vocabulary throughout (pages / questions / answers).
- [ ] At least one screenshot per major screen touched, captured via the script.
- [ ] "What this does" / "What happens next" state the effect plainly.
- [ ] Filed under the right system; the system `README.md` links to it; front matter present.
- [ ] If it documents a screen, that screen's `_screens/<controller>.md` note is present and its
      field names agree with the article.
- [ ] Renders cleanly in the **backend Help area** (construct set respected — no inline HTML,
      no reference links); if it documents a screen, that screen is mapped in
      `ConfigboxHelpHelper::getScreenArticleMap()`.
