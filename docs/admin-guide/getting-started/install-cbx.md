---
sidebar_position: 2
sidebar_label: Install CBX
description: Install CBX on Joomla, WordPress, Magento 2, Laravel or Symfony - what your server needs, where to download the package, how to install it and where the licence key goes.
---

# Install CBX

> **Audience:** whoever sets up the website · **Scope:** from the download to the first sign-in to CBX · **Last reviewed:** 2026-12-29

**What this does** — Takes you from a Joomla, WordPress, Magento 2, Laravel or Symfony site without CBX to the CBX
dashboard. On Joomla and WordPress you upload one file. On Magento 2, Laravel and Symfony a developer runs a few commands.

## Before you start

- You need an administrator account on your website. For Magento 2, Laravel and Symfony you need access to the
  command line of the server. On Laravel and Symfony the installation makes the first administrator of the back office.
- You need a CBX licence. Its key is in your account on the
  [CBX website](https://www.cbx-configurator.com), under **Licences**.
- Install CBX on a test site first if your live site is already busy. Your licence covers three test
  addresses - see [Test and development sites](../settings/your-licence-and-add-ons.md#test-and-development-sites).

## What your server needs

| | Joomla | WordPress | Magento 2 |
|---|---|---|---|
| Version of your site | Joomla 4.0 to 6.x (4.4 or later is recommended) | WordPress 6.5 to 7.x | Magento 2.4.4 or later |
| PHP | 8.1 to 8.5 | 8.1 to 8.5 | 8.1 to 8.5 |
| ionCube Loader | Version 13 or later; 14 for PHP 8.3, 15 for PHP 8.4, 15.5 for PHP 8.5 | Version 13 or later; 14 for PHP 8.3, 15 for PHP 8.4, 15.5 for PHP 8.5 | Version 13 or later; 14 for PHP 8.3, 15 for PHP 8.4, 15.5 for PHP 8.5 |
| Database | MySQL 5.7 or MariaDB 10.6, or later | MySQL 5.7 or MariaDB 10.6, or later | The one your Magento version asks for |

In an application of your own:

| | Laravel | Symfony |
|---|---|---|
| Version of your site | Laravel 13 | Symfony 7.4 or 8 |
| PHP | 8.3 to 8.5 | 8.2 to 8.5 |
| ionCube Loader | 14 for PHP 8.3, 15 for PHP 8.4, 15.5 for PHP 8.5 - for the website's PHP and for the command line's | Version 13 or later; 14 for PHP 8.3, 15 for PHP 8.4, 15.5 for PHP 8.5 - for the website's PHP and for the command line's |
| Database | MySQL 8 or MariaDB 10.6, or later | MySQL 5.7 or MariaDB 10.6, or later |

On Symfony the website's PHP has to run as PHP-FPM or as Apache's module. Servers that keep PHP running
between requests (FrankenPHP's worker mode, RoadRunner, Swoole) are not supported.

**Your website still runs Joomla 3?** Update Joomla first, then install this version of CBX. The installation stops on
Joomla 3 with a message and changes nothing, so the CBX you have keeps working until then. Try both
updates on a copy of the website first.

**Your WordPress is older than 6.5?** Update WordPress first, then install this version of CBX. WordPress refuses to
install it before that and changes nothing, so the CBX you have keeps working until then.

Joomla 5 and 6 themselves need MySQL 8.0.13 or later. Your hosting company can tell you which database your website uses.

The **ionCube Loader** is a free extension for PHP. Many hosting panels have it installed or offer it as
a switch. If you don't know whether you have it, ask your hosting company: "Is the ionCube Loader
installed for the PHP version of my website?" It can also be downloaded from
[ioncube.com](https://www.ioncube.com/loaders.php).

Your customers and your team need a browser of the last few years: Chrome or Edge from version 89, Firefox
from 108, Safari from 16.4. Older ones show the pages, but the configurator does not work in them.

On Joomla and WordPress the installation checks the version of your site, PHP and the ionCube Loader first, tells you what is
missing, and stops without changing your site. It does not check the version of the database: compare
that one with the table yourself. On Laravel, Composer refuses a version of Laravel or PHP that does not
fit, and the installation command ends with a check of the server that names what is missing. On Symfony,
Composer does the same, and the installation command ends with a check that the application gives CBX
what it needs.

## Download the package

1. Sign in to your account on the [CBX website](https://www.cbx-configurator.com) and open **Downloads**.
2. Click **Download** next to your platform. On Joomla and WordPress, keep the file as it is; do not
   unpack it. On Laravel and Symfony, a developer unpacks it as part of the installation.

For Magento 2 there is no file. The same page shows the commands instead. On Symfony the file is only
needed where the server cannot install from Packagist ([Install on Symfony](#install-on-symfony)).

## Install on Joomla

1. In the Joomla administrator go to **System → Install → Extensions**.
2. Open **Upload Package File** and choose the file you downloaded (`pkg_configbox-….zip`).
3. Wait for the message that the installation was successful.
4. Open **Components → CBX**.

If Joomla says the file is too large, ask your hosting company to raise PHP's upload limit
(`upload_max_filesize` and `post_max_size`) above the size of the file, which is about 90 MB.

**On the command line**, in the website's main folder:
`php cli/joomla.php extension:install --path=pkg_configbox-….zip`.

## Install on WordPress

1. In the WordPress admin go to **Plugins → Add New Plugin** and click **Upload Plugin**.
2. Choose the file you downloaded (`configbox-wordpress-….zip`) and click **Install Now**.
3. Click **Activate Plugin**.
4. Open **CBX** in the left menu.

If WordPress says the file is too large, ask your hosting company to raise PHP's upload limit
(`upload_max_filesize` and `post_max_size`) above the size of the file, which is about 100 MB.

If something your server needs is missing, WordPress shows what it is and the plugin stays switched off.
Correct it, then activate the plugin again.

If your permalinks were set to **Plain**, activating CBX changes them to **Post name**: the shop's
addresses need permalinks. Any other structure stays as it is.

**On the command line** (`wp plugin install configbox-wordpress-….zip --activate`), the installation is
finished by `wp configbox migrate` or by the first page anybody opens: that sets up CBX's tables, and
the account and cart pages with them. `wp configbox migrate --status` only looks and changes nothing.

## Install on Magento 2

In the root folder of the Magento installation, a developer runs:

```bash
composer require rovexo/cbx-magento:^4.0
bin/magento module:enable Rovexo_Cbx
bin/magento setup:upgrade
```

In production mode, deploy the store afterwards. The commands for that, for updates and for removing CBX are in the
[Magento 2 platform guide](../../platform/magento2/com_configbox_magento2_platform_guide.md#2-installing-and-updating).
Then open **CBX → Dashboard** in the Magento admin.

## Install on Laravel

On Laravel, CBX is two Composer packages that belong together: CBX itself and the part that runs it inside a
Laravel application. Composer fetches both; nothing has to be downloaded first. In the root folder of the
application, a developer runs:

```bash
composer require rovexo/cbx-laravel --with-all-dependencies
php artisan cbx:host:install
php artisan cbx:account:create you@your-store.example --administrator
```

- `cbx:host:install` makes the folders and database tables of CBX and ends with a check of the server. Run
  it again at any time: it only adds what is missing.
- `cbx:account:create` makes the first account for the back office and asks for its password.

**From the downloaded file instead.** Where the server cannot reach Packagist, the file from **Downloads**
(`cbx-laravel-….zip`) holds the same two packages. The first line becomes three, with the version from the
file's name:

```bash
unzip cbx-laravel-4.2.0.zip -d packages/cbx
composer config repositories.cbx artifact packages/cbx
composer require rovexo/cbx-laravel:4.2.0 --with-all-dependencies
```

The folder `packages/cbx` then has to be on every server that installs the application: CBX is installed from
it. Its files are about 75 MB, so your developer keeps them in Git LFS, or out of Git with the deployment
putting them there (the platform guide says how, and how to change to Packagist later).

Then open your website's address followed by `/cbx-admin` and sign in.
[Run CBX on a Laravel site](platform/cbx-on-laravel.md) shows the way around. Everything a developer can
set and change is in the
[Laravel platform guide](../../platform/laravel/com_configbox_laravel_platform_guide.md#3-installing).

## Install on Symfony

CBX for Symfony is two Composer packages that belong together: CBX itself and the bundle that runs it inside
a Symfony application. Both are on Packagist. In the root folder of the application, a developer runs:

```bash
composer require rovexo/cbx-symfony
```

Where the server cannot reach Packagist, the file you downloaded (`cbx-symfony-….zip`) holds the same two
packages. The developer then runs these lines instead, with the version from the file's name:

```bash
unzip cbx-symfony-4.2.0.zip -d packages/cbx
composer config repositories.cbx artifact packages/cbx
composer require rovexo/cbx-symfony:4.2.0 --with-all-dependencies
```

Then the developer adds two small files, `config/routes/cbx.yaml` and `config/packages/cbx.yaml`. Their
content is in the
[Symfony platform guide](../../platform/symfony/com_configbox_symfony_platform_guide.md#3-installing-and-updating):
the routes of CBX, your store's name, the website's languages and the layout the shop's pages use. Then:

```bash
bin/console cache:clear
bin/console cbx:host:install
bin/console cbx:account:create you@your-store.example --administrator
```

- `cbx:host:install` makes the folders and database tables of CBX and ends with a check. Run it again at
  any time: it only adds what is missing.
- `cbx:account:create` makes the first account for the back office and asks for its password.
- The folder `packages/cbx` has to be on every server that installs the application: CBX is installed from it.
  Its files are about 75 MB, so your developer keeps them in Git LFS, or out of Git with the deployment
  putting them there (the platform guide says how).
- The application needs its database address, its mail settings and the website's own address in its
  environment (`DATABASE_URL`, `MAILER_DSN`, `DEFAULT_URI`), as most Symfony applications have them.

Then open your website's address followed by `/cbx-admin` and sign in.
[Run CBX on a Symfony site](platform/cbx-on-symfony.md) shows the way around. For developers, the
same steps with every command are in the
[Symfony quick start](../../platform/symfony/com_configbox_symfony_quickstart.md), and the production
server in [Deployment on Symfony](../../platform/symfony/com_configbox_symfony_deployment.md).

## Enter your licence key

CBX asks for the licence key when you open it for the first time. Copy it from your account on the CBX
website and paste it. Then continue with [Set up the store](run-the-setup-wizard.md).

## If something goes wrong

- **"ConfigBox requires a server with ionCube loader installed"** — the loader is missing, or too old for
  your PHP version. See the table above.
- **"ConfigBox requires PHP …"** — change the PHP version in your hosting panel.
- **"ConfigBox requires the PHP extensions …"** — the message names them. Your hosting company can switch
  them on.
- **On Laravel or Symfony, Composer cannot find `rovexo/cbx-laravel` or `rovexo/cbx-symfony`** — the folder
  `packages/cbx` does not hold the two files from the download, or the version in the command is not the one
  in their names. On Symfony without the downloaded file: the server does not reach Packagist.
- **On Symfony, the back office has no colours and no layout** — run `bin/console cbx:host:install` again; it
  puts the files for the design into the public folder.
- **On Symfony in production, `/shop` or `/cbx-admin` is "not found" right after the installation** — run
  `bin/console cache:clear`: the two new files in `config/` are read only then.
- **The licence key is refused** — check that the address of this site is registered for your licence:
  [Your licence and add-ons](../settings/your-licence-and-add-ons.md).

## Where to read on

- [Build your first product](build-your-first-product.md)
- [Update CBX](update-cbx.md)
