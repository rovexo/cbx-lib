<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaConnection;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Framework\Database\Schema\TableCharsets;
use Rovexo\CbxCore\Framework\Database\TableNames;

/**
 * The table of the system variables (`#__cbx_system_vars`, before the rename of the tables
 * `#__configbox_system_vars`), made when it is not there.
 *
 * It is the one table that has to exist before any update can run: the version an installation is at is kept in
 * it. So it is not made by an update script but here, at the start of every check - on an empty database, and
 * again should somebody have dropped it.
 *
 * Whether it is there is not asked with a statement of its own: `TableNames` looks for the table under both of
 * its names once per request, to learn which generation of names the database has, and answers this too.
 *
 * On a database with neither it is made under the OLD name. A new installation gets the baseline bundle and
 * every update script after it, which were written with the old names; the script that renames the tables is
 * one of them and gives this table its new name with all the others. Made under the new name here, the database
 * would count as renamed before it has a single table, and the rename would find this pair under both names.
 */
class SystemVariablesTable
{
    public function __construct(protected SchemaReader $schema, protected SchemaConnection $connection, protected TableNames $names)
    {
    }

    #[LegacyName('ConfigboxUpdateHelper::ensureSysVarsTableExistence')]
    public function ensure(): void
    {
        if ($this->names->hasSystemVariablesTable()) {
            return;
        }

        // Character set and collation are spelled out like for every other table: this one is made outside the pass
        // that puts a fresh install's tables on the target, so it has to be right the first time. `key` has 128
        // characters, 512 bytes in utf8mb4: inside the 767 bytes an index may have on MySQL 5.6.
        $this->connection->run('
            CREATE TABLE IF NOT EXISTS `#__configbox_system_vars` (
              `key` varchar(128) NOT NULL,
              `value` text NOT NULL,
              PRIMARY KEY (`key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=' . TableCharsets::TARGET_CHARSET . ' COLLATE=' . TableCharsets::TARGET_COLLATION . ';');

        // The table is there now: the next question is asked of the database again
        $this->names->forget();
    }
}
