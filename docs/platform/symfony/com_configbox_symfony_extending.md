# CBX on Symfony — Extending

> **Audience:** developers who change how CBX looks or works inside a Symfony application, and AI
> agents working on one · **Scope:** the doors the bundle `rovexo/cbx-symfony` opens on top of CBX's
> customization folder — classes behind contracts, the bundle's services, listeners for CBX's events,
> templates, the layout, the back office's frame, your own users, the catalogue search, routes, Twig
> functions, console commands · **Last reviewed:** 2026-12-30

Nothing in the bundle or in CBX is edited to change a shop. What a **store** changes (a screen, a
field, a text, a price rule, a mail) goes into CBX's customization folder, the same on every platform:
start at [Customization](../../customization/README.md). This page is about what only a **Symfony
application** can do: the doors of the bundle. The table in section 1 is the map; the sections after
it say how each door works. It holds for CBX 4.2.0, the first version for Symfony.

---

## 1. To change X, do Y

| To change | Do this | Section |
|---|---|---|
| A screen, a field, a text, a price rule, a mail of CBX | CBX's customization folder, `cbx/customization` | [2](#2-cbxs-customization-folder) |
| A value: an address, a folder, the languages, the layout | A setting under `cbx` | [Configuration](com_configbox_symfony_configuration.md) |
| What CBX is told about the website: addresses, languages, who is signed in, mail, folders, the page | A class of your own behind a contract, named under `cbx.services` | [3](#3-a-class-of-your-own-behind-a-contract) |
| A controller, a command, a listener or another service of the bundle | A class that extends the bundle's and decorates the service's id | [4](#4-the-bundles-services) |
| React when CBX stores, sends or decides something, from the application's own code | A listener for `cbx.<event>` at Symfony's event dispatcher | [5](#5-listeners-for-cbxs-events) |
| A page or a part the bundle itself draws: the frame, the staff's sign-in, the security page, the page for 404 | A copy of the template in `templates/bundles/CbxBundle/` | [6](#6-templates) |
| The page around the shop | Your layout: `cbx.layout` | [7](#7-the-layout-around-cbx) |
| A breadcrumb of your own that includes CBX's steps | `cbx.layout_breadcrumb: true` and the variable `cbx_breadcrumb` | [7](#7-the-layout-around-cbx) |
| A view of CBX inside a page of yours | `CbxController::embed()` | [7](#7-the-layout-around-cbx) |
| The look of the back office's frame | `--cbx-host-*` custom properties in a stylesheet of your own | [8](#8-the-back-offices-frame) |
| The back office inside a back office of your own | `cbx.back_office_frame: false` and `cbx.back_office_layout` | [8](#8-the-back-offices-frame) |
| An entry in CBX's menu | CBX's event `onConfigboxGetAdminMenu`, as on every platform | [8](#8-the-back-offices-frame) |
| Who the accounts are: your users instead of the bundle's | `CbxAccount` on your user class, or your classes behind `HostUsers`, `BackOfficeUsers`, `StaffRights` | [9](#9-your-own-users) |
| A second sign-in step of your own (scheb/2fa, your own passkeys) | A class behind the contract `AccountSecurity` | [9](#9-your-own-users) |
| A search page | Your own page, with the service `CatalogSearch` | [10](#10-the-catalogue-search) |
| The address of one page of CBX | A route of your own to `CbxController::page` | [11](#11-routes-of-your-own) |
| The shop's address, per language | `cbx.storefront_path`, `cbx.storefront_paths` | [Configuration](com_configbox_symfony_configuration.md#6-routes-and-addresses) |
| How CBX writes a link | A class behind `Urls` that extends `SymfonyUrls` | [3](#3-a-class-of-your-own-behind-a-contract) |
| The routes themselves | A class that extends `Routing\CbxRouteLoader` and decorates `cbx.routing.loader` | [11](#11-routes-of-your-own) |
| A text of the bundle's own pages | It is a text of CBX: `overrides.ini` in the customization folder | [6](#6-templates) |
| Where the languages are kept (a table, a file) | A class behind `Languages` that extends `SymfonyLanguages` | [3](#3-a-class-of-your-own-behind-a-contract) |
| Where CBX's cache is | `cbx.cache_pool`, or a class behind `CacheStore` | [Configuration](com_configbox_symfony_configuration.md#9-the-cache-pool) |
| What reaches the application's log | A class behind `HostLog` | [3](#3-a-class-of-your-own-behind-a-contract) |
| How often the scheduler sends the tick, or what else it sends | A class that extends `Scheduler\CbxSchedule` and decorates `cbx.scheduler.schedule` | [4](#4-the-bundles-services) |
| The profiler panel | A copy of `profiler/cbx.html.twig`, or a class in the place of `cbx.profiler.collector` | [4](#4-the-bundles-services) |
| Work of your own that runs by the clock and uses CBX | A console command of your own, or a store's command in the customization folder | [13](#13-console-commands) |

## 2. CBX's customization folder

`cbx/customization` (the setting `cbx.customization_dir`) works as on every platform: your own
templates and parts of templates, fields on CBX's records, question types, texts (`overrides.ini`),
styles (`custom.css`), observers of CBX's events, and classes of your own in the place of CBX's under
`CbxCustom\`.

- The guide: [Customization](../../customization/README.md) and the
  [overview](../../customization/com_configbox_customization_overview.md).
- The folder belongs to the application and is committed with it. Composer never writes there.
- Its `assets` folder is served through the link `public/cbx/customization/assets`. The link is made
  before the folder is there, so a store's first `custom.css` is served without another command.

The rest of this page is what the bundle adds.

## 3. A class of your own behind a contract

CBX asks the application through contracts: interfaces in `Rovexo\CbxCore\Framework\Platform`
([Platform interfaces](../../customization/com_configbox_platform_interfaces.md)). The bundle answers
each with a class in `Rovexo\CbxSymfony\Host`. To answer one yourself, name your class:

```yaml
# config/packages/cbx.yaml
cbx:
    services:
        Rovexo\CbxCore\Framework\Platform\Urls: App\Cbx\MyUrls
```

```php
namespace App\Cbx;

use Rovexo\CbxSymfony\Host\SymfonyUrls;

class MyUrls extends SymfonyUrls
{
    public function getStorefrontHomeUrl(): string
    {
        return 'https://www.example.org/products';
    }
}
```

| Rule | |
|---|---|
| Who makes the class | CBX's container, not Symfony's. It fills the constructor itself. **A service definition or a decoration in Symfony's container does not reach these classes** |
| What the constructor may ask for | Contracts of CBX, the bundle's classes, `HostConfig`, `RequestStack`, `RequestContext`, Twig's `Environment` and `SymfonyServices` |
| How to write it | Extend the bundle's class and change one method. No class of the bundle is `final`, and no member is `private` |
| What it must not do | Ask CBX back while it answers. CBX asks a contract at any moment, also while it starts |
| What comes first | A class of the store under `CbxCustom\Framework\Platform\<Contract>` in the customization folder's `src/`, then the class named under `cbx.services`, then the bundle's |
| How to check | `bin/console configbox:platform:check` says whether every answer is of the right kind |

### Which contracts the bundle answers

| Contract | The bundle's class | What it does |
|---|---|---|
| `Paths` | `SymfonyPaths` | Where CBX's folders are, and at which address a browser reaches the public ones |
| `Urls` | `SymfonyUrls` | Writes CBX's links through the router; the site's address; the installation's address for the licence |
| `Languages` | `SymfonyLanguages` | The request's language tag from the locale, the back office's from the account, the list of `cbx.languages` |
| `HostSettings` | `SymfonyHostSettings` | CBX's and Symfony's version, the debug switch, the secret, the site's name |
| `DatabaseAccess` | `SymfonyDatabaseAccess` | Reads `cbx.database_url` into credentials; CBX opens its own connection with them |
| `ResponseDelivery` | `SymfonyDelivery` | CBX's response becomes the application's: layout, frame, session, cookies; the page for 403, 404, 410 |
| `Document` | `SymfonyDocument` | Collects title, meta tags, styles and scripts of the page, and the steps of the breadcrumb |
| `Messages` | `SymfonyMessages` | Messages for the person go into the session's flash messages (`cbx-message`, `cbx-notice`, `cbx-warning`, `cbx-error`) |
| `ErrorHandling` | `SymfonyErrorHandling` | PHP's messages from CBX's files |
| `HostEvents` | `SymfonyHostEvents` | Every event of CBX goes to Symfony's event dispatcher as `cbx.<name>` |
| `Csrf` | `SymfonyCsrf` | The field `_csrf_token` with Symfony's CSRF token `cbx` |
| `HostLog` | `SymfonyHostLog` | Every line CBX logs goes to the application's logger, channel `cbx` |
| `CacheStore` (`Rovexo\CbxCore\Framework\Cache`) | `Cache\SymfonyCacheStore`, only with `cbx.cache_pool` | CBX's cache in a cache pool of the application |
| `HostUsers` | `SymfonyHostUsers` | Accounts: who is signed in, names, passwords, sign-in and sign-out, registering |
| `BackOfficeUsers` | `SymfonyBackOfficeUsers` | Who works in the back office, access levels, capabilities |
| `BackOfficeMenu` | `SymfonyBackOfficeMenu` | Where CBX's menu is: in the frame's side bar, or in CBX's own column |
| `StaffRights` | `SymfonyStaffRights` | Roles and people for CBX's permission screens |
| `AccountSecurity` | `SymfonyAccountSecurity` | Second sign-in step, backup codes, passkeys |
| `Mailer` | `SymfonyMailer` | Sends CBX's mails through the application's mailer |

A contract the bundle does not answer (`HostPrices`, `SearchIndex`, `StorefrontMenu` and others) can be
named the same way. The bundle's own account classes can be replaced under their own names too:
`Rovexo\CbxSymfony\Accounts\AccountStore`, `RoleBook`, `AccountEvents`.

### What a class of your own usually changes

| Class | Methods and constants |
|---|---|
| `SymfonyLanguages` | `getLocales()` (where the languages are kept: locale => tag, the main language first), `getLabel()` |
| `SymfonyUrls` | `writeForStorefront()`, `writeForBackOffice()`, `getReadable()`, `getLanguagePrefix()`, `getInstallationUrl()`, `getStorefrontHomeUrl()`. Call `generate()` in your own method to follow the routes |
| `SymfonyDelivery` | `getPage()` (the variables of the page), `getFrame()`, `getStaff()`, `getCurrencies()`, `isPage()`, `refuse()` |
| `SymfonyPaths` | The folders (`getDirCache()`, `getLogPath()`, `getDirDataStore()` …) and `getUrlOf()` (their addresses) |
| `SymfonyHostUsers` | `PASSWORD_MIN_LENGTH`, `passwordMeetsStandards()`, `getHostPasswordRules()`, `registerUser()` |
| `SymfonyStaffRights` | `mayEditRoles()`, `mayEditPeople()` |
| `SymfonyAccountSecurity` | `isOn()`, `endAllSessions()` |
| `SymfonyMessages` | `sendSystemMessage()` (where a message for the person goes) |
| `SymfonyHostEvents` | `PREFIX`, `makeEvent()` |
| `SymfonyHostLog` | `keepLine()`: return `false` and log nothing to keep CBX's lines out of the application's log |

### A service of your application inside such a class

CBX's container makes the class, so a service of the application is not handed to its constructor by
itself. List the ids you need and ask `SymfonyServices` for them:

```yaml
# config/packages/cbx.yaml
cbx:
    application_services: ['doctrine.orm.entity_manager', 'App\Crm\Client']
```

```php
public function __construct(HostConfig $config, protected SymfonyServices $symfony)
{
    parent::__construct($config);
}

// later, when it is needed
$entityManager = $this->symfony->get('doctrine.orm.entity_manager');
```

An id that is not listed is not there (`has()` says so). An observer or a template of the store asks
the same way: `Cbx::get(\Rovexo\CbxSymfony\Host\SymfonyServices::class)->get(...)`.

## 4. The bundle's services

The bundle's services in Symfony's container have ids that begin with `cbx.`. None is autowired. Each
has an alias by its class name, so a constructor of yours can name the class (`Start $start`,
`CatalogSearch $search`, `HostConfig $config`).

**To change one, extend its class and decorate its id:**

```yaml
# config/services.yaml
services:
    App\Cbx\MyStaffSecurityController:
        decorates: cbx.controller.staff_security

    App\Search\MyCatalogSearch:
        decorates: cbx.catalog_search
```

- The service keeps its id, its tags and whether it is public. Your class is filled by autowiring; the
  bundle's classes in its constructor are found by their aliases.
- **Do not define a service under the bundle's class name.** The routes, the tags and the other
  services name the id, and would go on using the bundle's class.
- Check: `bin/console debug:container cbx.catalog_search` names your class, and
  `bin/console lint:container` is clean.

Classes are in `Rovexo\CbxSymfony\`.

| Id | Class | What it is, and what you change there |
|---|---|---|
| `cbx.controller.shop` | `Controller\CbxController` | Takes every address of CBX: the shop, the endpoints, the back office. `getRouteOfPage()`, `answer()`, `refuse()`, `getRefusalStatus()`, `getRefusingNamespaces()`, `followAccount()`, `isScriptsRequest()`, `refuseScript()`, `pageByPath()` |
| `cbx.controller.staff_sign_in` | `Controller\StaffSignInController` | The staff's sign-in page. `getPage()` (the variables), `getAnswer()`, `getReturnAddress()`, `getForgotAddress()`, `checkToken()` |
| `cbx.controller.staff_security` | `Controller\StaffSecurityController` | The staff's "Sign-in security" page. The actions named in `ACTIONS`, `getPage()`, `getFactors()`, `getQrCode()` |
| `cbx.start` | `Start` | Starts CBX with the bundle's host. `tellWhetherUpToDate()`, `storeSession()`, `endRequest()` |
| `cbx.host` | `Host\SymfonyHost` | The host: `getServices()` says which class answers which contract. For one contract, `cbx.services` is the shorter way |
| `cbx.host_config` | `Host\HostConfig` | The settings under `cbx`, as an object |
| `cbx.routing.loader` | `Routing\CbxRouteLoader` | Makes the bundle's routes. `addShop()`, `addEndpoints()`, `addStaff()`, `addPerLanguage()` |
| `cbx.request_bridge` | `Http\RequestBridge` | Makes CBX's request from Symfony's. `toCbx()`, `getFiles()`, `getServerValues()` |
| `cbx.endpoint_addresses` | CBX's own `Rovexo\CbxCore\Framework\Http\EndpointAddresses` | Which addresses are CBX's endpoints; in Symfony's container so that a controller can ask for it |
| `cbx.form_token` | `Security\FormToken` | The token of the bundle's forms and the one CBX's forms carry. `getValue()`, `isValid()`, `isValidIn()`, `refuses()` |
| `cbx.passwords` | `Security\Passwords` | Makes, checks and renews the accounts' passwords. `hash()`, `isRight()`, `needsRehash()`, `spendTime()`, `getHasher()` |
| `cbx.public_files` | `Http\PublicFiles` | Where a browser finds CBX's and the bundle's public files. `getFolderUrl()`, `getFileUrl()`, `getPackage()`, `toWholeAddress()` |
| `cbx.catalog_search` | `Search\CatalogSearch` | Finds products for a search page of your own ([section 10](#10-the-catalogue-search)) |
| `cbx.twig_extension` | `Twig\CbxExtension` | The Twig functions `cbx_text()` and `cbx_asset()`. `getText()`, `getAsset()` |
| `cbx.log` | `Log\CbxLog` | The way to the application's logger, channel `cbx`. `write()` |
| `cbx.cache_clearer` | `Cache\CbxCacheClearer` | What `cache:clear` empties of CBX. `clear()` |
| `cbx.doctrine.tables_filter` | `Doctrine\CbxTablesFilter` | Which tables Doctrine's schema tools do not see. `FAMILIES`, `getBeginnings()` |
| `cbx.listener.request_end` | `EventListener\RequestEndListener` | On `kernel.terminate`: CBX finishes and forgets the request |
| `cbx.listener.sent_answer` | `EventListener\SentAnswerListener` | On `kernel.response`: stores the session for an answer CBX has sent itself |
| `cbx.listener.console_site_address` | `EventListener\ConsoleSiteAddressListener` | On `console.command`: the option `--live-site`. `OPTION`, `onCommand()` |
| `cbx.command.install` | `Command\InstallCommand` | `cbx:host:install`. `hasPublicFiles()`, `getLanguageNote()` |
| `cbx.install.config_files` | `Install\ConfigFiles` | Writes the two config files of the installation |
| `cbx.command.link` | `Command\LinkCommand` | `cbx:host:link`. `getLinks()` |
| `cbx.command.account_create` | `Command\AccountCreateCommand` | `cbx:account:create`. `findRoleIds()` |
| `cbx.command.scheduled_run` | `Command\ScheduledRunCommand` | `cbx:scheduled:run`. `TRIGGER` |
| `cbx.scheduler.schedule` | `Scheduler\CbxSchedule` | The schedule `cbx` of Symfony's Scheduler. `getMessages()`, `getFrequency()`, `makeSchedule()`. Only with Scheduler, Messenger and Process |
| `cbx.scheduler.handler` | `Scheduler\RunScheduledWorkHandler` | How the tick starts `cbx:scheduled:run`. `getCommandLine()`, `getPhp()`, `makeProcess()`. Only with Scheduler, Messenger and Process |
| `cbx.profiler.collector` | `Profiler\CbxDataCollector` | What the profiler panel collects. `collect()`, `readAsked()`, `readSetup()`. Only with Symfony's profiler |
| `cbx.profiler.figures` | `Profiler\RequestFigures` | How the panel's figures are read. Only with Symfony's profiler |
| `cbx.security.user_provider` | `Security\AccountUserProvider` | Which accounts a firewall finds. Only with Symfony's Security |
| `cbx.security.second_step_checker` | `Security\SecondStepChecker` | When an account with a second step is sent on. Only with Symfony's Security |
| `cbx.security.account_authenticator` | `Security\AccountAuthenticator` | When a sign-in on CBX's pages counts at the firewall. `supports()`, `getSignedInAccountId()`, `onLogout()`. Only with Symfony's SecurityBundle |

Public are the three controllers, `cbx.start` and `cbx.host`. Everything else is private.

**Constants.** Every constant of the bundle is read through `static::`, so a subclass changes one by
naming it again: `CbxController::FIRST_PAGE` (`productlist`, the page the shop opens with) and
`FIRST_SCREEN` (`admindashboard`), `StaffSignInController::WAYS`, `SymfonyMessages::TYPES`.

**Which exceptions become an answer with their code.** A controller of the bundle answers an exception
whose code is 400 to 499 with that status and CBX's page for it, when the exception is `\Exception`
itself or of a class under `Rovexo\CbxCore\`, `Rovexo\CbxSymfony\` or `CbxCustom\`. Any other exception
is thrown on to Symfony. Code of yours that wants to end a request of CBX with a status throws
`\Exception` itself or Symfony's `HttpException`, or you add your namespace in `getRefusingNamespaces()`
of a controller that decorates `cbx.controller.shop`.

## 5. Listeners for CBX's events

Every event of CBX is dispatched at Symfony's event dispatcher as `cbx.<name>`, with the names of CBX's
event catalog
([Events and observers](../../customization/com_configbox_events_and_observers.md#5-the-event-catalog)):
`cbx.onConfigBoxAddToCart`, `cbx.onAfterStoreRecord`. The listener gets a
`Rovexo\CbxSymfony\Event\CbxEvent`:

```php
namespace App\EventListener;

use Rovexo\CbxSymfony\Event\CbxEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

class OrderStatusListener
{
    #[AsEventListener(event: 'cbx.onConfigBoxSetStatus')]
    public function onStatus(CbxEvent $event): void
    {
        [$orderId, $status] = $event->getArguments();
        // ...
    }
}
```

| Method of `CbxEvent` | What it does |
|---|---|
| `getName()` | CBX's name of the event, without `cbx.` |
| `getArguments()`, `getArgument($key)` | What an observer of CBX gets, in the same order |
| `setArgument($key, $value)` | Changes an argument for CBX, where the event hands it over to be changed (the catalog says which). For another argument the change stays with this event's later listeners |
| `setAnswer($value)`, `hasAnswer()`, `getAnswer()` | The answer to an event that asks for one. The listener with the lowest priority that answers has the final word. Without an answer the observers' answers stay |

- The listeners run **after** CBX's own observers and the store's: they see what those made of the
  arguments.
- An exception of a listener goes where an observer's goes: to the code that fired the event.
- CBX has written on its own connection when the event comes. A transaction of Doctrine does not cover
  it ([Configuration](com_configbox_symfony_configuration.md#16-doctrine)).
- A listener is a service of the application and names what it needs in its constructor. It needs no
  entry under `cbx.application_services`.
- `bin/console debug:event-dispatcher cbx.onConfigBoxSetStatus` shows who listens. In development the
  profiler panel lists every event a request fired.
- To change the prefix, the event's class or which events go out at all: a class of your own behind the
  contract `Rovexo\CbxCore\Framework\Platform\HostEvents` that extends `Host\SymfonyHostEvents`
  (`PREFIX`, `makeEvent()`).

**A listener or an observer?** An observer in the customization folder works on every platform and
travels with the store. A listener is the application's own code and has the application's services at
hand. Use the observer for what belongs to the store, the listener for what joins CBX to the rest of
your application.

**Other events.**

- Symfony's own events: your listeners on `kernel.request`, `kernel.response` and `kernel.exception`
  see CBX's requests and answers as any other. The route's name (`cbx_…`) and the request attribute
  `_cbx_area` (`storefront` or `back_office`) say that a request is CBX's.
- Events in the browser: the frame's script sends `cbxHostSidebarToggled` and `cbxHostUserMenuToggled`
  from `.cbx-host-frame`, both bubbling, each with `detail.open`.
- Accounts changed by your code: there is no event; you tell CBX ([section 9](#9-your-own-users)).

## 6. Templates

Copy a template of the bundle to `templates/bundles/CbxBundle/`, under the same name and folder:

```bash
mkdir -p templates/bundles/CbxBundle/sign_in
cp vendor/rovexo/cbx-symfony/templates/sign_in/password.html.twig templates/bundles/CbxBundle/sign_in/password.html.twig
```

Every template of the bundle is asked for as `@Cbx/…`, so every one can be replaced, and a part alone
too. The comment at the top of each template says what it is and what a copy has to keep.

| Template | What it is |
|---|---|
| `page.html.twig` | A page of CBX in the layout: head, frame or bar, messages, content |
| `layout.html.twig` | The plain page used when you name no layout |
| `document.html.twig` | The bare document for a dialog's content |
| `_head.html.twig`, `_body_end.html.twig` | What CBX puts into the head and at the end of the body. Keep the order |
| `_messages.html.twig` | What CBX tells the person at the screen (the flash messages) |
| `_color_scheme.html.twig` | Light or dark for the back office, before the first paint |
| `_frame_sidebar.html.twig`, `_frame_logo.html.twig`, `_frame_topbar.html.twig` | The parts of the back office's frame |
| `_staff_bar.html.twig` | Without the frame: who is signed in, and "Sign out" |
| `_icon.html.twig` | The frame's icons |
| `unavailable.html.twig` | The page for 403, 404 and 410 |
| `staff_sign_in.html.twig`, and `sign_in/password`, `step`, `help`, `asked`, `other`, `_passkey_texts` | The staff's sign-in page, one part per state |
| `staff_security.html.twig`, and `security/password`, `app`, `backup_codes`, `passkeys`, `codes`, `_factor`, `_answer` | The staff's "Sign-in security" page |
| `profiler/cbx.html.twig`, `profiler/_icon.html.twig` | The profiler panel and its icon |

The variables each template gets are listed in the package:
`vendor/rovexo/cbx-symfony/docs/extending.md`, "Templates".

- **Keep the hidden field `_token`** in a copied form, and the classes the scripts hang on. Each
  template names them at its top; the full list is in `vendor/rovexo/cbx-symfony/docs/back-office.md`.
- **Texts.** The bundle's templates take their texts from CBX with the Twig function
  `cbx_text('KEY', 'English')`, not from Symfony's translator. A store changes one in `overrides.ini` of
  its customization folder
  ([Language overrides](../../customization/com_configbox_language_overrides.md)).
- **Styles.** Classes and custom properties, without `!important` and without styles written into the
  elements. Set the properties in a stylesheet of your own that your layout loads.
- **The page for what is not there or not allowed.** Its texts are `HOST_UNAVAILABLE_TITLE`,
  `HOST_UNAVAILABLE_TEXT`, `HOST_UNAVAILABLE_BACK`, `HOST_FORBIDDEN_TITLE`, `HOST_FORBIDDEN_TEXT` and
  `HOST_FORBIDDEN_SIGN_IN_TEXT`; its look is the classes `.cbx-host-unavailable*`.

## 7. The layout around CBX

```yaml
# config/packages/cbx.yaml
cbx:
    layout: 'base.html.twig'
```

The layout needs the blocks `title`, `stylesheets` and `body`. What it gets beside the blocks is in
[Configuration](com_configbox_symfony_configuration.md#5-the-layout). To change what is around CBX's
content inside the blocks, copy `page.html.twig` ([section 6](#6-templates)).

**A breadcrumb of your own.** CBX's pages draw the way to a page themselves where they have one. A
layout with a breadcrumb takes that over:

```yaml
# config/packages/cbx.yaml
cbx:
    layout_breadcrumb: true
```

```twig
{# your layout: your own beginning, then what CBX names #}
<nav aria-label="Breadcrumb">
    <a href="{{ path('home') }}">Home</a> / <a href="{{ path('cbx_page') }}">Shop</a>
    {% for step in cbx_breadcrumb|default([]) %}
        / {% if step.url %}<a href="{{ step.url }}">{{ step.title }}</a>{% else %}{{ step.title }}{% endif %}
    {% endfor %}
</nav>
```

A product list, a product and the legal pages name a step. The cart, the checkout and the customer's
areas name none: `cbx_page.title` is the page's title there.

**A menu's current entry, a language switch.** An address made of words has no `view` in its query.
`Rovexo\CbxSymfony\Http\ShopPage::getView($request)` and `::getParameters($request)` give the page
whichever way it was asked. `ShopPage::ROUTES` are the shop's two routes.

**A view of CBX in a page of yours:**

```php
public function home(Request $request, CbxController $cbx): Response
{
    $products = $cbx->embed($request, 'productlist', ['list_id' => 3]);

    return $this->render('home.html.twig', [
        'products' => $products->getBody(),
        'cbx_page' => Cbx::get(\Rovexo\CbxCore\Framework\Platform\Standalone\StandalonePage::class),
    ]);
}
```

The template extends `@Cbx/page.html.twig`, or includes `@Cbx/_head.html.twig` and
`@Cbx/_body_end.html.twig` itself: both read `cbx_page`, with the styles and scripts the view named.
`embed()` never redirects and never ends the request. Look at the response's status where the view can
refuse.

## 8. The back office's frame

The bundle draws a frame around CBX's screens: a side bar with the store's name, CBX's logo and CBX's
menu, and a top bar with the way to the shop and the person's menu.

| To change | Do this |
|---|---|
| One part of the frame | Copy `_frame_sidebar.html.twig`, `_frame_logo.html.twig` or `_frame_topbar.html.twig` to `templates/bundles/CbxBundle/`. An entry of your own in the person's menu goes into a copy of `_frame_topbar.html.twig` |
| The colours, the widths, the font | Set `--cbx-host-*` custom properties on `.cbx-host-frame` (and `.cbx-host-signin` for the sign-in page) in a stylesheet of your own |
| What the menu holds | The menu is CBX's own. An entry is added where it is on every platform: the event `onConfigboxGetAdminMenu`, or a template of that view in the customization folder |
| What the frame is handed | A class that extends `SymfonyDelivery`: `getStaff()`, `getFrame()` ([section 3](#3-a-class-of-your-own-behind-a-contract)) |
| No frame: the back office inside a back office of your own | `cbx.back_office_frame: false` and your layout in `cbx.back_office_layout`. CBX then shows its menu in a column beside its screens, and a small bar names who is signed in (`_staff_bar.html.twig`; make your copy empty when your layout says it already) |
| What an action of the "Sign-in security" page does | A class that extends `StaffSecurityController` and decorates `cbx.controller.staff_security`. Every action is a `protected` method, named in `ACTIONS` |

```css
.cbx-host-frame,
.cbx-host-signin {
    --cbx-host-brand: #0b5c4a;
    --cbx-host-sidebar-width: 260px;
}
```

The list of the custom properties and of the classes the scripts need is in the package:
`vendor/rovexo/cbx-symfony/docs/back-office.md`.

## 9. Your own users

A Symfony application brings no accounts of a kind CBX could rely on, so the bundle brings its own:
customers and staff in one list, with roles. There are three ways to bring yours in.

| You have | Do this |
|---|---|
| A firewall, and you want to know CBX's staff in it | Add the bundle's authenticator and provider to the firewall. Roles: `ROLE_CBX_STAFF`, `ROLE_CBX_ADMINISTRATOR` ([Configuration](com_configbox_symfony_configuration.md#14-security-firewall-user-provider-password-hasher)) |
| Users of your own, signed in through your firewall | Add the interface `Rovexo\CbxSymfony\Accounts\CbxAccount` to your user class and answer the id of the person's account in `getCbxAccountId()`. Whoever is signed in to your application is then signed in to CBX, in the shop and, with a role, in the back office |
| Users kept in your own tables altogether | Name your classes behind CBX's contracts (below). `bin/console cbx:host:install --no-accounts` then leaves the bundle's tables out |

```yaml
# config/packages/cbx.yaml
cbx:
    services:
        Rovexo\CbxCore\Framework\Platform\HostUsers: App\Cbx\MyUsers
        Rovexo\CbxCore\Framework\Platform\BackOfficeUsers: App\Cbx\MyStaff
        Rovexo\CbxCore\Framework\Platform\StaffRights: App\Cbx\MyRights
```

The bundle's `SymfonyHostUsers`, `SymfonyBackOfficeUsers` and `SymfonyStaffRights` show what each answer
has to be; extend them and change what differs. An account is known to CBX by a whole number that never
changes.

**Accounts stored by code of the application.** CBX keeps a customer record for every account. Code
that stores an account in the bundle's `AccountStore` (a command, a registration form, an import) tells
CBX afterwards; code that deletes one tells CBX too:

```php
Cbx::get(\Rovexo\CbxSymfony\Accounts\AccountEvents::class)->stored($accountId, $isNew);
Cbx::get(\Rovexo\CbxSymfony\Accounts\AccountEvents::class)->deleted($accountId);
```

What CBX stores itself (a registration in the checkout, an invitation, "new account" in the back
office) needs no call.

**A second sign-in step of your own.** Name your class for the contract
`Rovexo\CbxCore\Framework\Platform\AccountSecurity` under `cbx.services`. With
`cbx.account_security: false` no account has a second step or a passkey.

The full guide to accounts, roles, passwords and the forms' token is in the package:
`vendor/rovexo/cbx-symfony/docs/accounts.md`.

## 10. The catalogue search

The bundle has no search page: the page, its address and its look are the application's. What it has is
the service that finds the products, `Rovexo\CbxSymfony\Search\CatalogSearch` (id `cbx.catalog_search`):

```php
public function search(Request $request, CatalogSearch $search): Response
{
    $words = $search->toWords((string) $request->query->get('q'));
    $products = $search->find($words, 'en-GB');

    return $this->render('search.html.twig', ['words' => $words, 'products' => $products]);
}
```

- `find($words, $languageTag, $limit = 20)` gives the products, best first, each as `productId`,
  `title`, `summary` (plain text: escape it as any text), `url` (the product's page in that language)
  and `imageUrl` (`''` without a picture). The language tag is one of `cbx.languages`.
- `toWords()` makes one line of what was typed and cuts it at `CatalogSearch::WORDS_MAX_LENGTH`
  characters. Use it for the field's value and its `maxlength`.
- Found is every published product that has a title in the language asked. Prices are not part of the
  answer. The search is the same for everybody.
- The service starts CBX itself.
- What is searched and how much a field counts is CBX's, and a store changes it in the customization
  folder: [Site search](../../customization/com_configbox_site_search.md).

To change which products are listed or what a result says, extend `CatalogSearch` (`find()`,
`toSummary()`, `toPageUrl()`, `toImageUrl()`) and decorate `cbx.catalog_search`.

## 11. Routes of your own

**An address of your own for one page of CBX.** Write a route to `CbxController::page` with the view
and what it needs among the defaults, and the area:

```yaml
# config/routes.yaml
configurator:
    path: /configure/{prod_id}
    controller: Rovexo\CbxSymfony\Controller\CbxController::page
    defaults: { view: product, _cbx_area: storefront }
```

Such an address is never sent on to an address made of words.

**Other paths below the back office's address** (`/sign-in`, `/sign-out`, `/security`): they are fixed
in the bundle's routes. Write your own routes file in the place of the import, with the same route
names.

**The routes themselves:** a class that extends `Routing\CbxRouteLoader` and decorates
`cbx.routing.loader`.

**Links.** In your own templates use Symfony's router with the bundle's route names:
`path('cbx_page')`, `path('cbx_page', {_locale: 'de', view: 'cart'})`, `path('cbx_back_office')`. A page
asked by its plain address with GET is sent on with 301 to its words, so a menu of your own needs no
CBX to write its links.

## 12. Twig functions

| Function | What it gives |
|---|---|
| `cbx_text('KEY', 'English')` | A text of CBX in the language of the request. The second argument is the text used when CBX has none for the key. With one argument the English text is its own key: `cbx_text('Password')`. It starts CBX |
| `cbx_asset('back-office.css')` | The address of a file of the bundle below `public/bundles/cbx`, where the application's asset package says it is, with the package's version or else the time of the file's last change |
| `@Cbx/…` | The bundle's templates. A copy in `templates/bundles/CbxBundle/` comes first |

The bundle adds no global variables. In a template of your own, `{{ csrf_token('cbx') }}` is the token
of the bundle's forms where the application has Symfony's CSRF protection.

## 13. Console commands

| Command | From | What it does |
|---|---|---|
| `cbx:host:install` | the bundle | Folders, public files, the bundle's tables, CBX's tables, the check |
| `cbx:host:link` | the bundle | CBX's folders and the links below `public/cbx` |
| `cbx:account:create` | the bundle | Makes an account or changes one: name, language, password, roles, administrator, blocked |
| `cbx:scheduled:run` | the bundle | Runs CBX's scheduled work that is due |
| `configbox:*`, `cbx:key:*`, `cbx:signin:reset` and the rest | CBX | The same commands as on every platform: [Console commands](../../technical/com_configbox_cli_commands.md) |
| The store's own commands | the customization folder | [Custom CLI commands](../../customization/com_configbox_custom_cli_commands.md) |

- CBX's commands are not services. The bundle hands them to the console through its own loader of
  commands. **A command of CBX wins over one of the application with the same name.**
- Every command takes `--live-site=https://www.example.org`: the website's address for that one run.
- `bin/console list configbox` and `bin/console list cbx` show them.

**Code of your own that uses CBX.** Name `Rovexo\CbxSymfony\Start` in the constructor and call
`forRequest()` (in a controller or a listener) or `cbx()` (in a command) before the first question to
CBX. A service that a controller calls:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxSymfony\Start;

class ProductNotes
{
    public function __construct(private Start $start)
    {
    }

    /** @return list<string> */
    public function skus(): array
    {
        $this->start->forRequest();

        // A statement of your own on CBX's connection: #__ stands for the table prefix
        return Cbx::get(Database::class)->getColumn('SELECT `sku` FROM `#__cbx_products` WHERE `published` = :on', ['on' => 1]);
    }
}
```

**A plain PHP script** that the server's scheduler starts with `php`:

```php
require __DIR__ . '/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(__DIR__ . '/.env');
Rovexo\CbxSymfony\Start::inScript(new App\Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']));

echo Rovexo\CbxCore\Cbx::get(Rovexo\CbxCore\Framework\Platform\Languages::class)->getLanguageTag();
```

Such a script is the shell's: nobody's permissions are asked, and the database is not updated on the
way. It has no request, so it speaks the main language, and links it writes need the website's address
(`DEFAULT_URI`). A console command is the better home for most of this work.

## 14. What is not open

Each of these needs a class of your own, or is fixed:

- The addresses below `/cbx-api` and at the root of the website are CBX's own on every platform. They
  follow no setting.
- A class named under `cbx.services` is not a service of Symfony's container. It gets a service of the
  application only through `cbx.application_services`.
- CBX's import map is not merged with AssetMapper's.
- The name "CBX" in the frame is written in the frame's templates: a copy of the template changes it, no
  setting.
- The width below which the frame is a phone's (767 px) is written into the frame's template, script
  and stylesheet.
- The frame's script wires the frame once, when the page has loaded. A frame put into the page later is
  not wired.
- The route `cbx_staff_security_act` takes only the bundle's own actions. An action of your own on the
  security page needs a route of its own.
- The messages of the bundle's four console commands are English.
- The profiler panel is English: CBX is not started to show it.
- The staff's sign-in has no "keep me signed in", on purpose.
- The bundle uses no translator of Symfony, has no screen of its own for roles and people (CBX's
  screens do that), and no firewall of its own.

---

## See also

- [Platform guide](com_configbox_symfony_platform_guide.md) — the overview of CBX on Symfony
- [Quick start](com_configbox_symfony_quickstart.md) — the installation, step by step
- [Configuration](com_configbox_symfony_configuration.md) — every setting, and what CBX takes from the application
- [Deployment](com_configbox_symfony_deployment.md) — production, updates, scheduled work
- [Troubleshooting](com_configbox_symfony_troubleshooting.md) — symptoms and what to do
- [Customization](../../customization/README.md) — everything a store changes in its customization folder
- [Platform interfaces](../../customization/com_configbox_platform_interfaces.md) — the contracts
- [Events and observers](../../customization/com_configbox_events_and_observers.md) — CBX's events and their arguments
- In the package: `vendor/rovexo/cbx-symfony/docs/extending.md`, `back-office.md`, `accounts.md`, `architecture.md`
