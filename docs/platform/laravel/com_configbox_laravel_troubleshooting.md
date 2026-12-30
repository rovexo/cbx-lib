# CBX on Laravel — Troubleshooting

> **Audience:** developers and operators of a Laravel application with CBX, and AI agents working
> on one · **Scope:** where to look, then tables of symptom, the command that shows the cause, and
> the fix: starting, updates, pages and addresses, scripts and links, accounts and sign-in, your own
> code, mails and the queue, the scheduler, the licence, tests · **Last reviewed:** 2026-12-30
>
> **Where this fits:** the [Platform Guide](com_configbox_laravel_platform_guide.md) is the
> overview, [Configuration](com_configbox_laravel_configuration.md) explains every setting named
> here, [Deployment](com_configbox_laravel_deployment.md) covers the server, and
> [Extending](com_configbox_laravel_extending.md) the ways to change CBX.

**TL;DR** — Three commands answer most questions: `php artisan about --only=cbx` (what the store
is), `php artisan configbox:platform:check` (whether the application gives CBX what it needs) and
`php artisan configbox:migrate --status` (whether the database is at the files' version). Errors
of pages are in your application's log; CBX's own log files are in `storage/cbx/logs/configbox/`.

Message texts are quoted as the code writes them. `<…>` stands for a value. Lines marked
*Laravel's own* are standard Laravel and not specific to CBX.

---

## 1. Where to look

### Commands that only look

| Command | Says |
|---|---|
| `php artisan about --only=cbx` | the part "CBX": `Version`, `Store`, `Back office`, `Languages`, `Locale follows the page`, `Component`, `Data`, `Customization`, `Database updates` |
| `php artisan configbox:platform:check` | asks the application everything CBX needs from it. A table with the columns Part, What has to be, Result (`right`, `WRONG`, `not checked`) and Found. `--all` lists every check, `--without-database` leaves the database out. Exit code 0 or 1 |
| `php artisan configbox:migrate --status` | the installed and the latest version, pending update scripts, and whether updates are stopped. Exit code 1 when something is pending or stopped, or the database is new |
| `php artisan configbox:engine:status` | which engine runs, and with which ionCube Loader |
| `php artisan configbox:licence:status` | what the stored licence says: state, each add-on, the role of the address, the last check and the last error. It never calls the licence server |
| `php artisan configbox:customization:check` | whether the customization folder still fits this version of CBX. Exit code 1 when something stopped working |
| `php artisan config:show cbx` | *Laravel's own:* every setting of CBX as it is in force |
| `php artisan route:list --name=cbx` | *Laravel's own:* CBX's routes with their names (`cbx.storefront`, `cbx.endpoint`, `cbx.back-office`, …) |
| `php artisan schedule:list` | *Laravel's own:* the entry `cbx-jobs` and when it is due |
| `php artisan queue:failed` | *Laravel's own:* jobs that failed for good, mails of CBX among them |

Each of them only reports, with one difference. `about`, `configbox:platform:check`,
`configbox:migrate --status` and `configbox:customization:check` leave a waiting database update
alone. `configbox:engine:status` and `configbox:licence:status` apply it when they start, as CBX's
other commands do. So ask `configbox:migrate --status` first.

The line "Database updates" of `about` reads one of:

| Value | Means |
|---|---|
| `up to date` | nothing to do |
| `PENDING - run php artisan configbox:migrate` | update scripts wait, or updates are stopped |
| `the component is not installed` | nothing is at the folder `Component` names |
| `not known: <message>` | CBX could not be started or asked. The message is the error's own |

The platform check ends with `This website system gives CBX what it needs.` or with
`<n> of <m> checks found something that is not as CBX needs it.`

`php artisan about --only=cbx` on a store that is in order:

```
  CBX ........................................................................
  Back office ............................ https://your-store.example/cbx-admin
  Component ............................................ vendor/rovexo/cbx-lib
  Customization ............................................ cbx/customization
  Data ........................................................... storage/cbx
  Database updates ................................................ up to date
  Languages .............................................. en-GB, de-DE, en-US
  Locale follows the page ................................................ yes
  Store ....................................... https://your-store.example/shop
  Version .............................................................. 4.2.0
```

`php artisan configbox:platform:check --all` prints one row for each check, with what has to be,
the result and what was found. Three of its rows:

```
  Part                What has to be                Result        Found
  Paths               It can be made                right         Rovexo\CbxLaravel\Platform\LaravelPaths
  Urls                It can be made                right         Rovexo\CbxLaravel\Platform\LaravelUrls
  HostGroups          It can be made                not checked   this host does not have it
```

`not checked` with `this host does not have it` is no fault: it is a part CBX offers to a website
system and Laravel's package does not take.

### Logs

| File | Holds |
|---|---|
| your application's log (`storage/logs/laravel.log` with Laravel's default logging) | exceptions of pages and commands; warnings in CBX's code as `CBX: <message>` with file and line (level warning); `CBX could not send a mail: <message>` |
| `storage/cbx/logs/configbox/configbox_errors.log` | faults inside CBX, with a backtrace |
| `storage/cbx/logs/configbox/configbox_db_errors.log` | a query of CBX that failed |
| `storage/cbx/logs/configbox/configbox_upgrade_errors.log` | every update script's start and end, and a failure's details |
| `storage/cbx/logs/configbox/configbox_warnings.log` | something degraded, the request carried on |
| `storage/cbx/logs/configbox/configbox_deprecated.log` | what a customization still writes the old way |
| `storage/cbx/logs/configbox/configbox_payment.log` and other `configbox_<channel>.log` | their subsystem |

All channels and the rules for rotation: [Logging](../../technical/com_configbox_logging.md).
`storage/cbx` is the setting `data_dir`; the line `Data` of `about` names the folder in force.

---

## 2. Installing and starting

| Symptom | Shows the cause | Fix |
|---|---|---|
| `cbx:host:install` stops with `The CBX component is not at <folder>. Install it with Composer (rovexo/cbx-lib), or name its folder in CBX_DIR.` | `composer show rovexo/cbx-lib` (*Composer's own*) | Install both packages with `composer require rovexo/cbx-laravel --with-all-dependencies` (Platform Guide, section 3). Only a development checkout sets `CBX_DIR` |
| `composer install` does not find `rovexo/cbx-laravel` or `rovexo/cbx-lib` | `composer config repositories.cbx`; where it names `packages/cbx`: `ls packages/cbx` | A store installed from the release file: `packages/cbx` has to hold both archives wherever `composer install` runs. Where the folder was removed, take the packages from Packagist instead (Platform Guide, section 3, "From the release file to Packagist") |
| `cbx:host:install` stops with `The roles of CBX are kept by spatie/laravel-permission, and its settings are missing. Is the package installed?` | `composer show spatie/laravel-permission` | The library is a requirement of the host package. Install with `composer require rovexo/cbx-laravel:<version> --with-all-dependencies` |
| A page or a command ends with `IonCube Loader version 15.0 or higher needs to be installed on your server.` and exit code 199 | `php -r 'echo function_exists("ioncube_loader_version") ? ioncube_loader_version() : "NOT LOADED";'` for the command line; `php artisan configbox:engine:status` | Install the ionCube Loader for that PHP: Deployment, section 3 |
| Commands work, pages fail with the ionCube message, or the other way round | the same check, and `phpinfo()` on a page for php-fpm | The loader is in one of PHP's two ini folders only. It has to be in both, `cli/conf.d` and `fpm/conf.d`, and php-fpm restarted |
| PHP prints at every start `JIT is incompatible with third party extensions that setup user opcode handlers. JIT disabled.` | `php -i` (the values of `opcache.jit`) | Switch the JIT off: `opcache.jit = disable` and `opcache.jit_buffer_size = 0` in an ini file read last |
| An exception `CBX: config/database.php has no connection "<name>". Name one in config/cbx.php (connection) or in CBX_CONNECTION.` | `php artisan config:show cbx.connection`; `php artisan config:show database.connections` | Name a connection that exists, or remove `CBX_CONNECTION` to take the default one |
| An exception `CBX needs MySQL or MariaDB, and the connection "<name>" is <driver>. Name a MySQL or MariaDB connection in config/cbx.php (connection) or in CBX_CONNECTION.` | `php artisan config:show database.default` | CBX runs on MySQL or MariaDB only. Name such a connection in `connection`; your application may keep another database for itself |
| An exception that begins `CBX was not started: the laravel package was made for version <n> of the contracts between CBX and its host, and this CBX has version <m>. Install …` | `composer show rovexo/cbx-laravel rovexo/cbx-lib` | The two packages are of different versions. The sentence ends with which to install. Install both from one release: `composer require rovexo/cbx-laravel:<version> --with-all-dependencies` |
| The platform check says `WRONG` for `getDirCache() can be written to`, `getTmpPath() can be written to` or `getLogPath() can be written to` | the column Found names the folder; `ls -ld` on it | The user of php-fpm and of the console has to write to `storage/cbx`. `php artisan cbx:host:install --no-migrate` makes missing folders |
| The platform check says `WRONG` for `The scripts that the setting use_minified_js asks for are there` (`main.min.js; a checkout has none: switch the setting off there`) | `php artisan configbox:config:get use_minified_js` | The component is a checkout without minified files: `php artisan configbox:config:set use_minified_js 0` and `… use_minified_css 0`. A release package has the files |
| The platform check says `WRONG` for `The site's address is absolute, without a slash at its end` | the line `Store` of `about` | Correct `APP_URL` or `CBX_URL`: `https://www.example.com`, no slash at the end |
| The platform check says `WRONG` for `CBX gets into the database` | `php artisan db:show --database=<connection>` (*Laravel's own*) | The credentials of the connection `connection` names. CBX signs in by itself with them |
| A changed `CBX_…` variable has no effect | `php artisan config:show cbx` | The configuration is cached: `php artisan config:cache` again, or `php artisan optimize:clear`. Or your `config/cbx.php` names the group without the key: a key left out of a group you named no longer reads its variable |

## 3. Database updates

| Symptom | Shows the cause | Fix |
|---|---|---|
| `php artisan migrate` prints `CBX is not set up in this application yet: php artisan cbx:host:install` | `php artisan about --only=cbx` | CBX was never set up here (the component or the tables of the roles are missing). Run `php artisan cbx:host:install` once |
| `php artisan migrate` fails with `CBX's database updates did not go through (exit code <n>). The application's own migrations did. See php artisan configbox:migrate --status, repair, and run php artisan migrate again.` | `php artisan configbox:migrate --status`; `storage/cbx/logs/configbox/configbox_upgrade_errors.log` | Your own migrations went up. Correct what stopped CBX's update (rows below), then run `php artisan migrate` again |
| `configbox:migrate` says `Migration script "<x>" failed: …` and `Updates are now FROZEN (failed_update_detected) so nothing runs on a half-migrated schema. Fix the cause, then: php artisan configbox:migrate:unblock` | `php artisan configbox:migrate --status` shows `Failed script:` and `Error:`; the log above has the details | Correct the cause the error names. Then `php artisan configbox:migrate:unblock`, which answers `Migrations are unblocked.` and `Now run: php artisan configbox:migrate`. `--dry-run` only shows what it would do |
| `--status` says `Updates are FROZEN: a previous run failed (failed_update_detected is set), so no further migrations run.` | the same | The same. `php artisan configbox:migrate --clear-failed-flag` lifts the stop and applies in one go |
| `configbox:migrate:unblock` answers `Nothing to unblock: updates are not frozen.` | `php artisan configbox:migrate --status` | Nothing is stopped. Run `php artisan configbox:migrate` or `php artisan migrate` |
| `--status` says `Another process currently holds the update lock …` | wait, then `--status` again | Another process applies updates right now, for example a second deployment |
| `--status` says `No ConfigBox schema found - a fresh install will be performed on the next run.` on a store that had data | `php artisan config:show cbx.connection`; the prefix of that connection in `config/database.php` | CBX finds no tables of its own in the database of the connection that `connection` names, under that connection's prefix. Correct the connection or its prefix before anything runs `migrate` |
| `about` says `PENDING - run php artisan configbox:migrate` after a deployment | `php artisan configbox:migrate --status` | `migrate` did not run CBX's step. See the next row |
| `php artisan migrate` ends well and CBX's line (`CBX: folders, links and database updates (cbx:host:install)`) is missing | `php artisan config:show cbx.updates` | The step does not run with `CBX_UPDATES_WITH_MIGRATE=false`, for `--pretend`, for a rollback, for `--database=` with another connection than the default, and in a test run without `CBX_UPDATES_IN_TESTS=true`. Run `php artisan cbx:host:install` yourself where it is switched off |
| Tables of your application exist a second time under a table prefix (`cbx_users`, `cbx_migrations`, … with the prefix `cbx_`) | the list of tables of the database | Somebody ran `php artisan migrate --database=` with the connection that `connection` names: it has a table prefix of its own, and Laravel made your application's tables a second time under it. Never use that option with that connection |
| The shop is empty after `migrate:fresh` or `db:wipe` | | Those two commands drop every table of the database, CBX's too. Restore the backup. Keep them off a live shop: `DB::prohibitDestructiveCommands($this->app->isProduction());` in `AppServiceProvider::boot()` |
| `migrate:rollback` did not undo an update of CBX | | CBX's updates have no way back. The way back is the backup of the database and of `storage/cbx` |
| A migration of your own changed one of CBX's tables, and CBX does not see the new column | | CBX remembers which tables and columns there are while its database is up to date. Call `Cbx::get(SchemaReader::class)->forget()` at the end of such a migration (`Rovexo\CbxCore\Framework\Database\Schema\SchemaReader`) |

More on the update system: [Migrations](../../technical/com_configbox_migrations.md) and
[CLI commands](../../technical/com_configbox_cli_commands.md).

## 4. Pages and addresses

| Symptom | Shows the cause | Fix |
|---|---|---|
| `/de/shop` (a language's address) answers 404, `/shop` works | `php artisan route:list --name=cbx.storefront` | The routes are cached from before the language was added: `php artisan route:cache` again (or `php artisan optimize`). The same after a change of `routes.storefront`, `routes.back_office`, `routes.readable`, `routes.language_in_path` or `CBX_FURTHER_LANGUAGES` |
| `/shop/<words>` answers 404, `/shop?view=…` works | `php artisan config:show cbx.routes` | `routes.readable` is `false`, or the routes are cached from when it was |
| Links on a page lead to another host name than the one in the browser | the line `Store` of `about` | CBX writes links from `CBX_URL`, else `APP_URL`, never from the `Host` header. Set the address visitors see, then `php artisan config:clear`. A second name the store answers on goes into `CBX_FURTHER_HOSTS` |
| After a move, links and mails still carry the old address | the line `Store` of `about` | Write the new address into `APP_URL` (or `CBX_URL`), `php artisan config:clear`, then correct **Store Information → Shop Website** in the back office, which invoices and mails print |
| The staff's sign-in or a redirect of Laravel says `http://` behind a proxy that ends HTTPS | | *Laravel's own:* trust the proxy, `$middleware->trustProxies(at: […])` in `bootstrap/app.php`. The package has no setting for it |
| Every visitor has the proxy's address in CBX (the session, geolocation) | **Settings → Data protection → Trusted proxies** in the back office | List the load balancer's or CDN's addresses there. CBX takes `REMOTE_ADDR` and reads `X-Forwarded-For` only from servers on that list |
| A page shows "This page is not available" with status 404 or 410 | the page's line of reason, when CBX gave one | CBX refused the page: a record that is gone, an address that is no page, or a screen of an add-on the licence does not have (section 9). The view is `cbx::unavailable` |
| A page shows "You cannot open this page" with status 403 | the text below: "Please sign in to open it." or "Your account does not have access to it." | Sign in, or give the account the right (a role) for the screen |
| A request of a script (XHR) or an endpoint gets Laravel's plain 403 or 404 instead of that page | | Intended: only page requests on the routes `cbx.storefront`, `cbx.storefront.*` and `cbx.back-office` get the page. Everything else is Laravel's own answer for the status, for your error handling |
| A payment provider's message is refused or never arrives | your web server's access log for `/cbx-api/commerce2payment/webhook` | The address has to answer from the internet for POST without a session. Keep `/cbx-api/*` out of a firewall's and a maintenance page's way, and put no middleware of your own in front. A payment whose message got lost is asked for by `php artisan configbox:payments:poll` |
| A form sent a few seconds after the page loaded gets "502 Bad Gateway" from a proxy in front, within milliseconds, and nginx logs nothing | the proxy's and nginx's timeouts for idle connections | *The web server's own:* nginx closed the idle connection the proxy still used. Let nginx keep idle connections longer than the proxy does (`keepalive_timeout`). The proxy of the development site of CBX for Laravel keeps its connections for 90 seconds, and its nginx has `keepalive_timeout 120s;` |
| A middleware of yours fails on some answers of CBX because the response has no body | | A few tasks answer with PHP's own means and end the request (a payment provider's acknowledgement, a printed invoice, a download). Laravel then gets an `Http\SentResponse` without a body. Do not expect one |
| A feature test (`$this->get('/shop?…')`) reaches CBX without its values | | CBX reads PHP's own `$_GET`, `$_POST` and `$_COOKIE`, not Laravel's request. Test pages over HTTP |
| An embedded view (`<x-cbx::view>`) appears without its styles and scripts, or CBX's session is not kept on your own page | `php artisan route:list --path=<your page>` with `-v` for its middleware | The page's route is not in the group `web`, or the template lacks `<x-cbx::head />` and `<x-cbx::body-end />`. See Extending, section 4 |

## 5. Scripts, styles and links below `/cbx/`

| Symptom | Shows the cause | Fix |
|---|---|---|
| Pages come without styles and scripts; `/cbx/assets/…` answers 404 | `ls -l public/cbx` | The links are missing: `php artisan cbx:host:install --no-accounts --no-migrate` makes them. Or the web server does not follow symbolic links (Deployment, section 2) |
| The same after a restore, in a new release folder, or after `vendor/` or `storage/cbx` got another place as seen from `public/` | `ls -l public/cbx public/cbx/store public/cbx/customer public/cbx/customization public/cbx/docs`: a link that leads nowhere | A link that is there is never corrected, a broken one included. Delete the broken links (the six of Deployment, section 2) and run `php artisan cbx:host:install --no-accounts --no-migrate` |
| The store's pictures are missing, the rest works | `ls -l public/cbx/store/public` and the folder `Data` of `about` | The link leads to another `storage/cbx` than the one in use, or `CBX_DATA_DIR` differs between the web server and the console. One `data_dir` for all, then the row above |
| The back office's frame, the staff's sign-in page or the page for what CBX refuses has no look (`back-office.css`, `pages.css`) | `ls -l public/cbx/host` | The link to the host package's `resources/assets` is missing or broken. The same fix |
| The pictures of the on-screen help are missing | `ls -l public/cbx/docs/admin-guide` | The same fix |
| The browser's console names `main.min.js` or another `.min.` file as not found | `php artisan configbox:platform:check` | The component is a checkout without minified files: `php artisan configbox:config:set use_minified_js 0` and `… use_minified_css 0` |
| After a deployment browsers still use your old `custom.css` or `custom.js` | the address of the file in the page's source: what follows `?version=` | The addresses carry CBX's version, which changes with a release of CBX only. Name the deployment in `CBX_RELEASE` (a build number, a commit, a date) |
| A published view of the package looks wrong after an update | `diff -r resources/views/vendor/cbx vendor/rovexo/cbx-laravel/resources/views` | A published view shadows the package's on every update. Compare your copies in `resources/views/vendor/cbx/` with the new ones, and run `php artisan view:clear` |

## 6. Accounts, sign-in and the back office

| Symptom | Shows the cause | Fix |
|---|---|---|
| An exception `CBX needs a guard that keeps people signed in (a session guard) for its customers. Name one in config/cbx.php, accounts.guard.` | `php artisan config:show auth.guards` | `accounts.guard` (`CBX_GUARD`), or the default guard, is a token guard. Name a session guard |
| An exception `CBX needs users that are an Eloquent model (the driver "eloquent" in config/auth.php) for its customers.` | `php artisan config:show auth.providers` | The guard's provider has to have the driver `eloquent` |
| An exception `CBX needs a user model that implements Authenticatable (as Illuminate\Foundation\Auth\User does); <class> does not.` | the model's class | Let the model extend `Illuminate\Foundation\Auth\User` or implement `Authenticatable` |
| An exception `CBX needs a role model with the trait HasPermissions of spatie/laravel-permission (config/permission.php, models.role); <class> has none.` | `php artisan config:show permission.models` | A role model of your own has to use that trait |
| The staff's sign-in page answers "The e-mail address or the password is not right." to the right password | for an account that exists, `php artisan cbx:account:create <e-mail> --keep-password` ends with `opens the back office` or `shop only`. Mind the spelling: for an address that has no account the command asks for a password and makes one | The page gives the same answer for a wrong password, an unknown address and an account that is no staff, so that it tells nobody who is staff. An account that is `shop only` gets a role that opens the back office: `--role=<title or id>`, or `--administrator` |
| Somebody signed in at the shop opens `/cbx-admin` and is sent to the staff's sign-in page | the same command | The account does not open the back office. The same fix, or sign in with an account of the staff |
| `cbx:account:create` says `No role "<x>". The roles: …` | the list in the message | Name a role by its title or id as listed |
| `cbx:account:create` says `A new account needs a password: answer the question, or name a variable with --password-env.` | | The command ran without a terminal to ask at, or the variable it was given is empty. Put the password into an environment variable and name it: `--password-env=NAME` |
| `cbx:account:create --blocked` says `This application has no column that keeps an account from signing in: name one as `blocked` in user_columns of config/cbx.php.` | `php artisan config:show cbx.user_columns` | Name the column, or add the four columns with `php artisan vendor:publish --tag=cbx-user-columns` and `php artisan migrate` (Extending, section 7) |
| `cbx:account:create --language=…` says `--language takes a tag like de-DE.` | | Write the tag with a hyphen and the region in capitals |
| Your application's own sign-in form refuses an account with a validation error on the e-mail field: "This account confirms its sign-in with a second step. Please sign in on the sign-in page of the shop." | | Intended: an account with an authenticator app signs in where the second step is asked, on CBX's sign-in page. A form of yours that asks for the second step itself sets `accounts.guard_own_form` to `false` |
| After a new `APP_KEY` nobody gets past the code of the authenticator app | `CBX_OLD_SITE_SECRET=… php artisan configbox:secrets:rotate --dry-run` counts the values that still need the old key | The apps' secrets are encrypted with a key derived from `APP_KEY`. `php artisan configbox:secrets:rotate` encrypts them again with the new key and the apps work as before: [Deployment, section 12](com_configbox_laravel_deployment.md#12-backup-and-restore). Passkeys go on working, backup codes are made anew. Only when the old key is gone do people set their app up again; `php artisan cbx:signin:reset <e-mail> --reason="…"` lets somebody in who cannot sign in any more |
| After a new `APP_KEY` payment methods have no keys, a connected service is disconnected, webhooks are refused | the same dry run | Every credential CBX stores is encrypted the same way. Run `php artisan configbox:secrets:rotate` with the old key ([Deployment, section 12](com_configbox_laravel_deployment.md#12-backup-and-restore)). When the old key is gone, enter the credentials again in the back office |
| The only administrator lost every factor | | `php artisan cbx:signin:reset <e-mail> --reason="…"` on the server. It refuses while a colleague could reset the account in the back office |
| After "sign out everywhere", a session on another server lives on for some minutes | your cache store: `php artisan config:show cache.default` | The moment is read through Laravel's cache for five minutes at most. With a cache each server keeps for itself, a session on another server can live that long. Use a cache all servers share |
| A blocked account still has its roles in the list of people but can do nothing | | Intended: while an account is kept from signing in, its roles and the administrator's mark give it nothing, and its API keys are closed with it |
| A request of a script to the back office gets 401 or 403 | | 401: nobody is signed in. 403: the account does not open the back office. A page request (GET) is sent to the sign-in page instead |
| A user your application registers itself gets no customer record in CBX | `php artisan config:show cbx.accounts` | `accounts.sync` is `false`. Then a customer record is made when the person signs in or registers on CBX's own pages |

## 7. Your own code

| Symptom | Shows the cause | Fix |
|---|---|---|
| A class bound in Laravel's container for a contract of CBX is never used | | CBX makes the host's classes itself. Name the class in `host_services`, or put it under `CbxCustom\` in the customization folder (Extending, section 2) |
| A class named in `host_services` is not used | `php artisan config:show cbx.host_services` | A pair counts only when both the contract and the class exist: check the spelling of both. A class under `CbxCustom\` for the same contract comes first. With a cached configuration: `php artisan config:cache` again |
| A template in `cbx/customization/templates/` is not used | the folder and file name against the original in `vendor/rovexo/cbx-lib/views/<view>/tmpl/` | The path is `templates/<view>/<template>.php`, with the names of the original. Check the folder `Customization` of `about`: it is the one CBX reads |
| An observer in `custom_observers/` never runs | the Connectors screen of the back office (`/cbx-admin?controller=adminconnectors`) | A file is loaded only when a published connector row names it. After writing the row straight into the database: `php artisan configbox:cache:clear` |
| A line `CBX: <message>` with a file of the component or of the customization folder appears in your log, the page works | the file and line in the log entry | A PHP warning or notice in CBX's code is logged and the page is answered (`CBX_WARNINGS=log`). In a file of your customization folder, correct the cause. `CBX_WARNINGS=throw` makes Laravel's error page of it, for development |
| A long-running command or a job of your own reads stale records of CBX | | Call `Runner::endWork()` between pieces of work. A queue worker gets it from the package after every job |
| `--live-site` is refused with `--live-site takes the whole address of the store, like https://www.example.com` | | Give the whole address, beginning with `https://` or `http://` |
| A command of an add-on ends with exit code 2 and a line `addon_required: <id>` on the error output | `php artisan configbox:licence:status` | The add-on is not in the licence (section 9) |
| The customization folder stopped fitting after an update of CBX | `php artisan configbox:customization:check` (`--notes` for what still works under an old name) | [Breaking changes](../../customization/cbx_services_breaking_changes.md) and [Upgrading to services](../../customization/cbx_upgrade_to_services.md) |

## 8. Mails, the queue and the scheduler

| Symptom | Shows the cause | Fix |
|---|---|---|
| A mail of CBX does not arrive | your application's log: `CBX could not send a mail: <message>` | The message is your mailer's. Check `config/mail.php` and `mail.mailer` (`CBX_MAILER`): CBX sends through your application's mailer |
| With `CBX_MAIL_QUEUE=true` no mail leaves | `php artisan queue:failed`; whether a worker runs | Start a worker (`php artisan queue:work`). With `CBX_MAIL_QUEUE_NAME` set, the worker has to take that queue (`--queue=`), with `CBX_MAIL_QUEUE_CONNECTION` that connection |
| A mail is among the failed jobs | `php artisan queue:failed`; the log has `CBX could not send a mail: <message>` with the subject | It was tried `mail.tries` times, `mail.backoff` seconds apart. Correct the cause, then `php artisan queue:retry <id>` (*Laravel's own*). Its files are still in `storage/cbx/tmp/mail-queue/` |
| The worker runs on another machine than the web server, or with another `data_dir` | `ls storage/cbx/tmp/mail-queue/` on the worker's machine; the line `Data` of `about` on both | Not supported: the files of a waiting mail (an invoice, a quote) are copied to `storage/cbx/tmp/mail-queue/<id>/`, and the worker needs that folder. The same disk and the same `data_dir` for both |
| Waiting mails fail after a new `APP_KEY` | `php artisan queue:failed` | A waiting mail is encrypted with the key. Let the queue run empty before the key changes: `php artisan queue:work --stop-when-empty` |
| A worker still sends with old code after a deployment | | *Laravel's own:* `php artisan queue:restart` in every deployment |
| With `QUEUE_CONNECTION=sync` mails leave during the request although `CBX_MAIL_QUEUE=true` | `php artisan config:show queue.default` | Intended: the `sync` connection runs a job at once |
| Recurring jobs do not run: webhooks wait, payments stay open, reminders do not come | `php artisan schedule:list` shows `cbx-jobs`; the server's crontab | The application's cron line is missing: `* * * * * cd /var/www/your-app && php artisan schedule:run >> /dev/null 2>&1`. See the Admin Guide's [Schedule the recurring scripts](../../admin-guide/getting-started/schedule-the-recurring-scripts.md) |
| `schedule:list` has no entry `cbx-jobs` | `php artisan about --only=cbx` | The component is not installed (`the component is not installed`): the package then adds nothing |
| Jobs do not run during a long maintenance | `php artisan up` | *Laravel's own:* a scheduled entry does not run while the application is down, and a worker takes no job unless started with `--force` |

## 9. The licence and add-ons

`php artisan about` has no line for the licence. Ask CBX:

```bash
php artisan configbox:licence:status
```

Its lines on a store with a licence (the words in angle brackets come from the licence server):

```
 State         : active
 Enforced      : yes
 Server        : <the licence server's address>
 Site          : https://your-store.example
 Identity      : site-<a hash>
 Domain role   : <the role the licence server gave this address>
 Dev mode      : off
 Catalog       : editable
 Licence       : active, term 2026-01-01 to 2027-01-01
 Token expires : 2027-01-02 00:00 UTC
 Add-on portal : licensed (<how it was bought>, until 2027-01-01)
 Add-on ai     : not licensed
 Add-on bom    : not licensed
 Last check    : 2026-12-30 00:32 UTC
```

| Symptom | Shows the cause | Fix |
|---|---|---|
| A page of an add-on in the shop answers "This page is not available" (404). In the back office the add-on's screen shows a note in its place, and its menu entry reads **Not in your licence** | `php artisan configbox:licence:status`: the add-on's line | The add-on is not in the licence for this address. The back office's screen **Licence and add-ons** says how to get it: [Your licence and add-ons](../../admin-guide/settings/your-licence-and-add-ons.md) |
| The HTTP API answers 403 with the code `ADDON_REQUIRED` | the answer's `addon` and `reason` | The same |
| The add-ons paused, the shop runs | `php artisan configbox:licence:status`: the last check and the last error | When the check with the licence server has failed for some days, the add-ons pause until the next successful one (the Admin Guide's article above has the times). The server has to reach the licence server. `php artisan configbox:licence:refresh --force` checks now, and **Check now** on the licence screen does the same |
| `configbox:licence:refresh` prints `NOT_READY` | the message says what is missing | No address is recorded yet (no web request has reached the site) or no licence key is entered. Open a page of the site, enter the key in the back office |
| After copying the store to another address, the add-ons are off there | `php artisan configbox:licence:status`: the role of the address | A copied database at another address is another installation. See Deployment, section 14, and the Admin Guide's article above for test addresses |
| On the console the licence still belongs to the old address after a move | | The console uses the address the site's web requests recorded, not `--live-site` or `CBX_URL`. Set `APP_URL` (or `CBX_URL`), `php artisan config:clear`, and open a page of the site once |
| A second host name of `CBX_FURTHER_HOSTS` needs no licence of its own | | Intended: a store that answers on several names is one installation. The licence is for the main address (`CBX_URL`, else `APP_URL`) |

How the licence works inside: [Licensing](../../technical/com_configbox_licensing.md).

## 10. Tests

| Symptom | Shows the cause | Fix |
|---|---|---|
| A test run with `RefreshDatabase` empties the shop | `DB_DATABASE` in `phpunit.xml` | Give Laravel's tests a database of their own. `RefreshDatabase`, `migrate:fresh` and `db:wipe` on the shop's database drop CBX's tables with yours |
| CBX's tables are missing in a test run that wipes the database | `php artisan config:show cbx.updates` | CBX's updates do not run with `migrate` in a test run. `CBX_UPDATES_IN_TESTS=true` switches them on |
| From the second test on: "Failed opening bootstrap/app.php" | `composer show intervention/image geoip2/geoip2 ezyang/htmlpurifier` | CBX's libraries are missing as Composer packages, so CBX registers a second Composer loader. They are requirements of the host package: install it with `--with-all-dependencies` |
| A warning in CBX's code fails a test | `php artisan config:show cbx.warnings` | `CBX_WARNINGS=throw` gives CBX Laravel's rule. With `log`, the default, a warning is logged and the page is answered |
| The routes below `/cbx-test` answer on a site | `php artisan config:show cbx.test_routes` | `CBX_TEST_ROUTES` is on. It is for test systems only: never on a shop |

## 11. When nothing here fits

1. Run the three commands of the TL;DR and read your application's log and
   `storage/cbx/logs/configbox/configbox_errors.log` for the moment of the failure.
2. `php artisan optimize:clear` empties Laravel's caches and CBX's own. It runs
   `configbox:cache:clear`, which applies a waiting database update when it starts: look with
   `configbox:migrate --status` first. Try the page again before you cache anew.
3. Compare with the [Deployment](com_configbox_laravel_deployment.md) checklist.
4. The component's guides cover what is the same on every platform:
   [CLI commands](../../technical/com_configbox_cli_commands.md),
   [Migrations](../../technical/com_configbox_migrations.md),
   [Logging](../../technical/com_configbox_logging.md) and the
   [Admin Guide](../../admin-guide/README.md).
