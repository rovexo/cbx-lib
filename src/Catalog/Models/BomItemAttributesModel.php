<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use ConfigboxApiTokenHelper;
use ConfigboxBomChangesHelper;
use ConfigboxBomHelper;
use ConfigboxRecordMaterialsRowAttribute;
use ConfigboxWriteMaterialsRowAttribute;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_key_exists;
use function intval;
use function is_object;
use function trim;

/**
 * A free attribute a materials row carries to production: a colour code, an engraving text, a
 * drilling pattern. Evaluated at resolution and frozen as name => value on the order line.
 *
 * `source`: text (the fixed `value`) | answer_code (the chosen answer's SKU of `question_id`) |
 * entry (what the customer typed into `question_id`) | calculation (`calculation_id`'s result).
 *
 * @method ConfigboxRecordMaterialsRowAttribute|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordMaterialsRowAttribute[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteMaterialsRowAttribute getDataFromRequest()
 */
#[LegacyName('ConfigboxModelBomItemAttributes')]
class BomItemAttributesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'bomitemattributes';

    public const SOURCE_TEXT = 'text';
    public const SOURCE_ANSWER_CODE = 'answer_code';
    public const SOURCE_ENTRY = 'entry';
    public const SOURCE_CALCULATION = 'calculation';

    public function getEntityName()
    {
        return 'materials-row-attribute';
    }

    public function getApiArea()
    {
        return ConfigboxApiTokenHelper::AREA_MATERIALS;
    }

    public function getTableName()
    {
        return '#__cbx_bom_item_attributes';
    }

    public function getTableKey()
    {
        return 'id';
    }

    /**
     * @return string[]
     */
    public static function getSourceChoices()
    {
        return [
            self::SOURCE_TEXT        => KText::_('A fixed text'),
            self::SOURCE_ANSWER_CODE => KText::_('The chosen answer\'s SKU'),
            self::SOURCE_ENTRY       => KText::_('What the customer entered'),
            self::SOURCE_CALCULATION => KText::_('A calculation'),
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

        $propDefs['bom_item_id'] = [
            'name' => 'bom_item_id',
            'label' => KText::_('Row'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'id',
            'defaultlabel' => KText::_('Select a row'),
            'modelClass' => 'ConfigboxModelBomItems',
            'modelMethod' => 'getRecords',
            'required' => 1,
            'positionForm' => 200,
            'invisible' => true,
            'apiTitle' => 'Materials row',
            'apiDescription' => 'The row this attribute belongs to.',
        ];

        $propDefs['name'] = [
            'name' => 'name', 'dataType' => 'varchar(60)',
            'label' => KText::_('Name'),
            'tooltip' => KText::_('The key production or the ERP will see, e.g. colour, engraving, drill_pattern.'),
            'type' => 'string',
            'required' => 1,
            'maxLength' => 60,
            'positionList' => 20,
            'canSortBy' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminbomitemattributes',
            'positionForm' => 300,
            'apiTitle' => 'Name',
            'apiDescription' => 'The attribute key as production or the ERP sees it.',
        ];

        $propDefs['source'] = [
            'name' => 'source', 'dataType' => 'varchar(20)',
            'label' => KText::_('Value comes from'),
            'type' => 'radio',
            'choices' => self::getSourceChoices(),
            'default' => self::SOURCE_TEXT,
            'required' => 1,
            'positionList' => 30,
            'positionForm' => 400,
            'apiTitle' => 'Source',
            'apiDescription' => '`text`, `answer_code`, `entry` or `calculation`.',
        ];

        $propDefs['value'] = [
            'name' => 'value', 'dataType' => 'varchar(255)',
            'label' => KText::_('Text'),
            'type' => 'string',
            'required' => 0,
            'maxLength' => 255,
            'positionList' => 40,
            'positionForm' => 500,
            'appliesWhen' => ['source' => [self::SOURCE_TEXT]],
            'apiTitle' => 'Fixed value',
            'apiDescription' => 'The value, for source `text`.',
        ];

        $propDefs['question_id'] = [
            'name' => 'question_id', 'nullable' => true,
            'label' => KText::_('Question'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Select a question'),
            'modelClass' => 'ConfigboxModelQuestions',
            'modelMethod' => 'getQuestionsForAttributePicker',
            'required' => 0,
            'positionList' => 50,
            'positionForm' => 600,
            'appliesWhen' => ['source' => [self::SOURCE_ANSWER_CODE, self::SOURCE_ENTRY]],
            'apiTitle' => 'Question',
            'apiDescription' => 'The question read, for sources `answer_code` and `entry`.',
        ];

        $propDefs['calculation_id'] = [
            'name' => 'calculation_id', 'nullable' => true,
            'label' => KText::_('Calculation'),
            'type' => 'calculation',
            'showLinks' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('Select a calculation'),
            'modelClass' => 'ConfigboxModelCalculations',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 700,
            'appliesWhen' => ['source' => [self::SOURCE_CALCULATION]],
            'apiTitle' => 'Calculation',
            'apiDescription' => 'The calculation evaluated, for source `calculation`.',
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'group' => 'bom_item_id',
            'canSortBy' => true,
            'positionList' => 15,
            'positionForm' => 1000,
        ];

        return $propDefs;

    }

    /**
     * A name is needed, and the source it names: a question of the row's product, or a calculation.
     * @inheritDoc
     */
    public function prepareForStorage($data)
    {

        parent::prepareForStorage($data);

        $data->name = trim((string) $data->name);

        if ($data->name === '') {
            throw $this->refuse('name', KText::_('Give the attribute a name - the key production will see.'));
        }

        if (!array_key_exists((string) $data->source, self::getSourceChoices())) {
            throw $this->refuse('source', KText::_('Pick one of the offered sources.'));
        }

        $row = KenedoModel::getModel('ConfigboxModelBomItems')->getRecord((int) $data->bom_item_id);

        if (!$row) {
            throw $this->refuse('bom_item_id', KText::_('The attribute belongs to no materials row.'));
        }

        if ($data->source === self::SOURCE_ANSWER_CODE || $data->source === self::SOURCE_ENTRY) {

            if (empty($data->question_id)) {
                throw $this->refuse('question_id', KText::_('Pick the question the value comes from.'));
            }

            $questions = KenedoModel::getModel('ConfigboxModelQuestions');
            $question = $questions->getRecord((int) $data->question_id);

            if (!$question || (int) $questions->getRuleScopeProductId($question) !== (int) $row->product_id) {
                throw $this->refuse('question_id', KText::_('The question belongs to another product.'));
            }

        } else {
            $data->question_id = null;
        }

        if ($data->source === self::SOURCE_CALCULATION) {
            if (empty($data->calculation_id)) {
                throw $this->refuse('calculation_id', KText::_('Pick the calculation.'));
            }
        } else {
            $data->calculation_id = null;
        }

        if ($data->source !== self::SOURCE_TEXT) {
            $data->value = '';
        }

        return true;

    }

    public function afterStore($id, $wasInsert)
    {
        ConfigboxBomChangesHelper::recordStore($this, $id, $wasInsert);
        $record = $this->getRecord($id);
        ConfigboxBomHelper::runReferencesAfterChange($record ? (int) $this->productIdOfRow((int) $record->bom_item_id) : 0);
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

    /**
     * @param int $rowId
     * @return int
     */
    protected function productIdOfRow($rowId)
    {
        $row = KenedoModel::getModel('ConfigboxModelBomItems')->getRecord((int) $rowId);
        return $row ? (int) $row->product_id : 0;
    }

    /**
     * The product an attribute's calculation may come from: its row's.
     *
     * @inheritDoc
     */
    public function getRuleScopeProductId($data)
    {

        if (is_object($data) && !empty($data->bom_item_id)) {
            $row = KenedoModel::getModel('ConfigboxModelBomItems')->getRecord((int) $data->bom_item_id);
            return $row ? (int) $row->product_id : 0;
        }

        return 0;

    }

    public function describeRecord($id)
    {
        $record = is_object($id) ? $id : $this->getRecord($id);
        $id = is_object($id) ? (int) $id->id : (int) $id;
        return $record ? KText::sprintf('attribute %s of materials row ID %s', $record->name, intval($record->bom_item_id)) : KText::sprintf('materials row attribute ID %s', intval($id));
    }

}
