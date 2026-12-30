<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Lists the system variables.
 */
class SysvarListCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:sysvar:list', 'List the internal system variables (bookkeeping, not settings)')
            ->formats()
            ->needs('system:view')
            ->help(<<<'HELP'
The <info>%command.name%</info> command lists every key/value in the CBX system-vars store.

  <info>%command.full_name%</info>

Exit codes:
  <info>0</info>  the list is printed
  <info>1</info>  A mistyped option or a missing argument
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $format = $input->getFormat();
        $rows = [];

        foreach (ConfigboxCliHelper::listSystemVars() as $key => $value) {
            $rows[] = ['key' => (string) $key, 'value' => (string) $value];
        }

        if ($format === 'table') {
            $output->title('CBX — System Vars');
        }

        if ($format === 'table' && $rows === []) {
            $output->note('No system-vars are set.');

            return self::DONE;
        }

        // Some values are long, a licence for one: whole only in the forms for a script
        $output->rows($format, ['key' => 'Key', 'value' => 'Value'], $rows, ['value' => 80]);

        return self::DONE;
    }
}
