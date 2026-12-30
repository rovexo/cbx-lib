<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use KText;
use Rovexo\CbxCore\Agents\Access\RequestDeciders;
use Rovexo\CbxCore\Customer\Parties\RequestParty;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingPermissions;
use Rovexo\CbxCore\Sales\Approvals\Company\DecisionRights;

/**
 * Why the person of the request may not decide one approval.
 *
 * THE RULES, in this order:
 *
 * 1. A kind there is none of, and an approval that is not there: not yours.
 * 2. A company's approval (an order above a limit): the company's own rules decide (DecisionRights) for the
 *    party of the request; nobody signed in as a party: not yours.
 * 3. A store's approval: whoever does not hold the kind's permission (KindDeciders): not yours.
 * 4. A regional sales manager decides only the kinds the managers decide, and of those only their own:
 *    - an account request for a sales partner: the store lets its managers decide requests, and the request is
 *      one of theirs
 *    - a change of company details: the same, and the company is one of their sales partners
 *    - a request to use an AI agent, a system's access: the kind's own rule
 *    - a quote waiting for prices: the quote is one of their sales partners'
 *
 * A store replaces this class with `CbxCustom\Sales\Approvals\ApprovalBlockers`.
 */
class ApprovalBlockers
{
    public function __construct(
        protected ApprovalKinds $kinds,
        protected KindDeciders $deciders,
        protected RequestParty $party,
        protected DecisionRights $companyRights,
        protected RegionalManagers $managers,
        protected RequestDeciders $agentRequests,
        protected MachineAccessModule $machineAccess,
        protected QuotePricingPermissions $pricing
    ) {
    }

    /**
     * @param object|null $row The approval as its kind keeps it (ApprovalRecords::get())
     * @return string '' when the person may decide it
     */
    #[LegacyName('ConfigboxApprovals::getBlocker')]
    public function getFor(string $type, ?object $row): string
    {
        $definition = $this->kinds->get($type);
        $notYours = KText::_('APPROVALS_NOT_YOURS', 'This approval is not yours to give.');

        if ($definition === null || $row === null) {
            return $notYours;
        }

        if ($definition['scope'] === ApprovalTypes::SCOPE_COMPANY) {
            $partyId = (int) $this->party->getId();

            return $partyId ? $this->companyRights->getBlocker($row, $partyId) : $notYours;
        }

        if (!$this->deciders->mayDecide($definition)) {
            return $notYours;
        }

        // A regional sales manager: their own sales partners, and only where the store lets them
        if ($this->managers->isRestricted()) {
            if (!$definition['managers']) {
                return KText::_('APPROVALS_STORE_DECIDES', 'This is decided by the administration of your store.');
            }

            return $this->getManagersBlocker($type, $row, $notYours);
        }

        return '';
    }

    /**
     * @return string Why a regional sales manager may not decide an approval of a kind the managers decide; ''
     *                when they may (and for a kind that narrows nothing)
     */
    protected function getManagersBlocker(string $type, object $row, string $notYours): string
    {
        $values = new Row(\get_object_vars($row));
        $locked = 'You can see this request. Approving and declining is done by the administration of your store.';

        switch ($type) {
            case ApprovalTypes::SALES_PARTNER:
                if (!\in_array($values->int('id'), $this->managers->getRequestIds(), true)) {
                    return KText::_('COMMERCE2_REQUESTS_LOCKED', $locked);
                }
                break;

            case ApprovalTypes::COMPANY_CHANGE:
                if (!\in_array($values->int('company_id'), $this->managers->getPartnerIds(), true)) {
                    return KText::_('COMMERCE2_REQUESTS_LOCKED', $locked);
                }
                break;

            case ApprovalTypes::AGENT_USE:
                if (!$this->agentRequests->mayDecide($row)) {
                    return $notYours;
                }
                break;

            case ApprovalTypes::MACHINE_ACCESS:
                if (!$this->machineAccess->mayDecide($row)) {
                    return $notYours;
                }
                break;

            case ApprovalTypes::PRICE_RELEASE:
                if (!$this->pricing->mayPriceQuote($row)) {
                    return KText::_('QUOTE_PRICING_NOT_YOUR_PARTNER', 'This quote is not one of your sales partners\' - it is priced by the administration of your store.');
                }
                break;
        }

        return '';
    }
}
