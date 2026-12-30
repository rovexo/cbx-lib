<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Settings;

use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Framework\Updates\UpdateProgress;
use Rovexo\CbxCore\Framework\Updates\Updates;

/**
 * Which of the settings that live in side tables (`#__cbx_config_ai` and its neighbours) the database can give.
 *
 * The settings model of a new version names columns that an update script of the same version adds. From the
 * moment the new files are there until that script has run, a query with all of them fails - and it is asked early:
 * the first line written to a log reads the settings for the log's size limit. So while the database may be
 * behind the code, only what is there is read, and the store's other settings keep their values.
 *
 * When the database is up to date nothing is looked up, and a column that is missing then is a real fault
 * that shows in the log.
 */
class SettingsInSideTables
{
    public function __construct(
        protected SchemaReader $schema,
        protected UpdateProgress $progress,
        protected Updates $updates
    ) {
    }

    /**
     * Whether an update script runs right now or is still to run. Costs nothing once this request has applied
     * the updates or found that there are none.
     */
    public function isDatabaseBehind(): bool
    {
        if ($this->progress->getScript() !== null) {
            return true;
        }

        return !$this->progress->isUpToDate() && $this->updates->arePending();
    }

    /**
     * @param array<string, array{table: string, column: string}> $settings Per setting where it is kept
     * @return list<string> The settings whose table and column are there
     */
    public function getReadable(array $settings): array
    {
        $columns = [];
        $readable = [];

        foreach ($settings as $name => $place) {
            $table = $place['table'];
            $columns[$table] ??= $this->schema->getColumnNames($table);

            if (isset($columns[$table][$place['column']])) {
                $readable[] = (string) $name;
            }
        }

        return $readable;
    }
}
