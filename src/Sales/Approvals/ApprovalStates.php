<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use Rovexo\CbxCore\Agents\Access\AccessRequests;
use Rovexo\CbxCore\Agents\Orders\StoreApprovals;
use Rovexo\CbxCore\Customer\Companies\CompanyChangeRequests;
use Rovexo\CbxCore\Customer\Partners\Partners;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Pricing\QuotePricing\PricerNames;
use Rovexo\CbxCore\Sales\Approvals\Company\OrderApprovals;
use stdClass;

/**
 * Where an approval stands: whether it still waits, and if not how it ended, who decided and when.
 *
 * Only an approval that waits can be decided (ApprovalDecisions): this is what "the first decision wins" reads
 * under the lock.
 *
 * A store replaces this class with `CbxCustom\Sales\Approvals\ApprovalStates`.
 */
class ApprovalStates
{
    public function __construct(
        protected DeciderNames $names,
        protected MachineAccessModule $machineAccess,
        protected PricerNames $pricerNames
    ) {
    }

    /**
     * @param object|null $row ApprovalRecords::get()
     * @return object pending (bool), outcome (approved | declined | ''), decidedAt (UTC), decidedBy (a name).
     *                No approval (null) does not wait and has no outcome
     */
    #[LegacyName('ConfigboxApprovals::getState')]
    public function getOf(string $type, ?object $row): object
    {
        $state = new stdClass();
        $state->pending = false;
        $state->outcome = '';
        $state->decidedAt = '';
        $state->decidedBy = '';

        if ($row === null) {
            return $state;
        }

        $values = new Row(\get_object_vars($row));
        $accountId = 0;
        $partyId = 0;
        // NULL before 3.8.710: a website account, as it was looked up then
        $inBackOffice = $values->raw('decided_in_back_office');

        switch ($type) {
            case ApprovalTypes::SALES_PARTNER:
            case ApprovalTypes::DIRECT_CUSTOMER:
                $state->pending = ($values->raw('status') === Partners::STATUS_PENDING);
                $state->outcome = ($values->raw('status') === Partners::STATUS_REJECTED) ? 'declined' : 'approved';
                $state->decidedAt = $values->string('decided_at');
                $accountId = $values->int('decided_by_user_id');
                break;

            case ApprovalTypes::COMPANY_CHANGE:
                $state->pending = ($values->raw('status') === CompanyChangeRequests::STATUS_PENDING);
                $state->outcome = ($values->raw('status') === CompanyChangeRequests::STATUS_APPLIED) ? 'approved' : 'declined';
                $state->decidedAt = $values->string('decided_at');
                $accountId = $values->int('decided_by_user_id');
                break;

            case ApprovalTypes::AGENT_USE:
                $state->pending = ($values->raw('status') === AccessRequests::PENDING);
                $state->outcome = ($values->raw('status') === AccessRequests::APPROVED) ? 'approved' : 'declined';
                $state->decidedAt = $values->string('decided_at');
                $accountId = $values->int('decided_by_user_id');
                break;

            case ApprovalTypes::MACHINE_ACCESS:
                $state->pending = ($values->raw('status') === $this->machineAccess->getPendingStatus());
                $state->outcome = ($values->raw('status') === $this->machineAccess->getDeclinedStatus()) ? 'declined' : 'approved';
                $state->decidedAt = $values->string('decided_at');
                $accountId = $values->int('decided_by_user_id');
                break;

            case ApprovalTypes::AGENT_ORDER:
                $state->pending = ($values->string('store_approval_status') === StoreApprovals::PENDING);
                $state->outcome = ($values->string('store_approval_status') === StoreApprovals::DECLINED) ? 'declined' : 'approved';
                $state->decidedAt = $values->string('store_approval_decided_at');
                $accountId = $values->int('store_approval_decided_by_user_id');
                $inBackOffice = $values->raw('store_approval_decided_in_back_office');
                break;

            case ApprovalTypes::PRICE_RELEASE:
                $state->pending = ($values->string('status') === 'requested');
                $declined = $values->raw('declined_at') && \in_array($values->string('status'), [StoreQuotes::DECLINE_FINAL, StoreQuotes::DECLINE_RETURN], true);
                $state->outcome = $declined ? 'declined' : 'approved';
                $state->decidedAt = $declined ? $values->string('declined_at') : $values->string('released_at');
                $accountId = $declined ? $values->int('declined_by_user_id') : $values->int('released_by_user_id');
                $inBackOffice = $declined ? $values->raw('declined_in_back_office') : null;

                if (!$state->pending && !$declined && !empty($values->raw('released_in_back_office'))) {
                    // Released by a back-office user (Magento's admin): named among those, not among the customers
                    $state->decidedBy = $this->pricerNames->getReleaserName($row);

                    return $state;
                }
                break;

            case ApprovalTypes::COMPANY_ORDER:
                $state->pending = ($values->string('approval_status') === OrderApprovals::PENDING);
                $state->outcome = ($values->string('approval_status') === OrderApprovals::DECLINED) ? 'declined' : 'approved';
                $state->decidedAt = $values->string('approval_decided_at');
                $partyId = $values->int('approval_decided_by_party_id');
                break;
        }

        if ($state->pending) {
            $state->outcome = '';
            $state->decidedAt = '';

            return $state;
        }

        $state->decidedBy = $partyId ? $this->names->getPartyName($partyId) : $this->names->getName($accountId, $inBackOffice);

        return $state;
    }
}
