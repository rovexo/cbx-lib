<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Models;

use CbSettings;
use ConfigboxCalculationAuthoringHelper;
use ConfigboxModelCalculations;
use ConfigboxProductTransferImportHelper;
use ConfigboxRecordCalculationCode;
use ConfigboxWriteCalculationCode;
use KenedoPlatform;
use Rovexo\CbxCore\Access\PhpCode;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function preg_replace_callback;

/**
 * @method ConfigboxRecordCalculationCode|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordCalculationCode[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteCalculationCode getDataFromRequest()
 */
#[LegacyName('ConfigboxModelCalcCodes')]
class CalcCodesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'calccodes';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'calculation-code';
    }

    /**
     * Read only, over the API - as over MCP. The row is keyed by its calculation's id, which a create
     * cannot take, and code needs code:manage beside catalog:manage (rule 4 of the scope vocabulary).
     * A code body is written with the calculation's `body` field, which the REST controller lets through
     * only with code:manage.
     *
     * @return string[]
     */
    public function getApiOperations()
    {
        return ['list', 'read'];
    }

    /**
     * Refuses code the engine cannot evaluate - the same parse ConfigboxCalculationAuthoringHelper
     * runs for a `body`. A ParseError at runtime is an Error, not an Exception, and takes down the
     * request that asked for the price; refusing it at storing time is the only cheap place.
     *
     * @param stdClass $data
     * @param string $context
     * @return true
     * @throws KenedoValidationException
     */
    public function validateData($data, $context = '')
    {

        parent::validateData($data, $context);

        if (isset($data->code)) {
            $problem = ConfigboxCalculationAuthoringHelper::getCodeProblem((string) $data->code);
            if ($problem !== '') {
                throw $this->refuse('code', $problem);
            }
            $phpCode = Cbx::get(PhpCode::class);
            if ($phpCode->mayStore(isset($data->id) ? (int) $data->id : 0, (string) $data->code) == false) {
                throw $this->refuse('code', $phpCode->getRefusal());
            }
        }

        return true;
    }

    public function getTableName()
    {
        return '#__cbx_calculation_codes';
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
            'canSortBy' => true,
            'positionList' => 1,
            'positionForm' => 10,
        ];

        $propDefs['code'] = [
            'name' => 'code', 'dataType' => 'text',
            'label' => KText::_('Code'),
            'type' => 'string',
            'options' => 'USE_TEXTAREA ALLOW_HTML ALLOW_RAW',
            'style' => 'width:100%;height:200px;font-family:var(--bs-font-monospace, monospace)',
            'required' => 0,
            'positionForm' => 20,
            'apiTitle' => 'Code',
            'apiDescription' => 'The PHP expression evaluated to produce the result. Runs on the server for every price calculation, so keep it side-effect free.',
        ];

        $propDefs['question_id_a'] = [
            'name' => 'question_id_a', 'nullable' => true,
            'label' => KText::_('Question for placeholder A'),
            'tooltip' => KText::_('For convenience you can use the placeholders A-D. They represent the value the customer has entered in this question. Always keep a space before and after the placeholder in your formula.'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Not used'),
            'groupby' => 'joinedby_page_id_to_pages_product_id_display_value',
            'modelClass' => 'ConfigboxModelQuestions',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 30,
            'apiTitle' => 'Placeholder A',
            'apiDescription' => 'Question whose value is available in the code as placeholder A.',
        ];

        $propDefs['question_id_b'] = [
            'name' => 'question_id_b', 'nullable' => true,
            'label' => KText::_('Question for placeholder B'),
            'tooltip' => KText::_('For convenience you can use the placeholders A-D. They represent the value the customer has entered in this question. Always keep a space before and after the placeholder in your formula.'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Not used'),
            'groupby' => 'joinedby_page_id_to_pages_product_id_display_value',
            'modelClass' => 'ConfigboxModelQuestions',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 40,
            'apiTitle' => 'Placeholder B',
            'apiDescription' => 'Question whose value is available in the code as placeholder B.',
        ];

        $propDefs['question_id_c'] = [
            'name' => 'question_id_c', 'nullable' => true,
            'label' => KText::_('Question for placeholder C'),
            'tooltip' => KText::_('For convenience you can use the placeholders A-D. They represent the value the customer has entered in this question. Always keep a space before and after the placeholder in your formula.'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Not used'),
            'groupby' => 'joinedby_page_id_to_pages_product_id_display_value',
            'modelClass' => 'ConfigboxModelQuestions',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 50,
            'apiTitle' => 'Placeholder C',
            'apiDescription' => 'Question whose value is available in the code as placeholder C.',
        ];

        $propDefs['question_id_d'] = [
            'name' => 'question_id_d', 'nullable' => true,
            'label' => KText::_('Question for placeholder D'),
            'tooltip' => KText::_('For convenience you can use the placeholders A-D. They represent the value the customer has entered in this question. Always keep a space before and after the placeholder in your formula.'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Not used'),
            'groupby' => 'joinedby_page_id_to_pages_product_id_display_value',
            'modelClass' => 'ConfigboxModelQuestions',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 60,
            'apiTitle' => 'Placeholder D',
            'apiDescription' => 'Question whose value is available in the code as placeholder D.',
        ];

        // Overwrite prop defs to get internal question names to show
        $goInternal = CbSettings::getInstance()->get('use_internal_question_names');
        if ($goInternal) {
            $propDefs['question_id_a']['propNameDisplay'] = 'internal_name';
            $propDefs['question_id_b']['propNameDisplay'] = 'internal_name';
            $propDefs['question_id_c']['propNameDisplay'] = 'internal_name';
            $propDefs['question_id_d']['propNameDisplay'] = 'internal_name';
        }

        return $propDefs;

    }

    /**
     * The code-calculation functions whose FIRST argument is a question ID, longest name first.
     *
     * BOTH VOCABULARIES, DELIBERATELY. The engine ships in two variants and the component serves both:
     * the CB4 set (helpers/encoded, `protected_files_cb4`) evaluates `QuestionSelection`,
     * `QuestionPrice`, `QuestionPriceRecurring` and `QuestionProperty`, while the pre-CB4 set
     * (`protected_files`) evaluates `ElementEntry`, `ElementPrice` and `ElementPriceRecurring`. A
     * remapper that knows only one of them silently leaves the other pointing at the SOURCE product's
     * questions — which is what happened: this list carried the retired CB3 names only, so every CB4
     * code calculation written with `QuestionPrice(123)` survived a copy and a transfer still naming
     * question 123 on the install it came from.
     *
     * `RegardingQuestion()` is NOT here and must not be: its argument is a field path, not an ID -
     * the question it refers to is the one being calculated for. Neither is `Calculation()`, which
     * names a calculation rather than a question and is re-aimed differently by each caller (the copy
     * path makes a NEW copy of the referenced calculation; an import points at the one it created).
     *
     * @see ConfigboxProductTransferImportHelper::remapCalculationCodeString
     */
    public const QUESTION_ID_FUNCTIONS = [
        'QuestionPriceRecurring', 'QuestionSelection', 'QuestionPrice',
        'ElementPriceRecurring', 'ElementEntry', 'ElementPrice',
    ];

    /**
     * Re-aims every question ID named inside a code calculation's code string.
     *
     * Shared by the copy path and the product-transfer import so the two cannot drift apart on which
     * function names they know - they already had, which is the reason this is one method.
     *
     * @param string|null $code
     * @param array<array-key, mixed> $copyIds As produced by KenedoModel::recordCopyId
     * @return string
     */
    public static function remapQuestionIdsInCode($code, array $copyIds)
    {
        $code = (string) $code;

        // `\b` so a longer identifier ending in one of these names is left alone, and `\(` so
        // `QuestionPrice` cannot match the opening of `QuestionPriceRecurring`.
        foreach (self::QUESTION_ID_FUNCTIONS as $functionName) {
            $code = (string) preg_replace_callback(
                '/\b' . $functionName . '\(\s*(\d+)\s*\)/i',
                fn (array $match): string => $functionName . '(' . KenedoModel::getCopiedId($copyIds, 'questions', (int) $match[1]) . ')',
                $code
            );
        }

        // QuestionProperty is the odd one: its argument is `<questionId>.<fieldPath>`, optionally
        // followed by a default - `QuestionProperty(413.selected, '0')`. Only the leading ID may be
        // rewritten; matching to the first ")" the way the engine's own non-greedy pattern does.
        return (string) preg_replace_callback(
            '/\bQuestionProperty\(\s*(\d+)([^)]*)\)/i',
            fn (array $match): string => 'QuestionProperty(' . KenedoModel::getCopiedId($copyIds, 'questions', (int) $match[1]) . $match[2] . ')',
            $code
        );
    }

    /**
     * Copies the code of a calculation to the copy of it, with the records it names replaced by their copies.
     *
     * @param int $sourceCalcId
     * @param int $copyCalcId
     * @param array<array-key, mixed> $copyIds As produced by KenedoModel::recordCopyId
     * @return void
     */
    public function copyAcrossProducts($sourceCalcId, $copyCalcId, $copyIds)
    {
        $source = Cbx::get(Database::class)->getRow('SELECT * FROM `#__cbx_calculation_codes` WHERE `id` = :id', ['id' => (int) $sourceCalcId]);

        if ($source === null) {
            return;
        }

        $copy = (object) $source;
        $copy->id = $copyCalcId;

        // A question that was not part of the copy resolves to itself - the code keeps referencing the
        // question it referenced. Indexing $copyIds directly here yielded NULL for those and wrote it
        // into the foreign key column. @see KenedoModel::getCopiedId
        foreach (['question_id_a', 'question_id_b', 'question_id_c', 'question_id_d'] as $key) {
            if ($source[$key]) {
                $copy->$key = KenedoModel::getCopiedId($copyIds, 'questions', $source[$key]);
            }
        }

        // Calculations are copied rather than looked up - each referenced calculation gets its own copy,
        // and the code points at that.
        $calculations = KenedoModel::getModel(ConfigboxModelCalculations::class);
        $copy->code = preg_replace_callback(
            '/Calculation\(\s*(\d+)\s*\)/i',
            fn (array $match): string => 'Calculation(' . $calculations->copyAcrossProducts((int) $match[1], $copyIds) . ')',
            self::remapQuestionIdsInCode($source['code'], $copyIds)
        );

        KenedoPlatform::getDb()->insertObject('#__cbx_calculation_codes', $copy, 'id');
    }
}
