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
 * Shape of one #__cbx_staff_audit record, as returned by
 * Rovexo\CbxCore\Store\Models\StaffAuditModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/staff-activity.json.
 *
 * @property string  $action        Action — `view` (opened), `edit` (saved), `delete`, `download` (a document), `export` (all data downloaded), `anonymise`, or a store's own word. [varchar(24) NOT NULL; logical: enum]
 * @property ?string $created_at    Created at — When it happened (UTC). [datetime NULL]
 * @property int     $id            ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?string $note          Note — A word on what happened, e.g. the number of the data protection request. Never customer data. [varchar(500) NULL]
 * @property ?string $staff_name    Staff name — The name of the back-office user at the time, or empty for the command line and the website's own privacy tool. [varchar(190) NULL]
 * @property ?string $staff_user_id Staff user id — The website account id of the back-office user. [int unsigned NULL]
 * @property ?int    $subject_id    Subject id — The id of the record. The log names records by id only, so it holds no customer data itself. [int unsigned NULL]
 * @property string  $subject_type  Subject type — What kind of record: `customer`, `party`, `company`, `order`, `salesorder`, `quote` or a store's own. [varchar(24) NOT NULL; logical: enum]
 * @property ?string $surface       Surface — `backoffice`, `joomla-privacy` (the website's privacy tool), `cli` or a store's own. [varchar(24) NULL; logical: enum]
 */
class ConfigboxRecordStaffActivity extends stdClass {}
