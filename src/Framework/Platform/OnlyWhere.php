<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use KenedoPlatform;

/**
 * Where something of CBX has a place: a field of a form, a step of the setup, a menu entry. What belongs only to some
 * websites says what the host has to be like, never which hosts it means - so it is right on one that nobody knew:
 *
 *     $propDefs['sku'] = ['platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS, ...];
 *     if (Cbx::get(OnlyWhere::class)->is(OnlyWhere::CBX_HAS_CHECKOUT)) { ... }
 *
 * A service takes the contract that has the answer (HostCommerce, HostPrices ...) instead.
 *
 * A store adds one of its own in a class `CbxCustom\Framework\Platform\OnlyWhere` that extends this one: decide()
 * and describe().
 */
class OnlyWhere
{
    /** Not where the host has the products' pages, their lists and their prices (Magento) */
    public const CBX_SHOWS_PRODUCTS = 'cbx-shows-products';

    /** Not where the host has the checkout, the orders and the invoices (Magento) */
    public const CBX_HAS_CHECKOUT = 'cbx-has-checkout';

    /** Not where the host has the currencies and the taxes of prices (Magento) */
    public const CBX_SETS_PRICES = 'cbx-sets-prices';

    /** Where the host has the checkout and the orders (Magento) */
    public const HOST_HAS_CHECKOUT = 'host-has-checkout';

    /** Where the host has accounts people sign in to */
    public const HOST_HAS_ACCOUNTS = 'host-has-accounts';

    /** Where the host has a page of its own on which customers sign in */
    public const HOST_HAS_SIGN_IN_PAGE = 'host-has-sign-in-page';

    /** Where CBX puts accounts into groups of the website (Joomla, WordPress) */
    public const HOST_HAS_GROUPS = 'host-has-groups';

    /** Where a customer group stands for a group of the host (Joomla, Magento) */
    public const HOST_HAS_ACCOUNT_GROUPS = 'host-has-account-groups';

    /** Where the host keeps a page for each product and list (WordPress) */
    public const HOST_KEEPS_PAGES = 'host-keeps-pages';

    /** Where the host passes addresses under /cbx-api/ on, or would with its setting switched on */
    public const HOST_ROUTES_ENDPOINTS = 'host-routes-endpoints';

    /** Where the owner has to say the shop's address (Joomla) */
    public const SHOP_ADDRESS_IS_ASKED = 'shop-address-is-asked';

    /** Where the shop's languages are chosen in CBX (not on WordPress) */
    public const LANGUAGES_ARE_ASKED = 'languages-are-asked';

    /** @var array<string, bool> */
    protected array $answers = [];

    public function __construct(
        protected HostCommerce $commerce,
        protected Urls $urls,
        protected ?Host $host = null,
        protected ?HostPrices $prices = null,
        protected ?HostGroups $groups = null,
        protected ?AccountGroups $accountGroups = null,
        protected ?RecordPages $recordPages = null,
        protected ?SetupQuestions $questions = null
    ) {
    }

    /**
     * @param string $where One of the constants, or a store's own
     */
    public function is(string $where): bool
    {
        return $this->answers[$where] ??= $this->decide($where);
    }

    /**
     * The setting `platforms` of a property definition: nothing (everywhere), one of the constants, or a store's own
     * list of the hosts it means (`['joomla', 'wordpress']`).
     */
    public function fits(mixed $platforms): bool
    {
        if (\is_array($platforms)) {
            // By name: the store wrote down which hosts it has
            return \in_array(KenedoPlatform::getName(), $platforms, true);
        }

        return !\is_string($platforms) || $platforms === '' || $this->is($platforms);
    }

    /**
     * The next question asks the host again.
     */
    public function forget(): void
    {
        $this->answers = [];
    }

    /**
     * @return bool True for a word nobody knows: better a field too many than one that is missing
     */
    protected function decide(string $where): bool
    {
        return match ($where) {
            self::CBX_SHOWS_PRODUCTS => !$this->commerce->hostOwnsProductPages(),
            self::CBX_HAS_CHECKOUT => !$this->commerce->hostOwnsCheckout(),
            self::CBX_SETS_PRICES => $this->prices === null,
            self::HOST_HAS_CHECKOUT => $this->commerce->hostOwnsCheckout(),
            self::HOST_HAS_ACCOUNTS => $this->hasAccounts(),
            self::HOST_HAS_SIGN_IN_PAGE => $this->hasAccounts() && $this->urls->getPlatformLoginLink() !== '',
            self::HOST_HAS_GROUPS => $this->groups !== null,
            self::HOST_HAS_ACCOUNT_GROUPS => $this->accountGroups !== null,
            self::HOST_KEEPS_PAGES => $this->recordPages !== null,
            self::HOST_ROUTES_ENDPOINTS => $this->routesEndpoints(),
            self::SHOP_ADDRESS_IS_ASKED => $this->questions?->asksForShopAddress() ?? false,
            self::LANGUAGES_ARE_ASKED => $this->questions?->asksForLanguages() ?? true,
            default => true,
        };
    }

    protected function hasAccounts(): bool
    {
        // The standalone host brings none. A host from before the contracts has them in its old platform class
        return $this->host === null || $this->host instanceof BringsOldPlatform || isset($this->host->getServices()[HostUsers::class]);
    }

    protected function routesEndpoints(): bool
    {
        return $this->urls->isUrlRewritingOn() !== null || $this->urls->routesEndpointAddresses();
    }

    /**
     * @return string For the documentation of a field: "only where ..."
     */
    public function describe(string $where): string
    {
        return match ($where) {
            self::CBX_SHOWS_PRODUCTS => 'CBX shows the products (not in Magento)',
            self::CBX_HAS_CHECKOUT => 'the checkout is the one of CBX (not in Magento)',
            self::CBX_SETS_PRICES => 'CBX has the currencies and taxes (not in Magento)',
            self::HOST_HAS_CHECKOUT => 'the host has the checkout (Magento)',
            self::HOST_HAS_ACCOUNTS => 'the host has accounts',
            self::HOST_HAS_SIGN_IN_PAGE => 'the host has a sign-in page of its own',
            self::HOST_HAS_GROUPS => 'CBX puts accounts into groups of the website (Joomla, WordPress)',
            self::HOST_HAS_ACCOUNT_GROUPS => 'a customer group stands for a group of the host (Joomla, Magento)',
            self::HOST_KEEPS_PAGES => 'the host keeps a page for each product and list (WordPress)',
            self::HOST_ROUTES_ENDPOINTS => 'the host passes addresses under /cbx-api/ on',
            self::SHOP_ADDRESS_IS_ASKED => 'the host does not know the shop\'s address by itself (Joomla)',
            self::LANGUAGES_ARE_ASKED => 'the languages are chosen in CBX (not in WordPress)',
            default => $where,
        };
    }
}
