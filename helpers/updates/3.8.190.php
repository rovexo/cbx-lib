<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.190 - Manual pricing: who prices quotes, the store's answer to a quote request, amending.
 *
 *   1. #__cbx_quote gets
 *        requested_at                      when the buyer asked for prices (the last time, after an amendment)
 *        internal_note (+ _updated_at, _updated_by_user_id)   the store's own note, never shown to the buyer
 *        store_message                     what the store wrote to the buyer when it declined or returned the request
 *        declined_at, declined_by_user_id  when and by whom
 *        revision                          1 for a quote as raised, +1 for every amendment
 *      and requested_at is filled in for the quotes priced by hand from their created_at.
 *   2. #__cbx_quote_revision keeps what a quote was before each amendment (lines, totals, the store's message).
 *   3. #__configbox_carts.cbx_amends_quote_id: a cart that amends a quote sent back for changes.
 *   4. The website group "Quote pricing", its access level and the permission "Price quotes" for it and
 *      the store's staff and managers (ConfigboxSetupGroups::ensureAll()).
 *   5. Whoever was named in Settings > Approvals for "Quotes waiting for prices" becomes the chosen
 *      accounts of "Who prices requested quotes".
 *
 * Every step is idempotent. Steps 4 and 5 may not freeze the updates - they are logged and the setup
 * checklist offers them again.
 */

$db = KenedoPlatform::getDb();

$columns = array(
	'requested_at'                      => "DATETIME NULL DEFAULT NULL AFTER `pricing_mode`",
	'internal_note'                     => "TEXT NULL DEFAULT NULL",
	'internal_note_updated_at'          => "DATETIME NULL DEFAULT NULL",
	'internal_note_updated_by_user_id'  => "INT UNSIGNED NULL DEFAULT NULL",
	'store_message'                     => "TEXT NULL DEFAULT NULL",
	'declined_at'                       => "DATETIME NULL DEFAULT NULL",
	'declined_by_user_id'               => "INT UNSIGNED NULL DEFAULT NULL",
	'revision'                          => "SMALLINT UNSIGNED NOT NULL DEFAULT 1",
);

$add = array();
foreach ($columns as $column => $definition) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_quote', $column) == false) {
		$add[] = "ADD COLUMN `".$column."` ".$definition;
	}
}

if ($add) {
	$db->setQuery("ALTER TABLE `#__cbx_quote` ".implode(', ', $add));
	$db->query();
}

$db->setQuery("UPDATE `#__cbx_quote` SET `requested_at` = `created_at` WHERE `requested_at` IS NULL AND `pricing_mode` = 'on_request'");
$db->query();

if (ConfigboxUpdateHelper::tableExists('#__cbx_quote_revision') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_quote_revision` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`quote_id` INT UNSIGNED NOT NULL,
			`revision` SMALLINT UNSIGNED NOT NULL,
			`lines_snapshot` LONGTEXT NULL DEFAULT NULL,
			`total_net` DECIMAL(20,4) NULL DEFAULT NULL,
			`currency` VARCHAR(3) NULL DEFAULT NULL,
			`status` VARCHAR(16) NULL DEFAULT NULL,
			`store_message` TEXT NULL DEFAULT NULL,
			`declined_at` DATETIME NULL DEFAULT NULL,
			`declined_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
			`requested_at` DATETIME NULL DEFAULT NULL,
			`created_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			KEY `quote_revision` (`quote_id`, `revision`),
			CONSTRAINT `#__cbx_quote_revision_quote` FOREIGN KEY (`quote_id`) REFERENCES `#__cbx_quote` (`id`) ON DELETE CASCADE
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_carts', 'cbx_amends_quote_id') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_carts` ADD COLUMN `cbx_amends_quote_id` INT UNSIGNED NULL DEFAULT NULL");
	$db->query();
}

$steps = array(
	'groups, access level and permission' => function() {
		$result = ConfigboxSetupGroups::ensureAll();
		KLog::log('3.8.190: groups made: '.implode(', ', $result['created']).'; levels: '.implode(', ', $result['levels']).'; price quotes permission for: '.implode(', ', isset($result['grantedPricing']) ? $result['grantedPricing'] : array()).'.', 'info');
	},
);

foreach ($steps as $label => $step) {
	try {
		$step();
	}
	catch (Throwable $e) {
		KLog::log('3.8.190: the step "'.$label.'" failed and is left for the setup checklist: '.$e->getMessage(), 'upgrade_errors');
	}
}
