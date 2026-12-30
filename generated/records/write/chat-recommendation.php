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
 * WRITE shape of one #__cbx_chat_recommendations record - the storage-data object
 * Rovexo\CbxCore\Assistant\Models\ChatRecommendationsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordChatRecommendation.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string   $assigned_to_id          Assigned to (user id) — Platform user id of the account working on it - NULL while unassigned. Writing it hands the recommendation over like the back office does: the assignee is e-mailed and sees it in their dashboard, and the history gets a row. The assignee may set it in progress, ready for review and add notes.
 * @property string       $assigned_to_name        Assignee name — Display name of the assignee, denormalized so it survives account deletion.
 * @property bool|string  $blocks_purchase         Blocks purchases — Whether the evidence shows a visitor failing to buy because of this.
 * @property string       $body                    Body — What is wrong or missing, why it matters, and what acting on it looks like.
 * @property string       $created_at              Created at — When the recommendation was opened.
 * @property int|string   $created_by_id           Created by (user id) — The platform user id of the person who wrote it by hand; NULL for one the conversation analysis wrote. Either kind behaves the same in the workflow.
 * @property string       $created_by_name         Created by (name) — The display name of who wrote it by hand, kept when the account is deleted. Empty for the analysis.
 * @property string       $customer_question       Customer question — A representative visitor ask, near-verbatim.
 * @property string       $deadline                Deadline — The day it should be done by (YYYY-MM-DD, the store's calendar), NULL for none. Past it while still open, in progress or ready for review, it is overdue: the assignee and the supervisor get a daily reminder.
 * @property string       $dev_brief               Developer brief — Self-contained brief for a developer or AI coding agent, where the recommendation is a defect.
 * @property int|string   $effect                  Effect — How much fixing this helps visitors, 1-5.
 * @property int|string   $effort                  Effort — How much work it looks like, 1-5.
 * @property string       $evidence_notes          Evidence notes — For one written by hand: what it is based on, in the author's words (a phone call, a support ticket). The analysis' evidence - the visitors' quotes - is the chat-recommendation-evidence entity.
 * @property string       $first_seen_at           First seen at — When evidence first raised this recommendation.
 * @property string       $fix_complexity          Fix complexity — What fixing takes: config, catalog-content, prompt, tool, api or major.
 * @property int|string   $id                      Identifies the record on an update; empty or absent on a create.
 * @property string       $last_evidenced_at       Last evidenced at — When evidence last arrived - fresh evidence on a completed recommendation reopens it (see reopened_at).
 * @property string       $last_reminded_at        Last reminded at — When the assignee was last reminded of the passed deadline (at most once a day). Read-only in practice; written by the reminders.
 * @property int|string   $occurrences             Occurrences — How many conversations evidence this recommendation.
 * @property float|string $ratio                   Payoff — Effect divided by effort - the ranking key. Higher = do first.
 * @property string       $reopened_at             Reopened at — When visitors hit it again after it was completed, which put it back to open. NULL when that never happened.
 * @property string       $root_cause              Root cause — Slug shared by recommendations that stem from the same underlying cause.
 * @property string       $severity                Severity — low, medium or high - set for defects.
 * @property string       $stakeholder             Stakeholder — Who can act on this recommendation - each value maps to a configured contact.
 * @property string       $status                  Status — The workflow (3.8.290): open, in_progress, ready_for_review, completed, dismissed. Writing it runs the workflow like the back office does: who may set which status is checked against the token's user (assignee, supervisor, audience recipients), dismissing needs a `status_note`, the history gets a row, the people concerned are e-mailed and the webhook recommendation.status_changed fires. Before 3.8.290: done (now completed), sent and regressed (now open).
 * @property string       $status_changed_at       Status changed at — When the status last changed.
 * @property string       $status_note             Status note — Why the status changed - the resolution or dismissal reason.
 * @property string       $status_source           Status source — Who changed the status last: admin, agent or reconciler.
 * @property string       $tag                     Area — Subsystem the fix lands in: prompt, tools, api, ui or catalog.
 * @property string       $title                   Title — One actionable line naming the problem or opportunity.
 * @property string       $updated_at              Updated at — When the row last changed.
 * @property string       $vendor_review           Vendor review — For the software vendor's recommendations while the automatic relay (`ai_vendor_relay`) is off: pending (waits for the supervisor or the vendor reviewer to read, edit and send it), sent (sent by hand after review), dismissed (kept from the vendor). NULL: not reviewed - sent by the automatic relay, or not addressed to the vendor. Sending is the back office's task, not an API write.
 * @property string       $vendor_reviewed_at      Vendor reviewed at — When it was sent to the software vendor or kept from them (UTC).
 * @property string       $vendor_reviewed_by_name Vendor reviewed by — Who sent it to the software vendor or kept it from them, by name.
 */
class ConfigboxWriteChatRecommendation extends stdClass {}
