<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\CommandLine;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Framework\Console\WrongInput;
use Throwable;

/**
 * Lifts the stop after an update of the database failed.
 */
class MigrateUnblockCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:migrate:unblock', 'Lift the freeze a failed database update leaves, so updates can run again')
            ->option('skip-version', 'Also move the version pointer to this version, so that script and everything below it counts as applied WITHOUT running. Only for a script whose effect is already in the schema.', placeholder: 'version')
            ->option('track', 'Which version pointer --skip-version applies to: "core" or "customization".', 'core')
            ->flag('dry-run', 'Report the block and what would be changed, then exit without changing anything.')
            ->needs('system:manage')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command lifts the freeze that a failed migration puts on the update system.

After an update script throws, CBX sets <comment>failed_update_detected</comment> and refuses to run any further migration — deliberately, because the schema is half-migrated and piling more scripts on top makes it worse. Nothing clears that automatically.

Show what is blocking, without changing anything:

  <info>%command.full_name% --dry-run</info>

Fix the cause first, then clear the freeze and apply:

  <info>%command.full_name%</info>
  <info>%call configbox:migrate%</info>

If a script genuinely cannot be made to pass — its effect is already in the schema, or it does not apply to this install — skip it by moving the version pointer. The script never runs:

  <info>%command.full_name% --skip-version=3.6.2</info>

<comment>--skip-version is a loaded gun.</comment> Every script at or below that version is marked applied. If the schema does not actually match, later migrations fail in more confusing ways. Prefer fixing the script.

Related: <info>configbox:migrate --status</info> (what is pending), <info>configbox:migrate -v</info> (full failure detail).

Exit codes:
  <info>0</info>  unblocked, nothing was blocked, a --dry-run, or you answered no at the prompt
  <info>1</info>  --track is not core or customization, the freeze could not be lifted (e.g. a malformed --skip-version), or a mistyped option or a missing argument
HELP);
    }

    public function __construct(protected CommandLine $commandLine)
    {
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Unblock Migrations');

        $skipVersion = $input->getOption('skip-version');
        $track = $input->getText('track');

        if (!\in_array($track, ['core', 'customization'], true)) {
            throw new WrongInput('--track must be "core" or "customization", got "' . $track . '".');
        }

        // What is about to be cleared, before anything is
        $status = ConfigboxCliHelper::getMigrationStatus();
        $output->lines(ConfigboxCliHelper::describeMigrationStatus($status));

        if ($status['lock_held']) {
            $output->warning('A migration run is in progress right now (the update lock is held). Wait for it to finish '
                . 'before clearing anything — this is not a stuck state.');
        }

        if (!$status['frozen'] && $skipVersion === null) {
            $output->success('Nothing to unblock: updates are not frozen.');

            return self::DONE;
        }

        $this->showLog($output);

        if ($skipVersion !== null) {
            $output->warning('About to set the ' . $track . ' version pointer to "' . $skipVersion . '". Every update '
                . 'script at or below that version will count as applied and will NEVER run. Only proceed '
                . 'if the schema already reflects what those scripts do.');
        }

        if ($input->isOn('dry-run')) {
            $output->note('--dry-run: nothing was changed.');

            return self::DONE;
        }

        // Where nobody can answer the options are the decision
        if ($input->isInteractive() && !$output->confirm(
            ($skipVersion !== null) ? 'Clear the freeze AND skip to version ' . $skipVersion . '?' : 'Clear the failed-update freeze?',
            false
        )) {
            $output->note('Aborted; nothing was changed.');

            return self::DONE;
        }

        return $this->unblock($skipVersion, $track, $output);
    }

    protected function showLog(Output $output): void
    {
        $log = ConfigboxCliHelper::getUpgradeLogTail(20);

        if ($log['lines'] === []) {
            return;
        }

        $output->section('Migration log (tail) — ' . $log['path']);

        foreach ($log['lines'] as $line) {
            $output->text($line);
        }
    }

    protected function unblock(?string $skipVersion, string $track, Output $output): int
    {
        try {
            $result = ConfigboxCliHelper::unblockMigrations(true, $skipVersion, $track);
        } catch (Throwable $e) {
            $output->error('Could not unblock: ' . $e->getMessage());

            return self::FAILED;
        }

        if ($result['was_frozen']) {
            $output->text('Cleared the failed-update freeze'
                . (($result['failed_script'] ?? '') !== '' ? ' (failed script: ' . $result['failed_script'] . ')' : '') . '.');
        }

        if ($result['new_version'] !== null) {
            $output->text('Moved the ' . $track . ' version pointer: ' . ($result['previous_version'] ?? '(none)') . ' → ' . $result['new_version'] . '.');
        }

        $output->success('Migrations are unblocked.');
        $output->note('Now run: ' . $this->commandLine->write('configbox:migrate'));

        return self::DONE;
    }
}
