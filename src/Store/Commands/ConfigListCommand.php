<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Lists the settings.
 */
class ConfigListCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:config:list', 'List the CBX settings with their type, value and whether the CLI can set them')
            ->option('language', 'Language tag for translatable values, e.g. en-GB (defaults to the current language).', null, 'l', placeholder: 'tag')
            ->flag('editable-only', 'Show only settings that can be set from the CLI.')
            ->formats()
            ->needs('settings:view')
            ->help(<<<'HELP'
The <info>%command.name%</info> command lists every CBX setting with its type, whether it is editable from the CLI (and if not, why), and its current value.

  <info>%command.full_name%</info>
  <info>%command.full_name% --editable-only --language=de-DE</info>

Editable settings (scalar string/boolean/dropdown/join, or translatable) can be changed with <info>configbox:config:set</info>. Non-editable rows are layout, sub-listings, multi-select, file-backed, or hidden settings — manage those in the admin UI.

Exit codes:
  <info>0</info>  the list is printed
  <info>1</info>  the settings could not be read, or a mistyped option or a missing argument
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $format = $input->getFormat();
        $rows = $this->getRows(ConfigboxCliHelper::listConfig($input->getText('language')), $input->isOn('editable-only'));

        if ($format === 'table') {
            $output->title('CBX — Settings');
        }

        $output->rows($format, ['setting' => 'Setting', 'type' => 'Type', 'editable' => 'Editable', 'value' => 'Value'], $rows, ['value' => 60]);

        if ($format === 'table' && !$output->isReadByProgram()) {
            $output->text(\count($rows) . ' setting(s) shown.');
        }

        return self::DONE;
    }

    /**
     * Scripts read these names, and an empty text where a setting has no value.
     *
     * @param array<array{name: string, type: string, editable: bool, reason: string, value: ?string}> $settings
     * @return list<array{setting: string, type: string, editable: string, value: string}>
     */
    protected function getRows(array $settings, bool $isEditableOnly): array
    {
        $rows = [];

        foreach ($settings as $setting) {
            if ($setting['editable'] || !$isEditableOnly) {
                $rows[] = [
                    'setting' => $setting['name'],
                    'type' => $setting['type'],
                    'editable' => $setting['editable'] ? 'yes' : 'no (' . $setting['reason'] . ')',
                    'value' => (string) $setting['value'],
                ];
            }
        }

        return $rows;
    }
}
