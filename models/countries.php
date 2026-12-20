<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordCountry|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordCountry[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteCountry getDataFromRequest()
 */
class ConfigboxModelCountries extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'country';
	}

	function getTableName() {
		return '#__configbox_countries';
	}

	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name'=>'id',
			'type'=>'id',
			'default'=>0,
			'label'=>KText::_('ID'),
			'positionForm'=>100,
		);

		$propDefs['general_start'] = array(
			'name'=>'general_start',
			'type'=>'groupstart',
			'title'=>KText::_('Country Edit General'),
			'toggle'=>true,
			'defaultState'=>'opened',
			'positionForm'=>200,
		);

		$propDefs['country_name'] = array(
			'name'=>'country_name', 'nullable' => false, 'dataType' => 'varchar(64)',
			'label'=>KText::_('Country Name'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>1,
			'addDropdownFilter'=>true,
			'addSearchBox'=>true,
			'canSortBy'=>true,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'admincountries',
			'positionForm'=>300,
			'apiTitle'=>'Name',
			'apiDescription'=>'The country\'s name as shown to customers.',
		);

		$propDefs['zones'] = array(
			'name'=>'zones',
			'label'=>KText::_('Zones'),
			'apiDescription'=>'The zones this country belongs to, as `zone` ids.',
			'type'=>'multiselect',
			'required'=>0,

			'modelClass'=>'ConfigboxModelZones',
			'modelMethod'=>'getRecords',

			'xrefTable'=>'#__configbox_xref_country_zone',
			'fkOwn'=>'country_id',
			'fkOther'=>'zone_id',

			'keyOwn'=>'id',

			'tableOther'=>'#__configbox_zones',
			'keyOther'=>'id',
			'displayColumnOther'=>'label',

			'asCheckboxes' => true,
			'addDropdownFilter'=>true,
			'positionForm'=>400,
		);

		$propDefs['country_3_code'] = array(
			'name'=>'country_3_code', 'nullable' => false,
			'label'=>KText::_('Country 3 Code'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>2,
			'listCellWidth'=>'30px',
			'canSortBy'=>true,
			'positionForm'=>500,
			'apiTitle'=>'ISO alpha-3',
			'apiDescription'=>'ISO 3166-1 alpha-3 code, e.g. `DEU`.',
		);

		$propDefs['country_2_code'] = array(
			'name'=>'country_2_code', 'nullable' => false, 'dataType' => 'varchar(2)',
			'label'=>KText::_('Country 2 Code'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>3,
			'listCellWidth'=>'30px',
			'canSortBy'=>true,
			'positionForm'=>600,
			'apiTitle'=>'ISO alpha-2',
			'apiDescription'=>'ISO 3166-1 alpha-2 code, e.g. `DE`. What addresses store.',
		);

		$propDefs['timezone'] = ConfigboxTimeZoneHelper::getPropertyDefinition(
			'timezone',
			KText::_('TIMEZONE_FIELD_LABEL', 'Time zone'),
			KText::_('TIMEZONE_COUNTRY_HINT', 'The time zone customers with an address in this country see times in, unless they chose one themselves or their state has its own. Leave empty and a country with only one time zone uses that one.'),
			KText::_('TIMEZONE_COUNTRY_AUTOMATIC', 'Automatic (the country\'s only time zone)'),
			650,
			'Time zone',
			'IANA time zone name for customers whose address is in this country (unless their state has one, or they chose their own). Empty: the country\'s only zone, if it has exactly one.'
		);

		$propDefs['vat_free'] = array(
			'name'=>'vat_free',
			'label'=>KText::_('VAT free'),
			'type'=>'boolean',
			'tooltip'=>KText::_('Send VAT free to this country.'),
			'default'=>0,
			'positionList'=>4,
			'canSortBy'=>true,
			'positionForm'=>700,
			'apiTitle'=>'VAT free',
			'apiDescription'=>'Whether sales to this country are exempt from VAT.',
		);

		$propDefs['in_eu_vat_area'] = array(
			'name'=>'in_eu_vat_area',
			'label'=>KText::_('LABEL_COUNTRIES_IN_VAT_AREA'),
			'tooltip'=>KText::_('TOOLTIP_COUNTRIES_IN_VAT_AREA'),
			'type'=>'boolean',
			'default'=>0,
			'positionList'=>4,
			'canSortBy'=>true,
			'positionForm'=>700,
			'apiTitle'=>'In EU VAT area',
			'apiDescription'=>'Whether the country is inside the EU VAT area. Drives reverse-charge determination, which is why it does not simply follow EU membership - some territories differ.',
		);

		$propDefs['published'] = array(
			'name'=>'published',
			'label'=>KText::_('Active'),
			'type'=>'published',
			'default'=>1,
			'positionList'=>7,
			'canSortBy'=>true,
			'listCellWidth'=>'50px',
			'positionForm'=>900,
		);

		$propDefs['general_end'] = array(
			'name'=>'general_end',
			'type'=>'groupend',
			'positionForm'=>1000,
		);

		$propDefs['tax_start'] = array(
			'name'=>'tax_start',
			'type'=>'groupstart',
			'title'=>KText::_('Tax Override'),
			'notes'=>KText::_('TAX_RULE_MOST_SPECIFIC_NOTE', 'The most specific place wins: a city rate replaces the county, state and country rate for addresses in that city; it is not added. For US sales tax, enter the combined rate (state + county + city) on the most specific place.'),
			'showNotes'=>true,
			'toggle'=>true,
			'defaultState'=>'opened',
			'positionForm'=>1100,
		);

		$propDefs['tax_class_rates'] = array(
			'name'=>'tax_class_rates',
			'type'=>'taxclassrates',
			'taxclasstype'=>'country',
			'label'=>KText::_('TAX_RATES_PER_CLASS_LABEL', 'Tax rate per tax class'),
			'tooltip'=>KText::_('TAX_RATE_TOOLTIP_COUNTRY', 'Used for addresses in this country instead of the tax class\'s default rate, unless their state, county or city has a rate of its own. Enter the full rate that applies here.'),
			'apiTitle'=>'Tax rates',
			'apiDescription'=>'This country\'s own rate per tax class, in percent - 0 means no tax is charged there, an empty value that the place has no rate of its own (sent as `tax_rate_tcr_<taxClassId>`, with a tax code as `tax_code_tcr_<taxClassId>`). It replaces the class\'s default rate for addresses in this country unless their state, county or city has a rate of its own: the most specific place wins, rates are never added.',
			'positionForm'=>1200,
		);

		$propDefs['tax_end'] = array(
			'name'=>'tax_end',
			'type'=>'groupend',
			'positionForm'=>1300,
		);

		$propDefs['custom_start'] = array(
			'name'=>'custom_start',
			'type'=>'groupstart',
			'title'=>KText::_('Custom Fields'),
			'toggle'=>true,
			'defaultState'=>'closed',
			'positionForm'=>1400,
		);

		$propDefs['custom_1'] = array(
			'name'=>'custom_1', 'dataType' => 'text',
			'label'=>KText::_('Custom Field 1'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1500,
			'apiTitle'=>'Custom field 1',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['custom_2'] = array(
			'name'=>'custom_2', 'dataType' => 'text',
			'label'=>KText::_('Custom Field 2'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1600,
			'apiTitle'=>'Custom field 2',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['custom_3'] = array(
			'name'=>'custom_3', 'dataType' => 'text',
			'label'=>KText::_('Custom Field 3'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1700,
			'apiTitle'=>'Custom field 3',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['custom_4'] = array(
			'name'=>'custom_4', 'dataType' => 'text',
			'label'=>KText::_('Custom Field 4'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1800,
			'apiTitle'=>'Custom field 4',
			'apiDescription'=>'Free-text slot for integrations. Not interpreted by ConfigBox.',
		);

		$propDefs['custom_translatable_1'] = array(
			'name'=>'custom_translatable_1',
			'label'=>KText::_('Custom Translatable 1'),
			'type'=>'translatable',
			'langType'=>42,
			'required'=>0,
			'positionForm'=>1900,
			'apiTitle'=>'Custom translatable field 1',
			'apiDescription'=>'Free-text slot carrying one value per active language.',
		);

		$propDefs['custom_translatable_2'] = array(
			'name'=>'custom_translatable_2',
			'label'=>KText::_('Custom Translatable 2'),
			'type'=>'translatable',
			'langType'=>43,
			'required'=>0,
			'positionForm'=>2000,
			'apiTitle'=>'Custom translatable field 2',
			'apiDescription'=>'Free-text slot carrying one value per active language.',
		);

		$propDefs['custom_end'] = array(
			'name'=>'custom_end',
			'type'=>'groupend',
			'positionForm'=>2100,
		);

		$propDefs['ordering'] = array(
			'name'=>'ordering', 'dataType' => 'int',
			'label'=>KText::_('Ordering'),
			'type'=>'ordering',
			'canSortBy'=>true,
			'positionList'=>6,
			'listCellWidth'=>'70px',
			'disableSortable'=>true,
			'positionForm'=>2200,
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
