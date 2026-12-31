---
description: "How CBX caches what is dear to compute: the cache service, its stores (shared memory, files, your own), what a save leaves behind, purging, clearing by tag, and what it costs."
---

# The cache

CBX keeps what is dear to compute and the same for every request (the catalogue's data, prices, tax
rates, settings) in a cache. The service is `Rovexo\CbxCore\Framework\Cache\Cache`.
`ConfigboxCacheHelper` still builds the catalogue's entries and forwards its storage methods
(`getFromCache()`, `writeToCache()`, `purgeCache()` …) to the service.

## Using it

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Cache\Cache;

$cache = Cbx::get(Cache::class);

$prices = $cache->remember('pricing.product_' . $productId, function () use ($productId) {
    return $this->computePrices($productId);          // runs once, then the entry is read
}, ['product:' . $productId]);
```

| Method | What it does |
|---|---|
| `remember($key, $build, $tags = [], $durable = false)` | The entry, or what `$build` gives, kept from then on. Within a request every caller gets the same value: treat it as read-only. |
| `rememberUntilPurge($key, $madeFrom, $build, $tags = [])` | The same for what comes from the code and its files instead of the database: kept through saves, built again when `$madeFrom` (the times of the files, the hour) says something else, at a purge, and by its tags. With the tag `Cache::TAG_UNKNOWN` every save clears it too. `setUntilPurge()` puts another value in its place. |
| `get($key)`, `set($key, $value, $tags = [])`, `has($key)`, `delete($key)` | One entry. `null` means "not there" and cannot be kept. |
| `invalidate(['product:12'])` | Every entry written with one of the tags is out of date, for every process. |
| `invalidateChanges()` | After a save: the entries made from a table this request changed are out of date, the others stay. See below. |
| `purge()` | Every entry is out of date, for every process. |
| `getTags($key)` | What the entry was built from: `table:configbox_products`, the tags it was given, `table:*` when its tables are not known. |
| `forget()` | Drops what this process holds. For a process that lives longer than a request. |
| `getStats()` | Hits, misses, writes, builds and waits of this process, and the stores in use. |

A key is made of letters, digits and `. _ - @`. A dot separates levels.

## What it takes care of

- **Building once.** While one process builds an entry, others that ask for it wait (up to 2 seconds)
  and read it, instead of building it too. After a purge on a busy site that is the difference
  between one build and one per request.
- **Console and web server.** The web server's shared memory cannot be reached from the console. Every
  key carries a generation that is read from a file beside the cache folder
  (`configbox_cache_generation`); a purge writes a new one, and no process reads an old entry again.
  Tags work the same way (`configbox_cache_tags`). Both files have to be writable for the web server
  and for the console user.
- **Several addresses.** Data that holds the site's address (a picture's URL) is kept once per address
  the site answers on: a domain per language, www and without. Each request reads the addresses of
  its own host, wherever in a text they are.
- **Formats.** Entries are written with igbinary where PHP has it, with `serialize()` otherwise. A
  process without igbinary takes an igbinary entry for missing and builds its own.

## Stores

| Store | When | Notes |
|---|---|---|
| `Store\ApcuStore` | APCu is loaded and on for the kind of process | Shared memory of the web server. The quickest. |
| `Store\FileStore` | No APCu, and for entries asked for as `$durable` | `<cache folder>/configbox/…`. A file starts with a line of PHP that stops the interpreter: asked for by a browser it gives nothing. |
| `Store\MemoryStore` | Tests | This process only. |

Ask for `$durable` when entries are many, small and dear (one per product): shared memory empties
itself whole when it runs full, and a catalogue that outgrows it would compute them on every request.

**A store of your own** (a cache server shared by several web servers): implement `CacheStore`. A host names the class in
`getServices()` ([Platform interfaces](../customization/com_configbox_platform_interfaces.md#events-log-and-cache-of-the-host)),
a store puts it into the customization folder's `src/` as `CbxCustom\Framework\Cache\CacheStore`. It takes the place of
`FileStore`, and the versions are kept in it too (`StoredVersions`): a purge or a save on one server reaches the others. When the
cache server drops the versions, no older entry is used any more. APCu stays in front of it where there is some.

To do without APCu, override `createSharedStore()` in a class `CbxCustom\Framework\Cache\Cache`
(see [Service classes](../customization/com_configbox_service_classes.md)):

```php
namespace CbxCustom\Framework\Cache;

use Rovexo\CbxCore\Framework\Cache\CacheStore;

class Cache extends \Rovexo\CbxCore\Framework\Cache\Cache
{
    protected function createSharedStore(CacheStore $durable): CacheStore
    {
        return $durable;
    }
}
```

Several web servers without a store of their own each have their own files: a purge on one does not reach the others.

## What it costs

Measured on the dev container (PHP 8.4), on the 14 entries that pages of the demo catalogue's two largest products read:

| | Before | Now |
|---|---|---|
| Size of the entries in shared memory | 700 kB | 160 kB |
| Reading them from shared memory (unserialize) | 0.86 ms | 0.33 ms |
| Reading them from files | 5.5 ms (PHP files, included) | 0.36 ms |
| Putting the request's address back into an entry that holds URLs | 0.2-0.6 ms per entry and read | nothing |

## What a save leaves behind

Before 4.2 every save in the back office emptied the whole cache: an order set to "paid" made the next
visitor's page compute the catalogue again. Now a save leaves behind the entries that were made from
the tables it changed, and keeps the rest.

**How an entry knows its tables.** The database class tells `Framework\Data\TableUse` every statement
it runs. While `remember()` builds an entry, the tables that are read are noted and kept with it as
tags (`table:configbox_questions`). An entry that is read while another is built passes its tables
on.

**The cache names a table by its old name, without the prefix.** The tables were renamed to `cbx_…`
(update script `3.8.800`), and statements name them so. The cache is told every statement in the old
names all the same (`TableNames::inOldNames()`), so a tag, a list of tables and what an observer hears
say `configbox_questions`, not `cbx_questions`, whatever the statement said.

Two kinds of tables are treated on their own:

- **Reference data counts for every entry:** the settings (`configbox_config` and the tables named
  `configbox_config_…`), the store's data, the active languages, currencies, countries with their
  states, counties, cities and zones, tax classes and rates, customer groups. They are read once in a
  request, often before a build begins, and kept, so the cache would not see them used. A change of
  one leaves the whole cache behind - which is right for most of them anyway.
- **A visitor's tables do not count as read:** the session and the customer. An entry is for
  everybody; a build reads them only to know who is asking. A change of them still clears an entry
  that names them itself (`remember($key, $build, ['table:configbox_users'])`).

The lists are `Cache::getTablesAlwaysRead()` and `getTablesOfVisitors()`; a `CbxCustom` cache class
can add to them.

**What a save does.** `KenedoModel::store()` and `publish()` tell the cache of the tables they changed before
they fire `onAfterStoreRecord` / `onAfterPublishRecord`, so a listener reads the catalogue as it is now
(4.2.1). Storing and deleting a record run through one pipeline for the back office's
forms, the REST API and the MCP tools (`ConfigboxEntityApiHelper::runStorePipeline()`,
`deleteManyForModel()`); it ends with `ConfigboxCacheHelper::purgeCacheAfterChanges()`
(`Cache::invalidateChanges()`). The controllers call the same after copying, publishing and ordering
records, and a calculation's body does after it is written: the tags of the tables the request wrote
to are moved on. The whole cache is purged instead when a
statement changed something of which no table can be told.

| A save of | Leaves behind | Keeps |
|---|---|---|
| an order, a quote, a customer, an API token | the entries of unknown tables | the catalogue: products, questions, answers, prices, texts, tax rates |
| a tax rate | tax rates and what was built with them | texts, questions, answers |
| a question, an answer, a product | what reads those tables and their texts - most of the catalogue | tax rates, currencies, countries |
| a setting | everything | - |

**Entries of unknown tables** are out of date after every save, as all were before: what was written
with `set()` or `ConfigboxCacheHelper::writeToCache()` without a build around it, and what a build
made without reading a table. They carry the tag `table:*`.

**The platform's own tables** (Joomla's languages, WordPress's posts) are tables like any other: an
entry built from one is cleared when a statement of ConfigBox changes it. What the platform changes
there itself, ConfigBox does not see, and never did. Before 4.2 the next save of anything in
ConfigBox's back office happened to renew such data; now it takes a save of something the entry was
made from, or a purge: `configbox:cache:clear` on the console, or the platform's own cache clearing,
which clears ConfigBox's cache with it.

**The loaders from before `remember()`** ask with `ConfigboxCacheHelper::getFromCache()`, compute on
NULL and write with `writeToCache()`. They get their tables noted too: the miss starts the noting
(`Cache::expectWrite()`), the write of the same key ends it. Nothing has to be changed in such code.
Such an entry also counts as made from every cache entry the request has read before: code that
computes by hand often uses what it, or the engine, made of those earlier and kept. `remember()` is
the way to an entry that depends on no more than its build reads.

**What the cache cannot see**, and what to do about it:

- Data that code holds in a variable of its own and read before the build began (a class that reads a
  table once per request). Give the entry a tag (`remember($key, $build, ['table:configbox_zones'])`),
  read through the cache, or let the class that holds the data say so when it is used:
  `Cache::touchTables(['configbox_zones'])` for a table, `Cache::touch($key)` for a cache entry. Both
  do nothing unless an entry is being built; `Cache::$building` says whether one is, for paths that
  run thousands of times a page. `ConfigboxCacheHelper` does this for everything it keeps.
- Changes that are not statements of the request: a file, another process, the platform's own tables.
  Call `ConfigboxCacheHelper::purgeCache()` there, as before. The console commands, the update scripts
  and the importers do.
- That somebody took a table or a column out of the database by hand. CBX keeps that one is there
  (`SchemaReader`, see below): purge the cache afterwards. A new one is seen at once.
- A customization that wants the whole cache emptied after certain saves observes
  `onConfigboxCacheChanges($tables, &$purgeAll)` and sets `$purgeAll`. `$tables` are the tables the
  request changed, without the prefix.
- A controller of your own that calls `$this->purgeCache()` or overrides it keeps emptying the whole
  cache.

`Cache::getTags($key)` says what an entry was built from.

### The check

A test or development site can prove after every save that nothing out of date was kept: with the
system variable `cache_check` set to `1`, `purgeCacheAfterChanges()` builds every entry of the
catalogue that the save kept anew and compares (`ConfigboxCacheHelper::checkEntriesAfterChanges()`).
An entry that differs was made from something the cache did not see. It is logged as an error with
the tables the save changed, added to the system variable `cache_check_findings`, and the whole cache
is purged. `cache_check_log` holds a line per save: the tables it changed and how many of the
catalogue's entries it kept. So that there are entries to compare, the store and delete
pipelines and a request of the back office that posts read the catalogue's entries first, as the
storefront would (`warmEntriesBeforeChanges()`). The new test suite switches the check on with `CB_CACHE_CHECK=1` and fails at its end
when there is a finding. It makes every save slower by the time the catalogue's cache takes to build:
not for a live store.

**Inside a transaction.** An entry built while the request has a transaction open is made from the
tables as that request sees them: without what other requests committed since its first read, with
its own changes that may yet be rolled back. It serves that request and is not written to the store
(`getStats()['heldBack']` counts them). A record stored inside an open transaction tells the cache before the
commit. Until then other requests read the tables as they were, and an entry built from that would
pass for current. So those changes count again when the outermost transaction ends, committed or
rolled back, and `KenedoDatabase` tells the cache once more (found by the check: a product copy
left the texts' entries out of date).

## Changes that pass the database class by

The cache learns what a request changed from `KenedoDatabase`. Code that writes to the component's
tables another way - the host application's own models and query builder, a queue job, an import by
another program - must say so, or entries made from those tables stay:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Data\TableUse;

Cbx::get(TableUse::class)->noteChangedElsewhere(['configbox_products', 'configbox_strings']);
ConfigboxCacheHelper::purgeCacheAfterChanges();
```

Table names go without the installation's prefix. When the tables are not known,
`ConfigboxCacheHelper::purgeCache()` leaves everything behind. A process that serves many requests
(a queue worker, an application server that keeps PHP running) calls
`ConfigboxCacheHelper::forgetProcessCache()` between them: what a request holds in memory is not
looked up again.

## What is kept beside the records

Three answers that many pages ask for and that no record holds:

| What | Until |
|---|---|
| That a table or a column is there (`Framework\Database\Schema\SchemaReader`, only a yes, and only once the request knows that no update is pending) | a statement of CBX that creates, changes, renames or drops a table, the end of an update, a purge |
| Where each setting of the settings form is for: the `platforms` of its definition (`Store\Compliance\SettingsFields`). Whether the website is like that is asked in every request | any save, a change of the settings model's file, of the store's `model_property_customization/config.php` or of the store's class in its place, a purge |
| The list of all time zones with their distance from UTC, by language (`Store\TimeZones\ZoneOptions`) | the next half hour, any save, a purge |

A host that applies the updates in a step of its own calls `Framework\Updates\Updates::confirmUpToDate()` once a
request; `Updates::apply()` does it everywhere else.

All three reach the console and the web server alike: a tag that one of them moves on is read by the other from
the file `configbox_cache_tags`.

## What is still coarse

A save of a question leaves behind the questions of every product, not only of its own: the tables
are known, the rows are not. Entries per product could carry the product as well; that needs the
product of every changed row, and has not been needed so far.
