<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordShippingMethod|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordShippingMethod[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteShippingMethod getDataFromRequest()
 */
class ConfigboxModelShippingMethods extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'shipping-method';
	}

	/**
	 * @return string Table used for storage
	 */
	function getTableName() {
		return '#__configbox_shipping_methods';
	}

	/**
	 * @return string Name of the table's primary key
	 */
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
			'positionList'=>10,
			'positionForm'=>100,
		);

		$propDefs['title'] = array(
			'name'=>'title',
			'label'=>KText::_('Title'),
			'type'=>'translatable',
			'langType'=>45,
			'required'=>1,
			'positionList'=>30,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'adminshippingmethods',
			'positionForm'=>200,
			'apiTitle'=>'Name',
			'apiDescription'=>'The delivery option as customers read it at checkout.',
		);

		$propDefs['shipper_id'] = array(
			'name'=>'shipper_id', 'nullable' => false,
			'label'=>KText::_('Shipper'),
			'type'=>'join',
			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'defaultlabel'=>KText::_('Select Shipper'),

			'modelClass'=>'ConfigboxModelShippers',
			'modelMethod'=>'getRecords',

			'joinAdditionalProps'=>array(
				array('propertyName'=>'title', 	'selectAliasOverride'=>'shipper_title'),
			),

			'required'=>1,
			'filterparents'=>1,
			'addDropdownFilter'=>true,
			'parent'=>1,
			'positionList'=>40,
			'listCellWidth'=>'120px',
			'positionForm'=>300,
			'apiTitle'=>'Carrier',
			'apiDescription'=>'The carrier providing this option.',
		);

		$propDefs['zone_id'] = array(
			'name'=>'zone_id', 'nullable' => false,
			'label'=>KText::_('Zone'),
			'type'=>'join',

			'propNameKey'=>'id',
			'propNameDisplay'=>'label',
			'defaultlabel'=>KText::_('Select Zone'),

			'modelClass'=>'ConfigboxModelZones',
			'modelMethod'=>'getRecords',

			'joinAdditionalProps'=>array(
				array('propertyName'=>'label', 	'selectAliasOverride'=>'zone_label'),
			),

			'parent'=>1,
			'filterparents'=>1,
			'addDropdownFilter'=>true,
			'required'=>1,
			'positionList'=>50,
			'listCellWidth'=>'120px',
			'positionForm'=>400,
			'apiTitle'=>'Zone',
			'apiDescription'=>'Geographic zone this option is offered in. Others do not see it.',
		);

		$propDefs['minweight'] = array(
			'name'=>'minweight', 'dataType' => 'decimal(20,4) unsigned',
			'label'=>KText::_('Minimum Weight'),
			'type'=>'number',
			'unit'=>CbSettings::getInstance()->get('weightunits'),
			'required'=>1,
			'positionList'=>60,
			'listCellWidth'=>'60px',
			'canSortBy'=>true,
			'positionForm'=>500,
			'apiTitle'=>'Minimum weight',
			'apiDescription'=>'Lightest configuration this option is offered for.',
		);

		$propDefs['maxweight'] = array(
			'name'=>'maxweight', 'dataType' => 'decimal(20,4) unsigned',
			'label'=>KText::_('Maximum Weight'),
			'type'=>'number',
			'unit'=>CbSettings::getInstance()->get('weightunits'),
			'required'=>1,
			'positionList'=>70,
			'listCellWidth'=>'60px',
			'canSortBy'=>true,
			'positionForm'=>600,
			'apiTitle'=>'Maximum weight',
			'apiDescription'=>'Heaviest configuration this option is offered for.',
		);

		$propDefs['deliverytime'] = array(
			'name'=>'deliverytime', 'nullable' => true, 'dataType' => 'int unsigned', 'signed' => false, 'numberType' => 'integer',
			'label'=>KText::_('Delivery Time'),
			'type'=>'number',
			'required'=>0,
			'unit'=>KText::_('Days'),
			'positionForm'=>700,
			'apiTitle'=>'Delivery time',
			'apiDescription'=>'Lead time shown to customers, as free text. Display only.',
		);

		$propDefs['price'] = array(
			'name'=>'price',
			'label'=>KText::_('Price'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'required'=>0,
			'positionList'=>80,
			'listCellWidth'=>'60px',
			'canSortBy'=>true,
			'positionForm'=>800,
			'apiTitle'=>'Price',
			'apiDescription'=>'Charge for this option, before tax.',
		);

		$propDefs['taxclass_id'] = array(
			'name'=>'taxclass_id', 'nullable' => true,
			'label'=>KText::_('Tax Class'),
			'type'=>'join',

			'propNameKey'=>'id',
			'propNameDisplay'=>'title',

			'modelClass'=>'ConfigboxModelTaxClasses',
			'modelMethod'=>'getRecords',

			'tooltip'=>KText::_('Choose a tax class that determines which tax rate will be used. In the order management you can override the tax rate of a tax rate for each country or state. This way you can have different tax rates for one product or service, depending on the delivery country.'),
			'required'=>0,
			'positionForm'=>900,
			'apiTitle'=>'Tax class',
			'apiDescription'=>'Tax class applied to the delivery charge.',
		);

		$propDefs['external_id'] = array(
			'name'=>'external_id', 'dataType' => 'varchar(100)',
			'label'=>KText::_('External ID'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1000,
			'apiTitle'=>'External id',
			'apiDescription'=>'Identifier used by a fulfilment system for this option.',
		);

		$propDefs['published'] = array(
			'name'=>'published',
			'label'=>KText::_('Active'),
			'type'=>'published',
			'default'=>1,
			'positionList'=>100,
			'listCellWidth'=>'60px',
			'canSortBy'=>true,
			'positionForm'=>1100,
		);

		$propDefs['ordering'] = array(
			'name'=>'ordering', 'dataType' => 'int',
			'label'=>KText::_('Ordering'),
			'type'=>'ordering',
			'canSortBy'=>true,
			'positionList'=>20,
			'positionForm'=>1200,
		);

		return $propDefs;

	}
}
