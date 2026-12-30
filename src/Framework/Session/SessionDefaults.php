<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Session;

use Rovexo\CbxCore\Framework\Container;
use Rovexo\CbxCore\Framework\Session\Legacy\LegacySession;

/**
 * Names the session the container hands out when nobody said otherwise: the component's database
 * session.
 *
 * It is a default (`Container::bindDefault()`): a host that binds or sets its own session, and a store
 * with a class of its own, come first. Registering opens nothing: the session is loaded, as before, when a
 * value is first read or written. A session a host handed in before the component started stays.
 */
class SessionDefaults
{
    public static function register(Container $container): void
    {
        // Naming a default drops what was made for the name: an object the host set before is put back
        $set = $container->getSharedReference()[Session::class] ?? null;
        $container->bindDefault(Session::class, LegacySession::class);

        if ($set !== null) {
            $container->set(Session::class, $set);
        }
    }
}
