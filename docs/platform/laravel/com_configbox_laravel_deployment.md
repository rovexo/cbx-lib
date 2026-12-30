# CBX on Laravel — Deployment

> **Audience:** developers and operators who put a Laravel application with CBX on a server, and AI
> agents working on one · **Scope:** web server, PHP and the ionCube Loader, build, the steps of a
> deployment, release folders, scheduler, queue worker, proxies, caches, backup, a staging copy,
> maintenance mode · **Last reviewed:** 2026-12-30
>
> **Where this fits:** the [Platform Guide](com_configbox_laravel_platform_guide.md) is the overview
> (installing in section 3, updating in section 4). Every setting named here is explained in
> [Configuration](com_configbox_laravel_configuration.md). What goes wrong and how to find it:
> [Troubleshooting](com_configbox_laravel_troubleshooting.md).

**TL;DR** — A server needs php-fpm with the **ionCube Loader for the web server's PHP and for the
command line's**, MySQL or MariaDB, and a local disk. The web root is `public/`. A deployment is
`composer install`, then `php artisan migrate --force`, which brings
CBX's database, folders and links up to date at its end. Keep `storage/cbx` between releases and
back it up with the database. Add the application's cron line for the scheduler. A queue worker is
needed only with `CBX_MAIL_QUEUE=true`.

Lines marked *Laravel's own* or *the web server's own* are standard for any Laravel application
and are here for completeness. Everything else is what the two packages do.

---

## 1. What the server needs

| | |
|---|---|
| PHP | 8.3 or later, run by php-fpm. No Octane |
| ionCube Loader | for php-fpm **and** for the command line (section 3) |
| Database | MySQL or MariaDB. No other database |
| Files | a local disk for `storage/cbx` |
| Cron | the application's line for `php artisan schedule:run` (section 8) |
| Queue worker | only with `CBX_MAIL_QUEUE=true` (section 9) |
| Node | not needed for CBX (section 4) |

The versions are in the Platform Guide, section 2. This page describes one server. CBX writes to a
local disk, and the web server, the scheduler and a queue worker have to see the same `storage/cbx`.

## 2. Web server

The document root is the application's `public/` folder, as for every Laravel application.
Laravel's front controller takes every address that is no file, so the shop (`/shop`), the back
office (`/cbx-admin`), the endpoints (`/cbx-api/…`) and `/llms.txt` answer as soon as the
application does. There is no rewriting to switch on for CBX.

### What a browser fetches below `/cbx/`

`php artisan cbx:host:install` makes `public/cbx/` and puts **links only** into it:

| Address | Link | Leads to |
|---|---|---|
| `/cbx/assets/…` | `public/cbx/assets` | the component's `assets` (`vendor/rovexo/cbx-lib/assets`): scripts, styles, fonts |
| `/cbx/store/public/…` | `public/cbx/store/public` | `storage/cbx/store/public`: the public half of the store's data (pictures) |
| `/cbx/customer/public/…` | `public/cbx/customer/public` | `storage/cbx/customer/public`: the public half of the customers' data |
| `/cbx/customization/assets/…` | `public/cbx/customization/assets` | `cbx/customization/assets`: your own styles and scripts |
| `/cbx/docs/admin-guide/…` | `public/cbx/docs/admin-guide` | the component's `docs/admin-guide`: the pictures of the on-screen help |
| `/cbx/host/…` | `public/cbx/host` | the host package's `resources/assets`: its own styles and scripts (`back-office.css`, `back-office.js`, `pages.css`, `sign-in.js`, `staff-security.js`) |

`cbx` is the setting `public_dir`. All six have to answer. They are static files: the component's
`assets`, the host package's `resources/assets` and the admin guide hold no PHP file, so PHP has
to run for `public/index.php` alone.

The links are symbolic links, and relative ones. The web server has to follow them. *The web
server's own:* nginx does so unless `disable_symlinks` is set; Apache needs `Options
+FollowSymLinks` (or `+SymLinksIfOwnerMatch`) for the folder.

### What a browser must not fetch

Nothing private is below `public/`: `storage/cbx/store/private` (settings files among them),
`storage/cbx/customer/private`, `storage/cbx/cache`, `storage/cbx/tmp` and `storage/cbx/logs` get no
link. So do not add an `alias` or a second root that reaches into `storage/`, and do not point the
document root at the application's folder instead of `public/`.

### nginx

*The web server's own*, not CBX's: the server block is the one of any Laravel application. CBX
needs three things of it, shown here as the lines of such a block:

```nginx
root /var/www/your-app/public;                 # public/, nothing above it

# Files first (the links below /cbx/ among them), everything else to Laravel
location / {
    try_files $uri $uri/ /index.php?$query_string;
}

# Hidden files stay hidden, but /.well-known/... has to reach Laravel: CBX answers a few
# addresses there (MCP, agent commerce, OAuth)
location ~ /\.(?!well-known).* {
    deny all;
}
```

The development site of CBX for Laravel runs nginx with the same `try_files` line and the same
exception for `/.well-known/`.

- **Uploads.** The development site sets PHP's `upload_max_filesize` and `post_max_size` to
  `256M`, because product packages are large. *The web server's own:* nginx's
  `client_max_body_size` has to allow the same size, or nginx refuses the upload before PHP sees it.
- **Connections kept open.** *The web server's own:* where a proxy stands in front of nginx, let
  nginx keep an idle connection longer than the proxy does. The development site sets
  `keepalive_timeout 120s;` for that reason (see Troubleshooting, section 4).

### Apache

*The web server's own*, not CBX's: the document root is `public/`, and Laravel's
`public/.htaccess` sends every address that is no file or folder to `index.php`. That file needs
`mod_rewrite`, and Apache has to be allowed to read it (`AllowOverride`). Add
`Options +FollowSymLinks` for the links below `public/cbx/`.

### php-fpm

- **The user.** The pool's user has to write to `storage/cbx`. `cbx:host:install` makes its folders
  with mode `0775`. The platform check (`php artisan configbox:platform:check`) names a cache,
  temporary or log folder that cannot be written to.
- **One user for web and console**, or users of one group: the files a page writes are read by the
  scheduler and by a queue worker, and the folder of a waiting mail's files is made with mode `0770`.
- **No JIT.** PHP's JIT cannot run beside the ionCube Loader. PHP says so at every start
  ("JIT is incompatible with third party extensions that setup user opcode handlers. JIT
  disabled."). The development site switches it off for good in an ini file that is read last:

  ```ini
  [opcache]
  opcache.jit = disable
  opcache.jit_buffer_size = 0
  ```

## 3. The ionCube Loader

CBX's engine (rules, calculations, the configurator, add-ons) is ionCube-encoded. It comes with
the component in `vendor/rovexo/cbx-lib/helpers/encoded/`, in three sets for three generations of
the loader. PHP needs the **ionCube Loader** to run it. The loader is a PHP extension.

**Install it for both kinds of PHP.** The web server's PHP (php-fpm) and the command line's PHP
read different ini folders. `php artisan migrate`, the scheduler and a queue worker are command
line; pages are php-fpm. A loader in one of them only gives a store whose pages work and whose
commands fail, or the other way round.

Which loader for which PHP is in the Platform Guide, section 2.

How the development site's image installs it, as a recipe for a Debian or Ubuntu server:

1. Download the loaders for the machine's architecture from ionCube
   (`ioncube_loaders_lin_x86-64.tar.gz` or `ioncube_loaders_lin_aarch64.tar.gz`) and unpack them.
2. Copy `ioncube/ioncube_loader_lin_<PHP version>.so` (for PHP 8.4:
   `ioncube_loader_lin_8.4.so`) into PHP's extension folder, under the name `ioncube_loader.so`.
   `php -r 'echo ini_get("extension_dir");'` names the folder.
3. Write one line into an ini file in **both** `/etc/php/<PHP version>/cli/conf.d/` and
   `/etc/php/<PHP version>/fpm/conf.d/`, named so that it is read first (`00-ioncube.ini`):

   ```ini
   zend_extension=/path/to/extension_dir/ioncube_loader.so
   ```

4. Restart php-fpm.
5. Check the command line:

   ```bash
   php -r 'echo function_exists("ioncube_loader_version") ? ioncube_loader_version() : "NOT LOADED";'
   ```

   It prints the loader's version, or `NOT LOADED`.

Take the loader for the PHP version the site runs, not for whatever `php` answers on the
machine: a loader installed for another PHP version is present and never loaded.

**Which set is used.** CBX asks `ioncube_loader_version()`: a loader 15 or later gets the set
`encoded/15`, a loader 14 the set `encoded/14`, an older one `encoded/13`. Without a loader it
tries `encoded/15`, and the encoded file itself answers, with exit code 199, a line that begins:

```
IonCube Loader version 15.0 or higher needs to be installed on your server.
```

**Checking the engine:** `php artisan configbox:engine:status` says where the engine comes from.
Its line `Sources` reads `encoded bundle (helpers/encoded/), ionCube loader <version>` on a store,
or ends in `no ionCube loader present`.

Among its lines, on a store that runs the encoded engine:

```
 Vocabulary set  : protected_files_cb4_objects
 Built against   : 3.8.32 (helpers/ENGINE_VERSION)
 Sources         : encoded bundle (helpers/encoded/), ionCube loader 15.5
 Bundles         : match - the set this component reads, at the version it is built against
```

For php-fpm there is no command: open a page of the shop, or look at the loader's version in the
output of `phpinfo()` on a page of your own that you remove again.

## 4. Build and CI

**Composer.** CBX's two packages, `rovexo/cbx-laravel` and `rovexo/cbx-lib`, come from Packagist
like the application's other requirements:

```bash
composer install --no-dev                                  # Composer's own line for a server
```

- **`composer.lock` decides the version.** Commit it: the build machine, CI and the server then
  install the same two packages.
- **Installed from the release file?** Then `composer.json` names a Composer artifact repository
  (`composer config repositories.cbx artifact packages/cbx`), and **`packages/cbx` has to be there
  wherever `composer install` runs:** on the build machine, in CI, on the server. It holds
  `rovexo-cbx-lib-<version>.zip` and `rovexo-cbx-laravel-<version>.zip`, and Composer installs both
  from it without a network. How to keep the folder (Git LFS, outside Git, a plain commit) and how
  to change to Packagist is in the Platform Guide, section 3.
- **Both packages move together.** The host package requires the component's version it was built
  with. Never copy older files over newer ones.
- **The other requirements** (`spatie/laravel-permission`, `intervention/image`, `geoip2/geoip2`,
  `ezyang/htmlpurifier`) are requirements of the host package and come from Packagist as usual.

**No Node build for CBX.** The host package has no `package.json`. CBX's scripts and styles are
files of the two packages, minified in a release, and served through the links of section 2. Your
application's own front-end build (Vite or another) is not touched by CBX and not needed by it.

**What to cache in CI.** Composer's own download cache, as for any project. Do not carry
`public/cbx` or `storage/cbx` over from a build: they are made on the server by
`cbx:host:install`, and the links in `public/cbx` are relative: they hold only where the folders
lie as they did when the links were made.

**A build without a database.** The package's service provider makes CBX's classes known, adds
routes, commands and the scheduler's entry, and starts nothing: CBX starts when a page or a
command needs it. `php artisan about` does ask the database, for its line "Database updates". So
can `php artisan list` and `php artisan` without a command, where the store has commands of its
own: `cbx/customization/cli/commands.php` is read with CBX started.

**Tests in CI.** CBX's updates do not run with `migrate` in a test run (`CBX_UPDATES_IN_TESTS`
switches that on). Give Laravel's tests a database of their own: `RefreshDatabase`,
`migrate:fresh` and `db:wipe` on the shop's database drop CBX's tables with the application's.
See the Platform Guide, section 12.

**The published migration of the roles.** Where the tables of the roles are missing,
`cbx:host:install` publishes the migration of `spatie/laravel-permission` into
`database/migrations/` and runs your migrations.
Do that once on a development machine and commit the file, so that a server never writes into
`database/migrations/` by itself.

## 5. The steps of a deployment

For a store that is installed already:

```bash
php artisan down                      # Laravel's own, see section 13
# put the new files in place (git, rsync, an archive); with the release file, packages/cbx among them
composer install --no-dev
php artisan migrate --force           # your migrations, then CBX: folders, links, database updates
php artisan optimize                  # Laravel's own: configuration, routes, events and views cached
php artisan queue:restart             # Laravel's own, only where a worker runs (section 9)
php artisan up
```

| Step | Whose | What it does for CBX |
|---|---|---|
| `composer install` | Composer | installs both packages in the versions of `composer.lock` |
| `php artisan migrate --force` | Laravel, with CBX's hook | at its end it runs `cbx:host:install` in a process of its own (section 6) |
| `php artisan optimize` | Laravel | works with the package (section 11) |
| `php artisan queue:restart` | Laravel | a worker keeps the old code until it starts again |

An update of CBX itself is the same deployment with the new version in `composer.lock`
(`composer update rovexo/cbx-laravel rovexo/cbx-lib --with-all-dependencies` where the application
is built). With the release file it is the new release unpacked over `packages/cbx`
(`unzip -o cbx-laravel-<version>.zip -d packages/cbx`) and
`composer require rovexo/cbx-laravel:<version> --with-all-dependencies`. The Platform Guide,
section 4, has the lines for an update done on the server itself.

**The first deployment to a new server** has two more steps:

```bash
php artisan migrate --force
php artisan cbx:host:install          # only when migrate named it, see section 6
php artisan cbx:account:create you@your-store.example --administrator
```

`cbx:account:create` asks for the password, or reads it from an environment variable
(`--password-env=NAME`). Then open `/cbx-admin`, sign in and enter the licence key.

## 6. `php artisan migrate` and `cbx:host:install`

**`php artisan migrate` brings CBX up to date.** After your application's migrations went up, also
when there were none to run, it runs

```
php artisan cbx:host:install --no-accounts --brief --no-interaction
```

in a process of its own. It announces the step with
`CBX: folders, links and database updates (cbx:host:install)`. When the platform check finds
nothing, the command says `CBX: the platform check found nothing wrong`.

| It does not run | What happens instead |
|---|---|
| before CBX was set up once (the component is missing, or the tables of the roles are) | `migrate` prints `CBX is not set up in this application yet: php artisan cbx:host:install` and ends well. Run that command |
| for `migrate --pretend` | nothing |
| for a rollback | nothing. CBX's updates have no way back: `migrate:rollback` does not undo them |
| for `migrate --database=` with another connection than the application's default | nothing |
| in a test run | nothing, unless `CBX_UPDATES_IN_TESTS=true` |
| with `CBX_UPDATES_WITH_MIGRATE=false` | nothing. `php artisan cbx:host:install` is then a step of your deployment after `migrate` |

**When CBX's update fails, `migrate` fails**, with this message, so that a deployment stops:

```
CBX's database updates did not go through (exit code <n>). The application's own migrations did.
See php artisan configbox:migrate --status, repair, and run php artisan migrate again.
```

**Never run `php artisan migrate --database=` with the connection that `connection` names** when
it has a table prefix of its own: Laravel would make your application's tables a second time under
that prefix.

**Web requests never change the database.** A page asks once per request whether an update is
pending and applies none.

- A job of the scheduler and a command of your application that starts CBX through
  `Runner::start()` leave a waiting update alone, too.
- One of CBX's own commands (`php artisan configbox:…`) applies a waiting update when it starts,
  unless it is one that only looks, as `configbox:migrate --status` and `configbox:platform:check`
  are. So run `migrate` (or `cbx:host:install`) before any other command of CBX in a deployment.

### `cbx:host:install`

It can be run at any time and only adds what is missing.

| Step | What |
|---|---|
| 1 | Stops with `The CBX component is not at <folder>. Install it with Composer (rovexo/cbx-lib), or name its folder in CBX_DIR.` when the component is not installed |
| 2 | Makes the folders: `cache`, `tmp`, `logs`, `store/public`, `store/private/settings`, `customer/public`, `customer/private` below `storage/cbx`; `cbx/customization/assets`; `store`, `customer`, `customization`, `docs` below `public/cbx` |
| 3 | Makes the six links of section 2, each only where nothing is at its place |
| 4 | Makes the tables of `spatie/laravel-permission` when they are missing: it publishes that library's migration and runs `php artisan migrate --force` |
| 5 | Runs `php artisan configbox:migrate`: CBX's database updates |
| 6 | Runs `php artisan configbox:platform:check` |

| Option | What |
|---|---|
| `--no-migrate` | steps 1 to 3 only: folders and links, the database is left alone |
| `--no-accounts` | leaves step 4 out: the tables of the roles are there already, or your application makes them |
| `--brief` | says one line about the platform check unless it finds something |

**Looking without changing:** `php artisan configbox:migrate --status` lists what is pending and
ends with exit code 1 when something is pending or stopped or the database is new, 0 when nothing
is to do. A deploy script can stop on it. `php artisan about --only=cbx` has the line
"Database updates" with `up to date` or `PENDING - run php artisan configbox:migrate`.

## 7. Release folders

Many deployments keep each release in a folder of its own (`releases/<n>`), switch a link
(`current`) to the new one and share a few folders between releases. **CBX is not tested in a
release-folder layout.** This section says what the code does, so that you can judge your own
layout by it. It promises nothing beyond that.

| What | What the code does |
|---|---|
| `storage/cbx` | `data_dir` is `storage/cbx` of the application unless `CBX_DATA_DIR` names another folder. It holds the store's and the customers' data (pictures, invoices, settings files) and CBX's logs, so every release has to see the same folder |
| `.env` | `APP_KEY` is CBX's site secret (section 12): every release needs the same key |
| `packages/cbx` | only with the release file: Composer installs CBX from it, so it has to be in a release before `composer install` runs there |
| `cbx/customization` | `customization_dir` is `cbx/customization` of the application unless `CBX_CUSTOMIZATION_DIR` names another folder |
| `public/cbx` | links made by `cbx:host:install`: see below |

**The links in `public/cbx`.** `cbx:host:install`, and so `php artisan migrate` at its end, makes
each of the six links of section 2 only where nothing is at its place. A link or a file that is
there is left alone, a link that leads nowhere included: it is never corrected. A link that is
made is relative, written from the resolved places (`realpath`) of the folder it stands in and of
the folder it leads to. So in a `public/cbx` that is the release's own, `public/cbx/assets` leads
into that release's `vendor/`, and `public/cbx/store/public` leads to the place `storage/cbx`
really has, behind a linked `storage/` too. In a `public/cbx` that releases share, the links an
earlier release made stay as they are and go on leading into that release.

**`php artisan migrate --force` in the new release's folder** makes the links there and applies
CBX's database updates. From then on the database is at the new version while the old release's
files still answer, until the link is switched: for an update of CBX itself, use maintenance mode
(section 13).

**One place for the data.** `data_dir` has to be the same folder for the web server, the scheduler
and a queue worker. Naming the place outright makes it plain:

```dotenv
CBX_DATA_DIR=/var/www/your-app/shared/storage/cbx
```

*Laravel's and PHP's own:* reload php-fpm after the switch so that it lets go of the old
release's files, run the cron line and the worker from the `current` folder, and restart the
worker (`php artisan queue:restart`).

## 8. The scheduler

CBX's recurring jobs run through Laravel's scheduler. The package adds **one entry, `cbx-jobs`,
every minute**, which never runs twice at once. Each time, CBX runs those of its jobs that are due
and that the store needs. It needs the application's usual cron line, *Laravel's own*:

```
* * * * * cd /var/www/your-app && php artisan schedule:run >> /dev/null 2>&1
```

- `php artisan schedule:list` shows the entry and when it is due next.
- The jobs are those of every platform: the check on open payments, webhook delivery, the review
  of the assistant's conversations, reminders, the licence check and others. Which there are, how
  often each should run and when a store needs it is in
  [CLI commands](../../technical/com_configbox_cli_commands.md), section 1.21, and in the Admin
  Guide's
  [Schedule the recurring scripts](../../admin-guide/getting-started/schedule-the-recurring-scripts.md).
- A job can also have a cron line of its own (`php artisan configbox:payments:poll`).
- The cron's user has to be able to write to `storage/cbx` (section 2).
- *Laravel's own:* a scheduled entry does not run while the application is in maintenance mode.
  The package's entry is no exception.

## 9. The queue worker

**Only with `CBX_MAIL_QUEUE=true`.** By default a mail of CBX leaves during the request that
causes it, and CBX needs no worker. With the setting on, a mail waits in your application's queue
and a worker sends it:

```bash
php artisan queue:work
```

- **The queue's name.** With `CBX_MAIL_QUEUE_NAME=mails` the mails are in the queue `mails`.
  *Laravel's own:* the worker has to be told, `php artisan queue:work --queue=mails,default`.
  `CBX_MAIL_QUEUE_CONNECTION` names another connection than your default.
- **The same disk as the web server.** The files of a waiting mail (an invoice, a quote) are
  copied to `storage/cbx/tmp/mail-queue/<id>/` and removed when the mail has left. A worker on
  another machine does not find them.
- **Restart it after every deployment** (`php artisan queue:restart`, *Laravel's own*): a worker
  keeps the code it started with.
- **Tries.** A mail that cannot leave is tried again (`CBX_MAIL_TRIES`, default 3,
  `CBX_MAIL_BACKOFF` seconds apart, default 60) and is then among Laravel's failed jobs
  (`php artisan queue:failed`, `php artisan queue:retry`) and in the application's log. The files
  of a mail that failed for good stay in the folder above for a retry.
- **Encrypted.** A waiting mail is encrypted with `APP_KEY`. The files it carries are not: they
  are kept unencrypted in the folder above until the mail has left. Before you change `APP_KEY`,
  let the queue run empty: `php artisan queue:work --stop-when-empty`.
- **`QUEUE_CONNECTION=sync`:** the mail leaves during the request, as without the setting.
- A worker starts CBX afresh for every job. Nothing of one mail stays for the next.
- *Laravel's own:* keep the worker running with a process monitor, and note that a worker does
  not take jobs while the application is in maintenance mode unless it was started with `--force`.

## 10. Proxies, HTTPS and host names

- **The store's address is a setting, not the request's.** CBX writes its links, its mails and
  its licence check from `CBX_URL`, or without it from `APP_URL`, never from the `Host` header.
  Set it to the address visitors see, with `https`, without a slash at its end.

  ```dotenv
  APP_URL=https://www.example.com
  ```

- **More than one host name.** List the others in `CBX_FURTHER_HOSTS`, with commas. A request
  under one of them gets its links and its sign-in under that name. A name that is not listed
  changes nothing.
  The licence is for the main address, under whichever name a request arrives. A sign-in, a
  passkey and an access token belong to the name they were made under.
- **A proxy that ends HTTPS** (a load balancer, a CDN). *Laravel's own:* let Laravel trust it, or
  the addresses Laravel writes for the staff's sign-in say `http`. In `bootstrap/app.php`:

  ```php
  ->withMiddleware(function (Middleware $middleware): void {
      $middleware->trustProxies(at: ['10.0.0.0/8']);
  })
  ```

  Which proxies are trusted is your application's setting. The package has none for it. A list
  that comes from `.env` belongs into a configuration file of your own, read in a service
  provider (`\Illuminate\Http\Middleware\TrustProxies::at(…)`), because `env()` gives nothing in
  `bootstrap/app.php` once the configuration is cached.
- **The visitor's address.** CBX takes the visitor's address from `REMOTE_ADDR`. Behind a load
  balancer or a CDN, list its addresses or ranges in the back office under **Settings → Data
  protection → Trusted proxies**. CBX then reads `X-Forwarded-For` from those servers. See
  [Logging](../../technical/com_configbox_logging.md), section 2b.
- **Payment providers** send their messages to `/cbx-api/commerce2payment/webhook`. That address
  has to answer from the internet for POST without a session. Keep `/cbx-api/*` out of a
  firewall's way, and put no middleware of your own in front of it.
- **Machines** read `/llms.txt` and a few addresses below `/.well-known/`. Those routes are
  outside the group `web`, so Laravel's session puts no cookie on them and a cache may keep them.

## 11. Caches: `optimize` and `optimize:clear`

*Laravel's own commands*, and what they mean for CBX:

| Command | With CBX |
|---|---|
| `php artisan config:cache` | Works. The package reads the environment in `config/cbx.php` only. After it, a changed `CBX_…` variable counts only once the configuration is cached again |
| `php artisan route:cache` | Works: CBX's routes name controllers. With cached routes the package adds none, so after a change of `languages`, `CBX_FURTHER_LANGUAGES`, a key of `routes` or `CBX_TEST_ROUTES` the routes have to be cached again |
| `php artisan optimize` | `config:cache`, `route:cache`, `event:cache`, `view:cache` in one. Works |
| `php artisan optimize:clear` | Empties Laravel's caches **and CBX's own**: it runs `configbox:cache:clear` |
| `php artisan configbox:cache:clear` | CBX's caches alone. It is one of CBX's own commands: it applies a waiting database update when it starts (section 6), and so does `optimize:clear` through it |
| `php artisan view:clear` | After an update of the host package, where views are cached and `optimize` is not part of the deployment |

- **Keep `env()` inside `config/`.** With a cached configuration `env()` gives nothing anywhere
  else. That holds for your own code and for a published `config/cbx.php`.
- **Browsers and changed files.** The addresses of CBX's scripts and styles carry CBX's version,
  which changes with a release of CBX only. Your own styles and scripts in
  `cbx/customization/assets` change with every deployment. Let the deployment name itself, so
  that browsers fetch them again:

  ```dotenv
  CBX_RELEASE=2026-12-30-1
  ```

## 12. Backup and restore

**What to back up, together:**

| What | Holds |
|---|---|
| The database | CBX's tables (`<prefix>cbx_…` in the database of the connection that `connection` names) and your application's: the users, who are the shop's customers and staff, and the roles. They refer to each other: back them up at the same moment. Where `connection` names another database than your application's, both |
| `storage/cbx/store` | the data of the store: `public` (pictures) and `private` (settings files in `private/settings` among it) |
| `storage/cbx/customer` | the data of the store's customers: `public` and `private` |
| `storage/cbx/logs` | optional: CBX's log files |
| `.env` | above all `APP_KEY` |
| `cbx/customization`, `config/cbx.php`, and with the release file `packages/cbx` | where they are not in version control |

Not needed: `storage/cbx/cache` and `storage/cbx/tmp`, which CBX fills again, and `public/cbx`,
which `cbx:host:install` makes again. `storage/cbx/tmp/mail-queue` holds the files of mails that
still wait: with `CBX_MAIL_QUEUE=true`, let the queue run empty before a backup that is meant to
move the store.

**Why `APP_KEY` belongs to the backup.** The package hands CBX the application's key as its site
secret: the value of `APP_KEY` as it stands in `.env`, `base64:` included.

- The credentials CBX stores (payment method keys and passwords, part-source passwords, provider
  secrets) and the secrets of authenticator apps are encrypted with a key derived from the site
  secret. Under another one they read as empty.
- Sign-in backup codes are kept as hashes made with a key derived from it. Under another one they
  no longer work, and people make new ones. Passkeys go on working.
- Waiting mails are encrypted with the key itself.

So restore the database together with the `APP_KEY` it was written under.

**After a deliberate change of the key.** The component has a command for a changed site secret:
`php artisan configbox:secrets:rotate` encrypts the stored values again with the present key
(see [CLI commands](../../technical/com_configbox_cli_commands.md), section 1.19f). The old secret
is the old value of `APP_KEY` exactly as it stood in `.env`, with `base64:` in front: without the
prefix the command finds that the values open with neither key and changes nothing.

```bash
# .env holds the new APP_KEY already
php artisan config:clear
php artisan configbox:secrets:rotate --dry-run
php artisan configbox:secrets:rotate
```

- The command asks for the old secret with a hidden question, so the key stays out of the
  shell's history.
- A script gives it in the environment variable `CBX_OLD_SITE_SECRET` (set by your deployment
  tool's secrets, not typed on a command line), or on standard input.
- `--dry-run` only checks and counts: how many values open with the old key and would be
  encrypted again, and how many are on the present key already.
- All or nothing: a value that opens with neither key stops the run before anything is written.
- Sign-in backup codes cannot be carried over: the command says so, and people make new ones.
- Until the command has run, the stored credentials do not open: payment methods have no keys
  and authenticator apps are refused. So run it in the same maintenance window as the change.

**Restore:**

```bash
# the files of the application, the database, storage/cbx and .env are back in place
composer install --no-dev
php artisan cbx:host:install --no-accounts --no-migrate     # folders and links only
php artisan configbox:migrate --status                      # is the database at the files' version?
php artisan optimize:clear                                  # Laravel's caches and CBX's own
```

- When the files are newer than the database, `php artisan migrate --force` brings the database
  up to date.
- `optimize:clear` comes after the look: it runs `configbox:cache:clear`, which applies a waiting
  update when it starts (section 6).
- **Never the other way round:** never copy older files over newer ones, and never install an
  older package over a newer database. The way back from an update is the backup of the database
  and of `storage/cbx` (Platform Guide, section 4).
- After a restore at another address: section 14.

## 13. Maintenance mode

*Laravel's own:* `php artisan down` answers every address with 503 until `php artisan up`. That
includes the shop, the back office and `/cbx-api/…`.

- **Use it for an update of CBX.** It keeps visitors out while new files would work with the old
  database.
- **The scheduler rests.** The entry `cbx-jobs` does not run while the application is down, and a
  queue worker takes no job (section 9).
- **Payment messages.** A provider's message that arrives during that time gets Laravel's 503.
  The Platform Guide asks to keep `/cbx-api/*` out of a maintenance page's way. *Laravel's own*
  means for that is an exception in `bootstrap/app.php`:

  ```php
  ->withMiddleware(function (Middleware $middleware): void {
      $middleware->preventRequestsDuringMaintenance(except: ['cbx-api/commerce2payment/webhook']);
  })
  ```

  A message that is let through then meets whatever files and database are there at that moment.
  Decide which you prefer for your deployment. After `php artisan up`, CBX's job
  `configbox:payments:poll` asks the providers that can be asked about pending payments whose
  message got lost.

## 14. A staging copy, and the licence

A copy of the store at another address is a restore (section 12) plus this:

1. Write the copy's address into `APP_URL` (or `CBX_URL`) in its `.env`, then
   `php artisan config:clear`. Until then CBX goes on writing the original's address into links
   and mails.
2. Open a page of the copy. The address CBX records for the licence follows the setting with the
   next page somebody opens.
3. Correct **Store Information → Shop Website** in the copy's back office: invoices and mails
   print it.

**The licence.** A copied database at another address is another installation for the licence
server. Its first web request records the new address, the licence state stored in the copied
database does not hold there, and the copy asks for its own. What that gives a copy depends on
the address: the Admin Guide's
[Your licence and add-ons](../../admin-guide/settings/your-licence-and-add-ons.md) says that a
licence covers one live address plus three test addresses with the same add-ons, and that local
development addresses need no registration. How an address becomes a test address is not covered
on this page: see that article.

- `php artisan configbox:licence:status` prints what the stored licence says: its state, each
  add-on, the role of the address, the last check and the last error. It never calls the licence
  server.
- The console identifies the installation by the address the site's web requests recorded, not
  by `--live-site` or `CBX_URL`. On a copied database the console therefore keeps the original's
  address until the copy's first web request.

**What a copy does when it runs.** It is a store with the original's data:

- **Mails.** CBX's mails go out through your application's mailer. Give the copy mail settings
  that reach nobody by accident (*Laravel's own:* `MAIL_MAILER=log`, or a global recipient).
- **Scheduled jobs.** With the cron line, the copy delivers waiting webhooks, asks payment
  providers about open payments and sends reminders, as the original does. Leave the cron line out
  until the copy's settings are its own.
- **Payment providers and other services.** The credentials CBX stores for them came along with
  the copied database and `storage/cbx`. Switch them to test accounts in the copy's back office.
- **Addresses written for another store.** A command takes `--live-site=https://www.example.com`
  for the addresses it writes in that one call, such as an export for the live store written on
  the staging server. The copy stays the installation it is.
- **Test routes** (`CBX_TEST_ROUTES`) stay off on a copy that the internet can reach.

## 15. Checklist

Before the first visitor:

- [ ] The document root is `public/`. `/cbx/assets/…` and `/cbx/host/…` answer with files.
- [ ] Nothing of `storage/` answers under any address.
- [ ] The ionCube Loader answers on the command line, and a page of the shop opens (section 3).
- [ ] `php artisan configbox:platform:check` ends with "This website system gives CBX what it
      needs."
- [ ] `php artisan about --only=cbx` shows the right "Store" address and "Database updates … up
      to date".
- [ ] `APP_URL` (or `CBX_URL`) is the `https` address visitors see. Proxies are trusted.
- [ ] `php artisan schedule:list` shows `cbx-jobs`, and the cron line is installed.
- [ ] With `CBX_MAIL_QUEUE=true`: a worker runs, on the same disk, and is restarted by the
      deployment.
- [ ] `/cbx-api/commerce2payment/webhook` can be reached from the internet.
- [ ] `APP_DEBUG=false`, `CBX_TEST_ROUTES` off.
- [ ] `DB::prohibitDestructiveCommands($this->app->isProduction());` is in
      `AppServiceProvider::boot()`.
- [ ] The backup takes the database, `storage/cbx` and `.env` together, and a restore was tried
      once.

Every deployment:

- [ ] With the release file: `packages/cbx` is in place before `composer install`.
- [ ] `php artisan migrate --force` ended well, and its output has the line of CBX.
- [ ] Caches are made again (`php artisan optimize`), the worker is restarted.
- [ ] In a release folder (not tested, section 7): `migrate` ran in the new release before the
      switch, and the links in `public/cbx` lead where they should (`ls -l public/cbx`).
