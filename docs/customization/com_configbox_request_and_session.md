---
description: "The request and the session of CBX as objects: what each one gives, that KRequest and KSession keep working, how a service asks for them, when the session is stored, and how a store or a host puts its own in."
---

# Customization — Request and session

Two things CBX asks on almost every page: **what did the visitor send** (the request) and **what do we
remember about this visitor** (the session).

Both used to be static classes only, `KRequest` and `KSession`. They are still there and keep working
exactly as before. Behind them now stand two objects:

| Object | What it is | The old way in |
|---|---|---|
| `Rovexo\CbxCore\Framework\Http\Request` | The query, the posted values, the cookies, the uploaded files and the web server's values of one request | `KRequest` |
| `Rovexo\CbxCore\Framework\Session\Session` | The values CBX keeps for a visitor between requests | `KSession` |

`KRequest` and `KSession` ask these objects. Whatever one way writes, the other reads: you can move your
code over one call at a time.

Read [Service classes in `src/`](com_configbox_service_classes.md) first. Paths are relative to the
customization folder of your platform.

## 1. Asking for them

In a service, take them through the constructor:

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Showroom;

use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Session\Session;

class ShowroomChoice
{
    public function __construct(protected Request $request, protected Session $session)
    {
    }

    public function remember(): void
    {
        $showroomId = $this->request->getInt('showroom_id');

        if ($showroomId !== null) {
            $this->session->set('showroom_id', $showroomId, 'showroom');
        }
    }
}
```

Anywhere else — a template, an observer, a controller:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\Request;

$page = Cbx::get(Request::class)->getInt('page', 1);
```

Old calls stay valid: `KRequest::getInt('page', 1)` gives the same.

## 2. The request

### Reading

| Method | Gives | The old call |
|---|---|---|
| `getString($key, $default)` | The text as it came | `KRequest::getString()` |
| `getInt($key, $default)` | A whole number | `KRequest::getInt()` |
| `getFloat($key, $default)` | A number | `KRequest::getFloat()` |
| `getKeyword($key, $default)` | The text without blanks: a controller, a task, a view | `KRequest::getKeyword()` |
| `getHtml($key, $default)` | HTML without scripts and without what is not allowed | `KRequest::getHtml()` |
| `getArray($key, $default)` | A list; a single value becomes a list of one | `KRequest::getArray()` |
| `getVar($key, $default, $from, $kind)` | The value read as a kind you name; untouched by default | `KRequest::getVar()` |
| `has($key)` | Whether there is such a value | — |
| `getAll($from)` | All values of one part | `KRequest::getAll()` |
| `getFile($key)` | An uploaded file as PHP describes it; an empty list when there is none | `KRequest::getFile()` |
| `getServer($key, $default)` | A value of the web server, such as `REMOTE_ADDR` | `KRequest::getServer()` |
| `getHeader($name)` | A request header, trimmed; write the name as in HTTP | `KRequest::getHeader()` |
| `getMethod()` | `GET`, `POST` ...; empty on the command line | — |

Every getter takes a third argument that says where to look: `Request::FROM_REQUEST` (the query and the
posted values together, the default), `FROM_QUERY`, `FROM_POST`, `FROM_COOKIE`, `FROM_FILES`.

A value that is not there gives the default you passed. Without a default you get `null`, an empty list
from `getArray()` and an empty text from `getKeyword()`.

Three things to know:

- **`getString()` removes nothing.** Tags, quotes and scripts stay in the text. Escape it where you show
  it, and use `getHtml()` for text from an editor.
- **A list where a text is expected is an error.** `getString()` on `?name[]=a` fails with a `TypeError`,
  as `KRequest::getString()` does. Use `getArray()` or `getVar()` when a list may come.
- **`KRequest` returns any default as it is**, also one of another type (`KRequest::getInt('id', '')`
  gives `''`). The object's getters are typed: the default of `getInt()` is a number or `null`.

### Writing

`set($key, $value)` puts a value into the request, as `KRequest::setVar()` does. The request stays the
same object, so every service that holds it sees the value.

### Running a task inside another request

Take a snapshot, set what the task shall read, run it, put the snapshot back:

```php
$snapshot = $request->getSnapshot();

try {
    $request->set('controller', 'cart');
    $request->set('task', 'display');
    // run the task
} finally {
    $request->restoreSnapshot($snapshot);
}
```

This is what `ConfigboxCliHelper::runTask()` does through `KRequest::getSnapshot()` and
`restoreSnapshot()`. To hand a task a request of its own, make a copy: `$request->duplicate()` gives a
new request with the same values, `$request->duplicate(query: ['task' => 'display'], post: [])` one with
other values. What is written to the copy stays in the copy.

### Where the values come from

Unless a host says otherwise, the request is PHP's own: the object reads and writes `$_GET`, `$_POST`,
`$_REQUEST`, `$_COOKIE`, `$_FILES` and `$_SERVER` in place (`GlobalsRequest`). Code that writes to these
directly is seen by the object and by `KRequest` at once, as it always was. In new code, use `set()`.

On WordPress the values carry backslashes that WordPress adds. The request takes them off when you read
and adds them when you `set()`. You never see them.

## 3. The session

| Method | Does | The old call |
|---|---|---|
| `get($key, $default, $context)` | Reads a value | `KSession::get()` |
| `set($key, $value, $context)` | Keeps a value | `KSession::set()` |
| `delete($key, $context)` | Drops a value | `KSession::delete()` |
| `getContext($context)` | All values of one context | — |
| `getAll()` | Everything, by context | `KSession::getProperties()` |
| `reset()` | Drops every value; the session stays the visitor's | `KSession::reset()` |
| `getId()` | What names the session: the value of its cookie | `KSession::getId()` (new) |
| `store()` | Writes the changes now; the request goes on | `KSession::store()` (new) |
| `terminate()` | Ends the session: sign-out. A request that was under way with the old cookie (30 seconds) gets an empty session for itself alone, without a cookie | `KSession::terminateSession()` |
| `close()` | Stores and lets go of the visitor | `KSession::close()` (new) |

A **context** is a group of keys. Use one of your own (`'showroom'`), so that your keys cannot collide
with the component's. The component's own values are in `com_configbox` and `default`.

### When it is stored

Changes are kept in memory while the request runs and written at its end. That has not changed: a web
request does not need to call anything.

New is that the end can be said by a call:

- `store()` writes what changed so far. Use it before a long step whose result another request of the
  same visitor waits for.
- `close()` writes and then forgets the visitor. It is for a process that serves the next request
  afterwards, a queue worker or an application server. The next use of the session there belongs to the
  visitor of that request.

Storing twice does no harm: a second `store()`, or the end of the request after a `store()`, writes only
what changed in between. Requests of one visitor that run at the same time still keep each other's
changes, key by key.

## 4. Putting your own in

### A store: change one method

The request and the session have a default class each: `Framework\Http\GlobalsRequest` and
`Framework\Session\Legacy\LegacySession`. Extend it like any other service. To give every visitor
without a showroom the main one, write `src/Framework/Session/Legacy/LegacySession.php`:

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Framework\Session\Legacy;

class LegacySession extends \Rovexo\CbxCore\Framework\Session\Legacy\LegacySession
{
    public function get(string $key, mixed $default = null, string $context = 'default'): mixed
    {
        if ($key === 'showroom_id' && $context === 'showroom') {
            return parent::get($key, 1, $context);
        }

        return parent::get($key, $default, $context);
    }
}
```

### A store: replace the session whole

Write a class with the interface's name under the same path, `src/Framework/Session/Session.php`. It has
to implement `Rovexo\CbxCore\Framework\Session\Session`. It may take `LegacySession` through its
constructor and use the database session for the rest.

### A store: another HTML filter

`getHtml()` cleans with `Framework\Http\HtmlFilter`, one method: `filter(string $html): string`. Write
`src/Framework/Http/HtmlFilter.php` that implements it, or extend the default,
`Framework\Http\Legacy\LegacyHtmlFilter`.

### A host

A host with a request object of its own makes a `Request` from its values and hands it in:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\Request;

Cbx::container()->set(Request::class, new Request(
    query: $hostRequest->query->all(),
    post: $hostRequest->request->all(),
    server: $hostRequest->server->all(),
    cookies: $hostRequest->cookies->all(),
    files: $_FILES, // or the host's uploads in the same shape
));
```

Both can be done at any time, before or after CBX starts.

A host with its own session binds a class that implements the interface:

```php
use Rovexo\CbxCore\Framework\Session\Session;

Cbx::container()->bind(Session::class, \Vendor\Module\HostSession::class);
```

`KRequest` and `KSession` then read and write the host's objects. The database session is not loaded at
all, and no session cookie of CBX is sent.

**A process that serves many requests** (a queue worker, an application server) does this for each
request: `Cbx::container()->forget()`, then hand in the request it is in. At the end of each request it
calls `Cbx::get(Session::class)->close()`. Services are then made again and nothing of one request reaches
the next.

### The order

The first of these is used:

1. what the host set, bound or gave a factory for (`set()`, `factory()`, `bind()`),
2. the store's class of the interface's own path (`src/Framework/Session/Session.php`,
   `src/Framework/Http/HtmlFilter.php`),
3. the store's class of the default's path,
4. the default.

A class under an interface's path that does not implement it is refused with a message naming both.

## 5. What your class changes today

- **The session: all of CBX.** Old code calls `KSession`, and `KSession` asks the session you named. This
  also holds for a class that extends `LegacySession`.
- **The request: all of CBX, when a host hands one in.** `KRequest` asks the container's request.
- **A changed method of `GlobalsRequest`: only code that asks the object.** `KRequest` reads through
  `getVar()`, `set()`, `getFile()`, `getAll()`, `getServer()`, `getHeader()` and the two snapshot methods.
  Change one of these and old code follows; change `getInt()` and only new code does.

One thing does not follow a session of your own: code that reads the property `KSession::$data`
directly. It belongs to the database session and stays empty when that one is not used. Use
`KSession::getProperties()` or `getAll()`.

## 6. Rules for a class of your own

- Declare each method as the interface or the parent class does, types included.
- `protected`, not `private`, and no `final`: another customization may extend your class.
- A session has to keep any value that can be serialized, and give `null` values back as "not there".
- In a service, take the request and the session through the constructor. Do not read `$_GET`,
  `$_POST`, `$_SERVER` or `$_COOKIE` there.
- `php build/customization-check.php <your customization folder>` compares a class that extends
  `GlobalsRequest`, `LegacySession` or `LegacyHtmlFilter` with the component, method by method.
