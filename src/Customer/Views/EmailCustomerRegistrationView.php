<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxUserData;
use ConfigboxUserHelper;
use Rovexo\CbxCore\Customer\Views\EmailCustomerRegistrationView as ConfigboxViewEmailcustomerregistration;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Models\ShopDataModel as ConfigboxModelShopData;

/**
 * The mail a customer gets when the shop made an account for them (ConfigboxUserHelper::sendRegistrationEmail()):
 * the address they sign in with and a link to choose their own password (ConfigboxPasswordSetup).
 *
 * A store's own copy of the template that still prints $passwordClear prints "Choose it yourself at <link>"
 * there instead - never an empty gap and never a password.
 */
#[LegacyName('ConfigboxViewEmailcustomerregistration')]
class EmailCustomerRegistrationView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'emailcustomerregistration';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var ConfigboxUserData Customer data, needs to be set from outside
	 * @see ConfigboxUserHelper::getUser
	 */
	public $customer;

	/**
	 * @var string A sentence that points at the link, never a password: for a store's template
	 *             that prints it (breaking-changes log, December 2026)
	 */
	public $passwordClear = '';

	/**
	 * @var string The link to choose the password (ConfigboxPasswordSetup::createLink()), '' where the host
	 *             sets passwords itself ($hostSetsPassword) or no link could be made
	 */
	public $passwordSetupUrl = '';

	/** @var bool The link has no end date (an account made on the way, ConfigboxGuestAccount) */
	public $linkIsLasting = false;

	/** @var bool The host's own mail lets the customer choose the password (Magento) */
	public $hostSetsPassword = false;

	/** @var string Where the customer signs in, absolute ('' where it is not known) */
	public $loginUrl = '';

	/**
	 * @var object Store information (see backend: Store information)
	 * @see ConfigboxModelShopData::getShopdata
	 */
	public $shopData;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

}