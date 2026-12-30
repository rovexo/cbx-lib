<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use Commerce2QuoteService;
use KenedoObject;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Customer\CustomerGroups;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * How a company's quotes get their prices: by themselves (auto) or from the store on request (on_request).
 */
class PartnerPricingModes
{
    public const ON_REQUEST = 'on_request';

    public function __construct(protected Database $database, protected CustomerGroups $customerGroups)
    {
    }

    /**
     * Everything counted: a customer group that may not see prices, then the company's own choice, then the
     * customer group's, then the store setting.
     *
     * @param object|null $partner A row of #__cbx_company
     * @return string auto | on_request
     */
    #[LegacyName('ConfigboxCommerce2Partner::getEffectivePricingMode')]
    public function getEffective(?object $partner): string
    {
        $groupId = (int) Row::of($partner)?->int('customer_group_id');
        $group = ($groupId !== 0) ? $this->customerGroups->get($groupId) : null;
        $canSeePricing = ($group === null || !empty($group->enable_see_pricing));

        return $this->pick($canSeePricing, $partner, $group);
    }

    /**
     * Whether a sales partner's settings say less than they seem to: it may place orders, but its prices come
     * on request - so it cannot order straight from the cart, only accept a quote once the store released its
     * prices. Said on its form, in the store settings and in the setup checklist.
     *
     * @param object|null $partner A row of #__cbx_company
     */
    #[LegacyName('ConfigboxCommerce2Partner::hasOrderPricingConflict')]
    public function hasOrderConflict(?object $partner): bool
    {
        $company = Row::of($partner);

        if ($company === null || $company->raw('company_type') !== CompanyTypes::SALES_PARTNER) {
            return false;
        }

        return $company->int('may_place_orders') === 1 && $this->getEffective($partner) === self::ON_REQUEST;
    }

    /**
     * @return list<KenedoObject> The active sales partners whose settings contradict each other
     *                            (hasOrderConflict()), by name
     */
    #[LegacyName('ConfigboxCommerce2Partner::getPartnersWithOrderPricingConflict')]
    public function getPartnersWithOrderConflict(): array
    {
        $rows = $this->database->getRows("SELECT * FROM `#__cbx_company` WHERE `company_type` = 'sales_partner' AND `status` = 'approved' AND `may_place_orders` = 1 ORDER BY `company_name`");

        $found = [];

        foreach ($rows as $row) {
            $partner = new KenedoObject($row);

            if ($this->hasOrderConflict($partner)) {
                $found[] = $partner;
            }
        }

        return $found;
    }

    /**
     * @param bool $canSeePricing Whether the buyer's customer group may see prices
     * @return string auto | on_request
     */
    protected function pick(bool $canSeePricing, ?object $partner, ?object $group): string
    {
        $mode = Commerce2QuoteService::pickPricingMode($canSeePricing, $partner, $group);

        return \is_string($mode) ? $mode : '';
    }
}
