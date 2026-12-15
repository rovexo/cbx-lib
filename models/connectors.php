<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordConnector|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordConnector[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteConnector getDataFromRequest()
 */
class ConfigboxModelConnectors extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'connector';
	}

	function getTableName() {
		return '#__configbox_connectors';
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
			'positionList'=>10,
			'canSortBy'=>true,
			'label'=>KText::_('ID'),
			'positionForm'=>100,
		);

		$propDefs['name'] = array(
			'name'=>'name',
			'label'=>KText::_('Name'),
			'type'=>'string',
			'maxLength'=>'90',
			'required'=>0,
			'positionList'=>30,
			'canSortBy'=>true,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'adminconnectors',
			'positionForm'=>200,
			'apiTitle'=>'Name',
			'apiDescription'=>'Identifies the connector in the admin.',
		);

		$propDefs['after_system'] = array(
			'name'=>'after_system',
			'label'=>KText::_('Execute after system connectors'),
			'type'=>'boolean',
			'default'=>1,
			'tooltip'=>KText::_('Select yes, if the connector shall be executed after the system connectors have, no to execute them before.'),
			'positionForm'=>300,
			'apiTitle'=>'Runs after',
			'apiDescription'=>'Which system event the connector fires on.',
		);

		$propDefs['file'] = array (
			'name'=>'file',
			'label'=>KText::_('Connector File'),
			'apiDescription'=>'The PHP file of this connector, in the customization folder `custom_observers`. It runs on the store events the connector listens to.',
			'type'=>'file',
			'filetype'=>'file',
			'appendSerial'=>0,
			'allowedExtensions'=>array('php'),
			'required'=>0,
			'maxFileSizeKb'=>'100000',
			'dirBase'=>KenedoPlatform::p()->getDirCustomization().'/custom_observers',
			'urlBase'=>'',
			'positionForm'=>400,
		);

		$propDefs['ordering'] = array(
			'name'=>'ordering', 'dataType' => 'int',
			'label'=>KText::_('Ordering'),
			'type'=>'ordering',
			'canSortBy'=>true,
			'positionList'=>20,
			'positionForm'=>500,
		);

		$propDefs['published'] = array(
			'name'=>'published', 'dataType' => 'int unsigned',
			'label'=>KText::_('Active'),
			'type'=>'published',
			'default'=>1,
			'positionList'=>110,
			'listCellWidth'=>'50px',
			'positionForm'=>600,
		);

		return $propDefs;

	}
}