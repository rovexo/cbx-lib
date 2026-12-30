<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use ConfigboxRecordProductListAssignment;
use ConfigboxWriteProductListAssignment;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_merge;

/**
 * @method ConfigboxRecordProductListAssignment|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordProductListAssignment[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteProductListAssignment getDataFromRequest()
 */
#[LegacyName('ConfigboxModelProductListAssignments')]
class ProductListAssignmentsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'productlistassignments';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'product-list-assignment';
    }

    /**
     * This model was renamed from ConfigboxModelAdminproductlistingassignments ("product listing" became "product list") before it
     * lost the admin prefix. parent:: covers the prefix; this adds the site's
     * model_property_customization/adminproductlistingassignments.php from before the first rename.
     * @see KenedoModel::getCustomPropertyDefinitions
     */
    public function getLegacyCustomizationAliases()
    {
        return array_merge(parent::getLegacyCustomizationAliases(), ['adminproductlistingassignments']);
    }

    public function getTableName()
    {
        return '#__cbx_xref_list_product';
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
            'label' => KText::_('ID'),
            'positionList' => 1,
            'positionForm' => 100,
        ];

        $propDefs['product_id'] = [
            'name' => 'product_id', 'nullable' => false,
            'label' => KText::_('Product'),
            'defaultlabel' => KText::_('New Product'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'modelClass' => 'ConfigboxModelProducts',
            'modelMethod' => 'getFilterSelectData',

            'required' => 1,
            'positionList' => 50,

            'addDropdownFilter' => true,
            'invisible' => false,

            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminproducts',
            'positionForm' => 300,
            'apiTitle' => 'Product',
            'apiDescription' => 'The product being placed on the list.',
        ];

        $propDefs['list_id'] = [
            'name' => 'list_id', 'nullable' => false,
            'label' => KText::_('List'),
            'defaultlabel' => KText::_('New List'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'modelClass' => 'ConfigboxModelLists',
            'modelMethod' => 'getRecords',

            'required' => 1,
            'positionList' => 0,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'invisible' => false,
            'listCellWidth' => '150px',
            'positionForm' => 400,

            'apiTitle' => 'Product list',
            'apiDescription' => 'The list the product appears on.',
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'group' => 'list_id',
            'canSortBy' => true,
            'positionList' => 15,
            'positionForm' => 500,
        ];

        return $propDefs;

    }
}
