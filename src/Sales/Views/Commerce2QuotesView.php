<?php

namespace Rovexo\CbxCore\Sales\Views;

use Commerce2QuoteService;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Settings;
use ConfigboxUpdateHelper;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Views\Commerce2QuotesView as ConfigboxViewCommerce2Quotes;

/**
 * ConfigboxViewCommerce2Quotes — the storefront quote list for the current party (quotes it raised or that
 * were raised for it). Ownership-scoped.
 */
#[LegacyName('ConfigboxViewCommerce2Quotes')]
class Commerce2QuotesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2quotes';

	public $component = 'com_configbox';
	public $controllerName = 'commerce2quotes';

	/** @var int */
	public $partyId;
	/** @var object[] */
	public $quotes = array();
	/** @var string[] quote_id => detail URL */
	public $quoteUrls = array();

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

		$this->partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();

		$quoteModel = KenedoModel::getModel('ConfigboxModelQuote');
		$this->quotes = $quoteModel->getQuotesForParty($this->partyId);

		foreach ($this->quotes as $q) {
			$this->quoteUrls[$q->id] = KLink::getRoute('index.php?option=com_configbox&controller=commerce2quotes&task=showQuote&quote_id='.(int) $q->id, false);
		}
	}

}
