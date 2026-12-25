<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The change log of a product's materials list: who changed which row or group when, with the
 * record before and after. Written by ConfigboxBomChangesHelper from the models' store and delete
 * hooks; read-only everywhere else - a log that can be edited is not a log.
 *
 * @method ConfigboxRecordMaterialsChange|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordMaterialsChange[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 */
class ConfigboxModelBomChanges extends KenedoModel {

	function getEntityName() {
		return 'materials-change';
	}

	function getApiArea() {
		return ConfigboxApiTokenHelper::AREA_MATERIALS;
	}

	function getApiOperations() {
		return array('list', 'read');
	}

	function getTableName() {
		return '#__configbox_bom_changes';
	}

	function getTableKey() {
		return 'id';
	}

	/**
	 * A log: nothing to add, remove or copy by hand.
	 * @return array
	 */
	function getListingTasks() {
		return array();
	}

	function isRecordReadOnly() {
		return true;
	}

	function getDefaultListSort() {
		return array('id', 'DESC');
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name'=>'id',
			'label'=>KText::_('ID'),
			'type'=>'id',
			'default'=>0,
			'positionList'=>10,
			'canSortBy'=>true,
			'positionForm'=>100,
		);

		$propDefs['product_id'] = array(
			'name'=>'product_id',
			'label'=>KText::_('Product'),
			'type'=>'join',
			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'defaultlabel'=>KText::_('Select Product'),
			'joinAdditionalProps'=>array(
				array('propertyName'=>'title', 'selectAliasOverride'=>'product_title'),
			),
			'modelClass'=>'ConfigboxModelProducts',
			'modelMethod'=>'getFilterSelectData',
			'required'=>1,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'positionForm'=>200,
			'invisible'=>true,
			'apiTitle'=>'Product',
			'apiDescription'=>'The product whose materials list changed.',
		);

		$propDefs['revision'] = array(
			'name'=>'revision',
			'label'=>KText::_('Revision'),
			'tooltip'=>KText::_('The list\'s revision after this change. Every frozen order line carries the revision that produced it.'),
			'type'=>'number',
			'numberType'=>'integer',
			'default'=>0,
			'required'=>0,
			'positionList'=>20,
			'canSortBy'=>true,
			'listCellWidth'=>'80px',
			'positionForm'=>300,
			'apiTitle'=>'Revision',
			'apiDescription'=>'The product\'s materials-list revision after this change.',
		);

		$propDefs['changed_at'] = array(
			'name'=>'changed_at',
			'label'=>KText::_('When'),
			'type'=>'datetime',
			'required'=>0,
			'positionList'=>30,
			'canSortBy'=>true,
			'listCellWidth'=>'150px',
			'positionForm'=>400,
			'apiTitle'=>'Changed at',
			'apiDescription'=>'When the change was saved.',
		);

		$propDefs['user_id'] = array(
			'name'=>'user_id', 'nullable' => true,
			'label'=>KText::_('By'),
			'type'=>'number',
			'numberType'=>'integer',
			'required'=>0,
			'positionForm'=>500,
			'apiTitle'=>'User id',
			'apiDescription'=>'The platform user who saved the change, or empty for a change made by the system.',
		);

		$propDefs['record_type'] = array(
			'name'=>'record_type', 'dataType' => 'varchar(30)',
			'label'=>KText::_('What'),
			'type'=>'string',
			'required'=>0,
			'maxLength'=>30,
			'positionList'=>40,
			'listCellWidth'=>'100px',
			'positionForm'=>600,
			'apiTitle'=>'Record type',
			'apiDescription'=>'`row`, `group`, `reference` or `product` (a change to the list\'s status or the product\'s configuration code).',
		);

		$propDefs['record_id'] = array(
			'name'=>'record_id',
			'label'=>KText::_('Record ID'),
			'type'=>'number',
			'numberType'=>'integer',
			'default'=>0,
			'required'=>0,
			'positionList'=>45,
			'listCellWidth'=>'80px',
			'positionForm'=>700,
			'apiTitle'=>'Record id',
			'apiDescription'=>'The changed record\'s id. Still recorded after the record is gone.',
		);

		$propDefs['action'] = array(
			'name'=>'action', 'dataType' => 'varchar(10)',
			'label'=>KText::_('Action'),
			'type'=>'string',
			'required'=>0,
			'maxLength'=>10,
			'positionList'=>50,
			'listCellWidth'=>'80px',
			'positionForm'=>800,
			'apiTitle'=>'Action',
			'apiDescription'=>'`create`, `update` or `delete`.',
		);

		$propDefs['summary'] = array(
			'name'=>'summary', 'dataType' => 'varchar(500)',
			'label'=>KText::_('BOM_CHANGE_SUMMARY', 'Change'),
			'type'=>'string',
			'required'=>0,
			'maxLength'=>500,
			'positionList'=>60,
			'positionForm'=>900,
			'apiTitle'=>'Summary',
			'apiDescription'=>'One line saying what changed, in the admin\'s words.',
		);

		// `before` and `after` are engine-owned JSON without a property definition; the API
		// reads them through the dedicated history endpoint, not the entity read.

		return $propDefs;

	}

}
