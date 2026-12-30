<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Assistant\Models\ChatRecommendationsModel::getPropertyDefinitions()
 * Table:      #__cbx_chat_recommendations
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Assistant\Models\ChatRecommendationsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_chat_recommendations record, as returned by
 * Rovexo\CbxCore\Assistant\Models\ChatRecommendationsModel::getRecord() and ::getRecords().
 *
 * getRecord() and getRecords() HYDRATE into this class (KenedoModel::hydrateRecord()); it
 * extends stdClass so dynamic properties stay allowed and consumers keep their loose ways.
 * It holds shape only - no methods, no logic, ever (see the type-generation docs).
 * Numeric columns arrive as real ints and floats - KenedoModel::castRecordValues() converts
 * them on read. Everything else is a string; the column type each field maps to is noted.
 *
 * THIS IS THE IN-PROCESS SHAPE, NOT THE API RESPONSE. The API projects a record before
 * answering (ConfigboxApiRecord::project): translatables become a language map and lose the
 * flat <field>_<languageTag> keys below, and writeOnly fields are dropped. What a client
 * receives is generated/schemas/read/chat-recommendation.json.
 *
 * @property ?int    $assigned_to_id          Assigned to (user id) — Platform user id of the account working on it - NULL while unassigned. Writing it hands the recommendation over like the back office does: the assignee is e-mailed and sees it in their dashboard, and the history gets a row. The assignee may set it in progress, ready for review and add notes. [int unsigned NULL]
 * @property string  $assigned_to_name        Assignee name — Display name of the assignee, denormalized so it survives account deletion. [varchar(255) NOT NULL]
 * @property string  $blocks_purchase         Blocks purchases — Whether the evidence shows a visitor failing to buy because of this. [varchar(1) NOT NULL; logical: boolean]
 * @property ?string $body                    Body — What is wrong or missing, why it matters, and what acting on it looks like. [mediumtext NULL]
 * @property ?string $created_at              Created at — When the recommendation was opened. [datetime NULL]
 * @property ?int    $created_by_id           Created by (user id) — The platform user id of the person who wrote it by hand; NULL for one the conversation analysis wrote. Either kind behaves the same in the workflow. [int unsigned NULL]
 * @property string  $created_by_name         Created by (name) — The display name of who wrote it by hand, kept when the account is deleted. Empty for the analysis. [varchar(255) NOT NULL]
 * @property ?string $customer_question       Customer question — A representative visitor ask, near-verbatim. [varchar(500) NULL]
 * @property ?string $deadline                Deadline — The day it should be done by (YYYY-MM-DD, the store's calendar), NULL for none. Past it while still open, in progress or ready for review, it is overdue: the assignee and the supervisor get a daily reminder. [date NULL]
 * @property ?string $dev_brief               Developer brief — Self-contained brief for a developer or AI coding agent, where the recommendation is a defect. [mediumtext NULL]
 * @property int     $effect                  Effect — How much fixing this helps visitors, 1-5. [tinyint unsigned NOT NULL]
 * @property int     $effort                  Effort — How much work it looks like, 1-5. [tinyint unsigned NOT NULL]
 * @property ?string $evidence_notes          Evidence notes — For one written by hand: what it is based on, in the author's words (a phone call, a support ticket). The analysis' evidence - the visitors' quotes - is the chat-recommendation-evidence entity. [text NULL]
 * @property ?string $first_seen_at           First seen at — When evidence first raised this recommendation. [datetime NULL]
 * @property ?string $fix_complexity          Fix complexity — What fixing takes: config, catalog-content, prompt, tool, api or major. [varchar(32) NULL]
 * @property int     $id                      ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?string $last_evidenced_at       Last evidenced at — When evidence last arrived - fresh evidence on a completed recommendation reopens it (see reopened_at). [datetime NULL]
 * @property ?string $last_reminded_at        Last reminded at — When the assignee was last reminded of the passed deadline (at most once a day). Read-only in practice; written by the reminders. [datetime NULL]
 * @property int     $occurrences             Occurrences — How many conversations evidence this recommendation. [int unsigned NOT NULL]
 * @property float   $ratio                   Payoff — Effect divided by effort - the ranking key. Higher = do first. [decimal(5,2) NOT NULL]
 * @property ?string $reopened_at             Reopened at — When visitors hit it again after it was completed, which put it back to open. NULL when that never happened. [datetime NULL]
 * @property ?string $root_cause              Root cause — Slug shared by recommendations that stem from the same underlying cause. [varchar(64) NULL]
 * @property ?string $severity                Severity — low, medium or high - set for defects. [varchar(20) NULL]
 * @property string  $stakeholder             Stakeholder — Who can act on this recommendation - each value maps to a configured contact. [varchar(32) NOT NULL; form-required; logical: enum]
 * @property string  $status                  Status — The workflow (3.8.290): open, in_progress, ready_for_review, completed, dismissed. Writing it runs the workflow like the back office does: who may set which status is checked against the token's user (assignee, supervisor, audience recipients), dismissing needs a `status_note`, the history gets a row, the people concerned are e-mailed and the webhook recommendation.status_changed fires. Before 3.8.290: done (now completed), sent and regressed (now open). [varchar(20) NOT NULL; logical: enum]
 * @property ?string $status_changed_at       Status changed at — When the status last changed. [datetime NULL]
 * @property ?string $status_note             Status note — Why the status changed - the resolution or dismissal reason. [text NULL]
 * @property ?string $status_source           Status source — Who changed the status last: admin, agent or reconciler. [varchar(20) NULL]
 * @property ?string $tag                     Area — Subsystem the fix lands in: prompt, tools, api, ui or catalog. [varchar(32) NULL]
 * @property string  $title                   Title — One actionable line naming the problem or opportunity. [varchar(255) NOT NULL; form-required]
 * @property ?string $updated_at              Updated at — When the row last changed. [datetime NULL]
 * @property ?string $vendor_review           Vendor review — For the software vendor's recommendations while the automatic relay (`ai_vendor_relay`) is off: pending (waits for the supervisor or the vendor reviewer to read, edit and send it), sent (sent by hand after review), dismissed (kept from the vendor). NULL: not reviewed - sent by the automatic relay, or not addressed to the vendor. Sending is the back office's task, not an API write. [varchar(16) NULL; logical: enum]
 * @property ?string $vendor_reviewed_at      Vendor reviewed at — When it was sent to the software vendor or kept from them (UTC). [datetime NULL]
 * @property string  $vendor_reviewed_by_name Vendor reviewed by — Who sent it to the software vendor or kept it from them, by name. [varchar(255) NOT NULL]
 */
class ConfigboxRecordChatRecommendation extends stdClass {}
