<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaConnection;

/**
 * What an update script has changed about the meaning of the data, read from the schema: for code that runs
 * before and after that script and has to treat the rows the right way in both states.
 */
class SchemaMilestones
{
    public function __construct(protected SchemaConnection $connection)
    {
    }

    /**
     * Whether the tax rates of places tell an empty field (NULL) from an entered 0 - the case once update 3.8.330
     * has converted the rows. That script sets the column's default to NULL as its last step, so a run that broke
     * off in between still answers false here.
     */
    #[LegacyName('ConfigboxUpdateHelper::taxRatesTellEmptyFromZero')]
    public function placeTaxRatesTellEmptyFromZero(): bool
    {
        $column = $this->connection->getRow("
            SELECT `IS_NULLABLE`, `COLUMN_DEFAULT`
            FROM `INFORMATION_SCHEMA`.`COLUMNS`
            WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = '#__cbx_tax_class_rates' AND `COLUMN_NAME` = 'tax_rate'");

        if (!$column || ($column['IS_NULLABLE'] ?? null) !== 'YES') {
            return false;
        }

        $default = $column['COLUMN_DEFAULT'] ?? null;

        // MariaDB writes the missing default as the text NULL
        return $default === null || \strtoupper($default) === 'NULL';
    }
}
