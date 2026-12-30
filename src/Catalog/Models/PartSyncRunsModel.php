<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use ConfigboxApiTokenHelper;
use ConfigboxRecordPartSyncRun;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function strtolower;

/**
 * The runs of a part source's sync, one row each, written by ConfigboxPartSyncHelper. Read-only
 * everywhere: listed under the source, readable over the API, never edited.
 *
 * @method ConfigboxRecordPartSyncRun|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordPartSyncRun[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 */
#[LegacyName('ConfigboxModelPartSyncRuns')]
class PartSyncRunsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'partsyncruns';

    public function getEntityName()
    {
        return 'part-sync-run';
    }

    public function getApiArea()
    {
        return ConfigboxApiTokenHelper::AREA_MATERIALS;
    }

    public function getApiOperations()
    {
        return ['list', 'read'];
    }

    public function getTableName()
    {
        return '#__cbx_part_sync_log';
    }

    public function getTableKey()
    {
        return 'id';
    }

    /**
     * A log: nothing to add, remove or copy by hand.
     */
    public function getListingTasks()
    {
        return [];
    }

    public function isRecordReadOnly()
    {
        return true;
    }

    public function getDefaultListSort()
    {
        return ['id', 'DESC'];
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'label' => KText::_('ID'),
            'type' => 'id',
            'default' => 0,
            'positionList' => 10,
            'canSortBy' => true,
            'positionForm' => 100,
        ];

        $propDefs['source_id'] = [
            'name' => 'source_id',
            'label' => KText::_('Source'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Select a source'),
            'modelClass' => 'ConfigboxModelPartSources',
            'modelMethod' => 'getRecords',
            'required' => 1,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'invisible' => true,
            'positionForm' => 200,
            'apiTitle' => 'Part source',
            'apiDescription' => 'The source this run imported from.',
        ];

        $propDefs['started_at'] = [
            'name' => 'started_at',
            'label' => KText::_('Started'),
            'type' => 'datetime',
            'required' => 0,
            'positionList' => 20,
            'canSortBy' => true,
            'listCellWidth' => '150px',
            'positionForm' => 300,
            'apiTitle' => 'Started at',
            'apiDescription' => 'When the run started.',
        ];

        $propDefs['mode'] = [
            'name' => 'mode', 'dataType' => 'varchar(20)',
            'label' => KText::_('What'),
            'type' => 'dropdown',
            'choices' => ['full' => KText::_('Every part'), 'incremental' => KText::_('What changed')],
            'default' => 'full',
            'required' => 0,
            'positionList' => 30,
            'listCellWidth' => '110px',
            'positionForm' => 400,
            'apiTitle' => 'Mode',
            'apiDescription' => '`full` (the whole catalogue, and what was not seen goes obsolete) or `incremental` (what changed since the last successful run).',
        ];

        $propDefs['status'] = [
            'name' => 'status', 'dataType' => 'varchar(20)',
            'label' => KText::_('Outcome'),
            'type' => 'dropdown',
            'choices' => ['running' => KText::_('Running'), 'ok' => KText::_('Done'), 'failed' => KText::_('Failed')],
            'badges' => ['running' => 'secondary', 'ok' => 'success', 'failed' => 'danger'],
            'default' => 'running',
            'required' => 0,
            'positionList' => 40,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'listCellWidth' => '90px',
            'positionForm' => 500,
            'apiTitle' => 'Status',
            'apiDescription' => '`running`, `ok` or `failed`.',
        ];

        $propDefs['message'] = [
            'readNullable' => true,
            'name' => 'message', 'dataType' => 'text',
            'label' => KText::_('Result'),
            'type' => 'string',
            'required' => 0,
            'positionList' => 50,
            'positionForm' => 600,
            'apiTitle' => 'Message',
            'apiDescription' => 'The counts of a finished run, or the error of a failed one.',
        ];

        $propDefs['finished_at'] = [
            'name' => 'finished_at',
            'label' => KText::_('Finished'),
            'type' => 'datetime',
            'required' => 0,
            'positionForm' => 700,
            'apiTitle' => 'Finished at',
            'apiDescription' => 'When the run finished, empty while it runs.',
        ];

        foreach (['seen_count' => 'Seen', 'created_count' => 'Created', 'updated_count' => 'Updated', 'adopted_count' => 'Adopted', 'obsoleted_count' => 'Obsoleted'] as $name => $label) {
            $propDefs[$name] = [
                'name' => $name,
                'label' => KText::_($label),
                'type' => 'number',
                'numberType' => 'integer',
                'default' => 0,
                'required' => 0,
                'positionForm' => 800,
                'apiTitle' => $label,
                'apiDescription' => 'How many parts the run '.strtolower($label).'.',
            ];
        }

        return $propDefs;

    }

}
