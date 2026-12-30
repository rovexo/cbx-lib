# CBX on Symfony — Platform Guide

> **Audience:** developers and integrators who run CBX inside a Symfony application · **Scope:**
> how the Symfony edition is wired — the bundle, installing and updating, routes and addresses,
> accounts, the back office, the layout, the console, updates of the database, what CBX takes from
> the application (router, asset packages, log, cache, events, Security), and how an application
> customizes all of it · **Last reviewed:** 2026-12-30
>
> **Store admins:** the task-oriented manual is the [Admin Guide](../../admin-guide/README.md) —
> its [CBX on Symfony](../../admin-guide/getting-started/platform/cbx-on-symfony.md) article
> covers signing in, the back office and where the shop is, in plain language. This document is
> the technical counterpart.

**TL;DR** — On Symfony, CBX is the **full application**, as on Joomla and WordPress: product
lists, configurator, cart, checkout, quotes, orders, the customer's account and the back office.
It comes as two Composer packages: **`rovexo/cbx-lib`**, CBX itself, the same code on every
platform, and **`rovexo/cbx-symfony`**, a **bundle** that hosts it. The application stays what it
is: CBX gets its addresses from the router, its page from your Twig layout, its mail from your
mailer and its commands in `bin/console`; its log lines go to your logger and its events to your
event dispatcher. A Symfony application brings no accounts, no back
office and no menus, so the bundle brings accounts with roles, the staff's sign-in pages and a
frame around CBX's screens. Everything is installed and updated with Composer and one command,
`bin/console cbx:host:install`.

**This guide is the overview.** Five pages go into the detail, each for one job:

| Page | Read it to |
|---|---|
| [Quick start](com_configbox_symfony_quickstart.md) | Get from an existing Symfony application to a working shop and back office, step by step |
| [Configuration](com_configbox_symfony_configuration.md) | Look up a setting under `cbx`, an environment variable, or how CBX follows the application's routes, asset packages, cache, log, mailer, session, Security, CSRF protection, Doctrine and profiler |
| [Deployment](com_configbox_symfony_deployment.md) | Deploy to production and update: the order of commands, what to keep between releases, the web server, scheduled work, a CDN |
| [Extending](com_configbox_symfony_extending.md) | Change CBX from the application: classes behind contracts, the bundle's services, listeners for CBX's events, templates, your own users |
| [Troubleshooting](com_configbox_symfony_troubleshooting.md) | Find what a symptom means and what to do |

**The bundle also has its own documentation, in the package.** The pages in
`vendor/rovexo/cbx-symfony/docs/` are the reference and are written for developers and AI agents
alike:

| Page in `vendor/rovexo/cbx-symfony/` | What it holds |
|---|---|
| `README.md` | Installing, in one page |
| `docs/configuration.md` | Every setting under `cbx`, the routes, the layout's variables, public files, mail, scheduled work |
| `docs/accounts.md` | The bundle's accounts, your own users instead, sign-in, roles, second step and passkeys |
| `docs/back-office.md` | The frame around CBX's screens, the staff's sign-in and security pages, and how to change them |
| `docs/extending.md` | Every way to customize: the customization folder, a class of your own behind a contract, templates, services, events |
| `docs/doctrine.md` | CBX beside Doctrine: schema tools and migrations, the two connections, CBX's data in your own code |
| `docs/profiler.md` | The panel "CBX" in Symfony's profiler |
| `docs/architecture.md` | How the bundle works: layers, the start, a request's way, who answers which contract, where to look when something is wrong |
| `docs/upgrading.md` | How to update, and the register of every change an application could notice |

---

## 1. The three layers

| Layer | Where | It owns |
|---|---|---|
| **The application** | your Symfony project | The website, its layout, routes and firewalls, `DATABASE_URL`, `MAILER_DSN`, `DEFAULT_URI`, the deployment |
| **The bundle** | `vendor/rovexo/cbx-symfony`, namespace `Rovexo\CbxSymfony` | The host of CBX: routes, the turn from Symfony's request to CBX's and back, accounts and roles, the back office's frame, the staff's sign-in, console commands |
| **CBX** | `vendor/rovexo/cbx-lib`, namespace `Rovexo\CbxCore` | Everything else: catalogue, configurator, prices, cart, checkout, orders, the back office's screens, its own tables, its own session, its update scripts, the customization folder |

CBX knows no Symfony, and the bundle never changes CBX. They meet in **contracts**: interfaces in
`Rovexo\CbxCore\Framework\Platform`. CBX asks a contract ("what is this page's address?", "who is
signed in?"), and the bundle names the class that answers. That is also the main door for an
application: it can name its own class behind any contract (section 10). The contracts are
described in [`customization/com_configbox_platform_interfaces.md`](../../customization/com_configbox_platform_interfaces.md).

There is no `KenedoPlatform` class for Symfony and no platform detection: the bundle starts CBX
with its host object, and code that asks `KenedoPlatform::p()` gets answers through the same
contracts.

### What CBX takes from the application

CBX has one settings file of its own, `config/packages/cbx.yaml`. For the rest it follows what the
application already has. Each line is explained in
[Configuration](com_configbox_symfony_configuration.md):

| The application's | What CBX does with it |
|---|---|
| Router | The shop's routes are localized routes, and CBX writes every link through the router: a `prefix` or a `host` on the import is in all of them (section 5) |
| Asset packages (`framework.assets`) | The addresses of CBX's public files follow the default package, or a package named `cbx`: a CDN, a base path |
| Logger | Every line CBX logs goes to the log channel `cbx` |
| Cache pools | With `cbx.cache_pool`, CBX's cache is in a pool of the application instead of files |
| Event dispatcher | Every event of CBX is dispatched as `cbx.<name>`, for listeners of the application (section 10) |
| Mailer | Sends CBX's mails |
| Security | The password hasher for the bundle's accounts, and a firewall that knows CBX's staff (section 6) |
| CSRF protection | The forms' token is Symfony's CSRF token with the id `cbx` |
| Scheduler | A schedule named `cbx` gives the scheduled work its tick, in place of the cron line (section 9) |
| Profiler | A panel "CBX" in development |
| Doctrine | CBX's tables are kept out of Doctrine's schema tools. CBX has its own connection (section 4) |

Only the router, the event dispatcher and the mailer are required. Everything else is used where
the application has it.

## 2. Requirements

| | |
|---|---|
| PHP | 8.2 to 8.5, with **php-fpm** (or Apache's module). No long-running workers: FrankenPHP's worker mode, RoadRunner and Swoole are not supported, because CBX keeps the state of a request in memory |
| Symfony | 7.4 or 8.x: `framework-bundle`, `twig-bundle`, `mailer`, `console`, `routing`, `event-dispatcher` |
| Database | MySQL 5.7 or MariaDB 10.6, or later. PostgreSQL and SQLite are not supported; an application on one of them gives CBX a MySQL database of its own (`cbx.database_url`) |
| ionCube Loader | 13 or later; 14 for PHP 8.3, 15 for PHP 8.4, 15.5 for PHP 8.5. For the web server's PHP **and** the console's |
| PHP extensions | gd, json, mbstring, mysqli, openssl, pdo, pdo_mysql, soap, xml, zip |
| Not required | Doctrine, Symfony's Security, the Asset component, Monolog, Lock, Scheduler, Messenger, AssetMapper, Webpack Encore. CBX works with them and needs none of them |

Composer also installs `intervention/image`, `geoip2/geoip2` and `ezyang/htmlpurifier`; CBX uses
the application's copies and loads none of its own.

## 3. Installing and updating

### Install

The bundle (`rovexo/cbx-symfony`) and CBX itself (`rovexo/cbx-lib`) are on Packagist:

```bash
composer require rovexo/cbx-symfony
```

**Without Packagist** (a build without a network, an intranet), the same two packages come as one
file from your account on the CBX website, `cbx-symfony-<version>.zip`. It holds the two packages as
zips and `INSTALL.md`. Unpack it into a folder that Composer can read, outside the public folder,
and name that folder as a repository:

```bash
unzip cbx-symfony-4.2.0.zip -d packages/cbx
composer config repositories.cbx artifact packages/cbx
composer require rovexo/cbx-symfony:4.2.0 --with-all-dependencies
```

- **The order matters and is the tested one**: first `composer require`, then the two files below. The
  files name the bundle's routes and settings, so they cannot be there before the bundle is.
- The same steps with every command and its output: [Quick start](com_configbox_symfony_quickstart.md).
- **With the downloaded file, `packages/cbx` has to be there wherever `composer install` runs**:
  Composer installs CBX from it on every server, without a network. The two archives of one version
  are about 75 MB together, which is more than some Git hosts take in a plain repository. So choose one:
  - commit the folder with **Git LFS** (`git lfs track "packages/cbx/*.zip"`), or
  - keep it **out of Git** (`/packages/cbx` in `.gitignore`) and let the deployment put the archives
    there before `composer install` - from your artifact store, or by unzipping the download again;
  - a plain commit is fine where your Git host allows files of that size.

  The archives of an older version can be deleted once no deployment and no rollback needs them.

With Symfony Flex, `composer require` registers the bundle. Without Flex add one line to
`config/bundles.php`:

```php
Rovexo\CbxSymfony\CbxSymfonyBundle::class => ['all' => true],
```

Two small files. `bin/console cbx:host:install` writes them where the application has no route of
CBX yet, with every setting as a comment (`--no-config` leaves that out). In production the
application reads new files only after `cache:clear`, so the command asks to be run again after it.
To decide the settings before the first installation — above all `table_prefix`, which is hard to
change later — write them yourself:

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
```

The application's environment needs `DATABASE_URL` (MySQL or MariaDB), `MAILER_DSN` and
`DEFAULT_URI`, the website's address for everything that runs without a request (mails from the
console, the licence). Then:

```bash
bin/console cache:clear                                          # in production: the two new files are part of the cache
bin/console cbx:host:install                                     # folders, public files, tables, the check
bin/console cbx:account:create you@example.org --administrator   # the first administrator; asks for a password
```

The shop is at `/shop`, the back office at `/cbx-admin`. The first sign-in opens the setup
assistant, which asks for the licence key.

**With Symfony Flex and the bundle's recipe** (the folder `recipes/` of the downloaded file),
`composer require` also copies the two files, adds CBX's folders to `.gitignore` and runs
`cbx:host:link` after Composer installs or updates packages. Flex reads recipes from an address
that begins with `http://` or `https://` only:
[Quick start](com_configbox_symfony_quickstart.md#9-with-the-flex-recipe).

`cbx:host:install` does five things and changes nothing that is there already:

| Step | What happens |
|---|---|
| before | The two files in `config/`, where the application has no route of CBX yet |
| 1 | `cbx:host:link`: CBX's folders, and links below `public/cbx` to its scripts, styles and the public halves of the data folders |
| 2 | `assets:install`, only when the bundle's own styles are missing in `public/bundles/cbx` |
| 3 | The bundle's four tables for accounts and roles |
| 4 | `configbox:migrate`: CBX's tables. A database without CBX gets the current structure in one step |
| 5 | `configbox:platform:check`: whether the application gives CBX what it needs |

### Update

```bash
composer update rovexo/cbx-symfony rovexo/cbx-lib
bin/console assets:install
bin/console cbx:host:install
bin/console cache:clear
```

The bundle and CBX carry the same version, and the bundle requires CBX at exactly its own. So name
both packages: named alone, the bundle stays where it is, because Composer may not move CBX.

With the downloaded file, the first line is two:

```bash
unzip -o cbx-symfony-4.2.1.zip -d packages/cbx      # the new version's two zips into the same folder
composer require rovexo/cbx-symfony:4.2.1 --with-all-dependencies
```

**Read `vendor/rovexo/cbx-symfony/docs/upgrading.md` with every
update**: it lists each change an application could notice, with who is affected, what to do and
how to verify it. What changed inside CBX for a customization folder is in
[`customization/cbx_services_breaking_changes.md`](../../customization/cbx_services_breaking_changes.md).

The whole deployment — what travels with the code, what stays on the server, the web server, a
CDN — is in [Deployment](com_configbox_symfony_deployment.md).

**From the downloaded file to Packagist.** An application that was installed from the file moves
like this, at the same version or with an update:

```bash
composer config --unset repositories.cbx
composer require "rovexo/cbx-symfony:^4.2" --no-update
composer update rovexo/cbx-symfony rovexo/cbx-lib
rm -rf packages/cbx
```

Composer installs both packages again, now from Packagist, and writes the new source into
`composer.lock`. Without the `composer update` the lock file still names the zips, and the next
`composer install` on a server without `packages/cbx` fails. Nothing of the store changes: the
tables, `cbx/` and the two files in `config/` stay as they are. Then deploy as always.

**A request never updates the database.** Updates are a step of the deployment
(`cbx:host:install`, or `configbox:migrate` alone). Until they have run, CBX works on the
structure it finds. `bin/console configbox:migrate --status` only looks; after a failed script
has been corrected, `bin/console configbox:migrate:unblock` lets the rest run.

### Remove

**Back up the database and the folder `cbx/` first.** The lines below delete nothing of the store's
own - its tables, its customization folder, its invoices and pictures stay - but a backup is what
makes a removal safe to try.

```bash
rm config/routes/cbx.yaml config/packages/cbx.yaml
rm -rf var/cache
composer remove rovexo/cbx-symfony
rm -rf var/cbx public/cbx public/bundles/cbx
bin/console cache:clear
```

An application that was installed from the downloaded file also takes the repository and its folder
away: `composer config --unset repositories.cbx` and `rm -rf packages/cbx`.

**What stays, on purpose:** the folder `cbx/` (the customization folder `cbx/customization`, and
`cbx/data` with the invoices, uploads and product pictures) and the tables (CBX's are named
`<prefix>cbx_…`, the bundle's `<prefix>symfony_cbx_…`). Delete them by hand once nobody needs them;
invoices only when the store no longer has to keep them.

- **The two files of `config/` and the cache go first.** Composer clears the cache right after it has
  removed the bundle. The files would name a bundle and a setting that are gone by then, and in
  production the cache holds a list of bundles that Symfony reads before it looks at
  `config/bundles.php`: with either left in place, `composer remove` ends with an error.
- `composer remove` takes `rovexo/cbx-lib` with it and takes the bundle out of `config/bundles.php`.
- **It also takes every package that only CBX needed.** In an application that did not use Twig or
  the mailer before, `symfony/twig-bundle` and `symfony/mailer` go too, with their files in
  `config/packages/`. An application that uses them has them in its own `composer.json` and keeps them;
  if in doubt, `composer require` them yourself before you remove CBX.
- Remove what your application added for CBX as well: classes named in `cbx.services`, copies of the
  bundle's templates in `templates/bundles/CbxBundle/`, the line in the server's scheduler.
- **The last `rm` removes only what can be made again**: CBX's cache and logs (`var/cbx`), the links
  a browser fetches files through (`public/cbx`, `public/bundles/cbx`) and, with the downloaded
  file, the archives of the package (`packages/cbx`). `public/cbx` holds links into `cbx/data` and `cbx/customization`; removing it
  removes the links, not the files they lead to. Write the path without a slash at its end.

## 4. Where things are

| What | Default | Setting |
|---|---|---|
| CBX itself | `vendor/rovexo/cbx-lib` | `cbx.component_dir` |
| The customization folder | `cbx/customization` | `cbx.customization_dir` |
| Uploads and generated files (invoices, product pictures) | `cbx/data` | `cbx.data_dir` |
| Cache, temporary files, CBX's logs | `var/cbx` | `cbx.work_dir` |
| What a browser may fetch | `public/cbx`, as links | `cbx.public_dir`, `cbx.public_path` |
| The bundle's own styles and scripts | `public/bundles/cbx` | by `assets:install` |

- **Back up** the database and `cbx/data` together. Keep `cbx/customization` in your repository.
- **The private halves of the data folders are never linked into `public/`.** Invoices, credit
  notes and the store's own files cannot be fetched by address on any web server, without a rule
  of the web server. The page "Protect the private folders" of the Admin Guide does not apply.
- **Tables are `utf8mb4` with `utf8mb4_unicode_ci`.** A table of your own must never be named
  `<prefix>cbx_…`, `<prefix>configbox_…` or `<prefix>cbcheckout_…`: CBX takes these families for
  its own, and a first install into a database that has one runs every old update script instead
  of the current structure.
- **CBX opens its own database connection.** Doctrine, where the application has it, has another
  one: they are two connections, also when both lead to the same database. CBX does not see what
  the application has not committed, and a transaction of Doctrine does not cover what CBX writes.
  An encrypted connection is set with `cbx.database_tls`, or with `ssl_ca`, `ssl_cert`, `ssl_key`
  and `ssl_verify` in the address. A connection that is verified against a certificate is not
  checked yet ([Configuration](com_configbox_symfony_configuration.md#3-the-database)).
- **Doctrine leaves CBX's tables alone.** The bundle hides them from Doctrine's schema tools, so
  `doctrine:schema:update` and `doctrine:migrations:diff` list your tables only. CBX keeps its
  data in its own models; your code reads and writes it through them, and an entity of yours that
  belongs to a product or an order keeps its number in a plain column. `doctrine:schema:drop
  --full-database` and `doctrine:database:drop` still take everything. All of it: `docs/doctrine.md`.
- **Logs.** Every line CBX logs goes to the application's logger under the channel `cbx`, with
  the level that fits CBX's own channel; the bundle's own lines go there too. CBX's own log files
  are in `var/cbx/logs/configbox/`, as on every platform; `cbx.log_files: false` switches them off
  on a server without a disk that lasts.
- **The cache.** CBX keeps its cache in files below `var/cbx/cache`. With several web servers,
  name a cache pool of the application: `cbx.cache_pool`, which needs `symfony/lock`.
- **Public files follow `framework.assets`.** With Symfony's Asset component, the addresses of
  CBX's files and of the bundle's own are where the default asset package says, or a package named
  `cbx`: a CDN, a base path. A shop behind a real CDN is not checked yet
  ([Deployment](com_configbox_symfony_deployment.md#9-a-cdn)).

## 5. Routes and addresses

The bundle's routes file has one route per area, not one per page: CBX finds the page or the task
itself.

| Area | Address | Setting |
|---|---|---|
| The storefront | `/shop`, `/shop/{words}` | `cbx.storefront_path` |
| The same in another language | `/de/shop`, `/de/shop/{words}` | the locale of every language but the first, or `cbx.storefront_paths` for an address of your choice (`de: /de/laden`) |
| The endpoints for scripts, the API and AI agents | `/cbx-api/...` | fixed |
| The documents at the website's root | `/llms.txt`, `/.well-known/...` | fixed |
| The staff's sign-in and security pages | `/cbx-admin/sign-in`, `/cbx-admin/security` | below `cbx.back_office_path` |
| The back office | `/cbx-admin` | `cbx.back_office_path` |

- **Addresses made of words** are on by default (`cbx.readable_addresses`): a product is at
  `/shop/belt-conveyor`, its second page at `/shop/belt-conveyor/dimensions`, the checkout at
  `/shop/checkout`, in German at `/de/shop/kasse`. The words come from CBX (the titles of lists,
  products and pages, per language). A page asked by its plain address
  (`/shop?view=product&prod_id=16`) is sent on with 301. There is nothing to switch on in the web
  server beyond what every Symfony application needs.
- **The shop's routes are localized routes**, as Symfony has them for your own pages: `cbx_page`,
  `cbx_page_by_path` and `cbx_endpoint` have one name and an address per language. So
  `path('cbx_page', {_locale: 'de'})` and a language switch with `app.current_route` work on CBX's
  pages.
- **CBX writes every link through Symfony's router**: links on its pages, in its mails and in what
  its scripts call. A `prefix` or a `host` on the import of the bundle's routes is in all of them.
- **In your own templates** use the router for the areas (`path('cbx_page')`) and CBX's link
  service for a record's page; see "Addresses made of words" in `docs/extending.md`.
- The route names, and what is fixed:
  [Configuration](com_configbox_symfony_configuration.md#6-routes-and-addresses).
- **Old links** of CBX 3 to a product list (`?view=productlisting&listing_id=4`) are sent on to
  today's address.
- **A page that is not there or not allowed** (404, 410, 403 from CBX) is shown in your layout
  by the bundle's template `unavailable.html.twig`, with the right status. Everything else is an
  `HttpException` for the application's own error pages.
- **Payment providers send their messages to `/cbx-api/commerce2payment/webhook`** (with
  `?provider_key=<provider>` where the provider's settings screen shows it so). It is the address
  CBX gives a provider with each payment and the one to enter in a provider's dashboard; it has no
  language in it and never leads into the back office. It has to answer from the internet for POST
  without a session: keep `/cbx-api/*` out of a firewall's or a maintenance page's way.
- **The API, MCP and the agent endpoints** are the same as on every platform, below `/cbx-api`:
  `/cbx-api/v1/...`, `/cbx-api/mcp`, `/cbx-api/acp/...`, `/cbx-api/ucp/...`. Reference:
  [`technical/com_configbox_http_api.md`](../../technical/com_configbox_http_api.md).

## 6. Accounts, sign-in and roles

A Symfony application has no accounts of its own kind that CBX could rely on, so the bundle
brings them.

- **The bundle's accounts** are in four tables (`<prefix>symfony_cbx_accounts`, `_roles`,
  `_account_roles`, `_session_ends`). One account serves the shop and, with a role for it, the
  back office.
- **Customers** sign in and register on CBX's own pages in the shop.
- **Staff** sign in at `/cbx-admin/sign-in`. The page has the password, a second step
  (authenticator app, backup codes), passkeys, and "I have none of these any more". Each person
  looks after their own at `/cbx-admin/security`.
- **Roles** are for the back office or for the website and hold CBX's permissions. They are
  edited in CBX's own screen **Permissions**. An **administrator** is a mark on the account, given
  on the console only.
- **The console** makes and changes accounts:

  ```bash
  bin/console cbx:account:create anna.berger@example.org --first-name=Anna --last-name=Berger --role="CBX Back Office"
  bin/console cbx:signin:reset anna.berger@example.org      # when no colleague can reset a sign-in
  ```

- **An application with users of its own** keeps them: it names its own classes behind the
  contracts `HostUsers`, `BackOfficeUsers` and `StaffRights`, or lets its Security user implement
  the bundle's `CbxAccount`. A firewall of your own can sign the bundle's accounts in through
  the provider `cbx.security.user_provider`. Both ways are in `docs/accounts.md`.
- **Symfony's Security is not required.** The bundle checks who is signed in itself, and CBX
  checks every screen and task by its own permissions. Protecting `/cbx-admin` further, by a
  firewall or by address, is the application's choice.
- **An application with Security can know CBX's staff.** Add the bundle's authenticator
  (`cbx.security.account_authenticator`) to a firewall: whoever signed in on CBX's pages is then
  the firewall's user, with the roles `ROLE_CBX_STAFF` and `ROLE_CBX_ADMINISTRATOR` for your own
  access rules. CBX's sign-in decides: a sign-out there ends it for the firewall too, and a
  logout at the firewall ends it on CBX's pages.
- **Passwords follow Symfony's password hasher** where the application names one for the class
  `Rovexo\CbxSymfony\Security\AccountUser` (`security.password_hashers`). Without Security, or
  without a hasher for that class, they are hashed with PHP's `password_hash()`. `auto` and PHP's
  default read each other's hashes.
- **The forms' token is Symfony's CSRF token with the id `cbx`** where the application has
  Symfony's CSRF protection; without it, a random value in the session. The bundle's forms post it
  as `_token`, CBX's forms as `_csrf_token`.
- The YAML for each of these:
  [Configuration](com_configbox_symfony_configuration.md#14-security-firewall-user-provider-password-hasher).

## 7. The back office

CBX's screens are the same as on every platform. Around them the bundle draws a **frame**: a
side bar with the store's name, CBX's logo and CBX's menu, and a top bar with the way to the shop
and the person's menu (Sign-in security, Sign out). It is plain Twig and one stylesheet, with
`--cbx-host-*` custom properties for light and dark, no build step and no JavaScript library.

- `cbx.back_office_frame: false` leaves the frame out: CBX shows its menu in its own column, and
  a thin bar says who is signed in. For an application with a back office of its own, set
  `cbx.back_office_layout` to its layout.
- The on-screen **Help** of the back office is the Admin Guide that ships in `rovexo/cbx-lib`; its
  pictures are served through the link `public/cbx/docs/admin-guide`.
- Reference: `docs/back-office.md`.

## 8. The page around CBX

CBX's pages extend the layout you name in `cbx.layout`. It needs the blocks `title`,
`stylesheets` and `body`, as the `base.html.twig` of a new application has them. CBX's styles and
scripts, its meta tags and the canonical address are printed into these blocks by the bundle's
`page.html.twig`.

- **Scripts are ES modules with an import map of CBX's own.** There is no bundler and nothing to
  build. An application with AssetMapper has an import map of its own; the two are not merged,
  so keep AssetMapper's `importmap()` out of the layout CBX's pages use, or give those pages a
  layout of their own.
- **Styles** use classes and `--cb-*` tokens with low specificity; your own stylesheet, or
  `custom.css` of the customization folder, wins.
- **The currency choice** is handed to the layout as `cbx_currencies`, to print where you like.
- **A breadcrumb in your layout**: with `cbx.layout_breadcrumb: true` a product list, a product and
  the legal pages hand their step to the layout as `cbx_breadcrumb` (a list of `title` and `url`)
  and draw no trail of their own; put your own beginning (the home page, the shop) in front.
  Without the setting CBX's pages draw their own, as before.
- **A view of CBX in a page of your own** (a product list on the home page): `docs/extending.md`,
  "A view of CBX in your own page".
- **Search:** the bundle has no search page. The service `Search\CatalogSearch` gives your own
  search page CBX's products.

## 9. The console and scheduled work

CBX's commands are in `bin/console`, under the same names as on Joomla: `configbox:migrate`,
`configbox:cache:clear`, `configbox:charset`, `configbox:config:get`, `configbox:custom` (the
store's own commands from the customization folder,
[`customization/com_configbox_custom_cli_commands.md`](../../customization/com_configbox_custom_cli_commands.md))
and the rest; `bin/console list configbox` and `bin/console list cbx` show them. Full reference:
[`technical/com_configbox_cli_commands.md`](../../technical/com_configbox_cli_commands.md).

- **The bundle's own:** `cbx:host:install`, `cbx:host:link`, `cbx:account:create`,
  `cbx:scheduled:run`, and `cbx:signin:reset` for a member of staff who lost every way of the
  second step (section 6).
- **Scheduled work** is one line in the server's scheduler, every minute. It runs what is due
  and keeps a second run out:

  ```
  * * * * * cd /var/www/your-site && php bin/console cbx:scheduled:run --quiet
  ```

- **Or Symfony's Scheduler.** With `symfony/scheduler`, `symfony/messenger` and `symfony/process`
  the bundle has a schedule named `cbx` that sends the same tick every minute. Start a worker for
  it: `bin/console messenger:consume scheduler_cbx`. Several workers with a shared lock store are
  not checked yet. Both ways: [Deployment](com_configbox_symfony_deployment.md#6-scheduled-work).

- **The website's address on the console.** A command has no request. Links in mails and
  documents use `DEFAULT_URI`; every command also takes `--live-site=https://www.example.org`
  for one run.
- **The licence counts addresses.** A website that answers under two names sets
  `cbx.installation_url` to the one that counts.
- **Symfony's `cache:clear` empties CBX's caches too**, not the other way round:
  `bin/console configbox:cache:clear` empties CBX's alone and leaves Symfony's as they are.

## 10. Customizing

Everything the general customization guides describe works on Symfony unchanged: the
**customization folder** (`cbx/customization`) with template overrides, own fields, own classes
under `CbxCustom\`, observers, texts in `overrides.ini`, `custom.css` and own scripts. Start at
[`customization/README.md`](../../customization/README.md).

On top of that, the Symfony application has doors of its own. All of them are in
[Extending](com_configbox_symfony_extending.md), with the bundle's service ids, and in the
package's `docs/extending.md`:

| You want to change | Door |
|---|---|
| What CBX is told about the website: addresses, languages, who is signed in, mail, paths | A class of your own behind a contract: the application names it in `cbx.services`, or the store puts it into the customization folder under `CbxCustom\Framework\Platform\`, which comes first. Extend the bundle's class and change one method; no class is `final`, no member `private`. A service definition or decoration in Symfony's container does not reach these classes: CBX makes them |
| The page around CBX | Your layout (`cbx.layout`, `cbx.back_office_layout`) |
| The bundle's own pages and parts: the frame, the staff's sign-in, the security page, the page for 404 | A copy of the template in `templates/bundles/CbxBundle/`. The frame is in parts (`_frame_sidebar`, `_frame_topbar`, `_frame_logo`), so one part can be replaced alone |
| The look of the back office's frame | `--cbx-host-*` custom properties in a stylesheet of your own |
| The bundle's texts | They are CBX's texts: `overrides.ini` in the customization folder |
| The bundle's controllers, listeners, commands | Services of Symfony's container with ids that begin with `cbx.`: a class of yours extends the bundle's and decorates the id in your `services.yaml` |
| A service of your application inside a class behind a contract, or in an observer | `cbx.application_services` lists the ids; the class asks `SymfonyServices` for them |
| A step inside CBX (before an order is stored, before a page is rendered), for the store | CBX's observer events, in the customization folder |
| The same step, from the application's own code | A listener at Symfony's event dispatcher. Every event of CBX is dispatched there as `cbx.<name>` (`cbx.onConfigBoxSetStatus`), after CBX's observers, with a `Rovexo\CbxSymfony\Event\CbxEvent`. `bin/console debug:event-dispatcher cbx.onConfigBoxSetStatus` shows who listens. The bundle has no event of its own beside these |

What is not open yet is listed at the end of `docs/extending.md`.

## 11. Multilingual

- `cbx.languages` maps the application's locales to CBX's language tags (`en: en-GB`,
  `de: de-DE`). The first is the main language and has no code in its address; every other one
  has its locale in front (`/de/shop`).
- CBX's interface texts exist in 20 languages; the store's own texts (product titles, questions,
  answers) are translated in the back office, one field per language.
- The back office has one address and speaks the language of the account that is signed in.
- The console and everything without a request speak the main language.
- A language switcher belongs to the application's layout: link to the same route with the other
  locale, `path(app.current_route, app.current_route_parameters|merge({_locale: 'de'}))`. CBX
  sends the visitor on to that language's words.
- The shop's address in one language can be set as a whole: `cbx.storefront_paths`.
- A page of the shop without a language in its address has the shop's main language as its locale,
  also where `framework.default_locale` names another. Set the two to the same language;
  `cbx:host:install` says so when they differ.

## 12. Gotchas

- **php-fpm only.** A long-running worker keeps CBX's state of one request for the next.
- **In production, new or changed files in `config/` need `cache:clear`**, also the two files of
  the installation. In a script, `rm -rf var/cache/prod` first: Symfony leaves a cache alone that
  was made in the same second.
- **After `cache:clear` in production, PHP may answer from the old files for a moment.** PHP's opcache
  looks at a file again only every `opcache.revalidate_freq` seconds (2 by default), and never where
  `opcache.validate_timestamps` is off, as many production servers have it. Reload PHP-FPM after a
  deployment, an update of CBX or a changed template, as for every Symfony application.
- **`cache:clear` empties CBX's own caches too.** The first requests after it fill them again.
  Where there is no database yet (the build of an image), that part is left out and the command
  still succeeds.
- **Behind a proxy or a load balancer, set `framework.trusted_proxies`.** CBX takes the visitor's
  address from Symfony's request. Without the setting every visitor has the proxy's address: the
  country is the proxy's, and the limit on sign-in tries counts everybody together.
- **Run `cbx:host:install` with every deployment.** It is safe to repeat, and it is what brings
  the database up to date.
- **ionCube for the console too.** `php -v` on the server has to name the loader, or
  `bin/console` fails where the website works.
- **Do not encrypt or sign CBX's cookies** in a listener of your own: CBX sets and reads them
  itself.
- **Changing `APP_SECRET`** makes every credential CBX stores unreadable, not only one kind: the
  keys and passwords of the payment methods, the secrets of webhooks, of PunchOut and of the
  Google connection, and the secrets of authenticator apps. They are encrypted with a key made from
  `kernel.secret`. `bin/console configbox:secrets:rotate` encrypts them again with the new value;
  it needs the old one. Sign-in backup codes cannot be carried over, passkeys go on working. The
  steps: [Deployment](com_configbox_symfony_deployment.md#a-new-app_secret).
- **A migration of your own that adds a column to one of CBX's tables** past CBX's database
  class: run `bin/console configbox:cache:clear` afterwards, or CBX goes on with the structure
  it knew.
- **Payment providers that send messages** (webhooks) need the website to be reachable from the
  internet under the address CBX names in the payment method's form.
- **After a change of `framework.assets`, empty CBX's cache** (`bin/console configbox:cache:clear`):
  it keeps products with the addresses of their pictures.
- **In development, look at the profiler.** Where the application has Symfony's profiler, a panel
  "CBX" shows what CBX did in a request: the page asked for, the events, the number of statements,
  the log lines, the set-up. CBX's statements are not in Doctrine's panel.
- **Not checked yet:** a shop behind a real CDN, several scheduler workers with a shared lock
  store, a database connection verified against a certificate, the token `cbx` as a stateless
  token id. Worker runtimes are not supported.

More symptoms, each with what it means and what to do:
[Troubleshooting](com_configbox_symfony_troubleshooting.md).

---

## See also

- [Quick start](com_configbox_symfony_quickstart.md) — the installation, step by step
- [Configuration](com_configbox_symfony_configuration.md) — every setting, and what CBX takes from the application
- [Deployment](com_configbox_symfony_deployment.md) — production, updates, scheduled work, a CDN
- [Extending](com_configbox_symfony_extending.md) — classes behind contracts, services, listeners, templates
- [Troubleshooting](com_configbox_symfony_troubleshooting.md) — symptoms and what to do
- [CBX on Symfony](../../admin-guide/getting-started/platform/cbx-on-symfony.md) — the same for store admins
- [Customization](../../customization/README.md) · [Platform interfaces](../../customization/com_configbox_platform_interfaces.md) · [Events and observers](../../customization/com_configbox_events_and_observers.md)
- [Console commands](../../technical/com_configbox_cli_commands.md)
