<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxViewCommerce2Addresses — the storefront address book: the addresses the person may order with
 * (their own, then their company's) plus a simple add-address form for their own.
 */
class ConfigboxViewCommerce2Addresses extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'commerce2addresses';

	/** @var int */
	public $partyId;
	/** @var object[] the person's own, then their company's (is_company_address; ConfigboxModelAddress::getUsableAddresses()) */
	public $addresses = array();
	/** @var int cart context carried through so a saved address returns to the exit screen */
	public $cartId = 0;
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

		$this->cartId = KRequest::getInt('cart_id');

		$saveUrl = 'index.php?option=com_configbox&controller=commerce2addresses&task=save';
		if ($this->cartId) {
			$saveUrl .= '&cart_id='.(int) $this->cartId;
		}
		$this->urlSave = KLink::getRoute($saveUrl, false);

		if ($this->cartId) {
			$this->urlBack = KLink::getRoute(ConfigboxStepAddresses::getExitLink($this->cartId), false);
		}
		else {
			$this->urlBack = KLink::getRoute('index.php?option=com_configbox&view=cart', false);
		}
	}

}
