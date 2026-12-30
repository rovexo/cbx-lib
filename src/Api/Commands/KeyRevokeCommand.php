<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Commands;

use ConfigboxApiTokenHelper;
use Rovexo\CbxCore\Api\Keys\ServerKey;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Ends a key.
 */
class KeyRevokeCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('cbx:key:revoke', 'End a key: it stops working on the next request')
            ->argument('id', 'The number of the key, from cbx:key:list.')
            ->needs('connections:manage')
            ->help(<<<'HELP'
The <info>%command.name%</info> command ends a key. It cannot be taken back: make a new one with <info>cbx:key:create</info>.

  <info>%command.full_name% 7</info>

The server key is not ended here but replaced: <info>cbx:key:server --reset</info>.

Exit codes:
  <info>0</info>  the key has ended
  <info>1</info>  there is no key with that number, it is the server key, or a missing argument
  <info>3</info>  the key this command runs with does not hold connections:manage
HELP);
    }

    public function __construct(protected ServerKey $serverKey)
    {
    }

    public function run(Input $input, Output $output): int
    {
        $id = (int) $input->getArgument('id');

        try {
            if ($this->serverKey->isInUse($id)) {
                $output->error('Key #' . $id . ' is the server key, which the commands run with. Replace it with cbx:key:server --reset.');

                return self::FAILED;
            }

            $result = ConfigboxApiTokenHelper::revokeAsStore($id);
        } catch (Throwable $e) {
            $output->error('Could not end key #' . $id . ': ' . $e->getMessage());

            return self::FAILED;
        }

        if (!$result['revoked']) {
            $output->note('Key #' . $id . ' did not work any more - nothing changed.');

            return self::DONE;
        }

        $output->success('Key #' . $id . ' has ended. It stops working on the next request.'
            . ($result['endedSystemAccess'] ? ' It was the key of a system access: the access has ended and the customer was told.' : ''));

        return self::DONE;
    }
}
