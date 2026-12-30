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
 * WRITE shape of one #__cbx_chat_turns record - the storage-data object
 * Rovexo\CbxCore\Assistant\Models\ChatTurnsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordChatTurn.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string|null $conversation_id   Conversation — The conversation this exchange belongs to.
 * @property string          $created_at        Time — When this record was first written. Set once, on insert, and maintained automatically - never send it.
 * @property int|string      $duration_ms       Duration — Time taken to answer, in milliseconds.
 * @property string          $error             Error — Failure raised while answering, when one was.
 * @property int|string      $id                Identifies the record on an update; empty or absent on a create.
 * @property int|string      $ordering          Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property string          $prompt_note       State note — The state note the server put in front of the model for this turn.
 * @property string          $reply             Advisor reply — What the advisor answered.
 * @property string          $selections_after  Selections after — Configuration state after this exchange, as JSON.
 * @property string          $selections_before Selections before — Configuration state before this exchange, as JSON.
 * @property string          $surface           Surface — Where the customer was: the configurator, or the cart.
 * @property int|string      $tokens_in         Input tokens — Tokens sent to the model for this exchange.
 * @property int|string      $tokens_out        Output tokens — Tokens returned by the model for this exchange.
 * @property string          $visitor_message   Customer message — What the customer wrote.
 */
class ConfigboxWriteChatTurn extends stdClass {}
