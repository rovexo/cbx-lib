<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use CbSettings;
use ConfigboxApiTokenHelper;
use ConfigboxBomChangesHelper;
use ConfigboxBomHelper;
use ConfigboxBomRowKindRegistry;
use ConfigboxModelBomGroups;
use ConfigboxModelBomKits;
use ConfigboxModelParts;
use ConfigboxModelQuestions;
use ConfigboxProviderSettings;
use ConfigboxRecordMaterialsRow;
use ConfigboxWriteMaterialsRow;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Types\BomchoicesProperty as KenedoPropertyBomchoices;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_key_exists;
use function array_merge;
use function count;
use function in_array;
use function intval;
use function is_object;
use function trim;

/**
 * A row of a product's materials list: WHICH part, HOW MUCH of it, and WHEN.
 *
 * Which part is the row's `kind`: a fixed part, or (later phases) one chosen by answer from a grid,
 * one whose number a pattern builds, a kit. How much is its `measure`: a quantity - a number or a
 * calculation - or a cut piece, pieces x length (x width), with the consumption derived. When is a
 * rule in the same language questions and answers use, evaluated against the cart position; an
 * empty rule means always, and a row inside a group is considered only while the group's own
 * condition holds.
 *
 * Rows are INDEPENDENT: no row reads another row's result and there is no evaluation order. Every
 * row whose condition holds is included - there is no first-match; mutually exclusive alternatives
 * are what "chosen by answer" is for. What is never done is dropping a row silently: a part the
 * catalogue does not know, a formula that fails, an obsolete part each become a visible problem.
 *
 * @method ConfigboxRecordMaterialsRow|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordMaterialsRow[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteMaterialsRow getDataFromRequest()
 * @see ConfigboxBomHelper::resolve
 */
#[LegacyName('ConfigboxModelBomItems')]
class BomItemsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'bomitems';

    public const KIND_PART = 'part';
    public const KIND_CHOICE = 'choice';
    public const KIND_PATTERN = 'pattern';
    public const KIND_KIT = 'kit';

    public const MEASURE_QUANTITY = 'quantity';
    public const MEASURE_CUT = 'cut';

    public const ROUNDING_NONE = 'none';
    public const ROUNDING_WHOLE = 'whole';
    public const ROUNDING_PACK = 'pack';

    public function getEntityName()
    {
        return 'materials-row';
    }

    public function getApiArea()
    {
        return ConfigboxApiTokenHelper::AREA_MATERIALS;
    }

    public function getTableName()
    {
        return '#__cbx_bom_items';
    }

    public function getTableKey()
    {
        return 'id';
    }

    /**
     * @return string[]
     */
    public static function getMeasureChoices()
    {
        return [
            self::MEASURE_QUANTITY => KText::_('A quantity'),
            self::MEASURE_CUT      => KText::_('Cut to size'),
        ];
    }

    /**
     * @return string[]
     */
    public static function getRoundingChoices()
    {
        return [
            self::ROUNDING_NONE  => KText::_('Not at all'),
            self::ROUNDING_WHOLE => KText::_('Up to a whole unit'),
            self::ROUNDING_PACK  => KText::_('Up to whole packs'),
        ];
    }

    /**
     * @return string[]
     */
    public static function getCutUnitChoices()
    {
        return [
            'mm' => KText::_('mm'),
            'cm' => KText::_('cm'),
            'm'  => KText::_('m'),
            'in' => KText::_('in'),
        ];
    }

    /**
     * A kind's `showWhen` names sibling settings by their own names; the form knows them by their
     * prefixed property names.
     *
     * @param string $kindKey
     * @param array<string, mixed> $showWhen
     * @return array<string, array<array-key, mixed>>
     */
    protected static function prefixedShowWhen($kindKey, array $showWhen)
    {
        $out = [];
        foreach ($showWhen as $name => $values) {
            $out['ksetting_'.$kindKey.'_'.$name] = (array) $values;
        }
        return $out;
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
            'apiDescription' => 'The product whose materials list this row belongs to. A row cannot move between products.',
        ];

        $propDefs['group_id'] = [
            'name' => 'group_id',
            'label' => KText::_('Group'),
            'tooltip' => KText::_('Optional. A group shares one condition among its rows, and this row is considered only while the group applies.'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('No group'),
            'joinAdditionalProps' => [
                ['propertyName' => 'title', 'selectAliasOverride' => 'group_title'],
                ['propertyName' => 'rules', 'selectAliasOverride' => 'group_rules'],
                ['propertyName' => 'published', 'selectAliasOverride' => 'group_published'],
            ],
            'modelClass' => 'ConfigboxModelBomGroups',
            'modelMethod' => 'getGroupsForRowPicker',
            'required' => 0,
            'positionList' => 20,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'listCellWidth' => '160px',
            'positionForm' => 300,
            'apiTitle' => 'Group',
            'apiDescription' => 'The group this row sits in, or empty. The group must belong to the same product.',
        ];

        $propDefs['kind'] = [
            'name' => 'kind', 'dataType' => 'varchar(20)',
            'label' => KText::_('Which part'),
            'type' => 'radio',
            'choices' => ConfigboxBomHelper::getRowKindChoices(),
            'default' => self::KIND_PART,
            'required' => 1,
            'positionForm' => 400,
            'apiTitle' => 'Kind',
            'apiDescription' => 'How the part is chosen: `part` (a fixed part, `part_id`), `choice` (a grid over the answers of `row_question_id` and optionally `column_question_id`, see `choices`), `pattern` (the part whose number `part_number_pattern` yields from the chosen answers\' SKUs), `kit` (every part of `kit_id`, times the kit\'s quantities), or the key of a custom kind this install ships (a class under bom_row_kinds - `runlength` comes with the component); a custom kind takes its settings through `ksetting_<kind>_<field>` fields.',
        ];

        $propDefs['part_id'] = [
            'name' => 'part_id',
            'label' => KText::_('Part'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'part_number',
            'defaultlabel' => KText::_('Select a part'),
            'joinAdditionalProps' => [
                ['propertyName' => 'part_number', 'selectAliasOverride' => 'part_number'],
                ['propertyName' => 'title', 'selectAliasOverride' => 'part_title'],
                ['propertyName' => 'unit', 'selectAliasOverride' => 'part_unit'],
                ['propertyName' => 'status', 'selectAliasOverride' => 'part_status'],
                ['propertyName' => 'pack_size', 'selectAliasOverride' => 'part_pack_size'],
            ],
            'modelClass' => 'ConfigboxModelParts',
            'modelMethod' => 'getRecordsForPicker',
            // Number and title in the option, and a server-side search once the catalogue is large.
            'pickerSearch' => ['fields' => ['part_number', 'title'], 'threshold' => 200, 'limit' => 50],
            'required' => 0,
            'canSortBy' => true,
            'addSearchBox' => true,
            'positionForm' => 500,
            'appliesWhen' => ['kind' => [self::KIND_PART]],
            'apiTitle' => 'Part',
            'apiDescription' => 'The part this row needs, by its catalogue id. Required for kind `part`, ignored otherwise.',
        ];

        // The listing's one "what" column, read from the record: a part number, the grid's axes, the
        // pattern, the kit. Nothing is stored through it.
        $propDefs['what'] = [
            'name' => 'what',
            'label' => KText::_('Part'),
            'type' => 'bomrowwhat',
            'positionList' => 30,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminbomitems',
        ];

        // Its sibling for the amount: the fixed quantity, the calculation's name or the cut, with the
        // scrap and rounding after it - the stored quantity alone reads "1.0000" on every calculated row.
        $propDefs['how_many'] = [
            'name' => 'how_many',
            'label' => KText::_('Quantity'),
            'type' => 'bomrowhowmany',
            'positionList' => 40,
        ];

        // TWO JOINS TO ONE MODEL SHARE ONE TABLE ALIAS in Kenedo (the parent model's name), so the
        // second join's ON clause replaces the first's and any joined column - a display value, a
        // joinAdditionalProps name - reads the wrong question. The axes therefore carry no joined
        // columns; whatever needs a question's name looks it up (ConfigboxBomHelper::questionName).
        $propDefs['row_question_id'] = [
            'name' => 'row_question_id', 'nullable' => true,
            'label' => KText::_('Question to choose by'),
            'tooltip' => KText::_('Each answer of this question gets a cell in the grid below saying which part it means. Only questions with answers can be chosen by.'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => CbSettings::getInstance()->get('use_internal_question_names') ? 'internal_name' : 'title',
            'defaultlabel' => KText::_('Select Question'),
            'modelClass' => 'ConfigboxModelQuestions',
            'modelMethod' => 'getQuestionsForGridAxisPicker',
            'required' => 0,
            'positionForm' => 510,
            'appliesWhen' => ['kind' => [self::KIND_CHOICE]],
            'apiTitle' => 'Question to choose by',
            'apiDescription' => 'For kind `choice`: the question whose answers pick the part - the grid\'s rows. Must be a question of the product with predefined answers.',
        ];

        $propDefs['column_question_id'] = [
            'name' => 'column_question_id', 'nullable' => true,
            'label' => KText::_('Second question to choose by'),
            'tooltip' => KText::_('Optional. With a second question the grid has one cell per pair of answers - frame colour by handle style.'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => CbSettings::getInstance()->get('use_internal_question_names') ? 'internal_name' : 'title',
            'defaultlabel' => KText::_('No second question'),
            'modelClass' => 'ConfigboxModelQuestions',
            'modelMethod' => 'getQuestionsForGridAxisPicker',
            'required' => 0,
            'positionForm' => 520,
            'appliesWhen' => ['kind' => [self::KIND_CHOICE]],
            'apiTitle' => 'Second question to choose by',
            'apiDescription' => 'For kind `choice`, optional: a second question - the grid\'s columns. Empty for a one-dimensional grid.',
        ];

        $propDefs['choices'] = [
            'name' => 'choices',
            'label' => KText::_('Which part each answer means'),
            'type' => 'bomchoices',
            'positionForm' => 530,
            'appliesWhen' => ['kind' => [self::KIND_CHOICE]],
            'apiTitle' => 'Grid',
            'apiDescription' => 'For kind `choice`: the cells, one per answer (or pair of answers) - `{row_answer_id, column_answer_id, part_id}`. `column_answer_id` is 0 without a second question. A `part_id` of null says the combination needs no part; an answer with no cell is undecided and resolves to a problem line. Sending the field replaces every cell; leaving it out keeps them.',
        ];

        $propDefs['part_number_pattern'] = [
            'name' => 'part_number_pattern', 'dataType' => 'varchar(255)', 'nullable' => true,
            'label' => KText::_('Part number pattern'),
            'tooltip' => KText::_('The part number to look up, with each placeholder in braces replaced by the chosen answer\'s SKU - or by what the customer typed, for a question without answers. A placeholder is a question\'s internal name in braces, as in PRF-, then frame in braces, a dash, then width in braces. A number the catalogue does not have is a problem on the line, never silently nothing.'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 540,
            'appliesWhen' => ['kind' => [self::KIND_PATTERN]],
            'apiTitle' => 'Part number pattern',
            'apiDescription' => 'For kind `pattern`: the part number with placeholders in braces naming the product\'s questions by internal name - `PRF-{frame}-{width}`. Each is replaced by the chosen answer\'s SKU (or the typed value for a question without answers); the part with the resulting number is the line\'s part.',
        ];

        // A custom kind's settings as REAL form rows, shown for the chosen kind - the arrangement of
        // a part source's adapter fields. The `kind_settings` property below is the blob's one writer.
        $position = 560;
        try {
            foreach (ConfigboxBomRowKindRegistry::getKinds() as $kindKey => $kindClass) {
                foreach ($kindClass->getConfigFields() as $field) {
                    $propDefs['ksetting_'.$kindKey.'_'.$field['name']] = [
                        'name' => 'ksetting_'.$kindKey.'_'.$field['name'],
                        'type' => 'providersetting',
                        'settingsRegistry' => 'bomkinds',
                        'label' => $field['label'],
                        'hideAdminLabel' => (($field['label'] ?? '') === '') ? 1 : 0,
                        'required' => !empty($field['required']) ? 1 : 0,
                        'tooltip' => isset($field['tooltip']) ? $field['tooltip'] : null,
                        'settingType' => $field['type'],
                        'settingName' => $field['name'],
                        'providerKey' => $kindKey,
                        'choices' => isset($field['choices']) ? $field['choices'] : [],
                        'default' => isset($field['default']) ? $field['default'] : '',
                        'helpText' => isset($field['helpText']) ? $field['helpText'] : '',
                        'appliesWhen' => array_merge(['kind' => [$kindKey]], self::prefixedShowWhen($kindKey, isset($field['showWhen']) ? (array) $field['showWhen'] : [])),
                        'positionForm' => $position++,
                    ];
                }
                $propDefs['ksetting_'.$kindKey.'_status'] = [
                    'name' => 'ksetting_'.$kindKey.'_status',
                    'type' => 'providersetting',
                    'settingsRegistry' => 'bomkinds',
                    'label' => '', 'hideAdminLabel' => 1,
                    'settingType' => 'status',
                    'settingName' => '_status',
                    'providerKey' => $kindKey,
                    'appliesWhen' => ['kind' => [$kindKey]],
                    'positionForm' => $position++,
                ];
            }
        } catch (Exception $e) {
            KLog::log('Materials row form: the row kind registry is unavailable: '.$e->getMessage(), 'error');
        }

        $propDefs['kind_settings'] = [
            'name' => 'kind_settings', 'nullable' => true, 'dataType' => 'mediumtext',
            'label' => KText::_('Kind settings'),
            'type' => 'bomkindsettings',
            'settingsRegistry' => 'bomkinds',
            'positionForm' => 599,
            'apiSensitive' => false,
            'apiTitle' => 'Kind settings',
            'apiDescription' => 'For a custom kind: its settings, written through the `ksetting_<kind>_<field>` fields the kind declares (see the row form) - the blob itself is not written directly.',
        ];

        $propDefs['kit_id'] = [
            'name' => 'kit_id', 'nullable' => true,
            'label' => KText::_('Kit'),
            'tooltip' => KText::_('Every part of the kit, each times the kit\'s quantity of it and this row\'s quantity. Rounding to packs rounds the parts that come in packs and leaves the others whole.'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('Select a kit'),
            'joinAdditionalProps' => [
                ['propertyName' => 'name', 'selectAliasOverride' => 'kit_name'],
            ],
            'modelClass' => 'ConfigboxModelBomKits',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 550,
            'appliesWhen' => ['kind' => [self::KIND_KIT]],
            'apiTitle' => 'Kit',
            'apiDescription' => 'For kind `kit`: the kit whose parts this row needs. A product transfer matches it by name on the target install.',
        ];

        $propDefs['measure'] = [
            'name' => 'measure', 'dataType' => 'varchar(20)',
            'label' => KText::_('How much'),
            'type' => 'radio',
            'choices' => self::getMeasureChoices(),
            'default' => self::MEASURE_QUANTITY,
            'required' => 1,
            'positionForm' => 600,
            'apiTitle' => 'Measure',
            'apiDescription' => '`quantity` - a number or a calculation - or `cut` - pieces x length (x width) in `cut_unit`, with the consumption in the part\'s unit derived from them.',
        ];

        $propDefs['quantity'] = [
            'name' => 'quantity',
            'label' => KText::_('Quantity'),
            'tooltip' => KText::_('Per configured unit, in the part\'s unit. Ignored when a calculation is chosen below.'),
            'type' => 'number',
            'decimals' => 4,
            'min' => 0,
            'default' => 1,
            'required' => 1,
            'positionForm' => 700,
            'appliesWhen' => ['measure' => [self::MEASURE_QUANTITY]],
            'apiTitle' => 'Quantity',
            'apiDescription' => 'Fixed quantity per configured unit, in the part\'s unit. Overridden by `quantity_calculation_id` when that is set.',
        ];

        $propDefs['quantity_calculation_id'] = [
            'name' => 'quantity_calculation_id', 'nullable' => true,
            'label' => KText::_('Quantity from a calculation'),
            'tooltip' => KText::_('The calculation\'s result is the quantity per configured unit. Wins over the fixed quantity.'),
            'type' => 'calculation',
            'showLinks' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('Fixed quantity'),
            'modelClass' => 'ConfigboxModelCalculations',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 800,
            'appliesWhen' => ['measure' => [self::MEASURE_QUANTITY]],
            'apiTitle' => 'Quantity calculation',
            'apiDescription' => 'A calculation of this product whose result is the quantity per configured unit. Empty means the fixed `quantity` is used.',
        ];

        $propDefs['cut_pieces'] = [
            'name' => 'cut_pieces', 'nullable' => true,
            'label' => KText::_('Number of pieces'),
            'tooltip' => KText::_('How many pieces per configured unit. Empty means one.'),
            'type' => 'number',
            'decimals' => 0,
            'min' => 0,
            'required' => 0,
            'positionForm' => 900,
            'appliesWhen' => ['measure' => [self::MEASURE_CUT]],
            'apiTitle' => 'Pieces',
            'apiDescription' => 'Number of pieces per configured unit, for a cut row. Empty means one; `cut_pieces_calculation_id` wins when set.',
        ];

        $propDefs['cut_pieces_calculation_id'] = [
            'name' => 'cut_pieces_calculation_id', 'nullable' => true,
            'label' => KText::_('Pieces from a calculation'),
            'type' => 'calculation',
            'showLinks' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('Fixed number'),
            'modelClass' => 'ConfigboxModelCalculations',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 1000,
            'appliesWhen' => ['measure' => [self::MEASURE_CUT]],
            'apiTitle' => 'Pieces calculation',
            'apiDescription' => 'A calculation giving the number of pieces. Empty means the fixed `cut_pieces`.',
        ];

        $propDefs['cut_length'] = [
            'name' => 'cut_length', 'nullable' => true,
            'label' => KText::_('Length'),
            'tooltip' => KText::_('Of one piece, in the unit chosen below. Ignored when a calculation is chosen.'),
            'type' => 'number',
            'decimals' => 4,
            'min' => 0,
            'required' => 0,
            'positionForm' => 1100,
            'appliesWhen' => ['measure' => [self::MEASURE_CUT]],
            'apiTitle' => 'Cut length',
            'apiDescription' => 'Length of one piece in `cut_unit`. `cut_length_calculation_id` wins when set; one of the two is required for a cut row.',
        ];

        $propDefs['cut_length_calculation_id'] = [
            'name' => 'cut_length_calculation_id', 'nullable' => true,
            'label' => KText::_('Length from a calculation'),
            'tooltip' => KText::_('For example the width the customer entered, plus an allowance.'),
            'type' => 'calculation',
            'showLinks' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('Fixed length'),
            'modelClass' => 'ConfigboxModelCalculations',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 1200,
            'appliesWhen' => ['measure' => [self::MEASURE_CUT]],
            'apiTitle' => 'Cut length calculation',
            'apiDescription' => 'A calculation giving the length of one piece in `cut_unit`.',
        ];

        $propDefs['cut_width'] = [
            'name' => 'cut_width', 'nullable' => true,
            'label' => KText::_('Width'),
            'tooltip' => KText::_('Optional, for sheet material. With a width the consumption is an area.'),
            'type' => 'number',
            'decimals' => 4,
            'min' => 0,
            'required' => 0,
            'positionForm' => 1300,
            'appliesWhen' => ['measure' => [self::MEASURE_CUT]],
            'apiTitle' => 'Cut width',
            'apiDescription' => 'Width of one piece in `cut_unit`, for sheet material. Empty for a length-only cut.',
        ];

        $propDefs['cut_width_calculation_id'] = [
            'name' => 'cut_width_calculation_id', 'nullable' => true,
            'label' => KText::_('Width from a calculation'),
            'type' => 'calculation',
            'showLinks' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('Fixed width or none'),
            'modelClass' => 'ConfigboxModelCalculations',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 1400,
            'appliesWhen' => ['measure' => [self::MEASURE_CUT]],
            'apiTitle' => 'Cut width calculation',
            'apiDescription' => 'A calculation giving the width of one piece in `cut_unit`.',
        ];

        $propDefs['cut_unit'] = [
            'name' => 'cut_unit', 'dataType' => 'varchar(10)',
            'label' => KText::_('Dimensions are in'),
            'type' => 'dropdown',
            'choices' => self::getCutUnitChoices(),
            'default' => 'mm',
            'required' => 1,
            'positionForm' => 1500,
            'appliesWhen' => ['measure' => [self::MEASURE_CUT]],
            'apiTitle' => 'Cut unit',
            'apiDescription' => 'The unit the cut dimensions are given in: `mm`, `cm`, `m` or `in`. The consumption is converted to the part\'s own unit (m, m2, ...).',
        ];

        $propDefs['scrap_percent'] = [
            'name' => 'scrap_percent',
            'label' => KText::_('Scrap allowance'),
            'tooltip' => KText::_('Added to the quantity before rounding. 10 means ten percent more.'),
            'type' => 'number',
            'numberType' => 'percent',
            'default' => 0,
            'required' => 0,
            'positionForm' => 1600,
            'apiTitle' => 'Scrap percent',
            'apiDescription' => 'Percentage added to the quantity for waste, applied before rounding. 0 for none.',
        ];

        $propDefs['rounding'] = [
            'name' => 'rounding', 'dataType' => 'varchar(20)',
            'label' => KText::_('Round the line total'),
            'tooltip' => KText::_('Applied once, to the whole order line - never per configured unit. Whole packs need a pack size on the part.'),
            'type' => 'dropdown',
            'choices' => self::getRoundingChoices(),
            'default' => self::ROUNDING_NONE,
            'required' => 1,
            'positionForm' => 1700,
            'apiTitle' => 'Rounding',
            'apiDescription' => '`none`, `whole` (up to a whole unit) or `pack` (up to a multiple of the part\'s pack size). Applied once, on the line total.',
        ];

        $propDefs['rules'] = [
            'name' => 'rules', 'nullable' => true,
            'label' => KText::_('When'),
            'tooltip' => KText::_('The condition under which this part is needed. Empty means always - or always while the group applies.'),
            'type' => 'rule',
            'textWhenNoRule' => KText::_('Always'),
            'editorHeadingNormal' => KText::_('Include this part if these conditions are met'),
            'editorHeadingNegated' => KText::_('Leave this part out if these conditions are met'),
            'required' => 0,
            'options' => 'ALLOW_RAW',
            'positionList' => 50,
            'positionForm' => 1800,
            'apiTitle' => 'Condition',
            'apiDescription' => 'Condition over the configuration deciding whether this row applies. Empty means always. Send the nested authoring form, not the stored token stream: `{"all": [{"question": 11, "operator": "==", "value": 22}]}`, with `any` and `not` available.',
        ];

        $propDefs['valid_from'] = [
            'name' => 'valid_from', 'dataType' => 'date',
            'label' => KText::_('Valid from'),
            'tooltip' => KText::_('Optional. The row applies from this day on - for a part changeover on a date, without touching the condition.'),
            'type' => 'datetime',
            'required' => 0,
            'positionForm' => 1900,
            'apiTitle' => 'Valid from',
            'apiDescription' => 'Date from which the row applies, or empty. For a part changeover on a known date.',
        ];

        $propDefs['valid_to'] = [
            'name' => 'valid_to', 'dataType' => 'date',
            'label' => KText::_('Valid until'),
            'tooltip' => KText::_('Optional. The row applies up to and including this day.'),
            'type' => 'datetime',
            'required' => 0,
            'positionForm' => 2000,
            'apiTitle' => 'Valid to',
            'apiDescription' => 'Last date on which the row applies, or empty.',
        ];

        $propDefs['is_finished_item'] = [
            'name' => 'is_finished_item',
            'label' => KText::_('This part is the finished product'),
            'tooltip' => KText::_('For a configuration the ERP already stocks as an item of its own. When this row applies, the order names that item and lists the other parts for information only.'),
            'type' => 'boolean',
            'default' => 0,
            'required' => 0,
            'positionForm' => 2100,
            'appliesWhen' => ['kind' => [self::KIND_PART]],
            'apiTitle' => 'Is the finished item',
            'apiDescription' => 'When true and the row applies, the part IS the configured product as the ERP stocks it; the other lines become informational.',
        ];

        $propDefs['note'] = [
            'name' => 'note', 'dataType' => 'varchar(255)',
            'label' => KText::_('Note'),
            'tooltip' => KText::_('For the people maintaining the list. Not shown on orders.'),
            'type' => 'string',
            'required' => 0,
            'maxLength' => 255,
            'positionForm' => 2200,
            'apiTitle' => 'Note',
            'apiDescription' => 'A maintainer\'s note. Never on an order.',
        ];

        $propDefs['attributes'] = [
            'name' => 'attributes',
            'label' => KText::_('Attributes for production'),
            'tooltip' => KText::_('Free values every line of this row carries to production and the ERP - a colour code from the chosen answer, an engraving text the customer typed, a drilling distance from a calculation.'),
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminbomitemattributes',
            'viewFilters' => [
                ['filterName' => 'bomitemattributes.bom_item_id', 'filterValueKey' => 'id'],
            ],
            'foreignKeyField' => 'bom_item_id',
            'parentKeyField' => 'id',
            'positionForm' => 2250,
            'apiTitle' => 'Attributes',
            'apiDescription' => 'The row\'s attributes for production (see materials-row-attribute): evaluated at resolve time and frozen as name => value on every line the row yields.',
        ];

        $propDefs['published'] = [
            'name' => 'published',
            'label' => KText::_('Active'),
            'default' => 1,
            'type' => 'published',
            'positionList' => 60,
            'canSortBy' => true,
            'listCellWidth' => '60px',
            'positionForm' => 2300,
            'apiTitle' => 'Active',
            'apiDescription' => 'An inactive row is ignored by the resolver.',
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'group' => 'product_id',
            'canSortBy' => true,
            'positionList' => 15,
            'positionForm' => 3000,
        ];

        return $propDefs;

    }

    /**
     * The checks a single property cannot make: the group is the product's, a kind or measure is one
     * we know, a cut row has a length, packs need a pack size.
     * @inheritDoc
     */
    public function prepareForStorage($data)
    {

        parent::prepareForStorage($data);

        if (!array_key_exists((string) $data->kind, ConfigboxBomHelper::getRowKindChoices())) {
            throw $this->refuse('kind', KText::_('Pick one of the offered kinds.'));
        }

        if (!array_key_exists((string) $data->measure, self::getMeasureChoices())) {
            throw $this->refuse('measure', KText::_('Pick one of the offered measures.'));
        }

        if (!array_key_exists((string) $data->rounding, self::getRoundingChoices())) {
            throw $this->refuse('rounding', KText::_('Pick one of the offered roundings.'));
        }

        if (!array_key_exists((string) $data->cut_unit, self::getCutUnitChoices())) {
            $data->cut_unit = 'mm';
        }

        if (!empty($data->group_id)) {

            $group = KenedoModel::getModel(ConfigboxModelBomGroups::class)->getRecord((int) $data->group_id);

            if (!$group || (int) $group->product_id !== (int) $data->product_id) {
                throw $this->refuse('group_id', KText::_('The group belongs to another product.'));
            }

        }

        // What each kind needs, and what it does not carry.
        if ($data->kind === self::KIND_PART) {

            if (empty($data->part_id)) {
                throw $this->refuse('part_id', KText::_('Pick the part.'));
            }

        } else {
            $data->part_id = null;
        }

        if ($data->kind === self::KIND_CHOICE) {

            if (empty($data->row_question_id)) {
                throw $this->refuse('row_question_id', KText::_('Pick the question to choose by.'));
            }

            $questions = KenedoModel::getModel(ConfigboxModelQuestions::class);

            foreach (['row_question_id', 'column_question_id'] as $axis) {

                if (empty($data->{$axis})) {
                    $data->{$axis} = null;
                    continue;
                }

                $question = $questions->getRecord((int) $data->{$axis});

                if (!$question || (int) $questions->getRuleScopeProductId($question) !== (int) $data->product_id) {
                    throw $this->refuse($axis, KText::_('The question belongs to another product.'));
                }

                if (!count(KenedoPropertyBomchoices::getAnswerIdsOfQuestion((int) $data->{$axis}))) {
                    throw $this->refuse($axis, KText::_('Only a question with predefined answers can be chosen by.'));
                }

            }

            if (!empty($data->column_question_id) && (int) $data->column_question_id === (int) $data->row_question_id) {
                throw $this->refuse('column_question_id', KText::_('The second question must differ from the first.'));
            }

        } else {
            $data->row_question_id = null;
            $data->column_question_id = null;
        }

        if ($data->kind === self::KIND_PATTERN) {

            $data->part_number_pattern = trim((string) $data->part_number_pattern);

            if ($data->part_number_pattern === '') {
                throw $this->refuse('part_number_pattern', KText::_('Write the part number pattern.'));
            }

            if (!count(ConfigboxBomHelper::placeholdersOfPattern($data->part_number_pattern))) {
                throw $this->refuse('part_number_pattern', KText::_('The pattern has no placeholder. Name at least one question in braces, or use a fixed part instead.'));
            }

            $questions = ConfigboxBomHelper::questionsByInternalName((int) $data->product_id);

            foreach (ConfigboxBomHelper::placeholdersOfPattern($data->part_number_pattern) as $placeholder) {
                if (!isset($questions[$placeholder])) {
                    throw $this->refuse('part_number_pattern', KText::sprintf('The pattern names %s, which is no question of the product. Use the question\'s internal name.', '{'.$placeholder.'}'));
                }
            }

        } else {
            $data->part_number_pattern = null;
        }

        if (ConfigboxBomRowKindRegistry::hasKind((string) $data->kind)) {

            $settings = ConfigboxProviderSettings::readBlob((string) $data->kind_settings);
            $problem = ConfigboxBomRowKindRegistry::getKind((string) $data->kind)->getConfigurationProblem($settings);

            if ($problem !== '') {
                throw new KenedoValidationException($problem);
            }

        } elseif (!in_array((string) $data->kind, [self::KIND_PART, self::KIND_CHOICE, self::KIND_PATTERN, self::KIND_KIT], true)) {
            throw $this->refuse('kind', KText::_('Pick one of the offered kinds.'));
        }

        if ($data->kind === self::KIND_KIT) {

            if (empty($data->kit_id)) {
                throw $this->refuse('kit_id', KText::_('Pick the kit.'));
            }

            if (!KenedoModel::getModel(ConfigboxModelBomKits::class)->getRecord((int) $data->kit_id)) {
                throw $this->refuse('kit_id', KText::_('There is no such kit.'));
            }

            // A kit's parts have their own quantities; a cut makes no sense over a bundle.
            if ($data->measure === self::MEASURE_CUT) {
                throw $this->refuse('measure', KText::_('A kit row is counted, not cut.'));
            }

        } else {
            $data->kit_id = null;
        }

        if ($data->measure === self::MEASURE_CUT) {

            if (empty($data->cut_length) && empty($data->cut_length_calculation_id)) {
                throw $this->refuse('cut_length', KText::_('A cut row needs a length, as a number or from a calculation.'));
            }

            // A cut row's plain quantity is not used; keep it at one so the record reads sensibly.
            $data->quantity = 1;
            $data->quantity_calculation_id = null;

        } else {

            $data->cut_pieces = null;
            $data->cut_pieces_calculation_id = null;
            $data->cut_length = null;
            $data->cut_length_calculation_id = null;
            $data->cut_width = null;
            $data->cut_width_calculation_id = null;

        }

        if ($data->rounding === self::ROUNDING_PACK && !empty($data->part_id)) {

            $part = KenedoModel::getModel(ConfigboxModelParts::class)->getRecord((int) $data->part_id);

            if ($part && (float) $part->pack_size <= 0) {
                throw $this->refuse('rounding', KText::sprintf('Rounding to packs needs a pack size on part %s.', $part->part_number));
            }

        }

        if (!empty($data->valid_from) && !empty($data->valid_to) && $data->valid_from > $data->valid_to) {
            throw $this->refuse('valid_to', KText::_('The row would end before it starts.'));
        }

        return true;

    }

    public function describeRecord($id)
    {

        $record = is_object($id) ? $id : $this->getRecord($id);
        $id = is_object($id) ? (int) $id->id : (int) $id;

        if (!$record) {
            return KText::sprintf('materials row ID %s', intval($id));
        }

        if ($record->kind === self::KIND_CHOICE) {
            $what = KText::sprintf('chosen by %s', ConfigboxBomHelper::questionName($record->row_question_id));
        } elseif ($record->kind === self::KIND_PATTERN) {
            $what = (string) $record->part_number_pattern;
        } elseif ($record->kind === self::KIND_KIT) {
            $what = KText::sprintf('kit %s', !empty($record->kit_name) ? $record->kit_name : intval($record->kit_id));
        } elseif (ConfigboxBomRowKindRegistry::hasKind((string) $record->kind)) {
            $what = ConfigboxBomRowKindRegistry::getKind((string) $record->kind)->describe($record, ConfigboxProviderSettings::readBlob((string) $record->kind_settings));
        } else {
            $what = !empty($record->part_number) ? $record->part_number : $record->kind;
        }

        return KText::sprintf('materials row %s of product %s, ID %s', $what, $record->product_title, intval($id));

    }

    /**
     * On a product copy the rows are copied as child entries of the product, with their rules and
     * calculations re-aimed by the base walk - and their group, which the base walk does not know
     * about, re-aimed here: a copied row must sit in the COPIED group, not the original's.
     *
     * @inheritDoc
     * @param int $recordId
     * @param array<array-key, mixed> $copyIds As produced by KenedoModel::recordCopyId
     * @return void
     */
    public function copyRulesAndCalculations($recordId, $copyIds)
    {

        parent::copyRulesAndCalculations($recordId, $copyIds);

        $record = $this->getRecord($recordId);

        if (!$record) {
            return;
        }

        $db = KenedoPlatform::getDb();
        $updates = [];

        if (!empty($record->group_id)) {
            $updates['group_id'] = (int) KenedoModel::getCopiedId($copyIds, 'bomgroups', $record->group_id);
        }

        // The grid's axis questions and its cells' answers: the copy's own, not the original's. An
        // axis question outside the copy resolves to itself, as a matrix axis does.
        foreach (['row_question_id', 'column_question_id'] as $axis) {
            if (!empty($record->{$axis})) {
                $updates[$axis] = (int) KenedoModel::getCopiedId($copyIds, 'questions', $record->{$axis});
            }
        }

        foreach ($updates as $column => $value) {
            if ((int) $value !== (int) $record->{$column}) {
                $db->setQuery('UPDATE `#__cbx_bom_items` SET `'.$column.'` = '.intval($value).' WHERE `id` = '.intval($recordId));
                $db->query();
            }
        }

        if ($record->kind === self::KIND_CHOICE) {

            $cells = KenedoPropertyBomchoices::getCells($recordId);

            foreach ($cells as &$cell) {
                $cell['row_answer_id'] = (int) KenedoModel::getCopiedId($copyIds, 'answers', $cell['row_answer_id']);
                if ($cell['column_answer_id']) {
                    $cell['column_answer_id'] = (int) KenedoModel::getCopiedId($copyIds, 'answers', $cell['column_answer_id']);
                }
            }
            unset($cell);

            KenedoPropertyBomchoices::writeCells($recordId, $cells);

        }

        if (count($updates)) {
            $this->forgetRecord($recordId);
        }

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
