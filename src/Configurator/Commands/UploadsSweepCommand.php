<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Framework\Console\WrongInput;

/**
 * Removes uploaded files that nothing refers to any more.
 */
class UploadsSweepCommand extends Command
{
    /** At most this many files are named */
    protected const SHOWN = 25;

    public static function describe(): Description
    {
        return Description::of('configbox:uploads:sweep', 'Remove the upload files no cart position, order or session names any more')
            ->flag('dry-run', 'Report the files that would be removed and exit without removing anything.')
            ->option('min-age', 'Keep files modified within this many hours, whatever the references say (default: 24).', placeholder: 'hours')
            ->needs('system:manage')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command removes files from the upload folder (the folder public/file_uploads of the customers' data) that no stored selection names any more.

An upload question keeps the customer's file there and a record naming its path as the selection. The file follows its cart position - copied with a copied line, deleted with a removed one - but a configuration that is never finished keeps its selections in the session only, which expires, and every install that ran before those hooks existed carries the files of every position removed since it went live.

A file counts as referenced when its name appears in the configuration rows of positions in carts, in the frozen order configurations, or in the session store. Files younger than the grace period (one day) are never removed: a file lands on disk in the request that uploads it and is named in the session only when that request ends.

The maintenance cleanup runs the same sweep on its schedule.

  <info>%command.full_name% --dry-run</info>        report what would be removed
  <info>%command.full_name%</info>                  remove it
  <info>%command.full_name% --min-age=2</info>      keep only files younger than two hours

Exit codes:
  <info>0</info>  removed, nothing to remove, or a --dry-run
  <info>1</info>  --min-age is not a number of hours, some files could not be deleted (check the folder permissions), or a mistyped option or a missing argument
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Orphaned Upload Files');

        $isDryRun = $input->isOn('dry-run');
        $hours = $input->getOption('min-age');

        if ($hours !== null && (!\is_numeric($hours) || (float) $hours < 0)) {
            throw new WrongInput('--min-age takes a number of hours, 0 or more.');
        }

        $report = ConfigboxCliHelper::sweepOrphanedUploads($isDryRun, ($hours === null) ? null : (int) $hours);

        $output->facts([
            'Folder' => $report['dir'],
            'Files' => $report['scanned'],
            'Referenced' => $report['referenced'] . ' (named by a cart position, an order or a session)',
            'Too young' => $report['kept_young'] . ' (within the grace period, left alone)',
            'Orphans' => $report['orphans'] . ' (' . \number_format($report['bytes']) . ' bytes)',
        ]);
        $output->newLine();

        if ($report['orphans'] === 0) {
            $output->success('No orphaned upload files.');

            return self::DONE;
        }

        $output->items(\array_slice($report['orphan_files'], 0, self::SHOWN));

        if (\count($report['orphan_files']) > self::SHOWN) {
            $output->text('… and ' . (\count($report['orphan_files']) - self::SHOWN) . ' more.');
        }

        if ($isDryRun) {
            $output->warning($report['orphans'] . ' orphaned file(s). Run without --dry-run to remove them.');

            return self::DONE;
        }

        if ($report['removed'] < $report['orphans']) {
            $output->warning($report['removed'] . ' of ' . $report['orphans'] . ' orphaned file(s) removed; the rest could not be deleted - check the folder\'s permissions.');

            return self::FAILED;
        }

        $output->success($report['removed'] . ' orphaned upload file(s) removed.');

        return self::DONE;
    }
}
