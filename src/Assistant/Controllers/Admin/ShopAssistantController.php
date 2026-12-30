<?php

namespace Rovexo\CbxCore\Assistant\Controllers\Admin;

use ConfigboxAssistantPages;
use Rovexo\CbxCore\Assistant\Controllers\Admin\BackendAssistantController as ConfigboxControllerAdminbackendassistant;
use Rovexo\CbxCore\Assistant\Controllers\Admin\ShopAssistantController as ConfigboxControllerAdminshopassistant;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * AI Assistant › Shop assistant: the visitors' chat, and the customers' own AI apps.
 *
 * @see ConfigboxAssistantPages
 */
#[LegacyName('ConfigboxControllerAdminshopassistant')]
class ShopAssistantController extends ConfigboxControllerAdminbackendassistant {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminshopassistant';

	protected $page = ConfigboxAssistantPages::SHOP;

}
