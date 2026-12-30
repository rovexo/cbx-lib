<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Companies;

use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Makes the request forget what it read about companies: after anything that changes who belongs where, or a
 * company's customer group.
 *
 * The services here forget for themselves after what they store. Call forget() after a plain statement on
 * `#__cbx_company`, `#__cbx_company_user` or the works_at rows of `#__cbx_party_relationship`.
 */
class CompanyMemory
{
    public function __construct(
        protected Companies $companies,
        protected CompanyCustomerGroups $customerGroups,
        protected Customers $customers
    ) {
    }

    /**
     * Forgets the company of every person, the group of every account, and the customers' records: a
     * customer's group comes from the company.
     */
    #[LegacyName('ConfigboxCommerce2Company::flushCache')]
    public function forget(): void
    {
        $this->customerGroups->forget();
        $this->companies->forget();
        $this->customers->forget();
    }
}
