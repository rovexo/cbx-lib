---
description: "The typed platform interfaces of CBX: what each one answers, which ones only some hosts have, how a service asks for one, how a store puts its own class in and how a host starts CBX."
---

# Customization — Platform interfaces

CBX runs inside a host: Joomla, WordPress, Magento, a Laravel or Symfony application, or on its own. Everything it needs from the host —
folders, addresses, accounts, languages, the page's head, mail — it asks through the **platform**.

The platform used to be one object with about 240 methods and no types (`KenedoPlatform::p()`). It is still
there and keeps working. In front of it stand **34 small interfaces**, one per concern, with full types.
New code asks for the interface it needs. A store or a host can put its own class behind any of them.

All but `CacheStore` are in the namespace `Rovexo\CbxCore\Framework\Platform`.

Read [Service classes in `src/`](com_configbox_service_classes.md) first. Paths are relative to the
customization folder of your platform.

## 1. The interfaces

| Interface | What it answers | There on |
|---|---|---|
| `Paths` | Folders on disk and their addresses: the component, its assets, the cache, the customization folder, customer and store data, temporary files, logs | every host |
| `Urls` | The store's address, links to pages and endpoints, the sign-in and password pages, which area a request is in | every host |
| `LastingEndpoints` | The path at which programs outside reach a task (the messages of payment providers), where it is not `index.php` | the host's `Urls` may implement it; `StandaloneUrls` does |
| `HostUsers` | The host's accounts: who is signed in, names and contact data, finding and creating accounts, signing in and out, passwords | every host |
| `BackOfficeUsers` | The people of the back office and what they may do | every host |
| `StaffRights` | The back office's roles and the permissions they hold | every host |
| `Languages` | The language of the request and the languages of the website | every host |
| `Document` | The page being built: title, meta tags, scripts, styles, the HTML editor | every host |
| `HeadLinks` | A `<link>` in the head of the page (the catalogue for assistants). Without it the page has none | the host's `Document` may implement it; `StandaloneDocument` does |
| `Mailer` | The sender's name and address, and sending an e-mail | every host |
| `HostSettings` | The host's version, time zone, site name, debug switch and secret | every host |
| `HostCommerce` | Whether the host owns the cart, the checkout or the product pages, and the host's product pages and prices | every host |
| `Csrf` | The form token's name and value | every host |
| `HostGroups` | The host's user groups and access levels, and who is in them | hosts whose groups CBX can set up (Joomla, WordPress) |
| `AccountSecurity` | Authenticator apps, backup codes, passkeys and the second sign-in step | hosts that have at least one of them |
| `BackOfficeSignIn` | Checks a back-office user's password and second step for the page Approvals of the website, and lets a request work as that user | hosts whose back office has users of its own (Magento) |
| `HostOrders` | The host's own cart and orders for a quote | hosts that place the orders themselves (Magento) |
| `HostTaxes` | The tax rate of a product the host sells itself | hosts that tax the products (Magento) |
| `StorefrontMenu` | The website menu CBX can add its pages to | hosts with such a menu (Joomla, WordPress) |
| `SearchIndex` | Hands changed products to the host's search | hosts with a search adapter |
| `Messages` | Puts a message where the visitor's next page shows it | every host |
| `ResponseHead` | The status and headers of an answer that is not made by a task | every host |
| `DatabaseAccess` | How CBX gets into the database, and the table prefix | every host |
| `ErrorHandling` | Sets and takes back the handlers for errors and exceptions | every host |
| `SampleData` | What the host adds when sample data is made: its own product pages, accounts and orders | hosts that add something |
| `TestPaths` | The addresses of the stand-ins for outside services on a test system | test systems |
| `HostPrices` | Whether prices are entered and shown without tax, and the currencies, where the host decides that | hosts with a shop of their own (Magento) |
| `RecordPages` | The pages the host keeps for each product, page and list: renewing them, their address words, the code that shows a record in a text | hosts that keep such pages (WordPress) |
| `MenuPages` | The storefront's menu items, where they give the pages of CBX their address | hosts whose menu makes the addresses (Joomla) |
| `BackOfficeMenu` | Where the menu of CBX is: a column of its own, the host's sidebar, or the host's own menu | hosts where it is not the column |
| `AccountGroups` | The groups of the host a customer group of CBX can stand for | Joomla, Magento |
| `SearchProviders` | Lets the website's search answer for the catalog | hosts with such a search (Joomla) |
| `HostAccountOrders` | The host's own orders of shop accounts, for the customer area's Orders tab ([The shop's orders in the customer area](com_configbox_customer_area_host_orders.md)) | hosts that run the checkout (Magento) |
| `SetupQuestions` | Whether the owner is asked for the languages and the shop's address | hosts where the usual answer is wrong (Joomla, WordPress) |
| `HostEvents` | Hears every event of CBX, after the observers | hosts with events of their own ([Events, log and cache](#events-log-and-cache-of-the-host)) |
| `HostLog` | Gets each line of the log, beside the files or in their place | hosts with a log of their own |
| `Rovexo\CbxCore\Framework\Cache\CacheStore` | Keeps the cache's lasting entries and versions in the place of files | hosts with several web servers, or a disk that does not last |
| `SharedConnection` | Hands over the application's database connection, so that both work in one transaction ([One database connection](#one-database-connection)) | frameworks |
| `HostQueries` | Hears each statement CBX sent, with its values, its time and the database's refusal | hosts with a query log or a profiler |

Each method says which method of the old platform it stands for: `#[PlatformMethod('getDirCache')]`.
Most names are the same. From `HostPrices` on they are newer than the old platform: it has no methods for them, so ask the interface.

### What an answer means

- A text that is not there is the empty text `''`. A missing account or record id is `0`.
- A group id is a number (Joomla) or a name (WordPress). `0` is "no group".
- `null` means "this host cannot say": `getHostProductPriceNet()` is `null` where the host keeps no
  prices, and `0.0` where it keeps a price of nothing.
- Records of the host (an account, a group, a language) stay plain arrays and objects. The doc comment of
  each method names their fields.

## 2. Asking for one

In a service, take it through the constructor:

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Exports;

use Rovexo\CbxCore\Framework\Platform\Paths;

class PriceListExport
{
    public function __construct(protected Paths $paths)
    {
    }

    public function getFile(): string
    {
        return $this->paths->getDirDataStore() . '/private/price-list.csv';
    }
}
```

Anywhere else — a template, an observer, a controller:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\Urls;

$link = Cbx::get(Urls::class)->getRoute('index.php?option=com_configbox&view=cart');
```

### What only some hosts have

Ask whether it is there before you use it:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\HostOrders;

if (Cbx::container()->has(HostOrders::class)) {
    $cartUrl = Cbx::get(HostOrders::class)->getHostCartUrl();
}
```

`Cbx::get()` fails with a message when the host does not have it.

In a constructor, let the parameter be empty. It is filled when the host has the interface and stays
`null` when it has not:

```php
public function __construct(protected ?HostOrders $orders = null)
{
}
```

### Ask what the website can do, not which one it is

`KenedoPlatform::getName()` stays for stores: a customization runs on one website and may know which. The core does not
ask for the name any more, so that a new host works without a change in it. For a class that runs on several, ask the
interface that knows (`Cbx::get(HostCommerce::class)->hostOwnsCheckout()`), or `OnlyWhere` for a field, a setup step or a
menu entry:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\OnlyWhere;

if (Cbx::get(OnlyWhere::class)->is(OnlyWhere::CBX_HAS_CHECKOUT)) {
    // the orders are the ones of CBX
}
```

Its constants are listed under
[`platforms`](../technical/com_configbox_property_definition_settings.md#11-platforms--a-property-that-only-applies-on-some-platforms).

## 3. Putting your own class in

### A store: change one method

Extend the class that answers on your website. Which one that is depends on the host:

| Host | The class behind `Mailer` | The others |
|---|---|---|
| Joomla | `Rovexo\CbxJoomla\Site\JoomlaMailer` | listed in `JoomlaHost::getServices()`, `administrator/components/com_configbox/src/Host/JoomlaHost.php` |
| WordPress | `Rovexo\CbxWordpress\WordPressMailer` | listed in `WordPressHost::getServices()`, `wp-content/plugins/configbox/src/Host/WordPressHost.php` |
| Magento | the interface's default, `Rovexo\CbxCore\Framework\Platform\Legacy\LegacyMailer`, which asks the old platform class | `src/Framework/Platform/Legacy/` |
| Laravel | `Rovexo\CbxLaravel\Platform\LaravelMailer` | listed in `LaravelHost::getServices()`, `vendor/rovexo/cbx-laravel/src/LaravelHost.php` |
| Symfony | `Rovexo\CbxSymfony\Host\SymfonyMailer` | listed in `SymfonyHost::getServices()`, `vendor/rovexo/cbx-symfony/src/Host/SymfonyHost.php` |

On Joomla, WordPress, Laravel and Symfony your class has the interface's name and path. To change the sender's name of all mails, write
`src/Framework/Platform/Mailer.php`:

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Framework\Platform;

class Mailer extends \Rovexo\CbxJoomla\Site\JoomlaMailer
{
    public function getMailerFromName(): string
    {
        return parent::getMailerFromName() . ' (Sales)';
    }
}
```

On WordPress the same with `extends \Rovexo\CbxWordpress\WordPressMailer`, on Laravel with
`extends \Rovexo\CbxLaravel\Platform\LaravelMailer`, on Symfony with `extends \Rovexo\CbxSymfony\Host\SymfonyMailer`.

> **Platform note (Laravel):** a binding in Laravel's container (`$this->app->bind(...)`) does not reach CBX, which
> makes the host's classes itself. The class in the customization folder is the way.

> **Platform note (Symfony):** a service definition or a decoration in Symfony's container does not reach CBX
> either. Besides the class in the customization folder, the application can name a class of its own for an
> interface in its settings (`cbx.services` in `config/packages/cbx.yaml`); the customization folder's class comes
> first. More in the
> [Symfony platform guide](../platform/symfony/com_configbox_symfony_platform_guide.md#10-customizing)
> and, with every door of the bundle, in
> [Extending CBX on Symfony](../platform/symfony/com_configbox_symfony_extending.md).

On Magento it has the default's name and path, `src/Framework/Platform/Legacy/LegacyMailer.php`:

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Framework\Platform\Legacy;

class LegacyMailer extends \Rovexo\CbxCore\Framework\Platform\Legacy\LegacyMailer
{
    public function getMailerFromName(): string
    {
        return parent::getMailerFromName() . ' (Sales)';
    }
}
```

Do not extend a `Legacy…` class on Joomla or WordPress: it asks the old platform object, which asks your class again, and the answer
is empty.

### A store: replace it whole

Write a class with the interface's name under the same path, `src/Framework/Platform/Mailer.php`. It
has to implement the interface. It may take the host's class through its constructor and use it for the rest (on Joomla `JoomlaMailer`, on WordPress `WordPressMailer`):

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Framework\Platform;

use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyMailer;

class Mailer implements \Rovexo\CbxCore\Framework\Platform\Mailer
{
    public function __construct(protected LegacyMailer $hostMailer)
    {
    }

    public function getMailerFromName(): string
    {
        return 'Sales team';
    }

    public function getMailerFromEmail(): string
    {
        return $this->hostMailer->getMailerFromEmail();
    }

    public function sendEmail(string $from, string $fromName, string|array $recipient, string $subject, string $body, bool $isHtml = false, string|array|null $cc = null, string|array|null $bcc = null, string|array|null $attachmentPath = null): bool
    {
        // hand the mail to your own service
        return true;
    }
}
```

This also works for an interface the host does not have: a store that writes
`src/Framework/Platform/SearchIndex.php` has a search index on any host.

A class under an interface's path that does not implement it is refused with a message naming both.

### Checking your class

`php build/customization-check.php <your customization folder>` compares a class that extends a default
with the component, method by method, like every other class in `src/`. It does not compare a class
that implements an interface directly: PHP refuses such a class itself when a method does not fit.
Extend the default where you can.

### A host

A host module binds its own class. It can do so at any time, before or after CBX starts:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\Mailer;

Cbx::container()->bind(Mailer::class, \Vendor\Module\QueueMailer::class);
```

A bound class comes before a store's class and before the default.

A host that is none of the four says who it is and hands over its services in one place: see
[A host of your own](#5-a-host-of-your-own).

### The order

For an interface, the first of these is used:

1. what the host set, bound or gave a factory for (`set()`, `factory()`, `bind()`),
2. the store's class of the interface's own path,
3. the store's class of the default's path,
4. the class the host brings (`Host::getServices()`),
5. the default.

## 4. What your class changes today

**On Joomla: every call.** CBX's old platform object (`KenedoPlatform::p()->sendEmail()`) asks the interfaces there, and so
your class.

**On WordPress: every call as well**, except for the few methods the old class still has itself
(`external/kenedo/platforms/wordpress/general.php`): code that asks the old object for one of those does not reach your
class.

**On Laravel and Symfony: every call.** There is no old platform class; the old object asks the interfaces.

**On Magento: only code that asks the interface.** Most of CBX still asks the old platform object, and those
calls do not go through your class yet. Until they do, use the way the area documents today (an observer event, a
template override, a platform override).

Your own code can use the interfaces from now on.

## 5. A host of your own

CBX can run inside something it does not know. The host requires one file, writes one class and starts CBX
with it:

```php
require_once $componentDir . '/src/autoload.php';

\Rovexo\CbxCore\Cbx::boot(new \Vendor\Module\MyHost());
```

`src/autoload.php` only makes the classes known. Whatever needs no more than names (the help of a console
command, for example) can stop there.

`Cbx::boot()` can be called at any time, from anywhere and as often as needed: a scheduled job or a sign-in
may come before the host's usual start. CBX starts once. When a start fails, the next call tries again.

The class implements `Rovexo\CbxCore\Framework\Platform\Host`:

| Method | What it gives |
|---|---|
| `getName()` | The host's name in small letters: `laravel` |
| `getContractsVersion()` | The version of the interfaces the host was written for, as a number in your code. Not `Contracts::VERSION`: the comparison of the two is the point. CBX refuses a host with another version and says which package to update |
| `getCustomizationDir()` | The store's customization folder. It is asked before any service is there |
| `getServices()` | Interface => class name, or a function that makes the object |
| `start()` | What the host has to do before CBX goes on. Usually nothing |

Name the class wherever that is possible, not a function: a store's class in `CbxCustom\` that extends a class of the host is
made by CBX's container, with the constructor it inherits. What a host's class needs from the application (its mailer, its
settings, its own container) comes through a class of the host's that is named in `getServices()` as well.

A complete host in five short files, with its web page and its console, is in the component's repository:
`tests/php/fixtures/example-host/`; one for Laravel is in `tests/php/fixtures/laravel-host/`.

**Required:** `Paths`, `Urls`, `Languages`, `HostSettings`, `DatabaseAccess`, `ResponseHead` and
`Rovexo\CbxCore\Framework\Http\ResponseDelivery`. **Everything else** may be left out: CBX then gets "this
host has none" as the answer - nobody is signed in, there are no groups, no mail is sent. A host may also
bring its own `Database`, `Session`, `Request`, `HtmlFilter` and `Cookies`.

### A request

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Http\ResponseDelivery;
use Rovexo\CbxCore\Framework\Kernel;

$request = new Request($query, $post, $server, $cookies);
Cbx::container()->set(Request::class, $request);

$response = Cbx::get(Kernel::class)->handle($request);
Cbx::get(ResponseDelivery::class)->deliver($response);
```

- The values of the `Request` are what the visitor sent. A host that adds slashes to its arrays takes them
  off for the `Request` only. It leaves `$_GET` and `$_POST` alone: stores' code reads them.
- `deliver()` is the host's last step. It puts a page into the host's page, sends everything else as it is,
  and may end the request. CBX itself ends nothing.
- A page that cannot be shown throws. The exception's code says why, where it is a number from 400 to 499: 404, there
  is no such page; 403, not for this visitor. The host answers with its own page and that status.
- Code of CBX that runs outside of `Kernel::handle()` and redirects throws `TaskEnded`. Its
  `getResponse()` is what the host then delivers.
- CBX sets its cookies through `Rovexo\CbxCore\Framework\Http\Cookies`. Without anything of the host's, PHP sends them. A host with
  responses of its own names `CollectedCookies` in `getServices()` and moves what `take()` gives into its response.
- A host that finishes the answer before it tidies up calls `Session::store()` first: the browser's next request may come at
  once.
- A process that answers many requests calls `Kernel::forgetRequest()` after each.
- A view in a page that is the host's (a module, a shortcode, a block) is shown with `Kernel::renderView()`. It never
  redirects and never ends the request. See
  [Tasks and responses, §7](com_configbox_tasks_and_responses.md#7-how-a-host-asks-the-kernel).
- A page cache of the host's keeps a response only when `isPublic()` is true and `getMaxAge()` is more than 0. It keeps one
  copy for each combination of what `getVariesBy()` names (language, currency, customer group), or none at all.
  `getKeepingHeaders()` gives the same as headers, together with `X-Robots-Tag`; `send()` sends them.
- A host that makes a response of its own takes `getHeadersToSend()`: every header, with the content type and what keeps private
  answers out of caches.
- A `FileResponse` with `getStream()` is written while it is sent. Call the function where the host can send in pieces,
  or `getBody()` once where it cannot.

### Events, log and cache of the host

Three interfaces connect CBX to what a framework has already. All three may be left out.

**`HostEvents`** hears every event, after all observers. A listener of the host's then needs no observer file and no
connector:

```php
use Rovexo\CbxCore\Framework\Platform\HostEvents;

class MyEvents implements HostEvents
{
    public function __construct(protected MyDispatcher $dispatcher)
    {
    }

    public function handleEvent(string $event, array $arguments): mixed
    {
        return $this->dispatcher->dispatch('cbx.' . $event, $arguments);
    }
}
```

- The names and arguments are those of [Events & Observers](com_configbox_events_and_observers.md#5-the-event-catalog).
- An argument the event hands over to be changed is a reference in the list: `$arguments[0] = ...` changes it for CBX.
- The answer counts as an observer's, and as the last one. Return `null` to say nothing.
- It is called for every event of a request, so find out quickly that nobody listens.

**`HostLog`** gets each line as a `Rovexo\CbxCore\Framework\Logging\LogLine`: channel, message, name of the file, identifier,
origin, time (UTC) and, for faults, how the code came there. `getPsrLevel()` names the level for a PSR-3 logger:

```php
public function keepLine(LogLine $line): bool
{
    $this->logger->log($line->getPsrLevel(), $line->message, ['channel' => $line->level, 'identifier' => $line->identifier]);

    return true; // kept: CBX writes no file. false: it is in the file as well
}
```

A line for which it throws, and a line logged while it works, goes to the file. Lines can hold e-mail and IP addresses:
the host then sees to how long they are kept.

**`CacheStore`** takes the place of the cache's files. The versions that make entries out of date are kept in it too, so a save
or a purge on one web server reaches the others. Shared memory (APCu) stays in front of it where there is some. CBX has to be in
the same folder on every server: the folder's path is part of the keys. See [The cache](../technical/com_configbox_cache.md#stores).

What a framework's cache can and cannot do is no obstacle:

- **Keys** hold `. _ - @` and a path, so they can be longer than a cache takes. Keep an entry under a hash of its key then.
- **`deleteAllBut()`** only makes room. The generation is part of every key: after a purge nobody asks for the entries before
  it. A cache that cannot list its keys does nothing here and gives its entries a lifetime (a month, say).
- **An entry that is gone** is built again. When the entry with the versions is gone, a new generation starts.
- **Locks** are apart from entries: a lock can have the key of an entry. Exactly one process may get a lock, also when two ask
  at the same moment. A cache that has no "add if absent" needs a lock from elsewhere (`symfony/lock`, `GET_LOCK()`).

The check below tries all of `CacheStore` with two entries of its own.

### An encrypted database connection

```php
use Rovexo\CbxCore\Framework\Platform\DatabaseCredentials;
use Rovexo\CbxCore\Framework\Platform\DatabaseTls;

new DatabaseCredentials($host, $user, $password, $database, $prefix, tls: new DatabaseTls(caFile: '/etc/ssl/database-ca.pem'));
```

| `DatabaseTls` | |
|---|---|
| `caFile` | The certificates of who signed the server's. Without it: those PHP and the system trust |
| `verify` | `true`: the server's certificate and its name are checked, and without a match there is no connection. `false`: encrypted only |
| `certificateFile`, `keyFile` | The client's own, where the server asks for one |

Without `tls` the connection is made as before.

### Two database connections

CBX opens a connection of its own with what `DatabaseAccess` gives it. Neither side sees what the other has
not committed yet. This matters where the host makes an account while CBX is inside a transaction. The
table prefix is read once per process.

### One database connection

A host that implements `SharedConnection` hands its own connection over, a `PDO` or a `mysqli`. CBX opens none then:

- What the application writes in a transaction CBX sees at once, and the other way round.
- A rollback of the application takes back what CBX wrote.
- A test that rolls its database back rolls CBX back too.

`DatabaseAccess` is still needed. CBX takes the prefix of the tables from it.

| Method | What it does |
|---|---|
| `getConnection()` | The connection. Asked with every statement, so a new one after a reconnect is seen. With servers for reading and writing: the one for writing |
| `isInTransaction()` | Whether a transaction is open, whoever began it |
| `begin()`, `commit()`, `rollBack()` | The application's own methods. One level of CBX is one level of the application's: the inner ones are savepoints |
| `afterCommit($work)` | Does the work once the outermost level is committed; drops it when a level around it is rolled back; does it at once without a transaction |
| `afterTransaction($work)` | Does the work when the outermost level has ended, either way |

**What the connection has to be like.** CBX looks once per connection. It does not change what is wrong: the first statement
throws and says what does not fit.

| | |
|---|---|
| Character set | `utf8mb4` |
| SQL mode | Has `STRICT_TRANS_TABLES` or `STRICT_ALL_TABLES`. Has none of `ANSI_QUOTES`, `PIPES_AS_CONCAT`, `NO_BACKSLASH_ESCAPES`, `NO_UNSIGNED_SUBTRACTION`, `HIGH_NOT_PRECEDENCE`; on MariaDB not `ONLY_FULL_GROUP_BY` either. The strict mode of the frameworks fits |
| Time zone | Any. A statement of CBX that asks for the time (`NOW()`) gets UTC for itself, and the application's zone is put back. In UTC two small statements are saved each time |
| `group_concat_max_len` | Raised to 20,000 where it is lower. This is the one setting CBX changes |

PDO's own settings (`ATTR_EMULATE_PREPARES`, `ATTR_STRINGIFY_FETCHES`, the error mode) may be as they are. CBX sets what it
needs for one statement and puts it back.

**What to know before you switch it on:**

- **A table cannot be changed inside a transaction.** `CREATE`, `ALTER`, `DROP`, `RENAME` and `TRUNCATE` end it, with
  everything written so far kept. CBX refuses to send them while one is open, and its updates do not start.
- **CBX's session, cart and records are in the transaction too.** What a visitor did in a request is gone when the application
  rolls it back.
- **After a deadlock** the server has rolled back everything, not only the inner level. CBX sends nothing more until the
  outermost level has ended. `rollBack()` must not fail because the savepoint is gone.
- **Rows of `$db->query()`** are an object with the methods of `mysqli_result` (`fetch_row()`, `fetch_assoc()`,
  `fetch_object()`, `free()`, `num_rows`). A store's code that gives them to PHP's functions (`mysqli_fetch_assoc($rows)`)
  has to call the method in their place. The `load...()` methods need no change.
- **A refused statement** throws CBX's exception with the database's number as its code (1062 for a duplicate), never the
  driver's own.
- **`getInitQueries.php`** of the store is for CBX's own connection and is not run here.

### Hearing the statements

`HostQueries` has one method, called after each statement, on CBX's own connection as well:

```php
use Rovexo\CbxCore\Framework\Platform\HostQueries;
use Rovexo\CbxCore\Framework\Platform\SentQuery;

class MyQueryLog implements HostQueries
{
    public function querySent(SentQuery $query): void
    {
        $this->profiler->add($query->sql, $query->values, $query->milliseconds, $query->hasFailed() ? $query->errorMessage : null);
    }
}
```

`SentQuery` also has `startedAt`, `errorNumber` and `isOnHostConnection` (whether it went over your `SharedConnection`). Statements
without placeholders have their values in the text, customers' data among them. A refused statement is a line of the log
(`db_error`) as well. What CBX does to begin and end a transaction is not told.

Send no statement from `querySent()` over the same connection: CBX has yet to ask for the new record's id. Keep the reports and
write them when the request ends. Without a class for it nothing is collected.

### The old platform object

Your host does not need one. `KenedoPlatform::p()` is then an `OldPlatform`: it has every method of the old
object, and passes each call on to the interface that answers it now.

A host that has an old platform class can move step by step. The class extends
`Rovexo\CbxCore\Framework\Platform\OldPlatform`, and the host implements `BringsOldPlatform` as well. What the
class still declares answers as before. What is deleted there is answered by the host's service.

### Checking it

`Rovexo\CbxCore\Framework\Platform\Check\ContractChecks` holds a started host against the interfaces. It
signs nobody in and sends nothing, and writes nothing but the two entries in a `CacheStore`, which it removes. For a
`SharedConnection` it begins and ends a few empty transactions:

```php
foreach (Cbx::get(ContractChecks::class)->run(Cbx::container()) as $check) {
    if ($check->hasFailed()) {
        echo $check->contract . ': ' . $check->what . ' - ' . $check->detail . "\n";
    }
}
```

The example to copy is the standalone host: `src/Framework/Platform/Standalone/`. CBX uses it where it finds
no host. Its settings come from `cbx-settings.php` in the folder two levels above the component:

```php
<?php

use Rovexo\CbxCore\Framework\Platform\DatabaseCredentials;

return [
    'baseUrl' => 'https://store.example',
    'siteName' => 'The store',
    'database' => new DatabaseCredentials(/* host, user, password, database, prefix */),
];
```

The names are the parameters of `StandaloneSettings`.

## 6. What has no interface

| Old method | Where it is now |
|---|---|
| `redirect()`, `endRequest()`, `renderOutput()` | A task returns a response and the host delivers it: [Tasks and responses](com_configbox_tasks_and_responses.md) |
| `getOutputMode()` | `Http\Request::getOutputMode()` |
| `registerShutdownFunction()` | `Kernel::atEndOfRequest()` |
| `getDb()` | [The database interface](com_configbox_database_interface.md) |
| `triggerEvent()`, `autoload()`, `raiseError()`, `getConfigOffset()` | Nothing in CBX needs them |

`KenedoPlatform::p()` still has all of them.

## 7. Rules for a class of your own

- Declare each method as the interface does, types included.
- Answer in the declared type. The defaults bring the old platform's answers into it (a missing name
  becomes `''`, an id in text becomes a number); your class has to do the same.
- `protected`, not `private`, and no `final`: another customization may extend your class.
- Take what you need through the constructor. Do not read `$_SERVER`, `$_GET` or other globals.
- On WordPress, a class of your own for `Document`, `Messages` or `StorefrontMenu` extends the plugin's class
  (`Rovexo\CbxWordpress\WordPressDocument`, `WordPressMessages`, `WordPressStorefrontMenu`), or implements the plugin's
  interface as well (`PrintsScriptDeclarations`, `KeepsMessages`, `KnowsMenuAudiences`). Without it the plugin prints no
  inline scripts for you, shows and carries over no messages, and shows every entry of the storefront menu.
