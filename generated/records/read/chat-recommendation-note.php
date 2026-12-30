<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Assistant\Models\ChatRecommendationNotesModel::getPropertyDefinitions()
 * Table:      #__cbx_chat_recommendation_notes
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Assistant\Models\ChatRecommendationNotesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_chat_recommendation_notes record, as returned by
 * Rovexo\CbxCore\Assistant\Models\ChatRecommendationNotesModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/chat-recommendation-note.json.
 *
 * @property ?string $created_at                      Created at — When the note was written. [datetime NULL]
 * @property int     $id                              ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?string $note                            Note — The note text, as the team member wrote it. [text NULL]
 * @property ?int    $recommendation_id               Recommendation — The recommendation this note discusses. [int unsigned NULL; form-required; references chat-recommendation]
 * @property ?string $recommendation_id_display_value derived; display value of the referenced record, NULL when unset
 * @property int     $user_id                         Author user id — Platform user id of the author; 0 when the platform had none to give. [int unsigned NOT NULL]
 * @property string  $user_name                       Author name — Display name of the author, denormalized so the thread survives account deletion. [varchar(255) NOT NULL]
 */
class ConfigboxRecordChatRecommendationNote extends stdClass {}
