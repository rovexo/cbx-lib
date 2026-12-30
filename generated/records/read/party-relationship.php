<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Customer\Models\PartyRelationshipModel::getPropertyDefinitions()
 * Table:      #__cbx_party_relationship
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Customer\Models\PartyRelationshipModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_party_relationship record, as returned by
 * Rovexo\CbxCore\Customer\Models\PartyRelationshipModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/party-relationship.json.
 *
 * @property ?string $created_at    Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL]
 * @property ?int    $from_party_id Person — The person (contact). [int unsigned NULL; form-required; references party]
 * @property int     $id            ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $is_primary    Primary contact — Whether this person is the main contact for the organization. At most one relationship per organization should carry it. [varchar(1) NOT NULL; logical: boolean]
 * @property string  $relation      Relationship type — How the person relates to the organization, e.g. employee or authorised buyer. [varchar(50) NOT NULL; logical: enum]
 * @property ?int    $to_party_id   Organization — The organization the person is related to. [int unsigned NULL; form-required; references party]
 * @property ?string $updated_at    Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL]
 * @property ?string $valid_from    Valid from — Date the relationship takes effect. Empty means it is already in effect. [datetime NULL]
 * @property ?string $valid_to      Valid until — Date the relationship lapses. Empty means it does not lapse. [datetime NULL]
 */
class ConfigboxRecordPartyRelationship extends stdClass {}
