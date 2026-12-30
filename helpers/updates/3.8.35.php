<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * How many automatic product snapshots the back-office authoring assistant keeps per product.
 *
 * The assistant exports a whole product before the first write of a turn against one that already
 * exists. One per turn adds up, and nothing else prunes the product-transfer directory - so the
 * pruner needs a number, and a store with big catalogs or little disk needs to be able to change it.
 *
 * @see ConfigboxProductSnapshotHelper::prune
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_admin_assistant')
	&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_admin_assistant', 'ai_admin_snapshot_keep') == false) {

	$db->setQuery("ALTER TABLE `#__configbox_config_admin_assistant`
	ADD `ai_admin_snapshot_keep` INT UNSIGNED NULL DEFAULT 10");
	$db->query();

}
