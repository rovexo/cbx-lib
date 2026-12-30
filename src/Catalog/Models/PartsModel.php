<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use CbSettings;
use ConfigboxApiTokenHelper;
use ConfigboxBomHelper;
use ConfigboxRecordPart;
use ConfigboxWritePart;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function array_keys;
use function count;
use function in_array;
use function intval;
use function is_object;
use function max;
use function str_replace;
use function trim;

/**
 * The parts catalogue: a REFERENCE to the ERP, not a copy of it.
 *
 * A part is a number, a title, a unit and where it came from. Nothing about the configurator lives
 * here - the materials list's rows point at parts, never the other way round. The part number is
 * unique across the whole install because it is the one key a human, a CSV, a product package and an
 * adopting import can all agree on.
 *
 * `status`: active | provisional (typed by hand, waiting for an import to adopt it) | obsolete (gone
 * from its source; kept because rows point at it).
 *
 * @method ConfigboxRecordPart|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordPart[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWritePart getDataFromRequest()
 * @see docs/internal/specs/com_configbox_bom_proposal.md
 */
#[LegacyName('ConfigboxModelParts')]
class PartsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'parts';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_PROVISIONAL = 'provisional';
    public const STATUS_OBSOLETE = 'obsolete';

    public function getEntityName()
    {
        return 'part';
    }

    public function getApiArea()
    {
        return ConfigboxApiTokenHelper::AREA_MATERIALS;
    }

    public function getTableName()
    {
        return '#__cbx_bom_parts';
    }

    public function getTableKey()
    {
        return 'id';
    }

    /**
     * @return string[] status key => label
     */
    public static function getStatusChoices()
    {
        return [
            self::STATUS_ACTIVE      => KText::_('Active'),
            self::STATUS_PROVISIONAL => KText::_('Provisional'),
            self::STATUS_OBSOLETE    => KText::_('Obsolete'),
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

        $propDefs['part_number'] = [
            'name' => 'part_number', 'unique' => true, 'dataType' => 'varchar(100)',
            'label' => KText::_('Part number'),
            'tooltip' => KText::_('The number the ERP knows the part by. Unique across the catalogue.'),
            'type' => 'string',
            'required' => 1,
            'maxLength' => 100,
            'positionList' => 20,
            'canSortBy' => true,
            'addSearchBox' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminparts',
            'listCellWidth' => '180px',
            'positionForm' => 200,
            'apiTitle' => 'Part number',
            'apiDescription' => 'The ERP\'s article number. Unique across the catalogue, and what product packages and imports match a part by. A string - leading zeros are kept.',
        ];

        $propDefs['title'] = [
            'name' => 'title', 'dataType' => 'varchar(255)',
            'label' => KText::_('Title'),
            'type' => 'string',
            'required' => 1,
            'maxLength' => 255,
            'positionList' => 30,
            'canSortBy' => true,
            'addSearchBox' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminparts',
            'positionForm' => 300,
            'apiTitle' => 'Title',
            'apiDescription' => 'The part\'s description as the ERP has it. A plain string, not translatable.',
        ];

        $propDefs['description'] = [
            'readNullable' => true,
            'name' => 'description', 'dataType' => 'text',
            'label' => KText::_('Description'),
            'type' => 'string',
            'required' => 0,
            'maxLength' => 4000,
            'style' => 'width: 100%;',
            'positionForm' => 400,
            'apiTitle' => 'Description',
            'apiDescription' => 'Longer text about the part, for the people reading a materials list.',
        ];

        $propDefs['unit'] = [
            'name' => 'unit', 'dataType' => 'varchar(20)',
            'label' => KText::_('Unit'),
            'tooltip' => KText::_('The unit quantities are counted in, as the ERP names it - pc, m, m2, kg, l.'),
            'type' => 'string',
            'default' => 'pc',
            'required' => 1,
            'maxLength' => 20,
            'positionList' => 40,
            'listCellWidth' => '60px',
            'positionForm' => 500,
            'apiTitle' => 'Unit of measure',
            'apiDescription' => 'The unit quantities of this part are counted in, as the ERP names it: pc, m, m2, kg, l. Free text.',
        ];

        $propDefs['pack_size'] = [
            'name' => 'pack_size', 'nullable' => true,
            'label' => KText::_('Pack size'),
            'tooltip' => KText::_('How many units come in one pack. A materials row can round its quantity up to whole packs.'),
            'type' => 'number',
            'required' => 0,
            'positionForm' => 600,
            'apiTitle' => 'Pack size',
            'apiDescription' => 'Units per pack, for rows that round up to whole packs. Empty when the part is not packed.',
        ];

        $propDefs['weight'] = [
            'name' => 'weight', 'nullable' => true,
            'label' => KText::_('Weight per unit'),
            'tooltip' => KText::_('In the store\'s weight unit. Feeds the weight total of a materials list.'),
            'type' => 'number',
            'unit' => CbSettings::getInstance()->get('weightunits'),
            'required' => 0,
            'positionForm' => 700,
            'apiTitle' => 'Weight per unit',
            'apiDescription' => 'Weight of one unit in the store\'s weight unit, for the weight roll-up of a materials list. Empty when unknown.',
        ];

        $propDefs['unit_cost'] = [
            'name' => 'unit_cost', 'nullable' => true,
            'label' => KText::_('Cost per unit'),
            'tooltip' => KText::_('Optional. In the base currency. Only used for the cost total of a materials list, and only shown to users who may see costs.'),
            'type' => 'number',
            'required' => 0,
            'positionForm' => 800,
            'apiTitle' => 'Cost per unit',
            'apiDescription' => 'Purchase cost of one unit in the base currency, for the cost roll-up. Optional; many shops leave it empty.',
        ];

        $propDefs['revision'] = [
            'name' => 'revision', 'dataType' => 'varchar(40)',
            'label' => KText::_('Revision'),
            'type' => 'string',
            'required' => 0,
            'maxLength' => 40,
            'positionForm' => 900,
            'apiTitle' => 'Revision',
            'apiDescription' => 'The part\'s revision or version as the ERP tracks it, if it does. Frozen onto order lines.',
        ];

        $propDefs['status'] = [
            'name' => 'status', 'dataType' => 'varchar(20)',
            'label' => KText::_('Status'),
            'type' => 'dropdown',
            'choices' => self::getStatusChoices(),
            'default' => self::STATUS_ACTIVE,
            'required' => 1,
            'positionList' => 50,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'listCellWidth' => '100px',
            'positionForm' => 1000,
            'apiTitle' => 'Status',
            'apiDescription' => '`active`, `provisional` (created by hand, adopted by the next import that delivers the same part number) or `obsolete` (no longer in its source; kept because rows may point at it).',
        ];

        $propDefs['source_id'] = [
            'name' => 'source_id', 'nullable' => true,
            'label' => KText::_('Source'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Made by hand'),
            'modelClass' => 'ConfigboxModelPartSources',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionList' => 60,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'listCellWidth' => '140px',
            'positionForm' => 1100,
            'apiTitle' => 'Part source',
            'apiDescription' => 'The import this part came from, or empty for a part made by hand.',
        ];

        $propDefs['external_id'] = [
            'name' => 'external_id', 'nullable' => true, 'dataType' => 'varchar(190)',
            'label' => KText::_('ID in the source'),
            'tooltip' => KText::_('The record key the source system uses. Set by the import.'),
            'type' => 'string',
            'required' => 0,
            'maxLength' => 190,
            'positionForm' => 1200,
            'apiTitle' => 'External id',
            'apiDescription' => 'The source system\'s own key for this part. Set by the import; empty for hand-made parts.',
        ];

        $propDefs['last_synced_at'] = [
            'name' => 'last_synced_at',
            'label' => KText::_('Last import'),
            'type' => 'datetime',
            'required' => 0,
            'invisible' => true,
            'positionForm' => 1300,
            'apiTitle' => 'Last synced at',
            'apiDescription' => 'When an import last confirmed this part. Empty for hand-made parts.',
        ];

        $propDefs['last_sync_run_id'] = [
            'name' => 'last_sync_run_id',
            'label' => KText::_('Last import run'),
            'type' => 'number',
            'required' => 0,
            'nullable' => true,
            'invisible' => true,
            'positionForm' => 1310,
            'apiTitle' => 'Last import run',
            'apiDescription' => 'The id of the import run that last delivered this part (see part-sync-run). Set by the import, empty for a hand-made part. A complete full run marks every part it did not deliver obsolete, using this id.',
        ];

        $propDefs['created_at'] = [
            'name' => 'created_at',
            'label' => KText::_('Created'),
            'type' => 'datetime',
            'required' => 0,
            'invisible' => true,
            'positionForm' => 1400,
            'apiTitle' => 'Created at',
            'apiDescription' => 'When the part was first recorded.',
        ];

        $propDefs['updated_at'] = [
            'name' => 'updated_at',
            'label' => KText::_('Updated'),
            'type' => 'datetime',
            'required' => 0,
            'invisible' => true,
            'positionForm' => 1500,
            'apiTitle' => 'Updated at',
            'apiDescription' => 'When the part was last changed, by hand or by an import.',
        ];

        return $propDefs;

    }

    /**
     * A part typed by hand is provisional until an import adopts it; the status is not the operator's
     * to pick for a part that came from a source, and the timestamps are the model's.
     * @inheritDoc
     */
    public function prepareForStorage($data)
    {

        parent::prepareForStorage($data);

        $data->part_number = trim((string) $data->part_number);

        if (!in_array($data->status, array_keys(self::getStatusChoices()), true)) {
            throw $this->refuse('status', KText::_('Pick one of the offered statuses.'));
        }

        $now = KenedoTimeHelper::getNormalizedTime('now', 'datetime');

        if ($this->isInsert($data)) {
            $data->created_at = $now;
        }
        $data->updated_at = $now;

        return true;

    }

    public function describeRecord($id)
    {
        $record = is_object($id) ? $id : $this->getRecord($id);
        $id = is_object($id) ? (int) $id->id : (int) $id;
        return $record ? KText::sprintf('part %s %s', $record->part_number, $record->title) : KText::sprintf('part ID %s', intval($id));
    }

    /**
     * A part that a materials row, a grid cell or a kit still points at may not go - the readable
     * refusal here, the RESTRICT foreign keys as the backstop.
     * @inheritDoc
     */
    public function canDelete($id)
    {

        parent::canDelete($id);

        $uses = ConfigboxBomHelper::describeUsesOfPart($id);

        if (count($uses)) {

            $refusal = null;

            foreach ($uses as $use) {

                $message = KText::sprintf('You cannot remove %s, it is used by %s. Please change that first.', $this->describeRecord($id), $use);

                if ($refusal === null) {
                    $refusal = new KenedoValidationException($message);
                } else {
                    $refusal->absorb(new KenedoValidationException($message));
                }

            }

            throw $refusal;

        }

        return true;

    }

    /**
     * What a row's part picker offers: every part that is not obsolete, by part number.
     *
     * @return ConfigboxRecordPart[]
     */
    public function getRecordsForPicker()
    {
        return $this->getRecords(['parts.status' => [self::STATUS_ACTIVE, self::STATUS_PROVISIONAL]], [], ['propertyName' => 'part_number', 'direction' => 'ASC']);
    }

    /**
     * The parts a picker offers for a typed term: number or title containing it, active or
     * provisional, numbers starting with the term first - a prepared query with a LIMIT, so a
     * catalogue of any size answers in one round trip.
     *
     * @param string $term
     * @param int $limit
     * @param string[] $fields The picker's fields (ignored: number and title are what a part is found by)
     * @return stdClass[]
     */
    public function searchForPicker($term, $limit = 50, array $fields = [])
    {

        $db = KenedoPlatform::getDb();
        $term = trim((string) $term);
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';
        $prefix = str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';

        $db->setPreparedQuery(
            "SELECT `id`, `part_number`, `title`, `unit`, `status` FROM `#__cbx_bom_parts`
			WHERE `status` IN ('".self::STATUS_ACTIVE."', '".self::STATUS_PROVISIONAL."')
			AND (:term = '' OR `part_number` LIKE :like OR `title` LIKE :like2)
			ORDER BY (`part_number` LIKE :prefix) DESC, `part_number` ASC
			LIMIT ".max(1, (int) $limit),
            ['term' => $term, 'like' => $like, 'like2' => $like, 'prefix' => $prefix]
        );

        return $db->loadObjectList() ?: [];

    }

    /**
     * The part with the given number, whatever its source, or NULL.
     *
     * @param string $partNumber
     * @return ConfigboxRecordPart|null
     */
    public function getRecordByPartNumber($partNumber)
    {

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery('SELECT `id` FROM `#__cbx_bom_parts` WHERE `part_number` = :number', ['number' => trim((string) $partNumber)]);
        $id = (int) $db->loadResult();

        return $id ? $this->getRecord($id) : null;

    }

}
