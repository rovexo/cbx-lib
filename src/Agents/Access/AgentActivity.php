<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use ConfigboxAgentLogHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * What happened around an account's AI agents, written into the agent activity the person and the staff read:
 * a request, a decision, a changed limit, an order that waits for the store.
 */
class AgentActivity
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * Notes an event for an account. Nothing is noted for nobody.
     *
     * @param string $event The event's name (agent_use_requested, agent_use_approved, ...)
     * @param int $tokenId The token it is about; 0 for an event of the account
     * @param array<array-key, mixed> $params What the event's text needs
     */
    #[LegacyName('ConfigboxAgentAccess::logEvent')]
    public function logEvent(string $event, int $tokenId, int $customerId, array $params = []): void
    {
        if ($customerId <= 0) {
            return;
        }

        $this->record($event, $tokenId, $customerId, $params);
    }

    /**
     * Notes what happened to the order an agent placed, for the customer of the agent's token. Nothing is
     * noted for a document no agent made.
     *
     * @param object $quote The quote the order waits as: its agent_token_id and quote_number are read
     */
    public function logOrderEvent(string $event, object $quote): void
    {
        $values = new Row(\get_object_vars($quote));
        $tokenId = $values->int('agent_token_id');

        if ($tokenId === 0) {
            return;
        }

        $customerId = (int) $this->database->getValue('SELECT `cb_user_id` FROM `#__cbx_api_tokens` WHERE `id` = :id', ['id' => $tokenId]);

        $this->logEvent($event, $tokenId, $customerId, ['quote' => $values->string('quote_number')]);
    }

    /**
     * @param array<array-key, mixed> $params
     */
    protected function record(string $event, int $tokenId, int $customerId, array $params): void
    {
        ConfigboxAgentLogHelper::recordEvent($event, $tokenId, $customerId, $params);
    }
}
