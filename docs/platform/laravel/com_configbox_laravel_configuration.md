# CBX on Laravel — Configuration

> **Audience:** developers who run CBX inside a Laravel application, and AI agents working on one ·
> **Scope:** every setting of the host package: the key in `config/cbx.php`, its environment variable,
> its default, what it does and an example · **Last reviewed:** 2026-12-30
>
> **Where this fits:** the [Platform Guide](com_configbox_laravel_platform_guide.md) is the overview.
> What a store's admin sets on screen (licence key, shop data, payment, shipping, the assistant) is not
> here: that is CBX's own **Settings**, described in the [Admin Guide](../../admin-guide/README.md).

**TL;DR** — The host package has one configuration file, `config/cbx.php`. Without a file of your
own every setting has a default that fits a plain Laravel application, and most settings can be given
in `.env` as `CBX_…`. Publish the file only when you need a setting that has no variable, and keep in
it only the keys you change.

---

## 1. How the settings are read

| | |
|---|---|
| The package's file | `vendor/rovexo/cbx-laravel/config/cbx.php`: every key with its default and a comment |
| Your file | `config/cbx.php`, made by `php artisan vendor:publish --tag=cbx-config`, or written by hand |
| Your site's values | `.env`: the variables named `CBX_…` below |
| What is in force | `php artisan config:show cbx` prints every key; `php artisan about --only=cbx` prints the summary of the store |

- **Your file is laid over the package's, one level deep.** A top-level key you name replaces the
  package's key as a whole. So for a group (`mail`, `routes`, `accounts`, `locale`, `updates`,
  `user_columns`) write **every key of the group** that you rely on: a key you leave out of a group
  you named no longer reads its `CBX_…` variable and falls back to the default in the code.
- **Keep the file short.** A file that holds only what differs stays right when a later version adds
  a setting. A full copy of the package's file has to be compared with the new one at every update.
- **`env()` belongs into `config/` only.** With `php artisan config:cache` Laravel no longer reads
  `.env` anywhere else. The package's file follows that rule, yours should too.
- **After a change** on a site with a cached configuration: `php artisan config:cache` again (or
  `php artisan optimize`). `php artisan optimize:clear` also empties CBX's own caches.
- **No secrets in the file.** Nothing below is a secret. The licence key and the keys of payment
  providers, carriers and the AI are entered in CBX's Settings in the back office, by a person;
  they do not belong into `config/cbx.php` or `.env`.

## 2. Where things are

| Key | Variable | Default | What it is |
|---|---|---|---|
| `component_dir` | `CBX_DIR` | `vendor/rovexo/cbx-lib` | The folder of the CBX component. Composer puts it there; only a development checkout names another. |
| `customization_dir` | `CBX_CUSTOMIZATION_DIR` | `cbx/customization` (below the application's root) | The store's own templates, classes, texts and styles. It need not exist. |
| `data_dir` | `CBX_DATA_DIR` | `storage/cbx` | Where CBX writes: cache, temporary files, logs, the data of the store and of its customers. Outside `vendor/` and outside `public/`. |
| `public_dir` | none | `cbx` | The folder below `public/` that holds the links to the scripts, styles and public data, and so the first part of their address (`/cbx/…`). |
| `release` | `CBX_RELEASE` | not set | What follows the version in the addresses of CBX's scripts and styles, so that browsers fetch them again after a deployment: a build number, a commit, a date. Not set: the commit of the component where it is a Git checkout, nothing for a package as Composer unpacks it. `false` (in the file): the customization folder declares `getReleaseNumber()` itself. |

```dotenv
CBX_DATA_DIR=/var/lib/shop/cbx
CBX_RELEASE=2026-12-30-1
```

`data_dir` has to survive a deployment and has to be the same folder for the web server, the
scheduler and the queue workers. `php artisan cbx:host:install` makes it and links into `public/`
what a browser may fetch.

## 3. Database and address

| Key | Variable | Default | What it is |
|---|---|---|---|
| `connection` | `CBX_CONNECTION` | not set: the application's default connection | The name of a connection in `config/database.php` (MySQL or MariaDB). CBX opens a connection of its own with that connection's credentials. Its tables get the connection's prefix: `cbx_…`, or `shop_cbx_…` with the prefix `shop_`. |
| `url` | `CBX_URL` | not set: `APP_URL` | The store's address without a slash at its end. Mails, scheduled jobs and the licence use it, so it has to be the address visitors see. |
| `further_hosts` | `CBX_FURTHER_HOSTS` | none | Further host names the store answers on, separated by commas. A request under one of them gets its links and its sign-in under that name. The licence stays one: it is for the store's main address, under whichever name a request arrives. Only names listed here count: the `Host` header alone never changes an address. |

```dotenv
CBX_URL=https://www.example.com
CBX_FURTHER_HOSTS=shop.example.com,www.example.org
```

Never run `php artisan migrate --database=` with the connection named in `connection` when it has a
prefix of its own: Laravel would make your application's tables a second time under that prefix.

## 4. Languages

| Key | Variable | Default | What it is |
|---|---|---|---|
| `languages` | none | `en-GB` English, `de-DE` Deutsch | The languages the store can have, by tag, with the name people read. The first is the main one. What the store shows is what is ticked in CBX's Settings (Active languages); this list is what can be ticked. |
| `further_languages` | `CBX_FURTHER_LANGUAGES` | none | More languages for one site without a change of the file, after the list above: a test system, a store in a pilot. |
| `locale.follow` | `CBX_FOLLOW_LOCALE` | `true` | On CBX's addresses the application is told the language of the page (`app()->setLocale()`), so that your layout's texts, dates and your listeners' mails are in the same one. |
| `locale.names` | none | none | What your application calls a language where the package cannot tell: `'de-DE' => 'de_AT'`. Without a name the package takes your present or fallback locale where that means the language already, else the name you have texts under (`lang/de_DE`, `lang/de-DE`, `lang/de`), else the short word (`de`). |

```php
'languages' => [
    'en-GB' => 'English',
    'de-DE' => 'Deutsch',
    'fr-FR' => 'Français',
],
```

```dotenv
CBX_FURTHER_LANGUAGES="fr-FR=Français,it-IT=Italiano"
```

## 5. Addresses of the shop and the back office

All in the group `routes`; none has a variable.

| Key | Default | What it is |
|---|---|---|
| `routes.storefront` | `shop` | The address of the shop's pages: `/shop?view=cart`. |
| `routes.language_in_path` | `true` | A page in another language than the main one names it before the shop's path (`/de/shop/…`), and an address that names it in its query (`/shop?lang=de`) is sent on to that one. `false`: the query alone. |
| `routes.readable` | `true` | A page's address is made of words below the shop's path (`/shop/belt-conveyor/dimensions`, `/de/shop/kasse`), and the plain address (`/shop?view=cart`) is sent on to it. `false`: the view in the query only. |
| `routes.back_office` | `cbx-admin` | The address of the back office. |
| `routes.middleware` | `['web']` | Middleware of the shop's pages and of the endpoints. Laravel's own form token is left out for both by the package: CBX checks a token of its own. |

```php
'routes' => [
    'storefront' => 'store',
    'language_in_path' => true,
    'readable' => true,
    'back_office' => 'cbx-admin',
    'middleware' => ['web'],
],
```

The endpoints for scripts and programs are at `/cbx-api/…`; that part of the address is fixed.

## 6. Customers and their accounts

The customers of the shop are your application's users.

| Key | Variable | Default | What it is |
|---|---|---|---|
| `accounts.guard` | `CBX_GUARD` | not set: the default guard of `config/auth.php` | The guard customers sign in at. It has to be a session guard with an Eloquent model. |
| `accounts.sync` | `CBX_ACCOUNT_SYNC` | `true` | CBX keeps a customer record for a user. `true`: it hears of every user your application stores or deletes (the model's events). `false`: only of those who sign in or register on CBX's own pages. |
| `accounts.guard_own_form` | none | `true` | An account with an authenticator app signs in where the second step is asked (CBX's sign-in page, the staff's). `true`: your application's own sign-in form refuses such an account. `false`: only when that form asks for the second step itself. |

`user_columns` names columns of your users table for what CBX likes to know of an account and
Laravel's own table does not hold. Each is `null` by default: there is none.

| Key | Holds | Read or written |
|---|---|---|
| `user_columns.language` | the language the person reads, as a tag (`de-DE`) | written when they choose one in CBX |
| `user_columns.timezone` | their time zone, an IANA name (`Europe/Vienna`) | read |
| `user_columns.last_sign_in` | when they last signed in at the accounts' guard | written by the package at every sign-in, and read |
| `user_columns.blocked` | whether the account is kept from signing in: a yes/no column or a moment (`blocked_at`) | read |

- Without a column for the time zone CBX shows that account times in the store's zone; without one
  for the last sign-in it shows none.
- An account marked as blocked is refused at every sign-in at the accounts' guard and signed out at
  its next request; CBX names it as blocked, asks it for nothing and leaves it out where it looks
  for people.
- `php artisan vendor:publish --tag=cbx-user-columns` brings a migration that adds the four columns
  (`php artisan migrate` then makes them); an application that has its own names those instead.

```php
'user_columns' => [
    'language' => 'language',
    'timezone' => 'timezone',
    'last_sign_in' => 'last_sign_in_at',
    'blocked' => 'is_blocked',
],
```

## 7. Pages, layout and the back office's frame

None of these has a variable.

| Key | Default | What it is |
|---|---|---|
| `layout` | `cbx::layout` | The Blade view around a page of CBX. Publish `cbx::layout` and change it, or name your application's own layout: it has to print what the published one prints in the head and before `</body>`. |
| `unavailable_view` | `cbx::unavailable` | What a person reads when CBX refuses a page (403, 404, 410), inside that layout or the back office's frame. |
| `back_office_layout` | `cbx::back-office` | The layout of the back office. An application with a back-office layout of its own names it here. |
| `back_office_frame` | `true` | The package's side bar with CBX's menu and the bar above. `false`: CBX prints its menu in a column beside the screen, for a layout that has its own frame. |
| `staff_sign_in_view` | `cbx::staff-sign-in` | The staff's sign-in page. |
| `staff_security_view` | `cbx::staff-security` | The staff's own page for their sign-in, inside the back office (`/cbx-admin/security`). |

```php
'layout' => 'layouts.shop',
```

## 8. Mails

| Key | Variable | Default | What it is |
|---|---|---|---|
| `mail.mailer` | `CBX_MAILER` | not set: your default mailer | The name of one of `mail.mailers` for CBX's mails. |
| `mail.queue` | `CBX_MAIL_QUEUE` | `false` | `true`: a mail waits in your application's queue and a worker sends it. See [Mails through the queue](com_configbox_laravel_platform_guide.md#mails-through-the-queue) in the Platform Guide. |
| `mail.queue_connection` | `CBX_MAIL_QUEUE_CONNECTION` | not set: your default | The queue connection for these mails. |
| `mail.queue_name` | `CBX_MAIL_QUEUE_NAME` | not set: your default | The queue's name. |
| `mail.tries` | `CBX_MAIL_TRIES` | `3` | How often a waiting mail is tried. |
| `mail.backoff` | `CBX_MAIL_BACKOFF` | `60` | Seconds between two tries. |
| `mail.job` | none | `Rovexo\CbxLaravel\Mail\SendCbxMail` | The job a worker runs. A class of yours gets the `Mail\OutgoingMail` in its constructor; extend the package's job to keep the sending and the tries. |

```dotenv
CBX_MAIL_QUEUE=true
CBX_MAIL_QUEUE_NAME=mails
```

A mail for which CBX names no sender has your application's (`MAIL_FROM_ADDRESS`,
`MAIL_FROM_NAME`).

## 9. Updates of the database

| Key | Variable | Default | What it is |
|---|---|---|---|
| `updates.with_migrate` | `CBX_UPDATES_WITH_MIGRATE` | `true` | CBX's database updates run at the end of `php artisan migrate`, with the folders and links of `cbx:host:install`. `false`: you run `php artisan cbx:host:install` yourself after every update of CBX. |
| `updates.in_tests` | `CBX_UPDATES_IN_TESTS` | `false` | The same during a test run. Off, because tests migrate over and over and often on SQLite. Switch it on when your tests wipe CBX's database too and want its tables made again. |

When it does not run is in the Platform Guide, section 4.

## 10. Behaviour

| Key | Variable | Default | What it is |
|---|---|---|---|
| `warnings` | `CBX_WARNINGS` | `log` | A PHP warning or notice in CBX's own code (the component, the customization folder). `log` writes it to your application's log and answers the page, as the other platforms do. `throw` leaves it to Laravel, which makes an error page of it. |
| `host_services` | none | none | Classes of your own for what the host answers to CBX (how mail is sent, who the customers are, the addresses): the contract and your class, which usually extends the package's. See the Platform Guide, section 11 and 13. |
| `test_routes` | `CBX_TEST_ROUTES` | `false` | A test system only: routes below `/cbx-test` for the component's stand-ins and the test controller. Never on a shop. A release package has neither the stand-ins nor the test controller. |

```php
'host_services' => [
    \Rovexo\CbxCore\Framework\Platform\Mailer::class => \App\Cbx\Mailer::class,
],
```

## 11. Settings of Laravel that CBX uses

Nothing to set for CBX, but worth knowing when something looks wrong:

| Laravel's setting | What CBX takes from it |
|---|---|
| `APP_URL` | the store's address, unless `url` names another |
| `APP_KEY` | it is CBX's site secret. Everything CBX stores encrypted is encrypted with a key derived from it: payment credentials, webhook secrets, the tokens of connected services, PunchOut secrets, the secrets of authenticator apps. Mails that wait in the queue are encrypted with the key itself. Under a new key none of it opens until `php artisan configbox:secrets:rotate` has encrypted the stored values again with it ([Deployment, section 12](com_configbox_laravel_deployment.md#12-backup-and-restore)). Passkeys go on working, sign-in backup codes are made anew, and the queue should be empty before |
| `config/database.php` | the credentials and the prefix of the connection CBX signs in with |
| `config/auth.php` | the guard and the user model of the customers |
| `config/mail.php` | the mailer and the sender |
| `config/queue.php` | where mails wait, with `mail.queue` on |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE` | what your application calls a language, see `locale.names` |
| the scheduler (`php artisan schedule:run` every minute) | CBX's recurring jobs |

## 12. All variables at a glance

`CBX_DIR`, `CBX_CUSTOMIZATION_DIR`, `CBX_DATA_DIR`, `CBX_RELEASE`, `CBX_CONNECTION`, `CBX_URL`,
`CBX_FURTHER_HOSTS`, `CBX_FURTHER_LANGUAGES`, `CBX_FOLLOW_LOCALE`, `CBX_GUARD`, `CBX_ACCOUNT_SYNC`,
`CBX_MAILER`, `CBX_MAIL_QUEUE`, `CBX_MAIL_QUEUE_CONNECTION`, `CBX_MAIL_QUEUE_NAME`, `CBX_MAIL_TRIES`,
`CBX_MAIL_BACKOFF`, `CBX_UPDATES_WITH_MIGRATE`, `CBX_UPDATES_IN_TESTS`, `CBX_WARNINGS`,
`CBX_TEST_ROUTES`.

A yes/no variable is written `true` or `false`.
