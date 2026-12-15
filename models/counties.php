<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordCounty|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordCounty[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteCounty getDataFromRequest()
 */
class ConfigboxModelCounties extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'county';
	}

	function getTableName() {
		return '#__configbox_counties';
	}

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

		$propDefs['county_name'] = array(
			'name'=>'county_name',
			'label'=>KText::_('Name'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>20,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'addSearchBox'=>true,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'admincounties',
			'positionForm'=>300,
			'apiTitle'=>'Name',
			'apiDescription'=>'The county or district name.',
		);

		$propDefs['state_id'] = array(
			'name'=>'state_id', 'nullable' => false,
			'label'=>KText::_('State'),
			'type'=>'join',

			'propNameKey'=>'id',
			'propNameDisplay'=>'name',
			'defaultlabel'=>KText::_('Select State'),

			'modelClass'=>'ConfigboxModelStates',
			'modelMethod'=>'getRecords',

			'joinAdditionalProps'=>array(
				array(
					'propertyName'=>'name',
					'selectAliasOverride'=>'name',
					),
			),

			'groupby'=>'country_name',

			'required'=>1,
			'parent'=>1,
			'filterparents'=>1,
			'addDropdownFilter'=>true,
			'positionList'=>40,
			'canSortBy'=>true,
			'listCellWidth'=>'100px',
			'positionForm'=>400,
			'apiTitle'=>'State',
			'apiDescription'=>'The state this county belongs to.',
		);


		$propDefs['published'] = array(
			'name'=>'published',
			'label'=>KText::_('Active'),
			'type'=>'published',
			'positionList'=>100,
			'listCellWidth'=>'50px',
			'default'=>1,
			'positionForm'=>500,
		);

		$propDefs['general_end'] = array(
			'name'=>'general_end',
			'type'=>'groupend',
			'positionForm'=>600,
		);

		$propDefs['custom_start'] = array(
			'name'=>'custom_start',
			'type'=>'groupstart',
			'title'=>KText::_('Custom Fields'),
			'toggle'=>true,
			'defaultState'=>'closed',
			'positionForm'=>700,
		);

		$propDefs['custom_1'] = array(
			'name'=>'custom_1', 'dataType' => 'text',
			'label'=>KText::_('Custom Field 1'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>800,
			'apiTitle'=>'Custom field 1',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['custom_2'] = array(
			'name'=>'custom_2', 'dataType' => 'text',
			'label'=>KText::_('Custom Field 2'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>900,
			'apiTitle'=>'Custom field 2',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['custom_3'] = array(
			'name'=>'custom_3', 'dataType' => 'text',
			'label'=>KText::_('Custom Field 3'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1000,
			'apiTitle'=>'Custom field 3',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['custom_4'] = array(
			'name'=>'custom_4', 'dataType' => 'text',
			'label'=>KText::_('Custom Field 4'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1100,
			'apiTitle'=>'Custom field 4',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['ordering'] = array(
			'name'=>'ordering',
			'label'=>KText::_('Ordering'),
			'type'=>'ordering',
			'canSortBy'=>true,
			'positionList'=>15,
			'group'=>'state_id',
			'positionForm'=>1200,
		);

		$propDefs['custom_end'] = array(
			'name'=>'custom_end',
			'type'=>'groupend',
			'positionForm'=>1300,
		);

		$propDefs['tax_start'] = array(
			'name'=>'tax_start',
			'type'=>'groupstart',
			'title'=>KText::_('County Tax'),
			'toggle'=>true,
			'defaultState'=>'opened',
			'positionForm'=>1400,
		);

		$propDefs['tax_class_rates'] = array(
			'name'=>'tax_class_rates',
			'type'=>'taxclassrates',
			'taxclasstype'=>'county',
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