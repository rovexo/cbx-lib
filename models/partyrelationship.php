<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxModelPartyRelationship — a person↔organization edge (cbx_party_relationship).
 *
 * Makes a company customer with several contact people representable: a person party links to an
 * organization party via `relation` (works_at / contact_of / parent_of), effective-dated.
 *
 * Both from_party_id and to_party_id target cbx_party -> duplicate-target FKs -> both are pseudo-joins
 * (see the spec §8 and join.php:230 alias collision).
  * @method ConfigboxRecordPartyRelationship|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordPartyRelationship[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWritePartyRelationship getDataFromRequest()
 */
class ConfigboxModelPartyRelationship extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'party-relationship';
	}

	function getTableName() {
		return '#__cbx_party_relationship';
	}

	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name' => 'id', 'type' => 'id', 'default' => 0, 'label' => KText::_('ID'),
			'positionList' => 10, 'canSortBy' => true, 'positionForm' => 10000,
		);

		$propDefs['from_party_id'] = array(
			'name' => 'from_party_id',
			'label' => KText::_('COMMERCE2_REL_LABEL_FROM'),
			'tooltip' => KText::_('COMMERCE2_REL_TOOLTIP_FROM'),
			'type' => 'join',
			'isPseudoJoin' => true,
			'propNameKey' => 'id',
			'propNameDisplay' => 'display_name',
			'modelClass' => 'ConfigboxModelParty',
			'modelMethod' => 'getRecords',
			'required' => 1,
			'positionList' => 20,
			'positionForm' => 20000,
		);

		$propDefs['to_party_id'] = array(
			'name' => 'to_party_id',
			'label' => KText::_('COMMERCE2_REL_LABEL_TO'),
			'tooltip' => KText::_('COMMERCE2_REL_TOOLTIP_TO'),
			'type' => 'join',
			'isPseudoJoin' => true,
			'propNameKey' => 'id',
			'propNameDisplay' => 'display_name',
			'modelClass' => 'ConfigboxModelParty',
			'modelMethod' => 'getRecords',
			'required' => 1,
			'positionList' => 30,
			'positionForm' => 30000,
		);

		$propDefs['relation'] = array(
			'name' => 'relation',
			'label' => KText::_('COMMERCE2_REL_LABEL_RELATION'),
			'type' => 'dropdown',
			'choices' => ConfigboxCommerceEnums::partyRelation(),
			'default' => 'works_at',
			'addDropdownFilter' => true,
			'positionList' => 40,
			'positionForm' => 40000,
			'apiTitle'=>'Relationship type',
			'apiDescription'=>'How the person relates to the organization, e.g. employee or authorised buyer.',
		);

		$propDefs['is_primary'] = array(
			'name' => 'is_primary',
			'label' => KText::_('COMMERCE2_REL_LABEL_PRIMARY'),
			'type' => 'boolean',
			'default' => 0,
			'positionForm' => 50000,
			'apiTitle'=>'Primary contact',
			'apiDescription'=>'Whether this person is the main contact for the organization. At most one relationship per organization should carry it.',
		);

		$propDefs['valid_from'] = array(
			'name' => 'valid_from', 'label' => KText::_('COMMERCE2_LABEL_VALID_FROM'),
			'type' => 'datetime', 'required' => 0, 'positionForm' => 60000,
			'apiTitle'=>'Valid from',
			'apiDescription'=>'Date the relationship takes effect. Empty means it is already in effect.',
		);
		$propDefs['valid_to'] = array(
			'name' => 'valid_to', 'label' => KText::_('COMMERCE2_LABEL_VALID_TO'),
			'type' => 'datetime', 'required' => 0, 'positionForm' => 60100,
			'apiTitle'=>'Valid until',
			'apiDescription'=>'Date the relationship lapses. Empty means it does not lapse.',
		);

		$propDefs['created_at'] = array(
			'name' => 'created_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 900000,
			'label' => KText::_('COMMERCE2_LABEL_CREATED_AT', 'Created'),
			'tooltip' => KText::_('COMMERCE2_TOOLTIP_CREATED_AT', 'When this record was first written. Set once, on insert, and maintained automatically - never send it.'),
		);
		$propDefs['updated_at'] = array(
			'name' => 'updated_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 900100,
			'label' => KText::_('COMMERCE2_LABEL_UPDATED_AT', 'Last changed'),
			'tooltip' => KText::_('COMMERCE2_TOOLTIP_UPDATED_AT', 'When this record was last written. Maintained automatically - never send it.'),
		);

		return $propDefs;
	}

	/**
	 * @param object $data
	 * @return bool
	 */
	function prepareForStorage($data) {

		ConfigboxCommerceHelper::stampTimestamps($data);

		return parent::prepareForStorage($data);
	}

}
