<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Commands;

use Rovexo\CbxCore\Api\Keys\CommandPermissions;
use Rovexo\CbxCore\Api\Keys\ServerKey;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Says whether the server key works, which commands without CBX_KEY run with, or replaces it.
 */
class KeyServerCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('cbx:key:server', 'Check the server key, or replace it with --reset')
            ->flag('reset', 'Make a new server key with every permission; the old one stops working.')
            ->needs(CommandPermissions::NO_KEY)
            ->help(<<<'HELP'
Every command runs with a key: the one in the environment variable <info>CBX_KEY</info>, or the <info>server key</info> of this installation. The server key is kept in a file in CBX's private data folder. The API refuses it.

  <info>%command.full_name%</info>            says whether it works
  <info>%command.full_name% --reset</info>    makes a new one

Reset it when the file is lost, when the database was copied from another site, or when somebody saw the key. This command works without a key, and every reset is logged. A new server key holds every permission.

The key itself is not shown. Only the users of this server who may read the file can use it.

Exit codes:
  <info>0</info>  the server key works, or a new one was made
  <info>1</info>  it does not work, or the file could not be written
HELP);
    }

    public function __construct(protected ServerKey $serverKey)
    {
    }

    public function run(Input $input, Output $output): int
    {
        if ($input->isOn('reset')) {
            $output->success('The server key was replaced: it is key #' . $this->serverKey->reset() . ' now, with every permission.');

            return self::DONE;
        }

        if (!$this->serverKey->wasMade()) {
            $this->serverKey->makeFirst();
        }

        $key = $this->serverKey->find();

        if ($key === null) {
            $output->error('The server key does not work: its file is missing or cannot be read, or it belongs to another database. Make a new one with --reset.');

            return self::FAILED;
        }

        $permissions = ($key->int('holds_everything') === 1) ? 'every permission' : \str_replace(',', ', ', $key->string('scopes'));
        $output->success('The server key works: it is key #' . $key->int('id') . ', with ' . $permissions . '.');

        return self::DONE;
    }
}
