<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Standalone;

use Rovexo\CbxCore\Framework\Platform\DatabaseAccess;
use Rovexo\CbxCore\Framework\Platform\DatabaseCredentials;
use RuntimeException;

class StandaloneDatabaseAccess implements DatabaseAccess
{
    public function __construct(protected StandaloneSettings $settings)
    {
    }

    public function getDbConnectionData(): DatabaseCredentials
    {
        return $this->settings->database
            ?? throw new RuntimeException('No database is set for this installation. ' . $this->settings->rootDir . '/' . StandaloneSettings::FILE . ' has to return an array with the DatabaseCredentials as "database".');
    }
}
