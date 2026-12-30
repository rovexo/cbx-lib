<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.250 - A deal pipeline on sales partner quotes (Commerce2DealService).
 *
 *   Martin: "the sales partner offers it to the end customer and that end customer may accept it. Maybe make
 *   it that the sales partner can set quote stages the way Pipedrive does it. And three statuses open, won
 *   and closed. Plus a field expected close date. Make the structure suitable for CRM systems."
 *
 *   1. #__cbx_deal_stage - the store's stages (stable key, ordering, default win probability, active), the
 *      title translatable (configbox_strings type 150). Seeded with four stages modelled on Pipedrive's
 *      default pipeline when the table is empty.
 *   2. The deal columns on #__cbx_quote - separate from the quote's own status (the document's lifecycle):
 *      deal_stage_id, deal_status (open | won | lost), deal_probability, deal_expected_close_date,
 *      deal_lost_reason, deal_stage_changed_at, deal_won_at, deal_lost_at, deal_closed_at (won or lost).
 *   3. Every sales partner quote that has no deal yet gets one: a quote that became an order is won (at
 *      the last stage), every other one is open at the first stage.
 *
 * Idempotent: every block is guarded; the backfill touches only quotes whose deal_status is empty.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_deal_stage') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_deal_stage` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`stage_key` VARCHAR(64) NOT NULL,
			`ordering` INT NOT NULL DEFAULT 0,
			`probability` TINYINT UNSIGNED NOT NULL DEFAULT 0,
			`published` TINYINT UNSIGNED NOT NULL DEFAULT 1,
			`created_at` DATETIME NULL DEFAULT NULL,
			`updated_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uq_deal_stage_key` (`stage_key`),
			KEY `idx_deal_stage_ordering` (`ordering`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

// The default pipeline, when the store has none yet.
$db->setQuery("SELECT COUNT(*) FROM `#__cbx_deal_stage`");

if ((int) $db->loadResult() === 0) {

	$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

	$defaults = array(
		array('qualified', 10, 10, array(
			'en-GB' => 'Qualified', 'de-DE' => 'Qualifiziert', 'fr-FR' => 'Qualifié', 'nb-NO' => 'Kvalifisert',
			'es-ES' => 'Cualificado', 'sv-SE' => 'Kvalificerad', 'it-IT' => 'Qualificato')),
		array('offer_sent', 20, 30, array(
			'en-GB' => 'Offer sent', 'de-DE' => 'Angebot gesendet', 'fr-FR' => 'Offre envoyée', 'nb-NO' => 'Tilbud sendt',
			'es-ES' => 'Oferta enviada', 'sv-SE' => 'Offert skickad', 'it-IT' => 'Offerta inviata')),
		array('negotiation', 30, 60, array(
			'en-GB' => 'Negotiation', 'de-DE' => 'Verhandlung', 'fr-FR' => 'Négociation', 'nb-NO' => 'Forhandling',
			'es-ES' => 'Negociación', 'sv-SE' => 'Förhandling', 'it-IT' => 'Trattativa')),
		array('verbal_agreement', 40, 80, array(
			'en-GB' => 'Verbal agreement', 'de-DE' => 'Mündliche Zusage', 'fr-FR' => 'Accord verbal', 'nb-NO' => 'Muntlig avtale',
			'es-ES' => 'Acuerdo verbal', 'sv-SE' => 'Muntligt avtal', 'it-IT' => 'Accordo verbale')),
	);

	foreach ($defaults as $stage) {

		$db->setPreparedQuery("INSERT INTO `#__cbx_deal_stage` (`stage_key`, `ordering`, `probability`, `published`, `created_at`, `updated_at`) VALUES (:k, :o, :p, 1, :now, :now)",
			array('k' => $stage[0], 'o' => $stage[1], 'p' => $stage[2], 'now' => $now));
		$db->query();
		$stageId = (int) $db->insertid();

		foreach ($stage[3] as $tag => $title) {
			$db->setPreparedQuery("INSERT IGNORE INTO `#__configbox_strings` (`type`, `key`, `language_tag`, `text`) VALUES (150, :id, :tag, :text)",
				array('id' => $stageId, 'tag' => $tag, 'text' => $title));
			$db->query();
		}
	}
}

$columns = array(
	'deal_stage_id'            => "ADD `deal_stage_id` INT UNSIGNED NULL DEFAULT NULL",
	'deal_status'              => "ADD `deal_status` VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",
	'deal_probability'         => "ADD `deal_probability` TINYINT UNSIGNED NULL DEFAULT NULL",
	'deal_expected_close_date' => "ADD `deal_expected_close_date` DATE NULL DEFAULT NULL",
	'deal_lost_reason'         => "ADD `deal_lost_reason` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",
	'deal_stage_changed_at'    => "ADD `deal_stage_changed_at` DATETIME NULL DEFAULT NULL",
	'deal_won_at'              => "ADD `deal_won_at` DATETIME NULL DEFAULT NULL",
	'deal_lost_at'             => "ADD `deal_lost_at` DATETIME NULL DEFAULT NULL",
	'deal_closed_at'           => "ADD `deal_closed_at` DATETIME NULL DEFAULT NULL",
);

$add = array();
foreach ($columns as $column => $clause) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_quote', $column) == false) {
		$add[] = $clause;
	}
}

if (ConfigboxUpdateHelper::keyExists('#__cbx_quote', 'idx_quote_deal_status') == false) {
	$add[] = "ADD KEY `idx_quote_deal_status` (`deal_status`)";
}

if (ConfigboxUpdateHelper::keyExists('#__cbx_quote', 'idx_quote_deal_stage') == false) {
	$add[] = "ADD KEY `idx_quote_deal_stage` (`deal_stage_id`)";
}

// One ALTER for the whole table.
if ($add) {
	$db->setQuery("ALTER TABLE `#__cbx_quote` ".implode(', ', $add));
	$db->query();
}

// A stage that is deleted leaves its deals without a stage; it never takes a quote with it.
if (ConfigboxUpdateHelper::getFkConstraintName('#__cbx_quote', 'deal_stage_id') == '') {
	$db->setQuery("ALTER TABLE `#__cbx_quote` ADD CONSTRAINT `fk_quote_deal_stage` FOREIGN KEY (`deal_stage_id`) REFERENCES `#__cbx_deal_stage` (`id`) ON DELETE SET NULL");
	$db->query();
}

// Every sales partner quote has a deal: won where it became an order, open at the first stage otherwise.
$db->setQuery("SELECT `id`, `probability` FROM `#__cbx_deal_stage` WHERE `published` = 1 ORDER BY `ordering`, `id`");
$stages = (array) $db->loadObjectList();

$first = $stages ? $stages[0] : null;
$last = $stages ? $stages[count($stages) - 1] : null;

$db->setQuery("UPDATE `#__cbx_quote` SET `deal_status` = 'won', `deal_stage_id` = ".($last ? (int) $last->id : 'NULL').", `deal_probability` = 100,
	`deal_stage_changed_at` = IFNULL(`updated_at`, `created_at`), `deal_won_at` = IFNULL(`updated_at`, `created_at`), `deal_closed_at` = IFNULL(`updated_at`, `created_at`)
	WHERE `sales_partner_id` IS NOT NULL AND `deal_status` IS NULL AND (`status` = 'converted' OR `converted_order_id` IS NOT NULL)");
$db->query();
$won = (int) $db->getAffectedRows();

$db->setQuery("UPDATE `#__cbx_quote` SET `deal_status` = 'open', `deal_stage_id` = ".($first ? (int) $first->id : 'NULL').", `deal_probability` = ".($first ? (int) $first->probability : 'NULL').",
	`deal_stage_changed_at` = `created_at`
	WHERE `sales_partner_id` IS NOT NULL AND `deal_status` IS NULL");
$db->query();
$open = (int) $db->getAffectedRows();

KLog::log('3.8.250: deal stages ready ('.count($stages).'); sales partner quotes given a deal: '.$won.' won, '.$open.' open.', 'info');
