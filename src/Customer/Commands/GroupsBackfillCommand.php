<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Commands;

use ConfigboxGroupBackfill;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Puts accounts from before the website groups into theirs.
 */
class GroupsBackfillCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:groups:backfill', 'Put the accounts into the website groups Sales partners, Direct customers and Approvers')
            ->flag('dry-run', 'List who would be put into which group, and who is uncertain, and change nothing.')
            ->needs('customers:manage')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command puts the site's accounts into the website groups of the store's setup - only where it is certain:

  Sales partners    the account works for an approved sales partner
  Direct customers  a member of a customer's company, or an account with a quote, an order or a saved address in the shop
  Approvers         an approver or administrator of a customer's company

Administrators and back-office users are never touched, and groups are only added. An account with none of the above is "uncertain": it is listed, and left alone - the setup checklist on the dashboard names them too.

  <info>%command.full_name% --dry-run</info>   list what would be done
  <info>%command.full_name%</info>             do it

Exit codes:
  <info>0</info>  done, also with --dry-run and when nothing was to do
  <info>1</info>  the run failed
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Website Groups');

        $isDryRun = $input->isOn('dry-run');

        try {
            $report = ConfigboxGroupBackfill::run($isDryRun);
        } catch (Throwable $e) {
            $output->error('The accounts could not be put into their groups: ' . $e->getMessage());

            return self::FAILED;
        }

        if ($report['groupsMissing'] !== []) {
            $output->warning('These groups are not there, so nobody is put into them: ' . \implode(', ', $report['groupsMissing']) . '. The setup checklist on the dashboard creates them.');
        }

        if ($report['accounts'] !== []) {
            $output->section($isDryRun ? 'Would be added' : 'Added');
            $output->table(['Id', 'Name', 'E-mail', 'Groups', 'Why'], \array_map(
                static fn (array $account): array => [(string) $account['id'], $account['name'], $account['email'], \implode(', ', $account['roles']), \implode('; ', $account['why'])],
                $report['accounts']
            ));
        }

        if ($report['uncertain'] !== []) {
            $output->section('Uncertain - left alone');
            $output->table(['Id', 'Name', 'E-mail'], \array_map(
                static fn (array $account): array => [(string) $account['id'], $account['name'], $account['email']],
                $report['uncertain']
            ));
        }

        $output->facts([
            'Sales partners' => $report['added']['partners'],
            'Direct customers' => $report['added']['customers'],
            'Approvers' => $report['added']['approvers'],
            'Uncertain' => \count($report['uncertain']),
            'Not touched' => $report['skipped'] . ' (administrators, back-office users, blocked accounts)',
        ]);
        $output->newLine();
        $output->success($isDryRun ? 'Nothing was changed (--dry-run).' : 'Done.');

        return self::DONE;
    }
}
