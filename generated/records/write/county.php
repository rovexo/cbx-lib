<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Store\Models\CountiesModel::getPropertyDefinitions()
 * Table:      #__cbx_counties
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Store\Models\CountiesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_counties record - the storage-data object
 * Rovexo\CbxCore\Store\Models\CountiesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordCounty.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $county_name Name — The county or district name.
 * @property string          $custom_1    Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property string          $custom_2    Custom field 2 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property string          $custom_3    Custom field 3 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property string          $custom_4    Custom field 4 — Free-text slot for integrations. Not interpreted by ConfigBox.
 * @property int|string      $id          Identifies the record on an update; empty or absent on a create.
 * @property int|string      $ordering    Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property bool|string     $published   Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.
 * @property int|string|null $state_id    State — The state this county belongs to.
 * @property string          $tax_class_rates Tax rates — This county's own rate per tax class, in percent - 0 means no tax is charged there, an empty value that the place has no rate of its own (sent as `tax_rate_tcr_<taxClassId>`, with a tax code as `tax_code_tcr_<taxClassId>`). It replaces the state's, the country's and the class's default rate for addresses in this county unless their city has a rate of its own: the most specific place wins, rates are never added - enter the combined rate.
 *
 * Assembled under OTHER keys, so they carry no property of their own here:
 *   - tax_class_rates — taxclassrates from `tax_rate_tcr_<taxClassId>` / `tax_code_tcr_<taxClassId>`
 */
class ConfigboxWriteCounty extends stdClass {}
