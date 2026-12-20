---
sidebar_position: 5
sidebar_label: Install CBX Languages
description: Install the add-on CBX Languages from the CBX menu on WordPress, add a second language and switch it on for visitors.
---

# Install CBX Languages and add a language

> **Audience:** store admins on WordPress-hosted stores · **Scope:** installing CBX Languages and adding a language · **Last reviewed:** 2026-12-19

**What this does** — Installs CBX Languages, the free add-on that comes with CBX and covers the basics of
running your WordPress store in several languages, then adds a language and shows it to visitors. It
translates nothing automatically: you write the texts. What the add-on can and cannot do is explained in
[Understand what several languages need on WordPress](languages-on-wordpress.md).

## Before you start

- You need a WordPress administrator account: installing plugins needs that permission.
- Switch on readable addresses (see [Switch on URL rewriting](../switch-on-url-rewriting.md)).
- Make sure no other multilingual plugin is active (WPML, Polylang, TranslatePress, Weglot). If your site
  uses [WPML](https://wpml.org), a plugin from another developer, you do not need CBX Languages: CBX works with WPML directly — see
  [Use WPML instead](languages-on-wordpress.md#use-wpml-instead).
- In CBX, set up your languages under **Settings → Store basics → Languages**.

## Install the add-on

CBX for WordPress brings CBX Languages with it, so there is nothing to download.

1. In the WordPress admin, open **CBX → Website languages**.
2. Read the checks on the screen. Each one is either ticked or tells you what to change first, for example
   "WPML is active" or "Your account may not install plugins".
3. Click **Install and activate**.

When a newer version of the add-on comes with a CBX update, the same screen offers **Update**. Updating keeps
your languages, translations and Site texts.

## Add a language

1. In the WordPress admin, open **Settings → Languages** and choose the language to add.
2. Translate your pages: in **Pages**, click **+** in the new language's column. The translation starts as a
   copy of the page.
3. Translate the menu, header, footer and site title under **Settings → Languages → Site texts**.
4. In CBX, fill in the new language's fields of your products, pages, questions and answers.
5. Back in **Settings → Languages**, tick **Visible** for the language and save.

## What happens next

Visitors see the language picker and every page under its own address, for example `/de/ueber-uns`. The shop
follows the language of the page. Until you tick **Visible**, only you and other editors see the new language;
visitors get "page not found" under its address.

## Troubleshooting

- **The install button is greyed out.** A check above it is not ticked and says why: another multilingual plugin is active, your account
  may not install plugins, or the website does not allow installing plugins at all (some hosts switch that off).
  Ask whoever runs your website.
- **"CBX Languages is paused because WPML is active."** The add-on steps aside by itself when it finds WPML or
  another multilingual plugin. To use CBX Languages, deactivate the other plugin. To keep the other plugin,
  you can deactivate CBX Languages. Your translations are kept either way.
- **A product shows in the main language.** Its texts are missing in the visitor's language: fill them in
  in CBX.
