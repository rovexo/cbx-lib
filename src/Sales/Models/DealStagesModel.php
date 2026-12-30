<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Models;

use Commerce2DealService;
use ConfigboxRecordDealStage;
use ConfigboxWriteDealStage;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function is_array;
use function preg_match;
use function strtolower;
use function trim;

/**
 * The stages of the deal pipeline on sales partner quotes (Commerce2DealService): the store's own list,
 * in its order, each with a stable key a CRM integration maps by and the win probability a deal gets
 * when it moves there. Back office: Commerce > Deal stages. Seeded by migration 3.8.250 with four stages
 * modelled on Pipedrive's default pipeline.
 *
 * @method ConfigboxRecordDealStage|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordDealStage[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteDealStage getDataFromRequest()
 */
#[LegacyName('ConfigboxModelDealstages')]
class DealStagesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'dealstages';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'deal-stage';
    }

    /**
     * @return string Table used for storage
     */
    public function getTableName()
    {
        return '#__cbx_deal_stage';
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
            'positionForm' => 100,
        ];

        $propDefs['title'] = [
            'name' => 'title',
            'label' => KText::_('DEAL_STAGE_LABEL_TITLE', 'Stage'),
            'type' => 'translatable',
            'langType' => Commerce2DealService::STAGE_LANG_TYPE,
            'required' => 1,
            'positionList' => 20,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'admindealstages',
            'positionForm' => 200,
            'apiTitle' => 'Stage name',
            'apiDescription' => 'The stage as sales partners read it, per language.',
        ];

        $propDefs['stage_key'] = [
            'name' => 'stage_key', 'dataType' => 'varchar(64)',
            'label' => KText::_('DEAL_STAGE_LABEL_KEY', 'Key'),
            'tooltip' => KText::_('DEAL_STAGE_TOOLTIP_KEY', 'A short fixed name for this stage, in small letters, digits and underscores, for example negotiation. Connected systems such as a CRM recognise the stage by it, so keep it once it is in use.'),
            'type' => 'string',
            'required' => 1,
            'unique' => true,
            'positionList' => 30,
            'positionForm' => 300,
            'apiTitle' => 'Key',
            'apiDescription' => 'The stage\'s stable identifier (lowercase letters, digits, underscores) - what an integration maps to its own pipeline, e.g. to a Salesforce StageName. Keep it once deals use the stage.',
        ];

        $propDefs['probability'] = [
            'name' => 'probability', 'dataType' => 'tinyint unsigned',
            'label' => KText::_('DEAL_STAGE_LABEL_PROBABILITY', 'Win probability'),
            'tooltip' => KText::_('DEAL_STAGE_TOOLTIP_PROBABILITY', 'How likely a deal in this stage is to be won, in percent. A deal gets it when it moves to the stage.'),
            'type' => 'number', 'numberType' => 'integer',
            'min' => 0, 'max' => 100,
            'unit' => '%',
            'default' => 0,
            'required' => 1,
            'positionList' => 40,
            'positionForm' => 400,
            'apiTitle' => 'Default win probability',
            'apiDescription' => 'Percent, 0 to 100 - what a deal\'s probability becomes when it moves to this stage.',
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'canSortBy' => true,
            'positionList' => 15,
            'positionForm' => 500,
            'apiTitle' => 'Position',
            'apiDescription' => 'Where the stage stands in the pipeline - stages are shown from the lowest number to the highest.',
        ];

        $propDefs['published'] = [
            'name' => 'published',
            'label' => KText::_('Active'),
            'type' => 'published',
            'default' => 1,
            'positionList' => 100,
            'listCellWidth' => '50px',
            'positionForm' => 600,
            'apiTitle' => 'Active',
            'apiDescription' => 'Whether sales partners can move deals to this stage. Deals already in a stage that is switched off stay there.',
        ];

        return $propDefs;
    }

    /**
     * A stage's title is never empty for reading: see Commerce2DealService::pickTitle().
     *
     * @inheritDoc
     */
    public function getRecord($id, $languageTag = '')
    {
        $record = parent::getRecord($id, $languageTag);
        if ($record) {
            $this->fillTitle($record, $languageTag);
        }
        return $record;
    }

    /**
     * @inheritDoc
     */
    public function getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
    {
        $records = parent::getRecords($filters, $pagination, $sortSpecs, $languageTag, $countOnly);
        if (is_array($records)) {
            foreach ($records as $record) {
                $this->fillTitle($record, $languageTag);
            }
        }
        return $records;
    }

    /**
     * Fills the plain `title` alone - the ones per language (title_de_DE) stay as stored, forms write them back.
     *
     * @param stdClass $record
     * @param string $languageTag '' for the reader's language
     * @return void
     */
    protected function fillTitle($record, $languageTag)
    {
        if (!empty($record->id) && trim((string) ($record->title ?? '')) === '') {
            $record->title = Commerce2DealService::getTitle((int) $record->id, $languageTag);
        }
    }

    /**
     * A key a program can rely on: lowercase letters, digits and underscores.
     *
     * @param stdClass $data
     * @param string $context
     * @return bool
     * @throws KenedoValidationException
     */
    public function validateData($data, $context = '')
    {

        if (isset($data->stage_key)) {
            $data->stage_key = strtolower(trim((string) $data->stage_key));
            if ($data->stage_key !== '' && !preg_match('/^[a-z0-9_]{1,64}$/', $data->stage_key)) {
                throw new KenedoValidationException(KText::_('DEAL_STAGE_KEY_INVALID', 'Please use only small letters, digits and underscores for the key.'), [
                    ['field' => 'stage_key', 'message' => KText::_('DEAL_STAGE_KEY_INVALID', 'Please use only small letters, digits and underscores for the key.')],
                ]);
            }
        }

        return parent::validateData($data, $context);
    }

    public function afterStore($id, $wasInsert)
    {
        Commerce2DealService::forgetStages();
        return true;
    }

}
