<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Removes entries of the agents' activity that are older than the settings keep them.
 */
class AgentLogPruneCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:agentlog:prune', 'Remove the agent activity entries older than the store keeps them')
            ->flag('dry-run', 'Report how many entries would be removed and exit without removing anything.')
            ->option('days', 'Keep entries of the last this many days instead of what the settings say (0 = keep everything).')
            ->option('detail-days', 'Keep the finest entries (single selections, previews, reads) this many days instead of what the settings say (0 = as long as the rest).', placeholder: 'days')
            ->needs('system:manage')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command removes entries from the agent activity log - the list of what AI assistants did in this store, which the back office reads under "Agent activity" and each customer reads in their account.

How long entries are kept is a store setting (Settings, group "Customers' AI Assistants"):

  Keep agent activity for this many days                           default 90, 0 = for good
  Keep single selections and what was looked at for this many days default 14, 0 = as long as the rest

The finest entries are never kept longer than the rest. Quotes and orders are not touched: the log is a record of what was done, not the documents themselves.

The maintenance cleanup runs the same pruning on its schedule, so a store normally needs no cron entry for this. Run it by hand after shortening the retention, or with <info>--dry-run</info> to see what a setting would remove.

  <info>%command.full_name% --dry-run</info>                 report what would be removed
  <info>%command.full_name%</info>                           remove it
  <info>%command.full_name% --days=30</info>                 keep the last 30 days, this once
  <info>%command.full_name% --days=0 --detail-days=7</info>  keep everything but the finest entries past a week

Exit codes:
  <info>0</info>  done, also when there was nothing to remove and with --dry-run
  <info>1</info>  --days or --detail-days is not a whole number, the entries could not be removed, or a mistyped option or a missing argument
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Agent Activity');

        $isDryRun = $input->isOn('dry-run');
        $days = $input->getWholeNumber('days', 'a whole number of days, 0 or more');
        $detailDays = $input->getWholeNumber('detail-days', 'a whole number of days, 0 or more');

        try {
            $report = ConfigboxCliHelper::pruneAgentLog($isDryRun, $days, $detailDays);
        } catch (Throwable $e) {
            $output->error('The agent activity could not be pruned: ' . $e->getMessage());

            return self::FAILED;
        }

        $output->facts([
            'Kept for' => $report['days'] ? $report['days'] . ' days' : 'good (no limit)',
            'Finest entries' => $report['detailDays'] ? $report['detailDays'] . ' days' : 'as long as the rest',
            'Past the limit' => $report['expired'],
            'Finest, past it' => $report['expiredDetail'],
        ]);
        $output->newLine();

        $due = $report['expired'] + $report['expiredDetail'];

        if ($due === 0) {
            $output->success('Nothing to remove. ' . $report['remaining'] . ' entries in the log.');
        } elseif ($isDryRun) {
            $output->warning($this->count($due) . ' would be removed. Run without --dry-run to remove them.');
        } else {
            $output->success($this->count($report['removed']) . ' removed, ' . $report['remaining'] . ' kept.');
        }

        return self::DONE;
    }

    protected function count(int $entries): string
    {
        return $entries . ' entr' . ($entries === 1 ? 'y' : 'ies');
    }
}
