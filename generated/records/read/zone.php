<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     ConfigboxModelZones::getPropertyDefinitions()
 * Table:      #__configbox_zones
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * ConfigboxModelZones, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__configbox_zones record, as returned by
 * ConfigboxModelZones::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/zone.json.
 *
 * @property string[] $countries Countries — The countries in this zone, as `country` ids. Shipping methods and tax rates refer to zones. [derived array of assigned ids, from the xref table; references country]
 * @property int      $id        ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string   $label     Name — Identifies the zone where delivery and tax settings select one. A zone groups countries, states or counties. [varchar(255) NOT NULL; form-required]
 */
class ConfigboxRecordZone extends stdClass {}
