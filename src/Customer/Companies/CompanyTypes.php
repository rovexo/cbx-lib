<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Companies;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What a company is to the store.
 *
 * A sales partner sells the store's products on: it has a partner code, prices and conditions, commission,
 * territories and customers of its own. A direct customer buys for itself: its people carry a role (buyer,
 * approver, administrator) and order limits.
 */
class CompanyTypes
{
    public const SALES_PARTNER = 'sales_partner';

    public const DIRECT_CUSTOMER = 'direct_customer';

    /**
     * @return array<string, string> Type => its name in the language of the request
     */
    #[LegacyName('ConfigboxCommerce2Company::getTypes')]
    public function getLabels(): array
    {
        return [
            self::DIRECT_CUSTOMER => KText::_('COMMERCE2_COMPANY_TYPE_DIRECT', 'Direct customer'),
            self::SALES_PARTNER => KText::_('COMMERCE2_COMPANY_TYPE_PARTNER', 'Sales partner'),
        ];
    }

    public function has(string $type): bool
    {
        return isset($this->getLabels()[$type]);
    }
}
