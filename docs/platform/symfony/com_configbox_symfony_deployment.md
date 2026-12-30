# CBX on Symfony — Deployment

> **Audience:** developers and operators who put a Symfony application with CBX on a production
> server, and AI agents that write its deployment · **Scope:** the order of commands for a deployment
> and for an update of CBX, what travels with the code and what stays on the server, the web server
> and PHP, scheduled work, a CDN, several web servers, environments · **Last reviewed:** 2026-12-30

A Symfony application with CBX is deployed like any Symfony application, with four things more: the
folder Composer installs CBX from, one command that runs with every deployment
(`bin/console cbx:host:install`), one data folder that has to last, and one line for the scheduled
work. This page has them in the order a deployment needs them. It holds for CBX 4.2.0, the first
version for Symfony. The first installation is in the [Quick start](com_configbox_symfony_quickstart.md).

---

## 1. The short version

**Every deployment**, on the server, in the application's folder:

```bash
composer install                  # from the downloaded file: needs packages/cbx (section 2)
bin/console assets:install        # the bundle's own styles and scripts into public/bundles/cbx
bin/console cbx:host:install      # folders, links, the bundle's tables, CBX's database updates, the check
rm -rf var/cache/prod
bin/console cache:clear           # Symfony's cache and CBX's own caches
```

Then reload PHP-FPM, and start the scheduler's worker again if you use one
([section 6](#6-scheduled-work)).

| Rule | Why |
|---|---|
| Run `cbx:host:install` with **every** deployment | It changes nothing that is there already, and it is what brings CBX's database up to date. A request never updates the database |
| Keep visitors out while the commands run, the way your website does it for its own deployments | Until `cbx:host:install` has run, the new files work with the old database |
| `rm -rf var/cache/prod` before `cache:clear` in a script | Symfony leaves a cache alone that was made in the same second. Composer's own `cache:clear` may just have run |
| Reload PHP-FPM at the end | PHP's opcache looks at a file again only every `opcache.revalidate_freq` seconds, and never where `opcache.validate_timestamps` is off |

**`cbx:host:install` works with the container Symfony has at that moment.** In an application made
from Symfony's skeleton, Composer builds it anew at the end of `composer install` (the script
`cache:clear`). Where your application has no such script, or a file in `config/` changes after
Composer ran, run the two cache lines before `cbx:host:install` as well.

The order above is the one an update is tested with on a real site
([section 7](#7-an-update-of-cbx)).

## 2. What travels with the code

| Path | In the repository? | Notes |
|---|---|---|
| `config/routes/cbx.yaml`, `config/packages/cbx.yaml`, the bundle's line in `config/bundles.php` | yes | In production nothing writes them for you at a deployment that has them already |
| `cbx/customization` | yes | The store's templates, texts, styles and classes |
| `templates/bundles/CbxBundle/`, your classes named in `cbx.services` | yes | Your application's own code |
| `packages/cbx` | see below | Only where CBX was installed from the downloaded file: the two archives Composer installs CBX from |
| `cbx/data` | **no** | [Section 3](#3-what-stays-on-the-server-between-releases) |
| `var/cbx`, `public/cbx` | no | Made on the server |

**Installed from Packagist**, CBX needs nothing here: `composer install` fetches both packages as it
fetches every other one, and `composer.lock` names their version.

**Installed from the downloaded file, `packages/cbx` has to be there wherever `composer install`
runs.** Composer installs CBX from it, without a network. The two archives of one version are about 75 MB together, which is more than some
Git hosts take in a plain repository. Choose one:

- commit the folder with **Git LFS** (`git lfs track "packages/cbx/*.zip"`), or
- keep it **out of Git** (`/packages/cbx` in `.gitignore`) and let the deployment put the archives
  there before `composer install` — from your artifact store, or by unzipping the download again;
- a plain commit is fine where your Git host allows files of that size.

The archives of an older version can be deleted once no deployment and no rollback needs them.

## 3. What stays on the server between releases

| Folder | Setting | Keep it? | What is in it |
|---|---|---|---|
| `cbx/data` | `cbx.data_dir` | **Yes. Back it up together with the database** | The store's and the customers' files: product pictures, quotes, invoices, uploads, keys |
| `cbx/customization` | `cbx.customization_dir` | It comes with the code | |
| `var/cbx` | `cbx.work_dir` | Not needed | CBX's cache, temporary files and its own log files. Everything in it can be made again; keep it if you want the log files of earlier releases |
| `public/cbx` | `cbx.public_dir`, `cbx.public_path` | Not needed | Links only. `cbx:host:link` makes them again |
| `public/bundles/cbx` | | Not needed | `assets:install` makes it again |

**A deployment that puts every release into a new folder** has to keep `cbx/data` outside the release.
Name the place in the settings:

```yaml
# config/packages/cbx.yaml
cbx:
    data_dir: '/var/www/your-site/shared/cbx-data'
```

The links below `public/cbx` are relative and are made anew by `cbx:host:install` in every release.

### Writable folders

`cbx:host:link` (step 1 of `cbx:host:install`) makes these folders. CBX writes into them from the
website's PHP and from the console, so the users of both have to be able to write there:

| Folder | What is written |
|---|---|
| `<work_dir>/cache` | CBX's cache, unless `cbx.cache_pool` names a pool |
| `<work_dir>/tmp` | Temporary files, and the lock file of the scheduled run |
| `<work_dir>/logs` | CBX's own log files, unless `cbx.log_files` is `false` |
| `<data_dir>/store/public`, `<data_dir>/store/private/settings` | The store's files and settings files |
| `<data_dir>/customer/public`, `<data_dir>/customer/private` | The customers' files |

`cbx:host:link` itself needs to write into the public folder, for the links.

## 4. The commands, one by one

| Command | What it does at a deployment | Notes |
|---|---|---|
| `composer install` | Installs the bundle and CBX, from Packagist or from `packages/cbx` | With the Flex recipe it also runs `cbx:host:link` |
| `bin/console assets:install` | Publishes the bundle's five files to `public/bundles/cbx` | `cbx:host:install` runs it only when `public/bundles/cbx/back-office.css` is missing, and then without options, as hard copies. Run it yourself, with your options (`--symlink`, `--relative`), before `cbx:host:install`. With copied files an update leaves the old copies there otherwise |
| `bin/console cbx:host:install` | `cbx:host:link`, then the bundle's tables, then `configbox:migrate`, then `configbox:platform:check` | Ends with an error when an update script or the check fails. Options: `--no-config`, `--no-accounts`, `--no-migrate` |
| `bin/console cache:clear` | Symfony's container and routes, and CBX's own caches | The settings under `cbx` and the routes with their languages are part of Symfony's cache. Where CBX cannot start (no database yet, as in the build of an image), CBX's part is left out and the command still succeeds; the log channel `cbx` says why |
| `bin/console configbox:cache:clear` | CBX's own caches alone | Leaves Symfony's cache as it is |
| `bin/console configbox:migrate --status` | Says whether an update is pending or has failed | Changes nothing. A gate for a deployment script: the exit code is not 0 when work is due or an update has failed |

What each step of `cbx:host:install` does when it fails is in the
[Quick start](com_configbox_symfony_quickstart.md#5-run-the-install-command).

**The first `cache:clear` after an update is slower for visitors:** it empties CBX's caches, and the
first requests fill them again. To keep CBX's caches over `cache:clear`, decorate `cbx.cache_clearer`
with a class whose `clear()` does nothing
([Extending](com_configbox_symfony_extending.md#4-the-bundles-services)).

## 5. The web server and PHP

| | |
|---|---|
| The document root | The application's `public` folder, as for every Symfony application |
| The rewrite rule | Symfony's usual one and nothing for CBX: the `.htaccess` of `symfony/apache-pack` on Apache, or `try_files $uri /index.php$is_args$args;` on nginx ([Switch on URL rewriting](../../admin-guide/getting-started/switch-on-url-rewriting.md)) |
| nginx and `/.well-known/` | Many nginx configurations refuse every address that begins with a dot. CBX answers addresses below `/.well-known/`: give them a block of their own before that rule (the same page) |
| PHP | 8.2 to 8.5, as **PHP-FPM** or Apache's module |
| Worker runtimes | **Not supported:** FrankenPHP's worker mode, RoadRunner, Swoole. CBX keeps the state of one request in memory; a long-running worker would keep it for the next request |
| ionCube Loader | For the website's PHP **and** for the command line's. A scheduler's worker needs it too: it starts the console with its own PHP |
| The private folders | Nothing to do. The private halves of the data folders, the cache and the logs are never linked into `public/` ([Protect the private folders](../../admin-guide/getting-started/protect-the-private-folders.md)) |
| Behind a proxy or a load balancer | Set `framework.trusted_proxies` and `framework.trusted_headers`. Without them every visitor has the proxy's address |
| Payment providers | `/cbx-api/…` has to answer POST requests from the internet without a session. Keep it out of a firewall's or a maintenance page's way |

Check the loader on the server for both:

```bash
php -v                                       # the command line's PHP names the ionCube Loader
bin/console configbox:engine:status          # names the loader version the console runs with
```

## 6. Scheduled work

CBX has work that runs on a schedule: the daily licence check, asking payment providers again,
reminders, translations, clean-up. Give it a tick every minute. Each job keeps its own interval, and a
run that is still going keeps the next one out. Which jobs a store needs, and how the back office tells
whether they run: [Schedule the recurring scripts](../../admin-guide/getting-started/schedule-the-recurring-scripts.md).

Without the tick some of the work is still done after a page was sent, but reminders, payment providers
and translations are not.

Use one of the two ways below, not both. Both together do no harm: the second run of a minute finds
nothing due.

### With cron: one line

In the crontab of the user the website runs as:

```
* * * * * cd /var/www/your-site && php bin/console cbx:scheduled:run --quiet
```

### With Symfony's Scheduler

With `symfony/scheduler`, `symfony/messenger` and `symfony/process` in the application, the bundle has a
schedule named `cbx`. It sends the tick every minute; you start the worker that answers it:

```bash
composer require symfony/scheduler symfony/messenger symfony/process
bin/console debug:scheduler cbx              # every 1 minute  Rovexo\CbxSymfony\Scheduler\RunScheduledWork
bin/console messenger:consume scheduler_cbx
```

Keep the worker alive the way you keep your other workers alive (systemd, Supervisor, a container), and
start it again at every deployment (`bin/console messenger:stop-workers`).

| Question | Answer |
|---|---|
| What does the worker do with a tick? | It starts `php bin/console cbx:scheduled:run --env=<the worker's>` as a process of its own and waits for it. CBX does not run inside the worker |
| Which PHP? | The one the worker runs with. It needs what the console needs, the ionCube Loader too |
| How long may a run take? | An hour at most. The worker answers no other tick of this schedule meanwhile |
| Several workers, several servers | With `symfony/lock` the schedule holds a lock named `cbx-scheduled-work` in the application's lock store, so one worker sends the tick. The store must be one all servers share (not `flock`). Without `symfony/lock` every worker sends it; the command's own lock file keeps two runs apart on one server only |
| A run that fails | An `error` line in the log channel `cbx` with what the command said, and the worker sees an exception (your failure transport, if you have one) |
| What ran? | A `debug` line in the channel `cbx`: `CBX's scheduled work: Ran: …`, or `Nothing was due.` |
| A worker started with `--all` | It sends the tick too. Beside the cron line that does no harm |
| Another transport | The tick is a message of its own class, `Rovexo\CbxSymfony\Scheduler\RunScheduledWork`: route it under `framework.messenger.routing` as any message |

Nothing is sent and nothing runs until a worker consumes the transport `scheduler_cbx`.

> **Checked** on a real site: the schedule is listed, and a worker that answers one tick runs the
> command. **Not checked:** several workers with a shared lock store.

## 7. An update of CBX

```bash
composer update rovexo/cbx-symfony rovexo/cbx-lib
bin/console assets:install
bin/console cbx:host:install
bin/console cache:clear
```

With the downloaded file, the first line is two:

```bash
unzip -o cbx-symfony-4.2.1.zip -d packages/cbx      # the new version's two archives into the same folder
composer require rovexo/cbx-symfony:4.2.1 --with-all-dependencies
```

1. **Read the register of changes first:** `vendor/rovexo/cbx-symfony/docs/upgrading.md` of the new
   version lists each change an application could notice, with who is affected, what to do and how to
   verify it. What changed inside CBX for a customization folder is in
   [Breaking changes](../../customization/cbx_services_breaking_changes.md).
2. The bundle and CBX carry the same version, and the bundle requires CBX at exactly its own. So
   name both packages in the `composer update`; with the file, `--with-all-dependencies` lets
   Composer move both.
3. Run the Composer command where you build the application, commit `composer.json` and
   `composer.lock`, and deploy as in [section 1](#1-the-short-version).
4. **Verify:** open `/shop` and `/cbx-admin`, sign in as staff, and look into
   `var/cbx/logs/configbox/configbox_errors.log`. `bin/console configbox:migrate --status` says whether
   an update is pending or has failed.

A bundle and a CBX of different releases do not start: CBX refuses with
`CBX was not started: the symfony package was made for version … of the contracts`. Composer keeps that
from happening as long as both packages come from one release.

> **Checked** on a real site: an update from one package to the next by these lines, in production
> mode — both packages at the new version, the database up to date, the store's own files and accounts
> still there, nothing in the logs.

The same steps for store admins: [Update CBX](../../admin-guide/getting-started/update-cbx.md).
A failed update script: [Troubleshooting](com_configbox_symfony_troubleshooting.md#7-a-failed-database-update).

## 8. Environments and what `debug` changes

- **The settings follow the environment** as in every Symfony application: `when@prod:` in
  `config/packages/cbx.yaml`, values from the environment with `%env(…)%`.
- **In production, a changed file in `config/` needs `cache:clear`.** In an environment with debug on,
  Symfony sees the change itself.
- **The console runs in the environment you name** (`APP_ENV`, `--env`). The scheduler's worker hands
  its own environment to the run it starts, and `--no-debug` when it runs without debug.
- **The profiler panel** exists only where the application has Symfony's profiler, which is a
  development tool.

What the application's debug switch (`APP_DEBUG`, `kernel.debug`) changes in CBX:

| With debug on | With debug off |
|---|---|
| CBX writes its `debug` and `inconsistencies` log lines; the application's log has them as `debug` and `warning` lines of the channel `cbx` | These lines are not written at all |
| A PHP message from CBX's files is logged with how the code came there | Only an error of the kind `E_ERROR` has that |
| An error message that CBX shows a visitor also carries CBX's internal message | The visitor gets the public message and the identifier of the log line |

Production runs with debug off.

## 9. A CDN

With Symfony's Asset component the addresses of CBX's files follow `framework.assets`
([Configuration](com_configbox_symfony_configuration.md#8-public-files-frameworkassets-and-a-cdn)).
Know this before you switch a CDN on:

- **The CDN must fetch from the site** (a pull CDN with the site as its origin), or you must copy
  everything below `public/cbx` and `public/bundles/cbx` to it at every deployment.
- **`store/public` and `customer/public` change while the shop runs** (product pictures, files of
  customers). A CDN that is filled at deployments only does not fit them: keep CBX's files on the site
  with an asset package named `cbx`.
- **CBX's scripts are ES modules.** A browser fetches a module from another address only when that
  address answers with `Access-Control-Allow-Origin` for the site (CORS). Fonts need the same.
- **Mails and documents link to the same addresses** as pages do.
- **Empty CBX's cache after the change.** It keeps products with the addresses of their pictures.
  `bin/console cache:clear` empties it too; `bin/console configbox:cache:clear` empties CBX's alone.
- **Versions.** CBX writes its own version behind each of its files (`?version=…`, or in the file's
  folder), so a package's `version` is left out for them. A manifest that knows every file by name
  (`json_manifest_path` with `strict_mode`) has none of CBX's files: they stay at the site then.

To keep CBX's files on the site while your own are on the CDN:

```yaml
# config/packages/framework.yaml
framework:
    assets:
        base_urls: ['https://cdn.example.org']
        packages:
            cbx:
                base_path: ''
```

> **Checked** on a real site: the addresses on pages follow the asset package. **Not checked:** a shop
> behind a real CDN.

## 10. Several web servers

| What | Do |
|---|---|
| CBX's cache | Name a cache pool all servers share: `cbx.cache_pool`, with `symfony/lock` and a lock store they share ([Configuration](com_configbox_symfony_configuration.md#9-the-cache-pool)) |
| The folder of the application | The same path on every server: the path is part of the cache's keys |
| `cbx/data` | One folder for all servers. Pictures and documents are written while the shop runs |
| The sign-in of the bundle's accounts | It is in the application's session: use a session store the servers share |
| CBX's own log files | They are on each server's disk. On a server without a disk that lasts set `cbx.log_files: false`; the application's log, channel `cbx`, is then the only one |
| The scheduled work | One cron line on one server, or the Scheduler with a shared lock store ([section 6](#6-scheduled-work)) |
| The visitor's address | `framework.trusted_proxies` ([section 5](#5-the-web-server-and-php)) |

## 11. Backup, and a move to another server

- **Back up the database and `cbx/data` together.** They belong to each other: the database names the
  files.
- **`APP_SECRET` belongs to the backup.** The database holds values that open only with it
  ([below](#a-new-app_secret)): restore a database together with the `APP_SECRET` it was written under.
- `cbx/customization` is in your repository.
- `doctrine:schema:drop --full-database` and `doctrine:database:drop` take CBX's tables too.
- After a move, run `bin/console cbx:host:install`: it makes the folders and the links for the new
  place. The links below `public/cbx` are relative, so they also hold when the application is mounted
  under another path.
- The licence is issued for one installation at one address. A website that answers under more than one
  name sets `cbx.installation_url` to the one that counts.

### A new `APP_SECRET`

The bundle hands CBX the application's secret (`kernel.secret`, the value of `APP_SECRET` as it
stands) as its site secret.

- What CBX stores encrypted is encrypted with a key made from it: the keys and passwords of
  payment methods and their providers, the secrets of webhooks and of PunchOut accounts, the
  tokens of the Google connection, the keys of the AI assistant and of location services, and
  the secrets of authenticator apps. Under another secret they read as empty: the payment
  methods have no keys and every authenticator app is refused. The pages themselves go on
  answering, so nothing warns you.
- Sign-in backup codes are kept as hashes made with a key from the same secret. Under another one
  they no longer work, and people make new ones. Passkeys go on working.

So change `APP_SECRET` only on purpose, and then run the component's command for it in the same
maintenance window. `bin/console configbox:secrets:rotate` encrypts every stored value again with
the present secret ([Console commands](../../technical/com_configbox_cli_commands.md), section
1.19f). It needs the old value, exactly as it stood: note it before you change it.

```bash
# APP_SECRET has its new value already
bin/console cache:clear
bin/console configbox:secrets:rotate --dry-run     # asks for "The site secret BEFORE the change"
bin/console configbox:secrets:rotate               # asks again, then writes
```

- **The command asks for the old secret with a hidden question.** What you type is not shown and
  does not get into the shell's history.
- **A script** gives it in the environment variable `CBX_OLD_SITE_SECRET`, set by your deployment
  tool's secrets, or on standard input (`bin/console configbox:secrets:rotate < old-secret.txt`).
  Do not write the value on a command line: it would stay in the shell's history.
- **`--dry-run` changes nothing.** It lists the tables and columns with the number of values that
  open with the old secret, and says how many are on the present one already.
- **All or nothing.** A value that opens with neither secret stops the run before anything is
  written. Values on the present secret are left alone, so a second run does no harm.
- **Before you have changed the secret** the command refuses: "The old secret is the current one".
- **Backup codes** cannot be carried over. The command says so at its end.
- **Never leave `APP_SECRET` empty.** CBX then makes a key of its own and keeps it in its database,
  and what it stores in that time does not open once `APP_SECRET` has a value.

This was tried on a Symfony application with CBX 4.2.0: six settings of payment providers, one
value of the store's own and the secret of one authenticator app read as empty after the change
and were the same as before after the command, and a code of the app was accepted again. A backup
code was refused. With the first secret back and the command run the other way, everything worked
as at the start, the backup codes too. Passkeys were not part of that trial.

**Mails that wait in Messenger.** CBX's mails go out through your application's mailer. Where it
sends them through a queue of Messenger, a mail that waits there during the change is sent
afterwards as usual. In a queue that signs every message (`sign: true` on the transport) Symfony
signs with the same secret: a message that waited there was refused after the change ("Invalid
message signature") and removed from the queue. Let such a queue run empty first
(`bin/console messenger:stats`).

**Symfony's own uses of the secret** are your application's to look at: it signs addresses,
"remember me" cookies and login links with it. The bundle's own sign-in uses none of them.

## 12. A checklist for the first production deployment

1. `DATABASE_URL`, `MAILER_DSN`, `DEFAULT_URI` and `APP_SECRET` are set for production. `APP_SECRET`
   stays the same from then on; when it has to change, see [A new `APP_SECRET`](#a-new-app_secret).
2. The two files in `config/` and the bundle's line in `config/bundles.php` are in the repository.
3. Where CBX was installed from the downloaded file: `packages/cbx` is on the server before
   `composer install`.
4. The commands of [section 1](#1-the-short-version) ran without an error.
5. `bin/console cbx:account:create anna.berger@example.org --administrator` made the first
   administrator.
6. The cron line or the worker is in place.
7. `bin/console configbox:platform:check` and `bin/console configbox:migrate --status` end with the
   exit code 0.
8. `/shop` and `/cbx-admin` answer, and the back office has its design.

---

## See also

- [Platform guide](com_configbox_symfony_platform_guide.md) — the overview of CBX on Symfony
- [Quick start](com_configbox_symfony_quickstart.md) — the first installation
- [Configuration](com_configbox_symfony_configuration.md) — every setting
- [Extending](com_configbox_symfony_extending.md) — how an application changes CBX
- [Troubleshooting](com_configbox_symfony_troubleshooting.md) — symptoms and what to do
- [Update CBX](../../admin-guide/getting-started/update-cbx.md) · [Schedule the recurring scripts](../../admin-guide/getting-started/schedule-the-recurring-scripts.md) · [Switch on URL rewriting](../../admin-guide/getting-started/switch-on-url-rewriting.md) · [Protect the private folders](../../admin-guide/getting-started/protect-the-private-folders.md)
- [Console commands](../../technical/com_configbox_cli_commands.md) — `configbox:migrate`, `configbox:cache:clear`, `configbox:platform:check` and the rest
- In the package: `vendor/rovexo/cbx-symfony/docs/upgrading.md`
