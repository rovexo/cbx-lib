<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Company;

use ConfigboxMachineAccess;
use KText;
use Rovexo\CbxCore\Customer\BuyingCompanies\MemberRoles;
use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Customer\Mandates\MandateExcess;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Pricing\Currency\BaseCurrencyAmounts;

/**
 * Who may decide an order that waits for an approval.
 *
 * Above a company's ceiling: a member of the requester's company whose own mandate covers the amount - and
 * not the requester, where they are a buyer (four eyes: a buyer does not approve their own request; an
 * approver or administrator may approve what their AI agent parked for them).
 *
 * Above an AI agent's own ceiling, where the requester belongs to no buying company: the customer themselves,
 * in person - the ceiling was theirs to set, so the decision is theirs to make. For a sales partner's system,
 * which cannot sign in: the partner's people.
 *
 * An AI agent can decide too, but only within ITS mandate: an approver's agent with a ceiling below the
 * amount is turned away like anybody else.
 *
 * Whether the person may see the quote at all is not asked here: OrderDecisions and PendingOrderApprovals
 * read only quotes the person may see.
 */
class DecisionRights
{
    public function __construct(
        protected Memberships $memberships,
        protected MandateExcess $excess,
        protected BaseCurrencyAmounts $baseAmounts
    ) {
    }

    /**
     * @param object $quote The `#__cbx_quote` row
     * @param bool $viaConnection Whether an AI agent decides for the person
     * @return string '' when the person may decide; otherwise why not, for people
     */
    #[LegacyName('ConfigboxCommerce2Mandate::getDecisionBlocker')]
    public function getBlocker(object $quote, int $partyId, bool $viaConnection = false): string
    {
        $values = new Row(\get_object_vars($quote));

        if ($values->string('approval_status') !== OrderApprovals::PENDING) {
            return KText::_('COMMERCE2_APPROVAL_NOT_PENDING', 'This quote is not waiting for an approval.');
        }

        $requesterId = $values->int('approval_requested_by_party_id');
        $membership = Row::of($this->memberships->getOf($partyId));
        $requesterMembership = Row::of($this->memberships->getOf($requesterId));
        $totalNet = $this->baseAmounts->of($values->float('total_net'), $quote);

        // An AI agent's own ceiling: the customer decides, in person
        if (\in_array($values->raw('approval_reason'), ['connection_limit', 'connection_month_limit'], true) && $requesterMembership === null) {
            // A sales partner's system cannot sign in to approve: the partner's people decide
            $deciders = $this->getDeciderPartyIds($requesterId);

            if (($deciders !== null) ? !\in_array($partyId, $deciders, true) : $partyId !== $requesterId) {
                return KText::_('COMMERCE2_APPROVAL_NOT_YOURS', 'This approval is not yours to give.');
            }

            if ($viaConnection && $this->excess->of($partyId, $totalNet, true) !== null) {
                return KText::_('COMMERCE2_APPROVAL_IN_PERSON', 'This order is above what the assistant may order. The customer approves it themselves in the shop.');
            }

            return '';
        }

        // A company's ceiling: somebody of the same company, whose own mandate covers it
        if ($membership === null || $requesterMembership === null || $membership->int('to_party_id') !== $requesterMembership->int('to_party_id')) {
            return KText::_('COMMERCE2_APPROVAL_NOT_YOURS', 'This approval is not yours to give.');
        }

        if ($this->excess->of($partyId, $totalNet, $viaConnection) !== null) {
            return KText::_('COMMERCE2_APPROVAL_OVER_OWN', 'This order is above what you may order yourself, so you cannot approve it either.');
        }

        // Four eyes: a buyer does not approve their own request by having a higher ceiling elsewhere; an approver
        // or administrator may approve what their agent parked for them
        if ($partyId === $requesterId && $membership->raw('role') === MemberRoles::BUYER) {
            return KText::_('COMMERCE2_APPROVAL_NOT_OWN', 'Somebody else in your company approves this order.');
        }

        return '';
    }

    /**
     * Who decides an order that a system parked above its own limit, where it is no company's buyer.
     *
     * @return list<int>|null The people of the system's sales partner; null when the requester is no such
     *                        system - the ordinary rules apply
     */
    protected function getDeciderPartyIds(int $requesterPartyId): ?array
    {
        $ids = ConfigboxMachineAccess::getDeciderPartyIds($requesterPartyId);

        return \is_array($ids) ? \array_values(\array_map('intval', $ids)) : null;
    }
}
