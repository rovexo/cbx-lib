<?php

declare(strict_types=1);

namespace Rovexo\CbxCore;

use Rovexo\CbxCore\Framework\Container;
use Rovexo\CbxCore\Framework\Platform\Host;
use Rovexo\CbxCore\Framework\Platform\HostRefused;
use Rovexo\CbxCore\Framework\Startup;

/**
 * The way to a service from code that cannot be handed one: templates, the static classes from
 * before the namespaces, a store's files.
 *
 *     Cbx::get(PriceFormatter::class)->format(12.5)
 *
 * A class that is itself made by the container names what it needs in its constructor instead.
 */
class Cbx
{
    protected static ?Container $container = null;

    /** @var array<string, object> The container's services made so far (a reference to its own list) */
    protected static array $shared = [];

    /**
     * Starts CBX: the one call a host makes, after it required `src/autoload.php`. See Host for what it brings.
     *
     * Safe from anywhere and as often as it comes: when CBX has started, or is starting, nothing happens. When a
     * start failed, the next call tries again.
     *
     * @throws HostRefused When the host was written for another version of the contracts, or lacks one it has to bring
     */
    public static function boot(Host $host): void
    {
        $container = self::container();
        $container->get(Startup::class)->run($host, $container);
    }

    /**
     * @template T of object
     * @param class-string<T> $service
     * @return T
     */
    public static function get(string $service): object
    {
        // The old static classes come through here on every call: a made service costs one lookup
        /** @var T */
        return self::$shared[$service] ?? self::container()->get($service);
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @param array<int|string, mixed> $arguments
     * @return T
     */
    public static function make(string $class, array $arguments = []): object
    {
        return self::container()->make($class, $arguments);
    }

    public static function container(): Container
    {
        return self::$container ?? self::useContainer(new Container());
    }

    /**
     * For tests: another container, or null for a fresh one on the next call.
     */
    public static function setContainer(?Container $container): void
    {
        if ($container !== null) {
            self::useContainer($container);
            return;
        }

        $none = [];
        self::$container = null;
        self::$shared = &$none;
    }

    protected static function useContainer(Container $container): Container
    {
        self::$container = $container;
        self::$shared = &$container->getSharedReference();

        return $container;
    }
}
