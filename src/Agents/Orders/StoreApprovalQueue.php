<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Orders;

use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerIdentity;

/**
 * The agents' orders that wait for the store, as the back office lists them. It is closed to regional sales
 * managers: they see none.
 */
class StoreApprovalQueue
{
    public function __construct(protected Database $database, protected SchemaReader $schema, protected ManagerIdentity $identity)
    {
    }

    /**
     * @return list<KenedoObject> The `#__cbx_quote` rows that wait, the oldest first, each with
     *                            customer_name, requested_by_name and requested_by_email; every value as
     *                            text
     */
    #[LegacyName('ConfigboxAgentAccess::getPendingStoreApprovals')]
    public function getPending(): array
    {
        if (!$this->isOpen()) {
            return [];
        }

        $rows = $this->database->getRows(
            "SELECT d.*, c.`display_name` AS `customer_name`, a.`display_name` AS `requested_by_name`, a.`email` AS `requested_by_email`
            FROM `#__cbx_quote` AS d
            LEFT JOIN `#__cbx_party` AS c ON c.`id` = d.`customer_party_id`
            LEFT JOIN `#__cbx_party` AS a ON a.`id` = d.`author_party_id`
            WHERE d.`store_approval_status` = 'pending'
            ORDER BY d.`store_approval_requested_at`, d.`id`"
        );

        return \array_map(static fn (array $row): KenedoObject => new KenedoObject($row), $rows);
    }

    #[LegacyName('ConfigboxAgentAccess::countPendingStoreApprovals')]
    public function count(): int
    {
        if (!$this->isOpen()) {
            return 0;
        }

        return (int) $this->database->getValue("SELECT COUNT(*) FROM `#__cbx_quote` WHERE `store_approval_status` = 'pending'");
    }

    /**
     * @return string The back office's list of agents' orders, not routed yet
     */
    #[LegacyName('ConfigboxAgentAccess::getOrderQueueLink')]
    public function getLink(): string
    {
        return 'index.php?option=com_configbox&controller=salesorders&show=agentorders';
    }

    /**
     * @return bool Whether the back-office user of the request sees the queue, and the column is there
     */
    protected function isOpen(): bool
    {
        return !$this->identity->isRestricted() && $this->schema->hasColumn('#__cbx_quote', 'store_approval_status');
    }
}
