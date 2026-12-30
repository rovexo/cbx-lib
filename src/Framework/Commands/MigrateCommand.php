<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\CommandLine;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Applies the updates of the database, or says which wait.
 */
class MigrateCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:migrate', 'Apply the CBX database updates that have not run yet (--status to only report)')
            ->flag('clear-failed-flag', 'Clear a stuck "failed update" flag from a previous failed run before applying updates.')
            ->flag('status', 'Report which migrations are outstanding and exit without applying anything.')
            ->needs('system:manage')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command applies every CBX update script that has not run yet, for both the core track and the customization track, and records the installed version in #__cbx_system_vars. It is safe to run repeatedly — already-applied scripts are skipped.

  <info>%command.full_name%</info>

CBX tracks its own schema version in #__cbx_system_vars, so the version the website system shows for its extension says nothing about whether CBX migrations are outstanding. Use <info>--status</info> to see what is pending without applying anything:

  <info>%command.full_name% --status</info>

If a previous update failed, CBX freezes further updates behind a <comment>failed_update_detected</comment> flag. Fix the cause, then re-run with <info>--clear-failed-flag</info> to clear it and proceed:

  <info>%command.full_name% --clear-failed-flag</info>

Or lift the freeze as its own, explained step with <info>%call configbox:migrate:unblock%</info> (shows which script failed and why, prompts before clearing; <info>--dry-run</info> to only look).

When a script fails, this command prints the failing script, the exception chain and the tail of the migration log (<comment>logs/configbox/configbox_upgrade_errors.log</comment>). Add <info>-v</info> for the full stack trace.

Exit codes:
  <info>0</info>  applied, or nothing was pending (with --status: nothing is pending)
  <info>1</info>  a script failed, updates are frozen, another process holds the update lock, with --status something is pending or frozen, or a mistyped option or a missing argument
HELP);
    }

    public function __construct(protected CommandLine $commandLine)
    {
    }

    public function run(Input $input, Output $output): int
    {
        if ($input->isOn('status')) {
            $output->title('CBX — Migration Status');

            $status = ConfigboxCliHelper::getMigrationStatus();
            $output->lines(ConfigboxCliHelper::describeMigrationStatus($status));
            $isOpen = $status['pending_core'] !== [] || $status['pending_customization'] !== [] || $status['frozen'] || $status['fresh_install'];

            // So that a deploy script can stop on it
            return $isOpen ? self::FAILED : self::DONE;
        }

        $output->title('CBX — Apply Migrations');

        try {
            $result = ConfigboxCliHelper::applyMigrations($input->isOn('clear-failed-flag'));
        } catch (Throwable $e) {
            $this->explain($e, $output);

            return self::FAILED;
        }

        $output->lines(ConfigboxCliHelper::describeMigrationResult($result));

        return $result['ran'] ? self::DONE : self::FAILED;
    }

    /**
     * The tables are half way between two versions now, and no further update runs: everything that is known about
     * the script that broke, and not the outermost message alone.
     */
    protected function explain(Throwable $failure, Output $output): void
    {
        $about = ConfigboxCliHelper::getMigrationFailureDiagnostics($failure);

        $output->error((($about['failed_script'] ?? '') !== '')
            ? 'Migration script "' . $about['failed_script'] . '" failed: ' . $failure->getMessage()
            : 'A migration failed: ' . $failure->getMessage());

        if ($about['exception'] !== []) {
            // The innermost one is the cause (what the database said), the outer one often says little
            $output->section('Exception chain');

            foreach ($about['exception'] as $depth => $one) {
                $indent = \str_repeat('  ', $depth);
                $output->text(($depth > 0 ? $indent . '↳ caused by ' : '') . $one['class'] . ': ' . $one['message']);
                $output->text($indent . '  at ' . $one['file'] . ':' . $one['line']);
            }
        }

        if ($output->isVerbose()) {
            $output->section('Stack trace');
            $output->text($about['trace']);
        } else {
            $output->note('Re-run with ' . $this->commandLine->getVerboseOption() . ' for the stack trace.');
        }

        if ($about['log']['lines'] !== []) {
            $output->section('Migration log (tail) — ' . $about['log']['path']);

            foreach ($about['log']['lines'] as $line) {
                $output->text($line);
            }
        } elseif (!$about['log']['exists']) {
            $output->note('No migration log yet at ' . $about['log']['path']);
        }

        $output->note('Updates are now FROZEN (failed_update_detected) so nothing runs on a half-migrated schema. '
            . 'Fix the cause, then: ' . $this->commandLine->write('configbox:migrate:unblock'));
    }
}
