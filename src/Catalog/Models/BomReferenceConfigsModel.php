<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use ConfigboxApiTokenHelper;
use ConfigboxBomChangesHelper;
use ConfigboxBomHelper;
use ConfigboxRecordMaterialsReference;
use ConfigboxWriteMaterialsReference;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function ctype_digit;
use function is_array;
use function is_object;
use function is_scalar;
use function json_decode;

/**
 * A reference configuration: a saved set of selections with the materials it is SUPPOSED to give.
 *
 * The one maintenance tool a rule-based materials list cannot do without. Every change to the
 * product's rows, groups or parts re-runs all of its references and each reports pass, differs
 * (with the diff), error, or stale (a selection names an answer that no longer exists). A rule
 * edit that fixes one configuration and breaks three others is otherwise found by production.
 *
 * `selections` is the map question id => selection, as the configurator stores it. `expected` is
 * the accepted result - the purchasing list plus the problems - and is adopted from the first run
 * when a reference is saved without one. `last_diff` carries the latest actual result and how it
 * differs, so "accept the new result" needs no second resolution.
 *
 * @method ConfigboxRecordMaterialsReference|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordMaterialsReference[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteMaterialsReference getDataFromRequest()
 * @see ConfigboxBomHelper::runReference
 */
#[LegacyName('ConfigboxModelBomReferenceConfigs')]
class BomReferenceConfigsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'bomreferenceconfigs';

    public const RESULT_NONE = '';
    public const RESULT_PASS = 'pass';
    public const RESULT_DIFFERS = 'differs';
    public const RESULT_ERROR = 'error';
    public const RESULT_STALE = 'stale';

    public function getEntityName()
    {
        return 'materials-reference';
    }

    public function getApiArea()
    {
        return ConfigboxApiTokenHelper::AREA_MATERIALS;
    }

    public function getTableName()
    {
        return '#__cbx_bom_reference_configs';
    }

    public function getTableKey()
    {
        return 'id';
    }

    /**
     * @return string[]
     */
    public static function getResultChoices()
    {
        return [
            self::RESULT_NONE    => KText::_('Not run yet'),
            self::RESULT_PASS    => KText::_('Pass'),
            self::RESULT_DIFFERS => KText::_('Differs'),
            self::RESULT_ERROR   => KText::_('Error'),
            self::RESULT_STALE   => KText::_('Stale'),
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
            'apiDescription' => 'The product whose materials list this reference checks.',
        ];

        $propDefs['title'] = [
            'name' => 'title', 'dataType' => 'varchar(255)',
            'label' => KText::_('Title'),
            'tooltip' => KText::_('What this configuration stands for - the standard order, the biggest size, the one that broke last spring.'),
            'type' => 'string',
            'required' => 1,
            'maxLength' => 255,
            'positionList' => 20,
            'canSortBy' => true,
            'addSearchBox' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminbomreferences',
            'positionForm' => 300,
            'apiTitle' => 'Title',
            'apiDescription' => 'What this configuration stands for, in the admin\'s words.',
        ];

        $propDefs['selections'] = [
            'name' => 'selections', 'nullable' => true,
            'label' => KText::_('Selections'),
            'tooltip' => KText::_('Question id to selection, as the configurator stores it. The materials preview writes this for you - Save as reference.'),
            'type' => 'json',
            'required' => 1,
            'positionForm' => 400,
            'apiTitle' => 'Selections',
            'apiDescription' => 'The configuration, as an object of question id => selection (an answer id for a question with answers, the entered value otherwise).',
        ];

        $propDefs['expected'] = [
            'name' => 'expected', 'nullable' => true,
            'label' => KText::_('Expected materials'),
            'tooltip' => KText::_('The accepted result. Empty means the next run adopts what it finds.'),
            'type' => 'json',
            'required' => 0,
            'positionForm' => 500,
            'apiTitle' => 'Expected result',
            'apiDescription' => 'The accepted purchasing list and problems: `{"parts": [{"partNumber", "unit", "quantity"}], "problems": []}`. Empty on create means the first run adopts its own result as the baseline.',
        ];

        $propDefs['last_result'] = [
            'name' => 'last_result', 'dataType' => 'varchar(20)',
            'label' => KText::_('Last result'),
            'type' => 'dropdown',
            'choices' => self::getResultChoices(),
            'default' => self::RESULT_NONE,
            'required' => 0,
            'positionList' => 30,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'listCellWidth' => '100px',
            'invisible' => true,
            'positionForm' => 600,
            'apiTitle' => 'Last result',
            'apiDescription' => 'Read-only. `pass`, `differs`, `error`, `stale`, or empty before the first run.',
        ];

        $propDefs['last_run_at'] = [
            'name' => 'last_run_at',
            'label' => KText::_('Last run'),
            'type' => 'datetime',
            'required' => 0,
            'positionList' => 40,
            'canSortBy' => true,
            'listCellWidth' => '150px',
            'invisible' => true,
            'positionForm' => 700,
            'apiTitle' => 'Last run at',
            'apiDescription' => 'Read-only. When the reference last ran.',
        ];

        $propDefs['last_diff'] = [
            'name' => 'last_diff', 'nullable' => true,
            'label' => KText::_('Last difference'),
            'type' => 'json',
            'required' => 0,
            'invisible' => true,
            'positionForm' => 800,
            'apiTitle' => 'Last difference',
            'apiDescription' => 'Read-only. `{"actual": {...}, "added": [], "removed": [], "changed": [], "problems": []}` from the last run.',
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

        // The run's own columns are the runner's, never the form's or the API's.
        if (!$this->isInsert($data)) {

            $stored = $this->getRecord($data->id);

            if ($stored) {
                $data->last_result = $stored->last_result;
                $data->last_run_at = $stored->last_run_at;
                $data->last_diff = $stored->last_diff;
            }

        } else {
            $data->last_result = self::RESULT_NONE;
            $data->last_run_at = null;
            $data->last_diff = null;
        }

        $selections = json_decode((string) $data->selections, true);

        if (!is_array($selections)) {
            throw $this->refuse('selections', KText::_('The selections must be an object of question id to selection.'));
        }

        foreach ($selections as $questionId => $selection) {
            if (!ctype_digit((string) $questionId) || !is_scalar($selection)) {
                throw $this->refuse('selections', KText::_('The selections must be an object of question id to selection.'));
            }
        }

        if ($data->expected !== null && $data->expected !== '') {

            $expected = json_decode((string) $data->expected, true);

            if (!is_array($expected) || !isset($expected['parts']) || !is_array($expected['parts'])) {
                throw $this->refuse('expected', KText::_('The expected result must carry a parts list.'));
            }

        }

        return true;

    }

    public function describeRecord($id)
    {

        $record = is_object($id) ? $id : $this->getRecord($id);
        $id = is_object($id) ? (int) $id->id : (int) $id;

        return $record ? KText::sprintf('reference configuration %s, ID %s', $record->title, $id) : KText::sprintf('reference configuration ID %s', $id);

    }

    /**
     * A saved reference runs at once, so the list shows a result and not "not run yet"; a reference
     * saved without an expected result adopts what it finds.
     * @inheritDoc
     */
    public function afterStore($id, $wasInsert)
    {
        ConfigboxBomChangesHelper::recordStore($this, $id, $wasInsert);
        ConfigboxBomHelper::runReference($id);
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
        ConfigboxBomChangesHelper::recordDelete($this, $id);
        return true;
    }

}
