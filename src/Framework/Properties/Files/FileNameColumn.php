<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Files;

use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Properties\Storing\SideColumn;

/**
 * The column with the name of a record's file. It is written after the record: the file is in its place then.
 */
class FileNameColumn
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @return string '' for a record without a file, and for one that is not stored yet
     */
    public function read(SideColumn $place, int|string|null $recordId): string
    {
        if (!$recordId) {
            return '';
        }

        return (string) $this->database->getValue('SELECT `' . $place->column . '` FROM `' . $place->table . '` WHERE `' . $place->key . '` = :id', ['id' => (string) $recordId]);
    }

    /**
     * @param bool $isSideTable Whether the record may have no row there yet. In the model's own table it has one, and an
     *                          INSERT would be refused for every column that takes no NULL and has no default
     */
    public function write(SideColumn $place, int|string $recordId, ?string $name, bool $isSideTable): void
    {
        $sql = $isSideTable
            ? 'INSERT INTO `' . $place->table . '` (`' . $place->key . '`, `' . $place->column . '`) VALUES (:id, :name) ON DUPLICATE KEY UPDATE `' . $place->column . '` = VALUES(`' . $place->column . '`)'
            : 'UPDATE `' . $place->table . '` SET `' . $place->column . '` = :name WHERE `' . $place->key . '` = :id';

        $this->database->run($sql, ['id' => (string) $recordId, 'name' => $name]);
    }
}
