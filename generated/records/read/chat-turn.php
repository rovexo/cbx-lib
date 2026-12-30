<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Assistant\Models\ChatTurnsModel::getPropertyDefinitions()
 * Table:      #__cbx_chat_turns
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Assistant\Models\ChatTurnsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_chat_turns record, as returned by
 * Rovexo\CbxCore\Assistant\Models\ChatTurnsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/chat-turn.json.
 *
 * @property ?int    $conversation_id               Conversation — The conversation this exchange belongs to. [int unsigned NULL; form-required; references chat-conversation]
 * @property ?string $conversation_id_display_value derived; display value of the referenced record, NULL when unset
 * @property ?string $created_at                    Time — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL]
 * @property int     $duration_ms                   Duration — Time taken to answer, in milliseconds. [int unsigned NOT NULL]
 * @property ?string $error                         Error — Failure raised while answering, when one was. [text NULL]
 * @property int     $id                            ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property int     $ordering                      Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int unsigned NOT NULL]
 * @property ?string $prompt_note                   State note — The state note the server put in front of the model for this turn. [mediumtext NULL]
 * @property ?string $reply                         Advisor reply — What the advisor answered. [mediumtext NULL]
 * @property ?string $selections_after              Selections after — Configuration state after this exchange, as JSON. [mediumtext NULL]
 * @property ?string $selections_before             Selections before — Configuration state before this exchange, as JSON. [mediumtext NULL]
 * @property ?string $surface                       Surface — Where the customer was: the configurator, or the cart. [varchar(16) NULL]
 * @property int     $tokens_in                     Input tokens — Tokens sent to the model for this exchange. [int unsigned NOT NULL]
 * @property int     $tokens_out                    Output tokens — Tokens returned by the model for this exchange. [int unsigned NOT NULL]
 * @property ?string $visitor_message               Customer message — What the customer wrote. [mediumtext NULL]
 */
class ConfigboxRecordChatTurn extends stdClass {}
