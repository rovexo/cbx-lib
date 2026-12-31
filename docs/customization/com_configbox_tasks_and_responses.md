---
description: "How a controller task answers in CBX: it may return a response (HTML, JSON, redirect, file, nothing) or keep echoing. With TaskEnded, which ends a task from a view or a model, the switch that makes redirects and ends of a request catchable, the two events around a task, how a host asks the kernel, work at the end of a request, who says that a process is the console and whether its caller is trusted, how a shared service asks for the current request, what a process that answers many requests forgets between two of them, and the request guard with the form token: which requests may run a task that changes something."
---

# Customization — Tasks and responses

A request to CBX names a controller and a task. The **kernel** finds both, runs the task and gets a
**response** back: a status, headers and a body. The component's entry file hands that response to the
host platform.

A task answers in one of two ways:

- it **returns a response**, or
- it **echoes** and returns nothing, as every task did before. The kernel wraps what was echoed into a
  response, byte for byte.

Your own controllers keep working as they are. Nothing has to be changed.

Read `com_configbox_customization_overview.md` first, and
[Overriding controllers and models](com_configbox_overriding_controllers_and_models.md) for where a
controller of yours goes.

## 1. A task that returns a response

Inside a controller, `$this->getResponses()` makes the response:

```php
class ConfigboxControllerStockinfo extends KenedoController {

	// JSON
	function getStock() {
		$stock = array('sku' => KRequest::getString('sku'), 'inStock' => 12);
		return $this->getResponses()->json(array('data' => $stock));
	}

	// A page
	function display() {
		return $this->getResponses()->html(KenedoView::getView('ConfigboxViewStockinfo')->getHtml());
	}

	// Store, then go to the list with a message
	function save() {
		// ... store ...
		return $this->getResponses()->redirect(KLink::getRoute('index.php?option=com_configbox&view=stockinfo', false), 303, 'Saved.', 'notice');
	}

}
```

Outside a controller the factory comes from the container:
`\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Http\Responses::class)`.

## 2. The kinds of response

All are in `Rovexo\CbxCore\Framework\Http\`. Every response has `getStatus()`, `getHeaders()`,
`getBody()` and setters that can be chained: `->setStatus(429)->setHeader('Retry-After', '30')`.

| Made with | Class | For |
|---|---|---|
| `html($html, $status = 200)` | `HtmlResponse` | A page or a part of one. The host puts it into its page, or sends it bare for `output_mode=view_only`. |
| `json($data, $status = 200)` | `JsonResponse` | Data. `$data` is anything `json_encode()` takes. The request has to carry `output_mode=view_only`, or the host wraps the JSON into its page (the log says so). |
| `jsonText($json, $status, $contentType)` | `JsonResponse` | JSON that is a text already. |
| `redirect($url, $status = 303, $message = '', $messageType = 'message')` | `RedirectResponse` | Sends the browser on. The message is shown on the next page; its type is `message`, `notice` or `error`. |
| `file($path, $fileName, $contentType)` | `FileResponse` | A download of a file on disk. `->setTemporary(true)` removes the file once it was sent (an export made for this download). |
| `download($content, $fileName, $contentType)` | `FileResponse` | A download of content you have at hand: a CSV, a JSON document, a PDF made in memory. |
| `stream($write, $fileName, $contentType)` | `FileResponse` | A download that is written while it is sent: `$write` is a function that echoes. |
| `none($status = 204)` | `EmptyResponse` | Nothing to show. |

Two more are made by the kernel, not by you: `CapturedResponse` (what a task echoed) and
`FailureResponse` (problem details for a task that failed).

An answer built with `ConfigboxApiResponse` can be returned too:
`return ConfigboxApiResponse::ok($data)->toResponse();`. `->send()` keeps working.

A download replaces the old `header()`, `echo`, `exit` in a task. The last argument of `file()`,
`download()` and `stream()` is `FileResponse::ATTACHMENT` (the default) or `FileResponse::INLINE`:

```php
function exportRows() {
	$csv = $this->getRowsAsCsv();
	return $this->getResponses()->download($csv, 'rows.csv', 'text/csv; charset=utf-8')
		->setHeader('Cache-Control', 'no-store');
}
```

The host sends a file response alone, without its page around it, and ends the request.

`stream()` is the response to use for anything that is written while it is sent. A host that cannot send
in pieces calls `getBody()` once instead, which runs your function and gives what it wrote. So the function
does not flush, and it does not end the request.

### How long an answer may be kept

Every answer is the visitor's own, and no cache keeps it. A task that knows better says so:

```php
use Rovexo\CbxCore\Framework\Http\Response;

return $this->getResponses()->html($html)
	->setPublic()                             // the same for everybody ...
	->setVariesBy(Response::BY_LANGUAGE)      // ... who reads the same language
	->setMaxAge(600);                         // for ten minutes
```

| Method | Says |
|---|---|
| `setPublic()` | The answer is the same for everybody: no cart, no name, no form token, no assistant's panel in it. |
| `setVariesBy(...)` | What it depends on: `BY_LANGUAGE`, `BY_CURRENCY`, `BY_CUSTOMER_GROUP`. Name each one that matters. |
| `setMaxAge($seconds)` | How long it may be kept. Without it nothing is kept. An answer that is not public is kept by the visitor's own browser only. |
| `setIndexable(false)` | Search engines list neither the page nor what it links to (`X-Robots-Tag`). |

An answer that varies by something is for the host's own page cache only: a cache between the server and the
visitor knows nothing but the address, so its headers say `private, no-store`. A `Cache-Control` or `X-Robots-Tag`
header that you set yourself wins. On Joomla and WordPress the page cache is told before the task runs that the page
is private, so there `setPublic()` changes the headers at most. If a page has prices, leave it as it is.

## 3. Ending a task from a view, a model or a helper

Code below the task cannot `return` for it. It ends the task with a response instead:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\Responses;
use Rovexo\CbxCore\Framework\Kernel;

// In a view: the visitor has to sign in first
Cbx::get(Kernel::class)->endTask(Cbx::get(Responses::class)->redirect($loginUrl));
return;
```

`endTask()` throws a `Rovexo\CbxCore\Framework\Http\TaskEnded`. The kernel catches it, drops what
the task had echoed so far and answers with the response. Use this in place of
`KenedoPlatform::p()->redirect()` followed by nothing, and in place of `exit`.

Three things to know:

- Keep the `return` after `endTask()`. Where no kernel runs the task (see §7), `endTask()` answers
  through the platform and may come back.
- `TaskEnded` is no failure, and it is no `Exception`: it extends PHP's `Error`. A `catch (Exception $e)`
  of yours between that code and the task lets it pass, so a save in a `try` block with the redirect
  after it needs no change.
- A block that catches **everything** (`catch (Throwable $e)`, `catch (Error $e)`) takes it. Hand it on,
  in front of your own catch:

  ```php
  catch (\Rovexo\CbxCore\Framework\Http\TaskEnded $ended) {
      throw $ended;
  }
  catch (Throwable $e) {
      KLog::log('The export failed: '.$e->getMessage(), 'error');
  }
  ```

  If a block does take it, the task goes on where it should have ended, but its answer stays the
  response it was ended with, and a warning in the log names the task: "... was ended with a response
  ..., but a catch block took the TaskEnded". Code that takes it on purpose and wants the task to go on
  says so: `Cbx::get(Kernel::class)->getPendingResponse()->forgetEnd();`.

  The customization check (`configbox:customization:check`) finds such blocks in your folder without
  running anything: `[catch.task-end] warning` names the file and the line of the catch-all around a
  `redirect()`, `endRequest()` or `endTask()`, in templates too. It reads each block on its own; a redirect inside a method
  that the block calls is not seen.

  It also names a controller of your folder that reads `$_GET`, `$_POST` or `$_REQUEST`:
  `warning request.superglobal`. A task that the console or an MCP tool runs has its parameters in its own
  request, not in PHP's superglobals. Read them with `KRequest::getInt()`, `getString()`, `getKeyword()` and
  the like, which answer in every case.

You can also throw it yourself: `throw new TaskEnded($response);`.

## 4. A task that echoes

Nothing changes for it. What the kernel does with each habit:

| The task | What happens |
|---|---|
| echoes HTML or JSON | The output is the response's body, unchanged. |
| calls `$this->sendJsonResponse($data)` or `ConfigboxApiResponse::...->send()` | As before. The response also knows its status and content type. |
| calls `$this->setRedirect($url, $message, $type)` | Becomes a redirect response. If the task also calls `$this->redirect()` itself, the browser is sent on at once, as before (see §5). |
| tells the platform a status or a header (`KenedoPlatform::p()->setResponseStatus()`, `setResponseHeader()`, `setDocumentMimeType()`) | Reaches the browser as before, and the response carries it too. |
| throws an exception | A request with `output_mode=view_only` gets problem details (`application/problem+json`) with the exception's code as status. A page request gets the host's error page. |
| calls `header()` or `http_response_code()` | Works as before. The response object shows it only when the task ends the request (§5). |
| calls `$this->redirect()`, `KenedoPlatform::p()->redirect()`, `$this->finishResponse()` or `KenedoPlatform::p()->endRequest()` | Works as before: the platform class ends the process inside the task. With the switch of §5 the kernel gets a response for it instead. |
| calls `exit` or `die` itself | Works as before: the process ends inside the task and PHP sends what there is. The kernel never gets a response for it, and the "after" event of §6 does not fire. Call `$this->finishResponse()` in its place, or return a response. |
| runs another controller's task (`$other->execute($task)`) | As before: the other task's output lands in this task's output, and its redirect is on `$other->redirectUrl`. That also holds when the other task returns a response. |

If a task returns a response **and** echoes, the response is sent and the echoed text is dropped (a
warning in the log names the task). A returned response also wins over `setRedirect()`.

## 5. A task that redirects at once or ends the request

Most tasks redirect with `$this->redirect()` after they stored. Some end the request after their
output with `$this->finishResponse()` (in a helper: `KenedoPlatform::p()->endRequest()`): a download
they wrote themselves, a bare page, the acknowledgement of a payment notification. Without the switch
below, the platform class ends the PHP process at that point, as it always did.

A switch, **"tasks end by exception"**, makes these ends catchable. Its default is the platform's, and it is
**on for every platform that comes with CBX**.

| Platform | Platform class | `endsTasksByExceptionByDefault()` | Default of the switch |
|---|---|---|---|
| Joomla | `KenedoPlatformJoomla` (`external/kenedo/platforms/joomla/general.php`) | Inherited from `OldPlatform`, returns `true` | **On** |
| WordPress | `KenedoPlatformWordpress` (`external/kenedo/platforms/wordpress/general.php`) | Inherited from `OldPlatform`, returns `true` | **On** |
| Magento 2 | `KenedoPlatformMagento2` (`external/kenedo/platforms/magento2/general.php`) | Inherited from `OldPlatform`, returns `true` | **On** |
| Standalone | `OldPlatform` (`src/Framework/Platform/OldPlatform.php`) | Declared, returns `true` | **On** |
| Laravel, Symfony | None of their own: `OldPlatform` | Declared, returns `true` | **On** |

The method is optional. The kernel takes the default as on only when the platform class has the method
and it returns exactly `true` (`Kernel::isSwitchedOnByDefault()`); a platform class of your own without
it is off. All four platform classes ask the kernel in `redirect()` and `endRequest()`, so the switch
can be turned on for each of them.

When the switch is on and the kernel runs the task, the platform class asks the kernel first, and the
kernel ends the task with a `TaskEnded` (§3):

| The task | Its response with the switch on |
|---|---|
| `$this->redirect()` after `setRedirect($url, $message, $type)` | A `RedirectResponse` with the URL, status 303, the message and its type. |
| `KenedoPlatform::p()->redirect($url, $code)` | A `RedirectResponse` with the URL and the code. A message sent with `sendSystemMessage()` before it went to the platform at once, as before. |
| `$this->finishResponse()` or `KenedoPlatform::p()->endRequest()` after output | A `CapturedResponse` that is **complete** (`isComplete()`): the output is the whole answer and the host puts nothing around it. It carries the status and the headers the task named, also those it told PHP with `header()` and `http_response_code()`. If the task had closed the output buffers and sent its output itself, `wasStreamed()` is true and the body is empty: the output is out already. |

The code after the redirect or the end does not run, as before. The hand-over to the host
(`PlatformDelivery`) then does what the platform class did at that point: it redirects, or sends the
output alone, and ends the process. So for the visitor nothing changes. What changes:

- the "after" event of §6 fires for these tasks too, with the response;
- a task run inside another request (`ConfigboxCliHelper::runTask()`, the MCP tools, `dispatch()`)
  that redirects no longer ends the whole request: the caller gets its response;
- a host that cannot end the process (§7) gets a response it can send.

Switching it on or off. The first of these that says something decides:

1. a host, in code, before its first `handle()`:
   `Cbx::get(Kernel::class)->endTasksByException();` (`false` forces it off, `null` leaves it to the
   system variable);
2. the system variable `tasks_end_by_exception` (table `#__cbx_system_vars` (old name `#__configbox_system_vars`)): `1` is on, `0` is
   off. A store
   whose code needs the old ends (see the catch-all in §3) sets `0`; any store that sets `0` keeps the
   old ends when a platform's default changes;
3. no row, or any other value: the platform's default of the table above. While the table of system
   variables cannot be read (an installation that is half-way), the switch is off.

`Cbx::get(Kernel::class)->catchesTaskEnds()` is the one place that answers "is the end of this task
caught?": true when the switch is on and the kernel runs a task.

With the switch on, check your own code for two things: blocks that catch `Throwable` or `Error`
around a redirect or an end of the request (§3), and an `exit` or `die` of your own, which no switch
can catch.

## 6. Events around a task

Two events fire for every task the kernel runs. Register observers as described in
[Events & observers](com_configbox_events_and_observers.md).

| Event | Arguments | Use |
|---|---|---|
| `onConfigboxBeforeTask` | `$request` (`Rovexo\CbxCore\Framework\Http\Request`), `$controller` (`KenedoController`), `$task` (string) | Runs before the task and before its permission checks. Throw a `TaskEnded` to answer in the task's place. |
| `onConfigboxAfterTask` | `&$response` (`Response`), `$request`, `$controller`, `$task` | Runs when the task has ended with a response. Change the response, or put another one in its place. Does not fire when the task failed with an exception or ended the process (with the switch of §5 on, a redirect or an end of the request no longer ends the process, and the event fires). |

```php
class ObserverStockHeaders {

	function onConfigboxAfterTask(&$response, $request, $controller, $task) {
		if ($controller instanceof ConfigboxControllerStockinfo) {
			$response->setHeader('X-Stock-Version', '3');
		}
	}

}
```

`onBeforeRender` still fires afterwards with the output, as it always did.

## 7. How a host asks the kernel

The component's entry file (`configbox.php`) is two calls:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\Legacy\PlatformDelivery;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Kernel;

$response = Cbx::get(Kernel::class)->handle(Cbx::get(Request::class));
Cbx::get(PlatformDelivery::class)->deliver($response);
```

- `handle($request)` runs the task the request names. The task sees **that** request through `KRequest`
  and `Cbx::get(Request::class)`. A failed task comes back as problem details for `view_only` requests;
  for a page the exception is thrown on.
- `deliver($response)` gives the response to the host through the platform class: a redirect with its
  message, a file or a complete response (§5) alone and then the end of the process, or the body
  through `onBeforeRender` into the page.
- `dispatch($request)` is `handle()` for a task run inside another request (the console's `run-task`, the
  MCP tools): it throws what the task threw and tells the host nothing. Hand it a request of its own:
  `Cbx::get(Kernel::class)->dispatch(Cbx::get(Request::class)->duplicate(['controller' => 'cart', 'task' => 'display']))`.

A dispatch of your own that still calls `$controller->execute($task)` and collects the output keeps
working, also for tasks that return a response: `execute()` then echoes the response's body, tells the
platform its status and content type, and notes a redirect for `$controller->redirect()`. A file
response is sent at once and ends the request. The switch of §5 does nothing there: no kernel runs
the task, so the platform class ends the process as before.

A host that cannot end the process (an application with responses of its own, a test) says
`Cbx::get(Kernel::class)->endTasksByException();` once and turns the kernel's response into one of its
own in place of `deliver()`. For a `CapturedResponse` it reads `isComplete()` (send the body alone)
and `wasStreamed()` (the output is out already, send nothing more), for a `FileResponse` `getPath()`,
`getStream()` and `isTemporary()`.

A host that answers **many requests in one process** calls `forgetRequest()` after each: §12.

### A view in a page of the host's

A module, a shortcode or a block shows a view of CBX in a page that is not CBX's. One call does it:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\RedirectResponse;
use Rovexo\CbxCore\Framework\Kernel;

$response = Cbx::get(Kernel::class)->renderView(
	'productlist',                                  // the view: its short name or its class
	array('list_id' => 3),                          // request values for this view only
	function ($view) { $view->setListId(3); }       // its setters
);

echo $response->getBody();
```

For another template of the view add `'layout' => 'login'` to the values. What the view needs in the page's head goes to
the host's `Document` while it is made, as on a page of CBX's own.

For more than one view, or a view with the assistant's panel after it, hand in a function. It echoes or returns
the HTML:

```php
$response = Cbx::get(Kernel::class)->renderInPage(function () use ($view) {
	return $view->getHtml().ConfigboxChatAdvisorHelper::getPanelHtml('configurator');
}, array('prod_id' => 12));
```

- It can be called several times on a page, inside itself, and beside or inside a task. The visitor's request values
  are the same afterwards, also when the view fails or writes into the request.
- It never redirects and never ends the process, on no host, whatever the switch of §5 says. The response tells what the
  view wanted, and the host decides:

| Response | The view |
|---|---|
| `getBody()` has the HTML | was shown. `getStatus()` is what it named: 410 for a product that is not sold any more. |
| a `RedirectResponse` | wants the visitor to go to `getUrl()`. |
| a `CapturedResponse` with `isComplete()` | ended the request: its output is meant to go out alone. |
| a status from 400 to 499, nothing in the body | refused. A `KenedoNotFoundException` is a 404. The log has the message, except of a 404. |

- Any other failure is thrown on. The output buffers and the request are then as they were.
- The response is the visitor's own (`isPrivate()`): the host marks its page so. It is public only when the function
  returned a response that says so.

## 8. Replacing the kernel or the factory

Both are [service classes](com_configbox_service_classes.md). A class of yours stands in for them:

| Core class | Your class | File in the customization folder |
|---|---|---|
| `Rovexo\CbxCore\Framework\Kernel` | `CbxCustom\Framework\Kernel` | `src/Framework/Kernel.php` |
| `Rovexo\CbxCore\Framework\Http\Responses` | `CbxCustom\Framework\Http\Responses` | `src/Framework/Http/Responses.php` |
| `Rovexo\CbxCore\Framework\Http\Legacy\PlatformDelivery` | `CbxCustom\Framework\Http\Legacy\PlatformDelivery` | `src/Framework/Http/Legacy/PlatformDelivery.php` |
| `Rovexo\CbxCore\Framework\EndOfRequest` (§9) | `CbxCustom\Framework\EndOfRequest` | `src/Framework/EndOfRequest.php` |
| `Rovexo\CbxCore\Framework\Runtime` (§10) | `CbxCustom\Framework\Runtime` | `src/Framework/Runtime.php` |
| `Rovexo\CbxCore\Framework\Http\CurrentRequest` (§11) | `CbxCustom\Framework\Http\CurrentRequest` | `src/Framework/Http/CurrentRequest.php` |
| `Rovexo\CbxCore\Framework\Security\RequestGuard` (§13) | `CbxCustom\Framework\Security\RequestGuard` | `src/Framework/Security/RequestGuard.php` |
| `Rovexo\CbxCore\Framework\Security\FormTokens` (§13) | `CbxCustom\Framework\Security\FormTokens` | `src/Framework/Security/FormTokens.php` |

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Framework\Http;

use Rovexo\CbxCore\Framework\Http\JsonResponse;

class Responses extends \Rovexo\CbxCore\Framework\Http\Responses
{
    public function json(mixed $data, int $status = 200, int $flags = 0): JsonResponse
    {
        return parent::json($data, $status, $flags)->setHeader('Cache-Control', 'no-store');
    }
}
```

For most needs an observer of §6 is the smaller tool.

## 9. Work at the end of a request

Some work waits until the request is answered: storing the session, the mails of an order, the host's
search index, the day's licence check. The kernel keeps one queue for it. (When the answer is a redirect, the
session is stored before it leaves: the browser may ask for the next page at once.) Add work of your own:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Kernel;

Cbx::get(Kernel::class)->atEndOfRequest(array('MyStockSync', 'send'), 'stock sync');
```

| Argument | Meaning |
|---|---|
| `$work` | Any callable. It gets no arguments. |
| `$name` | Optional. A named piece is queued **once** while it waits: asking a second time does nothing. Without a name every call queues a piece. |
| `$last` | Optional, `false` by default. `true` puts the piece after everything else, also after the host's own work at the end (its session). Use it for work that closes the response first, as the licence check does. |

How the queue runs:

- The pieces run in the order they were queued, each once. Pieces with `$last` run after all others.
- A piece that throws is logged as an error (`Work at the end of the request failed (stock sync): ...`)
  and the pieces after it still run.
- A piece may queue more work. It runs in the same pass.
- The component queues these names: `session`, `search index`, `order mails`, `licence check`,
  `licence check after a nudge`, `admin assistant: open turn` and `MCP guard`. The log's own work has
  no name and shows as `KLog::handleShutdown`.

The platform's `KenedoPlatform::p()->registerShutdownFunction($callback)` still works. On every
platform it puts the callback into the same queue, without a name (on Magento since the module brings its
host: before, it did nothing there).

**When the queue runs.** On Joomla, WordPress and Magento nobody has to do anything: the first piece
that is queued registers one PHP shutdown function, and the queue runs when PHP ends the process. A
host that answers several requests in one process calls `terminate()` itself, after each response it
has sent:

```php
$response = Cbx::get(Kernel::class)->handle($request);
// ... the host sends the response and closes it (fastcgi_finish_request() or its own means) ...
Cbx::get(Kernel::class)->terminate();
```

`terminate()` runs the whole queue and empties it. The shutdown function then finds nothing to do, and
work queued in the next request runs at the next `terminate()`.

On Laravel and Symfony the host package does this after the response is sent, and then lets go of what CBX kept for
the request (`Kernel::forgetRequest()`): on Laravel in a callback of `$app->terminating()`, on Symfony in a listener
for the `kernel.terminate` event. Work of your own that should run after the answer goes into CBX's queue as on
every platform, or into the application's own hook of that kind.

**Changing the queue.** `EndOfRequest` is a [service class](com_configbox_service_classes.md). A class
of yours can leave a piece out, run one first or write down what ran:

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Framework;

class EndOfRequest extends \Rovexo\CbxCore\Framework\EndOfRequest
{
    // The store sends its order mails through a job of its own
    public function add(callable $work, ?string $name = null, bool $last = false): void
    {
        if ($name !== 'order mails') {
            parent::add($work, $name, $last);
        }
    }
}
```

Its methods: `add()`, `isWaiting($name)`, `getWaiting()` (the names in the order they will run),
`run()`, and the protected `takeNext()`, `reportFailure()` and `describe()`.

## 10. Console or web, trusted or not

Two questions used to be answered by looking at PHP's SAPI. Both have one place now,
`Rovexo\CbxCore\Framework\Runtime`:

| Method | Question | Used for |
|---|---|---|
| `isConsole()` | Is this process a console, without a visitor and without a web request? | No session cookie, no request guard, no tracking, what is remembered per process |
| `isTrusted()` | May the caller do what a signed-in back-office user with every right may do? | The back-office gates: who may open an admin task, manager scope, back-office permissions |

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Runtime;

if (Cbx::get(Runtime::class)->isConsole()) {
	return;
}
```

A service in `src/` takes `Runtime` by its constructor.

**Who says so.** The entry point of a process declares it, before the component starts:

```php
require_once $componentDir . '/src/Framework/Runtime.php';
\Rovexo\CbxCore\Framework\Runtime::declare(true, true);   // console: yes, trusted: yes
```

When nobody declared anything, PHP's SAPI decides: `cli` is a console with a trusted caller, anything
else is a web request with a caller who is not. That is what CBX did before, so nothing changes for a
site that declares nothing. A host that declares is believed, whatever the SAPI says:

- A worker that answers web requests from a command line process declares `Runtime::declare(false, false)`.
- A console command that acts for somebody who is not an administrator declares `Runtime::declare(true, false)`:
  no cookie and no request guard, and the back-office gates stay closed.

PHP's built-in web server (`cli-server`) is a web request and not trusted.

**Updates at the start.** CBX applies pending database updates when it starts (not on Magento, which
has its own step, and not on Laravel and Symfony, where `cbx:host:install` is that step; on Laravel
`php artisan migrate` runs it at its end). A host that applies them in a step of its own says so before the component starts:

```php
\Rovexo\CbxCore\Framework\Runtime::applyUpdatesAtBoot(false);
```

The constant `CB_SUPPRESS_AUTO_UPDATES` still does the same. Such a host asks once a request, after the start,
whether the database is up to date. It is one statement, and only then CBX keeps in its cache which tables are there:

```php
\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Updates\Updates::class)->confirmUpToDate();
```

## 11. The current request in a service

A service class is made once and kept. A request it got in its constructor would be the request of
the moment it was made: wrong inside a task the kernel runs with a request of its own (`dispatch()`,
§7), and wrong in the next request of the same process. A service that reads the request therefore
takes `CurrentRequest` and asks when it needs it:

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Stock;

use Rovexo\CbxCore\Framework\Http\CurrentRequest;

class StockFilters
{
    public function __construct(protected CurrentRequest $currentRequest)
    {
    }

    public function getWarehouse(): string
    {
        return $this->currentRequest->get()->getKeyword('warehouse');
    }
}
```

`get()` gives the request the kernel is running a task for, and the outer one again when that task has
ended. The same goes for the session: take `Rovexo\CbxCore\Framework\Session\Session` by the
constructor in place of calling `KSession`. Old-style code keeps using `KRequest` and `KSession`.

## 12. The next request in the same process

On a web server every request is a process of its own, and what a class remembers ends with it. A queue
worker, an application server that keeps PHP running, a test or a console command that answers several
requests does not end in between: without help, the second visitor would get the first one's language,
price list or sign-in. For such a host there is one call, after each response was sent:

```php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Kernel;

$kernel = Cbx::get(Kernel::class);

foreach ($requests as $request) {
    Cbx::container()->set(Request::class, $request);
    $response = $kernel->handle($request);
    // ... send the response ...
    $kernel->forgetRequest();
}
```

A normal page request never calls it and pays nothing for it.

**What `forgetRequest()` does**, in this order:

1. It ends the request: the work that waits for the end of the request runs (§9).
2. It stores and closes the session.
3. It empties the copies of stored data (records, cache entries, assignments).
4. It asks every object that said it keeps something of the request to let go (`RequestBound`, below),
   fires the event `onConfigboxForgetRequest`, and sets the static properties of the classes from before
   the namespaces back to the values they are declared with.
5. It drops every service the container made. The next request gets new ones.

It refuses to run inside a task (a `LogicException`): a task still needs its request.

**Your own code takes part like this:**

| What you have | What to do |
|---|---|
| A service class (`CbxCustom\...`, made by the container) | Nothing. It is dropped and made anew for the next request, with whatever it remembered. |
| An old-style class of yours with static properties | Name it once, with the properties that must stay: `Cbx::get(RequestMemory::class)->addStaticClass('MyStockHelper', array('tables'));` Every other static property goes back to its declared value. |
| A service that must stay for the whole process (an open connection to another system) | Implement `Rovexo\CbxCore\Framework\ProcessScoped` (it has no methods). If it also keeps something of the request, implement `RequestBound` and register it, as below. |
| An object the container did not make | Implement `RequestBound` and call `Cbx::get(RequestMemory::class)->add($this)`. It is held weakly: when nothing else uses the object any more, it is gone from the list. |
| Anything else (a file handle, a library with state of its own) | Observe `onConfigboxForgetRequest`. |

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Stock;

use Rovexo\CbxCore\Framework\ProcessScoped;
use Rovexo\CbxCore\Framework\RequestBound;
use Rovexo\CbxCore\Framework\RequestMemory;

class StockQuotes implements ProcessScoped, RequestBound
{
    protected ?string $priceList = null;

    public function __construct(RequestMemory $requestMemory)
    {
        // The connection to the stock system stays; the visitor's price list must not
        $requestMemory->add($this);
    }

    public function forgetRequest(): void
    {
        $this->priceList = null;
    }
}
```

A class that is `ProcessScoped` must take only `ProcessScoped` services in its constructor (the kernel,
`RequestMemory`, your own): any other service it took would be the first request's for ever. To read
the request or the session from it, take `CurrentRequest` (§11) or ask `Cbx::get()` when you need them.

**The event.** `onConfigboxForgetRequest` has no arguments. It is fired before the old classes are set
back, so an observer still sees what the request left. An observer that throws is logged, and the rest
is still forgotten.

**What a host hands to the container.** An object given with `Cbx::container()->set()` is dropped with
the other services, unless its class is `ProcessScoped`. What was named with `bind()` or `factory()`
stays named. So a host names its implementations once (`bind()`), keeps its own long-lived objects
`ProcessScoped`, and sets the request anew for each request.

**Between two pieces of work inside one request** (the tool calls of an MCP request, the rows of an
import) the request must stay, only the copies of stored data are stale:

```php
Cbx::get(Kernel::class)->forgetReadData();
```

**What is on the list.** The component's own old-style classes are listed in `compat/request-memory.php`,
a generated file: every static property is set back, except those named there as belonging to the
process (tables of names, the platform, the autoloader's class map). A copy of such a class in
`system_overrides/` is covered by the same entry, with every static property it adds. Variables declared
`static` **inside a function** cannot be reached from outside: do not keep anything of the request in
one.

**Replacing it.** `RequestMemory` is a [service class](com_configbox_service_classes.md):

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Framework;

class RequestMemory extends \Rovexo\CbxCore\Framework\RequestMemory
{
    public function __construct()
    {
        parent::__construct();

        $this->addStaticClass('MyStockHelper', ['tables']);
    }
}
```

Its methods: `add()`, `addStaticClass()`, `forget()`, `getList()`, and the protected `getListFile()`,
`callStatic()`, `resetStaticProperties()`, `fireEvent()` and `attempt()`.

## 13. The request guard and the form token

A task that changes something must not run because a link, an image tag or a page of another website
made a signed-in visitor's browser ask for it (cross-site request forgery). Before a task runs, the
controller asks for its **guard**, and the **request guard** decides whether the request meets it.

| Guard | The request must be | Used for |
|---|---|---|
| `KenedoController::GUARD_NONE` | anything | Tasks that show or read. Callbacks that prove their caller themselves (API keys, a payment provider's signature). |
| `GUARD_FORM` | a POST that carries the session's form token | The default for every task that changes something. |
| `GUARD_API` | a POST with the token, or a POST that no browser sent from another site | The runtime API: its clients keep a cookie jar and have no page to take a token from. |
| `GUARD_LINK` | any method, but not from another site | A few low-harm tasks that pages reach with a plain link. |

**Which guard a task has** is the controller's answer: what `getTaskGuards()` declares; else `GUARD_FORM`
for a generic record task that writes (`store`, `apply`, `storeAndNew`, `save`, `delete`, `remove`, `copy`,
`publish`, `unpublish`, `storeOrdering` and their `ajax…` forms); else `GUARD_FORM` for a task whose name
**starts with a verb that changes something**; else `GUARD_NONE`. The first word of the name counts
(`updateQuote` and `update_quote` are `update`; a leading `ajax` is left out), and these are the verbs
(`KenedoController::STATE_CHANGING_VERBS`, 82 of them):

```
accept activate add amend apply approve archive assign attach backfill bind bulk capture change checkout
clear confirm continue copy create deactivate decide decline delete detach disable dismiss duplicate enable
finish fix import invite issue lift link logout mark merge move pause place process publish purge put
reactivate rebuild register reject release remove rename reorder replace request resend reset restore resume
revoke run save seed select send set split start store submit suspend switch sync test toggle turn unlink
unpublish update upload withdraw
```

Ask a controller: `KenedoController::getController('ConfigboxControllerStockinfo')->getRequestGuard('reserve')`
(`''` is `GUARD_NONE`, `'form'` is `GUARD_FORM`).

**This holds for a store's own controllers too.** A task named `updateQuote` that a CRM's webhook posts,
`revoke` of an OAuth endpoint, or `runExport` that a scheduler opens by its address answers 403 or 405 until
the controller declares it. A store whose controllers were written for CBX 3, or for CBX 4 before about
update 3.8.265, has to look at them once. The upgrade recipe, with the way to list a folder's guarded tasks and their
callers: [r-task-guard](cbx_upgrade_to_services.md#r-task-guard).

Your own controller:

```php
class ConfigboxControllerStockinfo extends KenedoController {

	protected function getTaskGuards() {
		return array(
			'reserve' => self::GUARD_FORM,	// changes something, and its name does not say so
			'quote'   => self::GUARD_API,	// your app calls it with a cookie jar
		);
	}

}
```

**The form token** is a random text per visitor session. A form carries it as a hidden field, a script
sends it as a header:

```php
<form method="post" action="<?php echo $this->formAction;?>">
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
	...
</form>
```

`configbox/server` sends the header `X-CB-Form-Token` with every request it makes, and puts the field
into the page's POST forms. In your own script, read the token from a form of the page
(`input[name=cb_form_token]`) and send it in that header.

| | |
|---|---|
| Field | `cb_form_token` (`FormTokens::FIELD_NAME`), read from the posted values. Not from the address: a request with `cb_form_token` in its query string has no field at all (the header still counts) |
| Header | `X-CB-Form-Token` (`FormTokens::HEADER_NAME`) |
| Session | key `cb_form_token`, made the first time a page asks for it |
| On a page a cache gives to other visitors | no field is printed (`Urls::isPageSharedByCache()`); the script arms the forms |

**What a refused request gets.**

| The request | A script or an API client gets | A browser that asked for a page gets |
|---|---|---|
| is not a POST (`GUARD_FORM`, `GUARD_API`) | `405`, header `Allow: POST`, problem code `METHOD_NOT_ALLOWED` | a message on the page it came from (the start page when that is unknown or another site) |
| has no valid token | `403`, problem code `FORM_TOKEN_INVALID`, with the session's token in `meta.formToken` so that a script can try once more | the same message, back on the form |
| comes from another site (`GUARD_LINK`) | `403`, problem code `CROSS_SITE_REQUEST` | a message on the start page |

A script gets the JSON alone, with its status and type, whatever output mode its address asks for.

Every refusal is written to the log `authorization` (the file `configbox_authorization.log` in the folder
`configbox/` of the host's log folder), one line each:
`Refused ConfigboxControllerMyCrm::updateQuote (guard "form"): method GET, site -, referer -`. After an
update, that file is the list of what still calls a guarded task the wrong way. Nothing overrides the method: neither a `_method`
parameter nor an `X-HTTP-Method-Override` header makes a GET count as a POST.

**Where the guard is not asked:** on the console (§10), and for a task that another request runs inside
itself (`ConfigboxCliHelper::runTask()`: the MCP tools, the advisor's cart changes). That request was
checked already.

**Both decide from the request that is being answered** (§11), not from `$_SERVER` or `$_POST`. On
Joomla, WordPress and Magento that is PHP's own request, so nothing changes. A host that hands the kernel
a `Request` of its own (§7) fills its server values as PHP names them: `REQUEST_METHOD`, `HTTP_HOST`, and
each header as `HTTP_` plus its name in capitals with `_` for `-` (`HTTP_X_CB_FORM_TOKEN`, `HTTP_ORIGIN`,
`HTTP_REFERER`, `HTTP_SEC_FETCH_SITE`, `HTTP_SEC_FETCH_MODE`, `HTTP_X_REQUESTED_WITH`, `HTTP_ACCEPT`).

### The ways to step in

| You want to | Do this |
|---|---|
| Give one task of your controller another guard | `getTaskGuards()`, as above. |
| Decide for one controller | Override `guardAllowsRequest($guard)` or `refuseUnguardedRequest($task, $guard)` in your controller (both `protected`). |
| Refuse more, anywhere | Observe `onConfigboxBeforeTask` (§6) and throw a `TaskEnded` with your answer. It runs before the guard. |
| Change the rule everywhere | A class `CbxCustom\Framework\Security\RequestGuard`, below. |
| Change the token (how long it counts, the field's markup) | A class `CbxCustom\Framework\Security\FormTokens`, below. |

There is no event that lets a request through: what loosens the guard has to be a class with a name, in
one place, where the next developer finds it.

**A request guard of your own.** The store's checkout runs under a host name of its own. A browser calls
its requests "same-site", which CBX takes for another site (a sibling subdomain may be somebody else's):

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Framework\Security;

class RequestGuard extends \Rovexo\CbxCore\Framework\Security\RequestGuard
{
    public function comesFromAnotherSite(): bool
    {
        if ($this->currentRequest->get()->getServer('HTTP_ORIGIN') === 'https://checkout.example.com') {
            return false;
        }

        return parent::comesFromAnotherSite();
    }
}
```

Save it as `src/Framework/Security/RequestGuard.php` in the customization folder. The old names
(`KenedoController::requestIsPost()`, `requestComesFromAnotherSite()`, `guardAllowsRequest()`,
`ConfigboxApiResponse::isPlainFormPost()`) answer with your class too.

| Method | Says |
|---|---|
| `allows(string $guard): bool` | Whether the request meets the guard. A guard the class does not know is held to `GUARD_FORM`. |
| `isAskedFor(string $guard): bool` | Whether the guard is checked at all: not on the console, not inside another request. |
| `isPost(): bool` | Whether the request is a POST. |
| `comesFromAnotherSite(): bool` | Whether a browser says a page of another site started the request (`Sec-Fetch-Site`, else `Origin`, else `Referer`, against the `Host` header). A request with none of them is not a browser's. |
| `isPageLoad(): bool`, `isPlainFormPost(): bool` | Whether a browser asked for a page (and posted a form without a script): decides how a refusal is said. |
| `getReferer(): string`, `describeRequest(): string` | The page the request names as its origin, and the line for the log. |
| protected `carriesTheFormToken()`, `runsInsideAnotherRequest()`, `isBlank()`, `getServerOr()` | The token check as the guard asks it, the count of requests inside requests, and two helpers for reading headers. |

Your class is security code. Keep to refusing more, or to naming exactly what else is your site. Never
answer `true` in `allows()` for a request without the token because of something the request itself
says (a header, a parameter): the other site writes those.

**Form tokens of your own.** A form is good for two hours:

```php
<?php

declare(strict_types=1);

namespace CbxCustom\Framework\Security;

class FormTokens extends \Rovexo\CbxCore\Framework\Security\FormTokens
{
    public function requestHasValidToken(): bool
    {
        $made = $this->session->get('cb_form_token_made', 0);

        return parent::requestHasValidToken() && \is_int($made) && $made > \time() - 7200;
    }

    protected function makeToken(): string
    {
        $this->session->set('cb_form_token_made', \time());

        return parent::makeToken();
    }
}
```

Its methods: `getToken()`, `getHiddenField()`, `requestHasValidToken()`, `getRefusalMessage()` (the text
`FORM_TOKEN_INVALID`, which `overrides.ini` can change), and the protected `getSessionToken()`,
`getSentTokens()` and `makeToken()`. `ConfigboxFormTokenHelper` forwards to them, and the request guard
asks the same object.

A `system_overrides/` copy of `ConfigboxFormTokenHelper` from before 4.2 keeps working: its methods
stand in for the service's, also for the request guard.
