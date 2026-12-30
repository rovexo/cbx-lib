<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Models;

use ConfigboxRecordConnector;
use ConfigboxWriteConnector;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * @method ConfigboxRecordConnector|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordConnector[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteConnector getDataFromRequest()
 */
#[LegacyName('ConfigboxModelConnectors')]
class ConnectorsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'connectors';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'connector';
    }

    public function getTableName()
    {
        return '#__cbx_connectors';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'type' => 'id',
            'default' => 0,
            'positionList' => 10,
            'canSortBy' => true,
            'label' => KText::_('ID'),
            'positionForm' => 100,
        ];

        $propDefs['name'] = [
            'name' => 'name',
            'label' => KText::_('Name'),
            'type' => 'string',
            'maxLength' => '90',
            'required' => 0,
            'positionList' => 30,
            'canSortBy' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminconnectors',
            'positionForm' => 200,
            'apiTitle' => 'Name',
            'apiDescription' => 'Identifies the connector in the admin.',
        ];

        $propDefs['after_system'] = [
            'name' => 'after_system',
            'label' => KText::_('Execute after system connectors'),
            'type' => 'boolean',
            'default' => 1,
            'tooltip' => KText::_('Select yes, if the connector shall be executed after the system connectors have, no to execute them before.'),
            'positionForm' => 300,
            'apiTitle' => 'Runs after',
            'apiDescription' => 'Which system event the connector fires on.',
        ];

        $propDefs['file'] =  [
            'name' => 'file',
            'label' => KText::_('Connector File'),
            'apiDescription' => 'The PHP file of this connector, in the customization folder `custom_observers`. It runs on the store events the connector listens to.',
            'type' => 'file',
            'filetype' => 'file',
            'appendSerial' => 0,
            'allowedExtensions' => ['php'],
            'required' => 0,
            'maxFileSizeKb' => '100000',
            'dirBase' => KenedoPlatform::p()->getDirCustomization().'/custom_observers',
            'urlBase' => '',
            'positionForm' => 400,
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'canSortBy' => true,
            'positionList' => 20,
            'positionForm' => 500,
        ];

        $propDefs['published'] = [
            'name' => 'published', 'dataType' => 'int unsigned',
            'label' => KText::_('Active'),
            'type' => 'published',
            'default' => 1,
            'positionList' => 110,
            'listCellWidth' => '50px',
            'positionForm' => 600,
        ];

        return $propDefs;

    }
}
