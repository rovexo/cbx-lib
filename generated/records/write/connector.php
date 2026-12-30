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
 * WRITE shape of one #__cbx_connectors record - the storage-data object
 * Rovexo\CbxCore\Store\Models\ConnectorsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordConnector.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property bool|string $after_system Runs after — Which system event the connector fires on.
 * @property string      $file         Connector File — The PHP file of this connector, in the customization folder `custom_observers`. It runs on the store events the connector listens to. Server-set: replaced with the stored filename, or with the uploaded file's name on save.
 * @property int|string  $id           Identifies the record on an update; empty or absent on a create.
 * @property string      $name         Name — Identifies the connector in the admin.
 * @property int|string  $ordering     Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property bool|string $published    Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.
 */
class ConfigboxWriteConnector extends stdClass {}
