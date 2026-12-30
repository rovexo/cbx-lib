<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Insight findings become actionable per audience.
 *
 * A review of a real report by a stronger model made three criticisms worth acting on: 25 items
 * described about 8 actual problems (symptoms filed as independent findings), a developer could
 * not act on a `bug` item without asking questions, and a marketer could not read one at all.
 *
 * So: `root_cause` groups symptoms under one cause (with `occurrences` saying how often it showed),
 * `dev_brief` is the paste-ready problem statement for a coding agent, `customer_question` carries
 * the visitor's own words for the catalog side, and `blocks_purchase` / `fix_complexity` say what
 * severity alone never did.
 */

$db = KenedoPlatform::getDb();

$columns = array(
	'root_cause'        => "VARCHAR(64) NULL DEFAULT NULL",
	'occurrences'       => "INT UNSIGNED NOT NULL DEFAULT 1",
	'blocks_purchase'   => "VARCHAR(1) NOT NULL DEFAULT '0'",
	'fix_complexity'    => "VARCHAR(32) NULL DEFAULT NULL",
	'dev_brief'         => "MEDIUMTEXT NULL",
	'customer_question' => "VARCHAR(500) NULL DEFAULT NULL",
);

foreach ($columns as $column => $definition) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_insight_items', $column) == false) {
		$db->setQuery("ALTER TABLE `#__configbox_chat_insight_items` ADD `".$column."` ".$definition);
		$db->query();
	}
}

if (ConfigboxUpdateHelper::keyExists('#__configbox_chat_insight_items', 'root_cause') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_insight_items` ADD KEY `root_cause` (`root_cause`)");
	$db->query();
}
