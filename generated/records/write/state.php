<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Store\Models\StatesModel::getPropertyDefinitions()
 * Table:      #__cbx_states
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Store\Models\StatesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_states record - the storage-data object
 * Rovexo\CbxCore\Store\Models\StatesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordState.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string|null $country_id  Country — The country this subdivision belongs to.
 * @property string          $custom_1    Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property string          $custom_2    Custom field 2 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property string          $custom_3    Custom field 3 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property string          $custom_4    Custom field 4 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property string          $fips_number FIPS code — Two-digit FIPS code of a US state or Canadian province: a visitor's state is preselected with it when visitor geolocation is on. Empty for all other countries.
 * @property int|string      $id          Identifies the record on an update; empty or absent on a create.
 * @property string          $iso_code    ISO code — ISO 3166-2 subdivision code, e.g. `US-CA`.
 * @property string          $name        Name — The state or province name as shown to customers.
 * @property int|string      $ordering    Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property bool|string     $published   Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.
 * @property string          $tax_class_rates Tax rates — This state's own rate per tax class, in percent - 0 means no tax is charged there, an empty value that the place has no rate of its own (sent as `tax_rate_tcr_<taxClassId>`, with a tax code as `tax_code_tcr_<taxClassId>`). It replaces the country's and the class's default rate for addresses in this state unless their county or city has a rate of its own: the most specific place wins, rates are never added.
 * @property string          $timezone    Time zone — IANA time zone name for customers whose address is in this state, unless they chose their own. Empty: the country's zone. Filled in for the states of countries with several zones (US, CA, AU, BR, MX, RU) when installed.
 *
 * Assembled under OTHER keys, so they carry no property of their own here:
 *   - tax_class_rates — taxclassrates from `tax_rate_tcr_<taxClassId>` / `tax_code_tcr_<taxClassId>`
 */
class ConfigboxWriteState extends stdClass {}
