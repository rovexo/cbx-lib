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
 * Shape of one #__cbx_chat_outreach record, as returned by
 * Rovexo\CbxCore\Assistant\Models\ChatOutreachesModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/chat-outreach.json.
 *
 * @property ?string $body         Body — The message exactly as it went out - edits included. [mediumtext NULL]
 * @property int     $id           ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?string $sent_at      Sent at — When the email was dispatched. [datetime NULL]
 * @property string  $sent_to      Sent to — The recipient address, as configured at send time. [varchar(255) NOT NULL; form-required]
 * @property string  $sent_to_name Recipient name — The contact name, as configured at send time. [varchar(255) NOT NULL]
 * @property string  $stakeholder  Stakeholder — Which audience the email addressed. [varchar(32) NOT NULL; form-required]
 * @property string  $subject      Subject — The subject line as approved by the sender. [varchar(255) NOT NULL; form-required]
 */
class ConfigboxRecordChatOutreach extends stdClass {}
