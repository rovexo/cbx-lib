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
 * WRITE shape of one #__cbx_party_relationship record - the storage-data object
 * Rovexo\CbxCore\Customer\Models\PartyRelationshipModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordPartyRelationship.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $created_at    Created — When this record was first written. Set once, on insert, and maintained automatically - never send it.
 * @property int|string|null $from_party_id Person — The person (contact).
 * @property int|string      $id            Identifies the record on an update; empty or absent on a create.
 * @property bool|string     $is_primary    Primary contact — Whether this person is the main contact for the organization. At most one relationship per organization should carry it.
 * @property string          $relation      Relationship type — How the person relates to the organization, e.g. employee or authorised buyer.
 * @property int|string|null $to_party_id   Organization — The organization the person is related to.
 * @property string          $updated_at    Last changed — When this record was last written. Maintained automatically - never send it.
 * @property string          $valid_from    Valid from — Date the relationship takes effect. Empty means it is already in effect.
 * @property string          $valid_to      Valid until — Date the relationship lapses. Empty means it does not lapse.
 */
class ConfigboxWritePartyRelationship extends stdClass {}
