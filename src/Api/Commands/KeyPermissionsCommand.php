<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Commands;

use ConfigboxApiTokenHelper;
use Rovexo\CbxCore\Api\Keys\CommandPermissions;
use Rovexo\CbxCore\Api\Keys\KeyCommands;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Lists the permissions a key can hold.
 */
class KeyPermissionsCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('cbx:key:permissions', 'List the permissions a key can hold, the presets, and what the current key may do')
            ->flag('json', 'As JSON.')
            ->needs(CommandPermissions::ANY_KEY)
            ->help(<<<'HELP'
The <info>%command.name%</info> command prints the permissions a key can hold, from the same place that checks them.

  <info>%command.full_name%</info>

A permission is <info>area:level</info>. Manage includes view, and no area includes another. The rights to decide, to price quotes, to export personal data and to write PHP code are in no preset.

Exit codes:
  <info>0</info>  printed
  <info>1</info>  a mistyped option
  <info>3</info>  there is no key that works
HELP);
    }

    public function __construct(protected KeyCommands $keys)
    {
    }

    public function run(Input $input, Output $output): int
    {
        $descriptions = ConfigboxApiTokenHelper::getScopeDescriptions();
        $presets = ConfigboxApiTokenHelper::getPresets();
        $held = $this->keys->getHeld();

        if ($input->isOn('json')) {
            $output->data(\json_encode(
                ['permissions' => $descriptions, 'presets' => $presets, 'held' => $held],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            ));

            return self::DONE;
        }

        $rows = [];

        foreach ($descriptions as $permission => $description) {
            $rows[] = [$permission, \in_array($permission, $held, true) ? 'yes' : '', $description];
        }

        $output->table(['permission' => 'Permission', 'this key' => 'This key', 'what it allows' => 'What it allows'], $rows, [2 => 80]);

        $rows = [];

        foreach ($presets as $name => $preset) {
            $rows[] = [$name, \implode(', ', $preset['scopes'])];
        }

        $output->table(['preset' => 'Preset', 'permissions' => 'Permissions'], $rows, [1 => 100]);

        return self::DONE;
    }
}
