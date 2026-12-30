<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Company;

use ConfigboxBuyingOptions;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Checkout\HostCheckout;

/**
 * Who a quote's approval is for: the person who asked for it - or, where they left their company since and
 * the quote went to an administrator (Customer\BuyingCompanies\MemberRemoval), whoever has it now.
 */
class ApprovalRequesters
{
    public function __construct(protected HostCheckout $hostCheckout)
    {
    }

    /**
     * @param object $quote The `#__cbx_quote` row
     * @return int The party the decision is told to; 0 for a quote nobody asked an approval for
     */
    public function getOf(object $quote): int
    {
        $values = new Row(\get_object_vars($quote));
        $requesterId = $values->int('approval_requested_by_party_id');

        if (!empty($values->raw('handed_over_from_party_id')) && $values->int('handed_over_from_party_id') === $requesterId) {
            $requesterId = $values->int('author_party_id');
        }

        return $requesterId;
    }

    /**
     * Whether an approved quote goes to its requester's checkout instead of becoming the order at once: the
     * requester pays first (not on account) and the store runs the checkout - not the host. A store's
     * observer of onConfigboxCommerceOrderOnAccount changes the answer (it gets no cart).
     *
     * @param object $quote The `#__cbx_quote` row
     */
    #[LegacyName('ConfigboxCommerce2Mandate::requesterChecksOut')]
    public function checksOut(object $quote): bool
    {
        if ($this->hostCheckout->isRunByHost()) {
            return false;
        }

        $requesterId = $this->getOf($quote);

        if ($requesterId === 0) {
            $requesterId = (new Row(\get_object_vars($quote)))->int('author_party_id');
        }

        return !$this->ordersOnAccount($requesterId);
    }

    /**
     * @return bool Whether the person orders on account
     */
    protected function ordersOnAccount(int $partyId): bool
    {
        return (bool) ConfigboxBuyingOptions::ordersOnAccount($partyId, null);
    }
}
