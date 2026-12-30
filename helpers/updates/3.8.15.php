<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Chat journal instrumentation.
 *
 * The journal recorded what the assistant DID and never what it was TOLD, which made every
 * diagnosis an argument from mechanism rather than a lookup (CADV-TJPDU2-D182 took one). It also
 * had no signal for the failure its own documentation calls the hard one: a turn that makes no
 * tool call at all.
 *
 *   chat_turns.surface               where the visitor was - the single biggest missing fact,
 *                                    since it decides which tools existed at all
 *   chat_turns.prompt_note           the state note assembled for that turn, verbatim
 *   chat_events.previous_output_value  what a selection replaced, as a LABEL (the raw value is
 *                                    already in previous_selection)
 *   chat_conversations.stuck_count   selections the engine accepted and the read-back did not find
 *   chat_conversations.unacted_cue_count  turns where the server resolved a fact into the note
 *                                    (which line they named, what removal is pending, which line
 *                                    they just tapped) and the assistant then called nothing
 *
 * Also finishes retiring the `unfulfilled` event type: writing stopped when a wish with a visitor
 * request became the same concept, but the old ROWS stayed, so two code paths rendered one thing.
 */

$db = KenedoPlatform::getDb();

// ---- what the model was told -------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_turns') == true) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_turns', 'surface') == false) {
		$db->setQuery("ALTER TABLE `#__configbox_chat_turns`
			ADD `surface` VARCHAR(16) NULL DEFAULT NULL AFTER `ordering`");
		$db->query();
	}

	// mediumtext, not varchar: the cart note runs to a couple of thousand characters with several
	// lines listed, and truncating the one record of what the model read would defeat the point.
	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_turns', 'prompt_note') == false) {
		$db->setQuery("ALTER TABLE `#__configbox_chat_turns`
			ADD `prompt_note` MEDIUMTEXT NULL DEFAULT NULL AFTER `visitor_message`");
		$db->query();
	}

}

// ---- what a selection replaced, in the shop's language --------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_events') == true) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_events', 'previous_output_value') == false) {
		$db->setQuery("ALTER TABLE `#__configbox_chat_events`
			ADD `previous_output_value` VARCHAR(255) NULL DEFAULT NULL AFTER `previous_selection`");
		$db->query();
	}

	// THE LEGACY EVENT TYPE, RETIRED FOR GOOD. `unfulfilled` and "a wish carrying the visitor's
	// request" are the same thing; the writer stopped producing the former, but the rows outlived
	// it and the timeline kept a second rendering branch alive for them. Moving them makes the
	// wish branch the only one - and the wish renderer already falls back to `outcome` for the
	// details of exactly these rows, so nothing is lost in the move.
	$db->setQuery("UPDATE `#__configbox_chat_events`
		SET `event_type` = 'wish', `category` = COALESCE(NULLIF(`category`, ''), 'other')
		WHERE `event_type` = 'unfulfilled'");
	$db->query();

}

// ---- the two new signals ---------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_conversations') == true) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_conversations', 'stuck_count') == false) {
		$db->setQuery("ALTER TABLE `#__configbox_chat_conversations`
			ADD `stuck_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `refusal_count`");
		$db->query();
	}

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_conversations', 'unacted_cue_count') == false) {
		$db->setQuery("ALTER TABLE `#__configbox_chat_conversations`
			ADD `unacted_cue_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `stuck_count`");
		$db->query();
	}

	// BACKFILL WHAT IS DERIVABLE, AND ONLY THAT. `stuck_count` is recoverable from history - the
	// did-not-stick outcome has been written on the action row since the set-and-verify landed, it
	// simply had nowhere to be counted. Recomputed rather than incremented so a re-run is a no-op.
	if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_events') == true) {
		$db->setQuery("UPDATE `#__configbox_chat_conversations` AS c
			SET c.`stuck_count` = (
				SELECT COUNT(*) FROM `#__configbox_chat_events` AS e
				WHERE e.`conversation_id` = c.`id`
				AND e.`event_type` = 'set_selection' AND e.`outcome` = 'did-not-stick'
			)");
		$db->query();
	}

	// `unacted_cue_count` is NOT backfillable: it needs to know what the note said, and no turn
	// before this migration recorded that. Existing conversations keep 0, which is honest rather
	// than accurate - the signal starts counting from here. Said out loud in the column's tooltip
	// and in the journal's own filter bar so an empty filter does not read as a broken one.

}
