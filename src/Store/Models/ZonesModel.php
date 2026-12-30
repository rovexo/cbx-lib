<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Models;

use ConfigboxRecordZone;
use ConfigboxWriteZone;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * @method ConfigboxRecordZone|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordZone[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteZone getDataFromRequest()
 */
#[LegacyName('ConfigboxModelZones')]
class ZonesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'zones';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'zone';
    }

    public function getTableName()
    {
        return '#__cbx_zones';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] =  [
            'name' => 'id',
            'type' => 'id',
            'default' => 0,
            'label' => KText::_('ID'),
            'positionForm' => 100,
        ];

        $propDefs['label'] =  [
            'name' => 'label',
            'label' => KText::_('Name'),
            'type' => 'string',
            'positionList' => 1,
            'required' => 1,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminzones',
            'positionForm' => 200,
            'apiTitle' => 'Name',
            'apiDescription' => 'Identifies the zone where delivery and tax settings select one. A zone groups countries, states or counties.',
        ];

        $propDefs['countries'] = [
            'name' => 'countries',
            'label' => KText::_('Countries'),
            'apiDescription' => 'The countries in this zone, as `country` ids. Shipping methods and tax rates refer to zones.',
            'required' => 0,
            'type' => 'multiselect',

            'modelClass' => 'ConfigboxModelCountries',
            'modelMethod' => 'getRecords',

            'xrefTable' => '#__cbx_xref_country_zone',
            'fkOwn' => 'zone_id',
            'fkOther' => 'country_id',

            'keyOwn' => 'id',

            'tableOther' => '#__cbx_countries',
            'keyOther' => 'id',
            'displayColumnOther' => 'country_name',
            'asCheckboxes' => true,
            'positionForm' => 300,
        ];

        return $propDefs;
    }

}
