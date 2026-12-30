<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.372 - ShapeDiver is gone (given up in December 2026; hidden in the back office first, now the
 * code and the data). A product that still had the visualisation `shapediver` gets `none` (each one
 * is logged with its id), then the ShapeDiver columns are dropped:
 *
 *   #__configbox_products.shapediver_model_data    the model's ticket and settings
 *   #__configbox_questions.is_shapediver_control   whether a question drove a model parameter (and its index)
 *   #__configbox_questions.shapediver_parameter_id the parameter it drove
 *   #__configbox_answers.shapediver_choice_value   the parameter value an answer stood for
 *
 * Guarded; can run again.
 *
 * (Numbered against every branch on 2026-12-19.)
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_products', 'visualization_type')) {
	$db->setPreparedQuery("SELECT `id` FROM `#__configbox_products` WHERE `visualization_type` = :type", array('type' => 'shapediver'));
	$productIds = $db->loadResultList();
	if ($productIds) {
		$db->setPreparedQuery("UPDATE `#__configbox_products` SET `visualization_type` = :none WHERE `visualization_type` = :type", array('none' => 'none', 'type' => 'shapediver'));
		$db->query();
		KLog::log('3.8.372: ShapeDiver is no longer supported - the visualisation of these products was set to none: '.implode(', ', $productIds).'.', 'upgrade_errors');
	}
}

$columns = array(
	array('#__configbox_products', 'shapediver_model_data'),
	array('#__configbox_questions', 'is_shapediver_control'),
	array('#__configbox_questions', 'shapediver_parameter_id'),
	array('#__configbox_answers', 'shapediver_choice_value'),
);

foreach ($columns as $column) {
	list($table, $name) = $column;
	if (ConfigboxUpdateHelper::tableExists($table) && ConfigboxUpdateHelper::tableFieldExists($table, $name)) {
		$db->setQuery("ALTER TABLE `".$table."` DROP COLUMN `".$name."`");
		$db->query();
	}
}

ConfigboxCacheHelper::purgeCache();
