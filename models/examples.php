<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordExample|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordExample[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteExample getDataFromRequest()
 */
class ConfigboxModelExamples extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'example';
	}

	function getTableName() {
		return '#__configbox_examples';
	}

	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name'=>'id',
			'type'=>'id',
			'label'=>KText::_('ID'),
			'canSortBy'=>true,
			// Every property def needs positionForm: KenedoModel::sortProperties() reads it
			// unconditionally, and on PHP 8 the undefined-key warning aborts strict paths
			// like the API export.
			'positionList'=>1,
			'positionForm'=>100,
		);

		$propDefs['title'] = array(
			'name'=>'title',
			'label'=>KText::_('Title'),
			'type'=>'translatable',
			'langType'=>120,
			'required'=>1,
			'canSortBy'=>true,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'adminexamples',
			'positionList'=>300,
			'positionForm'=>1100,
			'apiTitle'=>'Title',
			'apiDescription'=>'Name of the example, shown to customers as a starting point.',
		);

		$propDefs['product_id'] = array(
			'name'=>'product_id',
			'label'=>KText::_('Product'),
			'type'=>'join',

			'modelClass'=>'ConfigboxModelProducts',
			'modelMethod'=>'getFilterSelectData',

			'propNameKey'=>'id',
			'propNameDisplay'=>'title',

			'defaultlabel'=>KText::_('Select Product'),

			'addDropdownFilter'=>true,

			'required'=>1,
			'positionList'=>400,
			'canSortBy'=>true,
			'listCellWidth'=>'200px',
			'positionForm'=>1200,
			'apiTitle'=>'Product',
			'apiDescription'=>'The product this example configuration belongs to.',
		);

		$propDefs['published'] = array(
			'name'=>'published',
			'label'=>KText::_('Active'),
			'default'=>1,
			'type'=>'published',
			'positionList'=>500,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'listCellWidth'=>'60px',
			'positionForm'=>1300,
		);

		$propDefs['display_start'] = array(
			'name'=>'display_start',
			'type'=>'groupstart',
			'title'=>KText::_('Display'),
			'toggle'=>true,
			'defaultState'=>'closed',
			'positionForm'=>1400,
		);

		$propDefs['description'] = array(
			'name'=>'description',
			'label'=>KText::_('Description'),
			'tooltip'=>'Tooltip content',
			'type'=>'translatable',
			'langType'=>121,
			'required'=>0,
			'options'=>'USE_HTMLEDITOR ALLOW_HTML',
			'positionForm'=>1500,
			'apiTitle'=>'Description',
			'apiDescription'=>'Explanatory text shown with the example.',
		);

		$propDefs['display_end'] = array(
			'name'=>'display_end',
			'type'=>'groupend',
			'positionForm'=>1600,
		);

		$propDefs['ordering'] = array(
			'name'=>'ordering',
			'label'=>KText::_('Ordering'),
			'type'=>'ordering',
			'group'=>'product_id',
			'positionList'=>200,
			'canSortBy'=>true,
			'positionForm'=>1700,
		);

		// Fields that sat outside any group get one, so every field of the form lines up with the
		// grouped ones (a loose field and a grouped field are indented differently).
		$propDefs['general_start'] = array(
			'name'=>'general_start',
			'type'=>'groupstart',
			'title'=>KText::_('General'),
			'toggle'=>true,
			'defaultState'=>'opened',
			'positionForm'=>1000,
		);

		$propDefs['general_end'] = array(
			'name'=>'general_end',
			'type'=>'groupend',
			'positionForm'=>1350,
		);

		return $propDefs;

	}

}