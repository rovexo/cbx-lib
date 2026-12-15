<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerCommerce2Addresses — the storefront address book (distinct from the admin `addresses`
 * controller). Lists and creates cbx_address rows for the CURRENT party only. A posted party_id is never
 * trusted: every saved address is forced onto the resolved current party.
 *
 * Gated on the Commerce 2 mode + a logged-in CMS user, like the rest of the storefront.
 */
class ConfigboxControllerCommerce2Addresses extends KenedoController {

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

		// On the way through checkout (cart_id) the address is added right here. Otherwise the
		// address book is a tab of the customer area - for everybody but a sales partner's people,
		// who keep their customers' addresses in the partner area.
		if (KRequest::getInt('cart_id') === 0 && ConfigboxCommerce2CustomerArea::isCurrentUserInArea()) {
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('addresses'), false));
			$this->redirect();
			return;
		}

		$this->getDefaultView()->display();
	}

	/**
	 * Shared gate: mode on + logged in. Returns the current party id, or false after redirecting to the cart.
	 *
	 * @return int|false
	 */
	protected function guard() {

		if (ConfigboxCommerce2Settings::isEnabled() == false || KenedoPlatform::p()->isLoggedIn() == false) {
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}

		return (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty();
	}

	/**
	 * Create an address for the current party from the posted fields, then return to the exit screen (carrying
	 * cart_id) so the new address is immediately selectable, or to the address list if there is no cart context.
	 */
	function save() {

		$partyId = $this->guard();
		if ($partyId === false) { return; }

		$model = $this->getDefaultModel();

		// Read the address fields from the request, then FORCE ownership + a fresh insert. Never trust a
		// posted id or party_id — this controller only ever writes the current user's own addresses.
		$data = $model->getDataFromRequest();
		$data->id = 0;
		$data->party_id = $partyId;

		// store() THROWS on refusal since the exceptions conversion - the `=== false` branch it
		// replaced was dead code, so a refused address rendered the host's error page mid-checkout
		// instead of this message. The refusal's own field messages ride along; they are what the
		// customer can act on.
		try {
			$model->prepareForStorage($data);
			$model->store($data);
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_ADDRESS_SAVED'), 'notice');
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_ADDRESS_SAVE_FAILED').' '.implode(' ', $e->getMessages()));
		}
		catch (KenedoSystemException $e) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_ADDRESS_SAVE_FAILED'));
		}

		$cartId = KRequest::getInt('cart_id');
		if ($cartId) {
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=commerce2exit&cart_id='.(int) $cartId, false));
		}
		else {
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=commerce2addresses&task=display', false));
		}
		$this->redirect();
	}

}
