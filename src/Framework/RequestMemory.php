<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework;

use KenedoObserver;
use KLog;
use ReflectionClass;
use ReflectionProperty;
use Throwable;
use WeakMap;

/**
 * What this process still holds of the request it has answered, outside the container's services, and the
 * one way to drop it. A host does not call it: it calls Kernel::forgetRequest(), which ends the request,
 * calls forget() here and has the container drop its services.
 *
 * THREE KINDS OF HOLDER
 *
 * 1. Objects that said so (RequestBound, add()): what a store or a host keeps in a place of its own.
 *    Held weakly, so an object nobody else holds any more just goes.
 * 2. The classes from before the namespaces. They keep what they know in static properties, about 340 of
 *    them, and PHP keeps those for the process. compat/request-memory.php lists the classes (written by
 *    build/request-memory.php, checked by a unit test): every static property a listed class declares is
 *    set back to the value it is declared with, except the few the list keeps because they belong to the
 *    process (the platform, the classes the start-up registered, tables). A class that has to do more than
 *    empty its properties is asked through a method first (the session stores itself and lets go of the
 *    visitor). A class that was never loaded holds nothing and is not loaded for this.
 * 3. A store's own classes of the old kind. A store names them (addStaticClass()), or lets go of what they
 *    keep in an observer of `onConfigboxForgetRequest`, which fires here before the classes of 2 are set
 *    back.
 *
 * WHY THIS IS NOT ProcessMemory. ProcessMemory drops copies of what is stored: records, texts, cache entries.
 * That is safe at any moment, in the middle of a task too, and it is all a second piece of work in the same
 * request needs (a tool call of the MCP server: Kernel::forgetReadData()). Who the visitor is, their language,
 * the messages for them, who a tool call acts for - that is the request itself. Dropping it in the middle of
 * a task would take the task's own ground away, and keeping it for the next request shows one visitor what
 * was another's. Catalogue records could survive a request; who asked cannot. Kernel::forgetRequest() does
 * both: this, and ProcessMemory::forget().
 *
 * WHAT IS NOT REACHED: variables that are static inside a function (docs/internal/modernization/
 * request-memory.md counts them), what the host's own classes keep, PHP's own state (constants, the
 * superglobals, headers, the time zone and the locale).
 *
 * A piece that fails is logged and the rest is still forgotten.
 *
 * A store replaces this class with `CbxCustom\Framework\RequestMemory`.
 */
class RequestMemory implements ProcessScoped
{
    /** @var WeakMap<RequestBound, true> The objects that keep something of a request; weak, so that one made for one use can go */
    protected WeakMap $holders;

    /** @var array<string, list<string>> A store's classes of the old kind: class => the static properties that stay */
    protected array $staticClasses = [];

    /** @var array{classes: array<string, list<string>>, call: array<string, list<string>>}|null The list, once it was read */
    protected ?array $list = null;

    public function __construct()
    {
        $this->holders = new WeakMap();
    }

    /**
     * An object that keeps something of a request says so, once: in its constructor, or where it is made.
     */
    public function add(RequestBound $holder): void
    {
        $this->holders[$holder] = true;
    }

    /**
     * Names a class of the old kind whose static properties are set back to their declared defaults between
     * two requests, as the component's own are. For a store's helper, said once at the start.
     *
     * @param string $class The class's name; one that is not loaded when the request ends is left alone
     * @param list<string> $keep The static properties that belong to the process and stay as they are
     */
    public function addStaticClass(string $class, array $keep = []): void
    {
        $this->staticClasses[$class] = $keep;
    }

    /**
     * Drops what is held of the request that has ended: by the objects that said so, by a store's observers
     * and by the classes from before the namespaces.
     */
    public function forget(): void
    {
        foreach ($this->holders as $holder => $held) {
            $this->attempt(static fn () => $holder->forgetRequest(), \get_class($holder) . '::forgetRequest()');
        }

        // A store lets go of what its own classes keep. Before the old classes are set back: the observers are
        // among what they hold.
        $this->attempt(fn () => $this->fireEvent('onConfigboxForgetRequest'), 'an observer of onConfigboxForgetRequest');

        $list = $this->getList();

        foreach ($list['call'] as $class => $methods) {
            foreach ($methods as $method) {
                $this->attempt(fn () => $this->callStatic($class, $method), $class . '::' . $method . '()');
            }
        }

        foreach ($this->staticClasses + $list['classes'] as $class => $keep) {
            $this->attempt(fn () => $this->resetStaticProperties($class, $keep), 'setting back ' . $class);
        }
    }

    /**
     * The classes from before the namespaces and what stays of each, as build/request-memory.php wrote it.
     *
     * @return array{classes: array<string, list<string>>, call: array<string, list<string>>}
     */
    public function getList(): array
    {
        if ($this->list === null) {
            $file = $this->getListFile();
            $read = \is_file($file) ? require $file : null;
            $this->list = ['classes' => [], 'call' => []];

            foreach (['classes', 'call'] as $part) {
                foreach (\is_array($read) && \is_array($read[$part] ?? null) ? $read[$part] : [] as $class => $names) {
                    if (\is_string($class) && \is_array($names)) {
                        $this->list[$part][$class] = \array_values(\array_filter($names, '\is_string'));
                    }
                }
            }
        }

        return $this->list;
    }

    /**
     * @return string The list's file: compat/request-memory.php in the component's folder
     */
    protected function getListFile(): string
    {
        return \dirname(__DIR__, 2) . '/compat/request-memory.php';
    }

    /**
     * Calls a static method without arguments of a class that is loaded.
     */
    protected function callStatic(string $class, string $method): void
    {
        $call = [$class, $method];

        // Never loaded in this process: it holds nothing
        if (\class_exists($class, false) && \is_callable($call)) {
            $call();
        }
    }

    /**
     * Sets every static property a class declares itself back to the value it is declared with.
     *
     * @param list<string> $keep The properties that stay as they are
     */
    protected function resetStaticProperties(string $class, array $keep): void
    {
        // Never loaded in this process: it holds nothing
        if (!\class_exists($class, false)) {
            return;
        }

        $reflection = new ReflectionClass($class);

        foreach ($reflection->getProperties(ReflectionProperty::IS_STATIC) as $property) {
            // What a parent declares is the parent's, and set back with it. A property with a type and no
            // declared value cannot be put back to "not set".
            if ($property->getDeclaringClass()->getName() !== $reflection->getName()
                || \in_array($property->getName(), $keep, true)
                || !$property->hasDefaultValue()) {
                continue;
            }

            $property->setValue(null, $property->getDefaultValue());
        }
    }

    protected function fireEvent(string $name): void
    {
        KenedoObserver::triggerEvent($name);
    }

    /**
     * Runs one piece of the forgetting. What it throws is logged, and the pieces after it still run: one
     * class that cannot let go must not leave the others holding the last visitor.
     *
     * @param callable(): mixed $piece
     */
    protected function attempt(callable $piece, string $what): void
    {
        try {
            $piece();
        } catch (Throwable $e) {
            try {
                KLog::log('Forgetting the request failed (' . $what . '): ' . \get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . '. The rest was still forgotten.', 'error');
            } catch (Throwable) {
                // A log that cannot be written must not keep the rest from being forgotten
            }
        }
    }
}
