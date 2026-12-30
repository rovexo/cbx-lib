<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Settings;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Controllers\Commerce2CustomerController as ConfigboxControllerCommerce2customer;
use Rovexo\CbxCore\Customer\Controllers\Commerce2CustomerRequestController as ConfigboxControllerCommerce2customerrequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Sales\Views\Commerce2UnavailableView as ConfigboxViewCommerce2Unavailable;

/**
 * ConfigboxControllerCommerce2customerrequest - the page a company account is asked for on.
 *
 * The company tab of the customer area (ConfigboxControllerCommerce2customer) under an address of
 * its own, so a store can put "Request a company account" into a menu: somebody who has no account
 * yet finds the request form here, somebody who asked finds what the store said, and somebody who
 * belongs to a company already is taken to the customer area.
 *
 * Open to everybody, unlike the area. A visitor fills in the request together with a name, an e-mail
 * address and a password, and sending it creates the shop account, signs them in and files the
 * request (ConfigboxControllerCommerce2customer::apply()). Somebody who has an account already can
 * sign in from here and comes back.
 *
 * Where company accounts are open to everyone (the store's setting) there is nothing to ask for:
 * the page leads to the customer area's company tab, where the account is set up at once.
 */
#[LegacyName('ConfigboxControllerCommerce2customerrequest')]
class Commerce2CustomerRequestController extends ConfigboxControllerCommerce2customer {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2customerrequest';

	function display() {

		// The store does not offer this area: the page says so (the visitor used to land in the cart without a word).
		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			ConfigboxViewCommerce2Unavailable::show(ConfigboxViewCommerce2Unavailable::AREA_CUSTOMER);
			return;
		}

		// The store sells through its sales partners only: no company accounts to ask for. Somebody
		// signed in still has their area (and a request that waits shows there).
		if (ConfigboxCommerce2CustomerArea::isEnabled() == false) {
			if (KenedoPlatform::p()->isLoggedIn()) {
				$this->setRedirect(KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink(), false));
				$this->redirect();
				return;
			}
			ConfigboxViewCommerce2Unavailable::show(ConfigboxViewCommerce2Unavailable::AREA_CUSTOMER, ConfigboxViewCommerce2Unavailable::REASON_CUSTOMERS_OFF);
			return;
		}

		if (KenedoPlatform::p()->isLoggedIn()) {

			$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
			$state = ConfigboxCommerce2CustomerArea::getStateForParty($partyId);

			// Nothing left to ask for: the person belongs to a company, or sets one up themselves.
			if ($state === 'member' || $state === 'partner' || (ConfigboxCommerce2CustomerArea::isOnRequest() == false && $state === 'none')) {
				$this->setRedirect(KLink::getRoute(($state === 'partner') ? ConfigboxCommerce2Partner::getAreaLink() : ConfigboxCommerce2CustomerArea::getAreaLink('company'), false));
				$this->redirect();
				return;
			}
		}
		elseif (ConfigboxCommerce2CustomerArea::isOnRequest() == false) {
			// Open to everyone: the account is set up in the area, after signing in.
			$this->sendToLoginUnlessSignedIn(ConfigboxCommerce2CustomerArea::getAreaLink('company'));
			return;
		}

		$view = $this->getDefaultView();
		// A visitor who signs in from here comes back here, not to the area - and may apply right away.
		$view->pageLink = $this->getPageLink();
		$view->isRequestPage = true;
		$view->display();
	}

	protected function getPageLink() {
		return ConfigboxCommerce2CustomerArea::getRequestLink();
	}

}
