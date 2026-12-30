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
 * WRITE shape of one #__cbx_currencies record - the storage-data object
 * Rovexo\CbxCore\Pricing\Models\CurrenciesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordCurrency.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property bool|string  $base          Base currency — Whether this is the currency prices are stored in. Exactly one currency carries it.
 * @property string       $code          ISO code — ISO 4217 code, e.g. `EUR`. Used when a document records its currency.
 * @property bool|string  $default       Default currency — Whether this is the currency shown to a customer who has not chosen one.
 * @property int|string   $id            Identifies the record on an update; empty or absent on a create.
 * @property float|string $multiplicator Exchange rate — Rate against the store's base currency. Prices are stored in the base currency and converted for display, so changing this re-prices the storefront but never rewrites a document.
 * @property bool|string  $published     Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.
 * @property string       $symbol        Symbol — Symbol used when formatting amounts, e.g. `€`.
 * @property string|null  $title_de_DE   de-DE text of `title`; NULL when the request did not carry it
 * @property string|null  $title_en_GB   en-GB text of `title`; NULL when the request did not carry it
 */
class ConfigboxWriteCurrency extends stdClass {}
