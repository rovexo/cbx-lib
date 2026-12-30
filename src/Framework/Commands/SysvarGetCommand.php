<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Prints a system variable.
 */
class SysvarGetCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:sysvar:get', 'Print one internal system variable (bookkeeping, not a setting)')
            ->argument('key', 'The system variable to read, e.g. latest_update_version (configbox:sysvar:list shows them all).')
            ->needs('system:view')
            ->help(<<<'HELP'
The <info>%command.name%</info> command prints the value of a CBX system variable (raw, on stdout, so it can be captured in a script). Prints nothing and exits 1 if the key does not exist.

  <info>%command.full_name% latest_update_version</info>

System-vars are internal bookkeeping. For admin settings use <info>configbox:config:get</info>.

Exit codes:
  <info>0</info>  the value is printed
  <info>1</info>  there is no such system variable, or a mistyped option or a missing argument
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $key = $input->getArgument('key');
        $value = ConfigboxCliHelper::getSystemVar($key);

        if ($value === null) {
            $output->error('No system-var "' . $key . '".');

            return self::FAILED;
        }

        $output->data($value);

        return self::DONE;
    }
}
