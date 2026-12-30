<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Assistant\Models\ChatOutreachesModel::getPropertyDefinitions()
 * Table:      #__cbx_chat_outreach
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Assistant\Models\ChatOutreachesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_chat_outreach record - the storage-data object
 * Rovexo\CbxCore\Assistant\Models\ChatOutreachesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordChatOutreach.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string     $body         Body — The message exactly as it went out - edits included.
 * @property int|string $id           Identifies the record on an update; empty or absent on a create.
 * @property string     $sent_at      Sent at — When the email was dispatched.
 * @property string     $sent_to      Sent to — The recipient address, as configured at send time.
 * @property string     $sent_to_name Recipient name — The contact name, as configured at send time.
 * @property string     $stakeholder  Stakeholder — Which audience the email addressed.
 * @property string     $subject      Subject — The subject line as approved by the sender.
 */
class ConfigboxWriteChatOutreach extends stdClass {}
