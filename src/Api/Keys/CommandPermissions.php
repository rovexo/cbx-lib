<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Keys;

use Rovexo\CbxCore\Framework\Console\CommandList;
use Rovexo\CbxCore\Framework\Events\Observers;

/**
 * What each command of the command line needs, as the command says it (Description::needs()). A command that says
 * nothing runs with a key that holds every permission only.
 *
 * A STORE'S OWN COMMAND names its permission the same way, in its definition (`'permission' => 'orders:view'`,
 * cli/commands.php) or with the event `onCbxCommandPermissions(array &$permissions)`.
 */
class CommandPermissions
{
    public const EVENT = 'onCbxCommandPermissions';

    /** Any key that works will do */
    public const ANY_KEY = '*';

    /** The command asks by itself what it runs */
    public const ASKS_ITSELF = '?';

    /** Runs without a key: it is how a lost key is replaced */
    public const NO_KEY = '-';

    public function __construct(protected CommandList $commands = new CommandList())
    {
    }

    /**
     * @param string $command With or without its prefix: `configbox:cache:clear`, `cbx:key:list`, `cache:clear`
     * @return string|null A permission or one of the constants; null for a command nobody declared
     */
    public function get(string $command): ?string
    {
        $name = $this->shorten($command);
        $permissions = $this->getAll();

        return $permissions[$name] ?? (\str_starts_with($name, 'custom:') ? self::ASKS_ITSELF : null);
    }

    /**
     * @return array<string, string> The names without `configbox:` or `cbx:` => what the command needs
     */
    public function getAll(): array
    {
        $permissions = [];

        foreach ($this->commands->getAll() as $name => $command) {
            if ($command->description->getPermission() !== '') {
                $permissions[$this->shorten($name)] = $command->description->getPermission();
            }
        }

        Observers::triggerEvent(self::EVENT, [&$permissions]);

        return \array_filter($permissions, '\\is_string');
    }

    protected function shorten(string $command): string
    {
        return (string) \preg_replace('/^(configbox|cbx):/', '', $command);
    }
}
