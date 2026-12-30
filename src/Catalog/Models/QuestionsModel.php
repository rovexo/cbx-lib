<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use CbSettings;
use ConfigboxAssignmentsHelper;
use ConfigboxBomHelper;
use ConfigboxCacheHelper;
use ConfigboxCalculation;
use ConfigboxDatesHelper;
use ConfigboxModelAnswers;
use ConfigboxModelCalcMatrices;
use ConfigboxModelPages;
use ConfigboxQuestion;
use ConfigboxQuestionCalculatedinfo;
use ConfigboxRecordQuestion;
use ConfigboxRuleReferencesHelper;
use ConfigboxWriteQuestion;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Models\BomItemAttributesModel as ConfigboxModelBomItemAttributes;
use Rovexo\CbxCore\Catalog\Models\BomItemsModel as ConfigboxModelBomItems;
use Rovexo\CbxCore\Configurator\Models\CalcFormulasModel as ConfigboxModelCalcFormulas;
use Rovexo\CbxCore\Configurator\Models\CalculationsModel as ConfigboxModelCalculations;
use Rovexo\CbxCore\Configurator\Models\RalColorsModel as ConfigboxModelRalColors;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Files\Files as KenedoFileHelper;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Platform\OnlyWhere;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_filter;
use function array_keys;
use function array_merge;
use function array_shift;
use function array_values;
use function count;
use function ctype_xdigit;
use function floatval;
use function gettype;
use function implode;
use function in_array;
use function ini_get;
use function intval;
use function is_float;
use function is_integer;
use function is_numeric;
use function is_object;
use function is_scalar;
use function min;
use function preg_match;
use function sprintf;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function ucfirst;

/**
 * @method ConfigboxRecordQuestion|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordQuestion[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteQuestion getDataFromRequest()
 */
#[LegacyName('ConfigboxModelQuestions')]
class QuestionsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'questions';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'question';
    }

    /**
     * CB4: this model was renamed from ConfigboxModelAdminelements (the "element" entity became "question").
     * Keep loading the site's existing model_property_customization/adminelements.php customization file.
     * parent:: adds adminquestions.php - the name this model went by between that rename and the removal
     * of the admin prefix, and the one the migration guide told sites to rename their file to for a while.
     * @see KenedoModel::getCustomPropertyDefinitions
     */
    public function getLegacyCustomizationAliases()
    {
        return array_merge(parent::getLegacyCustomizationAliases(), ['adminelements']);
    }

    public function getTableName()
    {
        return '#__cbx_questions';
    }

    public function getTableKey()
    {
        return 'id';
    }

    /**
     * We do not state adminxrefelementoptions here because the copy method already copies those because of the
     * childentries property in this model
     * @return string
     */
    public function getChildModel()
    {
        return '';
    }

    public function getChildModelForeignKey()
    {
        return '';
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
            'canSortBy' => true,
            'positionForm' => 1000,
        ];

        $propDefs['general_start'] = [
            'name' => 'general_start',
            'type' => 'groupstart',
            'title' => KText::_('General'),
            'toggle' => true,
            'defaultState' => 'opened',
            'notes' => KText::_('GROUP_NOTE_ELEMENT_GENERAL', ''),
            'positionForm' => 2000,
        ];

        $propDefs['title'] = [
            'name' => 'title',
            'tooltip' => KText::_('TOOLTIP_ELEMENT_TITLE'),
            'label' => KText::_('Title'),
            'type' => 'translatable',
            'langType' => 4,
            'required' => 1,
            'positionList' => 10,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminquestions',
            'canSortBy' => true,
            'positionForm' => 3000,
            'apiTitle' => 'Title',
            'apiDescription' => 'The question as the customer reads it, shown as its heading and in summaries.',
        ];

        $propDefs['internal_name'] = [
            'name' => 'internal_name',
            'label' => KText::_('Internal Name'),
            'type' => 'string',
            'positionList' => 15,
            'canSortBy' => true,
            'positionForm' => 4000,
            'apiTitle' => 'Internal name',
            'apiDescription' => 'Stable identifier for this question, used in calculation formulas and rule conditions instead of the numeric id. Not shown to customers. Changing it breaks any formula that refers to it.',
        ];

        // Depending on CB settings, use the internal name as list edit link (or hide it from the form otherwise)
        $goInternal = CbSettings::getInstance()->get('use_internal_question_names');

        if ($goInternal) {
            $propDefs['internal_name']['positionList'] = 10;
            $propDefs['internal_name']['makeEditLink'] = true;
            unset($propDefs['title']['makeEditLink']);
        } else {
            $propDefs['internal_name']['invisible'] = true;
        }

        $propDefs['required'] = [
            'name' => 'required', 'default' => 0,
            'label' => KText::_('FIELD_LABEL_QUESTION_REQUIRED'),
            'type' => 'boolean',
            'tooltip' => KText::_('TOOLTIP_QUESTION_REQUIRED'),
            'positionForm' => 5900,
            'apiTitle' => 'Required',
            'apiDescription' => 'Whether the configuration can be completed while this question is unanswered. A required question that a rule has disabled does not block completion - only questions that currently apply do.',
            'appliesWhen' => [
                'question_type' => '!calculatedinfo',
            ],
        ];

        $propDefs['question_type'] =  [
            'name' => 'question_type',
            'label' => KText::_('FIELD_LABEL_QUESTION_TYPE'),
            'tooltip' => KText::_('TOOLTIP_QUESTION_TYPE'),
            // A dropdown on a new question; on a saved one the type stays, bar a change to a type the
            // stored type's class declares compatible (ConfigboxQuestion::getCompatibleTypes()) - the
            // question's rules, formulas and settings are written against what its selection IS.
            'type' => 'questiontype',
            'choices' => [
                'textbox' => KText::_('As text box'),
                'textarea' => KText::_('As multi line text box'),
                'checkbox' => KText::_('As checkbox'),
                'radiobuttons' => KText::_('As radio buttons'),
                'dropdown' => KText::_('As dropdown'),
                'upload' => KText::_('As file upload'),
                'calendar' => KText::_('As calendar'),
                'colorpicker' => KText::_('As color picker'),
                'ralcolorpicker' => KText::_('As RAL color picker'),
                'images' => KText::_('As clickable images'),
                'slider' => KText::_('As slider'),
                'choices' => KText::_('As choices plus text field'),
                'calculatedinfo' => KText::_('QUESTION_TYPE_CALCULATEDINFO', 'As text with calculated values, without an answer'),
            ],
            'default' => 'textbox',
            'positionForm' => 6000,
            'apiTitle' => 'Input type',
            'apiDescription' => 'Which input the configurator renders, and therefore what a selection means. `radiobuttons`, `dropdown`, `images` and `checkbox` take an answer id; `textbox`, `textarea`, `slider`, `calendar`, `colorpicker`, `ralcolorpicker` and `choices` take a literal value; `upload` takes a file; `calculatedinfo` takes nothing, it shows `info_text` with calculated values in it. This list may be extended by installed CUSTOM types (their values come from the customization\'s views/question_* folders); a custom type declares its own selection semantics — read the question projection\'s `selectionFormat`/`selectionSchema` for the exact value shape. Fields that apply only to one type are ignored for the others.',
        ];

        $customTypes = $this->getCustomQuestionTypes();
        $propDefs['question_type']['choices'] = array_merge($propDefs['question_type']['choices'], $customTypes);

        $propDefs['question_type']['apiDescription'] .= ' Fixed once the question is saved: a saved question can only change to a type that reads'
            .' the same kind of selection and declares the same fields - `radiobuttons`, `dropdown`, `images` and `checkbox` among themselves,'
            .' `textbox`, `textarea` and `choices` among themselves, a custom type whatever its class declares - because the question\'s rules,'
            .' formulas and settings are written against what its selection is. Any other change is refused; create a new question instead.';

        // The apiDescription names every stock value; the installed CUSTOM types join it here so
        // the description keeps naming ALL enum values whatever this install has (a description
        // that names some values but not others reads as if the others were mistakes).
        if (count($customTypes)) {
            $propDefs['question_type']['apiDescription'] .= ' Custom types installed here: `'
                .implode('`, `', array_keys($customTypes)).'`.';
        }

        $propDefs['calendar_first_day'] = [
            'name' => 'calendar_first_day', 'nullable' => true,
            'label' => KText::_('FIELD_LABEL_QUESTION_CALENDAR_FIRST_DAY'),
            'type' => 'dropdown',
            'choices' => [
                'locale' => KText::_('FIELD_LABEL_QUESTION_CALENDAR_FIRST_DAY_LOCALE'),
                'monday' => KText::_('FIELD_LABEL_QUESTION_CALENDAR_FIRST_DAY_MON'),
                'sunday' => KText::_('FIELD_LABEL_QUESTION_CALENDAR_FIRST_DAY_SUN'),
            ],
            // 'none' was never a member of the choices - as a default it selected nothing and the
            // browser fell back to the first option, which is 'locale' anyway. Say so.
            'default' => 'locale',
            'positionForm' => 6500,
            'appliesWhen' => [
                'question_type' => ['calendar'],
            ],
            'apiTitle' => 'First day of week',
            'apiDescription' => 'Which weekday the calendar picker starts on. Presentation only; it does not constrain what a customer may pick.',
        ];

        $propDefs['calendar_validation_type_min'] = [
            'name' => 'calendar_validation_type_min', 'nullable' => true,
            'label' => KText::_('FIELD_LABEL_QUESTION_CALENDAR_VALIDATION_TYPE_MIN'),
            'type' => 'dropdown',
            'choices' => [
                'none' => KText::_('KTEXT_NO'),
                'days' => KText::_('CALENDAR_LIMIT_DAYS', 'Yes, a number of days from today'),
                'date' => KText::_('CALENDAR_LIMIT_DATE', 'Yes, a fixed date'),
                'calculated' => KText::_('CALENDAR_LIMIT_CALCULATED', 'Yes, a calculated date'),
            ],
            'default' => 'none',
            'positionForm' => 6500,
            'appliesWhen' => [
                'question_type' => ['calendar'],
            ],
            'apiTitle' => 'Minimum date mode',
            'apiDescription' => 'How the earliest date a customer may pick is determined. `days` counts from today by `calendar_days_min`, `date` is the fixed day in `calendar_date_min`, `calculated` the date `calendar_calc_min` returns; `none` sets no lower bound. The store refuses a date beyond it, whoever sends it.',
        ];

        $propDefs['calendar_days_min'] =  [
            'name' => 'calendar_days_min', 'nullable' => true, 'numberType' => 'integer',
            'label' => KText::_('FIELD_LABEL_QUESTION_CALENDAR_DAYS_MIN'),
            'tooltip' => KText::_('TOOLTIP_CALENDAR_MIN_MAX_DAYS'),
            'type' => 'number',
            'positionForm' => 6510,
            'required' => true,
            'appliesWhen' => [
                'calendar_validation_type_min' => 'days',
            ],
            'apiTitle' => 'Minimum date offset',
            'apiDescription' => 'Days from today for the earliest selectable date. 0 is today, 1 is tomorrow.',
        ];

        $propDefs['calendar_date_min'] = [
            'name' => 'calendar_date_min', 'nullable' => true, 'dataType' => 'date',
            'label' => KText::_('CALENDAR_DATE_MIN', 'Earliest date'),
            'type' => 'datetime',
            'positionForm' => 6512,
            'required' => true,
            'appliesWhen' => [
                'calendar_validation_type_min' => 'date',
            ],
            'apiTitle' => 'Minimum date',
            'apiDescription' => 'The earliest selectable date as YYYY-MM-DD, when `calendar_validation_type_min` is `date`.',
        ];

        $propDefs['calendar_calc_min'] = [
            'name' => 'calendar_calc_min', 'nullable' => true,
            'label' => KText::_('CALENDAR_CALC_MIN', 'Calculation for the earliest date'),
            'tooltip' => KText::_('TOOLTIP_CALENDAR_CALC', 'The calculation has to return a date, not a number of days. In a formula use the functions Date plus days and Today, or the date of another calendar question. There is no limit as long as a date the calculation needs is not picked.'),
            'type' => 'calculation',
            'showLinks' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('No Calculation'),
            'modelClass' => 'ConfigboxModelCalculations',
            'modelMethod' => 'getRecords',
            'positionForm' => 6514,
            'required' => true,
            'appliesWhen' => [
                'calendar_validation_type_min' => 'calculated',
            ],
            'apiTitle' => 'Minimum date calculation',
            'apiDescription' => 'The calculation returning the earliest selectable date, when `calendar_validation_type_min` is `calculated`. It must return a DATE - a formula of `ConfigboxDatesHelper::plusDays`, or another calendar question\'s date - not a number of days. While it returns no date (0, because a question it reads is not answered) there is no limit.',
        ];

        $propDefs['calendar_validation_type_max'] = [
            'name' => 'calendar_validation_type_max', 'nullable' => true,
            'label' => KText::_('FIELD_LABEL_QUESTION_CALENDAR_VALIDATION_TYPE_MAX'),
            'type' => 'dropdown',
            'choices' => [
                'none' => KText::_('KTEXT_NO'),
                'days' => KText::_('CALENDAR_LIMIT_DAYS', 'Yes, a number of days from today'),
                'date' => KText::_('CALENDAR_LIMIT_DATE', 'Yes, a fixed date'),
                'calculated' => KText::_('CALENDAR_LIMIT_CALCULATED', 'Yes, a calculated date'),
            ],
            'default' => 'none',
            'positionForm' => 6520,
            'appliesWhen' => [
                'question_type' => ['calendar'],
            ],
            'apiTitle' => 'Maximum date mode',
            'apiDescription' => 'How the latest date a customer may pick is determined. `days` counts from today by `calendar_days_max`, `date` is the fixed day in `calendar_date_max`, `calculated` the date `calendar_calc_max` returns; `none` sets no upper bound. The store refuses a date beyond it, whoever sends it.',
        ];

        $propDefs['calendar_days_max'] =  [
            'name' => 'calendar_days_max', 'nullable' => true, 'numberType' => 'integer',
            'label' => KText::_('FIELD_LABEL_QUESTION_CALENDAR_DAYS_MAX'),
            'tooltip' => KText::_('TOOLTIP_CALENDAR_MIN_MAX_DAYS'),
            'type' => 'number',
            'positionForm' => 6530,
            'required' => true,
            'appliesWhen' => [
                'calendar_validation_type_max' => 'days',
            ],
            'apiTitle' => 'Maximum date offset',
            'apiDescription' => 'Days from today for the latest selectable date. 0 is today, 1 is tomorrow.',
        ];

        $propDefs['calendar_date_max'] = [
            'name' => 'calendar_date_max', 'nullable' => true, 'dataType' => 'date',
            'label' => KText::_('CALENDAR_DATE_MAX', 'Latest date'),
            'type' => 'datetime',
            'positionForm' => 6532,
            'required' => true,
            'appliesWhen' => [
                'calendar_validation_type_max' => 'date',
            ],
            'apiTitle' => 'Maximum date',
            'apiDescription' => 'The latest selectable date as YYYY-MM-DD, when `calendar_validation_type_max` is `date`.',
        ];

        $propDefs['calendar_calc_max'] = [
            'name' => 'calendar_calc_max', 'nullable' => true,
            'label' => KText::_('CALENDAR_CALC_MAX', 'Calculation for the latest date'),
            'tooltip' => KText::_('TOOLTIP_CALENDAR_CALC', 'The calculation has to return a date, not a number of days. In a formula use the functions Date plus days and Today, or the date of another calendar question. There is no limit as long as a date the calculation needs is not picked.'),
            'type' => 'calculation',
            'showLinks' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('No Calculation'),
            'modelClass' => 'ConfigboxModelCalculations',
            'modelMethod' => 'getRecords',
            'positionForm' => 6534,
            'required' => true,
            'appliesWhen' => [
                'calendar_validation_type_max' => 'calculated',
            ],
            'apiTitle' => 'Maximum date calculation',
            'apiDescription' => 'The calculation returning the latest selectable date, when `calendar_validation_type_max` is `calculated`. It must return a DATE - a formula of `ConfigboxDatesHelper::plusDays`, or another calendar question\'s date - not a number of days. While it returns no date (0, because a question it reads is not answered) there is no limit.',
        ];

        $propDefs['calendar_blocks_checkout'] = [
            'name' => 'calendar_blocks_checkout', 'nullable' => true,
            'label' => KText::_('CALENDAR_BLOCKS_CHECKOUT', 'Stop the checkout when the date is no longer allowed?'),
            'tooltip' => KText::_('TOOLTIP_CALENDAR_BLOCKS_CHECKOUT', 'A cart can wait for weeks, and the date in it can fall outside the minimum or maximum date meanwhile. Yes: the cart says so, and it can be ordered only after the customer has changed the date. No: it can be ordered with that date.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 6540,
            'appliesWhen' => [
                'question_type' => ['calendar'],
            ],
            'apiTitle' => 'Stop checkout on outdated date',
            'apiDescription' => 'Whether a cart holding a date outside the minimum or maximum date by now is refused at checkout until the date is changed. Without a minimum or maximum date there is nothing to refuse. Unset means yes.',
        ];

        $propDefs['slider_steps'] =  [
            'name' => 'slider_steps', 'dataType' => 'float unsigned',
            'label' => KText::_('FIELD_LABEL_QUESTION_SLIDER_STEPS'),
            'tooltip' => KText::_('TOOLTIP_QUESTION_SLIDER_STEPS'),
            'type' => 'number',
            'default' => '1',
            'positionForm' => 7000,
            'appliesWhen' => [
                'question_type' => 'slider',
            ],
            'apiTitle' => 'Slider step',
            'apiDescription' => 'Increment the slider moves in. With a range of 0-100 and a step of 25 the customer can pick 0, 25, 50, 75 or 100.',
        ];

        $propDefs['choices'] =  [
            'name' => 'choices', 'dataType' => 'text',
            'label' => KText::_('FIELD_LABEL_QUESTION_CHOICES'),
            'tooltip' => KText::_('TOOLTIP_QUESTION_CHOICES'),
            'type' => 'string',
            'options' => 'USE_TEXTAREA',
            'style' => 'min-height:100px',
            'positionForm' => 8000,
            'appliesWhen' => [
                'question_type' => 'choices',
            ],
            'apiTitle' => 'Choice list',
            'apiDescription' => 'Newline-separated values for a `choices` question, rendered as radio buttons. Unlike answer-based questions these carry no price, no rules and no ids - the stored selection is the literal text.',
        ];

        // How the answers are laid out. The layout is a class on the question's wrapper
        // (cb-answer-layout-<value>, ConfigboxViewQuestion::getAnswerLayout()) and configurator.css does
        // the rest, so a store's copy of a question template keeps working and custom.css can restyle a layout.
        $propDefs['answer_layout'] = [
            'name' => 'answer_layout', 'dataType' => 'varchar(16)',
            'label' => KText::_('ANSWER_LAYOUT_LABEL', 'How the answers are laid out'),
            'tooltip' => KText::_('ANSWER_LAYOUT_TOOLTIP', 'Grid suits most questions. One per row suits long names, or answers whose prices should be compared down the column. Compact suits many short answers such as sizes or thicknesses. Large pictures suits answers where the picture decides; answers without pictures show as a grid.'),
            'type' => 'dropdown',
            'choices' => [
                'grid' => KText::_('ANSWER_LAYOUT_GRID', 'Grid'),
                'row' => KText::_('ANSWER_LAYOUT_ROW', 'One per row'),
                'compact' => KText::_('ANSWER_LAYOUT_COMPACT', 'Compact'),
                'pictures' => KText::_('ANSWER_LAYOUT_PICTURES', 'Large pictures'),
            ],
            'default' => 'grid',
            'positionForm' => 8100,
            'appliesWhen' => [
                'question_type' => ['radiobuttons', 'images'],
            ],
            'apiTitle' => 'Answer layout',
            'apiDescription' => 'How a `radiobuttons` or `images` question lays out its answers in the configurator. `grid` (the default): tiles side by side, as many in a row as the column fits. `row`: one answer per row with the price at the right edge. `compact`: small buttons as wide as their text. `pictures`: large pictures, one to three in a row; a question without answer pictures shows as `grid`. Presentation only.',
        ];

        $propDefs['textarea_rows'] = [
            'name' => 'textarea_rows', 'dataType' => 'tinyint unsigned', 'nullable' => true, 'numberType' => 'integer',
            'label' => KText::_('TEXTAREA_ROWS_LABEL', 'Lines shown'),
            'tooltip' => KText::_('TEXTAREA_ROWS_TOOLTIP', 'How many lines high the text field is. It does not limit how much customers can type. Leave it empty for the usual height.'),
            'type' => 'number',
            'min' => 1,
            'max' => 50,
            'required' => false,
            'positionForm' => 8200,
            'appliesWhen' => [
                'question_type' => 'textarea',
            ],
            'apiTitle' => 'Lines shown',
            'apiDescription' => 'How many lines high a `textarea` question\'s field is (1-50). It does not limit what is typed. Null: the usual height. Presentation only.',
        ];

        $propDefs['general_end'] = [
            'name' => 'general_end',
            'type' => 'groupend',
            'positionForm' => 9000,
        ];

        $propDefs = array_merge($propDefs, $this->getCalculatedInfoDefinitions());

        $propDefs['upload_extensions'] = [
            'name' => 'upload_extensions',
            'label' => KText::_('FIELD_LABEL_QUESTION_UPLOAD_EXTENSIONS'),
            'tooltip' => KText::_('TOOLTIP_QUESTION_UPLOAD_EXTENSIONS'),
            'type' => 'string',
            'default' => 'png, gif, jpg, jpeg',
            'positionForm' => 10000,
            'appliesWhen' => [
                'question_type' => 'upload',
            ],
            'apiTitle' => 'Allowed extensions',
            'apiDescription' => 'Comma-separated file extensions accepted by an `upload` question, e.g. `gif, jpg, png`. Empty allows any extension - validate on your own side if that matters.',
        ];

        $propDefs['upload_mime_types'] = [
            'name' => 'upload_mime_types',
            'label' => KText::_('FIELD_LABEL_QUESTION_UPLOAD_MIME_TYPES'),
            'tooltip' => KText::_('TOOLTIP_QUESTION_UPLOAD_MIME_TYPES'),
            'type' => 'string',
            'default' => 'image/pjpeg, image/jpg, image/jpeg, image/gif, image/tif, image/bmp, image/png, image/x-png',
            'positionForm' => 11000,
            'appliesWhen' => [
                'question_type' => 'upload',
            ],
            'apiTitle' => 'Allowed MIME types',
            'apiDescription' => 'Comma-separated MIME types accepted by an `upload` question, e.g. `image/gif, image/jpeg`. Checked in addition to the extension list.',
        ];

        $max_upload = (int)(ini_get('upload_max_filesize'));
        $max_post = (int)(ini_get('post_max_size'));
        $memory_limit = (int)(ini_get('memory_limit'));
        $maxUploadSize = min($max_upload, $max_post, $memory_limit);

        $propDefs['upload_size_mb'] =  [
            'name' => 'upload_size_mb', 'dataType' => 'float unsigned',
            'label' => KText::_('FIELD_LABEL_QUESTION_UPLOAD_SIZE_MB'),
            'tooltip' => KText::sprintf('TOOLTIP_QUESTION_UPLOAD_SIZE_MB', $maxUploadSize),
            'type' => 'number',
            'unit' => 'MB',
            'default' => 0,
            'positionForm' => 12000,
            'appliesWhen' => [
                'question_type' => 'upload',
            ],
            'apiTitle' => 'Maximum upload size',
            'apiDescription' => 'Largest accepted file, in megabytes. 0 or empty means no limit from ConfigBox - the host\'s PHP upload limits still apply and are usually lower.',
        ];

        $propDefs['textfield_settings'] = [
            'name' => 'textfield_settings',
            'type' => 'groupstart',
            'title' => KText::_('Text box settings'),
            'positionForm' => 13000,
            'toggle' => true,
            'defaultState' => 'opened',
            'appliesWhen' => [
                'question_type' => ['textbox', 'textarea', 'slider', 'choices', 'colorpicker',  'ralcolorpicker'],
            ],
        ];

        $propDefs['prefill_on_init'] = [
            'name' => 'prefill_on_init',
            'label' => KText::_('Do you want to prefill the field with a default value?'),
            'type' => 'boolean',
            'default' => 0,
            'tooltip' => KText::_('Choose yes if you want a default value in that text field when the customer starts the configuration.'),
            'positionForm' => 14000,
            'appliesWhen' => [
                'question_type' => ['textbox', 'textarea', 'slider', 'choices', 'colorpicker', 'ralcolorpicker'],
            ],
            'apiTitle' => 'Prefill on start',
            'apiDescription' => 'Whether `default_value` is written into the configuration when it starts. Off leaves the question unanswered.',
        ];

        $propDefs['default_value'] = [
            'name' => 'default_value', 'dataType' => 'text',
            'label' => KText::_('Default Value'),
            'tooltip' => KText::_('TOOLTIP_QUESTION_DEFAULT_VALUE'),
            'type' => 'string',
            'stringType' => 'stringOrNumber',
            'positionForm' => 15000,
            'appliesWhen' => [
                'prefill_on_init' => 1,
            ],
            'apiTitle' => 'Default value',
            'apiDescription' => 'Pre-filled value for a free-input question, applied when the configuration starts. Only used when `prefill_on_init` is set. For an answer-based question use the answer\'s own default flag instead.',
        ];

        $propDefs['validate'] = [
            'name' => 'validate',
            'label' => KText::_('Do you want to restrict what the customer can enter?'),
            'type' => 'boolean',
            'tooltip' => KText::_('You can make the text box allow numbers only and set the minimum and maximum.'),
            'default' => 0,
            'positionForm' => 16000,
            'appliesWhen' => [
                'question_type' => ['textbox', 'textarea', 'slider', 'choices'],
            ],
            'apiTitle' => 'Restrict input',
            'apiDescription' => 'Whether free-input values are checked against `input_restriction` and the min/max settings. With this off those fields are ignored.',
        ];

        $propDefs['input_restriction'] = [
            'name' => 'input_restriction',
            'label' => KText::_('What can a customer enter?'),
            'tooltip' => KText::_('You can make the text box allow numbers only and set the minimum and maximum.'),
            'type' => 'dropdown',
            'choices' => [
                'plaintext' => KText::_('Plain text'),
                'integer' => KText::_('An integer number'),
                'decimal' => KText::_('An integer or decimal number'),
            ],
            'default' => 'plaintext',
            'positionForm' => 17000,
            'appliesWhen' => [
                'validate' => 1,
            ],
            'apiTitle' => 'Accepted input',
            'apiDescription' => 'What a free-input question accepts: `integer`, `decimal`, or `plaintext` for unrestricted text. Only enforced when `validate` is set.',
        ];

        $propDefs['set_min_value'] = [
            'name' => 'set_min_value',
            'label' => KText::_('Do you want to set a minimum value?'),
            'tooltip' => KText::_('The value can be a static or calculated one. Calculated values will update while the customer configures.'),
            'type' => 'dropdown',
            'choices' => [
                'none' => KText::_('KTEXT_NO'),
                'static' => KText::_('Yes, a static value'),
                'calculated' => KText::_('Yes, a calculated value'),
            ],
            'default' => 'none',
            'positionForm' => 18000,
            'appliesWhen' => [
                'input_restriction' => ['integer', 'decimal'],
            ],
            'apiTitle' => 'Minimum source',
            'apiDescription' => 'Where the lower bound comes from. `static` uses `minval`; `calculated` uses the calculation in `calcmodel_id_min_val` and is re-evaluated as other answers change; `none` sets no lower bound.',
        ];

        $propDefs['minval'] =  [
            'name' => 'minval', 'nullable' => true, 'dataType' => 'decimal(20,8)',
            'label' => KText::_('Static Minimum Value'),
            'type' => 'number',
            'tooltip' => KText::_('You can specify a minimum value for entries. Lower values will not be accepted.'),
            'positionForm' => 19000,
            'required' => true,
            'appliesWhen' => [
                'set_min_value' => 'static',
            ],
            'apiTitle' => 'Minimum value',
            'apiDescription' => 'Lowest value accepted, when `set_min_value` is `static`.',
        ];

        $propDefs['calcmodel_id_min_val'] =  [
            'name' => 'calcmodel_id_min_val',
            'label' => KText::_('Calculated Minimum Value'),
            'tooltip' => KText::_('You can specify a calculation model that returns the value instead of the static value.'),
            'type' => 'calculation',
            'showLinks' => true,

            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('No Calculation'),

            'modelClass' => 'ConfigboxModelCalculations',
            'modelMethod' => 'getRecords',

            'positionForm' => 20000,
            'required' => true,
            'appliesWhen' => [
                'set_min_value' => 'calculated',
            ],
            'apiTitle' => 'Minimum calculation',
            'apiDescription' => 'Calculation producing the lower bound, when `set_min_value` is `calculated`. Re-evaluated as the customer changes other answers, so the bound can move during a configuration.',
        ];

        $propDefs['set_max_value'] = [
            'name' => 'set_max_value',
            'label' => KText::_('Do you want to set a maximum value?'),
            'tooltip' => KText::_('The value can be a static or calculated one. Calculated values will update while the customer configures.'),
            'type' => 'dropdown',
            'choices' => [
                'none' => KText::_('KTEXT_NO'),
                'static' => KText::_('Yes, a static value'),
                'calculated' => KText::_('Yes, a calculated value'),
            ],
            'default' => 'none',
            'positionForm' => 21000,
            'appliesWhen' => [
                'input_restriction' => ['integer', 'decimal'],
            ],
            'apiTitle' => 'Maximum source',
            'apiDescription' => 'Where the upper bound comes from. `static` uses `maxval`; `calculated` uses the calculation in `calcmodel_id_max_val` and is re-evaluated as other answers change; `none` sets no upper bound.',
        ];

        $propDefs['maxval'] =  [
            'name' => 'maxval', 'nullable' => true, 'dataType' => 'decimal(20,8)',
            'label' => KText::_('Static Maximum Value'),
            'type' => 'number',
            'tooltip' => KText::_('You can specify a maximum value for entries. Higer values will not be accepted.'),
            'positionForm' => 22000,
            'required' => true,
            'appliesWhen' => [
                'set_max_value' => 'static',
            ],
            'apiTitle' => 'Maximum value',
            'apiDescription' => 'Highest value accepted, when `set_max_value` is `static`.',
        ];

        $propDefs['calcmodel_id_max_val'] =  [
            'name' => 'calcmodel_id_max_val',
            'label' => KText::_('Calculated Maximum Value'),
            'tooltip' => KText::_('You can specify a calculation model that returns the value instead of the static value.'),
            'type' => 'calculation',
            'showLinks' => true,

            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('No Calculation'),

            'modelClass' => 'ConfigboxModelCalculations',
            'modelMethod' => 'getRecords',

            'positionForm' => 23000,
            'required' => true,

            'appliesWhen' => [
                'set_max_value' => 'calculated',
            ],
            'apiTitle' => 'Maximum calculation',
            'apiDescription' => 'Calculation producing the upper bound, when `set_max_value` is `calculated`. Re-evaluated as the customer changes other answers, so the bound can move during a configuration.',
        ];

        $propDefs['show_unit'] = [
            'name' => 'show_unit',
            'label' => KText::_('FIELD_LABEL_QUESTION_SHOW_UNIT'),
            'tooltip' => KText::_('TOOLTIP_QUESTION_SHOW_UNIT'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 24000,
            'appliesWhen' => [
                'question_type' => ['textbox', 'textarea', 'slider', 'choices'],
            ],
            'apiTitle' => 'Show unit',
            'apiDescription' => 'Whether the `unit` text is rendered next to the input.',
        ];

        $propDefs['unit'] = [
            'name' => 'unit',
            'label' => KText::_('FIELD_LABEL_QUESTION_UNIT'),
            'type' => 'translatable',
            'langType' => 54,
            'positionForm' => 25000,
            'required' => true,

            'appliesWhen' => [
                'show_unit' => 1,
            ],
            'apiTitle' => 'Unit of measurement',
            'apiDescription' => 'Unit rendered beside the input, e.g. `mm` or `kg`. Display only - it does not convert or validate anything. Shown only when `show_unit` is set.',
        ];

        // The quantity ordered, typed into the configurator: the cart line follows the entry, the cart's
        // quantity field changes the entry, and calculations read it like any other number (a price
        // table by quantity, say). ConfigboxQuestionTextbox::providesCartQuantity().
        $propDefs['drives_cart_quantity'] = [
            'name' => 'drives_cart_quantity',
            'label' => KText::_('QUESTION_DRIVES_CART_QUANTITY', 'Is the number entered the quantity ordered?'),
            'tooltip' => KText::_('QUESTION_DRIVES_CART_QUANTITY_TOOLTIP', 'Choose yes and the number the customer enters here is how many they order: the basket shows it as the quantity, and changing the quantity in the basket changes it here. Your calculations can use it like any other number, for prices that get lower for larger orders. Prices stay per piece - the basket multiplies them by the quantity. Allows whole numbers from 1.'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 25500,
            'appliesWhen' => [
                'question_type' => 'textbox',
            ],
            'apiTitle' => 'Entry is the quantity ordered',
            'apiDescription' => 'Text box only. When set, the entry (a whole number, at least 1) is the cart line\'s quantity: the cart line follows it, a quantity change in the cart writes it back through the engine, and calculations read it as the question\'s number. Prices stay per piece; the cart multiplies by the quantity.',
        ];

        $propDefs['textfield_settings_end'] = [
            'name' => 'textfield_settings_end',
            'type' => 'groupend',
            'positionForm' => 26000,
        ];

        // A store's own types may have answers as well
        $typesWithAnswers = array_merge(['checkbox', 'radiobuttons', 'dropdown', 'images'], array_keys($this->getCustomQuestionTypes()));

        // The group stays although it shows no heading: customizations re-declare assignments_group
        // and assignments by name (e.g. to narrow appliesWhen), and need the group's end to pair with.
        // A fixed group holding only an embedded list that names itself in its toolbar
        // (titleInListToolbar) draws no legend or box of its own (admin.css).
        $propDefs['assignments_group'] = [
            'name' => 'assignments_group',
            'type' => 'groupstart',
            'title' => KText::_('Predefined Answers'),
            'positionForm' => 27000,
            'appliesWhen' => [
                'question_type' => $typesWithAnswers,
            ],
        ];

        $propDefs['assignments'] =  [
            'name' => 'assignments',
            'label' => KText::_('Predefined Answers'),
            'hideAdminLabel' => true,
            'titleInListToolbar' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminanswers',
            'viewFilters' => [
                ['filterName' => 'answers.question_id', 'filterValueKey' => 'id'],
            ],
            'foreignKeyField' => 'question_id',
            'parentKeyField' => 'id',
            'positionForm' => 27500,
            'appliesWhen' => [
                'question_type' => $typesWithAnswers,
            ],
        ];

        $propDefs['assignments_group_end'] = [
            'name' => 'assignments_group_end',
            'type' => 'groupend',
            'positionForm' => 28000,
        ];

        $propDefs['rule_start'] = [
            'name' => 'rule_start',
            'type' => 'groupstart',
            'title' => KText::_('GROUP_TITLE_QUESTION_RULE'),
            'toggle' => true,
            'defaultState' => 'closed',
            'notes' => KText::_('GROUP_NOTE_QUESTION_RULE', ''),
            'positionForm' => 29000,
        ];

        $propDefs['rules'] = [
            'name' => 'rules',
            'label' => KText::_('FIELD_LABEL_ELEMENT_RULE'),
            'tooltip' => KText::_('TOOLTIP_ELEMENT_RULE'),
            'type' => 'rule',
            'textWhenNoRule' => KText::_('Show the question in any case.'),
            'required' => 0,
            'options' => 'ALLOW_RAW',
            'positionList' => 70,
            'positionForm' => 30000,
            'apiTitle' => 'Visibility rule',
            'apiDescription' => 'Condition deciding whether this question applies. Empty means it always applies. Send the nested authoring form, not the stored token stream: `{"all": [{"question": 11, "operator": "==", "value": 22}]}`, with `any` and `not` available. Read `GET /configuratorpage/explainQuestion` to see why a rule currently holds or fails.',
        ];

        $propDefs['display_while_disabled'] =  [
            'name' => 'display_while_disabled',
            'label' => KText::_('FIELD_LABEL_ELEMENT_DISPLAY_WHILE_DISABLED'),
            'tooltip' => KText::_('TOOLTIP_ELEMENT_DISPLAY_WHILE_DISABLED'),
            'type' => 'dropdown',
            'choices' => [
                'hide' => KText::_('Hide the question'),
                'grey_out' => KText::_('Grey out the question'),
            ],
            'default' => 'hide',
            'positionForm' => 31000,
            'appliesWhen' => [
                'rules' => ['*'],
            ],
            'apiTitle' => 'Rendering while inapplicable',
            'apiDescription' => 'Whether a question whose rule does not hold is hidden entirely or shown greyed out. Affects the storefront only - the API always reports it with `applies:false`.',
        ];

        $propDefs['behavior_on_activation'] =  [
            'name' => 'behavior_on_activation',
            'label' => KText::_('FIELD_LABEL_BEHAVIOR_ACTIVATION'),
            'tooltip' => KText::_('TOOLTIP_BEHAVIOR_ACTIVATION'),
            'type' => 'dropdown',
            'choices' => [
                'none' => KText::_('Just show the question'),
                'select_default' => KText::_('Auto-select the default answer'),
                'select_any' => KText::_('Auto-select the first possible answer'),
            ],
            'default' => 'none',
            'positionForm' => 32000,
            'appliesWhen' => [
                'question_type' => '!calculatedinfo',
                'rules' => ['*'],
            ],
            'apiTitle' => 'On becoming applicable',
            'apiDescription' => 'What the engine does to this question\'s selection when its rule starts holding: `none` leaves it unanswered, `select_default` picks the answer flagged default, `select_any` picks the first available one.',
        ];

        $propDefs['behavior_on_inconsistency'] =  [
            'name' => 'behavior_on_inconsistency',
            'label' => KText::_('FIELD_LABEL_BEHAVIOR_INCONSISTENCY'),
            'tooltip' => KText::_('TOOLTIP_BEHAVIOR_INCONSISTENCY'),
            'type' => 'dropdown',
            'choices' => [
                'deselect' => KText::_('Just deselect the answer'),
                'replace_with_default' => KText::_('Try to select the default answer'),
                'replace_with_any' => KText::_('Try to select the first possible answer'),
            ],
            'default' => 'deselect',
            'positionForm' => 32500,
            'apiTitle' => 'On selection becoming impossible',
            'apiDescription' => 'What happens to an existing selection that a later choice has made invalid: `deselect` clears it, `replace_with_default` substitutes the default answer, `replace_with_any` substitutes the first available one. The result is reported in `autoChanges`.',
            'appliesWhen' => [
                'question_type' => '!calculatedinfo',
            ],
        ];

        $propDefs['behavior_on_changes'] =  [
            'name' => 'behavior_on_changes',
            'label' => KText::_('FIELD_LABEL_QUESTION_BEHAVIOR_CHANGES'),
            'tooltip' => KText::_('TOOLTIP_QUESTION_BEHAVIOR_CHANGES'),
            'type' => 'dropdown',
            'choices' => [
                'silent' => KText::_('CHOICE_SILENT_CHANGE'),
                'confirm' => KText::_('CHOICE_CHANGE_AFTER_CONFIRMATION'),
            ],
            'default' => 'silent',
            'positionForm' => 33000,

            'apiTitle' => 'On engine-driven change',
            'apiDescription' => 'Whether the customer is asked to confirm when the engine changes this question\'s selection as a side effect of another choice. `silent` changes it and reports the change in `autoChanges`; `confirm` returns `needsConfirmation` and changes nothing until the call is repeated with `confirmed=1`.',
            'appliesWhen' => [
                'question_type' => '!calculatedinfo',
            ],
        ];

        $propDefs['rule_end'] = [
            'name' => 'rule_end',
            'type' => 'groupend',
            'positionForm' => 34000,
        ];

        $propDefs['calc_start'] = [
            'name' => 'calc_start',
            'type' => 'groupstart',
            'title' => KText::_('Calculations'),
            'toggle' => true,
            'defaultState' => 'closed',
            'notes' => KText::_('GROUP_NOTE_ELEMENT_CALCULATIONS'),
            'positionForm' => 35000,
            'appliesWhen' => [
                'question_type' => [
                    'textbox',
                    'slider',
                    'textarea',
                ],
            ],
        ];

        $propDefs['calcmodel'] = [
            'name' => 'calcmodel',
            'label' => KText::_('Price Calculation'),
            'type' => 'calculation',
            'showLinks' => true,
            'tooltip' => KText::_('TOOLTIP_QUESTION_CALCMODEL'),
            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('No Calculation'),
            'modelClass' => 'ConfigboxModelCalculations',
            'modelMethod' => 'getRecords',

            'positionForm' => 36000,
            'appliesWhen' => [
                'question_type' => [
                    'textbox',
                    'slider',
                    'textarea',
                ],
            ],
            'apiTitle' => 'Price calculation',
            'apiDescription' => 'Calculation producing this question\'s price from the customer\'s input. Applies to free-input questions - answer-based questions price through their answers.',
        ];

        $propDefs['multiplicator'] = [
            'name' => 'multiplicator', 'dataType' => 'float',
            'label' => KText::_('Price Multiplicator'),
            'type' => 'number',
            'default' => 1,
            'tooltip' => KText::_('TOOLTIP_QUESTION_MULTIPLIER'),
            'positionForm' => 37000,
            'appliesWhen' => [
                'calcmodel' => '*',
            ],
            'apiTitle' => 'Price multiplier',
            'apiDescription' => 'Factor applied to the result of `calcmodel`. 1 leaves the calculated price unchanged.',
        ];

        $propDefs['text_calcmodel'] = [
            'name' => 'text_calcmodel',
            'label' => KText::_('Display question in configurator'),
            'tooltip' => KText::_('TOOLTIP_QUESTION_SHOW_QUESTION'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 38000,
            'appliesWhen' => [
                'calcmodel' => '*',
            ],
            'apiTitle' => 'Show in configurator',
            'apiDescription' => 'Whether this question is rendered at all. Off makes it a computed value that still prices and still participates in rules, but that the customer never sees.',
        ];

        $propDefs['calcmodel_recurring'] = [
            'name' => 'calcmodel_recurring',
            'label' => KText::_('Recurring Price Calculation'),
            'type' => 'calculation',
            'showLinks' => true,
            'tooltip' => KText::_('TOOLTIP_QUESTION_CALCMODEL'),
            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('No Calculation'),
            'modelClass' => 'ConfigboxModelCalculations',
            'modelMethod' => 'getRecords',

            'appliesWhen' => [
                'joinedby_page_id_to_pages_joinedby_product_id_to_products_use_recurring_pricing' => '1',
                'question_type' => [
                    'textbox',
                    'slider',
                    'textarea',
                ],
            ],
            'positionForm' => 39000,
            'apiTitle' => 'Recurring price calculation',
            'apiDescription' => 'Calculation producing the recurring (subscription) price. Only used when the product has recurring pricing enabled.',
        ];

        $propDefs['calcmodel_weight'] = [
            'name' => 'calcmodel_weight',
            'label' => KText::_('Weight Calculation'),
            'type' => 'calculation',
            'showLinks' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'name',
            'defaultlabel' => KText::_('No Calculation'),
            'modelClass' => 'ConfigboxModelCalculations',
            'modelMethod' => 'getRecords',

            'positionForm' => 40000,
            'appliesWhen' => [
                'question_type' => [
                    'textbox',
                    'slider',
                    'textarea',
                ],
            ],
            'apiTitle' => 'Weight calculation',
            'apiDescription' => 'Calculation producing this question\'s contribution to the configuration\'s total weight, used for shipping.',
        ];

        $propDefs['size_mode'] = [
            'name' => 'size_mode', 'nullable' => false, 'dataType' => 'varchar(16)',
            'label' => KText::_('CBX_SIZE_MODE', 'Effect on the size'),
            'tooltip' => KText::_('CBX_SIZE_MODE_TOOLTIP', 'Adds: the product grows by these sizes. At least: the product is at least this large, for example a tall part beside a lower one.'),
            'type' => 'dropdown',
            'choices' => ['adds' => KText::_('CBX_SIZE_MODE_ADDS', 'Adds to the size'), 'at_least' => KText::_('CBX_SIZE_MODE_AT_LEAST', 'Makes it at least this size')],
            'default' => 'adds',
            'positionForm' => 40100,
            'appliesWhen' => ['question_type' => ['textbox', 'slider', 'textarea']],
            'apiTitle' => 'Effect on the size',
            'apiDescription' => 'How the sides given here change the size of one piece: `adds` adds them to the product\'s size, `at_least` makes each side at least that long. All `adds` are applied before the largest `at_least`.',
        ];

        $sizePosition = 40100;
        foreach (['length' => KText::_('CBX_SIZE_LENGTH', 'Length'), 'width' => KText::_('CBX_SIZE_WIDTH', 'Width'), 'height' => KText::_('CBX_SIZE_HEIGHT', 'Height')] as $side => $label) {
            $propDefs['size_'.$side.'_calc'] = [
                'name' => 'size_'.$side.'_calc',
                'label' => sprintf(KText::_('CBX_SIZE_CALCULATION', '%s calculation'), $label),
                'type' => 'calculation',
                'showLinks' => true,
                'propNameKey' => 'id',
                'propNameDisplay' => 'name',
                'defaultlabel' => KText::_('No Calculation'),
                'modelClass' => 'ConfigboxModelCalculations',
                'modelMethod' => 'getRecords',
                'positionForm' => $sizePosition += 100,
                'appliesWhen' => ['question_type' => ['textbox', 'slider', 'textarea']],
                'apiTitle' => ucfirst($side).' calculation',
                'apiDescription' => 'Calculation producing what this question does to this side of one piece (see `size_mode`), in the store\'s length unit, used for shipping.',
            ];
        }

        $propDefs['calc_end'] = [
            'name' => 'calc_end',
            'type' => 'groupend',
            'positionForm' => 41000,
            'appliesWhen' => [
                'question_type' => [
                    'textbox',
                    'slider',
                    'textarea',
                ],
            ],
        ];

        $propDefs['desc_start'] = [
            'name' => 'desc_start',
            'type' => 'groupstart',
            'title' => KText::_('Description'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 42000,
        ];

        $propDefs['desc_display_method'] = [
            'name' => 'desc_display_method',
            'label' => KText::_('LABEL_DESCRIPTION_DISPLAY_METHOD'),
            'type' => 'dropdown',
            'choices' => [
                1 => KText::_('QUESTION_DESC_DISPLAY_TYPE_UNDER'),
                2 => KText::_('QUESTION_DESC_DISPLAY_TYPE_TOOLTIP'),
                3 => KText::_('QUESTION_DESC_DISPLAY_TYPE_MODAL'),
            ],
            'default' => 1,
            'positionForm' => 43000,
            'apiTitle' => 'Description placement',
            'apiDescription' => 'How the question\'s description is presented - inline under the title, or behind a tooltip.',
        ];

        $propDefs['description'] = [
            'name' => 'description',
            'label' => KText::_('Description'),
            'type' => 'translatable',
            'langType' => 14,
            'required' => 0,
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'positionForm' => 44000,
            'apiTitle' => 'Description',
            'apiDescription' => 'Explanatory text shown with the question in the configurator.',
        ];

        $propDefs['desc_end'] = [
            'name' => 'desc_end',
            'type' => 'groupend',
            'positionForm' => 45000,
        ];

        $propDefs['custom_fields_start'] = [
            'name' => 'custom_fields_start',
            'type' => 'groupstart',
            'title' => KText::_('Custom Fields'),
            'toggle' => true,
            'defaultState' => 'closed',
            'notes' => KText::_('With these fields you can add your own data. You can use this data in your own templates and calculation models.'),
            'positionForm' => 46000,
        ];

        $label = CbSettings::getInstance()->get('label_question_custom_1');
        if (!$label) {
            $label = KText::_('Custom Field 1');
        }

        $propDefs['question_custom_1'] = [
            'name' => 'question_custom_1',
            'label' => $label,
            'type' => 'string',
            'default' => '',
            'tooltip' => KText::sprintf('You can access this field with the key %s', 'question_custom_1'),
            'positionForm' => 47000,
            'apiTitle' => 'Custom field 1',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox; readable in templates and formulas as `question_custom_1`.',
        ];

        $label = CbSettings::getInstance()->get('label_question_custom_2');
        if (!$label) {
            $label = KText::_('Custom Field 2');
        }

        $propDefs['question_custom_2'] = [
            'name' => 'question_custom_2',
            'label' => $label,
            'type' => 'string',
            'default' => '',
            'tooltip' => KText::sprintf('You can access this field with the key %s', 'question_custom_2'),
            'positionForm' => 48000,
            'apiTitle' => 'Custom field 2',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox; readable as `question_custom_2`.',
        ];

        $label = CbSettings::getInstance()->get('label_question_custom_3');
        if (!$label) {
            $label = KText::_('Custom Field 3');
        }

        $propDefs['question_custom_3'] = [
            'name' => 'question_custom_3',
            'label' => $label,
            'type' => 'string',
            'default' => '',
            'tooltip' => KText::sprintf('You can access this field with the key %s', 'question_custom_3'),
            'positionForm' => 49000,
            'apiTitle' => 'Custom field 3',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox; readable as `question_custom_3`.',
        ];

        $label = CbSettings::getInstance()->get('label_question_custom_4');
        if (!$label) {
            $label = KText::_('Custom Field 4');
        }

        $propDefs['question_custom_4'] = [
            'name' => 'question_custom_4',
            'label' => $label,
            'type' => 'string',
            'default' => '',
            'tooltip' => KText::sprintf('You can access this field with the key %s', 'question_custom_4'),
            'positionForm' => 50000,
            'apiTitle' => 'Custom field 4',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox; readable as `question_custom_4`.',
        ];

        $label = CbSettings::getInstance()->get('label_question_custom_translatable_1');
        if (!$label) {
            $label = KText::_('Custom Translatable 1');
        }

        $propDefs['question_custom_translatable_1'] = [
            'name' => 'question_custom_translatable_1',
            'label' => $label,
            'type' => 'translatable',
            'langType' => 50,
            'required' => 0,
            'positionForm' => 51000,
            'apiTitle' => 'Custom translatable field 1',
            'apiDescription' => 'Free-text slot carrying one value per active language. Not interpreted by ConfigBox.',
        ];

        $label = CbSettings::getInstance()->get('label_question_custom_translatable_2');
        if (!$label) {
            $label = KText::_('Custom Translatable 2');
        }

        $propDefs['question_custom_translatable_2'] = [
            'name' => 'question_custom_translatable_2',
            'label' => $label,
            'type' => 'translatable',
            'langType' => 51,
            'required' => 0,
            'positionForm' => 52000,
            'apiTitle' => 'Custom translatable field 2',
            'apiDescription' => 'Free-text slot carrying one value per active language. Not interpreted by ConfigBox.',
        ];

        $propDefs['custom_fields_end'] = [
            'name' => 'custom_fields_end',
            'type' => 'groupend',
            'positionForm' => 53000,
        ];

        $propDefs['misc_start'] = [
            'name' => 'misc_start',
            'title' => KText::_('Misc'),
            'type' => 'groupstart',
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 54000,
        ];

        $propDefs['title_display'] =  [
            'name' => 'title_display',
            'label' => KText::_('FIELD_LABEL_QUESTION_TITLE_DISPLAY'),
            'type' => 'dropdown',
            'choices' => [
                'heading' => KText::_('QUESTION_TITLE_DISPLAY_HEADING'),
                'label' => KText::_('QUESTION_TITLE_DISPLAY_LABEL'),
                'none' => KText::_('QUESTION_TITLE_DISPLAY_NONE'),
            ],
            'default' => 'heading',
            'positionForm' => 54100,
            'apiTitle' => 'Title placement',
            'apiDescription' => 'Where the question\'s title is rendered relative to its input, or whether it is rendered at all.',
        ];

        $propDefs['question_css_classes'] = [
            'name' => 'question_css_classes',
            'label' => KText::_('CSS Classes'),
            'type' => 'string',
            'tooltip' => KText::_('This helps you styling your questions. Enter one or more space separated CSS classnames. These will be set in the wrapping DIV of the question. Only use letters a to z, no umlauts or special characters. Do not use the words question, noapply or any css classnames that are already used by the system.'),
            'positionForm' => 56000,
            'apiTitle' => 'CSS classes',
            'apiDescription' => 'Space-separated classes added to this question\'s wrapper element in the storefront. Presentation only.',
        ];

        // Declared, not branched: 'platforms' says where the field has a place. @see OnlyWhere
        $propDefs['asproducttitle'] = [
            'name' => 'asproducttitle', 'default' => 0,
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Use Selection as Product Title'),
            'type' => 'boolean',
            'tooltip' => KText::_('Choose yes to show the selected answer of this question as product title in cart, quotation and order confirmation.'),
            'positionForm' => 57000,
            'apiTitle' => 'Use as product title',
            'apiDescription' => 'Whether the selected answer replaces the product name in cart lines, quotes and order confirmations.',
            'appliesWhen' => [
                'question_type' => '!calculatedinfo',
            ],
        ];

        $propDefs['show_in_overview'] = [
            'name' => 'show_in_overview',
            'label' => KText::_('Show in Overview'),
            'type' => 'boolean',
            'default' => 1,
            'tooltip' => KText::_('Choose yes to show the question in configuration overview pages.'),
            'positionForm' => 58000,
            'apiTitle' => 'Show in summaries',
            'apiDescription' => 'Whether this question appears in cart lines, quotes and order confirmations. `GET /cart/getCart` returns only the questions with this set - read `getConfiguration` for the complete configuration.',
            'appliesWhen' => [
                'question_type' => '!calculatedinfo',
            ],
        ];

        $propDefs['el_image'] =  [
            'name' => 'el_image',
            'type' => 'image',
            'label' => KText::_('Decoration Image'),
            'tooltip' => KText::_('Image to show next to the answers.'),
            'appendSerial' => 1,
            'allowedExtensions' => ['svg', 'jpg','jpeg','gif','tif','bmp','png'],
            'allowedMimeTypes' => ['image/svg+xml','image/pjpeg','image/jpg','image/jpeg','image/gif','image/tif','image/bmp','image/png','image/x-png'],
            'required' => 0,
            'maxFileSizeKb' => '2000',
            'dirBase' => KenedoPlatform::p()->getDirDataStore().'/public/question_decorations',
            'urlBase' => KenedoPlatform::p()->getUrlDataStore().'/public/question_decorations',
            'options' => 'FILENAME_TO_RECORD_ID',
            'positionForm' => 59000,
            'apiTitle' => 'Image',
            'apiDescription' => 'Illustration shown with the question. The record also carries `el_image_href` and `el_image_path`, both read-only.',
        ];

        $propDefs['page_id'] = [
            'name' => 'page_id', 'nullable' => false,
            'label' => KText::_('Configurator Page'),
            'defaultlabel' => KText::_('Select Configurator Page'),
            'type' => 'join',

            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'groupby' => 'product_id_display_value',

            'modelClass' => 'ConfigboxModelPages',
            'modelMethod' => 'getRecords',

            'parent' => 1,
            'filterparents' => 1,

            'tooltip' => KText::_('The configurator page in which the question is displayed.'),
            'required' => 1,
            'positionList' => 30,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'positionForm' => 60000,
            'apiTitle' => 'Configurator page',
            'apiDescription' => 'The page this question belongs to. A question\'s product is the product of its page; moving a question between products is not supported.',
        ];

        $propDefs['published'] = [
            'name' => 'published', 'dataType' => 'int',
            'label' => KText::_('Active'),
            'tooltip' => KText::_('TOOLTIP_QUESTION_PUBLISHED'),
            'type' => 'published',
            'default' => 1,
            'positionList' => 110,
            'addDropdownFilter' => true,
            'listCellWidth' => '50px',
            'positionForm' => 61000,
        ];

        $propDefs['misc_end'] = [
            'name' => 'misc_end',
            'type' => 'groupend',
            'positionForm' => 62000,
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int',
            'label' => KText::_('Pos.'),
            'type' => 'ordering',
            'group' => 'page_id',
            'canSortBy' => true,
            'positionList' => 2,
            'positionForm' => 63000,
        ];

        // A question type of the store's own without answers prices through the calculations, like the free-input
        // stock types: docs/customization/com_configbox_custom_question_types.md, §2.6. Without this the question
        // form never shows them for it, although the engine prices them for any type. A type whose answers price it
        // (its selection is an answer id, as for the stock radio buttons) gets none, as the stock ones get none: a
        // calculation on the question would price over its answers. The type's class says which it is.
        $typesWithoutAnswers = [];
        foreach (array_keys($customTypes) as $type) {
            if (ConfigboxQuestion::typeIsPricedByAnswers((string) $type) == false) {
                $typesWithoutAnswers[] = $type;
            }
        }
        foreach (['calc_start', 'calcmodel', 'calcmodel_recurring', 'calcmodel_weight', 'size_mode', 'size_length_calc', 'size_width_calc', 'size_height_calc', 'calc_end'] as $name) {
            $propDefs[$name]['appliesWhen']['question_type'] = array_merge($propDefs[$name]['appliesWhen']['question_type'], $typesWithoutAnswers);
        }

        return $propDefs;

    }

    /**
     * @return stdClass[]
     */
    /**
     * The product's questions that can pick a part in a materials grid: those with predefined
     * answers. The product comes from the request - the row being edited names it.
     *
     * @return ConfigboxRecordQuestion[]
     * @see ConfigboxModelBomItems `row_question_id`, `column_question_id`
     */
    public function getQuestionsForGridAxisPicker()
    {

        $productId = KRequest::getInt('product_id', 0);

        if (!$productId) {

            $rowId = KRequest::getInt('id', 0);

            if ($rowId) {
                $row = KenedoModel::getModel(ConfigboxModelBomItems::class)->getRecord($rowId);
                $productId = $row ? (int) $row->product_id : 0;
            }

        }

        if (!$productId) {
            return [];
        }

        $questionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($productId);

        if (!count($questionIds)) {
            return [];
        }

        $answerTypes = KenedoModel::getModel(ConfigboxModelCalcMatrices::class)->getAnswerAxisQuestionTypes();
        $questions = $this->getRecords(['questions.id' => $questionIds], [], ['propertyName' => 'ordering', 'direction' => 'ASC']);

        return array_values(array_filter($questions, function ($question) use ($answerTypes) {
            return in_array((string) $question->question_type, $answerTypes, true);
        }));

    }

    /**
     * The product's questions an attribute may read: any type - an answer's SKU, a typed value.
     * The product comes from the attribute's row (bom_item_id in the request, or the attribute's id).
     *
     * @return ConfigboxRecordQuestion[]
     * @see ConfigboxModelBomItemAttributes `question_id`
     */
    public function getQuestionsForAttributePicker()
    {

        $rowId = KRequest::getInt('bom_item_id', 0);

        if (!$rowId) {

            $attributeId = KRequest::getInt('id', 0);

            if ($attributeId) {
                $attribute = KenedoModel::getModel(ConfigboxModelBomItemAttributes::class)->getRecord($attributeId);
                $rowId = $attribute ? (int) $attribute->bom_item_id : 0;
            }

        }

        $productId = 0;

        if ($rowId) {
            $row = KenedoModel::getModel(ConfigboxModelBomItems::class)->getRecord($rowId);
            $productId = $row ? (int) $row->product_id : 0;
        }

        if (!$productId) {
            return [];
        }

        $questionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($productId);

        if (!count($questionIds)) {
            return [];
        }

        return $this->getRecords(['questions.id' => $questionIds], [], ['propertyName' => 'ordering', 'direction' => 'ASC']);

    }

    /**
     * @return array<\Rovexo\CbxCore\Framework\Data\PlainObject> `id` and `title` of each question, for a filter's list
     */
    public function getFilterSelectData()
    {
        $languageTag = KText::getLanguageTag();
        $db = KenedoPlatform::getDb();
        $query = "
		SELECT p.id, t.text AS `title`
		FROM `#__cbx_questions` AS `p`
		LEFT JOIN `#__cbx_strings` AS t ON 
		    t.key = p.id AND 
		    t.type = '4' AND 
		    t.language_tag = '".$db->getEscaped($languageTag)."'
		";
        $db->setQuery($query);
        $records = $db->loadObjectList();
        return $records;
    }

    /**
     * @param ConfigboxQuestion $data
     * @return bool
     */
    public function prepareForStorage($data)
    {

        $response = parent::prepareForStorage($data);
        if ($response === false) {
            return false;
        }

        // If internal name is empty, populate it with the question title
        if (empty($data->internal_name)) {
            $props = $this->getProperties();
            $titleProperty = $props['title'];
            $titles = new stdClass();
            $titleProperty->getDataFromRequest($titles);

            $titleKey = KenedoLanguageHelper::getTranslationKey('title', KText::getLanguageTag());
            $data->internal_name = $titles->$titleKey;
        }

        return true;
    }

    /**
     * @param int $questionId
     * @return bool Whether the question is switched on in the database, whatever this request is shown
     */
    protected function isStoredAsPublished($questionId)
    {
        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery('SELECT `published` FROM `#__cbx_questions` WHERE `id` = ?', [(int) $questionId]);
        return ((string) $db->loadResult() !== '0');

    }

    /**
     * The date limits of a calendar question: a fixed limit is a date, and there is a day between the two.
     * A calculated limit is not checked, nor is a fixed earliest date with a latest one counted from today: that one
     * gets there. The other way round the days only get fewer, so none left is refused - unless the limits are stored
     * already: the season has ended since, and the question can still be edited.
     *
     * @param stdClass $data
     * @return void
     * @throws KenedoValidationException
     */
    protected function validateCalendarLimits($data)
    {

        $types = [];

        foreach (['min', 'max'] as $side) {

            $types[$side] = $data->{'calendar_validation_type_'.$side} ?? 'none';
            $date = $data->{'calendar_date_'.$side} ?? null;

            if ($types[$side] === 'date' && ConfigboxDatesHelper::isDate($date) === false) {
                throw $this->refuse('calendar_date_'.$side, KText::sprintf('"%s" is not a date.', is_scalar($date) ? $date : gettype($date)));
            }

        }

        $contradict = false;

        if ($types['min'] === 'date' && $types['max'] === 'date') {
            $contradict = (ConfigboxDatesHelper::getDay($data->calendar_date_min) > ConfigboxDatesHelper::getDay($data->calendar_date_max));
        } elseif ($types['min'] === 'days' && $types['max'] === 'days') {
            $contradict = ((int) $data->calendar_days_min > (int) $data->calendar_days_max);
        } elseif ($types['min'] === 'days' && $types['max'] === 'date') {
            $earliest = ConfigboxDatesHelper::getDay(ConfigboxDatesHelper::plusDays(ConfigboxDatesHelper::today(), $data->calendar_days_min));
            $contradict = ($earliest > ConfigboxDatesHelper::getDay($data->calendar_date_max) && $this->calendarLimitsChanged($data));
        }

        if ($contradict) {
            $field = ($types['max'] === 'date') ? 'calendar_date_max' : 'calendar_days_max';
            throw $this->refuse($field, KText::_('CALENDAR_LIMITS_CONTRADICT', 'The latest date is before the earliest date: no date could be picked.'));
        }

    }

    /**
     * @param stdClass $data A question with an earliest date in days from today and a fixed latest date
     * @return bool Whether the stored question has other limits (or there is none yet)
     */
    protected function calendarLimitsChanged($data)
    {

        $stored = empty($data->id) ? null : $this->getRecord($data->id);

        return (!$stored
            || $stored->calendar_validation_type_min !== 'days'
            || $stored->calendar_validation_type_max !== 'date'
            || (int) $stored->calendar_days_min !== (int) $data->calendar_days_min
            || ConfigboxDatesHelper::getDay($stored->calendar_date_max) !== ConfigboxDatesHelper::getDay($data->calendar_date_max));

    }

    /**
     * THROWS on refusal, never returns false (exceptions conversion). Callers catch
     * KenedoValidationException; comparing the return value against false is dead code.
     *
     * @param stdClass $data
     * @param string $context
     * @return true
     * @throws KenedoValidationException carrying one issue per refused field
     */
    public function validateData($data, $context = '')
    {

        // Throws if a property refused, carrying every bad field at once.
        parent::validateData($data, $context);

        // On updating a question and if the user tries to disable the question, check if question
        // is used in rules or calculations. One that is off already (a draft of the storefront builder, say) is not
        // being disabled: whatever names it now does so with it off.
        if ($data->id && isset($data->published) && $data->published == '0' && $this->isStoredAsPublished($data->id)) {

            $issues = $this->getDeletionOrDisablingIssues($data->id);

            if (count($issues)) {

                // Every reason the question cannot be disabled, not just the first - they are all
                // things the operator has to go and undo before the save can succeed.
                $failure = $this->refuse('published', array_shift($issues));

                foreach ($issues as $issue) {
                    $failure->absorb($this->refuse('published', $issue));
                }

                throw $failure;

            }

        }

        if (isset($data->question_type) && $data->question_type == 'calendar') {
            $this->validateCalendarLimits($data);
        }

        // perform validation checks on default value if is set
        if (isset($data->default_value) && (string) $data->default_value !== '') {

            // validate == 1 AND input_restriction == 'integer'
            if ($data->validate == 1 && $data->input_restriction == 'integer') {
                if (is_numeric($data->default_value)) {
                    $data->default_value = intval($data->default_value);
                }
                // is integer
                if (!is_integer($data->default_value)) {
                    throw $this->refuse('default_value', KText::_('VALIDATION_FEEDBACK_QUESTION_BAD_ANSWERS_DEFAULT_VALUE_NOT_INTEGER'));
                }
            }

            // validate == 1 AND input_restriction == 'decimal'
            if ($data->validate == 1 && $data->input_restriction == 'decimal') {
                // temporary float number
                $tempNumber = str_replace(KText::_('DECIMAL_MARK', '.'), '.', (string) $data->default_value);
                // temporary float number is numeric
                if (is_numeric($tempNumber)) {
                    $data->default_value = floatval($tempNumber);
                }
                // is float
                if (!is_float($data->default_value)) {
                    throw $this->refuse('default_value', KText::_('VALIDATION_FEEDBACK_QUESTION_BAD_ANSWERS_DEFAULT_VALUE_NOT_DECIMAL'));
                }
            }

            // Validate Slider default value
            if (in_array($data->question_type, ['slider'])) {
                // temporary float number
                $tempNumber = str_replace(KText::_('DECIMAL_MARK', '.'), '.', (string) $data->default_value);
                // temporary float number is numeric
                if (is_numeric($tempNumber)) {
                    $data->default_value = floatval($tempNumber);
                }
                // is integer or float
                $patternIsInteger = is_integer($data->default_value);
                $patternIsFloat = is_float($data->default_value);
                if (!($patternIsInteger || $patternIsFloat)) {
                    throw $this->refuse('default_value', KText::_('VALIDATION_FEEDBACK_QUESTION_BAD_ANSWERS_DEFAULT_VALUE_SLIDER_NOT_NUMERIC'));
                }
            }

            // Validate Color Picker hexadecimal default value Color code
            if (in_array($data->question_type, ['colorpicker'])) {
                // is valid hexadecimal color code
                $stringLength = strlen((string) $data->default_value);
                $patternLength = in_array($stringLength, [4, 7]);
                $patternSymbol = str_starts_with((string) $data->default_value, '#');
                $patternHexDec = ctype_xdigit(substr((string) $data->default_value, 1));
                if (!$patternLength || !$patternSymbol || !$patternHexDec) {
                    throw $this->refuse('default_value', KText::_('VALIDATION_FEEDBACK_QUESTION_BAD_ANSWERS_DEFAULT_VALUE_NOT_COLOR'));
                }
            }

            // Validate RAL Color Picker default value RAL Color code
            if (in_array($data->question_type, ['ralcolorpicker'])) {
                // load all available RAL color codes
                $ralColorsModel = KenedoModel::getModel(ConfigboxModelRalColors::class);
                $availableRalColors = $ralColorsModel->getColors();
                $allColorCodes = [];
                foreach ($availableRalColors as $colorId => $ralColor) {
                    $allColorCodes[] = 'RAL ' . $colorId;
                }
                // check if default value is valid RAL color code
                $pattern = in_array($data->default_value, $allColorCodes);
                if ($pattern == false) {
                    throw $this->refuse('default_value', KText::_('VALIDATION_FEEDBACK_QUESTION_BAD_ANSWERS_DEFAULT_VALUE_NOT_RAL_COLOR'));
                }
            }

        }

        if ($data->question_type == 'calculatedinfo') {
            $this->checkCalculatedInfo($data);
        }

        if ($data->id) {

            $db = KenedoPlatform::getDb();
            $query = 'SELECT COUNT(*) FROM `#__cbx_answers` WHERE `question_id` = '.intval($data->id);
            $db->setQuery($query);
            $answerCount = $db->loadResult();

            if ($data->question_type == 'checkbox' && $answerCount != 1) {
                throw $this->refuse('question_type', KText::_('VALIDATION_FEEDBACK_QUESTION_BAD_ANSWERS_CHECKBOX'));
            }

            if ($data->question_type == 'images' && $answerCount == 0) {
                throw $this->refuse('question_type', KText::_('VALIDATION_FEEDBACK_QUESTION_BAD_ANSWERS_IMAGES'));
            }

            if (in_array($data->question_type, ['textbox', 'textarea', 'upload', 'slider', 'calendar', 'choices', 'colorpicker', 'calculatedinfo']) && $answerCount != 0) {
                throw $this->refuse('question_type', KText::_('VALIDATION_FEEDBACK_QUESTION_BAD_ANSWERS_FREE'));
            }

            if (in_array($data->question_type, ['radiobuttons', 'dropdown']) && $answerCount < 2) {
                throw $this->refuse('question_type', KText::_('VALIDATION_FEEDBACK_QUESTION_BAD_ANSWERS_MULTIPLE'));
            }

            return true;

        }

        return true;

    }

    /**
     * The fields of the type "Text with calculated values" (ConfigboxQuestionCalculatedinfo). Each next
     * calculation shows once the one before is chosen.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function getCalculatedInfoDefinitions()
    {

        $propDefs = [];

        $propDefs['info_start'] = [
            'name' => 'info_start',
            'type' => 'groupstart',
            'title' => KText::_('CALCULATEDINFO_GROUP', 'Text with calculated values'),
            'notes' => KText::_('CALCULATEDINFO_NOTES', 'Write {result1} in the text where the result of the first calculation should stand, {result2} for the second, and so on. {weight} stands for the current weight of the configured product. Customers see the values change as they choose. Example: Volume: {result1}'),
            'showNotes' => true,
            'toggle' => true,
            'defaultState' => 'opened',
            'positionForm' => 9100,
            'appliesWhen' => [
                'question_type' => 'calculatedinfo',
            ],
        ];

        $propDefs['info_text'] = [
            'name' => 'info_text',
            'label' => KText::_('CALCULATEDINFO_TEXT', 'Text to show'),
            'type' => 'translatable',
            'langType' => 164,
            'required' => 1,
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'positionForm' => 9200,
            'appliesWhen' => [
                'question_type' => 'calculatedinfo',
            ],
            'apiTitle' => 'Text with placeholders',
            'apiDescription' => 'What a `calculatedinfo` question shows, as HTML. `{result1}` stands for the result of `info_calculation_1`, `{result2}` for `info_calculation_2` and so on, `{weight}` for the weight of one piece as configured, each followed by its unit (`info_unit_1` ..., `info_unit_weight`). The values follow every selection. A placeholder without its calculation is refused.',
        ];

        for ($i = 1; $i <= 5; $i++) {

            $placeholder = '{result'.$i.'}';
            $appliesWhen = ['question_type' => 'calculatedinfo'];

            if ($i > 1) {
                $appliesWhen['info_calculation_'.($i - 1)] = ['*'];
            }

            $propDefs['info_calculation_'.$i] = [
                'name' => 'info_calculation_'.$i,
                'label' => sprintf(KText::_('CALCULATEDINFO_CALCULATION', 'Calculation for %s'), $placeholder),
                'type' => 'calculation',
                'showLinks' => true,
                'propNameKey' => 'id',
                'propNameDisplay' => 'name',
                'defaultlabel' => KText::_('No Calculation'),
                'modelClass' => 'ConfigboxModelCalculations',
                'modelMethod' => 'getRecords',
                'positionForm' => 9200 + $i * 100,
                'appliesWhen' => $appliesWhen,
                'apiTitle' => 'Calculation '.$i.' of the text',
                'apiDescription' => 'The calculation whose result `'.$placeholder.'` in `info_text` stands for (`calculatedinfo` only). A result that gives away a price the customer may not see shows as a dash.',
            ];

            $propDefs['info_unit_'.$i] = $this->getInfoUnitDefinition((string) $i, $placeholder, 164 + $i, 9225 + $i * 100, [
                'question_type' => 'calculatedinfo',
                'info_calculation_'.$i => ['*'],
            ]);

            $propDefs['info_decimals_'.$i] = $this->getInfoDecimalsDefinition((string) $i, $placeholder, 9250 + $i * 100, [
                'question_type' => 'calculatedinfo',
                'info_calculation_'.$i => ['*'],
            ]);

        }

        $propDefs['info_unit_weight'] = $this->getInfoUnitDefinition('weight', '{weight}', 170, 9875, [
            'question_type' => 'calculatedinfo',
        ]);

        $propDefs['info_decimals_weight'] = $this->getInfoDecimalsDefinition('weight', '{weight}', 9900, [
            'question_type' => 'calculatedinfo',
        ]);

        $propDefs['info_end'] = [
            'name' => 'info_end',
            'type' => 'groupend',
            'positionForm' => 9950,
        ];

        return $propDefs;

    }

    /**
     * @param string $suffix info_unit_<suffix>
     * @param string $placeholder
     * @param int $langType
     * @param int $position
     * @param array<string, mixed> $appliesWhen
     * @return array<string, mixed>
     */
    protected function getInfoUnitDefinition($suffix, $placeholder, $langType, $position, $appliesWhen)
    {

        return [
            'name' => 'info_unit_'.$suffix,
            'label' => sprintf(KText::_('CALCULATEDINFO_UNIT', 'Unit of %s'), $placeholder),
            'type' => 'translatable',
            'langType' => $langType,
            'required' => false,
            'positionForm' => $position,
            'appliesWhen' => $appliesWhen,
            'apiTitle' => 'Unit of '.$placeholder,
            'apiDescription' => 'The unit shown after the value of `'.$placeholder.'`, e.g. `m³` or `kg` (`calculatedinfo` only). Display only - it converts nothing. Empty: the number alone.',
        ];

    }

    /**
     * @param string $suffix info_decimals_<suffix>
     * @param string $placeholder
     * @param int $position
     * @param array<string, mixed> $appliesWhen
     * @return array<string, mixed>
     */
    protected function getInfoDecimalsDefinition($suffix, $placeholder, $position, $appliesWhen)
    {

        return [
            'name' => 'info_decimals_'.$suffix, 'dataType' => 'tinyint unsigned', 'nullable' => true, 'numberType' => 'integer',
            'label' => sprintf(KText::_('CALCULATEDINFO_DECIMALS', 'Decimal places of %s'), $placeholder),
            'tooltip' => KText::_('CALCULATEDINFO_DECIMALS_TOOLTIP', 'Leave it empty to show as many as the value needs, up to 4.'),
            'type' => 'number',
            'min' => 0,
            'max' => 10,
            'required' => false,
            'positionForm' => $position,
            'appliesWhen' => $appliesWhen,
            'apiTitle' => 'Decimal places of '.$placeholder,
            'apiDescription' => 'How many decimal places `'.$placeholder.'` shows (0-10, `calculatedinfo` only). Null: as many as the value needs, up to 4.',
        ];

    }

    /**
     * Refuses a text with a placeholder like {result2} that has no calculation chosen for it: customers
     * would read the placeholder.
     *
     * @param stdClass $data
     * @return void
     * @throws KenedoValidationException
     */
    protected function checkCalculatedInfo($data)
    {

        $properties = ConfigboxQuestionCalculatedinfo::getCalculationProperties();

        foreach (KenedoLanguageHelper::getActiveLanguages() as $language) {

            $key = KenedoLanguageHelper::getTranslationKey('info_text', $language->tag);

            foreach (ConfigboxQuestionCalculatedinfo::getPlaceholders($data->$key ?? '') as $placeholder) {

                if (!preg_match('/^result(\d+)$/', $placeholder, $match)) {
                    continue;
                }

                $property = $properties[(int) $match[1]] ?? '';

                if ($property === '' || empty($data->$property)) {
                    throw $this->refuse('info_text', sprintf(KText::_('CALCULATEDINFO_PLACEHOLDER_WITHOUT_CALCULATION', 'The text uses %s, but no calculation is chosen for it.'), '{'.$placeholder.'}'));
                }

            }

        }

    }

    public function canDelete($id)
    {

        $db = KenedoPlatform::getDb();

        // See if there are answers assigned to the question. Selecting the IDs rather than counting
        // them, because under a cascading delete an answer that is itself being removed is not a
        // reason to keep the question. @see KenedoModel::isBeingDeleted
        $query = 'SELECT `id` FROM `#__cbx_answers` WHERE `question_id` = '.intval($id);
        $db->setQuery($query);

        if ($this->firstIdNotBeingDeleted($db->loadResultList(), 'answers')) {
            throw new KenedoValidationException(KText::_('COULD NOT DELETE QUESTION, BECAUSE IT CONTAINS ANSWERS.'));
        }

        $issues = $this->getDeletionOrDisablingIssues($id);

        if (count($issues)) {

            $failure = new KenedoValidationException(array_shift($issues));

            foreach ($issues as $issue) {
                $failure->absorb(new KenedoValidationException($issue));
            }

            throw $failure;

        }

        return true;

    }

    /**
     * Names the calculations among $rows that would still be there afterwards.
     *
     * The scope rule stated once rather than at each of the checks that look for a calculation
     * pointing at a question: a calculation the same cascading delete is removing cannot be a reason
     * to keep the question. @see KenedoModel::isBeingDeleted
     *
     * @param array<array-key, array<string, int|string|null>> $rows Rows carrying `id` and `name`
     * @return string[] "<name> (ID: <id>)" per surviving calculation
     */
    protected static function describeSurvivingCalculations($rows)
    {

        $names = [];

        foreach ($rows as $row) {
            if (!KenedoModel::isBeingDeleted('calculations', (string) $row['id'])) {
                $names[] = $row['name'].' (ID: '.$row['id'].')';
            }
        }

        return $names;

    }

    /**
     * Returns user feedback strings with reasons why deletion or disabling isn't possible
     * @param int $questionId
     * @return string[]
     */
    public function getDeletionOrDisablingIssues($questionId)
    {

        $messages = [];

        $calculationNames = [];

        // Checks if question is used in one of the calculation code placeholders
        $query = '
		SELECT `calculation`.`id`, `calculation`.`name`
		FROM `#__cbx_calculation_codes` as `codes`
		LEFT JOIN `#__cbx_calculations` AS `calculation` ON `calculation`.id = `codes`.`id`
		WHERE
			`codes`.`question_id_a` = '.intval($questionId).' OR
			`codes`.`question_id_b` = '.intval($questionId).' OR
			`codes`.`question_id_c` = '.intval($questionId).' OR
			`codes`.`question_id_d` = '.intval($questionId).'
		';
        $db = KenedoPlatform::getDb();
        $db->setQuery($query);
        $potentials = $db->loadAssocList();

        // Every calculation check below skips a calculation that a cascading delete is removing in
        // the same operation - the product's own calculations go WITH the product, so their pointing
        // at this question is not a reason to keep it. A calculation belonging to another product, or
        // to no product at all, is not in scope and still refuses. @see KenedoModel::isBeingDeleted
        $calculationNames = self::describeSurvivingCalculations($potentials);

        // Checks if question is used in matrices as parameter or multiplier
        $query = '
		SELECT `calculation`.`id`, `calculation`.`name`
		FROM `#__cbx_calculation_matrices` as `matrices`
		LEFT JOIN `#__cbx_calculations` AS `calculation` ON `calculation`.id = `matrices`.`id`
		WHERE
			`matrices`.`column_question_id` = '.intval($questionId).' OR
			`matrices`.`row_question_id` = '.intval($questionId).' OR
			`matrices`.`multiquestionid` = '.intval($questionId).'
		';
        $db->setQuery($query);
        $potentials = $db->loadAssocList();

        $calculationNames = array_merge($calculationNames, self::describeSurvivingCalculations($potentials));

        // Check calculation formulas if they use the question. The product is read from the tables, not
        // from ConfigboxAssignmentsHelper: that one only knows PUBLISHED questions on published pages and
        // products, and a question of a product still being built would skip the scan and be deleted
        // from under the formula that uses it.
        // (A question without a page has no product to scan formulas for - the other checks below still run.)
        $productId = $this->getProductIdOfQuestion($questionId);

        if ($productId) {

            $filters = [
                'calculations.type' => 'formula',
                'calculations.product_id' => $productId,
            ];

            $formulaCalculations = KenedoModel::getModel(ConfigboxModelCalculations::class)->getRecords($filters);
            $formulaModel = KenedoModel::getModel(ConfigboxModelCalcFormulas::class);

            foreach ($formulaCalculations as $calculation) {

                if (KenedoModel::isBeingDeleted('calculations', $calculation->id)) {
                    continue;
                }

                $formulaJson = $formulaModel->getCalculationJson($calculation->id);
                $contains = ConfigboxCalculation::formulaContainsQuestion($formulaJson, $questionId);

                if ($contains) {
                    $calculationNames[] = $calculation->name.' (ID: '.$calculation->id.')';
                }

            }

        }

        if (count($calculationNames)) {
            $messages[] = KText::sprintf('Cannot delete or deactivate question because it is used in these calculations %s', implode(', ', $calculationNames));
        }

        // Every model that carries a rule is asked - questions, answers, and whatever else names a
        // question in a condition, such as the rows of a materials list. A holder the same cascading
        // delete removes is skipped by the scan. @see ConfigboxRuleReferencesHelper
        foreach (ConfigboxRuleReferencesHelper::findRulesNamingQuestion($questionId) as $holder) {
            $messages[] = KText::sprintf('You cannot remove %s, it is referenced in the rule of %s. Please change the rule first.', $this->describeRecord($questionId), $holder['description']);
        }

        // The materials list can also name a question outside a rule: as the axis of a "chosen by
        // answer" grid, as the source of a line attribute, or in a part-number pattern.
        foreach (ConfigboxBomHelper::describeUsesOfQuestion($questionId) as $use) {
            $messages[] = KText::sprintf('You cannot remove %s, it is used by %s. Please change that first.', $this->describeRecord($questionId), $use);
        }

        return $messages;

    }

    /**
     * The product a question belongs to, published or not.
     *
     * @param int $questionId
     * @return int 0 when the question or its page is gone
     */
    protected function getProductIdOfQuestion($questionId)
    {

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery('
			SELECT p.`product_id`
			FROM `#__cbx_questions` AS q
			INNER JOIN `#__cbx_pages` AS p ON p.`id` = q.`page_id`
			WHERE q.`id` = :id', ['id' => (int) $questionId]);

        return (int) $db->loadResult();

    }

    /**
     * The product a question's rules and calculations may refer to: its page's.
     * @inheritDoc
     */
    public function getRuleScopeProductId($data)
    {

        if (is_object($data) && !empty($data->page_id)) {
            $page = KenedoModel::getModel(ConfigboxModelPages::class)->getRecord((int) $data->page_id);
            return $page ? (int) $page->product_id : 0;
        }

        return 0;

    }

    public function describeRecord($id)
    {
        $id = is_object($id) ? (int) $id->id : (int) $id;
        return KText::sprintf('question %s, ID %s', ConfigboxCacheHelper::getTranslation('#__cbx_strings', 4, $id), $id);
    }

    public function afterDelete($id)
    {

        $db = KenedoPlatform::getDb();

        $query = 'DELETE FROM `#__cbx_cart_position_configurations` WHERE `question_id` = '.(int)$id;
        $db->setQuery($query);
        $db->query();

        $query = 'SELECT `id` FROM `#__cbx_answers` WHERE `question_id` = '.(int)$id;
        $db->setQuery($query);
        $ids = $db->loadResultList('id', 'id');

        if ($ids) {
            // Throws if the answers cannot go, and afterDelete() runs inside delete()'s transaction,
            // so that unwinds the question's delete along with it.
            $model = KenedoModel::getModel(ConfigboxModelAnswers::class);
            $model->delete(array_map('intval', $ids));
        }

        return true;

    }

    /**
     * @return array<string> The question types of the store's own: type => name
     */
    public function getCustomQuestionTypes()
    {
        $folder = KenedoPlatform::p()->getDirCustomization().'/views/';
        $folders = KenedoFileHelper::getFolders($folder, 'question_');

        $types = [];
        foreach ($folders as $folder) {
            $type = str_replace('question_', '', $folder);
            $name = ucfirst($type);
            // The ucfirst'd folder suffix doubles as a KText key, so a customization can give
            // its type a proper label (e.g. 'Lengthofrun' -> 'Length of run') in its language
            // overrides. An untranslated key passes through unchanged.
            $types[$type] = KText::_($name);
        }

        return $types;
    }
}
