<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

/**
 * One series of update scripts: the folder they are in and the system variable that says how far the series has
 * been applied.
 */
class UpdateTrack
{
    /**
     * @param string $name 'core' or 'customization'
     * @param string $directory The folder of the scripts, `<version>.php` each
     * @param string $versionKey The system variable that holds the version of the last script that ran through
     */
    public function __construct(
        public readonly string $name,
        public readonly string $directory,
        public readonly string $versionKey,
    ) {
    }
}
