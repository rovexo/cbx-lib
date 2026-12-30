<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Permissions;

use Rovexo\CbxCore\Customer\CustomerGroups;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What a customer's group lets them do in the store: see prices, save a cart, check out, ask for a quotation -
 * and whether the group is a business group (B2B), which decides net or gross prices.
 *
 * The switches are columns of the customer group (#__cbx_groups). The group is the customer's own, or their
 * company's where they belong to one (Customers::getGroupId()). Somebody without a customer record is in the
 * store's default group.
 *
 * Nothing is remembered here: the customer's record and the groups are remembered by the services that read them.
 */
class CustomerGroupPermissions
{
    public function __construct(protected Customers $customers, protected CustomerGroups $groups)
    {
    }

    /**
     * Whether the customer is shown prices at all (the group's "See pricing").
     *
     * @param int|null $customerId Null or 0 for the customer of the request
     */
    #[LegacyName('ConfigboxPermissionHelper::canSeePricing')]
    public function maySeePrices(?int $customerId = null): bool
    {
        return $this->isSwitchedOn('enable_see_pricing', $customerId);
    }

    /**
     * Whether the customer may save a cart for later (the group's "Save orders").
     *
     * @param int|null $customerId Null or 0 for the customer of the request
     */
    #[LegacyName('ConfigboxPermissionHelper::canSaveOrder')]
    public function maySaveCarts(?int $customerId = null): bool
    {
        return $this->isSwitchedOn('enable_save_order', $customerId);
    }

    /**
     * Whether the customer may check out (the group's "Checkout orders"). What else stands in the way of a
     * checkout - prices on request, a sales partner that only quotes - is Sales\Cart\CartActions' to say.
     *
     * @param int|null $customerId Null or 0 for the customer of the request
     */
    #[LegacyName('ConfigboxPermissionHelper::canCheckoutOrder')]
    public function mayCheckOut(?int $customerId = null): bool
    {
        return $this->isSwitchedOn('enable_checkout_order', $customerId);
    }

    /**
     * Whether the customer may ask for a quotation (the group's "Request quotations").
     *
     * @param int|null $customerId Null or 0 for the customer of the request
     */
    #[LegacyName('ConfigboxPermissionHelper::canRequestQuotation')]
    public function mayRequestQuotations(?int $customerId = null): bool
    {
        return $this->isSwitchedOn('enable_request_quotation', $customerId);
    }

    /**
     * Whether the customer may download their quotations as a PDF (the group's "Automated quotation download").
     *
     * @param int|null $customerId Null or 0 for the customer of the request
     */
    public function mayDownloadQuotations(?int $customerId = null): bool
    {
        return $this->isSwitchedOn('quotation_download', $customerId);
    }

    /**
     * Whether the customer's group is a business group (its "B2B mode"): such a group is shown net prices
     * (Pricing\PriceDisplay decides, with the buyer type).
     *
     * @param int|null $customerId Null or 0 for the customer of the request
     */
    #[LegacyName('ConfigboxPermissionHelper::canGetB2BMode')]
    public function isBusinessGroup(?int $customerId = null): bool
    {
        return $this->isSwitchedOn('b2b_mode', $customerId);
    }

    /**
     * @param string $switch The column of the customer group
     * @return bool False as well for a customer whose group is not there (deleted since, or none): no group, no
     *              permission
     */
    protected function isSwitchedOn(string $switch, ?int $customerId): bool
    {
        // Somebody named who has no record is nobody: no permission. The customers' service would make a record up
        // for them, in the store's default group - right for the request's own visitor, who has no record before
        // the first cart (asked with null or 0), and wrong for an id that nobody has
        if ($customerId !== null && $customerId !== 0 && $this->customers->get($customerId, false) === null) {
            return false;
        }

        $groupId = $this->customers->getGroupId($customerId);
        $group = $this->groups->get(\is_scalar($groupId) ? (int) $groupId : 0);

        if ($group === null) {
            return false;
        }

        // The cache's record: '1' and '0' as the database gives them
        $value = $group->{$switch} ?? null;

        return \is_scalar($value) && (bool) $value;
    }
}
