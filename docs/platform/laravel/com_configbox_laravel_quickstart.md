# CBX on Laravel — Quickstart

> **Audience:** developers who want CBX running in a Laravel application for the first time, and AI
> agents doing the same · **Scope:** from an empty Laravel application to a shop with a back office
> you can sign in to, in the order the steps are run · **Last reviewed:** 2026-12-30
>
> **Where this fits:** the [Platform Guide](com_configbox_laravel_platform_guide.md) explains each
> step and everything after it. [Deployment](com_configbox_laravel_deployment.md) is for the
> production server.

**TL;DR** — `composer require rovexo/cbx-laravel`, run `php artisan cbx:host:install`, make the
first account with `php artisan cbx:account:create`. The shop is then at `/shop` and the back office
at `/cbx-admin`.

These are the steps the release is tested with: an untouched `laravel/laravel` application, a MySQL
database, the two packages and nothing else.

---

## 1. Before you start

| | |
|---|---|
| Laravel | 13 |
| PHP | 8.3 or later with the ionCube Loader, for the web server's PHP and the command line's |
| Database | MySQL 8 or MariaDB 10.6, or later |
| Composer | 2, with access to [Packagist](https://packagist.org/packages/rovexo/cbx-laravel) — or the release as a file, see step 3 |

The Platform Guide, [section 2](com_configbox_laravel_platform_guide.md#2-requirements), has the
whole list. CBX stops with one sentence when the ionCube Loader is missing.

## 2. A Laravel application on MySQL

Skip this step in an application you have already.

```bash
composer create-project laravel/laravel:^13.0 my-store
cd my-store
```

The new application keeps its tables in a file of SQLite. CBX needs MySQL or MariaDB and keeps its
tables in your application's database. So name it in `.env`:

```ini
APP_URL=https://your-store.example

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=my_store
DB_USERNAME=my_store
DB_PASSWORD=...
```

Then make Laravel's own tables (users, sessions, cache, jobs) there:

```bash
php artisan migrate
```

`APP_URL` has to be the address the site is opened under: CBX builds its links from it.

## 3. Install CBX

In the application's folder:

```bash
composer require rovexo/cbx-laravel --with-all-dependencies
php artisan cbx:host:install
```

- Composer installs two packages that belong together: `rovexo/cbx-laravel`, which runs CBX in your
  application, and `rovexo/cbx-lib`, which is CBX. You require the first; it brings the second in
  exactly its own version.
- `cbx:host:install` makes the folders CBX writes into, the links into `public/`, the tables for
  the staff's roles and CBX's own tables. It ends with a check of what CBX needs and says what is
  missing. Run it again at any time: it only adds what is not there.

**Without Packagist.** Where the server that runs Composer has no access to Packagist, install
from the release file instead. `cbx-laravel-<version>.zip` holds the same two packages; with the
version of your file in place of `4.2.0`:

```bash
unzip cbx-laravel-4.2.0.zip -d packages/cbx
composer config repositories.cbx artifact packages/cbx
composer require rovexo/cbx-laravel:4.2.0 --with-all-dependencies
php artisan cbx:host:install
```

Composer then installs both from the folder, without a network. The Platform Guide,
[section 3](com_configbox_laravel_platform_guide.md#3-installing), says what that means for a
deployment.

## 4. The first account

```bash
php artisan cbx:account:create you@your-store.example --first-name=Ada --administrator
```

The command asks for the password. In a script, name an environment variable that holds it
(`--password-env=NAME`); the password is never given on the command line.

## 5. Look at it

| Address | What is there |
|---|---|
| `/cbx-admin` | the back office: sign in with the account of step 4 |
| `/shop` | the shop, still without products |

Sign in and enter the licence key. The **setup assistant** takes over from there and leads through
what a store needs before it can sell. The [Admin Guide](../../admin-guide/README.md) describes it, and its
[CBX on Laravel](../../admin-guide/getting-started/platform/cbx-on-laravel.md) article shows the
sign-in page and the menu.

## 6. What comes next

| To | Read |
|---|---|
| let CBX's daily and hourly jobs run | Platform Guide, [section 10](com_configbox_laravel_platform_guide.md#10-scheduled-jobs): the application's usual cron line |
| put the shop into your own layout, or one view into a page of yours | [Extending](com_configbox_laravel_extending.md) |
| change an address, the layout, the user columns or another setting | [Configuration](com_configbox_laravel_configuration.md) |
| bring it to a production server and keep it up to date | [Deployment](com_configbox_laravel_deployment.md) |
| find out why a step did not work | [Troubleshooting](com_configbox_laravel_troubleshooting.md) |
| change what CBX shows and does | the [customization folder](../../customization/README.md), the same on every platform |
