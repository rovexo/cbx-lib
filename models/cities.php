<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordCity|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordCity[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteCity getDataFromRequest()
 */
class ConfigboxModelCities extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'city';
	}

	function getTableName() {
		return '#__configbox_cities';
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
			'positionForm'=>10,
		);

		$propDefs['id'] = array(
			'name'=>'id',
			'type'=>'id',
			'default'=>0,
			'label'=>KText::_('ID'),
			'positionList'=>10,
			'positionForm'=>20,
		);

		$propDefs['city_name'] = array(
			'name'=>'city_name',
			'label'=>KText::_('Name'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>20,
			'makeEditLink'=>true,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'addSearchBox'=>true,
			'component'=>'com_configbox',
			'controller'=>'admincities',
			'positionForm'=>30,
			'apiTitle'=>'Name',
			'apiDescription'=>'The city or town name.',
		);

		$propDefs['county_id'] = array(
			'name'=>'county_id', 'nullable' => false,
			'label'=>KText::_('County'),
			'type'=>'join',

			'propNameKey'=>'id',
			'propNameDisplay'=>'county_name',
			'defaultlabel'=>KText::_('Select County'),

			'modelClass'=>'ConfigboxModelCounties',
			'modelMethod'=>'getRecords',

			'joinAdditionalProps'=>array(
				array(
					'propertyName'=>'county_name',
					'selectAliasOverride'=>'county_name',
					),
			),

			// The items grouped here are COUNTY records, and a county reaches its country through its
			// state - so the key is the joined one the record actually carries. Plain 'country_name'
			// is what a STATE record has (see counties.php, where the grouped items are states); on a
			// county it is simply absent, and join.php::groupItems() read it blind.
			'groupby'=>'joinedby_state_id_to_states_country_name',

			'required'=>1,
			'parent'=>1,
			'filterparents'=>1,
			'addDropdownFilter'=>true,
			'positionList'=>40,
			'canSortBy'=>true,
			'positionForm'=>40,
			'apiTitle'=>'County',
			'apiDescription'=>'The county this city belongs to.',
		);

		$propDefs['published'] = array(
			'name'=>'published',
			'label'=>KText::_('Active'),
			'type'=>'published',
			'positionList'=>100,
			'listCellWidth'=>'50px',
			'default'=>1,
			'positionForm'=>50,
		);

		$propDefs['general_end'] = array(
			'name'=>'general_end',
			'type'=>'groupend',
			'positionForm'=>60,
		);

		$propDefs['custom_start'] = array(
			'name'=>'custom_start',
			'type'=>'groupstart',
			'title'=>KText::_('Custom Fields'),
			'toggle'=>true,
			'defaultState'=>'closed',
			'positionForm'=>70,
		);

		$propDefs['custom_1'] = array(
			'name'=>'custom_1', 'dataType' => 'text',
			'label'=>KText::_('Custom Field 1'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>80,
			'apiTitle'=>'Custom field 1',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['custom_2'] = array(
			'name'=>'custom_2', 'dataType' => 'text',
			'label'=>KText::_('Custom Field 2'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>90,
			'apiTitle'=>'Custom field 2',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['custom_3'] = array(
			'name'=>'custom_3', 'dataType' => 'text',
			'label'=>KText::_('Custom Field 3'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>100,
			'apiTitle'=>'Custom field 3',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['custom_4'] = array(
			'name'=>'custom_4', 'dataType' => 'text',
			'label'=>KText::_('Custom Field 4'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>110,
			'apiTitle'=>'Custom field 4',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['ordering'] = array(
			'name'=>'ordering',
			'label'=>KText::_('Ordering'),
			'type'=>'ordering',
			'canSortBy'=>true,
			'positionList'=>15,
			'group'=>'county_id',
			'positionForm'=>120,
		);

		$propDefs['custom_end'] = array(
			'name'=>'custom_end',
			'type'=>'groupend',
			'positionForm'=>130,
		);

		$propDefs['tax_start'] = array(
			'name'=>'tax_start',
			'type'=>'groupstart',
			'title'=>KText::_('City Tax'),
			'notes'=>KText::_('TAX_RULE_MOST_SPECIFIC_NOTE', 'The most specific place wins: a city rate replaces the county, state and country rate for addresses in that city; it is not added. For US sales tax, enter the combined rate (state + county + city) on the most specific place.'),
			'showNotes'=>true,
			'toggle'=>true,
			'defaultState'=>'opened',
			'positionForm'=>140,
		);

		$propDefs['tax_class_rates'] = array(
			'name'=>'tax_class_rates',
			'type'=>'taxclassrates',
			'taxclasstype'=>'city',
			'label'=>KText::_('TAX_RATES_PER_CLASS_LABEL', 'Tax rate per tax class'),
			'tooltip'=>KText::_('TAX_RATE_TOOLTIP_CITY', 'Used for addresses in this city instead of the county, state and country rate. Enter the full rate that applies here.'),
			'apiTitle'=>'Tax rates',
			'apiDescription'=>'This city\'s own rate per tax class, in percent - 0 means no tax is charged there, an empty value that the place has no rate of its own (sent as `tax_rate_tcr_<taxClassId>`, with a tax code as `tax_code_tcr_<taxClassId>`). It replaces the county\'s, state\'s, country\'s and the class\'s default rate for addresses in this city: the most specific place wins, rates are never added - enter the combined rate.',
			'positionForm'=>150,
		);

		$propDefs['tax_end'] = array(
			'name'=>'tax_end',
			'type'=>'groupend',
			'positionForm'=>160,
		);

		return $propDefs;

	}

	/**
	 * Open quotes follow a tax rate that changes here (ConfigboxQuoteTaxRates).
	 * @inheritDoc
	 */
	function store($data) {
		return ConfigboxQuoteTaxRates::follow(function() use ($data) {
			return parent::store($data);
		});
	}

	/**
	 * @inheritDoc
	 */
	function delete($ids) {
		return ConfigboxQuoteTaxRates::follow(function() use ($ids) {
			return parent::delete($ids);
		});
	}

}
