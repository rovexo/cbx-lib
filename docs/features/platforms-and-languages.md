# Feature: platforms and languages

**CBX runs inside the website you already have — Joomla, WordPress or Magento 2 — and speaks your
customers' languages.** It is one application with one set of screens and one data model on every
host, so the choice of platform does not fork the product. Every text a customer reads can be
translated, and the software itself ships in English and nineteen more languages.

## At a glance

**Value:** Add a full product configurator to your existing Joomla, WordPress or Magento site, in the
languages and currencies of your markets.

**For:** merchant · agencies (who work across platforms) · developer.

**Problem it solves:** Configurator products are often tied to one shop system, or run as a separate
service with its own login and look. Selling in several countries then means several setups.

**Key benefits:**
- Works inside Joomla, WordPress or Magento 2 — no separate system to run.
- The same application, screens and data model on every host; a store can change host without
  rebuilding its catalog.
- Every customer-facing text translatable per language, with language-specific web addresses.
- Multiple currencies and tax rules per country, state, county and city.
- The admin and storefront ship translated into German, French, Canadian French, Norwegian, Swedish, Danish, Finnish, Dutch, Spanish, European and Brazilian Portuguese, Italian, Polish, Czech, Slovak, Hungarian, Romanian, Russian and Turkish, besides English.

**Proof points:**
- **Joomla 3.0 to 6.x, WordPress 5.0 and later, Magento 2** (as a Composer module); PHP 7.4–8.5 on
  Joomla. → [Evaluating CBX: system requirements](../functional/com_configbox_evaluation.md#system-requirements)
- **Twenty language packs** ship: en-GB, de-DE, fr-FR, fr-CA, nb-NO, sv-SE, da-DK, fi-FI, nl-NL, es-ES, pt-PT, pt-BR, it-IT, pl-PL, cs-CZ, sk-SK, hu-HU, ro-RO, ru-RU, tr-TR. Catalog content
  (product names, questions, answers, web addresses) can be entered in every language the website has
  switched on. → [Configuration & settings](../functional/com_configbox_configuration.md)
- **On Joomla and WordPress CBX is the complete shop** (product lists, cart, checkout, orders); **on
  Magento 2 it is the configurator** and Magento's own cart, checkout and orders take the configured
  item.
- **A native admin look per host**: finished on Joomla (light and dark, menu in Joomla's sidebar); the
  CBX menu sits in Magento's own flyout and in the WordPress admin menu.
  → [The admin](latest/admin-experience.md)
- **The same command-line suite on all three hosts.** → [The CLI](latest/cli.md)

**What sets it apart:**
- One release for three hosts, not three products that drift apart.
- Translations are stored with the catalog (one input per language next to each field), not in files
  a translator has to find.

**Platforms:** Joomla: the reference platform, built and tested · WordPress: ships, partly verified ·
Magento 2: ships as the configurator inside Magento, tested by its own suite. Many features added in
late 2026 (Commerce, sales partners, companies, agentic procurement) are built and tested on Joomla
only — each feature page states its own platform line.

**Visuals:**
- [CBX inside the Joomla admin](../admin-guide/getting-started/img/dashboard.jpeg) — dark version too
- [The configurator inside a Magento storefront](../admin-guide/magento2/img/magento-storefront-configurator.jpeg)
- [A configured item in the Magento cart](../admin-guide/magento2/img/magento-cart-line.jpeg)
- [Choosing the CBX menu item types in Joomla](../admin-guide/getting-started/img/joomla-menu-item-types.jpeg) — dark version too
- Visual wanted: CBX in the WordPress admin and the Magento admin in the new look (the existing
  screenshots show the old one); the same product page in English and German side by side; the
  language inputs (one per language) on a product form.

---

## One application, three hosts

The platform-abstraction layer (Kenedo) keeps behaviour identical; each host gets a native
integration — menus and web addresses on Joomla, shortcodes and hidden post types on WordPress, catalog
integration on Magento 2. What differs per host is documented in the platform guides rather than left
to be discovered.

- [Joomla](../platform/joomla/com_configbox_joomla_platform_guide.md) ·
  [WordPress](../platform/wordpress/com_configbox_wordpress_platform_guide.md) ·
  [Magento 2](../platform/magento2/com_configbox_magento2_platform_guide.md)
- [Admin Guide: CBX on Joomla](../admin-guide/getting-started/platform/cbx-on-joomla.md) ·
  [on WordPress](../admin-guide/getting-started/platform/cbx-on-wordpress.md) ·
  [on Magento 2](../admin-guide/getting-started/platform/cbx-on-magento2.md)

## Languages, currencies and taxes

- **Translatable everything**: product names, questions, answers, descriptions and web address
  segments carry one value per active language.
- **Twenty interface languages**: the storefront and the admin texts ship in English, German, French, Canadian French, Norwegian (Bokmål), Swedish, Danish, Finnish, Dutch, Spanish, European and Brazilian Portuguese, Italian, Polish, Czech, Slovak, Hungarian, Romanian, Russian and Turkish.
  Prices follow each country's way of writing them (1.234,56 € in German, € 1.234,56 in Dutch). The
  packs added in December 2026 were machine-assisted and wait for a native review. The newest screens are translated as they land;
  check a feature page's own language note before promising a language for it.
- **Currencies**: several currencies with a currency switcher module on Joomla.
  → [Manage currencies](../admin-guide/commerce/manage-currencies.md)
- **Taxes**: tax classes with rates per country, state, county and city, EU VAT reverse charge, and net
  or gross display per customer group. → [Prices and tax display](latest/prices-and-tax-display.md)

## Requirements

- MySQL with InnoDB; the free ionCube Loader for the encoded pricing and rules engine (five files).
- Details per host: [Evaluating CBX](../functional/com_configbox_evaluation.md#system-requirements).
