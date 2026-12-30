<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing;

use CbSettings;
use ConfigboxBuyerType;
use Rovexo\CbxCore\Customer\Permissions\CustomerGroupPermissions;
use Rovexo\CbxCore\Customer\RequestCustomer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\HostPrices;

/**
 * Net or gross: how the store's prices are entered, and which of the two a customer is shown wherever the page does
 * not show net, tax and gross side by side.
 *
 * Prices are entered net, and what a customer sees follows their customer group's B2B/B2C mode and the buyer type
 * (ConfigboxBuyerType). Where the host has a shop of its own with settings for both, those decide (HostPrices).
 *
 * The answers are kept for the request; forget() drops what showsNet() remembered (the buyer type changed).
 */
class PriceDisplay
{
    /** What areEnteredNet() found; null until asked */
    protected ?bool $enteredNet = null;

    /** @var array<int, bool> What showsNet() found, per ConfigBox user id */
    protected array $showsNet = [];

    public function __construct(
        protected RequestCustomer $requestCustomer,
        protected CustomerGroupPermissions $groupPermissions,
        protected ?HostPrices $hostPrices = null
    ) {
    }

    /**
     * Tells if prices in the system are entered as net prices.
     */
    #[LegacyName('ConfigboxPrices::pricesEnteredNet')]
    public function areEnteredNet(): bool
    {
        return $this->enteredNet ??= ($this->hostPrices?->arePricesEnteredNet() ?? true);
    }

    /**
     * The one rule for net or gross display, given a customer group's tax display mode: a B2B group sees
     * net prices, a B2C group gross ones - and B2B sees gross too when the store setting
     * "Show gross prices to B2B customers too" (b2b_show_gross) is on.
     *
     * Takes the mode rather than a user so that views holding a group record (the cart's current group, an
     * order's frozen one) decide the same way showsNet() does.
     *
     * A buyer who says they buy as a private person (ConfigboxBuyerType) sees gross prices even in a B2B group: the
     * group still decides the price list and the discounts, only the display switches.
     *
     * @param bool $b2bMode The group's b2b_mode
     * @param string|null $buyerType private | company | '' (not chosen) - ConfigboxBuyerType; null: not considered
     * @return bool true for net, false for gross
     */
    #[LegacyName('ConfigboxPrices::groupShowsNet')]
    public function groupShowsNet(bool $b2bMode, ?string $buyerType = null): bool
    {
        if (!$b2bMode) {
            return false;
        }

        if ($buyerType === ConfigboxBuyerType::TYPE_PRIVATE) {
            return false;
        }

        return !CbSettings::getInstance()->get('b2b_show_gross');
    }

    /**
     * Forgets what showsNet() remembered - when the buyer type of the request changed
     * (ConfigboxBuyerType::setCurrent()).
     */
    #[LegacyName('ConfigboxPrices::forgetShowNetPrices')]
    public function forget(): void
    {
        $this->showsNet = [];
    }

    /**
     * Tells if prices shall be shown net (wherever the system does not show net/tax/gross): the customer
     * group's B2B/B2C mode and the buyer type (ConfigboxBuyerType), through groupShowsNet().
     *
     * @param int|null $userId ConfigBox user id; null for the person of this request
     */
    #[LegacyName('ConfigboxPrices::showNetPrices')]
    public function showsNet(?int $userId = null): bool
    {
        $userId ??= $this->requestCustomer->getId();

        return $this->showsNet[$userId] ?? ($this->showsNet[$userId] = $this->decideShowsNet($userId));
    }

    protected function decideShowsNet(int $userId): bool
    {
        if ($this->hostPrices !== null) {
            return $this->hostPrices->showsNetPrices();
        }

        // The buyer type of the person (the page's live choice for the current one): a private person sees gross
        $buyerType = ($userId === $this->requestCustomer->getId())
            ? ConfigboxBuyerType::getCurrent()
            : ConfigboxBuyerType::forCbUser($userId);

        return $this->groupShowsNet($this->groupPermissions->isBusinessGroup($userId), $buyerType);
    }
}
