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
 * Shape of one #__cbx_calculations record, as returned by
 * Rovexo\CbxCore\Configurator\Models\CalculationsModel::getRecord() and ::getRecords().
 *
 * getRecord() and getRecords() HYDRATE into this class (KenedoModel::hydrateRecord()); it
 * extends stdClass so dynamic properties stay allowed and consumers keep their loose ways.
 * It holds shape only - no methods, no logic, ever (see the type-generation docs).
 * Numeric columns arrive as real ints and floats - KenedoModel::castRecordValues() converts
 * them on read. Everything else is a string; the column type each field maps to is noted.
 *
 * THIS IS THE IN-PROCESS SHAPE, NOT THE API RESPONSE. The API projects a record before
 * answering (ConfigboxApiRecord::project): translatables become a language map and lose the
 * flat <field>_<languageTag> keys below, and writeOnly fields are dropped. What a client
 * receives is generated/schemas/read/calculation.json.
 *
 * @property array   $body                     Calculation body — What the calculation computes, keyed by `type`: `{"formula": {"terms": [...]}}`, `{"matrix": {"rows": ..., "columns": ..., "lookup": ..., "cells": [...]}}` or `{"code": {"code": "A * 2", "questions": {"a": 11}}}`. NULL while there is none. Send it on a create to make the calculation complete in one request, or on an update to replace the body; leave it out to keep the body as it is. A refused body (a question of another product, a cell coordinate that is not an answer of the axis question, a code expression that does not parse) refuses the whole request with 422. Writing a `code` body needs the `code:manage` scope as well. [derived, a shape the property declares - see the JSON schema]
 * @property int     $id                       ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $name                     Name — Identifies the calculation in the admin and in the pickers on questions and answers. Not shown to customers. [varchar(255) NOT NULL; form-required]
 * @property ?int    $product_id               Product — The product this calculation belongs to. A calculation can only be referenced by questions and answers of the same product. [int unsigned NULL; form-required; references product]
 * @property ?string $product_id_display_value derived; display value of the referenced record, NULL when unset
 * @property string  $type                     Calculation type — Which body the calculation carries: `formula`, `matrix` or `code` - and so which key `body` takes. Changing the type discards the previous body. [varchar(50) NOT NULL; form-required; logical: enum]
 */
class ConfigboxRecordCalculation extends stdClass {}
