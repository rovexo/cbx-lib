<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Api\Keys\CommandPermissions;

/**
 * A command under the name it had before: it names the one of today and ends with an error code, so that a script or
 * a scheduled job that still calls it says what to change.
 */
class RetiredCommand extends Command
{
    public function __construct(protected string $name = '')
    {
    }

    public static function describe(): Description
    {
        return self::describeName('');
    }

    public static function describeName(string $name): Description
    {
        return Description::of($name, 'Has another name now')
            ->help("Says the command's new name and does nothing.\n\nExit codes:\n  1  always")
            ->hidden()
            // Whatever came with the old name, the answer is the new one
            ->takesAnything()
            ->withoutUpdates()
            ->needs(CommandPermissions::NO_KEY);
    }

    public function run(Input $input, Output $output): int
    {
        $output->errorLine(ConfigboxCliHelper::getRetiredCommandText($this->name));

        return self::FAILED;
    }
}
