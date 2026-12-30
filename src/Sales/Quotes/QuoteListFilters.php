<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes;

use KenedoObserver;
use KenedoPlatform;
use KLog;
use ReflectionClass;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Autoloader;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Pricing\QuotePricing\PricerNames;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerIdentity;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\VisibleIds;
use Stringable;

/**
 * The filters of the quote lists - the storefront page "Quotes" of the people who price and the back office's
 * Quotes: which there are, what a request may put into them, what their dropdowns offer, and the address of the
 * back office's list narrowed to some of them. QuoteList turns them into the query.
 *
 * Each filter is a QuoteListFilter. The lists' own are the classes of Filters/ (getBuiltInClasses()); a store
 * adds one as a class in its customization folder, and replaces one of the lists' own with a class of the same
 * file name that extends it, or with any filter of the same key:
 *
 *   <customization>/src/Sales/Quotes/Filters/<Name>.php   class CbxCustom\Sales\Quotes\Filters\<Name> extends QuoteListFilter
 *
 * @see docs/technical/com_configbox_quote_pricing.md
 * @see docs/customization/com_configbox_back_office_documents.md
 */
class QuoteListFilters
{
    /** The back office's Quotes (views/quotes) */
    public const LIST_BACK_OFFICE = 'back_office';

    /** The storefront page "Quotes" of the people who price (views/quotepricing) */
    public const LIST_PRICING = 'pricing';

    /** Where a store's filters are, under the `src/` of its customization folder and under `CbxCustom\` */
    protected const STORE_PATH = 'Sales/Quotes/Filters';

    /** @var array<string, QuoteListFilter>|null By key, the lists' own first; null until they were looked for */
    protected ?array $all = null;

    /** @var array<string, true> The keys of the lists' own filters */
    protected array $builtInKeys = [];

    /** @var array{managers: array<int, string>, partners: array<int, string>, releasedBy: array<int, string>, countries: array<string, string>}|null */
    protected ?array $choices = null;

    public function __construct(protected PricerNames $names, protected ManagerIdentity $managerIdentity, protected VisibleIds $visibleIds)
    {
    }

    /**
     * The lists' own filters, in the order of the cleaned filters (getDefaults()).
     *
     * @return list<class-string<QuoteListFilter>>
     */
    protected function getBuiltInClasses(): array
    {
        return [
            Filters\PricingFilter::class,        // auto | on_request | '' (both)
            Filters\FromFilter::class,           // partners (raised by a sales partner) | direct (direct customers) | '' (both)
            Filters\StatusFilter::class,
            Filters\ManagerFilter::class,        // regional sales manager id
            Filters\PartnerFilter::class,        // sales partner (company) id
            Filters\CustomerFilter::class,       // words of the customer's or company's name
            Filters\SearchFilter::class,         // q: quote number or sales partner code
            Filters\RequestedFromFilter::class,
            Filters\RequestedToFilter::class,
            Filters\ReleasedFromFilter::class,
            Filters\ReleasedToFilter::class,
            Filters\ReleasedByFilter::class,
            Filters\AwaitingFilter::class,       // only quotes waiting for prices
            Filters\OverdueFilter::class,        // sent quotes past their validity
            Filters\AmountMinFilter::class,
            Filters\AmountMaxFilter::class,
            Filters\CountryFilter::class,        // the sales partner's country (ISO code)
            Filters\ReferenceFilter::class,      // part of the buyer's own reference
            Filters\CostCenterFilter::class,     // part of the buyer's cost centre
        ];
    }

    /**
     * Every filter there is: the lists' own, then the store's (<customization>/src/Sales/Quotes/Filters/). A
     * store's filter with the key of one of the lists' own stands in its place. Observers of
     * onConfigboxGetQuoteListFilters have the last word.
     *
     * @return array<string, QuoteListFilter> By key
     */
    public function getAll(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }

        $filters = [];
        $builtInFiles = [];

        foreach ($this->getBuiltInClasses() as $class) {
            $filter = $this->createFilter($class);

            if ($filter !== null) {
                $filters[$filter->getKey()] = $filter;
                $builtInFiles[\substr((string) \strrchr($class, '\\'), 1)] = true;
            }
        }

        $this->builtInKeys = \array_fill_keys(\array_keys($filters), true);

        foreach ($this->findStoreClasses() as $name => $class) {
            // A class of the file name of one of the lists' own stood in for it already (Container)
            if (isset($builtInFiles[$name])) {
                continue;
            }

            $filter = $this->createFilter($class);

            if ($filter !== null) {
                $filters[$filter->getKey()] = $filter;
            }
        }

        $this->all = [];

        foreach ($this->askObservers($filters) as $filter) {
            if ($filter instanceof QuoteListFilter && $this->isKey($filter->getKey())) {
                $this->all[$filter->getKey()] = $filter;
            }
        }

        return $this->all;
    }

    /**
     * Lets observers of onConfigboxGetQuoteListFilters add, replace or take out filters for this request.
     *
     * @param array<string, QuoteListFilter> $filters By key
     * @return array<array-key, mixed> What the observers left: anything, so it is checked again
     */
    protected function askObservers(array $filters): array
    {
        KenedoObserver::triggerEvent('onConfigboxGetQuoteListFilters', [&$filters]);

        return $filters;
    }

    /**
     * The filters a list shows, in the order of their positions.
     *
     * @param string $list LIST_BACK_OFFICE or LIST_PRICING
     * @return array<string, QuoteListFilter> By key
     */
    public function getPanelFilters(string $list): array
    {
        $filters = [];

        foreach ($this->getByPosition() as $key => $filter) {
            if ($filter->isOfferedIn($list)) {
                $filters[$key] = $filter;
            }
        }

        return $filters;
    }

    /**
     * Of the filters a list shows, those that are not the lists' own - for a page that writes out the inputs of
     * the lists' own itself (the storefront page) and lets the others follow.
     *
     * @param string $list LIST_BACK_OFFICE or LIST_PRICING
     * @return array<string, QuoteListFilter> By key
     */
    public function getAddedFilters(string $list): array
    {
        return \array_diff_key($this->getPanelFilters($list), $this->builtInKeys);
    }

    /**
     * Every filter in the order of the positions: the order of the inputs, and of the conditions in the query.
     *
     * @return array<string, QuoteListFilter> By key
     */
    public function getByPosition(): array
    {
        $filters = $this->getAll();
        \uasort($filters, static fn (QuoteListFilter $a, QuoteListFilter $b): int => $a->getPosition() <=> $b->getPosition());

        return $filters;
    }

    /**
     * Forgets the filters found and the dropdowns' choices: they are looked for again (tests, a process that
     * serves many requests).
     */
    public function forget(): void
    {
        $this->all = null;
        $this->builtInKeys = [];
        $this->choices = null;
    }

    /**
     * @return array<string, class-string> The classes of the store's filter folder, by file name without ".php"
     */
    protected function findStoreClasses(): array
    {
        $dir = Autoloader::getCustomDir();
        $dir = ($dir !== '') ? $dir . '/' . self::STORE_PATH : '';

        if ($dir === '' || !\is_dir($dir)) {
            return [];
        }

        $classes = [];

        foreach (\scandir($dir) ?: [] as $file) {
            if (!\preg_match('/^([A-Za-z][A-Za-z0-9_]*)\.php$/', $file, $match)) {
                continue;
            }

            $class = Autoloader::CUSTOM_PREFIX . \strtr(self::STORE_PATH, '/', '\\') . '\\' . $match[1];

            if (!\class_exists($class)) {
                KLog::log('Quote list filters: ' . self::STORE_PATH . '/' . $file . ' of the customization folder has no class ' . $class . '.', 'error');
                continue;
            }

            $classes[$match[1]] = $class;
        }

        return $classes;
    }

    /**
     * @param class-string $class
     * @return QuoteListFilter|null Null for a class that is no filter (logged), or one that only others build on (abstract)
     */
    protected function createFilter(string $class): ?QuoteListFilter
    {
        if ((new ReflectionClass($class))->isAbstract()) {
            return null;
        }

        if (!\is_subclass_of($class, QuoteListFilter::class)) {
            KLog::log('Quote list filters: ' . $class . ' does not extend ' . QuoteListFilter::class . '.', 'error');

            return null;
        }

        // Through the container: a filter names the services it needs in its constructor, and a store's class of
        // the same path stands in for one of the lists' own
        $filter = Cbx::make($class);

        if (!$this->isKey($filter->getKey())) {
            KLog::log('Quote list filters: the key "' . $filter->getKey() . '" of ' . $class . ' is none (small letters, digits and _, a letter first, 40 at most).', 'error');

            return null;
        }

        return $filter;
    }

    protected function isKey(string $key): bool
    {
        return \preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key) === 1;
    }

    /**
     * The filters the lists offer, with their defaults.
     *
     * @return array<string, int|string> name => default
     */
    #[LegacyName('ConfigboxQuotePricing::getFilterDefaults')]
    public function getDefaults(): array
    {
        $defaults = [];

        foreach ($this->getAll() as $key => $filter) {
            $defaults[$key] = $filter->getDefault();
        }

        return $defaults;
    }

    /**
     * The address of the back office's Quotes with its filter panel set to exactly these filters - every
     * other one lifted, as the panel is remembered.
     *
     * @param array<array-key, mixed> $filters name => value (getDefaults()); empty = all quotes
     * @return string The address, before routing
     */
    #[LegacyName('ConfigboxQuotePricing::getListLink')]
    public function getListLink(array $filters): string
    {
        $link = 'index.php?option=com_configbox&controller=quotes';

        if (!$filters) {
            return $link . '&qp_reset=1';
        }

        return $link . '&' . \http_build_query(['qp_apply' => 1, 'qp' => $filters], '', '&');
    }

    /**
     * @param array<array-key, mixed> $input Raw (request) values
     * @return array<string, int|string> The filters, cleaned (QuoteListFilter::clean()): every filter of getDefaults(), a number where
     *                                   its default is one
     */
    #[LegacyName('ConfigboxQuotePricing::cleanFilters')]
    public function clean(array $input): array
    {
        $out = [];

        foreach ($this->getAll() as $key => $filter) {
            if (!isset($input[$key])) {
                $out[$key] = $filter->getDefault();
                continue;
            }

            $given = $input[$key];

            $out[$key] = $filter->clean((\is_scalar($given) || $given instanceof Stringable) ? \trim((string) $given) : '');
        }

        return $out;
    }

    /**
     * getChoices(), asked once: for the filters, which each show a part of it.
     *
     * @return array{managers: array<int, string>, partners: array<int, string>, releasedBy: array<int, string>, countries: array<string, string>}
     */
    public function getRememberedChoices(): array
    {
        return $this->choices ??= $this->getChoices();
    }

    /**
     * The choices of the list's dropdowns - narrowed to their own partners' for a regional sales manager.
     *
     * @return array{managers: array<int, string>, partners: array<int, string>, releasedBy: array<int, string>, countries: array<string, string>}
     *         managers (id => name), partners (id => name (code)), releasedBy (user id => name), countries (code => code)
     */
    #[LegacyName('ConfigboxQuotePricing::getFilterChoices')]
    public function getChoices(): array
    {
        $db = KenedoPlatform::getDb();
        $restricted = $this->managerIdentity->isRestricted();
        $visible = $restricted ? \array_map('intval', $this->visibleIds->getPartnerIds()) : [];
        $partnerWhere = $restricted ? ($visible ? ' AND sp.`id` IN (' . \implode(',', $visible) . ')' : ' AND 0 = 1') : '';

        $db->setQuery('SELECT `id`, `display_name` FROM `#__cbx_regional_sales_manager` ORDER BY `display_name`');
        $managers = [];

        foreach (Row::listOf((array) $db->loadObjectList()) as $row) {
            $managers[$row->int('id')] = $row->string('display_name');
        }

        $db->setQuery('SELECT sp.`id`, sp.`company_name`, sp.`partner_code`, sp.`country_code` FROM `#__cbx_company` AS sp
				WHERE sp.`id` IN (SELECT DISTINCT `sales_partner_id` FROM `#__cbx_quote` WHERE `sales_partner_id` IS NOT NULL)' . $partnerWhere . '
				ORDER BY sp.`company_name`');
        $partners = [];
        $countries = [];

        foreach (Row::listOf((array) $db->loadObjectList()) as $row) {
            $partners[$row->int('id')] = \trim($row->string('company_name') . (!empty($row->raw('partner_code')) ? ' (' . $row->string('partner_code') . ')' : ''));

            if ($row->string('country_code') !== '') {
                $countries[$row->string('country_code')] = $row->string('country_code');
            }
        }

        \ksort($countries);

        $db->setQuery('SELECT DISTINCT `released_by_user_id` FROM `#__cbx_quote` WHERE `released_by_user_id` IS NOT NULL');
        $releasedBy = [];

        foreach ((array) $db->loadResultList() as $userId) {
            $userId = \is_scalar($userId) ? (int) $userId : 0;
            $releasedBy[$userId] = $this->names->getAccountName($userId);
        }

        \asort($releasedBy);

        return ['managers' => $restricted ? [] : $managers, 'partners' => $partners, 'releasedBy' => $releasedBy, 'countries' => $countries];
    }
}
