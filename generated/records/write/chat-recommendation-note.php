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
 * WRITE shape of one #__cbx_chat_recommendation_notes record - the storage-data object
 * Rovexo\CbxCore\Assistant\Models\ChatRecommendationNotesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordChatRecommendationNote.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $created_at        Created at — When the note was written.
 * @property int|string      $id                Identifies the record on an update; empty or absent on a create.
 * @property string          $note              Note — The note text, as the team member wrote it.
 * @property int|string|null $recommendation_id Recommendation — The recommendation this note discusses.
 * @property int|string      $user_id           Author user id — Platform user id of the author; 0 when the platform had none to give.
 * @property string          $user_name         Author name — Display name of the author, denormalized so the thread survives account deletion.
 */
class ConfigboxWriteChatRecommendationNote extends stdClass {}
