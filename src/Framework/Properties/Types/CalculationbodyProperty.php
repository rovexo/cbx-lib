<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxCacheHelper;
use ConfigboxCalculationAuthoringHelper;
use KRequest;
use Rovexo\CbxCore\Access\PhpCode;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Configurator\Calculations\BodySchema;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use stdClass;

use function defined;
use function is_array;
use function is_scalar;
use function is_string;
use function json_decode;
use function json_last_error;
use function trim;

defined('CB_VALID_ENTRY') or die();

/**
 * The BODY of a calculation - its formula, its matrix (axes, settings and cells) or its code - as
 * one field of the calculation record, in the calculation authoring vocabulary.
 *
 * WHY A FIELD AND NOT A SECOND ENDPOINT. A calculation without its body prices nothing, and a client
 * creating a matrix wants to send the table WITH it - one request, one transaction: a refused cell
 * leaves no half-made calculation behind. Declared as a property, the shape reaches the read and
 * write JSON schemas, the TypeScript types, the PHP stubs, the OpenAPI document, the API reference
 * and the Postman collection through the type generator like every other field.
 *
 * No column. The value lives in the type's own tables (#__cbx_calculation_formulas, _matrices
 * and _matrices_data, _codes), read and written by ConfigboxCalculationAuthoringHelper:
 *
 *   read   {"formula": {"terms": [ … ]}}  |  {"matrix": {rows, columns, lookup, …, cells}}  |
 *          {"code": {"code": "A * 2", "questions": {"a": 11, …}}}   - NULL while there is no body
 *   write  the same shape, keyed by the calculation's type. Not sent: the body stays as it is.
 *
 * Not on the admin form - the calculation form edits the body with its own editors (the matrix grid,
 * the formula editor, the code field), which post under their own names. This field is for the API.
 *
 * A CODE body is PHP the engine evaluates. A changed one needs code:manage; the stored one may come back
 * as it is, since a save of the form carries the whole record (see PhpCode::mayStore()).
 *
 * @see ConfigboxCalculationAuthoringHelper
 * @see docs/technical/com_configbox_entity_api.md (Calculation bodies)
 */
#[LegacyName('KenedoPropertyCalculationbody')]
class CalculationbodyProperty extends KenedoProperty
{
    /**
     * @return array<string, mixed>
     */
    public function getApiValueSchema()
    {
        return Cbx::get(BodySchema::class)->get();
    }

    /**
     * On records, not a column of the model's table.
     *
     * @return string
     */
    public function getStorageKind()
    {
        return 'derived';
    }

    /**
     * @param string $selectAliasPrefix
     * @param string $selectAliasOverride
     * @return string[]
     */
    public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '')
    {
        return [];
    }

    /**
     * @param array<string, mixed> $filters
     * @return string[]
     */
    public function getWheres($filters)
    {
        return [];
    }

    /**
     * @param object $data
     * @return string[]
     */
    public function getDataKeysForBaseTable($data)
    {
        return [];
    }

    /**
     * The body, read from its type's tables. Only on a record read - the engine reads calculations
     * through the runtime cache, never through this model.
     *
     * @param object $data
     * @return void
     */
    public function appendDataForGetRecord(&$data)
    {
        $data->{$this->propertyName} = (empty($data->id) || empty($data->type))
            ? null
            : ConfigboxCalculationAuthoringHelper::readBody((int) $data->id, (string) $data->type);
    }

    /**
     * @param object $data
     * @return void
     */
    public function appendDataForPostCaching(&$data)
    {
    }

    /**
     * The entity API seeds the request with the decoded JSON body, so the value arrives as an array.
     * Nothing sent (or an empty string, which an HTML form would post) means "leave the body alone".
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $value = KRequest::getVar($this->propertyName, null, 'METHOD');

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = match (true) {
                trim($value) === '' => null,
                json_last_error() === JSON_ERROR_NONE => $decoded,
                default => $value,
            };
        }

        $data->{$this->propertyName} = $value;
    }

    /**
     * The body this save is to write, or NULL for "leave it as it is".
     *
     * `{"formula": null}` is what appendDataForGetRecord() reads for an empty stored formula - one saved from
     * the editor with nothing on its canvas. An update seeds the request with the stored record's fields that
     * were not sent, and the admin form never posts `body` - so that empty body must not be written back: it
     * would be refused with "A formula needs at least one term", and the terms on the canvas would be lost.
     *
     * @param object $data
     * @return array<string, mixed>|string|null
     */
    protected function getBodyToWrite($data)
    {
        $body = $data->{$this->propertyName} ?? null;

        return ($body === [(string) ($data->type ?? '') => null]) ? null : $body;
    }

    /**
     * Every check of the body, before anything is stored - so a create with a bad body never makes
     * the calculation.
     *
     * @param object $data
     * @return bool
     * @throws KenedoValidationException
     */
    public function check($data)
    {
        $body = $this->getBodyToWrite($data);

        if ($body === null) {
            return true;
        }

        if (!is_array($body)) {
            throw KenedoValidationException::forProperty($this, 'The body must be an object keyed by the calculation\'s type: {"formula": …}, {"matrix": …} or {"code": …}.');
        }

        $type = (string) ($data->type ?? '');
        $id = (int) ($data->id ?? 0);

        if ($type === 'code') {
            $this->checkCode($body, $id);
        }

        $issues = ConfigboxCalculationAuthoringHelper::validateBody($type, $body, (int) ($data->product_id ?? 0), $id);

        if ($issues) {
            throw ConfigboxCalculationAuthoringHelper::validationException($issues);
        }

        return true;
    }

    /**
     * @param array<string, mixed> $body
     * @param int $calculationId 0 for a new one
     * @return void
     * @throws KenedoValidationException Where this account may not store PHP
     */
    protected function checkCode($body, $calculationId)
    {
        $code = is_array($body['code'] ?? null) ? ($body['code']['code'] ?? '') : '';
        $phpCode = Cbx::get(PhpCode::class);

        if (is_scalar($code) && !$phpCode->mayStore($calculationId, (string) $code)) {
            throw KenedoValidationException::forProperty($this, $phpCode->getRefusal());
        }
    }

    /**
     * Writes the body for the record just stored (its id is set by now, also on an insert).
     *
     * @param object $data
     * @return bool
     */
    public function store(&$data)
    {
        $body = $this->getBodyToWrite($data);
        unset($data->{$this->propertyName});

        if (is_array($body)) {
            ConfigboxCalculationAuthoringHelper::writeBody((int) ($data->id ?? 0), (string) ($data->type ?? ''), (int) ($data->product_id ?? 0), $body);
            ConfigboxCacheHelper::purgeCacheAfterChanges();
        }

        return true;
    }

    /**
     * Not on the admin form: the calculation form has its own body editors.
     *
     * @return string
     */
    public function getBodyAdmin()
    {
        return '';
    }

    /**
     * @return bool
     */
    public function usesWrapper()
    {
        return false;
    }

    /**
     * @param object $record
     * @return string
     */
    public function getCellContentInListingTable($record)
    {
        return '';
    }

    /**
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        return '';
    }
}
