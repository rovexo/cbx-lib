<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.350 - the corner the product advisor stands in (setting "Corner of the product advisor").
 *
 * `ai_advisor_corner`: bottom_right, bottom_left, top_right or top_left. Every store starts with the corner
 * the advisor's window has always opened in.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_ai')
	&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_ai', 'ai_advisor_corner') == false) {

	$db->setQuery("ALTER TABLE `#__configbox_config_ai` ADD `ai_advisor_corner` VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT 'bottom_right'");
	$db->query();

}
