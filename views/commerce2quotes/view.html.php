<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxViewCommerce2Quotes — the storefront quote list for the current party (quotes it raised or that
 * were raised for it). Ownership-scoped.
 */
class ConfigboxViewCommerce2Quotes extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'commerce2quotes';

	/** @var int */
	public $partyId;
	/** @var object[] */
	public $quotes = array();
	/** @var string[] quote_id => detail URL */
	public $quoteUrls = array();
	/** @var string[] status key => localized label */
	public $statusLabels = array();

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_STORE_QUOTES_TITLE');
	}

	/** Append the styling/test hook class to the wrapper (see the note in ConfigboxViewCommerce2Exit). */
	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'commerce2-quotes-view';
		return $classes;
	}

	function prepareTemplateVars() {

		// Quotes past their validity say so in the lists, counts and filters.
		if (ConfigboxUpdateHelper::tableExists('#__cbx_quote')) {
			Commerce2QuoteService::markExpiredQuotes();
		}

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			throw new Exception('The Commerce 2 subsystem is not active.');
		}
		if (KenedoPlatform::p()->isLoggedIn() == false) {
			throw new Exception(KText::_('COMMERCE2_STORE_NOT_LOGGED_IN'));
		}

		$this->partyId = (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty();

		$quoteModel = KenedoModel::getModel('ConfigboxModelQuote');
		$this->quotes = $quoteModel->getQuotesForParty($this->partyId);

		$this->statusLabels = ConfigboxCommerceEnums::quoteStatus();

		foreach ($this->quotes as $q) {
			$this->quoteUrls[$q->id] = KLink::getRoute('index.php?option=com_configbox&controller=commerce2quotes&task=showQuote&quote_id='.(int) $q->id, false);
		}
	}

}
