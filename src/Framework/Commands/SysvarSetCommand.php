<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Sets a system variable.
 */
class SysvarSetCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:sysvar:set', 'Write one internal system variable - for support and recovery only')
            ->argument('key', 'The system variable to write, e.g. failed_update_detected (configbox:sysvar:list shows them all).')
            ->argument('value', 'The value to store (stored as a string).')
            ->needs('system:manage')
            ->help(<<<'HELP'
The <info>%command.name%</info> command sets a CBX system variable.

  <info>%command.full_name% last_cleanup ""</info>

<comment>Caution:</comment> system-vars are internal bookkeeping. A wrong value (e.g. a bogus latest_update_version) can change how CBX behaves on the next init. This is meant for support and recovery, not routine configuration — use <info>configbox:config:set</info> for admin settings.

For the migration-related vars, prefer the purpose-built commands over raw writes: <info>configbox:migrate:unblock</info> clears <comment>failed_update_detected</comment> (and the recorded failure details, with an explanation first), and its <info>--skip-version</info> moves <comment>latest_update_version</comment> safely (format-checked, confirmed).

Exit codes:
  <info>0</info>  the value is stored
  <info>1</info>  it could not be stored, or a mistyped option or a missing argument
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $key = $input->getArgument('key');
        $value = $input->getArgument('value');

        try {
            ConfigboxCliHelper::setSystemVar($key, $value);
        } catch (Throwable $e) {
            $output->error('Could not set system-var "' . $key . '": ' . $e->getMessage());

            return self::FAILED;
        }

        $output->success('Set system-var "' . $key . '" = "' . $value . '".');

        return self::DONE;
    }
}
