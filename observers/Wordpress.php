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
	 * Published or switched off from a list (KenedoModel::publish(), the storefront builder's release too): the hidden posts
	 * follow, as they do when the record is stored. A post left as a draft sends a visitor away from the product's address.
	 *
	 * @param string $modelName As KenedoModel::getModelName() reports it
	 * @param int[]  $ids
	 * @param bool   $publish
	 */
	function onAfterPublishRecord($modelName, $ids, $publish) {

		if (KenedoPlatform::getName() != 'wordpress') {
			return;
		}

		$models = array('products' => 'ConfigboxModelProducts', 'pages' => 'ConfigboxModelPages', 'lists' => 'ConfigboxModelLists');

		if (!isset($models[$modelName])) {
			return;
		}

		$this->remakePages($models[$modelName], $modelName, (array) $ids);

	}

	/**
	 * The storefront builder released a product (CBX 4.1.0). For a working copy its records took the public product's place
	 * under the public product's ids, with SQL: that product, its pages and its lists get their hidden posts made anew, so
	 * that title and address are the released ones.
	 *
	 * @param int   $productId The product that is public now
	 * @param array $drafts    Entity => record ids
	 * @param int[] $listIds
	 * @param int   $workingCopyOf
	 */
	function onAfterReleaseProduct($productId, $drafts, $listIds, $workingCopyOf) {

		if (KenedoPlatform::getName() != 'wordpress') {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_pages` WHERE `product_id` = ?", array((int) $productId));
		$pageIds = $db->loadResultList();
		$db->setPreparedQuery("SELECT `list_id` FROM `#__configbox_xref_list_product` WHERE `product_id` = ?", array((int) $productId));
		$listIdsNow = $db->loadResultList();

		$this->remakePages('ConfigboxModelProducts', 'products', array((int) $productId));
		$this->remakePages('ConfigboxModelPages', 'pages', (array) $pageIds);
		$this->remakePages('ConfigboxModelLists', 'lists', (array) $listIdsNow);

	}

	/** The cookie that tells a page cache in front of PHP to leave a builder's requests alone (CBX 4.1.0) */
	const BUILDER_COOKIE = 'cbx_builder';

	/**
	 * The storefront builder was opened (CBX 4.1.0). Its pages are never stored: every request with ConfigBox's session is
	 * sent as private (configbox_mark_private_response()). A page cache that answers before PHP runs never sees that, so
	 * this cookie names the builder to it: put cbx_builder into the cache's list of cookies that skip the cache.
	 *
	 * @param int $userId
	 * @param int $productId
	 */
	function onAfterOpenBuilder($userId, $productId) {

		if (KenedoPlatform::getName() != 'wordpress' || headers_sent()) {
			return;
		}

		setcookie(self::BUILDER_COOKIE, '1', array('expires' => 0, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax'));

	}

	/**
	 * Closed with its button: the cookie goes. A builder that ended by itself loses it with the next page
	 * (configbox_forget_builder_cookie() in the adapter).
	 */
	function onAfterCloseBuilder() {

		if (KenedoPlatform::getName() != 'wordpress' || headers_sent()) {
			return;
		}

		setcookie(self::BUILDER_COOKIE, '', array('expires' => time() - 3600, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax'));

	}

	/**
	 * @param string $modelClass
	 * @param string $modelName As onAfterStoreRecord() knows it
	 * @param int[]  $ids
	 */
	protected function remakePages($modelClass, $modelName, array $ids) {

		$model = KenedoModel::getModel($modelClass);

		foreach ($ids as $id) {
			$record = $model->getRecord((int) $id);
			if ($record) {
				$this->onAfterStoreRecord($modelName, $record);
			}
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