<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\QuotePricing;

use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Access\Staff\NamingRights;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Approvals\Recipients\ListWebsiteGroups;
use Rovexo\CbxCore\Sales\Approvals\Recipients\NameableAccounts;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * Names the accounts that price quotes (Settings > Quotes > Who prices requested quotes): keeps the list, and
 * lets the website group for quote pricing follow it.
 *
 * Reading the list is QuotePricerSettings::getAccountIds(); who may price is QuotePricingPermissions - an account
 * named here may from the moment it is named.
 *
 * @see docs/technical/com_configbox_quote_pricing.md
 */
class QuotePricerAccounts
{
    public function __construct(
        protected QuotePricerSettings $settings,
        protected QuotePricingPermissions $permissions,
        protected CommerceSettings $commerceSettings,
        protected ListWebsiteGroups $websiteGroups,
        protected NamingRights $naming,
        protected NameableAccounts $nameable
    ) {
    }

    /**
     * Writes the people who price quotes. Accounts added go into the website group for quote pricing,
     * accounts taken off leave it again where the store had put them there (as the approvers' lists,
     * ListWebsiteGroups::place() / release()).
     *
     * @param array<array-key, mixed> $ids Platform user ids, as a form or a setting gives them
     */
    #[LegacyName('ConfigboxQuotePricing::setAccountIds')]
    public function set(array $ids): void
    {
        $before = $this->settings->getAccountIds();
        $clean = $this->settings->cleanAccountIds($ids);

        if ($clean !== $before) {
            $this->naming->assertMayName([Permissions::QUOTES_PRICE]);
            $this->nameable->assertNameable($before, $clean);
        }

        $this->commerceSettings->set(QuotePricerSettings::SETTING_ACCOUNTS, \json_encode($clean, JSON_THROW_ON_ERROR));

        // An account named may price from now on, one taken off no longer - before the groups are asked, and after.
        $this->permissions->forget();

        foreach (\array_diff($clean, $before) as $id) {
            $this->websiteGroups->place($id, 'pricers');
        }

        foreach (\array_diff($before, $clean) as $id) {
            $this->websiteGroups->release($id, 'pricers');
        }

        $this->permissions->forget();
    }
}
