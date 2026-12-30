<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\QuotePricing;

use KenedoPlatform;
use KLog;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Approvals\ActingAccount;
use Rovexo\CbxCore\Sales\Approvals\ApprovalHost;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerIdentity;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\VisibleIds;
use Throwable;

/**
 * Who may price quotes that wait for prices (manual pricing, 3.8.190).
 *
 * The permission "Price quotes" (`quotes:price`). A regional sales manager who holds it
 * prices only their own sales partners' quotes (Store\BackOffice\ManagerScope); everybody else who holds it
 * prices all. Super Users always may. An account the store named under "People who price quotes"
 * (QuotePricerSettings) may as well.
 *
 * The permission decides who may price; the setting decides who is told (QuotePricingRecipients).
 *
 * What the platform said about an account is kept for the request (forget() drops it).
 *
 * @see docs/technical/com_configbox_quote_pricing.md
 */
class QuotePricingPermissions
{
    /** The word for the permission from before 4.2, for a host without the rights of roles */
    public const CAPABILITY = 'price_quotes';

    /** @var array<string, bool> Platform user id (a back-office user's as backoffice:<id>) => may price */
    protected array $may = [];

    public function __construct(
        protected QuotePricerSettings $settings,
        protected ActingAccount $acting,
        protected BackOfficeAccounts $backOfficeAccounts,
        protected ManagerIdentity $managerIdentity,
        protected VisibleIds $visibleIds,
        protected ApprovalHost $host
    ) {
    }

    /**
     * @param int|string|null $platformUserId null: the person deciding in this request
     * @return bool Whether the account holds the permission "Price quotes"
     */
    #[LegacyName('ConfigboxQuotePricing::mayPrice')]
    public function mayPrice(int|string|null $platformUserId = null): bool
    {
        // Where the back office has accounts of its own (Magento: admin users), a person signed in there
        // is asked as that admin user, as StoreDeciders::mayDecide() does: the storefront's
        // current user is somebody else, or nobody. A regional sales manager prices there.
        if ($platformUserId === null && $this->backOfficeAccounts->areSeparate() && !$this->acting->isActingForSomebody()) {
            $backOfficeUserId = $this->host->getBackOfficeUserId();

            if ($backOfficeUserId) {
                return $this->backOfficeUserMayPrice($backOfficeUserId);
            }
        }

        if ($platformUserId === null) {
            $platformUserId = $this->acting->getId();
        }

        if (!$platformUserId) {
            return false;
        }

        $key = (string) $platformUserId;

        if (isset($this->may[$key])) {
            return $this->may[$key];
        }

        // Named under People who price quotes: the store chose this account to price (3.8.285). The
        // website group it is put into only shows it the pricing menu item.
        // Where the back office has users of its own the list names those (backOfficeUserMayPrice()).
        if (!$this->backOfficeAccounts->areSeparate() && $this->isNamed((int) $platformUserId)) {
            return $this->may[$key] = true;
        }

        try {
            $may = $this->host->mayAccount(Permissions::QUOTES_PRICE, $platformUserId);
        } catch (Throwable $e) {
            KLog::log('Quote pricing: the platform could not say whether user ' . $key . ' may price quotes, taken as no. ' . $e->getMessage(), 'error');
            $may = false;
        }

        return $this->may[$key] = $may;
    }

    /**
     * Whether an admin user of a back office with accounts of its own (Magento) is named under People who price quotes or
     * holds the permission.
     */
    #[LegacyName('ConfigboxQuotePricing::backOfficeUserMayPrice')]
    public function backOfficeUserMayPrice(int $backOfficeUserId): bool
    {
        $key = 'backoffice:' . $backOfficeUserId;

        if (isset($this->may[$key])) {
            return $this->may[$key];
        }

        if ($this->isNamed($backOfficeUserId)) {
            return $this->may[$key] = true;
        }

        try {
            $may = $this->host->mayBackOfficeUser(Permissions::QUOTES_PRICE, $backOfficeUserId);
        } catch (Throwable $e) {
            KLog::log('Quote pricing: the platform could not say whether back-office user ' . $backOfficeUserId . ' may price quotes, taken as no. ' . $e->getMessage(), 'error');
            $may = false;
        }

        return $this->may[$key] = $may;
    }

    /**
     * The same as mayPrice() for somebody of the staff: where the back office has users of its own one of those, else an
     * account of the website.
     */
    public function mayStaffPrice(int|string $userId): bool
    {
        return $this->backOfficeAccounts->areSeparate() ? $this->backOfficeUserMayPrice((int) $userId) : $this->mayPrice($userId);
    }

    /**
     * Whether the person deciding in this request may price this quote: the permission, and for a
     * regional sales manager a quote of one of their own sales partners.
     *
     * @param object|null $quote A #__cbx_quote row; null for a quote that is not there
     */
    #[LegacyName('ConfigboxQuotePricing::mayPriceQuote')]
    public function mayPriceQuote(?object $quote): bool
    {
        if ($quote === null || !$this->mayPrice()) {
            return false;
        }

        if ($this->managerIdentity->isRestricted()) {
            return $this->isOfVisiblePartner($quote);
        }

        return true;
    }

    /**
     * Whether the person deciding in this request may open this quote on the pricing pages: the
     * permission, and for a regional sales manager a quote of one of their own sales partners.
     *
     * @param object|null $quote A #__cbx_quote row; null for a quote that is not there
     */
    #[LegacyName('ConfigboxQuotePricing::mayViewQuote')]
    public function mayViewQuote(?object $quote): bool
    {
        if ($quote === null || !$this->mayPrice()) {
            return false;
        }

        if ($this->managerIdentity->isRestricted()) {
            return $this->isOfVisiblePartner($quote);
        }

        return true;
    }

    /**
     * @return array<array-key, object> The accounts that hold the permission: id, name, email - what the picker offers
     */
    #[LegacyName('ConfigboxQuotePricing::getPricerAccounts')]
    public function getPermittedAccounts(): array
    {
        $platform = KenedoPlatform::p();

        // Where the back office has users of its own no account of the website may
        if ($this->backOfficeAccounts->areSeparate() || !\method_exists($platform, 'getPlatformUsersWithCapability')) {
            return [];
        }

        try {
            $accounts = [];

            foreach ((array) $platform->getPlatformUsersWithCapability(self::CAPABILITY) as $key => $account) {
                if (\is_object($account)) {
                    $accounts[$key] = $account;
                }
            }

            return $accounts;
        } catch (Throwable $e) {
            KLog::log('Quote pricing: the accounts that may price could not be listed. ' . $e->getMessage(), 'error');

            return [];
        }
    }

    /**
     * Forgets what this request found out.
     */
    #[LegacyName('ConfigboxQuotePricing::flushCache')]
    public function forget(): void
    {
        $this->may = [];
    }

    protected function isNamed(int $userId): bool
    {
        return $userId > 0 && \in_array($userId, $this->settings->getAccountIds(), true);
    }

    /**
     * @return bool Whether the quote is one of a sales partner the regional sales manager of this request looks after
     */
    protected function isOfVisiblePartner(object $quote): bool
    {
        $partnerId = (new Row(\get_object_vars($quote)))->int('sales_partner_id');

        return $partnerId > 0 && \in_array($partnerId, $this->visibleIds->getPartnerIds(), true);
    }
}
