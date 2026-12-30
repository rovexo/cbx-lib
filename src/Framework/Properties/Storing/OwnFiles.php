<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Storing;

use KLog;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The files of a record's file and picture fields, when the record gets others.
 */
class OwnFiles
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * Whether another record names the file: it stays then.
     *
     * An import writes the row with the file's name from the package first. On a site that has the original product as
     * well, that name is the original's picture, and "the previous file" of the new record is not its own.
     */
    public function isNamedElsewhere(SideColumn $place, string $fileName, int|string $recordId): bool
    {
        if ($fileName === '') {
            return false;
        }

        return (int) $this->database->getValue(
            'SELECT COUNT(*) FROM `' . $place->table . '` WHERE `' . $place->column . '` = :name AND `' . $place->key . '` <> :id',
            ['name' => $fileName, 'id' => (string) $recordId]
        ) > 0;
    }

    /**
     * For after the commit: a failure is logged only.
     *
     * @param iterable<string> $paths
     * @param string $field What to call the field in the log
     */
    public function remove(iterable $paths, string $field): void
    {
        foreach ($paths as $path) {
            if (\is_file($path) && !\unlink($path)) {
                KLog::log('Could not delete the previous file ' . $path . ' of ' . $field . '.', 'error');
            }
        }
    }
}
