<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdmin extends KenedoView {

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
		$this->hostSidebarPlatform = KenedoPlatform::getName();
		$this->menuInHostMenu = (KenedoPlatform::getName() == 'magento2');

	}

	/**
	 * Whether the CBX menu goes into the host's admin sidebar instead of its own column. Joomla:
	 * switched by the System - ConfigBox plugin's "ConfigBox menu in the admin sidebar" option (on
	 * unless set otherwise). WordPress: when the adapter plugin declares
	 * configbox_admin_menu_in_host_sidebar() and it answers true. The move itself happens in the browser and only when the page has Atum's
	 * sidebar with a link to the component; anywhere else the menu simply stays in its column.
	 * @return bool
	 */
	static function isMenuInHostSidebar() {

		static $enabled = null;
		if ($enabled !== null) {
			return $enabled;
		}

		$enabled = false;

		// WordPress: the adapter plugin says whether wp-admin's menu takes the CBX menu. Asking the adapter
		// (rather than assuming it from the platform) keeps a component newer than its adapter safe: an
		// adapter that does not know about the move draws no CBX entry state for it, so the menu stays in
		// its column. Same idea as getEndpointUrl()'s function_exists() feature detection.
		if (KenedoPlatform::getName() == 'wordpress') {
			$enabled = function_exists('configbox_admin_menu_in_host_sidebar') && configbox_admin_menu_in_host_sidebar();
			return $enabled;
		}

		if (KenedoPlatform::getName() != 'joomla') {
			return $enabled;
		}

		try {
			$plugin = \Joomla\CMS\Plugin\PluginHelper::getPlugin('system', 'configbox');
			if ($plugin) {
				$params = new \Joomla\Registry\Registry($plugin->params);
				$enabled = (bool) $params->get('admin_sidebar_menu', 1);
			}
		}
		catch (Throwable $e) {
			$enabled = false;
		}

		return $enabled;
	}

}
