<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework;

use Closure;
use ConfigboxApiResponse;
use Exception;
use KenedoController;
use KenedoNotFoundException;
use KenedoObserver;
use KenedoPlatform;
use KenedoView;
use KLog;
use KSession;
use LogicException;
use Rovexo\CbxCore\Catalog\Assignments\AssignmentMemory;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Framework\Http\CapturedResponse;
use Rovexo\CbxCore\Framework\Http\JsonResponse;
use Rovexo\CbxCore\Framework\Http\Legacy\PlatformDelivery;
use Rovexo\CbxCore\Framework\Http\PendingResponse;
use Rovexo\CbxCore\Framework\Http\RedirectResponse;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Http\Response;
use Rovexo\CbxCore\Framework\Http\Responses;
use Rovexo\CbxCore\Framework\Http\TaskEnded;
use Rovexo\CbxCore\Framework\Session\Session;
use Throwable;

/**
 * The one dispatch: takes a request, finds the controller and the task it names, runs the task and gives
 * back its response.
 *
 *     $response = Cbx::get(Kernel::class)->handle($request);
 *
 * The component's entry file does that and hands the response to the host platform
 * (Http\Legacy\PlatformDelivery). A host with responses of its own (a Laravel controller) turns the
 * response into one of its own. Nothing is echoed, no header is sent and the process is not ended by
 * the kernel itself; see "What it cannot catch" below for tasks that still do so themselves.
 *
 * WHAT A TASK MAY DO
 *
 * - Return a Response: that is the answer.
 * - Echo and return nothing, as every task did before: what it echoed becomes the body of a
 *   CapturedResponse, byte for byte, with the status and the content type it named through
 *   ConfigboxApiResponse::send() or sendJsonResponse(). A redirect it asked for with setRedirect()
 *   becomes a RedirectResponse.
 * - Throw a TaskEnded (or anything it calls does: a view, a model, a helper): the response in it is
 *   the answer.
 * - Fail with any other exception. A request that asked for data (output mode `view_only`) gets the
 *   failure as problem details with the right status (handle()); for a page the exception is thrown
 *   on, to the host's error page.
 *
 * WHICH REQUEST THE TASK SEES
 *
 * The one handed in: it is the container's request (`Cbx::get(Request::class)`, and so what `KRequest`
 * reads) while the task runs, and the one from before is put back afterwards. A task can run another
 * task with a request of its own: `dispatch($request->duplicate(query: [...]))`. A service that was made
 * before and took the request in its constructor keeps the one it has.
 *
 * A TASK INSIDE A TASK
 *
 * A task that runs another controller's task itself (`$other->execute()`: the sales partner portal, the
 * customer account) gets that task's answer the old way, as output in its own page, also when the other
 * task returns a response. A task that wants the other one to have a request of its own asks the kernel:
 * `dispatch($request->duplicate([...]))`.
 *
 * A TASK THAT ENDS THE REQUEST
 *
 * Most tasks redirect with `$this->redirect()` after they stored, and some end the request after a
 * download or a page of their own (`finishResponse()`, the platform's endRequest()). On the hosts of
 * today the platform class ends the process there, and the kernel never hears of it. With the switch
 * "tasks end by exception" the platform class asks the kernel first (endTaskWithRedirect(),
 * endTaskWithOutput()), and the kernel ends the task with a TaskEnded: the task's answer is then a
 * RedirectResponse, or a CapturedResponse that is complete (CapturedResponse::isComplete(): the output
 * alone, nothing of the host around it). The host's hand-over (PlatformDelivery) then does what the
 * platform class did before, and a host that cannot end the process has a response to send.
 *
 * The switch is off unless a host says otherwise (endTasksByException()), or the system variable
 * `tasks_end_by_exception` is 1, which is how a test site switches it. catchesTaskEnds() is the one
 * place that is asked.
 *
 * A VIEW IN A PAGE OF THE HOST'S
 *
 * Joomla's modules, WordPress's shortcodes and Magento's blocks show a view of CBX inside a page that is not
 * CBX's. renderView() does that: the name of the view and its parameters in, a response with the HTML out. It
 * neither redirects nor ends the process, whatever the switch above says: a view that does either gives a
 * response that says so, and the host decides. renderInPage() is the same for more than one view.
 *
 * THE END OF A REQUEST
 *
 * Work that has to wait until the request is answered - storing the session, the mails of an order,
 * the host's search index, the day's licence check - is queued with atEndOfRequest() and runs at
 * terminate(), in the order it was queued (EndOfRequest). On the hosts of today nobody calls
 * terminate(): the first piece that is queued registers one PHP shutdown function, and the queue runs
 * when PHP ends the process, as each piece did with a shutdown function of its own before. A host that
 * serves more than one request per process calls terminate() after each response it has sent; the
 * shutdown function then finds nothing to do.
 *
 * THE NEXT REQUEST IN THE SAME PROCESS
 *
 * A host that answers more than one request per process (a queue worker, an application server, a test)
 * calls forgetRequest() between two of them. It ends the request if the host has not (terminate()), has
 * the session stored and closed, drops what the classes from before the namespaces and the objects that
 * said so still hold of the request (RequestMemory) and has the container forget its services, so that
 * the next request makes its own. The kernel itself stays (ProcessScoped), with the host's word about the
 * ends of tasks. Inside one request, between two pieces of work that must each read what is stored now
 * (the tool calls of the MCP server), forgetReadData() drops the copies of stored data only.
 *
 * WHAT IT CANNOT CATCH
 *
 * An `exit` that a task writes itself: the process ends there on every host, and PHP sends what was
 * echoed. The component's own tasks have none left (they call the platform's endRequest(), or return
 * a file), a store's task may. With the switch off, the same goes for the platform's endRequest() and
 * redirect(). What a task tells PHP directly (header(), http_response_code()) goes where it went
 * before; it is on the response only when the task ended the request (see CapturedResponse). A task
 * that closes the output buffers to stream a file is left alone: the response then says so
 * (CapturedResponse::wasStreamed()) and nothing is added to what was sent.
 *
 * A store replaces this class with `CbxCustom\Framework\Kernel` in `<customization>/src/Framework/`.
 */
class Kernel implements ProcessScoped
{
    /** The system variable that switches "tasks end by exception" on: 1 for on */
    public const SWITCH_VARIABLE = 'tasks_end_by_exception';

    /** @var list<PendingResponse> One per task that runs now, the innermost last */
    protected array $pending = [];

    /** What the host said about the switch; null when it said nothing and the system variable decides */
    protected ?bool $endsTasksByException = null;

    /** What the system variable says about the switch, once it was read for this request */
    protected ?bool $switchVariable = null;

    /** Whether PHP was asked to end the request when the process ends (terminateAtShutdown()) */
    protected bool $terminatesAtShutdown = false;

    public function __construct(protected Responses $responses, protected EndOfRequest $endOfRequest)
    {
    }

    /**
     * Says whether the ends of a task are made by exception. A host that can never end the process (a
     * Laravel application, a test) says true once, before its first handle(). Null leaves it to the
     * system variable again.
     */
    public function endTasksByException(?bool $on = true): void
    {
        $this->endsTasksByException = $on;
    }

    /**
     * The switch "tasks end by exception": what the host said (endTasksByException()), or else the
     * system variable `tasks_end_by_exception`, read once per request. The variable has three states:
     * `1` is on, `0` is off, and no row or any other value leaves it to the component's default
     * (isSwitchedOnByDefault()). So a store that needs the old ends says `0` and keeps them when the
     * default changes.
     */
    public function endsTasksByException(): bool
    {
        if ($this->endsTasksByException !== null) {
            return $this->endsTasksByException;
        }

        if ($this->switchVariable === null) {
            try {
                // Asked of the container when the question first comes up, which is at the end of a task: a request
                // that ends no task never reads it
                $value = Cbx::get(SystemVariables::class)->get(self::SWITCH_VARIABLE);
                $this->switchVariable = match ($value) {
                    '1' => true,
                    '0' => false,
                    default => $this->isSwitchedOnByDefault(),
                };
            } catch (Throwable) {
                // No table to read yet (an installation that is half-way): as it always was
                $this->switchVariable = false;
            }
        }

        return $this->switchVariable;
    }

    /**
     * What the switch is where neither the host nor the system variable says anything: what the platform
     * class says (endsTasksByExceptionByDefault(), an optional method; Joomla's says yes). A platform
     * without the method, or with another answer than TRUE, is off: a redirect or an end of the request
     * inside a task ends the process there, as it always did.
     */
    protected function isSwitchedOnByDefault(): bool
    {
        $platform = KenedoPlatform::p();

        return \method_exists($platform, 'endsTasksByExceptionByDefault') && $platform->endsTasksByExceptionByDefault() === true;
    }

    /**
     * The one place that is asked "may I end the process, or does the kernel take the end of the task?":
     * true when the switch is on and a task runs through the kernel, and always in a page of the host's
     * (renderInPage()), which CBX must not end. The platform classes ask it through endTaskWithRedirect()
     * and endTaskWithOutput(), a controller before it redirects.
     */
    public function catchesTaskEnds(): bool
    {
        foreach ($this->pending as $pending) {
            if ($pending->isInPage()) {
                return true;
            }
        }

        return $this->pending !== [] && $this->endsTasksByException();
    }

    /**
     * Queues work for the end of the request: it runs at terminate(), after the pieces that were queued
     * before it. On a host that does not end the request itself that is when PHP ends the process.
     *
     *     Cbx::get(Kernel::class)->atEndOfRequest(fn () => $this->sendReport(), 'report');
     *
     * @param callable $work Takes no arguments. It should catch what it can go on from; what it throws is
     *                       logged, and the pieces after it still run.
     * @param string|null $name What the piece is, for the log - and its identity: while a piece of that
     *                          name waits, asking again queues nothing. Null queues it every time.
     * @param bool $last Whether it runs after everything that is not `last`: work that sends the response
     *                   off first and then takes its time
     * @see EndOfRequest
     */
    public function atEndOfRequest(callable $work, ?string $name = null, bool $last = false): void
    {
        $this->endOfRequest->add($work, $name, $last);

        // Where no host ends the request, the end of the process does
        if (!$this->terminatesAtShutdown) {
            $this->terminatesAtShutdown = true;
            $this->runAtShutdown(false);
        }
    }

    /**
     * Ends the request: runs the work that waits for it (atEndOfRequest()), each piece once, and forgets
     * what the kernel kept for this request. For a host that serves another request in the same process,
     * after it has sent its response; calling it again, or the process ending afterwards, finds nothing
     * left to do. The hosts whose process ends with the request need not call it.
     */
    public function terminate(): void
    {
        $this->endOfRequest->run();

        // No task runs any more, and the next request reads the switch for itself
        $this->pending = [];
        $this->switchVariable = null;
    }

    /**
     * Lets go of the request that was answered, so that the next request in this process finds nothing of
     * it: who the visitor was, their language, the messages for them, what was read for them. The one call
     * a host makes between two requests, after it has sent the response:
     *
     *     $response = $kernel->handle($request);
     *     // ... the host sends the response ...
     *     $kernel->forgetRequest();
     *
     * In this order:
     *
     * 1. the work that waits for the end of the request runs, if the host has not called terminate() itself;
     * 2. the session of the request is stored and closed (Session::close());
     * 3. the copies of stored data are dropped (as forgetReadData() does);
     * 4. what objects that said so and the classes from before the namespaces hold of the request is
     *    dropped (RequestMemory::forget(): the list of those classes, how a store's own class takes part);
     * 5. the container forgets every service it made, the request among them. The next `get()` makes a
     *    new one. Services of the process stay (ProcessScoped): this kernel with what the host told it
     *    (endTasksByException()), the queue for the end of the request, the factory of responses.
     *
     * What a host put into the container with `set()` is a made service like the others and is gone
     * afterwards; what it named with `bind()` or `factory()` is made again. The host hands in the next
     * request as it did the first one.
     *
     * Costs nothing in a process that answers one request: nobody calls it there.
     *
     * @throws LogicException Inside a task: the request is not over. Use forgetReadData() there.
     */
    public function forgetRequest(): void
    {
        if ($this->pending !== []) {
            throw new LogicException('Kernel::forgetRequest() was called while a task runs. It is for the time between two requests; between two pieces of work in one request call forgetReadData().');
        }

        $this->terminate();

        $container = Cbx::container();
        $made = $container->getSharedReference();

        // Only what the request asked for: no session is made to be closed, no memory to be emptied
        $session = $made[Session::class] ?? null;
        $processMemory = $made[ProcessMemory::class] ?? null;
        $assignmentMemory = $made[AssignmentMemory::class] ?? null;

        if ($session instanceof Session) {
            $session->close();
        }

        // The services that keep copies of stored data are dropped below; these two calls reach what such a
        // service handed to somebody who keeps it, and the three old classes ProcessMemory knows
        if ($processMemory instanceof ProcessMemory) {
            $processMemory->forget();
        }

        if ($assignmentMemory instanceof AssignmentMemory) {
            $assignmentMemory->forget();
        }

        Cbx::get(RequestMemory::class)->forget();

        $container->forgetRequestServices();
    }

    /**
     * Drops the copies of stored data this process holds - records, texts, prices, cache entries, who
     * belongs to whom - so that what is asked next is read as it is stored now. What the request is (the
     * visitor, the language, who a tool call acts for) stays.
     *
     * For two pieces of work in one request that must not see each other's reads: a tool call of the MCP
     * server and the next one, a write and the check that follows it. Safe inside a task, at any moment;
     * it costs the reads that follow. Other processes are not touched (that is CachePurge::purge()).
     */
    public function forgetReadData(): void
    {
        Cbx::get(ProcessMemory::class)->forget();
        Cbx::get(AssignmentMemory::class)->forget();
    }

    /**
     * What PHP runs when the process ends: the end of the request on a host that has none of its own.
     *
     * The pieces that were queued as `last` (the licence check: it closes the response and then takes its
     * time) wait once more, for the shutdown functions of everybody else - the host's session above all.
     * A shutdown function that is registered while PHP shuts down runs after all that were there, which
     * is how those pieces did it when each registered itself.
     *
     * @param bool $withLast Whether this is that second turn
     * @internal Public because PHP calls it; a host calls terminate()
     */
    public function terminateAtShutdown(bool $withLast = false): void
    {
        if (!$withLast) {
            $this->endOfRequest->run(false);

            if ($this->endOfRequest->getWaiting() !== []) {
                $this->runAtShutdown(true);

                return;
            }
        }

        $this->terminate();

        // Work that is queued from here on - by a shutdown function of somebody else - asks PHP anew
        $this->terminatesAtShutdown = false;
    }

    /**
     * Asks PHP to call terminateAtShutdown() when the process ends.
     */
    protected function runAtShutdown(bool $withLast): void
    {
        \register_shutdown_function([$this, 'terminateAtShutdown'], $withLast);
    }

    /**
     * Answers a request: runs the task it names and gives back the response. A task that failed gives
     * problem details when the request asked for data; for a page the exception is thrown on.
     *
     * @throws Throwable What the task threw, for a request that is to be answered with a page
     */
    public function handle(Request $request): Response
    {
        return $this->withRequest($request, function () use ($request): Response {
            try {
                return $this->storeSessionBeforeRedirect($this->dispatchRequest($request, true));
            } catch (Exception $exception) {
                // As the entry file always did: an Exception is answered or thrown on, an Error is the host's
                $response = $this->getResponseForFailure($exception);

                if ($response === null) {
                    throw $exception;
                }

                return $this->storeSessionBeforeRedirect($response);
            }
        });
    }

    /**
     * A browser follows a redirect as soon as it has the headers, and they can leave before PHP has ended the process:
     * the next page would then read the session as it was before the task. So what the task put there is stored first.
     */
    protected function storeSessionBeforeRedirect(Response $response): Response
    {
        if ($response instanceof RedirectResponse) {
            $session = Cbx::container()->getSharedReference()[Session::class] ?? null;

            if ($session instanceof Session) {
                $session->store();
            } elseif (\class_exists(KSession::class, false)) {
                // Nobody asked for the service, but code that calls the old class may have used the session
                KSession::store();
            }
        }

        return $response;
    }

    /**
     * Runs the task a request names and gives back its response; what the task throws is thrown on.
     * For a task that is run inside another request (the console, the MCP server's tools), which takes
     * failures as exceptions.
     *
     * @throws Throwable
     */
    public function dispatch(Request $request): Response
    {
        return $this->withRequest($request, fn (): Response => $this->dispatchRequest($request, false));
    }

    /**
     * Finds the controller and the task a request names and runs the task.
     *
     * @param bool $forHost Whether the response is the answer to the host's own request (handle()): the host
     *                      is then told that the answer is the visitor's own. A task that is run inside
     *                      another request (dispatch()) tells the host nothing.
     * @throws Throwable
     */
    protected function dispatchRequest(Request $request, bool $forHost): Response
    {
        $task = $request->getKeyword('task', 'display');
        $controller = $this->findController($request);

        if ($controller === null) {
            // Neither a controller nor a view: nothing was asked of the component
            return $this->responses->none(200);
        }

        if ($forHost) {
            // ConfigBox pages show a cart, a configuration, prices of a customer group: they are the visitor's own
            KenedoPlatform::p()->markResponsePrivate();
        }

        $response = $this->runTask($request, $controller, $task);

        // Unless the task says that its answer is the same for everybody, it is the visitor's own
        return $response->isPublic() ? $response : $response->setPrivate($forHost);
    }

    /**
     * Shows a view in a page that belongs to the host: a module, a shortcode, a block.
     *
     *     $response = Cbx::get(Kernel::class)->renderView('productlist', ['list_id' => 3], fn ($view) => $view->setListId(3));
     *     echo $response->getBody();
     *
     * What the view needs in the page's head (styles, scripts, the import map, its init calls) it gives to the
     * host's Document while it is made, as in a page of CBX's own.
     *
     * @param string $view Any name KenedoView::getView() takes: 'productlist', 'ConfigboxViewProductlist', a class
     * @param array<string, mixed> $values Request values for this view only, `layout` for another template among them
     * @param (Closure(KenedoView): mixed)|null $prepare Gets the view before it is shown, to call its setters
     * @throws Throwable See renderInPage(); also when there is no such view
     * @see renderInPage() What the response can be
     */
    public function renderView(string $view, array $values = [], ?Closure $prepare = null): Response
    {
        // A view takes the layout from a request that is addressed to the component
        if (isset($values['layout'])) {
            $values += ['option' => 'com_configbox'];
        }

        return $this->renderInPage(static function () use ($view, $prepare): string {
            $made = KenedoView::getView($view);

            if ($prepare !== null) {
                $prepare($made);
            }

            return $made->getHtml();
        }, $values);
    }

    /**
     * Runs something that makes HTML for a page of the host's: a view with the assistant's panel after it, say.
     * It can be called several times on one page, inside itself, and beside or inside a task.
     *
     * The response is one of these, and always the visitor's own (isPrivate()) unless what ran returned one that is
     * public:
     *
     * - the HTML: getBody(). A status that the view named (410 for a product that is not sold any more) is on
     *   the response; whether the host's page takes it is the host's business;
     * - a RedirectResponse: the view wants the visitor to go elsewhere;
     * - a CapturedResponse with isComplete(): the view ended the request, its output is meant to go out alone;
     * - a status from 400 to 499 without a body: the view refused with an exception of that code
     *   (KenedoNotFoundException is a 404). Any other failure is thrown on.
     *
     * No event is fired for it, and the host is not told that the page is private: the host has the response.
     *
     * @param Closure(): (string|Response|null) $render Echoes the HTML or returns it, or returns a response
     * @param array<string, mixed> $values Request values that count while it runs. Afterwards the request is as it
     *                                     was, also what the view itself wrote into it.
     * @throws Throwable What the view threw, when it is a fault and no refusal
     */
    public function renderInPage(Closure $render, array $values = []): Response
    {
        $request = Cbx::get(Request::class);
        $snapshot = $request->getSnapshot();
        $level = \ob_get_level();

        $pending = new PendingResponse();
        $pending->setInPage(true);
        $pending->setBufferLevel($level);
        // A controller that the view runs is a part of the page, not the task that answers
        $pending->startTask();

        $this->pending[] = $pending;
        \ob_start();

        try {
            foreach ($values as $name => $value) {
                $request->set($name, $value);
            }

            $returned = $render();
            $response = $pending->getEnd();

            if ($response !== null) {
                KLog::log('A view in a page of the host\'s was ended with a response (status ' . $response->getStatus() . '), but a catch block took the TaskEnded and the view went on. The response is given as it was. Add "catch (TaskEnded $ended) { throw $ended; }" in front of the block that catches Throwable or Error.', 'warning');
            } else {
                $output = $this->collectOutput($level);
                $response = ($returned instanceof Response)
                    ? $returned
                    : $this->responses->captured($output . $returned, $pending)->setStreamed($output === null);
            }
        } catch (TaskEnded $ended) {
            $response = $pending->getEnd() ?? $ended->getResponse();
        } catch (Throwable $failure) {
            $response = $pending->getEnd() ?? $this->getResponseForRefusal($failure);

            if ($response === null) {
                throw $failure;
            }
        } finally {
            // Nothing is left here of a view that was shown to its end
            $this->discardOutput($pending->getEndLevel() ?? $level);
            \array_pop($this->pending);
            $request->restoreSnapshot($snapshot);
        }

        return $response->isPublic() ? $response : $response->setPrivate(true);
    }

    /**
     * The answer of a view that refused: its status. The message is not for the page, so it goes into the log; that
     * something does not exist is no news there.
     *
     * @return Response|null Null for a failure that is no refusal
     */
    protected function getResponseForRefusal(Throwable $failure): ?Response
    {
        // Something that does not exist is a 404 whatever code it carries, as KenedoNotFoundException is on a page
        $status = ($failure instanceof KenedoNotFoundException) ? 404 : $failure->getCode();

        if (!$failure instanceof Exception || !\is_int($status) || $status < 400 || $status > 499) {
            return null;
        }

        if ($status !== 404) {
            KLog::log('A view in a page of the host\'s was refused with the status ' . $status . ': ' . $failure->getMessage(), 'warning');
        }

        return $this->responses->none($status);
    }

    /**
     * What the task that runs now has said about its answer so far. `ConfigboxApiResponse::send()` and a
     * platform class note the status and the headers here.
     *
     * @return PendingResponse|null Null when no task runs through the kernel
     */
    public function getPendingResponse(): ?PendingResponse
    {
        return $this->pending ? $this->pending[\count($this->pending) - 1] : null;
    }

    /**
     * Ends the task that runs with a response, from anywhere below it: a view, a model, a helper.
     *
     * When the kernel runs the task, or shows the view in a page of the host's (renderView()), this throws
     * a TaskEnded and never comes back. When it does not (a host whose own dispatch still calls the
     * controller itself, a view that a module makes without the kernel), the response is given to the platform the old way - a redirect ends the process there
     * as it always did, anything else is echoed and the call comes back.
     *
     * @throws TaskEnded
     */
    public function endTask(Response $response): void
    {
        $pending = $this->getPendingResponse();

        if ($pending !== null) {
            // Noted before it is thrown: a block that catches everything cannot take the answer away
            $pending->setEnd($response);

            throw new TaskEnded($response);
        }

        Cbx::get(PlatformDelivery::class)->deliverAsOutput($response);
    }

    /**
     * For the platform's redirect(): when the kernel catches the ends of tasks (catchesTaskEnds()), the
     * task ends here with the redirect as its answer and this never comes back. Otherwise it does
     * nothing, and the platform class redirects and ends the process as it always did.
     *
     * @throws TaskEnded
     */
    public function endTaskWithRedirect(string $url, int $status = 303): void
    {
        if ($this->catchesTaskEnds()) {
            $this->endTask($this->responses->redirect($url, $status));
        }
    }

    /**
     * For the platform's endRequest(): when the kernel catches the ends of tasks (catchesTaskEnds()),
     * the task ends here, and what it has echoed is its whole answer (CapturedResponse::isComplete()).
     * This never comes back then. Otherwise it does nothing, and the platform class ends the process as
     * it always did.
     *
     * @throws TaskEnded
     */
    public function endTaskWithOutput(): void
    {
        $pending = $this->getPendingResponse();

        if ($pending === null || !$this->catchesTaskEnds()) {
            return;
        }

        $level = $pending->getBufferLevel() ?? \ob_get_level();
        $depth = \ob_get_level();

        // Everything the task echoed, as the end of the process would have sent it: the buffers it left open included
        $output = $this->collectOutput($level);

        // Code on the way up closes the buffers it opened, and a block that takes the TaskEnded may echo: both go
        // into buffers that are dropped. Below the kernel's own level (the task closed the host's buffers to send
        // its output itself) one buffer is opened for that.
        $endLevel = \min($depth, $level);

        while (\ob_get_level() < \max($depth, $endLevel + 1)) {
            \ob_start();
        }

        $response = $this->getResponseForEndedRequest($output, $pending);
        $pending->setEnd($response, $endLevel);

        throw new TaskEnded($response);
    }

    /**
     * The answer of a task that ended the request after its output.
     *
     * @param string|null $output What the task echoed; null when it had closed the kernel's buffer and sent its output itself
     */
    protected function getResponseForEndedRequest(?string $output, PendingResponse $pending): CapturedResponse
    {
        $response = $this->responses->captured($output ?? '', $pending)->setStreamed($output === null)->setComplete(true);

        // What the task told PHP directly is part of an answer that goes out alone. What it told the component wins.
        $head = $this->getHeadOfPhp();

        if ($pending->getStatus() === null && $head['status'] !== null) {
            $response->setStatus($head['status']);
        }

        foreach ($head['headers'] as $name => $value) {
            if ($response->getHeader($name) === null) {
                $response->setHeader($name, $value);
            }
        }

        return $response;
    }

    /**
     * The status and the headers PHP holds for the answer (http_response_code(), headers_list()),
     * without the cookies, which are the host's. On the command line there are none.
     *
     * @return array{status: int|null, headers: array<string, string>}
     */
    protected function getHeadOfPhp(): array
    {
        $status = \http_response_code();
        $headers = [];

        foreach (\headers_list() as $line) {
            $parts = \explode(':', $line, 2);
            $name = \trim($parts[0]);

            if (\count($parts) === 2 && !\in_array(\strtolower($name), ['set-cookie', 'x-powered-by'], true)) {
                $headers[$name] = \trim($parts[1]);
            }
        }

        return ['status' => \is_int($status) ? $status : null, 'headers' => $headers];
    }

    /**
     * @return KenedoController|null Null when the request names neither a controller nor a view
     * @throws Exception With the code 404 when there is no such controller or view
     */
    protected function findController(Request $request): ?KenedoController
    {
        $component = $request->getKeyword('option', 'com_configbox');
        $controllerName = $request->getKeyword('controller', '');
        $viewName = $request->getKeyword('view', '');

        if (!$controllerName && !$viewName) {
            return null;
        }

        $className = KenedoController::getControllerClass($component, $controllerName, $viewName);

        if (!KenedoController::controllerExists($className)) {
            // The name only: no address, no country, no request data - a probe for a missing controller
            // is noise, and what the visitor sent is personal data the log has no use for.
            if ($controllerName) {
                KLog::log('Controller "' . $controllerName . '" requested, but does not exist.', 'warning');

                throw new Exception('The requested controller does not exist.', 404);
            }

            KLog::log('View "' . $viewName . '" requested, but does not exist.', 'warning');

            throw new Exception('The requested view does not exist.', 404);
        }

        return KenedoController::getController($className);
    }

    /**
     * Runs one task and makes its response: the one it returned or threw, or what it echoed.
     *
     * @throws Throwable
     */
    protected function runTask(Request $request, KenedoController $controller, string $task): Response
    {
        $pending = new PendingResponse();
        $this->pending[] = $pending;

        // Only the buffers opened from here on are ours: the host runs its own around the component
        $level = \ob_get_level();
        $pending->setBufferLevel($level);
        \ob_start();

        try {
            // An observer may answer in the task's place by throwing a TaskEnded
            $this->fireEvent('onConfigboxBeforeTask', [$request, $controller, $task]);

            $returned = $controller->execute($task);

            if ($pending->getEnd() !== null) {
                // The task was ended with a response, and a block that catches everything took the TaskEnded: the
                // task went on where the process used to end. The answer stays the one it was ended with.
                KLog::log('Task "' . $task . '" of ' . \get_class($controller) . ' was ended with a response (status ' . $pending->getEnd()->getStatus() . '), but a catch block took the TaskEnded and the task went on. The response is sent as it was. Add "catch (TaskEnded $ended) { throw $ended; }" in front of the block that catches Throwable or Error.', 'warning');

                throw new TaskEnded($pending->getEnd());
            }

            $output = $this->collectOutput($level);

            // A task that passes another controller's task on (execute() of the other) returns nothing itself
            $response = ($returned instanceof Response) ? $returned : $pending->getResponse();
        } catch (TaskEnded $ended) {
            $this->discardOutput($pending->getEndLevel() ?? $level);
            $output = '';
            // The response that was noted when the task was ended is the one: a block on the way may have thrown another
            $response = $pending->getEnd() ?? $ended->getResponse();
        } catch (Throwable $failure) {
            if ($pending->getEnd() !== null) {
                // As above, and the block that took the TaskEnded made a failure of it
                KLog::log('Task "' . $task . '" of ' . \get_class($controller) . ' was ended with a response (status ' . $pending->getEnd()->getStatus() . '), but a catch block took the TaskEnded and threw ' . \get_class($failure) . ' ("' . $failure->getMessage() . '") in its place. The response is sent as it was. Add "catch (TaskEnded $ended) { throw $ended; }" in front of the block that catches Throwable or Error.', 'warning');
                $this->discardOutput($pending->getEndLevel() ?? $level);
                $output = '';
                $response = $pending->getEnd();
            } else {
                // A page that died half-made must not be printed in front of what answers the failure
                $this->discardOutput($level);
                $controller->takeRedirect();

                throw $failure;
            }
        } finally {
            \array_pop($this->pending);
        }

        // Taken away from the controller: it is kept for the process, and the next task starts without it
        $redirect = $controller->takeRedirect();

        if ($response === null) {
            $response = $this->getResponseForOutput($output, $redirect, $pending);
        } elseif ($output !== null && $output !== '') {
            KLog::log('Task "' . $task . '" of ' . \get_class($controller) . ' returned a response and echoed as well. What it echoed is not sent: ' . \substr($output, 0, 200), 'warning');
        }

        $this->checkOutputMode($response, $controller, $task);

        return $this->getObservedResponse($response, $request, $controller, $task);
    }

    /**
     * Shows the response to the observers of onConfigboxAfterTask, which may change it or put another in
     * its place.
     *
     * @throws Exception When an observer left something there that is no response
     */
    protected function getObservedResponse(Response $response, Request $request, KenedoController $controller, string $task): Response
    {
        $observed = $this->fireEvent('onConfigboxAfterTask', [&$response, $request, $controller, $task])[0] ?? null;

        if (!$observed instanceof Response) {
            throw new Exception('An observer of onConfigboxAfterTask left something in the place of the response that is none.');
        }

        return $observed;
    }

    /**
     * @param array<int, mixed> $parameters What the observers get; one handed in by reference is theirs to change
     * @return array<int, mixed> The parameters as the observers left them
     */
    protected function fireEvent(string $name, array $parameters): array
    {
        KenedoObserver::triggerEvent($name, $parameters);

        return $parameters;
    }

    /**
     * The response of a task that returned none: the redirect it asked for with setRedirect(), or what
     * it echoed.
     *
     * @param string|null $output What the task echoed; null when it closed the kernel's buffer and sent its output itself
     * @param array{url: string, message: string, messageType: string}|null $redirect
     */
    protected function getResponseForOutput(?string $output, ?array $redirect, PendingResponse $pending): Response
    {
        if ($redirect !== null) {
            // What was echoed besides stays the body: the host does not show it, a caller that reads the output gets it
            return $this->responses
                ->redirect($redirect['url'], 303, $redirect['message'], $redirect['messageType'])
                ->setBody($output ?? '');
        }

        return $this->responses->captured($output ?? '', $pending)->setStreamed($output === null);
    }

    /**
     * What the task echoed, taken out of the kernel's buffer.
     *
     * @param int $level The depth of the output buffers before the kernel opened its own
     * @return string|null Null when the task closed the kernel's buffer: its output is out already
     */
    protected function collectOutput(int $level): ?string
    {
        // Buffers the task opened and left open: what is in them is part of what it echoed
        while (\ob_get_level() > $level + 1) {
            \ob_end_flush();
        }

        if (\ob_get_level() <= $level) {
            return null;
        }

        $output = \ob_get_clean();

        return \is_string($output) ? $output : '';
    }

    protected function discardOutput(int $level): void
    {
        while (\ob_get_level() > $level) {
            \ob_end_clean();
        }
    }

    /**
     * JSON that is not asked for as data ends up inside the host's page, where the caller cannot parse
     * it. Said in the log, as sendJsonResponse() says it for a task that echoes.
     */
    protected function checkOutputMode(Response $response, KenedoController $controller, string $task): void
    {
        // Only JSON that was returned: a task that echoes JSON says it through sendJsonResponse()
        if (!$response instanceof JsonResponse) {
            return;
        }

        $outputMode = KenedoPlatform::p()->getOutputMode();

        if ($outputMode !== 'view_only') {
            KLog::log('Task "' . $task . '" of controller "' . KenedoController::getControllerNameFromClass(\get_class($controller)) . '" sent a JSON response, but the request is not in the "view_only" output mode (it is "' . $outputMode . '"). The host will wrap the JSON in a full page and the caller will fail to parse it. Add output_mode=view_only to the request URL.', 'warning');
        }
    }

    /**
     * The answer to a task that failed, for a request that asked for data: problem details
     * (application/problem+json) with the right status, in place of the host's HTML error page, which a
     * client cannot parse and cannot tell from a broken site. The API contract, §5.
     *
     * Only for the output mode `view_only`, which is what the /cbx-api/ endpoint and every XHR set. A
     * page request gets null: the exception is thrown on and the host shows its error page.
     *
     * @return Response|null Null for "throw it on"
     */
    protected function getResponseForFailure(Exception $exception): ?Response
    {
        // A page or record that does not exist is a normal 404, not a fault: an optional legal page the store has not
        // written, a record id that is gone, a view or controller name a visitor or a bot typed (a warning names it
        // already). No stack trace in the error log for it.
        $isPlainNotFound = ($exception instanceof KenedoNotFoundException)
            || ($exception->getCode() == '404' && (\strpos($exception->getMessage(), 'Task not found.') === 0
                || \in_array($exception->getMessage(), ['The requested view does not exist.', 'The requested controller does not exist.'], true)));

        $logIdentifier = $isPlainNotFound ? '' : KLog::logException($exception);

        if (KenedoPlatform::p()->getOutputMode() !== 'view_only') {
            return null;
        }

        $status = (int) $exception->getCode();

        // An exception carrying no HTTP-shaped code is a fault, not a refusal
        if ($status < 400 || $status > 599) {
            $status = 500;
        }

        $codes = [
            400 => 'BAD_REQUEST',
            401 => 'AUTHENTICATION_REQUIRED',
            403 => 'NOT_PERMITTED',
            404 => 'NOT_FOUND',
            409 => 'CONFLICT',
            422 => 'VALIDATION_FAILED',
        ];

        // 4xx messages are ours and safe to show. A 5xx message is whatever blew up - it can carry a
        // query, a path or a credential - so the caller gets the log identifier to quote instead.
        $detail = ($status < 500)
            ? $exception->getMessage()
            : 'The request could not be completed.' . ($logIdentifier ? ' Log identifier: ' . $logIdentifier : '');

        $problem = ConfigboxApiResponse::problem($status, $codes[$status] ?? 'INTERNAL_ERROR', $detail);

        return $this->responses->failure($problem->toJson(), $problem->getStatus());
    }

    /**
     * Runs something with a request as the container's request, and puts the one from before back.
     *
     * @template T
     * @param callable(): T $run
     * @return T
     */
    protected function withRequest(Request $request, callable $run): mixed
    {
        $container = Cbx::container();
        $before = $container->getSharedReference()[Request::class] ?? null;

        if ($before === $request) {
            return $run();
        }

        $container->set(Request::class, $request);

        try {
            return $run();
        } finally {
            if ($before instanceof Request) {
                $container->set(Request::class, $before);
            } else {
                // Nobody had asked for the request yet: the next one who does gets the default again
                $container->forget(Request::class);
            }
        }
    }
}
