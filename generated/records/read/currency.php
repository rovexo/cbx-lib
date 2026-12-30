<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Pricing\Models\CurrenciesModel::getPropertyDefinitions()
 * Table:      #__cbx_currencies
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Pricing\Models\CurrenciesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_currencies record, as returned by
 * Rovexo\CbxCore\Pricing\Models\CurrenciesModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/currency.json.
 *
 * @property string $base          Base currency — Whether this is the currency prices are stored in. Exactly one currency carries it. [varchar(1) NOT NULL; logical: boolean]
 * @property string $code          ISO code — ISO 4217 code, e.g. `EUR`. Used when a document records its currency. [varchar(10) NOT NULL; form-required]
 * @property string $default       Default currency — Whether this is the currency shown to a customer who has not chosen one. [varchar(1) NOT NULL; logical: boolean]
 * @property int    $id            ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property float  $multiplicator Exchange rate — Rate against the store's base currency. Prices are stored in the base currency and converted for display, so changing this re-prices the storefront but never rewrites a document. [decimal(10,5) unsigned NOT NULL; form-required]
 * @property string $published     Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [int NOT NULL; logical: boolean]
 * @property string $symbol        Symbol — Symbol used when formatting amounts, e.g. `€`. [varchar(255) NOT NULL; form-required]
 * @property string $title         Name — The currency's name as shown to customers. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string $title_de_DE   derived; de-DE text of `title`
 * @property string $title_en_GB   derived; en-GB text of `title`
 */
class ConfigboxRecordCurrency extends stdClass {}
