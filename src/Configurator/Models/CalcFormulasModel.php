<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Models;

use ConfigboxCalcTerm;
use ConfigboxCalcTermOperator;
use ConfigboxCalculation;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Configurator\Models\CalculationsModel as ConfigboxModelCalculations;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use stdClass;

use function implode;
use function intval;
use function is_array;
use function json_decode;

#[LegacyName('ConfigboxModelCalcFormulas')]
class CalcFormulasModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'calcformulas';

    public function getTableName()
    {
        return '#__cbx_calculation_formulas';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getDataFromRequest()
    {
        $data = new stdClass();
        $data->id = KRequest::getInt('id');
        $data->calc = KRequest::getString('calc', '');
        return $data;
    }

    /**
     * Whether the request actually carries a formula.
     *
     * This model reads the request by hand and defines no properties, so the generic "did the caller
     * send any of this type's fields?" check has nothing to look at. Without this it would conclude
     * the formula was not submitted and skip storing it - which is exactly the silent data loss the
     * check exists to prevent.
     *
     * @see ConfigboxModelCalculations::afterStore()
     * @return bool
     */
    public function requestCarriesData()
    {
        return KRequest::getVar('calc', null) !== null;
    }

    public function store($data)
    {

        $terms = json_decode((string) ($data->calc ?? ''), true);

        // Loads the classes of the terms
        ConfigboxCalcTerm::getTerm('Operator');

        if (is_array($terms) && ConfigboxCalcTermOperator::hasOnlyOperators($terms) === false) {
            // For whoever writes to the API: the editor has no other operators
            $text = 'This formula has an operator that does not exist. It can calculate with '.implode(' ', ConfigboxCalcTermOperator::OPERATORS).'.';
            throw new KenedoValidationException($text, [['field' => 'calc', 'label' => '', 'message' => $text]]);
        }

        $db = KenedoPlatform::getDb();
        $success = $db->insertObject('#__cbx_calculation_formulas', $data);

        if ($success === false) {
            throw KenedoSystemException::logged('A database error occurred while saving the calculation formula. Database error was: '.$db->getErrorMsg());
        } else {
            return true;
        }

    }

    /**
     * @param int $id
     * @return string|null The formula as the editor writes it; null when there is none
     */
    public function getCalculationJson($id)
    {
        return Cbx::get(Database::class)->getValue('SELECT `calc` FROM `#__cbx_calculation_formulas` WHERE `id` = :id', ['id' => intval($id)]);
    }

    /**
     * Copies the formula of a calculation to the copy of it, with the records it names replaced by their copies.
     *
     * @param int $sourceCalcId
     * @param int $copyCalcId
     * @param array<string, array<int|string, int|string>> $copyIds The copies' ids by the kind of record and its id
     * @return void
     */
    public function copyAcrossProducts($sourceCalcId, $copyCalcId, $copyIds)
    {
        $row = Cbx::get(Database::class)->getRow('SELECT * FROM `#__cbx_calculation_formulas` WHERE `id` = :id', ['id' => intval($sourceCalcId)]);

        if ($row === null) {
            return;
        }

        $formula = (object) $row;
        $formula->id = $copyCalcId;
        $formula->calc = ConfigboxCalculation::getFormulaCopy((string) $row['calc'], $copyIds);

        KenedoPlatform::getDb()->insertObject($this->getTableName(), $formula, $this->getTableKey());
    }

}
