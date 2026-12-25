<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Imports of product packages that stay hidden: the product is work in progress of the storefront builder until the
 * administrator releases it there.
 *
 *   - "new" mode, and "exact" mode for a product this site does not have: a hidden product.
 *   - "exact" mode for a product that is hidden already: into that one.
 *   - "exact" mode for any other product: into its working copy (ConfigboxBuilderWorkingCopy). Visitors keep the
 *     product as it is, and releasing the copy brings the package in under the product's own ids.
 *
 * Used by the Product Transfer screen (ConfigboxProductTransferJobHelper) and by cbx_import_product_package.
 */
class ConfigboxBuilderImport {

	/**
	 * @param array  $package
	 * @param string $filesDir
	 * @param string $mode               ConfigboxProductTransferImportHelper::MODE_*
	 * @param array  $resolvedReferences From validation
	 * @param array  $reassignIds        From validation
	 * @param int    $userId             The host's id of the administrator
	 * @param int|null $conversationId   The assistant's conversation
	 * @return array As ConfigboxProductTransferImportHelper::importProduct()
	 * @throws Exception
	 */
	public static function importProduct(array $package, $filesDir, $mode, array $resolvedReferences, array $reassignIds, $userId, $conversationId = null) {

		$productId = (int) $package['productId'];

		if ($mode === ConfigboxProductTransferImportHelper::MODE_EXACT && self::isThere($productId) && !ConfigboxDraftVisibility::isDraft('product', $productId)) {
			return ConfigboxBuilderWorkingCopy::import($package, $filesDir, $resolvedReferences, $userId, $conversationId);
		}

		$db = KenedoPlatform::getDb();
		$db->startTransaction();

		try {
			$result = ConfigboxProductTransferImportHelper::importProduct($package, $filesDir, $mode, $resolvedReferences, $reassignIds, array('isHidden' => true));
			ConfigboxDraftVisibility::register('product', $result['productId'], $userId, $conversationId);
			ConfigboxDraftVisibility::removeStaleRows();
			$db->commitTransaction();
		}
		catch (Throwable $e) {
			$db->rollbackTransaction();
			ConfigboxDraftVisibility::forgetReadRecords();
			throw $e;
		}

		return $result;
	}

	/**
	 * @param int $productId
	 * @return bool
	 */
	protected static function isThere($productId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_products` WHERE `id` = ?", array((int) $productId));
		return (int) $db->loadResult() > 0;
	}

}
