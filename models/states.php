<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordState|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordState[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteState getDataFromRequest()
 */
class ConfigboxModelStates extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'state';
	}

	/**
	 * @return string Table used for storage
	 */
	function getTableName() {
		return '#__configbox_states';
	}

	/**
	 * @return string Name of the table's primary key
	 */
	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['general_start'] = array(
			'name'=>'general_start',
			'type'=>'groupstart',
			'title'=>KText::_('General'),
			'toggle'=>true,
			'defaultState'=>'opened',
			'positionForm'=>100,
		);

		$propDefs['id'] = array(
			'name'=>'id',
			'type'=>'id',
			'default'=>0,
			'label'=>KText::_('ID'),
			'positionList'=>10,
			'positionForm'=>200,
		);

		$propDefs['name'] = array(
			'name'=>'name',
			'label'=>KText::_('Name'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>20,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'addSearchBox'=>true,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'adminstates',
			'positionForm'=>300,
			'apiTitle'=>'Name',
			'apiDescription'=>'The state or province name as shown to customers.',
		);

		$propDefs['iso_code'] = array(
			'name'=>'iso_code', 'dataType' => 'varchar(50)',
			'label'=>KText::_('State code'),
			'type'=>'string',
			'required'=>0,
			'positionList'=>30,
			'canSortBy'=>true,
			'listCellWidth'=>'50px',
			'positionForm'=>400,
			'apiTitle'=>'ISO code',
			'apiDescription'=>'ISO 3166-2 subdivision code, e.g. `US-CA`.',
		);

		$propDefs['fips_number'] = array(
			'name'=>'fips_number', 'dataType' => 'varchar(5)',
			'label'=>KText::_('FIPS Number'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>35,
			'canSortBy'=>true,
			'listCellWidth'=>'50px',
			'positionForm'=>500,
			'apiTitle'=>'FIPS code',
			'apiDescription'=>'US federal code for the state, where one applies.',
		);

		$propDefs['country_id'] = array(
			'name'=>'country_id', 'nullable' => true,
			'label'=>KText::_('Country'),
			'type'=>'join',

			'propNameKey'=>'id',
			'propNameDisplay'=>'country_name',
			'defaultlabel'=>KText::_('Select Country'),

			'modelClass'=>'ConfigboxModelCountries',
			'modelMethod'=>'getRecords',

			'joinAdditionalProps'=>array(
				array('propertyName'=>'country_name', 	'selectAliasOverride'=>'country_name'),
			),

			'required'=>1,
			'parent'=>1,
			'filterparents'=>1,
			'addDropdownFilter'=>true,
			'positionList'=>40,
			'canSortBy'=>true,
			'listCellWidth'=>'100px',
			'positionForm'=>600,
			'apiTitle'=>'Country',
			'apiDescription'=>'The country this subdivision belongs to.',
		);

		$propDefs['timezone'] = ConfigboxTimeZoneHelper::getPropertyDefinition(
			'timezone',
			KText::_('TIMEZONE_FIELD_LABEL', 'Time zone'),
			KText::_('TIMEZONE_STATE_HINT', 'The time zone customers with an address in this state see times in, unless they chose one themselves. Leave empty to use the country\'s.'),
			KText::_('TIMEZONE_STATE_AUTOMATIC', 'Same as the country'),
			650,
			'Time zone',
			'IANA time zone name for customers whose address is in this state, unless they chose their own. Empty: the country\'s zone. Filled in for the states of countries with several zones (US, CA, AU, BR, MX, RU) when installed.'
		);

		$propDefs['custom_1'] = array(
			'name'=>'custom_1', 'nullable' => true,
			'label'=>KText::_('Custom Field 1'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>700,
			'apiTitle'=>'Custom field 1',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['custom_2'] = array(
			'name'=>'custom_2', 'nullable' => true,
			'label'=>KText::_('Custom Field 2'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>800,
			'apiTitle'=>'Custom field 2',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['custom_3'] = array(
			'name'=>'custom_3', 'nullable' => true,
			'label'=>KText::_('Custom Field 3'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>900,
			'apiTitle'=>'Custom field 3',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['custom_4'] = array(
			'name'=>'custom_4', 'nullable' => true,
			'label'=>KText::_('Custom Field 4'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1000,
			'apiTitle'=>'Custom field 4',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['ordering'] = array(
			'name'=>'ordering', 'dataType' => 'int',
			'label'=>KText::_('Ordering'),
			'type'=>'ordering',
			'canSortBy'=>true,
			'positionList'=>15,
			'group'=>'country_id',
			'positionForm'=>1100,
		);

		$propDefs['published'] = array(
			'name'=>'published',
			'label'=>KText::_('Active'),
			'type'=>'published',
			'positionList'=>100,
			'listCellWidth'=>'50px',
			'default'=>1,
			'positionForm'=>1200,
		);

		$propDefs['general_end'] = array(
			'name'=>'general_end',
			'type'=>'groupend',
			'positionForm'=>1300,
		);

		$propDefs['tax_start'] = array(
			'name'=>'tax_start',
			'type'=>'groupstart',
			'title'=>KText::_('Tax Override'),
			'toggle'=>true,
			'defaultState'=>'opened',
			'positionForm'=>1400,
		);

		$propDefs['tax_class_rates'] = array(
			'name'=>'tax_class_rates',
			'type'=>'taxclassrates',
			'taxclasstype'=>'state',
			'positionForm'=>1500,
		);

		$propDefs['tax_end'] = array(
			'name'=>'tax_end',
			'type'=>'groupend',
			'positionForm'=>1600,
		);

		return $propDefs;

	}

}