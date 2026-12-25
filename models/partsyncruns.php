<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The runs of a part source's sync, one row each, written by ConfigboxPartSyncHelper. Read-only
 * everywhere: listed under the source, readable over the API, never edited.
 *
 * @method ConfigboxRecordPartSyncRun|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordPartSyncRun[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 */
class ConfigboxModelPartSyncRuns extends KenedoModel {

	function getEntityName() {
		return 'part-sync-run';
	}

	function getApiArea() {
		return ConfigboxApiTokenHelper::AREA_MATERIALS;
	}

	function getApiOperations() {
		return array('list', 'read');
	}

	function getTableName() {
		return '#__configbox_part_sync_log';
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

		$propDefs['source_id'] = array(
			'name'=>'source_id',
			'label'=>KText::_('Source'),
			'type'=>'join',
			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'defaultlabel'=>KText::_('Select a source'),
			'modelClass'=>'ConfigboxModelPartSources',
			'modelMethod'=>'getRecords',
			'required'=>1,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'invisible'=>true,
			'positionForm'=>200,
			'apiTitle'=>'Part source',
			'apiDescription'=>'The source this run imported from.',
		);

		$propDefs['started_at'] = array(
			'name'=>'started_at',
			'label'=>KText::_('Started'),
			'type'=>'datetime',
			'required'=>0,
			'positionList'=>20,
			'canSortBy'=>true,
			'listCellWidth'=>'150px',
			'positionForm'=>300,
			'apiTitle'=>'Started at',
			'apiDescription'=>'When the run started.',
		);

		$propDefs['mode'] = array(
			'name'=>'mode', 'dataType' => 'varchar(20)',
			'label'=>KText::_('What'),
			'type'=>'dropdown',
			'choices'=>array('full' => KText::_('Every part'), 'incremental' => KText::_('What changed')),
			'default'=>'full',
			'required'=>0,
			'positionList'=>30,
			'listCellWidth'=>'110px',
			'positionForm'=>400,
			'apiTitle'=>'Mode',
			'apiDescription'=>'`full` (the whole catalogue, and what was not seen goes obsolete) or `incremental` (what changed since the last successful run).',
		);

		$propDefs['status'] = array(
			'name'=>'status', 'dataType' => 'varchar(20)',
			'label'=>KText::_('Outcome'),
			'type'=>'dropdown',
			'choices'=>array('running' => KText::_('Running'), 'ok' => KText::_('Done'), 'failed' => KText::_('Failed')),
			'badges'=>array('running' => 'secondary', 'ok' => 'success', 'failed' => 'danger'),
			'default'=>'running',
			'required'=>0,
			'positionList'=>40,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'listCellWidth'=>'90px',
			'positionForm'=>500,
			'apiTitle'=>'Status',
			'apiDescription'=>'`running`, `ok` or `failed`.',
		);

		$propDefs['message'] = array(
			'readNullable' => true,
			'name'=>'message', 'dataType' => 'text',
			'label'=>KText::_('Result'),
			'type'=>'string',
			'required'=>0,
			'positionList'=>50,
			'positionForm'=>600,
			'apiTitle'=>'Message',
			'apiDescription'=>'The counts of a finished run, or the error of a failed one.',
		);

		$propDefs['finished_at'] = array(
			'name'=>'finished_at',
			'label'=>KText::_('Finished'),
			'type'=>'datetime',
			'required'=>0,
			'positionForm'=>700,
			'apiTitle'=>'Finished at',
			'apiDescription'=>'When the run finished, empty while it runs.',
		);

		foreach (array('seen_count' => 'Seen', 'created_count' => 'Created', 'updated_count' => 'Updated', 'adopted_count' => 'Adopted', 'obsoleted_count' => 'Obsoleted') as $name => $label) {
			$propDefs[$name] = array(
				'name'=>$name,
				'label'=>KText::_($label),
				'type'=>'number',
				'numberType'=>'integer',
				'default'=>0,
				'required'=>0,
				'positionForm'=>800,
				'apiTitle'=>$label,
				'apiDescription'=>'How many parts the run '.strtolower($label).'.',
			);
		}

		return $propDefs;

	}

}
