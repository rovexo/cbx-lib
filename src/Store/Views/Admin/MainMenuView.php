<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use ConfigboxCommerce2Settings;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;
use Rovexo\CbxCore\Store\BackOffice\Menu\MenuSections;
use Rovexo\CbxCore\Store\Views\Admin\MainMenuView as ConfigboxViewAdminmainmenu;

use function is_file;

#[LegacyName('ConfigboxViewAdminmainmenu')]
class MainMenuView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminmainmenu';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var array[] The menu, as Store\BackOffice\Menu\MenuSections resolves it. The items are
	 * defined there, not in the template, so that every host's menu shows the same ones.
	 */
	public $menuSections = array();

	/**
	 * @var bool Kept for a site's own full override of tmpl/default.php - the core template reads
	 * $menuSections, where the shop screens are already left out on Magento.
	 */
	public $showEcommerceItems = true;

	/** @var bool Kept for a site's own full override of tmpl/default.php, like $showEcommerceItems. */
	public $showCommerce2Items = false;

	/**
	 * @return NULL
	 * @throws Exception
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {

		$this->menuSections = Cbx::get(MenuSections::class)->getSections();
		$this->showEcommerceItems = !Cbx::get(HostCommerce::class)->hostOwnsCheckout();
		$this->showCommerce2Items = ConfigboxCommerce2Settings::isEnabled();

		// The old way to add items. It only reaches ConfigBox's own rendered menu (the column, or Joomla's
		// sidebar, which takes that menu over), never a host menu built from the definition, so it still
		// renders here but is on its way out: onConfigboxGetAdminMenu replaces it.
		$legacyFile = KenedoPlatform::p()->getDirCustomization().'/templates/adminmainmenu/extra_menu_items.php';
		if (is_file($legacyFile)) {
			static $legacyLogged = false;
			if (!$legacyLogged) {
				$legacyLogged = true;
				KLog::log('Deprecated customization template "templates/adminmainmenu/extra_menu_items.php" rendered into ConfigBox\'s own menu. Its items are missing from any menu built from the menu definition (WordPress\'s and Magento\'s native menus). Declare them in an onConfigboxGetAdminMenu observer instead - see docs/customization/com_configbox_admin_menu.md and docs/migration-to-cb4/breaking-changes-log.md, 2026-12-11.', 'deprecated');
			}
		}

		$this->addViewCssClasses();
	}

}
