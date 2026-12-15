<?php
class ConfigboxPermissionHelper {

	static function canSeePricing($userId = NULL) {

		$groupId = ConfigboxUserHelper::getGroupId($userId);
		$group = ConfigboxUserHelper::getGroupData($groupId);
		return (boolean)$group->enable_see_pricing;

	}

	static function canSaveOrder($userId = NULL) {

		$groupId = ConfigboxUserHelper::getGroupId($userId);
		$group = ConfigboxUserHelper::getGroupData($groupId);
		return (boolean)$group->enable_save_order;

	}

	static function canCheckoutOrder($userId = NULL) {

		$groupId = ConfigboxUserHelper::getGroupId($userId);
		$group = ConfigboxUserHelper::getGroupData($groupId);
		return (boolean)$group->enable_checkout_order;

	}

	static function canRequestQuotation($userId = NULL) {

		$groupId = ConfigboxUserHelper::getGroupId($userId);
		$group = ConfigboxUserHelper::getGroupData($groupId);
		return (boolean)$group->enable_request_quotation;

	}

	static function canGetB2BMode($userId = NULL) {

		$groupId = ConfigboxUserHelper::getGroupId($userId);
		$group = ConfigboxUserHelper::getGroupData($groupId);
		return (boolean)$group->b2b_mode;

	}

	static function canEditTemplates($userId = NULL) {

		return KenedoPlatform::p()->isAuthorized('com_configbox.core.edit_templates', $userId, 25);

	}

	static function canEditConnectors($userId = NULL) {

		return KenedoPlatform::p()->isAuthorized('com_configbox.core.edit_connectors', $userId, 25);

	}

	static function canQuickEdit($userId = NULL) {

		return KenedoPlatform::p()->isAuthorized('com_configbox.core.quickedit', $userId, 19);

	}

	static function canSeeOrders($userId = NULL) {

		return KenedoPlatform::p()->isAuthorized('com_configbox.core.see_orders', $userId, 23);

	}

	static function canDownloadInvoices($userId = NULL) {

		return KenedoPlatform::p()->isAuthorized('com_configbox.core.download_invoices', $userId, 23);

	}

	static function canUploadInvoices($userId = NULL) {

		return KenedoPlatform::p()->isAuthorized('com_configbox.core.upload_invoices', $userId, 23);

	}

	static function canChangeInvoices($userId = NULL) {

		return KenedoPlatform::p()->isAuthorized('com_configbox.core.change_invoices', $userId, 23);

	}

	static function canEditVisualization($userId = NULL) {

		return KenedoPlatform::p()->isAuthorized('com_configbox.core.manage', $userId, 18);

	}

	static function canEditOrders($userId = NULL) {
		return KenedoPlatform::p()->isAuthorized('com_configbox.core.edit_orders', $userId, 23);
	}

	/**
	 * @var bool|null Memo of canUseConfigurator() for this request
	 */
	static protected $canUseConfigurator;

	/**
	 * Whether the current request may use the configurator at all.
	 *
	 * Off by default: the setting `configurator_requires_login` turns the configurator into a
	 * signed-in-customers feature, which is how a B2B store or a dealer portal wants it - a price
	 * and a configuration are for account holders, and a guest is told to sign in. This is the ONE
	 * question every entry into the configurator asks, so that the storefront's button, the
	 * injected fragment, every XHR task and the add-to-cart cannot disagree about who is let in.
	 * Hiding the button alone would leave the tasks reachable by anyone who knows the URL.
	 *
	 * Who passes, when the setting is on:
	 *
	 *  - the admin area and a CLI process, which are the store's own staff and shell (the same
	 *    reasoning as KenedoController::isAuthorized())
	 *  - a visitor the PLATFORM says is signed in (KenedoPlatform::isLoggedIn())
	 *  - a request acting as a registered customer WITHOUT a platform session: a storefront API
	 *    token or an MCP call bound to that customer sets the ConfigBox user for the request, and
	 *    that user carries the customer's platform_user_id. The public user of the anonymous tier
	 *    and the temporary guest users carry none, so they are refused like any guest.
	 *
	 * On Magento the platform does not bind its customers to ConfigBox users by itself - the
	 * module calls ConfigboxUserHelper::syncWithPlatformUser() at the start of every storefront
	 * request, which is also what detaches a session after a logout, so the third rule can never
	 * let a signed-out browser through. Memoised per request.
	 *
	 * @return bool
	 * @see ConfigboxUserHelper::syncWithPlatformUser()
	 * @see ConfigboxControllerConfiguratorpage::execute()
	 */
	static function canUseConfigurator() {

		if (self::$canUseConfigurator !== NULL) {
			return self::$canUseConfigurator;
		}

		if (!CbSettings::getInstance()->get('configurator_requires_login')) {
			self::$canUseConfigurator = true;
			return true;
		}

		$platform = KenedoPlatform::p();

		if ($platform->isAdminArea() || substr(PHP_SAPI, 0, 3) == 'cli') {
			self::$canUseConfigurator = true;
			return true;
		}

		if ($platform->isLoggedIn()) {
			self::$canUseConfigurator = true;
			return true;
		}

		$userId = ConfigboxUserHelper::getUserId();

		if ($userId) {
			$user = ConfigboxUserHelper::getUser($userId, false, false);
			if ($user && !empty($user->platform_user_id)) {
				self::$canUseConfigurator = true;
				return true;
			}
		}

		self::$canUseConfigurator = false;
		return false;

	}

	static function isPermittedAction($action,$cartDetails) {

		// A customer whose prices come with a quote neither checks out (there is no price to order at
		// yet) nor gets the classic quotation, which prints the calculated prices. They request a
		// Commerce 2 quote instead - see ConfigboxConfiguratorApiHelper::mayOrderWithoutQuote().
		if (($action == 'checkoutOrder' || $action == 'requestQuote') && ConfigboxConfiguratorApiHelper::mayOrderWithoutQuote() == false) {
			return false;
		}

		if ($action == 'checkoutOrder' && ( ConfigboxPermissionHelper::canCheckoutOrder() !== true) ) {
			return false;
		}
		elseif ($action == 'requestQuote' && ( ConfigboxPermissionHelper::canRequestQuotation() !== true )) {
			return false;
		}
		elseif ($action == 'saveOrder' && ConfigboxPermissionHelper::canSaveOrder() !== true ) {
			return false;
		}

		$responses = KenedoObserver::triggerEvent('onConfigBoxGetActionPermission', array(&$action,&$cartDetails));

		$result = true;
		foreach ($responses as $response) {
			if ($response === false) {
				$result = false;
				break;
			}
		}
		return $result;


	}

}