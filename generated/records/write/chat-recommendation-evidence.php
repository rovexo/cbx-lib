<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Assistant\Models\ChatRecommendationEvidenceModel::getPropertyDefinitions()
 * Table:      #__cbx_chat_recommendation_evidence
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Assistant\Models\ChatRecommendationEvidenceModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_chat_recommendation_evidence record - the storage-data object
 * Rovexo\CbxCore\Assistant\Models\ChatRecommendationEvidenceModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordChatRecommendationEvidence.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string|null $conversation_id   Conversation — The journal row, while it still exists - NULL once retention pruning deleted it.
 * @property string          $conversation_ref  Conversation reference — The CADV-… id - durable even after the conversation is retention-pruned.
 * @property string          $created_at        Created at — When the evidence was attached.
 * @property int|string      $id                Identifies the record on an update; empty or absent on a create.
 * @property string          $note              Note — What this conversation showed, in the analysis's words.
 * @property string          $quote             Visitor quote — What the visitor actually said, captured when the evidence was attached.
 * @property int|string|null $recommendation_id Recommendation — The recommendation this conversation backs.
 */
class ConfigboxWriteChatRecommendationEvidence extends stdClass {}
