<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Company;

use Commerce2QuoteService;
use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The orders that wait for an approval above somebody's mandate, among the quotes a person may see.
 */
class PendingOrderApprovals
{
    public function __construct(protected Database $database, protected DecisionRights $rights)
    {
    }

    /**
     * The quotes the person may see that wait for a decision, the one that has waited longest first - each
     * with whether this person may give it.
     *
     * @param bool $viaConnection Whether an AI agent asks for the person
     * @return list<KenedoObject> `#__cbx_quote` rows with customer_name, requested_by_name, decision_blocker
     *                            (why the person may not decide, '' when they may) and may_decide (bool)
     */
    #[LegacyName('ConfigboxCommerce2Mandate::getPendingFor')]
    public function getFor(int $partyId, bool $viaConnection = false): array
    {
        $rows = $this->database->getRows(
            "SELECT d.*, c.`display_name` AS `customer_name`, r.`display_name` AS `requested_by_name`
            FROM `#__cbx_quote` AS d
            LEFT JOIN `#__cbx_party` AS c ON c.`id` = d.`customer_party_id`
            LEFT JOIN `#__cbx_party` AS r ON r.`id` = d.`approval_requested_by_party_id`
            WHERE d.`approval_status` = 'pending' AND " . $this->getVisibilityCondition($partyId) . '
            ORDER BY d.`approval_requested_at`, d.`id`'
        );

        $quotes = [];

        foreach ($rows as $row) {
            $quote = new KenedoObject($row);
            $quote->decision_blocker = $this->rights->getBlocker($quote, $partyId, $viaConnection);
            $quote->may_decide = ($quote->decision_blocker === '');
            $quotes[] = $quote;
        }

        return $quotes;
    }

    /**
     * @return string The condition for "a quote this person may see" on the alias d, with its values in it
     */
    protected function getVisibilityCondition(int $partyId): string
    {
        return (string) Commerce2QuoteService::visibilityCondition($partyId, 'd.', 'quote');
    }
}
