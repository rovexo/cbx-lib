<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Commands;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Framework\Platform\Check\CheckResult;
use Rovexo\CbxCore\Framework\Platform\Check\ContractChecks;

/**
 * Whether the host this runs on gives CBX what it needs from it, asked of the real host.
 */
class PlatformCheckCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:platform:check', 'Check that this website system gives CBX what it needs from it')
            ->flag('without-database', 'Do not connect to the database.')
            ->flag('all', 'List what is right too, not only what is not.')
            ->needs('system:view')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command asks the website system CBX runs in for everything CBX needs from it - folders, addresses, languages, accounts, the database - and compares the answers with what CBX counts on. It changes nothing.

  <info>%command.full_name%</info>          name what is not right
  <info>%command.full_name% --all</info>    every single check

Run it after an update of the website system, and when you connect CBX to a system of your own.

Exit codes:
  <info>0</info>  everything that was checked is right; what this system does not have is named and is no fault
  <info>1</info>  something is not as CBX needs it, or a mistyped option
HELP);
    }

    public function __construct(protected ContractChecks $checks)
    {
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Website System');

        $results = $this->checks->run(Cbx::container(), !$input->isOn('without-database'));
        $failed = \array_filter($results, static fn (CheckResult $result): bool => $result->hasFailed());
        $skipped = \array_filter($results, static fn (CheckResult $result): bool => $result->passed === null);
        $shown = $input->isOn('all') ? $results : [...$failed, ...$skipped];

        if ($shown !== []) {
            $output->table(['part' => 'Part', 'what has to be' => 'What has to be', 'result' => 'Result', 'found' => 'Found'], \array_map(static fn (CheckResult $result): array => [
                $result->contract,
                $result->what,
                match ($result->passed) {
                    true => 'right',
                    false => 'WRONG',
                    null => 'not checked',
                },
                $result->detail,
            ], $shown));
        }

        $right = \count($results) - \count($failed) - \count($skipped);
        $output->facts(['Right' => $right, 'Wrong' => \count($failed), 'Not checked' => \count($skipped)]);
        $output->newLine();

        if ($failed !== []) {
            $output->error(\count($failed) . ' of ' . \count($results) . ' checks found something that is not as CBX needs it.');

            return self::FAILED;
        }

        $output->success('This website system gives CBX what it needs.');

        return self::DONE;
    }
}
