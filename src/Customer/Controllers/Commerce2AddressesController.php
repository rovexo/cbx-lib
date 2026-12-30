<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use Commerce2FreezeService;
use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Settings;
use ConfigboxCountryHelper;
use ConfigboxStepAddresses;
use ConfigboxStorefrontCommerceHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Customer\Controllers\Commerce2AddressesController as ConfigboxControllerCommerce2Addresses;
use Rovexo\CbxCore\Customer\Models\AddressModel as ConfigboxModelAddress;
use Rovexo\CbxCore\Customer\Views\Commerce2AddressesView as ConfigboxViewCommerce2Addresses;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function implode;

/**
 * ConfigboxControllerCommerce2Addresses — the storefront address book (distinct from the admin `addresses`
 * controller). Lists and creates cbx_address rows for the CURRENT party only. A posted party_id is never
 * trusted: every saved address is forced onto the resolved current party.
 *
 * Gated on the Commerce 2 mode + a logged-in CMS user, like the rest of the storefront.
 */
#[LegacyName('ConfigboxControllerCommerce2Addresses')]
class Commerce2AddressesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2addresses';

	/**
	 * @return ConfigboxModelAddress
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelAddress');
	}

	/**
	 * @return ConfigboxViewCommerce2Addresses
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCommerce2Addresses');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {
		if ($this->guard() === false) { return; }

		// .../checkout/addresses: on the way through the checkout, with the visitor's current cart
		if (KRequest::getInt('checkout')) {
			ConfigboxStepAddresses::useCurrentCart();
		}

		// The address book is the customer area's Addresses tab. From the cart exit (cart_id) the tab opens with
		// its form and leads back there after saving, the new address chosen (ConfigboxCommerce2CustomerArea::
		// getAddAddressLink()).
		if (ConfigboxCommerce2CustomerArea::isCurrentUserInArea()) {
			$link = KRequest::getInt('cart_id') ? ConfigboxCommerce2CustomerArea::getAddAddressLink(KRequest::getInt('cart_id'), $this->getDefaultView()->getWay()) : ConfigboxCommerce2CustomerArea::getAreaLink('addresses');
			$this->setRedirect(KLink::getRoute($link, false));
			$this->redirect();
			return;
		}

		// A sales partner's people keep their customers' addresses in the partner area; this page only adds one
		// of their own on the way through the cart exit
		if (KRequest::getInt('cart_id') === 0) {
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink(), false));
			$this->redirect();
			return;
		}

		$this->getDefaultView()->display();
	}

	/**
	 * Shared gate: mode on + logged in. Returns false after redirecting to the cart.
	 *
	 * @return bool
	 */
	protected function guard() {

		if (ConfigboxCommerce2Settings::isEnabled() == false || KenedoPlatform::p()->isLoggedIn() == false) {
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}

		return true;
	}

	/**
	 * Create an address for the current party from the posted fields, then return to the exit screen (carrying
	 * cart_id) so the new address is immediately selectable, or to the address list if there is no cart context.
	 */
	function save() {

		if ($this->guard() === false) { return; }

		$model = $this->getDefaultModel();

		// Read the address fields from the request, then FORCE ownership (below) + a fresh insert. Never trust a
		// posted id or party_id — this controller only ever writes the current user's own addresses.
		$data = $model->getDataFromRequest();
		$data->id = 0;

		// store() THROWS on refusal since the exceptions conversion - the `=== false` branch it
		// replaced was dead code, so a refused address rendered the host's error page mid-checkout
		// instead of this message. The refusal's own field messages ride along; they are what the
		// customer can act on.
		try {
			$data->party_id = (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty();
			$model->prepareForStorage($data);
			$model->store($data);

			// The county chosen from the store's list, where it is one of the address's state
			$stateId = Commerce2FreezeService::stateIdForSubdivision((int) ConfigboxCountryHelper::getCountryIdByCountry2Code($data->country_code), $data->subdivision_code);
			if ($stateId && KRequest::getInt('county_id')) {
				ConfigboxStorefrontCommerceHelper::setAddressRegion((int) $data->id, $stateId, KRequest::getInt('county_id'));
			}

			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_ADDRESS_SAVED'), 'notice');
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_ADDRESS_SAVE_FAILED').' '.implode(' ', $e->getMessages()), 'error');
		}
		catch (KenedoSystemException $e) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_ADDRESS_SAVE_FAILED'), 'error');
		}

		$cartId = KRequest::getInt('cart_id');
		if ($cartId) {
			$this->setRedirect(KLink::getRoute(ConfigboxStepAddresses::getExitLink($cartId, $this->getDefaultView()->getWay()), false));
		}
		else {
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=commerce2addresses&task=display', false));
		}
		$this->redirect();
	}

	/**
	 * The address of this page on the way through the checkout (ConfigboxStepAddresses): .../checkout/addresses.
	 * The address book itself is a tab of the customer area.
	 *
	 * @param string[] $queryParameters
	 * @return string[]
	 */
	function getUrlSegments(&$queryParameters) {
		return ConfigboxStepAddresses::getUrlSegments($queryParameters);
	}

}
