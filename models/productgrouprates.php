<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxModelProductGroupRates — what sales partners of ONE customer group earn on ONE product,
 * where that differs from the product's own percentages.
 *
 * The customer group is the sales partner's (`cbx_company.customer_group_id` - the group that gives a
 * partner its prices), not the group of the customer it sells to. Ranks between a partner's own row
 * for the product and the product's percentages - see Commerce2CommissionService::resolveRates().
 * Either percentage may be left empty: the row then only overrides the other one.
 *
 * @see Commerce2CommissionService
 *
 * @method ConfigboxRecordProductGroupRate|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordProductGroupRate[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteProductGroupRate getDataFromRequest()
 */
class ConfigboxModelProductGroupRates extends KenedoModel {

	function getEntityName() {
		return 'product-group-rate';
	}

	function getApiArea() {
		return ConfigboxApiTokenHelper::AREA_CUSTOMERS;
	}

	function getTableName() {
		return '#__cbx_product_group_rate';
	}

	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name' => 'id', 'type' => 'id', 'default' => 0, 'label' => KText::_('ID'),
			'positionList' => 10, 'positionForm' => 100,
		);

		$propDefs['product_id'] = array(
			'name' => 'product_id',
			'label' => KText::_('Product'),
			'type' => 'join',
			'propNameKey' => 'id',
			'propNameDisplay' => 'title',
			'modelClass' => 'ConfigboxModelProducts',
			'modelMethod' => 'getRecords',
			'defaultlabel' => KText::_('COMMERCE2_PARTNER_SELECT_PRODUCT', 'Select a product'),
			'required' => 1,
			'invisible' => true,
			'positionForm' => 200,
			'apiTitle' => 'Product',
			'apiDescription' => 'The product these percentages are for.',
		);

		$propDefs['group_id'] = array(
			'name' => 'group_id',
			'label' => KText::_('Customer Group'),
			'tooltip' => KText::_('COMMERCE2_GROUP_RATE_TOOLTIP_GROUP', 'Sales partners whose company is in this customer group earn the percentages below on this product. A company\'s customer group is set on its record, under Prices and conditions.'),
			'type' => 'join',
			'propNameKey' => 'id',
			'propNameDisplay' => 'title',
			'modelClass' => 'ConfigboxModelCustomerGroups',
			'modelMethod' => 'getRecords',
			'defaultlabel' => KText::_('COMMERCE2_GROUP_RATE_SELECT_GROUP', 'Select a customer group'),
			'required' => 1,
			'positionList' => 20,
			'makeEditLink' => true,
			'component' => 'com_configbox',
			'controller' => 'productgrouprates',
			'positionForm' => 300,
			'apiTitle' => 'Customer group',
			'apiDescription' => 'The customer group these percentages are for - the group of the sales partner\'s company, not of the customer it sells to. One row per product and group.',
		);

		$propDefs['commission_percent'] = array(
			'name' => 'commission_percent', 'nullable' => true, 'dataType' => 'decimal(5,2)',
			'label' => KText::_('COMMERCE2_PARTNER_LABEL_COMMISSION', 'Commission'),
			'tooltip' => KText::_('COMMERCE2_GROUP_RATE_TOOLTIP_COMMISSION', 'What sales partners of this customer group earn on this product, as a share of its net value. Leave empty to keep the product\'s commission.'),
			'type' => 'number', 'numberType' => 'percent', 'default' => null, 'required' => 0,
			'positionList' => 30,
			'positionForm' => 400,
			'apiTitle' => 'Commission',
			'apiDescription' => 'The commission sales partners of this customer group earn on this product, as a percentage. Empty = no override.',
		);

		$propDefs['overage_percent'] = array(
			'name' => 'overage_percent', 'nullable' => true, 'dataType' => 'decimal(5,2)',
			'label' => KText::_('COMMERCE2_PARTNER_LABEL_OVERAGE', 'Share of the overage'),
			'tooltip' => KText::_('COMMERCE2_GROUP_RATE_TOOLTIP_OVERAGE', 'The share sales partners of this customer group keep of what they sell this product for above your price. Leave empty to keep the product\'s share.'),
			'type' => 'number', 'numberType' => 'percent', 'default' => null, 'required' => 0,
			'positionList' => 40,
			'positionForm' => 500,
			'apiTitle' => 'Overage share',
			'apiDescription' => 'The share of the overage sales partners of this customer group keep on this product, as a percentage. Empty = no override.',
		);

		$propDefs['created_at'] = array(
			'name' => 'created_at', 'nullable' => true, 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
			'apiTitle' => 'Created at', 'apiDescription' => 'When the record was created (UTC).',
		);

		$propDefs['updated_at'] = array(
			'name' => 'updated_at', 'nullable' => true, 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
			'apiTitle' => 'Updated at', 'apiDescription' => 'When the record was last changed (UTC).',
		);

		// While empty, the level below applies - the form says which (ConfigboxInheritedValues::partnerRate()).
		foreach (array('commission_percent' => 'commission', 'overage_percent' => 'overage') as $name => $rate) {
			$propDefs[$name]['inheritedValue'] = array('ConfigboxInheritedValues', 'partnerRate');
			$propDefs[$name]['inheritLevel'] = 'product_group';
			$propDefs[$name]['inheritRate'] = $rate;
		}

		return $propDefs;
	}

	function getListingTasks() {
		return array(
			array('title' => KText::_('Add'), 'task' => 'add', 'primary' => true),
			array('title' => KText::_('Remove'), 'task' => 'remove'),
		);
	}

	function prepareForStorage($data) {

		ConfigboxCommerceHelper::stampTimestamps($data);

		foreach (array('commission_percent', 'overage_percent') as $field) {
			if (isset($data->$field) && trim((string) $data->$field) === '') {
				$data->$field = null;
			}
		}

		return parent::prepareForStorage($data);
	}

	function validateData($data, $context = '') {

		if (parent::validateData($data, $context) == false) {
			return false;
		}

		if (!empty($data->product_id) && !empty($data->group_id)) {

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery(
				"SELECT `id` FROM `#__cbx_product_group_rate` WHERE `product_id` = :product AND `group_id` = :group AND `id` != :id",
				array('product' => (int) $data->product_id, 'group' => (int) $data->group_id, 'id' => (int) (isset($data->id) ? $data->id : 0))
			);

			if ($db->loadResult()) {
				throw new KenedoValidationException(KText::_('COMMERCE2_GROUP_RATE_DUPLICATE', 'This product already has percentages for that customer group. Change that row instead.'));
			}

		}

		return true;
	}

}
