<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordProductDetailPane|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordProductDetailPane[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteProductDetailPane getDataFromRequest()
 */
class ConfigboxModelProductDetailPanes extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'product-detail-pane';
	}

	function getTableName() {
		return '#__configbox_product_detail_panes';
	}

	function getTableKey() {
		return 'id';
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
				array('propertyName'=>'published', 	'selectAliasOverride'=>'product_published'),
				array('propertyName'=>'title', 		'selectAliasOverride'=>'product_title'),
			),

			'modelClass'=>'ConfigboxModelProducts',
			'modelMethod'=>'getFilterSelectData',

			'required'=>1,
			'positionList'=>20,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'listCellWidth'=>'200px',
			'positionForm'=>300,
			'invisible'=>true,
			'apiTitle'=>'Product',
			'apiDescription'=>'The product whose detail page this pane appears on.',
		);

		$propDefs['heading'] = array(
			'name'=>'heading',
			'label'=>KText::_('Heading'),
			'type'=>'translatable',
			'langType'=>93,
			'required'=>1,
			'canSortBy'=>true,
			'addSearchBox'=>true,
			'positionList'=>20,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'adminproductdetailpanes',
			'positionForm'=>400,
			'apiTitle'=>'Heading',
			'apiDescription'=>'The pane\'s title, shown as its tab or accordion label.',
		);

		$propDefs['heading_icon_filename'] = array(
			'name'=>'heading_icon_filename',
			'label'=>KText::_('Heading Icon'),
			'tooltip'=>KText::_('The symbol is decorative and will be displayed next to the heading.'),
			'type'=>'image',
			'appendSerial'=>1,
			'allowedExtensions'=>array('jpg','jpeg','gif','tif','bmp','png'),
			'allowedMimeTypes'=>array('image/pjpeg','image/jpg','image/jpeg','image/gif','image/tif','image/bmp','image/png','image/x-png'),
			'maxFileSizeKb'=>'1000',
			'dirBase'=>KenedoPlatform::p()->getDirDataStore().'/public/product_detail_pane_icons',
			'urlBase'=>KenedoPlatform::p()->getUrlDataStore().'/public/product_detail_pane_icons',
			'required'=>0,
			'options'=>'FILENAME_TO_RECORD_ID',
			'positionForm'=>500,
		);

		$propDefs['css_classes'] = array(
			'name'=>'css_classes',
			'label'=>KText::_('CSS Classes'),
			'tooltip'=>KText::_('CSS classes enable a web developer to set specific styling for individual headings and content panes. The CSS classes entered here will be set for the heading and content wrapper.'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>600,
			'apiTitle'=>'CSS classes',
			'apiDescription'=>'Space-separated classes added to the pane\'s wrapper element. Presentation only.',
		);

		$propDefs['content'] = array(
			'name'=>'content',
			'label'=>KText::_('Content'),
			'type'=>'translatable',
			'langType'=>94,
			'required'=>0,
			'options'=>'USE_HTMLEDITOR ALLOW_HTML',
			'positionForm'=>700,
			'apiTitle'=>'Content',
			'apiDescription'=>'Rich text shown in the pane. Accepts HTML.',
		);

		$propDefs['ordering'] = array(
			'name'=>'ordering', 'dataType' => 'int',
			'label'=>KText::_('Ordering'),
			'type'=>'ordering',
			'group'=>'product_id',
			'canSortBy'=>true,
			'positionList'=>15,
			'positionForm'=>1000,
		);

		return $propDefs;

	}
}