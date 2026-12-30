<?php

namespace Rovexo\CbxCore\Assistant\Controllers\Admin;

use ConfigboxAssistantPages;
use Rovexo\CbxCore\Assistant\Controllers\Admin\BackendAssistantController as ConfigboxControllerAdminbackendassistant;
use Rovexo\CbxCore\Assistant\Views\Admin\AssistantPageView as ConfigboxViewAdminassistantpage;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * AI Assistant › Backend assistant: is everything ready, how to connect one's own Claude app, how to work with it. The two
 * other pages (adminbuilderassistant, adminshopassistant) are this controller with another page.
 *
 * Not a screen of the add-on in ConfigboxLicense::CONTROLLERS on purpose: the page itself says that the add-on is missing.
 *
 * @see ConfigboxAssistantPages
 */
#[LegacyName('ConfigboxControllerAdminbackendassistant')]
class BackendAssistantController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbackendassistant';

	/** @var string One of ConfigboxAssistantPages::PAGES */
	protected $page = ConfigboxAssistantPages::BACKEND;

	protected function getDefaultModel() {
		return NULL;
	}

	/** @return ConfigboxViewAdminassistantpage */
	protected function getDefaultView() {
		$view = KenedoView::getView('ConfigboxViewAdminassistantpage');
		$view->setPage($this->page);
		return $view;
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

}
