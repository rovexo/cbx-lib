<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use ConfigboxApiTokenHelper;
use ConfigboxBomHelper;
use ConfigboxRecordMaterialsKit;
use ConfigboxWriteMaterialsKit;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function intval;
use function is_object;

/**
 * A kit: a named bundle of parts with quantities, shared across products.
 *
 * "The drawer set" is one kit - runners, a handle, four screws - and a row of any product's
 * materials list pulls it in with ONE condition and ONE quantity. Kits carry no conditions and no
 * calculations of their own: rules and calculations belong to one product, and a condition inside
 * something shared across products would have nothing to refer to. The condition sits on the row
 * that names the kit. One level - a kit holds parts, not kits.
 *
 * A change to a kit changes every product that uses it, so it is logged in each of those products'
 * history and their reference configurations run again.
 *
 * @method ConfigboxRecordMaterialsKit|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordMaterialsKit[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteMaterialsKit getDataFromRequest()
 */
#[LegacyName('ConfigboxModelBomKits')]
class BomKitsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'bomkits';

    public function getEntityName()
    {
        return 'materials-kit';
    }

    public function getApiArea()
    {
        return ConfigboxApiTokenHelper::AREA_MATERIALS;
    }

    public function getTableName()
    {
        return '#__cbx_bom_kits';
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
            'label' => KText::_('ID'),
            'type' => 'id',
            'default' => 0,
            'positionList' => 10,
            'canSortBy' => true,
            'positionForm' => 100,
        ];

        $propDefs['name'] = [
            'name' => 'name', 'dataType' => 'varchar(200)',
            'label' => KText::_('Name'),
            'tooltip' => KText::_('What the bundle is - the drawer set, the mounting kit for wall hanging. Rows name the kit by this.'),
            'type' => 'string',
            'required' => 1,
            'positionList' => 20,
            'canSortBy' => true,
            'addSearchBox' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminbomkits',
            'positionForm' => 200,
            'apiTitle' => 'Name',
            'apiDescription' => 'What the bundle is. A product transfer matches a kit by this name on the target install.',
        ];

        $propDefs['note'] = [
            'name' => 'note', 'dataType' => 'varchar(255)',
            'label' => KText::_('Note'),
            'type' => 'string',
            'required' => 0,
            'default' => '',
            'positionList' => 30,
            'positionForm' => 300,
            'apiTitle' => 'Note',
            'apiDescription' => 'A remark for the people maintaining the kit.',
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'positionList' => 40,
            'canSortBy' => true,
            'positionForm' => 400,
            'apiTitle' => 'Ordering',
            'apiDescription' => 'Sort position in the kits list.',
        ];

        $propDefs['items'] = [
            'name' => 'items',
            'label' => KText::_('Parts in the kit'),
            'tooltip' => KText::_('Each part with how many of it one kit holds. A row pulling the kit in multiplies these by its own quantity.'),
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminbomkititems',
            'viewFilters' => [
                ['filterName' => 'bomkititems.kit_id', 'filterValueKey' => 'id'],
            ],
            'foreignKeyField' => 'kit_id',
            'parentKeyField' => 'id',
            'positionForm' => 500,
            'apiTitle' => 'Parts in the kit',
            'apiDescription' => 'The kit\'s parts, each with its quantity per kit (see materials-kit-item).',
        ];

        return $propDefs;

    }

    public function describeRecord($id)
    {

        $record = is_object($id) ? $id : $this->getRecord($id);
        $id = is_object($id) ? (int) $id->id : (int) $id;

        if (!$record) {
            return KText::sprintf('kit ID %s', intval($id));
        }

        return KText::sprintf('kit %s, ID %s', $record->name, intval($id));

    }

    public function afterStore($id, $wasInsert)
    {
        ConfigboxBomHelper::noteKitChange((int) $id, $wasInsert ? KText::_('Kit %s was created') : KText::_('Kit %s was changed'));
        return true;
    }

    /**
     * A kit a row still names cannot go; the row would lose its meaning.
     * @inheritDoc
     */
    public function canDelete($id)
    {

        parent::canDelete($id);

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT COUNT(*) FROM `#__cbx_bom_items` WHERE `kit_id` = '.intval($id));
        $rows = (int) $db->loadResult();

        if ($rows) {
            throw new KenedoValidationException(KText::sprintf('You cannot remove %s, %s materials rows use it. Change those rows first.', $this->describeRecord($id), $rows));
        }

        return true;

    }

}
