<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * What a person's own account says about AI agents (`#__cbx_users.agent_use`): the most specific level
 * of the cascade. Changing it is AccountUseChanges.
 */
class AccountUses
{
    public const USE_DEFAULT = AccessModes::INHERIT;
    public const USE_ENABLED = AccessModes::EVERYONE;
    public const USE_ON_REQUEST = AccessModes::ON_REQUEST;
    public const USE_BLOCKED = AccessModes::NONE;

    /** @var array<int, string> By customer */
    protected array $uses = [];

    public function __construct(protected Database $database, protected SchemaReader $schema, protected AccessModes $modes)
    {
    }

    /**
     * @return array<string, string> What an account can be set to => label
     */
    #[LegacyName('ConfigboxAgentAccess::getUseChoices')]
    public function getChoices(): array
    {
        return $this->modes->getOverrideChoices();
    }

    /**
     * @return string INHERIT or a mode; INHERIT for nobody and before the column is there
     */
    #[LegacyName('ConfigboxAgentAccess::getAccountUse')]
    public function get(int $customerId): string
    {
        if ($customerId <= 0) {
            return self::USE_DEFAULT;
        }

        if (!isset($this->uses[$customerId])) {
            $use = self::USE_DEFAULT;

            if ($this->schema->hasColumn('#__cbx_users', 'agent_use')) {
                $use = $this->modes->normalise((string) $this->database->getValue('SELECT `agent_use` FROM `#__cbx_users` WHERE `id` = :id', ['id' => $customerId]));
            }

            $this->uses[$customerId] = $use;
        }

        return $this->uses[$customerId];
    }

    /**
     * Stores what the account says and keeps it for the request.
     *
     * @param string $use INHERIT or a mode, already made one of the four words
     */
    public function store(int $customerId, string $use): void
    {
        $this->database->run('UPDATE `#__cbx_users` SET `agent_use` = :use WHERE `id` = :id', ['use' => $use, 'id' => $customerId]);
        $this->uses[$customerId] = $use;
    }

    /**
     * Forgets what was read for one account: the next question reads the table.
     */
    public function forgetOf(int $customerId): void
    {
        unset($this->uses[$customerId]);
    }

    public function forget(): void
    {
        $this->uses = [];
    }
}
