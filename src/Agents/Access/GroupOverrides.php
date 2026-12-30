<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * What a customer group says about AI agents (`#__cbx_groups.agent_access`).
 */
class GroupOverrides
{
    /** @var array<int, string> By group */
    protected array $overrides = [];

    public function __construct(protected Database $database, protected SchemaReader $schema, protected AccessModes $modes)
    {
    }

    /**
     * @return string INHERIT or a mode; INHERIT for no group and before the column is there
     */
    #[LegacyName('ConfigboxAgentAccess::getGroupOverride')]
    public function get(int $groupId): string
    {
        if ($groupId <= 0) {
            return AccessModes::INHERIT;
        }

        if (!isset($this->overrides[$groupId])) {
            $value = AccessModes::INHERIT;

            if ($this->schema->hasColumn('#__cbx_groups', 'agent_access')) {
                $value = $this->modes->normalise((string) $this->database->getValue('SELECT `agent_access` FROM `#__cbx_groups` WHERE `id` = :id', ['id' => $groupId]));
            }

            $this->overrides[$groupId] = $value;
        }

        return $this->overrides[$groupId];
    }

    /**
     * @return string The group's title, for the cascade's label; '' for a group that is not there
     */
    public function getTitle(int $groupId): string
    {
        return (string) $this->database->getValue('SELECT `title` FROM `#__cbx_groups` WHERE `id` = :id', ['id' => $groupId]);
    }

    public function forget(): void
    {
        $this->overrides = [];
    }
}
