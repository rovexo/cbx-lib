<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Connections;

use ConfigboxCommerce2Provisional;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Pricing\Currency\BaseCurrencyAmounts;

/**
 * What the agent of the request has ordered this calendar month: what a connection's monthly limit is held
 * against.
 */
class MonthlyOrderTotals
{
    public function __construct(
        protected Database $database,
        protected SchemaReader $schema,
        protected ActingAgent $actingAgent,
        protected BaseCurrencyAmounts $baseAmounts
    ) {
    }

    /**
     * The net total, in the base currency, of the orders that carry the agent's stamp and were made since
     * the first of the month (UTC); cancelled orders are left out.
     *
     * An application's orders are those of its client for the person; a key of the store has those of its
     * token.
     *
     * @param int $partyId The person the agent acts for
     * @return float 0.0 while nobody's agent acts
     */
    #[LegacyName('ConfigboxAgentAccess::getOrderedThisMonth')]
    public function getOrderedThisMonth(int $partyId): float
    {
        $agent = $this->actingAgent->get();

        if ($agent === null || !$this->schema->hasColumn('#__cbx_order', 'agent_token_id')) {
            return 0.0;
        }

        $sum = 'SELECT COALESCE(SUM(' . $this->baseAmounts->sqlFor('`total_net`') . '), 0) FROM `#__cbx_order` WHERE ';
        $rest = " AND `status` != 'cancelled' AND `created_at` >= :since AND " . $this->getVisibleSql();

        if ($agent['clientId'] !== '') {
            return (float) $this->database->getValue(
                $sum . '`agent_client_id` = :client AND (`author_party_id` = :author OR `created_by_party_id` = :creator)' . $rest,
                ['client' => $agent['clientId'], 'author' => $partyId, 'creator' => $partyId, 'since' => $this->getMonthStart()]
            );
        }

        return (float) $this->database->getValue(
            $sum . '`agent_token_id` = :token AND `agent_client_id` IS NULL' . $rest,
            ['token' => $agent['tokenId'], 'since' => $this->getMonthStart()]
        );
    }

    /**
     * @return string The first moment of the calendar month, UTC
     */
    protected function getMonthStart(): string
    {
        return \gmdate('Y-m-01 00:00:00');
    }

    /**
     * @return string The condition that leaves out orders that are not placed yet (ConfigboxCommerce2Provisional)
     */
    protected function getVisibleSql(): string
    {
        return (string) ConfigboxCommerce2Provisional::sqlVisible();
    }
}
