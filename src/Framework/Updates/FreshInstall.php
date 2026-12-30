<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

use Closure;
use ConfigboxUpdateHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaConnection;
use Rovexo\CbxCore\Framework\Database\Schema\TableCharsets;

/**
 * Puts the component into a database that has none of it yet.
 *
 * A new installation does not run every update script since the first version. It gets the schema, the first
 * rows and the folders as they were at the baseline version - one bundle in `helpers/updates/complete/`
 * (`<version>_ddl.sql`, `_dml.php`, `_files.php`) - and then only the update scripts that are newer.
 */
class FreshInstall
{
    /** The system variable that says this store was installed new, and from which baseline: what only a new store gets */
    public const VARIABLE = 'installed_new_from';

    public function __construct(
        protected SchemaConnection $connection,
        protected TableCharsets $charsets,
        protected SystemVariables $variables,
        protected UpdateProgress $progress,
        protected UpdateTracks $tracks,
    ) {
    }

    /**
     * @return string The version the bundle in `helpers/updates/complete/` is a picture of
     */
    public function getBaselineVersion(): string
    {
        return '3.6.3';
    }

    /**
     * Whether this is a database without the component: no version was ever kept AND none of its tables is there
     * (the system variables' table is made before anything else, so that one does not count).
     *
     * Both, because either alone is wrong: a database whose version got lost still has its tables, and must never
     * get the baseline on top of them.
     *
     * The tables are looked for under all three families of names: `configbox_...` and `cbcheckout_...` from
     * before the rename of the tables, `cbx_...` after it. With the two old families alone, a renamed database
     * whose version got lost would count as empty and get a second store beside its data. The patterns are for
     * whole families, which the translation of table names leaves as they are.
     */
    #[LegacyName('ConfigboxUpdateHelper::canInstallFresh')]
    public function isPossible(): bool
    {
        $version = $this->variables->get($this->tracks->getCore()->versionKey);

        // No version: nothing kept, an empty text, and the text 0
        if ($version !== null && $version !== '' && $version !== '0') {
            return false;
        }

        $tables = $this->connection->getColumn("
            SELECT `TABLE_NAME`
            FROM `information_schema`.`TABLES`
            WHERE `TABLE_SCHEMA` = DATABASE() AND (`TABLE_NAME` LIKE '#__configbox_%' OR `TABLE_NAME` LIKE '#__cbcheckout_%' OR `TABLE_NAME` LIKE '#__cbx_%')");

        return \count($tables) <= 1;
    }

    /**
     * Runs the bundle. Each step is named as the script in progress, so a failure says which one it was.
     *
     * @return string The version the installation is at afterwards
     */
    #[LegacyName('ConfigboxUpdateHelper::installFresh')]
    public function install(): string
    {
        $baselineVersion = $this->getBaselineVersion();
        $bundleDir = $this->tracks->getCore()->directory . '/complete';

        $this->progress->setScript('fresh-install ' . $baselineVersion . '_ddl.sql');

        // The statements are told apart by the semicolon alone: the file has none inside a text or a comment, and
        // must not get one
        $file = $bundleDir . '/' . $baselineVersion . '_ddl.sql';

        foreach (\explode(';', \is_file($file) ? (string) \file_get_contents($file) : '') as $statement) {
            $statement = \trim($statement);
            if ($statement !== '') {
                $this->connection->run($statement);
            }
        }

        // The statements name no collation (they are to run everywhere), so each table took the server's default,
        // which differs from server to server. This pass puts every new table on the target, so that a new
        // installation does not start with a complaint of the dashboard's check. On empty tables it takes no time.
        $this->progress->setScript('fresh-install charset normalize');

        foreach ($this->charsets->getNonConformingTables() as $tableName) {
            $this->charsets->convertTable((string) $tableName);
        }

        ($this->getBundleScope())($baselineVersion, $bundleDir, $this->tracks->getCore()->versionKey, $this->progress);

        $this->variables->set(self::VARIABLE, $baselineVersion);
        $this->progress->setScript(null);

        return $baselineVersion;
    }

    /**
     * The two PHP files of the bundle, run as they always were: in one scope, with `$db` and `$baselineVersion`
     * as variables, and with the old class as `self`.
     *
     * @return Closure(string, string, string, UpdateProgress): void
     */
    protected function getBundleScope(): Closure
    {
        return Closure::bind(
            static function (string $baselineVersion, string $cbxBundleDir, string $cbxVersionKey, UpdateProgress $cbxUpdateProgress): void {
                $db = \KenedoPlatform::getDb();

                // The first rows
                $cbxUpdateProgress->setScript('fresh-install ' . $baselineVersion . '_dml.php');
                require $cbxBundleDir . '/' . $baselineVersion . '_dml.php';

                // The schema of the baseline is there NOW: said before the files step. Said only at the end, a
                // failure in the files step would leave a whole schema without a version, and the next run would
                // send it through every update script since the first one - that is where the real damage is done.
                $cbxUpdateProgress->moveTo($cbxVersionKey, $baselineVersion);

                // The folders and files
                $cbxUpdateProgress->setScript('fresh-install ' . $baselineVersion . '_files.php');
                require $cbxBundleDir . '/' . $baselineVersion . '_files.php';
            },
            null,
            ConfigboxUpdateHelper::class
        );
    }
}
