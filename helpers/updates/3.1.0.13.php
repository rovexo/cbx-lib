<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_products', 'use_recurring_pricing') == false) {

	$query = "ALTER TABLE `#__configbox_products` ADD `use_recurring_pricing` ENUM('0', '1') NOT NULL DEFAULT '0'";
	$db->setQuery($query);
	$db->query();

	// Find out what products use recurring pricing

	// Get recurring option prices and recurring calculations in answers
	$query = "
	SELECT DISTINCT `answers`.`element_id`
	FROM `#__configbox_xref_element_option` AS `answers`
	LEFT JOIN `#__configbox_options` AS `options` ON `options`.`id` = `answers`.`option_id`
	WHERE `options`.`price_recurring` != 0 OR `answers`.calcmodel_recurring IS NOT NULL
	";
	$db->setQuery($query);
	$questionIds = $db->loadResultList();

	// Get question calculations recurring
	$query = "
	SELECT `id`
	FROM `#__configbox_elements`
	WHERE calcmodel_recurring IS NOT NULL
	";
	$db->setQuery($query);

	// Have all question ids together
	$questionIds = array_merge($questionIds, $db->loadResultList());

	// Get the product ids for those questions.
	//
	// Resolved with a plain query against the tables this script already reads, rather than through
	// ConfigboxCacheHelper::getAssignments(), for three reasons:
	//
	//   1. A migration script must be FROZEN. It has to keep doing on a customer's install in 2030
	//      exactly what it did the day it was written, and a shared helper is free to change under it.
	//      Everything else here is hand-rolled SQL; this was the one line that was not.
	//   2. It could not have worked here anyway. This block only runs on an install still carrying the
	//      pre-rename schema (`#__configbox_elements`), while getAssignments() reads the POST-rename
	//      `#__configbox_questions`/`#__configbox_pages` — a table that does not exist yet at this
	//      point in the upgrade path.
	//   3. The per-question loop appended NULL for any element the map did not carry (it holds only
	//      published elements on published pages of published products). One unpublished element then
	//      produced `IN (12,,15)` below — a SQL syntax error that failed the whole migration.
	//
	// Set-based and published-agnostic on purpose: a product with a recurring price on an unpublished
	// question still uses recurring pricing, and this flag only decides whether the recurring UI shows.
	$productIds = array();

	if (count($questionIds)) {

		$questionIds = array_map('intval', $questionIds);

		$query = "
		SELECT DISTINCT `pages`.`product_id`
		FROM `#__configbox_pages` AS `pages`
		INNER JOIN `#__configbox_elements` AS `elements` ON `elements`.`page_id` = `pages`.`id`
		WHERE `elements`.`id` IN (".implode(',', $questionIds).")
		AND `pages`.`product_id` IS NOT NULL
		";
		$db->setQuery($query);

		$productIds = array_map('intval', $db->loadResultList());

	}

	if (count($productIds)) {
		// Now set recurring pricing on for those
		$query = "UPDATE `#__configbox_products` SET `use_recurring_pricing` = '1' WHERE `id` IN (".implode(',', $productIds).")";
		$db->setQuery($query);
		$db->query();
	}

}