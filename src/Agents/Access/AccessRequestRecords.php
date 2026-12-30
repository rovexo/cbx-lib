<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * The requests for the permission to use AI agents (`#__cbx_agent_request`), as they are read: a person asks
 * while their cascade says "on request".
 *
 * A request is its row with the account's name, e-mail address, company and own level beside it, and
 * `display_name`: the person's name, or their address where the account has no name.
 */
class AccessRequestRecords
{
    /** The columns of a request that are numbers (the others are texts); none of them when the table has NULL */
    protected const NUMBERS = ['id', 'cb_user_id', 'decided_by_user_id', 'decided_in_back_office'];

    public function __construct(protected Database $database, protected SchemaReader $schema)
    {
    }

    /**
     * @return bool Whether the table is there (the migration ran)
     */
    public function isInstalled(): bool
    {
        return $this->schema->hasTable('#__cbx_agent_request');
    }

    #[LegacyName('ConfigboxAgentAccess::getRequest')]
    public function get(int $requestId): ?KenedoObject
    {
        return $this->load('r.`id` = :id', ['id' => $requestId])[0] ?? null;
    }

    /**
     * @return KenedoObject|null The request the account sent last, whatever became of it
     */
    #[LegacyName('ConfigboxAgentAccess::getLatestRequest')]
    public function getLatestOf(int $customerId): ?KenedoObject
    {
        $requests = $this->load('r.`cb_user_id` = :customer', ['customer' => $customerId]);

        return $requests ? $requests[\count($requests) - 1] : null;
    }

    /**
     * @return list<KenedoObject> Every request that waits for a decision, the oldest first
     */
    public function getPending(): array
    {
        return $this->load("r.`status` = 'pending'");
    }

    /**
     * @return int How many requests wait for a decision
     */
    public function countPending(): int
    {
        return (int) $this->database->getValue("SELECT COUNT(*) FROM `#__cbx_agent_request` WHERE `status` = 'pending'");
    }

    /**
     * @param string $where A condition on `r` (the request) and `u` (the account), written here
     * @param array<string, int|string> $values
     * @return list<KenedoObject> The oldest first; none before the table is there
     */
    protected function load(string $where, array $values = []): array
    {
        if (!$this->isInstalled()) {
            return [];
        }

        $rows = $this->database->getRows(
            'SELECT r.*, u.`billing_first_name`, u.`billing_last_name`, u.`billing_email` AS `email`, u.`billing_company_name` AS `account_company`, u.`agent_use`
            FROM `#__cbx_agent_request` AS r
            LEFT JOIN `#__cbx_users` AS u ON u.`id` = r.`cb_user_id`
            WHERE ' . $where . '
            ORDER BY r.`requested_at`, r.`id`',
            $values
        );

        $requests = [];

        foreach ($rows as $row) {
            $request = new KenedoObject();

            foreach ($row as $column => $value) {
                $request->{$column} = ($value !== null && \in_array($column, static::NUMBERS, true)) ? (int) $value : $value;
            }

            $name = \trim(\trim((string) ($row['billing_first_name'] ?? '')) . ' ' . \trim((string) ($row['billing_last_name'] ?? '')));
            $request->display_name = ($name !== '') ? $name : (string) ($row['email'] ?? '');

            $requests[] = $request;
        }

        return $requests;
    }
}
