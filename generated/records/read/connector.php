<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Store\Models\ConnectorsModel::getPropertyDefinitions()
 * Table:      #__cbx_connectors
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Store\Models\ConnectorsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_connectors record, as returned by
 * Rovexo\CbxCore\Store\Models\ConnectorsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/connector.json.
 *
 * @property string $after_system Runs after — Which system event the connector fires on. [varchar(1) NOT NULL; logical: boolean]
 * @property string $file         Connector File — The PHP file of this connector, in the customization folder `custom_observers`. It runs on the store events the connector listens to. [varchar(255) NOT NULL]
 * @property string $file_path    derived; filesystem path of `file`, '' when unset
 * @property int    $id           ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string $name         Name — Identifies the connector in the admin. [varchar(255) NOT NULL]
 * @property int    $ordering     Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL]
 * @property string $published    Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [int unsigned NOT NULL; logical: boolean]
 */
class ConfigboxRecordConnector extends stdClass {}
