<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Store\Models\NotificationsModel::getPropertyDefinitions()
 * Table:      #__cbx_notifications
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Store\Models\NotificationsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_notifications record, as returned by
 * Rovexo\CbxCore\Store\Models\NotificationsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/notification.json.
 *
 * @property ?string $body                 Customer body — Body of the message sent to the customer. Accepts HTML and placeholders. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when send_customer in [1]]
 * @property string  $body_de_DE           derived; de-DE text of `body`
 * @property string  $body_en_GB           derived; en-GB text of `body`
 * @property ?string $bodymanager          Manager body — Body of the copy sent to the store's managers. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when send_manager in [1]]
 * @property string  $bodymanager_de_DE    derived; de-DE text of `bodymanager`
 * @property string  $bodymanager_en_GB    derived; en-GB text of `bodymanager`
 * @property int     $id                   ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $name                 Name — Identifies the notification in the admin. Not sent to anyone. [varchar(255) NOT NULL; form-required]
 * @property string  $send_customer        Send to customer — Whether the customer receives this notification. [varchar(1) NOT NULL; form-required; logical: boolean]
 * @property string  $send_manager         Send to managers — Whether the store's managers receive a copy. [varchar(1) NOT NULL; logical: boolean]
 * @property int     $statuscode           Status Code — The numeric status code of the order, which defines if the order is paid, saved etc. [int NOT NULL; form-required]
 * @property ?string $subject              Customer subject — Subject line of the message sent to the customer. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when send_customer in [1]]
 * @property string  $subject_de_DE        derived; de-DE text of `subject`
 * @property string  $subject_en_GB        derived; en-GB text of `subject`
 * @property ?string $subjectmanager       Manager subject — Subject line of the copy sent to the store's managers. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; applies when send_manager in [1]]
 * @property string  $subjectmanager_de_DE derived; de-DE text of `subjectmanager`
 * @property string  $subjectmanager_en_GB derived; en-GB text of `subjectmanager`
 */
class ConfigboxRecordNotification extends stdClass {}
