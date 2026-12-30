# CBX on Symfony — Quick Start

> **Audience:** developers who add CBX to a Symfony application, and AI agents that do it for them ·
> **Scope:** from an application without CBX to a shop and a back office that answer — requirements,
> the package, Composer, the install command, the first administrator, the checks ·
> **Last reviewed:** 2026-12-30

This page is the shortest way to a working installation. It has every command in the order you run
it. CBX 4.2.0 is the first version for Symfony. What each setting means is in
[Configuration](com_configbox_symfony_configuration.md); a production server is in
[Deployment](com_configbox_symfony_deployment.md); what to do when a step fails is in
[Troubleshooting](com_configbox_symfony_troubleshooting.md).

---

## 1. Before you start

| | |
|---|---|
| Symfony | 7.4 or 8. The bundle requires `symfony/framework-bundle`, `symfony/twig-bundle` and `symfony/mailer`; Composer installs what is missing |
| PHP | 8.2 to 8.5, as PHP-FPM or Apache's module. Worker runtimes (FrankenPHP's worker mode, RoadRunner, Swoole) are not supported |
| PHP extensions | `gd`, `json`, `mbstring`, `mysqli`, `openssl`, `pdo_mysql`, `soap`, `xml`, `zip`. Composer refuses the packages when one is missing |
| ionCube Loader | Version 13 or later; 14 for PHP 8.3, 15 for PHP 8.4, 15.5 for PHP 8.5. For the website's PHP **and** for the command line's |
| Database | MySQL 5.7 or MariaDB 10.6, or later. No other database system |
| Not needed | Doctrine, Symfony's Security, AssetMapper, Webpack Encore, Messenger. CBX works beside them |

The application needs three values in its environment, as most Symfony applications have them:

```dotenv
# .env.local
DATABASE_URL="mysql://user:password@127.0.0.1:3306/shop"
MAILER_DSN=smtp://127.0.0.1:1025
DEFAULT_URI=https://www.example.org
```

- `DATABASE_URL` has to begin with `mysql://` (or `mariadb://`). An application on PostgreSQL or SQLite
  gives CBX a database of its own with `cbx.database_url`
  ([Configuration](com_configbox_symfony_configuration.md#3-the-database)).
- `DEFAULT_URI` is the website's address for everything that runs without a request: links in mails
  that the console sends, and the licence check.

## 2. Where the packages come from

CBX for Symfony is two Composer packages that belong together:

| Package | What it is |
|---|---|
| `rovexo/cbx-symfony` | The bundle |
| `rovexo/cbx-lib` | CBX itself. The bundle requires it at exactly its own version |

**From Packagist.** Both are on [Packagist](https://packagist.org/packages/rovexo/cbx-symfony).
There is nothing to download: go on with step 3.

**From the downloaded file**, where Composer does not reach Packagist (a build without a network,
an intranet):

1. Sign in to your account on the CBX website and open **Downloads**
   ([Install CBX](../../admin-guide/getting-started/install-cbx.md#download-the-package)).
2. Download the file for Symfony, `cbx-symfony-4.2.0.zip`.
3. Unpack it into a folder of the application, outside the public folder, and name the folder to
   Composer:

```bash
cd /var/www/your-site
unzip cbx-symfony-4.2.0.zip -d packages/cbx
composer config repositories.cbx artifact packages/cbx
```

| In `packages/cbx` | What it is |
|---|---|
| `rovexo-cbx-symfony-4.2.0.zip` | The Composer package `rovexo/cbx-symfony` |
| `rovexo-cbx-lib-4.2.0.zip` | The Composer package `rovexo/cbx-lib` |
| `INSTALL.md` | The steps of this page in short |
| `recipes/` | The bundle's recipe for Symfony Flex ([section 9](#9-with-the-flex-recipe)) |

The folder is a Composer repository of the type `artifact`. It has to be there wherever
`composer install` runs: see
[Deployment](com_configbox_symfony_deployment.md#2-what-travels-with-the-code). The files are the
same as on Packagist.

## 3. Require the bundle

```bash
composer require rovexo/cbx-symfony
```

Composer installs both packages and writes `^4.2` into `composer.json`. From the downloaded file,
name the version of the file:

```bash
composer require rovexo/cbx-symfony:4.2.0 --with-all-dependencies
```

With Symfony Flex, the `composer require` writes the bundle into `config/bundles.php`. Without Flex,
add the line yourself:

```php
// config/bundles.php
Rovexo\CbxSymfony\CbxSymfonyBundle::class => ['all' => true],
```

Register one bundle class only. `Rovexo\CbxSymfony\CbxBundle` is the same bundle under another class
name; with both lines Symfony does not start.

## 4. Decide the settings that are hard to change later

`cbx:host:install` makes the tables and the folders at once, with the settings it finds. Most settings
can change at any time. Three kinds should be right before the first run:

| Setting | Why now |
|---|---|
| `table_prefix` | The tables are made with it |
| `database_url` | The tables are made in that database |
| `data_dir`, `customization_dir`, `work_dir`, `public_dir`, `public_path` | The folders and links are made there |

If the defaults fit (no prefix, the application's `DATABASE_URL`, `cbx/data`, `cbx/customization`,
`var/cbx`, `public/cbx`), go on with step 5: the command writes the two files below itself. If not,
write them first:

```yaml
# config/routes/cbx.yaml
cbx:
    resource: '@CbxBundle/config/routes.php'
```

```yaml
# config/packages/cbx.yaml
cbx:
    site_name: 'My shop'
    languages:
        en: en-GB
        de: de-DE
    layout: 'base.html.twig'
    table_prefix: 'shop_'
```

In production, Symfony reads new files in `config/` only after its cache was built again:

```bash
rm -rf var/cache/prod
bin/console cache:clear
```

## 5. Run the install command

```bash
bin/console cbx:host:install
```

The command changes nothing that is there already. It does these steps in order:

| Step | What happens | If it fails |
|---|---|---|
| 0 | In an application that has no route of CBX yet: writes `config/routes/cbx.yaml` and `config/packages/cbx.yaml` where they are missing (in any form: `.yaml`, `.yml`, `.php`, `.xml`). The settings file names no setting; the common ones are in it as comments | — |
| 1 | `cbx:host:link`: makes CBX's folders, and links below `public/cbx` to what a browser may fetch | The command ends with an error |
| 2 | `assets:install` into the public folder, only when `public/bundles/cbx/back-office.css` is missing | A warning; the command goes on |
| 3 | The bundle's four tables for accounts and roles (`symfony_cbx_accounts`, `symfony_cbx_roles`, `symfony_cbx_account_roles`, `symfony_cbx_session_ends`) | An exception |
| 4 | `configbox:migrate`: CBX's own tables (`cbx_…`). A database without CBX gets the current structure in one step | The command ends with an error |
| 5 | `configbox:platform:check`: whether the application gives CBX what it needs | The command ends with an error |

| Option | Effect |
|---|---|
| `--no-config` | Writes no files into `config/` |
| `--no-accounts` | Leaves step 3 out, for an application that keeps its accounts elsewhere |
| `--no-migrate` | Leaves step 4 out; run `bin/console configbox:migrate` yourself |

**In production, when step 0 wrote the files:** the application has not read them yet. Build the cache
again and run the command once more:

```bash
rm -rf var/cache/prod
bin/console cache:clear
bin/console cbx:host:install
```

Where the application's `framework.default_locale` is not the first language of `cbx.languages`, the
command ends with a note that names both. Nothing is wrong then; see
[Configuration](com_configbox_symfony_configuration.md#7-languages).

## 6. Make the first administrator

```bash
bin/console cbx:account:create anna.berger@example.org --first-name=Anna --last-name=Berger --administrator
```

The command asks for the password (eight characters or more). In a script, hand it over in an
environment variable, so that it is not in the command line:

```bash
CBX_ADMIN_PASSWORD='…' bin/console cbx:account:create anna.berger@example.org --administrator --password-env=CBX_ADMIN_PASSWORD
```

Only the console makes an administrator. Everybody else is invited from the back office.

## 7. Open the shop and the back office

| Address | What you see |
|---|---|
| `https://www.example.org/shop` | The shop's first page: the store's product list |
| `https://www.example.org/cbx-admin` | The staff's sign-in page (`/cbx-admin/sign-in`), then the back office with CBX's dashboard |

1. Open `/cbx-admin` and sign in with the administrator's address and password.
2. CBX asks for the licence key the first time. Copy it from your account on the CBX website. Then the
   setup assistant leads through the store's basics:
   [Set up the store](../../admin-guide/getting-started/run-the-setup-wizard.md).
3. The way around the back office is in
   [Run CBX on a Symfony site](../../admin-guide/getting-started/platform/cbx-on-symfony.md).

## 8. The first product

Build the first product in the back office:
[Build your first product](../../admin-guide/getting-started/build-your-first-product.md). The
package has no example data: the example store of the Admin Guide
([Fill a demo store](../../admin-guide/getting-started/fill-a-demo-store.md)) is part of development
checkouts only.

To show the shop inside your website's own layout, name the layout:

```yaml
# config/packages/cbx.yaml
cbx:
    layout: 'base.html.twig'
```

The layout needs the blocks `title`, `stylesheets` and `body`, as the `base.html.twig` of a new
Symfony application has them
([Configuration](com_configbox_symfony_configuration.md#5-the-layout)).

## 9. With the Flex recipe

The downloaded file (`cbx-symfony-4.2.0.zip`, [step 2](#2-where-the-packages-come-from)) has the
bundle's recipe for Symfony Flex in the folder `recipes`. Flex reads recipes from a web address only
(https; an intranet server will do). Where you serve the folder, name it once, before the
`composer require` of step 3:

```bash
composer config --json extra.symfony.endpoint '["https://your-server/recipes/index.json", "flex://defaults"]'
```

The `composer require` then does this itself:

| Flex writes | What it is |
|---|---|
| A line in `config/bundles.php` | The bundle |
| `config/routes/cbx.yaml`, `config/packages/cbx.yaml` | The same two files as step 0 of `cbx:host:install` |
| Three lines in `.gitignore` | `/cbx/data/`, `/var/cbx/`, `/public/cbx/` |
| A Composer script `cbx:host:link` | Keeps CBX's public files linked after Composer has installed or updated packages |

Without the address, Flex registers the bundle and nothing else, and `cbx:host:install` writes the two
files. The steps 5 to 8 are the same either way.

## 10. Check that it works

```bash
bin/console configbox:platform:check        # every question CBX has for the application; exit code 0: nothing wrong
bin/console configbox:migrate --status      # the installed version; exit code 0: nothing pending, nothing failed
bin/console debug:router | grep cbx_        # the routes: cbx_page.<locale> for every language, cbx_back_office, cbx_endpoint ...
bin/console config:dump-reference cbx       # the settings with their defaults
```

Then, in a browser:

1. `/shop` answers with 200 and your layout.
2. `/cbx-admin` leads to the sign-in page, and the page has its design.
3. After the sign-in the dashboard shows no failed update.
4. `var/cbx/logs/configbox/configbox_errors.log` is empty or not there.

## 11. What the installation left in the application

| Path | What it is | In version control? |
|---|---|---|
| `config/routes/cbx.yaml`, `config/packages/cbx.yaml` | The routes and the settings | yes |
| `config/bundles.php` | The bundle's line | yes |
| `packages/cbx` | Only with the downloaded file: the two archives Composer installs from | see [Deployment](com_configbox_symfony_deployment.md#2-what-travels-with-the-code) |
| `cbx/customization` | The store's customization folder. It need not exist | yes |
| `cbx/data` | Uploads and generated files: pictures, quotes, invoices, keys | no; back it up with the database |
| `var/cbx` | CBX's cache, temporary files and logs | no |
| `public/cbx` | Links only, made by `cbx:host:link` | no |
| `public/bundles/cbx` | The bundle's five own styles and scripts, by `assets:install` | as your application does it for `public/bundles` |

Next: the one line for the scheduled work
([Deployment](com_configbox_symfony_deployment.md#6-scheduled-work)).

---

## See also

- [Platform guide](com_configbox_symfony_platform_guide.md) — the overview of CBX on Symfony
- [Configuration](com_configbox_symfony_configuration.md) — every setting and what CBX takes from the application
- [Deployment](com_configbox_symfony_deployment.md) — production, updates, scheduled work
- [Extending](com_configbox_symfony_extending.md) — how an application changes CBX
- [Troubleshooting](com_configbox_symfony_troubleshooting.md) — symptoms and what to do
- [Install CBX](../../admin-guide/getting-started/install-cbx.md) — the same installation for store admins, on every platform
- [Console commands](../../technical/com_configbox_cli_commands.md) — every `configbox:*` and `cbx:*` command
