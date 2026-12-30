<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Pricing\Models\EuVatRatesModel::getPropertyDefinitions()
 * Table:      #__cbx_eu_vat_rate
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Pricing\Models\EuVatRatesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_eu_vat_rate record - the storage-data object
 * Rovexo\CbxCore\Pricing\Models\EuVatRatesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordEuVatRate.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string       $category     Rate category — Which of the country's rates: `standard`, `reduced`, `reduced_low` (the lower of two reduced rates), `super_reduced`, `zero` or `parking`. Tax classes name one (their EU rate category).
 * @property string       $country_code Country — The member state, as its ISO 3166 code (GR for Greece).
 * @property int|string   $id           Identifies the record on an update; empty or absent on a create.
 * @property bool|string  $is_seed      Supplied with ConfigBox — Whether updates keep the row up to date (true) or the store changed it (false). Writing a row makes it the store's.
 * @property string       $note         Note — What the rate applies to (basic foods, a region of its own ...).
 * @property float|string $rate         Rate — The rate in percent.
 * @property string       $source       Source — Where the rate comes from, with the day it was read.
 * @property string       $valid_from   Valid from — The day (Y-m-d) the rate takes effect; the latest row on or before a day is the rate of that day.
 */
class ConfigboxWriteEuVatRate extends stdClass {}
