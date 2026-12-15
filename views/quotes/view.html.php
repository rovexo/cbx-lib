<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewQuotes extends KenedoView {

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

	/** @var array ConfigboxQuotePricing::getFilterChoices() */
	public $filterChoices = array();

	/** @var string The list's own address, for the panel's form */
	public $urlList = '';

	/**
	 * @return ConfigboxModelQuote
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelQuote');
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
		// stay from before - so Kenedo's own reloads (paging, sorting, its filters) keep them.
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

		parent::prepareTemplateVarsList();

		ConfigboxModelQuote::$listFilters = null;

		$this->filterChoices = ConfigboxQuotePricing::getFilterChoices();
		$this->urlList = KLink::getRoute('index.php?option=com_configbox&controller=quotes', false);

		$this->quotePricingModeLabel = (string) (ConfigboxCommerceEnums::quotePricingMode()[Commerce2QuoteService::getStorePricingMode()] ?? '');
		$this->quoteValidityDays = Commerce2QuoteService::getValidityDays();
		$this->urlSettings = ConfigboxCommerce2SettingsFields::getSettingsLink('quotes_start');
		$this->mayOpenSettings = ConfigboxBackOfficePermissions::canEditSettings();

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_quote` WHERE `status` = 'requested' AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('`sales_partner_id`'));
		$this->waitingCount = (int) $db->loadResult();
	}

}
