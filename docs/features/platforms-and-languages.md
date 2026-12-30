# Feature: platforms and languages

**CBX runs inside the website you already have — Joomla, WordPress or Magento 2, or your own application
on Laravel or Symfony — and speaks your customers' languages.** It is one application with one set of screens and one data model on every
host, so the choice of platform does not fork the product. Every text a customer reads can be
translated, by hand or by AI, and the software itself ships in English and nineteen more languages.

## At a glance

**Value:** Add a full product configurator to your existing Joomla, WordPress or Magento site, or to your own
Laravel or Symfony application, in the languages and currencies of your markets.

**For:** merchant · agencies (who work across platforms) · developer.

**Problem it solves:** Configurator products are often tied to one shop system, or run as a separate
service with its own login and look. Selling in several countries then means several setups.

**Key benefits:**
- Works inside Joomla, WordPress or Magento 2, and in a Laravel or Symfony application (new in 4.2) — no
  separate system to run.
- The same application, screens and data model on every host; a store can change host without
  rebuilding its catalog.
- Every customer-facing text translatable per language, with language-specific web addresses.
- A language you add can be translated by AI and checked in the shop before customers see it.
- Multiple currencies and tax rules per country, state, county and city.
- The admin and storefront ship translated into German, French, Canadian French, Norwegian, Swedish, Danish, Finnish, Dutch, Spanish, European and Brazilian Portuguese, Italian, Polish, Czech, Slovak, Hungarian, Romanian, Russian and Turkish, besides English.

**Proof points:**
- **Joomla 4.0 to 6.x, WordPress 6.5 to 7.x, Magento 2** (as a Composer module); PHP 8.1–8.5.
  **Laravel 13** (as a Composer package, PHP 8.3 or later). **Symfony 7.4 and 8** (as a bundle, PHP 8.2 or later).
  → [Evaluating CBX: system requirements](../functional/com_configbox_evaluation.md#system-requirements)
- **Twenty language packs** ship: en-GB, de-DE, fr-FR, fr-CA, nb-NO, sv-SE, da-DK, fi-FI, nl-NL, es-ES, pt-PT, pt-BR, it-IT, pl-PL, cs-CZ, sk-SK, hu-HU, ro-RO, ru-RU, tr-TR. Catalog content
  (product names, questions, answers, web addresses) can be entered in every language the website has
  switched on. → [Configuration & settings](../functional/com_configbox_configuration.md)
- **On Joomla and WordPress CBX is the complete shop** (product lists, cart, checkout, orders); **on
  Magento 2 it is the configurator** and Magento's own cart, checkout and orders take the configured
  item. **In a Laravel or Symfony application CBX is the complete shop too**, at `/shop`, with its back office at
  `/cbx-admin`; the application keeps its own mailer, layout and scheduler, on Laravel its own users too.
- **A native admin look per host**: finished on Joomla (light and dark, menu in Joomla's sidebar); the
  CBX menu sits in Magento's own flyout and in the WordPress admin menu. On Laravel and Symfony CBX brings the frame
  itself: side menu, sign-in with a second step and passkeys, light and dark.
  → [The admin](latest/admin-experience.md)
- **The same command-line suite on every host**; on Laravel the commands are Artisan's
  (`php artisan configbox:…`), on Symfony the console's (`bin/console configbox:…`). → [The CLI](latest/cli.md)
- **AI translates the catalogue** into a language you add: with your store's AI key, or by your own AI agent. Part of the
  add-on *AI agents, procurement and API*; built and tested on Joomla. → [AI translations](latest/translations.md)

**What sets it apart:**
- One release for every host, not one product per host that drifts apart.
- Translations are stored with the catalog (one input per language next to each field), not in files
  a translator has to find.

**Platforms:** Joomla: the reference platform, built and tested · WordPress: ships, partly verified ·
Magento 2: ships as the configurator inside Magento, tested by its own suite · Laravel: new in 4.2, the
complete shop in your own application; tested by the host package's own tests and the story suite all
platforms share, installation and update proven in a clean application, payments proven against the providers' test
systems (Redsys still to come) · Symfony: new in 4.2, the complete shop in your own application; tested by the bundle's
own tests and the story suite all platforms share, installation, update and removal proven in a clean
application, payments proven against the providers' test systems (Redsys still to come). Many features added in
late 2026 (Commerce, sales partners, companies, agentic procurement) are built and tested on Joomla
only — each feature page states its own platform line.

**Visuals:**
- [CBX inside the Joomla admin](../admin-guide/getting-started/img/dashboard.webp) — dark version too
- [The back office in a Laravel application](../admin-guide/getting-started/img/laravel-dashboard.webp) — dark version too
- [The back office in a Symfony application](../admin-guide/getting-started/img/symfony-back-office.webp) — dark version too
- [The configurator inside a Magento storefront](../admin-guide/magento2/img/magento-storefront-configurator.webp)
- [A configured item in the Magento cart](../admin-guide/magento2/img/magento-cart-line.webp)
- [Choosing the CBX menu item types in Joomla](../admin-guide/getting-started/img/joomla-menu-item-types.webp) — dark version too

---

## One application, every host

The platform-abstraction layer (Kenedo) keeps behaviour identical; each host gets a native
integration — menus and web addresses on Joomla, shortcodes and hidden post types on WordPress, catalog
integration on Magento 2, a Composer package with routes, Artisan commands and Blade views on Laravel, a bundle with routes, console
commands and Twig templates on Symfony. What
differs per host is documented in the platform guides rather than left
to be discovered.

- [Joomla](../platform/joomla/com_configbox_joomla_platform_guide.md) ·
  [WordPress](../platform/wordpress/com_configbox_wordpress_platform_guide.md) ·
  [Magento 2](../platform/magento2/com_configbox_magento2_platform_guide.md) ·
  [Laravel](../platform/laravel/com_configbox_laravel_platform_guide.md) ·
  [Symfony](../platform/symfony/com_configbox_symfony_platform_guide.md)
- [Admin Guide: CBX on Joomla](../admin-guide/getting-started/platform/cbx-on-joomla.md) ·
  [on WordPress](../admin-guide/getting-started/platform/cbx-on-wordpress.md) ·
  [on Magento 2](../admin-guide/getting-started/platform/cbx-on-magento2.md) ·
  [on Laravel](../admin-guide/getting-started/platform/cbx-on-laravel.md) ·
  [on Symfony](../admin-guide/getting-started/platform/cbx-on-symfony.md)

## Languages, currencies and taxes

- **Translatable everything**: product names, questions, answers, descriptions and web address
  segments carry one value per active language.
- **Translated by AI, if you want** (new in 4.2): products, questions, answers, product lists, e-mails and checkout texts,
  into another language, and customers can choose it once your website has it. A text a person wrote is not replaced. The website's own menu and pages are not
  translated by CBX. → [AI translations](latest/translations.md)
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
