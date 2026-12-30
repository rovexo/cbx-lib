<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff;

use Rovexo\CbxCore\Api\Keys\KeyHolder;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The personal keys people have, for the Permissions screen.
 */
class PersonKeys
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @return array<int, int> Account => how many keys that work
     */
    public function count(): array
    {
        $counts = [];

        foreach ($this->find('') as $key) {
            $owner = $key->int('owner_account_id');
            $counts[$owner] = ($counts[$owner] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * @return list<Row> id, name, owner_account_id, last_used, holds_everything, scopes
     */
    public function getOf(int $accountId): array
    {
        return $this->find(' AND `owner_account_id` = :owner', ['owner' => $accountId]);
    }

    /**
     * @param array<string, int> $values
     * @return list<Row>
     */
    protected function find(string $where, array $values = []): array
    {
        $rows = $this->database->getRows('
        SELECT `id`, `name`, `owner_account_id`, `last_used`, `holds_everything`, `scopes` FROM `#__cbx_api_tokens`
        WHERE `kind` = :kind AND `revoked` = 0 AND (`expires` IS NULL OR `expires` > :now)' . $where . '
        ORDER BY `name` ASC, `id` ASC', ['kind' => KeyHolder::PERSONAL, 'now' => \gmdate('Y-m-d H:i:s')] + $values);

        return \array_map(static fn (array $row): Row => new Row($row), \array_values($rows));
    }
}
