<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * The vendor relay grows a per-item record of what happened, and a switch for the quotes.
 *
 * Until now the relay recorded only three system vars - when it last ran, with what error, and
 * how many rows went. That answers "did the last run work"; it cannot answer "which of my
 * recommendations is stuck", which is the question an operator actually has when something is
 * wrong. One row per recommendation, written on every attempt, answers both.
 *
 * The relay log does NOT decide what gets sent - `relayed_at` on the recommendation stays the
 * watermark, so a row that changes after it was relayed goes again. The log records outcomes.
 *
 * @see ConfigboxChatVendorRelayHelper
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

// ---------------------------------------------------------------------------------------------
// Quotes become their own switch, alongside the rest of the advisor's configuration.
//
// Default '1', deliberately: `ai_vendor_relay` is already an explicit opt-in whose own label says
// the payload carries the visitor quotes, so every install that turned it on consented to exactly
// that. Defaulting to '0' would silently stop the quote flow on all of them - a data-loss change
// dressed up as a privacy win. This adds the ability to relay WITHOUT quotes; it does not
// re-litigate the consent already given.
// ---------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_ai') == true
	&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_ai', 'ai_vendor_relay_verbatim') == false) {

	$db->setQuery("ALTER TABLE `#__configbox_config_ai` ADD `ai_vendor_relay_verbatim` VARCHAR(1) NOT NULL DEFAULT '1'");
	$db->query();

}

// ---------------------------------------------------------------------------------------------
// The relay log: one row per recommendation that has been ATTEMPTED.
//
// Keyed uniquely on recommendation_id and written INSERT .. ON DUPLICATE KEY UPDATE, so an
// overlapping manual run and scheduled sweep cannot produce two rows for one recommendation -
// racing to write is normal, racing to duplicate is not.
//
// `verbatim_sent` records what actually left, not what the setting said. Those two disagree the
// moment someone changes the switch between sends, and the honest field is the one the admin can
// be shown.
// ---------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_recommendation_relays') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_chat_recommendation_relays` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`recommendation_id` INT UNSIGNED NOT NULL,
		`status` VARCHAR(16) NOT NULL DEFAULT 'sent',
		`attempts` INT UNSIGNED NOT NULL DEFAULT 0,
		`verbatim_sent` VARCHAR(1) NOT NULL DEFAULT '0',
		`last_error` VARCHAR(255) NULL DEFAULT NULL,
		`sent_at` DATETIME NULL DEFAULT NULL,
		`created_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `recommendation_id` (`recommendation_id`),
		KEY `status` (`status`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

// The FK is added separately and guarded by name: MySQL auto-names constraints, so re-running a
// script that adds one throws "Duplicate foreign key constraint name" - the classic re-run trap.
if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_recommendation_relays') == true
	&& ConfigboxUpdateHelper::tableExists('#__configbox_chat_recommendations') == true
	&& ConfigboxUpdateHelper::getFkConstraintName('#__configbox_chat_recommendation_relays', 'recommendation_id') == '') {

	// Cascade: if the backlog is pruned, its relay rows go with it. What reached the vendor stays
	// there - the hub keeps its own copy, upserted on (install identity, externalId) - but this
	// install stops carrying a reference to a row that no longer exists.
	$db->setQuery("
		ALTER TABLE `#__configbox_chat_recommendation_relays`
		ADD CONSTRAINT FOREIGN KEY (`recommendation_id`)
		REFERENCES `#__configbox_chat_recommendations` (`id`)
		ON DELETE CASCADE ON UPDATE CASCADE");
	$db->query();

}
