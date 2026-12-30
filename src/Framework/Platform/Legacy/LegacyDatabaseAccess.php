<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\DatabaseAccess;
use Rovexo\CbxCore\Framework\Platform\DatabaseCredentials;
use Rovexo\CbxCore\Framework\Platform\DatabaseTls;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use stdClass;

/**
 * The way into the database as the platform object from before the interfaces names it.
 */
class LegacyDatabaseAccess implements DatabaseAccess
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public function getDbConnectionData(): DatabaseCredentials
    {
        $values = \get_object_vars($this->platform->objectOrNull('getDbConnectionData') ?? new stdClass());
        $tls = $values['tls'] ?? null;
        $data = new Row($values);

        return new DatabaseCredentials(
            $data->string('hostname'),
            $data->string('username'),
            $data->string('password'),
            $data->string('database'),
            $data->string('prefix'),
            $data->int('port') ?: null,
            ($data->string('socket') !== '') ? $data->string('socket') : null,
            ($tls instanceof DatabaseTls) ? $tls : null,
        );
    }
}
