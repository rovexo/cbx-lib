<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Checks that no two translatable fields share a language type.
 */
class StringsCheckCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:strings:check', 'Check that every translatable field has a language type of its own')
            ->flag('list', 'Also list every language type in use and the field it belongs to.')
            ->needs('system:view')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command loads every model of the component and of the customization folder, reads its fields (getProperties(), a store's own fields included) and collects the language type (langType) of each translatable one.

A translatable text is stored in #__cbx_strings under its field's language type and the record's id. Two fields with one type write into the same rows wherever their records' ids meet, and saving one deletes or overwrites the other. Each translatable field needs a type of its own.

  <info>%command.full_name%</info>          fail on a type two fields share
  <info>%command.full_name% --list</info>   and list every type in use

Exit codes:
  <info>0</info>  every translatable field has a type of its own
  <info>1</info>  a type is shared by two or more fields (named in the output), or a mistyped option
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Language Types of the Translatable Fields');

        $result = ConfigboxCliHelper::getLangTypeClashes();
        $output->lines(ConfigboxCliHelper::describeLangTypeClashes($result, $input->isOn('list')));

        return ($result['clashes'] !== []) ? self::FAILED : self::DONE;
    }
}
