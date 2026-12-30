<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountOrders;

/**
 * The filters of the Orders tab, as the host reads them (Framework\Platform\HostAccountOrders).
 */
class AccountOrderFilter
{
    /**
     * @param string $status One of HostAccountOrders::getAccountOrderStatuses()' codes; '' for every status
     * @param string $query  Words in the order's number or the buyer's purchase order number; '' for all
     */
    public function __construct(
        public readonly string $status = '',
        public readonly string $query = ''
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->status === '' && $this->query === '';
    }
}
