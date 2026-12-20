---
sidebar_position: 2
sidebar_label: Install CBX
description: Install CBX on Joomla, WordPress or Magento 2 - what your server needs, where to download the package, how to install it and where the licence key goes.
---

# Install CBX

> **Audience:** whoever sets up the website · **Scope:** from the download to the first sign-in to CBX · **Last reviewed:** 2026-12-19

**What this does** — Takes you from a Joomla, WordPress or Magento 2 site without CBX to the CBX
dashboard. On Joomla and WordPress you upload one file. On Magento 2 a developer runs three commands.

## Before you start

- You need an administrator account on your website. For Magento 2 you need access to the command line
  of the server.
- You need a CBX licence. Its key is in your account on the
  [CBX website](https://www.cbx-configurator.com), under **Licences**.
- Install CBX on a test site first if your live site is already busy. Your licence covers three test
  addresses - see [Test and development sites](../settings/your-licence-and-add-ons.md#test-and-development-sites).

## What your server needs

| | Joomla | WordPress | Magento 2 |
|---|---|---|---|
| Version of your site | Joomla 3.0 to 6.x | WordPress 5.0 to 7.x | Magento 2.4.4 or later |
| PHP | 8.1 to 8.5 | 8.1 to 8.5 | 8.1 to 8.5 |
| ionCube Loader | Version 13 or later; 14 for PHP 8.3, 15 for PHP 8.4, 15.5 for PHP 8.5 | Version 13 or later; 14 for PHP 8.3, 15 for PHP 8.4, 15.5 for PHP 8.5 | Version 13 or later; 14 for PHP 8.3, 15 for PHP 8.4, 15.5 for PHP 8.5 |
| Database | MySQL | MySQL | MySQL |

The **ionCube Loader** is a free extension for PHP. Many hosting panels have it installed or offer it as
a switch. If you don't know whether you have it, ask your hosting company: "Is the ionCube Loader
installed for the PHP version of my website?" It can also be downloaded from
[ioncube.com](https://www.ioncube.com/loaders.php).

You can't break anything by trying: on Joomla and WordPress the installation checks all of this first,
tells you what is missing, and stops without changing your site.

## Download the package

1. Sign in to your account on the [CBX website](https://www.cbx-configurator.com) and open **Downloads**.
2. Click **Download** next to your platform. Keep the file as it is; do not unpack it.

For Magento 2 there is no file. The same page shows the commands instead.

## Install on Joomla

1. In the Joomla administrator go to **System → Install → Extensions**.
2. Open **Upload Package File** and choose the file you downloaded (`pkg_configbox-….zip`).
3. Wait for the message that the installation was successful.
4. Open **Components → CBX**.

If Joomla says the file is too large, ask your hosting company to raise PHP's upload limit
(`upload_max_filesize` and `post_max_size`) above the size of the file, which is about 90 MB.

## Install on WordPress

1. In the WordPress admin go to **Plugins → Add New Plugin** and click **Upload Plugin**.
2. Choose the file you downloaded (`configbox-wordpress-….zip`) and click **Install Now**.
3. Click **Activate Plugin**.
4. Open **CBX** in the left menu.

If WordPress says the file is too large, ask your hosting company to raise PHP's upload limit
(`upload_max_filesize` and `post_max_size`) above the size of the file, which is about 100 MB.

If something your server needs is missing, WordPress shows what it is and the plugin stays switched off.
Correct it, then activate the plugin again.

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

## Enter your licence key

CBX asks for the licence key when you open it for the first time. Copy it from your account on the CBX
website and paste it. Then continue with [Set up the store](run-the-setup-wizard.md).

## If something goes wrong

- **"ConfigBox requires a server with ionCube loader installed"** — the loader is missing, or too old for
  your PHP version. See the table above.
- **"ConfigBox requires PHP …"** — change the PHP version in your hosting panel.
- **"ConfigBox requires the PHP extensions …"** — the message names them. Your hosting company can switch
  them on.
- **The licence key is refused** — check that the address of this site is registered for your licence:
  [Your licence and add-ons](../settings/your-licence-and-add-ons.md).

## Where to read on

- [Build your first product](build-your-first-product.md)
- [Update CBX](update-cbx.md)
