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
 * Shape of one #__cbx_chat_recommendation_evidence record, as returned by
 * Rovexo\CbxCore\Assistant\Models\ChatRecommendationEvidenceModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/chat-recommendation-evidence.json.
 *
 * @property ?int    $conversation_id                 Conversation — The journal row, while it still exists - NULL once retention pruning deleted it. [int unsigned NULL; references chat-conversation]
 * @property ?string $conversation_id_display_value   derived; display value of the referenced record, NULL when unset
 * @property string  $conversation_ref                Conversation reference — The CADV-… id - durable even after the conversation is retention-pruned. [varchar(32) NOT NULL; form-required]
 * @property ?string $created_at                      Created at — When the evidence was attached. [datetime NULL]
 * @property int     $id                              ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?string $note                            Note — What this conversation showed, in the analysis's words. [text NULL]
 * @property ?string $quote                           Visitor quote — What the visitor actually said, captured when the evidence was attached. [text NULL]
 * @property ?int    $recommendation_id               Recommendation — The recommendation this conversation backs. [int unsigned NULL; form-required; references chat-recommendation]
 * @property ?string $recommendation_id_display_value derived; display value of the referenced record, NULL when unset
 */
class ConfigboxRecordChatRecommendationEvidence extends stdClass {}
