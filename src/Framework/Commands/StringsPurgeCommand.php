<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Removes translations of records that are gone.
 */
class StringsPurgeCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:strings:purge', 'Remove translation rows whose record no longer exists')
            ->flag('status', 'Report the orphaned rows per string type and exit without deleting anything.')
            ->option('format', 'With --status: how to print the list: ' . \implode(', ', Description::FORMATS) . '.', 'table')
            ->needs('system:manage')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command removes rows from #__cbx_strings whose owning record has been deleted.

A translatable field's text is stored in that table against the record's id. Deleting a record through its model removes them too; anything that deletes the row directly with SQL leaves them behind, where they are re-read by the translation cache on every render.

Which string types are checked is derived from the models — every translatable property's langType, paired with its own table and key. A type no model claims is reported and left alone: without a known owner an orphan cannot be identified.

  <info>%command.full_name% --status</info>   report what would be removed
  <info>%command.full_name%</info>            remove it

Exit codes:
  <info>0</info>  done, also when there was nothing to remove and with --status (which only reports)
  <info>1</info>  A mistyped option or a missing argument
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $format = $input->getFormat();
        $status = ConfigboxCliHelper::getOrphanedStringStatus();

        if ($input->isOn('status') && $format !== 'table') {
            $this->list($format, $status['types'], $output);

            return self::DONE;
        }

        $output->title('CBX — Orphaned Translation Rows');

        if ($status['unmapped'] !== []) {
            $output->note('String type(s) ' . \implode(', ', $status['unmapped']) . ' are not claimed by any model, '
                . 'so their rows cannot be checked and are left untouched.');
        }

        if ($status['orphans'] === 0) {
            $output->success('No orphaned translation rows.');

            return self::DONE;
        }

        $this->list('table', $status['types'], $output);

        if ($input->isOn('status')) {
            $output->warning($status['orphans'] . ' orphaned row(s). Run without --status to remove them.');

            return self::DONE;
        }

        $result = ConfigboxCliHelper::purgeOrphanedStrings();
        $output->success($result['deleted'] . ' orphaned translation row(s) removed; caches purged.');

        return self::DONE;
    }

    /**
     * @param list<array{type: int, owner: string, rows: int, orphans: int}> $types
     */
    protected function list(string $format, array $types, Output $output): void
    {
        $rows = \array_map(static fn (array $type): array => [
            'type' => $type['type'],
            'owner' => $type['owner'],
            'rows' => $type['rows'],
            'orphaned' => $type['orphans'],
        ], $types);

        $output->rows($format, ['type' => 'Type', 'owner' => 'Owner', 'rows' => 'Rows', 'orphaned' => 'Orphaned'], $rows);
    }
}
