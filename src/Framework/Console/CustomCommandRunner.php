<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

use Rovexo\CbxCore\Api\Keys\CommandGate;
use RuntimeException;
use Throwable;

/**
 * Runs one of the commands a store writes in `cli/commands.php`, whichever name it was called by.
 *
 * @phpstan-import-type Definition from CustomCommands
 */
class CustomCommandRunner
{
    public function __construct(protected CommandGate $gate)
    {
    }

    /**
     * The callback prints its own output and may return an exit code; nothing counts as 0.
     *
     * @param Definition $definition
     * @param array<int, string> $arguments The words after the command's name
     * @param array<string, string|bool> $options `--format=csv` is a text, `--all` is true
     * @return int The exit code
     * @throws Throwable What the callback throws, and when the key does not hold the command's permission
     */
    public function run(array $definition, array $arguments, array $options): int
    {
        $refusal = $this->gate->getRefusalFor(
            'configbox:custom:' . $definition['name'],
            ($definition['permission'] !== '') ? $definition['permission'] : null
        );

        if ($refusal !== null) {
            throw new RuntimeException($refusal);
        }

        $result = ($definition['callback'])($arguments, $options);

        return \is_int($result) ? $result : 0;
    }
}
