<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Checks the store's customization folder against this version.
 */
class CustomizationCheckCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:customization:check', 'Check that the customization folder fits this version of CBX')
            ->option('dir', 'Another customization folder to check, instead of this site\'s.')
            ->flag('notes', 'Also list what still works under an old name.')
            ->flag('json', 'The findings as JSON, for comparing two versions.')
            ->needs('system:view')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command reads the customization folder and the component as source and says what in the folder no longer fits. Nothing of the folder is loaded or run, so a folder that would stop the site can be checked - before an update goes live, on a copy.

  <info>error</info>    stops working with this version: a method that is gone, a signature that no longer fits
  <info>warning</info>  works now and will not with a later version, or hides something new of the component
  <info>note</info>     works under an old name that has a new one (listed with --notes)

  <info>%command.full_name%</info>                    this site's customization folder
  <info>%command.full_name% --notes</info>            with the notes
  <info>%command.full_name% --dir=/path/to/folder</info>   another folder, against this site's component
  <info>%command.full_name% --json</info>             the findings as JSON

Exit codes:
  <info>0</info>  no errors
  <info>1</info>  errors (named in the output), or the folder is not there
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $report = ConfigboxCliHelper::checkCustomization($input->getOption('dir'));

        if ($input->isOn('json')) {
            $output->data(\json_encode($report->getFindings(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        } else {
            $output->title('CBX — Customization Folder');
            $output->lines(ConfigboxCliHelper::describeCustomizationCheck($report, $input->isOn('notes')));
        }

        return $report->hasErrors() ? self::FAILED : self::DONE;
    }
}
