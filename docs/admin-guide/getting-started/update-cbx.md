---
sidebar_position: 11
sidebar_label: Update CBX
description: Update CBX to a newer version on Joomla, WordPress, Magento 2, Laravel or Symfony - backup, download, install, check.
---

# Update CBX

> **Audience:** whoever looks after the website · **Scope:** moving to a newer version of CBX 4 · **Last reviewed:** 2026-12-29

**What this does** — Installs a newer version of CBX over the one you have. Your products, prices,
orders, settings and your own customizations stay. The **Dashboard** tells you when a newer version is out.

> **Coming from ConfigBox 3? Your entire catalogue comes along.** Products, pages, questions, answers, rules,
> calculations, prices, pictures and translations are all migrated automatically during the update, and your customers and
> orders stay. You do not rebuild anything. Only the settings of the ShapeDiver 3D viewer and entries of the old
> **Options** list that no question used are left behind. If your store has custom code, your developer should read
> [Migrating to 4.0](../../migration-to-cb4/README.md) first.

## Before you start

1. **Make a backup** of the website's files and of its database, and make sure you know how to restore it.
2. **Read the [changelog](https://www.cbx-configurator.com/en/changelog).** If your store has its own
   customizations, your developer should also read the
   [breaking changes](https://www.cbx-configurator.com/en/breaking-changes).
3. **Try the update on a test site first** if your store takes orders.

## Updating to 4.2 from an earlier version

4.2 renews the inside of CBX. Your products, prices, orders and settings stay as they are, but know these points
before you start. On Laravel and Symfony, 4.2 is the first version of CBX, so this section does not apply there.

- **The backup is the only way back.** The update gives the database tables of CBX new names (`cbx_…` instead of
  `configbox_…`). An earlier version cannot work with them, so installing the old package again does not undo it.
- **Other programs that read the database** - reports, a BI tool, scripts of your own - need the new table names. Tell
  the person who looks after them.
- **Own customizations need a check** on a test site. Your developer finds the way through it in
  [Upgrading a customization](../../customization/cbx_upgrade_to_services.md) and every change in
  [Breaking changes](../../customization/cbx_services_breaking_changes.md).
- **Weight limits of shipping methods:** the weight of a cart is the weight of one piece times the quantity. If a
  shipping method of yours has an upper weight, check it.
- **Dispatch is switched on** in stores on Joomla and WordPress that sell through Commerce: a menu entry to pack and send orders. You can
  switch it off in **Settings → Dispatch**. See [Pack and ship orders](../orders/pack-and-ship.md).
- **Permissions are given by area.** The update gives every user group that could open CBX the areas of the everyday work. Settings,
  approvals and prices go only to the groups that had the matching right. Open **Permissions** after the update and look at the
  roles: see [Decide who may do what](../settings/decide-who-may-do-what.md).
- **On WordPress, Editors do not open CBX.** Give the ones who work with it a CBX role under **CBX → Permissions**. On Magento
  the same goes for a role without the menu entry of CBX, unless it is a regional sales manager's.
- **API keys and connected AI assistants** made before the update end. Make new ones afterwards, see
  [Manage keys](../settings/manage-api-tokens.md).
- **Two more scheduled jobs** belong to the new features, one for translations and one for the state of parcels. You
  need them only if you use these features: [Schedule the recurring scripts](schedule-the-recurring-scripts.md).

## Update on Joomla

1. Download the new package from your account on the [CBX website](https://www.cbx-configurator.com),
   under **Downloads**.
2. In the Joomla administrator go to **System → Install → Extensions** and upload it, the same way as at the
   first installation. Do **not** uninstall the old version first.
3. Open **Components → CBX**.

CBX brings its database up to date with the next page that opens. On a large store that can take some
minutes: let the page load. On the command line,
`php cli/joomla.php extension:install --path=pkg_configbox-….zip` installs the files and runs the update
of the database; it ends with exit code 1 when the update fails.

Joomla's own list of updates does not show new versions of CBX.

## Update on WordPress

1. Download the new package from your account on the CBX website, under **Downloads**.
2. Go to **Plugins → Add New Plugin → Upload Plugin**, choose the file and click **Install Now**.
3. WordPress says that the plugin is already installed. Choose to replace the current version with the
   uploaded one.
4. Open **CBX**.

CBX brings its database up to date with the next page anybody opens once the new files are there, or with
`wp configbox migrate` on the command line. WordPress's recurring jobs (WP-Cron) never do it. WordPress
refuses the package on a WordPress older than 6.5.

**Never delete the plugin to update it.** Deleting it on the **Plugins** screen also deletes all CBX data:
products, customers and orders.

## Update on Magento 2

In the root folder of the Magento installation, a developer runs:

```bash
bin/magento maintenance:enable
composer update rovexo/cbx-magento rovexo/cbx-lib
bin/magento setup:upgrade
bin/magento configbox:search-index
bin/magento cache:flush
bin/magento maintenance:disable
```

- **Maintenance mode** keeps visitors out until `setup:upgrade` has run. On Magento, CBX brings its database up to
  date only in `setup:upgrade`, never on a page view, so until then the new files would work with the old database.
- **Name both packages.** A new module needs a matching engine; with the module alone, Composer may keep the old
  engine without a word.
- **In production mode**, deploy the store after `setup:upgrade`, as after any module update
  (`setup:di:compile` and `setup:static-content:deploy`), then flush the cache and end maintenance mode.
- If the store uses Varnish or a CDN, empty its page cache too.

## Update on Laravel

In the root folder of the application, a developer runs:

```bash
php artisan down
composer update rovexo/cbx-laravel rovexo/cbx-lib --with-all-dependencies
php artisan cbx:host:install
php artisan view:clear
php artisan up
```

Where CBX was installed from the downloaded file, the second line is two instead, with the new file from
**Downloads** and the version from its name: `unzip -o cbx-laravel-4.2.1.zip -d packages/cbx` and
`composer require rovexo/cbx-laravel:4.2.1 --with-all-dependencies`.

- **Maintenance mode** keeps visitors out until `cbx:host:install` has run. On Laravel, CBX brings its database
  up to date only in this command and at the end of `php artisan migrate`, never on a page view, so until then
  the new files would work with the old database.
- **Both packages move together:** each release of the one needs the same release of the other, and
  `--with-all-dependencies` lets Composer move what they need along.
- **Where the application is built elsewhere and deployed,** `composer.lock` travels with the code (and, with
  the downloaded file, the folder `packages/cbx`), and `php artisan migrate` on the server brings CBX up to date
  as well: it runs `cbx:host:install` at its end.
- If the website uses Varnish or a CDN, empty its page cache too.

## Update on Symfony

In the root folder of the application, a developer runs:

```bash
composer update rovexo/cbx-symfony rovexo/cbx-lib
bin/console assets:install
bin/console cbx:host:install
bin/console cache:clear
```

Where CBX was installed from the downloaded file, the first line is these two, with the new file from
**Downloads** and the version from its name:

```bash
unzip -o cbx-symfony-4.2.1.zip -d packages/cbx
composer require rovexo/cbx-symfony:4.2.1 --with-all-dependencies
```

- **Keep visitors out while the commands run,** the way your website does it for its own deployments. On
  Symfony, CBX brings its database up to date only in `cbx:host:install`, never on a page view, so until then
  the new files would work with the old database.
- **The two packages move together.** Name both in `composer update`; with the file,
  `--with-all-dependencies` lets Composer move both.
- **`assets:install`** renews the files for the back office's design in the public folder.
- **What changed for your application** is listed version by version in the file `docs/upgrading.md` of the
  bundle (`vendor/rovexo/cbx-symfony`), each entry with what to do. A developer reads it before every update.
- **Where the application is built elsewhere and deployed,** the folder `packages/cbx` travels with the code,
  and `bin/console cbx:host:install` runs on the server with every deployment.
- If the website uses Varnish or a CDN, empty its page cache too.

## Check that it worked

1. Open the CBX **Dashboard**. CBX brings its database up to date by itself the first time it runs (on
   Magento in `setup:upgrade`, on Laravel and Symfony in `cbx:host:install`). If a step failed, the dashboard says so.
2. Open a product in your store, configure it and check the price.
3. Put it into the cart and go through to the last step of the checkout.

## If something goes wrong

- **The dashboard reports a failed update** — CBX stops at the failed step and does not try the later ones.
  Give the message to your developer; the
  [command line reference](../../technical/com_configbox_cli_commands.md) describes `configbox:migrate`
  (`--status` only looks, `--clear-failed-flag` takes the stop away and tries again) and
  `configbox:migrate:unblock`. On WordPress the commands are `wp configbox migrate` and
  `wp configbox migrate-unblock`. The details are in the log `configbox_upgrade_errors.log`; on Joomla it
  is in `administrator/logs/configbox/`.
- **Pages look wrong after the update** — empty the caches of your website and reload the page without your
  browser's cache. If a page is customized, your developer should compare its template with the new one.
- **The store does not work at all** — restore the backup, then look for the cause on a test site.
