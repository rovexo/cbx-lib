<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Store\BackOffice\Menu\MenuItems;
use Rovexo\CbxCore\Store\BackOffice\Menu\MenuSections;

/**
 * The back-office menu under its old name. It forwards to the services in src/Store/BackOffice/Menu.
 *
 * @see docs/customization/com_configbox_admin_menu.md
 */
class ConfigboxAdminMenuHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const EVENT = MenuSections::EVENT;

	/**
	 * @return array[] Sections keyed by id, in order
	 * @see MenuSections::getSections()
	 */
	public static function getMenuSections() {
		return Cbx::get(MenuSections::class)->getSections();
	}

	/**
	 * @param array       $items   A section's or group's items, by reference.
	 * @param string      $id      The new item's key (also its default cssName).
	 * @param array       $item    The item definition.
	 * @param string|null $afterId Key of the item to follow.
	 * @see MenuItems::insertAfter()
	 */
	public static function insertItem(&$items, $id, $item, $afterId = NULL) {
		$items = Cbx::get(MenuItems::class)->insertAfter((array) $items, (string) $id, (array) $item, ($afterId === NULL) ? NULL : (string) $afterId);
	}

}
