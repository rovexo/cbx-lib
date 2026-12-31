<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework;

use Closure;
use ReflectionClass;
use ReflectionNamedType;
use Rovexo\CbxCore\Framework\Compat\LegacyOverrideProxy;

/**
 * Makes the component's services and hands each one out once per request.
 *
 * A service is asked for by its class name. What is made for it, first match:
 *
 * 1. what `set()`, `factory()` or `bind()` put there (tests, platform adapters);
 * 2. the store's class of the same path under `CbxCustom\` - it extends the component's class
 *    and changes the methods it needs to;
 * 3. a stand-in that forwards to a store's `system_overrides/` copy of the static helper the
 *    service replaced, so that such a copy is asked by new code as it is by old code;
 * 4. the default named for it with `bindDefault()`: the component's own implementation of an
 *    interface (the platform interfaces). The store may have a class of its own for that one too.
 *    A host may name a function that makes the object instead (`factoryDefault()`);
 * 5. the class itself.
 *
 * A default may be "not here": an interface for something only some hosts have. `has()` says so,
 * and `get()` fails.
 *
 * Constructor parameters with a class type are filled with that service, the others need a
 * default. A parameter for an interface that may be null and is null by default
 * (`?HostOrders $orders = null`) is filled when the container has the interface and stays null
 * when it has not. Shaped like PSR-11 (`get()`, `has()`), without the dependency.
 */
class Container
{
    /** @var array<string, object> */
    protected array $shared = [];

    /** @var array<string, callable(Container): object> */
    protected array $factories = [];

    /** @var array<string, class-string> */
    protected array $bindings = [];

    /** @var array<string, class-string|(Closure(Container): (class-string|null))> What to make when nothing else was said: a class, or what names one when asked */
    protected array $defaults = [];

    /** @var array<string, Closure(Container): object> What makes the object when nothing else was said, in the place of a class */
    protected array $defaultFactories = [];

    /** @var array<string, class-string|false> What a default came to when it was asked: a class, or false for "not here" */
    protected array $defaultClasses = [];

    /** @var array<string, class-string> What a service name was resolved to */
    protected array $implementations = [];

    /** @var array<class-string, list<class-string|null>> Constructor parameters per class: a service name, or null for "use the default" */
    protected array $constructorPlans = [];

    /** @var array<class-string, array<int, true>> Per class, the constructor parameters that are filled only when the container has the service */
    protected array $optionalParameters = [];

    /** @var array<string, bool> Services being made right now, to name a circle instead of running into it */
    protected array $making = [];

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    public function get(string $id): object
    {
        // The type is checked when a service is made or set, not on every call: this is the busiest method
        /** @var T */
        return $this->shared[$id] ?? ($this->shared[$id] = $this->check($id, $this->create($id, [])));
    }

    /**
     * The services made so far, by reference: Cbx::get() reads them without a call into the container.
     * What is set, bound or forgotten here shows there at once.
     *
     * @internal
     * @return array<string, object>
     */
    public function &getSharedReference(): array
    {
        return $this->shared;
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    protected function check(string $id, object $service): object
    {
        if (!$service instanceof $id) {
            throw new ContainerException('What was made for ' . $id . ' is a ' . get_class($service) . ', which is not one.');
        }

        return $service;
    }

    public function has(string $id): bool
    {
        if (isset($this->shared[$id]) || isset($this->factories[$id]) || isset($this->bindings[$id]) || class_exists($id)) {
            return true;
        }

        if (isset($this->defaultFactories[$id])) {
            return true;
        }

        // An interface: the store's own class for it, or the default - which may be "not on this host"
        return Autoloader::getCustomClassFor($id) !== null || $this->getDefaultClass($id) !== null;
    }

    /**
     * A new object each time, for classes that are not services (one per record, per request part).
     *
     * @template T of object
     * @param class-string<T> $id
     * @param array<int|string, mixed> $arguments Constructor arguments by position or name; the rest is filled in
     * @return T
     */
    public function make(string $id, array $arguments = []): object
    {
        return $this->check($id, $this->create($id, $arguments));
    }

    /**
     * @param class-string $id
     */
    public function set(string $id, object $service): void
    {
        $this->shared[$id] = $this->check($id, $service);
    }

    /**
     * @param callable(Container): object $factory
     */
    public function factory(string $id, callable $factory): void
    {
        $this->factories[$id] = $factory;
        unset($this->shared[$id], $this->implementations[$id]);
    }

    /**
     * @param class-string $class The class to make whenever $id is asked for
     */
    public function bind(string $id, string $class): void
    {
        $this->bindings[$id] = $class;
        unset($this->shared[$id], $this->implementations[$id]);
    }

    /**
     * Names what is made for $id when nobody said otherwise: no `set()`, `factory()` or `bind()`, and no
     * class of the store's for $id. For an interface and the component's own implementation of it.
     *
     * @param class-string|(Closure(Container): (class-string|null)) $class The class, or what names it when
     *        $id is first asked for - null for "not here", for something only some hosts have. Asked once.
     */
    public function bindDefault(string $id, string|Closure $class): void
    {
        $this->defaults[$id] = $class;
        unset($this->defaultFactories[$id], $this->defaultClasses[$id], $this->shared[$id], $this->implementations[$id]);
    }

    /**
     * Like bindDefault(), with a function that makes the object: for a host that has a container of its own.
     * A class of the store's for $id comes first here too.
     *
     * @param Closure(Container): object $factory
     */
    public function factoryDefault(string $id, Closure $factory): void
    {
        $this->defaultFactories[$id] = $factory;
        unset($this->defaults[$id], $this->defaultClasses[$id], $this->shared[$id], $this->implementations[$id]);
    }

    /**
     * @return class-string|null The class named as the default for $id; null when there is none (here)
     */
    protected function getDefaultClass(string $id): ?string
    {
        if (!isset($this->defaults[$id])) {
            return null;
        }

        if (!isset($this->defaultClasses[$id])) {
            $default = $this->defaults[$id];
            $this->defaultClasses[$id] = (\is_string($default) ? $default : $default($this)) ?? false;
        }

        return ($this->defaultClasses[$id] !== false) ? $this->defaultClasses[$id] : null;
    }

    /**
     * Forgets what was made, so the next `get()` makes it again. Bindings and factories stay.
     *
     * @param string|null $id One service, or all of them
     */
    public function forget(?string $id = null): void
    {
        if ($id === null) {
            $this->shared = [];
            $this->implementations = [];
            $this->defaultClasses = [];
            return;
        }
        unset($this->shared[$id], $this->implementations[$id], $this->defaultClasses[$id]);
    }

    /**
     * Forgets the services of the request that has ended, so that the next request makes its own: every
     * service that was made or set, except those that say they belong to the process (ProcessScoped).
     * Bindings and factories stay. Kernel::forgetRequest() calls it, after everything else was let go of.
     */
    public function forgetRequestServices(): void
    {
        // Written into the list itself, not put in its place: Cbx::get() reads the same list by reference
        foreach ($this->shared as $id => $service) {
            if (!$service instanceof ProcessScoped) {
                unset($this->shared[$id], $this->implementations[$id]);
            }
        }

        $this->defaultClasses = [];
    }

    /**
     * @return class-string The class that is made for a service name
     */
    public function getImplementation(string $id): string
    {
        if (isset($this->implementations[$id])) {
            return $this->implementations[$id];
        }

        $class = $this->bindings[$id] ?? null;

        if ($class === null) {
            $class = Autoloader::getCustomClassFor($id);
            if ($class !== null && !is_a($class, $id, true)) {
                throw new ContainerException(
                    'The customization class ' . $class . ' has to extend ' . $id . ' to stand in for it.'
                );
            }
        }

        if ($class === null && class_exists($id)) {
            $class = LegacyOverrideProxy::getProxyClassFor($id);
        }

        if ($class === null && isset($this->defaults[$id])) {
            $default = $this->getDefaultClass($id);

            if ($default === null) {
                throw new ContainerException($id . ' is not there on this host. Ask has() before get().');
            }

            // The store may stand in for the default as for any other class
            $class = ($default !== $id) ? $this->getImplementation($default) : $default;
        }

        $class ??= $id;

        if (!class_exists($class)) {
            throw new ContainerException('There is no class ' . $class . ($class !== $id ? ' (asked for as ' . $id . ')' : '') . '.'
                . ($this->defaults === [] && $this->defaultFactories === [] ? ' CBX has not been started in this process: the platform starts it before anything asks for its services.' : ''));
        }

        return $this->implementations[$id] = $class;
    }

    /**
     * @param array<int|string, mixed> $arguments
     */
    protected function create(string $id, array $arguments): object
    {
        if (isset($this->factories[$id])) {
            return ($this->factories[$id])($this);
        }

        if (isset($this->defaultFactories[$id]) && !isset($this->bindings[$id]) && Autoloader::getCustomClassFor($id) === null) {
            return ($this->defaultFactories[$id])($this);
        }

        if (isset($this->making[$id])) {
            throw new ContainerException('Services need each other in a circle: ' . implode(' > ', array_keys($this->making)) . ' > ' . $id);
        }

        $this->making[$id] = true;

        try {
            $class = $this->getImplementation($id);
            $plan = $this->constructorPlans[$class] ?? ($this->constructorPlans[$class] = $this->planConstructor($class));

            if ($plan === [] && $arguments === []) {
                return new $class();
            }

            $reflection = new ReflectionClass($class);
            $parameters = $reflection->getConstructor()?->getParameters() ?? [];
            $values = [];

            foreach ($parameters as $position => $parameter) {
                if (array_key_exists($parameter->getName(), $arguments)) {
                    $values[] = $arguments[$parameter->getName()];
                } elseif (array_key_exists($position, $arguments)) {
                    $values[] = $arguments[$position];
                } elseif ($plan[$position] !== null) {
                    $values[] = (!isset($this->optionalParameters[$class][$position]) || $this->has($plan[$position]))
                        ? $this->get($plan[$position])
                        : null;
                } else {
                    $values[] = $parameter->getDefaultValue();
                }
            }

            return new $class(...$values);
        } finally {
            unset($this->making[$id]);
        }
    }

    /**
     * @param class-string $class
     * @return list<class-string|null>
     */
    protected function planConstructor(string $class): array
    {
        $constructor = (new ReflectionClass($class))->getConstructor();

        if ($constructor === null) {
            return [];
        }

        $plan = [];

        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();

            $isService = $type instanceof ReflectionNamedType && !$type->isBuiltin();

            if ($isService && !$parameter->isDefaultValueAvailable()) {
                /** @var class-string $service */
                $service = $type->getName();
                $plan[] = $service;
            } elseif ($isService && $type->allowsNull() && $parameter->isDefaultValueAvailable() && $parameter->getDefaultValue() === null && interface_exists($type->getName())) {
                // `?HostOrders $orders = null`, an interface: filled when the container has it
                /** @var class-string $service */
                $service = $type->getName();
                $this->optionalParameters[$class][\count($plan)] = true;
                $plan[] = $service;
            } elseif ($parameter->isDefaultValueAvailable()) {
                $plan[] = null;
            } else {
                throw new ContainerException(
                    'Cannot make ' . $class . ': its constructor parameter $' . $parameter->getName()
                    . ' is neither a service nor has a default.'
                );
            }
        }

        return $plan;
    }
}
