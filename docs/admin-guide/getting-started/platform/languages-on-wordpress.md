---
sidebar_position: 4
sidebar_label: Languages on WordPress
description: What a WordPress store needs to run in several languages - CBX Languages, which comes with CBX, or WPML, a plugin from another developer - and how to choose.
---

# Understand what several languages need on WordPress

> **Audience:** store admins on WordPress-hosted stores · **Scope:** what multilingual support needs, can and cannot do on WordPress · **Last reviewed:** 2026-12-27

**What this does** — Explains why a WordPress store needs a second plugin to run in more than one language,
and which one to choose: **CBX Languages**, which comes with CBX, or **WPML**, a plugin from another
developer. To install the add-on and add a language, see
[Install CBX Languages and add a language](install-cbx-languages.md).

## CBX Languages or WPML: the short answer

| | CBX Languages | WPML |
|---|---|---|
| **Who makes it** | CBCRV LLC, the licensor of CBX | Another developer, OnTheGoSystems. WPML is not part of CBX. |
| **Cost** | Free, included with CBX for WordPress | Bought separately at [wpml.org](https://wpml.org) |
| **How to get it** | One click in the WordPress admin: **CBX → Website languages → Install and activate** | Buy, download and set it up yourself |
| **What it is for** | The basics: your WordPress pages, menus, header, footer and site texts in several languages, and CBX in the visitor's language | A full multilingual plugin, with tools such as a translation editor and machine translation |
| **If both are active** | Pauses itself and keeps your translations | Stays in charge, and CBX follows it |

**Use CBX Languages** if you mainly need your shop and its pages in several languages. **Use WPML** if you
already have it or need more than the basics.

**CBX Languages translates nothing itself**: you or your translator write the texts of your pages and menus. With
either plugin, the texts of your products belong in CBX. Write them there, or have them translated by AI under
**CBX → Languages** (part of the AI add-on), see [Add a language](../../settings/add-a-language.md).

CBX notices by itself which of the two is active. A language you add there is available in CBX, but the shop shows it only
after you switch it on in CBX: under **CBX → Languages** (part of the AI add-on), or in **CBX → Settings → Store basics →
Languages**. So you can have it translated first.

## Why WordPress needs a plugin for this

CBX itself speaks several languages on every platform: each product, page, question and answer has a field
per language. On Joomla and Magento the host website has
languages too, so a visitor's language reaches CBX on its own.

**WordPress has only one language.** It has no addresses per language, no translated pages and no language
picker of its own. Without help, a WordPress store shows CBX in that one language, however many languages
you filled in.

CBX Languages fills exactly that gap, until WordPress can handle several languages itself; that work is
planned for WordPress's own core. It is not meant to be a full multilingual plugin. If you need translation
memory, machine translation, translation agencies or translated e-mails, use a dedicated plugin such as
WPML (see [Use WPML instead](#use-wpml-instead)).

## What CBX Languages needs

- A CBX store on **WordPress 6.5 or later**, with **PHP 8.1 or later**, which is what CBX itself needs.
- **Readable addresses**, which CBX switches on by itself: if **Settings → Permalinks** is *Plain*, it becomes
  *Post name* — see [Switch on URL rewriting](../switch-on-url-rewriting.md).
- **No other multilingual plugin** active: not WPML, Polylang, TranslatePress or Weglot.
- In CBX, the texts of your products, questions and answers in each language. The languages themselves you add in
  WordPress under **Settings → Languages**, then switch them on in CBX.
- Someone who writes the translations of your pages and menus. For the texts of your products,
  [AI can do it](../../settings/add-a-language.md).

## What CBX Languages does

- **Addresses per language.** Every page has its own address in each language, for example `/en/about`
  and `/de/ueber-uns`; the main language has its prefix too. The site's home address leads to the language the
  visitor's browser prefers. Old addresses lead to the new ones.
- **The shop follows the page.** Products, the configurator, the cart, checkout and the customer areas
  are shown in the language of the page the visitor is on.
- **Pages and posts** get one translation each. A translation starts as a copy, so the layout is already
  there and only the words have to change. This works with page builders such as Elementor too.
- **Header, footer, menus, widgets, templates and the site title** exist once and are translated on one
  screen, text by text (**Settings → Languages → Site texts** in WordPress).
- **Categories and tags** get a name and an address in each language.
- **A language picker** in the main menu, or wherever you place its block or the shortcode
  `[cbx_language_picker]`. It leads to the same page in the other language.
- **Search engines** are told which page is which language (hreflang links), and lists, archives and the
  site search do not mix languages.
- **Prepare in peace.** A new language is visible only to you and other editors until you switch it on
  for visitors.
- **Texts of other plugins** (a page builder's header and footer, popups, forms, cookie banners) can be
  translated too, once you switch that on and let it look for them.

## What it does not do

- **It does not translate.** You or your translator write the texts of your website. The AI translation in CBX covers the
  texts of your catalogue only, not your pages and menus.
- **Menus are the same in every language.** Only the names and links change; an entry cannot be shown in
  one language only.
- **A text missing in CBX shows in the main language.** A product, question or answer without a
  translation is shown in the store's main language. Lists and drop-downs in the back office are not
  filled that way, and a product's address in a language is never borrowed from another language.
- **Some texts stay in one language:**
  - Texts that appear only after the page has loaded, such as a form's "Thank you" message.
  - Everything that leaves the website: e-mails and PDFs.
  - A date format you typed in yourself. WordPress's own date formats do follow the language.
- **Other plugins' records** — events, courses and the like — get a language only if they are ordinary
  WordPress content.
- **It does not work next to WPML, Polylang, TranslatePress or Weglot.** If one of them is active, CBX
  Languages pauses itself and says so, to accounts that may activate plugins, on the WordPress dashboard, under Plugins and under
  **Settings → Languages**. If it is not installed yet, its install button stays greyed out. It does not take over translations made with
  those plugins. With WPML, CBX then follows WPML instead (see below).
- **WordPress Multisite** has not been tested.

## Use WPML instead

[WPML](https://wpml.org) is made and sold by another developer, OnTheGoSystems. If your site already uses it, or you need what a full multilingual plugin offers, keep WPML and leave
CBX Languages out. CBX works with WPML without any add-on:

- **CBX takes WPML's languages.** The languages you set up in WPML can be switched on in CBX,
  with WPML's main language as the main one. The first time an administrator opens the WordPress admin
  after a change, CBX makes its product, list and configurator pages in each language.
- **Addresses per language.** Each product and configurator page has its own address in each language,
  in WPML's address format, for example `/de/lastenrad/`. An address in the wrong language leads to the
  right one.
- **The shop follows the page.** Products, the configurator, the cart, checkout and the customer areas are
  shown in the language of the page the visitor is on.
- **WPML's language switcher** leads from a product, the cart or the customer area to the same page in the
  other language.
- **Search engines** are told which CBX page is which language (hreflang links), and the site search finds
  CBX's pages in the language searched in.

What to know before you choose WPML:

- **Product texts are written in CBX, not in WPML.** Names, descriptions, questions and answers are
  translated in the CBX edit screens, as on every platform, or [by AI](../../settings/add-a-language.md) — WPML's
  translation editor does not show them.
  WPML translates your WordPress pages, menus and the rest of the site.
- **Tried with WPML 4.6 and 5.4,** with each language in its own directory (`/de/…`). WPML's other address
  formats — a language parameter (`?lang=de`) or a domain per language — have not been tried yet.
- **CBX's pages are not WPML translations.** WPML lists them as not translatable, and that is intended: CBX
  makes and names them itself, one per language.
- **WPML is bought separately** at [wpml.org](https://wpml.org) and is not part of CBX. Its developer's
  documentation covers setting it up.

**Switching from one to the other:** if both are active, CBX Languages pauses itself and CBX follows WPML.
Deactivate WPML, and CBX Languages takes over again with its own addresses. Deactivate both, and the
store has one language again. In every case CBX rebuilds its pages for the new languages the next time an
administrator opens the WordPress admin.

## Good to know

- **Already using Polylang, TranslatePress or Weglot?** Keep it and do not install CBX Languages: two
  multilingual plugins would give your pages conflicting addresses. CBX then shows its own texts in your
  site's language, but CBX's pages do not get addresses per language — that works only with CBX Languages
  or WPML.
- **Deactivating CBX Languages** brings back the addresses you had before. Translated pages are ordinary
  pages and stay; unpublish the ones you do not want to show.
- **Deleting** the add-on in the WordPress plugin list also deletes its settings and the Site texts
  translations. Pages and posts stay.
- **Products need their texts in each language** — the add-on decides which language is shown, but the
  words come from the fields of your products, pages, questions and answers, filled in by you or by AI.
