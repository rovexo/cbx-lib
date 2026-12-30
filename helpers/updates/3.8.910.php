<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.910 - `cbx_translation_language`.`is_nightly` goes: translating every night was taken out before it was released.
 *
 * Only sites that ran an early 3.8.840 have the column. Can run again.
 */

if (ConfigboxUpdateHelper::tableExists('#__cbx_translation_language') && ConfigboxUpdateHelper::tableFieldExists('#__cbx_translation_language', 'is_nightly')) {
	$db = KenedoPlatform::getDb();
	$db->setQuery("ALTER TABLE `#__cbx_translation_language` DROP COLUMN `is_nightly`");
	$db->query();
}
