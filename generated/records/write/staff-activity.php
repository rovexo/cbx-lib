<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Store\Models\StaffAuditModel::getPropertyDefinitions()
 * Table:      #__cbx_staff_audit
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Store\Models\StaffAuditModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_staff_audit record - the storage-data object
 * Rovexo\CbxCore\Store\Models\StaffAuditModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordStaffActivity.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string     $action        Action — `view` (opened), `edit` (saved), `delete`, `download` (a document), `export` (all data downloaded), `anonymise`, or a store's own word.
 * @property string     $created_at    Created at — When it happened (UTC).
 * @property int|string $id            Identifies the record on an update; empty or absent on a create.
 * @property string     $note          Note — A word on what happened, e.g. the number of the data protection request. Never customer data.
 * @property string     $staff_name    Staff name — The name of the back-office user at the time, or empty for the command line and the website's own privacy tool.
 * @property string     $staff_user_id Staff user id — The website account id of the back-office user.
 * @property int|string $subject_id    Subject id — The id of the record. The log names records by id only, so it holds no customer data itself.
 * @property string     $subject_type  Subject type — What kind of record: `customer`, `party`, `company`, `order`, `salesorder`, `quote` or a store's own.
 * @property string     $surface       Surface — `backoffice`, `joomla-privacy` (the website's privacy tool), `cli` or a store's own.
 */
class ConfigboxWriteStaffActivity extends stdClass {}
