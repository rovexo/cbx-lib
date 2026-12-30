<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

use CbSettings;
use Exception;
use KLog;
use Rovexo\CbxCore\Customer\RequestCustomer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;
use Rovexo\CbxCore\Framework\Platform\HostPrices;
use Rovexo\CbxCore\Framework\Runtime;
use Rovexo\CbxCore\Framework\Session\Session;

/**
 * The currency this request shows prices in, and how it is decided.
 *
 * A signed-in account sees its preferred currency (its company's, else its own). Where the store
 * lets customers switch, their choice in the switcher - this request's or this session's - comes
 * first; where it does not, the storefront shows the preferred currency, else the default one.
 */
class CurrencyContext
{
    protected const SESSION_KEY = 'currency_id';
    protected const SESSION_CONTEXT = 'com_configbox';

    protected ?Currency $current = null;

    /** @var array<int, Currency|null> The preferred currency per CBX user id */
    protected array $preferredByUser = [];

    public function __construct(
        protected CurrencyRepository $currencies,
        protected CurrencyPreferences $preferences,
        protected RequestCustomer $requestCustomer,
        protected Session $session,
        protected CurrentRequest $currentRequest,
        protected Runtime $runtime,
        protected ?HostPrices $hostPrices = null
    ) {
    }

    /**
     * @return Currency|null The currency of this request; null only in a store without a default currency
     */
    #[LegacyName('ConfigboxCurrencyHelper::getCurrency')]
    public function get(): ?Currency
    {
        return $this->current ?? ($this->current = $this->determine());
    }

    /**
     * Sets the currency for the rest of the request.
     *
     * @param int|string|Currency $input The currency's id, its ISO code, or a currency
     * @param bool $remember Keep it for the session
     * @return bool false when the store has no such currency
     */
    #[LegacyName('ConfigboxCurrencyHelper::setCurrency')]
    public function set(int|string|Currency $input, bool $remember = false): bool
    {
        if ($input instanceof Currency) {
            $current = $input;
        } elseif (is_numeric($input)) {
            $current = $this->currencies->getById((int) $input);
        } else {
            $current = $this->currencies->getByCode($input);
        }

        if ($current === null) {
            KLog::log('Setting currency with input "' . var_export($input, true) . '" failed. Check what is going on.', 'error');
            return false;
        }

        $this->current = $current;

        if ($remember) {
            $this->session->set(self::SESSION_KEY, $current->id, self::SESSION_CONTEXT);
        }

        return true;
    }

    /**
     * Forgets the currency of the request and the preferred currencies that were read: the next question
     * decides anew, from the request and the session there are then. For whoever changed what the decision
     * rests on (the signed-in account, an account's preferred currency), and for a host that keeps this
     * service beyond a request.
     */
    public function forget(): void
    {
        $this->current = null;
        $this->preferredByUser = [];
    }

    #[LegacyName('ConfigboxCurrencyHelper::determineCurrentCurrency')]
    public function determine(): ?Currency
    {
        // The host's shop has its own currencies and its own switcher
        if ($this->hostPrices !== null) {
            return $this->currencies->fromRecord($this->hostPrices->getCurrentCurrency());
        }

        $currencies = $this->currencies->getEnabled();
        $maySwitch = $this->customersMaySwitch();
        $request = $this->currentRequest->get();
        $requested = $maySwitch ? (int) $request->getInt(self::SESSION_KEY, 0) : 0;
        $currencyId = $maySwitch
            ? (int) $request->getInt(self::SESSION_KEY, $this->getRememberedId())
            : 0;

        // The switcher's choice lasts beyond the request it was made in
        if ($requested && isset($currencies[$requested])) {
            $this->session->set(self::SESSION_KEY, $requested, self::SESSION_CONTEXT);
        }

        if (!$currencyId) {
            $preferred = $this->getSignedInPreferred();
            if ($preferred !== null && isset($currencies[$preferred->id])) {
                $currencyId = $preferred->id;
            }
        }

        if ($currencyId && isset($currencies[$currencyId])) {
            return $currencies[$currencyId];
        }

        $default = $this->currencies->getDefault();

        if ($default === null) {
            KLog::log('Could determine the current currency. Really bad, choose a default in settings -> currencies.', 'error');
        }

        return $default;
    }

    /**
     * Whether customers may pick a currency in the storefront's switcher (setting "Customers may
     * switch currency in the storefront"; on by default).
     */
    #[LegacyName('ConfigboxCurrencyHelper::customersMaySwitch')]
    public function customersMaySwitch(): bool
    {
        $value = CbSettings::getInstance()->get('customers_may_switch_currency');

        return $value === null || $value === '' || (string) $value === '1';
    }

    /**
     * @return int The id of the currency the session remembers, 0 for none
     */
    protected function getRememberedId(): int
    {
        $remembered = $this->session->get(self::SESSION_KEY, 0, self::SESSION_CONTEXT);

        return is_scalar($remembered) ? (int) $remembered : 0;
    }

    /**
     * Whether the storefront has a currency choice of its own in this request: the switcher's
     * (this request's or the session's) or a signed-in account's preferred one.
     */
    #[LegacyName('ConfigboxCurrencyHelper::hasStorefrontChoice')]
    public function hasStorefrontChoice(): bool
    {
        return $this->currentRequest->get()->getInt(self::SESSION_KEY, 0) > 0
            || $this->getRememberedId() > 0
            || $this->getSignedInPreferred() !== null;
    }

    /**
     * @return Currency|null The signed-in account's preferred currency; null for a guest, an account
     *                       without one, or one the store has disabled since
     */
    #[LegacyName('ConfigboxCurrencyHelper::getSignedInPreferredCurrency')]
    public function getSignedInPreferred(): ?Currency
    {
        if ($this->runtime->isConsole() || !$this->requestCustomer->isSignedInAtHost()) {
            return null;
        }

        $cbUserId = $this->requestCustomer->getId();

        if (!$cbUserId) {
            return null;
        }

        if (!array_key_exists($cbUserId, $this->preferredByUser)) {
            try {
                $this->preferredByUser[$cbUserId] = $this->preferences->forUser($cbUserId);
            } catch (Exception $e) {
                // Before the preferred currency columns exist (an update still to run) nobody prefers one
                $this->preferredByUser[$cbUserId] = null;
            }
        }

        return $this->preferredByUser[$cbUserId];
    }

    /**
     * On sign-in: the storefront's currency becomes the account's preferred one. A choice made in
     * the switcher as a guest does not carry over.
     */
    #[LegacyName('ConfigboxCurrencyHelper::applyPreferredCurrency')]
    public function applyPreferred(int $cbUserId): void
    {
        try {
            $preferred = $this->preferences->forUser($cbUserId);
        } catch (Exception $e) {
            return;
        }

        if ($preferred !== null) {
            $this->session->set(self::SESSION_KEY, $preferred->id, self::SESSION_CONTEXT);
        } else {
            $this->session->delete(self::SESSION_KEY, self::SESSION_CONTEXT);
        }

        $this->current = null;
    }

    /**
     * Adds the price in a currency for each base price of a record: `basePrice` gives `price`.
     *
     * @param float|null $multiplier The currency's rate; null for the rate of this request's currency
     */
    #[LegacyName('ConfigboxCurrencyHelper::appendCurrencyPrices')]
    public function appendConvertedPrices(object $record, ?float $multiplier = null): void
    {
        $multiplier ??= $this->get()->rate ?? 1.0;

        foreach (get_object_vars($record) as $key => $value) {
            if (strpos($key, 'base') === 0 && is_numeric($value)) {
                $record->{lcfirst(substr($key, 4))} = round($value * $multiplier, 2);
            }
        }
    }
}
