<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Models;

use ConfigboxRecordShipper;
use ConfigboxWriteShipper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * @method ConfigboxRecordShipper|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordShipper[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteShipper getDataFromRequest()
 */
#[LegacyName('ConfigboxModelShippers')]
class ShippersModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'shippers';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'shipper';
    }

    /**
     * @return string Table used for storage
     */
    public function getTableName()
    {
        return '#__cbx_shippers';
    }

    /**
     * @return string Name of the table's primary key
     */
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
            'label' => KText::_('ID'),
            'positionList' => 10,
            'canSortBy' => true,
            'positionForm' => 100,
        ];

        $propDefs['title'] = [
            'name' => 'title',
            'label' => KText::_('Title'),
            'type' => 'translatable',
            'langType' => 44,
            'required' => 1,
            'positionList' => 20,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminshippers',
            'positionForm' => 200,
            'apiTitle' => 'Name',
            'apiDescription' => 'The carrier\'s name, shown to customers with the delivery options.',
        ];

        $propDefs['published'] = [
            'name' => 'published',
            'label' => KText::_('Active'),
            'type' => 'published',
            'default' => 1,
            'positionList' => 30,
            'listCellWidth' => '60px',
            'positionForm' => 300,
        ];

        return $propDefs;
    }

}
