<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Class ObserverWordpress
 *
 * This observer makes hidden WP pages so that we got URLs to load CB content.
 */
class ObserverWordpress {

	function onAfterStoreRecord($modelName, $data) {

		if (KenedoPlatform::getName() != 'wordpress') {
			return;
		}

		// Translations must get updated
		ConfigboxCacheHelper::purgeCache();

		// $modelName is what KenedoModel::getModelName() reports: the class name minus
		// 'ConfigboxModel', lowercase - 'pages' for ConfigboxModelPages. No admin prefix.
		if ($modelName == 'pages') {
			ConfigboxWordpressHelper::makePageForConfiguratorPage($data);
			return;
		}

		if ($modelName == 'products') {
			ConfigboxWordpressHelper::makePageForProduct($data);
			return;
		}

		if ($modelName == 'lists') {
			ConfigboxWordpressHelper::makePageForList($data);
			return;
		}

		if ($modelName == 'config') {
			ConfigboxWordpressHelper::makePageForAccount($data);
			ConfigboxWordpressHelper::makePageForCart($data);
			return;
		}

	}

	/**
	 * A deleted product, configurator page or product list takes its hidden post with it. Without
	 * this every deleted record left a published post behind (with its slug taken), pointing at a
	 * record that no longer exists.
	 */
	function onAfterDeleteRecord($modelName, $id) {

		if (KenedoPlatform::getName() != 'wordpress') {
			return;
		}

		$metaKeys = array(
			'products' => 'cb_product_id',
			'pages'    => 'cb_page_id',
			'lists'    => 'cb_list_id',
		);

		if (!isset($metaKeys[$modelName])) {
			return;
		}

		ConfigboxWordpressHelper::deletePostsByMeta($metaKeys[$modelName], $id);

	}

	/**
	 * CBX -> Website languages, after Settings: the screen of the WordPress adapter that installs the add-on CBX
	 * Languages (languages-addon.php). Asked by function name, so a component newer than its adapter shows no
	 * entry; the adapter answers NULL for accounts that may not activate plugins.
	 */
	function onConfigboxGetAdminMenu(&$sections) {

		if (KenedoPlatform::getName() != 'wordpress' || !function_exists('configbox_languages_addon_menu_item') || !isset($sections['system']['items'])) {
			return;
		}

		$item = configbox_languages_addon_menu_item();

		if ($item) {
			ConfigboxAdminMenuHelper::insertItem($sections['system']['items'], 'cbxwebsitelanguages', $item, 'adminconfig');
		}

	}

	function onAfterCopyRecord($modelName, $newData) {

		if (KenedoPlatform::getName() != 'wordpress') {
			return;
		}

		// We can do the same as for storing
		$this->onAfterStoreRecord($modelName, $newData);

	}

}