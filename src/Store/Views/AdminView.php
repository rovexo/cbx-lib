<?php

namespace Rovexo\CbxCore\Store\Views;

use ConfigboxAdminAssistantHelper;
use ConfigboxAssistantApp;
use ConfigboxCommerce2ManagerScope;
use ConfigboxHelpHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\BackOfficeMenu;
use Rovexo\CbxCore\Store\Views\AdminView as ConfigboxViewAdmin;
use Throwable;

use function function_exists;

#[LegacyName('ConfigboxViewAdmin')]
class AdminView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admin';

	/**
	 * @var string $contentHtml Supposed to be set from outside, otherwise Admindashboard view output will be inserted.
	 */
	public $contentHtml;

	/**
	 * @var string The screen the help drawer starts out with (the request's controller)
	 */
	public $helpScreenName;

	/**
	 * @var string Initial content of the help drawer, '' on the help screen itself
	 * @see ConfigboxHelpHelper::renderScreenPanel
	 */
	public $helpPanelHtml;

	/**
	 * @var bool The Help area gets the full width: it carries its own contents rail, and the
	 *           CBX menu beside it would be a second navigation column competing with it
	 */
	public $hideMainMenu = false;

	/**
	 * @var bool The CBX menu (product tree included) moves into the host's admin sidebar - see
	 *           isMenuInHostSidebar() and the script at the end of the menu column in the template
	 */
	public $menuInHostSidebar = false;

	/**
	 * @var string Which host's sidebar takes the menu ('joomla' or 'wordpress') - the template's move
	 *             script differs per host (where the CBX entry is, and when the sidebar is too narrow)
	 */
	public $hostSidebarPlatform = '';

	/**
	 * @var bool Whether the host's own admin menu carries the whole CBX menu, so the page draws no menu
	 * column and the screen takes the full width. Magento: the CBX flyout of its admin menu holds every
	 * entry and the product tree (module Plugin\Adminhtml\BackendMenu, view/adminhtml/web/js/backend-menu-tree.js).
	 */
	public $menuInHostMenu = false;

	function getViewCssClasses() {

		$cssClasses = parent::getViewCssClasses();
		$cssClasses[] = 'container';

		// The class does the hiding rather than the template skipping the menu, so that AJAX
		// navigation can toggle it (see configbox/help) - the menu markup has to stay in the
		// document, or leaving the Help area again would have nothing to navigate with.
		if (KRequest::getKeyword('controller') == 'adminhelp') {
			$cssClasses[] = 'cb-admin-no-menu';
		}

		return $cssClasses;
	}

	function getStyleSheetUrls() {

		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/help.css';

		// The assistant's assets are declared HERE rather than on its own view, like the help
		// drawer's: the panel sits outside .configbox-ajax-target so it is never re-rendered by a
		// screen change, and a subview that only renders once would never get a second chance to
		// bring its stylesheet along.
		if (ConfigboxAdminAssistantHelper::isOffered()) {
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/adminassistant.css';
		}

		if (ConfigboxAssistantApp::isAllowed()) {
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/assistantapp.css';
		}

		if (self::isMenuInHostSidebar()) {
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/hosts/joomla-admin-atum-sidebar.css';
		}

		return $urls;

	}

	function getJsInitCallsOnce() {

		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/help::initHelpDrawer';

		if (ConfigboxAdminAssistantHelper::isOffered()) {
			$calls[] = 'configbox/adminassistant::initPanel';
		}

		if (ConfigboxAdminAssistantHelper::isOffered() || ConfigboxAssistantApp::isAllowed()) {
			$calls[] = 'configbox/assistantapp::watchForm';
		}

		// Follows the administrator's own Claude app, also one that is connected while this page is open. Not the page that
		// connects it: it is on its way back to the app
		if (KRequest::getKeyword('controller', '') !== 'adminassistantapp' && ConfigboxAssistantApp::isAllowed() && ConfigboxCommerce2ManagerScope::isRestricted() == false) {
			$calls[] = 'configbox/assistantapp::followInBackOffice';
		}

		return $calls;

	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();

		// The chrome renders within the screen's own request, so the request's controller is the screen key
		$this->helpScreenName = KRequest::getKeyword('controller', 'admindashboard');
		$this->helpPanelHtml = ConfigboxHelpHelper::renderScreenPanel($this->helpScreenName);
		$this->hideMainMenu = ($this->helpScreenName == 'adminhelp');
		$this->menuInHostSidebar = self::isMenuInHostSidebar();
		// By name: the script that moves the menu knows wp-admin's and Atum's elements
		$this->hostSidebarPlatform = KenedoPlatform::getName();
		$this->menuInHostMenu = Cbx::container()->has(BackOfficeMenu::class) && Cbx::get(BackOfficeMenu::class)->getPlace() === BackOfficeMenu::PLACE_HOST;

	}

	/**
	 * Whether the CBX menu goes into the host's admin sidebar instead of its own column: the host says so
	 * (BackOfficeMenu; Joomla by the option "ConfigBox menu in the admin sidebar" of the System - ConfigBox plugin,
	 * WordPress where the plugin marks the entry in wp-admin's menu). The move itself happens in the browser and
	 * only when the page has the host's sidebar with a link to the component; anywhere else the menu simply stays
	 * in its column.
	 * @return bool
	 */
	static function isMenuInHostSidebar() {

		static $enabled = null;
		if ($enabled !== null) {
			return $enabled;
		}

		$enabled = Cbx::container()->has(BackOfficeMenu::class) && Cbx::get(BackOfficeMenu::class)->getPlace() === BackOfficeMenu::PLACE_SIDEBAR;

		return $enabled;
	}

}
