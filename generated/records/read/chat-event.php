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
 * Shape of one #__cbx_chat_events record, as returned by
 * Rovexo\CbxCore\Assistant\Models\ChatEventsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/chat-event.json.
 *
 * @property ?string $accepted                      Accepted — Whether the engine accepted the change. [varchar(1) NULL; logical: boolean]
 * @property ?string $category                      Category — Grouping used when the journal is analysed. [varchar(64) NULL]
 * @property ?int    $conversation_id               Conversation — The conversation this event belongs to. [int unsigned NULL; form-required; references chat-conversation]
 * @property ?string $conversation_id_display_value derived; display value of the referenced record, NULL when unset
 * @property ?string $detail                        Detail — Free-text detail, for diagnosis. [mediumtext NULL]
 * @property string  $event_type                    Event type — What happened - a tool call, a refusal, a selection, an error. [varchar(32) NOT NULL; form-required; logical: enum]
 * @property int     $id                            ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property int     $ordering                      Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int unsigned NOT NULL]
 * @property ?string $outcome                       Outcome — How the event resolved. [varchar(255) NULL]
 * @property ?string $payload                       Payload — Raw event data, as JSON. [mediumtext NULL]
 * @property ?string $previous_output_value         Previous value — The readable form of the value that was set before. [varchar(255) NULL]
 * @property ?string $previous_selection            Previous selection — The value that was set before. [varchar(255) NULL]
 * @property ?int    $question_id                   Question — The question involved, where the event concerns one. [int unsigned NULL; references question]
 * @property ?string $question_id_display_value     derived; display value of the referenced record, NULL when unset
 * @property int     $round                         Round — Which model round within the turn raised this event. [int unsigned NOT NULL]
 * @property ?string $selection                     Selection — The value the advisor tried to set. [varchar(255) NULL]
 * @property ?string $tool_name                     Tool — Which advisor tool ran, for tool-call events. [varchar(64) NULL]
 * @property ?int    $turn_id                       Turn — The exchange this event was raised during. [int unsigned NULL; form-required; references chat-turn]
 * @property ?string $turn_id_display_value         derived; display value of the referenced record, NULL when unset
 */
class ConfigboxRecordChatEvent extends stdClass {}
