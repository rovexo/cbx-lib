<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use ConfigboxApiTokenHelper;
use ConfigboxBomChangesHelper;
use ConfigboxBomHelper;
use ConfigboxRecordMaterialsGroup;
use ConfigboxWriteMaterialsGroup;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_key_exists;
use function intval;
use function is_object;

/**
 * A group of a product's materials list: rows under ONE shared condition.
 *
 * "One answer means several parts" is a group - the condition is set once ("four drawers") and the
 * four parts are listed beneath it. A group may also promise something about its rows (`expect`):
 * that exactly one, or at least one, of them applies whatever the customer chose. That promise is
 * checked in the preview, by every reference-configuration run and at freeze, and it is the cheap
 * form of what the solver-based BOM checkers do - aimed at the two classic faults of condition-based
 * lists, a part counted twice by overlapping conditions and a combination nobody wrote a row for.
 *
 * Its own table rather than a self-reference on rows, because Kenedo aliases a join by the parent
 * MODEL name and a self-referential join collides with itself. Product-local: a condition can only
 * name one product's questions, so nothing shared across products can carry one.
 *
 * @method ConfigboxRecordMaterialsGroup|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordMaterialsGroup[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteMaterialsGroup getDataFromRequest()
 */
#[LegacyName('ConfigboxModelBomGroups')]
class BomGroupsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'bomgroups';

    public const EXPECT_NOTHING = '';
    public const EXPECT_EXACTLY_ONE = 'exactly_one';
    public const EXPECT_AT_LEAST_ONE = 'at_least_one';

    public function getEntityName()
    {
        return 'materials-group';
    }

    public function getApiArea()
    {
        return ConfigboxApiTokenHelper::AREA_MATERIALS;
    }

    public function getTableName()
    {
        return '#__cbx_bom_groups';
    }

    public function getTableKey()
    {
        return 'id';
    }

    /**
     * @return string[]
     */
    public static function getExpectChoices()
    {
        return [
            self::EXPECT_NOTHING      => KText::_('Nothing in particular'),
            self::EXPECT_EXACTLY_ONE  => KText::_('Exactly one of its rows applies'),
            self::EXPECT_AT_LEAST_ONE => KText::_('At least one of its rows applies'),
        ];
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
            'apiDescription' => 'The product whose materials list this group belongs to. A group cannot move between products.',
        ];

        $propDefs['title'] = [
            'name' => 'title', 'dataType' => 'varchar(255)',
            'label' => KText::_('Title'),
            'tooltip' => KText::_('What this set of parts is - Drawer set for four drawers, Worktop. Shown on the materials list of an order.'),
            'type' => 'string',
            'required' => 1,
            'maxLength' => 255,
            'positionList' => 20,
            'canSortBy' => true,
            'addSearchBox' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminbomgroups',
            'positionForm' => 300,
            'apiTitle' => 'Title',
            'apiDescription' => 'What this set of parts is, e.g. "Drawer set, four drawers". Carried onto frozen order lines as the group title.',
        ];

        $propDefs['rules'] = [
            'name' => 'rules', 'nullable' => true,
            'label' => KText::_('When'),
            'tooltip' => KText::_('The condition all rows of this group share. Empty means the rows are always considered - each row may still have a condition of its own.'),
            'type' => 'rule',
            'textWhenNoRule' => KText::_('Always'),
            'editorHeadingNormal' => KText::_('Include these parts if these conditions are met'),
            'editorHeadingNegated' => KText::_('Leave these parts out if these conditions are met'),
            'required' => 0,
            'options' => 'ALLOW_RAW',
            'positionList' => 30,
            'positionForm' => 400,
            'apiTitle' => 'Condition',
            'apiDescription' => 'Condition over the configuration deciding whether this group\'s rows are considered. Empty means always. Send the nested authoring form, not the stored token stream: `{"all": [{"question": 11, "operator": "==", "value": 22}]}`, with `any` and `not` available.',
        ];

        $propDefs['expect'] = [
            'name' => 'expect', 'dataType' => 'varchar(20)',
            'label' => KText::_('This group promises'),
            'tooltip' => KText::_('A check on the rows, not a rule - the preview, the reference configurations and every order report a configuration where the promise does not hold.'),
            'type' => 'dropdown',
            'choices' => self::getExpectChoices(),
            'default' => self::EXPECT_NOTHING,
            'required' => 0,
            'positionList' => 40,
            'positionForm' => 500,
            'apiTitle' => 'Expectation',
            'apiDescription' => 'What the group promises about its rows for any configuration: empty (nothing), `exactly_one` or `at_least_one`. A configuration that breaks the promise is reported, never silently accepted.',
        ];

        $propDefs['published'] = [
            'name' => 'published',
            'label' => KText::_('Active'),
            'default' => 1,
            'type' => 'published',
            'positionList' => 50,
            'canSortBy' => true,
            'listCellWidth' => '60px',
            'positionForm' => 600,
            'apiTitle' => 'Active',
            'apiDescription' => 'An inactive group and its rows are ignored by the resolver.',
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'group' => 'product_id',
            'canSortBy' => true,
            'positionList' => 15,
            'positionForm' => 1000,
        ];

        return $propDefs;

    }

    public function prepareForStorage($data)
    {

        parent::prepareForStorage($data);

        if (!array_key_exists((string) $data->expect, self::getExpectChoices())) {
            throw $this->refuse('expect', KText::_('Pick one of the offered promises.'));
        }

        return true;

    }

    public function describeRecord($id)
    {

        $record = is_object($id) ? $id : $this->getRecord($id);
        $id = is_object($id) ? (int) $id->id : (int) $id;

        if (!$record) {
            return KText::sprintf('materials group ID %s', intval($id));
        }

        return KText::sprintf('materials group %s of product %s', $record->title, $record->product_title);

    }

    /**
     * The groups of one product, for the group picker on a row form. The picker cannot pass an
     * argument, so the product is read from what the form knows: the row being edited, or the
     * product id the "add" link carries.
     *
     * @return ConfigboxRecordMaterialsGroup[]
     */
    public function getGroupsForRowPicker()
    {

        $productId = KRequest::getInt('product_id', 0);

        if (!$productId) {

            $rowId = KRequest::getInt('id', 0);

            if ($rowId) {
                $row = KenedoModel::getModel('ConfigboxModelBomItems')->getRecord($rowId);
                $productId = $row ? (int) $row->product_id : 0;
            }

        }

        if (!$productId) {
            return [];
        }

        return $this->getRecords(['bomgroups.product_id' => $productId], [], ['propertyName' => 'ordering', 'direction' => 'ASC']);

    }

    public function afterStore($id, $wasInsert)
    {
        ConfigboxBomChangesHelper::recordStore($this, $id, $wasInsert);
        $record = $this->getRecord($id);
        ConfigboxBomHelper::runReferencesAfterChange($record ? (int) $record->product_id : 0);
        return true;
    }

    public function canDelete($id)
    {
        parent::canDelete($id);
        ConfigboxBomChangesHelper::rememberBeforeDelete($this, $id);
        return true;
    }

    public function afterDelete($id)
    {
        $productId = ConfigboxBomChangesHelper::productIdOfRemembered($this, $id);
        ConfigboxBomChangesHelper::recordDelete($this, $id);
        ConfigboxBomHelper::runReferencesAfterChange($productId);
        return true;
    }

}
