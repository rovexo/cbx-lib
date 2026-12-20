<?php
defined('CB_VALID_ENTRY') or die();

/**
 * SAMPLE ANNOTATION - pending a decision on whether the generator maintains these for every model.
 *
 * These two lines are what make an IDE resolve a record's fields: KenedoModel::getRecord() is
 * declared as returning a plain object, and .phpstorm.meta.php cannot override a return type based
 * on the receiver, so the concrete type has to be stated on the model itself.
 *
  * @method ConfigboxRecordTaxClass|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordTaxClass[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteTaxClass getDataFromRequest()
 */
class ConfigboxModelTaxClasses extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'tax-class';
	}

	/**
	 * @return string Table used for storage
	 */
	function getTableName() {
		return '#__configbox_tax_classes';
	}

	/**
	 * @return string Name of the table's primary key
	 */
	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array (
			'name'=>'id',
			'label'=>KText::_('ID'),
			'type'=>'id',
			'default'=>0,
			'positionList'=>10,
			'canSortBy'=>true,
			'positionForm'=>100,
		);

		$propDefs['title'] = array (
			'name'=>'title',
			'label'=>KText::_('Name'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>20,
			'canSortBy'=>true,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'admintaxclasses',
			'positionForm'=>200,
			'apiTitle'=>'Name',
			'apiDescription'=>'Identifies the tax class where products and methods select one.',
		);

		$propDefs['default_tax_rate'] = array (
			'name'=>'default_tax_rate', 'dataType' => 'decimal(4,2) unsigned',
			'label'=>KText::_('Default Tax'),
			'tooltip'=>KText::_('TAX_CLASS_DEFAULT_RATE_TOOLTIP', 'Used where the address\'s country, state, county or city has no rate of its own for this class. The most specific place with a rate wins; rates are not added.'),
			'type'=>'number',
			'required'=>1,
			'unit'=>'%',
			'positionList'=>30,
			'canSortBy'=>true,
			'listCellWidth'=>'120px',
			'positionForm'=>300,
			'apiTitle'=>'Default rate',
			'apiDescription'=>'The class\'s rate in percent, for addresses whose country, state, county and city have no rate of their own for it. The most specific place with a rate wins; rates are never added.',
		);

		$propDefs['id_external'] = array (
			'name'=>'id_external',
			'label'=>KText::_('External ID'),
			'tooltip'=>KText::_('The tax class ID of your third party order management system. Leave empty if you use ConfigBox Order Management.'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>400,
			'apiTitle'=>'External id',
			'apiDescription'=>'Identifier used by an external tax or accounting system for this class.',
		);

		return $propDefs;

	}

	function getTaxClasses() {
		$db = KenedoPlatform::getDb();
		$query = "SELECT * FROM `#__configbox_tax_classes`";
		$db->setQuery($query);
		return $db->loadObjectList();
	}

	function getRecordUsageInfo() {

		$usage = array(
			'com_configbox'=> array(

				'ConfigboxModelProducts'=> array(
					array(
						'titleField'=>'title',
						'fkField'=>'taxclass_id',
						'controller'=>'adminproducts',
						'name'=>KText::_('Product Base Price'),
					),
					array(
						'titleField'=>'title',
						'fkField'=>'taxclass_recurring_id',
						'controller'=>'adminproducts',
						'name'=>KText::_('Product Base Price Recurring'),
					),
				),

				'ConfigboxModelPaymentMethods'=> array(
					array(
						'titleField'=>'title',
						'fkField'=>'taxclass_id',
						'controller'=>'adminpaymentmethods',
						'name'=>KText::_('Payment Method Price'),
					),
				),

				'ConfigboxModelShippingMethods'=> array(
					array(
						'titleField'=>'title',
						'fkField'=>'taxclass_id',
						'controller'=>'adminshippingmethods',
						'name'=>KText::_('Delivery Method Price'),
					),
				),
			),
		);

		return $usage;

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
