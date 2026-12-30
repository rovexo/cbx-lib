<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Assistant\Models\ChatEventsModel::getPropertyDefinitions()
 * Table:      #__cbx_chat_events
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Assistant\Models\ChatEventsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_chat_events record - the storage-data object
 * Rovexo\CbxCore\Assistant\Models\ChatEventsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordChatEvent.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property bool|string     $accepted              Accepted — Whether the engine accepted the change.
 * @property string          $category              Category — Grouping used when the journal is analysed.
 * @property int|string|null $conversation_id       Conversation — The conversation this event belongs to.
 * @property string          $detail                Detail — Free-text detail, for diagnosis.
 * @property string          $event_type            Event type — What happened - a tool call, a refusal, a selection, an error.
 * @property int|string      $id                    Identifies the record on an update; empty or absent on a create.
 * @property int|string      $ordering              Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property string          $outcome               Outcome — How the event resolved.
 * @property string          $payload               Payload — Raw event data, as JSON.
 * @property string          $previous_output_value Previous value — The readable form of the value that was set before.
 * @property string          $previous_selection    Previous selection — The value that was set before.
 * @property int|string|null $question_id           Question — The question involved, where the event concerns one.
 * @property int|string      $round                 Round — Which model round within the turn raised this event.
 * @property string          $selection             Selection — The value the advisor tried to set.
 * @property string          $tool_name             Tool — Which advisor tool ran, for tool-call events.
 * @property int|string|null $turn_id               Turn — The exchange this event was raised during.
 */
class ConfigboxWriteChatEvent extends stdClass {}
