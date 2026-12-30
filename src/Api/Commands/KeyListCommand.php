<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Commands;

use Rovexo\CbxCore\Api\Keys\KeyCommands;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\CommandLine;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Lists the keys, never their secrets.
 */
class KeyListCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('cbx:key:list', 'List the keys: what each may do, for whom, and when it was last used')
            ->flag('all', 'Also the keys that were revoked or have expired.')
            ->formats()
            ->needs('connections:view')
            ->help(<<<'HELP'
The <info>%command.name%</info> command lists the keys that work, and with <info>--all</info> the ended ones too.

  <info>%command.full_name%</info>

<comment>No key is shown</comment> - CBX keeps only a fingerprint. A personal key "without rights" does nothing at the moment, because its owner may not open CBX any more.

Related: <info>cbx:key:create</info> makes one, <info>cbx:key:revoke</info> ends one.

Exit codes:
  <info>0</info>  the list is printed, also when there is no key
  <info>1</info>  the keys could not be read, or a mistyped option
  <info>3</info>  the key this command runs with does not hold connections:view
HELP);
    }

    public function __construct(protected KeyCommands $keys, protected CommandLine $commandLine)
    {
    }

    public function run(Input $input, Output $output): int
    {
        $format = $input->getFormat();
        $keys = $this->keys->getList($input->isOn('all'));

        if ($format === 'table' && $keys === []) {
            $output->text('There is no key. "' . $this->commandLine->write('cbx:key:create') . '" makes one.');

            return self::DONE;
        }

        $output->rows($format, [
            'id' => '#',
            'name' => 'Name',
            'kind' => 'Kind',
            'for' => 'For',
            'permissions' => 'Permissions',
            'state' => 'State',
            'expires' => 'Expires (UTC)',
            'lastUsed' => 'Last used (UTC)',
        ], $keys, [], ['permissions' => 44]);

        return self::DONE;
    }
}
