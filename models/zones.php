<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordZone|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordZone[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteZone getDataFromRequest()
 */
class ConfigboxModelZones extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'zone';
	}

	function getTableName() {
		return '#__configbox_zones';
	}

	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array (
			'name'=>'id',
			'type'=>'id',
			'default'=>0,
			'label'=>KText::_('ID'),
			'positionForm'=>100,
		);

		$propDefs['label'] = array (
			'name'=>'label',
			'label'=>KText::_('Name'),
			'type'=>'string',
			'positionList'=>1,
			'required'=>1,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'adminzones',
			'positionForm'=>200,
			'apiTitle'=>'Name',
			'apiDescription'=>'Identifies the zone where delivery and tax settings select one. A zone groups countries, states or counties.',
		);

		$propDefs['countries'] = array(
			'name'=>'countries',
			'label'=>KText::_('Countries'),
			'apiDescription'=>'The countries in this zone, as `country` ids. Shipping methods and tax rates refer to zones.',
			'required'=>0,
			'type'=>'multiselect',

			'modelClass'=>'ConfigboxModelCountries',
			'modelMethod'=>'getRecords',

			'xrefTable'=>'#__configbox_xref_country_zone',
			'fkOwn'=>'zone_id',
			'fkOther'=>'country_id',

			'keyOwn' => 'id',

			'tableOther'=>'#__configbox_countries',
			'keyOther'=>'id',
			'displayColumnOther'=>'country_name',
			'asCheckboxes' => true,
			'positionForm'=>300,
		);

		return $propDefs;
	}

}
