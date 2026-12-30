<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Changes a setting.
 */
class ConfigSetCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:config:set', 'Change one CBX setting, checked exactly like a save in the admin')
            ->argument('key', 'The setting name (see configbox:config:list).')
            ->argument('value', 'The new value as it is stored: a number, a text, the key of a choice, or 1 and 0 for on and off (configbox:config:list shows the current values).')
            ->option('language', 'Language tag for a translatable setting, e.g. en-GB (defaults to the current language).', null, 'l', placeholder: 'tag')
            ->needs('settings:manage')
            ->help(<<<'HELP'
The <info>%command.name%</info> command sets a CBX setting. The value is validated through the same model validation the admin form uses; if validation fails the command reports the errors and changes nothing.

  <info>%command.full_name% weightunits kg</info>
  <info>%command.full_name% blocktitle_cart "Warenkorb" --language=de-DE</info>

Only editable settings can be set (scalar string/boolean/dropdown/join, or translatable). Layout, sub-listing, multi-select, file and hidden settings are rejected — run <info>configbox:config:list</info> to see which settings are editable.

Exit codes:
  <info>0</info>  the setting is saved
  <info>1</info>  there is no such setting, it cannot be set from the CLI, or the value did not pass the check - nothing was changed; or a mistyped option or a missing argument
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $key = $input->getArgument('key');
        $value = $input->getArgument('value');
        $language = $input->getText('language');

        ConfigboxCliHelper::setConfig($key, $value, $language);

        $output->success('Set setting "' . $key . ($language !== '' ? ' [' . $language . ']' : '') . '" = "' . $value . '".');

        return self::DONE;
    }
}
