<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Prints a setting.
 */
class ConfigGetCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:config:get', 'Print the value of one CBX setting')
            ->argument('key', 'The setting name (see configbox:config:list).')
            ->option('language', 'Language tag for a translatable setting, e.g. en-GB (defaults to the current language).', null, 'l', placeholder: 'tag')
            ->needs('settings:view')
            ->help(<<<'HELP'
The <info>%command.name%</info> command prints a CBX setting's current value (raw, on stdout, so it is scriptable).

  <info>%command.full_name% weightunits</info>
  <info>%command.full_name% blocktitle_cart --language=de-DE</info>

Use <info>configbox:config:list</info> to see the available settings and which are editable.

Exit codes:
  <info>0</info>  the value is printed (an empty line for an empty value)
  <info>1</info>  there is no such setting or it cannot be read, or a mistyped option or a missing argument
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        // Nothing but the value, so that a script can take it; an empty line for an empty one
        $output->data((string) ConfigboxCliHelper::getConfig($input->getArgument('key'), $input->getText('language')));

        return self::DONE;
    }
}
