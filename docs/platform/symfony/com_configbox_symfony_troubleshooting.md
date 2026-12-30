# CBX on Symfony — Troubleshooting

> **Audience:** developers and operators of a Symfony application with CBX, and AI agents that debug
> one · **Scope:** what you see, what it means and what to do — the installation, addresses and links,
> public files, forms and tokens, sign-in, scheduled jobs, database updates, ionCube, mail, caches, the
> profiler panel; and where the logs are · **Last reviewed:** 2026-12-30

Each table on this page reads the same way: what you see, what it means, what to do. Only symptoms the
bundle's code or its own documentation describe are listed. Start with the first checks: they answer
most questions. The page holds for CBX 4.2.0, the first version for Symfony.

---

## 1. First checks

Run these on the server, in the application's folder, in the environment the website runs in:

```bash
bin/console configbox:platform:check        # does the application give CBX what it needs? --all lists every check
bin/console configbox:migrate --status      # is a database update pending, or did one fail?
bin/console debug:router | grep cbx_        # are the bundle's routes there, one cbx_page.<locale> per language?
bin/console debug:config cbx                # the settings as the application reads them
bin/console lint:container                  # are the services put together correctly?
```

Then look into the logs:

| Log | Where | What is in it |
|---|---|---|
| The application's log, channel `cbx` | Where your logger writes | Every line CBX logs, and the bundle's own: a mail that was not sent, a cache that was not emptied, a scheduled run that failed |
| CBX's own log files | `var/cbx/logs/configbox/` (`<work_dir>/logs/configbox/`) | One file per channel: `configbox_errors.log`, `configbox_warnings.log`, `configbox_upgrade_errors.log` and others. The back office shows them |
| PHP's error log | Where PHP writes | The bundle's errors and warnings, as `CBX error: …`, only in an application without a logger |

- An error message that CBX shows a visitor ends with an identifier. The same identifier is in the log
  line (`identifier` in the context of the application's log).
- With `cbx.log_files: false` there are no files of CBX: the application's log is the only one.
- `debug` lines exist only while the application runs in debug mode.
- In development the profiler panel "CBX" shows what CBX did in one request
  ([section 11](#11-the-profiler-panel)).

## 2. The installation and the start

| What you see | What it means | Do |
|---|---|---|
| `There is no extension able to load the configuration for "cbx"` | The bundle is not registered, and `config/packages/cbx.yaml` names its settings | Add `Rovexo\CbxSymfony\CbxSymfonyBundle::class => ['all' => true],` to `config/bundles.php`. Register one of the bundle's two classes (`CbxSymfonyBundle`, `CbxBundle`), not both |
| `Interface "Rovexo\CbxCore\Framework\Platform\Host" not found` | The application's autoloader does not know CBX | Install `rovexo/cbx-lib` with Composer: `composer require rovexo/cbx-symfony` installs both |
| Composer does not find `rovexo/cbx-symfony` or `rovexo/cbx-lib` | Composer does not reach Packagist. Or, with the downloaded file: the folder with the two archives is not there, or is not named as a repository | With the downloaded file, unpack it into `packages/cbx` and run `composer config repositories.cbx artifact packages/cbx` ([Quick start](com_configbox_symfony_quickstart.md#2-where-the-packages-come-from)). The folder has to be there wherever `composer install` runs |
| `CBX needs a MySQL or MariaDB database. Set cbx.database_url …` | There is no `DATABASE_URL`, or it is for another database system | Set `DATABASE_URL`, or `cbx.database_url`, to an address that begins with `mysql://` ([Configuration](com_configbox_symfony_configuration.md#3-the-database)) |
| `CBX was not started: the symfony package was made for version …` | The bundle and CBX are of releases whose contracts differ | Install the two packages of one release: `composer update rovexo/cbx-symfony rovexo/cbx-lib` |
| `cbx:host:install` wrote the two config files and says `In production: bin/console cache:clear, then this command again` | The application reads new files in `config/` with its next start; in production they are part of the cache | `rm -rf var/cache/prod`, `bin/console cache:clear`, then `bin/console cbx:host:install` again |
| `… exists and is no link. Move it away and run the command again.` | A real folder or file stands where `cbx:host:link` wants a link below `public/cbx` | Move it away and run the command again |
| `The bundle's styles and scripts are not below the public folder. Run bin/console assets:install.` | Step 2 of `cbx:host:install` could not publish the bundle's files | `bin/console assets:install` |
| `CBX's tables are not up to date. See the message above, then run the command again.` | An update script failed in step 4 of `cbx:host:install` | [Section 7](#7-a-failed-database-update) |
| A first installation runs old update scripts and fails | A table of one of CBX's families (`<prefix>cbx_…`, `<prefix>configbox_…`, `<prefix>cbcheckout_…`) was in the database before CBX | Start from a database without such tables, or set `cbx.table_prefix` before the first installation. Never name tables of your own so |
| `cbx:host:install` ends with an error after "the check" | `configbox:platform:check` found an answer of the application that is wrong | `bin/console configbox:platform:check --all` names the check. Look at the classes named under `cbx.services` and in the customization folder's `CbxCustom\Framework\Platform\` first |
| `The tables for accounts are not there. Run bin/console cbx:host:install first.` | `cbx:account:create` ran before the installation, or the installation ran with `--no-accounts` | `bin/console cbx:host:install` |
| A note of `cbx:host:install` about languages | `framework.default_locale` is not the shop's main language (the first of `cbx.languages`) | Set both to the same language, unless you want your own pages in one language and the shop in another |
| A changed setting under `cbx` has no effect in production | Symfony's cache holds the settings | `bin/console cache:clear` |
| `cache:clear` said OK in a deployment script, and the new route or setting is still unknown | Symfony leaves a cache alone that was made in the same second: Composer's own `cache:clear` had just run | In scripts: `rm -rf var/cache/prod` before `bin/console cache:clear` |
| After a deployment the website still answers from the old files | PHP's opcache | Reload PHP-FPM after every deployment |
| The container does not build, and the message names `cbx.cache_pool` | The pool does not exist, is no cache pool, or `symfony/lock` or `framework.lock` is missing | The message says which ([Configuration](com_configbox_symfony_configuration.md#9-the-cache-pool)) |
| A service of your own is ignored although it is defined under the bundle's class name | The bundle's routes, tags and services name the id (`cbx.…`), not the class | Decorate the id: `decorates: cbx.controller.shop`. Then `bin/console debug:container cbx.controller.shop` names your class and `bin/console lint:container` is clean |
| A class named under `cbx.services` does not get a service of your application in its constructor | CBX's container makes these classes, not Symfony's | List the service's id under `cbx.application_services` and ask `SymfonyServices` for it ([Extending](com_configbox_symfony_extending.md#3-a-class-of-your-own-behind-a-contract)) |

## 3. Addresses and links

| What you see | What it means | Do |
|---|---|---|
| `/shop`, `/cbx-admin` or `/cbx-api/…` answers 404 from Symfony ("No route found") | The bundle's routes are not imported, or the cache is from before the import | Check `config/routes/cbx.yaml` (`resource: '@CbxBundle/config/routes.php'`), then `bin/console cache:clear`. `bin/console router:match /shop` has to answer `cbx_page` |
| Every address but the start page answers 404 from the web server | The web server does not hand the request to `public/index.php` | The rewrite rule of every Symfony application ([Switch on URL rewriting](../../admin-guide/getting-started/switch-on-url-rewriting.md)) |
| `/.well-known/…` answers 403 or 404 on nginx | A rule of the web server refuses every address that begins with a dot | A block for `/.well-known/` before that rule (the same page) |
| A page of the shop answers 404 or 410 in your layout, with CBX's text | CBX has no page for these words (404), or the record is not shown any more (410) | This is CBX's answer, not a fault. The template is `@Cbx/unavailable.html.twig` |
| `/de/shop` answers 404 | `de` is not a language of `cbx.languages`, or the cache is from before the change | Add the language, then `bin/console cache:clear`. `bin/console debug:router \| grep cbx_` lists `cbx_page.<locale>` for every language |
| `Unable to generate a URL for the named route "cbx_page_in_language"` (or `cbx_page_by_path_in_language`, `cbx_endpoint_in_language`) | A template or a class written for an earlier state of the bundle | Take `_in_language` off the name and pass `_locale`: `path('cbx_page', {_locale: 'de', view: 'cart'})` |
| CBX's links leave out the `prefix` or the `host` of the import | The application does not import the bundle's routes file, but writes routes of its own to the bundle's controllers under other names. CBX then puts links together from `storefront_path`, `storefront_paths` and `back_office_path` | Import `@CbxBundle/config/routes.php` with the `prefix` or `host` on the import, or keep the bundle's route names in your own file. A class behind `Urls` that overrides `writeForStorefront()` calls `generate()` to follow the routes |
| The shop's address in one language is not what you want | Every language but the first has its locale in front of `storefront_path` | `cbx.storefront_paths: { de: /de/laden }` |
| A language switch leads to a page with the other language's locale and the old words | The router keeps the words of the page that is shown | Nothing: CBX sends the visitor on to the words of that language with 301 |
| An address written by a route of your own to `CbxController::page` is not sent on to words | Such an address is never sent on | This is on purpose |
| Links in mails, or written on the console, have no host or the wrong one | The console has no request | Set `DEFAULT_URI`, or pass `--live-site=https://www.example.org` to the command |
| CBX's links keep `/index.php` | The request came under `/index.php/…`; every link of the router keeps it | Use the rewrite rule, so that addresses have no `/index.php` |
| The licence counts two installations | The website answers under more than one name | Set `cbx.installation_url` to the one that counts |
| A payment provider's messages do not arrive | `/cbx-api/commerce2payment/webhook` has to answer POST requests from the internet without a session | Keep `/cbx-api/…` out of a firewall's or a maintenance page's way |

## 4. Public files, styles and a CDN

| What you see | What it means | Do |
|---|---|---|
| The back office or the staff's sign-in page has no design | `public/bundles/cbx/` is missing or old | `bin/console assets:install` |
| CBX's scripts, styles or pictures answer 404 | The links below `public/cbx` are missing, or CBX's folder moved | `bin/console cbx:host:link` |
| After an update the back office's frame has the old styles or scripts | With copied files (no symlinks) an update leaves the old copies in `public/bundles/cbx` | `bin/console assets:install` with every update |
| A changed file of the customization folder's `assets` is not fetched | The browser's cache. CBX puts its version behind every script and stylesheet, and that did not change | Define a function `getReleaseNumber(): string` in a file that is loaded with every request (for instance one named under `autoload.files` in `composer.json`). Its answer is added to the version; raise it with every change |
| After a change of `framework.assets` (a CDN on or off), some pictures still have the old address | CBX's cache keeps products with the addresses of their pictures | `bin/console configbox:cache:clear`, or `bin/console cache:clear` |
| With a CDN, the browser does not load CBX's scripts or fonts | CBX's scripts are ES modules: a browser fetches a module from another address only when that address answers with `Access-Control-Allow-Origin` for the site | Set the header at the CDN, also for fonts. Or keep CBX's files on the site with an asset package named `cbx` ([Deployment](com_configbox_symfony_deployment.md#9-a-cdn)) |
| With a CDN, a new product picture answers 404 | The CDN is filled at deployments only; `store/public` and `customer/public` change while the shop runs | A CDN that fetches from the site, or CBX's files on the site with a package named `cbx` |
| With `json_manifest_path` and `strict_mode`, CBX's files stay at the site | The manifest knows none of CBX's files | Nothing: this is how the bundle handles it |
| The page loads two import maps, and scripts fail | AssetMapper's import map and CBX's are not merged | Keep AssetMapper's `importmap()` out of the layout CBX's pages use, or give those pages a layout of their own |

> A shop behind a real CDN is **not checked**. The rows above are what the bundle's documentation says
> to expect.

## 5. Forms and tokens: 403

| What you see | What it means | Do |
|---|---|---|
| A form of the staff's pages (sign-in, "Sign-in security", sign-out) answers 403 | The hidden field `_token` is missing, the session is gone, or Symfony cleared its tokens when somebody signed in at a firewall | Open the page again. In a copied template keep the hidden field `_token` |
| A form of CBX answers 403 with `The token of the form is not valid any more. Load the page again.` | The application has Symfony's CSRF protection, and the form's field `_csrf_token` carries a token of an earlier session | Load the page again. A page that was open during a sign-in at a firewall shows this once |
| A script of the back office gets 401 or 403 as JSON | Nobody is signed in, or the account is no staff | Sign in again. This is on purpose |

The token `cbx` as a stateless token id (`framework.csrf_protection.stateless_token_ids`) is **not
checked**.

## 6. Sign-in

| What you see | What it means | Do |
|---|---|---|
| Somebody signs in at the shop, but not at `/cbx-admin/sign-in` | The account has no role for the back office and is no administrator | Give it a role in CBX's screen "Permissions", or `bin/console cbx:account:create anna.berger@example.org --administrator --keep-password` |
| There is no administrator at all | The first one is made on the console | `bin/console cbx:account:create anna.berger@example.org --administrator` |
| A password is refused as too short | The bundle's accounts need 8 characters or more, and the store's password rules apply | A longer password |
| Authenticator apps stopped working for everybody, and the payment methods have lost their keys | `APP_SECRET` changed. Everything CBX stores encrypted is encrypted with a key made from it | `bin/console configbox:secrets:rotate` with the old value of `APP_SECRET`: the values are encrypted again and work as before ([Deployment](com_configbox_symfony_deployment.md#a-new-app_secret)). Do not type the keys in again first. Sign-in backup codes stay lost: people make new ones. If the old value is lost, every key is entered again and every person sets the app up again |
| A member of staff lost every way of the second step | | "I have none of these any more" on the sign-in page; a colleague resets the sign-in under "Permissions"; the only administrator is reset on the server with `bin/console cbx:signin:reset` ([Console commands](../../technical/com_configbox_cli_commands.md)) |
| Somebody is signed in on CBX's pages, but your firewall sees an anonymous visitor | Without the bundle's authenticator a sign-in on CBX's pages is for CBX only | Add `cbx.security.account_authenticator` and the provider `cbx.security.user_provider` to the firewall ([Configuration](com_configbox_symfony_configuration.md#14-security-firewall-user-provider-password-hasher)) |
| An account with a second step is sent from your own sign-in form to the shop's sign-in page | The user checker `Rovexo\CbxSymfony\Security\SecondStepChecker` does this: your form asks for the password alone | This is on purpose. To have no second step at all: `cbx.account_security: false` |
| After a change of the password hasher, nobody can sign in | Another algorithm than `auto` reads the earlier hashes only with `migrate_from` | Add `migrate_from` to the hasher of `Rovexo\CbxSymfony\Security\AccountUser`, or go back to `auto` |
| The limit on sign-in tries stops everybody at once, and every visitor has the same country | Behind a proxy, every visitor has the proxy's address | Set `framework.trusted_proxies` and `framework.trusted_headers` |
| An account made by your own code is no customer in CBX | CBX keeps a customer record per account and was not told | Call `AccountEvents::stored()` after storing ([Extending](com_configbox_symfony_extending.md#9-your-own-users)) |

## 7. A failed database update

A request never updates the database. Updates run with `bin/console cbx:host:install`, or with
`bin/console configbox:migrate` alone. A script that fails freezes every further update, so that
nothing runs on a half-changed structure.

```bash
bin/console configbox:migrate --status       # what is pending, and whether updates are frozen. Changes nothing
```

1. Read what failed: the command's own message, and
   `var/cbx/logs/configbox/configbox_upgrade_errors.log`.
2. Correct the cause.
3. Lift the freeze and run the rest:

   ```bash
   bin/console configbox:migrate:unblock --dry-run     # says what it would do
   bin/console configbox:migrate:unblock
   bin/console configbox:migrate
   ```

4. `bin/console configbox:migrate --status` ends with the exit code 0 when nothing is pending.

| What you see | What it means | Do |
|---|---|---|
| The back office's dashboard names a failed update | The freeze is on | The steps above |
| `configbox:migrate` says another process holds the update lock | Two deployments, or two servers, run the update at once | Wait for the first; run the update from one place |
| The new version's screens fail on a missing column or table | The files are new, the database is not: `cbx:host:install` did not run | Run it with every deployment |
| A new column that a migration of your own added to one of CBX's tables is not seen | CBX kept what it read about the table | `bin/console configbox:cache:clear` |

All options of the two commands, and what `--skip-version` and `--track` are for:
[Console commands](../../technical/com_configbox_cli_commands.md).

## 8. Scheduled jobs do not run

**How to tell.** The back office's dashboard has a "Health" list. It shows "Scheduled jobs - … are not
running" and names the jobs
([Schedule the recurring scripts](../../admin-guide/getting-started/schedule-the-recurring-scripts.md)).
On the server:

```bash
bin/console cbx:scheduled:run -v       # "Ran: …", "Nothing was due." or "Another run is still going: nothing done."
bin/console debug:scheduler cbx        # with Symfony's Scheduler: every 1 minute, RunScheduledWork
```

| What you see | What it means | Do |
|---|---|---|
| The command works by hand, and the dashboard still says the jobs do not run | Nothing calls it every minute | The cron line, in the crontab of the user the website runs as, or a worker for `scheduler_cbx` ([Deployment](com_configbox_symfony_deployment.md#6-scheduled-work)) |
| `debug:scheduler cbx` knows no schedule | `symfony/scheduler`, `symfony/messenger` or `symfony/process` is missing | `composer require symfony/scheduler symfony/messenger symfony/process` |
| The schedule is listed and nothing runs | Nothing is sent until a worker consumes the transport | `bin/console messenger:consume scheduler_cbx`, kept alive as your other workers |
| An `error` line `CBX's scheduled work ended with code …` in the channel `cbx`, and an exception in the worker | The run the worker started failed | The line holds what the command said. Run `bin/console cbx:scheduled:run -v` by hand in the worker's environment |
| `Another run is still going: nothing done.` for a long time | A run holds the lock file `<work_dir>/tmp/scheduled-run.lock` | Wait for the run. A run may take up to an hour under the Scheduler |
| After a deployment the worker runs old code | A worker keeps the code it started with | `bin/console messenger:stop-workers` at every deployment |
| With several servers a job runs twice in one minute | Without `symfony/lock` and a shared lock store every worker sends the tick; the command's lock file holds on one server only | One cron line on one server, or `symfony/lock` with a store all servers share. Several workers with a shared lock store are **not checked** |
| Mails or links written by a job have no host | The console has no request | `DEFAULT_URI` |

## 9. ionCube

CBX's core is encoded. PHP needs the ionCube Loader, 13 or later: 14 for PHP 8.3, 15 for PHP 8.4,
15.5 for PHP 8.5.

| What you see | What it means | Do |
|---|---|---|
| The website works, and `bin/console` fails | The command line's PHP has no loader | `php -v` has to name the loader. Install it for the command line's PHP too |
| The console works, and the scheduler's worker fails to run CBX's work | The worker starts the console with the PHP it runs with itself, and that PHP has no loader | Run the worker with a PHP that has the loader |
| PHP was updated, and CBX does not start any more | The loader is older than that version of PHP needs | Install the loader version named above, for the web server's PHP and the command line's |
| What one request did shows in another one | A worker runtime keeps PHP alive between requests, and CBX keeps the state of a request in memory | Use PHP-FPM or Apache's module. FrankenPHP's worker mode, RoadRunner and Swoole are **not supported** |

`bin/console configbox:engine:status` says which loader version the console runs CBX's core with.

## 10. Mail and caches

| What you see | What it means | Do |
|---|---|---|
| No mail arrives | No mailer, a wrong `MAILER_DSN`, or no sender | The log channel `cbx` has an `error` line `A mail of CBX was not sent: …`. Set `MAILER_DSN`, and a sender in CBX's settings or in `cbx.mail_from_address` |
| `cache:clear` succeeds, and the log channel `cbx` has the line `CBX's own cache was not emptied with cache:clear, because CBX could not start: …` | CBX could not start (no database yet, as in the build of an image), so its caches were left as they are | Nothing at a build. On a server, the line names the reason |
| The log channel `cbx` has the warning `CBX's own cache could not be emptied with cache:clear. Try bin/console configbox:cache:clear.` | CBX started, and the purge did not succeed | `bin/console configbox:cache:clear` |
| The first pages after `cache:clear` are slow | `cache:clear` empties CBX's caches too; the first requests fill them again | Nothing. To keep CBX's caches, decorate `cbx.cache_clearer` |
| A purge of CBX's cache frees no room in the cache pool | With `cbx.cache_pool` a purge starts a new generation; old entries end by themselves, after 30 days at most | `bin/console cache:pool:clear cache.cbx` (the pool's own name) |
| With several web servers, the servers show different states | CBX's cache is in files on each server | `cbx.cache_pool` with a pool and a lock store all servers share. The application has to be in the same folder on every server |

## 11. The profiler panel

| What you see | What it means | Do |
|---|---|---|
| There is no panel "CBX" | The application has no profiler (`symfony/web-profiler-bundle`), or it is off in this environment | The panel needs no setting of its own. Without the profiler none of it exists |
| The tab "Statements" has a number and no list | The list of single statements follows the store's setting "Enable profiling for selection XHR calls" | Back office, Settings, "Analysis and Debugging". The setting is off by default |
| CBX's statements are not in Doctrine's panel | CBX has its own connection | Look at the panel "CBX" |
| The tab "Events" lists an event that was never given to a listener | Nobody in the application listens to `cbx.<name>` | Nothing. The tab counts the application's listeners, not CBX's own observers |

## 12. Things that are on purpose

These look like faults and are not:

- **In production, new or changed files in `config/` need `cache:clear`**, also the two files of the
  installation.
- **A request never updates the database.** Until `cbx:host:install` ran, CBX works on the structure it
  finds.
- **`cache:clear` empties CBX's caches. `configbox:cache:clear` does not empty Symfony's.**
- **CBX does not see what the application has not committed**, and the other way round: they are two
  connections. A transaction of Doctrine does not cover what CBX writes.
- **`doctrine:schema:drop --full-database` and `doctrine:database:drop` take CBX's tables too.** The
  schema filter hides the tables from `doctrine:schema:update` and `doctrine:migrations:diff` only.
- **CBX sets and reads its own cookies.** A listener of yours that encrypts or signs every cookie
  breaks them.
- **The back office speaks the language of the account**, not of the address. The console speaks the
  main language.
- **A command of CBX wins over a command of the application with the same name.**
- **The private halves of the data folders are never below `public/`.** Invoices and uploads cannot be
  fetched by address, without a rule of the web server.
- **An encrypted database connection that is verified against a certificate is not checked**, nor is a
  database server that accepts encrypted connections only. Try both on your own server
  ([Configuration](com_configbox_symfony_configuration.md#3-the-database)).

---

## See also

- [Platform guide](com_configbox_symfony_platform_guide.md) — the overview of CBX on Symfony
- [Quick start](com_configbox_symfony_quickstart.md) — the installation, step by step
- [Configuration](com_configbox_symfony_configuration.md) — every setting
- [Deployment](com_configbox_symfony_deployment.md) — production, updates, scheduled work, a CDN
- [Extending](com_configbox_symfony_extending.md) — how an application changes CBX
- [Console commands](../../technical/com_configbox_cli_commands.md) — `configbox:migrate`, `configbox:migrate:unblock`, `configbox:platform:check`, `cbx:signin:reset`
- [Update CBX](../../admin-guide/getting-started/update-cbx.md) · [Schedule the recurring scripts](../../admin-guide/getting-started/schedule-the-recurring-scripts.md) · [Switch on URL rewriting](../../admin-guide/getting-started/switch-on-url-rewriting.md)
- In the package: `vendor/rovexo/cbx-symfony/docs/architecture.md`, "Where to look when ..."
