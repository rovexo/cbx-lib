<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxAddressPlace;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Settings;
use ConfigboxStepAddresses;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Customer\Views\Commerce2AddressesView as ConfigboxViewCommerce2Addresses;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * ConfigboxViewCommerce2Addresses — the storefront address book: the addresses the person may order with
 * (their own, then their company's) plus a simple add-address form for their own.
 */
#[LegacyName('ConfigboxViewCommerce2Addresses')]
class Commerce2AddressesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2addresses';

	public $component = 'com_configbox';
	public $controllerName = 'commerce2addresses';

	/** @var int */
	public $partyId;
	/** @var object[] the person's own, then their company's (is_company_address; ConfigboxModelAddress::getUsableAddresses()) */
	public $addresses = array();
	/** @var int cart context carried through so a saved address returns to the exit screen */
	public $cartId = 0;
	/** @var array[] the counties an address can name, per state (ConfigboxAddressPlace::getCountyLists()); empty: no county field */
	public $counties = array();
	/** @var string save action URL */
	public $urlSave;
	/** @var string back-to-exit / back-to-cart URL */
	public $urlBack;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_STORE_ADDRESSES_TITLE');
	}

	/** Append the styling/test hook class to the wrapper (see the note in ConfigboxViewCommerce2Exit). */
	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'commerce2-addresses-view';
		return $classes;
	}

	function prepareTemplateVars() {

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			throw new Exception('The Commerce 2 subsystem is not active.');
		}
		if (KenedoPlatform::p()->isLoggedIn() == false) {
			throw new Exception(KText::_('COMMERCE2_STORE_NOT_LOGGED_IN'));
		}

		$this->partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
		ConfigboxStepAddresses::describePage($this->getPageTitle());

		$addrModel = KenedoModel::getModel('ConfigboxModelAddress');
		$this->addresses = $addrModel->getUsableAddresses($this->partyId);

		$this->counties = ConfigboxAddressPlace::getCountyLists();
		$this->cartId = KRequest::getInt('cart_id');

		$saveUrl = 'index.php?option=com_configbox&controller=commerce2addresses&task=save';
		if ($this->cartId) {
			$saveUrl .= '&cart_id='.(int) $this->cartId.((ConfigboxStepAddresses::getRequestedWay() !== '') ? '&for='.ConfigboxStepAddresses::getRequestedWay() : '');
		}
		$this->urlSave = KLink::getRoute($saveUrl, false);

		if ($this->cartId) {
			$this->urlBack = KLink::getRoute(ConfigboxStepAddresses::getExitLink($this->cartId, $this->getWay()), false);
		}
		else {
			$this->urlBack = KLink::getRoute('index.php?option=com_configbox&view=cart', false);
		}
	}

	/**
	 * @return string The way the visitor comes from and goes back to. An address without one (an old link) leads back to
	 *                the quote request, the page that asks for a saved address.
	 */
	public function getWay() {
		return ConfigboxStepAddresses::getRequestedWay() ?: ConfigboxStepAddresses::WAY_QUOTE;
	}

}
