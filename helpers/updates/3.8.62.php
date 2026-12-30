<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * The agent journal and the feedback AI agents give before they add to the cart or ask for a quote.
 *
 * 1. Two store settings in the "Customers' AI Assistants" group (#__configbox_config_storefront_mcp):
 *    `agent_feedback_required` (ask agents for feedback before they add to the cart or a quote; on)
 *    and `agent_journal_enabled` (keep the agent journal; on).
 *
 * 2. The agent journal lives in the conversation journal's own tables: one row in
 *    #__configbox_chat_conversations per agent session (a connection on one day), persona `agent`.
 *    What the agent activity log does not hold - the feedback, the problems an agent reported, and
 *    refused or failed calls the log's level left out - are that row's turns and events. The session
 *    row gets the columns that say whose session it is: `connection_key`, `connection_name`,
 *    `session_day`, `actor_name`, `actor_company` - and `last_call_hash` / `repeat_run`, which tell
 *    the same call repeated.
 *
 * 3. Where a recommendation came from: `source` on each evidence row (`human` or `agent`) and on the
 *    recommendation (`human`, `agent` or `both`). Everything that exists today came from people.
 *
 * Idempotent: every statement is guarded.
 *
 * @see ConfigboxAgentJournalHelper
 * @see docs/technical/com_configbox_agent_journal_and_feedback.md
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

// ----------------------------------------------------------------------------------------------------
// 1. The settings
// ----------------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_storefront_mcp')) {

	$columns = array();

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_storefront_mcp', 'agent_feedback_required') == false) {
		$columns[] = "ADD `agent_feedback_required` VARCHAR(1) NOT NULL DEFAULT '1'";
	}

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_storefront_mcp', 'agent_journal_enabled') == false) {
		$columns[] = "ADD `agent_journal_enabled` VARCHAR(1) NOT NULL DEFAULT '1'";
	}

	if (count($columns)) {
		$db->setQuery("ALTER TABLE `#__configbox_config_storefront_mcp` ".implode(', ', $columns));
		$db->query();
	}

}

// ----------------------------------------------------------------------------------------------------
// 2. Whose session an agent's journal row is
// ----------------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_conversations')) {

	$columns = array();

	$wanted = array(
		'connection_key'  => "VARCHAR(120) NULL DEFAULT NULL",
		'connection_name' => "VARCHAR(190) NULL DEFAULT NULL",
		'session_day'     => "DATE NULL DEFAULT NULL",
		'actor_name'      => "VARCHAR(190) NULL DEFAULT NULL",
		'actor_company'   => "VARCHAR(190) NULL DEFAULT NULL",
		// What tells a dead end: the last call's fingerprint and how often it came in a row.
		'last_call_hash'  => "VARCHAR(40) NULL DEFAULT NULL",
		'repeat_run'      => "INT UNSIGNED NOT NULL DEFAULT 0",
	);

	foreach ($wanted as $name => $definition) {
		if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_conversations', $name) == false) {
			$columns[] = "ADD `".$name."` ".$definition;
		}
	}

	if (ConfigboxUpdateHelper::keyExists('#__configbox_chat_conversations', 'agent_session') == false) {
		$columns[] = "ADD KEY `agent_session` (`connection_key`, `session_day`)";
	}

	if (ConfigboxUpdateHelper::keyExists('#__configbox_chat_conversations', 'persona') == false) {
		$columns[] = "ADD KEY `persona` (`persona`)";
	}

	if (count($columns)) {
		$db->setQuery("ALTER TABLE `#__configbox_chat_conversations` ".implode(', ', $columns));
		$db->query();
	}

}

// ----------------------------------------------------------------------------------------------------
// 3. Where a recommendation came from
// ----------------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_recommendation_evidence')
	&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_recommendation_evidence', 'source') == false) {

	$db->setQuery("ALTER TABLE `#__configbox_chat_recommendation_evidence` ADD `source` VARCHAR(8) NOT NULL DEFAULT 'human'");
	$db->query();

}

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_recommendations')
	&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_recommendations', 'source') == false) {

	$db->setQuery("ALTER TABLE `#__configbox_chat_recommendations` ADD `source` VARCHAR(8) NOT NULL DEFAULT 'human', ADD KEY `source` (`source`)");
	$db->query();

}
