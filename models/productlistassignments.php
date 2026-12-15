<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordProductListAssignment|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordProductListAssignment[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteProductListAssignment getDataFromRequest()
 */
class ConfigboxModelProductListAssignments extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'product-list-assignment';
	}

	/**
	 * This model was renamed from ConfigboxModelAdminproductlistingassignments ("product listing" became "product list") before it
	 * lost the admin prefix. parent:: covers the prefix; this adds the site's
	 * model_property_customization/adminproductlistingassignments.php from before the first rename.
	 * @see KenedoModel::getCustomPropertyDefinitions
	 */
	function getLegacyCustomizationAliases() {
		return array_merge(parent::getLegacyCustomizationAliases(), array('adminproductlistingassignments'));
	}

	function getTableName() {
		return '#__configbox_xref_list_product';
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
			'positionList'=>1,
			'positionForm'=>100,
		);

		$propDefs['product_id'] = array(
			'name'=>'product_id', 'nullable' => false,
			'label'=>KText::_('Product'),
			'defaultlabel'=>KText::_('New Product'),
			'type'=>'join',
			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'modelClass'=>'ConfigboxModelProducts',
			'modelMethod'=>'getFilterSelectData',

			'required'=>1,
			'positionList'=>50,

			'addDropdownFilter'=>true,
			'invisible'=>false,

			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'adminproducts',
			'positionForm'=>300,
			'apiTitle'=>'Product',
			'apiDescription'=>'The product being placed on the list.',
		);

		$propDefs['list_id'] = array(
			'name'=>'list_id', 'nullable' => false,
			'label'=>KText::_('List'),
			'defaultlabel'=>KText::_('New List'),
			'type'=>'join',
			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'modelClass'=>'ConfigboxModelLists',
			'modelMethod'=>'getRecords',

			'required'=>1,
			'positionList'=>0,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'invisible'=>false,
			'listCellWidth'=>'150px',
			'positionForm'=>400,

			'apiTitle'=>'Product list',
			'apiDescription'=>'The list the product appears on.',
		);

		$propDefs['ordering'] = array(
			'name'=>'ordering', 'dataType' => 'int',
			'label'=>KText::_('Ordering'),
			'type'=>'ordering',
			'group'=>'list_id',
			'canSortBy'=>true,
			'positionList'=>15,
			'positionForm'=>500,
		);

		return $propDefs;

	}
}
