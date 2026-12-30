<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Framework\Console\WrongInput;

/**
 * Imports the parts of the part sources.
 */
class MaterialsSyncCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:materials:sync', 'Import parts from the part sources into the materials catalogue')
            ->option('source', 'Only this part source (by id). Default: every active source, as the schedule runs them.', placeholder: 'id')
            ->option('mode', 'For one source: "full" (every part; what the source no longer delivers goes obsolete) or "incremental" (what changed). Default: full.')
            ->needs('materials:manage')
            ->withAddon('bom')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command imports the ERP's item master into the parts catalogue through the configured part sources.

Without options it runs the schedule: every active source, incrementally where the adapter supports it, and everything once a day - the same run the maintenance cleanup does on its own. With --source it runs one source, fully or incrementally.

A full run that read the whole catalogue marks the parts the source no longer delivers as obsolete; an incremental run never does, because it cannot see what disappeared. Parts are never deleted - materials rows point at them. A part typed by hand is adopted when a source delivers the same part number.

  <info>%command.full_name%</info>                          the schedule
  <info>%command.full_name% --source=3</info>               one source, every part
  <info>%command.full_name% --source=3 --mode=incremental</info>

Exit codes:
  <info>0</info>  every source imported, or there is no active source
  <info>1</info>  a source failed (its record and the log carry the error), --source or --mode is wrong, or a mistyped option or a missing argument
  <info>2</info>  Bill of materials is not part of the CBX licence (one stderr line addon_required: bom)
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Materials: Part Sources');

        $source = $input->getWholeNumber('source', 'a part source id');
        $mode = $input->getOption('mode') ?? 'full';

        if (!\in_array($mode, ['full', 'incremental'], true)) {
            throw new WrongInput('--mode is "full" or "incremental".');
        }

        $report = ConfigboxCliHelper::syncPartSources($source, $mode);

        if ($report === []) {
            $output->warning('No active part source. Add one under Materials > Part sources in the admin.');

            return self::DONE;
        }

        $rows = [];
        $failed = 0;

        foreach ($report as $entry) {
            $rows[] = [(string) $entry['id'], $entry['title'], \strtoupper($entry['status']), $entry['message']];
            $failed += ($entry['status'] !== 'ok') ? 1 : 0;
        }

        $output->table(['id' => 'Id', 'source' => 'Source', 'outcome' => 'Outcome', 'result' => 'Result'], $rows);

        if ($failed > 0) {
            $output->error($failed . ' source(s) failed. The source and the CBX log carry the error.');

            return self::FAILED;
        }

        $output->success('Every source imported.');

        return self::DONE;
    }
}
