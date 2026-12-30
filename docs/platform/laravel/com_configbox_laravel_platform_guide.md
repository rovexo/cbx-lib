# CBX on Laravel — Platform Guide

> **Audience:** developers who run CBX inside a Laravel application, and AI agents working on one ·
> **Scope:** how the Laravel edition is wired — the two packages, installation and updates, addresses,
> customers and staff, the back office, languages, the scheduler, and every way to change it ·
> **Last reviewed:** 2026-12-30
>
> **Store admins:** the task-oriented manual is the [Admin Guide](../../admin-guide/README.md) —
> its [CBX on Laravel](../../admin-guide/getting-started/platform/cbx-on-laravel.md) article
> covers signing in, the menu and the people of the back office in plain language. This document is
> the technical counterpart.
>
> **More pages:** [Quickstart](com_configbox_laravel_quickstart.md) (the first installation, step
> by step) · [Configuration](com_configbox_laravel_configuration.md) (every setting of
> `config/cbx.php`) · [Extending](com_configbox_laravel_extending.md) (layouts, views in your own
> pages, services, events, commands) · [Deployment](com_configbox_laravel_deployment.md) (the
> production server, updates, backup) · [Troubleshooting](com_configbox_laravel_troubleshooting.md)
> (messages and what to do)

**TL;DR** — On Laravel, CBX is the **full application**, as on Joomla and WordPress: product
lists, configurator, cart, checkout, orders, customer and partner area, back office. It arrives as
**two Composer packages**: `rovexo/cbx-lib` is CBX itself (the same component every platform
runs), `rovexo/cbx-laravel` is the **host package** that tells CBX where things are in your
application and hands CBX's answers to Laravel. Your application keeps its own users, mailer,
session, layout and scheduler; CBX uses them. The shop is at `/shop`, the back office at
`/cbx-admin`, the endpoints at `/cbx-api/…`. A store is changed in its **customization folder**
(`cbx/customization/`), exactly as on every other platform, and the host package's own views and
settings are open to the usual Laravel means (published views, `config/cbx.php`).

---

## 1. The two layers

| Layer | Package | Where it is installed | What it is |
|---|---|---|---|
| **CBX** | `rovexo/cbx-lib` | `vendor/rovexo/cbx-lib` | The component: models, views, the engine, the back office's screens, the documentation you are reading. Identical on every platform. |
| **The host** | `rovexo/cbx-laravel` | `vendor/rovexo/cbx-laravel` | Namespace `Rovexo\CbxLaravel\`: a service provider, routes, controllers, the classes that answer CBX's platform contracts, the back office's frame, artisan commands. |

CBX never calls Laravel directly. It asks its host through the interfaces of
`Rovexo\CbxCore\Framework\Platform` (the *contracts*): where the folders are, who is signed in, how
a mail is sent, which languages the site has. The host package answers each of them with a class
of its own (section 13). `php artisan configbox:platform:check` holds the host against the
contracts and names what is missing.

Three folders belong to a store, all outside `vendor/`:

| Folder | What | In version control? |
|---|---|---|
| `cbx/customization/` | the store's customization folder: templates, texts, styles, scripts, classes under `CbxCustom\` | yes |
| `storage/cbx/` | cache, temporary files, logs, and the data of the store and of its customers (pictures, invoices, settings files) | no — back it up with the database |
| `public/cbx/` | links only: the component's `assets`, the public halves of the data folders, `customization/assets`, the host's own styles and scripts (`host/`), the pictures of the on-screen help | no — `cbx:host:install` makes them |

Private data, settings, cache and logs are never below `public/`. That is why the admin guide's
article "Protect the private folders" has nothing to do on Laravel.

## 2. Requirements

| | |
|---|---|
| Laravel | 13 |
| PHP | 8.3 or later, served by php-fpm (no Octane) |
| ionCube Loader | 14 for PHP 8.3, 15 for PHP 8.4, 15.5 for PHP 8.5 — for the web server's PHP **and** the command line's |
| Database | MySQL 8 or MariaDB 10.6, or later. No other database |
| Files | a local disk for `storage/cbx` |
| Composer packages | `spatie/laravel-permission` 6 or 7 (the staff's roles), `intervention/image`, `geoip2/geoip2`, `ezyang/htmlpurifier` — all required by the host package, nothing to add by hand |

## 3. Installing

CBX for Laravel is two Composer packages on [Packagist](https://packagist.org/packages/rovexo/cbx-laravel):
`rovexo/cbx-laravel`, the host package, and `rovexo/cbx-lib`, the component. You require the first; it
requires the second in exactly its own version. In the application's folder:

```bash
composer require rovexo/cbx-laravel --with-all-dependencies
php artisan cbx:host:install
php artisan cbx:account:create you@your-store.example --first-name=Ada --administrator
```

- **Composer writes `"rovexo/cbx-laravel": "^4.2"` into `composer.json`** (the version it found, with a
  caret) and the exact versions of both packages into `composer.lock`. `composer install` on another
  server installs what the lock file says.
- **`cbx:host:install`** makes the folders of section 1, the links into `public/`, the tables of
  `spatie/laravel-permission` when they are missing (it publishes that library's migration and runs
  your migrations; `--no-accounts` leaves it to you), and then CBX's own tables
  (`--no-migrate` leaves that out). It ends with the platform check. Run it again at any time: it
  only adds what is missing.
- **`cbx:account:create`** makes the first account of the back office. It asks for the password,
  or reads it from an environment variable (`--password-env=NAME`), never from the command line.
- Then open `/cbx-admin`, sign in, and enter the licence key. The setup assistant takes over from
  there.

Add the application's usual cron line if it has none yet (section 10), and publish the settings
file when you want to change one of them: `php artisan vendor:publish --tag=cbx-config`.

### Without Packagist: the release file

Where the server that runs Composer has no access to Packagist, or you want the packages in your own
hands, install from the release file. `cbx-laravel-<version>.zip` is a **Composer artifact
repository**: it holds `rovexo-cbx-lib-<version>.zip` and `rovexo-cbx-laravel-<version>.zip`, the same
two packages as on Packagist.

```bash
unzip cbx-laravel-4.2.0.zip -d packages/cbx
composer config repositories.cbx artifact packages/cbx
composer require rovexo/cbx-laravel:4.2.0 --with-all-dependencies
php artisan cbx:host:install
php artisan cbx:account:create you@your-store.example --first-name=Ada --administrator
```

- **`packages/cbx` has to be there wherever `composer install` runs**: Composer installs CBX from it on every
  server, without a network. The two archives of one version are about 75 MB together, which is more than
  some Git hosts take in a plain repository. So choose one:
  - commit the folder with **Git LFS** (`git lfs track "packages/cbx/*.zip"`), or
  - keep it **out of Git** (`/packages/cbx` in `.gitignore`) and let the deployment put the archives there
    before `composer install` - from your artifact store, or by unzipping the download again;
  - a plain commit is fine where your Git host allows files of that size.

### From the release file to Packagist

A store that was installed from the release file takes the packages from Packagist from then on with:

```bash
composer config --unset repositories.cbx
composer update rovexo/cbx-laravel rovexo/cbx-lib --with-all-dependencies
php artisan cbx:host:install
rm -r packages/cbx
```

Composer installs both packages anew, also where the version stays the same (it says
`Upgrading … (4.2.0 => 4.2.0)`), and `composer.lock` no longer names `packages/cbx`. Commit
`composer.json` and `composer.lock`; deployments need the folder no more. Nothing changes in the
database or in `storage/cbx`.

**From source** (a development site with the component as a checkout or a path repository): the
checkout has no minified scripts and styles. Run `php artisan configbox:config:set use_minified_js 0`
and `… use_minified_css 0`; the platform check says so when it finds them missing.

## 4. Updating

```bash
php artisan down
composer update rovexo/cbx-laravel rovexo/cbx-lib --with-all-dependencies
php artisan cbx:host:install
php artisan view:clear
php artisan up
```

With the release file, the second line is two: `unzip -o cbx-laravel-4.2.1.zip -d packages/cbx` and
`composer require rovexo/cbx-laravel:4.2.1 --with-all-dependencies`.

- **Both packages move together.** The host package requires exactly the component's version it
  was built with, so Composer never installs one half new and the other old. Name both in
  `composer update`; `--with-all-dependencies` lets Composer move what they need along.
- **Which version you get** is what `composer.json` allows: `^4.2` takes every 4.x release. Write an
  exact version there (`composer require rovexo/cbx-laravel:4.2.1 --with-all-dependencies`) when a
  deployment must not move by itself. The notes of each release are in the package's `CHANGELOG.md`
  and on its [releases page](https://github.com/rovexo/cbx-laravel/releases). Should a checkout mix them anyway,
  CBX refuses to start with a sentence that says which to install, before it touches the database.
- **The database is brought up to date by a command, never by a page view.** `cbx:host:install`
  runs CBX's update scripts (it is `php artisan configbox:migrate` plus the links and folders a
  new version may need). `php artisan configbox:migrate --status` only looks.
  - A page, a job of the scheduler and a command of your application that uses CBX leave a waiting
    update alone.
  - One of CBX's own commands (`php artisan configbox:…`) applies a waiting update when it
    starts, unless it is one that only looks. So run `cbx:host:install` or `migrate` before any
    other command of CBX in a deployment.
- **A deployment that runs `php artisan migrate` needs no line more:** at its end `migrate` runs
  `cbx:host:install` in a process of its own, also when your application had no migration to
  run. The line above is then done a second time and finds nothing to do.
  - An update of CBX that fails makes `migrate` fail, so the deployment stops there.
  - It does not run before CBX was set up once: on a first deployment `migrate` only names the
    command, and `php artisan cbx:host:install` of section 3 is yours to run.
  - It does not run for `--pretend`, for a rollback (CBX's updates have no way back), for
    `--database=` with another connection than your application's, or in a test run
    (`CBX_UPDATES_IN_TESTS=true` switches it on there).
  - `CBX_UPDATES_WITH_MIGRATE=false` switches it off; then `php artisan cbx:host:install` is a
    step of your deployment after `php artisan migrate`.
  - Never run `php artisan migrate --database=` with the connection that `connection` names
    (`config/cbx.php`) when it has a table prefix of its own: Laravel would make your
    application's tables a second time under that prefix.
- **Maintenance mode** keeps visitors out while new files would work with the old database.
- A failed update script stops the later ones; `configbox:migrate` says which, and
  `configbox:migrate:unblock` lets the updates go on after the cause is corrected (the component's
  `technical/com_configbox_cli_commands.md`).
- **Never copy older files over newer ones**, and never install an older package over a newer
  database: an older CBX runs every newer update script it finds. The way back is the backup of the
  database and of `storage/cbx`.
- With the release file: older versions' archives may stay in `packages/cbx`; Composer picks by
  version. Delete them once no deployment and no rollback needs that version any more.

**What an update changes for your own code** is in the component's
[Breaking changes](../../customization/cbx_services_breaking_changes.md) and
[Upgrading a customization](../../customization/cbx_upgrade_to_services.md): both apply to a
store on Laravel word for word, because the customization folder is the component's affair, not the
host's. Changes of the host package itself (a view's variables, a setting's name, a class a store
may have extended) are listed per release in the host package's `CHANGELOG.md`.

## 5. Addresses

| Address | What |
|---|---|
| `/shop`, `/shop/cart`, `/shop/belt-conveyor/dimensions` | the storefront, in the layout `cbx::layout` or your own. `/shop` alone is the store's main product list. A page without words of its own, a task and a form keep the plain address `/shop?view=…` |
| `/cbx-admin` | the back office, for staff only: its screens (`/cbx-admin?controller=adminproducts`) and what their scripts ask. `/cbx-admin/sign-in` is the staff's sign-in page, `/cbx-admin/security` their own page for password, authenticator app, backup codes and passkeys |
| `/cbx-api/…` | endpoints: the pages' XHR, the HTTP API (`/cbx-api/v1/…`), MCP, payment notifications, PunchOut |
| `/llms.txt`, `/.well-known/…` | what machines read before they connect (MCP, agent commerce, OAuth) |

- The shop's path is `routes.storefront` in `config/cbx.php`, the back office's
  `routes.back_office`. The endpoints' paths are the same on every platform and fixed.
- The routes run in the middleware group `web` (`routes.middleware`), **without Laravel's own form
  token**: CBX checks a token of its own on every request that writes.
- **Readable addresses.** The component writes and reads them
  (`Rovexo\CbxCore\Framework\Http\PageAddresses`); the routes `cbx.storefront.path` and, per
  language, `cbx.storefront.<word>.path` take everything below the shop's path. Every page, the
  words per language and what a store can change are in
  [Page addresses](../../customization/storefront/page-addresses.md). One address per page and
  language: a plain address, a product's earlier word and another language's word are sent on
  (301) for a request that reads. `routes.readable` set to `false` keeps the plain addresses.
- **URL rewriting is not a setting here.** Laravel's front controller takes every address
  (`public/.htaccess` on Apache, `try_files $uri $uri/ /index.php?$query_string;` on nginx), so
  `/cbx-api/` answers as soon as the application does.
- **Payment providers send their messages to `/cbx-api/commerce2payment/webhook`** (with
  `?provider_key=<provider>` where the provider's settings screen shows it so). It is the address CBX gives a
  provider with each payment and the one to enter in a provider's dashboard. It has to answer from the internet
  for POST without a session: keep `/cbx-api/*` out of a firewall's or a maintenance page's way, and do not put
  your own middleware in front of it.
- **The store's host name.** CBX writes its links, mails and the licence check from the store's
  address (`cbx.url`, env `CBX_URL`; without it `APP_URL`), never from the request's `Host` header.
  A store that answers on more than one name lists the others in `CBX_FURTHER_HOSTS` (commas).
- **Moving the shop to another address or server.** Restore the database and the files (the
  project with `storage/cbx` and `cbx/customization`), then write the new address into `APP_URL`
  (or `CBX_URL`) in `.env` and run `php artisan config:clear`. Until then CBX goes on writing the
  old address into links and mails, and the licence is checked for the old address: the address
  CBX records for the licence follows this setting with the next page somebody opens. The store
  owner then corrects **Store Information → Shop Website** in the back office, which is what invoices
  and mails print.
- **Which page is this?** A readable address has no `view` in its query. Ask
  `\Rovexo\CbxLaravel\Http\ShopPage::getView()` and `getParameters()` (the menu's current entry,
  the same page in another language).
- **A view of CBX inside a page of your own**, in a Blade template:

  ```blade
  <head>
      <title>Our planning service</title>
      <x-cbx::head />
  </head>
  <body>
      <x-cbx::view name="productlist" :values="['list_id' => 3]" />
      <x-cbx::body-end />
  </body>
  ```

  `<x-cbx::head />` and `<x-cbx::body-end />` are the places for the view's styles and scripts.
  They may stand anywhere in the template: they are filled when the page is complete. Title,
  description and canonical address stay your page's own. The page's route has to be in the
  group `web`. The view speaks your application's locale where the store has that language. A
  view that shows one record is given it through `values`: `list_id` for a product list, `page_id`
  for a page of the configurator, `prod_id` for a product page. From a controller: `app(\Rovexo\CbxLaravel\Http\CbxController::class)->embed('productlist', ['list_id' => 3])`.

## 6. Customers are your application's users

The shop's customers are the users of your application: the guard `accounts.guard` of
`config/cbx.php` (the default guard when empty) and its Eloquent model. A user signs in with the
e-mail address.

- **One sign-in.** Somebody signed in at your own form is signed in for CBX, and the other way
  round: CBX's sign-in page signs in at Laravel's guard. Every storefront request begins with a look
  at who is signed in at Laravel, so a sign-out there lets go of the customer and the cart, too.
- **Users your application stores or deletes itself** (its registration form, a seeder) are told to
  CBX through the model's events. `accounts.sync` set to `false` switches that off, for an
  application that registers people who are no customers; a customer record is then made when
  somebody signs in or registers on CBX's own pages.
- CBX's registration page makes a user of your application and fires Laravel's `Registered` event,
  so your own listeners run (address verification).
- **Columns Laravel's users table has not:** language, time zone, last sign-in and "blocked". An
  application that has such columns names them in `user_columns`; one that has not gets them with
  `php artisan vendor:publish --tag=cbx-user-columns` and `php artisan migrate`. A column that is
  not named is neither read nor written.
- **Other columns than `name`, `email`, `password`:** a class of your own in the customization folder,
  `src/Framework/Platform/HostUsers.php` in the namespace `CbxCustom\Framework\Platform`, which extends
  `\Rovexo\CbxLaravel\Platform\LaravelUsers` and overwrites the protected methods at its end
  (`getNameColumn()`, `makeUser()`, …). See section 11; a binding in Laravel's container does not do it.
- What CBX knows about a customer (addresses, group, orders) is in its own tables, with the user's id.
- **Second sign-in step, forgotten password, lock after wrong passwords** on CBX's pages are CBX's
  own. Authenticator apps and passkeys are in CBX's own store (`#__cbx_signin_factors`), an app's
  secret encrypted with a key derived from `APP_KEY`. Your own sign-in form asks for the password
  alone; an account with an authenticator app is refused there and signs in on CBX's page
  (`accounts.guard_own_form` set to `false` when your form asks for the second step itself).

## 7. Staff, roles and the back office

The people of the back office are your application's users, too. What they may do is kept in the
roles of `spatie/laravel-permission`:

- A role of the application is a role of CBX. The screen **Permissions** shows the roles, makes new
  ones and changes their rights; a new installation gets CBX's ready-made roles.
- Every right of CBX is a permission whose name begins with `cbx.` (`cbx.quotes:view`,
  `cbx.orders:manage`). Three marks say what a role is for: `cbx.is.back-office` (its people open
  CBX), `cbx.is.own-partners-only` (regional sales managers), `cbx.is.administrator` (everything;
  also given to an account itself). `Accounts\RoleBook` is the one class that reads and writes them.
- With the trait `HasRoles` on your user model, your own code asks the same rights:
  `$user->can('cbx.quotes:view')`. CBX itself does not need the trait. The library's teams are not
  supported.
- `php artisan cbx:account:create ada@shop.example --role="Quote desk"` gives a role;
  `--administrator`, `--blocked` / `--no-blocked`, `--language=de-DE` and `--keep-password` change
  an account that exists.

**The back office** is at `/cbx-admin`. The middleware `EnterBackOffice` lets in who is signed in
at Laravel's guard and works there; CBX then checks every screen and task for the person's rights.
Everybody else is sent to `/cbx-admin/sign-in`; a script's request gets 401 or 403.

- **The frame** (`cbx::back-office`): a side bar with the CBX logo and CBX's own menu (with the
  catalogue's tree), and a top bar with the way to the shop and the person's menu. What the menu
  holds is CBX's alone, so an entry a store adds (`onConfigboxGetAdminMenu`) or a template of
  `adminmainmenu` in the customization folder shows up without a change of the host.
- **The sign-in page** asks for the password and, where the account has one, the second step: a
  code of the app, a backup code or the passkey; "Sign in with a passkey"; and "I have none of these
  any more", which tells whoever may reset the account. Only staff are signed in there, and the
  page tells nobody who is staff.
- **The staff's own page** (`/cbx-admin/security`): password, authenticator app, backup codes,
  passkeys.
- **The only administrator lost everything:**
  `php artisan cbx:signin:reset <e-mail> --reason="…"` on the server. It refuses while a colleague
  could reset the account in the back office.
- **Behind a proxy that ends HTTPS**, let Laravel trust it (`trustProxies`), or the addresses of
  the sign-in say `http`.

## 8. Languages and currencies

The store's languages are `languages` in `config/cbx.php` (tag => name); the first is the main
one. Which of them the store shows is ticked in CBX's settings (**Active languages**).

- A page in another language names it before the shop's path and keeps it by itself:
  `/de/shop/cart`, in that language's words. Pages in the main language carry none. Two languages
  that share the first part of their tag: the first keeps the short word, the later one gets its
  whole tag (`/fr/shop`, `/fr-ca/shop`).
- `routes.language_in_path` set to `false` keeps one route and writes `lang` into the query.
- **CBX and your application speak one language.** On CBX's own addresses (the shop, the
  endpoint, the back office) the package sets your application's locale to the language of the
  page (`app()->setLocale()`), so the texts of your layout (`__()`), your dates and the mails your
  listeners send are in the language of `/de/shop`. Everywhere else your application's locale
  leads: where the address names no language, CBX follows it if the store has that language.
  `'locale' => ['follow' => false]` switches the first part off.
- CBX names a language by its tag (`de-DE`), Laravel by the locale's name (`de`, `de_DE`). The
  package reads `de`, `de-DE` and `de_DE` alike and sets the name your application has texts
  under (`lang/de_DE`, `lang/de`), else the short word. Where that cannot be told, say it:
  `'locale' => ['names' => ['de-DE' => 'de_AT']]`.
- The pages of your own, their addresses and their texts stay your application's: the package has
  no opinion on them. Which languages the shop has is said once, in `languages`.
- The layout shows links to the same page in the other languages (`cbx::parts.languages`); your own
  layout includes the part or asks `Http\LanguageSwitch::getLinks($language)`.
- **Currencies:** the layout gets CBX's own block as `$currencies`
  (`@include('cbx::parts.currencies')`), empty for a store with one currency.
- CBX's interface texts come in 20 languages with the component. The back office speaks the
  language of the person's account (the column `language` of `user_columns`).

## 9. Console

Every command of CBX is a command of artisan under the name it has on every platform:
`php artisan list configbox`. The reference is the component's
`technical/com_configbox_cli_commands.md`; where it writes `php cli/joomla.php configbox:migrate`,
read `php artisan configbox:migrate`.

- Each takes `--live-site=https://www.example.com`: the store's address for that one call, where
  it is another than the application's.
- The host's own commands: `cbx:host:install`, `cbx:account:create`, `cbx:signin:reset`, and
  `cbx:key:create|list|permissions|revoke|server` for the keys of the API.
- **Laravel's own commands know CBX.** `php artisan about` has a part "CBX" (version, addresses,
  languages, folders, whether the database is up to date). `php artisan optimize:clear` empties
  CBX's caches with Laravel's own. `php artisan optimize` works with the package; keep its rule
  in your own code: `env()` outside of `config/` gives nothing once the configuration is cached.
- A store's own commands (`cli/commands.php` in the customization folder) appear as
  `php artisan configbox:custom:<name>`; see
  [Custom CLI commands](../../customization/com_configbox_custom_cli_commands.md).

## 10. Scheduled jobs

CBX's recurring jobs (the check on open payments, webhook delivery, the review of the assistant's
conversations, reminders, the licence check, …) run through **Laravel's scheduler**. The package
adds one entry, `cbx-jobs`, every minute and never twice at once; it runs each job the store needs
once its interval has passed. All it needs is the application's usual cron line:

```
* * * * * cd /var/www/your-app && php artisan schedule:run >> /dev/null 2>&1
```

`php artisan schedule:list` shows the entry. A job can also have a cron line of its own
(`php artisan configbox:payments:poll`); both together do no harm.

**A queue worker starts CBX afresh for every job.** What CBX kept for one piece of work is dropped
when the job ends (`Runner::endWork()`). A long-running command of your own that uses CBX for many
pieces of work calls it between them.

### Mails through the queue

By default a mail of CBX leaves during the request that causes it, through your application's
mailer. With `CBX_MAIL_QUEUE=true` it waits in your application's queue and a worker sends it
(`php artisan queue:work`): an order, a quote or a sign-in code does not wait for the mail server.

- CBX is told "taken" at once. A mail that cannot leave is tried again (`mail.tries`, `mail.backoff`
  seconds apart) and is then among Laravel's failed jobs (`queue:failed`, `queue:retry`) and in
  your log.
- The files of a waiting mail (an invoice, a quote) are copied to `storage/cbx/tmp/mail-queue/` and
  removed when the mail has left. The worker has to see that folder: the same disk as the web
  server's.
- **A waiting mail is encrypted** with your application's key (`APP_KEY`): its text, sign-in codes
  and addresses cannot be read in the queue's table, in Redis or among the failed jobs. The copied
  files in the folder above are not encrypted; that folder is as private as the invoices' own.
  Before you change `APP_KEY`, let the queue run empty: mails that still wait could not be read.
- `mail.queue_connection` and `mail.queue_name` name a connection and a queue of their own.
- A job of your own: name its class in `mail.job`; it gets the mail (`Mail\OutgoingMail`) in its
  constructor. Extend `Mail\SendCbxMail` to keep the sending and the tries.

## 11. Changing it — the customization layer

Two layers, two sets of means. **Use the component's wherever the thing you change is CBX's** —
it then works on every platform and survives a change of host.

### What is CBX's: the customization folder

`cbx/customization/` (`customization_dir` in `config/cbx.php`, env `CBX_CUSTOMIZATION_DIR`). It is
the same folder a store has on Joomla or WordPress, and a folder moved from there works unchanged.
The entry point is [Customization overview](../../customization/com_configbox_customization_overview.md);
the list of every method is [the customization README](../../customization/README.md).

| You want to change | Where in `cbx/customization/` |
|---|---|
| a page's or screen's HTML, or one part of it | `templates/<view>/<template>.php` |
| a text | `language_overrides/<tag>/overrides.ini` |
| the look | `assets/css/custom.css`, with CBX's `--cb-*` tokens |
| behaviour in the browser | `assets/javascript/custom.js` and your own modules |
| a field of a record, a new one, another type | `model_property_customization/<model>.php`, `properties/` |
| what happens when something is stored, sent or decided | an observer in `custom_observers/` (`KenedoObserver` events) |
| a class of CBX, or a service of your own | the same path under `CbxCustom\` in `src/` |
| a question type, a rule condition, a calculation term, a materials row kind, a payment connector, a command, a help article, a database change of your own | their own folders: the [layer layout](../../customization/com_configbox_customization_overview.md#5-layer-layout-full) lists every one |

The guides write the folder as `data/customization/` (its place on Joomla): read
`cbx/customization/`.

A class in `cbx/customization/src/` can also **stand in for a platform contract**: that is the way
to answer one of CBX's questions to the host differently without touching the host package.

### What is the host's: the usual Laravel means

| You want to change | How |
|---|---|
| a setting | `php artisan vendor:publish --tag=cbx-config`, then `config/cbx.php` |
| the storefront's layout | name your own in `layout`; it gets `$page`, `$body`, `$language`, `$messages`, `$currencies`. Print the head with `@include('cbx::parts.head')`, the messages with `@include('cbx::messages')`, the scripts with `@include('cbx::parts.body-end')` |
| the back office's frame, the sign-in page, the staff's security page | `php artisan vendor:publish --tag=cbx-views` and change a part (`parts/frame-sidebar`, `parts/frame-sidebar-logo`, `parts/frame-topbar`, `staff-sign-in`, `sign-in/…`, `staff-security`, `security/…`), or name your own view in `back_office_layout`, `staff_sign_in_view`, `staff_security_view`. `back_office_frame` set to `false` leaves the frame out, for an application with a back-office layout of its own |
| the page for what CBX refuses (403, 404, 410) | the view `cbx::unavailable`, or `unavailable_view` |
| the look of the frame | your own stylesheet after `public/cbx/host/back-office.css`: classes `cbx-host-*`, colours as `--cbx-host-*` properties |
| how the host answers a contract (accounts, mail, addresses, …), the Laravel way | name your class in `config/cbx.php`, as you name your user model in `config/auth.php`: `'host_services' => [\Rovexo\CbxCore\Framework\Platform\Mailer::class => \App\Cbx\Mailer::class]`, with `class Mailer extends \Rovexo\CbxLaravel\Platform\LaravelMailer` |
| the same, the way of every platform | a class in the **customization folder** with the contract's name and path under `CbxCustom\`, on the package's class: `src/Framework/Platform/Mailer.php` with `namespace CbxCustom\Framework\Platform;` and `class Mailer extends \Rovexo\CbxLaravel\Platform\LaravelMailer`. Nothing in the package is `final` or `private`. It comes before `host_services`. A binding in Laravel's container reaches neither: CBX makes the host's classes itself. See [Platform interfaces](../../customization/com_configbox_platform_interfaces.md) |
| the mailer CBX uses | `mail.mailer` names another of your `mail.mailers` |
| mails sent by a queue worker | `CBX_MAIL_QUEUE=true` (`mail.queue`); a job of your own in `mail.job` |
| the product search | this one is your application's: your search page makes `Search\CatalogSearch` with `app()`, so bind your own class for it in a service provider, or extend it and make yours |

A published view shadows the package's on every update: after an update, compare your copies with
the new ones (`git diff` of `vendor/rovexo/cbx-laravel/resources/views` between the versions).

### Which layer?

- A template of the **shop** or of a **back-office screen** is CBX's: customization folder. The
  **frame around** the screens and the **staff's sign-in** are the host's: published views.
- A text of the frame and the sign-in is still CBX's (`HOST_…`, `ACCOUNT_SECURITY_…` keys): change
  it in `language_overrides/<tag>/overrides.ini`.
- Something a store wants on every platform it may ever run on: customization folder, always.

## 12. Things that differ from the CMS hosts

- **`migrate:fresh` and `db:wipe` take the shop with them.** CBX's tables are in your
  application's database, and those two commands drop every table of it. Keep them off a live
  shop with Laravel's own guard, in `AppServiceProvider::boot()`:
  `DB::prohibitDestructiveCommands($this->app->isProduction());`. Your tests' `RefreshDatabase`
  must not run on the shop's database either. `migrate:rollback` touches your migrations' tables
  only and undoes nothing of CBX; `migrate` runs CBX's updates at its end (section 4).
- **Two database connections.** CBX signs in by itself with the credentials of the connection
  `connection` names. A transaction of your application does not cover what CBX writes.
- **Two sessions.** CBX has its own session table and cookie, which Laravel does not encrypt.
- **The request CBX sees is PHP's own** (`$_GET`, `$_POST`, `$_COOKIE`), not Laravel's. Laravel's
  feature tests (`$this->get('/shop')`) do not reach CBX with their values: test pages over HTTP.
- **Warnings in CBX's code are logged, not thrown.** Laravel makes an exception of every PHP
  warning; a warning raised in a file of the component or of the customization folder is written to
  your log and the page is answered. `CBX_WARNINGS=throw` gives CBX Laravel's rule as well.
- **Answers CBX sends itself** (a payment provider's acknowledgement, a printed invoice, a
  download): Laravel then gets an `Http\SentResponse` without a body. A middleware of yours must
  not expect one.
- **Changed scripts and styles** are fetched again because their addresses carry CBX's version;
  `CBX_RELEASE` adds what a deployment names (a build number, a commit).
- **CBX's tables** are named `<prefix>cbx_…` with the prefix of the connection. Do not give tables
  of your own a name that begins that way: CBX takes them for its own when it decides whether a
  database is new.
- **A new `APP_KEY`** is a new site secret for CBX: the credentials it stores encrypted (payment
  methods, webhooks, connected services, PunchOut, authenticator apps) do not open until
  `php artisan configbox:secrets:rotate` has encrypted them again with the new key. See
  [Deployment, section 12](com_configbox_laravel_deployment.md#12-backup-and-restore). Passkeys
  go on working.
- **Test systems only:** `CBX_TEST_ROUTES=true` adds the routes below `/cbx-test`. Never on a shop.
  A release package has neither the stand-ins nor the test controller.

## 13. Who answers which contract

| Contract | Answered by |
|---|---|
| `Paths`, `Urls` | `Platform\LaravelPaths`, `Platform\LaravelUrls` |
| `ResponseDelivery`, `ResponseHead`, `Cookies` | `Http\LaravelDelivery`, the core's collectors; `Runner::finishResponse()` puts them into Laravel's response |
| `DatabaseAccess` | the core's, with the credentials `LaravelHost` reads from the connection |
| `HostSettings` | `Platform\LaravelHostSettings`: Laravel's version, the application's time zone, name, key and debug switch |
| `Languages` | `Platform\LaravelLanguages` |
| `Document` | the core's, printed by `cbx::layout` |
| `HostUsers` | `Platform\LaravelUsers`: guard, Eloquent model, `Hash`, `Password::defaults()` |
| `BackOfficeUsers`, `StaffRights` | `Platform\LaravelBackOfficeUsers`, `Platform\LaravelStaffRights`, on `Accounts\RoleBook` |
| `BackOfficeMenu` | `Platform\LaravelBackOfficeMenu`: CBX's menu in the frame's side bar |
| `AccountSecurity` | `Platform\LaravelAccountSecurity`, on the core's stored sign-in factors |
| `Mailer` | `Platform\LaravelMailer`: your application's mailer and sender |
| `Messages` | `Platform\LaravelMessages`: Laravel's session, shown once by `cbx::messages` |
| `Csrf` | nobody: CBX uses its own token |
| `HostOrders` | nobody: CBX's own checkout takes the orders, as on Joomla and WordPress |

The host package's `README.md` (in `vendor/rovexo/cbx-laravel`) is the longer reference for each
of these, with the reasons.

## 14. Removing CBX

`composer remove rovexo/cbx-laravel rovexo/cbx-lib` takes the code away. The data stays: CBX's
tables (`<prefix>cbx_…`), `storage/cbx`, `public/cbx`, `cbx/customization` and the roles. Remove
them by hand when the store is really gone, after a backup. Nothing removes them for you.
