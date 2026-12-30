---
description: "The typed database interface of CBX: reading and changing rows with one call per statement, how a failure shows, and how a store or a host puts its own class in."
---

# Customization — The database interface

New code reads and changes the CBX tables through one small interface,
`Rovexo\CbxCore\Framework\Database\Database`. A statement goes in together with its values, and what
it found comes back from the same call.

The old way, `KenedoPlatform::getDb()` with `setQuery()` and `loadResult()`, **keeps working as it is**.
You can use both in the same request, see §5.

Read [Service classes in `src/`](com_configbox_service_classes.md) first. Paths are relative to the
customization folder of your platform.

## 1. The methods

| Method | What it gives |
|---|---|
| `getRow($sql, $values)` | The first row as `column => value`, or `null` when there is none |
| `getRows($sql, $values)` | Every row, as a list of `column => value` |
| `getColumn($sql, $values)` | The first column of every row, as a list |
| `getValue($sql, $values)` | The first column of the first row, or `null` |
| `run($sql, $values)` | Runs a change (`UPDATE`, `DELETE`, `REPLACE` ...) and gives the number of rows it changed |
| `insert($sql, $values)` | Runs an `INSERT` and gives the id of the new row |
| `transaction($work)` | Runs a function so that all of its changes are kept, or none |
| `quoteName($name)` | A table or column name made safe, for a name you do not know in advance |
| `getPrefix()` | The table prefix of the installation |

### The statement

- Write `#__` for the table prefix: `#__cbx_products` (old name `#__configbox_products`).
- A value never goes into the text of the statement. Put a placeholder there and hand the value over
  beside it: `:name` with the values by name, or `?` with the values as a list. Do not mix the two in
  one statement.
- A list as a value fills an `IN (...)`: `WHERE id IN (:ids)` with `['ids' => [3, 4, 7]]`. An empty
  list is refused, because `IN ()` is no SQL. Check for it before you ask.
- A value is a text, a number, `true` or `false` (stored as 1 or 0) or `null`.
- A `:word` or a `?` inside a quoted text of the statement is left alone.

### What comes back

**Every value is a text, or `null` for an empty column.** That holds on every host and for every
column type: an id is `'14'`, a price `'12.50000'`, a date `'2026-12-24 10:11:12'`. Turn a number
into one where you need it, with `(int)`, `(float)` or `Rovexo\CbxCore\Framework\Data\Row`.

## 2. Reading and writing

In a class of your own, take the database through the constructor:

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Reports;

use Rovexo\CbxCore\Framework\Database\Database;

class ProductNotes
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @return list<array<string, string|null>>
     */
    public function getOfProducts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return $this->database->getRows(
            'SELECT `id`, `product_id`, `note` FROM `#__custom_product_notes` WHERE `product_id` IN (:ids) ORDER BY `id`',
            ['ids' => $productIds]
        );
    }

    public function add(int $productId, string $note): int
    {
        return $this->database->insert(
            'INSERT INTO `#__custom_product_notes` (`product_id`, `note`) VALUES (:productId, :note)',
            ['productId' => $productId, 'note' => $note]
        );
    }
}
```

Anywhere else — a template, an observer, a controller:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Database\Database;

$title = Cbx::get(Database::class)->getValue(
    'SELECT `title` FROM `#__custom_product_notes` WHERE `id` = :id',
    ['id' => $noteId]
);
```

### Several changes that belong together

```php
$this->database->transaction(function () use ($productId): void {
    $this->database->run('DELETE FROM `#__custom_product_notes` WHERE `product_id` = :id', ['id' => $productId]);
    $this->database->run('UPDATE `#__custom_note_counts` SET `notes` = 0 WHERE `product_id` = :id', ['id' => $productId]);
});
```

When the function throws, everything it changed is taken back and the exception is thrown on.
`transaction()` gives back what the function returned. A transaction inside another one is a part of
it: when the part fails, only the part is taken back.

## 3. How a failure shows

A statement that fails throws `Rovexo\CbxCore\Framework\Database\DatabaseException`. Nothing answers
`false`.

| | |
|---|---|
| `getSql()` | The statement as you wrote it: with `#__` and the placeholders, **without the values** |
| `getCode()` | The database's error number (1062 a duplicate key, 1213 a deadlock). `0` when the statement never reached the database: a placeholder without a value, an empty list |
| `getMessage()` | What the database said. It can name a value (a duplicate key names the entry) |

```php
use Rovexo\CbxCore\Framework\Database\DatabaseException;

try {
    $notes->add($productId, $note);
} catch (DatabaseException $failure) {
    if ($failure->getCode() === 1062) {
        // the note is there already
    }
    throw $failure;
}
```

The failure is also written to the database error log of CBX (`configbox_db_errors.log`), with the
values and a trace of the calls that led to it. The exception itself never carries the values.

## 4. Putting your own class in

### A store: change one method

The class behind the interface is `Rovexo\CbxCore\Framework\Database\Legacy\LegacyDatabase`. Extend it
like any other service. To log every change, write `src/Framework/Database/Legacy/LegacyDatabase.php`:

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Framework\Database\Legacy;

class LegacyDatabase extends \Rovexo\CbxCore\Framework\Database\Legacy\LegacyDatabase
{
    public function run(string $sql, array $values = []): int
    {
        \KLog::log('changed: ' . $sql, 'custom_changes');

        return parent::run($sql, $values);
    }
}
```

### A store: replace it whole

Write a class with the interface's name under the same path, `src/Framework/Database/Database.php`.
It has to implement the interface. It may take `LegacyDatabase` through its constructor and hand the
statements on to it.

A class under that path that does not implement the interface is refused with a message naming both.

### A host with a connection of its own

By default CBX opens **its own connection** to the database. The host (Joomla, WordPress, Magento, a Laravel
or Symfony application) only tells it where the database is. So a change CBX makes and a change the host makes are never in
the same transaction.

**A host that wants CBX to work on the host's connection**, inside the host's transactions, implements
`SharedConnection`. That covers everything, the old database class included. See
[One database connection](com_configbox_platform_interfaces.md#one-database-connection).

The rest of this section is for a host whose statements have to go through a database layer of its own.
It writes a class that implements the interface and hands it in:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Database\Database;

// a class the container makes
Cbx::container()->bind(Database::class, \Vendor\Module\HostDatabase::class);

// or an object the host made around its connection
Cbx::container()->set(Database::class, new \Vendor\Module\HostDatabase($connection));
```

It can do so at any time, before or after CBX starts. What the host hands in comes before a store's
class and before the default.

Such a class has to do six things the default does:

1. Replace `#__` in the statement with the table prefix.
2. Take values by name and by position, and turn a list into one placeholder per entry.
3. Give every value back as a text or `null` (see §1).
4. Throw `DatabaseException` for a failure, with the statement and without the values.
5. Tell the cache which tables a statement touched, before it runs:
   `Cbx::get(\Rovexo\CbxCore\Framework\Data\TableUse::class)->observe($sql, $prefix)`. The cache drops
   what it built from a table that changed.
6. In `transaction()`, use the host's transaction: a savepoint when one is open already.

The interface names nothing of one database driver. A class on PDO or on the host's own database
layer fits.

**What sharing covers today:** only code that asks the interface. Most of CBX still asks the old
database class, which stays on CBX's own connection. The areas move to the interface one by one.

### The order

For the interface, the first of these is used:

1. what the host set, bound or gave a factory for (`set()`, `factory()`, `bind()`),
2. the store's class `src/Framework/Database/Database.php`,
3. the store's class `src/Framework/Database/Legacy/LegacyDatabase.php`,
4. the default.

## 5. The old way and the new way together

`KenedoPlatform::getDb()` keeps every method it had. Code that uses it needs no change.

Both ways can be used in one request, also in turns. The old database class remembers one query at a
time, between `setQuery()` and `loadResult()`. A statement that runs through the interface in between
does not touch that memory:

```php
$db = KenedoPlatform::getDb();
$db->setQuery("SELECT `title` FROM `#__cbx_products` WHERE `id` = 3");

// a service reads through the interface here

$title = $db->loadResult();   // still the product's title
```

The same holds for `insertid()`, `getAffectedRows()` and `getReturnedRows()` of the old class: they
still answer for the old class's last statement.

A transaction started the old way (`startTransaction()`) and one started with `transaction()` are
parts of each other.

One thing is as it always was: **two old calls in a row** still replace each other. A query between
`setQuery()` and `loadResult()` that is made the old way, including a `KText::_()` on a cold text
cache, replaces the first. The interface has no such pair.

## 6. What the interface does not have

| | Use instead |
|---|---|
| `insertObject()`, `updateObject()`, `replaceObject()` | Write the statement, or keep using the old class |
| Rows as objects, lists keyed by a column | `getRows()` and PHP: `array_column($rows, null, 'id')` |
| A `LIMIT` as arguments | Write `LIMIT` in the statement |
| Work that waits for the commit (`deferUntilCommit()`) | The old class |
| Table and column information (`getColumnInfo()`) | The old class |

## 7. Rules for a class of your own

- Declare each method as the interface does, types included.
- `protected`, not `private`, and no `final`: another customization may extend your class.
- Take what you need through the constructor.
- A new table ends with `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`.
