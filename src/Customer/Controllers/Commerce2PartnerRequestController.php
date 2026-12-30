<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Party;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Controllers\Commerce2PartnerController as ConfigboxControllerCommerce2Partner;
use Rovexo\CbxCore\Customer\Controllers\Commerce2PartnerRequestController as ConfigboxControllerCommerce2partnerrequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Sales\Views\Commerce2UnavailableView as ConfigboxViewCommerce2Unavailable;

/**
 * ConfigboxControllerCommerce2partnerrequest - the page a sales partner account is requested on.
 *
 * The same page as the partner area (ConfigboxControllerCommerce2Partner), under an address of its
 * own so a store can put "Become a sales partner" into a menu next to - or instead of - the area:
 * somebody who has no account yet finds the request form here, somebody who asked finds what the
 * store said, and somebody whose company is a sales partner already is taken to the area.
 *
 * Open to everybody, unlike the area. The point of it is to GET an account: a visitor fills in the
 * application together with a name, an e-mail address and a password, and sending it creates the
 * shop account, signs them in and files the request (ConfigboxControllerCommerce2Partner::apply()).
 * Somebody who has an account already can sign in from here and comes back.
 */
#[LegacyName('ConfigboxControllerCommerce2partnerrequest')]
class Commerce2PartnerRequestController extends ConfigboxControllerCommerce2Partner {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2partnerrequest';

	function display() {

		// The store does not offer this area: the page says so (the visitor used to land in the cart without a word).
		if (ConfigboxCommerce2Partner::isEnabled() == false) {
			ConfigboxViewCommerce2Unavailable::show(ConfigboxViewCommerce2Unavailable::AREA_PARTNER);
			return;
		}

		if (KenedoPlatform::p()->isLoggedIn()) {

			$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();

			// Nothing left to ask for: the company sells already.
			if (ConfigboxCommerce2Partner::getStateForParty($partyId) === ConfigboxCommerce2Partner::STATUS_APPROVED) {
				$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink(), false));
				$this->redirect();
				return;
			}
		}

		$view = $this->getDefaultView();
		// A visitor who signs in from here comes back here, not to the area - and may apply right away.
		$view->pageLink = $this->getPageLink();
		$view->visitorMayApply = true;
		$view->display();
	}

	protected function getPageLink() {
		return ConfigboxCommerce2Partner::getRequestLink();
	}

}
