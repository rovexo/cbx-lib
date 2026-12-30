<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxCommerce2Mandate;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Party;
use ConfigboxCurrencyHelper;
use ConfigboxLoginHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Views\Commerce2CompanyView as ConfigboxViewCommerce2Company;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * ConfigboxViewCommerce2Company — the storefront's company account.
 *
 * `state`:
 *   signed_out  what a company account is, and where to sign in
 *   none        the form to set one up
 *   partner     the person belongs to a sales partner - company accounts are for buyers
 *   member      the colleagues, what each may order, and the orders waiting for an approval
 *
 * Shares the partner area's stylesheet (same cards, tables and forms).
 */
#[LegacyName('ConfigboxViewCommerce2Company')]
class Commerce2CompanyView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2company';

	/** The browser's title is the page's (KenedoView::display()). */
	public $setsDocumentTitle = true;

	public $component = 'com_configbox';
	public $controllerName = 'commerce2company';

	/** @var string signed_out | none | partner | member */
	public $state = 'signed_out';

	/** @var object|null The person's membership (ConfigboxCommerce2Mandate::getMembership) */
	public $membership;

	/** @var bool Whether the person administers the company */
	public $isAdmin = false;

	/** @var object[] The members */
	public $members = array();

	/** @var string[] role => label */
	public $roles = array();

	/** @var array The person's own mandate (ConfigboxCommerce2Mandate::getMandate) */
	public $mandate = array();

	/** @var object[] Quotes waiting for an approval, with may_decide */
	public $pending = array();

	/** @var string[] quote id => URL */
	public $quoteUrls = array();

	/** @var int The acting party */
	public $partyId = 0;

	public $currency = '';
	public $urlCreate = '';
	public $urlSaveMember = '';
	public $urlRemoveMember = '';
	public $urlLogin = '';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_COMPANY_TITLE', 'Company account');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-partner.css';
		return $urls;
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'commerce2-partner-view';
		$classes[] = 'commerce2-company-view';
		$classes[] = 'commerce2-company-state-'.$this->state;
		return $classes;
	}

	function prepareTemplateVars() {

		$base = 'index.php?option=com_configbox&controller=commerce2company';

		$this->urlCreate = KLink::getRoute($base.'&task=create', false);
		$this->urlSaveMember = KLink::getRoute($base.'&task=saveMember', false);
		$this->urlRemoveMember = KLink::getRoute($base.'&task=removeMember', false);
		$this->currency = (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;
		$this->roles = ConfigboxCommerce2Mandate::getRoles();

		if (KenedoPlatform::p()->isLoggedIn() == false) {
			$this->state = 'signed_out';
			$this->urlLogin = ConfigboxLoginHelper::getLoginUrl(isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '');
			$this->addViewCssClasses();
			return;
		}

		$this->partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
		$this->membership = ConfigboxCommerce2Mandate::getMembership($this->partyId);

		if (!$this->membership) {
			$this->state = ConfigboxCommerce2Partner::getPartnerForParty($this->partyId) ? 'partner' : 'none';
			$this->addViewCssClasses();
			return;
		}

		$this->state = 'member';
		$this->isAdmin = ($this->membership->role === ConfigboxCommerce2Mandate::ROLE_ADMIN);
		$this->members = ConfigboxCommerce2Mandate::getMembers((int) $this->membership->to_party_id);
		$this->mandate = ConfigboxCommerce2Mandate::getMandate($this->partyId);
		$this->pending = ConfigboxCommerce2Mandate::getPendingFor($this->partyId);

		foreach ($this->pending as $quote) {
			$this->quoteUrls[$quote->id] = KLink::getRoute('index.php?option=com_configbox&controller=commerce2quotes&task=showQuote&quote_id='.(int) $quote->id, false);
		}

		$this->addViewCssClasses();
	}

}
