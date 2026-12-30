<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Schema;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The character set and collation every table of the component has, and the check and repair that go with it.
 *
 * The two constants are the one place that says so. `ConfigboxUpdateHelper::TARGET_CHARSET` and
 * `TARGET_COLLATION` - the names update scripts write into their CREATE TABLE - are defined from them. The
 * dashboard's health check, the back office's charset fixer, the console command `configbox:charset` and the
 * pass after a fresh install all read them through the methods here.
 *
 * utf8mb4 is the only character set that stores all of Unicode (utf8mb3 has three bytes and cannot hold emoji
 * and some CJK). utf8mb4_unicode_ci is chosen over utf8mb4_0900_ai_ci on purpose: `_0900_` exists on MySQL 8
 * only (not on MySQL 5.6/5.7, not on any MariaDB), `_unicode_ci` exists on all of them, and it is Joomla's own
 * default.
 *
 * A table on another collation works until the first statement compares its text with another table's: that
 * fails with "Illegal mix of collations", which can be months after the table was made.
 */
class TableCharsets
{
    public const TARGET_CHARSET = 'utf8mb4';

    public const TARGET_COLLATION = 'utf8mb4_unicode_ci';

    public function __construct(protected SchemaConnection $connection)
    {
    }

    /**
     * The component's tables that are not wholly on the target: the table's default differs, or one of its text
     * columns has another collation.
     *
     * @return list<string|null> Names as the database has them (with the real prefix), in order
     */
    #[LegacyName('ConfigboxUpdateHelper::getNonConformingCharsetTables')]
    public function getNonConformingTables(): array
    {
        $target = $this->connection->escape(self::TARGET_COLLATION);

        return \array_values($this->connection->getColumn("
            SELECT DISTINCT t.`TABLE_NAME`
            FROM `information_schema`.`TABLES` t
            WHERE t.`TABLE_SCHEMA` = DATABASE()
                AND (t.`TABLE_NAME` LIKE '#__configbox_%' OR t.`TABLE_NAME` LIKE '#__cbcheckout_%' OR t.`TABLE_NAME` LIKE '#__cbx_%')
                AND (
                    t.`TABLE_COLLATION` <> '" . $target . "'
                    OR EXISTS (
                        SELECT 1 FROM `information_schema`.`COLUMNS` c
                        WHERE c.`TABLE_SCHEMA` = t.`TABLE_SCHEMA` AND c.`TABLE_NAME` = t.`TABLE_NAME`
                            AND c.`COLLATION_NAME` IS NOT NULL AND c.`COLLATION_NAME` <> '" . $target . "'
                    )
                )
            ORDER BY t.`TABLE_NAME`"));
    }

    /**
     * Puts one table on the target: its default and every text column (CONVERT TO CHARACTER SET).
     *
     * CONVERT TO may give a column the next larger type to keep its length in bytes (a long VARCHAR). The
     * component has no indexed VARCHAR above 191 characters, so no index runs into the 767 bytes of MySQL 5.6 and
     * no type changes here.
     *
     * @param string $tableName The name as the database has it (with the real prefix): one of
     *                          getNonConformingTables() or SchemaReader::getComponentTableNames(), never what a
     *                          request sent
     */
    #[LegacyName('ConfigboxUpdateHelper::convertTableToTargetCharset')]
    public function convertTable(string $tableName): void
    {
        $this->connection->run('ALTER TABLE ' . $this->connection->quoteName($tableName) . '
            CONVERT TO CHARACTER SET ' . self::TARGET_CHARSET . ' COLLATE ' . self::TARGET_COLLATION);
    }
}
