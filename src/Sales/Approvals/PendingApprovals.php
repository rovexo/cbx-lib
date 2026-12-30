<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use KLog;
use Rovexo\CbxCore\Agents\Orders\StoreApprovalQueue;
use Rovexo\CbxCore\Customer\AccountRequests\AccountRequestQueue;
use Rovexo\CbxCore\Customer\Parties\RequestParty;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Approvals\Company\PendingOrderApprovals;
use Throwable;

/**
 * Everything that waits for the decision of the person of the request.
 *
 * The store's approvals for whoever holds the kind's permission (narrowed for a regional sales manager, who
 * gets only the kinds the managers decide), the company's for its approvers. Nothing for anybody else: the
 * list holds what the person may decide (ApprovalBlockers), nothing they may only look at.
 *
 * A kind whose list fails is logged and gives nothing; the other kinds are listed all the same.
 *
 * A store replaces this class with `CbxCustom\Sales\Approvals\PendingApprovals`; getRowsOf() is where a kind
 * of its own says what waits.
 */
class PendingApprovals
{
    public function __construct(
        protected ApprovalKinds $kinds,
        protected KindDeciders $deciders,
        protected RegionalManagers $managers,
        protected ApprovalItems $items,
        protected AccountRequestQueue $accountRequests,
        protected MachineAccessModule $machineAccess,
        protected StoreApprovalQueue $agentOrders,
        protected QuotesAwaitingPrices $quotes,
        protected RequestParty $party,
        protected PendingOrderApprovals $companyOrders
    ) {
    }

    /**
     * @param string $onlyType '' for every kind
     * @return list<object> ApprovalItems::getFor() records, the oldest first per kind
     */
    #[LegacyName('ConfigboxApprovals::getPending')]
    public function getAll(string $onlyType = ''): array
    {
        $items = [];

        foreach ($this->kinds->getAll() as $type => $definition) {
            if ($onlyType !== '' && $onlyType !== $type) {
                continue;
            }

            $isStores = ($definition['scope'] === ApprovalTypes::SCOPE_STORE);

            if ($isStores && !$this->deciders->mayDecide($definition)) {
                continue;
            }

            // A regional sales manager: only the kinds the managers decide
            if ($isStores && $this->managers->isRestricted() && !$definition['managers']) {
                continue;
            }

            foreach ($this->getRowsOf($type) as $row) {
                if (!\is_object($row)) {
                    continue;
                }

                $item = $this->items->getFor($type, $row);

                // The page shows what the person may decide; nothing else
                if ((new Row(\get_object_vars($item)))->raw('mayDecide')) {
                    $items[] = $item;
                }
            }
        }

        return $items;
    }

    /**
     * @return int How many approvals wait for the person of the request
     */
    #[LegacyName('ConfigboxApprovals::countPending')]
    public function count(): int
    {
        return \count($this->getAll());
    }

    /**
     * The rows of one kind that wait, as the kind's own list gives them (narrowed for a regional sales manager
     * where the kind narrows).
     *
     * @return array<array-key, mixed> Records; nothing for a kind there is none of
     */
    #[LegacyName('ConfigboxApprovals::getPendingRows')]
    public function getRowsOf(string $type): array
    {
        try {
            return $this->listRowsOf($type);
        } catch (Throwable $e) {
            KLog::log('Approvals: listing "' . $type . '" failed: ' . $e->getMessage(), 'error');
        }

        return [];
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function listRowsOf(string $type): array
    {
        switch ($type) {
            case ApprovalTypes::SALES_PARTNER:
            case ApprovalTypes::DIRECT_CUSTOMER:
            case ApprovalTypes::COMPANY_CHANGE:
            case ApprovalTypes::AGENT_USE:
                return $this->accountRequests->getPending($type);

            case ApprovalTypes::MACHINE_ACCESS:
                return $this->machineAccess->isInstalled() ? $this->machineAccess->getWaiting() : [];

            case ApprovalTypes::AGENT_ORDER:
                return $this->agentOrders->getPending();

            case ApprovalTypes::PRICE_RELEASE:
                return $this->quotes->getAll();

            case ApprovalTypes::COMPANY_ORDER:
                $partyId = (int) $this->party->getId();

                return $partyId ? $this->companyOrders->getFor($partyId) : [];
        }

        return [];
    }
}
