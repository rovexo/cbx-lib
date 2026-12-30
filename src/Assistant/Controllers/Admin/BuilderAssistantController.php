<?php

namespace Rovexo\CbxCore\Assistant\Controllers\Admin;

use ConfigboxAssistantPages;
use ConfigboxBackOfficeAccounts;
use ConfigboxBuilderSession;
use ConfigboxCommerce2ManagerScope;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Assistant\Controllers\Admin\BackendAssistantController as ConfigboxControllerAdminbackendassistant;
use Rovexo\CbxCore\Assistant\Controllers\Admin\BuilderAssistantController as ConfigboxControllerAdminbuilderassistant;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * AI Assistant › Product builder assistant: the assistant on the real pages of the shop, and the way there.
 *
 * @see ConfigboxAssistantPages
 */
#[LegacyName('ConfigboxControllerAdminbuilderassistant')]
class BuilderAssistantController extends ConfigboxControllerAdminbackendassistant {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbuilderassistant';

	protected $page = ConfigboxAssistantPages::BUILDER;

	/**
	 * Takes the administrator from the back office into the builder on the storefront, at a product when `id` names one.
	 * A plain address, so that a button, a link in a chat and the administrator's own Claude app (open_builder) lead there
	 * the same way: whoever opens it has to be signed in to the back office.
	 */
	function openBuilder() {

		$this->isAuthorized('openBuilder') or $this->abortUnauthorized();

		$userId = ConfigboxBackOfficeAccounts::getCurrentUserId();

		// The page says what is missing
		if (ConfigboxCommerce2ManagerScope::isRestricted() || ConfigboxBuilderSession::mayBuild($userId) == false) {
			$this->display();
			return;
		}

		KenedoPlatform::p()->redirect(ConfigboxBuilderSession::createLink($userId, KRequest::getInt('id', 0)));
	}

}
