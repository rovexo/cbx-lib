# CBX on Symfony — Configuration

> **Audience:** developers who run CBX inside a Symfony application, and AI agents working on one ·
> **Scope:** every setting of the bundle under `cbx`, the environment variables it reads, and how CBX
> follows the application's own configuration — routes, asset packages, cache, log, events, mailer,
> session, Security, CSRF, Doctrine, the profiler, the database · **Last reviewed:** 2026-12-30

CBX on Symfony has one settings file of its own, `config/packages/cbx.yaml`. For everything else it
takes what the application already has: the router writes its links, `framework.assets` says where its
files are, the application's logger gets its log lines, the application's mailer sends its mails. This
page lists the settings first, then each part of the application that CBX follows, with what to set
there. It holds for CBX 4.2.0, the first version for Symfony.

---

## 1. Where the settings are

The file as the installation writes it. Every setting is a comment:

```yaml
# CBX in this application. Every setting has a default: `bin/console config:dump-reference cbx` lists them,
# vendor/rovexo/cbx-symfony/docs/configuration.md explains them.
cbx:
    # The store's name while CBX's own settings name none: page titles, mails, the staff's sign-in page
    #site_name: 'My shop'

    # The application's locale => CBX's language; the first is the shop's main language
    #languages:
    #    en: en-GB
    #    de: de-DE

    # The template the shop's pages extend. Yours has to have the blocks of @Cbx/layout.html.twig
    # (docs/extending.md, "Templates")
    #layout: 'base.html.twig'

    # Where the shop and the back office are
    #storefront_path: /shop
    #back_office_path: /cbx-admin
    # The shop's address in single languages, where it is not storefront_path with the locale in front
    #storefront_paths: { de: /de/laden }
```

- Every setting has a default. `bin/console config:dump-reference cbx` prints all of them.
- The settings are checked when Symfony builds its container. **In production a change needs
  `bin/console cache:clear`.**
- The file takes `when@prod:` and `when@dev:` blocks like every file in `config/packages/`.
- The folders' defaults are below the application's folder (`%kernel.project_dir%`).

## 2. Every setting

### Folders

| Setting | Default | What it is |
|---|---|---|
| `component_dir` | `vendor/rovexo/cbx-lib` | The folder of the package `rovexo/cbx-lib`: CBX itself |
| `customization_dir` | `cbx/customization` | The store's customization folder. It need not exist |
| `data_dir` | `cbx/data` | The store's and the customers' files: pictures, quotes, uploads, keys. Keep it over deployments, never inside `vendor/`, and back it up with the database |
| `work_dir` | `var/cbx` | CBX's cache, temporary files and logs |
| `public_dir` | `public` | The application's public folder |
| `public_path` | `cbx` | The folder below the public folder that holds the links to what a browser may fetch (`public/cbx/…`). `cbx:host:link` makes them |

### Addresses

| Setting | Default | What it is |
|---|---|---|
| `storefront_path` | `/shop` | The address of the shop. Every language but the first has its locale in front: `/de/shop` |
| `storefront_paths` | `{}` | The shop's address in single languages, where it is not the usual one. Locale => the whole address: `{de: /de/laden}` |
| `back_office_path` | `/cbx-admin` | The address of the back office |
| `readable_addresses` | `true` | Whether the shop's pages have addresses made of words (`/shop/belt-conveyor/dimensions`, `/de/shop/kasse`). `false`: every page keeps its plain address (`/shop?view=product&prod_id=16`) |
| `installation_url` | `''` | The one address this installation has, for its licence: `https://shop.example.org`. Set it where the website answers under more than one name. Empty: the address of the request, and then every name counts as an installation of its own |
| `privacy_policy_route` | `''` | The name of the route of your application's own privacy page: `app_privacy`. CBX then links to that page from the checkout, the chat's notice and "Your data", in the visitor's language where the route has an address per language, and the back office has it under Settings, Data protection, Privacy policy page, as "The site's own privacy page". Empty: your application names no page to CBX. The choice is still listed, the setup assistant says under it that the site has no privacy page of its own yet, and CBX links to its own privacy text (Store information) instead |

### Languages and names

| Setting | Default | What it is |
|---|---|---|
| `languages` | `{en: en-GB}` | The application's locale => CBX's language tag. The first is the main language |
| `site_name` | `''` | The name of the website for page titles and mails, while CBX's own settings name none |

### Database

| Setting | Default | What it is |
|---|---|---|
| `database_url` | the application's `DATABASE_URL` | Where CBX's database is: a MySQL or MariaDB address as Doctrine writes it |
| `table_prefix` | `''` | Stands in front of every table's name. CBX's tables are then `<prefix>cbx_…`, the bundle's `<prefix>symfony_cbx_…` |
| `database_tls` | off | An encrypted connection, see [section 3](#3-the-database) |
| `doctrine_schema_filter` | `true` | Whether CBX's tables are kept out of Doctrine's schema tools, see [section 16](#16-doctrine) |

### The page

| Setting | Default | What it is |
|---|---|---|
| `layout` | `@Cbx/layout.html.twig` | The template the shop's pages extend, see [section 5](#5-the-layout) |
| `back_office_layout` | `@Cbx/layout.html.twig` | The template the back office and the staff's sign-in page extend. The bundle's own is an empty page: the bundle draws the back office's frame into its body |
| `back_office_frame` | `true` | Whether the bundle draws the frame of the back office: the side bar with CBX's menu, and the top bar. `false` for an application whose own back-office layout has a frame: CBX then shows its menu in a column beside its screens |
| `layout_breadcrumb` | `false` | `true`: a product list, a product and a legal page hand their step to the layout (the template variable `cbx_breadcrumb`) and draw no trail of their own. `false`: CBX's pages draw their own where they have one |

### Accounts and mail

| Setting | Default | What it is |
|---|---|---|
| `account_security` | `true` | Whether the bundle's accounts can have a second sign-in step, backup codes and passkeys. Set it to `false` where a sign-in form of your own firewall lets these accounts in with the password alone and has no user checker for it ([section 14](#14-security-firewall-user-provider-password-hasher)) |
| `mail_from_address` | `''` | The sender of CBX's mails while the store's own settings name none |
| `mail_from_name` | `''` | The sender's name; empty means `site_name` |

### Log and cache

| Setting | Default | What it is |
|---|---|---|
| `log_files` | `true` | Whether CBX writes its own log files below `<work_dir>/logs/configbox`. Its lines go to the application's logger either way ([section 10](#10-the-log-channel-cbx)) |
| `cache_pool` | `''` | A cache pool of the application for CBX's cache, in the place of the files below `<work_dir>/cache` ([section 9](#9-the-cache-pool)) |

### Doors for the application's own code

| Setting | Default | What it is |
|---|---|---|
| `services` | `{}` | Classes of the application behind contracts of CBX: the contract's class name => your class |
| `application_services` | `[]` | Ids of services of your application that such a class, or an observer of the store, may ask for: `doctrine.orm.entity_manager`, `App\Crm\Client` |

Both are explained in [Extending](com_configbox_symfony_extending.md#3-a-class-of-your-own-behind-a-contract).

### Container parameters

The bundle sets these parameters from the settings, for your own configuration and routes:

| Parameter | Value |
|---|---|
| `cbx.component_dir` | `component_dir` |
| `cbx.storefront_path`, `cbx.back_office_path` | The two addresses, each with one slash in front |
| `cbx.locales` | The list of locales |
| `cbx.main_locale` | The first locale |
| `cbx.locale_pattern` | Every locale but the first, joined with `\|`, as a requirement for routes of your own |
| `cbx.layout` | `layout` |
| `cbx.cache_pool` | `cache_pool` |

## 3. The database

CBX needs MySQL or MariaDB. `database_url` is the application's `DATABASE_URL` by default.

| The address | What CBX reads |
|---|---|
| The scheme | `mysql`, `mysqli`, `mysql2`, `pdo-mysql`, `pdo_mysql` or `mariadb`. Any other scheme is refused with `CBX needs a MySQL or MariaDB database. Set cbx.database_url …` |
| Host, port, user, password, database | As written. Without a host: `localhost` |
| `unix_socket` or `socket` in the query | A socket in place of host and port |
| `ssl_ca`, `ssl_cert`, `ssl_key`, `ssl_verify` in the query | An encrypted connection, see below |

- **An application on another database system** gives CBX a database of its own. The variable's name
  is yours to choose:

  ```yaml
  # config/packages/cbx.yaml
  cbx:
      database_url: '%env(SHOP_DATABASE_URL)%'
  ```

- **An application without `DATABASE_URL`** still builds its container. CBX says what is missing when
  the database is first asked for.
- **Every table is `utf8mb4` with the collation `utf8mb4_unicode_ci`.**
- **Never name a table of your own `<prefix>cbx_…`, `<prefix>configbox_…` or `<prefix>cbcheckout_…`.**
  CBX takes these families for its own. A first installation into a database that has one runs every
  old update script instead of the current structure, and fails.

### Connections

CBX opens its own connection to the database. Doctrine, where the application has it, has another one.
They are two connections, also when both lead to the same database:

- CBX does not see what the application has not committed, and the application does not see what CBX
  has not committed.
- A transaction of Doctrine does not cover what CBX writes.

The bundle's store of accounts opens one more connection of its own, with the same address, user and
password, and encrypted the same way. What follows from two connections for your code is in [section 16](#16-doctrine).

### An encrypted connection

Either in the settings:

```yaml
# config/packages/cbx.yaml
cbx:
    database_tls:
        ca_file: '%kernel.project_dir%/config/db-ca.pem'
```

or in the address, with the names Doctrine's `mysqli` driver has:

```dotenv
DATABASE_URL="mysql://user:password@db.example.org/shop?ssl_ca=/etc/ssl/db-ca.pem"
```

| Setting under `database_tls` | In the address | Default | What it is |
|---|---|---|---|
| `enabled` | | `null` | `null`: on as soon as a file below, or one of the address's options, is given. `true` without a file: encrypted, checked against the certificates PHP and the system trust. `false`: off, whatever the address says |
| `ca_file` | `ssl_ca` | | The certificates of who signed the server's certificate |
| `verify` | `ssl_verify=0` | `true` | `false`: encrypted, but the server's certificate and name are not checked. Only where the network is your own |
| `certificate_file` | `ssl_cert` | | The client's own certificate, where the server asks for one |
| `key_file` | `ssl_key` | | The key of the client's certificate |

- A value in the settings counts before the same one in the address.
- The setting is for the connection CBX opens for its own tables, and for the one the bundle's accounts
  are read with.
- Doctrine reads its own options. With `pdo_mysql` those have other names (`driverOptions`), so say it
  once for CBX and once for Doctrine.
- To keep CBX's connection as it is although the address carries `ssl_…` options for Doctrine:
  `database_tls: { enabled: false }`.

> **Checked:** what the settings and the address's options make of CBX's connection (the bundle's own
> tests), and on a real site an encrypted connection whose certificate is **not** verified, CBX's and the
> accounts'.
> **Not checked:** a connection that is verified against a certificate, and a database server that
> accepts encrypted connections only. Try both on your own server before you rely on them.

## 4. Environment variables

The bundle has no environment variable of its own. It reads these of the application:

| Variable | Through | What CBX uses it for |
|---|---|---|
| `DATABASE_URL` | the default of `cbx.database_url` | CBX's database. Without it the setting is an empty address |
| `MAILER_DSN` | the application's mailer | Every mail of CBX |
| `DEFAULT_URI` | the router's `default_uri` | The website's address on the console: links in mails, the licence check |
| `APP_SECRET` | `kernel.secret` | CBX's site secret: every credential CBX stores is encrypted with a key made from it (keys and passwords of payment methods, secrets of webhooks, of PunchOut and of the Google connection, secrets of authenticator apps). Under a new value they all read as empty until `bin/console configbox:secrets:rotate` has run ([Deployment](com_configbox_symfony_deployment.md#a-new-app_secret)). Set it before the first deployment and keep it |
| `APP_ENV`, `APP_DEBUG` | `kernel.environment`, `kernel.debug` | The environment of the scheduled run, and CBX's debug mode ([Deployment](com_configbox_symfony_deployment.md#8-environments-and-what-debug-changes)) |

Two more are read at single moments:

- `cbx:account:create --password-env=NAME` reads the password from the variable you name.
- A plain PHP script that starts CBX has no request: set `DEFAULT_URI`, or `$_SERVER['HTTP_HOST']`
  before the start.

Every console command takes `--live-site=https://www.example.org`: the website's address for that one
run. It counts before `DEFAULT_URI`. An address that is not `http://` or `https://` is refused.

```bash
bin/console configbox:api:export -f openapi --dir var/api --live-site=https://www.example.org
```

## 5. The layout

CBX's pages extend the template you name in `layout`. It needs the blocks `title`, `stylesheets` and
`body`, as the `base.html.twig` of a new application has them. The bundle's `@Cbx/page.html.twig`
fills them.

| Variable the layout gets | What it is |
|---|---|
| `cbx_language` | The page's language tag (`en-GB`), for `<html lang>` |
| `cbx_is_back_office` | Whether the page is one of the back office |
| `cbx_site_name` | `site_name` |
| `cbx_page` | CBX's page object: `title`, `canonicalUrl`, `metaTags`, `stylesheets`, `styles`, `scripts`, `headCode`, `bodyCode`. `@Cbx/_head.html.twig` and `@Cbx/_body_end.html.twig` print it; a layout rarely reads it itself |
| `cbx_body` | CBX's content as HTML, printed by `page.html.twig` |
| `cbx_currencies` | CBX's choice of the currency as HTML, to print where you like: `{{ cbx_currencies\|default('')\|raw }}`. Empty for a store with one currency and in the back office |
| `cbx_breadcrumb` | With `layout_breadcrumb`: the way to this page as a list of `title` and `url`; the last one is the page itself and has an empty `url`. Else `[]` |
| `cbx_staff`, `cbx_frame` | In the back office: who is signed in, and the frame's menu and logo. Else null |

- **CBX's scripts are ES modules with an import map of their own.** They need no AssetMapper and no
  Encore. An application with AssetMapper has an import map of its own; the two are not merged. Keep
  AssetMapper's `importmap()` out of the layout CBX's pages use, or give those pages a layout of their
  own.
- **The bundle uses no translator of Symfony.** Its texts are CBX's texts.
- How to change the page, the frame and the templates: [Extending](com_configbox_symfony_extending.md).

## 6. Routes and addresses

An application imports the bundle's routes once:

```yaml
# config/routes/cbx.yaml
cbx:
    resource: '@CbxBundle/config/routes.php'
```

There is one route per area, not one per page: CBX finds the page or the task itself.

| Route | Address | What it is |
|---|---|---|
| `cbx_page` | `/shop`, `/de/shop` | The shop: `/shop?view=cart` |
| `cbx_page_by_path` | `/shop/…`, `/de/shop/…` | A page by its address made of words |
| `cbx_endpoint` | `/cbx-api/…`, `/de/cbx-api/…` | What scripts and other programs call |
| `cbx_document` | `/.well-known/…`, `/llms.txt` | What a standard fixes at the root of the website |
| `cbx_back_office` | `/cbx-admin` | The back office, for staff |
| `cbx_staff_sign_in`, `cbx_staff_sign_out` | `/cbx-admin/sign-in`, `/cbx-admin/sign-out` | The staff's way in and out |
| `cbx_staff_sign_in_confirm`, `cbx_staff_sign_in_passkey_options`, `cbx_staff_sign_in_passkey`, `cbx_staff_sign_in_help`, `cbx_staff_sign_in_cancel` | `/cbx-admin/sign-in/confirm`, `/passkey-options`, `/passkey`, `/help`, `/cancel` | The steps of the staff's sign-in |
| `cbx_staff_security`, `cbx_staff_security_act` | `/cbx-admin/security`, `/cbx-admin/security/{action}` | The staff's "Sign-in security" page and its forms |

Each route carries its area among its defaults: `_cbx_area` is `storefront` or `back_office`.

### Localized routes

`cbx_page`, `cbx_page_by_path` and `cbx_endpoint` are localized routes, as Symfony has them for your
own pages: one name, an address per language of `cbx.languages`. So the usual ways work on CBX's pages:

```twig
{# The shop in German, from anywhere #}
<a href="{{ path('cbx_page', {_locale: 'de'}) }}">Shop</a>

{# This page in the other language: a language switch that knows nothing about CBX #}
<a href="{{ path(app.current_route, app.current_route_parameters|merge({_locale: 'de'})) }}">Deutsch</a>
```

- The request attribute `_route` is `cbx_page` in every language. In the router's list the routes are
  `cbx_page.en`, `cbx_page.de`.
- The second link keeps the words of the page that is shown (`/de/shop/workbench`). CBX sends the
  visitor on to the German words (`/de/shop/werkbank`) with 301.
- Without `_locale` the router takes the request's language. For a locale the shop does not speak, the
  address is the main language's.

### The shop's address per language

```yaml
# config/packages/cbx.yaml
cbx:
    storefront_path: /shop
    storefront_paths:
        de: /de/laden        # the whole address; nothing is put in front of it
```

### A prefix or a host on the import

CBX writes every link through the router: links on its pages, in its mails and in what its scripts
call. So what the import says is in all of them:

```yaml
# config/routes/cbx.yaml
cbx:
    resource: '@CbxBundle/config/routes.php'
    prefix: /b2b                 # /b2b/shop, /b2b/de/shop, /b2b/cbx-admin
    host: shop.example.org       # and only under this name
```

An application that writes routes of its own to the bundle's controllers, under other names, gets links
put together from `storefront_path`, `storefront_paths` and `back_office_path`.

### What is fixed

- The addresses below `/cbx-api` and the documents at the root of the website are CBX's own on every
  platform. They follow no setting.
- The paths below the back office's address (`/sign-in`, `/sign-out`, `/security`) are fixed.
- Payment providers send their messages to `/cbx-api/commerce2payment/webhook`. Keep `/cbx-api/…` out
  of a firewall's or a maintenance page's way: it has to answer POST requests from the internet without
  a session.

## 7. Languages

```yaml
# config/packages/cbx.yaml
cbx:
    languages:
        en: en-GB      # the main language: /shop
        de: de-DE      # /de/shop
```

- The first entry is the shop's main language. Its addresses name no language. Every other language
  has its locale in front.
- A page of the shop without a language in its address has the main language as its `_locale`. So
  Symfony's translator, your layout and `app.request.locale` agree with CBX.
- `framework.default_locale` is the application's own and is not changed. Where it differs from the
  shop's main language, `cbx:host:install` says so in a note. Set both to the same language unless you
  want your own pages in one language and the shop in another.
- The back office has one address for all languages and speaks the language of the account that is
  signed in. The console speaks the main language.
- A request without a language in its address may name one with `lang` (a tag, `de-DE`, or a locale,
  `de`).

## 8. Public files, `framework.assets` and a CDN

Symfony serves `public/` alone. CBX's files get there in two ways:

| Files | Where | Made by |
|---|---|---|
| CBX's scripts, styles and pictures, the public halves of the data folders, the customization folder's `assets`, the pictures of the on-screen help | Links below `public/cbx` | `bin/console cbx:host:link` |
| The bundle's five own files (`back-office.css`, `back-office.js`, `pages.css`, `sign-in.js`, `staff-security.js`) | `public/bundles/cbx` | `bin/console assets:install` |

With Symfony's Asset component (`composer require symfony/asset`) the addresses of all these files
follow `framework.assets`, as the addresses of your own files do with `asset()`.

| The application has | CBX's files and the bundle's are at |
|---|---|
| no Asset component, or no setting under `framework.assets` | the site: `https://www.example.org/cbx/assets/…` |
| `base_urls` | the CDN: `https://cdn.example.org/cbx/assets/…` |
| `base_path: /static` | `https://www.example.org/static/cbx/assets/…` |
| a package named `cbx` | what that package says, whatever the default package says |
| `version`, `version_strategy`, `json_manifest_path` | no change for CBX's files: they carry CBX's own version. The bundle's five files take the application's version in place of their own `?v=<time>` |

**Other rules for CBX's files than for yours: a package named `cbx`.** It counts before the default
package.

```yaml
# config/packages/framework.yaml
framework:
    assets:
        base_urls: ['https://cdn.example.org']     # your files
        packages:
            cbx:
                base_path: ''                      # CBX's files stay on the site
```

What to know before you switch a CDN on is in
[Deployment](com_configbox_symfony_deployment.md#9-a-cdn).

## 9. The cache pool

CBX keeps its cache in files below `<work_dir>/cache`. With several web servers, or a disk that does
not last, name a cache pool of the application instead:

```yaml
# config/packages/cache.yaml
framework:
    cache:
        pools:
            cache.cbx:
                adapter: cache.adapter.redis
                provider: '%env(REDIS_URL)%'
```

```yaml
# config/packages/lock.yaml  (composer require symfony/lock)
framework:
    lock: '%env(LOCK_DSN)%'
```

```yaml
# config/packages/cbx.yaml
cbx:
    cache_pool: cache.cbx
```

- **`symfony/lock` is required for it.** With several web servers the lock's store has to be one they
  share (Redis, the database), not `flock`.
- The container refuses to build when something is missing, with one of these messages:
  `cbx.cache_pool names '…', and the application has no such cache pool.`,
  `cbx.cache_pool names '…', which is no cache pool (…).`,
  `cbx.cache_pool needs Symfony's locks: composer require symfony/lock, and set framework.lock …`.
- Shared memory (APCu) stays in front of the pool where the server has it.
- An entry is kept for 30 days at most. CBX's own purge does not delete from the pool: it starts a new
  generation, and the old entries end by themselves. To free the room at once:
  `bin/console cache:pool:clear cache.cbx`.
- `bin/console cache:clear` purges CBX's cache as before. It does not empty an application's pool, and
  need not.
- CBX has to be in the same folder on every web server: the folder's path is part of the keys.
- `bin/console configbox:platform:check` tries the store with two entries of its own and a lock.

A cache store of your own: a class behind `Rovexo\CbxCore\Framework\Cache\CacheStore`, named under
`cbx.services`. It counts before `cache_pool`.

## 10. The log channel `cbx`

Every line CBX logs goes to the application's logger under the channel `cbx`: errors and warnings,
PHP's messages from CBX's own files, payments, mails, a store's own channels. The bundle's own lines go
there too: a mail that could not be sent, a cache that could not be emptied.

| In the application's log | Where it comes from |
|---|---|
| The level | CBX's channel: `error`, `exception`, `db_error`, `upgrade_errors` and `calculation_code_error` are `error`; `warning`, `php_error` and `inconsistencies` are `warning`; `deprecated` is `notice`; `debug` is `debug`; everything else (`payment`, `upgrade`, `custom_…`) is `info` |
| `channel` in the context | CBX's own name for the channel, which is also the name of its file: `payment`, `custom_webhooks` |
| `identifier` | What a visitor was told with an error message, to find the line again |
| `origin`, `file` | The class, method and line that logged, and the file |
| `trace` | For faults: how the code came there |

With Monolog, give the channel a file of its own, or leave it out of a handler:

```yaml
# config/packages/monolog.yaml
monolog:
    handlers:
        cbx:
            type: stream
            path: '%kernel.logs_dir%/cbx.log'
            channels: [cbx]
        main:
            # ...
            channels: ['!cbx']
```

CBX's own log files below `<work_dir>/logs/configbox/` are written as on every platform, and the back
office shows them. On a server without a disk that lasts, switch them off:

```yaml
# config/packages/cbx.yaml
cbx:
    log_files: false
```

- Without a logger in the application the files are written whatever the setting says, and errors and
  warnings of the bundle go to PHP's error log.
- A line can hold a name, an e-mail address or an IP address. How long the application's log is kept,
  and where it is sent, is a matter of your privacy rules.
- `debug` lines exist only in debug mode.
- PHP's messages from files that are not CBX's are not passed on: Symfony logs them itself.

## 11. Events on Symfony's dispatcher

Every event of CBX is dispatched at Symfony's event dispatcher as `cbx.<name>`, after CBX's own
observers and the store's: `cbx.onConfigBoxAddToCart`, `cbx.onAfterStoreRecord`. The names are those of
CBX's event catalog
([Events and observers](../../customization/com_configbox_events_and_observers.md#5-the-event-catalog)).

- There is nothing to configure. A listener is a service of the application.
- `bin/console debug:event-dispatcher cbx.onConfigBoxSetStatus` shows who listens.
- An event nobody listens to costs one look into the dispatcher's list.
- The bundle itself dispatches no event of its own at Symfony's dispatcher.

How to write a listener, and what the event object offers:
[Extending](com_configbox_symfony_extending.md#5-listeners-for-cbxs-events).

## 12. The mailer

CBX's mails go out through the application's mailer (`symfony/mailer`, `MAILER_DSN`), also through
Messenger where the application sends that way.

- The sender is what CBX's own settings name. While they name none: `mail_from_address` and
  `mail_from_name`, then `site_name`.
- An application that takes the mailer service out sends no mail, and CBX is told so.
- When sending fails, an `error` line is in the log channel `cbx`: `A mail of CBX was not sent: …`.

## 13. Session and cookies

| What | Where it is kept |
|---|---|
| Who is signed in on the bundle's pages | The application's session: `_cbx_account_id`, with the moment of the sign-in in `_cbx_signed_in_at` |
| The token of the staff's forms, only without Symfony's CSRF protection | The application's session: `_cbx_staff_sign_in_token` |
| The customer, the cart, the currency, the configuration being worked on | CBX's own session, with its own cookie |

- So `framework.session` (handler, lifetime, cookie) holds for the sign-in of the bundle's accounts.
  With several web servers the application's session has to be one they share.
- A visitor who is not signed in gets no session from the bundle. A sign-in gives the session a new id.
- CBX sets and reads its own cookies. **Do not encrypt or sign them** in a listener of your own.
- At the start of every storefront request of a browser with cookies, CBX's session follows the
  application: somebody who signed in on a page of the application is the customer in the shop at once.

## 14. Security: firewall, user provider, password hasher

Symfony's Security is not required. The bundle checks itself who may open `/cbx-admin`, and CBX checks
every screen and task by its own permissions. With Security in the application, three things are open.

**1. The password hasher.** Passwords of the bundle's accounts are hashed by the hasher your
application names for the class `Rovexo\CbxSymfony\Security\AccountUser`:

```yaml
# config/packages/security.yaml
security:
    password_hashers:
        Rovexo\CbxSymfony\Security\AccountUser: auto
```

| The application has | Passwords are hashed with |
|---|---|
| no Security, or no hasher for `AccountUser` | PHP's `password_hash(PASSWORD_DEFAULT)` |
| a hasher for `AccountUser` | that hasher |

- `auto` and PHP's default read each other's hashes: adding or removing the lines locks nobody out.
- Another algorithm reads the hashes from before only with `migrate_from`.
- A hash of an older kind is renewed at the account's next sign-in.

**2. The bundle's sign-in pages, known to your firewall.** Without anything from you, somebody who
signs in on the bundle's pages is signed in for CBX only: Security sees an anonymous visitor. Add the
bundle's authenticator, and the same person is the firewall's user:

```yaml
# config/packages/security.yaml
security:
    providers:
        cbx: { id: cbx.security.user_provider }
    firewalls:
        main:
            provider: cbx
            custom_authenticators:
                - cbx.security.account_authenticator
    access_control:
        - { path: ^/reports, roles: ROLE_CBX_STAFF }
```

| Role | Who has it |
|---|---|
| `ROLE_USER` | Every account |
| `ROLE_CBX_STAFF` | Who works in the back office |
| `ROLE_CBX_ADMINISTRATOR` | An administrator |

- CBX's sign-in decides. A sign-out on CBX's pages, "sign out everywhere" and a blocked account end it
  for the firewall too. A logout at the firewall (`logout: ~`) ends the sign-in on CBX's pages.
- The authenticator signs nobody in by itself and has no page. It works beside your own authenticators.
- The service exists only where the application has Symfony's SecurityBundle.

**3. The bundle's accounts, signed in through a form of your firewall.** Name the bundle's provider and
use any authenticator of Symfony:

```yaml
# config/packages/security.yaml
security:
    password_hashers:
        Rovexo\CbxSymfony\Security\AccountUser: auto
    providers:
        cbx: { id: cbx.security.user_provider }
    firewalls:
        main:
            provider: cbx
            form_login: ~
            user_checker: Rovexo\CbxSymfony\Security\SecondStepChecker
```

A form of your own asks for the password alone. The user checker sends an account that has a second
sign-in step to the shop's sign-in page. Without it, set `cbx.account_security: false`: then no account
has a second step or a passkey.

Users of your own instead of the bundle's accounts: [Extending](com_configbox_symfony_extending.md#9-your-own-users).

## 15. The CSRF token id `cbx`

| The application has | The token of the bundle's forms is | Checked by |
|---|---|---|
| Symfony's CSRF protection (`framework.csrf_protection`, `symfony/security-csrf`) | the CSRF token with the id `cbx` of Symfony's token manager | the manager |
| none | a random value in the session | the bundle |

- The bundle's own forms (the staff's sign-in, "Sign-in security", the sign-out) post it in the field
  `_token`.
- With Symfony's CSRF protection, CBX's forms that have a field for the host's token carry the same
  token in the field `_csrf_token`. The bundle refuses a request to CBX that carries this field with a
  wrong value, with 403, before CBX starts. A request without the field is judged by CBX's own guard,
  which works whatever the application has.
- In a template of your own, `{{ csrf_token('cbx') }}` is the same token.
- Symfony clears its tokens when somebody signs in at a firewall. A page opened before shows a 403 for
  its form then; open the page again.

To have the token without a session, list the id:

```yaml
# config/packages/csrf_protection.yaml
framework:
    csrf_protection:
        stateless_token_ids:
            - cbx
```

Symfony then checks where the request comes from (`Origin`, `Sec-Fetch-Site`).

> **Not checked:** the token `cbx` as a stateless token id.

## 16. Doctrine

Doctrine is not required. Where the application has it:

| You want to | Do |
|---|---|
| Run `doctrine:schema:update`, `doctrine:schema:validate` or `doctrine:migrations:diff` safely | Nothing: the bundle hides CBX's tables from them |
| Read a product, an order, a customer in your code | Ask CBX's models and services, not Doctrine |
| Keep a CBX record in an entity of yours | Keep its number in a plain column; no association, no foreign key |
| Add a field to a CBX record | CBX's customization folder (`model_property_customization/`), not a migration |
| Use the entity manager in a class behind a CBX contract or in an observer | `cbx.application_services` |

**The schema filter.** The bundle registers a schema filter (`cbx.doctrine.tables_filter`, tag
`doctrine.dbal.schema_filter`) for Doctrine's default connection. It hides the tables that begin with
`<prefix>cbx_`, `<prefix>configbox_`, `<prefix>cbcheckout_` and `<prefix>symfony_cbx_`.

- CBX's database is another connection of Doctrine: register the class yourself with that connection's
  name.

  ```yaml
  # config/services.yaml
  services:
      app.cbx_tables_filter:
          class: Rovexo\CbxSymfony\Doctrine\CbxTablesFilter
          arguments: ['@cbx.host_config']
          tags: [{ name: doctrine.dbal.schema_filter, connection: shop }]
  ```

- Switch it off with `cbx.doctrine_schema_filter: false`.
- No filter stops `doctrine:schema:drop --full-database` and `doctrine:database:drop`: they take
  everything, CBX's tables too.

**Two connections.** Where one piece of work writes on both sides:

1. Flush and commit your part before you ask CBX to read it.
2. Do CBX's write last. If it fails, undo your own part yourself.

**Updates of the two.** `doctrine:migrations:migrate` changes your tables, `cbx:host:install` runs
CBX's update scripts. Neither needs the other first. Never change a table of CBX in a migration of
yours. A migration that adds a column to one of CBX's tables past CBX's own database class needs
`bin/console configbox:cache:clear` afterwards, or CBX goes on with the structure it knew.

**Not supported:** an entity of your own mapped onto a table of CBX.

## 17. The profiler panel

Where the application has Symfony's profiler (`symfony/web-profiler-bundle`, development only), CBX has
a panel in it and an entry in the debug toolbar. Nothing is to be switched on. Without the profiler
none of it exists.

| Tab | What it shows |
|---|---|
| Request | The area, the route, the language CBX answered in, and what was asked for: `view`, `controller`, `task` and the ids. Whether the request read CBX's session, and which class was its cache |
| Events | Every event CBX fired, by its name at Symfony's dispatcher, how often, and how often it was given to listeners of the application |
| Statements | How many statements CBX sent to the database. They are not in Doctrine's panel: CBX has its own connection |
| Log lines | How many lines CBX logged, by its own channel and level. The lines themselves are in the profiler's "Logs" panel under the channel `cbx` |
| Set-up | The versions of the bundle and of CBX, the folders, the languages with the shop's address in each, and what the settings say about addresses, cache and log files |

The list of single statements with their times follows the store's setting "Enable profiling for
selection XHR calls" (back office, Settings, "Analysis and Debugging") and is off by default.

To have no panel, remove the services `cbx.profiler.collector` and `cbx.profiler.figures` in a compiler
pass of your own, or the tag `data_collector` from `cbx.profiler.collector`.

## 18. Behind a proxy or a load balancer

CBX takes the visitor's address from Symfony's request (`Request::getClientIp()`), so it follows
`framework.trusted_proxies` and `framework.trusted_headers`. Set them as for any Symfony application
behind a proxy. CBX uses the address for the country of a visitor, the limits on sign-in tries and what
an order records. Without the setting every visitor has the proxy's address.

---

## See also

- [Platform guide](com_configbox_symfony_platform_guide.md) — the overview of CBX on Symfony
- [Quick start](com_configbox_symfony_quickstart.md) — the installation, step by step
- [Deployment](com_configbox_symfony_deployment.md) — production, updates, scheduled work, a CDN
- [Extending](com_configbox_symfony_extending.md) — classes behind contracts, services, listeners, templates
- [Troubleshooting](com_configbox_symfony_troubleshooting.md) — symptoms and what to do
- [Platform interfaces](../../customization/com_configbox_platform_interfaces.md) — the contracts CBX asks its host through
- [Events and observers](../../customization/com_configbox_events_and_observers.md) — CBX's events
- [Console commands](../../technical/com_configbox_cli_commands.md) — every `configbox:*` and `cbx:*` command
- In the package: `vendor/rovexo/cbx-symfony/docs/configuration.md`, `accounts.md`, `doctrine.md`, `profiler.md`
