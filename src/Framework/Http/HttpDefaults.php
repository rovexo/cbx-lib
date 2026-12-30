<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

use Rovexo\CbxCore\Framework\Container;
use Rovexo\CbxCore\Framework\Http\Legacy\LegacyHtmlFilter;
use Rovexo\CbxCore\Framework\Http\Legacy\PlatformDelivery;

/**
 * Names what the container makes for the request and its answer when nobody said otherwise: PHP's own request
 * (the superglobals, read in place), the component's HTML filter, PHP's own way to send cookies, and the hand-over of the answer through the
 * platform class.
 *
 * They are defaults (`Container::bindDefault()`): a host that hands in its own request
 * (`Cbx::container()->set(Request::class, $request)`) or binds a class, and a store with a class of its
 * own, come first. Registering reads nothing: the request is made when it is first asked for. A request
 * a host handed in before the component started stays.
 */
class HttpDefaults
{
    /** @var array<class-string, class-string> What is asked for => what is made for it */
    public const DEFAULTS = [
        Request::class => GlobalsRequest::class,
        HtmlFilter::class => LegacyHtmlFilter::class,
        ResponseDelivery::class => PlatformDelivery::class,
        Cookies::class => PhpCookies::class,
    ];

    public static function register(Container $container): void
    {
        foreach (self::DEFAULTS as $id => $class) {
            // Naming a default drops what was made for the name: an object the host set before is put back
            $set = $container->getSharedReference()[$id] ?? null;
            $container->bindDefault($id, $class);

            if ($set !== null) {
                $container->set($id, $set);
            }
        }
    }
}
