<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Store\Models\CitiesModel::getPropertyDefinitions()
 * Table:      #__cbx_cities
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Store\Models\CitiesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_cities record - the storage-data object
 * Rovexo\CbxCore\Store\Models\CitiesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordCity.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $city_name Name — The city or town name.
 * @property int|string|null $county_id County — The county this city belongs to.
 * @property string          $custom_1  Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property string          $custom_2  Custom field 2 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property string          $custom_3  Custom field 3 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property string          $custom_4  Custom field 4 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property int|string      $id        Identifies the record on an update; empty or absent on a create.
 * @property int|string      $ordering  Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property bool|string     $published Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.
 * @property string          $tax_class_rates Tax rates — This city's own rate per tax class, in percent - 0 means no tax is charged there, an empty value that the place has no rate of its own (sent as `tax_rate_tcr_<taxClassId>`, with a tax code as `tax_code_tcr_<taxClassId>`). It replaces the county's, state's, country's and the class's default rate for addresses in this city: the most specific place wins, rates are never added - enter the combined rate.
 *
 * Assembled under OTHER keys, so they carry no property of their own here:
 *   - tax_class_rates — taxclassrates from `tax_rate_tcr_<taxClassId>` / `tax_code_tcr_<taxClassId>`
 */
class ConfigboxWriteCity extends stdClass {}
