# CBX on Laravel — Extending

> **Audience:** developers who change or extend CBX inside a Laravel application, and AI agents
> working on one · **Scope:** nine worked examples, each with the file, the code and a way to check
> it: a template, a class behind a contract, a layout, a view of CBX in your own page, an observer,
> an artisan command, the users' columns, a mail job, a search page · **Last reviewed:** 2026-12-30
>
> **Where this fits:** the [Platform Guide](com_configbox_laravel_platform_guide.md), section 11,
> says which layer a change belongs to. The settings the examples name are explained in
> [Configuration](com_configbox_laravel_configuration.md). The methods of the customization folder
> are the component's, the same on every platform: each example links to its guide.

**TL;DR** — What is CBX's (a page's HTML, a text, behaviour when something is stored) is changed in
the customization folder, `cbx/customization/`, and works on every platform. What is the host's
(the layout around a page, your own pages, commands, jobs, the users) is changed with Laravel's
usual means and the settings of `config/cbx.php`. Nothing in either package is edited: no class of
theirs is `final`, and the host package has nothing `private`.

Paths are relative to the application's folder. `cbx/customization/` is the setting
`customization_dir`. The component is at `vendor/rovexo/cbx-lib/`, the host package at
`vendor/rovexo/cbx-laravel/`.

Examples that change `config/cbx.php` need your own copy of the file:
`php artisan vendor:publish --tag=cbx-config`, or a file written by hand that holds only what
differs. On a site with a cached configuration run `php artisan config:cache` again after a change.

---

## 1. A template of your own

**What:** the page of an empty cart gets a line of your own.

CBX looks for a template in the customization folder, at `templates/<view>/<template>.php`,
before it takes the one in the view's own folder, `views/<view>/tmpl/<template>.php`. Copy the
original and change the copy:

```bash
mkdir -p cbx/customization/templates/cart
cp vendor/rovexo/cbx-lib/views/cart/tmpl/emptycart.php cbx/customization/templates/cart/emptycart.php
```

**File:** `cbx/customization/templates/cart/emptycart.php`. Add a paragraph below the existing
text of the notice:

```php
		<div class="cb-card cb-cart-empty empty-cart-notice">
			<p><?php echo KText::_('You have no products in your cart.');?></p>
			<p class="our-cart-hint"><?php echo KText::_('Our planners are happy to help you choose.');?></p>
```

Leave the rest of the file as it is, the line `defined('CB_VALID_ENTRY') or die();` at its top
included.

**Check:** open `/shop/cart` with an empty cart. The new line is on the page.

- A text goes through `KText::_()`, so that a translation can be given for it in
  `cbx/customization/language_overrides/<tag>/overrides.ini`.
- A template that loads its parts with `$this->renderView('<part>')` can have one part replaced
  alone: `templates/<view>/<part>.php`.
- A copied template stays as it was when an update changes the original. Compare your copies with
  the new originals after every update of CBX.
- The whole method: [Overriding views and templates](../../customization/com_configbox_overriding_views_and_templates.md).

## 2. Your own class behind a contract

**What:** the sender's name of every mail of CBX gets a prefix.

CBX asks its host through contracts, the interfaces in `Rovexo\CbxCore\Framework\Platform`. The
contract for mails is `Rovexo\CbxCore\Framework\Platform\Mailer`, and the package answers it with
`Rovexo\CbxLaravel\Platform\LaravelMailer`:

```php
public function getMailerFromName(): string
public function getMailerFromEmail(): string
public function sendEmail(
    string $from,
    string $fromName,
    string|array $recipient,
    string $subject,
    string $body,
    bool $isHtml = false,
    string|array|null $cc = null,
    string|array|null $bcc = null,
    string|array|null $attachmentPath = null,
): bool
```

Which contract answers what is in the Platform Guide, section 13. There are two ways to put your
own class in. Use one of them.

### The Laravel way: `host_services`

**File:** `app/Cbx/Mailer.php`

```php
<?php

namespace App\Cbx;

use Rovexo\CbxLaravel\Platform\LaravelMailer;

class Mailer extends LaravelMailer
{
    public function getMailerFromName(): string
    {
        return 'Our planners at ' . parent::getMailerFromName();
    }
}
```

**File:** `config/cbx.php`

```php
'host_services' => [
    \Rovexo\CbxCore\Framework\Platform\Mailer::class => \App\Cbx\Mailer::class,
],
```

A pair counts only when both the contract and your class exist. A misspelled name is left out
without a message, and the package's class goes on answering.

### The way of every platform: a class under `CbxCustom\`

**File:** `cbx/customization/src/Framework/Platform/Mailer.php`

```php
<?php

namespace CbxCustom\Framework\Platform;

class Mailer extends \Rovexo\CbxLaravel\Platform\LaravelMailer
{
    public function getMailerFromName(): string
    {
        return 'Our planners at ' . parent::getMailerFromName();
    }
}
```

The class has the contract's name and its path under `CbxCustom\`. No setting names it. It comes
before `host_services`: with both in place, the class in the customization folder answers.

**Check:** the command of section 6 prints the sender's name as CBX gets it:

```bash
php artisan shop:sender
```

- **A binding in Laravel's container does neither.** CBX makes the host's classes itself, so
  `$this->app->bind(Mailer::class, …)` in a service provider never reaches it.
- The other platform classes are replaced the same way, for example
  `Rovexo\CbxLaravel\Platform\LaravelUsers` behind the contract `HostUsers` (section 7).
- Background: [Platform interfaces](../../customization/com_configbox_platform_interfaces.md),
  section 3, and [Service classes](../../customization/com_configbox_service_classes.md) for
  replacing a class of CBX that is no contract.

## 3. Your own layout

**What:** the pages of the shop appear in your application's own frame.

The view named in `layout` is the page around a page of CBX. It gets:

| Variable | What |
|---|---|
| `$page` | what CBX wants in the head and at the end of the body; `$page->title` is the page's title, `''` where it has none |
| `$body` | the HTML of the page |
| `$language` | the tag of the page's language (`de-DE`) |
| `$messages` | CBX's messages for the visitor ("Saved.", why a sign-in was refused) |
| `$currencies` | the HTML of CBX's currency choice; `''` for a store with one currency, and on a page that is the same for every visitor |

It has to print the head with `@include('cbx::parts.head')`, the messages with
`@include('cbx::messages')`, the body, and what CBX wants before `</body>` with
`@include('cbx::parts.body-end')`. `cbx::parts.head` prints everything CBX wants in the head.
Beside it, the layout prints the title and nothing else of `$page` in the head.

**File:** `resources/views/layouts/shop.blade.php`

```blade
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ ($page->title !== '') ? $page->title : config('app.name') }}</title>
@include('cbx::parts.head')
</head>
<body>
<header>… your own header …</header>
@include('cbx::parts.languages')
@include('cbx::parts.currencies')
@include('cbx::messages')
{!! $body !!}
<footer>… your own footer …</footer>
@include('cbx::parts.body-end')
</body>
</html>
```

**File:** `config/cbx.php`

```php
'layout' => 'layouts.shop',
```

| Part | Prints | Needed |
|---|---|---|
| `cbx::parts.head` | everything CBX wants in the head, in CBX's order: its meta tags, the canonical address, the links it names for the head (`rel="ai-catalog"` is one), its stylesheets, styles and scripts, and its code for the head. The last five come through the part `cbx::parts.assets` | yes |
| `cbx::messages` | the messages, in a place that is on every page, empty when there is nothing to say | yes |
| `{!! $body !!}` | the page. It is HTML: print it unescaped | yes |
| `cbx::parts.body-end` | what CBX wants before `</body>` | yes |
| `cbx::parts.languages` | links to the same page in the languages the store shows; nothing for a store with one language | no |
| `cbx::parts.currencies` | the currency choice, where the store has more than one currency and the page is not the same for every visitor | no |

**Check:** open `/shop`. The page stands in your frame, the product list has its look, and the
browser's console shows no script that failed to load.

- For the language links your own way, ask
  `app(\Rovexo\CbxLaravel\Http\LanguageSwitch::class)->getLinks($language)`: each link has `tag`,
  `code`, `name`, `url` and `current`.
- The page CBX shows when it refuses a request (403, 404, 410) stands in the same layout. Its view
  is `cbx::unavailable`, or what `unavailable_view` names.
- To start from the package's layout instead: `php artisan vendor:publish --tag=cbx-views` copies
  the package's views to `resources/views/vendor/cbx/`. A published view shadows the package's on
  every update, so compare your copies after an update of the package.
- The back office has its own layout and frame (`back_office_layout`, `back_office_frame`): see
  Configuration, section 7.

## 4. A view of CBX inside your own page

**What:** a page of your application shows a product list of CBX between its own content.

### In a Blade template

**File:** `resources/views/planning.blade.php`

```blade
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <title>Our planning service</title>
    <x-cbx::head />
</head>
<body>
    <h1>Our planning service</h1>
    <x-cbx::view name="productlist" :values="['list_id' => 3]" />
    <x-cbx::body-end />
</body>
</html>
```

**File:** `routes/web.php`

```php
Route::view('/planning', 'planning');
```

| Tag | What |
|---|---|
| `<x-cbx::view name="…" :values="[…]" />` | prints the view. `values` are request values for this view only |
| `<x-cbx::head />` | the place in the head for the view's styles and scripts, the links CBX names for the head, and its code for the head |
| `<x-cbx::body-end />` | the place for what the view wants before `</body>` |

- **The route has to be in the middleware group `web`.** The middleware `FinishCbxResponse`, which
  the package adds to that group, fills the two places when the page is complete, stores CBX's
  session and adds its cookies. *Laravel's own:* the routes of `routes/web.php` are in that group.
- The two places may stand anywhere in the template, before the view too. Styles, scripts, CBX's
  code for the head and the links CBX names for the head (`rel="ai-catalog"`) are added: title,
  description and canonical address stay your page's own.
- **Which record.** A view that shows one record is told which by a value the view has a setter
  for: `list_id` for a product list, `page_id` for a page of the configurator, `prod_id` for a
  product page. Only plain values (a number, a text) are handed on.
- The view speaks your application's locale where the store has that language, and the store's
  main language otherwise.
- On a page that shows no view of CBX the two places stay the HTML comments they are
  (`<!--cbx:head-->`, `<!--cbx:body-end-->`), and CBX is not started.

### From a controller

**File:** `app/Http/Controllers/PlanningController.php`

```php
<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Rovexo\CbxLaravel\Http\CbxController;

class PlanningController extends Controller
{
    public function show(): View
    {
        $list = app(CbxController::class)->embed('productlist', ['list_id' => 3])->getBody();

        return view('planning-from-controller', ['list' => $list]);
    }
}
```

The template prints `{!! $list !!}` where the list should be, and keeps `<x-cbx::head />` and
`<x-cbx::body-end />`. The signature:

```php
public function embed(string $view, array $values = [], ?Closure $prepare = null): CbxResponse
```

`CbxResponse` is `Rovexo\CbxCore\Framework\Http\Response`. `embed()` never redirects and never
ends the request. The third argument is a function that gets the view
(`Rovexo\CbxCore\Framework\Mvc\View`) before it is shown and calls its setters your way; with it,
`$values` are no longer turned into setter calls.

**Check:** open `/planning`. The list is on the page, with its styles.

## 5. An observer

**What:** every time CBX stores a record, a line goes into your application's log.

An observer is a class whose method names are the names of events. CBX calls the method when the
event fires. Two things are needed: the file, and a row that names it.

**File:** `cbx/customization/custom_observers/StoredRecords.php`

```php
<?php
defined('CB_VALID_ENTRY') or die();

class ObserverStoredRecords {

    function onAfterStoreRecord($modelName, $data) {
        \Illuminate\Support\Facades\Log::info('CBX stored a record', ['model' => $modelName]);
    }

}
```

The class's name is `Observer` plus the file's name without `.php`.

**The row.** In the back office open the Connectors screen
(`/cbx-admin?controller=adminconnectors`), add a connector, give it a name, give it the file in
the field "Connector File", and publish it. The field takes a PHP file and keeps it in
`custom_observers/` of the customization folder. Without a published row the file is never
loaded, and nothing says so. A row that comes with your code instead of by hand is a migration of
the customization folder: the guide below shows it in its section 4.

**Check:** save any product in the back office, then look at the end of your application's log
(`storage/logs/laravel.log` with Laravel's default logging).

- The method's parameters have to match the event's, the `&` of a by-reference parameter
  included. The events and their parameters:
  [Events and observers](../../customization/com_configbox_events_and_observers.md), section 5.
- The list of connectors is cached. After writing a row straight into the database
  (`#__cbx_connectors`, for example in a migration), run `php artisan configbox:cache:clear`.
- An observer runs inside CBX, on every platform. Laravel's classes can be used in it, as above,
  but an observer that uses them no longer moves to another platform unchanged.
- A PHP warning in a file of the customization folder is written to your application's log and the
  page is answered (`CBX_WARNINGS`). An exception is Laravel's as always.

## 6. Your own artisan command that uses CBX

**What:** a command of your application asks CBX something. Here: the sender's name of CBX's
mails, which is also the check for section 2.

CBX is not running when a command of yours begins. `Rovexo\CbxLaravel\Runner` starts it:

```php
public function start(): void
```

In the console it starts CBX as a command of the store. It does nothing when CBX runs already.

**File:** `app/Console/Commands/ShopSender.php`

```php
<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\Mailer;
use Rovexo\CbxLaravel\Runner;

class ShopSender extends Command
{
    protected $signature = 'shop:sender';

    protected $description = 'Says under which name CBX sends its mails';

    public function handle(Runner $runner): int
    {
        $runner->start();

        /** @var Mailer $mailer */
        $mailer = Cbx::get(Mailer::class);

        $this->line($mailer->getMailerFromName() . ' <' . $mailer->getMailerFromEmail() . '>');

        return self::SUCCESS;
    }
}
```

**Check:**

```bash
php artisan shop:sender
```

It prints the name and the address of `mail.from` in `config/mail.php`, or what your class of
section 2 makes of them.

- **`Cbx::get(<class>)`** gives a service of CBX or the class behind a contract:
  `public static function get(string $service): object`.
- **Database updates stay a step of the deployment.** `Runner::start()` starts CBX without
  applying an update that waits; `cbx:host:install` and the end of `php artisan migrate` do that.
- **A long-running command** that uses CBX for many pieces of work calls `$runner->endWork()`
  between them: it drops what CBX kept for one piece (its request, the session, records and cache
  entries it remembered). A command that runs once and ends needs none of it. A queue worker gets
  it from the package after every job.
- **A command without a class.** The customization folder can declare commands in
  `cbx/customization/cli/commands.php`. They appear as `php artisan configbox:custom:<name>`, run
  with CBX started, and work on every platform:
  [Custom CLI commands](../../customization/com_configbox_custom_cli_commands.md).

## 7. Your own user model and columns

The shop's customers are the users of your application: the guard `accounts.guard` (the default
guard when it is not set) and the Eloquent model behind it. What CBX needs of them:

| Need | Where |
|---|---|
| a session guard | `config/auth.php`, `guards` |
| the provider's driver `eloquent` | `config/auth.php`, `providers` |
| a model that implements `Authenticatable`, as `Illuminate\Foundation\Auth\User` does | your model |

A model of your own that meets this needs no setting of CBX. Section 6 of
[Troubleshooting](com_configbox_laravel_troubleshooting.md) has the messages for one that does not.

### The four columns CBX likes to have

**What:** CBX learns the language, the time zone, the last sign-in and "blocked" of an account.

Laravel's own users table has none of them, and each key of `user_columns` is `null` by default.
For a table that has no such columns yet:

```bash
php artisan vendor:publish --tag=cbx-user-columns
php artisan migrate
```

The first line puts `<date>_add_cbx_columns_to_users_table.php` into `database/migrations/`. It
adds `language` (text, 12), `timezone` (text, 64), `last_sign_in_at` (a moment) and `is_blocked`
(yes/no, default no) to the table `users`. Leave a column out of it that your table has already.

**File:** `config/cbx.php`

```php
'user_columns' => [
    'language' => 'language',
    'timezone' => 'timezone',
    'last_sign_in' => 'last_sign_in_at',
    'blocked' => 'is_blocked',
],
```

An application that has such columns under other names writes those names instead and needs no
migration. Name all four keys: a key left out of the group is `null`, and a column that is not
named is neither read nor written.

**Check:** sign in at the shop with an account, then look at the row:

```sql
SELECT email, language, last_sign_in_at FROM users WHERE email = 'you@your-store.example';
```

`last_sign_in_at` holds the moment of the sign-in. `php artisan config:show cbx.user_columns`
(*Laravel's own*) shows what is in force.

### Other columns than `name`, `email`, `password`

**What:** your users table keeps the person's name in `full_name`.

The names of the three columns are protected methods of
`Rovexo\CbxLaravel\Platform\LaravelUsers`:

```php
protected function getNameColumn(): string
protected function getEmailColumn(): string
protected function getPasswordColumn(): string
protected function makeUser(string $email, string $name, string $passwordClear): Model
```

**File:** `cbx/customization/src/Framework/Platform/HostUsers.php`

```php
<?php

namespace CbxCustom\Framework\Platform;

class HostUsers extends \Rovexo\CbxLaravel\Platform\LaravelUsers
{
    protected function getNameColumn(): string
    {
        return 'full_name';
    }
}
```

`makeUser()` stores a new user with the three columns. Overwrite it when your table needs more
than those to accept a row.

**Check:** register a new customer on the shop's pages, then look at the new row of your users
table: the name is in `full_name`.

- The same class can be named in `host_services` instead, for the contract
  `Rovexo\CbxCore\Framework\Platform\HostUsers` (section 2).
- What CBX knows about a customer beyond the account (addresses, group, orders) is in its own
  tables, with the user's id. See the Platform Guide, section 6.

## 8. Your own mail job

**What:** with mails in the queue (`CBX_MAIL_QUEUE=true`), your own job sends them and writes a
line to the log when one has left.

The package's job is `Rovexo\CbxLaravel\Mail\SendCbxMail`:

```php
class SendCbxMail implements ShouldQueue, ShouldBeEncrypted
{
    public function __construct(public OutgoingMail $mail)
    public function handle(MailSender $sender, MailQueue $queue): void
    public function tries(): int
    public function backoff(): int
    public function failed(?Throwable $problem): void
}
```

**File:** `app/Jobs/SendShopMail.php`

```php
<?php

namespace App\Jobs;

use Illuminate\Support\Facades\Log;
use Rovexo\CbxLaravel\Mail\MailQueue;
use Rovexo\CbxLaravel\Mail\MailSender;
use Rovexo\CbxLaravel\Mail\SendCbxMail;

class SendShopMail extends SendCbxMail
{
    public function handle(MailSender $sender, MailQueue $queue): void
    {
        parent::handle($sender, $queue);

        Log::info('A mail of the shop has left', ['subject' => $this->mail->subject]);
    }
}
```

**File:** `config/cbx.php`. `mail` is a group: write every key of it that you rely on.

```php
'mail' => [
    'mailer' => env('CBX_MAILER'),
    'queue' => (bool) env('CBX_MAIL_QUEUE', false),
    'queue_connection' => env('CBX_MAIL_QUEUE_CONNECTION'),
    'queue_name' => env('CBX_MAIL_QUEUE_NAME'),
    'tries' => (int) env('CBX_MAIL_TRIES', 3),
    'backoff' => (int) env('CBX_MAIL_BACKOFF', 60),
    'job' => \App\Jobs\SendShopMail::class,
],
```

**Check:** set `CBX_MAIL_QUEUE=true`, cause a mail of CBX (the forgotten password of an account,
on CBX's sign-in page, is one), and let a worker take one job (*Laravel's own* command):

```bash
php artisan queue:work --once
```

The mail arrives, and your line is in the application's log.

- **It stays encrypted** because it extends `SendCbxMail`, which is `ShouldBeEncrypted`: the
  mail's text, sign-in codes and addresses cannot be read in the queue's table or among the failed
  jobs. *Laravel's own:* only a job that implements `ShouldBeEncrypted` is encrypted, so a job of
  your own that does not extend the package's has to implement it itself.
- **It keeps the sending and the tries.** `parent::handle()` sends the mail and removes its copied
  files. `tries()` and `backoff()` read `mail.tries` and `mail.backoff`. `failed()` writes
  `CBX could not send a mail: …` with the subject to the log.
- **The mail** is a `Rovexo\CbxLaravel\Mail\OutgoingMail` with the read-only properties `to`,
  `subject`, `body`, `isHtml`, `from`, `fromName`, `cc`, `bcc` and `attachments` (each a `path`
  and a `name`).
- A class named in `mail.job` that does not exist is ignored, and the package's job is used.
- With `QUEUE_CONNECTION=sync` the mail leaves during the request, as without the queue.

## 9. A search page

**What:** your application gets a page `/search` that finds the shop's products.

The package has no search page: the page, its address and its look are your application's. The
package has the service that finds the products, `Rovexo\CbxLaravel\Search\CatalogSearch`:

```php
public function find(string $words, string $languageTag, int $limit = 20): array
public function toWords(string $words): string
```

`find()` takes what the visitor typed, the language of the titles, summaries and addresses
(`en-GB`), and how many products at most. It returns a list of products, best first, each an array
with the keys `productId` (a number), `title`, `summary`, `url` and `imageUrl` (texts).

**File:** `app/Http/Controllers/SearchController.php`

```php
<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Rovexo\CbxLaravel\Search\CatalogSearch;

class SearchController extends Controller
{
    public function search(Request $request, CatalogSearch $search): Response
    {
        $words = $search->toWords((string) $request->query('q'));
        $products = $search->find($words, 'en-GB', 20);

        return response()->view('search', ['words' => $words, 'products' => $products]);
    }
}
```

**File:** `routes/web.php`

```php
Route::get('/search', [\App\Http\Controllers\SearchController::class, 'search']);
```

**File:** `resources/views/search.blade.php`

```blade
<form action="/search" method="get">
    <input type="search" name="q" value="{{ $words }}">
    <button type="submit">Search</button>
</form>

<ul>
@foreach ($products as $product)
    <li>
        <a href="{{ $product['url'] }}">{{ $product['title'] }}</a>
        <p>{{ $product['summary'] }}</p>
    </li>
@endforeach
</ul>
```

**Check:** open `/search?q=` with a word of one of your products' titles. The product is in the
list, and its link opens its page in the shop.

- `title` and `summary` are plain text: escape them as any text, as `{{ }}` does. Prices are not
  part of the answer.
- What is found are candidates: a product that is not published, is gone or has no title in the
  language asked is left out.
- `toWords()` gives the words as they are searched for: one line, no spaces around it, cut at 200
  characters (`CatalogSearch::WORDS_MAX_LENGTH`). `find()` returns 100 products at most, whatever
  is asked for (`CatalogSearch::LIMIT_MAX`), and nothing for no words.
- `url` is the product's page as a visitor opens it in the language asked for, `imageUrl` the
  product's picture or `''`.
- There is no index of Laravel's to keep current: a change of a product is found at the next
  search.
- **A search of your own:** bind a class of yours for `CatalogSearch` in the container, or extend
  it. Its protected methods are `startCbx()`, `askForHits()`, `askForDocument()`, `toPageUrl()`,
  `toImageUrl()` and `toSummary()`. This is the one place where a binding in the container works:
  your page asks the container for the service, not CBX.
- What a store adds to the search documents, and a search engine of its own, are the component's:
  [Site search](../../customization/com_configbox_site_search.md).

## 10. Where to go on

| You want to | Read |
|---|---|
| know every method of the customization folder | [Customization overview](../../customization/com_configbox_customization_overview.md) and [the customization README](../../customization/README.md) |
| add or change a field of a record | the overview's section on `model_property_customization/` |
| know which class of the package answers which contract | Platform Guide, section 13 |
| change the back office's frame or the staff's sign-in | Platform Guide, section 11, "What is the host's" |
| know what an update changes for your own code | [Breaking changes](../../customization/cbx_services_breaking_changes.md) and [Upgrading to services](../../customization/cbx_upgrade_to_services.md) |
| find out why something of the above does not work | [Troubleshooting](com_configbox_laravel_troubleshooting.md) |
