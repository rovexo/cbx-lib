<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Configurator\Models\CalculationsModel::getPropertyDefinitions()
 * Table:      #__cbx_calculations
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Configurator\Models\CalculationsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_calculations record - the storage-data object
 * Rovexo\CbxCore\Configurator\Models\CalculationsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordCalculation.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property array           $body       Calculation body — What the calculation computes, keyed by `type`: `{"formula": {"terms": [...]}}`, `{"matrix": {"rows": ..., "columns": ..., "lookup": ..., "cells": [...]}}` or `{"code": {"code": "A * 2", "questions": {"a": 11}}}`. NULL while there is none. Send it on a create to make the calculation complete in one request, or on an update to replace the body; leave it out to keep the body as it is. A refused body (a question of another product, a cell coordinate that is not an answer of the axis question, a code expression that does not parse) refuses the whole request with 422. Writing a `code` body needs the `code:manage` scope as well. A shape the property declares - see the JSON schema.
 * @property int|string      $id         Identifies the record on an update; empty or absent on a create.
 * @property string          $name       Name — Identifies the calculation in the admin and in the pickers on questions and answers. Not shown to customers.
 * @property int|string|null $product_id Product — The product this calculation belongs to. A calculation can only be referenced by questions and answers of the same product.
 * @property string          $type       Calculation type — Which body the calculation carries: `formula`, `matrix` or `code` - and so which key `body` takes. Changing the type discards the previous body.
 */
class ConfigboxWriteCalculation extends stdClass {}
