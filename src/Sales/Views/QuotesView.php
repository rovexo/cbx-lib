<?php

namespace Rovexo\CbxCore\Sales\Views;

use Commerce2QuoteService;
use ConfigboxBackOfficePermissions;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerce2SettingsFields;
use ConfigboxCommerceEnums;
use ConfigboxQuotePricing;
use ConfigboxUpdateHelper;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Mvc\ViewTools as KenedoViewHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Models\QuoteModel as ConfigboxModelQuote;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilters;
use Rovexo\CbxCore\Sales\Views\QuotesView as ConfigboxViewQuotes;

use function array_column;
use function array_flip;
use function array_intersect_key;
use function array_merge;
use function in_array;
use function is_array;

#[LegacyName('ConfigboxViewQuotes')]
class QuotesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'quotes';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'quotes';

	/** @var string How new quotes get their prices, in words (the store's setting) */
	public $quotePricingModeLabel = '';

	/** @var int */
	public $quoteValidityDays = 30;

	/** @var bool False for a regional sales manager, who reads the line but cannot open the settings */
	public $mayOpenSettings = true;

	/** @var int Quotes waiting for their prices */
	public $waitingCount = 0;

	/** @var string The Settings screen, its Quotes group unfolded - where the two above are changed */
	public $urlSettings = '';

	/** The session key the filter panel's values live under (they outlast paging and sorting) */
	const FILTER_SESSION_KEY = 'cbx_quote_list_filters';

	/** @var array The filter panel's values (ConfigboxQuotePricing::cleanFilters()) */
	public $quoteFilters = array();

	/** @var int How many of them are set */
	public $activeFilterCount = 0;

	/**
	 * @var QuoteListFilter[] The filters the panel shows, by key, in the order of their positions - the list's own
	 *                        and those a store added (QuoteListFilters::getPanelFilters())
	 */
	public $quotePanelFilters = array();

	/** @var array ConfigboxQuotePricing::getFilterChoices() - for a template from before the panel read its filters */
	public $filterChoices = array();

	/** @var string The list's own address, for the panel's form */
	public $urlList = '';

	/** @var string The list's address with every filter lifted */
	public $urlReset = '';

	/**
	 * @return ConfigboxModelQuote
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelQuote');
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/quotesList::initOnce';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/quotesList::initEach';
		return $calls;
	}

	/**
	 * The filter panel above the list has every filter of the quote's own fields, so Kenedo's filter row shows only
	 * those of fields a store added (model_property_customization/quote.php). A value it remembered for one of the
	 * quote's own no longer applies.
	 *
	 * @return string[]
	 */
	function getFiltersFromUpdatedState() {
		return array_intersect_key(parent::getFiltersFromUpdatedState(), array_flip($this->getStoreFilterNames()));
	}

	/**
	 * @param string[] $filters
	 * @return string[]
	 */
	function getFilterInputs($filters) {
		return array_intersect_key(parent::getFilterInputs($filters), array_flip($this->getStoreFilterNames()));
	}

	/**
	 * @return string[] The filter names of the fields a store added to the quote
	 */
	protected function getStoreFilterNames() {

		$model = $this->getDefaultModel();
		$ownFields = array_column($model->getPropertyDefinitions(), 'name');
		$names = array();

		foreach ($model->getProperties() as $property) {
			if (!in_array($property->propertyName, $ownFields, true) && $property->getFilterName()) {
				$names = array_merge($names, (array) $property->getFilterName());
			}
		}

		return $names;
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TITLE_QUOTES');
	}

	function prepareTemplateVarsList() {

		// Quotes past their validity say so in the lists, counts and filters.
		if (ConfigboxUpdateHelper::tableExists('#__cbx_quote')) {
			Commerce2QuoteService::markExpiredQuotes();
		}

		// The filter panel: `qp[...]` with `qp_apply` sets it, `qp_reset` clears it; otherwise the values
		// stay from before - so Kenedo's own reloads (paging, sorting) keep them. Other filters start
		// on the first page.
		if (KRequest::getInt('qp_reset', 0) || KRequest::getInt('qp_apply', 0)) {
			KenedoViewHelper::setState($this->getListInstanceKey().'.listing_start', 0);
		}
		if (KRequest::getInt('qp_reset', 0)) {
			KSession::delete(self::FILTER_SESSION_KEY, 'com_configbox');
		}
		elseif (KRequest::getInt('qp_apply', 0)) {
			KSession::set(self::FILTER_SESSION_KEY, ConfigboxQuotePricing::cleanFilters((array) KRequest::getArray('qp', array())), 'com_configbox');
		}

		$stored = KSession::get(self::FILTER_SESSION_KEY, array(), 'com_configbox');
		$this->quoteFilters = ConfigboxQuotePricing::cleanFilters(is_array($stored) ? $stored : array());

		$defaults = ConfigboxQuotePricing::getFilterDefaults();
		$this->activeFilterCount = 0;
		foreach ($this->quoteFilters as $name => $value) {
			if ($value !== $defaults[$name]) {
				$this->activeFilterCount++;
			}
		}

		// Only this list's reads are filtered - opening a quote never is.
		ConfigboxModelQuote::$listFilters = $this->activeFilterCount ? $this->quoteFilters : null;

		$this->urlReset = KLink::getRoute(ConfigboxQuotePricing::getListLink(array()), false);
		$this->listFilterResetUrl = $this->activeFilterCount ? $this->urlReset : '';

		parent::prepareTemplateVarsList();

		ConfigboxModelQuote::$listFilters = null;

		$listFilters = Cbx::get(QuoteListFilters::class);
		$this->quotePanelFilters = $listFilters->getPanelFilters(QuoteListFilters::LIST_BACK_OFFICE);
		$this->filterChoices = $listFilters->getRememberedChoices();
		$this->urlList = KLink::getRoute('index.php?option=com_configbox&controller=quotes', false);

		// The filter panel folds behind the list's Filters button with the store's own field filters
		// (default-table.php). The filters stay set (session) until reset; paging and sorting work on top.
		$this->listFiltersHtml = $this->getViewOutput('filters');
		$this->listFiltersInUse = ($this->activeFilterCount > 0);

		$this->quotePricingModeLabel = (string) (ConfigboxCommerceEnums::quotePricingMode()[Commerce2QuoteService::getStorePricingMode()] ?? '');
		$this->quoteValidityDays = Commerce2QuoteService::getValidityDays();
		$this->urlSettings = ConfigboxCommerce2SettingsFields::getSettingsLink('quotes_start');
		$this->mayOpenSettings = ConfigboxBackOfficePermissions::canEditSettings();

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_quote` WHERE `status` = 'requested' AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('`sales_partner_id`'));
		$this->waitingCount = (int) $db->loadResult();
	}

}
