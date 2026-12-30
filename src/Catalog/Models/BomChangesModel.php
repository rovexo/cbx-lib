<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use ConfigboxApiTokenHelper;
use ConfigboxRecordMaterialsChange;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * The change log of a product's materials list: who changed which row or group when, with the
 * record before and after. Written by ConfigboxBomChangesHelper from the models' store and delete
 * hooks; read-only everywhere else - a log that can be edited is not a log.
 *
 * @method ConfigboxRecordMaterialsChange|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordMaterialsChange[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 */
#[LegacyName('ConfigboxModelBomChanges')]
class BomChangesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'bomchanges';

    public function getEntityName()
    {
        return 'materials-change';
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
        return '#__cbx_bom_changes';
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

        $propDefs['product_id'] = [
            'name' => 'product_id',
            'label' => KText::_('Product'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Select Product'),
            'joinAdditionalProps' => [
                ['propertyName' => 'title', 'selectAliasOverride' => 'product_title'],
            ],
            'modelClass' => 'ConfigboxModelProducts',
            'modelMethod' => 'getFilterSelectData',
            'required' => 1,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'positionForm' => 200,
            'invisible' => true,
            'apiTitle' => 'Product',
            'apiDescription' => 'The product whose materials list changed.',
        ];

        $propDefs['revision'] = [
            'name' => 'revision',
            'label' => KText::_('Revision'),
            'tooltip' => KText::_('The list\'s revision after this change. Every frozen order line carries the revision that produced it.'),
            'type' => 'number',
            'numberType' => 'integer',
            'default' => 0,
            'required' => 0,
            'positionList' => 20,
            'canSortBy' => true,
            'listCellWidth' => '80px',
            'positionForm' => 300,
            'apiTitle' => 'Revision',
            'apiDescription' => 'The product\'s materials-list revision after this change.',
        ];

        $propDefs['changed_at'] = [
            'name' => 'changed_at',
            'label' => KText::_('When'),
            'type' => 'datetime',
            'required' => 0,
            'positionList' => 30,
            'canSortBy' => true,
            'listCellWidth' => '150px',
            'positionForm' => 400,
            'apiTitle' => 'Changed at',
            'apiDescription' => 'When the change was saved.',
        ];

        $propDefs['user_id'] = [
            'name' => 'user_id', 'nullable' => true,
            'label' => KText::_('By'),
            'type' => 'number',
            'numberType' => 'integer',
            'required' => 0,
            'positionForm' => 500,
            'apiTitle' => 'User id',
            'apiDescription' => 'The platform user who saved the change, or empty for a change made by the system.',
        ];

        $propDefs['record_type'] = [
            'name' => 'record_type', 'dataType' => 'varchar(30)',
            'label' => KText::_('What'),
            'type' => 'string',
            'required' => 0,
            'maxLength' => 30,
            'positionList' => 40,
            'listCellWidth' => '100px',
            'positionForm' => 600,
            'apiTitle' => 'Record type',
            'apiDescription' => '`row`, `group`, `reference` or `product` (a change to the list\'s status or the product\'s configuration code).',
        ];

        $propDefs['record_id'] = [
            'name' => 'record_id',
            'label' => KText::_('Record ID'),
            'type' => 'number',
            'numberType' => 'integer',
            'default' => 0,
            'required' => 0,
            'positionList' => 45,
            'listCellWidth' => '80px',
            'positionForm' => 700,
            'apiTitle' => 'Record id',
            'apiDescription' => 'The changed record\'s id. Still recorded after the record is gone.',
        ];

        $propDefs['action'] = [
            'name' => 'action', 'dataType' => 'varchar(10)',
            'label' => KText::_('Action'),
            'type' => 'string',
            'required' => 0,
            'maxLength' => 10,
            'positionList' => 50,
            'listCellWidth' => '80px',
            'positionForm' => 800,
            'apiTitle' => 'Action',
            'apiDescription' => '`create`, `update` or `delete`.',
        ];

        $propDefs['summary'] = [
            'name' => 'summary', 'dataType' => 'varchar(500)',
            'label' => KText::_('BOM_CHANGE_SUMMARY', 'Change'),
            'type' => 'string',
            'required' => 0,
            'maxLength' => 500,
            'positionList' => 60,
            'positionForm' => 900,
            'apiTitle' => 'Summary',
            'apiDescription' => 'One line saying what changed, in the admin\'s words.',
        ];

        // `before` and `after` are engine-owned JSON without a property definition; the API
        // reads them through the dedicated history endpoint, not the entity read.

        return $propDefs;

    }

}
