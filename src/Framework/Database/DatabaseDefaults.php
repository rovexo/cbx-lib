<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database;

use Rovexo\CbxCore\Framework\Container;
use Rovexo\CbxCore\Framework\Database\Legacy\LegacyDatabase;

/**
 * Names the component's own implementation of the database interface: the one that asks the
 * database class from before the interfaces (`KenedoPlatform::getDb()`), on ConfigBox's own
 * connection.
 *
 * It is a default (`Container::bindDefault()`): a host that hands in its own - to let ConfigBox
 * work on the host's connection and inside its transactions - and a store with a class of its own
 * come first. Nothing is asked of the database when it is registered, and no connection is opened
 * before the first statement.
 */
class DatabaseDefaults
{
    public static function register(Container $container): void
    {
        $container->bindDefault(Database::class, LegacyDatabase::class);
    }
}
