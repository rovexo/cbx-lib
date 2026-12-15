<?php
defined('CB_VALID_ENTRY') or die();

/**
 * One part of a kit, with how many of it one kit holds.
 *
 * @method ConfigboxRecordMaterialsKitItem|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordMaterialsKitItem[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteMaterialsKitItem getDataFromRequest()
 */
class ConfigboxModelBomKitItems extends KenedoModel {

	function getEntityName() {
		return 'materials-kit-item';
	}

	function getApiArea() {
		return ConfigboxApiTokenHelper::AREA_MATERIALS;
	}

	function getTableName() {
		return '#__configbox_bom_kit_items';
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

		$propDefs['kit_id'] = array(
			'name'=>'kit_id',
			'label'=>KText::_('Kit'),
			'type'=>'join',
			'propNameKey'=>'id',
			'propNameDisplay'=>'name',
			'defaultlabel'=>KText::_('Select a kit'),
			'joinAdditionalProps'=>array(
				array('propertyName'=>'name', 'selectAliasOverride'=>'kit_name'),
			),
			'modelClass'=>'ConfigboxModelBomKits',
			'modelMethod'=>'getRecords',
			'required'=>1,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'positionForm'=>200,
			'invisible'=>true,
			'apiTitle'=>'Kit',
			'apiDescription'=>'The kit this part belongs to.',
		);

		$propDefs['part_id'] = array(
			'name'=>'part_id',
			'label'=>KText::_('Part'),
			'type'=>'join',
			'propNameKey'=>'id',
			'propNameDisplay'=>'part_number',
			'defaultlabel'=>KText::_('Select a part'),
			'joinAdditionalProps'=>array(
				array('propertyName'=>'part_number', 'selectAliasOverride'=>'part_number'),
				array('propertyName'=>'title', 'selectAliasOverride'=>'part_title'),
				array('propertyName'=>'unit', 'selectAliasOverride'=>'part_unit'),
				array('propertyName'=>'status', 'selectAliasOverride'=>'part_status'),
			),
			'modelClass'=>'ConfigboxModelParts',
			'modelMethod'=>'getRecordsForPicker',
			// Number and title in the option, and a server-side search once the catalogue is large.
			'pickerSearch'=>array('fields'=>array('part_number', 'title'), 'threshold'=>200, 'limit'=>50),
			'required'=>1,
			'positionList'=>20,
			'canSortBy'=>true,
			'addSearchBox'=>true,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'adminbomkititems',
			'positionForm'=>300,
			'apiTitle'=>'Part',
			'apiDescription'=>'The part, by its catalogue id.',
		);

		$propDefs['quantity'] = array(
			'name'=>'quantity',
			'label'=>KText::_('Quantity per kit'),
			'tooltip'=>KText::_('How many of the part one kit holds, in the part\'s unit.'),
			'type'=>'number',
			'default'=>1,
			'required'=>1,
			'positionList'=>40,
			'positionForm'=>400,
			'apiTitle'=>'Quantity per kit',
			'apiDescription'=>'How many of the part one kit holds, in the part\'s unit. Must be positive.',
		);

		$propDefs['ordering'] = array(
			'name'=>'ordering',
			'label'=>KText::_('Ordering'),
			'type'=>'ordering',
			'positionList'=>50,
			'canSortBy'=>true,
			'positionForm'=>500,
			'apiTitle'=>'Ordering',
			'apiDescription'=>'Sort position within the kit.',
		);

		return $propDefs;

	}

	function prepareForStorage($data) {

		parent::prepareForStorage($data);

		if ((float) $data->quantity <= 0) {
			throw $this->refuse('quantity', KText::_('The quantity per kit must be positive.'));
		}

		return true;

	}

	function describeRecord($id) {

		$record = is_object($id) ? $id : $this->getRecord($id);
		$id = is_object($id) ? (int) $id->id : (int) $id;

		if (!$record) {
			return KText::sprintf('kit item ID %s', intval($id));
		}

		return KText::sprintf('part %s in kit %s, ID %s', $record->part_number, $record->kit_name, intval($id));

	}

	function afterStore($id, $wasInsert) {
		$record = $this->getRecord($id);
		if ($record) {
			ConfigboxBomHelper::noteKitChange((int) $record->kit_id, KText::_('Kit %s was changed'));
		}
		return true;
	}

	function canDelete($id) {
		parent::canDelete($id);
		$record = $this->getRecord($id);
		$this->rememberedKitIds[(int) $id] = $record ? (int) $record->kit_id : 0;
		return true;
	}

	function afterDelete($id) {
		if (!empty($this->rememberedKitIds[(int) $id])) {
			ConfigboxBomHelper::noteKitChange($this->rememberedKitIds[(int) $id], KText::_('Kit %s was changed'));
		}
		return true;
	}

	/** @var int[] item id => kit id, remembered before the delete removes the record */
	protected $rememberedKitIds = array();

}
