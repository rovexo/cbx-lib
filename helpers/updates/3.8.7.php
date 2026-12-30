<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * An import job remembers which records it was told to renumber.
 *
 * In "replace the matching products" mode a package keeps its own record IDs. When one of those IDs
 * already belongs to a DIFFERENT product on this site, the operator can choose to have just those
 * records imported under new IDs, so the other product is left alone.
 *
 * That choice is made once, on the review screen, and an import runs across many requests - so it has
 * to be stored with the job rather than re-sent by the client. Re-deriving it per request would also
 * be a second implementation of the ownership check, free to disagree with the one the operator
 * actually agreed to.
 *
 * @see ConfigboxProductTransferValidationHelper::checkIdOwnership
 * @see ConfigboxProductTransferImportHelper::storeRecord
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_product_import_jobs', 'reassign_ids') == false) {

	$db->setQuery("
	ALTER TABLE `#__configbox_product_import_jobs`
		ADD `reassign_ids` MEDIUMTEXT NULL DEFAULT NULL AFTER `resolved_references`
	");

	$db->query();

}
